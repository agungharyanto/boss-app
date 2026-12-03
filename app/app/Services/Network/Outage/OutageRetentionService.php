<?php

namespace App\Services\Network\Outage;

use App\Enums\OutageStatus;
use App\Models\OutageIncident;
use App\Models\OutageLinkTransition;
use App\Models\OutageSetting;
use App\Models\Tenant;

/**
 * v0.10.1 Outage Engine — retensi: prune outage_link_transitions >
 * retention_transition_days dan insiden resolved > retention_incident_days
 * (anak ikut terhapus lewat FK cascade). Per tenant (ambil ambang dari
 * OutageSetting). Harian.
 */
class OutageRetentionService
{
    /**
     * @return array{transitions_deleted: int, incidents_deleted: int}
     */
    public function prune(): array
    {
        $transitionsDeleted = 0;
        $incidentsDeleted = 0;

        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $setting = OutageSetting::forTenant($tenantId);

            $transitionsDeleted += OutageLinkTransition::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('occurred_at', '<', now()->subDays($setting->retention_transition_days))
                ->delete();

            $incidentsDeleted += OutageIncident::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', OutageStatus::Resolved->value)
                ->whereNotNull('resolved_at')
                ->where('resolved_at', '<', now()->subDays($setting->retention_incident_days))
                ->delete();
        }

        return [
            'transitions_deleted' => $transitionsDeleted,
            'incidents_deleted' => $incidentsDeleted,
        ];
    }
}
