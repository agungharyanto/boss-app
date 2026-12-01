<?php

namespace App\Services\Network\Outage;

use App\Models\CpeDevice;
use App\Models\Nas;
use App\Services\Network\GenieAcsClientService;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.1 Outage Engine — pelajari MAC manajemen VLAN 9 tiap 5 menit:
 * untuk device GenieACS yang Inform ≤ 25 menit, cocokkan IP CRU ke lease
 * BOUND di router → simpan mgmt_mac/mgmt_ip_last ke cpe_devices. IP CRU
 * cepat basi (lease 30 m), jadi MAC yang stabil dipakai LinkStatusEvaluator
 * untuk mencari lease/IP terkini saat IP CRU sudah usang.
 *
 * - IP yang sama dipakai >1 device GenieACS → dilewati + dicatat (ambiguous).
 * - MAC lama tak ditimpa diam-diam: pencocokan selalu per genieacs_device_id
 *   (device sama) — perubahan MAC dicatat (log).
 */
class MgmtMacLearner
{
    private const FRESH_MINUTES = 25;

    public function __construct(
        private readonly GenieAcsClientService $genieAcs,
        private readonly RouterVlan9Probe $probe,
    ) {}

    /**
     * @return array{scanned: int, matched: int, learned: int, changed: int, skipped_dup_ip: int, skipped_no_lease: int}
     */
    public function learn(): array
    {
        // v0.10.1 PERBAIKAN EVALUATOR — baca lease SEKALI per NAS manajemen
        // dan cache tabelnya (satu login/NAS/10 menit). LinkStatusEvaluator
        // (tiap menit) membaca cache ini untuk resolve IP target by
        // mgmt_mac, jadi tak pernah login router hanya untuk lease.
        $managementNas = Nas::withoutGlobalScopes()
            ->whereNotNull('tr069_management_subnet')
            ->whereNotNull('mikrotik_ip')
            ->get();
        foreach ($managementNas as $nas) {
            $this->probe->fetchAndCacheLeases($nas);
        }

        $cutoffIso = now()->subMinutes(self::FRESH_MINUTES)->toIso8601String();

        $devices = $this->genieAcs->queryDevices(
            ['_lastInform' => ['$gte' => $cutoffIso]],
            ['_id', '_lastInform', 'InternetGatewayDevice.ManagementServer.ConnectionRequestURL', 'Device.ManagementServer.ConnectionRequestURL'],
        );

        // Petakan device->ip + hitung berapa device per-IP (deteksi IP ganda).
        $deviceIp = [];
        $ipCount = [];
        foreach ($devices as $device) {
            $id = $device['_id'] ?? null;
            if ($id === null) {
                continue;
            }
            $ip = $this->extractIp($device);
            if ($ip === null) {
                continue;
            }
            $deviceIp[$id] = $ip;
            $ipCount[$ip] = ($ipCount[$ip] ?? 0) + 1;
        }

        $summary = [
            'scanned' => count($deviceIp),
            'matched' => 0,
            'learned' => 0,
            'changed' => 0,
            'skipped_dup_ip' => 0,
            'skipped_no_lease' => 0,
        ];

        foreach ($deviceIp as $deviceId => $ip) {
            if (($ipCount[$ip] ?? 0) > 1) {
                $summary['skipped_dup_ip']++;
                Log::info("MgmtMacLearner: IP {$ip} dipakai >1 device GenieACS — dilewati (ambiguous).");

                continue;
            }

            $nas = $this->probe->nasForManagementIp($ip);
            if ($nas === null) {
                continue;
            }

            $lease = $this->probe->leaseByIp($nas, $ip);
            if ($lease === null || $lease['mac'] === null || ($lease['status'] ?? null) !== 'bound') {
                $summary['skipped_no_lease']++;

                continue;
            }

            $cpe = CpeDevice::withoutGlobalScopes()
                ->where('genieacs_device_id', $deviceId)
                ->first();

            if ($cpe === null) {
                continue;
            }

            $summary['matched']++;
            $newMac = strtoupper($lease['mac']);
            $oldMac = $cpe->mgmt_mac !== null ? strtoupper($cpe->mgmt_mac) : null;

            if ($oldMac === null) {
                $summary['learned']++;
            } elseif ($oldMac !== $newMac) {
                $summary['changed']++;
                Log::info("MgmtMacLearner: MAC manajemen device {$deviceId} berubah {$oldMac} -> {$newMac}.");
            }

            $cpe->forceFill([
                'mgmt_mac' => $newMac,
                'mgmt_ip_last' => $ip,
                'mgmt_mac_learned_at' => now(),
            ])->save();
        }

        return $summary;
    }

    private function extractIp(array $device): ?string
    {
        foreach (['InternetGatewayDevice', 'Device'] as $root) {
            $url = $device[$root]['ManagementServer']['ConnectionRequestURL']['_value'] ?? null;
            if (is_string($url) && preg_match('#https?://(\d+\.\d+\.\d+\.\d+)#', $url, $m) === 1) {
                return $m[1];
            }
        }

        return null;
    }
}
