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

    /** @var array<int, string> */
    public array $lastSubnets = [];

    public function __construct()
    {
        // Sengaja TIDAK memanggil parent (tak butuh HMAC untuk fake).
    }

    public function probe(array $ips, array $subnets, ?int $requestedBy = null): array
    {
        $this->probeCalls++;
        $this->lastIps = array_values($ips);
        $this->lastSubnets = array_values($subnets);

        $results = [];
        foreach ($ips as $ip) {
            $cfg = $this->results[$ip] ?? [];
            $results[$ip] = [
                'icmp_ok' => $cfg['icmp_ok'] ?? false,
                'tcp_ok' => $cfg['tcp_ok'] ?? false,
                'rtt_ms' => $cfg['rtt_ms'] ?? null,
                'allowed' => true,
            ];
        }

        return ['success' => true, 'results' => $results];
    }
}
