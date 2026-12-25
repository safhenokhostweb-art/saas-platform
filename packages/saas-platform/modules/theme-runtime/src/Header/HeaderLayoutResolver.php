<?php

namespace SaaSPlatform\ThemeRuntime\Header;

/**
 * Canonical N-row header layout resolver shared by every header renderer
 * and both Canvas editors (ADR-091).
 *
 * Replaces hardcoded 3-row (`row1`/`row2`/`row3`) assumptions with a
 * data-driven model supporting 1-row, 2-row, 3-row, and arbitrary 4+ row
 * headers. Preserves backward compatibility with legacy `header_rows`
 * (`row1`/`row2`/`row3`) and flat `header_order` payloads, and tracks
 * displaced items so switching header skins never silently drops data.
 */
final class HeaderLayoutResolver
{
    /** @var array<string, string> */
    public const ELEMENT_LABELS = [
        'topbar_msgs'   => 'متن و لینک‌های نوار بالا',
        'topbar_social' => 'شبکه‌های اجتماعی نوار بالا',
        'corp_login'    => 'ورود مشتریان',
        'corp_lang'     => 'سوییچ زبان (FA | EN)',
        'burger'        => 'منوی همبرگری (موبایل)',
        'logo'          => 'لوگو / برند',
        'search'        => 'جستجو',
        'social'        => 'شبکه‌های اجتماعی',
        'phone'         => 'شماره تماس',
        'account'       => 'ورود / حساب کاربری',
        'wishlist'      => 'علاقه‌مندی‌ها',
        'cart'          => 'سبد خرید',
        'dark_toggle'   => 'دکمه تغییر حالت تاریک',
        'category'      => 'دکمه دسته‌بندی کالاها',
        'menu'          => 'منوی ناوبری',
        'cta2'          => 'دکمه دوم / ورود',
        'cta'           => 'دکمه اقدام (CTA)',
    ];

    /**
     * Canonical layout definitions keyed by style slug/skin.
     * Any custom skin may supply its own `rows` array (N rows) with zero
     * changes to this resolver or the editor UI.
     *
     * @return array<string, array{rows: list<array{id: string, title: string, hint: string, default_items: list<string>}>, supported_elements: list<string>, fallback_row: string, legacy_map: array<string, string>}>
     */
    public static function definitions(): array
    {
        $singleRow = [
            'rows' => [
                [
                    'id' => 'main',
                    'title' => 'ردیف اصلی هدر',
                    'hint' => 'Main',
                    'default_items' => ['logo', 'menu', 'search', 'social', 'phone', 'cta2', 'cta', 'wishlist', 'cart', 'account', 'dark_toggle', 'burger'],
                ],
            ],
            'supported_elements' => ['logo', 'menu', 'search', 'social', 'phone', 'cta2', 'cta', 'wishlist', 'cart', 'account', 'dark_toggle', 'burger'],
            'fallback_row' => 'main',
            'legacy_map' => [
                'row1' => 'main',
                'row2' => 'main',
                'row3' => 'main',
                'topbar' => 'main',
                'nav' => 'main',
            ],
        ];

        $twoRow = [
            'rows' => [
                [
                    'id' => 'topbar',
                    'title' => 'سطر اول — نوار اطلاع‌رسانی (بالا)',
                    'hint' => 'Topbar',
                    'default_items' => ['topbar_msgs', 'topbar_social'],
                ],
                [
                    'id' => 'main',
                    'title' => 'سطر دوم — ردیف اصلی هدر',
                    'hint' => 'Main',
                    'default_items' => ['burger', 'logo', 'menu', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'cta2', 'cta'],
                ],
            ],
            'supported_elements' => ['topbar_msgs', 'topbar_social', 'burger', 'logo', 'menu', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'cta2', 'cta'],
            'fallback_row' => 'main',
            'legacy_map' => [
                'row1' => 'topbar',
                'row2' => 'main',
                'row3' => 'main',
                'nav' => 'main',
            ],
        ];

        $threeRowStorefront = [
            'rows' => [
                [
                    'id' => 'row1',
                    'title' => 'سطر اول — نوار اطلاع‌رسانی (بالا)',
                    'hint' => 'Topbar',
                    'default_items' => ['topbar_msgs', 'topbar_social'],
                ],
                [
                    'id' => 'row2',
                    'title' => 'سطر دوم — ردیف اصلی هدر',
                    'hint' => 'Main',
                    'default_items' => ['burger', 'logo', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle'],
                ],
                [
                    'id' => 'row3',
                    'title' => 'سطر سوم — ردیف ناوبری و منو',
                    'hint' => 'Nav',
                    'default_items' => ['category', 'menu', 'cta2', 'cta'],
                ],
            ],
            'supported_elements' => ['topbar_msgs', 'topbar_social', 'burger', 'logo', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'category', 'menu', 'cta2', 'cta'],
            'fallback_row' => 'row2',
            'legacy_map' => [
                'topbar' => 'row1',
                'main' => 'row2',
                'nav' => 'row3',
            ],
        ];

        $threeRowCorporate = $threeRowStorefront;
        $threeRowCorporate['rows'][0]['default_items'] = ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'];
        $threeRowCorporate['rows'][1]['default_items'] = ['logo', 'menu', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'cta2', 'cta', 'burger'];
        $threeRowCorporate['rows'][2]['default_items'] = [];
        $threeRowCorporate['supported_elements'] = array_values(array_diff($threeRowCorporate['supported_elements'], ['category']));
        $threeRowCorporate['supported_elements'][] = 'social';
        $threeRowCorporate['supported_elements'][] = 'corp_login';
        $threeRowCorporate['supported_elements'][] = 'corp_lang';

        return [
            'default' => $singleRow,
            'glass_nimbus' => $singleRow,
            'curved' => $twoRow,
            'header-curved' => $twoRow,
            'header_curved' => $twoRow,
            'header-salimi-mega' => $twoRow,
            'salimi_mega' => $twoRow,
            'header-promo-two-tier' => $twoRow,
            'sanobar_net' => $twoRow,
            'header-sanobar-net' => $twoRow,
            'header_sanobar_net' => $twoRow,
            'storefront_v1' => $threeRowStorefront,
            'header-storefront-v1' => $threeRowStorefront,
            'corporate_v1' => $threeRowCorporate,
            'header-corporate-v1' => $threeRowCorporate,
            'header_corporate_v1' => $threeRowCorporate,
            'corporate-v1' => $threeRowCorporate,
        ];
    }

    /**
     * Resolve the active layout definition for a header block's props.
     *
     * @return array{skin_key: string, rows: list<array{id: string, title: string, hint: string, default_items: list<string>}>, supported_elements: list<string>, fallback_row: string, legacy_map: array<string, string>}
     */
    public static function definitionForProps(array $props): array
    {
        $defs = self::definitions();
        $candidates = [];
        foreach (['_preset_slug', 'preset_slug', 'header_skin'] as $k) {
            $v = $props[$k] ?? '';
            if (is_scalar($v)) {
                $norm = strtolower(trim((string) $v));
                if ($norm !== '') {
                    $candidates[] = $norm;
                }
            }
        }

        // Check catalog metadata first if a style declares its own layout_rows.
        $catalog = HeaderStyleCatalog::styles();
        foreach ($candidates as $key) {
            if (isset($defs[$key])) {
                return ['skin_key' => $key] + $defs[$key];
            }
            foreach ($catalog as $styleKey => $styleDef) {
                $slug = strtolower(trim((string) ($styleDef['asset_slug'] ?? '')));
                $preset = strtolower(trim((string) ($styleDef['preset_slug'] ?? '')));
                if ($key === strtolower($styleKey) || ($slug !== '' && $key === $slug) || ($preset !== '' && $key === $preset)) {
                    if (is_array($styleDef['layout_rows'] ?? null) && $styleDef['layout_rows'] !== []) {
                        $rows = $styleDef['layout_rows'];
                        $supported = is_array($styleDef['supported_elements'] ?? null) && $styleDef['supported_elements'] !== []
                            ? array_values(array_map('strval', $styleDef['supported_elements']))
                            : array_values(array_unique(array_merge(...array_map(fn (array $r): array => $r['default_items'] ?? [], $rows))));
                        return [
                            'skin_key' => $key,
                            'rows' => $rows,
                            'supported_elements' => $supported,
                            'fallback_row' => (string) ($rows[0]['id'] ?? 'main'),
                            'legacy_map' => is_array($styleDef['legacy_row_map'] ?? null) ? $styleDef['legacy_row_map'] : [],
                        ];
                    }
                    $renderSkin = strtolower(trim((string) ($styleDef['render_skin'] ?? 'default')));
                    if (isset($defs[$renderSkin])) {
                        return ['skin_key' => $key] + $defs[$renderSkin];
                    }
                }
            }
        }

        return ['skin_key' => 'default'] + $defs['default'];
    }

    /**
     * Normalize N-row `header_rows` (with legacy `row1`/`row2`/`row3` and flat
     * `header_order` fallback) against either the active skin's definition or
     * an explicit custom layout definition (supporting 1, 2, 3, 4+ rows).
     *
     * @param  array<string, mixed>|null  $layoutDefinition
     * @return array{
     *     skin_key: string,
     *     rows: array<string, list<string>>,
     *     row_meta: list<array{id: string, title: string, hint: string, items: list<string>}>,
     *     displaced: list<string>,
     *     flat_order: list<string>,
     *     is_custom_row2: bool
     * }
     */
    public static function resolve(array $props, ?array $layoutDefinition = null): array
    {
        $def = $layoutDefinition ?? self::definitionForProps($props);
        $rowDefs = is_array($def['rows'] ?? null) ? $def['rows'] : [];
        $validRowIds = array_map(fn (array $r): string => (string) $r['id'], $rowDefs);
        $supported = array_values(array_unique(array_map('strval', $def['supported_elements'] ?? array_keys(self::ELEMENT_LABELS))));
        $supportedSet = array_flip($supported);
        $fallbackRow = in_array((string) ($def['fallback_row'] ?? ''), $validRowIds, true)
            ? (string) $def['fallback_row']
            : ($validRowIds[0] ?? 'main');
        $legacyMap = is_array($def['legacy_map'] ?? null) ? $def['legacy_map'] : [];

        $defaultRowOf = [];
        foreach ($rowDefs as $rowDef) {
            foreach (($rowDef['default_items'] ?? []) as $key) {
                $defaultRowOf[(string) $key] = (string) $rowDef['id'];
            }
        }

        $rows = [];
        foreach ($validRowIds as $rowId) {
            $rows[$rowId] = [];
        }
        $seen = [];
        $displaced = [];

        $rawRows = $props['header_rows'] ?? null;
        if (is_string($rawRows)) {
            $decoded = json_decode($rawRows, true);
            $rawRows = is_array($decoded) ? $decoded : null;
        }

        $hasStoredRows = is_array($rawRows) && $rawRows !== [];
        if ($hasStoredRows) {
            // Pass 1: exact matching row IDs first so explicit placements win.
            foreach ($validRowIds as $rowId) {
                $list = is_array($rawRows[$rowId] ?? null) ? $rawRows[$rowId] : [];
                foreach ($list as $rawKey) {
                    if (! is_scalar($rawKey)) {
                        continue;
                    }
                    $key = trim((string) $rawKey);
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    if (isset($supportedSet[$key])) {
                        $rows[$rowId][] = $key;
                    } else {
                        $displaced[] = $key;
                    }
                }
            }

            // Pass 2: legacy/removed row IDs (e.g. switching 3-row -> 2-row or 1-row).
            // Never silently drop any key: map via legacy_map when supported, else
            // surface in `displaced`.
            foreach ($rawRows as $rawRowId => $list) {
                if (! is_string($rawRowId) || in_array($rawRowId, $validRowIds, true) || ! is_array($list)) {
                    continue;
                }
                $mappedRow = $legacyMap[$rawRowId] ?? null;
                foreach ($list as $rawKey) {
                    if (! is_scalar($rawKey)) {
                        continue;
                    }
                    $key = trim((string) $rawKey);
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    if ($mappedRow !== null && isset($rows[$mappedRow]) && isset($supportedSet[$key])) {
                        $rows[$mappedRow][] = $key;
                    } else {
                        $displaced[] = $key;
                    }
                }
            }
        } else {
            // Flat `header_order` fallback for older templates.
            $order = $props['header_order'] ?? null;
            if (is_string($order)) {
                $decodedOrder = json_decode($order, true);
                $order = is_array($decodedOrder) ? $decodedOrder : [];
            }
            if (is_array($order)) {
                foreach ($order as $rawKey) {
                    if (! is_scalar($rawKey)) {
                        continue;
                    }
                    $key = trim((string) $rawKey);
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    if (isset($supportedSet[$key])) {
                        $targetRow = $defaultRowOf[$key] ?? $fallbackRow;
                        $rows[$targetRow][] = $key;
                    } else {
                        $displaced[] = $key;
                    }
                }
            }
        }

        // Ensure every supported element of the active layout is always present
        // (positioning never hides a capability).
        foreach ($rowDefs as $rowDef) {
            $rowId = (string) $rowDef['id'];
            foreach (($rowDef['default_items'] ?? []) as $key) {
                $k = (string) $key;
                if (! isset($seen[$k]) && isset($supportedSet[$k])) {
                    $rows[$rowId][] = $k;
                    $seen[$k] = true;
                }
            }
        }

        $rowMeta = [];
        $flatOrder = [];
        foreach ($rowDefs as $rowDef) {
            $rowId = (string) $rowDef['id'];
            $items = $rows[$rowId] ?? [];
            $rowMeta[] = [
                'id' => $rowId,
                'title' => (string) ($rowDef['title'] ?? $rowId),
                'hint' => (string) ($rowDef['hint'] ?? ''),
                'items' => $items,
            ];
            foreach ($items as $k) {
                $flatOrder[] = $k;
            }
        }
        foreach ($displaced as $k) {
            $flatOrder[] = $k;
        }

        $row2Standard = ['burger', 'logo', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle'];
        $row2 = $rows['row2'] ?? ($rows['main'] ?? []);
        $isCustomRow2 = isset($rows['row2']) && (
            array_diff($row2, $row2Standard) !== []
            || ! in_array('logo', $row2, true)
            || ! in_array('search', $row2, true)
        );

        return [
            'skin_key' => (string) ($def['skin_key'] ?? 'default'),
            'rows' => $rows,
            'row_meta' => $rowMeta,
            'displaced' => $displaced,
            'flat_order' => $flatOrder,
            'is_custom_row2' => $isCustomRow2,
        ];
    }

    /**
     * Metadata payload for Canvas editors so JS drag-and-drop never hardcodes
     * row counts or row IDs.
     *
     * @return array{labels: array<string, string>, definitions: array<string, mixed>}
     */
    public static function editorPayload(): array
    {
        return [
            'labels' => self::ELEMENT_LABELS,
            'definitions' => self::definitions(),
        ];
    }
}
