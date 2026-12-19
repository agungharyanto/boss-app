<?php

namespace App\Livewire\Network;

use App\Enums\WhatsappEventType;
use App\Models\OutageSetting;
use App\Models\WhatsappGroupRoute;
use App\Models\WhatsappNotificationGroup;
use App\Services\Network\Outage\OutageSettingService;
use App\Services\Whatsapp\WhatsappGroupGatewayClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * v0.10.1 Outage Engine — pengaturan per tenant ("Outage Engine").
 */
class OutageSettings extends Component
{
    public bool $outage_enabled = true;

    public int $grace_minutes = 4;

    public int $vlan9_sweep_minutes = 5;

    public int $cr_timeout_seconds = 10;

    public string $selfcheck_mode = 'simulasi';

    public int $selfcheck_max_per_hour = 10;

    public int $selfcheck_cooldown_hours = 6;

    public int $selfcheck_verify_after_minutes = 3;

    public int $mass_min_customers = 5;

    public int $mass_window_minutes = 2;

    public int $odp_min_customers = 2;

    public int $odp_ratio = 50;

    public int $retention_transition_days = 30;

    public int $retention_incident_days = 180;

    // v0.10.3 — alert grup gangguan 2 arah.
    public bool $group_alert_enabled = false;

    public int $group_answer_timeout_minutes = 10;

    public int $group_pre_eta_reminder_minutes = 5;

    public int $group_max_messages_per_incident = 8;

    public int $group_max_messages_per_hour = 20;

    /** Group id grup gangguan (whatsapp_notification_groups); null = belum dipilih. */
    public ?int $outage_group_id = null;

    // v0.10.4 — notif gangguan ke pelanggan (satu arah).
    public string $customer_notify_mode = 'uji';

    public int $customer_notify_max_per_incident = 150;

    public int $customer_notify_max_per_hour = 200;

    public int $test_max_per_incident = 3;

    // v0.10.5 — pertanyaan dua arah ke pelanggan + tiket.
    public int $inquiry_debounce_minutes = 15;

    public int $inquiry_reply_timeout_minutes = 30;

    public int $mass_inquiry_sample_size = 10;

    public int $mass_power_threshold = 2;

    public int $followup_extend_minutes = 60;

    public string $intentional_long_until = '21:00';

    public int $inquiry_max_help_resend = 2;

    public int $inquiry_cooldown_hours = 24;

    public int $test_max_inquiry_per_incident = 1;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        $s = OutageSetting::forTenant(Auth::user()->tenant_id);
        $this->outage_enabled = $s->outage_enabled;
        $this->grace_minutes = $s->grace_minutes;
        $this->vlan9_sweep_minutes = $s->vlan9_sweep_minutes;
        $this->cr_timeout_seconds = $s->cr_timeout_seconds;
        $this->selfcheck_mode = $s->selfcheck_mode;
        $this->selfcheck_max_per_hour = $s->selfcheck_max_per_hour;
        $this->selfcheck_cooldown_hours = $s->selfcheck_cooldown_hours;
        $this->selfcheck_verify_after_minutes = $s->selfcheck_verify_after_minutes;
        $this->mass_min_customers = $s->mass_min_customers;
        $this->mass_window_minutes = $s->mass_window_minutes;
        $this->odp_min_customers = $s->odp_min_customers;
        $this->odp_ratio = $s->odp_ratio;
        $this->retention_transition_days = $s->retention_transition_days;
        $this->retention_incident_days = $s->retention_incident_days;

        $this->group_alert_enabled = $s->group_alert_enabled;
        $this->group_answer_timeout_minutes = $s->group_answer_timeout_minutes;
        $this->group_pre_eta_reminder_minutes = $s->group_pre_eta_reminder_minutes;
        $this->group_max_messages_per_incident = $s->group_max_messages_per_incident;
        $this->group_max_messages_per_hour = $s->group_max_messages_per_hour;

        $this->customer_notify_mode = $s->customer_notify_mode ?? 'uji';
        $this->customer_notify_max_per_incident = (int) $s->customer_notify_max_per_incident;
        $this->customer_notify_max_per_hour = (int) $s->customer_notify_max_per_hour;
        $this->test_max_per_incident = (int) $s->test_max_per_incident;

        $this->inquiry_debounce_minutes = (int) $s->inquiry_debounce_minutes;
        $this->inquiry_reply_timeout_minutes = (int) $s->inquiry_reply_timeout_minutes;
        $this->mass_inquiry_sample_size = (int) $s->mass_inquiry_sample_size;
        $this->mass_power_threshold = (int) $s->mass_power_threshold;
        $this->followup_extend_minutes = (int) $s->followup_extend_minutes;
        $this->intentional_long_until = (string) $s->intentional_long_until;
        $this->inquiry_max_help_resend = (int) $s->inquiry_max_help_resend;
        $this->inquiry_cooldown_hours = (int) $s->inquiry_cooldown_hours;
        $this->test_max_inquiry_per_incident = (int) $s->test_max_inquiry_per_incident;

        $route = WhatsappGroupRoute::query()
            ->where('tenant_id', Auth::user()->tenant_id)
            ->where('category', WhatsappEventType::OutageGroupAlert->value)
            ->first();
        $this->outage_group_id = $route?->group_id;
    }

    /**
     * @return Collection<int, WhatsappNotificationGroup>
     */
    public function availableGroups()
    {
        return WhatsappNotificationGroup::query()
            ->where('tenant_id', Auth::user()->tenant_id)
            ->where('is_active', true)
            ->orderBy('label')
            ->get();
    }

    public function save(WhatsappGroupGatewayClient $gatewayClient, OutageSettingService $settingService): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        $tenantId = Auth::user()->tenant_id;

        $data = $this->validate([
            'outage_enabled' => 'boolean',
            'grace_minutes' => 'integer|min:1|max:120',
            'vlan9_sweep_minutes' => 'integer|min:1|max:120',
            'cr_timeout_seconds' => 'integer|min:1|max:60',
            'selfcheck_mode' => 'in:off,simulasi,otomatis',
            'selfcheck_max_per_hour' => 'integer|min:1|max:1000',
            'selfcheck_cooldown_hours' => 'integer|min:1|max:168',
            'selfcheck_verify_after_minutes' => 'integer|min:1|max:60',
            'mass_min_customers' => 'integer|min:2|max:1000',
            'mass_window_minutes' => 'integer|min:1|max:60',
            'odp_min_customers' => 'integer|min:1|max:1000',
            'odp_ratio' => 'integer|min:1|max:100',
            'group_alert_enabled' => 'boolean',
            'group_answer_timeout_minutes' => 'integer|min:1|max:120',
            'group_pre_eta_reminder_minutes' => 'integer|min:1|max:120',
            'group_max_messages_per_incident' => 'integer|min:1|max:100',
            'group_max_messages_per_hour' => 'integer|min:1|max:500',
            'outage_group_id' => 'nullable|integer',
            'retention_transition_days' => 'integer|min:1|max:3650',
            'retention_incident_days' => 'integer|min:1|max:3650',
            'customer_notify_mode' => 'in:off,uji,aktif',
            'customer_notify_max_per_incident' => 'integer|min:1|max:5000',
            'customer_notify_max_per_hour' => 'integer|min:1|max:5000',
            'test_max_per_incident' => 'integer|min:1|max:20',
            'inquiry_debounce_minutes' => 'integer|min:1|max:1440',
            'inquiry_reply_timeout_minutes' => 'integer|min:1|max:1440',
            'mass_inquiry_sample_size' => 'integer|min:1|max:500',
            'mass_power_threshold' => 'integer|min:1|max:500',
            'followup_extend_minutes' => 'integer|min:1|max:1440',
            'intentional_long_until' => ['regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'inquiry_max_help_resend' => 'integer|min:0|max:10',
            'inquiry_cooldown_hours' => 'integer|min:1|max:168',
            'test_max_inquiry_per_incident' => 'integer|min:1|max:20',
        ]);

        $setting = OutageSetting::forTenant($tenantId);

        // v0.10.9 — baseline OFF -> ON ditentukan di service layer (+ dicatat
        // log). Dipanggil SEBELUM update (membaca nilai lama group_alert_enabled).
        $baselineOnToggle = $settingService->baselineForGroupAlertToggle($setting, $this->group_alert_enabled);

        // Validasi grup tujuan milik tenant + aktif (defense in depth).
        $group = null;
        if ($this->outage_group_id !== null) {
            $group = WhatsappNotificationGroup::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $this->outage_group_id)
                ->first();
            if ($group === null) {
                $this->addError('outage_group_id', 'Grup tidak ditemukan untuk tenant ini.');

                return;
            }
        }

        // Pisahkan kolom outage_settings dari outage_group_id (bukan kolomnya).
        unset($data['outage_group_id']);
        if ($baselineOnToggle !== null) {
            $data['group_alert_baseline_at'] = $baselineOnToggle;
        }
        $setting->update($data);

        // Route kategori outage_group_alert → grup terpilih (atau hapus route).
        if ($this->outage_group_id === null) {
            WhatsappGroupRoute::query()
                ->where('tenant_id', $tenantId)
                ->where('category', WhatsappEventType::OutageGroupAlert->value)
                ->delete();
        } else {
            WhatsappGroupRoute::query()->updateOrCreate(
                ['tenant_id' => $tenantId, 'category' => WhatsappEventType::OutageGroupAlert->value],
                ['group_id' => $this->outage_group_id],
            );
        }

        // Sinkronkan allowlist inbound ke gateway: HANYA grup gangguan (bila
        // dipilih + aktif + saklar ON). Kosong = gateway membuang semua pesan grup.
        $jids = [];
        if ($this->group_alert_enabled && $group !== null && $group->is_active) {
            $jids[] = $group->jid;
        }
        $gatewayClient->syncInboundAllowlist($jids);

        session()->flash('outage-settings-saved', 'Pengaturan Outage Engine disimpan.');
    }

    public function render()
    {
        return view('livewire.network.outage-settings')->layout('layouts.app');
    }
}
