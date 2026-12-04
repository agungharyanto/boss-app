<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.2 Outage Engine — jejak tiap langkah self-check PPPoE (append-only-ish,
 * satu baris per percobaan/langkah). Dipilih tabel tersendiri (bukan menumpang
 * cpe_action_logs) karena mencatat JUGA baris mode=simulasi ("akan …", nol
 * tulis ke perangkat) dan verifikasi pasca-aksi — yang tidak cocok dengan
 * semantik cpe_action_logs (yang khusus mencatat tugas tulis ke perangkat).
 * Saat langkah OTOMATIS benar-benar menulis ke modem, SELAIN baris di sini
 * juga ditulis satu baris cpe_action_logs (parameters.triggered_by =
 * 'outage_selfcheck') lewat jalur yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_selfcheck_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cpe_device_id')->nullable()->constrained()->nullOnDelete();
            // simulasi | otomatis | manual
            $table->string('mode', 16);
            // verify | recreate_wan | repush_credentials | reboot_manual
            $table->string('step', 32);
            // success | failed | simulated | skipped
            $table->string('result', 16);
            $table->text('reason')->nullable();
            // Ringkasan verifikasi pasca-aksi / diagnosis (TANPA password).
            $table->json('verification')->nullable();
            $table->string('genieacs_task_id')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['cpe_device_id', 'created_at']);
            $table->index(['subscription_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_selfcheck_actions');
    }
};
