<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive, multi-DBMS compatible migration for Documents lifecycle & performance indexes.
     * Collision-free with 2026_12_29_000002_harden_documents_schema (does NOT recreate
     * idx_doc_ver_creator_req or redundant idx_doc_aud_actor_dt).
     */
    public function up(): void
    {
        Schema::table('doc_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('doc_documents', 'trash_reason')) {
                $table->string('trash_reason', 255)->nullable();
            }
            if (! Schema::hasColumn('doc_documents', 'trashed_at')) {
                $table->timestamp('trashed_at')->nullable();
            }
            if (! Schema::hasColumn('doc_documents', 'retention_reason')) {
                $table->string('retention_reason', 255)->nullable();
            }
            if (! Schema::hasColumn('doc_documents', 'purged_at')) {
                $table->timestamp('purged_at')->nullable();
            }
        });

        Schema::table('doc_documents', function (Blueprint $table) {
            if (! Schema::hasIndex('doc_documents', 'idx_doc_doc_own_st_upd')) {
                $table->index(['owner_id', 'status', 'updated_at'], 'idx_doc_doc_own_st_upd');
            }
            if (! Schema::hasIndex('doc_documents', 'idx_doc_doc_fld_st_upd')) {
                $table->index(['folder_id', 'status', 'updated_at'], 'idx_doc_doc_fld_st_upd');
            }
        });

        Schema::table('doc_folders', function (Blueprint $table) {
            if (! Schema::hasColumn('doc_folders', 'trashed_at')) {
                $table->timestamp('trashed_at')->nullable();
            }
        });

        Schema::table('doc_versions', function (Blueprint $table) {
            if (! Schema::hasColumn('doc_versions', 'line_count')) {
                $table->unsignedInteger('line_count')->nullable();
            }
            if (! Schema::hasColumn('doc_versions', 'warning_flags_json')) {
                $table->json('warning_flags_json')->nullable();
            }
        });

        Schema::table('doc_permissions', function (Blueprint $table) {
            if (! Schema::hasIndex('doc_permissions', 'idx_doc_perm_res_act')) {
                $table->index(['resource_type', 'resource_id', 'revoked_at'], 'idx_doc_perm_res_act');
            }
        });
    }

    public function down(): void
    {
        Schema::table('doc_permissions', function (Blueprint $table) {
            if (Schema::hasIndex('doc_permissions', 'idx_doc_perm_res_act')) {
                $table->dropIndex('idx_doc_perm_res_act');
            }
        });

        Schema::table('doc_versions', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['line_count', 'warning_flags_json'],
                fn (string $col) => Schema::hasColumn('doc_versions', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('doc_folders', function (Blueprint $table) {
            if (Schema::hasColumn('doc_folders', 'trashed_at')) {
                $table->dropColumn('trashed_at');
            }
        });

        Schema::table('doc_documents', function (Blueprint $table) {
            if (Schema::hasIndex('doc_documents', 'idx_doc_doc_own_st_upd')) {
                $table->dropIndex('idx_doc_doc_own_st_upd');
            }
            if (Schema::hasIndex('doc_documents', 'idx_doc_doc_fld_st_upd')) {
                $table->dropIndex('idx_doc_doc_fld_st_upd');
            }
        });

        Schema::table('doc_documents', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['trash_reason', 'trashed_at', 'retention_reason', 'purged_at'],
                fn (string $col) => Schema::hasColumn('doc_documents', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
