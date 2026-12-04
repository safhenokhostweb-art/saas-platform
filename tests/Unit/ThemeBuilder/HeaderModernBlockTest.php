<?php

namespace Tests\Unit\ThemeBuilder;

use App\Services\ThemeBuilder\BlockRenderer;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\BlockRenderer as SharedBlockRenderer;
use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;
use Tests\TestCase;

class HeaderModernBlockTest extends TestCase
{
    public function test_definition_is_valid_and_registered_for_the_canvas(): void
    {
        $definition = json_decode(
            (string) file_get_contents(ThemeRuntimeServiceProvider::headerModernDefinitionPath()),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $registered = BlockRegistry::all()['header_modern_v1'] ?? null;

        $this->assertIsArray($registered);
        $this->assertSame('header_modern_v1', $definition['type']);
        $this->assertSame(['bgColor', 'textColor', 'ctaColor'], $definition['fastPathProps']);
        foreach (['bgColor', 'textColor', 'ctaColor', 'logoUrl', 'menuItems'] as $prop) {
            $this->assertArrayHasKey($prop, $definition['schema']);
            $this->assertArrayHasKey($prop, $registered['schema']);
        }
    }

    public function test_renderer_outputs_safe_rtl_navigation_and_packaged_assets(): void
    {
        $html = (new BlockRenderer())
            ->setMode(SharedBlockRenderer::MODE_PUBLIC)
            ->renderBlock([
                'type' => 'header_modern_v1',
                'id' => 'header-1',
                'props' => [
                    'brandName' => 'فروشگاه من',
                    'logoUrl' => '/images/logo.svg',
                    'menuItems' => [
                        ['label' => 'خانه', 'url' => '/'],
                        ['label' => '<script>alert(1)</script>', 'url' => 'javascript:alert(1)'],
                    ],
                    'ctaText' => 'شروع کنید',
                    'ctaUrl' => '/start',
                ],
            ]);

        // ADR-088: header_modern_v1 renders through the canonical nav_header
        // renderer as the `modern` skin of the unified base, so the runtime
        // identity is nav_header (that is what selects site-header.js) while
        // the legacy skin class is kept for existing per-skin CSS.
        $this->assertStringContainsString('data-tb-block-type="nav_header"', $html);
        $this->assertMatchesRegularExpression('/class="tb-nav-header tb-header-skin--modern tb-header-modern\b/', $html);
        $this->assertStringContainsString('aria-controls="tb-header-1-menu-panel"', $html);
        $this->assertStringContainsString('src="/images/logo.svg"', $html);
        $this->assertStringContainsString('href="/start"', $html);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('data-tb-block-asset="site_header"', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringContainsString('href="#"', $html);
    }

    public function test_renderer_rejects_css_injection_and_emits_assets_once(): void
    {
        $renderer = (new BlockRenderer())->setMode(SharedBlockRenderer::MODE_PUBLIC);
        $first = $renderer->renderBlock([
            'type' => 'header_modern_v1',
            'id' => 'first',
            'props' => ['bgColor' => '#fff;position:fixed', 'ctaColor' => '#ffffff'],
        ]);
        $second = $renderer->renderBlock([
            'type' => 'header_modern_v1',
            'id' => 'second',
            'props' => [],
        ]);

        // The header element carries class, the gated variable names and style;
        // they are separate attributes, so read each on its own (the order of
        // data-tb-hdr-set vs style is not part of the contract).
        $this->assertMatchesRegularExpression('/class="tb-nav-header tb-header-skin--modern tb-header-modern\b[^"]*"/', $first);
        preg_match('/class="tb-nav-header tb-header-skin--modern tb-header-modern\b[^"]*"[^>]*\sstyle="([^"]*)"/', $first, $styleMatch);
        $this->assertNotEmpty($styleMatch, 'the header root still carries its style attribute');
        // The authored colour is rejected outright and the trusted fallback
        // is emitted instead — nothing from the prop reaches the style attr.
        $this->assertStringNotContainsString('position:fixed', $styleMatch[1]);
        $this->assertStringContainsString('background:var(--tb-surface', $styleMatch[1]);
        // ADR-091: a legacy ctaColor is a real Style-tab value, so it is
        // honoured through the gated CTA variable rather than an inline rule —
        // still nowhere near the header's own inline style.
        $this->assertStringContainsString('data-tb-hdr-set="cta-bg-start"', $first);
        $this->assertStringContainsString('--tb-hdr-cta-bg-start:#ffffff', $first);
        $this->assertStringNotContainsString('cta-bg-start:#ffffff;position', $first);
        // One shared asset per renderer instance, not one per header.
        $this->assertSame(1, substr_count($first . $second, 'data-tb-block-asset="site_header"'));
    }
    public function test_legacy_camel_case_props_keep_their_authored_values(): void
    {
        $html = (new BlockRenderer())
            ->setMode(SharedBlockRenderer::MODE_PUBLIC)
            ->renderBlock([
                'type' => 'header_modern_v1',
                'id' => 'legacy',
                'props' => [
                    'brandName' => 'فروشگاه من',
                    'bgColor' => '#111111',
                    'bg_color' => '#222222',
                    'textColor' => '#abcdef',
                    'ctaText' => 'خرید',
                    'ctaUrl' => '/shop',
                ],
            ]);

        preg_match('/class="tb-nav-header tb-header-skin--modern tb-header-modern[^"]*" style="([^"]+)"/', $html, $styleMatch);
        $this->assertStringContainsString('فروشگاه من', $html);
        $this->assertStringContainsString('background:#222222', $styleMatch[1]);
        $this->assertStringNotContainsString('#111111', $styleMatch[1]);
        $this->assertStringContainsString('color:#abcdef', $styleMatch[1]);
        $this->assertStringContainsString('href="/shop"', $html);
        $this->assertStringContainsString('خرید', $html);
    }
}
