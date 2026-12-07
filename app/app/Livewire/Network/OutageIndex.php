<?php

namespace App\Livewire\Network;

use App\Enums\LinkStatus;
use App\Enums\OutageStatus;
use App\Models\CpeDevice;
use App\Models\CustomerLinkState;
use App\Models\OdpPort;
use App\Models\OutageCustomerNotification;
use App\Models\OutageIncident;
use App\Models\OutageSelfcheckAction;
use App\Services\Network\Outage\IncidentLocationService;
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
            'pppoeGroups' => ['check' => collect(), 'issue' => collect(), 'external' => collect(), 'manual' => collect()],
            'recentSelfcheck' => collect(),
            'coverage' => [],
            'selectedIncident' => null,
            'selectedIncidentLocation' => null,
            'customerNotices' => collect(),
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
            // v0.10.2 — kelompok: Verifikasi / Terverifikasi / Online di luar
            // boss-radius / Perlu manual.
            $states = CustomerLinkState::whereIn('status', [
                LinkStatus::PppoeCheck->value,
                LinkStatus::PppoeIssue->value,
                LinkStatus::OnlineExternal->value,
                LinkStatus::SelfcheckManual->value,
            ])->with('customer')->latest('status_since')->limit(800)->get();

            $data['pppoeGroups'] = [
                'check' => $states->where('status', LinkStatus::PppoeCheck),
                'issue' => $states->where('status', LinkStatus::PppoeIssue),
                'external' => $states->where('status', LinkStatus::OnlineExternal),
                'manual' => $states->where('status', LinkStatus::SelfcheckManual),
            ];
            $data['recentSelfcheck'] = OutageSelfcheckAction::with('customer')
                ->latest('created_at')->limit(40)->get();
        }

        if ($this->tab === 'coverage') {
            $counts = CustomerLinkState::query()
                ->selectRaw('status, count(*) as c')
                ->groupBy('status')
                ->pluck('c', 'status')
                ->all();

            $boundSubIds = CustomerLinkState::query()->pluck('subscription_id')->all();

            // Sumber kebenaran koneksi.
            $src = [
                'pppoe_vlan9' => (int) ($counts[LinkStatus::Online->value] ?? 0),
                'vlan9_only' => (int) ($counts[LinkStatus::OnlineVlan9->value] ?? 0) + (int) ($counts[LinkStatus::OnlineExternal->value] ?? 0),
                'no_data' => (int) ($counts[LinkStatus::Unmonitored->value] ?? 0),
            ];

            // Pelanggan TANPA CRU: link state yang customer-nya tak punya CPE
            // ber-genieacs_device_id (tak bisa diprobe/CR).
            $genieCustomerIds = CpeDevice::withoutGlobalScopes()
                ->whereNotNull('genieacs_device_id')
                ->pluck('customer_id')
                ->filter()->unique()->all();
            $noCru = CustomerLinkState::query()
                ->whereNotIn('customer_id', $genieCustomerIds === [] ? [0] : $genieCustomerIds)
                ->with('customer')
                ->orderBy('customer_id')
                ->limit(500)
                ->get();

            $data['coverage'] = [
                'by_status' => $counts,
                'total' => array_sum($counts),
                'by_source' => $src,
                'with_mgmt_mac' => CpeDevice::whereNotNull('mgmt_mac')->count(),
                'with_odp_port' => OdpPort::whereNotNull('subscription_id')
                    ->whereIn('subscription_id', $boundSubIds)
                    ->count(),
                'no_cru' => $noCru,
                'no_cru_count' => $noCru->count(),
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

            if ($data['selectedIncident'] !== null) {
                $loc = app(IncidentLocationService::class);
                $data['selectedIncidentLocation'] = [
                    'label' => $loc->label($data['selectedIncident']),
                    'has_map' => $loc->mapPoints($data['selectedIncident']) !== [],
                ];

                // v0.10.4 — notif pelanggan per tahap (started/updated/resolved).
                $data['customerNotices'] = OutageCustomerNotification::query()
                    ->where('incident_id', $this->selectedIncidentId)
                    ->with('customer:id,name')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('stage');
            }
        }

        return view('livewire.network.outage-index', $data)->layout('layouts.app');
    }
}
