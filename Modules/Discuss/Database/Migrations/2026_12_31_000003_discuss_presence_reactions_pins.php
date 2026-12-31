<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dsc_message_reactions')) {
            Schema::create('dsc_message_reactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('dsc_messages')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('emoji', 16);
                $table->timestamp('created_at')->nullable();

                $table->unique(['message_id', 'user_id', 'emoji'], 'uq_dsc_msg_react');
                $table->index(['message_id'], 'idx_dsc_msg_react_msg');
            });
        }

        Schema::table('dsc_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('dsc_messages', 'pinned_at')) {
                $table->timestamp('pinned_at')->nullable()->after('retracted_by');
            }
            if (! Schema::hasColumn('dsc_messages', 'pinned_by')) {
                $table->foreignId('pinned_by')->nullable()->after('pinned_at')->constrained('users')->nullOnDelete();
            }
        });

        if (! Schema::hasIndex('dsc_messages', 'idx_dsc_msg_channel_pinned')) {
            Schema::table('dsc_messages', function (Blueprint $table) {
                $table->index(['channel_id', 'pinned_at'], 'idx_dsc_msg_channel_pinned');
            });
        }

        Schema::table('dsc_channel_members', function (Blueprint $table) {
            if (! Schema::hasColumn('dsc_channel_members', 'last_seen_at')) {
                $table->timestamp('last_seen_at')->nullable()->after('last_read_message_id');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('dsc_channel_members') && Schema::hasColumn('dsc_channel_members', 'last_seen_at')) {
            Schema::table('dsc_channel_members', function (Blueprint $table) {
                $table->dropColumn('last_seen_at');
            });
        }

        if (Schema::hasTable('dsc_messages')) {
            if (Schema::hasIndex('dsc_messages', 'idx_dsc_msg_channel_pinned')) {
                Schema::table('dsc_messages', function (Blueprint $table) {
                    $table->dropIndex('idx_dsc_msg_channel_pinned');
                });
            }
            if (Schema::hasColumn('dsc_messages', 'pinned_by')) {
                Schema::table('dsc_messages', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('pinned_by');
                });
            }
            if (Schema::hasColumn('dsc_messages', 'pinned_at')) {
                Schema::table('dsc_messages', function (Blueprint $table) {
                    $table->dropColumn('pinned_at');
                });
            }
        }

        Schema::dropIfExists('dsc_message_reactions');
    }
};
