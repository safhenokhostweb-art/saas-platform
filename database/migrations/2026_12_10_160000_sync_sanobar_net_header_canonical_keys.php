<?php

use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use App\Support\Canvas\SanobarNetHeaderPreset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $preset = CanvasHeaderPreset::query()->where('slug', SanobarNetHeaderPreset::SLUG)->first();
        if (! $preset) {
            $preset = new CanvasHeaderPreset();
            $preset->slug = SanobarNetHeaderPreset::SLUG;
            $preset->title = 'هدر محصولات صنوبر نت (مگامنو تجاری)';
            $preset->category_label = 'ناوبری تجاری';
            $preset->access_type = 'free';
            $preset->price = 0;
            $preset->is_active = true;
            $preset->sort_order = 5;
        }

        $preset->blocks = SanobarNetHeaderPreset::blocks();
        $preset->current_version = SanobarNetHeaderPreset::VERSION;
        $preset->save();

        if (Schema::hasTable('canvas_asset_versions')) {
            CanvasAssetVersion::query()->updateOrCreate([
                'asset_kind' => AssetRef::KIND_HEADER,
                'asset_slug' => SanobarNetHeaderPreset::SLUG,
                'version' => SanobarNetHeaderPreset::VERSION,
            ], [
                'changelog' => 'بازنگاشت به کلیدهای قراردادی HeaderDataResolver: topbar_*، show_search، show_cart، menu_color*؛ اتصال رنگ‌ها به کنترل‌های استاندارد استایل.',
                'snapshot_summary' => [
                    'name' => $preset->title,
                    'block_type' => 'nav_header',
                    'header_skin' => 'default',
                    'access_type' => $preset->access_type ?: 'free',
                    'price' => (int) ($preset->price ?? 0),
                    'version' => SanobarNetHeaderPreset::VERSION,
                ],
                'published_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
    }
};