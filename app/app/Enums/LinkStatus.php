<?php

namespace App\Enums;

/**
 * v0.10.1 Outage Engine — status koneksi pelanggan (customer_link_states.status).
 */
enum LinkStatus: string
{
    case Online = 'online';
    case Checking = 'checking';
    case PppoeIssue = 'pppoe_issue';
    case Down = 'down';
    case Suspect = 'suspect';
    case Unmonitored = 'unmonitored';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Checking => 'Memeriksa',
            self::PppoeIssue => 'PPPoE Bermasalah',
            self::Down => 'Down',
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
            self::Checking => 'bg-blue-100 text-blue-800',
            self::PppoeIssue => 'bg-amber-100 text-amber-800',
            self::Down => 'bg-red-100 text-red-800',
            self::Suspect => 'bg-orange-100 text-orange-800',
            self::Unmonitored => 'bg-gray-100 text-gray-700',
        };
    }

    /**
     * Status yang dianggap "bermasalah" (bukan Online dan bukan
     * Tidak Terpantau) — dipakai korelasi insiden.
     */
    public function isTrouble(): bool
    {
        return match ($this) {
            self::Down, self::Suspect, self::PppoeIssue => true,
            default => false,
        };
    }
}
