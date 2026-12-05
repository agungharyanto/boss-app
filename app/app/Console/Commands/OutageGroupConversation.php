<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Network\Outage\OutageGroupConversationService;
use Illuminate\Console\Command;

/**
 * v0.10.3 — menggerakkan percakapan grup teknisi untuk insiden massal, tiap
 * menit (withoutOverlapping, idempoten, TANPA job delayed — semua keputusan
 * waktu dihitung ulang dari kolom state insiden tiap tick). Lihat
 * OutageGroupConversationService::tick().
 */
class OutageGroupConversation extends Command
{
    protected $signature = 'outage:group-conversation';

    protected $description = 'Kirim alert & gerakkan percakapan grup teknisi 2 arah untuk insiden gangguan massal';

    public function handle(OutageGroupConversationService $service): int
    {
        $alerts = 0;
        $timeouts = 0;
        $reminders = 0;
        $recoveries = 0;
        $noRoute = 0;

        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $res = $service->tick($tenantId);
            $alerts += $res['alerts'];
            $timeouts += $res['timeouts'];
            $reminders += $res['reminders'];
            $recoveries += $res['recoveries'];
            $noRoute += $res['skipped_no_route'] ? 1 : 0;
        }

        $this->info("outage:group-conversation: alert={$alerts} timeout={$timeouts} reminder={$reminders} pulih={$recoveries} tenant_tanpa_route={$noRoute}");

        return self::SUCCESS;
    }
}
