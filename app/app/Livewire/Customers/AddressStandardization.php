<?php

namespace App\Livewire\Customers;

use App\Services\Network\Outage\AddressStandardizationService;
use App\Services\Network\Outage\RegionLookupService;
use App\Support\Address\RegionCode;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * v0.10.6 (revisi) — "Seragamkan Alamat": petakan desa parse lama (teks) ke
 * kode kelurahan resmi, massal per nilai. Admin-tier (customers.manage).
 */
class AddressStandardization extends Component
{
    /** Nilai parse yang sedang dicari kelurahan resminya. */
    public ?string $activeNormalized = null;

    public string $search = '';

    public bool $markReviewed = true;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('customers.manage'), 403);
    }

    public function openSearch(string $normalized): void
    {
        $this->activeNormalized = $normalized;
        $this->search = $normalized;
    }

    public function apply(string $normalized, string $villageCode): void
    {
        abort_unless(Auth::user()?->can('customers.manage'), 403);
        $n = app(AddressStandardizationService::class)->applyMapping(
            Auth::user()->tenant_id,
            $normalized,
            $villageCode,
            $this->markReviewed,
        );
        $this->activeNormalized = null;
        $this->search = '';
        session()->flash('std-ok', "Kelurahan resmi diterapkan ke {$n} pelanggan.");
    }

    public function render()
    {
        $tenantId = Auth::user()->tenant_id;
        $svc = app(AddressStandardizationService::class);

        $searchResults = $this->activeNormalized !== null
            && RegionCode::normalize($this->search) !== ''
            && mb_strlen(RegionCode::normalize($this->search)) >= 3
            ? app(RegionLookupService::class)->searchVillages($this->search)
            : collect();

        return view('livewire.customers.address-standardization', [
            'values' => $svc->unmappedParseValues($tenantId),
            'withoutVillageCount' => $svc->withoutParseVillageCount($tenantId),
            'searchResults' => $searchResults,
        ])->layout('layouts.app');
    }
}
