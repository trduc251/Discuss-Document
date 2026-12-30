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

        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('doc_folders', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_scope_id')->default(0)->after('parent_id');
        });

        DB::table('doc_folders')->update([
            'parent_scope_id' => DB::raw('COALESCE(parent_id, 0)'),
        ]);

        Schema::table('doc_folders', function (Blueprint $table) use ($isSqlite) {
            $table->dropForeign($isSqlite ? ['parent_id'] : 'fk_doc_fld_parent');
            $table->dropUnique('uq_doc_fld_par_name');

            $table->foreign('parent_id', 'fk_doc_fld_parent')
                ->references('id')
                ->on('doc_folders')
                ->restrictOnDelete();
            $table->unique(['owner_id', 'parent_scope_id', 'name'], 'uq_doc_fld_own_par_name');
        });

        Schema::table('doc_documents', function (Blueprint $table) {
            $table->index('current_version_id', 'idx_doc_doc_cur_ver');
            $table->foreign('current_version_id', 'fk_doc_doc_cur_ver')
                ->references('id')
                ->on('doc_versions')
                ->nullOnDelete();
        });

        Schema::table('doc_versions', function (Blueprint $table) {
            $table->index(['created_by', 'client_req_id'], 'idx_doc_ver_creator_req');
        });

        Schema::table('doc_metadata_values', function (Blueprint $table) {
            $table->index('ai_suggestion_id', 'idx_doc_meta_ais');
            $table->foreign('ai_suggestion_id', 'fk_doc_meta_ais')
                ->references('id')
                ->on('doc_ai_suggestions')
                ->nullOnDelete();
            $table->unique(['version_id', 'schema_id', 'field_key'], 'uq_doc_meta_ver_sch_fld');
        });

        Schema::table('doc_audit_logs', function (Blueprint $table) {
            $table->index(['actor_id', 'created_at'], 'idx_doc_aud_actor');
            $table->index('created_at', 'idx_doc_aud_created');
        });
    }

    public function down(): void
    {
        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('doc_audit_logs', function (Blueprint $table) {
            $table->dropIndex('idx_doc_aud_created');
            $table->dropIndex('idx_doc_aud_actor');
        });

        Schema::table('doc_metadata_values', function (Blueprint $table) use ($isSqlite) {
            $table->dropUnique('uq_doc_meta_ver_sch_fld');
            $table->dropForeign($isSqlite ? ['ai_suggestion_id'] : 'fk_doc_meta_ais');
            $table->dropIndex('idx_doc_meta_ais');
        });

        Schema::table('doc_versions', function (Blueprint $table) {
            $table->dropIndex('idx_doc_ver_creator_req');
        });

        Schema::table('doc_documents', function (Blueprint $table) use ($isSqlite) {
            $table->dropForeign($isSqlite ? ['current_version_id'] : 'fk_doc_doc_cur_ver');
            $table->dropIndex('idx_doc_doc_cur_ver');
        });

        Schema::table('doc_folders', function (Blueprint $table) use ($isSqlite) {
            $table->dropUnique('uq_doc_fld_own_par_name');
            $table->dropForeign($isSqlite ? ['parent_id'] : 'fk_doc_fld_parent');
            $table->dropColumn('parent_scope_id');

            $table->foreign('parent_id', 'fk_doc_fld_parent')
                ->references('id')
                ->on('doc_folders')
                ->nullOnDelete();
            $table->unique(['parent_id', 'name'], 'uq_doc_fld_par_name');
        });
    }

    private function validateExistingData(): void
    {
        $selfParent = DB::table('doc_folders')
            ->whereColumn('parent_id', 'id')
            ->pluck('id');

        if ($selfParent->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot harden Documents schema: self-referencing doc_folders IDs: '
                .$selfParent->implode(', ')
            );
        }

        $danglingParents = DB::table('doc_folders as child')
            ->leftJoin('doc_folders as parent', 'parent.id', '=', 'child.parent_id')
            ->whereNotNull('child.parent_id')
            ->whereNull('parent.id')
            ->pluck('child.id');

        if ($danglingParents->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot harden Documents schema: dangling parent_id on doc_folders IDs: '
                .$danglingParents->implode(', ')
            );
        }

        $duplicateFolders = DB::table('doc_folders')
            ->select('owner_id', DB::raw('COALESCE(parent_id, 0) as parent_scope_id'), 'name')
            ->groupBy('owner_id', DB::raw('COALESCE(parent_id, 0)'), 'name')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicateFolders->isNotEmpty()) {
            $details = $duplicateFolders
                ->map(fn ($row) => "owner={$row->owner_id},parent_scope={$row->parent_scope_id},name={$row->name}")
                ->implode('; ');

            throw new \RuntimeException(
                'Cannot harden Documents schema: duplicate folder names within owner/parent scope: '.$details
            );
        }

        $badCurrentVersions = DB::table('doc_documents as d')
            ->leftJoin('doc_versions as v', 'v.id', '=', 'd.current_version_id')
            ->whereNotNull('d.current_version_id')
            ->where(function ($query) {
                $query->whereNull('v.id')
                    ->orWhereColumn('v.document_id', '!=', 'd.id');
            })
            ->pluck('d.id');

        if ($badCurrentVersions->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot harden Documents schema: invalid current_version_id on doc_documents IDs: '
                .$badCurrentVersions->implode(', ')
            );
        }

        $badSuggestions = DB::table('doc_metadata_values as m')
            ->leftJoin('doc_ai_suggestions as s', 's.id', '=', 'm.ai_suggestion_id')
            ->whereNotNull('m.ai_suggestion_id')
            ->whereNull('s.id')
            ->pluck('m.id');

        if ($badSuggestions->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot harden Documents schema: dangling ai_suggestion_id on doc_metadata_values IDs: '
                .$badSuggestions->implode(', ')
            );
        }

        $duplicateMeta = DB::table('doc_metadata_values')
            ->select('version_id', 'schema_id', 'field_key')
            ->groupBy('version_id', 'schema_id', 'field_key')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicateMeta->isNotEmpty()) {
            $details = $duplicateMeta
                ->map(fn ($row) => "version={$row->version_id},schema={$row->schema_id},field={$row->field_key}")
                ->implode('; ');

            throw new \RuntimeException(
                'Cannot harden Documents schema: duplicate metadata values found: '.$details
            );
        }
    }
};
