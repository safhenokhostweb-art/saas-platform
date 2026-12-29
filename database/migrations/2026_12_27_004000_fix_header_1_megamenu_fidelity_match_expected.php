<?php

declare(strict_types=1);

use App\Services\AssetProvisioning\CustomerSiteHeaderSyncService;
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
        $html = (string) ($props['custom_html'] ?? '');
        $css = (string) ($props['custom_css'] ?? '');

        // 1) Add top utility bar right inside <header> if missing (matches expected screenshot).
        $utilityHtml = <<<'HTML'
  <div class="corp-utility">
    <div class="corp-container corp-utility-inner">
      <span>تهران، بلوار نلسون ماندلا</span>
      <a href="tel:02188504210" class="corp-hotline" dir="ltr">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-inline-end:4px;">
          <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
        </svg>
        ۰۲۱-۸۸۵۰۴۲۱۰
      </a>
    </div>
  </div>
HTML;

        if (! str_contains($html, 'class="corp-utility"')) {
            $html = (string) preg_replace(
                '/(<header\b[^>]*>)/i',
                "$1\n" . $utilityHtml,
                $html,
                1
            );
        }

        // 2) Replace featured card laptop image with the dedicated campus dusk photo.
        $html = str_replace(
            '/images/storefront-v1/laptop-featured.avif',
            '/images/corporate/arsin-energy-campus.jpg',
            $html
        );

        // 3) Append crisp visual-fidelity polish CSS (active nav underline, campus photo height, clean inline featured CTA).
        $polishCss = <<<'CSS'
/* --- Header 1 Visual Fidelity Polish --- */
.corp-utility { background: #F8FAFC; border-bottom: 1px solid var(--corp-border); font-size: 12px; color: var(--corp-nav-text); }
.corp-utility-inner { height: 36px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.corp-hotline { display: inline-flex; align-items: center; gap: 4px; font-variant-numeric: tabular-nums; color: var(--corp-nav-text); }
.corp-nav-link[aria-expanded="true"] { color: var(--corp-text); font-weight: 700; }
.corp-nav-link[aria-expanded="true"]::after { content: ""; position: absolute; inset-inline: 0; bottom: -2px; height: 2px; background: var(--corp-accent); border-radius: 2px; }
.corp-mega-featured-media { position: relative; height: 224px; overflow: hidden; background: #0f172a; }
.corp-mega-featured-badge { position: absolute; bottom: 12px; inset-inline-start: 12px; padding: 4px 11px; border-radius: 999px; background: rgba(15, 23, 42, 0.72); color: #fff; font-size: 11px; font-weight: 600; backdrop-filter: blur(8px); }
.corp-mega-featured-cta { display: inline-flex; align-items: center; gap: 4px; width: auto; background: transparent !important; padding: 0 !important; margin-top: 6px; font-size: 12.5px; font-weight: 700; color: var(--corp-accent) !important; }
.corp-mega-footer { margin-top: 24px; padding-top: 14px; border-top: 1px solid var(--corp-border); display: flex; align-items: center; justify-content: flex-start; gap: 24px; font-size: 12px; color: var(--corp-muted); }
/* --- End Header 1 Visual Fidelity Polish --- */
CSS;

        $css = (string) preg_replace(
            '/\/\*\s*---\s*Header 1 Visual Fidelity Polish\s*---\s*\*\/.*?\/\*\s*---\s*End Header 1 Visual Fidelity Polish\s*---\s*\*\//s',
            '',
            $css
        );
        $css = rtrim($css) . "\n\n" . $polishCss;

        // 4) Clear stale custom_texts & custom_links snapshots that corrupted featured desc & footer link!
        $props['custom_texts'] = [];
        $props['custom_links'] = [];
        $props['custom_html'] = $html;
        $props['custom_css'] = $css;
        $props['topbar_enable'] = true;

        $sync = app(CustomerSiteHeaderSyncService::class);
        $props = $sync->sanitizeHeaderProps(self::SLUG, $props);
        $blocks[0]['props'] = $props;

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
        // Idempotent visual fidelity polish migration for هدر شرکتی 1.
    }
};
