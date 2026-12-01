<?php

namespace App\Services\Network\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\Vlan9State;
use App\Models\CustomerLinkState;
use App\Models\OutageLinkTransition;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Support\RadiusUsernameResolver;
use Illuminate\Support\Carbon;

/**
 * v0.10.1 Outage Engine — hitung status koneksi tiap subscription Active per
 * tenant tiap 1 menit. Mesin status disimpan di customer_link_states (satu
 * baris per subscription). Insiden dibentuk terpisah oleh IncidentCorrelator;
 * evaluator ini hanya status + transisi.
 *
 * Aturan (FAKTA AUDIT + spec):
 * - Tak pernah ada sesi radacct → unmonitored.
 * - pppoe up (sesi terbaru terbuka + segar ≤ 20m) → online.
 * - up→down: status checking + catat down_detected_at (mulai grace).
 * - lewat grace & masih down:
 *   - mgmt_mac diketahui → cari lease/IP terkini by MAC → arp-ping → up =
 *     pppoe_issue (tanpa insiden, vlan9=up); tak ada lease/ARP/jawaban = down
 *     (vlan9=down).
 *   - mgmt_mac belum diketahui → suspect bila terminate cause Lost-Carrier,
 *     selain itu pppoe_issue (vlan9 unknown).
 * - kembali up → online.
 * - BASELINE (tenant belum punya satu pun customer_link_states): set status
 *   saja, TANPA fase checking/grace dan TANPA memicu insiden.
 * - tiap perubahan status → 1 baris outage_link_transitions.
 */
class LinkStatusEvaluator
{
    public function __construct(private readonly RouterVlan9Probe $probe) {}

    /**
     * @return array{baseline: bool, evaluated: int, newly_troubled: array<int, int>, by_status: array<string, int>}
     */
    public function evaluateTenant(int $tenantId): array
    {
        $setting = OutageSetting::forTenant($tenantId);

        if (! $setting->outage_enabled) {
            return ['baseline' => false, 'evaluated' => 0, 'newly_troubled' => [], 'by_status' => []];
        }

        $grace = $setting->grace_minutes;

        $baseline = ! CustomerLinkState::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->exists();

        $subs = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', SubscriptionStatus::Active->value)
            ->with(['customer.cpeDevices'])
            ->get();

        // Batch baca radacct: kumpulkan semua username kandidat dulu.
        $candidatesBySub = [];
        $allUsernames = [];
        foreach ($subs as $sub) {
            $customer = $sub->customer;
            $cands = $customer !== null ? RadiusUsernameResolver::candidatesFor($customer) : [];
            $candidatesBySub[$sub->id] = $cands;
            foreach ($cands as $u) {
                $allUsernames[$u] = true;
            }
        }
        $allUsernames = array_keys($allUsernames);

        $reader = app(RadacctLinkReader::class);
        $latest = $reader->latestByUsername($allUsernames);
        $historySet = array_flip($reader->usernamesWithAnyHistory($allUsernames));

        $existing = CustomerLinkState::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get()
            ->keyBy('subscription_id');

        $newlyTroubled = [];
        $byStatus = [];

        foreach ($subs as $sub) {
            $prev = $existing->get($sub->id);
            $cands = $candidatesBySub[$sub->id];

            // Pilih username "primary": yang punya sesi terbaru → yang pernah
            // ada riwayat → kandidat pertama (untuk tampilan).
            $primary = null;
            foreach ($cands as $u) {
                if (isset($latest[$u])) {
                    $primary = $u;
                    break;
                }
            }
            if ($primary === null) {
                foreach ($cands as $u) {
                    if (isset($historySet[$u])) {
                        $primary = $u;
                        break;
                    }
                }
            }
            $primary ??= $cands[0] ?? null;

            $everSeen = false;
            foreach ($cands as $u) {
                if (isset($historySet[$u])) {
                    $everSeen = true;
                    break;
                }
            }

            $rad = $primary !== null ? ($latest[$primary] ?? null) : null;
            $pppoeUp = $rad !== null && $rad['pppoe_up'] === true;

            $computed = $this->computeStatus(
                $sub,
                $prev,
                $baseline,
                $everSeen,
                $pppoeUp,
                $rad,
                $grace,
            );

            $this->persist($sub, $tenantId, $prev, $primary, $pppoeUp, $rad, $computed);

            if ($computed['newly_troubled']) {
                $newlyTroubled[] = $sub->id;
            }

            $statusValue = $computed['status']->value;
            $byStatus[$statusValue] = ($byStatus[$statusValue] ?? 0) + 1;
        }

        return [
            'baseline' => $baseline,
            'evaluated' => $subs->count(),
            'newly_troubled' => $newlyTroubled,
            'by_status' => $byStatus,
        ];
    }

    /**
     * @return array{status: LinkStatus, vlan9_state: Vlan9State, vlan9_checked: bool, down_detected_at: ?Carbon, newly_troubled: bool}
     */
    private function computeStatus(
        Subscription $sub,
        ?CustomerLinkState $prev,
        bool $baseline,
        bool $everSeen,
        bool $pppoeUp,
        ?array $rad,
        int $grace,
    ): array {
        $vlan9 = Vlan9State::Unknown;
        $vlan9Checked = false;

        // Status "target" dari sinyal PPPoE mentah.
        if (! $everSeen) {
            return ['status' => LinkStatus::Unmonitored, 'vlan9_state' => $vlan9, 'vlan9_checked' => false, 'down_detected_at' => null, 'newly_troubled' => false];
        }

        if ($pppoeUp) {
            return ['status' => LinkStatus::Online, 'vlan9_state' => $vlan9, 'vlan9_checked' => false, 'down_detected_at' => null, 'newly_troubled' => false];
        }

        // PPPoE down. Baseline / pertama kali terlihat: klasifikasi langsung
        // tanpa fase checking/grace, dan JANGAN picu insiden.
        if ($baseline || $prev === null) {
            $classified = $this->classifyDown($sub, $rad);

            return [
                'status' => $classified['status'],
                'vlan9_state' => $classified['vlan9_state'],
                'vlan9_checked' => $classified['vlan9_checked'],
                'down_detected_at' => now(),
                'newly_troubled' => false,
            ];
        }

        $prevStatus = $prev->status;

        // Baru saja turun dari online/unmonitored → masuk fase checking.
        if (in_array($prevStatus, [LinkStatus::Online, LinkStatus::Unmonitored], true)) {
            return ['status' => LinkStatus::Checking, 'vlan9_state' => $vlan9, 'vlan9_checked' => false, 'down_detected_at' => now(), 'newly_troubled' => false];
        }

        // Masih checking: tunggu grace.
        if ($prevStatus === LinkStatus::Checking) {
            $downAt = $prev->down_detected_at ?? now();
            $graceOver = now()->greaterThanOrEqualTo($downAt->copy()->addMinutes($grace));

            if (! $graceOver) {
                return ['status' => LinkStatus::Checking, 'vlan9_state' => $vlan9, 'vlan9_checked' => false, 'down_detected_at' => $downAt, 'newly_troubled' => false];
            }

            $classified = $this->classifyDown($sub, $rad);
            $newly = in_array($classified['status'], [LinkStatus::Down, LinkStatus::Suspect], true);

            return [
                'status' => $classified['status'],
                'vlan9_state' => $classified['vlan9_state'],
                'vlan9_checked' => $classified['vlan9_checked'],
                'down_detected_at' => $downAt,
                'newly_troubled' => $newly,
            ];
        }

        // Sudah di status down-ish (down/suspect/pppoe_issue): re-klasifikasi
        // tiap siklus (VLAN 9 bisa berubah). newly_troubled hanya bila
        // transisi dari non-trouble → down/suspect.
        $classified = $this->classifyDown($sub, $rad);
        $wasTrouble = in_array($prevStatus, [LinkStatus::Down, LinkStatus::Suspect], true);
        $isTrouble = in_array($classified['status'], [LinkStatus::Down, LinkStatus::Suspect], true);

        return [
            'status' => $classified['status'],
            'vlan9_state' => $classified['vlan9_state'],
            'vlan9_checked' => $classified['vlan9_checked'],
            'down_detected_at' => $prev->down_detected_at ?? now(),
            'newly_troubled' => $isTrouble && ! $wasTrouble,
        ];
    }

    /**
     * Klasifikasi pelanggan yang PPPoE-nya down lewat grace: cek VLAN 9.
     *
     * @return array{status: LinkStatus, vlan9_state: Vlan9State, vlan9_checked: bool}
     */
    private function classifyDown(Subscription $sub, ?array $rad): array
    {
        $mgmtMac = $this->mgmtMacFor($sub);
        $mgmtIp = $this->mgmtIpFor($sub);

        if ($mgmtMac !== null && $mgmtIp !== null) {
            $nas = $this->probe->nasForManagementIp($mgmtIp);

            if ($nas !== null) {
                // Cari lease/IP terkini by MAC (IP CRU bisa basi).
                $lease = $this->probe->leaseByMac($nas, $mgmtMac);
                $targetIp = $lease['address'] ?? $mgmtIp;

                if ($lease !== null && $targetIp !== null) {
                    // arp-ping 2 percobaan.
                    $up = $this->probe->arpPing($nas, $targetIp) || $this->probe->arpPing($nas, $targetIp);

                    if ($up) {
                        return ['status' => LinkStatus::PppoeIssue, 'vlan9_state' => Vlan9State::Up, 'vlan9_checked' => true];
                    }
                }

                // Tak ada lease / tak ada jawaban arp-ping = down.
                return ['status' => LinkStatus::Down, 'vlan9_state' => Vlan9State::Down, 'vlan9_checked' => true];
            }
        }

        // MAC belum diketahui: suspect bila Lost-Carrier, selain itu
        // pppoe_issue dengan VLAN 9 unknown.
        $cause = $rad['terminate_cause'] ?? null;
        if ($cause === 'Lost-Carrier') {
            return ['status' => LinkStatus::Suspect, 'vlan9_state' => Vlan9State::Unknown, 'vlan9_checked' => false];
        }

        return ['status' => LinkStatus::PppoeIssue, 'vlan9_state' => Vlan9State::Unknown, 'vlan9_checked' => false];
    }

    private function mgmtMacFor(Subscription $sub): ?string
    {
        $customer = $sub->customer;
        if ($customer === null) {
            return null;
        }
        foreach ($customer->cpeDevices as $cpe) {
            if (! empty($cpe->mgmt_mac)) {
                return $cpe->mgmt_mac;
            }
        }

        return null;
    }

    private function mgmtIpFor(Subscription $sub): ?string
    {
        $customer = $sub->customer;
        if ($customer === null) {
            return null;
        }
        foreach ($customer->cpeDevices as $cpe) {
            if (! empty($cpe->mgmt_mac) && ! empty($cpe->mgmt_ip_last)) {
                return $cpe->mgmt_ip_last;
            }
        }

        return null;
    }

    private function persist(
        Subscription $sub,
        int $tenantId,
        ?CustomerLinkState $prev,
        ?string $username,
        bool $pppoeUp,
        ?array $rad,
        array $computed,
    ): void {
        $status = $computed['status'];
        $prevStatus = $prev?->status;
        $statusChanged = $prevStatus === null || $prevStatus !== $status;

        $prevPppoeUp = $prev?->pppoe_up;
        $pppoeChanged = $prevPppoeUp === null || $prevPppoeUp !== $pppoeUp;

        $attrs = [
            'tenant_id' => $tenantId,
            'customer_id' => $sub->customer_id,
            'pppoe_username' => $username,
            'pppoe_up' => $pppoeUp,
            'last_terminate_cause' => $rad['terminate_cause'] ?? ($prev?->last_terminate_cause),
            'nas_ip' => $rad['nas_ip'] ?? ($prev?->nas_ip),
            'nas_port_id' => $rad['nas_port_id'] ?? ($prev?->nas_port_id),
            'status' => $status->value,
            'down_detected_at' => in_array($status, [LinkStatus::Checking, LinkStatus::Down, LinkStatus::Suspect, LinkStatus::PppoeIssue], true)
                ? $computed['down_detected_at']
                : null,
        ];

        if ($pppoeChanged) {
            $attrs['pppoe_changed_at'] = now();
        }
        if ($statusChanged) {
            $attrs['status_since'] = now();
        }
        if ($computed['vlan9_checked']) {
            $attrs['vlan9_state'] = $computed['vlan9_state']->value;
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
