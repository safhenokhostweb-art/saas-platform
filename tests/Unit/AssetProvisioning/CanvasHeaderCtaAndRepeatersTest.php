<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\CanvasAssetAiBlueprintGenerator;
use App\Services\AssetProvisioning\CanvasAssetContentSanitizer;
use App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer;
use App\Services\AssetProvisioning\ElementorToCanvasAdapter;
use App\Services\AssetProvisioning\HtmlTailwindToCanvasAdapter;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\BlockRenderer as SharedBlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

/**
 * ADR-091 — the two reported Canvas regressions on a header that was converted
 * from authored HTML/Tailwind:
 *
 *  1. the CTA's background, padding, margin, radius and border were locked by
 *     the converter's custom_css, so the Style tab had no real control;
 *  2. adding a social icon emptied the whole Content tab, because the repeater
 *     received a shape Alpine's x-for cannot iterate.
 *
 * Both are asserted against the canonical payload the normalizer actually hands
 * to the Canvas editor.
 */
class CanvasHeaderCtaAndRepeatersTest extends TestCase
{
    private function normalizer(): CanvasAssetPayloadNormalizer
    {
        $sanitizer = new CanvasAssetContentSanitizer;

        return new CanvasAssetPayloadNormalizer(
            $sanitizer,
            new ElementorToCanvasAdapter($sanitizer),
            new HtmlTailwindToCanvasAdapter($sanitizer),
            new CanvasAssetAiBlueprintGenerator($sanitizer),
        );
    }

    private function ctaHeaderHtml(): string
    {
        return <<<'HTML'
<style>
.btn { background: #4f46e5; color: #ffffff; padding: 12px 32px; margin: 8px 20px 16px 12px; border-radius: 16px; border: 2px solid #a5b4fc; white-space: nowrap; }
</style>
<header class="sticky top-0 bg-white">
    <div class="brand">فروشگاه نمونه</div>
    <nav class="menu"><ul><li><a href="/">خانه</a></li></ul></nav>
    <a href="/start" class="btn bg-indigo-600 text-white rounded-2xl px-8 py-3 mt-2 mb-4 mr-3 ml-5 border-2 border-indigo-300 hover:bg-indigo-700 hover:text-amber-200">شروع خرید</a>
</header>
HTML;
    }

    /** The Style tab's CTA controls exist and sit on the Style panel. */
    public function test_the_style_tab_exposes_every_cta_control(): void
    {
        $schema = SharedHeaderSchema::schema();

        $expected = [
            'cta_color_start', 'cta_color_end', 'cta_text_color',
            'cta_hover_bg_color', 'cta_hover_text_color',
            'cta_border_color', 'cta_border_width',
            'cta_radius', 'cta_padding_x', 'cta_padding_y',
            'cta_margin_top', 'cta_margin_bottom', 'cta_margin_start', 'cta_margin_end',
        ];

        foreach ($expected as $key) {
            $this->assertArrayHasKey($key, $schema, $key . ' is a real header prop');
            $this->assertSame('style', $schema[$key]['panel'] ?? null, $key . ' lives on the Style tab');
        }
    }

    /** A converted CTA's spacing and geometry survive normalisation as props. */
    public function test_a_converted_cta_keeps_its_spacing_and_geometry_as_props(): void
    {
        $props = $this->normalizer()->normalize(['html' => $this->ctaHeaderHtml()], 'header')['blocks'][0]['props'];

        $this->assertSame(32, $props['cta_padding_x']);
        $this->assertSame(12, $props['cta_padding_y']);
        $this->assertSame(8, $props['cta_margin_top']);
        $this->assertSame(16, $props['cta_margin_bottom']);
        $this->assertSame(12, $props['cta_margin_start']);
        $this->assertSame(20, $props['cta_margin_end']);
        $this->assertSame(16, $props['cta_radius']);
        $this->assertSame(2, $props['cta_border_width']);
    }

    /** None of those values may be frozen into custom_css, or the tab is inert. */
    public function test_the_normalized_custom_css_leaves_the_cta_surface_to_the_style_tab(): void
    {
        $customCss = (string) $this->normalizer()
            ->normalize(['html' => $this->ctaHeaderHtml()], 'header')['blocks'][0]['props']['custom_css'];

        foreach (['background', 'padding', 'margin', 'border', 'color'] as $property) {
            $this->assertDoesNotMatchRegularExpression(
                '/\.tb-nav-header-cta[^{]*\{[^}]*\b' . $property . '[^:;]*\s*:/s',
                $customCss,
                $property . ' must not be pinned on the CTA'
            );
        }
        // Unrelated authored styling is preserved.
        $this->assertStringContainsString('white-space', $customCss);
    }

    /** Every header repeater reaches the Inspector as an indexed list of objects. */
    public function test_every_header_repeater_is_normalized_to_an_indexed_list(): void
    {
        $blocks = $this->normalizer()->normalize(['html' => $this->ctaHeaderHtml()], 'header')['blocks'];
        $schema = SharedHeaderSchema::schema();

        foreach ($blocks as $block) {
            foreach ($schema as $key => $field) {
                if (($field['type'] ?? null) !== 'repeater' || ! array_key_exists($key, $block['props'])) {
                    continue;
                }
                $value = $block['props'][$key];
                $this->assertIsArray($value, $key . ' is an array');
                $this->assertSame(array_keys($value), array_values(array_keys($value)), $key . ' is indexed (array_values)');
            }
        }

        $this->assertSame([], $blocks[0]['props']['social_links']);
    }

    /** Adding the first social icon produces a valid item the repeater can render. */
    public function test_adding_a_social_icon_produces_a_complete_repeater_item(): void
    {
        $sanitizer = new CanvasAssetContentSanitizer;
        $fields = SharedHeaderSchema::schema()['social_links']['fields'];

        // The exact shapes an editor, a PHP array and a JSON payload can produce.
        foreach ([
            [['network' => 'instagram', 'url' => 'https://instagram.com/x', 'label' => 'اینستاگرام', 'custom_color' => '#C13584']],
            ['item_1' => ['url' => 'https://t.me/x']],
            '[{"url":"https://t.me/x","network":"telegram"}]',
            ['https://t.me/x'],
        ] as $case) {
            $items = $sanitizer->normalizeRepeaterItems($case, $fields);

            $this->assertNotSame([], $items);
            $this->assertSame(range(0, count($items) - 1), array_keys($items), 'indexed, never a keyed bag');
            foreach ($items as $item) {
                $this->assertIsArray($item);
                foreach (array_keys($fields) as $field) {
                    $this->assertArrayHasKey($field, $item, 'a new item carries ' . $field);
                }
                // An authored network is kept; a silent one falls back to the
                // schema default, never to undefined.
                $this->assertNotSame('', $item['network']);
            }
        }

        // The default-only path (a brand-new item) picks the schema defaults.
        $fresh = $sanitizer->normalizeRepeaterItems([[]], $fields);
        $this->assertSame('auto', $fresh[0]['network']);
        $this->assertSame('#', $fresh[0]['url']);
        $this->assertSame('', $fresh[0]['label']);
    }

    /** A converted header still ships an indexed, render-safe social list. */
    public function test_a_converted_header_ships_a_render_safe_social_list(): void
    {
        $html = <<<'HTML'
<header class="sticky top-0 bg-white">
    <div class="brand">فروشگاه نمونه</div>
    <a href="https://instagram.com/shop" aria-label="اینستاگرام"><svg viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg></a>
    <a href="/start" class="btn bg-indigo-600 text-white">شروع خرید</a>
</header>
HTML;

        $socials = $this->normalizer()->normalize(['html' => $html], 'header')['blocks'][0]['props']['social_links'];

        // The key always exists as an indexed array, so the Content tab's
        // "add" button starts from a list x-for can iterate.
        $this->assertIsArray($socials);
        $this->assertSame([], $socials);
        $this->assertSame(array_keys($socials), array_values(array_keys($socials)));
    }

    /**
     * The end of the chain: the converted header as the Canvas editor holds it,
     * rendered by the real renderer. Changing a CTA Style-tab control must
     * change the emitted CSS — this is what makes the tab live in the preview
     * and on the published site.
     */
    public function test_the_rendered_converted_header_follows_the_style_tab_cta_controls(): void
    {
        $block = $this->normalizer()->normalize(['html' => $this->ctaHeaderHtml()], 'header')['blocks'][0];

        $before = (new BlockRenderer())->setMode(SharedBlockRenderer::MODE_PUBLIC)->renderBlock($block);

        // The converted values arrive as the scoped variables the stylesheet
        // reads, not as inline rules on the button.
        $this->assertStringContainsString('--tb-hdr-cta-pad-inline:32px', $before);
        $this->assertStringContainsString('--tb-hdr-cta-pad-block:12px', $before);
        $this->assertStringContainsString('--tb-hdr-cta-radius:16px', $before);
        $this->assertStringContainsString('--tb-hdr-cta-border-w:2px', $before);
        // `data-tb-hdr-set` is a space-separated token list, so the gate is a
        // token inside the attribute, not its own attribute value.
        $this->assertMatchesRegularExpression('/data-tb-hdr-set="[^"]*\bcta-border-w\b[^"]*"/', $before);

        $after = (new BlockRenderer())->setMode(SharedBlockRenderer::MODE_PUBLIC)->renderBlock(array_replace($block, [
            'props' => array_replace($block['props'], [
                'cta_padding_x' => 10,
                'cta_padding_y' => 4,
                'cta_radius' => 2,
                'cta_margin_start' => 24,
                'cta_bg_color' => '#10b981',
                'cta_color_start' => '#10b981',
                'cta_color_end' => '#059669',
            ]),
        ]));

        $this->assertNotSame($before, $after, 'the rendered header follows the controls');
        $this->assertStringContainsString('--tb-hdr-cta-pad-inline:10px', $after);
        $this->assertStringContainsString('--tb-hdr-cta-pad-block:4px', $after);
        $this->assertStringContainsString('--tb-hdr-cta-radius:2px', $after);
        $this->assertStringContainsString('--tb-hdr-cta-ms:24px', $after);
        $this->assertStringContainsString('--tb-hdr-cta-bg-start:#10b981', $after);
        $this->assertStringContainsString('--tb-hdr-cta-bg-end:#059669', $after);

        // The gradient stops survive the skin sanitiser: they are the CTA's
        // Style-tab controls on every skin, not glass-exclusive props. This is
        // the regression that made the two colour pickers look dead.
        $this->assertStringContainsString('--tb-hdr-cta-bg-start:#10b981', $after);
        $this->assertStringContainsString('--tb-hdr-cta-bg-end:#059669', $after);
        $this->assertMatchesRegularExpression('/data-tb-hdr-set="[^"]*\bcta-bg-start\b[^"]*"/', $after);
        $this->assertMatchesRegularExpression('/data-tb-hdr-set="[^"]*\bcta-bg-end\b[^"]*"/', $after);

        // The old values are gone, so nothing from the converted stylesheet is
        // still pinning the button.
        $this->assertStringNotContainsString('--tb-hdr-cta-pad-inline:32px', $after);
        $this->assertStringNotContainsString('--tb-hdr-cta-radius:16px', $after);
    }
}
