<?php

namespace Tests\Feature\ThemeBuilder;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessGate;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\HeaderDataResolver;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;
use Tests\TestCase;

/**
 * ADR-091 / ADR-087: Glass Nimbus skin must never leak into standard headers.
 *
 * Rules validated:
 *  1. nav_header with header_skin=glass_nimbus but _preset_slug != header-glass-nimbus
 *     → no glass class, no glass styles in rendered HTML.
 *  2. nav_header with _preset_slug=header-glass-nimbus but no access grant
 *     → isGlass is false → no glass class.
 *  3. header_glass_nimbus block type (legacy) with correct preset but no grant
 *     → glass class removed.
 */
class HeaderGlassNimbusIsolationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeRenderer(?SiteAssetEntitlements $entitlements = null): BlockRenderer
    {
        return app(BlockRenderer::class)->setContext(['site_entitlements' => $entitlements]);
    }

    private function minimalNavHeaderProps(array $overrides = []): array
    {
        return array_merge([
            'show_top_bar'       => false,
            'show_mega_menu'     => false,
            'show_search'        => false,
            'show_cart'          => false,
            'show_account'       => false,
            'show_dark_toggle'   => false,
            'show_social_icons'  => false,
            'cta_text'           => '',
            'menu_source'        => 'none',
            'header_skin'        => 'glass_nimbus',  // ← attacker tries to set this
            '_preset_slug'       => 'header-default', // ← NOT the glass preset
        ], $overrides);
    }

    // ─── Test 1: skin=glass_nimbus but wrong preset → no glass class ──────────

    public function test_nav_header_with_glass_skin_but_wrong_preset_has_no_glass_class(): void
    {
        $renderer = $this->makeRenderer();
        $html = $renderer->renderBlock([
            'type' => 'nav_header',
            'props' => $this->minimalNavHeaderProps(),
        ]);

        $this->assertIsString($html);
        $this->assertStringNotContainsString(
            'tb-header-skin--glass-nimbus',
            $html,
            'Glass Nimbus CSS class must not appear when _preset_slug is not header-glass-nimbus'
        );
    }

    public function test_nav_header_with_glass_skin_but_wrong_preset_has_no_glass_backdrop(): void
    {
        $renderer = $this->makeRenderer();
        $html = $renderer->renderBlock([
            'type' => 'nav_header',
            'props' => $this->minimalNavHeaderProps(),
        ]);

        // Glass-specific CSS custom properties must not appear
        $this->assertStringNotContainsString('--tb-glass-bg', $html);
        $this->assertStringNotContainsString('backdrop-filter', $html);
    }

    // ─── Test 2: correct preset but no grant → still no glass class ───────────

    public function test_nav_header_with_glass_preset_but_no_grant_has_no_glass_class(): void
    {
        $renderer = $this->makeRenderer();
        $props = $this->minimalNavHeaderProps([
            '_preset_slug' => 'header-glass-nimbus',
            'header_skin'  => 'glass_nimbus',
        ]);

        // Pass null entitlements (no site context) → access gate denies
        $html = $renderer->renderBlock([
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $this->assertIsString($html);
        $this->assertStringNotContainsString(
            'tb-header-skin--glass-nimbus',
            $html,
            'Glass Nimbus class must not appear without an active site_asset_grant'
        );
    }

    // ─── Test 3: default skin → absolutely no trace of glass ─────────────────

    public function test_nav_header_with_default_skin_has_no_glass_anything(): void
    {
        $renderer = $this->makeRenderer();
        $props = $this->minimalNavHeaderProps([
            'header_skin'  => 'default',
            '_preset_slug' => 'header-default',
        ]);

        $html = $renderer->renderBlock([
            'type' => 'nav_header',
            'props' => $props,
        ]);

        $this->assertStringNotContainsString('glass-nimbus', $html);
        $this->assertStringNotContainsString('glass_nimbus', $html);
        $this->assertStringNotContainsString('tb-header-skin--glass', $html);
    }

    // ─── Test 4: header_glass_nimbus legacy block type without grant ──────────

    public function test_legacy_glass_block_type_without_grant_has_no_glass_class(): void
    {
        $renderer = $this->makeRenderer();
        $props = [
            'show_top_bar'    => false,
            'show_mega_menu'  => false,
            'show_search'     => false,
            'show_cart'       => false,
            'show_account'    => false,
            'show_dark_toggle'=> false,
            'show_social_icons'=> false,
            'cta_text'        => '',
            'menu_source'     => 'none',
            '_preset_slug'    => 'header-glass-nimbus',
        ];

        // null entitlements → no grant
        $html = $renderer->renderBlock([
            'type' => 'header_glass_nimbus',
            'props' => $props,
        ]);

        $this->assertIsString($html);
        $this->assertStringNotContainsString(
            'tb-header-skin--glass-nimbus',
            $html,
            'Legacy header_glass_nimbus block must not get glass class without a site grant'
        );
    }

    public function test_exact_preset_and_grant_render_glass_cta_and_variables(): void
    {
        $grant = SiteAssetEntitlements::make(null, [], ['header:header-glass-nimbus']);
        $props = $this->minimalNavHeaderProps([
            '_preset_slug' => 'header-glass-nimbus',
            'cta_text' => 'شروع کنید',
            'cta_url' => '/contact',
            'cta_color_start' => '#ff0055',
            'cta_color_end' => '#aa00ff',
            'ink_color' => '#112233',
            'backdrop_blur' => 24,
        ]);

        $html = $this->makeRenderer($grant)->renderBlock([
            'type' => 'nav_header',
            'id' => 'granted_glass',
            'props' => $props,
        ]);

        $this->assertStringContainsString('tb-header-skin--glass-nimbus', $html);
        $this->assertStringContainsString('tb-header-cta-primary', $html);
        $this->assertStringContainsString('←', $html);
        $this->assertStringContainsString('--color-tgn01-cta1:#ff0055', $html);
        $this->assertStringContainsString('--tgn01-glass-blur:24px', $html);
    }

    public function test_unauthorized_glass_cannot_leak_cta_arrow_classes_or_style_vars(): void
    {
        $props = $this->minimalNavHeaderProps([
            '_preset_slug' => 'header-glass-nimbus',
            'cta_text' => 'شروع کنید',
            'cta_url' => '/contact',
            'cta_color_start' => '#ff0055',
            'cta_color_end' => '#aa00ff',
            'ink_color' => '#112233',
            'backdrop_blur' => 24,
            'glass_shadow' => '0 1px 2px #000000',
        ]);

        foreach ([null, SiteAssetEntitlements::none()] as $entitlements) {
            $html = $this->makeRenderer($entitlements)->renderBlock([
                'type' => 'nav_header',
                'id' => 'denied_glass',
                'props' => $props,
            ]);

            $this->assertStringNotContainsString('tb-header-skin--glass-nimbus', $html);
            $this->assertStringNotContainsString('tb-header-cta-primary', $html);
            $this->assertStringNotContainsString('tb-btn-arrow', $html);
            $this->assertStringNotContainsString('--color-tgn01-', $html);
            $this->assertStringNotContainsString('--tgn01-glass-', $html);
            $this->assertStringNotContainsString('--tb-hdr-blur', $html);
        }
    }

    public function test_wrong_preset_is_denied_even_with_the_exact_grant(): void
    {
        $grant = SiteAssetEntitlements::make(null, [], ['header:header-glass-nimbus']);
        $html = $this->makeRenderer($grant)->renderBlock([
            'type' => 'nav_header',
            'props' => $this->minimalNavHeaderProps([
                '_preset_slug' => 'header-default',
                'cta_text' => 'شروع کنید',
            ]),
        ]);

        $this->assertStringNotContainsString('tb-header-skin--glass-nimbus', $html);
        $this->assertStringNotContainsString('tb-header-cta-primary', $html);
        $this->assertStringNotContainsString('--tgn01-glass-', $html);
    }

    public function test_designer_and_entitlement_key_bypasses_do_not_allow_the_glass_skin(): void
    {
        $this->assertFalse(AssetAccessGate::isSkinAllowed('glass_nimbus', SiteAssetEntitlements::platformDesigner()));
        $this->assertFalse(AssetAccessGate::isSkinAllowed(
            'glass_nimbus',
            SiteAssetEntitlements::make(null, ['header_glass_nimbus'])
        ));
        $this->assertTrue(AssetAccessGate::isSkinAllowed(
            'glass_nimbus',
            SiteAssetEntitlements::make(null, [], ['header:header-glass-nimbus'])
        ));
    }

    public function test_resolver_and_inspector_fail_closed_without_the_exact_grant(): void
    {
        $props = $this->minimalNavHeaderProps([
            '_preset_slug' => 'header-glass-nimbus',
            'backdrop_blur' => 30,
            'ink_color' => '#112233',
        ]);
        $resolved = HeaderDataResolver::resolve($props, ['site_entitlements' => SiteAssetEntitlements::none()]);

        $this->assertSame('default', $resolved['header_skin']);
        $this->assertArrayNotHasKey('backdrop_blur', $resolved['raw_props']);
        $this->assertArrayNotHasKey('ink_color', $resolved['raw_props']);
        $this->assertSame(0, $resolved['style']['backdrop_blur']);

        $definition = ['schema' => SharedHeaderSchema::schema()];
        $denied = InspectorFieldRegistry::normalizeDefinition($definition, SiteAssetEntitlements::none());
        $granted = InspectorFieldRegistry::normalizeDefinition(
            $definition,
            SiteAssetEntitlements::make(null, [], ['header:header-glass-nimbus'])
        );
        foreach (['ink_color', 'backdrop_blur', 'glass_bg_opacity', 'glass_floating_top', 'glass_shadow'] as $key) {
            $this->assertArrayNotHasKey($key, $denied['schema']);
            $this->assertArrayHasKey($key, $granted['schema']);
        }
        // ADR-091: the CTA's gradient stops are universal Style-tab controls,
        // not glass-exclusive ones — they must stay available on a header that
        // was converted from code, whatever the skin policy decides.
        foreach (['cta_color_start', 'cta_color_end'] as $key) {
            $this->assertArrayHasKey($key, $denied['schema'], $key . ' is not glass-exclusive');
            $this->assertArrayHasKey($key, $granted['schema']);
            $this->assertSame('style', $denied['schema'][$key]['panel'] ?? null);
        }
    }

    public function test_legacy_header_types_have_no_separate_renderer_bypass(): void
    {
        $this->assertFalse(method_exists(BlockRenderer::class, 'renderHeaderModernV1'));
        $this->assertFalse(method_exists(BlockRenderer::class, 'renderHeaderGlassNimbus'));
    }

    public function test_all_header_skins_share_the_same_structural_capabilities(): void
    {
        $grant = SiteAssetEntitlements::make(null, [], ['header:header-glass-nimbus']);
        $props = [
            '_preset_slug' => 'header-glass-nimbus',
            'logo_text' => 'برند',
            'topbar_enable' => true,
            'topbar_text' => 'ارسال رایگان',
            'nav_links' => [[
                'label' => 'محصولات',
                'url' => '/products',
                'icon' => 'shopping-bag',
                'mega_columns' => [[
                    'title' => 'دسته‌ها',
                    'items' => [['label' => 'محصول اول', 'url' => '/products/first']],
                ]],
            ]],
            'show_search' => true,
            'show_cart' => true,
            'show_account' => true,
            'show_dark_toggle' => true,
            'header_social_display' => 'main_header',
            'social_links' => [['network' => 'telegram', 'url' => 'https://t.me/example']],
            'social_icon_size' => 22,
            'phone' => '09120000000',
            'cta_text' => 'شروع کنید',
            'cta_url' => '/contact',
            'cta_glow_enabled' => true,
            'mobile_drawer_width' => 360,
            'mobile_drawer_height' => 90,
            'drawer_show_search' => true,
            'drawer_show_social' => true,
            'drawer_show_ctas' => true,
        ];
        $markers = [
            'tb-nav-header-topbar',
            'tb-mega-menu',
            'tb-icon-svg',
            'tb-nav-header-search',
            'tb-nav-header-cart',
            'tb-nav-header-account',
            'tb-theme-toggle',
            'tb-nav-header-social',
            'tb-cta--glow',
            'class="tb-nav-header-phone',
            'tb-nav-header-menu-panel',
            '--tb-drawer-width:360px',
            '--tb-drawer-height:90vh',
            'data-tb-target-content="cta"',
            'data-tb-target-style="cta_style"',
        ];

        foreach (['default', 'modern', 'glass_nimbus'] as $skin) {
            $renderer = $this->makeRenderer($grant)->setContext([
                'editor_mode' => true,
                'site_entitlements' => $grant,
            ]);
            $html = $renderer->renderBlock([
                'type' => 'nav_header',
                'id' => 'parity_' . $skin,
                'props' => array_merge($props, ['header_skin' => $skin]),
            ]);

            foreach ($markers as $marker) {
                $this->assertStringContainsString($marker, $html, "{$skin} is missing {$marker}");
            }
            $this->assertSame(1, substr_count($html, '-theme-toggle-desktop"'));
            $this->assertSame(1, substr_count($html, '-theme-toggle-mobile"'));
        }
    }
}
