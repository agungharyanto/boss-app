<?php

namespace Database\Seeders;

use App\Models\RegDistrict;
use App\Models\RegProvince;
use App\Models\RegRegency;
use App\Models\RegVillage;
use App\Support\Address\RegionCode;
use Illuminate\Database\Seeder;

/**
 * v0.10.6 (revisi) — isi tabel referensi wilayah dari
 * database/seeders/data/wilayah.csv (sumber cahyadsn/wilayah, MIT; lihat
 * data/README.md). Idempoten (upsert by code) — aman diulang saat data
 * Kemendagri diperbarui. TIDAK memanggil API luar.
 *
 * Path CSV bisa di-override ($csvPath) agar test memakai subset kecil.
 */
class WilayahSeeder extends Seeder
{
    public ?string $csvPath = null;

    public function run(): void
    {
        $path = $this->csvPath ?? database_path('seeders/data/wilayah.csv');
        if (! is_file($path)) {
            $this->command?->error("File wilayah.csv tidak ditemukan: {$path}");

            return;
        }

        $buckets = [
            RegionCode::LEVEL_PROVINCE => [],
            RegionCode::LEVEL_REGENCY => [],
            RegionCode::LEVEL_DISTRICT => [],
            RegionCode::LEVEL_VILLAGE => [],
        ];

        $fh = fopen($path, 'r');
        while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if (! isset($row[0], $row[1])) {
                continue;
            }
            $code = trim($row[0]);
            $name = $row[1];
            if ($code === '') {
                continue;
            }
            $level = RegionCode::level($code);
            $buckets[$level][] = [$code, $name, RegionCode::parent($code)];
        }
        fclose($fh);

        $this->flush(RegProvince::class, $buckets[RegionCode::LEVEL_PROVINCE], null);
        $this->flush(RegRegency::class, $buckets[RegionCode::LEVEL_REGENCY], 'province_code');
        $this->flush(RegDistrict::class, $buckets[RegionCode::LEVEL_DISTRICT], 'regency_code');
        $this->flush(RegVillage::class, $buckets[RegionCode::LEVEL_VILLAGE], 'district_code');

        $this->command?->info(sprintf(
            'Wilayah: %d provinsi, %d kab/kota, %d kecamatan, %d kel/desa.',
            count($buckets[RegionCode::LEVEL_PROVINCE]),
            count($buckets[RegionCode::LEVEL_REGENCY]),
            count($buckets[RegionCode::LEVEL_DISTRICT]),
            count($buckets[RegionCode::LEVEL_VILLAGE]),
        ));
    }

    /**
     * @param  array<int, array{0:string,1:string,2:?string}>  $rows
     */
    private function flush(string $model, array $rows, ?string $parentField): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $records = [];
            foreach ($chunk as [$code, $name, $parent]) {
                $record = [
                    'code' => $code,
                    'name' => $name,
                    'name_normalized' => RegionCode::normalize($name),
                ];
                if ($parentField !== null) {
                    $record[$parentField] = $parent;
                }
                $records[] = $record;
            }
            $updateCols = $parentField !== null
                ? ['name', 'name_normalized', $parentField]
                : ['name', 'name_normalized'];
            $model::upsert($records, ['code'], $updateCols);
        }
    }
}
