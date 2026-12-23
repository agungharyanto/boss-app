<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.29.3 — sesi percakapan bot WhatsApp pelanggan (tabel sendiri, lihat
 * migrasi). Satu baris per (tenant_id, phone_number). TIDAK pakai BelongsToTenant
 * — dikelola dari jalur webhook tanpa Auth; query tenant eksplisit di
 * WhatsappBotSessionService.
 *
 * `state` = nilai App\Enums\WhatsappBotState. `context` = data alur (mis.
 * modem terpilih, band, nilai SSID baru menunggu konfirmasi). `expires_at` =
 * idle 15 menit percakapan. `paused_until` = jeda bot (hidup lebih lama dari
 * idle, karena itu kolom terpisah).
 */
class WhatsappBotSession extends Model
{
    protected $fillable = [
        'tenant_id',
        'phone_number',
        'customer_id',
        'state',
        'context',
        'expires_at',
        'paused_until',
        'last_inbound_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'expires_at' => 'datetime',
            'paused_until' => 'datetime',
            'last_inbound_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Sesi percakapan aktif (belum idle)? */
    public function isActive(): bool
    {
        return $this->state !== null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    /** Bot sedang dijeda (diserahkan ke CS / staf membalas manual)? */
    public function isPaused(): bool
    {
        return $this->paused_until !== null && $this->paused_until->isFuture();
    }
}
