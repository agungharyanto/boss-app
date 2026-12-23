<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.29.3 — satu nomor keluarga terdaftar untuk seorang pelanggan. Maks 3 per
 * pelanggan ditegakkan di CustomerFamilyNumberService (bukan DB). `phone_number`
 * sudah dinormalisasi 62... Keunikan global antar-nomor-keluarga di DB; keunikan
 * terhadap `customers.phone_number` ditegakkan di service.
 *
 * TIDAK pakai BelongsToTenant — dibaca dari jalur webhook/bot tanpa Auth (sama
 * disiplin WhatsappBotSession/WorkOrderDispatchSettings): query tenant eksplisit.
 */
class CustomerFamilyNumber extends Model
{
    protected $fillable = [
        'tenant_id',
        'customer_id',
        'phone_number',
        'created_by',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
