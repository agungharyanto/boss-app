<?php

namespace App\Models;

use App\Enums\DeviceOwnership;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToResellerScope;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use BelongsToResellerScope, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'reseller_id',
        'reseller_package_pricing_id',
        'name',
        'monthly_amount',
        'status',
        'billing_cycle_day',
        'started_at',
        'cancelled_at',
        // v0.12.2 Track A — tanggal jatuh tempo/expired periode berjalan
        // (dari `Expired` mixradius). Lihat migration
        // 2026_09_13_120000_add_expires_at_to_subscriptions_table.
        'expires_at',
        // v0.27.1 — status + sewa perangkat per langganan.
        'device_ownership',
        'device_monthly_rent',
    ];

    protected function casts(): array
    {
        return [
            'monthly_amount' => 'decimal:2',
            'status' => SubscriptionStatus::class,
            'billing_cycle_day' => 'integer',
            'started_at' => 'date',
            'cancelled_at' => 'date',
            'expires_at' => 'date',
            'device_ownership' => DeviceOwnership::class,
            'device_monthly_rent' => 'decimal:2',
        ];
    }

    public function charges(): HasMany
    {
        return $this->hasMany(SubscriptionCharge::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function resellerPackagePricing(): BelongsTo
    {
        return $this->belongsTo(ResellerPackagePricing::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }
}
