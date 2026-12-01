<?php

namespace App\Models;

use App\Enums\LinkStatus;
use App\Enums\Vlan9State;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.1 Outage Engine — SATU baris per subscription (status koneksi
 * terkini). Ditulis LinkStatusEvaluator (command lintas-tenant tanpa Auth,
 * tenant_id di-set eksplisit); dibaca UI yang auto-scoped lewat
 * BelongsToTenant saat ada Auth.
 */
class CustomerLinkState extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'subscription_id',
        'pppoe_username',
        'pppoe_up',
        'pppoe_changed_at',
        'last_terminate_cause',
        'nas_ip',
        'nas_port_id',
        'vlan9_state',
        'vlan9_checked_at',
        'status',
        'status_since',
        'down_detected_at',
        'current_incident_id',
    ];

    protected function casts(): array
    {
        return [
            'pppoe_up' => 'boolean',
            'pppoe_changed_at' => 'datetime',
            'vlan9_checked_at' => 'datetime',
            'status_since' => 'datetime',
            'down_detected_at' => 'datetime',
            'status' => LinkStatus::class,
            'vlan9_state' => Vlan9State::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function currentIncident(): BelongsTo
    {
        return $this->belongsTo(OutageIncident::class, 'current_incident_id');
    }
}
