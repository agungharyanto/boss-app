<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.29.3 (perbaikan uji live 2.5) — permintaan ganti WiFi via bot pelanggan
 * yang GAGAL diterapkan otomatis diteruskan ke teknisi untuk dikerjakan MANUAL.
 * Baris ini menyimpan detail permintaan (termasuk password baru TERENKRIPSI)
 * supaya teknisi bisa membukanya di halaman Detail CPE (izin cpe_devices.manage).
 * new_secret di-redact (di-null) setelah ditandai selesai ATAU 7 hari
 * (cpe:prune-wifi-manual-requests). SSID bukan rahasia → new_ssid plaintext.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpe_wifi_manual_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('cpe_device_id')->constrained('cpe_devices')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('phone');
            $table->string('action'); // ssid | password
            $table->json('bands');
            $table->string('new_ssid')->nullable();
            $table->text('new_secret')->nullable(); // password baru, cast 'encrypted'
            $table->string('fail_reason')->nullable();
            $table->string('status')->default('pending')->index(); // pending | done
            $table->timestamp('secret_redacted_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpe_wifi_manual_requests');
    }
};
