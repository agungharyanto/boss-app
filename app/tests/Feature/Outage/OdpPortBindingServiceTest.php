<?php

namespace Tests\Feature\Outage;

use App\Enums\OdpPortStatus;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\OdpPortBindingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class OdpPortBindingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function sub(Tenant $tenant, string $status = 'active'): Subscription
    {
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST']);

        return Subscription::factory()->create(['customer_id' => $customer->id, 'tenant_id' => $tenant->id, 'status' => $status]);
    }

    public function test_bind_and_unbind_active_subscription(): void
    {
        $tenant = Tenant::factory()->create();
        $odp = Odp::factory()->create(['tenant_id' => $tenant->id]);
        $port = OdpPort::factory()->create(['odp_id' => $odp->id]);
        $sub = $this->sub($tenant);

        $service = new OdpPortBindingService;
        $service->bind($port, $sub);

        $port->refresh();
        $this->assertSame($sub->id, $port->subscription_id);
        $this->assertSame(OdpPortStatus::Used, $port->status);

        $service->unbind($port);
        $port->refresh();
        $this->assertNull($port->subscription_id);
        $this->assertSame(OdpPortStatus::Available, $port->status);
    }

    public function test_port_cannot_hold_two_subscriptions(): void
    {
        $tenant = Tenant::factory()->create();
        $odp = Odp::factory()->create(['tenant_id' => $tenant->id]);
        $port = OdpPort::factory()->create(['odp_id' => $odp->id]);

        $service = new OdpPortBindingService;
        $service->bind($port, $this->sub($tenant));

        $this->expectException(RuntimeException::class);
        $service->bind($port->fresh(), $this->sub($tenant));
    }

    public function test_subscription_cannot_hold_two_ports(): void
    {
        $tenant = Tenant::factory()->create();
        $odp = Odp::factory()->create(['tenant_id' => $tenant->id]);
        $p1 = OdpPort::factory()->create(['odp_id' => $odp->id, 'port_number' => 1]);
        $p2 = OdpPort::factory()->create(['odp_id' => $odp->id, 'port_number' => 2]);
        $sub = $this->sub($tenant);

        $service = new OdpPortBindingService;
        $service->bind($p1, $sub);

        $this->expectException(RuntimeException::class);
        $service->bind($p2, $sub);
    }

    public function test_tenant_mismatch_rejected(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $odp = Odp::factory()->create(['tenant_id' => $tenantA->id]);
        $port = OdpPort::factory()->create(['odp_id' => $odp->id]);

        $this->expectException(RuntimeException::class);
        (new OdpPortBindingService)->bind($port, $this->sub($tenantB));
    }

    public function test_non_active_subscription_rejected(): void
    {
        $tenant = Tenant::factory()->create();
        $odp = Odp::factory()->create(['tenant_id' => $tenant->id]);
        $port = OdpPort::factory()->create(['odp_id' => $odp->id]);

        $this->expectException(RuntimeException::class);
        (new OdpPortBindingService)->bind($port, $this->sub($tenant, 'cancelled'));
    }
}
