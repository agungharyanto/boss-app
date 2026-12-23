<?php

namespace App\Services\Whatsapp;

use App\Enums\WhatsappConversationDirection;
use App\Enums\WhatsappEventType;
use App\Models\Customer;
use App\Models\Reseller;
use App\Models\Tenant;
use App\Models\WhatsappIncomingMessage;
use App\Models\WhatsappNotificationGroup;
use App\Models\WhatsappSession;
use App\Services\Network\Outage\OutageCustomerConversationService;
use App\Services\Network\Outage\OutageGroupConversationService;
use App\Support\WhatsappHmac;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * v0.13.1 — listener pesan masuk WhatsApp, service TERPISAH dari
 * WhatsappSessionService (yang urusannya murni status sesi, bukan konten
 * pesan) — konsisten pola "satu service per concern" yang sudah ada di
 * namespace ini (WhatsappSessionService/WhatsappTemplateService/
 * WhatsappGatewayService).
 *
 * Simpan mentah + idempotency guard (v0.13.1) TETAP di sini, TIDAK
 * berubah. v0.13.3 menambah ROUTING setelahnya — inline di
 * recordFromWebhook() (bukan Event/Listener terpisah: di seluruh
 * codebase ini cuma ada 1 pasang Event/Listener, OdpCapacityExhausted —
 * pola dominan project adalah pemanggilan service langsung, konsisten
 * dengan itu). Business logic PSB/OTP spesifik TETAP bukan urusan
 * service ini — itu v0.13.4, dipanggil dari titik yang sama nanti.
 */
class WhatsappIncomingMessageService
{
    public function __construct(
        private readonly WhatsappHmac $hmac,
        private readonly WhatsappConversationStateService $stateService,
        private readonly WhatsappTechnicianAuthService $technicianAuthService,
        private readonly WhatsappGatewayService $gatewayService,
        private readonly WhatsappIncomingMediaService $mediaService,
    ) {}

    /**
     * POST /api/v1/whatsapp/webhook/incoming-message handler logic. Signature
     * diverifikasi SEBELUM payload disentuh sama sekali — pola PERSIS
     * WhatsappSessionService::updateStatusFromWebhook().
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordFromWebhook(string $rawBody, ?string $signature, ?string $timestampHeader, array $payload): bool
    {
        if ($signature === null || $timestampHeader === null || ! ctype_digit($timestampHeader)
            || ! $this->hmac->verify($rawBody, $signature, (int) $timestampHeader)) {
            Log::warning('WhatsappIncomingMessageService: rejected webhook with invalid/missing HMAC signature.');

            return false;
        }

        $sessionKey = $payload['session_key'] ?? null;
        $senderPhone = $payload['sender_phone'] ?? null;
        $chatJid = $payload['chat_jid'] ?? null;
        $messageId = $payload['message_id'] ?? null;
        // Default '' (bukan null) — middleware ConvertEmptyStringsToNull
        // mengubah "text":"" (caption media kosong) menjadi null; untuk media
        // text boleh kosong.
        $text = $payload['text'] ?? '';
        $timestamp = $payload['timestamp'] ?? null;
        // is_lid — opsional untuk backward-compat (payload lama sebelum
        // fix bug LID tidak mengirim field ini sama sekali), default false
        // konsisten dengan default kolom DB.
        $isLid = (bool) ($payload['is_lid'] ?? false);

        // v0.13.6 — field media (opsional; kosong untuk pesan teks biasa).
        $mediaType = $payload['media_type'] ?? null;
        $hasMedia = is_string($mediaType) && $mediaType !== '';

        // v0.10.3 — jawaban poll (type=poll_vote) tidak membawa teks maupun
        // media; text boleh kosong untuk tipe ini.
        $isPollVote = ($payload['type'] ?? null) === 'poll_vote';

        // Teks WAJIB non-kosong KECUALI ini pesan media ATAU poll vote.
        if (! is_string($sessionKey) || $sessionKey === ''
            || ! is_string($senderPhone) || $senderPhone === ''
            || ! is_string($chatJid) || $chatJid === ''
            || ! is_string($messageId) || $messageId === ''
            || ! is_string($text)
            || ! is_int($timestamp)
            || (! $hasMedia && ! $isPollVote && $text === '')) {
            Log::warning('WhatsappIncomingMessageService: webhook payload missing required fields.');

            return false;
        }

        $resellerId = $this->resolveResellerId($sessionKey);
        $customerId = $this->resolveCustomerId($senderPhone, $isLid, $resellerId);

        // firstOrCreate by message_id — idempotency guard (whatsmeow bisa
        // mengirim ulang event yang sama lewat retry/offline-sync di sisi
        // Go). Sebuah baris yang SUDAH ada tidak di-update ulang — message_id
        // yang sama secara definisi membawa isi yang sama, tidak ada yang
        // perlu direfresh.
        $message = WhatsappIncomingMessage::firstOrCreate(
            ['message_id' => $messageId],
            [
                'session_key' => $sessionKey,
                'reseller_id' => $resellerId,
                'customer_id' => $customerId,
                'sender_phone' => $senderPhone,
                'is_lid' => $isLid,
                'chat_jid' => $chatJid,
                'text' => $text,
                'push_name' => $payload['push_name'] ?? null,
                'received_at' => Carbon::createFromTimestamp($timestamp),
                'media_type' => $hasMedia ? $mediaType : null,
                'media_mime' => $hasMedia ? ($payload['mime'] ?? null) : null,
                'media_file_name' => $hasMedia ? ($payload['file_name'] ?? null) : null,
                'media_file_size' => $hasMedia ? ($payload['file_size'] ?? null) : null,
                'media_caption' => $hasMedia ? ($payload['caption'] ?? null) : null,
                'media_sha256' => $hasMedia ? ($payload['sha256'] ?? null) : null,
            ]
        );

        // v0.13.6 — ingest file media (baca volume gateway → validasi → disk
        // privat) HANYA saat baris genuinely baru DAN membawa media. Jalur
        // reconcile menutup kasus webhook hilang.
        if ($message->wasRecentlyCreated && $hasMedia) {
            $this->attachMediaFile($message, $sessionKey, $mediaType, (string) ($payload['mime'] ?? ''), $payload['media_path'] ?? null);
        }

        // Retroactive backfill LID (fix bug LID, lanjutan 2026-09-15) —
        // HANYA saat baris ini GENUINELY baru dibuat (bukan re-post
        // duplikat message_id yang sudah ada — wasRecentlyCreated) DAN
        // resolusinya berhasil (bukan is_lid lagi). Baris duplikat/masih
        // is_lid tidak punya PN baru apa pun untuk di-backfill-kan.
        if ($message->wasRecentlyCreated && ! $isLid) {
            $this->backfillResolvedLid($message);
        }

        // v0.10.3 — pesan GRUP (chat_jid @g.us) atau jawaban poll: KELUAR
        // SEBELUM routeToConversationOrFallback (yang membalas JAPRI ke
        // pengirim). Dirutekan ke handler grup gangguan; grup yang bukan grup
        // gangguan terdaftar diabaikan. HANYA baris genuinely baru (idempoten).
        $isGroupInbound = str_ends_with($chatJid, '@g.us') || $isPollVote;
        if ($message->wasRecentlyCreated && $isGroupInbound) {
            $this->handleGroupInbound($message, $payload, $isPollVote);

            return true;
        }

        // v0.13.3 — routing state machine. HANYA untuk baris yang GENUINELY
        // baru (sama alasan backfill LID di atas — pesan duplikat/retry
        // webhook sudah pernah di-routing sekali, tidak perlu diulang).
        //
        // KETERBATASAN DIKETAHUI (belum ditangani, bukan bug): kalau
        // is_lid=true (raw LID, bukan nomor asli — lihat fix bug LID),
        // $senderPhone berisi digit LID mentah, yang TIDAK PERNAH cocok
        // dengan state Redis maupun technicians.phone manapun (keduanya
        // dikunci nomor telepon asli format "0xxx") — pesan dari kontak
        // LID yang gagal resolve akan SELALU jatuh ke fallback generik,
        // meski kontak itu genuinely teknisi terdaftar yang nomornya
        // cuma belum ke-resolve. Tidak fatal (tetap ada respons, bukan
        // silent fail), tapi dicatat sebagai gap — tidak diminta scope
        // ini untuk ditangani.
        // v0.29.3 — pesan MEDIA (foto bukti transfer menu 1) dirutekan ke bot;
        // di luar alur bot aktif, media tetap tersimpan apa adanya (tak dibalas).
        // Pesan TEKS → routeToConversationOrFallback (outage → bot → fallback lama).
        if ($message->wasRecentlyCreated) {
            if ($hasMedia) {
                app(WhatsappBotService::class)->handleInboundMedia($message);
            } else {
                $this->routeToConversationOrFallback($senderPhone, $text, $message->reseller_id);
            }
        }

        return true;
    }

    /**
     * v0.10.3 — rutekan pesan/vote dari GRUP ke handler percakapan gangguan.
     * Hanya grup yang GENUINELY grup gangguan terdaftar (resolveStrict cocok
     * jid-nya) yang diproses; grup lain diabaikan diam-diam. TIDAK pernah
     * membalas japri. Router/service di-resolve lewat app() (modul Outage
     * opsional — menghindari kopling konstruktor ke service ini).
     *
     * @param  array<string, mixed>  $payload
     */
    private function handleGroupInbound(WhatsappIncomingMessage $message, array $payload, bool $isPollVote): void
    {
        $group = WhatsappNotificationGroup::query()->where('jid', $message->chat_jid)->first();
        if ($group === null) {
            return;
        }

        $router = app(WhatsappGroupRouter::class);
        $outageGroup = $router->resolveStrict($group->tenant_id, WhatsappEventType::OutageGroupAlert->value);
        if ($outageGroup === null || $outageGroup->jid !== $message->chat_jid) {
            return; // grup ini bukan grup gangguan yang dirutekan
        }

        $pollOptionNames = $isPollVote ? array_values(array_filter((array) ($payload['selected_options'] ?? []), 'is_string')) : [];
        $pollOptionHashes = $isPollVote ? array_values(array_filter((array) ($payload['selected_option_hashes'] ?? []), 'is_string')) : [];
        $pollMessageId = $payload['poll_message_id'] ?? null;
        $quotedMessageId = $payload['quoted_message_id'] ?? null;

        app(OutageGroupConversationService::class)->handleGroupAnswer(
            $outageGroup,
            $isPollVote ? null : $message->text,
            $pollOptionNames,
            $pollOptionHashes,
            ['phone' => $message->sender_phone, 'is_lid' => (bool) $message->is_lid, 'push_name' => $message->push_name],
            is_string($pollMessageId) && $pollMessageId !== '' ? $pollMessageId : null,
            is_string($quotedMessageId) && $quotedMessageId !== '' ? $quotedMessageId : null,
        );
    }

    /**
     * v0.13.6 — jalur RECONCILE: masukkan satu sidecar media (dari volume
     * gateway) yang belum punya baris DB. Idempoten via message_id UNIQUE.
     * Mengembalikan true kalau baris baru dibuat, false kalau sudah ada /
     * payload tidak valid. TIDAK memverifikasi HMAC (sumber = volume lokal
     * tepercaya, bukan webhook jaringan).
     *
     * @param  array<string, mixed>  $sidecar
     */
    public function recordFromSidecar(array $sidecar): bool
    {
        $messageId = $sidecar['message_id'] ?? null;
        $sessionKey = $sidecar['session_key'] ?? null;
        $senderPhone = $sidecar['sender_phone'] ?? null;
        $chatJid = $sidecar['chat_jid'] ?? null;
        $mediaType = $sidecar['media_type'] ?? null;
        $timestamp = $sidecar['timestamp'] ?? null;

        if (! is_string($messageId) || $messageId === ''
            || ! is_string($sessionKey) || $sessionKey === ''
            || ! is_string($senderPhone) || $senderPhone === ''
            || ! is_string($chatJid) || $chatJid === ''
            || ! is_string($mediaType) || $mediaType === ''
            || ! is_int($timestamp)) {
            return false;
        }

        if (WhatsappIncomingMessage::where('message_id', $messageId)->exists()) {
            return false; // sudah tertutup webhook/reconcile sebelumnya.
        }

        $isLid = (bool) ($sidecar['is_lid'] ?? false);
        $resellerId = $this->resolveResellerId($sessionKey);

        $message = WhatsappIncomingMessage::firstOrCreate(
            ['message_id' => $messageId],
            [
                'session_key' => $sessionKey,
                'reseller_id' => $resellerId,
                'customer_id' => $this->resolveCustomerId($senderPhone, $isLid, $resellerId),
                'sender_phone' => $senderPhone,
                'is_lid' => $isLid,
                'chat_jid' => $chatJid,
                'text' => '',
                'push_name' => $sidecar['push_name'] ?? null,
                'received_at' => Carbon::createFromTimestamp($timestamp),
                'media_type' => $mediaType,
                'media_mime' => $sidecar['mime'] ?? null,
                'media_file_name' => $sidecar['file_name'] ?? null,
                'media_file_size' => $sidecar['file_size'] ?? null,
                'media_caption' => $sidecar['caption'] ?? null,
                'media_sha256' => $sidecar['sha256'] ?? null,
            ]
        );

        if ($message->wasRecentlyCreated) {
            $this->attachMediaFile($message, $sessionKey, $mediaType, (string) ($sidecar['mime'] ?? ''), $sidecar['media_path'] ?? null);
        }

        return $message->wasRecentlyCreated;
    }

    /**
     * Ingest file media dari volume bersama gateway → disk privat boss-app.
     * Hasil ditulis ke baris: media_file_path (sukses) atau
     * media_rejected_reason (ditolak) — baris tetap ada apa pun hasilnya.
     */
    private function attachMediaFile(WhatsappIncomingMessage $message, string $sessionKey, string $mediaType, string $declaredMime, mixed $mediaPath): void
    {
        if (! is_string($mediaPath) || $mediaPath === '') {
            $message->update(['media_rejected_reason' => 'media_path kosong di payload']);

            return;
        }

        $baseDir = rtrim((string) config('services.whatsapp_gateway.incoming_media_dir'), '/');
        // Cegah traversal: media_path tidak boleh absolut / mengandung '..'.
        if (str_contains($mediaPath, '..') || str_starts_with($mediaPath, '/')) {
            $message->update(['media_rejected_reason' => 'media_path tidak aman']);

            return;
        }

        $source = $baseDir.'/'.$mediaPath;
        $result = $this->mediaService->ingestFromSource($mediaType, $declaredMime, $source, $sessionKey, $message->message_id);

        if (isset($result['stored_path'])) {
            $message->update([
                'media_file_path' => $result['stored_path'],
                'media_file_size' => $result['size'],
                'media_mime' => $result['mime'],
                'media_rejected_reason' => null,
            ]);
        } else {
            $message->update(['media_rejected_reason' => $result['reason'] ?? 'ditolak tanpa alasan']);
            Log::info("WhatsappIncomingMessageService: media ditolak untuk message_id={$message->message_id} — ".($result['reason'] ?? '?'));
        }
    }

    /**
     * Resolve customer_id dari sender_phone (format lokal '0xxx', sama dengan
     * customers.phone_number). LID mentah tidak pernah cocok → null. Pencarian
     * di-scope tenant yang relevan (dari reseller/sesi direct).
     */
    private function resolveCustomerId(string $senderPhone, bool $isLid, ?int $resellerId): ?int
    {
        if ($isLid) {
            return null;
        }

        $tenantId = $this->resolveTenantIdForFallback($resellerId);
        if ($tenantId === null) {
            return null;
        }

        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('phone_number', $senderPhone)
            ->value('id');
    }

    /**
     * Alur keputusan v0.13.3 untuk 1 pesan masuk baru:
     *   1. Ada state percakapan aktif untuk nomor ini? -> catat pesan
     *      masuk ke audit trail state itu (logMessage()). v0.13.3 BELUM
     *      punya business logic PSB nyata untuk di-advance() (itu
     *      v0.13.4) — cabang ini murni memastikan jalur "ada state aktif"
     *      genuinely benar/teruji, bukan menjalankan logic PSB apa pun.
     *   2. Tidak ada state aktif, TAPI nomor ini teknisi TERAUTORISASI
     *      dengan WorkOrder aktif (WhatsappTechnicianAuthService)? ->
     *      balas "fitur sedang dikembangkan" (WhatsappEventType::
     *      TechnicianFeaturePending) — BUKAN disamakan dengan fallback
     *      generik, karena penerimanya jelas teknisi sah.
     *   3. Tidak match keduanya -> fallback generik (WhatsappEventType::
     *      UnrecognizedMessageFallback), selalu lewat sesi "direct"
     *      (tidak ada entitas yang dikenali sama sekali dari pesan ini).
     */
    private function routeToConversationOrFallback(string $phone, string $text, ?int $resellerId): void
    {
        // v0.10.5 — PALING ATAS: bila nomor ini punya percakapan GANGGUAN
        // terbuka (pertanyaan listrik/dimatikan), proses balasannya dan JANGAN
        // jalankan alur japri lama (teknisi/WO/fallback). Service di-resolve
        // lewat app() (modul Outage opsional, menghindari kopling konstruktor).
        if (app(OutageCustomerConversationService::class)->handleInboundReply($phone, $text, $resellerId)) {
            return;
        }

        // v0.29.3 — bot menu pelanggan (prioritas 3/4): MENU + semua alur bot.
        // Hanya menangani nomor di daftar izin saat bot ON; selain itu return
        // false → lanjut perilaku lama (state/teknisi/fallback) di bawah.
        if (app(WhatsappBotService::class)->handleInboundText($phone, $text, $resellerId)) {
            return;
        }

        $current = $this->stateService->getCurrent($phone);

        if ($current !== null) {
            $this->stateService->logMessage(
                $phone,
                (string) $current['scope'],
                WhatsappConversationDirection::Inbound,
                $text,
                $current['step'] ?? null,
            );

            return;
        }

        $workOrder = $this->technicianAuthService->resolveAuthorizedTechnicianForActiveWorkOrder($phone);

        if ($workOrder !== null) {
            $this->gatewayService->buildAndQueueForRecipient(
                WhatsappEventType::TechnicianFeaturePending,
                $workOrder->tenant_id,
                $phone,
                [
                    'technician_name' => $workOrder->technician->name,
                    'company_name' => $workOrder->tenant?->name,
                ],
            );

            return;
        }

        // Hotfix 2026-09-16 (branch hotfix/disable-unrecognized-fallback) —
        // toggle darurat, default TRUE (lihat config/services.php's own
        // docblock). Dimatikan SEMENTARA lewat WHATSAPP_UNRECOGNIZED_FALLBACK_ENABLED=false
        // di root .env server ini kalau perlu (mis. sedang pairing/testing
        // sesi WA dan auto-reply ini mengganggu) — TIDAK menghapus logic-nya,
        // cuma skip pengiriman. Poin 2 (TechnicianFeaturePending) di atas
        // TIDAK terpengaruh toggle ini — cuma fallback generik yang dimatikan.
        if (! config('services.whatsapp_gateway.unrecognized_fallback_enabled')) {
            Log::info("WhatsappIncomingMessageService: fallback generik dilewati untuk phone={$phone} — WHATSAPP_UNRECOGNIZED_FALLBACK_ENABLED=false.");

            return;
        }

        $tenantId = $this->resolveTenantIdForFallback($resellerId);

        if ($tenantId === null) {
            Log::warning("WhatsappIncomingMessageService: tidak bisa resolve tenant_id untuk fallback ke phone={$phone} — pesan tidak dibalas.");

            return;
        }

        $this->gatewayService->buildAndQueueForRecipient(
            WhatsappEventType::UnrecognizedMessageFallback,
            $tenantId,
            $phone,
            [
                'company_name' => Tenant::find($tenantId)?->name,
            ],
        );
    }

    /**
     * Fallback generik selalu lewat sesi "direct" (tidak ada entitas yang
     * dikenali dari pesan ini) — tenant_id-nya diambil dari reseller yang
     * SUDAH ter-resolve di baris pesan ini kalau ada (session reseller
     * tertentu), atau tenant pemilik sesi "direct" itu sendiri kalau
     * $resellerId null. Null hanya kalau genuinely tidak ada sesi direct
     * sama sekali (belum pernah setup WhatsApp Gateway) — dicatat warning,
     * bukan exception, konsisten prinsip "jangan bikin whatsmeow retry".
     */
    private function resolveTenantIdForFallback(?int $resellerId): ?int
    {
        if ($resellerId !== null) {
            return Reseller::find($resellerId)?->tenant_id;
        }

        return WhatsappSession::withoutGlobalScopes()->whereNull('reseller_id')->value('tenant_id');
    }

    /**
     * Begitu PN sebuah kontak LID berhasil di-resolve (baris BARU
     * is_lid=false), UPDATE semua baris LAMA dari kontak yang SAMA yang
     * masih is_lid=true — sender_phone-nya ikut terisi PN yang baru
     * ketahuan itu, is_lid jadi false juga. Query UPDATE sederhana
     * inline, BUKAN job/queue — dampak performa kecil (cuma jalan saat
     * kontak LID baru pertama kali ke-resolve, jarang terjadi).
     *
     * Identifier "kontak yang sama": `chat_jid` — dikonfirmasi CUKUP
     * STABIL untuk skenario ini via investigasi source whatsmeow
     * (message.go::parseMessageSource(), whatsapp-gateway module cache)
     * sebelum menulis method ini, BUKAN diasumsikan:
     * - Untuk chat 1-on-1 (satu-satunya yang pernah ditangkap
     *   onIncomingMessage()), `Chat = Sender.ToNonAD()` — Chat MENGIKUTI
     *   addressing mode Sender pesan itu sendiri.
     * - Baris LAMA yang is_lid=true SELALU chat_jid berakhiran "@lid"
     *   (cabang "e" resolveSenderPhone di sisi Go hanya tercapai kalau
     *   Sender.Server genuinely LID) — dan LID itu sendiri adalah ID
     *   PERMANEN per akun WhatsApp pengirim (bukan berubah acak antar
     *   pesan), dikonfirmasi juga dari data nyata (baris berturut dari
     *   kontak yang sama SELALU chat_jid identik persis selama masih
     *   LID-addressed).
     * - Filter `is_lid = true` di WHERE clause di bawah OTOMATIS
     *   membatasi matching hanya ke baris yang genuinely LID-addressed
     *   dengan LID SAMA PERSIS — isolasi ketat antar kontak berbeda
     *   didapat gratis dari kombinasi `chat_jid` + `is_lid=true` ini,
     *   tidak perlu kolom identifier terpisah.
     *
     * KETERBATASAN DIKETAHUI, bukan bug — celah struktural yang TIDAK
     * ditutup di sini (di luar scope yang diminta): kalau WhatsApp server
     * MEMIGRASIKAN kontak ini sepenuhnya dari LID-addressed ke
     * PN-addressed (proses nyata, lihat `store.Device.
     * LIDMigrationTimestamp`/`Client::storeLIDSyncMessage()` di
     * whatsmeow — WhatsApp mengirim payload migrasi PN<->LID ke client
     * dari waktu ke waktu, di luar kendali kita), pesan berikutnya dari
     * kontak itu datang dengan `Sender.Server` BUKAN LID lagi sama
     * sekali — `chat_jid`-nya jadi "<PN>@s.whatsapp.net", BEDA dari
     * chat_jid lama, sehingga backfill ini TIDAK terpicu untuk skenario
     * itu (baris lama tetap is_lid=true). Menutupnya butuh reverse-lookup
     * PN->LID (whatsmeow punya `LIDStore::GetLIDForPN()` di sisi Go)
     * yang tidak diminta scope ini — dicatat sebagai jejak, bukan
     * dikerjakan diam-diam.
     */
    private function backfillResolvedLid(WhatsappIncomingMessage $resolvedMessage): void
    {
        WhatsappIncomingMessage::query()
            ->where('chat_jid', $resolvedMessage->chat_jid)
            ->where('is_lid', true)
            ->where('id', '!=', $resolvedMessage->id)
            ->update([
                'sender_phone' => $resolvedMessage->sender_phone,
                'is_lid' => false,
            ]);
    }

    /**
     * `session_key` -> `reseller_id`, perluasan scoping reseller. `session_key`
     * TIDAK PERNAH dikirim eksplisit dari sisi Go — nilainya SELALU
     * `(string) reseller_id` atau literal 'direct' (dikonfirmasi via
     * App\Models\WhatsappSession::sessionKeyFor(), satu-satunya sumber
     * session_key yang pernah ada). 'direct' -> null. Numerik yang TERNYATA
     * tidak cocok reseller manapun (reseller sudah dihapus, atau data yang
     * genuinely rusak) -> log warning + tetap null, TIDAK menolak webhook —
     * konsisten prinsip "selalu simpan + respons 200, jangan bikin whatsmeow
     * retry" yang sudah berlaku di seluruh modul ini.
     */
    private function resolveResellerId(string $sessionKey): ?int
    {
        if ($sessionKey === 'direct') {
            return null;
        }

        if (! ctype_digit($sessionKey)) {
            Log::warning("WhatsappIncomingMessageService: session_key '{$sessionKey}' bukan 'direct' maupun numerik — reseller_id disimpan null.");

            return null;
        }

        $reseller = Reseller::find((int) $sessionKey);

        if ($reseller === null) {
            Log::warning("WhatsappIncomingMessageService: session_key {$sessionKey} tidak cocok reseller manapun yang masih ada — reseller_id disimpan null.");

            return null;
        }

        return $reseller->id;
    }
}
