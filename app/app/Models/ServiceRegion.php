<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * v0.10.6 — master "Wilayah Layanan" per tenant (nama + daftar desa yang
 * di-cover). Auto-scoped BelongsToTenant (dikelola admin lewat UI).
 */
class ServiceRegion extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name'];

    public function villages(): HasMany
    {
        return $this->hasMany(ServiceRegionVillage::class);
    }

    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(Technician::class, 'technician_service_regions');
    }
}
