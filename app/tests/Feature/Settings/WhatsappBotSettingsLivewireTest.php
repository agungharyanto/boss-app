<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\WhatsappBotSettings;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappBotSetting;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappBotSettingsLivewireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole('superadmin');

        return $user;
    }

    public function test_defaults_for_fresh_tenant(): void
    {
        $tenant = Tenant::factory()->create();

        Livewire::actingAs($this->admin($tenant))
            ->test(WhatsappBotSettings::class)
            ->assertSet('enabled', false)
            ->assertSet('allowedNumbers', '')
            ->assertSet('csPauseMinutes', 120);
    }

    public function test_save_persists_and_normalizes_numbers(): void
    {
        $tenant = Tenant::factory()->create();

        Livewire::actingAs($this->admin($tenant))
            ->test(WhatsappBotSettings::class)
            ->set('enabled', true)
            ->set('allowedNumbers', "087884374939\n628123456789\nngawur")
            ->set('ssidDailyLimit', 2)
            ->call('save')
            ->assertHasNoErrors();

        $s = WhatsappBotSetting::where('tenant_id', $tenant->id)->first();
        $this->assertTrue((bool) $s->enabled);
        // 'ngawur' dibuang; sisanya dinormalisasi 62...
        $this->assertSame(['6287884374939', '628123456789'], $s->allowed_numbers);
        $this->assertSame(2, $s->ssid_daily_limit);
    }

    public function test_non_admin_forbidden(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]); // tanpa role

        Livewire::actingAs($user)
            ->test(WhatsappBotSettings::class)
            ->assertForbidden();
    }
}
