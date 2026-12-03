<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.1 Outage Engine — pelanggan terdampak per insiden. Tabel ANAK
 * (scoped lewat parent outage_incidents), tanpa tenant_id sendiri.
 */
class OutageIncidentCustomer extends Model
{
    protected $fillable = [
        'incident_id',
        'customer_id',
        'subscription_id',
        'down_at',
        'recovered_at',
    ];

    protected function casts(): array
    {
        return [
            'down_at' => 'datetime',
            'recovered_at' => 'datetime',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(OutageIncident::class, 'incident_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
