<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Multi-DBMS compatible schema for Documents module (SQLite / MySQL / PgSQL / SQL Server).
     * - No DB-level ENUM columns (string + PHP Backed Enum).
     * - Explicit index & FK names < 64 chars.
     * - users.id uses unsignedBigInteger (pending FK confirmation from ERP.Core).
     */
    public function up(): void
    {
        Schema::create('doc_folders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique('uq_doc_fld_code');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 180);
            $table->string('visibility', 20)->default('restricted');
            $table->boolean('inherit_acl')->default(true);
            $table->unsignedBigInteger('owner_id');
            $table->string('status', 20)->default('active');
            $table->unsignedSmallInteger('depth')->default(0);
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamps();

            $table->foreign('parent_id', 'fk_doc_fld_parent')->references('id')->on('doc_folders')->nullOnDelete();
            $table->unique(['parent_id', 'name'], 'uq_doc_fld_par_name');
            $table->index('parent_id', 'idx_doc_fld_parent');
            $table->index(['owner_id', 'status'], 'idx_doc_fld_owner_st');
        });

        Schema::create('doc_documents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique('uq_doc_doc_code');
            $table->unsignedBigInteger('folder_id');
            $table->string('title', 255);
            $table->string('doc_type_code', 64)->nullable();
            $table->string('visibility', 20)->default('inherit');
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->boolean('retention_hold')->default(false);
            $table->unsignedBigInteger('owner_id');
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('folder_id', 'fk_doc_doc_fld')->references('id')->on('doc_folders')->restrictOnDelete();
            $table->index(['folder_id', 'status'], 'idx_doc_doc_fld_st');
            $table->index('doc_type_code', 'idx_doc_doc_type');
            $table->index('owner_id', 'idx_doc_doc_owner');
        });

        Schema::create('doc_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedInteger('version_no');
            $table->string('original_filename', 255);
            $table->string('storage_path', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('storage_status', 24)->default('receiving');
            $table->string('render_status', 24)->default('pending');
            $table->string('parser_version', 32)->nullable();
            $table->string('markdown_path', 255)->nullable();
            $table->text('render_error')->nullable();
            $table->string('change_note', 500)->nullable();
            $table->string('client_req_id', 80);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');

            $table->foreign('document_id', 'fk_doc_ver_doc')->references('id')->on('doc_documents')->cascadeOnDelete();
            $table->unique(['document_id', 'version_no'], 'uq_doc_ver_doc_no');
            $table->unique(['document_id', 'client_req_id'], 'uq_doc_ver_req');
            $table->index('sha256', 'idx_doc_ver_sha');
            $table->index('render_status', 'idx_doc_ver_render');
        });

        Schema::create('doc_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('resource_type', 20);
            $table->unsignedBigInteger('resource_id');
            $table->string('subject_type', 20);
            $table->string('subject_id', 64);
            $table->json('actions_json');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('granted_by');
            $table->timestamps();

            $table->unique(['resource_type', 'resource_id', 'subject_type', 'subject_id'], 'uq_doc_perm_res_sub');
            $table->index(['subject_type', 'subject_id', 'revoked_at'], 'idx_doc_perm_sub');
        });

        Schema::create('doc_share_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('version_id')->nullable();
            $table->char('token_hash', 64)->unique('uq_doc_lnk_tok');
            $table->json('allowed_actions');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');

            $table->foreign('document_id', 'fk_doc_lnk_doc')->references('id')->on('doc_documents')->cascadeOnDelete();
            $table->foreign('version_id', 'fk_doc_lnk_ver')->references('id')->on('doc_versions')->nullOnDelete();
            $table->index(['document_id', 'revoked_at'], 'idx_doc_lnk_doc');
        });

        Schema::create('doc_metadata_schemas', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique('uq_doc_sch_code');
            $table->string('name', 160);
            $table->string('schema_version', 24)->default('v1');
            $table->json('fields_json');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('doc_metadata_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('version_id');
            $table->unsignedBigInteger('schema_id');
            $table->string('field_key', 80);
            $table->string('value_type', 24);
            $table->json('value_json')->nullable();
            $table->unsignedInteger('source_page')->nullable();
            $table->unsignedInteger('source_line_start')->nullable();
            $table->unsignedInteger('source_line_end')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('ai_suggestion_id')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('document_id', 'fk_doc_meta_doc')->references('id')->on('doc_documents')->cascadeOnDelete();
            $table->foreign('version_id', 'fk_doc_meta_ver')->references('id')->on('doc_versions')->cascadeOnDelete();
            $table->foreign('schema_id', 'fk_doc_meta_sch')->references('id')->on('doc_metadata_schemas')->restrictOnDelete();
            $table->index(['version_id', 'field_key'], 'idx_doc_meta_ver_fld');
        });

        Schema::create('doc_ai_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('version_id');
            $table->string('task_code', 24);
            $table->unsignedBigInteger('requested_by');
            $table->string('idempotency_key', 100)->unique('uq_doc_aij_idem');
            $table->char('input_snapshot_hash', 64);
            $table->string('model_version', 64)->nullable();
            $table->char('checkpoint_sha256', 64)->nullable();
            $table->string('schema_version', 24)->default('v1');
            $table->string('status', 24)->default('queued');
            $table->decimal('confidence', 5, 4)->nullable();
            $table->json('output_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->foreign('document_id', 'fk_doc_aij_doc')->references('id')->on('doc_documents')->cascadeOnDelete();
            $table->foreign('version_id', 'fk_doc_aij_ver')->references('id')->on('doc_versions')->cascadeOnDelete();
            $table->index(['document_id', 'version_id', 'task_code', 'status'], 'idx_doc_aij_doc_task');
        });

        Schema::create('doc_ai_suggestions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ai_job_id');
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('version_id');
            $table->string('suggestion_type', 24);
            $table->unsignedBigInteger('suggested_folder_id')->nullable();
            $table->string('suggested_doc_type', 64)->nullable();
            $table->json('payload_json');
            $table->string('decision_status', 24)->default('pending');
            $table->string('decision_reason', 255)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->foreign('ai_job_id', 'fk_doc_ais_job')->references('id')->on('doc_ai_jobs')->cascadeOnDelete();
            $table->foreign('document_id', 'fk_doc_ais_doc')->references('id')->on('doc_documents')->cascadeOnDelete();
            $table->foreign('version_id', 'fk_doc_ais_ver')->references('id')->on('doc_versions')->cascadeOnDelete();
            $table->foreign('suggested_folder_id', 'fk_doc_ais_fld')->references('id')->on('doc_folders')->nullOnDelete();
            $table->index(['document_id', 'decision_status'], 'idx_doc_ais_doc_dec');
        });

        Schema::create('doc_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('entity_type', 60);
            $table->unsignedBigInteger('entity_id');
            $table->string('action', 40);
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at');

            $table->index(['entity_type', 'entity_id', 'created_at'], 'idx_doc_aud_ent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_audit_logs');
        Schema::dropIfExists('doc_ai_suggestions');
        Schema::dropIfExists('doc_ai_jobs');
        Schema::dropIfExists('doc_metadata_values');
        Schema::dropIfExists('doc_metadata_schemas');
        Schema::dropIfExists('doc_share_links');
        Schema::dropIfExists('doc_permissions');
        Schema::dropIfExists('doc_versions');
        Schema::dropIfExists('doc_documents');
        Schema::dropIfExists('doc_folders');
    }
};
