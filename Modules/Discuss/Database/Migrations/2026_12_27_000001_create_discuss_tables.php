<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Multi-DBMS compatible schema for Discuss module (SQLite / MySQL / PgSQL / SQL Server).
     * - No DB-level ENUM columns (string + PHP Backed Enum).
     * - Explicit index & FK names < 64 chars.
     * - users.id uses unsignedBigInteger (pending FK confirmation from ERP.Core).
     */
    public function up(): void
    {
        Schema::create('dsc_channels', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique('uq_dsc_ch_slug');
            $table->string('name', 160);
            $table->text('purpose')->nullable();
            $table->string('visibility', 20)->default('private');
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('owner_id');
            $table->unsignedInteger('row_version')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('archived_by')->nullable();
            $table->timestamps();

            $table->index(['visibility', 'status'], 'idx_dsc_ch_vis_st');
            $table->index('owner_id', 'idx_dsc_ch_owner');
        });

        Schema::create('dsc_channel_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('channel_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role', 20)->default('member');
            $table->string('status', 20)->default('active');
            $table->timestamp('joined_at');
            $table->timestamp('removed_at')->nullable();
            $table->unsignedBigInteger('added_by')->nullable();

            $table->foreign('channel_id', 'fk_dsc_cm_ch')->references('id')->on('dsc_channels')->cascadeOnDelete();
            $table->unique(['channel_id', 'user_id'], 'uq_dsc_cm_ch_user');
            $table->index(['user_id', 'status'], 'idx_dsc_cm_user_st');
        });

        Schema::create('dsc_messages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique('uq_dsc_msg_code');
            $table->unsignedBigInteger('channel_id');
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('reply_to_id')->nullable();
            $table->string('client_req_id', 80);
            $table->text('body');
            $table->string('status', 20)->default('sent');
            $table->unsignedInteger('edit_version')->default(1);
            $table->timestamp('sent_at');
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('channel_id', 'fk_dsc_msg_ch')->references('id')->on('dsc_channels')->cascadeOnDelete();
            $table->foreign('reply_to_id', 'fk_dsc_msg_reply')->references('id')->on('dsc_messages')->nullOnDelete();
            $table->unique(['channel_id', 'author_id', 'client_req_id'], 'uq_dsc_msg_req');
            $table->index(['channel_id', 'sent_at'], 'idx_dsc_msg_ch_sent');
            $table->index('reply_to_id', 'idx_dsc_msg_reply');
            $table->index('status', 'idx_dsc_msg_st');
        });

        Schema::create('dsc_message_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->unsignedInteger('edit_version');
            $table->text('body_snapshot');
            $table->string('action', 20);
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('acted_by');
            $table->timestamp('created_at');

            $table->foreign('message_id', 'fk_dsc_mrev_msg')->references('id')->on('dsc_messages')->cascadeOnDelete();
            $table->unique(['message_id', 'edit_version'], 'uq_dsc_mrev_msg_ver');
        });

        Schema::create('dsc_message_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('channel_id');
            $table->string('source_type', 24)->default('local_upload');
            $table->string('storage_path', 255)->nullable();
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('ext_module', 40)->nullable();
            $table->string('ext_record_id', 64)->nullable();
            $table->string('ext_version_id', 64)->nullable();
            $table->unsignedBigInteger('uploaded_by');
            $table->timestamp('created_at');

            $table->foreign('message_id', 'fk_dsc_att_msg')->references('id')->on('dsc_messages')->cascadeOnDelete();
            $table->foreign('channel_id', 'fk_dsc_att_ch')->references('id')->on('dsc_channels')->cascadeOnDelete();
            $table->index('message_id', 'idx_dsc_att_msg');
            $table->index('channel_id', 'idx_dsc_att_ch');
            $table->index(['ext_module', 'ext_record_id'], 'idx_dsc_att_ext');
        });

        Schema::create('dsc_attachment_revocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attachment_id');
            $table->unsignedBigInteger('user_id');
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('revoked_by');
            $table->timestamp('revoked_at');
            $table->timestamp('reinstated_at')->nullable();

            $table->foreign('attachment_id', 'fk_dsc_arev_att')->references('id')->on('dsc_message_attachments')->cascadeOnDelete();
            $table->unique(['attachment_id', 'user_id'], 'uq_dsc_arev_att_user');
        });

        Schema::create('dsc_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 100)->unique('uq_dsc_ntf_evt');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('channel_id');
            $table->unsignedBigInteger('message_id')->nullable();
            $table->string('kind', 24);
            $table->timestamp('read_at')->nullable();
            $table->boolean('muted')->default(false);
            $table->timestamp('created_at');

            $table->foreign('channel_id', 'fk_dsc_ntf_ch')->references('id')->on('dsc_channels')->cascadeOnDelete();
            $table->foreign('message_id', 'fk_dsc_ntf_msg')->references('id')->on('dsc_messages')->nullOnDelete();
            $table->index(['user_id', 'read_at', 'created_at'], 'idx_dsc_ntf_user_read');
        });

        Schema::create('dsc_ai_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('channel_id');
            $table->string('task_code', 24);
            $table->unsignedBigInteger('requested_by');
            $table->string('idempotency_key', 100)->unique('uq_dsc_aij_idem');
            $table->char('input_snapshot_hash', 64);
            $table->timestamp('cutoff_at');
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

            $table->foreign('channel_id', 'fk_dsc_aij_ch')->references('id')->on('dsc_channels')->cascadeOnDelete();
            $table->index(['channel_id', 'task_code', 'status'], 'idx_dsc_aij_ch_task');
        });

        Schema::create('dsc_ai_action_drafts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ai_job_id');
            $table->unsignedBigInteger('channel_id');
            $table->string('title', 255);
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->string('detected_status', 24)->default('proposed');
            $table->json('source_message_ids');
            $table->decimal('confidence', 5, 4)->nullable();
            $table->string('decision_status', 24)->default('pending');
            $table->string('decision_reason', 255)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->foreign('ai_job_id', 'fk_dsc_act_job')->references('id')->on('dsc_ai_jobs')->cascadeOnDelete();
            $table->foreign('channel_id', 'fk_dsc_act_ch')->references('id')->on('dsc_channels')->cascadeOnDelete();
            $table->index(['channel_id', 'decision_status'], 'idx_dsc_act_ch_dec');
        });

        Schema::create('dsc_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('entity_type', 60);
            $table->unsignedBigInteger('entity_id');
            $table->string('action', 40);
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at');

            $table->index(['entity_type', 'entity_id', 'created_at'], 'idx_dsc_aud_ent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dsc_audit_logs');
        Schema::dropIfExists('dsc_ai_action_drafts');
        Schema::dropIfExists('dsc_ai_jobs');
        Schema::dropIfExists('dsc_notifications');
        Schema::dropIfExists('dsc_attachment_revocations');
        Schema::dropIfExists('dsc_message_attachments');
        Schema::dropIfExists('dsc_message_revisions');
        Schema::dropIfExists('dsc_messages');
        Schema::dropIfExists('dsc_channel_members');
        Schema::dropIfExists('dsc_channels');
    }
};
