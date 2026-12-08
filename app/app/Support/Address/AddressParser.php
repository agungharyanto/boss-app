<?php

namespace App\Support\Address;

/**
 * v0.10.6 — ekstraksi desa/kelurahan, kecamatan, kabupaten/kota dari alamat
 * teks bebas (alamat KTP). Heuristik ringan berbasis kata kunci administratif
 * Indonesia, berhenti di kata kunci berikutnya / koma / akhir (tidak memotong
 * di tengah kata). Dipakai backfill + saran form; bukan pengganti input manual.
 */
final class AddressParser
{
    /**
     * @return array{village: ?string, district: ?string, regency: ?string}
     */
    public static function parse(?string $address): array
    {
        $a = trim((string) preg_replace('/\s+/', ' ', (string) $address));

        return [
            'village' => self::match($a, '(?:ds\.?|desa|kel\.?|kelurahan)'),
            'district' => self::match($a, '(?:kec\.?|kecamatan)'),
            'regency' => self::match($a, '(?:kab\.?|kabupaten|kota)'),
        ];
    }

    private static function match(string $address, string $keyword): ?string
    {
        if ($address === '') {
            return null;
        }

        $pattern = '/\b'.$keyword.'\s+([A-Za-z][A-Za-z ]*?)(?=\s*(?:,|$|rt\d*\b|rw\d*\b|\d|\b(?:ds|desa|kel|kelurahan|kec|kecamatan|kab|kabupaten|kota|kode|pos|prov|provinsi|no|blok|gang|gg|dusun|dsn)\b))/i';
        if (preg_match($pattern, $address, $m)) {
            $name = trim($m[1]);

            return $name !== '' ? $name : null;
        }

        return null;
    }

    /**
     * Normalisasi nama desa untuk pencocokan unik: huruf kecil, buang awalan
     * "desa/ds/kel/kelurahan", rapikan spasi.
     */
    public static function normalizeVillage(?string $village): string
    {
        $v = mb_strtolower(trim((string) $village));
        $v = (string) preg_replace('/^(?:desa|ds\.?|kelurahan|kel\.?)\s+/i', '', $v);
        $v = (string) preg_replace('/\s+/', ' ', $v);

        return trim($v);
    }
}
