<?php

namespace Tests\Unit\ThemeBuilder;

use PHPUnit\Framework\TestCase;
use SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Rendering\SanobarNetHeaderRenderer;

class HeaderLayoutResolverTest extends TestCase
{
    public function test_resolves_one_two_three_and_four_plus_row_layouts(): void
    {
        $single = HeaderLayoutResolver::resolve(['header_skin' => 'default']);
        $this->assertSame(['main'], array_keys($single['rows']));
        $this->assertSame([], $single['displaced']);

        $glass = HeaderLayoutResolver::resolve(['header_skin' => 'glass_nimbus']);
        $this->assertSame(['main'], array_keys($glass['rows']));

        foreach (['curved', 'header-salimi-mega', 'salimi_mega', 'header-sanobar-net'] as $skin) {
            $twoRow = HeaderLayoutResolver::resolve(['_preset_slug' => $skin]);
            $this->assertSame(['topbar', 'main'], array_keys($twoRow['rows']), "Skin {$skin} must expose topbar and main rows");
            $this->assertContains('topbar_msgs', $twoRow['rows']['topbar']);
            $this->assertContains('logo', $twoRow['rows']['main']);
            $this->assertSame([], $twoRow['displaced']);
        }

        $threeRow = HeaderLayoutResolver::resolve(['header_skin' => 'storefront_v1']);
        $this->assertSame(['row1', 'row2', 'row3'], array_keys($threeRow['rows']));
        $this->assertContains('category', $threeRow['rows']['row3']);

        $corporate = HeaderLayoutResolver::resolve(['header_skin' => 'corporate_v1']);
        $this->assertSame(['row1', 'row2', 'row3'], array_keys($corporate['rows']));
        $this->assertContains('topbar_msgs', $corporate['rows']['row1']);
        $this->assertContains('logo', $corporate['rows']['row2']);
        $this->assertContains('menu', $corporate['rows']['row2']);
        $this->assertNotContains('category', $corporate['flat_order']);
        $this->assertSame([], $corporate['displaced']);

        $customFourRow = [
            'skin_key' => 'custom_4_row',
            'rows' => [
                ['id' => 'promo', 'title' => 'Promo', 'hint' => '1', 'default_items' => ['topbar_msgs']],
                ['id' => 'utility', 'title' => 'Utility', 'hint' => '2', 'default_items' => ['topbar_social', 'phone']],
                ['id' => 'brand', 'title' => 'Brand', 'hint' => '3', 'default_items' => ['logo', 'search', 'cart']],
                ['id' => 'nav', 'title' => 'Nav', 'hint' => '4', 'default_items' => ['menu', 'cta']],
            ],
            'supported_elements' => ['topbar_msgs', 'topbar_social', 'phone', 'logo', 'search', 'cart', 'menu', 'cta'],
            'fallback_row' => 'brand',
            'legacy_map' => ['row1' => 'promo', 'row2' => 'brand', 'row3' => 'nav'],
        ];
        $four = HeaderLayoutResolver::resolve([], $customFourRow);
        $this->assertSame(['promo', 'utility', 'brand', 'nav'], array_keys($four['rows']));
        $this->assertSame(['menu', 'cta'], $four['rows']['nav']);
        $this->assertSame([], $four['displaced']);
    }

    public function test_switching_from_three_rows_to_two_and_one_row_never_drops_items(): void
    {
        $propsThreeRow = [
            'header_skin' => 'header-sanobar-net',
            'header_rows' => [
                'row1' => ['topbar_social', 'topbar_msgs'],
                'row2' => ['logo', 'search', 'cart'],
                'row3' => ['category', 'menu', 'cta'],
            ],
        ];

        $twoRow = HeaderLayoutResolver::resolve($propsThreeRow);
        $this->assertSame(['topbar_social', 'topbar_msgs'], $twoRow['rows']['topbar']);
        $this->assertContains('logo', $twoRow['rows']['main']);
        $this->assertContains('menu', $twoRow['rows']['main']);
        $this->assertContains('category', $twoRow['displaced'], 'Unsupported item from 3-row header must be surfaced in displaced bucket, not silently dropped');
        $this->assertContains('category', $twoRow['flat_order']);

        $propsOneRow = $propsThreeRow;
        $propsOneRow['header_skin'] = 'default';
        $oneRow = HeaderLayoutResolver::resolve($propsOneRow);
        $this->assertSame(['main'], array_keys($oneRow['rows']));
        $this->assertContains('logo', $oneRow['rows']['main']);
        $this->assertContains('menu', $oneRow['rows']['main']);
        $this->assertContains('category', $oneRow['displaced']);
        $this->assertContains('topbar_msgs', $oneRow['displaced']);
        $this->assertContains('topbar_social', $oneRow['displaced']);
    }

    public function test_sanobar_renderer_reflects_reordered_topbar_and_main_rows(): void
    {
        $props = SharedHeaderSchema::fullDefaultProps('header-sanobar-net');
        $props['topbar_enable'] = true;
        $props['topbar_text'] = 'پیام ویژه بالای صفحه';
        $props['social_links'] = [['network' => 'instagram', 'url' => 'https://instagram.com/example', 'label' => 'Instagram']];
        $props['header_rows'] = [
            'topbar' => ['topbar_social', 'topbar_msgs'],
            'main' => ['menu', 'logo', 'search', 'cta'],
        ];

        $html = SanobarNetHeaderRenderer::render($props, ['block_id' => 'sn-layout-test'], false);

        $socialPos = strpos($html, 'sn-social--topbar');
        $msgPos = strpos($html, 'پیام ویژه بالای صفحه');
        $this->assertNotFalse($socialPos);
        $this->assertNotFalse($msgPos);
        $this->assertLessThan($msgPos, $socialPos, 'topbar_social moved before topbar_msgs must render first in topbar');

        $navPos = strpos($html, '<nav class="sn-nav"');
        $brandPos = strpos($html, '<a class="sn-brand"');
        $this->assertNotFalse($navPos);
        $this->assertNotFalse($brandPos);
        $this->assertLessThan($brandPos, $navPos, 'menu moved before logo in main row must render before brand');
    }

    public function test_editor_payload_exposes_labels_and_all_canonical_definitions(): void
    {
        $payload = HeaderLayoutResolver::editorPayload();
        $this->assertArrayHasKey('labels', $payload);
        $this->assertArrayHasKey('definitions', $payload);
        $this->assertArrayHasKey('default', $payload['definitions']);
        $this->assertArrayHasKey('curved', $payload['definitions']);
        $this->assertArrayHasKey('header-salimi-mega', $payload['definitions']);
        $this->assertArrayHasKey('header-sanobar-net', $payload['definitions']);
        $this->assertArrayHasKey('storefront_v1', $payload['definitions']);
    }
}
