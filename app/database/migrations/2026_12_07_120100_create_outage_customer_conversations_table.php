<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.5 — percakapan dua arah dengan pelanggan terdampak gangguan.
 * Satu baris per (insiden, pelanggan) yang pernah DITANYA. recipient_phone =
 * penerima efektif ternormalisasi (nomor pelanggan untuk mode aktif; nomor uji
 * untuk insiden TEST) — dipakai memetakan balasan masuk ke percakapan terbuka.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_customer_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('incident_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('recipient_phone'); // ternormalisasi (62...)
            $table->boolean('is_test')->default(false);
            // asked | awaiting_followup | answered_waiting | closed | expired
            $table->string('state')->default('asked');
            // power | intentional | none | unknown | null
            $table->string('answer')->nullable();
            $table->timestamp('eta_at')->nullable();
            $table->timestamp('asked_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('followup_sent_at')->nullable();
            $table->unsignedInteger('help_sent_count')->default(0);
            $table->boolean('ticket_triggered')->default(false);
            $table->string('closed_reason')->nullable();
            $table->timestamps();

            // Mencari percakapan terbuka terbaru per nomor pengirim.
            $table->index(['recipient_phone', 'state']);
            $table->index(['tenant_id', 'state']);
            $table->index(['incident_id']);
            $table->index(['customer_id', 'asked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_customer_conversations');
    }
};
