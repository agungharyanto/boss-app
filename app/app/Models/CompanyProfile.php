<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.19.1 — Profil Perusahaan per tenant (singleton, `tenant_id` unique).
 *
 * TIDAK pakai `BelongsToTenant` — CompanyProfileService me-resolve nilai
 * (termasuk untuk konsumen non-request seperti cetak invoice / persyaratan
 * WO nanti) dengan `tenant_id` eksplisit, bukan mengandalkan `Auth::check()`
 * — sama disiplin WorkOrderDispatchSettings / StaffService. Jadi query ke
 * model ini selalu menyebut `tenant_id` sendiri.
 */
class CompanyProfile extends Model
{
    protected $fillable = [
        'tenant_id',
        'legal_name',
        'brand_name',
        'address',
        'city',
        'postal_code',
        'npwp',
        'cs_whatsapp',
        'cs_phone',
        'email',
        'operating_hours',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'logo_path',
        'updated_by',
        // v0.13.5.4 — saklar metode pembayaran di invoice (per tenant).
        'pay_manual_transfer_enabled',
        'pay_gateway_enabled',
        'pay_agent_enabled',
        // v0.27.1 — biaya default pengisi awal form pelanggan baru per tenant.
        'default_setup_fee',
        'default_device_monthly_rent',
        'default_device_purchase_price',
    ];

    protected function casts(): array
    {
        return [
            'pay_manual_transfer_enabled' => 'boolean',
            'pay_gateway_enabled' => 'boolean',
            'pay_agent_enabled' => 'boolean',
            'default_setup_fee' => 'decimal:2',
            'default_device_monthly_rent' => 'decimal:2',
            'default_device_purchase_price' => 'decimal:2',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
