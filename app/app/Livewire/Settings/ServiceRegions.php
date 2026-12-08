<?php

namespace App\Livewire\Settings;

use App\Models\ServiceRegion;
use App\Models\ServiceRegionVillage;
use App\Services\Network\Outage\ServiceRegionService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * v0.10.6 — Pengaturan → "Wilayah Layanan". Master wilayah + desa yang di-cover;
 * tampilkan jumlah pelanggan per wilayah + desa pemasangan yang belum terpetakan.
 */
class ServiceRegions extends Component
{
    public string $newRegionName = '';

    public ?int $selectedRegionId = null;

    public string $villageRaw = '';

    public string $villageDistrict = '';

    public ?int $editingRegionId = null;

    public string $editingRegionName = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('service_regions.manage'), 403);
    }

    private function service(): ServiceRegionService
    {
        return app(ServiceRegionService::class);
    }

    public function addRegion(): void
    {
        abort_unless(Auth::user()?->can('service_regions.manage'), 403);
        try {
            $this->service()->createRegion(Auth::user()->tenant_id, $this->newRegionName);
            $this->newRegionName = '';
            session()->flash('sr-ok', 'Wilayah ditambahkan.');
        } catch (\Throwable $e) {
            $this->addError('newRegionName', $e->getMessage());
        }
    }

    public function startRename(int $id): void
    {
        $r = ServiceRegion::find($id);
        if ($r !== null) {
            $this->editingRegionId = $r->id;
            $this->editingRegionName = $r->name;
        }
    }

    public function saveRename(): void
    {
        abort_unless(Auth::user()?->can('service_regions.manage'), 403);
        $r = ServiceRegion::find($this->editingRegionId);
        if ($r === null) {
            return;
        }
        try {
            $this->service()->renameRegion($r, $this->editingRegionName);
            $this->editingRegionId = null;
            session()->flash('sr-ok', 'Nama wilayah diperbarui.');
        } catch (\Throwable $e) {
            $this->addError('editingRegionName', $e->getMessage());
        }
    }

    public function deleteRegion(int $id): void
    {
        abort_unless(Auth::user()?->can('service_regions.manage'), 403);
        $r = ServiceRegion::find($id);
        if ($r !== null) {
            $this->service()->deleteRegion($r);
            if ($this->selectedRegionId === $id) {
                $this->selectedRegionId = null;
            }
            session()->flash('sr-ok', 'Wilayah dihapus.');
        }
    }

    public function selectRegion(int $id): void
    {
        $this->selectedRegionId = $this->selectedRegionId === $id ? null : $id;
        $this->villageRaw = '';
        $this->villageDistrict = '';
    }

    public function addVillages(): void
    {
        abort_unless(Auth::user()?->can('service_regions.manage'), 403);
        $r = ServiceRegion::find($this->selectedRegionId);
        if ($r === null || trim($this->villageRaw) === '') {
            return;
        }
        $res = $this->service()->addVillages($r, $this->villageRaw, $this->villageDistrict);
        $this->villageRaw = '';
        $msg = "{$res['added']} desa ditambahkan, {$res['skipped']} dilewati.";
        if ($res['rejected'] !== []) {
            $msg .= ' Ditolak: '.implode('; ', $res['rejected']).'.';
        }
        session()->flash('sr-ok', $msg);
    }

    public function removeVillage(int $villageId): void
    {
        abort_unless(Auth::user()?->can('service_regions.manage'), 403);
        $v = ServiceRegionVillage::where('tenant_id', Auth::user()->tenant_id)->find($villageId);
        if ($v !== null) {
            $this->service()->removeVillage($v);
            session()->flash('sr-ok', 'Desa dihapus dari wilayah.');
        }
    }

    public function render()
    {
        $svc = $this->service();
        $regions = ServiceRegion::with('villages')->orderBy('name')->get()
            ->map(function (ServiceRegion $r) use ($svc) {
                $r->setAttribute('customer_count', $svc->customerCountFor($r));

                return $r;
            });

        $selected = $this->selectedRegionId !== null
            ? $regions->firstWhere('id', $this->selectedRegionId)
            : null;

        return view('livewire.settings.service-regions', [
            'regions' => $regions,
            'selected' => $selected,
            'unmapped' => $svc->unmappedVillages(Auth::user()->tenant_id),
        ])->layout('layouts.app');
    }
}
