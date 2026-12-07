<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\HtmlTailwindToCanvasAdapter;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

class MobileBottomBarStyleImportTest extends TestCase
{
    public function test_simultaneous_header_and_mobile_bottom_bar_import_extracts_both_without_cross_contamination(): void
    {
        /** @var HtmlTailwindToCanvasAdapter $adapter */
        $adapter = app(HtmlTailwindToCanvasAdapter::class);

        $html = <<<'HTML'
<header class="bg-slate-900 text-white h-16">
    <a href="/" class="brand">فروشگاه من</a>
    <nav>
        <ul>
            <li><a href="/">خانه</a></li>
            <li><a href="/shop">فروشگاه</a></li>
        </ul>
    </nav>
</header>
<nav class="tb-mobile-bottom-bar fixed bottom-0 bg-emerald-950 text-emerald-100 h-16 backdrop-blur-md">
    <a href="/" class="tb-mbb-item active text-amber-400">صفحه اصلی</a>
    <a href="/cart" class="tb-mbb-item">سبد خرید</a>
    <a href="/profile" class="tb-mbb-item">پروفایل</a>
</nav>
<style>
header { letter-spacing: 0.01em; }
.tb-mobile-bottom-bar { border-radius: 18px 18px 0 0; }
.tb-mbb-item--active { font-weight: 800; }
</style>
HTML;

        $result = $adapter->convert(['kind' => 'header', 'html' => $html]);
        $block = $result['blocks'][0];
        $props = $block['props'];

        $this->assertSame('imported', $result['meta']['part_status']['top_header']);
        $this->assertSame('imported', $result['meta']['part_status']['mobile_bottom_bar']);

        // Top header received its own links & style, MBB links did NOT leak into nav_links
        $this->assertCount(2, $props['nav_links']);
        $this->assertSame('#0f172a', $props['bg_color']);
        $this->assertStringNotContainsString('tb-mobile-bottom-bar', (string) ($props['custom_css'] ?? ''));

        // Mobile bottom bar received its own items, style, and isolated CSS
        $this->assertTrue($props['mobile_bottom_bar_enable']);
        $this->assertCount(3, $props['mobile_bottom_bar_items']);
        $this->assertSame('صفحه اصلی', $props['mobile_bottom_bar_items'][0]['label']);
        $this->assertSame('#022c22', $props['mobile_bottom_bar_bg']);
        $this->assertSame(64, $props['mobile_bottom_bar_height']);
        $this->assertSame(12, $props['mobile_bottom_bar_blur']);
        $this->assertStringContainsString('.tb-mobile-bottom-bar', (string) $props['mobile_bottom_bar_custom_css']);
    }

    public function test_missing_top_header_falls_back_independently_to_base_style_while_keeping_imported_mbb(): void
    {
        /** @var HtmlTailwindToCanvasAdapter $adapter */
        $adapter = app(HtmlTailwindToCanvasAdapter::class);

        $mbbOnlyHtml = <<<'HTML'
<nav class="mobile-bottom-bar fixed bottom-0 bg-indigo-950 text-white h-14">
    <a href="/">خانه</a>
    <a href="/orders">سفارش‌ها</a>
</nav>
<style>
.mobile-bottom-bar { border-top: 2px solid #6366f1; }
</style>
HTML;

        $result = $adapter->convert(['kind' => 'auto', 'html' => $mbbOnlyHtml]);
        $props = $result['blocks'][0]['props'];

        $this->assertSame('base_fallback', $result['meta']['part_status']['top_header']);
        $this->assertSame('imported', $result['meta']['part_status']['mobile_bottom_bar']);
        $this->assertSame('default', $props['header_skin']);
        $this->assertSame('', $props['custom_css']);

        $this->assertTrue($props['mobile_bottom_bar_enable']);
        $this->assertSame('#1e1b4b', $props['mobile_bottom_bar_bg']);
        $this->assertStringContainsString('.tb-mobile-bottom-bar', (string) $props['mobile_bottom_bar_custom_css']);
    }

    public function test_failed_mbb_import_falls_back_independently_to_base_style_without_breaking_top_header(): void
    {
        /** @var HtmlTailwindToCanvasAdapter $adapter */
        $adapter = app(HtmlTailwindToCanvasAdapter::class);

        $result = $adapter->convert([
            'kind' => 'header',
            'import_target' => 'both',
            'mbb_enable' => true,
            'html' => '<header class="bg-blue-900 text-white h-20"><a href="/" class="brand">برند تست</a><ul><li><a href="/about">درباره</a></li></ul></header>',
            'mbb_html' => '<div>بدون ساختار نوار موبایل</div>',
        ]);
        $props = $result['blocks'][0]['props'];

        $this->assertSame('imported', $result['meta']['part_status']['top_header']);
        $this->assertSame('base_fallback', $result['meta']['part_status']['mobile_bottom_bar']);

        // Top header preserved
        $this->assertSame('#1e3a8a', $props['bg_color']);
        $this->assertSame('برند تست', $props['logo_text']);

        // MBB fell back cleanly to Base Style with sample items
        $this->assertTrue($props['mobile_bottom_bar_enable']);
        $this->assertSame(56, $props['mobile_bottom_bar_height']);
        $this->assertSame('', $props['mobile_bottom_bar_bg']);
        $this->assertSame(SharedHeaderSchema::defaultMobileBottomBarItems(), $props['mobile_bottom_bar_items']);
    }

    public function test_header_style_catalog_target_helpers_isolate_top_header_and_mbb(): void
    {
        $patch = [
            'bg_color' => '#111827',
            'custom_css' => '.tb-nav-header { color: red; }',
            'mobile_bottom_bar_enable' => true,
            'mobile_bottom_bar_bg' => '#0f172a',
            'mobile_bottom_bar_custom_css' => '.tb-mobile-bottom-bar { opacity: .9; }',
            'mobile_bottom_bar_items' => [['label' => ' نباید تغییر کند', 'url' => '/']],
        ];

        $topOnly = HeaderStyleCatalog::filterPatchForTarget($patch, 'default', HeaderStyleCatalog::TARGET_TOP_HEADER);
        $this->assertArrayHasKey('bg_color', $topOnly);
        $this->assertArrayNotHasKey('mobile_bottom_bar_bg', $topOnly);
        $this->assertArrayNotHasKey('mobile_bottom_bar_items', $topOnly);

        $mbbOnly = HeaderStyleCatalog::filterPatchForTarget($patch, 'default', HeaderStyleCatalog::TARGET_MOBILE_BOTTOM_BAR);
        $this->assertArrayHasKey('mobile_bottom_bar_bg', $mbbOnly);
        $this->assertArrayHasKey('mobile_bottom_bar_custom_css', $mbbOnly);
        $this->assertArrayNotHasKey('bg_color', $mbbOnly);
        $this->assertArrayNotHasKey('mobile_bottom_bar_items', $mbbOnly);
    }

    public function test_megamenu_header_mm12_preserves_columns_without_flattening_sublinks_before_save(): void
    {
        /** @var HtmlTailwindToCanvasAdapter $adapter */
        $adapter = app(HtmlTailwindToCanvasAdapter::class);
        /** @var \App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer $normalizer */
        $normalizer = app(\App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer::class);

        $mm12Html = <<<'HTML'
<header class="mm-12 bg-white text-slate-900 h-20">
    <a href="/" class="mm-brand">پلتفرم صفحه‌نخست</a>
    <nav class="mm-nav">
        <ul class="mm-list">
            <li class="mm-item">
                <button type="button" class="mm-trigger">محصولات</button>
                <div class="mm-panel bg-slate-50 border-slate-200">
                    <div class="mm-col">
                        <h4>فروشگاه‌ساز</h4>
                        <a href="/shop-builder">ساخت فروشگاه</a>
                        <a href="/payments">درگاه پرداخت</a>
                        <a href="/shipping">ارسال کالا</a>
                    </div>
                    <div class="mm-col">
                        <h4>امکانات</h4>
                        <a href="/seo">سئو حرفه‌ای</a>
                        <a href="/analytics">تحلیل آمار</a>
                    </div>
                </div>
            </li>
            <li class="mm-item"><a href="/pricing">تعرفه‌ها</a></li>
            <li class="mm-item"><a href="/contact">تماس با ما</a></li>
        </ul>
    </nav>
    <a href="/start" class="btn bg-indigo-600 text-white">شروع رایگان</a>
</header>
<style>
.mm-12 nav { position: fixed; width: 100%; }
.mm-12 ul { display: block; }
.mm-12 .mm-panel { background: #f8fafc; }
</style>
HTML;

        $converted = $adapter->convert(['kind' => 'header', 'html' => $mm12Html]);
        $props = $converted['blocks'][0]['props'];

        // Top-level nav_links has ONLY the 3 top items, not the 5 sub-links inside .mm-panel
        $this->assertCount(3, $props['nav_links']);
        $this->assertSame('محصولات', $props['nav_links'][0]['label']);
        $this->assertTrue($props['nav_links'][0]['mega_enabled']);
        $this->assertCount(2, $props['nav_links'][0]['mega_columns']);
        $this->assertSame('فروشگاه‌ساز', $props['nav_links'][0]['mega_columns'][0]['title']);
        $this->assertCount(3, $props['nav_links'][0]['mega_columns'][0]['items']);

        // Trigger button did NOT leak into CTA
        $this->assertSame('شروع رایگان', $props['cta_text']);

        // Before-save livePreview normalization preserves mega_enabled and mega_columns
        $normalized = $normalizer->normalize($converted['blocks'], 'header');
        $normProps = $normalized['blocks'][0]['props'];
        $this->assertCount(3, $normProps['nav_links']);
        $this->assertTrue($normProps['nav_links'][0]['mega_enabled']);
        $this->assertCount(2, $normProps['nav_links'][0]['mega_columns']);

        // BlockRenderer renders native Canvas megamenu structure
        $renderer = app(\SaaSPlatform\ThemeRuntime\BlockRenderer::class);
        $rendered = $renderer->renderBlock($normalized['blocks'][0], 0);
        $this->assertStringContainsString('tb-mega-menu-item', $rendered);
        $this->assertStringContainsString('tb-mega-menu-panel', $rendered);
        $this->assertStringContainsString('فروشگاه‌ساز', $rendered);
    }
}
