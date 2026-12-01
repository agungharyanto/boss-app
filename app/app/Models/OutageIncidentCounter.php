<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * v0.10.1 Outage Engine — counter nomor insiden per tenant (aman konkurensi
 * via lockForUpdate di IncidentCorrelator). Tanpa BelongsToTenant: dipakai
 * dari command lintas-tenant tanpa Auth, tenant_id di-query eksplisit.
 */
class OutageIncidentCounter extends Model
{
    protected $fillable = [
        'tenant_id',
        'next_number',
    ];

    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
        ];
    }
}
