<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.5 — setelan pertanyaan dua arah ke pelanggan + tiket.
 * Teks pertanyaan TETAP di Template WA Gateway (grup "Gangguan"); kolom di sini
 * hanya ambang/timer (editable di /settings/outage).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->unsignedInteger('inquiry_debounce_minutes')->default(15);
            $table->unsignedInteger('inquiry_reply_timeout_minutes')->default(30);
            $table->unsignedInteger('mass_inquiry_sample_size')->default(10);
            $table->unsignedInteger('mass_power_threshold')->default(2);
            $table->unsignedInteger('followup_extend_minutes')->default(60);
            $table->string('intentional_long_until')->default('21:00');
            $table->unsignedInteger('inquiry_max_help_resend')->default(2);
            $table->unsignedInteger('inquiry_cooldown_hours')->default(24);
            $table->unsignedInteger('test_max_inquiry_per_incident')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->dropColumn([
                'inquiry_debounce_minutes',
                'inquiry_reply_timeout_minutes',
                'mass_inquiry_sample_size',
                'mass_power_threshold',
                'followup_extend_minutes',
                'intentional_long_until',
                'inquiry_max_help_resend',
                'inquiry_cooldown_hours',
                'test_max_inquiry_per_incident',
            ]);
        });
    }
};
