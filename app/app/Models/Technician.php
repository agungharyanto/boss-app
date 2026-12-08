<?php

namespace App\Models;

use App\Enums\TechnicianStatus;
use App\Models\Concerns\BelongsToResellerScope;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\TechnicianFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Technician extends Model
{
    /** @use HasFactory<TechnicianFactory> */
    use BelongsToResellerScope, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'reseller_id',
        'user_id',
        'name',
        'phone',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => TechnicianStatus::class,
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', TechnicianStatus::Active);
    }

    /** v0.10.6 — Wilayah Layanan yang ditangani teknisi ini. */
    public function serviceRegions(): BelongsToMany
    {
        return $this->belongsToMany(ServiceRegion::class, 'technician_service_regions');
    }

    /**
     * v0.10.6 (revisi) — area kerja teknisi per KODE kelurahan resmi
     * (technician_villages → reg_villages). Kunci pencocokan tiket (v0.10.7).
     */
    public function villages(): BelongsToMany
    {
        return $this->belongsToMany(RegVillage::class, 'technician_villages', 'technician_id', 'village_code', 'id', 'code')
            ->withTimestamps();
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    /**
     * v0.12.3 — WorkOrder yang PERNAH di-klaim teknisi ini lewat API.
     * Lihat `WorkOrderTechnician`'s own docblock.
     */
    public function claimedWorkOrders(): BelongsToMany
    {
        return $this->belongsToMany(WorkOrder::class, 'work_order_technicians')
            ->withPivot('claimed_at')
            ->withTimestamps();
    }
}
