// v0.29.2 (channel boss-optical) — refresh NILAI RX/TX optik. Identik isi dgn
// default-optical.js lama, dipindah ke channel SENDIRI (Keputusan D): fault
// discovery WAN/WLAN (boss-discovery) tidak boleh lagi menghentikan baca optik.
//
// `{value: hourly}` SAJA (bukan {path}) — hanya me-refresh leaf yang SUDAH
// diketahui GenieACS, tidak memicu penelusuran pohon. HANYA objek yang
// GENUINELY ADA di fleet ini (dicek 2026-09-02 terhadap 317 device nyata).
// Konversi ke dBm di CpeParameterResolverService::resolveOpticalDbm() (baca
// pohon tersimpan, TIDAK probe).

const hourly = Date.now() - 3590000;

declare("InternetGatewayDevice.WANDevice.*.X_CT-COM_GponInterfaceConfig.RXPower", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.X_CT-COM_GponInterfaceConfig.TXPower", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.X_CT-COM_EponInterfaceConfig.RXPower", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.X_CT-COM_EponInterfaceConfig.TXPower", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.X_GponInterafceConfig.RXPower", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.X_GponInterafceConfig.TXPower", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.X_CMCC_EponInterfaceConfig.RXPower", {value: hourly});
declare("InternetGatewayDevice.WANDevice.*.X_CMCC_EponInterfaceConfig.TXPower", {value: hourly});
