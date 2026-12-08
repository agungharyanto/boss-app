<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.6 — desa/kelurahan yang di-cover sebuah Wilayah Layanan. Tanpa
 * BelongsToTenant (di-scope via parent region + tenant_id eksplisit pada query
 * resolver yang berjalan tanpa Auth). village_name_normalized unik per tenant.
 */
class ServiceRegionVillage extends Model
{
    protected $fillable = [
        'tenant_id',
        'service_region_id',
        'village_name',
        'village_name_normalized',
        'district_name',
    ];

    public function region(): BelongsTo
    {
        return $this->belongsTo(ServiceRegion::class, 'service_region_id');
    }
}
