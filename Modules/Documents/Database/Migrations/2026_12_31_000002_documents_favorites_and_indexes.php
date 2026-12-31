<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('doc_favorites')) {
            Schema::create('doc_favorites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('document_id')->constrained('doc_documents')->cascadeOnDelete();
                $table->timestamp('created_at')->nullable();

                $table->unique(['user_id', 'document_id'], 'uq_doc_fav_user_doc');
                $table->index(['user_id', 'created_at'], 'idx_doc_fav_user_created');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_favorites');
    }
};
