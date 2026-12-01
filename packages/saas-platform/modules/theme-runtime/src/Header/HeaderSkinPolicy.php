<?php

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;

final class HeaderSkinPolicy
{
    public const GLASS_PRESET = 'header-glass-nimbus';
    public const GLASS_GRANT = 'header:header-glass-nimbus';
    public const CURVED_PRESET = 'header-curved';
    public const CURVED_GRANT = 'header:header-curved';

    private const GLASS_SKINS = ['glass_nimbus', 'header_glass_nimbus'];
    private const MODERN_SKINS = ['modern', 'header_modern_v1'];
    private const CURVED_SKINS = ['curved', 'header_curved', 'header-curved'];
    private const GLASS_PROPS = [
        'cta_color_start',
        'cta_color_end',
        'ink_color',
        'backdrop_blur',
        'glass_bg_opacity',
        'glass_floating_top',
        'glass_shadow',
    ];
    private const CURVED_PROPS = [
        'curved_capsule_bg',
        'curved_medallion_bg',
        'curved_inner_circle_bg',
        'curved_ribbon_bg',
        'curved_ribbon_text_color',
        'curved_topbar_accent_color',
        'curved_topbar_social_bg',
        'curved_pill_radius',
        'curved_hide_circle_on_scroll',
        'curved_sticky_logo_scale',
        'curved_circle_bg_image',
        'curved_circle_overlay_color',
        'curved_circle_overlay_opacity',
        'curved_circle_show_logo',
        'curved_show_badge',
        'curved_badge_text',
        'curved_badge_icon',
        'curved_badge_url',
    ];

    public static function hasGlassGrant(?SiteAssetEntitlements $site): bool
    {
        return $site?->hasGrant(self::GLASS_GRANT) === true;
    }

    public static function hasCurvedGrant(?SiteAssetEntitlements $site): bool
    {
        return $site?->hasGrant(self::CURVED_GRANT) === true;
    }

    public static function isGlassNimbus(array $props, ?SiteAssetEntitlements $site): bool
    {
        $rawSkin = $props['header_skin'] ?? 'default';
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';

        return ($props['_preset_slug'] ?? null) === self::GLASS_PRESET
            && in_array($skin, self::GLASS_SKINS, true)
            && self::hasGlassGrant($site);
    }

    public static function isCurved(array $props, ?SiteAssetEntitlements $site): bool
    {
        $rawSkin = $props['header_skin'] ?? (($props['_preset_slug'] ?? null) === self::CURVED_PRESET ? 'curved' : 'default');
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';

        return in_array($skin, self::CURVED_SKINS, true)
            && self::hasCurvedGrant($site);
    }

    public static function effectiveSkin(array $props, ?SiteAssetEntitlements $site): string
    {
        $rawSkin = $props['header_skin'] ?? (($props['_preset_slug'] ?? null) === self::CURVED_PRESET ? 'curved' : 'default');
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';
        if (in_array($skin, self::GLASS_SKINS, true)) {
            return self::isGlassNimbus($props, $site) ? 'glass_nimbus' : 'default';
        }
        if (in_array($skin, self::CURVED_SKINS, true)) {
            return self::isCurved($props, $site) ? 'curved' : 'default';
        }
        if (in_array($skin, self::MODERN_SKINS, true)) {
            return 'modern';
        }

        return 'default';
    }

    public static function sanitizeProps(array $props, ?SiteAssetEntitlements $site): array
    {
        if (!self::isGlassNimbus($props, $site)) {
            foreach (self::GLASS_PROPS as $key) {
                unset($props[$key]);
            }
        }
        if (!self::isCurved($props, $site)) {
            foreach (self::CURVED_PROPS as $key) {
                unset($props[$key]);
            }
        }

        $props['header_skin'] = self::effectiveSkin($props, $site);

        return $props;
    }
}
