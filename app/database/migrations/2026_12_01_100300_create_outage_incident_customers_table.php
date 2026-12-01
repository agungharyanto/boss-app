<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — pelanggan terdampak per insiden. unique
 * (incident_id, subscription_id) mencegah baris ganda saat evaluator
 * dijalankan berulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_incident_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('outage_incidents')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->timestamp('down_at')->nullable();
            $table->timestamp('recovered_at')->nullable();
            $table->timestamps();

            $table->unique(['incident_id', 'subscription_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_incident_customers');
    }
};
