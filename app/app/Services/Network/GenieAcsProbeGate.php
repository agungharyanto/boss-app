<?php

namespace App\Services\Network;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * v0.29.1 — gerbang bersama untuk SEMUA probe otomatis GenieACS (audit
 * 2026-12-19). Dua fungsi, keduanya menekan churn NBI ±30k POST + ±14k
 * DELETE /tasks per hari ke modem offline:
 *
 *  1. SKIP OFFLINE LAMA — `isOffline()`: modem yang `_lastInform`-nya lebih
 *     tua dari `genieacs.probe_skip_offline_days` (default 7) tidak diprobe.
 *     Modem yang hidup lagi akan Inform sendiri → _lastInform terbarui →
 *     otomatis diprobe lagi siklus berikutnya. Modem dilewati DIPERLAKUKAN
 *     PERSIS seperti probe gagal/tidak terjangkau — bukan online, bukan
 *     hilang dari perhitungan (klasifikasi outage tidak berubah).
 *
 *  2. DEDUPE PER-MENIT — kunci Cache (Redis) per device per JENIS probe
 *     dengan TTL pendek (`genieacs.probe_dedupe_ttl`, default 90 detik).
 *     cpe:sync-device-status (tiap 15 menit) dan probe outage (evaluate +
 *     vlan9-sweep, keduanya tiap menit) mengirim probe connection_request ke
 *     device yang sama di menit yang sama — tanpa dedupe POST /tasks ganda.
 *     Kunci "cr"
 *     DIBAGI antara kedua jalur (nama task sama: getParameterValues
 *     DeviceInfo.SerialNumber), jadi probe kedua dalam window memakai HASIL
 *     probe terakhir (klasifikasi tidak berubah) TANPA GET /tasks tambahan.
 *     Kunci "refresh" terpisah untuk refreshObject riwayat sinyal.
 *
 * Aksi manual di Detail CPE (CpeActionService / sendTask langsung) TIDAK
 * lewat gerbang ini — hanya probe OTOMATIS yang dibatasi.
 */
class GenieAcsProbeGate
{
    private const CR_PREFIX = 'genieacs:probe:cr:';

    private const REFRESH_PREFIX = 'genieacs:probe:refresh:';

    /**
     * true = modem terlalu lama tidak Inform (atau belum pernah) → jangan
     * probe. 0 hari di config = kill-switch (selalu false, probe semua).
     */
    public function isOffline(?CarbonInterface $lastInform): bool
    {
        $days = (int) config('services.genieacs.probe_skip_offline_days', 7);

        if ($days <= 0) {
            return false;
        }

        return $lastInform === null || $lastInform->lt(now()->subDays($days));
    }

    /**
     * Hasil probe connection_request terakhir untuk device ini bila masih
     * dalam window dedupe, atau null (boleh probe). Dipakai BERSAMA oleh
     * sync-device-status dan probe outage.
     *
     * @return array{up: bool, http_status: ?int}|null
     */
    public function recentCr(string $deviceId): ?array
    {
        return Cache::get(self::CR_PREFIX.$deviceId);
    }

    /**
     * @param  array{up: bool, http_status: ?int}  $result
     */
    public function rememberCr(string $deviceId, array $result): void
    {
        Cache::put(self::CR_PREFIX.$deviceId, $result, $this->ttl());
    }

    /**
     * true = refreshObject riwayat sinyal untuk device ini sudah dikirim
     * dalam window dedupe → lewati.
     */
    public function refreshThrottled(string $deviceId): bool
    {
        return Cache::has(self::REFRESH_PREFIX.$deviceId);
    }

    public function rememberRefresh(string $deviceId): void
    {
        Cache::put(self::REFRESH_PREFIX.$deviceId, true, $this->ttl());
    }

    private function ttl(): int
    {
        return max(1, (int) config('services.genieacs.probe_dedupe_ttl', 90));
    }
}
