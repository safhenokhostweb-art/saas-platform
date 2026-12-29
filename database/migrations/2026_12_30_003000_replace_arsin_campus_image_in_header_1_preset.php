<?php

declare(strict_types=1);

use App\Models\CanvasAssetChangeLog;
use App\Models\CanvasHeaderPreset;
use App\Services\Canvas\CanvasAssetChangeRecorder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;

/**
 * Ensures `header-hdr-shrkty-1` never retains the customer-specific
 * `/images/corporate/arsin-energy-campus.jpg` reference (including after
 * historical migration `2026_12_27_004000`).
 *
 * Uses `CanvasAssetChangeRecorder::record()` as the sole version/changelog
 * owner and never invokes `recordVersion()` alongside it.
 */
return new class extends Migration
{
    private const TARGET_SLUG = 'header-hdr-shrkty-1';
    private const OLD_IMAGE = '/images/corporate/arsin-energy-campus.jpg';
    private const TEAM_IMAGE = '/theme-runtime/library/team-collaboration.webp';
    private const OFFICE_IMAGE = '/theme-runtime/library/office-hero.webp';

    public function up(): void
    {
        if (!Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $preset = CanvasHeaderPreset::query()
            ->where('slug', self::TARGET_SLUG)
            ->first();

        if (!$preset) {
            return;
        }

        $blocks = $preset->blocks;
        if (!is_array($blocks) || !isset($blocks[0]['props']['custom_html']) || !is_string($blocks[0]['props']['custom_html'])) {
            return;
        }

        $originalHtml = $blocks[0]['props']['custom_html'];
        if (!str_contains($originalHtml, 'arsin-energy-campus.jpg')) {
            return;
        }

        $updatedHtml = str_replace(
            [
                '<img src="' . self::OLD_IMAGE . '" alt="مجتمع تحقیق و مهندسی انرژی غرب"',
                '<img src="' . self::OLD_IMAGE . '" alt="عملکرد مالی و چشم‌انداز راهبردی"',
            ],
            [
                '<img src="' . self::TEAM_IMAGE . '" alt="همکاری تیمی و توسعه مهندسی"',
                '<img src="' . self::OFFICE_IMAGE . '" alt="محیط کاری سازمانی و برنامه‌ریزی راهبردی"',
            ],
            $originalHtml
        );

        // Safe fallback if the exact alt text differed in another snapshot.
        $updatedHtml = str_replace(self::OLD_IMAGE, self::OFFICE_IMAGE, $updatedHtml);

        if ($updatedHtml === $originalHtml) {
            return;
        }

        $recorder = app(CanvasAssetChangeRecorder::class);
        $before = $recorder->snapshot($preset, AssetRef::KIND_HEADER);

        $blocks[0]['props']['custom_html'] = $updatedHtml;
        $preset->blocks = $blocks;
        $preset->save();

        // Single canonical versioning & changelog owner (never pair with recordVersion()).
        $recorder->record(
            $preset->fresh(),
            AssetRef::KIND_HEADER,
            $before,
            CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            null
        );
    }

    public function down(): void
    {
        // Intentionally irreversible: must never reintroduce a customer-specific
        // asset reference into a public SaaS preset.
    }
};
