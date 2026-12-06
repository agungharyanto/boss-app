<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.4 (perbaikan) — teks notif pelanggan kini dikelola di halaman Template
 * WA Gateway (whatsapp_message_templates), bukan di outage_settings. Hapus 3
 * kolom teks. Mode + batas TETAP di outage_settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->dropColumn([
                'customer_notice_started_text',
                'customer_notice_updated_text',
                'customer_notice_resolved_text',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->text('customer_notice_started_text')->nullable();
            $table->text('customer_notice_updated_text')->nullable();
            $table->text('customer_notice_resolved_text')->nullable();
        });
    }
};
