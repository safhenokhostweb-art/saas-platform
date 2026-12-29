<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;

/**
 * Deterministic Header Configuration Resolver implementing:
 *   Base Defaults -> Style Defaults -> Customer Overrides -> Resolved Header Config -> HeaderViewModel
 *
 * Ownership is derived from existing canonical authorities (HeaderStyleCatalog::contentKeys()
 * and SharedHeaderSchema::schema()) rather than duplicating field lists.
 */
final class HeaderConfigurationResolver
{
    public const OWNER_BASE = 'base_owned';
    public const OWNER_CONTENT = 'content_owned';
    public const OWNER_STYLE = 'style_owned';
    public const OWNER_RUNTIME = 'runtime_computed';

    /** @var list<string> */
    private const BASE_OWNED_KEYS = [
        'header_skin',
        '_preset_slug',
        'preset_slug',
        'asset_version',
        'direction',
        'menu_aria_label',
        'custom_render_mode',
    ];

    /**
     * Determine property ownership using the canonical Header authorities.
     */
    public static function ownershipOf(string $key, ?HeaderStyleManifest $manifest = null): string
    {
        if (in_array($key, self::BASE_OWNED_KEYS, true)) {
            return self::OWNER_BASE;
        }

        if ($key === 'style_config' || str_starts_with($key, HeaderStyleManifestValidator::STYLE_CONFIG_PREFIX)) {
            return self::OWNER_STYLE;
        }

        if (in_array($key, HeaderStyleCatalog::contentKeys(), true)) {
            return self::OWNER_CONTENT;
        }

        $schema = SharedHeaderSchema::schema();
        if (isset($schema[$key]) && is_array($schema[$key])) {
            $panel = $schema[$key]['panel'] ?? 'content';
            return in_array($panel, ['style', 'advanced'], true) ? self::OWNER_STYLE : self::OWNER_CONTENT;
        }

        if ($manifest !== null && isset($manifest->inspectorControls[$key])) {
            $panel = $manifest->inspectorControls[$key]['panel'] ?? 'content';
            return in_array($panel, ['style', 'advanced'], true) ? self::OWNER_STYLE : self::OWNER_CONTENT;
        }

        if ($manifest !== null && array_key_exists($key, $manifest->styleDefaults)) {
            return self::OWNER_STYLE;
        }

        return self::OWNER_RUNTIME;
    }

    /**
     * Whether a customer override is allowed for the given property key.
     */
    public static function isCustomerOverrideAllowed(string $key, ?HeaderStyleManifest $manifest = null): bool
    {
        if (in_array($key, self::BASE_OWNED_KEYS, true)) {
            return true;
        }
        if (in_array($key, HeaderStyleCatalog::contentKeys(), true)) {
            return true;
        }
        $schema = SharedHeaderSchema::schema();
        if (isset($schema[$key])) {
            return true;
        }
        if ($manifest !== null && isset($manifest->inspectorControls[$key])) {
            $def = $manifest->inspectorControls[$key];
            // Single authoritative storage path: if the control declares a nested
            // data_path, reject its flat prop key so values cannot be duplicated.
            if (is_array($def) && isset($def['data_path']) && is_string($def['data_path']) && trim($def['data_path']) !== '') {
                return false;
            }

            return true;
        }
        if ($manifest !== null && array_key_exists($key, $manifest->styleDefaults)) {
            return true;
        }

        return false;
    }

    /**
     * Resolve a header configuration deterministically:
     *   Base Defaults -> Style Defaults (no content keys) -> Customer Overrides (allowed keys only).
     *
     * @param  array<string, mixed>  $customerProps
     * @param  array<string, mixed>  $context
     * @return array{
     *   base_defaults: array<string, mixed>,
     *   style_defaults: array<string, mixed>,
     *   customer_overrides: array<string, mixed>,
     *   resolved_props: array<string, mixed>,
     *   view_model: HeaderViewModel,
     *   manifest: ?HeaderStyleManifest,
     *   ownership: array<string, string>,
     *   rejected_style_keys: list<string>,
     *   rejected_override_keys: list<string>,
     *   compatible: bool
     * }
     */
    public static function resolve(string $styleId, array $customerProps = [], array $context = []): array
    {
        $manifest = HeaderStyleRegistry::get($styleId);
        $baseVersion = HeaderStyleCatalog::BASE_VERSION;
        $compatible = $manifest === null || $manifest->isCompatibleWith($baseVersion);

        $baseDefaults = SharedHeaderSchema::defaultProps('default');
        $resolved = $baseDefaults;
        $appliedStyleDefaults = [];
        $rejectedStyleKeys = [];
        $contentKeys = HeaderStyleCatalog::contentKeys();

        // Layer 2: Style Defaults (strictly forbidden from overwriting content-owned keys)
        if ($manifest !== null && $compatible) {
            foreach ($manifest->styleDefaults as $key => $value) {
                if (!is_string($key)) {
                    continue;
                }
                if (in_array($key, $contentKeys, true)) {
                    $rejectedStyleKeys[] = $key;
                    continue;
                }
                $appliedStyleDefaults[$key] = $value;
                $resolved[$key] = $value;
            }
        }

        // Layer 3: Customer Overrides (only recognized/allowed keys may override)
        $appliedOverrides = [];
        $rejectedOverrideKeys = [];
        $allowedStylePaths = self::declaredStylePaths($manifest);
        foreach ($customerProps as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if ($key === 'style_config') {
                if (!is_array($value)) {
                    $rejectedOverrideKeys[] = 'style_config';
                    continue;
                }
                [$safeConfig, $rejectedPaths] = self::filterStyleConfig($value, $allowedStylePaths);
                foreach ($rejectedPaths as $rp) {
                    $rejectedOverrideKeys[] = $rp;
                }
                if ($safeConfig !== []) {
                    $appliedOverrides['style_config'] = $safeConfig;
                    $resolved['style_config'] = $safeConfig;
                }
                continue;
            }
            if (!self::isCustomerOverrideAllowed($key, $manifest)) {
                $rejectedOverrideKeys[] = $key;
                continue;
            }
            $appliedOverrides[$key] = $value;
            $resolved[$key] = $value;
        }

        $ownership = [];
        foreach (array_keys($resolved) as $key) {
            $ownership[(string) $key] = self::ownershipOf((string) $key, $manifest);
        }

        $viewData = HeaderDataResolver::resolve($resolved, $context);
        $viewModel = new HeaderViewModel(
            styleId: $manifest?->id ?? $styleId,
            baseType: HeaderStyleManifestValidator::REQUIRED_BASE_TYPE,
            baseVersion: $baseVersion,
            data: $viewData,
            resolvedProps: $resolved,
            cssAssets: $manifest?->cssAssets ?? [],
            jsAdapter: $manifest?->optionalJsAdapter,
            responsiveRules: $manifest?->responsiveRules ?? [],
            previewConfig: $manifest?->previewConfig ?? [],
            ownership: $ownership,
        );

        return [
            'base_defaults' => $baseDefaults,
            'style_defaults' => $appliedStyleDefaults,
            'customer_overrides' => $appliedOverrides,
            'resolved_props' => $resolved,
            'view_model' => $viewModel,
            'manifest' => $manifest,
            'ownership' => $ownership,
            'rejected_style_keys' => $rejectedStyleKeys,
            'rejected_override_keys' => $rejectedOverrideKeys,
            'compatible' => $compatible,
        ];
    }

    /**
     * Collect all valid `style_config.*` paths declared in a manifest.
     *
     * @return array<string, true>
     */
    public static function declaredStylePaths(?HeaderStyleManifest $manifest): array
    {
        if ($manifest === null) {
            return [];
        }

        $paths = [];
        foreach ($manifest->inspectorControls as $def) {
            if (!is_array($def)) {
                continue;
            }
            $path = $def['data_path'] ?? null;
            if (is_string($path) && HeaderStyleManifestValidator::isValidStyleDataPath($path)) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * Read a nested value from props using a validated `style_config.*` path.
     */
    public static function readByPath(array $props, string $path, mixed $default = null): mixed
    {
        $segments = HeaderStyleManifestValidator::parseStyleDataPath($path);
        if ($segments === null) {
            return $default;
        }

        $cursor = $props;
        foreach ($segments as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return $default;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * Write a nested value into props using a validated `style_config.*` path.
     * Rejects invalid/unsafe paths without modifying props.
     */
    public static function writeByPath(array $props, string $path, mixed $value): array
    {
        $segments = HeaderStyleManifestValidator::parseStyleDataPath($path);
        if ($segments === null) {
            return $props;
        }

        $cursor = &$props;
        $last = count($segments) - 1;
        foreach ($segments as $i => $segment) {
            if ($i === $last) {
                $cursor[$segment] = $value;
            } else {
                if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                    $cursor[$segment] = [];
                }
                $cursor = &$cursor[$segment];
            }
        }

        return $props;
    }

    /**
     * Filter a submitted `style_config` tree to only declared safe paths.
     *
     * @param  array<string, mixed>  $tree
     * @param  array<string, true>  $allowedPaths
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function filterStyleConfig(array $tree, array $allowedPaths, string $prefix = 'style_config'): array
    {
        $safe = [];
        $rejected = [];

        foreach ($tree as $k => $v) {
            if (!is_string($k) || $k === '') {
                continue;
            }
            $currentPath = $prefix . '.' . $k;
            if (!HeaderStyleManifestValidator::isValidStyleDataPath($currentPath)) {
                $rejected[] = $currentPath;
                continue;
            }
            if (is_array($v) && !isset($allowedPaths[$currentPath])) {
                [$childSafe, $childRejected] = self::filterStyleConfig($v, $allowedPaths, $currentPath);
                if ($childSafe !== []) {
                    $safe[$k] = $childSafe;
                }
                foreach ($childRejected as $cr) {
                    $rejected[] = $cr;
                }
                continue;
            }
            if (!isset($allowedPaths[$currentPath])) {
                $rejected[] = $currentPath;
                continue;
            }
            $safe[$k] = $v;
        }

        return [$safe, $rejected];
    }

    /**
     * Validate `props.style_config` on all `nav_header` blocks at the server
     * persistence boundary. Never trusts client-provided ownership metadata or
     * allowed-path lists. Returns structured errors when invalid.
     *
     * @param  array<int, mixed>  $blocks
     * @return array{ok: bool, errors: list<array{block_id: string, path: string, reason: string}>}
     */
    public static function validateStyleConfigForBlocks(array $blocks, ?SiteAssetEntitlements $entitlements = null): array
    {
        $errors = [];
        self::collectStyleConfigErrors($blocks, $entitlements, $errors);

        return [
            'ok' => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<int, mixed>  $blocks
     * @param  list<array{block_id: string, path: string, reason: string}>  $errors
     */
    private static function collectStyleConfigErrors(array $blocks, ?SiteAssetEntitlements $entitlements, array &$errors): void
    {
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            $blockId = (string) ($block['id'] ?? 'nav_header');
            $props = $block['props'] ?? null;

            if ($type === 'nav_header' && is_array($props) && array_key_exists('style_config', $props)) {
                $styleConfig = $props['style_config'];
                if ($styleConfig === null || $styleConfig === []) {
                    // Empty config is always safe.
                } elseif (!is_array($styleConfig)) {
                    $errors[] = [
                        'block_id' => $blockId,
                        'path' => 'style_config',
                        'reason' => 'style_config must be an associative object.',
                    ];
                } else {
                    $styleKey = HeaderStyleCatalog::normalizeStyleKey($props);
                    $manifest = HeaderStyleRegistry::get($styleKey);
                    if ($manifest === null) {
                        $errors[] = [
                            'block_id' => $blockId,
                            'path' => 'style_config',
                            'reason' => "Header style \"{$styleKey}\" is not registered in HeaderStyleRegistry.",
                        ];
                    } elseif (!$manifest->isCompatibleWith(HeaderStyleCatalog::BASE_VERSION)) {
                        $errors[] = [
                            'block_id' => $blockId,
                            'path' => 'style_config',
                            'reason' => "Header style \"{$manifest->id}\" is incompatible with Base Header v" . HeaderStyleCatalog::BASE_VERSION . '.',
                        ];
                    } elseif ($entitlements !== null && HeaderStyleCatalog::find($manifest->id) !== null && !HeaderStyleCatalog::isAllowed($manifest->id, $entitlements, $props)) {
                        $errors[] = [
                            'block_id' => $blockId,
                            'path' => 'style_config',
                            'reason' => "Header style \"{$manifest->id}\" is not entitled for this site.",
                        ];
                    } else {
                        $declaredDefs = [];
                        foreach ($manifest->inspectorControls as $def) {
                            if (is_array($def) && is_string($def['data_path'] ?? null) && HeaderStyleManifestValidator::isValidStyleDataPath($def['data_path'])) {
                                $declaredDefs[$def['data_path']] = $def;
                            }
                        }
                        self::validateStyleConfigTree($styleConfig, $declaredDefs, $blockId, 'style_config', $errors);
                    }
                }
            }

            if (is_array($block['children'] ?? null) && $block['children'] !== []) {
                self::collectStyleConfigErrors($block['children'], $entitlements, $errors);
            }
        }
    }

    /**
     * @param  array<string|int, mixed>  $tree
     * @param  array<string, array<string, mixed>>  $declaredDefs
     * @param  list<array{block_id: string, path: string, reason: string}>  $errors
     */
    private static function validateStyleConfigTree(array $tree, array $declaredDefs, string $blockId, string $prefix, array &$errors): void
    {
        foreach ($tree as $k => $v) {
            if (!is_string($k) || $k === '') {
                $errors[] = [
                    'block_id' => $blockId,
                    'path' => $prefix,
                    'reason' => 'style_config keys must be non-empty strings.',
                ];
                continue;
            }
            $currentPath = $prefix . '.' . $k;
            if (!HeaderStyleManifestValidator::isValidStyleDataPath($currentPath)) {
                $errors[] = [
                    'block_id' => $blockId,
                    'path' => $currentPath,
                    'reason' => "Path \"{$currentPath}\" is forbidden, exceeds max depth, or targets a content-owned key.",
                ];
                continue;
            }
            if (is_array($v) && !isset($declaredDefs[$currentPath])) {
                self::validateStyleConfigTree($v, $declaredDefs, $blockId, $currentPath, $errors);
                continue;
            }
            if (!isset($declaredDefs[$currentPath])) {
                $errors[] = [
                    'block_id' => $blockId,
                    'path' => $currentPath,
                    'reason' => "Path \"{$currentPath}\" is not declared by the active Header Style manifest.",
                ];
                continue;
            }
            if (!self::isValidValueForField($declaredDefs[$currentPath], $v)) {
                $type = (string) ($declaredDefs[$currentPath]['type'] ?? 'unknown');
                $errors[] = [
                    'block_id' => $blockId,
                    'path' => $currentPath,
                    'reason' => "Value for \"{$currentPath}\" does not match declared field type \"{$type}\".",
                ];
            }
        }
    }

    /**
     * Validate a leaf value against a manifest field's declared type.
     *
     * @param  array<string, mixed>  $fieldDef
     */
    private static function isValidValueForField(array $fieldDef, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        $type = strtolower((string) ($fieldDef['type'] ?? 'string'));

        return match ($type) {
            'color', 'string', 'text', 'textarea', 'link', 'icon' => is_string($value) && strlen($value) <= 2000,
            'boolean', 'toggle' => is_bool($value) || $value === 0 || $value === 1 || $value === '0' || $value === '1',
            'number', 'range' => is_numeric($value) || (is_array($value) && isset($value['size']) && is_numeric($value['size'])),
            'select' => is_scalar($value) && (!is_array($fieldDef['options'] ?? null) || array_key_exists((string) $value, $fieldDef['options']) || in_array($value, $fieldDef['options'], true)),
            default => !is_object($value),
        };
    }
}
