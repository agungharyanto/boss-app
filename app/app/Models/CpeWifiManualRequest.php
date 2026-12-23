<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.29.3 (2.5) — permintaan ganti WiFi via bot yang gagal otomatis & perlu
 * dikerjakan teknisi manual. Password baru (new_secret) disimpan TERENKRIPSI
 * (cast 'encrypted') dan hanya ditampilkan di halaman Detail CPE untuk izin
 * cpe_devices.manage; di-redact (null) setelah selesai / 7 hari.
 *
 * SENGAJA tanpa BelongsToTenant — dibuat dari ApplyCustomerWifiChangeJob (tanpa
 * Auth), tenant_id diisi eksplisit; query di halaman dibatasi lewat device.
 */
class CpeWifiManualRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_DONE = 'done';

    protected $fillable = [
        'tenant_id',
        'cpe_device_id',
        'customer_id',
        'phone',
        'action',
        'bands',
        'new_ssid',
        'new_secret',
        'fail_reason',
        'status',
        'secret_redacted_at',
        'resolved_at',
        'resolved_by',
    ];

    protected $casts = [
        'bands' => 'array',
        'new_secret' => 'encrypted',
        'secret_redacted_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function cpeDevice(): BelongsTo
    {
        return $this->belongsTo(CpeDevice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function bandLabel(): string
    {
        $bands = array_map('intval', (array) $this->bands);
        $has24 = in_array(1, $bands, true);
        $has5 = in_array(5, $bands, true);

        return match (true) {
            $has24 && $has5 => 'WiFi 2.4 GHz & 5 GHz',
            $has5 => 'WiFi 5 GHz',
            default => 'WiFi 2.4 GHz',
        };
    }
}
