<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Layout;

use SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver;

/**
 * Phase 3: region-aware layout resolver.
 *
 * Header keeps the canonical HeaderLayoutResolver behavior. Footer/section get
 * compatible default row/flat-order resolution so layout metadata can be
 * normalized consistently across regions.
 */
final class RegionLayoutResolver
{
    /**
     * @param array<string,mixed> $props
     * @return array{rows: array<string, list<string>>, row_meta: list<array<string,mixed>>, displaced: list<string>, flat_order: list<string>, is_custom_row2: bool, skin_key: string, region: string}
     */
    public static function resolve(string $region, array $props, string $skinKey = 'default'): array
    {
        $region = strtolower(trim($region));

        if ($region === 'header' || $region === 'nav_header') {
            $resolved = HeaderLayoutResolver::resolve($props, null);
            $resolved['region'] = 'header';
            $resolved['skin_key'] = $skinKey;

            return $resolved;
        }

        $defaults = self::defaultsForRegion($region, $props);
        $rows = is_array($props[$region . '_rows'] ?? null) ? $props[$region . '_rows'] : $defaults['rows'];
        $normalizedRows = [];
        $flat = [];
        foreach ($defaults['rows'] as $rowId => $defaultItems) {
            $items = is_array($rows[$rowId] ?? null) ? array_values($rows[$rowId]) : $defaultItems;
            $items = array_values(array_filter($items, static fn ($v): bool => is_string($v) && trim($v) !== ''));
            if ($items === []) {
                $items = $defaultItems;
            }
            $normalizedRows[$rowId] = $items;
            $flat = array_merge($flat, $items);
        }

        return [
            'rows' => $normalizedRows,
            'row_meta' => $defaults['row_meta'],
            'displaced' => [],
            'flat_order' => array_values(array_unique($flat)),
            'is_custom_row2' => false,
            'skin_key' => $skinKey,
            'region' => $region,
        ];
    }

    /**
     * @param array<string,mixed> $props
     * @return array{rows: array<string,list<string>>, row_meta: list<array<string,mixed>>}
     */
    private static function defaultsForRegion(string $region, array $props): array
    {
        if ($region === 'footer' || $region === 'nav_footer') {
            return [
                'rows' => [
                    'main' => ['brand', 'menu', 'contact', 'social', 'newsletter'],
                    'bottom' => ['copyright', 'legal'],
                ],
                'row_meta' => [
                    ['id' => 'main', 'title' => 'ردیف اصلی فوتر', 'hint' => 'Footer main', 'items' => ['brand', 'menu', 'contact', 'social', 'newsletter']],
                    ['id' => 'bottom', 'title' => 'ردیف پایین فوتر', 'hint' => 'Footer bottom', 'items' => ['copyright', 'legal']],
                ],
            ];
        }

        // section / generic
        return [
            'rows' => [
                'main' => ['heading', 'content', 'actions', 'media'],
            ],
            'row_meta' => [
                ['id' => 'main', 'title' => 'ردیف سکشن', 'hint' => 'Section main', 'items' => ['heading', 'content', 'actions', 'media']],
            ],
        ];
    }
}
