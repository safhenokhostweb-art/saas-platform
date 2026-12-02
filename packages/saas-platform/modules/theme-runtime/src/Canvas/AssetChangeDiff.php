<?php

namespace SaaSPlatform\ThemeRuntime\Canvas;

/**
 * Phase 2 (Axis 2) — structural before/after diff for any Canvas asset.
 *
 * Deliberately model-agnostic: callers hand it two plain arrays (the
 * canonical snapshot shape of one asset kind), and it returns a flat list of
 * leaf changes. Nested block trees, preset lists and icon item lists all work
 * without a per-kind implementation, which is what makes "smallest change"
 * coverage uniform across headers, footers, sections, buttons, icons and
 * motions.
 *
 * Lives in theme-runtime so the platform and every tenant site compute the
 * exact same diff for the exact same edit — the customer changelog is
 * therefore never a different interpretation of the same save.
 */
class AssetChangeDiff
{
    /** Keys that change on every write but are not user-visible content. */
    private const IGNORED_KEYS = [
        'id', 'created_at', 'updated_at', 'deleted_at',
        'published_at', 'is_current', 'theme_release_id',
    ];

    /** Bound on how deep a single diff walk goes (block trees can nest). */
    private const MAX_DEPTH = 12;

    /**
     * @return array<int, array{path: string, kind: string, old: mixed, new: mixed}>
     */
    public function diff(array $before, array $after): array
    {
        $items = [];
        $this->walk($before, $after, '', $items, 0);

        return $items;
    }

    private function walk(mixed $before, mixed $after, string $path, array &$items, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }

        if (is_array($before) && is_array($after)) {
            $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

            foreach ($keys as $key) {
                if (in_array((string) $key, self::IGNORED_KEYS, true)) {
                    continue;
                }

                $childPath = $path === '' ? (string) $key : $path . '.' . $key;

                if (!array_key_exists($key, $before)) {
                    $items[] = ['path' => $childPath, 'kind' => 'added', 'old' => null, 'new' => $after[$key]];
                    continue;
                }

                if (!array_key_exists($key, $after)) {
                    $items[] = ['path' => $childPath, 'kind' => 'removed', 'old' => $before[$key], 'new' => null];
                    continue;
                }

                $this->walk($before[$key], $after[$key], $childPath, $items, $depth + 1);
            }

            return;
        }

        if ($before !== $after) {
            $items[] = ['path' => $path, 'kind' => 'modified', 'old' => $before, 'new' => $after];
        }
    }

    /**
     * A compact, human-readable rendering of any diff value. Arrays (e.g. a
     * whole block node) are summarised by their `type`/`label` rather than
     * dumped, so a Persian sentence never leaks raw JSON.
     */
    public function describeValue(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'فعال' : 'غیرفعال';
        }

        if (is_array($value)) {
            if (isset($value['type']) && is_string($value['type'])) {
                return 'بلوک «' . $value['type'] . '»';
            }

            if (isset($value['label']) && is_string($value['label'])) {
                return (string) $value['label'];
            }

            $count = count($value);

            return $count === 0 ? 'خالی' : $count . ' مورد';
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return 'خالی';
        }

        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '…' : $text;
    }
}
