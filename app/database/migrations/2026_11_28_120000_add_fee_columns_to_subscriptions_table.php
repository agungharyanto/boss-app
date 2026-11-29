<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.27.1 — status + sewa perangkat per langganan.
 *
 * device_ownership default 'loaned' → 527 langganan eksisting otomatis
 * dianggap "dipinjamkan, sewa 0" tanpa migrasi data (keputusan terkunci 5:
 * eksisting tidak ditagih, cukup default kolom). device_monthly_rent baru
 * ditagih di v0.27.2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('device_ownership')->default('loaned');
            $table->decimal('device_monthly_rent', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['device_ownership', 'device_monthly_rent']);
        });
    }
};
