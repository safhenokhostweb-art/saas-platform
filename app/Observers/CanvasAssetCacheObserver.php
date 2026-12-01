<?php

namespace App\Observers;

use App\Models\CanvasButtonPack;
use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasIconPack;
use App\Models\CanvasSectionPreset;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use Illuminate\Database\Eloquent\Model;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;

/**
 * ADR-091: every canvas asset write invalidates the entitlement cache of
 * the sites that hold a grant for it. Renames invalidate BOTH the old and
 * the new key so a moved/renamed asset never leaves a stale grant cached.
 */
class CanvasAssetCacheObserver
{
    public function updating(Model $model): void
    {
        $kind = $this->kindOf($model);
        if ($kind === null) {
            return;
        }

        $staleKeys = [];
        $oldSlug = (string) $model->getOriginal('slug');
        if ($oldSlug !== '' && $oldSlug !== (string) $model->slug) {
            $staleKeys[] = $oldSlug;
        }
        if ($model instanceof MotionGraphic) {
            $oldUuid = (string) $model->getOriginal('uuid');
            if ($oldUuid !== '' && $oldUuid !== (string) $model->uuid) {
                $staleKeys[] = $oldUuid;
            }
        }

        foreach (array_unique($staleKeys) as $key) {
            SiteAssetEntitlementService::bustAssetCache($kind, $key);
        }
    }

    public function saved(Model $model): void
    {
        $this->bust($model);
    }

    public function deleted(Model $model): void
    {
        $this->bust($model);
    }

    private function bust(Model $model): void
    {
        $kind = $this->kindOf($model);
        if ($kind === null) {
            return;
        }

        $keys = [$model->slug];
        if ($model instanceof MotionGraphic) {
            // Canonical grants may be keyed by uuid or slug (and historical
            // rows by a motion: prefix); invalidate every alias.
            $keys = array_merge($keys, [
                $model->uuid,
                $model->slug ? 'motion:' . $model->slug : null,
                $model->uuid ? 'motion:' . $model->uuid : null,
            ]);
        }

        foreach (array_unique(array_filter(array_map('strval', $keys))) as $key) {
            SiteAssetEntitlementService::bustAssetCache($kind, $key);
        }
    }

    private function kindOf(Model $model): ?string
    {
        return match (true) {
            $model instanceof CanvasHeaderPreset => AssetRef::KIND_HEADER,
            $model instanceof CanvasFooterPreset => AssetRef::KIND_FOOTER,
            $model instanceof CanvasSectionPreset => AssetRef::KIND_SECTION,
            $model instanceof CanvasButtonPack => AssetRef::KIND_BUTTON_PACK,
            $model instanceof CanvasIconPack => AssetRef::KIND_ICON_PACK,
            $model instanceof MotionGraphic => AssetRef::KIND_MOTION,
            default => null,
        };
    }
}