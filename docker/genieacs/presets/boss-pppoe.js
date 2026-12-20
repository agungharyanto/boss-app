// v0.29.2 (channel boss-pppoe) — nilai leaf koneksi PPPoE pelanggan. Identik
// isi dgn default-pppoe.js lama, dipindah ke channel SENDIRI (Keputusan D):
// fault discovery WAN/WLAN tidak boleh menghentikan baca PPPoE.
//
// `{value: hourly}` SAJA — bukan {path}. Penemuan instance WANPPPConnection
// adalah tugas boss-discovery (declare {path: daily} pada container
// WANPPPConnection). Ini hanya ~5 pembacaan leaf per pasangan
// (WANConnectionDevice, WANPPPConnection) yang SUDAH diketahui. Dibaca
// CpeParameterResolverService::resolvePppoeConnection()/
// resolveWanConnectionsSummary() (Username/ConnectionStatus/ExternalIPAddress/
// Uptime/Name). Wildcard WANConnectionDevice.*/WANPPPConnection.* (bukan indeks
// hardcode) — resolver memilih instance ber-Username pertama, indeks berapa pun.

const hourly = Date.now() - 3590000;

declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Username", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.ConnectionStatus", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.ExternalIPAddress", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Uptime", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Name", {value: hourly});
