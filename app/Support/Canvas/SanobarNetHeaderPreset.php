<?php

namespace App\Support\Canvas;

use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

/**
 * The registered Sanobar Net preset asset. Its props are the unified
 * base-header defaults from theme-runtime (the single factory source
 * both hosts render), so the asset seeded in the platform database,
 * the Live Studio and the customer-site canvas always describe the
 * same header: canonical skin + slug, mega-menu navigation, design
 * tokens and the complete action set.
 */
final class SanobarNetHeaderPreset
{
    public const SLUG = 'header-sanobar-net';
    public const VERSION = '1.3.0';

    public static function cssVars(): array
    {
        return SharedHeaderSchema::sanobarCssVars();
    }

    public static function navLinks(): array
    {
        return SharedHeaderSchema::sanobarNavLinks();
    }

    public static function props(): array
    {
        return array_merge(SharedHeaderSchema::defaultProps(self::SLUG), [
            'asset_version' => self::VERSION,
        ]);
    }

    public static function blocks(): array
    {
        $props = self::props();

        // Both keys on purpose: historical consumers read `settings`,
        // the canonical renderer/marketplace paths read `props`. One
        // array, two names, so no consumer can miss the authored values.
        return [
            [
                'id' => 'sanobar-net-header-block',
                'type' => 'nav_header',
                'props' => $props,
                'settings' => $props,
            ],
        ];
    }
}
