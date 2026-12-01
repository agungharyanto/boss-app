<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.1 Outage Engine — pengaturan per tenant (satu baris per tenant,
 * pola WorkOrderDispatchSettings::forTenant). Tanpa BelongsToTenant:
 * dipanggil dari command lintas-tenant tanpa Auth, tenant_id eksplisit.
 */
class OutageSetting extends Model
{
    protected $fillable = [
        'tenant_id',
        'outage_enabled',
        'grace_minutes',
        'mass_min_customers',
        'mass_window_minutes',
        'odp_min_customers',
        'odp_ratio',
        'retention_transition_days',
        'retention_incident_days',
    ];

    protected function casts(): array
    {
        return [
            'outage_enabled' => 'boolean',
            'grace_minutes' => 'integer',
            'mass_min_customers' => 'integer',
            'mass_window_minutes' => 'integer',
            'odp_min_customers' => 'integer',
            'odp_ratio' => 'integer',
            'retention_transition_days' => 'integer',
            'retention_incident_days' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Semua default eksplisit (firstOrCreate tak me-re-SELECT) — pola
     * WorkOrderDispatchSettings::forTenant().
     */
    public static function forTenant(int $tenantId): self
    {
        return static::query()->firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'outage_enabled' => true,
                'grace_minutes' => 4,
                'mass_min_customers' => 5,
                'mass_window_minutes' => 2,
                'odp_min_customers' => 2,
                'odp_ratio' => 50,
                'retention_transition_days' => 30,
                'retention_incident_days' => 180,
            ]
        );
    }
}
