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

        $slug = 'header-corporate-v1';
        $props = array_replace(SharedHeaderSchema::defaultProps('corporate_v1'), [
            'header_skin' => 'corporate_v1',
            '_preset_slug' => $slug,
            'custom_render_mode' => 'canonical',
            'custom_html' => '',
        ]);

        $block = [
            'id' => 'hdr_corporate_v1_01',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $now = now();
        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => $slug],
            [
                'title' => 'هدر شرکتی شماره ۱ — پارس نوین',
                'description' => 'هدر شرکتی راست‌چین با نوار تماس، منوی مگامنو چهارخدمتی، جستجوی پیشنهادی و منوی کشویی موبایل',
                'is_active' => true,
                'blocks' => json_encode([$block], JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        // Idempotent refresh migration; down intentionally leaves preset intact.
    }
};
