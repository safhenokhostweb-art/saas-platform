<?php

namespace Tests\Unit\AssetProvisioning;

use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Widget\HeaderStyleVars;
use Tests\TestCase;

/**
 * ADR-091 — a header converted from code keeps its authored stylesheet in
 * `custom_css`, scoped under the header's own id. That selector is stronger
 * than the shared header sheet, so before this contract every Style-tab CTA
 * control wrote its variable and still lost to the imported rule: the button
 * never changed. The shared rules are now gated and `!important`, and the
 * flat/gradient background controls are resolved to one model.
 */
class HeaderCtaInspectorOwnershipTest extends TestCase
{
    private function legacyBlock(array $propsOverrides = []): array
    {
        $props = array_replace(SharedHeaderSchema::defaultProps('nav_header'), [
            'cta_text' => 'try free',
            'cta_url' => '/start',
            // The shape a pre-fix conversion stored: the authored button is
            // pinned inside custom_css, and no cta_* Style-tab props exist.
            'custom_css' => '.tb-nav-header-cta { background: #4f46e5; color: #ffffff; padding: 12px 32px; margin: 8px 20px 16px 12px; border-radius: 16px; border: 2px solid #a5b4fc; }',
            'cta_bg_color' => '',
            'cta_color_start' => '',
            'cta_color_end' => '',
            'cta_text_color' => '',
            'cta_border_width' => '',
            'cta_border_color' => '',
            'cta_radius' => '',
            'cta_padding_x' => '',
            'cta_padding_y' => '',
            'cta_margin_top' => '',
            'cta_margin_bottom' => '',
            'cta_margin_start' => '',
            'cta_margin_end' => '',
        ], $propsOverrides);

        return [
            'id' => 'cta_legacy_header',
            'type' => 'nav_header',
            'props' => $props,
        ];
    }

    private function render(array $block): string
    {
        return (new BlockRenderer())->setMode(BlockRenderer::MODE_PUBLIC)->renderBlock($block);
    }

    public function test_every_cta_style_control_is_gated_in_the_shared_sheet(): void
    {
        $css = file_get_contents(
            dirname(__DIR__, 3) . '/packages/saas-platform/modules/theme-runtime/resources/css/theme-runtime-header.css'
        );

        foreach ([
            'cta-bg', 'cta-color', 'cta-bg-hover', 'cta-color-hover',
            'cta-border-w', 'cta-border-c', 'cta-radius',
            'cta-pad-inline', 'cta-pad-block',
            'cta-mt', 'cta-mb', 'cta-ms', 'cta-me',
        ] as $name) {
            $this->assertMatchesRegularExpression(
                '/data-tb-hdr-set~="' . preg_quote($name, '/') . '"[^{]*\{[^}]*!important/s',
                $css,
                $name . ' is gated and wins over the imported custom_css'
            );
        }
    }

    public function test_a_legacy_converted_header_emits_the_changed_cta_variables_and_tokens(): void
    {
        $html = $this->render($this->legacyBlock([
            'cta_text_color' => '#111827',
            'cta_bg_color' => '#10b981',
            'cta_border_width' => 5,
            'cta_border_color' => '#ef4444',
            'cta_radius' => 2,
            'cta_padding_x' => 10,
            'cta_padding_y' => 4,
            'cta_margin_start' => 24,
            'cta_margin_end' => 6,
        ]));

        foreach ([
            '--tb-hdr-cta-bg:#10b981',
            '--tb-hdr-cta-color:#111827',
            '--tb-hdr-cta-border-w:5px',
            '--tb-hdr-cta-border-c:#ef4444',
            '--tb-hdr-cta-radius:2px',
            '--tb-hdr-cta-pad-inline:10px',
            '--tb-hdr-cta-pad-block:4px',
            '--tb-hdr-cta-ms:24px',
            '--tb-hdr-cta-me:6px',
        ] as $declaration) {
            $this->assertStringContainsString($declaration, $html);
        }

        foreach ([
            'cta-bg', 'cta-color', 'cta-border-w', 'cta-border-c',
            'cta-radius', 'cta-pad-inline', 'cta-pad-block', 'cta-ms', 'cta-me',
        ] as $token) {
            $this->assertMatchesRegularExpression(
                '/data-tb-hdr-set="[^"]*\b' . preg_quote($token, '/') . '\b[^"]*"/',
                $html,
                $token . ' is listed so its gated rule applies'
            );
        }

        // The imported rule is still present (never silently deleted), but the
        // scoped sheet rules above now outrank it.
        $this->assertMatchesRegularExpression('/#tb-cta_legacy_header \.tb-nav-header-cta\{/', $html);
    }

    public function test_equal_gradient_stops_become_the_flat_background_control(): void
    {
        $result = HeaderStyleVars::forHeader('hdr', [
            'cta_bg_color' => '#10b981',
            'cta_color_start' => '#4f46e5',
            'cta_color_end' => '#4f46e5',
        ]);

        $this->assertStringContainsString('--tb-hdr-cta-bg:#10b981', $result['style']);
        $this->assertStringNotContainsString('--tb-hdr-cta-bg-start', $result['style']);
        $this->assertStringNotContainsString('--tb-hdr-cta-bg-end', $result['style']);
        $this->assertContains('cta-bg', $result['set']);
        $this->assertNotContains('cta-bg-start', $result['set']);
    }

    public function test_two_different_gradient_stops_win_over_the_flat_colour(): void
    {
        $result = HeaderStyleVars::forHeader('hdr', [
            'cta_bg_color' => '#10b981',
            'cta_color_start' => '#0ea5e9',
            'cta_color_end' => '#8b5cf6',
        ]);

        $this->assertStringContainsString('--tb-hdr-cta-bg-start:#0ea5e9', $result['style']);
        $this->assertStringContainsString('--tb-hdr-cta-bg-end:#8b5cf6', $result['style']);
        $this->assertStringNotContainsString('--tb-hdr-cta-bg:', $result['style']);
        $this->assertContains('cta-bg-start', $result['set']);
        $this->assertContains('cta-bg-end', $result['set']);
        $this->assertNotContains('cta-bg', $result['set']);
    }

    public function test_padding_and_radius_are_gated_tokens(): void
    {
        $result = HeaderStyleVars::forHeader('hdr', [
            'cta_padding_x' => 10,
            'cta_padding_y' => 4,
            'cta_radius' => 2,
        ]);

        $this->assertContains('cta-pad-inline', $result['set']);
        $this->assertContains('cta-pad-block', $result['set']);
        $this->assertContains('cta-radius', $result['set']);
    }
}
