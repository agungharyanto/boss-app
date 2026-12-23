<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * v0.9.2 — two-tier admin (see CLAUDE.md's own "Two-Tier Admin: superadmin
     * vs administrator" section for the full rationale). `superadmin` is
     * reserved for role/permission management itself (not built yet — no such
     * permission exists in this codebase as of v0.9.2) in addition to every
     * operational permission below; `administrator` gets the exact same
     * operational permission set but is deliberately never given a future
     * role/permission-management permission automatically. Every
     * seed*Permissions() method below that grants an "admin-only" permission
     * loops over this constant instead of hardcoding 'superadmin' alone — a
     * future module's seed method should do the same, not just 'superadmin'.
     */
    private const ADMIN_TIER_ROLES = ['superadmin', 'administrator'];

    /**
     * Role dasar BOSS App, sesuai bab "Hak Akses Pengguna" di dokumen modul.
     * Permission detail per modul ditambahkan bertahap seiring sprint modul
     * yang bersangkutan dibangun (Customer CRM, ACS, Network, dst).
     */
    public function run(): void
    {
        $roles = [
            'superadmin',
            'administrator',
            'noc',
            'customer_service',
            'teknisi',
            'billing',
            'sales_internal',
            'sales_freelance',
            'finance',
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->seedCustomerCrmPermissions($roles);
        $this->seedRegistrationPermissions();
        $this->seedResellerPermissions();
        $this->seedTaxEnginePermissions();
        $this->seedInvoicingPermissions();
        $this->seedPaymentGatewaySettingsPermissions();
        $this->seedCompanyProfilePermissions();
        $this->seedWhatsappGatewayPermissions();
        $this->seedInstallationPermissions();
        $this->seedNetworkPermissions();
        $this->seedGenieAcsPermissions();
        $this->seedCpeParameterMapPermissions();
        $this->seedOltDevicePermissions();
        $this->seedMonitoringPermissions();
        $this->seedRemoteConfigPermissions();
        $this->seedReferrerPermissions();
        $this->seedCommissionRatePermissions();
        $this->seedCommissionLedgerPermissions();
        $this->seedBandwidthProfilePermissions();
        $this->seedCustomerIpPoolPermissions();
        $this->seedNetworkProfileGroupPermissions();
        $this->seedHotspotPackagePermissions();
        $this->seedPppPackagePermissions();
        $this->seedProvisioningProfilePermissions();
        $this->seedFiberNetworkPermissions();
        $this->seedUserManagementPermissions();
        $this->seedOutagePermissions();
    }

    /**
     * v0.10.1 Outage Engine. outage.view: tier admin + customer_service +
     * teknisi (butuh lihat gangguan). outage.manage: tier admin saja (ubah
     * pengaturan, ikat/lepas port, tambah catatan insiden).
     */
    private function seedOutagePermissions(): void
    {
        Permission::firstOrCreate(['name' => 'outage.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'outage.manage', 'guard_name' => 'web']);
        // v0.10.6 — master Wilayah Layanan (admin-tier saja).
        Permission::firstOrCreate(['name' => 'service_regions.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'service_regions.manage', 'guard_name' => 'web']);

        $this->giveToAdminTier(['outage.view', 'outage.manage', 'service_regions.view', 'service_regions.manage']);

        foreach (['customer_service', 'teknisi'] as $role) {
            Role::findByName($role, 'web')->givePermissionTo('outage.view');
        }
    }

    /**
     * @param  array<string>  $permissions
     */
    private function giveToAdminTier(array $permissions): void
    {
        foreach (self::ADMIN_TIER_ROLES as $role) {
            Role::findByName($role, 'web')->givePermissionTo($permissions);
        }
    }

    /**
     * Permission modul Customer CRM (v0.2.0). Semua role bisa melihat data
     * pelanggan dan timeline (butuh untuk kerja masing-masing), tapi hanya
     * customer_service dan tier admin yang bisa mengubah data pelanggan
     * dan kontak keluarga.
     */
    private function seedCustomerCrmPermissions(array $allRoles): void
    {
        $viewPermissions = [
            'customers.view',
            'customer_timeline.view',
        ];

        $managePermissions = [
            'customers.manage',
            'customer_contacts.manage',
        ];

        // v0.30.1 — export CSV Daftar Pelanggan: admin-tier saja.
        $adminOnlyPermissions = [
            'customers.export',
        ];

        foreach ([...$viewPermissions, ...$managePermissions, ...$adminOnlyPermissions] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach ($allRoles as $role) {
            Role::findByName($role, 'web')->givePermissionTo($viewPermissions);
        }

        Role::findByName('customer_service', 'web')->givePermissionTo($managePermissions);
        $this->giveToAdminTier($managePermissions);
        $this->giveToAdminTier($adminOnlyPermissions);
    }

    /**
     * Permission modul Registration & Referral (v0.3.0). Hanya role yang
     * benar-benar melakukan registrasi pelanggan di lapangan/kantor yang
     * dapat permission ini: tier admin (superadmin/administrator), sales
     * (sales_internal), teknisi, dan freelance (sales_freelance) — bukan
     * role administratif lain seperti billing/finance/noc.
     */
    private function seedRegistrationPermissions(): void
    {
        Permission::firstOrCreate(['name' => 'register-customer', 'guard_name' => 'web']);

        foreach ([...self::ADMIN_TIER_ROLES, 'sales_internal', 'teknisi', 'sales_freelance'] as $role) {
            Role::findByName($role, 'web')->givePermissionTo('register-customer');
        }
    }

    /**
     * Permission modul Multi-Tenant Reseller (v0.3.2). Reseller sendiri
     * hanya boleh dikelola (create/update/delete + kelola staff) oleh tier
     * admin — reseller owner/staff diotorisasi lewat keanggotaan
     * reseller_users mereka sendiri (lihat ResellerPolicy/CustomerPolicy/
     * ResellerPackagePricingPolicy), bukan lewat permission Spatie ini,
     * karena mereka adalah user eksternal (bisnis reseller), bukan staff
     * internal ISP dengan salah satu dari role di atas.
     */
    private function seedResellerPermissions(): void
    {
        $permissions = ['resellers.view', 'resellers.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * Permission modul Regulatory Tax Engine (v0.3.3). Sama seperti
     * resellers.* di v0.3.2: hanya tier admin yang dapat permission ini
     * ("admin-only untuk semua action" per TaxComponentPolicy, "admin: full
     * akses" per ResellerTaxPolicyPolicy) — meski role billing/finance ada,
     * mereka TIDAK otomatis dapat akses tax engine, mengikuti pola ketat
     * yang sama dengan reseller management. Reseller owner/staff
     * diotorisasi lewat keanggotaan reseller_users mereka sendiri (lihat
     * ResellerTaxPolicyPolicy), bukan lewat permission Spatie ini.
     */
    private function seedTaxEnginePermissions(): void
    {
        $permissions = [
            'tax_components.view',
            'tax_components.manage',
            'reseller_tax_policies.view',
            'reseller_tax_policies.manage',
            'tax_ledger.view',
            'remittance_summary.view',
            'remittance_summary.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * Permission modul Invoicing Core (v0.3.4). Beda dari pola tier-admin-
     * only yang ketat di reseller/tax-engine: `billing` role (ada sejak
     * v0.1.0, belum pernah dapat permission apa pun sampai sprint ini) juga
     * diberi akses — generate/lihat/ubah status invoice adalah pekerjaan
     * operasional harian staff billing, beda konteks dengan konfigurasi
     * reseller/kebijakan pajak yang memang keputusan level admin. Reseller
     * owner/staff tetap diotorisasi lewat keanggotaan reseller_users mereka
     * sendiri (lihat SubscriptionPolicy/InvoicePolicy), read-only, bukan
     * lewat permission Spatie ini.
     */
    private function seedInvoicingPermissions(): void
    {
        $permissions = [
            'subscriptions.view',
            'subscriptions.manage',
            'invoices.view',
            'invoices.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach ([...self::ADMIN_TIER_ROLES, 'billing'] as $role) {
            Role::findByName($role, 'web')->givePermissionTo($permissions);
        }
    }

    /**
     * Permission modul Payment Gateway Settings (v0.3.5 Fase H). Strictly
     * tier-admin-only — same posture as resellers.* / tax_components.* —
     * this holds the actual Xendit API secret/webhook token, a security-
     * critical credential, not an operational-billing concern like
     * invoices.*. `billing` role can create/view payments (invoices.*) but
     * must NOT be able to see/change which channels are enabled or rotate
     * credentials.
     */
    private function seedPaymentGatewaySettingsPermissions(): void
    {
        $permissions = ['payment_gateway_settings.view', 'payment_gateway_settings.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * Permission modul Profil Perusahaan + Syarat & Ketentuan Pemasangan
     * (v0.19.1). Tier-admin saja (superadmin + administrator), sama posture
     * payment_gateway_settings.* — satu pasang izin dipakai untuk KEDUA
     * halaman (profil perusahaan dan editor S&K).
     */
    private function seedCompanyProfilePermissions(): void
    {
        $permissions = ['company_profile.view', 'company_profile.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * Permission modul WhatsApp Gateway (v0.4.0). Two separate namespaces,
     * both tier-admin-only, same posture as payment_gateway_settings.*:
     * whatsapp_gateway.* covers the ISP-admin overview (all sessions +
     * default templates + combined queue), whatsapp_gateway_settings.*
     * covers the platform-wide rate-limit policy. Reseller owner/staff
     * access their OWN reseller's session/templates/queue instead via
     * reseller_users membership (see WhatsappSessionPolicy /
     * WhatsappMessageTemplatePolicy / WhatsappMessageLogPolicy), never via
     * these Spatie permissions — same pattern as resellers.* / tax engine.
     */
    private function seedWhatsappGatewayPermissions(): void
    {
        $permissions = [
            'whatsapp_gateway.view',
            'whatsapp_gateway.manage',
            'whatsapp_gateway_settings.view',
            'whatsapp_gateway_settings.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * Permission modul Installation / Work Order (v0.5.0). Same tier-admin-
     * only posture as resellers.* / tax engine — reseller owner/staff
     * access their OWN reseller's ODPs/technicians/work orders instead via
     * reseller_users membership (see OdpPolicy/TechnicianPolicy/
     * WorkOrderPolicy), never via these Spatie permissions.
     *
     * v0.12.3 — `work_orders.technician`, KHUSUS role `teknisi` (BUKAN
     * admin tier — makna permission ini "akses ter-scope ke assignment/
     * klaim diri sendiri", admin sudah punya `.manage` admin-wide). Beda
     * dari catatan lama di sini yang bilang `teknisi` "deliberately does
     * NOT get these automatically" — itu masih benar untuk `.view`/
     * `.manage` (tetap admin-wide, tetap tidak diberikan ke `teknisi`),
     * permission BARU ini yang genuinely scoped. Lihat WorkOrderPolicy's
     * own docblock untuk mekanisme scoping-nya (2 jalur independen:
     * assignment resmi via technician_id, atau klaim mandiri lewat
     * work_order_technicians).
     */
    private function seedInstallationPermissions(): void
    {
        $permissions = [
            'odps.view',
            'odps.manage',
            'technicians.view',
            'technicians.manage',
            'work_orders.view',
            'work_orders.manage',
            'work_orders.technician',
            // v0.13.4.1 — master data ToolType (CRUD admin sederhana, lihat
            // App\Livewire\Installation\ToolTypeIndex). Tenant-wide, tier-
            // admin-only, sama posture technicians.*.
            'tool_types.view',
            'tool_types.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier(['odps.view', 'odps.manage', 'technicians.view', 'technicians.manage', 'work_orders.view', 'work_orders.manage', 'tool_types.view', 'tool_types.manage']);

        Role::findByName('teknisi', 'web')->givePermissionTo('work_orders.technician');
    }

    /**
     * Permission modul Network / FreeRADIUS (v0.6.1). Sama pola dengan
     * seedInstallationPermissions() — tier-admin-only; reseller mengelola
     * NAS miliknya sendiri lewat reseller_users membership (dicek di
     * NasPolicy), bukan lewat permission Spatie ini.
     */
    private function seedNetworkPermissions(): void
    {
        $permissions = [
            'nas.view',
            'nas.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.8.1 OLT Credential Registry — same shape as seedNetworkPermissions
     * (nas) above: admin-wide via these two permissions, or a reseller's
     * own OLTs via any active reseller_users membership (see
     * OltDevicePolicy), no separate permission needed for that carve-out.
     */
    private function seedOltDevicePermissions(): void
    {
        $permissions = [
            'olt_devices.view',
            'olt_devices.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.7.1 GenieACS Core — read-only originally (binding is fully
     * automatic from Installation, no manual create/manage action existed
     * yet), so only a `.view` permission at first.
     *
     * v0.7.4 adds `cpe_devices.manage` (reboot / WiFi credential remote
     * actions) — same reseller-ownership carve-out as odps/nas/
     * whatsapp_gateway: an admin with `.manage` can act on every device
     * including direct/no-reseller ones, and a reseller's own active
     * `reseller_users` membership (owner OR staff) can act on that
     * reseller's own devices via CpeDevicePolicy::manage(), without needing
     * this Spatie permission at all.
     */
    private function seedGenieAcsPermissions(): void
    {
        Permission::firstOrCreate(['name' => 'cpe_devices.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'cpe_devices.manage', 'guard_name' => 'web']);

        $this->giveToAdminTier(['cpe_devices.view', 'cpe_devices.manage']);
    }

    /**
     * v0.7.2 — strictly tier-admin-only, same posture as
     * payment_gateway_settings/whatsapp_gateway_settings: this is
     * platform-level technical config (per-vendor TR-069 parameter maps),
     * not a per-reseller concern.
     */
    private function seedCpeParameterMapPermissions(): void
    {
        Permission::firstOrCreate(['name' => 'cpe_parameter_maps.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'cpe_parameter_maps.manage', 'guard_name' => 'web']);

        $this->giveToAdminTier(['cpe_parameter_maps.view', 'cpe_parameter_maps.manage']);
    }

    /**
     * v0.8.2 Dashboard Monitoring — view-only (LibreNmsService only ever
     * reads, never mutates LibreNMS's own state), platform-level like
     * cpe_parameter_maps above. Unlike that one, `noc` also gets it —
     * monitoring the ISP's own infra is that role's whole purpose.
     *
     * `monitoring.manage` added (v0.8.2-monitoring-fixes) once
     * LibreNmsService gained its first genuinely mutating call
     * (addDevice() — onboarding a generic SNMP device). Given to the same
     * roles as `.view`, not restricted further — onboarding a device
     * to be monitored is squarely within NOC's own operational duties,
     * same posture as `.view` already established for this role.
     */
    private function seedMonitoringPermissions(): void
    {
        Permission::firstOrCreate(['name' => 'monitoring.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'monitoring.manage', 'guard_name' => 'web']);

        foreach ([...self::ADMIN_TIER_ROLES, 'noc'] as $role) {
            Role::findByName($role, 'web')->givePermissionTo(['monitoring.view', 'monitoring.manage']);
        }
    }

    /**
     * "Konfig Remote" (GenieACS Auto-WAN configurable, branch
     * genieacs-auto-wan-configurable) — VLAN/username/password WAN yang
     * dulu hardcoded di provision script sekarang diatur dari UI. Sama
     * posture `monitoring.*`: tier-admin + `noc` (keputusan provisioning
     * jaringan = tugas operasional NOC). Platform-level, tidak per-tenant.
     */
    private function seedRemoteConfigPermissions(): void
    {
        Permission::firstOrCreate(['name' => 'remote_config.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'remote_config.manage', 'guard_name' => 'web']);

        foreach ([...self::ADMIN_TIER_ROLES, 'noc'] as $role) {
            Role::findByName($role, 'web')->givePermissionTo(['remote_config.view', 'remote_config.manage']);
        }
    }

    /**
     * v0.9.2 CRUD Referrer (admin-side) — tier-admin-only, same posture as
     * resellers.* / tax_components.*: Referrer has no reseller_id (tenant-
     * level only, not a reseller-owned resource), so there is no
     * reseller_users membership carve-out here the way NasPolicy/OdpPolicy
     * have.
     */
    private function seedReferrerPermissions(): void
    {
        $permissions = ['referrers.view', 'referrers.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.9.3 Commission Rate Settings — tier-admin-only, same posture as
     * referrers.*: commission_rates has no reseller_id (tenant-level only,
     * FK ke ppp_packages), jadi tidak ada carve-out keanggotaan
     * reseller_users di sini. `finance` role sengaja TIDAK diberi view di
     * sini — sampai v0.9.3 role itu belum pernah punya permission apa pun
     * (lihat komentar di run()); menambahkannya untuk modul ini akan jadi
     * keputusan RBAC tersendiri, bukan asumsi.
     */
    private function seedCommissionRatePermissions(): void
    {
        $permissions = ['commission_rates.view', 'commission_rates.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.9.6 — `commission_ledger.view`: akses baca daftar entri komisi
     * (dipakai halaman admin "Titip Masuk", `App\Livewire\Commission\
     * TitipMasukIndex`). Tier-admin-only, sama posture dengan
     * commission_rates.*.
     *
     * Sprint "perpanjang-daftar-pelanggan" (tracking setoran) —
     * `commission_ledger.manage`: aksi "Tandai Sudah Setor" + payout
     * (`CommissionLedgerPolicy::markDeposit`/`markPaid`).
     *
     * v0.9.0 (sisa scope Commission) —
     * `commission_ledger.approve`: Approve/Reject komisi bulanan
     * (Eligible→Approved / Eligible→Rejected). Titip tidak lewat approval.
     * `commission_ledger.clawback`: membatalkan komisi (buat baris reversal),
     * termasuk yang sudah Paid — aksi sensitif. Keputusan Agung (2026-09-07):
     * kedua permission ini tetap tier-admin (superadmin + administrator),
     * bukan superadmin-only.
     */
    private function seedCommissionLedgerPermissions(): void
    {
        Permission::firstOrCreate(['name' => 'commission_ledger.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'commission_ledger.manage', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'commission_ledger.approve', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'commission_ledger.clawback', 'guard_name' => 'web']);

        $this->giveToAdminTier([
            'commission_ledger.view',
            'commission_ledger.manage',
            'commission_ledger.approve',
            'commission_ledger.clawback',
        ]);
    }

    /**
     * v0.14.1 CRUD Bandwidth Profile — fondasi cluster "Profil Paket".
     * Tier-admin-only, same posture as referrers.*: BandwidthProfile has
     * no reseller_id at all (tenant-level only this sub-version), so no
     * reseller_users carve-out here.
     */
    private function seedBandwidthProfilePermissions(): void
    {
        $permissions = ['bandwidth_profiles.view', 'bandwidth_profiles.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.14.2 CRUD Customer IP Pool — same "Profil Paket" cluster as
     * bandwidth_profiles.*, same tier-admin-only posture and same reasoning
     * (no reseller_id column, tenant-level only this sub-version).
     */
    private function seedCustomerIpPoolPermissions(): void
    {
        $permissions = ['customer_ip_pools.view', 'customer_ip_pools.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.14.3 CRUD Grup Profil — same "Profil Paket" cluster, same
     * tier-admin-only posture and reasoning as customer_ip_pools.*.
     */
    private function seedNetworkProfileGroupPermissions(): void
    {
        $permissions = ['network_profile_groups.view', 'network_profile_groups.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.14.4 CRUD Profil Hotspot — same "Profil Paket" cluster, same
     * tier-admin-only posture and reasoning as network_profile_groups.*.
     */
    private function seedHotspotPackagePermissions(): void
    {
        $permissions = ['hotspot_packages.view', 'hotspot_packages.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.14.5 CRUD Profil PPP — same "Profil Paket" cluster, same
     * tier-admin-only posture and reasoning as hotspot_packages.*.
     */
    private function seedPppPackagePermissions(): void
    {
        $permissions = ['ppp_packages.view', 'ppp_packages.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    private function seedProvisioningProfilePermissions(): void
    {
        $permissions = ['provisioning_profiles.view', 'provisioning_profiles.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.16.0 Core Network Infrastructure Management — one permission pair
     * covers the whole module (FiberNode/FiberCable/FiberCore/Splitter/
     * FiberAccessory + the new fields on Odp), same posture as the
     * bandwidth_profiles and customer_ip_pools permission pairs —
     * tier-admin-only for now. FiberNode/Odp DO have a nullable
     * reseller_id, so a future reseller_users-membership carve-out
     * (mirroring NasPolicy/OltDevicePolicy) is plausible once real
     * Livewire/UI ownership rules are decided in Langkah 3 — deliberately
     * not built ahead of that decision.
     */
    private function seedFiberNetworkPermissions(): void
    {
        $permissions = ['network_infrastructure.view', 'network_infrastructure.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }

    /**
     * v0.22.1 — CRUD Staff (Manajemen User). Tier-admin-only, sama posture
     * BandwidthProfile/CustomerIpPool/NetworkProfileGroup — tidak ada
     * carve-out reseller_users sama sekali (kelola akun staff/admin
     * BUKAN tugas reseller).
     */
    private function seedUserManagementPermissions(): void
    {
        $permissions = ['users.view', 'users.manage'];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->giveToAdminTier($permissions);
    }
}
