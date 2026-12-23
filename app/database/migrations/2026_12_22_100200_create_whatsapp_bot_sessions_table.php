<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.29.3 — sesi percakapan bot WhatsApp pelanggan. TABEL SENDIRI (bukan Redis
 * seperti WhatsappConversationStateService) — brief mewajibkan "sesi di tabel
 * sendiri" dengan kedaluwarsa + jeda_sampai + retensi harian (hapus > 30 hari).
 *
 * SATU baris per (tenant_id, phone_number): state percakapan aktif + jeda CS.
 *  - `state`/`context`/`expires_at` = percakapan aktif. Idle 15 menit → sesi
 *    dianggap berakhir (expires_at lewat); pesan berikutnya mulai dari menu
 *    lagi, state di-reset. Baris TIDAK dihapus saat idle (jeda bisa masih
 *    berlaku) — hanya di-reset.
 *  - `paused_until` = jeda bot (mis. setelah serah ke CS / staf membalas
 *    manual). Hidup LEBIH LAMA dari idle 15 menit — karena itu disimpan di
 *    kolom terpisah, tidak hilang saat state di-reset.
 *
 * Retensi (whatsapp:prune-bot-sessions, harian): hapus baris yang sudah lama
 * tak aktif (updated_at < 30 hari lalu) DAN jedanya sudah lewat/tak ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_bot_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('phone_number'); // dinormalisasi 62...
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paused_until')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'phone_number']);
            $table->index('expires_at');
            $table->index('paused_until');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_bot_sessions');
    }
};
