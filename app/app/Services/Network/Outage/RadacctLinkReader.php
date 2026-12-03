<?php

namespace App\Services\Network\Outage;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * v0.10.1 Outage Engine — pembaca status PPPoE dari `radacct` (radius_db)
 * lewat koneksi `radius` terpisah (BOSS-009: tanpa cross-database join,
 * pemetaan username->pelanggan dilakukan di PHP oleh pemanggil).
 *
 * FAKTA AUDIT: interim 600 s; banyak sesi zombie (≈3,6 baris terbuka per
 * username). Jadi status = SESI TERBARU per username (acctstarttime
 * terbesar): "up" bila acctstoptime NULL DAN acctupdatetime >= now-20 menit;
 * selain itu "down". nasportid = nama VLAN (kunci korelasi area).
 */
class RadacctLinkReader
{
    /** Ambang kesegaran interim: sesi dianggap hidup bila di-update ≤ 20 menit. */
    private const UP_FRESHNESS_MINUTES = 20;

    /**
     * Jendela waktu untuk membatasi volume: sesi terbuka (acctstoptime NULL)
     * ATAU dimulai ≤ 14 hari terakhir. Sesi tertutup lama tak relevan untuk
     * status terkini.
     */
    private const WINDOW_DAYS = 14;

    /**
     * Status sesi TERBARU per username (hanya username yang punya sesi dalam
     * jendela). Username tanpa sesi dalam jendela tidak muncul di hasil.
     *
     * @param  array<int, string>  $usernames
     * @return array<string, array{pppoe_up: bool, terminate_cause: ?string, nas_ip: ?string, nas_port_id: ?string, started_at: ?Carbon, updated_at: ?Carbon}>
     */
    public function latestByUsername(array $usernames): array
    {
        $usernames = array_values(array_unique(array_filter($usernames)));

        if ($usernames === []) {
            return [];
        }

        $freshCutoff = now()->subMinutes(self::UP_FRESHNESS_MINUTES);
        $windowFloor = now()->subDays(self::WINDOW_DAYS);

        $rows = DB::connection('radius')
            ->table('radacct')
            ->whereIn('username', $usernames)
            ->where(function ($q) use ($windowFloor) {
                $q->whereNull('acctstoptime')
                    ->orWhere('acctstarttime', '>=', $windowFloor);
            })
            ->orderByDesc('acctstarttime')
            ->get([
                'username', 'acctstarttime', 'acctstoptime', 'acctupdatetime',
                'nasipaddress', 'nasportid', 'acctterminatecause',
            ]);

        $result = [];

        foreach ($rows as $row) {
            // Rows are ordered newest-first; first row seen per username is
            // the latest session. Later (older) rows for the same username
            // are ignored.
            if (isset($result[$row->username])) {
                continue;
            }

            $updatedAt = $row->acctupdatetime !== null ? Carbon::parse($row->acctupdatetime) : null;
            $startedAt = $row->acctstarttime !== null ? Carbon::parse($row->acctstarttime) : null;

            $isOpen = $row->acctstoptime === null;
            $isFresh = $updatedAt !== null && $updatedAt->greaterThanOrEqualTo($freshCutoff);

            $result[$row->username] = [
                'pppoe_up' => $isOpen && $isFresh,
                'terminate_cause' => $row->acctterminatecause,
                'nas_ip' => $row->nasipaddress,
                'nas_port_id' => $row->nasportid,
                'started_at' => $startedAt,
                'updated_at' => $updatedAt,
            ];
        }

        return $result;
    }

    /**
     * Subhimpunan username yang PERNAH punya baris radacct (sepanjang waktu,
     * tanpa jendela) — dipakai membedakan "tidak terpantau" (tak pernah ada
     * sesi) dari "down" (pernah ada sesi, kini mati).
     *
     * @param  array<int, string>  $usernames
     * @return array<int, string>
     */
    public function usernamesWithAnyHistory(array $usernames): array
    {
        $usernames = array_values(array_unique(array_filter($usernames)));

        if ($usernames === []) {
            return [];
        }

        return DB::connection('radius')
            ->table('radacct')
            ->whereIn('username', $usernames)
            ->distinct()
            ->pluck('username')
            ->all();
    }
}
