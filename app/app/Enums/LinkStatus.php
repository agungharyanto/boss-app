<?php

namespace App\Enums;

/**
 * v0.10.1 Outage Engine — status koneksi pelanggan (customer_link_states.status).
 *
 * v0.10.2 menambah status turunan sweep VLAN 9 + self-check PPPoE:
 *  - online_vlan9    VLAN 9 hidup, tak ada data PPPoE (radacct) sama sekali.
 *  - pppoe_check     radacct down tapi VLAN 9 hidup — menunggu pembacaan modem.
 *  - online_external modem melapor PPPoE Connected walau radacct down (auth di
 *                    luar boss-radius, mis. MixRadius).
 *  - selfcheck_manual perlu tindakan manual (di luar kuasa self-check otomatis).
 * Dan mengubah makna:
 *  - pppoe_issue     kini = TERVERIFIKASI tidak tersambung (bukan sekadar
 *                    "radacct down + VLAN 9 up" — itu sekarang pppoe_check).
 */
enum LinkStatus: string
{
    case Online = 'online';
    case OnlineVlan9 = 'online_vlan9';
    case OnlineExternal = 'online_external';
    case Checking = 'checking';
    case PppoeCheck = 'pppoe_check';
    case PppoeIssue = 'pppoe_issue';
    case SelfcheckManual = 'selfcheck_manual';
    case Down = 'down';
    case DownStale = 'down_stale';
    case Suspect = 'suspect';
    case Unmonitored = 'unmonitored';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::OnlineVlan9 => 'Online (VLAN 9)',
            self::OnlineExternal => 'Online (PPPoE di luar boss-radius)',
            self::Checking => 'Memeriksa',
            self::PppoeCheck => 'Verifikasi PPPoE',
            self::PppoeIssue => 'PPPoE Bermasalah',
            self::SelfcheckManual => 'PPPoE tidak terpantau (VLAN 9 hidup)',
            self::Down => 'Down',
            self::DownStale => 'Down lama',
            self::Suspect => 'Diduga Down',
            self::Unmonitored => 'Tidak Terpantau',
        };
    }

    /**
     * Warna badge (kelas Tailwind) — konsisten dengan skema warna status di
     * modul lain.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Online => 'bg-green-100 text-green-800',
            self::OnlineVlan9 => 'bg-green-100 text-green-800',
            self::OnlineExternal => 'bg-teal-100 text-teal-800',
            self::Checking => 'bg-blue-100 text-blue-800',
            self::PppoeCheck => 'bg-sky-100 text-sky-800',
            self::PppoeIssue => 'bg-amber-100 text-amber-800',
            self::SelfcheckManual => 'bg-purple-100 text-purple-800',
            self::Down => 'bg-red-100 text-red-800',
            self::DownStale => 'bg-stone-200 text-stone-700',
            self::Suspect => 'bg-orange-100 text-orange-800',
            self::Unmonitored => 'bg-gray-100 text-gray-700',
        };
    }

    /**
     * Status yang dianggap "bermasalah" (bukan Online dan bukan
     * Tidak Terpantau) — dipakai korelasi insiden. online_vlan9/online_external
     * TIDAK bermasalah (koneksi pelanggan hidup); pppoe_check adalah transisi
     * (menunggu verifikasi) — bukan insiden sampai terbukti pppoe_issue/down.
     * v0.10.2.1: down_stale (down lama > stale_down_hours tanpa sinyal hidup)
     * SENGAJA bukan trouble — tak membuka insiden & tak ikut korelasi massal.
     */
    public function isTrouble(): bool
    {
        return match ($this) {
            self::Down, self::Suspect, self::PppoeIssue, self::SelfcheckManual => true,
            default => false,
        };
    }

    /**
     * Status "sehat" (koneksi pelanggan hidup lewat jalur apa pun).
     */
    public function isHealthy(): bool
    {
        return match ($this) {
            self::Online, self::OnlineVlan9, self::OnlineExternal => true,
            default => false,
        };
    }
}
