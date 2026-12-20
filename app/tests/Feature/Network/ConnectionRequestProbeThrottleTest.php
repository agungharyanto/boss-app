<?php

namespace Tests\Feature\Network;

use App\Services\Network\GenieAcsClientService;
use App\Services\Network\GenieAcsProbeGate;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * v0.29.1 — connectionRequestProbe (jalur outage) REAL + Http::fake:
 * skip offline, dedupe, net-nol, dan PARITAS klasifikasi (device dilewati =
 * up=false = persis seperti CR gagal, jadi klasifikasi outage tidak berubah).
 */
class ConnectionRequestProbeThrottleTest extends TestCase
{
    private function fakeNbi(): void
    {
        Http::fake([
            'genieacs-nbi:7557/devices/*/tasks*' => Http::response(['_id' => 'nbi-task-1'], 202),
            'genieacs-nbi:7557/tasks/*' => Http::response('', 200),
        ]);
    }

    private function client(): GenieAcsClientService
    {
        return app(GenieAcsClientService::class);
    }

    public function test_offline_device_is_skipped_and_not_posted(): void
    {
        $this->fakeNbi();

        $res = $this->client()->connectionRequestProbe([
            ['device_id' => 'DEV-OFFLINE', 'root' => 'InternetGatewayDevice', 'last_inform' => now()->subDays(10)],
        ]);

        $this->assertSame(['up' => false, 'http_status' => null], $res['DEV-OFFLINE']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'DEV-OFFLINE/tasks'));
    }

    public function test_skipped_result_matches_genuine_202_so_classification_is_unchanged(): void
    {
        $this->fakeNbi();

        $res = $this->client()->connectionRequestProbe([
            ['device_id' => 'DEV-OFFLINE', 'root' => 'InternetGatewayDevice', 'last_inform' => now()->subDays(10)],
            ['device_id' => 'DEV-LIVE-202', 'root' => 'InternetGatewayDevice', 'last_inform' => now()->subHours(1)],
        ]);

        // LinkStatusEvaluator Fase 4 HANYA membaca ['up']. Device offline yang
        // dilewati menghasilkan up=false IDENTIK dengan device yang benar-benar
        // di-CR tapi balas 202 → klasifikasi hilir sama persis.
        $this->assertFalse($res['DEV-OFFLINE']['up']);
        $this->assertFalse($res['DEV-LIVE-202']['up']);
        $this->assertSame($res['DEV-OFFLINE']['up'], $res['DEV-LIVE-202']['up']);
    }

    public function test_recently_probed_device_uses_cached_result_without_posting(): void
    {
        $this->fakeNbi();
        app(GenieAcsProbeGate::class)->rememberCr('DEV-CACHE', ['up' => true, 'http_status' => 200]);

        $res = $this->client()->connectionRequestProbe([
            ['device_id' => 'DEV-CACHE', 'root' => 'InternetGatewayDevice', 'last_inform' => now()->subHours(1)],
        ]);

        $this->assertSame(['up' => true, 'http_status' => 200], $res['DEV-CACHE']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'DEV-CACHE/tasks'));
    }

    public function test_live_probe_posts_deletes_stale_task_and_caches(): void
    {
        $this->fakeNbi();

        $res = $this->client()->connectionRequestProbe([
            ['device_id' => 'DEV-NEW', 'root' => 'InternetGatewayDevice', 'last_inform' => now()->subHours(2)],
        ]);

        $this->assertFalse($res['DEV-NEW']['up']); // 202 → bukan 200
        Http::assertSent(fn ($r) => str_contains($r->url(), 'DEV-NEW/tasks') && str_contains($r->url(), 'connection_request'));
        // net-nol: task 202 dihapus.
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/tasks/nbi-task-1'));
        // hasil dicache untuk dedupe berikutnya.
        $this->assertNotNull(app(GenieAcsProbeGate::class)->recentCr('DEV-NEW'));
    }
}
