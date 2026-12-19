<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeBuilder;

use PHPUnit\Framework\TestCase;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\HeaderCustomCss;
use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;

class MobileBottomBarStyleContractTest extends TestCase
{
    public function test_mobile_bottom_bar_custom_css_is_scoped_and_isolated(): void
    {
        $this->assertSame('', HeaderCustomCss::renderForMobileBottomBar('tb-hdr1-mbb', ''));
        $this->assertSame('', HeaderCustomCss::renderForMobileBottomBar('tb-hdr1-mbb', '   '));

        $css = <<<'CSS'
            html, body { background: red; }
            :root { --tb-mbb-bg: #0f172a; }
            .tb-mobile-bottom-bar { border-radius: 16px 16px 0 0; }
            .tb-mobile-bottom-bar::before { background: #111827; }
            .tb-mbb-item { color: #e2e8f0; }
            .tb-nav-header { background: #ff0000; }
            @media (max-width: 480px) { .tb-mbb-item-label { font-size: 10px; } }
            @keyframes pulseMbb { 0% { opacity: 0.8; } 100% { opacity: 1; } }
            .tb-mbb-badge { animation: pulseMbb 1s infinite; }
        CSS;

        $rendered = HeaderCustomCss::renderForMobileBottomBar('tb-hdr1-mbb', $css);

        $this->assertStringContainsString('<style data-tb-mbb-css="tb-hdr1-mbb">', $rendered);
        $this->assertStringContainsString('#tb-hdr1-mbb{--tb-mbb-custom-css:1;}', $rendered);
        $this->assertStringNotContainsString('html', $rendered);
        $this->assertStringNotContainsString('body', $rendered);
        $this->assertStringContainsString('#tb-hdr1-mbb{ --tb-mbb-bg: #0f172a; }', $rendered);
        $this->assertStringContainsString('#tb-hdr1-mbb{ border-radius: 16px 16px 0 0; }', $rendered);
        $this->assertStringContainsString('#tb-hdr1-mbb::before{ background: #111827; }', $rendered);
        $this->assertStringContainsString('#tb-hdr1-mbb .tb-mbb-item{ color: #e2e8f0; }', $rendered);
        // Header selector is scoped under #tb-hdr1-mbb so it can never match the header element.
        $this->assertStringContainsString('#tb-hdr1-mbb .tb-nav-header{ background: #ff0000; }', $rendered);
        $this->assertStringContainsString('@media (max-width: 480px){#tb-hdr1-mbb .tb-mbb-item-label{ font-size: 10px; }}', $rendered);
        $this->assertStringContainsString('tb-mbb-tb-hdr1-mbb-pulseMbb', $rendered);
    }

    public function test_block_renderer_emits_base_mbb_without_custom_css_and_isolated_mbb_style_when_set(): void
    {
        $renderer = new BlockRenderer();

        $baseHtml = $renderer->renderBlock([
            'id' => 'hdr-base',
            'type' => 'nav_header',
            'props' => [
                'logo_text' => 'فروشگاه',
                'mobile_bottom_bar_enable' => true,
                'mobile_bottom_bar_items' => [
                    ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                    ['label' => 'سبد', 'url' => '/cart', 'icon' => 'shopping-cart', 'badge' => '2'],
                ],
            ],
        ]);

        $this->assertStringContainsString('class="tb-mobile-bottom-bar tb-mbb--safe-area"', $baseHtml);
        $this->assertStringNotContainsString('data-tb-mbb-css', $baseHtml);

        $customHtml = $renderer->renderBlock([
            'id' => 'hdr-custom',
            'type' => 'nav_header',
            'props' => [
                'logo_text' => 'فروشگاه',
                'custom_css' => '.tb-nav-header-link { color: #123456; }',
                'mobile_bottom_bar_enable' => true,
                'mobile_bottom_bar_custom_css' => '.tb-mobile-bottom-bar::before { background: #1e293b; } .tb-mbb-item { color: #f8fafc; }',
                'mobile_bottom_bar_items' => [
                    ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                ],
            ],
        ]);

        $this->assertStringContainsString('data-tb-hdr-css="tb-hdr-custom"', $customHtml);
        $this->assertStringContainsString('data-tb-mbb-css="tb-hdr-custom-mbb"', $customHtml);
        $this->assertStringContainsString('#tb-hdr-custom-mbb::before{ background: #1e293b; }', $customHtml);
        $this->assertStringContainsString('#tb-hdr-custom-mbb .tb-mbb-item{ color: #f8fafc; }', $customHtml);

        // Ensure MBB <style> sits inside <nav class="tb-mobile-bottom-bar"> so layout extraction moves it atomically.
        $mbbStart = strpos($customHtml, '<nav id="tb-hdr-custom-mbb"');
        $mbbStylePos = strpos($customHtml, 'data-tb-mbb-css="tb-hdr-custom-mbb"');
        $this->assertNotFalse($mbbStart);
        $this->assertNotFalse($mbbStylePos);
        $this->assertGreaterThan($mbbStart, $mbbStylePos);
    }

    public function test_header_stylesheet_contains_complete_non_clipping_base_styles(): void
    {
        $css = file_get_contents(ThemeRuntimeServiceProvider::cssHeaderPath());
        $this->assertIsString($css);

        $this->assertMatchesRegularExpression('/\.tb-mobile-bottom-bar \.tb-mbb-item(?::[a-z-]+)?\s*[,{]/', $css);
        $this->assertStringContainsString('overflow:visible;', $css);
        $this->assertMatchesRegularExpression('/\.tb-mobile-bottom-bar \.tb-mbb-item\.tb-mbb-item--active(?::[a-z-]+)?\s*[,{]/', $css);
        $this->assertStringContainsString('.tb-mobile-bottom-bar .tb-mbb-item-icon svg,', $css);
        $this->assertStringContainsString('border-radius:inherit;', $css);
    }
}
