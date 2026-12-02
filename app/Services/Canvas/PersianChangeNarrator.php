<?php

namespace App\Services\Canvas;

use SaaSPlatform\ThemeRuntime\Canvas\PersianChangeNarrator as RuntimePersianChangeNarrator;

/**
 * Phase 2 (Axis 2) — SaaS-side name for the shared Persian narrator.
 *
 * The sentence templates and field/kind dictionaries live in theme-runtime
 * (`PersianChangeNarrator`) so a platform edit, a theme update push and a
 * site-editor save are all narrated by the exact same code. This subclass
 * adds nothing; it exists for the platform's existing references.
 */
class PersianChangeNarrator extends RuntimePersianChangeNarrator
{
}
