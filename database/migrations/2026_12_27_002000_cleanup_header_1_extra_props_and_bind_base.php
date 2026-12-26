<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUG = 'header-hdr-shrkty-1';

    private const BLOCK_ID = 'hdr_corp_glass_01';

    /** @var list<string> */
    private const EXTRA_KEYS_TO_REMOVE = [
        'prism_avatar_text',
        'prism_accent_color',
        'prism_surface_color',
        'prism_line_color',
        'prism_blur',
        'prism_panel_transition_ms',
    ];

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
        $cleaned = $this->cleanAndBindProps($props);
        $blocks[0]['props'] = $cleaned;

        DB::table('canvas_header_presets')
            ->where('slug', self::SLUG)
            ->update([
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        $this->syncCustomerSite($blocks[0]);
    }

    public function down(): void
    {
        // Idempotent cleanup & base-binding migration for هدر شرکتی 1.
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function cleanAndBindProps(array $props): array
    {
        foreach (self::EXTRA_KEYS_TO_REMOVE as $extraKey) {
            unset($props[$extraKey]);
        }

        // Keep zero extra inspector variable lists stored on header-hdr-shrkty-1;
        // real --corp-* tokens stay intact in custom_css and are driven directly
        // by canonical Base Header props via FidelityOverrideEngine.
        $props['custom_css_vars'] = [];
        $props['_preset_slug'] = self::SLUG;

        // Content & structure bound to existing SharedHeaderSchema fields.
        $props['logo_text'] = 'گروه صنعتی آرسین';
        $props['cta_text'] = 'درخواست جلسه';
        $props['cta_url'] = '#contact';
        $props['ctaLabel'] = 'درخواست جلسه';
        $props['ctaUrl'] = '#contact';
        $props['topbar_enable'] = false;
        $props['topbar_phone'] = '02188504210';
        $props['topbar_address'] = 'تهران، بلوار نلسون ماندلا';
        $props['show_search'] = true;
        $props['search_placeholder'] = 'جستجو در خدمات و مطالب گروه صنعتی آرسین...';
        $props['sticky'] = true;

        // Style & motion bound to existing SharedHeaderSchema fields.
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
        $props['mobile_bottom_bar_bg'] = 'rgba(255, 255, 255, 0.88)';
        $props['mobile_bottom_bar_text_color'] = '#64748B';
        $props['mobile_bottom_bar_active_color'] = '#0F172A';
        $props['mobile_bottom_bar_border_color'] = '#E2E8F0';
        $props['mobile_bottom_bar_border_width'] = 1;
        $props['mobile_bottom_bar_blur'] = 18;
        $props['mobile_bottom_bar_height'] = 56;
        $props['menu_typography'] = array_replace(
            is_array($props['menu_typography'] ?? null) ? $props['menu_typography'] : [],
            ['family' => 'Vazirmatn']
        );
        $props['transition_duration'] = 180;
        $props['transition_easing'] = 'ease-out';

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
     * @param  array<string, mixed>  $block
     */
    private function syncCustomerSite(array $block): void
    {
        $pdo = $this->connectCustomerSitePdo();
        if (! $pdo instanceof PDO) {
            return;
        }

        $nowStr = now()->toDateTimeString();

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
            if ($this->patchHeader1Only($data, $block)) {
                $upd = $pdo->prepare('UPDATE settings SET value = ?, updated_at = ? WHERE `key` = ?');
                $upd->execute([
                    json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $nowStr,
                    $settingKey,
                ]);
            }
        }

        $stmt = $pdo->prepare('SELECT id, theme_data FROM theme_instance_revisions WHERE theme_data LIKE ? OR theme_data LIKE ?');
        $stmt->execute(['%' . self::SLUG . '%', '%' . self::BLOCK_ID . '%']);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $rev) {
            $data = json_decode((string) ($rev['theme_data'] ?? ''), true);
            if (! is_array($data)) {
                continue;
            }
            if ($this->patchHeader1Only($data, $block)) {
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
     * @param  array<string, mixed>  $block
     */
    private function patchHeader1Only(array &$payload, array $block): bool
    {
        $changed = false;
        foreach (['header_blocks', 'header'] as $key) {
            if (! isset($payload[$key]) || ! is_array($payload[$key])) {
                continue;
            }
            foreach ($payload[$key] as $idx => $existing) {
                if (! is_array($existing)) {
                    continue;
                }
                $id = (string) ($existing['id'] ?? '');
                $slug = (string) ($existing['props']['_preset_slug'] ?? '');
                if ($slug !== self::SLUG && $id !== self::BLOCK_ID) {
                    continue;
                }
                $payload[$key][$idx] = $block;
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
