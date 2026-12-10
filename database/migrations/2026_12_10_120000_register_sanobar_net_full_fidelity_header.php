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
        if (! Schema::hasTable('canvas_header_presets')) { return; }
        $preset = CanvasHeaderPreset::query()->firstOrNew(['slug' => SanobarNetHeaderPreset::SLUG]);
        $preset->fill([
            'title' => $preset->title ?: 'هدر محصولات صنوبر نت (مگامنو تجاری)',
            'description' => $preset->description ?: 'هدر تجاری nav_header با نوار اطلاعیه، لوگوی متنی و شعار، منوی شش‌تایی، مگامنوی چهارستونه، دکمه‌های ورود و شروع رایگان و کشوی موبایل.',
            'category_label' => $preset->category_label ?: 'ناوبری تجاری',
            'access_type' => $preset->access_type ?: 'free',
            'price' => $preset->exists ? (int) $preset->price : 0,
            'current_version' => $preset->current_version ?: SanobarNetHeaderPreset::VERSION,
            'is_active' => $preset->exists ? (bool) $preset->is_active : true,
            'sort_order' => $preset->exists ? (int) $preset->sort_order : 5,
        ]);
        if (empty($preset->blocks) || ! is_array($preset->blocks)) {
            $preset->blocks = SanobarNetHeaderPreset::blocks();
        }
        $preset->save();
        if (Schema::hasTable('canvas_asset_versions')) {
            $key = ['asset_kind' => AssetRef::KIND_HEADER, 'asset_slug' => SanobarNetHeaderPreset::SLUG, 'version' => $preset->current_version ?: SanobarNetHeaderPreset::VERSION];
            $existing = CanvasAssetVersion::query()->where($key)->first()?->snapshot_summary;
            $existing = is_array($existing) ? $existing : [];
            CanvasAssetVersion::query()->updateOrCreate($key, [
                'changelog' => 'ثبت قالب هدر صنوبر نت بر پایه nav_header با مگامنوی چهارستونه.',
                'snapshot_summary' => array_merge($existing, [
                    'name' => $preset->title,
                    'block_type' => 'nav_header',
                    'header_skin' => 'default',
                    'access_type' => $preset->access_type ?: 'free',
                    'price' => (int) ($preset->price ?? 0),
                    'version' => $preset->current_version ?: SanobarNetHeaderPreset::VERSION,
                ]),
                'published_at' => now(),
            ]);
        }
    }
    public function down(): void
    {
        if (Schema::hasTable('canvas_header_presets')) {
            CanvasHeaderPreset::query()->where('slug', SanobarNetHeaderPreset::SLUG)->delete();
        }
    }
};