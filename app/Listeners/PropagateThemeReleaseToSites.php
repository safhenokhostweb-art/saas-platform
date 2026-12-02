<?php

namespace App\Listeners;

use App\Events\ThemeReleasePublished;
use App\Helpers\Jalali;
use App\Models\Site;
use App\Models\SiteUpdate;
use App\Models\ThemeAssignment;
use App\Models\ThemeFleetUpdate;
use App\Models\ThemeLicense;
use Illuminate\Support\Facades\Log;

/**
 * Phase 2 (Axis 1, part B) — surface a new theme release to every site that
 * runs that theme.
 *
 * Two customer-facing records are created per affected site:
 *  - `site_updates`: the human-readable changelog row the site owner sees in
 *    their "site updates" form (Persian summary + Jalali date);
 *  - `theme_fleet_updates`: the pending upgrade queue entry the fleet
 *    upgrader consumes. Applying it later goes through the existing 3-way
 *    merge gateway (`ThemeFleetUpgradeService::dispatchUpgrade`), which is
 *    what preserves the customer's own edits during the update.
 *
 * Idempotent by construction: `firstOrCreate` on (site, release) pairs, so a
 * retried event or a double dispatch never duplicates a customer's feed.
 */
class PropagateThemeReleaseToSites
{
    public function handle(ThemeReleasePublished $event): void
    {
        $theme = $event->theme;
        $release = $event->release;

        try {
            $siteIds = Site::query()
                ->where('theme_id', $theme->id)
                ->pluck('id')
                ->merge(
                    ThemeAssignment::query()
                        ->where('theme_id', $theme->id)
                        ->pluck('site_id')
                )
                ->merge(
                    ThemeLicense::query()
                        ->where('theme_id', $theme->id)
                        ->pluck('site_id')
                )
                ->filter()
                ->unique()
                ->values();

            if ($siteIds->isEmpty()) {
                return;
            }

            $sites = Site::query()->whereIn('id', $siteIds)->get();
            $summary = (string) ($event->changeSet?->summary_fa ?: $release->changelog ?: 'به‌روزرسانی قالب');
            $versionLabel = $release->version;

            foreach ($sites as $site) {
                $fromReleaseId = ThemeAssignment::query()
                    ->where('site_id', $site->id)
                    ->where('theme_id', $theme->id)
                    ->where('status', ThemeAssignment::STATUS_ASSIGNED)
                    ->latest('id')
                    ->value('theme_release_id')
                    ?? ThemeLicense::query()
                        ->where('site_id', $site->id)
                        ->where('theme_id', $theme->id)
                        ->value('installed_release_id');

                if ((int) $fromReleaseId === (int) $release->id) {
                    continue; // already on this release
                }

                SiteUpdate::firstOrCreate(
                    [
                        'site_id' => $site->id,
                        'version' => $versionLabel,
                        'title'   => 'به‌روزرسانی قالب «' . $theme->name . '»',
                    ],
                    [
                        'version_label'  => $versionLabel,
                        'shamsi_date'    => Jalali::formatFa(now()),
                        'release_date'   => now()->toDateString(),
                        'update_type'    => 'improvement',
                        'features'       => $event->changeSet?->diff,
                        'notes'          => $summary,
                        'distributed_at' => now(),
                        'is_published'   => true,
                    ]
                );

                ThemeFleetUpdate::firstOrCreate(
                    [
                        'site_id'        => $site->id,
                        'theme_id'       => $theme->id,
                        'to_release_id'  => $release->id,
                        'update_type'    => ThemeFleetUpdate::TYPE_THEME,
                    ],
                    [
                        'from_release_id'  => $fromReleaseId,
                        'status'           => ThemeFleetUpdate::STATUS_PENDING,
                        'changelog_summary' => $summary,
                        'reconciliation_summary' => [
                            'strategy' => 'three_way_merge',
                            'note'     => 'شخصی‌سازی‌های مشتری هنگام اعمال این به‌روزرسانی حفظ می‌شود.',
                        ],
                    ]
                );
            }
        } catch (\Throwable $e) {
            // Propagation must never break the save/publish transaction that
            // already succeeded — the release is the source of truth, the
            // customer feed can be rebuilt from it.
            Log::warning('Theme release propagation failed', [
                'theme_id'   => $theme->id,
                'release_id' => $release->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
