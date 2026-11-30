<?php

use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;

/**
 * ADR-091 (Canvas Asset Production Standard) — Automatic Admin Asset
 * Provisioning for headers: every header skin the platform ships is a real,
 * manageable row in `canvas_header_presets`, visible on the SaaS admin
 * "قالب‌های هدر" page with an exact Persian name, a unique slug,
 * block_type = nav_header and its own header_skin props.
 *
 * All three rows are idempotent (updateOrCreate / firstOrNew + fill missing
 * fields only, so admin-set access_type/price values are never overwritten):
 *  - header-classic-default  (header_skin = default)       → free
 *  - header-modern           (header_skin = modern)        → free
 *  - header-glass-nimbus     (header_skin = glass_nimbus)  → paid (as seeded)
 */
return new class extends Migration
{
    private const PRESETS = [
        'header-default' => [
            'slug' => 'header-classic-default',
            'title' => 'هدر کلاسیک (پیش‌فرض)',
            'description' => 'هدر پایهٔ nav_header با پوستهٔ default: لوگوی متنی/تصویری، منوی ناوبری، دکمه‌های اقدام و کشوی موبایل — پایهٔ یکسان ADR-091 برای همهٔ پوسته‌های هدر.',
            'category_label' => 'ناوبری پایه',
            'header_skin' => 'default',
            'access_type' => 'free',
            'price' => 0,
            'sort_order' => 1,
            'seedExtras' => [
                'cta_text' => 'شروع کنید',
                'cta_url' => '/contact',
                'cta2_text' => 'ورود',
                'cta2_url' => '/login',
            ],
        ],
        'header-modern' => [
            'slug' => 'header-modern',
            'title' => 'هدر مدرن',
            'description' => 'هدر مدرن (modern) بر پایهٔ nav_header با چیدمان CTA تمام‌رنگی و تاکید بصری سریع — بدون هیچ فیلد اختصاصی قطع‌شده از پایهٔ یکدست.',
            'category_label' => 'ناوبری مدرن',
            'header_skin' => 'modern',
            'access_type' => 'free',
            'price' => 0,
            'sort_order' => 2,
            'seedExtras' => [
                'cta_text' => 'شروع کنید',
                'cta_url' => '/contact',
            ],
        ],
        'header-glass-nimbus' => [
            'slug' => 'header-glass-nimbus',
            'title' => 'هدر شیشه‌ای مدرن',
            'description' => 'هدر شیشه‌ای شناور (Glassmorphic Sticky Header) بر پایهٔ nav_header با افکت بلور، نشان گرادیانی و دکمهٔ CTA گرادیانی — نیازمند مجوز active در site_asset_grants.',
            'category_label' => 'ناوبری مدرن',
            'header_skin' => 'glass_nimbus',
            'access_type' => 'paid',
            'price' => 490000,
            'sort_order' => 10,
            'seedExtras' => [
                'cta_text' => 'شروع کنید',
                'cta_url' => '/register',
                'cta_style' => 'gradient',
                'cta_color_start' => '#e20c35',
                'cta_color_end' => '#c4008d',
            ],
        ],
    ];

    private const NAV_LINKS = [
        ['label' => 'صفحه اصلی', 'url' => '/', 'icon' => 'home'],
        ['label' => 'محصولات', 'url' => '/shop', 'icon' => 'shopping-bag'],
        ['label' => 'تعرفه‌ها', 'url' => '/pricing', 'icon' => 'tag'],
        ['label' => 'وبلاگ', 'url' => '/blog', 'icon' => 'book-open'],
        ['label' => 'تماس با ما', 'url' => '/contact', 'icon' => 'phone'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $version = '1.3.0';

        foreach (self::PRESETS as $presetKey => $definition) {
            $preset = CanvasHeaderPreset::query()->firstOrNew(['slug' => $definition['slug']]);

            // Copy is filled when missing; every admin-controlled field
            // (access_type, price, active state, ordering, blocks) is kept
            // exactly as the owner left it on an existing row.
            $preset->fill([
                'title' => $preset->title ?: $definition['title'],
                'description' => $preset->description ?: $definition['description'],
                'category_label' => $preset->category_label ?: $definition['category_label'],
                'access_type' => $preset->access_type ?: $definition['access_type'],
                'price' => $preset->exists ? (int) $preset->price : (int) $definition['price'],
                'current_version' => $preset->current_version ?: $version,
                'is_active' => $preset->exists ? (bool) $preset->is_active : true,
                'sort_order' => $preset->exists ? (int) $preset->sort_order : (int) $definition['sort_order'],
            ]);

            if (empty($preset->blocks) || ! is_array($preset->blocks)) {
                $preset->blocks = [
                    [
                        'id' => 'hdr_'.preg_replace('/[^a-z0-9]/', '_', str_replace('-', '', $definition['slug'])),
                        'type' => 'nav_header',
                        'props' => array_merge([
                            'header_skin' => $definition['header_skin'],
                            '_preset_slug' => $presetKey,
                            'brand_name' => 'برند شما',
                            'logo_text' => 'برند شما',
                            'logo_url' => '/',
                            'logo_badge_symbol' => '◆',
                            'home_url' => '/',
                            'menu_source' => 'custom_links',
                            'selected_menu_id' => 'primary',
                            'selected_page_ids' => [],
                            'nav_links' => self::NAV_LINKS,
                            'sticky' => true,
                            'asset_version' => $version,
                        ], $definition['seedExtras']),
                    ],
                ];
            }

            $preset->save();

            if (Schema::hasTable('canvas_asset_versions')) {
                $versionKey = [
                    'asset_kind' => AssetRef::KIND_HEADER,
                    'asset_slug' => $definition['slug'],
                    'version' => $preset->current_version ?: $version,
                ];
                $existingSummary = CanvasAssetVersion::query()->where($versionKey)->first()?->snapshot_summary;
                $existingSummary = is_array($existingSummary) ? $existingSummary : [];

                CanvasAssetVersion::query()->updateOrCreate(
                    $versionKey,
                    [
                        'changelog' => 'ثبت قالب «'.$preset->title.'» در مدیریت دارایی‌های Canvas (پوستهٔ header_skin = '.$definition['header_skin'].', block_type = nav_header).',
                        // ADR-088: retain summary keys written by earlier header
                        // migrations (notably _preset_slug, the glass access
                        // identity), so re-registering presets never strips
                        // provenance an installed site depends on.
                        'snapshot_summary' => array_merge($existingSummary, [
                            'name' => $preset->title,
                            'block_type' => 'nav_header',
                            'header_skin' => $definition['header_skin'],
                            'access_type' => $preset->access_type ?: $definition['access_type'],
                            'price' => (int) ($preset->price ?? $definition['price']),
                            'version' => $preset->current_version ?: $version,
                        ]),
                        'published_at' => now(),
                    ]
                );
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        // Only removes rows this migration owns (the two base skins the
        // platform seeded itself); the owner-managed Glass Nimbus preset row
        // predates this migration and stays put.
        CanvasHeaderPreset::query()->whereIn('slug', ['header-classic-default', 'header-modern'])->delete();
        if (Schema::hasTable('canvas_asset_versions')) {
            CanvasAssetVersion::query()
                ->where('asset_kind', AssetRef::KIND_HEADER)
                ->whereIn('asset_slug', ['header-classic-default', 'header-modern'])
                ->where('version', '1.3.0')
                ->delete();
        }
    }
};
