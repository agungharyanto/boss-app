<?php

namespace Tests\Support;

use App\Models\Nas;
use App\Services\Network\Contracts\RouterOsGateway;

/**
 * v0.10.1 Outage Engine — fake RouterOsGateway lengkap untuk test. Lease/ARP
 * dapat dikonfigurasi; arp-ping per-IP. Tak pernah menyentuh router nyata.
 */
class FakeOutageRouterOsGateway implements RouterOsGateway
{
    /** @var array<int, array{address: ?string, mac: ?string, host_name: ?string, status: ?string, last_seen: ?string}> */
    public array $leases = [];

    /** @var array<int, array{address: ?string, mac: ?string, complete: bool, interface: ?string}> */
    public array $arp = [];

    /** @var array<string, bool> ip => dijawab arp-ping */
    public array $arpPingUp = [];

    public int $arpPingCalls = 0;

    /** @var array<int, int> nas_id => jumlah panggilan batch (≈login) */
    public array $batchCallsByNas = [];

    public int $batchArpPings = 0;

    public function dhcpLeases(Nas $nas): array
    {
        return $this->leases;
    }

    public function arpEntries(Nas $nas, ?string $interface = null): array
    {
        return $this->arp;
    }

    public function arpPing(Nas $nas, string $ip, string $interface, int $count = 2): bool
    {
        $this->arpPingCalls++;

        return $this->arpPingUp[$ip] ?? false;
    }

    public function vlan9RouterBackup(Nas $nas, array $items, string $interface, int $maxArpPing = 20): array
    {
        $this->batchCallsByNas[$nas->id] = ($this->batchCallsByNas[$nas->id] ?? 0) + 1;

        $leaseByMac = [];
        $leaseByIp = [];
        foreach ($this->leases as $l) {
            $mac = isset($l['mac']) ? strtolower($l['mac']) : null;
            if ($mac !== null) {
                $leaseByMac[$mac] = ['ip' => $l['address'] ?? null, 'mac' => $l['mac'] ?? null];
            }
            if (($l['address'] ?? null) !== null) {
                $leaseByIp[$l['address']] = ['ip' => $l['address'], 'mac' => $l['mac'] ?? null];
            }
        }

        $arpComplete = [];
        foreach ($this->arp as $a) {
            if (($a['address'] ?? null) !== null && ($a['complete'] ?? false) === true) {
                $arpComplete[$a['address']] = true;
            }
        }

        $results = [];
        $pings = 0;
        foreach ($items as $item) {
            $key = $item['key'];
            $mac = isset($item['mac']) && $item['mac'] !== null ? strtolower($item['mac']) : null;
            $ip = $item['ip'] ?? null;

            $lease = ($mac !== null ? ($leaseByMac[$mac] ?? null) : null)
                ?? ($ip !== null ? ($leaseByIp[$ip] ?? null) : null);
            $leaseIp = $lease['ip'] ?? null;
            $leaseMac = $lease['mac'] ?? null;
            $target = $leaseIp ?? $ip;

            if ($target === null) {
                $results[$key] = ['up' => false, 'via' => 'none', 'lease_ip' => $leaseIp, 'lease_mac' => $leaseMac];

                continue;
            }
            if (isset($arpComplete[$target])) {
                $results[$key] = ['up' => true, 'via' => 'arp', 'lease_ip' => $leaseIp, 'lease_mac' => $leaseMac];

                continue;
            }
            if ($pings >= $maxArpPing) {
                $results[$key] = ['up' => false, 'via' => 'skipped', 'lease_ip' => $leaseIp, 'lease_mac' => $leaseMac];

                continue;
            }
            $pings++;
            $this->batchArpPings++;
            $up = $this->arpPingUp[$target] ?? false;
            $results[$key] = ['up' => $up, 'via' => 'arp-ping', 'lease_ip' => $leaseIp, 'lease_mac' => $leaseMac];
        }

        return $results;
    }

    // --- metode lain: no-op/default (tak dipakai test outage) ---
    public function ping(Nas $nas): array
    {
        return ['online' => true, 'message' => null];
    }

    public function pingHost(Nas $nas, string $targetIp, int $count = 2): bool
    {
        return false;
    }

    public function provisionApiUser(Nas $nas, string $connectAsUsername, string $connectAsPassword, string $newApiUsername, string $newApiPassword): array
    {
        return ['success' => true, 'message' => null];
    }

    public function currentWireguardEndpointPort(Nas $nas, string $peerCommentNeedle): ?int
    {
        return null;
    }

    public function syncIpPool(Nas $nas, string $comment, string $name, string $ranges): array
    {
        return ['success' => true, 'message' => null];
    }

    public function removeIpPool(Nas $nas, string $comment): array
    {
        return ['success' => true, 'message' => null];
    }

    public function syncPppProfile(Nas $nas, string $comment, string $name, ?string $remoteAddress, ?string $dnsServer, ?string $parentQueue, ?string $localAddress = null, ?string $rateLimit = null, ?string $sessionTimeout = null): array
    {
        return ['success' => true, 'message' => null];
    }

    public function removePppProfile(Nas $nas, string $comment): array
    {
        return ['success' => true, 'message' => null];
    }

    public function syncHotspotServerPool(Nas $nas, string $poolName): array
    {
        return ['success' => true, 'message' => null];
    }

    public function syncHotspotUserProfile(Nas $nas, string $lookupName, string $targetName, ?string $rateLimit, int $sharedUsers, ?string $sessionTimeout, ?string $addressPool = null): array
    {
        return ['success' => true, 'message' => null];
    }

    public function removeHotspotUserProfile(Nas $nas, string $lookupName): array
    {
        return ['success' => true, 'message' => null];
    }

    public function listInterfaces(Nas $nas): array
    {
        return [];
    }

    public function syncPppoeServer(Nas $nas, string $comment, string $serviceName, string $interfaceName, string $defaultProfile): array
    {
        return ['success' => true, 'message' => null];
    }

    public function removePppoeServer(Nas $nas, string $comment): array
    {
        return ['success' => true, 'message' => null];
    }
}
