<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeBuilder;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;
use SaaSPlatform\ThemeRuntime\Header\HeaderTemplateAdapterInterface;
use SaaSPlatform\ThemeRuntime\Header\HeaderViewModel;
use SaaSPlatform\ThemeRuntime\Header\Styles\CorporateV1TemplateAdapter;

final class CorporateV1TemplateAdapterTest extends TestCase
{
    private function makeViewModel(array $props, array $data = []): HeaderViewModel
    {
        return new HeaderViewModel(
            styleId: 'corporate_v1',
            baseType: 'nav_header',
            baseVersion: HeaderStyleCatalog::BASE_VERSION,
            data: $data,
            resolvedProps: $props,
        );
    }

    private function renderLegacyCorporateBody(array $props, string $blockId = 'corp-parity'): string
    {
        $renderer = new BlockRenderer();
        $renderer->setMode(BlockRenderer::MODE_PUBLIC);
        $propsWithSkin = array_replace([
            'header_skin' => 'corporate_v1',
            'menu_label' => 'منوی اصلی',
        ], $props);

        $html = $renderer->renderBlock([
            'id' => $blockId,
            'type' => 'nav_header',
            'props' => $propsWithSkin,
        ]);

        // Extract exact inner body between `<div class="tb-nav-header-root ...">` and its closing `</div></div>`.
        $markerPos = strpos($html, '<div class="tb-corp-bp tb-corp-bp--desktop">');
        if ($markerPos === false) {
            $markerPos = strpos($html, '<div class="tb-corp-topbar');
        }
        if ($markerPos === false) {
            $markerPos = strpos($html, '<div class="tb-corp-sticky">');
        }
        $this->assertNotFalse($markerPos, 'Legacy Corporate V1 body marker not found in BlockRenderer output.');

        $body = substr($html, $markerPos);
        $endMarker = '</aside></div>';
        $endPos = strpos($body, $endMarker);
        $this->assertNotFalse($endPos, 'Legacy Corporate V1 drawer closing marker not found.');

        return substr($body, 0, $endPos + strlen($endMarker));
    }

    public function test_implements_interface_and_is_registered_with_legacy_active(): void
    {
        $adapter = new CorporateV1TemplateAdapter();
        $this->assertInstanceOf(HeaderTemplateAdapterInterface::class, $adapter);

        $caps = $adapter->supportedCapabilities();
        $this->assertNotEmpty($caps);
        foreach (['topbar', 'brand', 'logo', 'navigation', 'mega_menu', 'search', 'phone', 'cta', 'cta2', 'mobile_drawer', 'responsive_rows', 'accessibility'] as $required) {
            $this->assertContains($required, $caps);
        }

        HeaderStyleRegistry::reset();
        $manifest = HeaderStyleRegistry::get('corporate_v1');
        $this->assertNotNull($manifest);
        $this->assertSame(CorporateV1TemplateAdapter::class, $manifest->templateAdapter);
        $this->assertTrue($manifest->legacyRenderer);
    }

    public function test_adapter_is_independent_of_block_renderer_and_does_not_mutate_view_model(): void
    {
        $ref = new ReflectionClass(CorporateV1TemplateAdapter::class);
        $source = (string) file_get_contents((string) $ref->getFileName());
        $this->assertStringNotContainsString('new BlockRenderer', $source);
        $this->assertStringNotContainsString('BlockRenderer::', $source);
        $this->assertStringNotContainsString('DB::', $source);
        $this->assertStringNotContainsString('request()', $source);

        $props = [
            '_block_id' => 'imm-1',
            'logo_text' => 'شرکت تست',
            'cta_text' => 'شروع کنید',
        ];
        $vm = $this->makeViewModel($props, ['actions' => ['social_links' => []]]);
        $before = serialize($vm);

        $adapter = new CorporateV1TemplateAdapter();
        $html = $adapter->render($vm);

        $this->assertNotSame('', $html);
        $this->assertSame($before, serialize($vm));
    }

    public function test_exact_parity_with_legacy_standard_corporate_v1_header(): void
    {
        $props = [
            'logo_text' => 'پارس نوین',
            'logo_text_accent' => 'نوین',
            'logo_tagline' => 'راهکارهای یکپارچه سازمانی',
            'topbar_phone' => '۰۲۱-۸۸۰۰۱۲۳۴',
            'topbar_email' => 'info@parsnovin.ir',
            'topbar_text' => 'شنبه تا چهارشنبه ۸ تا ۱۷',
            'cta_text' => 'درخواست مشاوره رایگان',
            'cta_url' => '/consultation',
            'cta2_text' => 'ورود',
            'cta2_url' => '/login',
            'phone' => '۰۲۱-۹۱۰۰۰۰۰۰',
            'show_search' => true,
            'search_placeholder' => 'جستجو در خدمات...',
            'nav_links' => [
                ['label' => 'خانه', 'url' => '/', 'active' => true],
                ['label' => 'درباره ما', 'url' => '/about'],
                ['label' => 'تماس', 'url' => '/contact'],
            ],
        ];

        $adapterHtml = (new CorporateV1TemplateAdapter())->render(
            $this->makeViewModel(array_merge(['_block_id' => 'corp-parity'], $props))
        );
        $legacyHtml = $this->renderLegacyCorporateBody($props, 'corp-parity');

        $this->assertSame($legacyHtml, $adapterHtml);
    }

    public function test_logo_image_and_mobile_responsive_logo_parity(): void
    {
        $props = [
            'logo_text' => 'پارس نوین',
            'logo_image' => '/images/corporate/logo-desktop.png',
            'mobile_logo' => '/images/corporate/logo-mobile.png',
            'logo_height' => 54,
            'logo_height_mobile' => 38,
            'logo_alt' => 'لوگوی پارس نوین',
        ];

        $adapterHtml = (new CorporateV1TemplateAdapter())->render(
            $this->makeViewModel(array_merge(['_block_id' => 'corp-logo'], $props))
        );
        $legacyHtml = $this->renderLegacyCorporateBody($props, 'corp-logo');

        $this->assertSame($legacyHtml, $adapterHtml);
        $this->assertStringContainsString('tb-corp-brand-img--desktop', $adapterHtml);
        $this->assertStringContainsString('tb-corp-brand-img--mobile', $adapterHtml);
        $this->assertStringContainsString('@media(max-width:1023.98px)', $adapterHtml);
    }

    public function test_multi_column_mega_menu_with_header_cards_and_banner_parity(): void
    {
        $props = [
            'logo_text' => 'پارس نوین',
            'nav_links' => [
                ['label' => 'خانه', 'url' => '/', 'active' => true],
                [
                    'label' => 'خدمات',
                    'url' => '/services',
                    'has_mega' => true,
                    'mega_title' => 'راهکارهای سازمانی',
                    'mega_subtitle' => 'خدمات تخصصی برای شرکت‌های پیشرو',
                    'mega_banner_image' => '/images/corporate/banner.jpg',
                    'mega_banner_text' => 'مشاوره تحول دیجیتال',
                    'mega_banner_url' => '/digital-transformation',
                    'mega_banner_cta' => 'مشاهده جزئیات',
                    'mega_columns' => [
                        [
                            'title' => 'فناوری اطلاعات',
                            'links' => [
                                ['label' => 'ابری سازی', 'url' => '/cloud', 'description' => 'زیرساخت مقیاس‌پذیر', 'icon' => 'file-text'],
                                ['label' => 'امنیت', 'url' => '/security', 'description' => 'حفاظت جامع'],
                            ],
                        ],
                        [
                            'title' => 'ویژه',
                            'cards' => [
                                ['title' => 'بسته سازمانی', 'url' => '/enterprise', 'description' => 'ویژه هلدینگ‌ها'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $adapterHtml = (new CorporateV1TemplateAdapter())->render(
            $this->makeViewModel(array_merge(['_block_id' => 'corp-mega'], $props))
        );
        $legacyHtml = $this->renderLegacyCorporateBody($props, 'corp-mega');

        $this->assertSame($legacyHtml, $adapterHtml);
        $this->assertStringContainsString('role="menu"', $adapterHtml);
        $this->assertStringContainsString('tb-corp-mega-head', $adapterHtml);
        $this->assertStringContainsString('tb-corp-mega-col--banner', $adapterHtml);
        $this->assertStringContainsString('tb-corp-drawer-acc-toggle', $adapterHtml);
    }

    public function test_empty_optional_fields_and_topbar_disabled_parity(): void
    {
        $props = [
            'topbar_enable' => false,
            'show_search' => false,
            'cta_text' => '',
            'cta2_text' => '',
            'phone' => '',
            'logo_tagline' => '',
            'logo_text' => 'برند ساده',
            'logo_text_accent' => '',
            'drawer_show_logo' => false,
            'drawer_show_ctas' => false,
            'nav_links' => [
                ['label' => 'صفحه اصلی', 'url' => '/'],
            ],
        ];

        $adapterHtml = (new CorporateV1TemplateAdapter())->render(
            $this->makeViewModel(array_merge(['_block_id' => 'corp-min'], $props))
        );
        $legacyHtml = $this->renderLegacyCorporateBody($props, 'corp-min');

        $this->assertSame($legacyHtml, $adapterHtml);
        $this->assertStringNotContainsString('tb-corp-topbar', $adapterHtml);
        $this->assertStringNotContainsString('tb-corp-search-trigger', $adapterHtml);
        $this->assertStringNotContainsString('tb-corp-cta', $adapterHtml);
    }

    public function test_html_escaping_and_unsafe_url_rejection(): void
    {
        $props = [
            '_block_id' => 'corp-xss',
            'logo_text' => '<script>alert(1)</script>پارس',
            'logo_url' => 'javascript:alert(1)',
            'cta_text' => '<b>مشاوره</b>',
            'cta_url' => 'vbscript:msgbox(1)',
            'topbar_end_text' => 'لینک خطرناک',
            'topbar_end_url' => 'data:text/html,<script>alert(1)</script>',
            'nav_links' => [
                [
                    'label' => '<img src=x onerror=alert(1)>',
                    'url' => 'javascript:void(0)',
                ],
            ],
        ];

        $html = (new CorporateV1TemplateAdapter())->render($this->makeViewModel($props));

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('javascript:', strtolower($html));
        $this->assertStringNotContainsString('vbscript:', strtolower($html));
        $this->assertStringNotContainsString('data:text/html', strtolower($html));
        $this->assertStringNotContainsString('<img src=x onerror=', $html);
    }

    public function test_persian_phone_normalization_and_accessibility_attributes(): void
    {
        $props = [
            '_block_id' => 'corp-a11y',
            'topbar_phone' => '۰۲۱-۸۸۷۷۶۶۵۵',
            'phone' => '۰۲۱-۹۱۰۰۱۱۲۲',
            'show_search' => true,
            'drawer_side' => 'end',
            'drawer_width' => 380,
            'nav_links' => [
                ['label' => 'خانه', 'url' => '/', 'active' => true],
                [
                    'label' => 'محصولات',
                    'url' => '/products',
                    'has_mega' => true,
                    'mega_columns' => [['title' => 'دسته', 'links' => [['label' => 'آیتم', 'url' => '/item']]]],
                ],
            ],
        ];

        $html = (new CorporateV1TemplateAdapter())->render($this->makeViewModel($props));

        $this->assertStringContainsString('href="tel:+982188776655"', $html);
        $this->assertStringContainsString('href="tel:+982191001122"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('aria-haspopup="true"', $html);
        $this->assertStringContainsString('aria-expanded="false"', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
        $this->assertStringContainsString('role="search"', $html);
        $this->assertStringContainsString('tb-corp-drawer-panel--left', $html);
        $this->assertStringContainsString('--tb-corp-drawer-width:380px;', $html);
    }

    public function test_responsive_rows_wrappers_parity(): void
    {
        $props = [
            'logo_text' => 'پارس نوین',
            'header_rows_tablet' => [
                'row1' => ['topbar_msgs'],
                'row2' => ['burger', 'logo', 'search', 'cta'],
                'row3' => [],
            ],
            'header_rows_mobile' => [
                'row1' => ['topbar_msgs'],
                'row2' => ['logo', 'burger'],
                'row3' => [],
            ],
        ];

        $adapterHtml = (new CorporateV1TemplateAdapter())->render(
            $this->makeViewModel(array_merge(['_block_id' => 'corp-resp'], $props))
        );
        $legacyHtml = $this->renderLegacyCorporateBody($props, 'corp-resp');

        $this->assertSame($legacyHtml, $adapterHtml);
        $this->assertStringContainsString('tb-corp-bp--desktop', $adapterHtml);
        $this->assertStringContainsString('tb-corp-bp--tablet', $adapterHtml);
        $this->assertStringContainsString('tb-corp-bp--mobile', $adapterHtml);
    }

    public function test_missing_optional_values_render_safely_with_defaults(): void
    {
        $html = (new CorporateV1TemplateAdapter())->render($this->makeViewModel([]));

        $this->assertStringContainsString('tb-corp-topbar', $html);
        $this->assertStringContainsString('tb-corp-sticky', $html);
        $this->assertStringContainsString('tb-corp-drawer', $html);
        $this->assertStringContainsString('پارس', $html);
    }
}
