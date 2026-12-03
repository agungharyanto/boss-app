<?php

namespace App\Console\Commands;

use App\Services\Network\Outage\MgmtMacLearner;
use Illuminate\Console\Command;

/**
 * v0.10.1 Outage Engine — pelajari MAC manajemen VLAN 9 tiap 5 menit
 * (withoutOverlapping). Lihat MgmtMacLearner.
 */
class OutageLearnMgmtMac extends Command
{
    protected $signature = 'outage:learn-mgmt-mac';

    protected $description = 'Pelajari MAC manajemen VLAN 9 (cocokkan IP CRU GenieACS ke lease bound router)';

    public function handle(MgmtMacLearner $learner): int
    {
        $start = microtime(true);
        $s = $learner->learn();
        $duration = round(microtime(true) - $start, 1);

        $this->info(
            "outage:learn-mgmt-mac: scan={$s['scanned']} cocok={$s['matched']} dipelajari={$s['learned']} ".
            "berubah={$s['changed']} dup-ip={$s['skipped_dup_ip']} tanpa-lease={$s['skipped_no_lease']}, {$duration}s"
        );

        return self::SUCCESS;
    }
}
