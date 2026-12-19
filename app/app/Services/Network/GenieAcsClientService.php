<?php

namespace App\Services\Network;

use App\Enums\Tr069Root;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Thin wrapper around genieacs-nbi's REST API — reached container-to-
 * container over boss-network only (config('services.genieacs.nbi_url'),
 * default http://genieacs-nbi:7557). genieacs-nbi has NO authentication of
 * its own; network isolation (no host port at all — see docker-compose.yml)
 * is the actual security boundary, not anything this class does.
 *
 * Response shape confirmed for real (not assumed from docs, which don't
 * show a full example) by sending a raw TR-069 Inform SOAP request to a
 * live genieacs-cwmp and reading back what genieacs-nbi actually returned:
 * each device is `{"_id": "OUI-ProductClass-SerialNumber", "_deviceId": {
 * "_Manufacturer", "_OUI", "_ProductClass", "_SerialNumber"}, "_lastInform":
 * ..., "InternetGatewayDevice": {"DeviceInfo": {"Manufacturer": {"_value":
 * ...}, ...}}}` — every leaf TR-069 parameter is an object with a `_value`
 * key, matching the nested path exactly (never a flat dotted key), and
 * `_deviceId` mirrors the Inform's own DeviceId struct regardless of which
 * root (TR-098/TR-181) the device otherwise uses.
 */
class GenieAcsClientService
{
    private readonly string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $this->baseUrl = $baseUrl ?? config('services.genieacs.nbi_url');
    }

    public function findDeviceById(string $id): ?array
    {
        $devices = $this->queryDevices(['_id' => $id]);

        return $devices[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $mongoQuery
     * @param  array<int, string>  $projection
     * @return array<int, array<string, mixed>>
     */
    public function queryDevices(array $mongoQuery, array $projection = []): array
    {
        $query = ['query' => json_encode($mongoQuery)];

        if ($projection !== []) {
            $query['projection'] = implode(',', $projection);
        }

        $response = Http::baseUrl($this->baseUrl)->get('/devices', $query)->throw();

        return $response->json() ?? [];
    }

    /**
     * Manufacturer/model/serial straight from `_deviceId` (present on every
     * device regardless of root — it comes from the Inform RPC's own
     * DeviceId struct, a required field of TR-069 itself, not a
     * vendor-specific parameter path) for manufacturer/serial, but
     * ModelName specifically has no DeviceId equivalent — that one genuinely
     * needs the DeviceInfo.* parameter tree, so root detection (TR-098 vs
     * TR-181) still matters for it. Tries InternetGatewayDevice.DeviceInfo.*
     * first, falls back to Device.DeviceInfo.* when the first is absent —
     * caller (CpeBindingService) persists which root actually resolved to
     * `cpe_devices.tr069_root` so later parameter queries don't have to
     * re-guess.
     *
     * @return array{manufacturer: ?string, model_name: ?string, serial_number: ?string, tr069_root: ?Tr069Root}
     */
    public function getStandardIdentity(string $deviceId): array
    {
        $device = $this->findDeviceById($deviceId);

        if ($device === null) {
            return ['manufacturer' => null, 'model_name' => null, 'serial_number' => null, 'tr069_root' => null];
        }

        $deviceIdStruct = $device['_deviceId'] ?? [];
        $manufacturer = $deviceIdStruct['_Manufacturer'] ?? null;
        $serialNumber = $deviceIdStruct['_SerialNumber'] ?? null;

        foreach ([Tr069Root::InternetGatewayDevice, Tr069Root::Device] as $root) {
            $modelName = $device[$root->value]['DeviceInfo']['ModelName']['_value'] ?? null;

            if ($modelName !== null) {
                return [
                    'manufacturer' => $manufacturer,
                    'model_name' => $modelName,
                    'serial_number' => $serialNumber,
                    'tr069_root' => $root,
                ];
            }
        }

        return [
            'manufacturer' => $manufacturer,
            'model_name' => null,
            'serial_number' => $serialNumber,
            'tr069_root' => null,
        ];
    }

    /**
     * Queues a task for a device — e.g. `['name' => 'reboot']` or
     * `['name' => 'setParameterValues', 'parameterValues' => [[$path,
     * $value, $type], ...]]` (GenieACS's own NBI task shapes). $connectionRequest
     * is v0.7.3's still-unverified instant-push mechanism — see
     * App\Services\Network\CpeActionService's own docblock for why this
     * class deliberately never claims the RESULT of the connection request
     * attempt means anything: confirmed for real (manual `POST
     * /devices/{id}/tasks?connection_request` during the v0.7.3
     * investigation) that GenieACS still returns a real task `_id` (HTTP
     * 202, reason phrase "Device is offline") even when the connection
     * request itself fails outright — the task is enqueued either way and
     * runs on the device's next natural Inform if the instant push didn't
     * land. `->throw()` here means only the ENQUEUE failing (a genuine
     * HTTP 4xx/5xx from genieacs-nbi, e.g. malformed device id) raises —
     * never something callers should conflate with the device being
     * offline, which is a normal, harmless outcome of this call.
     *
     * @param  array<string, mixed>  $taskPayload
     * @return array{task_id: ?string, connection_request_ok: bool, http_status: int}
     */
    public function sendTask(string $deviceId, array $taskPayload, bool $connectionRequest = true): array
    {
        $path = '/devices/'.rawurlencode($deviceId).'/tasks'.($connectionRequest ? '?connection_request' : '');

        $response = Http::baseUrl($this->baseUrl)->post($path, $taskPayload)->throw();

        return [
            'task_id' => $response->json('_id'),
            // GenieACS returns 200 only when the connection request itself
            // reached the device and the task ran immediately; 202 means
            // merely queued for the next Inform. Neither is proof the
            // device finished executing the task.
            'connection_request_ok' => $response->status() === 200,
            'http_status' => $response->status(),
        ];
    }

    /**
     * v0.10.1 PERBAIKAN EVALUATOR 2 — connection request PARALEL sebagai uji
     * liveness VLAN 9. Task = getParameterValues ringan (DeviceInfo.
     * SerialNumber) — BACA, bukan tulis (bukan setParameterValues/reboot/
     * preset). HTTP 200 dari NBI = perangkat Inform dalam timeout CR internal
     * NBI (±2s, tak bisa diubah via query) = VLAN 9 UP. 202 = tak merespons
     * (task antre) → task DIHAPUS supaya antrean GenieACS tak menumpuk untuk
     * modem yang memang mati. $perTimeout = batas HTTP klien (NBI sendiri
     * sudah balas dalam ±2s), BUKAN Sleep 90s ala CpeDeviceStatusSyncService.
     *
     * v0.29.1 — tiap item boleh membawa `last_inform` (?Carbon). Device yang
     * offline lebih lama dari ambang (GenieAcsProbeGate) TIDAK di-POST dan
     * dikembalikan `up=false` (= persis seperti CR gagal → klasifikasi outage
     * tidak berubah). Device yang baru saja diprobe (dedupe window, dibagi
     * dengan sync-device-status) memakai HASIL probe terakhir tanpa POST
     * baru. Hanya device sisa yang benar-benar di-POST.
     *
     * @param  array<int, array{device_id: string, root: string, last_inform?: ?Carbon}>  $items
     * @return array<string, array{up: bool, http_status: ?int}> keyed by device_id
     */
    public function connectionRequestProbe(array $items, int $perTimeout = 5): array
    {
        if ($items === []) {
            return [];
        }

        $gate = app(GenieAcsProbeGate::class);

        $out = [];
        $toProbe = [];
        foreach ($items as $it) {
            $id = $it['device_id'];
            $cached = $gate->recentCr($id);
            if ($cached !== null) {
                $out[$id] = $cached;

                continue;
            }
            if (array_key_exists('last_inform', $it) && $gate->isOffline($it['last_inform'] ?? null)) {
                // Lewati modem offline lama — tidak di-cache supaya pemulihan
                // terdeteksi siklus berikutnya begitu ia Inform lagi.
                $out[$id] = ['up' => false, 'http_status' => null];

                continue;
            }
            $toProbe[] = $it;
        }

        if ($toProbe === []) {
            return $out;
        }

        $responses = Http::pool(function ($pool) use ($toProbe, $perTimeout) {
            $requests = [];
            foreach ($toProbe as $it) {
                $path = '/devices/'.rawurlencode($it['device_id']).'/tasks?connection_request';
                $requests[] = $pool->as($it['device_id'])
                    ->baseUrl($this->baseUrl)
                    ->timeout($perTimeout)
                    ->post($path, [
                        'name' => 'getParameterValues',
                        'parameterNames' => [$it['root'].'.DeviceInfo.SerialNumber'],
                    ]);
            }

            return $requests;
        });

        $staleTasks = [];
        foreach ($toProbe as $it) {
            $id = $it['device_id'];
            $r = $responses[$id] ?? null;
            if (! $r instanceof Response) {
                // ConnectionException/timeout tertangkap pool → bukan Response.
                $out[$id] = ['up' => false, 'http_status' => null];
                $gate->rememberCr($id, $out[$id]);

                continue;
            }
            $status = $r->status();
            $out[$id] = ['up' => $status === 200, 'http_status' => $status];
            $gate->rememberCr($id, $out[$id]);
            if ($status !== 200) {
                $taskId = $r->json('_id');
                if (is_string($taskId) && $taskId !== '') {
                    $staleTasks[] = $taskId;
                }
            }
        }

        foreach ($staleTasks as $taskId) {
            $this->deleteTask($taskId);
        }

        return $out;
    }

    /**
     * Hapus task NBI (cleanup best-effort — bukan write ke perangkat).
     * Dipakai connectionRequestProbe() untuk membuang task getParameterValues
     * yang mengantre (perangkat offline) agar antrean GenieACS tak menumpuk.
     */
    public function deleteTask(string $taskId): void
    {
        try {
            Http::baseUrl($this->baseUrl)->timeout(5)->delete('/tasks/'.rawurlencode($taskId));
        } catch (Throwable $e) {
            // Best-effort; task akan kedaluwarsa sendiri saat Inform berikutnya.
        }
    }

    /**
     * v0.29.1 (genieacs:prune-tasks) — daftar task via NBI GET /tasks dengan
     * query Mongo (mis. {"timestamp":{"$lt":"<ISO>"}}), ber-paging. Field
     * waktu task di versi GenieACS ini = `timestamp` (dikonfirmasi audit).
     *
     * @param  array<string, mixed>  $query
     * @param  array<int, string>  $projection
     * @return array<int, array<string, mixed>>
     */
    public function getTasks(array $query, array $projection = [], int $limit = 200, int $skip = 0): array
    {
        $params = ['query' => json_encode($query), 'limit' => $limit, 'skip' => $skip];
        if ($projection !== []) {
            $params['projection'] = implode(',', $projection);
        }

        $resp = Http::baseUrl($this->baseUrl)->timeout(30)->get('/tasks/', $params)->throw();
        $json = $resp->json();

        return is_array($json) ? $json : [];
    }

    /**
     * Jumlah task yang cocok query — dari header `total` respons NBI (tanpa
     * menarik dokumen). Field waktu = `timestamp` (ISO string di query, mis.
     * {"timestamp":{"$lt":"2026-12-12T00:00:00.000Z"}} — dikonfirmasi bekerja
     * di versi GenieACS ini; format {"$date":...} TIDAK bekerja).
     *
     * @param  array<string, mixed>  $query
     */
    public function countTasks(array $query): int
    {
        $resp = Http::baseUrl($this->baseUrl)->timeout(30)->get('/tasks/', ['query' => json_encode($query), 'limit' => 1])->throw();

        return (int) $resp->header('total');
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function countFaults(array $query): int
    {
        $resp = Http::baseUrl($this->baseUrl)->timeout(30)->get('/faults/', ['query' => json_encode($query), 'limit' => 1])->throw();

        return (int) $resp->header('total');
    }

    /**
     * Daftar fault via NBI GET /faults dengan query Mongo. _id fault =
     * "<deviceId>:<channel>" (channel task = "task_<taskId>").
     *
     * @param  array<string, mixed>  $query
     * @param  array<int, string>  $projection
     * @return array<int, array<string, mixed>>
     */
    public function getFaults(array $query, array $projection = [], int $limit = 1000, int $skip = 0): array
    {
        $params = ['query' => json_encode($query), 'limit' => $limit, 'skip' => $skip];
        if ($projection !== []) {
            $params['projection'] = implode(',', $projection);
        }

        $resp = Http::baseUrl($this->baseUrl)->timeout(30)->get('/faults/', $params)->throw();
        $json = $resp->json();

        return is_array($json) ? $json : [];
    }

    /**
     * Hapus fault NBI by _id ("<deviceId>:<channel>"). true bila 2xx.
     * Idempoten — 404 (sudah tak ada) dianggap bukan kegagalan.
     */
    public function deleteFault(string $faultId): bool
    {
        try {
            $resp = Http::baseUrl($this->baseUrl)->timeout(5)->delete('/faults/'.rawurlencode($faultId));

            return $resp->successful() || $resp->status() === 404;
        } catch (Throwable $e) {
            return false;
        }
    }
}
