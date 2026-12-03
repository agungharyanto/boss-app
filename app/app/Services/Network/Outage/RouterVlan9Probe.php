<?php

namespace App\Services\Network\Outage;

use App\Models\Nas;
use App\Services\Network\Contracts\RouterOsGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * v0.10.1 Outage Engine — pengecek VLAN 9 TR-069 lewat router (RouterOsGateway,
 * metode BACA). Satu koneksi API per NAS per siklus (lease+arp di-cache in-
 * memory per instance → dibuat baru tiap siklus evaluate) supaya tak membanjiri
 * log login router.
 *
 * Router dipilih dari `nas` yang `tr069_management_subnet`-nya MEMUAT IP
 * manajemen target (FAKTA: VLAN 9 = 10.1.0.0/20 di ro-hotspot NAS#3). Modem
 * TIDAK menjawab ICMP biasa → pakai arp-ping L2 lewat interface VLAN 9.
 */
class RouterVlan9Probe
{
    /** @var array<int, array<int, array{address: ?string, mac: ?string, host_name: ?string, status: ?string, last_seen: ?string}>> */
    private array $leasesByNas = [];

    /** @var array<int, array<int, array{address: ?string, mac: ?string, complete: bool, interface: ?string}>> */
    private array $arpByNas = [];

    /** @var Collection<int, Nas>|null */
    private ?Collection $managementNas = null;

    public function __construct(private readonly RouterOsGateway $gateway) {}

    private function leaseCacheKey(int $nasId): string
    {
        return "outage:leases:{$nasId}";
    }

    /**
     * v0.10.1 PERBAIKAN EVALUATOR — baca lease sekali dari router dan cache
     * tabelnya per NAS (dipanggil MgmtMacLearner tiap 10 menit). Evaluator
     * yang jalan tiap menit membaca cache ini (leaseAddressByMacCached),
     * jadi TIDAK login ke router hanya untuk resolve IP target.
     *
     * @return array<int, array{address: ?string, mac: ?string, host_name: ?string, status: ?string, last_seen: ?string}>
     */
    public function fetchAndCacheLeases(Nas $nas): array
    {
        $leases = $this->gateway->dhcpLeases($nas);
        $this->leasesByNas[$nas->id] = $leases;

        if ($leases !== []) {
            Cache::put(
                $this->leaseCacheKey($nas->id),
                $leases,
                now()->addMinutes((int) config('services.outage.lease_cache_minutes', 12)),
            );
        }

        return $leases;
    }

    /**
     * @return array<int, array{address: ?string, mac: ?string, host_name: ?string, status: ?string, last_seen: ?string}>
     */
    public function cachedLeases(int $nasId): array
    {
        return Cache::get($this->leaseCacheKey($nasId), []);
    }

    /**
     * Alamat lease terkini (prioritas bound) untuk $mac dari CACHE lease —
     * tanpa login router. null bila tak ada.
     */
    public function leaseAddressByMacCached(int $nasId, string $mac): ?string
    {
        $needle = strtolower($mac);
        $match = null;

        foreach ($this->cachedLeases($nasId) as $lease) {
            if (($lease['mac'] ?? null) !== null && strtolower($lease['mac']) === $needle) {
                if (($lease['status'] ?? null) === 'bound') {
                    return $lease['address'];
                }
                $match ??= $lease['address'];
            }
        }

        return $match;
    }

    /**
     * Cadangan VLAN 9 (satu login per NAS: lease + ARP + arp-ping) —
     * delegasi ke gateway dengan interface VLAN 9 terkonfigurasi.
     *
     * @param  array<int, array{key: int|string, mac: ?string, ip: ?string}>  $items
     * @return array<int|string, array{up: bool, via: string, lease_ip: ?string, lease_mac: ?string}>
     */
    public function vlan9RouterBackup(Nas $nas, array $items, int $maxArpPing): array
    {
        return $this->gateway->vlan9RouterBackup($nas, $items, $this->vlan9Interface(), $maxArpPing);
    }

    /**
     * Nama interface VLAN 9 default untuk arp-ping (dapat di-override config).
     */
    private function vlan9Interface(): string
    {
        return (string) config('services.outage.vlan9_interface', 'vlan9-TR069');
    }

    /**
     * Daftar subnet manajemen (tr069_management_subnet) semua NAS ber-mikrotik_ip
     * — dikirim ke /net/probe sebagai daftar subnet yang diizinkan.
     *
     * @return array<int, string>
     */
    public function managementSubnets(): array
    {
        $this->loadManagementNas();

        return $this->managementNas
            ->pluck('tr069_management_subnet')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function loadManagementNas(): void
    {
        if ($this->managementNas === null) {
            $this->managementNas = Nas::withoutGlobalScopes()
                ->whereNotNull('tr069_management_subnet')
                ->whereNotNull('mikrotik_ip')
                ->get();
        }
    }

    /**
     * NAS yang tr069_management_subnet-nya memuat $ip, atau null.
     */
    public function nasForManagementIp(string $ip): ?Nas
    {
        $this->loadManagementNas();

        foreach ($this->managementNas as $nas) {
            if ($this->ipInCidr($ip, (string) $nas->tr069_management_subnet)) {
                return $nas;
            }
        }

        return null;
    }

    /**
     * Lease bound yang cocok dengan $ip di router $nas (atau null).
     *
     * @return array{address: ?string, mac: ?string, host_name: ?string, status: ?string, last_seen: ?string}|null
     */
    public function leaseByIp(Nas $nas, string $ip): ?array
    {
        foreach ($this->leases($nas) as $lease) {
            if ($lease['address'] === $ip) {
                return $lease;
            }
        }

        return null;
    }

    /**
     * Lease (prioritas bound/active) yang cocok dengan $mac — dipakai saat IP
     * CRU basi tapi MAC manajemen diketahui. Mengembalikan lease dengan
     * alamat terkini. MAC dinormalisasi case-insensitive.
     *
     * @return array{address: ?string, mac: ?string, host_name: ?string, status: ?string, last_seen: ?string}|null
     */
    public function leaseByMac(Nas $nas, string $mac): ?array
    {
        $needle = strtolower($mac);
        $match = null;

        foreach ($this->leases($nas) as $lease) {
            if ($lease['mac'] !== null && strtolower($lease['mac']) === $needle) {
                // Prioritaskan lease bound (status tercatat 'bound').
                if (($lease['status'] ?? null) === 'bound') {
                    return $lease;
                }
                $match ??= $lease;
            }
        }

        return $match;
    }

    /**
     * Entri ARP untuk $ip (atau null). complete=true = L2 reachable.
     *
     * @return array{address: ?string, mac: ?string, complete: bool, interface: ?string}|null
     */
    public function arpByIp(Nas $nas, string $ip): ?array
    {
        foreach ($this->arp($nas) as $entry) {
            if ($entry['address'] === $ip) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * arp-ping L2 ke $ip lewat interface VLAN 9 (dari entri ARP bila ada,
     * fallback config). true bila router menjawab.
     */
    public function arpPing(Nas $nas, string $ip): bool
    {
        $arp = $this->arpByIp($nas, $ip);
        $interface = $arp['interface'] ?? $this->vlan9Interface();

        return $this->gateway->arpPing($nas, $ip, $interface);
    }

    /**
     * @return array<int, array{address: ?string, mac: ?string, host_name: ?string, status: ?string, last_seen: ?string}>
     */
    private function leases(Nas $nas): array
    {
        return $this->leasesByNas[$nas->id] ??= $this->gateway->dhcpLeases($nas);
    }

    /**
     * @return array<int, array{address: ?string, mac: ?string, complete: bool, interface: ?string}>
     */
    private function arp(Nas $nas): array
    {
        return $this->arpByNas[$nas->id] ??= $this->gateway->arpEntries($nas, $this->vlan9Interface());
    }

    private function ipInCidr(string $ip, string $cidr): bool
    {
        if (! str_contains($cidr, '/')) {
            return false;
        }

        [$net, $bits] = explode('/', $cidr, 2);
        $ipLong = ip2long($ip);
        $netLong = ip2long($net);

        if ($ipLong === false || $netLong === false) {
            return false;
        }

        $bits = (int) $bits;
        if ($bits < 0 || $bits > 32) {
            return false;
        }

        $mask = $bits === 0 ? 0 : ((-1 << (32 - $bits)) & 0xFFFFFFFF);

        return ($ipLong & $mask) === ($netLong & $mask);
    }
}
