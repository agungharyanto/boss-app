<?php

namespace App\Console\Commands;

use App\Models\OutageSetting;
use App\Models\Tenant;
use App\Services\Network\GenieAcsClientService;
use App\Services\Network\OltSidecarClient;
use App\Services\Network\Outage\IncidentCorrelator;
use App\Services\Network\Outage\LinkStatusEvaluator;
use App\Services\Network\Outage\LinkStatusResolver;
use App\Services\Network\Outage\OutageSelfCheckService;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * v0.10.2 Outage Engine — SWEEP VLAN 9 berkala (penentu Down). Mem-probe VLAN 9
 * SEMUA pelanggan Active ber-CRU (bukan hanya yang radacct-down): probe sidecar
 * → connection request GenieACS → router HANYA untuk dugaan down BARU (satu
 * sesi API per NAS). Dijadwalkan everyMinute + self-gate per tenant
 * (vlan9_sweep_minutes, default 5) — pola DispatchWorkOrders. Self-check
 * TIDAK dijalankan di sini (itu tugas outage:evaluate tiap menit).
 */
class OutageVlan9Sweep extends Command
{
    protected $signature = 'outage:vlan9-sweep {--force : Abaikan gate interval per tenant}';

    protected $description = 'Sweep VLAN 9 berkala semua pelanggan ber-CRU (penentu Down)';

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

        $force = (bool) $this->option('force');
        $ran = 0;
        $evaluated = 0;
        $probeCalls = 0;
        $probeIps = 0;
        $crCalls = 0;
        $routerLogins = 0;
        $opened = 0;
        $resolved = 0;
        $byStatus = [];

        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $setting = OutageSetting::forTenant($tenantId);
            if (! $setting->outage_enabled) {
                continue;
            }
            $interval = max(1, (int) $setting->vlan9_sweep_minutes);
            $key = "outage:vlan9-sweep:last:{$tenantId}";
            $last = Cache::get($key);
            // v0.10.2.1: JANGAN pakai now()->diffInMinutes($last) — di Carbon 3
            // diff BERTANDA (negatif untuk $last di masa lalu) → "negatif < 5"
            // selalu true → sweep terjadwal skip SELAMANYA setelah run pertama,
            // online_vlan9 lalu runtuh. Bandingkan instan secara eksplisit.
            $lastAt = $last !== null ? Carbon::parse($last) : null;
            if (! $force && $lastAt !== null && $lastAt->gt(now()->subMinutes($interval))) {
                continue;
            }
            Cache::put($key, now(), now()->addDay());

            $res = $evaluator->evaluateTenant($tenantId, 'sweep');
            $corr = $correlator->correlateTenant($tenantId, $res['newly_troubled'], $res['baseline']);

            $ran++;
            $evaluated += $res['evaluated'];
            $probeCalls += $res['probe_calls'];
            $probeIps += $res['probe_ips'];
            $crCalls += $res['cr_calls'];
            $routerLogins += $res['router_logins'];
            $opened += $corr['opened'];
            $resolved += $corr['resolved'];
            foreach ($res['by_status'] as $k => $v) {
                $byStatus[$k] = ($byStatus[$k] ?? 0) + $v;
            }
        }

        $duration = round(microtime(true) - $start, 1);
        $statusStr = collect($byStatus)->map(fn ($v, $k) => "{$k}={$v}")->implode(' ');
        $this->info(
            "outage:vlan9-sweep: tenant={$ran} subscription={$evaluated} insiden dibuka={$opened} selesai={$resolved}, {$duration}s | ".
            "probe={$probeCalls}/{$probeIps}ip cr={$crCalls} login_router={$routerLogins} | {$statusStr}"
        );

        return self::SUCCESS;
    }
}
