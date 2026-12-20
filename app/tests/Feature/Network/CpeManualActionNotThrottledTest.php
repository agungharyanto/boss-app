<?php

namespace Tests\Feature\Network;

use App\Models\CpeDevice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Network\CpeActionService;
use App\Services\Network\GenieAcsProbeGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * v0.29.1 — aksi MANUAL di Detail CPE (CpeActionService) TIDAK dibatasi oleh
 * gerbang skip-offline/dedupe. Hanya probe OTOMATIS yang dibatasi.
 */
class CpeManualActionNotThrottledTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_reboot_still_sends_even_with_active_dedupe_lock(): void
    {
        Http::fake([
            'genieacs-nbi:7557/devices/*/tasks*' => Http::response([
                '_id' => 'genieacs-task-1', 'name' => 'reboot', 'timestamp' => now()->toIso8601String(),
            ], 202),
        ]);

        $tenant = Tenant::factory()->create();
        $device = CpeDevice::factory()->create([
            'tenant_id' => $tenant->id,
            'genieacs_device_id' => 'F86CE1-F663NV3a-ZICG296C2E7B',
        ]);
        $actor = User::factory()->create(['tenant_id' => $tenant->id]);

        // Kunci dedupe aktif (seolah probe otomatis baru jalan) — TIDAK boleh
        // memblokir aksi manual.
        app(GenieAcsProbeGate::class)->rememberCr($device->genieacs_device_id, ['up' => false, 'http_status' => 202]);

        app(CpeActionService::class)->reboot($device, $actor);

        Http::assertSent(fn ($r) => str_contains($r->url(), $device->genieacs_device_id.'/tasks'));
    }
}
