<?php

namespace Tests\Feature\Canvas;

use App\Models\CanvasHeaderPreset;
use App\Support\Canvas\SanobarNetHeaderPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Rendering\SanobarNetHeaderRenderer;
use Tests\TestCase;

class SanobarNetHeaderPresetTest extends TestCase
{
    use RefreshDatabase;
    public function test_registers_sanobar_header_as_nav_header_base_preset(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertNotNull($preset);
        $this->assertSame('nav_header', $preset->blocks[0]['type'] ?? null);
        $this->assertSame('شروع رایگان', $preset->blocks[0]['props']['cta_text'] ?? null);
    }
    public function test_unified_base_header_factory_defaults_are_complete(): void
    {
        $props = SanobarNetHeaderPreset::props();

        // One canonical identity on the base block type — never a silent
        // fall back to the plain default skin / "برند شما" factory header.
        $this->assertSame('header-sanobar-net', $props['header_skin']);
        $this->assertSame('header-sanobar-net', $props['_preset_slug']);
        $this->assertSame('صنوبر نت', $props['logo_text']);
        $this->assertSame('شروع رایگان', $props['cta_text']);
        $this->assertTrue((bool) $props['show_search']);
        $this->assertTrue((bool) $props['show_cart']);
        $this->assertTrue((bool) $props['show_account']);
        $this->assertSame(16, $props['sanobar_blur']);

        // The mega-menu navigation survives factory creation intact.
        $this->assertCount(6, $props['nav_links']);
        $this->assertCount(4, $props['nav_links'][0]['mega_columns']);
        $this->assertSame('مدیریت مشتریان', $props['nav_links'][0]['mega_columns'][0]['items'][0]['label']);

        // Both legacy (`settings`) and canonical (`props`) consumers read
        // the very same authored values.
        $block = SanobarNetHeaderPreset::blocks()[0];
        $this->assertSame($block['props'], $block['settings']);
        $this->assertSame('nav_header', $block['type']);

        // The package factory source and the preset asset cannot drift.
        $this->assertSame(
            SharedHeaderSchema::sanobarNavLinks(),
            SanobarNetHeaderPreset::navLinks()
        );
        $this->assertSame(
            SharedHeaderSchema::sanobarCssVars(),
            SanobarNetHeaderPreset::cssVars()
        );
    }

    public function test_sanobar_resolution_is_grant_safe_and_alias_proof(): void
    {
        // Slug-only legacy blocks resolve to Sanobar (a free skin)…
        $this->assertSame('header-sanobar-net', HeaderStyleCatalog::normalizeStyleKey([
            'header_skin' => 'default', '_preset_slug' => 'header-sanobar-net',
        ]));
        $this->assertSame('header-sanobar-net', HeaderSkinPolicy::effectiveSkin([
            'header_skin' => 'default', '_preset_slug' => 'header-sanobar-net',
        ], SiteAssetEntitlements::none()));

        // …while gated base skins still downgrade without their grant.
        $this->assertSame('default', HeaderSkinPolicy::effectiveSkin([
            'header_skin' => 'glass_nimbus', '_preset_slug' => 'header-glass-nimbus',
        ], SiteAssetEntitlements::none()));
        $this->assertSame('default', HeaderSkinPolicy::effectiveSkin([
            'header_skin' => 'curved',
        ], SiteAssetEntitlements::none()));
        $this->assertArrayNotHasKey('header-sanobar-net', HeaderStyleCatalog::lockedSkinGrants());

        // The renderer agrees in editor and public rendering, modulo the
        // editor-only inspector attributes.
        $props = SharedHeaderSchema::fullDefaultProps('header-sanobar-net');
        SanobarNetHeaderRenderer::resetDocumentState();
        $editor = SanobarNetHeaderRenderer::render($props, [], true);
        SanobarNetHeaderRenderer::resetDocumentState();
        $public = SanobarNetHeaderRenderer::render($props, [], false);
        $strip = static fn (string $html): string => (string) preg_replace(
            '/ data-(?:tb|inspector)-[a-z_-]+="[^"]*"/',
            '',
            $html
        );
        $this->assertSame($strip($editor), $strip($public));
        $this->assertStringContainsString('مدیریت مشتریان', $public);
        $this->assertStringContainsString('data-tb-inspector-target="cta"', $editor);
        $this->assertStringNotContainsString('data-tb-inspector-target', $public);
    }

    public function test_unified_sync_migration_upgrades_existing_preset_blocks(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->update([
            'blocks' => [[
                'id' => 'stale', 'type' => 'nav_header',
                'settings' => ['header_skin' => 'default', 'logo_text' => 'قدیمی'],
            ]],
        ]);

        (require database_path('migrations/2026_12_11_120000_sync_sanobar_net_unified_base_header.php'))->up();

        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertNotNull($preset);
        $this->assertSame(SanobarNetHeaderPreset::VERSION, $preset->current_version);
        $this->assertSame('header-sanobar-net', $preset->blocks[0]['props']['header_skin']);
        $this->assertSame('صنوبر نت', $preset->blocks[0]['props']['logo_text']);
        $this->assertSame($preset->blocks[0]['props'], $preset->blocks[0]['settings']);
    }

    public function test_migration_is_idempotent_and_keeps_admin_values(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->update(['price' => 150000, 'access_type' => 'paid']);
        (require database_path('migrations/2026_12_10_120000_register_sanobar_net_full_fidelity_header.php'))->up();
        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertSame(150000, (int) $preset->price);
        $this->assertSame('paid', $preset->access_type);
    }
}