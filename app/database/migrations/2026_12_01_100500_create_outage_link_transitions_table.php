<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.1 Outage Engine — log transisi status koneksi (bukan snapshot
 * berkala). Satu baris per perubahan status pelanggan. Di-prune > 30 hari
 * (OutageRetentionService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_link_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->timestamp('occurred_at');
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'occurred_at']);
            $table->index('subscription_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outage_link_transitions');
    }
};
