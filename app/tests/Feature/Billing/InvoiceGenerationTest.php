<?php

namespace Tests\Feature\Billing;

use App\Enums\DeviceOwnership;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionChargeStatus;
use App\Enums\SubscriptionChargeType;
use App\Exceptions\InvalidInvoiceStatusTransitionException;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\ResellerTaxLedger;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\SubscriptionService;
use App\Services\Tax\ResellerTaxPolicyService;
use App\Services\Tax\TaxComponentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function actingAsAdmin(): User
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole('superadmin');
        $this->actingAs($admin);

        return $admin;
    }

    public function test_generate_invoice_for_reseller_subscription_with_split_burden(): void
    {
        $admin = $this->actingAsAdmin();
        $tenant = $admin->tenant_id;
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant]);

        $ppn = app(TaxComponentService::class)->create([
            'code' => 'PPN', 'name' => 'PPN', 'type' => 'percentage', 'rate' => 11,
            'effective_from' => now()->startOfMonth()->toDateString(),
        ]);
        app(ResellerTaxPolicyService::class)->setPolicy(null, $ppn, 'customer_borne', null, now()->startOfMonth());
        app(ResellerTaxPolicyService::class)->setPolicy($reseller, $ppn, 'split', 30, now()->startOfMonth());

        $customer = Customer::factory()->create(['tenant_id' => $tenant, 'reseller_id' => $reseller->id]);
        $subscription = app(SubscriptionService::class)->create($customer, [
            'name' => 'Paket Reseller 50 Mbps',
            'monthly_amount' => 500000,
            'billing_cycle_day' => now()->day,
            'started_at' => now()->startOfMonth()->toDateString(),
        ]);

        $invoice = app(InvoiceService::class)->generateNextForSubscription($subscription);

        // 500000 * 11% = 55000 tax. Split 30% customer / 70% reseller.
        $this->assertEquals(500000.0, (float) $invoice->subtotal);
        $this->assertEquals(55000.0, (float) $invoice->tax_total);
        $this->assertEquals(555000.0, (float) $invoice->grand_total);
        $this->assertEquals($reseller->id, $invoice->reseller_id);

        $ledger = ResellerTaxLedger::where('reference_type', Invoice::class)->where('reference_id', $invoice->id)->first();
        $this->assertNotNull($ledger);
        $this->assertEquals('split', $ledger->burden_applied->value);
        $this->assertEquals(16500.0, (float) $ledger->customer_borne_amount); // 30% of 55000
        $this->assertEquals(38500.0, (float) $ledger->reseller_borne_amount); // 70% of 55000
        $this->assertEquals(
            round((float) $ledger->customer_borne_amount + (float) $ledger->reseller_borne_amount, 2),
            (float) $ledger->tax_amount
        );
    }

    public function test_generate_invoice_for_reseller_subscription_with_reseller_borne_burden(): void
    {
        $admin = $this->actingAsAdmin();
        $tenant = $admin->tenant_id;
        $reseller = Reseller::factory()->create(['tenant_id' => $tenant]);

        $ppn = app(TaxComponentService::class)->create([
            'code' => 'PPN', 'name' => 'PPN', 'type' => 'percentage', 'rate' => 11,
            'effective_from' => now()->startOfMonth()->toDateString(),
        ]);
        app(ResellerTaxPolicyService::class)->setPolicy($reseller, $ppn, 'reseller_borne', null, now()->startOfMonth());

        $customer = Customer::factory()->create(['tenant_id' => $tenant, 'reseller_id' => $reseller->id]);
        $subscription = app(SubscriptionService::class)->create($customer, [
            'name' => 'Paket Reseller 20 Mbps',
            'monthly_amount' => 200000,
            'billing_cycle_day' => now()->day,
            'started_at' => now()->startOfMonth()->toDateString(),
        ]);

        $invoice = app(InvoiceService::class)->generateNextForSubscription($subscription);

        $this->assertEquals(22000.0, (float) $invoice->tax_total);

        $ledger = ResellerTaxLedger::where('reference_type', Invoice::class)->where('reference_id', $invoice->id)->first();
        $this->assertEquals(0.0, (float) $ledger->customer_borne_amount);
        $this->assertEquals(22000.0, (float) $ledger->reseller_borne_amount);
    }

    public function test_invoice_status_transitions_follow_the_state_machine(): void
    {
        $admin = $this->actingAsAdmin();
        $customer = Customer::factory()->create(['tenant_id' => $admin->tenant_id, 'reseller_id' => null]);
        $subscription = app(SubscriptionService::class)->create($customer, [
            'name' => 'Paket Test', 'monthly_amount' => 100000, 'billing_cycle_day' => now()->day,
            'started_at' => now()->startOfMonth()->toDateString(),
        ]);
        $invoiceService = app(InvoiceService::class);
        $invoice = $invoiceService->generateNextForSubscription($subscription);

        $this->assertEquals(InvoiceStatus::Draft, $invoice->status);

        $invoice = $invoiceService->markPending($invoice);
        $this->assertEquals(InvoiceStatus::Pending, $invoice->status);

        $invoice = $invoiceService->markOverdue($invoice);
        $this->assertEquals(InvoiceStatus::Overdue, $invoice->status);

        $invoice = $invoiceService->markPaid($invoice);
        $this->assertEquals(InvoiceStatus::Paid, $invoice->status);
        $this->assertNotNull($invoice->paid_at);

        $this->expectException(InvalidInvoiceStatusTransitionException::class);
        $invoiceService->cancel($invoice);
    }

    public function test_draft_cannot_go_directly_to_paid(): void
    {
        $admin = $this->actingAsAdmin();
        $customer = Customer::factory()->create(['tenant_id' => $admin->tenant_id, 'reseller_id' => null]);
        $subscription = app(SubscriptionService::class)->create($customer, [
            'name' => 'Paket Test', 'monthly_amount' => 100000, 'billing_cycle_day' => now()->day,
            'started_at' => now()->startOfMonth()->toDateString(),
        ]);
        $invoiceService = app(InvoiceService::class);
        $invoice = $invoiceService->generateNextForSubscription($subscription);

        $this->expectException(InvalidInvoiceStatusTransitionException::class);
        $invoiceService->markPaid($invoice);
    }

    public function test_generate_due_invoices_command_only_generates_for_subscriptions_due_in_lead_days(): void
    {
        $admin = $this->actingAsAdmin();
        $tenant = $admin->tenant_id;

        // Due in exactly 7 days — should generate.
        $dueSoon = now()->addDays(7);
        $customerA = Customer::factory()->create(['tenant_id' => $tenant, 'reseller_id' => null]);
        app(SubscriptionService::class)->create($customerA, [
            'name' => 'Due Soon', 'monthly_amount' => 100000, 'billing_cycle_day' => $dueSoon->day,
            'started_at' => now()->toDateString(),
        ]);

        // Due in 20 days — should NOT generate yet.
        $dueLater = now()->addDays(20);
        $customerB = Customer::factory()->create(['tenant_id' => $tenant, 'reseller_id' => null]);
        app(SubscriptionService::class)->create($customerB, [
            'name' => 'Due Later', 'monthly_amount' => 100000, 'billing_cycle_day' => $dueLater->day,
            'started_at' => now()->toDateString(),
        ]);

        $this->artisan('app:generate-due-invoices')->assertSuccessful();

        $this->assertDatabaseHas('invoices', ['subscription_id' => Subscription::where('name', 'Due Soon')->first()->id]);
        $this->assertDatabaseMissing('invoices', ['subscription_id' => Subscription::where('name', 'Due Later')->first()->id]);

        // Auto-issued to pending, not left as draft.
        $generated = Invoice::whereHas('subscription', fn ($q) => $q->where('name', 'Due Soon'))->first();
        $this->assertEquals(InvoiceStatus::Pending, $generated->status);
    }

    public function test_mark_overdue_invoices_command_transitions_pending_past_due_invoices(): void
    {
        $admin = $this->actingAsAdmin();
        $customer = Customer::factory()->create(['tenant_id' => $admin->tenant_id, 'reseller_id' => null]);
        $subscription = app(SubscriptionService::class)->create($customer, [
            'name' => 'Paket Overdue Test', 'monthly_amount' => 100000, 'billing_cycle_day' => now()->day,
            'started_at' => now()->startOfMonth()->toDateString(),
        ]);
        $invoiceService = app(InvoiceService::class);
        $invoice = $invoiceService->generateNextForSubscription($subscription);
        $invoice = $invoiceService->markPending($invoice);
        $invoice->update(['due_date' => now()->subDays(3)->toDateString()]);

        $this->artisan('app:mark-overdue-invoices')->assertSuccessful();

        $this->assertEquals(InvoiceStatus::Overdue, $invoice->fresh()->status);
    }

    // ---- v0.27.2: baris biaya (sewa + charges) ----

    private function makeSubscription(int $tenant, array $subOverrides = [], array $customerOverrides = [], ?int $resellerId = null): Subscription
    {
        $customer = Customer::factory()->create(array_merge([
            'tenant_id' => $tenant,
            'reseller_id' => $resellerId,
            'tax_billable' => false,
        ], $customerOverrides));

        $subscription = app(SubscriptionService::class)->create($customer, [
            'name' => 'Paket 10Mbps',
            'monthly_amount' => 100000,
            'billing_cycle_day' => 15,
            'started_at' => now()->startOfMonth()->toDateString(),
        ]);

        if (! empty($subOverrides)) {
            $subscription->update($subOverrides);
        }

        return $subscription->fresh();
    }

    private function charge(Subscription $s, SubscriptionChargeType $type, float $amount, SubscriptionChargeStatus $status): SubscriptionCharge
    {
        return SubscriptionCharge::create([
            'tenant_id' => $s->tenant_id,
            'subscription_id' => $s->id,
            'customer_id' => $s->customer_id,
            'type' => $type,
            'description' => $type->label(),
            'amount' => $amount,
            'status' => $status,
        ]);
    }

    public function test_loaned_rent_billed_every_period_and_pending_charge_billed_only_once(): void
    {
        $admin = $this->actingAsAdmin();
        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Loaned,
            'device_monthly_rent' => 25000,
        ]);
        $setup = $this->charge($sub, SubscriptionChargeType::SetupFee, 150000, SubscriptionChargeStatus::Pending);

        $svc = app(InvoiceService::class);

        // Periode 1: paket + sewa + instalasi.
        $inv1 = $svc->generateNextForSubscription($sub);
        $desc1 = $inv1->lineItems->pluck('description')->all();
        $this->assertCount(3, $inv1->lineItems);
        $this->assertContains('Paket 10Mbps', $desc1);
        $this->assertContains('Biaya Sewa Perangkat', $desc1);
        $this->assertContains('Biaya Instalasi', $desc1);
        $this->assertEquals(275000.0, (float) $inv1->subtotal);
        $this->assertEquals(275000.0, (float) $inv1->grand_total);

        $setup->refresh();
        $this->assertEquals(SubscriptionChargeStatus::Billed, $setup->status);
        $this->assertEquals($inv1->id, $setup->invoice_id);
        $this->assertNotNull($setup->billed_at);

        // Periode 2: paket + sewa, TANPA instalasi lagi.
        $inv2 = $svc->generateNextForSubscription($sub->fresh());
        $this->assertNotEquals($inv1->id, $inv2->id);
        $desc2 = $inv2->lineItems->pluck('description')->all();
        $this->assertCount(2, $inv2->lineItems);
        $this->assertContains('Biaya Sewa Perangkat', $desc2);
        $this->assertNotContains('Biaya Instalasi', $desc2);
        $this->assertEquals(125000.0, (float) $inv2->subtotal);
    }

    public function test_settled_externally_charge_is_not_in_total_but_linked_to_first_invoice(): void
    {
        $admin = $this->actingAsAdmin();
        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Loaned,
            'device_monthly_rent' => 0,
        ]);
        $settled = $this->charge($sub, SubscriptionChargeType::SetupFee, 150000, SubscriptionChargeStatus::SettledExternally);

        $svc = app(InvoiceService::class);

        $inv1 = $svc->generateNextForSubscription($sub);
        // Hanya baris paket; settled_externally tidak jadi line item.
        $this->assertCount(1, $inv1->lineItems);
        $this->assertEquals(100000.0, (float) $inv1->subtotal);
        $this->assertEquals(100000.0, (float) $inv1->grand_total);

        $settled->refresh();
        $this->assertEquals(SubscriptionChargeStatus::SettledExternally, $settled->status);
        $this->assertEquals($inv1->id, $settled->invoice_id);
        $this->assertNull($settled->billed_at);
        // Tertaut sebagai info ke invoice pertama.
        $this->assertTrue($inv1->subscriptionCharges->contains($settled->id));

        // Periode 2: tetap 1 baris, settled tidak ditarik lagi (invoice_id tetap inv1).
        $inv2 = $svc->generateNextForSubscription($sub->fresh());
        $this->assertCount(1, $inv2->lineItems);
        $this->assertEquals($inv1->id, $settled->fresh()->invoice_id);
    }

    public function test_purchased_bills_device_purchase_charge_without_rent_line(): void
    {
        $admin = $this->actingAsAdmin();
        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Purchased,
            'device_monthly_rent' => 0,
        ]);
        $this->charge($sub, SubscriptionChargeType::DevicePurchase, 350000, SubscriptionChargeStatus::Pending);

        $inv = app(InvoiceService::class)->generateNextForSubscription($sub);
        $desc = $inv->lineItems->pluck('description')->all();
        $this->assertCount(2, $inv->lineItems);
        $this->assertContains('Pembelian Perangkat', $desc);
        $this->assertNotContains('Biaya Sewa Perangkat', $desc);
        $this->assertEquals(450000.0, (float) $inv->subtotal);
    }

    public function test_tax_applies_to_full_base_including_rent_and_charges(): void
    {
        $admin = $this->actingAsAdmin();
        $ppn = app(TaxComponentService::class)->create([
            'code' => 'PPN', 'name' => 'PPN', 'type' => 'percentage', 'rate' => 11,
            'effective_from' => now()->startOfMonth()->toDateString(),
        ]);
        app(ResellerTaxPolicyService::class)->setPolicy(null, $ppn, 'customer_borne', null, now()->startOfMonth());

        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Loaned,
            'device_monthly_rent' => 25000,
        ], ['tax_billable' => true]);
        $this->charge($sub, SubscriptionChargeType::SetupFee, 150000, SubscriptionChargeStatus::Pending);

        // generateNextForSubscription → applyTax=true (default). Base 275000.
        $inv = app(InvoiceService::class)->generateNextForSubscription($sub);
        $this->assertEquals(275000.0, (float) $inv->subtotal);
        $this->assertEquals(30250.0, (float) $inv->tax_total); // 275000 * 11%
        $this->assertEquals(305250.0, (float) $inv->grand_total);
    }

    public function test_apply_tax_false_skips_tax_entirely(): void
    {
        $admin = $this->actingAsAdmin();
        app(ResellerTaxPolicyService::class)->setPolicy(
            null,
            app(TaxComponentService::class)->create([
                'code' => 'PPN', 'name' => 'PPN', 'type' => 'percentage', 'rate' => 11,
                'effective_from' => now()->startOfMonth()->toDateString(),
            ]),
            'customer_borne', null, now()->startOfMonth()
        );

        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Loaned,
            'device_monthly_rent' => 25000,
        ]);
        $this->charge($sub, SubscriptionChargeType::SetupFee, 150000, SubscriptionChargeStatus::Pending);

        [$ps, $pe, $due] = app(InvoiceService::class)->previewNextPeriod($sub);
        $inv = app(InvoiceService::class)->generateForPeriod($sub, $ps, $pe, $due, applyTax: false);

        $this->assertEquals(275000.0, (float) $inv->subtotal);
        $this->assertEquals(0.0, (float) $inv->tax_total);
        $this->assertEquals(275000.0, (float) $inv->grand_total);
        $this->assertDatabaseMissing('reseller_tax_ledger', ['reference_id' => $inv->id, 'reference_type' => Invoice::class]);
    }

    public function test_reseller_split_applies_to_base_including_extras(): void
    {
        $admin = $this->actingAsAdmin();
        $reseller = Reseller::factory()->create(['tenant_id' => $admin->tenant_id]);
        $ppn = app(TaxComponentService::class)->create([
            'code' => 'PPN', 'name' => 'PPN', 'type' => 'percentage', 'rate' => 11,
            'effective_from' => now()->startOfMonth()->toDateString(),
        ]);
        app(ResellerTaxPolicyService::class)->setPolicy($reseller, $ppn, 'split', 30, now()->startOfMonth());

        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Loaned,
            'device_monthly_rent' => 20000,
        ], ['tax_billable' => true], $reseller->id);
        $this->charge($sub, SubscriptionChargeType::SetupFee, 50000, SubscriptionChargeStatus::Pending);

        // Base = 100000 + 20000 + 50000 = 170000. PPN 11% = 18700.
        $inv = app(InvoiceService::class)->generateNextForSubscription($sub);
        $this->assertEquals(170000.0, (float) $inv->subtotal);
        $this->assertEquals(18700.0, (float) $inv->tax_total);
        $this->assertEquals(188700.0, (float) $inv->grand_total);

        $ledger = ResellerTaxLedger::where('reference_type', Invoice::class)->where('reference_id', $inv->id)->first();
        $this->assertEquals(5610.0, (float) $ledger->customer_borne_amount); // 30% of 18700
        $this->assertEquals(13090.0, (float) $ledger->reseller_borne_amount); // 70% of 18700
    }

    public function test_customer_without_fees_stays_single_line(): void
    {
        $admin = $this->actingAsAdmin();
        // default: loaned, rent 0, tanpa charges.
        $sub = $this->makeSubscription($admin->tenant_id);

        $inv = app(InvoiceService::class)->generateNextForSubscription($sub);
        $this->assertCount(1, $inv->lineItems);
        $this->assertEquals(100000.0, (float) $inv->subtotal);
        $this->assertEquals(100000.0, (float) $inv->grand_total);
    }

    public function test_include_subscription_extras_false_ignores_rent_and_charges(): void
    {
        $admin = $this->actingAsAdmin();
        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Loaned,
            'device_monthly_rent' => 25000,
        ]);
        $pending = $this->charge($sub, SubscriptionChargeType::SetupFee, 150000, SubscriptionChargeStatus::Pending);

        [$ps, $pe, $due] = app(InvoiceService::class)->previewNextPeriod($sub);
        $inv = app(InvoiceService::class)->generateForPeriod(
            $sub, $ps, $pe, $due,
            overrideAmount: 100000,
            overrideDescription: 'Perpanjangan Manual',
            applyTax: false,
            includeSubscriptionExtras: false,
        );

        $this->assertCount(1, $inv->lineItems);
        $this->assertEquals('Perpanjangan Manual', $inv->lineItems->first()->description);
        $this->assertEquals(100000.0, (float) $inv->subtotal);

        // Charge TIDAK tertagih.
        $pending->refresh();
        $this->assertEquals(SubscriptionChargeStatus::Pending, $pending->status);
        $this->assertNull($pending->invoice_id);
    }

    public function test_cancelling_invoice_unwinds_linked_charges(): void
    {
        $admin = $this->actingAsAdmin();
        $sub = $this->makeSubscription($admin->tenant_id, [
            'device_ownership' => DeviceOwnership::Loaned,
            'device_monthly_rent' => 0,
        ]);
        $pending = $this->charge($sub, SubscriptionChargeType::SetupFee, 150000, SubscriptionChargeStatus::Pending);
        $settled = $this->charge($sub, SubscriptionChargeType::DevicePurchase, 350000, SubscriptionChargeStatus::SettledExternally);

        $svc = app(InvoiceService::class);
        $inv = $svc->generateNextForSubscription($sub);

        // Terbilled + tertaut.
        $this->assertEquals(SubscriptionChargeStatus::Billed, $pending->fresh()->status);
        $this->assertEquals($inv->id, $pending->fresh()->invoice_id);
        $this->assertEquals($inv->id, $settled->fresh()->invoice_id);

        // Batalkan (Draft → Cancelled).
        $svc->cancel($inv);

        // Billed → Pending (invoice_id/billed_at null); settled → invoice_id null (status tetap).
        $pending->refresh();
        $this->assertEquals(SubscriptionChargeStatus::Pending, $pending->status);
        $this->assertNull($pending->invoice_id);
        $this->assertNull($pending->billed_at);

        $settled->refresh();
        $this->assertEquals(SubscriptionChargeStatus::SettledExternally, $settled->status);
        $this->assertNull($settled->invoice_id);
    }
}
