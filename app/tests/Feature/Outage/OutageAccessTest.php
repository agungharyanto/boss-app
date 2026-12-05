<?php

namespace Tests\Feature\Outage;

use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\OutageIncident;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutageAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_customer_service_can_view_outage_page(): void
    {
        $this->actingAs($this->userWithRole('customer_service'))
            ->get('/outage')
            ->assertOk();
    }

    public function test_billing_role_without_outage_view_is_forbidden(): void
    {
        // billing lolos admin.panel (punya permission lain) tapi tak punya outage.view.
        $this->actingAs($this->userWithRole('billing'))
            ->get('/outage')
            ->assertForbidden();
    }

    public function test_outage_map_page_ok_for_outage_view(): void
    {
        $user = $this->userWithRole('customer_service');
        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $user->tenant_id,
            'code' => 'G0001',
            'scope_type' => OutageScopeType::AreaUnknown->value,
            'scope_key' => 'test-area',
            'scope_label' => 'Gangguan area',
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'affected_count' => 1,
            'opened_at' => now(),
        ]);

        $this->actingAs($user)
            ->get("/outage/{$incident->code}/peta")
            ->assertOk();
    }

    public function test_outage_map_page_forbidden_without_outage_view(): void
    {
        // billing lolos admin.panel tapi tak punya outage.view → 403 sebelum query.
        $this->actingAs($this->userWithRole('billing'))
            ->get('/outage/G0001/peta')
            ->assertForbidden();
    }

    public function test_outage_settings_requires_manage(): void
    {
        $this->actingAs($this->userWithRole('customer_service'))
            ->get('/settings/outage')
            ->assertForbidden();

        $this->actingAs($this->userWithRole('superadmin'))
            ->get('/settings/outage')
            ->assertOk();
    }
}
