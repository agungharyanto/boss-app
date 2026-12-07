<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.5 — tiket gangguan minimal pada outage_incidents.
 * ticket_status: null (tanpa tiket) | open (Terbuka) | in_progress (Ditangani)
 * | done (Selesai). ticket_assigned_user_id nullable (bila penanggung jawab
 * grup tak terpetakan ke user, pakai ticket_assigned_label).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->string('ticket_status')->nullable();
            $table->timestamp('ticket_opened_at')->nullable();
            $table->unsignedBigInteger('ticket_assigned_user_id')->nullable();
            $table->string('ticket_assigned_label')->nullable();
            $table->timestamp('ticket_closed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->dropColumn([
                'ticket_status',
                'ticket_opened_at',
                'ticket_assigned_user_id',
                'ticket_assigned_label',
                'ticket_closed_at',
            ]);
        });
    }
};
