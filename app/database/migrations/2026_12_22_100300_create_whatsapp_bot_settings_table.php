<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.29.3 — pengaturan bot WhatsApp pelanggan per tenant (pola singleton-per-
 * tenant seperti WorkOrderDispatchSettings). Default: bot MATI sampai rilis.
 *
 *  - `enabled`            : saklar bot ON/OFF.
 *  - `allowed_numbers`    : daftar nomor (dinormalisasi 62...) yang BOLEH
 *                           dilayani bot. Mode uji: bot HANYA menjawab nomor
 *                           di daftar ini; nomor lain → perilaku lama (bot
 *                           diam). Default [] → setelah rilis diisi nomor uji.
 *  - `cs_pause_minutes`   : durasi jeda bot per nomor setelah serah ke CS /
 *                           staf membalas manual (default 120 = 2 jam).
 *  - `ssid_daily_limit`   : maks ganti SSID per pelanggan per hari (WIB).
 *  - `password_daily_limit`: maks ganti password per pelanggan per hari (WIB).
 *  - `idle_minutes`       : idle percakapan → sesi berakhir (default 15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_bot_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->json('allowed_numbers')->nullable();
            $table->unsignedSmallInteger('cs_pause_minutes')->default(120);
            $table->unsignedTinyInteger('ssid_daily_limit')->default(1);
            $table->unsignedTinyInteger('password_daily_limit')->default(1);
            $table->unsignedSmallInteger('idle_minutes')->default(15);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_bot_settings');
    }
};
