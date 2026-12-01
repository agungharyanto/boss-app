<?php

namespace App\Livewire\Network;

use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Services\Network\Outage\OdpPortBindingService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * v0.10.1 Outage Engine — panel ikat/lepas port ODP dari sisi ODP
 * (detail/edit). Per port: pelanggan terikat + ONT (serial). Ikat lewat
 * pencarian pelanggan. Izin network_infrastructure.manage.
 */
class OdpPortBindingPanel extends Component
{
    public int $odpId;

    public string $search = '';

    public ?int $selectedCustomerId = null;

    public ?string $selectedCustomerName = null;

    public function mount(int $odpId): void
    {
        $this->odpId = $odpId;
    }

    public function selectCustomer(int $customerId): void
    {
        $customer = Customer::find($customerId);
        if ($customer === null) {
            return;
        }
        $this->selectedCustomerId = $customer->id;
        $this->selectedCustomerName = $customer->name;
        $this->search = '';
    }

    public function clearSelection(): void
    {
        $this->selectedCustomerId = null;
        $this->selectedCustomerName = null;
    }

    public function bind(int $portId, OdpPortBindingService $service): void
    {
        abort_unless(Auth::user()?->can('network_infrastructure.manage'), 403);

        if ($this->selectedCustomerId === null) {
            return;
        }

        $customer = Customer::findOrFail($this->selectedCustomerId);
        $subscription = $customer->subscriptions()
            ->where('status', SubscriptionStatus::Active->value)
            ->first();

        $port = OdpPort::where('odp_id', $this->odpId)->findOrFail($portId);

        if ($subscription === null) {
            session()->flash('odp-port-error', 'Pelanggan tidak punya langganan Aktif.');

            return;
        }

        try {
            $service->bind($port, $subscription, Auth::id());
            session()->flash('odp-port-ok', 'Port diikat ke '.$customer->name.'.');
            $this->clearSelection();
        } catch (\Throwable $e) {
            session()->flash('odp-port-error', $e->getMessage());
        }
    }

    public function unbind(int $portId, OdpPortBindingService $service): void
    {
        abort_unless(Auth::user()?->can('network_infrastructure.manage'), 403);

        $port = OdpPort::where('odp_id', $this->odpId)->findOrFail($portId);
        $service->unbind($port, Auth::id());
        session()->flash('odp-port-ok', 'Port dilepas.');
    }

    public function render()
    {
        $ports = OdpPort::where('odp_id', $this->odpId)
            ->with(['subscription.customer.cpeDevices'])
            ->orderBy('port_number')
            ->get();

        $results = collect();
        if (mb_strlen($this->search) >= 2) {
            $needle = '%'.mb_strtolower($this->search).'%';
            $results = Customer::query()
                ->whereRaw('LOWER(name) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(cid, \'\')) LIKE ?', [$needle])
                ->limit(8)
                ->get(['id', 'name', 'cid']);
        }

        return view('livewire.network.odp-port-binding-panel', [
            'ports' => $ports,
            'results' => $results,
            'canManage' => Auth::user()?->can('network_infrastructure.manage') ?? false,
        ]);
    }
}
