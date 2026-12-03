<?php

namespace App\Console\Commands;

use App\Services\Network\Outage\OutageRetentionService;
use Illuminate\Console\Command;

/**
 * v0.10.1 Outage Engine — retensi harian: prune transisi > 30 hari & insiden
 * resolved > 180 hari (default per tenant). Lihat OutageRetentionService.
 */
class OutagePrune extends Command
{
    protected $signature = 'outage:prune';

    protected $description = 'Prune outage_link_transitions lama & insiden resolved lama (retensi per tenant)';

    public function handle(OutageRetentionService $service): int
    {
        $r = $service->prune();
        $this->info("outage:prune: transisi dihapus={$r['transitions_deleted']} insiden dihapus={$r['incidents_deleted']}");

        return self::SUCCESS;
    }
}
