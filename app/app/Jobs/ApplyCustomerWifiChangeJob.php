<?php

namespace App\Jobs;

use App\Enums\CpeActionStatus;
use App\Enums\WhatsappEventType;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Services\Company\CompanyProfileService;
use App\Services\Network\CpeActionService;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Support\Whatsapp\Greeting;
use App\Support\WhatsappPhone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * v0.29.3 — terapkan ganti SSID/password WiFi yang diminta pelanggan via bot WA
 * (async: ada baca-balik ±90 dtk, tidak boleh memblok webhook). Memakai
 * CpeActionService::changeWifi (tolak offline di depan, net-nol, PreSharedKey,
 * lewati TOKEN WIFI, baca-balik). Hasil dikirim balik ke pelanggan sebagai
 * bot_wifi_success / bot_wifi_failed.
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

    public function handle(CpeActionService $cpe, WhatsappGatewayService $gateway, CompanyProfileService $companyService): void
    {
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
        $perusahaan = $company['brand_name'] !== '' ? $company['brand_name'] : ($company['legal_name'] !== '' ? $company['legal_name'] : '');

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

        $gateway->buildAndQueueForRecipient(
            WhatsappEventType::BotWifiFailed,
            $this->tenantId,
            WhatsappPhone::normalize($this->phone),
            $baseVars,
            $customer,
            $this->resellerId,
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
