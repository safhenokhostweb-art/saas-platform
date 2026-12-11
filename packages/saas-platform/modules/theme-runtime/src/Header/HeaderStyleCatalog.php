<?php

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureStyleAsset;

/**
 * ADR-091: the one registry of header visual styles and style packs.
 *
 * A style is always an additive layer on the canonical `nav_header` base:
 *  - `skin` entries map to a renderer skin (`default`, `glass_nimbus`, `curved`).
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
final class HeaderStyleCatalog extends BaseStructureStyleAsset
{
    protected static string $baseBlockType = 'nav_header';
    protected static string $assetKind = 'header';
    protected static string $presetModel = 'App\\Models\\CanvasHeaderPreset';

    public const TARGET_BOTH = 'both';
    public const TARGET_TOP_HEADER = 'top_header';
    public const TARGET_MOBILE_BOTTOM_BAR = 'mobile_bottom_bar';

    /** @var list<string> */
    public const TARGETS = [
        self::TARGET_BOTH,
        self::TARGET_TOP_HEADER,
        self::TARGET_MOBILE_BOTTOM_BAR,
    ];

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
        'mobile_bottom_bar_items',
    ];

    /** @var array<string, array<string, mixed>>|null */
    protected static ?array $styles = null;

    /** @var array<string, list<string>> */
    protected static array $patchAllowlists = [];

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
                'title' => 'هدر پایه حرفه‌ای',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'default',
                'grant' => null,
                'preset_slug' => 'header-default',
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
            'modern' => [
                'key' => 'modern',
                'asset_slug' => 'header-modern',
                'title' => 'مدرن مینیمال',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'header:header-modern',
                'preset_slug' => 'header-modern',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['modern_'],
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
                        'header-sanobar-net' => [
                'key' => 'header-sanobar-net',
                'asset_slug' => 'header-sanobar-net',
                'title' => 'هدر صنوبر نت',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'header:header-sanobar-net',
                'preset_slug' => 'header-sanobar-net',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['mega_', 'logo_', 'topbar_', 'cta_', 'sn_'],
                'extra_keys' => ['use_mega_shell', 'topbar_badge', 'topbar_end_url'],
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

    /**
     * Get schema defaults for a render skin.
     *
     * @return array<string, mixed>
     */
    protected static function schemaDefaults(string $renderSkin): array
    {
        return SharedHeaderSchema::fullDefaultProps($renderSkin);
    }

    /**
     * Check if a prop key is a content key (excluded from style patches).
     */
    protected static function isContentKey(string $key): bool
    {
        if (in_array($key, self::CONTENT_KEYS, true)) {
            return true;
        }
        if (str_starts_with($key, 'menu_') && !str_starts_with($key, 'mobile_') && !str_starts_with($key, 'drawer_') && !str_starts_with($key, 'burger_')) {
            return true;
        }

        return false;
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
            'sanobar-net' => 'header-sanobar-net',
            'header_sanobar_net' => 'header-sanobar-net',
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

    /**
     * Get the schema for header.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function getSchema(): array
    {
        return SharedHeaderSchema::schema();
    }

    /**
     * Get option grants for selectable styles.
     *
     * @return array<string, array{label: string, required_grant: string}>
     */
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

    public static function normalizeTarget(?string $target): string
    {
        $target = is_string($target) ? trim($target) : '';

        return in_array($target, self::TARGETS, true) ? $target : self::TARGET_BOTH;
    }

    public static function isMobileBottomBarKey(string $key): bool
    {
        return str_starts_with($key, 'mobile_bottom_bar_') && $key !== 'mobile_bottom_bar_items';
    }

    public static function keyMatchesTarget(string $key, string $target): bool
    {
        $target = self::normalizeTarget($target);
        if ($target === self::TARGET_BOTH) {
            return true;
        }
        if ($target === self::TARGET_MOBILE_BOTTOM_BAR) {
            return self::isMobileBottomBarKey($key);
        }

        return ! self::isMobileBottomBarKey($key);
    }

    /**
     * Filter a style patch for a specific target (`both`, `top_header`, `mobile_bottom_bar`).
     *
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public static function filterPatchForTarget(array $patch, string $styleKey, string $target = self::TARGET_BOTH): array
    {
        $filtered = self::filterPatch($patch, $styleKey);
        $target = self::normalizeTarget($target);
        if ($target === self::TARGET_BOTH) {
            return $filtered;
        }

        return array_filter(
            $filtered,
            static fn (mixed $value, string|int $key): bool => self::keyMatchesTarget((string) $key, $target),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Get visual defaults for a style scoped to a specific target.
     *
     * @return array<string, mixed>
     */
    public static function defaultPropsForTarget(string $styleKey, string $target = self::TARGET_BOTH): array
    {
        $defaults = self::defaultProps($styleKey);
        $target = self::normalizeTarget($target);
        if ($target === self::TARGET_BOTH) {
            return $defaults;
        }

        return array_filter(
            $defaults,
            static fn (mixed $value, string|int $key): bool => self::keyMatchesTarget((string) $key, $target),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Canonical Base Style visual/advanced props for a target (`base:header` / `base:mobile-bottom-bar`).
     *
     * @return array<string, mixed>
     */
    public static function baseStylePropsForTarget(string $target = self::TARGET_BOTH): array
    {
        $target = self::normalizeTarget($target);
        $mbbBase = SharedHeaderSchema::mobileBottomBarBaseDefaults();
        if ($target === self::TARGET_MOBILE_BOTTOM_BAR) {
            return $mbbBase;
        }

        $topBase = self::filterPatchForTarget(
            SharedHeaderSchema::topHeaderBaseDefaults('default'),
            'default',
            self::TARGET_TOP_HEADER
        );
        $topBase['header_skin'] = 'default';
        $topBase['custom_css'] = '';

        if ($target === self::TARGET_TOP_HEADER) {
            return $topBase;
        }

        return array_replace($topBase, $mbbBase);
    }
}