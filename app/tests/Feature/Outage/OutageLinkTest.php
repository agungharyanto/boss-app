<?php

namespace Tests\Feature\Outage;

use App\Support\Outage\OutageLink;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * v0.10.5 — link pesan WA gangguan selalu dari config('app.url'), TIDAK
 * bergantung host request (pesan sering dibangun dalam request webhook dari
 * gateway dengan host internal "boss-nginx").
 */
class OutageLinkTest extends TestCase
{
    public function test_link_uses_app_url_even_when_request_host_is_internal(): void
    {
        config(['app.url' => 'https://boss.bajastu.id']);

        // Simulasikan konteks request webhook dari gateway (host internal).
        $request = Request::create('http://boss-nginx/api/v1/whatsapp/webhook/incoming-message', 'POST');
        $this->app->instance('request', $request);
        $this->assertSame('boss-nginx', $request->getHost());

        $detail = OutageLink::detail('G0242');
        $map = OutageLink::map('G0242');

        $this->assertSame('https://boss.bajastu.id/outage/G0242', $detail);
        $this->assertSame('https://boss.bajastu.id/outage/G0242/peta', $map);
        $this->assertStringNotContainsString('boss-nginx', $detail);
        $this->assertStringNotContainsString('boss-nginx', $map);
    }

    public function test_link_handles_trailing_slash_in_app_url(): void
    {
        config(['app.url' => 'https://boss.bajastu.id/']);

        $this->assertSame('https://boss.bajastu.id/outage/G0001', OutageLink::detail('G0001'));
    }
}
