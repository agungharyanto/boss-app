<?php

namespace App\Models;

use App\Enums\SubscriptionChargeStatus;
use App\Enums\SubscriptionChargeType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.27.1 — tagihan sekali bayar TERTUNDA per langganan (biaya instalasi,
 * pembelian perangkat). Anak billing seperti InvoiceLineItem → BelongsToTenant
 * saja (reseller di-scope via parent subscription, tak ada kolom reseller_id).
 * Baru ditagih ke invoice di v0.27.2.
 */
class SubscriptionCharge extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'customer_id',
        'type',
        'description',
        'amount',
        'status',
        'invoice_id',
        'billed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => SubscriptionChargeType::class,
            'status' => SubscriptionChargeStatus::class,
            'amount' => 'decimal:2',
            'billed_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
