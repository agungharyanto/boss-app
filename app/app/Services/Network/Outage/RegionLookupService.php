<?php

namespace App\Services\Network\Outage;

use App\Models\RegDistrict;
use App\Models\RegProvince;
use App\Models\RegRegency;
use App\Models\RegVillage;
use App\Support\Address\RegionCode;
use Illuminate\Support\Collection;

/**
 * v0.10.6 (revisi) — baca data referensi wilayah (reg_*) untuk pilihan
 * bertingkat + pencarian kelurahan + label lengkap "Kel. X · Kec. Y · Kab. Z".
 * Read-only; data nasional, tidak tenant-scoped.
 */
class RegionLookupService
{
    /** @return Collection<int, RegProvince> */
    public function provinces(): Collection
    {
        return RegProvince::orderBy('name')->get();
    }

    /** @return Collection<int, RegRegency> */
    public function regencies(string $provinceCode): Collection
    {
        return RegRegency::where('province_code', $provinceCode)->orderBy('name')->get();
    }

    /** @return Collection<int, RegDistrict> */
    public function districts(string $regencyCode): Collection
    {
        return RegDistrict::where('regency_code', $regencyCode)->orderBy('name')->get();
    }

    /** @return Collection<int, RegVillage> */
    public function villages(string $districtCode): Collection
    {
        return RegVillage::where('district_code', $districtCode)->orderBy('name')->get();
    }

    /**
     * Cari kelurahan berdasarkan nama (opsional dipersempit kec/kab), untuk
     * kotak "tambah kelurahan lain". Mengembalikan baris + label lengkap.
     *
     * @return Collection<int, array{code: string, label: string}>
     */
    public function searchVillages(string $term, int $limit = 30): Collection
    {
        $norm = RegionCode::normalize($term);
        if (mb_strlen($norm) < 3) {
            return collect();
        }

        return RegVillage::where('name_normalized', 'like', '%'.$norm.'%')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (RegVillage $v) => ['code' => $v->code, 'label' => $this->labelFor($v->code)]);
    }

    /**
     * Label lengkap sebuah kode kelurahan: "Kel. X · Kec. Y · Kab. Z"
     * (provinsi tidak disertakan agar ringkas; kab sudah cukup membedakan).
     * Mengembalikan null bila kode tidak dikenal.
     */
    public function labelFor(?string $villageCode): ?string
    {
        if ($villageCode === null || $villageCode === '') {
            return null;
        }
        $village = RegVillage::find($villageCode);
        if ($village === null) {
            return null;
        }
        $district = RegDistrict::find($village->district_code);
        $regency = $district !== null ? RegRegency::find($district->regency_code) : null;

        $parts = ['Kel. '.$village->name];
        if ($district !== null) {
            $parts[] = 'Kec. '.$district->name;
        }
        if ($regency !== null) {
            $parts[] = $regency->name; // "Kabupaten Cilacap" / "Kota Semarang"
        }

        return implode(' · ', $parts);
    }

    /**
     * Resolusi balik kode → tiap tingkat (untuk mengisi dropdown saat edit).
     *
     * @return array{province_code: ?string, regency_code: ?string, district_code: ?string, village_code: ?string}
     */
    public function ancestry(?string $villageCode): array
    {
        $empty = ['province_code' => null, 'regency_code' => null, 'district_code' => null, 'village_code' => null];
        if ($villageCode === null || $villageCode === '') {
            return $empty;
        }
        $district = RegionCode::parent($villageCode);
        $regency = $district !== null ? RegionCode::parent($district) : null;
        $province = $regency !== null ? RegionCode::parent($regency) : null;

        return [
            'province_code' => $province,
            'regency_code' => $regency,
            'district_code' => $district,
            'village_code' => $villageCode,
        ];
    }
}
