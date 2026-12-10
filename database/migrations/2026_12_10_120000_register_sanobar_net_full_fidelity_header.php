<?php

use App\Models\CanvasHeaderPreset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) { return; }
        $preset = CanvasHeaderPreset::query()->firstOrNew(['slug' => 'header-sanobar-net']);
        $preset->fill([
            'title' => $preset->title ?: 'هدر صنوبر نت (مگامنو تجاری)',
            'category_label' => $preset->category_label ?: 'ناوبری تجاری',
            'access_type' => $preset->access_type ?: 'free',
            'price' => $preset->exists ? (int) $preset->price : 0,
            'current_version' => $preset->current_version ?: '1.0.0',
            'is_active' => $preset->exists ? (bool) $preset->is_active : true,
            'sort_order' => $preset->exists ? (int) $preset->sort_order : 5,
        ]);
        if (empty($preset->blocks)) {
            $preset->blocks = [[
                'id' => 'hdr_sanobar_net',
                'type' => 'nav_header',
                'props' => [
                    'header_skin' => 'default',
                    '_preset_slug' => 'header-sanobar-net',
                    'logo_text' => 'صنوبر نت',
                    'logo_tagline' => 'نرم‌افزار مدیریت کسب‌وکار',
                    'menu_source' => 'custom_links',
                    'cta_text' => 'شروع رایگان',
                    'bg_color' => '#ffffff',
                    'nav_links' => [['label' => 'محصولات و راهکارها', 'url' => '#', 'mega_columns' => [['title' => 'محصولات', 'items' => [['label' => 'مدیریت مشتریان', 'url' => '/products/crm']]]]]],
                ],
            ]];
        }
        $preset->save();
    }
    public function down(): void
    {
        if (Schema::hasTable('canvas_header_presets')) { CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->delete(); }
    }
};