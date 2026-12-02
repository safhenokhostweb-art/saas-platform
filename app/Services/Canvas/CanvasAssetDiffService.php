<?php

namespace App\Services\Canvas;

use SaaSPlatform\ThemeRuntime\Canvas\AssetChangeDiff;

/**
 * Phase 2 (Axis 2) — SaaS-side name for the shared diff engine.
 *
 * The engine itself lives in theme-runtime (`AssetChangeDiff`) so the
 * platform and every tenant site produce byte-identical diffs for the same
 * save. This subclass exists only so existing SaaS references and DI hints
 * keep working; it adds no behaviour of its own.
 */
class CanvasAssetDiffService extends AssetChangeDiff
{
}
