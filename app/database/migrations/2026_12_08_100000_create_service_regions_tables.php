<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.6 — master "Wilayah Layanan" per tenant + desa/kelurahan yang di-cover.
 * Satu desa (ternormalisasi) hanya boleh milik SATU wilayah per tenant
 * (unique(tenant_id, village_name_normalized)). district_name opsional untuk
 * "cover kecamatan utuh".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_regions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
            $table->index('tenant_id');
        });

        Schema::create('service_region_villages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreignId('service_region_id')->constrained()->cascadeOnDelete();
            $table->string('village_name');
            $table->string('village_name_normalized');
            $table->string('district_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'village_name_normalized']);
            $table->index('service_region_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_region_villages');
        Schema::dropIfExists('service_regions');
    }
};
