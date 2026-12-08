<?php

namespace Tests\Feature\Outage;

use App\Models\Customer;
use App\Models\ServiceRegionVillage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Network\Outage\CustomerInstallAddressService;
use App\Services\Network\Outage\CustomerRegionResolver;
use App\Services\Network\Outage\ServiceRegionService;
use App\Services\RegistrationService;
use App\Support\Address\AddressParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v0.10.6 — master Wilayah Layanan, parser alamat, alamat pemasangan,
 * resolver wilayah pelanggan, backfill.
 */
class ServiceRegionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
    }

    private function customer(string $address, array $extra = []): Customer
    {
        return Customer::factory()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'address' => $address,
        ], $extra));
    }

    public function test_address_parser_extracts_village_district_regency(): void
    {
        $parsed = AddressParser::parse('Jl. Mawar RT 02 RW 03, Ds. Kaliwungu, Kec. Kedungpring, Kab. Lamongan');
        $this->assertSame('Kaliwungu', $parsed['village']);
        $this->assertSame('Kedungpring', $parsed['district']);
        $this->assertSame('Lamongan', $parsed['regency']);
    }

    public function test_address_parser_normalizes_village(): void
    {
        $this->assertSame('kaliwungu', AddressParser::normalizeVillage('Desa Kaliwungu'));
        $this->assertSame('kaliwungu', AddressParser::normalizeVillage('  KALIWUNGU '));
        $this->assertSame('bumi rejo', AddressParser::normalizeVillage('Kel. Bumi  Rejo'));
    }

    public function test_address_parser_returns_null_when_no_keyword(): void
    {
        $parsed = AddressParser::parse('Jl. Melati No. 10 RT 01 RW 02');
        $this->assertNull($parsed['village']);
    }

    public function test_village_belongs_to_only_one_region(): void
    {
        $svc = app(ServiceRegionService::class);
        $a = $svc->createRegion($this->tenant->id, 'Wilayah A');
        $b = $svc->createRegion($this->tenant->id, 'Wilayah B');

        $r1 = $svc->addVillages($a, "Kaliwungu\nBumirejo");
        $this->assertSame(2, $r1['added']);

        // Desa yang sama ditolak di wilayah lain, bukan dipindah.
        $r2 = $svc->addVillages($b, 'kaliwungu');
        $this->assertSame(0, $r2['added']);
        $this->assertNotEmpty($r2['rejected']);
        $this->assertSame(1, ServiceRegionVillage::where('village_name_normalized', 'kaliwungu')->count());
    }

    public function test_add_villages_dedups_and_skips_existing_here(): void
    {
        $svc = app(ServiceRegionService::class);
        $a = $svc->createRegion($this->tenant->id, 'Wilayah A');

        $svc->addVillages($a, 'Kaliwungu, Kaliwungu, kaliwungu');
        $this->assertSame(1, $a->villages()->count());

        $again = $svc->addVillages($a, 'Kaliwungu');
        $this->assertSame(0, $again['added']);
        $this->assertSame(1, $again['skipped']);
    }

    public function test_region_name_unique_per_tenant(): void
    {
        $svc = app(ServiceRegionService::class);
        $svc->createRegion($this->tenant->id, 'Wilayah A');
        $this->expectException(\RuntimeException::class);
        $svc->createRegion($this->tenant->id, 'Wilayah A');
    }

    public function test_install_address_same_as_ktp_parses_from_ktp(): void
    {
        $customer = $this->customer('Jl. X, Ds. Kaliwungu, Kec. Kedungpring, Kab. Lamongan');
        app(CustomerInstallAddressService::class)->applyFromInput($customer, ['install_same_as_ktp' => true]);
        $customer->refresh();

        $this->assertTrue((bool) $customer->install_same_as_ktp);
        $this->assertSame('Kaliwungu', $customer->install_village);
        $this->assertSame('kaliwungu', $customer->install_village_normalized);
        $this->assertFalse((bool) $customer->install_address_needs_review);
        $this->assertNotNull($customer->install_address_updated_at);
    }

    public function test_install_address_different_from_ktp_does_not_touch_ktp(): void
    {
        $ktp = 'Jl. KTP, Ds. Asal, Kec. A, Kab. B';
        $customer = $this->customer($ktp);
        app(CustomerInstallAddressService::class)->applyFromInput($customer, [
            'install_same_as_ktp' => false,
            'install_address_detail' => 'Jl. Pemasangan No. 5',
            'install_village' => 'Bumirejo',
            'install_district' => 'Puring',
        ]);
        $customer->refresh();

        $this->assertFalse((bool) $customer->install_same_as_ktp);
        $this->assertSame('Bumirejo', $customer->install_village);
        $this->assertSame('bumirejo', $customer->install_village_normalized);
        $this->assertSame('Jl. Pemasangan No. 5', $customer->install_address_detail);
        $this->assertSame($ktp, $customer->address, 'Alamat KTP tidak boleh berubah.');
    }

    public function test_resolver_maps_customer_via_install_village(): void
    {
        $svc = app(ServiceRegionService::class);
        $region = $svc->createRegion($this->tenant->id, 'Wilayah Kaliwungu');
        $svc->addVillages($region, 'Kaliwungu');

        $customer = $this->customer('Jl. X, Ds. Kaliwungu, Kec. A, Kab. B');
        app(CustomerInstallAddressService::class)->applyFromInput($customer, ['install_same_as_ktp' => true]);

        $resolved = app(CustomerRegionResolver::class)->resolve($customer->refresh());
        $this->assertNotNull($resolved);
        $this->assertSame($region->id, $resolved->id);
    }

    public function test_resolver_returns_null_when_village_unmapped(): void
    {
        $customer = $this->customer('Jl. X, Ds. Antah, Kec. A, Kab. B');
        app(CustomerInstallAddressService::class)->applyFromInput($customer, ['install_same_as_ktp' => true]);
        $this->assertNull(app(CustomerRegionResolver::class)->resolve($customer->refresh()));
    }

    public function test_backfill_sets_needs_review_and_excludes_protected(): void
    {
        $normal = $this->customer('Jl. A, Ds. Kaliwungu, Kec. A, Kab. B');
        // Pelanggan dilindungi (id 34/571/572/573) — pakai id eksplisit.
        $protected = Customer::factory()->create(['id' => 571, 'tenant_id' => $this->tenant->id, 'address' => 'Jl. B, Ds. Kaliwungu']);

        $this->artisan('customers:backfill-install-address', ['--tenant' => $this->tenant->id, '--apply' => true])
            ->assertSuccessful();

        $normal->refresh();
        $this->assertSame('Kaliwungu', $normal->install_village);
        $this->assertTrue((bool) $normal->install_address_needs_review);

        $protected->refresh();
        $this->assertNull($protected->install_village, 'Pelanggan dilindungi tidak di-backfill.');
    }

    public function test_backfill_dry_run_writes_nothing(): void
    {
        $c = $this->customer('Jl. A, Ds. Kaliwungu, Kec. A, Kab. B');
        $this->artisan('customers:backfill-install-address', ['--tenant' => $this->tenant->id])
            ->assertSuccessful();
        $this->assertNull($c->refresh()->install_village);
        $this->assertNull($c->install_address_updated_at);
    }

    public function test_registration_without_install_fields_defaults_to_ktp_parse(): void
    {
        $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]));

        $customer = app(RegistrationService::class)->register([
            'name' => 'Budi',
            'phone_number' => '0811111'.random_int(1000, 9999),
            'address' => 'Jl. Z, Ds. Kaliwungu, Kec. A, Kab. B',
        ]);

        $this->assertTrue((bool) $customer->install_same_as_ktp);
        $this->assertSame('kaliwungu', $customer->install_village_normalized);
        // Registrasi baru = dikonfirmasi admin, bukan needs_review.
        $this->assertFalse((bool) $customer->install_address_needs_review);
    }

    public function test_registration_with_install_fields_stores_them(): void
    {
        $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]));

        $customer = app(RegistrationService::class)->register([
            'name' => 'Sari',
            'phone_number' => '0822222'.random_int(1000, 9999),
            'address' => 'Alamat KTP, Ds. Lain',
        ], null, null, null, null, [
            'install_same_as_ktp' => false,
            'install_village' => 'Bumirejo',
            'install_district' => 'Puring',
        ]);

        $this->assertFalse((bool) $customer->install_same_as_ktp);
        $this->assertSame('bumirejo', $customer->install_village_normalized);
        $this->assertSame('Alamat KTP, Ds. Lain', $customer->address);
    }

    public function test_unmapped_villages_lists_install_villages_not_in_any_region(): void
    {
        $c = $this->customer('Jl. A, Ds. Kaliwungu, Kec. A, Kab. B');
        app(CustomerInstallAddressService::class)->applyFromInput($c, ['install_same_as_ktp' => true]);

        $unmapped = app(ServiceRegionService::class)->unmappedVillages($this->tenant->id);
        $this->assertCount(1, $unmapped);
        $this->assertSame('kaliwungu', $unmapped->first()->village);
        $this->assertSame(1, (int) $unmapped->first()->customers);
    }
}
