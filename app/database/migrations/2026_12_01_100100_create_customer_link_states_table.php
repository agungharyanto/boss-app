<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — SATU baris per subscription (upsert, bukan deret
 * waktu): status koneksi terkini hasil LinkStatusEvaluator. Riwayat transisi
 * ada di outage_link_transitions terpisah.
 *
 * current_incident_id sengaja kolom nullable + index TANPA FK constraint —
 * menghindari ketergantungan urutan migrasi melingkar dengan
 * outage_incidents; aplikasi yang menull-kannya saat insiden resolved/di-prune.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_link_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pppoe_username')->nullable();
            $table->boolean('pppoe_up')->nullable();
            $table->timestamp('pppoe_changed_at')->nullable();
            $table->string('last_terminate_cause')->nullable();
            $table->string('nas_ip')->nullable();
            $table->string('nas_port_id')->nullable();
            $table->string('vlan9_state')->default('unknown'); // up | down | unknown
            $table->timestamp('vlan9_checked_at')->nullable();
            $table->string('status')->default('unmonitored'); // online|checking|pppoe_issue|down|suspect|unmonitored
            $table->timestamp('status_since')->nullable();
            $table->timestamp('down_detected_at')->nullable();
            $table->unsignedBigInteger('current_incident_id')->nullable()->index();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'nas_port_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_link_states');
    }
};
