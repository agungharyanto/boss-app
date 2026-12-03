<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — timeline gaya percakapan ("tiket teks", kelak
 * diserap Ticketing v0.15). Satu baris per kejadian: opened, customer_down,
 * customer_recovered, vlan9_check, escalated, note, resolved, ...
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_incident_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('outage_incidents')->cascadeOnDelete();
            $table->timestamp('occurred_at');
            $table->string('actor_type'); // system | admin | technician | customer
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind');
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['incident_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_incident_events');
    }
};
