<?php

namespace Tests\Unit\ThemeBuilder;

use PHPUnit\Framework\TestCase;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessGate;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;

class HeaderSkinPolicyTest extends TestCase
{
    public function test_modern_keeps_the_converted_glass_visual_props_without_a_grant(): void
    {
        $props = HeaderSkinPolicy::sanitizeProps([
            'header_skin' => 'modern',
            'backdrop_blur' => 7,
            'glass_bg_opacity' => 60,
            'glass_floating_top' => 12,
            'cta_color_start' => '#AF3B6E',
            'cta_color_end' => '#D52273',
            'ink_color' => '#AF3B6E',
        ], SiteAssetEntitlements::none());

        $this->assertSame('modern', $props['header_skin']);
        $this->assertSame(7, $props['backdrop_blur']);
        $this->assertSame('#AF3B6E', $props['cta_color_start']);
        $this->assertSame('#D52273', $props['cta_color_end']);
        $this->assertSame('#AF3B6E', $props['ink_color']);
        $this->assertArrayNotHasKey('glass_bg_opacity', $props);
        $this->assertArrayNotHasKey('glass_floating_top', $props);
    }

    public function test_a_preset_grant_unlocks_its_glass_skin_transitively(): void
    {
        $site = SiteAssetEntitlements::make(null, [], ['header:custom-glass']);
        $props = [
            '_preset_slug' => 'custom-glass',
            'header_skin' => 'glass_nimbus',
            'backdrop_blur' => 7,
            'glass_bg_opacity' => 60,
            'ink_color' => '#AF3B6E',
        ];

        $this->assertTrue(HeaderSkinPolicy::hasPresetGrant($props, $site));
        $this->assertTrue(HeaderSkinPolicy::isGlassNimbus($props, $site));
        $this->assertSame('glass_nimbus', HeaderSkinPolicy::effectiveSkin($props, $site));
        $this->assertTrue(AssetAccessGate::isSkinAllowed('glass_nimbus', $site, $props));

        $sanitized = HeaderSkinPolicy::sanitizeProps($props, $site);
        $this->assertSame(7, $sanitized['backdrop_blur']);
        $this->assertSame(60, $sanitized['glass_bg_opacity']);
    }

    public function test_a_built_in_preset_grant_does_not_cross_unlock_another_built_in_skin(): void
    {
        $site = SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::GLASS_GRANT]);

        $this->assertTrue(HeaderSkinPolicy::isGlassNimbus([
            '_preset_slug' => HeaderSkinPolicy::GLASS_PRESET,
            'header_skin' => 'glass_nimbus',
        ], $site));
        $this->assertFalse(HeaderSkinPolicy::isCurved([
            '_preset_slug' => HeaderSkinPolicy::GLASS_PRESET,
            'header_skin' => 'curved',
        ], $site));
    }

    public function test_a_preset_grant_unlocks_its_curved_skin_transitively(): void
    {
        $site = SiteAssetEntitlements::make(null, [], ['header:custom-curved']);
        $props = [
            '_preset_slug' => 'custom-curved',
            'header_skin' => 'curved',
            'curved_capsule_bg' => '#FFFFFF',
        ];

        $this->assertTrue(HeaderSkinPolicy::isCurved($props, $site));
        $this->assertSame('curved', HeaderSkinPolicy::effectiveSkin($props, $site));
        $this->assertSame('#FFFFFF', HeaderSkinPolicy::sanitizeProps($props, $site)['curved_capsule_bg']);
    }

    public function test_corporate_v1_is_a_free_canonical_skin_for_all_supported_spellings(): void
    {
        foreach (['corporate_v1', 'corporate-v1', 'header-corporate-v1', 'header_corporate_v1'] as $alias) {
            $props = HeaderSkinPolicy::sanitizeProps([
                'header_skin' => $alias,
                'logo_text' => 'پارس نوین',
            ], SiteAssetEntitlements::none());

            $this->assertSame('corporate_v1', HeaderSkinPolicy::effectiveSkin($props, SiteAssetEntitlements::none()));
            $this->assertSame('corporate_v1', $props['header_skin']);
            $this->assertSame('header-corporate-v1', $props['_preset_slug']);
            $this->assertArrayNotHasKey('preset_slug', $props);
        }
    }

    public function test_without_any_grant_the_glass_skin_stays_demoted_and_stripped(): void
    {
        $props = [
            '_preset_slug' => 'custom-glass',
            'header_skin' => 'glass_nimbus',
            'backdrop_blur' => 7,
            'ink_color' => '#AF3B6E',
        ];
        $site = SiteAssetEntitlements::none();

        $this->assertFalse(HeaderSkinPolicy::isGlassNimbus($props, $site));
        $this->assertSame('default', HeaderSkinPolicy::effectiveSkin($props, $site));
        $this->assertFalse(AssetAccessGate::isSkinAllowed('glass_nimbus', $site, $props));

        $sanitized = HeaderSkinPolicy::sanitizeProps($props, $site);
        $this->assertSame('default', $sanitized['header_skin']);
        $this->assertArrayNotHasKey('backdrop_blur', $sanitized);
        $this->assertArrayNotHasKey('ink_color', $sanitized);
    }
}
