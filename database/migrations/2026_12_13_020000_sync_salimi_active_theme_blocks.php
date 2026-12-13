<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $snapshotPath = database_path('data/salimi_mega_header_snapshot.php');
        if (!is_file($snapshotPath)) {
            return;
        }

        /** @var array<string, mixed> $snapshot */
        $snapshot = require $snapshotPath;

        $backupDir = storage_path('app/theme-sync-backups/salimi');
        File::ensureDirectoryExists($backupDir);

        if (Schema::hasTable('canvas_header_presets')) {
            $existingPreset = DB::table('canvas_header_presets')
                ->where('slug', 'header-salimi-mega')
                ->first();

            File::put(
                $backupDir . DIRECTORY_SEPARATOR . 'migration_preset_' . date('Ymd_His') . '.json',
                json_encode($existingPreset, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            );

            DB::table('canvas_header_presets')->updateOrInsert(
                ['slug' => 'header-salimi-mega'],
                [
                    'title' => 'هدر مگامنو اسلیمی',
                    'blocks' => json_encode([$snapshot], JSON_UNESCAPED_UNICODE),
                    'is_active' => true,
                    'updated_at' => now(),
                ]
            );
        }

        if (Schema::hasTable('site_theme_templates')) {
            $templates = DB::table('site_theme_templates')->get();
            foreach ($templates as $tpl) {
                $blocks = json_decode((string) ($tpl->header_blocks ?? '[]'), true);
                if (!is_array($blocks)) {
                    continue;
                }
                $changed = false;
                foreach ($blocks as $idx => $block) {
                    if (($block['type'] ?? '') === 'nav_header' && (($block['props']['_preset_slug'] ?? '') === 'header-salimi-mega')) {
                        $blocks[$idx] = $snapshot;
                        $changed = true;
                    }
                }
                if ($changed) {
                    DB::table('site_theme_templates')
                        ->where('id', $tpl->id)
                        ->update([
                            'header_blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
                            'updated_at' => now(),
                        ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Idempotent data sync; no destructive rollback.
    }
};
