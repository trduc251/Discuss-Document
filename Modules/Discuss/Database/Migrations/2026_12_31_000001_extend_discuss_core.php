<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dsc_channels', function (Blueprint $table) {
            if (! Schema::hasColumn('dsc_channels', 'kind')) {
                $table->string('kind', 20)->default('channel')->after('purpose');
            }
            if (! Schema::hasColumn('dsc_channels', 'avatar_path')) {
                $table->string('avatar_path', 255)->nullable()->after('kind');
            }
            if (! Schema::hasColumn('dsc_channels', 'unit_key')) {
                $table->string('unit_key', 64)->nullable()->after('owner_id');
            }
        });

        Schema::table('dsc_channels', function (Blueprint $table) {
            $table->index(['kind', 'visibility', 'status'], 'idx_dsc_ch_kind_vis_st');
            $table->index(['unit_key', 'visibility', 'status'], 'idx_dsc_ch_unit');
        });

        if (! Schema::hasTable('dsc_direct_pairs')) {
            Schema::create('dsc_direct_pairs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_low_id');
                $table->unsignedBigInteger('user_high_id');
                $table->unsignedBigInteger('channel_id');
                $table->timestamp('created_at');

                $table->unique(['user_low_id', 'user_high_id'], 'uq_dsc_dm_pair');
                $table->foreign('channel_id', 'fk_dsc_dm_ch')
                    ->references('id')->on('dsc_channels')->cascadeOnDelete();
            });
        }

        Schema::table('dsc_channel_members', function (Blueprint $table) {
            if (! Schema::hasColumn('dsc_channel_members', 'last_read_message_id')) {
                $table->unsignedBigInteger('last_read_message_id')->nullable()->after('muted_at');
            }
            if (! Schema::hasColumn('dsc_channel_members', 'muted_until')) {
                $table->timestamp('muted_until')->nullable()->after('last_read_message_id');
            }
        });

        Schema::table('dsc_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('dsc_messages', 'has_attachments')) {
                $table->boolean('has_attachments')->default(false)->after('edit_version');
            }
            if (! Schema::hasColumn('dsc_messages', 'reply_count')) {
                $table->unsignedInteger('reply_count')->default(0)->after('has_attachments');
            }
            if (! Schema::hasColumn('dsc_messages', 'last_reply_at')) {
                $table->timestamp('last_reply_at')->nullable()->after('reply_count');
            }
            if (! Schema::hasColumn('dsc_messages', 'edited_at')) {
                $table->timestamp('edited_at')->nullable()->after('last_reply_at');
            }
            if (! Schema::hasColumn('dsc_messages', 'retracted_by')) {
                $table->unsignedBigInteger('retracted_by')->nullable()->after('edited_at');
            }
        });

        Schema::table('dsc_messages', function (Blueprint $table) {
            $table->index(['channel_id', 'has_attachments', 'id'], 'idx_dsc_msg_ch_att');
            $table->index(['channel_id', 'updated_at'], 'idx_dsc_msg_ch_upd');
        });

        if (! Schema::hasTable('dsc_message_mentions')) {
            Schema::create('dsc_message_mentions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('message_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('created_at');

                $table->unique(['message_id', 'user_id'], 'uq_dsc_mnt_msg_user');
                $table->index('user_id', 'idx_dsc_mnt_user');
                $table->foreign('message_id', 'fk_dsc_mnt_msg')
                    ->references('id')->on('dsc_messages')->cascadeOnDelete();
            });
        }

        Schema::table('dsc_notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('dsc_notifications', 'actor_id')) {
                $table->unsignedBigInteger('actor_id')->nullable()->after('kind');
            }
            if (! Schema::hasColumn('dsc_notifications', 'title')) {
                $table->string('title', 160)->nullable()->after('actor_id');
            }
            if (! Schema::hasColumn('dsc_notifications', 'source_module')) {
                $table->string('source_module', 40)->nullable()->after('title');
            }
            if (! Schema::hasColumn('dsc_notifications', 'external_link')) {
                $table->string('external_link', 255)->nullable()->after('source_module');
            }
        });

        // Portable backfill via Query Builder (SQLite / MySQL / PostgreSQL / SQL Server).
        $msgIdsWithAtt = DB::table('dsc_message_attachments')
            ->select('message_id')
            ->distinct()
            ->pluck('message_id');
        if ($msgIdsWithAtt->isNotEmpty()) {
            foreach ($msgIdsWithAtt->chunk(200) as $chunk) {
                DB::table('dsc_messages')
                    ->whereIn('id', $chunk->all())
                    ->update(['has_attachments' => true]);
            }
        }

        $replyStats = DB::table('dsc_messages')
            ->whereNotNull('reply_to_id')
            ->whereNull('deleted_at')
            ->groupBy('reply_to_id')
            ->selectRaw('reply_to_id, COUNT(*) as cnt, MAX(sent_at) as latest_at')
            ->get();
        foreach ($replyStats as $stat) {
            DB::table('dsc_messages')
                ->where('id', $stat->reply_to_id)
                ->update([
                    'reply_count' => (int) $stat->cnt,
                    'last_reply_at' => $stat->latest_at,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('dsc_notifications', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['external_link', 'source_module', 'title', 'actor_id'],
                fn (string $c) => Schema::hasColumn('dsc_notifications', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('dsc_message_mentions');

        Schema::table('dsc_messages', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_msg_ch_upd');
            $table->dropIndex('idx_dsc_msg_ch_att');
        });

        Schema::table('dsc_messages', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['retracted_by', 'edited_at', 'last_reply_at', 'reply_count', 'has_attachments'],
                fn (string $c) => Schema::hasColumn('dsc_messages', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('dsc_channel_members', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['muted_until', 'last_read_message_id'],
                fn (string $c) => Schema::hasColumn('dsc_channel_members', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('dsc_direct_pairs');

        Schema::table('dsc_channels', function (Blueprint $table) {
            $table->dropIndex('idx_dsc_ch_unit');
            $table->dropIndex('idx_dsc_ch_kind_vis_st');
        });

        Schema::table('dsc_channels', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['unit_key', 'avatar_path', 'kind'],
                fn (string $c) => Schema::hasColumn('dsc_channels', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
