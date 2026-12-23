<?php

namespace Tests\Feature\Network;

use App\Livewire\Network\CpeWifiManualRequests;
use App\Models\CpeDevice;
use App\Models\CpeWifiManualRequest;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CpeWifiManualRequestTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private CpeDevice $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->tenant = Tenant::factory()->create();
        $customer = Customer::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->device = CpeDevice::factory()->create([
            'customer_id' => $customer->id,
            'tenant_id' => $this->tenant->id,
            'genieacs_device_id' => 'DEV-1',
        ]);
    }

    private function request(string $action = 'password', ?string $secret = 'rahasia12', ?string $ssid = null): CpeWifiManualRequest
    {
        return CpeWifiManualRequest::create([
            'tenant_id' => $this->tenant->id,
            'cpe_device_id' => $this->device->id,
            'customer_id' => $this->device->customer_id,
            'phone' => '6287884374939',
            'action' => $action,
            'bands' => [5],
            'new_ssid' => $ssid,
            'new_secret' => $secret,
            'fail_reason' => 'Modem offline',
            'status' => CpeWifiManualRequest::STATUS_PENDING,
        ]);
    }

    private function admin(): User
    {
        $u = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $u->assignRole('superadmin');

        return $u;
    }

    public function test_secret_is_stored_encrypted(): void
    {
        $req = $this->request(secret: 'rahasia12');

        $this->assertSame('rahasia12', $req->fresh()->new_secret);
        $raw = $req->fresh()->getRawOriginal('new_secret');
        $this->assertNotSame('rahasia12', $raw);
        $this->assertStringNotContainsString('rahasia12', (string) $raw);
    }

    public function test_manage_user_can_see_secret_and_mark_done_redacts_it(): void
    {
        $req = $this->request(action: 'password', secret: 'rahasia12');

        Livewire::actingAs($this->admin())
            ->test(CpeWifiManualRequests::class, ['cpeDevice' => $this->device])
            ->assertSee('rahasia12')
            ->call('markDone', $req->id)
            ->assertDispatched('wifi-manual-request-resolved');

        $req->refresh();
        $this->assertSame(CpeWifiManualRequest::STATUS_DONE, $req->status);
        $this->assertNull($req->new_secret);
        $this->assertNotNull($req->secret_redacted_at);
        $this->assertNotNull($req->resolved_at);
    }

    public function test_view_only_user_cannot_see_secret(): void
    {
        $this->request(action: 'password', secret: 'rahasia12');
        $viewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $viewer->givePermissionTo(Permission::firstOrCreate(['name' => 'cpe_devices.view', 'guard_name' => 'web']));

        Livewire::actingAs($viewer)
            ->test(CpeWifiManualRequests::class, ['cpeDevice' => $this->device])
            ->assertDontSee('rahasia12');
    }

    public function test_prune_redacts_old_secret_but_keeps_row(): void
    {
        $old = $this->request(secret: 'lamaSekali9');
        $old->forceFill(['created_at' => now()->subDays(8)])->save();
        $recent = $this->request(secret: 'masihBaru9');

        $this->artisan('cpe:prune-wifi-manual-requests')->assertExitCode(0);

        $old->refresh();
        $this->assertNull($old->new_secret, 'Rahasia lama harus di-redact.');
        $this->assertNotNull($old->secret_redacted_at);
        $this->assertDatabaseHas('cpe_wifi_manual_requests', ['id' => $old->id]); // baris dipertahankan

        $this->assertSame('masihBaru9', $recent->fresh()->new_secret, 'Yang masih baru tidak disentuh.');
    }
}
