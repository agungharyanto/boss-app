<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.7 — threading pesan grup (reply/quote + @mention) pada
 * whatsapp_message_logs.
 *  - gateway_message_id : id pesan yang dikembalikan gateway (StanzaID),
 *    dipakai sbg INDUK reply pesan tiket/alert berikutnya.
 *  - quoted_message_id / quoted_participant / quoted_text : parameter reply
 *    (kosong = pesan polos, kompatibel mundur).
 *  - mentions : json array nomor 62xxx yang di-@mention.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_message_logs', function (Blueprint $table) {
            $table->string('gateway_message_id')->nullable()->after('rendered_content')->index();
            $table->string('quoted_message_id')->nullable()->after('gateway_message_id');
            $table->string('quoted_participant')->nullable()->after('quoted_message_id');
            $table->text('quoted_text')->nullable()->after('quoted_participant');
            $table->json('mentions')->nullable()->after('quoted_text');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_message_logs', function (Blueprint $table) {
            $table->dropColumn(['gateway_message_id', 'quoted_message_id', 'quoted_participant', 'quoted_text', 'mentions']);
        });
    }
};
