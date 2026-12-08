<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.6 (revisi) — data referensi wilayah administrasi resmi Kemendagri
 * (cahyadsn/wilayah, MIT, Kepmendagri 2025). NASIONAL, bukan per-tenant.
 * Kode berpola titik ("33.01.01.2008") jadi PK; kolom induk di-index untuk
 * cascade pemilihan bertingkat. Tanpa FK antar-tabel: data immutable, di-seed
 * sekaligus dari CSV, integritas dijamin dataset.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reg_provinces', function (Blueprint $table) {
            $table->string('code', 2)->primary();
            $table->string('name', 100);
            $table->string('name_normalized', 100)->index();
        });

        Schema::create('reg_regencies', function (Blueprint $table) {
            $table->string('code', 5)->primary();
            $table->string('province_code', 2)->index();
            $table->string('name', 100);
            $table->string('name_normalized', 100)->index();
        });

        Schema::create('reg_districts', function (Blueprint $table) {
            $table->string('code', 8)->primary();
            $table->string('regency_code', 5)->index();
            $table->string('name', 100);
            $table->string('name_normalized', 100)->index();
        });

        Schema::create('reg_villages', function (Blueprint $table) {
            $table->string('code', 13)->primary();
            $table->string('district_code', 8)->index();
            $table->string('name', 100);
            $table->string('name_normalized', 100)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reg_villages');
        Schema::dropIfExists('reg_districts');
        Schema::dropIfExists('reg_regencies');
        Schema::dropIfExists('reg_provinces');
    }
};
