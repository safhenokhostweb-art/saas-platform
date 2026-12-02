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
}
