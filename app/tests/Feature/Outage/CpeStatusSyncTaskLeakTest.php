<?php

namespace Tests\Feature\Outage;

use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\Tenant;
use App\Services\Network\CpeDeviceStatusSyncService;
use App\Services\Network\GenieAcsProbeGate;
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
        // lastInform baru (1 jam lalu) — bukan offline, tidak di-skip v0.29.1.
        $m->invoke($svc, $cpe, now()->subHour());
    }

    private function service(FakeGenieAcsClientService $genie): CpeDeviceStatusSyncService
    {
        return new CpeDeviceStatusSyncService($genie, new GenieAcsProbeGate);
    }

    public function test_probe_202_deletes_task(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-202');
        $genie->sendTaskHttp['DEV-202'] = 202;

        $this->invokeSendProbe($this->service($genie), $cpe);

        $this->assertCount(1, $genie->deletedTasks);
    }

    public function test_probe_200_keeps_task(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-200');
        $genie->sendTaskHttp['DEV-200'] = 200;

        $this->invokeSendProbe($this->service($genie), $cpe);

        $this->assertCount(0, $genie->deletedTasks);
    }

    public function test_offline_device_beyond_threshold_is_not_probed(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-OFFLINE');
        $genie->sendTaskHttp['DEV-OFFLINE'] = 202;

        // lastInform 10 hari lalu (> ambang 7 hari) → JANGAN probe.
        $svc = $this->service($genie);
        $m = new \ReflectionMethod($svc, 'sendProbe');
        $m->setAccessible(true);
        $m->invoke($svc, $cpe, now()->subDays(10));

        $this->assertCount(0, $genie->sentTasks, 'Modem offline >7 hari tidak boleh di-probe');
        $this->assertCount(0, $genie->deletedTasks);
    }

    public function test_recently_probed_device_is_deduped(): void
    {
        $genie = new FakeGenieAcsClientService;
        $cpe = $this->cpe('DEV-DEDUPE');
        $genie->sendTaskHttp['DEV-DEDUPE'] = 202;

        // Tandai sudah diprobe (kunci dedupe aktif).
        app(GenieAcsProbeGate::class)->rememberCr('DEV-DEDUPE', ['up' => false, 'http_status' => 202]);

        $this->invokeSendProbe($this->service($genie), $cpe);

        $this->assertCount(0, $genie->sentTasks, 'Device yang baru diprobe tidak boleh diprobe ulang');
    }
}
