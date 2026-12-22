<?php

namespace Tests\Feature\Customer;

use App\Models\Customer;
use App\Models\Tenant;
use App\Services\Customer\CustomerFamilyNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CustomerFamilyNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): CustomerFamilyNumberService
    {
        return app(CustomerFamilyNumberService::class);
    }

    public function test_resolve_customer_by_primary_and_family_normalized(): void
    {
        $tenant = Tenant::factory()->create();
        $cust = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone_number' => '081234567890']);
        $svc = $this->service();

        // Nomor utama (format berbeda tetap cocok lewat normalisasi).
        $this->assertSame($cust->id, $svc->resolveCustomer('6281234567890', $tenant->id)?->id);
        $this->assertSame($cust->id, $svc->resolveCustomer('081234567890', $tenant->id)?->id);
        $this->assertSame($cust->id, $svc->resolveCustomer('+6281234567890', $tenant->id)?->id);

        // Nomor keluarga.
        $svc->add($cust, '089999000011');
        $this->assertSame($cust->id, $svc->resolveCustomer('089999000011', $tenant->id)?->id);
        $this->assertSame($cust->id, $svc->resolveCustomer('6289999000011', $tenant->id)?->id);

        // Nomor tak dikenal.
        $this->assertNull($svc->resolveCustomer('085700000000', $tenant->id));
    }

    public function test_max_three_family_numbers(): void
    {
        $tenant = Tenant::factory()->create();
        $cust = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone_number' => '081000000001']);
        $svc = $this->service();

        $svc->add($cust, '081000000011');
        $svc->add($cust, '081000000012');
        $svc->add($cust, '081000000013');

        $this->expectException(InvalidArgumentException::class);
        $svc->add($cust, '081000000014');
    }

    public function test_family_number_unique_against_other_primary_and_family(): void
    {
        $tenant = Tenant::factory()->create();
        $a = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone_number' => '081000000001']);
        $b = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone_number' => '081000000002']);
        $svc = $this->service();

        // Bentrok dengan nomor utama pelanggan lain.
        try {
            $svc->add($a, '081000000002');
            $this->fail('Seharusnya menolak nomor utama pelanggan lain.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        // Bentrok dengan nomor keluarga pelanggan lain.
        $svc->add($b, '081000000099');
        $this->expectException(InvalidArgumentException::class);
        $svc->add($a, '081000000099');
    }

    public function test_sync_replaces_set(): void
    {
        $tenant = Tenant::factory()->create();
        $cust = Customer::factory()->create(['tenant_id' => $tenant->id, 'phone_number' => '081000000001']);
        $svc = $this->service();

        $svc->add($cust, '081000000011');
        $svc->sync($cust, ['081000000012', '081000000013']);

        $this->assertEqualsCanonicalizing(
            ['6281000000012', '6281000000013'],
            $svc->list($cust),
        );
    }
}
