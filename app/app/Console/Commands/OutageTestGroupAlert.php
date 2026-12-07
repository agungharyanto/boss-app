<?php

namespace App\Console\Commands;

use App\Enums\OutageGroupState;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Odp;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCounter;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Services\Network\Outage\IncidentLocationService;
use App\Services\Network\Outage\OutageGroupConversationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * v0.10.3 — uji alur alert grup gangguan TANPA pelanggan nyata.
 *
 * Tanpa opsi: membuat SATU insiden TEST (scope area_unknown, scope_label
 * berawalan "TEST", flag held=true supaya TIDAK di-resolve otomatis oleh
 * IncidentCorrelator), melampirkan 1-3 ODP nyata sebagai lokasi contoh
 * (hanya untuk label/link/peta — tanpa pelanggan nyata), lalu memicu satu
 * tick (kirim poll+detail ke grup yang DIPETAKAN untuk outage_group_alert).
 *
 * --resolve  : tutup insiden TEST yang ditahan (held→false, Resolved) lalu
 *              tick → kirim pesan pulih + tutup percakapan.
 * --cleanup  : hapus semua insiden TEST beserta event-nya.
 *
 * Insiden TEST tidak akan ditutup sampai --resolve/--cleanup, jadi vote poll,
 * pengingat T-5, dan perintah SELESAI bisa diuji dari HP tanpa balapan dengan
 * auto-resolve.
 */
class OutageTestGroupAlert extends Command
{
    protected $signature = 'outage:test-group-alert {--tenant=1} {--resolve} {--cleanup} {--odp=}';

    protected $description = 'Buat insiden TEST (ditahan) + alert grup gangguan; --resolve untuk pulih, --cleanup untuk hapus';

    public function handle(OutageGroupConversationService $service, IncidentLocationService $location): int
    {
        $tenantId = (int) $this->option('tenant');

        if ($this->option('cleanup')) {
            return $this->cleanup($tenantId);
        }

        if ($this->option('resolve')) {
            return $this->resolve($tenantId, $service);
        }

        $odpIds = $this->pickExampleOdps($tenantId, $location);

        $code = DB::transaction(function () use ($tenantId) {
            OutageIncidentCounter::firstOrCreate(['tenant_id' => $tenantId], ['next_number' => 1]);
            $c = OutageIncidentCounter::where('tenant_id', $tenantId)->lockForUpdate()->first();
            $n = $c->next_number;
            $c->update(['next_number' => $n + 1]);

            return 'G'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        });

        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'scope_type' => OutageScopeType::AreaUnknown->value,
            'scope_key' => 'test-area-'.$code,
            'scope_label' => 'TEST — Uji Alert Grup Gangguan',
            'location_odp_ids' => $odpIds,
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'held' => true,
            'affected_count' => 3,
            'opened_at' => now(),
            'group_state' => OutageGroupState::None->value,
        ]);

        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'opened',
            'body' => "Insiden TEST {$code} dibuka (uji alert grup, ditahan).",
        ]);

        // v0.10.4 — lampirkan 1-3 pelanggan contoh (nama nyata untuk pratinjau
        // notif pelanggan). Status "down" dianggap benar untuk insiden TEST
        // saja; kiriman notif pelanggan TETAP hanya ke nomor uji, tak pernah ke
        // nomor pelanggan contoh ini.
        $sampleNames = $this->attachExampleCustomers($tenantId, $incident);
        if ($sampleNames !== []) {
            $this->line('Pelanggan contoh (notif pelanggan → nomor uji): '.implode(', ', $sampleNames));
        } else {
            $this->warn('Tidak ada pelanggan ber-subscription untuk contoh notif pelanggan — tahap notif pelanggan tak bisa diuji.');
        }

        $this->info("Insiden TEST dibuat: {$code} (id={$incident->id}, held).");
        $this->line('Lokasi (label): '.$location->label($incident));
        if ($odpIds !== []) {
            $this->line('ODP contoh: '.implode(', ', array_map(fn ($l) => $l['code'], $location->mapLinks($incident))));
        } else {
            $this->warn('Tidak ada ODP ber-GPS+induk untuk lampiran lokasi contoh — label/peta akan minimal.');
        }

        $res = $service->tick($tenantId);

        $incident->refresh();
        $this->info("tick: alert={$res['alerts']} tenant_tanpa_route=".($res['skipped_no_route'] ? '1' : '0'));
        $this->info("group_state insiden sekarang: {$incident->group_state->value}".($incident->group_poll_id ? " (poll_id={$incident->group_poll_id})" : ''));

        if ($res['skipped_no_route']) {
            $this->warn('Route outage_group_alert belum diset / grup nonaktif → TIDAK ada pesan terkirim. Set route di /settings/outage dulu.');
        } elseif ($incident->group_state === OutageGroupState::None) {
            $this->warn('Alert TIDAK terkirim — cek group_alert_enabled (ON?) dan koneksi gateway.');
        } else {
            $this->info("Alert terkirim. Uji dari HP: vote poll, atau ketik \"{$code} YA 60\" / \"{$code} SELESAI\". Setelah selesai: outage:test-group-alert --resolve lalu --cleanup.");
        }

        return self::SUCCESS;
    }

    /**
     * Pilih sampai 3 ODP nyata (ber-GPS + induk) sebagai lokasi contoh,
     * memprioritaskan yang rantainya sampai OLT (wilayah berbeda dari jalur).
     *
     * @return list<int>
     */
    private function pickExampleOdps(int $tenantId, IncidentLocationService $location): array
    {
        if ($this->option('odp')) {
            return collect(explode(',', (string) $this->option('odp')))
                ->map(fn ($x) => (int) trim($x))
                ->filter()
                ->values()
                ->all();
        }

        $odps = Odp::withoutGlobalScopes()->with('parent')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereNotNull('parent_id')
            ->get();

        return $odps
            ->sortByDesc(function (Odp $o) use ($location) {
                // Prioritas: ODP yang rantainya sampai OLT (demo wilayah OLT),
                // lalu yang wilayahnya berbeda dari jalur (bukan ODC tunggal).
                if ($location->oltNameForOdp($o) !== null) {
                    return 2;
                }
                $region = $location->regionForOdp($o);

                return $region !== null && $region !== $location->pathForOdp($o) ? 1 : 0;
            })
            ->take(3)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Lampirkan 1-3 pelanggan contoh (punya subscription, lewat
     * customer_link_states) ke insiden TEST. Mengecualikan pelanggan dilindungi
     * (34/571/572/573). Mengembalikan daftar nama untuk pratinjau.
     *
     * @return list<string>
     */
    private function attachExampleCustomers(int $tenantId, OutageIncident $incident): array
    {
        $protected = [34, 571, 572, 573];

        $states = CustomerLinkState::query()
            ->where('tenant_id', $tenantId)
            ->whereNotIn('customer_id', $protected)
            ->orderBy('customer_id')
            ->limit(3)
            ->get(['customer_id', 'subscription_id']);

        $names = [];
        foreach ($states as $state) {
            $customer = Customer::withoutGlobalScopes()->find($state->customer_id);
            if ($customer === null) {
                continue;
            }

            OutageIncidentCustomer::firstOrCreate(
                ['incident_id' => $incident->id, 'subscription_id' => $state->subscription_id],
                ['customer_id' => $state->customer_id, 'down_at' => now()],
            );
            $names[] = $customer->name;
        }

        if ($names !== []) {
            $incident->forceFill(['affected_count' => count($names)])->save();
        }

        return $names;
    }

    private function resolve(int $tenantId, OutageGroupConversationService $service): int
    {
        $held = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('scope_label', 'like', 'TEST%')
            ->where('held', true)
            ->get();

        if ($held->isEmpty()) {
            $this->warn('Tidak ada insiden TEST yang ditahan untuk di-resolve.');

            return self::SUCCESS;
        }

        foreach ($held as $incident) {
            $incident->update([
                'held' => false,
                'status' => OutageStatus::Resolved->value,
                'resolved_at' => now(),
                'affected_count' => 0,
            ]);
            OutageIncidentEvent::create([
                'incident_id' => $incident->id,
                'occurred_at' => now(),
                'actor_type' => 'system',
                'kind' => 'resolved',
                'body' => "Insiden TEST {$incident->code} di-resolve manual (uji).",
            ]);
            $this->info("Insiden TEST {$incident->code} di-resolve.");
        }

        // tick → processRecoveries mengirim pesan pulih + menutup percakapan.
        $res = $service->tick($tenantId);
        $this->info("tick: pulih dikirim={$res['recoveries']}");

        return self::SUCCESS;
    }

    private function cleanup(int $tenantId): int
    {
        $incidents = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('scope_label', 'like', 'TEST%')
            ->get();

        $n = 0;
        foreach ($incidents as $incident) {
            // v0.10.5 — vote "Tidak ada pekerjaan" bisa memicu pertanyaan sampel
            // (percakapan + jejak notifikasi) → ikut dibersihkan.
            DB::table('outage_customer_conversations')->where('incident_id', $incident->id)->delete();
            DB::table('outage_customer_notifications')->where('incident_id', $incident->id)->delete();
            OutageIncidentEvent::where('incident_id', $incident->id)->delete();
            DB::table('outage_incident_customers')->where('incident_id', $incident->id)->delete();
            $incident->delete();
            $n++;
        }

        $this->info("Dihapus {$n} insiden TEST (beserta event).");

        return self::SUCCESS;
    }
}
