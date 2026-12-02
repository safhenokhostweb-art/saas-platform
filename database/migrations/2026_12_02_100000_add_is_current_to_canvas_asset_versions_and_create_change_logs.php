<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 (Axis 2) — the Canvas asset change ledger.
 *
 * Two structural gaps this closes:
 *  1. `canvas_asset_versions` never had an `is_current` column, yet the
 *     marketplace API read `(bool) $version->is_current` — always false.
 *  2. Every asset edit (`updateButtonPack`, `updateHeaderPreset`, ...) only
 *     called `$model->update()`, so no row anywhere recorded WHAT changed,
 *     WHEN, by WHOM, or from WHICH source. The customer-facing changelog
 *     modal is a pure projection of this data, so it could never update.
 *
 * `canvas_asset_change_logs` is the append-only ledger the recorder writes
 * and the customer dashboard reads (via the marketplace API + its local
 * mirror). `summary_fa` holds the already-humanised Persian sentences; the
 * raw structural diff stays in `changes` for auditing and future re-rendering.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('canvas_asset_versions') && !Schema::hasColumn('canvas_asset_versions', 'is_current')) {
            Schema::table('canvas_asset_versions', function (Blueprint $table) {
                $table->boolean('is_current')->default(false)->after('changelog');
                $table->index(['asset_kind', 'asset_slug', 'is_current'], 'canvas_asset_versions_current_idx');
            });

            // Backfill: the highest version per (kind, slug) is the current one.
            // Portable SQL only — no window functions, so MySQL 5.7 stays valid.
            $groups = DB::table('canvas_asset_versions')
                ->select('asset_kind', 'asset_slug')
                ->distinct()
                ->get();

            foreach ($groups as $group) {
                $current = DB::table('canvas_asset_versions')
                    ->where('asset_kind', $group->asset_kind)
                    ->where('asset_slug', $group->asset_slug)
                    ->orderByDesc('id')
                    ->value('id');

                if ($current !== null) {
                    DB::table('canvas_asset_versions')
                        ->where('id', $current)
                        ->update(['is_current' => true]);
                }
            }
        }

        if (!Schema::hasTable('canvas_asset_change_logs')) {
            Schema::create('canvas_asset_change_logs', function (Blueprint $table) {
                $table->id();
                $table->string('asset_kind', 32);
                $table->string('asset_slug', 120);
                $table->string('version_from', 32)->nullable();
                $table->string('version_to', 32)->nullable();
                // saas_admin | theme_update | site_editor
                $table->string('source', 32)->default('saas_admin');
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->json('changes')->nullable();
                $table->text('summary_fa');
                $table->string('fingerprint', 40)->unique();
                $table->timestamp('occurred_at')->nullable();
                $table->timestamps();

                $table->index(['asset_kind', 'asset_slug', 'occurred_at'], 'canvas_asset_change_logs_asset_idx');
                $table->index(['source', 'occurred_at'], 'canvas_asset_change_logs_source_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('canvas_asset_change_logs');

        if (Schema::hasTable('canvas_asset_versions') && Schema::hasColumn('canvas_asset_versions', 'is_current')) {
            Schema::table('canvas_asset_versions', function (Blueprint $table) {
                $table->dropIndex('canvas_asset_versions_current_idx');
                $table->dropColumn('is_current');
            });
        }
    }
};
