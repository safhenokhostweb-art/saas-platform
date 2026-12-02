<?php

namespace App\Services\ThemeBuilder;

use App\Events\ThemeReleasePublished;
use App\Models\Theme;
use App\Models\ThemeChangeItem;
use App\Models\ThemeChangeSet;
use App\Services\ThemeBuilder\QualityGate\ThemeQualityGateFailedException;
use Illuminate\Support\Facades\Log;

/**
 * Phase 2 (Axis 1, part B) — records every real Theme Builder save and, when
 * the Commercial Quality Gate accepts it, auto-publishes the next patch and
 * announces it to every site running that theme.
 *
 * The contract, exactly as the product requires:
 *  - no real change → no change set, no release (a save that writes identical
 *    content must never bump the version);
 *  - real change + gate passes → next patch release, change set `published`,
 *    `ThemeReleasePublished` dispatched (the fleet propagation listener turns
 *    it into `site_updates` + `theme_fleet_updates` rows);
 *  - real change + gate refuses → no release, change set stays `draft` with
 *    the gate's reason, and the theme is never silently promoted.
 */
class ThemeChangeRecorder
{
    public function __construct(
        private readonly ThemeChangeDiffer $differ,
        private readonly ThemeBuilderService $builder,
    ) {}

    /**
     * Must be called BEFORE the caller mutates/persists the theme.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Theme $theme): array
    {
        return $this->differ->snapshot($theme);
    }

    /**
     * @param array<string, mixed> $before snapshot taken before the save
     */
    public function record(
        Theme $theme,
        array $before,
        string $source,
        ?int $actorId = null,
        ?string $summaryOverride = null,
    ): ?ThemeChangeSet {
        $theme = $theme->fresh() ?? $theme;
        $after = $this->differ->snapshot($theme);
        $items = $this->differ->diff($before, $after);

        if ($items === []) {
            return null;
        }

        $themeName = (string) ($theme->name ?: $theme->slug ?: ('#' . $theme->id));
        $summary = $summaryOverride ?: $this->differ->narrate($items, $themeName, $after);

        $changeSet = ThemeChangeSet::create([
            'theme_id'     => $theme->id,
            'version_from' => $theme->releases()->orderByDesc('id')->value('version'),
            'status'       => ThemeChangeSet::STATUS_PENDING,
            'source'       => $source,
            'summary_fa'   => $summary,
            'diff'         => $items,
            'change_count' => count($items),
            'created_by'   => $actorId,
        ]);

        foreach ($items as $item) {
            ThemeChangeItem::create([
                'change_set_id' => $changeSet->id,
                'path'          => (string) $item['path'],
                'kind'          => (string) $item['kind'],
                'old_value'     => $item['old'],
                'new_value'     => $item['new'],
                'label_fa'      => mb_substr($this->differ->label($item, $themeName, $after), 0, 191),
            ]);
        }

        return $this->autoPublish($changeSet, $theme, $actorId);
    }

    private function autoPublish(ThemeChangeSet $changeSet, Theme $theme, ?int $actorId): ThemeChangeSet
    {
        try {
            $published = $this->builder->publish(
                $theme->fresh(),
                null,
                $changeSet->summary_fa ?: 'تغییرات ویرایشگر Canvas',
                $changeSet->summary_fa,
                $actorId
            );

            $release = $published->currentRelease()->first();

            $changeSet->update([
                'status'         => ThemeChangeSet::STATUS_PUBLISHED,
                'version_to'     => $release?->version,
                'release_id'     => $release?->id,
                'published_at'   => now(),
                'failure_reason' => null,
            ]);

            if ($release) {
                event(new ThemeReleasePublished($published, $release, $changeSet));
            }

            return $changeSet->fresh();
        } catch (ThemeQualityGateFailedException $e) {
            // The gate is the authority: nothing is released, the change set
            // stays a draft, and the admin gets the exact blocking codes.
            $codes = array_map(
                fn (array $failure) => (string) ($failure['code'] ?? 'unknown'),
                $e->report->blockingFailures()
            );

            $changeSet->update([
                'status'         => ThemeChangeSet::STATUS_DRAFT,
                'failure_reason' => 'انتشار خودکار متوقف شد؛ گیت کیفیت موارد زیر را رد کرد: ' . implode(', ', $codes),
                'gate_report_id' => $e->report->id ?? null,
            ]);

            return $changeSet->fresh();
        } catch (\Throwable $e) {
            Log::warning('Theme auto-publish failed', [
                'theme_id'    => $theme->id,
                'change_set'  => $changeSet->id,
                'error'       => $e->getMessage(),
            ]);

            $changeSet->update([
                'status'         => ThemeChangeSet::STATUS_DRAFT,
                'failure_reason' => 'انتشار خودکار انجام نشد: ' . $e->getMessage(),
            ]);

            return $changeSet->fresh();
        }
    }
}
