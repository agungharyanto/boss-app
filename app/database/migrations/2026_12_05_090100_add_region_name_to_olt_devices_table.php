<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.3 — "Nama Wilayah" OLT (ramah pelanggan) untuk label lokasi insiden.
 * Nama OLT (`name`) sering berupa hostname (mis. c300.kaliwungu.bajastu.id)
 * yang tidak enak dibaca + dijadikan link oleh WhatsApp; region_name diisi
 * admin lewat UI dan dipakai sebagai wilayah di pesan grup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_devices', function (Blueprint $table) {
            $table->string('region_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('olt_devices', function (Blueprint $table) {
            $table->dropColumn('region_name');
        });
    }
};
