<?php

namespace Tests\Feature\Billing;

use App\Enums\DeviceOwnership;
use App\Enums\SubscriptionChargeStatus;
use App\Enums\SubscriptionChargeType;
use App\Models\Customer;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\Tenant;
use App\Services\Billing\SubscriptionFeeException;
use App\Services\Billing\SubscriptionFeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionFeeServiceTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(): Subscription
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'tax_billable' => false]);

        return Subscription::factory()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
        ]);
    }

    private function service(): SubscriptionFeeService
    {
        return app(SubscriptionFeeService::class);
    }

    private function charge(Subscription $sub, SubscriptionChargeType $type): ?SubscriptionCharge
    {
        return SubscriptionCharge::withoutGlobalScopes()
            ->where('subscription_id', $sub->id)
            ->where('type', $type->value)
            ->first();
    }

    public function test_loaned_with_zero_rent_stores_ownership_and_no_device_charge(): void
    {
        $sub = $this->subscription();

        $this->service()->apply($sub, [
            'tax_billable' => true,
            'setup_fee' => 150000,
            'device_ownership' => 'loaned',
            'device_monthly_rent' => 0,
            'device_purchase_price' => 350000,
        ]);

        $sub->refresh();
        $this->assertSame(DeviceOwnership::Loaned, $sub->device_ownership);
        $this->assertSame('0.00', $sub->device_monthly_rent);
        $this->assertTrue((bool) $sub->customer()->withoutGlobalScopes()->first()->tax_billable);

        $setup = $this->charge($sub, SubscriptionChargeType::SetupFee);
        $this->assertNotNull($setup);
        $this->assertSame(SubscriptionChargeStatus::Pending, $setup->status);
        $this->assertSame('150000.00', $setup->amount);

        // Dipinjamkan → tidak ada tagihan pembelian perangkat.
        $this->assertNull($this->charge($sub, SubscriptionChargeType::DevicePurchase));
    }

    public function test_loaned_with_positive_rent_is_stored(): void
    {
        $sub = $this->subscription();

        $this->service()->apply($sub, [
            'device_ownership' => 'loaned',
            'device_monthly_rent' => 25000,
        ]);

        $this->assertSame('25000.00', $sub->refresh()->device_monthly_rent);
    }

    public function test_purchased_forces_rent_zero_and_creates_device_charge(): void
    {
        $sub = $this->subscription();

        $this->service()->apply($sub, [
            'device_ownership' => 'purchased',
            'device_monthly_rent' => 25000, // harus dipaksa 0
            'device_purchase_price' => 350000,
        ]);

        $sub->refresh();
        $this->assertSame(DeviceOwnership::Purchased, $sub->device_ownership);
        $this->assertSame('0.00', $sub->device_monthly_rent);

        $device = $this->charge($sub, SubscriptionChargeType::DevicePurchase);
        $this->assertNotNull($device);
        $this->assertSame('350000.00', $device->amount);
        $this->assertSame(SubscriptionChargeStatus::Pending, $device->status);
    }

    public function test_zero_setup_fee_creates_no_charge(): void
    {
        $sub = $this->subscription();

        $this->service()->apply($sub, [
            'setup_fee' => 0,
            'device_ownership' => 'loaned',
        ]);

        $this->assertNull($this->charge($sub, SubscriptionChargeType::SetupFee));
    }

    public function test_paid_in_field_marks_charges_settled_externally(): void
    {
        $sub = $this->subscription();

        $this->service()->apply($sub, [
            'setup_fee' => 150000,
            'device_ownership' => 'purchased',
            'device_purchase_price' => 350000,
            'paid_in_field' => true,
        ]);

        $this->assertSame(SubscriptionChargeStatus::SettledExternally, $this->charge($sub, SubscriptionChargeType::SetupFee)->status);
        $this->assertSame(SubscriptionChargeStatus::SettledExternally, $this->charge($sub, SubscriptionChargeType::DevicePurchase)->status);
    }

    public function test_switching_purchased_to_loaned_cancels_device_charge(): void
    {
        $sub = $this->subscription();
        $svc = $this->service();

        $svc->apply($sub, ['device_ownership' => 'purchased', 'device_purchase_price' => 350000]);
        $this->assertSame(SubscriptionChargeStatus::Pending, $this->charge($sub, SubscriptionChargeType::DevicePurchase)->status);

        $svc->apply($sub->refresh(), ['device_ownership' => 'loaned', 'device_monthly_rent' => 25000]);

        $device = $this->charge($sub, SubscriptionChargeType::DevicePurchase);
        $this->assertSame(SubscriptionChargeStatus::Cancelled, $device->status);
        $this->assertSame('0.00', $device->amount);
        $this->assertSame('25000.00', $sub->refresh()->device_monthly_rent);
    }

    public function test_zero_amount_cancels_an_existing_charge(): void
    {
        $sub = $this->subscription();
        $svc = $this->service();

        $svc->apply($sub, ['setup_fee' => 150000, 'device_ownership' => 'loaned']);
        $this->assertSame(SubscriptionChargeStatus::Pending, $this->charge($sub, SubscriptionChargeType::SetupFee)->status);

        $svc->apply($sub->refresh(), ['setup_fee' => 0, 'device_ownership' => 'loaned']);
        $this->assertSame(SubscriptionChargeStatus::Cancelled, $this->charge($sub, SubscriptionChargeType::SetupFee)->status);
    }

    public function test_editing_a_billed_charge_is_rejected(): void
    {
        $sub = $this->subscription();

        // Simulasikan baris yang sudah masuk invoice (v0.27.2) — read-only.
        SubscriptionCharge::create([
            'tenant_id' => $sub->tenant_id,
            'subscription_id' => $sub->id,
            'customer_id' => $sub->customer_id,
            'type' => SubscriptionChargeType::SetupFee->value,
            'description' => 'Biaya Instalasi',
            'amount' => 150000,
            'status' => SubscriptionChargeStatus::Billed->value,
            'invoice_id' => null,
            'billed_at' => now(),
        ]);

        $this->expectException(SubscriptionFeeException::class);

        $this->service()->apply($sub, [
            'setup_fee' => 99000, // berbeda dari nilai billed → ditolak
            'device_ownership' => 'loaned',
        ]);
    }

    public function test_no_op_on_a_billed_charge_is_allowed(): void
    {
        $sub = $this->subscription();

        SubscriptionCharge::create([
            'tenant_id' => $sub->tenant_id,
            'subscription_id' => $sub->id,
            'customer_id' => $sub->customer_id,
            'type' => SubscriptionChargeType::SetupFee->value,
            'amount' => 150000,
            'status' => SubscriptionChargeStatus::Billed->value,
            'billed_at' => now(),
        ]);

        // Nilai sama dengan yang billed → tidak melempar, baris tetap billed.
        $this->service()->apply($sub, ['setup_fee' => 150000, 'device_ownership' => 'loaned']);

        $this->assertSame(SubscriptionChargeStatus::Billed, $this->charge($sub, SubscriptionChargeType::SetupFee)->status);
    }

    public function test_negative_amount_is_rejected(): void
    {
        $sub = $this->subscription();

        $this->expectException(SubscriptionFeeException::class);
        $this->service()->apply($sub, ['setup_fee' => -1, 'device_ownership' => 'loaned']);
    }

    public function test_terms_context_loaned_free(): void
    {
        $sub = $this->subscription();
        $this->service()->apply($sub, ['setup_fee' => 0, 'device_ownership' => 'loaned', 'device_monthly_rent' => 0]);

        $ctx = $this->service()->termsContext($sub->refresh(), 'PT Uji');
        $this->assertSame('Gratis', $ctx['biaya_instalasi']);
        $this->assertSame('Dipinjamkan', $ctx['status_perangkat']);
        // v0.27.2 (keputusan 8) — loaned sewa 0 → "Gratis" (bukan "Gratis (dipinjamkan)").
        $this->assertSame('Gratis', $ctx['biaya_perangkat']);
        $this->assertStringContainsString('milik PT Uji dan dipinjamkan', $ctx['pernyataan_kepemilikan_perangkat']);
    }

    public function test_terms_context_purchased_settled(): void
    {
        $sub = $this->subscription();
        $this->service()->apply($sub, [
            'setup_fee' => 150000,
            'device_ownership' => 'purchased',
            'device_purchase_price' => 350000,
            'paid_in_field' => true,
        ]);

        $ctx = $this->service()->termsContext($sub->refresh(), 'PT Uji');
        $this->assertSame('Rp 150.000 (sudah dibayar di lapangan)', $ctx['biaya_instalasi']);
        $this->assertSame('Dibeli', $ctx['status_perangkat']);
        $this->assertStringContainsString('Rp 350.000 (pembelian)', $ctx['biaya_perangkat']);
        $this->assertStringContainsString('(sudah dibayar di lapangan)', $ctx['biaya_perangkat']);
        $this->assertStringContainsString('telah saya beli dan menjadi milik saya', $ctx['pernyataan_kepemilikan_perangkat']);
    }

    public function test_save_defaults_persists_and_rejects_negative(): void
    {
        $tenant = Tenant::factory()->create();
        $svc = $this->service();

        $svc->saveDefaults($tenant->id, [
            'setup_fee' => 150000,
            'device_monthly_rent' => 25000,
            'device_purchase_price' => 350000,
        ], null);

        $defaults = $svc->defaults($tenant->id);
        $this->assertSame(150000.0, $defaults['setup_fee']);
        $this->assertSame(25000.0, $defaults['device_monthly_rent']);
        $this->assertSame(350000.0, $defaults['device_purchase_price']);

        $this->expectException(SubscriptionFeeException::class);
        $svc->saveDefaults($tenant->id, ['setup_fee' => -5], null);
    }
}
