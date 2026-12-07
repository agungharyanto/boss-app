<?php

namespace App\Support\Outage;

/**
 * v0.10.5 — pembangun link absolut untuk pesan WA gangguan (tiket, peta alert).
 *
 * WAJIB independen dari host request: pesan grup/pelanggan sering dibangun DI
 * DALAM request webhook pesan masuk dari gateway (host "boss-nginx" internal),
 * di mana route()/url() default memakai host request itu → menghasilkan link
 * "http://boss-nginx/..." yang tak bisa dibuka Agung. Helper ini selalu memakai
 * config('app.url') (https://boss.bajastu.id) + path relatif rute, sehingga
 * hasilnya sama di konteks request webhook, command, maupun queue.
 */
final class OutageLink
{
    public static function detail(string $code): string
    {
        return self::absolute(route('web.outage.show', ['code' => $code], false));
    }

    public static function map(string $code): string
    {
        return self::absolute(route('web.outage.map', ['code' => $code], false));
    }

    private static function absolute(string $relativePath): string
    {
        return rtrim((string) config('app.url'), '/').$relativePath;
    }
}
