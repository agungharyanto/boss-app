<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.6 (revisi) — alamat pakai KODE kelurahan resmi (reg_villages), bukan
 * teks desa bebas.
 *
 * customers:
 *  - ktp_village_code    : kode kelurahan resmi untuk alamat KTP. Teks "Alamat
 *    lengkap" KTP tetap = customers.address (kolom lama, NOT NULL) — tidak
 *    pernah diubah untuk pelanggan lama. Tidak ada kolom ktp_address_detail
 *    terpisah (redundan dengan address).
 *  - install_village_code : kode kelurahan pemasangan (kunci pencocokan
 *    teknisi, dipakai v0.10.7). Teks detail pemasangan = install_address_detail.
 *  - install_village/install_district/install_regency (teks, 65ba273)
 *    DIPERTAHANKAN sebagai "nilai parse lama" read-only untuk alat penyeragaman.
 *
 * service_region_villages: tambah village_code (grup Wilayah Layanan kini
 * memilih kelurahan RESMI, bukan teks). Isi lama kosong (dikonfirmasi) → tak
 * ada migrasi data.
 *
 * technician_villages: area kerja teknisi per KODE kelurahan (menggantikan
 * peran technician_service_regions sebagai kunci pencocokan; pivot lama
 * dibiarkan, kosong).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('ktp_village_code', 13)->nullable()->after('address')->index();
            $table->string('install_village_code', 13)->nullable()->after('install_regency')->index();
        });

        Schema::table('service_region_villages', function (Blueprint $table) {
            $table->string('village_code', 13)->nullable()->after('service_region_id')->index();
        });

        Schema::create('technician_villages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained()->cascadeOnDelete();
            $table->string('village_code', 13)->index();
            $table->timestamps();
            $table->unique(['technician_id', 'village_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_villages');
        Schema::table('service_region_villages', function (Blueprint $table) {
            $table->dropColumn('village_code');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['ktp_village_code', 'install_village_code']);
        });
    }
};
