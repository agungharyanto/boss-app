<?php

namespace App\Console\Commands;

use App\Enums\OutageGroupState;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCounter;
use App\Models\OutageIncidentEvent;
use App\Services\Network\Outage\OutageGroupConversationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * v0.10.3 — uji alur alert grup gangguan TANPA pelanggan nyata. Membuat satu
 * insiden TEST (scope area_unknown, scope_label berawalan "TEST"), lalu
 * memicu satu tick percakapan grup (akan mengirim poll+detail ke grup yang
 * DIPETAKAN untuk outage_group_alert, bila saklar ON + route ada). --cleanup
 * menghapus semua insiden TEST beserta event-nya.
 */
class OutageTestGroupAlert extends Command
{
    protected $signature = 'outage:test-group-alert {--tenant=1} {--cleanup}';

    protected $description = 'Buat insiden TEST dan picu alert grup gangguan (atau --cleanup untuk menghapus insiden TEST)';

    public function handle(OutageGroupConversationService $service): int
    {
        $tenantId = (int) $this->option('tenant');

        if ($this->option('cleanup')) {
            return $this->cleanup($tenantId);
        }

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
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'affected_count' => 3,
            'opened_at' => now(),
            'group_state' => OutageGroupState::None->value,
        ]);

        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'opened',
            'body' => "Insiden TEST {$code} dibuka (uji alert grup).",
        ]);

        $this->info("Insiden TEST dibuat: {$code} (id={$incident->id}).");

        $res = $service->tick($tenantId);

        $incident->refresh();
        $this->info("tick: alert={$res['alerts']} tenant_tanpa_route=".($res['skipped_no_route'] ? '1' : '0'));
        $this->info("group_state insiden sekarang: {$incident->group_state->value}".($incident->group_poll_id ? " (poll_id={$incident->group_poll_id})" : ''));

        if ($res['skipped_no_route']) {
            $this->warn('Route outage_group_alert belum diset / grup nonaktif → TIDAK ada pesan terkirim. Set route di /settings/outage dulu.');
        } elseif ($incident->group_state === OutageGroupState::None) {
            $this->warn('Alert TIDAK terkirim — cek group_alert_enabled (ON?) dan koneksi gateway.');
        } else {
            $this->info("Alert terkirim. Uji dari HP: vote poll, atau ketik \"{$code} YA 60\" / \"{$code} SELESAI\" di grup.");
        }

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
            OutageIncidentEvent::where('incident_id', $incident->id)->delete();
            DB::table('outage_incident_customers')->where('incident_id', $incident->id)->delete();
            $incident->delete();
            $n++;
        }

        $this->info("Dihapus {$n} insiden TEST (beserta event).");

        return self::SUCCESS;
    }
}
