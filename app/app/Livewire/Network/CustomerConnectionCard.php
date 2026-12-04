<?php

namespace App\Livewire\Network;

use App\Enums\OdpPortStatus;
use App\Enums\SubscriptionStatus;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\OutageSelfcheckAction;
use App\Services\Network\CpeActionService;
use App\Services\Network\Outage\OdpPortBindingService;
use App\Services\Network\Outage\OutageSelfCheckService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * v0.10.1 Outage Engine — kartu "Koneksi" di Detail Pelanggan: status link,
 * VLAN/nas_port_id, VLAN 9 terakhir dicek, MAC manajemen, insiden aktif, dan
 * ikat/lepas port ODP (izin network_infrastructure.manage). Komponen mandiri
 * supaya tidak membebani CustomerShow.
 */
class CustomerConnectionCard extends Component
{
    public int $customerId;

    public ?int $selectedOdpId = null;

    public ?int $selectedPortId = null;

    public function mount(Customer $customer): void
    {
        $this->customerId = $customer->id;
    }

    private function customer(): Customer
    {
        return Customer::withoutGlobalScopes()->findOrFail($this->customerId);
    }

    public function updatedSelectedOdpId(): void
    {
        $this->selectedPortId = null;
    }

    public function bindPort(OdpPortBindingService $service): void
    {
        abort_unless(Auth::user()?->can('network_infrastructure.manage'), 403);

        $this->validate([
            'selectedPortId' => 'required|integer',
        ]);

        $customer = $this->customer();
        $subscription = $customer->subscriptions()
            ->where('status', SubscriptionStatus::Active->value)
            ->first();

        if ($subscription === null) {
            $this->addError('selectedPortId', 'Pelanggan tidak punya langganan Aktif.');

            return;
        }

        $port = OdpPort::findOrFail($this->selectedPortId);

        try {
            $service->bind($port, $subscription, Auth::id());
            session()->flash('connection-card', 'Port ODP berhasil diikat.');
            $this->selectedOdpId = null;
            $this->selectedPortId = null;
        } catch (\Throwable $e) {
            $this->addError('selectedPortId', $e->getMessage());
        }
    }

    public function unbindPort(int $portId, OdpPortBindingService $service): void
    {
        abort_unless(Auth::user()?->can('network_infrastructure.manage'), 403);

        $port = OdpPort::findOrFail($portId);
        $service->unbind($port, Auth::id());
        session()->flash('connection-card', 'Port ODP dilepas.');
    }

    /** CpeDevice ber-GenieACS untuk pelanggan ini (untuk self-check manual). */
    private function cpeFor(Customer $customer): ?CpeDevice
    {
        return $customer->cpeDevices()->whereNotNull('genieacs_device_id')->first();
    }

    public function manualRepush(OutageSelfCheckService $service): void
    {
        $this->manualSelfCheck('repush_credentials', $service);
    }

    public function manualRecreate(OutageSelfCheckService $service): void
    {
        $this->manualSelfCheck('recreate_wan', $service);
    }

    private function manualSelfCheck(string $step, OutageSelfCheckService $service): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        $customer = $this->customer();
        $cpe = $this->cpeFor($customer);
        $sub = $customer->subscriptions()->where('status', SubscriptionStatus::Active->value)->first();
        if ($cpe === null || $sub === null) {
            session()->flash('connection-card', 'Tidak bisa: pelanggan tidak punya perangkat ber-GenieACS atau langganan Aktif.');

            return;
        }

        $res = $service->manualRepair($step, $customer->tenant_id, $sub, $customer, $cpe, (int) Auth::id());
        session()->flash('connection-card', $res['message']);
    }

    public function manualReboot(CpeActionService $service): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        $customer = $this->customer();
        $cpe = $this->cpeFor($customer);
        if ($cpe === null) {
            session()->flash('connection-card', 'Tidak bisa reboot: pelanggan tidak punya perangkat ber-GenieACS.');

            return;
        }

        try {
            $service->reboot($cpe, Auth::user());
            session()->flash('connection-card', 'Perintah reboot dikirim ke modem.');
        } catch (\Throwable $e) {
            session()->flash('connection-card', 'Gagal reboot: '.$e->getMessage());
        }
    }

    public function render()
    {
        $customer = $this->customer();

        $subscriptionIds = $customer->subscriptions()->pluck('id');

        $linkState = CustomerLinkState::withoutGlobalScopes()
            ->whereIn('subscription_id', $subscriptionIds)
            ->with('currentIncident')
            ->first();

        $boundPort = OdpPort::whereIn('subscription_id', $subscriptionIds)
            ->with('odp')
            ->first();

        $odps = Odp::query()->orderBy('code')->get(['id', 'code', 'name']);

        $availablePorts = $this->selectedOdpId !== null
            ? OdpPort::where('odp_id', $this->selectedOdpId)
                ->where('status', OdpPortStatus::Available->value)
                ->orderBy('port_number')
                ->get(['id', 'port_number'])
            : collect();

        $selfcheckActions = OutageSelfcheckAction::where('customer_id', $customer->id)
            ->latest('created_at')
            ->limit(10)
            ->get();

        $cpe = $this->cpeFor($customer);

        // Peringatan MixRadius: sesi radacct terakhir di x86 (bukan ro-hotspot).
        $bossNas = array_map('strval', (array) config('services.outage.boss_radius_nas_ips', ['172.23.195.6']));
        $isMixRadius = $linkState !== null && $linkState->nas_ip !== null
            && ! in_array((string) $linkState->nas_ip, $bossNas, true);

        return view('livewire.network.customer-connection-card', [
            'linkState' => $linkState,
            'boundPort' => $boundPort,
            'odps' => $odps,
            'availablePorts' => $availablePorts,
            'canManage' => Auth::user()?->can('network_infrastructure.manage') ?? false,
            'canSelfcheck' => Auth::user()?->can('outage.manage') ?? false,
            'selfcheckActions' => $selfcheckActions,
            'cpeForSelfcheck' => $cpe,
            'isMixRadius' => $isMixRadius,
        ]);
    }
}
