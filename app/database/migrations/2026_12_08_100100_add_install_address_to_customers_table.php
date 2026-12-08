<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.6 — Alamat PEMASANGAN terstruktur (alamat lama `customers.address` =
 * alamat KTP, TIDAK diubah). Disimpan sebagai kolom 1:1 di customers (bukan
 * tabel terpisah) — difilter bareng pelanggan di Daftar Pelanggan (filter
 * Wilayah), backfill sederhana, konsisten dengan address/latitude/longitude.
 * install_same_as_ktp default true; needs_review menandai hasil backfill yang
 * perlu dirapikan admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('install_same_as_ktp')->default(true);
            $table->text('install_address_detail')->nullable();
            $table->string('install_village')->nullable();
            $table->string('install_village_normalized')->nullable();
            $table->string('install_district')->nullable();
            $table->string('install_regency')->nullable();
            $table->boolean('install_address_needs_review')->default(false);
            $table->timestamp('install_address_updated_at')->nullable();
            $table->index('install_village_normalized');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['install_village_normalized']);
            $table->dropColumn([
                'install_same_as_ktp',
                'install_address_detail',
                'install_village',
                'install_village_normalized',
                'install_district',
                'install_regency',
                'install_address_needs_review',
                'install_address_updated_at',
            ]);
        });
    }
};
