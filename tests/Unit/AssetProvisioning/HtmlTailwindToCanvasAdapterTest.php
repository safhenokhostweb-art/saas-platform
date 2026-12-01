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
}
