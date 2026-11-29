<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.27.1 — tagihan sekali bayar TERTUNDA (biaya instalasi, pembelian
 * perangkat). Belum ditagih ke invoice sampai v0.27.2. Pola scoping ikut
 * tabel ANAK billing (invoice_line_items): tenant_id + BelongsToTenant saja,
 * reseller di-scope lewat parent subscription (tak ada kolom reseller_id).
 *
 * Unik (subscription_id, type) → maksimal 1 baris per jenis per langganan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // setup_fee | device_purchase
            $table->string('description')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status')->default('pending'); // pending | billed | settled_externally | cancelled
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('billed_at')->nullable();
            $table->timestamps();

            $table->unique(['subscription_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_charges');
    }
};
