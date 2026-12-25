<?php

namespace SaaSPlatform\ThemeRuntime\Section;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureStyleAsset;
use SaaSPlatform\ThemeRuntime\Canvas\RegionStylePolicy;

/**
 * ADR-092: Section style catalog following the BaseStructureStyleAsset pattern.
 * Section has one base block type: section_base
 */
final class SectionStyleCatalog extends BaseStructureStyleAsset
{
    protected static string $baseBlockType = 'section_base';
    protected static string $assetKind = 'section';
    protected static string $presetModel = 'App\\Models\\CanvasSectionPreset';

    private const CONTENT_KEYS = [
        'heading',
        'subheading',
        'content',
        'button_text',
        'button_url',
        'button2_text',
        'button2_url',
        'image',
        'image_alt',
        'background_image',
        'background_video',
        'items',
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
                'asset_slug' => 'section-default',
                'title' => ' سکشن پایه',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'default',
                'grant' => null,
                'preset_slug' => 'section-default',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
            ],
            'hero' => [
                'key' => 'hero',
                'asset_slug' => 'section-hero',
                'title' => ' سکشن ہیرو',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'section:section-hero',
                'preset_slug' => 'section-hero',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['hero_', 'bg_', 'overlay_'],
            ],
            'features' => [
                'key' => 'features',
                'asset_slug' => 'section-features',
                'title' => ' سکشن ویژگی‌ها',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'section:section-features',
                'preset_slug' => 'section-features',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['feature_', 'grid_', 'icon_'],
            ],
            'testimonials' => [
                'key' => 'testimonials',
                'asset_slug' => 'section-testimonials',
                'title' => ' سکشن نظرات',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'section:section-testimonials',
                'preset_slug' => 'section-testimonials',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['testimonial_', 'carousel_', 'avatar_'],
            ],
            'cta_banner' => [
                'key' => 'cta_banner',
                'asset_slug' => 'section-cta-banner',
                'title' => ' بنر فراخوان',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'section:section-cta-banner',
                'preset_slug' => 'section-cta-banner',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['cta_', 'banner_'],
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
        return [
            'section_skin' => $renderSkin,
            'asset_version' => '1.0.0',
            'layout' => 'centered',
            'padding_top' => 80,
            'padding_bottom' => 80,
        ];
    }

    /**
     * Check if a prop key is a content key (excluded from style patches).
     */
    protected static function isContentKey(string $key): bool
    {
        if (in_array($key, self::CONTENT_KEYS, true)) {
            return true;
        }
        if (str_starts_with($key, 'item_') || str_starts_with($key, 'items')) {
            return true;
        }

        return false;
    }

    /**
     * Phase 1 region descriptor (additive; style apply behavior unchanged).
     */
    public static function regionKey(): string
    {
        return 'section';
    }

    /** @return list<string> */
    public static function regionBlockTypes(): array
    {
        return ['section', 'section_base'];
    }

    /** @return list<string> */
    public static function contentKeys(): array
    {
        return self::CONTENT_KEYS;
    }

    public static function stylePolicy(): RegionStylePolicy
    {
        $key = static::defaultKey();
        $style = static::styles()[$key] ?? [];
        $renderSkin = (string) ($style['render_skin'] ?? 'default');
        $applyMode = (string) ($style['apply_mode'] ?? ($style['kind'] === self::KIND_STYLE_PACK ? 'overwrite' : 'fill'));

        return new RegionStylePolicy(
            static::regionKey(),
            static::regionBlockTypes(),
            static::contentKeys(),
            static::class,
            $key,
            $applyMode,
            $renderSkin,
            static::defaultProps($key),
        );
    }

    public static function regionStylePolicy(): RegionStylePolicy
    {
        return static::stylePolicy();
    }

    public static function defaultKey(): string
    {
        return 'default';
    }

    /**
     * Get the schema for section.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function getSchema(): array
    {
        // Section doesn't have a shared schema class yet; return empty for now
        // In the future, create a SharedSectionSchema
        return [];
    }
}