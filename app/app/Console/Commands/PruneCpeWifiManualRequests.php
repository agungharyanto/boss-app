<?php

namespace App\Console\Commands;

use App\Models\CpeWifiManualRequest;
use Illuminate\Console\Command;

/**
 * v0.29.3 (2.5) — retensi permintaan ganti WiFi manual: REDAKSI password baru
 * (new_secret → null) pada baris yang lebih tua dari N hari dan belum di-redact.
 * Baris TIDAK dihapus (jejak audit dipertahankan) — hanya rahasianya yang
 * disamarkan, sesuai aturan "terhapus/tersamarkan setelah selesai atau 7 hari"
 * (yang "selesai" sudah ditangani saat Tandai Selesai di UI). Harian.
 */
class PruneCpeWifiManualRequests extends Command
{
    protected $signature = 'cpe:prune-wifi-manual-requests {--days=7} {--dry-run}';

    protected $description = 'Redaksi password baru pada permintaan ganti WiFi manual yang sudah lama (retensi).';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $query = CpeWifiManualRequest::query()
            ->whereNotNull('new_secret')
            ->where('created_at', '<', $cutoff);

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("[dry-run] {$count} permintaan WiFi manual akan di-redact (created_at < {$cutoff->toDateTimeString()}).");

            return self::SUCCESS;
        }

        $redacted = $query->update([
            'new_secret' => null,
            'secret_redacted_at' => now(),
        ]);

        $this->info("{$redacted} permintaan WiFi manual di-redact (retensi {$days} hari).");

        return self::SUCCESS;
    }
}
