<?php

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureStyleAsset;
use SaaSPlatform\ThemeRuntime\Canvas\RegionStylePolicy;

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

    /** Canonical version of the Base Header (`nav_header`) contract. */
    public const BASE_VERSION = '1.0.0';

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
        'logo_tagline',
        'logo_text_accent',
        'home_url',
        'logo_text',
        'logo_url',
        'logo_image',
        'logo_alt',
        'mobile_logo',
        'logo_mobile_image',
        'logo_badge_symbol',
        'nav_links',
        'nav_source',
        'menu_source',
        'menu_items',
        'menu_id',
        'menu_location',
        'selected_menu_id',
        'selected_page_ids',
        'phone',
        'cta_text',
        'cta_url',
        'cta_label',
        'cta_icon',
        'cta2_text',
        'cta2_url',
        'cta2_icon',
        'drawer_tagline',
        'drawer_cta_text',
        'drawer_cta_url',
        'drawer_cta2_text',
        'drawer_cta2_url',
        'social_links',
        'topbar_text',
        'topbar_badge',
        'topbar_end_text',
        'topbar_end_url',
        'topbar_url',
        'topbar_phone',
        'topbar_email',
        'topbar_address',
        'topbar_links',
        'search_placeholder',
        'corporate_topbar_login_label',
        'corporate_topbar_login_url',
        'corporate_lang_active',
        'corporate_lang_active_url',
        'corporate_lang_alt',
        'corporate_lang_alt_url',
        'corporate_search_title',
        'corporate_search_suggestions',
        'corporate_drawer_support_title',
        'corporate_drawer_support_phone',
        'corporate_drawer_support_text',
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
            // Sanobar Net is a complete header skin (not a style pack):
            // it has its own renderer/markup and its own visual defaults.
            // It is gated behind the `header:header-sanobar-net` grant; only
            // entitled sites can select or render it.
            'header-sanobar-net' => [
                'key' => 'header-sanobar-net',
                'asset_slug' => 'header-sanobar-net',
                'title' => 'هدر صنوبر نت',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'sanobar_net',
                'grant' => 'header:header-sanobar-net',
                'preset_slug' => 'header-sanobar-net',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                // Applying this skin means adopting the complete Sanobar
                // look (palette + feature toggles), exactly like the Live
                // Studio apply. Content keys stay protected either way.
                'apply_mode' => 'overwrite',
                'extra_prefixes' => ['mega_', 'logo_', 'topbar_', 'cta_', 'sn_'],
                // Feature/capability toggles live on the Content tab (no
                // `panel`), so they need to be named explicitly for a style
                // application to switch them on with the skin.
                'extra_keys' => [
                    'use_mega_shell',
                    'topbar_enable',
                    'topbar_hide_mobile',
                    'topbar_align',
                    'topbar_items_gap',
                    'topbar_padding_start',
                    'topbar_padding_end',
                    'topbar_msgs_offset',
                    'topbar_social_offset',
                    'topbar_height',
                    'topbar_gradient_start',
                    'topbar_gradient_end',
                    'topbar_accent_color',
                    'show_search',
                    'show_cart',
                    'cart_active_effect',
                    'show_wishlist',
                    'wishlist_url',
                    'wishlist_bg_color',
                    'show_account',
                    'show_login_btn',
                    'show_register_btn',
                    'show_dark_toggle',
                    'show_social_topbar',
                    'show_social_main',
                    'social_icon_size',
                    'social_style',
                    'logo_height',
                    'logo_height_tablet',
                    'logo_height_mobile',
                    'logo_animation',
                    'logo_animation_duration',
                    'header_icons_animation',
                    'transition_duration',
                    'transition_easing',
                    'search_mode',
                    'search_scope',
                    'sticky',
                    'sticky_offset',
                    'drawer_style',
                    'drawer_side',
                    'drawer_bg',
                    'drawer_text',
                    'drawer_width',
                    'drawer_show_logo',
                    'drawer_show_search',
                    'drawer_show_social',
                    'drawer_show_ctas',
                    'burger_breakpoint',
                    'burger_color',
                    'burger_size',
                    'action_icon_bg',
                    'action_icon_border',
                    'action_icon_color',
                    'action_icon_radius',
                    'phone_color',
                    'phone_hover_color',
                    'phone_glow_color',
                    'phone_glow_enabled',
                    'phone_transition_duration',
                    'phone_transition_easing',
                    'pointer',
                    'menu_gap',
                    'menu_radius',
                    'menu_item_radius',
                    'menu_bg_hover',
                    'menu_typography',
                    'content_max_width',
                    'min_height',
                    'header_radius',
                    'logo_tagline_color',
                    'sanobar_blur',
                    'sanobar_brand_font',
                    'sanobar_body_font',
                    'sanobar_transition_duration',
                    'sanobar_transition_easing',
                ],
            ],
            // Storefront V1 is a complete, free Persian e-commerce header skin:
            // it keeps the canonical `nav_header` base and adds its own markup
            // and visual defaults. Grant stays `null` on purpose (free skin).
            'storefront_v1' => [
                'key' => 'storefront_v1',
                'asset_slug' => 'header-storefront-v1',
                'title' => 'هدر فروشگاهی شماره 1',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'storefront_v1',
                'grant' => null,
                'preset_slug' => 'header-storefront-v1',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'apply_mode' => 'overwrite',
                'extra_prefixes' => ['mega_', 'logo_', 'topbar_', 'cta_', 'storefront_', 'search_', 'sfv1_'],
                'extra_keys' => [
                    'topbar_enable',
                    'show_search',
                    'show_cart',
                    'show_wishlist',
                    'show_account',
                    'show_login_btn',
                    'show_dark_toggle',
                    'header_rows',
                    'header_rows_tablet',
                    'header_rows_mobile',
                    'header_order_tablet',
                    'header_order_mobile',
                    'pointer',
                    'menu_align',
                    'search_mode',
                    'sticky',
                    'sticky_offset',
                    'drawer_show_logo',
                    'burger_breakpoint',
                ],
            ],
            // Corporate V1 is a complete, free business header skin with topbar,
            // sticky main row and a rich mega menu. It stays on the canonical
            // nav_header base (layout resolver/rows/style controls remain active).
            'corporate_v1' => [
                'key' => 'corporate_v1',
                'asset_slug' => 'header-corporate-v1',
                'title' => 'هدر شرکتی شماره ۱ — پارس نوین',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'corporate_v1',
                'grant' => null,
                'preset_slug' => 'header-corporate-v1',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'apply_mode' => 'overwrite',
                'extra_prefixes' => ['mega_', 'logo_', 'topbar_', 'cta_', 'corporate_', 'search_'],
                'extra_keys' => [
                    'topbar_enable',
                    'show_search',
                    'show_cart',
                    'show_wishlist',
                    'show_account',
                    'show_login_btn',
                    'show_dark_toggle',
                    'header_rows',
                    'header_rows_tablet',
                    'header_rows_mobile',
                    'header_order_tablet',
                    'header_order_mobile',
                    'pointer',
                    'menu_align',
                    'search_mode',
                    'sticky',
                    'sticky_offset',
                    'drawer_style',
                    'drawer_side',
                    'drawer_show_logo',
                    'drawer_show_search',
                    'drawer_show_social',
                    'drawer_show_ctas',
                    'burger_breakpoint',
                    'burger_color',
                    'burger_size',
                    'menu_gap',
                    'menu_radius',
                    'menu_item_radius',
                    'content_max_width',
                    'min_height',
                    'header_radius',
                    'transition_duration',
                    'transition_easing',
                ],
            ],            'modern' => [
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
            'header-salimi-mega' => [
                'key' => 'header-salimi-mega',
                'asset_slug' => 'header-salimi-mega',
                'title' => 'هدر سلیمی مگامنیو',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'default',
                'grant' => 'header:header-salimi-mega',
                'legacy_grants' => ['header:salimi_mega', 'header:header_salimi_mega'],
                'preset_slug' => 'header-salimi-mega',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'apply_mode' => 'overwrite',
                'extra_prefixes' => ['mega_', 'logo_', 'topbar_', 'cta_'],
                'extra_keys' => [
                    'use_mega_shell',
                    'topbar_enable',
                    'topbar_hide_mobile',
                    'topbar_align',
                    'topbar_items_gap',
                    'topbar_padding_start',
                    'topbar_padding_end',
                    'topbar_msgs_offset',
                    'topbar_social_offset',
                    'topbar_height',
                    'topbar_gradient_start',
                    'topbar_gradient_end',
                    'topbar_accent_color',
                    'show_search',
                    'show_cart',
                    'cart_active_effect',
                    'show_wishlist',
                    'wishlist_url',
                    'wishlist_bg_color',
                    'show_account',
                    'show_login_btn',
                    'show_register_btn',
                    'show_dark_toggle',
                    'show_social_topbar',
                    'show_social_main',
                    'social_icon_size',
                    'social_style',
                    'logo_height',
                    'logo_height_tablet',
                    'logo_height_mobile',
                    'logo_animation',
                    'logo_animation_duration',
                    'header_icons_animation',
                    'transition_duration',
                    'transition_easing',
                    'search_mode',
                    'search_scope',
                    'sticky',
                    'sticky_offset',
                    'drawer_style',
                    'drawer_side',
                    'drawer_bg',
                    'drawer_text',
                    'drawer_width',
                    'drawer_show_logo',
                    'drawer_show_search',
                    'drawer_show_social',
                    'drawer_show_ctas',
                    'burger_breakpoint',
                    'burger_color',
                    'burger_size',
                    'action_icon_bg',
                    'action_icon_border',
                    'action_icon_color',
                    'action_icon_radius',
                    'phone_color',
                    'phone_hover_color',
                    'phone_glow_color',
                    'phone_glow_enabled',
                    'phone_transition_duration',
                    'phone_transition_easing',
                    'pointer',
                    'menu_gap',
                    'menu_radius',
                    'menu_item_radius',
                    'menu_bg_hover',
                    'menu_typography',
                    'content_max_width',
                    'min_height',
                    'header_radius',
                    'logo_tagline_color',
                ],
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
        // ADR-091 follow-up: only authored menu *content* is protected. The
        // former blanket `menu_` prefix treated every visual menu property
        // (`menu_color`, `menu_bg_hover`, `menu_item_radius`, …) as content,
        // so a style application could never re-theme a menu. Those keys are
        // Style/Advanced schema fields and must stay patchable; `nav_links`,
        // `menu_items`, `menu_source` and friends are listed explicitly above.
        return in_array($key, self::CONTENT_KEYS, true);
    }

    /**
     * Normalize a stored style key (including legacy skin aliases) without
     * requiring a site grant. The caller decides whether it may be applied.
     */
    public static function isPatchKeyAllowed(string $key, string $styleKey): bool
    {
        if (in_array($key, ['header_rows', 'header_order'], true)) {
            return true;
        }
        if ($styleKey === 'header-salimi-mega') {
            if (str_starts_with($key, 'sn_')) {
                return false;
            }
            if (in_array($key, [
                'sanobar_blur',
                'sanobar_brand_font',
                'sanobar_body_font',
                'sanobar_transition_duration',
                'sanobar_transition_easing',
            ], true)) {
                return false;
            }
        }

        return parent::isPatchKeyAllowed($key, $styleKey);
    }

    public static function regionKey(): string
    {
        return 'header';
    }

    /** @return list<string> */
    public static function regionBlockTypes(): array
    {
        return ['nav_header'];
    }

    /** @return list<string> */
    public static function contentKeys(): array
    {
        return self::CONTENT_KEYS;
    }

    public static function stylePolicy(string $key = 'default'): RegionStylePolicy
    {
        $key = isset(self::styles()[$key]) ? $key : 'default';
        $style = self::styles()[$key] ?? [];
        $renderSkin = (string) ($style['render_skin'] ?? 'default');

        return new RegionStylePolicy(
            static::regionKey(),
            static::regionBlockTypes(),
            static::contentKeys(),
            static::class,
            $key,
            static::applyMode($key),
            $renderSkin,
            static::defaultProps($key),
        );
    }

    public static function regionStylePolicy(string $key = 'default'): RegionStylePolicy
    {
        return static::stylePolicy($key);
    }

    public static function normalizeStyleKey(array $props): string
    {
        $raw = $props['header_skin'] ?? '';
        $raw = is_scalar($raw) ? strtolower(trim((string) $raw)) : '';
        $aliases = [
            'header_glass_nimbus' => 'glass_nimbus',
            'header_modern_v1' => 'modern',
            'header_curved' => 'curved',
            'header-curved' => 'curved',
            'header-default' => 'default',
            // Sanobar Net was authored under several spellings (CSS token
            // name, preset slug and renderer skin name). They all resolve to
            // the single catalog entry so a saved header can never fall back
            // to `default` just because the spelling differed.
            'sanobar' => 'header-sanobar-net',
            'sanobar_net' => 'header-sanobar-net',
            'sanobar-net' => 'header-sanobar-net',
            'header_sanobar_net' => 'header-sanobar-net',
            // Storefront V1 was authored under several spellings (renderer
            // skin name, preset slug and asset slug). They all resolve to the
            // single catalog entry.
            'storefront-v1' => 'storefront_v1',
            'header-storefront-v1' => 'storefront_v1',
            'header_storefront_v1' => 'storefront_v1',
            // Corporate V1 (پارس نوین) spellings.
            'corporate-v1' => 'corporate_v1',
            'header-corporate-v1' => 'corporate_v1',
            'header_corporate_v1' => 'corporate_v1',
            // Salimi Mega was authored under several spellings. They all
            // resolve to the single catalog entry.
            'salimi_mega' => 'header-salimi-mega',
            'salimi-mega' => 'header-salimi-mega',
            'header_salimi_mega' => 'header-salimi-mega',
        ];
        $resolved = $aliases[$raw] ?? $raw;
        // A specific skin always wins. `default` (or empty) is not specific:
        // preset-authored blocks historically carry `header_skin=default`
        // plus `_preset_slug=<their slug>`, so the slug must get its say
        // before we settle on the base skin. Grant enforcement does NOT
        // live here — HeaderSkinPolicy still downgrades a gated skin whose
        // grant is missing; this method only names the intended style.
        if ($resolved !== '' && $resolved !== 'default' && isset(self::styles()[$resolved])) {
            return $resolved;
        }

        foreach (['_preset_slug', 'preset_slug'] as $slugKey) {
            $preset = $props[$slugKey] ?? '';
            $preset = is_scalar($preset) ? trim((string) $preset) : '';
            if ($preset === '') {
                continue;
            }
            if (isset($aliases[strtolower($preset)])) {
                return $aliases[strtolower($preset)];
            }
            $key = self::keyForAssetSlug($preset);
            if ($key !== null) {
                return $key;
            }
        }

        return isset(self::styles()[$resolved]) ? $resolved : 'default';
    }

    /**
     * How a style application should treat the style's own defaults:
     * `overwrite` adopts the complete look, `fill` only fills gaps.
     * Style packs overwrite their slice; skins default to `fill` unless a
     * catalog entry explicitly opts into `overwrite`. Gated skins keep the
     * historical `fill` semantics.
     */
    public static function applyMode(string $key): string
    {
        $mode = self::styles()[$key]['apply_mode'] ?? null;
        if ($mode === 'overwrite' || $mode === 'fill') {
            return $mode;
        }

        return self::isStylePack($key) ? 'overwrite' : 'fill';
    }

    /**
     * ADR-091: one entitlement decision for a catalog style. A gated style is
     * allowed only when the site actually holds its grant (directly, via a
     * legacy spelling, via an entitlement key, or transitively through the
     * preset slug carried on the block props). Deprecated entries are never
     * selectable. The platform design surface sees everything.
     */
    public static function isAllowed(string $key, ?SiteAssetEntitlements $entitlements, array $props = []): bool
    {
        $style = self::styles()[$key] ?? null;
        if ($style === null || ($style['deprecated'] ?? false) === true) {
            return false;
        }
        if ($entitlements !== null && $entitlements->platformDesigner) {
            return true;
        }
        if (parent::isAllowed($key, $entitlements)) {
            return true;
        }
        if ($entitlements === null) {
            return false;
        }

        $scope = (string) ($style['scope'] ?? self::SCOPE_GENERAL);
        $scopeOk = $scope === self::SCOPE_GENERAL || $entitlements->hasGrant('template:' . $scope);
        if (! $scopeOk) {
            return false;
        }

        $grant = $style['grant'] ?? null;
        if (is_string($grant) && $grant !== '') {
            if ($entitlements->hasGrant($grant) || $entitlements->holdsAny([$grant])) {
                return true;
            }
            foreach (self::legacyGrantsFor($key) as $legacyGrant) {
                if ($entitlements->hasGrant($legacyGrant) || $entitlements->holdsAny([$legacyGrant])) {
                    return true;
                }
            }
        }

        $props = is_array($props) ? $props : [];
        $preset = trim((string) ($props['_preset_slug'] ?? $props['preset_slug'] ?? ''));
        if ($preset !== '') {
            $slugs = array_filter([
                (string) ($style['asset_slug'] ?? ''),
                (string) ($style['preset_slug'] ?? ''),
                $key,
            ]);
            if (in_array($preset, $slugs, true)
                && ($entitlements->hasGrant('header:' . $preset) || $entitlements->hasGrant('template:' . $preset))
            ) {
                return true;
            }
        }

        return false;
    }

    public static function isAllowedForEntitlements(string $key, ?SiteAssetEntitlements $entitlements = null): bool
    {
        $resolvedKey = self::keyForAssetSlug($key) ?? $key;
        if (! isset(self::styles()[$resolvedKey])) {
            // Unknown/custom preset slugs carry no catalog gating metadata.
            return true;
        }

        return self::isAllowed($resolvedKey, $entitlements);
    }

    /**
     * Catalog metadata filtered to styles the given site may see/apply.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalogFor(?SiteAssetEntitlements $entitlements = null): array
    {
        $out = [];
        foreach (self::all() as $key => $style) {
            if (! self::isSelectable((string) $key)) {
                continue;
            }
            if (self::isAllowed((string) $key, $entitlements)) {
                $out[$key] = $style;
            }
        }

        return $out;
    }

    /**
     * Per-target defaults of every catalog style, for editors that embed
     * them as JSON (Live Studio). Kept here — not in Blade — so no Blade
     * directive ever wraps a closure/array literal again.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function styleDefaultsByTarget(?SiteAssetEntitlements $entitlements = null): array
    {
        $out = [];
        foreach ([self::TARGET_TOP_HEADER, self::TARGET_MOBILE_BOTTOM_BAR] as $target) {
            $out[$target] = [];
            foreach (array_keys(self::styles()) as $key) {
                $styleKey = (string) $key;
                if (! self::isSelectable($styleKey) || ! self::isAllowed($styleKey, $entitlements)) {
                    continue;
                }
                $out[$target][$styleKey] = self::defaultPropsForTarget($styleKey, $target);
            }
        }

        return $out;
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
     * ADR-091: the skin -> grant map that HeaderSkinPolicy used to own.
     *
     * Only `KIND_SKIN` entries carry a renderer-level grant; style packs and
     * templates are governed by their own preset grants. An entry with a
     * null/empty grant is a free skin and is never listed here.
     *
     * @return array<string, string>
     */
    public static function lockedSkinGrants(): array
    {
        $out = [];
        foreach (self::styles() as $key => $style) {
            if (($style['kind'] ?? '') !== self::KIND_SKIN) {
                continue;
            }
            $grant = $style['grant'] ?? null;
            if (is_string($grant) && $grant !== '') {
                $out[$key] = $grant;
            }
        }

        return $out;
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

    /**
     * Phase 1 (Header Base + Style Architecture): retrieve the validated
     * HeaderStyleManifest for a catalog key, slug, or alias.
     */
    public static function manifest(string $keyOrSlug): ?HeaderStyleManifest
    {
        return HeaderStyleRegistry::get($keyOrSlug);
    }

    /**
     * Phase 1: resolve a header configuration deterministically using
     * Base Defaults -> Style Defaults -> Customer Overrides -> HeaderViewModel.
     *
     * @param  array<string, mixed>  $customerProps
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function resolveConfiguration(string $keyOrSlug, array $customerProps = [], array $context = []): array
    {
        return HeaderConfigurationResolver::resolve($keyOrSlug, $customerProps, $context);
    }

    /**
     * Phase 1: expose the canonical Base Header version for compatibility checks.
     */
    public static function baseVersion(): string
    {
        return self::BASE_VERSION;
    }
}