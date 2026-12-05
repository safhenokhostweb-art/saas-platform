<?php

namespace SaaSPlatform\ThemeRuntime\IconList;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureStyleAsset;

/**
 * ADR-092: Icon List style catalog following the BaseStructureStyleAsset pattern.
 * Icon List has one base block type: icon_list_base
 */
final class IconListStyleCatalog extends BaseStructureStyleAsset
{
    protected static string $baseBlockType = 'icon_list_base';
    protected static string $assetKind = 'icon_list';
    protected static string $presetModel = 'App\\Models\\CanvasIconListPreset';

    private const CONTENT_KEYS = [
        'items',
        'title',
        'description',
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
                'asset_slug' => 'icon-list-default',
                'title' => 'لیست آیکن پایه',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'default',
                'grant' => null,
                'preset_slug' => 'icon-list-default',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
            ],
            'features_grid' => [
                'key' => 'features_grid',
                'asset_slug' => 'icon-list-features-grid',
                'title' => 'شبکه ویژگی‌ها با آیکن',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'icon_list:icon-list-features-grid',
                'preset_slug' => 'icon-list-features-grid',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['grid_', 'feature_', 'icon_'],
            ],
            'benefits_list' => [
                'key' => 'benefits_list',
                'asset_slug' => 'icon-list-benefits-list',
                'title' => 'لیست مزایا',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'icon_list:icon-list-benefits-list',
                'preset_slug' => 'icon-list-benefits-list',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['list_', 'benefit_', 'check_'],
            ],
            'steps' => [
                'key' => 'steps',
                'asset_slug' => 'icon-list-steps',
                'title' => 'مراحل با آیکن',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'icon_list:icon-list-steps',
                'preset_slug' => 'icon-list-steps',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['step_', 'number_', 'connector_'],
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
            'icon_list_skin' => $renderSkin,
            'asset_version' => '1.0.0',
            'layout' => 'grid',
            'columns' => 3,
            'gap' => 24,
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
     * Get the schema for icon_list.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function getSchema(): array
    {
        // IconList doesn't have a shared schema class yet; return empty for now
        // In the future, create a SharedIconListSchema
        return [];
    }
}