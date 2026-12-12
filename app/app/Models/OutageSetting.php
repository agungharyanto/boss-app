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
    protected $fillable = [
        'tenant_id',
        'outage_enabled',
        'customer_notify_mode',
        'customer_notify_max_per_incident',
        'customer_notify_max_per_hour',
        'test_max_per_incident',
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
        'inquiry_debounce_minutes',
        'inquiry_reply_timeout_minutes',
        'mass_inquiry_sample_size',
        'mass_power_threshold',
        // v0.10.7 (K4) — ringkasan tiket massal.
        'ticket_digest_threshold',
        'ticket_digest_window_minutes',
        'followup_extend_minutes',
        'intentional_long_until',
        'inquiry_max_help_resend',
        'inquiry_cooldown_hours',
        'test_max_inquiry_per_incident',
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
            'inquiry_debounce_minutes' => 'integer',
            'inquiry_reply_timeout_minutes' => 'integer',
            'mass_inquiry_sample_size' => 'integer',
            'mass_power_threshold' => 'integer',
            'followup_extend_minutes' => 'integer',
            'inquiry_max_help_resend' => 'integer',
            'inquiry_cooldown_hours' => 'integer',
            'test_max_inquiry_per_incident' => 'integer',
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
                'inquiry_debounce_minutes' => 15,
                'inquiry_reply_timeout_minutes' => 30,
                'mass_inquiry_sample_size' => 10,
                'mass_power_threshold' => 2,
                'followup_extend_minutes' => 60,
                'intentional_long_until' => '21:00',
                'inquiry_max_help_resend' => 2,
                'inquiry_cooldown_hours' => 24,
                'test_max_inquiry_per_incident' => 1,
            ]
        );
    }
}
