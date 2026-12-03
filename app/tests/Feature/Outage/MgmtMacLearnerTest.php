<?php

namespace Tests\Feature\Outage;

use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\Nas;
use App\Models\Tenant;
use App\Services\Network\GenieAcsClientService;
use App\Services\Network\Outage\MgmtMacLearner;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\TestCase;

class MgmtMacLearnerTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGenieAcs(array $devices): GenieAcsClientService
    {
        return new class($devices) extends GenieAcsClientService
        {
            public function __construct(private array $devices)
            {
                parent::__construct('http://fake');
            }

            public function queryDevices(array $mongoQuery, array $projection = []): array
            {
                return $this->devices;
            }
        };
    }

    private function device(string $id, string $ip): array
    {
        return [
            '_id' => $id,
            '_lastInform' => now()->toIso8601String(),
            'InternetGatewayDevice' => ['ManagementServer' => ['ConnectionRequestURL' => ['_value' => "http://{$ip}:7547/req"]]],
        ];
    }

    public function test_learns_mac_from_matching_bound_lease(): void
    {
        $tenant = Tenant::factory()->create();
        Nas::factory()->create(['tenant_id' => $tenant->id, 'tr069_management_subnet' => '10.1.0.0/20', 'mikrotik_ip' => '144.79.52.10']);
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST']);
        $cpe = CpeDevice::factory()->create(['customer_id' => $customer->id, 'tenant_id' => $tenant->id, 'genieacs_device_id' => 'DEV1', 'mgmt_mac' => null]);

        $gateway = new FakeOutageRouterOsGateway;
        $gateway->leases = [['address' => '10.1.0.50', 'mac' => 'AA:BB:CC:11:22:33', 'host_name' => 'ata', 'status' => 'bound', 'last_seen' => '10s']];

        $learner = new MgmtMacLearner($this->fakeGenieAcs([$this->device('DEV1', '10.1.0.50')]), new RouterVlan9Probe($gateway));
        $summary = $learner->learn();

        $this->assertSame(1, $summary['learned']);
        $this->assertSame('AA:BB:CC:11:22:33', $cpe->fresh()->mgmt_mac);
        $this->assertSame('10.1.0.50', $cpe->fresh()->mgmt_ip_last);
    }

    public function test_duplicate_ip_is_skipped(): void
    {
        $tenant = Tenant::factory()->create();
        Nas::factory()->create(['tenant_id' => $tenant->id, 'tr069_management_subnet' => '10.1.0.0/20', 'mikrotik_ip' => '144.79.52.10']);
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST']);
        CpeDevice::factory()->create(['customer_id' => $customer->id, 'tenant_id' => $tenant->id, 'genieacs_device_id' => 'DEV1']);

        $gateway = new FakeOutageRouterOsGateway;
        $gateway->leases = [['address' => '10.1.0.50', 'mac' => 'AA:BB:CC:11:22:33', 'host_name' => 'ata', 'status' => 'bound', 'last_seen' => '10s']];

        // dua device GenieACS dengan IP yang sama → ambigu → dilewati.
        $learner = new MgmtMacLearner(
            $this->fakeGenieAcs([$this->device('DEV1', '10.1.0.50'), $this->device('DEV2', '10.1.0.50')]),
            new RouterVlan9Probe($gateway),
        );
        $summary = $learner->learn();

        $this->assertSame(2, $summary['skipped_dup_ip']);
        $this->assertSame(0, $summary['learned']);
    }
}
