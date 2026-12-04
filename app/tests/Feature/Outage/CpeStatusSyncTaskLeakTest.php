<?php

namespace Tests\Feature\Outage;

use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\Tenant;
use App\Services\Network\CpeDeviceStatusSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeGenieAcsClientService;
use Tests\TestCase;

/**
 * v0.10.2 — cpe:sync-device-status net-nol: probe (connection_request) yang
 * TIDAK selesai (HTTP 202) harus menghapus task-nya; yang 200 tidak.
 */
class CpeStatusSyncTaskLeakTest extends TestCase
{
    use RefreshDatabase;

    private function cpe(string $id): CpeDevice
    {
        $t = Tenant::factory()->create();
        $c = Customer::factory()->create(['tenant_id' => $t->id]);

        return CpeDevice::factory()->create(['tenant_id' => $t->id, 'customer_id' => $c->id, 'genieacs_device_id' => $id]);
    }

    private function invokeSendProbe(CpeDeviceStatusSyncService $svc, CpeDevice $cpe): void
    {
        $m = new \ReflectionMethod($svc, 'sendProbe');
        $m->setAccessible(true);
        $m->invoke($svc, $cpe);
    }

    public function test_probe_202_deletes_task(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-202');
        $genie->sendTaskHttp['DEV-202'] = 202;

        $this->invokeSendProbe(new CpeDeviceStatusSyncService($genie), $cpe);

        $this->assertCount(1, $genie->deletedTasks);
    }

    public function test_probe_200_keeps_task(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-200');
        $genie->sendTaskHttp['DEV-200'] = 200;

        $this->invokeSendProbe(new CpeDeviceStatusSyncService($genie), $cpe);

        $this->assertCount(0, $genie->deletedTasks);
    }
}
