<?php

namespace App\Support\Address;

/**
 * v0.10.6 (revisi) — util kode wilayah Kemendagri berpola titik
 * ("33.01.01.2008"). Kedalaman titik = tingkat; induk = kode tanpa segmen
 * terakhir.
 */
class RegionCode
{
    public const LEVEL_PROVINCE = 0;

    public const LEVEL_REGENCY = 1;

    public const LEVEL_DISTRICT = 2;

    public const LEVEL_VILLAGE = 3;

    /** Kedalaman (jumlah titik) sebuah kode. */
    public static function level(string $code): int
    {
        return substr_count($code, '.');
    }

    /** Kode induk, atau null untuk provinsi. */
    public static function parent(string $code): ?string
    {
        $pos = strrpos($code, '.');

        return $pos === false ? null : substr($code, 0, $pos);
    }

    /** Normalisasi nama untuk pencarian/pencocokan (huruf kecil, spasi rapat). */
    public static function normalize(?string $name): string
    {
        $n = mb_strtolower(trim((string) $name));

        return (string) preg_replace('/\s+/', ' ', $n);
    }
}
