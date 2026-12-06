<?php

namespace App\Services\Network\Outage;

use App\Enums\CustomerAutoSendResult;
use App\Enums\OutageScopeType;
use App\Enums\WhatsappEventType;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageCustomerNotification;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Company\CompanyProfileService;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappTemplateService;
use App\Support\Whatsapp\OutageSendContext;
use Illuminate\Support\Collection;

/**
 * v0.10.4 — notifikasi gangguan SATU ARAH ke PELANGGAN (isi customerNotificationHook).
 *
 * Dipicu oleh OutageGroupConversationService untuk insiden MASSAL (vlan/odp/
 * nas/area_unknown) yang dijawab teknisi:
 *   - 'working' (YA + ETA)          → tahap STARTED (perbaikan + ETA)
 *   - 'extended' (BELUM / ganti ETA) → tahap UPDATED (ke yang sudah STARTED) +
 *                                      STARTED untuk pelanggan yang menyusul masuk
 *   - 'resolved' (insiden pulih)     → tahap RESOLVED (ke yang sudah STARTED/UPDATED)
 * Trigger lain ('no_work'/'no_answer'/'still_down') = no-op di sub-versi ini
 * (pertanyaan listrik/dicabut + tiket = v0.10.5).
 *
 * Mode (outage_settings.customer_notify_mode): off → tidak ada apa pun; uji →
 * insiden nyata DISIMULASIKAN (dicatat 'simulated', nol kirim), insiden TEST
 * (held) dikirim SUNGGUHAN ke nomor uji; aktif → insiden nyata lewat gerbang
 * KELAS URGENT (tetap diblok bila Notifikasi Otomatis OFF / Mode Uji ON),
 * insiden TEST tetap ke nomor uji.
 *
 * KELAS URGENT: lewat WhatsappGatewayService::queueOutageCustomerNotice →
 * gerbang dengan urgent=true (lewati jendela + plafon + slot batch; cek lain
 * tetap). OutageCustomerNotice TIDAK masuk autoEvents() → tak menghitung
 * plafon/pemutus invoice.
 */
class OutageCustomerNotifier
{
    /** Pelanggan yang TIDAK PERNAH menerima/ikut notif (bukan data uji). */
    private const NEVER_NOTIFY_CUSTOMER_IDS = [34, 571, 572, 573];

    private const MASS_SCOPES = [
        OutageScopeType::Vlan->value,
        OutageScopeType::Odp->value,
        OutageScopeType::Nas->value,
        OutageScopeType::AreaUnknown->value,
    ];

    /** Status link yang dianggap "down terverifikasi" (satu-satunya yang layak). */
    private const DOWN_STATUS = 'down';

    /** @var array<string, array<string, string>> cache resolveFor per "tenant:reseller" */
    private array $companyCache = [];

    public function __construct(
        private readonly WhatsappGatewayService $gateway,
        private readonly WhatsappTemplateService $templates,
        private readonly IncidentLocationService $location,
        private readonly CompanyProfileService $company,
    ) {}

    /**
     * Titik masuk dari customerNotificationHook. Idempoten + aman dipanggil
     * berulang (dedup per incident/customer/stage/eta).
     *
     * @return array{sent: int, simulated: int, skipped: int}
     */
    public function handle(OutageIncident $incident, string $trigger): array
    {
        $empty = ['sent' => 0, 'simulated' => 0, 'skipped' => 0];

        // Hanya insiden MASSAL (percakapan grup hanya untuk massal, tapi jaga
        // di sini juga agar service aman dipanggil langsung).
        if (! in_array($incident->scope_type->value, self::MASS_SCOPES, true)) {
            return $empty;
        }

        $setting = OutageSetting::forTenant($incident->tenant_id);
        $mode = $setting->customer_notify_mode ?? 'uji';
        if ($mode === 'off') {
            return $empty;
        }

        $stats = match ($trigger) {
            'working' => $this->runStarted($incident, $setting, $mode),
            'extended' => $this->runUpdated($incident, $setting, $mode),
            'resolved' => $this->runResolved($incident, $setting, $mode),
            default => $empty, // no_work / no_answer / still_down → v0.10.5
        };

        if ($stats !== $empty && ($stats['sent'] + $stats['simulated'] + $stats['skipped']) > 0) {
            $this->logTimeline($incident, $trigger, $stats);
        }

        return $stats;
    }

    // ---- per-tahap --------------------------------------------------------

    private function runStarted(OutageIncident $incident, OutageSetting $setting, string $mode): array
    {
        $stats = $this->issueStage($incident, $setting, $mode, OutageCustomerNotification::STAGE_STARTED, $this->downMembers($incident));

        // Kunci ganti pilihan vote grup begitu started pertama benar-benar
        // diterbitkan (sent/simulated) — lihat conversationClosed/lock di
        // OutageGroupConversationService.
        if (($stats['sent'] + $stats['simulated']) > 0 && $incident->customer_notified_at === null) {
            $incident->forceFill(['customer_notified_at' => now()])->save();
        }

        return $stats;
    }

    private function runUpdated(OutageIncident $incident, OutageSetting $setting, string $mode): array
    {
        // Pelanggan yang SUDAH menerima started SEBELUM pass ini (supaya late
        // joiner yang baru dapat started tidak langsung ikut dapat updated).
        $alreadyStarted = $this->recipientsWithStage($incident, OutageCustomerNotification::STAGE_STARTED);

        // 1) Late joiner: anggota down yang BELUM punya started → kirim started.
        $late = $this->issueStage($incident, $setting, $mode, OutageCustomerNotification::STAGE_STARTED, $this->downMembers($incident));

        // 2) Updated hanya ke yang sudah menerima started sebelumnya & masih down.
        $members = $this->downMembers($incident)->filter(fn (OutageIncidentCustomer $m) => in_array($m->customer_id, $alreadyStarted, true));
        $updated = $this->issueStage($incident, $setting, $mode, OutageCustomerNotification::STAGE_UPDATED, $members);

        return [
            'sent' => $late['sent'] + $updated['sent'],
            'simulated' => $late['simulated'] + $updated['simulated'],
            'skipped' => $late['skipped'] + $updated['skipped'],
        ];
    }

    private function runResolved(OutageIncident $incident, OutageSetting $setting, string $mode): array
    {
        // RESOLVED ke semua yang pernah menerima started/updated — termasuk
        // yang sudah pulih (justru memberi tahu sudah normal). Tanpa syarat down.
        $recipients = array_values(array_unique(array_merge(
            $this->recipientsWithStage($incident, OutageCustomerNotification::STAGE_STARTED),
            $this->recipientsWithStage($incident, OutageCustomerNotification::STAGE_UPDATED),
        )));

        if ($recipients === []) {
            return ['sent' => 0, 'simulated' => 0, 'skipped' => 0];
        }

        $members = OutageIncidentCustomer::query()
            ->where('incident_id', $incident->id)
            ->whereIn('customer_id', $recipients)
            ->get();

        return $this->issueStage($incident, $setting, $mode, OutageCustomerNotification::STAGE_RESOLVED, $members, requireDown: false);
    }

    /**
     * Inti: iterasi anggota, cek kelayakan + batas + dedup, kirim/simulasikan,
     * catat satu baris outage_customer_notifications per anggota.
     *
     * @param  Collection<int, OutageIncidentCustomer>  $members
     * @return array{sent: int, simulated: int, skipped: int}
     */
    private function issueStage(OutageIncident $incident, OutageSetting $setting, string $mode, string $stage, $members, bool $requireDown = true): array
    {
        $stats = ['sent' => 0, 'simulated' => 0, 'skipped' => 0];
        $isTest = $this->isTestIncident($incident);
        // Hanya 'updated' diversi per-ETA (tiap perpanjangan = notif baru).
        // 'started' sekali per pelanggan (eta_at null → dedup per-pelanggan,
        // tak terpengaruh perubahan ETA); 'resolved' sekali (eta_at null).
        $etaVersion = $stage === OutageCustomerNotification::STAGE_UPDATED ? $incident->eta_at : null;

        $testRecipient = $isTest ? $this->testRecipient($incident->tenant_id) : null;
        if ($isTest && ($testRecipient === null || $testRecipient === '')) {
            return $stats; // tak ada nomor uji → jangan kirim apa pun ke pelanggan nyata
        }

        // Event per tahap (teks dikelola di Template WA Gateway) + variabel yang
        // tidak bergantung pelanggan (region/eta), dihitung sekali.
        $event = $this->eventForStage($stage);
        $region = $this->location->customerNoticeRegion($incident);
        $etaStr = $this->formatEta($incident);

        foreach ($members as $m) {
            if ($this->alreadyRecorded($incident->id, $m->customer_id, $stage, $etaVersion)) {
                continue;
            }

            $customer = Customer::withoutGlobalScopes()->find($m->customer_id);
            if ($customer === null) {
                continue;
            }

            // Pengecualian keras: pelanggan yang tidak pernah ikut notif.
            if (in_array((int) $customer->id, self::NEVER_NOTIFY_CUSTOMER_IDS, true)) {
                $this->record($incident, $customer, $stage, $etaVersion, OutageCustomerNotification::DECISION_SKIPPED, 'dikecualikan (pelanggan dilindungi)', $isTest);
                $stats['skipped']++;

                continue;
            }

            if ($customer->auto_notify_opt_out) {
                $this->record($incident, $customer, $stage, $etaVersion, OutageCustomerNotification::DECISION_SKIPPED, 'opt-out', $isTest);
                $stats['skipped']++;

                continue;
            }

            // Kelayakan status: insiden TEST dianggap down; selain itu wajib
            // status link 'down' terverifikasi (exclude selfcheck_manual/
            // down_stale/suspect/unmonitored/online*/pppoe_*).
            if ($requireDown && ! $isTest && ! $this->isDownVerified($m)) {
                $this->record($incident, $customer, $stage, $etaVersion, OutageCustomerNotification::DECISION_SKIPPED, 'tidak terpantau down / sudah pulih', $isTest);
                $stats['skipped']++;

                continue;
            }

            // Batas.
            if ($this->overLimit($incident, $setting, $isTest, $stage)) {
                $this->record($incident, $customer, $stage, $etaVersion, OutageCustomerNotification::DECISION_SKIPPED, 'batas per insiden/jam', $isTest);
                $stats['skipped']++;

                continue;
            }

            $variables = $this->buildVariables($incident, $customer, $region, $etaStr);

            if ($isTest) {
                // Insiden TEST → kirim SUNGGUHAN ke nomor uji (bypass gerbang).
                $context = new OutageSendContext(
                    recipientOverride: $testRecipient,
                    isTest: true,
                    captionPrefix: "[UJI → {$customer->name}]\n",
                );
                $decision = $this->gateway->queueOutageCustomerNotice($event, $customer, $variables, $context);
                if ($decision->result === CustomerAutoSendResult::Queued) {
                    $this->record($incident, $customer, $stage, $etaVersion, OutageCustomerNotification::DECISION_SENT, null, true, $decision->log?->id);
                    $stats['sent']++;
                } else {
                    $this->record($incident, $customer, $stage, $etaVersion, OutageCustomerNotification::DECISION_SKIPPED, 'template nonaktif', true);
                    $stats['skipped']++;
                }

                continue;
            }

            if ($mode === 'uji') {
                // Insiden NYATA + mode uji → SIMULASI (tanpa kirim).
                $this->record($incident, $customer, $stage, $etaVersion, OutageCustomerNotification::DECISION_SIMULATED, null, false);
                $stats['simulated']++;

                continue;
            }

            // mode aktif → lewat gerbang KELAS URGENT (tetap diblok bila saklar
            // OFF / Mode Uji ON / opt-out / pemutus / sesi putus / template).
            $decision = $this->gateway->queueOutageCustomerNotice($event, $customer, $variables);
            [$decisionValue, $reason] = $this->mapGateResult($decision->result);
            $this->record($incident, $customer, $stage, $etaVersion, $decisionValue, $reason, false, $decision->log?->id);
            if ($decisionValue === OutageCustomerNotification::DECISION_SENT) {
                $stats['sent']++;
            } elseif ($decisionValue === OutageCustomerNotification::DECISION_SIMULATED) {
                $stats['simulated']++;
            } else {
                $stats['skipped']++;
            }
        }

        return $stats;
    }

    // ---- helpers ----------------------------------------------------------

    /**
     * @return Collection<int, OutageIncidentCustomer>
     */
    private function downMembers(OutageIncident $incident)
    {
        return OutageIncidentCustomer::query()
            ->where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->get();
    }

    private function isDownVerified(OutageIncidentCustomer $m): bool
    {
        // value('status') dikembalikan ter-cast ke LinkStatus (enum) oleh
        // Eloquent — normalkan ke string sebelum dibandingkan.
        $status = CustomerLinkState::query()
            ->where('subscription_id', $m->subscription_id)
            ->value('status');

        $statusValue = $status instanceof \BackedEnum ? $status->value : $status;

        return $statusValue === self::DOWN_STATUS;
    }

    /** @return list<int> customer_id yang punya baris tahap ini (sent/simulated). */
    private function recipientsWithStage(OutageIncident $incident, string $stage): array
    {
        return OutageCustomerNotification::query()
            ->where('incident_id', $incident->id)
            ->where('stage', $stage)
            ->whereIn('decision', [OutageCustomerNotification::DECISION_SENT, OutageCustomerNotification::DECISION_SIMULATED])
            ->pluck('customer_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function alreadyRecorded(int $incidentId, int $customerId, string $stage, $etaVersion): bool
    {
        return OutageCustomerNotification::query()
            ->where('incident_id', $incidentId)
            ->where('customer_id', $customerId)
            ->where('stage', $stage)
            ->when($etaVersion !== null, fn ($q) => $q->where('eta_at', $etaVersion))
            ->when($etaVersion === null, fn ($q) => $q->whereNull('eta_at'))
            ->exists();
    }

    private function overLimit(OutageIncident $incident, OutageSetting $setting, bool $isTest, string $stage): bool
    {
        if ($isTest) {
            // Insiden TEST: batas per TAHAP.
            $perStage = OutageCustomerNotification::query()
                ->where('incident_id', $incident->id)
                ->where('stage', $stage)
                ->whereIn('decision', [OutageCustomerNotification::DECISION_SENT, OutageCustomerNotification::DECISION_SIMULATED])
                ->count();

            return $perStage >= (int) $setting->test_max_per_incident;
        }

        $perIncident = OutageCustomerNotification::query()
            ->where('incident_id', $incident->id)
            ->whereIn('decision', [OutageCustomerNotification::DECISION_SENT, OutageCustomerNotification::DECISION_SIMULATED])
            ->count();
        if ($perIncident >= (int) $setting->customer_notify_max_per_incident) {
            return true;
        }

        $perHour = OutageCustomerNotification::query()
            ->whereIn('incident_id', OutageIncident::withoutGlobalScopes()->where('tenant_id', $incident->tenant_id)->pluck('id'))
            ->whereIn('decision', [OutageCustomerNotification::DECISION_SENT, OutageCustomerNotification::DECISION_SIMULATED])
            ->where('created_at', '>=', now()->subHour())
            ->count();

        return $perHour >= (int) $setting->customer_notify_max_per_hour;
    }

    private function eventForStage(string $stage): WhatsappEventType
    {
        return match ($stage) {
            OutageCustomerNotification::STAGE_UPDATED => WhatsappEventType::OutageCustomerNoticeUpdated,
            OutageCustomerNotification::STAGE_RESOLVED => WhatsappEventType::OutageCustomerNoticeResolved,
            default => WhatsappEventType::OutageCustomerNotice,
        };
    }

    /**
     * Variabel template gangguan. Teks lengkap kini ada di template WA
     * (per event); notifier hanya menyuplai nilai. {region}/{eta} dihitung
     * sekali per insiden lalu dipakai ulang; {company_name}/{cs_number}
     * di-cache per tenant+reseller.
     *
     * @return array<string, string>
     */
    private function buildVariables(OutageIncident $incident, Customer $customer, string $region, string $eta): array
    {
        $company = $this->companyFor($incident->tenant_id, $customer->reseller_id);
        $companyName = $company['brand_name'] !== ''
            ? $company['brand_name']
            : ($company['legal_name'] !== '' ? $company['legal_name'] : 'kami');

        return [
            'customer_name' => $customer->name,
            'region' => $region,
            'eta' => $eta,
            'company_name' => $companyName,
            'cs_number' => $company['cs'],
        ];
    }

    /**
     * {eta} = "HH:MM" bila ETA hari ini; "HH:MM besok" bila besok; "HH:MM, d M"
     * (mis. "08:30, 8 Des") bila lebih jauh. "-" bila ETA kosong (resolved
     * tak memakai {eta}).
     */
    private function formatEta(OutageIncident $incident): string
    {
        if ($incident->eta_at === null) {
            return '-';
        }

        $tz = config('app.timezone');
        $eta = $incident->eta_at->copy()->timezone($tz);
        $hm = $eta->format('H:i');
        $today = now()->timezone($tz)->startOfDay();
        $etaDay = $eta->copy()->startOfDay();
        $diffDays = (int) $today->diffInDays($etaDay, false);

        if ($diffDays === 0) {
            return $hm;
        }
        if ($diffDays === 1) {
            return $hm.' besok';
        }

        return $hm.', '.$eta->locale('id')->translatedFormat('j M');
    }

    /**
     * @return array{0: string, 1: ?string} [decision, reason]
     */
    private function mapGateResult(CustomerAutoSendResult $result): array
    {
        return match ($result) {
            CustomerAutoSendResult::Queued => [OutageCustomerNotification::DECISION_SENT, null],
            CustomerAutoSendResult::Simulated => [OutageCustomerNotification::DECISION_SIMULATED, null],
            CustomerAutoSendResult::SkippedAutoNotifyOff => [OutageCustomerNotification::DECISION_SKIPPED, 'Notifikasi Otomatis OFF'],
            CustomerAutoSendResult::SkippedTestMode => [OutageCustomerNotification::DECISION_SKIPPED, 'Mode Uji ON'],
            CustomerAutoSendResult::SkippedOptOut => [OutageCustomerNotification::DECISION_SKIPPED, 'opt-out'],
            CustomerAutoSendResult::SkippedTemplateInactive => [OutageCustomerNotification::DECISION_SKIPPED, 'template nonaktif'],
            CustomerAutoSendResult::BreakerOpen => [OutageCustomerNotification::DECISION_SKIPPED, 'pemutus terbuka'],
            CustomerAutoSendResult::SessionDown => [OutageCustomerNotification::DECISION_SKIPPED, 'sesi WA putus'],
            default => [OutageCustomerNotification::DECISION_SKIPPED, $result->value],
        };
    }

    private function record(OutageIncident $incident, Customer $customer, string $stage, $etaVersion, string $decision, ?string $reason, bool $isTest, ?int $logId = null): void
    {
        OutageCustomerNotification::create([
            'incident_id' => $incident->id,
            'customer_id' => $customer->id,
            'stage' => $stage,
            'eta_at' => $etaVersion,
            'decision' => $decision,
            'reason' => $reason,
            'is_test' => $isTest,
            'whatsapp_message_log_id' => $logId,
        ]);
    }

    private function logTimeline(OutageIncident $incident, string $trigger, array $stats): void
    {
        $stageLabel = match ($trigger) {
            'working' => 'perbaikan (started)',
            'extended' => 'update ETA (updated)',
            'resolved' => 'selesai (resolved)',
            default => $trigger,
        };

        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'customer_notify',
            'body' => "Notif pelanggan {$stageLabel}: {$stats['sent']} terkirim, {$stats['simulated']} simulasi, {$stats['skipped']} dikecualikan/dilewati.",
            'meta' => $stats + ['trigger' => $trigger, 'held' => (bool) $incident->held],
        ]);
    }

    /**
     * Insiden TEST = held ATAU scope_label berawalan "TEST". `held` dibersihkan
     * oleh `outage:test-group-alert --resolve` SEBELUM pemulihan diproses, jadi
     * tahap RESOLVED harus tetap dikenali TEST lewat scope_label (konsisten
     * dengan penanda TEST di v0.10.3: held + scope_label TEST%).
     */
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
}
