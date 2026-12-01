<?php

namespace App\Support;

use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;

/**
 * Groups the central asset-access catalog for the site assignment panel.
 * The catalog (policy.json) remains the single source of which assets are
 * assignable; this class only turns a governed reference into a stable UI
 * category, so headers, footers, sections and full pages never share one
 * undifferentiated list.
 */
final class AssetAccessCategory
{
    /** @return array{0: string, 1: string} */
    public static function for(string $kind, string $key): array
    {
        if ($kind === AssetRef::KIND_TEMPLATE) {
            $template = TemplateLibrary::documents()[$key] ?? null;

            return match ($template['type'] ?? null) {
                'header' => ['canvas-header', 'هدرها'],
                'footer' => ['canvas-footer', 'فوترها'],
                'section' => ['canvas-section', 'سکشن‌ها'],
                'page' => ['canvas-page', 'صفحات'],
                default => ['canvas-template', 'سایر قالب‌ها'],
            };
        }

        return [$kind, AssetRef::KIND_LABELS[$kind] ?? $kind];
    }
}