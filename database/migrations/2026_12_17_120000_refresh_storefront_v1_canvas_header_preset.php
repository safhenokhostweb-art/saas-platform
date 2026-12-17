<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

return new class extends Migration
{
    /**
     * ADR-091/092: the storefront preset was first seeded from a hand-written
     * prop set (invalid `grid` icon, two promo cards, Ctrl K placeholder, no
     * AVIF images). Databases that already ran the registration migration
     * never see those edits, so this follow-up refreshes the same row from
     * the one shared factory content. Idempotent: safe on fresh databases
     * and on databases where the preset was already applied to a site (the
     * preset asset is separate from a site's own header props).
     */
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $slug = 'header-storefront-v1';
        $props = array_replace(SharedHeaderSchema::defaultProps('storefront_v1'), [
            'header_skin' => 'storefront_v1',
            '_preset_slug' => $slug,
            'custom_render_mode' => 'canonical',
            'custom_html' => '',
        ]);

        $now = now();
        $existing = DB::table('canvas_header_presets')->where('slug', $slug)->first();
        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => $slug],
            [
                'title' => 'هدر فروشگاهی شماره 1',
                'description' => 'هدر فروشگاهی کامل با نوار اطلاع‌رسانی، جستجوی محصول، سبد خرید، علاقه‌مندی‌ها و مگامنو ۴ ستونه دسته‌بندی کالاها',
                'is_active' => true,
                'blocks' => json_encode([
                    [
                        'id' => 'hdr_storefront_v1_01',
                        'type' => 'nav_header',
                        'props' => $props,
                    ],
                ], JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
                'created_at' => $existing?->created_at ?? $now,
            ]
        );
    }

    public function down(): void
    {
        // The preset row is owned by the registration migration; nothing to undo.
    }
};
