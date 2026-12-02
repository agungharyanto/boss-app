<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 PERBAIKAN EVALUATOR 2 — sumber penentuan VLAN 9 terakhir:
 * probe (TCP port CRU/ICMP via WireGuard) | tr069 (connection request
 * GenieACS menjawab) | arp (ARP complete di router) | arp-ping (router).
 * Ditampilkan di kartu Koneksi + tab PPPoE Bermasalah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_link_states', function (Blueprint $table) {
            $table->string('vlan9_source')->nullable()->after('vlan9_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('customer_link_states', function (Blueprint $table) {
            $table->dropColumn('vlan9_source');
        });
    }
};
