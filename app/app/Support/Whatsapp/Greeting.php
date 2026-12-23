<?php

namespace App\Support\Whatsapp;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * v0.29.3 — sapaan otomatis berdasarkan jam Asia/Jakarta:
 *   pagi  04:00–10:59
 *   siang 11:00–14:59
 *   sore  15:00–17:59
 *   malam 18:00–03:59
 */
class Greeting
{
    public const TIMEZONE = 'Asia/Jakarta';

    public static function salam(?CarbonInterface $now = null): string
    {
        $hour = ($now ?? Carbon::now())->setTimezone(self::TIMEZONE)->hour;

        return match (true) {
            $hour >= 4 && $hour < 11 => 'Selamat pagi',
            $hour >= 11 && $hour < 15 => 'Selamat siang',
            $hour >= 15 && $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    }
}
