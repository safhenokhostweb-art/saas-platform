<?php

namespace SaaSPlatform\ThemeRuntime\Footer;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureStyleAsset;

/**
 * ADR-092: Footer style catalog following the BaseStructureStyleAsset pattern.
 * Footer has one base block type: nav_footer
 */
final class FooterStyleCatalog extends BaseStructureStyleAsset
{
    protected static string $baseBlockType = 'nav_footer';
    protected static string $assetKind = 'footer';
    protected static string $presetModel = 'App\\Models\\CanvasFooterPreset';

    private const CONTENT_KEYS = [
        'brand_name',
        'brand_tagline',
        'logo_text',
        'logo_url',
        'logo_image',
        'copyright_text',
        'address_lines',
        'phone_numbers',
        'email_addresses',
        'social_links',
        'menu_source',
        'menu_id',
        'newsletter_title',
        'newsletter_placeholder',
        'newsletter_button',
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
                'asset_slug' => 'footer-classic-default',
                'title' => 'فوتر پایه حرفه‌ای',
                'kind' => self::KIND_SKIN,
                'render_skin' => 'default',
                'grant' => null,
                'preset_slug' => 'footer-default',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
            ],
            'minimal' => [
                'key' => 'minimal',
                'asset_slug' => 'footer-minimal',
                'title' => 'فوتر مینیمال',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'footer:footer-minimal',
                'preset_slug' => 'footer-minimal',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['minimal_'],
            ],
            'multi_column' => [
                'key' => 'multi_column',
                'asset_slug' => 'footer-multi-column',
                'title' => 'فوتر چندستونه',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'footer:footer-multi-column',
                'preset_slug' => 'footer-multi-column',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['column_', 'widget_'],
            ],
            'newsletter_focus' => [
                'key' => 'newsletter_focus',
                'asset_slug' => 'footer-newsletter-focus',
                'title' => 'فوتر متمرکز بر خبرنامه',
                'kind' => self::KIND_STYLE_PACK,
                'render_skin' => 'default',
                'grant' => 'footer:footer-newsletter-focus',
                'preset_slug' => 'footer-newsletter-focus',
                'scope' => self::SCOPE_GENERAL,
                'selectable' => true,
                'deprecated' => false,
                'extra_prefixes' => ['newsletter_', 'form_'],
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
        // Footer doesn't have a shared schema class like header; return base defaults
        return [
            'footer_skin' => $renderSkin,
            'asset_version' => '1.0.0',
            'brand_name' => 'برند شما',
            'copyright_text' => 'تمامی حقوق محفوظ است.',
            'columns' => 3,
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
        if (str_starts_with($key, 'menu_') && !str_starts_with($key, 'widget_')) {
            return true;
        }

        return false;
    }

    /**
     * Get the schema for footer.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function getSchema(): array
    {
        // Footer doesn't have a shared schema class like header; return empty for now
        // In the future, create a SharedFooterSchema
        return [];
    }
}