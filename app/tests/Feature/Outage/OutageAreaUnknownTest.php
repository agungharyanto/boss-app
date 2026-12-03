<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageIncident;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\IncidentCorrelator;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\TestCase;

/**
 * v0.10.2 — insiden area_unknown: >= mass_min_customers dugaan down BARU dalam
 * window tanpa NAS/VLAN/ODP sama → satu insiden area.
 */
class OutageAreaUnknownTest extends TestCase
{
    use RefreshDatabase;

    public function test_mass_down_without_shared_topology_opens_one_area_incident(): void
    {
        $tenant = Tenant::factory()->create();
        $newly = [];
        for ($i = 1; $i <= 5; $i++) {
            $c = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => "TEST area{$i}"]);
            $s = Subscription::factory()->create(['customer_id' => $c->id, 'tenant_id' => $tenant->id]);
            CustomerLinkState::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id, 'customer_id' => $c->id, 'subscription_id' => $s->id,
                'pppoe_up' => false, 'status' => LinkStatus::Down->value, 'vlan9_state' => 'down',
                // nas_ip + nas_port_id UNIK per pelanggan → tak ada grup NAS/VLAN.
                'nas_ip' => "10.0.0.{$i}", 'nas_port_id' => "port-{$i}",
                'down_detected_at' => now(),
            ]);
            $newly[] = $s->id;
        }

        $correlator = new IncidentCorrelator(new RouterVlan9Probe(new FakeOutageRouterOsGateway));
        $res = $correlator->correlateTenant($tenant->id, $newly, false);

        $this->assertSame(1, $res['opened']);
        $area = OutageIncident::where('scope_type', OutageScopeType::AreaUnknown->value)
            ->where('status', OutageStatus::Open->value)->first();
        $this->assertNotNull($area);
        $this->assertSame(5, $area->affected_count);
        // Tidak ada insiden pelanggan individual (semua diserap area).
        $this->assertSame(0, OutageIncident::where('scope_type', OutageScopeType::Customer->value)->count());
    }
}
