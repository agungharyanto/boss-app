<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — insiden gangguan. code unik per tenant (format
 * G0001), nomor dari counter per tenant yang aman konkurensi
 * (outage_incident_counters) — BUKAN MAX()+lockForUpdate (ditolak PostgreSQL,
 * pelajaran v0.27.1). verified=false bila berasal dari status "suspect".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code'); // G0001
            $table->string('scope_type'); // customer | vlan | odp | nas
            $table->string('scope_key');
            $table->string('scope_label')->nullable();
            $table->string('status')->default('open'); // open | resolved
            $table->boolean('verified')->default(true);
            $table->unsignedInteger('affected_count')->default(0);
            $table->timestamp('opened_at');
            $table->timestamp('resolved_at')->nullable();
            $table->string('cause')->nullable(); // untuk sub-versi berikut
            $table->timestamp('eta_at')->nullable(); // untuk sub-versi berikut
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'scope_type', 'scope_key', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_incidents');
    }
};
