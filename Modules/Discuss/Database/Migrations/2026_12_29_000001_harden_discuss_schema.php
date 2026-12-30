<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->validateExistingData();

        Schema::table('dsc_channel_members', function (Blueprint $table) {
            $table->index(['channel_id', 'status'], 'idx_dsc_cm_ch_st');
        });

        Schema::table('dsc_messages', function (Blueprint $table) {
            $table->index(['channel_id', 'deleted_at', 'sent_at'], 'idx_dsc_msg_ch_del_sent');
            $table->index('author_id', 'idx_dsc_msg_author');
        });

        Schema::table('dsc_notifications', function (Blueprint $table) {
            $table->index(['channel_id', 'user_id', 'read_at'], 'idx_dsc_ntf_ch_user_read');
        });

        Schema::table('dsc_audit_logs', function (Blueprint $table) {
            $table->index(['actor_id', 'created_at'], 'idx_dsc_aud_actor');
            $table->index('created_at', 'idx_dsc_aud_created');
        });
    }

    public function down(): void
    {
        Schema::table('dsc_audit_logs', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_aud_created');
            $table->dropIndex('idx_dsc_aud_actor');
        });

        Schema::table('dsc_notifications', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_ntf_ch_user_read');
        });

        Schema::table('dsc_messages', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_msg_author');
            $table->dropIndex('idx_dsc_msg_ch_del_sent');
        });

        Schema::table('dsc_channel_members', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_cm_ch_st');
        });
    }

    private function validateExistingData(): void
    {
        $crossChannelReplies = DB::table('dsc_messages as m')
            ->join('dsc_messages as parent', 'parent.id', '=', 'm.reply_to_id')
            ->whereColumn('m.channel_id', '!=', 'parent.channel_id')
            ->pluck('m.id');

        if ($crossChannelReplies->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot harden Discuss schema: cross-channel reply_to_id found on dsc_messages IDs: '
                .$crossChannelReplies->implode(', ')
            );
        }

        $crossChannelAttachments = DB::table('dsc_message_attachments as a')
            ->join('dsc_messages as m', 'm.id', '=', 'a.message_id')
            ->whereColumn('a.channel_id', '!=', 'm.channel_id')
            ->pluck('a.id');

        if ($crossChannelAttachments->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot harden Discuss schema: mismatched channel_id found on dsc_message_attachments IDs: '
                .$crossChannelAttachments->implode(', ')
            );
        }

        $crossChannelDrafts = DB::table('dsc_ai_action_drafts as d')
            ->join('dsc_ai_jobs as j', 'j.id', '=', 'd.ai_job_id')
            ->whereColumn('d.channel_id', '!=', 'j.channel_id')
            ->pluck('d.id');

        if ($crossChannelDrafts->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot harden Discuss schema: mismatched channel_id found on dsc_ai_action_drafts IDs: '
                .$crossChannelDrafts->implode(', ')
            );
        }
    }
};
