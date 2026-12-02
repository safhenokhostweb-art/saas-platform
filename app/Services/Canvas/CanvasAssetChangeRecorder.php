<?php

namespace App\Services\Canvas;

use App\Models\CanvasAssetChangeLog;
use App\Models\CanvasAssetVersion;
use App\Models\CanvasButtonPack;
use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasIconPack;
use App\Models\CanvasSectionPreset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;

/**
 * Phase 2 (Axis 2) — the single writer of `canvas_asset_change_logs` for
 * platform-side asset edits.
 *
 * Called explicitly right after an asset's `update()` (never from a model
 * observer) so the caller can pass the real source and actor, and so the
 * before-snapshot is taken at a known point. The recorder also promotes the
 * asset's next patch version to current, which is what makes the customer
 * modal's `versions_history` reflect the edit immediately.
 */
class CanvasAssetChangeRecorder
{
    public function __construct(
        private readonly CanvasAssetDiffService $differ,
        private readonly PersianChangeNarrator $narrator,
    ) {}

    /**
     * Canonical, user-visible snapshot of one asset. Timestamps and ids are
     * intentionally excluded (the diff service also ignores them).
     *
     * @return array<string, mixed>
     */
    public function snapshot(Model $asset, string $kind): array
    {
        return match ($kind) {
            AssetRef::KIND_BUTTON_PACK => [
                'title'       => $asset->title,
                'description' => $asset->description,
                'access_type' => $asset->access_type,
                'price'       => $asset->price,
                'is_active'   => (bool) $asset->is_active,
                'presets'     => $this->pluckCollection($asset->presets ?? [], ['slug', 'title', 'css_tokens', 'preview_html', 'sort_order']),
            ],
            AssetRef::KIND_ICON_PACK => [
                'title'       => $asset->title,
                'description' => $asset->description,
                'access_type' => $asset->access_type,
                'price'       => $asset->price,
                'is_active'   => (bool) $asset->is_active,
                'items'       => $this->pluckCollection($asset->items ?? [], ['slug', 'title', 'keywords', 'svg_content', 'view_box', 'sort_order']),
            ],
            AssetRef::KIND_HEADER,
            AssetRef::KIND_FOOTER,
            AssetRef::KIND_SECTION => [
                'title'          => $asset->title,
                'description'    => $asset->description,
                'category_label' => $asset->category_label,
                'preview_image'  => $asset->preview_image,
                'access_type'    => $asset->access_type,
                'price'          => $asset->price,
                'is_active'      => (bool) $asset->is_active,
                'blocks'         => $asset->blocks ?? [],
                'default_config' => $asset->default_config ?? [],
            ],
            AssetRef::KIND_MOTION => [
                'name'            => $asset->name,
                'description'     => $asset->description,
                'access_type'     => $asset->access_type,
                'price'           => $asset->price,
                'current_version' => $asset->current_version,
            ],
            default => $asset->toArray(),
        };
    }

    /**
     * Records a real platform-side edit and returns the log row (null when
     * the save changed nothing user-visible).
     */
    public function record(
        Model $asset,
        string $kind,
        array $before,
        string $source = CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
        ?int $actorId = null,
    ): ?CanvasAssetChangeLog {
        $after = $this->snapshot($asset, $kind);
        $items = $this->differ->diff($before, $after);

        if ($items === []) {
            return null;
        }

        $slug = $this->assetSlug($asset, $kind);
        $title = (string) ($asset->title ?? $asset->name ?? $slug);
        $sentences = $this->narrator->narrate($items, $kind, $title, $after);
        $summary = $sentences === [] ? 'تغییر در ' . $title : implode('؛ ', $sentences);

        [$from, $to] = $this->bumpVersion($asset, $kind, $summary, $actorId);

        return $this->persist($kind, $slug, $from, $to, $source, $actorId, $items, $summary);
    }

    /**
     * Records a change that did not originate from an admin asset edit
     * (theme update push, site editor) and therefore must not bump the
     * asset's platform version. Version identity is supplied by the caller.
     *
     * @param array<int, array{path: string, kind: string, old: mixed, new: mixed}> $items
     */
    public function recordExternal(
        string $kind,
        string $slug,
        string $title,
        array $items,
        string $source,
        ?int $actorId = null,
        ?string $versionFrom = null,
        ?string $versionTo = null,
    ): ?CanvasAssetChangeLog {
        if ($items === []) {
            return null;
        }

        $sentences = $this->narrator->narrate($items, $kind, $title);
        $summary = $sentences === [] ? 'تغییر در ' . $title : implode('؛ ', $sentences);

        return $this->persist($kind, $slug, $versionFrom, $versionTo, $source, $actorId, $items, $summary);
    }

    /**
     * Records an external before/after pair directly (used by the theme
     * update bridge, which has both snapshots but no Eloquent asset row).
     */
    public function recordSnapshots(
        string $kind,
        string $slug,
        string $title,
        array $before,
        array $after,
        string $source,
        ?int $actorId = null,
        ?string $versionFrom = null,
        ?string $versionTo = null,
    ): ?CanvasAssetChangeLog {
        return $this->recordExternal(
            $kind,
            $slug,
            $title,
            $this->differ->diff($before, $after),
            $source,
            $actorId,
            $versionFrom,
            $versionTo,
        );
    }

    /**
     * @param array<int, array{path: string, kind: string, old: mixed, new: mixed}> $items
     */
    private function persist(
        string $kind,
        string $slug,
        ?string $from,
        ?string $to,
        string $source,
        ?int $actorId,
        array $items,
        string $summary,
    ): CanvasAssetChangeLog {
        $occurredAt = Carbon::now();
        $fingerprint = sha1(implode('|', [
            $kind,
            $slug,
            $source,
            (string) $to,
            $occurredAt->format('Y-m-d H:i:s.u'),
            json_encode($items, JSON_UNESCAPED_UNICODE),
        ]));

        return CanvasAssetChangeLog::create([
            'asset_kind'   => $kind,
            'asset_slug'   => $slug,
            'version_from' => $from,
            'version_to'   => $to,
            'source'       => $source,
            'actor_id'     => $actorId,
            'changes'      => $items,
            'summary_fa'   => $summary,
            'fingerprint'  => $fingerprint,
            'occurred_at'  => $occurredAt,
        ]);
    }

    /**
     * @return array{0: ?string, 1: ?string} [from, to]
     */
    private function bumpVersion(Model $asset, string $kind, string $summary, ?int $actorId): array
    {
        if (!property_exists($asset, 'current_version') && !array_key_exists('current_version', $asset->getAttributes())) {
            return [null, null];
        }

        $from = (string) ($asset->current_version ?: '1.0.0');
        $to = $this->nextPatch($from);

        DB::transaction(function () use ($asset, $kind, $to, $summary, $actorId) {
            $asset->current_version = $to;
            $asset->saveQuietly();

            $slug = $this->assetSlug($asset, $kind);

            CanvasAssetVersion::where('asset_kind', $kind)
                ->where('asset_slug', $slug)
                ->update(['is_current' => false]);

            CanvasAssetVersion::create([
                'asset_kind'            => $kind,
                'asset_slug'            => $slug,
                'version'               => $to,
                'changelog'             => $summary,
                'is_current'            => true,
                'published_by_admin_id' => $actorId,
                'published_at'          => now(),
            ]);
        });

        return [$from, $to];
    }

    public function nextPatch(string $version): string
    {
        $parts = array_pad(array_map('intval', explode('.', $version)), 3, 0);

        return sprintf('%d.%d.%d', $parts[0], $parts[1], $parts[2] + 1);
    }

    private function assetSlug(Model $asset, string $kind): string
    {
        if ($kind === AssetRef::KIND_MOTION) {
            return (string) ($asset->uuid ?: $asset->slug ?: $asset->id);
        }

        return (string) $asset->slug;
    }

    /**
     * @param iterable<int, Model> $rows
     * @param array<int, string> $fields
     * @return array<int, array<string, mixed>>
     */
    private function pluckCollection(iterable $rows, array $fields): array
    {
        $out = [];

        foreach ($rows as $row) {
            $entry = [];
            foreach ($fields as $field) {
                $entry[$field] = $row->{$field} ?? null;
            }
            $out[] = $entry;
        }

        return $out;
    }
}
