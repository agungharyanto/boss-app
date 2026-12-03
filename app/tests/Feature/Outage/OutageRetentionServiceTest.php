<?php

namespace Tests\Feature\Outage;

use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\OutageIncident;
use App\Models\OutageLinkTransition;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\OutageRetentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutageRetentionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_removes_old_transitions_and_resolved_incidents(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id]);

        // transisi lama (40 hari) & baru (1 hari) — default retensi 30 hari.
        OutageLinkTransition::create(['tenant_id' => $tenant->id, 'subscription_id' => $sub->id, 'from_status' => 'online', 'to_status' => 'down', 'occurred_at' => now()->subDays(40)]);
        OutageLinkTransition::create(['tenant_id' => $tenant->id, 'subscription_id' => $sub->id, 'from_status' => 'down', 'to_status' => 'online', 'occurred_at' => now()->subDays(1)]);

        // insiden resolved lama (200 hari) & baru (10 hari) — default retensi 180 hari.
        $old = OutageIncident::create(['tenant_id' => $tenant->id, 'code' => 'G0001', 'scope_type' => OutageScopeType::Customer->value, 'scope_key' => (string) $sub->id, 'status' => OutageStatus::Resolved->value, 'opened_at' => now()->subDays(201), 'resolved_at' => now()->subDays(200), 'affected_count' => 0]);
        $recent = OutageIncident::create(['tenant_id' => $tenant->id, 'code' => 'G0002', 'scope_type' => OutageScopeType::Customer->value, 'scope_key' => (string) $sub->id, 'status' => OutageStatus::Resolved->value, 'opened_at' => now()->subDays(11), 'resolved_at' => now()->subDays(10), 'affected_count' => 0]);

        $r = (new OutageRetentionService)->prune();

        $this->assertSame(1, $r['transitions_deleted']);
        $this->assertSame(1, $r['incidents_deleted']);
        $this->assertSame(1, OutageLinkTransition::count());
        $this->assertNull(OutageIncident::find($old->id));
        $this->assertNotNull(OutageIncident::find($recent->id));
    }
}
