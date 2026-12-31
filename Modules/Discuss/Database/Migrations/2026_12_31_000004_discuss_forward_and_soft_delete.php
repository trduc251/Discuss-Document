<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dsc_messages')) {
            Schema::table('dsc_messages', function (Blueprint $table): void {
                if (! Schema::hasColumn('dsc_messages', 'forwarded_from_message_id')) {
                    $table->unsignedBigInteger('forwarded_from_message_id')->nullable()->after('reply_to_id');
                }
                if (! Schema::hasColumn('dsc_messages', 'forwarded_from_channel_id')) {
                    $table->unsignedBigInteger('forwarded_from_channel_id')->nullable()->after('forwarded_from_message_id');
                }
                if (! Schema::hasColumn('dsc_messages', 'forwarded_from_author_name')) {
                    $table->string('forwarded_from_author_name', 120)->nullable()->after('forwarded_from_channel_id');
                }
            });

            if (! $this->hasIndex('dsc_messages', 'idx_dsc_msg_forwarded_from')) {
                Schema::table('dsc_messages', function (Blueprint $table): void {
                    $table->index('forwarded_from_message_id', 'idx_dsc_msg_forwarded_from');
                });
            }
        }

        if (Schema::hasTable('dsc_channels')) {
            Schema::table('dsc_channels', function (Blueprint $table): void {
                if (! Schema::hasColumn('dsc_channels', 'deleted_at')) {
                    $table->timestamp('deleted_at')->nullable()->after('archived_by');
                }
                if (! Schema::hasColumn('dsc_channels', 'deleted_by')) {
                    $table->unsignedBigInteger('deleted_by')->nullable()->after('deleted_at');
                }
                if (! Schema::hasColumn('dsc_channels', 'delete_reason')) {
                    $table->string('delete_reason', 255)->nullable()->after('deleted_by');
                }
            });

            if (! $this->hasIndex('dsc_channels', 'idx_dsc_ch_deleted_at')) {
                Schema::table('dsc_channels', function (Blueprint $table): void {
                    $table->index('deleted_at', 'idx_dsc_ch_deleted_at');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dsc_messages')) {
            if ($this->hasIndex('dsc_messages', 'idx_dsc_msg_forwarded_from')) {
                Schema::table('dsc_messages', function (Blueprint $table): void {
                    $table->dropIndex('idx_dsc_msg_forwarded_from');
                });
            }
            $cols = array_values(array_filter(
                ['forwarded_from_message_id', 'forwarded_from_channel_id', 'forwarded_from_author_name'],
                static fn (string $c) => Schema::hasColumn('dsc_messages', $c)
            ));
            if ($cols !== []) {
                Schema::table('dsc_messages', function (Blueprint $table) use ($cols): void {
                    $table->dropColumn($cols);
                });
            }
        }

        if (Schema::hasTable('dsc_channels')) {
            if ($this->hasIndex('dsc_channels', 'idx_dsc_ch_deleted_at')) {
                Schema::table('dsc_channels', function (Blueprint $table): void {
                    $table->dropIndex('idx_dsc_ch_deleted_at');
                });
            }
            $cols = array_values(array_filter(
                ['deleted_at', 'deleted_by', 'delete_reason'],
                static fn (string $c) => Schema::hasColumn('dsc_channels', $c)
            ));
            if ($cols !== []) {
                Schema::table('dsc_channels', function (Blueprint $table) use ($cols): void {
                    $table->dropColumn($cols);
                });
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $idx) {
            if (($idx['name'] ?? '') === $indexName) {
                return true;
            }
        }

        return false;
    }
};
