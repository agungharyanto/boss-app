<?php

namespace App\Models;

use App\Enums\CustomerStatus;
use App\Enums\RegistrationChannel;
use App\Enums\RegistrationStatus;
use App\Models\Concerns\BelongsToResellerScope;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToResellerScope, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'reseller_id',
        'name',
        'address',
        'phone_number',
        'status',
        'referred_by_referrer_id',
        'registration_status',
        'registration_channel',
        'legacy_mixradius_member_id',
        'legacy_username',
        'nik',
        'latitude',
        'longitude',
        // v0.3.0 varchar bebas — DIGANTIKAN ppp_package_id di v0.9.4 tapi
        // kolomnya tidak di-drop (nol data, minim risiko). Berhenti dipakai
        // dari form, tetap fillable supaya jalur lama tidak error.
        'package',
        'ppp_package_id',
        // Sprint "perpanjang-invoice-asli-cetak" — checklist per-pelanggan:
        // true = PPN ditagihkan (harga paket dianggap DPP, PPN di atasnya);
        // false (default) = PPN tidak ditagihkan, Invoice lewat "Perpanjang"
        // di-set tax_total=0 tapi cetakan tetap tampilkan baris "PPN (0%)".
        'tax_billable',
        // v0.28.1 (T1) — opt-out notifikasi WA OTOMATIS per-pelanggan. true =
        // pelanggan TIDAK menerima notifikasi otomatis apa pun (lapisan di atas
        // saklar per-tenant customer_auto_notify_enabled). Kirim MANUAL tetap
        // boleh. Default false; diubah hanya lewat CustomerNotificationOptOutService.
        'auto_notify_opt_out',
        // v0.23.5 — flag customer dummy/QA (mis. aktivasi ONU ZTE C300 uji
        // end-to-end), supaya bisa dikecualikan dari laporan/billing
        // pelanggan asli. Default false, tidak mengubah data existing.
        'is_test_fixture',
        // v0.23.5 Bagian D — mapping ke ONU fisik (olt_device_id/
        // pon_interface/onu_id/sn), HANYA relevan is_test_fixture=true.
        // Lihat App\Services\Network\TestCredentialSyncService.
        'test_onu_metadata',
        // v0.10.6 — alamat PEMASANGAN terstruktur (address = KTP, tak diubah).
        'install_same_as_ktp',
        'install_address_detail',
        'install_village',
        'install_village_normalized',
        'install_district',
        'install_regency',
        'install_address_needs_review',
        'install_address_updated_at',
        // v0.10.6 (revisi) — alamat pakai KODE kelurahan resmi (reg_villages).
        'ktp_village_code',
        'install_village_code',
    ];

    protected function casts(): array
    {
        return [
            'status' => CustomerStatus::class,
            'registration_status' => RegistrationStatus::class,
            'registration_channel' => RegistrationChannel::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'nik' => 'encrypted',
            'tax_billable' => 'boolean',
            'auto_notify_opt_out' => 'boolean',
            'referral_locked' => 'boolean',
            'is_test_fixture' => 'boolean',
            'test_onu_metadata' => 'array',
            'install_same_as_ktp' => 'boolean',
            'install_address_needs_review' => 'boolean',
            'install_address_updated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // nik_hash is deliberately not fillable — it must only ever be
        // derived from nik, never set independently (that would let it
        // drift out of sync, or be used to smuggle a lookup value that
        // doesn't match the real encrypted nik). Recomputed on every save,
        // not just when nik changes, so it self-heals if a caller ever
        // bypasses this and sets nik_hash directly.
        static::saving(function (Customer $customer) {
            $customer->nik_hash = $customer->nik ? self::hashNik($customer->nik) : null;
        });
    }

    /**
     * Deterministic HMAC of a plaintext NIK — the only thing that can
     * actually be compared/queried for a unique-per-tenant NIK now that
     * `nik` itself is a randomized `encrypted` cast. Centralized here (not
     * inlined at each call site) since NIK_HMAC_KEY is security-sensitive —
     * every caller that needs to check/derive a nik_hash must go through
     * this one function.
     */
    public static function hashNik(string $nik): string
    {
        return hash_hmac('sha256', $nik, config('app.nik_hmac_key'));
    }

    /**
     * Whether a customer with this plaintext NIK already exists for the
     * given tenant — the "unique per tenant" check every NIK entry point
     * (API registration, Livewire registration, ...) must use instead of a
     * direct `nik` comparison, which is meaningless against an `encrypted`
     * column.
     */
    public static function nikAlreadyExists(string $nik, int $tenantId): bool
    {
        return self::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('nik_hash', self::hashNik($nik))
            ->exists();
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    public function authorizedContact(): HasOne
    {
        return $this->hasOne(CustomerContact::class)->where('is_authorized_contact', true);
    }

    public function timelineEntries(): HasMany
    {
        return $this->hasMany(CustomerTimelineEntry::class)->latest('created_at');
    }

    /**
     * v0.28.1 (T1) — jejak append-only opt-out/opt-in notifikasi otomatis.
     */
    public function optOutLogs(): HasMany
    {
        return $this->hasMany(CustomerNotificationOptOutLog::class)->latest('id');
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(Referrer::class, 'referred_by_referrer_id');
    }

    /**
     * v0.9.4 — paket PPP pelanggan, HANYA untuk link komisi (lihat
     * commission_rates). TIDAK terkait subscriptions/billing.
     */
    public function pppPackage(): BelongsTo
    {
        return $this->belongsTo(PppPackage::class);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    // v0.10.6 (revisi) — kelurahan resmi KTP / pemasangan (kode → reg_villages).
    public function ktpVillage(): BelongsTo
    {
        return $this->belongsTo(RegVillage::class, 'ktp_village_code', 'code');
    }

    public function installVillage(): BelongsTo
    {
        return $this->belongsTo(RegVillage::class, 'install_village_code', 'code');
    }

    public function commissionLedgerEntries(): HasMany
    {
        return $this->hasMany(CommissionLedger::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function cpeDevices(): HasMany
    {
        return $this->hasMany(CpeDevice::class);
    }

    /**
     * v0.23.5 (Opsi B) — konfigurasi WAN test, HANYA relevan
     * is_test_fixture=true. Lihat App\Models\TestOnuWanConfig.
     */
    public function testOnuWanConfig(): HasOne
    {
        return $this->hasOne(TestOnuWanConfig::class);
    }
}
