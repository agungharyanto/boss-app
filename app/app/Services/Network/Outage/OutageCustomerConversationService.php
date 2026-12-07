<?php

namespace App\Services\Network\Outage;

use App\Enums\LinkStatus;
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
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappGroupRouter;
use App\Support\WhatsappPhone;
use Illuminate\Support\Carbon;

/**
 * v0.10.5 — BALASAN + TIMER percakapan dua arah dengan pelanggan gangguan.
 *
 * handleInboundReply(): dipanggil PALING ATAS di
 * WhatsappIncomingMessageService::routeToConversationOrFallback — bila nomor
 * pengirim punya percakapan gangguan TERBUKA, pesan diproses di sini dan alur
 * japri lama (teknisi/WO/fallback) TIDAK berjalan; bila tidak ada, return false
 * dan alur lama jalan apa adanya.
 *
 * tick(): dipanggil command `outage:customer-conversation` tiap menit
 * (withoutOverlapping, idempoten, TANPA job delayed — semua keputusan waktu
 * dihitung ulang dari kolom percakapan): debounce pemicu individual, timeout
 * 30 menit → tiket, ETA → tanya ulang, "sudah tapi masih down" / "belum lewat
 * batas" → tiket, pulih → tutup.
 *
 * Semua kirim pesan pelanggan didelegasikan ke OutageCustomerInquiryService
 * (satu-satunya pembangun konteks kirim uji selain notifier) → jaminan "TEST →
 * hanya nomor uji" terpusat.
 */
class OutageCustomerConversationService
{
    public function __construct(
        private readonly OutageCustomerInquiryService $inquiry,
        private readonly OutageTicketService $tickets,
        private readonly WhatsappGatewayService $gateway,
        private readonly WhatsappGroupRouter $router,
        private readonly IncidentLocationService $location,
    ) {}

    // ---- inbound reply ---------------------------------------------------

    public function handleInboundReply(string $phone, string $text, ?int $resellerId): bool
    {
        $normalized = WhatsappPhone::normalize($phone);

        $conv = OutageCustomerConversation::query()
            ->where('recipient_phone', $normalized)
            ->whereIn('state', OutageCustomerConversation::OPEN_FOR_REPLY)
            ->orderByDesc('asked_at')
            ->orderByDesc('id')
            ->first();

        if ($conv === null) {
            return false; // tidak ada percakapan gangguan terbuka → alur lama
        }

        $conv->forceFill(['last_inbound_at' => now()])->save();

        $customer = Customer::withoutGlobalScopes()->find($conv->customer_id);
        $incident = OutageIncident::withoutGlobalScopes()->find($conv->incident_id);
        if ($customer === null || $incident === null) {
            return true; // percakapan rusak — tetap "ditangani" (jangan fallback)
        }

        // STATE asked = BELUM pernah menjawab valid.
        if ($conv->state === OutageCustomerConversation::STATE_ASKED) {
            $parsed = self::parseInquiryReply($text);
            if ($parsed === null) {
                // Pesan bantuan HANYA untuk yang belum pernah menjawab valid.
                $this->resendHelp($conv, $customer, $incident, WhatsappEventType::OutageCustomerInquiry, 'Mohon balas dengan angka 1–4.'."\n");

                return true;
            }
            $this->applyAnswer($conv, $customer, $incident, $parsed, isRalat: false);

            return true;
        }

        // STATE awaiting_followup = SUDAH menjawab valid (intentional).
        if ($conv->state === OutageCustomerConversation::STATE_AWAITING_FOLLOWUP) {
            // 1/sudah & 2/belum = jawaban follow-up (modem dinyalakan?).
            $reply = self::parseFollowupReply($text);
            if ($reply !== null) {
                $this->handleFollowup($conv, $customer, $incident, $reply);

                return true;
            }
            // 3/4/kata kunci/durasi = ralat jawaban awal (c).
            $parsed = self::parseInquiryReply($text);
            if ($parsed !== null) {
                $this->handleReplyWhileAnswered($conv, $customer, $incident, $parsed);

                return true;
            }
            // Tak dikenali + sudah menjawab → teruskan ke alur japri lama (b).
            $this->logEvent($incident, 'customer', 'customer_inquiry_passthrough', 'Pesan tak dikenali setelah menjawab (follow-up) — diteruskan ke alur biasa: '.$this->mask($text));

            return false;
        }

        // STATE answered_waiting = SUDAH menjawab valid.
        $parsed = self::parseInquiryReply($text);
        if ($parsed === null) {
            // (b) Tak dikenali setelah menjawab → TANPA pesan bantuan; diteruskan
            // ke alur japri lama (seolah tak ada percakapan outage).
            $this->logEvent($incident, 'customer', 'customer_inquiry_passthrough', 'Pesan tak dikenali setelah menjawab — diteruskan ke alur biasa: '.$this->mask($text));

            return false;
        }
        $this->handleReplyWhileAnswered($conv, $customer, $incident, $parsed);

        return true;
    }

    /**
     * Balasan valid saat pelanggan SUDAH menjawab: sama → tanpa balasan;
     * berbeda → RALAT (jawaban terbaru menang).
     */
    private function handleReplyWhileAnswered(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident, array $parsed): void
    {
        $newSig = $this->answerSignature($parsed);
        if ($newSig === $conv->answer_signature) {
            $this->logEvent($incident, 'customer', 'customer_inquiry_repeat', 'Jawaban sama diulang — tanpa balasan.');

            return;
        }

        $this->applyAnswer($conv, $customer, $incident, $parsed, isRalat: true);
    }

    private function handleFollowup(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident, string $reply): void
    {
        if ($reply === 'sudah') {
            // Pantau 15 menit; masih down → tiket (lihat tick).
            $recheck = (int) OutageSetting::forTenant($incident->tenant_id)->inquiry_debounce_minutes;
            $conv->forceFill([
                'state' => OutageCustomerConversation::STATE_ANSWERED_WAITING,
                'answer' => OutageCustomerConversation::ANSWER_INTENTIONAL,
                'eta_at' => now()->addMinutes($recheck),
            ])->save();
            $this->sendAck($conv, $customer, $incident, 'modem sudah dinyalakan', 'Kami pantau koneksi Anda beberapa menit ke depan.');
            $this->logEvent($incident, 'customer', 'customer_inquiry_followup', 'Follow-up: modem sudah dinyalakan — pantau '.$recheck.' menit.');

            return;
        }

        // belum → perpanjang sekali; setelah itu masih down → tiket (tick).
        $extend = (int) OutageSetting::forTenant($incident->tenant_id)->followup_extend_minutes;
        $eta = now()->addMinutes($extend);
        $conv->forceFill([
            'state' => OutageCustomerConversation::STATE_ANSWERED_WAITING,
            'answer' => OutageCustomerConversation::ANSWER_INTENTIONAL,
            'eta_at' => $eta,
        ])->save();
        $this->sendAck($conv, $customer, $incident, 'modem belum dinyalakan', 'Kami akan memeriksa kembali sekitar pukul '.$this->formatClock($eta).'.');
        $this->logEvent($incident, 'customer', 'customer_inquiry_followup', 'Follow-up: modem belum dinyalakan — perpanjang '.$extend.' menit.');
    }

    // ---- aksi per jawaban ------------------------------------------------

    /**
     * Terapkan jawaban pelanggan (pertama ATAU ralat). isRalat=true → awalan
     * "Jawaban Anda kami perbarui:" + info grup "jawaban diralat → …" + (bila
     * ralat DARI 'tidak tahu' ke 1/2/3) batalkan tiket yang belum diambil.
     *
     * @param  array{answer: string, intent?: string, eta_minutes?: int}  $parsed
     */
    private function applyAnswer(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident, array $parsed, bool $isRalat): void
    {
        $answer = $parsed['answer'];
        $sig = $this->answerSignature($parsed);
        $previous = $conv->answer;
        $prefix = $isRalat ? 'Jawaban Anda kami perbarui:'."\n" : '';

        // Ralat DARI "tidak tahu" (none) KE 1/2/3 → tiket belum diambil ditutup
        // "dibatalkan"; sudah diambil → dibiarkan + info grup (di ticket service).
        if ($isRalat && $previous === OutageCustomerConversation::ANSWER_NONE && $answer !== OutageCustomerConversation::ANSWER_NONE) {
            $this->tickets->cancelUntaken($incident, 'pelanggan meralat');
        }

        if ($answer === OutageCustomerConversation::ANSWER_POWER) {
            $conv->forceFill([
                'state' => OutageCustomerConversation::STATE_ANSWERED_WAITING,
                'answer' => OutageCustomerConversation::ANSWER_POWER,
                'answer_signature' => $sig,
                'eta_at' => null,
                'followup_sent_at' => null,
            ])->save();
            $this->sendAck($conv, $customer, $incident, 'listrik padam', 'Internet akan tersambung kembali otomatis setelah listrik menyala. Bila tidak, silakan hubungi CS kami.', $prefix);
            $what = 'listrik padam';
            $this->maybeMarkPowerOutage($incident);
        } elseif ($answer === OutageCustomerConversation::ANSWER_INTENTIONAL) {
            $eta = $this->computeIntentionalEta($incident, $parsed);
            $conv->forceFill([
                'state' => OutageCustomerConversation::STATE_ANSWERED_WAITING,
                'answer' => OutageCustomerConversation::ANSWER_INTENTIONAL,
                'answer_signature' => $sig,
                'eta_at' => $eta,
                'followup_sent_at' => null,
            ])->save();
            $this->sendAck($conv, $customer, $incident, 'modem sengaja dimatikan', 'Kami akan memeriksa kembali sekitar pukul '.$this->formatClock($eta).'.', $prefix);
            $what = 'sengaja dimatikan s/d '.$this->formatClock($eta);
        } else { // none
            $conv->forceFill([
                'state' => OutageCustomerConversation::STATE_ANSWERED_WAITING,
                'answer' => OutageCustomerConversation::ANSWER_NONE,
                'answer_signature' => $sig,
                'eta_at' => null,
                'ticket_triggered' => true,
                'followup_sent_at' => null,
            ])->save();
            $this->tickets->open($incident, 'pelanggan tidak tahu penyebab', $customer->name); // idempoten
            $this->sendAck($conv, $customer, $incident, 'tidak ada apa-apa', 'Laporan gangguan Anda sudah kami teruskan ke teknisi (kode '.$incident->code.'). Kami akan segera menanganinya.', $prefix);
            $what = 'tidak ada apa-apa → tiket dibuat';
        }

        $this->postGroupInfo($incident, $customer, $isRalat ? 'jawaban diralat → '.$what : $what);
        $this->logEvent($incident, 'customer', 'customer_inquiry_answer', ($isRalat ? 'RALAT ' : '').'Jawaban pelanggan #'.$customer->id.': '.$what.'.');
    }

    /** power | none | intentional:short|long | intentional:duration:N */
    private function answerSignature(array $parsed): string
    {
        if (($parsed['answer'] ?? null) === OutageCustomerConversation::ANSWER_INTENTIONAL) {
            $intent = $parsed['intent'] ?? 'short';

            return $intent === 'duration'
                ? 'intentional:duration:'.((int) ($parsed['eta_minutes'] ?? 60))
                : 'intentional:'.$intent;
        }

        return (string) ($parsed['answer'] ?? '');
    }

    private function resendHelp(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident, WhatsappEventType $event, string $prefix): void
    {
        $max = (int) OutageSetting::forTenant($incident->tenant_id)->inquiry_max_help_resend;
        if ($conv->help_sent_count >= $max) {
            // Habis — diam (akan diperlakukan tanpa jawaban saat timeout/ETA).
            $this->logEvent($incident, 'customer', 'customer_inquiry_unrecognized', 'Balasan tak dikenali (bantuan habis) — diabaikan: '.$this->mask($conv->state));

            return;
        }

        $vars = $event === WhatsappEventType::OutageCustomerInquiry
            ? $this->inquiry->inquiryVariablesFor($incident, $customer, $conv)
            : ['customer_name' => $customer->name] + $this->inquiry->companyVars($incident->tenant_id, $customer->reseller_id);

        $this->inquiry->sendForConversation($conv, $customer, $event, $vars, $prefix);
        $conv->increment('help_sent_count');
        $this->logEvent($incident, 'customer', 'customer_inquiry_help', 'Balasan tak dikenali — kirim ulang pertanyaan ('.($conv->help_sent_count).'/'.$max.').');
    }

    // ---- tick (timer) ----------------------------------------------------

    /**
     * @return array{triggered_individual: int, followups: int, tickets: int, closed: int, reopened: int}
     */
    public function tick(int $tenantId): array
    {
        $stats = ['triggered_individual' => 0, 'followups' => 0, 'tickets' => 0, 'closed' => 0, 'reopened' => 0];

        // 1) Pemicu INDIVIDUAL (down ≥ debounce).
        $ind = $this->inquiry->triggerIndividualDue($tenantId);
        $stats['triggered_individual'] = $ind['sent'] + $ind['simulated'];

        $setting = OutageSetting::forTenant($tenantId);
        $timeout = (int) $setting->inquiry_reply_timeout_minutes;

        // 2) Timer per percakapan terbuka (termasuk expired untuk pesan pulih).
        $conversations = OutageCustomerConversation::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('state', OutageCustomerConversation::OPEN_FOR_RECOVERY)
            ->get();

        foreach ($conversations as $conv) {
            $incident = OutageIncident::withoutGlobalScopes()->find($conv->incident_id);
            $customer = Customer::withoutGlobalScopes()->find($conv->customer_id);
            if ($incident === null || $customer === null) {
                continue;
            }

            // Prioritas: pulih → tutup.
            if ($this->recoveredFor($conv, $incident)) {
                $this->closeRecovered($conv, $customer, $incident);
                $stats['closed']++;

                continue;
            }

            if ($conv->state === OutageCustomerConversation::STATE_ASKED) {
                if ($conv->asked_at !== null && $conv->asked_at->lte(now()->subMinutes($timeout))) {
                    $this->timeoutToTicket($conv, $customer, $incident);
                    $stats['tickets']++;
                }

                continue;
            }

            if ($conv->state === OutageCustomerConversation::STATE_ANSWERED_WAITING
                && $conv->answer === OutageCustomerConversation::ANSWER_INTENTIONAL
                && $conv->eta_at !== null
                && $conv->eta_at->lte(now())) {
                if ($conv->followup_sent_at === null) {
                    $this->sendFollowup($conv, $customer, $incident);
                    $stats['followups']++;
                } else {
                    // ETA ulang (sudah/belum) terlewat + masih down → tiket.
                    $conv->forceFill([
                        'eta_at' => null,
                        'ticket_triggered' => true,
                    ])->save();
                    $this->tickets->open($incident, 'modem dilaporkan menyala tapi masih terputus', $customer->name);
                    $this->logEvent($incident, 'system', 'customer_inquiry_ticket', 'ETA terlewat & masih down → tiket.');
                    $stats['tickets']++;
                }
            }
        }

        // 3) Tiket yang dilaporkan SELESAI tapi pelanggan masih down > 10 menit
        // → buka lagi (pola still_down).
        $stats['reopened'] = $this->reopenStuckTickets($tenantId, $setting);

        return $stats;
    }

    private function reopenStuckTickets(int $tenantId, OutageSetting $setting): int
    {
        $cutoff = now()->subMinutes((int) $setting->group_answer_timeout_minutes);

        $done = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('ticket_status', OutageIncident::TICKET_DONE)
            ->whereNotNull('ticket_closed_at')
            ->where('ticket_closed_at', '<=', $cutoff)
            ->where('status', OutageStatus::Open->value)
            ->get();

        $count = 0;
        foreach ($done as $incident) {
            $stillDown = OutageIncidentCustomer::where('incident_id', $incident->id)->whereNull('recovered_at')->count();
            if ($stillDown <= 0) {
                continue;
            }
            $this->tickets->reopen($incident, "dilaporkan selesai tapi masih {$stillDown} pelanggan terpantau down");
            $this->logEvent($incident, 'system', 'ticket_reopen_still_down', "Tiket dibuka lagi — masih {$stillDown} pelanggan down 10 menit setelah SELESAI.");
            $count++;
        }

        return $count;
    }

    private function timeoutToTicket(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident): void
    {
        $conv->forceFill([
            'state' => OutageCustomerConversation::STATE_EXPIRED,
            'answer' => OutageCustomerConversation::ANSWER_UNKNOWN,
            'ticket_triggered' => true,
        ])->save();

        $this->tickets->open($incident, 'tidak ada jawaban pelanggan', $customer->name);
        $this->postGroupInfo($incident, $customer, 'tanpa jawaban → tiket dibuat');
        $this->logEvent($incident, 'system', 'customer_inquiry_timeout', 'Tanpa jawaban '.OutageSetting::forTenant($incident->tenant_id)->inquiry_reply_timeout_minutes.' menit → tiket.');
    }

    private function sendFollowup(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident): void
    {
        $conv->forceFill([
            'state' => OutageCustomerConversation::STATE_AWAITING_FOLLOWUP,
            'followup_sent_at' => now(),
            'eta_at' => null,
            'help_sent_count' => 0,
        ])->save();

        $vars = ['customer_name' => $customer->name] + $this->inquiry->companyVars($incident->tenant_id, $customer->reseller_id);
        $this->inquiry->sendForConversation($conv, $customer, WhatsappEventType::OutageCustomerInquiryFollowup, $vars);
        $this->recordStage($incident, $customer->id, OutageCustomerNotification::STAGE_FOLLOWUP, $conv->is_test);
        $this->logEvent($incident, 'system', 'customer_inquiry_followup_sent', 'ETA tiba & masih down → tanya ulang (modem dinyalakan?).');
    }

    private function closeRecovered(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident): void
    {
        $conv->forceFill([
            'state' => OutageCustomerConversation::STATE_CLOSED,
            'closed_reason' => 'recovered',
        ])->save();

        $vars = ['customer_name' => $customer->name] + $this->inquiry->companyVars($incident->tenant_id, $customer->reseller_id);
        $this->inquiry->sendForConversation($conv, $customer, WhatsappEventType::OutageCustomerInquiryClosed, $vars);
        $this->recordStage($incident, $customer->id, OutageCustomerNotification::STAGE_CLOSED, $conv->is_test);
        $this->logEvent($incident, 'system', 'customer_inquiry_closed', 'Koneksi pulih — percakapan ditutup, pesan normal dikirim.');
    }

    // ---- helpers ---------------------------------------------------------

    private function sendAck(OutageCustomerConversation $conv, Customer $customer, OutageIncident $incident, string $jawaban, string $tindakLanjut, string $prefix = ''): void
    {
        $vars = [
            'customer_name' => $customer->name,
            'jawaban' => $jawaban,
            'tindak_lanjut' => $tindakLanjut,
        ] + $this->inquiry->companyVars($incident->tenant_id, $customer->reseller_id);

        $this->inquiry->sendForConversation($conv, $customer, WhatsappEventType::OutageCustomerInquiryAck, $vars, $prefix);
        $this->recordStage($incident, $customer->id, OutageCustomerNotification::STAGE_ACK, $conv->is_test);
    }

    private function computeIntentionalEta(OutageIncident $incident, array $parsed): Carbon
    {
        $intent = $parsed['intent'] ?? 'short';
        $tz = config('app.timezone');
        $now = now();

        if ($intent === 'duration') {
            $minutes = min(1440, max(1, (int) ($parsed['eta_minutes'] ?? 60)));

            return $now->copy()->addMinutes($minutes);
        }

        if ($intent === 'long') {
            $until = (string) OutageSetting::forTenant($incident->tenant_id)->intentional_long_until;
            [$h, $m] = array_pad(explode(':', $until), 2, '0');
            $target = $now->copy()->timezone($tz)->setTime((int) $h, (int) $m, 0);
            if ($now->timezone($tz)->gte($target)) {
                return $now->copy()->addHours(3);
            }

            return $target;
        }

        // short (2) → +1 jam.
        return $now->copy()->addHour();
    }

    private function maybeMarkPowerOutage(OutageIncident $incident): void
    {
        $threshold = (int) OutageSetting::forTenant($incident->tenant_id)->mass_power_threshold;

        $powerCount = OutageCustomerConversation::query()
            ->where('incident_id', $incident->id)
            ->where('answer', OutageCustomerConversation::ANSWER_POWER)
            ->count();

        if ($powerCount >= $threshold && $incident->cause !== 'power_outage') {
            $incident->forceFill(['cause' => 'power_outage'])->save();
            $this->logEvent($incident, 'system', 'customer_inquiry_power', "≥{$threshold} pelanggan melapor listrik padam → insiden ditandai power_outage (berhenti menanya sisanya).");
        }
    }

    private function recoveredFor(OutageCustomerConversation $conv, OutageIncident $incident): bool
    {
        if ($incident->status === OutageStatus::Resolved) {
            return true;
        }
        if ($conv->is_test) {
            return false; // TEST hanya ditutup saat insiden di-resolve (--resolve)
        }

        $member = OutageIncidentCustomer::query()
            ->where('incident_id', $incident->id)
            ->where('customer_id', $conv->customer_id)
            ->first();
        if ($member !== null && $member->recovered_at !== null) {
            return true;
        }

        $subId = $member?->subscription_id;
        if ($subId !== null) {
            $status = CustomerLinkState::withoutGlobalScopes()->where('subscription_id', $subId)->value('status');
            $status = $status instanceof LinkStatus ? $status : (is_string($status) ? LinkStatus::tryFrom($status) : null);
            if ($status !== null && $status->isHealthy()) {
                return true;
            }
        }

        return false;
    }

    private function postGroupInfo(OutageIncident $incident, Customer $customer, string $what): void
    {
        $group = $this->router->resolveStrict($incident->tenant_id, WhatsappEventType::OutageGroupAlert->value);
        if ($group === null) {
            return;
        }

        $region = $this->location->customerNoticeRegion($incident);
        $text = "ℹ️ {$incident->code} · {$customer->name} ({$region}): {$what}";

        $this->gateway->buildAndQueueForGroup(
            WhatsappEventType::OutageGroupAlert,
            $incident->tenant_id,
            $group->jid,
            ['outage_message' => $text],
            $group->session_key,
        );
    }

    private function recordStage(OutageIncident $incident, int $customerId, string $stage, bool $isTest): void
    {
        OutageCustomerNotification::create([
            'incident_id' => $incident->id,
            'customer_id' => $customerId,
            'stage' => $stage,
            'eta_at' => null,
            'decision' => OutageCustomerNotification::DECISION_SENT,
            'reason' => null,
            'is_test' => $isTest,
        ]);
    }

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

    private function mask(string $text): string
    {
        $t = trim($text);

        return mb_strlen($t) > 40 ? mb_substr($t, 0, 40).'…' : $t;
    }

    private function logEvent(OutageIncident $incident, string $actorType, string $kind, string $body): void
    {
        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => $actorType,
            'kind' => $kind,
            'body' => $body,
        ]);
    }

    // ---- parsing (murni, testable) --------------------------------------

    /**
     * @return array{answer: string, intent?: string, eta_minutes?: int}|null
     */
    public static function parseInquiryReply(string $text): ?array
    {
        $t = strtolower(trim($text));
        if ($t === '') {
            return null;
        }

        // Durasi bebas ("2 jam", "90 menit", "1 jam 30 menit") = sengaja dimatikan.
        $minutes = self::parseDurationMinutes($t);
        if ($minutes !== null) {
            return ['answer' => self::ANSWER_INTENTIONAL_STR, 'intent' => 'duration', 'eta_minutes' => $minutes];
        }

        // Angka tunggal 1-4.
        if (preg_match('/(?<!\d)([1-4])(?!\d)/', $t, $m)) {
            return match ($m[1]) {
                '1' => ['answer' => self::ANSWER_POWER_STR],
                '2' => ['answer' => self::ANSWER_INTENTIONAL_STR, 'intent' => 'short'],
                '3' => ['answer' => self::ANSWER_INTENTIONAL_STR, 'intent' => 'long'],
                default => ['answer' => self::ANSWER_NONE_STR],
            };
        }

        // Kata kunci.
        if (preg_match('/\b(listrik|padam|mati lampu|pln|mati listrik)\b/', $t)) {
            return ['answer' => self::ANSWER_POWER_STR];
        }
        if (preg_match('/\bsebentar\b/', $t)) {
            return ['answer' => self::ANSWER_INTENTIONAL_STR, 'intent' => 'short'];
        }
        if (preg_match('/\b(dimatikan|lama|hari ini|matiin)\b/', $t)) {
            return ['answer' => self::ANSWER_INTENTIONAL_STR, 'intent' => 'long'];
        }
        if (preg_match('/\b(tidak tahu|tidak|nggak|ngga|gak|ga|aman|normal)\b/', $t)) {
            return ['answer' => self::ANSWER_NONE_STR];
        }

        return null;
    }

    /** @return 'sudah'|'belum'|null */
    public static function parseFollowupReply(string $text): ?string
    {
        $t = strtolower(trim($text));
        if ($t === '') {
            return null;
        }
        if (preg_match('/(?<!\d)1(?!\d)/', $t) || preg_match('/\b(sudah|udah|sdh|ya)\b/', $t)) {
            return 'sudah';
        }
        if (preg_match('/(?<!\d)2(?!\d)/', $t) || preg_match('/\b(belum|blm)\b/', $t)) {
            return 'belum';
        }

        return null;
    }

    /** "N jam" / "N menit" / "N jam M menit" → total menit; null bila tak ada. */
    private static function parseDurationMinutes(string $s): ?int
    {
        $total = 0;
        $found = false;
        if (preg_match('/(\d+)\s*(jam|j)\b/', $s, $m)) {
            $total += (int) $m[1] * 60;
            $found = true;
        }
        if (preg_match('/(\d+)\s*(menit|min)\b/', $s, $m)) {
            $total += (int) $m[1];
            $found = true;
        }

        return $found ? max(1, $total) : null;
    }

    private const ANSWER_POWER_STR = 'power';

    private const ANSWER_INTENTIONAL_STR = 'intentional';

    private const ANSWER_NONE_STR = 'none';
}
