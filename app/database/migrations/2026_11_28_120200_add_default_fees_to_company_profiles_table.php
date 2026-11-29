<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.27.1 — biaya default pengisi awal form pelanggan baru, per tenant
 * (disimpan di company_profiles, pola v0.19.1). Nilai ini HANYA pengisi awal
 * form; setelah tersimpan di langganan tidak terhubung lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_profiles', function (Blueprint $table) {
            $table->decimal('default_setup_fee', 12, 2)->default(0);
            $table->decimal('default_device_monthly_rent', 12, 2)->default(0);
            $table->decimal('default_device_purchase_price', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('company_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'default_setup_fee',
                'default_device_monthly_rent',
                'default_device_purchase_price',
            ]);
        });
    }
};
