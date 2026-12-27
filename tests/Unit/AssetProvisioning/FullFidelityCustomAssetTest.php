<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer;
use App\Services\AssetProvisioning\HtmlTailwindToCanvasAdapter;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\HeaderCustomCss;
use Tests\TestCase;

class FullFidelityCustomAssetTest extends TestCase
{
    private const PRISM_HTML = <<<'HTML'
<section class="mm-12" aria-labelledby="mm-12-title">
  <h2 class="mm-12__sr" id="mm-12-title">Prism TV</h2>

  <div class="mm-12__theme">
    <input class="mm-12__theme-input" type="checkbox" id="mm-12-theme">
    <label class="mm-12__theme-label" for="mm-12-theme">
      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 3.5a8.5 8.5 0 0 0 0 17Z" fill="currentColor"/></svg>
      <span class="mm-12__sr">Toggle dark theme</span>
    </label>
  </div>

  <header class="mm-12__shell">
    <div class="mm-12__bar">
      <a class="mm-12__brand" href="#mm-12-title">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 3 19h18Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M12 9v10" stroke="currentColor" stroke-width="1.2" opacity=".6"/></svg>
        Prism<b>TV</b>
      </a>

      <nav class="mm-12__nav" aria-label="Primary">
        <ul class="mm-12__list">
          <li><button class="mm-12__trigger" type="button" data-mm12-for="mm-12-sec-browse" aria-expanded="false" aria-controls="mm-12-panel">Browse</button></li>
          <li><button class="mm-12__trigger" type="button" data-mm12-for="mm-12-sec-live" aria-expanded="false" aria-controls="mm-12-panel">Live</button></li>
          <li><button class="mm-12__trigger" type="button" data-mm12-for="mm-12-sec-kids" aria-expanded="false" aria-controls="mm-12-panel">Kids</button></li>
          <li><a class="mm-12__plain" href="#mm-12-title">My list</a></li>
        </ul>
      </nav>

      <div class="mm-12__utils">
        <span class="mm-12__search" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m16 16 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        </span>
        <span class="mm-12__avatar" aria-hidden="true">SR</span>
      </div>
    </div>

    <div class="mm-12__panel" id="mm-12-panel" aria-label="Browse">
      <div class="mm-12__sections">
        <div class="mm-12__rail" role="presentation">
          <span class="mm-12__rail-tab" data-mm12-tab="mm-12-sec-browse">Browse</span>
          <span class="mm-12__rail-tab" data-mm12-tab="mm-12-sec-live">Live</span>
          <span class="mm-12__rail-tab" data-mm12-tab="mm-12-sec-kids">Kids</span>
        </div>

        <section class="mm-12__section" id="mm-12-sec-browse" aria-label="Browse">
          <div class="mm-12__cols">
            <div class="mm-12__col">
              <h3 class="mm-12__col-head">Genres</h3>
              <ul class="mm-12__links"><li><a href="#mm-12-title">Drama</a></li><li><a href="#mm-12-title">Documentary</a></li><li><a href="#mm-12-title">Comedy</a></li><li><a href="#mm-12-title">Thriller</a></li></ul>
            </div>
            <div class="mm-12__col">
              <h3 class="mm-12__col-head">Collections</h3>
              <ul class="mm-12__links"><li><a href="#mm-12-title">Prism Originals</a></li><li><a href="#mm-12-title">Award winners</a></li><li><a href="#mm-12-title">Leaving soon</a></li></ul>
            </div>
            <ul class="mm-12__tiles">
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--a" aria-hidden="true"></span><b>Northwind</b><span>S2 &middot; new episode</span></a></li>
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--b" aria-hidden="true"></span><b>The Long Coast</b><span>Documentary</span></a></li>
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--c" aria-hidden="true"></span><b>Basalt</b><span>Limited series</span></a></li>
            </ul>
          </div>
        </section>

        <section class="mm-12__section" id="mm-12-sec-live" aria-label="Live" hidden>
          <div class="mm-12__cols">
            <div class="mm-12__col">
              <h3 class="mm-12__col-head">Channels</h3>
              <ul class="mm-12__links"><li><a href="#mm-12-title">Prism One</a></li><li><a href="#mm-12-title">Prism News</a></li><li><a href="#mm-12-title">Prism Sport</a></li></ul>
            </div>
          </div>
        </section>
      </div>
    </div>
  </header>
</section>
HTML;

    private const PRISM_CSS = <<<'CSS'
.mm-12 {
  --mm-12-bg: #070a14;
  --mm-12-solid: #101728;
  --mm-12-surf: color-mix(in oklab, #101728 76%, transparent);
  --mm-12-line: #223052;
  --mm-12-ink: #e9eefb;
  --mm-12-mut: #93a3c6;
  --mm-12-acc: oklch(74% 0.15 258);
  --mm-12-blur: 16px;
  --mm-12-swap: 280ms;
  background-color: var(--mm-12-bg);
  color: var(--mm-12-ink);
}
.mm-12:has(.mm-12__theme-input:checked) {
  --mm-12-bg: #eef2fb;
  --mm-12-ink: #0b1730;
}
.mm-12__shell {
  border: 1px solid var(--mm-12-line);
  border-radius: 20px;
  background: var(--mm-12-surf);
  -webkit-backdrop-filter: blur(var(--mm-12-blur));
  backdrop-filter: blur(var(--mm-12-blur));
}
.mm-12__panel { display: grid; grid-template-rows: 0fr; transition: grid-template-rows var(--mm-12-swap) cubic-bezier(0.22, 1, 0.36, 1); }
.mm-12__panel--open { grid-template-rows: 1fr; }
.mm-12__art--a { background: linear-gradient(140deg, #3b82f6, #8b5cf6); }
.mm-12__art--b { background: linear-gradient(140deg, #0ea5e9, #14b8a6); }
.mm-12__art--c { background: linear-gradient(140deg, #f43f5e, #f59e0b); }
@media (max-width: 52rem) {
  .mm-12__bar { flex-direction: column; }
}
CSS;

    private const PRISM_JS = <<<'JS'
const root = document.querySelector('.mm-12');
const shell = root.querySelector('.mm-12__shell');
const nav = root.querySelector('.mm-12__nav');
const panel = root.querySelector('.mm-12__panel');
const triggers = Array.from(nav.querySelectorAll('.mm-12__trigger'));
const show = (id, trigger) => {
  panel.classList.add('mm-12__panel--open');
  triggers.forEach((t) => t.setAttribute('aria-expanded', String(t === trigger)));
};
const onClick = (e) => {
  const t = e.target.closest('.mm-12__trigger');
  if (t) show(t.dataset.mm12For, t);
};
nav.addEventListener('click', onClick);
root.__mmCleanup = () => { nav.removeEventListener('click', onClick); };
JS;

    public function test_full_fidelity_adapter_preserves_custom_html_css_js_and_extracts_vars_and_links(): void
    {
        $adapter = app(HtmlTailwindToCanvasAdapter::class);
        $result = $adapter->convert([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => self::PRISM_HTML,
            'css' => self::PRISM_CSS,
            'js' => self::PRISM_JS,
        ]);

        $this->assertTrue($result['meta']['full_fidelity']);
        $props = $result['blocks'][0]['props'];
        $this->assertSame('nav_header', $result['blocks'][0]['type']);
        $this->assertSame('full_fidelity', $props['custom_render_mode']);

        // HTML, CSS, JS preserved without decomposition or injection
        $this->assertStringContainsString('class="mm-12__shell"', $props['custom_html']);
        $this->assertStringContainsString('mm-12__art--a', $props['custom_html']);
        $this->assertStringContainsString('Northwind', $props['custom_html']);
        $this->assertStringContainsString('The Long Coast', $props['custom_html']);
        $this->assertStringContainsString('Basalt', $props['custom_html']);
        $this->assertStringContainsString('border-radius: 20px;', $props['custom_css']);
        $this->assertStringContainsString(':has(.mm-12__theme-input:checked)', $props['custom_css']);
        $this->assertStringContainsString('root.__mmCleanup', $props['custom_js']);

        // Extracted CSS variables & links/texts for quick editing
        $varNames = array_column($props['custom_css_vars'], 'name');
        $this->assertContains('--mm-12-bg', $varNames);
        $this->assertContains('--mm-12-acc', $varNames);
        $this->assertContains('--mm-12-blur', $varNames);
        $this->assertNotEmpty($props['custom_links']);
        $this->assertNotEmpty($props['custom_texts']);

        // Canonical Base Structure props hydrated alongside full_fidelity
        $this->assertSame('PrismTV', $props['logo_text']);
        $this->assertTrue((bool) $props['show_search']);
        $this->assertTrue((bool) $props['show_dark_toggle']);
        $this->assertCount(4, $props['nav_links']);
        $this->assertSame('Browse', $props['nav_links'][0]['label']);
        $this->assertTrue((bool) ($props['nav_links'][0]['mega_enabled'] ?? false));
    }

    public function test_normalizer_preserves_full_fidelity_props_without_truncation(): void
    {
        $normalizer = app(CanvasAssetPayloadNormalizer::class);
        $normalized = $normalizer->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => self::PRISM_HTML,
            'css' => self::PRISM_CSS,
            'js' => self::PRISM_JS,
        ], 'header');

        $props = $normalized['blocks'][0]['props'];
        $this->assertSame('full_fidelity', $props['custom_render_mode']);
        $this->assertStringContainsString('mm-12__panel', $props['custom_html']);
        $this->assertStringContainsString('mm-12__panel--open', $props['custom_css']);
        $this->assertStringContainsString('nav.addEventListener', $props['custom_js']);
    }

    public function test_block_renderer_renders_full_fidelity_without_default_buttons_and_with_scoped_css_and_js_cleanup(): void
    {
        $renderer = new BlockRenderer();
        $html = $renderer->renderBlock([
            'id' => 'prism12',
            'type' => 'nav_header',
            'props' => [
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => self::PRISM_HTML,
                'custom_css' => self::PRISM_CSS,
                'custom_js' => self::PRISM_JS,
                'direction' => 'ltr',
            ],
        ]);

        // Rides on Base Engine (base:header) without injecting default auth/nav links
        $this->assertStringContainsString('data-tb-base-id="base:header"', $html);
        $this->assertStringContainsString('tb-custom-header-root', $html);
        $this->assertStringContainsString('tb-custom-hdr-burger', $html);
        $this->assertStringNotContainsString('tb-nav-header-auth', $html);
        $this->assertStringNotContainsString('ورود', $html);
        $this->assertStringNotContainsString('ثبت‌نام', $html);

        // Wrapper + exact markup + scoped CSS + isolated JS runner
        $this->assertStringContainsString('id="tb-prism12"', $html);
        $this->assertStringContainsString('data-tb-custom-asset="1"', $html);
        $this->assertStringContainsString('#tb-prism12 .mm-12__shell', $html);
        $this->assertStringContainsString('border-radius: 20px;', $html);
        $this->assertStringContainsString('backdrop-filter: blur(var(--mm-12-blur));', $html);
        $this->assertStringContainsString('#tb-prism12 .mm-12:has(.mm-12__theme-input:checked)', $html);
        $this->assertStringContainsString('@media (max-width: 52rem){#tb-prism12 .mm-12__bar', $html);
        $this->assertStringContainsString('window.__tbRunCustomAsset("tb-prism12"', $html);
        $this->assertStringContainsString('window.__tbCleanupCustomAsset', $html);
        $this->assertStringContainsString('root.__mmCleanup', $html);
    }

    public function test_full_fidelity_applies_quick_edit_overrides_and_unifies_footer_and_section_base_structures(): void
    {
        $renderer = new BlockRenderer();

        $headerHtml = $renderer->renderBlock([
            'id' => 'hdr_ov',
            'type' => 'nav_header',
            'props' => [
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => self::PRISM_HTML,
                'custom_css' => self::PRISM_CSS,
                'custom_links' => [['index' => 1, 'text' => 'Watchlist', 'href' => '/watchlist']],
                'custom_texts' => [['index' => 1, 'tag' => 'button', 'text' => 'Explore']],
                'custom_css_vars' => [['name' => '--mm-12-bg', 'value' => '#111827']],
                'sticky' => true,
                'mobile_bottom_bar_enable' => true,
                'mobile_bottom_bar_items' => [['label' => 'خانه', 'url' => '/', 'icon' => 'home']],
            ],
        ]);
        $this->assertStringContainsString('data-tb-sticky="1"', $headerHtml);
        $this->assertStringContainsString('tb-mobile-bottom-bar', $headerHtml);
        $this->assertStringContainsString('href="/watchlist"', $headerHtml);
        $this->assertStringContainsString('Watchlist', $headerHtml);
        $this->assertStringContainsString('Explore', $headerHtml);
        $this->assertStringContainsString('--mm-12-bg: #111827;', $headerHtml);

        $footerHtml = $renderer->renderBlock([
            'id' => 'ftr_cf',
            'type' => 'nav_footer',
            'props' => [
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => '<div class="my-ftr">Footer</div>',
                'custom_css' => '.my-ftr { padding: 20px; }',
            ],
        ]);
        $this->assertStringContainsString('data-tb-base-id="base:footer"', $footerHtml);
        $this->assertStringContainsString('tb-nav-footer--full-fidelity', $footerHtml);

        $sectionHtml = $renderer->renderBlock([
            'id' => 'sec_cf',
            'type' => 'section',
            'props' => [
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => '<div class="my-sec">Hero</div>',
                'custom_css' => '.my-sec { border-radius: 16px; }',
            ],
        ]);
        $this->assertStringContainsString('data-tb-base-id="base:section"', $sectionHtml);
        $this->assertStringContainsString('tb-section--full-fidelity', $sectionHtml);
    }

    public function test_prism_tv_controls_are_strictly_isolated_and_base_header_settings_apply(): void
    {
        $schema = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::schema();
        foreach ([
            'prism_avatar_text',
            'prism_accent_color',
            'prism_surface_color',
            'prism_line_color',
            'prism_blur',
            'prism_panel_transition_ms',
        ] as $field) {
            $this->assertSame(['_preset_slug' => 'header-prism-tv'], $schema[$field]['condition'] ?? null, "Field {$field} must be isolated to header-prism-tv");
        }

        $renderer = new BlockRenderer();
        $html = $renderer->renderBlock([
            'id' => 'prism_cfg',
            'type' => 'nav_header',
            'props' => [
                '_preset_slug' => 'header-prism-tv',
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => self::PRISM_HTML,
                'custom_css' => self::PRISM_CSS,
                'bg_color' => '#1e293b',
                'text_color' => '#f8fafc',
                'header_radius' => 14,
                'shrink_on_scroll' => true,
                'topbar_enable' => true,
                'topbar_text' => 'پخش زنده ویژه',
                'show_search' => false,
                'prism_avatar_text' => 'FA',
                'prism_accent_color' => '#38bdf8',
                'prism_blur' => 24,
            ],
        ]);

        $this->assertStringContainsString('data-tb-asset-id="header-prism-tv"', $html);
        $this->assertStringContainsString('data-tb-shrink="1"', $html);
        $this->assertStringContainsString('data-tb-hdr-set="', $html);
        $this->assertStringContainsString('--tb-hdr-bg:#1e293b', $html);
        $this->assertStringContainsString('پخش زنده ویژه', $html);
        $this->assertStringContainsString('>FA<', $html);
        $this->assertStringContainsString('--mm-12-acc: #38bdf8;', $html);
        $this->assertStringContainsString('--mm-12-blur: 24px;', $html);
    }

    public function test_header_custom_css_keeps_commas_inside_has_and_is_selectors_intact(): void
    {
        $css = '.card:has(.a, .b), .card:is(.c, .d) { color: red; }';
        $scoped = HeaderCustomCss::render('tb-x1', $css);

        $this->assertStringContainsString('#tb-x1 .card:has(.a, .b),#tb-x1 .card:is(.c, .d){ color: red; }', $scoped);
    }

    public function test_full_fidelity_header_does_not_duplicate_top_text_already_present_in_asset_html(): void
    {
        $renderer = new BlockRenderer();

        // The importer hydrates the asset's own top text into the canonical
        // topbar props for standard editing. Because the text already lives in
        // the asset HTML, the canonical top bar must be skipped here so the
        // header top does not render the same row twice and overlap.
        $htmlWithTopText = $renderer->renderBlock([
            'id' => 'dup_top',
            'type' => 'nav_header',
            'props' => [
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => '<div class="asset-top">پخش زنده ویژه</div><header class="mm-12__shell"><div class="mm-12__bar">Prism</div></header>',
                'custom_css' => '.asset-top{font-weight:700}',
                'topbar_enable' => true,
                'topbar_text' => 'پخش زنده ویژه',
            ],
        ]);

        $this->assertStringNotContainsString('tb-nav-header-topbar', $htmlWithTopText, 'Canonical top bar must not duplicate text already in the asset HTML');
        $this->assertSame(1, substr_count($htmlWithTopText, 'پخش زنده ویژه'), 'Top text must appear exactly once');

        // Control: when the asset HTML does not carry that text, the canonical
        // top bar is still rendered (the documented base-structure feature).
        $htmlWithoutTopText = $renderer->renderBlock([
            'id' => 'canon_top',
            'type' => 'nav_header',
            'props' => [
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => '<header class="mm-12__shell"><div class="mm-12__bar">Prism</div></header>',
                'custom_css' => '.mm-12__shell{display:block}',
                'topbar_enable' => true,
                'topbar_text' => 'ارسال رایگان امروز',
            ],
        ]);

        $this->assertStringContainsString('tb-nav-header-topbar', $htmlWithoutTopText);
        $this->assertStringContainsString('ارسال رایگان امروز', $htmlWithoutTopText);
    }

    public function test_full_fidelity_css_does_not_hide_mobile_drawer_nav_or_clip_desktop_megamenu(): void
    {
        $headerCssPath = base_path('packages/saas-platform/modules/theme-runtime/resources/css/theme-runtime-header.css');
        $headerCss = (string) file_get_contents($headerCssPath);

        $this->assertStringNotContainsString('.tb-custom-header-root nav,', $headerCss);
        $this->assertStringContainsString('.tb-custom-header-root:has(.mm-12) nav,', $headerCss);
        $this->assertStringContainsString('.tb-nav-header--full-fidelity[data-tb-hdr-set~="radius"]{overflow:visible;}', $headerCss);
        $this->assertMatchesRegularExpression('/\.tb-custom-header-root\{[^}]*z-index\s*:\s*50\b/', $headerCss);

        $corpHtml = '<header id="siteHeader" class="corp-header"><div class="corp-bar"><nav class="corp-nav"><button type="button" class="corp-nav-link">حوزه‌های فعالیت</button><div class="corp-mega"><a href="/oil">نفت و گاز</a></div></nav></div></header><div class="corp-drawer"><nav class="corp-drawer-nav"><button type="button">حوزه‌های فعالیت</button><div class="corp-drawer-sub"><a href="/oil">نفت و گاز</a></div></nav></div><nav class="corp-bottom-nav"><a href="/">خانه</a><button type="button">جستجو</button><button type="button">منو</button></nav>';
        $corpCss = '.corp-mega{display:none}@media(max-width:767px){.corp-drawer-nav{display:flex}}';

        $ir = app(\App\Services\AssetProvisioning\HtmlToIrExtractor::class)->extract([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => $corpHtml,
            'css' => $corpCss,
        ]);
        $binding = app(\App\Services\AssetProvisioning\HeaderRegionAdapter::class)->adapt(
            $ir,
            new \SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext(
                'header',
                'header',
                'both',
                \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::MODE_FULL_FIDELITY
            )
        );
        $props = app(\App\Services\AssetProvisioning\HeaderFullFidelityNormalizer::class)->normalize($binding->props);
        $rendered = (new BlockRenderer())->renderBlock([
            'id' => 'corp_ff_1',
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $this->assertStringContainsString('corp-mega', $rendered);
        $this->assertStringContainsString('corp-drawer-nav', $rendered);
        $this->assertStringContainsString('corp-bottom-nav', $rendered);
        $this->assertStringNotContainsString('data-tb-block-type="nav_header_mobile_bottom_bar"', $rendered);
        $this->assertStringContainsString('>جستجو</button>', $rendered);
        $this->assertStringContainsString('>منو</button>', $rendered);
    }

    public function test_full_fidelity_megamenu_featured_card_with_long_text_and_footer_survives_render_and_scoping(): void
    {
        $longCardHtml = '<header id="siteHeader" class="corp-header"><nav class="corp-nav"><button type="button" data-menu-trigger="divisions" aria-controls="panel-divisions">حوزه‌های فعالیت</button><div id="panel-divisions" class="corp-mega-panel"><div class="corp-mega-cols"><a href="/oil">نفت، گاز و پتروشیمی</a><a href="/solar">نیروگاه و انرژی خورشیدی</a><a href="/epc">مهندسی و ساخت (EPC)</a><a href="/logistics">لجستیک و بازرگانی بین‌الملل</a></div><a href="/featured-project" class="corp-mega-featured"><img alt="پروژه شاخص"><span class="corp-badge">پروژه شاخص</span><strong>مجتمع تحقیق و مهندسی انرژی غرب</strong><p>بهره‌برداری از نخستین پردیس هوشمند پایش انرژی با کاهش ۲۴ درصدی مصرف صنعتی در تمام واحدهای تولیدی گروه صنعتی آرسین.</p><span class="corp-more">مطالعه گزارش پروژه</span></a><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا • ۰۲۱-۸۸۵۰۴۲۱۰</span><a href="/consult">ارتباط با واحد مشاوره</a></div></div></nav></header>';
        $css = '[dir="rtl"] .corp-mega-panel{display:grid;grid-template-columns:1fr 320px;}';

        $ir = app(\App\Services\AssetProvisioning\HtmlToIrExtractor::class)->extract([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => $longCardHtml,
            'css' => $css,
        ]);
        $binding = app(\App\Services\AssetProvisioning\HeaderRegionAdapter::class)->adapt(
            $ir,
            new \SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext(
                'header',
                'header',
                'both',
                \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::MODE_FULL_FIDELITY
            )
        );
        $props = app(\App\Services\AssetProvisioning\HeaderFullFidelityNormalizer::class)->normalize($binding->props);
        $rendered = (new BlockRenderer())->renderBlock([
            'id' => 'corp_mega_full',
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $this->assertStringContainsString('corp-mega-featured', $rendered);
        $this->assertStringContainsString('مجتمع تحقیق و مهندسی انرژی غرب', $rendered);
        $this->assertStringContainsString('مطالعه گزارش پروژه', $rendered);
        $this->assertStringContainsString('corp-mega-footer', $rendered);
        $this->assertStringContainsString('ارتباط با واحد مشاوره', $rendered);
        $this->assertStringContainsString('/images/storefront-v1/laptop-featured.avif', $rendered);
        $this->assertStringContainsString('[dir="rtl"] #tb-corp_mega_full .corp-mega-panel', $rendered);
    }

    public function test_mobile_logo_injection_into_corp_logo_box_preserves_drawer_brand_text(): void
    {
        $html = '<header id="siteHeader" class="corp-header"><a href="/" class="corp-brand"><span class="corp-logo-box">A</span><span>گروه صنعتی آرسین</span></a></header><div class="corp-drawer"><a href="/" class="corp-brand"><span class="corp-logo-box">A</span><span>گروه صنعتی آرسین</span></a></div>';
        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml] = $engine->apply($html, '', [
            '_ff_baseline' => ['logo_image' => '', 'mobile_logo' => ''],
            'mobile_logo' => '/images/mobile-logo.png',
        ]);

        $this->assertStringContainsString('/images/mobile-logo.png', $outHtml);
        $this->assertStringContainsString('گروه صنعتی آرسین', $outHtml);
    }

    public function test_stale_custom_links_never_flatten_structured_megamenu_featured_card(): void
    {
        $html = '<div id="panel-divisions"><a href="/featured" class="corp-mega-featured"><img src="/img.jpg" alt=""><strong>مجتمع تحقیق و مهندسی انرژی غرب</strong><p>توضیح پروژه</p></a></div>';
        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml] = $engine->apply($html, '', [
            'custom_links' => [['index' => 0, 'text' => 'متن بریده‌شده', 'href' => '/featured']],
        ]);

        $this->assertStringContainsString('<strong>مجتمع تحقیق و مهندسی انرژی غرب</strong>', $outHtml);
        $this->assertStringContainsString('<p>توضیح پروژه</p>', $outHtml);
    }

    public function test_stale_combined_index_custom_texts_do_not_corrupt_drawer_accordions(): void
    {
        $html = '<div class="corp-drawer">'
            . '<button type="button" class="corp-drawer-close">×</button>'
            . '<p class="corp-kicker">توضیح اول</p>'
            . '<button type="button" class="corp-acc-btn"><span>حوزه‌های فعالیت</span><svg></svg></button>'
            . '<p class="corp-sub">جستجو در خدمات و مطالب...</p>'
            . '<button type="button" class="corp-acc-btn"><span>امور سهامداران</span><svg></svg></button>'
            . '</div>';

        // Legacy combined-index snapshot where indices 0,2,4 were across (h1|h2|h3|h4|button|p)
        $staleTexts = [
            ['index' => 0, 'tag' => 'button', 'text' => '×'],
            ['index' => 1, 'tag' => 'p', 'text' => 'توضیح اول'],
            ['index' => 2, 'tag' => 'button', 'text' => 'حوزه‌های فعالیت'],
            ['index' => 3, 'tag' => 'p', 'text' => 'جستجو در خدمات و مطالب...'],
            ['index' => 4, 'tag' => 'button', 'text' => 'امور سهامداران'],
        ];

        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml] = $engine->apply($html, '', ['custom_texts' => $staleTexts]);

        $this->assertStringContainsString('<span>حوزه‌های فعالیت</span>', $outHtml);
        $this->assertStringContainsString('<span>امور سهامداران</span>', $outHtml);
    }

    public function test_shifted_per_tag_custom_texts_do_not_overwrite_drawer_accordions_or_bottom_nav(): void
    {
        $html = '<header class="corp-header">'
            . '<button type="button" aria-label="جستجو"></button>'
            . '<button type="button" aria-label="منو"></button>'
            . '<button type="button">حوزه‌های فعالیت</button>'
            . '<button type="button">امور سهامداران</button>'
            . '</header>'
            . '<div class="corp-drawer">'
            . '<button type="button">✕</button>'
            . '<button type="button">جستجو در خدمات و مطالب...</button>'
            . '<button type="button"><span>حوزه‌های فعالیت</span><svg></svg></button>'
            . '<button type="button"><span>امور سهامداران</span><svg></svg></button>'
            . '</div>'
            . '<nav class="corp-bottom-nav">'
            . '<button type="button"><span>جستجو</span><svg></svg></button>'
            . '<button type="button"><span>منو</span><svg></svg></button>'
            . '</nav>';

        // Shifted snapshot where the two empty icon buttons were skipped without incrementing
        $shiftedTexts = [
            ['index' => 0, 'tag' => 'button', 'text' => 'حوزه‌های فعالیت'],
            ['index' => 1, 'tag' => 'button', 'text' => 'امور سهامداران'],
            ['index' => 2, 'tag' => 'button', 'text' => '✕'],
            ['index' => 3, 'tag' => 'button', 'text' => 'جستجو در خدمات و مطالب...'],
            ['index' => 4, 'tag' => 'button', 'text' => 'حوزه‌های فعالیت'],
            ['index' => 5, 'tag' => 'button', 'text' => 'امور سهامداران'],
        ];

        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml] = $engine->apply($html, '', ['custom_texts' => $shiftedTexts]);

        $this->assertStringContainsString('<button type="button"><span>حوزه‌های فعالیت</span><svg></svg></button>', $outHtml);
        $this->assertStringContainsString('<button type="button"><span>امور سهامداران</span><svg></svg></button>', $outHtml);
        $this->assertStringContainsString('<button type="button"><span>جستجو</span><svg></svg></button>', $outHtml);
        $this->assertStringContainsString('<button type="button"><span>منو</span><svg></svg></button>', $outHtml);
    }

    public function test_extract_header_brand_prefers_prefixed_brand_over_utility_tel_link(): void
    {
        $html = '<header id="siteHeader" class="corp-header">'
            . '<div class="corp-utility"><a href="tel:02188504210" class="corp-hotline">۰۲۱-۸۸۵۰۴۲۱۰</a></div>'
            . '<div class="corp-bar"><a href="/" class="corp-brand"><span class="corp-logo-box"><svg></svg></span><span class="corp-brand-name">گروه صنعتی آرسین</span></a></div>'
            . '</header>';

        $ir = app(\App\Services\AssetProvisioning\HtmlToIrExtractor::class)->extract([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => $html,
        ]);
        $binding = app(\App\Services\AssetProvisioning\HeaderRegionAdapter::class)->adapt(
            $ir,
            new \SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext(
                'header',
                'header',
                'both',
                \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::MODE_FULL_FIDELITY
            )
        );

        $this->assertSame('گروه صنعتی آرسین', $binding->props['logo_text']);
        $this->assertSame('گروه صنعتی آرسین', $binding->props['_ff_baseline']['logo_text']);
    }

    public function test_executive_corporate_header_v3_full_fidelity_extract_and_render(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-executive">'
            . '<div class="corp-utility"><div class="corp-container corp-utility-inner">'
            . '<span>تهران، بلوار نلسون ماندلا</span>'
            . '<a href="tel:۰۲۱۸۸۵۰۴۲۱۰" class="corp-hotline" dir="ltr">۰۲۱-۸۸۵۰۴۲۱۰</a>'
            . '</div></div>'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<a href="#" class="corp-brand"><span class="corp-logo-box"><svg></svg></span><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav">'
            . '<a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions"><span>حوزه‌های فعالیت</span></a>'
            . '<a href="#standards" class="corp-nav-link">پروژه‌ها</a>'
            . '<a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors"><span>امور سهامداران</span></a>'
            . '<a href="#standards" class="corp-nav-link">درباره ما</a>'
            . '<a href="#export" class="corp-nav-link">اخبار</a>'
            . '</nav>'
            . '<div class="corp-actions">'
            . '<button type="button" class="corp-icon-btn" data-open-search aria-label="جستجو"></button>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a>'
            . '<button type="button" class="corp-menu-btn" data-open-drawer aria-label="باز کردن منو"></button>'
            . '</div></div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-mega-layout"><div class="corp-mega-main"><div class="corp-mega-grid corp-mega-grid--2col"><a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span></a></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div><a href="#patterns" class="corp-mega-featured"><img src="/images/storefront-v1/laptop-featured.avif" alt="پروژه شاخص" /><span class="corp-mega-featured-badge">پروژه شاخص</span></a></div></div></div>'
            . '<div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-mega-layout"><div class="corp-mega-main"><div class="corp-mega-grid corp-mega-grid--2col"><a href="#customize" class="corp-mega-item"><span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span></a></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div><a href="#customize" class="corp-mega-featured"><img src="/images/storefront-v1/laptop-featured.avif" alt="گزارش سالانه" /><span class="corp-mega-featured-badge">گزارش سالانه ۱۴۰۴</span></a></div></div></div>'
            . '</header>'
            . '<div id="mobileDrawer" class="corp-drawer-root" hidden><aside class="corp-drawer-panel">'
            . '<div class="corp-drawer-head"><span class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></span><button type="button" data-close-drawer>✕</button></div>'
            . '<div class="corp-drawer-body"><button type="button" class="corp-drawer-search" data-open-search><span>جستجو در خدمات و مطالب...</span></button>'
            . '<nav class="corp-drawer-nav"><button type="button" class="corp-drawer-trigger" data-mobile-toggle="divisions"><span class="corp-drawer-label"><span>حوزه‌های فعالیت</span></span></button>'
            . '<button type="button" class="corp-drawer-trigger" data-mobile-toggle="investors"><span class="corp-drawer-label"><span>امور سهامداران</span></span></button></nav></div>'
            . '</aside></div>'
            . '<nav class="corp-bottom-nav"><div class="corp-bottom-nav-inner">'
            . '<a href="#" class="corp-bnav-item is-active" data-bnav-tab="home"><span class="corp-bnav-label">صفحه اول</span></a>'
            . '<a href="#services" class="corp-bnav-item" data-bnav-tab="services"><span class="corp-bnav-label">حوزه‌ها</span></a>'
            . '<a href="#contact" class="corp-bnav-item is-center" data-bnav-tab="action"><span class="corp-bnav-center-badge"><svg></svg></span><span class="corp-bnav-label">جلسه</span></a>'
            . '<button type="button" class="corp-bnav-item" data-open-search data-bnav-tab="search"><span class="corp-bnav-label">جستجو</span></button>'
            . '<button type="button" class="corp-bnav-item" data-open-drawer data-bnav-tab="menu"><span class="corp-bnav-label">ساختار</span></button>'
            . '</div></nav>'
            . '<div id="searchModal" class="corp-search-overlay" hidden><input id="searchInput" type="search" /><button type="button" data-close-search>✕</button></div>';

        $css = ':root { --corp-surface: #020617; --corp-accent: #8C5221; --corp-panel-bg: #0B1120; }'
            . '.corp-bnav-center-badge { background: var(--corp-accent); margin-top: -22px; }'
            . '@media (min-width: 900px) { .corp-nav, .corp-cta { display: inline-flex; } .corp-bottom-nav { display: none !important; } }'
            . '@media (max-width: 899px) { .corp-mega-wrap, .corp-utility { display: none !important; } }';

        $ir = app(\App\Services\AssetProvisioning\HtmlToIrExtractor::class)->extract([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی شماره 3',
            'html' => $html,
            'css' => $css,
            'js' => '',
        ]);

        $binding = app(\App\Services\AssetProvisioning\HeaderRegionAdapter::class)->adapt(
            $ir,
            new \SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext(
                'header',
                'header',
                'both',
                \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::MODE_FULL_FIDELITY
            )
        );
        $props = app(\App\Services\AssetProvisioning\HeaderFullFidelityNormalizer::class)->normalize($binding->props);

        $this->assertSame('گروه صنعتی آرسین', $props['logo_text']);
        $this->assertCount(5, $props['nav_links']);
        $this->assertTrue((bool) ($props['mobile_bottom_bar_enable'] ?? false));
        $this->assertSame(
            ['صفحه اول', 'حوزه‌ها', 'جلسه', 'جستجو', 'ساختار'],
            array_column($props['mobile_bottom_bar_items'] ?? [], 'label')
        );

        $rendered = (new BlockRenderer())->renderBlock([
            'id' => 'hdr_corp_exec_03',
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $this->assertStringContainsString('corp-style-executive', $rendered);
        $this->assertStringContainsString('tel:۰۲۱۸۸۵۰۴۲۱۰', $rendered);
        $this->assertStringContainsString('panel-divisions', $rendered);
        $this->assertStringContainsString('panel-investors', $rendered);
        $this->assertStringContainsString('mobileDrawer', $rendered);
        $this->assertStringContainsString('corp-bnav-center-badge', $rendered);
        $this->assertStringContainsString('searchModal', $rendered);
        $this->assertStringContainsString('--corp-accent: #8C5221', $rendered);
        $this->assertStringContainsString('--corp-surface: #020617', $rendered);
        $this->assertStringNotContainsString('data-tb-block-type="nav_header_mobile_bottom_bar"', $rendered);
    }

    public function test_live_preview_normalize_preserves_full_fidelity_colors_and_strips_document_title_and_main_hero(): void
    {
        $fullDocHtml = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="UTF-8">'
            . '<title>عنوان صفحه که نباید در هدر نمایش داده شود</title></head>'
            . '<body class="corp-style-executive">'
            . '<header id="siteHeader" class="corp-header corp-style-executive">'
            . '<div class="corp-bar"><a href="/" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav"><a href="#div" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions">حوزه‌های فعالیت</a></nav>'
            . '</div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><a href="#d1" class="corp-mega-item">نفت و گاز</a></div></div>'
            . '</header>'
            . '<main class="corp-hero"><h1>متن نمونه هیرو که نباید داخل هدر بیاید</h1></main>'
            . '</body></html>';

        $css = ':root { --corp-surface: #020617; --corp-panel-bg: #0B1120; --corp-text: #F8FAFC; --corp-accent: #8C5221; }';

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => $fullDocHtml,
            'css' => $css,
            'js' => '',
        ], 'header');

        foreach ($result['warnings'] as $warning) {
            $this->assertStringNotContainsString('رنگ نامعتبر در کلید', $warning);
        }

        $block = $result['blocks'][0];
        $this->assertSame('', $block['props']['bg_color']);
        $this->assertSame('', $block['props']['text_color']);
        $this->assertStringNotContainsString('عنوان صفحه که نباید در هدر نمایش داده شود', $block['props']['custom_html']);
        $this->assertStringNotContainsString('متن نمونه هیرو که نباید داخل هدر بیاید', $block['props']['custom_html']);
        $this->assertStringContainsString('panel-divisions', $block['props']['custom_html']);

        $rendered = (new BlockRenderer())->renderBlock($block);
        $this->assertStringContainsString('--corp-surface: #020617', $rendered);
        $this->assertStringContainsString('--corp-panel-bg: #0B1120', $rendered);
        $this->assertStringContainsString('--corp-text: #F8FAFC', $rendered);
        $this->assertStringContainsString('--corp-accent: #8C5221', $rendered);
    }

    public function test_color_sanitizer_accepts_nested_var_color_mix_and_gradients(): void
    {
        $sanitizer = new \App\Services\AssetProvisioning\CanvasAssetContentSanitizer();

        $this->assertSame('var(--bg, rgba(2, 6, 23, 0.9))', $sanitizer->cleanColor('var(--bg, rgba(2, 6, 23, 0.9))'));
        $this->assertSame('color-mix(in srgb, #020617 85%, transparent)', $sanitizer->cleanColor('color-mix(in srgb, #020617 85%, transparent)'));
        $this->assertSame('linear-gradient(135deg, #020617 0%, #8C5221 100%)', $sanitizer->cleanColor('linear-gradient(135deg, #020617 0%, #8C5221 100%)'));
    }

    public function test_stale_default_bg_and_text_colors_never_overwrite_full_fidelity_dark_palette(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-executive"><div class="corp-bar"><a href="/" class="corp-brand">آرسین</a></div></header>';
        $css = ':root { --corp-surface: #020617; --corp-panel-bg: #0B1120; --corp-text: #F8FAFC; --corp-page-text: #F8FAFC; --corp-accent: #8C5221; }';

        $props = [
            'custom_render_mode' => 'full_fidelity',
            'bg_color' => '#ffffff',
            'text_color' => '#111827',
            'custom_css_vars' => [
                ['name' => '--corp-surface', 'value' => '#020617'],
                ['name' => '--corp-panel-bg', 'value' => '#0B1120'],
                ['name' => '--corp-text', 'value' => '#F8FAFC'],
                ['name' => '--corp-page-text', 'value' => '#F8FAFC'],
            ],
            '_ff_baseline' => [
                'logo_text' => 'آرسین',
            ],
        ];

        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [, $outCss] = $engine->apply($html, $css, $props);

        $this->assertStringContainsString('--corp-surface: #020617', $outCss);
        $this->assertStringContainsString('--corp-panel-bg: #0B1120', $outCss);
        $this->assertStringContainsString('--corp-text: #F8FAFC', $outCss);
        $this->assertStringNotContainsString('--corp-surface: #ffffff', $outCss);
        $this->assertStringNotContainsString('--corp-text: #111827', $outCss);
    }

    public function test_minimal_swiss_corporate_header_2_full_fidelity_extract_and_render(): void
    {
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><title>گروه صنعتی آرسین — استایل مینیمال سوئیسی</title></head>'
            . '<body class="corp-style-minimal">'
            . '<header id="siteHeader" class="corp-header corp-style-minimal">'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<a href="#" class="corp-brand"><span class="corp-logo-box"><svg></svg></span><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav">'
            . '<a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions"><span>حوزه‌های فعالیت</span></a>'
            . '<a href="#standards" class="corp-nav-link">پروژه‌ها</a>'
            . '<a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors"><span>امور سهامداران</span></a>'
            . '<a href="#standards" class="corp-nav-link">درباره ما</a>'
            . '<a href="#export" class="corp-nav-link">اخبار</a>'
            . '</nav>'
            . '<div class="corp-actions">'
            . '<button type="button" class="corp-icon-btn" data-open-search aria-label="جستجو"></button>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a>'
            . '<button type="button" class="corp-menu-btn" data-open-drawer aria-label="باز کردن منو"></button>'
            . '</div></div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-mega-layout"><div class="corp-mega-main"><div class="corp-mega-grid corp-mega-grid--2col"><a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span></a></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div><a href="#patterns" class="corp-mega-featured"><img src="/images/storefront-v1/laptop-featured.avif" alt="پروژه شاخص" /><span class="corp-mega-featured-badge">پروژه شاخص</span></a></div></div></div>'
            . '<div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-mega-layout"><div class="corp-mega-main"><div class="corp-mega-grid corp-mega-grid--2col"><a href="#customize" class="corp-mega-item"><span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span></a></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div><a href="#customize" class="corp-mega-featured"><img src="/images/storefront-v1/laptop-featured.avif" alt="گزارش سالانه" /><span class="corp-mega-featured-badge">گزارش سالانه ۱۴۰۴</span></a></div></div></div>'
            . '</header>'
            . '<div id="mobileDrawer" class="corp-drawer-root" hidden><aside class="corp-drawer-panel">'
            . '<div class="corp-drawer-head"><span class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></span><button type="button" data-close-drawer>✕</button></div>'
            . '<div class="corp-drawer-body"><button type="button" class="corp-drawer-search" data-open-search><span>جستجو در خدمات و مطالب...</span></button></div>'
            . '<div class="corp-drawer-foot"><a href="#contact" class="corp-cta corp-cta-drawer">درخواست جلسه</a><a href="tel:۰۲۱۸۸۵۰۴۲۱۰" dir="ltr">۰۲۱-۸۸۵۰۴۲۱۰</a></div>'
            . '</aside></div>'
            . '<nav class="corp-bottom-nav"><div class="corp-bottom-nav-inner">'
            . '<a href="#" class="corp-bnav-item is-active" data-bnav-tab="home"><span class="corp-bnav-label">اصلی</span></a>'
            . '<a href="#services" class="corp-bnav-item" data-bnav-tab="services"><span class="corp-bnav-label">خدمات</span></a>'
            . '<button type="button" class="corp-bnav-item" data-open-search data-bnav-tab="search"><span class="corp-bnav-label">جستجو</span></button>'
            . '<a href="#contact" class="corp-bnav-item" data-bnav-tab="action"><span class="corp-bnav-label">تماس</span></a>'
            . '<button type="button" class="corp-bnav-item" data-open-drawer data-bnav-tab="menu"><span class="corp-bnav-label">فهرست</span></button>'
            . '</div></nav>'
            . '<main class="corp-hero"><h1>02. استایل مینیمال سوئیسی</h1></main>'
            . '</body></html>';

        $css = ':root { --corp-surface: #FFFFFF; --corp-accent: #0F172A; --corp-cta-bg: #0F172A; --corp-panel-bg: #FFFFFF; }'
            . '.corp-mega-wrap { position: absolute; inset-inline: 0; z-index: 120; }';

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 2',
            'html' => $html,
            'css' => $css,
            'js' => '',
        ], 'header', 'header-hdr-shrkty-2');

        foreach ($result['warnings'] as $warning) {
            $this->assertStringNotContainsString('رنگ نامعتبر در کلید', $warning);
        }

        $block = $result['blocks'][0];
        $props = $block['props'];
        $this->assertSame('گروه صنعتی آرسین', $props['logo_text']);
        $this->assertSame('', $props['bg_color']);
        $this->assertSame('', $props['text_color']);
        $this->assertSame(
            ['اصلی', 'خدمات', 'جستجو', 'تماس', 'فهرست'],
            array_column($props['mobile_bottom_bar_items'] ?? [], 'label')
        );
        $this->assertStringNotContainsString('corp-hero', $props['custom_html']);
        $this->assertStringNotContainsString('<title', $props['custom_html']);

        $rendered = (new BlockRenderer())->renderBlock($block);
        $this->assertStringContainsString('corp-style-minimal', $rendered);
        $this->assertStringContainsString('panel-divisions', $rendered);
        $this->assertStringContainsString('panel-investors', $rendered);
        $this->assertStringContainsString('corp-mega-layout', $rendered);
        $this->assertStringContainsString('corp-mega-grid--2col', $rendered);
        $this->assertStringContainsString('corp-mega-featured', $rendered);
        $this->assertStringContainsString('corp-mega-footer', $rendered);
        $this->assertStringContainsString('mobileDrawer', $rendered);
        $this->assertStringContainsString('--corp-accent: #0F172A', $rendered);
        $this->assertStringNotContainsString('data-tb-block-type="nav_header_mobile_bottom_bar"', $rendered);
    }

    public function test_floating_island_corporate_header_4_full_fidelity_extract_and_render(): void
    {
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><title>گروه صنعتی آرسین — استایل جزیره شناور</title></head>'
            . '<body class="corp-style-floating">'
            . '<header id="siteHeader" class="corp-header corp-style-floating">'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<a href="#" class="corp-brand"><span class="corp-logo-box"><svg></svg></span><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav">'
            . '<a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions"><span>حوزه‌های فعالیت</span></a>'
            . '<a href="#standards" class="corp-nav-link">پروژه‌ها</a>'
            . '<a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors"><span>امور سهامداران</span></a>'
            . '<a href="#standards" class="corp-nav-link">درباره ما</a>'
            . '<a href="#export" class="corp-nav-link">اخبار</a>'
            . '</nav>'
            . '<div class="corp-actions">'
            . '<button type="button" class="corp-icon-btn" data-open-search aria-label="جستجو"></button>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a>'
            . '<button type="button" class="corp-menu-btn" data-open-drawer aria-label="باز کردن منو"></button>'
            . '</div></div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><p class="corp-mega-heading">شرکت‌ها و دپارتمان‌های تخصصی</p><div class="corp-mega-grid"><a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span><span class="corp-mega-desc">طراحی و اجرای تأسیسات پالایشگاهی</span></a></div></div></div></div>'
            . '<div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><p class="corp-mega-heading">شفافیت و گزارش‌دهی مالی</p><div class="corp-mega-grid"><a href="#customize" class="corp-mega-item"><span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span><span class="corp-mega-desc">دسترسی به گزارش‌های فصلی</span></a></div></div></div></div>'
            . '</header>'
            . '<div id="mobileDrawer" class="corp-drawer-root" hidden><aside class="corp-drawer-panel">'
            . '<div class="corp-drawer-head"><span class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></span><button type="button" data-close-drawer>✕</button></div>'
            . '<div class="corp-drawer-body"><button type="button" class="corp-drawer-search" data-open-search><span>جستجو در خدمات و مطالب...</span></button></div>'
            . '<div class="corp-drawer-foot"><a href="#contact" class="corp-cta corp-cta-drawer">درخواست جلسه</a><a href="tel:۰۲۱۸۸۵۰۴۲۱۰" dir="ltr">۰۲۱-۸۸۵۰۴۲۱۰</a></div>'
            . '</aside></div>'
            . '<nav class="corp-bottom-nav"><div class="corp-bottom-nav-inner">'
            . '<a href="#" class="corp-bnav-item is-active" data-bnav-tab="home"><span class="corp-bnav-label">خانه</span></a>'
            . '<a href="#services" class="corp-bnav-item" data-bnav-tab="services"><span class="corp-bnav-label">محصولات</span></a>'
            . '<a href="#contact" class="corp-bnav-item is-center" data-bnav-tab="action"><span class="corp-bnav-center-badge"><svg></svg></span><span class="corp-bnav-label">شروع</span></a>'
            . '<button type="button" class="corp-bnav-item" data-open-search data-bnav-tab="search"><span class="corp-bnav-label">جستجو</span></button>'
            . '<button type="button" class="corp-bnav-item" data-open-drawer data-bnav-tab="menu"><span class="corp-bnav-label">منو</span></button>'
            . '</div></nav>'
            . '<div id="searchModal" class="corp-search-overlay" hidden><input id="searchInput" type="search" /><button type="button" data-close-search>✕</button></div>'
            . '<main class="corp-hero"><h1>04. استایل جزیره شناور</h1></main>'
            . '</body></html>';

        $css = ':root { --corp-page-bg: #090D16; --corp-surface: rgba(255, 255, 255, 0.88); --corp-accent: #0F5132; --corp-cta-bg: #0F5132; --corp-panel-bg: #FFFFFF; }'
            . '.corp-header { position: fixed; top: 14px; inset-inline: 0; z-index: 100; padding-inline: 14px; }'
            . '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; z-index: 120; }'
            . '.corp-bnav-center-badge { background: var(--corp-accent); }';

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 4',
            'html' => $html,
            'css' => $css,
            'js' => '',
        ], 'header', 'header-hdr-shrkty-4');

        foreach ($result['warnings'] as $warning) {
            $this->assertStringNotContainsString('رنگ نامعتبر در کلید', $warning);
        }

        $block = $result['blocks'][0];
        $props = $block['props'];
        $this->assertSame('گروه صنعتی آرسین', $props['logo_text']);
        $this->assertSame('', $props['bg_color']);
        $this->assertSame('', $props['text_color']);
        $this->assertCount(5, $props['nav_links']);
        $this->assertTrue((bool) ($props['mobile_bottom_bar_enable'] ?? false));
        $this->assertSame(
            ['خانه', 'محصولات', 'شروع', 'جستجو', 'منو'],
            array_column($props['mobile_bottom_bar_items'] ?? [], 'label')
        );
        $this->assertStringNotContainsString('corp-hero', $props['custom_html']);
        $this->assertStringNotContainsString('<title', $props['custom_html']);

        $rendered = (new BlockRenderer())->renderBlock($block);
        $this->assertStringContainsString('corp-style-floating', $rendered);
        $this->assertStringContainsString('panel-divisions', $rendered);
        $this->assertStringContainsString('panel-investors', $rendered);
        $this->assertStringContainsString('corp-mega-grid', $rendered);
        $this->assertStringContainsString('mobileDrawer', $rendered);
        $this->assertStringContainsString('corp-bnav-center-badge', $rendered);
        $this->assertStringContainsString('searchModal', $rendered);
        $this->assertStringContainsString('--corp-accent: #0F5132', $rendered);
        $this->assertStringContainsString('--corp-surface: rgba(255, 255, 255, 0.88)', $rendered);
        $this->assertStringNotContainsString('data-tb-block-type="nav_header_mobile_bottom_bar"', $rendered);
    }

    public function test_floating_island_header_4_megamenu_hidden_rule_and_z_index_isolation(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-floating">'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<a href="#" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav">'
            . '<a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions"><span>حوزه‌های فعالیت</span></a>'
            . '<a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors"><span>امور سهامداران</span></a>'
            . '</nav></div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><div class="corp-mega-layout"><div class="corp-mega-main"><div><p class="corp-mega-heading">شرکت‌ها و دپارتمان‌های تخصصی</p><div class="corp-mega-grid corp-mega-grid--2col">'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span><span class="corp-mega-desc">طراحی و اجرای تأسیسات پالایشگاهی و خطوط انتقال</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نیروگاه و انرژی خورشیدی</span><span class="corp-mega-desc">تولید پاک و توسعه نیروگاه‌های مقیاس صنعتی</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">مهندسی و ساخت (EPC)</span><span class="corp-mega-desc">مدیریت کلیددر‌دست پروژه‌های ملی و زیرساختی</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">لجستیک و بازرگانی بین‌الملل</span><span class="corp-mega-desc">زنجیره تأمین مواد اولیه و صادرات منطقه‌ای</span></a>'
            . '</div></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا · ۰۲۱-۸۸۵۰۴۲۱۰</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div>'
            . '<a href="#patterns" class="corp-mega-featured"><div class="corp-mega-featured-media"><img src="/images/storefront-v1/laptop-featured.avif" alt="پروژه شاخص" /><span class="corp-mega-featured-badge">پروژه شاخص</span></div><div class="corp-mega-featured-body"><strong class="corp-mega-featured-title">مجتمع تحقیق و مهندسی انرژی غرب</strong><p class="corp-mega-featured-desc">بهره‌برداری از نخستین پردیس هوشمند پایش انرژی.</p><span class="corp-mega-featured-cta">مطالعه گزارش پروژه ←</span></div></a>'
            . '</div></div></div></div>'
            . '<div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><div class="corp-mega-layout"><div class="corp-mega-main"><div><p class="corp-mega-heading">شفافیت و گزارش‌دهی مالی</p><div class="corp-mega-grid corp-mega-grid--2col">'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span><span class="corp-mega-desc">دسترسی به گزارش‌های فصلی و سالانه گروه</span></a>'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">تقویم مجامع و اطلاعیه‌ها</span><span class="corp-mega-desc">برنامه زمان‌بندی مجامع عمومی و تقسیم سود</span></a>'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">حاکمیت شرکتی</span><span class="corp-mega-desc">منشور اخلاقی، کمیته‌های تخصصی و اعضای هیئت‌مدیره</span></a>'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">گزارش توسعه پایدار</span><span class="corp-mega-desc">عملکرد زیست‌محیطی و مسئولیت اجتماعی هلدینگ</span></a>'
            . '</div></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا · ۰۲۱-۸۸۵۰۴۲۱۰</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div>'
            . '<a href="#customize" class="corp-mega-featured"><div class="corp-mega-featured-media"><img src="/images/storefront-v1/laptop-featured.avif" alt="گزارش سالانه" /><span class="corp-mega-featured-badge">گزارش سالانه ۱۴۰۴</span></div><div class="corp-mega-featured-body"><strong class="corp-mega-featured-title">عملکرد مالی و چشم‌انداز راهبردی</strong><p class="corp-mega-featured-desc">خلاصه دستاوردهای عملیاتی و رشد صادرات.</p><span class="corp-mega-featured-cta">مشاهده خلاصه گزارش ←</span></div></a>'
            . '</div></div></div></div>'
            . '</header>';

        $css = ':root { --corp-surface: rgba(255, 255, 255, 0.88); --corp-panel-bg: #FFFFFF; --corp-accent: #0F5132; }'
            . '.corp-header { position: fixed; top: 14px; inset-inline: 0; z-index: 140; padding-inline: 14px; }'
            . '.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; margin-top: 0; padding-top: 10px; padding-inline: 14px; z-index: 150; }'
            . '.corp-mega-wrap[hidden] { display: none !important; }'
            . '.corp-mega-layout { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 32px; align-items: stretch; }'
            . '.corp-mega-grid--2col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 24px; }'
            . '.corp-mega-footer { margin-top: 24px; padding-top: 14px; }'
            . '.corp-mega-featured { display: flex; flex-direction: column; }';

        $js = "document.addEventListener('DOMContentLoaded', () => { let closeTimer = null; const triggers = document.querySelectorAll('[data-menu-trigger]'); const panels = document.querySelectorAll('[data-menu-panel]'); document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { panels.forEach((p) => { p.hidden = true; }); triggers.forEach((t) => t.setAttribute('aria-expanded', 'false')); } }); });";

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 4',
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ], 'header', 'header-hdr-shrkty-4');

        $rendered = (new BlockRenderer())->renderBlock($result['blocks'][0]);

        $this->assertStringContainsString('z-index: 140', $rendered);
        $this->assertStringContainsString('z-index: 150', $rendered);
        $this->assertStringContainsString('top: 100%', $rendered);
        $this->assertStringContainsString('padding-top: 10px', $rendered);
        $this->assertStringContainsString('.corp-mega-wrap[hidden]', $rendered);
        $this->assertStringContainsString('display: none !important', $rendered);
        $this->assertStringContainsString('corp-mega-layout', $rendered);
        $this->assertStringContainsString('corp-mega-grid--2col', $rendered);
        $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 1fr))', $rendered);
        $this->assertStringContainsString('corp-mega-featured', $rendered);
        $this->assertStringContainsString('corp-mega-featured-badge', $rendered);
        $this->assertStringContainsString('corp-mega-featured-cta', $rendered);
        $this->assertStringContainsString('corp-mega-footer', $rendered);
        $this->assertStringContainsString('نفت، گاز و پتروشیمی', $rendered);
        $this->assertStringContainsString('لجستیک و بازرگانی بین‌الملل', $rendered);
        $this->assertStringContainsString('صورت‌های مالی حسابرسی‌شده', $rendered);
        $this->assertStringContainsString('گزارش توسعه پایدار', $rendered);
        $this->assertStringContainsString('closeTimer', $rendered);
        $this->assertStringContainsString("e.key === 'Escape'", $rendered);

        // Ensure Base Header cta-bg/cta-color overrides never turn .corp-mega-featured-cta into a solid button box
        $renderedWithCta = (new BlockRenderer())->renderBlock([
            'id' => 'hdr_corp_glass_cta_test',
            'type' => 'nav_header',
            'props' => array_replace($result['blocks'][0]['props'], [
                'cta_bg_color' => '#1E3A8A',
                'cta_text_color' => '#FFFFFF',
                'custom_texts' => [],
                'custom_links' => [],
            ]),
        ]);
        $this->assertStringContainsString(':not([class*="featured-cta"])', $renderedWithCta);
    }

    public function test_editorial_split_corporate_header_5_full_fidelity_extract_and_render(): void
    {
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><title>گروه صنعتی آرسین — استایل تحریریه متقارن</title></head>'
            . '<body class="corp-style-editorial">'
            . '<header id="siteHeader" class="corp-header corp-style-editorial">'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<nav class="corp-nav corp-nav-split" aria-label="منوی راست">'
            . '<a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions"><span>حوزه‌های فعالیت</span></a>'
            . '<a href="#standards" class="corp-nav-link">پروژه‌ها</a>'
            . '</nav>'
            . '<a href="#" class="corp-brand"><span class="corp-logo-box"><svg></svg></span><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<div class="corp-actions corp-actions-split">'
            . '<nav class="corp-nav" aria-label="منوی چپ">'
            . '<a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors"><span>امور سهامداران</span></a>'
            . '<a href="#standards" class="corp-nav-link">درباره ما</a>'
            . '</nav>'
            . '<button type="button" class="corp-icon-btn" data-open-search aria-label="جستجو"></button>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a>'
            . '</div>'
            . '<button type="button" class="corp-menu-btn" data-open-drawer aria-label="باز کردن منو"></button>'
            . '</div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><p class="corp-mega-heading">شرکت‌ها و دپارتمان‌های تخصصی</p><div class="corp-mega-grid"><a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span><span class="corp-mega-desc">طراحی و اجرای تأسیسات پالایشگاهی</span></a></div></div></div></div>'
            . '<div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><p class="corp-mega-heading">شفافیت و گزارش‌دهی مالی</p><div class="corp-mega-grid"><a href="#customize" class="corp-mega-item"><span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span><span class="corp-mega-desc">دسترسی به گزارش‌های فصلی</span></a></div></div></div></div>'
            . '</header>'
            . '<div id="mobileDrawer" class="corp-drawer-root" hidden><aside class="corp-drawer-panel">'
            . '<div class="corp-drawer-head"><span class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></span><button type="button" data-close-drawer>✕</button></div>'
            . '<div class="corp-drawer-body"><button type="button" class="corp-drawer-search" data-open-search><span>جستجو در خدمات و مطالب...</span></button></div>'
            . '<div class="corp-drawer-foot"><a href="#contact" class="corp-cta corp-cta-drawer">درخواست جلسه</a><a href="tel:۰۲۱۸۸۵۰۴۲۱۰" dir="ltr">۰۲۱-۸۸۵۰۴۲۱۰</a></div>'
            . '</aside></div>'
            . '<nav class="corp-bottom-nav"><div class="corp-bottom-nav-inner">'
            . '<a href="#" class="corp-bnav-item is-active" data-bnav-tab="home"><span class="corp-bnav-label">آغاز</span></a>'
            . '<a href="#services" class="corp-bnav-item" data-bnav-tab="services"><span class="corp-bnav-label">آثار</span></a>'
            . '<a href="#contact" class="corp-bnav-item is-center" data-bnav-tab="action"><span class="corp-bnav-center-badge"><svg></svg></span><span class="corp-bnav-label">مشاوره</span></a>'
            . '<button type="button" class="corp-bnav-item" data-open-search data-bnav-tab="search"><span class="corp-bnav-label">آرشیو</span></button>'
            . '<button type="button" class="corp-bnav-item" data-open-drawer data-bnav-tab="menu"><span class="corp-bnav-label">نمایه</span></button>'
            . '</div></nav>'
            . '<div id="searchModal" class="corp-search-overlay" hidden><input id="searchInput" type="search" /><button type="button" data-close-search>✕</button></div>'
            . '<main class="corp-hero"><h1>05. استایل تحریریه متقارن</h1></main>'
            . '</body></html>';

        $css = ':root { --corp-page-bg: #FAFAFA; --corp-page-text: #0F172A; --corp-surface: #FFFFFF; --corp-text: #0F172A; --corp-nav-text: #475569; --corp-muted: #64748B; --corp-border: #E2E8F0; --corp-panel-bg: #FFFFFF; --corp-panel-hover: #F8FAFC; --corp-accent: #0F172A; --corp-cta-bg: #0F172A; --corp-cta-text: #FFFFFF; --corp-radius: 8px; }'
            . '.corp-header { position: sticky; top: 0; inset-inline: 0; z-index: 140; }'
            . '.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; z-index: 150; }'
            . '.corp-mega-wrap[hidden] { display: none !important; }'
            . '@media (min-width: 900px) { .corp-style-editorial .corp-bar-inner { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 24px; } }';

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 5',
            'html' => $html,
            'css' => $css,
            'js' => '',
        ], 'header', 'header-hdr-shrkty-5');

        foreach ($result['warnings'] as $warning) {
            $this->assertStringNotContainsString('رنگ نامعتبر در کلید', $warning);
        }

        $block = $result['blocks'][0];
        $props = $block['props'];
        $this->assertSame('گروه صنعتی آرسین', $props['logo_text']);
        $this->assertSame('', $props['bg_color']);
        $this->assertSame('', $props['text_color']);
        $this->assertCount(4, $props['nav_links']);
        $this->assertTrue((bool) ($props['mobile_bottom_bar_enable'] ?? false));
        $this->assertSame(
            ['آغاز', 'آثار', 'مشاوره', 'آرشیو', 'نمایه'],
            array_column($props['mobile_bottom_bar_items'] ?? [], 'label')
        );
        $this->assertStringNotContainsString('corp-hero', $props['custom_html']);
        $this->assertStringNotContainsString('<title', $props['custom_html']);

        $rendered = (new BlockRenderer())->renderBlock($block);
        $this->assertStringContainsString('corp-style-editorial', $rendered);
        $this->assertStringContainsString('corp-nav-split', $rendered);
        $this->assertStringContainsString('corp-actions-split', $rendered);
        $this->assertStringContainsString('panel-divisions', $rendered);
        $this->assertStringContainsString('panel-investors', $rendered);
        $this->assertStringContainsString('mobileDrawer', $rendered);
        $this->assertStringContainsString('corp-bnav-center-badge', $rendered);
        $this->assertStringContainsString('searchModal', $rendered);
        $this->assertStringContainsString('--corp-page-bg: #FAFAFA', $rendered);
        $this->assertStringContainsString('--corp-surface: #FFFFFF', $rendered);
        $this->assertStringContainsString('--corp-accent: #0F172A', $rendered);
        $this->assertStringContainsString('.corp-mega-wrap[hidden]', $rendered);
        $this->assertStringContainsString('z-index: 140', $rendered);
        $this->assertStringContainsString('z-index: 150', $rendered);
        $this->assertStringNotContainsString('data-tb-block-type="nav_header_mobile_bottom_bar"', $rendered);
    }

    public function test_editorial_split_header_5_megamenu_two_part_layout_and_hover_guard(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-editorial">'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<nav class="corp-nav corp-nav-split"><a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions"><span>حوزه‌های فعالیت</span></a></nav>'
            . '<a href="#" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<div class="corp-actions corp-actions-split"><nav class="corp-nav"><a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors"><span>امور سهامداران</span></a></nav></div>'
            . '</div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><div class="corp-mega-layout"><div class="corp-mega-main"><div><p class="corp-mega-heading">شرکت‌ها و دپارتمان‌های تخصصی</p><div class="corp-mega-grid corp-mega-grid--2col">'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span><span class="corp-mega-desc">طراحی و اجرای تأسیسات پالایشگاهی و خطوط انتقال</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نیروگاه و انرژی خورشیدی</span><span class="corp-mega-desc">تولید پاک و توسعه نیروگاه‌های مقیاس صنعتی</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">مهندسی و ساخت (EPC)</span><span class="corp-mega-desc">مدیریت کلیددر‌دست پروژه‌های ملی و زیرساختی</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">لجستیک و بازرگانی بین‌الملل</span><span class="corp-mega-desc">زنجیره تأمین مواد اولیه و صادرات منطقه‌ای</span></a>'
            . '</div></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا · ۰۲۱-۸۸۵۰۴۲۱۰</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div>'
            . '<a href="#patterns" class="corp-mega-featured"><div class="corp-mega-featured-media"><img src="/images/storefront-v1/laptop-featured.avif" alt="مجتمع تحقیق و مهندسی انرژی غرب" /><span class="corp-mega-featured-badge">پروژه شاخص</span></div><div class="corp-mega-featured-body"><strong class="corp-mega-featured-title">مجتمع تحقیق و مهندسی انرژی غرب</strong><p class="corp-mega-featured-desc">بهره‌برداری از نخستین پردیس هوشمند پایش انرژی.</p><span class="corp-mega-featured-cta">مطالعه گزارش پروژه ←</span></div></a>'
            . '</div></div></div></div>'
            . '<div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><div class="corp-mega-layout"><div class="corp-mega-main"><div><p class="corp-mega-heading">شفافیت و گزارش‌دهی مالی</p><div class="corp-mega-grid corp-mega-grid--2col">'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span><span class="corp-mega-desc">دسترسی به گزارش‌های فصلی و سالانه گروه</span></a>'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">تقویم مجامع و اطلاعیه‌ها</span><span class="corp-mega-desc">برنامه زمان‌بندی مجامع عمومی و تقسیم سود</span></a>'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">حاکمیت شرکتی</span><span class="corp-mega-desc">منشور اخلاقی، کمیته‌های تخصصی و اعضای هیئت‌مدیره</span></a>'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">گزارش توسعه پایدار</span><span class="corp-mega-desc">عملکرد زیست‌محیطی و مسئولیت اجتماعی هلدینگ</span></a>'
            . '</div></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا · ۰۲۱-۸۸۵۰۴۲۱۰</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div>'
            . '<a href="#customize" class="corp-mega-featured"><div class="corp-mega-featured-media"><img src="/images/storefront-v1/laptop-featured.avif" alt="عملکرد مالی و چشم‌انداز راهبردی" /><span class="corp-mega-featured-badge">گزارش سالانه ۱۴۰۴</span></div><div class="corp-mega-featured-body"><strong class="corp-mega-featured-title">عملکرد مالی و چشم‌انداز راهبردی</strong><p class="corp-mega-featured-desc">خلاصه دستاوردهای عملیاتی و رشد صادرات.</p><span class="corp-mega-featured-cta">مشاهده خلاصه گزارش ←</span></div></a>'
            . '</div></div></div></div>'
            . '</header>';

        $css = ':root { --corp-surface: #FFFFFF; --corp-panel-bg: #FFFFFF; --corp-accent: #0F172A; --corp-border: #E2E8F0; --corp-text: #0F172A; --corp-muted: #64748B; }'
            . '.corp-header { position: sticky; top: 0; inset-inline: 0; z-index: 140; }'
            . '.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; z-index: 150; }'
            . '.corp-mega-wrap[hidden] { display: none !important; }'
            . '.corp-mega-layout { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 32px; align-items: stretch; }'
            . '.corp-mega-grid--2col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 24px; }'
            . '.corp-mega-footer { margin-top: 24px; padding-top: 14px; }'
            . '.corp-mega-featured { display: flex; flex-direction: column; }';

        $js = "document.addEventListener('DOMContentLoaded', () => { let closeTimer = null; const triggers = document.querySelectorAll('[data-menu-trigger]'); const panels = document.querySelectorAll('[data-menu-panel]'); document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { panels.forEach((p) => { p.hidden = true; }); triggers.forEach((t) => t.setAttribute('aria-expanded', 'false')); } }); });";

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 5',
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ], 'header', 'header-hdr-shrkty-5');

        foreach ($result['warnings'] as $warning) {
            $this->assertStringNotContainsString('رنگ نامعتبر در کلید', $warning);
        }

        $rendered = (new BlockRenderer())->renderBlock($result['blocks'][0]);

        $this->assertStringContainsString('corp-style-editorial', $rendered);
        $this->assertStringContainsString('corp-mega-layout', $rendered);
        $this->assertStringContainsString('corp-mega-grid--2col', $rendered);
        $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 1fr))', $rendered);
        $this->assertStringContainsString('corp-mega-featured', $rendered);
        $this->assertStringContainsString('corp-mega-featured-badge', $rendered);
        $this->assertStringContainsString('corp-mega-featured-title', $rendered);
        $this->assertStringContainsString('corp-mega-featured-desc', $rendered);
        $this->assertStringContainsString('corp-mega-featured-cta', $rendered);
        $this->assertStringContainsString('corp-mega-footer', $rendered);
        $this->assertStringContainsString('.corp-mega-wrap[hidden]', $rendered);
        $this->assertStringContainsString('display: none !important', $rendered);
        $this->assertStringContainsString('z-index: 140', $rendered);
        $this->assertStringContainsString('z-index: 150', $rendered);
        $this->assertStringContainsString('--corp-accent: #0F172A', $rendered);
        $this->assertStringContainsString('closeTimer', $rendered);
        $this->assertStringContainsString("e.key === 'Escape'", $rendered);
        $this->assertStringContainsString('پروژه شاخص', $rendered);
        $this->assertStringContainsString('گزارش سالانه ۱۴۰۴', $rendered);
        $this->assertStringContainsString('ارتباط با واحد مشاوره', $rendered);
    }

    public function test_corporate_header_1_base_props_override_css_vars_and_preserve_glass_panel_bg(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-glass">'
            . '<div class="corp-utility"><span>تهران، بلوار نلسون ماندلا</span><a href="tel:02188504210">۰۲۱-۸۸۵۰۴۲۱۰</a></div>'
            . '<div class="corp-bar"><a href="#" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav"><a href="#patterns" class="corp-nav-link">حوزه‌های فعالیت</a></nav>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a></div></header>';

        $css = ':root {'
            . ' --corp-container: 1280px;'
            . ' --corp-height: 72px;'
            . ' --corp-nav-gap: 32px;'
            . ' --corp-page-bg: #FAFAFA;'
            . ' --corp-page-text: #0F172A;'
            . ' --corp-surface: rgba(255, 255, 255, 0.88);'
            . ' --corp-text: #0F172A;'
            . ' --corp-nav-text: #475569;'
            . ' --corp-muted: #64748B;'
            . ' --corp-border: #E2E8F0;'
            . ' --corp-panel-bg: #FFFFFF;'
            . ' --corp-panel-hover: #F8FAFC;'
            . ' --corp-accent: #1E3A8A;'
            . ' --corp-cta-bg: #1E3A8A;'
            . ' --corp-cta-text: #FFFFFF;'
            . ' --corp-radius: 12px;'
            . ' }';

        $props = [
            '_preset_slug' => 'header-hdr-shrkty-1',
            'custom_render_mode' => 'full_fidelity',
            'custom_html' => $html,
            'custom_css' => $css,
            'custom_css_vars' => [],
            '_ff_baseline' => [
                'logo_text' => 'گروه صنعتی آرسین',
                'cta_text' => 'درخواست جلسه',
                'cta_url' => '#contact',
                'topbar_phone' => '02188504210',
                'topbar_address' => 'تهران، بلوار نلسون ماندلا',
                'bg_color' => 'rgba(255, 255, 255, 0.88)',
                'text_color' => '#0F172A',
            ],
            'bg_color' => 'rgba(255, 255, 255, 0.88)',
            'text_color' => '#0F172A',
            'menu_color' => '#334155',
            'menu_bg_hover' => '#E0F2FE',
            'border_bottom_color' => '#CBD5E1',
            'cta_bg_color' => '#0F766E',
            'cta_text_color' => '#F8FAFC',
            'min_height' => 84,
            'header_radius' => 16,
            'menu_gap' => 24,
            'content_max_width' => 1440,
            'cta_text' => 'رزرو مشاوره',
            'topbar_address' => 'تهران، خیابان ولیعصر',
        ];

        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml, $outCss] = $engine->apply($html, $css, $props);

        // Glass bg_color must stay on --corp-surface and never overwrite opaque --corp-panel-bg
        $this->assertStringContainsString('--corp-surface: rgba(255, 255, 255, 0.88);', $outCss);
        $this->assertStringContainsString('--corp-panel-bg: #FFFFFF;', $outCss);

        // Base Style overrides flow cleanly into matching --corp-* variables even with empty custom_css_vars
        $this->assertStringContainsString('--corp-nav-text: #334155;', $outCss);
        $this->assertStringContainsString('--corp-panel-hover: #E0F2FE;', $outCss);
        $this->assertStringContainsString('--corp-border: #CBD5E1;', $outCss);
        $this->assertStringContainsString('--corp-cta-bg: #0F766E;', $outCss);
        $this->assertStringContainsString('--corp-accent: #0F766E;', $outCss);
        $this->assertStringContainsString('--corp-cta-text: #F8FAFC;', $outCss);
        $this->assertStringContainsString('--corp-height: 84px;', $outCss);
        $this->assertStringContainsString('--corp-radius: 16px;', $outCss);
        $this->assertStringContainsString('--corp-nav-gap: 24px;', $outCss);
        $this->assertStringContainsString('--corp-container: 1440px;', $outCss);

        // Base Content overrides update real header markup
        $this->assertStringContainsString('رزرو مشاوره', $outHtml);
        $this->assertStringContainsString('تهران، خیابان ولیعصر', $outHtml);

        // Extra palette groups and raw var box must be completely removed for header-hdr-shrkty-1
        $studioView = (string) file_get_contents(resource_path('views/admin/canvas-assets/partials/live-studio.blade.php'));
        $inspectorView = (string) file_get_contents(base_path('packages/saas-platform/modules/theme-runtime/resources/views/canvas/region-fidelity-inspector.blade.php'));
        $this->assertStringNotContainsString('data-header-palette="header-hdr-shrkty-1"', $studioView);
        $this->assertStringNotContainsString('renderCorpHeader1PaletteGroups', $studioView);
        $this->assertStringContainsString('parseCssColorToHex', $studioView);
        $this->assertStringContainsString('applyCorpHeader1PropSync', $studioView);
        $this->assertStringNotContainsString('data-header-palette="header-hdr-shrkty-1"', $inspectorView);
        $this->assertStringNotContainsString('corpHeader1Groups()', $inspectorView);
        $this->assertStringContainsString('!isCorpHeader1()', $inspectorView);
    }

    public function test_corporate_header_1_mega_title_subtitle_description_replace_in_full_fidelity(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-glass">'
            . '<div class="corp-bar"><a href="#" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a></div>'
            . '<nav class="corp-nav">'
            . '<a href="#divisions" class="corp-nav-link">حوزه‌های فعالیت</a>'
            . '</nav>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden>'
            . '<div class="corp-mega-panel"><div class="corp-mega-head">'
            . '<div style="font-size:13px;font-weight:700;color:#0f172a;">نفت، گاز و پتروشیمی</div>'
            . '<div style="font-size:11.5px;color:#64748b;margin-top:2px;">تمام ابزارهای صنعت energia</div>'
            . '</div><div class="corp-mega-grid">'
            . '<a href="#patterns" class="corp-mega-item">'
            . '<span class="corp-mega-label">نفت خام</span>'
            . '<span class="tb-corp-mega-desc">شرح کوتاه نفت خام</span>'
            . '</a>'
            . '</div></div></div>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a></div></header>';

        $css = ':root { --corp-surface: rgba(255, 255, 255, 0.88); --corp-accent: #1E3A8A; }';

        $props = [
            '_preset_slug' => 'header-hdr-shrkty-1',
            'custom_render_mode' => 'full_fidelity',
            'custom_html' => $html,
            'custom_css' => $css,
            'custom_css_vars' => [],
            '_ff_baseline' => [
                'logo_text' => 'گروه صنعتی آرسین',
                'cta_text' => 'درخواست جلسه',
                'cta_url' => '#contact',
                'nav_links' => [
                    [
                        'label' => 'حوزه‌های فعالیت',
                        'url' => '#divisions',
                        'mega_title' => 'نفت، گاز و پتروشیمی',
                        'mega_subtitle' => 'تمام ابزارهای صنعت energia',
                        'description' => 'شرح کوتاه نفت خام',
                    ],
                ],
            ],
            'nav_links' => [
                [
                    'label' => 'حوزه‌های فعالیت',
                    'url' => '#divisions',
                    'mega_title' => ' энергетика modernen',
                    'mega_subtitle' => ' completo strumenti aziendali',
                    'description' => 'توضیح جدید آیتم',
                ],
            ],
            'cta_text' => 'رزرو مشاوره',
        ];

        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml, $outCss] = $engine->apply($html, $css, $props);

        // mega_title replaced in mega panel header
        $this->assertStringContainsString('энергетика modernen', $outHtml);
        $this->assertStringNotContainsString('نفت، گاز و پتروشیمی', $outHtml);

        // mega_subtitle replaced in mega panel header
        $this->assertStringContainsString('completo strumenti aziendali', $outHtml);
        $this->assertStringNotContainsString('تمام ابزارهای صنعت energia', $outHtml);

        // description replaced in mega item
        $this->assertStringContainsString('توضیح جدید آیتم', $outHtml);
        $this->assertStringNotContainsString('شرح کوتاه نفت خام', $outHtml);

        // cta_text replaced
        $this->assertStringContainsString('رزرو مشاوره', $outHtml);
        $this->assertStringNotContainsString('درخواست جلسه', $outHtml);
    }

    public function test_corporate_header_1_phone_and_cta2_replace_in_full_fidelity(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-glass">'
            . '<div class="corp-utility"><span>تهران، بلوار نلسون ماندلا</span><a href="tel:02188504210">02188504210</a></div>'
            . '<div class="corp-bar"><a href="#" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a></div>'
            . '<a href="/login" class="corp-cta--secondary">ورود</a></div></header>';

        $css = ':root { --corp-surface: rgba(255, 255, 255, 0.88); }';

        $props = [
            '_preset_slug' => 'header-hdr-shrkty-1',
            'custom_render_mode' => 'full_fidelity',
            'custom_html' => $html,
            'custom_css' => $css,
            'custom_css_vars' => [],
            '_ff_baseline' => [
                'topbar_phone' => '02188504210',
                'cta2_text' => 'ورود',
                'cta2_url' => '/login',
            ],
            'topbar_phone' => '02188504211',
            'cta2_text' => 'ثبت‌نام سریع',
            'cta2_url' => '/register',
        ];

        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml, $outCss] = $engine->apply($html, $css, $props);

        // phone replaced (text content updated; href attribute kept as authored)
        $this->assertStringContainsString('02188504211', $outHtml);
        $this->assertStringNotContainsString('>02188504210<', $outHtml);

        // cta2_text replaced
        $this->assertStringContainsString('ثبت‌نام سریع', $outHtml);
        $this->assertStringNotContainsString('ورود', $outHtml);
    }

    public function test_corporate_header_1_cta_style_css_vars_bridge_for_solid_color(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-glass">'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a></div></header>';

        $css = ':root { --corp-accent: #1E3A8A; --corp-cta-bg: #1E3A8A; --corp-cta-text: #FFFFFF; }';

        $props = [
            '_preset_slug' => 'header-hdr-shrkty-1',
            'custom_render_mode' => 'full_fidelity',
            'custom_html' => $html,
            'custom_css' => $css,
            'custom_css_vars' => [],
            '_ff_baseline' => [
                'cta_bg_color' => '#1E3A8A',
                'cta_text_color' => '#FFFFFF',
            ],
            'cta_bg_color' => '#0F766E',
            'cta_text_color' => '#F8FAFC',
        ];

        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();
        [$outHtml, $outCss] = $engine->apply($html, $css, $props);

        // CTA style vars bridged to --corp-* variables
        $this->assertStringContainsString('--corp-cta-bg: #0F766E;', $outCss);
        $this->assertStringContainsString('--corp-accent: #0F766E;', $outCss);
        $this->assertStringContainsString('--corp-cta-text: #F8FAFC;', $outCss);
    }

    public function test_corporate_header_1_exact_source_strips_title_and_hero_and_preserves_glass_vars(): void
    {
        $html = '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="UTF-8" />'
            . '<title>گروه صنعتی آرسین — استایل شفاف مدرن و مگا‌منو</title></head>'
            . '<body class="corp-style-glass">'
            . '<header id="siteHeader" class="corp-header corp-style-glass">'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<a href="#" class="corp-brand"><span class="corp-logo-box"><svg></svg></span><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav" aria-label="منوی اصلی">'
            . '<a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions"><span>حوزه‌های فعالیت</span></a>'
            . '<a href="#standards" class="corp-nav-link">پروژه‌ها</a>'
            . '<a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors"><span>امور سهامداران</span></a>'
            . '<a href="#standards" class="corp-nav-link">درباره ما</a>'
            . '<a href="#export" class="corp-nav-link">اخبار</a>'
            . '</nav>'
            . '<div class="corp-actions"><button type="button" class="corp-icon-btn" data-open-search aria-label="جستجو"></button>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a>'
            . '<button type="button" class="corp-menu-btn" data-open-drawer aria-label="باز کردن منو"></button></div>'
            . '</div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-mega-grid">'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span></a>'
            . '</div></div></div>'
            . '<div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-mega-grid">'
            . '<a href="#customize" class="corp-mega-item"><span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span></a>'
            . '</div></div></div>'
            . '</header>'
            . '<div id="mobileDrawer" class="corp-drawer-root" hidden><a href="tel:۰۲۱۸۸۵۰۴۲۱۰" dir="ltr">۰۲۱-۸۸۵۰۴۲۱۰</a></div>'
            . '<nav class="corp-bottom-nav"><div class="corp-bottom-nav-inner"><a href="#" class="corp-bnav-item is-active">خانه</a></div></nav>'
            . '<main class="corp-hero"><h1>توسعه زیرساخت‌های صنعتی</h1></main>'
            . '</body></html>';

        $css = ':root { --corp-surface: rgba(255, 255, 255, 0.88); --corp-panel-bg: #FFFFFF; --corp-text: #0F172A; --corp-accent: #1E3A8A; --corp-cta-bg: #1E3A8A; --corp-cta-text: #FFFFFF; --corp-border: #E2E8F0; }'
            . '.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; z-index: 120; }'
            . '.corp-mega-wrap[hidden] { display: none !important; }'
            . '.corp-mega-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }'
            . '.corp-bottom-nav-inner { background: rgba(255, 255, 255, 0.88); }';

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 1',
            'html' => $html,
            'css' => $css,
            'js' => '',
        ], 'header', 'header-hdr-shrkty-1');

        foreach ($result['warnings'] as $warning) {
            $this->assertStringNotContainsString('رنگ نامعتبر در کلید', $warning);
        }

        $block = $result['blocks'][0];
        $this->assertStringNotContainsString('<title>', $block['props']['custom_html']);
        $this->assertStringNotContainsString('corp-hero', $block['props']['custom_html']);
        $this->assertStringNotContainsString('توسعه زیرساخت‌های صنعتی', $block['props']['custom_html']);
        $this->assertStringNotContainsString('corp-utility', $block['props']['custom_html']);

        $rendered = (new BlockRenderer())->renderBlock($block);
        $this->assertStringContainsString('corp-style-glass', $rendered);
        $this->assertStringContainsString('corp-mega-grid', $rendered);
        $this->assertStringContainsString('.corp-mega-wrap[hidden]', $rendered);
        $this->assertStringContainsString('z-index: 120', $rendered);
        $this->assertStringContainsString('tel:۰۲۱۸۸۵۰۴۲۱۰', $rendered);
        $this->assertStringContainsString('--corp-surface: rgba(255, 255, 255, 0.88);', $rendered);
        $this->assertStringContainsString('--corp-panel-bg: #FFFFFF;', $rendered);
        $this->assertStringContainsString('--corp-accent: #1E3A8A;', $rendered);
    }

    public function test_corporate_header_1_two_part_megamenu_renders_featured_card_2x2_grid_and_footer(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-glass">'
            . '<div class="corp-bar"><a href="#" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav"><a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions">حوزه‌های فعالیت</a></nav></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-container corp-mega-inner"><div class="corp-mega-layout">'
            . '<div class="corp-mega-main"><div><p class="corp-mega-heading">شرکت‌ها و دپارتمان‌های تخصصی</p><div class="corp-mega-grid corp-mega-grid--2col">'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نفت، گاز و پتروشیمی</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">نیروگاه و انرژی خورشیدی</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">مهندسی و ساخت (EPC)</span></a>'
            . '<a href="#patterns" class="corp-mega-item"><span class="corp-mega-title">لجستیک و بازرگانی بین‌الملل</span></a>'
            . '</div></div><div class="corp-mega-footer"><span>تهران، بلوار نلسون ماندلا · ۰۲۱-۸۸۵۰۴۲۱۰</span><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div>'
            . '<a href="#patterns" class="corp-mega-featured"><div class="corp-mega-featured-media"><img src="/images/storefront-v1/laptop-featured.avif" alt="مجتمع تحقیق و مهندسی انرژی غرب" /><span class="corp-mega-featured-badge">پروژه شاخص</span></div><div class="corp-mega-featured-body"><strong class="corp-mega-featured-title">مجتمع تحقیق و مهندسی انرژی غرب</strong><p class="corp-mega-featured-desc">بهره‌برداری از نخستین پردیس هوشمند پایش انرژی.</p><span class="corp-mega-featured-cta">مطالعه گزارش پروژه ←</span></div></a>'
            . '</div></div></div></div></header>';

        $css = ':root { --corp-surface: rgba(255, 255, 255, 0.88); --corp-panel-bg: #FFFFFF; --corp-accent: #1E3A8A; --corp-border: #E2E8F0; }'
            . '.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; z-index: 120; }'
            . '.corp-mega-wrap[hidden] { display: none !important; }'
            . '.corp-mega-layout { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 28px; align-items: stretch; }'
            . '.corp-mega-grid--2col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }'
            . '.corp-mega-footer { margin-top: 20px; padding-top: 14px; border-top: 1px solid var(--corp-border); }'
            . '.corp-mega-featured { display: flex; flex-direction: column; }';

        $js = "document.addEventListener('DOMContentLoaded', () => { let closeTimer = null; const panels = document.querySelectorAll('[data-menu-panel]'); document.addEventListener('keydown', (e) => { if (e.key === 'Escape') panels.forEach((p) => { p.hidden = true; }); }); });";

        $result = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class)->normalize([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 1',
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ], 'header', 'header-hdr-shrkty-1');

        foreach ($result['warnings'] as $warning) {
            $this->assertStringNotContainsString('رنگ نامعتبر در کلید', $warning);
        }

        $rendered = (new BlockRenderer())->renderBlock($result['blocks'][0]);

        $this->assertStringContainsString('corp-mega-layout', $rendered);
        $this->assertStringContainsString('corp-mega-grid--2col', $rendered);
        $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 1fr))', $rendered);
        $this->assertStringContainsString('corp-mega-featured', $rendered);
        $this->assertStringContainsString('corp-mega-featured-badge', $rendered);
        $this->assertStringContainsString('corp-mega-featured-title', $rendered);
        $this->assertStringContainsString('corp-mega-featured-desc', $rendered);
        $this->assertStringContainsString('corp-mega-featured-cta', $rendered);
        $this->assertStringContainsString('corp-mega-footer', $rendered);
        $this->assertStringContainsString('پروژه شاخص', $rendered);
        $this->assertStringContainsString('ارتباط با واحد مشاوره', $rendered);
        $this->assertStringContainsString('.corp-mega-wrap[hidden]', $rendered);
        $this->assertStringContainsString('z-index: 120', $rendered);
        $this->assertStringContainsString('--corp-surface: rgba(255, 255, 255, 0.88);', $rendered);
        $this->assertStringContainsString('--corp-panel-bg: #FFFFFF;', $rendered);
        $this->assertStringContainsString('closeTimer', $rendered);
        $this->assertStringContainsString("e.key === 'Escape'", $rendered);

        // Ensure Base Header cta-bg/cta-color overrides never turn .corp-mega-featured-cta into a solid button box
        $renderedWithCta = (new BlockRenderer())->renderBlock([
            'id' => 'hdr_corp_glass_cta_test',
            'type' => 'nav_header',
            'props' => array_replace($result['blocks'][0]['props'], [
                'cta_bg_color' => '#1E3A8A',
                'cta_text_color' => '#FFFFFF',
                'custom_texts' => [],
                'custom_links' => [],
            ]),
        ]);
        $this->assertStringContainsString(':not([class*="featured-cta"])', $renderedWithCta);
    }

    public function test_corporate_header_4_floating_island_preserves_emerald_palette_and_base_overrides(): void
    {
        $html = '<header id="siteHeader" class="corp-header corp-style-floating">'
            . '<div class="corp-bar"><div class="corp-container corp-bar-inner">'
            . '<a href="#" class="corp-brand"><span class="corp-brand-name">گروه صنعتی آرسین</span></a>'
            . '<nav class="corp-nav"><a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions">حوزه‌های فعالیت</a></nav>'
            . '<a href="#contact" class="corp-cta">درخواست جلسه</a>'
            . '</div></div>'
            . '<div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden><div class="corp-mega-panel"><div class="corp-mega-layout">'
            . '<div class="corp-mega-main"><div class="corp-mega-grid corp-mega-grid--2col"><a href="#patterns" class="corp-mega-item">نفت و گاز</a></div><div class="corp-mega-footer"><a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a></div></div>'
            . '<a href="#patterns" class="corp-mega-featured"><span class="corp-mega-featured-badge">پروژه شاخص</span></a>'
            . '</div></div></div></header>';

        $css = ':root {'
            . ' --corp-container: 1280px;'
            . ' --corp-height: 72px;'
            . ' --corp-nav-gap: 32px;'
            . ' --corp-page-bg: #090D16;'
            . ' --corp-page-text: #F8FAFC;'
            . ' --corp-surface: rgba(255, 255, 255, 0.88);'
            . ' --corp-text: #0F172A;'
            . ' --corp-nav-text: #475569;'
            . ' --corp-border: #E2E8F0;'
            . ' --corp-panel-bg: #FFFFFF;'
            . ' --corp-panel-hover: #F8FAFC;'
            . ' --corp-accent: #0F5132;'
            . ' --corp-cta-bg: #0F5132;'
            . ' --corp-cta-text: #FFFFFF;'
            . ' --corp-radius: 12px;'
            . ' }'
            . '.corp-header { position: fixed; top: 14px; inset-inline: 0; z-index: 140; }'
            . '.corp-bar { max-width: var(--corp-container); margin-inline: auto; border-radius: 16px; }';

        $rendered = (new BlockRenderer())->renderBlock([
            'id' => 'hdr_corp_floating_04',
            'type' => 'nav_header',
            'props' => [
                '_preset_slug' => 'header-hdr-shrkty-4',
                'custom_render_mode' => 'full_fidelity',
                'custom_html' => $html,
                'custom_css' => $css,
                'custom_css_vars' => [],
                'bg_color' => 'rgba(255, 255, 255, 0.88)',
                'text_color' => '#0F172A',
                'cta_bg_color' => '#0F5132',
                'cta_text_color' => '#FFFFFF',
                'min_height' => 72,
                'header_radius' => 12,
                'menu_gap' => 32,
                'content_max_width' => 1280,
            ],
        ]);

        $this->assertStringContainsString('corp-style-floating', $rendered);
        $this->assertStringContainsString('border-radius: 16px', $rendered);
        $this->assertStringContainsString('--corp-accent: #0F5132;', $rendered);
        $this->assertStringContainsString('--corp-cta-bg: #0F5132;', $rendered);
        $this->assertStringContainsString('--corp-panel-bg: #FFFFFF;', $rendered);
        $this->assertStringContainsString('--corp-page-text: #F8FAFC;', $rendered);
        $this->assertStringContainsString('corp-mega-featured', $rendered);
        $this->assertStringNotContainsString('#1E3A8A', $rendered);

        // Verify customer-site Canvas Editor applies full_fidelity preset custom_css instead of skipping it
        $editorPath = dirname(base_path()) . DIRECTORY_SEPARATOR . 'customer-site' . DIRECTORY_SEPARATOR
            . 'resources' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR
            . 'theme-design' . DIRECTORY_SEPARATOR . 'canvas-editor.blade.php';
        if (is_file($editorPath)) {
            $editorSource = (string) file_get_contents($editorPath);
            $this->assertStringContainsString('isFullFidelityPreset', $editorSource);
        }
    }
}
