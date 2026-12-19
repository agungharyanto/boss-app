<?php

namespace Tests\Feature\Network;

use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\Tenant;
use App\Services\Network\CpeParameterResolverService;
use App\Services\Network\CpeSignalHistoryService;
use App\Services\Network\GenieAcsProbeGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeGenieAcsClientService;
use Tests\TestCase;

/**
 * v0.29.1 — refreshObject riwayat sinyal kini pola net-nol: task yang 202
 * (device tidak Inform instan) dihapus supaya tidak menumpuk (sumber
 * akumulasi refreshObject yang ditemukan audit 2026-12-19).
 */
class CpeSignalHistoryNetNolTest extends TestCase
{
    use RefreshDatabase;

    private function cpe(string $id): CpeDevice
    {
        $t = Tenant::factory()->create();
        $c = Customer::factory()->create(['tenant_id' => $t->id]);

        return CpeDevice::factory()->create(['tenant_id' => $t->id, 'customer_id' => $c->id, 'genieacs_device_id' => $id]);
    }

    private function service(FakeGenieAcsClientService $genie): CpeSignalHistoryService
    {
        return new CpeSignalHistoryService($genie, app(CpeParameterResolverService::class), new GenieAcsProbeGate);
    }

    private function invokeRefresh(CpeSignalHistoryService $svc, CpeDevice $cpe, string $objectName): void
    {
        $m = new \ReflectionMethod($svc, 'sendTargetedRefresh');
        $m->setAccessible(true);
        $m->invoke($svc, $cpe, $objectName);
    }

    public function test_refresh_202_deletes_task(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-REFRESH-202');
        $genie->sendTaskHttp['DEV-REFRESH-202'] = 202;

        $this->invokeRefresh($this->service($genie), $cpe, 'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig');

        $this->assertCount(1, $genie->deletedTasks, 'refreshObject 202 harus dihapus (net-nol)');
    }

    public function test_refresh_200_keeps_task(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-REFRESH-200');
        $genie->sendTaskHttp['DEV-REFRESH-200'] = 200;

        $this->invokeRefresh($this->service($genie), $cpe, 'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig');

        $this->assertCount(0, $genie->deletedTasks);
    }
}
