<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.1 Outage Engine — pengaturan per tenant (satu baris per tenant,
 * pola WorkOrderDispatchSettings::forTenant). Tanpa BelongsToTenant:
 * dipanggil dari command lintas-tenant tanpa Auth, tenant_id eksplisit.
 */
class OutageSetting extends Model
{
    /** v0.10.4 — teks default per tahap notif pelanggan (editable; null → ini). */
    public const DEFAULT_STARTED_TEXT = 'Halo {customer_name}, saat ini sedang ada perbaikan jaringan di area {region}. Layanan internet Anda mungkin terganggu. Estimasi selesai pukul {eta}. Mohon maaf atas ketidaknyamanannya. — {company_name} (CS {cs_number})';

    public const DEFAULT_UPDATED_TEXT = 'Halo {customer_name}, perbaikan jaringan di area {region} masih berlangsung. Estimasi selesai diperbarui menjadi pukul {eta}. Mohon maaf atas ketidaknyamanannya. — {company_name}';

    public const DEFAULT_RESOLVED_TEXT = 'Halo {customer_name}, perbaikan jaringan di area {region} sudah selesai dan layanan sudah normal kembali. Bila internet Anda masih bermasalah, silakan matikan lalu nyalakan modem, atau hubungi CS {cs_number}. Terima kasih. — {company_name}';

    protected $fillable = [
        'tenant_id',
        'outage_enabled',
        'customer_notify_mode',
        'customer_notify_max_per_incident',
        'customer_notify_max_per_hour',
        'test_max_per_incident',
        'customer_notice_started_text',
        'customer_notice_updated_text',
        'customer_notice_resolved_text',
        'grace_minutes',
        'vlan9_sweep_minutes',
        'cr_timeout_seconds',
        'selfcheck_mode',
        'selfcheck_max_per_hour',
        'selfcheck_cooldown_hours',
        'selfcheck_verify_after_minutes',
        'mass_min_customers',
        'mass_window_minutes',
        'odp_min_customers',
        'odp_ratio',
        'group_alert_enabled',
        'group_answer_timeout_minutes',
        'group_pre_eta_reminder_minutes',
        'group_max_messages_per_incident',
        'group_max_messages_per_hour',
        'group_alert_baseline_at',
        'retention_transition_days',
        'retention_incident_days',
    ];

    protected function casts(): array
    {
        return [
            'outage_enabled' => 'boolean',
            'customer_notify_max_per_incident' => 'integer',
            'customer_notify_max_per_hour' => 'integer',
            'test_max_per_incident' => 'integer',
            'grace_minutes' => 'integer',
            'vlan9_sweep_minutes' => 'integer',
            'cr_timeout_seconds' => 'integer',
            'selfcheck_max_per_hour' => 'integer',
            'selfcheck_cooldown_hours' => 'integer',
            'selfcheck_verify_after_minutes' => 'integer',
            'mass_min_customers' => 'integer',
            'mass_window_minutes' => 'integer',
            'odp_min_customers' => 'integer',
            'odp_ratio' => 'integer',
            'group_alert_enabled' => 'boolean',
            'group_answer_timeout_minutes' => 'integer',
            'group_pre_eta_reminder_minutes' => 'integer',
            'group_max_messages_per_incident' => 'integer',
            'group_max_messages_per_hour' => 'integer',
            'group_alert_baseline_at' => 'datetime',
            'retention_transition_days' => 'integer',
            'retention_incident_days' => 'integer',
        ];
    }

    /** Mode self-check: off | simulasi | otomatis. */
    public function selfcheckModeLabel(): string
    {
        return match ($this->selfcheck_mode) {
            'off' => 'Mati',
            'otomatis' => 'Otomatis',
            default => 'Simulasi',
        };
    }

    /** v0.10.4 — mode notif pelanggan: off | uji | aktif. */
    public function customerNotifyModeLabel(): string
    {
        return match ($this->customer_notify_mode) {
            'off' => 'Mati',
            'aktif' => 'Aktif',
            default => 'Uji',
        };
    }

    /** Teks tahap (override kolom bila ada; selain itu default konstan). */
    public function startedText(): string
    {
        return $this->textOrDefault($this->customer_notice_started_text, self::DEFAULT_STARTED_TEXT);
    }

    public function updatedText(): string
    {
        return $this->textOrDefault($this->customer_notice_updated_text, self::DEFAULT_UPDATED_TEXT);
    }

    public function resolvedText(): string
    {
        return $this->textOrDefault($this->customer_notice_resolved_text, self::DEFAULT_RESOLVED_TEXT);
    }

    private function textOrDefault(?string $value, string $default): string
    {
        return $value !== null && trim($value) !== '' ? $value : $default;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Semua default eksplisit (firstOrCreate tak me-re-SELECT) — pola
     * WorkOrderDispatchSettings::forTenant().
     */
    public static function forTenant(int $tenantId): self
    {
        return static::query()->firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'outage_enabled' => true,
                'customer_notify_mode' => 'uji',
                'customer_notify_max_per_incident' => 150,
                'customer_notify_max_per_hour' => 200,
                'test_max_per_incident' => 3,
                'grace_minutes' => 4,
                'vlan9_sweep_minutes' => 5,
                'cr_timeout_seconds' => 10,
                'selfcheck_mode' => 'simulasi',
                'selfcheck_max_per_hour' => 10,
                'selfcheck_cooldown_hours' => 6,
                'selfcheck_verify_after_minutes' => 3,
                'mass_min_customers' => 5,
                'mass_window_minutes' => 2,
                'odp_min_customers' => 2,
                'odp_ratio' => 50,
                'group_alert_enabled' => false,
                'group_answer_timeout_minutes' => 10,
                'group_pre_eta_reminder_minutes' => 5,
                'group_max_messages_per_incident' => 8,
                'group_max_messages_per_hour' => 20,
                'retention_transition_days' => 30,
                'retention_incident_days' => 180,
            ]
        );
    }
}
