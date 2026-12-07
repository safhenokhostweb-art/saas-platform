<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Canvas;

use SaaSPlatform\ThemeRuntime\BlockRegistry;

/**
 * Canonical registry of Canvas Base Structures (ساختار پایه) and asset display-ID formatting.
 *
 * Every core Canvas element family has a single, protected Base Structure with a
 * distinct `base:*` identifier that cannot collide with normal presets/templates
 * and cannot be deleted through normal/accidental UI or API actions.
 */
final class BaseStructureRegistry
{
    public const BADGE_LABEL = 'ساختار پایه';

    /**
     * Canonical Base Structures keyed by family.
     *
     * @var array<string, array{
     *   family: string,
     *   base_id: string,
     *   block_type: string,
     *   asset_kind: string,
     *   preset_slug: string,
     *   alt_slugs: list<string>,
     *   label: string,
     *   badge: string,
     *   protected: bool
     * }>
     */
    private const STRUCTURES = [
        'header' => [
            'family' => 'header',
            'base_id' => 'base:header',
            'block_type' => 'nav_header',
            'asset_kind' => 'header',
            'preset_slug' => 'header-classic-default',
            'alt_slugs' => ['header-default'],
            'label' => 'هدر پایه حرفه‌ای',
            'badge' => self::BADGE_LABEL,
            'protected' => true,
        ],
        'footer' => [
            'family' => 'footer',
            'base_id' => 'base:footer',
            'block_type' => 'nav_footer',
            'asset_kind' => 'footer',
            'preset_slug' => 'footer-classic-default',
            'alt_slugs' => ['footer-default'],
            'label' => 'فوتر پایه حرفه‌ای',
            'badge' => self::BADGE_LABEL,
            'protected' => true,
        ],
        'section' => [
            'family' => 'section',
            'base_id' => 'base:section',
            'block_type' => 'section',
            'asset_kind' => 'section',
            'preset_slug' => 'section-default',
            'alt_slugs' => ['section-base'],
            'label' => 'سکشن پایه',
            'badge' => self::BADGE_LABEL,
            'protected' => true,
        ],
        'mobile_bottom_bar' => [
            'family' => 'mobile_bottom_bar',
            'base_id' => 'base:mobile-bottom-bar',
            'block_type' => 'nav_header_mobile_bottom_bar',
            'asset_kind' => 'mobile_bottom_bar',
            'preset_slug' => 'mobile-bottom-bar-default',
            'alt_slugs' => ['mbb-default'],
            'label' => 'منوی پایین موبایل پایه',
            'badge' => self::BADGE_LABEL,
            'protected' => true,
        ],
        'button_list' => [
            'family' => 'button_list',
            'base_id' => 'base:button-list',
            'block_type' => 'button_list',
            'asset_kind' => 'button_list',
            'preset_slug' => 'button-list-default',
            'alt_slugs' => [],
            'label' => 'لیست دکمه پایه',
            'badge' => self::BADGE_LABEL,
            'protected' => true,
        ],
        'icon_list' => [
            'family' => 'icon_list',
            'base_id' => 'base:icon-list',
            'block_type' => 'icon_list',
            'asset_kind' => 'icon_list',
            'preset_slug' => 'icon-list-default',
            'alt_slugs' => [],
            'label' => 'لیست آیکن پایه',
            'badge' => self::BADGE_LABEL,
            'protected' => true,
        ],
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return self::STRUCTURES;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function forFamily(string $family): ?array
    {
        return self::STRUCTURES[$family] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function forBlockType(string $blockType): ?array
    {
        foreach (self::STRUCTURES as $entry) {
            if ($entry['block_type'] === $blockType) {
                return $entry;
            }
        }

        return null;
    }

    public static function baseIdForFamily(string $family): ?string
    {
        return self::STRUCTURES[$family]['base_id'] ?? null;
    }

    public static function baseIdForBlockType(string $blockType): ?string
    {
        return self::forBlockType($blockType)['base_id'] ?? null;
    }

    public static function isBaseId(string $id): bool
    {
        $id = trim($id);
        foreach (self::STRUCTURES as $entry) {
            if ($entry['base_id'] === $id) {
                return true;
            }
        }

        return false;
    }

    public static function isBasePresetSlug(string $assetKind, string $slug): bool
    {
        $assetKind = trim($assetKind);
        $slug = trim($slug);
        if ($slug === '') {
            return false;
        }
        if (self::isBaseId($slug)) {
            return true;
        }

        foreach (self::STRUCTURES as $entry) {
            if ($entry['asset_kind'] !== $assetKind && $entry['family'] !== $assetKind) {
                continue;
            }
            if ($entry['preset_slug'] === $slug || in_array($slug, $entry['alt_slugs'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Format a visible asset name so its unique ID (and Base Structure badge when applicable)
     * is always visible in lists, panels, and editors.
     */
    public static function formatDisplayName(string $title, string $uniqueId, bool $isBase = false): string
    {
        $title = trim($title);
        $uniqueId = trim($uniqueId);
        if ($uniqueId === '') {
            return $isBase && !str_contains($title, self::BADGE_LABEL)
                ? self::BADGE_LABEL . ' — ' . $title
                : $title;
        }

        $idSuffix = '[' . $uniqueId . ']';
        $base = $title;
        if (!str_contains($base, $idSuffix)) {
            $base = $base !== '' ? ($base . ' ' . $idSuffix) : $idSuffix;
        }

        if ($isBase && !str_contains($base, self::BADGE_LABEL)) {
            return self::BADGE_LABEL . ' — ' . $base;
        }

        return $base;
    }

    /**
     * Build a canonical default block for a zone (`header`, `footer`, or `section`)
     * so initial entry or unassigned zones never render empty.
     *
     * @return array<string, mixed>
     */
    public static function defaultBlockForZone(string $zone): array
    {
        $family = match ($zone) {
            'header', '__header__' => 'header',
            'footer', '__footer__' => 'footer',
            default => 'section',
        };

        $entry = self::STRUCTURES[$family];
        $type = $entry['block_type'];
        $props = BlockRegistry::defaultProps($type);

        return [
            'id' => str_replace(':', '-', $entry['base_id']) . '-default',
            'type' => $type,
            'base_id' => $entry['base_id'],
            'asset_id' => $entry['base_id'],
            'is_base_structure' => true,
            'props' => $props,
            'children' => [],
        ];
    }

    /**
     * Ensure a zone's block list contains at least its Base Structure when empty.
     *
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    public static function ensureZoneHasBaseStructure(array $blocks, string $zone): array
    {
        if (!empty($blocks)) {
            return $blocks;
        }

        return [self::defaultBlockForZone($zone)];
    }
}
