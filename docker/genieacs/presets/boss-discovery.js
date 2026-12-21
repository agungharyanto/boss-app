// v0.29.2 (channel boss-discovery) — penemuan STRUKTUR + refresh leaf lambat.
// Pecahan dari provision "default" lama (Keputusan Agung A+B+D): fault di sini
// TIDAK lagi menghentikan baca RX optik / PPPoE (keduanya channel terpisah).
//
// Perubahan kunci vs "default" lama (akar non-konvergensi, lihat CLAUDE.md):
//  - A: {path} objek wildcard WAN/WLAN diturunkan dari `minutes` (60 dtk, ==
//    interval Inform device ini → re-walk pohon TIAP Inform → ratusan-1.019
//    GetParameterNames/sesi) menjadi `daily`. Struktur SSID/WAN jarang berubah,
//    penemuan-ulang cukup 1x/hari.
//  - B: indeks hardcode spekulatif DIHAPUS (WANConnectionDevice.{1,2}.
//    WANPPPConnection.{1,2}.MACAddress) — memicu GetParameterNames ke indeks
//    fiktif → ±48% balas 9005. Diganti wildcard `.*.MACAddress` DI BAWAH
//    instance yang benar-benar ditemukan. resolveMacFromDevice() menelusuri
//    semua instance yang ADA (sortedInstanceKeys), jadi wildcard = sumber yang
//    sama persis, nol 9005.
//  - {value} dipertahankan seperti semula (hourly/daily).

const hourly = Date.now() - 3590000;
const daily = Date.now() - 86400000;

// SSID / Enable / Passphrase — permintaan BACA (form 2-arg: path + timestamp,
// tidak pernah men-set nilai). {path: daily} menemukan SET instance
// WLANConfiguration (mis. .4 "TOKEN WIFI", .5 5GHz) 1x/hari; {value: hourly}
// menyegarkan leaf yang sudah dikenal. KeyPassphrase/PreSharedKey = leaf saja
// (objek induk ditemukan lewat declare SSID). Dibaca
// CpeParameterResolverService::resolveWlanConfigurations().
declare("InternetGatewayDevice.LANDevice.*.WLANConfiguration.*.SSID", {path: daily, value: hourly});
declare("InternetGatewayDevice.LANDevice.*.WLANConfiguration.*.Enable", {path: daily, value: hourly});
declare("InternetGatewayDevice.LANDevice.*.WLANConfiguration.*.KeyPassphrase", {value: hourly});
declare("InternetGatewayDevice.LANDevice.*.WLANConfiguration.*.PreSharedKey.*.KeyPassphrase", {value: hourly});

// MAC fallback standar (resolveMacFromDevice() kandidat #4/#5) — leaf, {value}.
declare("InternetGatewayDevice.DeviceInfo.X_CU_SerialNumber", {value: daily});
declare("InternetGatewayDevice.LANDevice.*.LANHostConfigManagement.MACAddress", {value: daily});

// Uptime modem — path TR-069 standar (DeviceInfo.UpTime), bukan per-vendor.
declare("InternetGatewayDevice.DeviceInfo.UpTime", {value: hourly});

// MAC via WANPPPConnection (resolveMacFromDevice() kandidat #1). Wildcard
// menggantikan 4 indeks hardcode lama (1.1/1.2/2.1/2.2, sumber 9005). {path:
// daily} cukup (struktur WAN jarang berubah); {value: hourly} jaga MAC segar.
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.MACAddress", {path: daily, value: hourly});

// Penemuan SET instance (container, {path} saja — mencatat indeks mana yang
// ADA, bukan data leaf). Diturunkan `minutes` -> `daily` (A). Inilah yang
// menyurfacekan WLANConfiguration .4/.5 + instance WAN sebenarnya, sumber bagi
// wildcard di atas dan bagi resolver yang menelusuri semua instance.
declare("InternetGatewayDevice.LANDevice.*.WLANConfiguration", {path: daily});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection", {path: daily});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANIPConnection", {path: daily});
