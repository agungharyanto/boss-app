<?php

namespace App\Livewire\Address;

use App\Services\Network\Outage\RegionLookupService;
use App\Support\Address\RegionCode;
use Livewire\Attributes\Modelable;
use Livewire\Component;

/**
 * v0.10.6 (revisi) — pemilih wilayah bertingkat resmi
 * (Provinsi → Kab/Kota → Kecamatan → Kelurahan/Desa) + kotak pencarian untuk
 * melompat ke kelurahan mana pun. Nilai keluar = KODE kelurahan
 * (`#[Modelable]`), dipakai `wire:model` oleh form induk (KTP & Pemasangan
 * masing-masing satu instance). Data dari reg_* (RegionLookupService), tanpa
 * API luar.
 */
class RegionPicker extends Component
{
    #[Modelable]
    public ?string $code = null;

    public ?string $provinceCode = null;

    public ?string $regencyCode = null;

    public ?string $districtCode = null;

    public string $search = '';

    // Default paling sering dipakai tenant (Jawa Tengah / Cilacap) — tetap
    // bisa diganti. Hanya dipakai saat belum ada nilai tersimpan.
    private const DEFAULT_PROVINCE = '33';

    private const DEFAULT_REGENCY = '33.01';

    public function mount(): void
    {
        if ($this->code !== null && $this->code !== '') {
            $a = app(RegionLookupService::class)->ancestry($this->code);
            $this->provinceCode = $a['province_code'];
            $this->regencyCode = $a['regency_code'];
            $this->districtCode = $a['district_code'];

            return;
        }
        $this->provinceCode = self::DEFAULT_PROVINCE;
        $this->regencyCode = self::DEFAULT_REGENCY;
    }

    public function updatedProvinceCode(): void
    {
        $this->regencyCode = null;
        $this->districtCode = null;
        $this->code = null;
    }

    public function updatedRegencyCode(): void
    {
        $this->districtCode = null;
        $this->code = null;
    }

    public function updatedDistrictCode(): void
    {
        $this->code = null;
    }

    /** Pilih hasil pencarian kelurahan: isi semua tingkat dari ancestry. */
    public function selectSearchResult(string $villageCode): void
    {
        $a = app(RegionLookupService::class)->ancestry($villageCode);
        $this->provinceCode = $a['province_code'];
        $this->regencyCode = $a['regency_code'];
        $this->districtCode = $a['district_code'];
        $this->code = $villageCode;
        $this->search = '';
    }

    public function render()
    {
        $lookup = app(RegionLookupService::class);

        return view('livewire.address.region-picker', [
            'provinces' => $lookup->provinces(),
            'regencies' => $this->provinceCode ? $lookup->regencies($this->provinceCode) : collect(),
            'districts' => $this->regencyCode ? $lookup->districts($this->regencyCode) : collect(),
            'villages' => $this->districtCode ? $lookup->villages($this->districtCode) : collect(),
            'searchResults' => RegionCode::normalize($this->search) !== '' && mb_strlen(RegionCode::normalize($this->search)) >= 3
                ? $lookup->searchVillages($this->search)
                : collect(),
        ]);
    }
}
