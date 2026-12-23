<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\WhatsappEventType;
use App\Jobs\ApplyCustomerWifiChangeJob;
use App\Models\CompanyProfile;
use App\Models\CpeDevice;
use App\Models\CpeWifiManualRequest;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\WhatsappGroupRoute;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappNotificationGroup;
use App\Services\Company\CompanyProfileService;
use App\Services\Network\CpeActionService;
use App\Services\Network\GenieAcsClientService;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappGroupRouter;
use Database\Seeders\WhatsappMessageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Support\FakeGenieAcsClientService;
use Tests\TestCase;

class ApplyCustomerWifiChangeJobTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '6287884374939';

    private FakeGenieAcsClientService $fake;

    private Tenant $tenant;

    private CpeDevice $device;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // cegah SendWhatsappMessageJob yang di-dispatch ikut jalan.
        Sleep::fake();

        $this->fake = new FakeGenieAcsClientService;
        $this->app->instance(GenieAcsClientService::class, $this->fake);

        $this->tenant = Tenant::factory()->create();
        $this->seed(WhatsappMessageTemplateSeeder::class);
        $this->customer = Customer::factory()->create(['tenant_id' => $this->tenant->id, 'reseller_id' => null, 'name' => 'Budi']);
        $this->device = CpeDevice::factory()->create([
            'customer_id' => $this->customer->id,
            'genieacs_device_id' => 'DEV-1',
        ]);
    }

    private function runJob(string $action, string $value, array $bands = [1]): void
    {
        (new ApplyCustomerWifiChangeJob(
            cpeDeviceId: $this->device->id,
            bands: $bands,
            action: $action,
            value: $value,
            customerId: $this->customer->id,
            phone: self::PHONE,
            tenantId: $this->tenant->id,
            resellerId: null,
        ))->handle(
            app(CpeActionService::class),
            app(WhatsappGatewayService::class),
            app(CompanyProfileService::class),
            app(WhatsappGroupRouter::class),
        );
    }

    private function registerOutageGroup(): WhatsappNotificationGroup
    {
        $group = WhatsappNotificationGroup::create([
            'tenant_id' => $this->tenant->id,
            'session_key' => 'direct',
            'jid' => '120363000000000001@g.us',
            'label' => 'Grup Teknisi',
            'is_default' => true,
            'is_active' => true,
        ]);
        WhatsappGroupRoute::create([
            'tenant_id' => $this->tenant->id,
            'category' => 'outage_group_alert',
            'group_id' => $group->id,
        ]);

        return $group;
    }

    public function test_success_sends_success_message(): void
    {
        $this->fake->crUp['DEV-1'] = true;
        $this->fake->sendTaskHttp['DEV-1'] = 200;
        $this->fake->devices['DEV-1'] = [
            '_id' => 'DEV-1',
            '_deviceId' => ['_OUI' => 'A', '_ProductClass' => 'M'],
            'InternetGatewayDevice' => ['LANDevice' => ['1' => ['WLANConfiguration' => ['1' => ['SSID' => ['_value' => 'WifiBaru']]]]]],
        ];

        $this->runJob('ssid', 'WifiBaru');

        $this->assertSame(WhatsappEventType::BotWifiSuccess->value, WhatsappMessageLog::query()->latest('id')->value('event_type')?->value);
        $this->assertDatabaseHas('cpe_action_logs', ['cpe_device_id' => $this->device->id, 'status' => 'delivered']);
    }

    public function test_offline_sends_failed_message(): void
    {
        $this->fake->crUp['DEV-1'] = false; // offline
        $this->fake->devices['DEV-1'] = [
            '_id' => 'DEV-1',
            '_deviceId' => ['_OUI' => 'A', '_ProductClass' => 'M'],
            'InternetGatewayDevice' => ['LANDevice' => ['1' => ['WLANConfiguration' => ['1' => ['SSID' => ['_value' => 'Lama']]]]]],
        ];

        $this->runJob('ssid', 'WifiBaru');

        $this->assertSame(WhatsappEventType::BotWifiFailed->value, WhatsappMessageLog::query()->latest('id')->value('event_type')?->value);
        $this->assertSame([], $this->fake->sentTasks, 'Offline → tidak mengantre task.');
    }

    public function test_failure_creates_pending_manual_request_with_encrypted_secret(): void
    {
        $this->fake->crUp['DEV-1'] = false; // gagal (offline)
        $this->fake->devices['DEV-1'] = [
            '_id' => 'DEV-1',
            '_deviceId' => ['_OUI' => 'A', '_ProductClass' => 'M'],
            'InternetGatewayDevice' => ['LANDevice' => ['1' => ['WLANConfiguration' => ['1' => ['SSID' => ['_value' => 'Lama']]]]]],
        ];

        $this->runJob('password', 'rahasiaBanget9');

        $req = CpeWifiManualRequest::query()->where('cpe_device_id', $this->device->id)->firstOrFail();
        $this->assertSame('pending', $req->status);
        $this->assertSame('password', $req->action);
        $this->assertNull($req->new_ssid);
        // Tersimpan terenkripsi (kolom mentah ≠ plaintext) tapi dekripsi = nilai.
        $this->assertSame('rahasiaBanget9', $req->new_secret);
        $this->assertStringNotContainsString('rahasiaBanget9', (string) $req->getRawOriginal('new_secret'));
    }

    public function test_failure_sends_group_handoff_without_plaintext_password(): void
    {
        $group = $this->registerOutageGroup();
        $this->fake->crUp['DEV-1'] = false;
        $this->fake->devices['DEV-1'] = [
            '_id' => 'DEV-1',
            '_deviceId' => ['_OUI' => 'A', '_ProductClass' => 'M'],
            'InternetGatewayDevice' => ['LANDevice' => ['1' => ['WLANConfiguration' => ['1' => ['SSID' => ['_value' => 'Lama']]]]]],
        ];

        $this->runJob('password', 'rahasiaBanget9');

        $handoff = WhatsappMessageLog::query()
            ->where('event_type', WhatsappEventType::BotWifiManualHandoff->value)
            ->latest('id')->firstOrFail();
        $this->assertSame($group->jid, $handoff->phone_number);
        $this->assertStringNotContainsString('rahasiaBanget9', (string) $handoff->rendered_content);
        $this->assertStringContainsString('lihat di BOSS', $handoff->rendered_content);
        $this->assertStringContainsString('/cpe-devices/'.$this->device->id, $handoff->rendered_content);
    }

    public function test_company_name_uses_legal_name_not_brand(): void
    {
        CompanyProfile::create([
            'tenant_id' => $this->tenant->id,
            'legal_name' => 'PT Legal Resmi',
            'brand_name' => 'BRAND TOKEN',
        ]);
        $this->fake->crUp['DEV-1'] = true;
        $this->fake->sendTaskHttp['DEV-1'] = 200;
        $this->fake->devices['DEV-1'] = [
            '_id' => 'DEV-1',
            '_deviceId' => ['_OUI' => 'A', '_ProductClass' => 'M'],
            'InternetGatewayDevice' => ['LANDevice' => ['1' => ['WLANConfiguration' => ['1' => ['SSID' => ['_value' => 'WifiBaru']]]]]],
        ];

        $this->runJob('ssid', 'WifiBaru');

        $content = (string) WhatsappMessageLog::query()
            ->where('event_type', WhatsappEventType::BotWifiSuccess->value)
            ->latest('id')->value('rendered_content');
        $this->assertStringContainsString('PT Legal Resmi', $content);
        $this->assertStringNotContainsString('BRAND TOKEN', $content);
    }
}
