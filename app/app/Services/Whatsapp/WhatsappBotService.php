<?php

namespace App\Services\Whatsapp;

use App\Enums\CpeActionStatus;
use App\Enums\CpeActionType;
use App\Enums\InvoiceStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\WhatsappBotState;
use App\Enums\WhatsappEventType;
use App\Jobs\ApplyCustomerWifiChangeJob;
use App\Models\CpeActionLog;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Invoice;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCounter;
use App\Models\Reseller;
use App\Models\WhatsappBotSession;
use App\Models\WhatsappBotSetting;
use App\Models\WhatsappIncomingMessage;
use App\Models\WhatsappSession;
use App\Services\Company\CompanyProfileService;
use App\Services\Customer\CustomerFamilyNumberService;
use App\Services\Network\CpeActionService;
use App\Services\Network\CpeParameterResolverService;
use App\Services\Network\Outage\OutageTicketService;
use App\Support\Whatsapp\Greeting;
use App\Support\Whatsapp\WifiCredentialValidator;
use App\Support\WhatsappPhone;
use Illuminate\Support\Facades\DB;

/**
 * v0.29.3 — mesin bot menu WhatsApp pelanggan + ganti SSID/password WiFi mandiri.
 *
 * Dipanggil WhatsappIncomingMessageService SETELAH cek percakapan gangguan
 * (outage punya prioritas). Mengembalikan true bila bot MENANGANI pesan (router
 * tidak menjalankan fallback lama). Bot HANYA melayani nomor di daftar izin
 * (WhatsappBotSetting::allows) saat bot ON; selain itu return false → perilaku
 * lama (bot diam).
 *
 * Balasan dikirim lewat WhatsappGatewayService::buildAndQueueForRecipient()
 * (jalur balasan SOLICITED, sama seperti TechnicianFeaturePending) — BUKAN
 * CustomerAutoSendGate broadcast. "Gerbang" yang dipatuhi: daftar izin bot (Mode
 * Uji fitur ini) + sesi WA Connected (dicek lewat CustomerAutoSendGate::
 * sessionConnected, dilaporkan). Tidak tunduk saklar customer_auto_notify/
 * invoice Mode Uji/plafon/jendela (itu untuk broadcast otomatis, bukan balasan).
 */
class WhatsappBotService
{
    public function __construct(
        private readonly WhatsappBotSessionService $sessions,
        private readonly CustomerFamilyNumberService $family,
        private readonly WhatsappGatewayService $gateway,
        private readonly CpeActionService $cpe,
        private readonly CompanyProfileService $company,
        private readonly CpeParameterResolverService $wlan,
        private readonly OutageTicketService $tickets,
    ) {}

    // ── Entry points ─────────────────────────────────────────────────────

    /**
     * Pesan TEKS masuk. Return true = bot menangani (hentikan fallback lama).
     */
    public function handleInboundText(string $phone, string $rawText, ?int $resellerId): bool
    {
        $gateCtx = $this->gateContext($phone, $resellerId);
        if ($gateCtx === null) {
            return false; // bot OFF / nomor di luar daftar izin → perilaku lama.
        }
        [$tenantId, $settings] = $gateCtx;

        $trimmed = trim($rawText);
        $session = $this->sessions->find($tenantId, $phone);
        $customer = $this->family->resolveCustomer($phone, $tenantId);

        // (3) MENU selalu membuka menu + mengakhiri jeda.
        if (strcasecmp($trimmed, 'MENU') === 0) {
            if ($session !== null) {
                $this->sessions->clearPause($session);
            }
            $this->showMenu($tenantId, $phone, $customer, $resellerId, $settings);

            return true;
        }

        // (2) jeda CS aktif → bot diam (tapi tetap "ditangani" supaya tak
        // jatuh ke fallback lama). MENU di atas sudah mengakhiri jeda.
        if ($session !== null && $session->isPaused()) {
            return true;
        }

        // Tidak ada percakapan aktif (belum ada / sudah idle) → tampilkan menu.
        if ($session === null || ! $session->isActive()) {
            $this->showMenu($tenantId, $phone, $customer, $resellerId, $settings);

            return true;
        }

        $this->sessions->markInbound($session);
        $this->dispatchState($session, $customer, $trimmed, $rawText, $tenantId, $resellerId, $settings, null);

        return true;
    }

    /**
     * Pesan MEDIA masuk (foto bukti transfer untuk menu 1). Return true = bot
     * menangani. Hanya relevan saat state PaymentAwaitProof.
     */
    public function handleInboundMedia(WhatsappIncomingMessage $message): bool
    {
        $gateCtx = $this->gateContext($message->sender_phone, $message->reseller_id);
        if ($gateCtx === null) {
            return false;
        }
        [$tenantId, $settings] = $gateCtx;

        $session = $this->sessions->find($tenantId, $message->sender_phone);
        if ($session === null || ! $session->isActive() || $session->state !== WhatsappBotState::PaymentAwaitProof->value) {
            // Bukan sedang menunggu bukti → biarkan media tersimpan apa adanya
            // (tidak dibalas). Bot "tidak menangani" tapi router tidak merutekan
            // media ke fallback juga, jadi aman mengembalikan true (swallow).
            return false;
        }

        $customer = $this->family->resolveCustomer($message->sender_phone, $tenantId);
        $isImage = is_string($message->media_type) && str_starts_with($message->media_type, 'image');

        if (! $isImage) {
            $this->reply(WhatsappEventType::BotInvalidChoice, $tenantId, $message->sender_phone, $customer, $message->reseller_id, [
                'petunjuk' => 'Mohon kirim FOTO (gambar) bukti transfer Anda.',
            ], $settings);

            return true;
        }

        // Foto bukti diterima → konfirmasi + serahkan ke CS (jeda bot).
        $this->reply(WhatsappEventType::BotPaymentProofReceived, $tenantId, $message->sender_phone, $customer, $message->reseller_id, [], $settings);
        $this->sessions->pause($tenantId, $message->sender_phone, $settings->cs_pause_minutes, $customer?->id);

        return true;
    }

    /**
     * v0.29.3 — dipanggil saat STAF membalas manual dari inbox BOSS ke nomor
     * pelanggan: jeda bot untuk nomor itu (prioritas 2). Publik + statis-friendly
     * via app() di titik pemanggil.
     */
    public function pauseForManualReply(int $tenantId, string $phone): void
    {
        $settings = WhatsappBotSetting::query()->where('tenant_id', $tenantId)->first();
        if ($settings === null || ! $settings->enabled) {
            return;
        }
        $this->sessions->pause($tenantId, $phone, $settings->cs_pause_minutes);
    }

    // ── Gate ─────────────────────────────────────────────────────────────

    /**
     * @return array{0:int,1:WhatsappBotSetting}|null tenant+settings bila bot ON
     *                                                dan nomor diizinkan; null bila tidak (perilaku lama).
     */
    private function gateContext(string $phone, ?int $resellerId): ?array
    {
        $tenantId = $this->tenantFor($resellerId);
        if ($tenantId === null) {
            return null;
        }

        $settings = WhatsappBotSetting::query()->where('tenant_id', $tenantId)->first();
        if ($settings === null || ! $settings->enabled) {
            return null;
        }

        if (! $settings->allows($phone)) {
            return null; // Mode uji: hanya nomor di daftar izin.
        }

        return [$tenantId, $settings];
    }

    private function tenantFor(?int $resellerId): ?int
    {
        if ($resellerId !== null) {
            return Reseller::find($resellerId)?->tenant_id;
        }

        return WhatsappSession::withoutGlobalScopes()->whereNull('reseller_id')->value('tenant_id');
    }

    // ── Menu ─────────────────────────────────────────────────────────────

    private function showMenu(int $tenantId, string $phone, ?Customer $customer, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        if ($customer !== null) {
            $this->sessions->start($tenantId, $phone, $customer->id, WhatsappBotState::MenuCustomer, [], $settings->idle_minutes);
            $this->reply(WhatsappEventType::BotMenuCustomer, $tenantId, $phone, $customer, $resellerId, [], $settings);
        } else {
            $this->sessions->start($tenantId, $phone, null, WhatsappBotState::MenuNew, [], $settings->idle_minutes);
            $this->reply(WhatsappEventType::BotMenuNew, $tenantId, $phone, null, $resellerId, [], $settings);
        }
    }

    /**
     * Dispatch berdasarkan state percakapan aktif. $message hanya untuk media
     * (null untuk teks).
     */
    private function dispatchState(WhatsappBotSession $session, ?Customer $customer, string $trimmed, string $rawText, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings, ?WhatsappIncomingMessage $message): void
    {
        $state = WhatsappBotState::tryFrom((string) $session->state);
        $phone = $session->phone_number;

        match ($state) {
            WhatsappBotState::MenuCustomer => $this->onCustomerMenu($session, $customer, $trimmed, $tenantId, $resellerId, $settings),
            WhatsappBotState::MenuNew => $this->onNewMenu($session, $trimmed, $tenantId, $resellerId, $settings),
            WhatsappBotState::PaymentAwaitProof => $this->reply(WhatsappEventType::BotInvalidChoice, $tenantId, $phone, $customer, $resellerId, ['petunjuk' => 'Mohon kirim FOTO bukti transfer Anda, atau ketik MENU untuk kembali.'], $settings),
            WhatsappBotState::WifiChooseModem => $this->onChooseModem($session, $customer, $trimmed, $tenantId, $resellerId, $settings),
            WhatsappBotState::WifiChooseBand => $this->onChooseBand($session, $customer, $trimmed, $tenantId, $resellerId, $settings),
            WhatsappBotState::WifiAwaitSsid => $this->onAwaitValue($session, $customer, $rawText, 'ssid', $tenantId, $resellerId, $settings),
            WhatsappBotState::WifiAwaitPassword => $this->onAwaitValue($session, $customer, $rawText, 'password', $tenantId, $resellerId, $settings),
            WhatsappBotState::WifiConfirm => $this->onConfirm($session, $customer, $trimmed, $tenantId, $resellerId, $settings),
            WhatsappBotState::NewAwaitSubscriber => $this->onSubscriberInfo($session, $trimmed, $tenantId, $resellerId, $settings),
            default => $this->showMenu($tenantId, $phone, $customer, $resellerId, $settings),
        };
    }

    private function onCustomerMenu(WhatsappBotSession $session, ?Customer $customer, string $digit, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;

        if ($customer === null) {
            // Identitas hilang (mis. nomor keluarga dicabut di tengah) → kembali menu.
            $this->showMenu($tenantId, $phone, null, $resellerId, $settings);

            return;
        }

        match ($digit) {
            '1' => $this->startPayment($session, $customer, $tenantId, $resellerId, $settings),
            '2' => $this->startWifi($session, $customer, 'ssid', $tenantId, $resellerId, $settings),
            '3' => $this->startWifi($session, $customer, 'password', $tenantId, $resellerId, $settings),
            '4' => $this->handleOutageMenu($session, $customer, $tenantId, $resellerId, $settings),
            '5' => $this->handoffToCs($tenantId, $phone, $customer, $resellerId, $settings, 'pertanyaan atau keluhan Anda akan kami bantu lebih lanjut.'),
            default => $this->invalid($tenantId, $phone, $customer, $resellerId, $settings, 'Silakan balas angka 1–5, atau ketik MENU untuk melihat pilihan lagi.'),
        };
    }

    private function onNewMenu(WhatsappBotSession $session, string $digit, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;

        match ($digit) {
            '1' => $this->infoPackageThenCs($tenantId, $phone, $resellerId, $settings),
            '2' => $this->askSubscriberInfo($session, $tenantId, $phone, $resellerId, $settings),
            '3' => $this->handoffToCs($tenantId, $phone, null, $resellerId, $settings, 'pertanyaan Anda akan kami bantu lebih lanjut.'),
            default => $this->invalid($tenantId, $phone, null, $resellerId, $settings, 'Silakan balas angka 1–3.'),
        };
    }

    // ── Pembayaran (menu 1) ──────────────────────────────────────────────

    private function startPayment(WhatsappBotSession $session, Customer $customer, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;

        $unpaid = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->whereIn('status', [InvoiceStatus::Pending->value, InvoiceStatus::Overdue->value])
            ->orderBy('due_date')
            ->get();

        if ($unpaid->isEmpty()) {
            $this->reply(WhatsappEventType::BotPaymentNoBill, $tenantId, $phone, $customer, $resellerId, [], $settings);
            $this->sessions->endConversation($session);

            return;
        }

        $lines = $unpaid->map(function (Invoice $inv) {
            $total = 'Rp'.number_format((float) $inv->grand_total, 0, ',', '.');
            $due = $inv->due_date?->format('d/m/Y') ?? '-';

            return "• {$inv->invoice_number} — {$total} (jatuh tempo {$due})";
        })->implode(PHP_EOL);

        $this->reply(WhatsappEventType::BotPaymentBill, $tenantId, $phone, $customer, $resellerId, ['daftar_tagihan' => $lines], $settings);
        $this->sessions->advance($session, WhatsappBotState::PaymentAwaitProof, [], $settings->idle_minutes);
    }

    // ── WiFi (menu 2/3) ──────────────────────────────────────────────────

    private function startWifi(WhatsappBotSession $session, Customer $customer, string $action, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;

        // Batas harian DI DEPAN (perbaikan 2.1) — bila kuota hari ini sudah
        // terpakai, langsung pesan batas TANPA submenu band/modem.
        if ($this->overDailyLimit($customer, $action, $settings)) {
            $this->reply(WhatsappEventType::BotWifiDailyLimit, $tenantId, $phone, $customer, $resellerId, $this->dailyLimitVars($action, $settings), $settings);
            $this->sessions->endConversation($session);

            return;
        }

        $modems = $customer->cpeDevices()
            ->whereNotNull('genieacs_device_id')
            ->get();

        if ($modems->isEmpty()) {
            $this->reply(WhatsappEventType::BotWifiNoModem, $tenantId, $phone, $customer, $resellerId, [], $settings);
            $this->sessions->pause($tenantId, $phone, $settings->cs_pause_minutes, $customer->id);

            return;
        }

        if ($modems->count() > 1) {
            $lines = [];
            $ids = [];
            foreach ($modems->values() as $i => $modem) {
                $n = $i + 1;
                $lines[] = "{$n}. ".$this->modemLabel($modem);
                $ids[] = $modem->id;
            }
            $this->reply(WhatsappEventType::BotWifiChooseModem, $tenantId, $phone, $customer, $resellerId, [
                'daftar_modem' => implode(PHP_EOL, $lines),
            ], $settings);
            $this->sessions->advance($session, WhatsappBotState::WifiChooseModem, [
                'action' => $action,
                'modem_ids' => $ids,
            ], $settings->idle_minutes);

            return;
        }

        $this->proceedBand($session, $customer, $action, $modems->first(), $tenantId, $resellerId, $settings);
    }

    private function onChooseModem(WhatsappBotSession $session, ?Customer $customer, string $digit, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;
        $ctx = (array) ($session->context ?? []);
        $ids = (array) ($ctx['modem_ids'] ?? []);
        $idx = (int) $digit - 1;

        if ($customer === null || ! ctype_digit($digit) || $idx < 0 || ! isset($ids[$idx])) {
            $this->invalid($tenantId, $phone, $customer, $resellerId, $settings, 'Silakan balas angka sesuai nomor perangkat di daftar.');

            return;
        }

        $modem = CpeDevice::find($ids[$idx]);
        if ($modem === null || $modem->genieacs_device_id === null) {
            $this->reply(WhatsappEventType::BotWifiNoModem, $tenantId, $phone, $customer, $resellerId, [], $settings);
            $this->sessions->pause($tenantId, $phone, $settings->cs_pause_minutes, $customer->id);

            return;
        }

        $this->proceedBand($session, $customer, (string) ($ctx['action'] ?? 'ssid'), $modem, $tenantId, $resellerId, $settings);
    }

    private function proceedBand(WhatsappBotSession $session, Customer $customer, string $action, CpeDevice $modem, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;
        $validBands = $this->validBands($modem);

        if ($validBands === []) {
            // Perangkat ada tapi tak ada instance 1/5 yang bisa diubah.
            $this->reply(WhatsappEventType::BotWifiNoModem, $tenantId, $phone, $customer, $resellerId, [], $settings);
            $this->sessions->pause($tenantId, $phone, $settings->cs_pause_minutes, $customer->id);

            return;
        }

        if (count($validBands) > 1) {
            $this->reply(WhatsappEventType::BotWifiChooseBand, $tenantId, $phone, $customer, $resellerId, [], $settings);
            $this->sessions->advance($session, WhatsappBotState::WifiChooseBand, [
                'action' => $action,
                'cpe_device_id' => $modem->id,
                'valid_bands' => $validBands,
            ], $settings->idle_minutes);

            return;
        }

        // Single band → langsung minta nilai.
        $this->askValue($session, $customer, $action, $modem->id, $validBands, $tenantId, $resellerId, $settings);
    }

    private function onChooseBand(WhatsappBotSession $session, ?Customer $customer, string $digit, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;
        $ctx = (array) ($session->context ?? []);
        $validBands = array_map('intval', (array) ($ctx['valid_bands'] ?? []));

        $chosen = match ($digit) {
            '1' => [1],
            '2' => [5],
            '3' => [1, 5],
            default => null,
        };

        // Hanya izinkan band yang valid.
        if ($chosen !== null) {
            $chosen = array_values(array_intersect($chosen, $validBands));
        }

        if ($customer === null || $chosen === null || $chosen === []) {
            $this->invalid($tenantId, $phone, $customer, $resellerId, $settings, 'Mohon balas angka:'.PHP_EOL.'1. 2.4 GHz'.PHP_EOL.'2. 5 GHz'.PHP_EOL.'3. Keduanya');

            return;
        }

        $this->askValue($session, $customer, (string) ($ctx['action'] ?? 'ssid'), (int) ($ctx['cpe_device_id'] ?? 0), $chosen, $tenantId, $resellerId, $settings);
    }

    /**
     * @param  list<int>  $bands
     */
    private function askValue(WhatsappBotSession $session, Customer $customer, string $action, int $cpeDeviceId, array $bands, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;
        $event = $action === 'password' ? WhatsappEventType::BotWifiAskPassword : WhatsappEventType::BotWifiAskSsid;
        $state = $action === 'password' ? WhatsappBotState::WifiAwaitPassword : WhatsappBotState::WifiAwaitSsid;

        $this->reply($event, $tenantId, $phone, $customer, $resellerId, [], $settings);
        $this->sessions->advance($session, $state, [
            'action' => $action,
            'cpe_device_id' => $cpeDeviceId,
            'bands' => $bands,
        ], $settings->idle_minutes);
    }

    private function onAwaitValue(WhatsappBotSession $session, ?Customer $customer, string $rawValue, string $action, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;

        $error = $action === 'password'
            ? WifiCredentialValidator::passwordError($rawValue)
            : WifiCredentialValidator::ssidError($rawValue);

        if ($error !== null) {
            $this->reply(WhatsappEventType::BotWifiInvalidValue, $tenantId, $phone, $customer, $resellerId, ['aturan' => $error], $settings);

            return; // tetap di state yang sama (minta ulang).
        }

        $ctx = (array) ($session->context ?? []);
        $bands = array_map('intval', (array) ($ctx['bands'] ?? [1]));
        $ringkasan = $action === 'password'
            ? 'Password WiFi baru untuk '.$this->bandLabel($bands).' akan diterapkan (disembunyikan demi keamanan).'
            : 'Nama WiFi baru untuk '.$this->bandLabel($bands).': "'.$rawValue.'"';

        $this->reply(WhatsappEventType::BotWifiConfirm, $tenantId, $phone, $customer, $resellerId, ['ringkasan' => $ringkasan], $settings);
        $this->sessions->advance($session, WhatsappBotState::WifiConfirm, ['new_value' => $rawValue], $settings->idle_minutes);
    }

    private function onConfirm(WhatsappBotSession $session, ?Customer $customer, string $digit, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;
        $ctx = (array) ($session->context ?? []);
        $action = (string) ($ctx['action'] ?? 'ssid');

        if ($digit === '2') {
            // Ketik ulang.
            $event = $action === 'password' ? WhatsappEventType::BotWifiAskPassword : WhatsappEventType::BotWifiAskSsid;
            $state = $action === 'password' ? WhatsappBotState::WifiAwaitPassword : WhatsappBotState::WifiAwaitSsid;
            $this->reply($event, $tenantId, $phone, $customer, $resellerId, [], $settings);
            $this->sessions->advance($session, $state, [], $settings->idle_minutes);

            return;
        }

        if ($digit !== '1' || $customer === null) {
            $this->invalid($tenantId, $phone, $customer, $resellerId, $settings, 'Mohon balas angka:'.PHP_EOL.'1. Ya, terapkan'.PHP_EOL.'2. Ketik ulang');

            return;
        }

        // Batas harian (cek ulang, anti balapan).
        if ($this->overDailyLimit($customer, $action, $settings)) {
            $this->reply(WhatsappEventType::BotWifiDailyLimit, $tenantId, $phone, $customer, $resellerId, $this->dailyLimitVars($action, $settings), $settings);
            $this->sessions->endConversation($session);

            return;
        }

        $this->reply(WhatsappEventType::BotWifiProcessing, $tenantId, $phone, $customer, $resellerId, [], $settings);

        ApplyCustomerWifiChangeJob::dispatch(
            cpeDeviceId: (int) ($ctx['cpe_device_id'] ?? 0),
            bands: array_map('intval', (array) ($ctx['bands'] ?? [1])),
            action: $action,
            value: (string) ($ctx['new_value'] ?? ''),
            customerId: $customer->id,
            phone: $phone,
            tenantId: $tenantId,
            resellerId: $resellerId,
        );

        $this->sessions->endConversation($session);
    }

    // ── Menu 4: internet mati / lampu merah ──────────────────────────────

    private function handleOutageMenu(WhatsappBotSession $session, Customer $customer, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;

        $modem = $customer->cpeDevices()->whereNotNull('genieacs_device_id')->first();

        // Tanpa modem terikat → tak bisa probe; serahkan ke CS dengan catatan.
        if ($modem === null) {
            $this->handoffToCs($tenantId, $phone, $customer, $resellerId, $settings, 'laporan gangguan internet Anda akan kami tindak lanjuti.');

            return;
        }

        // Perbaikan A — keterjangkauan dari kesegaran Inform (bukan CR sinkron
        // yang keliru mencap offline fleet ini).
        $online = $this->cpe->isReachable($modem);

        if ($online) {
            $this->reply(WhatsappEventType::BotOutageOnline, $tenantId, $phone, $customer, $resellerId, [
                'saran' => 'Coba matikan modem ±1 menit lalu nyalakan kembali, dan pastikan semua kabel terpasang rapat.',
            ], $settings);
            $this->sessions->endConversation($session);

            return;
        }

        // Offline → kaitkan/buat insiden + tiket.
        $incident = $this->resolveOrOpenIncident($customer, $tenantId);
        $this->reply(WhatsappEventType::BotOutageDown, $tenantId, $phone, $customer, $resellerId, [
            'kode' => $incident->code,
            'keterangan' => 'Koneksi Anda terpantau terputus dan sudah kami catat sebagai laporan gangguan.',
        ], $settings);
        $this->sessions->endConversation($session);
    }

    private function resolveOrOpenIncident(Customer $customer, int $tenantId): OutageIncident
    {
        $linkState = CustomerLinkState::query()
            ->where('customer_id', $customer->id)
            ->whereNotNull('current_incident_id')
            ->first();

        if ($linkState !== null) {
            $incident = OutageIncident::query()->find($linkState->current_incident_id);
            if ($incident !== null && $incident->status === OutageStatus::Open) {
                $this->tickets->open($incident, 'pelanggan lapor internet mati via bot WhatsApp', $customer->name);

                return $incident;
            }
        }

        // Tidak ada insiden aktif → buat insiden individual (counter per-tenant,
        // aman konkurensi — sumber kebenaran sama dengan IncidentCorrelator).
        $incident = DB::transaction(function () use ($tenantId, $customer) {
            OutageIncidentCounter::firstOrCreate(['tenant_id' => $tenantId], ['next_number' => 1]);
            $counter = OutageIncidentCounter::where('tenant_id', $tenantId)->lockForUpdate()->first();
            $n = $counter->next_number;
            $counter->update(['next_number' => $n + 1]);

            return OutageIncident::create([
                'tenant_id' => $tenantId,
                'code' => 'G'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'scope_type' => OutageScopeType::Customer,
                'scope_key' => (string) $customer->id,
                'scope_label' => $customer->name,
                'status' => OutageStatus::Open,
                'verified' => false,
                'held' => false,
                'affected_count' => 1,
                'opened_at' => now(),
            ]);
        });

        CustomerLinkState::query()
            ->where('customer_id', $customer->id)
            ->update(['current_incident_id' => $incident->id]);

        $this->tickets->open($incident, 'pelanggan lapor internet mati via bot WhatsApp', $customer->name);

        return $incident;
    }

    // ── Nomor baru ───────────────────────────────────────────────────────

    private function infoPackageThenCs(int $tenantId, string $phone, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $this->reply(WhatsappEventType::BotNewInfoPackage, $tenantId, $phone, null, $resellerId, [], $settings);
        $this->sessions->pause($tenantId, $phone, $settings->cs_pause_minutes);
    }

    private function askSubscriberInfo(WhatsappBotSession $session, int $tenantId, string $phone, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $this->reply(WhatsappEventType::BotNewSubscriberAsk, $tenantId, $phone, null, $resellerId, [], $settings);
        $this->sessions->advance($session, WhatsappBotState::NewAwaitSubscriber, [], $settings->idle_minutes);
    }

    private function onSubscriberInfo(WhatsappBotSession $session, string $text, int $tenantId, ?int $resellerId, WhatsappBotSetting $settings): void
    {
        $phone = $session->phone_number;
        // Data diteruskan ke admin (tersimpan di whatsapp_incoming_messages).
        // TIDAK ada pengikatan otomatis — admin daftarkan sebagai nomor keluarga.
        $this->handoffToCs($tenantId, $phone, null, $resellerId, $settings, 'data Anda sudah kami terima dan akan diverifikasi admin untuk didaftarkan.');
    }

    // ── Helper kirim ─────────────────────────────────────────────────────

    private function handoffToCs(int $tenantId, string $phone, ?Customer $customer, ?int $resellerId, WhatsappBotSetting $settings, string $catatan): void
    {
        $this->reply(WhatsappEventType::BotCsHandoff, $tenantId, $phone, $customer, $resellerId, ['catatan' => $catatan], $settings);
        $this->sessions->pause($tenantId, $phone, $settings->cs_pause_minutes, $customer?->id);
    }

    private function invalid(int $tenantId, string $phone, ?Customer $customer, ?int $resellerId, WhatsappBotSetting $settings, string $petunjuk): void
    {
        $this->reply(WhatsappEventType::BotInvalidChoice, $tenantId, $phone, $customer, $resellerId, ['petunjuk' => $petunjuk], $settings);
    }

    /**
     * Kirim balasan bot. Selalu menyuntik {salam}/{nama}/{perusahaan}. Jalur
     * SOLICITED (buildAndQueueForRecipient) — sesi Connected dicek lewat gerbang
     * (informasional; pesan tetap di-antre agar terkirim saat sesi pulih).
     *
     * @param  array<string, string|int|null>  $extraVars
     */
    private function reply(WhatsappEventType $event, int $tenantId, string $phone, ?Customer $customer, ?int $resellerId, array $extraVars, WhatsappBotSetting $settings): void
    {
        $company = $this->company->resolveFor($tenantId, $resellerId);

        $vars = array_merge([
            'salam' => Greeting::salam(),
            'nama' => $customer?->name ?? '',
            'perusahaan' => self::companyDisplayName($company),
        ], $extraVars);

        $this->gateway->buildAndQueueForRecipient(
            $event,
            $tenantId,
            WhatsappPhone::normalize($phone),
            $vars,
            $customer,
            $resellerId,
        );
    }

    // ── Util ─────────────────────────────────────────────────────────────

    private function modemLabel(CpeDevice $modem): string
    {
        $model = $modem->model_name ?: ($modem->manufacturer ?: 'Perangkat');
        $serial = $modem->serial_number ? ' ('.substr((string) $modem->serial_number, -6).')' : '';

        return $model.$serial;
    }

    /**
     * Band yang BISA diubah: instance 1 (2.4GHz) dan/atau 5 (5GHz) yang ADA,
     * ber-SSID, dan BUKAN "TOKEN WIFI". Instance lain tidak pernah disentuh.
     *
     * @return list<int>
     */
    private function validBands(CpeDevice $modem): array
    {
        $configs = $this->wlan->resolveWlanConfigurations($modem->genieacs_device_id);
        $byIndex = [];
        foreach ($configs as $c) {
            $byIndex[(int) $c['index']] = $c['ssid'] ?? null;
        }

        $bands = [];
        foreach ([1, 5] as $idx) {
            $ssid = $byIndex[$idx] ?? null;
            if (is_string($ssid) && $ssid !== '' && stripos($ssid, 'TOKEN WIFI') === false) {
                $bands[] = $idx;
            }
        }

        return $bands;
    }

    /**
     * @param  list<int>  $bands
     */
    private function bandLabel(array $bands): string
    {
        $has24 = in_array(1, $bands, true);
        $has5 = in_array(5, $bands, true);

        return match (true) {
            $has24 && $has5 => 'WiFi 2.4 GHz & 5 GHz',
            $has5 => 'WiFi 5 GHz',
            default => 'WiFi 2.4 GHz',
        };
    }

    /**
     * v0.29.3 (keputusan D) — nama perusahaan untuk pesan bot ke PELANGGAN:
     * legal_name DULU (mis. "PT Bajastu Teknologi Waringin"), baru brand_name.
     * Sengaja BERBEDA dari invoice/kuitansi (brand_name dulu) — {perusahaan} di
     * bot = identitas resmi ISP ke pelanggan, bukan brand token. Dipakai bersama
     * oleh reply() dan ApplyCustomerWifiChangeJob.
     *
     * @param  array<string, mixed>  $company  hasil CompanyProfileService::resolveFor
     */
    public static function companyDisplayName(array $company): string
    {
        $legal = (string) ($company['legal_name'] ?? '');
        if ($legal !== '') {
            return $legal;
        }

        return (string) ($company['brand_name'] ?? '');
    }

    /**
     * Variabel template batas harian WiFi (perbaikan 2.1): {jenis} + {batas}.
     *
     * @return array<string, string>
     */
    private function dailyLimitVars(string $action, WhatsappBotSetting $settings): array
    {
        $jenis = $action === 'password' ? 'penggantian password WiFi' : 'penggantian nama WiFi';
        $limit = $action === 'password' ? $settings->password_daily_limit : $settings->ssid_daily_limit;

        return ['jenis' => $jenis, 'batas' => (string) max(0, (int) $limit)];
    }

    private function overDailyLimit(Customer $customer, string $action, WhatsappBotSetting $settings): bool
    {
        $type = $action === 'password' ? CpeActionType::SetPassword : CpeActionType::SetSsid;
        $limit = $action === 'password' ? $settings->password_daily_limit : $settings->ssid_daily_limit;

        $deviceIds = $customer->cpeDevices()->pluck('id');
        if ($deviceIds->isEmpty()) {
            return false;
        }

        // v0.29.3 (perbaikan 2.1) — HANYA perubahan BERHASIL (Delivered) yang
        // menghabiskan kuota harian. Percobaan yang gagal (modem offline, gagal
        // baca-balik, task tak terkonfirmasi) TIDAK dihitung → pelanggan boleh
        // coba lagi. (Dulu dihitung "punya genieacs_task_id" = proxy sampai-ke-
        // modem, yang keliru menghitung kegagalan baca-balik sebagai terpakai.)
        $count = CpeActionLog::query()
            ->whereIn('cpe_device_id', $deviceIds)
            ->where('action_type', $type->value)
            ->where('parameters->channel', 'customer_wa')
            ->where('status', CpeActionStatus::Delivered->value)
            ->whereDate('created_at', now()->setTimezone(Greeting::TIMEZONE)->toDateString())
            ->count();

        return $count >= max(0, (int) $limit);
    }
}
