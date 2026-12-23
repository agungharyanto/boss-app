<?php

namespace Tests\Feature\Customers;

use App\Enums\InvoiceStatus;
use App\Livewire\Customers\CustomerIndex;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PppPackage;
use App\Models\Referrer;
use App\Models\Reseller;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerIndexLivewireTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'customers.view', 'guard_name' => 'web']));

        return $user;
    }

    /**
     * v0.26.2c — "+ Pelanggan Baru" (form CreateCustomerAction inline,
     * duplikat fungsi Registrasi Pelanggan) dihapus dari daftar pelanggan.
     * Registrasi jadi satu pintu (Customer+Subscription+WO) lewat
     * "Registrasi Pelanggan" — tombol itu satu-satunya yang tersisa.
     */
    public function test_pelanggan_baru_button_is_gone_registrasi_pelanggan_remains(): void
    {
        $tenant = Tenant::factory()->create();
        $manager = User::factory()->create(['tenant_id' => $tenant->id]);
        $manager->givePermissionTo(Permission::firstOrCreate(['name' => 'customers.view', 'guard_name' => 'web']));
        $manager->givePermissionTo(Permission::firstOrCreate(['name' => 'customers.manage', 'guard_name' => 'web']));
        $manager->givePermissionTo(Permission::firstOrCreate(['name' => 'register-customer', 'guard_name' => 'web']));

        Livewire::actingAs($manager)
            ->test(CustomerIndex::class)
            ->assertDontSee('+ Pelanggan Baru')
            ->assertSee('Registrasi Pelanggan');
    }

    public function test_search_by_name_is_case_insensitive(): void
    {
        $tenant = Tenant::factory()->create();
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Budi Santoso']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ani Wijaya']);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->set('search', 'BUDI santoso')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Ani Wijaya');
    }

    public function test_search_by_phone_number_is_case_insensitive_and_partial(): void
    {
        // phone_number is all-digits — this proves whereRaw(LOWER(...))
        // still does a partial LIKE match, not just casing.
        $tenant = Tenant::factory()->create();
        Customer::factory()->create(['tenant_id' => $tenant->id, 'phone_number' => '081234567890']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'phone_number' => '089988877766']);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->set('search', '81234567')
            ->assertSee('081234567890')
            ->assertDontSee('089988877766');
    }

    // ── v0.12.2 — kolom Jatuh Tempo + badge status (overdue/paid) ──

    public function test_due_date_column_shows_the_latest_invoice_due_date_and_status_badge(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Budi Santoso']);
        $subscription = Subscription::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id,
        ]);
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
            'status' => InvoiceStatus::Overdue, 'due_date' => '2026-08-01',
        ]);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->assertSee('2026-08-01')
            ->assertSee(InvoiceStatus::Overdue->label());
    }

    public function test_due_date_column_uses_the_most_recent_invoice_when_several_exist(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
        $subscription = Subscription::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id,
        ]);
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
            'status' => InvoiceStatus::Paid,
            'period_start' => '2026-06-01', 'period_end' => '2026-06-30', 'due_date' => '2026-06-01',
        ]);
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
            'status' => InvoiceStatus::Pending,
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'due_date' => '2026-09-01',
        ]);

        $component = Livewire::actingAs($this->viewer($tenant))->test(CustomerIndex::class);

        $component->assertSee('2026-09-01')->assertDontSee('2026-06-01');
    }

    public function test_customer_with_no_invoice_shows_a_dash_in_due_date_column(): void
    {
        $tenant = Tenant::factory()->create();
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Tanpa Invoice']);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->assertSee('Tanpa Invoice')
            ->assertSee('—');
    }

    // ── v0.30.1 — kolom Paket / Owner Data / Diperpanjang + filter + export ──

    private function exporter(Tenant $tenant): User
    {
        $user = $this->viewer($tenant);
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'customers.export', 'guard_name' => 'web']));

        return $user;
    }

    private function pureReferrer(Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]); // tanpa permission apa pun
        Referrer::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'is_active' => true]);

        return $user;
    }

    public function test_new_columns_show_package_owner_and_renewed_with_dashes_when_empty(): void
    {
        $tenant = Tenant::factory()->create();
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Reseller Alpha']);
        $pkg = PppPackage::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Paket 10Mbps']);

        $withAll = Customer::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'Lengkap', 'reseller_id' => $reseller->id, 'ppp_package_id' => $pkg->id,
        ]);
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $withAll->id]);
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $withAll->id, 'subscription_id' => $sub->id,
            'status' => 'paid', 'paid_at' => '2026-08-05 09:00:00',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'due_date' => '2026-08-01',
        ]);

        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Kosongan', 'reseller_id' => null, 'ppp_package_id' => null]);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->assertSee('Paket 10Mbps')
            ->assertSee('Reseller Alpha')
            ->assertSee('2026-08-05')   // Diperpanjang
            ->assertSee('Langsung');    // reseller NULL → "Langsung"
    }

    public function test_renewed_ignores_cancelled_and_unpaid_invoices(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rudi']);
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id]);
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'status' => 'cancelled', 'paid_at' => '2026-09-09 10:00:00',
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'due_date' => '2026-09-01',
        ]);
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'status' => 'paid', 'paid_at' => '2026-08-05 10:00:00',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'due_date' => '2026-08-01',
        ]);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->assertSee('2026-08-05')
            ->assertDontSee('2026-09-09');
    }

    public function test_owner_filter_narrows_to_direct_and_reseller(): void
    {
        $tenant = Tenant::factory()->create();
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Reseller Alpha']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'DirectCust', 'reseller_id' => null]);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'ResellerCust', 'reseller_id' => $reseller->id]);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->set('ownerFilter', 'direct')
            ->assertSee('DirectCust')->assertDontSee('ResellerCust')
            ->set('ownerFilter', (string) $reseller->id)
            ->assertSee('ResellerCust')->assertDontSee('DirectCust');
    }

    public function test_sort_toggle_sets_column_and_direction(): void
    {
        $tenant = Tenant::factory()->create();
        Customer::factory()->create(['tenant_id' => $tenant->id]);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->call('sortBy', 'name')->assertSet('sortColumn', 'name')->assertSet('sortDir', 'asc')
            ->call('sortBy', 'name')->assertSet('sortDir', 'desc')
            ->call('sortBy', 'nik-illegal')->assertSet('sortColumn', 'name'); // ilegal diabaikan
    }

    public function test_referrer_does_not_see_new_columns_filter_or_export(): void
    {
        $tenant = Tenant::factory()->create();
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant->id]);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'DirectCust', 'reseller_id' => null]);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'ResellerCust', 'reseller_id' => $reseller->id]);

        Livewire::actingAs($this->pureReferrer($tenant))
            ->test(CustomerIndex::class)
            ->assertDontSee('Owner Data')
            ->assertDontSee('Diperpanjang')
            ->assertDontSee('Export CSV')
            // ownerFilter dipaksakan lewat payload → diabaikan (applyOwner=false).
            ->set('ownerFilter', (string) $reseller->id)
            ->assertSee('DirectCust')
            ->assertSee('ResellerCust');
    }

    public function test_referrer_cannot_export(): void
    {
        $tenant = Tenant::factory()->create();
        Customer::factory()->create(['tenant_id' => $tenant->id]);

        Livewire::actingAs($this->pureReferrer($tenant))
            ->test(CustomerIndex::class)
            ->call('export')
            ->assertForbidden();
    }

    public function test_viewer_without_export_permission_cannot_export(): void
    {
        $tenant = Tenant::factory()->create();
        Customer::factory()->create(['tenant_id' => $tenant->id]);

        Livewire::actingAs($this->viewer($tenant))
            ->test(CustomerIndex::class)
            ->call('export')
            ->assertForbidden();
    }

    public function test_exporter_can_download_csv(): void
    {
        $tenant = Tenant::factory()->create();
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Budi']);

        Livewire::actingAs($this->exporter($tenant))
            ->test(CustomerIndex::class)
            ->call('export')
            ->assertFileDownloaded();
    }

    public function test_render_query_count_does_not_grow_with_customers(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->viewer($tenant);

        // Warm permission/role cache dulu supaya tidak mencemari hitungan.
        Customer::factory()->count(3)->create(['tenant_id' => $tenant->id]);
        Livewire::actingAs($user)->test(CustomerIndex::class);

        // Ukur HANYA query render (log dimatikan saat membuat fixture supaya
        // INSERT factory + observer timeline tidak ikut terhitung).
        \DB::connection()->enableQueryLog();
        Livewire::actingAs($user)->test(CustomerIndex::class);
        $few = count(\DB::connection()->getQueryLog());
        \DB::connection()->disableQueryLog();
        \DB::connection()->flushQueryLog();

        Customer::factory()->count(12)->create(['tenant_id' => $tenant->id]);

        \DB::connection()->enableQueryLog();
        Livewire::actingAs($user)->test(CustomerIndex::class);
        $many = count(\DB::connection()->getQueryLog());
        \DB::connection()->disableQueryLog();

        $this->assertSame($few, $many);
    }
}
