<?php

namespace Tests\Unit\ThemeBuilder;

use App\Services\ThemeBuilder\BlockRenderer;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;
use Tests\TestCase;

/**
 * Rendering and architectural validation of the Safhe Nokhost pilot header.
 *
 * Validates:
 * 1. Template structure and compliance with PLATFORM-THEME-SPEC-v1 / ADR-084.
 * 2. Iranian modern aesthetic lockup (Qazvin Ali Qapu pointed arch & Kolah Farangi emblem).
 * 3. 3-column Mega Menu with boxed icons, badges, and promo cards.
 * 4. Mobile drawer capabilities (drawer logo, search, and action CTA).
 * 5. Production HTML generation via canonical BlockRenderer without errors.
 */
class SafheHeaderRenderingTest extends TestCase
{
    private const TEMPLATE_ID = 'lib:safhe-header';

    private function render(array $props, string $id = 'safhe-nav'): string
    {
        return (new BlockRenderer())->renderBlock([
            'type' => 'nav_header',
            'id' => $id,
            'props' => $props,
        ]);
    }

    public function test_template_exists_in_library_and_has_nav_header_block(): void
    {
        $card = null;
        foreach (TemplateLibrary::list() as $item) {
            if ($item['id'] === self::TEMPLATE_ID) {
                $card = $item;
                break;
            }
        }
        $this->assertNotNull($card, 'safhe-header must exist in TemplateLibrary::list()');
        $this->assertSame('header', $card['type']);
        $this->assertSame('corporate', $card['category']);
        $this->assertSame('هدر اختصاصی صفحه نخست با مگامنو', $card['name']);
        $this->assertContains('صفحه نخست', $card['tags']);

        $template = TemplateLibrary::find(self::TEMPLATE_ID);
        $this->assertNotNull($template, 'safhe-header must exist in TemplateLibrary::find()');
        $this->assertSame('header', $template['zone']);
        $this->assertCount(1, $template['blocks']);
        $this->assertSame('nav_header', $template['blocks'][0]['type']);
    }

    public function test_safhe_header_props_contain_qazvin_brand_lockup(): void
    {
        $props = TemplateLibrary::find(self::TEMPLATE_ID)['blocks'][0]['props'];

        $this->assertSame('صفحه', $props['logo_text']);
        $this->assertSame('نخست', $props['logo_text_accent']);
        $this->assertSame('زیرساخت ابری و آژانس توسعه وب', $props['logo_tagline']);
        $this->assertStringContainsString('safhe-icon.svg', $props['logo_image']);
        $this->assertTrue($props['sticky']);
        $this->assertSame('card', $props['mega_layout']);
        $this->assertSame('boxed', $props['mega_icon_style']);
    }

    public function test_safhe_header_megamenu_structure(): void
    {
        $props = TemplateLibrary::find(self::TEMPLATE_ID)['blocks'][0]['props'];
        $links = $props['nav_links'];

        // Find mega menu item (خدمات)
        $services = null;
        foreach ($links as $link) {
            if (($link['label'] ?? '') === 'خدمات') {
                $services = $link;
                break;
            }
        }

        $this->assertNotNull($services, 'Services mega menu item must exist');
        $this->assertCount(3, $services['mega_columns'], 'Must have exactly 3 mega columns');
        $this->assertSame(['طراحی و توسعه وب', 'سئو و رشد دیجیتال', 'زیرساخت و امنیت'], array_column($services['mega_columns'], 'title'));

        // Promo cards
        $this->assertCount(2, $services['mega_promo_cards']);
        $this->assertSame('مشاوره تخصصی', $services['mega_promo_cards'][0]['eyebrow']);
        $this->assertSame('محاسبه آنلاین زمان و هزینه پروژه شما', $services['mega_promo_cards'][0]['title']);
    }

    public function test_safhe_header_renders_valid_html_with_canonical_renderer(): void
    {
        $props = TemplateLibrary::find(self::TEMPLATE_ID)['blocks'][0]['props'];
        $html = $this->render($props, 'safhe-header-nav');

        // Root element and classes
        $this->assertStringContainsString('id="tb-safhe-header-nav"', $html);
        $this->assertStringContainsString('class="tb-nav-header', $html);

        // Logo lockup with Qazvin architecture branding
        $this->assertStringContainsString('tb-nav-header-logo-lockup', $html);
        $this->assertStringContainsString('tb-nav-header-logo-accent', $html);
        $this->assertStringContainsString('صفحه <span class="tb-nav-header-logo-accent">نخست</span>', $html);
        $this->assertStringContainsString('زیرساخت ابری و آژانس توسعه وب', $html);

        // Mega menu components
        $this->assertStringContainsString('tb-mega-menu-panel', $html);
        $this->assertStringContainsString('tb-mega-menu-cols', $html);
        $this->assertStringContainsString('tb-mega-menu-promo', $html);
        $this->assertStringContainsString('tb-mega-badge--primary', $html);
        $this->assertStringContainsString('tb-mega-badge--accent', $html);

        // Action buttons (CTA and CTA2)
        $this->assertStringContainsString('درخواست مشاوره', $html);
        $this->assertStringContainsString('ورود', $html);

        // Drawer components for mobile
        $this->assertStringContainsString('tb-nav-header-menu-panel', $html);
        $this->assertStringContainsString('tb-nav-header-drawer-search', $html);
        $this->assertStringContainsString('tb-nav-header-drawer-ctas', $html);
        $this->assertStringContainsString('تماس فوری با کارشناسان', $html);
    }

    public function test_salimi_extensions_render_from_saved_props_without_a_second_renderer(): void
    {
        $props = TemplateLibrary::find(self::TEMPLATE_ID)['blocks'][0]['props'];
        $props['_preset_slug'] = 'header-salimi-mega';
        $props['cta2_text'] = 'ورود';
        $props['cta2_url'] = '/login';
        $props['cta2_style'] = 'outline';
        $props['topbar_enable'] = true;
        $props['topbar_badge'] = 'ویژه';
        $props['topbar_text'] = 'پیشنهاد ویژه برای شروع همکاری';
        $props['topbar_end_text'] = 'مشاهده دمو';
        $props['topbar_end_url'] = '/demo';
        $props['topbar_accent_color'] = '#C8A253';
        $props['topbar_gradient_start'] = '#071026';
        $props['topbar_gradient_end'] = '#10213F';
        $props['topbar_pattern'] = 'geometric';
        $props['topbar_pattern_opacity'] = 14;
        $props['nav_links'][0]['mega_columns'][] = [
            'title' => 'منابع',
            'subtitle' => 'برای رشد سریع‌تر',
            'items' => [[
                'label' => 'راهنمای شروع',
                'url' => '/guide',
                'description' => 'مسیر کوتاه راه‌اندازی پروژه',
                'icon' => 'book-open',
            ]],
        ];
        $props['nav_links'][0]['mega_footer_text'] = 'برای انتخاب بهتر، نسخه نمایشی را ببینید.';
        $props['nav_links'][0]['mega_footer_demo_label'] = 'مشاهده دمو';
        $props['nav_links'][0]['mega_footer_demo_url'] = '/demo';
        $props['nav_links'][0]['mega_footer_cta_label'] = 'شروع رایگان';
        $props['nav_links'][0]['mega_footer_cta_url'] = '/start';

        $html = $this->render($props, 'safhe-salimi-extensions');

        $this->assertStringContainsString('tb-nav-header--salimi-mega', $html);
        $this->assertStringContainsString('tb-nav-header-cta--second', $html);
        $this->assertStringContainsString('tb-mega-menu-footer', $html);
        $this->assertStringContainsString('tb-topbar-badge', $html);
        $this->assertStringContainsString('tb-topbar--pattern', $html);
        $this->assertStringContainsString('مشاهده دمو', $html);
        $this->assertStringContainsString('tb-mega-menu-col-subtitle', $html);
        $this->assertStringContainsString('tb-mega-menu-link-description', $html);
        $this->assertStringContainsString('tb-mega-menu-footer-cta', $html);
    }

    public function test_salimi_css_matches_reference_desktop_tablet_and_mobile_contract(): void
    {
        $css = file_get_contents(dirname(__DIR__, 3) . '/packages/saas-platform/modules/theme-runtime/resources/css/theme-runtime-header.css');

        $this->assertIsString($css);
        $this->assertStringContainsString('repeat(4,minmax(0,1fr))', $css);
        $this->assertStringContainsString('width:min(1240px,calc(100vw - 40px))', $css);
        $this->assertStringContainsString('repeat(2,minmax(0,1fr))', $css);
        $this->assertStringContainsString('width:min(360px,88vw)', $css);
        $this->assertStringContainsString('grid-template-rows:none', $css);
        $this->assertStringContainsString('inset-block:0', $css);
        // Root cause: radius adds overflow:clip and clips absolute mega panel.
        $this->assertStringContainsString('.tb-nav-header.tb-nav-header--salimi-mega[data-tb-hdr-set~="radius"]{overflow:visible!important', $css);
        $this->assertStringContainsString('.tb-nav-header.tb-nav-header--salimi-mega .tb-nav-header-root', $css);
    }

    public function test_salimi_factory_defaults_include_complete_mega_navigation(): void
    {
        $props = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::fullDefaultProps('header-salimi-mega');

        $this->assertSame('header-salimi-mega', $props['_preset_slug'] ?? null);
        $this->assertSame('#1F3A93', $props['salimi_lapis_color'] ?? null);
        $this->assertSame('#C9A227', $props['salimi_gold_color'] ?? null);
        $this->assertSame('شروع رایگان', $props['cta_text'] ?? null);
        $this->assertSame('/signup', $props['cta_url'] ?? null);
        $this->assertSame('ورود', $props['cta2_text'] ?? null);
        $this->assertSame('log-in', $props['cta2_icon'] ?? null);
        $this->assertSame('شروع رایگان ۱۴ روزه', $props['drawer_cta_text'] ?? null);
        $this->assertSame('ورود به حساب', $props['drawer_cta2_text'] ?? null);

        $megaLink = null;
        foreach ($props['nav_links'] ?? [] as $link) {
            if (($link['has_mega'] ?? false) === true) {
                $megaLink = $link;
                break;
            }
        }

        $this->assertNotNull($megaLink);
        $this->assertCount(4, $megaLink['mega_columns'] ?? []);
        $this->assertCount(5, $megaLink['mega_columns'][3]['items'] ?? []);
        $this->assertNotEmpty($megaLink['mega_footer_items'] ?? []);
        $this->assertStringContainsString('/signup', (string) ($megaLink['mega_footer_cta_url'] ?? ''));
        $this->assertStringContainsString('/demo', (string) ($megaLink['mega_footer_demo_url'] ?? ''));
        $this->assertStringContainsString('←', (string) ($megaLink['mega_footer_demo_label'] ?? ''));
    }

    public function test_salimi_mega_columns_alone_create_desktop_mega_trigger(): void
    {
        $props = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::salimiDefaults();
        $props['nav_links'][0]['has_mega'] = false;

        $html = $this->render($props, 'safhe-salimi-columns-only');

        $this->assertStringContainsString('tb-mega-menu-trigger', $html);
        $this->assertStringContainsString('tb-mega-menu-panel', $html);
        $this->assertStringContainsString('محصولات و راهکارها', $html);
    }

    public function test_salimi_legacy_props_replace_mega_and_render_complete_mobile_drawer(): void
    {
        $props = [
            '_preset_slug' => 'header-salimi-mega',
            'header_skin' => 'salimi_mega',
            'logo_text' => 'نگارین تست',
            'burger_breakpoint' => 'mobile',
            'drawer_show_ctas' => true,
            'drawer_cta_text' => 'شروع رایگان ۱۴ روزه',
            'drawer_cta_url' => '/signup',
            'drawer_cta2_text' => 'ورود به حساب',
            'drawer_cta2_url' => '/login',
            'nav_links' => [[
                'label' => 'محصولات و راهکارها',
                'url' => '#',
                'mega_columns' => [['title' => 'قدیمی', 'items' => [['label' => 'قدیمی', 'url' => '/old']]]],
            ], ['label' => 'مشتریان', 'url' => '/customers']],
            'header_rows' => [
                'topbar' => ['topbar_social', 'topbar_msgs'],
                'main' => ['menu', 'logo', 'burger', 'cta', 'cta2'],
            ],
        ];

        $html = $this->render($props, 'safhe-salimi-replacement');

        $this->assertStringContainsString('ابزارهای اصلی سامانه', $html);
        $this->assertStringContainsString('پایه', $html);
        $this->assertStringContainsString('۱۴ روز رایگان شروع کنید', $html);
        $this->assertStringContainsString('tb-nav-header-drawer-acc', $html);
        $this->assertStringContainsString('tb-nav-header-drawer-footer', $html);
        $this->assertStringContainsString('شروع رایگان ۱۴ روزه', $html);
        $this->assertStringContainsString('ورود به حساب', $html);
        $this->assertStringContainsString('data-tb-header-row="topbar"', $html);
        $this->assertStringContainsString('data-tb-header-row="main"', $html);
        $this->assertStringNotContainsString('قدیمی', $html);
    }

    public function test_salimi_legacy_props_render_factory_mega_in_base_renderer(): void
    {
        $props = [
            '_preset_slug' => 'header-salimi-mega',
            'header_skin' => 'salimi_mega',
            'logo_text' => 'نگارین تست',
        ];

        $html = $this->render($props, 'safhe-salimi-base-mega');

        $this->assertStringContainsString('tb-nav-header--salimi-mega', $html);
        $this->assertStringContainsString('محصولات و راهکارها', $html);
        $this->assertStringContainsString('tb-mega-menu-panel', $html);
        $this->assertStringContainsString('tb-mega-menu-cols', $html);
        $this->assertStringContainsString('محصولات', $html);
        $this->assertStringContainsString('قیمت‌گذاری', $html);
        $this->assertStringContainsString('tb-mega-menu-footer', $html);
    }

    public function test_salimi_snapshot_survives_shared_header_schema_normalization(): void
    {
        $snapshot = require base_path('database/data/salimi_mega_header_snapshot.php');
        $normalized = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::normalizePresetBlocks([$snapshot]);
        $props = $normalized[0]['props'] ?? [];

        $this->assertSame('header-salimi-mega', $props['_preset_slug'] ?? null);
        $planItem = $props['nav_links'][0]['mega_columns'][2]['items'][1] ?? [];
        $this->assertSame('plan', $planItem['item_type'] ?? null);
        $this->assertNotEmpty($planItem['plan_meta'] ?? null);
        $this->assertNotEmpty($planItem['plan_price'] ?? null);
        $this->assertTrue((bool) ($planItem['plan_hot'] ?? false));
        $this->assertNotEmpty($props['nav_links'][0]['mega_footer_items'] ?? []);
        $this->assertNotEmpty($props['nav_links'][0]['mega_footer_cta_url'] ?? null);
    }

    public function test_salimi_color_props_map_to_css_variables(): void
    {
        $props = TemplateLibrary::find(self::TEMPLATE_ID)['blocks'][0]['props'];
        $props['_preset_slug'] = 'header-salimi-mega';
        $props['salimi_lapis_color'] = '#1F3A93';
        $props['salimi_turquoise_color'] = '#13A89E';
        $props['salimi_gold_color'] = '#C9A227';

        $html = $this->render($props, 'safhe-salimi-colors');

        $this->assertStringContainsString('--salimi-lapis:#1F3A93', $html);
        $this->assertStringContainsString('--salimi-turq:#13A89E', $html);
        $this->assertStringContainsString('--salimi-gold:#C9A227', $html);
    }

    public function test_storefront_v1_renders_full_persian_store_header_from_canonical_renderer(): void
    {
        $props = [
            '_preset_slug' => 'header-storefront-v1',
            'header_skin' => 'storefront_v1',
            'logo_text' => 'صفحه نخست',
            'logo_text_accent' => 'نخست',
            'logo_tagline' => 'فروشگاه اینترنتی',
            'topbar_enable' => true,
            'topbar_text' => 'ارسال رایگان سفارش‌های بالای ۲ میلیون تومان',
            'topbar_highlight' => 'بالای ۲ میلیون تومان',
            'show_search' => true,
            'search_mode' => 'input',
            'show_wishlist' => true,
            'show_cart' => true,
            'show_account' => true,
            'cta2_text' => 'ورود / ثبت‌نام',
            'cta2_url' => '/login',
            'cta_text' => 'پیشنهاد شگفت‌انگیز امروز',
            'cta_url' => '/offers',
            'nav_links' => [[
                'label' => 'دسته‌بندی کالاها',
                'url' => '/categories',
                'mega_columns' => [
                    ['title' => 'خانه و آشپزخانه', 'items' => [['label' => 'لوازم آشپزخانه', 'url' => '/cat/kitchen', 'icon' => 'home']]],
                    ['title' => 'زیبایی و سلامت', 'items' => [['label' => 'آرایشی و بهداشتی', 'url' => '/cat/beauty', 'icon' => 'sparkles']]],
                    ['title' => 'مد و پوشاک', 'items' => [['label' => 'پوشاک زنانه', 'url' => '/cat/women', 'icon' => 'shopping-bag']]],
                    ['title' => 'موبایل و دیجیتال', 'items' => [['label' => 'موبایل و تبلت', 'url' => '/cat/mobile', 'icon' => 'smartphone']]],
                ],
                'mega_footer_items' => [['label' => 'ارسال سریع', 'icon' => '✦'], ['label' => 'ضمانت اصالت کالا', 'icon' => '✦']],
                'mega_footer_demo_label' => 'مشاهده همه دسته‌بندی‌ها',
                'mega_footer_demo_url' => '/categories',
                'mega_footer_cta_label' => 'شروع خرید',
                'mega_footer_cta_url' => '/shop',
            ]],
        ];

        $html = $this->render($props, 'storefront-v1-test');

        $this->assertStringContainsString('tb-nav-header--storefront-v1', $html);
        $this->assertStringContainsString('<b>بالای ۲ میلیون تومان</b>', $html);
        $this->assertStringContainsString('tb-nav-header-wishlist', $html);
        $this->assertSame(4, substr_count($html, 'class="tb-mega-menu-col"'));
        $this->assertStringContainsString('tb-mega-menu-footer-items', $html);
        $this->assertStringContainsString('مشاهده همه دسته‌بندی‌ها', $html);
        $this->assertStringContainsString('شروع خرید', $html);
    }

    public function test_storefront_actions_are_exposed_in_shared_schema(): void
    {
        $schema = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::schema();

        $this->assertArrayHasKey('show_wishlist', $schema);
        $this->assertArrayHasKey('wishlist_url', $schema);
        $this->assertArrayHasKey('topbar_highlight', $schema);
        $this->assertSame('boolean', $schema['show_wishlist']['type']);
    }

    public function test_nav_header_custom_css_is_scoped_and_sanitized(): void
    {
        $renderer = app(\SaaSPlatform\ThemeRuntime\BlockRenderer::class);
        $block = [
            'id' => 'hdr-custom-css-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'storefront_v1',
                'brand_text' => 'فروشگاه تست',
                'custom_css' => ".my-btn { color: #ff0000; }\n</style><script>alert(1)</script>\n@import url('https://evil.test/x.css');\nbody { background: url(javascript:alert(1)); }",
            ],
        ];

        $html = $renderer->renderBlock($block);

        $this->assertStringContainsString('data-tb-hdr-css="', $html);
        $this->assertStringContainsString('#tb-hdr-custom-css-1 .my-btn', $html);
        $this->assertStringNotContainsString('</style><script>', $html);
        $this->assertStringNotContainsString('@import', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_salimi_wishlist_badge_renders_count_when_positive_and_hides_when_zero(): void
    {
        $props = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::salimiDefaults();
        $props['show_wishlist'] = true;

        $rendererZero = (new \SaaSPlatform\ThemeRuntime\BlockRenderer())->setContext([
            'site_endpoints' => ['wishlist' => ['count' => 0]],
        ]);
        $htmlZero = $rendererZero->renderBlock(['id' => 'salimi-wl-zero', 'type' => 'nav_header', 'props' => $props]);
        $this->assertStringContainsString('tb-nav-header-wishlist', $htmlZero);
        $this->assertStringContainsString('data-tb-wishlist-count hidden>', $htmlZero);

        $rendererThree = (new \SaaSPlatform\ThemeRuntime\BlockRenderer())->setContext([
            'site_endpoints' => ['wishlist' => ['count' => 3]],
        ]);
        $htmlThree = $rendererThree->renderBlock(['id' => 'salimi-wl-three', 'type' => 'nav_header', 'props' => $props]);
        $this->assertStringContainsString('data-tb-wishlist-count>', $htmlThree);
        $this->assertStringContainsString('tb-wishlist-badge', $htmlThree);
    }

    public function test_salimi_mobile_drawer_css_does_not_turn_root_into_fixed_sidebar(): void
    {
        $css = file_get_contents(base_path('packages/saas-platform/modules/theme-runtime/resources/css/theme-runtime-header.css'));
        $this->assertIsString($css);
        $this->assertStringNotContainsString('.tb-nav-header--salimi-mega .tb-nav-header-root--drawer{position:fixed', $css);
        $this->assertStringContainsString('.tb-nav-header.tb-nav-header--salimi-mega .tb-nav-header-root:not(.tb-nav-header-root--inline) .tb-nav-header-links{display:flex!important;position:fixed!important', $css);
        $this->assertStringContainsString('.tb-nav-header.tb-nav-header--drawer-open', $css);
        $this->assertStringContainsString('.tb-site-header.tb-site-header--drawer-open', $css);
    }

    public function test_salimi_main_row_always_renders_desktop_and_mobile_logo_slots(): void
    {
        $props = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::salimiDefaults();
        $props['logo_image'] = 'https://example.test/logo.webp';
        $props['mobile_logo'] = 'https://example.test/mobile-logo.webp';
        $props['header_rows'] = [
            'row1' => ['topbar_msgs'],
            'row2' => ['burger', 'menu', 'search', 'account', 'wishlist', 'cart', 'cta2', 'cta'],
        ];

        $html = $this->render($props, 'salimi-logo-always');

        $this->assertStringContainsString('tb-nav-header-logo-slot--desktop', $html);
        $this->assertStringContainsString('tb-nav-header-logo-slot--mobile', $html);
    }

    public function test_salimi_topbar_renders_dragged_items_without_duplicating_logo_in_main(): void
    {
        $props = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::salimiDefaults();
        $props['logo_image'] = 'https://example.test/logo.webp';
        $props['show_dark_toggle'] = true;
        $props['header_rows'] = [
            'topbar' => ['topbar_msgs', 'logo', 'dark_toggle'],
            'main' => ['burger', 'menu', 'cta2', 'cta'],
        ];

        $html = $this->render($props, 'salimi-topbar-drag');

        $topbarPos = strpos($html, 'data-tb-header-row="topbar"');
        $mainPos = strpos($html, 'data-tb-header-row="main"');
        $this->assertNotFalse($topbarPos);
        $this->assertNotFalse($mainPos);
        $topbarSlice = substr($html, $topbarPos, $mainPos - $topbarPos);
        $mainSlice = substr($html, $mainPos);

        $this->assertStringContainsString('tb-topbar-custom-items', $topbarSlice);
        $this->assertStringContainsString('tb-nav-header-logo-slot--desktop', $topbarSlice);
        $this->assertStringContainsString('theme-toggle-desktop', $topbarSlice);
        $this->assertStringNotContainsString('tb-nav-header-logo-slot--desktop', $mainSlice);
        $this->assertTrue(\SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog::isPatchKeyAllowed('header_rows', 'header-salimi-mega'));
        $this->assertTrue(\SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog::isPatchKeyAllowed('header_order', 'header-salimi-mega'));
    }
}
