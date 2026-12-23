<?php

use App\Http\Controllers\Api\Internal\CpeDeviceActionController;
use App\Http\Controllers\Api\Internal\CpeDeviceDatatableController;
use App\Http\Controllers\Api\Internal\CpeDeviceDetailController;
use App\Http\Controllers\Api\Internal\OltDeviceDatatableController;
use App\Http\Controllers\Api\Internal\UnboundGenieacsDeviceController;
use App\Http\Controllers\Auth\ReferrerLoginController;
use App\Http\Controllers\Billing\InvoicePrintController;
use App\Http\Controllers\CommissionPaymentProofController;
use App\Http\Controllers\FiberNodePhotoController;
use App\Http\Controllers\Settings\CompanyLogoController;
use App\Http\Controllers\VpnScriptDownloadController;
use App\Http\Controllers\WhatsappIncomingMediaController;
use App\Http\Controllers\WorkOrderActivationController;
use App\Http\Controllers\WorkOrderClaimController;
use App\Http\Controllers\WorkOrderCloseController;
use App\Http\Middleware\EnsureAdminPanelAccess;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\ReferrerForgotPassword;
use App\Livewire\Auth\StaffForgotPassword;
use App\Livewire\Billing\InvoiceIndex;
use App\Livewire\Billing\ReconciliationReport;
use App\Livewire\Billing\SubscriptionIndex;
use App\Livewire\Commission\CommissionPaymentHistory;
use App\Livewire\Commission\CommissionRateIndex;
use App\Livewire\Commission\MonthlyPayoutIndex;
use App\Livewire\Commission\TitipMasukIndex;
use App\Livewire\Customers\AddressStandardization;
use App\Livewire\Customers\CustomerCoordinateFill;
use App\Livewire\Customers\CustomerIndex;
use App\Livewire\Customers\CustomerShow;
use App\Livewire\Customers\RegisterCustomer;
use App\Livewire\Dashboard;
use App\Livewire\Installation\OdpEdit;
use App\Livewire\Installation\ToolTypeIndex;
use App\Livewire\Installation\WorkOrderIndex;
use App\Livewire\Installation\WorkOrderShow;
use App\Livewire\Network\BandwidthProfileIndex;
use App\Livewire\Network\CapacityReport;
use App\Livewire\Network\CpeDeviceIndex;
use App\Livewire\Network\CpeDeviceStatusCheck;
use App\Livewire\Network\CpeParameterMapIndex;
use App\Livewire\Network\CustomerIpPoolIndex;
use App\Livewire\Network\FiberCableForm;
use App\Livewire\Network\FiberNodeDetail;
use App\Livewire\Network\FiberNodeForm;
use App\Livewire\Network\FiberNodeIndex;
use App\Livewire\Network\FiberTopologyMap;
use App\Livewire\Network\HotspotPackageIndex;
use App\Livewire\Network\MonitoringIndex;
use App\Livewire\Network\NasIndex;
use App\Livewire\Network\NetworkProfileGroupIndex;
use App\Livewire\Network\OdpRouteCheck;
use App\Livewire\Network\OltDeviceDetail;
use App\Livewire\Network\OltDeviceIndex;
use App\Livewire\Network\OutageIndex;
use App\Livewire\Network\OutageMap;
use App\Livewire\Network\OutageSettings;
use App\Livewire\Network\PppPackageIndex;
use App\Livewire\Network\ProvisioningProfileIndex;
use App\Livewire\Network\RemoteConfigSettings;
use App\Livewire\Network\VpnScriptGenerator;
use App\Livewire\Network\WanConfigTemplateIndex;
use App\Livewire\Referrers\ReferrerIndex;
use App\Livewire\Resellers\PackagePricingIndex;
use App\Livewire\Resellers\ResellerIndex;
use App\Livewire\Resellers\ResellerShow;
use App\Livewire\Settings\CompanyProfileSettings;
use App\Livewire\Settings\InstallationTermsSettings;
use App\Livewire\Settings\PaymentGatewaySettings;
use App\Livewire\Settings\ServiceRegions;
use App\Livewire\Settings\ThemeSettings;
use App\Livewire\Settings\WhatsappBotSettings;
use App\Livewire\Settings\WorkOrderDispatchSettings;
use App\Livewire\Staff\StaffIndex;
use App\Livewire\Tax\ResellerTaxPolicyIndex;
use App\Livewire\Tax\TaxComponentIndex;
use App\Livewire\Whatsapp\WhatsappGatewayIndex;
use App\Services\LocaleService;
use Illuminate\Support\Facades\Route;

// v0.9.2 — replaces Laravel's own scaffold default (bare "welcome" view,
// never actually replaced since v0.1.0). Guest -> Fortify's /login. Logged
// in -> branches by the EXACT same rule EnsureAdminPanelAccess enforces
// (see that class's own userHasAccess() docblock for why this must reuse
// the middleware's own check rather than a separately-computed one) —
// admin-eligible goes to /dashboard, a pure Referrer-portal account goes
// straight to /referrer-portal instead of /dashboard, so it never bounces
// through a guaranteed 403 first.
Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    if (EnsureAdminPanelAccess::userHasAccess(auth()->user())) {
        return redirect()->route('web.dashboard');
    }

    return redirect()->route('web.referrer-portal.dashboard');
});

// Deliberately unauthenticated — fetched by RouterOS's /tool fetch, which
// carries no session/API credentials. See ScriptDownloadTokenService for why
// a bare high-entropy, single-use, short-TTL token is the security boundary
// here instead. throttle:30,1 is just abuse-rate hygiene, not the real
// protection.
Route::get('/vpn-script-generator/download/{token}.rsc', [VpnScriptDownloadController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('vpn-script-generator.download');

// v0.13.4.1 — Deliberately unauthenticated (no auth:sanctum/admin.panel) —
// teknisi membuka link ini dari pesan WhatsApp TANPA login sama sekali.
// Middleware 'signed' (bukan session/token) adalah satu-satunya penjaga:
// tanpa signature valid, Laravel menolak sebelum controller pernah
// dipanggil. GET (tampilkan form) dan POST (submit) SENGAJA di path yang
// SAMA PERSIS — hasCorrectSignature() Laravel hanya memeriksa
// URL+query-string, bukan HTTP method, jadi form di halaman GET yang sudah
// tervalidasi bisa POST ke url()->full()-nya sendiri dan tetap membawa
// signature yang sama valid. Lihat WorkOrderClaimController's own docblock.
Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('/work-orders/claim/{work_order}/{technician}', [WorkOrderClaimController::class, 'show'])
        ->name('work-orders.claim.show');
    Route::get('/work-orders/activate/{work_order}/{technician}', [WorkOrderActivationController::class, 'show'])
        ->name('work-orders.activate.show');
    Route::post('/work-orders/activate/{work_order}/{technician}', [WorkOrderActivationController::class, 'submit'])
        ->name('work-orders.activate.submit');
    Route::get('/work-orders/activate/{work_order}/{technician}/status', [WorkOrderActivationController::class, 'status'])
        ->name('work-orders.activate.status');
    Route::post('/work-orders/claim/{work_order}/{technician}', [WorkOrderClaimController::class, 'submit'])
        ->name('work-orders.claim.submit');
    // v0.13.4.3.1 — tutup WO (tahap-3 setelah klaim+aktivasi), signed-link per teknisi.
    Route::get('/work-orders/close/{work_order}/{technician}', [WorkOrderCloseController::class, 'show'])
        ->name('work-orders.close.show');
    Route::post('/work-orders/close/{work_order}/{technician}', [WorkOrderCloseController::class, 'submit'])
        ->name('work-orders.close.submit');
    Route::get('/work-orders/close/{work_order}/{technician}/status', [WorkOrderCloseController::class, 'status'])
        ->name('work-orders.close.status');
});

// Public — guests can switch language too, not just logged-in users.
Route::get('/lang/{locale}', function (string $locale, LocaleService $service) {
    abort_unless($service->isSupported($locale), 404);

    session(['locale' => $locale]);

    if (auth()->check()) {
        $service->update(auth()->user(), $locale);
    }

    return redirect()->back();
})->name('lang.switch');

// v0.9.2 — Referrer portal login, deliberately separate from Fortify's own
// /login (hard-wired to email as the username field). Phone + password
// instead, same 'web' guard/session as the admin panel — see
// ReferrerLoginController's own docblock.
Route::middleware('guest')->group(function () {
    Route::get('/referrer/login', [ReferrerLoginController::class, 'show'])->name('referrer.login');
    Route::post('/referrer/login', [ReferrerLoginController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('referrer.login.attempt');

    // v0.9.6 — "Lupa Password": Livewire multi-tahap (Nomor HP → OTP
    // WhatsApp → password baru). Reuse ReferrerActionOtpService (scope
    // "password_reset:{id}"). Rate limit kirim OTP ada di service itu.
    Route::get('/referrer/forgot-password', ReferrerForgotPassword::class)
        ->middleware('throttle:20,1')
        ->name('referrer.password.request');

    // v0.22.4 — kembaran di atas untuk akun STAFF (bukan Referrer). Pola
    // sama persis (StaffActionOtpService, scope
    // "staff_password_reset:{id}") — lihat docblock StaffForgotPassword.
    Route::get('/staff/forgot-password', StaffForgotPassword::class)
        ->middleware('throttle:20,1')
        ->name('staff.password.request');
});

// v0.9.2 — admin.panel closes the "no middleware blocks cross-persona
// access" gap: only a User holding ANY Spatie role (every genuine staff
// account has exactly one) may reach this whole group. A pure Referrer-
// portal account (no Spatie role at all, see ReferrerService::
// attachNewLoginAccount()) is refused here — see EnsureAdminPanelAccess's
// own docblock for why this checks "any role" rather than a hardcoded
// Administrator/superadmin-only list, which would have locked out every
// other existing staff role (noc/customer_service/teknisi/billing/
// sales_internal/sales_freelance/finance).
// Sprint "perpanjang-daftar-pelanggan" — Daftar Pelanggan (customers.index
// ONLY) is the single admin route a pure Referrer account may reach, so it
// can record renewals for any customer of its tenant. `customers.list`
// admits admin-panel users AND linked-active-Referrer users; CustomerIndex
// itself renders a stripped-down, sidebar-less view for a Referrer-only
// user. Every OTHER /customers/* route stays admin.panel-only, below.
Route::middleware(['auth', 'customers.list', 'reseller.context'])->name('web.')->group(function () {
    Route::get('/customers', CustomerIndex::class)->name('customers.index');
});

// v0.22.6 — 'password.changed' WAJIB satu grup dengan 'admin.panel' (dan
// TIDAK PERNAH di grup customers.list/referrer.portal, lihat docblock
// App\Http\Middleware\EnsurePasswordChanged) supaya staff yang
// must_change_password langsung diarahkan ke /change-password sebelum
// bisa membuka halaman admin lain mana pun. Route /change-password
// sendiri didaftarkan DI DALAM grup ini juga — middleware men-skip
// redirect khusus untuk route ini (by name), bukan dikecualikan dari
// grupnya.
Route::middleware(['auth', 'admin.panel', 'password.changed'])->name('web.')->group(function () {
    Route::get('/change-password', ChangePassword::class)->name('password.change');
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    // reseller.context: see routes/api.php's identical group for why —
    // Customer/ResellerPackagePricing listings need "which reseller am I"
    // resolved before rendering.
    Route::middleware('reseller.context')->group(function () {
        Route::get('/customers/register', RegisterCustomer::class)->name('customers.register');
        // v0.16.0 Langkah 12 — manual coordinate bind. BEFORE the
        // /customers/{customer} wildcard so the literal segment isn't swallowed.
        Route::get('/customers/lengkapi-koordinat', CustomerCoordinateFill::class)->name('customers.coordinates');
        // v0.10.6 (revisi) — alat seragamkan alamat (parse lama → kode resmi).
        // Sebelum wildcard /customers/{customer}.
        Route::get('/customers/seragamkan-alamat', AddressStandardization::class)->name('customers.address-standardization');
        Route::get('/customers/{customer}', CustomerShow::class)->name('customers.show');

        Route::get('/reseller-package-pricing', PackagePricingIndex::class)->name('reseller-package-pricing.index');
        Route::get('/reseller-tax-policies', ResellerTaxPolicyIndex::class)->name('reseller-tax-policies.index');
        Route::get('/subscriptions', SubscriptionIndex::class)->name('subscriptions.index');
        Route::get('/invoices', InvoiceIndex::class)->name('invoices.index');
        Route::get('/invoices/{invoice}/print', [InvoicePrintController::class, 'show'])->name('invoices.print');
        // v0.13.5.2 — unduh PDF server-side (aturan akses sama dengan print).
        Route::get('/invoices/{invoice}/pdf', [InvoicePrintController::class, 'downloadPdf'])->name('invoices.pdf');
        // v0.13.5.5 — unduh kuitansi pembayaran (hanya invoice Lunas; akses sama dengan pdf).
        Route::get('/invoices/{invoice}/receipt', [InvoicePrintController::class, 'downloadReceipt'])->name('invoices.receipt');
        Route::get('/payment-reconciliation', ReconciliationReport::class)->name('payment-reconciliation.index');
        Route::get('/whatsapp-gateway', WhatsappGatewayIndex::class)->name('whatsapp-gateway.index');
        // v0.13.6 — sajikan media pesan masuk dari disk privat (auth + policy).
        Route::get('/whatsapp-incoming/{incomingMessage}/media', [WhatsappIncomingMediaController::class, 'show'])->name('whatsapp-incoming.media');
        Route::get('/nas', NasIndex::class)->name('nas.index');
        Route::get('/vpn-script-generator', VpnScriptGenerator::class)->name('vpn-script-generator.index');
        Route::get('/olt-devices', OltDeviceIndex::class)->name('olt-devices.index');
        Route::get('api/internal/olt-devices/datatable', OltDeviceDatatableController::class)->name('olt-devices.internal.datatable');
        // v0.23.5 Bagian 2 — detail OLT bertab (hanya tab Uplink aktif).
        Route::get('/olt-devices/{oltDevice}', OltDeviceDetail::class)->name('olt-devices.show');
        Route::get('/cpe-devices', CpeDeviceIndex::class)->name('cpe-devices.index');
        Route::get('/cpe-devices/status-check', CpeDeviceStatusCheck::class)->name('cpe-devices.status-check');

        // "Konfig Remote" — GenieACS Auto-WAN configurable (grup sidebar
        // "Remote"). Singleton settings page, permission remote_config.*.
        Route::get('/remote-config', RemoteConfigSettings::class)->name('remote-config.index');

        // Standalone detail page (2026-08-16, replaces the DataTables
        // child-row expand interaction — see CpeDeviceDetailController's
        // own docblock). Must be registered AFTER /cpe-devices/status-check
        // above so that literal segment doesn't get swallowed by this
        // {cpe_device} wildcard.
        Route::get('/cpe-devices/{cpe_device}', [CpeDeviceDetailController::class, 'page'])->name('cpe-devices.show');

        // v0.7.6-follow-up — support endpoints for the /cpe-devices
        // DataTables list (server-side sort/search/pagination + child-row
        // detail/actions). Deliberately in routes/web.php despite the
        // /api/internal/ URI prefix — these are same-page AJAX calls from
        // an already-authenticated browser SESSION, not Sanctum API token
        // consumers (no config/sanctum.php stateful-domain setup exists in
        // this project), so they need the web middleware group's session
        // auth + CSRF, not routes/api.php's stateless "api" group.
        Route::prefix('api/internal/cpe-devices')->name('cpe-devices.internal.')->group(function () {
            Route::get('/datatable', CpeDeviceDatatableController::class)->name('datatable');
            // Section "Belum Ter-bind" — device GenieACS tanpa baris cpe_devices.
            Route::get('/unbound-genieacs', UnboundGenieacsDeviceController::class)->name('unbound-genieacs');
            Route::get('/{cpe_device}/detail', [CpeDeviceDetailController::class, 'show'])->name('detail');
            Route::get('/{cpe_device}/pppoe-password', [CpeDeviceDetailController::class, 'pppoePassword'])->name('pppoe-password');
            Route::post('/{cpe_device}/reboot', [CpeDeviceActionController::class, 'reboot'])->name('reboot');
            Route::post('/{cpe_device}/wifi', [CpeDeviceActionController::class, 'wifi'])->name('wifi');
            Route::post('/{cpe_device}/ssid-enabled', [CpeDeviceActionController::class, 'ssidEnabled'])->name('ssid-enabled');
            Route::post('/{cpe_device}/sync-now', [CpeDeviceActionController::class, 'syncNow'])->name('sync-now');
            Route::post('/{cpe_device}/replace-modem', [CpeDeviceActionController::class, 'replaceModem'])->name('replace-modem');
            // v0.12.5 — override manual Tipe Modem.
            Route::post('/{cpe_device}/modem-type', [CpeDeviceActionController::class, 'assignModemType'])->name('modem-type');
            // v0.12.6 — "Push Konfig Sekarang", tombol manual.
            Route::post('/{cpe_device}/push-wan-config', [CpeDeviceActionController::class, 'pushWanConfig'])->name('push-wan-config');
            Route::delete('/{cpe_device}', [CpeDeviceActionController::class, 'destroy'])->name('destroy');
        });
        // v0.26.2b — list saja (bukan CRUD), lihat docblock WorkOrderIndex.
        Route::get('/work-orders', WorkOrderIndex::class)->name('work-orders.index');
        Route::get('/work-orders/{work_order}', WorkOrderShow::class)->name('work-orders.show');
        // v0.13.4.1 — CRUD sederhana master data ToolType (lihat docblock
        // ToolTypeIndex), dipakai form klaim WO signed-link.
        Route::get('/tool-types', ToolTypeIndex::class)->name('tool-types.index');
    });

    Route::get('/resellers', ResellerIndex::class)->name('resellers.index');
    Route::get('/resellers/{reseller}', ResellerShow::class)->name('resellers.show');

    // v0.9.2 — CRUD Referrer (admin-side), same posture as /resellers above
    // (tenant-level, no reseller.context needed).
    Route::get('/referrers', ReferrerIndex::class)->name('referrers.index');

    // v0.9.3 — Commission Rate Settings, same posture as /referrers above
    // (tenant-level, no reseller.context needed). Halaman ini me-list
    // SEMUA PppPackage; rate diisi/diedit inline per paket.
    Route::get('/commission-rates', CommissionRateIndex::class)->name('commission-rates.index');

    // v0.9.6 — "Titip Masuk": daftar kerja operasional entri komisi Titip
    // (dibuat Referrer lewat portal). Read-only, tier-admin-only
    // (commission_ledger.view, CommissionLedgerPolicy).
    Route::get('/titip-masuk', TitipMasukIndex::class)->name('titip-masuk.index');

    // v0.9.11 — Payout Komisi Bulanan (batch, jendela tanggal 5-7). Guard
    // jendela tanggal ada DI SERVICE (CommissionPayoutService), bukan cuma
    // di sini — halaman ini cuma UI-nya.
    Route::get('/payout-komisi-bulanan', MonthlyPayoutIndex::class)->name('monthly-payout.index');

    // v0.9.12 (Bagian E) — Riwayat Pembayaran Komisi (Titip + Bulanan yang
    // sudah Paid) + grafik total per bulan. Read-only.
    Route::get('/riwayat-pembayaran-komisi', CommissionPaymentHistory::class)->name('commission-payment-history.index');

    // v0.14.1 — fondasi cluster "Profil Paket", same posture as /referrers
    // above (tenant-level, no reseller.context needed — BandwidthProfile
    // has no reseller_id at all).
    Route::get('/bandwidth-profiles', BandwidthProfileIndex::class)->name('bandwidth-profiles.index');

    // v0.14.2 — same cluster "Profil Paket", same posture as
    // /bandwidth-profiles above (tenant-level, no reseller.context needed).
    Route::get('/customer-ip-pools', CustomerIpPoolIndex::class)->name('customer-ip-pools.index');

    // v0.14.3 — same cluster "Profil Paket", same posture as
    // /customer-ip-pools above. URL/route name kept English kebab-case
    // matching the class name, consistent with every other entity in this
    // cluster (bandwidth-profiles, customer-ip-pools) — "Grup Profil" is
    // this feature's Indonesian display label (sidebar/page title), not
    // its URL.
    Route::get('/network-profile-groups', NetworkProfileGroupIndex::class)->name('network-profile-groups.index');

    // v0.14.4 — same cluster "Profil Paket", same posture as
    // /network-profile-groups above.
    Route::get('/hotspot-packages', HotspotPackageIndex::class)->name('hotspot-packages.index');

    // v0.14.5 — same cluster "Profil Paket", same posture as
    // /hotspot-packages above.
    Route::get('/ppp-packages', PppPackageIndex::class)->name('ppp-packages.index');

    // v0.23.8.6b — "Profil Provisioning" (ZTP), tenant-level, same posture.
    Route::get('/provisioning-profiles', ProvisioningProfileIndex::class)->name('provisioning-profiles.index');

    // v0.12.5 — "Template Konfig CPE" (matrix Paket x Tipe Modem), grup
    // sidebar "Remote CPE" (bukan cluster "Profil Paket" secara sidebar,
    // tapi posisi route sama — tenant-level, tanpa reseller.context, sama
    // posture /ppp-packages di atas karena bergantung pada PppPackage).
    Route::get('/wan-config-templates', WanConfigTemplateIndex::class)->name('wan-config-templates.index');

    // v0.16.0 Core Network Infrastructure Management, Langkah 3 —
    // FiberNodeForm is a genuinely separate Livewire component from
    // FiberNodeIndex (unlike every other module in this cluster, which
    // bakes create/edit into one mega-component) so it can be reused
    // as-is for editing an existing Odp too (see /odps/{odp}/edit below)
    // — needs its own routes for both create and edit entry points.
    Route::get('/fiber-nodes', FiberNodeIndex::class)->name('fiber-nodes.index');
    Route::get('/fiber-nodes/create', FiberNodeForm::class)->name('fiber-nodes.create');
    Route::get('/fiber-nodes/{fiber_node}/edit', FiberNodeForm::class)->name('fiber-nodes.edit');
    // v0.16.0 Langkah 4 — splice-diagram detail view, one component shared
    // by both FiberNode and Odp targets (see FiberNodeDetail's own
    // docblock) via two separate routes.
    Route::get('/fiber-nodes/{fiber_node}/detail', FiberNodeDetail::class)->name('fiber-nodes.detail');
    Route::get('/odps/{odp}/detail', FiberNodeDetail::class)->name('odps.detail');
    Route::get('/capacity-report', CapacityReport::class)->name('capacity-report.index');
    // v0.16.0 Langkah 8 — "Peta Topologi": Leaflet map of all topology
    // points, cable lines drawn on-demand per selected core (?core=<id>
    // deep-link from FiberNodeDetail's "Koneksi Core" table), with
    // editable per-cable waypoints.
    Route::get('/fiber-topology-map', FiberTopologyMap::class)->name('fiber-topology-map.index');
    // v0.16.0 Langkah 11 — "Cek Jalur ke ODP": prospect point → nearest
    // ODP candidates → real road route(s) via self-hosted OSRM
    // (RoutingService). Reference-only, saved to sales_route_notes.
    Route::get('/cek-jalur', OdpRouteCheck::class)->name('odp-route-check.index');
    // v0.16.0 Langkah 5 — add an outgoing cable from a topology point,
    // one component shared by both FiberNode and Odp sources (same
    // two-routes-one-component pattern as the detail view above).
    Route::get('/fiber-nodes/{fiber_node}/cables/create', FiberCableForm::class)->name('fiber-nodes.cables.create');
    Route::get('/odps/{odp}/cables/create', FiberCableForm::class)->name('odps.cables.create');

    // v0.16.0 Langkah 3 — no Odp web edit page existed anywhere in this
    // codebase before this (confirmed by grep before building — Odp has
    // only ever been API-only, v0.5.0's OdpController, presumably
    // consumed by a field/technician app). This is a genuinely NEW,
    // minimal page — it does NOT touch StoreOdpRequest/UpdateOdpRequest
    // or OdpController at all (those stay exactly as the v0.5.0
    // registration flow left them); it only lets an admin manage the
    // NEW v0.16.0 fields (loss_in_db/loss_out_db, parent link, photos)
    // via the same reusable GpsPhotoCapture component FiberNodeForm uses.
    Route::get('/odps/{odp}/edit', OdpEdit::class)->name('odps.edit');
    Route::get('/fiber-node-photos/{fiber_node_photo}', [FiberNodePhotoController::class, 'show'])->name('fiber-node-photos.show');

    // v0.9.11 — bukti bayar payout Titip (foto transfer/cash), sama posture
    // fiber-node-photos di atas: privat, streamed lewat controller ber-auth,
    // tidak pernah dari storage publik.
    Route::get('/commission-payment-proofs/{commission_ledger}', [CommissionPaymentProofController::class, 'show'])->name('commission-payment-proofs.show');

    Route::get('/tax-components', TaxComponentIndex::class)->name('tax-components.index');

    Route::get('/settings/theme', ThemeSettings::class)->name('settings.theme');
    Route::get('/settings/payment-gateway', PaymentGatewaySettings::class)->name('settings.payment-gateway');
    // v0.26.2 — "Komunikasi > Konfig WA Gateway", settings timing
    // dispatch/reminder Work Order per tenant.
    Route::get('/settings/work-order-dispatch', WorkOrderDispatchSettings::class)->name('settings.work-order-dispatch');
    // v0.29.3 — Bot WhatsApp Pelanggan (saklar ON/OFF, daftar nomor izin, jeda
    // CS, batas harian). Gate work_orders.manage (sama cluster "Komunikasi").
    Route::get('/settings/whatsapp-bot', WhatsappBotSettings::class)->name('settings.whatsapp-bot');
    // v0.19.1 — Pengaturan Perusahaan (profil per tenant + logo privat) &
    // editor Syarat & Ketentuan Pemasangan (versi insert-only).
    Route::get('/settings/company-profile', CompanyProfileSettings::class)->name('settings.company-profile');
    Route::get('/settings/company-profile/logo', [CompanyLogoController::class, 'show'])->name('settings.company-logo');
    Route::get('/settings/installation-terms', InstallationTermsSettings::class)->name('settings.installation-terms');
    Route::get('/staff', StaffIndex::class)->name('staff.index');
    Route::get('/cpe-parameter-maps', CpeParameterMapIndex::class)->name('cpe-parameter-maps.index');

    // v0.8.2 — platform-level, same posture as /cpe-parameter-maps above:
    // LibreNMS monitors the ISP's own infra (router + OLTs), not per-
    // tenant/reseller data, so this deliberately sits outside the
    // reseller.context group.
    Route::get('/monitoring', MonitoringIndex::class)->name('monitoring.index');

    // v0.10.1 Outage Engine — halaman Gangguan + pengaturan per tenant.
    Route::get('/outage', OutageIndex::class)->name('outage.index');
    // v0.10.3 — peta gangguan per insiden (titik ODP terdampak, ramah HP).
    Route::get('/outage/{code}/peta', OutageMap::class)->name('outage.map');
    // v0.10.5 — detail insiden/tiket per kode (link dari pesan grup tiket).
    Route::get('/outage/{code}', OutageIndex::class)->name('outage.show');
    Route::get('/settings/outage', OutageSettings::class)->name('settings.outage');
    // v0.10.6 — master Wilayah Layanan.
    Route::get('/settings/service-regions', ServiceRegions::class)->name('settings.service-regions');
});

// v0.9.2 — Referrer self-service portal, deliberately its own route group
// (never nested inside the admin.panel-protected group above) — a pure
// Referrer-portal account has no Spatie role at all and would be refused by
// admin.panel; referrer.portal is the mirror-image gate for this group (see
// EnsureReferrerPortalAccess's own docblock).
Route::middleware(['auth', 'referrer.portal'])->name('web.referrer-portal.')->group(function () {
    Route::get('/referrer-portal', App\Livewire\ReferrerPortal\Dashboard::class)->name('dashboard');
});

// Deliberately NOT inside the referrer.portal-gated group above (nor
// Fortify's own shared POST /logout — see ReferrerLoginController::
// logout()'s own docblock for why) — just 'auth', so logging out still
// works even in the edge case where the referrer.portal check itself
// would otherwise fail.
Route::post('/referrer/logout', [ReferrerLoginController::class, 'logout'])
    ->middleware('auth')
    ->name('referrer.logout');
