<?php

namespace App\Livewire\Network;

use App\Models\OutageSetting;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * v0.10.1 Outage Engine — pengaturan per tenant ("Outage Engine").
 */
class OutageSettings extends Component
{
    public bool $outage_enabled = true;

    public int $grace_minutes = 4;

    public int $mass_min_customers = 5;

    public int $mass_window_minutes = 2;

    public int $odp_min_customers = 2;

    public int $odp_ratio = 50;

    public int $retention_transition_days = 30;

    public int $retention_incident_days = 180;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        $s = OutageSetting::forTenant(Auth::user()->tenant_id);
        $this->outage_enabled = $s->outage_enabled;
        $this->grace_minutes = $s->grace_minutes;
        $this->mass_min_customers = $s->mass_min_customers;
        $this->mass_window_minutes = $s->mass_window_minutes;
        $this->odp_min_customers = $s->odp_min_customers;
        $this->odp_ratio = $s->odp_ratio;
        $this->retention_transition_days = $s->retention_transition_days;
        $this->retention_incident_days = $s->retention_incident_days;
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->can('outage.manage'), 403);

        $data = $this->validate([
            'outage_enabled' => 'boolean',
            'grace_minutes' => 'integer|min:1|max:120',
            'mass_min_customers' => 'integer|min:2|max:1000',
            'mass_window_minutes' => 'integer|min:1|max:60',
            'odp_min_customers' => 'integer|min:1|max:1000',
            'odp_ratio' => 'integer|min:1|max:100',
            'retention_transition_days' => 'integer|min:1|max:3650',
            'retention_incident_days' => 'integer|min:1|max:3650',
        ]);

        OutageSetting::forTenant(Auth::user()->tenant_id)->update($data);

        session()->flash('outage-settings-saved', 'Pengaturan Outage Engine disimpan.');
    }

    public function render()
    {
        return view('livewire.network.outage-settings')->layout('layouts.app');
    }
}
