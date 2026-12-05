<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\Vlan9State;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\IncidentCorrelator;
use App\Services\Network\Outage\RouterVlan9Probe;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\TestCase;

/**
 * v0.10.3 LANGKAH 4 — aturan insiden NAS baru: hanya dibuka bila mayoritas
 * VLAN 9 DOWN terkonfirmasi sweep (atau perangkat NAS down di LibreNMS).
 * Radacct basi (Suspect pppoe_down tanpa VLAN 9 down) TIDAK membuka insiden NAS.
 */
class OutageNasCorrelationRuleTest extends TestCase
{
    use RefreshDatabase;

    private function correlator(): IncidentCorrelator
    {
        return new IncidentCorrelator(new RouterVlan9Probe(new FakeOutageRouterOsGateway));
    }

    private function state(Tenant $tenant, string $nasIp, LinkStatus $status, Vlan9State $vlan9, ?Carbon $downAt = null): CustomerLinkState
    {
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST']);
        $sub = Subscription::factory()->create(['customer_id' => $customer->id, 'tenant_id' => $tenant->id, 'status' => SubscriptionStatus::Active]);

        return CustomerLinkState::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'subscription_id' => $sub->id,
            'pppoe_up' => false,
            'nas_port_id' => null,
            'nas_ip' => $nasIp,
            'vlan9_state' => $vlan9->value,
            'status' => $status->value,
            'status_since' => now(),
            'down_detected_at' => $downAt ?? now(),
        ]);
    }

    public function test_radacct_basi_tanpa_vlan9_down_tidak_membuka_insiden_nas(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 3]);

        // 6 Suspect pppoe_down, VLAN 9 unknown, down lama (di luar jendela massal).
        for ($i = 0; $i < 6; $i++) {
            $this->state($tenant, '172.23.195.2', LinkStatus::Suspect, Vlan9State::Unknown, now()->subHours(2));
        }

        $this->correlator()->correlateTenant($tenant->id, [], baseline: false);

        $this->assertSame(0, OutageIncident::where('scope_type', OutageScopeType::Nas->value)->count());
        $this->assertSame(0, OutageIncident::count());
    }

    public function test_mayoritas_vlan9_down_membuka_insiden_nas(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 3]);

        for ($i = 0; $i < 4; $i++) {
            $this->state($tenant, '172.23.195.8', LinkStatus::Down, Vlan9State::Down, now());
        }

        $this->correlator()->correlateTenant($tenant->id, [], baseline: false);

        $nas = OutageIncident::where('scope_type', OutageScopeType::Nas->value)->first();
        $this->assertNotNull($nas);
        $this->assertTrue((bool) $nas->verified);
        $this->assertSame(4, $nas->fresh()->affected_count);
    }

    public function test_insiden_nas_lama_yang_tak_memenuhi_aturan_ditutup_bukan_dihapus(): void
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['mass_min_customers' => 3]);

        // Insiden NAS "lama" (seperti G0081): ada, tapi anggotanya Suspect
        // VLAN 9 unknown → tidak lagi memenuhi aturan baru.
        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'code' => 'G0081',
            'scope_type' => OutageScopeType::Nas->value,
            'scope_key' => '172.23.195.2',
            'scope_label' => 'NAS gateway 172.23.195.2',
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'affected_count' => 5,
            'opened_at' => now()->subHour(),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $ls = $this->state($tenant, '172.23.195.2', LinkStatus::Suspect, Vlan9State::Unknown, now()->subHours(2));
            $ls->forceFill(['current_incident_id' => $incident->id])->save();
            OutageIncidentCustomer::create([
                'incident_id' => $incident->id,
                'customer_id' => $ls->customer_id,
                'subscription_id' => $ls->subscription_id,
                'down_at' => now()->subHours(2),
            ]);
        }

        $this->correlator()->correlateTenant($tenant->id, [], baseline: false);

        $incident->refresh();
        $this->assertSame(OutageStatus::Resolved, $incident->status);
        $this->assertNotNull($incident->resolved_at);
        // Ditutup, BUKAN dihapus.
        $this->assertDatabaseHas('outage_incidents', ['id' => $incident->id]);
        $this->assertTrue(
            OutageIncidentEvent::where('incident_id', $incident->id)->where('kind', 'closed_nas_rule')->exists()
        );
    }
}
