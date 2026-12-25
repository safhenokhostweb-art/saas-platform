<?php

namespace Tests\Unit\Canvas;

use SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine;
use Tests\TestCase;

class FidelityOverrideEngineTest extends TestCase
{
    public function test_it_replaces_css_variable_in_all_occurrences(): void
    {
        $engine = new FidelityOverrideEngine();
        $css = '.a{color:var(--brand);background:var(--brand);border:1px solid var(--brand);} .b{--brand: #111111; --brand: #222222;}';
        $props = [
            'custom_css_vars' => [
                ['name' => '--brand', 'value' => '#ff0000'],
            ],
        ];

        [, $outCss] = $engine->apply('<div class="a">x</div>', $css, $props);

        $this->assertSame(2, substr_count($outCss, '--brand: #ff0000;'));
        $this->assertStringNotContainsString('--brand: #111111;', $outCss);
        $this->assertStringNotContainsString('--brand: #222222;', $outCss);
    }

    public function test_it_applies_slot_selector_and_link_text_overrides(): void
    {
        $engine = new FidelityOverrideEngine();
        $html = '<div><a class="cta" href="/old">Old</a><h2 class="title">Hello</h2></div>';
        $props = [
            'custom_links' => [
                ['selector' => 'a.cta', 'href' => '/new', 'text' => 'New CTA'],
            ],
            'custom_texts' => [
                ['selector' => '.title', 'text' => 'سلام'],
            ],
            'custom_slots' => [
                ['selector' => '.title', 'text' => 'سلام دنیا'],
            ],
        ];

        [$outHtml] = $engine->apply($html, '.x{--a:1;}', $props);

        $this->assertStringContainsString('href="/new"', $outHtml);
        $this->assertStringContainsString('New CTA', $outHtml);
        $this->assertStringContainsString('سلام دنیا', $outHtml);
    }

    public function test_prism_tv_contributor_maps_props_to_css_vars_and_attrs(): void
    {
        $engine = new FidelityOverrideEngine();
        $html = '<div class="mm-12__avatar">SR</div><div class="mm-12__search">S</div><div class="mm-12__theme">T</div>';
        $css = '.x{--mm-12-acc:#111;--mm-12-blur:2px;}';
        $props = [
            'prism_accent_color' => '#38bdf8',
            'prism_blur' => 24,
            'prism_avatar_text' => 'FA',
            'show_search' => false,
            'show_dark_toggle' => false,
        ];

        [$outHtml, $outCss] = $engine->apply($html, $css, $props);

        $this->assertStringContainsString('--mm-12-acc:#38bdf8;', $outCss);
        $this->assertStringContainsString('--mm-12-blur:24px;', $outCss);
        $this->assertStringContainsString('>FA<', $outHtml);
        $this->assertStringContainsString('mm-12__search', $outHtml);
        $this->assertStringContainsString('display:none;', $outHtml);
    }
}
