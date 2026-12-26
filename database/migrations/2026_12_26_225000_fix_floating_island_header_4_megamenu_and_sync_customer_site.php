<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $slug = 'header-hdr-shrkty-4';
        $preset = DB::table('canvas_header_presets')->where('slug', $slug)->first();
        if (! $preset) {
            return;
        }

        $blocks = json_decode((string) $preset->blocks, true);
        if (! is_array($blocks) || empty($blocks[0]) || ! is_array($blocks[0])) {
            return;
        }

        $block = $blocks[0];
        $props = is_array($block['props'] ?? null) ? $block['props'] : [];

        // Guarantee closed mega-menus stay hidden even under aggressive host stylesheets
        // and keep clean stacking order: header(140) < mega-wrap(150) < bottom-nav(160) < drawer(220) < search(250).
        $css = (string) ($props['custom_css'] ?? '');
        $css = str_replace(
            '.corp-header { position: fixed; top: 14px; inset-inline: 0; z-index: 100; padding-inline: 14px; }',
            '.corp-header { position: fixed; top: 14px; inset-inline: 0; z-index: 140; padding-inline: 14px; }',
            $css
        );
        $css = str_replace(
            '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 120; }',
            '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 150; }',
            $css
        );
        if (! str_contains($css, '.corp-mega-wrap[hidden]')) {
            $css = str_replace(
                '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 150; }',
                ".corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 150; }\n.corp-mega-wrap[hidden] { display: none !important; }",
                $css
            );
        }

        $props['custom_css'] = $css;
        $props['_preset_slug'] = $slug;
        $block['props'] = $props;
        $blocks[0] = $block;

        $now = now();
        DB::table('canvas_header_presets')
            ->where('slug', $slug)
            ->update([
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
            ]);

        // Synchronize local sibling customer_site database if present on the same MySQL instance.
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $hasCustomerDb = DB::select(
            "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'customer_site' LIMIT 1"
        );
        if ($hasCustomerDb === []) {
            return;
        }

        $draftRow = DB::select("SELECT value FROM `customer_site`.`settings` WHERE `key` = 'canvas_draft_data' LIMIT 1");
        $activeRow = DB::select("SELECT value FROM `customer_site`.`settings` WHERE `key` = 'active_canvas_theme_data' LIMIT 1");

        $baseRaw = $draftRow[0]->value ?? $activeRow[0]->value ?? null;
        if (! is_string($baseRaw) || $baseRaw === '') {
            return;
        }

        $themeData = json_decode($baseRaw, true);
        if (! is_array($themeData)) {
            return;
        }

        // Preserve existing block id if present so editor references stay stable,
        // while replacing the entire props payload cleanly (no stale hdr2 CSS/links/texts).
        $existingBlockId = (string) ($themeData['header_blocks'][0]['id'] ?? $block['id'] ?? 'hdr_corp_floating_04');
        $syncedBlock = [
            'id' => $existingBlockId !== '' ? $existingBlockId : 'hdr_corp_floating_04',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $themeData['header_blocks'] = [$syncedBlock];
        if (! empty($themeData['header_variants']) && is_array($themeData['header_variants'])) {
            foreach ($themeData['header_variants'] as $idx => $variant) {
                if (is_array($variant) && ! empty($variant['is_default'])) {
                    $themeData['header_variants'][$idx]['blocks'] = [$syncedBlock];
                }
            }
        }

        $encodedTheme = json_encode($themeData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // 1. Update canvas_draft_data
        DB::update(
            "UPDATE `customer_site`.`settings` SET `value` = ?, `updated_at` = ? WHERE `key` = 'canvas_draft_data'",
            [$encodedTheme, $now]
        );

        // 2. Update active_canvas_theme_data (public live site)
        DB::update(
            "UPDATE `customer_site`.`settings` SET `value` = ?, `updated_at` = ? WHERE `key` = 'active_canvas_theme_data'",
            [$encodedTheme, $now]
        );

        // 3. Record a fresh publish revision in theme_instance_revisions if the active revision differs
        $latestRev = DB::select(
            "SELECT id, revision_number, theme_data FROM `customer_site`.`theme_instance_revisions` WHERE theme_identifier = 'default' ORDER BY id DESC LIMIT 1"
        );
        $needsNewRevision = true;
        $nextRevNum = 1;
        if ($latestRev !== []) {
            $nextRevNum = ((int) $latestRev[0]->revision_number) + 1;
            $latestData = json_decode((string) $latestRev[0]->theme_data, true);
            $latestHeaderProps = $latestData['header_blocks'][0]['props'] ?? [];
            if (
                ($latestHeaderProps['_preset_slug'] ?? '') === $slug
                && ($latestHeaderProps['custom_css'] ?? '') === ($props['custom_css'] ?? '')
                && ($latestHeaderProps['custom_html'] ?? '') === ($props['custom_html'] ?? '')
                && ($latestHeaderProps['custom_js'] ?? '') === ($props['custom_js'] ?? '')
            ) {
                $needsNewRevision = false;
            }
        }

        if ($needsNewRevision) {
            $meta = json_encode(['theme_name' => 'قالب پایه', 'reason' => 'sync_header_4_floating_island'], JSON_UNESCAPED_UNICODE);
            DB::insert(
                "INSERT INTO `customer_site`.`theme_instance_revisions` (`theme_identifier`, `revision_number`, `type`, `theme_data`, `metadata`, `created_at`) VALUES ('default', ?, 'publish', ?, ?, ?)",
                [$nextRevNum, $encodedTheme, $meta, $now]
            );
            $newRevId = DB::select("SELECT id FROM `customer_site`.`theme_instance_revisions` WHERE theme_identifier = 'default' ORDER BY id DESC LIMIT 1")[0]->id ?? null;
            if ($newRevId !== null) {
                DB::update(
                    "UPDATE `customer_site`.`settings` SET `value` = ?, `updated_at` = ? WHERE `key` = 'active_theme_revision_id'",
                    [(string) $newRevId, $now]
                );
                DB::update(
                    "UPDATE `customer_site`.`site_themes` SET `active_revision_id` = ?, `updated_at` = ? WHERE `theme_slug` = 'default'",
                    [(int) $newRevId, $now]
                );
            }
        }
    }

    public function down(): void
    {
        // Idempotent megamenu fix and customer-site sync migration.
    }
};
