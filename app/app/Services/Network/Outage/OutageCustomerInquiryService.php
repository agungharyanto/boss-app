<?php

namespace App\Services\Network\Outage;

use App\Enums\CustomerAutoSendResult;
use App\Enums\LinkStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\WhatsappEventType;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageCustomerConversation;
use App\Models\OutageCustomerNotification;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Company\CompanyProfileService;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Support\Whatsapp\CustomerAutoSendDecision;
use App\Support\Whatsapp\OutageSendContext;
use App\Support\WhatsappPhone;
use Illuminate\Support\Carbon;

/**
 * v0.10.5 — PEMICU + KIRIM pertanyaan dua arah ke pelanggan gangguan.
 *
 * Dua pemicu:
 *  - INDIVIDUAL: insiden scope=customer (verified, terbuka) yang pelanggannya
 *    berstatus 'down' ≥ inquiry_debounce_minutes dan masih down → satu
 *    pertanyaan. Dipanggil command `outage:customer-conversation` tiap menit.
 *  - MASSAL: dari customerNotificationHook('no_work'|'no_answer') di
 *    OutageGroupConversationService → tanya SAMPEL ≤ mass_inquiry_sample_size
 *    pelanggan layak. Bila cause sudah power_outage → berhenti.
 *
 * Mode (outage_settings.customer_notify_mode): off → tidak ada apa pun; uji →
 * insiden NYATA dicatat 'simulated' (nol kirim, nol percakapan aktif), insiden
 * TEST (held) dikirim SUNGGUHAN ke nomor uji (OutageSendContext, maks
 * test_max_inquiry_per_incident per insiden); aktif → insiden nyata lewat
 * gerbang KELAS URGENT, insiden TEST tetap ke nomor uji.
 *
 * Satu-satunya pembangun OutageSendContext selain OutageCustomerNotifier —
 * SEMUA kirim pesan percakapan (inquiry/ack/followup/closed) lewat
 * sendForConversation() di sini (OutageCustomerConversationService
 * mendelegasikan), sehingga jaminan "TEST → hanya nomor uji" tetap terpusat.
 */
class OutageCustomerInquiryService
{
    private const NEVER_NOTIFY_CUSTOMER_IDS = [34, 571, 572, 573];

    private const MASS_SCOPES = [
        OutageScopeType::Vlan->value,
        OutageScopeType::Odp->value,
        OutageScopeType::Nas->value,
        OutageScopeType::AreaUnknown->value,
    ];

    /** @var array<string, array<string, string>> */
    private array $companyCache = [];

    public function __construct(
        private readonly WhatsappGatewayService $gateway,
        private readonly CompanyProfileService $company,
    ) {}

    /**
     * Pemicu INDIVIDUAL: scan insiden scope=customer terbuka+verified; tanya
     * yang sudah down ≥ debounce dan masih down (belum punya percakapan).
     *
     * @return array{sent: int, simulated: int, skipped: int}
     */
    public function triggerIndividualDue(int $tenantId): array
    {
        $stats = ['sent' => 0, 'simulated' => 0, 'skipped' => 0];

        $setting = OutageSetting::forTenant($tenantId);
        if (($setting->customer_notify_mode ?? 'uji') === 'off') {
            return $stats;
        }

        $debounce = (int) $setting->inquiry_debounce_minutes;
        $cutoff = now()->subMinutes($debounce);

        $incidents = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', OutageStatus::Open->value)
            ->where('scope_type', OutageScopeType::Customer->value)
            ->where('verified', true)
            ->get();

        foreach ($incidents as $incident) {
            $member = OutageIncidentCustomer::query()
                ->where('incident_id', $incident->id)
                ->whereNull('recovered_at')
                ->first();
            if ($member === null) {
                continue;
            }

            // Debounce: down_at insiden/member sudah lewat ambang.
            if ($member->down_at !== null && $member->down_at->gt($cutoff)) {
                continue; // belum cukup lama
            }

            $this->accumulate($stats, $this->attemptInquiry($incident, $setting, (int) $member->customer_id, (int) $member->subscription_id));
        }

        return $stats;
    }

    /**
     * Pemicu MASSAL: tanya sampel ≤ N pelanggan layak dari insiden massal.
     *
     * @return array{sent: int, simulated: int, skipped: int}
     */
    public function triggerMassSample(OutageIncident $incident): array
    {
        $stats = ['sent' => 0, 'simulated' => 0, 'skipped' => 0];

        if (! in_array($incident->scope_type->value, self::MASS_SCOPES, true)) {
            return $stats;
        }
        if ($incident->cause === 'power_outage') {
            return $stats; // sudah dipastikan listrik padam — berhenti menanya
        }

        $setting = OutageSetting::forTenant($incident->tenant_id);
        if (($setting->customer_notify_mode ?? 'uji') === 'off') {
            return $stats;
        }

        $limit = $this->isTestIncident($incident)
            ? (int) $setting->test_max_inquiry_per_incident
            : (int) $setting->mass_inquiry_sample_size;

        $members = OutageIncidentCustomer::query()
            ->where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->orderBy('customer_id') // sebaran ODP/VLAN: port binding ~0 → urut stabil (best-effort)
            ->get();

        $asked = 0;
        foreach ($members as $member) {
            if ($asked >= $limit) {
                break;
            }
            $result = $this->attemptInquiry($incident, $setting, (int) $member->customer_id, (int) $member->subscription_id);
            $this->accumulate($stats, $result);
            if (in_array($result, ['sent', 'simulated'], true)) {
                $asked++;
            }
        }

        return $stats;
    }

    /**
     * Tanya semua anggota aktif satu insiden tertentu (dipakai command uji
     * outage:test-customer-inquiry untuk insiden TEST scope=customer, melewati
     * debounce). Mode/kelayakan/batas tetap berlaku lewat attemptInquiry.
     *
     * @return array{sent: int, simulated: int, skipped: int}
     */
    public function triggerForIncident(OutageIncident $incident): array
    {
        $stats = ['sent' => 0, 'simulated' => 0, 'skipped' => 0];

        $setting = OutageSetting::forTenant($incident->tenant_id);
        if (($setting->customer_notify_mode ?? 'uji') === 'off') {
            return $stats;
        }

        $members = OutageIncidentCustomer::query()
            ->where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->get();

        foreach ($members as $member) {
            $this->accumulate($stats, $this->attemptInquiry($incident, $setting, (int) $member->customer_id, (int) $member->subscription_id));
        }

        return $stats;
    }

    /**
     * Kirim pesan percakapan (ack/followup/closed) untuk sebuah percakapan yang
     * sudah ada. TEST → nomor uji lewat OutageSendContext; nyata → gerbang
     * urgent. Dipakai OutageCustomerConversationService.
     */
    public function sendForConversation(
        OutageCustomerConversation $conv,
        Customer $customer,
        WhatsappEventType $event,
        array $variables,
        string $bodyPrefix = '',
    ): CustomerAutoSendDecision {
        if ($conv->is_test) {
            $context = new OutageSendContext(
                recipientOverride: $conv->recipient_phone,
                isTest: true,
                captionPrefix: "[UJI → {$customer->name}]\n",
            );

            return $this->gateway->queueOutageCustomerNotice($event, $customer, $variables, $context, $bodyPrefix);
        }

        return $this->gateway->queueOutageCustomerNotice($event, $customer, $variables, null, $bodyPrefix);
    }

    /**
     * Variabel {company_name}/{cs_number} (di-cache per tenant+reseller) —
     * dipakai juga oleh OutageCustomerConversationService.
     *
     * @return array{company_name: string, cs_number: string}
     */
    public function companyVars(int $tenantId, ?int $resellerId): array
    {
        $company = $this->companyFor($tenantId, $resellerId);
        $name = $company['brand_name'] !== ''
            ? $company['brand_name']
            : ($company['legal_name'] !== '' ? $company['legal_name'] : 'kami');

        return ['company_name' => $name, 'cs_number' => $company['cs']];
    }

    // ---- inti ------------------------------------------------------------

    /**
     * @return string 'sent'|'simulated'|'skipped'
     */
    private function attemptInquiry(OutageIncident $incident, OutageSetting $setting, int $customerId, int $subscriptionId): string
    {
        // Idempoten KERAS per insiden+pelanggan: sudah pernah dievaluasi (apa pun
        // hasilnya — ada baris stage=inquiry) → keluar TANPA mencatat lagi.
        // Penting: mode uji tak membuat percakapan, jadi tanpa guard ini insiden
        // nyata akan dicatat ulang SETIAP tick command (tumbuh tak terbatas).
        $alreadyEvaluated = OutageCustomerNotification::query()
            ->where('incident_id', $incident->id)
            ->where('customer_id', $customerId)
            ->where('stage', OutageCustomerNotification::STAGE_INQUIRY)
            ->exists();
        if ($alreadyEvaluated) {
            return 'skipped';
        }

        $isTest = $this->isTestIncident($incident);
        $mode = $setting->customer_notify_mode ?? 'uji';

        // Kelayakan keras.
        $reason = $this->ineligibleReason($incident, $setting, $customerId, $subscriptionId, $isTest);
        if ($reason !== null) {
            $this->recordNotification($incident, $customerId, OutageCustomerNotification::STAGE_INQUIRY, OutageCustomerNotification::DECISION_SKIPPED, $reason, $isTest);

            return 'skipped';
        }

        $customer = Customer::withoutGlobalScopes()->find($customerId);
        if ($customer === null) {
            return 'skipped';
        }

        // Mode uji + insiden NYATA → simulasi (tanpa kirim, tanpa percakapan).
        if (! $isTest && $mode === 'uji') {
            $this->recordNotification($incident, $customerId, OutageCustomerNotification::STAGE_INQUIRY, OutageCustomerNotification::DECISION_SIMULATED, null, false);

            return 'simulated';
        }

        $recipient = $isTest
            ? WhatsappPhone::normalize((string) $this->testRecipient($incident->tenant_id))
            : WhatsappPhone::normalize((string) $customer->phone_number);

        // Buat percakapan DULU (state asked) supaya balasan yang datang sangat
        // cepat tetap ketemu; hapus bila ternyata template nonaktif.
        $conv = OutageCustomerConversation::create([
            'tenant_id' => $incident->tenant_id,
            'incident_id' => $incident->id,
            'customer_id' => $customerId,
            'recipient_phone' => $recipient,
            'is_test' => $isTest,
            'state' => OutageCustomerConversation::STATE_ASKED,
            'asked_at' => now(),
        ]);

        $variables = $this->inquiryVariables($incident, $customer, $subscriptionId);
        $decision = $this->sendForConversation($conv, $customer, WhatsappEventType::OutageCustomerInquiry, $variables);

        if ($decision->result === CustomerAutoSendResult::Queued) {
            $this->recordNotification($incident, $customerId, OutageCustomerNotification::STAGE_INQUIRY, OutageCustomerNotification::DECISION_SENT, null, $isTest, $decision->log?->id);
            $this->logEvent($incident, 'Pertanyaan gangguan dikirim ke pelanggan #'.$customerId.' ('.($isTest ? 'uji' : 'aktif').').');

            return 'sent';
        }

        // Gagal gerbang (template nonaktif / saklar / dll) → batalkan percakapan.
        $conv->delete();
        $this->recordNotification($incident, $customerId, OutageCustomerNotification::STAGE_INQUIRY, OutageCustomerNotification::DECISION_SKIPPED, $this->gateReason($decision->result), $isTest);

        return 'skipped';
    }

    /** @return string|null alasan tidak layak, null bila layak. */
    private function ineligibleReason(OutageIncident $incident, OutageSetting $setting, int $customerId, int $subscriptionId, bool $isTest): ?string
    {
        if (in_array($customerId, self::NEVER_NOTIFY_CUSTOMER_IDS, true)) {
            return 'dikecualikan (pelanggan dilindungi)';
        }

        $customer = Customer::withoutGlobalScopes()->find($customerId);
        if ($customer === null) {
            return 'pelanggan tidak ditemukan';
        }
        if ($customer->auto_notify_opt_out) {
            return 'opt-out';
        }

        // Sudah ada percakapan untuk insiden+pelanggan ini → jangan tanya ganda.
        $existsConv = OutageCustomerConversation::query()
            ->where('incident_id', $incident->id)
            ->where('customer_id', $customerId)
            ->exists();
        if ($existsConv) {
            return 'sudah ada percakapan untuk insiden ini';
        }

        // Sudah menerima notif perbaikan (outage_customer_notice) di insiden sama.
        $gotNotice = OutageCustomerNotification::query()
            ->where('incident_id', $incident->id)
            ->where('customer_id', $customerId)
            ->whereIn('stage', [OutageCustomerNotification::STAGE_STARTED, OutageCustomerNotification::STAGE_UPDATED, OutageCustomerNotification::STAGE_RESOLVED])
            ->whereIn('decision', [OutageCustomerNotification::DECISION_SENT, OutageCustomerNotification::DECISION_SIMULATED])
            ->exists();
        if ($gotNotice) {
            return 'sudah menerima notif perbaikan di insiden ini';
        }

        // Cooldown 24 jam: pernah ditanya (percakapan apa pun) dalam cooldown.
        $cooldownCutoff = now()->subHours((int) $setting->inquiry_cooldown_hours);
        $recentlyAsked = OutageCustomerConversation::query()
            ->where('customer_id', $customerId)
            ->where('asked_at', '>=', $cooldownCutoff)
            ->exists();
        if ($recentlyAsked) {
            return 'sudah ditanya dalam 24 jam';
        }

        if ($isTest) {
            // Batas pertanyaan per insiden TEST.
            $askedTest = OutageCustomerConversation::query()
                ->where('incident_id', $incident->id)
                ->count();
            if ($askedTest >= (int) $setting->test_max_inquiry_per_incident) {
                return 'batas pertanyaan insiden TEST';
            }

            return null; // TEST dianggap down
        }

        // Status link WAJIB 'down' terverifikasi (exclude selfcheck_manual/
        // down_stale/suspect/unmonitored/online*/pppoe_*/checking).
        $status = $this->linkStatus($subscriptionId);
        if ($status !== LinkStatus::Down) {
            return 'tidak terpantau down / sudah pulih';
        }

        return null;
    }

    private function gateReason(CustomerAutoSendResult $result): string
    {
        return match ($result) {
            CustomerAutoSendResult::SkippedAutoNotifyOff => 'Notifikasi Otomatis OFF',
            CustomerAutoSendResult::SkippedTestMode => 'Mode Uji ON',
            CustomerAutoSendResult::SkippedOptOut => 'opt-out',
            CustomerAutoSendResult::SkippedTemplateInactive => 'template nonaktif',
            CustomerAutoSendResult::BreakerOpen => 'pemutus terbuka',
            CustomerAutoSendResult::SessionDown => 'sesi WA putus',
            default => $result->value,
        };
    }

    /**
     * @return array<string, string>
     */
    private function inquiryVariables(OutageIncident $incident, Customer $customer, int $subscriptionId): array
    {
        $downAt = $this->linkState($subscriptionId)?->down_detected_at
            ?? OutageIncidentCustomer::query()->where('incident_id', $incident->id)->where('subscription_id', $subscriptionId)->value('down_at')
            ?? $incident->opened_at;

        return [
            'customer_name' => $customer->name,
            'down_at' => $this->formatClock($downAt instanceof Carbon ? $downAt : ($downAt !== null ? Carbon::parse($downAt) : null)),
        ] + $this->companyVars($incident->tenant_id, $customer->reseller_id);
    }

    /**
     * Variabel pertanyaan untuk sebuah percakapan (dipakai kirim ulang/bantuan
     * oleh OutageCustomerConversationService). subscription_id diturunkan dari
     * anggota insiden.
     *
     * @return array<string, string>
     */
    public function inquiryVariablesFor(OutageIncident $incident, Customer $customer, OutageCustomerConversation $conv): array
    {
        $subId = OutageIncidentCustomer::query()
            ->where('incident_id', $incident->id)
            ->where('customer_id', $customer->id)
            ->value('subscription_id');

        return $this->inquiryVariables($incident, $customer, (int) $subId);
    }

    private function linkState(int $subscriptionId): ?CustomerLinkState
    {
        return CustomerLinkState::withoutGlobalScopes()
            ->where('subscription_id', $subscriptionId)
            ->first();
    }

    private function linkStatus(int $subscriptionId): ?LinkStatus
    {
        $status = CustomerLinkState::withoutGlobalScopes()
            ->where('subscription_id', $subscriptionId)
            ->value('status');

        if ($status instanceof LinkStatus) {
            return $status;
        }

        return is_string($status) ? LinkStatus::tryFrom($status) : null;
    }

    /** "HH:MM" / "HH:MM besok" / "HH:MM, j M"; "-" bila null. */
    private function formatClock(?Carbon $at): string
    {
        if ($at === null) {
            return '-';
        }
        $tz = config('app.timezone');
        $t = $at->copy()->timezone($tz);
        $hm = $t->format('H:i');
        $today = now()->timezone($tz)->startOfDay();
        $day = $t->copy()->startOfDay();
        $diff = (int) $today->diffInDays($day, false);
        if ($diff === 0) {
            return $hm;
        }
        if ($diff === 1) {
            return $hm.' besok';
        }

        return $hm.', '.$t->locale('id')->translatedFormat('j M');
    }

    private function recordNotification(OutageIncident $incident, int $customerId, string $stage, string $decision, ?string $reason, bool $isTest, ?int $logId = null): void
    {
        OutageCustomerNotification::create([
            'incident_id' => $incident->id,
            'customer_id' => $customerId,
            'stage' => $stage,
            'eta_at' => null,
            'decision' => $decision,
            'reason' => $reason,
            'is_test' => $isTest,
            'whatsapp_message_log_id' => $logId,
        ]);
    }

    private function logEvent(OutageIncident $incident, string $body): void
    {
        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'customer_inquiry',
            'body' => $body,
        ]);
    }

    private function isTestIncident(OutageIncident $incident): bool
    {
        return (bool) $incident->held || str_starts_with((string) $incident->scope_label, 'TEST');
    }

    private function testRecipient(int $tenantId): ?string
    {
        return WorkOrderDispatchSettings::forTenant($tenantId)->invoice_pdf_test_recipient;
    }

    /**
     * @return array<string, string>
     */
    private function companyFor(int $tenantId, ?int $resellerId): array
    {
        $key = $tenantId.':'.($resellerId ?? 'direct');

        return $this->companyCache[$key] ??= $this->company->resolveFor($tenantId, $resellerId);
    }

    /** @param array{sent:int,simulated:int,skipped:int} $stats */
    private function accumulate(array &$stats, string $result): void
    {
        $stats[$result] = ($stats[$result] ?? 0) + 1;
    }
}
