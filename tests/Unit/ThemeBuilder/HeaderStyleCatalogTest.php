<?php

namespace Tests\Unit\ThemeBuilder;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

class HeaderStyleCatalogTest extends TestCase
{
    public function test_salimi_legacy_aliases_and_extra_keys_are_preserved_compatibly(): void
    {
        $this->assertSame('header-salimi-mega', HeaderStyleCatalog::normalizeStyleKey(['header_skin' => 'salimi_mega']));
        $this->assertSame('header-salimi-mega', HeaderStyleCatalog::normalizeStyleKey(['header_skin' => 'header_salimi_mega']));

        $this->assertFalse(HeaderStyleCatalog::isPatchKeyAllowed('sanobar_blur', 'header-salimi-mega'));
        $this->assertFalse(HeaderStyleCatalog::isPatchKeyAllowed('sanobar_blur', 'header-salimi-mega'));
        $this->assertTrue(HeaderStyleCatalog::isPatchKeyAllowed('mega_bg', 'header-salimi-mega'));

        $legacyEntitlements = SiteAssetEntitlements::make(null, [], ['header:salimi_mega']);
        $this->assertTrue(HeaderStyleCatalog::isAllowed('header-salimi-mega', $legacyEntitlements));
    }

    public function test_public_options_stay_default_and_modern_without_grants(): void
    {
        $schema = SharedHeaderSchema::schema(SiteAssetEntitlements::none());

        // Free skins without a grant stay selectable: the base skin and the
        // free Storefront V1 skin. 'header-sanobar-net' is gated behind
        // `header:header-sanobar-net` and 'modern' is a style pack requiring a
        // grant, so neither is listed without entitlement.
        $this->assertSame(['default', 'storefront_v1', 'corporate_v1'], array_keys($schema['header_skin']['options']));
    }

    public function test_corporate_v1_is_free_and_keeps_visual_props_separate_from_content(): void
    {
        $style = HeaderStyleCatalog::styles()['corporate_v1'];
        $this->assertSame(HeaderStyleCatalog::KIND_SKIN, $style['kind']);
        $this->assertSame('corporate_v1', $style['render_skin']);
        $this->assertNull($style['grant']);
        $this->assertSame('overwrite', $style['apply_mode']);
        $this->assertSame('corporate_v1', HeaderStyleCatalog::normalizeStyleKey(['header_skin' => 'header-corporate-v1']));
        $this->assertTrue(HeaderStyleCatalog::isPatchKeyAllowed('topbar_gradient_start', 'corporate_v1'));
        $this->assertFalse(HeaderStyleCatalog::isPatchKeyAllowed('corporate_topbar_login_label', 'corporate_v1'));
        $this->assertFalse(HeaderStyleCatalog::isPatchKeyAllowed('nav_links', 'corporate_v1'));
    }

    public function test_glass_and_curved_appear_only_with_their_grants(): void
    {
        $glass = SharedHeaderSchema::schema(
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::GLASS_GRANT])
        );
        $this->assertArrayHasKey('glass_nimbus', $glass['header_skin']['options']);

        $curved = SharedHeaderSchema::schema(
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT])
        );
        $this->assertArrayHasKey('curved', $curved['header_skin']['options']);
        $this->assertSame('هدر منحنی', $curved['header_skin']['options']['curved']);
    }

    public function test_style_packs_appear_with_their_header_or_template_grant(): void
    {
        $viaHeader = SharedHeaderSchema::schema(
            SiteAssetEntitlements::make(null, [], ['header:header-mega-store'])
        );
        $this->assertArrayHasKey('header-mega-store', $viaHeader['header_skin']['options']);

        $viaTemplate = SharedHeaderSchema::schema(
            SiteAssetEntitlements::make(null, [], ['header:header-mobile-standard'])
        );
        $this->assertArrayHasKey('header-mobile-standard', $viaTemplate['header_skin']['options']);
    }

    public function test_restricted_style_packs_are_not_offered_outside_scope(): void
    {
        $schema = SharedHeaderSchema::schema(SiteAssetEntitlements::none());

        $this->assertArrayNotHasKey('solar-header', $schema['header_skin']['options']);
        $this->assertArrayNotHasKey('safhe-header', $schema['header_skin']['options']);
        $this->assertArrayNotHasKey('header-glass', $schema['header_skin']['options']);
        $this->assertArrayNotHasKey('header-promo-two-tier', $schema['header_skin']['options']);
    }

    public function test_patch_allowlist_never_contains_authored_content(): void
    {
        foreach (['default', 'modern', 'glass_nimbus', 'curved', 'header-mega-store', 'solar-header', 'safhe-header'] as $style) {
            $this->assertFalse(
                HeaderStyleCatalog::isPatchKeyAllowed('logo_text', $style),
                "{$style} must not overwrite the logo text"
            );
            $this->assertFalse(
                HeaderStyleCatalog::isPatchKeyAllowed('nav_links', $style),
                "{$style} must not overwrite authored navigation"
            );
            $this->assertFalse(
                HeaderStyleCatalog::isPatchKeyAllowed('cta_text', $style),
                "{$style} must not overwrite authored CTA copy"
            );
            $this->assertFalse(
                HeaderStyleCatalog::isPatchKeyAllowed('social_links', $style),
                "{$style} must not overwrite authored social links"
            );
        }

        $this->assertTrue(HeaderStyleCatalog::isPatchKeyAllowed('curved_badge_text', 'curved'));
        $this->assertTrue(HeaderStyleCatalog::isPatchKeyAllowed('mega_bg', 'solar-header'));
    }

    public function test_style_pack_key_survives_sanitization_but_renders_on_the_base_skin(): void
    {
        $site = SiteAssetEntitlements::make(null, [], ['header:header-mega-store']);
        $props = [
            'header_skin' => 'header-mega-store',
            '_preset_slug' => 'header-mega-store',
            'logo_text' => 'فروشگاه من',
            'nav_links' => [['label' => 'خانه', 'url' => '/']],
        ];

        $sanitized = HeaderSkinPolicy::sanitizeProps($props, $site);

        $this->assertSame('header-mega-store', $sanitized['header_skin']);
        $this->assertSame('default', HeaderSkinPolicy::effectiveSkin($props, $site));
        $this->assertSame('فروشگاه من', $sanitized['logo_text']);
        $this->assertSame($props['nav_links'], $sanitized['nav_links']);
    }

    public function test_default_props_for_a_style_contain_visual_defaults_but_no_authored_content(): void
    {
        $defaults = HeaderStyleCatalog::defaultProps('glass_nimbus');

        $this->assertArrayHasKey('backdrop_blur', $defaults);
        $this->assertArrayNotHasKey('logo_text', $defaults);
        $this->assertArrayNotHasKey('nav_links', $defaults);
        $this->assertArrayNotHasKey('cta_text', $defaults);
    }
}
