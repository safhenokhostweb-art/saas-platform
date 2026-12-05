<?php

namespace SaaSPlatform\ThemeRuntime\ButtonList;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureStyleAsset;

/**
 * ADR-092: Button List style catalog following the BaseStructureStyleAsset pattern.
 * Button List has one base block type: button_list_base
 */
final class ButtonListStyleCatalog extends BaseStructureStyleAsset
{
    protected static string $baseBlockType = 'button_list_base';
    protected static string $assetKind = 'button_list';
    protected static string $presetModel = 'App\\Models\\CanvasButtonListPreset';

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
                'asset_slug' => 'button-list-default',
                'title' => 'لیست دکمه پایه',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'default',
                'grant' => null,
                'preset_slug' => 'button-list-default',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
            ],
            'cta_group' => [
                'key' => 'cta_group',
                'asset_slug' => 'button-list-cta-group',
                'title' => 'گروه فراخوان',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'button_list:button-list-cta-group',
                'preset_slug' => 'button-list-cta-group',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['cta_', 'group_', 'primary_', 'secondary_'],
            ],
            'social_actions' => [
                'key' => 'social_actions',
                'asset_slug' => 'button-list-social-actions',
                'title' => 'اقدامات اجتماعی',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'button_list:button-list-social-actions',
                'preset_slug' => 'button-list-social-actions',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['social_', 'network_', 'share_'],
            ],
            'navigation' => [
                'key' => 'navigation',
                'asset_slug' => 'button-list-navigation',
                'title' => 'دکمه‌های ناوبری',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'button_list:button-list-navigation',
                'preset_slug' => 'button-list-navigation',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['nav_', 'prev_', 'next_', 'breadcrumb_'],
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
            'button_list_skin' => $renderSkin,
            'asset_version' => '1.0.0',
            'layout' => 'horizontal',
            'gap' => 12,
            'alignment' => 'center',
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
     * Get the schema for button_list.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function getSchema(): array
    {
        // ButtonList doesn't have a shared schema class yet; return empty for now
        // In the future, create a SharedButtonListSchema
        return [];
    }
}