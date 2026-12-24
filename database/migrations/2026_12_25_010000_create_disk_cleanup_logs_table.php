<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('disk_cleanup_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode')->default('1d');
            $table->string('status')->default('succeeded');
            $table->unsignedBigInteger('deleted_count')->default(0);
            $table->unsignedBigInteger('freed_bytes')->default(0);
            $table->json('deleted_paths')->nullable();
            $table->json('errors')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('disk_cleanup_logs');
    }
};