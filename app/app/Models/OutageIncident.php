<?php

namespace App\Models;

use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * v0.10.1 Outage Engine — insiden gangguan. code unik per tenant (G0001).
 */
class OutageIncident extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'code',
        'scope_type',
        'scope_key',
        'scope_label',
        'status',
        'verified',
        'affected_count',
        'opened_at',
        'resolved_at',
        'cause',
        'eta_at',
    ];

    protected function casts(): array
    {
        return [
            'scope_type' => OutageScopeType::class,
            'status' => OutageStatus::class,
            'verified' => 'boolean',
            'affected_count' => 'integer',
            'opened_at' => 'datetime',
            'resolved_at' => 'datetime',
            'eta_at' => 'datetime',
        ];
    }

    public function customers(): HasMany
    {
        return $this->hasMany(OutageIncidentCustomer::class, 'incident_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OutageIncidentEvent::class, 'incident_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
