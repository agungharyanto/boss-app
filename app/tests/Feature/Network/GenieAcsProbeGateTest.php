<?php

namespace Tests\Feature\Network;

use App\Services\Network\GenieAcsProbeGate;
use Tests\TestCase;

/**
 * v0.29.1 — gerbang probe GenieACS: skip offline lama + dedupe per-device.
 */
class GenieAcsProbeGateTest extends TestCase
{
    private function gate(): GenieAcsProbeGate
    {
        return app(GenieAcsProbeGate::class);
    }

    public function test_never_informed_is_offline(): void
    {
        $this->assertTrue($this->gate()->isOffline(null));
    }

    public function test_informed_longer_than_threshold_is_offline(): void
    {
        config(['services.genieacs.probe_skip_offline_days' => 7]);

        $this->assertTrue($this->gate()->isOffline(now()->subDays(8)));
    }

    public function test_recently_informed_is_not_offline(): void
    {
        config(['services.genieacs.probe_skip_offline_days' => 7]);

        $this->assertFalse($this->gate()->isOffline(now()->subHours(4)));
    }

    public function test_zero_days_is_kill_switch(): void
    {
        config(['services.genieacs.probe_skip_offline_days' => 0]);

        $this->assertFalse($this->gate()->isOffline(now()->subDays(999)));
        $this->assertFalse($this->gate()->isOffline(null));
    }

    public function test_cr_dedupe_roundtrip(): void
    {
        $gate = $this->gate();
        $this->assertNull($gate->recentCr('DEV-X'));

        $gate->rememberCr('DEV-X', ['up' => true, 'http_status' => 200]);

        $this->assertSame(['up' => true, 'http_status' => 200], $gate->recentCr('DEV-X'));
        $this->assertNull($gate->recentCr('DEV-OTHER'));
    }

    public function test_refresh_throttle_roundtrip(): void
    {
        $gate = $this->gate();
        $this->assertFalse($gate->refreshThrottled('DEV-Y'));

        $gate->rememberRefresh('DEV-Y');

        $this->assertTrue($gate->refreshThrottled('DEV-Y'));
        $this->assertFalse($gate->refreshThrottled('DEV-OTHER'));
    }
}
