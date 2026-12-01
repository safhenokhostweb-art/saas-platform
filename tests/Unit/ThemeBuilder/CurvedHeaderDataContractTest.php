<?php

namespace TestsUnitThemeBuilder;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderDataResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;
use Tests\TestCase;

class CurvedHeaderDataContractTest extends TestCase
{
    private function resolve(array $props): array
    {
        return HeaderDataResolver::resolve(
            array_merge(SharedHeaderSchema::defaultProps('curved'), $props),
            ['site_entitlements' => SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT])]
        );
    }

    private function resolveRaw(array $props): array
    {
        return HeaderDataResolver::resolve(
            $props,
            ['site_entitlements' => SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT])]
        );
    }

    public function test_curved_defaults_carry_the_split_social_switches_and_circle_controls(): void
    {
        $defaults = SharedHeaderSchema::defaultProps('curved');

        $this->assertTrue($defaults['show_social_topbar']);
        $this->assertFalse($defaults['show_social_main']);
        $this->assertSame('', $defaults['curved_circle_bg_image']);
        $this->assertSame('', $defaults['curved_circle_overlay_color']);
        $this->assertSame(0, $defaults['curved_circle_overlay_opacity']);
        $this->assertTrue($defaults['curved_circle_show_logo']);

        // The circle picture is a curved-only skin asset: isolated in the Style
        // panel and hidden from every other skin.
        $schema = SharedHeaderSchema::schema();
        foreach ([
            'curved_circle_bg_image',
            'curved_circle_overlay_color',
            'curved_circle_overlay_opacity',
            'curved_circle_show_logo',
        ] as $key) {
            $this->assertArrayHasKey($key, $schema, "Missing curved circle field {$key}");
            $this->assertSame('style', $schema[$key]['panel']);
            $this->assertSame('هدر منحنی', $schema[$key]['group']);
            $this->assertSame('curved', $schema[$key]['condition']['header_skin']);
            $this->assertSame(HeaderSkinPolicy::CURVED_GRANT, $schema[$key]['required_grant']);
        }

        $this->assertSame('media', $schema['curved_circle_bg_image']['type']);
        $this->assertSame(100, $schema['curved_circle_overlay_opacity']['max']);
        $this->assertSame(0, $schema['curved_circle_overlay_opacity']['default']);
        $this->assertTrue($schema['curved_circle_show_logo']['default']);
    }

    public function test_social_visibility_keys_and_topbar_textboxes_are_shared_authored_fields(): void
    {
        $schema = SharedHeaderSchema::schema();

        $this->assertSame('نمایش آیکن شبکه‌های اجتماعی در نوار بالایی (Top Bar)', $schema['show_social_topbar']['label']);
        $this->assertSame('نمایش آیکن شبکه‌های اجتماعی در هدر اصلی', $schema['show_social_main']['label']);
        $this->assertSame('شبکه‌های اجتماعی', $schema['show_social_topbar']['group']);
        $this->assertSame('شبکه‌های اجتماعی', $schema['show_social_main']['group']);
        $this->assertTrue($schema['show_social_topbar']['default']);
        $this->assertFalse($schema['show_social_main']['default']);
        $this->assertArrayNotHasKey('condition', $schema['show_social_topbar']);
        $this->assertArrayNotHasKey('condition', $schema['show_social_main']);

        // Top Bar text boxes: announcement text, end text, phone, email,
        // address, custom links, background/text color and height.
        foreach ([
            'topbar_text',
            'topbar_end_text',
            'topbar_phone',
            'topbar_email',
            'topbar_address',
            'topbar_links',
            'topbar_bg',
            'topbar_color',
            'topbar_height',
        ] as $key) {
            $this->assertArrayHasKey($key, $schema, "Missing Top Bar field {$key}");
            $this->assertSame(['topbar_enable' => true], $schema[$key]['condition']);
        }
        $this->assertSame(200, $schema['topbar_height']['max']);
        $this->assertSame(0, $schema['topbar_height']['default']);
        $this->assertSame('repeater', $schema['topbar_links']['type']);
    }

    public function test_resolver_keeps_the_two_social_sides_independent_in_all_four_combinations(): void
    {
        foreach ([[true, true], [true, false], [false, true], [false, false]] as [$topbar, $main]) {
            $resolved = $this->resolve([
                'show_social_topbar' => $topbar,
                'show_social_main' => $main,
                // Legacy keys must never re-couple the split switches.
                'topbar_social_links' => !$topbar,
                'show_social_in_main_header' => !$main,
            ]);

            $this->assertSame($topbar, $resolved['social']['show_topbar']);
            $this->assertSame($main, $resolved['social']['show_main']);
            $this->assertSame($topbar, $resolved['topbar']['social_links_enabled']);
            $this->assertSame($main, $resolved['actions']['show_social_main']);
            $this->assertSame($main, $resolved['actions']['show_social_in_main_header']);
        }
    }

    public function test_resolver_seeds_each_side_from_legacy_values_only_when_its_split_key_is_absent(): void
    {
        $legacyTopbarOff = $this->resolveRaw([
            'topbar_social_links' => false,
            'show_social_in_main_header' => true,
        ]);
        $this->assertFalse($legacyTopbarOff['social']['show_topbar']);
        $this->assertTrue($legacyTopbarOff['social']['show_main']);

        $legacyMainOff = $this->resolveRaw([
            'topbar_social_links' => true,
            'show_social_in_main_header' => false,
        ]);
        $this->assertTrue($legacyMainOff['social']['show_topbar']);
        $this->assertFalse($legacyMainOff['social']['show_main']);

        // Older still: the single select stored "main", "topbar" or "all".
        $all = $this->resolveRaw(['header_social_display' => 'all']);
        $this->assertTrue($all['social']['show_topbar']);
        $this->assertTrue($all['social']['show_main']);

        $topbarOnly = $this->resolveRaw(['header_social_display' => 'topbar']);
        $this->assertTrue($topbarOnly['social']['show_topbar']);
        $this->assertFalse($topbarOnly['social']['show_main']);

        $mainOnly = $this->resolveRaw(['header_social_display' => 'main_header']);
        $this->assertTrue($mainOnly['social']['show_main']);
        $this->assertTrue($mainOnly['social']['show_topbar'], 'Absent Top Bar key keeps the pre-split default');

        // A stored split key always wins over its legacy seed.
        $stored = $this->resolveRaw([
            'show_social_topbar' => false,
            'show_social_main' => true,
            'topbar_social_links' => true,
            'show_social_in_main_header' => false,
        ]);
        $this->assertFalse($stored['social']['show_topbar']);
        $this->assertTrue($stored['social']['show_main']);
    }

    public function test_resolver_exposes_topbar_end_text_height_and_circle_values(): void
    {
        $resolved = $this->resolve([
            'topbar_height' => 96,
            'topbar_end_text' => 'پشتیبانی ۲۴ ساعته',
            'curved_circle_bg_image' => '/media/headers/circle.jpg',
            'curved_circle_overlay_color' => '#000000',
            'curved_circle_overlay_opacity' => 40,
            'curved_circle_show_logo' => false,
        ]);

        $this->assertSame(96, $resolved['topbar']['height']);
        $this->assertSame('پشتیبانی ۲۴ ساعته', $resolved['topbar']['end_text']);
        $this->assertSame('/media/headers/circle.jpg', $resolved['curved']['circle_bg_image']);
        $this->assertSame('#000000', $resolved['curved']['circle_overlay_color']);
        $this->assertSame(40, $resolved['curved']['circle_overlay_opacity']);
        $this->assertFalse($resolved['curved']['circle_show_logo']);
    }

    public function test_curved_stylesheet_wires_base_header_variables_and_the_circle_contract(): void
    {
        $css = (string) file_get_contents(ThemeRuntimeServiceProvider::cssHeaderPath());

        // Typography, spacing, borders, shadows, icon/search/cart and CTA size.
        foreach ([
            '--tb-hdr-menu-font',
            '--tb-hdr-menu-pad-x',
            '--tb-hdr-menu-radius',
            '--tb-hdr-menu-icon-size',
            '--tb-hdr-icon-bg',
            '--tb-hdr-icon-radius',
            '--tb-hdr-cta-radius',
            '--tb-hdr-cta-h',
            '--tb-hdr-cta-size',
            '--tb-hdr-social-icon-h',
            '--tb-hdr-drawer-w',
            '--tb-hdr-burger-color',
        ] as $variable) {
            $this->assertStringContainsString(
                $variable,
                $css,
                "Curved stylesheet does not consume {$variable}"
            );
        }

        $this->assertStringContainsString('.tb-header-skin--curved[data-tb-hdr-set~="shadow"]', $css);
        $this->assertStringContainsString('.tb-header-skin--curved[data-tb-hdr-set~="border-w"]', $css);
        $this->assertMatchesRegularExpression(
            '/@media \(min-width: 1025px\)\s*\{[^}]*\.tb-header-skin--curved \.tb-nav-header-toggle[^}]*display: none !important;/s',
            $css
        );

        // Circle picture: full cover, centered, no repeat, round clip and the
        // logo layer above it; both layers leave during sticky scroll.
        $this->assertStringContainsString('background-size: cover, cover;', $css);
        $this->assertStringContainsString('background-position: center, center;', $css);
        $this->assertStringContainsString('background-repeat: no-repeat, no-repeat;', $css);
        $this->assertStringContainsString('[data-tb-curved-logo="off"]', $css);
        $this->assertStringContainsString('border-radius: 50%;', $css);
        $this->assertStringContainsString('overflow: hidden;', $css);
    }
}
