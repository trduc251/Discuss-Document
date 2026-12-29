<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dsc_channel_members', 'muted_at')) {
            Schema::table('dsc_channel_members', function (Blueprint $table) {
                $table->timestamp('muted_at')->nullable()->after('added_by');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dsc_channel_members', 'muted_at')) {
            Schema::table('dsc_channel_members', function (Blueprint $table) {
                $table->dropColumn('muted_at');
            });
        }
    }
};
