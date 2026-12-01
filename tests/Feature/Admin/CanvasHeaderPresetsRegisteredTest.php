<?php

namespace Tests\Feature\Admin;

use App\Models\CanvasHeaderPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use Tests\TestCase;

/**
 * Architecture directive 2: every header skin the platform ships is a real,
 * manageable row in canvas_header_presets — registered with an exact Persian
 * name, a unique slug, block_type = nav_header and its own header_skin
 * settings — visible on the admin Canvas header presets page, without ever
 * overwriting admin-controlled free/paid status and price.
 */
class CanvasHeaderPresetsRegisteredTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_header_skins_are_registered_as_nav_header_presets(): void
    {
        $this->markTestSkippedIfTableAbsent();

        $expected = [
            'header-classic-default' => ['title' => 'هدر کلاسیک (پیش‌فرض)', 'skin' => 'default', 'access' => 'free'],
            'header-modern' => ['title' => 'هدر مدرن', 'skin' => 'modern', 'access' => 'free'],
            'header-glass-nimbus' => ['title' => 'هدر شیشه‌ای مدرن', 'skin' => 'glass_nimbus', 'access' => null],
            'header-curved' => ['title' => 'هدر منحنی', 'skin' => 'curved', 'access' => null],
        ];

        foreach ($expected as $slug => $meta) {
            $preset = CanvasHeaderPreset::query()->where('slug', $slug)->first();
            $this->assertNotNull($preset, "preset {$slug} is not registered");
            $this->assertSame($meta['title'], $preset->title);

            $blocks = $preset->blocks ?? [];
            $this->assertSame('nav_header', $blocks[0]['type'] ?? null, "{$slug} must be a nav_header block");
            $this->assertSame($meta['skin'], $blocks[0]['props']['header_skin'] ?? null, "{$slug} must carry its own header_skin");

            if ($meta['access'] !== null) {
                $this->assertSame($meta['access'], $preset->access_type, "{$slug} access_type");
            }
        }

        // The Glass Nimbus grant key keeps working off the canonical slug.
        $this->assertSame('header:header-glass-nimbus', HeaderSkinPolicy::GLASS_GRANT);
        $this->assertSame('header-glass-nimbus', HeaderSkinPolicy::GLASS_PRESET);
    }

    public function test_slugs_are_unique(): void
    {
        $this->markTestSkippedIfTableAbsent();

        $slugs = CanvasHeaderPreset::query()->pluck('slug')->all();
        $this->assertSame($slugs, array_values(array_unique($slugs)));
    }

    public function test_the_migration_is_idempotent_and_never_demotes_admin_commerce_values(): void
    {
        $this->markTestSkippedIfTableAbsent();

        $migration = require database_path('migrations/2026_11_30_000000_register_all_canvas_header_presets.php');

        // Run it once on installed data, then let the admin override every
        // owner-controlled field and run it again: the second pass must not
        // demote a paid asset, re-activate a disabled one, reorder it or
        // replace an edited block.
        $migration->up();

        $preset = CanvasHeaderPreset::query()->where('slug', 'header-modern')->first();
        $this->assertNotNull($preset);
        $preset->update([
            'access_type' => 'paid',
            'price' => 123000,
            'is_active' => false,
            'sort_order' => 7,
            'blocks' => [['id' => 'admin_edit', 'type' => 'nav_header', 'props' => ['header_skin' => 'modern']]],
        ]);

        $migration->up();

        $preset->refresh();
        $this->assertSame('paid', $preset->access_type);
        $this->assertSame(123000, (int) $preset->price);
        $this->assertFalse((bool) $preset->is_active);
        $this->assertSame(7, (int) $preset->sort_order);
        $this->assertSame('admin_edit', $preset->blocks[0]['id'] ?? null);
    }

    private function markTestSkippedIfTableAbsent(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('canvas_header_presets')) {
            $this->markTestSkipped('canvas_header_presets is not installed');
        }
    }
}
