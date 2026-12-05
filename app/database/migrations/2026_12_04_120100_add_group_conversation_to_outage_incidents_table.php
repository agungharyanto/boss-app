<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.10.3 — state percakapan grup teknisi pada insiden massal.
 * group_state: none|asked|working|awaiting_done|done_reported|resolved|no_answer
 * (lihat App\Enums\OutageGroupState). group_message_id/group_poll_id = anchor
 * (id pesan/poll alert di WhatsApp) untuk mencocokkan reply/vote. group_answered_by
 * = json identitas penjawab (nomor/LID/push_name + teknisi/user bila terpetakan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->string('group_state')->default('none')->after('eta_at');
            $table->timestamp('group_asked_at')->nullable()->after('group_state');
            $table->string('group_message_id')->nullable()->after('group_asked_at');
            $table->string('group_poll_id')->nullable()->after('group_message_id');
            $table->json('group_answered_by')->nullable()->after('group_poll_id');
            $table->timestamp('reminder_sent_at')->nullable()->after('group_answered_by');
            $table->unsignedSmallInteger('group_messages_sent')->default(0)->after('reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('outage_incidents', function (Blueprint $table) {
            $table->dropColumn([
                'group_state',
                'group_asked_at',
                'group_message_id',
                'group_poll_id',
                'group_answered_by',
                'reminder_sent_at',
                'group_messages_sent',
            ]);
        });
    }
};
