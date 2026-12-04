<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.2 Outage Engine — pengaturan sweep VLAN 9 + mode self-check per tenant.
 * selfcheck_mode default 'simulasi' (bukan 'otomatis') — menyalakan Otomatis
 * adalah keputusan sadar Agung setelah meninjau daftar simulasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->unsignedInteger('vlan9_sweep_minutes')->default(5)->after('grace_minutes');
            $table->unsignedInteger('cr_timeout_seconds')->default(10)->after('vlan9_sweep_minutes');
            // off | simulasi | otomatis
            $table->string('selfcheck_mode', 16)->default('simulasi')->after('cr_timeout_seconds');
            $table->unsignedInteger('selfcheck_max_per_hour')->default(10)->after('selfcheck_mode');
            $table->unsignedInteger('selfcheck_cooldown_hours')->default(6)->after('selfcheck_max_per_hour');
            $table->unsignedInteger('selfcheck_verify_after_minutes')->default(3)->after('selfcheck_cooldown_hours');
        });
    }

    public function down(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->dropColumn([
                'vlan9_sweep_minutes',
                'cr_timeout_seconds',
                'selfcheck_mode',
                'selfcheck_max_per_hour',
                'selfcheck_cooldown_hours',
                'selfcheck_verify_after_minutes',
            ]);
        });
    }
};
