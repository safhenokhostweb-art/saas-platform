<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 (Axis 1, part B) — the Theme Builder change ledger.
 *
 * Before this, a Canvas save only wrote Theme columns: nothing recorded WHAT
 * changed, so "publish a new patch and tell every site" had no unit of work
 * to hang off. A change set is exactly that unit: one row per real save,
 * carrying the Persian summary, the structural diff, the Quality Gate verdict
 * and the release it produced (if any).
 *
 * `theme_change_items` keeps the per-leaf diff so a future admin UI can show
 * "رنگ اصلی از #112233 به #445566 تغییر کرد" without re-diffing snapshots.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('theme_change_sets')) {
            Schema::create('theme_change_sets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('theme_id')->constrained('themes')->cascadeOnDelete();
                $table->string('version_from', 32)->nullable();
                $table->string('version_to', 32)->nullable();
                // pending | published | draft (recorded, gate refused)
                $table->string('status', 24)->default('pending');
                // canvas_save | canvas_global_styles | canvas_add_page |
                // canvas_remove_page | canvas_insert_template | theme_builder_publish
                $table->string('source', 48);
                $table->text('summary_fa')->nullable();
                $table->json('diff')->nullable();
                $table->unsignedInteger('change_count')->default(0);
                $table->unsignedBigInteger('gate_report_id')->nullable();
                $table->text('failure_reason')->nullable();
                $table->unsignedBigInteger('release_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->index(['theme_id', 'created_at'], 'theme_change_sets_theme_idx');
                $table->index(['status', 'created_at'], 'theme_change_sets_status_idx');
            });
        }

        if (!Schema::hasTable('theme_change_items')) {
            Schema::create('theme_change_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('change_set_id')->constrained('theme_change_sets')->cascadeOnDelete();
                $table->string('path', 255);
                $table->string('kind', 16); // added | removed | modified
                $table->json('old_value')->nullable();
                $table->json('new_value')->nullable();
                $table->string('label_fa', 191)->nullable();
                $table->timestamps();

                $table->index(['change_set_id', 'id'], 'theme_change_items_set_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('theme_change_items');
        Schema::dropIfExists('theme_change_sets');
    }
};
