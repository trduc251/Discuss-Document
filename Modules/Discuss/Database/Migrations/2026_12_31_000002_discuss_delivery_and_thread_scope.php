<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dsc_messages', function (Blueprint $table) {
            $table->char('request_fingerprint', 64)->nullable();
            $table->index(['channel_id', 'id'], 'idx_dsc_msg_channel_cursor');
            $table->index(['channel_id', 'status', 'id'], 'idx_dsc_msg_status_cursor');
        });
        Schema::table('dsc_ai_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('thread_root_id')->nullable();
            $table->index(['channel_id', 'requested_by', 'thread_root_id'], 'idx_dsc_ai_viewer_thread');
        });

        // Older HTML sends could omit this flag even when an attachment was persisted.
        DB::table('dsc_messages')->where('has_attachments', false)
            ->whereIn('id', DB::table('dsc_message_attachments')->select('message_id'))
            ->update(['has_attachments' => true]);
    }

    public function down(): void
    {
        Schema::table('dsc_ai_jobs', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_ai_viewer_thread');
            $table->dropColumn('thread_root_id');
        });
        Schema::table('dsc_messages', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_msg_channel_cursor');
            $table->dropIndex('idx_dsc_msg_status_cursor');
            $table->dropColumn('request_fingerprint');
        });
    }
};
