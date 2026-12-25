<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\HtmlTailwindToCanvasAdapter;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionRegistry;
use Tests\TestCase;

class RegionAdapterContractTest extends TestCase
{
    private function extractor(): \App\Services\AssetProvisioning\HtmlToIrExtractor
    {
        return app(HtmlTailwindToCanvasAdapter::class)->extractor();
    }

    public function test_region_registry_exposes_region_adapters_with_aliases_and_unsupported_diagnostic(): void
    {
        $registry = app(HtmlTailwindToCanvasAdapter::class)->regionRegistry();
        $this->assertInstanceOf(RegionRegistry::class, $registry);
        $this->assertTrue($registry->has('header'));
        $this->assertTrue($registry->has('footer'));
        $this->assertTrue($registry->has('section'));
        $this->assertSame(['header', 'footer', 'section'], $registry->kinds());
        $this->assertSame('footer', $registry->forKind('nav_footer')?->kind());
        $this->assertSame('section', $registry->forKind('section_base')?->kind());
        $this->assertNull($registry->forKind('slider'));
        $this->assertSame('import.unsupported_region', RegionRegistry::unsupportedDiagnostic('slider')->code);

        $ir = $this->extractor()->extract([
            'kind' => 'header',
            'html' => '<header class="bg-slate-900 text-white"><a class="brand" href="/">آکمه</a><nav><ul><li><a href="/">خانه</a></li></ul></nav></header>',
        ]);
        $this->assertNull($registry->adapt($ir, new ImportContext('slider', 'slider', 'both', 'canonical')));
    }

    public function test_footer_adapter_hydrates_canonical_region_from_ir_and_reports_footer_part_status(): void
    {
        $extractor = $this->extractor();
        $html = <<<'HTML'
<footer class="bg-slate-950 text-slate-200 py-12">
  <div class="brand"><span>آکمه</span><p>فروشگاه تخصصی</p></div>
  <div class="columns">
    <div><h3>دسترسی</h3><ul><li><a href="/about">درباره</a></li></ul></div>
  </div>
  <p class="copyright">© 2026 آکمه</p>
</footer>
HTML;
        $ir = $extractor->extract(['kind' => 'footer', 'html' => $html]);
        $before = $ir->toArray();
        $registry = app(HtmlTailwindToCanvasAdapter::class)->regionRegistry();
        $binding = $registry->adapt($ir, new ImportContext('footer', 'footer', 'both', 'canonical'));

        $this->assertNotNull($binding);
        $this->assertSame('footer', $binding->region);
        $this->assertSame('nav_footer', $binding->blockType);
        $this->assertSame(['footer' => 'imported'], $binding->partStatus);
        $this->assertSame(['footer' => 'imported'], $binding->meta['part_status']);
        $this->assertSame('آکمه', $binding->props['logo_text']);
        $this->assertSame('فروشگاه تخصصی', $binding->props['tagline']);
        $this->assertStringContainsString('آکمه', $binding->props['copyright']);
        $this->assertNotSame([], $binding->props['columns']);
        $this->assertSame($before, $ir->toArray());
        $this->assertStringContainsString('آکمه', $ir->fidelity->html);
    }

    public function test_section_adapter_hydrates_nested_blocks_and_reports_section_part_status(): void
    {
        $html = <<<'HTML'
<section class="py-16 bg-slate-900 text-white text-center">
  <span class="badge">جدید</span>
  <h1>ساخت سریع فروشگاه</h1>
  <p>پلتفرم کامل برای راه‌اندازی فروشگاه آنلاین شما</p>
  <div class="cta"><a class="btn btn-primary" href="/signup">شروع کنید</a></div>
</section>
HTML;
        $extractor = $this->extractor();
        $ir = $extractor->extract(['kind' => 'section', 'html' => $html]);
        $before = $ir->toArray();
        $binding = app(HtmlTailwindToCanvasAdapter::class)->regionRegistry()->adapt(
            $ir,
            new ImportContext('section', 'section', 'both', 'canonical'),
        );

        $this->assertNotNull($binding);
        $this->assertSame('section', $binding->region);
        $this->assertSame('section', $binding->blockType);
        $this->assertSame(['section' => 'imported'], $binding->partStatus);
        $this->assertSame(['section' => 'imported'], $binding->meta['part_status']);
        $types = array_column($binding->props['blocks'], 'type');
        $this->assertContains('heading', $types);
        $this->assertContains('text', $types);
        $this->assertContains('button_list', $types);
        $this->assertSame($before, $ir->toArray());
    }

    public function test_full_fidelity_adapters_set_their_own_region_part_status(): void
    {
        $extractor = $this->extractor();
        $registry = app(HtmlTailwindToCanvasAdapter::class)->regionRegistry();

        $footerIr = $extractor->extract([
            'kind' => 'footer',
            'full_fidelity' => true,
            'html' => '<footer class="bg-slate-950 text-white"><div class="brand"><span>آکمه</span></div><p>© 2026</p></footer>',
            'css' => 'footer { border-top: 1px solid #334155; }',
        ]);
        $footer = $registry->adapt($footerIr, new ImportContext('footer', 'footer', 'both', 'full_fidelity'));
        $this->assertNotNull($footer);
        $this->assertSame(['footer' => 'imported'], $footer->meta['part_status']);
        $this->assertSame('full_fidelity', $footer->props['custom_render_mode']);
        $this->assertStringContainsString('class="brand"', $footer->props['custom_html']);
        $this->assertStringContainsString('border-top', $footer->props['custom_css']);
        $this->assertTrue($footer->meta['full_fidelity']);
        $this->assertArrayNotHasKey('top_header', $footer->meta['part_status']);

        $sectionIr = $extractor->extract([
            'kind' => 'section',
            'full_fidelity' => true,
            'html' => '<section class="py-12 bg-emerald-950 text-white"><h2>ویژگی‌ها</h2><p>توضیح کامل</p></section>',
            'css' => 'section h2 { color: #a7f3d0; }',
        ]);
        $section = $registry->adapt($sectionIr, new ImportContext('section', 'section', 'both', 'full_fidelity'));
        $this->assertNotNull($section);
        $this->assertSame(['section' => 'imported'], $section->meta['part_status']);
        $this->assertSame('full_fidelity', $section->props['custom_render_mode']);
        $this->assertArrayNotHasKey('footer', $section->meta['part_status']);
    }

    public function test_region_style_policy_contract_is_additive_and_preserves_current_catalogs(): void
    {
        $footer = \SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog::stylePolicy();
        $this->assertSame('footer', $footer->region);
        $this->assertSame(['nav_footer'], $footer->blockTypes);
        $this->assertTrue($footer->supportsBlockType('nav_footer'));
        $this->assertTrue($footer->isContentKey('logo_text'));
        $this->assertSame(\SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog::contentKeys(), $footer->contentKeys);
        $this->assertSame(\SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog::regionStylePolicy()->toArray(), $footer->toArray());
        $this->assertArrayHasKey('default', \SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog::all());
        $this->assertNotEmpty(\SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog::fullDefaultProps('default'));

        $section = \SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog::stylePolicy();
        $this->assertSame('section', $section->region);
        $this->assertSame('section', $section->primaryBlockType());
        $this->assertTrue($section->supportsBlockType('section_base'));
        $this->assertTrue($section->isContentKey('heading'));
        $this->assertSame(\SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog::contentKeys(), $section->contentKeys);
        $this->assertArrayHasKey('default', \SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog::all());
    }
}
