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

declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.HostName", {path: hourly, value: hourly});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.IPAddress", {path: hourly, value: hourly});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.MACAddress", {path: hourly, value: hourly});
declare("InternetGatewayDevice.LANDevice.*.Hosts.Host.*.Active", {path: hourly, value: hourly});

// Pemetaan klien->SSID (AssociatedDevice). DIPERTAHANKAN (Keputusan D) namun
// indeks hardcode .1/.4/.5 lama DIHAPUS (Keputusan B) -> wildcard DI BAWAH
// instance WLANConfiguration yang ditemukan: nol GetParameterNames ke indeks
// fiktif (nol 9005). Catatan: tidak ada kode BOSS yang membaca AssociatedDevice
// saat ini (hanya dipertahankan untuk kebutuhan mendatang) — bila firmware
// fleet ini memang tak mengekspos AssociatedDevice via wildcard (temuan lama),
// efeknya hanya objek ini kosong, tanpa fault/9005. Nama field flat
// `AssociatedDeviceMACAddress` (bukan sub-path .MACAddress) sesuai vendor fleet.
declare("InternetGatewayDevice.LANDevice.*.WLANConfiguration.*.AssociatedDevice.*.AssociatedDeviceMACAddress", {path: hourly, value: hourly});
