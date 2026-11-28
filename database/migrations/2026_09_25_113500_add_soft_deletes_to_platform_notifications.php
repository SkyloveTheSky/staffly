<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('platform_notifications')) {
            return;
        }

        if (! Schema::hasColumn('platform_notifications', 'deleted_at')) {
            Schema::table('platform_notifications', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('platform_notifications') && Schema::hasColumn('platform_notifications', 'deleted_at')) {
            Schema::table('platform_notifications', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
