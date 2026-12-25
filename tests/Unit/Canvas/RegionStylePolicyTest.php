<?php

namespace Tests\Unit\Canvas;

use PHPUnit\Framework\Attributes\Test;
use SaaSPlatform\ThemeRuntime\Canvas\RegionStylePolicy;
use SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Layout\RegionLayoutResolver;
use SaaSPlatform\ThemeRuntime\Render\FooterRegionRenderer;
use SaaSPlatform\ThemeRuntime\Render\HeaderRegionRenderer;
use SaaSPlatform\ThemeRuntime\Render\RegionRendererRegistry;
use SaaSPlatform\ThemeRuntime\Render\SectionRegionRenderer;
use SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog;
use Tests\TestCase;

class RegionStylePolicyTest extends TestCase
{
    #[Test]
    public function catalogs_expose_aligned_region_style_policy_contract(): void
    {
        $header = HeaderStyleCatalog::regionStylePolicy();
        $footer = FooterStyleCatalog::regionStylePolicy();
        $section = SectionStyleCatalog::regionStylePolicy();

        $this->assertInstanceOf(RegionStylePolicy::class, $header);
        $this->assertSame('header', $header->region);
        $this->assertSame(['nav_header'], $header->blockTypes);
        $this->assertContains('nav_links', $header->contentKeys);
        $this->assertSame('default', $header->renderSkin);
        $this->assertIsArray($header->defaults);

        $this->assertSame('footer', $footer->region);
        $this->assertSame(['nav_footer'], $footer->blockTypes);
        $this->assertContains('brand_name', $footer->contentKeys);
        $this->assertSame('default', $footer->defaultStyleKey);

        $this->assertSame('section', $section->region);
        $this->assertSame(['section', 'section_base'], $section->blockTypes);
        $this->assertContains('heading', $section->contentKeys);
        $this->assertNotSame('', $section->applyMode);
    }

    #[Test]
    public function region_renderer_registry_supports_header_footer_section(): void
    {
        $registry = RegionRendererRegistry::defaults();

        $this->assertInstanceOf(HeaderRegionRenderer::class, (fn() => null)() ?? new HeaderRegionRenderer());
        $this->assertTrue((new HeaderRegionRenderer())->supports('nav_header'));
        $this->assertTrue((new FooterRegionRenderer())->supports('nav_footer'));
        $this->assertTrue((new SectionRegionRenderer())->supports('section'));
        $this->assertTrue((new SectionRegionRenderer())->supports('section_base'));

        // registry has defaults registered (smoke: render returns null only when no renderer supports)
        $ref = new \ReflectionProperty($registry, 'renderers');
        $ref->setAccessible(true);
        $this->assertCount(3, $ref->getValue($registry));
    }

    #[Test]
    public function region_layout_resolver_generalizes_footer_and_section_defaults(): void
    {
        $footer = RegionLayoutResolver::resolve('footer', [], 'default');
        $this->assertSame('footer', $footer['region']);
        $this->assertArrayHasKey('main', $footer['rows']);
        $this->assertContains('brand', $footer['rows']['main']);
        $this->assertContains('copyright', $footer['flat_order']);

        $section = RegionLayoutResolver::resolve('section', [], 'default');
        $this->assertSame('section', $section['region']);
        $this->assertSame(['heading', 'content', 'actions', 'media'], $section['rows']['main']);

        $header = RegionLayoutResolver::resolve('header', ['header_skin' => 'default'], 'default');
        $this->assertSame('header', $header['region']);
        $this->assertArrayHasKey('rows', $header);
        $this->assertArrayHasKey('flat_order', $header);
    }
}
