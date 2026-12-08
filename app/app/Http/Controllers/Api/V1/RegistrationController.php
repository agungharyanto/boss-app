<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRegistrationRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\ReferrerReferralResource;
use App\Models\Referrer;
use App\Services\Billing\SubscriptionFeeService;
use App\Services\RegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegistrationController extends Controller
{
    use ApiResponds;

    /**
     * Register a new customer, matching Livewire\Customers\RegisterCustomer's
     * referrer-attribution rule: a caller linked to a Referrer record always
     * registers under their own referrer (referred_by_referrer_id in the
     * request body is ignored), everyone else may optionally attribute the
     * referral to any referrer in their tenant via referred_by_referrer_id.
     */
    public function store(StoreRegistrationRequest $request, RegistrationService $service, SubscriptionFeeService $feeService): JsonResponse
    {
        $data = $request->validated();

        $linkedReferrer = Referrer::where('user_id', $request->user()->id)->first();
        $referrer = $linkedReferrer ?? (isset($data['referred_by_referrer_id']) ? Referrer::find($data['referred_by_referrer_id']) : null);
        unset($data['referred_by_referrer_id']);

        // v0.9.4 — scheme diteruskan terpisah; CommissionAttributionService
        // yang memutuskan apakah amount bisa di-resolve (kalau tidak, amount
        // NULL — backward compatible).
        $scheme = $data['scheme'] ?? null;
        unset($data['scheme']);

        // v0.27.1 — isian "Biaya & Perangkat" (opsional). Pisahkan dari $data
        // supaya tidak ikut ke Customer::create.
        $feeKeys = ['tax_billable', 'setup_fee', 'device_ownership', 'device_monthly_rent', 'device_purchase_price', 'paid_in_field'];
        $feeInput = [];
        foreach ($feeKeys as $key) {
            if (array_key_exists($key, $data)) {
                $feeInput[$key] = $data[$key];
            }
            unset($data[$key]);
        }

        // Biaya per LANGGANAN → hanya relevan kalau paket dikirim (registrasi
        // satu-pintu, paritas dengan form Livewire). Nilai tak dikirim diisi
        // default tenant. Tanpa paket → perilaku lama (pelanggan saja, tanpa
        // langganan/biaya).
        $subscription = null;
        $fees = null;
        if (! empty($data['ppp_package_id'])) {
            $subscription = [
                'ppp_package_id' => (int) $data['ppp_package_id'],
                'scheduled_visit_at' => null,
            ];
            $defaults = $feeService->defaults($request->user()->tenant_id);
            $fees = [
                'tax_billable' => (bool) ($feeInput['tax_billable'] ?? false),
                'setup_fee' => $feeInput['setup_fee'] ?? $defaults['setup_fee'],
                'device_ownership' => $feeInput['device_ownership'] ?? 'loaned',
                'device_monthly_rent' => $feeInput['device_monthly_rent'] ?? $defaults['device_monthly_rent'],
                'device_purchase_price' => $feeInput['device_purchase_price'] ?? $defaults['device_purchase_price'],
                'paid_in_field' => (bool) ($feeInput['paid_in_field'] ?? false),
            ];
        }

        // v0.10.6 — Alamat Pemasangan (opsional, kompatibel mundur). Dipisah
        // dari $data; bila tak dikirim → null (RegistrationService default
        // same_as_ktp=true, desa dari parse alamat KTP).
        $installKeys = ['install_same_as_ktp', 'install_address_detail', 'install_village', 'install_district', 'install_regency'];
        $installInput = [];
        foreach ($installKeys as $key) {
            if (array_key_exists($key, $data)) {
                $installInput[$key] = $data[$key];
            }
            unset($data[$key]);
        }
        $installAddress = $installInput === [] ? null : $installInput;

        $customer = $service->register($data, $referrer, $scheme, $subscription, $fees, $installAddress);

        return $this->success(new CustomerResource($customer), 'Registrasi berhasil', [], 201);
    }

    /**
     * The acting user's own referred customers with their commission_ledger
     * status — the closest existing equivalent to "referral status" in this
     * codebase. There is no referral-code concept to look up here: referrers
     * are linked to a user 1:1 (Referrer::user_id), not by a generated code.
     */
    public function referrals(Request $request): JsonResponse
    {
        $this->authorize('register-customer');

        $referrer = Referrer::where('user_id', $request->user()->id)->firstOrFail();

        $referrals = $referrer->referrals()->with('commissionLedgerEntries')->latest()->get();

        return $this->success(ReferrerReferralResource::collection($referrals), 'Daftar referral Anda');
    }
}
