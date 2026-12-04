<?php

namespace Tests\Feature\Outage;

use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\Tenant;
use App\Services\Network\Outage\OutageWanWriter;
use App\Services\Network\Provisioning\Cpe\CtcomCpeAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeGenieAcsClientService;
use Tests\TestCase;

/**
 * v0.10.2 — OutageWanWriter: baca WAN PPPoE net-nol (hapus task 202) + lokasi
 * instance internet yang benar (abaikan bridge/TR069).
 */
class OutageWanWriterTest extends TestCase
{
    use RefreshDatabase;

    private function cpe(string $deviceId): CpeDevice
    {
        $t = Tenant::factory()->create();
        $c = Customer::factory()->create(['tenant_id' => $t->id]);

        return CpeDevice::factory()->create(['tenant_id' => $t->id, 'customer_id' => $c->id, 'genieacs_device_id' => $deviceId]);
    }

    private function tree(string $user, string $status, string $ip): array
    {
        return ['InternetGatewayDevice' => ['WANDevice' => [1 => ['WANConnectionDevice' => [
            // WAN TR-069 (diabaikan).
            8 => ['WANIPConnection' => [1 => ['X_CT-COM_ServiceList' => ['_value' => 'TR069'], 'ExternalIPAddress' => ['_value' => '10.1.12.9']]]],
            // WAN bridge (Username kosong, diabaikan).
            5 => ['WANPPPConnection' => [1 => ['Username' => ['_value' => ''], 'ConnectionStatus' => ['_value' => 'Connected']]]],
            // WAN internet (dipilih).
            9 => ['WANPPPConnection' => [1 => [
                'Username' => ['_value' => $user], 'Password' => ['_value' => 'x'],
                'ConnectionStatus' => ['_value' => $status], 'Enable' => ['_value' => true],
                'ExternalIPAddress' => ['_value' => $ip], 'LastConnectionError' => ['_value' => 'ERROR_NONE'],
                'Uptime' => ['_value' => 100],
            ]]],
        ]]]]];
    }

    public function test_202_verify_deletes_task_net_zero(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('ZICG-X-1');
        $genie->devices['ZICG-X-1'] = $this->tree('u@x', 'Connecting', '0.0.0.0');
        $genie->sendTaskHttp['ZICG-X-1'] = 202;

        $writer = new OutageWanWriter($genie, app(CtcomCpeAdapter::class));
        $res = $writer->readWanPppoe($cpe, 10, 'u@x');

        $this->assertFalse($res['verified']);
        $this->assertCount(1, $genie->deletedTasks, 'Task 202 harus dihapus (net-nol).');
    }

    public function test_200_verify_reads_internet_instance(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('ZICG-X-2');
        $genie->devices['ZICG-X-2'] = $this->tree('u@x', 'Connected', '10.1.130.9');
        $genie->sendTaskHttp['ZICG-X-2'] = 200;

        $writer = new OutageWanWriter($genie, app(CtcomCpeAdapter::class));
        $res = $writer->readWanPppoe($cpe, 10, 'u@x');

        $this->assertTrue($res['verified']);
        $this->assertTrue($res['connected']);
        $this->assertTrue($res['has_ip']);
        $this->assertStringContainsString('WANPPPConnection.1', $res['path']);
        $this->assertStringContainsString('WANConnectionDevice.9', $res['path']);
        $this->assertCount(0, $genie->deletedTasks);
    }
}
