<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $slug = 'header-storefront-v1';
        // ADR-091/092: the preset asset reads the one shared factory content
        // of the storefront skin, so this migration, the package renderer and
        // the Inspector defaults can never drift apart.
        $props = array_replace(SharedHeaderSchema::defaultProps('storefront_v1'), [
            'header_skin' => 'storefront_v1',
            '_preset_slug' => $slug,
            'custom_render_mode' => 'canonical',
            'custom_html' => '',
        ]);

        $block = [
            'id' => 'hdr_storefront_v1_01',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $now = now();
        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => $slug],
            [
                'title' => 'هدر فروشگاهی شماره 1',
                'description' => 'هدر فروشگاهی کامل با نوار اطلاع‌رسانی، جستجوی محصول، سبد خرید، علاقه‌مندی‌ها و مگامنو ۴ ستونه دسته‌بندی کالاها',
                'is_active' => true,
                'blocks' => json_encode([$block], JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('canvas_header_presets')) {
            DB::table('canvas_header_presets')->where('slug', 'header-storefront-v1')->delete();
        }
    }
};
