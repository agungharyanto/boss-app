# Data Wilayah Administrasi Indonesia (`wilayah.csv`)

Dipakai oleh `Database\Seeders\WilayahSeeder` untuk mengisi tabel referensi
`reg_provinces` / `reg_regencies` / `reg_districts` / `reg_villages`.

## Sumber & lisensi

- **Sumber:** [`cahyadsn/wilayah`](https://github.com/cahyadsn/wilayah),
  file `db/wilayah.sql`.
- **Lisensi:** **MIT License** — `Copyright (c) 2017-2025 Cahya DSN`
  (OSI-approved, bebas dipakai & didistribusikan ulang; verifikasi langsung
  dari `LICENSE` repo, 2026-12-08).
- **Versi data:** header file menyebut **Kepmendagri No 300.2.2-2138 Tahun
  2025** (README repo menyebut rilis 300.2.2-2430 Tahun 2025; isi file yang
  diunduh = 2138). 38 provinsi.
- **Diambil:** 2026-12-08, SEKALI. Aplikasi TIDAK memanggil API luar saat
  runtime — seluruh data berasal dari `wilayah.csv` ini.

## Bentuk file

`kode,nama` tanpa header. `kode` = kode resmi berpola titik; kedalaman titik =
tingkat wilayah:

| Titik | Contoh | Tingkat |
|---|---|---|
| 0 | `33` | Provinsi (38) |
| 1 | `33.01` | Kabupaten/Kota (514) |
| 2 | `33.01.01` | Kecamatan (7.285) |
| 3 | `33.01.01.2008` | Kelurahan/Desa (83.762) |

Total 91.599 baris. Induk sebuah kode = kode tanpa segmen terakhir.

## Regenerasi (saat Kepmendagri memperbarui data)

1. Unduh `db/wilayah.sql` terbaru dari `cahyadsn/wilayah`.
2. Jalankan konverter sekali-pakai (tidak dikomit, ada di `storage/app/`):
   `php storage/app/parse-wilayah.php <wilayah.sql> database/seeders/data/wilayah.csv`
3. `php artisan db:seed --class=WilayahSeeder` (idempoten — `updateOrCreate`).
