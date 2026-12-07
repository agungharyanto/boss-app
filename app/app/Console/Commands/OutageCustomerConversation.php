<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Network\Outage\OutageCustomerConversationService;
use Illuminate\Console\Command;

/**
 * v0.10.5 — menggerakkan percakapan dua arah dengan pelanggan gangguan tiap
 * menit (withoutOverlapping, idempoten, TANPA job delayed — semua keputusan
 * waktu dihitung ulang dari kolom percakapan tiap tick): debounce pemicu
 * individual, timeout 30 menit → tiket, ETA → tanya ulang, "sudah/belum" lewat
 * batas → tiket, tiket selesai tapi masih down 10 menit → buka lagi, pulih →
 * tutup. Lihat OutageCustomerConversationService::tick().
 */
class OutageCustomerConversation extends Command
{
    protected $signature = 'outage:customer-conversation';

    protected $description = 'Pemicu + timer percakapan dua arah ke pelanggan gangguan (pertanyaan listrik/dimatikan + tiket)';

    public function handle(OutageCustomerConversationService $service): int
    {
        $triggered = 0;
        $followups = 0;
        $tickets = 0;
        $closed = 0;
        $reopened = 0;

        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $res = $service->tick((int) $tenantId);
            $triggered += $res['triggered_individual'];
            $followups += $res['followups'];
            $tickets += $res['tickets'];
            $closed += $res['closed'];
            $reopened += $res['reopened'];
        }

        $this->info("outage:customer-conversation: pemicu_individual={$triggered} tanya_ulang={$followups} tiket={$tickets} tutup={$closed} buka_lagi={$reopened}");

        return self::SUCCESS;
    }
}
