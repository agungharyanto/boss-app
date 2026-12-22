<?php

namespace App\Livewire\Customers;

use App\Actions\Customers\CreateCustomerContactAction;
use App\Actions\Customers\UpdateCustomerAction;
use App\Actions\Customers\UpdateCustomerContactAction;
use App\Actions\Customers\UpdateCustomerStatusAction;
use App\Enums\ContactAccessLevel;
use App\Enums\CustomerStatus;
use App\Enums\WhatsappEventType;
use App\Exceptions\CustomerOptOutException;
use App\Exceptions\InvoicePdfSendException;
use App\Models\CommissionRate;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerFamilyNumber;
use App\Models\Invoice;
use App\Models\PppPackage;
use App\Models\Referrer;
use App\Models\Subscription;
use App\Models\WhatsappIncomingMessage;
use App\Models\WhatsappMessageLog;
use App\Services\Billing\InvoicePdfSendService;
use App\Services\Billing\SubscriptionFeeException;
use App\Services\Billing\SubscriptionFeeService;
use App\Services\CommissionAttributionService;
use App\Services\Customer\CustomerFamilyNumberService;
use App\Services\Customers\CustomerNotificationOptOutService;
use App\Services\Network\CpeBindingService;
use App\Services\Network\Outage\CustomerInstallAddressService;
use App\Services\Network\Outage\CustomerRegionResolver;
use App\Services\Network\Outage\RegionLookupService;
use App\Services\Network\RadiusCredentialService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Throwable;

class CustomerShow extends Component
{
    use AuthorizesRequests;

    public Customer $customer;

    // v0.29.3 — input nomor keluarga baru (panel "Nomor Keluarga").
    public string $newFamilyNumber = '';

    // v0.13.5.3 — kirim PDF invoice via WhatsApp (modal konfirmasi, pola sama
    // dengan InvoiceIndex — property/method identik agar partial modal reuse).
    public ?int $sendPdfInvoiceId = null;

    /** @var array<string, mixed> */
    public array $sendPdfPreview = [];

    public ?string $sendPdfError = null;

    // v0.13.5.5 (T3) — kirim kuitansi via WhatsApp (modal, pola sama sendPdf).
    public ?int $sendReceiptInvoiceId = null;

    /** @var array<string, mixed> */
    public array $sendReceiptPreview = [];

    public ?string $sendReceiptError = null;

    // v0.28.1 (T1) — opt-out notifikasi otomatis: modal konfirmasi + alasan.
    public bool $showOptOutModal = false;

    public string $optOutReason = '';

    public bool $editingProfile = false;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|string')]
    public string $address = '';

    #[Validate('required|string|max:20')]
    public string $phone_number = '';

    /**
     * v0.9.12 — checklist "PPN ditagihkan ke pelanggan". true = harga paket
     * dianggap DPP, PPN dihitung di atasnya saat Invoice Perpanjang dibuat
     * (tax engine v0.3.3). false (default) = PPN 0, tapi cetakan invoice
     * tetap menampilkan baris "PPN (0%)".
     */
    #[Validate('boolean')]
    public bool $tax_billable = false;

    // v0.10.6 (revisi) — Alamat (kode kelurahan resmi).
    public bool $editingInstall = false;

    public ?string $ktpVillageCode = null;

    public bool $installSameAsKtp = true;

    public string $installAddressDetail = '';

    public ?string $installVillageCode = null;

    public string $selectedStatus = '';

    public bool $showContactForm = false;

    public ?int $editingContactId = null;

    #[Validate('required|string|max:255')]
    public string $contactName = '';

    #[Validate('required|string|max:20')]
    public string $contactPhone = '';

    #[Validate('nullable|string|max:255')]
    public string $contactRelationship = '';

    #[Validate('required|string')]
    public string $contactAccessLevel = '';

    public bool $contactCanViewBilling = false;

    public bool $contactCanRequestServiceChange = false;

    public bool $contactCanReceiveNotifications = true;

    public bool $contactIsAuthorized = false;

    public bool $showAddDeviceForm = false;

    #[Validate('required|string|max:255')]
    public string $newDeviceSerial = '';

    // v0.9.4 — panel "Paket & Referral" (inline edit, pola sama dengan
    // editingProfile/updateProfile). HANYA untuk link komisi — TIDAK
    // menyentuh subscriptions/billing.
    public bool $editingCommission = false;

    public ?int $editPppPackageId = null;

    public ?int $editReferrerId = null;

    public ?string $editCommissionScheme = null;

    // v0.27.1 — kartu "Biaya & Perangkat" (inline edit per LANGGANAN, pola
    // sama editingProfile/editingCommission). Izin sama dengan edit
    // "Paket & Referral" (authorize update customer).
    public bool $editingFees = false;

    public bool $feeTaxBillable = false;

    public float $feeSetupFee = 0;

    public string $feeDeviceOwnership = 'loaned';

    public float $feeDeviceMonthlyRent = 0;

    public float $feeDevicePurchasePrice = 0;

    public bool $feePaidInField = false;

    public function mount(Customer $customer): void
    {
        $this->authorize('view', $customer);

        $this->customer = $customer;
        $this->syncProfileFields();
        $this->syncCommissionFields();
    }

    private function syncProfileFields(): void
    {
        $this->name = $this->customer->name;
        $this->address = $this->customer->address;
        $this->phone_number = $this->customer->phone_number;
        $this->tax_billable = (bool) $this->customer->tax_billable;
    }

    private function syncCommissionFields(): void
    {
        $this->editPppPackageId = $this->customer->ppp_package_id;
        $this->editReferrerId = $this->customer->referred_by_referrer_id;
        $this->editCommissionScheme = null;
    }

    /**
     * v0.27.1 — langganan yang dikelola biayanya di Detail Pelanggan:
     * utamakan yang Active, jatuh ke terbaru. Null = pelanggan belum punya
     * langganan (mis. jalur customer-only lama) → kartu tampil read-only
     * "belum ada langganan".
     */
    private function feeSubscription(): ?Subscription
    {
        return $this->customer->subscriptions()
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();
    }

    public function startEditingFees(SubscriptionFeeService $service): void
    {
        $this->authorize('update', $this->customer);

        $subscription = $this->feeSubscription();
        if ($subscription === null) {
            return;
        }

        $summary = $service->summary($subscription);
        $this->feeTaxBillable = $summary['tax_billable'];
        $this->feeSetupFee = $summary['setup_fee']['amount'];
        $this->feeDeviceOwnership = $summary['device_ownership'];
        $this->feeDeviceMonthlyRent = $summary['device_monthly_rent'];
        $this->feeDevicePurchasePrice = $summary['device_purchase']['amount'];
        $this->feePaidInField = false;
        $this->editingFees = true;
    }

    public function cancelEditingFees(): void
    {
        $this->editingFees = false;
        $this->resetErrorBag(['feeSetupFee', 'feeDeviceOwnership', 'feeDeviceMonthlyRent', 'feeDevicePurchasePrice']);
    }

    public function updateFees(SubscriptionFeeService $service): void
    {
        $this->authorize('update', $this->customer);

        $subscription = $this->feeSubscription();
        if ($subscription === null) {
            $this->addError('feeSetupFee', 'Pelanggan ini belum punya langganan.');

            return;
        }

        $this->validate([
            'feeSetupFee' => ['numeric', 'min:0'],
            'feeDeviceOwnership' => ['required', Rule::in(['loaned', 'purchased'])],
            'feeDeviceMonthlyRent' => ['numeric', 'min:0'],
            'feeDevicePurchasePrice' => ['numeric', 'min:0'],
        ]);

        try {
            $service->apply($subscription, [
                'tax_billable' => $this->feeTaxBillable,
                'setup_fee' => $this->feeSetupFee,
                'device_ownership' => $this->feeDeviceOwnership,
                'device_monthly_rent' => $this->feeDeviceMonthlyRent,
                'device_purchase_price' => $this->feeDevicePurchasePrice,
                'paid_in_field' => $this->feePaidInField,
            ], auth()->id());
        } catch (SubscriptionFeeException $e) {
            $this->addError('feeSetupFee', $e->getMessage());

            return;
        }

        $this->customer->refresh();
        $this->editingFees = false;
        session()->flash('status', 'Biaya & Perangkat diperbarui.');
    }

    public function startEditingCommission(): void
    {
        $this->authorize('update', $this->customer);
        $this->syncCommissionFields();
        $this->editingCommission = true;
    }

    public function cancelEditingCommission(): void
    {
        $this->editingCommission = false;
        $this->syncCommissionFields();
        $this->resetErrorBag(['editPppPackageId', 'editReferrerId', 'editCommissionScheme']);
    }

    public function updatedEditPppPackageId(): void
    {
        $this->editCommissionScheme = null;
    }

    public function updatedEditReferrerId(): void
    {
        $this->editCommissionScheme = null;
    }

    /**
     * @return array{options: array<string, string>, show: bool}
     */
    private function commissionSchemeState(): array
    {
        $options = [];

        // Skema hanya relevan untuk atribusi BARU (null -> set). Kalau
        // referrer sudah terkunci, tidak ada ledger yang dibuat, jadi field
        // skema tidak perlu muncul.
        $referrerSelected = ! $this->referrerLocked() && $this->editReferrerId !== null;

        if ($referrerSelected && $this->editPppPackageId !== null) {
            $rate = CommissionRate::where('ppp_package_id', $this->editPppPackageId)
                ->where('is_active', true)
                ->first();

            $options = $rate?->schemeOptions() ?? [];
        }

        return ['options' => $options, 'show' => $options !== []];
    }

    public function referrerLocked(): bool
    {
        // Opsi (c) — field Referrer terkunci setelah terisi: hanya boleh
        // null -> set. Mengganti / menghapus referrer yang sudah ada bukan
        // aksi inline biasa (mengubah jejak atribusi/komisi) — kalau perlu
        // koreksi, itu jalur admin tersendiri, belum dibangun. Sejalan
        // dengan prinsip "append-only, koreksi lewat entri baru" (CLAUDE.md
        // v0.9.2 portal referrer).
        //
        // v0.22.7 — JUGA terkunci kalau referral_locked (staff-Referrer
        // yang mereferensikan pelanggan ini sudah dihapus, lihat
        // StaffService::lockCustomerReferralsForDeletedStaff()) — walau
        // referred_by_referrer_id sendiri sudah NULL lagi di titik itu,
        // referral tetap tidak boleh dipindahtangankan ke referrer lain.
        return $this->customer->referred_by_referrer_id !== null
            || $this->customer->referral_locked;
    }

    /**
     * Aturan atribusi (v0.9.4):
     *  - referrer null -> terisi  : buat 1 baris commission_ledger Pending
     *    baru (logic sama dg registrasi), scheme+amount kalau skema dipilih.
     *  - referrer SUDAH terisi     : field-nya terkunci (lihat
     *    referrerLocked()) — perubahan editReferrerId diabaikan total di
     *    server, hanya editPppPackageId yang boleh berubah. Tidak ada
     *    commission_ledger yang dibuat/diubah/di-void.
     */
    public function updateCommissionAttribution(CommissionAttributionService $service): void
    {
        $this->authorize('update', $this->customer);

        $tenantId = auth()->user()->tenant_id;

        // v0.22.7 — field Referrer SECARA VISUAL sudah disabled (lihat
        // referrerLocked(), yang sekarang juga memeriksa referral_locked),
        // tapi payload Livewire bisa dimanipulasi langsung — tolak eksplisit
        // dengan pesan jelas di sini, BUKAN diam-diam diabaikan seperti
        // kasus referred_by_referrer_id sudah terisi biasa (append-only
        // v0.9.2), supaya siapa pun yang mencoba tetap tahu KENAPA gagal.
        if ($this->customer->referral_locked && $this->editReferrerId !== null) {
            $this->addError(
                'editReferrerId',
                __('Pelanggan ini pernah menjadi referral :name yang sudah resign — referral tidak bisa dipindahtangankan.', [
                    'name' => $this->customer->locked_former_referrer_name,
                ]),
            );

            return;
        }

        $hadReferrer = $this->customer->referred_by_referrer_id !== null;

        $rules = [
            'editPppPackageId' => [
                'nullable', 'integer',
                Rule::exists('ppp_packages', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
        ];

        // Referrer hanya divalidasi/dipakai kalau belum terkunci.
        if (! $hadReferrer) {
            $rules['editReferrerId'] = [
                'nullable', 'integer',
                Rule::exists('referrers', 'id')->where('tenant_id', $tenantId),
            ];
        }

        $this->validate($rules);

        // Terkunci: nilai lama dipertahankan, apa pun yang dikirim client.
        $newReferrerId = $hadReferrer
            ? $this->customer->referred_by_referrer_id
            : $this->editReferrerId;

        $scheme = $this->resolveEditScheme();

        DB::transaction(function () use ($service, $hadReferrer, $newReferrerId, $scheme) {
            $this->customer->update([
                'ppp_package_id' => $this->editPppPackageId,
                'referred_by_referrer_id' => $newReferrerId,
            ]);

            if (! $hadReferrer && $newReferrerId !== null) {
                $referrer = Referrer::findOrFail($newReferrerId);
                $service->createPendingLedger($this->customer, $referrer, $scheme);
            }
        });

        $this->customer = $this->customer->refresh();
        $this->editingCommission = false;
        $this->syncCommissionFields();
    }

    private function resolveEditScheme(): ?string
    {
        $state = $this->commissionSchemeState();

        if (! $state['show'] || $this->editCommissionScheme === null) {
            return null;
        }

        return array_key_exists($this->editCommissionScheme, $state['options']) ? $this->editCommissionScheme : null;
    }

    public function startEditingProfile(): void
    {
        $this->authorize('update', $this->customer);
        $this->editingProfile = true;
    }

    /**
     * v0.29.3 — tambah nomor keluarga (maks 3, unik global, normalisasi 62...).
     * Identifikasi bot: pesan dari nomor keluarga → menu pelanggan.
     */
    public function addFamilyNumber(CustomerFamilyNumberService $family): void
    {
        $this->authorize('update', $this->customer);

        try {
            $family->add($this->customer, $this->newFamilyNumber, auth()->id());
            $this->newFamilyNumber = '';
        } catch (\InvalidArgumentException $e) {
            $this->addError('newFamilyNumber', $e->getMessage());
        }
    }

    public function removeFamilyNumber(int $id, CustomerFamilyNumberService $family): void
    {
        $this->authorize('update', $this->customer);
        $family->remove($this->customer, $id);
    }

    public function updateProfile(UpdateCustomerAction $action): void
    {
        $this->authorize('update', $this->customer);

        $data = $this->validate([
            'name' => 'required|string|max:255',
            'address' => 'required|string',
            'phone_number' => 'required|string|max:20',
            'tax_billable' => 'boolean',
        ]);

        $this->customer = $action->handle($this->customer, $data);
        $this->syncProfileFields();
        $this->editingProfile = false;
    }

    // v0.10.6 (revisi) — Alamat (kode kelurahan resmi).
    public function startEditingInstall(): void
    {
        $this->authorize('update', $this->customer);
        $this->ktpVillageCode = $this->customer->ktp_village_code;
        $this->installSameAsKtp = (bool) $this->customer->install_same_as_ktp;
        $this->installAddressDetail = (string) $this->customer->install_address_detail;
        $this->installVillageCode = $this->customer->install_village_code;
        $this->editingInstall = true;
    }

    public function updateInstallAddress(CustomerInstallAddressService $service): void
    {
        $this->authorize('update', $this->customer);

        $this->validate(['ktpVillageCode' => ['nullable', 'string', 'exists:reg_villages,code']]);
        if (! $this->installSameAsKtp) {
            $this->validate(['installVillageCode' => ['required', 'string', 'exists:reg_villages,code']], [
                'installVillageCode.required' => 'Kelurahan/desa pemasangan wajib dipilih bila berbeda dari KTP.',
                'installVillageCode.exists' => 'Kelurahan/desa pemasangan tidak dikenal.',
            ]);
        }

        // KTP village code = kolom customers langsung; install lewat service.
        $this->customer->forceFill(['ktp_village_code' => $this->ktpVillageCode ?: null])->save();
        $service->applyFromInput($this->customer, [
            'install_same_as_ktp' => $this->installSameAsKtp,
            'install_address_detail' => $this->installAddressDetail,
            'install_village_code' => $this->installVillageCode,
        ]);

        $this->customer->refresh();
        $this->editingInstall = false;
        session()->flash('status', 'Alamat diperbarui.');
    }

    public function updateStatus(UpdateCustomerStatusAction $action): void
    {
        $this->authorize('update', $this->customer);

        $this->validate(['selectedStatus' => 'required|string']);

        $target = CustomerStatus::from($this->selectedStatus);

        if (! $this->customer->status->canTransitionTo($target)) {
            $this->addError('selectedStatus', "Tidak bisa mengubah status dari {$this->customer->status->label()} ke {$target->label()}.");

            return;
        }

        $this->customer = $action->handle($this->customer, $target);
        $this->selectedStatus = '';
    }

    public function openContactForm(?int $contactId = null): void
    {
        $this->authorize('create', CustomerContact::class);

        $this->resetContactForm();
        $this->showContactForm = true;
        $this->editingContactId = $contactId;

        if ($contactId) {
            $contact = $this->customer->contacts()->findOrFail($contactId);
            $this->contactName = $contact->name;
            $this->contactPhone = $contact->phone_number;
            $this->contactRelationship = (string) $contact->relationship;
            $this->contactAccessLevel = $contact->access_level->value;
            $this->contactCanViewBilling = $contact->can_view_billing;
            $this->contactCanRequestServiceChange = $contact->can_request_service_change;
            $this->contactCanReceiveNotifications = $contact->can_receive_notifications;
            $this->contactIsAuthorized = $contact->is_authorized_contact;
        }
    }

    public function cancelContactForm(): void
    {
        $this->resetContactForm();
        $this->showContactForm = false;
        $this->editingContactId = null;
    }

    private function resetContactForm(): void
    {
        $this->reset([
            'contactName', 'contactPhone', 'contactRelationship', 'contactAccessLevel',
            'contactCanViewBilling', 'contactCanRequestServiceChange', 'contactIsAuthorized',
        ]);
        $this->contactCanReceiveNotifications = true;
    }

    public function saveContact(CreateCustomerContactAction $createAction, UpdateCustomerContactAction $updateAction): void
    {
        $data = $this->validate([
            'contactName' => 'required|string|max:255',
            'contactPhone' => 'required|string|max:20',
            'contactRelationship' => 'nullable|string|max:255',
            'contactAccessLevel' => 'required|string',
        ]);

        $payload = [
            'name' => $data['contactName'],
            'phone_number' => $data['contactPhone'],
            'relationship' => $data['contactRelationship'] ?: null,
            'access_level' => ContactAccessLevel::from($data['contactAccessLevel']),
            'can_view_billing' => $this->contactCanViewBilling,
            'can_request_service_change' => $this->contactCanRequestServiceChange,
            'can_receive_notifications' => $this->contactCanReceiveNotifications,
            'is_authorized_contact' => $this->contactIsAuthorized,
        ];

        if ($this->editingContactId) {
            $contact = $this->customer->contacts()->findOrFail($this->editingContactId);
            $this->authorize('update', $contact);
            $updateAction->handle($contact, $payload);
        } else {
            $this->authorize('create', CustomerContact::class);
            $createAction->handle($this->customer, $payload);
        }

        $this->cancelContactForm();
        $this->customer->refresh();
    }

    public function deleteContact(int $contactId): void
    {
        $contact = $this->customer->contacts()->findOrFail($contactId);
        $this->authorize('delete', $contact);
        $contact->delete();
    }

    public function openAddDeviceForm(): void
    {
        $this->authorize('create', [CpeDevice::class, $this->customer->reseller]);

        $this->newDeviceSerial = '';
        $this->resetErrorBag('newDeviceSerial');
        $this->showAddDeviceForm = true;
    }

    public function cancelAddDeviceForm(): void
    {
        $this->newDeviceSerial = '';
        $this->resetErrorBag('newDeviceSerial');
        $this->showAddDeviceForm = false;
    }

    /**
     * The first manual bind path that doesn't go through a WorkOrder
     * (bindFromWorkOrder()) or the legacy importer
     * (ImportLegacyCpeBindings/LegacyDeviceMatcherService) — for a customer
     * like Sartimin who has zero cpe_devices rows and no work order to
     * bind from. Reuses CpeBindingService::bindFromLegacyImport() as-is
     * (the exact same method "Ganti Modem" on /cpe-devices already calls),
     * not a new binding code path — it already does exactly what's needed
     * here: look up the serial in GenieACS if known, create a
     * pending_first_connect row if not (never fails hard just because the
     * device hasn't informed yet), bind to this customer.
     */
    public function bindDevice(CpeBindingService $service): void
    {
        $this->authorize('create', [CpeDevice::class, $this->customer->reseller]);

        if ($this->customer->cpeDevices()->exists()) {
            $this->addError('newDeviceSerial', 'Customer ini sudah punya device ter-bind — pakai "Ganti Modem" di /cpe-devices kalau mau mengganti.');

            return;
        }

        $this->validate(['newDeviceSerial' => 'required|string|max:255']);

        try {
            $device = $service->bindFromLegacyImport($this->customer, trim($this->newDeviceSerial), null);
        } catch (Throwable $e) {
            $this->addError('newDeviceSerial', 'Gagal bind device: '.$e->getMessage());

            return;
        }

        $this->showAddDeviceForm = false;
        $this->newDeviceSerial = '';

        session()->flash(
            'device_bound_message',
            $device->genieacs_device_id !== null
                ? 'Device berhasil di-bind dan sudah dikenali GenieACS.'
                : 'Device berhasil di-bind, tapi belum pernah terlihat di GenieACS — statusnya "Menunggu Koneksi Pertama" sampai dia inform pertama kali.'
        );

        $this->customer->refresh();
    }

    public function confirmSendPdf(int $id): void
    {
        $this->authorize('manage', Invoice::class);
        $this->sendPdfError = null;

        $invoice = Invoice::with('customer')->findOrFail($id);
        if ((int) $invoice->customer_id !== (int) $this->customer->id) {
            abort(404);
        }

        $this->sendPdfInvoiceId = $invoice->id;
        $this->sendPdfPreview = app(InvoicePdfSendService::class)->previewFor($invoice);
    }

    public function cancelSendPdf(): void
    {
        $this->sendPdfInvoiceId = null;
        $this->sendPdfPreview = [];
        $this->sendPdfError = null;
    }

    public function sendPdf(bool $resend, InvoicePdfSendService $service): void
    {
        $this->authorize('manage', Invoice::class);
        $this->sendPdfError = null;

        if ($this->sendPdfInvoiceId === null) {
            return;
        }

        $invoice = Invoice::with('customer')->findOrFail($this->sendPdfInvoiceId);
        if ((int) $invoice->customer_id !== (int) $this->customer->id) {
            abort(404);
        }

        try {
            $log = $service->sendManually($invoice, auth()->user(), $resend);
        } catch (AuthorizationException $e) {
            $this->sendPdfError = 'Anda tidak punya izin mengirim invoice.';

            return;
        } catch (InvoicePdfSendException $e) {
            $this->sendPdfError = $e->getMessage();

            return;
        }

        $this->cancelSendPdf();

        session()->flash('status', $log->is_test
            ? 'Pesan UJI diantrekan ke nomor uji (pelanggan TIDAK menerima).'
            : 'PDF invoice diantrekan untuk dikirim ke pelanggan.');
    }

    // v0.13.5.5 (T3) — kirim kuitansi MANUAL (mirror sendPdf, event PaymentReceived).
    public function confirmSendReceipt(int $id): void
    {
        $this->authorize('manage', Invoice::class);
        $this->sendReceiptError = null;

        $invoice = Invoice::with('customer')->findOrFail($id);
        if ((int) $invoice->customer_id !== (int) $this->customer->id) {
            abort(404);
        }

        $this->sendReceiptInvoiceId = $invoice->id;
        $this->sendReceiptPreview = app(InvoicePdfSendService::class)->previewReceiptFor($invoice);
    }

    public function cancelSendReceipt(): void
    {
        $this->sendReceiptInvoiceId = null;
        $this->sendReceiptPreview = [];
        $this->sendReceiptError = null;
    }

    public function sendReceipt(bool $resend, InvoicePdfSendService $service): void
    {
        $this->authorize('manage', Invoice::class);
        $this->sendReceiptError = null;

        if ($this->sendReceiptInvoiceId === null) {
            return;
        }

        $invoice = Invoice::with('customer')->findOrFail($this->sendReceiptInvoiceId);
        if ((int) $invoice->customer_id !== (int) $this->customer->id) {
            abort(404);
        }

        try {
            $log = $service->sendReceiptManually($invoice, auth()->user(), $resend);
        } catch (AuthorizationException $e) {
            $this->sendReceiptError = 'Anda tidak punya izin mengirim kuitansi.';

            return;
        } catch (InvoicePdfSendException $e) {
            $this->sendReceiptError = $e->getMessage();

            return;
        }

        $this->cancelSendReceipt();

        session()->flash('status', $log->is_test
            ? 'Kuitansi UJI diantrekan ke nomor uji (pelanggan TIDAK menerima).'
            : 'Kuitansi diantrekan untuk dikirim ke pelanggan.');
    }

    // v0.28.1 (T1) — opt-out / opt-in notifikasi otomatis. Livewire HANYA
    // memanggil service (logika + jejak append-only di CustomerNotificationOptOutService).
    public function openOptOutModal(): void
    {
        $this->authorize('update', $this->customer);

        $this->optOutReason = '';
        $this->resetErrorBag('optOutReason');
        $this->showOptOutModal = true;
    }

    public function cancelOptOut(): void
    {
        $this->showOptOutModal = false;
        $this->optOutReason = '';
        $this->resetErrorBag('optOutReason');
    }

    public function submitOptOut(CustomerNotificationOptOutService $service): void
    {
        $this->authorize('update', $this->customer);

        try {
            if ($this->customer->auto_notify_opt_out) {
                $service->optIn($this->customer, $this->optOutReason, auth()->user());
                $flash = 'Pelanggan di-opt-in — notifikasi otomatis diaktifkan kembali.';
            } else {
                $service->optOut($this->customer, $this->optOutReason, auth()->user());
                $flash = 'Pelanggan di-opt-out — tidak lagi menerima notifikasi otomatis.';
            }
        } catch (CustomerOptOutException $e) {
            $this->addError('optOutReason', $e->getMessage());

            return;
        }

        $this->cancelOptOut();
        $this->customer = $this->customer->refresh();
        session()->flash('status', $flash);
    }

    /**
     * v0.13.5.3 — penanda kirim per invoice (baris terakhir InvoiceIssued),
     * keyed by invoice_id. "Terkirim" hanya non-uji; uji ditandai "Uji".
     *
     * @param  list<int>  $invoiceIds
     * @return array<int, array{status: string, is_test: bool, at: ?Carbon}>
     */
    private function sendMarkersFor(array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $logs = WhatsappMessageLog::query()
            ->whereIn('invoice_id', $invoiceIds)
            ->where('event_type', WhatsappEventType::InvoiceIssued->value)
            ->orderByDesc('created_at')
            ->get(['invoice_id', 'status', 'is_test', 'sent_at', 'created_at']);

        $markers = [];
        foreach ($logs as $log) {
            if (isset($markers[$log->invoice_id])) {
                continue;
            }
            $markers[$log->invoice_id] = [
                'status' => $log->status->value,
                'is_test' => (bool) $log->is_test,
                'at' => $log->sent_at ?? $log->created_at,
            ];
        }

        return $markers;
    }

    public function render(RadiusCredentialService $radiusCredential, SubscriptionFeeService $feeService)
    {
        $this->customer->refresh();

        // v0.27.1 — ringkasan "Biaya & Perangkat" langganan pelanggan (null =
        // belum ada langganan).
        $feeSubscription = $this->feeSubscription();
        $feeSummary = $feeSubscription !== null ? $feeService->summary($feeSubscription) : null;

        $availableTransitions = collect(CustomerStatus::cases())
            ->filter(fn (CustomerStatus $status) => $this->customer->status->canTransitionTo($status))
            ->values();

        $schemeState = $this->commissionSchemeState();

        // Bagian B (v0.9.12) — Invoice KHUSUS pelanggan ini (referensi
        // MixRadius "Invoice & Session"). Menu /invoices global tetap ada
        // untuk overview lintas pelanggan.
        $customerInvoices = Invoice::query()
            ->where('customer_id', $this->customer->id)
            ->with('lineItems:id,invoice_id,description')
            ->latest('period_start')
            ->latest('id')
            ->limit(50)
            ->get();

        // v0.13.6 — pesan masuk WhatsApp yang tertaut pelanggan ini (read-only;
        // media disajikan lewat route ber-auth).
        $incomingWhatsappMessages = WhatsappIncomingMessage::query()
            ->where('customer_id', $this->customer->id)
            ->latest('received_at')
            ->limit(30)
            ->get();

        return view('livewire.customers.customer-show', [
            // v0.29.3 — nomor keluarga (maks 3) untuk identifikasi bot WhatsApp.
            'familyNumbers' => CustomerFamilyNumber::query()
                ->where('customer_id', $this->customer->id)
                ->orderBy('id')
                ->get(['id', 'phone_number']),
            'incomingWhatsappMessages' => $incomingWhatsappMessages,
            'contacts' => $this->customer->contacts()->latest()->get(),
            'timelineEntries' => $this->customer->timelineEntries()->with('actor')->paginate(15),
            'customerInvoices' => $customerInvoices,
            'invoiceSendMarkers' => $this->sendMarkersFor($customerInvoices->pluck('id')->all()),
            'canManageInvoices' => auth()->user()->can('manage', Invoice::class),
            'availableTransitions' => $availableTransitions,
            'accessLevels' => ContactAccessLevel::cases(),
            'canManage' => auth()->user()->can('update', $this->customer),
            'feeSummary' => $feeSummary,
            'hasFeeSubscription' => $feeSubscription !== null,
            // v0.28.1 (T1) — riwayat opt-out/opt-in ringkas (append-only).
            'optOutLogs' => $this->customer->optOutLogs()->with('user')->limit(10)->get(),
            'cpeDevice' => $this->customer->cpeDevices()->first(),
            'canAddDevice' => auth()->user()->can('create', [CpeDevice::class, $this->customer->reseller]),
            'availablePackages' => PppPackage::where('is_active', true)->orderBy('name')->get(),
            'availableReferrers' => Referrer::where('is_active', true)->orderBy('name')->get(),
            'currentPppPackage' => $this->customer->pppPackage,
            'currentReferrer' => $this->customer->referredBy,
            'commissionSchemeOptions' => $schemeState['options'],
            'showCommissionSchemeField' => $schemeState['show'],
            'referrerLocked' => $this->referrerLocked(),
            // v0.12.2 — section "Kredensial PPPoE".
            'radiusCredential' => $radiusCredential->lookupForCustomer($this->customer),
            // v0.10.6 (revisi) — label kelurahan resmi + grup wilayah terpetakan.
            'resolvedRegion' => app(CustomerRegionResolver::class)->regionFor($this->customer),
            'ktpVillageLabel' => app(RegionLookupService::class)->labelFor($this->customer->ktp_village_code),
            'installVillageLabel' => app(RegionLookupService::class)->labelFor($this->customer->install_village_code),
        ]);
    }
}
