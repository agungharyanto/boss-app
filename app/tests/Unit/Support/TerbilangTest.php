<?php

namespace Tests\Unit\Support;

use App\Support\Terbilang;
use PHPUnit\Framework\TestCase;

class TerbilangTest extends TestCase
{
    /**
     * @return array<string, array{0: string|float|int, 1: string}>
     */
    public static function cases(): array
    {
        return [
            'nol' => [0, 'Nol Rupiah'],
            'seribu' => [1000, 'Seribu Rupiah'],
            'seratus lima puluh ribu' => [150000, 'Seratus Lima Puluh Ribu Rupiah'],
            'satu juta seratus ribu' => [1100000, 'Satu Juta Seratus Ribu Rupiah'],
            'satuan' => [5, 'Lima Rupiah'],
            'sebelas' => [11, 'Sebelas Rupiah'],
            'belasan' => [12, 'Dua Belas Rupiah'],
            'puluhan' => [20, 'Dua Puluh Rupiah'],
            'puluhan+satuan' => [21, 'Dua Puluh Satu Rupiah'],
            'seratus' => [100, 'Seratus Rupiah'],
            'seratus+satuan' => [105, 'Seratus Lima Rupiah'],
            'dua ratus' => [200, 'Dua Ratus Rupiah'],
            'batas ratusan' => [999, 'Sembilan Ratus Sembilan Puluh Sembilan Rupiah'],
            'seribu satu' => [1001, 'Seribu Satu Rupiah'],
            'dua ribu' => [2000, 'Dua Ribu Rupiah'],
            'batas juta' => [1000000, 'Satu Juta Rupiah'],
            'batas miliar' => [1000000000, 'Satu Miliar Rupiah'],
            'batas triliun' => [1000000000000, 'Satu Triliun Rupiah'],
            'sen dari float' => [150000.50, 'Seratus Lima Puluh Ribu Rupiah Lima Puluh Sen'],
            'sen dari string' => ['150000.50', 'Seratus Lima Puluh Ribu Rupiah Lima Puluh Sen'],
            'nol rupiah dengan sen' => [0.05, 'Nol Rupiah Lima Sen'],
            'sen penuh' => [99.99, 'Sembilan Puluh Sembilan Rupiah Sembilan Puluh Sembilan Sen'],
            'string integer' => ['250000', 'Dua Ratus Lima Puluh Ribu Rupiah'],
        ];
    }

    /**
     * @dataProvider cases
     */
    public function test_rupiah(string|float|int $value, string $expected): void
    {
        $this->assertSame($expected, Terbilang::rupiah($value));
    }
}
