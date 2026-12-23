# BOSS App — Roadmap Sprint (Urutan Dikunci)

| Versi   | Cluster         | Nama                          | Isi Utama                                                                                   | Status  |
|---------|-----------------|-------------------------------|-----------------------------------------------------------------------------------------------|---------|
| v0.1.0  | Operasional     | Foundation                    | Repo, Docker, Laravel, PostgreSQL, Redis, Nginx, login, role, UFW/Fail2ban, backup            | Selesai |
| v0.2.0  | Operasional     | Customer CRM                  | Data pelanggan, kontak keluarga, authorized contact, customer timeline                        | Selesai |
| v0.3.0  | Operasional     | Registration & Referral       | Registrasi multi-channel, agent, referral, komisi pending                                     | Selesai |
| v0.3.1  | UI/UX           | Personalization & Navigation  | Theme custom (primary/text color), language switcher, dashboard widget selector, sidebar cluster-dropdown | Selesai |
| v0.3.2  | Operasional     | Multi-Tenant Reseller         | Tabel resellers (child dari tenant), reseller_id menyebar, guard/role reseller, reseller_package_pricing | Selesai |
| v0.3.3  | Billing & Finance | Regulatory Tax Engine        | tax_components dinamis (nama bebas, persen/nominal, on/off, versi-per-tanggal), reseller_tax_policies, reseller_tax_ledger, komdigi_remittance_summary | Selesai |
| v0.3.4  | Billing & Finance | Invoicing Core               | Subscription plan per customer, generate invoice bulanan, invoice line items, status invoice   | Selesai |
| v0.3.5  | Billing & Finance | Payment Gateway (Xendit)     | Integrasi Xendit (VA/QRIS/invoice), webhook handler + signature verification, idempotency, reconciliation | Selesai |
| v0.4.0  | Komunikasi      | Communication (Baileys)       | WhatsApp gateway multi-sesi per reseller, template pesan, reminder invoice/suspend, reconciliation session | Selesai |
| v0.5.0  | Operasional     | Installation                  | Work order teknisi (ODP locator Haversine, state machine, scan device, 4 foto wajib)          | Selesai |
| v0.6.1  | Network         | FreeRADIUS Core & NAS Management | Container FreeRADIUS terpisah + rlm_sql ke `radius_db` (Postgres terpisah), tabel `nas` (port RADIUS unik per-NAS sejak migration pertama), NasService CRUD + test koneksi Mikrotik API | Selesai |
| v0.6.2  | Network         | VPN Server Node #1 (OpenVPN)  | Hub-and-spoke: VPN node sebagai concentrator/relay, FreeRADIUS diakses di satu IP internal tetap dari sisi Mikrotik                          | Selesai |
| v0.6.3  | Network         | Multi-Protokol VPN & Script Generator | WireGuard, L2TP/IPsec (SSTP di-skip; L2TP/IPsec sendiri berstatus known limitation, lihat catatan di bawah), Script Generator (VPN + RADIUS script siap-paste ke terminal Mikrotik) | Selesai |
| v0.6.4  | Network         | VPN Pool & Failover           | Pool 3 node nyata x 2 protokol (OpenVPN + WireGuard, L2TP tetap 1 node — known limitation), load-distribution, health-check terjadwal, auto-switch failover Mikrotik — diverifikasi end-to-end nyata (matikan node, konfirmasi pindah otomatis) | Selesai |
| v0.6.5  | Network         | Dynamic Virtual Server & CoA  | Virtual server FreeRADIUS dinamis per-NAS + port allocator (diverifikasi race-safe nyata) + CoA/Disconnect + fix `require_message_authenticator` per-NAS (akar masalah sesungguhnya) — sesi PPPoE nyata pertama berhasil end-to-end lewat FreeRADIUS produksi, config router sepenuhnya hasil generate resmi BOSS App | Selesai |
| v0.7.1  | Network         | GenieACS Core                 | Deploy GenieACS+MongoDB, auto-binding device dari Installation (work_order_devices), CpeDevice model + API + UI list read-only | Selesai |
| v0.7.2  | Network         | GenieACS Vendor Mapping       | Mapping parameter per-vendor (`cpe_parameter_maps`), resolve RX/TX power via `refreshObject` — refresh on-demand lewat Connection Request/tunnel VPN masih diblokir, lihat catatan v0.7.3 | Selesai |
| v0.7.3  | Network         | GenieACS Connection Request Routing | Routing Connection Request GenieACS lewat tunnel VPN ke subnet manajemen TR-069 NAS (prasyarat jaringan, bukan fitur remote action itu sendiri) — reboot/push SSID instan tetap backlog terpisah | Selesai — Connection Request terverifikasi nyata (5/5 ZTE + 8/8 Huawei, `informEvent` bertanda "6 CONNECTION REQUEST" di log genieacs-cwmp) |
| v0.7.4  | Network         | GenieACS Remote Actions       | Reboot + ganti SSID/password WiFi lewat task queue GenieACS + audit log (`cpe_action_logs`) — sengaja "tidak instan" (Connection Request dicoba tapi tidak diandalkan, lihat catatan v0.7.3), instant-push otomatis aktif tanpa perubahan kode begitu v0.7.3 terverifikasi | Selesai — Ganti WiFi terverifikasi ke device pelanggan asli (Natofik, `ZICG298E1389`) |
| v0.7.5  | Network         | GenieACS Auto-Provisioning (SSID/Password) | Reuse `CpeActionService` (v0.7.4) — SSID/password hasil input teknisi (`work_order_devices.ssid`/`wifi_password`, direkam CS lewat bridge endpoint sementara) otomatis didorong ke device begitu dikenal GenieACS, lewat hook di `CpeBindingService` (binding ATAU reconciliation). PPPoE di luar scope ini, item roadmap terpisah (diberi nomor `v0.12.0` — lihat amendment di atas). Slot ini sebelumnya bernomor v0.7.4, digeser karena v0.7.4 akhirnya dipakai buat Remote Actions | Selesai — Auto-provisioning terverifikasi end-to-end nyata ke device pelanggan asli |
| v0.7.6  | Network         | GenieACS Connected Clients (dengan histori) | Baca TR-069 `Hosts.Host` (client WiFi/LAN terhubung) — histori per `(device, MAC)` di `cpe_connected_hosts`, bukan snapshot per poll, sync command terjadwal 5 menit dari data yang sudah tersimpan GenieACS (tidak memicu refresh sendiri) | Implementasi selesai — verifikasi UI browser masih belum dicoba Agung langsung |
| v0.7.7  | Network         | GenieACS Testing Refinements  | Verifikasi nyata v0.7.3-v0.7.5 ke device pelanggan asli, status Online/Offline dirombak jadi hybrid GenieACS (bukan router-ping), DataTables UI + halaman Detail, Remove/Ganti Modem, Cek Status Device, auto-matching legacy berkelanjutan, import 561 customer MixRadius, NIK encryption + CID — lihat bagian "Branch v0.7.x-testing-refinements" di bawah untuk detail lengkap | Selesai |
| v0.7.8  | Network         | GenieACS Resolver Multi-Vendor + Auto-WAN Configurable | **(a)** Folding `fix-genieacs-pppoe-provision` (Opsi A) — `CpeParameterResolverService` diperluas (RX/TX/MAC/PPPoE multi-vendor, fallback product_class), `docker/genieacs/presets/default-*.js` (default-pppoe baru + default-optical di-trim ke 4 objek optik fleet), `GENIEACS_MAX_COMMIT_ITERATIONS=128` — semua SUDAH live di GenieACS sejak 2026-09-02, folding menutup drift `main`↔produksi. **(b)** Auto-WAN Configurable — VLAN + username/password default PPPoE yang dulu HARDCODED di provision script sekarang dari halaman "Konfig Remote" (`/remote-config`, `remote_wan_configs` singleton). `App\Services\Network\GenieAcsPresetService` menulis provision `default-wan` + `args` preset `default` lewat REST genieacs-nbi (`PUT /provisions`, `PUT /presets` — dikonfirmasi berfungsi di 1.2.16). Deteksi vendor Huawei/CMCC/ZTE + guard idempoten dipertahankan persis dari script referensi rekan Agung. **(c)** Restrukturisasi sidebar "Perangkat CPE" → grup toggle-murni "Remote" (Perangkat CPE / Cek Status Device / Konfig Remote), pola persis "Komisi"/"Profil Paket". **(d)** Cabang `isCTCom` di `default-wan.js` — data model DOMINAN fleet (~372/415 device), 3 cabang vendor lama tidak mencakup. Deteksi `X_CT-COM_UserInfo.UserName`, VLAN LEVEL-WCD (`X_CT-COM_WANGponLinkConfig.VLANIDMark`), guard idempoten CT-COM TERVERIFIKASI ke device asli (skip). **(e)** Section "Device GenieACS Belum Ter-bind" di `/cpe-devices` + VLAN9-TR069 di ro-hotspot dieksekusi via RouterOS API. **STATUS AUTO-WAN: WAN1 Huawei branch + guard idempoten CT-COM terverifikasi. ~~Provisioning WAN baru ke device CT-COM FRESH = KNOWN BUG~~ (`preset_loop`). **RESOLVED di `v0.7.8.1`** (2026-09-09): fix instance-number (`ctcNewInstance` re-read, tidak hardcode `.1`) + WAN2 dynamic WCD-creation (`ctcResolveWcd` — firmware H3-2S menerima AddObject `WANConnectionDevice`) + LAN binding SSID + remediasi permanen `buildPrecondition([])` (insiden fleet-wide 2026-09-07, 4 ONT). **Auto-WAN CT-COM (WAN1+WAN2+LAN binding+WCD-creation) TERVERIFIKASI PENUH ke `CMDCA473F158`** (H3-2S fw V1.1.20P1T4). Tetap **DISABLED by default** (`RemoteWanConfig.enabled=false`). | Selesai — v0.7.8 merged/tagged; **patch `v0.7.8.1` (2026-09-09) menutup KNOWN BUG + insiden 2026-09-07..09 → Auto-WAN CT-COM VERIFIED PENUH, CLOSED** (merged `develop`→`main`, tagged `v0.7.8.1`; slot ROADMAP) |
| v0.8.0  | Network         | LibreNMS Install              | Install LibreNMS + MariaDB terpisah, onboarding router `test-x86-bajastu` dengan polling data nyata | Selesai |
| v0.8.1  | Network         | OLT Onboarding & Dynamic Routing | OLT Credential Registry (manufacturer/model/device, SNMP/telnet/ssh), redesign addressing WireGuard ke `/30` per-NAS, OSPF dicoba lalu dinonaktifkan (referensi), fragment+reconcile dynamic routing, fix akar masalah SNMP OLT (kredensial) — 3 OLT real ter-onboard dengan bukti polling nyata | Selesai |
| v0.8.2  | Network         | Dashboard Monitoring          | LibreNmsService (hybrid REST API + rrdtool), device list + traffic graph di `/monitoring`, add/edit/remove device manual, self-monitoring host (SNMP) + container (docker-socket-proxy, grouped VPN/LibreNMS/Core) — **tag digabung dengan v0.8.3, lihat catatan di bawah** | Selesai |
| v0.8.3  | Network         | RX Power History, Custom Range & API | RX Power History terjadwal di Detail CPE, tab Custom Range dipakai ulang di 3 modal riwayat, REST API `/api/v1/monitoring/*` + RX Power API (foothold bot WhatsApp masa depan) — **satu branch/tag dengan v0.8.2 karena alasan workflow sesi, lihat catatan di bawah** | Selesai |
| v0.8.4  | Network         | Dialup Syslog & RADIUS Migration | Fix SNAT per-NAS WireGuard, domain `boss.bajastu.id`+TLS, refactor `VpnSyncRouteFragments` (hilangkan router API login noise), pipeline syslog rsyslog→LibreNMS+UI+API, migrasi 295 akun PPPoE `ro-hotspot` ke RADIUS BOSS App, Riwayat Dialup di Detail CPE (reaktivasi `radacct`) | Selesai |
| v0.9.0  | Billing & Finance | Commission (Approval + Clawback) | Menutup sisa scope cluster Commission. Eligibility (v0.9.5) + Payment (v0.9.11) sudah; sub-versi ini menambah **Approval** (HANYA komisi bulanan recurring/limited_count: Eligible→Approved / Eligible→Rejected+alasan, `CommissionApprovalService`, permission `commission_ledger.approve` — Titip TETAP langsung Eligible setelah OTP, keputusan v0.9.6 tidak dibalik, dikonfirmasi Agung 2026-09-07) dan **Clawback** (semua skema termasuk Titip, semua status termasuk Paid — APPEND-ONLY: baris reversal baru `amount` negatif + `status=Clawback` + `reversal_of_id`, baris asli utuh; clawback baris Paid ditandai `[UTANG]`; permission `commission_ledger.clawback`; keduanya tier-admin). Payout bulanan (`CommissionPayoutService`/`MonthlyPayoutIndex`) sekarang `Approved`→`Paid` (dulu `Eligible`→`Paid`). Migration `reversal_of_id`/`reviewed_by`/`reviewed_at`. `CommissionStatus::Clawback`. **PLUS Bagian B (di luar kode komisi): backup penuh data SmartOLT via API** (langganan berakhir ~2026-09-12) ke `/opt/boss-app-backups/smartolt-export-2026-09-07/` + rekonsiliasi 48 gap ONU → 27 baris `cpe_devices` baru dibuat, 21 sisanya perlu keputusan manual Agung (lihat `RECONCILIATION_2026-09-07.md`). Setelah ini **cluster Commission v0.9.x TUNTAS PENUH.** Bagian B (rekonsiliasi 21 ONU sisa) DITUNDA — 27 baris yang sudah dibuat tetap. | Selesai — merged `develop`→`main`, tagged **`v0.9.13`** (nomor v0.9.13 karena v0.9.1-v0.9.12 sudah dipakai; tag ini menutup slot scope "v0.9.0" Approval+Clawback) |
| v0.9.1  | Billing & Finance | Rename Agent → Referrer      | Rename fondasi sebelum logic Commission (v0.9.0) mulai — tabel/model `agents` (dari v0.3.0) jadi `referrers`, hindari tabrakan nama dengan `Agent` yang direncanakan khusus untuk modul Token/Hotspot masa depan | Selesai |
| v0.9.2  | Billing & Finance | CRUD Referrer, Portal Login & RBAC Two-Tier | CRUD Referrer (admin), portal login self-service pertama non-admin di codebase ini (HP+password, guard `web` sama), rename `super_admin`→`superadmin` + role baru `administrator` (permission operasional identik), middleware `admin.panel`/`referrer.portal` menutup celah akses lintas-persona pertama kali | Selesai — merged + tagged `v0.9.2` (+ `v0.9.2.1`) |
| v0.9.3  | Billing & Finance | Commission Rate Settings      | Tabel `commission_rates` — rate komisi per **Profil PPP** (FK `ppp_packages` saja; Hotspot/Token pakai skema Agent terpisah, di luar v0.9.x). 3 skema: `recurring_amount` (Per Bulan), `limited_count_amount`+`limited_count_times` (skema X-kali, berpasangan, times fleksibel), `titip_amount` (Titip); minimal 1 wajib. REST API + Livewire `/commission-rates` (list SEMUA PppPackage, form rate inline per paket), permission `commission_rates.*` tier-admin. | Selesai — merged ke `main` (commit `d56be0b`, digabung bareng Restrukturisasi Sidebar); kode-nya tercakup di tag `v0.9.4` (tidak dapat tag `v0.9.3` tersendiri) |
| v0.9.4  | Billing & Finance | Skema Komisi per Pelanggan    | Menutup gap v0.9.3: `customers.ppp_package_id` (FK→`ppp_packages`, nullable) — **link komisi SAJA, sepenuhnya independen dari `subscriptions`/billing** (billing masih manual/MixRadius, tidak disentuh). `commission_ledger.scheme` (`recurring`/`limited_count`). Form registrasi: input teks "Paket" → dropdown `PppPackage` aktif + dropdown "Skema Komisi" reaktif (label menyertakan nominal Rupiah: "Per Bulan - Rp 3.000" / "2 Kali - Rp 33.000", via `CommissionRate::schemeOptions()` — satu sumber kebenaran, Titip tidak ditawarkan). `RegistrationService::register()` + `CommissionAttributionService` mengisi `commission_ledger.amount` dari rate; tanpa skema → `amount` NULL (backward compatible). Panel "Paket & Referral" inline di detail pelanggan: `referred_by_referrer_id` null→terisi = buat 1 `CommissionLedger` Pending; referrer yang **sudah** terisi **TERKUNCI** (opsi c — hanya paket yang bisa diubah). **PLUS: pindah link sidebar "Referrer"+"Rate Komisi" dari cluster "Operasional" ke "Billing & Finance"** (Operasional kini 1 item "Reseller" — sengaja dibiarkan, tidak dibubarkan). | Selesai — merged `develop`→`main`, tagged `v0.9.4` |
| v0.9.5  | Billing & Finance | Commission Ledger Auto-Maturity | Hook `InvoiceService::markPaid()` → `CommissionLedgerMaturityService::matureForPaidInvoice()`. `commission_ledger.invoice_id` (FK nullable, `nullOnDelete`) + indeks unik parsial (1 invoice = maks 1 baris komisi). Komisi diperoleh **PER INVOICE LUNAS** (append): invoice pertama matangkan baris "template" v0.9.4 di tempat (Eligible + `invoice_id`, `amount` di-refresh dari `CommissionRate` saat ini); invoice berikutnya = baris baru. `recurring` tanpa batas; `limited_count` di-cap ke `CommissionRate::limited_count_times`; skip pembayaran = tak ada baris (gugur natural). **`subscriptions`/`SubscriptionService`/`GenerateDueInvoices` tidak disentuh.** UI admin komisi lengkap → slot berikutnya (bukan `v0.9.7` — itu dipakai Login Terpadu; UI komisi ke `v0.9.8`+). Sementara ada halaman minimal "Titip Masuk" (`/titip-masuk`, dari v0.9.6). | Selesai — merged `develop`→`main`, tagged `v0.9.5`; verifikasi live 3 skenario dikonfirmasi Agung LOLOS |
| v0.9.6  | Billing & Finance | Fitur Titip (Self-Service + OTP WhatsApp) | Referrer mencatat sendiri pembayaran cash "titip" dari pelanggan yang ia referensikan lewat Portal Referrer → dapat komisi Titip (`CommissionRate.titip_amount`). HANYA untuk pelanggan yang punya `ppp_package_id` + rate Titip valid. Alur: layar konfirmasi detail → OTP 6-digit ke WhatsApp **Referrer sendiri** (event type WhatsApp ke-5 `referrer_action_otp`, penerima = `referrers.phone`) → verifikasi → baris `commission_ledger` langsung `scheme=titip status=eligible` (OTP = jaring pengaman, nominal dikunci ke rate — tidak ada approval admin, tidak ada input manual). `commission_ledger.payment_period` (date) untuk guard duplikat per-bulan (peringatan, bukan hard block). CREATE-ONLY (Referrer tidak bisa edit/hapus). Dashboard admin "Titip Masuk" (`/titip-masuk`, `commission_ledger.view`) = daftar kerja perpanjangan manual, BUKAN gate approval. **TIDAK ada otomasi NAS/RADIUS/MixRadius** — perpanjangan tetap manual admin. Plus fondasi: `CommissionScheme::Titip`, `ReferrerReferralResource` tampilkan SEMUA baris komisi (bukan `->first()`), Rekap Komisi portal diisi. **Amendment (2026-09-04)**: Fitur Titip diperluas — Portal Referrer sekarang menampilkan SEMUA pelanggan (bukan cuma yang direferensikan), "Catat Titip" tersedia untuk pelanggan mana pun dengan paket+rate valid (cash bisa dikumpulkan Sales/Teknisi/Agent), Rekap dipecah 2 tabel (Komisi vs Titip). Plus bonus fix sesi ini: CPE "offline palsu" (ambang online `CpeDeviceStatusSyncService` 5 menit → 3 jam config + scheduler `->runInBackground()`), link "Ganti Modem" ke detail device. **Ini iterasi, BUKAN final** — Portal Referrer akan dirombak lagi di sprint Manajemen User (v0.22.0) untuk unifikasi portal. | Selesai — merged `develop`→`main`, tagged `v0.9.6` (verifikasi manual detail di-skip Agung, portal akan dibongkar ulang di sprint Manajemen User) |
| v0.9.7  | Billing & Finance | Login Terpadu (Admin + Referrer, 1 pintu) | Gabung 2 halaman login terpisah (`/login` Fortify email, `/referrer/login` custom HP) jadi SATU pintu di `/login` — field pertama "Email atau Nomor HP". `Fortify::authenticateUsing()` deteksi email vs HP saat submit (email → jalur staff `users`; selain itu → jalur Referrer, reuse `App\Support\LoginIdentifierResolver`). Pesan gagal **identik** kedua jalur (tidak bocorkan identitas/jalur). `App\Http\Responses\LoginResponse` → `redirect()->intended('/')` (route `/` yang branch, `EnsureAdminPanelAccess::userHasAccess()`). Rate limit `throttle:login` (429) kedua jalur. `/referrer/login` GET → 302 `/login`, POST tetap kompat. Link "Lupa password?" (dari v0.9.6) dipindah ke form terpadu. **Branch `login-terpadu` dari `main`; dinomori `v0.9.7` (tag `v0.9.X` tanpa suffix, sesuai konvensi v0.9.1-v0.9.6).** | Selesai — merged `develop`→`main`, tagged `v0.9.7` |
| v0.9.8  | Billing & Finance | Perpanjang di Daftar Pelanggan + Fee Komisi + Multi-Bulan | 4 iterasi digabung 1 tag: **(1)** aksi "⚡ Perpanjang" dipindah dari Portal Referrer terpisah ke Daftar Pelanggan bersama (`customers.index`) — Referrer murni sekarang bisa akses route itu SAJA (`EnsureCustomerListAccess`, tampilan disederhanakan tanpa sidebar/tombol admin); OTP + ganti paket + komisi Titip untuk Sales/Freelance, `SubscriptionRenewalService::renew()`. **(2)** Tracking setoran: `commission_ledger.gross_amount`/`deposit_status` (belum_setor/sudah_setor) — Referrer pegang uang penuh, setor ke admin, komisi dibayar balik terpisah; ringkasan di Portal Referrer + admin. **(3)** Revisi "Titip Masuk" → **"Fee Komisi"** (label saja, route tetap), dikelompokkan 1 grup sidebar toggle-murni "Komisi" (+ "Rate Komisi"); checkbox selektif per baris "Tandai Sudah Setor (Terpilih)" (gantikan "Tandai Semua"); **BLOKIR KERAS** anti bayar-dobel per periode (`RuntimeException`, tanpa override aplikasi, dicek di awal buka modal). **(4)** Perpanjang Multi-Bulan (ADMIN ONLY, tidak pernah muncul di form Referrer) — preset 1/3/6/12 bulan, `commission_ledger.referrer_id` jadi nullable (baris "periode dibayar" tanpa Referrer tetap tercatat). Portal Referrer disederhanakan jadi Profil + Rekap Komisi + Rekap Titip saja (tabel pelanggan sudah pindah ke poin 1). Detail lengkap: CHANGELOG.md + CLAUDE.md. | Selesai — merged `develop`→`main`, tagged `v0.9.8` |
| v0.9.9  | Network/Komunikasi | WhatsApp Gateway Reliability | Investigasi keluhan disconnect/QR lambat: root cause DITEMUKAN via baca source Baileys langsung — race condition nyata di `connect()` (2 `await` sebelum socket terdaftar) bikin `makeWASocket()` terpanggil 2x untuk sesi yang sama pada window sempit (boot race / UI-refresh vs auto-reconnect timer) → 2 socket hidup sekaligus terdeteksi WhatsApp sebagai konflik → `device_removed`. **Fix**: `connectLocks` (in-flight promise per sesi) menutup race secara struktural; `getOrRefreshQr()` pada status `disconnected` sekarang benar-benar mempercepat reconnect (sebelumnya no-op total selama window backoff). Diverifikasi 2 lapis: isolasi murni (Baileys di-stub) + REAL terhadap container yang di-rebuild (2 request bersamaan → tepat 1 socket, round-trip sampai DB Laravel). Plus **Kode Pairing** (native Baileys `requestPairingCode`, alternatif scan QR — toggle per sesi di `/whatsapp-gateway`). Plus evaluasi WAHA murni dokumen (`docs/whatsapp-gateway-alternatif-evaluasi.md`) — rekomendasi TETAP Baileys custom (risiko WAHA "kehilangan sesi saat redeploy" terkonfirmasi via GitHub issue #1591, closed "not planned"). | Selesai — merged `develop`→`main`, tagged `v0.9.9` |
| v0.9.10 | Network/Komunikasi | Migrasi whatsmeow — Baileys Resmi Pensiun | Cutover total gateway WhatsApp dari Node.js/Baileys ke Go/whatsmeow. Baileys pensiun karena masalah upstream yang tidak bisa diperbaiki dari sisi kita (race condition `device_removed` berulang meski sudah difix `connectLocks` di v0.9.9 — sebagian besar kegagalan terakhir justru bug wiring UI/HMAC kita sendiri, bukan murni Baileys). whatsmeow terbukti stabil (~4 jam observasi tanpa disconnect, pesan nyata terkonfirmasi diterima). Kontrak HMAC/webhook/endpoint dipertahankan identik (lihat `docs/whatsapp-gateway-api-surface.md`) — Laravel-side (`WhatsappSessionService`/`SendWhatsappMessageJob`/dll) nyaris tidak berubah selain config key. Folder `whatsapp-gateway-go/` di-rename jadi `whatsapp-gateway/` (satu-satunya gateway sekarang); folder Node lama + container lama dihapus total. Persistensi sesi pindah ke database `whatsmeow_store` (Postgres, terpisah dari `boss_db`) — auto-reconnect tanpa scan ulang QR terverifikasi lintas beberapa kali recreate container. Detail lengkap: CLAUDE.md section "Migrasi whatsmeow". | Selesai — merged `develop`→`main`, tagged `v0.9.10` |
| v0.9.11 | Billing & Finance | Payout Komisi — Instan (Titip) & Batch Bulanan (Jendela per Rate) | Bagian "Payment" dari scope Commission (v0.9.0) yang belum pernah dibangun — v0.9.5 cuma menangani Eligibility (Pending→Eligible), bukan pembayaran aktualnya. **(1) Titip** — payout instan per transaksi/per grup Referrer (`/titip-masuk`), guard keras `deposit_status=sudah_setor` + wajib upload bukti bayar, tanpa jadwal. **(2) Komisi bulanan** (`recurring`/`limited_count`) — payout batch per Referrer (`/payout-komisi-bulanan`), jendela tanggal payout **dikonfigurasi per `CommissionRate` (per paket)** — `payout_window_start_day`/`_end_day`, NULL = kapan saja, diisi = hanya di rentang itu; tiap baris ledger dicek independen lewat rate paketnya (`CommissionPayoutService::isRowPayableNow()`), guard di server bukan cuma UI. Status transisi `Eligible`→`Paid` (`paid_at`/`paid_by`/`payment_proof_path`). Termasuk pembersihan data test (`test-daftar` + fixture anomali) + backup. | Selesai — merged `develop`→`main`, tagged `v0.9.11` |
| v0.9.12 | Billing & Finance | Perpanjang → Invoice ASLI + Lunas + Cetak 2 Tipe | Koreksi arah (keputusan Agung): Invoice mulai BENAR-BENAR dipakai (BOSS App menggantikan MixRadius/SmartOLT). Aksi "Perpanjang" sekarang membuat **Invoice ASLI** per periode + langsung LUNAS lewat `InvoiceService::markPaid()` (satu-satunya jalur sah — **caller ke-3**: dulu PATCH manual v0.3.4 + webhook Xendit v0.3.5) → OTOMATIS men-trigger pematangan **Komisi Penjualan v0.9.5** tanpa logic komisi baru. **BUKAN** mengaktifkan `GenerateDueInvoices` (tetap off) — pembuatan invoice ON-DEMAND. `RenewalInvoiceService` pakai 1 baris `subscriptions` tersembunyi per pelanggan (`status=Cancelled`, invisible untuk GenerateDueInvoices) sebagai "vehicle" (`invoices.subscription_id` NOT NULL). **Checklist `customers.tax_billable`** (default off): off → `tax_total=0` + cetakan tetap tampil "PPN 0%"; on → tax engine v0.3.3 normal (`sell_price`=DPP, PPN di atas). Guard anti-duplikat: reuse invoice yang ada (idempoten `generateForPeriod` + unique `(subscription_id, period_start, period_end)`), tidak pernah invoice ke-2. **Cetak Invoice**: browser-print (nol dependency PDF baru), 2 tipe — Standar A4 + Thermal 58/80mm (`GET /invoices/{invoice}/print?format=&width=`). Titip TETAP terpisah. **Revisi gabungan (5 bagian):** (A) `markPaid(Invoice, bool $notifyCustomer=true)` — Perpanjang lewat `false` supaya multi-bulan tak kirim N WA "payment received"; PATCH manual + webhook Xendit tetap `true`. (B) Section "Invoice" di Detail Pelanggan (`CustomerShow`) — list invoice khusus pelanggan + tombol Cetak; menu `/invoices` global tetap ada untuk overview. (C) `CommissionRateIndex` sembunyikan paket `sell_price=0` (list + guard `edit/save`). (D) "Fee Komisi" (`/titip-masuk`) diperluas jadi Titip + Bulanan (filter "Jenis Komisi"), 4 kartu ringkasan, komisi Bulanan bisa dibayar dari sini kalau jendela payout paketnya terbuka (`CommissionPayoutService::payMonthlyRow()` baru, tanpa bukti bayar); halaman "Payout Bulanan" tetap ada. (E) Menu baru "Riwayat Pembayaran" (`/riwayat-pembayaran-komisi`, `CommissionPaymentHistory`) di grup sidebar "Komisi" — list `commission_ledger` `status=Paid` (Titip + Bulanan), filter tanggal/referrer/jenis, grafik bar bertumpuk per bulan pakai Chart.js yang sudah ada (`window.commissionPaidChart`). 1616 test hijau. | Selesai — merged `develop`→`main`, tagged `v0.9.12` |
| v0.10.0 | Network         | Outage Engine                 | ONT down detection, korelasi area, incident, maintenance. **Cluster** dipecah bertahap: v0.10.1 deteksi dasar (radacct + VLAN 9 via VPN) + insiden/korelasi/pemetaan ODP (**Selesai**); v0.10.2 sweep VLAN 9 berkala (penentu Down) + self-check PPPoE + stabilitas status + tambal kebocoran task GenieACS (**Selesai**); v0.10.3 WA grup teknisi 2-arah (poll + teks + reply + ganti pilihan) + lokasi insiden (wilayah/link Maps/peta) + allowlist grup gateway + aturan insiden NAS (**Selesai**); v0.10.4 notif gangguan ke pelanggan **satu arah** (teks dari Template WA Gateway: dimulai/estimasi diperbarui/selesai) + kelas urgent gerbang v0.28 + mode uji gangguan + label "PPPoE tidak terpantau (VLAN 9 hidup)" (**Selesai**); v0.10.5 pertanyaan pelanggan **2 arah** (teks "1/2/3"/"ya"/"2 jam", bukan poll; debounce ≥ 15 menit; maks 1 pertanyaan/pelanggan/24 jam; insiden massal tanpa pekerjaan → sampel ≤ 10 pelanggan, ≥ 2 "listrik padam" → gangguan listrik; state percakapan di DB di-key nomor penerima efektif; cabang di `routeToConversationOrFallback` di atas teknisi/WO; teks pertanyaan juga di Template WA Gateway) + tiket minimal (`ticket_status`/`assigned_to` di `outage_incidents`, tab Tiket di `/outage`) + ralat jawaban + link WA absolut `OutageLink` (**Selesai**); v0.10.6 alamat bertingkat resmi Kemendagri (Provinsi→Kab/Kota→Kecamatan→Kelurahan) untuk KTP & Pemasangan + wilayah kerja teknisi per kelurahan + Wilayah Layanan (grup kelurahan resmi) + alat Seragamkan Alamat (**Selesai**); v0.10.7 utas reply/quote per tiket/insiden + @mention teknisi sesuai KODE kelurahan pemasangan (fallback semua teknisi aktif) + K3 (tolak perintah dari yang tidak ditugaskan, admin override) + K4 (ringkasan > 5 tiket / 5 menit) + K5 (minta kode bila > 1 tiket terbuka) — TANPA VLAN; v0.10.8 laporan cakupan + regresi penuh + tutup cluster; v0.10.9 (patch) perbaikan uji live v0.10.7: `message_id` kiriman grup dibaca top-level, balasan grup tidak diam (reply quoted tak cocok → jalur K5 + event `group_answer_unmatched_quote`), baseline alert otomatis saat OFF→ON — **utang uji live v0.10.7 LUNAS (2026-12-19)**. | **Done** (2026-12-19) — sub-versi: v0.10.1 (tag `v0.10.1`), v0.10.2 (`v0.10.2`), v0.10.3 (`v0.10.3`), v0.10.4 (`v0.10.4`), v0.10.5 (`v0.10.5`), v0.10.6 (`v0.10.6`), v0.10.7 (`v0.10.7`, uji live LUNAS via v0.10.9), v0.10.8 (`v0.10.8`, penutupan cluster), v0.10.9 (`v0.10.9`, patch uji live). |
| v0.10.1 | Network         | Deteksi Gangguan (radacct + VLAN 9 via VPN) | Sub-versi pertama cluster Outage. Status koneksi tiap subscription Active per tenant tiap menit (`outage:evaluate`, `LinkStatusEvaluator`): radacct (koneksi `radius`, baca-silang di PHP, bukan cross-DB join) menentukan PPPoE up/down; untuk yang PPPoE down, VLAN 9 (jalur manajemen TR-069) diperiksa lewat VPN. **Urutan cek VLAN 9 (hindari login router — keputusan Agung):** (1) SATU `/net/probe` olt-sidecar (ICMP + TCP ke PORT ConnectionRequestURL, mayoritas 58000 bukan 7547) → menjawab = up (source=probe); (2) yang diam → connection request GenieACS paralel (`connectionRequestProbe`, HTTP 5s, NBI internal ~2s, bukan Sleep 90s, maks 20/siklus, task 202 dihapus) → HTTP 200 = up (source=tr069); (3) HANYA yang gagal 1&2 DAN belum down → SATU sesi API per NAS (`vlan9RouterBackup`: lease+ARP+arp-ping, maks 20; mgmt_mac dipelajari dari lease). Pelanggan sudah-down dicek ulang HANYA via 1-2. Klasifikasi `LinkStatus` (online/checking/pppoe_issue/down/suspect/unmonitored) + `Vlan9State` + `vlan9_source`. Insiden + timeline (`OutageIncident`/`OutageLinkTransition`, `IncidentCorrelator`), pemetaan port ODP (`OdpPortBindingService`), retensi (`OutageRetentionService`/`outage:prune`). **VPN multi-NAS:** AllowedIPs peer + SNAT/FORWARD subnet manajemen dibentuk per-NAS dari `nas.tr069_management_subnet` (+OLT) oleh `vpn:sync-route-fragments` + reconcile entrypoint WireGuard. olt-sidecar endpoint baru `/net/probe {ip,port}`. Permission `outage.view`/`outage.manage`, menu "Gangguan" (`/outage`), pengaturan `/settings/outage` (saklar darurat `outage_enabled` per tenant). `outage:learn-mgmt-mac` TIDAK dijadwalkan (mac dipelajari di langkah router; perintah tetap untuk manual). | **Selesai** — merged `develop`→`main`, tagged `v0.10.1` (2026-12-03) |
| v0.10.2 | Network         | Sweep VLAN 9 berkala + Self-check PPPoE + Stabilitas Status | Sub-versi kedua cluster Outage. **`outage:vlan9-sweep` (tiap 5 menit, self-gate per tenant)** = penentu Down berkala untuk SEMUA pelanggan ber-CRU (bukan hanya yang radacct-down) — probe sidecar → connection request GenieACS → router HANYA untuk dugaan down BARU (satu sesi API per NAS). Status baru `online_vlan9` (VLAN 9 hidup, radacct diam), `pppoe_check`, `online_external` (hidup di luar boss-radius), `selfcheck_manual` (PPPoE tak terverifikasi, perlu manusia), `down_stale` (Down terkonfirmasi tanpa sinyal hidup >24 jam — tak buka insiden, tak ikut korelasi massal). `pppoe_issue` = terverifikasi putus. **`OutageSelfCheckService`**: verifikasi CR → tangga recreate WAN CT-COM / tempel ulang kredensial `radcheck`; guard berlapis (verifikasi segar, radcheck lengkap, auth boss-radius, vendor CT-COM, bukan insiden massal, cooldown 6 jam, maks 10/jam, pengecualian); mode `off`/`simulasi`/`otomatis` (tanpa reboot otomatis); tombol manual. Tab PPPoE berkelompok + tab Cakupan. **Stabilitas (v0.10.2.1):** status VLAN 9 berasal dari sweep & dipertahankan `evaluate` selama ≤ 2× interval (anti-flapping); radacct up MENGALAHKAN VLAN 9 down; histeresis CR 200/202 (selfcheck_manual hanya setelah 3× 202 beruntun tanpa 200); `area_unknown`. **Fix gate (v0.10.2.1):** Carbon 3 `diffInMinutes` bertanda → sweep terjadwal skip selamanya (diganti perbandingan instan `gt`). Tambal kebocoran task GenieACS 202 di `cpe:sync-device-status`. 3 migrasi. | **Selesai** — merged `develop`→`main`, tagged `v0.10.2` (2026-12-04) |
| v0.10.3 | Network         | WA Grup Teknisi 2-Arah + Lokasi Insiden + Allowlist Grup | Sub-versi ketiga cluster Outage. **Percakapan grup teknisi 2-arah** (`OutageGroupConversationService`, command `outage:group-conversation` tiap menit `withoutOverlapping`): alert poll "ada pekerjaan?" (YA 30/60/120 / TIDAK) + detail teks; jawab via poll ATAU teks (`G#### YA 60`/`SELESAI`/`BELUM 30`) ATAU reply (quoted_message_id); YA→Working+ETA, pengingat T-5 (poll "sudah selesai?"), BELUM perpanjang ETA, SELESAI→DoneReported, peringatan "masih N down" 10 menit, pesan pulih saat resolved; timeout 10 menit→NoAnswer; batas pesan per-insiden & per-jam. **Ganti pilihan (v0.10.3 `270a4f0`):** vote terbaru per PEMILIH menang (`group_votes` JSON, nomor di-hash) — YA→TIDAK batalkan `eta_at`, TIDAK→YA set ETA baru, ganti ETA perbarui; balasan "Jawaban diubah oleh {nama}" (bukan "Diterima" kedua); vote kosong diabaikan+dicatat; pilihan sama diulang → tanpa balasan; `customer_notified_at` = penanda kunci v0.10.4. **Otorisasi** = anggota grup gangguan terdaftar (route eksplisit `resolveStrict`, bukan fallback Support); baseline insiden lama tidak di-alert; aturan insiden NAS baru (G0080/G0081 ditutup `closed_nas_rule`). **Lokasi insiden** (`IncidentLocationService`): wilayah = `olt_devices.region_name` → nama OLT non-hostname → alamat (hostname TAK PERNAH tampil di WA); label per scope; link Maps ≤3 ODP; halaman `/outage/{code}/peta` (Leaflet). Kolom `olt_devices.region_name` ("Nama Wilayah", diisi admin di `/olt-devices`). Insiden uji `held` + `outage:test-group-alert` (`--resolve`/`--cleanup`). **Gateway Go:** allowlist grup inbound ber-HMAC persisten (sinkron dari `/settings/outage`), payload `is_group`/`quoted`, kirim poll + terima `poll_vote`, retry webhook 3×. Diuji Agung lewat HP (YA→T-5→SELESAI) & disetujui. | **Selesai** — merged `develop`→`main`, tagged `v0.10.3` (2026-12-05) |
| v0.10.4 | Network         | Notif Gangguan ke Pelanggan (Satu Arah) | Sub-versi keempat cluster Outage. **Notifikasi gangguan satu arah ke pelanggan** untuk insiden MASSAL yang dijawab YA teknisi di grup: tahap `started` (perbaikan dimulai + ETA), `updated` (ETA diperbarui), `resolved` (selesai). 3 event `WhatsappEventType` **di luar `autoEvents`**: `outage_customer_notice`, `outage_customer_notice_updated`, `outage_customer_notice_resolved` — teks dikelola admin di **Template WA Gateway** (tab "Template Pesan", grup "Gangguan", daftar placeholder per kartu), bukan lagi kolom teks di `outage_settings` (3 kolom di-drop). Variabel `{customer_name}{region}{eta}{company_name}{cs_number}` (`{eta}` "HH:MM"/"HH:MM besok"/"HH:MM, j M" zona Asia/Jakarta; `{company_name}`/`{cs_number}` dari `CompanyProfileService`). **`CustomerAutoSendGate` kelas urgent** (3 event ini): hanya melewati cek jendela jam + plafon gabungan + slot batch (tanpa delay) — cek lain (opt-out, saklar `customer_auto_notify_enabled`, template aktif, sesi, pemutus, **Mode Uji**) TETAP berlaku. **`OutageSendContext`** (dijaga tes arsitektur): insiden TEST → nomor uji, awalan "[UJI → {nama}]". **`OutageCustomerNotifier`**: kelayakan down terverifikasi, eksklusi (id 34/571/572/573 + opt_out), batas per-insiden/per-jam, dedup, `customer_notified_at` (kunci: hanya TIDAK diblok setelah pelanggan diberi tahu). `customer_notify_mode` off/uji/aktif. Tabel `outage_customer_notifications`. Panel "Notif Pelanggan". Label "PPPoE tidak terpantau (VLAN 9 hidup)". **Fix `{region}`**: `IncidentLocationService::customerNoticeRegion()` (region_name → ODC/ODP → desa/kelurahan ringkas → "lokasi Anda") + `areaFromAddress` tak lagi memotong di tengah kata (berhenti di Kec/Kab/Kota/RT/RW/koma). Diuji Agung (insiden TEST → nomor uji) & disetujui. | **Selesai** — merged `develop`→`main`, tagged `v0.10.4` (2026-12-07) |
| v0.10.5 | Network         | Pertanyaan Dua Arah ke Pelanggan + Tiket Minimal | Sub-versi kelima cluster Outage. **Pertanyaan 2 arah ke pelanggan** (balas angka 1-4 / kata kunci / durasi): 1 listrik padam, 2 modem dimatikan sebentar (ETA +1 jam), 3 dimatikan lama (ETA 21:00 / +3 jam bila lewat), 4 tidak tahu → tiket. 4 event `WhatsappEventType` **di luar `autoEvents`** (`outage_customer_inquiry`/`_ack`/`_followup`/`_closed`, teks di Template WA Gateway grup "Gangguan"). **Pemicu:** individual (insiden scope=customer down ≥ `inquiry_debounce_minutes` 15 menit, `outage:customer-conversation` tiap menit) + sampel massal (≤ `mass_inquiry_sample_size` 10 dari hook `no_work`/`no_answer`; ≥ `mass_power_threshold` 2 "listrik padam" → `cause=power_outage`, berhenti). Eksklusi (34/571/572/573 + opt_out + bukan down) + cooldown 24 jam. **Follow-up** "modem sudah dinyalakan? 1/2" saat ETA tiba & masih down → sudah: pantau 15 menit → tiket; belum: perpanjang 1×. **Tanpa jawaban 30 menit → tiket.** **Ralat jawaban** (jawaban terbaru menang, "Jawaban Anda kami perbarui:" + info grup "jawaban diralat → …"; ganti ke 4 → tiket; ralat dari 4 → tiket belum-diambil dibatalkan, sudah-AMBIL dibiarkan + info grup; jawaban sama → tanpa balasan). **Pesan tak dikenali SETELAH menjawab** → diteruskan ke alur japri lama (tanpa bantuan); bantuan maks 2× hanya SEBELUM menjawab valid. **Tiket minimal** (`outage_incidents.ticket_status` null/open/in_progress/done/cancelled, `ticket_assigned_user_id`/`_label`): dibuka dari alur pelanggan; `G#### AMBIL`→Ditangani, `G#### SELESAI`→Selesai (satu balasan gabungan bila bertiket); masih down 10 menit setelah SELESAI → dibuka lagi. Tab "Tiket" + panel "Percakapan Pelanggan" di `/outage`. Tabel `outage_customer_conversations` (+ `answer_signature`), setting `inquiry_*`, command `outage:customer-conversation` + `outage:test-customer-inquiry`. **Helper `App\Support\Outage\OutageLink`** (link WA absolut dari `config('app.url')`, bukan `route()` yang ber-host `boss-nginx` di request webhook). Mode uji: insiden nyata disimulasikan (nol kirim/percakapan); insiden TEST ke nomor uji (maks 1 pertanyaan). Diuji Agung dari HP (1/2/4, ETA lintas tengah malam, follow-up→tiket, bantuan "xyz", timeout→tiket, ralat, AMBIL/SELESAI, link https) & disetujui. | **Selesai** — merged `develop`→`main`, tagged `v0.10.5` (2026-12-08) |
| v0.10.6 | Network         | Alamat Bertingkat Resmi + Wilayah Kerja Teknisi per Kelurahan | Sub-versi keenam cluster Outage. **Alamat bertingkat resmi Kemendagri** (Provinsi→Kabupaten/Kota→Kecamatan→Kelurahan/Desa) untuk alamat KTP DAN Pemasangan, di atasnya field "Alamat lengkap" teks bebas + checkbox "Sama dengan alamat KTP". Data wilayah dari **cahyadsn/wilayah (MIT, Kepmendagri 2025, 38 provinsi, 91.599 baris)** disimpan `app/database/seeders/data/wilayah.csv` + `WilayahSeeder` idempoten — **tanpa API luar saat runtime**. Tabel `reg_provinces/regencies/districts/villages` (kode titik sbg PK). `customers.ktp_village_code`/`install_village_code` (kode resmi); `customers.address` teks KTP lama TIDAK diubah; `install_village/district/regency` teks parse lama dipertahankan sbg sumber alat Seragamkan. **`RegionPicker`** (Livewire `#[Modelable]`, cascade+cari, default Jateng/Cilacap) di Registrasi (KTP+Pemasangan) & Detail Pelanggan; **API registrasi** terima kode (opsional, kompatibel mundur). **`technician_villages`** (kode kelurahan) = kunci pencocokan teknisi v0.10.7; Manajemen Staff: checkbox kelurahan per kecamatan + cari + centang massal via Wilayah Layanan. **Wilayah Layanan** jadi grup kelurahan resmi (bukan teks). **Alat "Seragamkan Alamat"** (`/customers/seragamkan-alamat`): petakan desa parse lama → kode resmi massal (saran otomatis prioritas Cilacap). `CustomerRegionResolver`/`IncidentLocationService` berbasis kode. Filter Daftar Pelanggan (Wilayah via kode + "perlu dicek"). Diuji Agung lewat UI/HP (Seragamkan, Wilayah Layanan, kelurahan teknisi, registrasi bertingkat) & disetujui. | **Selesai** — merged `develop`→`main`, tagged `v0.10.6` (2026-12-08) |
| v0.10.7 | Network         | Utas Reply Tiket + @mention Teknisi per Kelurahan (K3/K4/K5) | Sub-versi ketujuh cluster Outage. **Utas reply/quote per tiket/insiden** di grup teknisi: balasan sistem mereferensikan pesan tiket asli (`quoted_message_id`), gateway `send-group` mengembalikan `message_id` + dukungan `quoted`/`mention`. **@mention teknisi sesuai KODE kelurahan pemasangan** pelanggan terdampak (`CustomerRegionResolver`/`technician_villages`; fallback semua teknisi aktif bila tak ada yang cocok). **K3** tolak perintah tiket (`AMBIL`/`SELESAI`/dll) dari teknisi yang BUKAN ditugaskan — admin override diizinkan. **K4** ringkasan tunggal bila > 5 tiket terbuka dalam 5 menit (anti-banjir). **K5** minta kode tiket bila teknisi punya > 1 tiket terbuka saat membalas tanpa `G####`. Gateway `GET group-participants`. Perbaikan N+1 di `outage:evaluate` (tutup write per-pelanggan `customer_link_states`). **Bump whatsmeow `20260904` → `20261209`** memperbaiki "Client outdated (405)". | **Selesai — utang uji live WA LUNAS 2026-12-19** (uji live via patch v0.10.9; bug yang hanya terlihat live diperbaiki di sana). Merged `develop`→`main`, tagged `v0.10.7` (2026-12-16) |
| v0.10.8 | Network         | Penutupan Cluster Outage Engine (regresi penuh + potret cakupan) | Sub-versi penutup cluster v0.10.0. Regresi penuh (SQLite, menjangkau `radius_db`/`vpn_pki`/tz Jakarta) + `go test` gateway + pytest olt-sidecar; potret cakupan read-only (status link per subscription Active, pelanggan ber-CRU/mgmt_mac/port ODP/kode kelurahan/needs_review, teknisi+kelurahan, insiden 30 hari massal vs individual + verified, tiket per status, notif/pertanyaan pelanggan, durasi `outage:evaluate`/`outage:vlan9-sweep`); ringkasan arsitektur Outage Engine di CLAUDE.md; backlog cluster digabung. Tanpa perubahan kode (docs + closure). | **Selesai** — merged `develop`→`main`, tagged `v0.10.8` (2026-12-16) |
| v0.10.9 | Network         | Patch Uji Live v0.10.7 (message_id grup + balasan grup tak diam + baseline otomatis) | Patch cluster v0.10.0 dibuka kembali, memperbaiki temuan uji live v0.10.7 (bug yang hanya tampak di live). **(1)** `SendWhatsappGroupMessageJob` membaca `message_id` dari TOP-LEVEL envelope gateway (fallback `data.message_id` untuk kompatibilitas) — sebelumnya hanya baca `data.message_id` → `gateway_message_id` NULL → `ticket_message_id` tak ter-harvest → reply quoted tak cocok → diam. 10 pembaca respons gateway lain diperiksa; hanya ini yang cacat. **(2)** Balasan grup tidak boleh diam: di `handleGroupAnswer`, reply ber-`quoted_message_id` yang tak cocok insiden mana pun → diperlakukan seperti perintah tanpa kode (jalur K5: 1 tiket terbuka → terapkan; > 1 → minta kode; 0 → "Tidak ada tiket terbuka yang cocok.") + event `group_answer_unmatched_quote`; perintah valid yang tetap tak bisa diproses → selalu ada balasan singkat; obrolan biasa tetap diabaikan. **(3)** Baseline alert otomatis: `OutageSettingService::baselineForGroupAlertToggle()` set `group_alert_baseline_at = now()` saat `group_alert_enabled` OFF→ON (ON→ON tak mengubah). Laravel-only (tanpa migrasi, gateway tak diubah). Diuji Agung dari HP 2026-12-19 (grup "TEST Gangguan", insiden TEST G0634): tiket + daftar teknisi; reply "ambil" tanpa kode diterima (admin override); reply "Selesai"/"Ambil" dari non-pengambil ditolak; SELESAI pengambil; minta kode saat > 1 tiket → **disetujui, utang uji live v0.10.7 LUNAS**. | **Done** (2026-12-19) — merged `develop`→`main`, tagged `v0.10.9` |
| v0.11.0 | Customer App    | Mobile Self-Service Portal    | Auth guard customer terpisah, ganti password (OTP), cek pemakaian, bayar tagihan               | Backlog |
| v0.12.0 | Network         | PPPoE Provisioning, Technician API & Template Konfig CPE | Provisioning kredensial PPPoE (`radcheck`) hasil instalasi teknisi — di luar scope v0.7.5 karena `work_order_devices` tidak punya link balik ke `radcheck`. Sekalian API/otorisasi resmi teknisi/bot WhatsApp submit device (menggantikan bridge CS manual sementara dari v0.7.5). **Template Konfig CPE:** matriks Paket × Tipe Modem yang menyimpan config WAN default per kombinasi (reuse struktur `RemoteWanConfig` per-template, bukan singleton global) dan mendorongnya ke device saat aksi Ganti Paket (push mode) — scope detail (skema tabel baru, mekanisme push, integrasi ke alur Perpanjang/PSB) menyusul saat decision-gate sprint (BOSS-003). | Selesai — merged `develop`→`main`, tagged `v0.12.0`. Cluster 7 sub-versi (v0.12.1-v0.12.7): PPPoE Provisioning ke `radcheck` (binding otomatis + manual), Technician-scoped API + model klaim Work Order (claim/scan device/OTP konfirmasi WhatsApp), Template Konfig CPE + Push Konfig manual/otomatis (Ganti Paket, PSB baru). Detail lengkap: CHANGELOG.md v0.12.0. |
| v0.13.0 | Komunikasi      | WhatsApp 2-Arah (Inbound + State Machine Percakapan) | Infrastruktur pesan masuk untuk `whatsapp-gateway` (kini Go/whatsmeow, bukan lagi Baileys — lihat CLAUDE.md "Migrasi whatsmeow") — sejak v0.4.0 baru outbound-only. Mencakup listener inbound message, state machine percakapan per sesi, routing pesan masuk ke handler yang sesuai. Fondasi/wajah percakapan untuk fitur yang sudah/akan dibangun API-first di modul lain (bot WhatsApp jadi consumer tambahan, bukan desain ulang) — TIDAK termasuk logic bisnis spesifik per modul, itu tetap di endpoint masing-masing. | In Progress — decision-gate desain sudah dilakukan (state Redis+audit Postgres di v0.13.2, auth teknisi via match phone di v0.13.3, WA-bot PSB di v0.13.4), prasyarat blocking "WO Auto-Dispatch Scheduling + Notifikasi" (v0.26.0) **Done** 2026-09-17 — v0.13.4 sendiri kemudian dipecah jadi 3 sub-versi (2026-09-21, decision-gate lanjutan): **v0.13.4.1 (Klaim WO via signed-link) Selesai**, **v0.13.4.2 (Aktivasi via signed-link) — dipecah 3 sub-versi** (`.2.1` service aktivasi Selesai (merged develop->main, tag v0.13.4.2.1, 2026-10-26) · `.2.2` web form+WiFi+event-WA Selesai (merged develop->main, tag `v0.13.4.2.2`, verifikasi browser Agung 2026-10-27) · `.2.3`=lama) dan **v0.13.4.3 (Close WO via signed-link)** masih Backlog biasa, belum ada decision-gate detail — lihat detail v0.13.4.2 di akhir baris ini. **v0.13.1 (listener pesan masuk + webhook mentah ke Laravel) Selesai** — merged `develop`→`main`, tagged `v0.13.1`. Cluster 5 potongan: listener Go/whatsmeow (`events.Message`, filter IsFromMe/IsGroup) + webhook `NotifyIncomingMessage` + tabel `whatsapp_incoming_messages` (simpan mentah, tanpa state machine); tab "Pesan Masuk" di WhatsApp Gateway UI + scoping `reseller_id` (resolve dari `session_key` saat webhook diterima, tidak pernah menolak webhook kalau reseller tidak ketemu); fix bug `ResellerContext` tidak persist antar request Livewire di `render()`/visibilitas tab (root cause: route internal Livewire `POST .../livewire/update` tidak pernah dibungkus middleware `reseller.context`, yang cuma jalan di route GET awal); fix bug KELAS SAMA di 4 action methods (`createSession`/`editTemplate`/`saveTemplate`/`resetTemplateToDefault`) yang masing-masing memanggil `app(ResellerContext::class)` sendiri; rename label UI "Antrian"→"Pesan Keluar" (nama internal `tab`/`setTab('antrian')`/route/tabel tetap tidak berubah). **4 perbaikan pasca-rilis** (bug LID, bug ResellerContext render+action methods, bug cegah-dobel-session, tombol Logout reseller) — lihat section "Perbaikan Pasca-Rilis v0.13.1" di bawah, BUKAN sub-versi/tag baru, murni patch atas tag `v0.13.1` yang sudah ada. **v0.13.2 (state machine percakapan inti) Selesai** — merged `develop`→`main`, tagged `v0.13.2`. Fondasi GENERIK (`App\Services\Whatsapp\WhatsappConversationStateService`) — belum ada business logic PSB/OTP spesifik (itu v0.13.3/v0.13.4): state aktif di Redis (`Cache::` facade, key `wa-state:{phone}:{scope}` + pointer `wa-active-scope:{phone}`, TTL 2 jam flat bukan sliding), audit trail terpisah append-only di Postgres (`whatsapp_conversation_logs`, direction inbound/outbound/system). **v0.13.3 (auth teknisi + fallback) Selesai** — merged `develop`→`main`, tagged `v0.13.3`. `App\Services\Whatsapp\WhatsappTechnicianAuthService::resolveAuthorizedTechnicianForActiveWorkOrder()` — guard reusable murni (belum ada business logic PSB, itu v0.13.4): `technicians.phone` (ternormalisasi) cocok `work_orders.technician_id` dengan status IN (assigned, in_progress). Pesan masuk yang tidak match state aktif (v0.13.2) di-routing 2 cabang baru: teknisi terautorisasi tanpa state aktif → balas "fitur sedang dikembangkan" (`WhatsappEventType::TechnicianFeaturePending`); tidak match apa pun → fallback generik lewat sesi "direct" (`WhatsappEventType::UnrecognizedMessageFallback`). Dua keputusan desain: edge case 1 teknisi dengan >1 WorkOrder aktif sekaligus → pilih yang `updated_at` PALING BARU (dilaporkan eksplisit, bukan dipilih diam-diam); guard tambahan `TechnicianStatus::Active` ditambahkan sebagai defense-in-depth (tidak diminta eksplisit di instruksi awal). Detail lengkap: CHANGELOG.md v0.13.1/v0.13.2/v0.13.3. **v0.13.4.1 (Klaim WO via signed-link) Selesai** — merged `develop`→`main`, tagged `v0.13.4.1`, 2026-09-21. Teknisi utama meng-klaim WO lewat signed URL public (`URL::temporarySignedRoute`, middleware `signed`, TANPA login/session sama sekali — signature itu sendiri = otorisasi) yang dikirim WhatsApp saat dispatch/reminder (`WorkOrderDispatchService::sendTo()`, link UNIK per teknisi), mencatat partner kerja (`work_order_claim_partners`, GENUINELY terpisah dari `work_order_technicians` v0.12.3), alat non-modem (`work_order_tool_usages`, quantity+siapa bawa) dan modem (`work_order_modem_units`, WAJIB per-unit serial_number+mac_address, tanpa stok) dalam SATU form/transaksi. **Klaim TIDAK PERNAH mengubah `WorkOrderStatus`** — cuma menambah metadata `work_orders.claimed_at`/`claimed_by_technician_id` (murni timestamp+FK). Submit kedua ke WO yang sudah diklaim (link lama masih valid, atau race 2 tab) DITOLAK — `lockForUpdate()` di dalam transaksi + `WorkOrderAlreadyClaimedException`, controller menampilkan halaman read-only (siapa klaim + data tersimpan), bukan form kosong/overwrite diam-diam. Reminder harian untuk WO yang sudah diklaim TETAP mengirim WA (bukan skip) tapi lewat event type BARU `WhatsappEventType::WorkOrderClaimedReminder` (dikonfirmasi eksplisit Agung sebelum dibuat, sesuai governance "no new WhatsappEventType without asking") — TANPA `claim_link` (sudah tidak relevan), HANYA ke teknisi yang genuinely klaim (bukan broadcast). CRUD sederhana master data `tool_types` (`App\Livewire\Installation\ToolTypeIndex`, `/tool-types`, seed 4 item: Dropcore/Adapter/Patchcore/Adaptor Modem per tenant) ikut dibangun di sub-versi ini. Verifikasi: scoped test (Installation 165/165, Whatsapp 160/161 — 1 gagal pre-existing tidak terkait), verifikasi manual browser DILEWATI atas izin eksplisit Agung (sedang pakai HP), dicatat sebagai pengecualian. **v0.13.4.2 (Aktivasi via signed-link) — dipecah 3 sub-versi (decision-gate 2026-10-26, cluster OMCI v0.23.0 sudah Closed).** Ide lama **"fixed pool preset slot" GenieACS → GUGUR**: tidak pernah ada di kode (dikonfirmasi `grep`), dan jalur per-device sudah digantikan `ZtpOrchestratorService::provision()` yang TERBUKTI ke hardware (v0.23.8.6c) — bukan preset GenieACS pasif. **4 keputusan terkunci v0.13.4.2 (Agung 2026-10-26)**: (1) WO → InProgress HANYA lewat `WorkOrderService::startFromActivation()` (assign ke pengklaim lalu start; aturan transisi `WorkOrderStatus` TIDAK dilonggarkan — sah hanya dari Ready/Assigned); (2) username PPPoE SELALU `{cid}@ppp.bajastu.id` + password `wifijadipasti`, BLOKIR bila pelanggan sudah punya username lain di radcheck (migrasi), tanpa `cid` DITOLAK; (3) cakupan dasar = salin modem + bind CPE + tulis radcheck (WiFi dipush saat ONU online di .2.2; pemicu OMCI/ZTP TIDAK termasuk); (4) event type WA baru untuk link aktivasi DISETUJUI tapi dikerjakan di .2.2. **`v0.13.4.2.1` (Service aktivasi, tanpa UI) SELESAI (merged `develop`->`main`, tagged `v0.13.4.2.1`, 2026-10-26; verifikasi = scoped test hijau, tanpa UI)** — `WorkOrderActivationService::prepare(WO, Technician)` (guard berurutan → DB::transaction: salin `work_order_modem_units`→`work_order_devices` idempoten, `CpeBindingService::bindFromWorkOrder` [pending boleh], `RadcheckWriterService::write()` [kini atomik, dibungkus transaksi koneksi `radius`], `WorkOrderService::startFromActivation`); `WorkOrderActivationException` (pesan Indonesia per penyebab); framed_pool/VLAN disumberkan `TestCredentialSyncService::deriveLiveWanParams()` (read-only, nol sentuh device). Tanpa UI/route/controller/WA/event type. Test: `WorkOrderActivationServiceTest` (9) + `RadcheckWriterServiceTest` (4). **`v0.13.4.2.2` (Selesai — verifikasi manual browser Agung 2026-10-27: form aktivasi + guard nama + alur klaim→aktivasi jalan; merged `develop`→`main`, tagged `v0.13.4.2.2`. BELUM diuji ONU fisik — tahap "ONU online" dan "WiFi terkirim" hanya diuji via test + jalur tertunda→reconcile; SN modem uji fiktif `TESTSN0001`. Template WA `work_order_activation_ready` di-seed ke DB utama via `firstOrCreate` 2026-10-26 — lingkungan lain WAJIB `db:seed --class=WhatsappMessageTemplateSeeder`. Catatan UI polish form publik teknisi dipindah ke Backlog Sprint UI, lihat section di bawah. Sisa cluster: `v0.13.4.3` tutup WO, `v0.13.4.2.3` pemicu OMCI/ZTP, `v0.13.5`, `v0.13.6`.) **`v0.13.4.2.3` (Pemicu OMCI/ZTP saat aktivasi) — SELESAI DORMANT, merged `develop`→`main`, tag `v0.13.4.2.3` (2026-11-18). **STATUS JUJUR: pemicu + discovery baca ZTE nyata (SN uji `CMDCA102B7D9` terbaca di `onu_uncfg_list` OLT #1) + pengaman + status `ztp_*` + event `onu_provisioning_failed` + saklar `ztp_on_activation_enabled`(default OFF)+gerbang env TERBUKTI; provisioning yang MENULIS ke OLT BELUM terbukti sama sekali** — job sekarang gagal aman di `ZteC300OltAdapter::pushWanInternetOmci` karena `onu_id`/`onu_type`/`tcont_profile`/`traffic_profile`/`vlan_mgmt`/`vlan_bridge` tidak disuplai (NOL perintah ke OLT, walau kedua gerbang dinyalakan). **Wiring parameter OMCI ini BELUM dikerjakan & BELUM punya slot bernama** — `v0.23.8.5b` di baris v0.23 adalah "Verifikasi device" (jalur TR-069 CT-COM/E04ID), BUKAN wiring onu_id ke job ini; onu-id ZTE sendiri masuk backlog v0.23 butir (1). **ATURAN KESELAMATAN wiring nanti**: onu-id JANGAN dari indeks uncfg (id 1 PON `gpon-olt_1/3/12` sudah dipakai SN `CIOT17092318` "Hambalang Baru") — ambil id bebas terkecil dari `onu_baseinfo`, cek ulang sebelum tulis, batalkan bila SN lain menempati; pemulihan `no onu <id-uji>` hanya setelah baseinfo konfirmasi. **Catatan operasional**: event `onu_provisioning_failed` masuk grup support PRODUKSI "Token Wifi - Support - Bajastu" (jid `120363315132303139@g.us`, route default) — arahkan ke grup uji sebelum uji berikutnya. Detail: CLAUDE.md "Pemicu OMCI/ZTP saat Aktivasi".** Aktivasi men-dispatch job antrean `ProvisionOnuViaZtp` (afterCommit) yang menemukan ONU di OLT benar via pembacaan read-only sidecar (`OnuDiscoveryService`: ZTE SN di uncfg / E04ID MAC deny-default / G02ID SN resolve), lalu `ZtpOrchestratorService::provision`; gagal -> `WhatsappEventType::OnuProvisioningFailed` ke grup NOC (bukan pelanggan), aktivasi/radcheck TAK PERNAH di-rollback. **TEMUAN: ZTE C300 produksi `omci_channel_enabled`=TRUE (bukan false) -> dimitigasi GERBANG KODE KERAS `OLT_ZTP_OMCI_ACTIVATION_ENABLED` default FALSE** (ZTE tak pernah dijalankan sampai gate dinyalakan sadar). Uji semua mock (OnuDiscoveryServiceTest 5 + ProvisionOnuViaZtpTest 7, nol sentuh perangkat); **BELUM terbukti hardware**. Kolom audit `work_orders.ztp_*` (migration belum di-migrate server). Detail: CLAUDE.md "Pemicu OMCI/ZTP saat Aktivasi (v0.13.4.2.3)".** — web form aktivasi signed-link `work-orders.activate.show|submit|status` (`WorkOrderActivationController`, middleware `signed`+`throttle:20,1`, hanya teknisi pengklaim) + guard "ketik nama pelanggan" (`WorkOrderActivationService::normalizeName` = trim+rapikan spasi+case-insensitive PERSIS, server-side wajib) + `activateFromForm()` menyimpan ssid/wifi_password ke `work_order_devices` (kolom `wifi_password` cast `encrypted`, tak pernah plaintext di DB/log/response) + push WiFi via `CpeActionService::setWifiCredentials` saat ONU online, TERTUNDA ke `ReconcileCpeDevices`→`provisionWifiIfPending` saat ONU offline (dikonfirmasi B0 membaca ssid/wifi dari `work_order_devices`, nol mekanisme baru) + halaman status async (meta-refresh ringan sampai semua tahap selesai) + idempoten (submit ulang/InProgress → halaman status, bukan error) + event type WA BARU `WorkOrderActivationReady` (`{technician_name}{customer_name}{work_order_id}{activation_link}`, dikirim ke teknisi pengklaim saat klaim sukses lewat `WorkOrderDispatchService::notifyActivationReady`; gagal kirim WA TIDAK menggagalkan klaim) + tombol "Lanjut Aktivasi" di halaman sukses klaim & read-only klaim (hanya pengklaim). Test: `WorkOrderActivationFormTest`(8)+`WorkOrderActivationServiceTest`(9)+`RadcheckWriterServiceTest`(4); Whatsapp 161 lulus (1 pre-existing fallback gagal, bukan scope ini). **`v0.13.4.3` (Close WO via signed-link) Backlog** — link penutupan WO terpisah, belum ada decision-gate detail. **`v0.13.4.3.1` (Form web tutup WO) — SELESAI** (merged `develop`→`main`, tagged `v0.13.4.3.1`; verifikasi browser Agung 2026-11-02: klaim → aktivasi → tutup, teks persyaratan ter-render, tanda tangan, 6 foto). Form web signed-link tutup WO: GERBANG KERAS jalur web (ONU online + WiFi terkirim), 6 foto wajib di semua jalur, tanda tangan pelanggan + ketik ulang nama, S&K DINAMIS dari v0.19.1 (snapshot ter-render nama PT/nominal/CS + `terms_version`), hardening upload tanda tangan tanpa GD/Imagick, link tutup (`{close_link}`) di WA aktivasi. **Gerbang diuji dengan FLAG DATA (cpe_devices.status=online + wifi_provisioned_at) karena BELUM ada ONU fisik — uji ONU nyata PENDING.** Data uji WO #9 dibersihkan tuntas setelah verifikasi (backup `/opt/boss-backups/pre-wo9-cleanup-2026-11-02.sql`). **`v0.13.5.1` (Kirim media WhatsApp generik — gambar+PDF) — SELESAI** (merged `develop`→`main`, tagged `v0.13.5.1`; dirilis 2026-11-03 dini hari WIB + uji nyata ke nomor Agung: PNG + PDF kecil TERKIRIM via sesi "direct" — **JPEG/foto kamera nyata BELUM diuji, akan teruji di v0.13.4.3.2**). Transport base64-in-JSON (HMAC atas raw body, tidak berubah); endpoint Go baru `POST /sessions/{key}/send-media` + `/send-group-media` (`cli.Upload`+Image/DocumentMessage, timeout media konfigurabel, thumbnail JPEG stdlib best-effort, semafor konkurensi); whitelist MIME `image/jpeg,image/png,application/pdf`, cap 16 MB, caption ≤1024. Laravel: kolom aditif `whatsapp_message_logs.attachment` (json, objek tunggal {disk,path,mime,filename,caption} menunjuk disk PRIVAT, bukan URL), DTO `WhatsappAttachment` (prefiks diizinkan `work-order-photos/`+`invoice-pdfs/`, anti-traversal/absolut, hook ownership tenant via WorkOrder, re-validasi MIME dari ISI file finfo + ukuran saat kirim = gagal permanen), job media (timeout dinaikkan, base64 tak pernah di-log), builder `queueMediaBatchForGroup` (N lampiran=N log FIFO, caption di foto pertama). **TANPA event type baru.** **RILIS butuh `docker compose up -d --build whatsapp-gateway` + recreate `boss-whatsapp-worker` (entrypoint `--timeout=120`) + `REDIS_QUEUE_RETRY_AFTER`≥150 pada JENDELA yang disetujui Agung** (restoreAll menyambung sesi otomatis; putus beberapa detik). Urutan berikut: **v0.13.5.1 (ini) → **v0.13.4.3.2 (grup WA "WO selesai" berfoto) SELESAI** (merged `develop`→`main`, tag `v0.13.4.3.2`, 2026-11-03; hook `DB::afterCommit` di akhir `WorkOrderService::complete()` dengan try/catch → close TAK PERNAH terblokir WA, fires tepat sekali; event `work_order_completed` = 1 teks ringkasan + 6 foto berlabel "n/6 <jenis> · WO #id", password literal "****" (password WiFi nyata tak pernah dikirim), 6 job independen best-effort; upload foto close-WO dibatasi **JPG/PNG maks 10 MB** (WebP di-drop karena gagal whitelist media WA); rilis: `db:seed WhatsappMessageTemplateSeeder` untuk `work_order_completed` sudah dijalankan di server 2026-11-03, TANPA rebuild gateway; **uji nyata 2026-11-03 (WO #10): 7 pesan ke grup uji ~59 dtk, JPEG kamera asli pertama kali teruji (75–283 KB), nol kebocoran password, nol pesan ke grup produksi; foto mendekati 10 MB BELUM teruji (ditolak di form sebagai pengaman)**) → langkah infra GD/Imagick (prasyarat logo di PDF) → v0.13.5.2 (PDF invoice + wiring CompanyProfileService; keputusan: kirim otomatis saat invoice TERBIT vs manual — usulan PENGAMAN: default MANUAL dulu + konfirmasi nomor tujuan, karena salah-kirim ke customer.phone berisiko)**. Urutan lama: **v0.13.5 (kirim media gateway + PDF invoice) → v0.13.4.3.2 (grup WA "WO selesai" berfoto, event type `work_order_completed` disetujui) → v0.27.0 (Biaya Registrasi/Perangkat/Kepemilikan)**. v0.19.1 sudah Selesai; persyaratan dinamis SUDAH DISAMBUNG: teks di form + snapshot `work_order_signatures.terms_snapshot` kini = `TermsRenderer::render(versi aktif installation_terms tenant, konteks nyata)` — Profil Perusahaan (nama PT/alamat/CS, override nomor CS reseller bila pelanggan berreseller), `{biaya_bulanan}` snapshot `ppp_packages.sell_price` (tanpa promo_price), `{nama_paket}`, pelanggan, `{tanggal}`; `terms_version` = nomor versi `installation_terms` aktif (seed v1 idempoten bila tenant belum punya, tidak memblokir; profil kosong → fallback jelas, tidak memblokir). **`WorkOrderDispatchSettings::DEFAULT_CLOSE_TERMS` + kolom `work_order_dispatch_settings.close_terms_text`/`close_terms_version` = DEPRECATED** (tidak dipakai lagi; kolom dibiarkan, tidak di-drop). Lanjutan: uji WO #9, lalu merge `develop`→branch→develop→main. Urutan: v0.19.1 → **lanjutan v0.13.4.3.1 (ini)** → v0.13.5 → v0.13.4.3.2 → v0.27.0. **Cluster v0.13.0 (WhatsApp 2-Arah) CLOSED 2026-11-21 (penutupan v0.13.7)** — regresi penuh di container throwaway (develop `cf32c34`, www-data, sqlite in-memory): **2764 test / 8421 asersi, 0 gagal, 0 error** (~25 mnt, 9 deprecation notice non-gagal); Pint `--test` 3 isu pra-ada (backlog Network/bootstrap, bukan cluster 13); 22 tag anotasi v0.13.* semua di main. **TANPA tag penutupan** (konvensi v0.23: sub-versi penutup tak di-tag; tag terakhir cluster = `v0.13.6`). Isi cluster + daftar "BELUM terbukti/ditunda" + catatan GO-LIVE: CLAUDE.md "v0.13.0 Cluster Closure". |
| v0.13.4.4 | Komunikasi | Multi-Grup Notifikasi WA + Routing per Kategori | Menggantikan grup tunggal `work_order_dispatch_settings.wa_group_jid` (deprecated, kolom dibiarkan) dengan beberapa grup per tenant (`whatsapp_notification_groups`, terikat `session_key` 'direct'\|reseller_id, satu ditandai `is_default`) + routing per kategori (`whatsapp_group_routes`, kategori = nilai `WhatsappEventType`). 3 kategori dirutekan (daftar const `WhatsappGroupCategory`, tambah tanpa migrasi): `work_order_dispatched`, `work_order_claimed_reminder`, `work_order_completed`. `WhatsappGroupRouter::resolve(tenantId, category)` = routing aktif → grup, else default aktif sesi 'direct', else null (SKIP DIAM-DIAM). Kirim grup SELALU lewat sesi milik grup (`group->session_key`), BUKAN reseller_id WO — menutup bug laten (grup direct di-antre lewat sesi reseller yang belum tentu anggota). UI di "Konfig WA Gateway" (Livewire `Settings\WorkOrderDispatchSettings`): Daftar Grup (tambah dari daftar grup bot sesi direct + label, set Default, aktif/nonaktif, hapus — Default tak bisa dihapus/nonaktif selama ada grup lain) + Routing Notifikasi (kategori → dropdown grup, kosong = Default). Permission tetap `work_orders.manage`. Migrasi data idempoten: `wa_group_jid` lama → 1 grup default. **BACKLOG: UI grup per-reseller** (model/resolver sudah dukung `session_key` reseller, UI baru sesi 'direct'). Rilis: `php artisan migrate` wajib + `db:seed WhatsappMessageTemplateSeeder` (template `work_order_completed` dari .3.2); TANPA rebuild gateway. **UI poles:** Routing TIDAK auto-save (tombol "Simpan Routing" eksplisit + penanda perubahan), Daftar Grup aksi langsung dengan flash tiap aksi, label otomatis terisi nama asli grup (guard tak timpa ketikan manual) + teks "Nama di WhatsApp" per baris. **Backlog baru:** (a) halaman klaim WO sadar status → **diputuskan v0.13.4.5 (Agung 2026-11-04), lihat baris di bawah**; (b) UI grup per-reseller (model/resolver sudah dukung `session_key`); (c) CID di pesan WA terbaca WhatsApp sebagai nomor telepon (tautan hijau) — kosmetik, cari format lain; (d) uji foto mendekati batas 10 MB. | **Selesai** — merged `develop`→`main`, tag `v0.13.4.4`; **uji nyata 2026-11-03 (WO #10) sukses**: 7 pesan (1 teks + 6 foto JPEG kamera) ke grup uji ~59 dtk, nol kebocoran password, nol pesan ke grup produksi; data uji dibersihkan tuntas (backup `/opt/boss-backups/pre-v13444-test-cleanup-2026-11-03.sql`) |
| v0.13.4.5 | Komunikasi | Halaman Klaim/Aktivasi/Tutup WO Sadar Status | Backlog (a) v0.13.4.4. Halaman signed-link publik (klaim/aktivasi/tutup) jadi SADAR STATUS. **Matriks status × link** (satu sumber kartu di trait `Concerns\BuildsWorkOrderStatusCards` + layout bersama `layouts/wo-public` + partial `work-orders/partials/wo-status-card` & `wo-identity-header` + `work-orders/status-page`): **claim.show** tersedia(pending/ready/assigned,belum diklaim)→form ("Ambil WO ini" + header identitas: nomor WO, jadwal id/Asia-Jakarta, nama pelanggan BESAR, alamat, paket — TANPA telepon/PPPoE); diklaim orang lain→kartu "sudah diambil oleh X, jam"; diklaim SAYA→identitas + tombol "Lanjut Aktivasi Pelanggan"; completed→kartu "SELESAI oleh X, jam"; cancelled→kartu "DIBATALKAN". **activate.show** completed/cancelled→kartu; belum diklaim→kartu "belum diambil" (bukan 403 kosong); diklaim orang lain→kartu; diklaim SAYA & InProgress→halaman status; selain itu→form. **close.show** completed→kartu SELESAI (seragam); cancelled→kartu; belum diklaim→kartu; diklaim orang lain→kartu; diklaim SAYA & belum InProgress→kartu "Belum Bisa Ditutup" + tombol ke aktivasi; InProgress→form tutup. **Celah ditutup:** `WorkOrderClaimService::submit()` (web) menolak Completed/Cancelled di dalam transaksi yang sama dengan `lockForUpdate` (race-safe, samakan dgn API `WorkOrderService::claim()`) → `WorkOrderNotClaimableException`. Submit (klaim/aktivasi/tutup) pada status tak valid tetap ditolak di server (defense in depth), bukan hanya disembunyikan UI. **Otorisasi TIDAK dilonggarkan:** signature di-tamper/tidak sah tetap 403 (middleware `signed`), teknisi tak dikenal 404; yang pindah dari 403→kartu hanya belum-diklaim & diklaim-teknisi-lain (keduanya pemegang link valid). Pengaman "ketik nama pelanggan persis" di aktivasi & tutup TETAP. Alpine `claimForm` tetap inline. TIDAK termasuk: ringkasan harian, pesan "WO diambil" ke grup, event type baru, desain ulang form. Tanpa migrasi/.env/rebuild gateway. | **Selesai** — merged `develop`→`main`, tag `v0.13.4.5`. Scoped test hijau (`WorkOrder\|Whatsapp`, hanya kegagalan lama `WhatsappIncomingMessageWebhookTest` yang tak terkait), Pint clean. **Uji nyata 2026-11-04 (Agung verifikasi 12 link di HP) LOLOS:** 5 WO uji (tenant uji terisolasi, pola aman `scheduled_at`+1 tahun & `dispatched_at` null — dibuktikan NOL lolos filter dispatch/reminder SEBELUM dibuat), 12 link signed semua **HTTP 200** dengan kartu persis matriks (FORM "Ambil WO ini" / Sudah Diambil / claimed-by-me / SELESAI / DIBATALKAN / Belum Diambil / Belum Bisa Ditutup), **nol nomor telepon pelanggan** di HTML semua halaman, **nol WA** (log tetap, queue kosong); data uji dibersihkan tuntas dalam satu transaksi FK-ordered (backup `/opt/boss-backups/pre-v13445-cleanup-2026-11-04.sql`). Tanpa migrasi/seed/rebuild |
| v0.13.5.1.1 | Komunikasi/Infra | Pasang GD di image boss-app | Infra prasyarat PDF invoice **v0.13.5.2** (logo), nanti EXIF stripping + validasi tanda tangan close-WO. `docker/php/Dockerfile` dapat layer BARU setelah compile `ext-sockets` (cache-locality sama wireguard-tools/rrdtool): `apk add libjpeg-turbo-dev libpng-dev libwebp-dev freetype-dev` → `docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp` → `docker-php-ext-install -j"$(nproc)" gd`. **Imagick TIDAK dipasang.** 4 service PHP (boss-app/worker/whatsapp-worker/scheduler) berbagi image ini. Rilis 2 bagian (zero-downtime prep): BAGIAN A build image + uji standalone (container lama tetap jalan), BAGIAN B recreate di jendela disepakati. Tanpa migrasi/seed/`.env`. | **Selesai** — merged `develop`→`main`, tag `v0.13.5.1.1`. Image +2.1 MB (319.8→321.9 MB). **Rilis 2026-11-05:** drain `queue:restart` → recreate worker/scheduler (boss-app ikut via `depends_on`) → `up -d boss-app` + **restart boss-nginx** (stale FastCGI IP) — **jeda web ~beberapa detik** (segmen nginx-restart→`/login` 200 terukur 2.5 dtk). Verifikasi hijau di keempat container: `gd` + JPEG/PNG/WebP/FreeType true + round-trip JPEG OK, `php -m` beda hanya `+gd`, PHP 8.4.27 sama, restart=0 (nol crash-loop), `whatsapp:queue-names` jalan, `/login` 200, sesi direct connected, WA logs tetap (nol WA akibat rilis), nol exception, **boss-postgresql/redis/gateway tidak ter-recreate** (`.env` tak disentuh). Rollback tag `boss-app:pre-gd-2026-11-05` (sha 726d6619) disimpan |
| v0.13.5.1.2 | Komunikasi | Saklar "Notifikasi Otomatis ke Pelanggan" (per-tenant) | Hotfix cluster 13: BOSS berhenti kirim notifikasi WA OTOMATIS ke PELANGGAN sementara (pelanggan hasil migrasi MixRadius menerima dobel: MixRadius + BOSS), **tanpa logout WhatsApp** (sesi sama dipakai OTP referrer, notifikasi teknisi, grup WO, 2-arah — semua tetap jalan). Keputusan Agung: opsi (b) saklar; default TRUE; tenant 1 OFF; 4 event lewat 1 saklar. Kolom aditif `work_order_dispatch_settings.customer_auto_notify_enabled` (boolean NOT NULL default TRUE). **Titik penegakan TUNGGAL `WhatsappGatewayService::buildAndQueue()`** (guard paling awal: tenant OFF → `Log::info` "dilewati" + `return null`, tanpa exception/log WA) — keempat event pelanggan (`invoice_due_reminder`/`payment_received`/`customer_registered`/`customer_suspended_reminder`) melewati HANYA method ini; kelompok (B) pakai `buildAndQueueForRecipient/ForReferrer/ForGroup` → tak tersentuh. Early-exit per-tenant di `SendWhatsappDueReminders`/`SendWhatsappSuspendedReminders` (filter `whereNotIn tenant_id` + 1 baris log/run). UI kartu baru di Konfig WA Gateway (toggle + badge AKTIF/MATI + Simpan + flash + teks bantuan menegaskan (B) tak terpengaruh). Permission `work_orders.manage`. Pembayaran/registrasi TIDAK gagal saat dilewati; command tidak menandai "terkirim". Volume saat audit: `invoice_due_reminder` ~166 kirim/114 unik per 14 hari (satu-satunya event A aktif; semua tenant 1); impor MixRadius pakai `Customer::create()` → tak memicu WA. | **Selesai** — merged `develop`→`main`, tag `v0.13.5.1.2`. Scoped test (`Whatsapp\|Invoice\|Registration\|Settings`) hijau (hanya kegagalan lama `WhatsappIncomingMessageWebhookTest`), Pint clean. Rilis: migrasi aditif di-`migrate` + optimize:clear + queue:restart; NOL `.env`/seed/rebuild/logout. **Uji nyata 2026-11-05 (pelanggan TEST tenant 1, HANYA ke nomor Agung) LOLOS:** (i) saklar ON → `customer_registered` **sent** ke nomor Agung; (ii) saklar OFF → panggilan sama **dilewati** (0 log, 0 job, 1 `Log::info` "dilewati — saklar notifikasi pelanggan mati"); (iii) OFF → OTP referrer (grup B) **tetap sent** ke nomor Agung. Δ log tepat +2 (keduanya ke nomor Agung), nol pesan ke pelanggan nyata, sesi direct tetap connected. **Tenant 1 di-set OFF (produksi) — notifikasi otomatis pelanggan BERHENTI** (duplikat MixRadius). Data uji dibersihkan tuntas (backup `/opt/boss-backups/pre-v13512-cleanup-2026-11-05.sql`) |
| v0.13.5.2 | Komunikasi | PDF Invoice server-side (TANPA kirim) | Render invoice jadi **PDF server-side** (dompdf `barryvdh/laravel-dompdf ^3.1`) untuk **diunduh/dilihat admin** — **NOL kirim WA** (kirim otomatis = v0.13.5.3 terpisah, menunggu keputusan event type). `InvoicePdfService::render(Invoice):string` + `store(Invoice):string` (disimpan ke disk PRIVAT `invoice-pdfs/{tenant_id}/{invoice_id}.pdf` — prefix yang sudah direservasi `WhatsappAttachment`, DIPAKAI v0.13.5.3, tidak dipanggil dari jalur kirim di versi ini). Kop dari `CompanyProfileService::resolveFor` (fallback env `INVOICE_COMPANY_*` terakhir), logo dinormalisasi via GD (resize, PNG/JPEG/WebP; gagal logo=render tanpa logo). **SATU sumber angka** dengan browser-print: line items + totals diekstrak ke partial bersama `billing/partials/invoice-items-totals` (print lama tak berubah). Rute `GET /invoices/{invoice}/pdf` (`web.invoices.pdf`) dengan **aturan akses SAMA** `authorize('view',$invoice)` (tenant via TenantScope → 404, tanpa izin → 403). Tombol "Unduh PDF" di dropdown cetak (`/invoices` + Detail Pelanggan); tombol cetak lama TETAP. dompdf: `isRemoteEnabled=false`, chroot `storage/app`, font DejaVu Sans (Indonesia aman), data di-escape Blade. Render warm ~170 ms, PDF ~24 KB. **Rilis TANPA rebuild/recreate** (app/ bind-mount → `composer install` di container menulis vendor host). | **Selesai** — merged `develop`→`main`, tag `v0.13.5.2`. Scoped test container nyata (`Invoice\|Pdf\|Company\|Settings`) **176 passed/0 fail** (termasuk `InvoicePdfTest`, `CustomerShowInvoiceSectionTest`, `CompanyProfileSidebarTest` — ketiganya LULUS di container nyata; artefak radius-host harness terisolasi tidak muncul di sini), Pint clean. **Uji nyata rilis 2026-11-08 (Agung memeriksa 3 invoice nyata di browser: tampilan benar):** render ke memori sbg www-data — LUNAS #540 (335 ms, 72.5 MB peak, 38.440 B), BELUM #1230 (261 ms, 82.5 MB, 37.225 B), item-terbanyak #29 (238 ms, 82.5 MB, 38.015 B). **Peak 72.5–82.5 MB, jauh di bawah `memory_limit` 256M** (sisa >170 MB); invoice "item terbanyak" di seluruh DB maks 1 item (tidak ada invoice ber-pajak — tax engine belum dikonfigurasi). **Rilis NOL downtime** (`composer install` 13 dtk di container, vendor bind-mount → `optimize:clear` 1 dtk; TANPA rebuild/recreate/`.env`), **NOL WA** (`whatsapp_message_logs` tetap), nol exception. **Catatan operasional cache font:** dompdf `font_cache`/`font_dir` = `storage/fonts`; dir ini WAJIB ada & writable oleh pengguna php-fpm (`www-data`) — dibuat sbg `www-data` (JANGAN warm-up sebagai root → tinggalkan file root yang memblokir render berikutnya). Font DejaVu Sans bundled → dir boleh kosong (cache tak selalu ditulis), yang penting pemiliknya www-data. Warm render pertama ~335–359 ms (bangun cache font sekali), render berikutnya lebih cepat |
| v0.13.5.3 | Komunikasi | Kirim PDF Invoice MANUAL ke Pelanggan + Mode Uji | Admin mengirim PDF invoice ke pelanggan via WhatsApp dengan tombol manual (SATU pesan: PDF + caption). **Kirim OTOMATIS saat invoice terbit = v0.13.5.3.1 TERPISAH, BELUM dibangun** (tidak ada sweep/command/hook sinkron di sub-versi ini). Event type baru `WhatsappEventType::InvoiceIssued` (`invoice_issued`, izin Agung) + template default (`WhatsappMessageTemplateSeeder`, idempoten, tanpa `{payment_link}` karena Xendit mati/sandbox) + variabel `{cs_number}`/`{period}`. **Kirim manual SENGAJA MELEWATI saklar `customer_auto_notify_enabled`** (saklar itu HANYA untuk otomatis) lewat `InvoiceSendContext` yang HANYA dibangun `InvoicePdfSendService` (dijaga test arsitektur — pemanggil otomatis tetap ber-guard). `InvoicePdfSendService::sendManually(Invoice, User, resend)`: izin `invoices.manage`, status Pending/Overdue/Lunas (bukan Draft/Cancelled), nomor valid, template aktif, **sesi tujuan connected** (tak diantre kalau logged_out/qr_pending/disconnected), kirim ulang butuh `resend=true` + jeda 10 menit. **Mode Uji per tenant** (`work_order_dispatch_settings.invoice_pdf_test_mode_enabled`+`invoice_pdf_test_recipient`): penerima diganti ke nomor uji, caption berprefiks `[UJI untuk: ...]`, log `is_test=true`; penanda "terkirim ke pelanggan" hanya dari log non-uji. Kolom aditif `whatsapp_message_logs.sent_by_user_id`+`is_test`. UI: tombol "Kirim PDF via WhatsApp" di `/invoices` + Detail Pelanggan (modal konfirmasi + banner merah Mode Uji + penanda Terkirim/Uji/Gagal), kartu "Mode Uji Kirim Invoice" di Konfig WA Gateway. **Rencana v0.13.5.3.1 (otomatis, nanti): cap 80/hari per tenant, jendela 08:00–20:00, hanya invoice baru terbit sejak saklar ON (BUKAN backlog ~287), guard sesi, sweep terjadwal terpisah — BUKAN hook sinkron (burst ~308 invoice tengah malam sekitar tgl 24/25).** | **Selesai** — merged `develop`→`main`, tag `v0.13.5.3`. Dirilis ke server (migrasi 4 kolom aditif + seed template idempoten, `optimize:clear`+`queue:restart`; NOL `.env`/rebuild/logout). **Uji nyata via UI oleh Agung 2026-11-09** (invoice TEST 1238 + invoice nyata 1162, Mode Uji ke `6287884374939`): tiap klik = TEPAT SATU log `invoice_issued`/`is_test=true` + PDF + caption `[UJI untuk: ...]`, status `sent`, HANYA ke nomor Agung; penanda "Terkirim ke pelanggan" tetap kosong; nol pesan ke grup/nomor lain. Data uji (customer 581 + invoice 1238 + subscription 1603 + 2 log uji + cache PDF) dibersihkan tuntas (backup `pg_dump`); invoice 1162/pelanggan 545 nyata & 571/572/573 tidak disentuh. **Mode Uji tenant 1 TETAP ON + saklar pelanggan OFF + 4 template pelanggan nonaktif sampai Agung memutuskan go-live.** Pelajaran (CLAUDE.md): izin `invoice-pdfs` root sisa v0.13.5.2 (uji sbg www-data), rujuk nomor invoice bukan ID internal, log uji memblokir kirim pertama pasca go-live = backlog v0.13.5.3.1 |
| v0.13.5.3.1 | Komunikasi | Kirim PDF Invoice OTOMATIS (sweep) | Melanjutkan kirim MANUAL (v0.13.5.3). Command `SendInvoicePdfAutomatically` (`invoices:send-pdf-automatically`, `->everyFifteenMinutes()->withoutOverlapping()`) mengirim PDF invoice `invoice_issued` ke pelanggan untuk invoice BARU terbit. **Saklar KEDUA** `work_order_dispatch_settings.invoice_pdf_auto_send_enabled` (default FALSE) — harus lolos BERSAMA `customer_auto_notify_enabled`; + `invoice_pdf_auto_send_enabled_at` (timestamp OFF→ON = batas bawah "hanya invoice baru") + `invoice_pdf_auto_send_from` (date, "Mulai dari tanggal") + `invoice_pdf_auto_send_daily_cap` (default 80, UI 1..200). Gate: jam WIB [08:00,20:00) eksplisit `Asia/Jakarta`; Mode Uji ON = **BERHENTI TOTAL**; cap per **sesi tujuan** (hitung log non-uji hari ini per `reseller_id`, NULL=direct — `whatsapp_message_logs` tak punya `session_key`); status Pending, `generated_at >= batas bawah`, pelanggan aktif+nomor valid, sesi connected, dedup log non-uji. **Jalur OTOMATIS `context: null`** → tetap ber-guard `customer_auto_notify_enabled` (command masuk `$automaticCallers` `WhatsappManualBypassArchitectureTest`); TANPA sleep (pacing worker). **Anti-ganda D6:** partial unique index `wa_logs (invoice_id) WHERE invoice_issued AND is_test=false AND sent_by_user_id IS NULL` — di-scope jalur OTOMATIS saja supaya tidak memblokir "Kirim Ulang" manual; migrasi pre-check tolak duplikat. **D7:** gate "sudah pernah dikirim" manual → `includeTest:false` (log uji tak memblokir kirim pertama). UI kartu "Kirim PDF Invoice Otomatis" (toggle/Mulai tanggal/batas harian + indikator terkirim X/N, terakhir jalan dari cache, status Aktif/Berhenti Mode Uji/Berhenti saklar pelanggan/Mati). Prosedur go-live URUT (hari sepi): MixRadius mati → Mode Uji OFF → saklar pelanggan ON → saklar otomatis ON (`enabled_at=now()` → 0 backlog). **Rencana v0.13.5.3.1.1 (otomatis, nanti)** — tidak ada. | **Selesai** — merged `develop`→`main`, tag `v0.13.5.3.1`. Scoped test container nyata: 19 command + 7 Livewire kartu + 1 D7 + regresi (58 + 49) hijau, Pint clean; migrasi aditif = 4 kolom + 1 partial index (pre-check duplikat). Bukti filter read-only server: enabling now = 0 backlog, dari tertua = 53 Pending. Dirilis + **uji nyata end-to-end 2026-11-10** (TAHAP B, nomor Agung): Mode Uji sbg jaring pengaman → pre-flight kandidat tepat 1 → jendela eksposur ~18 dtk → **tepat 1** log `invoice_issued`/`is_test=false`/`sent_by_user_id=NULL`/sesi direct/`6287...939`/PDF/caption tanpa `[UJI]`/sent, **nol pesan ke pelanggan nyata**, antrean kosong; cleanup FK-ordered, `wa_logs`=446, 571/572/573 utuh. **Perbaikan izin (bukan rebuild):** `WebOwnership` (chown root→www-data setelah tulis, no-op bila non-root) + delete-before-write `InvoicePdfService::store()`; diverifikasi nyata di `boss-scheduler` SEBAGAI ROOT (file jadi www-data). TEMUAN: scheduler+kedua worker=ROOT, php-fpm=www-data. |
| v0.13.6 | Komunikasi | Terima Media WhatsApp Masuk | Pesan masuk bermedia (foto/dokumen PDF/audio termasuk voice note/video/stiker) 1:1 dari pelanggan/teknisi diterima, disimpan aman, ditampilkan (grup tetap dibuang). **Gateway Go** unduh (`cli.Download`, semafor) → simpan volume bersama `wa_incoming_media` (`/wa-incoming/{session}/{message_id}.{ext}`) + sidecar JSON (mode 0644/0755 world-readable utk www-data) + perkaya webhook; cap per jenis (image 10/doc 16/audio 16/video 32/sticker 1 MB, tolak sebelum unduh); retensi volume 7 hari. **Laravel** kolom aditif `whatsapp_incoming_messages.media_*`+`customer_id`; `WhatsappIncomingMediaService` (ingest volume→disk PRIVAT, RE-VALIDASI MIME via finfo + denylist svg/html/exe, cap, **EXIF-strip GD** foto); `recordFromWebhook`+`recordFromSidecar`; command **reconcile** (everyFiveMinutes, tutup webhook hilang) + **prune** 90 hari (file dihapus, baris tetap); serve `GET /whatsapp-incoming/{msg}/media` ber-auth+policy (disk privat, nosniff, **tanpa URL publik**); link customer via `sender_phone`; UI partial media di tab Pesan Masuk + Detail Pelanggan; volume di docker-compose (gateway rw, boss-app & scheduler :ro). D9: fix test fallback deterministik (commit terpisah). | **Selesai** — merged `develop`→`main`, tag `v0.13.6`, **uji nyata HP Agung 2026-11-11** (5 jenis media ter-ingest: foto [GD re-encode/EXIF bersih], video, voice note, stiker, PDF; zip DIBLOKIR pre-download di gateway [nol file/DB, jejak di log]; serve 200 nosniff, guest 302; UI render tab Pesan Masuk + Detail Pelanggan tanpa 500; nol efek keluar [logs tetap 446, antrean kosong]; **bonus: 2 foto pelanggan nyata ikut ter-ingest di produksi**). Data uji dibersihkan tuntas (backup `/opt/boss-backups/pre-v136-cleanup-2026-11-11.sql`). Backlog: catat penolakan media ke DB, transkripsi voice note, opt-out, virus scan. Rilis: tag image rollback → Laravel dulu lalu gateway → restart boss-nginx → jeda sesi ~2 dtk (`RestoreAll`, bukan logout). |
| v0.13.5.4 | Billing & Finance | Rekening Multi-Bank + Metode Pembayaran + "Cara Pembayaran" di Invoice | Prasyarat go-live MixRadius (invoice harus tampil CARA BAYAR sebelum kirim massal). **Rekening multi-bank per tenant** (`company_bank_accounts`, partial unique "satu default aktif", default = bank pertama, default tak bisa dihapus/dinonaktifkan selama ada bank lain) + jejak append-only `company_bank_account_logs` (nomor ter-mask, anti-fraud K10). **3 saklar metode** di `company_profiles` (manual_transfer ON, gateway & agen OFF default — gateway/agen DISIAPKAN, tak diaktifkan; K5). `CompanyBankAccountService` (aturan+log), `PaymentInstructionsService` (render-only, **TIDAK PERNAH memanggil Xendit/createPaymentFor** — gateway hanya baca `payments` yang sudah ada; dijaga architecture test). Bagian **"Cara Pembayaran"** di invoice PDF (di bawah total, sembunyi untuk Paid/Cancelled) + variabel **`{payment_instructions}`** additive di caption `invoice_issued` (template tenant lama diperbarui HANYA bila identik bawaan lama, selain itu dibiarkan). UI kartu Rekening + Metode di Pengaturan Perusahaan (izin `company_profile.manage`). Agen = Referrer/Sales penagih (alur Titip), tanpa override rekening per reseller (K3/K4). Biaya sewa perangkat TETAP v0.27.0 (K9). | **Selesai (merged `develop`→`main`, tag `v0.13.5.4`)** — dirilis Laravel-only ke server (4 migrasi aditif + backfill → 1 rekening default; nol `.env`/rebuild/logout), terbukti nyata: PDF invoice nyata menampilkan "Cara Pembayaran", kirim manual Mode Uji ke nomor Agung (log id=682, invoice #1280 Salbiyah) caption memuat "TOKEN WIFI" + baris "Cara bayar: Transfer ke BCA …" + CS benar, 0 ke tujuan lain, invoice tetap Pending (penanda "Terkirim ke pelanggan" kosong). Rekening dari backfill migrasi (bukan UI). Mode Uji tenant 1 TETAP ON menunggu go-live. 39 test baru + regresi scoped hijau, Pint clean |
| v0.13.5.5 | Billing & Finance | Bukti Bayar (Receipt) | **T1–T4 Selesai di cabang `v0.13.5.5-bukti-pembayaran` (BELUM rilis/merge/tag).** Keputusan Agung: nomor kuitansi = `invoice_number`, event = `PaymentReceived` (tanpa event baru), kirim MANUAL saja (**T5 otomatis/sweep TIDAK dibangun**), biaya perangkat→**v0.27.0**, parsial/refund di luar lingkup. **T1 — PDF kuitansi**: mode `$receipt` di view yang SAMA (`billing/invoice-pdf.blade.php`) → judul "KUITANSI PEMBAYARAN", stempel LUNAS, No. Kuitansi=`invoice_number`, tanggal bayar (`paid_at`), metode bayar, sembunyikan "Cara Pembayaran". `InvoicePdfService::renderReceipt()`/`storeReceipt()` → `invoice-pdfs/{tenant}/{id}-receipt.pdf`, HANYA invoice Paid. Metode dari `payments.method` nyata (T4) atau "Tidak tercatat". **T2 — unduh**: rute `web.invoices.receipt` (Paid→200 / non-Paid→404) + tombol "Unduh Kuitansi". **T3 — Opsi 2 (SELESAI)**: `InvoiceService::markPaid()` **berhenti kirim WA `payment_received` otomatis** (hook + param `$notifyCustomer` dihapus); kirim kuitansi MANUAL via `InvoicePdfSendService::sendReceiptManually()` (gate Paid, event PaymentReceived, lampiran `storeReceipt()`, Mode Uji, cooldown, `InvoiceSendContext`), `{paid_date}` di `buildVariables()`, tombol "Kirim Kuitansi via WhatsApp"; test arsitektur PaymentReceived; template `payment_received` boleh aktif (Agung aktifkan saat rilis, seeder tak ubah `is_active`). **T4 — (SELESAI, pergeseran ReconciliationReport DITERIMA)**: migrasi aditif `payments` (`method` cast PaymentMethod, `recorded_by`, `reference_note`, `company_bank_account_id`; `channel_type` → nullable); `markPaid(…, ?ManualPaymentInput)` menulis SATU baris payments (idempoten) — "Tandai Lunas" UI (modal metode/rekening/catatan) + PATCH API (tanpa metode→tak tulis) + Xendit (set `method=PaymentGateway` pada baris ada); Perpanjang/migrasi tak diubah. **Anomali `ReconciliationReport` kini = "Paid tanpa catatan pembayaran".** T5 (kirim kuitansi otomatis) tidak dibangun. | **Selesai (merged `develop`→`main`, tag `v0.13.5.5`)** — T1–T4 + stempel LUNAS direvisi jadi **watermark diagonal transparan** (di belakang isi, hanya Paid; `invoice-pdf.blade.php`; browser-print tak disentuh) + **DIUJI DI SERVER NYATA** (uji Agung via UI): "Tandai Lunas" menulis baris `payments` (TEST 1291 **dan** invoice NYATA 1287/536), kirim kuitansi Mode Uji → TEPAT SATU `payment_received` `is_test=true` ke nomor Agung (caption `{paid_date}` + "TOKEN WIFI", 0 non-uji/0 tujuan lain), markPaid TIDAK kirim WA otomatis. Data uji dibersihkan tuntas (1 transaksi, backup `pre-v13555-cleanup-2026-11-20.sql`); **payments total pasca-cleanup = 1** (baris id=2 invoice NYATA 1287 sengaja dipertahankan, bukan 0). Test baru/regresi hijau, Pint clean. **T5 (kirim kuitansi otomatis/sweep) DITUNDA**, biaya sewa perangkat → v0.27.0. Saklar tenant 1: Mode Uji ON, kirim otomatis OFF, saklar pelanggan OFF, template `payment_received` AKTIF. Detail: CLAUDE.md "Bukti Pembayaran v0.13.5.5". **Lanjutan v0.13.5.5.1 (SELESAI, merged `develop`→`main`, tag `v0.13.5.5.1`, terbukti Agung periksa UI)**: bedakan Kuitansi vs Invoice — tombol per status (Paid→Kuitansi saja, non-Paid→PDF saja; Print A4/Thermal tetap di semua status), kuitansi khas (judul, "Diterima dari", tanggal/metode bayar, kotak jumlah), **watermark per status** (kuitansi LUNAS hijau; invoice Pending/Overdue BELUM LUNAS kuning; Cancelled DIBATALKAN abu; Draft & invoice Paid tanpa watermark/badge saja), badge invoice Indonesia. NOL migrasi. Backlog: terbilang rupiah kuitansi, T5 kirim kuitansi otomatis, cetak A4/Thermal invoice Paid masih bentuk invoice. Detail: CLAUDE.md "Kuitansi vs Invoice v0.13.5.5.1". |
| v0.14.1 | Network         | Bandwidth Profile              | Fondasi cluster "Profil Paket" (terinspirasi MixRadius V3.2, 7 sub-versi). Tabel `bandwidth_profiles` — profil reusable upload/download min-max, disimpan internal dalam Kbps terlepas satuan input user. REST API + Livewire `/bandwidth-profiles` | Selesai — merged + tagged `v0.14.1` |
| v0.14.2 | Network         | IP Pool Pelanggan              | Konsep IP pool BARU untuk alokasi IP end-device pelanggan hotspot/PPP — beda total dari `VpnIpPool` (v0.6.2, itu untuk tunnel VPN NAS↔BOSS App). Tabel `customer_ip_pools`, wajib terikat `nas_id`. REST API + Livewire `/customer-ip-pools` | Selesai — merged + tagged `v0.14.2` (tag ini juga mencakup v0.14.2.1 + v0.14.2.2) |
| v0.14.2.1 | Network     | RouterOS Live-Push (mulai dari IP Pool) | **Dimajukan dari rencana semula v0.14.6** — kemampuan live-push RouterOS API PERTAMA di codebase ini, dimulai khusus untuk `CustomerIpPool` (`/ip pool add/set/remove`, lookup via comment stabil, bukan `name`). Job async (`PushCustomerIpPoolToMikrotikJob`/`RemoveCustomerIpPoolFromMikrotikJob`), retry 3x dengan backoff 30s/2min/5min, kolom `mikrotik_sync_status`/`mikrotik_synced_at`/`mikrotik_sync_error`, badge + tombol "Sync Ulang" di UI. **Sengaja TIDAK digeneralisasi ke entity lain di sub-versi ini** — pola ini jadi cetak biru untuk v0.14.6 nanti (Bandwidth Profile/Grup Profil/Profil Hotspot/Profil PPP). Diverifikasi nyata end-to-end terhadap `ro-hotspot.bajastu.id` (push/edit/delete/simulasi-gagal-lalu-retry-otomatis-berhasil, semua dikonfirmasi lewat pembacaan `/ip pool print` router asli) | Selesai — folded ke tag `v0.14.2` |
| v0.14.3 | Network         | Grup Profil                    | Konfigurasi RADIUS/Mikrotik group per-NAS (tipe Hotspot/PPP), link ke IP Pool (v0.14.2)/DNS server/parent queue. Tabel `network_profile_groups` + live-push RouterOS (`/ppp profile` untuk PPP; update `address-pool` server Hotspot existing untuk Hotspot) + tulis `radgroupreply` (keputusan eksplisit Agung) | Selesai — merged + tagged `v0.14.3` (tag ini juga mencakup v0.14.3.1) |
| v0.14.4 | Network         | Profil Hotspot                 | Paket voucher/token: harga modal/jual/promo, PPN, skema Unlimited/Limited (TimeBase/QuotaBase), link Bandwidth Profile (v0.14.1) + Grup Profil (v0.14.3), masa aktif, periode login (hari+jam) | Selesai — merged + tagged `v0.14.4` (+ 3 amendment inline) |
| v0.14.4.1 | Network       | Revisi Grup Profil — Interface/VLAN, PPPoE Server, Expired Profile | Perluasan `network_profile_groups` (tipe PPP): binding `/interface pppoe-server server` (baca interface/VLAN NAS read-only, push service-name+default-profile), Grup Profil PPP jadi Default Profile PPPoE Server. Fitur baru "Profil Pelanggan Expired" per NAS (`nas.expired_ip_pool_id`, push `/ppp profile` fallback tanpa rate-limit). **Diberi nomor `v0.14.4.1` (bukan `v0.14.3.1`)** — dibuat dari `main` di titik tag `v0.14.4`, dan label `v0.14.3.1` sudah lebih dulu dipakai (folded ke tag `v0.14.3`) untuk fitur lain (Tipe Pemakaian IP Pool + Sidebar); pola patch-di-atas-tag-terakhir sama seperti `v0.9.2.1` | Selesai — merged + tagged `v0.14.4.1` |
| v0.14.5 | Network         | Profil PPP                     | Paket bulanan: harga modal/jual/promo, PPN, link Bandwidth Profile (v0.14.1) + Grup Profil (v0.14.3), masa aktif, shared users, prioritas — direncanakan jadi anchor entity untuk Commission (v0.9.3) yang di-pause di v0.9.2, menggantikan `reseller_package_pricing` yang selama ini kosong data untuk ISP direct | Selesai — merged + tagged `v0.14.5` |
| v0.14.5.1 | Network       | Revisi Profil Paket — Pesan Error Bahasa Indonesia + Prioritas Dropdown 1-8 | Lintas seluruh cluster: `lang/id/validation.php` (+auth/pagination/passwords, via `laravel-lang/lang` one-time generator) + `App\Support\ProfilPaketAttributeLabels` (nama field ID di pesan error). `priority` di `hotspot_packages`/`ppp_packages`: string → integer, dropdown 1-8 (`App\Support\RouterOsQueuePriority`, range diverifikasi live ke `ro-hotspot.bajastu.id`, default RouterOS asli = 8), push job kirim priority ke slot ke-5 `rate-limit` extended syntax. **Closure sempat KELEWAT ~1 hari** — migration sudah jalan di DB dev (batch 35, 2026-08-31) tapi kode tidak ikut ter-merge, lalu v0.16.0/v0.14.7 lanjut di atasnya → create Profil Hotspot/PPP lewat UI 500 (`invalid input syntax for type smallint: "Default"`). Ketahuan saat menyusun laporan penutup cluster; branch masih utuh, di-merge sebagai fix bug aktif. | Selesai — merged + tagged `v0.14.5.1` |
| v0.14.5.2 | Network       | Revisi Profil PPP — Masa Aktif 0 = Unlimited | Form Profil PPP (v0.14.5) menolak Masa Aktif = 0; referensi MixRadius mengizinkan 0 = "UNLIMITED". Investigasi: satu-satunya downstream consumer `active_duration_value` adalah `PppPackage::routerOsSessionTimeout()` — TIDAK ADA perhitungan tanggal expired pelanggan di codebase (billing manual/MixRadius). Fix: `routerOsSessionTimeout()` jadi `?string`, return `null` saat value=0 (session-timeout tidak dikirim ke `/ppp profile`, sama posture Profil Hotspot Unlimited); `PppPackage::isUnlimitedDuration()`; validasi `min:1`→`min:0` di 4 tempat (Store/Update Request + Livewire create/edit), negatif tetap ditolak; form hint "0 = Unlimited"; list tampil "Unlimited"; `is_unlimited_duration` di API resource. Profil Hotspot TIDAK diubah (sudah punya toggle `profile_type=unlimited`). **INSIDEN CLOSURE**: branch ini sempat menggantung — branch berikutnya (`investigasi-nama-paket-vs-grup`) dibuat "dari main" tanpa cek → Agung kena regresi validasi ">= 1" muncul lagi. Ditutup bersama perkuatan aturan closure di CLAUDE.md. | Selesai — merged `develop`→`main`, tagged `v0.14.5.2` |
| v0.14.5.3 | Network       | Aturan Nama Profil Paket — dunia PPP bebas senama + auto-differentiate router | Ralat validasi collision nama v0.14.5. **DI DALAM dunia PPP** (IP Pool ppp/general, Grup Profil ppp, Profil PPP) nama BOLEH sama semua — sengaja, konsistensi WinBox untuk troubleshooting. `PppPackage::collidesWithExistingName()` tidak lagi blokir nama = Grup Profil ppp / Profil PPP lain; HANYA blokir bentrok dunia HOTSPOT (Grup Profil tipe hotspot / Profil Hotspot) di NAS sama. Collision `/ppp profile` di RouterOS di-handle otomatis: `PppPackage::routerOsProfileName()` kirim verbatim kecuali bentrok → `"{nama} (pkg #{id})"` (kolom DB `name` tidak berubah); `NetworkProfileGroupService` re-dispatch push Profil PPP senama sebelum push Grup Profil-nya. Hotspot↔PPP untuk IP Pool sudah terjaga oleh unique `(nas_id, name)`. Bandwidth Profile bebas (tidak push objek RouterOS bernama). Aturan lengkap permanen di CLAUDE.md "ATURAN NAMA PROFIL PAKET — FINAL". Branch `investigasi-nama-paket-vs-grup` — awalnya investigasi murni, lalu eksekusi. | Selesai — merged `develop`→`main`, tagged `v0.14.5.3` |
| v0.14.5.4 | Network       | RouterOS Live-Push — `local-address`/Ensure IP Pool + ATURAN KERAS 1:1 Grup Profil⇄Profil PPP + auto-differentiate nama Pool | **BUG #1**: `customer_ip_pools.gateway_ip` (disimpan sejak v0.14.2 khusus untuk `/ppp profile local-address`) tidak pernah dikirim → PPP klien connect tapi tak dapat routing. **BUG #2**: push `/ppp profile` yang mereferensikan `/ip pool` TANPA pastikan pool ada dulu → RouterOS tolak "invalid value for argument remote-address:" → resync gagal PERMANEN setelah admin hapus pool manual. Fix: `syncIpPool()` idempoten by-comment dipanggil DULU; `$pool->gateway_ip` di-resolve live sebagai `$localAddress`. **Bagian A (ATURAN KERAS 1:1)**: 1 Grup Profil = 1 Profil PPP aktif (satu `/ppp profile` cuma bisa 1 rate-limit) — partial unique index + validasi + dropdown exclude; Profil PPP tidak lagi push `/ppp profile` sendiri, ia UPDATE objek milik Grup Profil (`App\Services\Network\PppProfileSyncService` baru, dipakai bareng kedua Job); Profil PPP dihapus/nonaktif → profile Grup Profil di-RESET ke bare (`rate-limit=""`); `routerOsProfileName()` v0.14.5.3 dihapus. **Bagian B**: `CustomerIpPool::routerOsPoolName()` auto-suffix `" (pool)"` kalau nama Pool bentrok nama `/ppp profile` di NAS sama (bug WinBox: RouterOS salah resolve `remote-address`). Diverifikasi nyata di `ro-hotspot.bajastu.id`; `test-x86-bajastu` tidak disentuh. **+ DARURAT (sesi sama)**: `RouterOsQueuePriority::toRateLimitString()` grup burst `"1s/1s"` (dari v0.14.5.1) DITERIMA `/ppp profile/set` tapi GAGAL saat sesi PPPoE connect (`could not add queue: no download-burst-time`) — ~200 sesi pelanggan `ro-hotspot` terputus. Fix: format `rate-limit` POLOS `"{up}k/{down}k"` (priority jadi "stored, not pushed"); `composeRateLimit()` baru = jalur burst all-or-nothing yang benar. Diverifikasi live: log berhenti banjir, sesi reconnect. | Selesai — merged `develop`→`main`, tagged `v0.14.5.4` |
| v0.14.6 | Network         | RouterOS Live-Push — Generalisasi | Fondasi live-push SUDAH ADA sejak v0.14.2.1 (khusus IP Pool) — sub-versi ini generalisasi pola yang sama (Job async, kolom sync status, komentar-stabil-sebagai-lookup-key, retry+backoff) ke Bandwidth Profile/Grup Profil/Profil Hotspot/Profil PPP. **Lihat governance note NAS test-x86-bajastu vs ro-hotspot di CLAUDE.md — WAJIB dibaca sebelum sub-versi ini dikerjakan** | Selesai (de-facto) — pola live-push sudah tergeneralisasi bertahap di v0.14.3–v0.14.5 (`PushNetworkProfileGroupToMikrotikJob`/`PushHotspotPackageToMikrotikJob`/`PushPppPackageToMikrotikJob` + Remove* semua ada), tidak butuh sprint terpisah; tombol "Push ke NAS" di UI ditunda ke sprint tersendiri di masa depan |
| v0.14.7 | Network         | Rollout Produksi — Verifikasi Kesiapan `test-x86-bajastu` | **BUKAN migrasi massal.** Murni verifikasi bahwa `test-x86-bajastu` (NAS id=1, 218 sesi PPPoE production aktif) aman dipakai sebagai target sistem Profil Paket untuk **pelanggan BARU** ke depan. Langkah 0: inventaris namespace router (`docs/test-x86-bajastu-namespace-inventory.md`, acuan hindari collision). Langkah 1: uji tulis terkontrol via BOSS App (BW Profile + IP Pool `192.0.2.x` + Grup Profil PPP tanpa PPPoE-server binding + Profil PPP, label `TEST-ROLLOUT-HAPUS-SAYA`) → push → verifikasi 0 gangguan ke 218 sesi aktif (218→218→218) + 0 object existing berubah → hapus semua, router bersih 100%. **295 pelanggan existing TIDAK dimigrasikan** (tetap mixradius/local secret). | Selesai — merged + tagged `v0.14.7` |
| v0.15.0 | Operasional     | Management Ticketing          | **Reservasi slot nomor + nama saja — scope detail BELUM ditentukan.** Sistem tiket untuk dukungan/komplain pelanggan. Decision-gate scope lengkap (alur, integrasi modul lain, siapa yang bisa buka/tutup tiket, dll) dilakukan terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | Backlog |
| v0.16.0 | Network         | Core Network Infrastructure Management | Inventaris topologi fiber fleksibel (OTB/Closure/ODC self-referencing parent via `fiber_nodes`, ODP tetap di tabel `odps` v0.5.0 existing + kolom parent link tambahan) — GPS+foto per titik, kabel/tube/core (jumlah genap saja, warna TIA/EIA-598-C auto+override), splitter rasio bebas + redaman (in/out) dengan referensi non-blocking, aksesori (pin adaptor/connector/splice) dengan redaman terukur, visual splice-diagram (bukan tabel polos), klik koordinat→Google Maps direction, notifikasi fault-correlation ODP penuh ke OdpLocatorService, draft offline localStorage. Langkah 0-13 selesai (…Langkah 8: cluster sidebar "Topology Fiber", Peta Topologi Leaflet + waypoint; Langkah 9: peta per-kabel, satelit Esri, ekspor KMZ; Langkah 10: layer checklist + Pelanggan + filter KMZ; Langkah 11: OSRM routing self-hosted + Cek Jalur ke ODP + kapasitas ODP popup; Langkah 12: bind koordinat pelanggan manual + multi-select layer kabel; Langkah 13: CapacityReport hormati soft-delete + penamaan kabel deskriptif + scroll checklist; cleanup data test dieksekusi) — draft offline diverifikasi masih jalan di penutupan sprint. Merged `--no-ff` ke `develop` (merge commit `f10c2f9`) + tag `v0.16.0` | Selesai |
| v0.17.0 | Operasional     | UI/UX Polish — Fondasi Responsif Mobile | Scope final (dipersempit dari "profesionalisasi tampilan menyeluruh" jadi **responsivitas mobile bertahap**, prioritas halaman lapangan teknisi/sales). **Fondasi:** hamburger + off-canvas drawer sidebar di bawah `md:` (desktop ≥md byte-for-byte tak berubah); standardisasi komponen `<x-modal>` (18 modal dikonversi — gutter `p-4` di backdrop + `max-h-[90vh] overflow-y-auto` di panel). **Per-halaman:** CPE Devices list (header flex-wrap, kolom Detail sticky) + detail (`<dl>` `grid-cols-1 sm:grid-cols-2`, tombol Ganti Modem keluar dari `<dd>`, Riwayat Dialup tanggal ringkas); WorkOrderShow (header flex-wrap, kolom Aksi sticky-right); Topology Fiber index/map/capacity (header & kontrol flex-wrap, kolom progress-bar `w-32 sm:w-64`); chrome DataTables stack di `<md`. **Bug fix:** Leaflet `invalidateSize()` on sidebar toggle (event `boss:sidebar-toggled`) + z-index stacking conflict drawer/backdrop/modal vs peta Leaflet (drawer `z-[1200]`, backdrop `z-[1100]`, modal `z-[1300]`, profile dropdown `z-[1250]` — di atas z-index Leaflet 1.9.4 max 1000). **Eksplisit DI LUAR scope (dicatat untuk sesi terpisah):** audit menu Subscriptions + "Registrasi Pelanggan" vs "+ Pelanggan Baru". | Selesai — merged `develop`→`main`, tagged `v0.17.0` |
| v0.16.1 | Network         | Topology Refinements — FiberNodeDetail UI + Splice Continuity | Patch dari v0.16.0 (pola sama `v0.14.5.1`). Branch `v0.16.1-topology-refinements` dari `develop` (di atas v0.17.0 — penomoran slot, bukan kronologis). Scope: **(a)** fix bug Assign Port OTB — core yang lewat OTB tapi terus ke Closure/ODC (tidak berhenti di OLT) tidak bisa disimpan karena validasi memaksa `olt_device_id`/PON link terisi; buat genuinely opsional. **(b)** PON dropdown dari data monitoring (OltDevice/LibreNMS v0.8.1) kalau tersedia terstruktur — kalau tidak, pertahankan input bebas (jangan hardcode PON palsu). **(c)** Reorganisasi "Koneksi Core" di FiberNodeDetail — layout kolom per-tube (dinamis ikut `tube_count`), badge warna tube di header kolom. **(d)** Gabung section "Simulasi Port" ke "Koneksi Core" (satu section untuk OTB). **(e)** Section non-OTB (Closure/ODC/ODP): "Koneksi Core" + "Assign Core-to-Core" (splice continuity antar kabel — tabel baru `fiber_core_splices`, **polimorfik** `splice_node_type`/`splice_node_id` supaya jalan di ODP juga; dropdown 2-tahap Kabel→Tube+Core, guard "beda kabel"). **(f)** UX mobile Peta Topologi: mode edit rute (tap peta tambah waypoint di ujung + daftar waypoint reorder/hapus, drag-pin desktop tetap) + panel info ringkas saat marker di-tap (komponen baru, reuse pola CSS/z-index v0.17.0 L2.2, BUKAN drawer sidebar; 1 foto + ringkasan core + badge kapasitas + link detail). PON tetap teks bebas (poin b — tidak ada sumber PON terstruktur, dikonfirmasi Agung). Bagian A juga: `olt_pon_port_label` didecouple dari `olt_device_id` (dipakai catatan non-OLT mis. "Backbone Lintas A") + feeder core (kabel MASUK ke OTB) ikut assignable. **Revisi 1-4 (review Agung berulang, sama branch):** undo waypoint, label tube+warna penuh di dropdown splice, guard arah splice (masuk↔keluar) + multi-hop through-splice (`coreAlreadySplicedAtNode`), blokir hapus kabel yang punya splice aktif, cari + Tukar Port modal (mode Antar Core / Antar Tube), `olt_devices.pon_port_count` → dropdown PON, ODP sebagai Tipe Titik (create-only, `createOdpWithAttachments()`, loss WAJIB), edit Kode/Nama ODP di `OdpEdit`, unifikasi "Label"→"Nama Titik", **fix bug laten sejak v0.16.0: foto passive/ODP tidak pernah tampil** (`FiberNodePhotoController` return type), popup kapasitas peta 6 kotak terpisah per arah (tanpa angka gabungan). | Selesai — merged `develop`→`main`, tagged `v0.16.1` |
| v0.18.0 | Billing & Finance | Accounting & Financial Reporting | **Reservasi slot nomor + nama saja — scope detail BELUM ditentukan.** Modul akuntansi: laporan pemasukan harian, pemasukan per periode (mingguan/bulanan/custom range), laporan laba-rugi, pencatatan pengeluaran (expenses). Sinkronisasi dengan modul pajak yang sudah ada (Tax Components/Reseller Tax Policy, v0.3.3 Regulatory Tax Engine) — termasuk perhitungan BHP USO (kewajiban regulasi telekomunikasi Indonesia): berapa yang harus dibayar ISP sendiri, dan berapa yang harus dibayar tiap reseller. Decision-gate scope lengkap dilakukan terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | Backlog |
| v0.19.0 | Operasional     | Feature Toggle / Module Management | **Reservasi slot nomor + nama saja — scope detail BELUM ditentukan.** Halaman Pengaturan untuk enable/disable modul fitur besar (kandidat: GenieACS/TR-069, FreeRADIUS, WhatsApp Gateway, Payment Gateway, OLT/SmartOLT integration, Profil Paket live-push, dan modul lain — list final berdasarkan hasil audit Docker vs Monitoring, lihat CLAUDE.md). Tujuan: BOSS App direncanakan dijual sebagai SaaS ke ISP lain — saat onboarding tenant trial/demo baru, admin perlu kontrol modul mana yang aktif/ditampilkan, supaya trial user tidak melihat fitur setengah jadi atau tidak relevan buat mereka. Scope detail (termasuk apakah per-tenant atau global, dan mekanisme teknisnya) belum ditentukan — decision-gate terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | Backlog |
| v0.19.1 | Operasional | Pengaturan Perusahaan + Syarat & Ketentuan Pemasangan | Domain Operasional (menempel di bawah v0.19.0; BUKAN v0.13.x yang khusus WhatsApp). **Profil Perusahaan per tenant** (tabel `company_profiles`, singleton `tenant_id` unique: legal_name/brand_name/alamat/kota/kodepos/NPWP/cs_whatsapp/cs_phone/email/jam operasional/bank/`logo_path` privat + `updated_by`) — semua editable lewat UI (Livewire `CompanyProfileSettings`, pola PaymentGatewaySettings), ramah HP, logo di disk PRIVAT di-stream lewat `CompanyLogoController` (mimes jpg/jpeg/png/webp tanpa SVG, nosniff, ekstensi dari MIME tervalidasi; GD/Imagick absen jadi tanpa pemrosesan gambar). **Editor Syarat & Ketentuan Pemasangan** (tabel `installation_terms` INSERT-ONLY, versi aktif = `version` tertinggi; variabel whitelist + tombol sisip + pratinjau data contoh + tolak variabel tak dikenal/kosong/terlalu panjang + riwayat versi "pakai ulang"). **Reseller HANYA boleh override nomor CS** (`resellers.cs_whatsapp`/`cs_phone`, diedit admin di halaman detail reseller — reseller tidak diberi hak baru); brand/logo/legal/NPWP/rekening/alamat tetap tenant. Service siap dikonsumsi: `CompanyProfileService` (fallback jelas: legal→nama tenant, brand→legal, CS override reseller→CS tenant→env→`[kontak belum diatur]`; env `INVOICE_COMPANY_*` tetap fallback TERAKHIR), `TermsRenderer` (whitelist v1: `{nama_perusahaan}{alamat_perusahaan}{nomor_cs}{nama_pelanggan}{alamat_pelanggan}{nama_paket}{biaya_bulanan}{tanggal}` — `{biaya_bulanan}`=snapshot `ppp_packages.sell_price` saat render tanpa promo_price; `{tanggal_jatuh_tempo}` SENGAJA TIDAK v1 karena tak ada sumber andal, pasal 4 pakai "sesuai tanggal jatuh tempo pada tagihan"), accessor versi aktif. **BATAS SCOPE: TIDAK menyentuh form tutup WO / `WorkOrderCloseService` / `work_order_signatures` / variabel WA** — penyambungan persyaratan dinamis dilakukan saat lanjutan v0.13.4.3.1. Permission `company_profile.view/.manage` (tier-admin). **Prasyarat v0.20.0, v0.21.0, dan PDF invoice v0.13.5.** Urutan: **v0.19.1 → lanjutan v0.13.4.3.1 → v0.13.5 → v0.13.4.3.2 → v0.27.0**. **Jam Operasional default "24 Jam"** (`CompanyProfileService::DEFAULT_OPERATING_HOURS`): fallback saat kosong + nilai awal form; profil tenant 1 yang `operating_hours` kosong diisi "24 Jam" (idempoten, field lain tidak disentuh). **Keputusan tercatat:** `{tanggal_jatuh_tempo}` BUKAN variabel v1; env `INVOICE_COMPANY_*` tetap fallback terakhir (tidak perlu diisi); teks S&K v1 DRAFT difinalkan Agung lewat editor; reseller hanya override nomor CS. **Backlog lanjutan:** sambungkan `InvoicePrintController` (cetak invoice) ke `CompanyProfileService` (env/nama tenant jadi fallback) bersama PDF invoice v0.13.5; pasal 4 S&K diperbarui setelah v0.27.0 (biaya pemasangan/perangkat punya kolom). | **Selesai** — verifikasi manual Profil Perusahaan diisi & diuji dari HP (Agung 2026-11-02), sisanya lulus 39+ test scoped; merged `develop`→`main`, tagged `v0.19.1` |
| v0.20.0 | Network         | Template Halaman Isolir (Captive Page Non-Aktif) | **Reservasi slot nomor + nama saja — scope detail BELUM ditentukan.** Halaman yang dilihat pelanggan saat browsing ketika statusnya isolir/non-aktif (belum bayar) — captive-page redirect. Dikustomisasi admin lewat Pengaturan **TANPA coding** — hanya ganti logo + teks, BUKAN editor HTML bebas. Kemungkinan terhubung ke infrastruktur "Profil Expired" per-NAS yang sudah dibangun di v0.14.4.1 (profile dengan pool terbatas) sebagai dasar teknis — perlu dikonfirmasi ulang saat scoping. Decision-gate scope lengkap terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | Backlog |
| v0.21.0 | Operasional     | Template Voucher Cetak (Token/Hotspot) | **Reservasi slot nomor + nama saja — scope detail BELUM ditentukan.** Sistem template untuk cetak fisik kode voucher Token/Hotspot — terinspirasi MixRadius V3.2 (referensi lengkap sudah didokumentasikan dari screenshot + kode HTML Agung). Mencakup: CRUD template (list, enable/disable, edit, preview, hapus); editor HTML mentah dengan daftar variabel yang bisa dipakai (username, password, harga paket, profil, bandwidth, validity, time limit, quota limit, tipe, nama perusahaan, nomor HP, URL hotspot — pola MixRadius, sintaks variabel BOSS App sendiri menyusul saat scoping); alur pilih voucher (checkbox multi-select) → pilih template → cetak; kirim voucher via WhatsApp (opsional); **minimal 1 template contoh siap pakai** dibuat tim BOSS App (kartu voucher dengan QR code, logo, harga, kode, footer — referensi desain dari HTML/CSS Agung). Kemungkinan terhubung ke `HotspotPackage` (v0.14.4) sebagai sumber data paket — tapi entity "voucher/token individual hasil generate" **belum ada di codebase** (beda dari `HotspotPackage` yang cuma definisi paket), kemungkinan besar perlu dibangun juga sebagai bagian sprint ini. Decision-gate scope lengkap terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | Backlog |
| v0.22.0 | Operasional     | Manajemen User (Staff CRUD + Referral Terpadu) | Cluster CRUD Staff internal (tabel `users` + role Spatie) sekaligus rombakan lanjutan Portal Referrer menuju unifikasi. Branch lama `manajemen-user` (dari `main`, 2026-09-02) DITINGGALKAN sebagai basis kerja (stale ~2 minggu, cuma 1 commit dokumentasi, nol kode genuinely dibangun) — dikerjakan ulang dari `main` di branch `v0.22.1-staff-crud`. Sub-versi terkunci — **urutan direvisi 2026-09-15** (gara-gara insiden Kamisem di bawah + keputusan login-via-HP; jangan asumsikan nomor sub-versi dari catatan lama di bagian lain file ini, baris ini yang final): **v0.22.1 "Staff CRUD Dasar"** — migration `users.is_disabled`+`users.phone` (nullable, HP di sini masih sekadar data kontak, BELUM jadi alat login), `UserPolicy` 4 method terpisah (viewAny/view/create/update/delete), `StaffService` (create dengan password acak show-once, update tanpa sentuh password, disable/enable, delete dengan guard eksplisit ke `reseller_users`/`technicians`/`cpe_action_logs` — 3 relasi nyata yang kalau tidak di-guard akan cascade/RESTRICT diam-diam), blokir login akun disabled di KEDUA entry point (`Fortify::authenticateUsing()` + legacy `ReferrerLoginController`), semua 9 role Spatie termasuk superadmin bisa dipilih — **Selesai, tagged `v0.22.1`**; **v0.22.2 "Login via Nomor HP + Email Opsional"** — `users.phone` naik jadi alat login utama (`NOT NULL`+`UNIQUE`, `users.email` jadi nullable), `LoginIdentifierResolver::resolvePhoneUser()` (cek `users.phone` dulu, fallback `referrers.phone`) dipakai bareng login utama (`/login`) dan jalur kompat lama (`/referrer/login`), `StaffService`+`StaffIndex` phone wajib/email opsional. Fix susulan: migration data menormalisasi ulang `users.phone` akun LAMA yang belum pernah lewat normalize-on-save (login via HP untuk akun existing tadinya selalu gagal apa pun format yang diketik — root cause: normalize-on-save tidak retroaktif ke baris yang sudah ada) — **Selesai, tagged `v0.22.2`**; **v0.22.3 "Checkbox 'Jadikan juga Referrer' + Link/Unlink Otomatis"** (dulu bernomor v0.22.2 sebelum revisi urutan ini) — checkbox di form create Staff, muncul reaktif cuma untuk role `sales_internal`/`sales_freelance`/`customer_service`/`teknisi`, `ReferrerService::createAndLinkToStaff()` (reuse `linkExistingUser()`, guard collision `(tenant_id, phone)` eksplisit sebelum insert — pesan jelas, staff tetap berhasil dibuat meski link Referrer gagal), disable/enable staff cascade ke status Referrer ter-link, delete staff dengan Referrer ter-link tetap boleh (Referrer tidak ikut hilang, `user_id` jadi null via `nullOnDelete()` yang sudah ada sejak awal) — **Selesai, tagged `v0.22.3`**; **v0.22.4 "Auto-kirim Password ke WA/Email"** (dulu bernomor v0.22.3) — `StaffService::create()` otomatis mengirim 2 pesan WA terpisah (pengantar + password polos, event type baru `StaffInitialPasswordNotice`/`StaffInitialPasswordValue`, disetujui eksplisit — password polos SENGAJA tidak pernah lewat sistem Template WA sama sekali, dijamin struktural tidak bisa dirusak admin lewat edit template), plus fitur baru "Lupa Password" khusus staff (`/staff/forgot-password`, `StaffActionOtpService`, reuse event type `ReferrerActionOtp` — pola persis Lupa Password Referrer) — **Selesai, tagged `v0.22.4`**; **v0.22.5 "Full Regression + Close Cluster"** (penutup cluster v0.22.0, dulu bernomor v0.22.4) — full regression suite dijalankan penuh (2101 test, 0 gagal), Pint full-codebase bersih (3 isu pre-existing di file tak disentuh cluster ini, tidak diperbaiki), 0 TODO/FIXME tertinggal di 33 file yang disentuh v0.22.1-v0.22.4 — **Selesai, tagged `v0.22.5`**. **v0.22.6 "Wajib Ganti Password (First-Login) + Cleanup Akun"** (2026-09-17, REOPEN cluster v0.22.0 untuk 1 patch kecil, branch `v0.22.6-force-password-change` dari `main`) — kolom `users.must_change_password` (boolean, default false); `StaffService::create()` set `true` untuk SETIAP staff baru (password-nya selalu random-generated); `App\Http\Middleware\EnsurePasswordChanged` (alias `password.changed`, dipasang HANYA di grup `['auth','admin.panel']` — TIDAK PERNAH di grup `customers.list`/`referrer.portal`, jalur Referrer sama sekali tidak terpengaruh) memaksa redirect ke halaman `/change-password` (`App\Livewire\Auth\ChangePassword`) sampai user mengganti password-nya sendiri; `StaffForgotPassword::submitPassword()` (reset via OTP) set `false` — user sudah pilih sendiri, tidak perlu dipaksa ganti lagi. Form `/change-password` SENGAJA cuma "Password Baru" + "Ulangi Password Baru" — TANPA "Password Saat Ini" (dikonfirmasi eksplisit Agung: user sudah lolos autentikasi normal untuk sampai ke halaman ini, re-input password lama cuma nambah friksi tanpa nilai keamanan tambahan; beda dari `StaffForgotPassword` yang jalur GUEST dan verifikasi identitasnya lewat OTP WhatsApp). Plus cleanup akun: SEMUA 8 user existing (termasuk 2 akun "TEST - Jangan Hapus" — guard `StaffService::delete()` TIDAK memblokir keduanya, karena baris `Technician` terkait sudah dihapus di sesi cleanup closure v0.26.0 sebelumnya) dihapus lewat `StaffService::delete()` (guard tetap aktif, tidak di-bypass), lalu akun baru Agung Haryanto dibuat manual (bukan lewat `StaffService::create()` — email/phone di-reuse sama persis, role `superadmin`, password fixed `"password"`, `must_change_password=true`, SENGAJA TIDAK lewat 2 pesan WA otomatis karena password-nya bukan random). **Diverifikasi manual Agung** (login pertama → langsung `/change-password` → ganti password → lanjut dashboard normal) — **Selesai, tagged `v0.22.6`** (103 test Auth-terkait hijau, Pint bersih). **Backlog tersisa dari cleanup ini**: staff teknisi (Sahrul/Yusuf/Firman) yang ikut terhapus perlu dibuat ulang lewat `/staff` untuk kelanjutan testing broadcast WA teknisi di cluster v0.26 (lihat entry Backlog gap `technicians` di bawah). **v0.22.7 "Lock Referral Pelanggan saat Staff-Referrer Dihapus"** (2026-09-20, REOPEN cluster v0.22.0 lagi, branch `v0.22.7-referral-lock-on-delete` dari `main`) — kolom `customers.referral_locked` (boolean, default false) + `customers.locked_former_referrer_name` (string, nullable). `StaffService::delete()` (dalam TRANSAKSI yang sama dengan hapus staff, method baru `lockCustomerReferralsForDeletedStaff()`) mengunci setiap `Customer` yang mengarah ke Referrer ter-link staff yang dihapus: `referred_by_referrer_id` genuinely dikosongkan (bukan dibiarkan nyantol ke Referrer tanpa login), nama Referrer lama disimpan sebagai jejak. `CustomerShow::referrerLocked()` diperluas (JUGA `true` kalau `referral_locked`, bukan cuma `referred_by_referrer_id` terisi) + `updateCommissionAttribution()` menolak EKSPLISIT (addError, bukan diam-diam diabaikan) percobaan pindah referral untuk customer yang `referral_locked`. Tampilan panel "Paket & Referral" (mode readonly maupun edit) menunjukkan "Referral: (kosong) — sebelumnya oleh {nama}, terkunci karena staff resign, tidak bisa dipindahtangankan" (styling muted). **Forward-only, TANPA migrasi data retroaktif** — dikonfirmasi Agung: kasus lama Kamisem (insiden v0.22.1 di bawah) sudah dibereskan manual sebelum kolom ini ada, dan diverifikasi ulang di Langkah 0 (0 customer nyantol ke referrer id manapun yang tersisa saat itu). **Diverifikasi manual Agung — Selesai, tagged `v0.22.7`** (42 test scoped + 239 test regresi lebih luas hijau). **v0.22.8 "Auto-cleanup Referrer Orphan Kosong + Delete Guard Ketik-Nama"** (2026-09-20, sama-hari, branch `v0.22.8-referrer-collision-ui` dari `main` — SIBLING v0.22.7, bukan turunannya, dikonfirmasi lewat investigasi graph terpisah sebelum closure) — 2 bagian independen: **(A)** `ReferrerService::createAndLinkToStaff()` — collision `(tenant_id, phone)` sekarang dibedakan: Referrer orphan (`user_id` null) DAN genuinely 0 data nyantol (0 `commission_ledger`, 0 `customers`) → row lama **DIHAPUS PERMANEN** (hard delete, `Referrer` tidak pakai SoftDeletes), staff dapat Referrer BARU yang fresh (id beda dari yang lama) — staff TIDAK PERNAH mewarisi identitas/histori Referrer lama; orphan TAPI ada data nyantol, ATAU sudah taken (`user_id` user lain) → hard block, SATU pesan generik yang sama untuk kedua sub-kasus ("...nomor HP ini sudah pernah dipakai dan masih ada data terkait / masih aktif dipakai user lain..."), row lama tidak disentuh. `commission_ledger.referrer_id` adalah `cascadeOnDelete()` (bukan RESTRICT) — pengecekan "0 data nyantol" di kode aplikasi karena itu WAJIB benar, bukan sekadar optimisasi. **(B)** Delete guard `StaffIndex` diganti dari `wire:confirm` native browser (dikonfirmasi Langkah 0: MASIH UTUH, tidak pernah ke-drop) jadi modal ketik-nama — tombol "Hapus Permanen" disabled sampai input PERSIS cocok nama staff (case-sensitive), berlaku sama untuk semua staff tanpa pengecualian, defense-in-depth server-side kalau nama tidak cocok (modal tetap terbuka + error, bukan silent no-op). Iterasi PERTAMA sub-versi ini sempat menawarkan tombol "Link ke Referrer lama" untuk kasus orphan — DIGANTI TOTAL oleh (A) di atas sebelum closure (staff baru tidak boleh mewarisi identitas Referrer lama sama sekali). **Selesai, tagged `v0.22.8`** (227 test hijau filter Staff). Simulasi `git merge-tree` mengonfirmasi kedua sibling branch (v0.22.7/v0.22.8) bisa digabung tanpa konflik sebelum closure dieksekusi — satu-satunya file overlap (`StaffServiceTest.php`) auto-merge bersih. **Insiden nyata v0.22.1 (2026-09-15)**: akun Referrer produksi lama ("Kamisem") sempat terhapus permanen lewat `/staff` karena halaman itu awalnya menampilkan SEMUA baris `users` tanpa filter role (akun portal zero-role ikut muncul, tanpa tanda visual apa pun) — root cause ditutup (`StaffIndex::render()` sekarang `->whereHas('roles')`), 7 baris `customers.referred_by_referrer_id` yang mengarah ke akun itu di-unlink manual (nol pelanggan hilang, diverifikasi count sebelum/sesudah), row `referrers` dihapus permanen atas konfirmasi eksplisit Agung setelah dipastikan tidak ada data pelanggan yang ikut hilang. Lihat CLAUDE.md untuk kronologi investigasi penuh. | Selesai — v0.22.1 (tag `v0.22.1`), v0.22.2 (tag `v0.22.2`), v0.22.3 (tag `v0.22.3`), v0.22.4 (tag `v0.22.4`), v0.22.5 (tag `v0.22.5`, penutup cluster — full regression 2101 test hijau), v0.22.6 (tag `v0.22.6`, 2026-09-17, patch reopen — wajib ganti password login pertama + cleanup akun, 103 test Auth-terkait hijau), v0.22.7 (tag `v0.22.7`, 2026-09-20, patch reopen — lock referral pelanggan saat staff-Referrer dihapus), v0.22.8 (tag `v0.22.8`, 2026-09-20, patch reopen — auto-cleanup Referrer orphan kosong + delete guard ketik-nama staff, 227 test hijau) — 8 sub-versi total |
| v0.23.0 | Network | OMCI Integration untuk Zero-Touch ONT Provisioning | **Cluster dimulai — scope detail `v0.23.2` dan seterusnya BELUM ditentukan, decision-gate terpisah.** Terpisah TOTAL dari TR-069/GenieACS (sudah dibangun sejak v0.7.x) — OMCI dipakai ONT yang **tidak** support TR-069. **BOSS App integrasi LANGSUNG ke OLT** (CLI native vendor: HSGQ, ZTE, dll) — **TIDAK lewat SmartOLT sebagai perantara/proxy**. **Keputusan terkunci (v0.23.1, 2026-09-21 — MENGGANTIKAN catatan lama "SmartOLT tetap dipakai paralel" di baris ini)**: (1) **SmartOLT dibuang PENUH dari BOSS App** — bukan lagi dipakai paralel untuk kebutuhan apa pun; provisioning ONT baru ke depan sepenuhnya lewat integrasi native OLT (CLI/API vendor langsung); (2) **jalur jaringan produksi** = sidecar OLT dedicated via WireGuard, **dikerjakan di `v0.23.2`** (bukan v0.23.1 — riset CLI v0.23.1 memakai jalur sementara lewat network namespace `librenms-dispatcher` yang sudah ada, bukan jalur produksi); (3) **akses CLI riset** = read-only dengan allowlist command per-OLT (bukan tulis sembarangan, tanpa `save`), kredensial tidak pernah dicetak/dikutip/disimpan di mana pun. **Gambaran besar 3 jalur provisioning ONT ke depan**: (1) **TR-069** via GenieACS — sudah ada (v0.7.x); (2) **OMCI** via integrasi native OLT — sprint ini; (3) **DHCP Option 43** — solusi sementara effort rendah, sudah disinggung sebelumnya. **`v0.23.1` "Riset CLI OLT" SELESAI (2026-09-21, verifikasi manual Agung)** — dokumen referensi CLI read-only `docs/omci/hsgq-e04id-cli-reference.md` (HSGQ-E04ID/EPON) dan `docs/omci/hsgq-g02id-cli-reference.md` (HSGQ-G02ID/GPON); item keamanan yang ditemukan selama riset (kredensial sementara, SNMP community) dicatat di `docs/omci/backlog-security.md`, belum dieksekusi. **Urutan sub-versi TERKUNCI (keputusan Agung, 2026-09-21)**: `v0.23.2` Riset CLI ZTE C300, `v0.23.3` Sidecar OLT via WireGuard, `v0.23.4` Registry ONU, `v0.23.5` Aktivasi ZTE, `v0.23.6` Aktivasi G02ID, `v0.23.7` Aktivasi E04ID, `v0.23.7.1` Go-live panel OMCI write-activation untuk SEMUA pelanggan (status Backlog — detail lengkap di akhir baris ini), `v0.23.8` Orkestrator, `v0.23.9` Penutupan cluster — **nama slot saja, scope detail per sub-versi (`v0.23.3` dan seterusnya) BELUM ditentukan**, jangan diasumsikan dari baris ini. **`v0.23.2` "Riset CLI ZTE C300" SELESAI (2026-09-22, verifikasi manual Agung)** — dokumen referensi CLI read-only `docs/omci/zte-c300-cli-reference.md` (login/mode, tabel command TERUJI/DARI REFERENSI PUBLIK/BELUM DIUJI, urutan konfigurasi aktivasi nyata dari 2 ONU uji Agung — `onu type sn` di level PON, `tcont`/`gemport`/`service-port`/VLAN di level interface ONU, `pon-onu-mng` untuk flow/vlan-filter/akses manajemen termasuk TR-069 lewat allowlist `security-mgmt` generik — BUKAN blok `tr069-mgmt` terpisah seperti dugaan referensi publik awal, tabel profil paket tcont+traffic 9 profil bernama selaras `PppPackage` BOSS App, katalog 28 tipe ONU bawaan firmware). Item keamanan tambahan dari riset ini (password akun telnet SmartOLT di ZTE, akun BOSS terbatas belum dibuat, kemungkinan port-forward Telnet/SNMP ke IP publik NAS, peringatan "password tidak kuat" dari device) dicatat di `docs/omci/backlog-security.md`, belum dieksekusi. **Format identitas ONU TERKUNCI**: `"Nama - CID"` — nomor HP TIDAK LAGI ditulis di field nama/desc OLT (mengoreksi pola lama yang teramati di riset v0.23.1, `"Nama - NomorTelepon"`); perubahan massal ONU LAMA yang masih pakai pola nomor-HP adalah sub-versi terpisah nanti, TIDAK termasuk cluster ini. Nomor slot `v0.23.0` — `v0.22.0` ("Manajemen User") didaftarkan di branch `manajemen-user` (belum di-merge saat baris ini ditulis). **`v0.23.7.1` (Backlog, DI DALAM cluster v0.23.0, setelah v0.23.7 E04ID, sebelum v0.23.8 Orkestrator)**: Buka panel 'Konfigurasi WAN ONU' untuk SEMUA pelanggan (bukan hanya is_test_fixture) — go-live produksi OMCI write-activation. Prasyarat WAJIB sebelum dikerjakan: (a) G02ID (v0.23.6) dan E04ID (v0.23.7) sama-sama sudah terbukti tulis dengan aman ke hardware asli, bukan baru sintaks CLI; (b) logic gating PER-VENDOR OLT dirancang — tombol 'Terapkan ke ONU' harus tahu OLT pelanggan itu ZTE/G02ID/E04ID dan menolak dengan jelas kalau vendor belum didukung, BUKAN mencoba menjalankan command yang belum teruji; (c) WAN3 (bridge/hotspot VLAN172) — putuskan apakah harus selesai dulu atau tetap backlog saat go-live; (d) pertimbangkan guard tambahan khusus data pelanggan nyata (konfirmasi eksplisit sebelum delete+recreate ONU, audit log siapa yang menerapkan, dst) karena ini akan menyentuh ratusan koneksi aktif, bukan 2 akun dummy terkendali seperti v0.23.5. Keputusan desain lengkap menyusul di decision-gate terpisah saat item ini mulai dikerjakan — JANGAN diasumsikan/dikerjakan sebagian sebelum itu. **`v0.23.8.5b` (Verifikasi device) SELESAI di MODEM PELANGGAN NYATA (2026-10-25)**: admisi E04ID (bind-onu+confirm, onu-id auto-assign read-back) + jalur TR-069 CT-COM (pushWanBridge LanInterface→instance yg ADA, pushSsid guest open, disableUnboundWlan, naming E04ID=no-op) semua terbukti di `ZICG2976A4FC` (customer #57), lihat CLAUDE.md "OMCI/ZTP gotcha E04ID" + `docs/omci/ztp-dynamic-config-design.md` H7. **Sisa cluster**: orkestrator end-to-end ke device nyata (`v0.23.8`), UI panel (`v0.23.6`-adjacent `v0.23.8.6`), pensiun `RemoteWanConfig`/`default-wan.js` (`v0.23.8.7`), regression penuh (`v0.23.8.9`). **Backlog teknis**: ~~op sidecar `hsgq_e04id.bind_onu` read-back pakai node salah~~ **DITUTUP 2026-10-25** (read-back di node `configure` + op read `show_onu_info_mac`, terverifikasi read-only ke OLT nyata); ~~guard 5GHz di `pushSsid`~~ **DITUTUP 2026-10-25** (spec 5g instance tak-ada di-skip, tak AddObject buta); **tersisa**: replay-safety ZTE. **`v0.23.8.6c` (Deteksi merek data-model + UJI PENUTUP provision()) SELESAI di modem pelanggan nyata (2026-10-26)**: `cpeBrandKey()` fallback ke data-model GenieACS (objek `X_CT-COM_*` → ctcom) karena `cpe_devices.manufacturer` fleet berisi PREFIX SERIAL (ZICG 212/CIOT 95/dll), bukan nama vendor (343/420=82% tak match brand-key lama); kredensial WAN CT-COM di-fix dari sumber benar (profil static/radcheck + guard keras "username wajib ada di radcheck"). Orkestrator `provision()` end-to-end di `ZICG2976A4FC` (#261): wan_internet (static 085601070033) + wan_bridge + ssid + disable_unbound_wlan + naming(E04ID no-op) + save — **WAN10 PPPoE pelanggan TETAP Connected sepanjang monitor 5 menit, nol gangguan** (commit `f84778c`+`09d1c9b`, lihat design doc H8 + CLAUDE.md). **Backlog teknis baru**: (1) audit 29 device manufacturer "ZTE"→zte_generic — cek apakah data-model-nya CT-COM (harusnya ctcom); (2) `cpe_devices.manufacturer` fleet berisi prefix serial bukan nama vendor (ZICG 212/CIOT 95/…) — pertimbangkan normalisasi sumber manufacturer. **`v0.23.8.7` (Pensiun RemoteWanConfig/auto-WAN) — PENSIUN DITUNDA (keputusan 2026-10-26, B-minus)**: investigasi read-only menemukan auto-WAN (`RemoteWanConfig`+preset `boss-auto-wan`+`default-wan.js`) saat ini hanya melayani **1 modem uji** (preset `precondition` scoped ke SN `CMDCA21C01E7`; `enabled=true`), BUKAN fleet — 419 dari 420 device tak pakai auto-WAN maupun ProvisioningProfile ZTP (WAN dari config on-device existing). **Belum ada pengganti PASIF berbasis profil** untuk "modem baru colok → WAN otomatis tanpa sentuh per-device": ZTP `provision()` butuh profil+OLT+brand eksplisit per-device, bukan preset GenieACS pasif. Dilakukan hanya **B-minus** (nol perubahan perilaku): catatan UI di form `/remote-config` (fallback lama, pakai Profil Provisioning untuk per-pelanggan) + docs; preset/flag/job/tabel/policy TIDAK disentuh. **Syarat pensiun PENUH (prasyarat sebelum hapus)**: bangun fallback pasif berbasis profil — artinya ProvisioningProfile perlu tempat untuk **SN allowlist** + **argumen preset** (ekuivalen `RemoteWanConfig::toProvisionArgs()`) supaya `GenieAcsPresetService` bisa disumberkan dari profil, bukan singleton. **Keputusan TERPISAH (jangan dibundel ke pensiun auto-WAN)**: nasib `wan_config_templates` (0 baris) + `WanConfigPushService` — ini fitur AKTIF & independen (push per-device via `sendTask`, ter-hook ke `SubscriptionRenewalService::renew()` best-effort, resolve template by `modem_type_id`; 0 template = push no-op saat ini), BUKAN bagian mekanisme auto-WAN; `/remote-config` juga menampung section `WanConfigPushLookup` + policy `remote_config.*` dipakai bersama — mematikan salah satu harus jaga yang lain. **`v0.23.9` PENUTUPAN CLUSTER (8.9, 2026-10-26) — regresi penuh dijalankan, SIAP TUTUP setelah 1 fix kecil + verifikasi manual Agung (belum merge/tag)**: PHP `php artisan test` tanpa filter = **2426 lulus / 3 gagal**, pytest olt-sidecar = **172 lulus**, Pint 65 file clean. Dari 3 gagal: 2 **PRE-EXISTING bukan v0.23** (dikonfirmasi gagal di `develop`) — `FrontendBuildTest` (`window.claimForm` tak ada di `app.js`, oversight v0.12.6) + `WhatsappIncomingMessageWebhookTest`; 1 **v0.23 TEST BASI bukan bug produk** — `ProvisioningSsidTest::guest_wifi_absent...` baris 152 masih `pending=[4,8]` padahal guard 5GHz (commit `2be6e2e`, terverifikasi hardware) kini `[4]`+8 di `skipped` → butuh update 1 assertion (belum dikerjakan, "jangan ubah test untuk memaksa lulus"). Infra `3b9df1e`(ipam ip_range)+`562886d`(session.upload_progress) cherry-picked di branch ini (`-`, tak bentrok saat merge); `904d0fd`(docker log rotation) TIDAK di branch ini (merge terpisah). **BACKLOG v0.23 tersisa (dikelompokkan)**: (1) *OMCI/ZTE* — replay-safety ZTE + alokasi onu-id ZTE (`show gpon onu uncfg` indeks tak reliabel, lihat baris ini); (2) *auto-WAN* — pensiun `RemoteWanConfig` DITUNDA (v0.23.8.7, butuh fallback pasif berbasis profil: SN allowlist + args preset di ProvisioningProfile); (3) *WanConfig* — nasib `wan_config_templates`(0 baris)+`WanConfigPush` (fitur aktif, hook `SubscriptionRenewalService`, 0 template) = keputusan terpisah; (4) *data manufacturer* — audit 29 device manufacturer `"ZTE"`(→zte_generic, cek apakah data-model CT-COM) + `cpe_devices.manufacturer` fleet berisi prefix serial (ZICG 212/CIOT 95) bukan nama vendor (343/420 tak match brand-key lama); (5) *RADIUS* — migrasi skema username PPPoE (pelanggan termigrasi v0.8.4 = nomor telepon, bukan `{cid}@ppp.bajastu.id`); (6) *keamanan* — `docs/omci/backlog-security.md` (kredensial sementara OLT, SNMP community, akun BOSS terbatas ZTE belum dibuat); (7) *monitoring* — container mati tak ter-surface di `/monitoring` (gap known, lihat "Audit Docker vs Monitoring"). Status akhir teknis: `docs/omci/ztp-dynamic-config-design.md` H10. | Closed 2026-10-26 |
| v0.24.0 | Network         | Redundansi WireGuard Node — Server Fisik Terpisah | **Reservasi slot nomor + nama saja — scope detail BELUM ditentukan, decision-gate terpisah.** Server VPS kedua (`160.25.201.205`) sudah diinvestigasi dan siap (Docker belum terinstall, network bersih, latency ~0.5ms ke server utama) tapi BELUM dipasang node WireGuard — arsitektur pool VPN sekarang (sticky `/30` per NAS, fragment+reconcile — lihat CLAUDE.md bagian "WireGuard /30 Per-NAS Tunnel Blocks"/"Fragment+Reconcile Routing") berasumsi semua node berada di **1 Docker host yang sama**, perlu desain ulang untuk node lintas-host (routing antar host, bukan sekadar tambah container `wireguard-nodeN` baru). Terkait juga catatan lama "OSPF Dynamic Routing — DISABLED" (lihat CLAUDE.md) yang eksplisit menyebut kondisi ini sebagai pemicu untuk dipertimbangkan ulang: "kalau/ketika node container ini ever actually move to separate PHYSICAL servers... real routing protocol convergence... jadi real requirement fragment+reconcile's simple polling loop can't cleanly solve." Scope detail belum ditentukan — decision-gate terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | Backlog |
| v0.25.0 | Operasional     | Arsitektur Multi-Tenant SaaS — Isolasi per Pelanggan BOSS App | **Reservasi slot nomor + nama saja — INI KEPUTUSAN ARSITEKTUR FUNDAMENTAL, direkomendasikan jadi prioritas pembahasan strategis SEBELUM banyak fitur baru lain dibangun di atas asumsi arsitektur yang belum final — bukan keputusan cepat, perlu sesi perencanaan serius tersendiri.** Keputusan model bisnis BOSS App sebagai produk dijual ke ISP lain. Referensi model Agung: MixRadius — 1 deployment, banyak penyewa dibedakan subdomain saja, fitur identik. BOSS App sudah punya fondasi `tenant_id` di hampir semua tabel (mendukung pola serupa untuk lapisan aplikasi web/CRM/billing/komisi). **TAPI ada komplikasi nyata yang mungkin tidak dihadapi MixRadius**: BOSS App langsung mengelola infrastruktur jaringan fisik (FreeRADIUS, WireGuard, GenieACS) — berbagi instance yang sama antar ISP yang tidak saling kenal berisiko (keamanan data RADIUS lintas-tenant, tabrakan skema IP internal masing-masing ISP — persis kelas masalah yang sudah pernah dialami sendiri di insiden WireGuard IP collision, lihat CLAUDE.md). Kemungkinan besar arsitektur yang tepat = **hybrid**: aplikasi web+database shared (pola subdomain seperti MixRadius), TAPI infrastruktur jaringan (FreeRADIUS/WireGuard/GenieACS) tetap terisolasi per-tenant (desain detail belum ditentukan — bisa container terpisah per tenant, atau namespace yang sangat hati-hati). Terkait juga dengan `v0.19.0` (Feature Toggle/Module Management, sudah terdaftar) — kemungkinan saling melengkapi. Scope detail belum ditentukan — decision-gate terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | Backlog |
| v0.26.0 | Installation    | WO Auto-Dispatch Scheduling + Notifikasi (Prasyarat v0.13.4) — **Done** | **PRASYARAT BLOCKING untuk v0.13.4 (WA-bot PSB), BUKAN backlog biasa yang bisa ditunda tanpa batas.** Dicatat dari planning chat v0.13.0, 2026-09-15, hasil decision-gate v0.13.4 yang menemukan gap ini. Domain Installation/WorkOrder — BUKAN scope WhatsApp, WA cuma efek samping. Mekanisme yang dibutuhkan (dijelaskan Agung): WO "keluar" (dispatch, terlihat/aktif ke teknisi) mengikuti jadwal — kalau calon pelanggan punya janji hari+jam kunjungan spesifik (sudah diinput sales/admin) → WO dispatch 2 jam sebelum janji itu; kalau TIDAK ada janji spesifik → WO keluar segera, tidak peduli hari/jam. Reminder: kalau WO masih belum dikerjakan (status belum Completed) keesokan harinya → dispatch ulang/notifikasi ulang jam 8 pagi. "Keluar"/dispatch memicu 2 notifikasi WA: (a) japri ke teknisi yang di-assign, (b) notifikasi ke grup WA. **Temuan investigasi teknis (2026-09-15, dicatat verbatim supaya sprint berikutnya tidak mengulang investigasi)**: kolom `work_orders.scheduled_at` SUDAH ADA di skema (migration `2026_08_03_170003`) tapi genuinely dead — tidak ada satu pun UI/API/Service yang pernah mengisi nilainya (`StoreWorkOrderRequest` dan `AssignWorkOrderRequest` tidak menerima field ini sama sekali); tidak ada scheduled command/cron yang cek WO berdasarkan janji — 21 file di `app/Console/Commands/` dicek satu-satu, nol yang relevan; `WhatsappEventType` belum punya case untuk "WO ditugaskan/dispatch ke teknisi" — infrastruktur generik `WhatsappGatewayService` sudah ada dan reusable, tapi event type + titik pemanggilannya (kemungkinan besar di `WorkOrderService::assignTechnician()` atau command baru) belum dibuat; kirim WA ke GRUP belum ada kapabilitasnya sama sekali di level gateway Go — bukan sekadar "belum di-wire" di Laravel, `whatsapp-gateway/` (Go/whatsmeow) saat ini SELALU membangun JID individu (`@s.whatsapp.net`), tidak ada jalur kirim ke JID grup (`@g.us`) di mana pun, baik sisi Go maupun `WhatsappPhone::normalize()` Laravel — ini butuh pengembangan baru di gateway, bukan reuse; CLAUDE.md section v0.5.0 sudah lama mencatat gap generik ini ("automatic WhatsApp notifications for work order events... wasn't wired up this sprint") — belum pernah diambil sprint mana pun sejak saat itu. Perlu dikerjakan sebagai cluster/versi tersendiri sebelum v0.13.4 bisa lanjut — decision-gate scope lengkap terpisah saat sprint ini benar-benar dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini | **In Progress** — **v0.26.1 Selesai** (merged `develop`→`main`, tagged `v0.26.1`, 2026-09-15): `work_orders.scheduled_at` (janji hari+jam kunjungan, sudah ada di skema sejak v0.5.0 tapi dead) genuinely bisa diisi lewat `StoreWorkOrderRequest` (`POST /api/v1/work-orders`) dan diedit pasca-create lewat UI "Atur Jadwal" di `WorkOrderShow` (`WorkOrderService::scheduleVisit()`) — nol logic dispatch/notifikasi WA di sini, murni wiring. **v0.26.2 Selesai** (merged `develop`→`main`, tagged `v0.26.2`, 2026-09-16 — 3 sub-versi menumpuk di 1 branch sebelum sempat di-tag terpisah, cuma 1 tag di titik merge ini, bukan 3): Settings "Konfig WA Gateway" (`work_order_dispatch_settings` per-tenant, dispatch_offset_minutes/reminder window) + command `work-orders:dispatch` (self-throttle per-tenant, `->everyMinute()`) + hook HYBRID di `WorkOrderService::createFromSubscription()` (WO tanpa janji dispatch segera in-line, WO dengan janji menunggu command) + halaman list `/work-orders` (sidebar "Pelanggan", bukan CRUD penuh — filter status, assign teknisi inline reuse `assignTechnician()`/`WorkOrderPolicy::manage()`). **Approach registrasi FINAL: satu pintu** — investigasi menemukan alur registrasi→subscription→WO sebelumnya TIDAK PERNAH otomatis sama sekali (2 form manual independen, bukan async); pendekatan awal (field "Janji Kunjungan" di form "Buat Langganan" terpisah, sempat dibangun sebagai langkah antara) DIGANTIKAN — field ppp_package_id di form "Registrasi Pelanggan" sekarang WAJIB (dulu opsional/dead sejak v0.9.4) dan submit-nya langsung membuat Customer+Subscription+WorkOrder dalam SATU transaksi DB (`RegistrationService::register()`, parameter `$subscription` opsional — backward-compatible untuk API). Field Janji Kunjungan di form "Buat Langganan" TETAP ADA (dipakai pelanggan existing nambah langganan baru), tapi menu "Subscriptions" di-unlink dari sidebar; tombol "+ Pelanggan Baru" (CreateCustomerAction inline, duplikat fungsi registrasi tanpa NIK/koordinat/referrer/paket/komisi) dihapus dari `/customers`. **v0.26.3 Selesai** (merged `develop`→`main`, tagged `v0.26.3`, 2026-09-16 — merge diinstruksikan langsung Agung tanpa verifikasi manual browser terpisah, beda dari pola closure sebelumnya di cluster ini, dicatat eksplisit di commit merge-nya): `WhatsappEventType::WorkOrderDispatched` (baru) — SATU event type mencakup dispatch awal DAN reminder H+ lewat variabel `{status_notice}` (`WhatsappTemplateService::resolve()` cuma resolve 1 template per event_type, bukan 2 template terpisah). Temuan Langkah 0 mengubah desain: di titik dispatch, `technician_id` HAMPIR SELALU masih null secara struktural (`assignTechnician()` cuma valid dari status `Ready`, jauh setelah dispatch terjadi) — jadi WA japri di titik DISPATCH AWAL BROADCAST ke semua teknisi aktif tenant terkait ("siapa cepat dia dapat"), bukan ke 1 teknisi. Untuk REMINDER: kalau `technician_id` sudah terisi (assign manual sudah terjadi), kirim CUMA ke teknisi itu; kalau belum, broadcast lagi. Kirim ke grup WA TETAP placeholder — belum dikerjakan. **v0.26.4 Selesai** (merged `develop`→`main`, tagged `v0.26.0` di commit merge `766aeb0` 2026-09-17 — satu tag penutup untuk SELURUH cluster, bukan tag per sub-versi individual, karena semua sub-versi menumpuk sampai ke titik merge ini): kapabilitas kirim ke grup WA di gateway Go/whatsmeow — `GET /sessions/{key}/groups` (`Manager.ListGroups()` → `client.GetJoinedGroups()`) + `POST /sessions/{key}/send-group` (`Manager.SendGroupMessage()`, guard `types.ParseJID()` + `Server=="g.us"`, kegagalan permanen — bot bukan anggota grup lagi — ditandai `IsPermanentGroupSendError()` dikonfirmasi lewat pembacaan langsung source whatsmeow); Laravel `WhatsappSessionService::listGroups()` + `WhatsappGatewayService::buildAndQueueForGroup()` (Opsi A: `phone_number` dipakai ulang untuk JID grup mentah, tanpa kolom baru) + `SendWhatsappGroupMessageJob` (retry/backoff identik job individu, TAPI flag `permanent` dari gateway → langsung `failed` tanpa retry berulang); dropdown pilih grup (baca live dari gateway, bukan input JID manual) di Settings "Konfig WA Gateway". Full regression suite gerbang penutup cluster: 2175 passed, 0 failed, 6684 assertions. **Verifikasi manual 2026-09-17**: Lapis 1 (kirim satu pesan test manual ke grup asli "Token Wifi - Support - Bajastu", `dispatchSync()` langsung tanpa lewat siklus dispatch otomatis) **SUKSES** — dikonfirmasi masuk ke HP Agung. Lapis 2 (simulasi siklus dispatch penuh dengan broadcast japri ke teknisi asli) **TIDAK bisa lanjut** — investigasi menemukan gap arsitektur nyata (tabel `technicians` tidak tersinkron dengan staff role teknisi, lihat entry Backlog baru di bawah) sehingga tidak ada satu pun teknisi ASLI yang bisa dites; ditutup sebagai gap Backlog terpisah, BUKAN blocker closure cluster ini — kapabilitas kirim grup WA sendiri (fokus utama v0.26.4) sudah terverifikasi bekerja penuh. Sebelum closure, 2 baris `Technician` dummy ("TEST - Jangan Hapus") + 1 `WhatsappMessageLog` test dibersihkan dari DB (backup diambil lebih dulu) — **`Technician::count()` = 0 pasca-closure, lihat catatan status di bawah.** Hotfix `disable-unrecognized-fallback` (toggle mematikan sementara auto-reply `UnrecognizedMessageFallback` untuk keperluan pairing ulang sesi WA "direct", lihat section terpisah di bawah) ikut merge di titik yang sama — toggle TETAP dimatikan pasca-closure, menghidupkannya lagi adalah keputusan terpisah Agung. **Gap `technicians` DITUTUP 2026-09-20**: 3 baris `Technician` dibuat manual untuk staff teknisi asli (firman/Yusuf/Sahrul, `user_id`/`tenant_id`/`phone` sesuai akun `/staff` masing-masing) — QUICK-FIX MANUAL untuk unblock testing, BUKAN mekanisme sinkronisasi otomatis permanen (itu tetap Backlog terpisah, opsi arsitektur — sinkron otomatis saat role teknisi diberikan, atau evaluasi ulang perlu-tidaknya tabel `technicians` terpisah — belum diputuskan). **`v0.26.0.1` Selesai** (2026-09-20, tag `v0.26.0.1` — patch kecil di atas tag `v0.26.0`, branch `v0.26.0-followup-wo-template-fields` dari `main`): 2 variabel baru di `WorkOrderDispatchService::messageVariablesFor()` — `customer_cid` (dari `customers.cid`, kolom TERPISAH dari `id`/`nik`, dikonfirmasi Langkah 0 sebelum dipakai — bukan NIK seperti dugaan awal) dan `customer_coordinates` (link Google Maps "directions", format PERSIS sama dengan yang sudah dipakai `OdpEdit`/`FiberNodeDetail`/`FiberNodeIndex` — `https://www.google.com/maps/dir/?api=1&destination={lat},{long}`, `'-'` kalau lat/long `null`, kondisi NORMAL saat ini karena SEMUA customer di database belum punya koordinat terisi, v0.16.0 Langkah 12). `WhatsappMessageTemplate` `WorkOrderDispatched` tenant_id=1 diisi versi produksi. **Verifikasi manual 2026-09-20 — LENGKAP untuk Lapis 1 & 2**: Lapis 1 (kirim manual ke grup) SUKSES; **Lapis 2 (simulasi dispatch penuh, KALI INI dengan 3 teknisi ASLI + grup sekaligus, bukan dummy)** — WO test → `dispatched_at` terisi, 4/4 `WhatsappMessageLog` **`status=sent`** (Sahrul/Yusuf/firman/grup Token Wifi - Support - Bajastu), dikonfirmasi Agung diterima dengan benar di semua 4 tujuan. Data test (Customer/Subscription/WorkOrder/4 log) dibersihkan setelah verifikasi; 3 baris `Technician` DIPERTAHANKAN permanen. **⚠️ Lapis 3 (reminder H+1) BELUM diverifikasi manual — SENGAJA DITUNDA** (tidak disimulasikan via `Carbon::setTestNow()`) — akan tervalidasi NATURAL besok pagi saat command `work-orders:dispatch` genuinely jalan jam 08:00 pertama kali setelah 2026-09-20. **Cek `WhatsappMessageLog` (event_type=`work_order_dispatched`, `status`) besok pagi untuk konfirmasi** — kalau ada masalah (0 log baru, status `failed`, atau isi pesan salah), balik ke chat/topik "v0.26.0 Work Order" untuk investigasi lanjutan, jangan mulai dari nol. |
| v0.27.0 | Customer App | Biaya Registrasi, Biaya Perangkat, dan Kepemilikan Perangkat Pelanggan | **Reservasi slot — domain Pelanggan, BUKAN branding/v0.19.1, BUKAN v0.13.x.** Menyimpan biaya registrasi/pemasangan, biaya perangkat, dan flag kepemilikan perangkat (pinjam/beli) di data pelanggan — **temuan audit v0.19.1: TIDAK ADA kolomnya di mana pun saat ini** (`customers`/`subscriptions`/`invoices` tak punya biaya pemasangan/biaya perangkat/flag kepemilikan). Dibutuhkan agar pasal 3 (kepemilikan perangkat) & pasal 4 (biaya pemasangan/perangkat) teks Syarat & Ketentuan bisa dinamis penuh (sekarang pasal 4 pakai kalimat "sesuai yang disepakati pada pendaftaran"). Decision-gate scope lengkap terpisah saat sprint dimulai (BOSS-003) — jangan asumsikan detail apa pun dari baris ini. | **Done — cluster v0.27.0 Closed 2026-11-29 (penutupan v0.27.3).** Dipecah sub-versi (decision-gate 2026-11-28). **`v0.27.1` (Biaya Instalasi/Perangkat — data + input + S&K dinamis) Done** (merged `develop`→`main`, tag `v0.27.1`; uji UI Agung): kolom `subscriptions.device_ownership`(loaned/purchased)+`device_monthly_rent`, tabel `subscription_charges`(setup_fee/device_purchase TERTUNDA, unik subscription_id+type, anak billing BelongsToTenant), `company_profiles.default_setup_fee/default_device_monthly_rent/default_device_purchase_price`; `SubscriptionFeeService` (apply/summary/termsContext/defaults/saveDefaults); input Form Registrasi + Detail Pelanggan + API registrasi + Pengaturan Perusahaan "Biaya Default Pelanggan Baru"; 4 variabel S&K baru `{biaya_instalasi}{status_perangkat}{biaya_perangkat}{pernyataan_kepemilikan_perangkat}` + DEFAULT_V1_BODY pasal 3 (kepemilikan) & pasal 4 (biaya); `WorkOrderCloseService::buildTermsContext` isi variabel dari langganan WO (snapshot); fix `InstallationTermsService::saveNewVersion` portable PostgreSQL (`lockForUpdate()->max()` ditolak Postgres). INVOICE belum diubah (itu v0.27.2). Pelanggan eksisting (527) tidak ditagih (cukup default kolom: loaned, sewa 0, tanpa `subscription_charges`). **`v0.27.2` (Baris biaya di invoice + kuitansi) Done** (merged `develop`→`main`, tag `v0.27.2`; uji UI Agung): `InvoiceService::generateForPeriod` + param `includeSubscriptionExtras` (default true) — setelah baris paket tambah Biaya Sewa Perangkat (loaned & rent>0, tiap periode), satu baris per `subscription_charge` pending lalu charge→billed, settled_externally TIDAK jadi line item/total tapi ditautkan invoice (info); base pajak = jumlah semua line item; charges dikunci `lockForUpdate` tanpa agregat. `cancel()` melepas charges (billed→pending, settled→invoice_id null). Pemanggil migrasi/Perpanjang kirim `false`. Blok "sudah dibayar di lapangan" + baris Terbilang (`App\Support\Terbilang`) di invoice/kuitansi PDF. `TermsRenderer` `{biaya_perangkat}` loaned sewa 0 → "Gratis". **`v0.27.3` (Penutupan cluster) Done** — regresi penuh metode standar **2900 test / 8977 asersi, 0 gagal**; smoke PostgreSQL live (0 subs Active eksisting dapat baris tambahan; generate→cancel dalam transaksi rollback; S&K v2 Dipinjamkan/Gratis benar); 1 test lama `WorkOrderCloseTermsWiringTest` disesuaikan ke "Gratis" (dampak decision-8 v0.27.2, bukan pra-ada). **Backlog v0.27.x:** Prorata; Promo + durasi; Diskon 1x; Fee Seller; log audit perubahan biaya; status perangkat per unit (Gudang); backfill SetupFee/DeviceFee dari MixRadius; **Perpanjangan manual (`RenewalInvoiceService`) tidak menambahkan sewa perangkat/charges** (`includeSubscriptionExtras=false`); **Database test PostgreSQL terpisah untuk phpunit** (saat ini DB test = SQLite :memory:, split driver Postgres↔SQLite tidak teruji otomatis). |
| v0.28.0 | Komunikasi | Gerbang Kirim Otomatis Pelanggan (opt-out + pengaman volume) | Cluster pengaman kirim WA OTOMATIS ke pelanggan menjelang go-live (ribuan pelanggan akan menerima pesan otomatis). **T1 (`v0.28.1`) — Opt-out Pelanggan:** flag per-pelanggan `customers.auto_notify_opt_out` (default false) sebagai lapisan DI ATAS saklar per-tenant `customer_auto_notify_enabled` — ditegakkan di titik tunggal `WhatsappGatewayService::buildAndQueue()` (jalur `context === null`, menutup keempat jalur otomatis: sweep `invoice_issued`, `invoice_due_reminder` H-5/H-0, `customer_suspended_reminder`, `customer_registered`); kirim MANUAL (`InvoiceSendContext`) TIDAK terblokir (banner peringatan di modal). Jejak APPEND-ONLY `customer_notification_opt_out_logs` (model menolak update/delete). Toggle + alasan wajib di Detail Pelanggan (izin `customers.manage` / reseller). `CustomerNotificationOptOutService` (logika di service). **RILIS TIDAK meng-opt-out siapa pun** (default false). **Rencana lanjutan (daftar singkat, belum detail):** T2 pengatur kirim bersama (plafon harian per tenant + throttle/jitter + pemutus bila N gagal / sesi WA putus + prioritas antrean), T3 pasang pengatur ke semua jalur + tab "Kirim Otomatis" di Konfig WA, T4 UI + indikator. Angka plafon/jeda belum ditentukan — decision-gate per sub-versi (BOSS-003). **Catatan T2 (dari T1):** `buildAndQueue()` mengembalikan `null` untuk beberapa alasan berbeda (opt-out, saklar tenant OFF, template nonaktif) — ambigu; gerbang kirim bersama T2 harus mengembalikan HASIL beralasan (mis. enum/objek status), bukan `null` telanjang. Efek yang sudah terlihat: sweep `SendInvoicePdfAutomatically` sempat salah-artikan `null` sebagai "template nonaktif" lalu `break` (diperbaiki di T1 dengan skip opt-out SEBELUM `buildAndQueue`); `SendWhatsappDueReminders:82-83` & `SendWhatsappSuspendedReminders:61-62` tetap `$sent++` walau pesan TIDAK terkirim (over-count kosmetik, bukan break). | **Closed 2026-11-26 (penutupan v0.28.6)** — **T1 (`v0.28.1`) Done 2026-11-21** (kolom `customers.auto_notify_opt_out` default false + log append-only `customer_notification_opt_out_logs` [model menolak update/delete], guard opt-out di `WhatsappGatewayService::buildAndQueue()` jalur `context===null` di atas saklar tenant, skip opt-out di sweep sebelum `buildAndQueue`, toggle+alasan wajib di Detail Pelanggan, banner di modal kirim manual; merged `develop`→`main`, tag `v0.28.1`). **T2 (`v0.28.2`) Done 2026-11-23** — `CustomerAutoSendGate` (`App\Services\Whatsapp\CustomerAutoSendGate`) pengatur kirim OTOMATIS pelanggan bersama, dipanggil dari titik tunggal `WhatsappGatewayService::buildAndQueue()` (jalur `context===null`). Mengembalikan HASIL beralasan enum `App\Enums\CustomerAutoSendResult` (Queued / SkippedAutoNotifyOff / SkippedOptOut / SkippedTemplateInactive / SkippedTestMode / Simulated / Deferred / OutsideWindow / SessionDown / BreakerOpen / CapReached) — bukan `null` telanjang (menutup ambiguitas yang diflag T1). Urutan cek: opt-out → saklar tenant → template → Mode Uji → sesi WA Connected → jendela jam → plafon → pemutus. **Mode Uji = SIMULASI** (`Simulated`, dicatat "akan dikirim", nol pesan/job) untuk `invoice_due_reminder` / `customer_suspended_reminder` / `customer_registered`, dan **BERHENTI TOTAL** (`SkippedTestMode`) untuk sweep `invoice_issued`. Plafon **GABUNGAN 80/hari per tenant** (semua jalur otomatis berbagi satu hitungan). Jendela **08:00–20:00 per tenant**. Pemutus **N=10 kegagalan beruntun** kirim otomatis pelanggan + auto-lanjut saat kirim berikutnya sukses + command manual `whatsapp:auto-send-resume {tenant}`. Penundaan `customer_registered` (tabel `customer_auto_send_deferrals`) + command `whatsapp:process-deferred-registered` (scheduled `everyMinute`, evaluasi ulang gerbang penuh). Jejak `customer_auto_send_decisions` + prune `whatsapp:prune-auto-send-decisions` (scheduled `dailyAt 03:40`, >30 hari); merged `develop`→`main`, tag `v0.28.2`. **Catatan T3:** `Simulated` / `SkippedOptOut` dicatat per RUN pengingat (≈2 baris/hari per pelanggan opt-out karena H-5 & H-0) → pertimbangkan pre-skip opt-out di command pengingat SEBELUM gerbang. **T3 (`v0.28.3`) Done 2026-11-23, TERVERIFIKASI HP Agung 2026-11-24** — orkestrator `whatsapp:auto-send-dispatch` (everyMinute, withoutOverlapping) MENGGANTIKAN 4 jalur terjadwal lama: kumpulkan kandidat semua jalur → urutkan prioritas K13 (H-0 → H-x lead-day → suspend 100 → invoice terbit 200 → registrasi 300) → lewatkan satu per satu ke gerbang (`buildAndQueueGated`); jadwal hari pengingat `due_reminder_days` (default [5,0]); pre-skip opt-out di kolektor; registrasi lewat `customer_auto_send_deferrals` (kirim/tunggu/expired 48 jam); reaksi hasil tick-stop (Cap/Window/Session/Breaker); dedup baris keputusan per-kandidat per hari; cek template sebelum Mode Uji; merged `develop`→`main`, tag `v0.28.3`. **Pembersihan data uji v0.28.3 (2026-11-25, satu transaksi, pg_dump dulu):** pelanggan 590–595 + subscription 1610–1612 + invoice 1322–1324 + timeline + opt-out log 593 + 2 deferral + 18 baris keputusan (5 TEST + 13 pelanggan NYATA Simulated); saklar & template tenant 1 kembali baseline; `whatsapp_message_logs` tetap 448. **T4-batch (`v0.28.4` SEBAR-BATCH) Done 2026-11-25, TERVERIFIKASI live 2026-11-25** — jeda batch HANYA untuk 4 jalur otomatis pelanggan, pakai kolom `whatsapp_gateway_settings.rate_limit_batch_*` yang ada (K14): `->delay()` saat dispatch dari orkestrator (tabel kursor `customer_auto_send_cursors` per tenant+sesi, bertahan lintas tick, slot lewat akhir jendela tidak di-queue — D1/D2/D3); recheck D4 di `SendWhatsappMessageJob` sebelum kirim (syarat berubah → status BARU `WhatsappMessageStatus::Cancelled`, tak kirim, tak naikkan pemutus, satu baris keputusan); log Cancelled dikecualikan plafon+dedup via `WhatsappMessageLog::scopeEffective()` + index unik parsial invoice_issued diperbarui agar re-collectable (D5); pembersih A3 log `queued` basi (setelah jendela+15 mnt / hari sebelumnya → Cancelled); command uji berpagar `whatsapp:auto-send-batch-test` (TEST-only + nomor uji). **Uji live 2026-11-25 (pelanggan TEST T4, 5 invoice, batch 3, nomor uji `6287884374939`):** 5 job antre ke satu nomor uji dengan offset `available_at` Redis +0/+10/+20 detik (batch 1, langkah intra = `rate_limit_delay_max`) lalu +80/+90 detik (batch 2, jeda antar-batch ~1 mnt sesuai `pause_*`); saklar `customer_auto_notify_enabled` dikembalikan OFF sebelum job jatuh tempo → **recheck D4 membatalkan ke-5 job** (status `Cancelled`, alasan `dibatalkan saat recheck: skipped_auto_notify_off`, 0 terkirim, pemutus tidak naik). **Metode uji:** izin `docker compose stop`/`pause boss-whatsapp-worker` ditolak klasifikasi destruktif → kursor `(tenant 1, direct)` di-prime ke `now()+60 dtk` agar SEMUA job (termasuk msg #1) ter-delay sampai blok `finally` memulihkan saklar; offset RELATIF +0/+10/+20/+80/+90 tetap membuktikan spasi batch (delay absolut msg #1 = 46 dtk, bukan ~0 — penyimpangan sadar dari kriteria b literal, dicatat). Data uji (TEST T4 + 5 invoice/subscription/line-item/timeline + log + kursor prime) dibersihkan dalam satu transaksi (pg_dump dulu); `whatsapp_message_logs` kembali 448, cursors/decisions/deferrals 0, saklar baseline. Merged `develop`→`main`, tag anotasi `v0.28.4`. **T4 (`v0.28.5` UI tab "Kirim Otomatis") Done 2026-11-26, TERVERIFIKASI UI Agung 2026-11-26** — tab baru "Kirim Otomatis" di `/whatsapp-gateway` (WhatsappGatewayIndex, admin-only, per tenant, di sebelah "Overview Sesi") memindahkan kartu kirim-otomatis pelanggan dari `/settings/work-order-dispatch` (halaman lama tetap untuk timing WO/ZTP/grup + info-line menautkan ke lokasi baru). Isi: (a) saklar Notifikasi Otomatis + Mode Uji + nomor uji + Kirim Invoice Otomatis (+ mulai dari tanggal); (b) jadwal hari pengingat H-0..H-7 (min 1, peringatan H-7); (c) plafon harian + jendela jam (awal<akhir) + ambang pemutus N; (d) status pemutus + tombol "Lanjutkan" (mesin sama `whatsapp:auto-send-resume`, tercatat pelaku); (e) jeda batch read-only + tautan tab Rate Limit; (f) indikator hari ini WIB (ter-antre/plafon, keputusan per result, deferral pending, slot kursor berikutnya, 20 keputusan terakhir). Modal konfirmasi untuk 3 aksi menambah-paparan (nyalakan Notif Otomatis, matikan Mode Uji, nyalakan Kirim Invoice); mematikan/menyalakan Mode Uji tanpa modal. Logika di `CustomerAutoSendSettingsService` (Livewire hanya memanggil service); jejak APPEND-ONLY per-field `customer_auto_send_setting_logs` (10 terakhir di tab). Akses sefamili halaman: lihat `whatsapp_gateway.view`, ubah `whatsapp_gateway.manage`. Perilaku gerbang/orkestrator/batch TIDAK berubah. Merged `develop`→`main`, tag anotasi `v0.28.5`. **T4-penutupan (`v0.28.6`) — PENUTUPAN CLUSTER** — keempat command lama (`whatsapp:send-due-reminders`, `whatsapp:send-suspended-reminders`, `invoices:send-pdf-automatically`, `whatsapp:process-deferred-registered`) dijadikan PEMBUNGKUS TIPIS yang memanggil `CustomerAutoSendOrchestrator::runPath($path, $dryRun)` → gerbang yang sama; seluruh query/dedup/`isScheduledNow`/limit duplikat di command DIHAPUS (kini di orkestrator + gerbang). `runPath` + parameter `$dryRun` ADITIF (default jaga perilaku; titik terjadwal tunggal `whatsapp:auto-send-dispatch` everyMinute TIDAK berubah; `routes/console.php` TIDAK berubah). `--dry-run` dipertahankan/diseragamkan (preview hitung kandidat tanpa mutasi/kirim); opsi `--limit` lama ProcessDeferred dibuang (kini dibatasi plafon gabungan di gerbang). **Cluster v0.28.0 (Gerbang Kirim Otomatis Pelanggan) CLOSED 2026-11-26.** Ringkasan v0.28.1–v0.28.6: T1 opt-out per-pelanggan + log append-only; T2 `CustomerAutoSendGate` (hasil beralasan enum, plafon gabungan/jendela/pemutus/Mode Uji/deferral); T3 orkestrator titik-terjadwal-tunggal (prioritas K13, jadwal hari pengingat, registrasi via deferral); T4-batch sebar-batch (kursor + recheck D4 status Cancelled + scopeEffective); UI tab "Kirim Otomatis" (v0.28.5); penutupan v0.28.6 (unifikasi command + regresi penuh). Regresi penuh + arsitektur + urutan go-live: CLAUDE.md "v0.28.0 Cluster Closure". |
| v0.29.0 | Network | Perawatan GenieACS (task/fault + retensi) | Cluster perawatan menindaklanjuti **audit read-only 2026-12-19**: koleksi `tasks` GenieACS menumpuk ±173k getParameterValues `DeviceInfo.SerialNumber` basi (99,6% pada ~55 modem offline >24 jam, >7 hari semua) — pertumbuhan BERSIH sudah berhenti ~4 Des (net-nol v0.10.2 efektif), tetapi churn NBI ±30k POST + ±14k DELETE /tasks per hari dari probe ke modem offline, plus ±9k fault `too_many_cycles` dari preset `default` fleet-wide (`precondition:"true"`) yang tak konvergen di device CT-COM/GPON pohon-besar. **Memindahkan backlog "pembersihan task GenieACS + faults + retensi" ke cluster ini** (sebelumnya tersebar di backlog Outage v0.10.x + v0.27.3). Decision-gate scope per sub-versi (BOSS-003). Mongo healthcheck DIKONFIRMASI SEHAT (image `mongo:8.0`, mongosh ping) — catatan lama "unhealthy" stale, bukan cakupan. Preset `boss-auto-wan` DIKONFIRMASI ter-scope 1 SN uji (bukan fleet-wide) — bukan cakupan. | **CLOSED 2026-12-23** (tag terakhir `v0.29.3`). **`v0.29.1` (Tambal probe + pembersihan & retensi task) — Done 2026-12-20** (merged `develop`→`main`, tag `v0.29.1`; verifikasi akhir: prune terjadwal 02:30 WIB berjalan, task 175.807→±55 stabil, fault `task_*` 8.962→0, net-nol refreshObject terkonfirmasi tak ada jalur bocor). Rincian: (a) **skip offline lama** — config `genieacs.probe_skip_offline_days` (default 7, env `GENIEACS_PROBE_SKIP_OFFLINE_DAYS` di app/.env, 0=kill-switch) via `GenieAcsProbeGate`: `sendProbe` (cpe:sync-device-status), `connectionRequestProbe` (jalur outage evaluate+vlan9-sweep), dan refreshObject riwayat sinyal TIDAK mengirim task ke modem `_lastInform` > ambang — modem hidup lagi Inform sendiri → otomatis diprobe lagi; **klasifikasi outage TIDAK berubah** (device dilewati = up=false = persis CR gagal, dibuktikan test paritas); aksi manual Detail CPE TIDAK dibatasi. (b) **dedupe** kunci Redis per-device per-jenis (TTL `genieacs.probe_dedupe_ttl` default 90 dtk) DIBAGI sync-device-status ↔ probe outage (tak dobel di menit sama, tanpa GET /tasks tambahan). (c) **net-nol refreshObject** (hapus task bila ≠200, sama pola connection_request). (d) command `genieacs:prune-tasks --older-than-days=7 --dry-run|--execute` (default dry-run) lewat **NBI** (GET/DELETE /tasks + hapus fault `task_*` pasangan/yatim, fault channel non-task TIDAK disentuh), throttle ±50/dtk, idempoten; dijadwalkan harian 02:30 WIB (withoutOverlapping, onOneServer). Test terfokus hijau (20) + regresi; Pint hijau. **`v0.29.2` (Perbaikan preset default konvergen + retensi fault non-task) — Done 2026-12-21** (merged `develop`→`main`, tag anotasi `v0.29.2`, cabang topik `v0.29.2-genieacs-preset-default`; Agung uji UI OK; fault akhir boss-hosts 71 terisolasi/boss-optical 1/boss-pppoe 1, default/boss-auto-wan/task_* = 0, Outage 306 vs 309). Bundel satu-channel `default` dipecah 4 channel/preset `boss-*` (discovery `{path:daily}` / hosts `{path:hourly}` / optical / pppoe) — **terisolasi** (fault 1 channel tak blok lainnya), dikelola via NBI REST; precondition fleet-wide `true`, preset `default` dinonaktifkan never-match (disimpan, mudah rollback), `boss-auto-wan`/`default-wan` tak disentuh. **Opsi A (keputusan Agung Fase 1b):** MAX_COMMIT 128→256 diuji & GAGAL untuk boss-hosts (fault `too_many_rpcs` = batas JUMLAH RPC/sesi, BUKAN diatur `MAX_COMMIT_ITERATIONS`) → kembali **128**, terima fault boss-hosts **terisolasi** di device ber-host-banyak (~60-70 device H3-2S/F663/M63X; RX/PPPoE/SSID/MAC tetap segar via isolasi). AssociatedDevice dihapus permanen dari boss-hosts. 2 ZTE unbound uji (F663NV3a `ZICG297B8C3E` + M63X `ZICG2966A794`) konvergen PENUH. **Retensi fault non-task ON** (`GENIEACS_FAULT_RETENTION_ENABLED`=true di app/.env, ambang 14 hari, prune 02:30 via NBI; dry-run: 0 fault non-task >14 hari saat ini). Observasi fleet 60 mnt **LULUS tanpa STOP** (boss-optical/pppoe 0 lalu ≤3 ≪ ambang 20; Outage online 305-311 vs 309 ≪5% drop; vlan9-sweep/sync-device-status DONE; 0 error produksi; cwmp CPU 8-48%/MEM ≈baseline; 5 sampel RX/PPPoE segar). Full suite 3154 hijau. Rollback siap (`/opt/boss-backups/genieacs-v0.29.2-20261220T211647/rollback.sh`). **`v0.29.3` (Bot Menu WA Pelanggan + Ganti WiFi Mandiri) — Done 2026-12-23** (merged `develop`→`main`, tag anotasi `v0.29.3`; cabang topik `v0.29.3-bot-wa-wifi`). Bot WhatsApp pelanggan (menu + 4 aksi mandiri: konfirmasi bayar+foto, ganti nama WiFi, ganti password, lampu merah/tiket, keluhan→CS) + nomor keluarga + Pengaturan Bot. 4 tabel aditif (`customer_family_numbers`/`whatsapp_bot_sessions`/`whatsapp_bot_settings`/`cpe_wifi_manual_requests`), 24 template bot. **Perbaikan hasil uji live Agung**: `CpeActionService::changeWifi` gerbang kesegaran `_lastInform` ≤15 mnt (BUKAN CR — fleet CMDC/CT-COM selalu 202) + task 202 menunggang Inform berikutnya + baca-balik SSID/konfirmasi task password; batas harian hitung hanya sukses + teks `{jenis}`/`{batas}`; petunjuk pilihan bernomor; `{perusahaan}`=legal_name; tiket menu 4 tak nama-dobel; handoff kegagalan ke grup teknisi (password terenkripsi di `cpe_wifi_manual_requests`, panel Detail CPE izin `cpe_devices.manage`, retensi 7 hari). Insiden cache worktree 12:28 + perbaikan `wt.sh`. **DITUTUP TANPA uji ulang live** (sesi WA "direct" logout 403 15:33, masa tinjauan WhatsApp — keputusan Agung); **8 utang uji live dicatat** (CHANGELOG), patch v0.29.5 bila bermasalah. Data uji dipertahankan: `CpeDevice` 462 (`CMDCA21C01E7`)→id=34. **`v0.29.4` (Regresi penuh + tutup cluster) — digabung ke penutupan v0.29.3** (tak dibuat sub-versi terpisah; regresi penuh dijalankan saat penutupan). **Cluster `v0.29.0` CLOSED 2026-12-23** (pola penutupan v0.13.7/v0.27.3: docs + regresi + merge; tag terakhir cluster = `v0.29.3`). **Potret akhir cluster:** tasks GenieACS **2** (nol backlog; `countTasks([])` cURL52 = quirk NBI, query `{}`→2), fault per channel **boss-hosts 13 terisolasi** (≪ baseline v0.29.2 ±71) / boss-optical 0 / boss-pppoe 0 / default 0 / boss-auto-wan 0 / task_* 0, Outage online **307** (vs baseline 309, ≪5%), df `/var` 42% (43G bebas), nol `local.ERROR` produksi pasca-rilis. Backlog turunan: **patch v0.10.10** (pesan grup gangguan: pesan DETAIL untuk 1 pelanggan = nama+alamat pasang+ODP+modem+mulai+status+link Maps; massal = maks 5 nama "+N lainnya"+link BOSS; TANPA nomor HP; polling me-reply pesan detail; template editable), **Connected Clients on-demand** untuk modem ramai host (ganti rediscovery `boss-hosts` fleet-wide yang re-fault `too_many_rpcs` → refreshObject `Hosts.Host` sekali saat admin buka Detail CPE). |
| v0.30.0 | Operasional | UI Operasional Pengganti MixRadius | Kesetaraan UI operasional harian dengan MixRadius. Sub-versi: **v0.30.1** Daftar Pelanggan lengkap (kolom Paket/Owner Data/Diperpanjang, filter Owner Data, urut kolom, kartu HP, Export CSV); **v0.30.2** Harga + tanggal tagih per pelanggan (override `subscriptions.monthly_amount`/`billing_cycle_day` lewat UI, beres paket Rp0→invoice Rp0, index `invoices(customer_id)`); **v0.30.3** PPPoE: username tersimpan + reset password + log audit + putus sesi (CoA); **v0.30.4** Port LAN CPE + polish form publik teknisi; **v0.30.5** Regresi penuh + tutup cluster. Menyerap 3 butir backlog tumpang-tindih (Daftar Pelanggan, CPE per-port, Form registrasi PPPoE/override — lihat section di bawah). | **In Progress** — **v0.30.1 Selesai** (merged `develop`→`main`, tag `v0.30.1`, 2026-12-23): Service `CustomerListQueryService` (satu sumber query daftar + export), kolom Paket/Owner Data/Diperpanjang (=`paid_at` invoice lunas terakhir), filter Owner Data, urut kolom (whitelist, nulls-last portabel, tie-break id), tampilan HP kartu + "Urutkan", Export CSV (izin `customers.export` admin-tier, streaming no-N+1, BOM+titik koma, netralkan formula, tanpa NIK/kredensial). |

## ⚠️ HOTFIX SEMENTARA — UnrecognizedMessageFallback DIMATIKAN (2026-09-16, cek sebelum mulai v0.13.4)

**⚠️ 2026-09-16: UnrecognizedMessageFallback auto-reply DIMATIKAN SEMENTARA (lewat config
`services.whatsapp_gateway.unrecognized_fallback_enabled`, env `WHATSAPP_UNRECOGNIZED_FALLBACK_ENABLED=false`
di root `.env` server ini) untuk keperluan pairing ulang sesi WA "direct". CEK & PUTUSKAN ulang status ini
(nyalakan lagi atau tetap mati) sebelum mulai coding v0.13.4.**

**Update 2026-09-17**: kode toggle ini sudah **merge ke `main`** sebagai bagian closure cluster v0.26.0
(di-cherry-pick dari branch `hotfix/disable-unrecognized-fallback` ke `v0.26.4-wa-group-dispatch`, lalu
ikut merge `--no-ff` di titik yang sama dengan v0.26.4, commit `766aeb0`, tag `v0.26.0`) — bukan lagi
tinggal di branch terpisah. **Toggle di server ini TETAP `false`/mati pasca-closure** — closure cluster
v0.26.0 TIDAK menyalakannya kembali secara otomatis, itu keputusan terpisah Agung, kapan pun siap pairing
produksi sesi "direct" beneran (mekanisme PERSIS untuk menyalakan lagi, TIDAK berubah, ada di bawah).

**Kenapa ada toggle ini** — `App\Services\Whatsapp\WhatsappIncomingMessageService::
routeToConversationOrFallback()` (v0.13.3, lihat baris `v0.13.0` di tabel atas) mem-balas OTOMATIS SIAPA
PUN yang kirim pesan ke sesi WA "direct" tanpa match state percakapan aktif (v0.13.2) atau teknisi
terautorisasi (v0.13.3) — `WhatsappEventType::UnrecognizedMessageFallback`, dipicu SINKRON dari
`recordFromWebhook()` (handler `POST /api/v1/whatsapp/webhook/incoming-message`, jalan inline di request
HTTP dari `whatsapp-gateway`, BUKAN via queue). Ini mengganggu proses pairing ulang (Agung perlu re-scan QR
sesi "direct" setelah sengaja logout — setiap pesan test/percobaan pairing otomatis dibalas auto-reply,
mengacaukan proses). Fitur ini SENGAJA TIDAK DIHAPUS (masih dipakai untuk fallback generik pesan tak
dikenal ke pelanggan biasa) — cuma dimatikan SEMENTARA lewat toggle, feature-nya sendiri utuh.

**Mekanisme PERSIS untuk menyalakan lagi**:
1. Set `WHATSAPP_UNRECOGNIZED_FALLBACK_ENABLED=false` → `true` (atau hapus baris-nya — default value di
   `config/services.php` adalah `true`) di root **`.env`** server ini (`/opt/boss-app/.env` — BUKAN
   `.env.example`, BUKAN `app/.env`).
2. **Recreate** (bukan restart) container `boss-app`:
   `docker compose up -d boss-app` — env var baru tidak terbaca kalau cuma `docker compose restart
   boss-app` (gotcha env-var-container yang sudah berulang kali dicatat di CLAUDE.md). Tidak perlu
   recreate container lain — handler ini jalan sinkron di dalam request `boss-app` sendiri, bukan lewat
   queue worker.
3. Default value kalau env var tidak di-set sama sekali = `true` (perilaku sebelum hotfix ini, fallback
   auto-reply AKTIF) — jadi kalau ragu, cukup HAPUS baris `WHATSAPP_UNRECOGNIZED_FALLBACK_ENABLED` dari
   `.env` + recreate `boss-app`.
4. Kode toggle-nya ada di `App\Services\Whatsapp\WhatsappIncomingMessageService::
   routeToConversationOrFallback()` (guard `config('services.whatsapp_gateway.unrecognized_fallback_enabled')`,
   early-return + log kalau `false`) dan deklarasi config-nya di `config/services.php` (key
   `whatsapp_gateway.unrecognized_fallback_enabled`).

**Status**: sudah di `main` (lihat "Update 2026-09-17" di atas) — bukan lagi menunggu merge/tag terpisah.
Scoped test `WhatsappIncomingMessageWebhookTest` (19/19 hijau, termasuk kasus fallback generik tetap lolos
karena default config `true`) + Pint bersih, dikonfirmasi ulang sebelum closure cluster v0.26.0. Branch
asli `hotfix/disable-unrecognized-fallback` dipertahankan di repo (kebiasaan proyek, tidak dihapus) tapi
riwayatnya sudah sepenuhnya masuk `main` lewat cherry-pick + merge — jangan bingung kalau branch itu masih
terlihat ada, itu bukan berarti belum closed.

## Perbaikan Pasca-Rilis v0.13.1

**BUKAN sub-versi/tag baru** — koreksi bug atas fitur yang sudah di-tag `v0.13.1` (listener pesan masuk
WhatsApp), bukan fitur baru. Detail lengkap ada di histori commit (`fix(whatsapp): bug LID...`,
`fix(whatsapp): cegah 1 nomor WA...`, `feat(whatsapp): tombol Logout...`) — ringkasan singkat di sini.

- **Bug LID** — `sender_phone` di `whatsapp_incoming_messages` kadang tersimpan sebagai raw WhatsApp LID
  (Linked ID) mentah, bukan nomor telepon asli. Fix: deteksi via `Sender.Server` (bukan `AddressingMode`,
  dikonfirmasi field itu kadang kosong), urutan fallback (SenderAlt dari event → lookup LIDStore lokal →
  kolom `is_lid` + placeholder "Nomor tidak tersedia" di UI kalau semua gagal), plus retroactive backfill
  (begitu PN sebuah kontak LID ketahuan, semua baris lama kontak yang sama ikut diperbarui).
- **Bug `ResellerContext` tidak persist antar request Livewire** (render+tab visibility, dan 4 action
  methods) — **catatan**: ini genuinely ditemukan+diperbaiki SEBELUM tag `v0.13.1` dibuat, sebagai bagian
  closure v0.13.1 itu sendiri (bukan pasca-rilis sesungguhnya) — disebut di sini murni untuk kelengkapan
  ringkasan, bukan patch terpisah.
- **Bug cegah-dobel-session** — migration `status_reason` sempat pending sementara kode sudah menulis ke
  kolom itu → setiap UPDATE status Connected/RejectedDuplicate gagal diam-diam (SQL error tertangkap
  try/catch generik, tetap balas 200 ke gateway) → status BOSS App nyangkut di "Menunggu Scan QR" walau WA
  sudah connect di HP. Migration sudah dijalankan, root cause tertutup. Fitur cegah-dobel-session sendiri
  (1 nomor WA = 1 session, reject + logout paksa + notifikasi WA) baru dibangun di patch ini.
- **Tombol Logout di tab Konfigurasi reseller** — sebelumnya cuma ada di tab admin (Overview), reseller
  tidak punya cara logout sesinya sendiri dari UI. Method `logout()` sudah scope-exact, murni menambah
  tombol yang sama ke tab reseller.
- **Redesign trigger overlay reload QR (2026-09-21)** — panel QR (`/whatsapp-gateway`) sempat dibangun
  dengan overlay reload manual berbasis TEBAKAN WAKTU (counter `wire:poll` 3 detik × 5 kali, dihapus total
  di patch ini) — diganti sinyal GENUINE dari whatsmeow: `whatsapp-gateway/internal/session/manager.go`'s
  `drainQRChannel()` sekarang menangani event `"timeout"` NON-PERTAMA (QR channel benar-benar habis
  setelah kode sempat tampil, whatsmeow sendiri sudah memanggil `client.Disconnect()` di titik itu — baca
  langsung `go.mau.fi/whatsmeow qrchan.go`, bukan asumsi) dengan mengirim webhook `qr_expired: true` ke
  Laravel (kolom baru `whatsapp_sessions.qr_expired_at`, `status` TETAP `qr_pending` — TIDAK direuse jadi
  `disconnected`, string itu sudah dipakai skenario transient-reconnect yang beda semantik total). Overlay
  di blade sekarang murni dari `qr_expired_at !== null`; `wire:poll.3s` disederhanakan kembali ke bentuk
  polos, aktif hanya selama `status === 'qr_pending'`. **Diukur empiris terhadap sesi test terpisah (bukan
  sesi produksi)**: total durasi genuinely timeout **160 detik** (60s untuk kode QR pertama — server
  WhatsApp mengirim tepat 6 kode per siklus untuk akun ini, whatsmeow beri 60s khusus saat 6 kode tersisa
  — lalu 5×20s untuk kode berikutnya), webhook `qr_expired_at` tercatat di DB pada detik yang PERSIS SAMA
  dengan log Go. Sebelumnya, sesi qr_pending yang genuinely habis nyangkut basi tanpa sinyal apa pun ke
  Laravel (root cause insiden sesi WA Agung sempat stuck ~9 menit, 2026-09-20).

## ✅ Cluster Commission v0.9.x (v0.9.0–v0.9.13) — TUNTAS PENUH

Seluruh scope Commission selesai + merged + tagged: v0.9.1 (rename Agent→Referrer), v0.9.2 (CRUD
Referrer + Portal + RBAC two-tier), v0.9.3 (Commission Rate Settings), v0.9.4 (skema komisi per
pelanggan), v0.9.5 (auto-maturity per invoice lunas — **Eligibility**), v0.9.6 (Fitur Titip + OTP),
v0.9.7 (Login Terpadu), v0.9.8 (Perpanjang di Daftar Pelanggan + Fee Komisi + Multi-Bulan), v0.9.9
(WhatsApp Gateway Reliability), v0.9.10 (migrasi whatsmeow), v0.9.11 (**Payment** — payout Titip instan
+ batch bulanan per jendela rate), v0.9.12 (Perpanjang → Invoice ASLI + cetak), **v0.9.13 (Approval +
Clawback — menutup slot scope "v0.9.0")**. Tidak ada lagi sisa scope Commission di roadmap.

## Item Maintenance Window Terjadwal (bukan versi sprint — infra, butuh jendela downtime)

- **MW-1 — `boss-network` IPAM: tambah `ip-range` (atau pin semua container).** AKAR MASALAH insiden
  WireGuard node IP collision (2026-08-31 asli, berulang 2026-09-02). `boss-network` cuma punya `subnet`,
  tanpa `ip-range` → pool dinamis Docker meliputi seluruh `/24` termasuk `.4`/`.5`/`.11` yang di-pin
  manual untuk `wireguard-node2/3`/`wireguard` (node1). Container tak-pin yang start duluan setelah reboot
  menyerobot IP node WireGuard → node gagal start (`Address already in use`, `Exited 137`). Mitigasi
  parsial **B1 sudah dilakukan** (pin `openvpn-node2`→`.221`, `genieacs-ui`→`.222` — 2 penyerobot
  tersering), tapi container tak-pin lain (`openvpn`, `openvpn-node3`, `docker-stats-proxy`, `mongo`,
  `l2tp`, `whatsapp-gateway`, `boss-*`, dst) secara struktural masih bisa menyerobot. **Perbaikan penuh
  (B2)**: tambah `ip-range: 172.28.0.32/27` ke IPAM `boss-network` (pool dinamis mulai `.32`, `.2`-`.31`
  reservasi IP manual) ATAU pin `ipv4_address` untuk SEMUA container. Keduanya butuh recreate
  `boss-network` = putus sementara SEMUA container termasuk `wireguard` node yang membawa tunnel live →
  **wajib jendela maintenance terjadwal, tidak boleh sambil tunnel produksi aktif.** Detail lengkap:
  CLAUDE.md bagian "WireGuard Node IP Collision After Host Reboot".

Kita tidak loncat versi dalam satu cluster. Setiap versi selesai penuh
(lihat Definition of Done di RULES.md) sebelum lanjut ke versi berikutnya.
Urutan antar-cluster mengikuti dependency teknis: reseller sebelum
billing/tax (hindari retrofit), tax sebelum invoicing, invoicing sebelum
payment gateway, FreeRADIUS sebelum mobile app & usage graph.

**Amendment saat v0.6.1 dimulai (dikonfirmasi Agung)**: `v0.6.0` FreeRADIUS
(satu versi) dipecah jadi 5 sub-versi `v0.6.1`-`v0.6.5` karena scope-nya
besar — mereplikasi pola VPN+RADIUS dari referensi kompetitor MixRadius V3.2.
Ini membuat slot `v0.6.1` yang sebelumnya dipakai "Mobile Self-Service
Portal" bentrok; Mobile Self-Service Portal **digeser ke `v0.11.0`** (akhir
backlog, setelah cluster Network selesai penuh) — bukan disisipkan di
tengah lagi. Nomor `v0.7.0`-`v0.10.0` (GenieACS/LibreNMS/Commission/Outage)
tidak berubah.

**Amendment saat penutupan sesi v0.7.x (dikonfirmasi Agung)**: PPPoE
provisioning (`radcheck`) + API/otorisasi resmi teknisi-bot — dua kebutuhan
yang ditemukan lewat verifikasi v0.7.5 (lihat catatan di baris v0.7.5 dan
CHANGELOG.md) — sengaja TIDAK dinomori `v0.7.7` meski domain-nya masih
"Network", karena isinya (`radcheck`/`radius_db`) sebenarnya domain
FreeRADIUS (cluster `v0.6.x`), bukan GenieACS/TR-069 (`v0.7.x`) — mencampur
keduanya bakal melanggar pemisahan domain yang sudah sengaja dijaga sejak
awal cluster `v0.6.x`/`v0.7.x` dipecah. Juga TIDAK menyisip di
`v0.8.0`-`v0.10.0` karena rentang itu sudah dikunci tertulis ("tidak
berubah", lihat paragraf di atas) untuk LibreNMS/Commission/Outage. Diberi
nomor baru **`v0.12.0`** (setelah `v0.11.0` Mobile Self-Service Portal) —
sama pola dengan amandemen Mobile Portal di atas: cluster baru selalu
ditambah di akhir daftar backlog, tidak pernah menyisip ke tengah nomor
yang sudah dikunci.

**Amendment 2026-08-28 (cek slot roadmap, dikonfirmasi lewat pencarian
menyeluruh di seluruh file ini, bukan cuma grep frasa persis)**: dua hal
dicatat sekaligus di sini.
1. **"Core Network Infrastructure Management"** (inventaris topologi fiber
   OTB→Closure→ODC→ODP, GPS+foto per node, port-mapping splice/splitter,
   fault correlation, sales-facing capacity view port ODP kosong/penuh) —
   dikonfirmasi **TIDAK PERNAH tercatat di roadmap ini sama sekali**, bukan
   di tabel manapun ataupun di teks bebas manapun di file ini. Referensi
   "ODP" yang ADA di file ini (`v0.5.0` Installation — `Odp`/`OdpPort`/
   `OdpLocatorService`) adalah konsep yang jauh lebih sederhana (ODP
   locator untuk penugasan port terdekat-tersedia saat instalasi
   pelanggan) — bukan hierarki inventaris topologi fiber penuh yang
   dimaksud di atas. Kalau fitur ini benar pernah dibahas, pembahasan itu
   ada di sesi/percakapan lain yang tidak pernah dituliskan ke roadmap ini
   — perlu di-scope dan dinomori dari nol kalau/ketika mau benar-benar
   dikerjakan, jangan diasumsikan sudah pernah direncanakan.
2. **`v0.15.0` dipakai untuk reservasi slot "Management Ticketing"** — slot
   kosong pertama yang genuinely tersedia setelah cluster `v0.14.x`
   (`v0.14.1`-`v0.14.7`, rentang terkunci untuk "Profil Paket", lihat
   bagian di bawah). **`v0.9.3` (Commission Rate Settings) + `v0.9.4`
   (Skema Komisi per Pelanggan) SUDAH SELESAI & di-tag `v0.9.4`** — lihat
   baris tabel. Rentang `v0.15.0`-`v0.20.0` dikonfirmasi genuinely kosong
   total (nol referensi di seluruh file) sebelum amandemen ini.
3. **`v0.18.0`/`v0.19.0` didaftarkan (2026-09-02)** untuk 2 slot kosong
   berikutnya setelah `v0.17.0` — `v0.18.0` "Accounting & Financial
   Reporting" dan `v0.19.0` "Feature Toggle / Module Management" (lihat
   baris tabel masing-masing). Keduanya murni reservasi nomor+nama, scope
   detail belum ditentukan.
4. **`v0.20.0`/`v0.21.0` didaftarkan (2026-09-02)** untuk 2 slot kosong
   berikutnya — `v0.20.0` "Template Halaman Isolir (Captive Page
   Non-Aktif)" dan `v0.21.0` "Template Voucher Cetak (Token/Hotspot)"
   (lihat baris tabel masing-masing). Keduanya murni reservasi nomor+nama,
   scope detail belum ditentukan — masing-masing punya decision-gate
   terpisah.
5. **`v0.22.0` "Manajemen User (Staff + Referral Terpadu)" (2026-09-02)** —
   awalnya didaftarkan di branch `manajemen-user` (dari `main`), TAPI branch
   itu ditinggalkan (stale, nol kode genuinely dibangun) — dikerjakan ulang
   dari `main` di branch `v0.22.1-staff-crud`. Baris tabelnya baru
   ditambahkan saat v0.22.1 ditutup (2026-09-15), lihat baris tabel sendiri.
6. **`v0.23.0` "OMCI Integration untuk Zero-Touch ONT Provisioning"
   (2026-09-04)** — lihat baris tabel. Reservasi nomor+nama, decision-gate
   terpisah (vendor OLT prioritas, DHCP Option 43 vs OMCI penuh).
   `v0.24.0` genuinely kosong.
7. **`v0.26.0` "WO Auto-Dispatch Scheduling + Notifikasi (Prasyarat v0.13.4)"
   (2026-09-15)** — dicek dulu sebelum menulis: `v0.24.0` (Redundansi
   WireGuard Node) dan `v0.25.0` (Arsitektur Multi-Tenant SaaS) sudah
   punya baris tabel sendiri (ditambahkan setelah log item 6 di atas
   ditulis, tanpa log-nya sendiri diupdate — bukan sesuatu yang perlu
   diperbaiki di sini, cuma dicatat). `v0.26.0` adalah slot kosong
   pertama yang genuinely tersedia setelah itu (dikonfirmasi lewat cek
   seluruh file, bukan diasumsikan). **BEDA dari reservasi nomor+nama
   murni lainnya di atas** — slot ini punya scope AWAL yang sudah
   konkret (lihat baris tabel) hasil investigasi read-only 2026-09-15,
   bukan sekadar nama placeholder kosong, karena posisinya sebagai
   prasyarat blocking `v0.13.4`.

**Keputusan arsitektur terkunci untuk seluruh cluster `v0.6.x`** (jangan
dinegosiasi ulang tanpa konfirmasi eksplisit baru, BOSS-003):
- VPN multi-protokol: OpenVPN, WireGuard, L2TP/IPsec. SSTP di-skip (server
  open-source kurang matang).
- Topologi VPN pool-ready dari awal (schema `vpn_servers` di v0.6.4 sudah
  mengakomodasi banyak node + health-check + failover), tapi implementasi
  aktual cuma 1 node untuk sekarang (server dev = calon server produksi
  in-place, tidak ada VPS terpisah saat ini). Model hub-and-spoke: VPN node
  adalah concentrator/relay, FreeRADIUS selalu diakses di satu IP internal
  tetap dari sisi Mikrotik, apa pun node VPN yang dipakai.
- Port RADIUS unik per-NAS (bukan 1812/1813 shared standar, pola MixRadius).
  Konsekuensi: skema `nas` di v0.6.1 sudah menyertakan kolom
  `auth_port`/`acct_port`/`coa_port` sejak migration pertama walau dynamic
  virtual server + port allocator baru dibangun di v0.6.5 — supaya tidak
  retrofit.

**2 keputusan arsitektur diselesaikan bersama Agung saat v0.6.3 dimulai**
(sebelum migration/container ditulis, sesuai instruksi eksplisit):
- **Topologi container**: WireGuard dan L2TP/IPsec masing-masing container
  Docker terpisah dari `openvpn` (bukan satu container multi-protokol) —
  konsisten pola single-responsibility repo ini. Konsekuensi skema:
  `vpn_servers.protocol_support` (json array, v0.6.2) **diganti** kolom
  `protocol` (string/enum) polos — sekarang **satu baris per (host,
  protocol)**, bukan satu baris menaungi banyak protokol. Migration alter
  (bukan edit migration v0.6.2 yang sudah ter-tag) + backfill data
  otomatis.
- **Port RADIUS di Script Generator**: tab RADIUS Script SEMENTARA
  memakai port default FreeRADIUS (1812/1813), BUKAN `nas.auth_port`/
  `acct_port` (walau kolom itu sudah ada sejak v0.6.1) — karena FreeRADIUS
  baru benar-benar dengar di port unik per-NAS setelah dynamic virtual
  server (v0.6.5). Script yang digenerate v0.6.3 WAJIB digenerate ulang
  setelah v0.6.5 shipped.

**Known limitation ditutup sebagai v0.6.3, bukan dianggap gagal — L2TP/IPsec
tidak benar-benar bisa dipakai produksi saat ini**, ditemukan lewat sesi
verifikasi mendalam terhadap NAS Mikrotik produksi asli (`test-x86-bajastu`,
RouterOS 7.11) via `RouterOsApiGateway`, bukan simulasi. Kronologi singkat
(detail teknis lengkap + evidence di CHANGELOG.md "Amendment kelima" dan
CLAUDE.md): `NO-PROPOSAL-CHOSEN` yang awalnya dilaporkan **berhasil
diselesaikan tuntas** — root cause sebenarnya adalah `left=` di
`ipsec.conf` yang di-pin ke IP publik server, padahal Docker men-DNAT paket
masuk ke IP internal container sebelum sampai ke charon, sehingga `conn`
tidak pernah cocok apa pun proposal yang ditawarkan; diperbaiki dengan
`left=%any` dan dikonfirmasi via log `charon` sendiri (baru bisa dibaca
setelah `syslogd` ditambahkan ke container — sebelumnya log charon hilang
begitu saja, tidak ke mana pun): IKE_SA + CHILD_SA established dan stabil
1+ menit dengan DPD berhasil bolak-balik berkali-kali. **Tapi** lapisan
L2TP/PPP di atas IPsec yang sudah established itu tidak pernah benar-benar
terlindungi — capture paket di level host (`tcpdump` pada interface publik
server, bukan di dalam container) membuktikan RouterOS mengirim paket
kontrol L2TP (port 1701, `SCCRQ`) sebagai UDP polos, bukan terbungkus ESP,
bahkan setelah IPsec SA berhasil established — 0 paket ESP ditemukan di
seluruh capture, meski IKE Phase 1+2 sukses negosiasi. Root cause ini ada
di bagaimana mode sederhana RouterOS `l2tp-client use-ipsec=yes` menerapkan
(atau gagal menerapkan) Security Policy Database-nya sendiri secara
internal — bukan sesuatu yang bisa didiagnosis atau diperbaiki lebih lanjut
dari sisi server BOSS App; kemungkinan butuh dukungan resmi MikroTik atau
riset RouterOS yang lebih dalam. **Ditandai sebagai known limitation, scope
v0.6.3 tetap ditutup** — OpenVPN dan WireGuard sudah fully functional dan
terverifikasi nyata di router produksi yang sama (lihat CHANGELOG.md), jadi
sprint ini tidak diblokir oleh L2TP. Backlog: revisit L2TP/IPsec di sprint
Network mendatang kalau ada temuan baru atau dukungan MikroTik.

**Keputusan arsitektur v0.6.4 (dikonfirmasi bersama Agung sebelum
implementasi)**: pool **3 node VPN nyata** untuk OpenVPN dan WireGuard
(bukan cuma skema siap N>1 seperti rencana awal v0.6.2) — masing-masing
protokol 3 container terpisah, konsisten pola single-responsibility sejak
v0.6.3. L2TP TIDAK ikut pool (known limitation di atas belum selesai).
**Ketiga node per protokol berbagi trust domain yang sama** (satu PKI
untuk OpenVPN, satu server keypair + direktori peer untuk WireGuard) —
supaya auto-switch failover cukup ganti endpoint/port tanpa re-import
credential. Detail teknis lengkap (termasuk 3 bug nyata soal sintaks
RouterOS `/import` yang ditemukan & diperbaiki lewat deploy sungguhan ke
`test-x86-bajastu`, dan verifikasi failover end-to-end dengan mematikan
node secara paksa) ada di CHANGELOG.md "v0.6.4" dan CLAUDE.md.

**Catatan verifikasi tertunda untuk v0.6.4 (bukan bug, bukan sprint belum
selesai)**: implementasi dan fungsinya sudah terbukti nyata sepenuhnya
lewat API langsung ke `test-x86-bajastu` — load-distribution, health-check,
dan auto-switch failover semua dikonfirmasi bekerja end-to-end (termasuk
mematikan satu node secara paksa dan mengamati router pindah otomatis).
**Yang belum dicoba: jalur UI Livewire (Script Generator) untuk skenario
multi-node/failover ini belum pernah diverifikasi manual oleh Agung lewat
browser** — verifikasi sejauh ini seluruhnya lewat Claude Code
(`RouterOsApiGateway` + API langsung). Agung akan menyiapkan router
Mikrotik terpisah khusus untuk testing UI menyeluruh nanti.

**v0.6.5 (Dynamic Virtual Server & CoA) selesai — penutup cluster v0.6.0.**
Virtual server FreeRADIUS per-NAS, port allocator (sekarang diverifikasi
race-safe lewat 5 proses konkuren nyata terhadap Postgres produksi, bukan
cuma sekuensial), dan Script Generator RADIUS tab semuanya diverifikasi
nyata penuh — termasuk akar masalah sesungguhnya yang baru ketemu setelah
tag awal: `radiusd.conf`'s `require_message_authenticator = yes` (mitigasi
BlastRADIUS) diam-diam membuang setiap Access-Request dari RouterOS (yang
tidak pernah menyertakan atribut ini di PPP CHAP/MSCHAP), bukan sekadar
"performa" atau "network" seperti dugaan awal — dilacak sampai byte-level
lewat `tcpdump`. Fix-nya: override `require_message_authenticator = no`
scoped ke client per-NAS saja (rekomendasi resmi dari `radiusd.conf`
sendiri, bukan diubah global). Setelah fix, config router untuk
`test-x86-bajastu` juga sudah dipindahkan dari hasil edit manual berkali-kali
sepanjang investigasi menjadi **hasil generate resmi lewat Script Generator
BOSS App** (fetch+import biasa, tidak ada langkah manual tersisa) — akun
`085166445368` (sekarang jadi akun test permanen, lihat CLAUDE.md) berhasil
konek PPPoE nyata end-to-end, IP ter-assign, sesi stabil.

**CoA/Disconnect — akhirnya diuji nyata (bukan lagi cuma level transit
paket), akar masalah ketemu, statusnya known limitation v0.6.4, bukan lagi
"tertunda"**: memakai `085166445368` (akun test milik sendiri, aman untuk
diputus, bukan pelanggan asli), Disconnect-Request nyata dikirim ke NAS —
terkirim benar (radclient, 3x retry, format paket benar) tapi tidak ada
balasan. Ditelusuri: rute CoA `freeradius` untuk subnet WireGuard NAS ini
mengarah ke node POOL OWNER (node1), padahal akun WireGuard NAS ini
sebenarnya nyambung ke node SIBLING (node2, dari load-distribution v0.6.4)
yang tidak pernah handshake dengan NAS ini sama sekali dari sisi node1.
Ini **persis** limitation yang sudah didokumentasikan sejak v0.6.4
(`CoaService`'s own docblock) — sekarang terbukti nyata terjadi, bukan
cuma teori. Perbaikan (CoA router yang sadar multi-node) tetap backlog
untuk sprint Network mendatang, BUKAN scope v0.6.5. Detail lengkap ada di
CHANGELOG.md "v0.6.5" dan CLAUDE.md.

## Ringkasan penutup cluster v0.6.0 — FreeRADIUS Integration (v0.6.1-v0.6.5)

Seluruh cluster Network "FreeRADIUS Integration" (dipecah jadi 5 sub-versi
saat v0.6.1 dimulai — lihat amendment di atas) sekarang **selesai**. Status
akhir per komponen:

- **FreeRADIUS core + NAS inventory** (v0.6.1): selesai, terverifikasi.
- **OpenVPN hub-and-spoke, 1 node** (v0.6.2): selesai, terverifikasi
  (provisioning + isolasi 3-lapis terbukti nyata).
- **WireGuard + L2TP/IPsec + Script Generator** (v0.6.3): OpenVPN & WireGuard
  selesai & terverifikasi penuh di produksi. **L2TP/IPsec — known limitation
  yang MASIH TERBUKA**: IKE/IPsec SA berhasil established, tapi trafik L2TP
  tidak pernah benar-benar terenkripsi ESP (root cause di luar kendali sisi
  server, kemungkinan perilaku internal `l2tp-client use-ipsec=yes`
  RouterOS). Backlog untuk sprint Network mendatang kalau ada temuan baru
  atau dukungan resmi MikroTik.
- **Multi-node pool & auto-switch failover** (v0.6.4): selesai & terverifikasi
  nyata lewat API (matikan node, konfirmasi pindah otomatis). Verifikasi UI
  Livewire untuk skenario ini masih tertunda (item terpisah, bukan blocker).
- **Dynamic virtual server & CoA** (v0.6.5): selesai & terverifikasi nyata
  penuh — sesi PPPoE nyata pertama berhasil end-to-end lewat FreeRADIUS
  produksi (bukan cuma Access-Accept di level paket), setelah akar masalah
  sesungguhnya (`require_message_authenticator`, bukan performa/jaringan)
  ditemukan dan diperbaiki per-NAS. Config router sepenuhnya hasil generate
  resmi Script Generator, tidak ada lagi hasil edit manual tersisa.
  CoA/Disconnect sudah diuji nyata (bukan cuma level jaringan lagi) — hasilnya
  mengonfirmasi known limitation v0.6.4 (CoA belum sadar multi-node,
  backlog terpisah), bukan lagi status "tertunda".

**Catatan operasional wajib untuk onboarding NAS Mikrotik berikutnya** (bukan
cuma histori debugging — ini langkah nyata yang perlu dicek setiap kali NAS
baru tidak mau autentikasi): jangan asumsikan semua RouterOS mengirim
Message-Authenticator di Access-Request PPP CHAP/MSCHAP. Kalau NAS baru
menunjukkan gejala "retry terus-menerus, `/radius/monitor` mencatat timeout,
tapi `radiusd -X` TIDAK PERNAH mencatat 'Received Access-Request' sama
sekali" — itu bukan masalah performa atau jaringan, cek dulu byte mentah
paketnya (`tcpdump`) untuk keberadaan atribut ini sebelum menelusuri arah
lain. Fix-nya sudah jadi pola siap pakai di `FreeradiusVirtualServerService`
(override per-client, bukan global) — tinggal diterapkan kalau NAS lain
menunjukkan gejala yang sama.

**Yang TIDAK pernah masuk scope v0.6.0** (bukan lupa — sengaja di luar,
sesuai kickoff v0.6.1): stok/inventaris RADIUS, integrasi billing otomatis
dengan status RADIUS (isolir otomatis saat invoice overdue lewat CoA — CoA-
nya sudah ada endpoint-nya di v0.6.5, tapi trigger otomatis dari billing
belum dibangun, itu scope terpisah), dashboard monitoring RADIUS real-time
(itu domain LibreNMS, v0.8.0), dan multi-tenant SaaS penuh untuk beberapa ISP
berbagi satu `freeradius`/VPN node (posisi operasional saat ini: satu
deployment BOSS App = satu ISP, sama seperti `payment_gateway_settings`/
`whatsapp_gateway` "direct" session — didokumentasikan di CLAUDE.md).

## v0.7.0 dipecah jadi sub-cluster v0.7.1-v0.7.6 (dikonfirmasi Agung saat v0.7.1 dimulai; digeser dari v0.7.1-v0.7.4 ke v0.7.1-v0.7.5 saat v0.7.4 selesai, lalu ke v0.7.1-v0.7.6 saat v0.7.6 ditambahkan — lihat catatan v0.7.4/v0.7.6 di bawah)

Sama pola dengan `v0.6.0` → `v0.6.1`-`v0.6.5`: `v0.7.0` (GenieACS, satu baris)
dipecah jadi sub-versi karena scope-nya juga besar dan berlapis (deploy
dasar → mapping per-vendor → routing prasyarat jaringan → aksi remote →
provisioning otomatis, masing-masing punya dependency teknis ke yang
sebelumnya — awalnya direncanakan 4 sub-versi, jadi 5 setelah routing
prasyarat jaringan ternyata perlu sub-versinya sendiri, lihat catatan v0.7.3
di bawah). **BOSS-002 relaxed
untuk cluster `v0.7.x` ini** — sub-versi boleh berjalan berurutan dalam satu
alur kerja tanpa commit/tag terpisah tiap sub-versi kalau memang lebih
efisien, beda dari `v0.6.x` yang tiap sub-versi ditag sendiri-sendiri
(v0.7.1 sendiri tetap ditag seperti biasa karena ini penutupan sub-versi
pertama, bukan pekerjaan yang menyambung ke sub-versi berikutnya dalam satu
sesi).

**v0.7.1 (GenieACS Core) selesai**: container `mongo`+`genieacs-cwmp`+
`genieacs-nbi`+`genieacs-fs`+`genieacs-ui` (npm install, tidak ada image
resmi — sama alasan seperti freeradius/openvpn/wireguard/l2tp), auto-binding
`cpe_devices` dari `work_order_devices` lewat hook di
`WorkOrderService::complete()` (best-effort, tidak pernah menggagalkan
penyelesaian work order), API+UI list read-only. **Bentuk respons NBI
diverifikasi nyata** (bukan diasumsikan dari dokumentasi resmi yang tidak
memberi contoh JSON lengkap) — TR-069 Inform mentah dikirim langsung ke
`genieacs-cwmp` yang hidup, hasilnya dibedah: `_id` formatnya persis
"OUI-ProductClass-SerialNumber", tiap parameter TR-069 muncul sebagai object
bersarang dengan field `_value`, dan `_deviceId` (berisi Manufacturer/OUI/
ProductClass/SerialNumber langsung dari struct DeviceId milik RPC Inform)
ternyata tersedia independen dari root TR-098/TR-181 apa pun.

**Penyimpangan dari spec awal yang perlu dicatat**: spec awal bilang "MAC
address biasanya paling reliable" untuk mencocokkan device hasil scan
teknisi ke device GenieACS. Setelah verifikasi nyata di atas, ternyata MAC
address TIDAK punya path standar yang sama di semua vendor (baru
dipetakan per-vendor di v0.7.2) — sedangkan serial number, lewat
`_deviceId._SerialNumber`, tersedia otomatis dari SETIAP device TR-069 tanpa
perlu tahu vendor-nya (itu field wajib RPC Inform, bukan parameter
opsional). `CpeBindingService` karena itu mencocokkan lewat serial number,
bukan MAC — didokumentasikan lengkap di docblock class itu sendiri.

`genieacs-sim` (simulator resmi project GenieACS) dicoba dulu sesuai arahan,
tapi paketnya (v0.9.0 di npm) sudah terlalu using untuk Node.js modern —
dependensi native `libxmljs`-nya gagal build bahkan dengan toolchain
lengkap (python3/make/g++) karena memang menyasar Node 6.x. Diganti dengan
mengirim SOAP Inform mentah secara manual (justru inilah yang dipakai untuk
verifikasi bentuk respons NBI di atas) — cukup untuk kebutuhan verifikasi
v0.7.1, tidak butuh simulator penuh untuk test otomatis (reconciliation job
di-test lewat `Http::fake()`, bukan device simulator sungguhan).

**v0.7.2 (GenieACS Vendor Mapping) selesai**: `cpe_parameter_maps`
(platform-level, key `oui`+`product_class`+`parameter_key`) +
`ParameterConversionService` (`raw`/`linear`/`sff8472_optical_log10`) +
`CpeParameterResolverService` (cocokkan device nyata ke katalog, tarik raw
value, konversi) + CRUD API/`resolve` endpoint/UI Livewire dengan panel "Tes
Resolve" langsung terhadap device live. Formula `sff8472_optical_log10`
(power SFF-8472 standar: `dBm = 10*log10(raw*scale)`) **diverifikasi nyata**
terhadap satu ONT ZTE F663NV3.1 (`F86CE1-F663NV3a-ZICG296C2E7B`) — bukan cuma
RX power sendirian, tapi keempat field DDM optik di object yang sama
(`BiasCurrent`/`RXPower`/`TXPower`/`SupplyVottage`/`TransceiverTemperature`)
sama-sama mendarat di nilai dunia-nyata yang masuk akal di bawah skala yang
sama (RX -28.24 dBm, TX 2.33 dBm, ~16.3mA, ~3.28V, ~57°C) — lihat CLAUDE.md
"GenieACS Vendor Parameter Mapping (v0.7.2)" untuk detail lengkap. Raw value
0 sengaja di-reject (`InvalidArgumentException`), bukan didiamkan jadi -∞.

**Bug infrastruktur kritis ditemukan & diperbaiki di tengah sprint ini**:
proxy `boss-nginx` → `genieacs-cwmp` yang sejak v0.7.1 masih di level HTTP
(`proxy_pass` tanpa `upstream keepalive`) ternyata membuat SEMUA Digest auth
gagal tanpa terkecuali — GenieACS mengikat nonce challenge-nya ke socket TCP
tertentu, sedangkan nginx membuka koneksi backend baru tiap request, jadi
nonce dari request pertama tidak pernah ditemukan lagi di request kedua.
Diperbaiki dengan proxy TCP murni (`stream {}` module nginx, bukan `http{}`)
— lihat CLAUDE.md "GenieACS Core & TR-069 CWMP proxying gotcha (v0.7.2)".
Tanpa fix ini, tidak ada satu device pun yang bisa sukses connect ke
GenieACS lewat auth apa pun — jadi bug ini blocker keras buat pembuktian
formula konversi di atas, bukan sekadar temuan sampingan.

**Dua temuan discovery, BUKAN bagian selesai v0.7.2, dicatat sebagai
follow-up untuk sprint mendatang**:
1. **Backfill 400+ modem existing** (di luar v0.7.x, rencana terpisah):
   tabel `customers` **tidak punya kolom ID pelanggan sistem lama** sama
   sekali (`legacy_id`/`old_system_id`/dst — sudah dicek migration+schema
   langsung, nihil) — perlu kolom baru sebelum backfill bisa jalan. Selain
   itu, MAC address device **tidak tersimpan di parameter tree GenieACS**
   kecuali ada preset eksplisit yang menariknya (`db.presets` kosong total
   di instance ini) — jadi strategi cross-reference MAC→SerialNumber lewat
   data GenieACS cuma bisa jalan untuk device yang preset-nya sudah
   dipasang, bukan otomatis untuk device yang sekadar pernah connect.
2. **Connection Request / refresh on-demand untuk v0.7.3**: diinvestigasi
   penuh, ternyata **belum bisa jalan** — tapi BUKAN karena tunnel mati
   seperti sempat disimpulkan keliru di sini. **Amendment**: klaim
   "tunnel WireGuard `test-x86-bajastu` tidak pernah handshake" di atas
   **salah** — itu hasil mengecek node WireGuard yang salah (`wireguard`/
   node-1, padahal `vpn_accounts` NAS ini di-assign ke `vpn-node-2`).
   Dicek ulang di node yang benar: handshake aktif, trafik nyata mengalir
   (150+ KiB kedua arah). Akar masalah sebenarnya: `AllowedIPs` WireGuard
   (kripto-routing, bukan cuma iptables) di kedua ujung tunnel dikunci ke
   `172.28.0.10/32` (FreeRADIUS) saja — perlu di-widen, bukan diperbaiki
   dari "mati". Firewall hub-and-spoke sejak v0.6.2 sengaja dikunci ke
   SATU rule `/32` tujuan FreeRADIUS saja (keputusan keamanan terkunci,
   bukan celah). **Juga dikoreksi**: tidak ada "jaringan ZTE" yang
   terpisah — dicek langsung ke API router `test-x86-bajastu` (port API
   custom `49198`, bukan default), device Huawei (`10.1.12.87`) DAN ZTE
   (`10.1.13.229`) sama-sama lease DHCP aktif dari SATU DHCP server
   (`dhcp2`, interface `vlan9-TR069`, pool `10.1.0.0/20` penuh) di router
   yang SAMA — cuma satu NAS/lokasi, bukan dua. v0.7.3 (implementasi,
   lihat CHANGELOG) menyelesaikan ini dengan widen `AllowedIPs` +
   kolom `nas.tr069_management_subnet` + firewall exception baru, bukan
   tunnel/lokasi baru.

**v0.7.3 (GenieACS Connection Request Routing) — implementasi selesai,
verifikasi akhir BELUM dikonfirmasi.** Ini keputusan sadar Agung untuk
lanjut ke v0.7.4 sebelum retest terakhir dijalankan, bukan klaim bahwa
fitur ini sudah terbukti jalan end-to-end. Dibangun: kolom
`nas.tr069_management_subnet`, static IP boss-network untuk
`genieacs-cwmp`/`genieacs-nbi` (`GENIEACS_CWMP_INTERNAL_IP`/
`GENIEACS_NBI_INTERNAL_IP`), widen WireGuard `AllowedIPs` (server+router)
+ firewall exception per-NAS di `docker/wireguard/entrypoint.sh`, dan
perbaikan `MikrotikScriptGenerator` supaya route balik dihasilkan
per-service (FreeRADIUS + GenieACS NBI/CWMP), bukan hardcode satu
service saja.

Tiga bug nyata ditemukan+diperbaiki sepanjang sprint ini (detail teknis
lengkap di CLAUDE.md bagian "GenieACS Core & TR-069 CWMP proxying
gotcha"/gotcha v0.7.3 baru):
1. **Rotasi private key WireGuard tak disadari** — tombol "Cabut &
   Generate Ulang" menghasilkan keypair baru (bukan reuse), sempat
   disalahpahami sebagai "tunnel putus" padahal sebenarnya key lama
   memang sengaja diganti.
2. **Route balik tidak lengkap/salah target** — cut pertama menambahkan
   SATU route ke seluruh `tr069_management_subnet` NAS, ternyata mati
   total di router nyata (connected route ke subnet lokal NAS sendiri
   selalu menang atas static route lewat tunnel). Diganti dengan route
   `/32` per-service (FreeRADIUS, GenieACS NBI, GenieACS CWMP) — pola
   yang sama seperti route FreeRADIUS yang sudah terbukti jalan sejak
   v0.6.2/v0.6.3.
3. **MASQUERADE vs allowed-address tidak sinkron** — ditemukan lewat
   inspeksi langsung state live container `wireguard-node3`: traffic
   GenieACS NBI/CWMP di-MASQUERADE oleh `docker/wireguard/entrypoint.sh`
   ke IP tunnel milik VPN node sendiri (`.1` dari `subnet_cidr`, bukan IP
   asli container GenieACS) sebelum sampai ke router — sehingga
   `allowed-address` peer WireGuard di router HARUS mencantumkan IP
   tunnel node tersebut sebagai source yang diterima, kalau tidak paket
   di-drop di layer kripto WireGuard sebelum sempat diproses RouterOS
   sama sekali. Ini yang paling terakhir ditemukan dan diperbaiki di
   `MikrotikScriptGenerator`/`VpnScriptService` (parameter
   `$vpnNodeTunnelIp`, dihitung via `App\Support\CidrRange::gatewayAddress()`).

**Yang BELUM dikonfirmasi**: retry TCP connectivity test + Connection
Request end-to-end setelah fix #3 di atas diterapkan **belum pernah
dijalankan ulang dan sukses**. Dua task `refreshObject` masih diantre di
GenieACS, belum pernah retry pasca-fix terakhir:
- Huawei EG8141A5 (`00259E-EG8141A5-48575443796B91A7`) — task
  `6a7897028f1edd3ee0656c81`
- ZTE F663NV3a (`F86CE1-F663NV3a-ZICG296C2E7B`) — task
  `6a789984a542ad1c34df1865`

**TODO wajib sebelum v0.7.4 benar-benar mengandalkan fitur ini**: jalankan
ulang tes TCP mentah (`nc -zv` dari `genieacs-nbi` ke kedua device) dan
retry Connection Request kedua task di atas, buktikan Connection Request
benar-benar sampai (bukan cuma tunnel handshake hidup). Sampai itu
dikonfirmasi, anggap fitur ini "implementasi selesai, belum terbukti
jalan" — bukan "selesai". **Amendment saat v0.7.4 ditutup**: TODO ini
sengaja BELUM dikerjakan — Agung memutuskan lanjut ke v0.7.4 duluan,
karena task queue + audit log v0.7.4 tetap berguna dan benar terlepas dari
status v0.7.3 (lihat catatan v0.7.4 di bawah untuk kenapa ini aman).

**v0.7.4 (GenieACS Remote Actions) selesai** — sengaja dibangun dalam mode
"tidak instan" TANPA menunggu TODO v0.7.3 di atas selesai lebih dulu,
keputusan sadar Agung: `App\Services\Network\CpeActionService` (`reboot()`/
`setWifiCredentials()`) selalu menulis `cpe_action_logs` dulu (status
`queued`) sebelum mengirim apa pun ke GenieACS, lalu update ke `delivered`
(task berhasil masuk antrean) atau `failed` (enqueue-nya sendiri yang
gagal — device belum punya `genieacs_device_id`, mapping parameter tidak
ada, atau GenieACS menolak). `GenieAcsClientService::sendTask()` SELALU
mencoba `connection_request` juga (default `true`) — kegagalannya (device
tidak reachable, sama seperti temuan investigasi v0.7.3) tidak pernah
dianggap gagal, cuma berarti perintah baru diterapkan di Inform
berikutnya. Konsekuensi penting: **begitu TODO v0.7.3 di atas selesai dan
Connection Request terbukti jalan, v0.7.4 otomatis jadi instan tanpa
perubahan kode sama sekali** — mekanismenya sudah ada sejak hari pertama
sprint ini, cuma belum pernah berhasil karena v0.7.3 belum terverifikasi.

`cpe_parameter_maps` diperluas dengan `wifi_ssid`/`wifi_password` untuk ZTE
F663NV3.1 — `wifi_ssid` terverifikasi penuh (path + nilai nyata `'RUMAHVIA'`
terbaca dari tree device yang sudah tersimpan). `wifi_password` **sengaja
tidak ditandai verified** — device ini (dan device TR-069 pada umumnya)
selalu mengembalikan string kosong untuk field password saat dibaca
(perilaku keamanan CPE standar, bukan gap discovery), jadi tidak ada nilai
nyata untuk dicocokkan, dan belum ada percobaan `setParameterValues` nyata
yang dikonfirmasi berhasil mengubah password sungguhan. Password sendiri
tidak pernah disimpan plaintext di `cpe_action_logs` — hanya fingerprint
SHA-256 buat keperluan audit "apakah sama dengan perubahan sebelumnya".

**Definition of Done v0.7.4 sengaja TIDAK mencakup "device benar-benar
tereksekusi"** — itu di luar kendali BOSS App sampai Connection Request
v0.7.3 terverifikasi (dan bahkan setelah itu, BOSS App tetap tidak akan
tahu device sudah selesai menjalankan task tanpa mekanisme konfirmasi
device-side yang belum dibangun). Scope yang selesai dan teruji: task
berhasil diantre + tercatat di audit log + UI jujur soal status ini —
implementasi dan 374 test regresi (lalu 391 setelah v0.7.5) hijau.

**Amendment — verifikasi UI ditunda ke akhir cluster, bukan diklaim
selesai** (dikonfirmasi Agung): tombol Reboot/Ganti WiFi di `/cpe-devices`
belum pernah dicoba langsung di browser. Daripada verifikasi UI
sepotong-sepotong per sub-versi, satu sesi tes komprehensif dijadwalkan
sebelum mulai v0.8 — mencakup v0.7.3 (retest Connection Request), v0.7.4
(tombol Reboot/Ganti WiFi ini), DAN v0.7.5 (alur provisioning) sekaligus.
Status tabel di atas karena itu **"Implementasi selesai — verifikasi UI
komprehensif dijadwalkan sebelum v0.8"**, bukan "Selesai" polos — sama
polanya dengan v0.7.3. Branch tetap di-merge ke `develop`/`main` dan
di-tag sekarang supaya branch tidak menumpuk, bukan berarti klaim fully
verified.

**v0.7.5 (GenieACS Auto-Provisioning — SSID/Password saja) selesai** —
scope dipersempit dari rencana awal setelah verifikasi: PPPoE (username/
password RADIUS) TIDAK termasuk, karena kredensial itu ternyata sama
sekali tidak tersimpan di alur instalasi manapun (`work_order_devices`
cuma MAC/serial, tidak ada link balik `radcheck`→work order) — jadi
scope-nya SSID/password WiFi saja, reuse penuh `CpeActionService` (v0.7.4).
Ditemukan juga saat verifikasi: **tidak ada mekanisme input teknisi sama
sekali** — WhatsApp bot masih outbound-only (v0.4.0), Mobile App belum
dibangun (masih v0.11.0 backlog) — jadi v0.7.5 terpaksa mencakup jalur
input CS/admin manual (`PATCH /work-orders/{id}/devices/{device}/
provisioning` + halaman `WorkOrderShow`, Livewire pertama untuk modul
Installation) sebagai BRIDGE sementara, ditandai eksplisit di kode/docs
bukan UI teknisi final.

Push otomatis terjadi lewat `CpeBindingService::provisionWifiIfPending()`,
dipanggil dari DUA titik (`bindFromWorkOrder()` saat binding langsung
online, `reconcilePending()` saat job terjadwal berhasil match) — log
`cpe_action_logs`-nya punya `performed_by` NULL (tidak ada aktor manusia
untuk aksi otomatis ini; `cpe_action_logs.performed_by` sengaja dijadikan
nullable, dikonfirmasi Agung lebih jujur daripada user sistem palsu) +
`parameters.triggered_by` (`auto_provisioning_binding`/
`auto_provisioning_reconciliation`) buat bedain sumbernya di riwayat aksi.
`cpe_devices.wifi_provisioned_at` jadi guard anti-duplikat, hanya ke-set
kalau push benar-benar `delivered` — **tidak ada retry otomatis** kalau
gagal (device yang sudah `online` tidak pernah disentuh lagi oleh
`reconcilePending()`), CS perlu push manual lewat tombol "Ganti WiFi"
v0.7.4 untuk kasus itu.

**Sama seperti v0.7.4**: implementasi + 391 test regresi hijau, tapi UI
(halaman `WorkOrderShow`, alur isi SSID/password) belum pernah dicoba
langsung di browser — masuk sesi verifikasi UI komprehensif yang sama
dengan v0.7.3/v0.7.4 sebelum mulai v0.8.

**v0.7.6 (GenieACS Connected Clients) selesai** — baca object TR-069
`LANDevice.{i}.Hosts.Host.{n}` (client WiFi/LAN yang terhubung ke CPE).
Desain sengaja **histori, bukan snapshot**: `App\Services\Network\
CpeConnectedHostsService::syncFromGenieAcs()` upsert satu baris per
`(cpe_device_id, mac_address)` di `cpe_connected_hosts` — bukan satu baris
per poll (hindari tabel membengkak) — `first_seen_at` diisi sekali,
`last_seen_at` di-update tiap MAC masih muncul, `is_active` jadi `false`
(baris tidak pernah dihapus) begitu MAC yang sebelumnya tercatat hilang
dari satu poll. Command terjadwal `cpe:sync-connected-hosts` (5 menit,
pola sama `cpe:reconcile` v0.7.1) yang memanggilnya — **tidak pernah
memicu `refreshObject`/Connection Request sendiri**, cuma baca data yang
sudah tersimpan GenieACS, sama posture seperti discovery v0.7.4/v0.7.5.

Field standar `Active`/`HostName`/`IPAddress`/`MACAddress` dikonfirmasi
ada di DUA vendor nyata sebelum migration ditulis (bukan diasumsikan dari
satu device) — ZTE F663NV3.1 (5 host, `HostName` terisi semua) dan Huawei
EG8141A5 (2 host, plus field vendor `X_HW_*` yang tidak ada di ZTE).
Ditemukan juga: **nomor instance `Host.{n}` TIDAK stabil/tidak
berurutan** antar device (ZTE: 7/10/11/67/68, Huawei: 1/2) — makanya
`mac_address`, bukan `{n}`, jadi satu-satunya kunci identitas yang aman,
sesuai unique constraint tabel ini sejak awal desain.

**Temuan sampingan saat Langkah 0 (v0.7.6), di luar scope sprint ini —
dicatat buat sesi verifikasi komprehensif nanti, TIDAK dikejar sekarang
sesuai arahan eksplisit**: tree GenieACS milik Huawei EG8141A5 ternyata
sudah jauh lebih lengkap dari investigasi v0.7.3/v0.7.4 terakhir (dulu
cuma 8 parameter leaf tanpa `WLANConfiguration`/`Hosts` sama sekali,
sekarang ribuan leaf termasuk keduanya, `_lastInform` jauh lebih baru).
**Ini bisa jadi sinyal Connection Request v0.7.3 sebenarnya sudah mulai
jalan** (device dapat tree lebih lengkap dari Inform biasa atau dari
Connection Request yang berhasil — belum dibedakan) — **belum
dikonfirmasi**, jangan diasumsikan v0.7.3 terbukti selesai hanya dari
temuan ini. Relevan untuk jadi titik awal saat sesi tes komprehensif
v0.7.3-v0.7.6 nanti.

Implementasi + 404 test regresi hijau, tapi UI (tombol "Client", modal
tabel host) belum pernah dicoba langsung di browser — masuk sesi
verifikasi yang sama dengan v0.7.3-v0.7.5 sebelum mulai v0.8.

## v0.7.7 — GenieACS Testing Refinements (branch `v0.7.x-testing-refinements`, merged + tagged 2026-08-20)

Sesi verifikasi komprehensif yang dijanjikan di catatan v0.7.3-v0.7.6 di atas
akhirnya dijalankan, sekaligus membuka beberapa refinement/fitur baru yang
ditemukan perlu selama proses itu. Commit `a90c3b4` (di atas commit "wip"
`fa6b0ca`), di-merge ke `develop` (`a3bd380`) lalu `main` (`b603053`),
di-tag `v0.7.7`. BOSS-002 terpenuhi — commit, merge, tag semua berhasil.

**Verifikasi nyata yang akhirnya terjadi**:
- **v0.7.3 Connection Request TERBUKTI jalan** — 5/5 device ZTE F663NV3a
  dan 8/8 Huawei EG8141A5 (setelah retry) berhasil di-`nc -zv` ke
  `ConnectionRequestURL` live-nya, dan `connection_request` lewat NBI
  berhasil memicu Inform bertanda `informEvent="6 CONNECTION REQUEST"` di
  log `genieacs-cwmp` — bukan cuma level TCP. Investigasi sempat salah arah
  (sempat menyimpulkan perlu `/ip route` tambahan ke `172.23.195.1` di
  router) — dikoreksi dan dicabut setelah data nyata (IP target yang
  dipakai tes sebelumnya ternyata basi/sudah tidak dipegang device
  manapun) membuktikan hipotesis itu salah.
- **v0.7.4 Ganti WiFi** dan **v0.7.5 Auto-Provisioning** terverifikasi
  end-to-end penuh terhadap device pelanggan ASLI (Natofik, `085291591491`,
  serial `ZICG298E1389`) — SSID berhasil diubah otomatis lewat jalur
  binding resmi (`cpe_action_logs` dengan `performed_by=null`,
  `parameters.triggered_by=auto_provisioning_binding`,
  `wifi_provisioned_at` ke-set), lalu di-revert lewat fitur "Ganti WiFi"
  manual — keduanya terkonfirmasi via siklus periodic inform sungguhan,
  bukan cuma status "delivered" di `cpe_action_logs`. Password TIDAK
  bisa direvert (keterbatasan TR-069 yang memang sudah diketahui) —
  customer sudah diinfokan.

**Fitur baru yang ditemukan perlu, dibangun di sesi ini**:
- **Status Online/Offline dirombak total** — desain lama
  (`RouterOsGateway::pingHost()`, boss-app minta router meng-ping CPE)
  diganti hybrid berbasis GenieACS sendiri (`CpeDeviceStatusSyncService`):
  `_lastInform` < 5 menit → online langsung tanpa probe; kalau basi, baru
  `connection_request` aktif + tunggu 90 detik (dikalibrasi dari data
  nyata: delay konfirmasi 0.7s-60s across banyak device) + cek ulang.
  Alasan desain diubah: tujuan awal produk ini dijual ke banyak ISP —
  bergantung ke akses API router pelanggan cuma buat status dasar tidak
  ideal. Hasil nyata sekali jalan: 119→159 online dari 185 device
  (banyak false-offline dari pendekatan ping lama), tanpa traffic ping ke
  router sama sekali (dikonfirmasi `nas.last_ping_at` tidak berubah).
  `RouterOsGateway::pingHost()` sendiri TIDAK dihapus — tetap ada untuk
  kebutuhan lain.
- **DataTables UI Perangkat CPE** (`/cpe-devices`) — server-side
  sort/search/pagination (`CpeDeviceDatatableController`), plus halaman
  **Detail terpisah** (`CpeDeviceDetailController`), menggantikan modal
  lama.
- **Remove/Ganti Modem** dan **Cek Status Device** (self-service
  diagnostic) — `CpeDeviceDiagnosticService` + Livewire
  `CpeDeviceStatusCheck` mengekspos 4-tahap investigasi manual (GenieACS →
  `legacy_mac_customer_map` → customer → binding) yang sebelumnya harus
  ditelusuri lewat `tinker`, sekarang jadi halaman admin dengan alasan
  gagal per-tahap ditampilkan eksplisit.
- **Auto-matching berkelanjutan** — `LegacyDeviceMatcherService` + command
  `cpe:auto-match-legacy-devices` (terjadwal 15 menit, sementara
  dipercepat 30 detik) menggantikan batch one-shot 28-device lama.
- **Multi-SSID/multi-WAN discovery + MAC via `pppoeMac`** —
  `CpeParameterResolverService::resolveMacFallback()` sekarang menyusuri
  index WAN device apa pun yang device sungguhan punya (bukan asumsi
  tetap `.1`/`.2`) — ditemukan device nyata pakai index `2/3/4`, tanpa
  `.1` sama sekali.

**Data**: import penuh 561 customer MixRadius (`customers:import-legacy`,
customer-only tanpa binding CPE — binding jalan terpisah lewat
auto-matcher), NIK encryption (+`nik_hash` buat lookup), CID auto-generate
per-tenant. **2 dari 561 customer gagal import** (bentrok NIK) — belum
diselidiki akar penyebabnya, known gap terbuka.

**Infrastruktur**: preset default GenieACS baru
(`docker/genieacs/presets/default.js`) — auto-refresh terjadwal
SSID/password/MAC/UpTime/Connected Hosts per device. Perubahan DHCP
Option 43 di sisi infra (di luar git) membawa masuk ~70 device baru ke
GenieACS sekaligus (14 kombinasi vendor RX/TX Power baru diverifikasi
sesudahnya). Fix `MikrotikScriptGenerator`: format CIDR `/32` dikonfirmasi
BUKAN bug kita (diverifikasi lewat `git log -p` sejak v0.6.3), `comment=`
ditambahkan ke semua baris `add` yang belum punya.

**Known gaps yang TETAP terbuka setelah sesi ini** (dicatat apa adanya,
bukan ditutup-tutupi): 2 customer gagal import (NIK bentrok, akar
penyebab belum diselidiki); sisa ~20-an kombinasi vendor kecil belum ada
RX Power; verifikasi UI browser v0.7.3-v0.7.6 masih belum pernah dicoba
Agung langsung (semua verifikasi sesi ini lewat API/tinker/`nc`, bukan
klik UI asli); PPPoE credential provisioning (`radcheck`) dan API/
otorisasi resmi teknisi-bot dikonfirmasi di luar scope, diberi nomor
**v0.12.0** (lihat amendment penomoran di atas).

**Dependency wajib untuk v0.3.4** (dicatat saat v0.3.2 selesai): tabel
`subscriptions` yang lahir di v0.3.4 **harus** langsung menyertakan kolom
`reseller_id` (didenormalisasi dari `customers.reseller_id` saat subscription
dibuat, sama seperti pola yang sudah dipakai di `customers`) dan
`reseller_package_pricing_id`, diisi otomatis di Service layer — bukan
ditambahkan belakangan lewat migration alter terpisah. v0.3.2 sengaja tidak
menyentuh `subscriptions` sama sekali karena tabel itu belum ada di titik ini
(lihat `CHANGELOG.md` v0.3.2 untuk detail keputusan ini).

**Dependency wajib untuk v0.3.4** (dicatat saat v0.3.3 selesai): saat
`InvoiceService` dibuat, setiap invoice **harus** memanggil
`TaxCalculationService::calculateForAmount()` lalu
`TaxCalculationService::writeLedgerEntry()` — kontrak integrasi lengkap
(urutan panggilan, tipe parameter, contoh kode) didokumentasikan di
CLAUDE.md bagian "Tax engine integration contract (v0.3.4)". Tidak perlu
migration tambahan untuk ini — `reseller_tax_ledger.reference_type`/
`reference_id` sudah polymorphic generic sejak v0.3.3, tinggal diisi.
Dipenuhi di v0.3.4 — lihat `InvoiceService::generateForPeriod()`.

**Known limitation dari v0.3.4 (sengaja di-defer, bukan silent gap)**: tidak
ada proration. Subscription yang mulai/berhenti di tengah periode billing
tetap ditagih penuh satu periode. Kalau proration dibutuhkan, itu scope
sprint terpisah (kandidat: v0.3.5 atau versi Billing & Finance sesudahnya),
bukan retrofit diam-diam ke `InvoiceService::generateForPeriod()`.

**Dependency untuk v0.3.5 (Payment Gateway)**: `Invoice.status` sudah punya
state machine lengkap (`draft → pending → paid/overdue`, semua bisa
`cancelled`) via `InvoiceService`/`App\Enums\InvoiceStatus` — webhook
payment gateway v0.3.5 tinggal memanggil `InvoiceService::markPaid()`,
jangan `update(['status' => ...])` manual (melewati validasi transisi).

**Catatan teknis penting untuk SEMUA sprint berikutnya yang menambah query
tanggal** (ditemukan sebagai bug nyata saat membangun v0.3.4, mempengaruhi
kode v0.3.3 yang sudah ter-tag juga — lihat CLAUDE.md bagian "Cross-database
date comparison gotcha" untuk detail lengkap): jangan pernah
`->where('kolom_date', '<=', $tanggal->toDateString())` untuk kolom ber-cast
`'date'` — pakai `->whereDate(...)` selalu. SQLite (dipakai test suite) bisa
menyimpan kolom `date` dengan sufiks waktu, sehingga perbandingan string
biasa gagal persis di titik tanggal yang sama persis.

**Keputusan v0.3.5 yang perlu diketahui sprint berikutnya**: endpoint manual
`PATCH /api/v1/invoices/{invoice}/paid` (dari v0.3.4) **sengaja dipertahankan**
meski v0.3.5 membangun jalur otomatis via `PaymentService::handleWebhook()` —
dikonfirmasi eksplisit oleh Agung, bukan oversight. Konsekuensinya:
`InvoiceService::markPaid()` punya DUA jalur pemanggil yang sah (manual admin
tanpa verifikasi pembayaran, dan webhook Xendit dengan verifikasi penuh),
bukan cuma satu — kalau sprint berikutnya butuh audit trail lebih ketat
untuk pembayaran manual (mis. mewajibkan `payments` row juga dibuat utk
pembayaran manual, bukan cuma `update(['status'=>'paid'])` polos), itu
scope baru yang perlu dikonfirmasi eksplisit, dicatat sebagai backlog di
sini, bukan retrofit diam-diam.

**Out-of-scope v0.3.5, di-declare eksplisit sebagai backlog** (jangan
diasumsikan otomatis ada): WhatsApp payment notification (Baileys, nunggu
v0.4.0), auto-refund otomatis, retry payment flow (UI/service), partial
payment/cicilan, proration subscription (masih deferred dari v0.3.4 juga).

**Amendment v0.3.5 Fase H (dikonfirmasi Agung sebelum commit pertama, jadi
masuk branch yang sama, bukan sprint baru)**: UI Pengaturan > Payment
Gateway ditambahkan (ala referensi MikRadius) — mengubah dua kontrak inti
dari catatan lama di atas:
- `payments.channel_type` **bukan lagi** enum tetap `App\Enums\PaymentChannelType`
  (3 case: virtual_account/qris/invoice) — enum itu sudah dihapus. Sekarang
  varchar yang mereferensi `code` di katalog baru `payment_gateway_channels`
  (`code`/`label`/`category`/`enabled`, admin-managed lewat UI, tanpa hard FK
  — divalidasi di `PaymentService`). Menambah channel baru sekarang murni
  data (row baru di katalog), TAPI integrasi Xendit-nya (method baru di
  `XenditGatewayService` + arm baru di `PaymentService::createPaymentFor()`
  match-nya) tetap perlu kode — katalog v0.3.5 sudah memuat channel ewallet/
  retail_outlet/credit_card (OVO, DANA, Alfamart, dst) untuk checklist UI,
  TAPI belum ada integrasi API-nya (hanya bank_transfer_va/qris/invoice yang
  benar-benar bisa dipakai `createPaymentFor()`). Jangan asumsikan channel
  yang di-enable di checklist otomatis bisa dipakai — cek dulu.
- Kredensial Xendit (`XENDIT_SECRET_KEY`/`XENDIT_CALLBACK_TOKEN`) **pindah
  sumber runtime** dari `.env` ke `payment_gateway_settings` (DB, encrypted,
  singleton row id=1) via `PaymentGatewaySettingsService`. `.env` cuma
  dipakai sekali lagi lewat command manual `payment-gateway:import-env`
  untuk migrasi kredensial Fase A-G yang sempat di-set. Permission
  `payment_gateway_settings.*` super_admin-only (lebih ketat dari
  `invoices.*` yang juga dipegang `billing`), karena halaman ini memegang
  secret asli.

Detail lengkap ada di CLAUDE.md bagian "Payment gateway (Xendit, v0.3.5)".

## v0.4.0 — WhatsApp Gateway (Baileys, multi-sesi per reseller)

Deferred item dari v0.3.5 (WhatsApp payment notification) selesai di sprint
ini via hook `InvoiceService::markPaid()` -> `WhatsappGatewayService::buildAndQueue('payment_received', ...)`.

**Keputusan arsitektur final (jangan diasumsikan lain tanpa konfirmasi
ulang)**: satu nomor WhatsApp per reseller + satu sesi "direct" untuk
customer tanpa reseller; Node.js `whatsapp-gateway` container terpisah,
multi-session (Baileys, key = `session_key` = reseller_id sebagai string
atau literal `"direct"`); komunikasi Laravel<->Node via HTTP internal +
HMAC-SHA256 (bukan static token seperti Xendit) dengan timestamp + toleransi
5 menit; auth state per sesi di volume `whatsapp-gateway/auth_state/{session_key}/`;
outbound-only sprint ini (two-way/Chatwoot dideferred); template pesan bisa
di-override per reseller per event_type, fallback ke default ISP-level;
pengiriman lewat queue Redis bernama `whatsapp-{session_key}` (bukan satu
queue global) supaya sesi reseller yang disconnect tidak menghambat reseller
lain; rate limit (delay antar pesan, batch size, jeda antar batch, jadwal
batch harian) global untuk semua sesi, dikelola admin ISP.

**Gap yang ditemukan & keputusan yang diambil saat membangun (dikonfirmasi
Agung sebelum migration dijalankan)**:
- Flow registrasi pelanggan (`RegistrationService::register()`, v0.3.0)
  **tidak pernah mengisi `customer.reseller_id`** — jadi notifikasi
  `customer_registered` SELALU resolve ke sesi `"direct"`, tidak pernah ke
  sesi reseller manapun, walau secara bisnis ada reseller yang menaungi.
  Diterima apa adanya untuk sprint ini (bukan bug baru — behavior registrasi
  v0.3.0 tidak diubah, di luar scope v0.4.0). Kalau ini perlu diperbaiki
  (registrasi bisa atribusi reseller), itu scope baru untuk sprint terpisah.
- Tidak ada kolom `invoice_url`/`payment_link` tersimpan di mana pun
  (`payments.raw_response` jsonb ada tapi dari channel VA/QRIS tidak
  memilikinya, dan invoice belum tentu punya `Payment` row saat reminder
  dikirim). `{payment_link}` di template `invoice_due_reminder` di-generate
  **on-demand** saat `buildAndQueue()` dipanggil, lewat
  `PaymentService::createPaymentFor($invoice, 'XENDIT_INVOICE')` — kalau
  gagal (channel belum aktif, dsb), reminder tetap terkirim tanpa link
  (di-log sebagai warning, tidak pernah membatalkan pengiriman).
- `app/.env.example` (template dev non-Docker) masih `QUEUE_CONNECTION=database`
  sementara root `.env.example` (template Docker Compose yang sungguhan
  dipakai container) sudah benar `redis` sejak v0.1.0 — **bukan bug baru**,
  hanya `app/.env.example`-nya yang diselaraskan supaya konsisten dengan
  tech stack yang didokumentasikan; tidak ada perubahan pada deployment
  sungguhan.
- `whatsapp-{session_key}` adalah queue name dinamis (satu per reseller +
  "direct") yang tidak bisa dienumerasi statis di flag `--queue=` biasa.
  Container terpisah `boss-whatsapp-worker` menjalankan
  `whatsapp:queue-names` (artisan command baru) untuk membangun daftar queue
  saat ini, lalu restart `queue:work` tiap 5 menit (`--max-time=300`) supaya
  sesi reseller baru otomatis ikut terdengar tanpa restart manual — pola
  polling-restart yang sama dengan `boss-scheduler`.
- Literal session_key `"direct"` hanya unik selama deployment ini melayani
  SATU tenant ISP (asumsi operasional saat ini, sama seperti
  `payment_gateway_settings` — lihat CLAUDE.md). Kalau ini benar-benar jadi
  SaaS multi-tenant dengan banyak ISP berbagi satu `whatsapp-gateway`
  container, `"direct"` perlu diganti jadi key yang mengandung tenant_id —
  dicatat sebagai known limitation, bukan dikerjakan sekarang.

**Out-of-scope v0.4.0, di-declare eksplisit sebagai backlog**: two-way
messaging + integrasi Chatwoot (1 nomor gabungan WA + CS), overdue reminder
berulang (sengaja TIDAK ada — sekali lewat H-0 tanpa bayar, tidak ada
notifikasi WA lanjutan untuk invoice itu), notifikasi work order
teknisi/outage alert (nunggu modul teknisi/monitoring), rate limit
per-reseller (sprint ini rate limit global saja), auto-refund/retry payment
flow/partial payment/proration subscription (tetap deferred dari v0.3.4/
v0.3.5, belum masuk scope manapun).

Detail lengkap ada di CLAUDE.md bagian "WhatsApp Gateway (Baileys, v0.4.0)".

## v0.5.0 — Installation (Work Order Teknisi)

**Keputusan arsitektur final**: `odps`/`technicians`/`work_orders` tenant-scoped +
`reseller_id` nullable (null = milik ISP A langsung), pola identik dengan
`whatsapp_sessions`/`customers`. `OdpLocatorService::findNearestAvailable()` pakai
Haversine murni raw SQL (bukan PostGIS) — diverifikasi bekerja identik di SQLite
(driver test suite) maupun Postgres, termasuk fungsi `acos`/`radians`/`cos`/`sin`
yang ternyata tersedia di build SQLite PHP environment ini. `WorkOrderStatus`
adalah state machine linear (`pending_odp_check -> pending_verification -> ready
-> assigned -> in_progress -> completed`, dengan `odp_unavailable` sebagai
dead-end dari `pending_odp_check`, dan `cancelled` bisa dicapai dari status
non-terminal manapun) — tidak bisa loncat state (mis. `assigned -> completed`
tanpa `in_progress` ditolak dengan `InvalidWorkOrderStatusTransitionException`).

**Gap yang ditemukan & diputuskan saat membangun**:
- Migration `odps`/`odp_ports` tidak menyediakan endpoint terpisah untuk
  generate baris `odp_ports` — kalau tidak ditambal, sebuah ODP yang baru
  dibuat tidak akan pernah punya port sama sekali (tidak bisa dipakai
  `OdpLocatorService`). Ditambal dengan `Odp::provisionPorts()` (method
  eksplisit di model, BUKAN model event `created`) yang otomatis membuat
  port 1..`total_ports` berstatus `available`, dipanggil dari
  `OdpController::store()`. Sengaja bukan event `created` supaya
  `Odp::factory()->create()` di test tetap bisa dipakai independen dari
  `OdpPortFactory` tanpa collision di constraint `unique(odp_id,
  port_number)`.
- `WorkOrderService::complete()` awalnya mengecek kelengkapan foto/device
  SEBELUM mengecek legalitas transisi status — ditemukan lewat test sendiri
  ("illegal transition ... is rejected" gagal karena melempar
  `IncompleteWorkOrderException` duluan, bukan
  `InvalidWorkOrderStatusTransitionException`). Diperbaiki: legalitas
  transisi dicek PALING DULU, baru validasi kelengkapan foto/device.
- Disk `'local'` di Laravel 12 root-nya `storage/app/private/`, bukan bare
  `storage/app/` seperti diasumsikan di draft awal spec — detail versi
  framework, tidak mengubah keputusan "pakai disk local" itu sendiri.

**Out-of-scope v0.5.0, di-declare eksplisit sebagai backlog**: modul stok/
inventory barang riil (field `equipment_ready` di `work_orders` masih
placeholder manual, bukan dari data stok sungguhan), notifikasi WhatsApp
otomatis untuk work order (menyusul, terintegrasi dengan modul WhatsApp
Gateway v0.4.0 yang sudah ada), UI scan kamera html5-qrcode (endpoint API
`POST /work-orders/{id}/devices` sudah siap menerima hasil scan, komponen
kamera browser menyusul).

Detail lengkap ada di CLAUDE.md bagian "Installation / Work Order (v0.5.0)".

## v0.8.0-v0.8.1 — LibreNMS Install & OLT Onboarding (branch `v0.8.1-librenms-install`, merged + tagged `v0.8.1` 2026-08-21)

v0.8.0 (install LibreNMS + onboarding router) sudah selesai dan committed
sebelumnya di branch ini. v0.8.1 memperluas scope-nya jauh lebih dalam dari
rencana awal (LibreNMS & Graph di tabel utama) — bukan cuma menambahkan
OLT Credential Registry, tapi membuka investigasi routing dinamis yang
berujung dua kali ganti pendekatan (OSPF dicoba lalu dinonaktifkan,
fragment+reconcile jadi solusi akhir) sebelum akhirnya OLT-OLT-nya benar-
benar bisa dipoll. Merge ke `develop` (`e47a43f`) lalu `main`
(`c321cfa`), tag `v0.8.1`. BOSS-002 terpenuhi.

**OLT Credential Registry** (modul baru): `olt_manufacturers` →
`olt_models` → `olt_devices`, tenant+reseller-scoped sama seperti `nas`,
kredensial (telnet/ssh/SNMP RO+RW community) di-enkripsi Eloquent cast
sama seperti pola `Nas` yang sudah ada — tidak ada mekanisme enkripsi baru
dibuat. 3 addendum bug fix di sesi yang sama: konflik DataTables+Livewire
DOM-morph (`wire:ignore`), delete master data manufacturer/model dengan
referential integrity, toggle show/hide password.

**Redesign addressing WireGuard ke `/30` per-NAS** (dari satu gateway
`/32` yang dibagi semua NAS): setiap NAS sekarang dapat blok `/30` sendiri
secara sticky (`VpnWireguardNasBlock`, dialokasikan sekali dan permanen
lintas revoke/reprovision). Alasan: gateway bersama membuat router cuma
belajar tunnel lewat `AllowedIPs` WireGuard, tidak pernah lewat connected
route asli — dicurigai (walau tidak terbukti tuntas) sebagai kontributor
gap "paket sampai tapi tidak ada balasan" yang jadi tema besar investigasi
sesi ini.

**Routing dinamis — dua pendekatan dicoba, satu dipakai**:
- **OSPF (FRRouting)** dibangun penuh dan **terbukti bekerja nyata**
  (adjacency full-mesh 3 node WireGuard, bertahan lewat auto-switch NAS
  sungguhan) — lalu **dinonaktifkan secara sengaja**, bukan karena gagal:
  kompleksitas operasional (8 sidecar container, beberapa footgun FRR
  nyata, gotcha `network_mode: service:X` yang bikin sidecar orphan kalau
  targetnya di-recreate) dinilai tidak sepadan untuk skala satu host
  Docker saat ini. Kode disimpan (`docker/frr/`), tidak dihapus — layak
  dipertimbangkan lagi kalau node-node VPN pindah ke server fisik terpisah
  sungguhan.
- **Fragment+reconcile** (dipakai): BOSS App sendiri jadi sumber
  kebenaran — tanya router lewat API mana node yang sedang dipegang tiap
  NAS, tulis file kecil per-NAS ke volume bersama, 5 container consumer
  baca+`ip route replace` lewat loop polling sederhana. Tidak ada
  routing protocol, tidak ada daemon tambahan.

**Root cause ganda untuk "SNMP OLT tidak pernah jalan"** — investigasi
panjang menemukan DUA penyebab independen, bertumpuk:
1. **Firewall FORWARD chain router** — rule `drop connection-state=invalid`
   (jutaan hit aktif) diduga kuat memblokir balasan. Dibuktikan lewat tes
   darurat terkontrol (Agung mematikan sementara seluruh rule FORWARD,
   ping ke 3 OLT dan GenieACS Connection Request langsung berhasil —
   pertama kali dalam seluruh investigasi) lalu firewall dikembalikan
   segera. **Belum ada fix permanen** — lihat backlog di bawah.
2. **Kredensial SNMP salah** — `olt_devices` menyimpan community
   auto-generated random dari form registry, sementara ketiga OLT real
   sudah lama dikonfigurasi manual dengan community asli (`tokia121314`,
   port 161, bukan `2161` yang tersimpan). Setelah dikoreksi, SNMP
   langsung berhasil ke ketiganya (`snmpwalk` mengembalikan data asli:
   sysDescr, uptime, port GPON). Ketiga OLT berhasil di-onboard ke
   LibreNMS dengan bukti polling nyata (uptime maju, `last_polled` aktif).

**Backlog eksplisit dari sesi ini** (jangan dilupakan, belum dikerjakan):
- **Fix permanen firewall rule `drop connection-state=invalid`** — paling
  prioritas dari daftar ini. Firewall router saat ini kembali ke kondisi
  semula (rule aktif apa adanya, tanpa exception untuk traffic BOSS App)
  setelah window diagnostik. Perlu keputusan desain: accept eksplisit
  untuk traffic dari `172.28.0.224/27` (infra tunnel block) sebelum rule
  ini, atau perbaikan di level connection-tracking. Belum ada solusi teknis
  dicoba, cuma root cause yang sudah terbukti.
- **UX form OLT Credential Registry — auto-generate community SNMP**:
  `OltDeviceIndex::create()` mengisi field community dengan nilai random
  SEBELUM admin sempat mengetik nilai asli, tanpa indikasi visual "ini
  saran, bukan keharusan" (beda dengan field password yang pakai konvensi
  masked-blank-means-unchanged). Terbukti nyata bikin 3 OLT real tersimpan
  salah tanpa disadari. Perbaikan disarankan (default kosong saat create,
  atau keterangan eksplisit di dekat field) belum dikerjakan.
- **Auto-switch flapping saat firewall dimatikan sementara** — ditemukan
  tak sengaja saat tes darurat, router sempat berpindah node berkali-kali
  dalam waktu singkat. Belum diinvestigasi kenapa (dugaan: health-check
  auto-switch terpengaruh perubahan firewall) — dicatat untuk observasi
  lanjutan, tidak menghalangi kesimpulan root cause di atas.
- **OSPF sebagai referensi masa depan** — lihat paragraf di atas, hanya
  layak dipertimbangkan lagi kalau node VPN pindah ke server fisik
  terpisah, bukan sekadar container terpisah di satu host.

Detail teknis lengkap (termasuk seluruh jejak debugging: FRR footgun,
gotcha `network_mode`, bug env var container lama, cache DNS nginx, dsb)
ada di `CLAUDE.md` bagian "WireGuard /30 Per-NAS Tunnel Blocks", "OSPF
Dynamic Routing", "Fragment+Reconcile Routing", dan "LibreNMS OLT
Onboarding".

## v0.8.2-v0.8.3 — Dashboard Monitoring, RX Power History, Custom Range & API (branch `v0.8.2-monitoring-fixes`, merged + tagged `v0.8.3` 2026-08-24)

**Deviasi BOSS-002 eksplisit**: v0.8.2 (Dashboard Monitoring) dan v0.8.3
(RX Power History/Custom Range/Self-Monitoring/API) dikerjakan berurutan
dalam satu sesi/branch panjang (`v0.8.2-monitoring-fixes`) alih-alih dua
branch terpisah — pola yang sama seperti v0.8.0-v0.8.1 di atas. Ditag
**sekali sebagai `v0.8.3`** (state akhir yang lebih lengkap, mencakup
scope keduanya) alih-alih dua tag terpisah, supaya histori git tidak
membingungkan — lihat pesan tag `v0.8.3` sendiri untuk pengakuan eksplisit
ini. Merge ke `develop` lalu `main`, regresi 776/776 hijau di setiap titik
verifikasi (branch, develop, main).

**v0.8.2 — Dashboard Monitoring**: `LibreNmsService` (hybrid REST API +
`rrdtool xport` — LibreNMS versi ini tidak punya endpoint JSON untuk
traffic history sama sekali, jadi baca file RRD LibreNMS sendiri langsung
lewat volume bersama, sama seperti pola `vpn_pki`/`freeradius_nas_config`
yang sudah ada). Device list + traffic graph reusable di `/monitoring`.
Add/Edit/Remove device manual (SNMP onboarding generik + manajemen
LibreNMS asli, `monitoring.manage` — mutating call pertama ke LibreNMS di
codebase ini). Self-monitoring host (VM server BOSS App sendiri, lewat
SNMP) dan container (`docker-socket-proxy`, read-only, `CONTAINERS=1`
saja — satu-satunya container yang pernah mount socket Docker asli),
dikelompokkan visual VPN/LibreNMS/BOSS App Core/Lainnya lewat allow-list
eksplisit nama container (bukan tebak regex/prefix).

**v0.8.3 — RX Power History, Custom Range, API**: Riwayat RX Power
terjadwal (poll tiap 20 menit) di halaman Detail CPE, dengan tab "Custom"
(rentang tanggal bebas, agregasi SQL otomatis dari panjang rentang
sesungguhnya) yang dipakai ulang di 3 modal riwayat berbeda (RX Power CPE,
CPU/Memory/Suhu Device, Traffic Device) lewat satu trait + satu partial
Blade bersama — bukan tiga implementasi terpisah. REST API baru
(`/api/v1/monitoring/*`, `/api/v1/cpe-devices/{id}/signal-history`) —
fondasi untuk integrasi bot WhatsApp masa depan (bot-nya sendiri belum
dibangun sesi ini), read-only kecuali `PATCH`/`DELETE` device
(`monitoring.manage`).

**Dua bug infrastruktur nyata ditemukan dan diperbaiki di sesi yang
sama, kelas bug yang sudah berulang kali muncul di riwayat proyek ini
("session root-run bikin file/volume bersama jadi tidak bisa ditulis
www-data")**:
1. **`WhatsappQueueNames` crash di setiap eksekusi** (root cause
   `~12GB` `storage/logs/laravel.log`) — `Eloquent\Collection::unique()`
   default ke Model-keyed uniqueness meski item-nya sudah bukan Model
   lagi, crash total di string. Konsekuensi nyata: `boss-whatsapp-worker`
   kemungkinan besar TIDAK PERNAH berhasil menjalankan `queue:work` sama
   sekali selama bug ini ada — pengiriman WhatsApp diduga terhenti total.
   Diperbaiki (`->toBase()`), `LOG_STACK` diganti `daily` supaya bug
   sejenis di masa depan tidak lagi membengkak tanpa batas.
2. **500 nyata di tombol "Terapkan" Custom Range** (Device/Traffic
   History) — dua bug bertumpuk: (a) `Carbon::diffInSeconds()` mengembalikan
   nilai NEGATIF untuk urutan pemanggilan yang dipakai, membalik jendela
   waktu `rrdtool` sehingga Custom Range di dua modal itu TIDAK PERNAH
   benar-benar mengembalikan data sejak fitur ini dibuat; (b) file log
   hari itu kebetulan root-owned (sesi `docker compose exec` sebelumnya),
   membuat `catch(Throwable) -> Log::warning()` di dalam kode yang
   harusnya gagal-anggun malah gagal juga, mengeskalasi jadi 500 mentah.
   Kedua diperbaiki: `abs()`+cast int untuk yang pertama, loop self-healing
   permission (`docker/php/entrypoint.sh`, juga menutup `/tmp` yang sudah
   diinvestigasi terpisah sebelumnya, lihat CLAUDE.md "419 on Riwayat")
   untuk yang kedua.

Detail teknis lengkap ada di `CLAUDE.md` — cari bagian "Dashboard
Monitoring (v0.8.2)", "Dashboard Monitoring Fixes", "Branch
Consolidation...", "RX Power History (v0.8.3)", "Dashboard Monitoring
REST API", "Host Self-Monitoring via SNMP", "Container Stats via
docker-socket-proxy", "Riwayat/Edit/Remove for Monitoring Devices",
"Intermittent 419 Page Expired", "419 on Riwayat — Amendment", "Custom
Date Range Tab + Container Grouping", dan "Custom Range 500 on
Device/Traffic History".

**Backlog terbuka dari sesi ini (belum dikerjakan, dicatat eksplisit
supaya tidak hilang)**:
- **Root cause pasti drift permission `/tmp` dan `storage/logs`** —
  self-healing loop sudah ada dan terbukti bekerja (verifikasi nyata:
  sengaja dirusak, terbukti pulih sendiri dalam satu siklus ~30 detik),
  tapi MEKANISME PERSIS yang menyebabkan drift-nya (bukan cuma sesi
  `docker compose exec` root yang sudah teridentifikasi sebagai satu
  sumber) belum sepenuhnya dipastikan untuk `/tmp` — dicatat sebagai
  pertanyaan terbuka, bukan sudah selesai diselesaikan akar masalahnya.
- **Riset syslog** — sudah diriset di sesi ini, BELUM diimplementasikan.
  Butuh keputusan sensitif-produksi terpisah sebelum dikerjakan (belum
  dijadwalkan ke versi manapun).
- **Audit "API wajib di semua fitur" (BOSS-006)** — masih menunggu
  keputusan terpisah, belum dijadwalkan.

## v0.8.4 — Dialup Syslog & RADIUS Migration (branch `v0.8.4-dialup-syslog`, merged + tagged `v0.8.4`)

Branch berkembang jauh lebih luas dari nama awalnya ("dialup-syslog") — mencakup beberapa fix infrastruktur
mendesak yang ditemukan di tengah jalan, migrasi RADIUS produksi nyata (295 akun), dan fitur syslog+Riwayat
Dialup yang direncanakan sejak awal. Merge ke `develop` lalu `main`, regresi hijau di setiap titik verifikasi.
Detail teknis lengkap ada di `CLAUDE.md` — cari bagian "WireGuard Per-NAS SNAT", "Router API Login Removal",
"Syslog: rsyslog receiver → LibreNMS", "Riwayat Dialup — radacct on the CPE detail page", "PPP local-secret →
RADIUS migration".

**Fix infrastruktur (ditemukan mendesak, dikerjakan sebelum fitur utama)**:
- **WireGuard per-NAS SNAT** — generalisasi block `172.28.0.224/27` (FORWARD + MASQUERADE) untuk NAS kedua
  (`ro-hotspot`) sempat cuma setengah jadi (FORWARD digeneralisasi, MASQUERADE lupa) — ditemukan lewat test
  ping 100% loss, diperbaiki keduanya.
- **Domain `boss.bajastu.id` + TLS** — HTTPS pertama di proyek ini, Let's Encrypt/certbot, dua-fase rollout
  nginx (port 80 dulu untuk ACME challenge, baru port 443 setelah sertifikat ada).
- **`VpnSyncRouteFragments` refactor** — hilangkan login RouterOS API per-menit ke tiap NAS (sumber noise
  `boss-apps logged in/out via api` di log router) — ganti ke file status `wg-status-*` yang ditulis tiap
  node WireGuard sendiri ke shared volume, dibaca `boss-app` tanpa exec/network sama sekali (pola sama
  seperti `VpnCheckNodeHealth`'s heartbeat file, bukan `docker exec` seperti disebut awalnya — `boss-app`
  memang tidak punya akses exec ke container lain sejak v0.6.2).

**Syslog: rsyslog receiver → LibreNMS**: sidecar baru (`rsyslog`+`rsyslog-http` di alpine, IP `172.28.0.230`
dari block infra yang sudah disediakan) terima UDP:514 dari NAS MikroTik, teruskan ke
`POST /api/v0/syslogsink` LibreNMS. Empat bug nyata ditemukan & diperbaiki mendapatkan ini bekerja
end-to-end: generalisasi FORWARD/MASQUERADE yang belum lengkap (sama kelas dengan fix SNAT di atas), `omhttp`
default coba HTTPS ke LibreNMS yang plain HTTP, topik RouterOS `topics=a,b,c` ternyata logika AND bukan OR
(rule 6-topik original nyaris tidak pernah cocok — diganti 6 rule terpisah), `bsd-syslog=false` mengirim
payload tanpa struktur (`<PRI>`/hostname) yang membuat device-matching LibreNMS gagal senyap. **Keputusan
scope final**: topik `ppp`/`pppoe` sengaja TIDAK diaktifkan (data session PPP sudah tercover `radacct`/
Riwayat Dialup; keduanya membawa noise LCP echo/keepalive yang sama, tidak bisa dipisah per-topik tanpa
filter konten tambahan yang tidak dibangun). UI "Log" di halaman Monitoring (`DeviceSyslogModal`, filter
level+limit) + REST API `GET /api/v1/monitoring/devices/{id}/syslog`.

**Migrasi RADIUS PPPoE VLAN 10 (`ro-hotspot`) — 295 akun**: dimulai dari 5 kandidat bersumber log
auth-failure real, lalu batch 285 akun (audit `test-x86-bajastu` yang eligible, cross-check ke `customers`),
plus 2 akun tanpa `customer_id` (`homebase@tokia.net.id`, `081295799278` — CID legacy yang diberikan tidak
match ke `customers` manapun). Root cause RADIUS awalnya "tidak jalan sama sekali" untuk NAS ini ternyata
SAMA dengan bug SNAT di atas (ditemukan dalam sesi investigasi yang sama). **`test-x86-bajastu` TIDAK
disentuh sama sekali** — local secret di sana tetap aktif untuk semua customer, ini murni migrasi jalur
`ro-hotspot`.

**Riwayat Dialup di Detail CPE**: mengaktifkan ulang accounting SQL write FreeRADIUS (`-sql`, dimatikan sejak
v0.6.5 untuk alasan privasi) — keputusan sadar dikonfirmasi Agung, bukan bug fix, karena `radacct` kosong
total untuk SEMUA customer termasuk yang sudah RADIUS-aktif adalah blocker keras untuk fitur ini. Koneksi
Laravel kedua (`radius`, ke `radius_db` terpisah, BOSS-009 — tidak ada cross-database join) dipaksa timezone
Asia/Jakarta di level koneksi (`SET time zone`, bukan konversi PHP). `RadiusSessionHistoryService` cocokkan
username via `phone_number` ATAU `legacy_username` (13 dari 551 customer punya keduanya berbeda). Diverifikasi
nyata: reconnect paksa sesi Taryo menghasilkan baris Stop retroaktif lengkap (paket RADIUS Stop membawa
seluruh ringkasan sesi, bukan delta) + baris Start baru, keduanya tampil benar di halaman Detail CPE asli.

**Backlog terbuka dari sesi ini (belum dikerjakan, dicatat eksplisit supaya tidak hilang)**:
- **Migrasi PPPoE belum tuntas** — 295 akun sudah di `radcheck` BOSS App, TAPI local secret di
  `test-x86-bajastu` MASIH AKTIF untuk mayoritas customer (belum di-disable satupun secara sengaja sebagai
  bagian cutover — hanya Taryo yang pernah dipaksa reconnect untuk keperluan test/verifikasi). Cutover penuh
  (disable local secret bertahap, monitoring `radius=true` per customer, rollback siap) masih pekerjaan
  lanjutan terpisah, belum dijadwalkan ke versi manapun.
- **3 akun pola menyimpang** (`hambalang`, `homebase@tokia.net.id` — sudah di-`radcheck` tapi belum ada
  `customers`, `hambalang-baru`) — perlu penanganan manual terpisah, sengaja tidak diikutkan ke batch
  otomatis.
- **2 akun tanpa `customer_id`** (`homebase@tokia.net.id`, `081295799278`) — sudah di `radcheck`/`radacct`
  tapi belum ada record `customers` (CID legacy yang diberikan Agung tidak match ke tabel manapun) — perlu
  dibuatkan record customer-nya secara manual sebelum bisa tertaut ke fitur Detail CPE/Riwayat Dialup.
- **`Acct-Interim-Interval` belum dikonfigurasi** — baris `radacct` untuk sesi yang masih berjalan cuma
  ter-update saat Accounting-Stop, bukan berkala — upload/download di UI tetap 0 untuk sesi aktif sampai
  sesi itu berakhir. Dikonfirmasi masih kosong, sengaja tidak dikonfigurasi sesi ini (di luar scope).
- **Rule firewall router produksi #8** (`drop connection-state=invalid`, ~8.7 juta+ hit aktif) — masih
  backlog dari investigasi v0.8.1 LibreNMS OLT Onboarding, fix permanen (accept eksplisit atau koreksi
  level connection-tracking) belum dikerjakan.
- **Syslog OLT** — baru MikroTik/router (`ro-hotspot`) yang jalan sesi ini; riset CLI per-vendor OLT (ZTE/
  HSGQ) untuk syslog belum dimulai sama sekali, sengaja ditunda (di luar scope eksplisit sesi ini).
- **UX form OLT community auto-generate** — dari backlog v0.8.1 (form men-generate community string acak
  SEBELUM admin sempat lihat community asli yang sudah dikonfigurasi manual di perangkat lama), belum
  diperbaiki.

## v0.9.1 — Rename Agent → Referrer (branch `v0.9.1-rename-agent-to-referrer`, merged + tagged `v0.9.1`)

Rename fondasi sebelum masuk logic Commission (v0.9.0): tabel/model `Agent` yang ada sejak v0.2.0-v0.3.0
sebenarnya merepresentasikan "sales/referral internal", bukan konsep "Agent" yang akan dipakai khusus nanti
untuk penjualan Token/Hotspot (modul masa depan, di luar scope sesi ini). Dikerjakan dua langkah: investigasi
read-only dulu (grep seluruh codebase, cek tabrakan nama), baru eksekusi setelah nama final dikonfirmasi.

**Kenapa "Referrer", bukan "Sales"** — nama "Sales" awalnya dipertimbangkan tapi ditolak karena tabrakan
nyata dengan dua konsep independen yang sudah ada dan harus tetap utuh: `App\Enums\AgentType::Sales` (kini
`App\Enums\ReferrerType::Sales` — value enum-nya sendiri sengaja TIDAK berubah, `'sales'`, jadi tidak ada
migrasi data untuk kolom `type`), `App\Enums\RegistrationChannel::Sales`, dan role Spatie `sales_internal`/
`sales_freelance`. Investigasi Tax Engine (v0.3.3) yang tadinya dicurigai user justru TIDAK ada tabrakan
sama sekali — "sales tax" di modul itu murni istilah generik di komentar, bukan referensi ke model manapun.

**Mapping rename (kunci, tidak diimprovisasi)**: `Agent`→`Referrer` (model), `AgentType`→`ReferrerType`
(enum, value case tetap sama), `AgentFactory`→`ReferrerFactory`, `AgentSeeder`→`ReferrerSeeder`,
`AgentReferralResource`→`ReferrerReferralResource`, `TopAgents`→`TopReferrers` (widget dashboard, value
enum `DashboardWidget::TopReferrers` sengaja tetap `'top_agents'` karena sudah persisted di
`user_preferences.dashboard_widgets` milik user nyata), tabel `agents`→`referrers`,
`commission_ledger.agent_id`→`referrer_id`, `customers.referred_by_agent_id`→`referred_by_referrer_id`.
`Customer::referredBy()` — nama method sendiri TIDAK berubah (sudah netral), cuma target relasinya jadi
`belongsTo(Referrer::class, 'referred_by_referrer_id')`.

**Migrasi data via rename, bukan drop+recreate** — migration baru
`2026_08_25_161006_rename_agents_to_referrers.php` (`Schema::rename()`/`renameColumn()`), dijalankan nyata
ke database dev (0 baris di tabel `agents` saat itu — belum pernah ada data referral nyata yang dibuat, jadi
rename ini terverifikasi struktural lewat `--pretend` + eksekusi nyata, bukan lewat volume data). FK
constraint auto-generated (`agents_tenant_id_foreign`, dst.) sengaja dibiarkan apa adanya — kosmetik saja,
bukan diminta untuk diubah.

**Breaking API contract, disengaja** — field request/response publik `referred_by_agent_id`→
`referred_by_referrer_id` di `POST /api/v1/registrations` (lihat `docs/API.md`). Diterima sebagai breaking
change karena project masih pre-production, belum ada consumer eksternal nyata — tidak ada periode
transisi/alias field lama.

**Tidak disentuh, sesuai instruksi eksplisit**: `App\Enums\RegistrationChannel::Sales`, role Spatie
`sales_internal`/`sales_freelance` — konsep independen, tetap ada dan tetap dipakai persis seperti sebelumnya.

**Verifikasi**: full regression suite 805/805 hijau, Pint clean di semua file yang disentuh (7 style issue
pra-existing yang ditemukan ada di file Network module yang sama sekali tidak disentuh sesi ini — di luar
scope, tidak diperbaiki). Re-grep case-insensitive "agent" setelah rename mengonfirmasi nol referensi
tersisa di kode aplikasi, kecuali migrasi historis (tidak boleh diubah — merepresentasikan schema history
apa adanya) dan satu false positive ("SNMP agent" di `AddMonitoringDeviceForm.php`).

**Merged + tagged** — Agung memverifikasi manual lewat browser (form registrasi, dashboard widget "Referrer
Teratas") dan lolos; merge `--no-ff` ke `develop` lalu `main`, tag `v0.9.1` dibuat, di-push ke GitHub.

## v0.9.2 — CRUD Referrer, Portal Login & RBAC Two-Tier (branch `v0.9.2-referrer-crud-portal-rbac`, implementasi selesai, belum di-merge/tag)

Dikerjakan setelah v0.9.1 di-merge (branch dibuat dari `main` yang sudah punya model/tabel `Referrer`).
Detail teknis lengkap ada di `CLAUDE.md` bagian "Two-Tier Admin: superadmin vs administrator" dan "CRUD
Referrer, Portal Login & Cross-Persona Middleware".

**Langkah 0 — investigasi role Spatie ditemukan konflik substansial, dikonfirmasi ulang sebelum lanjut**:
`super_admin` yang sudah ada ternyata SUDAH berfungsi persis sebagai "catch-all full-access role" yang
menjadi alasan STOP di instruksi awal — dapat SEMUA permission di 13 method `seed*Permissions()` tanpa
kecuali. Dikonfirmasi ke Agung: rename in-place `super_admin`→`superadmin` (bukan tambah role catch-all
kedua terpisah), lalu buat role baru `administrator` (permission operasional identik — 40/40 sama persis
saat ini — beda cuma di masa depan kalau kapabilitas manage role/permission dibangun, `superadmin`
eksklusif dapat itu). Penamaan lowercase snake_case, konsisten dengan 8 role lain (bukan PascalCase seperti
draf awal instruksi). Migrasi nyata (bukan cuma edit seeder) me-rename baris role `super_admin` di DB
secara in-place (`UPDATE`, bukan drop+recreate) — `super_admin@boss.local` (user id 1) otomatis jadi
`superadmin` tanpa re-assignment manual, dikonfirmasi lewat `->can('nas.manage')` langsung setelah migrasi.

**Langkah 1** — kolom `referrers.commission_rate` (deprecated, akan digantikan rate table per-paket v0.9.3)
di-drop lewat migration baru, dicek dulu via grep tidak ada kode lain yang membacanya.

**Langkah 2 — CRUD Referrer**: REST API dulu (`ReferrerController`/`ReferrerService`), Livewire
`ReferrerIndex` (`/referrers`) konsumsi service yang sama (bukan HTTP internal ke API sendiri — pola yang
sudah baku di codebase ini). Create dengan 2 opsi: generate akun login (password acak 16 karakter,
ditampilkan SEKALI di layar dengan tombol salin, TIDAK dikirim otomatis lewat WhatsApp) atau tanpa akun
(bisa ditautkan/dibuatkan akun belakangan). User yang di-generate untuk Referrer sengaja TIDAK diberi role
Spatie apa pun — itu sendiri sudah cukup mencegah akses panel admin, di luar lapisan middleware.

**Langkah 3 — Portal Login Referrer**: route terpisah `/referrer/login` (HP+password, BUKAN lewat `/login`
Fortify yang terikat email), guard `web` yang sama dengan admin (pola yang sama seperti `reseller_users`).
Resolusi tenant untuk request guest (belum login) — `referrers.phone` cuma unik per-tenant, bukan global —
diselesaikan dengan query tanpa scope tenant secara alami (guest request, `TenantScope` cuma aktif kalau
`Auth::check()`), aman untuk deployment single-tenant-per-instance yang didokumentasikan berulang di
CLAUDE.md; kalau collision phone lintas-tenant (skenario SaaS masa depan) — ambil yang pertama + log
warning, pola defensif yang sama dengan `ResolveResellerContext`.

**Langkah 4 — Middleware pemisah akses, DITEMUKAN & DIPERBAIKI konflik serius sebelum diimplementasikan
persis seperti instruksi**: instruksi awal minta middleware admin cek "role Administrator ATAU Superadmin"
diterapkan ke SELURUH grup route admin — kalau diikuti persis, akan me-lockout 7 role staff lain
(`noc`/`customer_service`/`teknisi`/`billing`/`sales_internal`/`sales_freelance`/`finance`) dari SELURUH
panel admin, termasuk halaman yang memang sah mereka akses sehari-hari. Dikonfirmasi ulang ke Agung sebelum
lanjut: `admin.panel` akhirnya cek "punya permission Spatie apa pun (role atau langsung) ATAU keanggotaan
`reseller_users` aktif" — bukan daftar role hardcoded. Dua regresi NYATA lagi ditemukan lewat full test
suite saat membangun cek ini (bukan cuma dugaan): versi awal cuma cek `roles()->exists()`, ternyata
me-lockout test user yang permission-nya di-assign langsung tanpa role wrapper; versi kedua
(`getAllPermissions()`) masih me-lockout reseller owner/staff yang memang sengaja nol permission Spatie
(diotorisasi murni lewat `reseller_users`). `referrer.portal` (mirror-nya) menutup `/referrer-portal` —
hanya user dengan baris `Referrer` aktif yang tertaut lewat `user_id`.

**Langkah 5 — Portal Referrer, scope minimal**: profil (nama bisa diubah sendiri, HP read-only), daftar
pelanggan yang direferensikan (`Referrer::referrals()`, sudah ada dari v0.9.1, tidak ada logic query baru),
placeholder "Rekap Komisi — Akan tersedia di update berikutnya". Tidak ada logic komisi/rate/Titip apa pun
dibangun di sprint ini.

**Catatan untuk v0.9.6 nanti (didokumentasikan sekarang, TIDAK diimplementasikan apa pun di v0.9.2)**: aksi
self-service dari portal Referrer harus CREATE-ONLY — Referrer tidak boleh bisa edit/hapus record aksinya
sendiri, koreksi kesalahan hanya lewat entry adjustment baru oleh Administrator/Superadmin, bukan mengubah
record asli. Lihat CLAUDE.md untuk detail lengkap.

**Verifikasi**: full regression suite 842/842 hijau (37 test baru), Pint clean di semua file yang disentuh.
Diverifikasi nyata end-to-end lewat HTTPS dev server (`boss.bajastu.id`, bukan cuma test suite): buat
Referrer + akun login lewat `ReferrerService` nyata, login lewat `curl` dengan HP+password itu, redirect ke
`/referrer-portal` (200, semua 3 section tampil), sesi yang sama akses `/dashboard` admin → 403. Data uji
coba dibersihkan dari DB dev setelahnya.

**2 fix tambahan digabung ke branch yang sama sebelum closure (ditemukan saat testing manual, bukan scope
asli v0.9.2)**: (1) root routing `/` masih bawaan scaffold Laravel (`view('welcome')`, belum pernah diganti
sejak v0.1.0) — sekarang guest→`/login`, admin-eligible→`/dashboard`, Referrer murni→langsung
`/referrer-portal` (pakai rule yang sama persis dengan `EnsureAdminPanelAccess`, supaya tidak 403 dulu baru
redirect ulang); (2) tombol logout ditambahkan (dropdown profil di layout admin) — sekaligus menemukan gap
nyata bahwa logout portal Referrer (sudah ada sejak awal v0.9.2) salah arah ke `/login` admin begitu root
routing baru berlaku, karena Fortify cuma punya SATU target redirect logout global — diperbaiki dengan route
logout khusus `/referrer/logout`. Satu regresi lagi ditemukan & diperbaiki dari fix ini sendiri (collision
`x-data` Alpine dengan test halaman CPE). Detail lengkap di CLAUDE.md bagian yang sama. Regresi final:
847/847 test hijau, diverifikasi nyata end-to-end untuk seluruh 5 alur (guest/admin/referrer × login/root/
logout).

**Merged + tagged** — Agung memverifikasi manual lewat browser (8 akun demo, root routing, logout kedua sisi)
dan lolos; merge `--no-ff` ke `develop` lalu `main`, tag `v0.9.2` dibuat, di-push ke GitHub.

## v0.14.0 dipecah jadi sub-cluster v0.14.1-v0.14.7 (dikonfirmasi Agung saat v0.14.1 dimulai)

Modul "Profil Paket", terinspirasi MixRadius V3.2 — 4 lapis entity berlapis (Bandwidth → Grup Profil →
Profil Hotspot/Profil PPP), masing-masing punya dependency teknis ke yang sebelumnya, plus kemampuan baru
(RouterOS live-push) yang sebelumnya tidak ada sama sekali di codebase ini (`MikrotikScriptGenerator`
existing murni generate-once `.rsc`, bukan live API push — dikonfirmasi lewat investigasi sebelum sprint
ini dimulai). Dipecah jadi 7 sub-versi mengikuti pola yang sama dengan `v0.6.0`/`v0.7.0`:

**CLUSTER SELESAI & DI-TAG (2026-09-01).** Seluruh v0.14.1–v0.14.7 sudah merged ke `develop`/`main` dan
di-tag. Tag yang ada: `v0.14.1`, `v0.14.2` (mencakup revisi v0.14.2.1 RouterOS Live-Push start +
v0.14.2.2 Auto-Refresh Status Sync), `v0.14.3` (mencakup v0.14.3.1 Tipe Pemakaian IP Pool + Sidebar
"Profil Paket"), `v0.14.4` (+ 3 amendment inline: Field Kuota QuotaBase, Fix Address Pool/session-timeout,
Field NAS di atas Simpan), `v0.14.4.1` (Revisi Grup Profil — Interface/VLAN, PPPoE Server, Expired
Profile), `v0.14.5` (Profil PPP), **`v0.14.5.1`** (Revisi pesan error Bahasa Indonesia + Prioritas dropdown
1-8 — di-tag menyusul 2026-09-01, closure-nya sempat kelewat ~1 hari sehingga sempat terjadi split state
migration-jalan-tanpa-kode + bug 500 create Profil Hotspot/PPP; lihat baris v0.14.5.1 di tabel + CHANGELOG
untuk pelajarannya), `v0.14.7` (Rollout Produksi). v0.14.6 tidak punya tag tersendiri — selesai de-facto
(lihat baris v0.14.6 di bawah). Cluster tidak melibatkan migrasi pelanggan existing manapun.

- **v0.14.1 Bandwidth Profile** — fondasi, profil reusable upload/download min-max.
- **v0.14.2 IP Pool Pelanggan** — konsep BARU (beda dari `VpnIpPool` v0.6.2 yang untuk tunnel VPN).
- **v0.14.3 Grup Profil** — konfigurasi RADIUS group per-NAS, tipe Hotspot/PPP — masih data saja, belum ada
  live provisioning.
- **v0.14.4 Profil Hotspot** — paket voucher/token.
- **v0.14.5 Profil PPP** — paket bulanan, direncanakan jadi anchor Commission (v0.9.3, di-pause di v0.9.2).
- **v0.14.5.1 Revisi Pesan Error + Prioritas** — pesan validasi framework Bahasa Indonesia lintas cluster +
  `priority` jadi dropdown integer 1-8. Closure kelewat ~1 hari → split state (migration di DB dev tanpa
  kode di `main`) → create Profil Hotspot/PPP 500. Di-merge sebagai fix bug aktif; lihat CHANGELOG untuk
  pelajaran pencegahan.
- **v0.14.6 RouterOS Live-Push** — kemampuan baru push config live ke NAS asli. *Selesai de-facto* —
  pola live-push (Job async + kolom sync + lookup-by-comment + retry/backoff) sudah tergeneralisasi
  bertahap ke Grup Profil/Profil Hotspot/Profil PPP di v0.14.3–v0.14.5, tidak butuh sprint terpisah.
- **v0.14.7 Rollout Produksi — Verifikasi Kesiapan `test-x86-bajastu`** — BUKAN migrasi massal. Verifikasi
  terkontrol (Langkah 0 inventaris namespace + Langkah 1 uji tulis-lalu-hapus) bahwa NAS id=1 aman jadi
  target Profil Paket untuk pelanggan BARU. Uji lolos 2026-09-01: 0 gangguan ke 218 sesi aktif, 0 object
  existing berubah, router bersih 100% setelah cleanup. Detail: `docs/test-x86-bajastu-namespace-inventory.md`
  + CLAUDE.md bagian "v0.14.7 — test-x86-bajastu RESMI SIAP...". **295 pelanggan existing tetap di sistem
  lama, tidak dimigrasikan.**

**KONSTRAIN KRITIS, berlaku untuk SELURUH cluster v0.14.x, bukan cuma v0.14.1** — lihat `CLAUDE.md` bagian
"Cluster Profil Paket (v0.14.x) — Konstrain NAS Produksi" untuk governance note lengkap soal NAS mana yang
aman disentuh untuk testing (terutama krusial mulai v0.14.6, saat live-push RouterOS API mulai ada) —
WAJIB dibaca sebelum eksekusi sub-versi manapun di cluster ini.

## v0.14.1 — Bandwidth Profile (branch `v0.14.1-bandwidth-profile`, implementasi selesai, belum di-merge/tag)

Investigasi pra-sprint dulu (read-only) mengonfirmasi: tidak ada konsep bandwidth existing yang bentrok
(grep "bandwidth" di `app/Models`/`database/migrations` nihil), dan tidak ada helper Kbps/Mbps PHP yang
reusable — `window.pickBpsUnit` (v0.8.2) itu JS-only, basis bps (bukan Kbps), untuk pemilihan satuan chart
axis lintas-dataset, bukan format satu nilai — dibangun baru untuk kebutuhan ini.

**Tabel `bandwidth_profiles`**: `tenant_id` (FK NOT NULL), `name`, `upload_min`/`upload_max`/
`download_min`/`download_max` (integer, Kbps), `is_active`, timestamps, `soft_deletes`. Unique constraint
`(tenant_id, name)` dibuat sebagai **partial unique index** (`WHERE deleted_at IS NULL`) via `DB::statement`
— pola yang sama dengan `customer_contacts`' partial unique index (portable ke PostgreSQL maupun
SQLite/phpunit) — supaya nama yang sudah di-soft-delete bisa dipakai ulang.

**Konversi satuan Kbps/Mbps di layer form, bukan disimpan sebagai kolom terpisah** — Livewire
`BandwidthProfileIndex` punya pemilih satuan (Kbps/Mbps) murni untuk kenyamanan input; 4 nilai mentah
dikonversi ke Kbps (`round($nilai * 1000)` kalau Mbps) sebelum validasi/simpan. REST API (`/api/v1/
bandwidth-profiles`) selalu menerima/mengembalikan Kbps langsung, tidak tahu-menahu soal satuan input.
Model punya 4 accessor (`upload_min_display`, dst.) yang menampilkan >1000 Kbps sebagai Mbps.

**2 bug nyata ditemukan & diperbaiki lewat test suite, tidak diketahui dari review kode saja**:
1. **`formatKbps()` — `rtrim($string, '0')` memakan digit signifikan bilangan bulat.** Versi awal
   men-strip trailing `'0'` dari hasil `(string)` cast float untuk membuang padding desimal (`"1.50"` ->
   `"1.5"`) — tapi PHP's float-to-string cast SUDAH TIDAK PERNAH menghasilkan padding seperti itu
   (`(string)50.0` = `"50"`, bukan `"50.00"`), jadi rtrim itu justru memakan `"0"` yang signifikan dari
   bilangan bulat: `formatKbps(50000)` menghasilkan `"5 Mbps"`, bukan `"50 Mbps"`. Ditemukan lewat
   `BandwidthProfileApiTest::test_display_accessor_switches_to_mbps_above_1000_kbps` — diperbaiki dengan
   menghapus rtrim sepenuhnya (tidak diperlukan sama sekali).
2. **`Rule::unique()` tidak otomatis exclude baris soft-deleted.** Berbeda dari query Eloquent biasa,
   `Rule::unique(Model::class, kolom)` query langsung ke tabel raw, tidak lewat `SoftDeletingScope` — jadi
   nama yang sudah di-soft-delete tetap dianggap "sudah dipakai" selamanya, padahal partial unique index
   di level DB sudah mengizinkan reuse. Ditemukan lewat
   `test_a_soft_deleted_names_name_can_be_reused` — diperbaiki dengan menambahkan `->whereNull('deleted_at')`
   eksplisit di 4 tempat (Store/Update Request + 2 validasi inline Livewire).

**Permission**: `bandwidth_profiles.view`/`bandwidth_profiles.manage`, tier-admin-only (`superadmin`/
`administrator`, lewat `ADMIN_TIER_ROLES`/`giveToAdminTier()` dari v0.9.2) — tidak ada reseller_users
carve-out karena `BandwidthProfile` sengaja tidak punya `reseller_id` sama sekali (tenant-level saja untuk
sub-versi ini).

**Verifikasi**: full regression suite 864/864 hijau (17 test baru), Pint clean di semua file yang disentuh.
Diverifikasi nyata lewat `tinker` terhadap DB dev real: buat profile 50000 Kbps, `upload_max_display`
menghasilkan "50 Mbps" (bukan "5 Mbps" — bug sudah benar-benar hilang), soft-delete berfungsi
(`trashed()` true setelah delete). Data uji coba dibersihkan (`forceDelete()`) setelahnya.

**Merged + tagged** — diverifikasi manual Agung lewat browser (termasuk 2 putaran perbaikan tambahan: fix
duplikat trailing-space dan konfirmasi whitespace-tengah dipertahankan), merge `--no-ff` ke `develop` lalu
`main`, tag `v0.14.1` dibuat, di-push ke GitHub.

## v0.14.2 — IP Pool Pelanggan (branch `v0.14.2-customer-ip-pool`, implementasi selesai, belum di-merge/tag)

**Langkah 0 (investigasi pra-sprint, read-only) dilakukan dulu sebelum model apa pun dibuat** — grep
"IpPool"/"ip_pool" ulang mengonfirmasi satu-satunya konsep existing adalah `VpnIpPool` (v0.6.2, tunnel IP
pool antara NAS dan BOSS App sendiri — dipakai `VpnProvisioningService`/`VpnServer`) dan turunannya
(`VpnIpPoolStatus`, `VpnIpPoolExhaustedException`) — tidak ada konsep IP pool pelanggan sama sekali,
`CustomerIpPool` genuinely baru. Struktur `App\Models\Nas` dikonfirmasi ulang masih sama seperti investigasi
sebelumnya (plus relasi `oltDevices()` yang ditambahkan saat hotfix v0.9.2.1).

**Tabel `customer_ip_pools`**: `tenant_id` (FK NOT NULL), `nas_id` (FK ke `nas`, NOT NULL,
`restrictOnDelete()` — sebuah IP pool pelanggan tidak masuk akal tanpa NAS fisik yang menaunginya, dan
menghapus NAS yang masih punya pool harus jadi tindakan eksplisit, bukan cascade diam-diam), `name`,
`network_address` (CIDR string), `gateway_ip`, `range_start`/`range_end`, `dns_primary`/`dns_secondary`
(nullable), `is_active`, timestamps, `soft_deletes`. Unique constraint **`(nas_id, name)`** — bukan
`(tenant_id, name)` seperti `bandwidth_profiles` — sebagai partial unique index (`WHERE deleted_at IS
NULL`), sama pola dengan v0.14.1: dua NAS berbeda boleh masing-masing punya pool bernama sama, tapi satu
NAS tidak boleh punya dua pool aktif dengan nama sama.

**Validasi berlapis, "dasar, tidak terlalu ketat" sesuai instruksi sprint**:
1. `range_start`/`range_end`/`gateway_ip` harus IP valid (rule `ip` bawaan Laravel); `range_end >=
   range_start` dicek numerik via `ip2long()` (equal diizinkan — pool 1 alamat tetap valid).
2. `gateway_ip`/`range_start`/`range_end` harus jatuh di dalam `network_address` (network..broadcast
   inklusif — `CustomerIpPoolService::ipWithinCidr()`, sengaja LEBIH LONGGAR dari
   `CidrRange::usableHostAddresses()` yang punya konsep "usable host" ketat untuk keperluan VPN — tidak
   dipakai ulang di sini karena memang kebutuhan yang berbeda).
3. **Overlap check antar pool di NAS yang sama** — `CustomerIpPool::overlapsRange()` (murni
   perbandingan in-memory, `startA <= endB && startB <= endA`) dipanggil per kandidat oleh
   `CustomerIpPoolService::overlapsExistingRange()`, yang query semua pool aktif (belum soft-delete) di
   `nas_id` yang sama. Range identik di NAS BERBEDA tidak dianggap overlap — scoped per-NAS, bukan global.
4. `name` unik per NAS (lihat di atas) — pool dengan nama sama **DIIZINKAN** di NAS berbeda, ditolak kalau
   NAS sama, keduanya dibuktikan lewat test terpisah per instruksi sprint ("bukan cuma tolak semua").

**Gotcha nyata ditemukan sebelum menulis test, dari factory pattern existing, bukan kode baru**:
`OltDeviceFactory` (v0.8.1) menaruh closure `tenant_id` SEBELUM `nas_id` di array `definition()` — closure
tenant_id membaca `$attributes['nas_id']` yang, pada urutan itu, MASIH berupa `NasFactory` instance yang
belum resolve (Laravel resolve closure attribute berurutan sesuai posisi array — key yang lebih dulu
dideklarasikan sudah resolved final saat closure key berikutnya jalan, key SESUDAHNYA masih raw). Dikonfirmasi
langsung: `OltDevice::factory()->create()` tanpa override `nas_id` eksplisit **error nyata**
("Object of class NasFactory could not be converted to string"). `CustomerContactFactory` (urutan
`customer_id` SEBELUM `tenant_id`) sudah benar dan dikonfirmasi bekerja. `CustomerIpPoolFactory` dibuat
dengan urutan yang benar (`nas_id` sebelum `tenant_id`) — dikonfirmasi `CustomerIpPool::factory()->create()`
bare (tanpa override) bekerja tanpa error. `OltDeviceFactory`'s existing bug TIDAK diperbaiki di sini —
di luar scope sprint ini, hanya dicatat supaya tidak tercopy ke factory baru manapun ke depannya.

**Permission**: `customer_ip_pools.view`/`customer_ip_pools.manage`, tier-admin-only, sama posisi persis
dengan `bandwidth_profiles.*` (tidak ada carve-out `reseller_users` — `CustomerIpPool` sengaja tidak punya
kolom `reseller_id` sendiri di sub-versi ini, meskipun `nas_id`-nya bisa menunjuk NAS milik reseller).

**Sidebar**: link "IP Pool Pelanggan" ditambahkan tepat setelah "Bandwidth Profile" di section "Network" —
per instruksi eksplisit supaya tidak mengulang insiden v0.14.1 (link sempat lupa ditambahkan, ternyata
gap permission-seeding, bukan bug kode, tapi checklist ini tetap ditambahkan sebagai pencegahan).

**Verifikasi**: full regression suite 906/906 hijau (33 test baru — 19 API + 13 Livewire + 1 dari kerja
lain di branch ini), Pint clean di semua file yang disentuh (2 isu style ditemukan & diperbaiki otomatis:
`array_indentation` di `CustomerIpPoolFactory`, spasi operator di `routes/web.php`). Dikonfirmasi manual
lewat `tinker` terhadap DB dev real sebelum test suite ditulis: factory bare `create()` bekerja,
`overlapsExistingRange()` benar untuk kasus overlap dan non-overlap, `ipWithinCidr()` benar untuk IP di
dalam/luar CIDR.

**Belum di-merge/tag** — menunggu verifikasi manual Agung lewat browser sebelum `git merge --no-ff` ke
`develop`/`main` dan tag `v0.14.2`.

## v0.14.2.1 — RouterOS Live-Push, dimulai dari IP Pool (branch `v0.14.2-customer-ip-pool`, implementasi selesai, belum di-merge/tag)

**Dimajukan dari rencana semula v0.14.6** — kemampuan live-push RouterOS API pertama di codebase ini,
sengaja dimulai dari `CustomerIpPool` (entity paling sederhana di cluster) dulu, bukan mesin generik untuk
semua entity Profil Paket sekaligus, per instruksi eksplisit.

**Langkah 0 (investigasi)**: `App\Services\Network\Contracts\RouterOsGateway` dikonfirmasi hanya punya 4
method sempit (`ping`, `pingHost`, `provisionApiUser`, `currentWireguardEndpointPort`) — tidak ada method
generic untuk eksekusi command API sembarang, jadi 2 method baru (`syncIpPool`/`removeIpPool`) ditulis
mengikuti pola per-call `Client`/`Query` yang sama persis dengan method existing. Kredensial NAS
`ro-hotspot.bajastu.id` (`api_username`/`api_password` real) dikonfirmasi VALID dan punya akses WRITE
(`/user/group/print` menunjukkan user `boss-apps` di grup `full`, bukan grup restricted `boss-app-api` —
kredensial admin lama, bukan dedicated API user, cukup untuk operasi tulis `/ip pool` sprint ini).

**Kolom baru di `customer_ip_pools`**: `mikrotik_sync_status` (string, cast ke enum
`App\Enums\MikrotikSyncStatus`: `pending`/`synced`/`failed`, default `pending`), `mikrotik_synced_at`
(nullable timestamp), `mikrotik_sync_error` (nullable text).

**Push async lewat Job, tidak pernah blocking** — `CustomerIpPoolService::create()`/`update()`/`delete()`
mendispatch `App\Jobs\PushCustomerIpPoolToMikrotikJob`/`RemoveCustomerIpPoolFromMikrotikJob` (by id, di-fetch
ulang fresh di `handle()` — pola sama dengan `SendWhatsappMessageJob`) SETELAH baris sudah commit ke DB.
`update()`/`resync()` reset status ke `Pending` secara SYNCHRONOUS sebelum job jalan, supaya badge tidak
menampilkan status basi. Retry: `tries=3`, backoff 30s/2min/5min (jadwal sama persis dengan
`SendWhatsappMessageJob`, dipakai ulang bukan diciptakan baru).

**Command RouterOS**: `/ip pool print/add/set/remove`, lookup lewat `comment` stabil
(`CustomerIpPool::mikrotikComment()`, `"BOSS App - Customer IP Pool #{id}"`) — BUKAN lewat `name`, supaya
rename pool di BOSS App meng-update object router yang sama, bukan bikin duplikat orphan. Hanya object pool
itu sendiri yang di-push sub-versi ini — `gateway_ip`/`dns_primary`/`dns_secondary`/`network_address`
tersimpan di `boss_db` untuk dipakai sub-versi selanjutnya (Grup Profil/Profil Hotspot/Profil PPP), tapi
`/ip pool` RouterOS sendiri memang cuma pernah punya `name`+`ranges`.

**Bug nyata ditemukan sebelum sempat dijalankan**: docblock awal `RemoveCustomerIpPoolFromMikrotikJob`
menulis `range_*/mikrotikComment()` dalam prosa — `range_*/mikrotikComment` mengandung `*/` literal yang
menutup komentar PHP secara prematur, `php -l` langsung menangkap parse error. Kelas bug yang sama persis
dengan yang sudah didokumentasikan di CLAUDE.md bagian "Infra Tunnel IP Block" (soal komentar `.rsc`
Mikrotik) — kali ini versi PHP docblock. Diperbaiki dengan reword menghindari pola `range_*`; semua file
baru lain di-grep ulang untuk pola sama, bersih.

**Test**: tidak pernah panggil router asli di test suite otomatis — `RouterOsGateway` di-bind ke fake
implementation (pola sama seperti `NasServiceTest`/`OltDeviceServiceTest`/
`NasApiUserProvisioningServiceTest` — ke-6 fake class di file-file itu perlu ditambah 2 method no-op baru
begitu interface bertambah). Logic retry/release Job diuji lewat `withFakeQueueInteractions()`
(`assertReleased(delay: ...)`/`assertNotReleased()`, `attempts` bisa di-set manual) — bukan lewat koneksi
queue asli.

**Verifikasi manual REAL, end-to-end, terhadap `ro-hotspot.bajastu.id` — SEMUA 4 langkah benar-benar
dieksekusi, bukan didelegasikan ke Agung**:
1. **Push**: resync pool "Parent-10Mbps" (id=12, pool nyata dari screenshot Agung) — dikonfirmasi absen di
   `/ip pool print` sebelum, muncul sesudah dengan `name`/`ranges`/`comment` yang benar.
2. **Edit**: ubah `range_end`, dikonfirmasi `.id` router yang SAMA ter-update (bukan entry baru).
3. **Simulasi gagal + retry**: `nas.api_port` NAS ini (bukan router-nya) di-set sementara ke port tertutup
   — sync gagal dengan error nyata ("Connection refused"), status tetap `Pending` (bukan langsung `Gagal`,
   karena masih mid-retry). Port dikembalikan SEBELUM retry 30s berikutnya jalan — retry otomatis berhasil
   sendiri (`Synced`, error terhapus) — bukti mekanisme retry bekerja nyata, bukan cuma di test.
4. **Delete**: pakai pool throwaway terpisah (bukan "Parent-10Mbps" milik Agung, supaya tidak menghapus data
   uji cobanya) — dikonfirmasi muncul di router setelah create, lalu genuinely hilang dari
   `/ip pool print` setelah `CustomerIpPoolService::delete()`. Row throwaway di `boss_db` di-force-delete
   setelahnya; "Parent-10Mbps" dibiarkan utuh, sekarang genuinely `Synced` di router asli.

`test-x86-bajastu` **tidak disentuh sama sekali** selama sprint ini.

**Regresi**: full suite 920/920 hijau (14 test baru: 11 di `CustomerIpPoolMikrotikSyncTest` + 2 di
`CustomerIpPoolIndexLivewireTest` + 1 di `CustomerIpPoolApiTest`), Pint clean di semua file yang disentuh
(4 isu style pre-existing di 4 file fake-gateway test ditemukan & diperbaiki otomatis:
`class_attributes_separation`).

**Belum di-merge/tag** — menunggu verifikasi manual Agung lewat browser (termasuk cek visual bahwa
"Parent-10Mbps" benar-benar muncul di router lewat Winbox-nya sendiri) sebelum `git merge --no-ff` ke
`develop`/`main`. Karena ini bagian dari branch `v0.14.2-customer-ip-pool` yang sama, kemungkinan akan
digabung sebagai satu closure dengan v0.14.2 sendiri — tunggu instruksi eksplisit.

## v0.14.2.2 — Auto-Refresh Status Sync Router (branch `v0.14.2-customer-ip-pool`, implementasi selesai, belum di-merge/tag)

**Bug UX ditemukan Agung**: setelah push RouterOS live-push (v0.14.2.1, job async), badge "Sync Router" di
`/customer-ip-pools` tetap tampil "Pending" sampai user reload manual browser, meski job sudah selesai di
belakang layar dalam hitungan detik.

**`wire:poll.5s="$refresh"` kondisional, bukan interval tetap** — `render()` menghitung `hasPendingSync`
dari `$pools` (koleksi yang sudah di-fetch untuk halaman saat ini — bukan query terpisah) via `->contains()`
mencari status `Pending`. Blade menaruh atribut `wire:poll.5s="$refresh"` di `<div>` root hanya kalau
`$hasPendingSync` true — begitu semua baris di halaman yang sedang ditampilkan sudah `Synced`/`Gagal`,
render berikutnya (dipicu oleh poll itu sendiri, atau interaksi lain apa pun) meniadakan atribut tersebut
dari HTML, dan mekanisme polling Livewire (terikat ke KEBERADAAN atribut di DOM) berhenti sendiri — pola
resmi yang didokumentasikan Livewire untuk "conditional polling", bukan `setInterval` custom.

**Tombol "Muat Ulang"** — `wire:click="$refresh"` di sebelah kolom search/filter, AJAX Livewire biasa
(action bawaan `$refresh`, tidak perlu method baru), tidak pernah memicu navigasi/reload halaman penuh.

**Tidak ada `wire:loading` yang perlu dikecualikan** — dicek dulu via grep sebelum menulis kode apa pun:
komponen ini memang belum punya indikator loading sama sekali di manapun, jadi tidak ada elemen yang akan
"berkedip" akibat polling 5 detik.

**Verifikasi nyata terhadap live HTTPS server, bukan cuma test suite** — job push yang sudah dibangun di
v0.14.2.1 ternyata terlalu cepat (~1 detik) untuk ditangkap dalam status `Pending` lewat race timing HTTP
biasa, jadi logic RENDER (bagian yang genuinely baru/berisiko di sub-versi ini) diverifikasi terpisah dari
timing job: status dipaksa `Pending` lewat `tinker` (tanpa dispatch job baru), halaman asli di-reload lewat
`curl` terautentikasi — `wire:poll.5s="$refresh"` genuinely muncul di HTML; status dikembalikan `Synced`,
reload lagi — atribut genuinely hilang. Kedua arah dikonfirmasi terhadap render PHP asli, bukan cuma
`Livewire::test()`.

**Temuan tak terduga selama verifikasi, dilaporkan apa adanya**: pool nyata "Parent-10Mbps" milik Agung
ditemukan sudah soft-delete di tengah sesi verifikasi ini — bukan dihapus oleh sesi ini sendiri (tidak ada
satu pun tool call ke pool id=12 yang menghapusnya), sangat mungkin Agung sendiri menguji tombol "Hapus"
di UI asli secara paralel. Entry-nya di router juga genuinely hilang — bukti tambahan pipeline
`RemoveCustomerIpPoolFromMikrotikJob` (v0.14.2.1) bekerja benar di pemakaian nyata independen, bukan cuma
saat dipicu sesi ini sendiri. Tidak dipulihkan sepihak (soft-delete, bisa dipulihkan Agung sendiri kalau
tidak disengaja).

**Regresi**: 5 test baru di `CustomerIpPoolIndexLivewireTest` (poll present saat ada baris pending, poll
absent saat semua resolved, poll berhenti begitu baris terakhir resolve, tombol Muat Ulang ter-wire benar,
refresh manual mengambil perubahan status dari luar komponen), Pint clean.

**Belum di-merge/tag** — bagian dari branch `v0.14.2-customer-ip-pool` yang sama dengan v0.14.2/v0.14.2.1,
menunggu instruksi eksplisit soal penggabungan closure.

## v0.14.3 — Grup Profil (branch `v0.14.3-grup-profil`, merged + tagged `v0.14.3`)

Sub-versi ketiga cluster "Profil Paket". Tabel `network_profile_groups` — template profil RADIUS/Mikrotik
per-NAS (tipe Hotspot/PPP), terikat ke `CustomerIpPool` (v0.14.2) dari NAS yang SAMA. Dipakai mulai
v0.14.4/v0.14.5 (Profil Hotspot/Profil PPP) sebagai referensi — sub-versi ini murni membangun template-nya,
belum ada pelanggan yang dikaitkan ke sini.

**Langkah 0 — 2 temuan arsitektural nyata, keduanya diputuskan eksplisit oleh Agung sebelum kode push
ditulis:**

1. **`/ip hotspot user profile` TIDAK punya field `address-pool`/`dns-server`/`parent-queue` sama sekali**
   — dikonfirmasi empiris langsung ke router asli (`/ip/hotspot/user/profile/print` field aslinya cuma
   `idle-timeout`/`shared-users`/`mac-cookie-timeout` dll). Pool IP client Hotspot di RouterOS sebenarnya
   terikat ke object SERVER `/ip hotspot` itu sendiri (scoped ke interface), bukan profil bernama yang bisa
   dipakai ulang — beda total dari `/ppp profile` yang memetakan bersih ke skema `NetworkProfileGroup`
   (`remote-address=`/`dns-server=`/`parent-queue=`, semua dikonfirmasi field asli lewat round-trip
   add/set/remove nyata). **Keputusan Agung**: tolak push tipe Hotspot dengan pesan error jelas kalau NAS
   belum punya minimal 1 `/ip hotspot` server (`System > Hotspot Setup` — keputusan infra asli admin
   router, tidak dibuat otomatis oleh BOSS App) — kalau sudah ada, live-push update `address-pool=` server
   itu ke pool yang direferensikan. **Tidak ada object `/ip hotspot user profile` yang dibuat sama sekali**
   untuk tipe ini. **Tidak ada aksi hapus di router untuk tipe Hotspot saat delete** — mengosongkan
   `address-pool` server yang lifecycle-nya bukan milik BOSS App berisiko memutus client aktif nyata; hanya
   baris `boss_db` dan `radgroupreply` yang dibersihkan. Kegagalan "belum ada Hotspot Server" diperlakukan
   PERMANEN (langsung `Gagal`, tanpa retry 3x — retry tidak bisa membuat server muncul), beda dari semua
   kegagalan push lain di codebase ini yang selalu dianggap berpotensi transient.
2. **`radgroupcheck`/`radgroupreply`/`radusergroup` dikonfirmasi 0 baris, 0 referensi kode di manapun**
   sebelum sprint ini — pola established (331 pelanggan PPPoE real bermigrasi) adalah `Framed-Pool` per-user
   langsung di `radreply`, bukan lewat tabel grup. **Keputusan Agung, membalik rekomendasi default awal
   investigasi ini**: mulai tulis ke `radgroupreply` juga (`radgroupcheck`/`radusergroup` sengaja TIDAK
   diisi — belum ada atribut CHECK per-grup yang bermakna di level abstraksi ini, dan `radusergroup` butuh
   konsep pelanggan individual yang belum dimiliki `NetworkProfileGroup`, ditunda ke v0.14.4/v0.14.5).
   `NetworkProfileGroupService::writeRadiusGroupReply()` menulis ulang (delete-lalu-insert, idiom "rewrite
   wholesale" yang sama dengan `chap-secrets`) semua baris untuk `GroupName = "boss-grup-profil-{id}"` — tipe
   PPP meniru PERSIS 3 atribut per-user yang sudah ada (`Service-Type=Framed-User`, `Framed-Protocol=PPP`,
   `Framed-Pool:=<nama_pool>`); tipe Hotspot dapat `Service-Type=Login-User` (nilai konvensional RFC 2865
   untuk sesi web-auth) + `Framed-Pool` saja. **Sengaja SYNCHRONOUS, bukan queued** — `radius_db` koneksi
   Postgres lokal yang reliable, beda kelas dengan panggilan jaringan nyata ke router jauh. Baris-baris ini
   BELUM berdampak nyata ke autentikasi RADIUS manapun — belum ada yang menulis `radusergroup` yang
   mengaitkan pelanggan ke `GroupName` ini (ditunda ke v0.14.4/v0.14.5).

**Bug nyata #1, ditemukan lewat `information_schema`, bukan diasumsikan dari teks DDL `schema.sql`**:
kolom `radgroupcheck`/`radgroupreply`/`radusergroup` ditulis mixed-case di `schema.sql` (`GroupName` dll)
tapi PostgreSQL melipat identifier UNQUOTED ke lowercase saat CREATE TABLE — kolom aslinya
`groupname`/`attribute`/`value`. Query builder Laravel men-double-quote nama kolom (case-sensitive), jadi
`->where('GroupName', ...)` genuinely gagal "column does not exist". Ditemukan langsung di percobaan
`create()` pertama, bukan dari test unit (koneksi SQLite test terisolasi tidak melipat identifier dengan
cara yang sama seperti Postgres).

**Bug nyata #2, ditemukan lewat verifikasi manual, bukan test unit**: `restrictOnDelete()` FK
`customer_ip_pools` cuma memblokir HARD delete, tidak pernah SOFT delete (soft-delete cuma `UPDATE
deleted_at`) — jadi `NetworkProfileGroup` bisa berakhir mereferensikan pool yang sudah soft-deleted lewat 2
jalur independen: (a) `Rule::exists()` tanpa `whereNull('deleted_at')` tetap menerima id pool yang sudah
soft-deleted saat create, (b) pool yang valid saat create bisa di-soft-delete BELAKANGAN, sepenuhnya
independen. Keduanya crash `writeRadiusGroupReply()` (akses property `->name` di objek null). Diperbaiki di
4 tempat: `whereNull('deleted_at')` ditambahkan ke `Rule::exists()` kedua FormRequest; cross-check NAS-sama
di kedua FormRequest DAN komponen Livewire beralih dari `withoutGlobalScopes()` ke `find()` scoped biasa
(otomatis exclude soft-deleted) dan sekarang menolak eksplisit hasil null — krusial, cek di
`UpdateNetworkProfileGroupRequest` tetap jalan walau `customer_ip_pool_id` TIDAK dikirim di request (fallback
ke nilai tersimpan grup), jadi edit field lain pun tetap gagal bersih, bukan crash; `writeRadiusGroupReply()`
sendiri dapat null-check defensif (log warning + skip) sebagai lapis terakhir. Ditemukan nyata saat
verifikasi Langkah 3 — pool yang dipakai ("Parent-10Mbps") ternyata sudah di-soft-delete independen oleh
pengujian UI Agung sendiri secara paralel (lihat bagian v0.14.2.2 di atas) — persis skenario (b), bukan edge
case rekaan.

**Gotcha dari v0.14.2 terulang**: urutan atribut `NetworkProfileGroupFactory` (`nas_id` sebelum
`customer_ip_pool_id` sebelum `tenant_id`) — pola yang sama persis dengan `CustomerIpPoolFactory`.

**Form Livewire**: NAS dulu → dropdown IP Pool ter-filter cuma milik NAS itu (`updatedNasId()` reset
seleksi) → Tipe (Hotspot/PPP) → DNS/parent queue. Sidebar link tepat setelah "IP Pool Pelanggan".
Auto-refresh (v0.14.2.2) dipakai ulang persis, tidak dibangun ulang.

**Verifikasi manual REAL, end-to-end, terhadap `ro-hotspot.bajastu.id` saja, semua dieksekusi langsung**:
- **Push PPP**: grup tipe PPP nyata mereferensikan pool aktif NAS ini (`Hotspot-10Mbps`) — dikonfirmasi
  muncul sebagai `/ppp profile` baru dengan `remote-address`/`dns-server`/`parent-queue`/comment benar.
- **Edit PPP**: hapus `parent_queue`/`dns_secondary` — `.id` router yang SAMA ter-update di tempat.
- **Delete PPP**: dikonfirmasi genuinely hilang dari `/ppp profile print`.
- **Precondition Hotspot**: grup tipe Hotspot nyata — gagal LANGSUNG (bukan setelah 3x retry) dengan pesan
  persis sesuai desain, karena `/ip hotspot print` NAS ini genuinely kosong. Jalur sukses (server Hotspot
  sudah ada) TIDAK dieksekusi nyata — sesuai keputusan Agung, membuat server adalah tugas admin router,
  bukan tugas sesi ini — dicover lewat mocked test di `NetworkProfileGroupMikrotikSyncTest`.
- **Gotcha infra nyata di tengah verifikasi**: `boss-worker` (proses queue-worker jangka panjang) masih
  memuat class `RouterOsApiGateway` LAMA di memori dari sebelum method baru ditulis — push pertama gagal
  "Call to undefined method", diperbaiki dengan `docker compose restart boss-worker` (definisi class PHP
  di-load sekali saat proses mulai, worker jangka panjang tidak otomatis memuat ulang kode yang berubah).

`test-x86-bajastu` tidak disentuh sama sekali. Semua artifact test (grup + baris `radgroupreply`-nya)
di-force-delete setelahnya; `/ppp profile` router kembali ke 4 entry aslinya.

**Regresi**: full suite 970/970 hijau (45 test baru khusus Grup Profil: 21 API + 18 Livewire + 9 Job/
RouterOS sync — plus beberapa dari perbaikan bug soft-delete-pool), Pint clean di semua file yang disentuh
(2 isu style pre-existing ditemukan & diperbaiki otomatis di `routes/api.php`/`routes/web.php`: urutan
import, spasi operator).

**Merged + tagged `v0.14.3`** — diverifikasi manual Agung lewat browser, lolos.

## v0.14.4 — Profil Hotspot (branch `v0.14.4-profil-hotspot`, merged + tagged `v0.14.4`)

Sub-versi keempat cluster "Profil Paket" — paket voucher/token Hotspot (harga modal/jual/promo, PPN, skema
Unlimited/Limited dengan TimeBase/QuotaBase, link Bandwidth Profile v0.14.1 + Grup Profil v0.14.3, masa
aktif, periode login hari+jam). 3 amendment digabung ke branch yang sama sebelum tag (field Kuota untuk
QuotaBase, fix Address Pool tidak ter-set + `session-timeout`, field NAS + tombol Simpan disabled di 3
form) — lihat `CLAUDE.md` bagian "Profil Hotspot" dan turunannya untuk detail teknis penuh masing-masing
amendment; tidak diulang di sini supaya tidak dobel dengan sumber kebenaran teknisnya.

## v0.14.4.1 — Revisi Grup Profil: Interface/VLAN, PPPoE Server, Expired Profile (branch `revisi-grup-profil-interface-pppoe-server`, merged + tagged `v0.14.4.1`)

Revisi/perluasan di atas `network_profile_groups` (v0.14.3) — bukan sub-versi cluster "Profil Paket" yang
berdiri sendiri, makanya nomornya bukan `v0.14.8` — dibangun setelah `v0.14.4` sempat ditag, dari titik
`main` di tag itu persis.

**Kenapa `v0.14.4.1`, bukan `v0.14.3.1`**: label `v0.14.3.1` sudah lebih dulu dipakai (commit `2d94188`,
folded ke tag `v0.14.3` itu sendiri, bukan tag terpisah) untuk fitur lain sama sekali ("Tipe Pemakaian IP
Pool + Sidebar Profil Paket") — memakainya ulang untuk revisi ini akan menabrak riwayat commit yang sudah
ada. Pola penomoran yang dipakai justru sama seperti `v0.9.2.1`: patch di atas tag TERAKHIR `main` saat
sub-versi ini dimulai (`v0.14.4`), bukan berdasarkan tabel database mana yang paling banyak disentuh.
Keputusan ini dikonfirmasi eksplisit oleh Agung sebelum tag dibuat, bukan diputuskan sepihak.

**Isi**: `RouterOsGateway::listInterfaces()` (baca `/interface print` NAS, read-only, tanpa create VLAN
baru) untuk dropdown Interface/VLAN di form Grup Profil (hanya Tipe=PPP); `syncPppoeServer()`/
`removePppoeServer()` push/hapus `/interface/pppoe-server/server` dengan `default-profile` = nama
`/ppp profile` Grup Profil itu sendiri — menjawab pertanyaan lama soal fungsi `/ppp profile` "bare" Grup
Profil (itulah Default Profile PPPoE Server). Fitur baru "Profil Pelanggan Expired" per NAS
(`nas.expired_ip_pool_id`, modal di `/nas`, push `/ppp profile` fallback tanpa rate-limit lewat
`PushExpiredProfileToMikrotikJob`/`RemoveExpiredProfileFromMikrotikJob`). Detail teknis penuh — termasuk
bug `Nas::$fillable` yang ketahuan dari test sendiri sebelum sempat dipakai nyata, dan investigasi UI
lanjutan yang menemukan field-nya sengaja tersembunyi untuk Tipe=Hotspot (bukan bug) — ada di `CLAUDE.md`
bagian "Revisi Grup Profil — Interface/VLAN, PPPoE Server, Expired Profile" dan "Verifikasi UI: Interface/
VLAN & Expired Profile".

Diverifikasi nyata end-to-end terhadap `ro-hotspot.bajastu.id` saja (`test-x86-bajastu` tidak disentuh),
lalu diverifikasi manual UI oleh Agung lewat browser sungguhan — lolos penuh (dropdown Interface/VLAN,
PPPoE Server binding, teks klarifikasi Hotspot, modal Profil Expired).

**Merged + tagged `v0.14.4.1`**.

## v0.14.5 — Profil PPP (branch `v0.14.5-profil-ppp`, merged + tagged `v0.14.5`)

Sub-versi kelima cluster "Profil Paket" — paket bulanan PPPoE, setara Profil Hotspot (v0.14.4) tapi untuk
pelanggan PPP. Branch dibuat dari `main` di titik tag `v0.14.4.1` (dikonfirmasi langsung lewat `git log`/
`git tag`, bukan diasumsikan) — branch `v0.14.5-profil-ppp` yang sebelumnya sempat dibuat untuk investigasi
Langkah 0 saja (nol commit di luar `main` lama) dihapus dan dibuat ulang dari titik terkini, karena sudah
basi 3 commit di belakang `main` (mendahului `v0.14.4.1`).

**Arsitektur (dikonfirmasi sebelum kode ditulis)**: setiap Profil PPP push `/ppp profile` BARU/TERPISAH ke
router — bukan numpuk ke `/ppp profile` milik Grup Profil induknya. `local-address`/`dns-server`/
`parent-queue` DIWARISI dari Grup Profil dan di-resolve LIVE setiap push (bukan disalin sekali — reuse pola
yang sama dengan Profil Hotspot mewarisi `address-pool`); `rate-limit` dari Bandwidth Profile sendiri,
`session-timeout` dari Masa Aktif sendiri (SELALU ada — beda dari Profil Hotspot yang opsional lewat toggle
Unlimited/Limited, paket bulanan PPP selalu punya durasi nyata). `/ppp profile` MENDUKUNG `comment`
(dikonfirmasi live) — dipakai pola lookup-by-comment yang sudah teruji di CustomerIpPool/NetworkProfileGroup,
BUKAN workaround `mikrotik_profile_name` yang terpaksa dipakai HotspotPackage (itu cuma perlu karena
keterbatasan spesifik `/ip hotspot user profile` yang menolak `comment`, tidak berlaku di sini).

**Risiko collision nama — inti alasan sub-versi ini punya lapisan validasi ekstra**: nama `/ppp profile`
yang di-generate Profil PPP WAJIB dijamin tidak bentrok dengan nama `/ppp profile` milik Grup Profil MANAPUN
di NAS yang sama (keduanya push ke namespace `/ppp profile` yang sama di router meski beda tabel di BOSS
App, dan namespace itu di-scope per-NAS bukan per-Grup-Profil). `PppPackage::collidesWithExistingName()`
(method statis pada model, query lintas `network_profile_groups` DAN `ppp_packages` di-scope `nas_id`,
mengecualikan baris sendiri saat edit) dipanggil identik dari `Store`/`UpdatePppPackageRequest::
withValidator()` DAN `PppPackageIndex` (Livewire) — sama pola "validasi cross-entity di layer validasi, bukan
di Service" yang sudah mapan di codebase ini.

**`RouterOsGateway::syncPppProfile()` diperluas lagi** — 2 parameter trailing baru, `$rateLimit`/
`$sessionTimeout` (default `null`), dikonfirmasi live terhadap `ro-hotspot.bajastu.id`: `rate-limit`
menerima format `"{kbps}k/{kbps}k"` yang sama persis dengan `/ip hotspot user profile` (v0.14.4);
`session-timeout` menerima suffix waktu m/h/d yang sama persis (RouterOS menormalisasi tampilan readback —
mis. `"30d"` yang dikirim terbaca kembali sebagai `"4w2d"`, durasi sebenarnya tidak berubah). `HotspotDurationUnit`
(enum, `App\Enums`) DIPAKAI ULANG untuk `active_duration_unit` Profil PPP — bukan `PppDurationUnit` baru —
karena logika konversinya (suffix m/h/d, tanpa bulan native, aproksimasi 30 hari/bulan) identik dan sudah
diverifikasi empiris sekali di v0.14.4, dikonfirmasi ulang berlaku sama persis di `/ppp profile` lewat live
test segar sub-versi ini. Perluasan signature ini mengharuskan pembaruan mekanis di 13 file fake
`RouterOsGateway` di test suite (interface + parameter opsional baru, PHP mewajibkan signature cocok) —
regresi penuh dijalankan ulang setelahnya untuk memastikan tidak ada yang rusak sebelum lanjut menulis kode
baru.

**Tabel `ppp_packages`** — TIDAK ada `profile_type`/`limit_type`/`quota_*`/`show_in_voucher_form` (konsep
Unlimited/Limited/TimeBase/QuotaBase murni milik Hotspot, paket bulanan PPP tidak pakai ini sama sekali) —
`active_duration_value`/`active_duration_unit` NOT NULL (selalu wajib, bukan nullable seperti Hotspot).
Unique index `(network_profile_group_id, name)` cuma baseline per-parent (pola sama HotspotPackage) — bukan
penjaga collision sesungguhnya, itu tugas `collidesWithExistingName()` di layer validasi (lihat di atas).

**Diverifikasi manual REAL, end-to-end, terhadap `ro-hotspot.bajastu.id` saja, semua dieksekusi langsung**:
- **Push**: Profil PPP nyata mereferensikan Grup Profil `#11` ("test-10Mbps-HomeFixed") + Bandwidth Profile
  "10Mbps" (15000k/15000k) + Masa Aktif 1 bulan — dikonfirmasi muncul sebagai `/ppp profile` BARU
  (`BOSS-TEST-PPPPKG-DELETE-ME`, comment `BOSS App - PPP Package #1`) yang GENUINELY TERPISAH dari
  `/ppp profile` Grup Profil induknya sendiri (`test-10Mbps-HomeFixed`, comment `BOSS App - Network Profile
  Group #11` — keduanya hidup berdampingan di router, tidak saling menimpa). Field lengkap benar:
  `remote-address=Hotspot-10Mbps` (pool warisan Grup Profil), `dns-server=1.1.1.1` (warisan Grup Profil),
  `rate-limit=15000k/15000k` (dari Bandwidth Profile), `session-timeout=4w2d` (30 hari, dari Masa Aktif 1
  bulan).
- **Edit**: ubah Masa Aktif ke 2 bulan, push ulang — `.id` router yang SAMA ter-update di tempat (dikonfirmasi
  cuma 1 objek dengan comment itu, bukan duplikat), `session-timeout` berubah jadi `8w4d` (60 hari).
- **Delete**: dikonfirmasi genuinely hilang dari `/ppp profile print` — router kembali ke 5 entry aslinya.
- **Validasi tipe**: Grup Profil bertipe Hotspot ditolak (Livewire + API), baik saat create maupun update.
- **Validasi collision**: nama yang sama dengan nama Grup Profil sendiri ditolak; nama yang sama dengan
  Profil PPP lain di Grup Profil BERBEDA tapi NAS SAMA ditolak; nama yang sama tapi di NAS BERBEDA tetap
  diizinkan (dikonfirmasi eksplisit, bukan cuma diasumsikan aman).
- Sidebar "Profil PPP" (child ke-3 di bawah "Profil Paket") dan halaman `/ppp-packages` dikonfirmasi
  ter-render nyata lewat request HTTP sungguhan (login session + panggilan endpoint langsung ke
  `boss-nginx`), bukan cuma dibaca dari kode.

`test-x86-bajastu` tidak disentuh sama sekali. Semua artifact test (`PppPackage` + objek router-nya)
dibersihkan lewat jalur delete asli setelahnya; router kembali ke state pristine (5 `/ppp profile`, sama
seperti sebelum sub-versi ini dimulai).

**Regresi**: 36 test baru (`PppPackageMikrotikSyncTest` 9 test Job/RouterOS sync,
`PppPackageIndexLivewireTest` 9 test Livewire, `PppPackageApiTest` 11 test REST API, `PppPackageTest` 8 test
unit model termasuk `collidesWithExistingName()`), full regression suite dijalankan ulang, Pint clean di
semua file yang disentuh. Permission `ppp_packages.view`/`.manage` di-seed ulang ke database dev real
(disiplin yang sama dari insiden-insiden sebelumnya di cluster ini — jangan asumsikan migration/kode saja
cukup).

**Merged + tagged `v0.14.5`** — diverifikasi manual Agung lewat browser, lolos.

## v0.16.1 — Topology Refinements (branch `v0.16.1-topology-refinements` dari `develop` di atas v0.17.0 — penomoran slot, bukan kronologis)

Patch dari v0.16.0 (pola sama `v0.14.5.1`). Item 1-8 dari Agung, dikerjakan sebagai Bagian A-H.

**Bagian A — fix bug Assign Port OTB.** Skenario persis (dikonfirmasi Agung): assign port TANPA OLT tapi
field label/catatan PON di sampingnya diisi teks bebas (mis. "Backbone Lintas A", dipakai catatan non-OLT)
→ simpan gagal / catatan terhapus. Root cause: `applyCoreAssignment()`/`assignCorePorts()` di
`FiberTopologyService` nulling `olt_pon_port_label` setiap `olt_device_id` null. Fix: `olt_pon_port_label`
di-decouple penuh dari `olt_device_id` — bebas diisi, cuma di-null saat port sendiri di-clear. Sekalian:
core dari kabel yang MASUK ke OTB (feeder, `cablesAsTo` bukan `cablesAsFrom`) sekarang ikut muncul & bisa
di-assign — `coresFromNode()` + `assertCoreBelongsToOtb()` menerima kabel yang menyentuh OTB di ujung mana
pun; `coreCardData()` jadi direction-aware (`$relativeTo`).

**Bagian B — `fiber_core_splices` (through-splice core-ke-core di Closure/ODC/ODP).** Dikonfirmasi Agung:
skema **polimorfik** `splice_node_type`/`splice_node_id` (BUKAN FK `fiber_nodes`) — karena item #6 eksplisit
minta Assign Core-to-Core jalan di ODP juga, dan ODP ada di tabel `odps` bukan `fiber_nodes`.
`from_fiber_core_id`+`to_fiber_core_id` (FK cascadeOnDelete, masing-masing UNIQUE), `loss_db` decimal(5,2)
nullable, `note` nullable, `performed_by` FK nullOnDelete. `App\Models\FiberCoreSplice` +
`App\Services\Network\FiberCoreSpliceService` (guard: self, beda kabel wajib, loss >= 0, kabel menyentuh
node di kedua ujung, core belum tersplice di kolom mana pun). `cascadeOnDelete` core FK otomatis
membersihkan splice saat kabel/core dihapus.

**Bagian C — reorganisasi "Koneksi Core" (OTB).** Layout kolom per-tube: N kolom = `tube_count` kabel
(dinamis, bukan hardcode), baris = `cores_per_tube`, badge warna tube di header tiap kolom. Section
"Simulasi Port" DIGABUNG ke "Koneksi Core" — satu section untuk OTB (Port N badge, tujuan, "Port terpakai:
X/N", portLogs, form assign semua di dalamnya). `coreGridForNode(FiberNode|Odp, ?FiberNode $otb)` di
service jadi satu sumber data grid tube + port + splice.

**Bagian D — section non-OTB (Closure/ODC/ODP).** "Koneksi Core" (layout tube-grid sama) + "Assign
Core-to-Core" baru. Dikonfirmasi Agung: dropdown **2-tahap** (pilih Kabel dulu, baru Tube+Core; satu
dropdown gabungan bisa 48 opsi per kabel, susah di-scroll di HP — konsisten semangat Bagian E). Sisi 2
otomatis mengecualikan kabel sisi 1, guard "beda kabel". Splice yang sudah ada tampil read-only dengan
tombol hapus. Form muncul hanya kalau >= 2 kabel menyentuh node.

**Bagian E — UX mobile Peta Topologi: edit waypoint.** Drag-pin (desktop) dipertahankan. Tambah toggle
"Mode Edit Rute (tap peta)" → tap di peta menambah waypoint di UJUNG rute (bukan harus drag presisi ke
segmen). Di bawah peta: daftar waypoint (nomor urut + lat/long) dengan tombol naik/turun (reorder) & hapus
per baris. "Simpan Rute" tidak berubah (menimpa semua waypoint kabel itu). Semua di dalam `wire:ignore`
`x-data="fiberTopologyMap"` yang sama — state `tapAddMode` + method `toggleTapAdd()`/`onMapTapForEdit()`/
`moveWaypoint()`/`removeWaypointAt()`/`fmtLatLng()`.

**Bagian F — UX mobile Peta Topologi: klik marker.** Dikonfirmasi Agung: **komponen baru terpisah**, hanya
reuse pola visual (fixed + backdrop + z-index convention v0.17.0 Langkah 2.2: backdrop `z-[1100]`, panel
`z-[1200]`) — BUKAN komponen drawer sidebar. Tap marker OTB/Closure/ODC/ODP → panel info ringkas (bottom
sheet di HP / side panel di desktop): 1 foto utama, ringkasan core terpakai/cadangan/total (BUKAN tabel
Koneksi Core penuh), badge kapasitas (reuse `capacityZone()` — ODP pakai kapasitas port `odpCapacities()`,
fiber_node pakai rasio core terpakai; warna bukan satu-satunya sinyal: titik warna + label kata + rasio),
link "Lihat Detail Lengkap" ke FiberNodeDetail. Popup Leaflet ODP lama (`odpPopupHtml`) dihapus — panel
adalah supersetnya. `FiberTopologyService::markerInfoPanel(kind, id)` satu sumber data; marker
`.on('click')` di app.js memanggil `$wire.openMarkerPanel(type, id)`.

**Bagian G — regression + Pint.** Full suite dijalankan, Pint per-file yang disentuh (3 isu style
pre-existing di file yang tidak disentuh — `LegacyDeviceMatcherService`, `bootstrap/providers.php`,
`CpeDeviceDatatableControllerTest` — tidak diperbaiki sesuai disiplin codebase).

**Status: Selesai — merged `--no-ff` ke `develop` lalu `develop`→`main` (pola v0.16.0/v0.17.0), tag annotated
`v0.16.1` di commit merge `develop`→`main`. Verifikasi manual browser oleh Agung sepanjang sesi (4 putaran
revisi).** DB dev sudah di-`migrate` (migration `fiber_core_splices` + `pon_port_count` dari revisi di
bawah) — lebih maju dari `main`, closure harus segera menyusul (pelajaran v0.14.5.1).

### Revisi (review Agung, sama branch, sebelum closure)

**A — Undo cepat di Mode Edit Rute.** Tombol "Undo Titik Terakhir" di toolbar edit — sekali klik hapus
waypoint yang paling baru ditambahkan, bisa diklik berkali-kali. Tetap client-side sampai "Simpan Rute".
(`fiberTopologyMap.undoLastWaypoint()`.)

**B — Label tube+warna penuh di dropdown Assign Core-to-Core.** "T1/C1 (Biru)" → "Tube 1 (Biru) / Core 1
(Biru)" di kedua dropdown; warna tube DAN core dari nama tersimpan (bisa beda kalau core di-override).

**C — Guard arah splice + hapus kabel.** `FiberCoreSpliceService::createSplice()` guard baru: splice WAJIB
menghubungkan kabel MASUK (`fiber_cable.to_* == node`) dengan kabel KELUAR (`fiber_cable.from_* == node`)
— tolak masuk+masuk / keluar+keluar. TIDAK ada batasan jumlah kabel per arah (boleh 2 masuk vs 1 keluar,
dst) — guard cuma soal arah per-pasangan. **Hapus kabel**: tombol "Hapus" per kartu kabel di "Diagram
Splice" (masuk & keluar), `wire:confirm` menjelaskan konsekuensi. Cascade DB sudah lengkap (`fiber_cores`
→ `fiber_core_port_logs` / `fiber_core_splices` / `fiber_accessories`; `fiber_cable_waypoints` langsung) —
splice aktif ikut terhapus via cascade, tidak diblokir. Titik anak di ujung kabel keluar tidak ikut.

**D — ODP di form "Titik Baru" — SELESAI (10 keputusan dikonfirmasi Agung).** "ODP" jadi opsi Tipe Titik
di `FiberNodeForm` **hanya saat create** (edit ODP tetap lewat `OdpEdit`). Field kondisional saat
Tipe=ODP: "Kode ODP" (wajib, unik per tenant), "Nama ODP" (wajib), lat/long WAJIB (kolom `odps` NOT
NULL), "Jumlah Port ODP" (→ `odps.total_ports`, field OTB `port_count` disembunyikan), loss in/out
**WAJIB** (konsisten `OdpEdit` + keputusan arsitektur v0.16.0 L3 "WAJIB untuk Odp"), splitter form muncul
juga. Simpan → `FiberTopologyService::createOdpWithAttachments()` (baru): `Odp::create()` +
`provisionPorts()` + foto + splitter dalam 1 transaction, `reseller_id = null`, **tidak menyentuh
`StoreOdpRequest`/`OdpController`** (pola `OdpEdit`/`updateOdpTopologyFields`). Gate tetap
`network_infrastructure.manage` (dikonfirmasi lolos untuk tier-admin, sama seperti `OdpPolicy::create`).

**E — Cari + tukar cepat di "Assign Port ke Core" (OTB).** Field cari (nomor port / nama tube / warna
core / kabel — filter di `render()`). Aksi "Tukar Port": pilih 2 baris core (checkbox) →
`FiberTopologyService::swapCorePorts()` menukar `port_number` dua core dalam satu transaction (aman tanpa
langkah kosongkan-dulu — `fiber_cores.port_number` tidak punya unique DB, cuma app-enforced). Tiap core
tetap pegang OLT/PON-nya sendiri, cuma `port_number` yang ditukar. Gate form pakai flag "ada core
assignable" (bukan hasil filter) supaya kotak cari tidak ikut hilang saat 0 hasil.

**F — OLT/PON dropdown terstruktur (tanpa monitoring live).** Kolom baru `olt_devices.pon_port_count`
(unsignedInteger nullable), diisi MANUAL admin di form OLT ("Jumlah PON Port (opsional)"). Di form
assign-port: OLT yang `pon_port_count`-nya terisi → `olt_pon_port_label` jadi dropdown "PON 1".."PON N";
yang null tetap teks bebas (tidak dipaksa). Data lama tidak dimigrasikan paksa.

**Test revisi**: `FiberCoreSpliceServiceTest` +3, `FiberNodeDetailLivewireTest` +12,
`FiberTopologyMapLivewireTest` +1, `OltDeviceIndexLivewireTest` +2, `FiberNodeFormLivewireTest` +7 (D).
Full regression suite + Pint per-file.

### Revisi 2 (review Agung terhadap hasil revisi 1)

**A — BALIK keputusan hapus-kabel dari Bagian C (sengaja, demi keamanan data).** Sebelumnya: hapus kabel
dengan splice aktif diizinkan, splice ikut cascade. Sekarang: kabel yang masih punya >= 1
`fiber_core_splices` aktif (core dari kabel itu jadi `from_` ATAU `to_` di splice mana pun) **DIBLOKIR** —
`FiberTopologyService::deleteCable()` throw `InvalidArgumentException` + jumlah splice penghalang;
`FiberNodeDetail` tangkap → flash `cable-error` (banner merah). Cascade lain (`fiber_core_port_logs`,
`fiber_accessories`, `fiber_cable_waypoints`) TETAP. Hapus splice-nya dulu → kabel baru bisa dihapus.

**B — Filter dropdown "Assign Core-to-Core" per arah (bukan cuma validasi setelah submit).** Label "Kabel
sisi awal/akhir" → **"Kabel Masuk" / "Kabel Keluar"**. Dropdown "Kabel Masuk" HANYA kabel `to_*==node`
(`spliceIncomingCableOptions`); "Kabel Keluar" HANYA `from_*==node` (`spliceOutgoingCableOptions`). Kabel
salah arah tidak muncul sebagai opsi sama sekali — user tidak bisa salah pilih. Guard arah di
`FiberCoreSpliceService` (Bagian C revisi 1) tetap sebagai lapis kedua. Gate form: butuh minimal satu
kabel masuk DAN satu kabel keluar (`$canSplice`).

**C — "Tukar Port" checkbox+inline → modal 2-tingkat** (mekanisme lama ribet, terutama di HP). Tombol
"Tukar Port" buka modal. Tahap 1: pilih mode.
- **Antar Tube**: pilih kabel → tube sumber → tube tujuan. `FiberTopologyService::swapCoreTubes()` menukar
  SEMUA core di posisi yang sama (T-x/C-n ⇄ T-y/C-n) dalam 1 transaction; nilai di-capture sebelum mutasi
  supaya swap dua-pass aman.
- **Antar Core**: 2 dropdown (dengan search) pilih core sumber & tujuan individual → `swapCorePorts()`.

Kolom checkbox "Tukar" **dihapus** dari tabel utama; field cari tetap untuk kegunaan biasa.
`swapCorePorts()` sekarang menukar SELURUH assignment (`port_number` + `olt_device_id` +
`olt_pon_port_label`) sebagai satu unit — patch OLT/PON milik PORT, bukan core.

**Test revisi 2**: `FiberNodeDetailLivewireTest` (rewrite E-swap jadi modal + B-direction + A-block + tube
swap), `FiberTopologyServiceTest` +5.

### Revisi 3 Bagian 2 (5 perbaikan UI; Bagian 1 "override destinasi per-core" = investigasi, STOP & lapor terpisah)

**A — Kode/Nama ODP bisa diedit di `OdpEdit`** (dulu read-only sepenuhnya — `OdpEdit` cuma pegang field
topologi, dan v0.5.0 tidak pernah punya halaman web untuk kode/nama). Validasi unik-per-tenant reuse
`FiberTopologyService::assertOdpCodeAvailable($tenantId, $code, ?$ignoreOdpId)` — diekstrak dari
`createOdpWithAttachments()` jadi shared, tidak diduplikat. `code`/`name` juga wajib.

**B — Form "Perangkat Passive Baru" saat Tipe Titik = ODP**: field "Label" generik **disembunyikan**
(redundan dengan "Nama ODP"). "Nama ODP" dapat placeholder **"Patokan Lokasi"**.

**C — Unifikasi istilah "Label" vs "Nama"**: field "Label" untuk OTB/Closure/ODC → **"Nama Titik"** (teks
label + `validationAttributes`; kolom DB `local_label` tidak berubah).

**D — Bug foto tidak muncul di popup peta / GpsPhotoCapture / OdpEdit — AKAR MASALAH ditemukan**:
`FiberNodePhotoController::show()` return type `Illuminate\Http\Response`, tapi
`Storage::disk('local')->response()` mengembalikan `StreamedResponse` → `TypeError` → **500 → broken
`<img>` di SEMUA tempat foto ditampilkan, sejak v0.16.0** (tidak pernah ada HTTP test untuk endpoint ini).
Fix: return type → `Symfony\Component\HttpFoundation\Response` (parent bersama) — persis fix yang sudah
dipakai `CommissionPaymentProofController` (docblock-nya sejak v0.9.11 mencatat kontras ini tapi
`FiberNodePhotoController` tidak pernah ikut diperbaiki). `FiberNodePhotoControllerTest` baru.

**E — Info kapasitas popup peta dipecah per arah kabel** (yang bikin "72 Core" gabungan tampak aneh —
sebenarnya 48 core kabel masuk + 24 kabel keluar). *Direvisi lagi di Revisi 4 B — lihat di bawah.*

### Revisi 4 (review Agung terhadap hasil Revisi 3)

**A — Dropdown "Tube / Core sisi masuk" kelihatan cuma 0-1 opsi — AKAR MASALAH: bukan `<select>` collapsed,
tapi genuinely 0 core tersedia.** `spliceCoreOptions()` + `FiberCoreSpliceService::assertValid()` menolak
core yang ada di splice **mana pun (kolom mana pun, node mana pun)**. Padahal core yang di-through-splice di
SATU ujung kabelnya (contoh riil: kabel 24-core #9 di-splice di Closure-48-Lapang sebagai sisi *keluar*)
**masih boleh di-splice lagi di ujung SATUNYA** (di Closure perempatan Balaidesa sebagai sisi *masuk*) —
itu multi-hop through path yang sah, dan DB memang mengizinkannya (`unique(from_fiber_core_id)` /
`unique(to_fiber_core_id)` terpisah). **Fix**: filter/guard sekarang pakai
`FiberCoreSpliceService::coreAlreadySplicedAtNode($coreId, $node)` — hanya blokir kalau core sudah punya
splice **di node ini**. Node #17 riil: dropdown MASUK 0 → 24 opsi setelah fix. Label dropdown dapat teks
**"(N core tersedia)"** + pesan amber kalau 0. Arah logic (from/to inherent dari `from_type`/`to_type`
kabel) dikonfirmasi benar, tidak diubah.

**B — Popup kapasitas peta jadi 6 kotak TOTAL terpisah** (bukan 4 kotak dengan angka gabungan
masuk+keluar). Baris atas "Kabel Masuk": Core Terpakai / Core Cadangan / Total Core (murni kabel masuk).
Baris bawah "Kabel Keluar": idem (murni kabel keluar). **TIDAK ada angka gabungan masuk+keluar sama
sekali** — "core tidak terpakai gabungan" & "total gabungan" dihapus. Badge status (Longgar/Hampir
Penuh/Penuh) dihitung **terpisah per arah** — 2 badge independen. `markerInfoPanel()`: `cores` →
`{incoming: {used, spare, total}, outgoing: {...}}`, `capacity_incoming`, `capacity_outgoing`,
`port_capacity` (khusus ODP, dipertahankan sebagai badge ke-3).

**Test Revisi 4**: `FiberCoreSpliceServiceTest` +1 (multi-hop), `FiberNodeDetailLivewireTest` +1
(cross-node dropdown), `FiberTopologyMapLivewireTest` (marker panel shape + 2 test).

## v0.17.0 — UI/UX Polish: Fondasi Responsif Mobile — SELESAI & DI-TAG (branch `v0.17.0-responsive-foundation`)

Scope dipersempit dari "profesionalisasi tampilan menyeluruh" (reservasi slot asli) jadi **responsivitas
mobile bertahap** — BOSS App harus enak dibuka dari browser HP, prioritas halaman yang dipakai teknisi/sales
di lapangan. 4 commit di atas `main`, semua diverifikasi manual Agung di HP asli sebelum merge:

- **Langkah 0 (audit read-only, `39c5b87` mendahului):** inventaris breakpoint (Tailwind v4 default, `md:`
  768px breakpoint utama), audit sidebar (nol pola mobile), audit halaman lapangan, verifikasi Topology
  Fiber, daftar halaman desktop-only. Tanpa perubahan kode.
- **Langkah 1 — Fondasi (`39c5b87`):**
  - Hamburger + off-canvas drawer sidebar di bawah `md:` (fixed, slide-in, backdrop). `sidebarOpen` Alpine
    x-data di wrapper `@auth` layout. Di `md:` ke atas: `md:static md:z-auto md:translate-x-0
    md:transition-none` menarik `<aside>` kembali jadi flex child inline persis seperti sebelumnya —
    desktop byte-for-byte tak berubah, nol `!important` (cascade source-order). Klik link menutup drawer.
  - Komponen `<x-modal>` baru (`resources/views/components/modal.blade.php`) — 2 fix mobile konsisten:
    `p-4` gutter di backdrop, `max-h-[90vh] overflow-y-auto` di panel. 18 modal di 13 file dikonversi
    (isi/`wire:model`/handler tak disentuh, `@if($showFoo)` tetap di caller).
- **Langkah 2 — Per-halaman (`825cc4d`):**
  - CPE Devices list: header `flex-wrap gap-3`; kolom "Detail" (paling kiri) `sticky left-0`; kolom Serial
    tabel "Belum Ter-bind" idem; chrome DataTables (length/search/pagination) unfloat + stack di `<md`.
  - CPE Devices detail: kedua `<dl grid-cols-2>` → `grid-cols-1 sm:grid-cols-2`; tombol "Ganti Modem"
    dipindah keluar `<dd>` Serial Number jadi tombol tersendiri; Riwayat Dialup tanggal `d M Y` → `d/m/y`
    (detik dipertahankan).
  - WorkOrderShow: header `flex-wrap gap-2`; kolom "Aksi" (Isi WiFi) `sticky right-0`.
  - Topology Fiber: `fiber-node-index` header flex-wrap; `fiber-topology-map` grup kontrol header + baris
    "Tampilkan kabel di peta" flex-wrap; `capacity-report` kolom progress-bar `w-64` → `w-32 sm:w-64`.
- **Langkah 2.1 — Bug fix Leaflet invalidateSize (`79883cd`):** layout broadcast `boss:sidebar-toggled`
  260ms setelah drawer toggle; registry `liveLeafletMaps` di `resources/js/app.js` + satu listener global
  panggil `invalidateSize()` pada semua peta hidup (guard `_container.isConnected`). Ketiga factory
  (`fiberLocationMap`/`fiberTopologyMap`/`odpRouteMap`) register saat init, unregister di `destroy()`.
- **Langkah 2.2 — Bug fix z-index stacking (`b07a4a9`):** root cause dikonfirmasi dari `leaflet.css` 1.9.4 —
  Leaflet menyuntik z-index sampai 1000 (`.leaflet-top`/`.leaflet-bottom` kontrol) + 700 (pane), semua di
  stacking context yang sama dengan `<aside>` drawer. Drawer `z-40` + backdrop `z-30` → drawer ke-render
  DI BELAKANG peta. Fix: backdrop `z-[1100]`, drawer `z-[1200]`, profile dropdown `z-[1250]`, `<x-modal>`
  `z-[1300]`. Urutan akhir: konten+peta (≤1000) < backdrop < drawer < profile dropdown < modal.

**Verifikasi:** full regression 1680 hijau (5109 assertions) di branch, `npm run build` sukses,
`FrontendBuildTest` hijau, `view:cache` sukses, HTTP check semua halaman yang disentuh 200 + class baru
terkonfirmasi di output. **Keterbatasan sepanjang sprint:** nol browser/screenshot tool — verifikasi
otomatis bersifat struktural (HTTP + class hadir); hasil visual & 2 bug fix runtime diverifikasi Agung
manual di HP asli sebelum izin merge.

**Di luar scope, dicatat eksplisit untuk sesi terpisah:** audit menu Subscriptions (fungsinya belum jelas,
subscriptions sengaja belum aktif penuh — lihat konstrain v0.9.4–v0.9.6) + "Registrasi Pelanggan" vs
"+ Pelanggan Baru" (dua entry point yang terasa tumpang tindih).

## v0.17.0 — Slot didaftarkan, skill `ui-ux-pro-max` terinstal (2026-08-31)

Task ringan, tanpa perubahan kode BOSS App: mendaftarkan slot roadmap `v0.17.0` (UI/UX Polish) dan menginstal
skill `ui-ux-pro-max` yang akan dipakai saat sprint itu benar-benar dimulai.

**Instalasi skill** — lewat `claude plugin` (bukan slash command interaktif `/plugin`, tidak tersedia di
lingkungan eksekusi non-interaktif ini, tapi CLI `claude` sendiri punya subcommand `plugin` yang setara):
`claude plugin marketplace add nextlevelbuilder/ui-ux-pro-max-skill` lalu
`claude plugin install ui-ux-pro-max@ui-ux-pro-max-skill`. Berhasil, dikonfirmasi lewat `claude plugin list`
(`ui-ux-pro-max@ui-ux-pro-max-skill`, versi `2.13.0`, scope `user`, status `enabled`) dan keberadaan file
nyata di `~/.claude/plugins/cache/ui-ux-pro-max-skill/`. **Bukan** di path literal
`.claude/skills/ui-ux-pro-max` yang disebutkan di instruksi asli — versi Claude Code CLI di lingkungan ini
(`2.1.251`) memasang plugin marketplace di bawah `~/.claude/plugins/`, bukan direktori skill per-proyek;
fungsinya setara (skill aktif dan siap dipakai), cuma lokasi filesystem-nya berbeda dari yang diasumsikan
instruksi. Fallback npm CLI (`ui-ux-pro-max-cli`) tidak diperlukan karena jalur `claude plugin` di atas
berhasil di percobaan pertama.

**Scope v0.17.0 sendiri sengaja belum ditentukan** — baris tabel di atas cuma reservasi nomor+nama+skill,
sama seperti pola `v0.15.0` (Ticketing). Decision-gate halaman/area prioritas dilakukan terpisah saat sprint
ini dimulai, bukan sekarang.

## v0.16.0 — Core Network Infrastructure Management (branch `v0.16.0-core-network-infrastructure`, Langkah 0-1: investigasi + migration skeleton, implementasi Model/Service/UI belum dimulai)

Modul inventaris topologi fiber (OTB/Closure/ODC/kabel/tube/core/splitter/aksesori) — melengkapi `odps`
(v0.5.0, cuma titik ODP) dengan seluruh titik/segmen topologi fiber lain yang selama ini tidak tercatat sama
sekali di BOSS App. Branch dibuat dari `main` di titik tag `v0.14.5` (plus commit dokumentasi murni
`v0.17.0`, tanpa kode) — dikonfirmasi via `git log`/`git tag` sebelum mulai, bukan diasumsikan.

**Langkah 0 (investigasi read-only) — 4 poin, semua dikonfirmasi lewat pembacaan file asli, bukan histori
chat**:

1. **Cek collision nama** (`FiberNode`/`fiber_nodes`/`FiberCable`/`fiber_cables`/`FiberCore`/`fiber_cores`/
   `Splitter`/`splitters`/`FiberAccessory`/`fiber_accessories`/`FiberNodePhoto`/`fiber_node_photos`) — bersih,
   nol collision nyata. Satu-satunya hit ("Splitter", 2x) murni prose comment di docblock
   `cpe-devices/show.blade.php` (istilah topologi GenieACS/TR-069), bukan class/table/route nyata.
2. **Struktur `odps`/`odp_ports` dibaca ulang langsung dari migration/model/factory asli** — persis cocok
   dengan yang didokumentasikan di CLAUDE.md (kolom, `OdpLocatorService::findNearestAvailable()`'s Haversine
   SQL + scoping tenant/reseller). Tidak ada migration ALTER apa pun terhadap kedua tabel ini sejak v0.5.0.
   **Satu diskrepansi ditemukan dan dikoreksi** (lihat "Koreksi Langkah 0 poin 2" di bawah) — `odps` genuinely
   tidak punya kolom `status`/`node_type`/`deleted_at` sama sekali, desain awal yang mengasumsikan gate
   validasi "status bukan draft" pada `odps` salah dan sudah dibatalkan.
3. **Morph relation existing** — ada SATU (`App\Models\ResellerTaxLedger::reference(): MorphTo`, v0.3.3),
   tapi satu arah saja (tanpa `morphMany` pasangan, tanpa FK constraint DB, satu konsumer nyata `Invoice`).
   Pola v0.16.0 (morph dua arah ke beberapa tipe parent — `FiberNode`/`Odp` sekaligus, dengan navigasi
   `hasMany`-style dari sisi parent) genuinely pola baru di codebase ini — dicatat eksplisit sesuai instruksi.
4. **Skill `ui-ux-pro-max`** — dikonfirmasi aktif (`claude plugin list`: versi `2.13.0`, scope `user`, status
   `enabled`).

**Koreksi Langkah 0 poin 2 (dari Agung, sebelum Langkah 1 dimulai)**: instruksi awal ("`loss_in_db`/
`loss_out_db` WAJIB NOT NULL di Service layer khusus untuk `node_type` odc/odp saat status bukan draft")
adalah kesalahan desain di sisi planning, bukan temuan yang perlu diakomodasi kolom baru. Desain yang benar,
dikonfirmasi eksplisit:
- `loss_in_db`/`loss_out_db` di `fiber_nodes` DAN `odps` **tetap nullable, tanpa constraint apa pun** di
  level DB maupun Model/Eloquent — sengaja, karena banyak baris `odps` lama (v0.5.0) belum pernah disurvei
  datanya, dan alur existing (registrasi pelanggan, `OdpLocatorService`, assignment port `WorkOrder`) tidak
  boleh terganggu sama sekali oleh requirement baru ini.
- "Wajib diisi" hanya akan berlaku sebagai validasi FormRequest di form input/edit data splice (Langkah 2,
  belum dibangun) — scope form itu: `fiber_nodes` bertipe `node_type=odc` + SEMUA baris `odps` (satu baris
  `odps` = satu ODP, tidak butuh `node_type`). OTB/Closure tidak wajib redaman (bukan titik splitting).
- **Tidak ada kolom `status`/draft yang ditambahkan ke tabel manapun di sprint ini** — kalau Langkah 2 nanti
  ternyata butuh state seperti itu, didiskusikan terpisah saat itu, bukan diasumsikan sekarang.

**Langkah 1 — migration skeleton (schema-only, TANPA Model/Service/Livewire/API)**, dijalankan sesuai desain
Langkah 0 di atas (tidak ada perubahan dari draft semula selain koreksi di atas):

- `fiber_nodes`: `id`, `tenant_id` (FK), `reseller_id` (nullable FK, pola sama `odps`), `node_type` (enum:
  `otb`/`closure`/`odc`), `local_label` (nullable), `parent_type`/`parent_id` (nullable morph,
  self-referencing ke `fiber_nodes` lain), `latitude`/`longitude` (`decimal:10,7`, nullable — beda dari
  `odps` yang NOT NULL, karena sebuah `fiber_node` baru bisa saja belum dipetakan GPS-nya saat baris pertama
  dibuat), `loss_in_db`/`loss_out_db` (nullable, tanpa constraint — lihat koreksi di atas), `notes`
  (nullable), timestamps, `deleted_at` (soft delete).
- Alter `odps`: tambah `parent_type`/`parent_id` (nullable morph) + `loss_in_db`/`loss_out_db` (nullable,
  tanpa constraint) — kolom lain yang sudah ada TIDAK disentuh, `odp_ports` TIDAK disentuh sama sekali.
- `fiber_node_photos`: `id`, `owner_type`/`owner_id` (morph ke `fiber_nodes` ATAU `odps`), `photo_path`,
  `caption` (nullable), `taken_at` (nullable), timestamps.
- `fiber_cables`: `id`, `tenant_id` (FK), `from_type`/`from_id` (morph), `to_type`/`to_id` (morph),
  `total_cores` (unsignedInteger — validasi genap di Service/FormRequest Langkah 2, bukan DB constraint),
  `tube_count`, `cores_per_tube`, timestamps.
- `fiber_cores`: `id`, `fiber_cable_id` (FK `cascadeOnDelete`), `tube_number`, `core_number_in_tube`,
  `tube_color`/`core_color` (nullable override), `status` (enum: `used`/`spare`), timestamps. Unique
  `(fiber_cable_id, tube_number, core_number_in_tube)`.
- `splitters`: `id`, `owner_type`/`owner_id` (morph ke `fiber_nodes`/`odps`), `ratio` (string bebas, mis.
  `"1:8"`), `model` (nullable), timestamps.
- `fiber_accessories`: `id`, `fiber_cable_id` (nullable FK) ATAU `splitter_id` (nullable FK) — salah satu
  wajib diisi (validasi Service layer Langkah 2, bukan DB constraint), `accessory_type` (enum:
  `pin_adaptor`/`connector`/`splice_fusion`/`splice_mechanical`), `expected_loss_db`/`measured_loss_db`
  (decimal), `location_note` (nullable), timestamps.

**Tidak ada Model/Service/Livewire/API ditulis di sesi ini** — murni migration + dokumentasi roadmap, sesuai
instruksi eksplisit. Langkah 2 (Model + Service + validasi + seed referensi redaman splitter) menunggu
prompt terpisah.

**Langkah 2 — Model, Enum, Service layer, validasi, referensi redaman (backend saja, belum ada Livewire/
UI/route)**:

- 3 enum baru: `FiberNodeType` (otb/closure/odc), `FiberCoreStatus` (used/spare), `FiberAccessoryType`
  (pin_adaptor/connector/splice_fusion/splice_mechanical) — pola sama enum existing (backed string + label()).
- 6 Model baru (`FiberNode`, `FiberNodePhoto`, `FiberCable`, `FiberCore`, `Splitter`, `FiberAccessory`) +
  6 factory pasangannya. **Morph dua arah genuinely dibangun** (bukan cuma `morphTo()` satu arah seperti
  `ResellerTaxLedger::reference()`) — `FiberNode`/`Odp` sama-sama dapat `parent()`/`photos()`/`splitters()`/
  `cablesAsFrom()`/`cablesAsTo()`/`fiberCablesAsEndpoint()`; `FiberNode` juga dapat `childNodes()`/
  `childOdps()`. `Odp.php` (v0.5.0, existing) diperluas dengan relasi-relasi ini plus `parent_type`/
  `parent_id`/`loss_in_db`/`loss_out_db` ditambahkan ke `$fillable`/`casts()` — kolom-kolom ini sudah ada di
  DB sejak migration Langkah 1 tapi belum pernah dipakai model sampai sekarang. Diverifikasi langsung lewat
  `tinker` ke database dev real: `parent()`, `childOdps()`, `photos()`, `splitters()`,
  `fiberCablesAsEndpoint()` semuanya genuinely bekerja end-to-end (data test dibersihkan setelahnya).
- `App\Services\Network\FiberColorService` — siklus 12 warna TIA/EIA-598-C, `resolveColor(int $position)`,
  posisi 1/13/25 dan 12/24 dikonfirmasi menghasilkan warna yang sama (test).
- `App\Services\Network\SplitterLossReferenceService` — referensi redaman non-blocking per rasio splitter
  (`expectedLossFor()`, `null` untuk rasio custom di luar tabel — bukan error) + default redaman per
  `FiberAccessoryType`.
- `App\Services\Network\FiberTopologyService` — `createCable()` (validasi core genap + tube×core-per-tube
  genap + sama dengan total core, lalu auto-generate baris `FiberCore` dengan warna dari
  `FiberColorService`) dan `isLossRequired(FiberNode|Odp $target): bool` (true untuk `FiberNode` tipe Odc
  atau untuk `Odp` apa pun, false untuk OTB/Closure) — dipanggil dari FormRequest, bukan lifecycle
  event/observer, sesuai koreksi desain Langkah 0/1 di atas.
- 5 FormRequest baru (`StoreFiberNodeRequest`, `UpdateFiberNodeRequest`, `StoreFiberCableRequest`,
  `StoreSplitterRequest`, `StoreFiberAccessoryRequest`) — pesan error kustom Bahasa Indonesia. **Catatan
  cakupan penting**: `StoreOdpRequest`/`UpdateOdpRequest` (v0.5.0, existing, dipakai alur registrasi ODP
  yang tidak boleh terganggu) SENGAJA TIDAK disentuh — validasi "loss wajib untuk ODP" untuk form registrasi
  ODP existing bukan scope Langkah 2 ini; sisi "ODP" dari `isLossRequired()` diuji langsung terhadap Service
  (bukan lewat FormRequest HTTP, karena belum ada FormRequest Odp yang menegakkannya) — lihat komentar di
  `FiberTopologyServiceTest` untuk penjelasan lengkap. Form "data splice" v0.16 yang sesungguhnya menegakkan
  ini untuk ODP adalah pekerjaan Langkah 3+.
- Permission baru `network_infrastructure.view`/`.manage` (tier-admin-only, satu pasang untuk seluruh
  modul) — ditambahkan ke `RolesAndPermissionsSeeder` DAN langsung di-re-seed ke database dev real
  (disiplin yang sama dari insiden berulang di cluster v0.14.x — jangan asumsikan kode saja cukup).
  **Catatan drift ditemukan, TIDAK diperbaiki di sesi ini (di luar scope)**: `stubs/laravel-app/database/
  seeders/RolesAndPermissionsSeeder.php` sudah basi sejak sebelum sesi ini (hilang `seedHotspotPackagePermissions()`
  dan seluruh permission Profil PPP) — bukan drift yang diperkenalkan sesi ini, dicatat di sini supaya
  tidak terlupakan untuk sesi pembersihan terpisah.
- **Bug nyata ditemukan dan diperbaiki sebelum sempat merusak apa pun**: docblock baru di
  `RolesAndPermissionsSeeder.php` sempat mengandung `bandwidth_profiles.*/customer_ip_pools.*` — urutan
  karakter `*/` menutup komentar PHP secara prematur, persis kelas bug yang sudah didokumentasikan
  berulang kali di CLAUDE.md ("Infra Tunnel IP Block" — variabel/teks yang membentuk `*/` di dalam
  komentar). Ditangkap langsung oleh `php -l`/Pint sebelum commit, diperbaiki dengan menghindari `.*/` di
  prosa.
- Test: 3 file Unit (`FiberColorServiceTest`, `SplitterLossReferenceServiceTest`,
  `FiberTopologyServiceTest` — yang terakhir menyentuh DB nyata, pola penempatan sama seperti
  `Tests\Unit\Services\Installation\OdpLocatorServiceTest`) + 1 file Feature
  (`FiberNodeLossValidationTest`, menguji `StoreFiberNodeRequest`/`UpdateFiberNodeRequest` langsung tanpa
  HTTP/route karena belum ada Controller — teknik standar Laravel: `Request::create()` + `Validator::make()`
  + `$request->withValidator()` manual). 29 test baru, semua hijau.
- Full regression suite: 1163/1163 hijau (1134 + 29 baru), Pint clean di semua file yang disentuh/dibuat.

**Tidak ada Livewire/route/view ditulis** — Langkah 3 (termasuk visual splice-diagram pakai
`ui-ux-pro-max`) menunggu prompt terpisah.

**Langkah 3 — API route + Livewire CRUD dasar + GPS/foto browser + menu sidebar (belum visual
splice-diagram, itu Langkah 4)**:

- **API** (Sanctum, tier-admin-only): `GET/POST/GET-show/PUT/DELETE /api/v1/fiber-nodes`,
  `GET/POST /api/v1/fiber-cables`, `GET/POST /api/v1/splitters`, `GET/POST /api/v1/fiber-accessories` —
  lihat `docs/API.md`'s bagian "Core Network Infrastructure Management" untuk detail lengkap. Controller
  tipis (BOSS-006) — semua logic ke `FiberTopologyService`, diperluas dengan `createNode()`/`updateNode()`/
  `deleteNode()`/`createSplitter()`/`createAccessory()`/`updateCoordinates()`/`addPhoto()`/`deletePhoto()`/
  `listTopologyPoints()` (union query `fiber_nodes`+`odps`, di Service bukan Livewire, sesuai instruksi).
  `FiberNodePolicy` (viewAny/view/manage, pola sama `BandwidthProfilePolicy`) menjaga `/fiber-nodes/*` —
  `fiber-cables`/`splitters`/`fiber-accessories` TIDAK punya Policy per-model sendiri (tidak diminta),
  memakai pengecekan permission mentah (`network_infrastructure.view`/`.manage`) langsung di Controller,
  sama posture `MonitoringController`.
- **Bug nyata ditangkap sebelum sempat jalan**: `listTopologyPoints()` versi pertama memakai `union()`
  langsung di atas Eloquent Builder — baris hasil `odps` akan di-hydrate sebagai model `FiberNode` (karena
  union dipanggil dari Builder `FiberNode`), lalu `casts()` `FiberNode` mencoba cast string literal `'odp'`
  ke enum `FiberNodeType` yang tidak punya case itu → crash. Diperbaiki dengan `->toBase()` di kedua sisi
  sebelum `union()`/`get()` — scope global (tenant/reseller) sudah ter-bake ke WHERE clause di titik itu,
  hasilnya `stdClass` polos tanpa casting Eloquent sama sekali. Diverifikasi ulang lewat `tinker` ke DB dev
  real sebelum lanjut.
- **Livewire (Blade+Alpine, tanpa React/Vue)**: `FiberNodeIndex` (list gabungan, filter `node_type`
  termasuk pseudo-value `odp`, search) — `FiberNodeForm` (create/edit OTB/Closure/ODC) — sengaja
  `component Livewire TERPISAH` dari Index (beda dari pola "satu mega-komponen" cluster Profil Paket)
  supaya bisa dipakai ulang. `GpsPhotoCapture` (reusable, embed di `FiberNodeForm` mode edit DAN halaman
  baru `OdpEdit`) — desain final: SELALU butuh owner yang sudah tersimpan (tidak pernah `null`), karena
  Livewire tidak bisa oper `TemporaryUploadedFile` antar komponen lewat network round-trip — mode CREATE
  `FiberNodeForm` pakai input lat/long polos sendiri, redirect ke mode edit (komponen sama, id baru) begitu
  tersimpan, baru `GpsPhotoCapture` muncul. Tombol "Ambil lokasi saya" (Alpine `navigator.geolocation`)
  cuma isi input, TIDAK auto-submit — user tetap bisa geser manual. Foto: `type=file capture="environment"`
  multiple, preview thumbnail via `TemporaryUploadedFile->temporaryUrl()` SEBELUM tombol "Unggah Foto"
  ditekan (bukan auto-upload saat file dipilih).
- **Temuan nyata, bukan diasumsikan**: dikonfirmasi lewat grep sebelum membangun apa pun — **tidak ada
  halaman web edit Odp sama sekali** di codebase ini (Odp API-only sejak v0.5.0, `OdpController`,
  kemungkinan dikonsumsi app lapangan/teknisi terpisah). Instruksi "reuse ke halaman edit Odp yang sudah
  ada" TIDAK bisa dipenuhi harfiah karena halaman itu tidak eksis — dibuat halaman BARU minimal,
  `App\Livewire\Installation\OdpEdit` (`/odps/{odp}/edit`), yang **TIDAK menyentuh** `StoreOdpRequest`/
  `UpdateOdpRequest`/`OdpController` v0.5.0 sama sekali — `code`/`name`/`total_ports` ditampilkan READ-ONLY,
  cuma field baru v0.16.0 (parent link, `loss_in_db`/`loss_out_db` — WAJIB untuk Odp, tidak pernah nullable
  di UI ini, sesuai `isLossRequired()`) + GPS/foto (lewat `GpsPhotoCapture`) yang bisa diedit, lewat method
  Service baru `FiberTopologyService::updateOdpTopologyFields()` yang terpisah total dari alur registrasi
  lama. Diuji eksplisit (`OdpEditLivewireTest::test_saving_never_touches_odps_own_core_registration_fields`)
  bahwa `code`/`name`/`total_ports` genuinely tidak berubah lewat halaman ini.
- **`App\Http\Controllers\FiberNodePhotoController`** (baru) — tidak ada preseden serving foto private-disk
  ke Blade di codebase ini sebelumnya (`WorkOrderPhoto`, sepupu terdekat, upload-only lewat API, tidak
  pernah ditampilkan balik di UI manapun) — endpoint kecil auth-gated (`network_infrastructure.view`/
  `.manage`) supaya `<img>` di `GpsPhotoCapture` bisa menampilkan foto yang sudah tersimpan.
- **Draft offline** (`FiberNodeForm` saja, sesuai scope) — localStorage key `fiber_node_draft_new`/
  `fiber_node_draft_{id}`, ditulis via listener `input` ter-debounce di root form (bukan `x-model` per-field
  terpisah — lebih sederhana untuk 9 field `wire:model`), ditawarkan "Lanjutkan draft tersimpan?" saat form
  dibuka dan draft ada (tidak pernah auto-overwrite), dihapus dari localStorage lewat event
  `fiber-node-saved` yang di-dispatch `FiberNodeForm::save()` setelah sukses.
- **Menu sidebar**: "Topologi Fiber" ditambahkan ke cluster "Network" yang sudah ada (bukan cluster baru —
  dikonfirmasi cluster ini sudah eksis sejak v0.3.1), pola `viewAny` guard yang sama dengan link lain di
  cluster itu.
- **Gotcha test nyata**: `UploadedFile::fake()->image(...)` butuh ekstensi GD PHP, yang TIDAK terpasang di
  environment ini — diperbaiki pakai `UploadedFile::fake()->create($name, $kb, $mimeType)` (fake file
  dengan MIME eksplisit, tidak butuh GD sama sekali) — tidak memengaruhi kode produksi, `addPhoto()` cuma
  menyimpan file mentah, tidak pernah memproses gambar.
- **Test**: 20 Feature API (`FiberNodeApiTest`/`FiberCableApiTest`/`SplitterAndFiberAccessoryApiTest` —
  401/403/201/200, tolak core ganjil, tolak endpoint sama di kedua sisi kabel, tolak aksesori
  dua-pemilik/tanpa-pemilik) + 20 Livewire (`FiberNodeIndexLivewireTest`/`FiberNodeFormLivewireTest`/
  `GpsPhotoCaptureLivewireTest`/`OdpEditLivewireTest` — render, submit sukses, validasi loss ODC/ODP). 40
  test baru, semua hijau.
- **Diverifikasi nyata lewat request HTTP sungguhan** (login session real + `curl` ke `boss-nginx`, bukan
  cuma `Livewire::test()`): `GET /fiber-nodes` dan `GET /fiber-nodes/create` mengembalikan 200 dengan
  konten yang benar; `GET /api/v1/fiber-nodes` lewat token Sanctum real mengembalikan envelope JSON yang
  benar; link sidebar "Topologi Fiber" genuinely ada di HTML halaman real. Token test dihapus setelahnya.
- Full regression suite: 1203/1203 hijau (1163 + 40 baru), Pint clean di semua file yang disentuh/dibuat.
  `docs/API.md` diupdate dengan bagian baru untuk endpoint-endpoint ini.

**Tidak dimulai: visual splice-diagram, link Google Maps direction, capacity report** — Langkah 4, akan
pakai plugin `ui-ux-pro-max`, prompt terpisah menyusul.

**Langkah 4 — Visual splice-diagram + Google Maps + Capacity Report + notifikasi ODP-penuh (v0.16.0 selesai
penuh, Langkah 0-4)**:

- **`ui-ux-pro-max` genuinely dipakai, tapi lewat CLI-nya langsung, bukan tool `Skill`** — plugin yang
  di-install lewat `claude plugin install` di sesi sebelumnya (v0.17.0) belum terdaftar di tool `Skill`
  sesi INI (butuh restart sesi Claude Code untuk plugin baru terdaftar — keterbatasan siklus-hidup sesi,
  bukan sesuatu yang bisa diperbaiki dari dalam sesi). Dipanggil langsung lewat `scripts/search.py`
  plugin itu sendiri (persis cara dokumentasinya sendiri bilang harus dipanggil) — query ke domain
  `chart`/`color`/`ux`/`style` menghasilkan panduan konkret yang genuinely dipakai: warna status traffic-
  light (hijau <60%/amber 60-80%/merah >80%, dari pola "bullet chart"), density "data-dense dashboard"
  (padding minimal, tabel compact) untuk Capacity Report, dan disiplin aksesibilitas "warna tidak pernah
  jadi satu-satunya sinyal" (setiap swatch/badge selalu disertai teks) diterapkan di core-map dan progress
  bar. **Dipakai HANYA untuk 3 komponen baru** (`FiberNodeDetail`/`CapacityReport` + partial pendukungnya)
  — `FiberNodeIndex`/`FiberNodeForm`/`GpsPhotoCapture` dari Langkah 3 TIDAK dipoles ulang, cuma ditambah
  link fungsional (Detail, Maps) memakai gaya visual yang SUDAH ada di file itu.
- **`FiberNodeDetail`** (`/fiber-nodes/{id}/detail`, `/odps/{id}/detail` — satu komponen, dua route, karena
  ODP juga titik splice yang sah) — diagram splice server-rendered (Blade+SVG inline, bukan library chart
  baru): kabel masuk (kiri) | node/splitter di tengah (rasio+redaman) | kabel keluar/anak (kanan, grid
  kartu — TIDAK pernah satu diagram raksasa untuk banyak percabangan, sesuai instruksi). Core map per
  kabel: dot berwarna per core (grouped per tube), warna dari `FiberColorService::hexForName()`
  (reverse-lookup baru) dengan fallback abu-abu + label teks untuk warna override yang bukan dari siklus
  12 warna. List aksesori dengan badge warning (amber, bukan blocking) kalau selisih redaman terukur vs
  referensi >2dB.
- **`App\Services\Network\FiberTopologyService::spliceDiagramData()`** — union kabel masuk (`cablesAsTo`)/
  keluar (`cablesAsFrom`, sumber "anak" untuk diagram — bukan `parent_type`/`parent_id`, sesuai instruksi
  eksplisit yang minta pakai graf kabel) + splitter + aksesori, semua relasi Langkah 2 dipakai langsung
  tanpa perubahan.
- **`CapacityReport`** (`/capacity-report`, menu baru "Kapasitas Jaringan" di cluster Network) — 3 kategori
  (ODP: port terpakai dari `odp_ports` langsung, tidak duplikasi data; Splitter: **lihat catatan
  reinterpretasi di bawah**; Kabel: core terpakai dari `fiber_cores.status`), progress bar traffic-light,
  filter cari + filter ">80% penuh".
- **Reinterpretasi eksplisit, bukan penyimpangan diam-diam**: instruksi asli minta hitung kapasitas
  splitter dari "`fiber_cables` yang `from_type`/`from_id` mengarah ke splitter" — tapi skema Langkah 2/3
  yang sudah dibangun (`StoreFiberCableRequest`) memvalidasi `from_type`/`to_type` HANYA boleh `FiberNode`
  atau `Odp`, tidak pernah `Splitter`. Daripada membuka ulang validasi Langkah 3 (di luar scope "jangan
  sentuh halaman lain"), kapasitas splitter dihitung dari jumlah `FiberAccessory` yang `splitter_id`-nya
  mengarah ke splitter itu (tiap aksesori = satu output leg splitter yang sudah diterminasi) dibanding
  jumlah output dari string rasio (`"1:8"` → 8) — interpretasi yang setia ke skema nyata yang sudah ada,
  dicatat di sini dan di `docs/API.md` supaya tidak diasumsikan sebagai bug.
- **Bug keamanan nyata ditemukan & ditutup, bukan bagian dari scope asli Langkah 4**: `Splitter`/
  `FiberAccessory` tidak punya kolom `tenant_id` sendiri (di-scope implisit lewat owner polimorfik,
  sesuai desain Langkah 2) — tapi `SplitterController::index()`/`FiberAccessoryController::index()`
  (Langkah 3) SAMA SEKALI tidak memfilter tenant, jadi setiap tenant bisa melihat splitter/aksesori
  tenant lain lewat API. Ditemukan saat mendesain query Capacity Report (yang butuh query `Splitter`
  langsung, bukan lewat relasi owner). Ditutup dengan `scopeTenantScoped()` baru di kedua model + dipakai
  di kedua Controller Langkah 3 + 2 test regresi baru — diverifikasi nyata lewat `tinker` ke DB dev real
  (query tanpa scope genuinely bocor 2 tenant, query dengan scope genuinely cuma 1) sebelum dipakai di
  Controller.
- **Google Maps direction** — link `https://www.google.com/maps/dir/?api=1&destination={lat},{lng}` (tab
  baru) ditambahkan di `FiberNodeDetail` (header), `OdpEdit` (field baru `latitude`/`longitude` read-only
  di `render()`, catatan: bisa sedikit basi sampai render berikutnya karena `GpsPhotoCapture` adalah child
  Livewire terpisah — batasan kecil yang diterima, tidak diminta reaktif), dan `FiberNodeIndex` (icon SVG
  kecil per baris yang punya GPS — penambahan fungsional saja, gaya visual tidak diubah).
- **Notifikasi ODP-penuh** — infrastruktur GENUINELY BARU di codebase ini (dikonfirmasi lewat grep sebelum
  membangun apa pun: tidak ada `App\Notifications`, `App\Events`, `App\Listeners`, atau tabel
  `notifications` sama sekali, meski `User` sudah pakai trait `Notifiable` sejak scaffold awal, tidak
  pernah dipakai). Dibangun jalur Laravel-native minimal: migration `notifications` (skema standar),
  `App\Events\OdpCapacityExhausted`, `App\Notifications\OdpCapacityExhaustedNotification` (channel
  `database` saja — bukan WhatsApp, karena ini alert internal staff, bukan pesan pelanggan, beda model
  sesi/template sama sekali dari modul WhatsApp Gateway), `App\Listeners\NotifyOdpCapacityExhausted`
  (`ShouldQueue`, auto-discovered Laravel, tidak perlu registrasi manual). `OdpLocatorService::
  findNearestAvailable()` — signature/return type genuinely TIDAK berubah, cuma menyisipkan
  `event(new OdpCapacityExhausted($customer))` tepat sebelum `return null` saat query benar-benar nol hasil
  (bukan saat null karena pelanggan belum punya koordinat). `tests/Unit/Services/Installation/
  OdpLocatorServiceTest.php` (v0.5.0) **zero diff**, dikonfirmasi lewat `git diff --stat`, 6 test lama tetap
  hijau tanpa perubahan assertion — test event/notifikasi baru ada di file TERPISAH.
- **Test**: 19 baru (7 `FiberNodeDetailLivewireTest` + 6 `CapacityReportLivewireTest` + 4
  `OdpCapacityExhaustedEventTest` + 2 regresi cross-tenant leak di `SplitterAndFiberAccessoryApiTest`),
  semua hijau. Full regression suite: 1222/1222 (1203 + 19 baru), Pint clean.
- **Diverifikasi nyata lewat request HTTP sungguhan** (login session real + `curl`, bukan cuma
  `Livewire::test()`): `GET /capacity-report`, `GET /fiber-nodes/{id}/detail` (termasuk link Maps genuinely
  ada di HTML), dan sidebar "Kapasitas Jaringan" — semua dikonfirmasi 200 dengan konten benar. Data test
  dibersihkan setelahnya.
- `docs/API.md` diupdate (catatan fix tenant-scoping di `/splitters`/`/fiber-accessories`).

**Langkah 5 — Splitter di form, GPS/foto pre-save, peta Leaflet, form kabel (perbaikan gap dari
verifikasi UI Agung):**

- **A. Section Splitter di form** — `FiberNodeForm` (hanya saat Tipe = ODC) & `OdpEdit` (ODP selalu titik
  splitting): rasio bebas ketik + `<datalist>` saran + model, disimpan lewat
  `FiberTopologyService::attachSplitter()` (owner = titik ini). Splitter yang sudah ada ditampilkan +
  bisa dihapus. Rasio stale diabaikan bila Tipe di-switch keluar dari ODC sebelum simpan. **Tidak ada
  tabel `splitter_photos` di skema v0.16** — "foto splitter" memakai bagian Foto milik titik itu (dicatat
  di UI), bukan migration baru.
- **B. `SplitterLossReferenceService`** — tambah rasio PON ganjil (1:3/1:5/1:6/1:7) + FBT asimetris
  (50:50/40:60/30:70/20:80/10:90). Field rasio TETAP free-text; `suggestedRatios()` baru hanya mengisi
  datalist; `expectedLossFor()` tetap `null` aman untuk rasio di luar tabel. **Catatan (tidak diubah,
  di luar scope):** `FiberTopologyService::parseRatioOutputs()` di Capacity Report menafsirkan `X:Y`
  sebagai Y leg — untuk splitter asimetris (fisiknya 1x2) ini akan salah hitung; belum diperbaiki karena
  "jangan sentuh capacity calculation" masih berlaku, splitter asimetris di lapangan jarang.
- **C. Investigasi GpsPhotoCapture edit-only** — bukan bug, **batasan sengaja** (didokumentasikan di
  docblock kedua komponen): butuh owner yang sudah persisted (foto perlu `owner_id` nyata; Livewire tidak
  bisa oper `TemporaryUploadedFile` antar 2 instance komponen). **Ditutup di sini**: create mode
  `FiberNodeForm` kini punya tombol "Ambil lokasi saya" + picker foto (Livewire temporary upload, preview
  sebelum simpan) + peta langsung di komponennya sendiri; `save()` create menulis node + foto + splitter
  dalam SATU transaksi lewat `FiberTopologyService::createNodeWithAttachments()`. Pesan "GPS & foto
  tersedia setelah titik ini disimpan" dihapus. Edit mode tetap delegasi GPS+foto ke `GpsPhotoCapture`
  (yang juga dapat peta).
- **D. Peta Leaflet + tile OSM** (gratis, tanpa API key) — `resources/js/app.js` `window.fiberLocationMap`
  (di-bundle via Vite/npm `leaflet`, KONSISTEN dengan chart.js — bukan `<script>` CDN, jadi tercakup
  `FrontendBuildTest` & tidak ada dependensi CDN runtime untuk tool internal; tile OSM tetap dari
  `tile.openstreetmap.org` saat runtime). Pin draggable dua arah dengan field Latitude/Longitude (geser
  pin → set field via `$wire.set(..., false)`; ketik field → `$watch('$wire.latitude')` → pin pindah).
  Marker abu-abu = titik topologi lain (`FiberTopologyService::mapReferencePoints()`, tenant-scoped,
  read-only). Div peta `wire:ignore` (Leaflet memiliki subtree-nya).
- **E. `FiberCableForm`** (Livewire baru, `App\Livewire\Network\FiberCableForm`, route
  `/fiber-nodes/{fiber_node}/cables/create` & `/odps/{odp}/cables/create`, tombol "Tambah kabel keluar"
  di `FiberNodeDetail`) — pilih titik tujuan (`FiberTopologyService::cableTargetCandidates()` — exclude
  diri sendiri + titik yang sudah jadi anak), `total_cores`/`tube_count`/`cores_per_tube` (validasi genap
  + tube×core = total, pesan Indonesia inline). Setelah simpan → tabel review `FiberCore` (nomor tube/
  core + badge warna via `FiberColorService`, bukan teks saja) dengan override warna manual per core
  (`FiberTopologyService::overrideCoreColor()`). **Belum ada endpoint API untuk override warna per-core**
  (fitur touch-up niche; `POST /fiber-cables` yang existing sudah menutup pembuatan kabel + generate
  core).
- **F. Poles ui-ux-pro-max** (Skill aktif) `FiberNodeForm`/`OdpEdit`/`FiberCableForm`: penanda field wajib
  (`*` + legenda), `type="number"`/`inputmode="decimal"`, `<fieldset>`/`<legend>` + heading section,
  `wire:loading` feedback tombol simpan ("Menyimpan…"), label ber-`for`/`id`, `aria-label` swatch warna,
  peta di dekat field koordinat. Dalam sistem visual existing (gray-50 card, tombol primary) — bukan
  palet baru.
- **G. Test**: `FiberCableFormLivewireTest` (baru, 6), `FiberNodeFormLivewireTest` (+7: splitter create/
  edit/hidden-non-ODC/stale, foto attach setelah simpan, gagal create tak menyisakan apa pun),
  `OdpEditLivewireTest` (+1 splitter), `SplitterLossReferenceServiceTest` (+rasio baru + `suggestedRatios`),
  `FiberTopologyServiceTest` (+5: createNodeWithAttachments/attachSplitter no-op/overrideCoreColor/
  cableTargetCandidates/mapReferencePoints). Test lama `test_gps_photo_capture_widget_only_appears_in_edit_mode`
  diganti (membalik batasan yang memang di-reverse poin C).

**Langkah 6 — Fix upload foto, tombol kamera/galeri, port OTB + simulasi patching (bug + fitur dari
verifikasi Agung di `boss.bajastu.id`):**

- **A. Akar masalah "The newPhotos.0 failed to upload." (dikonfirmasi, bukan ditebak):** image
  `php:8.4-fpm-alpine` **tidak membawa `php.ini` sama sekali** (`Loaded Configuration File: (none)`),
  jadi `upload_max_filesize`/`post_max_size` = default compiled **2M/8M**. Foto kamera HP rutin >2M →
  SAPI PHP menolak file part (`UPLOAD_ERR_INI_SIZE`) **sebelum** handler `/livewire/upload-file` jalan →
  Livewire menampilkan pesan "failed to upload". **nginx BUKAN penyebab** (`docker/nginx/nginx.conf`
  sudah `client_max_body_size 20M`); `storage/app/private` sudah `www-data`-owned (bukan drift permission
  seperti kelas bug `/tmp`). Livewire config juga belum di-publish → default temp rule 12MB (juga terlalu
  kecil untuk foto high-res). **Fix**: `docker/php/conf.d/zz-boss-uploads.ini` (bind-mount single-file di
  4 service PHP, pola sama `nginx.conf` — bukan dir mount yang akan menyembunyikan `docker-php-ext-*.ini`)
  → `upload_max_filesize=20M`, `post_max_size=25M`, `memory_limit=256M`; `nginx.conf` `client_max_body_size`
  20M→25M (biar sejajar); `config/livewire.php` di-publish, `temporary_file_upload.rules` →
  `['required','file','max:20480']`. **Diverifikasi nyata di server**: sesi login sungguhan +
  `POST /livewire/upload-file` file 6MB (>2M lama, <8M lama — mengisolasi `upload_max_filesize`) →
  `HTTP 200 {"paths":[...]}`; sebelum fix request identik = 422 "failed to upload". Container di-recreate +
  `boss-nginx` di-restart (aturan stale FastCGI upstream), `php -i` mengonfirmasi limit baru live. Artefak
  test di `livewire-tmp` dibersihkan.
- **B. Tombol kamera & galeri terpisah** — `App\Livewire\Concerns\StagesPhotoUploads` (trait, pola sama
  `ValidatesCustomHistoryRange`): "Ambil foto" (`accept=image/* capture=environment`) & "Pilih dari
  galeri" (`accept=image/*` tanpa `capture`). Satu `wire:model` file tunggal tidak bisa "append" (tiap
  `change` menimpa) → tiap sumber punya staging prop sendiri (`cameraPhotos`/`galleryPhotos`), hook
  `updated*` MERGE ke `$newPhotos` lalu kosongkan staging → foto kamera + galeri bisa di satu grid
  pratinjau. Partial `partials/photo-picker.blade.php` dipakai `FiberNodeForm` (create) & `GpsPhotoCapture`.
- **C. Port OTB + simulasi patching** — migration baru (bukan edit Langkah 1): `fiber_nodes.port_count`
  (unsignedInteger nullable, wajib di form saat `node_type=otb`), `fiber_cores.port_number`
  (unsignedInteger nullable = port fisik OTB tempat core diterminasi). `FiberNodeDetail` untuk OTB:
  tabel **"Simulasi Port"** (baris 1..port_count → kosong "belum dipatch" ATAU swatch warna core + `→`
  label node tujuan resolve dari `fiber_cables.to_type/to_id`) + tabel assign (`FiberTopologyService::
  assignCorePort()` — validasi `1 ≤ port ≤ port_count`, unik per OTB, core harus berasal dari OTB itu;
  kosong = lepas patch). `FiberNodeFactory` default `port_count` (node_type default = otb). Assign UI ada
  di `FiberNodeDetail` ("form terpisah kecil"), bukan `FiberCableForm` — brief membolehkan salah satu
  ("atau").
- **D. Test**: `+2` `FiberNodeFormLivewireTest` (foto tersimpan di disk setelah node dibuat; kamera+galeri
  merge; port_count wajib OTB + field OTB-only; port_count persist), `+4` `FiberNodeDetailLivewireTest`
  (simulasi render kosong+terisi; absen untuk non-OTB; port > port_count ditolak; duplikat ditolak),
  `+5` `FiberTopologyServiceTest` (assignCorePort ≤count/duplikat/null-clear/wrong-OTB, otbPortSimulation
  shape). 3 test OTB-save lama diberi `->set('portCount', ...)`.

**Langkah 7 — Bulk save port, koreksi salah-assign + audit, tambah aksesori, sambung OTB↔OLT:**

- **D. Investigasi OLT**: ADA `App\Models\OltDevice` first-class penuh (v0.8.1 "OLT Credential Registry")
  — `BelongsToTenant`+`BelongsToResellerScope`, `nas_id` FK, `olt_model_id` FK → `OltModel`
  (`supported_pon_type` `OltPonType`) → `OltManufacturer`; tabel `olt_devices`, Policy, Service, Livewire
  `/olt-devices`. **3 OLT nyata (2× HSGQ + ZTE C300) ADA sebagai baris** di `boss_db.olt_devices` (id 1/2/4,
  tenant 1). Tidak ada entity `PonPort`. → Desain "model ada": `fiber_cores.olt_device_id` (FK nullable →
  `olt_devices`, `nullOnDelete`) + `fiber_cores.olt_pon_port_label` (string bebas). Keterbatasan diterima:
  OLT-link butuh core dari kabel keluar OTB (tak ada "port uplink murni tanpa core") — technical debt.
- **A. Bulk save**: satu `<form wire:submit="saveAllPorts">` di bawah tabel — validasi SELURUH baris
  (`FiberTopologyService::assignCorePorts()`) sebelum simpan, **all-or-nothing** (1 baris invalid →
  tidak ada yang tersimpan, tiap baris error dilaporkan). Uniqueness bulk = "dua baris BERBEDA klaim satu
  port dalam submit yang sama". Tombol "Simpan" per-baris tetap ada (opsional, `assignPort()`).
- **B. Koreksi salah-assign + audit**: `assignCorePort()` (per-baris) sekarang **auto-lepas** holder lama
  bila port sudah keisi core lain (bukan error "port dipakai"); pindah core ke port baru bukan self-conflict.
  Tabel `fiber_core_port_logs` (`performed_by` nullable, pola `cpe_action_logs`): `old/new_port_number`,
  `old/new_olt_label` (denormalized). Riwayat "3 perubahan terakhir" di bawah tabel Simulasi Port.
- **C. + Tambah Aksesori**: tombol di section "Aksesori di Jalur Ini" → form inline
  (`FiberNodeDetail::addAccessory()`): target = kabel/splitter yang menyentuh node
  (`accessoryTargetsForNode()`), `accessory_type`, lokasi, `expected_loss_db` auto-prefill
  (`suggestedAccessoryLoss()` — `expectedLossFor(ratio)` untuk splitter, `defaultAccessoryLossFor(type)`
  untuk kabel), `measured_loss_db` **wajib**. Reuse `FiberTopologyService::createAccessory()` (Langkah 2).
- **D. Tampilan OLT**: baris `connects_to_olt=true` di Simulasi Port pakai badge indigo "OLT: {nama} -
  {PON label}" alih-alih panah ke nama node.
- **Fix redirect setelah simpan sukses** (dari pesan Agung, digabung): `FiberNodeForm` create+edit →
  `web.fiber-nodes.index` (create dulu redirect ke edit — tak perlu lagi karena create sudah handle GPS/
  foto/splitter sendiri sejak Langkah 5); `OdpEdit` → `web.fiber-nodes.index` (tak ada ODP web list
  tersendiri di v0.5.0 — API-only; halaman "Topologi Fiber" gabungan adalah tempat baris ODP dilist &
  di-Edit); `FiberCableForm::saveCoreColors()` → detail node asal (create cable/`save()` tetap tampilkan
  review inline dulu). Form Aksesori tetap di halaman (Livewire re-render). Splitter ikut redirect
  parent-form (bagian dari `save()`). Gagal validasi → tetap di form (perilaku existing, tak diubah).
- **E. Test**: `FiberTopologyServiceTest` +5 (auto-release per-row, self-move bukan konflik, bulk 2-baris-1-
  port ditolak all-or-nothing, bulk swap valid, olt clears on port null), `FiberNodeDetailLivewireTest` +7
  (per-row auto-release, bulk all-or-nothing + persist-all, OLT display, tambah aksesori + wajib measured),
  redirect test ×3 (`FiberNodeForm`/`OdpEdit`/`FiberCableForm` — sukses redirect, gagal tetap).

**Langkah 8 — Restrukturisasi menu + Peta Topologi dengan waypoint kabel:**

- **A. Sidebar**: cluster top-level BARU "Topology Fiber" (sejajar "Network", bukan sub-menu). "Topologi
  Fiber" + "Kapasitas Jaringan" dipindah ke sana dari cluster "Network" (dihapus juga dari string `active`
  cluster Network). Item + judul halaman "Topologi Fiber" (FiberNodeIndex) di-rename "Daftar Perangkat
  Passive" — sidebar, `<h1>`, dan judul form FiberNodeForm ("Titik Topologi Fiber Baru"/"Edit Titik
  Topologi Fiber" → "Perangkat Passive Baru"/"Edit Perangkat Passive"). Header form kabel/link "Kembali"
  generik dibiarkan.
- **B. Migration `fiber_cable_waypoints`**: `id`, `fiber_cable_id` FK `cascadeOnDelete`, `sequence`
  unsignedInteger, `latitude`/`longitude` `decimal(10,7)`, timestamps, index `(fiber_cable_id, sequence)`.
  `App\Models\FiberCableWaypoint` (+ factory), `FiberCable::waypoints()` HasMany diurut `sequence`. Tanpa
  `tenant_id` — scoped lewat cable (pola sama `fiber_cores`/`fiber_accessories`).
- **C. Halaman "Peta Topologi"** (`App\Livewire\Network\FiberTopologyMap`, `/fiber-topology-map`, di cluster
  "Topology Fiber"): Leaflet+OSM bundled via Vite (`window.fiberTopologyMap`, pola sama `fiberLocationMap`
  Langkah 5). Semua `fiber_nodes`+`odps` bercoordinat jadi marker (warna per `node_type`), **TANPA garis
  kabel default**. Garis muncul hanya saat satu koneksi core dipilih — lewat `?core=<id>` (link "Lihat di
  peta" per-baris di tabel "Koneksi Core" baru di FiberNodeDetail) atau picker di halaman. Warna garis =
  warna core (`FiberColorService::hexForName`, fallback `#6366F1` untuk nama override). Garis = endpoint
  asal → waypoint (urut `sequence`) → endpoint tujuan; lurus kalau tak ada waypoint. Edit: klik garis untuk
  masuk mode edit, klik garis untuk tambah titik belok, seret handle untuk pindah, klik-dua-kali handle
  untuk hapus; "Simpan Rute" → `saveRoute()` → `FiberTopologyService::replaceCableWaypoints()` (hapus semua
  waypoint lama cable itu, insert ulang `sequence` 1..n). Bisa banyak core sekaligus (dibandingkan), pilih
  satu-satu, tak ada "tampilkan semua". Line data ke map lewat event `topology-lines-updated` (map di dalam
  `wire:ignore`).
- **D. Test**: `FiberTopologyMapLivewireTest` (11 — migrasi kolom, waypoint urut `sequence`, render tanpa
  garis default, pilih core → 1 garis warna benar, hide core, `?core=` preselect, `saveRoute` replace bukan
  stack, `saveRoute` list kosong = clear, waypoint tersimpan ikut di line, viewer non-manage ditolak
  `saveRoute` 403, delete cable cascade waypoint), `FiberNodeDetailLivewireTest` +2 (link "Lihat di peta"
  ada + href `?core=`, link disembunyikan kalau endpoint tanpa koordinat), `SidebarNavigationTest` +2
  (cluster "Topology Fiber" + "Daftar Perangkat Passive"/"Peta Topologi" untuk admin-tier, link
  disembunyikan untuk non-admin), `FiberNodeFormLivewireTest` ×2 assertion di-update ke judul baru,
  `FrontendBuildTest` hijau setelah `npm run build`.

**Langkah 9 — Fix peta per-kabel, layer satelit, ekspor KMZ (dari testing Agung):**

- **A. "Lihat di peta" → level KABEL**: unit pilihan di SELURUH fitur peta sekarang selalu `FiberCable`,
  tidak ada satu pun titik interaksi yang minta pilih core individual. `?core=` → `?cable=`;
  `coreLineData()` → `cableLineData()`; `mappableCoreOptions()` → `mappableCableOptions()`;
  `selectedCoreIds`/`showCore`/`hideCore` → `...Cable...`. Warna garis kabel = konstanta netral
  `FiberTopologyService::CABLE_LINE_COLOR` (`#1E3A8A`, biru tua) — BUKAN warna core (satu kabel banyak
  core beda warna). `cableCoreConnections()` sekarang dikelompokkan per-kabel: tabel FiberNodeDetail tetap
  menampilkan SEMUA core, tapi tombol "Lihat di peta" cuma satu di header tiap grup kabel (bukan per baris
  core). Halaman Peta Topologi dapat dropdown "Kabel #id — Node A → Node B" untuk pilih kabel langsung
  dari peta.
- **B. Investigasi `fiber_cables`** — lihat "Investigasi fiber_cables (Langkah 9)" di bawah. 4 baris:
  #2/#3 = sisa data factory (tenant 34, 0 core), #5/#6 = input asli Agung (tenant 1 "ISP Demo"). **Belum
  dihapus — menunggu konfirmasi Agung.**
- **C. Layer satelit**: `L.control.layers` — "Peta" (OSM, default) + "Satelit" (Esri World Imagery,
  `server.arcgisonline.com/.../World_Imagery/MapServer/tile/{z}/{y}/{x}`, gratis tanpa API key), toggle
  standar Leaflet di pojok kanan atas.
- **D. Ekspor KMZ**: tombol "Ekspor KMZ" → `FiberTopologyService::buildTopologyKml()` (DOMDocument native,
  Placemark/Point per node+odp, Placemark/LineString per cable yang koordinat kedua ujungnya lengkap,
  lewat waypoint urut) → `buildTopologyKmz()` (ZipArchive native, entry tunggal `doc.kml`) →
  `response()->streamDownload()`. Tidak ada package baru.
- **E. Test**: `FiberTopologyMapLivewireTest` (15 — termasuk garis 1 per kabel warna `CABLE_LINE_COLOR`
  bukan warna core, `?cable=` preselect, opsi per-kabel, KMZ = zip valid berisi `doc.kml` dengan
  `<Placemark>`/`<Point>`/`<LineString>`, KML skip cable tanpa koordinat lengkap, URL Esri ada di bundle),
  `FiberNodeDetailLivewireTest` ×2 (link per-kabel bukan per-core: tepat 1 "Lihat di peta" untuk kabel
  4-core, `?cable=` ada + `?core=` tidak ada; link tersembunyi tanpa koordinat).

## Investigasi fiber_cables (Langkah 9) — hasil, belum eksekusi hapus

Isi `boss_db.fiber_cables` per 2026-08-31 (semua dicek via `withoutGlobalScopes()`):

| id | from → to | core/tube | tenant | created_at | Verdict |
|----|-----------|-----------|--------|------------|---------|
| 2 | FiberNode#5 (OTB-1) → FiberNode#6 (ODC-1) | 4 / 1 | **34** | 2026-08-31 11:23:48 | **SISA DATA FACTORY** |
| 3 | FiberNode#6 (ODC-1) → Odp#3 (ODP-X) | 2 / 1 | **34** | 2026-08-31 11:23:48 | **SISA DATA FACTORY** |
| 5 | FiberNode#10 (OTB48-Kaliwungu) → FiberNode#11 (C-48) | 48 / 4 | **1** | 2026-08-31 15:57:13 | **ASLI AGUNG** |
| 6 | FiberNode#13 (OTB24-BMR) → FiberNode#14 (Closure-96) | 24 / 2 | **1** | 2026-08-31 19:39:54 | **ASLI AGUNG** |

- **id #1 & #4 sudah tidak ada** (hard-deleted sebelumnya — `FiberCable` tak pakai SoftDeletes). Ini yang
  bikin urutan id "loncat" (#2,#3,#5,#6) dan bikin "Kabel #6" terlihat mencurigakan padahal asli.
- **#2/#3 = sisa data test Claude Code**: tenant 34 "Hoppe-Greenfelder" adalah nama Faker dari
  `Tenant::factory()` (dibuat 2026-08-31 11:23:47, 1 detik sebelum kedua cable). FiberNode#5/#6 + Odp#3 +
  Splitter#4 semua tenant 34, timestamp sama persis — satu burst factory. **0 fiber_cores** di kedua
  cable (createCable selalu generate core; 0 core = dibuat lewat `FiberCable::factory()` mentah / core-nya
  sudah dibersihkan) — makin menegaskan ini artefak verifikasi Langkah 2/3/4, bukan input UI.
- **#5/#6 = asli Agung** di tenant 1 "ISP Demo" (tenant yang dipakai `super_admin@boss.local`): label
  realistis (Kaliwungu/Bumireja — nama lokasi ISP nyata di codebase ini), koordinat Jawa Tengah (-7.53,
  108.80), core lengkap (48/48 & 24/24), `fiber_core_port_logs` 24 baris `performed_by=1` jam 19:40
  (Agung bulk-patch cable #6 lewat UI), waypoint 4+5 baris (Agung tes halaman Peta Topologi Langkah 8),
  1 fiber_accessory + 2 foto di node 10. created_at tersebar sore–malam = pola manusia, bukan burst.

**Rekomendasi hapus (menunggu konfirmasi Agung):**
- HAPUS: FiberCable #2, #3; FiberNode #5 (OTB-1), #6 (ODC-1); Odp #3 (ODP-X); Splitter #4; opsional Tenant
  #34 "Hoppe-Greenfelder" itu sendiri. Tidak ada fiber_cores/waypoint/port_log/foto tersangkut.
- KEEP: FiberCable #5, #6 + FiberNode #10/#11/#13/#14 + semua data turunannya.
- FiberNode #9 (OTB-48CORE) & #12 (OTB24-BMR) — **soft-deleted milik Agung** (tenant 1, workflow
  buat→hapus→buat-ulang). Bukan sasaran hapus; keputusan Agung.

**Cleanup Langkah 9B — DIEKSEKUSI (dikonfirmasi Agung).** Hard-delete: `FiberCable` #2/#3, `FiberNode` #5
(OTB-1)/#6 (ODC-1) (`forceDelete`, SoftDeletes), `Odp` #3 (ODP-X), `Splitter` #4, `Tenant` #34
("Hoppe-Greenfelder", factory) — semua dalam satu `DB::transaction`. Verifikasi pasca-hapus: `fiber_cables`
tersisa #5/#6 (+ #7 yang Agung buat setelah laporan investigasi) dengan data utuh — cable #5: 48/48 core
patched + 4 waypoint; cable #6: 24/24 + 5 waypoint; 72 port_log + 2 accessory + 1 foto tetap ada. Tenant 1
& FiberNode #9-#16 tidak disentuh. **Catatan**: setelah laporan investigasi, Agung sudah lanjut testing —
FiberNode #10/#11/#13/#14 kini soft-deleted olehnya, `FiberCable` #7 + FiberNode #15/#16 baru (tenant 1);
cable #5/#6 sekarang menggantung ke node soft-deleted → otomatis tak muncul di peta (`morphCoords()` hormati
`SoftDeletingScope`), perilaku benar, bukan bug.

**Langkah 10 — Layer Pelanggan + Checklist View & Export:**

- **A. Investigasi sumber koordinat pelanggan**: `Customer` (`customers.latitude`/`longitude`, `decimal:7`,
  nullable, fillable) + `customers.address`/`name`/`status` (`CustomerStatus`). Dibaca
  `OdpLocatorService::findNearestAvailable(Customer)` untuk Haversine — TIDAK ada sumber koordinat lain
  (`WorkOrder` tak punya lat/lng; cuma FiberNode/Odp/Customer/FiberCableWaypoint). **Realita sekarang: 0
  dari 551 customer punya koordinat** → layer "Pelanggan" kosong hari ini, harus degrade rapi (Agung isi
  koordinat nanti / import). `Customer` pakai `BelongsToTenant`+`BelongsToResellerScope` → `topologyMapCustomers()`
  ter-scope sama seperti `topologyMapMarkers()` untuk node.
- **B. Checklist layer di Peta Topologi**: `FiberTopologyService::MAP_CATEGORIES` = `[cable, otb, closure,
  odc, odp, customer]`, `DEFAULT_MAP_LAYERS` = `[otb, closure, odc, odp]` (kabel+pelanggan MATI saat
  pertama buka — prinsip "jangan render semua" dari Langkah 8/9). Leaflet `L.control.layers` overlay
  (checkbox, `collapsed:false`, pojok kanan atas) — satu `L.layerGroup` per kategori, marker masuk grup
  kategorinya, grup default-on ditambahkan ke map saat init. Marker pelanggan: `L.divIcon` kotak merah
  (`#dc2626`, beda dari circleMarker node fiber), popup nama+alamat+status. Layer "Kabel" auto-nyala
  begitu ada kabel dipilih (aksi eksplisit user, tak perlu suruh cari checkbox lagi).
- **C. Checklist di Ekspor KMZ**: tombol "Ekspor KMZ" → panel checklist 6 kategori (`wire:model="exportCategories"`,
  default SEMUA dicentang) + tombol "Download KMZ". `buildTopologyKml(?array $categories)` / `buildTopologyKmz(?array)`
  — `null` = semua (back-compat), selain itu difilter: marker node berdasar `node_type ∈ categories`,
  placemark pelanggan hanya kalau `'customer'` dicentang, `<LineString>` kabel hanya kalau `'cable'`
  dicentang. `normaliseCategories()` buang kategori tak dikenal. Panel disable tombol kalau 0 kategori.
- **D. Test**: `FiberTopologyServiceTest` +3 (`topologyMapCustomers` cuma yang bercoordinat,
  `DEFAULT_MAP_LAYERS` = 4 tipe node saja, `buildTopologyKml` per-kategori: `['otb']` → point OTB tanpa
  closure/pelanggan/linestring, `['cable']` → linestring tanpa point, `['customer']` → "Pelanggan: X"
  tanpa node, `[]` → tanpa `<Placemark>`, no-arg → semua), `FiberTopologyMapLivewireTest` +4
  (`defaultLayers`/`categories` di view + 6 label checklist tampil, `customers` cuma yang bercoordinat +
  alamat, `exportCategories` default 6 + `exportKmz` OK setelah di-set `['otb']`, KML terfilter).
  `FrontendBuildTest` hijau (`boss-customer-marker`/`defaultLayers` di bundle).

**Langkah 11 — Routing OSRM + Cek Jalur ke ODP + kapasitas ODP di popup peta:**

- **A. Investigasi infra (STOP checkpoint, disetujui Agung)**: disk Docker (`/var`) 44 GB free vs ~6 GB
  puncak → aman. Geofabrik tidak punya breakdown per-provinsi Indonesia → extract terkecil yang mencakup
  Jawa Tengah = **Java (`indonesia/java-latest.osm.pbf`, 854 MB)**. Steady-state OSRM ~4,5 GB (image 450 MB
  + `.osrm.*` MLD fileset ~3,5 GB), puncak preprocessing ~5,5 GB, RAM `osrm-extract` ~3 GB (host headroom
  ~17 GB).
- **B. Container `osrm`** (`docker/osrm/Dockerfile` = `ghcr.io/project-osrm/osrm-backend:v5.27.1` +
  `curl`; `entrypoint.sh` first-boot: download extract → `osrm-extract -p car.lua` → `osrm-partition` →
  `osrm-customize` → `touch .osrm-ready` → `exec osrm-routed --algorithm mld --max-alternatives 5`;
  volume persisten `osrm_data`; internal-only, no host port, `http://osrm:5000` di boss-network — pola
  sama librenms/genieacs/docker-stats-proxy). `.env.example`/`.env`: `OSRM_URL`/`OSRM_TIMEOUT`/`OSRM_PBF_URL`.
  `config/services.php` `osrm.url`/`osrm.timeout` (default `http://osrm:5000` / 5s). **Diverifikasi
  end-to-end**: rute nyata 2 titik Kaliwungu (Jawa Tengah) → `code: Ok`, 662 m / 95 s / 14-titik geometry;
  disk `/var` 29→34 GB (+5, sesuai estimasi).
- **C. `App\Services\Network\RoutingService::getRouteOptions(fromLat,fromLng,toLat,toLng)`** → GET
  `{osrm}/route/v1/driving/{lng},{lat};{lng},{lat}?alternatives=true&overview=full&geometries=geojson`,
  `Http::timeout(5)`. Parse tiap `routes[]` → `{label, distance_meters, duration_seconds, geometry, is_fallback}`,
  urut terpendek→terpanjang, opsi ke-0 = **"Rekomendasi"**, sisanya "Alternatif B/C/…" (huruf sesuai
  jumlah rute nyata). Gagal (connection/timeout/non-2xx/`code !== 'Ok'`/routes kosong) → 1 opsi fallback
  garis lurus Haversine `is_fallback:true` label "Estimasi lurus (routing tidak tersedia)" + `Log::warning`
  (tidak silent).
- **D. `App\Livewire\Network\OdpRouteCheck`** (`/cek-jalur`, cluster "Topology Fiber"): titik prospek
  (Ambil lokasi saya / pin geser peta), tautan pelanggan opsional (cari nama/HP → auto-isi + koordinat),
  atau nama/alamat prospek bebas (belum jadi `Customer`). `OdpLocatorService::nearestCandidates(lat,lng,limit)`
  baru — beberapa ODP terdekat (BUKAN cuma 1, TIDAK difilter "ada port kosong"), tiap kandidat + jarak +
  badge kapasitas. `calculateRoutes()` → semua opsi OSRM di peta (garis warna beda, Rekomendasi tebal solid,
  alternatif dashed), catatan bebas per opsi ("Via Jalan A" — tanpa kalkulasi biaya), `saveRoute($i)` →
  `sales_route_notes` (`customer_id` nullable, `prospect_name`/`address`, `from_lat/lng`, `target_odp_id`,
  `route_label`, `route_geometry` json, `distance_meters`, `is_straight_line_estimate`, `note`, `created_by`)
  — murni referensi, nol sentuhan billing. Gate `network_infrastructure.view/.manage` (sama modul fiber;
  akses role sales = keputusan RBAC terpisah — dicatat, tidak diasumsikan).
- **E. Kapasitas ODP di popup peta**: `FiberTopologyService::odpCapacities()` (used = status `used`, sama
  hitung CapacityReport) + `capacityZone(?int)` (threshold IDENTIK `capacity-progress-bar.blade.php`:
  >80 penuh merah / ≥60 hampir penuh amber / else longgar hijau / null tidak diketahui). `capacityReport()`
  di-refactor pakai `odpCapacities()` (nol duplikasi query) — regresi CapacityReportLivewireTest tetap
  hijau. `topologyMapMarkers()` sematkan `capacity` ke marker ODP → popup Leaflet "X/Y port terpakai" +
  badge warna. Kandidat di `OdpRouteCheck` juga pakai `capacityZone()` yang sama.
- **F. Test**: `RoutingServiceTest` (6 — multi-alternatif urut+label, 1 rute = Rekomendasi saja, fallback
  saat unreachable/non-2xx/`code!=Ok`, URL+query benar), `OdpRouteCheckLivewireTest` (9 — kandidat muncul
  setelah titik diset + dispatch, semua alternatif urut + dispatch `routes-updated`, tolak ODP bukan
  kandidat, fallback garis lurus ditandai, simpan note tanpa/dengan customer_id, note fallback flagged,
  non-privileged 403), `OdpLocatorServiceTest` +2 (`nearestCandidates` urut jarak + kapasitas + ODP penuh
  tetap tampil, limit), `FiberTopologyServiceTest` +4 (`capacityZone` threshold, `odpCapacities`/marker/report
  berbagi angka sama, marker capacity null saat total_ports 0). `FrontendBuildTest` hijau (`odpRouteMap`).

**Langkah 12 — Koordinat pelanggan (bind manual) + multi-select layer kabel:**

- **A. Investigasi "ke mana CSV koordinat pelanggan"** — **datanya genuinely tidak pernah ada di DB, tidak
  bisa diselamatkan**. Temuan: 3 CSV di `app/storage/app/imports/` (`all_customers_import.csv` 561 baris,
  `mixradius-cpe-match.csv`, `mac_reference.csv`) — **tak satupun punya kolom koordinat**
  (`all_customers_import.csv` header = `phone,fullname,address,nik,legacy_member_id,legacy_username`;
  address = teks biasa "Dusun Kaliadem Rt 002...", nol lat/lng, nol link Maps). `ImportLegacyCustomers`
  command tidak menyentuh lat/lng. Tidak ada tabel staging/import di Postgres (`\dt` — nol tabel
  `*_staging`/`*_import`). `radius_db` cuma 9 tabel FreeRADIUS standar. Tidak ada CSV ter-track di git
  (`git log --all --diff-filter=A` untuk `*.csv` = kosong), tidak ada `git stash`, tidak ada branch
  koordinat. Satu-satunya kode yang pernah menulis `customers.latitude/longitude` = form registrasi v0.3.0
  (`RegisterCustomer` Livewire + `StoreRegistrationRequest` API) — keduanya `nullable`, tidak pernah wajib.
  **0 dari 551 customer punya koordinat.** Kesimpulan: CSV yang pernah dilihat Agung mungkin file referensi
  berbeda yang tidak pernah masuk, atau ingatan mencampur "address teks" (yang ADA) dengan "koordinat GPS".
  → lanjut Bagian B.
- **B. "Lengkapi Koordinat Pelanggan"** (`App\Livewire\Customers\CustomerCoordinateFill`,
  `/customers/lengkapi-koordinat`, cluster "Pelanggan", di dalam grup `reseller.context`). Daftar pelanggan
  `latitude IS NULL OR longitude IS NULL` (paginated 15, search nama/`cid`/HP), tombol "Set Lokasi" per
  baris → picker Leaflet (`@include('livewire.network.partials.location-map')`, pola sama FiberNodeForm/
  OdpEdit) + "Ambil lokasi saya" → `saveLocation()` menulis **HANYA** `customers.latitude/longitude`
  (`$customer->update([...])` 2 kolom, komentar eksplisit "no relation"). Setelah simpan → hilang dari list
  + otomatis muncul di layer "Pelanggan" Peta Topologi (`topologyMapCustomers()` query `whereNotNull` —
  konsisten, nol kerjaan tambahan). Gate: `authorize('viewAny', Customer)` di mount, `authorize('update',
  $customer)` per-baris (= `customers.manage` ATAU staf reseller sendiri, `CustomerPolicy::update`).
  `$canManage` di list mirror aturan itu (`customers.manage` OR `ResellerUser` aktif).
- **C. Multi-select layer kabel di Peta Topologi** — dropdown+tombol "Tampilkan" lama (`cableToAdd`/
  `addPickedCable`, dihapus) → **checklist** `wire:model.live="selectedCableIds"` (array checkbox) +
  tombol "Pilih Semua"/"Kosongkan" (`toggleAllCables()`). `updatedSelectedCableIds()` hook normalisasi ke
  int + `pushLines()`. Semua kabel tetap warna netral `CABLE_LINE_COLOR` (BUKAN warna beda per kabel).
  Uncheck satu kabel → cuma itu yang hilang, sisanya tetap (`renderLines` redraw yang tersisa). Chips
  "sedang ditampilkan" tetap ada sebagai ringkasan aktif (× = `hideCable`). `showCable`/`hideCable` tetap
  ada (dipakai `?cable=` deep-link + chips).
- **D. Test**: `CustomerCoordinateFillLivewireTest` (7 — list hanya tanpa koordinat (termasuk yang 1 kolom
  terisi = masih incomplete), search nama/cid/HP, `saveLocation` isi 2 kolom + **assert eksplisit
  `WorkOrder::count()===0` / `sales_route_notes`===0 / `odp_ports`===0 / `$customer->workOrders()->count()===0`
  + status/address tak berubah**, drop dari list setelah simpan, validasi range, view-only user → 403,
  no-permission → mount 403), `FiberTopologyMapLivewireTest` +3 (multi-select 2 garis netral sekaligus,
  "Pilih Semua" pilih semua lalu kosongkan, uncheck 1 dari 2 → sisa 1 = kabel yang benar). `FrontendBuildTest`/
  `SidebarNavigationTest` hijau.

**Langkah 13 — 3 perbaikan kecil dari testing Agung:**

- **A. CapacityReport hormati soft-delete endpoint** — `FiberTopologyService::capacityReport()` kategori
  "Kabel Fiber" sekarang `->filter(fn ($c) => $this->cableEndpointsIntact($c))` (exclude kabel yang
  from/to-nya FiberNode soft-deleted), konsisten dengan `morphCoords()` yang sudah dipakai peta/KMZ.
  Kategori "Splitter" juga di-filter (`morphExists($splitter->owner_type, $owner_id)` — splitter yang node
  owner-nya soft-deleted = orphan). Kategori "ODP" **tidak** butuh filter (Odp tak punya SoftDeletes, dan
  peta menampilkan semua ODP tanpa peduli parent — komentar eksplisit di kode). Helper baru:
  `morphExists()` (private, `FiberNode::whereKey()->exists()` hormati SoftDeletingScope; Odp selalu ada),
  `cableEndpointsIntact()` (private).
- **B. `FiberTopologyService::describeCable(FiberCable): string`** (public) — format
  **"Kabel {total_cores} Core {asal} ↔ {tujuan}"** (contoh "Kabel 48 Core OTB48-Kaliwungu ↔ Closure-48").
  `morphShortLabel()` (private) resolve nama dari `fiber_node.local_label` ATAU `odp.code` (bukan bentuk
  "code - name"); endpoint soft-deleted/hilang → fallback **"Titik dihapus"** (tidak crash/null). Dipakai
  di SEMUA teks kabel yang dibaca user: `capacityReport()`, `mappableCableOptions()` (checklist Peta
  Topologi), `cableLineData()` (chip "sedang ditampilkan" + nama LineString KMZ), `cableCoreConnections()`
  (field baru `description`, header grup tabel Koneksi Core FiberNodeDetail), `accessoryTargetsForNode()`
  (dropdown "Terpasang di"), `coreCardData()` (field baru `cable_description`, tabel Assign Port ke Core),
  serta 2 spot splice-diagram di `fiber-node-detail.blade.php` (kartu "Kabel Masuk" + "via {kabel}" kartu
  anak) lewat `topologyService` yang di-pass ke view. Semua `"Kabel #{id}"` yang dibaca user hilang; `#id`
  cuma di URL (`?cable=5`) dan `cable_id`/`data-*` internal.
- **C. Scroll checklist kabel** (`fiber-topology-map.blade.php`) — kontainer checklist `max-h-24
  overflow-y-auto` (~3 baris, sisanya scroll di dalam, TIDAK meluas ke bawah). "Pilih Semua"/"Kosongkan"
  di header, di LUAR area scroll (selalu kelihatan).
- **D. Test**: `CapacityReportLivewireTest` +2 (kabel endpoint soft-deleted hilang dari `capacityReport()['cables']`;
  splitter owner soft-deleted hilang dari `['splitters']`) + 1 di-update (label deskriptif bukan `#id`).
  `FiberTopologyMapLivewireTest` +2 (`describeCable` format benar node↔node & node↔odp & fallback
  "Titik dihapus"; checklist di dalam kontainer `max-h-24 overflow-y-auto`, toggle di luarnya) + 1
  di-update (`cableOptions` label = `describeCable`, tanpa `#`).

**v0.16.0 Core Network Infrastructure Management — SELESAI & DI-TAG.** Langkah 0-13 (cleanup 9B dieksekusi;
container `osrm` verified; draft offline diverifikasi masih jalan). Langkah 0-4 di commit
`396b6ba`/`701445f`/`1b82c61`/`886d02c`; Langkah 5-13 di satu commit `29d51a2` (branch
`v0.16.0-core-network-infrastructure`). Merged `--no-ff` ke `develop` (merge commit `f10c2f9`), tag
`v0.16.0` di merge commit itu. Full regression suite 1332 hijau di branch sprint DAN di `develop`
pasca-merge. Belum di-merge ke `main` (belum diminta).

## Backlog — Sprint UI (Form Publik Teknisi — Polish) — belum ada nomor versi

**Status: Backlog.** Dicatat dari verifikasi manual browser v0.13.4.2.2 (Agung, 2026-10-27). Fungsi
form sudah benar & diterima; ini murni catatan polish tampilan untuk dikerjakan di sprint UI terpisah
(bukan scope v0.13.4.2.x). Fokus: form publik teknisi tanpa login (`resources/views/work-orders/
claim.blade.php` dan `activate.blade.php`):

1. **Kolom input tidak terlihat sebagai kolom** — tanpa border/background/state fokus/tanda wajib `*`;
   sulit dibedakan dari teks biasa oleh teknisi di HP.
2. **Teks bantuan "Minimal 8 karakter" ganda** — muncul di placeholder DAN helper text sekaligus.
3. **Form klaim**: baris alat (tool usage) tampil bertumpuk/berantakan, dan kolom "Jumlah" terlihat
   seperti teks biasa (bukan input yang jelas).

Belum ada decision-gate; jangan mulai implementasi sampai instruksi eksplisit terpisah.

## Backlog — QR Code Modem & ODP (komplain + lookup lapangan) — belum ada nomor versi

**Status: Backlog.** Dicatat dari chat planning cluster v0.12.x, 2026-09-13 — **bukan scope kerja
v0.12.x manapun**, murni pencatatan supaya idenya tidak hilang. Belum ada decision-gate, jangan mulai
implementasi sampai ada instruksi eksplisit terpisah.

Dua fitur QR yang genuinely terpisah dari alur PSB (Pasang Baru), beda tujuan dan beda audiens:

1. **QR di modem** — ditempel fisik saat instalasi. Pelanggan scan saat komplain → otomatis membuka
   WhatsApp dengan pesan template yang sudah menyertakan CID pelanggan (supaya CS langsung tahu siapa
   yang komplain tanpa tanya-tanya). Endpoint **publik, tanpa auth** (pelanggan yang scan, bukan staf
   yang login).
2. **QR di ODP** — ditempel fisik di titik ODP. Teknisi scan di lokasi → tampilkan data pelanggan yang
   terhubung dari ODP itu (buat lookup cepat di lapangan, mis. saat troubleshooting gangguan massal per
   ODP). Endpoint **protected, khusus teknisi** — kemungkinan besar terhubung ke data fiber topology
   v0.16.x (rantai OTB → Closure → ODC → ODP yang sudah ada).

**Perlu didesain sebelum eksekusi** (belum diputuskan, dicatat sebagai pertanyaan terbuka):
- Print-layout QR (ukuran, bahan, cara nempel di modem/ODP).
- Format payload QR itu sendiri (URL langsung? Token? ID terenkripsi?).
- Detail endpoint publik (fitur 1) vs protected (fitur 2) — termasuk apakah fitur 2 perlu terhubung ke
  mekanisme token teknisi yang sedang dibangun di v0.12.3 (Technician-scoped API).

**Kebutuhan cetak fisik (baru, dicatat dari planning chat v0.13.0, 2026-09-14)** — saat teknisi claim
WorkOrder, sistem perlu otomatis generate 2 item cetak: (a) sticker QR modem — ukuran cetak setara kertas
undangan/invitation-size, ditempel di sticker fisik yang sudah ada di modem; (b) label CID pelanggan —
ditempel di titik ODP. Ini soal **PRODUKSI CETAK FISIK saat WO claim**, beda dari poin 1 & 2 di atas yang
soal "scan" oleh pelanggan/teknisi SETELAH instalasi selesai — kemungkinan besar dua kebutuhan ini saling
melengkapi (label CID di ODP bisa jadi bentuk fisik dari "QR di ODP" poin 2 di atas, tapi belum tentu
formatnya sama — perlu diklarifikasi saat decision-gate).

**Trigger baru yang perlu di-scope** (belum ada di catatan poin 1 & 2 lama): WorkOrder claim event.

**Pertanyaan terbuka tambahan** (menyertai kebutuhan cetak fisik di atas):
- Mekanisme cetak: browser print langsung / generate PDF dulu / printer thermal khusus label?
- Apakah 1 trigger cetak menghasilkan kedua item (sticker QR modem + label CID ODP) sekaligus, atau
  terpisah?
- Apakah "label CID ODP" ini item yang SAMA dengan "QR di ODP untuk lookup teknisi" (poin 2 di atas), atau
  dua kebutuhan berbeda yang kebetulan sama-sama ditempel di titik ODP?

**Status tetap Backlog, belum ada decision-gate, TIDAK terkait cluster v0.13.x (WhatsApp 2-Arah)** — meski
sumber idenya sama-sama muncul dari planning chat v0.13.0, kebutuhan cetak fisik ini bukan bagian dari
scope kerja v0.13.1-v0.13.5 yang sedang berjalan.

**Perluasan dari diskusi lanjutan (2026-09-15)** — masih murni exploratory design, belum ada decision-gate
implementasi, dicatat di sini supaya tidak hilang:

- **Trigger diperjelas**: pencetakan dilakukan tim OTB **SEBELUM PSB**, begitu WO diturunkan/di-assign —
  bukan saat teknisi di lokasi. Alasan: data pelanggan + CID + modem sudah lengkap di titik itu,
  menghilangkan risiko human-error input manual teknisi di lapangan.
- **Format QR pelanggan diperjelas**: bukan QR generik, tapi encode `wa.me/62xxx` dengan pesan pra-isi
  yang sudah menyertakan CID (deep link WhatsApp, bukan sekadar identitas). Tetap disertai panduan manual
  di sticker sebagai fallback.
- **Media cetak**: kertas label "Tom & Jerry" (produk umum Indonesia, dijual per "nomor" kode — tiap
  nomor punya ukuran & tata letak grid label yang baku/terstandar per lembar, mis. nomor 107 = 18x50mm,
  nomor 108 = 18x38mm, dst). Fisik kertasnya tetap A4, tapi sudah di-die-cut jadi banyak slot label kecil
  per lembar — jauh lebih ekonomis dibanding cetak A4 polos.
- **Mekanisme cetak yang diinginkan**: sistem generate PDF ukuran A4, isi (QR/CID/teks label)
  diposisikan PERSIS ke koordinat grid sesuai nomor kode kertas yang dipakai (staf tidak perlu atur
  margin/ukuran manual — mirip konsep template Avery). Backend perlu menyediakan SEMUA template koordinat
  grid untuk nomor-nomor kertas Tom & Jerry yang umum dipakai; ADMIN yang memilih dari UI nomor kertas
  mana yang dipakai (bukan hardcoded 1 ukuran).
- **Kebutuhan tambahan penting**: 1 lembar kertas fisik biasanya berisi banyak slot (misal slot 1-10), dan
  slot yang sudah lepas/kepakai sebelumnya (mis. slot 2 sudah kosong dari pemakaian lalu) TIDAK diketahui
  sistem — BOSS App tidak bisa tahu kondisi fisik kertas yang sedang dipegang staf. Solusi yang
  diinginkan: UI harus memungkinkan admin/staf MENYUSUN SENDIRI slot nomor berapa saja yang mau dicetak
  (skip slot yang sudah tidak ada labelnya di lembar fisik yang dipegang), bukan sistem otomatis mulai
  dari slot 1 selalu — supaya sisa label di lembar yang sudah setengah kepakai tetap bisa dimanfaatkan
  tanpa mubazir.
- **Kebutuhan sama (grid/nomor kertas/pemilihan slot) berlaku untuk KEDUA jenis label** (sticker modem DAN
  label ODP) — cukup beda nomor kertas/ukuran yang dipilih sesuai kebutuhan masing-masing.
- **Status tetap Backlog**, belum ada decision-gate implementasi — ini exploratory design discussion,
  belum masuk sprint manapun.

## Backlog — Modul Gudang/Inventory — belum ada nomor versi

**Status: Backlog, ide sangat awal, nol decision-gate.** Disebutkan sekilas dari planning chat v0.13.0,
2026-09-15 — BOSS App butuh fitur manajemen gudang/inventory (stok modem, kabel, perangkat ODP, kertas
label, dan barang operasional lain). Belum ada detail apa pun — baru sebatas "perlu dicatat supaya tidak
hilang". Konteks pemicu: kebutuhan cetak label modem/ODP (lihat entry "Backlog — QR Code Modem & ODP" di
atas) memunculkan pertanyaan turunan soal ketersediaan stok kertas label, yang mengarah ke kebutuhan modul
gudang yang lebih luas.

**TIDAK terkait cluster manapun yang sedang berjalan** — kemungkinan besar jadi cluster/versi besar
tersendiri di masa depan, bukan tambahan kecil ke sprint yang sudah ada. Jangan mulai implementasi apa
pun sampai ada decision-gate eksplisit terpisah.

## Backlog — Integrasi Chatwoot

**Status: Backlog (ide awal, belum discope).** Ide awal dari planning chat v0.13.0 (WhatsApp 2-Arah),
2026-09-14 — belum ada decision-gate, masih tahap ide. **TIDAK terkait langsung ke scope v0.13.1-5 yang
sedang dikerjakan** — perlu chat/decision-gate terpisah kalau mau dilanjutkan.

Chatwoot adalah customer support platform open-source dengan fitur "API Channel" (custom channel generik
via webhook) yang bisa dijembatani ke WhatsApp Gateway custom (Go/whatsmeow) tanpa perlu WhatsApp Business
Cloud API resmi.

**Pertanyaan arsitektur besar yang BELUM diputuskan**: apakah Chatwoot jadi pengganti state machine
percakapan custom yang sedang dibangun di v0.13.2-4, atau tambahan terpisah khusus percakapan CS manusia
(di luar alur otomatis seperti OTP/WA-bot PSB) sementara state machine custom tetap jalan untuk alur
otomatis.

**Catatan teknis relevan**: whatsmeow tidak mendukung interactive button/list message (dikonfirmasi dari
GitHub discussion resmi whatsmeow — fitur itu cuma ada di WhatsApp Business Cloud API resmi Meta), jadi
desain UX Chatwoot (kalau jadi dipakai) tetap harus berbasis teks/balasan biasa, bukan tombol interaktif,
sama seperti batasan yang sudah berlaku untuk state machine custom kita.

## Backlog — Integrasi mutasi.id (Auto-Reconciliation Bukti Transfer)

**Status: Backlog.** Dicatat dari planning chat v0.13.0, 2026-09-14. **TIDAK terkait langsung v0.13.x yang
sedang dikerjakan.**

Pelanggan kadang kirim bukti transfer foto/screenshot lewat WA sebelum sistem bisa otomatis cocokkan ke
mutasi bank. Ide: integrasi ke mutasi.id (atau layanan sejenis — agregator mutasi rekening bank) untuk
reconciliation otomatis, dikombinasikan dengan kemampuan terima media masuk (v0.13.6 — beda scope, itu
cuma nangkep gambar, ini soal cocokkan ke data bank).

**Belum ada decision-gate**: bank/rekening mana yang di-cover, format API mutasi.id, matching
nominal+waktu+nama pengirim, fallback verifikasi manual kalau tidak match otomatis.

## Backlog — Auto-Respons Panggilan WhatsApp Masuk (Call Offer → Reject + Redirect ke Chat)

**Status: Backlog.** Dicatat dari planning chat v0.13.0, 2026-09-14 — soal panggilan WhatsApp/WA Call
(bukan telepon GSM biasa). Berkaitan dengan arsitektur v0.13.x (state machine + listener + Template Pesan
existing) tapi trigger baru (CallOffer) di luar scope v0.13.1-6 yang sudah dikunci — perlu decision-gate
terpisah kalau mau masuk sprint.

Dikonfirmasi via investigasi library: whatsmeow bisa mendeteksi panggilan WA masuk (event `CallOffer` —
dapat nomor penelepon + tipe audio/video, event `CallTerminate` untuk status akhir), TAPI TIDAK bisa
mengangkat panggilan dan menjalankan percakapan suara (IVR) — whatsmeow tidak mengimplementasikan
protokol media/audio WhatsApp Call, cuma signaling metadata.

**Desain yang FEASIBLE**: deteksi `CallOffer` → auto-reject panggilan → kirim WA teks otomatis ke
penelepon, redirect ke alur teks — kalau nomor sudah terdaftar sebagai customer → tanya keluhan langsung
(kalau ada tiket/WorkOrder gangguan aktif untuk customer itu, informasikan status tiket yang sudah ada
alih-alih buat baru); kalau nomor belum terdaftar → tanya CID dulu sebelum lanjut ke keluhan. Ini nyambung
ke state machine yang dibangun v0.13.2-4 (arsitektur percakapan sudah ada, tinggal trigger baru dari
`CallOffer` selain dari `Message`).

Isi pesan reject HARUS bisa diedit admin/reseller dari UI, BUKAN hardcoded — reuse mekanisme Template
Pesan yang sudah ada (`whatsapp_message_templates`, pola reseller-level override dengan fallback default
ISP, dibangun v0.4.0) — tambah 1 template baru bertipe "call_reject" atau serupa ke sistem yang sama,
konsisten dengan template-template existing (OTP, invoice due, dsb), BUKAN bikin sistem template terpisah.

**Belum ada decision-gate**: apakah auto-reject dilakukan segera atau tunggu beberapa detik dulu, variable
apa saja yang tersedia di template (nama pelanggan? CID? nomor?), bagaimana keluhan yang masuk lewat jalur
ini dibedakan dari keluhan biasa (prioritas lebih tinggi karena customer sempat coba telepon).

## Backlog — Transkripsi Voice Note WhatsApp ke Teks

**Status: Backlog.** Dicatat dari planning chat v0.13.0, 2026-09-14. Terkait v0.13.6 tapi transkripsinya
sendiri di luar scope awal v0.13.6 (yang cuma capture+simpan).

Kemampuan MENERIMA voice note (audio/PTT) sudah masuk scope v0.13.6 (media masuk, sama seperti foto —
whatsmeow menangkap `AudioMessage`/PTT lewat event handler yang sama). Tapi TRANSKRIPSI audio ke teks itu
butuh layanan speech-to-text terpisah (misal Whisper API/Google STT) — belum ada decision-gate: provider
mana, akurasi Bahasa Indonesia, biaya per menit audio, apakah transkripsi real-time atau on-demand (baru
ditranskripsi kalau staf klik "lihat teks").

## ✅ DITUTUP (2026-09-21) — Bug Auto-Refresh QR Code di Overview Sesi WhatsApp Gateway

**Status: SELESAI** — diperbaiki 2 tahap di sesi terpisah dari laporan asli ini (2026-09-16): tahap 1
(overlay reload manual + counter `wire:poll` 3s×5x — closure item Backlog "UX Tombol 'Reload'..." di
bawah), tahap 2 (redesign total, lihat "Perbaikan Pasca-Rilis v0.13.1" di atas — "Redesign trigger overlay
reload QR (2026-09-21)"): akar masalah GENUINE ditemukan lewat pembacaan langsung source whatsmeow —
`drainQRChannel()`'s event `"timeout"` NON-PERTAMA (QR channel genuinely habis) sebelumnya nol-efek (cuma
`slog.Warn()`, nol webhook ke Laravel) — sesi nyangkut QR basi tanpa sinyal apa pun, PERSIS gejala yang
dilaporkan di sini. Sekarang webhook `qr_expired: true` + kolom `whatsapp_sessions.qr_expired_at` menutup
gap itu sepenuhnya, dibuktikan empiris (durasi genuinely timeout 160 detik, webhook match persis di detik
yang sama, terhadap sesi test terpisah).

**Catatan asli (di bawah) dipertahankan sebagai jejak.** Ditemukan Agung saat verifikasi manual v0.22.4
(2026-09-16) — sama sekali TIDAK terkait fitur v0.22.4 sendiri (auto-kirim password/lupa password staff),
murni ditemukan kebetulan saat buka halaman `/whatsapp-gateway` di sesi yang sama. Halaman
`/whatsapp-gateway` (tab Overview Sesi) menampilkan teks "Halaman ini otomatis update setiap 3 detik" —
tapi nyatanya QR code yang ditampilkan TIDAK PERNAH berganti sama sekali, walau sudah lama kedaluwarsa.

## ✅ DITUTUP (2026-09-21) — UX Tombol "Reload" Menutupi QR Setelah 5x Gagal Scan

**Status: SELESAI, lalu DIGANTI lagi** — tahap 1 (overlay counter `wire:poll` 3s×5x) dibangun persis sesuai
permintaan ini, lalu diperbaiki lagi visibility-nya (ikon terlalu kecil, overlay terlalu transparan,
dikonfirmasi screenshot Agung). **Tahap 2 (redesign total, "Perbaikan Pasca-Rilis v0.13.1" di atas)**
mengganti TRIGGER-nya dari hitungan "5x gagal" (tebakan waktu) menjadi sinyal GENUINE dari whatsmeow
(`qr_expired_at`) — menjawab pertanyaan terbuka di catatan asli di bawah ("hitungan 5x gagal ini dihitung
dari apa persisnya") dengan jawaban akhir: BUKAN dari hitungan sama sekali, dari event backend asli. Style
overlay (menutupi area QR, gelap, ikon putih besar) tetap sesuai permintaan asli ini.

**Catatan asli (di bawah) dipertahankan sebagai jejak.** Ide dari Agung bersamaan dengan laporan bug di
atas (2026-09-16). Setelah QR gagal di-scan sebanyak 5 kali siklus refresh (5x3 detik = ~15 detik tanpa
hasil), tampilkan tombol "Reload" yang MENUTUPI area QR itu sendiri (bukan ditaruh di pinggir/terpisah
sebagai elemen tambahan).

## ✅ DITUTUP (2026-09-21) — Gap Arsitektur: Tabel `technicians` Tidak Tersinkron dengan `users` + Role Teknisi

**Status: SELESAI — opsi (a) di bawah dipilih dan diimplementasikan** (branch
`auto-sync-technicians-dan-qr-refresh-limit`, patch pasca-rilis atas `StaffService` v0.22.0, tidak ada tag
baru — maintenance fix, bukan sub-versi baru). `StaffService::syncTechnicianStatus(User $user)` sekarang
dipanggil dari `create()`/`update()` (setelah `assignRole()`/`syncRoles()`) DAN `disable()`/`enable()` —
role Spatie 'teknisi' adalah SUMBER KEBENARAN, baris `technicians` MENGIKUTI: punya role → `updateOrCreate`
by `user_id` (name/phone/tenant_id/reseller_id — `reseller_id` diturunkan live dari `reseller_users`,
status Active); tidak/tidak lagi punya role → baris existing (kalau ada) di-set **Inactive, TIDAK PERNAH
dihapus** (histori WO + guard `delete()` di bawah tetap utuh). Staff dinonaktifkan (`disable()`) → technician
ikut Inactive; `enable()` HANYA reaktivasi kalau role SAAT INI masih 'teknisi' (staff yang role-nya sudah
dipindah sementara disabled tidak diam-diam kembali jadi teknisi aktif).

**Konsekuensi DISADARI dan DITERIMA (bukan bug)**: guard `StaffService::delete()` (baris ~321, TIDAK
diubah oleh patch ini) menolak hapus staff selama baris `Technician` APA PUN masih ada — karena auto-sync
sekarang SELALU membuat baris itu untuk siapa pun yang pernah diberi role 'teknisi' dan TIDAK PERNAH
menghapusnya, **staff yang PERNAH sesaat diberi role 'teknisi' (bahkan cuma sekali, lalu dicabut) tidak
akan bisa dihapus lagi lewat `/staff` selamanya** — konsisten dengan guard existing (preservasi histori WO),
bukan perilaku baru, tapi dampaknya sekarang lebih luas karena baris `technicians` jadi otomatis dibuat.

**Backfill**: command baru `technicians:sync-from-staff-roles` (dry-run BY DEFAULT, `--apply` untuk
benar-benar menulis) — dijalankan terhadap DB dev real. **Hasil: 3 baris manual existing (firman/Yusuf/
Sahrul, dibuat 2026-09-20 sebagai tambal sementara) SUDAH SINKRON SEMPURNA dengan role 'teknisi' 3 user
terkait** (user_id/name/phone/status semua cocok persis) — `--apply` genuinely nol perubahan nilai, murni
menegaskan mulai sekarang mekanisme otomatis yang menjaga. Jalur manual `POST /technicians` (REST API
v0.5.0) tetap ada sebagai fallback edge-case, `/staff` jadi sumber utama.

**Opsi (b) (evaluasi hapus tabel `technicians` terpisah) TIDAK dipilih** — opsi (a) sudah menutup gap
operasional yang mendesak (WA japri WO dispatch v0.26.0, otorisasi v0.13.3) tanpa perubahan skema
struktural yang lebih besar.

---

**Catatan investigasi asli (di bawah ini) dipertahankan sebagai jejak, tidak diedit ulang.**

DITEMUKAN 2026-09-17 saat verifikasi manual v0.26.4 (Lapis 2 —
simulasi broadcast japri WA ke teknisi asli, cluster v0.26.0) — bukan bug kode v0.26.x itu sendiri,
melainkan gap data/proses yang sudah ada sejak jauh sebelumnya, baru kelihatan sekarang karena v0.26.3/
v0.26.4 adalah fitur PERTAMA yang benar-benar butuh daftar teknisi aktif yang representatif.

**Akar masalah**: tabel `technicians` (migration v0.5.0, 2026-08-03 — punya kolom `user_id` FK ke `users`
sejak awal, jadi relasi STRUKTURAL memang ada) dan sistem role Spatie `"teknisi"` di `users` (v0.22
Manajemen Staff, migration-migration 2026-08-25) adalah **dua sistem yang sejak awal tidak pernah
diproses-sambungkan** — tidak ada satu titik pun (create staff via `/staff`, assign role, atau lainnya)
yang otomatis membuat baris `technicians` untuk staff baru berrole teknisi. Satu-satunya jalur pembuatan
baris `technicians` adalah `POST /technicians` (`TechnicianController::store()`, REST API murni sejak
v0.5.0, tidak ada UI Livewire sama sekali) — `user_id` wajib diinput manual, TANPA validasi bahwa user itu
punya role Spatie "teknisi". `StaffService::delete()` (v0.22) TAHU tentang tabel `technicians` (guard
mencegah hapus staff yang masih terdaftar sebagai Technician aktif) tapi tidak pernah membuat barisnya.

**Konsekuensi nyata, dikonfirmasi lewat investigasi langsung**: sebelum cleanup closure v0.26.0, 3 staff
role teknisi asli (Firman, Sahrul, Yusuf — nomor HP asli) yang muncul Enabled di `/staff` **genuinely 0
baris di `technicians`**; satu-satunya 2 baris `technicians` yang ada di seluruh database (sebelum
dibersihkan) adalah dummy lama ("TEST - Jangan Hapus", nomor `080000000001`/`080000000002`) dari testing
v0.5.0. `WorkOrderDispatchService::notifyTechnicians()` (broadcast japri WA WO, v0.26.3/v0.26.4) dan
dropdown assign teknisi di `/work-orders` sama sekali tidak "melihat" Firman/Sahrul/Yusuf.

**Status pasca-cleanup closure v0.26.0**: 2 baris `Technician` dummy sudah dihapus (bersama
`WorkOrder #4`'s `technician_id` di-null-kan dulu, dan `WhatsappMessageLog` test terkait) — **`Technician::count()` = 0 di seluruh database saat ini.** Konsekuensi langsung: **broadcast japri individu WO
(`WhatsappEventType::WorkOrderDispatched` ke teknisi, v0.26.3) tidak akan terkirim ke siapa pun sampai gap
ini diselesaikan** (query `Technician::active()` akan selalu kosong). **Notifikasi ke GRUP WA (v0.26.4)
tetap berfungsi normal** — tidak bergantung pada tabel `technicians` sama sekali, sudah terverifikasi
sukses terkirim ke grup asli "Token Wifi - Support - Bajastu".

**Perlu keputusan arsitektur Agung, belum diputuskan**: (a) auto-create/link baris `technicians` otomatis
saat role Spatie "teknisi" diberikan ke seorang staff (di `StaffService::create()`/`update()` atau
sejenisnya), atau (b) evaluasi ulang apakah tabel `technicians` yang terpisah masih diperlukan sama sekali
— mengingat sudah ada `users`+role Spatie sebagai sistem identitas staff yang lebih umum sejak v0.22, atau
(c) opsi lain yang belum terpikirkan sesi ini. Jangan asumsikan salah satu opsi ini benar tanpa konfirmasi
eksplisit — investigasi lengkap (skema, model, semua caller, cross-check 3 staff) ada di riwayat chat
2026-09-17, belum dituliskan ulang di sini secara detail.

## Backlog (v0.22.x) — Portal Self-Service Teknisi (scope akses penuh)

**Status: Backlog, domain v0.22.x (BUKAN v0.13.x). Belum ada decision-gate sama sekali.**

Dicatat dari planning chat v0.13.0, 2026-09-21, saat decision-gate v0.13.4 (klaim WO via signed-link WA)
muncul pertanyaan lebih besar dari Agung: apakah teknisi butuh akses self-service lebih luas ke BOSS App
(bukan cuma klik link klaim/aktivasi WO dari WA), misal lihat riwayat WO sendiri, profil, dsb.

**INI SENGAJA DIPISAH dari v0.13.4** — v0.13.4 cukup pakai signed-URL tanpa login (lihat entry v0.13.4
untuk detail alur klaim/aktivasi/close WO). Kalau nanti mau dikembangkan, ini kelanjutan alami dari v0.22.0
(Manajemen Staff + role teknisi) — bukan bagian WhatsApp Gateway.

## Backlog — Bug Pre-existing (di luar v0.23, ditemukan saat regresi 8.9 2026-10-26)

Ditemukan saat regresi penuh penutupan cluster v0.23.0; **keduanya gagal identik di `develop`** → bukan
akibat v0.23, ditangani di sprint terpisah.

- **`FrontendBuildTest` false positive `claimForm` — SELESAI di v0.13.4.1.1 (patch test + docs saja;
  verifikasi browser DIKONFIRMASI Agung 2026-10-26 — halaman klaim berfungsi, baris partner/alat/modem
  bisa ditambah & dihapus, tanpa submit; merged `develop`→`main`, tagged `v0.13.4.1.1`).** **Koreksi catatan lama (KELIRU)**:
  `window.claimForm` **tidak pernah ada** di `resources/js/app.js` (bukan dihapus — `git log -S claimForm`
  menunjukkan `claimForm` hanya pernah muncul di commit `8a6ed72` v0.13.4.1 dan HANYA di
  `work-orders/claim.blade.php`, tidak pernah di `app.js`; `ae15a5a` BUKAN penyebab). Halaman
  **`/work-orders/claim`** (klaim WO via signed-link teknisi) **TIDAK rusak** — factory `claimForm`
  didaftarkan **inline via `Alpine.data('claimForm', ...)`** di dalam `<script>` pada
  `claim.blade.php` sendiri (pola Alpine standar untuk factory ber-argumen), jadi `x-data="claimForm({...})"`
  resolve dengan benar di runtime (payload form ↔ `WorkOrderClaimController::submit` cocok 1:1;
  `WorkOrderClaim*Test` 16/16 hijau). Yang GAGAL adalah heuristik `FrontendBuildTest` yang terlalu sempit —
  hanya mengecek `window.<fn>` di bundle, tidak sadar sebuah factory bisa didaftarkan inline via
  `Alpine.data()` di halamannya sendiri. **v0.13.4.1.1 (OPSI A)**: `FrontendBuildTest::
  test_every_alpine_factory_...` kini menerima factory yang terdaftar lewat SALAH SATU mekanisme —
  `window.<nama>` di bundle (guard staleness 8 chart factory TETAP utuh) **atau** `Alpine.data('<nama>'`
  inline di blade mana pun; + 2 test baru (jalur inline `claimForm` lulus, kasus negatif factory tak
  terdaftar di mana pun tetap gagal). TIDAK menyentuh `claim.blade.php`/`app.js`/bundle, TANPA
  `npm run build`. **Status v0.13.4.1 "Selesai" tidak berubah.** Konfirmasi akhir (buka signed-link klaim
  WO di browser sungguhan) sudah dilakukan Agung 2026-10-26 — halaman klaim berfungsi penuh, tanpa submit.
- **`WhatsappIncomingMessageWebhookTest > a message that matches nothing gets the generic fallback reply`**
  gagal (juga di `develop`): `whatsapp_message_logs` tidak mencatat `event_type=unrecognized_message_fallback`
  saat pesan masuk tak match apa pun (jalur fallback generik sesi "direct", v0.13.3). Perlu investigasi
  terpisah apakah regresi perilaku fallback inbound atau test yang perlu disesuaikan — bukan scope v0.23.

## Backlog (sinkron dari catatan perencanaan 2026-12-23) — belum ada nomor versi

Hasil pencocokan daftar keinginan Agung (catatan perencanaan) dengan kode di `develop` (audit read-only
2026-12-23). HANYA butir berstatus SEBAGIAN/BELUM yang belum tercatat di tempat lain di ROADMAP ini yang
didaftarkan di bawah. Butir yang SUDAH tercatat tidak diulang: Client Area pelanggan (v0.11.0), polish form
publik teknisi (Backlog Sprint UI), QR Modem/ODP + cetak label + Gudang (Backlog tersendiri), penamaan ONU
"Nama - CID" (cluster v0.23), biaya Prorata/Promo/Diskon/Fee Seller/audit biaya/status perangkat per unit/
backfill MixRadius + sewa di Perpanjang (Backlog v0.27.x di baris v0.27.0). Belum ada decision-gate untuk
butir mana pun di sini — jangan mulai implementasi tanpa instruksi eksplisit + penomoran versi saat dipilih.

**Dipindah ke cluster v0.30.0 (lihat baris tabel v0.30.0 di atas):** "Daftar Pelanggan — kolom tambahan"
→ **v0.30.1 (Selesai)**; "Form Tambah Pelanggan — PPPoE manual / override tagihan" → **v0.30.2/v0.30.3**;
"Perangkat CPE — status per-port LAN" → **v0.30.4**. Butir lain di bawah ini tetap backlog tanpa nomor.

- **Hak akses granular ala MixRadius — role Manager/Reseller-Operator + UI kelola izin.** BELUM: role yang
  ada hanya `superadmin`/`administrator`/`noc`/`customer_service`/`teknisi`/`billing`/`finance`/`sales_*`
  (tidak ada `manager`/`reseller_operator`); tidak ada UI kelola role/permission (tanpa Filament, tanpa
  `RoleController`/`PermissionController`) — toggle per-izin, sembunyikan menu per-izin dari UI, dan filter
  Owner Data belum ada. Menyentuh RBAC inti (hati-hati, BOSS-005). Sedang-besar. Beririsan dengan v0.19.0
  (Feature Toggle) tapi berbeda (ini manajemen role/izin, bukan on/off modul).
- **Modul Token/Hotspot (Agent) — penerbitan voucher/user + penjualan.** SEBAGIAN: "Profil Hotspot"
  (`hotspot_packages`, template paket) + pemisahan `usage_type` IP Pool (ppp/hotspot/general) sudah ada,
  dan cetak template voucher ada di Backlog v0.21.0; yang BELUM: penerbitan voucher/user Hotspot aktual
  (model `HotspotUser`/kode voucher, generate batch), konsep "Agent" penjual token, dan alur jual/pakai
  token end-to-end di RADIUS+UI. Besar. Nama "Agent" memang sengaja dikosongkan sejak rename v0.9.1.
- **Auto-provisioning VLAN/koneksi via UI fleet-wide (tanpa hardcode).** SEBAGIAN: `RemoteWanConfig`
  (`/remote-config`, provision `default-wan`/preset `boss-auto-wan`) + `ProvisioningProfile` (ZTP v0.23)
  sudah ada, TAPI auto-WAN `enabled` masih scoped ke 1 SN modem uji (`CMDCA21C01E7`) dan belum ada fallback
  pasif berbasis profil untuk fleet (butuh SN allowlist + argumen preset pindah dari singleton ke profil —
  lihat catatan v0.23.8.7). Tujuan: admin atur VLAN/koneksi yang boleh auto-provisioning dari UI untuk
  banyak NAS, tanpa nilai Bajastu ter-hardcode. Sedang.
- **Perubahan generate script Mikrotik — menunggu rincian Agung.** Placeholder: `MikrotikScriptGenerator`
  (VPN/RADIUS/WAN) dan RouterOS live-push (`customer_ip_pools`/`NetworkProfileGroup`, v0.14.x) sudah ada;
  perubahan spesifik yang diinginkan belum dirinci. Tidak bisa diukur sampai detail diberikan.
- **Firewall FORWARD router-side — accept `172.28.0.224/27` sebelum drop `connection-state=invalid`.**
  SEBAGIAN/open: sisi kontainer (iptables WireGuard node, MASQUERADE/FORWARD ke blok infra) sudah
  digeneralisasi (v0.8.4); sisi ROUTER Mikrotik, rule eksplisit accept blok infra sebelum rule drop-invalid
  dilaporkan masih open di CLAUDE.md (Agung sempat menonaktifkan seluruh FORWARD chain untuk membuktikan,
  lalu mengaktifkan lagi apa adanya). Butuh akses router + keputusan Agung; tidak diverifikasi di audit ini
  (dilarang login router). Kecil-sedang.
- **WA Gateway sebagai produk jual mandiri (multi-klien).** BELUM: gateway Go/whatsmeow saat ini internal
  (multi-sesi per reseller untuk BOSS App sendiri), bukan produk yang dijual terpisah ke klien luar dengan
  billing/isolasi/panel sendiri. Besar; beririsan dengan v0.25.0 (arsitektur multi-tenant SaaS) — perlu
  keputusan strategis dulu.
- **STOP/BERHENTI via WA → opt-out otomatis + rate limit kirim per reseller.** SEBAGIAN: opt-out pelanggan
  (`customers.auto_notify_opt_out`, v0.28.1), ramp-up plafon kirim otomatis, cooldown lintas jalur, dan
  rate limit per-TENANT (`customer_auto_send_daily_cap`, cluster v0.28) sudah ada. Yang BELUM: handler kata
  kunci inbound "STOP"/"BERHENTI" di `WhatsappIncomingMessageService` yang otomatis men-set opt-out
  (sekarang opt-out hanya lewat field/UI admin), dan rate limit kirim per-RESELLER (hanya per-tenant/global
  sekarang — lihat deferred "rate limit setting per-reseller"). Kecil-sedang.
