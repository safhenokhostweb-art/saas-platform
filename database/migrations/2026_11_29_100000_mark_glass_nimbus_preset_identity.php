<?php

use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $preset = CanvasHeaderPreset::query()->where('slug', HeaderSkinPolicy::GLASS_PRESET)->first();
        if ($preset === null) {
            return;
        }

        $changed = false;
        $blocks = $preset->blocks ?? [];
        foreach ($blocks as &$block) {
            if (($block['type'] ?? null) !== 'nav_header'
                || ($block['props']['header_skin'] ?? null) !== 'glass_nimbus') {
                continue;
            }
            $block['props']['_preset_slug'] = HeaderSkinPolicy::GLASS_PRESET;
            $changed = true;
        }
        unset($block);

        if ($changed) {
            $preset->update(['blocks' => $blocks]);
        }

        if (Schema::hasTable('canvas_asset_versions')) {
            CanvasAssetVersion::query()
                ->where('asset_kind', AssetRef::KIND_HEADER)
                ->where('asset_slug', HeaderSkinPolicy::GLASS_PRESET)
                ->where('version', $preset->current_version)
                ->get()
                ->each(function (CanvasAssetVersion $version): void {
                    $summary = $version->snapshot_summary ?? [];
                    $summary['_preset_slug'] = HeaderSkinPolicy::GLASS_PRESET;
                    $version->update(['snapshot_summary' => $summary]);
                });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $preset = CanvasHeaderPreset::query()->where('slug', HeaderSkinPolicy::GLASS_PRESET)->first();
        if ($preset === null) {
            return;
        }

        $blocks = $preset->blocks ?? [];
        foreach ($blocks as &$block) {
            if (($block['type'] ?? null) === 'nav_header') {
                unset($block['props']['_preset_slug']);
            }
        }
        unset($block);
        $preset->update(['blocks' => $blocks]);

        if (Schema::hasTable('canvas_asset_versions')) {
            CanvasAssetVersion::query()
                ->where('asset_kind', AssetRef::KIND_HEADER)
                ->where('asset_slug', HeaderSkinPolicy::GLASS_PRESET)
                ->where('version', $preset->current_version)
                ->get()
                ->each(function (CanvasAssetVersion $version): void {
                    $summary = $version->snapshot_summary ?? [];
                    unset($summary['_preset_slug']);
                    $version->update(['snapshot_summary' => $summary]);
                });
        }
    }
};
