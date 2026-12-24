<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\CanvasAssetAiBlueprintGenerator;
use App\Services\AssetProvisioning\CanvasAssetContentSanitizer;
use App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer;
use App\Services\AssetProvisioning\ElementorToCanvasAdapter;
use App\Services\AssetProvisioning\HtmlTailwindToCanvasAdapter;
use Tests\TestCase;

/**
 * ADR-091 — authored HTML/Tailwind intake must preserve structure and the
 * utilities the owner can keep editing, and must never execute scripts.
 */
class HtmlTailwindToCanvasAdapterTest extends TestCase
{
    private function headerHtml(): string
    {
        return <<<'HTML'
<header class="sticky top-0 z-50 bg-white/90 backdrop-blur-md shadow-lg rounded-2xl h-20 max-w-7xl px-6 py-4 transition duration-300 ease-in-out">
    <div class="brand"><img src="/logo.png" alt="لوگو"> فروشگاه نمونه</div>
    <nav class="menu">
        <a href="/">خانه</a>
        <a href="/shop" class="active">فروشگاه</a>
    </nav>
    <input type="search" placeholder="جستجو در فروشگاه">
    <a href="/start" class="btn bg-indigo-600 text-white rounded-xl">شروع خرید</a>
    <a href="/login" class="btn btn-outline">ورود</a>
</header>
<style>.brand { display: flex; align-items: center; gap: 12px; }</style>
<script>alert('xss')</script>
HTML;
    }

    public function test_it_maps_a_tailwind_header_onto_canonical_props(): void
    {
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $this->assertTrue($adapter->supports(['html' => $this->headerHtml()]));

        $result = $adapter->convert(['html' => $this->headerHtml(), 'kind' => 'header']);

        $this->assertCount(1, $result['blocks']);
        $this->assertSame('nav_header', $result['blocks'][0]['type']);
        $props = $result['blocks'][0]['props'];

        $this->assertSame('فروشگاه نمونه', $props['logo_text']);
        $this->assertSame('/logo.png', $props['logo_image']);
        $this->assertTrue($props['sticky']);
        $this->assertTrue($props['show_search']);
        $this->assertSame('جستجو در فروشگاه', $props['search_placeholder']);
        $this->assertSame('شروع خرید', $props['cta_text']);
        $this->assertSame('/start', $props['cta_url']);
        $this->assertSame('ورود', $props['cta2_text']);
        $this->assertSame(16, $props['header_radius']);
        $this->assertSame(80, $props['min_height']);
        $this->assertSame(1280, $props['content_max_width']);
        $this->assertSame(300, $props['transition_duration']);
        $this->assertSame('ease-in-out', $props['transition_easing']);
        $this->assertStringStartsWith('rgba(255, 255, 255, 0.9)', $props['bg_color']);
        $this->assertStringContainsString('.brand', $props['custom_css']);

        $labels = array_column($props['nav_links'], 'label');
        $this->assertSame(['خانه', 'فروشگاه'], $labels);
        $this->assertTrue($props['nav_links'][1]['active']);

        $this->assertSame('html', $result['meta']['source']);
        $this->assertTrue($result['meta']['features']['sticky']);
        $this->assertStringContainsString('اسکریپت', implode(' ', $result['warnings']));
        $this->assertStringNotContainsString('alert', $props['custom_css']);
    }

    public function test_disabling_full_fidelity_keeps_corporate_header_skin_identity_editable(): void
    {
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $html = <<<'HTML'
<header id="pars-header" class="tb-nav-header tb-nav-header--corporate-v1">
    <div class="tb-corp-topbar"><span>۰۲۱-۹۱۰۰۹۱۰۰</span></div>
    <div class="tb-corp-main"><a class="tb-corp-brand" href="/">پارس نوین</a>
        <nav class="tb-corp-nav-list"><a href="/about">درباره ما</a></nav>
    </div>
</header>
HTML;

        $result = $adapter->convert([
            'html' => $html,
            'kind' => 'header',
            'full_fidelity' => false,
        ]);
        $props = $result['blocks'][0]['props'];

        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('header-corporate-v1', $props['_preset_slug']);
        $this->assertSame('canonical', $props['custom_render_mode']);
        $this->assertSame('پارس نوین', $props['logo_text']);
    }

    public function test_it_keeps_a_sections_inner_html_inside_rich_text(): void
    {
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $html = '<section class="grid gap-6"><h2>تیتر سکشن</h2><p>متن کامل سکشن</p><script>bad()</script></section>';

        $result = $adapter->convert(['html' => $html, 'kind' => 'section']);

        $this->assertSame('section', $result['blocks'][0]['type']);
        $nested = $result['blocks'][0]['props']['blocks'];
        $this->assertSame('rich_text', $nested[0]['type']);
        $this->assertStringContainsString('<h2>تیتر سکشن</h2>', $nested[0]['props']['content']);
        $this->assertStringContainsString('متن کامل سکشن', $nested[0]['props']['content']);
        $this->assertStringNotContainsString('bad()', $nested[0]['props']['content']);
    }

    public function test_the_normalizer_routes_html_through_the_adapter(): void
    {
        $sanitizer = new CanvasAssetContentSanitizer;
        $normalizer = new CanvasAssetPayloadNormalizer(
            $sanitizer,
            new ElementorToCanvasAdapter($sanitizer),
            new HtmlTailwindToCanvasAdapter($sanitizer),
            new CanvasAssetAiBlueprintGenerator($sanitizer),
        );

        $result = $normalizer->normalize(['html' => $this->headerHtml()], 'header', 'html-studio');

        $this->assertSame('html', $result['source']);
        $this->assertSame('nav_header', $result['blocks'][0]['type']);
        $this->assertSame('html-studio', $result['blocks'][0]['props']['_preset_slug']);
        $this->assertStringContainsString('.brand', $result['blocks'][0]['props']['custom_css']);
    }

    public function test_it_converts_combined_verdant_html_theme_tailwind_and_js_without_style_or_script_tags(): void
    {
        $combined = <<<'CODE'
@theme {
  --color-verdant-950: #022c22;
  --color-verdant-600: #059669;
  --color-verdant-300: #6ee7b7;
  --font-display: "Vazirmatn", sans-serif;
}
.tnv-06-glass { backdrop-filter: blur(14px); border-bottom: 1px solid rgba(110, 231, 183, 0.25); }
[data-shrunk="true"] .tnv-06-inner { height: 60px; }

<header id="tnv-06" class="sticky top-0 z-50 group bg-verdant-950/90 text-white backdrop-blur-md rounded-2xl transition-all duration-300 ease-in-out data-shrunk:h-16 data-shrunk:shadow-xl">
  <div class="max-w-7xl mx-auto px-6 h-20 group-data-shrunk:h-16 flex items-center justify-between">
    <a href="/" class="brand text-verdant-300 font-bold">وردانت Verdant</a>
    <nav class="flex items-center gap-6">
      <a href="/" class="text-white hover:text-verdant-300">صفحه اصلی</a>
      <a href="/products" class="text-white hover:text-verdant-300">محصولات</a>
      <a href="/about" class="text-white hover:text-verdant-300">درباره ما</a>
    </nav>
    <input type="search" placeholder="جستجوی محصول...">
    <a href="/start" class="btn bg-verdant-600 text-white rounded-full px-5 py-2">شروع همکاری</a>
  </div>
</header>

const header = document.getElementById('tnv-06');
const sentinel = document.getElementById('sentinel');
const observer = new IntersectionObserver(([entry]) => {
  header.toggleAttribute('data-shrunk', !entry.isIntersecting);
}, { threshold: 0 });
if (sentinel) observer.observe(sentinel);
CODE;

        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $this->assertTrue($adapter->supports(['payload' => $combined]));

        $result = $adapter->convert(['payload' => $combined, 'kind' => 'header']);
        $this->assertCount(1, $result['blocks']);
        $this->assertSame('nav_header', $result['blocks'][0]['type']);
        $props = $result['blocks'][0]['props'];

        // 100% of SharedHeaderSchema base fields must be present and editable.
        $baseDefaults = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::fullDefaultProps('default');
        foreach (array_keys($baseDefaults) as $key) {
            $this->assertArrayHasKey($key, $props, "Missing canonical header base key: {$key}");
        }

        // Extracted Verdant values + @theme tokens + shrink_on_scroll.
        $this->assertSame('وردانت Verdant', $props['logo_text']);
        $this->assertSame('custom_links', $props['menu_source']);
        $this->assertSame(['صفحه اصلی', 'محصولات', 'درباره ما'], array_column($props['nav_links'], 'label'));
        $this->assertSame('شروع همکاری', $props['cta_text']);
        $this->assertSame('#059669', $props['cta_color_start']);
        $this->assertSame('#6ee7b7', $props['menu_color_hover']);
        $this->assertTrue($props['sticky']);
        $this->assertTrue($props['shrink_on_scroll']);
        $this->assertSame(64, $props['shrink_height']);
        $this->assertSame(80, $props['min_height']);
        $this->assertSame(300, $props['transition_duration']);
        $this->assertSame('tb-skin-tnv-06', $props['custom_class']);
        $this->assertStringContainsString('@theme', $props['custom_css']);
        $this->assertStringContainsString('.tnv-06-glass', $props['custom_css']);
        $this->assertStringNotContainsString('IntersectionObserver', $props['custom_css']);
        $this->assertStringNotContainsString('IntersectionObserver', json_encode($props['nav_links'], JSON_UNESCAPED_UNICODE));

        // Scoped HeaderCustomCss isolates @theme and rules strictly under #tb-hdr-...
        $scopedStyle = \SaaSPlatform\ThemeRuntime\Header\HeaderCustomCss::render('tb-hdr-tnv06', $props['custom_css']);
        $this->assertStringContainsString('#tb-hdr-tnv06{', $scopedStyle);
        $this->assertStringContainsString('#tb-hdr-tnv06 .tnv-06-glass', $scopedStyle);
    }

    public function test_footer_and_section_preserve_full_base_schema_and_isolated_custom_css(): void
    {
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);

        $footerInput = <<<'HTML'
<footer id="ftr-verdant" class="bg-slate-900 text-white p-10">
  <div class="brand">فوتر وردانت</div>
  <h3>دسترسی</h3>
  <div><a href="/terms">قوانین</a></div>
  <p class="copyright">کپی‌رایت ۱۴۰۵</p>
</footer>
<style>.ftr-badge { border-radius: 12px; }</style>
HTML;

        $footerResult = $adapter->convert(['html' => $footerInput, 'kind' => 'footer']);
        $footerProps = $footerResult['blocks'][0]['props'];
        $this->assertSame('nav_footer', $footerResult['blocks'][0]['type']);
        foreach (array_keys(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('nav_footer')) as $key) {
            $this->assertArrayHasKey($key, $footerProps, "Missing footer base key: {$key}");
        }
        $this->assertStringContainsString('.ftr-badge', $footerProps['custom_css']);

        $sectionInput = <<<'HTML'
<section id="sec-verdant" class="bg-emerald-50 p-8"><h2>تیتر سکشن</h2></section>
<style>.sec-card { box-shadow: 0 10px 25px rgba(0,0,0,.08); }</style>
HTML;
        $sectionResult = $adapter->convert(['html' => $sectionInput, 'kind' => 'section']);
        $sectionProps = $sectionResult['blocks'][0]['props'];
        $this->assertSame('section', $sectionResult['blocks'][0]['type']);
        foreach (array_keys(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('section')) as $key) {
            $this->assertArrayHasKey($key, $sectionProps, "Missing section base key: {$key}");
        }
        $this->assertStringContainsString('.sec-card', $sectionProps['custom_css']);
    }

    public function test_it_converts_verdant_ltr_header_with_svg_badge_active_nav_dual_ctas_shrink_and_progress_bar(): void
    {
        $verdantLtr = <<<'CODE'
@theme {
  --color-tnv06-acc: #059669;
  --color-tnv06-acc: oklch(0.596 0.145 163.225);
  --color-tnv06-acc-h: #047857;
  --color-tnv06-ink: #0f172a;
  --color-tnv06-line: #e2e8f0;
  --font-display: "Plus Jakarta Sans", sans-serif;
}

<header id="tnv-06" class="sticky top-0 z-50 group bg-white/85 text-tnv06-ink backdrop-blur-md border-b border-tnv06-line transition-all duration-300 ease-out">
  <div class="max-w-7xl mx-auto px-6 h-18 group-data-shrunk:h-13 flex items-center justify-between">
    <a href="/" class="flex items-center gap-2.5 group-data-shrunk:scale-90">
      <span class="w-8 h-8 rounded-lg bg-tnv06-acc text-white flex items-center justify-center">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 2L2 7l10 5 10-5-10-5z"/></svg>
      </span>
      <span class="font-bold">Verdant</span>
    </a>
    <nav>
      <ul class="flex items-center gap-6">
        <li><a href="/" aria-current="page" class="rounded-full bg-tnv06-acc text-white px-3 py-1">Home</a></li>
        <li><a href="/features" class="hover:text-tnv06-acc">Features</a></li>
        <li><a href="/pricing" class="hover:text-tnv06-acc">Pricing</a></li>
      </ul>
    </nav>
    <div class="flex items-center gap-3">
      <a href="/login" class="border border-tnv06-line text-tnv06-ink rounded-lg px-4 py-2">Log in</a>
      <a href="/trial" class="bg-tnv06-acc hover:bg-tnv06-acc-h text-white rounded-lg px-4 py-2">Try free</a>
    </div>
  </div>
  <div class="h-0.5 bg-tnv06-acc" data-scroll-progress></div>
</header>

const hdr = document.getElementById('tnv-06');
window.addEventListener('scroll', () => {
  hdr.toggleAttribute('data-shrunk', window.scrollY > 24);
});
CODE;

        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $result = $adapter->convert(['payload' => $verdantLtr, 'kind' => 'header']);
        $props = $result['blocks'][0]['props'];

        // Zero-Overwrite & unconditional RTL default for Persian platform
        $this->assertSame('rtl', $props['direction']);
        $this->assertSame('Verdant', $props['logo_text']);
        $this->assertStringContainsString('<svg', $props['logo_svg']);
        $this->assertSame('#059669', $props['logo_badge_bg']);
        $this->assertSame('#ffffff', $props['logo_badge_color']);
        $this->assertSame(8, $props['logo_badge_radius']);
        $this->assertSame(32, $props['logo_badge_size']);

        // Brand outside <ul> never enters nav_links; aria-current=page marks Home active
        $this->assertSame(['Home', 'Features', 'Pricing'], array_column($props['nav_links'], 'label'));
        $this->assertTrue($props['nav_links'][0]['active']);
        $this->assertSame('pill', $props['pointer']);

        // Dual CTAs separated by border vs solid fill regardless of DOM order
        $this->assertSame('Try free', $props['cta_text']);
        $this->assertSame('#059669', $props['cta_bg_color']);
        $this->assertSame('#047857', $props['cta_hover_bg_color']);
        $this->assertSame('Log in', $props['cta2_text']);
        $this->assertSame('outline', $props['cta2_style']);
        $this->assertSame('#e2e8f0', $props['cta2_border_color']);

        // h-18 -> 72, group-data-shrunk:h-13 -> 52, shrink scale & progress bar
        $this->assertSame(72, $props['min_height']);
        $this->assertTrue($props['shrink_on_scroll']);
        $this->assertSame(52, $props['shrink_height']);
        $this->assertSame(90, $props['shrink_logo_scale']);
        $this->assertTrue($props['scroll_progress_enabled']);
        $this->assertSame('#059669', $props['scroll_progress_color']);
        $this->assertSame('rgba(255, 255, 255, 0.85)', $props['bg_color']);

        // Render via real BlockRenderer (defaults to RTL, explicit LTR toggle still works)
        $renderer = new \SaaSPlatform\ThemeRuntime\BlockRenderer();
        $html = $renderer->renderBlock($result['blocks'][0]);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('tb-hdr-scroll-progress', $html);
        $this->assertStringContainsString('Verdant', $html);
        $this->assertStringContainsString('Try free', $html);
        $this->assertStringContainsString('Log in', $html);
        $this->assertStringNotContainsString('برند شما', $html);

        $ltrBlock = $result['blocks'][0];
        $ltrBlock['props']['direction'] = 'ltr';
        $this->assertStringContainsString('dir="ltr"', $renderer->renderBlock($ltrBlock));
    }

    public function test_it_converts_rtl_persian_glass_header_dark_footer_hero_cards_and_lists(): void
    {
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);

        // 2. RTL Persian Glass Header
        $rtlGlass = <<<'HTML'
<header dir="rtl" class="sticky top-0 bg-white/85 backdrop-blur-md rounded-2xl h-16 px-6">
  <a href="/" class="brand font-bold">نگارستان</a>
  <nav><ul><li><a href="/" class="active">خانه</a></li><li><a href="/blog">مقالات</a></li></ul></nav>
  <input type="search" placeholder="جستجو در نگارستان...">
  <a href="/panel" class="btn bg-teal-600 text-white rounded-xl">ورود به پنل</a>
</header>
HTML;
        $rtlRes = $adapter->convert(['html' => $rtlGlass, 'kind' => 'header']);
        $rtlProps = $rtlRes['blocks'][0]['props'];
        $this->assertSame('rtl', $rtlProps['direction']);
        $this->assertSame('نگارستان', $rtlProps['logo_text']);
        $this->assertTrue($rtlProps['show_search']);
        $this->assertSame('جستجو در نگارستان...', $rtlProps['search_placeholder']);
        $this->assertSame('ورود به پنل', $rtlProps['cta_text']);

        // 3. Dark Multi-column Footer with SVG logo, socials, newsletter & copyright
        $footerHtml = <<<'HTML'
<footer class="bg-slate-900 text-slate-200 py-14">
  <div class="grid grid-cols-4 gap-8">
    <div class="footer-brand">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg>
      <span>Acme Cloud</span>
      <p>Fast edge infrastructure for engineering teams.</p>
    </div>
    <div><h3>Product</h3><ul><li><a href="/edge">Edge Compute</a></li><li><a href="/storage">Storage</a></li></ul></div>
    <div><h3>Company</h3><ul><li><a href="/about">About</a></li><li><a href="/careers">Careers</a></li></ul></div>
    <div class="social-row">
      <a href="https://github.com/acme" aria-label="GitHub"><svg viewBox="0 0 24 24"><path d="M9 19c-5 1.5"/></svg></a>
      <a href="https://linkedin.com/company/acme" aria-label="LinkedIn"><svg viewBox="0 0 24 24"><rect x="2" y="2" width="20" height="20"/></svg></a>
    </div>
  </div>
  <p class="copyright">© 2026 Acme Cloud Inc. All rights reserved.</p>
</footer>
HTML;
        $ftrRes = $adapter->convert(['html' => $footerHtml, 'kind' => 'footer']);
        $ftrProps = $ftrRes['blocks'][0]['props'];
        $this->assertSame('rtl', $ftrProps['direction']);
        $this->assertSame('Acme Cloud', $ftrProps['logo_text']);
        $this->assertStringContainsString('<svg', $ftrProps['logo_svg']);
        $this->assertSame('Fast edge infrastructure for engineering teams.', $ftrProps['tagline']);
        $this->assertCount(2, $ftrProps['columns']);
        $this->assertSame('Product', $ftrProps['columns'][0]['title']);
        $this->assertSame(['github', 'linkedin'], array_column($ftrProps['social_links'], 'network'));
        $this->assertSame('© 2026 Acme Cloud Inc. All rights reserved.', $ftrProps['copyright']);

        // 4. Hero + 3 Feature Cards Section
        $heroCardsHtml = <<<'HTML'
<section class="bg-slate-50 py-16">
  <span class="badge rounded-full bg-emerald-100 text-emerald-700">New v4 Engine</span>
  <h1 class="text-slate-900">Build blazing interfaces faster</h1>
  <p class="text-slate-600">Modular design tokens translated straight into editable blocks.</p>
  <div>
    <a href="/docs" class="btn bg-emerald-600 text-white rounded-xl">Get Started</a>
    <a href="/demo" class="btn border border-slate-300 text-slate-900 rounded-xl">Live Demo</a>
  </div>
  <div class="grid grid-cols-3 gap-6">
    <div class="bg-white rounded-2xl shadow-lg p-6 transition hover:bg-emerald-50">
      <svg viewBox="0 0 24 24"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
      <h3>Instant Preview</h3>
      <p>Zero rebuild wait time on every token edit.</p>
    </div>
    <div class="bg-white rounded-2xl shadow-lg p-6 transition hover:bg-emerald-50">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/></svg>
      <h3>Token Accuracy</h3>
      <p>Preserves exact @theme hex and spacing values.</p>
    </div>
    <div class="bg-white rounded-2xl shadow-lg p-6 transition hover:bg-emerald-50">
      <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18"/></svg>
      <h3>Scoped Isolation</h3>
      <p>Custom hover CSS never leaks across sections.</p>
    </div>
  </div>
</section>
HTML;
        $secRes = $adapter->convert(['html' => $heroCardsHtml, 'kind' => 'section']);
        $secProps = $secRes['blocks'][0]['props'];
        $this->assertSame('rtl', $secProps['direction']);
        $types = array_column($secProps['blocks'], 'type');
        $this->assertSame(['badge', 'heading', 'text', 'button_list', 'grid'], $types);
        $grid = $secProps['blocks'][4];
        $this->assertSame(3, $grid['props']['columns']);
        $this->assertCount(3, $grid['props']['blocks']);
        $this->assertSame('Instant Preview', $grid['props']['blocks'][0]['props']['title']);
        $this->assertStringContainsString('<svg', $grid['props']['blocks'][0]['props']['svg_snapshot']);

        // 5. Button List & Icon List
        $btnListHtml = '<div class="flex gap-4"><a href="/buy" class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-full transition duration-200 px-5 py-2">Buy Now</a><a href="/info" class="border border-slate-300 text-slate-800 rounded-full px-5 py-2">Learn More</a></div>';
        $btnListRes = $adapter->convert(['html' => $btnListHtml, 'kind' => 'button_list']);
        $this->assertSame('button_list', $btnListRes['blocks'][0]['type']);
        $this->assertCount(2, $btnListRes['blocks'][0]['props']['items']);
        $this->assertSame('#059669', $btnListRes['blocks'][0]['props']['items'][0]['bg_color']);
        $this->assertSame('#047857', $btnListRes['blocks'][0]['props']['items'][0]['hover_bg_color']);

        $iconListHtml = '<ul class="flex flex-col gap-3"><li><span class="bg-emerald-100 text-emerald-700"><svg viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg></span><span>SOC2 Certified</span></li><li><span class="bg-emerald-100 text-emerald-700"><svg viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg></span><span>99.99% Uptime</span></li></ul>';
        $iconListRes = $adapter->convert(['html' => $iconListHtml, 'kind' => 'icon_list']);
        $this->assertSame('icon_list', $iconListRes['blocks'][0]['type']);
        $this->assertCount(2, $iconListRes['blocks'][0]['props']['items']);
        $this->assertStringContainsString('<svg', $iconListRes['blocks'][0]['props']['items'][0]['svg_snapshot']);
    }

    public function test_it_strips_header_container_layout_leak_and_enforces_rtl_default_even_with_dir_ltr(): void
    {
        $input = <<<'CODE'
<style>
header { display: flex; justify-content: space-between; left: 0; background: #0f172a; }
header nav { display: none; visibility: hidden; left: 0; right: 0; margin-left: auto; margin-right: auto; transform-origin: left; color: #f8fafc; }
header nav a:hover { color: #10b981; }
</style>
<header dir="ltr" class="bg-slate-900 text-white">
  <div class="flex items-center justify-between">
    <a href="/" class="brand">BrandX</a>
    <nav class="hidden md:flex ml-auto mr-auto left-0 right-0 justify-between origin-left">
      <ul>
        <li><a href="/" class="hover:text-emerald-400">خانه</a></li>
        <li><a href="/shop">فروشگاه</a></li>
      </ul>
    </nav>
    <a href="/start" class="btn bg-emerald-600 text-white">شروع</a>
  </div>
</header>
CODE;
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $result = $adapter->convert(['payload' => $input, 'kind' => 'header']);
        $props = $result['blocks'][0]['props'];

        $this->assertSame('rtl', $props['direction']);
        $customCss = (string) $props['custom_css'];
        $this->assertStringNotContainsString('display: none', $customCss);
        $this->assertStringNotContainsString('visibility: hidden', $customCss);
        $this->assertStringNotContainsString('left: 0', $customCss);
        $this->assertStringNotContainsString('margin-left: auto', $customCss);
        $this->assertStringNotContainsString('transform-origin: left', $customCss);
        $this->assertStringContainsString('#10b981', $customCss);
        $this->assertStringContainsString('#0f172a', $customCss);

        $headerCss = (string) file_get_contents(\SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider::cssHeaderPath());
        $blocksCss = (string) file_get_contents(\SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider::cssBlocksPath());
        $this->assertStringContainsString('.tb-nav-header[dir="ltr"] .tb-nav-header-root:not(.tb-nav-header-root--drawer) .tb-nav-header-links{display:flex;flex:1 1 auto;justify-content:center;align-items:center;min-width:0;overflow:visible;margin-inline:0;}', $headerCss);
        $this->assertStringNotContainsString('.tb-nav-header-links { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 1.5rem; margin-inline-start: auto; }', $blocksCss);
    }

    /**
     * ADR-091 bug 1: a converted header's CTA must be styled by the Style
     * tab's own props, never by frozen custom_css. Every value authored in the
     * code lands on the prop the Inspector writes, and the emitted stylesheet
     * leaves those properties to the `--tb-hdr-cta-*` variables.
     */
    private function ctaHeaderHtml(): string
    {
        return <<<'HTML'
<header class="sticky top-0 bg-white">
    <div class="brand">فروشگاه نمونه</div>
    <nav class="menu"><ul><li><a href="/">خانه</a></li></ul></nav>
    <a href="/start" class="btn bg-indigo-600 text-white rounded-2xl px-8 py-3 mt-2 mb-4 mr-3 ml-5 border-2 border-indigo-300 hover:bg-indigo-700 hover:text-amber-200">شروع خرید</a>
</header>
HTML;
    }

    public function test_a_converted_cta_maps_its_full_style_surface_onto_inspector_props(): void
    {
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $props = $adapter->convert(['html' => $this->ctaHeaderHtml(), 'kind' => 'header'])['blocks'][0]['props'];

        $this->assertSame('شروع خرید', $props['cta_text']);
        $this->assertStringStartsWith('#4f46e5', (string) $props['cta_color_start']);
        $this->assertSame('#ffffff', $props['cta_text_color']);
        $this->assertStringStartsWith('#4338ca', (string) $props['cta_hover_bg_color']);
        $this->assertStringStartsWith('#fde68a', (string) $props['cta_hover_text_color']);
        $this->assertStringStartsWith('#a5b4fc', (string) $props['cta_border_color']);
        $this->assertSame(2, $props['cta_border_width']);
        $this->assertSame(16, $props['cta_radius']);
        $this->assertSame(32, $props['cta_padding_x'], 'px-8');
        $this->assertSame(12, $props['cta_padding_y'], 'py-3');
        $this->assertSame(8, $props['cta_margin_top'], 'mt-2');
        $this->assertSame(16, $props['cta_margin_bottom'], 'mb-4');
        $this->assertSame(12, $props['cta_margin_start'], 'mr-3 (RTL start)');
        $this->assertSame(20, $props['cta_margin_end'], 'ml-5 (RTL end)');
    }

    public function test_the_converted_ctas_custom_css_never_locks_the_style_tab_properties(): void
    {
        // The stylesheet below is exactly the reported failure: authored code
        // pins the button's background, padding, margin, radius and colour with
        // high-specificity rules. None of them may survive into custom_css.
        $html = <<<'HTML'
<style>
.btn { display: inline-flex; background: #4f46e5; color: #ffffff; padding: 12px 32px; margin: 8px 20px 16px 12px; border-radius: 16px; border: 2px solid #a5b4fc; white-space: nowrap; letter-spacing: .02em; }
.btn:hover { background: #4338ca; color: #fde68a; }
</style>
<header class="sticky top-0 bg-white">
    <div class="brand">فروشگاه نمونه</div>
    <nav class="menu"><ul><li><a href="/">خانه</a></li></ul></nav>
    <a href="/start" class="btn bg-indigo-600 text-white rounded-2xl px-8 py-3 mt-2 mb-4 mr-3 ml-5 border-2 border-indigo-300 hover:bg-indigo-700 hover:text-amber-200">شروع خرید</a>
</header>
HTML;

        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);
        $customCss = (string) $adapter->convert(['html' => $html, 'kind' => 'header'])['blocks'][0]['props']['custom_css'];

        // Everything the Style tab owns is gone from every CTA-targeting rule,
        // so changing a control changes the button immediately.
        $this->assertDoesNotMatchRegularExpression('/\.tb-nav-header-cta[^{]*\{[^}]*\bbackground(-color)?\s*:/s', $customCss);
        $this->assertDoesNotMatchRegularExpression('/\.tb-nav-header-cta[^{]*\{[^}]*\bpadding[^:]*\s*:/s', $customCss);
        $this->assertDoesNotMatchRegularExpression('/\.tb-nav-header-cta[^{]*\{[^}]*\bmargin[^:]*\s*:/s', $customCss);
        $this->assertDoesNotMatchRegularExpression('/\.tb-nav-header-cta[^{]*\{[^}]*\bborder(-color|-width|-radius)?\s*:/s', $customCss);
        $this->assertDoesNotMatchRegularExpression('/\.tb-nav-header-cta[^{]*\{[^}]*[^-]\bcolor\s*:/s', $customCss);

        // What is NOT inspector-owned still survives, so the imported look keeps
        // whatever the Style tab has no control for.
        $this->assertStringContainsString('white-space', $customCss);
        $this->assertStringContainsString('letter-spacing', $customCss);
    }

    public function test_the_cta_style_variables_are_wired_into_the_shipped_stylesheet(): void
    {
        $headerCss = (string) file_get_contents(\SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider::cssHeaderPath());

        foreach (['cta-bg-start', 'cta-bg-end', 'cta-color-hover', 'cta-border-w', 'cta-border-c', 'cta-mt', 'cta-mb', 'cta-ms', 'cta-me'] as $name) {
            $this->assertStringContainsString('data-tb-hdr-set~="' . $name . '"', $headerCss, $name . ' has a gated rule');
        }
        $this->assertStringContainsString('padding:var(--tb-hdr-cta-pad-block, .55rem) var(--tb-hdr-cta-pad-inline, 1rem)', $headerCss);
        $this->assertStringContainsString('border-radius:var(--tb-hdr-cta-radius, .375rem)', $headerCss);
    }

    /**
     * ADR-091 bug 2: adding a social icon must never tear the Content tab down.
     * The adapter has to hand the Inspector a real indexed list of item objects
     * with valid defaults, whatever shape the source markup produced.
     */
    public function test_a_converted_header_always_ships_indexed_repeater_lists(): void
    {
        $adapter = new HtmlTailwindToCanvasAdapter(new CanvasAssetContentSanitizer);

        // A header with no social markup at all: the key must exist as [].
        $props = $adapter->convert(['html' => $this->ctaHeaderHtml(), 'kind' => 'header'])['blocks'][0]['props'];
        $this->assertArrayHasKey('social_links', $props);
        $this->assertSame([], $props['social_links']);
        $this->assertSame(range(0, count($props['nav_links']) - 1), array_keys($props['nav_links']), 'nav_links is a list');

        // A header whose socials are icon-only anchors outside the nav list.
        $withSocial = <<<'HTML'
<header class="sticky top-0 bg-white">
    <div class="brand">فروشگاه نمونه</div>
    <a href="https://instagram.com/shop" aria-label="اینستاگرام"><svg viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg></a>
    <a href="https://t.me/shop" aria-label="تلگرام"><svg viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg></a>
    <a href="/start" class="btn bg-indigo-600 text-white">شروع خرید</a>
</header>
HTML;
        $socialProps = $adapter->convert(['html' => $withSocial, 'kind' => 'header'])['blocks'][0]['props'];
        $this->assertIsArray($socialProps['social_links']);
        $this->assertSame(
            $socialProps['social_links'] === [] ? [] : range(0, count($socialProps['social_links']) - 1),
            array_keys($socialProps['social_links']),
            'indexed, never a keyed bag'
        );
        foreach ($socialProps['social_links'] as $item) {
            $this->assertIsArray($item);
            foreach (['url', 'label', 'network', 'custom_color'] as $field) {
                $this->assertArrayHasKey($field, $item, 'every item carries ' . $field);
            }
        }
    }
}
