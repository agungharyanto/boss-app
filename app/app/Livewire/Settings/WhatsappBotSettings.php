<?php

namespace App\Livewire\Settings;

use App\Models\WhatsappBotSetting;
use App\Support\WhatsappPhone;
use Livewire\Component;

/**
 * v0.29.3 — halaman pengaturan Bot WhatsApp Pelanggan per tenant: saklar ON/OFF,
 * daftar nomor izin (Mode Uji — bot hanya menjawab nomor di daftar ini), durasi
 * jeda CS, batas harian ganti SSID/password, idle percakapan. Gate
 * work_orders.manage (sama dengan "Konfig WA Gateway", tier-admin — tidak ada
 * permission baru).
 */
class WhatsappBotSettings extends Component
{
    public bool $enabled = false;

    public string $allowedNumbers = '';

    public int $csPauseMinutes = 120;

    public int $ssidDailyLimit = 1;

    public int $passwordDailyLimit = 1;

    public int $idleMinutes = 15;

    public function mount(): void
    {
        $this->authorize('work_orders.manage');

        $s = WhatsappBotSetting::forTenant($this->tenantId());
        $this->enabled = (bool) $s->enabled;
        $this->allowedNumbers = implode("\n", (array) ($s->allowed_numbers ?? []));
        $this->csPauseMinutes = (int) $s->cs_pause_minutes;
        $this->ssidDailyLimit = (int) $s->ssid_daily_limit;
        $this->passwordDailyLimit = (int) $s->password_daily_limit;
        $this->idleMinutes = (int) $s->idle_minutes;
    }

    public function save(): void
    {
        $this->authorize('work_orders.manage');

        $this->validate([
            'csPauseMinutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'ssidDailyLimit' => ['required', 'integer', 'min:0', 'max:20'],
            'passwordDailyLimit' => ['required', 'integer', 'min:0', 'max:20'],
            'idleMinutes' => ['required', 'integer', 'min:5', 'max:120'],
        ]);

        // Normalisasi daftar nomor (pisah baris/koma) → 62..., buang invalid + duplikat.
        $numbers = collect(preg_split('/[\r\n,]+/', $this->allowedNumbers) ?: [])
            ->map(fn ($n) => WhatsappPhone::normalize(trim((string) $n)))
            ->filter(fn ($n) => strlen($n) >= 10 && str_starts_with($n, '62'))
            ->unique()
            ->values()
            ->all();

        WhatsappBotSetting::forTenant($this->tenantId())->update([
            'enabled' => $this->enabled,
            'allowed_numbers' => $numbers,
            'cs_pause_minutes' => $this->csPauseMinutes,
            'ssid_daily_limit' => $this->ssidDailyLimit,
            'password_daily_limit' => $this->passwordDailyLimit,
            'idle_minutes' => $this->idleMinutes,
        ]);

        $this->allowedNumbers = implode("\n", $numbers);

        session()->flash('status', 'Pengaturan Bot WhatsApp berhasil disimpan.');
    }

    public function render()
    {
        return view('livewire.settings.whatsapp-bot-settings');
    }

    private function tenantId(): int
    {
        return (int) auth()->user()->tenant_id;
    }
}
