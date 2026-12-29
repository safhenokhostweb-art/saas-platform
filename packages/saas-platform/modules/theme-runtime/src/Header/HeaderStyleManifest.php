<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

/**
 * Immutable value object representing a validated Header Style Manifest.
 *
 * A manifest describes presentation only (template adapter, scoped CSS/JS,
 * style defaults, style-scoped inspector controls, responsive rules, and
 * preview config). It never replaces the Base Header schema or stores content.
 */
final class HeaderStyleManifest
{
    /**
     * @param  list<string>  $cssAssets
     * @param  array<string, mixed>  $styleDefaults
     * @param  array<string, array<string, mixed>>  $inspectorControls
     * @param  array<string, mixed>  $responsiveRules
     * @param  array<string, mixed>  $previewConfig
     * @param  list<string>  $aliases
     */
    public function __construct(
        public readonly string $id,
        public readonly string $version,
        public readonly string $baseType,
        public readonly string $baseCompatibility,
        public readonly ?string $templateAdapter = null,
        public readonly array $cssAssets = [],
        public readonly ?string $optionalJsAdapter = null,
        public readonly array $styleDefaults = [],
        public readonly array $inspectorControls = [],
        public readonly array $responsiveRules = [],
        public readonly array $previewConfig = [],
        public readonly string $title = '',
        public readonly string $presetSlug = '',
        public readonly ?string $grant = null,
        public readonly string $scope = 'general',
        public readonly string $applyMode = 'fill',
        public readonly string $renderSkin = 'default',
        public readonly array $aliases = [],
        public readonly bool $legacyRenderer = false,
    ) {}

    /**
     * Construct a manifest instance from a raw validated array.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        HeaderStyleManifestValidator::assertValid($raw);

        $id = trim((string) $raw['id']);

        return new self(
            id: $id,
            version: trim((string) $raw['version']),
            baseType: trim((string) $raw['base_type']),
            baseCompatibility: trim((string) $raw['base_compatibility']),
            templateAdapter: isset($raw['template_adapter']) && is_string($raw['template_adapter']) && trim($raw['template_adapter']) !== ''
                ? trim($raw['template_adapter'])
                : null,
            cssAssets: array_values(array_map('strval', is_array($raw['css_assets'] ?? null) ? $raw['css_assets'] : [])),
            optionalJsAdapter: isset($raw['optional_js_adapter']) && is_string($raw['optional_js_adapter']) && trim($raw['optional_js_adapter']) !== ''
                ? trim($raw['optional_js_adapter'])
                : null,
            styleDefaults: is_array($raw['style_defaults'] ?? null) ? $raw['style_defaults'] : [],
            inspectorControls: is_array($raw['inspector_controls'] ?? null) ? $raw['inspector_controls'] : [],
            responsiveRules: is_array($raw['responsive_rules'] ?? null) ? $raw['responsive_rules'] : [],
            previewConfig: is_array($raw['preview_config'] ?? null) ? $raw['preview_config'] : [],
            title: is_string($raw['title'] ?? null) && trim($raw['title']) !== '' ? trim($raw['title']) : $id,
            presetSlug: is_string($raw['preset_slug'] ?? null) && trim($raw['preset_slug']) !== '' ? trim($raw['preset_slug']) : ('header-' . str_replace('_', '-', $id)),
            grant: isset($raw['grant']) && is_string($raw['grant']) && trim($raw['grant']) !== '' ? trim($raw['grant']) : null,
            scope: is_string($raw['scope'] ?? null) && trim($raw['scope']) !== '' ? trim($raw['scope']) : 'general',
            applyMode: ($raw['apply_mode'] ?? 'fill') === 'overwrite' ? 'overwrite' : 'fill',
            renderSkin: is_string($raw['render_skin'] ?? null) && trim($raw['render_skin']) !== '' ? trim($raw['render_skin']) : 'default',
            aliases: array_values(array_filter(array_map(
                static fn (mixed $a): string => strtolower(trim((string) $a)),
                is_array($raw['aliases'] ?? null) ? $raw['aliases'] : []
            ))),
            legacyRenderer: ($raw['legacy_renderer'] ?? false) === true,
        );
    }

    /**
     * Check whether this manifest is compatible with the given Base Header version.
     */
    public function isCompatibleWith(string $baseVersion): bool
    {
        return HeaderStyleManifestValidator::matchesCompatibility($this->baseCompatibility, $baseVersion);
    }

    /**
     * Export manifest metadata as a normalized array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'base_type' => $this->baseType,
            'base_compatibility' => $this->baseCompatibility,
            'template_adapter' => $this->templateAdapter,
            'css_assets' => $this->cssAssets,
            'optional_js_adapter' => $this->optionalJsAdapter,
            'style_defaults' => $this->styleDefaults,
            'inspector_controls' => $this->inspectorControls,
            'responsive_rules' => $this->responsiveRules,
            'preview_config' => $this->previewConfig,
            'title' => $this->title,
            'preset_slug' => $this->presetSlug,
            'grant' => $this->grant,
            'scope' => $this->scope,
            'apply_mode' => $this->applyMode,
            'render_skin' => $this->renderSkin,
            'aliases' => $this->aliases,
            'legacy_renderer' => $this->legacyRenderer,
        ];
    }
}
