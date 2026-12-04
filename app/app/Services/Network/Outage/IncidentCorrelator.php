<?php

namespace App\Services\Network\Outage;

use App\Enums\LinkStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\Vlan9State;
use App\Models\CustomerLinkState;
use App\Models\Nas;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCounter;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\VpnWireguardNasBlock;
use App\Services\Network\LibreNmsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * v0.10.1 Outage Engine — korelasi insiden hierarkis NAS > VLAN > ODP >
 * pelanggan. Model rekonsiliasi "desired state": tiap subscription yang
 * troubled (Down/Suspect) diikat ke SATU insiden terbuka pada scope
 * ber-rank tertinggi yang memenuhi syarat; insiden level lebih tinggi
 * menyerap anak (pindah keanggotaan, insiden lama yang kosong di-resolve).
 *
 * BASELINE: tidak membuat insiden apa pun (hanya status, oleh evaluator).
 * Insiden pelanggan individual HANYA dari transisi baru (newly troubled) —
 * mencegah banjir insiden dari pelanggan yang memang sudah offline sejak
 * sebelum engine jalan.
 */
class IncidentCorrelator
{
    /** Ambang rasio NAS-level ("mayoritas sesi NAS basi bersamaan"). */
    private const NAS_RATIO = 0.8;

    public function __construct(private readonly RouterVlan9Probe $probe) {}

    /**
     * @param  array<int, int>  $newlyTroubled  subscription id transisi baru ke trouble
     * @return array{opened: int, resolved: int}
     */
    public function correlateTenant(int $tenantId, array $newlyTroubled, bool $baseline): array
    {
        // Resolve dulu insiden yang anggotanya sudah pulih (berlaku juga saat
        // tidak baseline). Saat baseline tak ada insiden sama sekali.
        $resolved = $this->resolveRecovered($tenantId);

        if ($baseline) {
            return ['opened' => 0, 'resolved' => $resolved];
        }

        $setting = OutageSetting::forTenant($tenantId);

        // v0.10.3 LANGKAH 4 — tinjau ulang insiden NAS terbuka dengan aturan
        // baru; yang tidak lagi memenuhi ditutup (bukan dihapus). Ini juga yang
        // menutup G0080/G0081 (artefak radacct basi x86/MixRadius).
        $resolved += $this->reviewOpenNasIncidents($tenantId, $setting);

        /** @var Collection<int, CustomerLinkState> $troubled */
        $troubled = CustomerLinkState::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', [LinkStatus::Down->value, LinkStatus::Suspect->value])
            ->with(['subscription', 'customer.cpeDevices'])
            ->get()
            ->keyBy('subscription_id');

        $opened = 0;
        $covered = [];

        // ---- NAS level: group by nas_ip (gateway tunnel) ----
        // v0.10.3 LANGKAH 4 — insiden NAS HANYA bila perangkat NAS down di
        // LibreNMS ATAU rasio anggota VLAN 9 DOWN terkonfirmasi sweep ≥ NAS_RATIO.
        // Radacct basi saja (banyak Suspect pppoe_down tanpa VLAN 9 down
        // terkonfirmasi — khas NAS x86 auth MixRadius) TIDAK lagi membuka
        // insiden NAS. Lihat nasIncidentQualifies().
        $monitoredByNas = $this->monitoredCountByNas($tenantId);
        foreach ($this->groupBy($troubled, fn ($ls) => $ls->nas_ip) as $nasIp => $group) {
            if ($nasIp === null || $nasIp === '') {
                continue;
            }
            $monitored = $monitoredByNas[$nasIp] ?? count($group);
            if (count($group) >= $setting->mass_min_customers
                && $this->nasIncidentQualifies($group, (string) $nasIp, $monitored)) {
                $incident = $this->findOrCreateIncident($tenantId, OutageScopeType::Nas, (string) $nasIp, "NAS gateway {$nasIp}", true, $this->vlan9Evidence($group));
                foreach ($group as $ls) {
                    $this->attach($incident, $ls);
                    $covered[$ls->subscription_id] = true;
                }
                $opened += $incident->wasRecentlyCreated ? 1 : 0;
            }
        }

        // ---- VLAN level: group by nas_port_id (uncovered) ----
        $remaining = $troubled->reject(fn ($ls) => isset($covered[$ls->subscription_id]));
        $windowFloor = now()->subMinutes($setting->mass_window_minutes);
        foreach ($this->groupBy($remaining, fn ($ls) => $ls->nas_port_id) as $portId => $group) {
            if ($portId === null || $portId === '') {
                continue;
            }
            $recentDown = array_filter($group, fn ($ls) => $ls->down_detected_at !== null && $ls->down_detected_at->greaterThanOrEqualTo($windowFloor));
            if (count($group) >= $setting->mass_min_customers && count($recentDown) >= $setting->mass_min_customers) {
                $sample = $this->vlan9Evidence($group);
                $incident = $this->findOrCreateIncident($tenantId, OutageScopeType::Vlan, (string) $portId, "VLAN {$portId}", true, $sample);
                foreach ($group as $ls) {
                    $this->attach($incident, $ls);
                    $covered[$ls->subscription_id] = true;
                }
                $opened += $incident->wasRecentlyCreated ? 1 : 0;
            }
        }

        // ---- ODP level: group by odp_ports.subscription_id (uncovered) ----
        $remaining = $troubled->reject(fn ($ls) => isset($covered[$ls->subscription_id]));
        $remainingSubIds = $remaining->pluck('subscription_id')->all();
        if ($remainingSubIds !== []) {
            $portRows = OdpPort::whereIn('subscription_id', $remainingSubIds)->get();
            $odpOfSub = [];
            foreach ($portRows as $p) {
                $odpOfSub[$p->subscription_id] = $p->odp_id;
            }
            $mappedTotalByOdp = OdpPort::whereNotNull('subscription_id')
                ->whereIn('odp_id', array_values(array_unique($odpOfSub)))
                ->selectRaw('odp_id, count(*) as c')
                ->groupBy('odp_id')
                ->pluck('c', 'odp_id')
                ->all();

            $byOdp = [];
            foreach ($remaining as $ls) {
                $odpId = $odpOfSub[$ls->subscription_id] ?? null;
                if ($odpId !== null) {
                    $byOdp[$odpId][] = $ls;
                }
            }
            foreach ($byOdp as $odpId => $group) {
                $mappedTotal = $mappedTotalByOdp[$odpId] ?? count($group);
                $ratio = $mappedTotal > 0 ? (count($group) / $mappedTotal) * 100 : 0;
                if (count($group) >= $setting->odp_min_customers && $ratio >= $setting->odp_ratio) {
                    $odp = Odp::withoutGlobalScopes()->find($odpId);
                    $label = $odp !== null ? ('ODP '.($odp->code ?? $odp->name ?? $odpId)) : "ODP {$odpId}";
                    $incident = $this->findOrCreateIncident($tenantId, OutageScopeType::Odp, (string) $odpId, $label, true);
                    foreach ($group as $ls) {
                        $this->attach($incident, $ls);
                        $covered[$ls->subscription_id] = true;
                    }
                    $opened += $incident->wasRecentlyCreated ? 1 : 0;
                }
            }
        }

        // ---- Area (tak diketahui): ≥ mass_min_customers dugaan down BARU
        // dalam window yang sama tapi TANPA NAS/VLAN/ODP sama → satu insiden
        // area_unknown per tenant (gangguan massal yang topologinya belum
        // terpetakan). Anggota diserap; insiden ber-scope_key stabil 'area'
        // supaya dipakai ulang selama event berlangsung, resolved saat pulih.
        $remaining = $troubled->reject(fn ($ls) => isset($covered[$ls->subscription_id]));
        $recentArea = $remaining->filter(
            fn ($ls) => $ls->down_detected_at !== null && $ls->down_detected_at->greaterThanOrEqualTo($windowFloor)
        );
        if ($recentArea->count() >= $setting->mass_min_customers) {
            $incident = $this->findOrCreateIncident(
                $tenantId,
                OutageScopeType::AreaUnknown,
                'area',
                'Gangguan area (VLAN/ODP belum terpetakan)',
                true,
                ['members' => $recentArea->count(), 'sample' => $recentArea->take(5)->map(fn ($ls) => $ls->customer?->name ?? "Subscription #{$ls->subscription_id}")->values()->all()],
            );
            foreach ($recentArea as $ls) {
                $this->attach($incident, $ls);
                $covered[$ls->subscription_id] = true;
            }
            $opened += $incident->wasRecentlyCreated ? 1 : 0;
        }

        // ---- Customer level: HANYA transisi baru, belum tercakup, belum
        // punya insiden terbuka ----
        foreach ($newlyTroubled as $subId) {
            if (isset($covered[$subId])) {
                continue;
            }
            $ls = $troubled->get($subId);
            if ($ls === null) {
                continue; // sudah pulih di run ini
            }
            if ($ls->current_incident_id !== null && $this->incidentIsOpen($ls->current_incident_id)) {
                continue;
            }
            // v0.10.1 — Down → insiden verified=true. Suspect → insiden
            // (verified=false) HANYA bila Lost-Carrier; suspect selain itu
            // TANPA insiden pelanggan individual (tetap ikut deteksi massal
            // di atas lewat $troubled, tapi tak membuka insiden sendiri).
            $isDown = $ls->status === LinkStatus::Down;
            $isSuspectLostCarrier = $ls->status === LinkStatus::Suspect
                && $ls->last_terminate_cause === 'Lost-Carrier';
            if (! $isDown && ! $isSuspectLostCarrier) {
                continue;
            }
            $customerName = $ls->customer?->name ?? "Subscription #{$subId}";
            $verified = $isDown; // suspect(Lost-Carrier) → belum terverifikasi
            $incident = $this->findOrCreateIncident($tenantId, OutageScopeType::Customer, (string) $subId, $customerName, $verified);
            $this->attach($incident, $ls);
            $opened += $incident->wasRecentlyCreated ? 1 : 0;
        }

        return ['opened' => $opened, 'resolved' => $resolved];
    }

    /**
     * @return array<string, int> nas_ip => jumlah subscription terpantau
     */
    private function monitoredCountByNas(int $tenantId): array
    {
        return CustomerLinkState::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('nas_ip')
            ->whereIn('status', [
                LinkStatus::Online->value, LinkStatus::Down->value, LinkStatus::Suspect->value,
                LinkStatus::PppoeIssue->value, LinkStatus::Checking->value,
            ])
            ->selectRaw('nas_ip, count(*) as c')
            ->groupBy('nas_ip')
            ->pluck('c', 'nas_ip')
            ->all();
    }

    /**
     * @param  Collection<int, CustomerLinkState>  $items
     * @return array<string, array<int, CustomerLinkState>>
     */
    private function groupBy($items, callable $key): array
    {
        $out = [];
        foreach ($items as $ls) {
            $k = $key($ls);
            $out[(string) $k][] = $ls;
        }

        return $out;
    }

    /**
     * v0.10.1 PERBAIKAN EVALUATOR — bukti VLAN 9 untuk meta event pembuka
     * insiden massal, dari vlan9_state yang SUDAH ditentukan evaluator
     * (satu panggilan probe + cadangan router di sana). TIDAK login router
     * lagi di sini — menjaga "≤1 login per NAS per siklus" (evaluator yang
     * pegang akses router). "sampel maks 5" = 5 anggota VLAN 9 down pertama
     * sebagai contoh bukti.
     *
     * @param  array<int, CustomerLinkState>  $group
     * @return array{members: int, vlan9_down: int, vlan9_up: int, vlan9_unknown: int, sample_down: array<int, string>}
     */
    private function vlan9Evidence(array $group): array
    {
        $down = 0;
        $up = 0;
        $unknown = 0;
        $sampleDown = [];
        foreach ($group as $ls) {
            $state = $ls->vlan9_state;
            if ($state === Vlan9State::Down) {
                $down++;
                if (count($sampleDown) < 5) {
                    $sampleDown[] = $ls->customer?->name ?? "Subscription #{$ls->subscription_id}";
                }
            } elseif ($state === Vlan9State::Up) {
                $up++;
            } else {
                $unknown++;
            }
        }

        return [
            'members' => count($group),
            'vlan9_down' => $down,
            'vlan9_up' => $up,
            'vlan9_unknown' => $unknown,
            'sample_down' => $sampleDown,
        ];
    }

    /**
     * v0.10.3 LANGKAH 4 — apakah grup NAS ini layak jadi insiden NAS.
     * TRUE bila: (a) perangkat NAS down di LibreNMS (best-effort), ATAU
     * (b) rasio anggota VLAN 9 DOWN terkonfirmasi sweep (vlan9_state=Down)
     * terhadap seluruh sesi terpantau NAS itu ≥ NAS_RATIO. Suspect
     * pppoe_down tanpa VLAN 9 down terkonfirmasi (radacct basi) TIDAK dihitung.
     *
     * @param  array<int, CustomerLinkState>  $group
     */
    private function nasIncidentQualifies(array $group, string $nasIp, int $monitored): bool
    {
        if ($this->nasDeviceDownInLibreNms($nasIp)) {
            return true;
        }

        if ($monitored <= 0) {
            return false;
        }

        $vlan9Down = 0;
        foreach ($group as $ls) {
            if ($ls->vlan9_state === Vlan9State::Down) {
                $vlan9Down++;
            }
        }

        return ($vlan9Down / $monitored) >= self::NAS_RATIO;
    }

    /**
     * v0.10.3 — cek status perangkat NAS di LibreNMS, BEST-EFFORT. Memetakan
     * nas_ip (gateway tunnel, mis. 172.23.195.2) → VpnWireguardNasBlock →
     * Nas.mikrotik_ip → device LibreNMS (cocokkan hostname/sysName). Semua
     * kegagalan/ketidakcocokan → false (jatuh ke rasio VLAN 9) dan TIDAK PERNAH
     * memecah evaluate (dibungkus try/catch; listDevices() di-cache 45s jadi
     * paling banyak 1 HTTP call per cache window). Butuh NAS ter-onboard di
     * LibreNMS dengan hostname = mikrotik_ip; kalau tidak, OR-path ini silent.
     */
    private function nasDeviceDownInLibreNms(string $nasIp): bool
    {
        try {
            $block = VpnWireguardNasBlock::query()->where('router_ip', $nasIp)->first();
            if ($block === null) {
                return false;
            }

            $nas = Nas::withoutGlobalScopes()->find($block->nas_id);
            if ($nas === null || $nas->mikrotik_ip === null) {
                return false;
            }

            $target = $nas->mikrotik_ip;
            foreach (app(LibreNmsService::class)->listDevices() as $d) {
                if (($d['hostname'] ?? null) === $target || ($d['sys_name'] ?? null) === $target) {
                    return ($d['status'] ?? true) === false;
                }
            }

            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * v0.10.3 LANGKAH 4 — tutup (bukan hapus) insiden NAS terbuka yang tidak
     * lagi memenuhi aturan NAS baru. Idempoten: sekali ditutup tidak lagi
     * `open` jadi tidak diproses ulang. Tidak akan menutup insiden yang BARU
     * dibuka siklus ini (ia memenuhi aturan saat dibuka, aturan yang sama
     * dipakai di sini). Mengembalikan jumlah yang ditutup.
     */
    private function reviewOpenNasIncidents(int $tenantId, OutageSetting $setting): int
    {
        $nasIncidents = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('scope_type', OutageScopeType::Nas->value)
            ->where('status', OutageStatus::Open->value)
            ->get();

        if ($nasIncidents->isEmpty()) {
            return 0;
        }

        $monitoredByNas = $this->monitoredCountByNas($tenantId);
        $closed = 0;

        foreach ($nasIncidents as $incident) {
            $nasIp = (string) $incident->scope_key;

            $members = CustomerLinkState::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('nas_ip', $nasIp)
                ->whereIn('status', [LinkStatus::Down->value, LinkStatus::Suspect->value])
                ->get()
                ->all();

            $monitored = $monitoredByNas[$nasIp] ?? count($members);

            if (! $this->nasIncidentQualifies($members, $nasIp, $monitored)) {
                $this->closeAsInvalidNasRule($incident);
                $closed++;
            }
        }

        return $closed;
    }

    private function closeAsInvalidNasRule(OutageIncident $incident): void
    {
        OutageIncidentCustomer::where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->update(['recovered_at' => now()]);

        CustomerLinkState::withoutGlobalScopes()
            ->where('current_incident_id', $incident->id)
            ->update(['current_incident_id' => null]);

        $incident->update([
            'status' => OutageStatus::Resolved->value,
            'resolved_at' => now(),
            'affected_count' => 0,
        ]);

        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'closed_nas_rule',
            'body' => "Insiden {$incident->code} ditutup: tidak memenuhi aturan NAS baru (butuh perangkat NAS down di LibreNMS atau mayoritas VLAN 9 down terkonfirmasi sweep).",
        ]);
    }

    private function findOrCreateIncident(int $tenantId, OutageScopeType $type, string $key, string $label, bool $verified, ?array $meta = null): OutageIncident
    {
        $existing = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('scope_type', $type->value)
            ->where('scope_key', $key)
            ->where('status', OutageStatus::Open->value)
            ->first();

        if ($existing !== null) {
            $existing->wasRecentlyCreated = false;

            return $existing;
        }

        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'code' => $this->nextCode($tenantId),
            'scope_type' => $type->value,
            'scope_key' => $key,
            'scope_label' => $label,
            'status' => OutageStatus::Open->value,
            'verified' => $verified,
            'affected_count' => 0,
            'opened_at' => now(),
        ]);

        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'opened',
            'body' => "Insiden {$incident->code} dibuka — cakupan {$type->label()}: {$label}.",
            'meta' => $meta,
        ]);

        return $incident;
    }

    /**
     * Ikat subscription ke insiden; pindahkan dari insiden lama bila berbeda
     * (absorpsi hierarki). Insiden lama yang jadi kosong di-resolve.
     */
    private function attach(OutageIncident $incident, CustomerLinkState $ls): void
    {
        if ($ls->current_incident_id === $incident->id) {
            $this->ensureMembership($incident, $ls);

            return;
        }

        $oldId = $ls->current_incident_id;

        $this->ensureMembership($incident, $ls);
        $ls->forceFill(['current_incident_id' => $incident->id])->save();

        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'customer_down',
            'body' => ($ls->customer?->name ?? "Subscription #{$ls->subscription_id}").' terdampak.',
            'meta' => ['subscription_id' => $ls->subscription_id],
        ]);

        if ($oldId !== null && $oldId !== $incident->id) {
            // Lepas dari insiden lama (diserap).
            OutageIncidentCustomer::where('incident_id', $oldId)
                ->where('subscription_id', $ls->subscription_id)
                ->whereNull('recovered_at')
                ->update(['recovered_at' => now()]);
            $this->refreshAffectedCount($oldId);
            $this->resolveIfEmpty($oldId, 'absorbed');
        }

        $this->refreshAffectedCount($incident->id);
    }

    private function ensureMembership(OutageIncident $incident, CustomerLinkState $ls): void
    {
        $row = OutageIncidentCustomer::where('incident_id', $incident->id)
            ->where('subscription_id', $ls->subscription_id)
            ->first();

        if ($row === null) {
            OutageIncidentCustomer::create([
                'incident_id' => $incident->id,
                'customer_id' => $ls->customer_id,
                'subscription_id' => $ls->subscription_id,
                'down_at' => $ls->down_detected_at ?? now(),
                'recovered_at' => null,
            ]);
            $this->refreshAffectedCount($incident->id);
        } elseif ($row->recovered_at !== null) {
            // kambuh: buka lagi keanggotaan
            $row->update(['recovered_at' => null, 'down_at' => $ls->down_detected_at ?? now()]);
            $this->refreshAffectedCount($incident->id);
        }
    }

    private function refreshAffectedCount(int $incidentId): void
    {
        $active = OutageIncidentCustomer::where('incident_id', $incidentId)->whereNull('recovered_at')->count();
        OutageIncident::withoutGlobalScopes()->whereKey($incidentId)->update(['affected_count' => $active]);
    }

    /**
     * Tandai anggota yang sudah pulih (status bukan Down/Suspect) sebagai
     * recovered; insiden yang semua anggotanya pulih → resolved.
     */
    private function resolveRecovered(int $tenantId): int
    {
        $resolvedCount = 0;

        $openIncidents = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', OutageStatus::Open->value)
            ->with('customers')
            ->get();

        foreach ($openIncidents as $incident) {
            // v0.10.3 — insiden UJI yang ditahan tidak di-resolve otomatis
            // (dan affected_count-nya tidak disentuh), supaya Agung sempat
            // menguji alur jawaban grup dari HP.
            if ($incident->held) {
                continue;
            }

            foreach ($incident->customers as $member) {
                if ($member->recovered_at !== null) {
                    continue;
                }
                $ls = CustomerLinkState::withoutGlobalScopes()
                    ->where('subscription_id', $member->subscription_id)
                    ->first();
                $stillTrouble = $ls !== null && in_array($ls->status, [LinkStatus::Down, LinkStatus::Suspect], true);
                if (! $stillTrouble) {
                    $member->update(['recovered_at' => now()]);
                    OutageIncidentEvent::create([
                        'incident_id' => $incident->id,
                        'occurred_at' => now(),
                        'actor_type' => 'system',
                        'kind' => 'customer_recovered',
                        'body' => ($ls?->customer?->name ?? "Subscription #{$member->subscription_id}").' pulih.',
                        'meta' => ['subscription_id' => $member->subscription_id],
                    ]);
                    if ($ls !== null && $ls->current_incident_id === $incident->id) {
                        $ls->forceFill(['current_incident_id' => null])->save();
                    }
                }
            }

            $this->refreshAffectedCount($incident->id);
            if ($this->resolveIfEmpty($incident->id, 'recovered')) {
                $resolvedCount++;
            }
        }

        return $resolvedCount;
    }

    private function resolveIfEmpty(int $incidentId, string $reason): bool
    {
        $active = OutageIncidentCustomer::where('incident_id', $incidentId)->whereNull('recovered_at')->count();
        if ($active > 0) {
            return false;
        }

        $incident = OutageIncident::withoutGlobalScopes()->find($incidentId);
        if ($incident === null || $incident->status === OutageStatus::Resolved) {
            return false;
        }

        // v0.10.3 — pengaman berlapis: insiden UJI yang ditahan tak pernah
        // ditutup via jalur ini walau sampai di sini.
        if ($incident->held) {
            return false;
        }

        $incident->update(['status' => OutageStatus::Resolved->value, 'resolved_at' => now()]);
        OutageIncidentEvent::create([
            'incident_id' => $incidentId,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'resolved',
            'body' => $reason === 'absorbed'
                ? "Insiden {$incident->code} ditutup — seluruh pelanggan diserap insiden lain."
                : "Insiden {$incident->code} selesai — seluruh pelanggan pulih.",
        ]);

        return $reason !== 'absorbed';
    }

    private function incidentIsOpen(int $incidentId): bool
    {
        return OutageIncident::withoutGlobalScopes()
            ->whereKey($incidentId)
            ->where('status', OutageStatus::Open->value)
            ->exists();
    }

    /**
     * Nomor insiden per tenant aman konkurensi (counter row + lockForUpdate),
     * format G0001 — BUKAN MAX()+aggregate (ditolak PostgreSQL, v0.27.1).
     */
    private function nextCode(int $tenantId): string
    {
        return DB::transaction(function () use ($tenantId) {
            OutageIncidentCounter::firstOrCreate(['tenant_id' => $tenantId], ['next_number' => 1]);
            $counter = OutageIncidentCounter::where('tenant_id', $tenantId)->lockForUpdate()->first();
            $n = $counter->next_number;
            $counter->update(['next_number' => $n + 1]);

            return 'G'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        });
    }
}
