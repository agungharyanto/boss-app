<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.5 (ralat jawaban) — tanda tangan jawaban terakhir (power|none|
 * intentional:short|intentional:long|intentional:duration:N) untuk mendeteksi
 * "jawaban sama diulang" (tanpa balasan) vs "jawaban berbeda" (ralat, jawaban
 * terbaru menang).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_customer_conversations', function (Blueprint $table) {
            $table->string('answer_signature')->nullable()->after('answer');
        });
    }

    public function down(): void
    {
        Schema::table('outage_customer_conversations', function (Blueprint $table) {
            $table->dropColumn('answer_signature');
        });
    }
};
