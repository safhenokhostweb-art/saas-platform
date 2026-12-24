<?php

namespace Tests\Unit\ThemeBuilder;

use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

/**
 * Item 3 — Dark toggle must be strictly 2-state (sun / moon only).
 * No monitor icon, no 'system' preference, no duplicate button.
 */
class DarkToggleRenderTest extends TestCase
{
    private function getToggleHtml(array $props = []): string
    {
        $renderer = app(BlockRenderer::class);

        $baseProps = array_merge([
            'show_top_bar'    => false,
            'show_mega_menu'  => false,
            'show_search'     => false,
            'show_cart'       => false,
            'show_account'    => false,
            'show_social_icons' => false,
            'cta_text'        => '',
            'menu_source'     => 'none',
            'header_skin'     => 'default',
            '_preset_slug'    => 'header-default',
            'show_dark_toggle'=> true,
            'light_mode_icon' => 'sun',
            'dark_mode_icon'  => 'moon',
        ], $props);

        return $renderer->renderBlock([
            'type' => 'nav_header',
            'props' => $baseProps,
        ]);
    }

    // ─── No monitor/system icon ───────────────────────────────────────────────

    public function test_dark_toggle_does_not_contain_monitor_text(): void
    {
        $html = $this->getToggleHtml();
        $this->assertStringNotContainsString('monitor', $html, 'Monitor icon must not appear in header HTML');
    }

    public function test_dark_toggle_script_has_no_system_preference(): void
    {
        $html = $this->getToggleHtml();
        // The cycle must not reference 'system' as a preference value
        $this->assertStringNotContainsString("=== 'system'", $html);
        $this->assertStringNotContainsString('=== "system"', $html);
        $this->assertStringNotContainsString("pref = 'system'", $html);
    }

    // ─── Strictly 2-state cycle ───────────────────────────────────────────────

    public function test_dark_toggle_cycle_is_binary(): void
    {
        $html = $this->getToggleHtml();
        // The cycle expression must be: pref === 'dark' ? 'light' : 'dark'
        $this->assertStringContainsString("pref === 'dark' ? 'light' : 'dark'", $html);
    }

    // ─── Exactly one desktop toggle button (+ 1 inside mobile drawer) ────────

    public function test_dark_toggle_button_appears_exactly_once_on_desktop(): void
    {
        $html = $this->getToggleHtml();
        $desktopCount = substr_count($html, '-theme-toggle-desktop"');
        $mobileCount = substr_count($html, '-theme-toggle-mobile"');
        $buttonCount = substr_count($html, 'class="tb-theme-toggle ');
        $this->assertEquals(
            1,
            $desktopCount,
            "Expected exactly 1 desktop theme toggle button, found {$desktopCount}"
        );
        $this->assertEquals(
            1,
            $mobileCount,
            "Expected exactly 1 mobile drawer theme toggle button, found {$mobileCount}"
        );
        $this->assertEquals(
            2,
            $buttonCount,
            "Expected 2 .tb-theme-toggle buttons total (1 desktop + 1 mobile drawer), found {$buttonCount}"
        );
    }

    // ─── When show_dark_toggle is false → no toggle at all ───────────────────

    public function test_no_dark_toggle_when_disabled(): void
    {
        $html = $this->getToggleHtml(['show_dark_toggle' => false]);
        $this->assertStringNotContainsString('tb-theme-toggle', $html);
    }

    // ─── Default icons are sun + moon ─────────────────────────────────────────

    public function test_dark_toggle_uses_sun_and_moon_icons_by_default(): void
    {
        $html = $this->getToggleHtml();
        $this->assertMatchesRegularExpression('/"light"\s*:/', $html);
        $this->assertMatchesRegularExpression('/"dark"\s*:/', $html);
        $this->assertStringContainsString('tb-icon-svg-sun', $html);
        $this->assertStringContainsString('tb-icon-svg-moon', $html);
    }

    public function test_stored_icon_props_cannot_restore_a_monitor_or_system_state(): void
    {
        $html = $this->getToggleHtml([
            'light_mode_icon' => 'monitor',
            'dark_mode_icon' => 'system',
        ]);

        $this->assertStringNotContainsString('tb-icon-svg-monitor', $html);
        $this->assertStringNotContainsString("=== 'system'", $html);
        $this->assertStringContainsString('tb-icon-svg-sun', $html);
        $this->assertStringContainsString('tb-icon-svg-moon', $html);
    }

    public function test_inspector_no_longer_offers_theme_icon_or_system_controls(): void
    {
        $schema = SharedHeaderSchema::schema();

        $this->assertArrayNotHasKey('light_mode_icon', $schema);
        $this->assertArrayNotHasKey('dark_mode_icon', $schema);
        $this->assertArrayNotHasKey('theme_mode', $schema);
        $this->assertSame(['default', 'storefront_v1', 'corporate_v1'], array_keys($schema['header_skin']['options']));
        $this->assertNotContains('header-sanobar-net', array_keys($schema['header_skin']['options']));
        $this->assertNotContains('modern', array_keys($schema['header_skin']['options']));
        $this->assertNotContains('glass_nimbus', array_keys($schema['header_skin']['options']));
        $this->assertNotContains('curved', array_keys($schema['header_skin']['options']));
    }

    public function test_all_host_theme_bootstraps_are_strictly_binary(): void
    {
        $paths = [
            resource_path('views/admin/theme-builder/canvas-live-preview.blade.php'),
            resource_path('views/admin/theme-builder/canvas-preview.blade.php'),
        ];

        foreach ($paths as $path) {
            $source = file_get_contents($path);
            $this->assertIsString($source);
            $this->assertStringNotContainsString('prefers-color-scheme', $source, $path);
            $this->assertStringNotContainsString("p === 'system'", $source, $path);
            $this->assertStringContainsString("this.set(pref === 'dark' ? 'light' : 'dark');", $source, $path);
        }
    }
}
