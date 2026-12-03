<?php

namespace Tests\Support;

use App\Services\Network\OltSidecarClient;

/**
 * v0.10.1 — fake OltSidecarClient untuk test evaluator. `probe()` tak
 * menyentuh jaringan; hasil per-IP dikonfigurasi lewat $results.
 */
class FakeOltSidecarClient extends OltSidecarClient
{
    /** @var array<string, array{icmp_ok?: bool, tcp_ok?: bool}> */
    public array $results = [];

    public int $probeCalls = 0;

    /** @var array<int, string> */
    public array $lastIps = [];

    /** @var array<string, int> */
    public array $lastPorts = [];

    /** @var array<int, string> */
    public array $lastSubnets = [];

    public function __construct()
    {
        // Sengaja TIDAK memanggil parent (tak butuh HMAC untuk fake).
    }

    public function probe(array $targets, array $subnets, ?int $requestedBy = null): array
    {
        $this->probeCalls++;
        $this->lastSubnets = array_values($subnets);
        $this->lastIps = [];
        $this->lastPorts = [];

        $results = [];
        foreach ($targets as $t) {
            // EVALUATOR 2: target = {ip, port}; string polos tetap diterima.
            $ip = is_array($t) ? ($t['ip'] ?? null) : $t;
            $port = is_array($t) ? ($t['port'] ?? 7547) : 7547;
            if ($ip === null) {
                continue;
            }
            $this->lastIps[] = $ip;
            $this->lastPorts[$ip] = (int) $port;
            $cfg = $this->results[$ip] ?? [];
            $results[$ip] = [
                'icmp_ok' => $cfg['icmp_ok'] ?? false,
                'tcp_ok' => $cfg['tcp_ok'] ?? false,
                'rtt_ms' => $cfg['rtt_ms'] ?? null,
                'port' => (int) $port,
                'allowed' => true,
            ];
        }

        return ['success' => true, 'results' => $results];
    }
}
