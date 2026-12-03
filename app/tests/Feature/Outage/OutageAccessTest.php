<?php

namespace Tests\Feature\Outage;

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
