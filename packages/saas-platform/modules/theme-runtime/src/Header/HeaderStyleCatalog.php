<?php

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;

/**
 * ADR-091: the one registry of header visual styles and style packs.
 *
 * A style is always an additive layer on the canonical `nav_header` base:
 *  - `skin` entries map to a renderer skin (`default`, `modern`,
 *    `glass_nimbus`, `curved`).
 *  - `style_pack` entries keep the base renderer (default skin) and apply
 *    only an allow-listed slice of the purchased preset's props. They are
 *    never standalone block types and never replace the base structure.
 *  - `template` entries are complete header compositions (for example the
 *    promo + nav two-row template) and are intentionally not selectable as
 *    a base-header skin.
 *
 * The catalog is metadata only. It never writes, never renders, and never
 * queries the database.
 */
final class HeaderStyleCatalog
{
    public const KIND_SKIN = 'skin';

    public const KIND_STYLE_PACK = 'style_pack';

    public const KIND_TEMPLATE = 'template';

    public const KIND_DEPRECATED = 'deprecated';

    public const SCOPE_GENERAL = 'general';

    public const SCOPE_SOLAR = 'solar-industry';

    public const SCOPE_SAFHE = 'safhenokhost';

    /**
     * Text, link, media and identity props that a style application must
     * never overwrite. Style packs may change layout, colors and capability
     * toggles, but never the customer's authored content.
     */
    private const CONTENT_KEYS = [
        'brand_name',
        'brand_tagline',
        'home_url',
        'logo_text',
        'logo_url',
        'logo_image',
        'logo_alt',
        'logo_mobile_image',
        'logo_animation',
        'logo_animation_duration',
        'logo_badge_symbol',
        'nav_links',
        'nav_source',
        'menu_source',
        'menu_id',
        'menu_location',
        'cta_text',
        'cta_url',
        'cta_label',
        'cta2_text',
        'cta2_url',
        'social_links',
        'topbar_text',
        'topbar_end_text',
        'topbar_phone',
        'topbar_email',
        'topbar_address',
        'topbar_links',
        'search_placeholder',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $styles = null;

    /** @var array<string, list<string>> */
    private static array $patchAllowlists = [];

    /** @return array<string, array<string, mixed>> */
    public static function styles(): array
    {
        if (self::$styles !== null) {
            return self::$styles;
        }

        return self::$styles = [
            'default' => [
                'key' => 'default',
                'asset_slug' => 'header-classic-default',
                'title' => 'کلاسیک / استاندارد',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'default',
                'grant' => null,
                'preset_slug' => 'header-default',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
            ],
            'modern' => [
                'key' => 'modern',
                'asset_slug' => 'header-modern',
                'title' => 'مدرن مینیمال',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'modern',
                'grant' => null,
                'preset_slug' => 'header-modern',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
            ],
            'glass_nimbus' => [
                'key' => 'glass_nimbus',
                'asset_slug' => 'header-glass-nimbus',
                'title' => 'هدر شیشه‌ای مدرن',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'glass_nimbus',
                'grant' => 'header:header-glass-nimbus',
                'preset_slug' => 'header-glass-nimbus',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
            ],
            'curved' => [
                'key' => 'curved',
                'asset_slug' => 'header-curved',
                'title' => 'هدر منحنی',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'curved',
                'grant' => 'header:header-curved',
                'preset_slug' => 'header-curved',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['curved_'],
            ],
            'header-mega-store' => [
                'key' => 'header-mega-store',
                'asset_slug' => 'header-mega-store',
                'title' => 'هدر فروشگاهی با مگامنو',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'header:header-mega-store',
                'preset_slug' => 'header-mega-store',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['mega_'],
            ],
            'header-mobile-standard' => [
                'key' => 'header-mobile-standard',
                'asset_slug' => 'header-mobile-standard',
                'title' => 'هدر استاندارد موبایل',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'header:header-mobile-standard',
                'preset_slug' => 'header-mobile-standard',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['mobile_', 'drawer_', 'burger_'],
            ],
            'solar-header' => [
                'key' => 'solar-header',
                'asset_slug' => 'solar-header',
                'title' => 'هدر صنعتی انرژی',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'header:solar-header',
                'preset_slug' => 'solar-header',
                'scope' => self::SCOPE_SOLAR,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['mega_', 'logo_', 'action_', 'focus_', 'sticky_', 'scrolled_', 'menu_', 'topbar_', 'cta_'],
            ],
            'safhe-header' => [
                'key' => 'safhe-header',
                'asset_slug' => 'safhe-header',
                'title' => 'هدر اختصاصی صفحه نخست',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'header:safhe-header',
                'preset_slug' => 'safhe-header',
                'scope' => self::SCOPE_SAFHE,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['mega_', 'logo_', 'action_', 'focus_', 'sticky_', 'scrolled_', 'menu_', 'topbar_', 'cta_'],
                'extra_keys' => ['custom_class', 'variant'],
            ],
            'header-promo-two-tier' => [
                'key' => 'header-promo-two-tier',
                'asset_slug' => 'header-promo-two-tier',
                'title' => 'هدر دوطبقه با نوار پیشنهاد',
                'kind' => self::KIND_TEMPLATE,
                'render_skin' => 'default',
                'grant' => 'header:header-promo-two-tier',
                'preset_slug' => 'header-promo-two-tier',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => false,
                'deprecated' => false,
            ],
            'header-glass' => [
                'key' => 'header-glass',
                'asset_slug' => 'header-glass',
                'title' => 'هدر شیشه‌ای شناور (بازنشسته)',
                'kind' => self::KIND_DEPRECATED,
                'render_skin' => 'default',
                'grant' => 'header:header-glass',
                'preset_slug' => 'header-glass',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => false,
                'deprecated' => true,
                'extra_prefixes' => ['glass_'],
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function find(string $keyOrSlug): ?array
    {
        $keyOrSlug = trim($keyOrSlug);
        if ($keyOrSlug === '') {
            return null;
        }
        $styles = self::styles();
        if (isset($styles[$keyOrSlug])) {
            return $styles[$keyOrSlug];
        }
        foreach ($styles as $style) {
            if (($style['asset_slug'] ?? null) === $keyOrSlug || ($style['preset_slug'] ?? null) === $keyOrSlug) {
                return $style;
            }
        }

        return null;
    }

    public static function keyForAssetSlug(string $slug): ?string
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
        foreach (self::styles() as $key => $style) {
            if (($style['asset_slug'] ?? null) === $slug || ($style['preset_slug'] ?? null) === $slug) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Normalize a stored style key (including legacy skin aliases) without
     * requiring a site grant. The caller decides whether it may be applied.
     */
    public static function normalizeStyleKey(array $props): string
    {
        $raw = $props['header_skin'] ?? '';
        $raw = is_scalar($raw) ? trim((string) $raw) : '';
        $aliases = [
            'header_glass_nimbus' => 'glass_nimbus',
            'header_modern_v1' => 'modern',
            'header_curved' => 'curved',
            'header-curved' => 'curved',
            'header-default' => 'default',
        ];
        if (isset($aliases[$raw])) {
            return $aliases[$raw];
        }
        if ($raw !== '' && isset(self::styles()[$raw])) {
            return $raw;
        }

        $preset = $props['_preset_slug'] ?? '';
        $preset = is_scalar($preset) ? trim((string) $preset) : '';
        if ($preset !== '') {
            $key = self::keyForAssetSlug($preset);
            if ($key !== null) {
                return $key;
            }
        }

        return 'default';
    }

    public static function renderSkin(string $key): string
    {
        $style = self::styles()[$key] ?? null;
        $render = is_array($style) ? (string) ($style['render_skin'] ?? 'default') : 'default';

        return in_array($render, ['default', 'modern', 'glass_nimbus', 'curved'], true) ? $render : 'default';
    }

    public static function isSkin(string $key): bool
    {
        return (self::styles()[$key]['kind'] ?? null) === self::KIND_SKIN;
    }

    public static function isStylePack(string $key): bool
    {
        return (self::styles()[$key]['kind'] ?? null) === self::KIND_STYLE_PACK;
    }

    public static function isSelectable(string $key): bool
    {
        $style = self::styles()[$key] ?? null;

        return is_array($style)
            && ($style['selectable'] ?? false) === true
            && in_array($style['kind'] ?? null, [self::KIND_SKIN, self::KIND_STYLE_PACK], true)
            && ($style['deprecated'] ?? false) !== true;
    }

    public static function grantFor(string $key): ?string
    {
        $grant = self::styles()[$key]['grant'] ?? null;

        return is_string($grant) && $grant !== '' ? $grant : null;
    }

    public static function scope(string $key): string
    {
        $scope = self::styles()[$key]['scope'] ?? self::SCOPE_GENERAL;

        return is_string($scope) && $scope !== '' ? $scope : self::SCOPE_GENERAL;
    }

    /** @return array<string, string> key => grant */
    public static function lockedSkinGrants(): array
    {
        $out = [];
        foreach (self::styles() as $key => $style) {
            if (! self::isSelectable($key)) {
                continue;
            }
            $grant = self::grantFor($key);
            if ($grant !== null) {
                $out[$key] = $grant;
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function baseOptions(): array
    {
        $out = [];
        foreach (self::styles() as $key => $style) {
            if (self::isSelectable($key) && self::grantFor($key) === null) {
                $out[$key] = (string) ($style['title'] ?? $key);
            }
        }

        return $out;
    }

    /** @return array<string, array{label: string, required_grant: string}> */
    public static function optionGrants(): array
    {
        $out = [];
        foreach (self::styles() as $key => $style) {
            if (! self::isSelectable($key)) {
                continue;
            }
            $grant = self::grantFor($key);
            if ($grant !== null) {
                $out[$key] = [
                    'label' => (string) ($style['title'] ?? $key),
                    'required_grant' => $grant,
                ];
            }
        }

        return $out;
    }

    /**
     * The effective select map for a site. Kept for marketplace/editor
     * callers; SharedHeaderSchema uses the same catalog through
     * HeaderSkinPolicy so both selectors can never drift.
     *
     * @return array<string, string>
     */
    public static function optionMap(?SiteAssetEntitlements $site, array $props = []): array
    {
        $out = self::baseOptions();
        foreach (self::optionGrants() as $key => $meta) {
            if (self::isAllowed($key, $site, $props)) {
                $out[$key] = $meta['label'];
            }
        }

        return $out;
    }

    public static function isAllowed(string $key, ?SiteAssetEntitlements $site, array $props = []): bool
    {
        if (! self::isSelectable($key)) {
            return false;
        }
        if ($site?->platformDesigner === true) {
            return true;
        }

        $grant = self::grantFor($key);
        if ($grant === null) {
            return true;
        }
        if ($site?->hasGrant($grant) === true) {
            return true;
        }

        $assetSlug = (string) (self::styles()[$key]['asset_slug'] ?? '');
        if ($assetSlug !== '' && $site?->hasGrant('template:' . $assetSlug) === true) {
            return true;
        }

        if ($props !== []) {
            $preset = $props['_preset_slug'] ?? null;
            if (is_string($preset) && trim($preset) === $assetSlug && $site?->hasGrant('header:' . $assetSlug) === true) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public static function contentKeys(): array
    {
        return self::CONTENT_KEYS;
    }

    public static function isContentKey(string $key): bool
    {
        return in_array($key, self::CONTENT_KEYS, true)
            || str_starts_with($key, 'nav_menus_')
            || str_starts_with($key, 'mega_menu_items_');
    }

    /**
     * Exact keys a style may write. Style-specific prefixes are evaluated by
     * isPatchKeyAllowed() because the purchased preset is the authority for
     * keys that are supported by rendering but not declared in the inspector.
     */
    public static function patchAllowlist(string $key): array
    {
        if (isset(self::$patchAllowlists[$key])) {
            return self::$patchAllowlists[$key];
        }

        $schema = SharedHeaderSchema::schema();
        $out = ['header_skin', '_preset_slug'];
        foreach ($schema as $fieldKey => $field) {
            if (! is_array($field)) {
                continue;
            }
            if (in_array($field['panel'] ?? 'content', ['style', 'advanced'], true)) {
                $out[] = (string) $fieldKey;
            }
        }
        $style = self::styles()[$key] ?? [];
        foreach (($style['extra_keys'] ?? []) as $extraKey) {
            if (is_string($extraKey) && $extraKey !== '') {
                $out[] = $extraKey;
            }
        }

        $out = array_values(array_unique(array_diff($out, self::CONTENT_KEYS)));

        return self::$patchAllowlists[$key] = $out;
    }

    public static function isPatchKeyAllowed(string $key, string $styleKey): bool
    {
        if (self::isContentKey($key)) {
            return false;
        }
        if (in_array($key, self::patchAllowlist($styleKey), true)) {
            return true;
        }

        $style = self::styles()[$styleKey] ?? [];
        foreach (($style['extra_prefixes'] ?? []) as $prefix) {
            if (is_string($prefix) && $prefix !== '' && str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Only the visual slice of a preset, with content keys removed. Used by
     * the apply path; the persist path is still one server-side merge.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    public static function filterPatch(array $props, string $styleKey): array
    {
        $out = [];
        foreach ($props as $key => $value) {
            if (is_string($key) && self::isPatchKeyAllowed($key, $styleKey)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * Default visual props for a style, used to fill missing controls when a
     * customer switches skins. Content keys are deliberately excluded.
     *
     * @return array<string, mixed>
     */
    public static function defaultProps(string $key): array
    {
        $render = self::renderSkin($key);
        $defaults = SharedHeaderSchema::fullDefaultProps($render);

        return self::filterPatch($defaults, $key);
    }

    /**
     * Full defaults for creating a brand-new header of this style. This is
     * the only method that intentionally keeps generic content defaults.
     *
     * @return array<string, mixed>
     */
    public static function fullDefaultProps(string $key): array
    {
        return SharedHeaderSchema::fullDefaultProps(self::renderSkin($key));
    }
}
