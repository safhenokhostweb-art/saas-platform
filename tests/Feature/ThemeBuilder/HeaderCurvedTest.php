<?php

namespace Tests\Feature\ThemeBuilder;

use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use App\Services\ThemeBuilder\BlockRenderer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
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
            'curved_circle_bg_image',
            'curved_circle_overlay_color',
            'curved_circle_overlay_opacity',
            'curved_circle_show_logo',
        ];

        // Without grant: curved option and all 18 curved fields are completely absent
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
        // Bootstrap the schema only when this isolated run has no tables yet;
        // replaying `migrate` on a database whose DDL outlived a rolled-back
        // transaction is what creates duplicate-table errors. The provisioning
        // migration itself is idempotent, so running it directly is safe.
        if (!Schema::hasTable('canvas_header_presets')) {
            $this->artisan('migrate', ['--force' => true]);
        }
        $migration = require database_path('migrations/2026_12_01_120000_register_curved_canvas_header_preset.php');
        $migration->up();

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
        $migration->up();

        $preset->refresh();
        $this->assertSame(750000, (int) $preset->price);
        $this->assertFalse((bool) $preset->is_active);
    }

    /** Render the curved header with the preset defaults plus overrides. */
    private function renderCurved(array $overrides = [], array $context = []): string
    {
        $props = array_merge(SharedHeaderSchema::defaultProps('curved'), $overrides);
        $context = array_replace([
            'current_url' => '/shop',
            'site_entitlements' => SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]),
        ], $context);

        return (new BlockRenderer())->setContext($context)->renderBlock([
            'type' => 'nav_header',
            'id' => 'curved_fix_' . substr(md5(json_encode($overrides) . json_encode(array_keys($context))), 0, 8),
            'props' => $props,
        ]);
    }

    private function markupOnly(string $html): string
    {
        return (string) preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $html);
    }

    public function test_curved_header_never_prints_the_raw_breakpoint_and_uses_a_clean_svg_trigger(): void
    {
        $html = $this->renderCurved(['burger_breakpoint' => 'tablet']);
        $markup = $this->markupOnly($html);

        // The literal breakpoint value is configuration only — never visible text.
        $visibleText = trim((string) preg_replace('/\s+/u', ' ', strip_tags($markup)));
        $this->assertStringNotContainsString('tablet', $visibleText);
        $this->assertStringNotContainsString('>tablet<', $markup);
        $this->assertStringContainsString('data-tb-burger="tablet"', $markup);

        // The trigger renders the catalog SVG, not an icon-name text node.
        $this->assertMatchesRegularExpression(
            '/class="tb-nav-header-toggle[^"]*"[^>]*>\s*<svg/',
            $markup
        );
        $this->assertStringNotContainsString('>menu</', $markup);

        // Desktop hides the trigger entirely (min-width: 1025px per the fix contract).
        $css = (string) file_get_contents(ThemeRuntimeServiceProvider::cssHeaderPath());
        $this->assertMatchesRegularExpression(
            '/@media \(min-width: 1025px\)\s*\{[^}]*\.tb-header-skin--curved \.tb-nav-header-toggle[^}]*display: none !important;/s',
            $css
        );
    }

    public function test_curved_every_part_carries_inspector_section_targets_for_all_three_tabs(): void
    {
        $html = $this->renderCurved(['show_social_main' => true], ['editor_mode' => true]);
        $markup = $this->markupOnly($html);

        $sections = [
            'topbar', 'menu', 'curved_main', 'curved_center', 'curved_wing_start', 'curved_wing_end',
            'curved_menu_start', 'curved_menu_end', 'curved_badge', 'search', 'login', 'cart', 'social', 'mobile',
        ];
        foreach ($sections as $section) {
            $this->assertStringContainsString('data-inspector-section="' . $section . '"', $markup, "Missing inspector section {$section}");
            $this->assertStringContainsString('data-tb-focus-section="' . $section . '"', $markup, "Missing public focus section {$section}");
        }

        // Exact per-tab fields so the active tab opens the right accordion control.
        $this->assertStringContainsString('data-tb-target-style="curved_circle_bg_image"', $markup);
        $this->assertStringContainsString('data-tb-target-content="logo_image"', $markup);
        $this->assertStringContainsString('data-tb-target-advanced="curved_hide_circle_on_scroll"', $markup);
        $this->assertStringContainsString('data-tb-target-content="curved_badge_text"', $markup);
        $this->assertStringContainsString('data-tb-target-style="topbar_bg"', $markup);
        $this->assertStringContainsString('data-tb-target-advanced="show_social_main"', $markup);

        // On the live site the public section markers stay, editor-only tab targets do not.
        $public = $this->markupOnly($this->renderCurved());
        $this->assertStringContainsString('data-inspector-section="curved_center"', $public);
        $this->assertStringContainsString('data-tb-focus-section="curved_main"', $public);
        $this->assertStringNotContainsString('data-tb-target-content=', $public);
        $this->assertStringNotContainsString('data-tb-target-style=', $public);
        $this->assertStringNotContainsString('data-tb-target-advanced=', $public);
    }

    public function test_curved_search_mode_switches_between_an_input_box_and_the_magnifier_icon(): void
    {
        $input = $this->markupOnly($this->renderCurved([
            'search_mode' => 'input',
            'search_placeholder' => 'جستجوی محصولات',
        ]));
        $this->assertStringContainsString('tb-hdr-curved-search-inline', $input);
        $this->assertStringContainsString('tb-nav-header-search-input', $input);
        $this->assertStringContainsString('placeholder="جستجوی محصولات"', $input);
        $this->assertStringNotContainsString('tb-nav-header-search-wrap--icon', $input);

        $icon = $this->markupOnly($this->renderCurved([
            'search_mode' => 'icon',
            'search_placeholder' => 'جستجوی محصولات',
        ]));
        $this->assertStringContainsString('tb-nav-header-search-wrap--icon', $icon);
        $this->assertStringContainsString('tb-hdr-curved-search-btn', $icon);
        $this->assertStringContainsString('tb-nav-header-search-popover', $icon);
        $this->assertStringNotContainsString('tb-hdr-curved-search-inline', $icon);
    }

    public function test_curved_topbar_renders_authored_text_fields_contact_links_colors_and_height(): void
    {
        $html = $this->markupOnly($this->renderCurved([
            'topbar_text' => 'ارسال رایگان برای خرید بالای ۵۰۰ هزار تومان',
            'topbar_end_text' => 'پشتیبانی ۲۴ ساعته',
            'topbar_phone' => '021-12345678',
            'topbar_email' => 'info@shop.test',
            'topbar_address' => 'تهران، خیابان ولیعصر',
            'topbar_bg' => '#123456',
            'topbar_color' => '#FEDCBA',
            'topbar_height' => 96,
            'topbar_links' => [
                ['label' => 'پیگیری سفارش', 'url' => '/track-order'],
                ['label' => 'سوالات متداول', 'url' => '/faq'],
            ],
        ]));

        foreach ([
            'ارسال رایگان برای خرید بالای ۵۰۰ هزار تومان',
            'پشتیبانی ۲۴ ساعته',
            '021-12345678',
            'info@shop.test',
            'تهران، خیابان ولیعصر',
            'پیگیری سفارش',
            'سوالات متداول',
        ] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $this->assertStringContainsString('tel:02112345678', $html);
        $this->assertStringContainsString('mailto:info@shop.test', $html);
        $this->assertStringContainsString('background:#123456', $html);
        $this->assertStringContainsString('color:#FEDCBA', $html);
        $this->assertStringContainsString('height:96px', $html);
        $this->assertStringContainsString('--tb-curved-topbar-h:96px', $html);

        // Zero hardcoded fallback links when the author leaves the list empty.
        $textOnly = $this->markupOnly($this->renderCurved([
            'topbar_text' => 'فقط یک پیام',
            'topbar_links' => [],
            'topbar_social_links' => false,
            'show_social_topbar' => false,
        ]));
        $this->assertStringContainsString('فقط یک پیام', $textOnly);
        $this->assertStringNotContainsString('tb-curved-topbar-links', $textOnly);
        $this->assertSame(0, substr_count($textOnly, 'class="tb-curved-topbar-link'));
        preg_match_all('/class="[^"]*\\btb-curved-topbar-social\\b/', $textOnly, $textOnlySocial);
        $this->assertSame(0, count($textOnlySocial[0]));
    }

    public function test_curved_topbar_and_main_social_icons_are_independent(): void
    {
        $cases = [
            'both' => [true, true],
            'topbar_only' => [true, false],
            'main_only' => [false, true],
            'neither' => [false, false],
        ];

        foreach ($cases as $name => [$topbar, $main]) {
            $markup = $this->markupOnly($this->renderCurved([
                'show_social_topbar' => $topbar,
                'show_social_main' => $main,
            ]));
            preg_match_all('/class="[^"]*\btb-curved-topbar-social\b/', $markup, $topbarSocialMatches);
            $this->assertSame(
                $topbar ? 1 : 0,
                count($topbarSocialMatches[0]),
                "Top Bar social visibility wrong in {$name}"
            );
            $this->assertSame(
                $main ? 1 : 0,
                substr_count($markup, 'tb-nav-header-social-wrap'),
                "Main header social visibility wrong in {$name}"
            );
        }

        // Legacy data: when the split keys are absent the previous value seeds
        // each side once, and the two sides no longer influence each other.
        $legacyProps = SharedHeaderSchema::defaultProps('curved');
        unset($legacyProps['show_social_topbar'], $legacyProps['show_social_main']);
        $legacyProps['topbar_social_links'] = false;
        $legacyProps['show_social_in_main_header'] = true;
        $legacyMarkup = $this->markupOnly((new BlockRenderer())->setContext([
            'site_entitlements' => SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]),
        ])->renderBlock([
            'type' => 'nav_header',
            'id' => 'curved_legacy_social',
            'props' => $legacyProps,
        ]));
        preg_match_all('/class="[^"]*\btb-curved-topbar-social\b/', $legacyMarkup, $legacyTopbarSocial);
        $this->assertSame(0, count($legacyTopbarSocial[0]));
        $this->assertSame(1, substr_count($legacyMarkup, 'tb-nav-header-social-wrap'));

        $legacyProps['topbar_social_links'] = true;
        $legacyProps['show_social_in_main_header'] = false;
        $legacyMarkup2 = $this->markupOnly((new BlockRenderer())->setContext([
            'site_entitlements' => SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]),
        ])->renderBlock([
            'type' => 'nav_header',
            'id' => 'curved_legacy_social_2',
            'props' => $legacyProps,
        ]));
        preg_match_all('/class="[^"]*\btb-curved-topbar-social\b/', $legacyMarkup2, $legacyTopbarSocial2);
        $this->assertSame(1, count($legacyTopbarSocial2[0]));
        $this->assertSame(0, substr_count($legacyMarkup2, 'tb-nav-header-social-wrap'));

        // The new split keys win over the legacy keys once authored.
        $markup3 = $this->markupOnly($this->renderCurved([
            'topbar_social_links' => true,
            'show_social_in_main_header' => true,
            'show_social_topbar' => false,
            'show_social_main' => false,
        ]));
        preg_match_all('/class="[^"]*\btb-curved-topbar-social\b/', $markup3, $topbarSocial3);
        $this->assertSame(0, count($topbarSocial3[0]));
        $this->assertSame(0, substr_count($markup3, 'tb-nav-header-social-wrap'));
    }

    public function test_curved_circle_background_image_overlay_and_logo_toggle(): void
    {
        $html = $this->renderCurved([
            'curved_circle_bg_image' => '/media/headers/circle-pattern.jpg',
            'curved_circle_overlay_color' => '#000000',
            'curved_circle_overlay_opacity' => 40,
            'curved_circle_show_logo' => false,
        ]);

        $this->assertStringContainsString('data-tb-curved-circle="image"', $html);
        $this->assertStringContainsString('data-tb-curved-logo="off"', $html);
        $this->assertStringContainsString('--tb-curved-circle-image:url("/media/headers/circle-pattern.jpg")', $html);
        $this->assertStringContainsString('--tb-curved-circle-overlay:rgba(0, 0, 0, 0.4)', $html);

        // Out-of-range opacity clamps to a fully opaque overlay, and the
        // Top Bar height clamps to the documented 200px ceiling.
        $clamped = $this->renderCurved([
            'curved_circle_bg_image' => '/media/headers/circle.png',
            'curved_circle_overlay_color' => '#000000',
            'curved_circle_overlay_opacity' => 250,
            'topbar_height' => 999,
        ]);
        $this->assertStringContainsString('--tb-curved-circle-overlay:rgba(0, 0, 0, 1)', $clamped);
        $this->assertStringContainsString('--tb-curved-topbar-h:200px', $clamped);

        // Default: no image, overlay off, logo visible.
        $plain = $this->renderCurved();
        $this->assertStringContainsString('data-tb-curved-circle="plain"', $plain);
        $this->assertStringNotContainsString('--tb-curved-circle-image', $plain);
        $this->assertStringNotContainsString('--tb-curved-circle-overlay', $plain);
        $this->assertStringNotContainsString('data-tb-curved-logo="off"', $plain);

        // Image without explicit logo toggle keeps the logo above the picture.
        $withLogo = $this->renderCurved(['curved_circle_bg_image' => '/media/headers/circle.png']);
        $this->assertStringContainsString('data-tb-curved-circle="image"', $withLogo);
        $this->assertStringNotContainsString('data-tb-curved-logo="off"', $withLogo);
        $this->assertStringNotContainsString('--tb-curved-circle-overlay', $withLogo);

        // The circle contract: full cover, centered, no repeat, round clipping,
        // decorative layer below the 1000 z-index logo.
        $css = (string) file_get_contents(ThemeRuntimeServiceProvider::cssHeaderPath());
        $this->assertStringContainsString('.tb-header-skin--curved .tb-hdr-curved-main::after', $css);
        $this->assertStringContainsString('background-position: center, center;', $css);
        $this->assertStringContainsString('background-size: cover, cover;', $css);
        $this->assertStringContainsString('background-repeat: no-repeat, no-repeat;', $css);
        $this->assertStringContainsString('border-radius: 50%;', $css);
        $this->assertStringContainsString('overflow: hidden;', $css);
        $this->assertStringContainsString('[data-tb-curved-logo="off"]', $css);

        // Skin isolation: the same props on another skin render nothing curved.
        $modern = $this->markupOnly((new BlockRenderer())->setContext([
            'site_entitlements' => SiteAssetEntitlements::none(),
        ])->renderBlock([
            'type' => 'nav_header',
            'id' => 'curved_iso_image',
            'props' => [
                'header_skin' => 'modern',
                'curved_circle_bg_image' => '/media/headers/circle-pattern.jpg',
                'curved_circle_overlay_color' => '#000000',
                'curved_circle_overlay_opacity' => 40,
                'curved_circle_show_logo' => false,
            ],
        ]));
        $this->assertStringNotContainsString('--tb-curved-circle-image', $modern);
        $this->assertStringNotContainsString('data-tb-curved-circle', $modern);
    }

    public function test_block_registry_for_theme_and_shared_header_schema_filter_locked_header_skins(): void
    {
        $none = SiteAssetEntitlements::none();
        $granted = SiteAssetEntitlements::make(null, [], [HeaderSkinPolicy::CURVED_GRANT]);

        $schemaNone = SharedHeaderSchema::schema($none);
        $this->assertArrayNotHasKey('curved', $schemaNone['header_skin']['options']);
        $this->assertArrayNotHasKey('option_grants', $schemaNone['header_skin']);
        $this->assertArrayNotHasKey('curved_ribbon_bg', $schemaNone);

        $registryNone = BlockRegistry::forTheme(null, [], $none);
        $this->assertArrayNotHasKey('curved', $registryNone['nav_header']['schema']['header_skin']['options']);
        $this->assertArrayNotHasKey('option_grants', $registryNone['nav_header']['schema']['header_skin']);
        $this->assertArrayNotHasKey('curved_ribbon_bg', $registryNone['nav_header']['schema']);

        $schemaGranted = SharedHeaderSchema::schema($granted);
        $this->assertArrayHasKey('curved', $schemaGranted['header_skin']['options']);
        $this->assertArrayHasKey('curved_ribbon_bg', $schemaGranted);

        $registryGranted = BlockRegistry::forTheme(null, [], $granted);
        $this->assertArrayHasKey('curved', $registryGranted['nav_header']['schema']['header_skin']['options']);
        $this->assertArrayHasKey('curved_ribbon_bg', $registryGranted['nav_header']['schema']);
    }
}
