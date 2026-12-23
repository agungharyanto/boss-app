<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Customers\CustomerListQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerListQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    private function actAsTenantUser(Tenant $tenant): void
    {
        // Query pakai global scope BelongsToTenant → butuh user ter-auth.
        $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]));
    }

    private function service(): CustomerListQueryService
    {
        return app(CustomerListQueryService::class);
    }

    public function test_sort_name_asc_and_desc_is_stable_and_whitelisted(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        foreach (['Cahya', 'Ani', 'Budi'] as $n) {
            Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => $n]);
        }

        $asc = $this->service()->build(['sort' => 'name', 'dir' => 'asc'], $tenant->id)->pluck('name')->all();
        $desc = $this->service()->build(['sort' => 'name', 'dir' => 'desc'], $tenant->id)->pluck('name')->all();

        $this->assertSame(['Ani', 'Budi', 'Cahya'], $asc);
        $this->assertSame(['Cahya', 'Budi', 'Ani'], $desc);
    }

    public function test_illegal_sort_column_falls_back_to_default_order(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'A']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'B']);

        // nik/anything-not-whitelisted → tidak boleh dipakai sebagai ORDER BY.
        $sql = $this->service()->build(['sort' => 'nik; DROP TABLE', 'dir' => 'asc'], $tenant->id)->toSql();

        $this->assertStringNotContainsString('nik', $sql);
        $this->assertStringContainsString('created_at', $sql);
    }

    public function test_renewed_sort_puts_nulls_last_in_both_directions(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);

        $withPaid = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'PunyaBayar']);
        $noPaid = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TanpaBayar']);
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $withPaid->id]);
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $withPaid->id, 'subscription_id' => $sub->id,
            'status' => 'paid', 'paid_at' => now()->subDay(),
        ]);

        $asc = $this->service()->build(['sort' => 'renewed', 'dir' => 'asc'], $tenant->id)->pluck('name')->all();
        $desc = $this->service()->build(['sort' => 'renewed', 'dir' => 'desc'], $tenant->id)->pluck('name')->all();

        // NULL (TanpaBayar) selalu di bawah pada KEDUA arah.
        $this->assertSame('TanpaBayar', end($asc));
        $this->assertSame('TanpaBayar', end($desc));
        $this->assertSame('PunyaBayar', $asc[0]);
        $this->assertSame('PunyaBayar', $desc[0]);
    }

    public function test_owner_filter_direct_and_per_reseller_and_other_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant->id, 'name' => 'ResA']);

        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Direct1', 'reseller_id' => null]);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'ViaResA', 'reseller_id' => $reseller->id]);

        $direct = $this->service()->build(['owner' => 'direct'], $tenant->id)->pluck('name')->all();
        $this->assertSame(['Direct1'], $direct);

        $viaRes = $this->service()->build(['owner' => (string) $reseller->id], $tenant->id)->pluck('name')->all();
        $this->assertSame(['ViaResA'], $viaRes);

        // Reseller milik tenant LAIN → 0 baris (global scope tenant tetap aktif).
        $otherTenant = Tenant::factory()->create();
        $foreignReseller = Reseller::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreign = $this->service()->build(['owner' => (string) $foreignReseller->id], $tenant->id)->get();
        $this->assertCount(0, $foreign);
    }

    public function test_owner_filter_is_ignored_when_apply_owner_false_for_referrer(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant->id]);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'reseller_id' => null]);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'reseller_id' => $reseller->id]);

        // Referrer: applyOwner=false → owner diabaikan, semua terlihat.
        $all = $this->service()->build(['owner' => 'direct'], $tenant->id, applyOwner: false)->get();
        $this->assertCount(2, $all);
    }
}
