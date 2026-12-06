<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\CustomerAutoSendResult;
use App\Enums\CustomerStatus;
use App\Enums\WhatsappEventType;
use App\Enums\WhatsappMessageStatus;
use App\Enums\WhatsappSessionStatus;
use App\Models\Customer;
use App\Models\CustomerAutoSendBreaker;
use App\Models\Tenant;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappMessageTemplate;
use App\Models\WhatsappSession;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Whatsapp\CustomerAutoSendGate;
use App\Services\Whatsapp\WhatsappGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * v0.10.4 — KELAS URGENT (outage_customer_notice): gerbang melewati cek jendela
 * (#5), plafon gabungan (#6), slot batch (#8.5) — cek lain TETAP. Plus:
 * OutageCustomerNotice tidak menghitung plafon gabungan / pemutus invoice.
 */
class CustomerAutoSendGateUrgentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        // Default DI LUAR jendela (03:00 WIB) untuk membuktikan urgent lolos.
        Carbon::setTestNow(Carbon::create(2026, 12, 6, 3, 0, 0, 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function gateway(): WhatsappGatewayService
    {
        return app(WhatsappGatewayService::class);
    }

    private function tenantReady(array $overrides = []): Tenant
    {
        $tenant = Tenant::factory()->create();
        WorkOrderDispatchSettings::forTenant($tenant->id)->update(array_merge([
            'customer_auto_notify_enabled' => true,
            'invoice_pdf_test_mode_enabled' => false,
        ], $overrides));
        WhatsappSession::factory()->create([
            'tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => WhatsappSessionStatus::Connected,
        ]);
        foreach ([WhatsappEventType::OutageCustomerNotice, WhatsappEventType::InvoiceDueReminder] as $event) {
            WhatsappMessageTemplate::create([
                'tenant_id' => $tenant->id, 'reseller_id' => null,
                'event_type' => $event->value, 'content' => $event === WhatsappEventType::OutageCustomerNotice ? '{outage_message}' : 'uji', 'is_active' => true,
            ]);
        }

        return $tenant;
    }

    private function customer(Tenant $tenant, array $overrides = []): Customer
    {
        return Customer::factory()->create(array_merge([
            'tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => CustomerStatus::Aktif,
            'phone_number' => '081234567890',
        ], $overrides));
    }

    public function test_urgent_melewati_jendela_jam(): void
    {
        $tenant = $this->tenantReady();
        $customer = $this->customer($tenant);

        // Jam 03:00 WIB = DI LUAR jendela 08-20.
        $urgent = $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $customer, ['region' => 'Kaliwungu']);
        $this->assertSame(CustomerAutoSendResult::Queued, $urgent->result);
        $this->assertNotNull($urgent->log);
        // Tanpa delay batch.
        $this->assertSame(0, $urgent->delaySeconds);

        // Event biasa (non-urgent) pada jam sama DIBLOK jendela.
        $normal = $this->gateway()->buildAndQueueGated(WhatsappEventType::InvoiceDueReminder, $customer);
        $this->assertSame(CustomerAutoSendResult::OutsideWindow, $normal->result);
    }

    public function test_urgent_melewati_plafon_gabungan(): void
    {
        $tenant = $this->tenantReady(['customer_auto_send_daily_cap' => 1]);
        $customer = $this->customer($tenant);

        // Isi plafon dengan 1 autoEvent hari ini.
        WhatsappMessageLog::create([
            'tenant_id' => $tenant->id, 'reseller_id' => null, 'customer_id' => $customer->id,
            'phone_number' => '081234567890', 'event_type' => WhatsappEventType::InvoiceDueReminder,
            'rendered_content' => 'x', 'status' => WhatsappMessageStatus::Sent, 'is_test' => false, 'queued_at' => now(),
        ]);

        // Dalam jendela supaya yang diuji murni plafon.
        Carbon::setTestNow(Carbon::create(2026, 12, 6, 10, 0, 0, 'Asia/Jakarta'));

        $normal = $this->gateway()->buildAndQueueGated(WhatsappEventType::InvoiceDueReminder, $customer);
        $this->assertSame(CustomerAutoSendResult::CapReached, $normal->result);

        $urgent = $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $customer, ['region' => 'Kaliwungu']);
        $this->assertSame(CustomerAutoSendResult::Queued, $urgent->result);
    }

    public function test_urgent_tetap_patuh_cek_lain(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 6, 10, 0, 0, 'Asia/Jakarta'));

        // Saklar OFF.
        $t1 = $this->tenantReady(['customer_auto_notify_enabled' => false]);
        $this->assertSame(CustomerAutoSendResult::SkippedAutoNotifyOff, $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $this->customer($t1), ['region' => 'Kaliwungu'])->result);

        // Mode Uji ON → Simulated (jalur gerbang, bukan TEST).
        $t2 = $this->tenantReady(['invoice_pdf_test_mode_enabled' => true]);
        $this->assertSame(CustomerAutoSendResult::Simulated, $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $this->customer($t2), ['region' => 'Kaliwungu'])->result);

        // Opt-out.
        $t3 = $this->tenantReady();
        $this->assertSame(CustomerAutoSendResult::SkippedOptOut, $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $this->customer($t3, ['auto_notify_opt_out' => true]), ['region' => 'Kaliwungu'])->result);

        // Sesi putus.
        $t4 = $this->tenantReady();
        WhatsappSession::where('tenant_id', $t4->id)->update(['status' => WhatsappSessionStatus::LoggedOut]);
        $this->assertSame(CustomerAutoSendResult::SessionDown, $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $this->customer($t4), ['region' => 'Kaliwungu'])->result);

        // Pemutus terbuka.
        $t5 = $this->tenantReady();
        CustomerAutoSendBreaker::create(['tenant_id' => $t5->id, 'session_key' => 'direct', 'is_open' => true, 'consecutive_failures' => 10]);
        $this->assertSame(CustomerAutoSendResult::BreakerOpen, $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $this->customer($t5), ['region' => 'Kaliwungu'])->result);

        // Template nonaktif.
        $t6 = $this->tenantReady();
        WhatsappMessageTemplate::where('tenant_id', $t6->id)->where('event_type', WhatsappEventType::OutageCustomerNotice->value)->update(['is_active' => false]);
        $this->assertSame(CustomerAutoSendResult::SkippedTemplateInactive, $this->gateway()->queueOutageCustomerNotice(WhatsappEventType::OutageCustomerNotice, $this->customer($t6), ['region' => 'Kaliwungu'])->result);
    }

    public function test_outage_tidak_menghitung_plafon_dan_pemutus_invoice(): void
    {
        $tenant = $this->tenantReady();
        $customer = $this->customer($tenant);
        $gate = app(CustomerAutoSendGate::class);

        // Beberapa log OutageCustomerNotice hari ini.
        $logs = [];
        for ($i = 0; $i < 3; $i++) {
            $logs[] = WhatsappMessageLog::create([
                'tenant_id' => $tenant->id, 'reseller_id' => null, 'customer_id' => $customer->id,
                'phone_number' => '081234567890', 'event_type' => WhatsappEventType::OutageCustomerNotice,
                'rendered_content' => 'x', 'status' => WhatsappMessageStatus::Sent, 'is_test' => false, 'queued_at' => now(),
            ]);
        }

        // queuedToday (plafon gabungan) TIDAK menghitung outage (bukan autoEvents).
        $this->assertSame(0, $gate->queuedToday($tenant->id));

        // recordOutcome(gagal) untuk outage TIDAK menaikkan pemutus.
        $gate->recordOutcome($logs[0], false);
        $breaker = CustomerAutoSendBreaker::where('tenant_id', $tenant->id)->first();
        $this->assertTrue($breaker === null || $breaker->consecutive_failures === 0);
    }
}
