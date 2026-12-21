// v0.29.2 (channel boss-hosts) — daftar perangkat terhubung (Connected Clients
// v0.7.6) + pemetaan klien->SSID. Channel TERPISAH dari boss-discovery supaya
// fault penemuan host tidak menghentikan baca struktur WAN/WLAN, dan sebaliknya
// (Keputusan D: connected hosts DIPERTAHANKAN).
//
// {path: hourly} (Keputusan D) — daftar host berubah lebih sering daripada
// struktur WAN/WLAN, jadi penemuan-ulang 1x/jam (bukan daily), TETAPI tidak
// lagi `minutes` (60 dtk) yang me-re-walk pohon TIAP Inform = akar
// non-konvergensi lama. SyncCpeConnectedHosts (poll 5 menit) membaca nilai
// tersimpan; data ter-refresh per jam sudah cukup untuk "Terakhir Terlihat".
// Dibaca CpeConnectedHostsService::syncFromGenieAcs()
// (HostName / IPAddress / MACAddress / Active).

const hourly = Date.now() - 3590000;

// {path} HANYA di SATU leaf (HostName) untuk menemukan SET instance Host.* —
// temuan uji Fase 1 v0.29.2 (2026-12-20): memasang {path} di keempat leaf
// memicu 4x pass penemuan redundan atas tabel host, melampaui cap 128 commit
// di device ber-host banyak (CMDCA473340F = 19 host) → too_many_commits loop.
// Satu declare ber-{path} menemukan instance sekali; 3 leaf lain {value} saja
// membaca pada instance yang SUDAH ditemukan itu (nol penemuan ulang).
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.HostName", {path: hourly, value: hourly});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.IPAddress", {value: hourly});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.MACAddress", {value: hourly});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.Active", {value: hourly});

// AssociatedDevice (pemetaan klien->SSID) DIHAPUS dari channel ini (temuan uji
// Fase 1 v0.29.2, 2026-12-20 — lihat laporan). Baik {path} MAUPUN {value} pada
// wildcard `WLANConfiguration.*.AssociatedDevice.*` tetap memicu enumerasi
// GetParameterNames ke objek AssociatedDevice yang TIDAK ADA di sebagian besar
// instance → badai 9005 + too_many_commits/too_many_rpcs yang membuat
// boss-hosts TIDAK pernah konvergen di device bertree besar (CMDCA473340F).
// AssociatedDevice TIDAK dibaca kode BOSS mana pun (grep-confirmed) dan firmware
// fleet ini memang tak mengekspos AssociatedDevice via wildcard (temuan lama
// default.js). Menghapusnya: nol kehilangan fungsi BOSS, boss-hosts konvergen.
// KEPUTUSAN AGUNG (v0.29.2 Fase 1b, 2026-12-21): AssociatedDevice DIHAPUS
// PERMANEN dari channel ini. Menyimpang dari Keputusan D awal ("AssociatedDevice
// dipertahankan"), disetujui Agung karena NOL fungsi BOSS yang bergantung padanya
// (grep-confirmed) dan firmware fleet ini tak mengeksposnya via wildcard. Final,
// bukan lagi "pending konfirmasi".
