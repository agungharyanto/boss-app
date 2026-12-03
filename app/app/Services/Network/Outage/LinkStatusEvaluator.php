<?php

namespace App\Services\Network\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\Tr069Root;
use App\Enums\Vlan9State;
use App\Models\CpeDevice;
use App\Models\CustomerLinkState;
use App\Models\OutageLinkTransition;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Services\Network\GenieAcsClientService;
use App\Services\Network\OltSidecarClient;
use App\Support\RadiusUsernameResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.1 Outage Engine (PERBAIKAN EVALUATOR 2) — status koneksi tiap
 * subscription Active per tenant tiap menit. Insiden dibentuk terpisah oleh
 * IncidentCorrelator.
 *
 * URUTAN CEK VLAN 9 (hindari login router sebisa mungkin):
 *  1. SATU /net/probe (olt-sidecar) untuk semua kandidat — ICMP + TCP ke
 *     PORT ConnectionRequestURL modem (mayoritas 58000, bukan 7547).
 *     menjawab → up (source=probe).
 *  2. yang diam → connection request GenieACS paralel (HTTP 5s, NBI internal
 *     ±2s, BUKAN Sleep 90s; maks per siklus). HTTP 200 (device Inform) →
 *     up (source=tr069). Task getParameterValues ringan, 202 dihapus.
 *  3. HANYA yang gagal 1 DAN 2 DAN status BELUM down → SATU sesi API per NAS:
 *     lease by mgmt_mac/ip + ARP + arp-ping (maks per siklus). ARP complete →
 *     up (source=arp); arp-ping → up (source=arp-ping)/down. mgmt_mac
 *     dipelajari dari lease yang cocok. Pelanggan yang SUDAH down dicek ulang
 *     HANYA lewat 1-2 (tanpa router).
 *  - Status terklasifikasi dicek ulang paling cepat tiap recheck_minutes
 *    (vlan9_checked_at). vlan9_source disimpan.
 *
 * ATURAN KLASIFIKASI: sesi radacct >unmonitored_after_days (tak up)/tak
 * pernah → unmonitored; up→online; down dalam grace→checking; lewat grace:
 * VLAN 9 up→pppoe_issue, down terkonfirmasi→down, unknown→suspect. Baseline
 * tanpa insiden; transisi yang saat pertama terlihat sudah down
 * >stale_down_hours → newly_troubled=false.
 */
class LinkStatusEvaluator
{
    public function __construct(
        private readonly RouterVlan9Probe $probe,
        private readonly OltSidecarClient $sidecar,
        private readonly GenieAcsClientService $genieAcs,
        private readonly LinkStatusResolver $resolver,
        private readonly OutageSelfCheckService $selfCheck,
    ) {}

    /**
     * @return array{baseline: bool, evaluated: int, newly_troubled: array<int, int>, by_status: array<string, int>, probe_calls: int, probe_ips: int, cr_calls: int, router_logins: int, arp_pings: int}
     */
    public function evaluateTenant(int $tenantId, string $mode = 'evaluate'): array
    {
        $sweep = $mode === 'sweep';
        $setting = OutageSetting::forTenant($tenantId);

        $empty = ['baseline' => false, 'evaluated' => 0, 'newly_troubled' => [], 'by_status' => [], 'probe_calls' => 0, 'probe_ips' => 0, 'cr_calls' => 0, 'router_logins' => 0, 'arp_pings' => 0, 'selfcheck' => []];
        if (! $setting->outage_enabled) {
            return $empty;
        }

        $grace = $setting->grace_minutes;
        $recheckMinutes = (int) config('services.outage.recheck_minutes', 15);
        $unmonitoredDays = (int) config('services.outage.unmonitored_after_days', 7);
        $staleDownHours = (int) config('services.outage.stale_down_hours', 24);
        $maxArpPing = (int) config('services.outage.max_arp_ping', 20);
        $maxCr = (int) config('services.outage.max_connection_request', 20);
        // Sweep pakai timeout CR lebih longgar (default 10s) demi dapat 200
        // fresh; evaluate tetap 5s (liveness cepat).
        $crTimeout = $sweep
            ? (int) $setting->cr_timeout_seconds
            : (int) config('services.outage.connection_request_timeout', 5);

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

        // --- Fase 1: keputusan dasar + kumpulkan kandidat (perlu cek VLAN 9) ---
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
                'status' => null, 'vlan9' => null, 'vlan9_checked' => false, 'vlan9_source' => $prev?->vlan9_source,
                'down_detected_at' => $prev?->down_detected_at, 'newly' => false, 'newly_eligible' => false,
                'cpe' => null, 'probe_ip' => null, 'probe_port' => 7547, 'nas' => null,
                'genieacs_id' => null, 'root' => Tr069Root::InternetGatewayDevice->value, 'mgmt_mac' => null,
                'allow_router' => true, 'resolved' => null,
                'ever_seen' => $everSeen, 'too_old' => false,
                'last_vlan9_up_at' => $prev?->last_vlan9_up_at, 'vlan9_fail_count' => (int) ($prev?->vlan9_fail_count ?? 0),
                'sc' => null,
            ];

            $tooOld = ! $pppoeUp && ($lastSeen === null || $lastSeen->lt(now()->subDays($unmonitoredDays)));
            $plan['too_old'] = $tooOld;

            if (! $everSeen || $tooOld) {
                $plan['status'] = LinkStatus::Unmonitored;
                $plan['down_detected_at'] = null;
            } elseif ($pppoeUp) {
                $plan['status'] = LinkStatus::Online;
                $plan['down_detected_at'] = null;
            } elseif ($baseline || $prev === null) {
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
                // Sudah terklasifikasi (pppoe_issue/down/suspect).
                $lastCheck = $prev->vlan9_checked_at;
                $dueRecheck = $lastCheck === null || $lastCheck->lte(now()->subMinutes($recheckMinutes));
                $plan['down_detected_at'] = $prev->down_detected_at ?? now();
                if ($dueRecheck) {
                    // down → hanya langkah 1-2 (tanpa router).
                    $plan['allow_router'] = $prev->status !== LinkStatus::Down;
                    $candidateIds[] = $sub->id;
                } else {
                    $plan['status'] = $prev->status;
                    $plan['vlan9'] = $prev->vlan9_state;
                }
            }

            $plans[$sub->id] = $plan;
        }

        // SWEEP: probe VLAN 9 SEMUA pelanggan ber-CRU (penentu Down), bukan hanya
        // yang radacct-down. Jadikan semua sub kandidat + paksa recheck; yang
        // tanpa CRU → probe_ip null → vlan9 null → resolver pertahankan status
        // radacct. Router HANYA untuk dugaan down BARU (prev bukan Down).
        if ($sweep) {
            foreach ($subs as $sub) {
                if (! in_array($sub->id, $candidateIds, true)) {
                    $candidateIds[] = $sub->id;
                    $plans[$sub->id]['status'] = null;
                    $plans[$sub->id]['allow_router'] = ($plans[$sub->id]['prev']?->status) !== LinkStatus::Down;
                }
            }
        }

        // --- Fase 2: resolve target (CRU ip+port dari GenieACS, fallback mgmt_ip_last) ---
        $this->resolveTargets($candidateIds, $plans);

        $stats = ['probe_calls' => 0, 'probe_ips' => 0, 'cr_calls' => 0, 'router_logins' => 0, 'arp_pings' => 0];
        $subnets = $this->probe->managementSubnets();

        // --- Fase 3: SATU fase probe sidecar (dipotong ≤ batch) ---
        $probeTargets = [];
        foreach ($candidateIds as $subId) {
            $ip = $plans[$subId]['probe_ip'];
            if ($ip !== null) {
                $probeTargets[$subId] = ['ip' => $ip, 'port' => $plans[$subId]['probe_port']];
            }
        }
        $stats['probe_ips'] = count($probeTargets);
        $probeResult = $this->runProbe(array_values($probeTargets), $subnets, $stats);

        foreach ($candidateIds as $subId) {
            $ip = $plans[$subId]['probe_ip'];
            $pr = $ip !== null ? ($probeResult[$ip] ?? null) : null;
            if ($pr !== null && (($pr['icmp_ok'] ?? false) === true || ($pr['tcp_ok'] ?? false) === true)) {
                $plans[$subId]['resolved'] = 'up';
                $plans[$subId]['vlan9_source'] = 'probe';
                $this->recordProbeProfile($plans[$subId]['cpe'], $pr);
            }
        }

        // --- Fase 4: connection request GenieACS (silent, punya genieacs_id, cap) ---
        $crItems = [];
        foreach ($candidateIds as $subId) {
            if ($plans[$subId]['resolved'] !== null) {
                continue;
            }
            if ($plans[$subId]['genieacs_id'] === null) {
                continue;
            }
            if (count($crItems) >= $maxCr) {
                break;
            }
            $crItems[$subId] = ['device_id' => $plans[$subId]['genieacs_id'], 'root' => $plans[$subId]['root']];
        }
        if ($crItems !== []) {
            $crResult = $this->genieAcs->connectionRequestProbe(array_values($crItems), $crTimeout);
            $stats['cr_calls'] = count($crItems);
            foreach ($crItems as $subId => $it) {
                $r = $crResult[$it['device_id']] ?? null;
                if ($r !== null && ($r['up'] ?? false) === true) {
                    $plans[$subId]['resolved'] = 'up';
                    $plans[$subId]['vlan9_source'] = 'tr069';
                }
            }
        }

        // --- Fase 5: cadangan router (gagal 1&2, allow_router, ada NAS) ---
        $byNas = [];
        foreach ($candidateIds as $subId) {
            if ($plans[$subId]['resolved'] !== null) {
                continue;
            }
            if (! $plans[$subId]['allow_router'] || $plans[$subId]['nas'] === null) {
                continue;
            }
            $byNas[$plans[$subId]['nas']->id][] = $subId;
        }
        foreach ($byNas as $nasId => $subIds) {
            $nas = null;
            $items = [];
            foreach ($subIds as $subId) {
                $nas ??= $plans[$subId]['nas'];
                $items[] = ['key' => $subId, 'mac' => $plans[$subId]['mgmt_mac'], 'ip' => $plans[$subId]['probe_ip']];
            }
            $backup = $this->probe->vlan9RouterBackup($nas, $items, $maxArpPing);
            $stats['router_logins']++;
            foreach ($subIds as $subId) {
                $r = $backup[$subId] ?? null;
                if ($r === null) {
                    continue; // router tak terjangkau → unknown (fase 6)
                }
                $via = $r['via'] ?? '';
                if ($via === 'arp-ping') {
                    $stats['arp_pings']++;
                }
                $this->learnMacFromLease($plans[$subId]['cpe'], $r);
                if ($r['up'] === true) {
                    $plans[$subId]['resolved'] = 'up';
                    $plans[$subId]['vlan9_source'] = ($via === 'arp') ? 'arp' : 'arp-ping';
                } elseif ($via === 'skipped') {
                    $plans[$subId]['resolved'] = 'defer';
                } elseif ($via === 'arp-ping') {
                    // arp-ping dicoba tapi tak dijawab → down terkonfirmasi.
                    $plans[$subId]['resolved'] = 'down';
                    $plans[$subId]['vlan9_source'] = 'arp-ping';
                }
                // via='none' (tak ada target di lease & $item['ip']) → biarkan
                // null → suspect (unknown) di fase 6.
            }
        }

        // --- Fase 6: status final per kandidat (resolver = sumber logika tunggal) ---
        foreach ($candidateIds as $subId) {
            $this->applyResolution($plans[$subId]);
        }

        // --- Fase 7: self-check PPPoE (HANYA mode evaluate, selfcheck_mode != off) ---
        $sc = ['verified' => 0, 'external' => 0, 'issue' => 0, 'manual' => 0, 'repaired' => 0, 'simulated' => 0, 'cr' => 0];
        if (! $sweep && $setting->selfcheck_mode !== 'off') {
            $budget = (int) config('services.outage.selfcheck_max_per_cycle', 20);
            foreach ($plans as $subId => $plan) {
                if ($budget <= 0) {
                    break;
                }
                $status = $plan['status'];
                if (! in_array($status, [LinkStatus::PppoeCheck, LinkStatus::PppoeIssue, LinkStatus::OnlineExternal, LinkStatus::SelfcheckManual], true)) {
                    continue;
                }
                $prev = $plan['prev'];
                $due = $status === LinkStatus::PppoeCheck
                    || ($prev?->selfcheck_state === 'repaired_pending_verify')
                    || $prev?->pppoe_verified_at === null
                    || $prev->pppoe_verified_at->lte(now()->subMinutes($recheckMinutes));
                if (! $due) {
                    continue;
                }
                $cpe = $plan['cpe'] ?? $this->mgmtTargetFor($plan['sub']);
                if ($cpe === null || empty($cpe->genieacs_device_id)) {
                    continue; // tak bisa baca modem via CR
                }
                $customer = $plan['sub']->customer;
                if ($customer === null) {
                    continue;
                }
                $res = $this->selfCheck->process(
                    $tenantId,
                    $plan['sub'],
                    $customer,
                    $cpe,
                    ['prev' => $prev, 'pppoe_up' => $plan['pppoe_up'], 'in_mass_incident' => $prev?->current_incident_id !== null],
                    $setting,
                    null,
                );
                $used = (int) ($res['cr_used'] ?? 0);
                $budget -= $used;
                $sc['cr'] += $used;
                if (isset($res['status'])) {
                    $plans[$subId]['status'] = $res['status'];
                }
                $plans[$subId]['sc'] = $res;
                $this->tallySelfCheck($sc, $res['status'] ?? $status);
            }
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
            'cr_calls' => $stats['cr_calls'],
            'router_logins' => $stats['router_logins'],
            'arp_pings' => $stats['arp_pings'],
            'selfcheck' => $sc,
        ];
    }

    /** @param  array<string, int>  $sc  (by-ref) */
    private function tallySelfCheck(array &$sc, LinkStatus $status): void
    {
        $sc['verified']++;
        match ($status) {
            LinkStatus::OnlineExternal => $sc['external']++,
            LinkStatus::PppoeIssue => $sc['issue']++,
            LinkStatus::SelfcheckManual => $sc['manual']++,
            default => null,
        };
    }

    /**
     * Isi cpe/genieacs_id/root/mgmt_mac/probe_ip/probe_port/nas per kandidat.
     * IP+port target probe = host:port ConnectionRequestURL terbaru (GenieACS),
     * cadangan mgmt_ip_last + port 7547.
     *
     * @param  array<int, int>  $candidateIds
     * @param  array<int, array<string, mixed>>  $plans  (by-ref)
     */
    private function resolveTargets(array $candidateIds, array &$plans): void
    {
        $genieIds = [];
        foreach ($candidateIds as $subId) {
            $cpe = $this->mgmtTargetFor($plans[$subId]['sub']);
            $plans[$subId]['cpe'] = $cpe;
            if ($cpe === null) {
                continue;
            }
            $plans[$subId]['mgmt_mac'] = $cpe->mgmt_mac ?: null;
            $plans[$subId]['root'] = ($cpe->tr069_root instanceof Tr069Root ? $cpe->tr069_root : Tr069Root::InternetGatewayDevice)->value;
            if (! empty($cpe->genieacs_device_id)) {
                $plans[$subId]['genieacs_id'] = $cpe->genieacs_device_id;
                $genieIds[$cpe->genieacs_device_id] = true;
            }
        }

        // Satu GET GenieACS untuk CRU semua kandidat.
        $cruByDevice = [];
        if ($genieIds !== []) {
            try {
                $devices = $this->genieAcs->queryDevices(
                    ['_id' => ['$in' => array_keys($genieIds)]],
                    ['_id', 'InternetGatewayDevice.ManagementServer.ConnectionRequestURL', 'Device.ManagementServer.ConnectionRequestURL'],
                );
                foreach ($devices as $d) {
                    $id = $d['_id'] ?? null;
                    if ($id === null) {
                        continue;
                    }
                    $cruByDevice[$id] = $this->extractCru($d);
                }
            } catch (\Throwable $e) {
                Log::warning('LinkStatusEvaluator: query CRU GenieACS gagal: '.$e->getMessage());
            }
        }

        foreach ($candidateIds as $subId) {
            $cpe = $plans[$subId]['cpe'];
            if ($cpe === null) {
                continue;
            }
            $cru = $plans[$subId]['genieacs_id'] !== null ? ($cruByDevice[$plans[$subId]['genieacs_id']] ?? null) : null;
            $ip = $cru['ip'] ?? ($cpe->mgmt_ip_last ?: null);
            $port = $cru['port'] ?? 7547;
            $plans[$subId]['probe_ip'] = $ip;
            $plans[$subId]['probe_port'] = $port;
            if ($ip !== null) {
                $plans[$subId]['nas'] = $this->probe->nasForManagementIp($ip);
            }
        }
    }

    /**
     * @param  array<int, array{ip: string, port: int}>  $targets
     * @param  array<int, string>  $subnets
     * @param  array<string, int>  $stats  (by-ref)
     * @return array<string, array<string, mixed>> keyed by ip
     */
    private function runProbe(array $targets, array $subnets, array &$stats): array
    {
        if ($targets === []) {
            return [];
        }
        $batchSize = max(1, (int) config('services.outage.probe_batch_size', 100));
        $result = [];
        foreach (array_chunk($targets, $batchSize) as $chunk) {
            try {
                $resp = $this->sidecar->probe($chunk, $subnets);
                foreach (($resp['results'] ?? []) as $ip => $r) {
                    $result[$ip] = $r;
                }
            } catch (\Throwable $e) {
                Log::warning('LinkStatusEvaluator: /net/probe gagal, fallback CR/router: '.$e->getMessage());
            }
            $stats['probe_calls']++;
        }

        return $result;
    }

    /**
     * v0.10.2 — status final kandidat via LinkStatusResolver (sumber logika
     * tunggal). Pemetaan hasil VLAN 9 → sinyal resolver + pelacakan
     * last_vlan9_up_at/vlan9_fail_count.
     *
     * @param  array<string, mixed>  $plan  (by-ref)
     */
    private function applyResolution(array &$plan): void
    {
        $resolved = $plan['resolved'];
        $prevStatus = $plan['prev']?->status;
        $wasTrouble = in_array($prevStatus, [LinkStatus::Down, LinkStatus::Suspect], true);

        // 'defer' (kena batas arp-ping) — pertahankan status lama, jangan
        // update fakta VLAN 9 / checked_at.
        if ($resolved === 'defer') {
            if ($prevStatus !== null && $prevStatus->isTrouble()) {
                $plan['status'] = $prevStatus;
                $plan['vlan9'] = $plan['prev']->vlan9_state;
            } else {
                $plan['status'] = LinkStatus::Suspect;
                $plan['vlan9'] = Vlan9State::Unknown;
            }

            return;
        }

        // Petakan hasil fase 3-5 ke sinyal VLAN 9 untuk resolver.
        $vlan9Signal = match ($resolved) {
            'up' => 'up',
            'down' => 'down',
            default => (! $plan['allow_router'] && $prevStatus === LinkStatus::Down) ? 'down' : 'unknown',
        };

        $plan['status'] = $this->resolver->classify([
            'ever_seen' => (bool) $plan['ever_seen'],
            'pppoe_up' => (bool) $plan['pppoe_up'],
            'too_old' => (bool) $plan['too_old'],
            'vlan9' => $vlan9Signal,
            'prev_status' => $prevStatus,
            'in_grace' => false,
        ]);
        $plan['vlan9'] = match ($vlan9Signal) {
            'up' => Vlan9State::Up,
            'down' => Vlan9State::Down,
            default => Vlan9State::Unknown,
        };
        $plan['vlan9_checked'] = true;

        if ($vlan9Signal === 'up') {
            $plan['last_vlan9_up_at'] = now();
            $plan['vlan9_fail_count'] = 0;
        } elseif ($vlan9Signal === 'down') {
            $plan['vlan9_fail_count'] = (int) ($plan['prev']?->vlan9_fail_count ?? 0) + 1;
        } elseif ($plan['vlan9_source'] === null || ! in_array($plan['vlan9_source'], ['probe', 'tr069', 'arp', 'arp-ping'], true)) {
            $plan['vlan9_source'] = null;
        }

        // Insiden hanya untuk Down/Suspect (pppoe_issue ditangani self-check).
        $isTrouble = in_array($plan['status'], [LinkStatus::Down, LinkStatus::Suspect], true);
        $plan['newly'] = $isTrouble && ! $wasTrouble && $plan['newly_eligible'];
    }

    private function mgmtTargetFor(Subscription $sub): ?CpeDevice
    {
        $customer = $sub->customer;
        if ($customer === null) {
            return null;
        }
        // Prioritas: CPE dengan genieacs_device_id (untuk CRU + CR); selain
        // itu yang punya mgmt_mac.
        $withGenie = $customer->cpeDevices->first(fn ($c) => ! empty($c->genieacs_device_id));
        if ($withGenie !== null) {
            return $withGenie;
        }

        return $customer->cpeDevices->first(fn ($c) => ! empty($c->mgmt_mac));
    }

    /** @return array{ip: ?string, port: ?int}|null */
    private function extractCru(array $device): ?array
    {
        foreach (['InternetGatewayDevice', 'Device'] as $root) {
            $url = $device[$root]['ManagementServer']['ConnectionRequestURL']['_value'] ?? null;
            if (is_string($url) && preg_match('#https?://(\d+\.\d+\.\d+\.\d+)(?::(\d+))?#', $url, $m) === 1) {
                return ['ip' => $m[1], 'port' => isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null];
            }
        }

        return null;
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

    /**
     * Pelajari mgmt_mac/mgmt_ip_last dari lease yang cocok di sesi router
     * (langkah 2.3) — hanya bila ada, tak menimpa dengan kosong.
     *
     * @param  array{lease_ip?: ?string, lease_mac?: ?string}  $backupResult
     */
    private function learnMacFromLease(?CpeDevice $cpe, array $backupResult): void
    {
        if ($cpe === null) {
            return;
        }
        $attrs = [];
        $mac = $backupResult['lease_mac'] ?? null;
        $ip = $backupResult['lease_ip'] ?? null;
        if ($mac !== null && strtoupper($mac) !== strtoupper((string) $cpe->mgmt_mac)) {
            $attrs['mgmt_mac'] = strtoupper($mac);
            $attrs['mgmt_mac_learned_at'] = now();
        }
        if ($ip !== null && $ip !== $cpe->mgmt_ip_last) {
            $attrs['mgmt_ip_last'] = $ip;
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
            'down_detected_at' => in_array($status, [LinkStatus::Checking, LinkStatus::Down, LinkStatus::Suspect, LinkStatus::PppoeIssue, LinkStatus::PppoeCheck, LinkStatus::SelfcheckManual], true)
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
            $attrs['vlan9_source'] = $plan['vlan9_source'];
            if (array_key_exists('last_vlan9_up_at', $plan)) {
                $attrs['last_vlan9_up_at'] = $plan['last_vlan9_up_at'];
            }
            $attrs['vlan9_fail_count'] = (int) ($plan['vlan9_fail_count'] ?? 0);
        }

        // v0.10.2 — field self-check (bila Fase 7 jalan untuk plan ini).
        if (is_array($plan['sc'] ?? null)) {
            foreach (['pppoe_source', 'pppoe_verified_at', 'pppoe_modem_status', 'selfcheck_state', 'selfcheck_attempts', 'selfcheck_last_attempt_at'] as $k) {
                if (array_key_exists($k, $plan['sc'])) {
                    $attrs[$k] = $plan['sc'][$k];
                }
            }
        } elseif ($pppoeUp) {
            // Kembali up via radacct → sumber radacct, bersihkan state self-check.
            $attrs['pppoe_source'] = 'radacct';
            if ($prev?->selfcheck_state !== null) {
                $attrs['selfcheck_state'] = null;
                $attrs['selfcheck_attempts'] = 0;
            }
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
