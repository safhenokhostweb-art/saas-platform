<?php

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;

final class HeaderSkinPolicy
{
    public const GLASS_PRESET = 'header-glass-nimbus';

    public const GLASS_GRANT = 'header:header-glass-nimbus';

    public const CURVED_PRESET = 'header-curved';

    public const CURVED_GRANT = 'header:header-curved';

    public const SANOBAR_GRANT = 'header:header-sanobar-net';

    private const GLASS_SKINS = ['glass_nimbus', 'header_glass_nimbus'];

    private const MODERN_SKINS = ['modern', 'header_modern_v1'];

    private const CURVED_SKINS = ['curved', 'header_curved', 'header-curved'];

    /** Gated skin: stored spelling still has to resolve, but access requires the Sanobar grant. */
    private const SANOBAR_SKINS = [
        'header-sanobar-net',
        'header_sanobar_net',
        'sanobar_net',
        'sanobar-net',
        'sanobar',
    ];

    /** Free skin: the Persian storefront header, no grant. */
    private const STOREFRONT_SKINS = [
        'storefront_v1',
        'storefront-v1',
        'header-storefront-v1',
        'header_storefront_v1',
    ];

    /** Free skin: corporate business header (پارس نوین), no grant. */
    private const CORPORATE_SKINS = [
        'corporate_v1',
        'corporate-v1',
        'header-corporate-v1',
        'header_corporate_v1',
    ];

    /**
     * ADR-091: the skin -> grant map is owned by HeaderStyleCatalog. This
     * method is the one compatibility accessor for callers that used to read
     * the old private array.
     *
     * @return array<string, string>
     */
    public static function lockedSkinGrants(): array
    {
        return HeaderStyleCatalog::lockedSkinGrants();
    }

    private const BUILT_IN_PRESETS = [self::GLASS_PRESET, self::CURVED_PRESET, 'header-default'];

    private const MODERN_RETAINED_GLASS_PROPS = [
        'ink_color',
        'backdrop_blur',
    ];

    /**
     * ADR-091: the skin-exclusive props. `cta_color_start` / `cta_color_end`
     * are NOT among them: they are the CTA's gradient stops, declared by
     * SharedHeaderSchema as universal Style-tab controls (no `required_grant`),
     * so stripping them here made the «دکمه CTA» controls appear dead on any
     * header that was not the glass skin — including every header converted
     * from code. The glass skin still reads them for --color-tgn01-cta1/2.
     */
    private const GLASS_PROPS = [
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
        return $site?->platformDesigner === true || $site?->hasGrant(self::GLASS_GRANT) === true;
    }

    public static function hasCurvedGrant(?SiteAssetEntitlements $site): bool
    {
        return $site?->platformDesigner === true || $site?->hasGrant(self::CURVED_GRANT) === true;
    }

    public static function isSanobarAllowed(?SiteAssetEntitlements $site): bool
    {
        return $site?->platformDesigner === true || $site?->hasGrant(self::SANOBAR_GRANT) === true;
    }

    /**
     * A site can hold a grant for a header preset (header:<preset-slug>) whose
     * skin is glass or curved. That preset grant is transitive: it unlocks the
     * skin for the preset's own blocks without a second skin-wide grant.
     */
    public static function hasPresetGrant(array $props, ?SiteAssetEntitlements $site): bool
    {
        $slug = $props['_preset_slug'] ?? null;
        if (! is_string($slug)) {
            return false;
        }
        $slug = trim($slug);
        // Built-in skins are unlocked by their own skin-wide grant only; a
        // preset grant must never let one built-in skin cross-unlock another.
        if ($slug === '' || in_array($slug, self::BUILT_IN_PRESETS, true)) {
            return false;
        }

        return $site?->hasGrant('header:'.$slug) === true
            || $site?->hasGrant('template:'.$slug) === true;
    }

    public static function isGlassNimbus(array $props, ?SiteAssetEntitlements $site): bool
    {
        $rawSkin = $props['header_skin'] ?? 'default';
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';

        $isBuiltInGlass = ($props['_preset_slug'] ?? null) === self::GLASS_PRESET
            && self::hasGlassGrant($site);

        return in_array($skin, self::GLASS_SKINS, true)
            && ($isBuiltInGlass || self::hasPresetGrant($props, $site));
    }

    public static function isCurved(array $props, ?SiteAssetEntitlements $site): bool
    {
        $rawSkin = $props['header_skin'] ?? (($props['_preset_slug'] ?? null) === self::CURVED_PRESET ? 'curved' : 'default');
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';

        return in_array($skin, self::CURVED_SKINS, true)
            && (self::hasCurvedGrant($site) || self::hasPresetGrant($props, $site));
    }

    public static function effectiveSkin(array $props, ?SiteAssetEntitlements $site): string
    {
        $rawSkin = $props['header_skin'] ?? (($props['_preset_slug'] ?? null) === self::CURVED_PRESET ? 'curved' : 'default');
        $skin = is_scalar($rawSkin) ? trim((string) $rawSkin) : 'default';
        // Sanobar Net is gated behind `header:header-sanobar-net`. Recognize
        // every spelling so a saved header keeps its identity, but only
        // resolve to the Sanobar renderer when the site is entitled.
        if (in_array($skin, self::SANOBAR_SKINS, true)) {
            return self::isSanobarAllowed($site) ? 'header-sanobar-net' : 'default';
        }
        if (in_array($skin, self::STOREFRONT_SKINS, true)) {
            return 'storefront_v1';
        }
        if (in_array($skin, self::CORPORATE_SKINS, true)) {
            return 'corporate_v1';
        }
        // Preset-authored Sanobar blocks carry `header_skin=default` plus
        // `_preset_slug=header-sanobar-net`. The slug is an explicit Sanobar
        // signal; resolving it here requires the Sanobar grant.
        foreach (['_preset_slug', 'preset_slug'] as $slugKey) {
            $slug = $props[$slugKey] ?? '';
            if (is_scalar($slug) && in_array(strtolower(trim((string) $slug)), self::SANOBAR_SKINS, true)) {
                return self::isSanobarAllowed($site) ? 'header-sanobar-net' : 'default';
            }
            if (is_scalar($slug) && in_array(strtolower(trim((string) $slug)), self::STOREFRONT_SKINS, true)) {
                return 'storefront_v1';
            }
            if (is_scalar($slug) && in_array(strtolower(trim((string) $slug)), self::CORPORATE_SKINS, true)) {
                return 'corporate_v1';
            }
        }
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
        $effectiveSkin = self::effectiveSkin($props, $site);
        $isModern = $effectiveSkin === 'modern';
        // Sanobar Net drives its own --sn-blur from `sanobar_blur` and keeps
        // `backdrop_blur` as the authored fallback, so the glass-only strip
        // must not remove it.
        $retainsBlur = $isModern || $effectiveSkin === 'header-sanobar-net';

        if ($effectiveSkin !== 'glass_nimbus') {
            foreach (self::GLASS_PROPS as $key) {
                if ($retainsBlur && in_array($key, self::MODERN_RETAINED_GLASS_PROPS, true)) {
                    continue;
                }
                unset($props[$key]);
            }
        }
        if ($effectiveSkin !== 'curved') {
            foreach (self::CURVED_PROPS as $key) {
                unset($props[$key]);
            }
        }
        // Skin-scoped isolation, mirroring glass/curved above: the Sanobar
        // controls only exist on the Sanobar skin, so a base/glass/curved
        // header (or an unentitled site downgraded to default) must never
        // inherit stray authored values or keep a Sanobar preset slug that
        // could re-trigger the Sanobar renderer.
        if ($effectiveSkin !== 'header-sanobar-net') {
            unset(
                $props['sanobar_blur'],
                $props['sanobar_brand_font'],
                $props['sanobar_body_font'],
                $props['sanobar_transition_duration'],
                $props['sanobar_transition_easing']
            );
            foreach (['_preset_slug', 'preset_slug'] as $slugKey) {
                $slugVal = $props[$slugKey] ?? '';
                if (is_scalar($slugVal) && in_array(strtolower(trim((string) $slugVal)), self::SANOBAR_SKINS, true)) {
                    unset($props[$slugKey]);
                }
            }
        }

        // Style packs are base-rendered, but their selected key must survive
        // so the inspector keeps showing the purchased pack and a later edit
        // does not silently fall back to "default". A style pack is only
        // preserved when the site is entitled to it.
        $styleKey = HeaderStyleCatalog::normalizeStyleKey($props);
        if (HeaderStyleCatalog::isStylePack($styleKey)
            && HeaderStyleCatalog::isAllowed($styleKey, $site, $props)
        ) {
            $props['header_skin'] = $styleKey;
        } else {
            $props['header_skin'] = $effectiveSkin;
        }

        // Canonical Sanobar identity: any spelling (skin alias or preset
        // slug) settles on the one skin+slug pair, so the editor, the
        // SaaS preview and the customer render all agree on which header
        // this is. The grant was already consulted in effectiveSkin(); an
        // unentitled site has header_skin=default here, so this block does
        // not fire for it.
        if ($props['header_skin'] === 'header-sanobar-net') {
            $props['_preset_slug'] = 'header-sanobar-net';
            unset($props['preset_slug']);
        }
        // Canonical Storefront V1 identity: every spelling settles on the one
        // skin+slug pair so editor, preview and customer render agree.
        if ($props['header_skin'] === 'storefront_v1') {
            $props['_preset_slug'] = 'header-storefront-v1';
            unset($props['preset_slug']);
        }
        // Canonical Corporate V1 identity.
        if ($props['header_skin'] === 'corporate_v1') {
            $props['_preset_slug'] = 'header-corporate-v1';
            unset($props['preset_slug']);
        }
        // Canonical Salimi identity: legacy header keys remain readable and
        // renderable, but normalized blocks use the canonical preset slug.
        if ($props['header_skin'] === 'header-salimi-mega') {
            $props['_preset_slug'] = 'header-salimi-mega';
            unset($props['preset_slug']);
        }

        return $props;
    }

    /**
     * Dynamically filter `header_skin` select options according to active site
     * entitlements. Locked skins (`curved`, `glass_nimbus`, etc.) are omitted
     * completely unless explicitly granted to the site (or transitively via
     * an owned preset when $props carries `_preset_slug`).
     *
     * @param  array<string, string>  $options
     * @param  array<string, array<string, mixed>>  $optionGrants
     * @return array<string, string>
     */
    public static function filterHeaderSkinOptions(
        array $options,
        array $optionGrants = [],
        ?SiteAssetEntitlements $site = null,
        array $props = [],
    ): array {
        $filtered = [];

        foreach ($options as $optKey => $label) {
            $skinKey = (string) $optKey;
            $requiredGrant = HeaderStyleCatalog::grantFor($skinKey);
            if ($requiredGrant !== null && ! self::isSkinKeyAllowed($skinKey, $requiredGrant, $site, $props)) {
                continue;
            }
            $filtered[$optKey] = $label;
        }

        foreach ($optionGrants as $optKey => $optMeta) {
            if (! is_array($optMeta)) {
                continue;
            }
            $grant = $optMeta['required_grant'] ?? null;
            if (! is_string($grant) || $grant === '') {
                continue;
            }
            if (self::isSkinKeyAllowed((string) $optKey, $grant, $site, $props)) {
                $filtered[$optKey] = $optMeta['label'] ?? $optKey;
            }
        }

        return $filtered;
    }

    private static function isSkinKeyAllowed(
        string $skinKey,
        string $requiredGrant,
        ?SiteAssetEntitlements $site,
        array $props = [],
    ): bool {
        // ADR-091: one catalog decision covers direct header grants,
        // template:<slug> sibling grants after the entitlement projection,
        // platform-designer access and the legacy preset-grant path.
        if (HeaderStyleCatalog::isAllowed($skinKey, $site, $props)) {
            return true;
        }

        return $site?->hasGrant($requiredGrant) === true;
    }
}
