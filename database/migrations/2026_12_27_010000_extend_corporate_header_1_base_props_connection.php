<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUG = 'header-hdr-shrkty-1';

    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $row = DB::table('canvas_header_presets')->where('slug', self::SLUG)->first();
        if (! $row) {
            return;
        }

        $blocks = json_decode((string) $row->blocks, true);
        if (! is_array($blocks) || ! isset($blocks[0]) || ! is_array($blocks[0])) {
            return;
        }

        $props = is_array($blocks[0]['props'] ?? null) ? $blocks[0]['props'] : [];
        $updatedProps = $this->extendBaseProps($props);
        $blocks[0]['props'] = $updatedProps;

        DB::table('canvas_header_presets')
            ->where('slug', self::SLUG)
            ->update([
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        // Cross-database sync into customer-site intentionally removed for DB isolation.
    }

    public function down(): void
    {
        // Idempotent extension migration for هدر شرکتی 1 base header field connection.
    }

    /**
     * Extend the _ff_baseline and props so the FidelityOverrideEngine can
     * bidirectionally connect ALL base header content fields (nav_header /
     * SharedHeaderSchema) to the full-fidelity markup:
     * phone, cta2_text, cta2_url, and per-nav-link mega_title, mega_subtitle,
     * description.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function extendBaseProps(array $props): array
    {
        $props['_preset_slug'] = self::SLUG;

        // Ensure secondary CTA fields are wired on the block.
        $props['cta2_text'] = $props['cta2_text'] ?? 'ورود / ثبت نام';
        $props['cta2_url'] = $props['cta2_url'] ?? '/login';
        $props['phone'] = $props['phone'] ?? '';

        // Extend the full-fidelity baseline with the additional base header
        // fields so user edits are detected bidirectionally.
        $baseline = $props['_ff_baseline'] ?? [];
        if (! is_array($baseline)) {
            $baseline = [];
        }

        $baseline['phone'] = $props['phone'] ?? '';
        $baseline['cta2_text'] = $props['cta2_text'] ?? 'ورود / ثبت نام';
        $baseline['cta2_url'] = $props['cta2_url'] ?? '/login';

        $baselineNav = [];
        foreach ((is_array($props['nav_links'] ?? null) ? $props['nav_links'] : []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $baselineNav[] = [
                'label' => trim((string) ($item['label'] ?? '')),
                'url' => trim((string) ($item['url'] ?? '#')),
                'mega_title' => trim((string) ($item['mega_title'] ?? '')),
                'mega_subtitle' => trim((string) ($item['mega_subtitle'] ?? '')),
                'description' => trim((string) ($item['description'] ?? '')),
            ];
        }

        $baseline['nav_links'] = $baselineNav;
        $props['_ff_baseline'] = $baseline;

        return $props;
    }

    /**
     * Synchronize ONLY blocks belonging to header-hdr-shrkty-1 inside customer-site
     * (settings & theme_instance_revisions). Never overwrites any other active header.
     *
     * @param  array<string, mixed>  $syncedProps
     */
    private function syncCustomerSiteDatabase(array $syncedProps): void
    {
        $pdo = $this->connectCustomerSitePdo();
        if (! $pdo instanceof PDO) {
            return;
        }

        foreach (['canvas_draft_data', 'active_canvas_theme_data'] as $settingKey) {
            $stmt = $pdo->prepare('SELECT value FROM settings WHERE `key` = ? LIMIT 1');
            $stmt->execute([$settingKey]);
            $raw = $stmt->fetchColumn();
            if (! is_string($raw) || $raw === '') {
                continue;
            }
            $data = json_decode($raw, true);
            if (! is_array($data)) {
                continue;
            }
            $changed = $this->patchHeader1Blocks($data, $syncedProps);
            if ($changed) {
                $upd = $pdo->prepare('UPDATE settings SET value = ?, updated_at = ? WHERE `key` = ?');
                $upd->execute([
                    json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    now()->toDateTimeString(),
                    $settingKey,
                ]);
            }
        }

        $stmt = $pdo->prepare(
            'SELECT id, theme_data FROM theme_instance_revisions WHERE theme_data LIKE ? OR theme_data LIKE ?'
        );
        $stmt->execute(['%' . self::SLUG . '%', '%hdr_corp_glass_01%']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $rev) {
            $data = json_decode((string) ($rev['theme_data'] ?? ''), true);
            if (! is_array($data)) {
                continue;
            }
            if ($this->patchHeader1Blocks($data, $syncedProps)) {
                $upd = $pdo->prepare('UPDATE theme_instance_revisions SET theme_data = ? WHERE id = ?');
                $upd->execute([
                    json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    (int) $rev['id'],
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $syncedProps
     */
    private function patchHeader1Blocks(array &$payload, array $syncedProps): bool
    {
        $changed = false;
        foreach (['header_blocks', 'header'] as $key) {
            if (! isset($payload[$key]) || ! is_array($payload[$key])) {
                continue;
            }
            foreach ($payload[$key] as $idx => $block) {
                if (! is_array($block)) {
                    continue;
                }
                $blockId = (string) ($block['id'] ?? '');
                $slug = (string) ($block['props']['_preset_slug'] ?? '');
                if ($slug !== self::SLUG && $blockId !== 'hdr_corp_glass_01') {
                    continue;
                }
                $existingProps = is_array($block['props'] ?? null) ? $block['props'] : [];
                $payload[$key][$idx]['props'] = array_replace($existingProps, $syncedProps);
                $changed = true;
            }
        }

        return $changed;
    }

    private function connectCustomerSitePdo(): ?PDO
    {
        // Cross-database PDO access intentionally disabled for DB isolation.
        return null;
    }
};
