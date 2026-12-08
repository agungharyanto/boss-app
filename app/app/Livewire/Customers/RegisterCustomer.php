<?php

namespace App\Livewire\Customers;

use App\Models\CommissionRate;
use App\Models\Customer;
use App\Models\PppPackage;
use App\Models\Referrer;
use App\Models\ServiceRegionVillage;
use App\Services\Billing\SubscriptionFeeService;
use App\Services\RegistrationService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Validate;
use Livewire\Component;

class RegisterCustomer extends Component
{
    use AuthorizesRequests;

    public ?Referrer $linkedReferrer = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|string|max:20')]
    public string $phone_number = '';

    #[Validate('required|string')]
    public string $address = '';

    #[Validate('nullable|string|max:20')]
    public string $nik = '';

    #[Validate('nullable|numeric|between:-90,90')]
    public ?float $latitude = null;

    #[Validate('nullable|numeric|between:-180,180')]
    public ?float $longitude = null;

    /**
     * v0.9.4 — dulu input teks bebas `package`; sekarang dropdown PppPackage
     * aktif, disimpan ke customers.ppp_package_id. Kolom `customers.package`
     * lama dibiarkan NULL, tidak dipakai lagi.
     *
     * v0.26.2c — WAJIB sekarang (dulu opsional/dead — tidak pernah memicu
     * apa pun). Registrasi jadi satu pintu: paket ini yang dipakai
     * RegistrationService::register() untuk langsung membuat Subscription +
     * WorkOrder dalam transaksi yang sama, lihat register() di bawah.
     */
    public ?int $ppp_package_id = null;

    /**
     * v0.26.2c — "Janji Kunjungan" (opsional), dipindah dari form Buat
     * Langganan (v0.26.2b, TIDAK dihapus di sana — tetap dipakai untuk
     * pelanggan existing yang nambah langganan baru). Kosong = WO dispatch
     * segera (hook v0.26.2 di createFromSubscription()); diisi = menunggu
     * DispatchWorkOrders command sesuai window offset.
     */
    public ?string $scheduledVisitAt = '';

    public ?int $selectedReferrerId = null;

    /** 'recurring' / 'limited_count' — hanya relevan kalau field skema muncul (lihat schemeState()). */
    public ?string $commissionScheme = null;

    // v0.27.1 — "Biaya & Perangkat". Nilai awal dari default tenant (mount).
    public bool $taxBillable = false;

    public float $setupFee = 0;

    public string $deviceOwnership = 'loaned';

    public float $deviceMonthlyRent = 0;

    public float $devicePurchasePrice = 0;

    public bool $paidInField = false;

    // v0.10.6 — Alamat Pemasangan.
    public bool $installSameAsKtp = true;

    public string $installAddressDetail = '';

    public string $installVillage = '';

    public string $installDistrict = '';

    public string $installRegency = '';

    public function mount(SubscriptionFeeService $feeService): void
    {
        $this->authorize('register-customer');

        $this->linkedReferrer = Referrer::where('user_id', auth()->id())->first();

        if ($this->linkedReferrer) {
            $this->selectedReferrerId = $this->linkedReferrer->id;
        }

        $defaults = $feeService->defaults(auth()->user()->tenant_id);
        $this->setupFee = $defaults['setup_fee'];
        $this->deviceMonthlyRent = $defaults['device_monthly_rent'];
        $this->devicePurchasePrice = $defaults['device_purchase_price'];
    }

    public function updatedPppPackageId(): void
    {
        // Skema tergantung paket — reset saat paket berubah.
        $this->commissionScheme = null;
    }

    public function updatedSelectedReferrerId(): void
    {
        // Skema hanya relevan kalau ada referrer.
        $this->commissionScheme = null;
    }

    /**
     * @return array{referrer: ?Referrer, options: array<string, string>, show: bool}
     */
    private function schemeState(): array
    {
        $referrer = $this->linkedReferrer
            ?? ($this->selectedReferrerId ? Referrer::find($this->selectedReferrerId) : null);

        $options = [];

        if ($referrer !== null && $this->ppp_package_id !== null) {
            $rate = CommissionRate::where('ppp_package_id', $this->ppp_package_id)
                ->where('is_active', true)
                ->first();

            $options = $rate?->schemeOptions() ?? [];
        }

        return [
            'referrer' => $referrer,
            'options' => $options,
            'show' => $options !== [],
        ];
    }

    public function register(RegistrationService $service)
    {
        $this->authorize('register-customer');

        $data = $this->validate();
        $data['nik'] = $data['nik'] ?: null;

        if ($data['nik'] && Customer::nikAlreadyExists($data['nik'], auth()->user()->tenant_id)) {
            $this->addError('nik', 'NIK sudah terdaftar.');

            return;
        }

        $this->validate([
            'ppp_package_id' => [
                'required', 'integer',
                Rule::exists('ppp_packages', 'id')
                    ->where('tenant_id', auth()->user()->tenant_id)
                    ->whereNull('deleted_at'),
            ],
        ]);

        // v0.26.2c — string kosong TIDAK dianggap null oleh rule 'nullable'
        // Laravel (cuma NULL genuine yang di-skip) — dinormalisasi eksplisit
        // SEBELUM validate(), sama disiplin SubscriptionIndex::createSubscription().
        $this->scheduledVisitAt = $this->scheduledVisitAt !== '' ? $this->scheduledVisitAt : null;
        $this->validate(['scheduledVisitAt' => ['nullable', 'date', 'after:now']]);

        if ($this->linkedReferrer) {
            $this->validate(['selectedReferrerId' => 'required']);
            $referrer = $this->linkedReferrer;
        } else {
            $this->validate([
                'selectedReferrerId' => ['nullable', 'integer', Rule::exists('referrers', 'id')->where('tenant_id', auth()->user()->tenant_id)],
            ]);
            $referrer = $this->selectedReferrerId ? Referrer::find($this->selectedReferrerId) : null;
        }

        $scheme = $this->resolveScheme();

        // v0.27.1 — "Biaya & Perangkat". Angka >= 0; status perangkat
        // loaned/purchased. Divalidasi di sini; penegakan ulang + sinkron
        // subscription_charges di SubscriptionFeeService.
        $this->validate([
            'setupFee' => ['numeric', 'min:0'],
            'deviceOwnership' => ['required', Rule::in(['loaned', 'purchased'])],
            'deviceMonthlyRent' => ['numeric', 'min:0'],
            'devicePurchasePrice' => ['numeric', 'min:0'],
        ]);

        // v0.10.6 — Alamat Pemasangan: desa wajib bila BEDA dari KTP.
        if (! $this->installSameAsKtp) {
            $this->validate(['installVillage' => ['required', 'string', 'max:255']], [
                'installVillage.required' => 'Desa/kelurahan pemasangan wajib diisi bila alamat pemasangan berbeda dari KTP.',
            ]);
        }

        $customer = $service->register([
            'name' => $data['name'],
            'phone_number' => $data['phone_number'],
            'address' => $data['address'],
            'nik' => $data['nik'],
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'ppp_package_id' => $this->ppp_package_id,
        ], $referrer, $scheme, [
            'ppp_package_id' => $this->ppp_package_id,
            'scheduled_visit_at' => $this->scheduledVisitAt,
        ], [
            'tax_billable' => $this->taxBillable,
            'setup_fee' => $this->setupFee,
            'device_ownership' => $this->deviceOwnership,
            'device_monthly_rent' => $this->deviceMonthlyRent,
            'device_purchase_price' => $this->devicePurchasePrice,
            'paid_in_field' => $this->paidInField,
        ], [
            'install_same_as_ktp' => $this->installSameAsKtp,
            'install_address_detail' => $this->installAddressDetail,
            'install_village' => $this->installVillage,
            'install_district' => $this->installDistrict,
            'install_regency' => $this->installRegency,
        ]);

        session()->flash('status', "Pelanggan {$customer->name} berhasil diregistrasi.");

        return redirect()->route('web.customers.show', $customer);
    }

    /**
     * Skema hanya diteruskan kalau field-nya memang muncul (ada referrer +
     * paket + opsi valid) DAN nilai yang dipilih ada di daftar opsi. Kalau
     * tidak, null — RegistrationService/CommissionAttributionService jatuh
     * ke perilaku lama (amount NULL).
     */
    private function resolveScheme(): ?string
    {
        $state = $this->schemeState();

        if (! $state['show'] || $this->commissionScheme === null) {
            return null;
        }

        return array_key_exists($this->commissionScheme, $state['options']) ? $this->commissionScheme : null;
    }

    public function render()
    {
        $availableReferrers = $this->linkedReferrer
            ? collect()
            : Referrer::where('is_active', true)->orderBy('name')->get();

        $state = $this->schemeState();

        return view('livewire.customers.register-customer', [
            'availableReferrers' => $availableReferrers,
            'availablePackages' => PppPackage::where('is_active', true)->orderBy('name')->get(),
            'schemeOptions' => $state['options'],
            'showSchemeField' => $state['show'],
            'villageSuggestions' => $this->villageSuggestions(),
        ]);
    }

    /**
     * Saran desa: dari master Wilayah Layanan + nilai install_village yang sudah
     * pernah dipakai (tenant ini).
     *
     * @return list<string>
     */
    private function villageSuggestions(): array
    {
        $tenantId = auth()->user()->tenant_id;
        $master = ServiceRegionVillage::where('tenant_id', $tenantId)->pluck('village_name');
        $used = Customer::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->whereNotNull('install_village')->where('install_village', '!=', '')
            ->distinct()->pluck('install_village');

        return $master->merge($used)->unique()->sort()->values()->all();
    }
}
