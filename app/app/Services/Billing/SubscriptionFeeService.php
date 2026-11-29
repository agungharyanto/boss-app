<?php

namespace App\Services\Billing;

use App\Enums\DeviceOwnership;
use App\Enums\SubscriptionChargeStatus;
use App\Enums\SubscriptionChargeType;
use App\Models\CompanyProfile;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use Illuminate\Support\Facades\DB;

/**
 * v0.27.1 — SATU-SATUNYA tempat logika "Biaya & Perangkat" pelanggan
 * (BOSS-006). Livewire/Controller hanya memanggil service ini.
 *
 * Tiga sasaran tulis:
 *  - customers.tax_billable ("Tagihkan PPN", lewat subscription->customer)
 *  - subscriptions.device_ownership + device_monthly_rent
 *  - subscription_charges (biaya instalasi + pembelian perangkat, TERTUNDA —
 *    belum ditagih ke invoice sampai v0.27.2)
 *
 * Biaya default pelanggan baru per tenant disimpan di company_profiles
 * (default_setup_fee / default_device_monthly_rent /
 * default_device_purchase_price) — HANYA pengisi awal form, tidak terhubung
 * lagi setelah tersimpan di langganan.
 */
class SubscriptionFeeService
{
    /**
     * Nilai default per tenant (pengisi awal form pelanggan baru).
     *
     * @return array{setup_fee: float, device_monthly_rent: float, device_purchase_price: float}
     */
    public function defaults(int $tenantId): array
    {
        $profile = CompanyProfile::where('tenant_id', $tenantId)->first();

        return [
            'setup_fee' => (float) ($profile->default_setup_fee ?? 0),
            'device_monthly_rent' => (float) ($profile->default_device_monthly_rent ?? 0),
            'device_purchase_price' => (float) ($profile->default_device_purchase_price ?? 0),
        ];
    }

    /**
     * Simpan nilai default per tenant. Angka < 0 ditolak.
     *
     * @param  array{setup_fee?: float|string, device_monthly_rent?: float|string, device_purchase_price?: float|string}  $input
     */
    public function saveDefaults(int $tenantId, array $input, ?int $actorId): void
    {
        $setup = $this->nonNegative($input['setup_fee'] ?? 0, 'Biaya Instalasi');
        $rent = $this->nonNegative($input['device_monthly_rent'] ?? 0, 'Sewa Perangkat');
        $purchase = $this->nonNegative($input['device_purchase_price'] ?? 0, 'Harga Perangkat');

        $profile = CompanyProfile::firstOrCreate(['tenant_id' => $tenantId]);
        $profile->update([
            'default_setup_fee' => $setup,
            'default_device_monthly_rent' => $rent,
            'default_device_purchase_price' => $purchase,
            'updated_by' => $actorId,
        ]);
    }

    /**
     * Terapkan isian "Biaya & Perangkat" ke sebuah langganan + pelanggannya +
     * subscription_charges. Idempoten (aman dipanggil ulang dengan nilai
     * sama). Dibungkus transaksi; aman dipanggil NESTED di dalam transaksi
     * RegistrationService (Laravel pakai savepoint).
     *
     * @param  array{tax_billable?: bool, setup_fee?: float|string, device_ownership?: string, device_monthly_rent?: float|string, device_purchase_price?: float|string, paid_in_field?: bool}  $input
     */
    public function apply(Subscription $subscription, array $input, ?int $actorId = null): Subscription
    {
        $ownership = DeviceOwnership::tryFrom((string) ($input['device_ownership'] ?? 'loaned'))
            ?? DeviceOwnership::Loaned;

        $setupFee = $this->nonNegative($input['setup_fee'] ?? 0, 'Biaya Instalasi');
        $rent = $this->nonNegative($input['device_monthly_rent'] ?? 0, 'Sewa Perangkat');
        $purchasePrice = $this->nonNegative($input['device_purchase_price'] ?? 0, 'Harga Perangkat');
        $settled = (bool) ($input['paid_in_field'] ?? false);

        // Dibeli → sewa dipaksa 0 (keputusan terkunci 3).
        if ($ownership === DeviceOwnership::Purchased) {
            $rent = 0.0;
        }

        // Dipinjamkan → tidak ada tagihan pembelian perangkat.
        $deviceCharge = $ownership === DeviceOwnership::Purchased ? $purchasePrice : 0.0;

        return DB::transaction(function () use ($subscription, $input, $ownership, $setupFee, $rent, $deviceCharge, $settled) {
            $subscription->update([
                'device_ownership' => $ownership->value,
                'device_monthly_rent' => $rent,
            ]);

            // "Tagihkan PPN" (customers.tax_billable) hanya diubah bila
            // key-nya genuinely dikirim — API tanpa field tidak mengubah
            // default pelanggan.
            if (array_key_exists('tax_billable', $input)) {
                $customer = $subscription->customer()->withoutGlobalScopes()->first();
                if ($customer !== null) {
                    $customer->update(['tax_billable' => (bool) $input['tax_billable']]);
                }
            }

            $this->syncCharge($subscription, SubscriptionChargeType::SetupFee, $setupFee, $settled, 'Biaya Instalasi');
            $this->syncCharge($subscription, SubscriptionChargeType::DevicePurchase, $deviceCharge, $settled, 'Pembelian Perangkat');

            return $subscription->refresh();
        });
    }

    /**
     * Ringkasan untuk kartu "Biaya & Perangkat" di Detail Pelanggan.
     *
     * @return array{device_ownership: string, device_ownership_label: string, device_monthly_rent: float, tax_billable: bool, setup_fee: array{amount: float, status: string, status_label: string, invoice_id: ?int, editable: bool}, device_purchase: array{amount: float, status: string, status_label: string, invoice_id: ?int, editable: bool}}
     */
    public function summary(Subscription $subscription): array
    {
        $customer = $subscription->customer()->withoutGlobalScopes()->first();
        $setup = $this->findCharge($subscription, SubscriptionChargeType::SetupFee);
        $device = $this->findCharge($subscription, SubscriptionChargeType::DevicePurchase);
        $ownership = $subscription->device_ownership instanceof DeviceOwnership
            ? $subscription->device_ownership
            : DeviceOwnership::Loaned;

        return [
            'device_ownership' => $ownership->value,
            'device_ownership_label' => $ownership->label(),
            'device_monthly_rent' => (float) $subscription->device_monthly_rent,
            'tax_billable' => (bool) ($customer?->tax_billable ?? false),
            'setup_fee' => $this->chargeSummary($setup),
            'device_purchase' => $this->chargeSummary($device),
        ];
    }

    /**
     * Variabel S&K instalasi untuk sebuah langganan. $companyName sudah
     * di-resolve pemanggil (renderer substitusi {pernyataan...} sekali jalan
     * — tidak ada {nama_perusahaan} bersarang yang tidak tersubstitusi).
     *
     * @return array{biaya_instalasi: string, status_perangkat: string, biaya_perangkat: string, pernyataan_kepemilikan_perangkat: string}
     */
    public function termsContext(Subscription $subscription, string $companyName): array
    {
        $ownership = $subscription->device_ownership instanceof DeviceOwnership
            ? $subscription->device_ownership
            : DeviceOwnership::Loaned;

        $setup = $this->findCharge($subscription, SubscriptionChargeType::SetupFee);
        $device = $this->findCharge($subscription, SubscriptionChargeType::DevicePurchase);

        // Biaya instalasi.
        if ($setup === null || (float) $setup->amount <= 0 || $setup->status === SubscriptionChargeStatus::Cancelled) {
            $biayaInstalasi = 'Gratis';
        } else {
            $biayaInstalasi = $this->rupiah((float) $setup->amount);
            if ($setup->status === SubscriptionChargeStatus::SettledExternally) {
                $biayaInstalasi .= ' (sudah dibayar di lapangan)';
            }
        }

        // Biaya perangkat.
        if ($ownership === DeviceOwnership::Loaned) {
            $rent = (float) $subscription->device_monthly_rent;
            $biayaPerangkat = $rent <= 0
                ? 'Gratis (dipinjamkan)'
                : $this->rupiah($rent).' per bulan (sewa)';
        } else {
            if ($device === null || (float) $device->amount <= 0 || $device->status === SubscriptionChargeStatus::Cancelled) {
                $biayaPerangkat = 'Gratis';
            } else {
                $biayaPerangkat = $this->rupiah((float) $device->amount).' (pembelian)';
                if ($device->status === SubscriptionChargeStatus::SettledExternally) {
                    $biayaPerangkat .= ' (sudah dibayar di lapangan)';
                }
            }
        }

        $pernyataan = $ownership === DeviceOwnership::Purchased
            ? 'Perangkat (modem/ONT dan kabel) yang terpasang telah saya beli dan menjadi milik saya.'
            : 'Perangkat (modem/ONT dan kabel) yang terpasang adalah milik '.$companyName.' dan dipinjamkan selama saya berlangganan. Saya akan menjaganya dan tidak membongkar, memindahkan, atau memperjualbelikannya.';

        return [
            'biaya_instalasi' => $biayaInstalasi,
            'status_perangkat' => $ownership->label(),
            'biaya_perangkat' => $biayaPerangkat,
            'pernyataan_kepemilikan_perangkat' => $pernyataan,
        ];
    }

    private function syncCharge(Subscription $subscription, SubscriptionChargeType $type, float $amount, bool $settled, string $description): void
    {
        $existing = $this->findCharge($subscription, $type);

        // Baris billed hanya-baca: perubahan nominal ditolak, no-op diizinkan.
        if ($existing !== null && $existing->status === SubscriptionChargeStatus::Billed) {
            if (round((float) $existing->amount, 2) !== round($amount, 2)) {
                throw new SubscriptionFeeException(
                    "{$type->label()} sudah masuk invoice dan tidak bisa diubah."
                );
            }

            return;
        }

        if ($amount <= 0) {
            // Amount 0 → tidak dibuat baris; bila sebelumnya ada → cancelled.
            if ($existing !== null && $existing->status !== SubscriptionChargeStatus::Cancelled) {
                $existing->update([
                    'amount' => 0,
                    'status' => SubscriptionChargeStatus::Cancelled->value,
                ]);
            }

            return;
        }

        $status = $settled ? SubscriptionChargeStatus::SettledExternally : SubscriptionChargeStatus::Pending;

        if ($existing !== null) {
            $existing->update([
                'amount' => $amount,
                'description' => $description,
                'status' => $status->value,
            ]);

            return;
        }

        SubscriptionCharge::create([
            'tenant_id' => $subscription->tenant_id,
            'subscription_id' => $subscription->id,
            'customer_id' => $subscription->customer_id,
            'type' => $type->value,
            'description' => $description,
            'amount' => $amount,
            'status' => $status->value,
        ]);
    }

    private function findCharge(Subscription $subscription, SubscriptionChargeType $type): ?SubscriptionCharge
    {
        return SubscriptionCharge::withoutGlobalScopes()
            ->where('subscription_id', $subscription->id)
            ->where('type', $type->value)
            ->first();
    }

    /**
     * @return array{amount: float, status: string, status_label: string, invoice_id: ?int, editable: bool}
     */
    private function chargeSummary(?SubscriptionCharge $charge): array
    {
        if ($charge === null) {
            return [
                'amount' => 0.0,
                'status' => 'none',
                'status_label' => 'Tidak ada',
                'invoice_id' => null,
                'editable' => true,
            ];
        }

        return [
            'amount' => (float) $charge->amount,
            'status' => $charge->status->value,
            'status_label' => $charge->status->label(),
            'invoice_id' => $charge->invoice_id,
            'editable' => $charge->status->isEditable(),
        ];
    }

    private function nonNegative(float|int|string $value, string $label): float
    {
        $number = (float) $value;

        if ($number < 0) {
            throw new SubscriptionFeeException("{$label} tidak boleh negatif.");
        }

        return $number;
    }

    private function rupiah(float $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
