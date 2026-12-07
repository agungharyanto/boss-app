<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.4 — jejak notifikasi gangguan per pelanggan per tahap (dedup + audit).
 * Satu baris per (incident, customer, stage, eta_at-versi). decision:
 * sent | simulated | skipped. eta_at = versi ETA saat tahap ini (null untuk
 * resolved; dedup resolved ditangani di service).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_customer_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('outage_incidents')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('stage'); // started | updated | resolved
            $table->timestamp('eta_at')->nullable();
            $table->string('decision'); // sent | simulated | skipped
            $table->string('reason')->nullable();
            $table->boolean('is_test')->default(false);
            $table->foreignId('whatsapp_message_log_id')->nullable()->constrained('whatsapp_message_logs')->nullOnDelete();
            $table->timestamps();

            $table->unique(['incident_id', 'customer_id', 'stage', 'eta_at'], 'outage_cust_notif_unique');
            $table->index(['incident_id', 'stage']);
            $table->index(['customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_customer_notifications');
    }
};
