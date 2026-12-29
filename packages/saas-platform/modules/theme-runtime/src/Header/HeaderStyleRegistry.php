<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

use InvalidArgumentException;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;

/**
 * Registry of validated Header Style Manifests.
 *
 * Complements HeaderStyleCatalog (which owns marketplace metadata, grants,
 * scopes, and backward-compatible APIs) without duplicating its responsibilities.
 */
final class HeaderStyleRegistry
{
    /** @var array<string, HeaderStyleManifest> */
    private static array $manifests = [];

    /** @var array<string, string> lowercase alias => canonical id */
    private static array $aliases = [];

    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        self::registerDefaults();
    }

    /**
     * Register a validated manifest instance.
     * Rejects duplicate IDs unless $allowReplace is explicitly true.
     */
    public static function register(HeaderStyleManifest $manifest, bool $allowReplace = false): void
    {
        self::boot();

        // Re-validate so direct construction can never bypass contract rules.
        HeaderStyleManifestValidator::assertValid($manifest->toArray());

        if (!$allowReplace && isset(self::$manifests[$manifest->id])) {
            throw new InvalidArgumentException("Header style manifest \"{$manifest->id}\" is already registered.");
        }

        self::$manifests[$manifest->id] = $manifest;
        self::$aliases[strtolower($manifest->id)] = $manifest->id;
        if ($manifest->presetSlug !== '') {
            self::$aliases[strtolower($manifest->presetSlug)] = $manifest->id;
        }
        foreach ($manifest->aliases as $alias) {
            $norm = strtolower(trim($alias));
            if ($norm !== '') {
                self::$aliases[$norm] = $manifest->id;
            }
        }
    }

    /**
     * Validate and register a manifest from a raw array definition.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function registerFromArray(array $raw): HeaderStyleManifest
    {
        $manifest = HeaderStyleManifest::fromArray($raw);
        self::register($manifest);

        return $manifest;
    }

    /**
     * Retrieve a manifest by canonical ID, preset slug, or alias.
     */
    public static function get(string $idOrAlias): ?HeaderStyleManifest
    {
        self::boot();

        $key = trim($idOrAlias);
        if ($key === '') {
            return null;
        }

        if (isset(self::$manifests[$key])) {
            return self::$manifests[$key];
        }

        $canonical = self::$aliases[strtolower($key)] ?? null;

        return $canonical !== null ? (self::$manifests[$canonical] ?? null) : null;
    }

    public static function has(string $idOrAlias): bool
    {
        return self::get($idOrAlias) !== null;
    }

    /**
     * Return all registered manifests keyed by canonical ID.
     *
     * @return array<string, HeaderStyleManifest>
     */
    public static function all(): array
    {
        self::boot();

        return self::$manifests;
    }

    /**
     * Check whether a registered style is compatible with a given Base Header version.
     */
    public static function isCompatible(string $idOrAlias, ?string $baseVersion = null): bool
    {
        $manifest = self::get($idOrAlias);
        if ($manifest === null) {
            return false;
        }

        return $manifest->isCompatibleWith($baseVersion ?? HeaderStyleCatalog::BASE_VERSION);
    }

    /**
     * Safely resolve and instantiate the registered Header Template Adapter for a style.
     *
     * Returns null when:
     * - The style is not registered in the Registry.
     * - The manifest is incompatible with the given (or current) Base Header version.
     * - No template adapter class is declared on the manifest.
     * - The declared class does not exist, does not implement HeaderTemplateAdapterInterface,
     *   or cannot be instantiated without required constructor arguments.
     *
     * Never accepts arbitrary class names from customer data; only reads metadata
     * from a validated registered manifest.
     */
    public static function resolveAdapter(string $idOrAlias, ?string $baseVersion = null): ?HeaderTemplateAdapterInterface
    {
        $manifest = self::get($idOrAlias);
        if ($manifest === null) {
            return null;
        }
        if (!$manifest->isCompatibleWith($baseVersion ?? HeaderStyleCatalog::BASE_VERSION)) {
            return null;
        }

        $adapterClass = $manifest->templateAdapter;
        if (!is_string($adapterClass) || trim($adapterClass) === '') {
            return null;
        }
        $adapterClass = trim($adapterClass);

        if (!class_exists($adapterClass) || !is_subclass_of($adapterClass, HeaderTemplateAdapterInterface::class)) {
            return null;
        }

        $ref = new \ReflectionClass($adapterClass);
        if (!$ref->isInstantiable()) {
            return null;
        }
        $ctor = $ref->getConstructor();
        if ($ctor !== null && $ctor->getNumberOfRequiredParameters() > 0) {
            return null;
        }

        /** @var HeaderTemplateAdapterInterface $instance */
        $instance = $ref->newInstance();

        return $instance;
    }

    /**
     * Merge Base Header schema (SharedHeaderSchema) with a style manifest's
     * validated inspector controls inside the exact same 3 tabs (`content`,
     * `style`, `advanced`) without removing any public Base capability.
     *
     * Incompatible, unregistered, or unentitled manifests safely fall back
     * to the Base schema without exposing style controls.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function effectiveSchema(string $idOrAlias, ?SiteAssetEntitlements $entitlements = null): array
    {
        $schema = SharedHeaderSchema::schema($entitlements);
        $manifest = self::get($idOrAlias);
        if ($manifest === null) {
            return $schema;
        }
        if (!$manifest->isCompatibleWith(HeaderStyleCatalog::BASE_VERSION)) {
            return $schema;
        }
        if ($entitlements !== null && HeaderStyleCatalog::find($manifest->id) !== null && !HeaderStyleCatalog::isAllowed($manifest->id, $entitlements)) {
            return $schema;
        }

        foreach ($manifest->inspectorControls as $fieldKey => $fieldDef) {
            if (!is_string($fieldKey) || !is_array($fieldDef)) {
                continue;
            }
            if (isset($schema[$fieldKey])) {
                // Never allow a style to remove/hide a Base capability.
                continue;
            }
            $schema[$fieldKey] = InspectorFieldRegistry::normalizeField($fieldKey, $fieldDef);
        }

        return $schema;
    }

    /**
     * Normalized style-only Inspector controls keyed by canonical style ID,
     * filtered to compatible and entitled manifests for Canvas JS embedding.
     *
     * @return array<string, array{id: string, aliases: list<string>, controls: array<string, array<string, mixed>>}>
     */
    public static function styleInspectorSchemas(?SiteAssetEntitlements $entitlements = null): array
    {
        self::boot();

        $out = [];
        $baseSchema = SharedHeaderSchema::schema($entitlements);
        foreach (self::$manifests as $id => $manifest) {
            if ($manifest->inspectorControls === []) {
                continue;
            }
            if (!$manifest->isCompatibleWith(HeaderStyleCatalog::BASE_VERSION)) {
                continue;
            }
            if ($entitlements !== null && HeaderStyleCatalog::find($id) !== null && !HeaderStyleCatalog::isAllowed($id, $entitlements)) {
                continue;
            }

            $controls = [];
            foreach ($manifest->inspectorControls as $fieldKey => $fieldDef) {
                if (!is_string($fieldKey) || !is_array($fieldDef) || isset($baseSchema[$fieldKey])) {
                    continue;
                }
                $controls[$fieldKey] = InspectorFieldRegistry::normalizeField($fieldKey, $fieldDef);
            }
            if ($controls === []) {
                continue;
            }

            $aliases = array_values(array_unique(array_merge(
                [$id, $manifest->presetSlug],
                $manifest->aliases
            )));
            $out[$id] = [
                'id' => $id,
                'aliases' => $aliases,
                'controls' => $controls,
            ];
        }

        return $out;
    }

    /**
     * Reset registry state (intended for unit tests only).
     */
    public static function reset(): void
    {
        self::$manifests = [];
        self::$aliases = [];
        self::$booted = false;
    }

    /**
     * Register built-in Phase 1 manifests.
     *
     * Note: `corporate_v1` is registered with `legacy_renderer = true` so its
     * existing render path in BlockRenderer continues untouched during Phase 1.
     */
    private static function registerDefaults(): void
    {
        self::register(HeaderStyleManifest::fromArray(self::corporateV1Manifest()));
    }

    /**
     * Canonical Phase 1 manifest definition for `header:header-corporate-v1` (Preset ID 14).
     *
     * @return array<string, mixed>
     */
    public static function corporateV1Manifest(): array
    {
        return [
            'id' => 'corporate_v1',
            'version' => '1.0.17',
            'title' => 'هدر شرکتی شماره ۱ — پارس نوین',
            'base_type' => HeaderStyleManifestValidator::REQUIRED_BASE_TYPE,
            'base_compatibility' => '^1.0',
            'preset_slug' => 'header-corporate-v1',
            'grant' => null,
            'scope' => HeaderStyleCatalog::SCOPE_GENERAL,
            'apply_mode' => 'overwrite',
            'render_skin' => 'corporate_v1',
            'legacy_renderer' => true,
            'template_adapter' => Styles\CorporateV1TemplateAdapter::class,
            'css_assets' => [
                'theme-runtime-header.css#corporate-v1',
            ],
            'optional_js_adapter' => 'site-header.js#corporate-v1',
            'aliases' => [
                'corporate-v1',
                'header-corporate-v1',
                'header_corporate_v1',
                'header:header-corporate-v1',
            ],
            'style_defaults' => [
                'header_skin' => 'corporate_v1',
                'bg_color' => '#ffffff',
                'text_color' => '#1a2a4a',
                'content_max_width' => 1280,
                'min_height' => 74,
                'header_radius' => 0,
                'border_bottom_width' => 0,
                'pointer' => 'underline',
                'menu_align' => 'start',
                'sticky' => true,
                'sticky_offset' => 0,
                'shadow_on_scroll' => true,
                'topbar_enable' => true,
                'topbar_bg' => '#071a3d',
                'topbar_color' => '#cfe0ff',
                'topbar_gradient_start' => '#071a3d',
                'topbar_gradient_end' => '#0d3470',
                'topbar_height' => 38,
                'topbar_align' => 'between',
                'topbar_items_gap' => 22,
                'logo_height' => 50,
                'logo_height_mobile' => 44,
                'logo_badge_size' => 50,
                'logo_badge_radius' => 15,
                'cta_bg_color' => '#0d3470',
                'cta_text_color' => '#ffffff',
                'cta_radius' => 10,
                'menu_gap' => 4,
                'menu_item_radius' => 8,
                'menu_color' => '#334e6f',
                'menu_color_hover' => '#0d3470',
                'menu_color_active' => '#0d3470',
                'burger_breakpoint' => 'mobile',
                'drawer_side' => 'start',
                'drawer_show_logo' => true,
                'drawer_show_search' => true,
                'drawer_show_social' => false,
                'drawer_show_ctas' => true,
                'mobile_drawer_width' => 340,
            ],
            'inspector_controls' => [
                // Phase 2 PoC control: reversible, isolated under style_config.*,
                // merged into the existing 'style' tab & standard group, ignored
                // safely by the legacy corporate_v1 renderer until Phase 3.
                'corporate_v1_panel_accent' => [
                    'type' => 'color',
                    'label' => 'رنگ تأکید پنل (آزمایشی مانیفست)',
                    'panel' => 'style',
                    'group' => 'رنگ‌ها و کانتینر',
                    'data_path' => 'style_config.panel.accent_color',
                    'default' => '',
                    'poc' => true,
                ],
            ],
            'responsive_rules' => [
                'desktop' => [
                    'header_rows' => [
                        'row1' => ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'],
                        'row2' => ['logo', 'menu', 'search', 'cta', 'burger'],
                        'row3' => [],
                    ],
                ],
                'tablet' => [
                    'header_rows_tablet' => [
                        'row1' => ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'],
                        'row2' => ['burger', 'logo', 'search', 'cta', 'menu'],
                        'row3' => [],
                    ],
                ],
                'mobile' => [
                    'header_rows_mobile' => [
                        'row1' => ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'],
                        'row2' => ['logo', 'search', 'burger', 'cta', 'menu'],
                        'row3' => [],
                    ],
                ],
            ],
            'preview_config' => [
                'default_device' => 'desktop',
                'theme' => 'light',
                'preset_id' => 14,
            ],
        ];
    }
}
