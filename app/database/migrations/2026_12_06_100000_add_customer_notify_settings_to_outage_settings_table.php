<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.4 — setelan notifikasi gangguan ke PELANGGAN (satu arah).
 * - customer_notify_mode: off | uji | aktif (default uji). "aktif" tetap
 *   diblok gerbang bila Notifikasi Otomatis OFF / Mode Uji ON.
 * - batas per-insiden & per-jam (anti-burst, insiden massal bisa ratusan
 *   anggota — lihat audit v0.10.4).
 * - test_max_per_incident: batas kiriman uji per tahap untuk insiden TEST.
 * - 3 teks per tahap (editable; null = pakai default di OutageSetting).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->string('customer_notify_mode')->default('uji');
            $table->unsignedInteger('customer_notify_max_per_incident')->default(150);
            $table->unsignedInteger('customer_notify_max_per_hour')->default(200);
            $table->unsignedInteger('test_max_per_incident')->default(3);
            $table->text('customer_notice_started_text')->nullable();
            $table->text('customer_notice_updated_text')->nullable();
            $table->text('customer_notice_resolved_text')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->dropColumn([
                'customer_notify_mode',
                'customer_notify_max_per_incident',
                'customer_notify_max_per_hour',
                'test_max_per_incident',
                'customer_notice_started_text',
                'customer_notice_updated_text',
                'customer_notice_resolved_text',
            ]);
        });
    }
};
