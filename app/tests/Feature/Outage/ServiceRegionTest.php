<?php

namespace Tests\Feature\Outage;

use App\Models\Customer;
use App\Models\RegDistrict;
use App\Models\RegProvince;
use App\Models\RegRegency;
use App\Models\RegVillage;
use App\Models\ServiceRegion;
use App\Models\ServiceRegionVillage;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Network\Outage\AddressStandardizationService;
use App\Services\Network\Outage\CustomerInstallAddressService;
use App\Services\Network\Outage\CustomerRegionResolver;
use App\Services\Network\Outage\RegionLookupService;
use App\Services\Network\Outage\ServiceRegionService;
use App\Services\RegistrationService;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v0.10.6 (revisi) — data wilayah resmi (kode), lookup bertingkat, alamat
 * berbasis kode kelurahan, resolver teknisi per kode, Wilayah Layanan grup.
 * Memakai subset kecil data wilayah (bukan 91k baris).
 */
class ServiceRegionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->seedRegions();
    }

    /** Subset: Jateng > Cilacap > Kedungreja {Kaliwungu, Bumireja} + Patimuan {Bulupayung}. */
    private function seedRegions(): void
    {
        RegProvince::insert([['code' => '33', 'name' => 'Jawa Tengah', 'name_normalized' => 'jawa tengah']]);
        RegRegency::insert([['code' => '33.01', 'province_code' => '33', 'name' => 'Kabupaten Cilacap', 'name_normalized' => 'kabupaten cilacap']]);
        RegDistrict::insert([
            ['code' => '33.01.01', 'regency_code' => '33.01', 'name' => 'Kedungreja', 'name_normalized' => 'kedungreja'],
            ['code' => '33.01.19', 'regency_code' => '33.01', 'name' => 'Patimuan', 'name_normalized' => 'patimuan'],
        ]);
        RegVillage::insert([
            ['code' => '33.01.01.2008', 'district_code' => '33.01.01', 'name' => 'Kaliwungu', 'name_normalized' => 'kaliwungu'],
            ['code' => '33.01.01.2002', 'district_code' => '33.01.01', 'name' => 'Bumireja', 'name_normalized' => 'bumireja'],
            ['code' => '33.01.19.2006', 'district_code' => '33.01.19', 'name' => 'Bulupayung', 'name_normalized' => 'bulupayung'],
        ]);
    }

    private function customer(array $extra = []): Customer
    {
        return Customer::factory()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'address' => 'Jl. Contoh RT 01 RW 02',
        ], $extra));
    }

    public function test_seeder_fills_four_levels_from_csv_subset(): void
    {
        RegVillage::query()->delete();
        RegDistrict::query()->delete();
        RegRegency::query()->delete();
        RegProvince::query()->delete();

        $csv = tempnam(sys_get_temp_dir(), 'wil').'.csv';
        file_put_contents($csv, implode("\n", [
            '33,Jawa Tengah',
            '33.01,Kabupaten Cilacap',
            '33.01.01,Kedungreja',
            '33.01.01.2008,Kaliwungu',
            "33.01.01.2002,\"Pasi Kuala Ba'u\"",
        ])."\n");

        $seeder = new WilayahSeeder;
        $seeder->csvPath = $csv;
        $seeder->run();

        $this->assertSame(1, RegProvince::count());
        $this->assertSame(1, RegRegency::count());
        $this->assertSame(1, RegDistrict::count());
        $this->assertSame(2, RegVillage::count());
        $this->assertSame('33', RegRegency::find('33.01')->province_code);
        $this->assertSame('33.01.01', RegVillage::find('33.01.01.2008')->district_code);
        // Apostrof ter-unescape + idempoten (jalankan lagi, tetap 2 desa).
        $this->assertSame("Pasi Kuala Ba'u", RegVillage::find('33.01.01.2002')->name);
        $seeder->run();
        $this->assertSame(2, RegVillage::count());
        @unlink($csv);
    }

    public function test_lookup_cascade_and_label(): void
    {
        $lookup = app(RegionLookupService::class);
        $this->assertCount(1, $lookup->provinces());
        $this->assertCount(1, $lookup->regencies('33'));
        $this->assertCount(2, $lookup->districts('33.01'));
        $this->assertCount(2, $lookup->villages('33.01.01'));
        $this->assertSame('Kel. Kaliwungu · Kec. Kedungreja · Kabupaten Cilacap', $lookup->labelFor('33.01.01.2008'));
        $this->assertNull($lookup->labelFor('99.99.99.9999'));

        $search = $lookup->searchVillages('kaliwungu');
        $this->assertCount(1, $search);
        $this->assertSame('33.01.01.2008', $search->first()['code']);

        $a = $lookup->ancestry('33.01.01.2008');
        $this->assertSame(['province_code' => '33', 'regency_code' => '33.01', 'district_code' => '33.01.01', 'village_code' => '33.01.01.2008'], $a);
    }

    public function test_install_same_as_ktp_copies_ktp_village_code(): void
    {
        $c = $this->customer(['ktp_village_code' => '33.01.01.2008']);
        app(CustomerInstallAddressService::class)->applyFromInput($c, ['install_same_as_ktp' => true]);
        $c->refresh();
        $this->assertTrue((bool) $c->install_same_as_ktp);
        $this->assertSame('33.01.01.2008', $c->install_village_code);
        $this->assertFalse((bool) $c->install_address_needs_review);
    }

    public function test_install_different_sets_own_code_and_keeps_ktp_text(): void
    {
        $c = $this->customer(['address' => 'Alamat KTP asli', 'ktp_village_code' => '33.01.01.2008']);
        app(CustomerInstallAddressService::class)->applyFromInput($c, [
            'install_same_as_ktp' => false,
            'install_address_detail' => 'Jl. Pemasangan No. 5',
            'install_village_code' => '33.01.19.2006',
        ]);
        $c->refresh();
        $this->assertFalse((bool) $c->install_same_as_ktp);
        $this->assertSame('33.01.19.2006', $c->install_village_code);
        $this->assertSame('Jl. Pemasangan No. 5', $c->install_address_detail);
        $this->assertSame('Alamat KTP asli', $c->address, 'Alamat KTP tidak berubah.');
    }

    public function test_assign_official_village_marks_reviewed_without_touching_ktp_text(): void
    {
        $c = $this->customer(['address' => 'Kaliadem Kaliwungu Kedungreja', 'install_same_as_ktp' => true, 'install_address_needs_review' => true]);
        app(CustomerInstallAddressService::class)->assignOfficialVillage($c, '33.01.01.2008', markReviewed: true);
        $c->refresh();
        $this->assertSame('33.01.01.2008', $c->install_village_code);
        $this->assertSame('33.01.01.2008', $c->ktp_village_code, 'same_as_ktp → kode KTP ikut diisi.');
        $this->assertFalse((bool) $c->install_address_needs_review);
        $this->assertSame('Kaliadem Kaliwungu Kedungreja', $c->address);
    }

    public function test_resolver_matches_technicians_by_install_village_code(): void
    {
        $c = $this->customer(['install_village_code' => '33.01.01.2008']);

        $tech = Technician::factory()->create(['tenant_id' => $this->tenant->id, 'status' => 'active']);
        $tech->villages()->attach('33.01.01.2008');
        $other = Technician::factory()->create(['tenant_id' => $this->tenant->id, 'status' => 'active']);
        $other->villages()->attach('33.01.19.2006');
        $inactive = Technician::factory()->create(['tenant_id' => $this->tenant->id, 'status' => 'inactive']);
        $inactive->villages()->attach('33.01.01.2008');

        $matched = app(CustomerRegionResolver::class)->techniciansForCustomer($c);
        $this->assertCount(1, $matched);
        $this->assertSame($tech->id, $matched->first()->id);
    }

    public function test_resolver_region_group_via_village_code(): void
    {
        $region = ServiceRegion::create(['tenant_id' => $this->tenant->id, 'name' => 'Wilayah Kaliwungu']);
        ServiceRegionVillage::create([
            'tenant_id' => $this->tenant->id,
            'service_region_id' => $region->id,
            'village_code' => '33.01.01.2008',
            'village_name' => 'Kaliwungu',
            'village_name_normalized' => 'kaliwungu',
        ]);

        $c = $this->customer(['install_village_code' => '33.01.01.2008']);
        $resolved = app(CustomerRegionResolver::class)->regionFor($c);
        $this->assertNotNull($resolved);
        $this->assertSame($region->id, $resolved->id);

        $cNull = $this->customer(['install_village_code' => '33.01.19.2006']);
        $this->assertNull(app(CustomerRegionResolver::class)->regionFor($cNull));
    }

    public function test_service_region_add_village_by_code_rejects_cross_group(): void
    {
        $svc = app(ServiceRegionService::class);
        $a = $svc->createRegion($this->tenant->id, 'Wilayah A');
        $b = $svc->createRegion($this->tenant->id, 'Wilayah B');

        $r1 = $svc->addVillageByCode($a, '33.01.01.2008');
        $this->assertSame(1, $r1['added']);
        $this->assertSame('Kaliwungu', $a->villages()->first()->village_name);

        // Kode sama di grup lain → ditolak.
        $r2 = $svc->addVillageByCode($b, '33.01.01.2008');
        $this->assertSame(0, $r2['added']);
        $this->assertNotEmpty($r2['rejected']);
        // Sudah di grup ini → skip.
        $r3 = $svc->addVillageByCode($a, '33.01.01.2008');
        $this->assertSame(1, $r3['skipped']);

        $this->assertSame(1, ServiceRegionVillage::where('village_code', '33.01.01.2008')->count());
    }

    public function test_address_standardization_maps_parse_text_to_code_in_bulk(): void
    {
        // 3 pelanggan dengan desa parse "kaliwungu", 1 dilindungi.
        $this->customer(['install_village' => 'Kaliwungu', 'install_village_normalized' => 'kaliwungu', 'install_village_code' => null, 'install_same_as_ktp' => true, 'install_address_needs_review' => true]);
        $this->customer(['install_village' => 'Kaliwungu', 'install_village_normalized' => 'kaliwungu', 'install_village_code' => null, 'install_same_as_ktp' => true, 'install_address_needs_review' => true]);
        Customer::factory()->create(['id' => 571, 'tenant_id' => $this->tenant->id, 'install_village' => 'Kaliwungu', 'install_village_normalized' => 'kaliwungu', 'install_village_code' => null]);

        $svc = app(AddressStandardizationService::class);
        $values = $svc->unmappedParseValues($this->tenant->id);
        $this->assertCount(1, $values);
        $this->assertSame('kaliwungu', $values->first()->normalized);
        // Saran otomatis menemukan Kaliwungu Cilacap.
        $this->assertSame('33.01.01.2008', $values->first()->suggestions[0]['code']);

        $n = $svc->applyMapping($this->tenant->id, 'kaliwungu', '33.01.01.2008', markReviewed: true);
        $this->assertSame(2, $n, 'Pelanggan dilindungi (571) tidak ikut.');

        $applied = Customer::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)
            ->where('install_village_code', '33.01.01.2008')->get();
        $this->assertCount(2, $applied);
        $this->assertFalse((bool) $applied->first()->install_address_needs_review);
        $this->assertSame('33.01.01.2008', $applied->first()->ktp_village_code, 'same_as_ktp → KTP kode ikut.');
        $this->assertNull(Customer::withoutGlobalScopes()->find(571)->install_village_code, 'Dilindungi tak tersentuh.');
    }

    public function test_service_regions_and_standardization_pages_render(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $admin = \App\Models\User::factory()->create(['tenant_id' => $this->tenant->id]);
        $admin->assignRole('superadmin');
        $this->actingAs($admin);

        \Livewire\Livewire::test(\App\Livewire\Settings\ServiceRegions::class)->assertOk();
        \Livewire\Livewire::test(\App\Livewire\Customers\AddressStandardization::class)->assertOk();
        \Livewire\Livewire::test(\App\Livewire\Address\RegionPicker::class)->assertOk();
    }

    public function test_registration_with_install_village_code(): void
    {
        $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]));

        $customer = app(RegistrationService::class)->register([
            'name' => 'Sari',
            'phone_number' => '0822222'.random_int(1000, 9999),
            'address' => 'Alamat KTP bebas',
            'ktp_village_code' => '33.01.01.2008',
        ], null, null, null, null, [
            'install_same_as_ktp' => true,
        ]);

        $this->assertSame('33.01.01.2008', $customer->ktp_village_code);
        $this->assertSame('33.01.01.2008', $customer->install_village_code);
        $this->assertSame('Alamat KTP bebas', $customer->address);
    }
}
