<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Network\GenieAcsClientService;
use App\Services\Network\OltSidecarClient;
use App\Services\Network\Outage\IncidentCorrelator;
use App\Services\Network\Outage\LinkStatusEvaluator;
use App\Services\Network\Outage\LinkStatusResolver;
use App\Services\Network\Outage\OutageSelfCheckService;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Console\Command;

/**
 * v0.10.1 Outage Engine — evaluasi status koneksi + korelasi insiden, tiap
 * menit (withoutOverlapping). Satu RouterVlan9Probe dibuat per siklus dan
 * dibagi evaluator+correlator → lease/arp per NAS di-fetch sekali (hindari
 * banjir login router). Target siklus < 20 s.
 */
class OutageEvaluate extends Command
{
    protected $signature = 'outage:evaluate';

    protected $description = 'Evaluasi status koneksi pelanggan (radacct + VLAN 9) dan korelasi insiden gangguan';

    public function handle(): int
    {
        $start = microtime(true);

        $probe = app(RouterVlan9Probe::class);
        $evaluator = new LinkStatusEvaluator(
            $probe,
            app(OltSidecarClient::class),
            app(GenieAcsClientService::class),
            app(LinkStatusResolver::class),
            app(OutageSelfCheckService::class),
        );
        $correlator = new IncidentCorrelator($probe);

        $evaluated = 0;
        $opened = 0;
        $resolved = 0;
        $byStatus = [];
        $probeCalls = 0;
        $probeIps = 0;
        $crCalls = 0;
        $routerLogins = 0;
        $arpPings = 0;
        $scCr = 0;
        $scExternal = 0;
        $scIssue = 0;
        $scManual = 0;

        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $res = $evaluator->evaluateTenant($tenantId);
            $corr = $correlator->correlateTenant($tenantId, $res['newly_troubled'], $res['baseline']);

            $evaluated += $res['evaluated'];
            $opened += $corr['opened'];
            $resolved += $corr['resolved'];
            $probeCalls += $res['probe_calls'];
            $probeIps += $res['probe_ips'];
            $crCalls += $res['cr_calls'];
            $routerLogins += $res['router_logins'];
            $arpPings += $res['arp_pings'];
            $sc = $res['selfcheck'] ?? [];
            $scCr += $sc['cr'] ?? 0;
            $scExternal += $sc['external'] ?? 0;
            $scIssue += $sc['issue'] ?? 0;
            $scManual += $sc['manual'] ?? 0;
            foreach ($res['by_status'] as $k => $v) {
                $byStatus[$k] = ($byStatus[$k] ?? 0) + $v;
            }
        }

        $duration = round(microtime(true) - $start, 1);

        $statusStr = collect($byStatus)->map(fn ($v, $k) => "{$k}={$v}")->implode(' ');
        $this->info(
            "outage:evaluate: {$evaluated} subscription, insiden dibuka={$opened} selesai={$resolved}, {$duration}s | ".
            "probe={$probeCalls}/{$probeIps}ip cr={$crCalls} login_router={$routerLogins} arp-ping={$arpPings} | ".
            "selfcheck: cr={$scCr} external={$scExternal} issue={$scIssue} manual={$scManual} | {$statusStr}"
        );

        return self::SUCCESS;
    }
}
