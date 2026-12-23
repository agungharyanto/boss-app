<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Customers\CustomerCsvExportService;
use App\Services\Customers\CustomerListQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerCsvExportServiceTest extends TestCase
{
    use RefreshDatabase;

    private function actAsTenantUser(Tenant $tenant): void
    {
        $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]));
    }

    private function csvFor(array $filters, Tenant $tenant): string
    {
        $query = app(CustomerListQueryService::class)->build($filters, $tenant->id);
        $response = app(CustomerCsvExportService::class)->download($query, 'x.csv', 1, []);

        ob_start();
        $response->sendContent();

        return ob_get_clean();
    }

    public function test_csv_has_bom_semicolon_header_and_no_nik_or_credentials(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        Customer::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'Budi', 'nik' => '3301020304050006',
        ]);

        $csv = $this->csvFor([], $tenant);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv); // UTF-8 BOM
        // Header (fputcsv membungkus field berspasi dengan tanda kutip — cek per-token).
        foreach (['CID', 'Nama', 'Telepon', 'Alamat Pemasangan', 'Paket', 'Owner Data', 'Status', 'Koneksi', 'Diperpanjang', 'Jatuh Tempo'] as $h) {
            $this->assertStringContainsString($h, $csv);
        }
        $this->assertStringContainsString(';', $csv); // pemisah titik koma
        $this->assertStringContainsString('Budi', $csv);
        // Tanpa NIK / kredensial apa pun.
        $this->assertStringNotContainsString('3301020304050006', $csv);
        $this->assertStringNotContainsStringIgnoringCase('password', $csv);
        $this->assertStringNotContainsStringIgnoringCase('nik', $csv);
    }

    public function test_csv_neutralizes_formula_injection(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => '=HYPERLINK(1)']);

        $csv = $this->csvFor([], $tenant);

        // Sel diprefiks apostrof → tidak dieksekusi spreadsheet.
        $this->assertStringContainsString("'=HYPERLINK(1)", $csv);
        $this->assertStringNotContainsString(';=HYPERLINK(1)', $csv);
    }

    public function test_csv_follows_owner_filter(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant->id, 'name' => 'ResA']);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'DirectOne', 'reseller_id' => null]);
        Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'ViaResA', 'reseller_id' => $reseller->id]);

        $csv = $this->csvFor(['owner' => 'direct'], $tenant);

        $this->assertStringContainsString('DirectOne', $csv);
        $this->assertStringNotContainsString('ViaResA', $csv);
    }

    public function test_renewed_column_uses_last_paid_and_ignores_cancelled_or_unpaid(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Rudi']);
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id]);

        // Invoice batal dengan paid_at terbaru → HARUS diabaikan.
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'status' => 'cancelled', 'paid_at' => '2026-09-09 10:00:00',
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'due_date' => '2026-09-01',
        ]);
        // Invoice lunas lebih lama → inilah yang ditampilkan.
        Invoice::factory()->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'status' => 'paid', 'paid_at' => '2026-08-05 10:00:00',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'due_date' => '2026-08-01',
        ]);

        $csv = $this->csvFor([], $tenant);

        $this->assertStringContainsString('2026-08-05', $csv);
        $this->assertStringNotContainsString('2026-09-09', $csv);
    }

    public function test_query_count_does_not_grow_with_number_of_customers(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actAsTenantUser($tenant);

        $run = function () use ($tenant) {
            $query = app(CustomerListQueryService::class)->build([], $tenant->id);
            $response = app(CustomerCsvExportService::class)->download($query, 'x.csv', 1, []);
            DB::connection()->enableQueryLog();
            ob_start();
            $response->sendContent();
            ob_end_clean();
            $count = count(DB::connection()->getQueryLog());
            DB::connection()->flushQueryLog();
            DB::connection()->disableQueryLog();

            return $count;
        };

        Customer::factory()->count(3)->create(['tenant_id' => $tenant->id]);
        $few = $run();

        Customer::factory()->count(20)->create(['tenant_id' => $tenant->id]);
        $many = $run();

        // Jumlah query konstan (bukan N+1) walau pelanggan bertambah.
        $this->assertSame($few, $many);
    }
}
