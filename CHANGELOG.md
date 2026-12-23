# Changelog

Format bebas mengikuti sprint di `docs/ROADMAP.md`. Setiap versi dicatat saat
tag dibuat (RULE BOSS-013).

## v0.30.1 — Daftar Pelanggan setara MixRadius — DITUTUP 2026-12-23

**SELESAI — merged `develop`→`main`, tag anotasi `v0.30.1` pada merge commit
`main`.** Cabang topik `v0.30.1-daftar-pelanggan`. Sub-versi pertama cluster
**v0.30.0 "UI Operasional Pengganti MixRadius" (In Progress)**. Agung menguji
lewat browser + HP dan menyetujui merge + tag. Tanpa regresi penuh (itu
v0.30.5); test scoped Feature/Customers + FrontendBuildTest hijau (154), Pint
bersih.

**Kolom baru Daftar Pelanggan** (urutan CID·Nama·Telepon·Paket·Owner Data·
Status·Koneksi·Diperpanjang·Jatuh Tempo·Aksi): **Paket** dari
`customers.ppp_package_id`; **Owner Data** dari `customers.reseller_id` (NULL =
"Langsung"); **Diperpanjang** = `paid_at` invoice LUNAS terakhir (abaikan
batal/belum lunas). Ketiganya + filter Owner Data **hanya untuk admin**
(`EnsureAdminPanelAccess::userHasAccess`); Referrer murni tidak melihatnya.

**Filter Owner Data** (Semua/Langsung/per-reseller, divalidasi server — id
tenant lain → 0 baris, global scope tenant tak dilepas). **Urut kolom** (CID/
Nama/Paket/Owner/Status/Diperpanjang/Jatuh Tempo) whitelist server, NULL selalu
di bawah pada kedua arah (`(expr) IS NULL ASC`, portabel PG+SQLite), tie-break
`id`, berlaku seluruh data. **Tampilan HP**: kartu + dropdown "Urutkan", target
sentuh ≥44px, input ≥16px. **Export CSV** mengikuti filter+urutan semua halaman:
izin baru **`customers.export`** (admin-tier, dicek server), streaming per-halaman
tanpa N+1, UTF-8 BOM + pemisah titik koma, netralkan formula injection (sel
diawali `= + - @` TAB/CR), **tanpa NIK/kredensial**, log (user/waktu/jumlah/
filter tanpa kata pencarian).

**BOSS-006**: logika query di `CustomerListQueryService` (satu sumber kebenaran
query daftar + export) + `CustomerCsvExportService`; tanpa join lintas-DB.
`CustomerPolicy::export`. Izin diseed; pembanding role membuktikan hanya
`customers.export` bertambah (superadmin + administrator).

**Diketahui / direncanakan v0.30.2:** paket `sell_price=0` → `monthly_amount=0`
→ **invoice Rp0** tetap terbit (`InvoiceService::generateForPeriod` tanpa guard
0) — dibereskan di v0.30.2 bersama override harga/tanggal tagih per pelanggan.
**Index `invoices(customer_id)`** belum ada → urut Diperpanjang/Jatuh Tempo
memakai subquery korelasi seq-scan `invoices` (92ms @698 invoice, masih <100ms;
default 1.16ms) — **direncanakan ditambah di v0.30.2** sebelum volume invoice
membesar.

**Rilis**: branch topik di-checkout live, `npm run build` (kelas Tailwind
arbitrary baru), `optimize:clear`+`view:clear` (www-data), `db:seed
RolesAndPermissionsSeeder` (izin `customers.export`). Verifikasi live read-only:
rute tak 500, 14 varian urut jalan di PostgreSQL, invarian Langsung=total=export
(549 tenant-1), Diperpanjang terisi=172, 5 spot-check cocok invoice.

## v0.29.3 — Bot Menu WA Pelanggan + Ganti WiFi Mandiri — DITUTUP 2026-12-23 (SEKALIGUS TUTUP CLUSTER v0.29.0)

**SELESAI — merged `develop`→`main`, tag anotasi `v0.29.3` pada merge commit
`main`.** Cabang topik `v0.29.3-bot-wa-wifi`. **Ditutup TANPA uji ulang live**
karena sesi WA "direct" di-logout WhatsApp (403, masa tinjauan) 2026-12-23
15:33 — keputusan Agung. **Regresi penuh (pengganti v0.29.4) + penutupan
cluster v0.29.0 digabung ke penutupan ini.**

**Fitur inti (rilis awal):** bot WhatsApp menu pelanggan (identifikasi nomor →
menu) + 4 aksi mandiri — (1) konfirmasi pembayaran + foto bukti, (2) ganti nama
WiFi, (3) ganti password WiFi, (4) lampu merah/internet mati (cek + tiket), (5)
keluhan lain → jeda CS. Nomor keluarga per pelanggan. Pengaturan Bot WhatsApp
(saklar/daftar izin/jeda/batas). **4 tabel aditif**: `customer_family_numbers`,
`whatsapp_bot_sessions`, `whatsapp_bot_settings`, `cpe_wifi_manual_requests`.
**24 template bot** (grup "Bot Pelanggan", termasuk `bot_wifi_manual_handoff`).

**Isolasi data uji (OPSI 1):** modem uji `CMDCA21C01E7` (GenieACS
`EC9B2D-H3%2D2S%20XPON-CMDCA21C01E7`) terikat ke pelanggan **id=34 "Agung
Haryanto"** sebagai `CpeDevice` id=462; daftar izin bot HANYA `6287884374939`.
Backup SSID/password SN ini di `/opt/boss-backups/v0.29.3-cmdca21c01e7-*`
(terenkripsi, perm 600). Bot TETAP ON (tak berefek selama WA logout).

**Perbaikan hasil uji live Agung (2026-12-23 13:37–14:40):**
- **Akar "ganti SSID gagal <1 detik"**: `CpeActionService::changeWifi` — gerbang
  tolak-offline dan jalur penerapan sama-sama bergantung connection request,
  yang untuk fleet CMDC/CT-COM **selalu balas HTTP 202** (CR tak pernah 200)
  meski modem Inform berkala ~60 dtk. **Fix (terbukti hardware):** gerbang kini
  menilai **kesegaran `_lastInform` ≤ 15 mnt** (`services.genieacs.wifi_change_online_minutes`),
  bukan CR sinkron; task 202 **TIDAK dihapus** — dibiarkan menunggang Inform
  berkala berikutnya (SSID benar-benar berubah dalam ~80 dtk pada CMDCA21C01E7);
  baca-balik SSID lewat nilai, password lewat **konfirmasi task dikonsumsi**.
  Menu 4 ikut pakai reachability baru.
- **Batas harian**: hitung **hanya `Delivered`** (sukses) — percobaan gagal tak
  menghabiskan kuota; dicek di awal; teks baru `{jenis}`/`{batas}`.
- **Pilihan tidak dikenali**: petunjuk band & konfirmasi **bernomor ke bawah**.
- **`{perusahaan}` di bot = `legal_name`** (invoice/kuitansi tetap `brand_name`).
- **Tiket menu 4 tak nama-dobel** (scope Customer: `label()` sudah = nama).
- **Handoff kegagalan** (2.5): ringkasan ke **grup teknisi** (route
  `outage_group_alert`, template editable `bot_wifi_manual_handoff`) tanpa
  password; `cpe_wifi_manual_requests` menyimpan password baru **terenkripsi**,
  tampil hanya untuk izin `cpe_devices.manage` di panel Detail CPE, "Tandai
  Selesai" me-redact; retensi 7 hari (`cpe:prune-wifi-manual-requests` 03:45).
  Pelanggan diberi tahu permintaannya **diteruskan ke teknisi**.

**Insiden cache worktree 2026-12-23 12:28 (TASK A):** `wt.sh` me-mount storage
LIVE ke container worktree → compiled `sidebar.blade.php` versi worktree
(memanggil route `web.settings.whatsapp-bot` yang tak ada di develop) menimpa
cache view live → 500 semua halaman ber-sidebar. Dipulihkan `view:clear`;
**`wt.sh` diperbaiki** (storage/bootstrap-cache worktree sendiri) + aturan
governance di CLAUDE.md (commit `cd2152a`).

**Temuan uji live yang BUKAN bug (dicatat):** `{perusahaan}` "TOKEN WIFI" = nilai
`brand_name` Pengaturan Perusahaan (bukan salah sumber); AMBIL Sahrul BERHASIL
(G0707 in_progress); "diam" saat Agung quote "Ambil" = nomor uji = nomor bot
sendiri → gateway buang `IsFromMe` (K3 untuk nomor teknisi lain memang membalas);
"status 5" = HTTP 502 transien (sesi direct down saat rilis), sudah hilang.

**UTANG UJI LIVE** (ditutup tanpa verifikasi karena WA logout — patch v0.29.5 bila
bermasalah): (1) ganti SSID 2.4/5/keduanya sukses via Inform berkala, (2) ganti
password + batas harian kalimat baru, (3) handoff kegagalan ke grup + panel
Detail CPE, (4) menu 4 nama tiket tak dobel, (5) AMBIL/K3 dari nomor teknisi
LAIN (bukan nomor bot), (6) menu 1 foto bukti, (7) menu 5 jeda CS, (8) sapaan
legal_name. **Prasyarat uji ulang: pair ulang sesi WA "direct"** (QR/Kode Pairing
di `/whatsapp-gateway`).

**DATA UJI DIPERTAHANKAN sengaja** (untuk uji ulang): `CpeDevice` id=462
(`CMDCA21C01E7`) terikat id=34. **Cara melepas kelak:** hapus `CpeDevice` 462
(+ pulihkan SSID "Tugirun" bila berubah; password TR-069 tak bisa dipulihkan),
set `WhatsappBotSetting::forTenant(1)` daftar izin sesuai kebutuhan.

Regresi penuh + potret akhir cluster: lihat entri ROADMAP v0.29.0 CLOSED.

## v0.29.2 — Perbaikan Preset `default` GenieACS (konvergen) + Retensi Fault Non-task — DITUTUP 2026-12-21

Sub-versi kedua cluster v0.29.0. **SELESAI — merged `develop`→`main`, tag anotasi
`v0.29.2`, 2026-12-21 (Agung uji UI: OK).** Cabang topik
`v0.29.2-genieacs-preset-default`, Fase 1 (implementasi + uji 3 modem
uji); Fase 1b (uji MAX_COMMIT 256 + 2 ZTE) + Fase 2 (rollout fleet + retensi ON)
dijalankan 2026-12-21 atas keputusan Agung. Keputusan Agung: Paket A + B + D.

- **Pecah bundel satu-channel `default` menjadi 4 channel/preset terpisah
  (Keputusan D)** — nama konsisten berawalan `boss-`:
  - **`boss-discovery`** (`docker/genieacs/presets/boss-discovery.js`) — penemuan
    struktur + leaf lambat: SSID/Enable/KeyPassphrase/PreSharedKey, UpTime,
    X_CU_SerialNumber + LANHostConfigManagement.MAC (fallback MAC), MAC via
    `WANPPPConnection.*.MACAddress`, dan penemuan SET container
    WLANConfiguration / WANPPPConnection / WANIPConnection.
  - **`boss-hosts`** (`boss-hosts.js`) — Connected Clients (`Hosts.Host.*`
    HostName/IPAddress/MACAddress/Active). **Uji Fase 1 menemukan channel ini
    TIDAK konvergen di device ber-host-banyak** (CMDCA473340F, 19 host) di bawah
    cap 128 commit — rediscovery `Hosts.Host.*` terlalu berat, re-fault
    too_many_commits/rpcs tiap retry (lintas semua varian yang diuji:
    AssociatedDevice ada/value-only/dihapus, `{path}` 4-leaf/1-leaf). AssociatedDevice
    untuk sementara DIHAPUS dari channel ini (terbukti BUKAN penyebab, dan tak
    dibaca kode BOSS). **MENYIMPANG dari Keputusan D — bentuk final boss-hosts
    DIPUTUSKAN opsi A (Fase 1b): MAX_COMMIT=256 diuji & GAGAL (fault `too_many_rpcs`
    tak diatur MAX_COMMIT) → kembali 128, terima fault boss-hosts terisolasi.**
    Isolasi tetap bekerja:
    fault boss-hosts TIDAK menghentikan baca RX/PPPoE/SSID/MAC.
  - **`boss-optical`** (`boss-optical.js`) — RX/TX optik (isi identik
    `default-optical.js`).
  - **`boss-pppoe`** (`boss-pppoe.js`) — leaf PPPoE pelanggan (isi identik
    `default-pppoe.js`).
  Fault discovery WAN/WLAN tidak lagi menghentikan baca RX optik / PPPoE.
- **Perbaikan konvergensi (akar non-konvergensi):**
  - **A** — `{path}` objek wildcard WAN/WLAN diturunkan dari `minutes` (60 dtk,
    == interval Inform device → re-walk pohon TIAP Inform → ratusan–1.019
    GetParameterNames/sesi) → **`daily`** (discovery) / **`hourly`** (hosts,
    Keputusan D). `{value}` tetap `hourly`/`daily` seperti semula.
  - **B** — indeks hardcode spekulatif DIHAPUS (`WLANConfiguration.{1,4,5}.
    AssociatedDevice`, `WANConnectionDevice.{1,2}.WANPPPConnection.{1,2}.
    MACAddress` — pemicu ±48% balas 9005) → wildcard di bawah instance yang
    benar-benar ditemukan. Semua path yang DIKONSUMSI BOSS diverifikasi tetap
    terbaca (resolver `CpeParameterResolverService`/`CpeConnectedHostsService`
    menelusuri seluruh instance via `sortedInstanceKeys`, jadi wildcard = sumber
    yang sama, nol 9005).
- **`apply.sh` ditulis ulang** — perbaiki env mongo yang rusak
  (`MONGO_DB_*` → `MONGO_INITDB_ROOT_*`, konek `/admin` lalu `getSiblingDB`),
  pasang 4 preset+provision `boss-*` idempoten (precondition dari
  `BOSS_PRESET_PRECONDITION`), dan opsi `$set` precondition preset `default`
  (`DEFAULT_PRESET_PRECONDITION`). Preset/provision `boss-auto-wan`/`default-wan`
  TIDAK disentuh.
- **Retensi fault channel NON-task** (`genieacs:prune-tasks`, Keputusan 3) — opsi
  `--fault-older-than-days` (default config `services.genieacs.fault_retention_days`
  = 14), saklar `services.genieacs.fault_retention_enabled` **default OFF** (hanya
  dinyalakan Fase 2). Dry-run default; task_* tetap jalur pasangan/yatim lama.
  Fault yang masih berulang (timestamp segar) otomatis dikecualikan oleh ambang
  umur. Test terfokus 4 kasus baru (filter channel, ambang umur, dry-run, saklar
  OFF nol hapus) hijau.

### Fase 1b — uji MAX_COMMIT=256 (opsi C) + 2 ZTE baru (2026-12-21)

**Hasil: opsi C GAGAL untuk boss-hosts → adopsi opsi A** (kembali 128, terima
fault boss-hosts terisolasi di device ber-host-banyak). `GENIEACS_MAX_COMMIT_ITERATIONS`
dinaikkan 128→256 di `docker-compose.yml` (1 recreate cwmp), observasi 60 menit:
- **boss-hosts CMDCA473340F (19-20 host) TETAP tak konvergen di 256** — fault-nya
  `too_many_rpcs` (batas JUMLAH RPC per sesi), BUKAN `too_many_commits`;
  `MAX_COMMIT_ITERATIONS` tidak menyentuh batas RPC → 256 nol efek. Fault basi
  dihapus dulu agar uji adil → re-fault r1→r3 sepanjang jam.
- **2 ZTE unbound baru KONVERGEN PENUH di semua channel termasuk boss-hosts**:
  `ZICG297B8C3E` (ZTE F663NV3a, 3 host), `ZICG2966A794` (ZTE M63X XPON, 10 host)
  — faults=0 sepanjang jam. (`ZICG298D5FA2` dormant dibiarkan, keputusan 4.)
- CMDCA20FA849 faults=0; beban cwmp tak memburuk (CPU ≤ baseline 40%, MEM stabil
  ~0,5 GiB); fleet default stabil; RX/PPPoE/SSID/MAC keempat device terbaca &
  segar — termasuk CMDCA473340F yang terbaca MESKI boss-hosts fault (isolasi).
- **MAX_COMMIT dikembalikan 256→128** (restart digabung dengan restart Fase 2).
- **AssociatedDevice DIHAPUS PERMANEN dari boss-hosts (keputusan Agung Fase 1b)**
  — final, bukan "pending"; nol fungsi BOSS yang bergantung + firmware fleet tak
  mengeksposnya via wildcard.

### Fase 2 — rollout fleet + retensi fault non-task ON (2026-12-21)

- **Preset boss-* precondition → `true` (SELURUH fleet); preset `default`
  DINONAKTIFKAN** dengan precondition never-match
  (`DeviceID.SerialNumber = "__BOSS_DEFAULT_DISABLED__"`, TIDAK dihapus — mudah
  rollback). `boss-auto-wan`/`default-wan` tak disentuh. 1 recreate cwmp (gabung
  revert 128). IP cwmp di-pin → nginx stream 7547 tak terputus.
- **91 fault channel `default` yatim dihapus** → 0, nol regenerasi (konfirmasi
  preset default benar-benar mati; sudah dibackup Fase 0).
- **Retensi fault non-task ON** — `GENIEACS_FAULT_RETENTION_ENABLED=true` di
  `app/.env` (dibaca Dotenv per proses fresh; config tak di-cache → recreate/
  nginx TIDAK diperlukan untuk var ini, diverifikasi `config()=true`). Dry-run:
  **0 fault non-task >14 hari saat ini** (mekanisme bersenjata; prune terjadwal
  02:30 akan menghapus saat ada yang menua). `--execute` lewat NBI saja.
- **Observasi fleet 60 menit — LULUS, tanpa STOP/rollback**:
  - boss-optical/boss-pppoe: **0 selama ~52 menit**, lalu 2-3 device di akhir
    (GM220-S/H3-2s/M63X — device yang juga fault discovery, kemungkinan transien
    saat jendela discovery sekali/device) — jauh di bawah ambang STOP 20, tidak
    naik mendekatinya.
  - boss-hosts: plateau ~63→71 device ber-host-banyak (fault terisolasi, opsi A).
  - boss-discovery: 0 (konvergen; 1-2 device transien di akhir).
  - Fleet `default`: 0 (mati bersih, nol regenerasi).
  - Outage Engine tak terganggu: online_total 305-311 (baseline 309, drop maks
    ~1,3% ≪ 5%); `outage:vlan9-sweep` & `cpe:sync-device-status` DONE tanpa error.
  - laravel.log: **0 error PRODUKSI** (11 `testing.ERROR` berasal dari full test
    suite paralel, bukan rollout).
  - cwmp CPU 8-48% / MEM 463-520 MiB (≈ baseline), tak memburuk.
  - 5 sampel pelanggan beragam model (GM220-S/F663NV9/M63X/H3-2s/GL-01): RX
    terbaca semua (Kasimin RX -20,32→-20,46 = segar); PPPoE/SSID/MAC terbaca 4/5
    (Narti F663NV9 pppoe/mac null — pra-ada, identik sebelum/sesudah, bukan
    regresi rollout).

### Konfigurasi & rollback v0.29.2

- **`GENIEACS_MAX_COMMIT_ITERATIONS`** ada di `docker-compose.yml` (service
  `genieacs-cwmp`, literal, bukan `${VAR}`). Nilai final v0.29.2: **128** (opsi
  A). Ubah = edit nilai → `docker compose up -d --no-deps genieacs-cwmp`
  (recreate; IP cwmp di-pin `${GENIEACS_CWMP_INTERNAL_IP}` → 7547/nginx stream
  tak terputus). **`too_many_rpcs` tidak diatur var ini** — menaikkannya tak
  menolong boss-hosts di device ber-host-banyak.
- **4 channel boss-*** (`boss-discovery`/`boss-hosts`/`boss-optical`/`boss-pppoe`)
  + `default` (disabled never-match) + `boss-auto-wan` dikelola via NBI REST
  (`PUT /presets/<id>`). Fault `boss-hosts` `too_many_rpcs` di device ber-host-
  banyak = keterbatasan DITERIMA (isolasi menjaga RX/PPPoE/SSID/MAC segar).
- **Retensi fault non-task**: saklar `GENIEACS_FAULT_RETENTION_ENABLED`
  (`app/.env`, default OFF di kode), ambang `GENIEACS_FAULT_RETENTION_DAYS` (14).
  `genieacs:prune-tasks` (dry-run default; terjadwal 02:30 `--execute`) — hanya
  hapus fault channel NON-`task_*` > N hari; task_* & pasangannya jalur v0.29.1.
- **Rollback** (`/opt/boss-backups/genieacs-v0.29.2-20261220T211647/`):
  `sh rollback.sh --execute` → mongorestore presets+provisions pra-v0.29.2
  (hapus boss-*, `default`→"true"), lalu `docker compose restart genieacs-cwmp`.
  MAX_COMMIT dari `docker-compose.yml.pre-maxcommit256-*`. app/.env:
  `GENIEACS_FAULT_RETENTION_ENABLED=false`.
- **Live drift sengaja di `/opt/boss-app` (develop checkout), direkonsiliasi saat
  TUTUP SUB-VERSI**: `app/config/services.php` + `app/app/Console/Commands/GenieAcsPruneTasks.php`
  (di-`git checkout` dari cabang topik agar retensi jalan live), app/.env saklar
  ON. Preset boss-* hidup di mongo GenieACS (via NBI), bukan di file repo.

### Penutupan v0.29.2 (verifikasi TUTUP SUB-VERSI, 2026-12-21)

- **Fault per channel akhir** (NBI): `boss-hosts` **71** (terisolasi, diterima),
  `boss-optical` **1**, `boss-pppoe` **1** — keduanya device SAMA `ZICG297BC00E`
  (M63X XPON, fault `session_terminated` transien ~2 jam, ≤10 & turun dari watch
  item Fase 2 2–3). `default`=0, `boss-auto-wan`=0, `task_*`=0 (prune efektif),
  `boss-discovery`=0.
- **Preset live = state diharapkan**: 4 boss-* precondition `true`, `default`
  never-match (`__BOSS_DEFAULT_DISABLED__`), `boss-auto-wan` ter-scope
  `CMDCA21C01E7` utuh. `MAX_COMMIT_ITERATIONS`=128.
- **Prune 02:30 WIB** jalan: 9 task dihapus / 0 fault. Retensi fault non-task
  `config()`=true, 14 hari (prune berikutnya bertindak saat fault non-task menua
  >14 hari; 0 kandidat sekarang).
- **Outage** online 306 vs baseline 309 (−1% ≪5%); `outage:vlan9-sweep` &
  `cpe:sync-device-status` DONE tanpa error; laravel.log 0 error produksi baru.
- Live drift `/opt/boss-app` (services.php + GenieAcsPruneTasks.php) direkonsiliasi
  lewat merge topik→develop; backup `/opt/boss-backups/genieacs-v0.29.2-*`
  dipertahankan.

## v0.29.1 — Tambal Probe GenieACS (skip offline + dedupe) + Net-nol refreshObject + Retensi Task

Sub-versi pertama cluster v0.29.0 "Perawatan GenieACS", menindaklanjuti audit
read-only 2026-12-19. Menghentikan churn task/fault GenieACS dari probe ke modem
offline + membersihkan backlog ±173k task basi + retensi harian. Merged
`develop`→`main`, tagged `v0.29.1` (2026-12-20).

- **Skip offline lama** — config `genieacs.probe_skip_offline_days` (default 7,
  env `GENIEACS_PROBE_SKIP_OFFLINE_DAYS` di app/.env SAJA, 0 = kill-switch) via
  `App\Services\Network\GenieAcsProbeGate`. Tiga jalur probe tidak lagi mengirim
  task ke modem yang `_lastInform`-nya > ambang: `sendProbe`
  (`cpe:sync-device-status`), `connectionRequestProbe` (jalur outage
  `evaluate`+`vlan9-sweep`), dan refreshObject riwayat sinyal
  (`CpeSignalHistoryService`). Modem hidup lagi akan Inform sendiri → otomatis
  diprobe lagi. **Klasifikasi outage TIDAK berubah** (device dilewati = `up=false`
  = persis CR gagal — dibuktikan test paritas), dan aksi manual Detail CPE
  (`CpeActionService::syncNow`) TIDAK dibatasi.
- **Dedupe** kunci Redis per-device per-jenis (TTL `genieacs.probe_dedupe_ttl`,
  default 90 detik) dibagi antara `cpe:sync-device-status` ↔ probe outage — tidak
  dobel mem-probe device yang sama di menit yang sama, tanpa GET /tasks tambahan.
- **Net-nol refreshObject** (`CpeSignalHistoryService`) — bila device TIDAK Inform
  (HTTP connection-request ≠ 200), task refreshObject langsung dihapus (pola sama
  `connectionRequestProbe`), menutup sumber akumulasi refreshObject yang ditemukan
  audit. Jalur manual `CpeActionService::syncNow` sengaja TIDAK net-nol (user
  ingin task tetap antre untuk device yang online).
- **`genieacs:prune-tasks --older-than-days=7 {--dry-run|--execute}`** (default
  dry-run) lewat NBI saja (GET/DELETE /tasks + hapus fault channel `task_*`
  pasangan/yatim; fault channel non-task TIDAK disentuh), throttle ±50/detik,
  idempoten. Dijadwalkan harian 02:30 WIB (`withoutOverlapping`, `onOneServer`).
- **Pembersihan satu-kali** (saat rilis): tasks 175.807 → ±55–100 (getParameterValues
  `DeviceInfo.SerialNumber` basi pada modem offline), fault channel `task_*`
  8.962 → 0 (fault channel `default`/`boss-auto-wan` TIDAK disentuh). Churn NBI
  POST /tasks turun dari ±1.250/jam (audit) ke ±200/jam dengan ±86% langsung
  di-net-nol (DELETE) → pertumbuhan task bersih ≈ 0 (jumlah task stabil di
  puluhan, bukan membengkak). Backup pra-pembersihan:
  `/opt/boss-backups/genieacs-prune-20261219T230946/` (`tasks.bson` 32.903.665 B,
  `faults.bson` 3.020.239 B).
- Test terfokus hijau (20) + regresi; Pint hijau. Perbaikan preset `default` +
  retensi fault non-task = `v0.29.2` (Backlog); regresi penuh + tutup cluster =
  `v0.29.3` (Backlog).

## v0.10.9 — Patch Uji Live v0.10.7: message_id grup + balasan grup tak diam + baseline alert otomatis

Patch cluster v0.10.0 dibuka kembali (preseden v0.22.6-.8), memperbaiki temuan
uji live v0.10.7 — bug yang hanya terlihat di live, bukan di test. Laravel-only:
tanpa migrasi, gateway Go tidak diubah. Merged `develop`→`main`, tagged `v0.10.9`
(2026-12-19).

- **`message_id` kiriman grup dibaca TOP-LEVEL** (`SendWhatsappGroupMessageJob`):
  `$response->json('message_id')` dengan fallback `data.message_id` untuk
  kompatibilitas. Sebelumnya hanya membaca `data.message_id`, padahal envelope
  gateway menaruh `message_id` (dan `poll_message_id`/`pairing_code`/`groups`/
  `participants`) di top-level (bersaudara dengan `data`, bukan di dalamnya) →
  `gateway_message_id` NULL → `OutageGroupMessenger` tak pernah menyalinnya ke
  `incident.ticket_message_id` → reply quoted pelanggan/teknisi tak pernah cocok
  → balasan diam. **10 pembaca respons gateway lain diperiksa** (qr_code_data,
  pairing_code, groups, participants, sessions, poll_message_id, message,
  permanent, dll) — semua sudah benar top-level; hanya `SendWhatsappGroupMessageJob`
  yang cacat.
- **Balasan grup tidak boleh berakhir diam** (`OutageGroupConversationService::
  handleGroupAnswer`): bila `quoted_message_id` ada tetapi tidak cocok ke insiden
  mana pun, diperlakukan seperti perintah tanpa kode/target → jalur K5
  (`resolveTicketByOpenCount`: tepat 1 tiket terbuka → terapkan; > 1 → minta kode;
  0 → balas singkat "Tidak ada tiket terbuka yang cocok.") + catat event
  `group_answer_unmatched_quote`. Perintah valid yang tetap tak bisa diproses →
  selalu ada balasan singkat (bukan diam). Obrolan biasa (bukan kata perintah)
  tetap diabaikan.
- **Baseline alert grup otomatis** (`OutageSettingService::baselineForGroupAlertToggle()`,
  logika di service layer): saat `group_alert_enabled` berubah OFF→ON (lewat
  `/settings/outage` maupun service), set `group_alert_baseline_at = now()` + catat
  log perubahan — supaya insiden lama sebelum saklar dinyalakan tidak ikut di-alert.
  ON→ON / OFF→OFF / ON→OFF tidak mengubah baseline.
- **Uji live 2026-12-19 (Agung, dari HP)** — grup "TEST Gangguan", insiden TEST
  G0634 (pelanggan contoh Sartiyah/Kaliwungu): tiket terkirim ke grup dengan daftar
  teknisi; reply "ambil" tanpa kode → diterima (reply ke pesan tiket, admin
  override); reply "Selesai" dari anggota non-pengambil → ditolak; reply "Ambil"
  dari non-pengambil → ditolak dengan penanggung jawab; SELESAI oleh pengambil; minta
  kode saat > 1 tiket terbuka. Disetujui — **utang uji live v0.10.7 LUNAS**.
- Test terbatas `tests/Feature/Outage` + `tests/Feature/Whatsapp` hijau (486).

## v0.10.8 — Penutupan Cluster v0.10.0 Outage Engine (regresi penuh + potret cakupan)

Sub-versi penutup cluster Outage Engine. Tanpa perubahan kode (docs + closure).
Merged `develop`→`main`, tagged `v0.10.8` (2026-12-16).

**Regresi penuh** (SQLite in-memory via `docker compose run boss-app`, menjangkau
`radius_db`/`vpn_pki`/tz Asia/Jakarta): **3122 test, 9596 asersi, 0 gagal, 0 error**
(11 PHPUnit deprecation notice non-gagal; ~28,5 menit). Tak ada kegagalan
`InvoicePdfTest` pada run ini. `go test ./...` gateway:
hijau (httpapi + session ok). pytest olt-sidecar: **176 passed**.

**Potret cakupan (read-only, 2026-12-16):**

- **Status link** (528 subscription Active, 1 baris `customer_link_states`/subscription):
  online 206 · online_vlan9 95 · online_external 7 · pppoe_check 0 · pppoe_issue 2 ·
  selfcheck_manual 20 · down 9 · down_stale 34 · suspect 20 · unmonitored 135 · checking 0.
- **CPE/pelanggan:** ber-GenieACS (`genieacs_device_id`, proxy "ber-CRU") 385/420 CPE ·
  ber-`mgmt_mac` 346/420 · subscription ber-port ODP 0 · ber-kode kelurahan pemasangan
  369/556 · `install_address_needs_review` 176 · ber-GPS 0.
- **Teknisi:** 3 (firman, Yusuf, Sahrul) — masing-masing 14 kelurahan.
- **Insiden 30 hari:** total 543 — individual (scope=customer) 505, massal 38
  (nas 26, vlan 7, area_unknown 5), verified 307.
- **Tiket:** 543 insiden semua tanpa tiket (`ticket_status` NULL) — belum ada alur grup/
  pelanggan nyata yang membuka tiket.
- **Notif/pertanyaan pelanggan:** `outage_customer_notifications` inquiry simulated
  (non-test) 145, inquiry skipped (non-test) 4 [artefak v0.10.5, bukan data uji];
  sent `is_test` = 0. `outage_customer_conversations` 0 baris (held/TEST dibersihkan).
- **Durasi:** `outage:evaluate` ~0.6 s (run ini states segar → probe/cr=0; historis
  ±16-23 s saat banyak perlu connection request); `outage:vlan9-sweep` self-gated saat
  diukur (interval 5 menit belum jatuh tempo).

Ringkasan arsitektur Outage Engine + saklar aman + backlog cluster gabungan ada di
CLAUDE.md (section "v0.10.0 Cluster Closure").

## v0.10.7 — Outage Engine: Utas Reply Tiket + @mention Teknisi per Kelurahan (K3/K4/K5)

Sub-versi ketujuh cluster Outage. **DITUTUP TERPAKSA TANPA UJI LIVE WHATSAPP** —
nomor CS Bajastu sedang dalam masa tinjauan WhatsApp sejak 2026-12-13 (pairing
ulang memicu tinjauan lagi), jadi lima skenario uji HP menjadi utang uji
(backlog). Semua fitur lolos test otomatis (SQLite + `go test`), tetapi jalur
grup WhatsApp 2-arah **belum diverifikasi terhadap grup/HP sungguhan** pada
sub-versi ini. Merged `develop`→`main`, tagged `v0.10.7` (2026-12-16).

- **Utas reply/quote per tiket/insiden:** balasan sistem di grup teknisi
  mereferensikan pesan tiket/insiden asli (`quoted_message_id`) sehingga
  percakapan membentuk utas, bukan daftar pesan datar. Gateway `send-group`
  sekarang mengembalikan `message_id` (dulu fire-and-forget) dan menerima field
  `quoted` (reply) + `mention` (daftar JID yang di-tag).
- **@mention teknisi per KODE kelurahan pemasangan:** saat tiket dibuat/di-alert,
  teknisi yang `technician_villages`-nya memuat `install_village_code` pelanggan
  terdampak di-@mention (`CustomerRegionResolver`); fallback **semua teknisi
  aktif** bila tak ada yang cocok. Pencocokan selalu via KODE kelurahan resmi,
  bukan nama (banyak kelurahan bernama sama — lihat v0.10.6).
- **K3 — otorisasi perintah tiket:** perintah `G#### AMBIL`/`SELESAI`/dll ditolak
  bila pengirim BUKAN teknisi yang ditugaskan untuk tiket itu; admin (anggota
  grup dengan permission admin) tetap boleh override.
- **K4 — ringkasan anti-banjir:** bila > 5 tiket terbuka dalam jendela 5 menit,
  kirim SATU pesan ringkasan alih-alih satu alert per tiket.
- **K5 — minta kode bila ambigu:** teknisi yang punya > 1 tiket terbuka membalas
  perintah tanpa `G####` → sistem meminta kode tiket eksplisit (menghindari
  salah tiket).
- **Gateway `GET group-participants`** untuk resolusi JID anggota grup.
- **Perbaikan N+1 `outage:evaluate`** (`c458d7a`): `persist()` meng-preload
  `$prev` seluruh tenant (satu query) lalu `forceFill` + `save()` hanya bila
  `isDirty()` — menutup SELECT-per-pelanggan dari `updateOrCreate` DAN melewati
  write untuk pelanggan stabil (mayoritas tiap siklus). 655→158 query.
- **Bump whatsmeow `v0.0.0-20260904121843` → `v0.0.0-20261209130540`** (`fe1150e`):
  memperbaiki "Client outdated (405)" (server WhatsApp menolak versi klien yang
  dipin). Nol perubahan kode Go (API kompatibel); `go build`/`vet`/`gofmt`/`go
  test` hijau.
- **BELUM DIUJI LIVE** (utang uji, backlog): (1) tiket + @mention teknisi,
  (2) reply "ambil" tanpa kode, (3) tolak perintah non-tertugas (K3),
  (4) "selesai" satu balasan, (5) minta kode bila 2 tiket terbuka (K5).

## v0.10.6 — Outage Engine: Alamat Bertingkat Resmi + Wilayah Kerja Teknisi per Kelurahan

Alamat diseragamkan dengan pilihan bertingkat resmi Kemendagri
(Provinsi → Kabupaten/Kota → Kecamatan → Kelurahan/Desa) untuk alamat KTP dan
Pemasangan; wilayah kerja teknisi per kode kelurahan (dasar @mention v0.10.7).
Diuji Agung lewat UI/HP dan disetujui; merged `develop`→`main`, tagged
`v0.10.6` (2026-12-08).

- **Data wilayah resmi:** sumber [`cahyadsn/wilayah`](https://github.com/cahyadsn/wilayah)
  (`db/wilayah.sql`), **lisensi MIT** (`Copyright (c) 2017-2025 Cahya DSN`),
  Kepmendagri 2025 — 38 provinsi, **514 kab/kota, 7.285 kecamatan, 83.762
  kelurahan/desa (91.599 baris)**. Disimpan sebagai `app/database/seeders/data/
  wilayah.csv` + README provenance; `WilayahSeeder` idempoten (upsert by kode).
  **Aplikasi tidak memanggil API luar saat runtime.** Tabel referensi
  `reg_provinces`/`reg_regencies`/`reg_districts`/`reg_villages` (kode berpola
  titik sebagai PK; kedalaman titik = tingkat).
- **Alamat terstruktur:** `customers.ktp_village_code` + `install_village_code`
  (kode kelurahan resmi). Teks "Alamat lengkap" KTP = `customers.address`
  (kolom lama, TIDAK pernah diubah); detail pemasangan = `install_address_detail`.
  Checkbox "Sama dengan alamat KTP" menyalin kode. Kolom teks parse lama
  (`install_village`/`install_district`/`install_regency`) dipertahankan sbg
  sumber alat Seragamkan (read-only).
- **`RegionPicker`** (Livewire `#[Modelable]`): cascade Provinsi→Kab→Kec→Kel
  dengan pencarian lompat ke kelurahan mana pun, default Jawa Tengah/Cilacap.
  Dipakai di Registrasi Pelanggan (KTP + Pemasangan), Detail/Edit Pelanggan.
  **API registrasi** menerima `ktp_village_code`/`install_village_code`
  (opsional → kompatibel mundur).
- **Wilayah kerja teknisi per kelurahan:** tabel `technician_villages` (kode
  kelurahan) = kunci pencocokan tiket (v0.10.7). Manajemen Staff (role teknisi):
  checkbox kelurahan dikelompokkan per kecamatan (label sampai kabupaten) +
  pencarian tambah + centang massal via Wilayah Layanan; kolom ringkas "Kel +N".
- **Wilayah Layanan** jadi PENGELOMPOKAN kelurahan resmi (kode), bukan teks —
  untuk label pesan WA + centang massal teknisi. `service_region_villages`
  dapat kolom `village_code`.
- **Alat "Seragamkan Alamat"** (`/customers/seragamkan-alamat`, admin-tier):
  petakan nilai desa parse lama (teks) → kode kelurahan resmi massal, dengan
  saran otomatis (prioritas Kab. Cilacap). `customers.address` tidak diubah;
  pelanggan dilindungi (34/571/572/573) dikecualikan.
- **Resolver/lokasi berbasis kode:** `CustomerRegionResolver` (kode kelurahan
  pemasangan → teknisi via `technician_villages` + grup Wilayah Layanan untuk
  label); `IncidentLocationService` memakai kode kelurahan pemasangan untuk
  label wilayah. Daftar Pelanggan: filter Wilayah (via kode) + "Alamat perlu
  dicek".
- **Backfill parse lama** (`customers:backfill-install-address`, v0.10.6 awal):
  mengisi kolom teks parse + `needs_review=true` dari alamat KTP — sumber alat
  Seragamkan.

## v0.10.5 — Outage Engine: Pertanyaan Dua Arah ke Pelanggan + Tiket Minimal

Pertanyaan dua arah ke pelanggan terdampak gangguan (balas angka 1-4 / kata
kunci / durasi), ralat jawaban, dan tiket gangguan minimal. Diuji Agung dari HP
dan disetujui; merged `develop`→`main`, tagged `v0.10.5` (2026-12-08).

- **Event (4, di luar `autoEvents`):** `outage_customer_inquiry` (pertanyaan),
  `outage_customer_inquiry_ack` (konfirmasi), `outage_customer_inquiry_followup`
  (modem sudah dinyalakan?), `outage_customer_inquiry_closed` (normal kembali) —
  teks dikelola admin di **Template WA Gateway** (grup "Gangguan"). Dikirim lewat
  jalur yang sama dengan `outage_customer_notice` (`queueOutageCustomerNotice`,
  KELAS URGENT: lewati jendela/plafon/slot batch; tetap patuh saklar/opt-out/
  pemutus/sesi/template/Mode Uji).
- **Pemicu individual:** insiden `scope=customer` terbuka+verified, pelanggan
  `down` ≥ `inquiry_debounce_minutes` (15) dan masih down — `outage:customer-conversation`
  (tiap menit, `withoutOverlapping`, idempoten). **Pemicu massal:** dari
  `customerNotificationHook('no_work'|'no_answer')` → sampel ≤ `mass_inquiry_sample_size`
  (10); ≥ `mass_power_threshold` (2) "listrik padam" → `cause=power_outage`,
  berhenti menanya sisanya.
- **Kelayakan/cooldown:** eksklusi 34/571/572/573 + `auto_notify_opt_out` + status
  bukan `down`; cooldown 24 jam (`inquiry_cooldown_hours`). Idempoten per insiden+
  pelanggan (mode uji tak buat percakapan → tanpa guard akan disimulasikan ulang
  tiap tick).
- **Parser:** angka 1-4; kata kunci (listrik/padam/mati lampu/pln → 1; sebentar
  → 2; dimatikan/lama/hari ini → 3; tidak/ga/aman → 4); durasi ("2 jam"/"90 menit"
  → sengaja, ETA = sekarang + durasi, maks 24 jam). ETA: 2 → +1 jam; 3 →
  `intentional_long_until` (21:00) / +3 jam bila lewat.
- **Follow-up** saat ETA tiba & masih down: "modem sudah dinyalakan? 1 sudah /
  2 belum" → sudah: pantau 15 menit, masih down → tiket; belum: perpanjang
  `followup_extend_minutes` (60) sekali, lalu masih down → tiket. **Timeout**
  `inquiry_reply_timeout_minutes` (30) tanpa jawaban → tiket.
- **Ralat jawaban (jawaban terbaru menang):** selama percakapan terbuka, jawaban
  valid BERBEDA mengganti yang lama — ack diawali "Jawaban Anda kami perbarui:",
  info grup "ℹ️ G#### · {nama}: jawaban diralat → …", ETA dibuat/dibatalkan;
  ganti ke 4 → tiket; ralat DARI 4 ke 1/2/3 → tiket belum-diambil ditutup
  (`cancelled`), sudah-AMBIL dibiarkan + info grup. Jawaban sama (`answer_signature`
  identik) → tanpa balasan. **Pesan tak dikenali SETELAH menjawab** → diteruskan
  ke alur japri lama (tanpa bantuan); **bantuan maks 2×** (`inquiry_max_help_resend`)
  hanya SEBELUM menjawab valid. `awaiting_followup`: 1/2 = follow-up, 3/4 = ralat.
- **Tiket minimal** (`outage_incidents.ticket_status` null/open/in_progress/done/
  cancelled, `ticket_opened_at`/`ticket_assigned_user_id`/`ticket_assigned_label`/
  `ticket_closed_at`): dibuka dari alur pelanggan (jawaban 4 / timeout / sudah-tapi-
  down / belum lewat batas). `G#### AMBIL` → Ditangani + penanggung jawab; `G####
  SELESAI` pada insiden bertiket → Selesai, **satu balasan gabungan** ("Diterima —
  G#### (tiket) ditandai SELESAI oleh {nama}…"); masih down 10 menit setelah SELESAI
  → dibuka lagi (pola still_down). Tab **"Tiket"** (filter + status + penanggung
  jawab) + panel **"Percakapan Pelanggan"** di `/outage`; route `/outage/{code}`.
- **`App\Support\Outage\OutageLink`** — link di pesan WA (tiket detail, peta alert)
  wajib absolut dari `config('app.url')` (`route(..., absolute: false)` + prefiks),
  **tidak** `route()` absolut biasa yang memakai host request webhook gateway
  (`boss-nginx`) → sebelumnya tiket yang dibuat di jalur webhook ber-link
  `http://boss-nginx/...`.
- **Skema:** tabel `outage_customer_conversations` (tenant/incident/customer/
  recipient_phone ternormalisasi/is_test/state/answer/`answer_signature`/eta_at/
  asked_at/last_inbound_at/followup_sent_at/help_sent_count/ticket_triggered/
  closed_reason); kolom tiket di `outage_incidents`; setting `inquiry_*` di
  `outage_settings` (editor `/settings/outage`).
- **Command:** `outage:customer-conversation` (pemicu+timer) + `outage:test-customer-inquiry`
  (`--resolve`/`--cleanup`).
- **Mode uji:** insiden nyata DISIMULASIKAN (`decision=simulated`, nol kirim/
  percakapan); insiden TEST → kirim sungguhan ke nomor uji (maks 1 pertanyaan per
  insiden, `OutageSendContext`).

## v0.10.4 — Outage Engine: Notif Gangguan ke Pelanggan (Satu Arah)

Sub-versi keempat cluster v0.10.0 (Outage Engine). Insiden MASSAL yang dijawab **YA** teknisi di grup
memicu notifikasi SATU ARAH ke pelanggan terdampak: perbaikan dimulai, estimasi diperbarui, dan selesai.
Teks dikelola admin di halaman **Template WA Gateway** (tab "Template Pesan", grup "Gangguan"). Diuji
Agung lewat insiden TEST (kiriman hanya ke nomor uji) dan disetujui. Konfigurasi live tidak diubah
(`customer_notify_mode` uji; Notifikasi Otomatis OFF; Mode Uji ON; selfcheck_mode simulasi; group_alert ON).

- **3 event `WhatsappEventType` baru/dipakai, di luar `autoEvents`**: `outage_customer_notice`
  (dimulai), `outage_customer_notice_updated` (estimasi diperbarui), `outage_customer_notice_resolved`
  (selesai). Label "Gangguan — Perbaikan dimulai / Estimasi diperbarui / Perbaikan selesai";
  `templateGroup()` = "Gangguan"; `templatePlaceholders()` per event. Teks dari template
  (`WhatsappTemplateService::render`), bukan lagi pembungkus `{outage_message}`.
- **Teks pindah ke Template WA Gateway**: 3 kolom teks tahap di-drop dari `outage_settings` (migrasi +
  model + validasi + editor `/settings/outage` dibersihkan, diganti tautan ke Template WA Gateway).
  Tab "Template Pesan" dikelompokkan per `templateGroup()` + daftar placeholder per kartu.
- **`CustomerAutoSendGate` kelas urgent** (param `urgent`): 3 event ini hanya melewati cek jendela jam
  (#5), plafon gabungan (#6), dan slot batch (#8.5 → tanpa delay). Cek lain TETAP: opt-out pelanggan,
  saklar `customer_auto_notify_enabled`, template aktif, sesi connected, pemutus, **Mode Uji**. Urgent
  **tidak boleh** melewati saklar/opt-out/pemutus/sesi/template/Mode Uji.
- **`OutageSendContext`** (analog `InvoiceSendContext`, dijaga tes arsitektur): insiden TEST → kirim ke
  nomor uji tenant, awalan caption "[UJI → {nama}]". `WhatsappGatewayService::queueOutageCustomerNotice`
  (per-event + array variabel + context opsional).
- **`OutageCustomerNotifier`** (isi `customerNotificationHook`): kelayakan down terverifikasi, eksklusi
  (id 34/571/572/573 + opt_out), batas per-insiden & per-jam, dedup, `customer_notified_at`. `{eta}` =
  "HH:MM" / "HH:MM besok" / "HH:MM, j M" (zona Asia/Jakarta, tanggal bila beda hari). `{company_name}`/
  `{cs_number}` dari `CompanyProfileService`.
- **Kunci vote grup**: perubahan vote (YA↔TIDAK) hanya **TIDAK** yang diblok SETELAH pelanggan diberi tahu
  (`customer_notified_at` terisi) — mencegah pembatalan setelah pesan "dimulai" terkirim.
- **`outage_settings` mode** `off`/`uji`/`aktif` + batas; tabel `outage_customer_notifications`; panel
  "Notif Pelanggan" di `/outage`; label "PPPoE tidak terpantau (VLAN 9 hidup)".
- **Fix `{region}`** (`IncidentLocationService`): `customerNoticeRegion()` prioritas
  `olt_devices.region_name` → nama ODC/ODP → desa/kelurahan ringkas dari alamat → "lokasi Anda".
  `areaFromAddress` diperbaiki — berhenti di kata kunci administratif (Kec/Kab/Kota/RT/RW/koma), tak lagi
  memotong di tengah kata ("Kaliwungu Kec Kedungrea Cilacap Jawa Ten" → "Kaliwungu"). Label grup ikut
  memakai perbaikan ini.
- Template nonaktif → `CustomerAutoSendResult::SkippedTemplateInactive` (dicatat, insiden TEST tak
  terkirim). Backlog: 3 isu Pint pra-ada (CustomerIndex, LegacyDeviceMatcherService,
  CpeDeviceDatatableControllerTest); pesan grup teknisi masih disusun sistem (belum template).

## v0.10.3 — Outage Engine: WA Grup Teknisi 2-Arah + Lokasi Insiden + Allowlist Grup Gateway

Sub-versi ketiga cluster v0.10.0 (Outage Engine). Insiden MASSAL memicu percakapan 2-arah di grup WhatsApp
teknisi; lokasi insiden diturunkan otomatis dari topologi v0.16; gateway Go menerima pesan/vote grup.
Diuji Agung lewat HP di grup "TEST Gangguan" (alur YA 30 → pengingat T-5 → SELESAI) dan disetujui.
Konfigurasi live tidak diubah (Notifikasi Otomatis OFF, Mode Uji ON, selfcheck_mode simulasi).

- **Event `outage_group_alert`** (kategori grup + template pembungkus). Pengaturan di `/settings/outage`:
  `group_alert_enabled`, grup tujuan (route eksplisit), `group_answer_timeout_minutes` (default 10),
  `group_max_messages_per_incident` (8) / `group_max_messages_per_hour` (20), baseline (insiden lama tidak
  di-alert).
- **Percakapan grup** (`OutageGroupConversationService`, command `outage:group-conversation` tiap menit
  `withoutOverlapping`, idempoten, tanpa job delayed): poll alert "ada pekerjaan?" (YA ~30/~1 jam/~2 jam /
  TIDAK) + detail teks; poll T-5 "sudah selesai?" (SELESAI / Belum +30 / Belum +1 jam); jawab via poll
  ATAU teks (`G#### YA 60` / `SELESAI` / `BELUM 30`) ATAU reply (quoted). Alur state: None → Asked → Working
  (YA+ETA) → AwaitingDone (T-5) → DoneReported (SELESAI) → Resolved (pulih); Asked → NoAnswer (TIDAK / 10
  menit tanpa jawaban); peringatan "masih N down" 10 menit setelah SELESAI bila masih ada pelanggan down.
- **Ganti pilihan vote (`270a4f0`):** vote terbaru per PEMILIH menang (`group_votes` JSON, kunci pemilih
  di-hash — nomor tidak disimpan mentah). YA→TIDAK membatalkan `eta_at` (+`cause=no_technician_work`),
  TIDAK→YA set ETA baru, ganti ETA (30→60) perbarui `eta_at`. Balasan perubahan nyata =
  **"Jawaban diubah oleh {nama}: …"** (bukan "Diterima" kedua kali). Vote kosong (pilihan dibatalkan) →
  diabaikan + dicatat (`group_answer_empty`). Pilihan SAMA dikirim ulang → tanpa balasan
  (`group_answer_repeat`). NoAnswer tidak lagi mengunci percakapan (hanya `Resolved`), sehingga perubahan
  diterima selama insiden terbuka. **`customer_notified_at`** (kolom baru) = penanda v0.10.4: begitu diisi
  (saat pelanggan diberi tahu), perubahan vote dikunci.
- **Otorisasi** = anggota grup gangguan TERDAFTAR saja (route `resolveStrict`, TIDAK fallback ke grup
  Support default); pesan grup dicabangkan SEBELUM `routeToConversationOrFallback` (tidak pernah membalas
  japri). Aturan insiden NAS baru (G0080/G0081 ditutup `closed_nas_rule`).
- **`IncidentLocationService`** (satu sumber kebenaran lokasi, dipakai pesan grup / `/outage` / peta):
  wilayah = `olt_devices.region_name` → nama OLT yang BUKAN hostname → alamat pelanggan; **hostname OLT
  (mis. c300.kaliwungu.bajastu.id) tidak pernah tampil di WA**. Label per scope (ODP/VLAN/NAS/area); link
  Google Maps ≤3 ODP (hanya koordinat, tanpa data pribadi). Halaman **`/outage/{code}/peta`** (Leaflet).
- **Kolom `olt_devices.region_name`** ("Nama Wilayah") — field baru di form OLT (`/olt-devices`, izin sama
  dengan edit OLT; diisi admin, tidak diisi otomatis).
- **Insiden uji `held`** + `outage:test-group-alert` (`--resolve` menutup + pesan pulih, `--cleanup`
  menghapus). Insiden uji wajib `held` agar tidak auto-resolve `IncidentCorrelator` sebelum vote diuji.
- **Gateway Go (`e258485`):** allowlist grup inbound ber-HMAC persisten (disinkronkan dari `/settings/outage`),
  payload `is_group`/`quoted_message_id`, kirim poll + terima `poll_vote` (decrypt `HashPollOptions`), retry
  webhook 3×. Deploy gateway = `docker compose up -d --build whatsapp-gateway` (reconnect, bukan logout).

## v0.10.2 — Outage Engine: Sweep VLAN 9 berkala + Self-check PPPoE + Stabilitas Status

Sub-versi kedua cluster v0.10.0 (Outage Engine). Menutup gap ~210 pelanggan "Tidak Terpantau" (PPPoE tidak
lewat accounting `boss-radius`) dengan pemantauan VLAN 9 berkala tanpa radacct + verifikasi/perbaikan PPPoE
mandiri. Diuji Agung lewat UI/HP dan disetujui. `selfcheck_mode` tenant 1 = `simulasi` (diatur Agung di
`/settings/outage` — nol tulis ke modem).

- **`outage:vlan9-sweep` (dijadwalkan tiap menit, self-gate per tenant `vlan9_sweep_minutes` default 5
  menit)** — penentu Down BERKALA untuk SEMUA pelanggan Active ber-CRU, bukan hanya yang radacct-down.
  Mem-probe VLAN 9 (sidecar `/net/probe` → connection request GenieACS) lalu router HANYA untuk dugaan down
  BARU (satu sesi API per NAS). Self-check TIDAK dijalankan di sini (itu tugas `outage:evaluate` tiap menit).
- **Status `LinkStatus` baru:** `online_vlan9` (VLAN 9 hidup via sweep, radacct diam), `pppoe_check`,
  `online_external` (hidup di luar boss-radius), `selfcheck_manual` (PPPoE tak terverifikasi — perlu manusia),
  `down_stale` ("Down lama" — Down terkonfirmasi tanpa sinyal hidup >24 jam; **tidak** buka insiden, **tidak**
  ikut korelasi massal, muncul di tab Cakupan/Down-lama, kembali normal saat ada sinyal). `pppoe_issue` =
  terverifikasi putus. `Vlan9State::Unreachable` (PPPoE hidup tapi VLAN 9 tak terjangkau — catatan, bukan
  insiden).
- **`OutageSelfCheckService`** — verifikasi CR → tangga recreate WAN CT-COM / tempel ulang kredensial
  `radcheck`. Guard berlapis: verifikasi segar, radcheck lengkap, auth `boss-radius`, vendor CT-COM, bukan
  insiden massal, cooldown 6 jam, maks 10/jam, pengecualian. Mode `off`/`simulasi`/`otomatis` — **tanpa reboot
  otomatis**; self-check hanya MENULIS ke modem/radcheck pada mode `otomatis` (mode `simulasi` mencatat niat
  tanpa menulis). Tombol manual di UI.
- **UI:** tab PPPoE berkelompok (akan-diperbaiki / online_external / selfcheck_manual) + tab Cakupan.
- **Stabilitas (v0.10.2.1):** status berbasis VLAN 9 (`online_vlan9`/`down`/`down_stale`/`suspect`) berasal
  dari vonis sweep dan DIPERTAHANKAN `evaluate` selama ≤ 2× interval sweep (anti-flapping unmonitored↔online_vlan9
  tiap menit); **radacct up MENGALAHKAN VLAN 9 down** (resolver cek pppoe_up SEBELUM vlan9==down); histeresis
  CR 200/202 (CR 200 valid 15 menit, `selfcheck_manual` hanya setelah 3× CR 202 beruntun tanpa 200, 200
  me-reset hitungan); satu pelanggan di satu grup saja; `area_unknown`. Transisi hanya dicatat bila status
  benar-benar berubah.
- **Fix gate sweep (v0.10.2.1):** Carbon 3 `now()->diffInMinutes($lalu)` BERTANDA (negatif untuk masa lalu) →
  "negatif < 5" selalu true → sweep terjadwal skip SELAMANYA setelah run pertama, `online_vlan9` runtuh.
  Diganti perbandingan instan `$lastAt->gt(now()->subMinutes($interval))`. Ini akar `online_vlan9` tidak stabil.
- **Tambal kebocoran task GenieACS:** connection request 202 di jalur Outage dihapus (`deleteTask`) agar
  antrean GenieACS net-nol; perbaikan kebocoran task 202 serupa di `cpe:sync-device-status`.
- 3 migrasi (kolom `customer_link_states` self-check/sweep/vlan9_state + `down_stale`/`unreachable` + transisi).
- Verifikasi live 30 menit: `online_vlan9` stabil di 43 (sebelum fix gate: runtuh 25→0), sweep 27–35s,
  evaluate 16–23s (keduanya ≪ 120s), login_router ≈ 0–1/sweep, 0 Down dengan radacct up, 0 tulis modem (mode
  simulasi), 0 WA. `whatsapp_message_logs` tetap 448.

## v0.10.1 — Outage Engine: Deteksi Gangguan (radacct + VLAN 9 via VPN)

Sub-versi pertama cluster v0.10.0 (Outage Engine). Deteksi status koneksi pelanggan + insiden/korelasi +
pemetaan port ODP + VPN multi-NAS + probe olt-sidecar. Diuji Agung lewat UI/HP dan disetujui ditutup.
4 commit: `d165eae` (Outage Engine awal), `f64e447` (VPN multi-NAS AllowedIPs/SNAT per-NAS),
`651dcd6` (probe VLAN 9 via olt-sidecar + aturan klasifikasi), `2ed288b` (cek VLAN 9 via VPN: probe port
CRU → connection request GenieACS → router hanya bila diduga down; label sumber cek di UI).

- **Deteksi (`outage:evaluate`, `LinkStatusEvaluator`, `->everyMinute()->withoutOverlapping()->runInBackground()`):**
  per subscription Active per tenant. radacct (koneksi Eloquent `radius` terpisah, baca-silang di PHP —
  bukan cross-DB join, BOSS-009) → PPPoE up/down + terminate cause + last seen. Klasifikasi `App\Enums\
  LinkStatus` (online/checking/pppoe_issue/down/suspect/unmonitored) + `Vlan9State` (up/down/unknown) +
  grace/recheck/unmonitored/stale-down configurable (`config/services.php` `outage.*`).
- **Urutan cek VLAN 9 (hindari login router — keputusan Agung):** (1) SATU `/net/probe` olt-sidecar
  (ICMP + TCP ke **PORT ConnectionRequestURL** modem, mayoritas 58000 bukan 7547) → menjawab = up
  (`vlan9_source=probe`); (2) yang diam → connection request GenieACS paralel (`GenieAcsClientService::
  connectionRequestProbe`, `Http::pool`, timeout 5s, NBI internal ~2s — **bukan Sleep 90s**; maks
  `outage.max_connection_request` 20/siklus; task `getParameterValues` 202 dihapus `deleteTask` agar
  antrean tak menumpuk) → HTTP 200 = up (`tr069`); (3) HANYA yang gagal 1&2 DAN belum down → SATU sesi
  API per NAS (`RouterOsGateway::vlan9RouterBackup`: lease+ARP+arp-ping satu login, maks 20 arp-ping;
  `mgmt_mac`/`mgmt_ip_last` dipelajari dari lease) → `arp`/`arp-ping`. Pelanggan sudah-down dicek ulang
  HANYA via 1-2 (tanpa router). Monitoring rutin tidak pernah login router.
- **Insiden & korelasi:** `OutageIncident` + `OutageLinkTransition` (timeline), `IncidentCorrelator`;
  baseline awal tidak membuka insiden; transisi yang saat pertama terlihat sudah down lama tidak membuka
  insiden. Pemetaan port ODP (`OdpPortBindingService`). Retensi `OutageRetentionService` /
  `outage:prune` (`->dailyAt('03:50')`).
- **Migrasi:** `customer_link_states` (+ `vlan9_source` di `2026_12_02_100000`), `outage_incidents`,
  `outage_link_transitions`, `outage_settings`.
- **VPN multi-NAS (`f64e447`):** AllowedIPs peer + SNAT/FORWARD subnet manajemen TR-069 (+OLT) dibentuk
  **per-NAS** dari `nas.tr069_management_subnet` oleh `vpn:sync-route-fragments` (scheduler) + reconcile
  entrypoint WireGuard (`wg syncconf` tiap ~10s). Menggantikan env global tunggal.
- **olt-sidecar:** endpoint `/net/probe` menerima `targets` = `[{ip, port}]` (port CRU), validasi subnet
  tetap, HMAC sama; `net_probe.py` `_probe_one` ICMP+TCP per target.
- **Command + jadwal:** `outage:evaluate` (everyMinute), `outage:prune` (03:50). `outage:learn-mgmt-mac`
  **dihapus dari jadwal** (mgmt_mac kini dipelajari di langkah router cadangan; perintah tetap ada untuk
  pemakaian manual).
- **Permission + UI:** `outage.view`/`outage.manage`; menu "Gangguan" (`/outage`, `OutageIndex` — ringkasan
  status, tab "PPPoE Bermasalah" dengan kolom "VLAN 9 Terakhir Dicek" + label sumber + "dicek saat PPPoE
  putus" saat online); kartu Koneksi di Detail Pelanggan (`CustomerConnectionCard`); pengaturan
  `/settings/outage` (`OutageSettings`) dengan saklar darurat `outage_enabled` per tenant.
- **Perubahan data/infra live (di luar git, didokumentasikan):** `nas#1.tr069_management_subnet`
  `10.1.0.0/20`→NULL, `nas#3` NULL→`10.1.0.0/20` (VLAN 9 TR-069 kini di router ro-hotspot; kelak pindah
  balik ke x86 cukup membalik kolom ini). Container wireguard ×3 + olt-sidecar di-build dari cabang topik
  (rollback image `boss-app-wireguard:pre-v0.10.1b-2026-12-01`). `outage_enabled` tenant 1 = ON.
- **Verifikasi live:** login router 0 pada siklus tanpa dugaan down; 65 modem reachable dikonfirmasi via
  probe port-CRU (dulu terlewat di 7547); CR tak menumpuk task GenieACS (`deleteTask` bekerja); radacct
  aktif (<10 menit dari `172.23.195.6`); handshake WireGuard live; whatsapp_message_logs tidak bertambah.

## v0.27.3 — Penutupan cluster v0.27.0 (Biaya Instalasi/Perangkat)

Menutup cluster v0.27.0 (v0.27.1 data/input/S&K + v0.27.2 baris biaya/kuitansi/terbilang). Tanpa perubahan
kode produksi — hanya regresi penuh, smoke PostgreSQL live, penyesuaian 1 test, dan docs.

- **Regresi penuh (metode standar, seperti v0.28.6):** `docker compose run boss-app` + `vendor/bin/phpunit
  -d memory_limit=512M` (menjangkau `radius_db` + volume `vpn_pki` + tz Asia/Jakarta; boss_db test = SQLite
  :memory:, tidak ada DB test PostgreSQL). Hasil: **2900 test / 8977 asersi, 0 gagal** (11 deprecation
  non-gagal).
- **1 test disesuaikan (dampak cluster, bukan pra-ada):** `WorkOrderCloseTermsWiringTest::
  test_loaned_subscription_renders_loaned_ownership_and_free_device` masih meng-assert "Perangkat
  Dipinjamkan: Gratis (dipinjamkan)" — nilai pra-v0.27.2. v0.27.2 (keputusan 8) mengubah `{biaya_perangkat}`
  loaned sewa 0 menjadi "Gratis", jadi assertion diperbarui ke "Gratis". (Di main 5cca848/v0.27.1 test ini
  lolos karena belum ada perubahan tsb — kegagalan murni disebabkan cluster, bukan pra-ada.)
- **Smoke PostgreSQL live (read-only / transaksi ROLLBACK, nol WA):** (a) 527 subscription Active tenant 1
  → **0** yang akan mendapat baris tambahan (sewa>0 atau charge pending) pada generate berikutnya —
  pelanggan eksisting tidak ditagih; (b) 1 pelanggan TEST + subscription Cancelled + fee (sewa 25k +
  instalasi 150k pending) → `generateForPeriod` = 3 baris / 275k → `cancel()` mengembalikan charge ke
  `pending` (invoice_id/billed_at null), invoice `cancelled` → ROLLBACK, nol residual; (c) render S&K v2
  pelanggan eksisting (cust 503, loaned sewa 0) → `status_perangkat=Dipinjamkan`, `biaya_perangkat=Gratis`,
  pasal 3/4 benar.
- Docs: ROADMAP v0.27.0 → Done (.1/.2/.3); CLAUDE.md section "v0.27.0 Cluster Closure".

## v0.27.2 — Baris biaya di invoice/kuitansi + terbilang

Sub-versi kedua cluster v0.27.0. Invoice/kuitansi kini menampilkan baris biaya sewa/instalasi/perangkat +
terbilang Indonesia. Pelanggan eksisting (loaned, sewa 0, tanpa charges) tetap 1 baris, total sama.

- `InvoiceService::generateForPeriod` — param baru `includeSubscriptionExtras` (default `true`). Setelah
  baris paket: (a) "Biaya Sewa Perangkat" bila `device_ownership=loaned` & `device_monthly_rent>0` (di
  SETIAP invoice periode), (b) satu baris per `subscription_charge` status `pending` → charge jadi `billed`
  + `invoice_id` + `billed_at`, (c) `settled_externally` (belum ber-`invoice_id`) TIDAK jadi line item &
  TIDAK masuk subtotal/pajak, hanya ditautkan `invoice_id` (info "sudah dibayar di lapangan" sekali). Base
  pajak = jumlah SEMUA line item (paket + sewa + charges pending). Baris charges dikunci `lockForUpdate`
  TANPA agregat (pelajaran v0.27.1: `FOR UPDATE` + aggregate ditolak PostgreSQL) → tak tertagih dua kali.
- `InvoiceService::cancel()` — membatalkan invoice JUGA melepas charges tertaut (dalam transaksi yang sama):
  `billed` → `pending` (invoice_id/billed_at null), `settled_externally` → invoice_id null (status tetap).
- Pemanggil `generateForPeriod`: `GenerateDueInvoices` + `generateNextForSubscription` pakai default `true`;
  `RenewalInvoiceService` (Perpanjang) + `PppoeVlan10MigrationService` (migrasi) kirim `false` karena
  `overrideAmount` sudah mewakili total penuh.
- Tampilan (partial `invoice-items-totals`, dipakai invoice + kuitansi + browser-print): baris "Terbilang"
  di bawah Total + blok info "Sudah dibayar di lapangan (tidak termasuk total)".
- `App\Support\Terbilang::rupiah()` — terbilang Rupiah Title Case + " Rupiah" (sampai triliun; sen → "…
  Rupiah <n> Sen"), tanpa paket pihak ketiga (`Number::spell` locale id keluar bahasa Inggris di ICU ini).
- `TermsRenderer`/`SubscriptionFeeService`: `{biaya_perangkat}` loaned sewa 0 → "Gratis" (bukan "Gratis
  (dipinjamkan)"); varian lain tetap.
- `Invoice::subscriptionCharges` relation; eager-load di `InvoicePdfService` + `InvoicePrintController`.
- Catatan: **tenant 1 belum punya `tax_components` → PPN selalu 0** (jalur applyTax tetap berjalan; angka
  pajak 0 karena tak ada komponen, bukan karena dilewati).
- Test: `InvoiceGenerationTest` (9 kasus baru: sewa berulang, charge sekali, settled info, purchased,
  applyTax true/false, split reseller, 1-baris, extras=false, void), `TerbilangTest` (23), penyesuaian
  `SubscriptionFeeServiceTest`. Scoped set 196 hijau; DB test SQLite :memory:.

## v0.27.1 — Biaya Instalasi/Perangkat: data + input + S&K dinamis

Sub-versi pertama cluster v0.27.0 (Biaya Registrasi/Perangkat/Kepemilikan). **INVOICE belum diubah — itu
v0.27.2.** Pelanggan eksisting (527) tidak ditagih: cukup default kolom (loaned, sewa 0), tanpa
`subscription_charges`.

Data:
- `subscriptions.device_ownership` (`App\Enums\DeviceOwnership`: loaned/purchased, default loaned) +
  `device_monthly_rent`.
- Tabel `subscription_charges` (`setup_fee`/`device_purchase`, status TERTUNDA/`pending`/`settled_externally`/
  `cancelled`; unik `(subscription_id, type)`; anak billing `BelongsToTenant`). Enum
  `SubscriptionChargeType`/`SubscriptionChargeStatus`.
- `company_profiles.default_setup_fee`/`default_device_monthly_rent`/`default_device_purchase_price`.
- 3 migrasi aditif (batch 113).

Service (BOSS-006) — `App\Services\Billing\SubscriptionFeeService`:
- `apply()` (tax_billable + ownership + sewa + sinkron charges; dibeli → sewa 0; charge `billed` read-only;
  nominal 0 → charge `cancelled`), `summary()`, `termsContext()`, `defaults()`, `saveDefaults()`.

Input:
- Form Registrasi kartu "Biaya & Perangkat" (nilai awal dari default tenant); `RegistrationService` param
  `$fees` (transaksi nested).
- Detail Pelanggan kartu "Biaya & Perangkat" (edit per langganan, izin update customer).
- API registrasi: field biaya opsional, satu-pintu + fees saat `ppp_package_id` ada (paritas form); tanpa
  paket = pelanggan saja.
- Pengaturan Perusahaan: section "Biaya Default Pelanggan Baru".

S&K dinamis:
- `TermsRenderer` whitelist 4 variabel baru `{biaya_instalasi}`/`{status_perangkat}`/`{biaya_perangkat}`/
  `{pernyataan_kepemilikan_perangkat}`.
- `DEFAULT_V1_BODY` pasal 3 (pernyataan kepemilikan perangkat) + pasal 4 (biaya instalasi/perangkat).
- `WorkOrderCloseService::buildTermsContext` isi variabel baru dari langganan WO (snapshot).

Fix (commit `9fa8d5c`): `InstallationTermsService::saveNewVersion` dibuat portable PostgreSQL —
`lockForUpdate()->max()` ditolak Postgres (`FOR UPDATE is not allowed with aggregate functions`, kelas bug
sama `VpnWireguardNasBlock::allocateFor` v0.8.1); kini kunci BARIS versi tertinggi (bukan agregat) lalu
hitung max di PHP (portable Postgres + SQLite, tetap cegah angka versi kembar). Test SQLite tidak
mereproduksi batasan ini.

Test: `SubscriptionFeeService` (13), registrasi+fees (2 di `RegistrationServiceTest`), API (2 di
`RegistrationApiTest`), `TermsRenderer` (2), `WorkOrderCloseTerms` (2), `CompanyProfileSettings` (2) —
scoped hijau.

## v0.28.6 — Penutupan cluster v0.28.0 (Gerbang Kirim Otomatis Pelanggan)

Menutup cluster v0.28.0. **Unifikasi logika:** keempat command lama (`whatsapp:send-due-reminders`,
`whatsapp:send-suspended-reminders`, `invoices:send-pdf-automatically`,
`whatsapp:process-deferred-registered`) kini PEMBUNGKUS TIPIS yang memanggil
`CustomerAutoSendOrchestrator::runPath($path, $dryRun)` — lewat GERBANG yang sama. Semua query/dedup/
`isScheduledNow`/limit duplikat di command DIHAPUS (satu sumber kebenaran: orkestrator + gerbang).

- `CustomerAutoSendOrchestrator::runPath(string $path, bool $dryRun = false)` baru (validasi path →
  `dispatchAllTenants([$path], $dryRun)`); parameter `$dryRun` DITHREAD ke `dispatchAllTenants`/
  `dispatchTenant`/`dispatchCandidates` — ADITIF, default `false` = perilaku lama byte-identik (dibuktikan
  test). Dry-run = hitung kandidat yang AKAN dicoba ke gerbang (registrasi yang akan kedaluwarsa tidak
  dihitung), tanpa mutasi/kirim: lewati pembersih A3 + flag jeda + gate jendela.
- Titik terjadwal TUNGGAL `whatsapp:auto-send-dispatch` (everyMinute) TIDAK berubah; `routes/console.php`
  TIDAK berubah; perilaku orkestrator yang sudah ada TIDAK berubah.
- `--dry-run` dipertahankan + diseragamkan ke keempat command (preview); opsi `--limit` lama
  ProcessDeferred dibuang (pekerjaan kini dibatasi plafon gabungan di gerbang, bukan limit per-run kasar).
  `SendInvoicePdfAutomatically::lastRunCacheKey`/`TIMEZONE` lama dihapus (mati sejak UI v0.28.5).
- Test command lama disesuaikan ke perilaku terpadu (helper membuat baris `work_order_dispatch_settings`
  agar tenant dienumerasi orkestrator; test "outside daily_schedule_times" diganti "manual command abaikan
  daily_schedule_times" — gate `isScheduledNow` lama memang dihapus).
- Regresi penuh (lingkungan setia via `docker compose run boss-app`, menjangkau `radius_db`, volume
  `vpn_pki`, tz Jakarta): **2845 test / 8822 asersi, 0 gagal, 0 error** (10 PHPUnit deprecation non-gagal).
  Satu bug cluster NYATA ditemukan+diperbaiki: `StaffService` meng-`new WhatsappGatewayService(1 arg)`
  padahal gerbang v0.28.2 menambah dep ke-2 → `ArgumentCountError` (laten) → `app(WhatsappGatewayService::class)`.
- Docs: ROADMAP cluster v0.28.0 → Closed; CLAUDE.md "v0.28.0 Cluster Closure" (arsitektur gerbang →
  orkestrator → batch → recheck + tabel/command/tab UI + urutan go-live + regresi penuh + catatan migrasi
  server). Pint seluruh file PHP cluster bersih.

## v0.28.5 — UI tab "Kirim Otomatis" di WA Gateway

Tab baru "Kirim Otomatis" di `/whatsapp-gateway` (admin-only, per tenant) memindahkan kartu pengaturan
kirim otomatis pelanggan dari `/settings/work-order-dispatch` (halaman lama tetap untuk timing WO/ZTP/grup
+ info-line). Isi: saklar Notifikasi Otomatis + Mode Uji + nomor uji + Kirim Invoice Otomatis (+ mulai
tanggal); jadwal hari pengingat H-0..H-7 (min 1, peringatan H-7); plafon harian + jendela jam (awal<akhir)
+ ambang pemutus; status pemutus + tombol "Lanjutkan" (mesin sama `whatsapp:auto-send-resume`); jeda batch
read-only + tautan Rate Limit; indikator hari ini (ter-antre/plafon, keputusan per hasil, deferral pending,
slot kursor, 20 keputusan terakhir). Modal konfirmasi untuk 3 aksi menambah-paparan (nyalakan Notif
Otomatis, matikan Mode Uji, nyalakan Kirim Invoice). Logika di `CustomerAutoSendSettingsService`; jejak
APPEND-ONLY per-field `customer_auto_send_setting_logs` (10 terakhir di tab). Akses sefamili halaman
(`whatsapp_gateway.view`/`.manage`). Perilaku gerbang/orkestrator/batch tidak berubah. Verifikasi UI Agung
2026-11-26. Merged `develop`→`main`, tag `v0.28.5`.

## v0.28.4 — SEBAR-BATCH kirim otomatis pelanggan (merged `develop`→`main`, tag `v0.28.4`, terverifikasi live 2026-11-25)

Jeda batch untuk kirim WhatsApp OTOMATIS pelanggan (4 jalur: sweep `invoice_issued`,
`invoice_due_reminder` H-5/H-0, `customer_suspended_reminder`, `customer_registered`) supaya ribuan
pesan tidak diantre serentak menjelang go-live. Memakai kolom global `whatsapp_gateway_settings.rate_limit_batch_*`
(batch_size 20, pause 5–10 mnt) yang sudah ada (K14). Manual/OTP/grup teknisi TIDAK tersentuh.

- **Status baru `WhatsappMessageStatus::Cancelled` ('Batal')** — kirim otomatis yang SENGAJA tidak jadi
  dikirim (recheck D4 / pembersih A3). Tanpa migrasi (kolom `status` = string + enum-cast). Scope baru
  `WhatsappMessageLog::scopeEffective()` (kecualikan Cancelled) dipakai `queuedToday()` (plafon),
  `reminderAlreadyHandledToday()`/`invoiceAlreadySentNonTest()` (dedup orkestrator), dan 3 command lama —
  jadi log Cancelled TIDAK dihitung plafon & TIDAK dihitung "sudah dikirim" → kandidat di-collect ulang
  (D5). `Failed` tetap dihitung plafon (perilaku T2). Opsi filter "Batal" + alasan di UI Pesan Keluar.
- **Jeda batch via `->delay()` saat dispatch (D1)** — tabel baru `customer_auto_send_cursors`
  (tenant+session_key unik, `next_slot_at`, `batch_count`) + `CustomerAutoSendBatchPlanner::reserveSlot()`
  (DB::transaction + lockForUpdate): kursor BERTAHAN lintas tick everyMinute (D2); slot melewati akhir
  jendela → tidak di-queue, diperlakukan OutsideWindow (D3). Jeda ANTAR-batch = `->delay()`; jarak DALAM
  batch tetap ke sleep 5–10 dtk worker (langkah slot intra = `rate_limit_delay_max` dtk, A4). Gerbang
  memanggil `reserveSlot` HANYA pada jalur antre-sungguhan (slot dikonsumsi hanya untuk kirim nyata).
  Delay disuntik di `doCreateAndDispatch` — jalur MANUAL (`InvoiceSendContext`) selalu delay 0 → tak pernah
  di-delay batch (K14).
- **Recheck D4 (`CustomerAutoSendGate::recheckBeforeSend`)** — dipanggil `SendWhatsappMessageJob` setelah
  guard status, sebelum kirim, HANYA untuk log otomatis pelanggan (pola `autoEvents` + `sent_by_user_id`
  null + `!is_test`). Syarat berubah sejak di-queue (auto_notify OFF / Mode Uji ON / opt-out / template
  nonaktif / pemutus / sesi / jendela) → status `Cancelled` + alasan, TIDAK kirim, TIDAK
  `recordOutcome(false)` (batal ≠ gagal → pemutus tak naik), satu baris keputusan (dedup per hari).
- **Pembersih A3 (`CustomerAutoSendOrchestrator::cleanupStuckLogs`)** — log otomatis pelanggan masih
  `queued` setelah jendela berakhir + 15 mnt, ATAU dari hari sebelumnya → `Cancelled` ("kedaluwarsa: tidak
  terkirim dalam jendela"); manual/OTP/grup/uji tak tersentuh; tak naikkan pemutus. Selalu jalan di tick
  (termasuk di luar jendela & saat flag jeda). Flag jeda Cache `whatsapp:auto_send_dispatch_paused`
  (TTL 25 mnt) — saat ON, tick hanya jalankan pembersih, tidak mengumpulkan kandidat (A6).
- **Migrasi** `customer_auto_send_cursors` + memperbarui index unik parsial `wa_logs_invoice_issued_nontest_unique`
  agar mengecualikan `status = 'cancelled'` (invoice yang batal bisa di-queue ulang — D5).
- **Command berpagar `whatsapp:auto-send-batch-test`** (dibangun, DIJALANKAN NANTI atas perintah terpisah):
  `--confirm` wajib; setiap `--customer` wajib `name LIKE 'TEST%'` DAN `normalize(phone) === penerima uji
  tenant`; prasyarat keras (template due/suspend/registered nonaktif, auto_send OFF, sesi Connected, dalam
  jendela); try/finally memulihkan batch/pause + Mode Uji + auto_notify + flag jeda; cetak delay per pesan.
- Test `CustomerAutoSendBatchTest` (19) hijau; `tests/Feature/Whatsapp`+`Console` 264 hijau (gerbang/
  orkestrator/opt-out/bypass manual/sweep tetap hijau); Pint clean. (Kegagalan `CustomerShow*` di throwaway
  = koneksi `radius` tak tersedia — keterbatasan harness terdokumentasi, identik di `develop`.)

## v0.12.0 — PPPoE Provisioning, Technician API & Template Konfig CPE (merged `develop`→`main`, tagged `v0.12.0`)

**Penutup cluster v0.12.x — 7 sub-versi (v0.12.1-v0.12.7), 3 komponen utama.** Provisioning kredensial
PPPoE (`radcheck`) hasil instalasi teknisi, API/otorisasi resmi teknisi (menggantikan bridge CS manual
sementara dari v0.7.5), dan Template Konfig CPE + Push Konfig (manual maupun otomatis saat Ganti Paket/PSB
baru).

**Ringkasan per sub-versi:**
- **v0.12.1** — fondasi OTP generik: `ActionOtpService` diekstrak dari `ReferrerActionOtpService` (yang
  jadi thin wrapper), `TechnicianActionOtpService` baru — siap dipakai tapi belum ada caller runtime
  sampai v0.12.7.
- **v0.12.2** — `RadcheckWriterService` (penulis PERTAMA ke `radius_db.radcheck` di codebase ini),
  `subscriptions.expires_at`, migrasi 527 username PPPoE VLAN10 (`test-x86-bajastu`) ke `radcheck`/
  `radreply` dengan Framed-Pool 3-tingkat, dashboard Invoice + badge status di Daftar Pelanggan, section
  Kredensial PPPoE di Detail Pelanggan.
- **v0.12.3** — Technician-scoped WorkOrder API (token Sanctum khusus teknisi, klaim/lookup/scoping
  Work Order), perluasan `WorkOrderPolicy::manage()` mencakup permission `work_orders.technician`.
- **v0.12.4** — skema Template Konfig CPE: tabel `modem_types` + `wan_config_templates` (matrix
  Paket × Tipe Modem), `work_order_devices.modem_type_id`.
- **v0.12.5** — UI Template Konfig CPE + CRUD Tipe Modem, revisi arsitektur (dibedakan HANYA oleh Tipe
  Modem, sempat dicoba matrix Paket×Tipe Modem lalu di-revert), `WanConfigTemplateSuggestionService`
  (auto-suggest on-demand di Detail Perangkat CPE).
- **v0.12.6** — reshuffle layout Detail Perangkat CPE, modal "Riwayat" di Grafik Pemakaian (pola sama RX
  Power History), section Push Konfig manual di `/remote-config`, investigasi akurasi Upload/Download
  Riwayat Dialup (Download radacct tidak akurat — dicatat sebagai catatan header, bukan diperbaiki karena
  akar masalah ada di sisi NAS/akunting, bukan kode BOSS App), limit Riwayat Dialup 10 baris + hapus kolom
  NAS.
- **v0.12.7 (penutup)** — wiring PSB (Pasang Baru) end-to-end: field Tipe Modem di step scan device
  teknisi, copy `modem_type_id` saat binding CPE, endpoint `request-confirmation`/`confirm` (OTP WhatsApp
  konfirmasi teknisi lewat `TechnicianActionOtpService`, caller runtime pertamanya), guard
  `technician_confirmed_at` sebelum `WorkOrderService::complete()` mengizinkan transisi ke Completed,
  trigger `WanConfigPushService::push()` otomatis (best-effort) di `complete()` untuk PSB baru — caller
  ke-4 service itu (sebelumnya: hook Ganti Paket v0.12.6, tombol manual Detail Perangkat CPE, tombol
  manual `/remote-config`). Diverifikasi manual end-to-end oleh Agung (WA OTP dikonfirmasi diterima).

**3 insiden ditemukan + diperbaiki selama development, semua sudah dipulihkan — dicatat sebagai jejak
sesuai pola project:**
1. **Overlap `radcheck` 293 baris (v0.12.2)** — dari 527 username migrasi PPPoE VLAN10, 293 di antaranya
   ternyata overlap dengan batch migrasi `ro-hotspot` sebelumnya (`radcheck`/`radreply` global, tidak
   NAS-scoped). Dipulihkan byte-exact ke state pre-write dari backup — 291/293 nilainya identik (tanpa
   dampak nyata), 1 genuinely beda (username Yakun/customer #54, sengaja TIDAK diubah per keputusan
   eksplisit Agung).
2. **Bug duplikasi akibat migrasi tidak idempoten (v0.12.2)** — nama `subscriptions` hasil migrasi Track A
   sempat dibuat bervariasi per paket (mis. "HomeFixed-30Mbps"), padahal `firstOrNew()` mencari
   berdasarkan nama yang seharusnya konstan — akibatnya re-run kedua tidak menemukan baris lama dan
   membuat DUPLIKAT (527 subscription + 233 invoice duplikat sempat benar-benar tercipta di produksi).
   Diperbaiki: nama subscription dipaksa selalu konstan, 527 baris lama di-backfill ke nama yang sama,
   duplikat yang sempat tercipta dihapus manual — dikonfirmasi balik ke idempoten lewat re-run nyata
   (`invoice_number` kembali ke `000001`, row count stabil).
3. **Insiden soft-delete `PppPackage` ~8 detik (v0.12.4)** — saat verifikasi `restrictOnDelete()` pada FK
   `wan_config_templates.ppp_package_id`/`modem_type_id`, ditemukan FK itu HANYA memblokir hard-delete,
   TIDAK memblokir soft-delete — `PppPackage` #17 "PPPoE-Remote" (paket produksi) sempat ter-soft-delete
   tak sengaja selama proses pengujian ini sebelum segera dipulihkan (`restore()`). Ditutup dengan validasi
   aplikasi-level eksplisit (`WanConfigTemplateService::assertReferencesAlive()`, lookup scoped yang
   otomatis mengecualikan baris soft-deleted) di v0.12.5 — kelas bug yang sama persis dengan insiden
   `CustomerIpPool`/`NetworkProfileGroup` di cluster v0.14.x, jadi sudah dikenali polanya sebelum
   memperbaiki.

**Verifikasi penutup**: full regression suite (satu-satunya titik cek penuh di seluruh cluster v0.12.x)
**1925 passed, 0 failed, 5888 assertions**, Pint clean. Merge `feature/v0.12.7-psb-wiring` → `develop` →
`main`, tag annotated `v0.12.0`.

## v0.7.8.1 — Auto-WAN CT-COM: fix instance-number + WAN2 dynamic WCD-creation + remediasi buildPrecondition (merged `develop`→`main`, tagged `v0.7.8.1`)

**Patch ke slot v0.7.8 (pola `v0.14.5.1`-`.4`) — menutup KNOWN BUG yang di-ship v0.7.8 (`preset_loop`
CT-COM fresh) + insiden 2026-09-07..09.** Setelah patch ini: **Auto-WAN CT-COM (WAN1 + WAN2 + LAN binding
SSID + WCD-creation) TERVERIFIKASI PENUH ke device asli `CMDCA473F158`** (CMDC H3-2S XPON, fw
V1.1.20P1T4). Fitur tetap **DISABLED by default** (`RemoteWanConfig.enabled=false` → preset
`boss-auto-wan` tidak dibuat → NOL device fleet kena). Branch: commit langsung ke `develop` (4 commit),
`develop`→`main` `--no-ff`, tag `v0.7.8.1`.

### 1. Root cause `preset_loop` — insiden 2026-09-07 (4 ONT pelanggan) + remediasi

Investigasi menemukan insiden Auto-WAN 2026-09-07 menyentuh **4 device** (ZTEGCB399CEB/Sartimin,
ZTEGCD1C7546/Narti, ZTEGCE21E630/Suswanto, CMDCA453D0FE/Misiono) — bukan menambah bridge parasit (bridge
`2_*_B_VID_172` = template ISP standar, dikonfirmasi via 26 F663NV9 + 12 CT-COM kontrol), tapi **MENGHAPUS
WAN internet asli + menimpa username jadi "default"**. Narti = outage nyata (`1_INTERNET_R_VID_10`
terhapus, di radcheck). Sartimin = username→"default" corruption. Suswanto & Misiono = nol dampak.
**Nol write ke device dilakukan** — dilaporkan ke Agung untuk keputusan (Narti diurus terpisah).

**Akar teknis:** `App\Services\Network\GenieAcsPresetService::buildPrecondition([])` LAMA mengembalikan
`'true'` → preset `boss-auto-wan` fleet-wide → semua ~414 device kena `default-wan` provisioning.

### 2. Fix permanen `buildPrecondition` (commit `d02ba74`)

- `syncAutoWanConfig()`: `enabled=true` + allowlist KOSONG (union wan1+wan2) → **preset DIHAPUS / TIDAK
  DIBUAT**, TIDAK PERNAH fleet-wide. Safe default = "provision NOBODY".
- `buildPrecondition([])` sekarang **`throw RuntimeException`** (defense-in-depth) alih-alih fallback
  `'true'`.
- Docblock kelas + `RemoteConfigSettings` + blade "Konfig Remote": "Kosong = FLEET-WIDE" → "Kosong =
  preset TIDAK dibuat, TIDAK PERNAH fleet-wide" (3 tempat).
- Test: `test_enabled_with_empty_allowlists_deletes_the_preset_and_is_never_fleet_wide` (rename +
  `Http::assertNotSent` precondition `'true'`), `test_build_precondition_throws_on_empty_allowlist...`
  (baru, via ReflectionMethod).

### 3. Fix instance-number CT-COM (commit `2894e15`) — `preset_loop` VERIFIED HILANG

Cabang `isCTCom` `default-wan.js` tidak lagi hardcode instance `WANPPPConnection` `.1`:
- **`ctcNewInstance(pppPath)`** — setelah `declare("${path}.*", null, {path:1})` + `commit()`, RE-READ
  nomor instance yang GENUINELY dibuat device (iterasi `declare("${path}.*.ConnectionType")` dll), ambil
  terkecil. Return `0` = belum ter-refresh → skip Inform ini, konvergen berikutnya (jangan tulis ke `.1`
  buta). Device H3-2S bikin instance di `.2` (gotcha instance-number TR-069, sama `Hosts.Host.{n}`
  CLAUDE.md v0.7.6).
- **`ctcFreeWcd()`** memindai instance via wildcard (bukan cuma `.1`).
- **WAN1 idempotent guard** diperlebar (scan wildcard `WANPPPConnection.*.Username` per WCD).
- Retest hardware `CMDCA473F158` (Opsi 5b — device AS-IS dgn sampah WCD.1 dari insiden 08-09): **WAN1
  VLAN 10 provision penuh** (`WANPPPConnection.2`, `IP_Routed`, `X_CT-COM_LanInterface` = SSID1/5,
  DHCPEnable=true), konvergen 1 sesi, 8+ Inform berikutnya nol tulis, **0 fault**. WCD.3 TR-069 (VLAN 9,
  Connected) tak tersentuh.

### 4. WAN2 dynamic WCD-creation (commit `58373f6`) — WAN2 VERIFIED

- **`ctcWcdInstances()`** — SET nomor WCD yang genuinely ada. **`ctcFreeWcd()`** iterasi SET itu ("kosong"
  = `VLANIDMark` default ≤1 + tak ada koneksi berarti). **`ctcResolveWcd()`** — kalau tak ada WCD kosong,
  `declare("WANConnectionDevice.*", null, {path: count+1})` + commit → AddObject → kembalikan nomor WCD
  BARU. Cap `≥5` WCD. Return 0 = belum propagasi / ditolak firmware. Simetris WAN1 & WAN2.
- **Jawaban firmware:** H3-2S **MENERIMA** AddObject + DeleteObject ke `WANConnectionDevice` (bukan slot
  fixed). Retest #1 sempat loop (device auto-isi `WANPPPConnection.1` default di WCD baru → `ctcFreeWcd()`
  awal lihat "terpakai" → bikin terus → `too_many_commits`/`preset_loop`, 4 WCD junk) — di-revert +
  dibersihkan deleteObject; fix: freeness berbasis VLAN default + cap 5.
- **Retest #2 (post-fix, device bersih):** **WAN2 VLAN 172 SUKSES di `WCD.4` yang BARU DIBUAT** —
  `PPPoE_Bridged`, `X_CT-COM_LanInterface` = **SSID4/8**, `X_CT-COM_LanInterface-DHCPEnable=false` (WAN
  mode), NAT=false. Konvergen 1 sesi (2 AddObject + 3 SetParameterValues), 3+ Inform berikutnya = GPN/GPV
  saja NOL tulis, **0 fault**. WAN1 (WCD.1) + TR-069 (WCD.3) tak tersentuh.
- Simulasi Node (`tmp/sim-ctcom-wcd.js`, model re-run multi-pass GenieACS) — 4 skenario hijau:
  bersih / device-junk / firmware-reject / cap-5.
- Guard inner `wan2Check` ("ConnectionType terisi → skip") DIHAPUS di cabang WAN2 CT-COM (WCD sudah
  dipastikan kosong; `WANPPPConnection.1` default device memang harus ditimpa jadi bridge).

### 5. Verifikasi

Test scoped `GenieAcsPresetServiceTest` (10). Full regression suite dijalankan sebagai gerbang akhir
sebelum merge ke `main` (hasil di commit merge). Pint clean di file yang disentuh. `default-wan.js` blok
`⚠️ VERIFIED BROKEN` → blok `HISTORI BUG` (jejak dipertahankan). CLAUDE.md/ROADMAP.md: status Auto-WAN
CT-COM + insiden 2026-09-07..09 = **CLOSED/RESOLVED**.

## v0.16.1 — Topology Refinements (merged `develop`→`main`, tagged `v0.16.1`)

Patch dari v0.16.0 (pola `v0.14.5.1`). Item 1-8 Agung → Bagian A-H. Branch dari `develop` di atas v0.17.0
(penomoran slot, bukan kronologis).

**Bagian A — fix bug Assign Port OTB (`76a929d`).** Skenario: assign port TANPA OLT tapi field catatan PON
diisi teks bebas (mis. "Backbone Lintas A" untuk catatan non-OLT) → catatan terhapus saat simpan. Root
cause: `FiberTopologyService::applyCoreAssignment()`/`assignCorePorts()` nulling `olt_pon_port_label`
setiap `olt_device_id` null. Fix: `olt_pon_port_label` di-decouple penuh dari `olt_device_id` — cuma
di-null saat port sendiri di-clear. Sekalian: feeder core (kabel MASUK ke OTB, `cablesAsTo`) ikut
assignable — `coresFromNode()`/`assertCoreBelongsToOtb()` menerima kabel yang menyentuh OTB di ujung mana
pun; `coreCardData($core, ?$relativeTo)` direction-aware.

**Bagian B — `fiber_core_splices` (`0ce03cf`).** Through-splice core-ke-core di Closure/ODC/ODP. Skema
**polimorfik** `splice_node_type`/`splice_node_id` (dikonfirmasi Agung — item #6 minta jalan di ODP, yang
ada di tabel `odps` bukan `fiber_nodes`). `from_fiber_core_id`+`to_fiber_core_id` (FK cascadeOnDelete,
masing-masing UNIQUE), `loss_db` decimal(5,2) nullable, `note` nullable, `performed_by` FK nullOnDelete.
`FiberCoreSplice` model + `FiberCoreSpliceService` (guard: self, beda kabel wajib, loss >= 0, kabel
menyentuh node di kedua ujung, core belum tersplice).

**Bagian C — reorganisasi "Koneksi Core" OTB (`a039427`).** Layout kolom per-tube: N kolom = `tube_count`
(dinamis), baris = `cores_per_tube`, badge warna tube di header kolom. Section "Simulasi Port" DIGABUNG ke
"Koneksi Core" — satu section untuk OTB. `coreGridForNode(FiberNode|Odp, ?FiberNode $otb)` satu sumber
data grid + port + splice.

**Bagian D — section non-OTB Closure/ODC/ODP (`a039427`).** "Koneksi Core" (layout sama) + "Assign
Core-to-Core". Dropdown **2-tahap** (Kabel dulu, baru Tube+Core — dikonfirmasi Agung, 1 dropdown gabungan
bisa 48 opsi, susah di HP). Sisi 2 otomatis mengecualikan kabel sisi 1, guard "beda kabel". Splice existing
read-only + tombol hapus. Form muncul hanya kalau >= 2 kabel menyentuh node.

**Bagian E — Peta Topologi, edit waypoint mobile (`e6afc14`).** Drag-pin desktop tetap. Toggle "Mode Edit
Rute (tap peta)" → tap peta menambah waypoint di ujung rute. Daftar waypoint di bawah peta (nomor + lat/
long) dengan reorder naik/turun + hapus per baris. "Simpan Rute" tak berubah. `fiberTopologyMap` factory:
`tapAddMode` + `toggleTapAdd()`/`onMapTapForEdit()`/`moveWaypoint()`/`removeWaypointAt()`/`fmtLatLng()`.

**Bagian F — Peta Topologi, klik marker (`02997cc`).** **Komponen baru terpisah** (dikonfirmasi Agung),
reuse pola CSS/z-index v0.17.0 L2.2 (backdrop `z-[1100]`, panel `z-[1200]`) — BUKAN drawer sidebar. Tap
marker OTB/Closure/ODC/ODP → panel ringkas (bottom sheet HP / side panel desktop): 1 foto utama, ringkasan
core terpakai/cadangan/total (BUKAN tabel penuh), badge kapasitas (reuse `capacityZone()` — ODP: kapasitas
port `odpCapacities()`; fiber_node: rasio core terpakai; warna bukan satu-satunya sinyal), link "Lihat
Detail Lengkap". Popup Leaflet ODP lama (`odpPopupHtml`) dihapus — panel supersetnya.
`FiberTopologyService::markerInfoPanel(kind, id)` satu sumber data.

**Bagian b (PON dropdown) — tidak dikerjakan, dikonfirmasi Agung.** Tidak ada sumber PON terstruktur dari
OltDevice/LibreNMS — PON label tetap input teks bebas (dan sekarang genuinely independen dari OLT, lihat
Bagian A).

**Verifikasi:** test scoped hijau tiap bagian (`FiberTopologyServiceTest`/`FiberCoreSpliceServiceTest`/
`FiberNodeDetailLivewireTest`/`FiberTopologyMapLivewireTest`), `npm run build` + `FrontendBuildTest` hijau,
full regression suite dijalankan sebelum closure, Pint per-file yang disentuh. Nol browser/screenshot tool
— verifikasi struktural; hasil visual menunggu Agung manual sebelum merge → develop → main → tag `v0.16.1`.
DB dev sudah di-`migrate` (`fiber_core_splices`) — lebih maju dari `main`.

**Revisi (review Agung, sama branch, sebelum closure):**
- **A** — tombol "Undo Titik Terakhir" di toolbar Mode Edit Rute Peta Topologi (pop waypoint terbaru, bisa
  berkali-kali; tetap client-side sampai "Simpan Rute").
- **B** — dropdown Assign Core-to-Core: label "T1/C1 (Biru)" → "Tube 1 (Biru) / Core 1 (Biru)" di kedua
  sisi, warna tube DAN core dari nama tersimpan.
- **C** — `FiberCoreSpliceService`: guard arah — splice WAJIB menghubungkan kabel MASUK (`to_* == node`)
  dengan kabel KELUAR (`from_* == node`); tolak masuk+masuk / keluar+keluar; tanpa batasan jumlah kabel
  per arah. + fitur hapus kabel (tombol "Hapus" per kartu kabel di "Diagram Splice", `wire:confirm`; core
  / splice / port log / aksesori / waypoint ikut via cascade DB yang sudah lengkap; splice aktif tidak
  memblokir, ikut terhapus).
- **D** — ODP di form "Titik Baru" (10 keputusan dikonfirmasi Agung): "ODP" jadi opsi Tipe Titik di
  `FiberNodeForm` **hanya create** (edit lewat `OdpEdit`). Field kondisional saat Tipe=ODP: Kode ODP
  (wajib, unik per tenant), Nama ODP (wajib), lat/long WAJIB, "Jumlah Port ODP" → `odps.total_ports`
  (field OTB `port_count` disembunyikan), loss in/out **WAJIB** (konsisten `OdpEdit` + keputusan
  arsitektur v0.16.0 L3), splitter form muncul. `FiberTopologyService::createOdpWithAttachments()` baru —
  `Odp::create()` + `provisionPorts()` + foto + splitter dalam 1 transaction, `reseller_id = null`, TIDAK
  menyentuh `StoreOdpRequest`/`OdpController` (pola `OdpEdit`). Gate tetap `network_infrastructure.manage`.
- **E** — "Assign Port ke Core" (OTB): field cari (nomor port / nama tube / warna core / kabel) + aksi
  "Tukar Port" (`FiberTopologyService::swapCorePorts()` — tukar `port_number` dua core dalam satu
  transaction; aman tanpa langkah kosongkan-dulu, `fiber_cores.port_number` tidak punya unique DB).
- **F** — kolom `olt_devices.pon_port_count` (unsignedInteger nullable, manual di form OLT). Di form
  assign-port: OLT yang punya `pon_port_count` → `olt_pon_port_label` jadi dropdown "PON 1".."PON N"; yang
  null tetap teks bebas. Data lama tidak dimigrasikan paksa. DB dev sudah `migrate`.
- Test revisi: `FiberCoreSpliceServiceTest` +3, `FiberNodeDetailLivewireTest` +12,
  `FiberTopologyMapLivewireTest` +1, `OltDeviceIndexLivewireTest` +2, `FiberNodeFormLivewireTest` +7 (D —
  termasuk regresi eksplisit: ODP tanpa loss ditolak, konsisten `OdpEdit`).

**Revisi 2 (review Agung terhadap hasil revisi 1):**
- **A** — BALIK keputusan Bagian C (sengaja, demi keamanan data): hapus kabel yang masih punya >= 1
  `fiber_core_splices` aktif kini **DIBLOKIR** — `FiberTopologyService::deleteCable()` throw + jumlah
  splice penghalang, `FiberNodeDetail` flash `cable-error` (banner merah). Cascade lain
  (`fiber_core_port_logs` / `fiber_accessories` / `fiber_cable_waypoints`) tetap. Hapus splice dulu →
  kabel bisa dihapus.
- **B** — dropdown "Assign Core-to-Core" difilter per arah: "Kabel Masuk" hanya `to_*==node`, "Kabel
  Keluar" hanya `from_*==node`. Label "sisi awal/akhir" → "Masuk/Keluar". Guard `FiberCoreSpliceService`
  tetap sebagai lapis 2. Gate form: butuh min 1 masuk + 1 keluar (`$canSplice`).
- **C** — "Tukar Port" checkbox+inline → **modal 2-tingkat**. Mode "Antar Tube"
  (`FiberTopologyService::swapCoreTubes()` — tukar semua core posisi-sama T-x/C-n ⇄ T-y/C-n, 1
  transaction) / mode "Antar Core" (2 dropdown+search → `swapCorePorts()`). Kolom checkbox "Tukar"
  dihapus dari tabel; field cari tetap. `swapCorePorts()` kini menukar seluruh assignment (port +
  OLT/PON) sebagai satu unit.
- Test revisi 2: `FiberNodeDetailLivewireTest` (rewrite E-swap→modal + B + A-block + tube swap),
  `FiberTopologyServiceTest` +5.

**Revisi 3 Bagian 2 (5 perbaikan UI; Bagian 1 override destinasi per-core = investigasi, STOP & lapor):**
- **A** — Kode/Nama ODP editable di `OdpEdit` (dulu read-only). `FiberTopologyService::assertOdpCodeAvailable()`
  di-share dengan `createOdpWithAttachments()`.
- **B** — form "Titik Baru" Tipe=ODP: field "Label" generik disembunyikan; "Nama ODP" placeholder
  "Patokan Lokasi".
- **C** — "Label" → "Nama Titik" untuk OTB/Closure/ODC (istilah, bukan kolom DB).
- **D** — **bug foto broken di popup peta/GpsPhotoCapture/OdpEdit sejak v0.16.0**:
  `FiberNodePhotoController::show()` return type salah (`Illuminate\Http\Response` vs `StreamedResponse`
  dari `Storage::disk('local')->response()`) → 500 → broken `<img>`. Fix return type →
  `Symfony\Component\HttpFoundation\Response`. `FiberNodePhotoControllerTest` baru.
- **E** — info kapasitas popup peta dipecah per arah: Kabel Masuk X/total, Kabel Keluar Y/total, tidak
  terpakai Z, total T. `markerInfoPanel()['cores']` shape berubah.
- Test: `FiberTopologyMapLivewireTest` (marker panel shape), `OdpEditLivewireTest` +4,
  `FiberNodeFormLivewireTest` +1, `FiberNodePhotoControllerTest` baru.

**Revisi 4 (review Agung terhadap Revisi 3):**
- **A** — AKAR MASALAH dropdown "Tube/Core sisi masuk" 0-1 opsi: `spliceCoreOptions()` +
  `FiberCoreSpliceService::assertValid()` menolak core yang ada di splice **mana pun** (node mana pun),
  padahal core through-spliced di satu ujung kabel masih boleh di-splice di ujung satunya (multi-hop, DB
  mengizinkan via `unique(from_)`/`unique(to_)` terpisah). Fix: `coreAlreadySplicedAtNode($coreId, $node)`
  — cuma blokir kalau core sudah spliced **di node ini**. Contoh riil: dropdown MASUK 0 → 24. + label
  "(N core tersedia)" + pesan amber kalau 0.
- **B** — popup kapasitas peta: 6 kotak TOTAL terpisah (Kabel Masuk: Terpakai/Cadangan/Total; Kabel
  Keluar: idem), **tanpa angka gabungan masuk+keluar sama sekali** (dihapus). Badge status per arah (2
  badge independen). `markerInfoPanel()['cores']` → `{incoming:{used,spare,total}, outgoing:{...}}` +
  `capacity_incoming`/`capacity_outgoing` + `port_capacity` (ODP).
- Test: `FiberCoreSpliceServiceTest` +1, `FiberNodeDetailLivewireTest` +1, `FiberTopologyMapLivewireTest` +2.

## v0.17.0 — UI/UX Polish: Fondasi Responsif Mobile (merged `develop`→`main`, tagged `v0.17.0`)

Scope dipersempit dari "profesionalisasi tampilan menyeluruh" jadi **responsivitas mobile bertahap**,
prioritas halaman lapangan teknisi/sales. Semua diverifikasi manual Agung di HP asli sebelum merge.

**Fondasi (Langkah 1):**
- Hamburger + off-canvas drawer sidebar di bawah `md:` (768px) — `fixed` slide-in dengan backdrop,
  `sidebarOpen` Alpine x-data di wrapper `@auth`. Di `md:` ke atas ditarik kembali jadi flex child inline
  (`md:static md:z-auto md:translate-x-0 md:transition-none`) — desktop **byte-for-byte tak berubah**, nol
  `!important`. Klik link sidebar menutup drawer.
- Komponen `<x-modal>` baru — 2 fix mobile konsisten: `p-4` gutter di backdrop, `max-h-[90vh]
  overflow-y-auto` di panel. **18 modal di 13 file dikonversi** (isi/handler/`@if` tak disentuh).

**Per-halaman (Langkah 2):**
- CPE Devices list: header `flex-wrap`; kolom "Detail" (kiri) `sticky left-0` + kolom Serial tabel "Belum
  Ter-bind" idem; chrome DataTables stack di `<md`.
- CPE Devices detail: `<dl grid-cols-2>` → `grid-cols-1 sm:grid-cols-2`; tombol "Ganti Modem" keluar dari
  `<dd>`; Riwayat Dialup tanggal `d M Y` → `d/m/y`.
- WorkOrderShow: header `flex-wrap`; kolom "Aksi" `sticky right-0`.
- Topology Fiber (index/map/capacity): header & kontrol `flex-wrap`; kolom progress-bar `w-64` →
  `w-32 sm:w-64`.

**Bug fix (Langkah 2.1 & 2.2):**
- Leaflet `invalidateSize()` on sidebar toggle — layout broadcast event `boss:sidebar-toggled` 260ms
  setelah toggle; registry `liveLeafletMaps` + satu listener global nudge semua peta hidup (3 factory:
  `fiberLocationMap`/`fiberTopologyMap`/`odpRouteMap`).
- z-index stacking conflict drawer vs peta — Leaflet 1.9.4 menyuntik z-index sampai 1000
  (`.leaflet-top`/`.leaflet-bottom`) di stacking context yang sama dengan `<aside>`; drawer `z-40` →
  ke-render di belakang peta. Fix: backdrop `z-[1100]`, drawer `z-[1200]`, profile dropdown `z-[1250]`,
  `<x-modal>` `z-[1300]`.

**Verifikasi:** full regression **1680 passed** (5109 assertions) sebelum tiap merge, `npm run build`
sukses, `FrontendBuildTest` hijau, HTTP check semua halaman disentuh 200. **Keterbatasan:** nol
browser/screenshot tool — verifikasi otomatis struktural; hasil visual + 2 bug fix runtime diverifikasi
Agung manual di HP asli.

**Di luar scope (dicatat untuk sesi terpisah):** audit menu Subscriptions + "Registrasi Pelanggan" vs
"+ Pelanggan Baru".

## v0.7.8 — GenieACS Resolver Multi-Vendor + Auto-WAN Configurable + Restrukturisasi Sidebar "Remote" (merged `develop`→`main`, tagged `v0.7.8`)

**Status jujur: fitur BELUM sempurna tapi AMAN.** Di-merge dengan Auto-WAN **DISABLED by default**
(`RemoteWanConfig.enabled = false` → preset `boss-auto-wan` TIDAK ada di GenieACS → NOL device fleet kena
provisioning). Yang terverifikasi jalan: cabang WAN1 Huawei (script referensi) + guard idempoten CT-COM
(skip device yang sudah dikonfig). Yang **KNOWN BUG**: provisioning WAN baru ke device CT-COM FRESH —
instance number `WANPPPConnection` di-hardcode `.1`, device bikin di `.2` → `preset_loop`. VERIFIED BROKEN
`CMDCA473F158` 2026-09-08 (lihat bagian bawah + blok "KNOWN BUG" di `default-wan.js`). Tag v0.7.8 sesuai
slot ROADMAP (v0.7.7 sudah dipakai; penomoran slot, bukan kronologis — v0.9.x/v0.14.x/v0.16.0 sudah lebih
dulu di-tag).

Sesi GenieACS/OLT/ONT. **Langkah 0 — folding `fix-genieacs-pppoe-provision` (Opsi A, keputusan Agung):**
branch itu sudah selesai + tested + DITERAPKAN LIVE ke GenieACS sejak 2026-09-02 (4 hari) tapi tidak
pernah di-merge → `main` drift dari produksi. 7 file inti (resolver RX/TX/MAC/PPPoE multi-vendor +
`docker/genieacs/presets/default-*.js` + `GENIEACS_MAX_COMMIT_ITERATIONS=128`) di-checkout apa adanya ke
branch ini. Mongo GenieACS live sudah menjalankan versi ini — folding menutup drift, tidak mengubah state.

**Langkah 1 — v0.7.6 Connected Clients diverifikasi** (backend): `cpe_connected_hosts` 16.817 baris, 267
device punya client aktif, scheduler `cpe:sync-connected-hosts` jalan tiap 5 menit (`last_seen_at` terbaru
< 5 menit). Data nyata (hostname `vivo-2007`/`realme-C30s`, MAC, IP). Genuinely bekerja end-to-end; belum
diverifikasi Agung di browser.

**Langkah 2 — GenieACS Auto-WAN Configurable (pendekatan b, keputusan Agung):**
- **`default-wan` provision GenieACS** (`app/resources/genieacs/default-wan.js`) — adaptasi 2 script
  provision referensi rekan Agung (`docs/genieacs-auto-wan-reference/`, `targetVlan` 1000 / `targetVlanWan2`
  1200 HARDCODED) jadi SATU provision yang membaca `args` preset. Deteksi vendor (Huawei / CMCC / ZTE
  generic) + guard idempoten dipertahankan PERSIS. WAN1 (internet PPPoE) + WAN2 (bridge kedua) dalam satu
  provision, master switch `enabled`.
- **`App\Services\Network\GenieAcsPresetService`** — menulis provision `default-wan` + preset **TERPISAH
  `boss-auto-wan`** (BUKAN di-fold ke `default`) lewat **REST genieacs-nbi** (`PUT /provisions/<id>`,
  `PUT /presets/<id>`, `DELETE /presets/<id>` — dikonfirmasi 2026-09-07 GENUINELY berfungsi di
  genieacs-nbi 1.2.16, komentar lama di `apply.sh` yang bilang "tidak ada endpoint" keliru). Tidak perlu
  mongosh / docker exec / driver Mongo di boss-app. Cache preset genieacs-cwmp di-refresh tiap ~5,5 menit
  (`db.cache` `expire - timestamp` = 330s) → perubahan precondition/args berlaku otomatis tanpa restart.
- **Preset `boss-auto-wan` di-SCOPE lewat `precondition`** — preset `default` fleet-wide (~414 device)
  sudah punya masalah kronis `too_many_commits`/`too_many_rpcs` di ~68 device pohon-besar, menambah
  provision ke situ berisiko. `enabled=false` → preset dihapus total; `enabled=true` + ada SN allowlist
  (union wan1+wan2) → `precondition` = `DeviceID.SerialNumber = "SN1" OR ...` (HANYA SN itu); `enabled=true`
  + allowlist kosong → `precondition "true"` (fleet-wide — state akhir "dilonggarkan").
- **`remote_wan_configs`** (singleton id=1, platform-level — pola `payment_gateway_settings`). Kolom:
  `enabled`, `wan1_enabled`/`wan1_vlan`/`wan1_pppoe_username`/`wan1_pppoe_password`/`wan1_serial_allowlist`,
  `wan2_enabled`/`wan2_vlan`/`wan2_serial_allowlist`, `genieacs_sync_status`/`_synced_at`/`_sync_error`
  (pola `mikrotik_sync_*`). `toProvisionArgs()` = kontrak args posisional (8 elemen, args[7] = CSV SN
  allowlist WAN2 in-script).
- **`App\Livewire\Network\RemoteConfigSettings`** (`/remote-config`) — halaman "Konfig Remote". Simpan →
  `RemoteWanConfigService` men-dispatch `SyncRemoteWanConfigToGenieAcsJob` (async, retry 30s/2min/5min).
  Badge status GenieACS + poll conditional + "State di GenieACS live" (baca balik preset via
  `inspectAutoWanState()`).
- **Permission `remote_config.view`/`.manage`** — tier-admin + `noc` (pola `monitoring.*`).
  `RemoteWanConfigPolicy`.
- **Sidebar "Perangkat CPE" → grup collapsible TOGGLE-MURNI "Remote"** (pola persis "Komisi"/"Profil
  Paket": `toggle_only`, tanpa key `route`, `sidebar-subgroup-remote`). Isi: Perangkat CPE, Cek Status
  Device, Konfig Remote.
- **Guard berbasis ISI (bukan posisi)** — WAN1: skip kalau ada `WANPPPConnection` ber-Username di WCD
  1-8 × inst 1-2 di posisi MANA PUN (script referensi cuma 1-5 × .1). WAN2: `bridgeWithTargetVlanExists`
  — sapu WANConnectionDevice 1-2 × {WANIPConnection, WANPPPConnection} 1-3 cari ConnectionType `*bridg*`
  + VLAN cocok di posisi mana pun (keputusan Agung: "0 device punya WAN2" cuma soal slot ke-2, sebagian
  device mungkin sudah punya bridge di slot lain hasil konfig manual → guard cek-posisi bisa bikin dobel).
- **Deploy bertahap (go-ahead Agung)** — provision `default-wan` di-push ke GenieACS live (siap),
  `boss-auto-wan` preset `enabled=false` (tidak dibuat) sampai SN modem test masuk. Modem test (3-5,
  BARU) dicolok khusus di ro-hotspot. Setelah SN diketahui → Agung isi allowlist + `enabled=true` →
  preset scoped ke SN itu saja → restart genieacs-cwmp → ONT test auto-provision WAN1.

**Langkah 3 — cabang CT-COM di `default-wan.js` (2026-09-07):** device pertama untuk test end-to-end
(`CMDCA21C01E7`, CMDC H3-2S XPON) match NOL dari 3 cabang vendor lama. Investigasi: ~372/415 device fleet
pakai data model `X_CT-COM_*` (ZTE F663NV3a/M63X, Fiberhome GM220-S, CMDC H3-2S). Cabang `isCTCom`
ditambah (deteksi `X_CT-COM_UserInfo.UserName`; VLAN per-WAN di `X_CT-COM_WANGponLinkConfig.VLANIDMark`
LEVEL-WCD; PPPoE user/pass field standar; `ConnectionType="IP_Routed"` routed / `"PPPoE_Bridged"` bridge;
`X_CT-COM_ServiceList="INTERNET"`; LAN binding via `X_CT-COM_LanInterface` CSV path SSID). Guard idempoten
CT-COM **TERVERIFIKASI** ke `CMDCA21C01E7` — 4+ Inform, cwmp log NOL SetParameterValues/fault, WAN tree
identik.

**Langkah 4 — VLAN9-TR069 di ro-hotspot dieksekusi via RouterOS API** (2026-09-07): `vlan9-TR069` (vlan-id
9 tagged di ether2) + `10.1.16.1/20` (blok beda dari test-x86 `10.1.0.0/20`) + DHCP `dhcp-tr069` + Option
43 (`http://genieacs.bajastu.id:7547`) + masquerade per-subnet `10.1.16.0/20` (ro-hotspot pakai masq
per-subnet, bukan blanket SNAT). 235→235 PPP active nol drop, 4 VLAN + hotspot tak tersentuh.

**Langkah 5 — section "Device GenieACS Belum Ter-bind" di `/cpe-devices`** (2026-09-07): device yang ADA di
`db.devices` GenieACS tapi belum punya baris `cpe_devices`. `UnboundGenieacsDeviceService::list()` =
diff bulk query GenieACS vs `CpeDevice` (cache pendek). Kolom Serial/Manufacturer/MAC/Pertama Terlihat/
Terakhir Inform/ACS URL/Status BOSS App. Client-side DataTables + auto-reload dropdown. Endpoint internal
`GET /api/internal/cpe-devices/unbound-genieacs` (session-auth). Nol permission baru (reuse `cpe_devices.*`).

**Langkah 6 — test provisioning FRESH CT-COM = GAGAL (`preset_loop`)** (2026-09-08): modem test
`CMDCA473F158` (CMDC H3-2S XPON, fw V1.1.20P1T4) bootstrap ke GenieACS setelah Agung betulkan ACS URL
(`https://` → `http://...:7547`) + restart genieacs-cwmp. Preset `boss-auto-wan` mengeksekusi
`SetParameterValues` — jalur end-to-end (URL → Inform → preset → tulis config) **terbukti**. TAPI cabang
CT-COM stuck: nomor instance `WANPPPConnection` di-hardcode `.1`, device bikin di `.2`, `ctcFreeWcd()`
cuma scan `.1` → cabang WAN1 & WAN2 rebut WCD.1, VLANIDMark ke-timpa 10→172, tidak konvergen → GenieACS
raise `preset_loop` (retries=6) di 2 preset (`boss-auto-wan` + `default`). Kelas gotcha yang sudah dicatat
CLAUDE.md di v0.7.6 (instance number TR-069 tidak stabil). **Kondisi device**: WAN TR-069 manajemen (WCD.2,
`1_TR069_R_VID_9`, DHCP VLAN 9, `10.1.16.43`, Connected) UTUH; WCD.1 = 1 PPP setengah jadi (Enable=false,
Username kosong, `Unconfigured` — tidak lewat traffic); WAN1/WAN2 internet TIDAK terbentuk. 500 di admin
lokal modem (`net_lanmode_t.gch`) kemungkinan terkait. **Aksi mitigasi (nol perubahan kode, reversible)**:
`enabled=false` → preset `boss-auto-wan` dihapus; 2 fault `preset_loop` dihapus; allowlist SN
dipertahankan; provision `default-wan` tetap di GenieACS (harmless, tak direferensikan). Rekomendasi:
factory-reset `CMDCA473F158`, fix instance-number bug, retest.

Test: `GenieAcsPresetServiceTest` (10), `RemoteConfigSettingsLivewireTest` (9), `SidebarNavigationTest`
(+3), `UnboundGenieacsDeviceServiceTest` (8), `UnboundGenieacsDeviceControllerTest` (8),
`CpeParameterResolverServiceTest`, `CpeDeviceIndexLivewireTest` (+2). Full regression 1680 hijau
(5109 assertions). Pint clean. Docs dokumentasi bug: `default-wan.js` (blok KNOWN BUG), CLAUDE.md
("GenieACS Auto-WAN Configurable" — kronologi bug CT-COM), `docs/ROADMAP.md` (status v0.7.8).

## v0.9.0 — Commission: Approval + Clawback (merged `develop`→`main`, tagged `v0.9.13`)

Menutup sisa scope cluster Commission (v0.9.x). Eligibility (Pending→Eligible) sudah di v0.9.5, Payment
(Eligible→Paid) di v0.9.11 — yang belum: **Approval** dan **Clawback**. `CommissionStatus` sudah punya
case `Approved`/`Rejected` sejak v0.3.0 tapi tak pernah dipakai; sekarang di-wiring, plus case baru
`Clawback`.

### Approval — HANYA komisi Bulanan (recurring / limited_count)

- **Titik keputusan dikonfirmasi Agung (2026-09-07)**: Approval **tidak** berlaku untuk Titip. Entri
  Titip tetap langsung `Eligible` setelah OTP WhatsApp terverifikasi (keputusan eksplisit v0.9.6 — OTP =
  jaring pengaman, bukan review admin). Yang butuh gerbang manual adalah komisi bulanan, yang matang
  OTOMATIS dari invoice pelanggan lunas tanpa satu pun manusia yang me-review.
- **`App\Services\Commission\CommissionApprovalService`** baru: `approve()` (Eligible→Approved),
  `reject()` (Eligible→Rejected, **wajib alasan** — disimpan di `commission_ledger.notes` dengan prefix
  jejak + `reviewed_by`/`reviewed_at`). Menolak baris scheme=titip / non-Eligible secara eksplisit.
- **`CommissionPayoutService` payout bulanan sekarang `Approved` → `Paid`** (dulu `Eligible` → `Paid`).
  `payMonthlyRow()` menolak baris Eligible-belum-approve dengan pesan jelas; `payMonthlyForReferrer()`
  hanya query baris `Approved`. Titip TIDAK berubah (`Eligible` → `Paid`).
- **`MonthlyPayoutIndex` (`/payout-komisi-bulanan`) hanya menampilkan baris `Approved`.** Baris Eligible
  yang belum di-Approve muncul sebagai catatan pengingat ("X komisi bulanan masih menunggu approval") +
  link ke Fee Komisi.
- **UI aksi di Fee Komisi (`/titip-masuk`)**: tombol "Approve" + link "Reject" (modal alasan) untuk baris
  bulanan Eligible; tombol "Bayar Komisi" hanya muncul setelah `Approved`. Kartu ringkasan dipecah
  "Bulanan Menunggu Approval" vs "Bulanan Siap Dibayar".

### Clawback — semua skema (termasuk Titip), append-only

- Aksi admin manual "Batalkan" untuk baris `commission_ledger` berstatus Eligible / Approved / **bahkan
  Paid** (pelanggan batal / refund / koreksi). **TIDAK menghapus/mengubah baris asli** — `clawback()`
  membuat **BARIS BARU** (`amount` negatif, `status = Clawback`, `reversal_of_id` menunjuk baris asli,
  `reviewed_by`/`reviewed_at`, alasan wajib di `notes`). Prinsip append-only yang sama dengan
  `reseller_tax_ledger`/`cpe_action_logs`.
- Kalau baris yang di-clawback **sudah Paid** (uang sudah keluar): baris reversal ditandai `[UTANG]` di
  catatan + badge merah di UI "Utang: komisi asli sudah dibayar, perlu ditagih balik ke Referrer".
  Sistem **tidak** menarik uang otomatis — murni pencatatan.
- Ditolak untuk baris Pending / Rejected / yang sudah pernah di-clawback / baris Clawback itu sendiri.
- `ReferrerReferralResource` (`GET /api/v1/referrals`) — `commission_total_earned` sekarang ikut
  menjumlahkan baris Clawback (nominal negatif) → komisi yang dibatalkan ternetralkan dari total.

### Skema / permission

- Migration `2026_09_07_120000_add_approval_and_clawback_to_commission_ledger_table` —
  `reversal_of_id` (self-FK, `nullOnDelete`), `reviewed_by` (FK users, `nullOnDelete`), `reviewed_at`.
- Permission baru `commission_ledger.approve` + `commission_ledger.clawback`, keduanya **tier-admin**
  (superadmin + administrator — keputusan Agung, bukan superadmin-only). `CommissionLedgerPolicy::approve()`/
  `clawback()`.
- `CommissionStatus::Clawback` ('clawback').

### Rekonsiliasi Gap SmartOLT (48 ONU)

Bagian terpisah, tidak menyentuh kode komisi — lihat catatan di bawah / CLAUDE.md.

Test: `CommissionApprovalServiceTest` (14) + tambahan di `CommissionPayoutServiceTest` /
`TitipMasukIndexLivewireTest` / `MonthlyPayoutIndexLivewireTest`. Pint clean.

## v0.9.12 — Perpanjang → Invoice ASLI + Lunas + Cetak 2 Tipe (branch `perpanjang-invoice-asli-cetak`, belum merge/tag)

**Koreksi arah, dikonfirmasi Agung**: Invoice mulai BENAR-BENAR dipakai sekarang (BOSS App menggantikan
MixRadius/SmartOLT di production). Solusi untuk "Komisi Penjualan tidak pernah matang" BUKAN jalur bypass
baru yang menduplikat logic v0.9.5 — tapi HIDUPKAN jalur yang sudah ada.

### Perpanjang → Invoice ASLI + Lunas

- Aksi "Perpanjang" (`SubscriptionRenewalService::renew()`) sekarang, SETELAH proses Titip (tidak diubah),
  membuat **Invoice ASLI** untuk setiap periode bulan + langsung ditandai LUNAS lewat
  `InvoiceService::markPaid()` — SATU-SATUNYA jalur sah "invoice pelanggan lunas". Ini **caller ke-3**
  `markPaid()` (dulu: PATCH manual v0.3.4 + webhook Xendit v0.3.5).
- `markPaid()` OTOMATIS men-trigger `CommissionLedgerMaturityService::matureForPaidInvoice()` (v0.9.5) —
  **Komisi Penjualan (referral resmi, non-titip) matang tanpa satu baris logic komisi baru**, murni efek
  samping invoice beneran lunas. Diverifikasi live (customer #439, template `limited_count` Pending →
  Eligible + `amount` + `invoice_id` setelah Perpanjang).
- **BUKAN mengaktifkan `GenerateDueInvoices`** (job recurring TETAP off) — ini pembuatan invoice
  ON-DEMAND, dipicu manual. `subscriptions` "asli" tetap tidak diaktifkan.
- **`App\Services\Billing\RenewalInvoiceService`** baru — memakai 1 baris `subscriptions` tersembunyi per
  pelanggan (`name = "Perpanjangan Manual (BOSS App)"`, `status = Cancelled`, `monthly_amount = 0`),
  di-`firstOrCreate` sekali lalu dipakai ulang. `status = Cancelled` → INVISIBLE untuk `GenerateDueInvoices`
  (yang hanya query `status = Active`). Diperlukan karena `invoices.subscription_id` NOT NULL. Nominal +
  deskripsi asli datang per-invoice.
- **`InvoiceService::generateForPeriod()`** dapat 3 param opsional, semua default menjaga perilaku 3 caller
  subscription-based: `$overrideAmount` (= `PppPackage.sell_price` saat perpanjang), `$overrideDescription`
  (= "Perpanjangan layanan — {paket} ({bulan})"), `$applyTax` (false → lewati tax engine, `tax_total=0`,
  `grand_total=subtotal`, TIDAK menulis `reseller_tax_ledger`; kontrak tax v0.3.3 utuh untuk `true`).

### Checklist PPN per-pelanggan

- Migration `customers.tax_billable` (boolean, default false). **Off** → Invoice Perpanjang di-set
  `tax_total = 0`, tapi cetakan tetap menampilkan baris **"PPN (0%)"**. **On** → tax engine v0.3.3 jalan
  normal: `sell_price` = DPP, PPN ditambahkan di atasnya (selama `tax_components`/`reseller_tax_policies`
  dikonfigurasi — sekarang 0, jadi PPN tetap 0 tapi jalurnya aktif). `promo_price` DIABAIKAN (pakai
  `sell_price`, konsisten dengan `gross_amount` komisi Titip).
- **Guard anti-duplikat**: kalau invoice untuk customer+periode sudah ada (jalur mana pun), TIDAK membuat
  yang kedua — `generateForPeriod` idempoten mengembalikan yang existing + unique constraint DB
  `(subscription_id, period_start, period_end)`. Kalau belum Paid → dilunaskan; kalau sudah Paid → skip.
  (Perpanjang ke-2 bulan yang sama sudah di-hard-block lebih dulu oleh `titip->existingForMonth()`.)

### Cetak Invoice — 2 tipe (browser-print)

- Codebase TIDAK punya library PDF sama sekali → pendekatan **browser-print** (keputusan Agung): view HTML
  ber-CSS `@media print` + `@page`, auto `window.print()`. Nol dependency baru.
- `GET /invoices/{invoice}/print?format=standard|thermal&width=58|80` (`App\Http\Controllers\Billing\
  InvoicePrintController`, `web.invoices.print`, gate `InvoicePolicy::view`).
- **Standar** — A4, layout invoice biasa (kepala perusahaan dari `config/invoice.php` baru, fallback nama
  tenant; item, DPP, PPN, total, stempel "LUNAS").
- **Thermal** — 58mm/80mm, layout struk kasir monospace.
- Tombol dropdown "Cetak ▾" per baris di `/invoices` (Standar A4 / Thermal 80mm / Thermal 58mm), buka tab
  baru. Diverifikasi live terhadap `boss.bajastu.id` (HTTP 200, data sama, `@page A4` vs `58mm auto`).

**Test**: `SubscriptionRenewalServiceTest` +3 (invoice asli + maturity, reuse invoice existing, tax_billable
DPP+PPN), `InvoicePrintControllerTest` baru (5 — standar vs thermal, width default 80, autoprint toggle,
forbidden tanpa akses). 146 scoped test hijau.

### Revisi gabungan (5 bagian, sama branch)

**A — WA "payment received" di-suppress khusus Perpanjang.** `InvoiceService::markPaid()` dapat param
`bool $notifyCustomer = true`; `RenewalInvoiceService` memanggilnya `false`. Perpanjang multi-bulan tak lagi
membanjiri pelanggan dengan N pesan terpisah. Dua caller lain (PATCH manual, webhook Xendit) TETAP kirim.
Maturity komisi tidak terpengaruh flag ini.

**B — Section "Invoice" di Detail Pelanggan** (referensi MixRadius "Invoice & Session"). `CustomerShow`
menampilkan list invoice KHUSUS pelanggan itu (No. Invoice / Deskripsi / Jumlah / Periode / Jatuh Tempo /
Status / tombol Cetak dropdown Standar+Thermal). Menu `/invoices` global TETAP ADA untuk overview lintas
pelanggan (default: pertahankan keduanya).

**C — Rate Komisi sembunyikan paket gratis.** `CommissionRateIndex` filter `sell_price > 0` di list DAN
di `edit()`/`saveRate()` (guard, bukan cuma sembunyikan baris) — paket gratis mustahil hasilkan komisi.

**D — "Fee Komisi" (`/titip-masuk`) diperluas jadi SEMUA jenis komisi.** Filter baru "Jenis Komisi"
(Semua/Titip/Bulanan). Kolom "Uang Diterima"/"Setoran"/checkbox setor hanya untuk baris Titip; baris
Bulanan tampilkan "—". Baris `scheme = NULL` (template belum matang) tidak pernah muncul. Ringkasan dipisah
4 kartu: Komisi Titip Harus Dibayar / Setoran Titip Belum Masuk / Komisi Bulanan Harus Dibayar / Total
gabungan. **Pembayaran komisi Bulanan bisa langsung dari halaman ini** (`CommissionPayoutService::
payMonthlyRow()` baru + `payMonthlyForReferrer()`) TAPI hanya untuk baris yang jendela payout paketnya
sedang terbuka (`isRowPayableNow()`, guard di service) — tanpa bukti bayar (beda Titip). Halaman "Payout
Bulanan" (`MonthlyPayoutIndex`) TETAP ADA untuk alur batch khusus bulanan.

**E — Menu baru "Riwayat Pembayaran" (`/riwayat-pembayaran-komisi`)** di grup sidebar "Komisi". List
SEMUA `commission_ledger` `status = Paid` (Titip + Bulanan) — kapan, ke siapa, berapa, jenis, bukti. Filter
tanggal + referrer + jenis. Grafik bar bertumpuk (Titip vs Bulanan) total komisi dibayar per bulan, pakai
Chart.js yang SUDAH ada di codebase (`window.commissionPaidChart` di `resources/js/app.js`, pola
`wire:ignore` + dispatched event — bukan dependency baru).

**Test revisi**: `InvoiceMarkPaidTriggersWhatsappTest` +1 (notifyCustomer=false), `CommissionRateIndexLivewireTest`
+1 (paket gratis), `TitipMasukIndexLivewireTest` (rework: titip+bulanan+filter jenis, payMonthlyRow ×2),
`CustomerShowInvoiceSectionTest` baru (3), `CommissionPaymentHistoryLivewireTest` baru (4). Frontend bundle
di-rebuild (`FrontendBuildTest` hijau). 282 scoped test hijau.

## v0.14.5.4 — Local Address dari gateway_ip + Ensure IP Pool Sebelum Push Profil (branch `investigasi-local-address-drift`)

Dua bug nyata di jalur RouterOS live-push `/ppp profile` (Grup Profil tipe ppp + Profil PPP + Profil
Expired), ditemukan lewat investigasi read-only terhadap `ro-hotspot.bajastu.id` (NAS uji coba — bukan
`test-x86-bajastu`) setelah Agung menghapus semua `/ip pool` langsung di WinBox.

**BUG #1 — `local-address` `/ppp profile` tidak pernah dikirim.** `customer_ip_pools.gateway_ip` disimpan
sejak v0.14.2 KHUSUS untuk jadi `local-address` `/ppp profile` (lihat CLAUDE.md "IP Pool Pelanggan"
v0.14.2.1) — tapi wiring-nya kelewat di v0.14.3/v0.14.5: `PushNetworkProfileGroupToMikrotikJob::syncPpp()`,
`PushPppPackageToMikrotikJob` sama-sama panggil `syncPppProfile()` tanpa argumen `$localAddress` (default
`null`). Akibat nyata: PPP interface klien tidak dapat gateway di sisi router → pelanggan connect tapi tidak
dapat routing / active connection gagal. Diperbaiki: `$pool->gateway_ip` di-resolve LIVE tiap push (sama
pola dns/parent-queue yang diwariskan dari Grup Profil) dan diteruskan sebagai `$localAddress`.
`PushExpiredProfileToMikrotikJob` sudah benar (pola berbeda — nama pool sebagai `local-address`, bukan
`gateway_ip` — konfirmasi Agung terpisah), tidak diubah untuk FIX 1.

**BUG #2 — resync gagal PERMANEN setelah admin hapus `/ip pool` manual.** `PushNetworkProfileGroupToMikrotikJob`/
`PushPppPackageToMikrotikJob`/`PushExpiredProfileToMikrotikJob` push `/ppp profile` yang mereferensikan
sebuah `/ip pool` (`remote-address`/`local-address=<nama pool>`) TANPA memastikan pool itu ada di router
dulu. RouterOS menolak `/ppp/profile/add remote-address=<nama pool>` kalau pool tak ada ("invalid value for
argument remote-address:") → status Grup Profil `failed` selamanya, klik "Sync Ulang" berapa kali pun tetap
gagal (status BOSS App bilang pool "synced" padahal sudah drift). Diperbaiki: ketiga Job sekarang panggil
`syncIpPool()` (idempoten, lookup by-comment) DULU sebelum `syncPppProfile()`. Sukses → `pool->markSynced()`.
Gagal → pool + entity induk `markSyncFailed()` dengan pesan jelas ("IP Pool gagal disinkronkan dulu: ..."),
`/ppp profile` TIDAK di-push. Satu klik "Sync Ulang" jadi membangun ulang pool + profile dalam urutan benar.

**Diverifikasi NYATA di `ro-hotspot.bajastu.id`** (`test-x86-bajastu` tidak disentuh): Grup Profil #26
`PPPoE-Remote` (status `failed`, "invalid value for argument remote-address:") → 1× resync → `synced`;
router: `/ip pool PPPoE-Remote` (comment `BOSS App - Customer IP Pool #33`, ranges `10.0.0.10-10.0.3.254`)
otomatis dibuat ulang, `/ppp profile PPPoE-Remote` sekarang `local-address=10.0.1.1` (= Pool #33 `gateway_ip`,
sebelumnya kosong), `remote-address=PPPoE-Remote`, `dns-server=1.1.1.1,8.8.8.8` + `/interface pppoe-server
server PPPoE-Remote` ikut dibuat. Resync ke-2 idempoten (tetap 1 pool / 1 profile / 1 pppoe-server). Profil
PPP throwaway di Grup #26 juga diverifikasi: `local-address=10.0.1.1`, `rate-limit=...5` (priority di slot
ke-5), lalu dihapus bersih.

### Bagian A — ATURAN KERAS 1:1 Grup Profil ⇄ Profil PPP + edit-in-place (dikonfirmasi Agung)

**1 Grup Profil HANYA BOLEH dipakai 1 Profil PPP aktif** — tanpa syarat. Alasan teknis: satu `/ppp profile`
di RouterOS cuma bisa punya satu `rate-limit`, tidak bisa menampung limitasi banyak paket sekaligus.

- **Investigasi data dev**: cuma 1 `PppPackage` genuinely-live (#16 pada group #27); semua yang lain sudah
  soft-deleted. NOL konflik → constraint bisa ditegakkan tanpa migrasi data.
- **Migration** `2026_09_06_090000` — partial unique index `ppp_packages (network_profile_group_id) WHERE
  deleted_at IS NULL AND is_active`. Profil PPP yang di-soft-delete ATAU dinonaktifkan tidak menghalangi
  Grup Profil dipakai ulang.
- **`PppPackage::groupTakenByAnother()`** — dipakai `Store`/`UpdatePppPackageRequest` + `PppPackageIndex`
  untuk pesan jelas ("Grup Profil ini sudah dipakai paket \"X\" — 1 Grup Profil cuma bisa dipakai 1 Profil
  PPP.") alih-alih error constraint mentah. Dropdown Grup Profil di form CREATE hanya menampilkan grup yang
  belum dipakai (`availableGroupOptions`); form EDIT tetap menyertakan grup yang sedang dipakai paket itu.
- **Tidak ada lagi `/ppp profile` terpisah untuk Profil PPP.** Grup Profil + Profil PPP-nya berbagi SATU
  objek `/ppp profile` (di-lookup by comment Grup Profil). Profil PPP hanya menambahkan `rate-limit` (dari
  Bandwidth Profile) + `session-timeout` (dari Masa Aktif) ke profile itu. **`App\Services\Network\
  PppProfileSyncService`** baru = satu-satunya tempat objek itu dirakit + dipush; dipakai bareng
  `PushNetworkProfileGroupToMikrotikJob` DAN `PushPppPackageToMikrotikJob` — "Sync Ulang" dari sisi mana pun
  konvergen ke objek router yang sama. `PushPppPackageToMikrotikJob` menandai package DAN Grup Profil synced.
- **Profil PPP dihapus/dinonaktifkan → `/ppp profile` Grup Profil di-RESET ke bare** (poin 4 brief,
  keputusan Agung): `RouterOsGateway::syncPppProfile()`'s cabang SET sekarang mengirim `rate-limit=""` /
  `session-timeout="0s"` unconditional (diverifikasi live di `ro-hotspot`: RouterOS menerima keduanya). Itu
  profile = PPPoE Server Default Profile — fallback untuk sesi yang RADIUS tidak beri profile spesifik;
  meninggalkan `rate-limit` basi akan diam-diam membatasi bandwidth setiap sesi tak-terklasifikasi.
  `RemovePppPackageFromMikrotikJob` tidak lagi menghapus objek `/ppp profile` (tidak ada objek terpisah) —
  ia re-push Grup Profil dalam mode bare.
- **`PppPackage::routerOsProfileName()` (auto-differentiate v0.14.5.3) DIHAPUS** — tidak relevan lagi
  karena tidak pernah ada 2 objek `/ppp profile` bersaing. `NetworkProfileGroupService::
  repushCollidingPppPackages()` ikut dihapus.

### Bagian B — Auto-differentiate nama IP Pool kalau bentrok nama `/ppp profile`

Bug dari WinBox: IP Pool + `/ppp profile` nama SAMA ("PPPoE-Remote") → RouterOS gagal resolve
`remote-address` ("could not determine remote address, using 10.113.100.xxx" — klien PPPoE dapat IP fallback
salah). **`CustomerIpPool::routerOsPoolName()`** — nama yang dikirim ke `/ip pool` auto-menambah suffix
`" (pool)"` kalau bentrok nama Grup Profil tipe ppp di NAS yang sama. Kolom DB `name` tidak berubah.
SETIAP `/ip pool` push (`PushCustomerIpPoolToMikrotikJob`, `PppProfileSyncService`, `PushExpiredProfileToMikrotikJob`,
`syncHotspotServerPool`) DAN setiap `remote-address`/`local-address=<nama pool>` di `/ppp profile` sekarang
pakai nilai ini. `PushCustomerIpPoolToMikrotikJob` re-dispatch push Grup Profil ppp yang mereferensikan pool
supaya `remote-address`-nya ikut nama baru.

### Test

`PppPackageMikrotikSyncTest` ditulis ulang total (arsitektur 1-objek), `NetworkProfileGroupMikrotikSyncTest`
(pool-ensure + drift dari v0.14.5.4), `ExpiredProfileMikrotikSyncTest` (+1), `PppPackageTest` (3 test
`routerOsProfileName` → 3 test `groupTakenByAnother`), `CustomerIpPoolTest` (BARU — 4 test `routerOsPoolName`),
`PppPackageApiTest`/`PppPackageIndexLivewireTest` (+ test 1:1: paket kedua ditolak, deactivate/delete
membebaskan grup, dropdown exclude grup terpakai), `NetworkProfileGroupApiTest` (test `repushCollidingPppPackages`
dihapus). Assertion `localAddress === null` lama diganti `=== gateway_ip`.

### Diverifikasi NYATA di `ro-hotspot.bajastu.id` (`test-x86-bajastu` tidak disentuh)

Grup Profil #26 `PPPoE-Remote` (status `failed`, "invalid value for argument remote-address:") → 1× resync →
`synced`; router: `/ip pool PPPoE-Remote` (comment `#33`, ranges `10.0.0.10-10.0.3.254`) otomatis dibuat
ulang, `/ppp profile PPPoE-Remote` sekarang `local-address=10.0.1.1` (sebelumnya kosong),
`remote-address=PPPoE-Remote`, `dns-server=1.1.1.1,8.8.8.8` + `/interface pppoe-server server` ikut dibuat.
Resync ke-2 idempoten. **Bagian A/B diverifikasi nyata di Grup Profil #27 + PppPackage #16 "PPPoE-Remote"**
(skenario yang genuinely ada di router): push → SATU `/ppp profile` (comment group #27) dengan
`rate-limit` pkg #16, objek `"(pkg #16)"` lama disapu, `/ip pool` → `"PPPoE-Remote (pool)"`,
`remote-address` ikut. Idempoten 2× (package-side + group-side konvergen). `groupTakenByAnother(27)`
menolak paket kedua. Deactivate #16 → `rate-limit` kosong; reactivate → restored; #16 dikembalikan ke
`is_active=1`/`synced`. **Belum**: satu koneksi PPPoE nyata masuk (butuh Agung / hardware).

### DARURAT 2026-09-06 — grup burst `rate-limit` `"1s/1s"` memutus ~200 sesi PPPoE pelanggan

Insiden produksi di `ro-hotspot.bajastu.id`: sesi PPPoE pelanggan terputus massal, log MikroTik banjir
`could not add queue: no download-burst-time (6)`. **Akar**: `RouterOsQueuePriority::toRateLimitString()`
(v0.14.5.1) mengeluarkan `"{rate} {rate} {rate} 1s/1s {priority}"` — RouterOS MENERIMA-nya di
`/ppp profile/set` tapi GAGAL menerjemahkannya jadi `/queue simple` dinamis saat sesi connect (burst-time
`"1s/1s"` bukan format sah di parser PPP→queue yang lebih ketat). **Perbaikan langsung**: `/ppp profile`
di-set manual ke `"15000k/15000k"` → log berhenti banjir <1 menit, sesi reconnect (210 active, 140
queue). **Fix kode**: `toRateLimitString()` → format POLOS `"{up}k/{down}k"` saja (tanpa burst/priority);
priority jadi "stored, not pushed" (RouterOS default = 8 = `DEFAULT`). `composeRateLimit()` baru =
jalur burst all-or-nothing yang benar (burst-time integer detik, NEVER `"Ns"`) untuk masa depan. Tidak ada
field burst di form → tidak ada validasi form yang perlu ditambah. `RouterOsQueuePriorityTest` baru;
assertion `PppPackageMikrotikSyncTest`/`HotspotPackageMikrotikSyncTest` disesuaikan.

## v0.14.5.3 — Aturan Nama Profil Paket: dunia PPP bebas senama, auto-differentiate di router (branch `investigasi-nama-paket-vs-grup`, merged + tagged `v0.14.5.3`)

Ralat aturan collision nama v0.14.5 — dikonfirmasi eksplisit Agung (lihat CLAUDE.md "ATURAN NAMA PROFIL
PAKET — FINAL" untuk aturan lengkap permanen).

**Investigasi (branch ini awalnya murni investigasi)**: dikonfirmasi dari kode langsung — Grup Profil (ppp)
DAN Profil PPP sama-sama push `/ppp profile` dengan `name` VERBATIM (pembeda cuma di `comment`, lookup
by-comment). Nama `/ppp profile` wajib unik router-wide → dua objek senama = RouterOS tolak yang kedua.
Form Profil PPP TIDAK auto-prefill nama dari Grup Profil (Agung ketik sendiri). Data dev membuktikan:
`PppPackage #2` bernama `test-10Mbps-HomeFixed-1` di bawah grup `#11` `test-10Mbps-HomeFixed` — pola
"terpaksa tambah `-1`" karena diblokir validasi.

**FIX 1 — longgarkan.** `PppPackage::collidesWithExistingName()` tidak lagi memblokir nama sama dengan Grup
Profil tipe ppp / Profil PPP lain. Sekarang HANYA memblokir bentrok dengan dunia HOTSPOT (Grup Profil tipe
hotspot / `HotspotPackage`) di NAS yang sama. Param `$ignorePackageId` (dead) dihapus dari signature + 3
call site.

**FIX 2 — auto-differentiate nama router.** `PppPackage::routerOsProfileName(): string` (baru) — dipakai
`PushPppPackageToMikrotikJob` alih-alih `$package->name`. Verbatim kecuali bentrok dengan Grup Profil ppp
di NAS yang sama ATAU Profil PPP ber-id lebih kecil di NAS yang sama → `"{nama} (pkg #{id})"`. Kolom DB
`name` (yang dilihat/diedit Agung) tidak berubah. `NetworkProfileGroupService::create()/update()`
me-re-dispatch push Profil PPP senama di NAS yang sama sebelum push Grup Profil-nya (FIFO single-worker →
paket geser ke suffix duluan). Keterbatasan multi-worker / rename di luar service di-flag di CLAUDE.md.

**FIX 3 — Hotspot vs PPP tetap terjaga.** IP Pool: `customer_ip_pools` unique `(nas_id, name)` sudah
memblokir pool hotspot vs ppp senama — dikonfirmasi + dites (`test_a_ppp_pool_cannot_share_a_name_with_a_hotspot_pool_on_the_same_nas`).
Profil PPP vs Profil/Grup Hotspot: FIX 1 sudah menegakkan arah PPP→Hotspot. Arah Hotspot→PPP belum
simetris (di-flag).

**FIX 4 — Bandwidth Profile bebas.** Dikonfirmasi tidak ada validasi nama lintas-entitas — hanya keunikan
`(tenant_id, name)` antar-BandwidthProfile. Dites
(`test_bandwidth_profile_name_may_match_a_grup_profil_or_ppp_package_name`).

**Test**: `PppPackageTest` (rewrite collision section + 3 test `routerOsProfileName()`), `PppPackageApiTest`
(rewrite 2 + 2 test hotspot-block baru), `PppPackageIndexLivewireTest` (rewrite 2 + 1 baru),
`PppPackageMikrotikSyncTest` (+2 test verbatim vs suffix), `NetworkProfileGroupApiTest` (+1 test re-push),
`CustomerIpPoolApiTest` (+1), `BandwidthProfileApiTest` (+1). Full regression suite hijau. Pint clean.
Merged + tagged `v0.14.5.3`.
## v0.14.5.2 — Revisi: Masa Aktif 0 = Unlimited (Profil PPP) (branch `masa-aktif-0-unlimited`, merged + tagged `v0.14.5.2`)

Ditemukan Agung saat testing: form Profil PPP (v0.14.5) menolak Masa Aktif = 0 ("Value must be greater
than or equal to 1"). Referensi MixRadius mengizinkan 0 = "UNLIMITED" (paket gratis/tanpa batas waktu).

**Investigasi** — dikonfirmasi `PppPackage::active_duration_value` cuma punya SATU downstream consumer:
`PppPackage::routerOsSessionTimeout()` (dipakai `PushPppPackageToMikrotikJob` → `RouterOsGateway::syncPppProfile()`
untuk `/ppp profile` `session-timeout`). **TIDAK ADA perhitungan tanggal expired pelanggan di mana pun** —
billing masih manual/MixRadius, `subscriptions` tidak menghitung dari durasi paket. Jadi risiko "0 bulan =
tanggal expired di masa lalu" tidak ada di codebase ini.

**Fix:**
- `PppPackage::routerOsSessionTimeout(): ?string` (dulu `string`) — return `null` kalau
  `active_duration_value === 0`. `null` = parameter `session-timeout` tidak dikirim ke RouterOS sama
  sekali (router pakai default = tanpa timeout). Sama posture `HotspotPackage::routerOsSessionTimeout()`
  yang sudah `null` untuk Unlimited. Guard di cabang add/set `syncPppProfile()` sudah menangani null
  (skip param) — nol perubahan gateway.
- `PppPackage::isUnlimitedDuration(): bool` — helper untuk UI + resource.
- Validasi `min:1` → `min:0` di 4 tempat: `StorePppPackageRequest`, `UpdatePppPackageRequest`,
  `PppPackageIndex` (rules create + edit). Nilai negatif tetap ditolak.
- Form Profil PPP: `min="0"` di input + hint "0 = Unlimited (tanpa batas waktu, mengikuti konvensi
  MixRadius)". List: tampil "Unlimited" untuk paket bernilai 0.
- `PppPackageResource` dapat field additive `is_unlimited_duration`. `PppPackageFactory::unlimitedDuration()`
  state baru.
- **Profil Hotspot (v0.14.4) — TIDAK diubah** (beda konteks): sudah punya toggle eksplisit
  `profile_type=unlimited` untuk arti "tanpa batas" (bikin durasi null); `limit_type=time_base` yang
  genuinely butuh durasi ≥ 1 (voucher "3 hari") tetap `min:1`. Menambah "0 = unlimited" di situ = 2 cara
  bilang hal yang sama = membingungkan.
- **Keterbatasan diketahui, di-flag** (sama seperti kasus session-timeout Profil Hotspot v0.14.4):
  mengubah paket yang SUDAH ter-sync dari durasi nyata ke 0 lalu push ulang tidak aktif menghapus
  `session-timeout` lama di router — cuma dibiarkan. Paket baru dibuat langsung sebagai Unlimited tidak
  ada masalah.

**Test**: `PppPackageTest` (unit — 0→null, isUnlimitedDuration), `PppPackageMikrotikSyncTest` (push job
kirim null session-timeout untuk paket unlimited), `PppPackageApiTest` (+3), `PppPackageIndexLivewireTest`
(+4 termasuk list tampil "Unlimited"). Full regression suite + Pint clean.

## v0.9.11 Amandemen — Backup + Hapus Data Test + Tanggal Payout Konfigurable per Rate (branch `payout-komisi-instan-batch`, merged + tagged `v0.9.11`)

Lanjutan sprint v0.9.11 di branch yang sama.

**Backup + hapus data test.** `./scripts/backup.sh` (full pg_dump) + export JSON terpisah
(`backups/exports/`) sebelum menghapus apa pun. Investigasi menemukan **4 baris `commission_ledger`** —
3 dari customer test-daftar (id 560) + Referrer Kamisem (dugaan), **1 baris ANOMALI (id 10)** di tenant
44 "Zemlak-Bergstrom" (customer/user/tenant semua Faker, dibuat di 1 detik yang sama 2026-09-04 —
fixture testing, bukan data nyata; dikonfirmasi ekshaustif: tenant 44 cuma punya 4 baris di SELURUH
skema). Agung konfirmasi hapus semua. Dihapus lewat cascade FK: `Customer::find(560)->delete()` (cascade
ke 3 commission_ledger + timeline entries), `Tenant::find(44)->delete()` (cascade ke user 25, customer
564, commission_ledger 10). **Referrer Kamisem, CommissionRate, PppPackage TIDAK disentuh** (konfigurasi).
Verifikasi lewat render Livewire nyata: Fee Komisi / Payout Bulanan / Portal Referrer semua bersih.

**Tanggal payout konfigurable per `CommissionRate`.** Generalisasi dari hardcode global "5-7" (yang
sempat dibangun di sprint v0.9.11 utama) jadi field per paket:
- Migration `2026_09_05_150000` — `commission_rates.payout_window_start_day`/`_end_day` (unsigned tinyint,
  nullable, berpasangan). Data existing paket `HomeFixed-10Mbps` di-backfill 5/7 (by name, no-op di
  instalasi baru) supaya perilaku existing tidak berubah.
- KEDUANYA NULL (default) = komisi dari rate itu bisa dibayar KAPAN SAJA. Diisi = hanya di rentang itu.
- `CommissionRate::hasPayoutWindow()`/`isWithinPayoutWindow(?Carbon)`/`payoutWindowErrors()` (validasi
  lintas-field: berpasangan + `end >= start`, satu sumber kebenaran dipakai Store/UpdateCommissionRateRequest
  + `CommissionRateIndex`).
- `CommissionPayoutService` **dirombak**: konstanta `PAYOUT_WINDOW_*` + `isWithinMonthlyPayoutWindow()`
  global DIHAPUS, diganti `isRowPayableNow(CommissionLedger, ?Carbon)` yang resolve rate LIVE dari
  `customer->pppPackage->commissionRate` per baris. `payMonthlyForReferrer()` tidak lagi throw kalau di
  luar jendela — sekarang membayar baris yang genuinely payable & MELEWATI sisanya (sama semantik
  `payTitipForReferrer()`). Referrer dengan komisi dari beberapa paket berjendela beda → tiap baris dicek
  independen.
- Form Rate Komisi: fieldset baru "Jendela Tanggal Payout (Opsional)" (2 input angka). Halaman Payout
  Bulanan: kolom "Jendela Payout" per baris (badge Buka/Tutup), tombol per grup dinonaktifkan saat 0
  baris payable. `CommissionRateResource` + docs/API.md dapat 2 field baru.
- **Test dirombak**: bagian "Bulanan" `CommissionPayoutServiceTest` + `MonthlyPayoutIndexLivewireTest`
  ditulis ulang total untuk desain per-rate (termasuk skenario "2 paket, 1 jendela buka 1 tutup → cuma 1
  dibayar"), +4 `CommissionRateIndexLivewireTest`, +4 `CommissionRateApiTest`. Full regression suite +
  Pint clean.

## v0.9.11 — Payout Komisi: Instan (Titip) & Batch Bulanan (Tanggal 5-7) (branch `payout-komisi-instan-batch`, dari `main`, belum di-merge/tag)

Menutup bagian "Payment" dari scope Commission (v0.9.0) yang belum pernah dibangun — v0.9.5 (Auto-Maturity)
cuma menangani transisi Pending→Eligible, tidak pernah ada mekanisme pembayaran aktual.

**Investigasi fondasi**: `commission_ledger` tidak punya kolom tracking pembayaran sama sekali sebelum
sprint ini. `App\Enums\CommissionStatus` ternyata SUDAH punya case `Paid` (juga `Approved`/`Rejected`)
sejak v0.3.0 — tapi grep menyeluruh membuktikan tidak ada satu baris kode pun yang pernah mentransisikan
status ke situ (cuma dipakai sebagai daftar pilihan filter/badge warna). Konsep `commission_payouts`
sebagai tabel terpisah (dari perencanaan sangat awal) **tidak pernah direalisasikan sama sekali** — grep
migrations/models/CLAUDE.md/ROADMAP.md nol hasil. Mengikuti pola yang sama dengan tracking setoran Titip
(v0.9.8): perluas `commission_ledger` itu sendiri (`paid_at`/`paid_by`/`payment_proof_path`), bukan tabel
baru — dan reuse `status` enum yang sudah ada (`Eligible`→`Paid`), bukan boolean `is_paid` terpisah.

**Dua mekanisme payout, sengaja berbeda, tidak disatukan** (`App\Services\Commission\CommissionPayoutService`):

1. **Titip — instan, kapan saja.** "Bayar Komisi Sekarang" (per baris) & "Bayar Semua yang Bisa Dibayar"
   (per grup Referrer) di halaman Fee Komisi (`/titip-masuk`). GUARD KERAS: hanya bisa dibayar kalau
   `status=Eligible` DAN `deposit_status=SudahSetor` — tidak bisa bayar komisi sebelum setoran uang cash-nya
   sendiri confirmed masuk dari Referrer. Wajib upload 1 foto bukti bayar (transfer/cash) per
   transaksi/batch — disimpan privat di disk 'local' (`payment_proof_path`), ditampilkan lewat endpoint
   ber-auth baru `GET /commission-payment-proofs/{id}` (`App\Http\Controllers\CommissionPaymentProofController`,
   mirror `FiberNodePhotoController` v0.16.0 — termasuk bug type-hint `Illuminate\Http\Response` vs
   `Symfony\Component\HttpFoundation\StreamedResponse` di bawah `Storage::fake()`, ditemukan & diperbaiki di
   controller baru ini, kemungkinan besar juga ada di `FiberNodePhotoController` tapi tidak disentuh —
   di luar scope, belum ada test yang mengetes controller itu).
2. **Bulanan (recurring/limited_count) — batch, jendela tanggal 5-7 SAJA.** Halaman baru
   `/payout-komisi-bulanan` (`App\Livewire\Commission\MonthlyPayoutIndex`) — list semua baris Eligible
   dikelompokkan per Referrer, tombol "Proses Payout" membayar SEMUA baris Referrer itu sekaligus (batch).
   GUARD di `CommissionPayoutService::isWithinMonthlyPayoutWindow()`/`payMonthlyForReferrer()` — bukan cuma
   validasi UI, memanggil method Livewire-nya langsung di luar tanggal 5-7 tetap ditolak
   (`RuntimeException`), tidak ada jalur bypass. Tidak mensyaratkan bukti bayar (beda dari Titip).

**`CommissionLedgerPolicy::markPaid()`** — reuse permission `commission_ledger.manage` yang sudah ada
(sama posture `markDeposit`, tidak ada permission baru). Sidebar: "Payout Bulanan" ditambahkan sebagai
child baru grup "Komisi" (sejajar "Rate Komisi"/"Fee Komisi"). `ReferrerReferralResource` (`GET
/api/v1/referrers/...`) dapat field additive `paid_at` per baris komisi.

**Test**: `CommissionPayoutServiceTest` (11 — guard Titip lengkap: sudah-setor/belum-setor/sudah-
dibayar/skema-salah, batch per-referrer skip yang tidak memenuhi syarat, jendela tanggal 5-7 true/false via
`Carbon::setTestNow()`, batch bulanan berhasil/ditolak), `TitipMasukIndexPayoutLivewireTest` (7 — tombol
hanya muncul untuk baris yang memenuhi syarat, upload wajib, guard server-side tidak bisa di-bypass lewat
panggilan langsung, batch per grup, permission), `MonthlyPayoutIndexLivewireTest` (7 — banner+tombol
reaktif terhadap tanggal, panggilan langsung di luar jendela tetap ditolak, batch berhasil di dalam
jendela, permission), `CommissionPaymentProofControllerTest` (4 — akses sah, forbidden, cross-tenant 404,
belum-ada-bukti 404). Full regression suite + Pint clean.

Migration `2026_09_05_090000_add_payout_tracking_to_commission_ledger_table` (`paid_at`/`paid_by`/
`payment_proof_path`, nullable, `paid_by` `nullOnDelete`). Belum di-merge/tag — menunggu verifikasi manual
Agung, termasuk verifikasi guard tanggal 5-7 (lihat catatan di laporan sesi ini untuk cara mem-verifikasi
tanpa perlu menunggu tanggal aslinya).

## WhatsApp Gateway Reliability — fix race condition + Kode Pairing + evaluasi WAHA (branch `whatsapp-gateway-reliability`, dari `main`, belum di-merge/tag)

Investigasi keluhan Agung: WhatsApp Gateway sering putus koneksi, scan QR lambat, sering perlu refresh
berkali-kali untuk connect.

**LANGKAH 1 — investigasi pola disconnect (log riil ~20 jam container, bukan tebakan).** Statistik dari
`docker compose logs whatsapp-gateway`: 9× `session disconnected` (statusCode 515/428/503, transient,
semua reconnect otomatis sukses attempt-1), **3× `logged_out` (conflict `device_removed`, statusCode 401)
dalam <1.5 jam** pada satu window, 4× QR baru ter-generate (butuh re-pairing penuh, bukan cuma reconnect).
Backoff eksponensial (5s→60s, dari fix v0.9.6 sebelumnya) dikonfirmasi BEKERJA SESUAI DESAIN — pola
"attempt selalu 1" bukan bug, itu karena tiap rantai kegagalan pendek (reset begitu `connection:open`
tercapai), bukan backoff gagal eskalasi.

**Root cause `device_removed` — DITEMUKAN via pembacaan source Baileys langsung (`lib/Socket/socket.js`),
BUKAN kebocoran socket lama** (Baileys sendiri sudah memanggil `end()`/`ws.close()` internal di setiap
disconnect, dikonfirmasi dari source — bukan hipotesis). **RACE CONDITION nyata**: `connect()` versi lama
punya 2 `await` (`useMultiFileAuthState`, `fetchLatestBaileysVersion`) SEBELUM `this.sessions.set(...)` —
kalau `connect()` terpanggil dua kali nyaris bersamaan untuk `sessionKey` yang sama (mis. `index.js`
`app.listen()` mulai menerima request SEBELUM `restoreAll()` selesai, race UI-refresh vs auto-reconnect
timer), KEDUANYA lolos cek `!existing.sock` di `ensureConnected()` dan KEDUANYA memanggil `makeWASocket()`
— dua socket hidup sekaligus mengautentikasi sebagai perangkat yang SAMA, dideteksi server WhatsApp
sebagai konflik → `device_removed`.

**Baileys version**: sudah di versi stabil TERBARU (`6.7.24`, resolusi dari range `^6.7.9`) — dikonfirmasi
via `npm view`. Versi lebih baru (`7.0.0-rc14`) masih RILIS RC (release candidate), belum stabil — TIDAK
direkomendasikan upgrade sekarang.

**FIX (`whatsapp-gateway/src/sessionManager.js`)**:
1. **`connectLocks` (Map<sessionKey, Promise>)** — `connect()` untuk key yang sudah punya panggilan
   in-flight tidak lagi memulai `makeWASocket()` baru, melainkan `await` Promise yang SAMA. Menutup race
   secara struktural, di titik manapun ia bisa terjadi.
2. **`getOrRefreshQr()` pada status `disconnected`** sekarang membatalkan timer backoff yang masih
   menunggu (`entry.reconnectTimer`) lalu reconnect SEKARANG (aman berkat lock #1) — sebelumnya tombol
   refresh di UI adalah NO-OP total selama window backoff (kemungkinan besar akar "harus refresh
   berkali-kali, kelihatannya tidak ngaruh").

**Verifikasi**:
- **Isolasi murni** (`whatsapp-gateway/test-connect-lock-race.js`, Baileys di-stub via `require.cache`
  substitution — dijalankan manual, disimpan di repo): 2 panggilan `connect()` bersamaan untuk key sama →
  `makeWASocket` cuma 1x; key beda → tetap 2x independen; panggilan berurutan (bukan bersamaan) → tetap 2x
  (lock cuma untuk yang BENAR-BENAR bersamaan). Semua 3 skenario LULUS.
- **REAL, terhadap container `whatsapp-gateway` yang sudah di-rebuild+redeploy** (`docker compose up -d
  --build`): 2 request `GET /sessions/direct/qr` yang genuinely bersamaan (`Http::pool()`) → tepat **1**
  baris log `"new QR code generated"` (sebelum fix, ini berpotensi 2 socket). Round-trip penuh terverifikasi:
  QR ter-generate → webhook ke Laravel → `whatsapp_sessions.qr_code_data` ter-update (6554 bytes).

**Status live saat investigasi ini ditulis**: sesi "direct" (nomor `6281389014113`) sedang **`logged_out`,
belum terpasang** — event `logged_out` TERAKHIR di log terjadi ~19:20 WIB (sebelum fix di-deploy), auth_state
kosong. **Perlu Agung scan QR baru ATAU pakai Kode Pairing (LANGKAH 2) untuk menghubungkan ulang.**

**LANGKAH 2 — Kode Pairing (native Baileys `requestPairingCode`, BUKAN ganti backend).**
- `whatsapp-gateway`: endpoint baru `POST /sessions/:key/pair` (`{phone_number}`) →
  `SessionManager::requestPairingCode()` — wipe + mulai sesi baru dari nol (sama seperti alur refresh-QR
  pada sesi logged_out), lalu `sock.requestPairingCode(digits)`. Ditolak (500) kalau sesi sudah `connected`.
- Laravel: `WhatsappSessionService::requestPairingCode()` (pola HMAC POST sama seperti
  `SendWhatsappMessageJob`), `WhatsappGatewayIndex` dapat toggle "Pakai Kode Pairing" per sesi
  (`togglePairingMode`/`requestPairingCode`), partial Blade baru `partials/pairing-connect-panel.blade.php`
  dipakai identik untuk sesi reseller maupun sesi direct/ISP — kode besar ditampilkan begitu diterbitkan.
- **Test**: 6 test baru (`WhatsappPairingCodeTest`) — service POST ke endpoint benar + HMAC tertanda,
  gagal-gateway ditangani, alur Livewire lengkap, validasi nomor HP, akses ditolak untuk user tanpa
  permission, toggle membersihkan hasil sebelumnya.
- **Yang sudah bisa dites**: alur penuh SAMPAI kode diterbitkan (dikonfirmasi service + Livewire test +
  live terhadap gateway yang genuinely berjalan). **Yang BUTUH Agung coba manual**: memasukkan kode di HP
  sungguhan (Perangkat Tertaut → Tautkan dengan nomor telepon) — tidak ada akses device fisik di
  environment ini, sama seperti keterbatasan verifikasi "scan QR sungguhan" yang sudah tercatat sejak
  v0.4.0.

**LANGKAH 3 — evaluasi WAHA, MURNI DOKUMEN** (`docs/whatsapp-gateway-alternatif-evaluasi.md`), riset
langsung ke GitHub issue WAHA (bukan asumsi): NOWEB (engine JS WAHA) berbagi kelas masalah instabilitas
yang SAMA dengan Baileys (reverse-engineered, `statusCode 408` storms — persis pola di log kita sendiri);
GOWS (whatsmeow, Go) dilaporkan lebih stabil TAPI itu library yang BERBEDA total, bukan "WAHA vs Baileys".
**Risiko paling relevan buat Agung — kehilangan sesi massal saat redeploy — TERKONFIRMASI NYATA**: issue
GitHub WAHA [#1591](https://github.com/devlikeapro/waha/issues/1591), ditutup maintainer sebagai
**"not planned"** (bukan bug yang akan diperbaiki). **Rekomendasi: TETAP Baileys custom** dengan perbaikan
Langkah 1-2 — biaya migrasi (seluruh `App\Services\Whatsapp\*` ditulis ulang + infrastruktur tambahan)
tidak sepadan, dan risiko WAHA yang paling relevan justru LEBIH BESAR, bukan lebih kecil, dari yang sedang
diperbaiki.

Full regression suite dijalankan, Pint clean. Belum di-merge/tag.

---

## Perpanjang Multi-Bulan (Admin Only) (branch `perpanjang-daftar-pelanggan`, merged + tagged `v0.9.8`)

Kasus nyata: pelanggan instansi (mis. sekolah, dana pemerintah per-3/6 bulan) bayar SEKALIGUS untuk
beberapa bulan ke depan. Opsi ini **HANYA untuk admin** (staff dengan admin panel access) — TIDAK PERNAH
muncul di form self-service Referrer (Kamisem dkk tetap 1 periode/bulan berjalan, implisit, seperti
sebelumnya).

**Perubahan skema — `commission_ledger.referrer_id` jadi NULLABLE** (migration
`2026_09_04_130000_make_referrer_id_nullable_on_commission_ledger_table`). Diperlukan karena admin
back-office yang TIDAK tertaut Referrer manapun tetap perlu membuat baris "periode X sudah dibayar" (buat
proteksi anti-duplikat) — sebelumnya mustahil karena FK NOT NULL. FK sendiri tidak diubah (FK memang
mengizinkan NULL secara default).

**Perubahan perilaku (konsisten, disengaja) — renew() SEKARANG SELALU membuat baris `commission_ledger`
scheme=titip, bahkan untuk aktor tidak-eligible/tanpa-Referrer** (sebelumnya hanya menulis
`customer_timeline_entries`, tanpa baris titip sama sekali). Alasan: baris ini WAJIB ada supaya proteksi
anti-duplikat (per-periode) bisa bekerja untuk renewal yang direkam admin. Bentuk baris untuk kasus
tidak-eligible: `amount = NULL` (murni penanda "periode ini dibayar", bukan komisi), `gross_amount =
sell_price` paket. `deposit_status`: ada Referrer terkait (misal Teknisi) → `belum_setor` (field person
memegang cash); tidak ada Referrer → `sudah_setor` + `deposited_by` = admin (uang masuk langsung ke
perusahaan). **3 test lama disesuaikan** (dulu `assertDatabaseMissing`, sekarang mengecek bentuk baris
`amount=null` yang benar).

**`SubscriptionRenewalService::renew()` — signature diperluas**: `renew($actor, $customer,
$newPppPackageId, int $months = 1, ?Carbon $startPeriod = null)`.
- `$months > 1` ditolak keras (`\RuntimeException`, pesan "hanya untuk admin") kalau
  `! EnsureAdminPanelAccess::userHasAccess($actor)` — di-enforce DI SERVICE, bukan cuma UI.
- Validasi SEBELUM proses apa pun: cek SETIAP periode dalam rentang (`$startPeriod` s/d
  `$startPeriod + ($months-1)` bulan) lewat `ReferrerTitipService::existingForMonth()` — kalau ADA SATU
  SAJA yang bentrok, TOLAK SELURUH transaksi dengan pesan jelas menyebut nama bulan yang bentrok.
- Kalau valid: ganti paket **SEKALI** (bukan per bulan) → loop N periode →
  `ReferrerTitipService::recordTitipForPeriod()` sekali per bulan (`gross_amount` sama tiap baris —
  representasi 1 bulan, bukan dikali/dibagi; `amount` = `titip_amount` PER baris kalau eligible — N bulan
  = N × `titip_amount` total) → **SATU** `customer_timeline_entries` ringkas ("Perpanjangan N bulan
  dicatat, periode X–Y").
- Referrer self-service tetap memanggil `renew(..., months: 1, startPeriod: null)` — perilaku byte-sama
  seperti sebelumnya (implisit bulan berjalan).

**`ReferrerTitipService::recordTitipForPeriod()`** (baru) — satu baris per panggilan, dipakai dalam loop.
`record()`/`recordForRenewal()` (lama) sekarang delegasi ke method ini (kompatibel, tidak ada test lain
yang rusak).

**UI (`CustomerIndex`, modal Perpanjang)** — field baru HANYA dirender `@unless ($referrerView)`:
- **"Jumlah Bulan"**: 4 tombol preset (1/3/6/12) + input angka manual bebas.
- **"Mulai dari Periode"**: `<input type="month">`, default dihitung di `openRenew()` — `payment_period`
  titip terakhir pelanggan + 1 bulan, atau bulan berjalan kalau belum ada riwayat sama sekali (tidak
  pernah mundur ke belakang bulan berjalan).
- **Perubahan perilaku modal admin**: `openRenew()` untuk admin TIDAK LAGI mengecek/memblokir di "bulan
  berjalan" (`renewAlreadyPaidThisMonth` selalu `false` untuk admin) — modal langsung default ke periode
  belum-terbayar berikutnya. Blokir keras hanya terpicu kalau admin secara eksplisit memilih periode yang
  sudah dibayar. Jalur Referrer TIDAK berubah (`renewAlreadyPaidThisMonth` tetap dicek di awal seperti
  sebelumnya).
- OTP tetap SATU KALI verifikasi untuk seluruh transaksi multi-bulan (mekanisme OTP tidak diubah sama
  sekali — cuma dipanggil sebelum `submitRenew()` yang sekarang membawa `renewMonths`/`renewStartPeriod`).

**Test baru**: `SubscriptionRenewalServiceTest` (+3: N baris + 1 timeline, ditolak non-admin, konflik
menolak seluruh rentang), `CustomerRenewalLivewireTest` (+5: admin default ke periode berikutnya bukan
blokir, admin pilih periode yang sudah dibayar → blokir, multi-bulan 3 baris berurutan, konflik multi-
bulan menolak semua, field tidak ada di form Referrer, komisi N× untuk Referrer admin-tertaut-eligible).

Full regression suite hijau. Pint clean. Belum di-merge/tag.

---

## Revisi Fee Komisi + Anti Duplikat Pembayaran (branch `perpanjang-daftar-pelanggan`, merged + tagged `v0.9.8`)

**1. Rename "Titip Masuk" → "Fee Komisi"** — **label tampilan saja**. Route name (`web.titip-masuk.index`)
dan URL (`/titip-masuk`) SENGAJA tidak diubah (hindari break bookmark Agung); yang berubah cuma teks di
sidebar + `<h1>` halaman + pesan kosong.

**2. Sidebar grup "Komisi" (toggle-murni)** — "Rate Komisi" + "Fee Komisi" dikelompokkan jadi 1 grup
collapsible `id=komisi` — **reuse PERSIS pola toggle-murni "Profil Paket"** (v0.14.4.1: parent tanpa key
`route`, klik header cuma expand/collapse). Gate grup: `viewAny(CommissionRate)` (kedua permission selalu
`giveToAdminTier` bersamaan); tiap child tetap punya check sendiri. "Referrer" tetap link standalone (bukan
konsep komisi). +1 test `SidebarNavigationTest`.

**3. Fix filter "Semua Status Komisi"** — investigasi: data Agung **semua `status=eligible`**, jadi filter
"Eligible" menampilkan semuanya = tampak "tidak memfilter" (query-nya sebenarnya benar, terbukti lolos
`test_status_filter_narrows_the_list` sejak awal). Tetap dikeraskan:
- `render()` — kondisi `->when($x !== '' && Enum::tryFrom($x), ...)` diganti `if (Enum::tryFrom($x) !==
  null) { $query->where(...) }` — perlakuan identik & tak ambigu untuk KEDUA filter (AND, bukan OR).
- `wire:key` ditambahkan ke `search`/`statusFilter`/`depositFilter` — dua `<select>` berstruktur nyaris
  identik tanpa key rawan tertukar identitas saat Livewire morph DOM (penyebab paling mungkin gejala
  "filter status tidak jalan" di browser). +1 test AND-kombinasi.

**4. Checkbox selektif per baris** — alasan: ada kasus Titip sudah dicatat (layanan diperpanjang) TAPI
uang cash belum benar-benar diambil dari pelanggan. Admin perlu pilih transaksi SPESIFIK.
- Checkbox per baris (`wire:model.live="selected"`, hanya baris `deposit_status=belum_setor`).
- Checkbox "pilih semua di grup" per Referrer (`toggleGroupSelection($referrerId)` — toggle semua id
  `belum_setor` Referrer itu).
- Tombol lama "Tandai Sudah Setor Semua" per grup **DIGANTI** satu tombol global **"Tandai Sudah Setor
  (Terpilih)"** (`markSelectedDeposited()` — hanya `whereIn('id', $selected)` yang `belum_setor`).
  `@disabled` saat 0 terpilih. `commission_ledger.manage`. +3 test.
- Baris `deposit_status` NULL lama (dibuat sebelum migration) di-backfill ke `belum_setor` di DB dev.

**5. Cegah bayar dobel periode yang sama — BLOKIR KERAS** (bug nyata: "test-daftar" ke-Perpanjang 2x utk
September 2026).
- `SubscriptionRenewalService::renew()` — CEK PERTAMA, sebelum apa pun: kalau
  `ReferrerTitipService::existingForMonth($customer) !== null` (apapun statusnya) → `throw
  \RuntimeException("Pelanggan ini sudah tercatat bayar untuk periode {bulan} — hubungi admin kalau ada
  kebutuhan koreksi.")`. Berlaku SEMUA pemanggil (Referrer self-service + staff admin), **tidak ada
  override lewat aplikasi** (koreksi data salah = operasi DB langsung, di luar scope).
- `CustomerIndex::openRenew()` — cek di AWAL saat modal dibuka → set `$renewAlreadyPaidThisMonth`; modal
  langsung menampilkan banner merah "Periode ini sudah dibayar" + sembunyikan form paket/OTP/Perpanjang
  (cuma tombol Tutup). `sendRenewOtp`/`submitRenew` jadi no-op di state itu. +2 test (jalur Referrer +
  jalur admin) di `CustomerRenewalLivewireTest`, +2 di `SubscriptionRenewalServiceTest`.

Full regression suite hijau. Pint clean. Belum di-merge/tag.

---

## Tracking Setoran Titip + Ringkasan Total (branch `perpanjang-daftar-pelanggan`, merged + tagged `v0.9.8`)

Gap: `commission_ledger` cuma menyimpan nominal KOMISI, bukan TOTAL uang yang dipegang Referrer dari
pelanggan saat Titip. Model (dikonfirmasi Agung): Referrer pegang uang PENUH, setor semuanya ke admin,
komisi dibayar balik terpisah (BUKAN potong komisi sendiri di tempat).

**LANGKAH 1 — migration** `2026_09_04_120000_add_titip_deposit_tracking_to_commission_ledger_table`:
`gross_amount` (decimal 12,2, nullable), `deposit_status` (`belum_setor`/`sudah_setor`, nullable —
`App\Enums\TitipDepositStatus`), `deposited_at` (timestamp), `deposited_by` (FK users, `nullOnDelete`).
Semua khusus relevan `scheme=titip`, NULL untuk skema lain. `CommissionLedger` `$fillable`/casts +
relasi `depositedBy()`.

**LANGKAH 2 — isi `gross_amount` saat Perpanjang.** `SubscriptionRenewalService::renew()` → saat buat
baris `commission_ledger` scheme=titip, isi `gross_amount` dari `sell_price` `PppPackage` EFEKTIF (paket
BARU kalau ganti paket, paket saat ini kalau tidak) — snapshot, bukan harga sekarang kalau berubah
nanti. `deposit_status` default `belum_setor`. `ReferrerTitipService::recordForRenewal($ref, $cust,
?float $grossAmount)` diperluas; `record()` (jalur portal lama, tidak dipakai UI lagi) tetap
`gross_amount` NULL.

**LANGKAH 3 — ringkasan + pengelompokan di `/titip-masuk` (admin).**
- 2 kartu ringkasan (GLOBAL tenant, independen filter): "Total Komisi Harus Dibayar"
  (`sum(amount)` titip status=eligible), "Total Setoran Belum Masuk"
  (`sum(gross_amount)` titip `deposit_status=belum_setor`).
- List **dikelompokkan per Referrer** (bukan flat lagi — `WithPagination` dihapus, load semua titip
  tenant-scoped lalu group di PHP, di-sort desc by total belum setor). Header grup: nama Referrer,
  total belum setor, jumlah transaksi, tombol **"Tandai Sudah Setor Semua"** (`commission_ledger.manage`
  → bulk `deposit_status=sudah_setor` + `deposited_at=now()` + `deposited_by=auth()->id()` untuk SEMUA
  baris `belum_setor` Referrer itu). Detail per grup expand/collapse (Alpine `x-data="{ open: false }"`),
  menampilkan baris individual (pelanggan, periode, uang diterima, komisi, status, status setor + siapa/
  kapan).
- Filter baru: **status setoran** (Semua / Belum Setor / Sudah Setor).
- **Permission baru `commission_ledger.manage`** (tier-admin, `giveToAdminTier`) +
  `CommissionLedgerPolicy::markDeposit()`. **DB dev sudah di-`db:seed --class=RolesAndPermissionsSeeder`
  ulang** (insiden berulang di CLAUDE.md — migration/kode saja tidak cukup).

**LANGKAH 4 — ringkasan di Portal Referrer.** `ReferrerPortal\Dashboard`: "Total Komisi (layak dibayar)"
(`sum(amount)` scheme!=titip status=eligible) di atas Rekap Komisi; "Total Titip Terkumpul"
(`sum(gross_amount)`) + "Sisa Perlu Disetor" (`sum(gross_amount)` `deposit_status=belum_setor`) di atas
Rekap Titip. Kolom **Status Setor** (+ kolom Uang Diterima / Komisi terpisah) ditambahkan di tabel Rekap
Titip.

`ReferrerReferralResource` (`GET /api/v1/referrals`) `commissions[]` dapat `gross_amount` /
`deposit_status` / `deposit_status_label` / `deposited_at` (additive).

**Test**: `SubscriptionRenewalServiceTest` +2 (gross dari sell_price paket saat ini / paket baru),
`TitipMasukIndexLivewireTest` +5 (kartu ringkasan, pengelompokan per Referrer, "Tandai Sudah Setor Semua"
bulk-update yang benar, `.manage` wajib, filter setoran), `ReferrerPortalDashboardTest` +1 (3 angka
ringkasan). Full regression suite hijau. Pint clean. **DB dev sudah di-`migrate` + `db:seed`** — closure
(merge/tag) harus segera menyusul (pelajaran v0.14.5.1). Belum di-merge/tag.

---

## Perpanjang di Daftar Pelanggan + Akses Terbatas Referrer (branch `perpanjang-daftar-pelanggan`, merged + tagged `v0.9.8`)

Redesain dari Portal Referrer terpisah → terintegrasi ke **Daftar Pelanggan** (halaman admin
`customers.index` yang sudah ada), dengan akses terbatas untuk Referrer murni.

**LANGKAH 1 — akses terbatas Referrer murni.** Middleware baru `EnsureCustomerListAccess`
(alias `customers.list`): lolos kalau user punya akses panel admin (`EnsureAdminPanelAccess::userHasAccess`)
**ATAU** tertaut ke `Referrer` aktif (`referrers.user_id`, `is_active`). `customers.index` dipindah keluar
dari grup `admin.panel` ke grup sendiri (`['auth','customers.list','reseller.context']`) — **route
`/customers` saja**, semua route `/customers/*` lain (register, koordinat, `{customer}` detail) tetap
`admin.panel`-only. `CustomerIndex` menderive mode admin vs Referrer ULANG tiap request dari
`auth()->user()` (bukan properti persisted). Untuk Referrer murni: layout `layouts.referrer-portal` (tanpa
sidebar admin), tabel list saja (CID/Nama/Telepon/Status/Perpanjang), tanpa tombol buat/registrasi
pelanggan, tanpa link Detail. Untuk admin: halaman penuh seperti biasa + tombol Perpanjang baru.

**LANGKAH 2 — tombol "⚡ Perpanjang" + form.** Modal per baris pelanggan: paket saat ini + dropdown "Ubah
Paket (Opsional)" (kosong = tidak ganti, TANPA field diskon). Tombol "Kirim Kode Verifikasi" →
`ReferrerActionOtpService` (reuse **persis** dari v0.9.6, scope `renewal:{customerId}`, kirim ke WhatsApp
acting Referrer) → input OTP + tombol "Verifikasi" → tombol "Perpanjang" disabled sampai OTP terverifikasi.
`App\Services\Commission\SubscriptionRenewalService::renew($actor, $customer, ?$newPackageId)`:
- Ganti paket = update `customers.ppp_package_id` **SAJA** (validasi paket milik tenant + `is_active`).
  **NOL panggilan NAS/RouterOS/FreeRADIUS/MixRadius** — dijamin struktural (service tidak inject gateway
  apa pun; ada test reflection). `subscriptions`/`SubscriptionService`/`GenerateDueInvoices` tidak
  disentuh.
- Komisi: acting Referrer tipe **Sales/Freelance** → baris `commission_ledger` scheme=titip
  status=eligible, nominal dari `CommissionRate.titip_amount` paket customer **SAAT INI** (setelah ganti
  paket), `payment_period` bulan berjalan — lewat `ReferrerTitipService::recordForRenewal()`.
  **Teknisi/Admin** atau tidak tertaut Referrer → tidak ada komisi.
- Selalu tulis `customer_timeline_entries` `event_type=subscription_renewed` (aktor, dari/ke paket,
  komisi tercipta atau tidak).
- Pesan sukses beda: "Perpanjangan … dicatat, komisi Titip Rp X berhasil ditambahkan." vs "Perpanjangan …
  dicatat."
- **Admin tanpa Referrer terikat**: tombol Perpanjang tetap muncul; modal tidak menampilkan OTP (nomor HP
  Referral tidak ada), perpanjangan dicatat atas otoritas panel admin, tanpa komisi. Keputusan desain
  eksplisit — `ReferrerActionOtpService` di-reuse "persis" (Referrer-bound), jadi jalur OTP hanya berlaku
  saat acting user memang tertaut Referrer aktif.

**LANGKAH 3 — Portal Referrer disederhanakan.** `ReferrerPortal\Dashboard` + view-nya: **HAPUS** section
"Daftar Pelanggan" + seluruh alur "Catat Titip" (semua method/properti titip). **Sisakan**: Profil Saya,
Rekap Komisi (`scheme != titip`), Rekap Titip (`scheme = titip`). Komponen tidak lagi membuat baris
`commission_ledger` apa pun. Nav kecil (Beranda / Daftar Pelanggan) ditambahkan di header
`layouts.referrer-portal` karena Referrer tidak punya sidebar.

**Tidak ada endpoint REST baru** — akun Portal Referrer tidak punya Sanctum token (sama seperti v0.9.6);
business logic ada di `SubscriptionRenewalService` (callable dari mana pun nanti). `docs/API.md` diberi
catatan.

**Test**: `CustomerListReferrerAccessTest` (6), `CustomerRenewalLivewireTest` (8),
`SubscriptionRenewalServiceTest` (5), `ReferrerPortalDashboardTest` (4). `ReferrerTitipPortalTest.php`
(v0.9.6, menguji alur titip di portal Dashboard yang kini dihapus) **dihapus** — cakupannya pindah ke test
di atas. Full regression suite hijau. Pint clean.


---

## v0.9.7 — Login Terpadu (Admin + Referrer, 1 pintu di `/login`) (branch `login-terpadu`, merged + tagged `v0.9.7`)

Gabung 2 halaman login terpisah (`/login` Fortify email, `/referrer/login` custom HP) jadi **SATU pintu
di `/login`** — field pertama **"Email atau Nomor HP"** (bukan 2 field terpisah).

- `config/fortify.php` `'username' => 'login'` (dulu `email`), `'home' => '/'` (dulu `/dashboard`).
- `Fortify::authenticateUsing()` — deteksi email vs HP saat submit; email → jalur staff (`users`), HP →
  jalur Referrer (reuse `App\Support\LoginIdentifierResolver`, dipakai bareng `ReferrerLoginController`
  jalur compat). Verifikasi password di pemanggil, bukan resolver.
- Pesan gagal **identik** kedua jalur: `lang/id/auth.php` + `lang/en/auth.php` (baru) `failed` →
  "Email/nomor HP atau password salah." — tidak bocorkan identitas terdaftar / jalur mana.
- `App\Http\Responses\LoginResponse` (bind di `FortifyServiceProvider::register()`) → `redirect()->
  intended('/')`, biarkan route `/` yang branch (satu sumber kebenaran, `EnsureAdminPanelAccess::
  userHasAccess()`). Tidak hardcode redirect.
- Rate limit: `config('fortify.limiters.login')` diset → route middleware `throttle:login` (HTTP 429,
  5/menit per identifier+IP) untuk kedua jalur. `/referrer/login` POST compat tetap `throttle:6,1`.
- `/referrer/login` GET → 302 ke `/login`; POST tetap berfungsi (kompat link/bookmark lama).
  `ReferrerLoginController::logout()` redirect ke `route('login')`.
- Test: `UnifiedLoginTest` (13) + `ReferrerPortalLoginTest` disesuaikan. Diverifikasi live (staff email →
  `/dashboard`, Kamisem HP → `/referrer-portal`, wrong pw/unknown email → pesan generik sama).
- Merge v0.9.6: link **"Lupa password?"** (dibangun di v0.9.6, `/referrer/forgot-password`) dipindah ke
  form login terpadu `/login` (dulu cuma di halaman `/referrer/login` yang sekarang redirect).

---

## Portal Referrer diperluas + CPE offline-palsu + link "Ganti Modem" (bagian dari tag `v0.9.6`)

**BAGIAN A — Portal Referrer: daftar SEMUA pelanggan (keputusan Agung).** "Pelanggan yang Saya
Referensikan" → **"Daftar Pelanggan"** (semua, tenant-scoped) — titip cash bisa dikumpulkan siapa saja,
tidak harus Referrer resmi.
- `ReferrerTitipService::availabilityFor(Customer)` — syarat "direferensikan Referrer ini" **DIHAPUS**;
  sisa: `ppp_package_id` + `CommissionRate` aktif dengan `titip_amount`. `existingForMonth(Customer)` cek
  per-pelanggan (siapa pun), bukan per-acting-referrer.
- `Dashboard` Livewire: query `Customer::query()` (bukan `$referrer->referrals()`) + paginasi + search
  (nama/CID/HP). Kolom: Nama, **CID** (`customers.cid`, sudah ada), Alamat, Paket, **Referensi**
  (Referrer resmi — konteks, bukan filter).
- **Rekap dipecah 2 tabel**: "Rekap Komisi" (`scheme != titip`) dan "Rekap Titip" (`scheme = titip`).
- Komisi Titip tetap diatribusi ke Referrer yang **MENCATAT** (acting), bukan Referrer resmi.

**BAGIAN B — CPE "offline palsu".** Root cause: `CpeDeviceStatusSyncService` ambang online cuma 5 menit +
probe gagal langsung = Offline → ONT dengan `PeriodicInformInterval` panjang (1-12 jam) + `connection_request`
gagal salah dicap Offline tiap siklus. "Ganti Modem" (re-input SN sama) set Online tanpa cek kesegaran →
itu yang "memperbaiki".
- Fix: ambang online → `config('services.cpe.online_threshold_minutes')` default **180 (3 jam)**; probe
  gagal HANYA set Offline kalau Inform terakhir > `offline_hard_cutoff_minutes` default **1440 (24 jam)**
  atau tidak pernah ada — di antara: status TIDAK diubah.
- Fix scheduler drift: `->runInBackground()->withoutOverlapping()` pada `SyncCpeDeviceStatus`/
  `SyncCpeSignalHistory`/`SyncContainerStats` — entrypoint `while true; schedule:run; sleep 60` diblokir
  command foreground lama → `cpe:sync-device-status` jalan ~tiap jam bukan 15 menit, `cpe:reconcile`
  ~tiap 20 menit bukan 5.
- **Diverifikasi live**: sync ulang → Offline `26 → 13` (13 device pulih dari false-offline).

**BAGIAN C — link "Ganti Modem".** `customer-show.blade.php` link dari `route('web.cpe-devices.index')`
(daftar umum) → `route('web.cpe-devices.show', $cpeDevice)` (detail device yang ter-bind).

**BAGIAN D — ROADMAP v0.23.0 OMCI** dikoreksi: hapus SmartOLT-sebagai-pendekatan; tegaskan integrasi
LANGSUNG ke OLT (API/CLI native vendor), 3 jalur provisioning ke depan (TR-069/OMCI/DHCP Option 43).

Test: `ReferrerTitipPortalTest` (13, disesuaikan+baru), `CpeDeviceStatusSyncServiceTest` (+2 baru),
`CustomerShowAddDeviceTest` (+1 baru).

---

## v0.9.6 — Fitur Titip (Self-Service + OTP WhatsApp) (branch `v0.9.6-fitur-titip`, belum di-merge/tag)

**Referrer mencatat sendiri pembayaran cash "titip" dari pelanggan yang ia referensikan → dapat komisi
Titip.** Desain final dikonfirmasi Agung: langsung `Eligible` setelah OTP (bukan approval admin), nominal
dikunci ke `CommissionRate.titip_amount`, CREATE-ONLY, tidak ada otomasi NAS/RADIUS/MixRadius (perpanjangan
tetap manual admin).

**Langkah 1 — perbaikan fondasi:**
- `App\Enums\CommissionScheme::Titip` ditambahkan. BEDA sifat dari `Recurring`/`LimitedCount`: bukan skema
  *atribusi* pelanggan (tidak dipilih admin saat registrasi), murni dari Portal Referrer.
  `CommissionRate::amountForScheme('titip')` + `CommissionRate::titipAmount()` di-wire; `schemeOptions()`
  **tetap tidak** menawarkan Titip (itu form registrasi/edit pelanggan).
- `CommissionLedgerMaturityService::matureForPaidInvoice()` mengecualikan baris `scheme=titip` dari lookup
  "template" — baris Titip tidak pernah jadi template, tidak pernah di-append per invoice lunas.
- `ReferrerReferralResource` (`GET /api/v1/referrals`): field tunggal `commission_status`/`commission_amount`
  **dihapus** (breaking), diganti `commissions[]` (SEMUA baris) + `commission_total_earned`. `->first()`
  sudah salah sejak v0.9.5.
- Migration `2026_09_02_140000_add_payment_period_to_commission_ledger_table.php`: `commission_ledger.
  payment_period` (date, nullable — tanggal 1 bulan pembayaran) + indeks `(referrer_id, customer_id,
  payment_period)`. Alasan: baris Titip `invoice_id` NULL, indeks unik parsial v0.9.5 tidak melindunginya
  dari duplikat; `payment_period` memberi dimensi "bulan apa" untuk guard duplikat app-layer.

**Langkah 2 — OTP WhatsApp untuk Referrer:**
- `App\Enums\WhatsappEventType::ReferrerActionOtp` (`referrer_action_otp`) — **event type ke-5**, explicit
  permission Agung. Penerima = **Referrer** (`referrers.phone`), bukan pelanggan.
- `WhatsappGatewayService::buildAndQueueForReferrer()` — jalur terpisah dari `buildAndQueue()` (yang wajib
  `Customer`): template di-resolve di level ISP (reseller_id null), pesan selalu diantre lewat sesi
  "direct". Variabel: `{referrer_name}`, `{otp_code}`, `{otp_minutes}`, `{customer_name}`, `{company_name}`.
  Default template di-seed `WhatsappMessageTemplateSeeder`.
- `App\Services\Commission\ReferrerActionOtpService` — kode 6-digit, cache 5 menit (plaintext, Redis
  internal, sama posture `ScriptDownloadTokenService`), maks 5 salah → kode dihapus, single-use.
  `RateLimiter` kirim ulang 3×/10 menit per `(referrer, scope)`. `$scope` menyertakan `customer_id`
  spesifik. `ReferrerOtpException` (pesan user-facing Indonesia).

**Langkah 3 — form Titip di Portal Referrer:**
- `App\Livewire\ReferrerPortal\Dashboard` diperluas: tombol "Catat Titip" hanya untuk pelanggan yang
  punya `ppp_package_id` + `CommissionRate` aktif dengan `titip_amount` (via
  `App\Services\Commission\ReferrerTitipService::availabilityFor()`). Alur modal: konfirmasi detail
  (nama/alamat/paket/nominal) → `sendTitipOtp()` → input kode → `submitTitip()` (verifikasi OTP → `record()`).
  Guard duplikat bulan berjalan = checkbox konfirmasi (bukan hard block). Rekap Komisi diisi (SEMUA baris
  `commission_ledger` milik referrer). Tidak ada aksi edit/hapus (CREATE-ONLY).
- `ReferrerTitipService::record()` → `commission_ledger` baris baru `scheme=titip status=eligible`,
  `amount` dari rate, `payment_period` = tanggal 1 bulan berjalan, `invoice_id` NULL. Tenant-eksplisit.
- **Belum ada padanan REST** — akun portal referrer tidak punya Sanctum token; menambah penerbitan token
  untuk akun referrer = keputusan tersendiri. Business logic ada di service layer, bisa dipanggil dari mana
  pun nanti.

**Langkah 4 — dashboard admin "Titip Masuk":**
- `App\Livewire\Commission\TitipMasukIndex` (`/titip-masuk`) — daftar read-only semua `commission_ledger`
  `scheme=titip`, filter status + cari nama pelanggan/referrer, paginasi. **Murni daftar kerja
  operasional** (admin perpanjang layanan manual di MixRadius) — TIDAK ada tombol approve/reject.
- Permission baru `commission_ledger.view` (`seedCommissionLedgerPermissions()`, tier-admin-only) +
  `CommissionLedgerPolicy` (auto-discovered). Benih untuk UI admin komisi v0.9.7.
- Link sidebar di cluster "Billing & Finance" setelah "Rate Komisi". Diverifikasi HTTP nyata (login
  superadmin → `/titip-masuk` 200, link ada di `/dashboard`).

**Test:** `ReferrerTitipPortalTest` (9), `CommissionSchemeTitipTest` (5), `TitipMasukIndexLivewireTest` (6).
`RegistrationApiTest` disesuaikan ke bentuk `commissions[]`.

**Lupa Password Portal Referrer (digabung ke sprint ini — reuse infra OTP Langkah 2):**
- `App\Livewire\Auth\ReferrerForgotPassword` (`GET /referrer/forgot-password`, `guest` middleware, link
  "Lupa password?" di `/referrer/login`) — multi-tahap: Nomor HP → OTP WhatsApp → password baru (2×,
  `Password::defaults()` + `confirmed`). Reuse `ReferrerActionOtpService` dengan scope
  `"password_reset:{referrerId}"` — **beda cache key** dari scope `"titip:{customerId}"`, jadi kode reset
  password ↔ kode Titip terisolasi penuh (ditest 2 arah).
- **Anti-enumerasi**: nomor HP tidak terdaftar / Referrer non-aktif → pesan generik yang SAMA ("Kalau nomor
  ini terdaftar, kode ... telah dikirim"), selalu maju ke tahap OTP, tidak ada WA log, tidak ada error
  spesifik. Referrer id yang cocok disimpan di **session** (server-side), bukan properti Livewire.
- Rate limit kirim ulang = 3×/10 menit (sama `ReferrerActionOtpService`, sama fitur Titip).
- Password baru → `User::forceFill(['password' => Hash::make()])->save()`. Session verifikasi kedaluwarsa
  10 menit setelah OTP benar.
- **Belum ada padanan REST** (login portal Referrer sendiri belum ada REST).
- Layout baru `layouts/referrer-guest.blade.php` (halaman guest portal Referrer, sebelumnya login pakai
  blade standalone).

**Reset password Kamisem (id=4)** dilakukan manual via tinker (belum ada aksi admin regenerate password
untuk Referrer yang sudah punya akun — hanya ada saat create / `generateLoginAccount` untuk yang
`user_id` null). Fitur "Lupa Password" di atas menutup kebutuhan ini ke depan untuk sisi Referrer.

**Test:** `ReferrerForgotPasswordTest` (6) — reset+login berhasil, nomor tak terdaftar tidak bocor,
isolasi scope password_reset↔titip, kode salah ditolak, rate limit.

**Amendment (setelah investigasi OTP gagal kirim, 2026-09-02):**
- `whatsapp_message_logs` id=2 (OTP ke Kamisem) `failed` karena sesi WhatsApp **"direct" belum connected**
  (`HTTP 502: session "direct" is not connected (status=qr_pending)`) — BUKAN bug kode. Sesi "direct"
  wajib di-scan QR dulu sebelum alur OTP Referrer jalan.
- Bug kecil ditemukan & diperbaiki: template default `referrer_action_otp` awal meng-hardcode frasa
  Titip + `*{customer_name}*`, jadi pesan Lupa Password (yang `$relatedCustomer`-nya null) berbunyi
  "...pelanggan **. Berlaku...". Diganti pakai variabel baru **`{action_label}`** —
  `ReferrerActionOtpService::issue()` sekarang wajib param `$actionLabel` (Titip: "mencatat titip
  pembayaran untuk {nama}"; Lupa Password: "reset password akun Portal Referrer"). `WhatsappMessageTemplateSeeder`
  + 15 baris template di DB dev sudah di-update.
- Merge `main` ke branch ini (hotfix `WhatsappMessageLog::scopeKnownEventType()` + lainnya) — bersih,
  tanpa konflik.

**Amendment kedua (investigasi timeout kirim WhatsApp, 2026-09-02 → dikoreksi 2026-09-03):**
- Gejala: OTP `failed` dengan `cURL error 28: timed out`, `sock.sendMessage()` hang 60s.
- **Diagnosis 2026-09-02 (KELIRU): "nomor di-restrict WhatsApp".** SALAH.
- **Akar masalah SEBENARNYA (2026-09-03): FORMAT NOMOR.** Bug laten sejak v0.4.0:
  `whatsapp-gateway/src/sessionManager.js` `toJid()` cuma strip non-digit — nomor lokal `087884374939`
  jadi `087884374939@s.whatsapp.net` (JID tidak sah) → Baileys hang resolve → timeout. Dibuktikan:
  `onWhatsApp("6287884374939")` → `exists:true` 380ms; kirim ke `6287884374939@s.whatsapp.net` **SUKSES
  ~0.3s**; full jalur Laravel `SendWhatsappMessageJob::handle()` → `status=sent`.
- **Fix format** (2 tempat): `toJid()` normalisasi Indonesia (`0xxx`→`62xxx` dst); `App\Support\
  WhatsappPhone::normalize()` dipakai `WhatsappGatewayService` saat isi `whatsapp_message_logs.
  phone_number`. `WhatsappPhoneTest` unit.
- **Fix robustness tetap dipertahankan** (hardening yang benar, bukan akar masalah): `sendMessage`
  fast-fail 20s + cek `sock.user.id`; reconnect exponential backoff; `DisconnectReason.badSession`
  di-handle; `markOnlineOnConnect:false`; `SendWhatsappMessageJob` timeout 30→35s.
- OTP ke Kamisem **sekarang benar-benar terkirim** — tidak ada aksi manual yang diperlukan lagi.

---

## v0.9.5 — Commission Ledger Auto-Maturity, APPEND per invoice (branch `v0.9.5-commission-auto-maturity`, redesain 2026-09-02, belum di-merge/tag)

**Redesain (dikonfirmasi Agung): komisi diperoleh PER INVOICE LUNAS, bukan sekali flip.**

`App\Services\InvoiceService::markPaid()` (satu-satunya jalur sah "invoice lunas" — PATCH manual v0.3.4 +
webhook Xendit v0.3.5) memanggil `App\Services\CommissionLedgerMaturityService::matureForPaidInvoice($invoice)`.
Setiap invoice pelanggan yang lunas:

- **Skema `recurring`**: satu baris `commission_ledger` **Eligible** per invoice lunas, tanpa batas —
  komisi bulanan berlanjut selama pelanggan bayar.
- **Skema `limited_count`**: sama (satu baris per invoice lunas), tapi **di-cap ke
  `CommissionRate::limited_count_times`**. Setelah N baris komisi diperoleh (Eligible/Approved/Paid),
  invoice lunas berikutnya **tidak lagi** menghasilkan baris.
- **Skip pembayaran** (invoice tidak pernah lunas): `markPaid()` tidak dipanggil → tidak ada baris
  komisi. **"Gugur, bukan tertunda" tercapai natural — nol logic tambahan.**

**Baris "template" v0.9.4** (dibuat saat registrasi / saat admin men-set referrer — Pending,
`invoice_id` NULL): invoice **pertama** yang lunas mematangkan baris INI di tempat (Eligible +
`invoice_id`, `amount` di-refresh dari rate **saat ini**, bukan nilai template lama). Invoice berikutnya
baru genuinely membuat baris baru (append). Template **tanpa scheme** (referrer diisi tanpa memilih skema)
tidak pernah menghasilkan komisi sampai admin melengkapi skema-nya.

**Migration** `2026_09_02_120000_add_invoice_id_to_commission_ledger_table.php`:
- `commission_ledger.invoice_id` (nullable FK → `invoices`, `nullOnDelete` — hapus invoice tidak
  menghapus jejak komisi yang sudah diperoleh referrer).
- **Indeks unik parsial** `WHERE invoice_id IS NOT NULL` — satu invoice = maksimal satu baris komisi
  (penjaga idempotensi lapis DB; banyak baris template `invoice_id` NULL tetap boleh berdampingan).

**Idempoten berlapis**: (1) unik parsial DB, (2) cek `where('invoice_id', $invoice->id)->exists()` di
service, (3) `InvoiceService::transition()` sudah menjamin `markPaid()` menang sekali (`Paid→Paid`
ditolak state machine).

**`subscriptions` / `SubscriptionService` / `GenerateDueInvoices` TIDAK disentuh** — service ini murni
membaca `$invoice->customer_id` + `$customer->ppp_package_id` (v0.9.4, independen dari billing) +
`CommissionRate`. Tenant-eksplisit, tidak bergantung `Auth` (jalur webhook Xendit).

**Test**: `CommissionMaturityTest` (10 kasus — matang template di tempat, amount dari rate saat ini bukan
template lama, recurring append per invoice, limited_count berhenti di cap, template tanpa scheme tak
pernah generate, skip = tak ada baris, idempotensi 1 invoice = 1 baris, no-referral = no-op, pelanggan
lain / tenant lain tak terpengaruh). **Full regression suite** (lihat commit). Pint clean. Belum
di-merge/tag.

**DB dev**: migration BELUM dijalankan di DB dev (0 invoice, 1 `commission_ledger`, 1 `commission_rate`).
Kalau branch dibatalkan: `migrate:rollback --step=1`.

## v0.9.4 — Skema Komisi per Pelanggan (branch `v0.9.4-skema-komisi-per-pelanggan`, implementasi selesai 2026-09-01, belum di-merge/tag)

**Catatan status**: branch dari `develop` (`291a8ca`), **bukan `main`** — karena butuh pemindahan
Referrer/Rate Komisi (`74cb16a`) yang masih di `develop` saja. **DB dev sudah di-`migrate`** (2 kolom baru)
untuk verifikasi HTTP; kalau branch dibatalkan: `migrate:rollback --step=2`. Belum di-merge/tag.

**KONSTRAIN yang dipegang ketat**: **`subscriptions`, `SubscriptionService`, `GenerateDueInvoices` TIDAK
disentuh sama sekali.** Billing pelanggan masih manual/MixRadius — BOSS App belum jadi sumber tagihan.
`customers.ppp_package_id` yang dibangun di sini **HANYA** untuk menautkan komisi, sepenuhnya independen
dari `subscriptions`.

### Langkah 0 (investigasi) — temuan kunci

- `customers.package` (varchar, v0.3.0) = **field write-only mati**: ditulis form registrasi, **NOL
  pembacaan** di mana pun (detail pelanggan, list, invoice, `{package_name}` WA = `subscription->name`
  bukan ini, export, dashboard — semua nol). 551 customers, **semua `package = NULL`**, 0 `referred_by_
  referrer_id`. Blast radius ganti→FK: ~5 file, semua jalur registrasi.
- `subscriptions` = modul lengkap (v0.3.4) tapi **tidak punya `ppp_package_id`**, 0 baris, registrasi
  tidak pernah bikin subscription. Sengaja tidak disentuh.

### Langkah 1 — migration & model

- `2026_09_01_220000` — `customers.ppp_package_id` (FK→`ppp_packages`, nullable, `nullOnDelete`).
  `customers.package` **TIDAK di-drop** (nol data, minim risiko), cuma berhenti dipakai.
- `2026_09_01_220100` — `commission_ledger.scheme` (varchar nullable, `App\Enums\CommissionScheme`:
  `recurring` / `limited_count`). `amount` (ada sejak v0.3.0) baru mulai benar-benar diisi di sini.
- `App\Enums\CommissionScheme` (baru). `Customer::pppPackage()` BelongsTo + `ppp_package_id` fillable.
  `CommissionLedger`: `scheme` fillable + cast. `CommissionRate::schemeOptions()` (opsi tersedia — hanya
  amount non-null, **Titip tidak termasuk**) + `amountForScheme()`.

### Langkah 2 — form registrasi

- `RegisterCustomer` (Livewire): input teks "Paket" → **dropdown `PppPackage` aktif** (`is_active=true`),
  disimpan ke `customers.ppp_package_id`.
- Dropdown **"Skema Komisi" reaktif** (`wire:model.live` di paket + referrer) — muncul HANYA kalau:
  referrer dipilih **DAN** paket dipilih **DAN** `CommissionRate` paket itu aktif dengan ≥1 dari
  `recurring_amount`/`limited_count_amount`. Opsi: "Per Bulan" (jika recurring) dan/atau "{N} Kali" (jika
  limited, N = `limited_count_times`). **"Titip" tidak pernah ditampilkan** (di luar scope).
- `RegistrationService::register(array, ?Referrer, ?string $scheme)` — param `$scheme` baru. Pembuatan
  `CommissionLedger` di-ekstrak ke **`App\Services\CommissionAttributionService::createPendingLedger()`**
  (dipakai bareng edit pelanggan). Kalau `$scheme` diisi & rate punya amount-nya → `scheme` + `amount`
  terisi; kalau `$scheme` null (admin skip) → **`scheme = NULL, amount = NULL`, persis perilaku lama**
  (backward compatible, tidak maksa). Jaring pengaman: `$scheme` diisi tapi rate tidak punya amount untuk
  skema itu → tetap `scheme/amount` NULL, tidak error, tidak menebak.
- API `POST /registrations`: rule `package` diganti `ppp_package_id` (nullable, exists tenant-scoped) +
  `scheme` (nullable, `in:recurring,limited_count`). `RegistrationController` meneruskan `$scheme` terpisah.

### Langkah 3 — edit pelanggan existing

- Panel baru **"Paket & Referral"** di `CustomerShow` (pola sama `editingProfile`/`updateProfile`):
  `startEditingCommission()` / `updateCommissionAttribution()` — field Paket (dropdown), Referrer
  (dropdown, default "Tidak ada referral"), Skema Komisi (reaktif, sama seperti Langkah 2).
- **Aturan atribusi**:
  - `referred_by_referrer_id` **null → terisi**: field Referrer editable → buat 1 `CommissionLedger`
    Pending baru (logic sama dg registrasi, scheme+amount kalau skema dipilih).
  - **Referrer SUDAH terisi → opsi (c) diterapkan: field Referrer TERKUNCI** (lihat amendment di bawah).
    Hanya field Paket yang bisa diubah untuk pelanggan yang sudah punya referrer; `commission_ledger`
    tidak pernah dibuat/diubah/di-void dari panel ini.

### Amendment — opsi (c) "lock field Referrer" diterapkan + nominal Rupiah di label skema (2026-09-01)

**1. Label dropdown "Skema Komisi" menyertakan nominal Rupiah.** `CommissionRate::schemeOptions()` (SATU
sumber kebenaran — dipakai form registrasi & panel edit, nol duplikat format currency) sekarang
menghasilkan label `"Per Bulan - Rp 3.000"` / `"2 Kali - Rp 33.000"` (ribuan pakai titik, tanpa desimal,
lewat helper privat `formatRupiah()` = `number_format(..., 0, ',', '.')`). Diverifikasi terhadap rate
nyata paket `HomeFixed-10Mbps` (#6): recurring 3000, limited 33000×2.

**2. Skenario terbuka "ganti referrer existing" → diputuskan pakai opsi (c): field Referrer terkunci
setelah terisi.** Di `CustomerShow`:
- `referrerLocked()` = `customer.referred_by_referrer_id !== null`. Kalau terkunci, blade merender
  Referrer sebagai input **disabled** (nama referrer + catatan "Referrer terkunci setelah diisi — tidak
  bisa diganti/dihapus dari sini"), bukan `<select>`.
- `updateCommissionAttribution()` **mengabaikan total** `editReferrerId` dari client kalau terkunci
  (`$newReferrerId = $hadReferrer ? nilai_lama : $this->editReferrerId`) + tidak memvalidasi/memakainya
  — defense in depth terhadap wire request yang dibuat-buat. Field Skema Komisi juga otomatis tidak
  muncul saat terkunci (tidak ada ledger baru yang akan dibuat).
- Alasan: mengganti/menghapus referrer yang sudah ada mengubah jejak atribusi/komisi — bukan aksi inline
  biasa. Koreksi (kalau perlu) = jalur admin tersendiri, belum dibangun. Sejalan dg prinsip "append-only,
  koreksi lewat entri baru" (CLAUDE.md v0.9.2 portal referrer).
- **Kalau Agung sebenarnya mau opsi (a) atau (b)** — perubahannya kecil & terisolasi di `CustomerShow` +
  blade + 2 test; tinggal bilang.

Test terkait diupdate: `test_an_existing_referrer_is_locked_and_cannot_be_changed`,
`test_a_locked_referrer_cannot_be_cleared_but_the_package_can_still_change`,
`test_scheme_labels_include_the_rupiah_amount_from_the_rate` (+ asersi label lama disesuaikan ke format
Rupiah).

### Test

- `RegistrationServiceTest` — split jadi test terpisah: perilaku LAMA (referrer, tanpa skema → amount
  NULL) **dipertahankan**, + BARU (recurring / limited_count → amount dari rate) + jaring pengaman.
- `RegistrationApiTest` — +3 (ppp_package+scheme isi amount, scheme invalid ditolak, paket lintas-tenant
  ditolak); perilaku lama (amount/scheme NULL) diperketat asersinya.
- `RegisterCustomerLivewireTest` — +4 (dropdown skema hanya opsi tersedia, field hidden tanpa referrer,
  registrasi dg skema isi amount, tanpa skema tetap null).
- `CustomerShowCommissionTest` (file baru, 4) — null→set bikin ledger, +scheme isi amount, ganti referrer
  existing TIDAK bikin ledger, hapus referrer TIDAK bikin ledger.
- **29 test terarah hijau.** Full regression suite: (lihat commit).

### Verifikasi HTTP nyata (`https://boss.bajastu.id`, `super_admin`)

- `/customers/register`: dropdown "Paket" berisi `HomeFixed-10Mbps` (`wire:model.live="ppp_package_id"`),
  input teks lama hilang; "Tidak ada referral" default; "Skema Komisi" **tidak muncul** sebelum
  referrer+paket dipilih. Setelah paket+referrer di-set (via Livewire nyata) → field muncul dengan opsi
  **"Per Bulan"** + **"2 Kali"** (dari rate paket #6: recurring 3000, limited 33000×2), **tanpa opsi
  Titip**.
- `/customers/434`: panel "Paket & Referral" + tombol "Edit paket & referral" ter-render.

## Restrukturisasi Sidebar (branch `restrukturisasi-sidebar` + v0.9.3, digabung ke `develop`/`main` 2026-09-01)

**Catatan status**: branch `restrukturisasi-sidebar` dari `main` (`1a07b2e`). Murni UI — nol perubahan
backend/route kecuali **menghapus 1 link menu**. **Digabung**: `v0.9.3-commission-rate-settings` +
`restrukturisasi-sidebar` di-merge (`--no-ff`) ke `develop` lalu `main` (`d56be0b`), konflik
`sidebar.blade.php` (baris `active` cluster Operasional) + `CHANGELOG.md` diselesaikan manual
mempertahankan kedua sisi. Full suite 1382 hijau pasca-merge.

**Perubahan lanjutan pasca-merge (commit `74cb16a` di `develop`, BELUM di `main`, menunggu verifikasi
Agung)**: link **"Referrer"** + **"Rate Komisi"** dipindah dari cluster **"Operasional"** ke **"Billing &
Finance"** (di bawah grup "Profil Paket") — keduanya konsep komisi/keuangan. `active` kedua cluster
diupdate. **Cluster "Operasional" sekarang tinggal 1 item ("Reseller")** — SENGAJA dibiarkan 1-item;
keputusan membubarkan cluster / memindah "Reseller" ke tempat lain **menunggu konfirmasi Agung**, tidak
diputuskan sepihak. `SidebarNavigationTest` +2 test (15/15 hijau). Diverifikasi HTTP nyata: Billing &
Finance kini berisi Tax Components / Reseller Tax Policy / Subscriptions / Invoices / Payment
Reconciliation / Profil Paket (+5 child) / Referrer / Rate Komisi — semua 1 section; Operasional cuma
Reseller.

### Investigasi komponen sidebar (Langkah 2) — dijawab sebelum ubah perilaku

- **Q1 — NAS / Perangkat CPE / Profil Paket saat ini semua berperilaku IDENTIK.** Parent row grup
  `children` (v0.8.1) dipecah jadi 2 target klik terpisah: (a) label teks = `<a href="{{ route($link['route']) }}">`
  sungguhan → klik = navigasi ke halaman itu (NAS→`/nas`, CPE→`/cpe-devices`, Profil Paket→`/bandwidth-profiles`);
  (b) tombol chevron kecil = `x-on:click="subOpen = !subOpen"` → cuma toggle child, tanpa navigasi.
  Jadi BUKAN "klik = navigasi DAN toggle sekaligus" — label & chevron target berbeda, tidak overlap.
  Tidak ada satu pun yang toggle-murni; ketiganya link ke halaman lewat label-nya.
- **Q2 — komponen sidebar SEKARANG TIDAK punya kemampuan bikin parent toggle-murni.** Cabang
  `@if (! empty($link['children']))` selalu render label parent sebagai `<a href="{{ route($link['route']) }}">`
  — selalu butuh & pakai key `route`. Tidak ada jalur kode untuk parent `children` tanpa route.
  Kemampuan ini **genuinely perlu ditambah** — dan ditambah di sini, mendukung 2 tipe parent supaya
  section lain tidak ikut berubah.

### Perubahan

1. **Link "Package Pricing" (`reseller_package_pricing`) dihapus dari sidebar** (section Operasional) +
   referensi `web.reseller-package-pricing.*` dari `active` cluster itu. **Route/controller/model/service/
   policy/test-nya TIDAK disentuh** (di luar scope, resiko ke fitur reseller lain). Dicek dengan grep:
   `sidebar.blade.php` adalah **satu-satunya** file UI yang mereferensikan route ini — tidak ada tombol/
   redirect/widget lain yang mengarah ke sana.
2. **Komponen sidebar menambah tipe parent "toggle-murni"**: sebuah link `children` **tanpa** key `route`
   (flag `toggle_only`) di-render sebagai satu `<button>` (label + chevron jadi satu, klik = expand/collapse,
   nol navigasi). Tipe lama "link-and-toggle" (punya `route`) tetap dipakai NAS/Perangkat CPE, tidak berubah
   sama sekali.
3. **Grup "Profil Paket" pindah** dari cluster "Network" → "Billing & Finance" (harga jual/modal paket =
   konsep billing). `active` kedua cluster diupdate. Nama grup tetap "Profil Paket".
4. **"Profil Paket" jadi toggle-murni** (`toggle_only => true`, key `route` dihapus). "Bandwidth Profile"
   (dulu jadi link parent) kini jadi **child pertama** (5 child: Bandwidth Profile, IP Pool Pelanggan,
   Grup Profil, Profil Hotspot, Profil PPP). Gate grup tetap `viewAny(BandwidthProfile)` (5 permission
   selalu diberikan bersamaan via `giveToAdminTier`); tiap child tetap punya `can()` sendiri.
5. **Semua grup collapsible DEFAULT TERTUTUP** saat halaman pertama dibuka — `x-data` diubah dari
   `localStorage.getItem(...) !== 'false'` (default terbuka) jadi
   `{{ $active ? 'true' : 'false' }} || localStorage.getItem(...) === 'true'` (default tertutup).
   Pengecualian: grup yang route aktifnya ada di dalamnya di-auto-buka (`$cluster['active']` yang sejak
   dulu dihitung tapi tidak pernah dipakai, kini dipakai; `$subActive` dihitung baru untuk sub-grup dari
   route parent + semua child). Pilihan manual user (`localStorage === 'true'`) tetap dihormati untuk grup
   yang tidak sedang aktif. **Trade-off**: grup yang sedang aktif selalu menang atas localStorage — user
   tidak bisa mem-persist "tutup" untuk cluster halaman yang sedang dibuka (dianggap wajar — user butuh
   konteks posisi).

### Test

`SidebarNavigationTest` — 3 test lama diupdate (Profil Paket kini di `/invoices`-context, parent =
toggle-murni, Bandwidth Profile jadi child), 5 test baru:
`test_profil_paket_parent_is_a_pure_toggle_not_a_link` (regex: `<button aria-controls="sidebar-subgroup-profil-paket"><span>Profil Paket</span>`,
+ negatif: markup `<a class="flex-1">` lama tidak lagi membungkus "Profil Paket"),
`test_profil_paket_sits_in_billing_finance_not_network` (posisi byte: Billing&Finance < Profil Paket < Network),
`test_package_pricing_link_is_gone_from_the_sidebar`,
`test_sidebar_clusters_default_collapsed_except_the_active_one` (assert string `x-data` init: aktif =
`open: true || ...`, lain = `open: false || ...`),
`test_profil_paket_subgroup_auto_opens_on_its_own_pages` (`/hotspot-packages` → `subOpen: true || ...`,
`/invoices` → `subOpen: false || ...`). **13/13 hijau.**

### Verifikasi HTTP nyata (`https://boss.bajastu.id`)

- `super_admin@boss.local` → `GET /invoices` 200: "Package Pricing" **0 kemunculan**; "Profil Paket"
  1×, di-render sebagai `<button ...aria-controls="sidebar-subgroup-profil-paket"><span>Profil Paket</span>`
  (bukan `<a>`); posisi byte antara header "Billing & Finance" (@8119) dan "Network" (@16820); 5 child
  link (bandwidth-profiles/customer-ip-pools/network-profile-groups/hotspot-packages/ppp-packages) semua
  ada; cluster `billing-finance` `x-data="{ open: true || ...}"`, `network`/`pelanggan` `open: false || ...`.
- `customer_service@boss.local` → `GET /customers` 200: tidak ada "Profil Paket" maupun "Package Pricing".

### Langkah verifikasi manual untuk Agung

1. Login admin → **hard-refresh** (Ctrl+Shift+R) `/dashboard` → sidebar: **semua grup tertutup** (cuma
   header + chevron kelihatan). Klik "Billing & Finance" → terbuka; di dalamnya ada "Profil Paket" (paling
   bawah) + chevron.
2. Klik "Profil Paket" → **TIDAK pindah halaman** (URL tetap `/dashboard`), cuma daftar 5 child muncul
   (Bandwidth Profile / IP Pool Pelanggan / Grup Profil / Profil Hotspot / Profil PPP). Klik lagi → tutup.
3. Klik "Bandwidth Profile" (child) → baru pindah ke `/bandwidth-profiles`. Perhatikan: grup "Billing &
   Finance" + sub-grup "Profil Paket" **auto-terbuka** (karena halaman aktif), grup lain tetap tertutup.
4. Cek cluster "Network": "Profil Paket" **tidak ada lagi** di situ (cuma NAS / OLT / Monitoring /
   Perangkat CPE). NAS & Perangkat CPE tetap seperti dulu — klik label = pindah halaman, klik chevron =
   toggle.
5. Cek "Package Pricing" **hilang total** dari sidebar (dulu di "Operasional", di bawah "Reseller").
   Halaman `/reseller-package-pricing` sendiri masih ada kalau diketik manual (route tidak dihapus).
## v0.9.3 — Commission Rate Settings (implementasi selesai 2026-09-01, belum di-merge/tag)

**Catatan status**: branch `v0.9.3-commission-rate-settings` dari `main` (sudah termasuk `v0.14.7` +
`v0.14.5.1`). Melanjutkan cluster Commission yang di-pause sejak `v0.9.2`. **Belum di-merge/tag** —
menunggu verifikasi manual Agung. **DB dev sudah lebih maju dari `main`**: `php artisan migrate` +
`db:seed --class=RolesAndPermissionsSeeder` sudah dijalankan ke DB dev (agar bisa diverifikasi lewat HTTP
nyata). Kalau branch ini akhirnya dibatalkan: `php artisan migrate:rollback --step=1` (drop
`commission_rates`) + hapus permission `commission_rates.view`/`.manage`. Pelajaran v0.14.5.1 (jangan
tinggalkan DB lebih maju dari kode) berlaku — closure harus segera menyusul setelah Agung OK.

### Investigasi (Langkah 0) — kondisi terkini setelah rename Agent→Referrer + cluster v0.14.x

- `commission_ledger` (v0.3.0) tidak berubah selain rename `agent_id`→`referrer_id` (v0.9.1). Kolom:
  `tenant_id`/`referrer_id`/`customer_id` (NOT NULL), `amount` (nullable), `status` (default `pending`,
  cast `CommissionStatus`: Pending/Eligible/Approved/Paid/Rejected), `notes`. **0 baris.** Tidak ada
  referensi paket sama sekali.
- `referrers.commission_rate` sudah di-DROP di v0.9.2 (migration-nya sendiri bilang "superseded by a
  per-package rate table planned for v0.9.3"). `ReferrerType`: Sales/Teknisi/Freelance/Admin. **0 baris
  referrer**, jadi 0 akun login.
- `PppPackage` pricing: `cost_price`/`sell_price` (default 0), `promo_price` (nullable), `tax_percent`.
  **1 baris, soft-deleted** (`test-10Mbps-HomeFixed-1`, sisa test v0.14.5) → efektif 0 paket aktif.
- `RegistrationService::register()`: komentar lama "amount diisi nanti di sprint Commission" **sudah
  hilang** — sekarang `CommissionLedger::create()` cukup omit `amount` (→ null). `register()` tidak punya
  parameter paket; `customers.package` string bebas. Test `RegistrationServiceTest` meng-assert eksplisit
  `'amount' => null` — akan perlu diubah saat v0.9.4 mulai mengisi amount.
- RBAC: v0.9.2 rename `super_admin`→`superadmin` + role baru `administrator` (`ADMIN_TIER_ROLES`,
  `giveToAdminTier()`). `finance` role terdefinisi tapi 0 permission.

### Implementasi

- **Migration `commission_rates`**: `tenant_id`, `ppp_package_id` (FK, NOT NULL, unik parsial
  `WHERE deleted_at IS NULL`), `recurring_amount`/`limited_count_amount`/`titip_amount`
  (`decimal(12,2)` nullable), `limited_count_times` (`unsignedInteger` nullable), `is_active`
  (default true), `timestamps` + `softDeletes`.
- **`App\Models\CommissionRate`** — `belongsTo(PppPackage)`; `PppPackage::commissionRate()` (`HasOne`).
  `CommissionRate::schemeErrors()` = satu sumber aturan lintas-field (pasangan `limited_count_*`, minimal
  1 skema) dipakai bareng FormRequest + Livewire. "Terisi" = bukan null & bukan `''` (angka 0 sah).
- **RBAC**: `commission_rates.view`/`commission_rates.manage` → `giveToAdminTier()` (superadmin +
  administrator). Diverifikasi langsung di DB dev: superadmin/administrator = Y/Y; noc/finance/
  customer_service = n/n.
- **REST API** (`App\Http\Controllers\Api\V1\CommissionRateController`, `App\Services\CommissionRateService`,
  Store/UpdateCommissionRateRequest, `CommissionRatePolicy`): `GET/POST /commission-rates`,
  `GET/PUT/DELETE /commission-rates/{commission_rate}` di bawah `auth:sanctum` (tenant-level, tanpa
  `reseller.context`). `ppp_package_id` tidak bisa diubah lewat `PUT`. Lihat `docs/API.md`.
- **Livewire `/commission-rates`** (`App\Livewire\Commission\CommissionRateIndex`): me-list **SEMUA**
  PppPackage (bukan hanya yang sudah punya rate), badge "Belum diatur"/"Aktif"/"Nonaktif", form edit
  inline per paket (pola sama dengan `BandwidthProfileIndex`). Link sidebar di section "Operasional"
  tepat di bawah "Referrer".
- **Test** (28 baru): `CommissionRateApiTest` (17 — CRUD, validasi pasangan/minimal-1/non-negatif/0-sah,
  unik per paket, tenant isolation, RBAC superadmin+administrator vs customer_service, pesan error ID),
  `CommissionRateIndexLivewireTest` (11 — list semua paket, soft-deleted tidak muncul, set/edit/hapus
  rate, semua validasi, RBAC).

### Verifikasi HTTP nyata (2×, terhadap `https://boss.bajastu.id`)

- Login `super_admin@boss.local` → `/dashboard` 200, sidebar berisi `<a href=".../commission-rates">Rate
  Komisi</a>`. `GET /commission-rates` → 200, render judul + kolom + empty-state "Belum ada Profil PPP"
  (benar — 0 PppPackage aktif).
- Login `customer_service@boss.local` → sidebar TIDAK ada `commission-rates` (0 kemunculan),
  `GET /commission-rates` → **403**.

**Kondisi data**: fitur akan tampil kosong sampai ada Profil PPP sungguhan dibuat lewat `/ppp-packages` —
bukan bug, cuma kondisi data saat ini (1 PppPackage yang ada sudah soft-deleted).

## v0.14.5.1 — Revisi Pesan Error Bahasa Indonesia + Prioritas Dropdown (merged + tagged `v0.14.5.1` 2026-09-01)

**Catatan status**: branch `revisi-pesan-error-dan-prioritas` (`55b717e`), dibuat dari `main` pada
`9e2ffee` (v0.14.5). 2 revisi terpisah, berlaku lintas seluruh cluster "Profil Paket" (Bandwidth Profile,
IP Pool Pelanggan, Grup Profil, Profil Hotspot, Profil PPP), bukan cuma satu form.

**PELAJARAN — closure branch ini sempat KELEWAT selama ~1 hari, menyebabkan split state + bug 500 aktif.**
Alurnya: 2026-08-31 revisi ini selesai dikerjakan + diverifikasi manual lolos oleh Agung, dan
`php artisan migrate` dijalankan ke DB dev (2 migration `change_priority_to_integer_*` tercatat **batch
35**). Tapi git closure-nya (merge branch → `develop` → `main`, tag) tidak pernah dijalankan. Lalu kerja
v0.16.0 (Core Network Infrastructure) lanjut di atas DB yang sama (batch 36–41) dan di-tag `v0.16.0`,
disusul v0.14.7 — semua tanpa kode branch ini. Akibatnya kode di `main`/`develop` (`priority` string,
factory + `HotspotPackageIndex::save()`/`PppPackageIndex::save()` mengirim `'Default'`) berjalan melawan
kolom DB yang sudah `smallint` → **setiap create Profil Hotspot/PPP lewat UI melempar
`SQLSTATE[22P02] invalid input syntax for type smallint: "Default"` (500)**. Test suite tetap hijau karena
test jalan di SQLite (loosely typed) yang menyamarkan mismatch ini. Gap ketahuan saat menyusun laporan
penutup cluster v0.14.x ("kok tidak ada tag v0.14.5.1?"), lalu branch dicari, dikonfirmasi masih utuh
(lokal + `origin`, sinkron di `55b717e`), dan di-merge sebagai fix bug aktif — bukan closure rutin.
**Pencegahan ke depan**: kalau sebuah revisi butuh `migrate` dijalankan ke DB dev sebelum di-merge,
merge/tag-nya harus segera menyusul di sesi yang sama — jangan tinggalkan DB "lebih maju" dari kode di
`main`; kalau memang harus ditunda, catat di ROADMAP sebagai item terbuka yang eksplisit, bukan cuma
"menunggu verifikasi" di CHANGELOG.

### Revisi 1 — Pesan Validasi Bahasa Indonesia

- **Akar masalah**: `lang/id/validation.php` (translation resmi Laravel untuk pesan validasi) TIDAK
  PERNAH ada di codebase ini — hanya `lang/id.json` (translation string bebas untuk label widget) yang
  ada. Locale aplikasi sendiri sudah benar `id` (`APP_LOCALE=id` di root `.env`, dikonfirmasi live via
  `config('app.locale')`/`app()->getLocale()`), dan `App\Http\Middleware\SetLocale` sudah benar
  menyinkronkan locale dropdown UI ke `App::setLocale()` di seluruh request `web` — jadi bukan masalah
  resolusi locale, murni file translation validasi yang tidak pernah dibuat.
- **Sumber translation**: `laravel-lang/lang` (proyek open-source translation resmi Laravel, dipakai
  luas untuk 126+ bahasa termasuk Indonesia) di-require sementara sebagai `--dev`, dipakai untuk generate
  `lang/id/validation.php`/`auth.php`/`pagination.php`/`passwords.php` via `php artisan lang:add id`, lalu
  **package-nya dihapus lagi** — sudah tidak diperlukan di runtime, cuma alat generate satu kali (pola sama
  seperti `payment-gateway:import-env`, sebuah helper transisi sekali pakai). `composer.json`/`composer.lock`
  dikonfirmasi tidak ada diff sama sekali setelah dihapus. `lang/id.json` yang sudah ada juga ikut
  diperkaya proses ini (bertambah ~60 string framework-level seperti pesan halaman error/pagination/auth
  notification — tidak ada string existing yang hilang, dikonfirmasi lewat diff langsung).
- **Nama field ("attribute") juga diterjemahkan** — `lang/id/validation.php` sendiri cuma menerjemahkan
  STRUKTUR pesan, bukan nama field domain (`sell_price` tetap `sell_price` tanpa translation tambahan).
  `App\Support\ProfilPaketAttributeLabels` — satu sumber tunggal nama field bahasa Indonesia
  (`sell_price` → "Harga Jual", dst), dipakai dari 2 sisi: `forFormRequest()` (snake_case, dipanggil dari
  `attributes()` di 11 FormRequest — Store/Update × 5 modul + `UpdateExpiredProfileRequest`) dan
  `forLivewire()` (camelCase + varian `edit`-prefixed otomatis, dipanggil dari `validationAttributes()` —
  hook resmi Livewire yang berlaku untuk SEMUA `validate()` di komponen itu, termasuk `#[Validate]`
  attribute-based rules — di 5 Livewire component + `NasIndex` khusus untuk field modal Profil Expired
  yang relevan cluster ini).
- **Diverifikasi REAL end-to-end**, bukan cuma manual cek: request API sungguhan (`curl` dengan Sanctum
  token nyata) ke `POST /api/v1/ppp-packages` dengan `sell_price < cost_price` menghasilkan persis "Harga
  Jual harus bernilai lebih besar dari atau sama dengan 200." — bukan "The sell price field..."; dikonfirmasi
  juga lewat panggilan Livewire AJAX nyata (protokol yang sama persis dipakai browser) di form Profil PPP.
- **Regresi**: `ValidationMessagesInIndonesianTest` (file baru, 10 test — API + Livewire, lintas 5 modul).

### Revisi 2 — Prioritas Jadi Dropdown Queue

- **Verifikasi range dilakukan SEBELUM implementasi, langsung ke `ro-hotspot.bajastu.id` (RouterOS
  7.12.1)** — perkiraan Agung (1-7) TIDAK dipakai mentah-mentah. Temuan nyata:
  1. Range genuinely **1-8**, bukan 1-7 — dikonfirmasi dari pesan error RouterOS sendiri di
     `/queue simple`: "value of upload-priority out of range (1..8)".
  2. `/ppp profile` DAN `/ip hotspot user profile` TIDAK punya parameter `priority` berdiri sendiri
     ("unknown parameter priority", dikonfirmasi live di keduanya).
  3. Satu-satunya jalur push priority per-profil: slot ke-5 syntax `rate-limit` extended RouterOS
     (`rx-rate/tx-rate rx-burst-rate/tx-burst-rate rx-burst-threshold/tx-burst-threshold
     rx-burst-time/tx-burst-time priority`) — dikonfirmasi live genuinely diterima & tersimpan.
  4. Slot embedded ini TIDAK divalidasi RouterOS sendiri (menerima 9, di luar 1-8) — dropdown BOSS App
     jadi satu-satunya penjaga range yang nyata.
  5. Default RouterOS SENDIRI (saat priority genuinely tidak pernah di-set) adalah **8** (prioritas
     terendah) — dikonfirmasi dari readback `/queue simple` baru tanpa `priority=` sama sekali.
  6. Format burst-rate=burst-threshold=rate (menghilangkan headroom burst) dikonfirmasi live membuat hasil
     akhir fungsional identik dengan format lama yang polos — bukan perubahan perilaku berisiko, cuma
     penulisan eksplisit dari default yang sudah ada.
- **Migration**: `priority` di `hotspot_packages`/`ppp_packages` diubah dari string ke
  `unsignedTinyInteger`, default 8. 2 baris data existing (test row Agung, keduanya 'Default') dibackfill
  ke 8 — dicek langsung sebelum menulis backfill (bukan diasumsikan kosong).
- **`App\Support\RouterOsQueuePriority`** — satu sumber tunggal `MIN`/`MAX`/`DEFAULT` + `options()`
  (dropdown 1-8 dengan label "Tertinggi"/"Terendah — Default") + `toRateLimitString()` (builder syntax
  extended), dipakai bersama oleh `PushHotspotPackageToMikrotikJob`/`PushPppPackageToMikrotikJob` — field
  ini sebelumnya TIDAK PERNAH benar-benar di-push ke router sama sekali (dikonfirmasi dengan cek langsung
  kode sebelum implementasi, sesuai instruksi task).
- **Diverifikasi REAL end-to-end terhadap `ro-hotspot.bajastu.id` SAJA**: Profil PPP nyata dengan
  `priority=2` genuinely menghasilkan `rate-limit=15000k/15000k 15000k/15000k 15000k/15000k 1s/1s 2` di
  router — dibersihkan setelahnya, router kembali pristine.
- **Regresi**: dropdown-range test (1-8 saja, di luar range ditolak) + rate-limit-embedding test, di kedua
  modul (Livewire + Job), full regression suite dijalankan ulang.

**Merged + tagged 2026-09-01** — Agung sudah verifikasi manual lolos (dropdown Prioritas + pesan error
Bahasa Indonesia lewat browser). Merge dilakukan sebagai perbaikan bug aktif (lihat blok PELAJARAN di
atas), dry-run merge ke `develop` bersih 0 konflik. Verifikasi pasca-merge: `HotspotPackage`/`PppPackage`
factory + `Livewire save()` kini mengirim `priority` sebagai integer (default 8), create Profil
Hotspot/PPP berhasil tanpa error `smallint` (dikonfirmasi via tinker transaksional yang di-rollback,
bukan cuma baca kode); string `'Default'` kini ditolak DB dengan benar. Full regression suite hijau.

## v0.14.5 — Profil PPP (2026-08-31, merged + tagged `v0.14.5`)

**Catatan status**: branch `v0.14.5-profil-ppp`, dibuat dari `main` pada tag `v0.14.4.1` (dikonfirmasi
langsung lewat `git log`/`git tag`, bukan diasumsikan — branch lama dengan nama sama yang cuma pernah
dipakai investigasi Langkah 0 dihapus dan dibuat ulang karena sudah 3 commit basi di belakang `main`).
Detail teknis lengkap ada di `docs/ROADMAP.md` bagian "v0.14.5" dan `CLAUDE.md`.

- Paket bulanan PPPoE, setara Profil Hotspot (v0.14.4) tapi untuk pelanggan PPP — link Grup Profil
  (v0.14.3, wajib tipe `ppp`) + Bandwidth Profile (v0.14.1). Tabel `ppp_packages` — TIDAK ada konsep
  Unlimited/Limited/TimeBase/QuotaBase (murni milik Hotspot); `active_duration_value`/`active_duration_unit`
  (Masa Aktif) SELALU wajib diisi.
- **Setiap Profil PPP push `/ppp profile` BARU/TERPISAH ke router** — bukan numpuk ke `/ppp profile` milik
  Grup Profil induknya. `local-address`/`dns-server`/`parent-queue` diwarisi dari Grup Profil dan
  di-resolve LIVE setiap push (bukan disalin sekali); `rate-limit` dari Bandwidth Profile sendiri,
  `session-timeout` dari Masa Aktif sendiri. Lookup pakai `comment` (bukan workaround
  `mikrotik_profile_name` yang terpaksa dipakai HotspotPackage) — `/ppp profile` genuinely mendukung
  `comment`, dikonfirmasi live.
- **`RouterOsGateway::syncPppProfile()` diperluas lagi** — 2 parameter trailing baru `$rateLimit`/
  `$sessionTimeout`, dikonfirmasi live: format sama persis dengan `/ip hotspot user profile` (v0.14.4).
  `HotspotDurationUnit` (enum yang sudah ada) dipakai ulang untuk Masa Aktif Profil PPP, bukan enum baru.
  Perluasan signature ini mengharuskan pembaruan mekanis di 13 file fake `RouterOsGateway` di test suite.
- **Validasi collision nama lintas-tabel — inti risiko sub-versi ini**: nama `/ppp profile` yang
  di-generate Profil PPP wajib tidak bentrok dengan nama `/ppp profile` milik Grup Profil MANAPUN di NAS
  yang sama (keduanya berbagi namespace `/ppp profile` yang sama di router, di-scope per-NAS).
  `PppPackage::collidesWithExistingName()` — dipanggil identik dari FormRequest dan Livewire.
- **Diverifikasi REAL end-to-end terhadap `ro-hotspot.bajastu.id` SAJA** (`test-x86-bajastu` tidak
  disentuh): push genuinely membuat objek `/ppp profile` terpisah dari Grup Profil induknya, field lengkap
  benar (pool+dns+rate-limit+session-timeout); edit meng-update objek yang sama di tempat (bukan
  duplikat); delete genuinely menghapus dari router; validasi tipe Grup Profil dan validasi collision nama
  (termasuk kasus nama sama tapi NAS berbeda tetap diizinkan) dikonfirmasi via Livewire dan API; sidebar +
  halaman `/ppp-packages` dikonfirmasi ter-render lewat request HTTP sungguhan.
- **Regresi**: 36 test baru (Job/RouterOS sync, Livewire, REST API, unit model), full regression suite
  dijalankan ulang, Pint clean. Permission `ppp_packages.view`/`.manage` di-seed ulang ke database dev
  real. **Belum di-merge/tag** — menunggu verifikasi manual Agung.

## Verifikasi UI: Interface/VLAN & Expired Profile (2026-08-28, merged + tagged `v0.14.4.1`)

**Catatan status**: sama branch `revisi-grup-profil-interface-pppoe-server`. Detail teknis lengkap ada di
`CLAUDE.md` bagian "Verifikasi UI: Interface/VLAN & Expired Profile".

- **Laporan Agung**: field "Interface/VLAN" tidak ditemukan di form Grup Profil. Diinvestigasi end-to-end
  lewat request HTTP nyata (login session real via `boss-nginx`, lalu panggilan Livewire AJAX asli —
  protokol persis yang dipakai JS browser — bukan cuma baca kode) — **field-nya genuinely SUDAH ter-wire
  dan berfungsi**, dikonfirmasi lewat: create form (dropdown Interface/VLAN + input Service Name muncul
  saat Tipe=PPP, disabled+kosong sebelum NAS dipilih, aktif+terisi 8 interface real begitu NAS ro-hotspot
  dipilih), edit form (dropdown terisi data real yang sama untuk Grup Profil `#11`), dan modal "Profil
  Expired" di `/nas` (tombol + dropdown IP Pool real, keduanya genuinely ter-render).
- **Root cause paling mungkin, ditemukan lewat pengujian langsung**: field Interface/VLAN SENGAJA
  disembunyikan saat Tipe=Hotspot (desain awal — binding ini cuma relevan untuk PPP) — dikonfirmasi lewat
  edit form Grup Profil `#12` ("test-1Hp-Token", Hotspot type) yang benar-benar TIDAK menampilkan field
  ini. 2 dari 3 Grup Profil existing di NAS produksi (`ro-hotspot.bajastu.id`) bertipe Hotspot — kalau
  Agung menguji salah satu dari keduanya, absennya field ini terlihat seperti bug padahal desain yang
  benar.
- **Perbaikan genuinely dilakukan** (bukan cuma "sudah dari awal"): ditambahkan teks klarifikasi kecil
  ("Field Interface/VLAN & PPPoE Server hanya tersedia untuk Tipe = PPP.") di posisi field itu SAAT
  Tipe=Hotspot, di kedua form (create dan edit) — supaya absennya field menjelaskan dirinya sendiri,
  bukan terlihat seperti sesuatu yang belum ter-wire.
- **Dicek juga (tidak ditemukan gap)**: bundle frontend (`resources/js/app.js` vs `public/build/assets/
  *.js`) sempat terlihat berbeda mtime — dicek via `FrontendBuildTest` (regression guard yang sudah ada
  persis untuk kelas bug ini) dan TERBUKTI tidak stale, cuma efek mtime dari checkout git, bukan bug
  nyata. Sidebar/navigasi ("NAS", "Profil Paket → Grup Profil") dan permission (`nas.view`/`nas.manage`/
  `network_profile_groups.manage`) dikonfirmasi sudah lengkap — revisi ini tidak menambah permission baru
  sama sekali, jadi tidak ada risiko celah "permission belum di-seed ulang" seperti insiden-insiden
  sebelumnya di cluster ini.
- **Regresi**: 2 test baru (hint klarifikasi muncul untuk Tipe=Hotspot, di create dan edit form), full
  regression suite dijalankan ulang, Pint clean.

## Revisi Grup Profil — Interface/VLAN + PPPoE Server + Expired Profile (2026-08-27, merged + tagged `v0.14.4.1`)

**Catatan status**: branch `revisi-grup-profil-interface-pppoe-server`, dibuat dari `main` pada tag
`v0.14.4` (v0.14.4 sudah dikonfirmasi merged/tagged sebelum branch ini dibuat, dicek langsung lewat
`git log`/`git tag`, bukan diasumsikan). **Diberi nomor `v0.14.4.1`, bukan `v0.14.3.1`** — label
`v0.14.3.1` sudah lebih dulu dipakai (folded ke tag `v0.14.3`) untuk fitur lain ("Tipe Pemakaian IP Pool +
Sidebar Profil Paket"); pola patch-di-atas-tag-terakhir sama seperti `v0.9.2.1`, dikonfirmasi eksplisit
oleh Agung. Detail teknis lengkap ada di `CLAUDE.md` bagian "Revisi Grup Profil — Interface/VLAN, PPPoE
Server, Expired Profile" dan `docs/ROADMAP.md` bagian "v0.14.4.1".

- **Resolusi pertanyaan ambigu dari investigasi v0.14.5 Langkah 0**: `/ppp profile` "bare" (cuma pool/dns/
  parent-queue, tanpa rate-limit) yang sudah dipush Grup Profil sejak v0.14.3 SEKARANG dikonfirmasi
  fungsinya — itu adalah "Default Profile" yang dirujuk PPPoE Server untuk sesi RADIUS yang belum dapat
  profile spesifik. Pola nyata dari Winbox Agung: tiap tingkat bandwidth punya VLAN sendiri, PPPoE Server
  terikat ke satu interface/VLAN dan satu Default Profile.
- **`RouterOsGateway::listInterfaces(Nas $nas)`** — baca (READ-ONLY, tidak ada create/write VLAN baru)
  daftar interface fisik + VLAN dari NAS lewat `/interface print` (difilter type=ether/vlan). Dipakai
  Grup Profil untuk dropdown "Interface/VLAN", di-cache 30 detik per NAS (`Cache::remember`) supaya tidak
  query RouterOS berulang setiap render.
- **`RouterOsGateway::syncPppoeServer()`/`removePppoeServer()`** — push/hapus `/interface/pppoe-server/
  server`, lookup by comment (idempotent, sama pola seperti `/ppp profile`/`/ip pool` — dikonfirmasi
  `/interface/pppoe-server/server` MENDUKUNG `comment`, tidak seperti `/ip hotspot user profile`).
- **`network_profile_groups` kolom baru**: `interface_name`/`service_name` (nullable, hanya relevan untuk
  type=ppp — 3 baris existing perlu diedit manual oleh Agung). `PushNetworkProfileGroupToMikrotikJob`
  sekarang push `/ppp profile` DULU, baru (kalau kedua field terisi) push `/interface/pppoe-server/server`
  dengan `default-profile` = nama Grup Profil itu sendiri. Kegagalan PPPoE Server setelah `/ppp profile`
  berhasil tetap dilaporkan gagal (pesan gabungan), bukan disembunyikan sebagai sukses parsial.
  `RemoveNetworkProfileGroupFromMikrotikJob` menghapus kedua object secara konsisten.
- **`RouterOsGateway::syncPppProfile()` diperluas** — `remoteAddress` jadi nullable, tambah parameter
  `localAddress` opsional. Gotcha nyata dikonfirmasi via live test SEBELUM ship: `remote-address`/
  `local-address` MENOLAK string kosong (beda dari `dns-server`/`parent-queue` yang menerima kosong/
  'none') — diperbaiki dengan conditional-include hanya saat non-null, di cabang ADD maupun SET.
- **Fitur baru: "Profil Pelanggan Expired" per NAS** (`nas.expired_ip_pool_id` + kolom sync status
  sendiri) — modal kecil di halaman `/nas` ("Profil Expired"), pilih IP Pool NAS tsb, sistem push
  `/ppp profile` khusus (nama `expired-nas-{id}`) memakai pool itu sebagai `local-address`, TANPA
  rate-limit, `remote-address` kosong — persis pola Agung. `NasService::updateExpiredIpPool()` +
  `PushExpiredProfileToMikrotikJob`/`RemoveExpiredProfileFromMikrotikJob` (async, retry/backoff sama
  seperti push Grup Profil lainnya).
- **Bug nyata ditemukan tes sendiri, bukan review**: kolom `expired_profile_mikrotik_*` sempat TIDAK ada
  di `Nas::$fillable` (komentar awal salah menafsirkan konvensi `NetworkProfileGroup`) — `update()` di
  dalam `markExpiredProfileSync*()` diam-diam no-op tanpa error. Ketahuan langsung dari
  `ExpiredProfileMikrotikSyncTest`, diperbaiki sebelum sempat dipakai nyata.
- **Diverifikasi REAL end-to-end terhadap `ro-hotspot.bajastu.id` SAJA** (`test-x86-bajastu` tidak
  disentuh sama sekali): `listInterfaces()` mengembalikan 8 interface asli (5 ether + 3 VLAN); PPPoE
  Server test (`interface=vlan69-MNG`, VLAN aman non-produksi) genuinely muncul di `/interface/pppoe-
  server/server` dengan `default-profile` benar, lalu bersih terhapus; kedua entry PPPoE Server produksi
  asli (`PPPoE-Vlan110-10Mbps`/`PPPoE-REMOTE`) dikonfirmasi tidak tersentuh sepanjang proses; Profil
  Expired genuinely muncul di `/ppp profile` (`local-address=Hotspot-10Mbps`, `remote-address`/
  `rate-limit` kosong), lalu bersih terhapus setelah `expired_ip_pool_id` di-clear — router kembali ke
  state pristine (5 `/ppp profile`) di akhir setiap pengujian.
- **Regresi**: test baru ditambahkan di `NetworkProfileGroupMikrotikSyncTest` (9 kasus PPPoE Server push/
  skip/gagal/remove), `NetworkProfileGroupIndexLivewireTest` (6 kasus interface dropdown/cache/create/
  edit), `ExpiredProfileMikrotikSyncTest` (file baru, 5 kasus), `NasIndexLivewireTest` (4 kasus modal
  Profil Expired) — full suite dijalankan ulang, Pint clean di semua file yang disentuh. **BELUM
  di-merge/tag** — menunggu verifikasi manual Agung.

## v0.14.4 amendment ketiga — Field NAS + Tombol Simpan, 3 Form (2026-08-27, merged + tagged `v0.14.4`)

**Catatan status**: sama branch `v0.14.4-profil-hotspot`. Detail teknis lengkap ada di `CLAUDE.md` bagian
"Field NAS + Tombol Simpan — Investigasi 3 Form (v0.14.4 amendment ketiga)".

- **Investigasi (Langkah 0), bukan asumsi**: laporan Agung "NAS nya harus di atas Simpan biar gak salah
  save" di 3 form (IP Pool Pelanggan, Grup Profil, Profil Hotspot). Dikonfirmasi lewat pembacaan kode
  langsung: TIDAK ADA race condition (field dependent selalu reset sinkron dalam request yang sama,
  ditambah validasi cross-field yang sudah ada sejak v0.14.3 sebagai jaring pengaman kedua), dan urutan
  visual NAS/Grup Profil SUDAH menjadi field paling atas di keenam varian form (create+edit × 3 modul).
- **Yang genuinely hilang**: tombol Simpan tidak pernah disabled berdasarkan status pilihan NAS/Grup
  Profil — user baru tahu ada masalah SETELAH klik. Kemungkinan besar ini akar keluhan sebenarnya.
- **Fix**: tombol Simpan disabled (abu-abu) sampai NAS/Grup Profil dipilih, di ketiga form. Validasi
  backend 'required' dikonfirmasi SUDAH ADA sejak awal (tidak perlu kode baru) — hanya ditambah test
  eksplisit. Kolom `nas_id`/`network_profile_group_id` dikonfirmasi sudah NOT NULL di database real
  (bukan cuma file migration) — tidak perlu migration tambahan.
- **Regresi**: 9 test baru (3×disabled-button, 3×reject-via-Livewire, 3×reject-via-API), full suite
  dijalankan ulang, Pint clean.

## v0.14.4 amendment kedua — Fix Address Pool + session-timeout (2026-08-27, merged + tagged `v0.14.4`)

**Catatan status**: sama branch `v0.14.4-profil-hotspot`. Detail teknis lengkap ada di `CLAUDE.md` bagian
"Profil Hotspot — Address Pool Tidak Ter-set + Fix session-timeout (v0.14.4 amendment kedua)".

- **Koreksi temuan lama**: klaim "`/ip hotspot user profile` tidak punya field address-pool" (v0.14.3/
  v0.14.4) TERBUKTI KELIRU — dikonfirmasi via live SET test langsung ke `ro-hotspot.bajastu.id`, field ini
  nyata dan bisa di-set. Kekeliruan lama berasal dari salah baca "field tidak muncul di print" sebagai
  "field tidak ada", padahal itu cuma berarti belum pernah di-set (gotcha RouterOS yang sudah
  didokumentasikan berkali-kali di codebase ini untuk objek lain).
- **Root cause pesan error "invalid time value for argument session-timeout"**: bug di cabang SET
  `RouterOsApiGateway::syncHotspotUserProfile()` yang selalu mengirim `session-timeout='none'`/`''` saat
  nilainya null — RouterOS menolak KEDUANYA. Diperbaiki dengan pola sama seperti cabang ADD: sertakan
  field opsional hanya kalau non-null.
- `PushHotspotPackageToMikrotikJob` sekarang menyertakan `address-pool`, diambil dari IP Pool yang
  terhubung lewat Grup Profil.
- `boss-worker` di-restart 2x (setelah masing-masing fix) — dikonfirmasi memang diperlukan, container
  sempat menjalankan kode lama dari sebelum commit amandemen kuota selesai.
- **Diverifikasi REAL end-to-end terhadap `ro-hotspot.bajastu.id`**: "TOKEN-1Hp" (baris nyata Agung)
  di-resync ulang lewat jalur "Sync Ulang" asli — address-pool benar, status Tersinkron, tidak ada
  duplikat objek. Paket baru dari nol langsung Tersinkron di percobaan pertama. Kegagalan koneksi sengaja
  (kloning in-memory Nas, kredensial asli tidak disentuh) menghasilkan pesan error nyata, bukan macet
  diam-diam. `test-x86-bajastu` tidak disentuh sama sekali.
- **Regresi**: 66 test HotspotPackage-related dijalankan ulang (semua hijau), full suite dijalankan ulang,
  Pint clean.

## v0.14.4 amendment — Field Kuota untuk QuotaBase (2026-08-30, merged + tagged `v0.14.4`)

**Catatan status**: sama branch `v0.14.4-profil-hotspot`. Detail teknis lengkap ada di `CLAUDE.md` bagian
"Profil Hotspot — Field Kuota untuk QuotaBase (v0.14.4 amendment)".

- **Gap yang sudah diflag sendiri kemarin** dikonfirmasi nyata lewat screenshot Agung: form Profil Hotspot
  belum punya field "Kuota"/"Satuan Data" untuk paket QuotaBase.
- **Langkah 0**: dikonfirmasi ulang secara empiris terhadap `ro-hotspot.bajastu.id` (bukan
  `test-x86-bajastu`) bahwa kuota hanya bisa di-enforce per-USER (`/ip hotspot user`'s
  `limit-bytes-total`), tidak pernah di level profil/template — sesuai kesimpulan Langkah 0 sprint
  sebelumnya. Field DB + UI ditambahkan, push ke router **tidak** diimplementasikan (menunggu fitur
  voucher generation nanti).
- Kolom baru `quota_value`/`quota_unit`, validasi wajib-kalau-QuotaBase + terlarang-kalau-bukan
  (`required_if`+`prohibited_unless`), konsisten di FormRequest dan Livewire.
- **2 bug nyata ditemukan sendiri lewat test suite** (bukan verifikasi manual): default properti Livewire
  yang salah membuat validasi `prohibited_unless` gagal sendiri saat field belum disentuh user — kelas bug
  yang sama dengan `activeDurationUnit` kemarin, kali ini arah sebaliknya. Diperbaiki di source, bukan
  di-workaround.
- **Regresi**: 9 test Livewire baru (reaktivitas field, validasi, reset saat berpindah) + 6 test API baru
  (create/update, wajib, terlarang), full suite dijalankan ulang, Pint clean.

## v0.14.4 — Profil Hotspot (2026-08-27, merged + tagged `v0.14.4`)

**Catatan status**: branch `v0.14.4-profil-hotspot` (dari `main`, sudah include v0.14.3). Detail teknis
lengkap ada di `CLAUDE.md` bagian "Profil Hotspot (v0.14.4)".

Tabel `hotspot_packages` — katalog paket voucher/token hotspot yang bisa dijual (harga modal/jual/promo,
PPN, skema Unlimited/Limited dengan TimeBase/QuotaBase, masa aktif, shared users, prioritas, periode login),
terikat ke Grup Profil (v0.14.3, WAJIB tipe Hotspot) dan Bandwidth Profile (v0.14.1). Dibangun sebagai
entity berdiri sendiri, TIDAK terhubung ke `reseller_package_pricing` (v0.3.2) — `docs/ROADMAP.md` sendiri
sudah menunjuk Profil PPP (v0.14.5), bukan Profil Hotspot, sebagai pengganti tabel itu nantinya.

- **Investigasi Langkah 0 sebelum coding**: dikonfirmasi `reseller_package_pricing` genuinely 0 baris data
  meski secara kode masih terhubung ke `Subscription` — aman dibangun terpisah. Field real
  `/ip hotspot user profile` dikonfirmasi LANGSUNG ke router asli (`ro-hotspot.bajastu.id`, bukan
  `test-x86-bajastu`): `rate-limit`/`session-timeout`/`shared-users` semua benar-benar ada dan bisa
  di-set — tapi `comment` TERNYATA DITOLAK router untuk objek ini (beda dari `/ppp profile`/`/ip pool`),
  jadi ditambah kolom baru `mikrotik_profile_name` (di luar spesifikasi migration awal) supaya rename di
  BOSS App tidak bikin objek duplikat/orphan di router.
- **`quota_base` belum punya kolom jumlah kuota** (spesifikasi awal cuma minta flag klasifikasi) — tidak
  diciptakan sepihak, dilaporkan sebagai gap nyata untuk fitur voucher generation nanti. `priority` dan
  `login_days`/`login_start_time`/`login_end_time` tersimpan di `boss_db` tapi belum di-push ke router sama
  sekali sub-versi ini (tidak ada field RouterOS yang cocok, dikonfirmasi lewat pengujian langsung).
- **2 bug nyata ditemukan saat verifikasi manual**: class Livewire baru butuh `composer dump-autoload`
  dulu sebelum route-nya bisa dipakai (autoloader ter-optimasi); dan kesalahan setup pengujian sendiri
  (bandwidth profile yang dipakai ternyata sudah soft-deleted dari sesi testing v0.14.1 sebelumnya).
- **Diverifikasi REAL end-to-end terhadap `ro-hotspot.bajastu.id`**: jalur penolakan precondition (NAS
  belum punya Hotspot Server) dikonfirmasi nyata lewat seluruh stack asli (Service → Job → queue Redis
  asli → `boss-worker` asli → koneksi router asli), langsung `Failed` bukan retry 3x. Jalur sukses push
  objek baru TIDAK bisa diuji penuh karena `ro-hotspot` masih belum punya Hotspot Server sungguhan (bukan
  keputusan BOSS App untuk membuatkannya) — tapi bentuk perintah RouterOS yang sama persis sudah
  diverifikasi nyata terpisah lewat pengujian manual raw add/read/remove. `test-x86-bajastu` tidak
  disentuh sama sekali.
- **Regresi**: test baru mencakup Mikrotik sync (push/remove/precondition/rename), API (CRUD + validasi
  tipe Grup Profil + harga + durasi), Livewire (form + dropdown filter), unit model
  (`routerOsSessionTimeout()`), dan sidebar. Pint clean.

## v0.14.3.1 — Tipe Pemakaian IP Pool + Sidebar "Profil Paket" (implementasi selesai 2026-08-27, belum di-merge/tag)

**Catatan status**: sama branch `v0.14.3-grup-profil`, digabung sebelum closure sprint itu (bukan branch/tag
terpisah). Detail teknis lengkap ada di `CLAUDE.md` bagian "Tipe Pemakaian IP Pool + Sidebar 'Profil
Paket' (v0.14.3.1)".

- **Bagian A**: kolom baru `customer_ip_pools.usage_type` (Ppp/Hotspot/General, default `general` untuk
  baris existing — tidak ditebak dari nama). Bug nyata ditemukan Agung: form Grup Profil bisa memilih pool
  yang jelas untuk tipe lain (mis. "Hotspot-10Mbps" muncul saat Tipe=PPP). Dropdown Grup Profil sekarang
  filter reaktif berdasarkan NAS DAN Tipe (`General` selalu ikut muncul di keduanya), plus validasi backend
  independen (`StoreNetworkProfileGroupRequest`/`UpdateNetworkProfileGroupRequest`) yang menolak kombinasi
  tidak cocok meski request dikirim langsung ke API, bukan cuma andalkan filter frontend.
- **Bagian B**: Bandwidth Profile/IP Pool Pelanggan/Grup Profil (3 item flat terpisah di sidebar)
  dikelompokkan jadi 1 menu collapsible "Profil Paket" — replikasi persis pola `'children'` yang sudah
  dipakai NAS/Perangkat CPE. Murni reorganisasi visual, tidak ada route yang berubah.
- **Regresi**: 16 test baru (kompatibilitas usage_type, API + Livewire) + 4 test baru (sidebar), Pint
  clean.
- **Belum di-merge/tag** — menunggu verifikasi manual Agung (screenshot sidebar baru + konfirmasi filter
  IP Pool bekerja di browser sungguhan).

## v0.14.3 — Grup Profil (2026-08-28, merged + tagged `v0.14.3`)

**Catatan status**: branch `v0.14.3-grup-profil` (dari `main` yang sudah include v0.14.2) — kelanjutan
cluster "Profil Paket" — implementasi dan regresi selesai, menunggu verifikasi manual Agung lewat browser.
Detail teknis lengkap ada di `docs/ROADMAP.md` bagian "v0.14.3" dan `CLAUDE.md`.

Tabel `network_profile_groups` — template profil RADIUS/Mikrotik per-NAS (tipe Hotspot/PPP), terikat ke
`CustomerIpPool` dari NAS yang sama. Dipakai mulai v0.14.4/v0.14.5 sebagai referensi.

- **2 temuan arsitektural nyata dari investigasi, keduanya diputuskan eksplisit oleh Agung**: (1)
  `/ip hotspot user profile` tidak punya field pool/dns/queue sama sekali (dikonfirmasi ke router asli) —
  tipe Hotspot live-push justru update `address-pool` server `/ip hotspot` yang SUDAH ADA, menolak dengan
  pesan jelas kalau NAS belum punya Hotspot Server; (2) mulai menulis ke `radgroupreply` (sebelumnya 0
  baris/0 referensi kode di codebase ini) untuk PPP dan Hotspot, dengan atribut RADIUS standar yang sesuai.
- **2 bug nyata ditemukan lewat verifikasi manual, bukan test unit**: kolom `radgroupreply` ternyata
  lowercase di Postgres (`groupname` bukan `GroupName`) meski DDL `schema.sql` menulis mixed-case; dan
  `restrictOnDelete()` CustomerIpPool cuma memblokir hard-delete, jadi pool bisa soft-deleted independen
  dan bikin grup profil yang mereferensikannya crash — diperbaiki di 4 tempat (FormRequest + Livewire +
  Service, defense-in-depth).
- **Diverifikasi REAL end-to-end terhadap `ro-hotspot.bajastu.id`**: push/edit/delete PPP profile nyata,
  precondition Hotspot (gagal langsung, bukan retry 3x) juga dikonfirmasi nyata. `test-x86-bajastu` tidak
  disentuh.
- **Regresi**: full suite hijau (45 test baru khusus Grup Profil), Pint clean.

## v0.14.2.2 — Auto-Refresh Status Sync Router (implementasi selesai 2026-08-27, belum di-merge/tag)

**Catatan status**: masih di branch `v0.14.2-customer-ip-pool` — perbaikan bug UX ditemukan Agung: status
"Sync Router" tetap tampil "Pending" sampai reload manual browser, padahal job async sudah selesai di
belakang layar. Detail teknis lengkap ada di `docs/ROADMAP.md` bagian "v0.14.2.2".

- **`wire:poll.5s="$refresh"` kondisional** — hanya ada di HTML kalau ada baris `Pending` di halaman yang
  sedang ditampilkan (`hasPendingSync`, dihitung di `render()` dari `$pools` yang sudah di-fetch, bukan
  query terpisah). Begitu semua baris sudah `Synced`/`Gagal`, atribut `wire:poll` hilang dari render
  berikutnya dan mekanisme polling Livewire berhenti sendiri — bukan interval tetap selamanya, bukan
  matikan manual.
- **Tombol "Muat Ulang"** — `wire:click="$refresh"`, AJAX Livewire biasa, tidak ada navigasi
  halaman/reload penuh.
- **Tidak ada `wire:loading` yang perlu dikecualikan** — dikonfirmasi lewat grep dulu, komponen ini
  memang belum punya indikator loading sama sekali, jadi tidak ada yang perlu di-flicker-proof.
- Diverifikasi nyata lewat HTTPS live server (bukan cuma test suite): `wire:poll.5s="$refresh"` genuinely
  muncul di HTML asli saat baris `Pending` (dipaksa lewat `tinker` untuk memisahkan pengujian logic render
  dari timing job asli yang sudah dikonfirmasi cepat, ~1 detik, di sprint sebelumnya), dan genuinely hilang
  lagi setelah `Synced`.
- **Temuan tak terduga selama verifikasi**: pool nyata "Parent-10Mbps" milik Agung ternyata sudah
  soft-delete (di-hapus lewat UI asli, bukan oleh sesi ini) saat verifikasi berlangsung — konsisten dengan
  Agung menguji tombol "Hapus" sendiri secara paralel, dan entry-nya di router juga genuinely hilang
  (bukti tambahan pipeline delete async bekerja benar di pemakaian nyata independen). Tidak dipulihkan
  sepihak — dilaporkan apa adanya.
- **Regresi**: 5 test baru (kondisional poll present/absent, poll berhenti begitu resolve, tombol Muat
  Ulang, refresh mengambil data terbaru), Pint clean.

## v0.14.2.1 — RouterOS Live-Push, dimulai dari IP Pool (implementasi selesai 2026-08-27, belum di-merge/tag)

**Catatan status**: masih di branch `v0.14.2-customer-ip-pool` — **dimajukan dari rencana semula v0.14.6**,
kemampuan live-push RouterOS API pertama di codebase ini, sengaja dimulai khusus dari `CustomerIpPool`
(entity paling sederhana), bukan mesin generik untuk semua entity Profil Paket sekaligus. Detail teknis
lengkap ada di `docs/ROADMAP.md` bagian "v0.14.2.1" dan `CLAUDE.md`.

- **2 method baru di `RouterOsGateway`**: `syncIpPool()`/`removeIpPool()` — `/ip pool add/set/remove`,
  lookup via `comment` stabil (`"BOSS App - Customer IP Pool #{id}"`), bukan `name` (rename di BOSS App
  tetap update object yang sama di router, bukan bikin duplikat).
- **3 kolom baru** `customer_ip_pools.mikrotik_sync_status`/`mikrotik_synced_at`/`mikrotik_sync_error` —
  push selalu ASYNC lewat `PushCustomerIpPoolToMikrotikJob`/`RemoveCustomerIpPoolFromMikrotikJob` (queue),
  tidak pernah blocking request HTTP. Retry 3x, backoff 30s/2min/5min (jadwal sama dengan
  `SendWhatsappMessageJob`).
- **UI**: badge status Pending/Tersinkron/Gagal + tombol "Sync Ulang" (khusus baris Gagal) di
  `/customer-ip-pools`. `POST /customer-ip-pools/{id}/resync` di REST API.
- **Bug nyata ditemukan sebelum sempat dijalankan**: docblock berisi `range_*/mikrotikComment()` — literal
  `*/` di tengah kalimat menutup komentar PHP secara prematur, `php -l` menangkap parse error sebelum kode
  ini sempat di-deploy. Kelas bug sama dengan yang sudah didokumentasikan sebelumnya soal komentar `.rsc`
  Mikrotik, kali ini versi docblock PHP.
- **Diverifikasi REAL end-to-end terhadap `ro-hotspot.bajastu.id` (NAS uji coba yang aman) — semua 4 langkah
  benar-benar dieksekusi**: push pool nyata "Parent-10Mbps" milik Agung (muncul di router), edit (ter-update
  di tempat), simulasi kegagalan nyata + retry otomatis berhasil sendiri, dan delete (pakai pool throwaway
  terpisah supaya tidak menghapus data Agung). `test-x86-bajastu` tidak disentuh sama sekali.
- **Regresi**: full suite 920/920 hijau (14 test baru), Pint clean.

## v0.14.2 — IP Pool Pelanggan (implementasi selesai 2026-08-27, belum di-merge/tag)

**Catatan status**: branch `v0.14.2-customer-ip-pool` (dari `main` yang sudah include v0.14.1) — kelanjutan
cluster "Profil Paket" — implementasi dan regresi selesai, menunggu verifikasi manual Agung lewat browser
sebelum merge/tag. Detail teknis lengkap ada di `docs/ROADMAP.md` bagian "v0.14.2" dan `docs/API.md`.

Tabel `customer_ip_pools` — IP range yang dialokasikan ke perangkat/end-device PELANGGAN (hotspot/PPP) di
sebuah NAS, **genuinely berbeda dari `VpnIpPool`** (v0.6.2, tunnel IP pool antara NAS dan BOSS App sendiri)
— dikonfirmasi lewat investigasi grep ulang sebelum model dibuat, tidak ada konsep lain yang bentrok.

- **`nas_id` wajib (NOT NULL, `restrictOnDelete()`)** — sebuah IP pool pelanggan tidak masuk akal tanpa NAS
  fisik yang menaunginya; menghapus NAS yang masih punya pool harus jadi tindakan eksplisit.
- **Unique `(nas_id, name)`, bukan `(tenant_id, name)`** — dua NAS berbeda boleh masing-masing punya pool
  bernama sama; satu NAS tidak boleh punya dua pool aktif nama sama. Partial index (`WHERE deleted_at IS
  NULL`), sama pola dengan `bandwidth_profiles`.
- **Validasi 3 lapis**: IP valid + `range_end >= range_start`; gateway/range harus di dalam
  `network_address` (network..broadcast inklusif, sengaja lebih longgar dari `CidrRange`'s "usable host"
  yang VPN-tunnel-specific); overlap range antar pool **di NAS yang sama** ditolak (`CustomerIpPool::
  overlapsRange()` + `CustomerIpPoolService::overlapsExistingRange()`), range identik di NAS berbeda tetap
  diizinkan.
- **Gotcha nyata ditemukan dari pattern factory existing (bukan kode baru)**: `OltDeviceFactory` (v0.8.1)
  menaruh closure `tenant_id` SEBELUM `nas_id` di `definition()` — dikonfirmasi langsung menyebabkan bare
  `OltDevice::factory()->create()` (tanpa override `nas_id`) ERROR nyata, karena Laravel resolve attribute
  closure sesuai URUTAN array, bukan nama. `CustomerIpPoolFactory` dibuat dengan urutan yang benar (`nas_id`
  sebelum `tenant_id`, meniru `CustomerContactFactory` yang sudah benar) — tidak menyentuh bug existing di
  `OltDeviceFactory`, di luar scope, hanya dicatat.
- **Governance/sidebar checklist**: link sidebar ditambahkan tepat setelah Bandwidth Profile di section
  "Network" — per instruksi eksplisit supaya tidak mengulang insiden v0.14.1.
- **Regresi**: full suite 906/906 hijau (32 test baru khusus CustomerIpPool: 19 API + 13 Livewire), Pint
  clean (2 isu style ditemukan & diperbaiki otomatis).

## v0.14.1 — Bandwidth Profile (2026-08-27, merged + tagged)

**Catatan status**: branch `v0.14.1-bandwidth-profile` (dari `main` yang sudah include v0.9.2), sprint
pertama cluster baru "Profil Paket" (v0.14.0, 7 sub-versi, terinspirasi MixRadius V3.2) — implementasi dan
regresi selesai, sudah diverifikasi manual Agung lewat browser, merge `--no-ff` ke `develop` lalu `main`,
tag `v0.14.1` dibuat, di-push ke GitHub.

Fondasi cluster: tabel `bandwidth_profiles` (profil reusable upload/download min-max, disimpan Kbps
secara internal). Detail teknis lengkap ada di `docs/ROADMAP.md` bagian "v0.14.1" dan `CLAUDE.md`.

- **Konversi satuan Kbps/Mbps di layer form** — pemilih satuan di Livewire murni kenyamanan input, REST
  API selalu Kbps.
- **Partial unique index** `(tenant_id, name) WHERE deleted_at IS NULL` — nama yang sudah di-soft-delete
  bisa dipakai ulang.
- **2 bug nyata ditemukan & diperbaiki lewat test suite**: `formatKbps()`'s `rtrim($str, '0')` memakan
  digit signifikan bilangan bulat (`50000 Kbps` sempat tampil `"5 Mbps"`, bukan `"50 Mbps"`) — dihapus,
  tidak diperlukan sama sekali karena PHP tidak pernah menghasilkan padding trailing-zero; `Rule::unique()`
  tidak otomatis exclude baris soft-deleted (beda dari query Eloquent biasa) — diperbaiki dengan
  `->whereNull('deleted_at')` eksplisit di 4 tempat.
- **Governance note permanen ditambahkan ke CLAUDE.md**: NAS `test-x86-bajastu` adalah PRODUCTION (bukan
  environment uji coba meski namanya mengandung "test"), `ro-hotspot.bajastu.id` yang aman untuk testing —
  berlaku untuk seluruh cluster v0.14.x, krusial mulai v0.14.6 (RouterOS live-push).
- **Bug nyata ke-3, ditemukan lewat testing manual UI Agung**: 2 baris "10Mbps" aktif berdampingan lolos
  validasi unique — root cause BUKAN regresi fix soft-delete (dikonfirmasi lewat hex dump kolom `name`:
  satu baris punya trailing space `"10Mbps "`, byte-berbeda dari `"10Mbps"`, jadi memang bukan nilai yang
  sama di level DB). Akar masalah: tidak ada `trim()` di jalur create/update manapun. Diperbaiki dengan
  `trim()` di 5 titik (defense-in-depth): mutator `BandwidthProfile::name()`, `prepareForValidation()` di
  kedua FormRequest (Store/Update), dan trim eksplisit di `BandwidthProfileIndex`'s `createProfile()`/
  `updateProfile()` (validasi inline Livewire tidak lewat hook `prepareForValidation()`). Data dev
  dibersihkan (baris `id=3` yang terkontaminasi trailing space di-soft-delete, `id=4` yang bersih
  dipertahankan — menyimpang dari default "pertahankan yang tertua" karena baris tertua justru yang
  terkontaminasi). Diverifikasi ulang nyata lewat HTTPS live server (`curl` + Bearer token asli): duplikat
  dengan/tanpa trailing space sama-sama `422` setelah fix.
- **Konfirmasi eksplisit diminta & dibuktikan**: `trim()` di kelima titik hanya memotong spasi
  depan/belakang, TIDAK menyentuh spasi di tengah kata (`"15 Mbps"` tetap tersimpan `"15 Mbps"`, bukan
  `"15Mbps"`) — sudah benar sejak awal (semua 5 titik pakai `trim()` polos PHP, tidak ada
  `preg_replace`/`str_replace`), dibuktikan lewat 4 test baru, tidak ada perubahan kode yang diperlukan.
  Diverifikasi manual UI oleh Agung — LOLOS.
- **Regresi final**: 873/873 test hijau (26 test khusus BandwidthProfile: 17 awal + 5 fix duplikat + 4
  konfirmasi whitespace-tengah), Pint clean di semua file yang disentuh.

## v0.9.2.1 — Hotfix: Konflik AllowedIPs WireGuard, OLT LibreNMS down 2 hari (2026-08-27, merged + tagged)

**Tag patch `v0.9.2.1`** (4-segmen di atas `v0.9.2`, sama pola dengan tag `v0.3.0.1`) — bukan sprint fitur
baru bernomor, murni perbaikan insiden produksi mendesak, di luar alur sprint v0.14.x biasa (dari `main`,
terpisah dari branch `v0.14.1-bandwidth-profile` yang di-stash sementara selama fix ini dikerjakan). Detail
teknis lengkap ada di `CLAUDE.md` bagian "OLT AllowedIPs Conflict — Real Incident & Fix".

Root cause: `services.vpn.olt_management_subnet` (`10.168.100.0/24`) di-assign unconditional ke SEMUA akun
WireGuard NAS sejak v0.8.1 — WireGuard cuma izinkan 1 peer klaim 1 CIDR per interface, jadi NAS `ro-hotspot`
(tanpa OLT sama sekali) yang di-regenerate 24 Agustus mencuri klaim subnet dari NAS `test-x86-bajastu`
(yang benar-benar punya 3 OLT terdaftar) — ketiga OLT hilang dari monitoring LibreNMS selama ~2 hari
(2026-08-24 s/d 2026-08-27) tanpa terdeteksi sebagai bug WireGuard (sempat diduga firewall MikroTik).

- **Investigasi read-only dulu** — dikonfirmasi lewat log LibreNMS/dispatcher, SNMP manual, `wg show`
  lintas-3-node, timestamp RRD, dan korelasi presisi ke `vpn_accounts.created_at` sebelum satu baris kode
  pun diubah.
- **Fix**: `Nas::oltDevices()` (relasi baru) + `VpnProvisioningService::issueWireGuardCredentials()` sekarang
  cuma widen `AllowedIPs` untuk NAS yang benar-benar punya minimal 1 `OltDevice` terdaftar.
- **Eksekusi ke tunnel live dilakukan bertahap dengan safety net**: snapshot `wg show wg0 dump` disimpan
  sebagai rollback plan sebelum apa pun disentuh, fragment dikoreksi lewat mekanisme reconcile-loop
  otomatis yang sudah ada (BUKAN `wg syncconf` manual), diverifikasi tidak ada gangguan ke kedua tunnel
  (handshake tetap fresh, transfer counter tetap naik) sebelum dan sesudah.
- **Hasil**: ketiga OLT kembali `status=1` (UP) di LibreNMS dengan `last_polled` real-time, SNMP manual
  berhasil ke ketiganya, `librenms-dispatcher` berhenti melaporkan "Polling device unreachable".
- **Regresi**: 848/848 test hijau (termasuk test baru untuk skenario insiden nyata: config OLT subnet
  di-set global tapi NAS tanpa OLT harus tetap di-omit), Pint clean.

## v0.9.2 — CRUD Referrer, Portal Login & RBAC Two-Tier (2026-08-26, merged + tagged)

**Catatan status**: branch `v0.9.2-referrer-crud-portal-rbac` (dari `main` yang sudah include v0.9.1) —
implementasi dan regresi selesai, sudah diverifikasi manual Agung lewat browser, merge `--no-ff` ke
`develop` lalu `main`, tag `v0.9.2` dibuat, di-push ke GitHub.

CRUD Referrer (admin) + portal login self-service pertama untuk persona non-admin di codebase ini, plus
RBAC dua-tingkat (`superadmin`/`administrator`). Detail teknis lengkap ada di `docs/ROADMAP.md` bagian
"v0.9.2" dan `CLAUDE.md` bagian "Two-Tier Admin" + "CRUD Referrer, Portal Login & Cross-Persona Middleware".

- **RBAC**: `super_admin` di-rename in-place jadi `superadmin` (migrasi nyata, bukan cuma seeder — user
  existing otomatis ikut tanpa re-assignment), role baru `administrator` dengan permission operasional
  identik (beda cuma di kapabilitas manage role/permission masa depan, belum dibangun). Investigasi awal
  menemukan `super_admin` SUDAH berfungsi sebagai catch-all full-access role — dikonfirmasi ulang ke Agung
  sebelum lanjut (rename in-place, bukan tambah role catch-all kedua).
- **CRUD Referrer**: REST API (`ReferrerController`/`ReferrerService`) + Livewire `/referrers`. Create bisa
  sekalian generate akun login (password acak, ditampilkan SEKALI, TIDAK dikirim otomatis lewat WhatsApp)
  atau tanpa akun. Kolom `referrers.commission_rate` (deprecated) di-drop.
- **Portal login Referrer**: `/referrer/login` (HP+password, terpisah dari `/login` Fortify), guard `web`
  sama dengan admin. Portal scope minimal: profil, daftar referral, placeholder rekap komisi.
- **Middleware `admin.panel`/`referrer.portal`**: menutup celah "tidak ada yang blokir akses lintas-persona"
  yang ada sejak v0.1.0. Instruksi awal minta cek role Administrator/Superadmin hardcoded — kalau diikuti
  persis akan me-lockout 7 role staff lain dari seluruh panel admin; dikonfirmasi ulang ke Agung dan
  diperbaiki jadi cek "permission Spatie apa pun ATAU keanggotaan reseller_users aktif". Dua regresi nyata
  lagi ditemukan & diperbaiki lewat full test suite saat membangun cek ini.
**Fixed (ditemukan saat testing manual v0.9.2, digabung ke branch yang sama sebelum closure)**:
- **Root routing `/`** — masih route bawaan scaffold Laravel (`view('welcome')`), belum pernah diganti sejak
  v0.1.0. Sekarang: guest → redirect `/login`; user dengan akses admin panel (rule yang SAMA persis dengan
  `EnsureAdminPanelAccess::userHasAccess()`) → redirect `/dashboard`; Referrer murni (tanpa akses admin) →
  redirect langsung `/referrer-portal`, bukan `/dashboard` (supaya tidak kena 403 dulu baru redirect ulang).
  `welcome.blade.php` dihapus (dicek dulu tidak dipakai di tempat lain).
- **Logout UI admin panel** — route logout Fortify sudah ada & berfungsi sejak awal, tapi belum ada tombol
  di UI manapun. Ditambahkan dropdown profil (avatar inisial nama) di pojok kanan atas layout admin
  (`layouts/app.blade.php`), berisi nama user + tombol Logout.
- **Logout portal Referrer, gap nyata ditemukan saat membangun fix di atas**: route logout Fortify yang
  sudah dipakai portal Referrer sejak awal v0.9.2 SELALU redirect ke `/` (target global Fortify, tidak bisa
  dibedakan per-persona) — begitu root route baru berlaku, logout dari portal Referrer akan salah arah ke
  `/login` admin, bukan `/referrer/login`. Dibuat route logout khusus (`POST /referrer/logout`,
  `ReferrerLoginController::logout()`, mekanisme sama persis dengan Fortify tapi redirect eksplisit ke
  `/referrer/login`). Header portal juga diperbarui menampilkan nama Referrer yang login.
- **Regresi ditemukan & diperbaiki dari fix di atas sendiri**: `x-data="{ open: false }"` di dropdown profil
  baru bentrok literal dengan string yang sama dipakai test lain untuk menghitung baris di halaman CPE
  (`CpeDeviceShowPageTest`) — diganti jadi `profileMenuOpen` supaya unik. `ExampleTest` bawaan Laravel
  (`GET / harus 200`) diupdate mengikuti perilaku baru (sekarang redirect, bukan 200 statis).
- **Regresi**: 847/847 test hijau (5 test baru untuk root routing + logout), Pint clean. Diverifikasi nyata
  end-to-end lewat HTTPS dev server untuk seluruh alur: guest→login, admin login→root→dashboard,
  admin logout→root→login, referrer login→root→portal (dengan nama+tombol logout tampil benar di header),
  referrer logout→`/referrer/login`.

## v0.9.1 — Rename Agent → Referrer (2026-08-25, merged + tagged)

Rename fondasi sebelum masuk logic Commission (v0.9.0) — tabel/model `Agent` (ada sejak v0.2.0-v0.3.0,
sebenarnya merepresentasikan referral sales/internal) di-rename jadi `Referrer`, supaya nama "Agent" bebas
dipakai khusus untuk modul Token/Hotspot masa depan tanpa tabrakan. Detail teknis lengkap ada di
`docs/ROADMAP.md` bagian "v0.9.1 — Rename Agent → Referrer" dan `CLAUDE.md`.

- **Nama final "Referrer", bukan "Sales"** — dipilih setelah investigasi menemukan tabrakan nyata dengan
  `AgentType::Sales`/`RegistrationChannel::Sales`/role Spatie `sales_internal`/`sales_freelance` (semuanya
  tetap utuh, tidak disentuh).
- **Rename penuh**: model, enum (`AgentType`→`ReferrerType`, value case tetap sama), factory, seeder,
  API resource, widget dashboard (`TopAgents`→`TopReferrers`, label "Referrer Teratas"), tabel `agents`→
  `referrers` dan kolom FK terkait — semua lewat migrasi `Schema::rename()`/`renameColumn()` (data
  preserved, bukan drop+recreate).
- **Breaking API contract disengaja**: `referred_by_agent_id`→`referred_by_referrer_id` di
  `POST /api/v1/registrations` — diterima karena project masih pre-production, belum ada consumer
  eksternal.
- **Regresi**: 805/805 test hijau, Pint clean di semua file yang disentuh, re-grep "agent" case-insensitive
  setelah rename bersih (kecuali migrasi historis dan satu false positive "SNMP agent").

## v0.8.4 — Dialup Syslog & RADIUS Migration (2026-08-25)

Merge branch `v0.8.4-dialup-syslog` ke `develop` lalu `main`, tag `v0.8.4`
dibuat. Detail teknis lengkap ada di `docs/ROADMAP.md` bagian "v0.8.4 —
Dialup Syslog & RADIUS Migration" dan banyak bagian `CLAUDE.md` (lihat
daftar di ROADMAP.md). Regresi hijau di branch, `develop`, dan `main`.

Ringkasan singkat (lihat ROADMAP.md/CLAUDE.md untuk detail teknis penuh):
- **Fix infrastruktur**: SNAT per-NAS WireGuard (generalisasi block infra
  yang sebelumnya cuma setengah jadi), domain `boss.bajastu.id` + TLS
  (HTTPS pertama di proyek ini), refactor `VpnSyncRouteFragments`
  (hilangkan noise login RouterOS API per-menit, ganti file status
  shared-volume).
- **Syslog rsyslog→LibreNMS**: sidecar baru terima UDP:514 dari NAS
  MikroTik, teruskan ke LibreNMS. Empat bug nyata ditemukan & diperbaiki
  (termasuk topik RouterOS ternyata logika AND bukan OR). UI "Log" di
  Monitoring + REST API baru.
- **Migrasi RADIUS PPPoE VLAN 10**: 295 akun customer `ro-hotspot`
  dipindah dari local-secret ke `radcheck` BOSS App (`test-x86-bajastu`
  tidak disentuh sama sekali).
- **Riwayat Dialup di Detail CPE**: reaktivasi accounting SQL write
  FreeRADIUS (keputusan sadar, dikonfirmasi Agung — bukan bug fix),
  koneksi DB kedua ke `radius_db` (BOSS-009 compliant), diverifikasi
  nyata dengan data customer asli.
- **Backlog terbuka (belum dikerjakan, lihat ROADMAP.md untuk daftar
  lengkap)**: cutover penuh 295 akun (local secret `test-x86-bajastu`
  masih aktif untuk mayoritas), 3 akun pola menyimpang + 2 akun tanpa
  `customer_id` perlu penanganan manual, `Acct-Interim-Interval` belum
  dikonfigurasi, rule firewall router produksi #8 (`connection-state=
  invalid`), syslog OLT belum diriset, UX form OLT community
  auto-generate.

## v0.8.3 — Dashboard Monitoring (v0.8.2) + RX Power History, Custom Range & API (v0.8.3) (2026-08-24)

**Catatan penting**: tag ini mencakup DUA versi roadmap sekaligus, v0.8.2
DAN v0.8.3 — deviasi eksplisit dari BOSS-002, sama pola dengan v0.8.0-v0.8.1
sebelumnya. Keduanya dikerjakan berurutan dalam satu branch/sesi panjang
(`v0.8.2-monitoring-fixes`) alih-alih dua branch terpisah; splitting tag
setelah fakta tidak akan mencerminkan bagaimana kerjanya sesungguhnya
berjalan. Merge branch `v0.8.2-monitoring-fixes` ke `develop` lalu `main`,
tag `v0.8.3` dibuat di `main`. Regresi 776/776 hijau di branch, `develop`,
dan `main`. Detail teknis lengkap ada di `docs/ROADMAP.md` bagian
"v0.8.2-v0.8.3 — Dashboard Monitoring, RX Power History, Custom Range &
API" dan banyak bagian `CLAUDE.md` (lihat daftar di ROADMAP.md).

Ringkasan singkat (lihat ROADMAP.md/CLAUDE.md untuk detail teknis penuh):
- **v0.8.2 Dashboard Monitoring**: `LibreNmsService` (hybrid REST API +
  `rrdtool xport`, LibreNMS versi ini tidak punya endpoint JSON untuk
  traffic history), device list + traffic graph di `/monitoring`,
  Add/Edit/Remove device manual (mutating call pertama ke LibreNMS di
  codebase ini), self-monitoring host (SNMP) dan container
  (`docker-socket-proxy`, read-only) dikelompokkan visual VPN/LibreNMS/
  BOSS App Core/Lainnya.
- **v0.8.3 RX Power History, Custom Range, API**: riwayat RX Power
  terjadwal di Detail CPE dengan tab Custom Range (dipakai ulang di 3
  modal riwayat lewat satu trait + satu partial bersama), REST API baru
  `/api/v1/monitoring/*` + `/api/v1/cpe-devices/{id}/signal-history`
  sebagai fondasi integrasi bot WhatsApp masa depan.
- **Dua bug infrastruktur nyata ditemukan & diperbaiki**: (1) crash
  `WhatsappQueueNames` di setiap eksekusi — kemungkinan besar menghentikan
  total pengiriman WhatsApp selama bug ini ada, plus `~12GB` log yang tidak
  pernah dirotasi (`LOG_STACK` sekarang `daily`); (2) 500 nyata di Custom
  Range Device/Traffic History — dua bug bertumpuk (`diffInSeconds()`
  negatif membalik jendela `rrdtool`, plus file log root-owned
  mengeskalasi kegagalan-anggun jadi 500 mentah) — diperbaiki keduanya,
  plus loop self-healing permission `/tmp`+`storage/logs` di semua
  container PHP.
- **Backlog terbuka (belum dikerjakan)**: root cause pasti drift
  permission `/tmp` masih pertanyaan terbuka (self-healing sudah bekerja,
  tapi mekanisme drift-nya sendiri belum sepenuhnya dipastikan); riset
  syslog sudah selesai tapi belum diimplementasikan (butuh keputusan
  sensitif-produksi terpisah); audit "API wajib di semua fitur" (BOSS-006)
  masih menunggu keputusan terpisah.

## v0.8.1 — LibreNMS Monitoring, OLT Credential Registry & Dynamic Routing (2026-08-21)

Merge branch `v0.8.1-librenms-install` ke `develop` (`e47a43f`) lalu
`main` (`c321cfa`), tag `v0.8.1` dibuat. Detail teknis lengkap ada di
`docs/ROADMAP.md` bagian "v0.8.0-v0.8.1 — LibreNMS Install & OLT
Onboarding" dan `CLAUDE.md` bagian "WireGuard /30 Per-NAS Tunnel Blocks",
"OSPF Dynamic Routing", "Fragment+Reconcile Routing", "LibreNMS OLT
Onboarding".

Ringkasan singkat (lihat ROADMAP.md/CLAUDE.md untuk detail teknis penuh):
- **LibreNMS terinstall**: router `test-x86-bajastu` + 3 OLT real (ZTE
  C300, HSGQ-E04ID/CILEG, HSGQ-G02ID/BUMIREJA) ter-onboard dengan bukti
  polling data nyata (uptime, port GPON, `last_polled` aktif).
- **OLT Credential Registry** (modul baru): `olt_manufacturers`/
  `olt_models`/`olt_devices`, plus 3 addendum bug fix (konflik DataTables+
  Livewire DOM-morph, delete master data dengan referential integrity,
  toggle show/hide password).
- **Redesign addressing WireGuard**: dari satu gateway `/32` bersama
  semua NAS ke blok `/30` sticky per-NAS.
- **Routing dinamis — dua pendekatan dicoba**: OSPF (FRRouting) dibangun
  penuh dan terbukti bekerja nyata (adjacency full-mesh, bertahan lewat
  auto-switch sungguhan), lalu **dinonaktifkan secara sengaja** (kompleksitas
  operasional tidak sepadan untuk skala satu host saat ini — kode disimpan
  sebagai referensi). Digantikan **fragment+reconcile**: BOSS App menulis
  fragment rute per-NAS berdasarkan node aktif sungguhan, 5 container
  consumer baca+apply lewat polling loop sederhana.
- **Root cause ganda ditemukan untuk kegagalan SNMP OLT**: (1) firewall
  router (rule `drop connection-state=invalid`, dibuktikan lewat tes
  darurat terkontrol — firewall dimatikan sementara, langsung berhasil,
  lalu dikembalikan), dan (2) kredensial SNMP salah (community
  auto-generated vs. community asli device — dikoreksi, SNMP langsung
  jalan ke ketiga OLT).
- **Known gaps terbuka (backlog eksplisit, bukan dilupakan)**: fix
  permanen firewall rule `drop connection-state=invalid` (paling
  prioritas — firewall sudah dikembalikan ke kondisi semula, belum ada
  exception permanen untuk traffic BOSS App); UX form OLT Credential
  Registry (auto-generate community SNMP menimpa nilai yang seharusnya
  diisi manual untuk OLT lama); auto-switch flapping saat firewall
  dimatikan sementara (belum diinvestigasi); OSPF sebagai referensi masa
  depan (layak dipertimbangkan lagi hanya kalau node VPN pindah ke server
  fisik terpisah).

## v0.7.7 — GenieACS Testing Refinements (2026-08-20)

Merge branch `v0.7.x-testing-refinements` ke `develop` lalu `main`, tag
`v0.7.7` dibuat. Sesi verifikasi komprehensif yang dijanjikan di catatan
v0.7.3-v0.7.6 sebelumnya, sekaligus refinement/fitur baru yang ditemukan
perlu selama proses itu. Detail teknis lengkap dan alasan tiap keputusan
ada di `docs/ROADMAP.md` bagian "Branch v0.7.x-testing-refinements" dan
`CLAUDE.md` bagian "GenieACS Testing Refinements & Status Sync Redesign".

Ringkasan singkat (lihat ROADMAP.md/CLAUDE.md untuk detail teknis penuh):
- **Verifikasi nyata**: v0.7.3 Connection Request terbukti jalan (5/5 ZTE +
  8/8 Huawei via `nc -zv` + `informEvent="6 CONNECTION REQUEST"` di log
  genieacs-cwmp); v0.7.4 Ganti WiFi dan v0.7.5 Auto-Provisioning
  terverifikasi end-to-end ke device pelanggan asli (Natofik,
  `ZICG298E1389`), SSID diubah lalu direvert, keduanya terkonfirmasi lewat
  periodic inform sungguhan.
- **Fitur baru**: status Online/Offline dirombak dari router-ping jadi
  hybrid GenieACS `_lastInform`+`connection_request` (`RouterOsGateway::
  pingHost()` tetap ada, cuma tidak dipakai lagi di jalur ini); DataTables
  UI + halaman Detail terpisah untuk `/cpe-devices`; Remove/Ganti Modem;
  Cek Status Device (self-service diagnostic 4-tahap); auto-matching
  legacy device berkelanjutan (`cpe:auto-match-legacy-devices`); resolusi
  MAC via `pppoeMac` + multi-WAN index dinamis.
- **Data**: import penuh 561 customer MixRadius (2 gagal, NIK bentrok —
  belum diselidiki), NIK encryption, CID auto-generate.
- **Infrastruktur**: preset default GenieACS baru (auto-refresh terjadwal
  SSID/password/MAC/UpTime/Connected Hosts), DHCP Option 43 (infra,
  membawa ~70 device baru ke GenieACS), fix `MikrotikScriptGenerator`
  (`comment=` di semua baris `add`, konfirmasi format CIDR `/32` bukan bug
  kita).
- **PPPoE (`radcheck`) provisioning + API/otorisasi teknisi-bot** —
  dikonfirmasi eksplisit di luar scope v0.7.5, diberi nomor **v0.12.0**.
- **Known gaps terbuka**: 2 customer gagal import; ~20-an kombinasi vendor
  kecil belum ada RX Power; verifikasi UI browser v0.7.3-v0.7.6 belum
  pernah dicoba Agung langsung.

## v0.7.6 — GenieACS Connected Clients (dengan histori)

Sub-sprint keenam cluster v0.7.0. Baca object TR-069 `LANDevice.{i}.
Hosts.Host.{n}` (client yang terhubung ke WiFi/LAN CPE) — **histori, bukan
snapshot**: satu baris per `(cpe_device_id, mac_address)` di
`cpe_connected_hosts`, tidak pernah satu baris per poll (menghindari tabel
membengkak tak terkendali). `first_seen_at` cuma diisi sekali; `last_seen_at`
di-update tiap MAC itu masih muncul; `is_active` jadi `false` (baris
**tidak pernah dihapus**) begitu MAC yang sebelumnya tercatat tidak muncul
lagi di satu poll — `hostname`/`ip_address` hanya ditimpa kalau poll saat
itu punya nilai baru, supaya device yang sesaat melapor `HostName` kosong
tidak menghapus nama yang sudah diketahui.

- **`App\Services\Network\CpeConnectedHostsService::syncFromGenieAcs()`**
  — baca data yang **sudah tersimpan** di GenieACS, tidak pernah memicu
  `refreshObject`/Connection Request sendiri (sama posture seperti
  discovery v0.7.4/v0.7.5). Command terjadwal
  `cpe:sync-connected-hosts` (5 menit, pola sama persis `cpe:reconcile`
  v0.7.1) memanggilnya untuk tiap `CpeDevice` berstatus `online`,
  per-device best-effort — satu device gagal tidak menghentikan yang
  lain.
- **Field standar `Active`/`HostName`/`IPAddress`/`MACAddress`
  dikonfirmasi ada di DUA vendor berbeda**, bukan diasumsikan dari satu
  device saja: ZTE F663NV3.1 (5 host tercatat, `HostName` terisi di
  semuanya — tidak kosong seperti dugaan awal) DAN Huawei EG8141A5 (2
  host, plus field vendor-spesifik `X_HW_*` yang tidak ada di ZTE).
  Field-field standar itulah yang jadi basis parsing generik lintas
  vendor.
- **Nomor instance `Host.{n}` TERBUKTI tidak stabil/tidak berurutan di
  hardware nyata** — ZTE melaporkan indeks `7/10/11/67/68`, Huawei
  melaporkan `1/2`. `mac_address`, bukan `{n}`, adalah satu-satunya kunci
  identitas yang aman (sesuai unique constraint tabel ini).
- **API**: `GET /cpe-devices/{id}/connected-hosts` (+`?active_only=true`),
  read-only murni — tidak ada endpoint yang memicu sync apa pun.
- **UI Livewire**: tombol "Client" baru di `/cpe-devices`, modal tabel
  host dengan toggle "aktif saja" dan badge visual aktif/tidak aktif.
- **Temuan sampingan di luar scope sprint ini, dicatat buat sesi
  verifikasi nanti**: tree GenieACS milik Huawei EG8141A5 ternyata sudah
  jauh lebih lengkap dari investigasi v0.7.3/v0.7.4 terakhir (dulu cuma 8
  parameter, sekarang ribuan termasuk `WLANConfiguration` dan `Hosts`) —
  bisa jadi sinyal Connection Request v0.7.3 sebenarnya sudah jalan,
  belum dikonfirmasi, tidak dikejar lebih jauh sesuai arahan.
- **Test**: 13 test baru (6 service, 1 command, 4 API, 2 Livewire) — full
  regression 404 test di repo tetap hijau.

## v0.7.5 — GenieACS Auto-Provisioning (SSID/Password saja)

Sub-sprint kelima cluster v0.7.0. Scope dipersempit dari rencana awal
setelah verifikasi: **PPPoE (username/password RADIUS) TIDAK termasuk**
— kredensial itu ternyata tidak tersimpan di alur instalasi mana pun
(`work_order_devices` cuma MAC/serial, tidak ada link balik
`radcheck`→work order). Scope jadi SSID/password WiFi saja, reuse penuh
`App\Services\Network\CpeActionService` (v0.7.4).

- **Tidak ada mekanisme input teknisi sama sekali** — WhatsApp bot masih
  outbound-only (v0.4.0), Mobile App belum dibangun (v0.11.0 backlog).
  v0.7.5 karena itu terpaksa mencakup jalur input CS/admin manual
  (`PATCH /work-orders/{id}/devices/{device}/provisioning` — partial
  update sungguhan, isi SSID sekarang password menyusul tanpa saling
  menghapus — plus halaman `App\Livewire\Installation\WorkOrderShow`,
  Livewire pertama untuk modul Installation sejak v0.5.0) sebagai
  **bridge sementara**, ditandai eksplisit di kode/docs bukan UI teknisi
  final.
- **`App\Services\Network\CpeBindingService::provisionWifiIfPending()`**
  — hook baru dipanggil dari DUA titik: `bindFromWorkOrder()` (binding
  langsung online) dan `reconcilePending()` (job terjadwal berhasil
  match). `cpe_devices.wifi_provisioned_at` jadi guard anti-duplikat,
  hanya ke-set kalau push benar-benar `delivered` — **tidak ada retry
  otomatis** kalau gagal, CS perlu push manual lewat tombol "Ganti WiFi"
  v0.7.4.
- **Tidak ada actor manusia untuk aksi auto-provisioning** —
  `cpe_action_logs.performed_by` sengaja dijadikan nullable (dikonfirmasi
  Agung: lebih jujur daripada user sistem palsu), `parameters.
  triggered_by` (`auto_provisioning_binding`/`auto_provisioning_
  reconciliation`) bedain sumbernya, UI/API menampilkan **"Sistem
  (auto-provisioning)"**.
- **Test**: 17 test baru — full regression 391 test tetap hijau.

## v0.7.4 — GenieACS Remote Actions (Reboot + WiFi SSID/Password)

Sub-sprint keempat cluster v0.7.0. **Dibangun sengaja dalam mode "tidak
instan"** — keputusan sadar Agung saat planning: tidak menunggu v0.7.3
(Connection Request routing) terverifikasi dulu, karena task
queue+audit log ini tetap berguna dan benar terlepas dari itu. Setiap
aksi SELALU mencoba `connection_request` GenieACS juga (harmless kalau
gagal, gratis kalau kebetulan berhasil) — **tidak perlu perubahan kode
sama sekali** begitu v0.7.3 terbukti jalan; instant-push otomatis aktif
dengan sendirinya lewat mekanisme yang sudah ada sejak hari pertama
sprint ini (`GenieAcsClientService::sendTask()`'s default
`connectionRequest=true`).

- **`cpe_action_logs`** (tenant/reseller-scoped, pola sama persis dengan
  `whatsapp_message_logs`): `cpe_device_id`, `performed_by`,
  `action_type` (`reboot`/`set_ssid`/`set_password`), `parameters` (json,
  password TIDAK PERNAH plaintext — lihat di bawah), `genieacs_task_id`,
  `status` (`queued`/`delivered`/`failed`), `failed_reason`,
  `completed_at`.
- **`App\Services\Network\CpeActionService`** — `reboot()`/
  `setWifiCredentials()`: tulis log dulu (status `queued`) SEBELUM
  mencoba apa pun ke GenieACS, supaya jejak audit selalu ada walau
  langkah berikutnya gagal total. `status=delivered` berarti task
  berhasil masuk antrean `genieacs-nbi` (dokumen task nyata dengan
  `_id`) — **bukan** konfirmasi perangkat sudah menjalankannya, BOSS App
  tidak punya cara mengetahui itu sprint ini. `status=failed` HANYA untuk
  kegagalan enqueue itu sendiri (device belum punya `genieacs_device_id`,
  mapping parameter tidak ada, atau GenieACS menolak request) — kegagalan
  `connection_request` semata (device sedang tidak reachable) tetap
  `delivered`, sesuai constraint desain resmi.
- **`GenieAcsClientService::sendTask()`** (baru) — general-purpose task
  enqueue, selalu menyertakan `?connection_request` secara default.
  `->throw()` cuma trigger di kegagalan HTTP nyata (4xx/5xx dari
  genieacs-nbi), bukan di reason-phrase "Device is offline" yang tetap
  HTTP 202 dengan task `_id` valid (perilaku nyata GenieACS, dikonfirmasi
  manual saat investigasi v0.7.3).
- **`cpe_parameter_maps` diperluas**: `wifi_ssid`/`wifi_password` untuk
  ZTE F663NV3.1 (`oui=F86CE1`, `product_class=F663NV3a`).
  `wifi_ssid` → `WLANConfiguration.1.SSID`, **verified** (nilai nyata
  `'RUMAHVIA'` terbaca dari tree tersimpan device, `_writable=true`).
  `wifi_password` → `WLANConfiguration.1.KeyPassphrase`, path
  ada+`_writable=true` tapi **sengaja TIDAK ditandai verified** — device
  selalu mengembalikan string kosong untuk field password saat dibaca
  (perilaku keamanan CPE yang umum, bukan gap discovery), jadi tidak ada
  nilai nyata untuk dicocokkan, dan belum ada percobaan
  `setParameterValues` nyata yang dikonfirmasi berhasil.
- **Password tidak pernah plaintext di `cpe_action_logs`** — hanya
  `password_changed: true` + `new_password_fingerprint` (SHA-256, sengaja
  tanpa salt supaya tetap bisa dibandingkan "apakah sama dengan
  perubahan sebelumnya"; kredensial asli cuma pernah ada di perangkat/
  GenieACS, tabel ini bukan credential store). Kalau SSID dan password
  diubah bersamaan, keduanya dikirim sebagai SATU task GenieACS
  (`setParameterValues` dengan 2 entry), bukan dua task terpisah.
- **API**: `POST /cpe-devices/{id}/actions/reboot`,
  `POST /cpe-devices/{id}/actions/wifi` (ssid/password opsional, minimal
  satu wajib), `GET /cpe-devices/{id}/actions`. Otorisasi lewat
  `CpeDevicePolicy::manage()` (permission `cpe_devices.manage` baru, atau
  membership `reseller_users` aktif — owner ATAU staff — untuk device
  reseller sendiri, pola sama `nas`/`odps`).
- **UI Livewire** (`/cpe-devices`): tombol Reboot (`wire:confirm` — pesan
  jelas soal pelanggan terputus sebentar) dan modal Ganti WiFi
  (`wire:confirm` di tombol submit — pesan soal perangkat pelanggan
  mungkin perlu connect ulang), plus modal Riwayat Aksi. Pesan hasil
  SELALU jujur ("perintah terkirim, akan diterapkan saat perangkat
  terhubung berikutnya") — tidak pernah "berhasil reboot"/kata yang
  menyiratkan eksekusi instan sudah dikonfirmasi.
- **Test**: 24 test baru (9 `CpeActionServiceTest`, 8
  `CpeDeviceActionApiTest`, 7 tambahan di `CpeDeviceIndexLivewireTest` —
  termasuk regression test eksplisit yang mengecek pesan hasil TIDAK
  pernah mengandung kata "berhasil") — full regression 374 test di repo
  tetap hijau.

## v0.7.3 — GenieACS Connection Request Routing (implementasi selesai — verifikasi akhir PENDING)

Sub-sprint ketiga cluster v0.7.0. **Status jujur**: implementasi inti selesai
dan tiga bug infrastruktur nyata ditemukan+diperbaiki sepanjang sprint ini,
tapi **retry TCP connectivity + Connection Request end-to-end setelah
perbaikan terakhir belum pernah dijalankan ulang dan dikonfirmasi sukses**.
Agung memutuskan sadar untuk lanjut ke v0.7.4 sebelum retest terakhir ini
dilakukan — ini bukan klaim bahwa fitur ini sudah terbukti jalan.

- **Dibangun**: kolom `nas.tr069_management_subnet` (subnet manajemen TR-069
  milik NAS, mis. `10.1.0.0/20`), static boss-network IP untuk
  `genieacs-cwmp`/`genieacs-nbi` (`GENIEACS_CWMP_INTERNAL_IP`/
  `GENIEACS_NBI_INTERNAL_IP`), widen WireGuard `AllowedIPs` (server + router)
  dan firewall exception baru di `docker/wireguard/entrypoint.sh` (scoped ke
  IP genieacs-cwmp/nbi + `tr069_management_subnet`, tidak melebar ke
  `boss-network` secara umum).
- **Perbaikan `MikrotikScriptGenerator`/`VpnScriptService`** (dilakukan
  setelah tag awal dipertimbangkan, sebelum commit final sprint ini): route
  balik sekarang dihasilkan per-service (FreeRADIUS + GenieACS NBI + GenieACS
  CWMP, masing-masing `/32` + entry `allowed-address` sendiri) lewat
  `$reverseRouteTargets`, bukan hardcode satu service (FreeRADIUS) saja
  seperti cut pertama. Route subnet-utuh-lewat-tunnel (`boss-vpn-tr069-route`)
  **dihapus total** dari template — terbukti mati di router nyata karena
  connected route ke subnet lokal NAS sendiri selalu menang.
- **Tiga bug nyata ditemukan+diperbaiki sepanjang sprint ini**:
  1. **Rotasi private key WireGuard tak disadari** — "Cabut & Generate Ulang"
     menghasilkan keypair baru (bukan reuse in-place, private key WireGuard
     memang tidak pernah disimpan BOSS App), sempat disalahartikan sebagai
     "tunnel putus" padahal memang perilaku desain yang benar.
  2. **Route balik tidak lengkap** — cut pertama cuma menyertakan SATU route
     ke seluruh `tr069_management_subnet`, terbukti mati (lihat di atas).
     Diganti per-service `/32`, pola sama seperti route FreeRADIUS yang sudah
     terbukti jalan sejak v0.6.2/v0.6.3.
  3. **MASQUERADE vs `allowed-address` tidak sinkron** — ditemukan lewat
     inspeksi langsung state live container `wireguard-node3` (`wg show`,
     `iptables -t nat -L POSTROUTING`), bukan tebakan: traffic GenieACS
     NBI/CWMP di-MASQUERADE oleh `docker/wireguard/entrypoint.sh` ke IP
     tunnel node itu sendiri (reserved `.1` dari `subnet_cidr`, lihat
     `App\Support\CidrRange::gatewayAddress()`) sebelum sampai ke router —
     `allowed-address` peer WireGuard di router HARUS mencantumkan IP ini
     sebagai source yang diterima, kalau tidak paket didrop di layer kripto
     WireGuard sebelum sempat diproses RouterOS sama sekali. Parameter baru
     `$vpnNodeTunnelIp` di `wireGuardScript()` menutup celah ini.
- **Test**: 3 test baru di `MikrotikScriptGeneratorTest`, 1 test end-to-end
  baru di `VpnScriptGeneratorLivewireTest`, 2 test baru di `CidrRangeTest` —
  full regression 350 test lain di repo tetap hijau, dikonfirmasi ulang dari
  state final branch.
- **BELUM DIKONFIRMASI — jangan andalkan fitur ini di v0.7.4 sebelum ini
  diverifikasi ulang**: task `refreshObject` untuk kedua device real masih
  antre di GenieACS, retry pasca-fix #3 di atas belum pernah dijalankan:
  - Huawei EG8141A5 (`00259E-EG8141A5-48575443796B91A7`) — task
    `6a7897028f1edd3ee0656c81`
  - ZTE F663NV3a (`F86CE1-F663NV3a-ZICG296C2E7B`) — task
    `6a789984a542ad1c34df1865`

  TODO wajib sebelum v0.7.4 membangun apa pun di atas fitur ini: jalankan
  ulang `nc -zv` dari container `genieacs-nbi` ke kedua device (port 7547
  dan 58000) dan retry kedua task di atas, buktikan Connection Request
  benar-benar sampai ke device (bukan cuma tunnel WireGuard yang handshake).

## v0.7.2 — GenieACS Vendor Parameter Mapping + RX/TX Power

Sub-sprint kedua cluster v0.7.0. `cpe_parameter_maps` (platform-level, key
`oui`+`product_class`+`parameter_key`) memetakan path parameter TR-069 per
vendor/model ke nilai dunia-nyata lewat `ParameterConversionService`
(`raw`/`linear`/`sff8472_optical_log10`), diresolve untuk device nyata lewat
`CpeParameterResolverService`. CRUD API + endpoint `verify` (menandai
terverifikasi hanya lewat aksi eksplisit) + `resolve` (pembuktian
end-to-end) + UI Livewire `/cpe-parameter-maps` dengan panel "Tes Resolve"
langsung terhadap device live.

- **Formula `sff8472_optical_log10` diverifikasi nyata**, bukan cuma dari
  riset komunitas — terhadap ONT ZTE F663NV3.1
  (`F86CE1-F663NV3a-ZICG296C2E7B`) yang benar-benar connect. Empat field DDM
  optik standar SFF-8472 di object yang sama (`BiasCurrent`/`RXPower`/
  `TXPower`/`SupplyVottage`/`TransceiverTemperature`) semuanya mendarat di
  nilai dunia-nyata yang masuk akal di bawah skala yang sama — bukan cuma
  RX power sendirian yang dicocokkan. Hasil: RX -28.24 dBm, TX 2.33 dBm.
  Raw value 0 sengaja di-reject (`InvalidArgumentException`), bukan
  didiamkan jadi `-INF`.
- **Bug infrastruktur kritis ditemukan & diperbaiki**: proxy
  `boss-nginx` → `genieacs-cwmp` yang sejak v0.7.1 masih level HTTP
  (`proxy_pass` tanpa `upstream keepalive`) membuat SEMUA Digest auth gagal
  tanpa terkecuali, terlepas dari device/kredensial apa pun — GenieACS
  mengikat nonce challenge ke socket TCP tertentu, sedangkan nginx membuka
  koneksi backend baru tiap request. Ditemukan lewat investigasi penuh
  (`tcpdump` capture device nyata + rekomputasi independen algoritma MD5
  Digest-response GenieACS untuk membuktikan kredensial sudah benar sebelum
  mencari akar masalah lain). Diperbaiki dengan proxy TCP murni (`stream {}`
  module nginx, bukan `http {}`) — lihat CLAUDE.md "GenieACS Core &
  TR-069 CWMP proxying gotcha (v0.7.2)". Tanpa fix ini tidak ada satu device
  pun yang bisa sukses connect lewat auth apa pun.
- **Operasional, dibundel di commit ini**: timezone host + seluruh
  22 container diset ke `Asia/Jakarta` (host `timedatectl`,
  `TZ` env + bind-mount `/etc/localtime`/`/etc/timezone`/`zoneinfo` di
  `docker-compose.yml`) — perubahan operasional terpisah dari scope
  v0.7.2, dibundel di sini karena sudah live sejak sebelum sprint ini
  ditutup dan perlu masuk git (BOSS-001).
- **Test**: 20 test baru (formula konversi, resolver dengan `Http::fake`,
  API/policy termasuk aturan "edit definisi menurunkan status verifikasi")
  — semuanya lulus, ditambah full regression 344 test lain di repo tetap
  hijau, dikonfirmasi ulang dari state final branch (bukan angka lama).
- **Known follow-up, BUKAN bagian selesai sprint ini** (lihat
  `docs/ROADMAP.md` untuk detail lengkap): (1) backfill 400+ modem existing
  butuh kolom legacy customer ID baru di `customers` (belum ada sama
  sekali) dan strategi MAC→SerialNumber lewat GenieACS cuma jalan kalau ada
  preset eksplisit (`db.presets` kosong di instance ini); (2) Connection
  Request/refresh on-demand untuk v0.7.3 belum bisa jalan — tunnel VPN
  `test-x86-bajastu` belum pernah handshake, firewall hub-and-spoke v0.6.2
  sengaja dikunci ke satu tujuan FreeRADIUS saja, jaringan ZTE belum punya
  tunnel sama sekali.

**Amendment pasca-tag v0.7.2 (ditemukan saat investigasi v0.7.3, dua klaim
follow-up di atas ternyata salah)**: tunnel WireGuard `test-x86-bajastu`
**tidak pernah mati** — klaim "tidak pernah handshake" berasal dari
mengecek node WireGuard yang salah (`wireguard`/node-1, padahal
`vpn_accounts` NAS ini di-assign ke `vpn-node-2`); dicek ulang di node
yang benar, handshake aktif dengan trafik nyata. Akar masalah Connection
Request sebenarnya ada di `AllowedIPs` WireGuard (cryptokey routing,
dikunci ke `172.28.0.10/32` di kedua ujung), bukan tunnel mati. Juga:
**tidak ada "jaringan ZTE" terpisah** — dicek langsung ke RouterOS API
`test-x86-bajastu` (port API custom, bukan default 8728), device Huawei
(`10.1.12.87`) dan ZTE (`10.1.13.229`) sama-sama lease DHCP aktif dari
satu DHCP server yang sama (`dhcp2`, pool `10.1.0.0/20`) di router yang
sama — satu NAS, satu subnet manajemen, bukan dua lokasi. Lihat entry
v0.7.3 di bawah untuk implementasi perbaikan yang sebenarnya dibutuhkan.

## v0.7.1 — GenieACS Core (pembuka cluster v0.7.0)

Sub-sprint pertama cluster v0.7.0 (GenieACS/TR-069 CPE Management), dipecah
jadi v0.7.1-v0.7.4 sama pola dengan v0.6.0 → v0.6.1-v0.6.5 (lihat
`docs/ROADMAP.md`). BOSS-002 relaxed untuk cluster ini.

- **Deploy stack GenieACS + MongoDB**: 4 container baru
  (`genieacs-cwmp`/`genieacs-nbi`/`genieacs-fs`/`genieacs-ui`, di-build dari
  `docker/genieacs/Dockerfile` — npm install, tidak ada image resmi, sama
  alasan seperti freeradius/openvpn/wireguard/l2tp) + `mongo:8.0` sebagai
  datastore terpisah (BOSS-009: tidak pernah `boss_db`/`radius_db`).
  `genieacs-nbi` **tidak punya host port sama sekali** — hanya reachable
  container-to-container lewat `boss-network`, karena NBI tidak punya
  autentikasi bawaan sendiri (isolasi jaringan adalah lapisan keamanan
  utamanya). `genieacs-cwmp` (port 7547, tempat ONT/CPE pelanggan connect)
  justru harus publik — difronting `boss-nginx` (reverse proxy HTTP) alih-
  alih expose port TR-069 mentah langsung, per keputusan yang dikunci saat
  planning.
- **Bentuk respons NBI diverifikasi nyata, bukan diasumsikan dari
  dokumentasi resmi** (yang tidak memberi contoh JSON lengkap) — SOAP
  Inform mentah dikirim langsung ke `genieacs-cwmp` yang hidup, hasilnya
  dibedah: `_id` formatnya persis `OUI-ProductClass-SerialNumber`, tiap
  parameter TR-069 muncul sebagai object bersarang dengan field `_value`,
  dan `_deviceId` (Manufacturer/OUI/ProductClass/SerialNumber langsung dari
  struct DeviceId milik RPC Inform) ternyata tersedia independen dari root
  TR-098/TR-181 apa pun yang dipakai device. `genieacs-sim` (simulator
  resmi project GenieACS) dicoba dulu sesuai arahan, tapi paketnya (v0.9.0
  di npm) menyasar Node 6.x — dependensi native `libxmljs` gagal build di
  toolchain modern. Diganti SOAP Inform manual, cukup untuk kebutuhan
  verifikasi sprint ini.
- **Penyimpangan dari spec awal**: rencana awal menyebut MAC address
  "biasanya paling reliable" untuk mencocokkan device hasil scan teknisi ke
  device GenieACS. Verifikasi nyata di atas membuktikan sebaliknya — MAC
  tidak punya path parameter TR-069 yang sama di semua vendor (baru
  dipetakan per-vendor di v0.7.2), sedangkan `_deviceId._SerialNumber`
  selalu tersedia dari setiap Inform RPC (field wajib TR-069, bukan
  parameter opsional). `CpeBindingService` karena itu mencocokkan lewat
  **serial number**, bukan MAC.
- **Auto-binding otomatis dari Installation**: hook baru di
  `WorkOrderService::complete()` memanggil
  `CpeBindingService::bindFromWorkOrder()` — best-effort (catch + log,
  tidak pernah menggagalkan penyelesaian work order itu sendiri, pola sama
  dengan `WhatsappGatewayService::buildAndQueue()`). Device yang belum
  pernah inform ke GenieACS sama sekali saat binding **tidak gagal keras**
  — baris `cpe_devices` tetap dibuat dengan `genieacs_device_id` null dan
  `status = pending_first_connect`.
- **Reconciliation job terjadwal** (`ReconcileCpeDevices`, `everyFiveMinutes()`):
  mencocokkan ulang device `pending_first_connect` terhadap GenieACS
  berdasarkan serial number setiap kali dijalankan, untuk kasus umum device
  di-scan/di-bind sebelum online pertama kalinya.
- **Fallback TR-098 → TR-181**: `GenieAcsClientService::getStandardIdentity()`
  mencoba root `InternetGatewayDevice.DeviceInfo.*` dulu, baru
  `Device.DeviceInfo.*` kalau kosong — root mana yang berhasil disimpan ke
  `cpe_devices.tr069_root` supaya query parameter berikutnya (v0.7.2+)
  tidak perlu menebak ulang.
- **API read-only**: `GET /cpe-devices`, `GET /cpe-devices/{id}` — sengaja
  tidak ada endpoint create/update/delete, binding selalu otomatis lewat
  `CpeBindingService`, bukan input admin manual.
- **UI Livewire read-only** (`/cpe-devices`, "Perangkat CPE" di sidebar
  Network): list device reseller-scoped, kolom customer/manufacturer-model/
  serial/status/last inform. Belum ada tombol aksi apa pun (reboot/ganti
  SSID itu scope v0.7.3).
- **Test**: 11 test baru (binding otomatis saat work order completed,
  device belum pernah inform tidak gagal keras, reconciliation job,
  isolasi reseller di API + UI, fallback TR-098/TR-181) — semuanya lulus,
  ditambah full regression 324 test lain di repo tetap hijau.

## v0.6.5 — Dynamic Virtual Server & CoA (penutup v0.6.0)

Sub-sprint terakhir cluster v0.6.0 (FreeRADIUS Integration).

- **Dynamic per-NAS virtual server FreeRADIUS**: `FreeradiusVirtualServerService`
  menulis 2 file per NAS (`listen/nas-{id}.conf`, `clients/nas-{id}.conf`) ke
  volume baru `freeradius_nas_config`, dibaca lewat `$INCLUDE` direktori dari
  `sites-enabled/default`/`clients.conf` — dipatch idempoten oleh
  `docker/freeradius/entrypoint.sh`. Isolasi antar-NAS lewat PORT, bukan IP
  sumber (semua trafik NAS ter-MASQUERADE oleh container VPN node yang
  dilewati, jadi IP sumber tidak bisa membedakan NAS mana pun).
- **5 gap infrastruktur nyata ditemukan & diperbaiki saat deploy** (bukan
  cuma baca dokumentasi FreeRADIUS): `SIGHUP` TIDAK membuka listen socket
  baru (radiusd perlu restart sungguhan — dibuktikan lewat log server +
  `netstat` sebelum/sesudah); FreeRADIUS menolak start kalau direktori
  `$INCLUDE` world-writable (fix: `chgrp www-data + chmod 0770`, bukan
  `0777` seperti volume VPN lainnya); tabrakan port dengan listener
  `inner-tunnel` bawaan FreeRADIUS di 18120 (range dipindah mulai 20000);
  file root-owned dari sesi `tinker` verifikasi bikin `www-data` gagal
  menulis ulang (self-healing chmod tiap siklus poll ~3 detik, kelas bug
  sama seperti insiden PKI OpenVPN "nas-11" v0.6.3); config NAS yang
  tabrakan bikin `radiusd` mati total tanpa auto-restart (supervisor loop
  sekarang cek proses hidup tiap siklus, bukan cuma saat config berubah).
- **Port allocator** (`NasPortAllocatorService`, singleton counter row
  `lockForUpdate()`): `auth_port`/`acct_port` teralokasi otomatis & unik
  per NAS. **`coa_port` SENGAJA TIDAK ikut dialokasikan** — ditemukan
  lewat cek nyata `/radius/incoming/print` di router: port CoA RouterOS
  itu satu pengaturan per-router, bukan per-server-RADIUS, jadi tidak ada
  alasan harus unik seperti auth/acct. Tetap kolom biasa default 3799.
- **Script Generator RADIUS tab**: sekarang pakai `auth_port`/`acct_port`
  asli NAS (dynamic virtual server), bukan lagi port default 1812/1813
  bersama. **Bug nyata ditemukan push pertama ke test-x86-bajastu**: baris
  `/user group add ... policy=...` memuat `!dude`, keyword RouterOS 6.x
  yang sudah dihapus di 7.x — RouterOS menolak SELURUH string policy
  begitu satu token tidak dikenal, sempat salah didiagnosis sebagai
  masalah izin (ada masalah izin nyata terpisah yang kebetulan ditemukan
  lebih dulu). Diperbaiki (buang `!dude`, tambah `!rest-api`).
  **Diverifikasi nyata penuh**: script diterapkan bersih ke router asli,
  `radclient` dapat `Access-Accept` sungguhan lewat port dinamisnya.
- **CoA/Disconnect** (`CoaService`, `POST /nas/{nas}/disconnect`): kirim
  Disconnect-Request/CoA-Request ke NAS (arah kebalikan dari auth/acct —
  BOSS App jadi client, NAS jadi server). Eksekusi radclient WAJIB terjadi
  di dalam container `freeradius` sendiri (dibuktikan lewat
  `/radius/incoming/print` router: validasi CoA berdasarkan `address=`
  entri `/radius`, yang selalu IP statis freeradius) — dikoordinasikan
  lewat antrian file di volume bersama (pola sama seperti config NAS),
  bukan panggilan langsung dari `boss-app`. Firewall exception sempit
  ditambahkan (dikonfirmasi dulu bersama Agung, karena mengubah jaminan
  keamanan satu-arah yang dikunci sejak v0.6.2/v0.6.3):
  `iptables ... -s $FREERADIUS_INTERNAL_IP -j ACCEPT` di container
  openvpn/wireguard, plus route balik dari `freeradius` (resolve nama
  container, bukan IP hardcode, self-healing tiap siklus).
  **Diverifikasi nyata sampai batas yang jujur**: `tcpdump` di tun0
  konfirmasi paket Disconnect-Request benar-benar transit end-to-end
  (routing + firewall exception + eksekusi radclient dari container yang
  benar, semua terbukti). **Belum terverifikasi**: apakah router benar-
  benar mengeksekusi disconnect-nya — `test-x86-bajastu` ternyata router
  produksi nyata dengan 427 sesi pelanggan aktif (bukan lab), dan Agung
  memilih tidak memutus sesi pelanggan asli hanya untuk uji coba. Dicatat
  sebagai item verifikasi tertunda, bukan bug — sama seperti gap QR-scan
  WhatsApp dan retest hardware L2TP sebelumnya.
- **Bug nyata ditemukan & diperbaiki di kode v0.6.1-v0.6.4**:
  `NasIndex::testConnection()` — tes yang sukses dengan password BEDA
  dari yang tersimpan (misal masukin ulang password lama yang benar)
  cuma menyimpan `status`/`last_ping_at`, TIDAK PERNAH menyimpan ulang
  password yang benar itu — akibatnya NAS terlihat "online" sesaat lalu
  "offline lagi" di pemakaian berikutnya, pola yang kemungkinan besar
  adalah akar dari insiden "password 154415" yang pernah diselidiki
  sebelumnya. Sekarang tes sukses dengan password baru otomatis
  menyimpannya.
- **Di luar sprint tapi terjadi di tengah sprint atas permintaan
  eksplisit Agung**: `config('app.timezone')` ternyata hardcode `'UTC'`
  walau root `.env` sudah lama mendeklarasikan `APP_TIMEZONE=Asia/
  Jakarta` (pola bug sama seperti `APP_ENV`) — diperbaiki, dipasangkan
  dengan `migrate:fresh` + reseed penuh (disetujui karena BOSS App
  sendiri belum live production). Ketemu 1 bug urutan nyata saat reseed:
  `VpnServersSeeder` (v0.6.4) mengasumsikan baris node1 sudah ada dengan
  id terendah per protokol (`VpnServer::poolOwnerFor()` bergantung pada
  ini) — kalau dijalankan sebelum node1 dibuat ulang, node2/3 malah jadi
  pool owner secara diam-diam. Ditemukan lewat cek `poolOwnerFor()`
  langsung, bukan diasumsikan; diperbaiki dengan urutan buat ulang yang
  benar.

### Amendment — perbaikan bug rotasi password API NAS (masih v0.6.5, sebelum tag)

- **Bug dikonfirmasi ulang oleh Agung**: `generateRadiusScript()` merotasi
  `nas.api_username`/`api_password` di SETIAP pemanggilan tanpa syarat,
  termasuk saat cuma preview — bukan cuma efek samping ringan, tapi
  penyebab langsung insiden "NAS offline sendiri" yang berulang kali
  dilaporkan sepanjang sprint ini. Diperbaiki tuntas:
  `MikrotikScriptGenerator::radiusScript()` sekarang cuma berisi
  `/radius add`, tidak menyentuh `/user`/`/user group` sama sekali;
  `VpnScriptService::generateRadiusScript()` murni read-only (test baru
  memanggil 5x berturut-turut, assert nol perubahan DB — diverifikasi
  nyata juga terhadap `test-x86-bajastu`: 5x panggilan, `api_password`
  tidak berubah, `testConnection()` tetap berhasil tanpa input ulang).
- **User API khusus BOSS App, terpisah dari kredensial admin asli**
  (root confusion yang bikin bug di atas berdampak besar — kredensial
  admin ASLI ikut rusak, bukan cuma kredensial internal): kredensial
  admin sekarang cuma dipakai sekali pakai lewat modal terpisah ("Buat/
  Perbarui User API" di `/nas`), tidak pernah disimpan. BOSS App
  otomatis membuat user API khusus (`boss-app-api-{nas_id}`, grup
  `boss-app-api`, policy `read,api,password` + deny selebihnya, TANPA
  `!dude`) lewat `NasApiUserProvisioningService`, dan `nas.api_username`/
  `api_password` ter-update ke kredensial baru itu. Grup dapat hak
  `password` (bisa ubah password sendiri) supaya rotasi berikutnya bisa
  self-service tanpa minta kredensial admin lagi.
  **Diverifikasi nyata terhadap test-x86-bajastu**: user `boss-app-api-1`
  benar-benar dibuat di router dengan policy persis seperti dirancang,
  `nas.api_username`/`api_password` di database ter-update, dan
  `testConnection()` berhasil pakai kredensial barunya.

### Amendment — perbaikan black-hole Accounting-Request (masih v0.6.5, sebelum tag)

- **Insiden nyata ditemukan saat uji produksi terhadap `test-x86-bajastu`**:
  entri `/radius` boss-app sempat menunjukkan timeout rate ~61% saat
  diuji, sempat terlihat seperti masalah performa FreeRADIUS serius.
  Investigasi bertahap membuktikan jalur auth-nya sendiri SEHAT (test
  langsung dari IP sumber yang benar dapat Access-Accept instan,
  100/100 sukses di benchmark volume besar) — akar masalah sebenarnya
  adalah `accounting-port` entri itu sengaja diarahkan ke port 1 (tidak
  ada yang dengar) di percobaan sebelumnya, supaya data accounting
  pelanggan asli berhenti terkumpul. Efek sampingnya: SETIAP paket
  Accounting-Request dari SEMUA sesi aktif router (bukan cuma akun uji)
  selalu timeout 100%, mencemari counter `/radius/monitor` dan bikin
  router retry percuma terus-menerus.
- **Perbaikan sesungguhnya, bukan menghidupkan lagi black hole-nya**:
  `docker/freeradius/entrypoint.sh` sekarang juga mem-patch blok
  `accounting {}` bersama di `sites-enabled/default` (idempoten, pola
  sama seperti patch `$INCLUDE` yang sudah ada) — mematikan `detail`
  (log mentah ke file) dan `-sql` (tulis ke `radacct`). FreeRADIUS tetap
  mendengar di accounting-port asli dan tetap membalas
  Accounting-Response yang valid & cepat, cuma tidak lagi menyimpan
  apa pun yang bisa diidentifikasi ke pelanggan — sejalan dengan sikap
  "jangan kumpulkan data yang tidak perlu" yang sudah diterapkan
  sebelumnya di sprint ini. **Diverifikasi nyata**: kirim
  Accounting-Request langsung ke port asli → dapat Accounting-Response
  sungguhan, baris `radacct` tetap 0 sebelum dan sesudah.
  `accounting-port` di entri router juga dikembalikan ke port asli
  (20001) — dilakukan saat entri masih `disabled=true`, jadi tidak ada
  efek langsung ke trafik nyata.
- Entri `/radius` boss-app tetap `disabled=true` (posisi nonaktif) —
  mengembalikannya ke posisi pertama tetap keputusan terpisah yang
  perlu konfirmasi eksplisit lebih dulu, bukan langkah otomatis setelah
  perbaikan ini.

### Amendment — akar masalah sesungguhnya: `require_message_authenticator` (masih v0.6.5, sebelum tag)

- **Bug paling dalam dari seluruh rangkaian investigasi produksi terhadap
  `test-x86-bajastu`, ditemukan lewat pendekatan sistematis bertingkat
  (Level 1-6) mulai dari nol**: setelah black-hole accounting (amendment
  di atas) diperbaiki, entri boss-app diaktifkan lagi untuk diuji —
  tapi `radiusd -X` tetap menunjukkan **nol** `Received Access-Request`
  untuk percobaan `085166445368`, padahal log router terus mencatat
  retry setiap ~90 detik. Dilacak dengan `tcpdump` di 3 titik (masuk
  tunnel WireGuard, keluar node VPN, masuk interface `freeradius`
  sendiri) — paket Access-Request ASLI dari router terbukti **sampai
  utuh** ke `freeradius` (MAC tujuan cocok, checksum UDP valid, dibedah
  hex byte-per-byte: RADIUS Code=1 sah, atribut MS-CHAP2-Response ada),
  statistik kernel (`/proc/net/udp`, `/proc/net/snmp`) nol drop — tapi
  `radiusd` tidak pernah mencatatnya sama sekali, bahkan di mode debug
  penuh.
- **Akar masalah**: `radiusd.conf` punya default bawaan image
  `require_message_authenticator = yes` (mitigasi BlastRADIUS) —
  paket Access-Request TANPA atribut Message-Authenticator langsung
  dibuang diam-diam, sebelum sempat dicatat/diproses sama sekali. Paket
  asli dari RouterOS (dikonfirmasi dari hex dump) memang tidak pernah
  menyertakan atribut ini, sementara `radclient` (alat uji kita)
  otomatis selalu menambahkannya — itu sebabnya SEMUA test manual kita
  sebelumnya (5x, 100x) selalu sukses, sementara trafik NAS asli selalu
  didiamkan tanpa jejak log apa pun. Dari sudut pandang RouterOS ini
  identik dengan timeout biasa (RouterOS memang cuma failover ke server
  RADIUS berikutnya kalau timeout, bukan kalau reject eksplisit) —
  jadi bug ini jugalah alasan sebenarnya kenapa boss-app di posisi
  pertama selama ini tidak pernah benar-benar mengintervensi trafik
  pelanggan (bukan karena aman, tapi karena diam total).
- **Perbaikan**: override `require_message_authenticator = no` di
  `FreeradiusVirtualServerService`, scoped KHUSUS ke definisi client
  per-NAS (`clients/nas-{id}.conf`) — bukan mengubah default global di
  `radiusd.conf`. Ini persis rekomendasi resmi dari dokumentasi
  `radiusd.conf` sendiri untuk skenario "RADIUS client yang belum
  update". Mode `"auto"` sengaja TIDAK dipakai — dokumentasi yang sama
  menyebutkan eksplisit bahwa auto-detect tidak berfungsi untuk client
  yang didefinisikan lewat network/mask (client kita `/24`, bukan IP
  tunggal).
- **Eksekusi dilakukan dengan urutan aman berlapis** (rollback duluan →
  fix → verifikasi terisolasi → baru live lagi, bukan fix-langsung-live):
  1. Entri boss-app di-disable dulu di router, PPP Active dikonfirmasi
     stabil (438 sebelum/sesudah) — memastikan tidak ada risiko
     tambahan sebelum fix diterapkan.
  2. Fix diterapkan (kode + regenerasi config nyata untuk NAS produksi).
  3. **Diverifikasi lewat cara yang sama sekali tidak menyentuh trafik
     produksi**: skrip PHP raw-socket menyusun Access-Request PERSIS
     meniru bentuk byte paket MikroTik asli (tanpa Message-Authenticator,
     enkripsi PAP RFC 2865 manual) dikirim langsung ke FreeRADIUS —
     password benar → `Access-Accept`, password salah → `Access-Reject`
     (membuktikan logika autentikasi tetap utuh, bukan asal-terima).
  4. Baru setelah lolos verifikasi terisolasi, entri boss-app diaktifkan
     kembali di posisi pertama, dipantau ketat tiap 15 detik selama 5
     menit penuh (20 titik cek) dengan auto-rollback siap terpicu kalau
     PPP Active turun >5 dari baseline — **tidak pernah terpicu**, PPP
     Active tetap 437-438 sepanjang window, `rejects` naik wajar (0→7,
     bukti FreeRADIUS kini benar-benar menjawab), `timeouts` tidak
     bertambah sama sekali.
- **Hasil akhir, verifikasi nyata end-to-end pertama yang benar-benar
  berhasil di seluruh investigasi ini**: `085166445368` muncul di
  `/ppp/active/print` dengan `address=10.0.1.144` (IP asli dari pool
  `PPPOE-REMOTE`), `uptime=5m3s`, `radius=true` — sesi PPPoE asli,
  terautentikasi via FreeRADIUS kita, stabil tersambung, bukan lagi
  cuma Access-Accept di level paket.
- **Catatan untuk NAS Mikrotik lain di masa depan**: jangan asumsikan
  RouterOS selalu mengirim Message-Authenticator di Access-Request PPP
  CHAP/MSCHAP — versi/konfigurasi tertentu tidak menyertakannya. Kalau
  NAS baru menunjukkan gejala serupa (retry terus-menerus, timeout di
  `/radius/monitor`, tapi `radiusd -X` tidak pernah mencatat
  "Received Access-Request" sama sekali), cek dulu byte mentah paketnya
  (`tcpdump`) untuk keberadaan atribut ini sebelum menyalahkan performa
  atau jaringan.

### Penutupan v0.6.5 — dari hasil eksperimen manual jadi benar-benar dikelola BOSS App

- **Port allocator akhirnya diverifikasi race-safe secara nyata**: 5 proses
  `NasPortAllocatorService::allocate()` ditembak bersamaan ke Postgres
  produksi (bukan sqlite test) — semua port hasil alokasi unik, tanpa
  duplikat. Sebelumnya klaim "race-condition-safe" hanya didukung test
  sekuensial.
- **Config `/radius` di router `test-x86-bajastu` sekarang hasil generate
  resmi Script Generator BOSS App, bukan lagi hasil edit manual berkali-kali
  sepanjang investigasi**: entri manual lama (comment `added by boss-app`)
  dihapus, digantikan entri baru (comment `boss-radius`) lewat alur
  fetch+import normal — persis yang akan dialami admin lewat UI. Diverifikasi
  identik secara fungsional (address/port/secret/timeout) dengan konfigurasi
  yang sudah terbukti jalan; `PPP Active` tidak terganggu sepanjang proses
  (438 sebelum, 437-438 sesudah).
- **CoA/Disconnect akhirnya diuji nyata untuk pertama kalinya** (sebelumnya
  cuma terverifikasi sampai level transit paket, eksekusi oleh router tidak
  pernah dikonfirmasi) — memakai `085166445368` (akun test milik sendiri,
  aman diputus, lihat catatan akun permanen di CLAUDE.md), bukan pelanggan
  asli. Hasil: Disconnect-Request terkirim benar (format, retry, secret
  semua sesuai) tapi tanpa balasan — ditelusuri sampai akar masalah: rute
  CoA `freeradius` untuk subnet WireGuard NAS ini mengarah ke node pool
  owner (node1), padahal akun WireGuard NAS ini nyambung ke node sibling
  (node2) yang tidak pernah node1 ajak handshake. **Ini mengonfirmasi
  known limitation v0.6.4 yang sudah didokumentasikan di `CoaService`'s
  docblock sejak awal** — bukan bug baru, dan tetap backlog terpisah
  (CoA router yang sadar multi-node), bukan scope v0.6.5.
- **`085166445368` resmi jadi akun test permanen** (dikonfirmasi Agung,
  bukan data test yang perlu dibersihkan) — gratis/tidak ditagih, dipakai
  untuk QA RADIUS/VPN berkelanjutan di sprint-sprint mendatang. Skema
  `radcheck`/`radreply` bawaan FreeRADIUS tidak punya kolom deskripsi,
  jadi statusnya didokumentasikan di CLAUDE.md (bagian "Permanent test
  account") supaya tidak disalahartikan sebagai data tertinggal oleh
  audit/cleanup di masa depan.
- Regression suite penuh: **313 test, 803 assertion, semua lolos** — tidak
  ada dampak dari seluruh rangkaian perbaikan v0.6.5 ke modul lain.

**v0.6.5 resmi ditutup — sekaligus menutup seluruh cluster v0.6.0 (FreeRADIUS
Integration, v0.6.1-v0.6.5).** Ringkasan penutupan cluster lengkap ada di
`docs/ROADMAP.md`.

## v0.6.4 — Multi-Node VPN Pool & Auto-Switch Failover

- **Keputusan arsitektur dikonfirmasi bersama Agung sebelum implementasi**:
  pool **3 node VPN nyata** (bukan cuma skema siap N>1 tapi 1 baris
  terisi seperti rencana awal v0.6.2) untuk OpenVPN dan WireGuard —
  masing-masing protokol 3 container terpisah (`openvpn-node1/2/3`,
  `wireguard-node1/2/3`), sesuai pola single-responsibility container
  yang sudah dikunci sejak v0.6.3. L2TP TIDAK ikut pool (known
  limitation belum selesai, tetap 1 node). **Ketiga node per protokol
  berbagi trust domain yang sama** — OpenVPN: volume PKI (`vpn_pki`)
  di-mount ke ketiga node, satu CA, cert yang diterbitkan sekali valid
  di node manapun. WireGuard: server keypair + direktori peer
  (`vpn_wg_data`) di-mount ke ketiga node, pubkey server identik di
  semua node — diverifikasi nyata: `wireguard-node2` langsung memakai
  pubkey persis sama dengan node1 begitu container pertama kali boot.
  Ini yang membuat auto-switch script cukup ganti `connect-to`/
  `endpoint-port` tanpa re-import credential apa pun.
- Migration baru `vpn_servers.port` (per-node, sebelumnya port
  OpenVPN/WireGuard adalah satu config global) + `VpnServersSeeder`
  idempoten mengisi 4 baris node baru (bukan seed dummy — baris nyata
  untuk container yang benar-benar hidup).
- `VpnProvisioningService`: node BARU dipilih berdasarkan load
  distribution (`status=online` DAN `current_clients < max_clients`,
  diurutkan dari yang paling longgar, `lockForUpdate()` race-condition-
  safe) — TAPI `internal_ip` tetap selalu dialokasikan dari "pool
  owner" (node1, baris ber-id terendah per protokol) supaya konsisten
  dengan CCD OpenVPN yang cuma pernah ditulis ke node1 dan direktori
  peer WireGuard yang shared. `VpnServer::poolOwnerFor()` — konvensi
  baru, didokumentasikan lengkap di CLAUDE.md.
- **Health-check terjadwal nyata** (`VpnCheckNodeHealth`,
  `->everyMinute()`): tiap node openvpn/wireguard menulis heartbeat
  timestamp ke volume shared setiap ~10 detik (OpenVPN: loop baru;
  WireGuard: numpang di reconcile loop yang sudah ada); command
  membaca heartbeat, update `status` (online/full/offline). **Bug nyata
  ditemukan & diperbaiki lewat uji jalan otomatis, bukan cuma baca
  kode**: `boss-scheduler` (container yang benar-benar mengeksekusi
  `schedule:run`) TIDAK mount volume `vpn_pki`/`vpn_wg_data` sama
  sekali — health-check yang berjalan lewat scheduler akan SELALU
  menandai semua node offline meski sehat, sampai volume itu
  ditambahkan ke service `boss-scheduler` di docker-compose.yml.
  Diverifikasi nyata: `boss-scheduler` dibiarkan jalan otonom 2 siklus
  penuh (2 menit), status tetap `online` konsisten, tidak flapping.
- **Auto-switch scheduler Mikrotik** (`MikrotikScriptGenerator`) —
  ditambahkan ke tab VPN Script setelah konfigurasi utama: cek
  FreeRADIUS tiap 30 detik lewat tunnel, kalau gagal pindah port ke
  node lain (siklus sekuensial, port dialokasikan berurutan oleh
  `VpnServersSeeder`). **3 bug nyata ditemukan berturut-turut lewat
  deploy sungguhan ke `test-x86-bajastu`** (bukan diasumsikan benar dari
  membaca dokumentasi RouterOS saja), semua bermuara pada bagaimana
  `/import` memproses file `.rsc`, berbeda dari mengirim command yang
  sama langsung lewat API:
  1. `/system scheduler add ... on-event={...multi-baris...}` — blok
     curly-brace TIDAK PERNAH benar-benar tersimpan sebagai isi
     `on-event` (dikonfirmasi kosong lewat query `.proplist=on-event`
     langsung, bukan cuma tampilan terpotong). Diperbaiki dengan pola
     yang SUDAH TERBUKTI dipakai scheduler bawaan router ini sendiri
     (`schedule-script-speed` dkk): `on-event` menunjuk ke NAMA script
     terpisah, bukan kode inline.
  2. Script terpisah itu sendiri (`/system script add ... source={...}`)
     mengalami masalah PERSIS SAMA — `source` juga kosong. Diperbaiki
     dengan mengubah `source=` jadi SATU BARIS string (dipisah `;`,
     pola sama one-liner fetch+import yang sudah dipakai di seluruh
     modul ini), bukan blok multi-baris.
  3. Setelah `source` akhirnya terisi, SETIAP referensi `$variable` di
     dalamnya ternyata di-expand kosong oleh `/import` (RouterOS
     meng-evaluasi `"$var"` di dalam string terkutip terhadap scope
     SAAT IMPORT dijalankan, bukan scope runtime script itu sendiri) —
     dibuktikan dengan mengirim string identik langsung lewat API
     (bukan file `.rsc`), yang tersimpan sempurna tanpa masalah apa
     pun. Diperbaiki dengan menulis backslash literal di depan setiap
     `$` (`\$var`, bukan `$var`) — dikonfirmasi langsung ke router
     bahwa `/import` lalu menyimpannya sebagai `$var` literal.
- **Verifikasi failover nyata, end-to-end, bukan simulasi**: setelah
  ketiga bug di atas teratasi, `docker compose stop wireguard-node2`
  (node yang sedang dipakai `test-x86-bajastu`) — dalam ~60 detik
  (2 siklus scheduler 30 detik), `endpoint-port` peer WireGuard di
  router **berpindah otomatis** dari port node yang mati ke port node
  berikutnya, handshake baru terbentuk, dan `/ping` ke FreeRADIUS lewat
  tunnel baru berhasil 4/4 paket (0% packet loss) — tanpa satu pun
  intervensi manual. Node yang dimatikan dihidupkan kembali setelahnya.
- Bonus fix kecil tapi nyata: `File::get()` untuk WireGuard server
  public key membawa trailing newline dari `wg pubkey` yang bisa
  merusak parsing quoted-string di script yang digenerate — sekarang
  di-`trim()`.
- Dropdown protokol Script Generator: L2TP/IPsec tetap tampil (tidak
  disembunyikan) dengan label eksplisit "(known limitation)" + catatan
  detail di UI, bukannya dibiarkan seolah setara OpenVPN/WireGuard.

**Catatan verifikasi tertunda, bukan bug atau sprint belum selesai**:
implementasi dan fungsinya sudah terbukti nyata sepenuhnya lewat API
langsung ke `test-x86-bajastu` (load-distribution, health-check,
auto-switch failover end-to-end semua dikonfirmasi bekerja) — tapi
**jalur UI Livewire (Script Generator, tombol-tombol terkait) untuk
skenario multi-node/failover ini belum pernah dicoba manual oleh Agung
lewat browser**. Agung akan menyiapkan router Mikrotik terpisah khusus
untuk testing UI menyeluruh nanti. Detail arsitektur lengkap ada di
`docs/ROADMAP.md` dan CLAUDE.md bagian "Multi-Node VPN Pool & Auto-Switch
Failover (v0.6.4)".

## v0.6.3 — Multi-Protokol VPN (WireGuard, L2TP/IPsec) & Script Generator Mikrotik

- **2 keputusan arsitektur diselesaikan bersama Agung sebelum implementasi**
  (lihat `docs/ROADMAP.md`): (A) WireGuard & L2TP/IPsec di container Docker
  terpisah dari `openvpn`, konsekuensinya `vpn_servers.protocol_support`
  (json) diganti kolom `protocol` polos — sekarang satu baris per (host,
  protocol); (B) tab RADIUS Script Generator sementara pakai port default
  FreeRADIUS (1812/1813), bukan `nas.auth_port`/`acct_port`, sampai v0.6.5.
- Container Docker baru `wireguard` (alpine + wireguard-tools 1.0.20210914,
  host port UDP 51820) dan `l2tp` (alpine + strongSwan 5.9.13 + xl2tpd
  1.3.18, host port UDP 500/4500/1701) — strongSwan dipilih atas libreswan
  karena rilis Alpine-nya lebih rutin dan lebih umum jadi referensi setup
  L2TP/IPsec PSK.
- Migration alter `vpn_servers` (protocol_support json -> protocol string,
  backfill data existing row v0.6.2 otomatis) + kolom baru
  `vpn_accounts.public_key` (WireGuard, bukan secret — tidak perlu
  encrypted).
- `App\Services\Network\VpnProvisioningService::provision()`/`revoke()`
  di-refactor bercabang per protokol:
  - **WireGuard**: keypair digenerate di `boss-app` (`wg genkey`/`wg
    pubkey` via Process facade — murni kripto, tidak butuh live interface).
    Peer changes TIDAK bisa dijalankan langsung dari `boss-app` (beda
    network namespace) — dipakai pola **reconcile loop** (idiom sama
    `boss-scheduler`/`boss-whatsapp-worker`): `boss-app` menulis file
    `[Peer]` per-NAS ke volume bersama, container `wireguard` menggabung +
    `wg syncconf` tiap 10 detik. Private key HANYA dikembalikan sekali
    lewat properti PHP transient (`VpnAccount::$wireguardPrivateKey`,
    BUKAN kolom Eloquent) — tidak pernah disimpan di DB.
  - **L2TP/IPsec**: PSK IPsec satu untuk seluruh node (infra-level, env
    `L2TP_IPSEC_PSK`), auth per-NAS di layer PPP (`chap-secrets`, akhirnya
    memakai kolom `vpn_accounts.password` yang sejak v0.6.2 sudah
    disiapkan tapi belum terpakai). `chap-secrets` di-**regenerate
    seluruhnya** dari DB tiap provision()/revoke() (bukan append/remove
    baris) — `pppd` di-spawn `xl2tpd` fresh per percobaan koneksi, jadi
    perubahan langsung efektif tanpa reload.
- `App\Services\Network\MikrotikScriptGenerator` (pure templating, tanpa
  I/O) + `App\Services\Network\VpnScriptService` (orkestrasi — provisioning
  kalau belum ada akun, baca material yang tersedia per protokol, panggil
  generator). Script idempotent (hapus interface lama dulu) dan isolasi
  routing (routing-mark + rule untuk OpenVPN/L2TP; `allowed-address`
  WireGuard sendiri sudah cukup) — NAS tidak pernah dapat default route
  lewat tunnel.
- UI baru **Script Generator** (`App\Livewire\Network\VpnScriptGenerator`,
  `/vpn-script-generator`, cluster sidebar "Network" baru) — 2 tab (VPN
  Script, RADIUS Script), reseller-scoped via `NasPolicy`. Generate RADIUS
  Script juga meng-**(re)generate `nas.api_username`/`api_password`** —
  menutup celah dengan `NasService::testConnection()` (v0.6.1) yang
  butuh kredensial API Mikrotik yang benar-benar valid.

Bug nyata ditemukan & diperbaiki lewat verifikasi end-to-end sungguhan
(provisioning WireGuard/L2TP asli, peer terbukti muncul/hilang di `wg show`
setelah reconcile loop, `chap-secrets`/`ipsec.conf` terbukti ter-render
benar di dalam container):
- `wg`/`wg genkey`/`wg pubkey` dipanggil dari `boss-app` tapi
  `wireguard-tools` cuma ter-install di image `openvpn`— lupa ditambah ke
  `docker/php/Dockerfile`. Kali ini paket baru ditaruh di layer `apk add`
  **terpisah setelah** layer `docker-php-ext-install sockets` yang lambat,
  supaya tidak mengulang kesalahan cache-invalidation v0.6.1/v0.6.2 (±7
  menit kompilasi ulang percuma).
- `Process::fake()` di test butuh pattern `wg genkey`/`wg pubkey` juga
  diawali `*` (gotcha yang sama dengan `easyrsa` v0.6.2).
- Bug kecil di test sendiri (bukan implementasi): asumsi awal `/29` CIDR
  menghasilkan 4 alamat usable, ternyata 5 (`CidrRange` v0.6.2 memang benar
  — perhitungan manual di test yang salah).
- `provision()`'s final `->fresh()` re-query diam-diam membuang properti
  PHP transient `$account->wireguardPrivateKey` (instance model baru dari
  DB tidak mungkin membawa properti non-kolom) — ditemukan lewat test
  sendiri, diperbaiki dengan tidak memanggil `->fresh()` di akhir
  `provision()` (semua `issue*Credentials()` sudah memutasi instance yang
  sama via `->update()`, jadi tidak ada data basi).

Out-of-scope v0.6.3, di-declare eksplisit sebagai backlog: multi-node pool +
health-check + failover + `VpnServerController` (v0.6.4 — baris
`vpn_servers` WireGuard/L2TP sprint ini dibuat manual lewat `tinker`, sama
seperti OpenVPN di v0.6.2), dynamic virtual server + CoA + port unik
per-NAS sungguhan (v0.6.5 — RADIUS Script masih port default sampai saat
itu), force-disconnect sesi WireGuard/L2TP yang sudah aktif saat revoke
(WireGuard: peer hilang max ~10 detik setelah revoke, bukan instan; L2TP:
sesi PPP yang sudah jalan tidak diputus paksa), verifikasi koneksi sungguhan
dari NAS Mikrotik asli (tidak ada perangkat fisik/virtual di environment
ini — sama seperti gap WhatsApp QR-scan v0.4.0).

Detail lengkap ada di CLAUDE.md bagian "Multi-Protocol VPN & Script
Generator (v0.6.3)".

**Amendment (gap ditemukan setelah verifikasi awal, ditutup di sesi yang
sama sebelum v0.6.3 di-tag)**: dropdown "Pilih NAS" di Script Generator
ternyata kosong pada percobaan pertama — didiagnosis dulu sebelum
diasumsikan bug: bukan bug query, tapi memang belum ada satu pun NAS asli
untuk tenant demo (`super_admin@boss.local`) — 4 baris `nas` yang sempat
ada semuanya sisa data pollution dari sesi verifikasi tinker v0.6.1-v0.6.3
di tenant palsu yang tidak terhubung user manapun (sudah dibersihkan). Akar
masalahnya: **UI manajemen NAS memang belum pernah dibangun** — v0.6.1
sengaja API-only. Ditambahkan sebagai prasyarat Script Generator, bukan
scope baru:
- `App\Livewire\Network\NasIndex` (`/nas`, cluster sidebar "Network" di
  atas Script Generator) — list + create/edit, pola admin-vs-reseller sama
  `WhatsappGatewayIndex` (v0.4.0). `mikrotik_ip` sekarang bisa diisi manual
  lewat UI ini (koreksi dari pembatasan `StoreNasRequest`/v0.6.1 yang
  sebelumnya melarangnya sama sekali) — otomatis terkunci (read-only)
  begitu NAS punya `vpn_accounts` aktif, TANPA membangun mekanisme
  auto-sync `internal_ip` -> `mikrotik_ip` yang sungguhan (itu tetap gap
  terpisah yang sudah tercatat, UI ini cuma mencegah admin bentrok dengan
  auto-management yang belum ada).
- Tombol "Tes Koneksi" di form create/edit — memakai `RouterOsGateway`
  yang sama dengan `NasService::testConnection()` (v0.6.1, tidak ditulis
  ulang), tapi dipanggil dengan nilai form YANG SEDANG DIKETIK (belum
  tentu tersimpan) lewat instance `Nas` transient — `NasService`'s method
  sendiri tidak bisa dipakai langsung untuk NAS baru karena butuh row yang
  sudah persisted. Untuk NAS yang sudah tersimpan, `status`/`last_ping_at`
  tetap ter-update ke row asli setelah tes.
- Diverifikasi nyata (bukan asumsi): NAS yang dibuat lewat UI baru ini
  langsung muncul di query dropdown Script Generator tanpa cache apa pun
  (query yang sama, tidak ada layer cache di antaranya).
- 12 test baru (`NasIndexLivewireTest`): render, create, validasi
  (radius_secret wajib), blank-submit tidak menghapus secret tersimpan,
  mikrotik_ip terkunci, reseller-scoping (create + isolasi lihat/edit),
  tes koneksi sukses/gagal + tidak persist untuk NAS baru.

**Amendment kedua (3 perbaikan dari hasil testing manual via UI, ditutup
sebelum tag)**:
- **Bug nyata**: `MikrotikScriptGenerator` selalu memakai mekanisme
  `/routing table` + `routing-table=` (RouterOS 7-only) untuk isolasi
  routing OpenVPN/L2TP, walau diklaim "RouterOS-generic v6.x dan v7.x" —
  `/routing table` tidak ada sama sekali di RouterOS 6.x (didesain ulang
  total di v7). Diperbaiki: bercabang per versi — v6 pakai `routing-mark=`
  langsung di `/ip route add` + `/ip firewall mangle` (gaya lama, sesuai
  referensi MixRadius), v7 tetap `/routing table`+`routing-table=`+
  `/routing rule`. `dst-address` sendiri sudah benar ada di kedua jalur
  sejak awal (diverifikasi, bukan bug). Semua script (protokol apa pun)
  sekarang juga menghapus keempat interface client (ovpn/sstp/l2tp/pptp)
  + WireGuard di awal, bukan cuma interface protokol yang sedang
  digenerate.
- **Bug nyata (akar masalah nas-11), ditemukan lewat investigasi langsung
  ke volume PKI**: `chmod -R 0777` di entrypoint `openvpn` cuma jalan
  SEKALI saat boot. Setiap invokasi `easyrsa` berikutnya (dari `boss-app`,
  berjalan sebagai `www-data` di request HTTP asli) menulis ulang
  `pki/index.txt`/`serial`/`index.txt.attr` dengan permission ketat
  bawaan OpenSSL — request berikutnya oleh user/proses lain gagal
  *Permission denied* setelah sempat mencetak progress dots OpenSSL
  (".....+++...."), yang sebelumnya ikut ter-dump mentah ke pesan error
  API. Diperbaiki: `VpnProvisioningService` sekarang menangkap stdout/
  stderr terpisah, membersihkan pesan error (buang noise progress dots,
  ambil baris terakhir yang relevan, log FULL output ke Laravel log), dan
  me-restore permission 0777 setelah SETIAP invokasi easyrsa (sukses
  maupun gagal) — bukan cuma sekali di boot. **Diverifikasi nyata**:
  provisioning OpenVPN sebagai `www-data` sungguhan (`docker compose exec
  --user www-data`, bukan root seperti sesi tinker sebelumnya) berhasil
  dua kali berturut-turut tanpa chmod manual di antaranya; NAS asli milik
  user (`nas-11`) yang tadinya gagal sekarang berhasil generate cert
  (`cert_serial` terisi, file `.crt` tersimpan dengan pemilik `www-data`).
- **Bug nyata tambahan, ditemukan saat menguji tombol revoke-lalu-generate-
  ulang**: `vpn_accounts.internal_ip` punya unique constraint GLOBAL
  (termasuk baris yang sudah revoked) sejak v0.6.2 — begitu satu IP pernah
  dipakai, IP itu tidak bisa dipakai ulang selamanya walau sudah
  dibebaskan di `vpn_ip_pool`, karena baris lama (revoked) masih menempati
  nilai itu di index unique. Migration baru menggantinya dengan partial
  unique index (`WHERE status = 'active'`) — pola sama dengan
  `whatsapp_sessions` (v0.4.0) — supaya IP yang sudah revoked benar-benar
  bisa dipakai ulang.
- Tombol **"Cabut & Generate Ulang"** ditambahkan di Script Generator —
  muncul otomatis saat generate gagal karena NAS sudah punya akun aktif
  untuk protokol yang dipilih (kondisi ini reachable untuk WireGuard,
  karena private key lama sudah hilang). Satu klik: revoke akun lama →
  provision baru → generate script, dengan `wire:confirm` sebagai
  peringatan aksi destruktif (koneksi lama terputus).

**Amendment ketiga (4 perbaikan dari hasil test langsung di router Mikrotik
asli, ditutup sebelum tag)**:
- **Bug nyata, dilaporkan dari perangkat asli**: `navigator.clipboard.writeText()`
  gagal senyap di tombol "Salin" Script Generator karena server ini masih HTTP
  polos (bukan `localhost`, jadi bukan secure context browser) — Clipboard API
  memang tidak tersedia sama sekali di kondisi ini, bukan bug logic. Diperbaiki
  dengan fallback `document.execCommand('copy')` lewat textarea sementara,
  dipilih otomatis berdasar `window.isSecureContext`. **Diverifikasi nyata**
  lewat Playwright headless browser sungguhan yang login & klik tombol di
  server dev ini sendiri (bukan localhost HTTPS) — dikonfirmasi
  `isSecureContext=false`, `navigator.clipboard` memang undefined, dan
  `document.execCommand('copy')` benar-benar terpanggil (di-hook langsung,
  bukan diasumsikan) dengan UI feedback "Tersalin!" tampil.
- **Bug nyata, dari log strongSwan router asli (`NO-PROPOSAL-CHOSEN`)**:
  `ipsec.conf.template` cuma menawarkan `aes256/aes128/3des-sha1-modp1024`
  dengan strict mode (`!`) — RouterOS 7 klien asli menawarkan proposal ESP
  yang tidak persis cocok (termasuk NULL-encryption/HMAC-SHA1, ditemukan dari
  referensi traffic MixRadius yang berhasil konek). Diperbaiki: proposal
  ESP/IKE diperluas (tambah `modp2048`, tambah `null-sha1` di ESP) dan strict
  mode (`!`) dilepas supaya strongSwan juga mencocokkan default bawaannya
  sendiri kalau penawaran RouterOS tidak persis sama. **Batasan verifikasi
  jujur**: dikonfirmasi config valid & strongSwan start bersih tanpa error
  fatal (`ipsec statusall` menunjukkan connection ter-load benar), TAPI
  `NO-PROPOSAL-CHOSEN` benar-benar hilang + IPsec SA established + l2tp-client
  "connected" di RouterOS 7 asli **belum bisa dikonfirmasi dari environment
  ini** (tidak ada akses perangkat Mikrotik fisik/virtual) — perlu tes ulang
  langsung oleh Agung di router asli.
- **Perubahan mekanisme, dari laporan reboot-prompt yang menggantung**: paste
  script panjang (terutama OpenVPN yang berisi private key PEM) langsung ke
  terminal interaktif RouterOS ditemukan bisa memicu prompt konfirmasi tak
  terkait ("Save changes? [y/N]") di tengah paste, memutus sisa perintah.
  Diganti dengan mekanisme **fetch+import**: UI sekarang menampilkan satu
  baris pendek (`/tool fetch ... ;/import file-name=...;/file remove ...`)
  alih-alih script penuh untuk di-paste. `App\Services\Network\
  ScriptDownloadTokenService` menyimpan script lengkap di cache (Redis)
  dengan token acak 48-karakter, TTL 10 menit, **sekali pakai**
  (`Cache::pull` — atomic get-and-delete). Endpoint baru
  `GET /vpn-script-generator/download/{token}.rsc`
  (`VpnScriptDownloadController`) sengaja TANPA middleware auth — `/tool
  fetch` RouterOS tidak mengirim cookie/token, keamanan bertumpu pada token
  itu sendiri (entropi tinggi + TTL pendek + sekali pakai), bukan permanent
  public URL. Skema URL (`http`/`https`) diambil dari request yang sedang
  berjalan (`request()->getSchemeAndHttpHost()`), BUKAN hardcode — server
  ini masih HTTP polos, otomatis berubah ke `https` sendiri begitu TLS
  terpasang, tanpa ubah kode. Pola yang sama dipakai untuk SEMUA jenis
  script (VPN maupun RADIUS), bukan cuma OpenVPN, demi konsistensi UX. Script
  lengkap tetap bisa dilihat lewat `<details>` collapsible di bawah
  one-liner (transparansi/audit), hanya bukan target copy-paste utama lagi.
  **Diverifikasi nyata** end-to-end: Playwright browser sungguhan
  men-generate one-liner asli (`mode=http` terkonfirmasi, bukan hardcode
  https), lalu `curl` langsung ke endpoint download membuktikan isi script
  yang diunduh benar dan fetch KEDUA ke token yang sama mengembalikan 404
  (sekali-pakai benar-benar berfungsi). **Batasan verifikasi jujur**: yang
  BISA dikonfirmasi dari sini adalah server-side (isi script benar, token
  sekali pakai, tidak hardcode https). Bahwa prompt `[y/N]` benar-benar tidak
  lagi menggantung proses saat `/tool fetch` + `/import` dijalankan di
  RouterOS asli **belum bisa dikonfirmasi dari environment ini** — perlu tes
  langsung oleh Agung di router asli.
- **Bug nyata, kontras tombol**: tombol "Cabut & Generate Ulang" pakai
  `bg-red-600 text-white` — ternyata SATU-SATUNYA tempat di seluruh app yang
  memakai pola filled-button untuk aksi destruktif (pola dominan app-wide
  adalah `text-red-600 hover:underline`, dipakai di 6+ tempat lain — lihat
  `nas-index.blade.php`, `customer-show.blade.php`, dll). Akar masalah
  ganda: (1) Tailwind CSS bundle belum di-rebuild sejak view ini dibuat, jadi
  `bg-red-600` memang tidak ada sama sekali di CSS terkompilasi (bukan typo
  class), (2) bahkan setelah rebuild, class itu tetap tidak konsisten dengan
  pola app. Diperbaiki dengan pindah ke pola `text-red-600 hover:underline`
  yang sudah established, sekaligus rebuild Tailwind bundle
  (`app-BrUlYJCB.css`) untuk semua view v0.6.3 yang belum pernah di-rebuild
  sejak dibuat (termasuk `nas-index.blade.php`). **Diverifikasi nyata**:
  Playwright mengambil `getComputedStyle` warna tombol "Hapus" (pola yang
  sama) di halaman NAS sungguhan — hasilnya `oklch(0.637 0.237 25.331)`,
  merah Tailwind `red-600` asli, bukan putih/transparan.
- 4 test baru (`VpnScriptDownloadTest`): download token valid, token sekali
  pakai (fetch kedua 404), token tidak dikenal 404, `mode=http` bukan
  hardcode https. `VpnScriptGeneratorLivewireTest` diperbarui untuk
  memverifikasi `fetchCommand` (one-liner) terisi, bukan cuma
  `generatedScript`.

**Amendment keempat (regresi 500 di tombol "Cabut & Generate Ulang",
ditemukan lewat pemakaian nyata setelah Amendment ketiga, ditutup sebelum
tag)**: klik tombol untuk NAS dengan protokol WireGuard menghasilkan 500
generik. **Akar masalah ditemukan dari `storage/logs/laravel.log` asli**
(bukan tebakan): `mkdir(): Permission denied` di
`VpnProvisioningService::issueWireGuardCredentials()` saat menulis fragment
peer ke `/vpn-wg-data/peers`. Investigasi lanjutan (`stat` langsung dari
dalam container) menemukan `/etc/wireguard` (mount point volume
`vpn_wg_data`) sendiri berpermission `700 root:root` — bawaan default paket
`wireguard-tools` Alpine (dirancang untuk mengamankan private key di setup
single-user), ikut terbawa ke volume Docker saat pertama kali dibuat.
Entrypoint `wireguard` cuma pernah `chmod` anak-anaknya (`peers/` dan kedua
file key), tidak pernah direktori volume itu sendiri — `www-data` sama
sekali tidak bisa traverse masuk ke `/etc/wireguard`, jadi
`File::isDirectory()`/`makeDirectory()` gagal EACCES sebelum sempat
menyentuh `peers/` yang sebenarnya sudah permisif. Diperbaiki dengan
`chmod 0755 "$WG_DIR"` tambahan di `docker/wireguard/entrypoint.sh`. Volume
`vpn_l2tp_secrets` diperiksa juga (kekhawatiran kelas bug yang sama) —
ternyata aman, `755` sejak awal karena dibuat murni oleh `mkdir -p` tanpa
paket yang menyuntik permission ketat. **Diverifikasi nyata, ulang persis
skenario yang dilaporkan**: rebuild container `wireguard`, lalu Playwright
browser sungguhan login → pilih NAS `test-x86-bajastu` (nas-11, yang
memang sudah punya akun WireGuard aktif) → protokol WireGuard → Generate →
tombol "Cabut & Generate Ulang" muncul → klik → confirm popup asli → hasil
one-liner fetch+import baru tampil, TANPA 500. Dikonfirmasi juga di DB
(akun lama berubah `revoked`, akun baru `active`) dan di log (tidak ada
entri error/warning baru selama window itu).

**Amendment kelima (verifikasi mendalam terhadap NAS Mikrotik produksi asli
`test-x86-bajastu`, RouterOS 7.11, via `RouterOsApiGateway` — bukan simulasi,
ditutup sebelum tag)**: 3 laporan baru dari test langsung ke router asli
setelah Amendment ketiga/keempat (fetch+import). Untuk pertama kalinya di
sprint ini, seluruh siklus test→diagnosis→perbaikan→verifikasi ulang
dilakukan otonom lewat API langsung ke router produksi (bukan minta admin
tes manual berulang), dengan `/system/script` sebagai pengganti paste
terminal manual dan `tcpdump`/`tshark` di level container maupun host untuk
bukti paket nyata.

1. **OpenVPN — bug nyata, syntax error saat import certificate+private key**:
   `MikrotikScriptGenerator::openVpnScript()` sejak awal meng-embed konten
   PEM certificate/key sebagai teks mentah di badan script `.rsc` (awalnya
   dimaksudkan cuma sebagai komentar instruksional untuk upload manual, tapi
   fetch+import Amendment ketiga mengeksekusi SELURUH isi file sebagai
   command RouterOS) — baris PEM mentah bukan syntax command yang valid,
   `/import` gagal begitu certificate/key sungguhan terlibat. Diperbaiki
   dengan mendesain ulang, bukan sekadar membetulkan escaping: setiap file
   (`ca.crt`/`client.crt`/`client.key`) sekarang punya token
   download-sekali-pakai sendiri (mekanisme sama dengan
   `ScriptDownloadTokenService`), diambil via `/tool fetch` terpisah tepat
   sebelum `/certificate import` — tanpa langkah manual tambahan buat admin,
   dan PEM tidak pernah lagi terlihat di browser (private key kini "shown
   once" sama seperti WireGuard). **Diverifikasi nyata**: script dijalankan
   via API di router asli, tuntas tanpa syntax error, kedua certificate
   berhasil ter-import (`private-key=true` pada client cert), file sementara
   di router bersih terhapus.
   - **Bonus temuan saat verifikasi konektivitas nyata (di luar scope
     laporan awal, tapi memblokir hal yang sedang diverifikasi)**: server
     OpenVPN mewajibkan `tls-crypt`, padahal fitur itu baru ada di RouterOS
     mulai 7.17rc3 — router produksi ini (dan kemungkinan besar mayoritas
     RouterOS 7.x yang sudah deployed) masih di bawah versi itu, membuat
     server secara struktural TIDAK MUNGKIN cocok dengan client manapun yang
     lebih lama. Dilepas dari `docker/openvpn/server.conf.template` (kembali
     ke TLS berbasis certificate murni, tanpa lapisan HMAC tambahan
     tls-crypt/tls-auth — tls-auth juga tidak dipakai karena RouterOS's
     `/interface ovpn-client add` tidak punya parameter inline untuknya).
     Setelah dilepas, real TLS handshake sukses (`VERIFY OK`) — tapi
     ditemukan gejala baru (reconnect loop dengan `ECONNREFUSED` di sisi
     server) yang **belum diselesaikan**, di luar cakupan laporan asli;
     dihentikan investigasinya di titik ini untuk fokus ke 2 bug yang
     eksplisit dilaporkan.
2. **WireGuard — 2 bug nyata ditemukan berurutan, keduanya sekarang
   terverifikasi teratasi total secara end-to-end**:
   - Bug pertama: `allowed-address` pada peer RouterOS **tidak otomatis
     mengisi routing table** — bertentangan dengan asumsi lama di CLAUDE.md
     ("allowed-address sudah cukup jadi isolasi routing"). Dibuktikan
     langsung via `/ip route print`: satu-satunya rute ke IP internal
     FreeRADIUS adalah rute lama milik interface OpenVPN, tidak aktif.
     Diperbaiki dengan menambahkan `/ip route add` eksplisit di
     `wireGuardScript()`, sama seperti OpenVPN/L2TP.
   - Bug kedua, jauh lebih dalam — ditemukan lewat binary-search sistematis
     (bukan tebakan) setelah bug pertama ternyata belum cukup: ping masih
     100% gagal walau rute sudah benar dan handshake WireGuard sukses.
     Serangkaian tes isolasi (`allowed-address` permisif vs sempit,
     kombinasi sisi client/server, address `/24` vs `/32`) mempersempit
     masalah ke satu variabel: `AllowedIPs` di **sisi server** — hanya
     `0.0.0.0/0` yang berhasil, subnet manapun lain (termasuk yang secara
     teori seharusnya cocok) gagal. `rx` byte counter naik (paket
     terenkripsi diterima & valid secara kriptografi) tapi `tx` statis dan
     0 paket pernah muncul di `wg0` — bukti paket dibuang SETELAH decrypt.
     Root cause sebenarnya: **NAT rule di router produksi ini sendiri**
     (`"NAT KE ANTEN"`, `src-address-list=!NO-NAT`, tanpa batasan interface
     keluar) ikut menerapkan source-NAT ke traffic tunnel WireGuard kita
     karena subnet VPN (`172.23.194.0/24`/`172.23.195.0/24`/`172.23.196.0/24`)
     tidak terdaftar di address-list `NO-NAT` router — source paket berubah
     dari `172.23.195.2` jadi alamat publik NAT router SEBELUM sempat
     dienkripsi, sehingga tidak pernah cocok `AllowedIPs` server manapun
     selain yang benar-benar permisif. **Bukan bug di kode/config BOSS App
     sama sekali** — diperbaiki di firewall router (ketiga subnet VPN
     ditambahkan ke `address-list NO-NAT` via API, atas persetujuan
     eksplisit sebelum mengubah konfigurasi produksi). **Diverifikasi nyata,
     end-to-end, dengan config production penuh** (bukan test permisif):
     script digenerate lewat `VpnScriptService` resmi, `allowed-address=/32`
     seperti semestinya — hasil 6/6 paket ping diterima, 0% packet loss,
     RTT ~6ms.
3. **L2TP/IPsec — `NO-PROPOSAL-CHOSEN` benar-benar teratasi, tapi
   ditandai sebagai known limitation, bukan selesai**: root cause SEBENARNYA
   bukan soal cipher/hash/lifetime yang diduga sebelumnya (Amendment
   ketiga) — ditemukan lewat log internal `charon` sendiri, yang sebelumnya
   tidak pernah bisa dibaca sama sekali (charon default log ke syslog,
   container ini tidak punya syslog daemon; ditambahkan `syslogd` permanen
   di entrypoint untuk observability). Log itu menunjukkan
   `"no IKE config found for 172.28.0.13...144.79.52.0"` — charon menolak
   SEBELUM sempat mengevaluasi satu pun proposal cipher, karena `left=` di
   `ipsec.conf` di-pin ke IP publik server sementara Docker men-DNAT paket
   masuk menjadi IP internal container sebelum sampai ke charon, jadi
   definisi `conn` tidak pernah cocok apa pun. Diperbaiki dengan
   `left=%any` — pola standar untuk IPsec responder di belakang
   NAT/port-forward container. **Diverifikasi nyata**: IKE_SA + CHILD_SA
   established dan STABIL 1+ menit dengan DPD (Dead Peer Detection) sukses
   bolak-balik berkali-kali — `NO-PROPOSAL-CHOSEN` tuntas hilang. Perbaikan
   `address-list NO-NAT` (poin 2) juga dicoba terhadap L2TP dengan hipotesis
   akar masalah yang sama — **tidak berdampak**, dikonfirmasi lewat capture
   ulang di level host.
   **Tapi**: lapisan L2TP/PPP di ATAS IPsec yang sudah established itu tidak
   pernah benar-benar terlindungi. `tcpdump` di level **host** (interface
   publik server, bukan di dalam container — sesuai saran eksplisit
   sebelum dicoba, untuk menyingkirkan kemungkinan Docker bridge/NAT
   sebagai penyebab) membuktikan RouterOS mengirim paket kontrol L2TP
   (port 1701, `SCCRQ`) sebagai **UDP polos, bukan terbungkus ESP** — 0
   paket ESP ditemukan di seluruh capture, meski IKE Phase 1 dan Phase 2
   (Quick Mode) sukses negosiasi tepat sebelumnya. Docker networking
   (bridge vs host mode) dan NAT eksplisit disingkirkan sebagai penyebab —
   paket sampai utuh identik di level host maupun container. Root cause
   sebenarnya ada di bagaimana mode sederhana RouterOS
   `l2tp-client use-ipsec=yes` menerapkan (atau gagal menerapkan) Security
   Policy Database-nya sendiri secara internal untuk melindungi trafik
   L2TP — di luar kendali/kemampuan diagnosis dari sisi server BOSS App.
   **Keputusan eksplisit**: L2TP/IPsec ditandai sebagai *known limitation*
   dan sprint v0.6.3 tetap ditutup — OpenVPN dan WireGuard sudah fully
   functional dan terverifikasi nyata di router produksi yang sama, L2TP
   tidak memblokir keduanya. Detail arsitektur lengkap ada di
   `docs/ROADMAP.md`.

## v0.6.2 — VPN Server Node #1 (OpenVPN) & Hub-and-Spoke Routing ke FreeRADIUS

- Container Docker baru `openvpn` — dibangun sendiri dari `alpine:3.20` +
  paket `openvpn` (2.6.20) + `easy-rsa` (3.1.7) via apk, bukan image
  komunitas (`kylemanna/openvpn` terakhir update Des 2020). Satu-satunya
  service (selain `boss-nginx` 80/443) dengan host port publik: UDP 1194
  (BOSS-010, exception disengaja — NAS Mikrotik asli connect dari luar).
- `boss-network` sekarang punya IPAM subnet tetap (`172.28.0.0/24`) dan
  `freeradius` di-pin ke IP statis `172.28.0.10` — locked decision "FreeRADIUS
  selalu diakses di SATU IP internal tetap dari sisi Mikrotik" butuh alamat
  yang tidak pernah drift saat container di-recreate.
- Tabel baru `vpn_servers` (platform-level, bukan tenant/reseller-scoped —
  pola sama `payment_gateway_settings`) dan `vpn_accounts` (`cert_serial`,
  `revoked_at` untuk CRL, unique `internal_ip`). Tabel baru `vpn_ip_pool`
  (tidak diminta eksplisit di spec awal, ditambahkan karena alokasi IP
  race-condition-safe butuh pool of rows to lock — pola sama `odp_ports`
  v0.5.0, bukan tabel IP pool di spec, keputusan implementasi) —
  `VpnServer::provisionIpPool()` (via `App\Support\CidrRange`, unit-tested)
  meng-generate satu baris per host address usable di `subnet_cidr`.
- `App\Services\Network\VpnProvisioningService::provision()`/`revoke()` —
  alokasi IP di dalam `lockForUpdate()` transaction (cepat, commit dulu),
  BARU jalankan `easyrsa build-client-full` (lambat, di luar transaction —
  gagal di sini roll back alokasi IP, bukan menyisakan row "active" palsu).
  `revoke()` = `easyrsa revoke` + `gen-crl`, TANPA restart/reload daemon
  openvpn — dikonfirmasi dari dokumentasi resmi OpenVPN: CRL dibaca ulang
  otomatis di setiap koneksi baru/renegosiasi TLS.
- Arsitektur provisioning: `boss-app` dan `openvpn` berbagi volume Docker
  bernama (`vpn_pki`, `vpn_ccd`) — Laravel menjalankan `easyrsa` langsung
  (Process facade) terhadap PKI yang sama yang di-bootstrap container
  `openvpn` saat first boot, BUKAN docker exec dari host (tidak ada Docker
  socket yang di-mount ke `boss-app`).
- Isolasi jaringan hub-and-spoke: `client-config-dir` untuk `ifconfig-push`
  IP statis per-NAS, SATU `push route` global ke IP FreeRADIUS saja, iptables
  `FORWARD` default-DROP dengan satu `ACCEPT` eksplisit ke IP FreeRADIUS,
  MASQUERADE trafik keluar dari subnet VPN — NAS pelanggan tidak bisa reach
  `boss-postgresql`/`boss-redis`/container lain di `boss-network`.
- REST API `POST /nas/{nas}/vpn-account` (provision) dan
  `POST /vpn-accounts/{vpn_account}/revoke` — otorisasi diturunkan dari
  `NasPolicy::manage()` terhadap NAS pemilik (tidak ada `VpnAccountPolicy`
  terpisah, `vpn_accounts` tidak punya `reseller_id`/`tenant_id` sendiri,
  pola sama `odp_ports`/`work_order_photos`).

Bug nyata ditemukan & diperbaiki saat verifikasi end-to-end (bukan cuma
dites dengan mock — dibuktikan lewat `easyrsa` sungguhan dari container
`boss-app` terhadap PKI yang di-bootstrap container `openvpn`, provisioning
sungguhan lewat HTTP-equivalent service call, dan revoke sungguhan):
- `easyrsa init-pki` melakukan hard-reset (`rm -rf`) pada `--pki-dir` itu
  sendiri — gagal dengan `Resource busy` kalau `--pki-dir` PERSIS di root
  mount point volume Docker. Diperbaiki dengan memindahkan PKI ke
  subdirectory (`pki-data/pki`), bukan langsung di root mount.
- Volume shared butuh permission permisif (`chmod -R 0777` di entrypoint
  `openvpn`) karena `boss-app` (php-fpm worker jalan sebagai `www-data`,
  UID beda dari proses root di container `openvpn`) perlu menulis
  cert/key baru ke direktori yang sama.
- `Process::fake()` di Laravel mencocokkan pattern terhadap
  `Symfony\Process::getCommandline()` yang MENGUTIP tiap argumen
  (`'easyrsa' '--pki-dir=...'`) — pattern wildcard harus diawali `*`
  (`'*easyrsa*build-client-full*'`), bukan `'easyrsa*...'` polos, atau
  fake tidak pernah ter-trigger dan test diam-diam menjalankan proses asli.
- `docker/php/Dockerfile` menambah `openssl`/`easy-rsa` ke layer `apk add`
  yang SAMA dengan `linux-headers` (v0.6.1) — meng-invalidate cache layer
  `docker-php-ext-install sockets` sesudahnya, memicu kompilasi ulang dari
  nol (~7 menit) walau tidak ada perubahan pada extension itu sendiri.
  Bukan bug fungsional, dicatat sebagai pelajaran Dockerfile-layering untuk
  sprint berikutnya (taruh paket baru di layer terpisah kalau ingin cache
  tetap valid).

Out-of-scope v0.6.2, di-declare eksplisit sebagai backlog: WireGuard/L2TP
(v0.6.3), script generator Mikrotik siap-paste (v0.6.3), multi-node pool +
health-check otomatis + failover (v0.6.4, `vpn_servers` baru 1 baris manual
lewat tinker — belum ada `VpnServerController`/REST API karena CRUD-nya baru
jadi kebutuhan nyata saat multi-node), dynamic virtual server + CoA
(v0.6.5), force-disconnect sesi VPN yang sudah terkoneksi saat revoke (perlu
OpenVPN management interface, belum dibangun), Docker healthcheck untuk
`openvpn` (monitoring VPN node sungguhan adalah pekerjaan v0.6.4).

Detail lengkap ada di CLAUDE.md bagian "VPN Server Node #1 (v0.6.2)".

## v0.6.1 — FreeRADIUS Core & NAS Management

- Container Docker baru `freeradius-db` (Postgres 16, terpisah dari
  `boss-postgresql` — BOSS-009: `radius_db` logically separated dari
  `boss_db`, no cross-database join) dan `freeradius`
  (`freeradius/freeradius-server:3.2.10-alpine`, build custom di
  `docker/freeradius/`). Tidak ada host port dipublikasikan (BOSS-010) —
  belum ada NAS/VPN yang perlu menjangkaunya dari luar sampai v0.6.2.
- Schema PostgreSQL standar FreeRADIUS (`radcheck`, `radreply`,
  `radgroupcheck`, `radgroupreply`, `radusergroup`, `radacct`,
  `radpostauth`, `nas`, `nasreload`) diambil dari upstream
  `FreeRADIUS/freeradius-server` v3.2.x dan di-load otomatis lewat
  `docker-entrypoint-initdb.d` saat `freeradius-db` pertama kali start.
- `rlm_sql` diarahkan ke `radius_db` lewat `docker/freeradius/mods-available/sql`
  (dialect `postgresql`, driver `rlm_sql_postgresql`, connection string dari
  `$ENV{RADIUS_DB_*}`) — diverifikasi end-to-end: `radcheck` row manual ->
  `radclient auth` -> `Access-Accept` sungguhan, bukan cuma "container tidak
  crash".
- Tabel baru `nas` (di `boss_db`, BUKAN tabel `nas` bawaan FreeRADIUS di
  `radius_db` — nama sama, database beda) — inventaris router Mikrotik:
  `reseller_id` nullable (pola sama dengan `whatsapp_sessions`/
  `work_orders`), `mikrotik_ip` nullable sengaja (baru terisi lewat VPN
  provisioning v0.6.2), `api_password`/`radius_secret` encrypted,
  `auth_port`/`acct_port` nullable sampai port allocator v0.6.5,
  `coa_port` default 3799.
- `App\Services\Network\NasService` (CRUD + `testConnection()`) dan
  `App\Services\Network\Contracts\RouterOsGateway` (interface,
  implementasi nyata `RouterOsApiGateway` pakai
  `evilfreelancer/routeros-api-php` — butuh `ext-sockets`, baru
  ditambahkan ke `docker/php/Dockerfile`) — dibuat sebagai boundary
  eksplisit supaya test tidak perlu router sungguhan (bind fake
  implementasi lewat container, tidak ada `Http::fake()` karena
  protokolnya raw socket, bukan HTTP).
- REST API `GET/POST /nas`, `GET/PUT/DELETE /nas/{nas}`,
  `POST /nas/{nas}/test-connection` — reseller-scoped lewat
  `BelongsToResellerScope` + `NasPolicy` (pola identik
  Odp/Technician/WorkOrder Policy v0.5.0). Response tidak pernah
  menyertakan nilai asli `api_password`/`radius_secret`.
- Permission `nas.view`/`nas.manage` (super_admin-only, pola sama dengan
  `seedInstallationPermissions()`).
- `docs/ROADMAP.md` diperbarui: `v0.6.0` (FreeRADIUS, satu versi) dipecah
  jadi 5 sub-versi `v0.6.1`-`v0.6.5` untuk mereplikasi pola VPN+RADIUS
  MixRadius V3.2; `v0.6.1` (Mobile Self-Service Portal) yang lama digeser
  ke `v0.11.0`.

**Gap infrastruktur yang ditemukan & diperbaiki saat membangun** (sama
kelas dengan gap `.env`/build-image di sprint-sprint sebelumnya — bukan
scope baru, murni supaya container ini benar-benar bisa dipakai):
- `ext-sockets` gagal dikompilasi di image `php:8.4-fpm-alpine` karena
  Alpine tidak menyertakan kernel header lengkap secara default
  (`linux/sock_diag.h` hilang) — diperbaiki dengan menambah paket
  `linux-headers` ke `docker/php/Dockerfile` sebelum
  `docker-php-ext-install sockets`.
- `rlm_sql_postgresql.so` di image `freeradius/freeradius-server:*-alpine`
  gagal instantiate (`Error loading shared library libpq.so.5`) karena
  base image Alpine tidak menyertakan runtime client Postgres —
  diperbaiki dengan `apk add libpq` di `docker/freeradius/Dockerfile`.
- Sintaks substitusi environment variable FreeRADIUS yang benar di
  config statis (`mods-available/sql`) adalah `$ENV{VAR}` (gaya Perl),
  **bukan** `${env:VAR}` — percobaan pertama gagal dengan error
  `Reference "${env}" not found` karena `${...}` di FreeRADIUS adalah
  sintaks "rujuk nilai config lain", bukan environment-variable
  interpolation.

Detail lengkap ada di CLAUDE.md bagian "FreeRADIUS Core & NAS Management
(v0.6.1)".

## v0.5.0 — Installation (Work Order Teknisi)

- Tabel baru `odps` — inventory ODP (`code` unik per tenant, `latitude`/
  `longitude`, `total_ports`), `reseller_id` nullable (null = milik ISP A
  langsung), index `(latitude, longitude)` untuk query lokasi.
- Tabel baru `odp_ports` — satu baris per port fisik ODP (`port_number`,
  `status`: `available`/`reserved`/`used`/`damaged`, `subscription_id`
  nullable), unique `(odp_id, port_number)`. `Odp::provisionPorts()`
  auto-generate port 1..`total_ports` saat ODP dibuat lewat API (bukan
  model event — sengaja, supaya tidak collision dengan factory test).
- Tabel baru `technicians` — data teknisi (`user_id`, `name`, `phone`,
  `status`), `reseller_id` nullable sama pola dengan modul lain.
- Tabel baru `work_orders` — `reseller_id` didenormalisasi dari
  subscription, `status` state machine 8 nilai (`pending_odp_check` ->
  `pending_verification`/`odp_unavailable` -> `ready` -> `assigned` ->
  `in_progress` -> `completed`, `cancelled` dari status non-terminal
  manapun), `equipment_ready` placeholder manual (modul stok riil belum
  ada).
- Tabel baru `work_order_devices` (device_type ont/router/ap, mac_address,
  serial_number) dan `work_order_photos` (4 jenis wajib: odp/ont_device/
  signal_strength/house_front, unique 1 foto per jenis per WO).
- `App\Services\Installation\OdpLocatorService::findNearestAvailable()` —
  Haversine formula raw SQL (tanpa PostGIS), diverifikasi jalan identik di
  SQLite (test) dan Postgres, scoped ke reseller yang sama dengan customer
  (atau direct), hanya port `available`.
- `App\Services\Installation\WorkOrderService` — `createFromSubscription()`
  (cari & reserve port terdekat, atau `odp_unavailable` kalau tidak ada),
  `verify()`, `assignTechnician()`, `start()`, `complete()` (validasi
  legalitas transisi LEBIH DULU, baru validasi 4 foto + minimal 1 device
  lengkap; port -> `used`), `cancel()` (port kembali `available`).
  `App\Services\Installation\WorkOrderPhotoService::store()` — satu foto
  per jenis, replace file lama kalau upload ulang.
- REST API lengkap: `GET/POST /odps`, `GET/POST /technicians`,
  `GET/POST /work-orders` + `POST /subscriptions/{id}/work-order` +
  `verify`/`assign`/`start`/`photos`/`devices`/`complete`/`cancel`, semua
  scoped `reseller.context` + `OdpPolicy`/`TechnicianPolicy`/
  `WorkOrderPolicy` (permission `odps.*`/`technicians.*`/`work_orders.*`
  super_admin-only, reseller owner/staff lewat `reseller_users`
  membership).
### Deferred
- Modul stok/inventory barang riil (equipment_ready tetap manual)
- Notifikasi WhatsApp otomatis untuk event work order
- Komponen UI scan kamera html5-qrcode (endpoint API sudah siap)

## v0.4.0 — WhatsApp Gateway (Baileys, multi-sesi per reseller)

- Tabel baru `whatsapp_sessions` — satu sesi WhatsApp per reseller (`reseller_id`
  nullable, null = sesi "direct" ISP), `status` (`qr_pending`/`connected`/
  `disconnected`/`logged_out`), `qr_code_data`, `last_connected_at`/
  `last_disconnected_at`. Partial unique index terpisah untuk
  `reseller_id IS NOT NULL` (satu sesi per reseller) dan `reseller_id IS NULL`
  (maksimal satu sesi direct per tenant).
- Tabel baru `whatsapp_message_templates` — template per `event_type` (4 jenis:
  `invoice_due_reminder`, `payment_received`, `customer_registered`,
  `customer_suspended_reminder`), `reseller_id` nullable (null = default
  ISP-level), `is_active`. Partial unique index sama polanya dengan sessions.
- Tabel baru `whatsapp_message_logs` — audit trail tiap pesan (`customer_id`,
  `invoice_id` nullable, `phone_number`, `event_type`, `rendered_content`,
  `status`, `failed_reason`, `attempts`), index dedup `(invoice_id, event_type,
  created_at)` dan `(customer_id, event_type, created_at)` untuk guard
  reminder harian.
- Tabel baru `whatsapp_gateway_settings` — singleton platform-level (rate
  limit delay/batch size/jeda batch/jadwal harian), posisi sama seperti
  `payment_gateway_settings`.
- `App\Support\WhatsappHmac` — HMAC-SHA256 signing/verification internal
  Laravel<->Node, timestamp + toleransi 5 menit (beda dari verifikasi
  static-token Xendit).
- `App\Services\Whatsapp\WhatsappGatewayService::buildAndQueue()` — resolve
  template (override reseller > default ISP), render variabel, simpan log,
  dispatch `SendWhatsappMessageJob` ke queue `whatsapp-{session_key}`.
  `App\Services\Whatsapp\WhatsappTemplateService::resolve()`/`render()`.
  `App\Services\Whatsapp\WhatsappSessionService` — verifikasi webhook +
  reconciliation hourly dari Node gateway.
- `App\Jobs\SendWhatsappMessageJob` — rate limit delay (random 5-10 detik),
  retry max 3x dengan backoff 30s/2menit/5menit, POST HMAC-signed ke Node
  service.
- 3 scheduled command baru: `whatsapp:send-due-reminders` (H-5 & H-0, dedup
  harian, self-gate terhadap `daily_schedule_times`), `whatsapp:send-suspended-reminders`
  (harian selama status masih suspend, berhenti otomatis), `whatsapp:check-session-health`
  (hourly, reconcile status sesi dari Node gateway).
- Hook terintegrasi ke `InvoiceService::markPaid()` (event `payment_received`,
  signature TIDAK diubah) dan `RegistrationService::register()` (event
  `customer_registered`, di luar `DB::transaction()`).
- Endpoint publik `POST /api/v1/whatsapp/webhook/session-status` (HMAC
  verified, always 200) + REST API sessions/templates/message-logs/settings
  (scoped via `BelongsToResellerScope` + `WhatsappSessionPolicy`/
  `WhatsappMessageTemplatePolicy`/`WhatsappMessageLogPolicy`/
  `WhatsappGatewaySettingsPolicy`).
- Node.js service baru `whatsapp-gateway/` (container `whatsapp-gateway`,
  internal-only, tanpa host port) — multi-session Baileys
  (`@whiskeysockets/baileys`), auth state per sesi di volume
  `whatsapp-gateway/auth_state/{session_key}/`, endpoint
  `/sessions/{key}/send|qr|health` + `/sessions` (list), webhook balik ke
  Laravel di setiap `connection.update`.
- Container baru `boss-whatsapp-worker` — `queue:work` dengan daftar queue
  dinamis dari `whatsapp:queue-names` (artisan command baru), restart tiap 5
  menit (pola sama dengan `boss-scheduler`) supaya sesi reseller baru
  otomatis ikut terdengar.
- Livewire `Whatsapp\WhatsappGatewayIndex` (`/whatsapp-gateway`, cluster
  sidebar baru "Komunikasi") — reseller: tab Konfigurasi (QR)/Template/
  Antrian scoped ke reseller sendiri; ISP admin: tab Overview semua sesi +
  Template default + Antrian gabungan + Rate Limit settings.
- Permission baru: `whatsapp_gateway.view`/`.manage`,
  `whatsapp_gateway_settings.view`/`.manage` (super_admin-only — reseller
  owner/staff diotorisasi lewat `reseller_users` membership, bukan Spatie
  permission, sama pola dengan reseller/tax engine).
- `payment_gateway:import-env`-style one-time command:
  `payment-gateway:import-env` tidak berubah; tambahan `WHATSAPP_GATEWAY_URL`/
  `WHATSAPP_GATEWAY_HMAC_SECRET` di `.env.example` (root + `app/`) dan
  `config('services.whatsapp_gateway.*')`.
### Deferred
- Two-way messaging + integrasi Chatwoot
- Overdue reminder berulang (sengaja tidak ada sama sekali)
- Notifikasi work order teknisi / outage alert
- Rate limit setting per-reseller (sprint ini global saja)
- Auto-refund, retry payment flow, partial payment/cicilan, proration
  subscription (tetap deferred dari v0.3.4/v0.3.5)

## v0.3.5 — Payment Gateway (Xendit)

- Tabel baru `payments` — satu baris per attempt/instance pembayaran
  (`tenant_id`, `invoice_id`, `xendit_reference_id`, `channel_type`, `amount`,
  `status`, `paid_at`, `raw_response` jsonb), tenant-scoped via
  `BelongsToTenant`.
- Tabel baru `payment_webhook_logs` — audit trail platform-wide (sengaja
  TANPA `tenant_id`/FK), `xendit_event_id` UNIQUE sebagai backstop
  idempotency, `payload` jsonb, `signature_valid`, `processed_at`,
  `processing_result`.
- Enum baru: `App\Enums\PaymentStatus` (`pending`, `paid`, `failed`,
  `expired`), `App\Enums\WebhookProcessingResult` (`applied`, `duplicate`,
  `rejected_signature`, `rejected_amount_mismatch`, dan satu tambahan
  `rejected_invoice_not_found` di luar daftar awal — kegagalan yang genuinely
  berbeda dari amount-mismatch, kolomnya string biasa jadi aman ditambah).
  (`App\Enums\PaymentChannelType`, 3 case tetap, sempat ada di Fase A-G —
  **dihapus lagi di Fase H**, lihat bawah.)
- `App\Services\Payment\XenditGatewayService` — wrapper HTTP murni ke
  `https://api.xendit.co` (Basic Auth pakai secret key), tidak tahu apa-apa
  soal `Invoice`. Constructor menolak beroperasi (`RuntimeException`) kalau
  `XENDIT_IS_PRODUCTION=true` tapi `APP_ENV` bukan `production` — guard
  eksplisit supaya sandbox key tidak bisa "ke-upgrade" diam-diam.
- `App\Services\Payment\PaymentService` — `createPaymentFor()` (invoice +
  channel → panggil gateway sesuai channel → simpan `Payment`) dan
  `handleWebhook()` dengan urutan tetap: (1) verifikasi `x-callback-token`
  lebih dulu, tolak sebelum payload disentuh sama sekali kalau invalid;
  (2) dalam DB transaction, cek idempotency by `xendit_event_id`
  (`lockForUpdate`); (3) exact match `payload.amount` vs
  `invoice.grand_total` (bukan `>=`); (4) baru panggil
  `InvoiceService::markPaid()`. `invoice_number` (BUKAN `id` numerik) dipakai
  sebagai Xendit `external_id` di semua channel.
- Webhook endpoint publik `POST /api/v1/webhooks/xendit` (di luar
  `auth:sanctum`, throttle 60/menit) — SELALU balas HTTP 200 apa pun hasil
  internalnya (applied/duplicate/rejected/error) supaya Xendit berhenti
  retry; error internal ditangkap dan dicatat, tidak pernah bocor ke
  response.
- REST API baru: `GET/POST /api/v1/invoices/{invoice}/payments` (list +
  create payment attempt), permission `invoice.manage`/`invoice.view`
  existing dari v0.3.4, di dalam grup `reseller.context`.
- Livewire `Billing\ReconciliationReport` (`/payment-reconciliation`) —
  laporan read-only: invoice berstatus `paid` dicocokkan dengan `Payment`
  ber-status `paid` miliknya (baris tanpa match ditandai "ANOMALY"), plus
  daftar `PaymentWebhookLog` yang hasilnya bukan `applied`. **Tidak ada
  tombol perbaikan otomatis** — sengaja murni laporan/audit.
- **Keputusan arsitektur yang dikonfirmasi eksplisit oleh Agung**: endpoint
  manual `PATCH /api/v1/invoices/{invoice}/paid` (dari v0.3.4) **dipertahankan
  apa adanya**, meski tidak melalui verifikasi pembayaran sama sekali.
  Konsekuensi: `InvoiceService::markPaid()` sekarang punya dua jalur
  pemanggil yang sah — endpoint admin manual (tanpa verifikasi) dan webhook
  Xendit (dengan verifikasi penuh: signature + idempotency + exact amount
  match). Jangan "bersihkan" ini secara sepihak di sprint berikutnya; lihat
  `docs/ROADMAP.md` dan CLAUDE.md untuk detail.
- Config: `XENDIT_IS_PRODUCTION` tetap di root `.env`/`config('services.xendit.*')`
  (guard sandbox, lihat di bawah) — `XENDIT_SECRET_KEY`/`XENDIT_CALLBACK_TOKEN`
  di root `.env` HANYA dipakai untuk migrasi awal (lihat Fase H), bukan lagi
  sumber runtime. Tidak pernah hardcoded atau ter-commit.

### Fase H (amendment, sebelum commit pertama — bukan sprint baru)

Penambahan scope dikonfirmasi Agung sebelum branch ini di-commit: UI
Pengaturan Payment Gateway ala referensi MikRadius. Mengubah dua kontrak inti
dari Fase A-G di atas (bukan cuma penambahan):

- Tabel baru `payment_gateway_channels` — katalog channel Xendit yang bisa
  diatur admin (`code` unique, `label`, `category` enum
  `App\Enums\PaymentGatewayChannelCategory`, `enabled`). Diseed lewat
  `PaymentGatewayChannelSeeder` (18 channel: 9 bank VA, credit card, 2 retail
  outlet, 4 e-wallet, QRIS, Xendit Invoice — semua `enabled=false` sampai
  admin mengaktifkan lewat UI).
- Tabel baru `payment_gateway_settings` — singleton platform-level (id=1,
  dijaga oleh service, bukan constraint DB) menyimpan `xendit_secret_key`/
  `xendit_webhook_token` (cast `encrypted`), `is_configured`, `updated_by`.
- **`payments.channel_type` bukan lagi enum tetap** — `App\Enums\PaymentChannelType`
  dihapus. Sekarang varchar yang mereferensi `payment_gateway_channels.code`
  (tanpa hard FK, divalidasi di `PaymentService`). Migration
  `remap_legacy_payment_channel_types` membackfill baris lama Fase A-G
  (`virtual_account`→`BRI_VA`, `qris`→`QRIS`, `invoice`→`XENDIT_INVOICE`) agar
  tetap valid di bawah vocabulary baru — kolomnya sendiri sudah varchar sejak
  awal, jadi ini murni migrasi data, bukan alter tipe kolom.
- `App\Services\Payment\PaymentGatewaySettingsService` — satu-satunya
  pembaca/penulis `payment_gateway_settings`/`payment_gateway_channels` yang
  sah: `getSecretKey()`/`getWebhookToken()` (di-cache), `update()` (transaction,
  blank submit tidak menghapus value tersimpan, invalidate cache setelah
  commit), `isChannelEnabled()`/`enabledChannels()`.
- `XenditGatewayService`/`PaymentService::verifySignature()` **direfactor**
  untuk membaca secret/token dari service di atas, bukan lagi
  `config('services.xendit.secret_key'/'callback_token')`. `PaymentService::createPaymentFor()`
  sekarang menolak channel yang ada di katalog tapi `enabled=false`, dan
  channel kategori `ewallet`/`retail_outlet`/`credit_card` (ada di katalog
  untuk checklist UI, TAPI belum ada integrasi API Xendit-nya — hanya
  `bank_transfer_va`/`qris`/`invoice` yang benar-benar bisa dipakai sprint
  ini).
- Livewire `Settings\PaymentGatewaySettings` (`/settings/payment-gateway`,
  permission `payment_gateway_settings.manage`/`.view`, super_admin-only —
  lebih ketat dari `invoices.*`) — field API Secret/Webhook Token masked,
  tidak pernah render nilai asli (placeholder "tersimpan, diubah: {tanggal}"),
  submit kosong tidak mengubah value tersimpan, checklist channel per
  kategori, validasi minimal 1 channel aktif.
- Command manual `php artisan payment-gateway:import-env` — sekali jalan,
  mengimpor `XENDIT_SECRET_KEY`/`XENDIT_CALLBACK_TOKEN` lama dari `.env` ke
  `payment_gateway_settings`. Tidak dijalankan otomatis dari migration/seeder.
- Tests tambahan: `PaymentGatewaySettingsServiceTest` (roundtrip encrypted,
  cache invalidation, singleton, sync channel), `PaymentGatewaySettingsLivewireTest`
  (masked placeholder, blank-submit tidak menghapus, validasi minimal 1
  channel, non-admin forbidden), plus 1 test baru di `PaymentServiceSafetyTest`
  (channel disabled ditolak). Total 149/149 test suite passing.

- **Di luar scope, sengaja di-declare sebagai backlog**: notifikasi
  pembayaran via WhatsApp/Baileys (nunggu v0.4.0), auto-refund otomatis,
  retry payment flow (UI maupun service), partial payment/cicilan, proration
  subscription (masih deferred dari v0.3.4), dan integrasi Xendit API nyata
  untuk channel ewallet/retail_outlet/credit_card (baru terdaftar di katalog,
  belum bisa dipakai membuat payment).

## v0.3.4 — Invoicing Core

- Tabel baru `subscriptions` — plan berlangganan per customer.
  `reseller_id`/`reseller_package_pricing_id` **ada sejak migration pertama**
  (dependency wajib dari v0.3.2/v0.3.3, bukan retrofit): `reseller_id`
  didenormalisasi dari `customers.reseller_id` saat dibuat,
  `reseller_package_pricing_id` nullable (null untuk direct-retail — harga
  di-set manual di `monthly_amount`, karena tidak ada katalog `packages` ISP
  di codebase manapun). `billing_cycle_day` (1–31) jadi acuan tanggal jatuh
  tempo bulanan.
- Tabel baru `invoices` + `invoice_line_items`. Nomor invoice **per-reseller**
  (`INV/{kode_reseller}/{tahun}/{bulan}/{sequence 6 digit}`, `INV/DIRECT/...`
  untuk direct-retail — keputusan dikonfirmasi eksplisit sebelum migration
  ditulis) via `InvoiceNumberService` + tabel `invoice_number_sequences`
  (partial unique index Postgres, pola sama dengan `reseller_tax_policies`).
  `resellers.invoice_code` (kolom baru) auto-derive dari slug kalau admin
  tidak set manual.
- **State machine invoice** (`App\Enums\InvoiceStatus`, method
  `canTransitionTo()` mirip `CustomerStatus`): `draft → pending →
  (paid | overdue) → paid`; semua state non-terminal bisa `cancelled`;
  `paid`/`cancelled` terminal. Transisi tidak valid melempar
  `App\Exceptions\InvalidInvoiceStatusTransitionException` (pola sama
  dengan `InvalidStatusTransitionException` milik `Customer` di v0.2.0),
  bukan raw exception generik.
- **`InvoiceService::generateForPeriod()` memenuhi kontrak wajib v0.3.3**:
  memanggil `TaxCalculationService::calculateForAmount()` lalu
  `::writeLedgerEntry()` — `grand_total` invoice selalu dari
  `$breakdown->grandTotal`, tidak pernah dihitung ulang manual.
  Idempoten terhadap subscription+periode yang sama (guard di dalam
  transaction, unique constraint DB sebagai backstop terakhir).
- **Command terjadwal baru** (`boss-scheduler`, daily): `GenerateDueInvoices`
  (generate invoice untuk subscription aktif yang jatuh tempo H-7 — angka 7
  dikonfirmasi eksplisit sebagai keputusan, bukan hardcode diam-diam, via
  flag `--lead-days`) langsung auto-issue ke `pending`; `MarkOverdueInvoices`
  (ubah `pending` yang `due_date`-nya lewat jadi `overdue`).
- **Keputusan arsitektur yang dikonfirmasi eksplisit sebelum migration**
  (sesuai instruksi sprint): nomor invoice per-reseller (bukan sequence
  global), due date dari `billing_cycle_day` + generate H-7, overdue via job
  otomatis harian.
- **Known limitation, sengaja di-defer** (bukan silent gap — lihat
  `docs/ROADMAP.md`): tidak ada proration. Subscription yang mulai/berhenti
  di tengah periode billing tetap ditagih penuh satu periode.
- **Dua bug nyata ditemukan & diperbaiki selama development**:
  1. `InvoiceService::generateForPeriod()` awalnya mengembalikan
     `$invoice->fresh()` — method itu membuat instance BARU dari database,
     me-reset properti `wasRecentlyCreated` Eloquent ke `false` walau baris
     baru saja dibuat. Ini membuat `GenerateDueInvoices` gagal mendeteksi
     invoice yang baru dibuat dan tidak memanggil `markPending()` (invoice
     tertinggal di status `draft`). Fix: pakai `->load()`, bukan `->fresh()`.
  2. **Bug lintas-driver yang meluas** (juga mempengaruhi kode v0.3.3 yang
     sudah ter-tag): kolom ber-cast `'date'` bisa tersimpan dengan sufiks
     waktu di SQLite (dipakai test suite) meski tidak di Postgres (dev/prod),
     membuat `->where('kolom', '<=', $tanggal->toDateString())` gagal cocok
     tepat di tanggal yang sama persis. Fix: `->whereDate(...)` di seluruh
     `TaxCalculationService`, `ResellerTaxPolicyService`,
     `RemittanceSummaryService`, `InvoiceService`, `MarkOverdueInvoices`,
     `TaxLedgerController`, `RemittanceSummaryController`. Detail lengkap +
     alasan supaya tidak terulang di sprint berikutnya: lihat `CLAUDE.md`
     bagian "Cross-database date comparison gotcha".
- **REST API**: `GET/POST /api/v1/subscriptions` +
  `PATCH .../suspend|reactivate|cancel`, `GET /api/v1/invoices` +
  `POST /api/v1/invoices/generate` + `PATCH .../pending|paid|cancel`.
  Permission baru `subscriptions.*`/`invoices.*` — **beda dari pola
  super_admin-only ketat di v0.3.2/v0.3.3**: role `billing` (ada sejak
  v0.1.0, belum pernah dapat permission apa pun) juga diberi akses, karena
  operasional invoice adalah pekerjaan harian staff billing, bukan
  keputusan level admin seperti konfigurasi reseller/kebijakan pajak.
  Reseller owner/staff tetap read-only lewat keanggotaan `reseller_users`
  (`SubscriptionPolicy`/`InvoicePolicy`), sama seperti modul lain.
- **Livewire UI**: `Billing\SubscriptionIndex` (CRUD + tombol Generate
  Invoice Now/suspend/reactivate/cancel), `Billing\InvoiceIndex` (filter
  status + tombol transisi sesuai state machine). Masuk cluster sidebar
  "Billing & Finance" yang sudah ada dari v0.3.3.
- Tests: 125/125 passing (119 existing + 6 file test baru mencakup generate
  invoice normal, generate dengan burden reseller `split`/`reseller_borne`,
  state machine lengkap, validasi no-duplicate per subscription+periode, dan
  command terjadwal — lihat `tests/Feature/Api/SubscriptionInvoiceApiTest.php`,
  `tests/Feature/Billing/`.

## v0.3.3 — Regulatory Tax Engine

- Tabel baru `tax_components` — katalog pajak/pungutan dinamis (`code`
  stable identifier mis. `PPN`/`BHP_USO`/`PPH_BADAN`, `name` boleh di-rename
  admin, `type` `percentage`/`fixed`, `rate`), effective-dated
  (`effective_from`/`effective_to`) — perubahan tarif **tidak pernah**
  mengubah baris lama, selalu insert baris baru dengan `effective_from`
  baru lewat `TaxComponentService::updateRate()`, menutup baris lama di
  `effective_to`. Riwayat tarif jadi audit trail permanen.
- Tabel baru `reseller_tax_policies` — siapa menanggung pajak apa
  (`burden`: `customer_borne`/`reseller_borne`/`split`, `split_ratio` %
  ditanggung customer kalau `split`), per reseller **atau** direct-retail
  (`reseller_id` nullable). Partial unique index Postgres (bukan constraint
  biasa — `reseller_id` nullable butuh dua index terpisah, `WHERE reseller_id
  IS [NOT] NULL`) mencegah duplikasi policy aktif untuk kombinasi
  tenant+reseller+component+effective_from yang sama.
- Tabel baru `reseller_tax_ledger` — baris pajak per transaksi, snapshot
  `rate_applied`/`burden_applied` saat kalkulasi (tidak berubah walau
  `tax_components`/`reseller_tax_policies` di-update kemudian — audit
  trail). `reference_type`/`reference_id` polymorphic generic **tanpa** FK
  constraint (akan diisi `App\Models\Invoice` dst mulai v0.3.4 — lihat
  kontrak integrasi di `CLAUDE.md`). `source` (`seeded`/`system`) membedakan
  data uji coba dari data asli nanti.
- Tabel baru `komdigi_remittance_summary` — agregat bulanan per
  reseller×tax_component (termasuk baris direct-retail terpisah, sama pola
  partial-unique-index dengan `reseller_tax_policies`), dibuat via
  `RemittanceSummaryService::generateForPeriod()`.
- **Service layer (BOSS-006)**: `TaxComponentService` (create, updateRate
  effective-dated, toggleActive), `ResellerTaxPolicyService` (setPolicy
  dengan validasi split_ratio 0–100, getActivePolicies dengan fallback
  reseller-specific → direct-retail), `TaxCalculationService`
  (calculateForAmount → `App\DataTransferObjects\TaxBreakdown`,
  writeLedgerEntry — **kontrak stabil untuk v0.3.4**, lihat CLAUDE.md),
  `RemittanceSummaryService` (generateForPeriod, finalize).
- **Keputusan desain kunci**: policy↔component di-resolve lewat `code`
  (stable identifier), bukan `tax_component_id` mentah — supaya kesepakatan
  burden-sharing reseller tidak perlu di-set ulang setiap kali pemerintah
  mengubah tarif pajak (`updateRate()` selalu insert baris baru dengan id
  berbeda, code sama). Ditemukan sebagai bug saat testing (`calculateForAmount`
  mengembalikan tax=0 untuk periode setelah rate change), diperbaiki di
  `ResellerTaxPolicyService::getActivePolicies()`.
- **Bug tersembunyi lain yang ditemukan+diperbaiki**: `Illuminate\Database\Eloquent\Collection::merge()`
  di-override Laravel untuk merge berbasis primary key model, mengabaikan
  key kustom dari `keyBy()` — `getActivePolicies()` awalnya salah
  men-dedupe policy reseller-specific vs direct-retail karena ini. Fix:
  `->toBase()` sebelum `merge()` untuk kembali ke `Illuminate\Support\Collection`
  biasa yang merge berbasis key array, bukan primary key model.
- **REST API**: `GET/POST/PUT /api/v1/tax-components` +
  `POST .../update-rate` (admin-only), `GET/POST/PUT /api/v1/reseller-tax-policies`
  (admin + reseller owner scoped via `ResellerContext`, staff read-only),
  `GET /api/v1/tax-ledger`, `GET /api/v1/remittance-summary` +
  `POST .../generate` (admin-only, keduanya — ledger/summary detail belum
  diekspos ke reseller di sprint ini). Permission baru `tax_components.*`,
  `reseller_tax_policies.*`, `tax_ledger.view`, `remittance_summary.*` —
  hanya `super_admin`, mengikuti pola ketat `resellers.*` di v0.3.2 (role
  `billing`/`finance` TIDAK otomatis dapat akses).
- **Livewire UI**: `Tax\TaxComponentIndex` (CRUD + tombol "Update Rate"
  effective-dating), `Tax\ResellerTaxPolicyIndex` (admin pilih reseller
  manapun/direct-retail, reseller owner ter-scope otomatis ke reseller
  miliknya). Sidebar cluster baru "Billing & Finance".
- **Scope disesuaikan dari rencana awal** (fondasi tax engine saja, TANPA
  hook otomatis ke invoicing — invoicing core baru di v0.3.4): semua data
  transaksi diuji via `TaxEngineDummyDataSeeder` (local-only,
  `source='seeded'`), bukan trigger dari invoice sungguhan.
- Tests: 113/113 passing (105 existing + 8 file test baru mencakup
  kalkulasi percentage/fixed, split ratio, remittance aggregation,
  effective dating, dan otorisasi reseller owner/staff — lihat
  `tests/Feature/Api/TaxComponentApiTest.php`,
  `tests/Feature/Api/ResellerTaxPolicyApiTest.php`,
  `tests/Feature/Tax/`).

## v0.3.2 — Multi-Tenant Reseller

- Tabel baru `resellers` (child dari `tenant` — punya `tenant_id`, pakai
  trait `BelongsToTenant` yang sama seperti `Customer`/`Agent`), `slug`
  unique per tenant, `status` (`active`/`suspended`), soft delete.
- Tabel pivot `reseller_users` (`reseller_id`+`user_id`, `role`
  `owner`/`staff`, `status` `active`/`inactive`) — reseller bisa punya
  banyak staff. "Detach" staff (`DELETE /resellers/{id}/users/{user}`)
  sengaja soft: hanya mengubah `status` jadi `inactive`, tidak menghapus
  baris, supaya riwayat keanggotaan tetap ada.
- Tabel baru `reseller_package_pricing` — pricing package yang dibuat
  reseller sendiri untuk dijual ke customer-nya. **Tanpa `base_package_id`**:
  tidak ada tabel katalog `packages` ISP di codebase manapun sejauh ini,
  jadi setiap baris independen; `is_custom` murni flag kategorisasi manual.
- `customers.reseller_id` (nullable, `ON DELETE SET NULL`) — customer bisa
  milik reseller atau jadi direct customer ISP (`reseller_id` null).
- **Reseller context resolution**: middleware baru `ResolveResellerContext`
  (alias `reseller.context`) menentukan "user ini beroperasi sebagai
  reseller yang mana" dari keanggotaan `reseller_users` aktifnya, disimpan
  di `App\Support\ResellerContext` (container-bound singleton per-request,
  sengaja bukan session — lebih mudah di-test). `App\Models\Scopes\ResellerScope`
  (dipasang lewat trait opsional `BelongsToResellerScope` di `Customer` dan
  `ResellerPackagePricing`) otomatis memfilter query ke reseller itu **hanya
  kalau context ter-resolve** — user ISP admin/staff internal (tanpa
  keanggotaan reseller apa pun) tetap melihat semua data, sama seperti pola
  `TenantScope` untuk multi-tenancy. Middleware ini didaftarkan dengan
  prioritas eksplisit di depan `SubstituteBindings` (lihat `bootstrap/app.php`)
  supaya scope sudah aktif *sebelum* route-model-binding jalan — tanpa itu,
  akses ke package-pricing/customer milik reseller lain menghasilkan 403
  (baru ditolak di Policy) alih-alih 404 (ditolak dari resolusi binding-nya
  sendiri, isolasi yang lebih ketat, konsisten dengan `TenantIsolationTest`).
- Permission baru `resellers.view`/`resellers.manage`, hanya diberikan ke
  `super_admin` — reseller owner/staff diotorisasi lewat keanggotaan
  `reseller_users` mereka sendiri (`ResellerPolicy`, `CustomerPolicy`,
  `ResellerPackagePricingPolicy`), bukan lewat role/permission Spatie, karena
  mereka user eksternal (bisnis reseller), bukan staff internal ISP.
- **REST API (BOSS-006)**: `GET/POST /api/v1/resellers`,
  `GET/PUT/DELETE /api/v1/resellers/{reseller}`,
  `GET/POST /api/v1/resellers/{reseller}/users`,
  `DELETE /api/v1/resellers/{reseller}/users/{user}`,
  `GET/POST /api/v1/reseller-package-pricing`,
  `GET/PUT/DELETE /api/v1/reseller-package-pricing/{pricing}`. Business
  logic di `ResellerService`/`ResellerPackagePricingService`, dipakai bareng
  API controller dan komponen Livewire (`Resellers\ResellerIndex`,
  `Resellers\ResellerShow`, `Resellers\PackagePricingIndex`) — masuk sidebar
  cluster baru "Operasional". Lihat `docs/API.md`.
- **Scope disesuaikan dari rencana awal setelah inspeksi codebase** (lihat
  `docs/ROADMAP.md` untuk catatan dependency lengkap): tidak ada tabel
  `subscriptions` atau katalog `packages` ISP di codebase manapun sebelum
  sprint ini — keduanya baru direncanakan lahir di v0.3.4 (Invoicing Core).
  Bagian skema yang bergantung padanya (`subscriptions.reseller_id`,
  `subscriptions.reseller_package_pricing_id`, `reseller_package_pricing.base_package_id`)
  sengaja **tidak** dibuat di v0.3.2 — dicatat sebagai dependency wajib untuk
  v0.3.4 saat `subscriptions` benar-benar lahir, supaya v0.3.2 tetap sesuai
  RULE BOSS-003 (stay in scope) dan tidak diam-diam melahirkan desain
  `subscriptions` darurat yang bisa tabrakan dengan desain resmi nanti.
- **Bug infrastruktur ke-4 ditemukan & diperbaiki** (pola sama dengan 3 bug
  v0.1.0 yang sudah didokumentasikan di `CLAUDE.md`): root `.env` (dipakai
  Docker Compose sebagai `env_file`) punya `APP_ENV=production` padahal
  `app/.env` bilang `local`, dan process env container menang atas `.env` —
  server dev/sprint ini (`45.123.142.242`, satu-satunya server yang
  didokumentasikan di `docs/DEPLOYMENT.md`, direncanakan jadi production
  in-place saat go-live, bukan diganti server terpisah) diam-diam selalu
  `app()->environment() === 'production'` sejak awal. Diperbaiki dengan
  mengubah root `.env` (gitignored, bukan `.env.example`) jadi
  `APP_ENV=local` dan me-recreate container `boss-app`/`boss-worker`/
  `boss-scheduler`. Detail lengkap + reminder untuk flip balik ke
  `production` saat go-live sungguhan: lihat `CLAUDE.md`.
- Tests: 90/90 passing (84 existing + 6 file test baru mencakup CRUD
  reseller, staff management, package pricing CRUD, dan isolasi scope
  reseller — lihat `tests/Feature/Api/ResellerApiTest.php`,
  `tests/Feature/Api/ResellerPackagePricingApiTest.php`,
  `tests/Feature/Resellers/ResellerScopeIsolationTest.php`).

## v0.3.1 — Personalization & Navigation

- **Theme customization**: primary & text color custom per user, disimpan di
  `user_preferences`, di-apply lewat CSS variables (Tailwind v4 `@theme`),
  live preview instan via Alpine sebelum disimpan.
- **Language switcher**: localization Laravel (`lang/id.json`, `lang/en.json`),
  middleware `SetLocale` (resolusi: session → preferensi user → default
  config), persist per user setelah login.
- **Sidebar cluster-dropdown**: grouping menu collapsible per cluster, state
  collapse tersimpan di `localStorage`, highlight active route.
- **Dashboard widget selector**: halaman `/dashboard` baru dengan 4 widget
  (Total Pelanggan, Pelanggan Terbaru, Status Registrasi, Agent Referral
  Teratas), visibility widget dikonfigurasi per user dan tersimpan di
  `user_preferences.dashboard_widgets`.
- Stack tetap Laravel + Blade + Livewire + Alpine.js + Tailwind — tidak ada
  penambahan framework frontend baru (bukan React/Next.js).
- **REST API (BOSS-006 gap closure)**: `POST /api/v1/registrations`,
  `GET /api/v1/referrals` (v0.3.0), dan `GET`/`PUT
  /api/v1/settings/{theme,locale,dashboard-widgets}` (v0.3.1) — sebelumnya
  kedua modul ini hanya punya UI Livewire tanpa REST API, melanggar aturan
  API-first. Business logic diekstrak/reuse lewat Service class
  (`ThemeSettingsService`, `LocaleService`, `DashboardWidgetService`,
  `RegistrationService`) yang dipakai bareng oleh controller API dan
  komponen Livewire. Lihat `docs/API.md`.

## v0.3.0 — Registration & Referral

- Tabel `agents` (tipe `sales`/`teknisi`/`freelance`/`admin`, opsional
  ter-link ke akun `users`) dan `commission_ledger` (status
  `pending`/`eligible`/`approved`/`paid`/`rejected`).
- Kolom tambahan di `customers`: `referred_by_agent_id`, `registration_status`
  (`registered`/`installed`/`active`), `registration_channel`, plus `nik`,
  `latitude`/`longitude`, `package`.
- `RegistrationService`: registrasi pelanggan transaksional — buat baris
  `commission_ledger` status `pending` otomatis kalau ada agent yang
  mereferensikan, tidak membuat apa pun kalau registrasi tanpa referral.
- Livewire `RegisterCustomer` (`/customers/register`) — dropdown agent
  referral auto-terisi & readonly untuk role sales/teknisi/freelance, manual
  untuk admin.
- Permission `register-customer` di-assign ke role existing (`super_admin`,
  `sales_internal`, `teknisi`, `sales_freelance`) — tidak ada role baru.
- `AgentSeeder`: 3 agent dummy untuk testing.

## v0.2.0 — Customer CRM

- Data pelanggan (`customers`): profil, alamat, telepon utama, status
  lifecycle (`prospek`/`aktif`/`suspend`/`non_aktif`/`blacklist`) dengan
  validasi transisi.
- Kontak keluarga (`customer_contacts`): access level (`full`/`view_only`/
  `emergency`), permission flags, invariant "tepat satu authorized contact
  per pelanggan".
- Customer timeline (`customer_timeline_entries`): log otomatis (Model
  Observer) untuk semua perubahan status/profil/kontak, read-only via API.
- Permission granular Spatie per modul (`customers.view`, `customers.manage`,
  `customer_contacts.manage`, `customer_timeline.view`).
- API `Api/V1` lengkap (Migration → Enum → Model → Policy → Form Request →
  Action → Resource → Controller) + Livewire UI (`/customers`,
  `/customers/{id}`).
- **Fondasi multi-tenancy row-level**: tabel `tenants`, trait
  `BelongsToTenant` + `TenantScope` (global scope otomatis), diterapkan ke
  `Customer`/`CustomerContact`/`CustomerTimelineEntry`, kolom `tenant_id`
  wajib di `users`. `super_admin` tetap tenant-scoped (bukan role
  lintas-tenant).
- `DemoUsersSeeder`: satu tenant demo + satu user per role untuk testing
  manual.
- Perbaikan bug laten dari v0.1.0 (ditemukan saat membangun sprint ini):
  - Migration Sanctum (`personal_access_tokens`) tidak pernah di-publish —
    autentikasi token API tidak pernah benar-benar berfungsi.
  - Fortify tidak punya view login ter-bind — `/login` selalu 500.
  - `phpunit.xml` gagal mengisolasi test ke SQLite in-memory — seluruh test
    diam-diam berjalan ke database Postgres dev sungguhan.

## v0.1.0 — Foundation

- Scaffold Laravel 12 / PHP 8.4, Docker Compose (Nginx, Postgres, Redis,
  worker, scheduler).
- Fortify (auth), Sanctum (API token), Spatie Permission (role) — 8 role
  dasar: `super_admin`, `noc`, `customer_service`, `teknisi`, `billing`,
  `sales_internal`, `sales_freelance`, `finance`.
- `GET /api/v1/health` — health check app/database/redis.
- UFW + Fail2ban, backup script terjadwal.
