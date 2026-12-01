<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\Vlan9State;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Nas;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\LinkStatusEvaluator;
use App\Services\Network\Outage\RadacctLinkReader;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\Support\FakeRadacctLinkReader;
use Tests\TestCase;

class LinkStatusEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    private FakeRadacctLinkReader $reader;

    private FakeOutageRouterOsGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new FakeRadacctLinkReader;
        $this->app->instance(RadacctLinkReader::class, $this->reader);
        $this->gateway = new FakeOutageRouterOsGateway;
    }

    private function evaluate(int $tenantId): array
    {
        $probe = new RouterVlan9Probe($this->gateway);

        return (new LinkStatusEvaluator($probe))->evaluateTenant($tenantId);
    }

    private function makeSub(Tenant $tenant, string $username): Subscription
    {
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST '.$username, 'phone_number' => $username]);

        return Subscription::factory()->create([
            'customer_id' => $customer->id,
            'tenant_id' => $tenant->id,
            'status' => SubscriptionStatus::Active,
        ]);
    }

    public function test_baseline_sets_status_without_incident_and_without_checking(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1');

        // down sejak awal, mgmt tak diketahui, bukan Lost-Carrier.
        $this->reader->history = ['u1'];
        $this->reader->latest = ['u1' => ['pppoe_up' => false, 'terminate_cause' => 'User-Request', 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => null, 'updated_at' => null]];

        $res = $this->evaluate($tenant->id);

        $this->assertTrue($res['baseline']);
        $this->assertSame([], $res['newly_troubled']);
        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        // mgmt unknown + bukan Lost-Carrier → pppoe_issue (bukan checking).
        $this->assertSame(LinkStatus::PppoeIssue, $ls->status);
    }

    public function test_grace_keeps_checking_until_window_passes(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1');
        $this->reader->history = ['u1'];

        // run1: online (baseline).
        $this->reader->latest = ['u1' => ['pppoe_up' => true, 'terminate_cause' => null, 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()]];
        $this->evaluate($tenant->id);
        $this->assertSame(LinkStatus::Online, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);

        // run2: down → checking.
        $this->reader->latest = ['u1' => ['pppoe_up' => false, 'terminate_cause' => 'User-Request', 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()]];
        $this->evaluate($tenant->id);
        $this->assertSame(LinkStatus::Checking, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);

        // +2 menit: masih checking (grace 4 menit belum lewat).
        $this->travel(2)->minutes();
        $this->evaluate($tenant->id);
        $this->assertSame(LinkStatus::Checking, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);

        // +3 menit (total 5): grace lewat → klasifikasi (mgmt unknown → pppoe_issue).
        $this->travel(3)->minutes();
        $res = $this->evaluate($tenant->id);
        $this->assertSame(LinkStatus::PppoeIssue, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    public function test_arp_ping_up_yields_pppoe_issue(): void
    {
        $tenant = Tenant::factory()->create();
        Nas::factory()->create(['tenant_id' => $tenant->id, 'tr069_management_subnet' => '10.1.0.0/20', 'mikrotik_ip' => '144.79.52.10']);
        $sub = $this->makeSub($tenant, 'u1');
        CpeDevice::factory()->create(['customer_id' => $sub->customer_id, 'tenant_id' => $tenant->id, 'mgmt_mac' => 'AA:BB:CC:00:11:22', 'mgmt_ip_last' => '10.1.0.50']);

        $this->gateway->leases = [['address' => '10.1.0.60', 'mac' => 'AA:BB:CC:00:11:22', 'host_name' => 'ata', 'status' => 'bound', 'last_seen' => '30s']];
        $this->gateway->arpPingUp = ['10.1.0.60' => true];
        $this->reader->history = ['u1'];

        $this->runDownPastGrace($tenant, $sub);

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::PppoeIssue, $ls->status);
        $this->assertSame(Vlan9State::Up, $ls->vlan9_state);
    }

    public function test_no_lease_yields_down(): void
    {
        $tenant = Tenant::factory()->create();
        Nas::factory()->create(['tenant_id' => $tenant->id, 'tr069_management_subnet' => '10.1.0.0/20', 'mikrotik_ip' => '144.79.52.10']);
        $sub = $this->makeSub($tenant, 'u1');
        CpeDevice::factory()->create(['customer_id' => $sub->customer_id, 'tenant_id' => $tenant->id, 'mgmt_mac' => 'AA:BB:CC:00:11:22', 'mgmt_ip_last' => '10.1.0.50']);

        $this->gateway->leases = []; // tak ada lease by MAC
        $this->reader->history = ['u1'];

        $this->runDownPastGrace($tenant, $sub);

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::Down, $ls->status);
        $this->assertSame(Vlan9State::Down, $ls->vlan9_state);
    }

    public function test_mac_unknown_lost_carrier_yields_suspect(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1'); // tanpa cpe/mgmt_mac
        $this->reader->history = ['u1'];

        $this->runDownPastGrace($tenant, $sub, terminate: 'Lost-Carrier');

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::Suspect, $ls->status);
    }

    public function test_unmonitored_when_never_seen_in_radacct(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1');
        $this->reader->history = []; // tak pernah ada sesi
        $this->reader->latest = [];

        $this->evaluate($tenant->id);
        $this->assertSame(LinkStatus::Unmonitored, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    private function runDownPastGrace(Tenant $tenant, Subscription $sub, string $terminate = 'User-Request'): void
    {
        // online → checking → (grace) → classify
        $this->reader->latest = ['u1' => ['pppoe_up' => true, 'terminate_cause' => null, 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()]];
        $this->evaluate($tenant->id);
        $this->reader->latest = ['u1' => ['pppoe_up' => false, 'terminate_cause' => $terminate, 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()]];
        $this->evaluate($tenant->id);
        $this->travel(5)->minutes();
        $this->evaluate($tenant->id);
    }
}
