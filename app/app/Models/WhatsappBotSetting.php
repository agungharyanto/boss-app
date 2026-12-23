<?php

namespace App\Models;

use App\Support\WhatsappPhone;
use Illuminate\Database\Eloquent\Model;

/**
 * v0.29.3 — pengaturan bot WhatsApp pelanggan per tenant (pola forTenant seperti
 * WorkOrderDispatchSettings). Default: bot MATI, daftar izin kosong. TIDAK pakai
 * BelongsToTenant — dibaca dari jalur webhook tanpa Auth; query tenant eksplisit.
 */
class WhatsappBotSetting extends Model
{
    public const DEFAULT_CS_PAUSE_MINUTES = 120;

    public const DEFAULT_IDLE_MINUTES = 15;

    protected $fillable = [
        'tenant_id',
        'enabled',
        'allowed_numbers',
        'cs_pause_minutes',
        'ssid_daily_limit',
        'password_daily_limit',
        'idle_minutes',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'allowed_numbers' => 'array',
            'cs_pause_minutes' => 'integer',
            'ssid_daily_limit' => 'integer',
            'password_daily_limit' => 'integer',
            'idle_minutes' => 'integer',
        ];
    }

    public static function forTenant(int $tenantId): self
    {
        return static::query()->firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'enabled' => false,
                'allowed_numbers' => [],
                'cs_pause_minutes' => self::DEFAULT_CS_PAUSE_MINUTES,
                'ssid_daily_limit' => 1,
                'password_daily_limit' => 1,
                'idle_minutes' => self::DEFAULT_IDLE_MINUTES,
            ],
        );
    }

    /**
     * Nomor (apa pun formatnya) termasuk daftar izin? Perbandingan selalu
     * dalam bentuk ternormalisasi 62... supaya 0878.../62878.../+62878...
     * dianggap sama.
     */
    public function allows(string $phone): bool
    {
        $needle = WhatsappPhone::normalize($phone);
        $list = array_map(
            static fn ($n) => WhatsappPhone::normalize((string) $n),
            (array) ($this->allowed_numbers ?? []),
        );

        return in_array($needle, $list, true);
    }
}
