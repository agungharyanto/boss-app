<?php

namespace App\Livewire\Settings;

use App\Models\ServiceRegion;
use App\Models\ServiceRegionVillage;
use App\Services\Network\Outage\RegionLookupService;
use App\Services\Network\Outage\ServiceRegionService;
use App\Support\Address\RegionCode;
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

    public string $villageSearch = '';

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
        $this->villageSearch = '';
    }

    public function addVillage(string $code): void
    {
        abort_unless(Auth::user()?->can('service_regions.manage'), 403);
        $r = ServiceRegion::find($this->selectedRegionId);
        if ($r === null) {
            return;
        }
        $res = $this->service()->addVillageByCode($r, $code);
        $this->villageSearch = '';
        if ($res['added'] > 0) {
            session()->flash('sr-ok', 'Kelurahan ditambahkan ke wilayah.');
        } elseif ($res['rejected'] !== []) {
            session()->flash('sr-ok', 'Ditolak: '.implode('; ', $res['rejected']).'.');
        } else {
            session()->flash('sr-ok', 'Kelurahan sudah ada di wilayah ini.');
        }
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

        $search = RegionCode::normalize($this->villageSearch);

        return view('livewire.settings.service-regions', [
            'regions' => $regions,
            'selected' => $selected,
            'unmapped' => $svc->unmappedVillages(Auth::user()->tenant_id),
            'villageSearchResults' => $this->selectedRegionId !== null && mb_strlen($search) >= 3
                ? app(RegionLookupService::class)->searchVillages($this->villageSearch)
                : collect(),
        ])->layout('layouts.app');
    }
}
