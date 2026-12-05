<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.3 — dua kolom aditif pada outage_incidents:
 *  - held: insiden UJI yang ditahan (tidak di-resolve otomatis oleh
 *    IncidentCorrelator), supaya Agung sempat menguji vote/T-5/SELESAI dari
 *    HP sebelum percakapan ditutup. Hanya diisi oleh outage:test-group-alert.
 *  - location_odp_ids: daftar id ODP yang dipakai IncidentLocationService
 *    untuk label + link Maps + halaman peta. Diisi insiden UJI (ODP contoh)
 *    dan — ke depan, saat linkage pelanggan↔ODP terisi — korelasi nyata.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->boolean('held')->default(false)->after('verified');
            $table->json('location_odp_ids')->nullable()->after('scope_label');
        });
    }

    public function down(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->dropColumn(['held', 'location_odp_ids']);
        });
    }
};
