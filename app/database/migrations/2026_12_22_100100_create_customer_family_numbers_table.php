<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.29.3 — "Nomor keluarga" pelanggan (maks 3 per pelanggan, ditegakkan di
 * CustomerFamilyNumberService, bukan DB). SENGAJA tabel terpisah, BUKAN kolom
 * JSON di `customers` seperti frasa singkat "kolom baru" di brief — alasan:
 * keunikan GLOBAL (nomor keluarga harus unik terhadap SEMUA nomor utama
 * `customers.phone_number` DAN nomor keluarga lain) hanya bisa ditegakkan rapi
 * + di-index dengan satu baris per nomor, dan `resolveCustomerId` bot perlu
 * lookup cepat "nomor ini milik pelanggan mana" tanpa membongkar JSON.
 * `phone_number` sudah dinormalisasi `62...` (WhatsappPhone::normalize) oleh
 * service sebelum insert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_family_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            // Dinormalisasi 62... Unik global antar-nomor-keluarga; keunikan
            // terhadap customers.phone_number ditegakkan di service (tak bisa
            // FK/unique lintas-tabel secara langsung).
            $table->string('phone_number');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('phone_number');
            $table->index(['tenant_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_family_numbers');
    }
};
