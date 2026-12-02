<?php

namespace App\Services\ThemeBuilder;

use App\Models\Theme;
use SaaSPlatform\ThemeRuntime\Canvas\AssetChangeDiff;
use SaaSPlatform\ThemeRuntime\Canvas\PersianChangeNarrator;

/**
 * Phase 2 (Axis 1, part B) — snapshot + diff for a Theme Builder save.
 *
 * The diff engine and the Persian narrator are the shared theme-runtime ones
 * (the same code the Canvas asset ledger uses), so a theme change is narrated
 * exactly like an asset change: plain sentence, old value, new value.
 */
class ThemeChangeDiffer
{
    public function __construct(
        private readonly AssetChangeDiff $differ,
        private readonly PersianChangeNarrator $narrator,
    ) {}

    /**
     * The render-affecting state of a theme. Deliberately excludes catalog and
     * pointer columns (status, current_release_id, thumbnail, ...) — those are
     * not content, and diffing them would fabricate a change on every publish.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Theme $theme): array
    {
        return [
            'header_blocks'   => $theme->header_blocks ?? [],
            'footer_blocks'   => $theme->footer_blocks ?? [],
            'header_variants' => $theme->getHeaderVariants(),
            'footer_variants' => $theme->getFooterVariants(),
            'pages'           => $theme->pages ?? [],
            'global_styles'   => $theme->global_styles ?? [],
            'settings'        => $theme->settings ?? [],
        ];
    }

    /**
     * @return array<int, array{path: string, kind: string, old: mixed, new: mixed}>
     */
    public function diff(array $before, array $after): array
    {
        return $this->differ->diff($before, $after);
    }

    /**
     * @param array<int, array{path: string, kind: string, old: mixed, new: mixed}> $items
     * @param array<string, mixed> $after
     */
    public function narrate(array $items, string $themeName, array $after): string
    {
        $sentences = $this->narrator->narrate($items, 'theme', $themeName, $after);

        return $sentences === [] ? 'تغییرات در قالب «' . $themeName . '»' : implode('؛ ', $sentences);
    }

    /**
     * Short Persian label for one leaf, used by `theme_change_items`.
     *
     * @param array{path: string, kind: string, old: mixed, new: mixed} $item
     */
    public function label(array $item, string $themeName, array $after): string
    {
        return $this->narrator->sentence($item, 'theme', $themeName, $after) ?? $item['path'];
    }
}
