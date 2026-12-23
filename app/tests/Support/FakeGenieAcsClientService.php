<?php

namespace Tests\Support;

use App\Services\Network\GenieAcsClientService;

/**
 * v0.10.1 PERBAIKAN EVALUATOR 2 — fake GenieACS NBI untuk test evaluator.
 * Tak menyentuh jaringan. `queryDevices()` mengembalikan ConnectionRequestURL
 * per device dari $cru; `connectionRequestProbe()` mengembalikan up/down per
 * device dari $crUp dan menghitung panggilan.
 */
class FakeGenieAcsClientService extends GenieAcsClientService
{
    /** @var array<string, array{ip: string, port: int}>  device_id => CRU */
    public array $cru = [];

    /** @var array<string, bool>  device_id => up (connection request 200) */
    public array $crUp = [];

    /** device_id yang pernah diminta connection request. @var array<int, string> */
    public array $crRequested = [];

    public int $crCalls = 0;

    /** @var array<string, int> device_id => http status untuk sendTask (default 202) */
    public array $sendTaskHttp = [];

    /** @var array<int, array{device_id: string, payload: array<string, mixed>}> */
    public array $sentTasks = [];

    /** @var array<int, string> task_id yang dihapus */
    public array $deletedTasks = [];

    /** @var array<string, array<string, mixed>> device_id => tree (findDeviceById) */
    public array $devices = [];

    /** @var array<string, string> device_id => _lastInform ISO8601 (kesegaran gerbang changeWifi) */
    public array $lastInform = [];

    /** Bila true, task dari sendTask ditandai masih "pending" (getTasks mengembalikannya). */
    public bool $keepTasksPending = false;

    /** @var array<int, string> task_id yang masih pending (getTasks) */
    public array $pendingTaskIds = [];

    private int $taskSeq = 0;

    public function __construct()
    {
        // Sengaja TIDAK memanggil parent (tak butuh baseUrl/config untuk fake).
    }

    public function findDeviceById(string $id): ?array
    {
        $tree = $this->devices[$id] ?? null;
        if ($tree === null) {
            return null;
        }
        if (! array_key_exists('_lastInform', $tree) && isset($this->lastInform[$id])) {
            $tree['_lastInform'] = $this->lastInform[$id];
        }

        return $tree;
    }

    public function sendTask(string $deviceId, array $taskPayload, bool $connectionRequest = true): array
    {
        $this->taskSeq++;
        $taskId = 'task-'.$this->taskSeq;
        $this->sentTasks[] = ['device_id' => $deviceId, 'payload' => $taskPayload];
        $status = $this->sendTaskHttp[$deviceId] ?? 202;
        if ($this->keepTasksPending) {
            $this->pendingTaskIds[] = $taskId;
        }

        return ['task_id' => $taskId, 'connection_request_ok' => $status === 200, 'http_status' => $status];
    }

    public function getTasks(array $query, array $projection = [], int $limit = 200, int $skip = 0): array
    {
        $id = $query['_id'] ?? null;
        if ($id === null) {
            return [];
        }

        return in_array($id, $this->pendingTaskIds, true) ? [['_id' => $id]] : [];
    }

    public function deleteTask(string $taskId): void
    {
        $this->deletedTasks[] = $taskId;
    }

    public function queryDevices(array $mongoQuery, array $projection = []): array
    {
        $ids = $mongoQuery['_id']['$in'] ?? (isset($mongoQuery['_id']) ? [$mongoQuery['_id']] : []);
        $out = [];
        foreach ($ids as $id) {
            $cru = $this->cru[$id] ?? null;
            $device = ['_id' => $id];
            if ($cru !== null) {
                $url = 'http://'.$cru['ip'].':'.$cru['port'].'/';
                $device['InternetGatewayDevice'] = [
                    'ManagementServer' => [
                        'ConnectionRequestURL' => ['_value' => $url],
                    ],
                ];
            }
            $out[] = $device;
        }

        return $out;
    }

    public function connectionRequestProbe(array $items, int $perTimeout = 5): array
    {
        $this->crCalls += count($items);
        $out = [];
        foreach ($items as $it) {
            $id = $it['device_id'];
            $this->crRequested[] = $id;
            $up = $this->crUp[$id] ?? false;
            $out[$id] = ['up' => $up, 'http_status' => $up ? 200 : 202];
        }

        return $out;
    }
}
