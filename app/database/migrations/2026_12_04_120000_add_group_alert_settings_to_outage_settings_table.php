<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.3 — pengaturan alert grup gangguan per tenant. group_alert_enabled
 * default FALSE (saklar mati sampai Agung nyalakan). Grup tujuan sendiri
 * disimpan di whatsapp_group_routes (kategori outage_group_alert), bukan di
 * sini — konsisten dengan routing kategori lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->boolean('group_alert_enabled')->default(false)->after('odp_ratio');
            $table->unsignedSmallInteger('group_answer_timeout_minutes')->default(10)->after('group_alert_enabled');
            $table->unsignedSmallInteger('group_pre_eta_reminder_minutes')->default(5)->after('group_answer_timeout_minutes');
            $table->unsignedSmallInteger('group_max_messages_per_incident')->default(8)->after('group_pre_eta_reminder_minutes');
            $table->unsignedSmallInteger('group_max_messages_per_hour')->default(20)->after('group_max_messages_per_incident');
            // Baseline: hanya insiden yang dibuka >= waktu ini yang di-alert
            // (insiden lama = baseline, tidak di-alert). Diset now() saat saklar
            // group_alert_enabled OFF->ON.
            $table->timestamp('group_alert_baseline_at')->nullable()->after('group_max_messages_per_hour');
        });
    }

    public function down(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->dropColumn([
                'group_alert_enabled',
                'group_answer_timeout_minutes',
                'group_pre_eta_reminder_minutes',
                'group_max_messages_per_incident',
                'group_max_messages_per_hour',
                'group_alert_baseline_at',
            ]);
        });
    }
};
