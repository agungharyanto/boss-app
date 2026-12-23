<?php

namespace App\Services\Network;

use App\Enums\CpeActionStatus;
use App\Enums\CpeActionType;
use App\Models\CpeActionLog;
use App\Models\CpeDevice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Remote CPE actions (reboot, WiFi credential change) — v0.7.4. Deliberately
 * built to be correct in "not instant" mode first, per Agung's explicit
 * planning decision: v0.7.3 (Connection Request routing, the mechanism that
 * would make an action apply to the device right away) is implemented but
 * its end-to-end success has NOT been confirmed against real hardware yet
 * (see CLAUDE.md "GenieACS Connection Request Routing (v0.7.3)"). So every
 * method here:
 *   1. Writes a CpeActionLog row FIRST (status `queued`) — the audit trail
 *      exists even if everything after this fails.
 *   2. Still PASSES `connection_request=true` through to GenieACS (via
 *      GenieAcsClientService::sendTask()'s default) — harmless if it fails,
 *      free instant delivery if v0.7.3 turns out to already work for a given
 *      device.
 *   3. Never treats the connection_request's own success/failure as
 *      pass/fail for the ACTION itself — status only ever reflects whether
 *      the task was successfully ENQUEUED on genieacs-nbi (`delivered`) or
 *      not (`failed`). A `delivered` row is NOT proof the device executed
 *      anything — callers (API responses, Livewire UI) must say so honestly
 *      ("perintah terkirim, diterapkan saat device connect berikutnya"),
 *      never "berhasil" / "done".
 */
class CpeActionService
{
    public function __construct(
        private readonly GenieAcsClientService $genieAcsClient,
    ) {}

    public function reboot(CpeDevice $device, User $actor): CpeActionLog
    {
        $log = $this->createLog($device, $actor, CpeActionType::Reboot, null);

        $this->attemptDelivery($log, $device, fn () => ['name' => 'reboot']);

        return $log->fresh();
    }

    /**
     * $ssid/$password are each independently optional — at least one must
     * be given (enforced here as a defensive guard; the primary validation
     * lives in App\Http\Requests\Network\SetCpeWifiCredentialsRequest, this
     * is for any other caller). When both are given, one CpeActionLog row is
     * still written (this method's own return type is a single
     * CpeActionLog, not a collection) with action_type leaning toward
     * SetSsid — the coarse label picks SSID when both changed together
     * since it's the more customer-visible identity change, but `parameters`
     * always records exactly which field(s) actually changed, so the audit
     * trail itself is never lossy even when the label is a simplification.
     * Both fields are sent as ONE GenieACS setParameterValues task (not two
     * separate tasks) — applies atomically on the device's next Inform
     * rather than risking the two fields landing across two different
     * Inform cycles.
     *
     * $actor is nullable (v0.7.5) — App\Services\Network\CpeBindingService's
     * auto-provisioning hook (binding/reconciliation) has no human actor at
     * all, confirmed with Agung: nullable + "Sistem (auto-provisioning)" in
     * the UI is more honest than a fake system user. $triggeredBy is a free
     * label recorded in `parameters['triggered_by']` for exactly that case
     * (`auto_provisioning_binding`/`auto_provisioning_reconciliation`) —
     * null for a real UI/API-triggered call, where the actor itself already
     * answers "who did this".
     *
     * $ssidIndex (2026-08-17, per-SSID "Ganti WiFi" on the CPE detail page)
     * — which WLANConfiguration instance this targets, defaults to 1 (the
     * primary SSID, matching every existing caller's prior hardcoded
     * behavior: the API v1 endpoint and CpeBindingService's auto-provisioning
     * hook both only ever meant "the main SSID", never asked about others).
     * Builds the TR-069 path directly (InternetGatewayDevice.LANDevice.1.
     * WLANConfiguration.{ssidIndex}.SSID/KeyPassphrase) instead of going
     * through the `cpe_parameter_maps` catalog the way rx_power_dbm/
     * tx_power_dbm still do — same reasoning already established for MAC/
     * PPPoE resolution (see CpeParameterResolverService): this is a fixed,
     * standard TR-069 object confirmed identical across every vendor OUI in
     * this fleet during the multi-WAN/multi-SSID discovery work, not a
     * vendor-specific quantity needing a per-OUI catalog row. The one
     * pre-existing catalog row for this (F86CE1/F663NV3a, hardcoded to
     * WLANConfiguration.1) is now unused dead data, not a fallback — this
     * method no longer consults `cpe_parameter_maps` at all.
     */
    public function setWifiCredentials(CpeDevice $device, ?string $ssid, ?string $password, ?User $actor, int $ssidIndex = 1, ?string $triggeredBy = null): CpeActionLog
    {
        if ($ssid === null && $password === null) {
            throw new InvalidArgumentException('Minimal salah satu dari ssid/password harus diisi.');
        }

        if ($ssidIndex < 1) {
            throw new InvalidArgumentException('ssidIndex harus >= 1.');
        }

        $parameters = ['ssid_index' => $ssidIndex];

        if ($ssid !== null) {
            $parameters['new_ssid'] = $ssid;
        }

        if ($password !== null) {
            // Never the plaintext password — this is an audit fingerprint
            // ("did this change to the same value as an earlier entry?"),
            // not a retrievable credential. Deliberately unsalted (a salt
            // would defeat that exact comparison use case) — the real
            // credential lives only on the device/GenieACS, never in this
            // table, so this isn't standing in for a login-credential hash.
            $parameters['password_changed'] = true;
            $parameters['new_password_fingerprint'] = hash('sha256', $password);
        }

        if ($triggeredBy !== null) {
            $parameters['triggered_by'] = $triggeredBy;
        }

        $actionType = $ssid !== null ? CpeActionType::SetSsid : CpeActionType::SetPassword;
        $log = $this->createLog($device, $actor, $actionType, $parameters);

        $this->attemptDelivery($log, $device, function () use ($ssid, $password, $ssidIndex) {
            $parameterValues = [];

            if ($ssid !== null) {
                $parameterValues[] = [$this->wlanConfigurationPath($ssidIndex, 'SSID'), $ssid, 'xsd:string'];
            }

            if ($password !== null) {
                $parameterValues[] = [$this->wlanConfigurationPath($ssidIndex, 'KeyPassphrase'), $password, 'xsd:string'];
            }

            return ['name' => 'setParameterValues', 'parameterValues' => $parameterValues];
        });

        return $log->fresh();
    }

    /**
     * Enable/disable a single SSID (2026-08-17) — same fixed-path reasoning
     * as setWifiCredentials() above, pushing a single boolean leaf. Never
     * throws for an "already in that state" call — GenieACS/the device
     * itself is the source of truth for the CURRENT value, this method
     * always just sends the requested one; UI-level confirmation (this is
     * the actual guard against an accidental disable) lives entirely in
     * the caller, not here.
     */
    public function setSsidEnabled(CpeDevice $device, int $ssidIndex, bool $enabled, ?User $actor): CpeActionLog
    {
        if ($ssidIndex < 1) {
            throw new InvalidArgumentException('ssidIndex harus >= 1.');
        }

        $log = $this->createLog($device, $actor, CpeActionType::SetSsidEnabled, [
            'ssid_index' => $ssidIndex,
            'enabled' => $enabled,
        ]);

        $this->attemptDelivery($log, $device, fn () => [
            'name' => 'setParameterValues',
            'parameterValues' => [[$this->wlanConfigurationPath($ssidIndex, 'Enable'), $enabled, 'xsd:boolean']],
        ]);

        return $log->fresh();
    }

    private function wlanConfigurationPath(int $ssidIndex, string $leaf): string
    {
        return sprintf('InternetGatewayDevice.LANDevice.1.WLANConfiguration.%d.%s', $ssidIndex, $leaf);
    }

    /**
     * v0.29.3 — penanda SSID hotspot voucher (GM219 dkk sering punya "TOKEN
     * WIFI" di instance 4, kadang 1/5). Instance yang SSID-nya mengandung ini
     * (case-insensitive) TIDAK PERNAH disentuh perubahan WiFi mandiri/admin.
     */
    private const TOKEN_WIFI_MARKER = 'TOKEN WIFI';

    public const READ_BACK_WAIT_SECONDS = 90;

    /**
     * v0.29.3 — ganti SSID/password WiFi versi LENGKAP, dipakai bersama oleh
     * aksi admin (/cpe-devices + API) dan alur bot WhatsApp pelanggan. Berbeda
     * dari setWifiCredentials() lama (BC, dipertahankan untuk CpeBindingService
     * auto-provisioning + test lama) dalam hal:
     *   - Tolak modem OFFLINE di depan (probe connection request net-nol pola
     *     v0.29.1) → TIDAK mengantre task apa pun ke modem mati.
     *   - Dukung beberapa instance sekaligus ($ssidIndexes, mis. [1] 2.4GHz,
     *     [5] 5GHz, [1,5] keduanya) dalam SATU task atomik.
     *   - Password ditulis ke KeyPassphrase + PreSharedKey.1.KeyPassphrase
     *     (hanya bila leaf itu ADA & _writable di tree perangkat).
     *   - Instance yang SSID-nya mengandung "TOKEN WIFI" DILEWATI; instance
     *     yang tak ada di tree juga dilewati.
     *   - Net-nol: task yang CR-nya TIDAK 200 (tak terjangkau saat menerapkan)
     *     langsung dihapus (deleteTask), status Failed.
     *   - Baca-balik opsional: verifikasi nilai SSID baru benar-benar terbaca
     *     dari perangkat dalam ±$readBackWaitSeconds detik (bot: true/90dtk;
     *     admin: opsional). Password tak bisa dibaca-balik (banyak firmware
     *     mengembalikan string kosong) → sukses berbasis CR 200.
     *
     * `performed_by` null untuk aktor bot (pelanggan via WA); atribusi
     * pelanggan ada di parameters: channel/customer_phone/triggered_by.
     *
     * @param  list<int>  $ssidIndexes
     */
    public function changeWifi(
        CpeDevice $device,
        array $ssidIndexes,
        ?string $ssid,
        ?string $password,
        ?User $actor,
        string $channel = 'admin',
        ?string $triggeredBy = null,
        ?string $customerPhone = null,
        bool $rejectOffline = true,
        bool $readBack = false,
        int $readBackWaitSeconds = self::READ_BACK_WAIT_SECONDS,
    ): CpeActionLog {
        if ($ssid === null && $password === null) {
            throw new InvalidArgumentException('Minimal salah satu dari ssid/password harus diisi.');
        }

        $ssidIndexes = array_values(array_unique(array_map('intval', $ssidIndexes)));
        if ($ssidIndexes === []) {
            throw new InvalidArgumentException('ssidIndexes tidak boleh kosong.');
        }
        foreach ($ssidIndexes as $i) {
            if ($i < 1) {
                throw new InvalidArgumentException('Setiap ssidIndex harus >= 1.');
            }
        }

        $parameters = ['ssid_indexes' => $ssidIndexes, 'channel' => $channel];
        if ($ssid !== null) {
            $parameters['new_ssid'] = $ssid;
        }
        if ($password !== null) {
            $parameters['password_changed'] = true;
            $parameters['new_password_fingerprint'] = hash('sha256', $password);
        }
        if ($triggeredBy !== null) {
            $parameters['triggered_by'] = $triggeredBy;
        }
        if ($customerPhone !== null) {
            $parameters['customer_phone'] = $customerPhone;
        }

        $actionType = $ssid !== null ? CpeActionType::SetSsid : CpeActionType::SetPassword;
        $log = $this->createLog($device, $actor, $actionType, $parameters);

        try {
            if ($device->genieacs_device_id === null) {
                throw new RuntimeException('Device belum pernah terhubung ke GenieACS (genieacs_device_id kosong).');
            }

            // Baca tree SEKALI — dipakai untuk gerbang keterjangkauan (kesegaran
            // _lastInform) DAN instance WLAN. Fleet CMDC/CT-COM ini Inform ~60s
            // tapi CR balas 202; gerbang lama (probe CR sinkron) keliru menolak
            // modem yang online. Jadi: modem yang Inform dalam ambang terakhir =
            // terjangkau, tanpa bergantung CR.
            $tree = $this->genieAcsClient->findDeviceById($device->genieacs_device_id) ?? [];

            if ($rejectOffline && ! $this->reachableFromTree($tree, $device)) {
                $this->failLog($log, 'Modem sedang offline / tidak merespons — perubahan tidak dikirim.', $parameters);

                return $log->fresh();
            }

            $wlan = $tree['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration'] ?? [];

            $parameterValues = [];
            $appliedIndexes = [];
            $skipped = [];

            foreach ($ssidIndexes as $idx) {
                $node = $wlan[(string) $idx] ?? null;
                $currentSsid = $node['SSID']['_value'] ?? null;

                if (is_string($currentSsid) && stripos($currentSsid, self::TOKEN_WIFI_MARKER) !== false) {
                    $skipped[(string) $idx] = 'token_wifi';

                    continue;
                }

                // Instance tak hadir sama sekali di tree → tak bisa ditarget
                // (mis. band 5 diminta padahal modem single-band).
                if ($node === null) {
                    $skipped[(string) $idx] = 'instance_absent';

                    continue;
                }

                if ($ssid !== null) {
                    $parameterValues[] = [$this->wlanConfigurationPath($idx, 'SSID'), $ssid, 'xsd:string'];
                }

                if ($password !== null) {
                    $parameterValues[] = [$this->wlanConfigurationPath($idx, 'KeyPassphrase'), $password, 'xsd:string'];

                    $pskNode = $node['PreSharedKey']['1']['KeyPassphrase'] ?? null;
                    if (is_array($pskNode) && ($pskNode['_writable'] ?? false) === true) {
                        $parameterValues[] = [$this->wlanConfigurationPath($idx, 'PreSharedKey.1.KeyPassphrase'), $password, 'xsd:string'];
                    }
                }

                $appliedIndexes[] = $idx;
            }

            $parameters['skipped'] = $skipped;
            $parameters['applied_indexes'] = $appliedIndexes;

            if ($parameterValues === []) {
                $this->failLog($log, 'Tidak ada instance WiFi yang bisa diubah (semua dilewati).', $parameters);

                return $log->fresh();
            }

            $result = $this->genieAcsClient->sendTask($device->genieacs_device_id, [
                'name' => 'setParameterValues',
                'parameterValues' => $parameterValues,
            ]);
            $taskId = $result['task_id'];
            $parameters['http_status'] = $result['http_status'];

            if (! is_string($taskId) || $taskId === '') {
                // Enqueue sendiri gagal menghasilkan task → tak ada yang menunggang
                // Inform. (Bukan sekadar CR 202 — itu normal untuk fleet ini.)
                $this->failLog($log, 'Gagal membuat task di GenieACS (tidak ada task_id).', $parameters);

                return $log->fresh();
            }

            // PENTING (akar insiden A): CR 202 TIDAK dianggap gagal dan task TIDAK
            // dihapus — modem fleet ini jarang menjawab CR tapi menerapkan task
            // pada Inform berkala berikutnya (≤ ±60 dtk, terbukti hardware). Task
            // 200 = diterapkan seketika; 202 = menunggang Inform berikutnya.
            if (! $readBack) {
                // Jalur admin fire-and-forget: task ter-enqueue → "terkirim/antre"
                // (jujur — belum tentu dieksekusi; UI menyebut demikian).
                $log->update([
                    'genieacs_task_id' => $taskId,
                    'status' => CpeActionStatus::Delivered,
                    'parameters' => $parameters,
                    'completed_at' => now(),
                ]);

                return $log->fresh();
            }

            // Baca-balik: SSID lewat nilai (otoritatif); password lewat
            // task-konsumsi (nilai password tak bisa dibaca-balik dari firmware).
            if ($ssid !== null) {
                [$verified, $verifyNote] = $this->verifySsidReadBack($device, $appliedIndexes, $ssid, $readBackWaitSeconds);
            } else {
                [$verified, $verifyNote] = $this->confirmTaskConsumed($device->genieacs_device_id, $taskId, $readBackWaitSeconds);
            }

            $parameters['verify_note'] = $verifyNote;

            $log->update([
                'genieacs_task_id' => $taskId,
                'status' => $verified ? CpeActionStatus::Delivered : CpeActionStatus::Failed,
                'failed_reason' => $verified ? null : ('Perubahan belum terkonfirmasi: '.$verifyNote),
                'parameters' => $parameters,
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $this->failLog($log, substr($e->getMessage(), 0, 500), $parameters);
        }

        return $log->fresh();
    }

    /**
     * Uji keterjangkauan modem lewat connection request net-nol (pola v0.29.1):
     * NBI balas HTTP 200 bila modem Inform dalam window CR internal (±2 dtk).
     * Task probe non-200 dihapus sendiri oleh connectionRequestProbe (net-nol).
     * Tidak membawa last_inform → selalu benar-benar memprobe (bukan skip).
     */
    public function probeReachable(CpeDevice $device): bool
    {
        if ($device->genieacs_device_id === null) {
            return false;
        }

        $root = $device->tr069_root?->value ?? 'InternetGatewayDevice';
        $out = $this->genieAcsClient->connectionRequestProbe([
            ['device_id' => $device->genieacs_device_id, 'root' => $root],
        ]);

        return ($out[$device->genieacs_device_id]['up'] ?? false) === true;
    }

    /**
     * v0.29.3 (perbaikan A) — keterjangkauan modem untuk perubahan/aksi: nilai
     * dari kesegaran `_lastInform` (jalur utama), bukan connection request.
     * Fleet CMDC/CT-COM Inform berkala ~60 dtk tapi CR-nya balas 202 — modem
     * yang baru Inform dalam ambang terakhir ADALAH online walau CR tak jawab.
     * Membaca tree-nya sendiri; dipakai WhatsappBotService (menu 4) dan caller
     * lain yang belum punya tree di tangan.
     */
    public function isReachable(CpeDevice $device): bool
    {
        if ($device->genieacs_device_id === null) {
            return false;
        }

        $tree = $this->genieAcsClient->findDeviceById($device->genieacs_device_id) ?? [];

        return $this->reachableFromTree($tree, $device);
    }

    /**
     * @param  array<string, mixed>  $tree
     */
    private function reachableFromTree(array $tree, CpeDevice $device): bool
    {
        // 1) Inform berkala segar = online (utama; CR tak andal di fleet ini).
        if ($this->lastInformFresh($tree)) {
            return true;
        }

        // 2) Fallback: CR probe. Kalau kebetulan 200, modem memang online
        //    (mis. device yang CR-nya memang berfungsi / tree lastInform telat).
        return $this->probeReachable($device);
    }

    /**
     * @param  array<string, mixed>  $tree
     */
    private function lastInformFresh(array $tree): bool
    {
        $raw = $tree['_lastInform'] ?? null;
        if (! is_string($raw) || $raw === '') {
            return false;
        }

        try {
            $ts = CarbonImmutable::parse($raw);
        } catch (Throwable) {
            return false;
        }

        $minutes = max(1, (int) config('services.genieacs.wifi_change_online_minutes', 15));

        return $ts->gt(now()->subMinutes($minutes));
    }

    /**
     * Konfirmasi perubahan (khusus password — nilainya tak bisa dibaca-balik
     * dari banyak firmware) via KONSUMSI task: GenieACS menghapus task begitu
     * perangkat mengeksekusinya pada Inform. Task hilang = diterapkan.
     *
     * @return array{0: bool, 1: ?string}
     */
    private function confirmTaskConsumed(string $deviceId, string $taskId, int $waitSeconds): array
    {
        if (! $this->taskPending($deviceId, $taskId)) {
            return [true, 'Perubahan diterapkan (task dieksekusi perangkat).'];
        }

        Sleep::for($waitSeconds)->seconds();

        if (! $this->taskPending($deviceId, $taskId)) {
            return [true, 'Perubahan diterapkan (task dieksekusi setelah menunggu).'];
        }

        return [false, "perangkat belum menerapkan dalam {$waitSeconds} detik (task masih menunggu)"];
    }

    private function taskPending(string $deviceId, string $taskId): bool
    {
        try {
            return $this->genieAcsClient->getTasks(['_id' => $taskId], ['_id'], 1) !== [];
        } catch (Throwable) {
            // Gagal cek → anggap belum terkonfirmasi (jujur), bukan sukses palsu.
            return true;
        }
    }

    /**
     * @return array<string, mixed> WLANConfiguration subtree (keyed by instance string)
     */
    private function readWlanTree(string $genieAcsDeviceId): array
    {
        $tree = $this->genieAcsClient->findDeviceById($genieAcsDeviceId);

        return $tree['InternetGatewayDevice']['LANDevice']['1']['WLANConfiguration'] ?? [];
    }

    /**
     * @param  list<int>  $indexes
     * @return array{0: bool, 1: ?string}
     */
    private function verifySsidReadBack(CpeDevice $device, array $indexes, string $expectedSsid, int $waitSeconds): array
    {
        $deviceId = (string) $device->genieacs_device_id;

        // 1) Baca cepat — GenieACS umumnya sudah menulis nilai pasca-set 200.
        if ($this->ssidMatches($deviceId, $indexes, $expectedSsid)) {
            return [true, 'SSID terbaca sesuai nilai baru.'];
        }

        // 2) Paksa baca-balik: getParameterValues(SSID paths) + CR, lalu cek ulang.
        $names = array_map(fn ($i) => $this->wlanConfigurationPath($i, 'SSID'), $indexes);
        $r = $this->genieAcsClient->sendTask($deviceId, ['name' => 'getParameterValues', 'parameterNames' => $names]);

        if (($r['http_status'] ?? null) === 200) {
            return $this->ssidMatches($deviceId, $indexes, $expectedSsid)
                ? [true, 'SSID terbaca sesuai nilai baru (baca-balik).']
                : [false, 'nilai terbaca tidak sesuai setelah baca-balik'];
        }

        // 3) Tak terjawab segera — beri waktu hingga $waitSeconds (task menunggu
        // Inform berikutnya), lalu cek sekali lagi. Jika tetap gagal, net-nol.
        Sleep::for($waitSeconds)->seconds();
        if ($this->ssidMatches($deviceId, $indexes, $expectedSsid)) {
            return [true, 'SSID terbaca sesuai nilai baru (setelah menunggu).'];
        }

        $taskId = $r['task_id'] ?? null;
        if (is_string($taskId) && $taskId !== '') {
            $this->genieAcsClient->deleteTask($taskId);
        }

        return [false, "tidak terkonfirmasi dalam {$waitSeconds} detik"];
    }

    /**
     * @param  list<int>  $indexes
     */
    private function ssidMatches(string $deviceId, array $indexes, string $expectedSsid): bool
    {
        $wlan = $this->readWlanTree($deviceId);
        foreach ($indexes as $idx) {
            if (($wlan[(string) $idx]['SSID']['_value'] ?? null) !== $expectedSsid) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function failLog(CpeActionLog $log, string $reason, array $parameters, ?string $taskId = null): void
    {
        $log->update([
            'status' => CpeActionStatus::Failed,
            'failed_reason' => $reason,
            'parameters' => $parameters,
            'genieacs_task_id' => $taskId,
            'completed_at' => now(),
        ]);
    }

    /**
     * "Sync Sekarang" (2026-08-19) — an on-demand nudge to re-discover this
     * device's own WAN/LAN parameter subtree right now, instead of waiting
     * for its own periodic Inform to naturally re-sync (the same
     * `refreshObject` mechanism used manually, over and over, throughout
     * this whole GenieACS investigation — this button is that same manual
     * tinker step turned into a real UI feature). Two SEPARATE tasks
     * (WANDevice covers RX/TX/MAC/PPPoE; LANDevice covers WiFi/SSID/
     * connected hosts) rather than one root-level refresh — a full root
     * refreshObject risks GenieACS's own `too_many_commits` fault on a
     * device with a large tree (seen for real during the RX Power discovery
     * work), and neither WAN nor LAN alone covers everything this page
     * shows.
     *
     * Deliberately NOT built on attemptDelivery() — that helper assumes
     * exactly one task per log entry (one genieacs_task_id column). Success
     * here means "at least one of the two enqueued", matching this
     * feature's own framing as a best-effort nudge, not an atomic
     * operation — a partial sync (e.g. WAN refreshed but LAN's own enqueue
     * hit a transient GenieACS error) is still more useful than nothing.
     */
    public function syncNow(CpeDevice $device, ?User $actor): CpeActionLog
    {
        $log = $this->createLog($device, $actor, CpeActionType::SyncNow, null);

        if ($device->genieacs_device_id === null) {
            $log->update([
                'status' => CpeActionStatus::Failed,
                'failed_reason' => 'Device belum pernah terhubung ke GenieACS (genieacs_device_id kosong) — tidak bisa mengirim task.',
                'completed_at' => now(),
            ]);

            return $log->fresh();
        }

        $targets = [
            'wan' => 'InternetGatewayDevice.WANDevice',
            'lan' => 'InternetGatewayDevice.LANDevice',
        ];
        $taskIds = [];
        $errors = [];

        foreach ($targets as $label => $objectName) {
            try {
                $result = $this->genieAcsClient->sendTask($device->genieacs_device_id, [
                    'name' => 'refreshObject',
                    'objectName' => $objectName,
                ]);
                $taskIds[$label] = $result['task_id'];
            } catch (Throwable $e) {
                $errors[$label] = substr($e->getMessage(), 0, 200);
            }
        }

        if ($taskIds === []) {
            $log->update([
                'status' => CpeActionStatus::Failed,
                'failed_reason' => 'Semua refreshObject task gagal dikirim: '.json_encode($errors),
                'parameters' => ['errors' => $errors],
                'completed_at' => now(),
            ]);
        } else {
            $log->update([
                'status' => CpeActionStatus::Delivered,
                'genieacs_task_id' => implode(',', $taskIds),
                'parameters' => array_filter(['task_ids' => $taskIds, 'errors' => $errors !== [] ? $errors : null]),
                'completed_at' => now(),
            ]);
        }

        return $log->fresh();
    }

    private function createLog(CpeDevice $device, ?User $actor, CpeActionType $actionType, ?array $parameters): CpeActionLog
    {
        return CpeActionLog::create([
            'cpe_device_id' => $device->id,
            'tenant_id' => $device->tenant_id,
            'reseller_id' => $device->reseller_id,
            'performed_by' => $actor?->id,
            'action_type' => $actionType,
            'parameters' => $parameters,
            'status' => CpeActionStatus::Queued,
        ]);
    }

    /**
     * $buildPayload is evaluated INSIDE the try block on purpose — for
     * setWifiCredentials() this is where parameter-map resolution happens,
     * and a missing mapping must land as a `failed` log entry (with a clear
     * reason) exactly like a GenieACS enqueue failure, not an uncaught
     * exception that skips writing anything.
     */
    private function attemptDelivery(CpeActionLog $log, CpeDevice $device, Closure $buildPayload): void
    {
        try {
            if ($device->genieacs_device_id === null) {
                throw new RuntimeException('Device belum pernah terhubung ke GenieACS (genieacs_device_id kosong) — tidak bisa mengirim task.');
            }

            $taskPayload = $buildPayload();

            $result = $this->genieAcsClient->sendTask($device->genieacs_device_id, $taskPayload);

            $log->update([
                'genieacs_task_id' => $result['task_id'],
                'status' => CpeActionStatus::Delivered,
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $log->update([
                'status' => CpeActionStatus::Failed,
                'failed_reason' => substr($e->getMessage(), 0, 500),
                'completed_at' => now(),
            ]);
        }
    }
}
