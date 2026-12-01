<?php

use App\Models\CanvasAssetVersion;
use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasSectionPreset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;

/**
 * Band 3 & Band 4 (ADR-091):
 * 1. Idempotently distributes all 53 TemplateLibrary items into their
 *    specialized Canvas Asset tables so each item lives in its proper tab:
 *      - header  → canvas_header_presets  (تب قالب‌های هدر)
 *      - footer  → canvas_footer_presets  (تب قالب‌های فوتر)
 *      - section / page / hero / others → canvas_section_presets (تب سکشن‌ها)
 *    Existing admin-controlled fields (access_type, price, discount_price,
 *    is_active, sort_order, blocks) are strictly preserved on re-run.
 * 2. Ensures no library template stays in `platform_asset_policies` with
 *    `locked_display = 'teaser'` (e.g. template:auth-solar-industrial), so
 *    ungranted templates never appear as "قفل است" in customer Canvas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hasHeaders = Schema::hasTable('canvas_header_presets');
        $hasFooters = Schema::hasTable('canvas_footer_presets');
        $hasSections = Schema::hasTable('canvas_section_presets');
        $hasVersions = Schema::hasTable('canvas_asset_versions');

        $sortByKind = [
            AssetRef::KIND_HEADER => 20,
            AssetRef::KIND_FOOTER => 10,
            AssetRef::KIND_SECTION => 10,
        ];

        foreach (TemplateLibrary::list() as $item) {
            $id = (string) ($item['id'] ?? '');
            if (! str_starts_with($id, TemplateLibrary::ID_PREFIX)) {
                continue;
            }

            $slug = substr($id, strlen(TemplateLibrary::ID_PREFIX));
            $type = (string) ($item['type'] ?? 'section');

            [$modelClass, $assetKind, $tableExists] = match ($type) {
                'header' => [CanvasHeaderPreset::class, AssetRef::KIND_HEADER, $hasHeaders],
                'footer' => [CanvasFooterPreset::class, AssetRef::KIND_FOOTER, $hasFooters],
                default => [CanvasSectionPreset::class, AssetRef::KIND_SECTION, $hasSections],
            };

            if (! $tableExists) {
                continue;
            }

            $sortByKind[$assetKind] += 1;
            $categoryLabel = (string) ($item['category_label'] ?? $item['category'] ?? 'عمومی');
            if ($type === 'page' && ! str_starts_with($categoryLabel, 'صفحه')) {
                $categoryLabel = 'صفحه · ' . $categoryLabel;
            }

            $found = TemplateLibrary::find($id);
            $blocks = is_array($found['blocks'] ?? null) ? $found['blocks'] : [];

            $preset = $modelClass::query()->firstOrNew(['slug' => $slug]);
            $isNew = ! $preset->exists;

            $preset->fill([
                'title' => $preset->title ?: (string) ($item['name'] ?? $slug),
                'description' => $preset->description ?: (string) ($item['description'] ?? ''),
                'category_label' => $preset->category_label ?: mb_substr($categoryLabel, 0, 120),
                'preview_image' => $preset->preview_image ?: ($item['thumbnail_url'] ?? null),
                'access_type' => $preset->access_type ?: 'free',
                'price' => $isNew ? 0 : (int) $preset->price,
                'current_version' => $preset->current_version ?: '1.0.0',
                'is_active' => $isNew ? true : (bool) $preset->is_active,
                'sort_order' => $isNew ? $sortByKind[$assetKind] : (int) $preset->sort_order,
            ]);

            if (empty($preset->blocks) || ! is_array($preset->blocks)) {
                $preset->blocks = $blocks;
            }

            $preset->save();

            if ($hasVersions) {
                CanvasAssetVersion::query()->firstOrCreate(
                    [
                        'asset_kind' => $assetKind,
                        'asset_slug' => $slug,
                        'version' => $preset->current_version ?: '1.0.0',
                    ],
                    [
                        'changelog' => 'توزیع خودکار از کتابخانه قالب‌های Canvas در تب تخصصی مربوطه',
                        'published_at' => now(),
                    ]
                );
            }
        }

        if (Schema::hasTable('platform_asset_policies')) {
            DB::table('platform_asset_policies')
                ->where('asset_kind', AssetRef::KIND_TEMPLATE)
                ->where('locked_display', 'teaser')
                ->update(['locked_display' => 'hidden', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $byKind = [
            AssetRef::KIND_HEADER => [],
            AssetRef::KIND_FOOTER => [],
            AssetRef::KIND_SECTION => [],
        ];

        foreach (TemplateLibrary::list() as $item) {
            $id = (string) ($item['id'] ?? '');
            if (! str_starts_with($id, TemplateLibrary::ID_PREFIX)) {
                continue;
            }
            $slug = substr($id, strlen(TemplateLibrary::ID_PREFIX));
            $type = (string) ($item['type'] ?? 'section');
            $kind = match ($type) {
                'header' => AssetRef::KIND_HEADER,
                'footer' => AssetRef::KIND_FOOTER,
                default => AssetRef::KIND_SECTION,
            };
            $byKind[$kind][] = $slug;
        }

        $modelMap = [
            AssetRef::KIND_HEADER => [CanvasHeaderPreset::class, 'canvas_header_presets'],
            AssetRef::KIND_FOOTER => [CanvasFooterPreset::class, 'canvas_footer_presets'],
            AssetRef::KIND_SECTION => [CanvasSectionPreset::class, 'canvas_section_presets'],
        ];

        foreach ($modelMap as $kind => [$modelClass, $table]) {
            if (! Schema::hasTable($table) || empty($byKind[$kind])) {
                continue;
            }
            // Only remove unpriced free default rows seeded by this migration;
            // keep any row that an admin customized with paid pricing.
            $modelClass::query()
                ->whereIn('slug', $byKind[$kind])
                ->where('access_type', 'free')
                ->where('price', 0)
                ->delete();
        }
    }
};
