<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_resource_limits') && !Schema::hasColumn('site_resource_limits', 'db_limit_bytes')) {
            Schema::table('site_resource_limits', function (Blueprint $table) {
                $table->unsignedBigInteger('db_limit_bytes')->nullable()->after('disk_hard_limit_bytes');
            });
        }
    }

    public function down(): void
    {
        // Forward-only additive column migration per release policy.
    }
};
