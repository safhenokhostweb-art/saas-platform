<?php

use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

/**
 * ADR-091 (Canvas Asset Production Standard) — Automatic Admin Asset
 * Provisioning for the Persian Curved Header ("هدر منحنی", slug `header-curved`).
 *
 * Idempotent: creates `header-curved` if absent and preserves admin-managed
 * fields (access_type, price, is_active, sort_order, customized blocks) on re-run.
 */
return new class extends Migration
{
    private const SLUG = HeaderSkinPolicy::CURVED_PRESET;

    private const VERSION = '1.3.0';

    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $preset = CanvasHeaderPreset::query()->firstOrNew(['slug' => self::SLUG]);

        $preset->fill([
            'title' => $preset->title ?: 'هدر منحنی',
            'description' => $preset->description ?: 'هدر سه‌ردیفه منحنی با نوار بالایی، بال‌های کپسولی سفید، مدالیون منحنی مرکزی، نشانگر «ارسال روز» و نوار منوی رنگی دوطرفه — بر پایهٔ یکپارچه nav_header (ADR-091).',
            'category_label' => $preset->category_label ?: 'ناوبری مدرن',
            'access_type' => $preset->access_type ?: 'paid',
            'price' => $preset->exists ? (int) $preset->price : 490000,
            'current_version' => $preset->current_version ?: self::VERSION,
            'is_active' => $preset->exists ? (bool) $preset->is_active : true,
            'sort_order' => $preset->exists ? (int) $preset->sort_order : 11,
        ]);

        if (empty($preset->blocks) || ! is_array($preset->blocks)) {
            $preset->blocks = [
                [
                    'id' => 'hdr_curved_default',
                    'type' => 'nav_header',
                    'props' => SharedHeaderSchema::defaultProps('curved'),
                ],
            ];
        }

        $preset->save();

        if (Schema::hasTable('canvas_asset_versions')) {
            $versionKey = [
                'asset_kind' => AssetRef::KIND_HEADER,
                'asset_slug' => self::SLUG,
                'version' => $preset->current_version ?: self::VERSION,
            ];
            $existingSummary = CanvasAssetVersion::query()->where($versionKey)->first()?->snapshot_summary;
            $existingSummary = is_array($existingSummary) ? $existingSummary : [];

            CanvasAssetVersion::query()->updateOrCreate(
                $versionKey,
                [
                    'changelog' => 'ثبت قالب «هدر منحنی» در مدیریت دارایی‌های Canvas (پوستهٔ header_skin = curved, block_type = nav_header).',
                    'snapshot_summary' => array_merge($existingSummary, [
                        'name' => $preset->title,
                        'block_type' => 'nav_header',
                        'header_skin' => 'curved',
                        '_preset_slug' => self::SLUG,
                        'access_type' => $preset->access_type ?: 'paid',
                        'price' => (int) ($preset->price ?? 490000),
                        'version' => $preset->current_version ?: self::VERSION,
                    ]),
                    'published_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        CanvasHeaderPreset::query()->where('slug', self::SLUG)->delete();

        if (Schema::hasTable('canvas_asset_versions')) {
            CanvasAssetVersion::query()
                ->where('asset_kind', AssetRef::KIND_HEADER)
                ->where('asset_slug', self::SLUG)
                ->where('version', self::VERSION)
                ->delete();
        }
    }
};
