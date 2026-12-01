<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remote_agents') && !Schema::hasColumn('remote_agents', 'secret_key_ciphertext')) {
            Schema::table('remote_agents', function (Blueprint $table) {
                $table->text('secret_key_ciphertext')->nullable()->after('secret_key');
            });
        }
    }

    public function down(): void
    {
        // Forward-only additive column migration per release policy.
    }
};
