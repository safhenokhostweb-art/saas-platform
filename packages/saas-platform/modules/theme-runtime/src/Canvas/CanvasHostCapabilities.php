<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Canvas;

/**
 * Host capability contract for the ONE shared Canvas editor surface.
 *
 * The platform editor and the tenant (customer) editor render the same
 * theme-runtime partials. Neither host may fork a partial just to hide a
 * feature the other one must not have. Instead the host declares what it
 * supports and the shared views gate themselves on these flags.
 *
 * "platform" is the SaaS admin surface (every feature available).
 * "tenant" is the customer site editor (no data binding, no marketplace
 * administration, ...).
 */
final class CanvasHostCapabilities
{
    public const DATA_BINDING = 'data_binding';
    public const ASSET_MARKETPLACE = 'asset_marketplace';
    public const INSPECT_MODE = 'inspect_mode';
    public const MODULE_PRESENTATIONS = 'module_presentations';
    public const TEMPLATE_LIBRARY = 'template_library';
    public const SECTION_LIBRARY = 'section_library';
    public const SITE_UPDATES = 'site_updates';
    public const MOTION_PICKER = 'motion_picker';

    /**
     * @return list<string>
     */
    public static function features(): array
    {
        return [
            self::DATA_BINDING,
            self::ASSET_MARKETPLACE,
            self::INSPECT_MODE,
            self::MODULE_PRESENTATIONS,
            self::TEMPLATE_LIBRARY,
            self::SECTION_LIBRARY,
            self::SITE_UPDATES,
            self::MOTION_PICKER,
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function platform(): array
    {
        return array_merge(array_fill_keys(self::features(), true), [
            self::MOTION_PICKER => false,
        ]);
    }

    /**
     * @return array<string, bool>
     */
    public static function tenant(): array
    {
        return array_merge(self::platform(), [
            self::DATA_BINDING => false,
            self::ASSET_MARKETPLACE => false,
            self::SITE_UPDATES => false,
            self::MOTION_PICKER => true,
        ]);
    }

    /**
     * Resolve a host preset name ("platform", "tenant") or an explicit
     * capability map. Explicit maps keep every platform feature unless the
     * host explicitly turns it off, so adding a new capability does not
     * silently disable it for existing hosts.
     *
     * @param  array<string, bool>|string|null  $host
     * @return array<string, bool>
     */
    public static function normalize(array|string|null $host): array
    {
        if (is_string($host)) {
            return match ($host) {
                'tenant', 'customer', 'site' => self::tenant(),
                default => self::platform(),
            };
        }

        if (is_array($host)) {
            return array_merge(self::platform(), array_intersect_key($host, array_flip(self::features())));
        }

        return self::platform();
    }

    /**
     * @param  array<string, bool>|string|null  $host
     */
    public static function allows(array|string|null $host, string $feature): bool
    {
        return (self::normalize($host)[$feature] ?? false) === true;
    }
}
