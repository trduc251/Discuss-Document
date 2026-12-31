<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('doc_user_quotas')) {
            Schema::create('doc_user_quotas', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->primary();
                $table->unsignedBigInteger('quota_bytes')->nullable();
                $table->unsignedBigInteger('used_bytes')->default(0);
                $table->timestamp('updated_at')->nullable();
                $table->foreign('user_id', 'fk_doc_quota_user')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('doc_tags')) {
            Schema::create('doc_tags', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('owner_id');
                $table->string('name', 60);
                $table->string('slug', 80);
                $table->string('color', 20)->default('#087468');
                $table->timestamps();
                $table->unique(['owner_id', 'slug'], 'uq_doc_tags_owner_slug');
                $table->foreign('owner_id', 'fk_doc_tags_owner')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('doc_document_tag')) {
            Schema::create('doc_document_tag', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('document_id');
                $table->unsignedBigInteger('tag_id');
                $table->timestamp('created_at')->nullable();
                $table->unique(['document_id', 'tag_id'], 'uq_doc_doc_tag');
                $table->index('tag_id', 'idx_doc_doc_tag_tag');
                $table->foreign('document_id', 'fk_doc_dt_doc')->references('id')->on('doc_documents')->cascadeOnDelete();
                $table->foreign('tag_id', 'fk_doc_dt_tag')->references('id')->on('doc_tags')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('doc_share_links')) {
            Schema::table('doc_share_links', function (Blueprint $table): void {
                if (! Schema::hasColumn('doc_share_links', 'password_hash')) {
                    $table->string('password_hash', 255)->nullable()->after('token_hash');
                }
                if (! Schema::hasColumn('doc_share_links', 'access_count')) {
                    $table->unsignedInteger('access_count')->default(0)->after('password_hash');
                }
                if (! Schema::hasColumn('doc_share_links', 'last_accessed_at')) {
                    $table->timestamp('last_accessed_at')->nullable()->after('access_count');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('doc_share_links')) {
            $cols = array_values(array_filter(
                ['password_hash', 'access_count', 'last_accessed_at'],
                static fn (string $c) => Schema::hasColumn('doc_share_links', $c)
            ));
            if ($cols !== []) {
                Schema::table('doc_share_links', function (Blueprint $table) use ($cols): void {
                    $table->dropColumn($cols);
                });
            }
        }
        Schema::dropIfExists('doc_document_tag');
        Schema::dropIfExists('doc_tags');
        Schema::dropIfExists('doc_user_quotas');
    }
};
