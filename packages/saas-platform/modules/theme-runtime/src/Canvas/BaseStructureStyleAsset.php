<?php

namespace SaaSPlatform\ThemeRuntime\Canvas;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;

/**
 * ADR-092: Shared pattern for Base Structure + Style Asset across
 * header, footer, section, icon_list, button_list.
 *
 * Each asset type defines:
 * - A base block type (e.g., 'nav_header', 'nav_footer', 'section_base')
 * - Skins that change the renderer (e.g., 'default', 'glass_nimbus', 'curved')
 * - Style packs that are visual layers on the base renderer
 * - Templates that are complete compositions
 * - Grants that control access per site
 */
abstract class BaseStructureStyleAsset
{
    protected static string $baseBlockType = '';

    protected static string $assetKind = '';

    protected static string $presetModel = '';

    /**
     * Get the base block type for this asset (e.g., 'nav_header').
     */
    public static function baseBlockType(): string
    {
        return static::$baseBlockType;
    }

    /**
     * Get the asset kind (e.g., 'header', 'footer', 'section').
     */
    public static function assetKind(): string
    {
        return static::$assetKind;
    }

    /**
     * Get the preset model class (e.g., CanvasHeaderPreset::class).
     */
    public static function presetModel(): string
    {
        return static::$presetModel;
    }

    /**
     * Get all defined styles for this asset type.
     *
     * @return array<string, array<string, mixed>>
     */
    abstract public static function styles(): array;

    /**
     * Get all styles enriched with canonical `unique_id`, `is_base_structure`, and `display_title`.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $out = [];
        foreach (static::styles() as $key => $style) {
            $slug = (string) ($style['asset_slug'] ?? $style['preset_slug'] ?? $key);
            $isBase = $key === 'default' || BaseStructureRegistry::isBasePresetSlug(static::$assetKind, $slug);
            $uniqueId = $isBase
                ? (BaseStructureRegistry::baseIdForFamily(static::$assetKind) ?? (static::$assetKind . ':' . $slug))
                : (static::$assetKind . ':' . $slug);
            $title = (string) ($style['title'] ?? $key);

            $style['unique_id'] = $uniqueId;
            $style['is_base_structure'] = $isBase;
            $style['display_title'] = BaseStructureRegistry::formatDisplayName($title, $uniqueId, $isBase);
            $out[$key] = $style;
        }

        return $out;
    }

    public static function uniqueIdFor(string $key): string
    {
        $all = static::all();
        if (isset($all[$key]['unique_id'])) {
            return (string) $all[$key]['unique_id'];
        }

        return static::$assetKind . ':' . $key;
    }

    public static function displayTitleFor(string $key): string
    {
        $all = static::all();
        if (isset($all[$key]['display_title'])) {
            return (string) $all[$key]['display_title'];
        }

        return $key;
    }

    /**
     * Find a style by key or asset/preset slug.
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $keyOrSlug): ?array
    {
        $keyOrSlug = trim($keyOrSlug);
        if ($keyOrSlug === '') {
            return null;
        }
        $styles = static::all();
        if (isset($styles[$keyOrSlug])) {
            return $styles[$keyOrSlug];
        }
        foreach ($styles as $style) {
            if (($style['asset_slug'] ?? null) === $keyOrSlug
                || ($style['preset_slug'] ?? null) === $keyOrSlug
                || ($style['unique_id'] ?? null) === $keyOrSlug) {
                return $style;
            }
        }

        return null;
    }

    /**
     * Find a style key by asset slug.
     */
    public static function keyForAssetSlug(string $slug): ?string
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
        foreach (static::styles() as $key => $style) {
            if (($style['asset_slug'] ?? null) === $slug || ($style['preset_slug'] ?? null) === $slug) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Get the render skin for a style key.
     */
    public static function renderSkin(string $key): string
    {
        return static::styles()[$key]['render_skin'] ?? static::$baseBlockType;
    }

    /**
     * Check if a style is a skin (changes renderer).
     */
    public static function isSkin(string $key): bool
    {
        return (static::styles()[$key]['kind'] ?? '') === static::KIND_SKIN;
    }

    /**
     * Check if a style is a style pack (visual layer on base renderer).
     */
    public static function isStylePack(string $key): bool
    {
        return (static::styles()[$key]['kind'] ?? '') === static::KIND_STYLE_PACK;
    }

    /**
     * Check if a style is a template (complete composition).
     */
    public static function isTemplate(string $key): bool
    {
        return (static::styles()[$key]['kind'] ?? '') === static::KIND_TEMPLATE;
    }

    /**
     * Check if a style is deprecated.
     */
    public static function isDeprecated(string $key): bool
    {
        return (static::styles()[$key]['deprecated'] ?? false) === true;
    }

    /**
     * Check if a style is selectable in the editor.
     */
    public static function isSelectable(string $key): bool
    {
        return (static::styles()[$key]['selectable'] ?? true) === true;
    }

    /**
     * Get the grant reference for a style.
     */
    public static function grantFor(string $key): ?string
    {
        return static::styles()[$key]['grant'] ?? null;
    }

    /**
     * Legacy grant aliases accepted for backward-compatible saved assets.
     *
     * @return list<string>
     */
    public static function legacyGrantsFor(string $key): array
    {
        $grants = static::styles()[$key]['legacy_grants'] ?? [];

        return is_array($grants)
            ? array_values(array_filter(array_map('strval', $grants), static fn (string $grant): bool => $grant !== ''))
            : [];
    }

    /**
     * Get the scope for a style.
     */
    public static function scope(string $key): string
    {
        return static::styles()[$key]['scope'] ?? static::SCOPE_GENERAL;
    }

    /**
     * Check if a style is allowed for the given entitlements.
     */
    public static function isAllowed(string $key, ?SiteAssetEntitlements $entitlements): bool
    {
        $style = static::styles()[$key] ?? null;
        if ($style === null) {
            return false;
        }
        if ($style['deprecated'] ?? false) {
            return false;
        }
        $grant = $style['grant'] ?? null;
        if ($grant === null) {
            return true;
        }
        if ($entitlements === null) {
            return false;
        }
        $hasGrant = $entitlements->hasGrant($grant);
        if (! $hasGrant) {
            foreach (static::legacyGrantsFor($key) as $legacyGrant) {
                if ($entitlements->hasGrant($legacyGrant)) {
                    $hasGrant = true;
                    break;
                }
            }
        }
        if (! $hasGrant) {
            return false;
        }
        $scope = $style['scope'] ?? static::SCOPE_GENERAL;
        if ($scope !== static::SCOPE_GENERAL) {
            $scopeGrant = 'template:' . $scope;
            if (! $entitlements->hasGrant($scopeGrant)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get all styles that are locked to specific grants.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function lockedStyles(): array
    {
        $out = [];
        foreach (static::styles() as $key => $style) {
            if (!empty($style['grant'])) {
                $out[$key] = $style;
            }
        }

        return $out;
    }

    /**
     * Get base skin options (always available, no grant required).
     *
     * @return array<string, string>
     */
    public static function baseOptions(): array
    {
        $out = [];
        foreach (static::styles() as $key => $style) {
            if ($style['kind'] === static::KIND_SKIN && empty($style['grant'])) {
                $out[$key] = $style['title'];
            }
        }

        return $out;
    }

    /**
     * Build the patch allowlist for a style.
     *
     * @return array<string, true>
     */
    protected static function buildPatchAllowlist(string $styleKey): array
    {
        if (isset(static::$patchAllowlists[$styleKey])) {
            return static::$patchAllowlists[$styleKey];
        }

        $style = static::styles()[$styleKey] ?? [];
        $base = [
            'header_skin' => true,
            'asset_version' => true,
            'variant' => true,
        ];

        // Include all schema fields from 'style' and 'advanced' panels
        $schema = static::getSchema();
        foreach ($schema as $fieldKey => $field) {
            if (!is_array($field)) {
                continue;
            }
            $panel = $field['panel'] ?? 'content';
            if (in_array($panel, ['style', 'advanced'], true)) {
                $base[$fieldKey] = true;
            }
        }

        $out = $base;
        foreach ($style['extra_keys'] ?? [] as $ek) {
            $out[$ek] = true;
        }
        foreach ($style['extra_prefixes'] ?? [] as $prefix) {
            $out[$prefix . '*'] = true;
        }

        // Remove content keys
        foreach ($out as $key => $allowed) {
            if (static::isContentKey($key)) {
                unset($out[$key]);
            }
        }

        return static::$patchAllowlists[$styleKey] = $out;
    }

    /**
     * Get the schema for this asset type.
     * Override in child classes to provide the schema.
     *
     * @return array<string, array<string, mixed>>
     */
    abstract protected static function getSchema(): array;

    /**
     * Check if a prop key is allowed for patching.
     */
    public static function isPatchKeyAllowed(string $key, string $styleKey): bool
    {
        if (static::isContentKey($key)) {
            return false;
        }
        $allowlist = static::buildPatchAllowlist($styleKey);
        if (isset($allowlist[$key])) {
            return true;
        }
        foreach ($allowlist as $pattern => $allowed) {
            if ($pattern === $key) {
                return $allowed;
            }
            if (str_ends_with($pattern, '*')) {
                $prefix = substr($pattern, 0, -1);
                if (str_starts_with($key, $prefix)) {
                    return $allowed;
                }
            }
        }

        return false;
    }

    /**
     * Filter props to only patch-allowed keys.
     *
     * @param array<string, mixed> $props
     * @return array<string, mixed>
     */
    public static function filterPatch(array $props, string $styleKey): array
    {
        $out = [];
        foreach ($props as $key => $value) {
            if (is_string($key) && static::isPatchKeyAllowed($key, $styleKey)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * Default visual props for a style (used for editor skin switch).
     *
     * @return array<string, mixed>
     */
    public static function defaultProps(string $key): array
    {
        $render = static::renderSkin($key);
        $defaults = static::schemaDefaults($render);

        return static::filterPatch($defaults, $key);
    }

    /** @return array<string,mixed> */
    public static function defaultPropsForTarget(string $key, string $target = 'both'): array
    {
        return static::defaultProps($key);
    }

    /** @param array<string,mixed> $props @return array<string,mixed> */
    public static function filterPatchForTarget(array $props, string $key, string $target = 'both'): array
    {
        return static::filterPatch($props, $key);
    }

    public static function applyMode(string $key): string
    {
        $mode = (string) (static::styles()[$key]['apply_mode'] ?? '');
        if (in_array($mode, ['fill', 'overwrite'], true)) {
            return $mode;
        }

        return static::isStylePack($key) ? 'overwrite' : 'fill';
    }

    /**
     * Full defaults for creating a brand-new asset of this style.
     *
     * @return array<string, mixed>
     */
    public static function fullDefaultProps(string $key): array
    {
        return static::schemaDefaults(static::renderSkin($key));
    }

    /**
     * Get schema defaults for a render skin.
     * Override in child classes.
     *
     * @return array<string, mixed>
     */
    abstract protected static function schemaDefaults(string $renderSkin): array;

    // Constants
    public const KIND_SKIN = 'skin';
    public const KIND_STYLE_PACK = 'style_pack';
    public const KIND_TEMPLATE = 'template';
    public const KIND_DEPRECATED = 'deprecated';

    public const SCOPE_GENERAL = 'general';
    public const SCOPE_SOLAR = 'solar_industry';
    public const SCOPE_SAFHE = 'safhenokhost';
}