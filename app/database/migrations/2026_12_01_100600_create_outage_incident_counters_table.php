<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — counter nomor insiden per tenant yang aman
 * konkurensi: SATU baris per tenant, di-lockForUpdate lalu di-increment
 * (pola NasPortAllocatorService). BUKAN MAX(code)+lockForUpdate (aggregate
 * + FOR UPDATE ditolak PostgreSQL, pelajaran v0.27.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_incident_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_incident_counters');
    }
};
