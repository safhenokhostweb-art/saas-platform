<?php

declare(strict_types=1);

use App\Services\AssetProvisioning\CustomerSiteHeaderSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUG = 'header-hdr-shrkty-4';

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

        // Remove leaked prism_* defaults & stale auto-snapshots.
        foreach (['prism_avatar_text', 'prism_accent_color', 'prism_surface_color', 'prism_line_color', 'prism_blur', 'prism_panel_transition_ms'] as $k) {
            unset($props[$k]);
        }
        $props['custom_texts'] = [];
        $props['custom_links'] = [];
        $props['_preset_slug'] = self::SLUG;

        // Wire Floating Island (#0F5132) real style & content values onto Base Header props
        // so switching presets or editing Base Header controls never leaks #1E3A8A or stale metrics.
        $props['logo_text'] = 'گروه صنعتی آرسین';
        $props['cta_text'] = 'درخواست جلسه';
        $props['cta_url'] = '#contact';
        $props['ctaLabel'] = 'درخواست جلسه';
        $props['ctaUrl'] = '#contact';
        $props['show_search'] = true;
        $props['sticky'] = true;

        $props['bg_color'] = 'rgba(255, 255, 255, 0.88)';
        $props['text_color'] = '#0F172A';
        $props['menu_color'] = '#475569';
        $props['menu_bg_hover'] = '#F8FAFC';
        $props['border_bottom_color'] = '#E2E8F0';
        $props['cta_bg_color'] = '#0F5132';
        $props['cta_text_color'] = '#FFFFFF';
        $props['logo_badge_bg'] = '#0F5132';
        $props['logo_badge_color'] = '#FFFFFF';
        $props['min_height'] = 72;
        $props['header_radius'] = 12;
        $props['menu_gap'] = 32;
        $props['content_max_width'] = 1280;
        $props['backdrop_blur'] = 18;
        $props['mobile_bottom_bar_active_color'] = '#0F5132';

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
            'topbar_phone' => (string) ($props['topbar_phone'] ?? '02188504210'),
            'topbar_email' => (string) ($props['topbar_email'] ?? ''),
            'bg_color' => 'rgba(255, 255, 255, 0.88)',
            'text_color' => '#0F172A',
            'nav_links' => $baselineNav,
        ];

        $blocks[0]['props'] = $props;

        DB::table('canvas_header_presets')
            ->where('slug', self::SLUG)
            ->update([
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        // Sync any existing header-hdr-shrkty-4 records in customer-site without overriding other active headers.
        app(CustomerSiteHeaderSyncService::class)->syncToCustomerSite(self::SLUG, $blocks[0], false);
    }

    public function down(): void
    {
        // Idempotent synchronization migration for هدر شرکتی 4.
    }
};
