<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.2 Outage Engine — kolom untuk sweep VLAN 9 berkala + self-check PPPoE.
 * Semua aditif/nullable; baris v0.10.1 yang ada tetap valid (default aman).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_link_states', function (Blueprint $table) {
            // Sweep VLAN 9 berkala (penentu Down).
            $table->timestamp('last_vlan9_up_at')->nullable()->after('vlan9_source');
            $table->unsignedInteger('vlan9_fail_count')->default(0)->after('last_vlan9_up_at');

            // Self-check PPPoE (verifikasi modem segar).
            $table->timestamp('pppoe_verified_at')->nullable()->after('vlan9_fail_count');
            // Ringkasan status modem (TANPA password): connection_status, enable,
            // external_ip, uptime, last_error, path, instance.
            $table->json('pppoe_modem_status')->nullable()->after('pppoe_verified_at');
            // Sumber kebenaran PPPoE terkini: radacct / external / unknown.
            $table->string('pppoe_source', 16)->nullable()->after('pppoe_modem_status');

            // Mesin self-check.
            $table->string('selfcheck_state', 32)->nullable()->after('pppoe_source');
            $table->timestamp('selfcheck_last_attempt_at')->nullable()->after('selfcheck_state');
            $table->unsignedInteger('selfcheck_attempts')->default(0)->after('selfcheck_last_attempt_at');
        });
    }

    public function down(): void
    {
        Schema::table('customer_link_states', function (Blueprint $table) {
            $table->dropColumn([
                'last_vlan9_up_at',
                'vlan9_fail_count',
                'pppoe_verified_at',
                'pppoe_modem_status',
                'pppoe_source',
                'selfcheck_state',
                'selfcheck_last_attempt_at',
                'selfcheck_attempts',
            ]);
        });
    }
};
