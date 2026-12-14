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
        {target=header-salimi-mega : Preset selector (header-salimi-mega) or theme ID/slug}
        {--site-id= : Optional site ID filter}
        {--dry-run : Preview changes without writing to the database}
        {--force : Apply changes without interactive confirmation}';

    protected $description = 'Sync the canonical Salimi mega-menu header snapshot into matching themes (header_blocks and pages.home.blocks) with backup.';

    public function handle(): int
    {
        $snapshotPath = database_path('data/salimi_mega_header_snapshot.php');
        if (!is_file($snapshotPath)) {
            $this->error("Snapshot file not found: {$snapshotPath}");
            return self::FAILURE;
        }

        /** @var array<string, mixed> $snapshot */
        $snapshot = require $snapshotPath;
        $target = trim((string) $this->argument('target'));
        $isPresetSelector = in_array(strtolower($target), ['header-salimi-mega', 'salimi-mega', 'salimi_mega'], true);
        $siteId = $this->option('site-id');
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if (!Schema::hasTable('site_theme_templates')) {
            $this->warn('Table site_theme_templates does not exist in saas-platform. This table belongs to customer-site; run `php artisan theme:sync-salimi-header` inside customer-site instead.');
            return self::SUCCESS;
        }

        $query = DB::table('site_theme_templates');
        if ($siteId !== null && $siteId !== '') {
            $query->where('site_id', $siteId);
        }
        if (!$isPresetSelector) {
            $query->where(function ($q) use ($target): void {
                $q->where('id', $target)->orWhere('slug', $target);
            });
        }

        $templates = $query->get();
        $matchedCount = 0;

        foreach ($templates as $tpl) {
            $headerBlocks = json_decode((string) ($tpl->header_blocks ?? '[]'), true);
            $pages = json_decode((string) ($tpl->pages ?? '[]'), true);

            $headerMatched = is_array($headerBlocks) && $this->hasMatchingHeaderBlock($headerBlocks, $isPresetSelector);
            $homeBlocks = is_array($pages) && isset($pages['home']['blocks']) && is_array($pages['home']['blocks'])
                ? $pages['home']['blocks']
                : [];
            $homeMatched = $homeBlocks !== [] && $this->hasMatchingHeaderBlock($homeBlocks, $isPresetSelector);

            if (!$headerMatched && !$homeMatched) {
                continue;
            }

            $matchedCount++;
            $this->info("Matched theme id={$tpl->id} (site_id=" . ($tpl->site_id ?? 'null') . ')');

            if ($dryRun || !$force) {
                continue;
            }

            $backupDir = storage_path('app/theme-sync-backups/salimi');
            File::ensureDirectoryExists($backupDir);
            $backupFile = $backupDir . DIRECTORY_SEPARATOR . "theme_{$tpl->id}_" . date('Ymd_His') . '.json';
            File::put($backupFile, json_encode([
                'theme_id' => $tpl->id,
                'site_id' => $tpl->site_id ?? null,
                'header_blocks' => $headerBlocks,
                'home_blocks' => $homeBlocks,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            $update = ['updated_at' => now()];
            if ($headerMatched) {
                $update['header_blocks'] = json_encode($this->replaceMatchingBlocks($headerBlocks, $snapshot, $isPresetSelector), JSON_UNESCAPED_UNICODE);
            }
            if ($homeMatched) {
                $pages['home']['blocks'] = $this->replaceMatchingBlocks($homeBlocks, $snapshot, $isPresetSelector);
                $update['pages'] = json_encode($pages, JSON_UNESCAPED_UNICODE);
            }

            DB::table('site_theme_templates')->where('id', $tpl->id)->update($update);
            $this->info("Synced theme id={$tpl->id} (backup: {$backupFile})");
        }

        if ($dryRun || !$force) {
            $this->line("[read-only] Matched {$matchedCount} theme(s). Pass --force to apply changes.");
        } else {
            $this->info("Completed sync for {$matchedCount} theme(s).");
        }

        return self::SUCCESS;
    }

    /**
     * @param array<int, mixed> $blocks
     */
    private function hasMatchingHeaderBlock(array $blocks, bool $isPresetSelector): bool
    {
        foreach ($blocks as $block) {
            if (!is_array($block) || ($block['type'] ?? '') !== 'nav_header') {
                continue;
            }
            if (!$isPresetSelector) {
                return true;
            }
            $props = is_array($block['props'] ?? null) ? $block['props'] : [];
            $candidates = [
                strtolower(trim((string) ($props['_preset_slug'] ?? ''))),
                strtolower(trim((string) ($props['header_skin'] ?? ''))),
                strtolower(trim((string) ($props['variant'] ?? ''))),
            ];
            foreach ($candidates as $val) {
                if (str_contains($val, 'salimi')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<int, mixed> $blocks
     * @param array<string, mixed> $snapshot
     * @return array<int, mixed>
     */
    private function replaceMatchingBlocks(array $blocks, array $snapshot, bool $isPresetSelector): array
    {
        foreach ($blocks as $idx => $block) {
            if (!is_array($block) || ($block['type'] ?? '') !== 'nav_header') {
                continue;
            }
            if ($isPresetSelector) {
                $props = is_array($block['props'] ?? null) ? $block['props'] : [];
                $joined = strtolower(trim((string) ($props['_preset_slug'] ?? '') . ' ' . ($props['header_skin'] ?? '') . ' ' . ($props['variant'] ?? '')));
                if (!str_contains($joined, 'salimi')) {
                    continue;
                }
            }
            $newBlock = $snapshot;
            if (!empty($block['id'])) {
                $newBlock['id'] = $block['id'];
            }
            $blocks[$idx] = $newBlock;
        }

        return $blocks;
    }
}
