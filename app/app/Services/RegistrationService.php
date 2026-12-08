<?php

namespace App\Services;

use App\Enums\CustomerStatus;
use App\Enums\RegistrationChannel;
use App\Enums\RegistrationStatus;
use App\Models\Customer;
use App\Models\CustomerAutoSendDeferral;
use App\Models\PppPackage;
use App\Models\Referrer;
use App\Services\Billing\SubscriptionFeeService;
use App\Services\Installation\WorkOrderService;
use App\Services\Network\Outage\CustomerInstallAddressService;
use Illuminate\Support\Facades\DB;

class RegistrationService
{
    public function __construct(
        private readonly CommissionAttributionService $commissionAttribution,
        private readonly SubscriptionService $subscriptionService,
        private readonly WorkOrderService $workOrderService,
        private readonly SubscriptionFeeService $subscriptionFees,
        private readonly CustomerInstallAddressService $installAddress,
    ) {}

    /**
     * Registers a new customer, optionally attributed to a referring referrer.
     *
     * When $registeredBy is given, the customer's registration_channel matches
     * that referrer's own type (sales/teknisi/freelance), and a pending
     * commission_ledger row is created for them. With no referrer (an admin
     * registering with no referral picked), registration_channel falls back
     * to 'admin' and no commission_ledger row is created at all.
     *
     * v0.9.4 — $scheme (nullable 'recurring'/'limited_count'): kalau diisi
     * DAN customer.ppp_package_id punya CommissionRate aktif dengan amount
     * untuk skema itu, commission_ledger.scheme + amount ikut terisi. Kalau
     * $scheme null (admin skip pilihan skema), ledger tetap dibuat Pending
     * dengan scheme+amount NULL — persis perilaku lama, tidak maksa.
     *
     * v0.26.2c — $subscription (nullable): kalau diisi, registrasi jadi
     * SATU PINTU — Customer + Subscription + WorkOrder dibuat dalam SATU
     * transaksi DB (keputusan Agung, "Registrasi Pelanggan Jadi Satu
     * Pintu"; menggantikan v0.26.2b yang menaruh Janji Kunjungan di form
     * Buat Langganan terpisah). Shape:
     * `['ppp_package_id' => int, 'scheduled_visit_at' => ?string]`.
     * `SubscriptionService::create()` dipanggil lewat jalur "direct-retail"
     * (name/monthly_amount dari PppPackage->name/->sell_price — BUKAN
     * reseller_package_pricing_id, tabel berbeda, lihat investigasi v0.26.2c)
     * — billing_cycle_day di-default ke tanggal hari registrasi
     * (`min(now()->day, 28)`, clamp supaya aman untuk bulan pendek),
     * keputusan eksplisit Agung karena `ppp_packages` tidak punya kolom
     * siklus tagihan apa pun. `WorkOrderService::createFromSubscription()`
     * dipanggil DI DALAM transaksi yang sama (nested — Laravel otomatis
     * pakai savepoint) dengan `scheduled_visit_at` sebagai `$scheduledAt`
     * — null berarti WO dispatch SEGERA (hook v0.26.2 yang sudah ada di
     * `createFromSubscription()` sendiri, tidak diduplikasi di sini). Kalau
     * `$subscription` null (dipertahankan untuk caller lama yang belum
     * migrasi ke alur satu-pintu), perilaku PERSIS seperti sebelumnya —
     * tidak ada Subscription/WorkOrder yang dibuat.
     *
     * v0.27.1 — $fees (nullable): isian "Biaya & Perangkat" (tax_billable,
     * setup_fee, device_ownership, device_monthly_rent, device_purchase_price,
     * paid_in_field). HANYA diterapkan bila $subscription juga dibuat (biaya
     * per LANGGANAN). Diterapkan DI DALAM transaksi yang sama lewat
     * SubscriptionFeeService — registrasi yang ter-rollback tidak meninggalkan
     * subscription_charges. $fees null → perilaku lama (tanpa biaya).
     *
     * @param  array{name: string, address: string, phone_number: string, nik?: ?string, latitude?: ?float, longitude?: ?float, package?: ?string, ppp_package_id?: ?int}  $data
     * @param  ?array{ppp_package_id: int, scheduled_visit_at: ?string}  $subscription
     * @param  ?array<string, mixed>  $fees
     */
    public function register(array $data, ?Referrer $registeredBy = null, ?string $scheme = null, ?array $subscription = null, ?array $fees = null, ?array $installAddress = null): Customer
    {
        // v0.10.6 — field install_* bukan kolom create langsung; diterapkan
        // lewat CustomerInstallAddressService setelah customer dibuat.
        // ktp_village_code TETAP di $data (kolom customers langsung).
        unset($data['install_same_as_ktp'], $data['install_address_detail'], $data['install_village_code']);

        $customer = DB::transaction(function () use ($data, $registeredBy, $scheme, $subscription, $fees, $installAddress) {
            $customer = Customer::create([
                ...$data,
                'status' => CustomerStatus::Prospek,
                'registration_status' => RegistrationStatus::Registered,
                'registration_channel' => $registeredBy
                    ? RegistrationChannel::from($registeredBy->type->value)
                    : RegistrationChannel::Admin,
                'referred_by_referrer_id' => $registeredBy?->id,
            ]);

            // v0.10.6 — alamat pemasangan. Diisi dari section form/API bila ada;
            // bila tidak, default same_as_ktp=true (desa dari parse alamat KTP),
            // needs_review=false (registrasi baru = sudah dikonfirmasi admin).
            $this->installAddress->applyFromInput($customer, $installAddress ?? ['install_same_as_ktp' => true]);

            if ($registeredBy !== null) {
                $this->commissionAttribution->createPendingLedger($customer, $registeredBy, $scheme);
            }

            if ($subscription !== null) {
                $package = PppPackage::findOrFail($subscription['ppp_package_id']);

                $newSubscription = $this->subscriptionService->create($customer, [
                    'name' => $package->name,
                    'monthly_amount' => $package->sell_price,
                    'billing_cycle_day' => min(now()->day, 28),
                ]);

                $this->workOrderService->createFromSubscription($newSubscription, $subscription['scheduled_visit_at'] ?? null);

                if ($fees !== null) {
                    $this->subscriptionFees->apply($newSubscription, $fees, auth()->id());
                }
            }

            return $customer;
        });

        // v0.28.3 (T3, B4) — TIDAK lagi dispatch WA customer_registered
        // langsung. Registrasi bisa terjadi kapan saja (termasuk di luar
        // jendela jam), jadi notifikasi SELALU ditunda lewat SATU deferral
        // 'pending' per pelanggan; CustomerAutoSendOrchestrator mengonsumsinya
        // PALING AKHIR tiap tick (prioritas terendah K13), mengevaluasi gerbang
        // penuh (jendela/plafon/sesi/pemutus/Mode Uji/opt-out/saklar), dan
        // meng-expired-kan bila menunggu > 48 jam. Dibuat TANPA syarat (bahkan
        // saat saklar notifikasi OFF) — orkestrator yang membatalkannya
        // (gerbang → SkippedAutoNotifyOff) sehingga "langsung selesai" tanpa
        // baris keputusan, bukan menggantung.
        //
        // Di LUAR transaksi di atas: registrasi yang ter-rollback tidak
        // meninggalkan deferral. Alur ini tak pernah mengisi
        // customer.reseller_id (diterima apa adanya — lihat docs/ROADMAP.md),
        // jadi session_key selalu "direct".
        CustomerAutoSendDeferral::query()->firstOrCreate(
            ['customer_id' => $customer->id, 'status' => CustomerAutoSendDeferral::STATUS_PENDING],
            ['tenant_id' => $customer->tenant_id],
        );

        return $customer;
    }
}
