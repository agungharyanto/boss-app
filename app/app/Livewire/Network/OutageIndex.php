<?php

namespace App\Livewire\Network;

use App\Enums\LinkStatus;
use App\Enums\OutageStatus;
use App\Models\CpeDevice;
use App\Models\CustomerLinkState;
use App\Models\OdpPort;
use App\Models\OutageIncident;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * v0.10.1 Outage Engine — halaman "Gangguan". Tab: Aktif, Riwayat, PPPoE
 * Bermasalah, Cakupan. Logika agregasi ringan di sini (bukan bisnis);
 * pembentukan insiden di IncidentCorrelator (command terjadwal).
 */
class OutageIndex extends Component
{
    #[Url]
    public string $tab = 'active';

    public ?int $selectedIncidentId = null;

    public string $note = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('outage.view'), 403);
    }

    public function selectTab(string $tab): void
    {
        $this->tab = $tab;
        $this->selectedIncidentId = null;
    }

    public function openIncident(int $id): void
    {
        $this->selectedIncidentId = $id;
    }

    public function closeDetail(): void
    {
        $this->selectedIncidentId = null;
    }

    public function addNote(): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);
        $this->validate(['note' => 'required|string|max:2000']);

        $incident = OutageIncident::find($this->selectedIncidentId);
        if ($incident === null) {
            return;
        }

        $incident->events()->create([
            'occurred_at' => now(),
            'actor_type' => 'admin',
            'actor_user_id' => Auth::id(),
            'kind' => 'note',
            'body' => $this->note,
        ]);

        $this->note = '';
        session()->flash('outage-note-saved', 'Catatan ditambahkan.');
    }

    public function render()
    {
        $data = [
            'activeIncidents' => collect(),
            'historyIncidents' => collect(),
            'pppoeIssues' => collect(),
            'coverage' => [],
            'selectedIncident' => null,
        ];

        if ($this->tab === 'active' || $this->selectedIncidentId !== null) {
            $data['activeIncidents'] = OutageIncident::where('status', OutageStatus::Open->value)
                ->withCount(['customers as active_count' => fn ($q) => $q->whereNull('recovered_at')])
                ->latest('opened_at')
                ->limit(200)
                ->get();
        }

        if ($this->tab === 'history') {
            $data['historyIncidents'] = OutageIncident::where('status', OutageStatus::Resolved->value)
                ->latest('resolved_at')
                ->limit(200)
                ->get();
        }

        if ($this->tab === 'pppoe') {
            $data['pppoeIssues'] = CustomerLinkState::where('status', LinkStatus::PppoeIssue->value)
                ->with('customer')
                ->latest('status_since')
                ->limit(500)
                ->get();
        }

        if ($this->tab === 'coverage') {
            $counts = CustomerLinkState::query()
                ->selectRaw('status, count(*) as c')
                ->groupBy('status')
                ->pluck('c', 'status')
                ->all();

            $boundSubIds = CustomerLinkState::query()->pluck('subscription_id')->all();

            $data['coverage'] = [
                'by_status' => $counts,
                'total' => array_sum($counts),
                'with_mgmt_mac' => CpeDevice::whereNotNull('mgmt_mac')->count(),
                'with_odp_port' => OdpPort::whereNotNull('subscription_id')
                    ->whereIn('subscription_id', $boundSubIds)
                    ->count(),
                'unmonitored' => CustomerLinkState::where('status', LinkStatus::Unmonitored->value)
                    ->with('customer')
                    ->limit(200)
                    ->get(),
            ];
        }

        if ($this->selectedIncidentId !== null) {
            $data['selectedIncident'] = OutageIncident::with([
                'customers.customer',
                'customers.subscription',
                'events' => fn ($q) => $q->orderBy('occurred_at'),
                'events.actor',
            ])->find($this->selectedIncidentId);
        }

        return view('livewire.network.outage-index', $data)->layout('layouts.app');
    }
}
