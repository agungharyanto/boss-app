<?php

namespace Tests\Support;

use App\Models\CpeDevice;
use App\Services\Network\Outage\OutageWanWriter;

/**
 * v0.10.2 — fake OutageWanWriter untuk test self-check. Nol jaringan. Hasil
 * baca modem dikonfigurasi per device_id lewat $reads; tulis (repush/recreate)
 * dicatat ke $writes (membuktikan "nol tulis" di mode simulasi).
 */
class FakeOutageWanWriter extends OutageWanWriter
{
    /** @var array<string, array<string, mixed>> device_id => hasil readWanPppoe */
    public array $reads = [];

    /** @var array<int, array{kind: string, device_id: ?string, path: ?string}> */
    public array $writes = [];

    public int $repushCalls = 0;

    public int $recreateCalls = 0;

    public bool $recreateThrows = false;

    public function __construct()
    {
        // Sengaja TIDAK memanggil parent (tak butuh GenieAcs/Ctcom nyata).
    }

    public function readWanPppoe(CpeDevice $cpe, int $crTimeout, ?string $radcheckUsername = null): array
    {
        $id = (string) $cpe->genieacs_device_id;
        $default = [
            'verified' => true, 'http' => 200, 'wan_present' => true, 'path' => 'IGD.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1',
            'instance' => 1, 'connected' => false, 'has_ip' => false, 'enable' => true,
            'username' => $radcheckUsername, 'status' => 'Connecting', 'external_ip' => '0.0.0.0',
            'last_error' => 'ERROR_IP_CONFIGURATION', 'uptime' => 0,
        ];

        return array_merge($default, $this->reads[$id] ?? []);
    }

    public function repushCredentials(CpeDevice $cpe, string $path, string $username, string $password): array
    {
        $this->repushCalls++;
        $this->writes[] = ['kind' => 'repush', 'device_id' => (string) $cpe->genieacs_device_id, 'path' => $path];

        return ['task_id' => 'task-repush-'.$cpe->id, 'http' => 200];
    }

    public function recreateWanCtcom(CpeDevice $cpe, ?int $requestedBy = null): array
    {
        $this->recreateCalls++;
        $this->writes[] = ['kind' => 'recreate', 'device_id' => (string) $cpe->genieacs_device_id, 'path' => null];
        if ($this->recreateThrows) {
            throw new \RuntimeException('recreate gagal (fake)');
        }

        return ['task_id' => 'task-recreate-'.$cpe->id, 'http' => 200];
    }
}
