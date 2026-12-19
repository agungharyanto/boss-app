<?php

namespace App\Services\Network\Outage;

use App\Models\OutageSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.9 — logika pengaturan Outage Engine di SERVICE layer (bukan komponen
 * Livewire), supaya konsisten lewat /settings/outage maupun pemanggil service
 * lain.
 */
class OutageSettingService
{
    /**
     * Baseline alert grup saat saklar group_alert_enabled berubah OFF -> ON.
     *
     * Mengembalikan timestamp baseline (now) HANYA pada transisi OFF -> ON
     * (supaya insiden massal yang dibuka SEBELUM saklar dinyalakan — insiden
     * lama — tidak ikut di-alert). Mengembalikan null untuk ON -> ON / OFF ->
     * OFF / ON -> OFF (baseline TIDAK diubah). Perubahan dicatat ke log.
     *
     * WAJIB dipanggil SEBELUM $setting diperbarui (membaca nilai lama
     * group_alert_enabled). Pemanggil yang menerima timestamp menuliskannya ke
     * kolom group_alert_baseline_at dalam update yang sama.
     */
    public function baselineForGroupAlertToggle(OutageSetting $setting, bool $incomingEnabled): ?Carbon
    {
        $turningOn = $incomingEnabled && ! $setting->group_alert_enabled;
        if (! $turningOn) {
            return null;
        }

        $baseline = now();

        Log::info('outage: group_alert_enabled OFF->ON — baseline di-set now()', [
            'tenant_id' => $setting->tenant_id,
            'old_baseline' => $setting->group_alert_baseline_at?->toDateTimeString(),
            'new_baseline' => $baseline->toDateTimeString(),
        ]);

        return $baseline;
    }
}
