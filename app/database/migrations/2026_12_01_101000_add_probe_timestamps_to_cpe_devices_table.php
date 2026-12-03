<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 PERBAIKAN EVALUATOR — profil probe VLAN 9 per CPE. Diisi oleh
 * LinkStatusEvaluator saat /net/probe (olt-sidecar) menjawab: sebuah CPE
 * yang PERNAH menjawab probe (ICMP/TCP) tapi kini diam tetap dicek ke
 * router (ARP/arp-ping) sebelum dinyatakan down — mencegah false-down
 * untuk modem yang hanya sesaat tak menjawab probe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cpe_devices', function (Blueprint $table) {
            $table->timestamp('probe_icmp_ok_at')->nullable()->after('mgmt_ip_last');
            $table->timestamp('probe_tcp_ok_at')->nullable()->after('probe_icmp_ok_at');
        });
    }

    public function down(): void
    {
        Schema::table('cpe_devices', function (Blueprint $table) {
            $table->dropColumn(['probe_icmp_ok_at', 'probe_tcp_ok_at']);
        });
    }
};
