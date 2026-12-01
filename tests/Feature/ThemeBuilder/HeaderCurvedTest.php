<?php

namespace Tests\Feature\ThemeBuilder;

use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use App\Services\ThemeBuilder\BlockRenderer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessCatalog;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessDecision;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessGate;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Header\HeaderDataResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;
use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;
use Tests\TestCase;

class HeaderCurvedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        BlockRegistry::resetHostTypes();
        AssetAccessCatalog::flush();
    }

    public function test_curved_header_renders_three_rows_medallion_persian_badge_split_menu_and_sticky_classes(): void
    {
        $grant = SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]);
        $renderer = (new BlockRenderer())->setContext([
            'current_url' => '/shop',
            'site_entitlements' => $grant,
        ]);

        $props = array_merge(SharedHeaderSchema::defaultProps('curved'), [
            'logo_text' => 'فروشگاه نمونه',
            'logo_image' => '/images/logo.png',
            'nav_links' => [
                ['label' => 'صفحه اصلی', 'url' => '/', 'icon' => 'home'],
                ['label' => 'فروشگاه', 'url' => '/shop', 'icon' => 'shopping-bag'],
                ['label' => 'تخفیف‌ها', 'url' => '/offers', 'icon' => 'tag'],
                ['label' => 'وبلاگ', 'url' => '/blog', 'icon' => 'book-open'],
                ['label' => 'درباره ما', 'url' => '/about', 'icon' => 'info'],
                ['label' => 'تماس با ما', 'url' => '/contact', 'icon' => 'phone'],
            ],
        ]);

        $html = $renderer->renderBlock([
            'type' => 'nav_header',
            'id' => 'curved_1',
            'props' => $props,
        ]);

        // Root skin & scroll classes
        $this->assertStringContainsString('tb-header-skin--curved', $html);
        $this->assertStringContainsString('tb-hdr-curved--hide-circle-scroll', $html);
        $this->assertStringContainsString('dir="rtl"', $html);

        // Row 1: Top bar
        $this->assertStringContainsString('tb-curved-topbar', $html);
        $this->assertStringContainsString('tb-curved-topbar-links', $html);
        $this->assertStringContainsString('پیگیری سفارش', $html);
        $this->assertStringContainsString('tb-curved-topbar-social', $html);

        // Row 2: Main white capsule + center logo + special badge + auth + search + cart
        $this->assertStringContainsString('tb-hdr-curved-main', $html);
        $this->assertStringContainsString('tb-hdr-curved-wing-start', $html);
        $this->assertStringContainsString('tb-hdr-curved-center', $html);
        $this->assertStringContainsString('tb-hdr-curved-wing-end', $html);
        $this->assertStringContainsString('tb-hdr-curved-auth-btn', $html);
        $this->assertStringContainsString('ورود / ثبت نام', $html);
        $this->assertStringContainsString('tb-hdr-curved-badge', $html);
        $this->assertStringContainsString('tb-hdr-curved-scooter-svg', $html);
        $this->assertStringContainsString('width="41" height="24"', $html);
        $this->assertStringContainsString('ارسال روز', $html);
        $this->assertStringContainsString('جستجو کردن...', $html);
        $this->assertStringContainsString('tb-hdr-curved-cart-btn', $html);
        $this->assertStringContainsString('tb-nav-header-toggle', $html);

        // Row 3: Bottom ribbon split across start and end 45% wings
        $this->assertStringContainsString('tb-hdr-curved-ribbon', $html);
        $this->assertStringContainsString('tb-hdr-curved-ribbon-wing--start', $html);
        $this->assertStringContainsString('tb-hdr-curved-ribbon-wing--end', $html);

        $startPos = strpos($html, 'tb-hdr-curved-ribbon-wing--start');
        $endPos = strpos($html, 'tb-hdr-curved-ribbon-wing--end');
        $rightSegment = substr($html, $startPos, $endPos - $startPos);
        $leftSegment = substr($html, $endPos);

        $this->assertStringContainsString('صفحه اصلی', $rightSegment);
        $this->assertStringContainsString('فروشگاه', $rightSegment);
        $this->assertStringContainsString('تخفیف‌ها', $rightSegment);
        $this->assertStringContainsString('وبلاگ', $leftSegment);
        $this->assertStringContainsString('درباره ما', $leftSegment);
        $this->assertStringContainsString('تماس با ما', $leftSegment);

        // Zero external URLs or FontAwesome classes
        $this->assertStringNotContainsString('niasel.ir', $html);
        $this->assertStringNotContainsString('proelement.ir', $html);
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*\b(fas|fab|far|fa-)/', $html);

        // CSS checks: 114px topbar, 364x325 SVG mask medallion, 239px #F5F5F5 circle, 0.8 logo scale
        $css = (string) file_get_contents(ThemeRuntimeServiceProvider::cssHeaderPath());
        $this->assertStringContainsString('.tb-header-skin--curved .tb-hdr-curved-main::before', $css);
        $this->assertStringContainsString('width: 364px;', $css);
        $this->assertStringContainsString('height: 325px;', $css);
        $this->assertStringContainsString('top: -110px;', $css);
        $this->assertStringContainsString('width: 239px;', $css);
        $this->assertStringContainsString('height: 239px;', $css);
        $this->assertStringContainsString('#F5F5F5', $css);
        $this->assertStringContainsString('z-index: 1000;', $css);
        $this->assertStringContainsString('transition: all 0.3s linear;', $css);
        $this->assertStringContainsString('transform: scale(var(--tb-curved-sticky-logo-scale, 0.8));', $css);
        $this->assertStringNotContainsString('niasel.ir', $css);
        $this->assertStringNotContainsString('proelement.ir', $css);
    }

    public function test_adr091_isolation_blocks_curved_without_grant_and_keeps_other_skins_untouched(): void
    {
        $nobody = SiteAssetEntitlements::none();

        // 1. Access gate and HeaderSkinPolicy deny without grant
        $this->assertFalse(AssetAccessGate::isSkinAllowed('curved', $nobody));
        $this->assertFalse(AssetAccessGate::isSkinAllowed('curved', SiteAssetEntitlements::platformDesigner()));
        $decisionDenied = AssetAccessGate::decideHeader(HeaderSkinPolicy::CURVED_PRESET, $nobody);
        $this->assertNotNull($decisionDenied);
        $this->assertFalse($decisionDenied->allowed());
        $this->assertSame(AssetAccessDecision::STATE_HIDDEN, $decisionDenied->state);

        // 2. Grant unlocks access gate and skin policy
        $granted = SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]);
        $this->assertTrue(AssetAccessGate::isSkinAllowed('curved', $granted));
        $decisionAllowed = AssetAccessGate::decideHeader(HeaderSkinPolicy::CURVED_PRESET, $granted);
        $this->assertNotNull($decisionAllowed);
        $this->assertTrue($decisionAllowed->allowed());
        $this->assertSame(AssetAccessDecision::STATE_AVAILABLE, $decisionAllowed->state);

        // 3. Renderer demotes curved to default and emits zero curved classes/vars when ungranted
        $htmlDenied = (new BlockRenderer())->setContext(['site_entitlements' => $nobody])->renderBlock([
            'type' => 'nav_header',
            'id' => 'curved_denied',
            'props' => [
                '_preset_slug' => HeaderSkinPolicy::CURVED_PRESET,
                'header_skin' => 'curved',
                'curved_ribbon_bg' => '#3060CB',
                'curved_badge_text' => 'ارسال روز',
                'logo_text' => 'برند',
            ],
        ]);
        $markupDenied = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $htmlDenied);
        $this->assertStringNotContainsString('tb-header-skin--curved', $markupDenied);
        $this->assertStringNotContainsString('tb-hdr-curved-main', $markupDenied);
        $this->assertStringNotContainsString('--tb-curved-', $markupDenied);

        // 4. Data resolver strips curved props without grant
        $resolvedDenied = HeaderDataResolver::resolve([
            'header_skin' => 'curved',
            'curved_ribbon_bg' => '#3060CB',
            'curved_badge_text' => 'ارسال روز',
        ], ['site_entitlements' => $nobody]);
        $this->assertSame('default', $resolvedDenied['header_skin']);
        $this->assertArrayNotHasKey('curved_ribbon_bg', $resolvedDenied['raw_props']);
        $this->assertArrayNotHasKey('curved_badge_text', $resolvedDenied['raw_props']);

        // 5. Other skins (default, modern, glass_nimbus) have zero curved markup/vars
        $glassGrant = SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::GLASS_GRANT]);
        foreach ([
            ['skin' => 'default', 'ent' => $nobody, 'extra' => []],
            ['skin' => 'modern', 'ent' => $nobody, 'extra' => []],
            ['skin' => 'glass_nimbus', 'ent' => $glassGrant, 'extra' => ['_preset_slug' => HeaderSkinPolicy::GLASS_PRESET]],
        ] as $case) {
            $html = (new BlockRenderer())->setContext(['site_entitlements' => $case['ent']])->renderBlock([
                'type' => 'nav_header',
                'id' => 'iso_' . $case['skin'],
                'props' => array_merge(['header_skin' => $case['skin'], 'logo_text' => 'برند'], $case['extra']),
            ]);
            $markup = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $html);
            $this->assertStringNotContainsString('tb-header-skin--curved', $markup);
            $this->assertStringNotContainsString('tb-hdr-curved-', $markup);
            $this->assertStringNotContainsString('--tb-curved-', $markup);
        }
    }

    public function test_inspector_isolates_curved_option_and_fields_to_granted_sites_with_header_skin_condition(): void
    {
        $definition = ['schema' => SharedHeaderSchema::schema()];
        $curvedKeys = [
            'curved_show_badge',
            'curved_badge_text',
            'curved_badge_icon',
            'curved_badge_url',
            'curved_capsule_bg',
            'curved_medallion_bg',
            'curved_inner_circle_bg',
            'curved_ribbon_bg',
            'curved_ribbon_text_color',
            'curved_topbar_accent_color',
            'curved_topbar_social_bg',
            'curved_pill_radius',
            'curved_hide_circle_on_scroll',
            'curved_sticky_logo_scale',
        ];

        // Without grant: curved option and all 14 curved fields are completely absent
        $denied = InspectorFieldRegistry::normalizeDefinition($definition, SiteAssetEntitlements::none());
        $this->assertArrayNotHasKey('curved', $denied['schema']['header_skin']['options']);
        foreach ($curvedKeys as $key) {
            $this->assertArrayNotHasKey($key, $denied['schema'], "Ungranted inspector leaked {$key}");
        }

        // With grant: curved option appears and every curved field is strictly conditioned on header_skin = curved
        $granted = InspectorFieldRegistry::normalizeDefinition(
            $definition,
            SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT])
        );
        $this->assertArrayHasKey('curved', $granted['schema']['header_skin']['options']);
        $this->assertSame('هدر منحنی', $granted['schema']['header_skin']['options']['curved']);
        foreach ($curvedKeys as $key) {
            $this->assertArrayHasKey($key, $granted['schema'], "Granted inspector missing {$key}");
            $this->assertSame(
                'curved',
                $granted['schema'][$key]['condition']['header_skin'] ?? null,
                "{$key} must require header_skin === 'curved'"
            );
        }
    }

    public function test_migration_registers_header_curved_in_canvas_header_presets_idempotently(): void
    {
        $this->artisan('migrate', ['--force' => true]);

        $preset = CanvasHeaderPreset::query()->where('slug', HeaderSkinPolicy::CURVED_PRESET)->first();
        $this->assertNotNull($preset);
        $this->assertSame('هدر منحنی', $preset->title);
        $this->assertSame('paid', $preset->access_type);
        $this->assertSame(490000, (int) $preset->price);
        $this->assertSame('nav_header', $preset->blocks[0]['type'] ?? null);
        $this->assertSame('curved', $preset->blocks[0]['props']['header_skin'] ?? null);
        $this->assertSame('ارسال روز', $preset->blocks[0]['props']['curved_badge_text'] ?? null);

        $version = CanvasAssetVersion::query()
            ->where('asset_kind', AssetRef::KIND_HEADER)
            ->where('asset_slug', HeaderSkinPolicy::CURVED_PRESET)
            ->where('version', '1.3.0')
            ->first();
        $this->assertNotNull($version);
        $this->assertSame('curved', $version->snapshot_summary['header_skin'] ?? null);

        // Idempotent re-run preserves admin edits
        $preset->update(['price' => 750000, 'is_active' => false]);
        $migration = require database_path('migrations/2026_12_01_120000_register_curved_canvas_header_preset.php');
        $migration->up();

        $preset->refresh();
        $this->assertSame(750000, (int) $preset->price);
        $this->assertFalse((bool) $preset->is_active);
    }
}
