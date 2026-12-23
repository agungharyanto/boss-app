<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\CpeActionStatus;
use App\Enums\CpeActionType;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\WhatsappBotState;
use App\Enums\WhatsappEventType;
use App\Enums\WhatsappSessionStatus;
use App\Jobs\ApplyCustomerWifiChangeJob;
use App\Models\CompanyProfile;
use App\Models\CpeActionLog;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\WhatsappBotSession;
use App\Models\WhatsappBotSetting;
use App\Models\WhatsappIncomingMessage;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappSession;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Customer\CustomerFamilyNumberService;
use App\Services\Network\GenieAcsClientService;
use App\Services\Whatsapp\WhatsappBotService;
use Database\Seeders\WhatsappMessageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeGenieAcsClientService;
use Tests\TestCase;

class WhatsappBotServiceTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '6287884374939';

    private FakeGenieAcsClientService $fake;

    private Tenant $tenant;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->fake = new FakeGenieAcsClientService;
        $this->app->instance(GenieAcsClientService::class, $this->fake);

        $this->tenant = Tenant::factory()->create();
        WhatsappSession::factory()->create([
            'tenant_id' => $this->tenant->id,
            'reseller_id' => null,
            'status' => WhatsappSessionStatus::Connected,
        ]);
        WhatsappBotSetting::create([
            'tenant_id' => $this->tenant->id,
            'enabled' => true,
            'allowed_numbers' => [self::PHONE, '6281000000000', '6281222333444', '6289900001122'],
            'cs_pause_minutes' => 120,
            'ssid_daily_limit' => 1,
            'password_daily_limit' => 1,
            'idle_minutes' => 15,
        ]);
        $this->seed(WhatsappMessageTemplateSeeder::class);

        $this->customer = Customer::factory()->create([
            'tenant_id' => $this->tenant->id,
            'reseller_id' => null,
            'status' => CustomerStatus::Aktif,
            'phone_number' => '087884374939',
            'name' => 'Budi',
        ]);
    }

    private function bot(): WhatsappBotService
    {
        return app(WhatsappBotService::class);
    }

    private function send(string $text, string $phone = self::PHONE): bool
    {
        return $this->bot()->handleInboundText($phone, $text, null);
    }

    private function lastEvent(): ?string
    {
        return WhatsappMessageLog::query()->latest('id')->value('event_type')?->value;
    }

    private function device(string $gid = 'DEV-1', array $wlan = ['1' => ['SSID' => ['_value' => 'WifiLama']]]): CpeDevice
    {
        $dev = CpeDevice::factory()->create([
            'customer_id' => $this->customer->id,
            'genieacs_device_id' => $gid,
        ]);
        $this->fake->devices[$gid] = [
            '_id' => $gid,
            '_deviceId' => ['_OUI' => 'AABBCC', '_ProductClass' => 'Model'],
            'InternetGatewayDevice' => ['LANDevice' => ['1' => ['WLANConfiguration' => $wlan]]],
        ];
        $this->fake->crUp[$gid] = true;
        $this->fake->sendTaskHttp[$gid] = 200;

        return $dev;
    }

    private function botSession(): ?WhatsappBotSession
    {
        return WhatsappBotSession::query()->where('phone_number', self::PHONE)->first();
    }

    // ── Identifikasi + menu awal ─────────────────────────────────────────

    public function test_unknown_number_gets_new_menu(): void
    {
        $this->assertTrue($this->send('halo', '6281000000000'));
        $this->assertSame(WhatsappEventType::BotMenuNew->value, $this->lastEvent());
    }

    public function test_known_primary_gets_customer_menu(): void
    {
        $this->assertTrue($this->send('halo'));
        $this->assertSame(WhatsappEventType::BotMenuCustomer->value, $this->lastEvent());
        $this->assertSame(WhatsappBotState::MenuCustomer->value, $this->botSession()?->state);
    }

    public function test_family_number_gets_customer_menu(): void
    {
        app(CustomerFamilyNumberService::class)->add($this->customer, '089900001122');
        $this->assertTrue($this->send('halo', '089900001122'));
        $this->assertSame(WhatsappEventType::BotMenuCustomer->value, $this->lastEvent());
    }

    public function test_non_allowlisted_number_is_ignored(): void
    {
        // Nomor tak ada di allowlist → bot diam (return false, tak ada log).
        $this->assertFalse($this->send('halo', '6281111111111'));
        $this->assertSame(0, WhatsappMessageLog::count());
    }

    public function test_bot_disabled_is_ignored(): void
    {
        WhatsappBotSetting::query()->where('tenant_id', $this->tenant->id)->update(['enabled' => false]);
        $this->assertFalse($this->send('halo'));
        $this->assertSame(0, WhatsappMessageLog::count());
    }

    // ── Menu pelanggan + MENU + idle + pause ─────────────────────────────

    public function test_menu_5_hands_off_to_cs_and_pauses(): void
    {
        $this->send('halo');
        $this->send('5');
        $this->assertSame(WhatsappEventType::BotCsHandoff->value, $this->lastEvent());
        $this->assertTrue($this->botSession()->isPaused());
    }

    public function test_paused_bot_stays_silent(): void
    {
        $this->send('halo');
        $this->send('5'); // pause
        $logsBefore = WhatsappMessageLog::count();
        $this->assertTrue($this->send('apa kabar')); // ditangani (swallow)
        $this->assertSame($logsBefore, WhatsappMessageLog::count(), 'Bot harus diam saat jeda.');
    }

    public function test_menu_keyword_reopens_menu_and_ends_pause(): void
    {
        $this->send('halo');
        $this->send('5'); // pause
        $this->send('MENU');
        $this->assertSame(WhatsappEventType::BotMenuCustomer->value, $this->lastEvent());
        $this->assertFalse($this->botSession()->isPaused());
    }

    public function test_idle_15_minutes_resets_to_menu(): void
    {
        $this->send('halo'); // state menu_customer
        $this->botSession()->update(['expires_at' => now()->subMinutes(16)]);
        // Pesan berikutnya harus menampilkan menu lagi (bukan dianggap pilihan).
        $this->send('2');
        $this->assertSame(WhatsappEventType::BotMenuCustomer->value, $this->lastEvent());
    }

    public function test_invalid_choice(): void
    {
        $this->send('halo');
        $this->send('9');
        $this->assertSame(WhatsappEventType::BotInvalidChoice->value, $this->lastEvent());
    }

    // ── WiFi ─────────────────────────────────────────────────────────────

    public function test_wifi_no_modem_hands_off(): void
    {
        $this->send('halo');
        $this->send('2'); // ganti SSID, tanpa modem
        $this->assertSame(WhatsappEventType::BotWifiNoModem->value, $this->lastEvent());
        $this->assertTrue($this->botSession()->isPaused());
    }

    public function test_wifi_single_band_full_flow_dispatches_job(): void
    {
        $this->device('DEV-1', ['1' => ['SSID' => ['_value' => 'WifiLama']]]);
        $this->send('halo');
        $this->send('2'); // SSID
        $this->assertSame(WhatsappEventType::BotWifiAskSsid->value, $this->lastEvent());

        $this->send('WifiBaruKu'); // valid
        $this->assertSame(WhatsappEventType::BotWifiConfirm->value, $this->lastEvent());
        $this->assertSame(WhatsappBotState::WifiConfirm->value, $this->botSession()->state);

        $this->send('1'); // terapkan
        $this->assertSame(WhatsappEventType::BotWifiProcessing->value, $this->lastEvent());
        Queue::assertPushed(ApplyCustomerWifiChangeJob::class, function ($job) {
            return $job->action === 'ssid' && $job->value === 'WifiBaruKu' && $job->bands === [1];
        });
        // Percakapan berakhir setelah dispatch.
        $this->assertNull($this->botSession()->state);
    }

    public function test_wifi_invalid_value_asks_again(): void
    {
        $this->device();
        $this->send('halo');
        $this->send('2');
        $this->send('WiFi😀'); // emoji → invalid
        $this->assertSame(WhatsappEventType::BotWifiInvalidValue->value, $this->lastEvent());
        $this->assertSame(WhatsappBotState::WifiAwaitSsid->value, $this->botSession()->state);
    }

    public function test_wifi_confirm_retype(): void
    {
        $this->device();
        $this->send('halo');
        $this->send('2');
        $this->send('NamaValid');
        $this->send('2'); // ketik ulang
        $this->assertSame(WhatsappEventType::BotWifiAskSsid->value, $this->lastEvent());
        $this->assertSame(WhatsappBotState::WifiAwaitSsid->value, $this->botSession()->state);
    }

    public function test_wifi_dual_band_choice(): void
    {
        $this->device('DEV-1', [
            '1' => ['SSID' => ['_value' => 'Wifi24']],
            '5' => ['SSID' => ['_value' => 'Wifi5']],
        ]);
        $this->send('halo');
        $this->send('3'); // ganti password
        $this->assertSame(WhatsappEventType::BotWifiChooseBand->value, $this->lastEvent());

        $this->send('3'); // keduanya
        $this->assertSame(WhatsappEventType::BotWifiAskPassword->value, $this->lastEvent());

        $this->send('rahasia1234');
        $this->send('1');
        Queue::assertPushed(ApplyCustomerWifiChangeJob::class, fn ($job) => $job->bands === [1, 5] && $job->action === 'password');
    }

    public function test_wifi_single_band_skips_band_choice(): void
    {
        $this->device('DEV-1', ['1' => ['SSID' => ['_value' => 'Wifi24']]]); // tanpa instance 5
        $this->send('halo');
        $this->send('2');
        $this->assertSame(WhatsappEventType::BotWifiAskSsid->value, $this->lastEvent());
    }

    public function test_wifi_token_wifi_only_cannot_change(): void
    {
        $this->device('DEV-1', ['1' => ['SSID' => ['_value' => 'TOKEN WIFI Desa']]]);
        $this->send('halo');
        $this->send('2');
        $this->assertSame(WhatsappEventType::BotWifiNoModem->value, $this->lastEvent());
    }

    public function test_wifi_daily_limit(): void
    {
        $dev = $this->device();
        // Sudah 1 perubahan SSID hari ini via WA.
        CpeActionLog::create([
            'cpe_device_id' => $dev->id,
            'tenant_id' => $this->tenant->id,
            'action_type' => CpeActionType::SetSsid,
            'parameters' => ['channel' => 'customer_wa'],
            'genieacs_task_id' => 'task-x',
            'status' => CpeActionStatus::Delivered,
        ]);

        $this->send('halo');
        $this->send('2');
        $this->assertSame(WhatsappEventType::BotWifiDailyLimit->value, $this->lastEvent());
    }

    public function test_failed_attempt_does_not_count_toward_daily_limit(): void
    {
        // Perbaikan 2.1 — HANYA Delivered yang menghabiskan kuota. Satu percobaan
        // GAGAL hari ini TIDAK memblokir percobaan baru.
        $dev = $this->device('DEV-1', ['1' => ['SSID' => ['_value' => 'WifiLama']]]);
        CpeActionLog::create([
            'cpe_device_id' => $dev->id,
            'tenant_id' => $this->tenant->id,
            'action_type' => CpeActionType::SetSsid,
            'parameters' => ['channel' => 'customer_wa'],
            'genieacs_task_id' => null,
            'status' => CpeActionStatus::Failed,
        ]);

        $this->send('halo');
        $this->send('2');
        $this->assertSame(WhatsappEventType::BotWifiAskSsid->value, $this->lastEvent());
    }

    public function test_daily_limit_message_has_jenis_and_batas(): void
    {
        $dev = $this->device();
        CpeActionLog::create([
            'cpe_device_id' => $dev->id,
            'tenant_id' => $this->tenant->id,
            'action_type' => CpeActionType::SetSsid,
            'parameters' => ['channel' => 'customer_wa'],
            'status' => CpeActionStatus::Delivered,
        ]);

        $this->send('halo');
        $this->send('2');

        $content = (string) WhatsappMessageLog::query()->latest('id')->value('rendered_content');
        $this->assertStringContainsString('penggantian nama WiFi', $content);
        $this->assertStringContainsString('1 kali per hari', $content);
    }

    public function test_invalid_band_choice_lists_numbered_options(): void
    {
        // Perbaikan 2.2 — pilihan ditulis BERNOMOR KE BAWAH, bukan menyamping.
        $this->device('DEV-1', [
            '1' => ['SSID' => ['_value' => 'Wifi24']],
            '5' => ['SSID' => ['_value' => 'Wifi5']],
        ]);
        $this->send('halo');
        $this->send('2');
        $this->assertSame(WhatsappEventType::BotWifiChooseBand->value, $this->lastEvent());

        $this->send('9'); // tidak dikenali
        $this->assertSame(WhatsappEventType::BotInvalidChoice->value, $this->lastEvent());
        $content = (string) WhatsappMessageLog::query()->latest('id')->value('rendered_content');
        $this->assertStringContainsString('1. 2.4 GHz', $content);
        $this->assertStringContainsString('2. 5 GHz', $content);
        $this->assertStringContainsString('3. Keduanya', $content);
        $this->assertStringNotContainsString('Balas 1 (2.4 GHz), 2 (5 GHz)', $content);
    }

    public function test_customer_menu_uses_legal_name_not_brand(): void
    {
        // Keputusan D — {perusahaan} di bot = legal_name (bukan brand_name).
        CompanyProfile::create([
            'tenant_id' => $this->tenant->id,
            'legal_name' => 'PT Legal Resmi',
            'brand_name' => 'BRAND TOKEN',
        ]);

        $this->send('halo');

        $content = (string) WhatsappMessageLog::query()->latest('id')->value('rendered_content');
        $this->assertStringContainsString('PT Legal Resmi', $content);
        $this->assertStringNotContainsString('BRAND TOKEN', $content);
    }

    // ── Pembayaran ───────────────────────────────────────────────────────

    public function test_payment_no_bill(): void
    {
        $this->send('halo');
        $this->send('1');
        $this->assertSame(WhatsappEventType::BotPaymentNoBill->value, $this->lastEvent());
    }

    public function test_payment_bill_then_photo_proof(): void
    {
        Invoice::factory()->create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $this->customer->id,
            'status' => InvoiceStatus::Pending,
        ]);
        $this->send('halo');
        $this->send('1');
        $this->assertSame(WhatsappEventType::BotPaymentBill->value, $this->lastEvent());
        $this->assertSame(WhatsappBotState::PaymentAwaitProof->value, $this->botSession()->state);

        // Foto bukti masuk.
        $msg = (new WhatsappIncomingMessage)->forceFill([
            'sender_phone' => self::PHONE,
            'reseller_id' => null,
            'media_type' => 'image/jpeg',
        ]);
        $this->assertTrue($this->bot()->handleInboundMedia($msg));
        $this->assertSame(WhatsappEventType::BotPaymentProofReceived->value, $this->lastEvent());
        $this->assertTrue($this->botSession()->isPaused());
    }

    // ── Menu 4 (gangguan) ────────────────────────────────────────────────

    public function test_outage_menu_online(): void
    {
        $this->device(); // crUp true → online
        $this->send('halo');
        $this->send('4');
        $this->assertSame(WhatsappEventType::BotOutageOnline->value, $this->lastEvent());
    }

    public function test_outage_menu_offline_opens_ticket(): void
    {
        $dev = $this->device();
        $this->fake->crUp['DEV-1'] = false; // offline
        $this->send('halo');
        $this->send('4');
        $this->assertSame(WhatsappEventType::BotOutageDown->value, $this->lastEvent());
        $this->assertDatabaseHas('outage_incidents', ['tenant_id' => $this->tenant->id, 'scope_type' => 'customer']);
    }

    // ── Nomor baru ───────────────────────────────────────────────────────

    public function test_new_number_info_package(): void
    {
        $this->send('halo', '6281222333444');
        $this->send('1', '6281222333444');
        $this->assertSame(WhatsappEventType::BotNewInfoPackage->value, $this->lastEvent());
    }

    public function test_new_number_subscriber_info_to_cs(): void
    {
        $phone = '6281222333444';
        $this->send('halo', $phone);
        $this->send('2', $phone);
        $this->assertSame(WhatsappEventType::BotNewSubscriberAsk->value, $this->lastEvent());
        $this->send('Nama saya Budi, alamat Jl. Mawar', $phone);
        $this->assertSame(WhatsappEventType::BotCsHandoff->value, $this->lastEvent());
    }

    /**
     * Balasan bot = jalur SOLICITED (buildAndQueueForRecipient), BUKAN gerbang
     * broadcast CustomerAutoSendGate. Harus tetap jalan walau saklar
     * customer_auto_notify_enabled OFF + Mode Uji ON (kondisi tenant 1 live).
     */
    public function test_bot_replies_bypass_customer_auto_send_gate(): void
    {
        WorkOrderDispatchSettings::forTenant($this->tenant->id)->update([
            'customer_auto_notify_enabled' => false,
            'invoice_pdf_test_mode_enabled' => true,
            'invoice_pdf_test_recipient' => self::PHONE,
        ]);

        $this->send('halo');

        $this->assertSame(WhatsappEventType::BotMenuCustomer->value, $this->lastEvent());
        // Terkirim ke nomor pelanggan asli, bukan dialihkan ke recipient Mode Uji.
        $log = WhatsappMessageLog::query()->latest('id')->first();
        $this->assertSame(self::PHONE, $log->phone_number);
        $this->assertFalse((bool) $log->is_test);
    }
}
