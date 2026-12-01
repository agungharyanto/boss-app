<?php

namespace App\Services\Network\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\Vlan9State;
use App\Models\CpeDevice;
use App\Models\CustomerLinkState;
use App\Models\OutageLinkTransition;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Services\Network\OltSidecarClient;
use App\Support\RadiusUsernameResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.1 Outage Engine (PERBAIKAN EVALUATOR) — status koneksi tiap
 * subscription Active per tenant tiap menit. Mesin status di
 * customer_link_states. Insiden dibentuk terpisah oleh IncidentCorrelator.
 *
 * PERFORMA (ganti evaluator lama ±400 login router/siklus = 114s):
 *  - IP target VLAN 9 dari CACHE lease by mgmt_mac (ditulis MgmtMacLearner
 *    tiap 10m) → fallback mgmt_ip_last. TIDAK login router untuk lease.
 *  - SATU panggilan /net/probe (olt-sidecar) untuk SEMUA kandidat (ICMP +
 *    TCP 7547). icmp_ok||tcp_ok = VLAN 9 up.
 *  - Non-penjawab → cadangan router: SATU sesi API per NAS per siklus
 *    (vlan9ArpProbeBatch: baca ARP sekali + arp-ping ≤ max). Tanpa kandidat
 *    tersisa → TIDAK login router sama sekali.
 *  - Status terklasifikasi dicek ulang paling cepat sekali / recheck_minutes
 *    (vlan9_checked_at), bukan tiap siklus.
 *
 * ATURAN KLASIFIKASI (spec Langkah 3):
 *  - sesi radacct terakhir > unmonitored_after_days (dan tidak up) / tak
 *    pernah ada → unmonitored.
 *  - pppoe up → online; down dalam grace → checking.
 *  - lewat grace, down: VLAN 9 up → pppoe_issue; down terkonfirmasi → down;
 *    unknown → suspect.
 *  - baseline tanpa insiden; transisi yang saat pertama terlihat sudah down
 *    > stale_down_hours → newly_troubled=false (tak buka insiden).
 */
class LinkStatusEvaluator
{
    public function __construct(
        private readonly RouterVlan9Probe $probe,
        private readonly OltSidecarClient $sidecar,
    ) {}

    /**
     * @return array{baseline: bool, evaluated: int, newly_troubled: array<int, int>, by_status: array<string, int>, probe_calls: int, probe_ips: int, router_logins: int, arp_pings: int}
     */
    public function evaluateTenant(int $tenantId): array
    {
        $setting = OutageSetting::forTenant($tenantId);

        if (! $setting->outage_enabled) {
            return ['baseline' => false, 'evaluated' => 0, 'newly_troubled' => [], 'by_status' => [], 'probe_calls' => 0, 'probe_ips' => 0, 'router_logins' => 0, 'arp_pings' => 0];
        }

        $grace = $setting->grace_minutes;
        $recheckMinutes = (int) config('services.outage.recheck_minutes', 15);
        $unmonitoredDays = (int) config('services.outage.unmonitored_after_days', 7);
        $staleDownHours = (int) config('services.outage.stale_down_hours', 24);
        $maxArpPing = (int) config('services.outage.max_arp_ping', 20);

        $baseline = ! CustomerLinkState::withoutGlobalScopes()->where('tenant_id', $tenantId)->exists();

        $subs = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', SubscriptionStatus::Active->value)
            ->with(['customer.cpeDevices'])
            ->get();

        // Batch radacct.
        $candidatesBySub = [];
        $allUsernames = [];
        foreach ($subs as $sub) {
            $cands = $sub->customer !== null ? RadiusUsernameResolver::candidatesFor($sub->customer) : [];
            $candidatesBySub[$sub->id] = $cands;
            foreach ($cands as $u) {
                $allUsernames[$u] = true;
            }
        }
        $reader = app(RadacctLinkReader::class);
        $latest = $reader->latestByUsername(array_keys($allUsernames));
        $historySet = array_flip($reader->usernamesWithAnyHistory(array_keys($allUsernames)));

        $existing = CustomerLinkState::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('subscription_id');

        // --- Fase 1: keputusan dasar per-sub + kumpulkan id kandidat ---
        $plans = [];
        $candidateIds = [];
        foreach ($subs as $sub) {
            $prev = $existing->get($sub->id);
            $cands = $candidatesBySub[$sub->id];
            $primary = $this->primaryUsername($cands, $latest, $historySet);
            $everSeen = $this->everSeen($cands, $historySet);
            $rad = $primary !== null ? ($latest[$primary] ?? null) : null;
            $pppoeUp = $rad !== null && ($rad['pppoe_up'] === true);
            $lastSeen = $this->lastSeen($rad);

            $plan = [
                'sub' => $sub, 'prev' => $prev, 'primary' => $primary, 'rad' => $rad,
                'pppoe_up' => $pppoeUp, 'last_seen' => $lastSeen,
                'status' => null, 'vlan9' => null, 'vlan9_checked' => false,
                'down_detected_at' => $prev?->down_detected_at, 'newly' => false,
                'newly_eligible' => false, 'cpe' => null, 'target_ip' => null, 'nas' => null,
            ];

            $tooOld = ! $pppoeUp && ($lastSeen === null || $lastSeen->lt(now()->subDays($unmonitoredDays)));

            if (! $everSeen || $tooOld) {
                $plan['status'] = LinkStatus::Unmonitored;
                $plan['down_detected_at'] = null;
            } elseif ($pppoeUp) {
                $plan['status'] = LinkStatus::Online;
                $plan['down_detected_at'] = null;
            } elseif ($baseline || $prev === null) {
                // Pertama terlihat down → klasifikasi sekarang (tanpa checking).
                $plan['down_detected_at'] = now();
                $plan['newly_eligible'] = ! $baseline && $lastSeen !== null && $lastSeen->gte(now()->subHours($staleDownHours));
                $candidateIds[] = $sub->id;
            } elseif (in_array($prev->status, [LinkStatus::Online, LinkStatus::Unmonitored], true)) {
                $plan['status'] = LinkStatus::Checking;
                $plan['down_detected_at'] = now();
            } elseif ($prev->status === LinkStatus::Checking) {
                $downAt = $prev->down_detected_at ?? now();
                if (now()->lt($downAt->copy()->addMinutes($grace))) {
                    $plan['status'] = LinkStatus::Checking;
                    $plan['down_detected_at'] = $downAt;
                } else {
                    $plan['down_detected_at'] = $downAt;
                    $plan['newly_eligible'] = $lastSeen !== null && $lastSeen->gte(now()->subHours($staleDownHours));
                    $candidateIds[] = $sub->id;
                }
            } else {
                // Sudah terklasifikasi: cek ulang paling cepat tiap recheck_minutes.
                $lastCheck = $prev->vlan9_checked_at;
                $dueRecheck = $lastCheck === null || $lastCheck->lte(now()->subMinutes($recheckMinutes));
                $plan['down_detected_at'] = $prev->down_detected_at ?? now();
                if ($dueRecheck) {
                    $candidateIds[] = $sub->id;
                } else {
                    $plan['status'] = $prev->status;
                    $plan['vlan9'] = $prev->vlan9_state;
                }
            }

            $plans[$sub->id] = $plan;
        }

        // --- Fase 2: resolve IP target + NAS per kandidat ---
        $probeIps = [];
        $subnets = [];
        $nasById = [];
        foreach ($candidateIds as $subId) {
            [$cpe, $mac, $ip] = $this->mgmtTargetFor($plans[$subId]['sub']);
            $plans[$subId]['cpe'] = $cpe;

            if ($cpe === null || $mac === null) {
                continue; // tanpa MAC → unknown
            }

            $nas = $ip !== null ? $this->probe->nasForManagementIp($ip) : null;
            if ($nas === null) {
                continue;
            }

            $targetIp = $this->probe->leaseAddressByMacCached($nas->id, $mac) ?? $ip;
            if ($targetIp === null) {
                continue;
            }

            $plans[$subId]['target_ip'] = $targetIp;
            $plans[$subId]['nas'] = $nas;
            $nasById[$nas->id] = $nas;
            $probeIps[$targetIp] = true;
            if (! empty($nas->tr069_management_subnet)) {
                $subnets[$nas->tr069_management_subnet] = true;
            }
        }

        $stats = ['probe_calls' => 0, 'probe_ips' => count($probeIps), 'router_logins' => 0, 'arp_pings' => 0];

        // --- Fase 3: probe sidecar (dipotong ≤ probe_batch_size/call karena
        // sidecar membatasi jumlah IP per panggilan; tetap SATU fase probe,
        // nol login router). Defensif: sidecar down/timeout TIDAK boleh
        // menggagalkan siklus — kandidat jatuh ke cadangan router.
        $probeResult = [];
        if ($probeIps !== []) {
            $batchSize = max(1, (int) config('services.outage.probe_batch_size', 100));
            foreach (array_chunk(array_keys($probeIps), $batchSize) as $chunk) {
                try {
                    $resp = $this->sidecar->probe($chunk, array_keys($subnets));
                    foreach (($resp['results'] ?? []) as $ip => $r) {
                        $probeResult[$ip] = $r;
                    }
                } catch (\Throwable $e) {
                    Log::warning('LinkStatusEvaluator: /net/probe gagal, fallback cadangan router: '.$e->getMessage());
                }
                $stats['probe_calls']++;
            }
        }

        // --- Fase 4: non-penjawab → cadangan router per NAS (satu login/NAS) ---
        $nonRespByNas = [];
        foreach ($candidateIds as $subId) {
            $ip = $plans[$subId]['target_ip'];
            if ($ip === null || $plans[$subId]['nas'] === null) {
                continue;
            }
            $pr = $probeResult[$ip] ?? null;
            $up = $pr !== null && (($pr['icmp_ok'] ?? false) === true || ($pr['tcp_ok'] ?? false) === true);
            if ($up) {
                $plans[$subId]['vlan9_resolved'] = 'up';
                $this->recordProbeProfile($plans[$subId]['cpe'], $pr);
            } else {
                $nonRespByNas[$plans[$subId]['nas']->id][$ip] = true;
            }
        }

        $routerResult = [];
        foreach ($nonRespByNas as $nasId => $ipSet) {
            $batch = $this->probe->vlan9ArpProbeBatch($nasById[$nasId], array_keys($ipSet), $maxArpPing);
            $stats['router_logins']++;
            foreach ($batch as $ip => $r) {
                $routerResult[$ip] = $r;
                // Hitung PERCOBAAN arp-ping (sukses 'arp-ping' + gagal 'none'),
                // bukan 'arp' (tak perlu ping) / 'skipped' (kena batas).
                if (in_array($r['via'] ?? '', ['arp-ping', 'none'], true)) {
                    $stats['arp_pings']++;
                }
            }
        }

        // --- Fase 5: VLAN 9 final + status per kandidat ---
        foreach ($candidateIds as $subId) {
            $resolved = $plans[$subId]['vlan9_resolved'] ?? null;
            $ip = $plans[$subId]['target_ip'];

            if ($resolved === 'up') {
                $vlan9 = 'up';
            } elseif ($ip === null || $plans[$subId]['nas'] === null) {
                $vlan9 = 'unknown';
            } else {
                $r = $routerResult[$ip] ?? null;
                if ($r === null) {
                    $vlan9 = 'unknown';           // NAS tak terjangkau
                } elseif ($r['up'] === true) {
                    $vlan9 = 'up';
                } elseif (($r['via'] ?? '') === 'skipped') {
                    $vlan9 = 'defer';
                } else {
                    $vlan9 = 'down';
                }
            }

            $this->applyVlan9($plans[$subId], $vlan9);
        }

        // --- Persist ---
        $newlyTroubled = [];
        $byStatus = [];
        foreach ($plans as $subId => $plan) {
            $this->persist($plan, $tenantId);
            if ($plan['newly']) {
                $newlyTroubled[] = $subId;
            }
            $sv = $plan['status']->value;
            $byStatus[$sv] = ($byStatus[$sv] ?? 0) + 1;
        }

        return [
            'baseline' => $baseline,
            'evaluated' => $subs->count(),
            'newly_troubled' => $newlyTroubled,
            'by_status' => $byStatus,
            'probe_calls' => $stats['probe_calls'],
            'probe_ips' => $stats['probe_ips'],
            'router_logins' => $stats['router_logins'],
            'arp_pings' => $stats['arp_pings'],
        ];
    }

    /**
     * Terapkan hasil VLAN 9 ke plan kandidat (by-ref via array key).
     *
     * @param  array<string, mixed>  $plan
     */
    private function applyVlan9(array &$plan, string $vlan9): void
    {
        $prevStatus = $plan['prev']?->status;
        $wasTrouble = in_array($prevStatus, [LinkStatus::Down, LinkStatus::Suspect], true);

        if ($vlan9 === 'defer') {
            if ($prevStatus !== null && in_array($prevStatus, [LinkStatus::Down, LinkStatus::Suspect, LinkStatus::PppoeIssue], true)) {
                $plan['status'] = $prevStatus;
                $plan['vlan9'] = $plan['prev']->vlan9_state;
            } else {
                $plan['status'] = LinkStatus::Suspect;
                $plan['vlan9'] = Vlan9State::Unknown;
            }
            $plan['vlan9_checked'] = false;

            return;
        }

        $plan['vlan9_checked'] = true;
        if ($vlan9 === 'up') {
            $plan['status'] = LinkStatus::PppoeIssue;
            $plan['vlan9'] = Vlan9State::Up;
        } elseif ($vlan9 === 'down') {
            $plan['status'] = LinkStatus::Down;
            $plan['vlan9'] = Vlan9State::Down;
        } else {
            $plan['status'] = LinkStatus::Suspect;
            $plan['vlan9'] = Vlan9State::Unknown;
        }

        $isTrouble = in_array($plan['status'], [LinkStatus::Down, LinkStatus::Suspect], true);
        $plan['newly'] = $isTrouble && ! $wasTrouble && $plan['newly_eligible'];
    }

    /** @return array{0: ?CpeDevice, 1: ?string, 2: ?string} [cpe, mac, ip] */
    private function mgmtTargetFor(Subscription $sub): array
    {
        $customer = $sub->customer;
        if ($customer === null) {
            return [null, null, null];
        }
        foreach ($customer->cpeDevices as $cpe) {
            if (! empty($cpe->mgmt_mac)) {
                return [$cpe, $cpe->mgmt_mac, $cpe->mgmt_ip_last ?: null];
            }
        }

        return [null, null, null];
    }

    /** @param  array<string, mixed>  $pr */
    private function recordProbeProfile(?CpeDevice $cpe, array $pr): void
    {
        if ($cpe === null) {
            return;
        }
        $attrs = [];
        if (($pr['icmp_ok'] ?? false) === true) {
            $attrs['probe_icmp_ok_at'] = now();
        }
        if (($pr['tcp_ok'] ?? false) === true) {
            $attrs['probe_tcp_ok_at'] = now();
        }
        if ($attrs !== []) {
            $cpe->forceFill($attrs)->save();
        }
    }

    private function primaryUsername(array $cands, array $latest, array $historySet): ?string
    {
        foreach ($cands as $u) {
            if (isset($latest[$u])) {
                return $u;
            }
        }
        foreach ($cands as $u) {
            if (isset($historySet[$u])) {
                return $u;
            }
        }

        return $cands[0] ?? null;
    }

    private function everSeen(array $cands, array $historySet): bool
    {
        foreach ($cands as $u) {
            if (isset($historySet[$u])) {
                return true;
            }
        }

        return false;
    }

    private function lastSeen(?array $rad): ?Carbon
    {
        if ($rad === null) {
            return null;
        }

        return $rad['updated_at'] ?? $rad['started_at'] ?? null;
    }

    /** @param  array<string, mixed>  $plan */
    private function persist(array $plan, int $tenantId): void
    {
        $sub = $plan['sub'];
        $prev = $plan['prev'];
        $status = $plan['status'];
        $pppoeUp = $plan['pppoe_up'];
        $rad = $plan['rad'];

        $prevStatus = $prev?->status;
        $statusChanged = $prevStatus === null || $prevStatus !== $status;
        $prevPppoeUp = $prev?->pppoe_up;
        $pppoeChanged = $prevPppoeUp === null || $prevPppoeUp !== $pppoeUp;

        $attrs = [
            'tenant_id' => $tenantId,
            'customer_id' => $sub->customer_id,
            'pppoe_username' => $plan['primary'],
            'pppoe_up' => $pppoeUp,
            'last_terminate_cause' => $rad['terminate_cause'] ?? ($prev?->last_terminate_cause),
            'nas_ip' => $rad['nas_ip'] ?? ($prev?->nas_ip),
            'nas_port_id' => $rad['nas_port_id'] ?? ($prev?->nas_port_id),
            'status' => $status->value,
            'down_detected_at' => in_array($status, [LinkStatus::Checking, LinkStatus::Down, LinkStatus::Suspect, LinkStatus::PppoeIssue], true)
                ? $plan['down_detected_at']
                : null,
        ];

        if ($pppoeChanged) {
            $attrs['pppoe_changed_at'] = now();
        }
        if ($statusChanged) {
            $attrs['status_since'] = now();
        }
        if ($plan['vlan9_checked'] && $plan['vlan9'] !== null) {
            $attrs['vlan9_state'] = $plan['vlan9'] instanceof Vlan9State ? $plan['vlan9']->value : $plan['vlan9'];
            $attrs['vlan9_checked_at'] = now();
        }

        CustomerLinkState::withoutGlobalScopes()->updateOrCreate(
            ['subscription_id' => $sub->id],
            $attrs,
        );

        if ($statusChanged) {
            OutageLinkTransition::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'subscription_id' => $sub->id,
                'from_status' => $prevStatus?->value,
                'to_status' => $status->value,
                'occurred_at' => now(),
                'reason' => $pppoeUp ? 'pppoe_up' : ($rad['terminate_cause'] ?? null),
            ]);
        }
    }
}
