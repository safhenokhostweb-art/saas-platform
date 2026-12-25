<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer;
use App\Services\AssetProvisioning\HtmlTailwindToCanvasAdapter;
use SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy;
use SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;
use SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog;
use Tests\TestCase;

class ImportGoldenTest extends TestCase
{
    private const HEADER_HTML = <<<'HTML'
<header class="sticky top-0 bg-slate-900 text-white h-16">
  <a href="/" class="brand">آکمه</a>
  <nav><ul><li><a href="/shop" class="active">فروشگاه</a></li><li><a href="/about">درباره</a></li></ul></nav>
</header>
HTML;

    private const FOOTER_HTML = <<<'HTML'
<footer class="bg-slate-950 text-slate-200 py-12">
  <div class="brand"><span>آکمه</span><p>فروشگاه تخصصی</p></div>
  <div class="columns">
    <div><h3>دسترسی</h3><ul><li><a href="/about">درباره</a></li></ul></div>
  </div>
  <div class="social"><a href="https://instagram.com/acme">اینستاگرام</a></div>
  <p class="copyright">© 2026 آکمه</p>
</footer>
HTML;

    private const SECTION_HTML = <<<'HTML'
<section class="py-16 bg-slate-900 text-white text-center">
  <span class="badge">جدید</span>
  <h1>ساخت سریع فروشگاه</h1>
  <p>پلتفرم کامل برای راه‌اندازی فروشگاه آنلاین شما</p>
  <div class="cta"><a class="btn btn-primary" href="/signup">شروع کنید</a></div>
</section>
HTML;

    public function test_canonical_facade_golden_matches_extractor_and_region_adapters_for_all_regions(): void
    {
        $adapter = app(HtmlTailwindToCanvasAdapter::class);
        $extractor = $adapter->extractor();
        $registry = $adapter->regionRegistry();

        foreach ([
            'header' => self::HEADER_HTML,
            'footer' => self::FOOTER_HTML,
            'section' => self::SECTION_HTML,
        ] as $kind => $html) {
            $raw = ['kind' => $kind, 'html' => $html];
            $converted = $adapter->convert($raw);

            $ir = $extractor->extract($raw);
            $binding = $registry->adapt($ir, new ImportContext($kind, $kind, 'both', FidelityModePolicy::MODE_CANONICAL));

            $this->assertNotNull($binding, $kind);
            $this->assertSame([$binding->toBlock()], $converted['blocks'], $kind);
            $this->assertSame($ir->warningMessages(), $converted['warnings'], $kind);
            $this->assertSame($binding->meta, $converted['meta'], $kind);
            $this->assertSame('html', $converted['meta']['source'], $kind);
            $this->assertSame($kind, $converted['meta']['resolved_kind'], $kind);

            // Fidelity payload stays immutable across conversion + adaptation.
            $irAgain = $extractor->extract($raw);
            $this->assertSame($irAgain->fidelity->toArray(), $ir->fidelity->toArray(), $kind);
        }
    }

    public function test_canonical_header_golden_preserves_existing_props_meta_and_region_part_status(): void
    {
        $adapter = app(HtmlTailwindToCanvasAdapter::class);
        $result = $adapter->convert(['kind' => 'header', 'html' => self::HEADER_HTML]);
        $props = $result['blocks'][0]['props'];

        $this->assertSame('nav_header', $result['blocks'][0]['type']);
        $this->assertSame('default', $props['header_skin']);
        $this->assertSame('canonical', $props['custom_render_mode']);
        $this->assertSame('آکمه', $props['logo_text']);
        $this->assertSame('rtl', $props['direction']);
        $this->assertSame(['فروشگاه', 'درباره'], array_column($props['nav_links'], 'label'));
        $this->assertSame(
            [
                'source',
                'detected_kind',
                'resolved_kind',
                'features',
                'theme_tokens',
                'keyframes',
                'has_custom_css',
                'part_status',
            ],
            array_keys($result['meta']),
        );
        $this->assertSame(['top_header' => 'imported', 'mobile_bottom_bar' => 'base_fallback'], $result['meta']['part_status']);
    }

    public function test_canonical_footer_and_section_golden_hydrate_region_props_and_meta(): void
    {
        $adapter = app(HtmlTailwindToCanvasAdapter::class);

        $footer = $adapter->convert(['kind' => 'footer', 'html' => self::FOOTER_HTML]);
        $footerProps = $footer['blocks'][0]['props'];
        $this->assertSame('nav_footer', $footer['blocks'][0]['type']);
        $this->assertSame('آکمه', $footerProps['logo_text']);
        $this->assertSame('فروشگاه تخصصی', $footerProps['tagline']);
        $this->assertStringContainsString('آکمه', $footerProps['copyright']);
        $this->assertSame('rtl', $footerProps['direction']);
        $this->assertSame(['footer' => 'imported'], $footer['meta']['part_status']);
        $this->assertNotSame([], FooterStyleCatalog::all());
        $this->assertNotSame([], FooterStyleCatalog::fullDefaultProps('default'));

        $section = $adapter->convert(['kind' => 'section', 'html' => self::SECTION_HTML]);
        $sectionProps = $section['blocks'][0]['props'];
        $this->assertSame('section', $section['blocks'][0]['type']);
        $this->assertSame('rtl', $sectionProps['direction']);
        $this->assertContains('heading', array_column($sectionProps['blocks'], 'type'));
        $this->assertSame(['section' => 'imported'], $section['meta']['part_status']);
        $this->assertNotSame([], SectionStyleCatalog::all());
        $this->assertNotSame([], SectionStyleCatalog::fullDefaultProps('default'));
    }

    public function test_full_fidelity_header_footer_and_section_golden_preserve_fidelity_and_region_meta(): void
    {
        $adapter = app(HtmlTailwindToCanvasAdapter::class);

        $header = $adapter->convert([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => self::HEADER_HTML,
            'css' => '.brand { color: #fbbf24; }',
        ]);
        $headerProps = $header['blocks'][0]['props'];
        $this->assertSame('nav_header', $header['blocks'][0]['type']);
        $this->assertSame('full_fidelity', $headerProps['custom_render_mode']);
        $this->assertStringContainsString('class="brand"', $headerProps['custom_html']);
        $this->assertStringContainsString('.brand', $headerProps['custom_css']);
        $this->assertSame('آکمه', $headerProps['logo_text']);
        $this->assertSame(['top_header' => 'imported'], $header['meta']['part_status']);
        $this->assertTrue($header['meta']['full_fidelity']);
        $this->assertSame(
            [
                'source',
                'full_fidelity',
                'detected_kind',
                'resolved_kind',
                'title',
                'suggested_slug',
                'theme_tokens',
                'custom_css_vars',
                'custom_links',
                'custom_texts',
                'has_custom_css',
                'has_custom_js',
                'part_status',
            ],
            array_keys($header['meta']),
        );

        $footer = $adapter->convert([
            'kind' => 'footer',
            'full_fidelity' => true,
            'html' => self::FOOTER_HTML,
            'css' => 'footer { border-top: 2px solid #1e293b; }',
        ]);
        $footerProps = $footer['blocks'][0]['props'];
        $this->assertSame('nav_footer', $footer['blocks'][0]['type']);
        $this->assertSame('full_fidelity', $footerProps['custom_render_mode']);
        $this->assertStringContainsString('class="brand"', $footerProps['custom_html']);
        $this->assertStringContainsString('border-top', $footerProps['custom_css']);
        $this->assertSame('آکمه', $footerProps['logo_text']);
        $this->assertSame(['footer' => 'imported'], $footer['meta']['part_status']);
        $this->assertStringContainsString('فوتر با', implode(' ', $footer['warnings']));

        $section = $adapter->convert([
            'kind' => 'section',
            'full_fidelity' => true,
            'html' => self::SECTION_HTML,
            'css' => 'section h1 { color: #a7f3d0; }',
        ]);
        $sectionProps = $section['blocks'][0]['props'];
        $this->assertSame('section', $section['blocks'][0]['type']);
        $this->assertSame('full_fidelity', $sectionProps['custom_render_mode']);
        $this->assertStringContainsString('ساخت سریع فروشگاه', $sectionProps['custom_html']);
        $this->assertStringContainsString('color: #a7f3d0', $sectionProps['custom_css']);
        $this->assertContains('heading', array_column($sectionProps['blocks'], 'type'));
        $this->assertSame(['section' => 'imported'], $section['meta']['part_status']);
    }

    public function test_normalizer_and_render_policy_share_full_fidelity_rules(): void
    {
        $normalizer = app(CanvasAssetPayloadNormalizer::class);

        $header = [
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => self::HEADER_HTML,
            'custom_render_mode' => 'full_fidelity',
        ];
        $normalized = $normalizer->normalize($header, 'header');
        $props = $normalized['blocks'][0]['props'];
        $this->assertSame('full_fidelity', $props['custom_render_mode']);
        $this->assertTrue(FidelityModePolicy::isFullFidelity($props));

        // Invalid mode normalizes through the single policy.
        $invalid = $normalizer->normalize([
            'type' => 'nav_header',
            'props' => array_replace(SharedHeaderSchema::fullDefaultProps('default'), [
                'custom_render_mode' => 'totally_invalid',
                'custom_html' => '<header class="brand">آکمه</header>',
            ]),
        ], 'header');
        $this->assertSame('canonical', $invalid['blocks'][0]['props']['custom_render_mode']);
        $this->assertFalse(FidelityModePolicy::isFullFidelity($invalid['blocks'][0]['props']));

        // Corporate header is canonical-only even when full_fidelity props exist.
        $corporateProps = SharedHeaderSchema::fullDefaultProps('default');
        $corporateProps['header_skin'] = 'corporate_v1';
        $corporateProps['custom_render_mode'] = 'full_fidelity';
        $corporateProps['custom_html'] = '<header>Corporate</header>';
        $this->assertFalse(FidelityModePolicy::isFullFidelity($corporateProps, 'corporate_v1'));
        $this->assertFalse(FidelityModePolicy::isFullFidelity($corporateProps));
        $this->assertSame(
            FidelityModePolicy::MODE_CANONICAL,
            FidelityModePolicy::resolveImportMode(['full_fidelity' => true], 'corporate_v1'),
        );
        $this->assertTrue(FidelityModePolicy::isFullFidelity($props));
    }

    public function test_shared_header_schema_curated_panels_and_hidden_fields(): void
    {
        $schema = SharedHeaderSchema::schema();

        // header_order must declare panel => 'advanced'
        $this->assertArrayHasKey('header_order', $schema);
        $this->assertSame('advanced', $schema['header_order']['panel'] ?? null);

        // asset_version must declare panel => 'advanced' and hidden => true
        $this->assertArrayHasKey('asset_version', $schema);
        $this->assertSame('advanced', $schema['asset_version']['panel'] ?? null);
        $this->assertTrue($schema['asset_version']['hidden'] ?? false);

        // Every field that declares a panel must use one of the three curated tabs.
        $validPanels = ['content', 'style', 'advanced'];
        foreach ($schema as $fieldName => $fieldDef) {
            if (isset($fieldDef['panel'])) {
                $this->assertContains(
                    $fieldDef['panel'],
                    $validPanels,
                    sprintf("Field '%s' uses invalid panel '%s'; expected one of: %s", $fieldName, $fieldDef['panel'], implode(', ', $validPanels))
                );
            }
        }
    }

    public function test_header_import_maps_to_base_header_with_default_skin(): void
    {
        $adapter = app(HtmlTailwindToCanvasAdapter::class);

        // Canonical header import maps to nav_header with header_skin = 'default'.
        $result = $adapter->convert(['kind' => 'header', 'html' => self::HEADER_HTML]);
        $this->assertSame('nav_header', $result['blocks'][0]['type']);
        $this->assertSame('default', $result['blocks'][0]['props']['header_skin']);
        $this->assertSame('canonical', $result['blocks'][0]['props']['custom_render_mode']);

        // Full-fidelity header import also maps to nav_header but with full_fidelity render mode.
        $full = $adapter->convert([
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => self::HEADER_HTML,
            'css' => '.brand { color: #fbbf24; }',
        ]);
        $this->assertSame('nav_header', $full['blocks'][0]['type']);
        $this->assertSame('default', $full['blocks'][0]['props']['header_skin']);
        $this->assertSame('full_fidelity', $full['blocks'][0]['props']['custom_render_mode']);
    }
}
