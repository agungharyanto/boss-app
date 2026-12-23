<?php

namespace App\Support\Whatsapp;

/**
 * v0.29.3 — validasi nilai SSID/password yang diketik pelanggan via bot WA.
 * SSID: 1–32 BYTE (bukan karakter — emoji multibyte bisa >32 byte lalu ditolak
 * firmware), ASCII cetak (0x20–0x7E), tanpa spasi di awal/akhir. Password: 8–63
 * ASCII cetak, tanpa spasi di awal/akhir. Mengembalikan pesan aturan (Indonesia)
 * bila tidak valid, null bila valid.
 */
class WifiCredentialValidator
{
    public const SSID_RULE = 'Nama WiFi harus 1–32 karakter, hanya huruf/angka/simbol biasa (tanpa emoji atau karakter khusus), dan tidak diawali/diakhiri spasi.';

    public const PASSWORD_RULE = 'Password harus 8–63 karakter, hanya huruf/angka/simbol biasa (tanpa emoji atau karakter khusus), dan tidak diawali/diakhiri spasi.';

    public static function ssidError(string $value): ?string
    {
        $len = strlen($value); // byte
        if ($len < 1 || $len > 32) {
            return self::SSID_RULE;
        }

        return self::commonError($value) ? self::SSID_RULE : null;
    }

    public static function passwordError(string $value): ?string
    {
        $len = strlen($value); // ASCII → byte == char
        if ($len < 8 || $len > 63) {
            return self::PASSWORD_RULE;
        }

        return self::commonError($value) ? self::PASSWORD_RULE : null;
    }

    /** true = melanggar aturan ASCII-cetak / spasi tepi. */
    private static function commonError(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        // Tanpa spasi di awal/akhir.
        if ($value[0] === ' ' || substr($value, -1) === ' ') {
            return true;
        }

        // Hanya ASCII cetak 0x20–0x7E (tanpa kontrol, tanpa multibyte/emoji).
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $ord = ord($value[$i]);
            if ($ord < 0x20 || $ord > 0x7E) {
                return true;
            }
        }

        return false;
    }
}
