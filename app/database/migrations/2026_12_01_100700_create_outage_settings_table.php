<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — pengaturan per tenant (satu baris per tenant,
 * pola WorkOrderDispatchSettings::forTenant). Domain Outage dipisah dari
 * settings WO dispatch supaya mandiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('outage_enabled')->default(true);
            $table->unsignedSmallInteger('grace_minutes')->default(4);
            $table->unsignedSmallInteger('mass_min_customers')->default(5);
            $table->unsignedSmallInteger('mass_window_minutes')->default(2);
            $table->unsignedSmallInteger('odp_min_customers')->default(2);
            $table->unsignedSmallInteger('odp_ratio')->default(50); // persen
            $table->unsignedSmallInteger('retention_transition_days')->default(30);
            $table->unsignedSmallInteger('retention_incident_days')->default(180);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_settings');
    }
};
