<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — MAC manajemen VLAN 9 (TR-069) yang dipelajari
 * MgmtMacLearner dari pencocokan IP CRU GenieACS ke lease bound router.
 * cpe_devices sebelumnya tak punya kolom MAC sama sekali (identitas device
 * = genieacs_device_id + serial_number). mgmt_mac dipakai untuk mencari
 * lease/IP terkini saat IP CRU basi (lease TR-069 hanya 30 menit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cpe_devices', function (Blueprint $table) {
            $table->string('mgmt_mac')->nullable()->index();
            $table->timestamp('mgmt_mac_learned_at')->nullable();
            $table->string('mgmt_ip_last')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cpe_devices', function (Blueprint $table) {
            $table->dropColumn(['mgmt_mac', 'mgmt_mac_learned_at', 'mgmt_ip_last']);
        });
    }
};
