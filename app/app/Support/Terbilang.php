<?php

namespace App\Support;

/**
 * v0.27.2 — terbilang Rupiah Bahasa Indonesia (Title Case) + akhiran
 * " Rupiah". Tanpa paket pihak ketiga (Number::spell locale 'id' keluar
 * bahasa Inggris di ICU/environment ini — lihat invoice-pdf.blade.php).
 *
 * Contoh:
 *   150000  → "Seratus Lima Puluh Ribu Rupiah"
 *   1000    → "Seribu Rupiah"
 *   1100000 → "Satu Juta Seratus Ribu Rupiah"
 *   0       → "Nol Rupiah"
 *
 * Sen (pecahan > 0): ditambahkan sebagai "… Rupiah <terbilang sen> Sen"
 * (format DIPILIH — tanpa kata "Koma", konsisten), mis. 150000.50 →
 * "Seratus Lima Puluh Ribu Rupiah Lima Puluh Sen". Dukung sampai triliun.
 */
class Terbilang
{
    public static function rupiah(string|float|int $value): string
    {
        // number_format menormalkan int/float/string ke "integer.frac" tanpa
        // pemisah ribuan — aman untuk integer sampai triliun (float presisi
        // eksak hingga 2^53 ≈ 9e15 > 1e12).
        $normalized = number_format((float) $value, 2, '.', '');
        $negative = str_starts_with($normalized, '-');
        $normalized = ltrim($normalized, '-');

        [$intPart, $fracPart] = explode('.', $normalized);
        $rupiah = (int) $intPart;
        $sen = (int) $fracPart;

        $words = self::words($rupiah).' Rupiah';

        if ($sen > 0) {
            $words .= ' '.self::words($sen).' Sen';
        }

        return ($negative ? 'Minus ' : '').$words;
    }

    /**
     * Terbilang Title Case untuk bilangan bulat non-negatif (0..triliun).
     */
    private static function words(int $n): string
    {
        if ($n === 0) {
            return 'Nol';
        }

        return self::collapse(self::recurse($n));
    }

    private static function recurse(int $n): string
    {
        $satuan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

        if ($n < 12) {
            return $satuan[$n];
        }
        if ($n < 20) {
            return self::recurse($n - 10).' Belas';
        }
        if ($n < 100) {
            return self::recurse(intdiv($n, 10)).' Puluh '.self::recurse($n % 10);
        }
        if ($n < 200) {
            return 'Seratus '.self::recurse($n - 100);
        }
        if ($n < 1000) {
            return self::recurse(intdiv($n, 100)).' Ratus '.self::recurse($n % 100);
        }
        if ($n < 2000) {
            return 'Seribu '.self::recurse($n - 1000);
        }
        if ($n < 1_000_000) {
            return self::recurse(intdiv($n, 1000)).' Ribu '.self::recurse($n % 1000);
        }
        if ($n < 1_000_000_000) {
            return self::recurse(intdiv($n, 1_000_000)).' Juta '.self::recurse($n % 1_000_000);
        }
        if ($n < 1_000_000_000_000) {
            return self::recurse(intdiv($n, 1_000_000_000)).' Miliar '.self::recurse($n % 1_000_000_000);
        }

        return self::recurse(intdiv($n, 1_000_000_000_000)).' Triliun '.self::recurse($n % 1_000_000_000_000);
    }

    /**
     * Rapikan spasi ganda/ujung (sisa rekursi saat sisa bagian = 0).
     */
    private static function collapse(string $s): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $s));
    }
}
