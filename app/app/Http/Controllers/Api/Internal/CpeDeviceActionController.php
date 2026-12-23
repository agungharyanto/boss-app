<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Http\Requests\PushWanConfigCpeDeviceRequest;
use App\Http\Requests\RebootCpeDeviceRequest;
use App\Http\Requests\ReplaceCpeModemRequest;
use App\Http\Requests\SetCpeSsidEnabledRequest;
use App\Http\Requests\SetCpeWifiCredentialsRequest;
use App\Http\Requests\SyncCpeDeviceNowRequest;
use App\Http\Resources\CpeActionLogResource;
use App\Models\CpeDevice;
use App\Services\Network\CpeActionService;
use App\Services\Network\CpeBindingService;
use App\Services\Network\CpeModemTypeAssignmentService;
use App\Services\Network\WanConfigPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Session-authenticated (routes/web.php) counterpart to
 * App\Http\Controllers\Api\V1\CpeDeviceController's reboot()/setWifi() —
 * the /cpe-devices DataTables child row (v0.7.6-follow-up) calls these
 * instead of the v1 endpoints because v1 sits behind `auth:sanctum`, which
 * only accepts a real API token or a properly configured Sanctum SPA
 * "stateful" session (neither of which exists in this project — confirmed
 * empirically, a plain session-cookie request to /api/v1/... redirects to
 * /login instead of authenticating). Reuses the exact same Form Requests
 * (RebootCpeDeviceRequest, SetCpeWifiCredentialsRequest — both already
 * gate on `$this->route('cpe_device')`, which works identically here since
 * this controller's routes also bind the parameter as {cpe_device}) and
 * the exact same CpeActionService/CpeBindingService methods — no business
 * logic is duplicated, only the auth boundary differs.
 */
class CpeDeviceActionController extends Controller
{
    use ApiResponds;

    public function reboot(RebootCpeDeviceRequest $request, CpeDevice $cpeDevice, CpeActionService $service): JsonResponse
    {
        $log = $service->reboot($cpeDevice, $request->user());

        return $this->success(
            new CpeActionLogResource($log),
            $log->status->value === 'delivered'
                ? 'Perintah reboot terkirim — akan diterapkan saat perangkat terhubung berikutnya (atau langsung kalau Connection Request kebetulan berhasil). Ini BUKAN konfirmasi perangkat sudah menjalankannya.'
                : 'Perintah reboot GAGAL dikirim: '.$log->failed_reason
        );
    }

    public function wifi(SetCpeWifiCredentialsRequest $request, CpeDevice $cpeDevice, CpeActionService $service): JsonResponse
    {
        // v0.29.3 — changeWifi: tolak modem offline di depan (net-nol), dukung
        // pilihan band (instance 1 & 5), tulis PreSharedKey.1 bila ada, lewati
        // "TOKEN WIFI". `delivered` = CR 200 (task benar-benar dieksekusi modem),
        // bukan sekadar ter-antre.
        $log = $service->changeWifi(
            device: $cpeDevice,
            ssidIndexes: $request->ssidIndexes(),
            ssid: $request->validated('ssid'),
            password: $request->validated('password'),
            actor: $request->user(),
            channel: 'admin',
            rejectOffline: true,
            readBack: false,
        );

        return $this->success(
            new CpeActionLogResource($log),
            $log->status->value === 'delivered'
                ? 'Perintah ganti WiFi diterapkan ke perangkat (Connection Request berhasil). Instance yang dilewati (TOKEN WIFI / tidak ada) tercatat di detail.'
                : 'Perintah ganti WiFi GAGAL: '.$log->failed_reason
        );
    }

    /**
     * SSID Aktif/Nonaktif toggle (2026-08-17) — the "are you sure" gate for
     * disabling a currently-in-use SSID lives entirely client-side (see
     * cpe-devices/show.blade.php's cpeToggleSsid()), same posture as every
     * other destructive-ish confirm() in this module (reboot, remove).
     */
    public function ssidEnabled(SetCpeSsidEnabledRequest $request, CpeDevice $cpeDevice, CpeActionService $service): JsonResponse
    {
        $log = $service->setSsidEnabled(
            $cpeDevice,
            (int) $request->validated('ssid_index'),
            (bool) $request->validated('enabled'),
            $request->user(),
        );

        $verb = $request->validated('enabled') ? 'aktifkan' : 'nonaktifkan';

        return $this->success(
            new CpeActionLogResource($log),
            $log->status->value === 'delivered'
                ? "Perintah {$verb} SSID terkirim — akan diterapkan saat perangkat terhubung berikutnya (atau langsung kalau Connection Request kebetulan berhasil). Ini BUKAN konfirmasi perangkat sudah menjalankannya."
                : "Perintah {$verb} SSID GAGAL dikirim: ".$log->failed_reason
        );
    }

    /**
     * "Sync Sekarang" (2026-08-19) — see CpeActionService::syncNow()'s own
     * docblock. Success ("delivered") here only ever means "at least one
     * of the two refreshObject tasks enqueued" — same honest framing as
     * every other action in this controller, never claimed as proof the
     * device has actually re-synced anything yet.
     */
    public function syncNow(SyncCpeDeviceNowRequest $request, CpeDevice $cpeDevice, CpeActionService $service): JsonResponse
    {
        $log = $service->syncNow($cpeDevice, $request->user());

        return $this->success(
            new CpeActionLogResource($log),
            $log->status->value === 'delivered'
                ? 'Perintah sync terkirim — data terbaru akan masuk saat perangkat terhubung berikutnya (atau langsung kalau Connection Request kebetulan berhasil). Refresh halaman ini beberapa saat lagi untuk melihat hasilnya.'
                : 'Perintah sync GAGAL dikirim: '.$log->failed_reason
        );
    }

    /**
     * "Remove" — unbinds a wrongly-matched device from its customer, see
     * CpeBindingService::unbindWithRejection()'s own docblock for why this
     * also writes a cpe_binding_rejections row (never re-created by
     * App\Services\Network\LegacyDeviceMatcherService's scheduled run).
     */
    public function destroy(Request $request, CpeDevice $cpeDevice, CpeBindingService $service): JsonResponse
    {
        $this->authorize('manage', $cpeDevice);

        $service->unbindWithRejection($cpeDevice, $request->user()->id);

        return $this->success(null, 'Device berhasil di-unbind dari pelanggan. Pasangan ini tidak akan di-match otomatis lagi.');
    }

    /**
     * "Ganti Modem" — deliberate hardware swap, see
     * CpeBindingService::replaceModem()'s own docblock for why this does
     * NOT write a cpe_binding_rejections row (unlike destroy() above).
     */
    public function replaceModem(ReplaceCpeModemRequest $request, CpeDevice $cpeDevice, CpeBindingService $service): JsonResponse
    {
        $newDevice = $service->replaceModem($cpeDevice, $request->validated('serial_number'));

        return $this->success(
            ['id' => $newDevice->id],
            'Modem berhasil diganti. Kalau device baru belum pernah dikenal GenieACS, statusnya akan "Menunggu Koneksi Pertama" sampai dia inform pertama kali.'
        );
    }

    /**
     * v0.12.6 — "Push Konfig Sekarang", tombol manual di Detail Perangkat
     * CPE (reuse pola reboot()/syncNow() di atas). Sama service persis
     * yang dipanggil otomatis dari SubscriptionRenewalService::renew()
     * saat admin Ganti Paket — lihat WanConfigPushService's own docblock
     * untuk keterbatasan yang disengaja (hanya update WAN1 PPPoE
     * username/password, tidak VLAN/WAN2).
     */
    public function pushWanConfig(PushWanConfigCpeDeviceRequest $request, CpeDevice $cpeDevice, WanConfigPushService $service): JsonResponse
    {
        $log = $service->push($cpeDevice, $request->user());

        $message = match ($log->status->value) {
            'delivered' => 'Push Konfig terkirim — akan diterapkan saat perangkat terhubung berikutnya (atau langsung kalau Connection Request kebetulan berhasil). Ini BUKAN konfirmasi perangkat sudah menjalankannya.',
            'skipped' => 'Push Konfig dilewati: '.$log->failed_reason,
            default => 'Push Konfig GAGAL dikirim: '.$log->failed_reason,
        };

        return $this->success(new CpeActionLogResource($log), $message);
    }

    /**
     * v0.12.5 — override manual Tipe Modem di Detail Perangkat CPE
     * (dropdown + submit). `modem_type_id` null = hapus assignment.
     * SELALU menang atas apa pun yang ada sebelumnya (auto-suggest atau
     * manual lain) — lihat CpeModemTypeAssignmentService::assignManually()'s
     * own docblock.
     */
    public function assignModemType(Request $request, CpeDevice $cpeDevice, CpeModemTypeAssignmentService $service): JsonResponse
    {
        $this->authorize('manage', $cpeDevice);

        $validated = $request->validate([
            'modem_type_id' => ['nullable', 'integer'],
        ]);

        try {
            $service->assignManually($cpeDevice, $validated['modem_type_id'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'data' => null, 'meta' => []], 422);
        }

        return $this->success(null, 'Tipe Modem berhasil diperbarui.');
    }
}
