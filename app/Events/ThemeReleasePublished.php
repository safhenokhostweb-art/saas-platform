<?php

namespace App\Events;

use App\Models\Theme;
use App\Models\ThemeChangeSet;
use App\Models\ThemeRelease;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Phase 2 (Axis 1, part B) — a theme release was created and is now the
 * theme's current release.
 *
 * Dispatched only by `ThemeChangeRecorder` after a save passed the Commercial
 * Quality Gate. The fleet propagation listener is the one subscriber that
 * turns it into customer-facing "site update available" rows.
 */
class ThemeReleasePublished
{
    use Dispatchable;

    public function __construct(
        public readonly Theme $theme,
        public readonly ThemeRelease $release,
        public readonly ?ThemeChangeSet $changeSet = null,
    ) {}
}
