<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.3 — pelacakan vote per-pemilih (deteksi ganti pilihan / idempoten) +
 * penanda notifikasi pelanggan (titik kait v0.10.4: perubahan vote tidak boleh
 * membalik arah setelah pelanggan diberi tahu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->json('group_votes')->nullable();
            $table->timestamp('customer_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->dropColumn(['group_votes', 'customer_notified_at']);
        });
    }
};
