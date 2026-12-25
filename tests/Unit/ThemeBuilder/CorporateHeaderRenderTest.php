<?php

namespace Tests\Unit\ThemeBuilder;

use App\Services\ThemeBuilder\BlockRenderer;
use PHPUnit\Framework\TestCase;
use SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

class CorporateHeaderRenderTest extends TestCase
{
    public function test_corporate_factory_defaults_and_schema_round_trip_keep_authored_content(): void
    {
        $props = SharedHeaderSchema::defaultProps('corporate_v1');

        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('header-corporate-v1', $props['_preset_slug']);
        $this->assertSame('پارس نوین', $props['logo_text']);
        $this->assertSame('راهکارهای یکپارچه سازمانی', $props['logo_tagline']);
        $this->assertSame('۰۲۱ - ۹۱۰۰ ۹۱۰۰', $props['topbar_phone']);
        $this->assertSame('info@parsnovin.ir', $props['topbar_email']);

        $fields = SharedHeaderSchema::schema();
        $this->assertSame('آیتم‌های منوی ناوبری (لینک‌ها و مگامنو)', $fields['nav_links']['label']);
        $this->assertTrue($fields['menu_items']['hidden'], 'Legacy menu repeater is retained for data compatibility but hidden to prevent duplicate controls.');
        $this->assertArrayHasKey('mega_columns', $fields['nav_links']['fields']);
        foreach ([
            'corporate_topbar_login_label',
            'corporate_topbar_login_url',
            'corporate_lang_active',
            'corporate_lang_alt',
            'corporate_search_suggestions',
            'corporate_drawer_support_phone',
            'topbar_show_phone',
            'topbar_show_email',
        ] as $key) {
            $this->assertArrayHasKey($key, $fields, "Corporate content field {$key} must survive schema normalization");
        }

        $normalized = SharedHeaderSchema::normalizePresetBlocks([
            ['id' => 'corp1', 'type' => 'nav_header', 'props' => $props],
        ]);
        $saved = $normalized[0]['props'];
        $this->assertSame('corporate_v1', $saved['header_skin']);
        $this->assertSame('ورود مشتریان', $saved['corporate_topbar_login_label']);
        $this->assertCount(7, $saved['nav_links']);
        $megaItems = array_merge(
            $saved['nav_links'][1]['mega_columns'][0]['items'] ?? [],
            $saved['nav_links'][1]['mega_columns'][1]['items'] ?? [],
        );
        $this->assertCount(4, $megaItems);
    }

    public function test_corporate_preset_identity_survives_base_skin_value_after_fidelity_is_disabled(): void
    {
        $normalized = SharedHeaderSchema::normalizePresetBlocks([
            ['id' => 'corp-fidelity-toggle', 'type' => 'nav_header', 'props' => [
                'header_skin' => 'default',
                '_preset_slug' => 'header-corporate-v1',
                'custom_render_mode' => 'canonical',
                'custom_html' => '',
            ]],
        ]);

        $props = $normalized[0]['props'];
        $this->assertSame('corporate_v1', $props['header_skin']);
        $this->assertSame('header-corporate-v1', $props['_preset_slug']);
    }

    public function test_corporate_layout_can_reorder_menu_across_base_header_rows(): void
    {
        $layout = HeaderLayoutResolver::resolve([
            'header_skin' => 'corporate_v1',
            'header_rows' => [
                'row1' => ['topbar_social', 'topbar_msgs'],
                'row2' => ['logo', 'search', 'cta', 'burger'],
                'row3' => ['menu', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'cta2'],
            ],
        ]);

        $this->assertSame(['topbar_social', 'topbar_msgs', 'corp_login', 'corp_lang'], $layout['rows']['row1']);
        $this->assertContains('menu', $layout['rows']['row3']);
        $this->assertContains('phone', $layout['rows']['row3']);
        $this->assertSame([], $layout['displaced']);
    }

    public function test_corporate_topbar_respects_slot_order_and_contact_visibility(): void
    {
        $props = SharedHeaderSchema::defaultProps('corporate_v1');
        $props['header_rows']['row1'] = ['corp_lang', 'corp_login', 'topbar_msgs', 'topbar_social'];
        $props['topbar_show_phone'] = false;

        $html = (new BlockRenderer())->renderBlock([
            'id' => 'corporate-topbar-order-test',
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $langPosition = strpos($html, 'data-tb-header-element="corp_lang"');
        $loginPosition = strpos($html, 'data-tb-header-element="corp_login"');
        $messagesPosition = strpos($html, 'data-tb-header-element="topbar_msgs"');
        $this->assertIsInt($langPosition);
        $this->assertIsInt($loginPosition);
        $this->assertIsInt($messagesPosition);
        $this->assertLessThan($loginPosition, $langPosition);
        $this->assertLessThan($messagesPosition, $loginPosition);
        $this->assertMatchesRegularExpression('/<div class="tb-corp-topbar-meta"[^>]*>(.*?)<\/div>/s', $html);
        preg_match('/<div class="tb-corp-topbar-meta"[^>]*>(.*?)<\/div>/s', $html, $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $this->assertStringNotContainsString('tel:', $matches[1]);
        $this->assertStringContainsString('mailto:info@parsnovin.ir', $matches[1]);
    }

    public function test_drawer_search_requires_the_base_search_control(): void
    {
        $props = SharedHeaderSchema::defaultProps('corporate_v1');
        $props['show_search'] = false;
        $props['drawer_show_search'] = true;

        $html = (new BlockRenderer())->renderBlock([
            'id' => 'corporate-drawer-search-test',
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $markup = explode('<script data-tb-block-asset', $html, 2)[0];
        $this->assertStringNotContainsString('class="tb-corp-drawer-search"', $markup);
        $this->assertStringNotContainsString('data-tb-corp-search-open', $markup);
    }

    public function test_renderer_emits_canonical_corporate_header_with_live_interactions(): void
    {
        $props = SharedHeaderSchema::defaultProps('corporate_v1');
        $html = (new BlockRenderer())->renderBlock([
            'id' => 'corporate-header-test',
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $this->assertStringContainsString('tb-nav-header--corporate-v1', $html);
        $this->assertStringContainsString('info@parsnovin.ir', $html);
        $this->assertStringContainsString('tel:+982191009100', $html);
        $this->assertSame('string', SharedHeaderSchema::schema()['corporate_topbar_login_label']['type']);
        $this->assertStringContainsString('tb-corp-search-trigger', $html);
        $this->assertStringContainsString('data-tb-corp-search-open', $html);
        $this->assertStringContainsString('tb-corp-mega', $html);
        $this->assertStringContainsString('مدیریت اسناد، گردش کار و نامه‌نگاری سازمانی', $html);
        $this->assertStringContainsString('data-tb-corp-drawer-open', $html);
        $this->assertStringContainsString('data-tb-corp-drawer-close', $html);
        $this->assertStringContainsString('پشتیبانی و فروش', $html);
        $this->assertStringNotContainsString('برند شما', $html);
        $this->assertStringNotContainsString('tb-corp-phone', $html);
    }

    public function test_content_style_and_advanced_tabs_wire_to_corporate_and_base_header_render(): void
    {
        $props = SharedHeaderSchema::defaultProps('corporate_v1');
        $props['brand_name'] = 'برند قدیمی';
        $props['logo_text'] = 'پارس نوین ویرایش‌شده';
        $props['phone'] = '۰۲۱ - ۸۸۰۰ ۸۸۰۰';
        $props['bg_color'] = '#f8fafc';
        $props['text_color'] = '#0f172a';
        $props['topbar_bg'] = '#1e293b';
        $props['cta_bg_color'] = '#16a34a';
        $props['menu_color'] = '#334155';
        $props['menu_color_hover'] = '#2563eb';
        $props['logo_animation'] = 'pulse';
        $props['shrink_on_scroll'] = false;
        $props['drawer_side'] = 'end';

        $normalized = SharedHeaderSchema::normalizePresetBlocks([
            ['id' => 'corp-tabs', 'type' => 'nav_header', 'props' => $props],
        ]);
        $saved = $normalized[0]['props'];

        $this->assertSame('#16a34a', $saved['cta_bg_color']);
        $this->assertSame('#2563eb', $saved['menu_color_hover']);
        $this->assertSame(8, $saved['menu_item_radius']);

        $html = (new BlockRenderer())->renderBlock($normalized[0]);
        $this->assertStringContainsString('پارس نوین ویرایش‌شده', $html);
        $this->assertStringNotContainsString('برند قدیمی', $html);
        $this->assertStringContainsString('tel:+982188008800', $html);
        $this->assertStringContainsString('tb-logo-anim-pulse', $html);
        $this->assertStringContainsString('tb-corp-drawer-panel--left', $html);
        $this->assertStringContainsString('noshrink', $html);
        $this->assertStringContainsString('background:#1e293b;', $html);
        $this->assertStringContainsString('--tb-hdr-cta-bg:#16a34a', $html);
        $this->assertStringContainsString('data-tb-hdr-set="', $html);
        $this->assertStringContainsString('cta-bg', $html);
        $this->assertStringContainsString('bg', $html);
        $this->assertStringContainsString('text', $html);

        // Switching to base default skin preserves the 4-item Services mega menu.
        $baseProps = $saved;
        $baseProps['header_skin'] = 'default';
        $baseProps['_preset_slug'] = 'header-default';
        $baseHtml = (new BlockRenderer())->renderBlock([
            'id' => 'base-mega-test',
            'type' => 'nav_header',
            'props' => $baseProps,
        ]);
        $this->assertStringContainsString('tb-mega-menu-panel', $baseHtml);
        $this->assertStringContainsString('اتوماسیون اداری', $baseHtml);
        $this->assertStringContainsString('طراحی سایت سازمانی', $baseHtml);
    }

    public function test_mega_menu_click_handler_does_not_double_toggle_corporate_v1(): void
    {
        $jsPath = dirname(__DIR__, 3) . '/packages/saas-platform/modules/theme-runtime/resources/js/blocks/site-header.js';
        $js = file_get_contents($jsPath);
        $this->assertIsString($js);
        $this->assertStringContainsString("if (trigger.closest('.tb-nav-header--corporate-v1')) return;", $js);
        $this->assertStringContainsString("item.classList.remove('tb-mega-suppress');", $js);
        $this->assertStringContainsString('corpRunSuggest', $js);

        $formsJsPath = dirname(__DIR__, 3) . '/packages/saas-platform/modules/theme-runtime/resources/js/blocks/site-forms.js';
        $formsJs = file_get_contents($formsJsPath);
        $this->assertIsString($formsJs);
        $this->assertStringContainsString('tb-corp-search-form', $formsJs);
        $this->assertStringContainsString('tb-corp-drawer-search', $formsJs);
    }

    public function test_responsive_header_rows_isolate_desktop_tablet_and_mobile(): void
    {
        $props = SharedHeaderSchema::defaultProps('corporate_v1');
        $props['header_rows']['row2'] = ['logo', 'search', 'cta', 'burger'];
        $props['header_rows_tablet'] = [
            'row1' => ['topbar_msgs', 'topbar_social'],
            'row2' => ['burger', 'logo', 'search'],
            'row3' => ['menu', 'cta'],
        ];
        $props['header_rows_mobile'] = [
            'row1' => ['topbar_msgs'],
            'row2' => ['logo', 'burger', 'search'],
            'row3' => [],
        ];

        $normalized = SharedHeaderSchema::normalizePresetBlocks([
            ['id' => 'corp-bp', 'type' => 'nav_header', 'props' => $props],
        ]);
        $saved = $normalized[0]['props'];
        $this->assertSame(['burger', 'logo', 'search'], $saved['header_rows_tablet']['row2']);
        $this->assertSame(['logo', 'burger', 'search'], $saved['header_rows_mobile']['row2']);

        $html = (new BlockRenderer())->renderBlock($normalized[0]);
        $this->assertStringContainsString('tb-corp-bp--desktop', $html);
        $this->assertStringContainsString('tb-corp-bp--tablet', $html);
        $this->assertStringContainsString('tb-corp-bp--mobile', $html);
    }
}
