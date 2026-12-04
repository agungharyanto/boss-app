<?php

namespace App\Services\Network\Outage;

use App\Enums\Tr069Root;
use App\Models\CpeDevice;
use App\Services\Network\GenieAcsClientService;
use App\Services\Network\Provisioning\Cpe\CtcomCpeAdapter;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.2 Outage Engine — jalur BACA/TULIS WAN PPPoE internet modem untuk
 * self-check. Dipisah dari OutageSelfCheckService supaya (a) bisa di-fake di
 * test (nol jaringan), (b) semua interaksi perangkat terpusat di satu tempat.
 *
 * ATURAN: setiap connection request pakai pola getParameterValues +
 * deleteTask pada 202 (net-nol task GenieACS). Verifikasi (readWanPppoe)
 * BACA-SAJA. Penulisan (repushCredentials/recreateWanCtcom) HANYA dipanggil
 * OutageSelfCheckService dalam mode OTOMATIS dengan semua guard lolos —
 * TIDAK PERNAH dalam mode simulasi.
 */
class OutageWanWriter
{
    public function __construct(
        private readonly GenieAcsClientService $genieAcs,
        private readonly CtcomCpeAdapter $ctcom,
    ) {}

    /**
     * Baca status WAN PPPoE internet modem via connection request (refresh +
     * re-read tree). `verified`=true HANYA bila CR 200 (nilai fresh); 202/gagal
     * → task dihapus (net-nol), verified=false.
     *
     * @return array{verified: bool, http: ?int, wan_present: bool, path: ?string, instance: ?int, connected: bool, has_ip: bool, enable: ?bool, username: ?string, status: ?string, external_ip: ?string, last_error: ?string, uptime: ?int}
     */
    public function readWanPppoe(CpeDevice $cpe, int $crTimeout, ?string $radcheckUsername = null): array
    {
        $id = (string) $cpe->genieacs_device_id;
        $root = ($cpe->tr069_root instanceof Tr069Root ? $cpe->tr069_root : Tr069Root::InternetGatewayDevice)->value;

        $stored = $this->genieAcs->findDeviceById($id);
        $loc = $this->locate($stored ?? [], $root, $radcheckUsername);

        $names = $loc['path'] !== null
            ? [
                $loc['path'].'.ConnectionStatus',
                $loc['path'].'.ExternalIPAddress',
                $loc['path'].'.Enable',
                $loc['path'].'.Username',
                $loc['path'].'.LastConnectionError',
                $loc['path'].'.Uptime',
            ]
            : [$root.'.DeviceInfo.SerialNumber'];

        $verified = false;
        $http = null;
        try {
            $res = $this->genieAcs->sendTask($id, [
                'name' => 'getParameterValues',
                'parameterNames' => $names,
            ], connectionRequest: true);
            $http = $res['http_status'] ?? null;
            if ($http === 200) {
                $fresh = $this->genieAcs->findDeviceById($id);
                $loc = $this->locate($fresh ?? [], $root, $radcheckUsername);
                $verified = true;
            } elseif (! empty($res['task_id'])) {
                // 202 / antre → net-nol: hapus task.
                $this->genieAcs->deleteTask((string) $res['task_id']);
            }
        } catch (\Throwable $e) {
            Log::warning('OutageWanWriter::readWanPppoe gagal dev='.$id.': '.$e->getMessage());
        }

        return $loc + ['verified' => $verified, 'http' => $http];
    }

    /**
     * Tempel ulang kredensial PPPoE (Username + Password + Enable=true) pada
     * instance WAN internet yang sama. Task tunggal ber-connection_request,
     * net-nol pada 202. Per-serial tunggal (sendTask = satu device) — BUKAN
     * preset fleet.
     *
     * @return array{task_id: ?string, http: ?int}
     */
    public function repushCredentials(CpeDevice $cpe, string $path, string $username, string $password): array
    {
        $id = (string) $cpe->genieacs_device_id;
        $res = $this->genieAcs->sendTask($id, [
            'name' => 'setParameterValues',
            'parameterValues' => [
                [$path.'.Username', $username, 'xsd:string'],
                [$path.'.Password', $password, 'xsd:string'],
                [$path.'.Enable', true, 'xsd:boolean'],
            ],
        ], connectionRequest: true);

        $http = $res['http_status'] ?? null;
        if ($http !== 200 && ! empty($res['task_id'])) {
            $this->genieAcs->deleteTask((string) $res['task_id']);
        }

        return ['task_id' => $res['task_id'] ?? null, 'http' => $http];
    }

    /**
     * Buat ulang WAN PPPoE internet lewat adapter CT-COM (jalur ZTP terverifikasi,
     * guard CtcomActivationService: radcheck wajib, SN authorized, WAN ditemukan).
     * HANYA untuk device CT-COM. Melempar/menghasilkan error → pemanggil → manual.
     *
     * @return array<string, mixed>
     */
    public function recreateWanCtcom(CpeDevice $cpe, ?int $requestedBy = null): array
    {
        return $this->ctcom->pushWanInternet($cpe, [
            'requested_by' => $requestedBy,
            // profile_wan_internet null → CtcomActivationService menurunkan
            // kredensial dari radcheck (RadiusCredentialService), bukan profil.
            'profile_wan_internet' => null,
        ]);
    }

    /**
     * Lokasikan instance WAN PPPoE INTERNET (Username non-kosong), abaikan
     * WANIPConnection TR-069 (ServiceList=TR069) dan WANPPPConnection bridge
     * (Username kosong). Prioritas: username cocok radcheck → Enabled → pertama.
     *
     * @param  array<string, mixed>  $device
     * @return array{wan_present: bool, path: ?string, instance: ?int, connected: bool, has_ip: bool, enable: ?bool, username: ?string, status: ?string, external_ip: ?string, last_error: ?string, uptime: ?int}
     */
    private function locate(array $device, string $root, ?string $radcheckUsername): array
    {
        $candidates = [];
        $wd = $device[$root]['WANDevice'] ?? [];
        if (is_array($wd)) {
            foreach ($wd as $wdKey => $wdv) {
                if (! is_array($wdv) || ! ctype_digit((string) $wdKey)) {
                    continue;
                }
                foreach (($wdv['WANConnectionDevice'] ?? []) as $wcdKey => $wcdv) {
                    if (! is_array($wcdv) || ! ctype_digit((string) $wcdKey)) {
                        continue;
                    }
                    foreach (($wcdv['WANPPPConnection'] ?? []) as $inst => $iv) {
                        if (! is_array($iv) || ! ctype_digit((string) $inst)) {
                            continue;
                        }
                        $user = $iv['Username']['_value'] ?? null;
                        if (! is_string($user) || $user === '') {
                            continue; // bridge / kosong → bukan WAN internet
                        }
                        $path = "{$root}.WANDevice.{$wdKey}.WANConnectionDevice.{$wcdKey}.WANPPPConnection.{$inst}";
                        $candidates[] = [
                            'path' => $path,
                            'instance' => (int) $inst,
                            'username' => $user,
                            'status' => $iv['ConnectionStatus']['_value'] ?? null,
                            'enable' => array_key_exists('Enable', $iv) ? (bool) ($iv['Enable']['_value'] ?? false) : null,
                            'external_ip' => $iv['ExternalIPAddress']['_value'] ?? null,
                            'last_error' => $iv['LastConnectionError']['_value'] ?? null,
                            'uptime' => isset($iv['Uptime']['_value']) ? (int) $iv['Uptime']['_value'] : null,
                        ];
                    }
                }
            }
        }

        if ($candidates === []) {
            return [
                'wan_present' => false, 'path' => null, 'instance' => null,
                'connected' => false, 'has_ip' => false, 'enable' => null,
                'username' => null, 'status' => null, 'external_ip' => null,
                'last_error' => null, 'uptime' => null,
            ];
        }

        // Pilih: username cocok radcheck → Enabled → pertama.
        $chosen = null;
        if ($radcheckUsername !== null) {
            foreach ($candidates as $c) {
                if (strcasecmp((string) $c['username'], $radcheckUsername) === 0) {
                    $chosen = $c;
                    break;
                }
            }
        }
        if ($chosen === null) {
            foreach ($candidates as $c) {
                if ($c['enable'] === true) {
                    $chosen = $c;
                    break;
                }
            }
        }
        $chosen ??= $candidates[0];

        $ip = $chosen['external_ip'];
        $hasIp = is_string($ip) && $ip !== '' && $ip !== '0.0.0.0';

        return [
            'wan_present' => true,
            'path' => $chosen['path'],
            'instance' => $chosen['instance'],
            'connected' => ($chosen['status'] ?? null) === 'Connected',
            'has_ip' => $hasIp,
            'enable' => $chosen['enable'],
            'username' => $chosen['username'],
            'status' => $chosen['status'],
            'external_ip' => $chosen['external_ip'],
            'last_error' => $chosen['last_error'],
            'uptime' => $chosen['uptime'],
        ];
    }
}
