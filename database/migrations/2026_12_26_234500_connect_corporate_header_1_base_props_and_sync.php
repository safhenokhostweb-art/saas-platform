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
        $updatedProps = $this->connectBaseProps($props);
        $blocks[0]['props'] = $updatedProps;

        DB::table('canvas_header_presets')
            ->where('slug', self::SLUG)
            ->update([
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        $this->syncCustomerSiteDatabase($updatedProps);
    }

    public function down(): void
    {
        // Idempotent synchronization migration for هدر شرکتی 1.
    }

    /**
     * Wire real style & content values of هدر شرکتی 1 onto existing Base Header
     * (nav_header) properties without inventing any new schema fields.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function connectBaseProps(array $props): array
    {
        $props['_preset_slug'] = self::SLUG;

        // Content tab: align real CTA, address, search & sticky flags with markup.
        $props['logo_text'] = 'گروه صنعتی آرسین';
        $props['cta_text'] = 'درخواست جلسه';
        $props['cta_url'] = '#contact';
        $props['ctaLabel'] = 'درخواست جلسه';
        $props['ctaUrl'] = '#contact';
        $props['topbar_enable'] = true;
        $props['topbar_phone'] = '02188504210';
        $props['topbar_address'] = 'تهران، بلوار نلسون ماندلا';
        $props['show_search'] = true;
        $props['sticky'] = true;

        // Style tab: wire actual CSS variable values onto existing Base Header props.
        $props['bg_color'] = 'rgba(255, 255, 255, 0.88)';
        $props['text_color'] = '#0F172A';
        $props['menu_color'] = '#475569';
        $props['menu_bg_hover'] = '#F8FAFC';
        $props['border_bottom_color'] = '#E2E8F0';
        $props['border_bottom_width'] = 1;
        $props['cta_bg_color'] = '#1E3A8A';
        $props['cta_text_color'] = '#FFFFFF';
        $props['logo_badge_bg'] = '#1E3A8A';
        $props['logo_badge_color'] = '#FFFFFF';
        $props['min_height'] = 72;
        $props['header_radius'] = 12;
        $props['menu_gap'] = 32;
        $props['content_max_width'] = 1280;
        $props['backdrop_blur'] = 18;
        $props['topbar_bg'] = '#F8FAFC';
        $props['topbar_color'] = '#475569';
        $props['topbar_height'] = 36;
        $props['mobile_drawer_width'] = 340;
        $props['drawer_bg'] = 'rgba(255, 255, 255, 0.96)';
        $props['drawer_text'] = '#0F172A';
        $props['drawer_divider_color'] = '#E2E8F0';
        $props['drawer_overlay_color'] = 'rgba(2, 6, 23, 0.52)';
        $props['mobile_bottom_bar_enable'] = true;
        $props['mobile_bottom_bar_bg'] = 'rgba(255, 255, 255, 0.92)';
        $props['mobile_bottom_bar_text_color'] = '#64748B';
        $props['mobile_bottom_bar_active_color'] = '#0F172A';
        $props['mobile_bottom_bar_border_color'] = '#E2E8F0';
        $props['mobile_bottom_bar_border_width'] = 1;
        $props['mobile_bottom_bar_blur'] = 18;
        $props['mobile_bottom_bar_height'] = 56;

        // Baseline snapshot so FidelityOverrideEngine knows exact original values
        // when user edits Content/Style fields on هدر شرکتی 1.
        $baselineNav = [];
        foreach ((is_array($props['nav_links'] ?? null) ? $props['nav_links'] : []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $baselineNav[] = [
                'label' => trim((string) ($item['label'] ?? '')),
                'url' => trim((string) ($item['url'] ?? '#')),
            ];
        }

        $props['_ff_baseline'] = [
            'logo_text' => 'گروه صنعتی آرسین',
            'logo_image' => (string) ($props['logo_image'] ?? ''),
            'logo_alt' => (string) ($props['logo_alt'] ?? ''),
            'mobile_logo' => (string) ($props['mobile_logo'] ?? ''),
            'cta_text' => 'درخواست جلسه',
            'cta_url' => '#contact',
            'topbar_phone' => '02188504210',
            'topbar_email' => (string) ($props['topbar_email'] ?? ''),
            'topbar_address' => 'تهران، بلوار نلسون ماندلا',
            'bg_color' => 'rgba(255, 255, 255, 0.88)',
            'text_color' => '#0F172A',
            'nav_links' => $baselineNav,
        ];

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

        // 1) Sync settings: canvas_draft_data & active_canvas_theme_data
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

        // 2) Sync theme_instance_revisions rows that contain header-hdr-shrkty-1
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
        $envPath = dirname(base_path()) . DIRECTORY_SEPARATOR . 'customer-site' . DIRECTORY_SEPARATOR . '.env';
        if (! is_file($envPath)) {
            return null;
        }

        $env = [];
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($trimmed, 0, $pos));
            $v = trim(substr($trimmed, $pos + 1), " \t\n\r\0\x0B\"'");
            $env[$k] = $v;
        }

        if (($env['DB_CONNECTION'] ?? 'mysql') !== 'mysql' || empty($env['DB_DATABASE'])) {
            return null;
        }

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $env['DB_HOST'] ?? '127.0.0.1',
                $env['DB_PORT'] ?? '3306',
                $env['DB_DATABASE']
            );

            return new PDO($dsn, $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (Throwable) {
            return null;
        }
    }
};
