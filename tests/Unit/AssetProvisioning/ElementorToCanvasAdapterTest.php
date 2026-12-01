<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\CanvasAssetContentSanitizer;
use App\Services\AssetProvisioning\ElementorToCanvasAdapter;
use Tests\TestCase;

/**
 * Regression coverage for the six Elementor header extraction defects found
 * in «هدر 2683» (a Mega Menu header with a transparent outer wrapper, an
 * inner glass container, an off-canvas drawer and brand-coloured actions).
 */
class ElementorToCanvasAdapterTest extends TestCase
{
    private function fixture(): array
    {
        $path = __DIR__.'/../../Fixtures/canvas/header-2683.json';
        $payload = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($payload, 'header-2683 fixture must be valid JSON');

        return $payload;
    }

    private function convert(array $payload): array
    {
        $adapter = new ElementorToCanvasAdapter(new CanvasAssetContentSanitizer);
        $result = $adapter->convert($payload);

        $this->assertCount(1, $result['blocks']);
        $this->assertSame('nav_header', $result['blocks'][0]['type']);

        return $result['blocks'][0]['props'];
    }

    private function setSearchSkin(array &$node, string $skin): void
    {
        if (str_contains((string) ($node['widgetType'] ?? ''), 'search')) {
            $node['settings']['skin'] = $skin;
        }

        if (isset($node['elements']) && is_array($node['elements'])) {
            foreach ($node['elements'] as &$child) {
                if (is_array($child)) {
                    $this->setSearchSkin($child, $skin);
                }
            }
            unset($child);
        }
    }

    public function test_it_reads_the_visible_inner_glass_background_and_uses_modern(): void
    {
        $props = $this->convert($this->fixture());

        $this->assertSame('modern', $props['header_skin']);
        $this->assertSame('#00000099', $props['bg_color']);
        $this->assertSame(60, $props['glass_bg_opacity']);
        $this->assertSame(7, $props['backdrop_blur']);
        $this->assertSame(16, $props['header_radius']);
        $this->assertSame(12, $props['sticky_offset']);
        $this->assertSame('popover', $props['drawer_style']);
        $this->assertNotSame('glass_nimbus', $props['header_skin']);
    }

    public function test_it_extracts_mega_menu_item_title_and_item_link_and_keeps_internal_paths(): void
    {
        $props = $this->convert($this->fixture());
        $links = $props['nav_links'];

        $this->assertSame(
            ['صفحه اصلی', 'محصولات', 'تعرفه‌ها', 'وبلاگ', 'تماس با ما'],
            array_column($links, 'label')
        );
        $this->assertSame(
            ['/', '/shop', '/pricing?ref=header', '/blog', '/contact'],
            array_column($links, 'url')
        );
        $this->assertStringNotContainsString('elementor-tag', json_encode($links, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('shomastudio.ir', json_encode($links, JSON_UNESCAPED_UNICODE));
    }

    public function test_it_never_takes_cta_text_from_an_off_canvas_or_hidden_desktop_subtree(): void
    {
        $props = $this->convert($this->fixture());

        $this->assertSame('شروع خرید', $props['cta_text']);
        $this->assertSame('/shop', $props['cta_url']);
        $this->assertSame('ورود', $props['cta2_text']);
        $this->assertSame('/login', $props['cta2_url']);
        $this->assertStringNotContainsString('بستن', (string) $props['cta_text']);
        $this->assertStringNotContainsString('بستن', (string) $props['cta2_text']);
        $this->assertStringNotContainsString('منوی موبایل', (string) $props['cta_text']);
        $this->assertStringNotContainsString('منوی موبایل', (string) $props['cta2_text']);
    }

    public function test_it_maps_the_search_form_skin_to_icon_or_box(): void
    {
        $box = $this->convert($this->fixture());
        $this->assertTrue($box['show_search']);
        $this->assertSame('box', $box['search_mode']);

        $payload = $this->fixture();
        $this->setSearchSkin($payload['elements'][0], 'minimal');
        $icon = $this->convert($payload);
        $this->assertSame('icon', $icon['search_mode']);

        $this->setSearchSkin($payload['elements'][0], 'full_screen');
        $this->assertSame('icon', $this->convert($payload)['search_mode']);
    }

    public function test_it_maps_button_text_border_hover_and_icon_colours_without_white_on_white(): void
    {
        $props = $this->convert($this->fixture());

        $this->assertSame('#AF3B6E', $props['cta_color_start']);
        $this->assertSame('#D52273', $props['cta_color_end']);
        $this->assertSame('#AF3B6E', $props['ink_color']);
        $this->assertNotSame('#FFFFFF', $props['cta_color_start']);
        $this->assertNotSame('#FFFFFF', $props['cta_color_end']);
    }
}
