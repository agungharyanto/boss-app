<?php

namespace App\Jobs;

use App\Enums\CpeActionStatus;
use App\Enums\WhatsappEventType;
use App\Models\CpeDevice;
use App\Models\CpeWifiManualRequest;
use App\Models\Customer;
use App\Services\Company\CompanyProfileService;
use App\Services\Network\CpeActionService;
use App\Services\Whatsapp\WhatsappBotService;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappGroupRouter;
use App\Support\Whatsapp\Greeting;
use App\Support\WhatsappPhone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * v0.29.3 — terapkan ganti SSID/password WiFi yang diminta pelanggan via bot WA
 * (async: ada baca-balik ±90 dtk, tidak boleh memblok webhook). Memakai
 * CpeActionService::changeWifi (gerbang kesegaran Inform, task 202 menunggang
 * Inform berikutnya, PreSharedKey, lewati TOKEN WIFI, baca-balik).
 *
 * Hasil ke pelanggan: bot_wifi_success bila berhasil. Bila GAGAL (perbaikan
 * 2.5): pelanggan diberi tahu permintaannya diteruskan ke teknisi
 * (bot_wifi_failed), dan ringkasan dikirim ke GRUP teknisi (outage_group_alert)
 * + disimpan sebagai CpeWifiManualRequest (password baru TERENKRIPSI, tampil di
 * Detail CPE untuk izin cpe_devices.manage) agar dikerjakan manual.
 */
class ApplyCustomerWifiChangeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 150;

    public int $tries = 1;

    /**
     * @param  list<int>  $bands
     */
    public function __construct(
        public int $cpeDeviceId,
        public array $bands,
        public string $action,
        public string $value,
        public int $customerId,
        public string $phone,
        public int $tenantId,
        public ?int $resellerId,
    ) {}

    public function handle(
        CpeActionService $cpe,
        WhatsappGatewayService $gateway,
        CompanyProfileService $companyService,
        WhatsappGroupRouter $groupRouter,
    ): void {
        $device = CpeDevice::find($this->cpeDeviceId);
        $customer = Customer::withoutGlobalScopes()->find($this->customerId);

        if ($device === null || $customer === null) {
            return;
        }

        $ssid = $this->action === 'ssid' ? $this->value : null;
        $password = $this->action === 'password' ? $this->value : null;

        $log = $cpe->changeWifi(
            device: $device,
            ssidIndexes: $this->bands,
            ssid: $ssid,
            password: $password,
            actor: null,
            channel: 'customer_wa',
            triggeredBy: 'customer_wa',
            customerPhone: $this->phone,
            rejectOffline: true,
            readBack: true,
            readBackWaitSeconds: CpeActionService::READ_BACK_WAIT_SECONDS,
        );

        $company = $companyService->resolveFor($this->tenantId, $this->resellerId);
        $perusahaan = WhatsappBotService::companyDisplayName($company);

        $baseVars = [
            'salam' => Greeting::salam(),
            'nama' => $customer->name,
            'perusahaan' => $perusahaan,
        ];

        if ($log->status === CpeActionStatus::Delivered) {
            $gateway->buildAndQueueForRecipient(
                WhatsappEventType::BotWifiSuccess,
                $this->tenantId,
                WhatsappPhone::normalize($this->phone),
                array_merge($baseVars, ['hasil' => $this->successDetail()]),
                $customer,
                $this->resellerId,
            );

            return;
        }

        // GAGAL → teruskan ke teknisi (manual).
        $request = CpeWifiManualRequest::create([
            'tenant_id' => $this->tenantId,
            'cpe_device_id' => $device->id,
            'customer_id' => $customer->id,
            'phone' => $this->phone,
            'action' => $this->action,
            'bands' => $this->bands,
            'new_ssid' => $ssid,
            'new_secret' => $password, // cast 'encrypted'
            'fail_reason' => $log->failed_reason,
            'status' => CpeWifiManualRequest::STATUS_PENDING,
        ]);

        $this->sendGroupHandoff($gateway, $groupRouter, $device, $customer, $log->failed_reason);

        // Pelanggan: diteruskan ke teknisi.
        $gateway->buildAndQueueForRecipient(
            WhatsappEventType::BotWifiFailed,
            $this->tenantId,
            WhatsappPhone::normalize($this->phone),
            $baseVars,
            $customer,
            $this->resellerId,
        );
    }

    private function sendGroupHandoff(
        WhatsappGatewayService $gateway,
        WhatsappGroupRouter $groupRouter,
        CpeDevice $device,
        Customer $customer,
        ?string $reason,
    ): void {
        $group = $groupRouter->resolve($this->tenantId, 'outage_group_alert');

        if ($group === null) {
            Log::info('bot wifi handoff: tidak ada grup outage_group_alert terdaftar — ringkasan dilewati.', [
                'tenant_id' => $this->tenantId,
                'cpe_device_id' => $device->id,
            ]);

            return;
        }

        $nilaiBaru = $this->action === 'password'
            ? 'Password baru: lihat di BOSS (jangan ditulis di grup).'
            : 'Nama WiFi baru: "'.$this->value.'"';

        $gateway->buildAndQueueForGroup(
            WhatsappEventType::BotWifiManualHandoff,
            $this->tenantId,
            $group->jid,
            [
                'jenis' => $this->action === 'password' ? 'Ganti password WiFi' : 'Ganti nama WiFi',
                'band' => $this->bandLabel(),
                'nama' => $customer->name,
                'cid' => $customer->cid !== null && $customer->cid !== '' ? $customer->cid : ('#'.$customer->id),
                'sn' => $device->serial_number ?? '-',
                'mac' => $device->mgmt_mac ?? '-',
                'nilai_baru' => $nilaiBaru,
                'alasan' => $reason !== null && $reason !== '' ? $reason : 'tidak diketahui',
                'link' => rtrim((string) config('app.url'), '/').'/cpe-devices/'.$device->id,
            ],
            $group->session_key,
        );
    }

    private function successDetail(): string
    {
        $band = $this->bandLabel();

        if ($this->action === 'password') {
            return "Password WiFi berhasil diubah untuk {$band}.";
        }

        return "Nama WiFi berhasil diubah menjadi \"{$this->value}\" untuk {$band}.";
    }

    private function bandLabel(): string
    {
        $has24 = in_array(1, $this->bands, true);
        $has5 = in_array(5, $this->bands, true);

        return match (true) {
            $has24 && $has5 => 'WiFi 2.4 GHz & 5 GHz',
            $has5 => 'WiFi 5 GHz',
            default => 'WiFi 2.4 GHz',
        };
    }
}
