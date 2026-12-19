<?php

namespace Tests\Feature\Outage;

use App\Models\OutageSetting;
use App\Models\Tenant;
use App\Services\Network\Outage\OutageSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v0.10.9 — baseline alert grup otomatis saat group_alert_enabled OFF -> ON
 * (logika di service layer, dipakai /settings/outage).
 */
class OutageSettingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function setting(bool $enabled): OutageSetting
    {
        $tenant = Tenant::factory()->create();
        $s = OutageSetting::forTenant($tenant->id);
        $s->update(['group_alert_enabled' => $enabled, 'group_alert_baseline_at' => now()->subDays(10)]);

        return $s->refresh();
    }

    public function test_off_to_on_returns_now(): void
    {
        $s = $this->setting(false);

        $baseline = app(OutageSettingService::class)->baselineForGroupAlertToggle($s, true);

        $this->assertNotNull($baseline);
        $this->assertEqualsWithDelta(now()->timestamp, $baseline->timestamp, 5);
    }

    public function test_on_to_on_returns_null(): void
    {
        $s = $this->setting(true);

        $this->assertNull(app(OutageSettingService::class)->baselineForGroupAlertToggle($s, true));
    }

    public function test_off_to_off_returns_null(): void
    {
        $s = $this->setting(false);

        $this->assertNull(app(OutageSettingService::class)->baselineForGroupAlertToggle($s, false));
    }

    public function test_on_to_off_returns_null(): void
    {
        $s = $this->setting(true);

        $this->assertNull(app(OutageSettingService::class)->baselineForGroupAlertToggle($s, false));
    }
}
