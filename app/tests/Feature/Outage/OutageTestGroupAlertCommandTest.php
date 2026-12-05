<?php

namespace Tests\Feature\Outage;

use App\Enums\OutageGroupState;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\WhatsappEventType;
use App\Models\FiberNode;
use App\Models\Odp;
use App\Models\OutageIncident;
use App\Models\OutageSetting;
use App\Models\Tenant;
use App\Models\WhatsappGroupRoute;
use App\Models\WhatsappNotificationGroup;
use App\Services\Network\Outage\IncidentCorrelator;
use App\Services\Network\Outage\RouterVlan9Probe;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappGroupGatewayClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\TestCase;

class OutageTestGroupAlertCommandTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->tenant = Tenant::factory()->create();
        $group = WhatsappNotificationGroup::create([
            'tenant_id' => $this->tenant->id,
            'session_key' => 'direct',
            'jid' => '120363000000000009@g.us',
            'label' => 'TEST Gangguan',
            'is_default' => true,
            'is_active' => true,
        ]);
        WhatsappGroupRoute::create([
            'tenant_id' => $this->tenant->id,
            'category' => WhatsappEventType::OutageGroupAlert->value,
            'group_id' => $group->id,
        ]);
        OutageSetting::forTenant($this->tenant->id)->update([
            'group_alert_enabled' => true,
            'group_alert_baseline_at' => now()->subMinute(),
        ]);

        // ODP ber-GPS + induk untuk lokasi contoh.
        $odc = FiberNode::factory()->create([
            'tenant_id' => $this->tenant->id,
            'node_type' => 'odc',
            'local_label' => 'ODC-UJI',
            'parent_type' => null,
            'parent_id' => null,
        ]);
        Odp::factory()->create([
            'tenant_id' => $this->tenant->id,
            'code' => 'ODP-UJI-1',
            'latitude' => -6.9,
            'longitude' => 109.65,
            'parent_type' => FiberNode::class,
            'parent_id' => $odc->id,
        ]);

        // Mock gateway supaya tidak menyentuh HTTP/gateway nyata.
        $client = Mockery::mock(WhatsappGroupGatewayClient::class);
        $client->shouldReceive('sendPoll')->andReturn('POLL-CMD')->byDefault();
        $this->app->instance(WhatsappGroupGatewayClient::class, $client);

        $gateway = Mockery::mock(WhatsappGatewayService::class);
        $gateway->shouldReceive('buildAndQueueForGroup')->andReturnNull()->byDefault();
        $this->app->instance(WhatsappGatewayService::class, $gateway);
    }

    private function correlator(): IncidentCorrelator
    {
        return new IncidentCorrelator(new RouterVlan9Probe(new FakeOutageRouterOsGateway));
    }

    public function test_command_creates_held_incident_that_correlator_does_not_resolve(): void
    {
        $this->artisan('outage:test-group-alert', ['--tenant' => $this->tenant->id])
            ->assertSuccessful();

        $incident = OutageIncident::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->first();
        $this->assertNotNull($incident);
        $this->assertTrue($incident->held);
        $this->assertSame(OutageGroupState::Asked, $incident->group_state);
        $this->assertNotEmpty($incident->location_odp_ids);

        // Korelasi (tanpa pelanggan down) TIDAK boleh menutup insiden UJI.
        $this->correlator()->correlateTenant($this->tenant->id, [], baseline: false);

        $incident->refresh();
        $this->assertSame(OutageStatus::Open, $incident->status);
        $this->assertSame(3, $incident->affected_count); // tak disentuh correlator
    }

    public function test_non_held_empty_incident_is_resolved_by_correlator(): void
    {
        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'code' => 'G0500',
            'scope_type' => OutageScopeType::AreaUnknown->value,
            'scope_key' => 'area-x',
            'scope_label' => 'Gangguan area',
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'held' => false,
            'affected_count' => 0,
            'opened_at' => now(),
        ]);

        $this->correlator()->correlateTenant($this->tenant->id, [], baseline: false);

        $this->assertSame(OutageStatus::Resolved, $incident->fresh()->status);
    }

    public function test_resolve_option_closes_held_incident_and_sends_pulih(): void
    {
        $this->artisan('outage:test-group-alert', ['--tenant' => $this->tenant->id])->assertSuccessful();

        $this->artisan('outage:test-group-alert', ['--tenant' => $this->tenant->id, '--resolve' => true])
            ->assertSuccessful();

        $incident = OutageIncident::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->first();
        $this->assertFalse($incident->held);
        $this->assertSame(OutageStatus::Resolved, $incident->status);
        $this->assertSame(OutageGroupState::Resolved, $incident->group_state);
    }

    public function test_cleanup_removes_test_incidents(): void
    {
        $this->artisan('outage:test-group-alert', ['--tenant' => $this->tenant->id])->assertSuccessful();
        $this->artisan('outage:test-group-alert', ['--tenant' => $this->tenant->id, '--cleanup' => true])->assertSuccessful();

        $this->assertSame(0, OutageIncident::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
    }
}
