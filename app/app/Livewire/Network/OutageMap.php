<?php

namespace App\Livewire\Network;

use App\Models\OutageIncident;
use App\Services\Network\Outage\IncidentLocationService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * v0.10.3 — halaman peta gangguan per insiden. Menampilkan titik ODP
 * terdampak (dari IncidentLocationService) di Leaflet, warna sesuai status,
 * klik titik → nama/kode + tombol "Navigasi" (link Google Maps). Ramah HP.
 * Izin: outage.view (sama seperti /outage).
 */
class OutageMap extends Component
{
    public string $code = '';

    public ?int $incidentId = null;

    public string $incidentLabel = '';

    public string $incidentStatus = '';

    /** @var list<array{type: string, latitude: float, longitude: float, label: string, color: string, maps: string}> */
    public array $points = [];

    public function mount(string $code, IncidentLocationService $location): void
    {
        abort_unless(Auth::user()?->can('outage.view'), 403);

        $incident = OutageIncident::where('code', $code)->firstOrFail();

        $this->code = $incident->code;
        $this->incidentId = $incident->id;
        $this->incidentLabel = $location->label($incident);
        $this->incidentStatus = $incident->status->label();
        $this->points = $location->mapPoints($incident);
    }

    public function render()
    {
        return view('livewire.network.outage-map')->layout('layouts.app');
    }
}
