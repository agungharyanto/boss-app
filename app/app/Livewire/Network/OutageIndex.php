<?php

namespace App\Livewire\Network;

use App\Enums\LinkStatus;
use App\Enums\OutageStatus;
use App\Models\CpeDevice;
use App\Models\CustomerLinkState;
use App\Models\OdpPort;
use App\Models\OutageCustomerConversation;
use App\Models\OutageCustomerNotification;
use App\Models\OutageIncident;
use App\Models\OutageSelfcheckAction;
use App\Models\Technician;
use App\Models\User;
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

    /** v0.10.5 — filter tab Tiket: all|open|in_progress|done. */
    #[Url]
    public string $ticketFilter = 'all';

    /** v0.10.5 — pilihan penanggung jawab tiket ("u:{id}" / "t:{id}"). */
    public string $ticketAssignee = '';

    public function mount(?string $code = null): void
    {
        abort_unless(Auth::user()?->can('outage.view'), 403);

        // v0.10.5 — dibuka via /outage/{code} (link dari pesan grup tiket) →
        // langsung tampilkan detail insiden + tab Tiket.
        if ($code !== null && $code !== '') {
            $incident = OutageIncident::where('code', $code)->first();
            if ($incident !== null) {
                $this->selectedIncidentId = $incident->id;
                $this->tab = 'tickets';
            }
        }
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

    /**
     * v0.10.5 — opsi penanggung jawab tiket: teknisi ("t:{id}") + staf ("u:{id}").
     *
     * @return list<array{value: string, label: string}>
     */
    public function assigneeOptions(): array
    {
        $tenantId = Auth::user()->tenant_id;

        $options = [];
        foreach (Technician::query()->where('tenant_id', $tenantId)->orderBy('name')->get() as $t) {
            $options[] = ['value' => 't:'.$t->id, 'label' => 'Teknisi: '.$t->name];
        }
        foreach (User::query()->where('tenant_id', $tenantId)->orderBy('name')->get() as $u) {
            $options[] = ['value' => 'u:'.$u->id, 'label' => 'Staf: '.$u->name];
        }

        return $options;
    }

    public function assignTicket(): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        $incident = OutageIncident::find($this->selectedIncidentId);
        if ($incident === null || $this->ticketAssignee === '') {
            return;
        }

        $tenantId = Auth::user()->tenant_id;
        [$kind, $id] = array_pad(explode(':', $this->ticketAssignee, 2), 2, null);
        $userId = null;
        $label = null;

        if ($kind === 't') {
            $t = Technician::query()->where('tenant_id', $tenantId)->find((int) $id);
            if ($t !== null) {
                $userId = $t->user_id;
                $label = $t->name;
            }
        } elseif ($kind === 'u') {
            $u = User::query()->where('tenant_id', $tenantId)->find((int) $id);
            if ($u !== null) {
                $userId = $u->id;
                $label = $u->name;
            }
        }

        if ($label === null) {
            return;
        }

        $incident->forceFill([
            'ticket_assigned_user_id' => $userId,
            'ticket_assigned_label' => $label,
            'ticket_status' => $incident->ticket_status === OutageIncident::TICKET_OPEN
                ? OutageIncident::TICKET_IN_PROGRESS
                : ($incident->ticket_status ?? OutageIncident::TICKET_IN_PROGRESS),
        ])->save();

        $incident->events()->create([
            'occurred_at' => now(),
            'actor_type' => 'admin',
            'actor_user_id' => Auth::id(),
            'kind' => 'ticket_assigned',
            'body' => "Tiket {$incident->code} ditetapkan ke {$label} (admin).",
        ]);

        session()->flash('outage-note-saved', 'Penanggung jawab tiket disimpan.');
    }

    public function setTicketStatus(string $status): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        if (! in_array($status, [OutageIncident::TICKET_OPEN, OutageIncident::TICKET_IN_PROGRESS, OutageIncident::TICKET_DONE], true)) {
            return;
        }

        $incident = OutageIncident::find($this->selectedIncidentId);
        if ($incident === null) {
            return;
        }

        $incident->forceFill([
            'ticket_status' => $status,
            'ticket_opened_at' => $incident->ticket_opened_at ?? now(),
            'ticket_closed_at' => $status === OutageIncident::TICKET_DONE ? now() : null,
        ])->save();

        $incident->events()->create([
            'occurred_at' => now(),
            'actor_type' => 'admin',
            'actor_user_id' => Auth::id(),
            'kind' => 'ticket_status',
            'body' => "Status tiket {$incident->code} diubah ke {$status} (admin).",
        ]);

        session()->flash('outage-note-saved', 'Status tiket diperbarui.');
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
            'ticketIncidents' => collect(),
            'selectedConversations' => collect(),
            'assigneeOptions' => [],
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

        if ($this->tab === 'tickets') {
            // v0.10.5 — daftar insiden bertiket (Terbuka/Ditangani/Selesai).
            $data['ticketIncidents'] = OutageIncident::query()
                ->whereNotNull('ticket_status')
                ->when($this->ticketFilter !== 'all', fn ($q) => $q->where('ticket_status', $this->ticketFilter))
                ->withCount(['customers as active_count' => fn ($q) => $q->whereNull('recovered_at')])
                ->with('assignedUser:id,name')
                ->orderByRaw("CASE ticket_status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
                ->latest('ticket_opened_at')
                ->limit(300)
                ->get();
            $data['assigneeOptions'] = $this->assigneeOptions();
        }

        if ($this->selectedIncidentId !== null) {
            $data['assigneeOptions'] = $this->assigneeOptions();
            $data['selectedIncident'] = OutageIncident::with([
                'customers.customer',
                'customers.subscription',
                'events' => fn ($q) => $q->orderBy('occurred_at'),
                'events.actor',
                'assignedUser:id,name',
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

                // v0.10.5 — percakapan pertanyaan dua arah ke pelanggan.
                $data['selectedConversations'] = OutageCustomerConversation::query()
                    ->where('incident_id', $this->selectedIncidentId)
                    ->with('customer:id,name')
                    ->orderBy('id')
                    ->get();
            }
        }

        return view('livewire.network.outage-index', $data)->layout('layouts.app');
    }
}
