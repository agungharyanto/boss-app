<?php

namespace Tests\Feature\Whatsapp;

use App\Support\Whatsapp\Greeting;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BotGreetingTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function hours(): array
    {
        return [
            '03:59 malam' => ['2026-12-22 03:59:00', 'Selamat malam'],
            '04:00 pagi' => ['2026-12-22 04:00:00', 'Selamat pagi'],
            '10:59 pagi' => ['2026-12-22 10:59:00', 'Selamat pagi'],
            '11:00 siang' => ['2026-12-22 11:00:00', 'Selamat siang'],
            '14:59 siang' => ['2026-12-22 14:59:00', 'Selamat siang'],
            '15:00 sore' => ['2026-12-22 15:00:00', 'Selamat sore'],
            '17:59 sore' => ['2026-12-22 17:59:00', 'Selamat sore'],
            '18:00 malam' => ['2026-12-22 18:00:00', 'Selamat malam'],
            '23:30 malam' => ['2026-12-22 23:30:00', 'Selamat malam'],
            '00:30 malam' => ['2026-12-22 00:30:00', 'Selamat malam'],
        ];
    }

    #[DataProvider('hours')]
    public function test_salam_per_jam_wib(string $wibTime, string $expected): void
    {
        // App timezone = Asia/Jakarta, jadi Carbon::parse di sini WIB.
        Carbon::setTestNow(Carbon::parse($wibTime, Greeting::TIMEZONE));

        $this->assertSame($expected, Greeting::salam());

        Carbon::setTestNow();
    }
}
