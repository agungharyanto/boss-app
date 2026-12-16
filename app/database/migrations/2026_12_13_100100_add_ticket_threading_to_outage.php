<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.7 — threading tiket/insiden + ringkasan massal.
 *  - outage_ticket_digests : SATU pesan ringkasan (K4) yang menjadi INDUK
 *    reply beberapa tiket sekaligus (> ticket_digest_threshold dlm window).
 *  - outage_incidents.ticket_message_id : id pesan tiket pertama (induk reply
 *    semua pesan tentang tiket itu).
 *  - outage_incidents.ticket_assignees : json teknisi tertugas (K2).
 *  - outage_incidents.ticket_digest_id : bila tiket tergabung ke ringkasan,
 *    induknya = digest (bukan ticket_message_id sendiri).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outage_ticket_digests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            // Kirim teks async → id gateway dipanen dari log; message_log_id =
            // whatsapp_message_logs.id (sinkron), group_message_id diisi saat
            // log sudah ter-kirim (gateway_message_id).
            $table->unsignedBigInteger('message_log_id')->nullable();
            $table->string('group_message_id')->nullable(); // id pesan ringkasan (induk reply)
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::table('outage_settings', function (Blueprint $table) {
            // K4 — > threshold tiket baru dalam window menit → ringkasan massal.
            $table->unsignedSmallInteger('ticket_digest_threshold')->default(5);
            $table->unsignedSmallInteger('ticket_digest_window_minutes')->default(5);
        });

        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->string('ticket_message_id')->nullable()->after('ticket_assigned_label');
            // log pesan tiket pertama (sinkron) — gateway_message_id-nya dipanen
            // jadi ticket_message_id saat sudah terkirim.
            $table->unsignedBigInteger('ticket_message_log_id')->nullable()->after('ticket_message_id');
            $table->json('ticket_assignees')->nullable()->after('ticket_message_log_id');
            $table->foreignId('ticket_digest_id')->nullable()->after('ticket_assignees')->constrained('outage_ticket_digests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ticket_digest_id');
            $table->dropColumn(['ticket_message_id', 'ticket_message_log_id', 'ticket_assignees']);
        });
        Schema::table('outage_settings', function (Blueprint $table) {
            $table->dropColumn(['ticket_digest_threshold', 'ticket_digest_window_minutes']);
        });
        Schema::dropIfExists('outage_ticket_digests');
    }
};
