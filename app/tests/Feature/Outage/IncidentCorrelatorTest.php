<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\OutageIncident;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\IncidentCorrelator;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\TestCase;

class IncidentCorrelatorTest extends TestCase
{
    use RefreshDatabase;

    private function correlator(): IncidentCorrelator
    {
        return new IncidentCorrelator(new RouterVlan9Probe(new FakeOutageRouterOsGateway));
    }

    private function downState(Tenant $tenant, ?string $port = 'vlan10', ?string $nasIp = null, LinkStatus $status = LinkStatus::Down): CustomerLinkState
    {
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST']);
        $sub = Subscription::factory()->create(['customer_id' => $customer->id, 'tenant_id' => $tenant->id, 'status' => SubscriptionStatus::Active]);

        return CustomerLinkState::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'subscription_id' => $sub->id,
            'pppoe_up' => false,
            'nas_port_id' => $port,
            'nas_ip' => $nasIp,
            'status' => $status->value,
            'status_since' => now(),
            'down_detected_at' => now(),
        ]);
    }

    public function test_baseline_creates_no_incident(): void
    {
        $tenant = Tenant::factory()->create();
        $ls = $this->downState($tenant);

        $res = $this->correlator()->correlateTenant($tenant->id, [$ls->subscription_id], baseline: true);

        $this->assertSame(0, $res['opened']);
        $this->assertSame(0, OutageIncident::count());
    }

    public function test_customer_incident_then_vlan_absorbs_it(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 3, 'mass_window_minutes' => 2]);

        $ls1 = $this->downState($tenant, 'vlan10');
        $this->correlator()->correlateTenant($tenant->id, [$ls1->subscription_id], baseline: false);

        $custIncident = OutageIncident::where('scope_type', OutageScopeType::Customer->value)->first();
        $this->assertNotNull($custIncident);
        $this->assertSame($custIncident->id, $ls1->fresh()->current_incident_id);

        // dua lagi down di VLAN sama → insiden VLAN terbentuk & menyerap.
        $ls2 = $this->downState($tenant, 'vlan10');
        $ls3 = $this->downState($tenant, 'vlan10');
        $this->correlator()->correlateTenant($tenant->id, [$ls2->subscription_id, $ls3->subscription_id], baseline: false);

        $vlan = OutageIncident::where('scope_type', OutageScopeType::Vlan->value)->where('status', OutageStatus::Open->value)->first();
        $this->assertNotNull($vlan);
        $this->assertSame(3, $vlan->fresh()->affected_count);
        $this->assertSame($vlan->id, $ls1->fresh()->current_incident_id);
        $this->assertSame($vlan->id, $ls2->fresh()->current_incident_id);
        // insiden pelanggan lama terserap (resolved).
        $this->assertSame(OutageStatus::Resolved, $custIncident->fresh()->status);
    }

    public function test_odp_ratio_triggers_odp_incident(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 99, 'odp_min_customers' => 2, 'odp_ratio' => 50]);

        $odp = Odp::factory()->create(['tenant_id' => $tenant->id]);

        // 2 down + 2 online, semua terpetakan ke port ODP (denominator 4).
        $down = [$this->downState($tenant, null), $this->downState($tenant, null)];
        $others = [
            $this->downState($tenant, null, status: LinkStatus::Online),
            $this->downState($tenant, null, status: LinkStatus::Online),
        ];
        $portNum = 1;
        foreach (array_merge($down, $others) as $ls) {
            OdpPort::factory()->create(['odp_id' => $odp->id, 'port_number' => $portNum++, 'subscription_id' => $ls->subscription_id]);
        }

        $this->correlator()->correlateTenant($tenant->id, [$down[0]->subscription_id, $down[1]->subscription_id], baseline: false);

        $odpIncident = OutageIncident::where('scope_type', OutageScopeType::Odp->value)->first();
        $this->assertNotNull($odpIncident);
        $this->assertSame(2, $odpIncident->affected_count);
    }

    public function test_incident_auto_resolves_when_customer_recovers(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 99]);
        $ls = $this->downState($tenant, 'vlan10');

        $this->correlator()->correlateTenant($tenant->id, [$ls->subscription_id], baseline: false);
        $incident = OutageIncident::first();
        $this->assertSame(OutageStatus::Open, $incident->status);

        // pulih.
        $ls->update(['status' => LinkStatus::Online->value]);
        $this->correlator()->correlateTenant($tenant->id, [], baseline: false);

        $this->assertSame(OutageStatus::Resolved, $incident->fresh()->status);
        $this->assertNull($ls->fresh()->current_incident_id);
    }

    public function test_suspect_without_lost_carrier_opens_no_customer_incident(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 99]);
        $ls = $this->downState($tenant, 'vlan10', status: LinkStatus::Suspect);
        $ls->update(['last_terminate_cause' => 'User-Request']);

        $res = $this->correlator()->correlateTenant($tenant->id, [$ls->subscription_id], baseline: false);

        $this->assertSame(0, $res['opened']);
        $this->assertSame(0, OutageIncident::count());
    }

    public function test_suspect_with_lost_carrier_opens_unverified_customer_incident(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 99]);
        $ls = $this->downState($tenant, 'vlan10', status: LinkStatus::Suspect);
        $ls->update(['last_terminate_cause' => 'Lost-Carrier']);

        $res = $this->correlator()->correlateTenant($tenant->id, [$ls->subscription_id], baseline: false);

        $this->assertSame(1, $res['opened']);
        $incident = OutageIncident::where('scope_type', OutageScopeType::Customer->value)->first();
        $this->assertNotNull($incident);
        $this->assertFalse((bool) $incident->verified); // suspect → belum terverifikasi
    }

    public function test_incident_codes_unique_and_sequential_per_tenant(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        foreach ([$a, $b] as $t) {
            OutageSetting::forTenant($t->id)->update(['mass_min_customers' => 99]);
        }

        $a1 = $this->downState($a, 'vlan10');
        $a2 = $this->downState($a, 'vlan11');
        $this->correlator()->correlateTenant($a->id, [$a1->subscription_id], baseline: false);
        $this->correlator()->correlateTenant($a->id, [$a2->subscription_id], baseline: false);

        $b1 = $this->downState($b, 'vlan10');
        $this->correlator()->correlateTenant($b->id, [$b1->subscription_id], baseline: false);

        $codesA = OutageIncident::where('tenant_id', $a->id)->orderBy('id')->pluck('code')->all();
        $codesB = OutageIncident::where('tenant_id', $b->id)->pluck('code')->all();

        $this->assertSame(['G0001', 'G0002'], $codesA);
        $this->assertSame(['G0001'], $codesB); // independen per tenant
    }
}
