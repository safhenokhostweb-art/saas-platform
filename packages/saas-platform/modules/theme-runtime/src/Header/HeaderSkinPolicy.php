<?php

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;

final class HeaderSkinPolicy
{
    public const GLASS_PRESET = 'header-glass-nimbus';
    public const GLASS_GRANT = 'header:header-glass-nimbus';

    private const GLASS_SKINS = ['glass_nimbus', 'header_glass_nimbus'];
    private const MODERN_SKINS = ['modern', 'header_modern_v1'];
    private const GLASS_PROPS = [
        'cta_color_start',
        'cta_color_end',
        'ink_color',
        'backdrop_blur',
        'glass_bg_opacity',
        'glass_floating_top',
        'glass_shadow',
    ];

    public static function hasGlassGrant(?SiteAssetEntitlements $site): bool
    {
        return $site?->hasGrant(self::GLASS_GRANT) === true;
    }

    public static function isGlassNimbus(array $props, ?SiteAssetEntitlements $site): bool
    {
        $rawSkin = $props['header_skin'] ?? 'default';
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';

        return ($props['_preset_slug'] ?? null) === self::GLASS_PRESET
            && in_array($skin, self::GLASS_SKINS, true)
            && self::hasGlassGrant($site);
    }

    public static function effectiveSkin(array $props, ?SiteAssetEntitlements $site): string
    {
        $rawSkin = $props['header_skin'] ?? 'default';
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';
        if (in_array($skin, self::GLASS_SKINS, true)) {
            return self::isGlassNimbus($props, $site) ? 'glass_nimbus' : 'default';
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

        $props['header_skin'] = self::effectiveSkin($props, $site);

        return $props;
    }
}
