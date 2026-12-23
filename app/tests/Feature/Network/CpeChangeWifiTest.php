<?php

namespace Tests\Feature\Network;

use App\Enums\CpeActionStatus;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\Tenant;
use App\Services\Network\CpeActionService;
use App\Services\Network\GenieAcsClientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use Tests\Support\FakeGenieAcsClientService;
use Tests\TestCase;

class CpeChangeWifiTest extends TestCase
{
    use RefreshDatabase;

    private FakeGenieAcsClientService $fake;

    private CpeDevice $device;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();

        $this->fake = new FakeGenieAcsClientService;
        $this->app->instance(GenieAcsClientService::class, $this->fake);

        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
        $this->device = CpeDevice::factory()->create([
            'customer_id' => $customer->id,
            'genieacs_device_id' => 'AABBCC-Model-SN123',
        ]);
    }

    private function cpe(): CpeActionService
    {
        return app(CpeActionService::class);
    }

    private function setTree(array $wlan): void
    {
        $this->fake->devices['AABBCC-Model-SN123'] = [
            '_id' => 'AABBCC-Model-SN123',
            '_deviceId' => ['_OUI' => 'AABBCC', '_ProductClass' => 'Model'],
            'InternetGatewayDevice' => ['LANDevice' => ['1' => ['WLANConfiguration' => $wlan]]],
        ];
    }

    public function test_offline_rejected_without_queuing_task(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = false; // offline
        $this->setTree(['1' => ['SSID' => ['_value' => 'Lama']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], 'Baru', null, null, channel: 'customer_wa');

        $this->assertSame(CpeActionStatus::Failed, $log->status);
        $this->assertStringContainsString('offline', strtolower((string) $log->failed_reason));
        $this->assertSame([], $this->fake->sentTasks, 'Tidak boleh mengantre task ke modem offline.');
    }

    public function test_online_set_ssid_delivered_and_read_back(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = true;
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 200;
        // Tree sudah mencerminkan nilai baru (GenieACS menulis pasca-set 200).
        $this->setTree(['1' => ['SSID' => ['_value' => 'WifiBaru']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], 'WifiBaru', null, null, channel: 'admin', readBack: true);

        $this->assertSame(CpeActionStatus::Delivered, $log->status);
        $this->assertCount(1, $this->fake->sentTasks);
    }

    public function test_fresh_last_inform_is_online_even_when_cr_fails(): void
    {
        // AKAR Temuan A: fleet CMDC/CT-COM Inform ~60s tapi CR balas 202. Modem
        // yang baru Inform HARUS dianggap online walau CR gagal → TIDAK ditolak.
        $this->fake->crUp['AABBCC-Model-SN123'] = false; // CR tak pernah jawab
        $this->fake->lastInform['AABBCC-Model-SN123'] = now()->toIso8601String();
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 202; // CR 202 (normal fleet ini)
        $this->setTree(['1' => ['SSID' => ['_value' => 'WifiBaru']]]); // tree pasca-terap

        $log = $this->cpe()->changeWifi($this->device, [1], 'WifiBaru', null, null, channel: 'customer_wa', readBack: true);

        $this->assertSame(CpeActionStatus::Delivered, $log->status);
        $this->assertCount(1, $this->fake->sentTasks, 'Task harus di-antre (modem online via Inform).');
        $this->assertSame([], $this->fake->deletedTasks, 'Task 202 TIDAK boleh dihapus — menunggang Inform berikutnya.');
    }

    public function test_cr_202_keeps_task_and_delivers_without_readback(): void
    {
        // Kontrak BARU (ganti net-nol lama): 202 = antre, BUKAN gagal. Jalur
        // admin fire-and-forget (tanpa readBack) → Delivered, task dipertahankan.
        $this->fake->lastInform['AABBCC-Model-SN123'] = now()->toIso8601String();
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 202;
        $this->setTree(['1' => ['SSID' => ['_value' => 'Lama']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], 'Baru', null, null, channel: 'admin');

        $this->assertSame(CpeActionStatus::Delivered, $log->status);
        $this->assertCount(1, $this->fake->sentTasks);
        $this->assertSame([], $this->fake->deletedTasks);
    }

    public function test_stale_last_inform_and_cr_fail_rejected_offline(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = false;
        $this->fake->lastInform['AABBCC-Model-SN123'] = now()->subHours(2)->toIso8601String(); // basi
        $this->setTree(['1' => ['SSID' => ['_value' => 'Lama']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], 'Baru', null, null, channel: 'customer_wa');

        $this->assertSame(CpeActionStatus::Failed, $log->status);
        $this->assertStringContainsString('offline', strtolower((string) $log->failed_reason));
        $this->assertSame([], $this->fake->sentTasks);
    }

    public function test_password_confirmed_by_task_consumption(): void
    {
        // Password tak bisa dibaca-balik → sukses bila task DIKONSUMSI perangkat.
        $this->fake->lastInform['AABBCC-Model-SN123'] = now()->toIso8601String();
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 202;
        $this->fake->keepTasksPending = false; // task langsung dikonsumsi
        $this->setTree(['1' => ['SSID' => ['_value' => 'Wifi']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], null, 'rahasia12', null, channel: 'customer_wa', readBack: true);

        $this->assertSame(CpeActionStatus::Delivered, $log->status);
        $this->assertSame([], $this->fake->deletedTasks);
    }

    public function test_password_failed_when_task_still_pending(): void
    {
        $this->fake->lastInform['AABBCC-Model-SN123'] = now()->toIso8601String();
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 202;
        $this->fake->keepTasksPending = true; // perangkat belum eksekusi
        $this->setTree(['1' => ['SSID' => ['_value' => 'Wifi']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], null, 'rahasia12', null, channel: 'customer_wa', readBack: true);

        $this->assertSame(CpeActionStatus::Failed, $log->status);
    }

    public function test_pre_shared_key_included_when_writable(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = true;
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 200;
        $this->setTree(['1' => [
            'SSID' => ['_value' => 'Wifi'],
            'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_writable' => true, '_value' => '']]],
        ]]);

        $this->cpe()->changeWifi($this->device, [1], null, 'rahasia12', null, channel: 'admin');

        $paths = array_column($this->fake->sentTasks[0]['payload']['parameterValues'], 0);
        $this->assertContains('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase', $paths);
        $this->assertContains('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase', $paths);
    }

    public function test_pre_shared_key_skipped_when_not_writable(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = true;
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 200;
        $this->setTree(['1' => [
            'SSID' => ['_value' => 'Wifi'],
            'PreSharedKey' => ['1' => ['KeyPassphrase' => ['_writable' => false]]],
        ]]);

        $this->cpe()->changeWifi($this->device, [1], null, 'rahasia12', null, channel: 'admin');

        $paths = array_column($this->fake->sentTasks[0]['payload']['parameterValues'], 0);
        $this->assertNotContains('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase', $paths);
    }

    public function test_token_wifi_instance_skipped(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = true;
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 200;
        $this->setTree(['1' => ['SSID' => ['_value' => 'TOKEN WIFI Desa']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], 'Baru', null, null, channel: 'customer_wa');

        $this->assertSame(CpeActionStatus::Failed, $log->status);
        $this->assertSame([], $this->fake->sentTasks, 'Instance TOKEN WIFI tidak boleh disentuh.');
        $this->assertSame(['1' => 'token_wifi'], $log->parameters['skipped']);
    }

    public function test_dual_band_applies_both_instances_in_one_task(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = true;
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 200;
        $this->setTree([
            '1' => ['SSID' => ['_value' => 'Wifi24']],
            '5' => ['SSID' => ['_value' => 'Wifi5']],
        ]);

        $this->cpe()->changeWifi($this->device, [1, 5], 'WifiBaru', null, null, channel: 'customer_wa');

        $this->assertCount(1, $this->fake->sentTasks);
        $paths = array_column($this->fake->sentTasks[0]['payload']['parameterValues'], 0);
        $this->assertContains('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', $paths);
        $this->assertContains('InternetGatewayDevice.LANDevice.1.WLANConfiguration.5.SSID', $paths);
    }

    public function test_password_never_stored_plaintext(): void
    {
        $this->fake->crUp['AABBCC-Model-SN123'] = true;
        $this->fake->sendTaskHttp['AABBCC-Model-SN123'] = 200;
        $this->setTree(['1' => ['SSID' => ['_value' => 'Wifi']]]);

        $log = $this->cpe()->changeWifi($this->device, [1], null, 'rahasiaBanget9', null, channel: 'customer_wa');

        $this->assertArrayNotHasKey('new_password', $log->parameters);
        $this->assertSame(hash('sha256', 'rahasiaBanget9'), $log->parameters['new_password_fingerprint']);
        $this->assertStringNotContainsString('rahasiaBanget9', json_encode($log->parameters));
    }
}
