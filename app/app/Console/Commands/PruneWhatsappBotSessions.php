<?php

namespace App\Console\Commands;

use App\Models\WhatsappBotSession;
use Illuminate\Console\Command;

/**
 * v0.29.3 — retensi sesi bot WhatsApp: hapus baris yang sudah lama tak aktif
 * (updated_at > N hari lalu) DAN jedanya sudah lewat / tak ada. Mencegah tabel
 * whatsapp_bot_sessions tumbuh tanpa batas (aturan: tidak boleh tabel
 * time-series tanpa retensi). Harian.
 */
class PruneWhatsappBotSessions extends Command
{
    protected $signature = 'whatsapp:prune-bot-sessions {--days=30} {--dry-run}';

    protected $description = 'Hapus sesi bot WhatsApp yang sudah lama tidak aktif (retensi).';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $query = WhatsappBotSession::query()
            ->where('updated_at', '<', $cutoff)
            ->where(function ($q) {
                $q->whereNull('paused_until')->orWhere('paused_until', '<', now());
            });

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("[dry-run] {$count} sesi bot akan dihapus (updated_at < {$cutoff->toDateTimeString()}).");

            return self::SUCCESS;
        }

        $deleted = $query->delete();
        $this->info("{$deleted} sesi bot dihapus (retensi {$days} hari).");

        return self::SUCCESS;
    }
}
