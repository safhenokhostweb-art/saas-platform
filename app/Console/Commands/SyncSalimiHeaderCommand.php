<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class SyncSalimiHeaderCommand extends Command
{
    protected $signature = 'theme:sync-salimi-header
        {theme : Theme ID or slug}
        {--site-id= : Optional site ID filter}
        {--dry-run : Preview changes without writing to the database}
        {--force : Apply changes without interactive confirmation}';

    protected $description = 'Sync the canonical Salimi mega-menu header snapshot into a theme/site header block with backup.';

    public function handle(): int
    {
        $snapshotPath = database_path('data/salimi_mega_header_snapshot.php');
        if (!is_file($snapshotPath)) {
            $this->error("Snapshot file not found: {$snapshotPath}");
            return self::FAILURE;
        }

        /** @var array<string, mixed> $snapshot */
        $snapshot = require $snapshotPath;
        $themeArg = (string) $this->argument('theme');
        $siteId = $this->option('site-id');
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if (!Schema::hasTable('canvas_header_presets')) {
            $this->warn('Table canvas_header_presets does not exist; nothing to sync.');
            return self::SUCCESS;
        }

        $preset = DB::table('canvas_header_presets')
            ->where('slug', 'header-salimi-mega')
            ->first();

        $this->info('Target theme: ' . $themeArg . ($siteId ? " (site_id={$siteId})" : ''));
        $this->info('Snapshot block id: ' . ($snapshot['id'] ?? 'hdr_salimi_mega_01'));

        if ($dryRun) {
            $this->line('[dry-run] Would sync Salimi mega header snapshot to canvas_header_presets.');
            return self::SUCCESS;
        }

        if (!$force && !$this->confirm('Proceed with syncing Salimi mega header snapshot?', true)) {
            $this->warn('Aborted.');
            return self::SUCCESS;
        }

        $backupDir = storage_path('app/theme-sync-backups/salimi');
        File::ensureDirectoryExists($backupDir);
        $backupFile = $backupDir . DIRECTORY_SEPARATOR . 'backup_' . date('Ymd_His') . '.json';
        File::put($backupFile, json_encode([
            'theme' => $themeArg,
            'site_id' => $siteId,
            'existing_preset' => $preset,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $this->info("Backup written: {$backupFile}");

        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => 'header-salimi-mega'],
            [
                'title' => 'هدر مگامنو اسلیمی',
                'blocks' => json_encode([$snapshot], JSON_UNESCAPED_UNICODE),
                'is_active' => true,
                'updated_at' => now(),
            ]
        );

        $this->info('Salimi mega header synced successfully.');
        return self::SUCCESS;
    }
}
