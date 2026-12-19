<?php

namespace App\Services\Network\Outage;

use App\Enums\OutageGroupState;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\WhatsappEventType;
use App\Models\Customer;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\OutageTicketDigest;
use App\Models\Technician;
use App\Models\User;
use App\Models\WhatsappNotificationGroup;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappGroupGatewayClient;
use App\Services\Whatsapp\WhatsappGroupRouter;
use App\Support\Outage\OutageLink;
use App\Support\WhatsappPhone;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.3 — percakapan grup teknisi 2 arah untuk insiden MASSAL.
 *
 * Dua pintu masuk:
 *   - tick(tenantId): dipanggil command `outage:group-conversation` tiap menit
 *     (withoutOverlapping, idempoten, TANPA job delayed) — menggerakkan state
 *     machine: kirim alert, timeout 10 menit, pengingat T-5 ETA, pengingat
 *     ETA terlewat, peringatan "masih N down", pesan pulih.
 *   - handleGroupAnswer(...): dipanggil WhatsappIncomingMessageService saat
 *     pesan/vote masuk dari grup gangguan terdaftar.
 *
 * Pemicu alert (tick): insiden massal (vlan/odp/nas/area_unknown) verified,
 * group_state None, dibuka SETELAH baseline (group_alert_baseline_at — insiden
 * lama TIDAK di-alert), group_alert_enabled ON, DAN ada route eksplisit
 * (resolveStrict — TIDAK fallback ke grup Support default).
 *
 * Notifikasi PELANGGAN bukan sub-versi ini (v0.10.4): customerNotificationHook()
 * sengaja no-op (titik kait).
 */
class OutageGroupConversationService
{
    /** Opsi poll alert awal ("ada pekerjaan?") — label = sumber kebenaran parse. */
    public const OPT_YA_30 = 'Ya, ~30 menit';

    public const OPT_YA_60 = 'Ya, ~1 jam';

    public const OPT_YA_120 = 'Ya, ~2 jam';

    public const OPT_TIDAK = 'Tidak ada pekerjaan';

    /** Opsi poll "sudah selesai?" (T-5 sebelum ETA / peringatan masih down). */
    public const OPT_DONE = 'Sudah selesai';

    public const OPT_BELUM_30 = 'Belum, +30 menit';

    public const OPT_BELUM_60 = 'Belum, +1 jam';

    private const MASS_SCOPES = [
        OutageScopeType::Vlan->value,
        OutageScopeType::Odp->value,
        OutageScopeType::Nas->value,
        OutageScopeType::AreaUnknown->value,
    ];

    private const DEFAULT_YA_ETA = 60;

    private const DEFAULT_BELUM_ETA = 30;

    /** Jeda minimum antar pengingat ETA-terlewat (menit). */
    private const OVERDUE_REMINDER_EVERY = 30;

    public function __construct(
        private readonly WhatsappGatewayService $gateway,
        private readonly WhatsappGroupGatewayClient $groupClient,
        private readonly WhatsappGroupRouter $router,
        private readonly IncidentLocationService $location,
        private readonly OutageCustomerNotifier $customerNotifier,
        private readonly OutageCustomerInquiryService $customerInquiry,
        private readonly OutageTicketService $tickets,
        private readonly OutageGroupMessenger $messenger,
    ) {}

    /**
     * @return array{alerts: int, timeouts: int, reminders: int, recoveries: int, skipped_no_route: bool}
     */
    public function tick(int $tenantId): array
    {
        $setting = OutageSetting::forTenant($tenantId);

        $stats = ['alerts' => 0, 'timeouts' => 0, 'reminders' => 0, 'recoveries' => 0, 'skipped_no_route' => false];

        // v0.10.7 — panen id induk async (ticket_message_id / digest) dari log
        // yang sudah terkirim, supaya reply-threading berikutnya punya induk.
        $this->messenger->harvestPendingParents($tenantId);

        // Pesan pulih diproses TERLEPAS dari saklar (insiden yang percakapannya
        // sudah dibuka sebelumnya layak diberi penutup walau saklar baru mati).
        $group = $this->router->resolveStrict($tenantId, WhatsappEventType::OutageGroupAlert->value);

        if ($group !== null) {
            $stats['recoveries'] = $this->processRecoveries($tenantId, $group);
        }

        if (! $setting->group_alert_enabled) {
            return $stats;
        }

        if ($group === null) {
            $stats['skipped_no_route'] = true;

            return $stats;
        }

        $open = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', OutageStatus::Open->value)
            ->whereIn('scope_type', self::MASS_SCOPES)
            ->where('verified', true)
            ->get();

        foreach ($open as $incident) {
            $state = $incident->group_state ?? OutageGroupState::None;

            if ($state === OutageGroupState::None) {
                if ($this->maybeSendAlert($incident, $group, $setting)) {
                    $stats['alerts']++;
                }

                continue;
            }

            if ($state === OutageGroupState::Asked) {
                if ($this->maybeTimeout($incident, $group, $setting)) {
                    $stats['timeouts']++;
                }

                continue;
            }

            if (in_array($state, [OutageGroupState::Working, OutageGroupState::AwaitingDone], true)) {
                if ($this->maybeEtaReminders($incident, $group, $setting)) {
                    $stats['reminders']++;
                }

                continue;
            }

            if ($state === OutageGroupState::DoneReported) {
                if ($this->maybeStillDownWarning($incident, $group, $setting)) {
                    $stats['reminders']++;
                }
            }
        }

        // v0.10.7 (K4) — kirim SATU ringkasan per menit untuk tiket tertahan.
        $this->tickets->sendPendingDigest($tenantId, $group);

        return $stats;
    }

    // ---- tick helpers ---------------------------------------------------

    private function maybeSendAlert(OutageIncident $incident, WhatsappNotificationGroup $group, OutageSetting $setting): bool
    {
        // Hanya insiden yang dibuka SETELAH baseline (insiden lama = baseline,
        // tidak di-alert). Baseline null = fitur belum pernah dinyalakan.
        $baseline = $setting->group_alert_baseline_at;
        if ($baseline === null || $incident->opened_at === null || $incident->opened_at->lessThan($baseline)) {
            return false;
        }

        $question = "Gangguan {$incident->code} ({$this->location->label($incident)}) — ada yang sedang/akan mengerjakan?";
        $options = [self::OPT_YA_30, self::OPT_YA_60, self::OPT_YA_120, self::OPT_TIDAK];

        $pollId = $this->sendPoll($incident, $group, $question, $options);
        if ($pollId === null) {
            return false; // gagal kirim poll — coba lagi siklus berikutnya
        }

        $incident->forceFill([
            'group_poll_id' => $pollId,
            'group_message_id' => $pollId,
            'group_asked_at' => now(),
            'group_state' => OutageGroupState::Asked->value,
        ])->save();

        $this->sendText($incident, $group, $this->alertDetailText($incident));

        $this->logEvent($incident, 'system', 'group_alert', "Alert gangguan {$incident->code} dikirim ke grup teknisi (poll + detail).");

        return true;
    }

    private function maybeTimeout(OutageIncident $incident, WhatsappNotificationGroup $group, OutageSetting $setting): bool
    {
        // v0.10.3 — insiden UJI yang ditahan tidak di-timeout jadi "tidak ada
        // jawaban" (yang akan menterminalkan percakapan sebelum Agung sempat
        // menguji vote/SELESAI dari HP). Tetap Asked sampai dijawab.
        if ($incident->held) {
            return false;
        }

        if ($incident->group_asked_at === null) {
            return false;
        }

        if ($incident->group_asked_at->gt(now()->subMinutes($setting->group_answer_timeout_minutes))) {
            return false; // belum lewat timeout
        }

        $incident->forceFill([
            'group_state' => OutageGroupState::NoAnswer->value,
            'cause' => 'no_technician_work',
        ])->save();

        $this->sendText($incident, $group, "Gangguan {$incident->code}: tidak ada jawaban dalam {$setting->group_answer_timeout_minutes} menit — dianggap tidak ada pekerjaan dari sisi teknisi.");
        $this->logEvent($incident, 'system', 'group_no_answer', "Tidak ada jawaban dalam {$setting->group_answer_timeout_minutes} menit — dianggap TIDAK.");
        $this->customerNotificationHook($incident, 'no_answer');

        return true;
    }

    private function maybeEtaReminders(OutageIncident $incident, WhatsappNotificationGroup $group, OutageSetting $setting): bool
    {
        if ($incident->eta_at === null) {
            return false;
        }

        $now = now();

        // T-5 sebelum ETA: tanya "sudah selesai?" sekali (reminder_sent_at null).
        if ($incident->group_state === OutageGroupState::Working
            && $incident->reminder_sent_at === null
            && $now->gte($incident->eta_at->copy()->subMinutes($setting->group_pre_eta_reminder_minutes))
            && $now->lt($incident->eta_at)) {
            $question = "Gangguan {$incident->code}: ETA hampir habis — sudah selesai?";
            $pollId = $this->sendPoll($incident, $group, $question, [self::OPT_DONE, self::OPT_BELUM_30, self::OPT_BELUM_60]);
            if ($pollId === null) {
                return false;
            }
            $incident->forceFill([
                'group_poll_id' => $pollId,
                'group_state' => OutageGroupState::AwaitingDone->value,
                'reminder_sent_at' => $now,
            ])->save();
            $this->logEvent($incident, 'system', 'group_pre_eta', 'Pengingat T-5 sebelum ETA dikirim (poll sudah selesai?).');

            return true;
        }

        // ETA terlewat tanpa SELESAI: pengingat maks 1x / OVERDUE_REMINDER_EVERY menit.
        if ($now->gte($incident->eta_at)) {
            $lastReminder = $incident->reminder_sent_at;
            if ($lastReminder !== null && $lastReminder->gt($now->copy()->subMinutes(self::OVERDUE_REMINDER_EVERY))) {
                return false;
            }
            $this->sendText($incident, $group, "Gangguan {$incident->code}: ETA sudah lewat dan belum ada konfirmasi selesai. Mohon update: ketik {$incident->code} SELESAI, atau {$incident->code} BELUM 30.");
            $incident->forceFill(['reminder_sent_at' => $now])->save();
            $this->logEvent($incident, 'system', 'group_overdue', 'Pengingat ETA terlewat dikirim.');

            return true;
        }

        return false;
    }

    private function maybeStillDownWarning(OutageIncident $incident, WhatsappNotificationGroup $group, OutageSetting $setting): bool
    {
        // 10 menit setelah SELESAI dilaporkan (reminder_sent_at = waktu SELESAI).
        if ($incident->reminder_sent_at === null) {
            return false;
        }
        if ($incident->reminder_sent_at->gt(now()->subMinutes($setting->group_answer_timeout_minutes))) {
            return false;
        }

        $activeDown = OutageIncidentCustomer::where('incident_id', $incident->id)->whereNull('recovered_at')->count();
        if ($activeDown <= 0) {
            return false; // sudah beres — pesan pulih ditangani processRecoveries saat insiden resolved
        }

        $question = "Gangguan {$incident->code}: dilaporkan SELESAI tapi masih {$activeDown} pelanggan terpantau down — ETA baru?";
        $pollId = $this->sendPoll($incident, $group, $question, [self::OPT_YA_30, self::OPT_YA_60, self::OPT_DONE]);
        if ($pollId === null) {
            return false;
        }
        $incident->forceFill([
            'group_poll_id' => $pollId,
            'group_state' => OutageGroupState::Working->value,
            'eta_at' => null,
            'reminder_sent_at' => null,
        ])->save();
        $this->logEvent($incident, 'system', 'group_still_down', "Peringatan masih {$activeDown} pelanggan down dikirim (poll ETA baru).");
        $this->customerNotificationHook($incident, 'still_down');

        return true;
    }

    /**
     * Insiden yang SUDAH resolved tapi percakapannya belum ditutup → kirim
     * pesan pulih sekali, set group_state Resolved.
     */
    private function processRecoveries(int $tenantId, WhatsappNotificationGroup $group): int
    {
        $pending = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', OutageStatus::Resolved->value)
            ->whereNotNull('group_message_id')
            ->whereNotIn('group_state', [OutageGroupState::Resolved->value, OutageGroupState::None->value])
            ->get();

        $count = 0;
        foreach ($pending as $incident) {
            $this->sendText($incident, $group, "Gangguan {$incident->code} ({$this->location->label($incident)}) sudah pulih. Terima kasih. Percakapan ditutup.");
            $incident->forceFill(['group_state' => OutageGroupState::Resolved->value])->save();
            $this->logEvent($incident, 'system', 'group_recovered', 'Insiden pulih — pesan pulih dikirim, percakapan ditutup.');
            // v0.10.4 — notif pelanggan tahap RESOLVED (ke yang sudah menerima
            // started/updated). Notifier sendiri yang memutuskan kelayakan/mode.
            $this->customerNotificationHook($incident, 'resolved');
            $count++;
        }

        return $count;
    }

    // ---- incoming answer ------------------------------------------------

    /**
     * Dipanggil webhook saat pesan/vote masuk dari grup gangguan terdaftar.
     *
     * @param  list<string>  $pollOptionNames  nama opsi terpilih (poll_vote); kosong untuk teks
     * @param  list<string>  $pollOptionHashes  hash hex SHA-256 opsi (cadangan bila nama tak terpetakan gateway)
     * @param  array{phone?: string, is_lid?: bool, push_name?: string}  $responder
     */
    public function handleGroupAnswer(
        WhatsappNotificationGroup $group,
        ?string $text,
        array $pollOptionNames,
        array $pollOptionHashes,
        array $responder,
        ?string $pollMessageId,
        ?string $quotedMessageId,
    ): void {
        $tenantId = $group->tenant_id;

        // Cadangan: kalau gateway tak bisa memetakan hash→nama, petakan di sini
        // (hash SHA-256 label opsi yang kita kenal).
        if ($pollOptionNames === [] && $pollOptionHashes !== []) {
            $pollOptionNames = $this->namesFromHashes($pollOptionHashes);
        }

        $answer = $pollOptionNames !== []
            ? $this->parsePollOptions($pollOptionNames)
            : ($text !== null ? self::parseAnswer($text) : null);

        if ($answer === null) {
            // Vote poll dikosongkan (semua pilihan dibatalkan): teks null, tanpa
            // opsi/hash, tapi mereferensikan poll → catat + abaikan (bukan error).
            if ($text === null && $pollMessageId !== null && $pollMessageId !== '') {
                $incident = $this->findIncidentForAnswer($tenantId, $pollMessageId, $quotedMessageId, null);
                if ($incident !== null && ! $this->conversationClosed($incident)) {
                    $this->logEvent($incident, 'technician', 'group_answer_empty', 'Vote dikosongkan (pilihan dibatalkan) — diabaikan.', $this->resolveResponderIdentity($tenantId, $responder));
                }
            }

            return; // bukan jawaban yang dikenali — abaikan
        }

        // v0.10.7 (K5) — perintah tiket (AMBIL/SELESAI) TANPA kode & TANPA reply
        // & TANPA poll: > 1 tiket terbuka → minta kode; tepat 1 → terapkan;
        // 0 → balas "tidak ada tiket" (v0.10.9: tidak lagi diam).
        $isTicketCmd = in_array($answer['action'] ?? null, ['AMBIL', 'SELESAI'], true);
        $hasQuote = $quotedMessageId !== null && $quotedMessageId !== '';
        $noTarget = empty($answer['code'])
            && ! $hasQuote
            && ($pollMessageId === null || $pollMessageId === '');

        // Identitas pengirim di-resolve lebih awal — dipakai jalur v0.10.9
        // "unmatched quote" DAN logEvent perintah di bawah.
        $identity = $this->resolveResponderIdentity($tenantId, $responder);

        if ($isTicketCmd && $noTarget) {
            // K5 — perintah tiket tanpa kode/reply/poll.
            $incident = $this->resolveTicketByOpenCount($group, $tenantId);
            if ($incident === null) {
                return; // sudah dibalas: minta kode (>1) atau "tidak ada tiket" (0)
            }
        } else {
            $incident = $this->findIncidentForAnswer($tenantId, $pollMessageId, $quotedMessageId, $answer['code'] ?? null);

            // v0.10.9 — reply quoted yang TIDAK cocok ke insiden mana pun tidak
            // boleh berakhir diam. Perlakukan seperti perintah tanpa target (K5)
            // untuk perintah tiket; untuk jawaban valid non-tiket, balas singkat.
            if ($incident === null && $hasQuote) {
                if ($isTicketCmd) {
                    $incident = $this->resolveTicketByOpenCount($group, $tenantId);
                    if ($incident === null) {
                        Log::info('outage: reply quoted tak cocok & bukan tepat 1 tiket terbuka — sudah dibalas (minta kode / tidak ada tiket).', ['tenant_id' => $tenantId, 'quoted' => $quotedMessageId, 'action' => $answer['action'] ?? null]);

                        return;
                    }
                    $this->logEvent($incident, $identity['is_admin'] ? 'admin' : 'technician', 'group_answer_unmatched_quote', "Reply quoted tak cocok insiden mana pun — diarahkan ke satu-satunya tiket terbuka {$incident->code}.", $identity);
                } else {
                    $this->replyGroupPlain($group, 'Balasan Anda tidak terhubung ke insiden yang masih aktif.');
                    Log::info('outage: reply quoted non-tiket tak cocok insiden mana pun — dibalas singkat.', ['tenant_id' => $tenantId, 'quoted' => $quotedMessageId, 'action' => $answer['action'] ?? null]);

                    return;
                }
            } elseif ($incident === null) {
                return; // tanpa quote & tak ketemu → diam (kode salah / obrolan biasa)
            }
        }

        // Insiden benar-benar ditutup (pulih/resolved) → catat tapi abaikan.
        // CATATAN: NoAnswer SENGAJA tidak memblokir di sini — selama insiden
        // masih terbuka, pemilih boleh mengganti pilihan (mis. TIDAK → YA).
        if ($incident->status === OutageStatus::Resolved || $incident->group_state === OutageGroupState::Resolved) {
            $this->logEvent($incident, 'technician', 'group_answer_ignored', "Jawaban {$answer['action']} diabaikan (percakapan sudah ditutup).", $identity);

            return;
        }

        // v0.10.5 — AMBIL tiket (di luar alur vote poll). Hanya bila ada tiket
        // aktif (open/in_progress).
        if (($answer['action'] ?? null) === 'AMBIL') {
            if (! $this->tickets->hasActiveTicket($incident)) {
                $this->logEvent($incident, 'technician', 'ticket_ambil_no_ticket', "AMBIL {$incident->code} diabaikan — tidak ada tiket aktif.", $identity);

                return;
            }

            // v0.10.7 (K3) — hanya teknisi tertugas (atau admin override) yang
            // boleh AMBIL.
            if (! $identity['is_admin'] && ! $this->tickets->isAssignee($incident, $identity)) {
                $this->tickets->replyGroup($incident, "Tiket {$incident->code} ditugaskan ke {$this->tickets->assigneeLabel($incident)}. Untuk mengalihkan, minta admin.");
                $this->logEvent($incident, 'technician', 'ticket_ambil_rejected', "AMBIL {$incident->code} ditolak — {$this->who($identity)} bukan teknisi tertugas.", $identity);

                return;
            }
            if ($identity['is_admin'] && ! $this->tickets->isAssignee($incident, $identity)) {
                $this->logEvent($incident, 'admin', 'ticket_ambil_override', "AMBIL {$incident->code} oleh admin {$this->who($identity)} (override — bukan teknisi tertugas).", $identity);
            }

            $this->tickets->assign($incident, $identity);

            return;
        }

        // v0.10.7 (K3) — SELESAI pada tiket yang SUDAH diambil: hanya pengambil
        // (ticket_assigned_user_id) atau admin yang boleh menutup.
        if (($answer['action'] ?? null) === 'SELESAI'
            && $incident->ticket_status === OutageIncident::TICKET_IN_PROGRESS) {
            $isTaker = $incident->ticket_assigned_user_id !== null
                && ($identity['user_id'] ?? null) !== null
                && (int) $incident->ticket_assigned_user_id === (int) $identity['user_id'];
            if (! $isTaker && ! $identity['is_admin']) {
                $taker = $incident->ticket_assigned_label ?: 'penanggung jawab';
                $this->tickets->replyGroup($incident, "Tiket {$incident->code} sedang ditangani {$taker}. Hanya pengambil (atau admin) yang bisa menandai SELESAI.");
                $this->logEvent($incident, 'technician', 'ticket_selesai_rejected', "SELESAI {$incident->code} ditolak — {$this->who($identity)} bukan pengambil.", $identity);

                return;
            }
            if (! $isTaker && $identity['is_admin']) {
                $this->logEvent($incident, 'admin', 'ticket_selesai_override', "SELESAI {$incident->code} oleh admin {$this->who($identity)} (override).", $identity);
            }
        }

        // v0.10.4 — begitu notifikasi PELANGGAN diterbitkan (customer_notified_at
        // terisi), arah tak boleh DIBALIK: TIDAK (no_technician_work) diblokir —
        // kami sudah memberi tahu pelanggan bahwa perbaikan sedang berlangsung.
        // BELUM (perpanjang ETA), YA (ganti ETA), dan SELESAI tetap DITERIMA —
        // justru memicu notif 'updated'/'resolved' ke pelanggan.
        if ($incident->customer_notified_at !== null && ($answer['action'] ?? null) === 'TIDAK') {
            $this->logEvent($incident, 'technician', 'group_answer_locked', 'Jawaban TIDAK diabaikan (notifikasi perbaikan sudah dikirim ke pelanggan — arah tak bisa dibalik).', $identity);

            return;
        }

        $group = $this->router->resolveStrict($tenantId, WhatsappEventType::OutageGroupAlert->value) ?? $group;

        // Ganti pilihan per PEMILIH: vote terbaru menang.
        $voterKey = $this->voterKey($identity, $responder);
        $signature = $this->decisionSignature($answer);
        $previous = $incident->group_votes[$voterKey] ?? null;
        $this->recordVote($incident, $voterKey, $answer, $signature);

        // Pilihan SAMA dikirim ulang → tanpa balasan (idempoten).
        if ($previous !== null && ($previous['signature'] ?? null) === $signature) {
            $this->logEvent($incident, 'technician', 'group_answer_repeat', "Pilihan sama ({$answer['action']}) dikirim ulang — tanpa balasan.", $identity);

            return;
        }

        // Pemilih ini punya pilihan BERBEDA sebelumnya → ini perubahan nyata.
        $changed = $previous !== null;

        match ($answer['action']) {
            'YA' => $this->applyYa($incident, $group, $answer['eta'], $identity, $changed),
            'TIDAK' => $this->applyTidak($incident, $group, $identity, $changed),
            'SELESAI' => $this->applySelesai($incident, $group, $identity, $changed),
            'BELUM' => $this->applyBelum($incident, $group, $answer['eta'], $identity, $changed),
            default => null,
        };
    }

    private function conversationClosed(OutageIncident $incident): bool
    {
        return $incident->status === OutageStatus::Resolved
            || $incident->group_state === OutageGroupState::Resolved
            || $incident->customer_notified_at !== null;
    }

    /** Signature keputusan untuk deteksi "pilihan sama" per pemilih. */
    private function decisionSignature(array $answer): string
    {
        return match ($answer['action']) {
            'YA' => 'YA|'.($answer['eta'] ?? ''),
            'BELUM' => 'BELUM|'.($answer['eta'] ?? ''),
            default => $answer['action'],
        };
    }

    /**
     * Kunci pemilih (stabil per insiden, tanpa menyimpan nomor mentah — nomor
     * di-hash). technician_id > nomor (hash) > push_name > anon.
     *
     * @param  array<string, mixed>  $identity
     * @param  array{phone?: string, is_lid?: bool, push_name?: string}  $responder
     */
    private function voterKey(array $identity, array $responder): string
    {
        if (($identity['technician_id'] ?? null) !== null) {
            return 'tech:'.$identity['technician_id'];
        }

        $phone = $responder['phone'] ?? null;
        if ($phone !== null && $phone !== '') {
            $isLid = (bool) ($responder['is_lid'] ?? false);
            $basis = $isLid ? $phone : WhatsappPhone::normalize($phone);

            return ($isLid ? 'lid:' : 'pn:').substr(hash('sha256', $basis), 0, 16);
        }

        $pushName = $identity['push_name'] ?? null;
        if ($pushName !== null && $pushName !== '') {
            return 'name:'.$pushName;
        }

        return 'anon';
    }

    private function recordVote(OutageIncident $incident, string $voterKey, array $answer, string $signature): void
    {
        $votes = $incident->group_votes ?? [];
        $votes[$voterKey] = [
            'action' => $answer['action'],
            'eta' => $answer['eta'] ?? null,
            'signature' => $signature,
            'at' => now()->toIso8601String(),
        ];
        $incident->forceFill(['group_votes' => $votes])->save();
    }

    private function applyYa(OutageIncident $incident, WhatsappNotificationGroup $group, ?int $eta, array $identity, bool $changed = false): void
    {
        $eta = $eta ?? self::DEFAULT_YA_ETA;
        $etaAt = now()->addMinutes($eta);
        // TIDAK → YA / ganti ETA: set ETA baru (membatalkan efek TIDAK).
        $incident->forceFill([
            'cause' => 'technician_work',
            'eta_at' => $etaAt,
            'group_state' => OutageGroupState::Working->value,
            'group_answered_by' => $identity,
            'reminder_sent_at' => null,
        ])->save();

        $msg = $changed
            ? "Jawaban diubah oleh {$this->who($identity)}: {$incident->code} dikerjakan, ETA {$eta} menit."
            : "Diterima — {$this->who($identity)} mengerjakan {$incident->code}, ETA {$eta} menit. Kami ingatkan menjelang ETA.";
        $this->sendText($incident, $group, $msg);
        $this->logEvent($incident, 'technician', 'group_answer_ya', ($changed ? 'UBAH→' : '')."YA — dikerjakan, ETA {$eta} menit.", $identity);
        $this->customerNotificationHook($incident, 'working');
    }

    private function applyTidak(OutageIncident $incident, WhatsappNotificationGroup $group, array $identity, bool $changed = false): void
    {
        // YA → TIDAK: batalkan eta_at (jangan tinggalkan ETA basi dari YA).
        $incident->forceFill([
            'cause' => 'no_technician_work',
            'eta_at' => null,
            'group_state' => OutageGroupState::NoAnswer->value,
            'group_answered_by' => $identity,
            'reminder_sent_at' => null,
        ])->save();

        $msg = $changed
            ? "Jawaban diubah oleh {$this->who($identity)}: {$incident->code} tidak ada pekerjaan dari sisi teknisi."
            : "Diterima — {$incident->code} tidak ada pekerjaan dari sisi teknisi.";
        $this->sendText($incident, $group, $msg);
        $this->logEvent($incident, 'technician', 'group_answer_tidak', ($changed ? 'UBAH→' : '').'TIDAK — tidak ada pekerjaan.', $identity);
        $this->customerNotificationHook($incident, 'no_work');
    }

    private function applySelesai(OutageIncident $incident, WhatsappNotificationGroup $group, array $identity, bool $changed = false): void
    {
        $incident->forceFill([
            'group_state' => OutageGroupState::DoneReported->value,
            'group_answered_by' => $identity,
            'reminder_sent_at' => now(), // penanda waktu SELESAI untuk cek "masih down" 10 menit
        ])->save();

        // v0.10.5 — SATU balasan per perintah. Bila insiden bertiket, SELESAI
        // juga menutup tiket (Terbuka/Ditangani → Selesai) TAPI markDone tak
        // mengirim balasannya sendiri (announce:false) — satu pesan gabungan
        // di bawah. Pemantauan "masih down 10 menit → buka lagi" di
        // OutageCustomerConversationService::tick (reopenStuckTickets).
        $hasTicket = $this->tickets->hasActiveTicket($incident);
        if ($hasTicket) {
            $this->tickets->markDone($incident, $identity, announce: false);
            $msg = $changed
                ? "Jawaban diubah oleh {$this->who($identity)}: {$incident->code} (tiket) ditandai SELESAI. Kami pantau pemulihannya."
                : "Diterima — {$incident->code} (tiket) ditandai SELESAI oleh {$this->who($identity)}. Kami pantau pemulihannya.";
        } else {
            $msg = $changed
                ? "Jawaban diubah oleh {$this->who($identity)}: {$incident->code} dilaporkan SELESAI. Kami pantau pemulihannya."
                : "Diterima — {$incident->code} dilaporkan SELESAI oleh {$this->who($identity)}. Kami pantau pemulihannya.";
        }

        $this->sendText($incident, $group, $msg);
        $this->logEvent($incident, 'technician', 'group_answer_selesai', ($changed ? 'UBAH→' : '').'SELESAI dilaporkan.', $identity);
    }

    private function applyBelum(OutageIncident $incident, WhatsappNotificationGroup $group, ?int $eta, array $identity, bool $changed = false): void
    {
        $eta = $eta ?? self::DEFAULT_BELUM_ETA;
        $incident->forceFill([
            'eta_at' => now()->addMinutes($eta),
            'group_state' => OutageGroupState::Working->value,
            'group_answered_by' => $identity,
            'reminder_sent_at' => null,
        ])->save();

        $msg = $changed
            ? "Jawaban diubah oleh {$this->who($identity)}: {$incident->code} diperpanjang {$eta} menit."
            : "Diterima — {$incident->code} diperpanjang {$eta} menit.";
        $this->sendText($incident, $group, $msg);
        $this->logEvent($incident, 'technician', 'group_answer_belum', ($changed ? 'UBAH→' : '')."BELUM — perpanjang {$eta} menit.", $identity);
        $this->customerNotificationHook($incident, 'extended');
    }

    private function findIncidentForAnswer(int $tenantId, ?string $pollMessageId, ?string $quotedMessageId, ?string $code): ?OutageIncident
    {
        $base = fn () => OutageIncident::withoutGlobalScopes()->where('tenant_id', $tenantId);

        if ($pollMessageId !== null && $pollMessageId !== '') {
            $found = $base()->where('group_poll_id', $pollMessageId)->first();
            if ($found !== null) {
                return $found;
            }
        }

        if ($quotedMessageId !== null && $quotedMessageId !== '') {
            // v0.10.7 (K1) — reply ke pesan alert (group_message_id/poll) ATAU
            // pesan tiket (ticket_message_id) menautkan ke insiden.
            $found = $base()->where(function ($q) use ($quotedMessageId) {
                $q->where('group_message_id', $quotedMessageId)
                    ->orWhere('group_poll_id', $quotedMessageId)
                    ->orWhere('ticket_message_id', $quotedMessageId);
            })->first();
            if ($found !== null) {
                return $found;
            }

            // Reply ke pesan RINGKASAN (digest) K4: bisa menaungi > 1 tiket.
            // Kembalikan null di sini (butuh kode) kecuali tepat satu tiket di
            // digest itu — K5 ditangani pemanggil.
            $digest = OutageTicketDigest::where('tenant_id', $tenantId)
                ->where('group_message_id', $quotedMessageId)
                ->first();
            if ($digest !== null) {
                $inDigest = $base()->where('ticket_digest_id', $digest->id)->get();
                if ($inDigest->count() === 1) {
                    return $inDigest->first();
                }

                return null; // > 1 tiket di ringkasan → butuh kode (K4/K5)
            }
        }

        if ($code !== null) {
            $found = $base()->where('code', $code)->first();
            if ($found !== null) {
                return $found;
            }
        }

        // Tanpa kode/quote/poll id: hanya aman bila PERSIS satu percakapan aktif.
        $active = $base()
            ->whereIn('group_state', [
                OutageGroupState::Asked->value,
                OutageGroupState::Working->value,
                OutageGroupState::AwaitingDone->value,
                OutageGroupState::DoneReported->value,
            ])
            ->get();

        return $active->count() === 1 ? $active->first() : null;
    }

    // ---- parsing (murni, testable) --------------------------------------

    /**
     * @param  list<string>  $optionNames
     * @return array{action: string, eta: ?int, code: ?string}|null
     */
    private function parsePollOptions(array $optionNames): ?array
    {
        foreach ($optionNames as $name) {
            $answer = match ($name) {
                self::OPT_YA_30 => ['action' => 'YA', 'eta' => 30, 'code' => null],
                self::OPT_YA_60 => ['action' => 'YA', 'eta' => 60, 'code' => null],
                self::OPT_YA_120 => ['action' => 'YA', 'eta' => 120, 'code' => null],
                self::OPT_TIDAK => ['action' => 'TIDAK', 'eta' => null, 'code' => null],
                self::OPT_DONE => ['action' => 'SELESAI', 'eta' => null, 'code' => null],
                self::OPT_BELUM_30 => ['action' => 'BELUM', 'eta' => 30, 'code' => null],
                self::OPT_BELUM_60 => ['action' => 'BELUM', 'eta' => 60, 'code' => null],
                default => null,
            };
            if ($answer !== null) {
                return $answer;
            }
        }

        return null;
    }

    /**
     * Parse perintah teks: `G0123 YA 60` / `G0123 TIDAK` / `G0123 SELESAI` /
     * `G0123 BELUM 30`; kode & ETA opsional (reply tanpa kode, YA tanpa menit).
     *
     * @return array{action: string, eta: ?int, code: ?string}|null
     */
    public static function parseAnswer(string $text): ?array
    {
        $t = trim($text);
        if ($t === '') {
            return null;
        }

        $code = null;
        if (preg_match('/\bG0*(\d+)\b/i', $t, $m)) {
            $code = 'G'.str_pad($m[1], 4, '0', STR_PAD_LEFT);
        }

        // Buang kode & kata aksi sebelum mengurai ETA (hindari digit kode ikut
        // terbaca sebagai menit).
        $rest = preg_replace('/\bG0*\d+\b/i', ' ', $t) ?? $t;
        $rest = preg_replace('/\b(ya|tidak|ga|gak|selesai|belum|beres|ambil)\b/i', ' ', $rest) ?? $rest;
        $eta = self::parseEtaMinutes($rest);

        // v0.10.5 — AMBIL tiket (teknisi mengambil tanggung jawab). Dicek sebelum
        // SELESAI agar "AMBIL" tidak salah terbaca.
        // v0.10.7 (K1) — sinonim perintah tiket tanpa kode: "otw" → AMBIL,
        // "done" → SELESAI (selain "ambil"/"saya ambil"/"selesai"/"beres").
        if (preg_match('/\b(ambil|otw)\b/i', $t)) {
            return ['action' => 'AMBIL', 'eta' => null, 'code' => $code];
        }
        if (preg_match('/\b(selesai|beres|done)\b/i', $t)) {
            return ['action' => 'SELESAI', 'eta' => null, 'code' => $code];
        }
        if (preg_match('/\bbelum\b/i', $t)) {
            return ['action' => 'BELUM', 'eta' => $eta, 'code' => $code];
        }
        if (preg_match('/\b(tidak|ga|gak)\b/i', $t)) {
            return ['action' => 'TIDAK', 'eta' => null, 'code' => $code];
        }
        if (preg_match('/\bya\b/i', $t)) {
            return ['action' => 'YA', 'eta' => $eta, 'code' => $code];
        }

        return null;
    }

    /** Semua label opsi poll yang mungkin dikirim service ini. */
    public static function allPollOptions(): array
    {
        return [
            self::OPT_YA_30, self::OPT_YA_60, self::OPT_YA_120, self::OPT_TIDAK,
            self::OPT_DONE, self::OPT_BELUM_30, self::OPT_BELUM_60,
        ];
    }

    /**
     * Petakan hash hex SHA-256 → label opsi, mencocokkan ke label yang kita
     * kenal (gateway memakai whatsmeow.HashPollOptions = sha256 nama opsi).
     *
     * @param  list<string>  $hexHashes
     * @return list<string>
     */
    private function namesFromHashes(array $hexHashes): array
    {
        $map = [];
        foreach (self::allPollOptions() as $label) {
            $map[hash('sha256', $label)] = $label;
        }

        $names = [];
        foreach ($hexHashes as $h) {
            $key = strtolower($h);
            if (isset($map[$key])) {
                $names[] = $map[$key];
            }
        }

        return $names;
    }

    /** `60`/`90` → menit; `1j`/`1 jam`/`2jam` → ×60; null bila tak ada angka. */
    public static function parseEtaMinutes(string $s): ?int
    {
        $s = strtolower(trim($s));

        if (preg_match('/(\d+)\s*(jam|j)\b/', $s, $m)) {
            return (int) $m[1] * 60;
        }
        if (preg_match('/(\d+)\s*(menit|min|m)?\b/', $s, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    // ---- kirim + budget -------------------------------------------------

    private function sendPoll(OutageIncident $incident, WhatsappNotificationGroup $group, string $question, array $options): ?string
    {
        if (! $this->withinBudget($incident, $group)) {
            return null;
        }

        $pollId = $this->groupClient->sendPoll($group->session_key, $group->jid, $question, $options);
        if ($pollId === null) {
            return null;
        }

        $this->recordSent($incident, 'poll');

        return $pollId;
    }

    private function sendText(OutageIncident $incident, WhatsappNotificationGroup $group, string $text): bool
    {
        if (! $this->withinBudget($incident, $group)) {
            return false;
        }

        // v0.10.7 (K1) — pesan insiden massal = reply ke pesan alert/poll induk.
        $this->messenger->sendIncidentMessage($incident, $group, $text);

        $this->recordSent($incident, 'text');

        return true;
    }

    /** v0.10.7 (K5) — minta kode tiket (plain, tanpa insiden spesifik). */
    private function askForTicketCode(WhatsappNotificationGroup $group): void
    {
        $this->replyGroupPlain($group, 'Ada lebih dari satu tiket terbuka. Sebutkan kode tiket (G####) atau reply pesan tiketnya.');
    }

    /**
     * v0.10.9 — kirim teks singkat ke grup TANPA insiden spesifik (reuse jalur
     * buildAndQueueForGroup yang sama dengan askForTicketCode). Dipakai untuk
     * balasan K5 ("tidak ada tiket") dan jalur "unmatched quote" non-tiket,
     * supaya balasan grup tidak pernah berakhir diam.
     */
    private function replyGroupPlain(WhatsappNotificationGroup $group, string $text): void
    {
        $this->gateway->buildAndQueueForGroup(
            WhatsappEventType::OutageGroupAlert,
            $group->tenant_id,
            $group->jid,
            ['outage_message' => $text],
            $group->session_key,
        );
    }

    /**
     * v0.10.7 (K5) / v0.10.9 — resolusi perintah tiket tanpa target spesifik.
     * > 1 tiket terbuka → minta kode (balas) → null; 0 → balas "tidak ada tiket"
     * → null; tepat 1 → kembalikan insidennya. Null = pemanggil WAJIB return
     * (sudah dibalas; tidak boleh diam).
     */
    private function resolveTicketByOpenCount(WhatsappNotificationGroup $group, int $tenantId): ?OutageIncident
    {
        $openTickets = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('ticket_status', [OutageIncident::TICKET_OPEN, OutageIncident::TICKET_IN_PROGRESS])
            ->get();

        if ($openTickets->count() > 1) {
            $this->askForTicketCode($group);

            return null;
        }

        $incident = $openTickets->first();
        if ($incident === null) {
            $this->replyGroupPlain($group, 'Tidak ada tiket terbuka yang cocok.');

            return null;
        }

        return $incident;
    }

    private function withinBudget(OutageIncident $incident, WhatsappNotificationGroup $group): bool
    {
        $setting = OutageSetting::forTenant($incident->tenant_id);

        if ($incident->group_messages_sent >= $setting->group_max_messages_per_incident) {
            return false;
        }

        $tenantLastHour = OutageIncidentEvent::query()
            ->whereIn('incident_id', OutageIncident::withoutGlobalScopes()->where('tenant_id', $incident->tenant_id)->pluck('id'))
            ->where('kind', 'group_sent')
            ->where('occurred_at', '>=', now()->subHour())
            ->count();

        return $tenantLastHour < $setting->group_max_messages_per_hour;
    }

    private function recordSent(OutageIncident $incident, string $kind): void
    {
        $incident->increment('group_messages_sent');
        $this->logEvent($incident, 'system', 'group_sent', "Pesan grup terkirim ({$kind}).");
    }

    // ---- util -----------------------------------------------------------

    private function alertDetailText(OutageIncident $incident): string
    {
        $sample = OutageIncidentCustomer::where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->take(3)
            ->pluck('customer_id');

        $names = Customer::withoutGlobalScopes()
            ->whereIn('id', $sample)
            ->pluck('name')
            ->all();

        $opened = $incident->opened_at?->timezone(config('app.timezone'))->format('H:i') ?? '-';

        $lines = [];
        $lines[] = "⚠️ {$incident->code} · {$this->location->label($incident)}";

        $sejak = "Terdampak {$incident->affected_count} pelanggan sejak {$opened}";
        if ($names !== []) {
            $sejak .= ' ('.implode(', ', $names).')';
        }
        $lines[] = $sejak;

        foreach ($this->location->mapLinks($incident) as $link) {
            $lines[] = "📍 {$link['code']}: {$link['url']}";
        }

        $lines[] = '🗺 Peta: '.OutageLink::map($incident->code).' (butuh login)';

        $lines[] = '';
        $lines[] = 'Jawab lewat poll di atas, atau ketik:';
        $lines[] = "• {$incident->code} YA 60  (dikerjakan, ETA 60 menit)";
        $lines[] = "• {$incident->code} TIDAK";
        $lines[] = "• {$incident->code} SELESAI";
        $lines[] = "• {$incident->code} BELUM 30  (perpanjang 30 menit)";

        return implode("\n", $lines);
    }

    /**
     * @param  array{phone?: string, is_lid?: bool, push_name?: string}  $responder
     * @return array<string, mixed>
     */
    private function resolveResponderIdentity(int $tenantId, array $responder): array
    {
        $phone = $responder['phone'] ?? null;
        $isLid = $responder['is_lid'] ?? false;
        $pushName = $responder['push_name'] ?? null;

        $technicianId = null;
        $technicianName = null;
        $userId = null;
        $isAdmin = false;

        if ($phone !== null && ! $isLid) {
            $normalized = WhatsappPhone::normalize($phone);
            $technician = Technician::query()
                ->where('tenant_id', $tenantId)
                ->get()
                ->first(fn ($t) => $t->phone !== null && WhatsappPhone::normalize($t->phone) === $normalized);

            if ($technician !== null) {
                $technicianId = $technician->id;
                $technicianName = $technician->name;
                $userId = $technician->user_id;
            }

            // v0.10.7 (K3) — admin override: User tenant ini yang punya
            // outage.manage dan nomornya cocok (walau bukan teknisi).
            $admin = User::where('tenant_id', $tenantId)
                ->get()
                ->first(fn ($u) => $u->phone !== null && WhatsappPhone::normalize($u->phone) === $normalized && $u->can('outage.manage'));
            if ($admin !== null) {
                $isAdmin = true;
                $userId ??= $admin->id;
            }
        }

        return [
            'phone_last4' => $phone !== null ? substr($phone, -4) : null,
            'is_lid' => $isLid,
            'push_name' => $pushName,
            'technician_id' => $technicianId,
            'technician_name' => $technicianName,
            'user_id' => $userId,
            'is_admin' => $isAdmin,
        ];
    }

    private function who(array $identity): string
    {
        return $identity['technician_name']
            ?? $identity['push_name']
            ?? ($identity['phone_last4'] !== null ? '...'.$identity['phone_last4'] : 'teknisi');
    }

    private function logEvent(OutageIncident $incident, string $actorType, string $kind, string $body, ?array $meta = null): void
    {
        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => $actorType,
            'actor_user_id' => $meta['user_id'] ?? null,
            'kind' => $kind,
            'body' => $body,
            'meta' => $meta,
        ]);
    }

    /**
     * v0.10.4 — titik kait notifikasi PELANGGAN, kini diisi OutageCustomerNotifier.
     * Trigger 'working' → started, 'extended' → updated (+ started untuk yang
     * menyusul); 'no_work'/'no_answer'/'still_down' = no-op (pertanyaan listrik
     * + tiket v0.10.5). 'resolved' dipicu dari processRecoveries. Notifier yang
     * mengisi $incident->customer_notified_at saat started pertama benar-benar
     * diterbitkan — penanda yang mengunci PEMBALIKAN arah vote (lihat
     * handleGroupAnswer: TIDAK diblok setelah pelanggan diberi tahu).
     */
    private function customerNotificationHook(OutageIncident $incident, string $trigger): void
    {
        $this->customerNotifier->handle($incident, $trigger);

        // v0.10.5 — insiden MASSAL yang dijawab TIDAK / tanpa jawaban 10 menit:
        // tanya SAMPEL pelanggan (listrik/dimatikan/tidak tahu). Trigger lain
        // (working/extended/resolved/still_down) tidak memicu pertanyaan.
        if (in_array($trigger, ['no_work', 'no_answer'], true)) {
            $this->customerInquiry->triggerMassSample($incident);
        }
    }
}
