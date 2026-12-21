<?php

namespace Tests\Feature\Canvas;

use App\Models\CanvasHeaderPreset;
use App\Support\Canvas\SanobarNetHeaderPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Rendering\SanobarNetHeaderRenderer;
use Tests\TestCase;

class SanobarNetHeaderPresetTest extends TestCase
{
    use RefreshDatabase;
    public function test_registers_sanobar_header_as_nav_header_base_preset(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertNotNull($preset);
        $this->assertSame('nav_header', $preset->blocks[0]['type'] ?? null);
        $this->assertSame('شروع رایگان', $preset->blocks[0]['props']['cta_text'] ?? null);
    }
    public function test_unified_base_header_factory_defaults_are_complete(): void
    {
        $props = SanobarNetHeaderPreset::props();

        // One canonical identity on the base block type — never a silent
        // fall back to the plain default skin / "برند شما" factory header.
        $this->assertSame('header-sanobar-net', $props['header_skin']);
        $this->assertSame('header-sanobar-net', $props['_preset_slug']);
        $this->assertSame('صنوبر نت', $props['logo_text']);
        $this->assertSame('شروع رایگان', $props['cta_text']);
        $this->assertTrue((bool) $props['show_search']);
        $this->assertTrue((bool) $props['show_cart']);
        $this->assertTrue((bool) $props['show_account']);
        $this->assertSame(16, $props['sanobar_blur']);

        // The mega-menu navigation survives factory creation intact.
        $this->assertCount(6, $props['nav_links']);
        $this->assertCount(4, $props['nav_links'][0]['mega_columns']);
        $this->assertSame('مدیریت مشتریان', $props['nav_links'][0]['mega_columns'][0]['items'][0]['label']);

        // Both legacy (`settings`) and canonical (`props`) consumers read
        // the very same authored values.
        $block = SanobarNetHeaderPreset::blocks()[0];
        $this->assertSame($block['props'], $block['settings']);
        $this->assertSame('nav_header', $block['type']);

        // The package factory source and the preset asset cannot drift.
        $this->assertSame(
            SharedHeaderSchema::sanobarNavLinks(),
            SanobarNetHeaderPreset::navLinks()
        );
        $this->assertSame(
            SharedHeaderSchema::sanobarCssVars(),
            SanobarNetHeaderPreset::cssVars()
        );
    }

    public function test_sanobar_resolution_is_grant_safe_and_alias_proof(): void
    {
        // Slug-only legacy blocks resolve to Sanobar by name…
        $this->assertSame('header-sanobar-net', HeaderStyleCatalog::normalizeStyleKey([
            'header_skin' => 'default', '_preset_slug' => 'header-sanobar-net',
        ]));

        // …but effectiveSkin() requires the `header:header-sanobar-net`
        // grant; without it the header downgrades to `default`.
        $this->assertSame('default', HeaderSkinPolicy::effectiveSkin([
            'header_skin' => 'default', '_preset_slug' => 'header-sanobar-net',
        ], SiteAssetEntitlements::none()));
        $this->assertSame('header-sanobar-net', HeaderSkinPolicy::effectiveSkin([
            'header_skin' => 'default', '_preset_slug' => 'header-sanobar-net',
        ], SiteAssetEntitlements::make(null, [], ['header:header-sanobar-net'])));

        // …while gated base skins still downgrade without their grant.
        $this->assertSame('default', HeaderSkinPolicy::effectiveSkin([
            'header_skin' => 'glass_nimbus', '_preset_slug' => 'header-glass-nimbus',
        ], SiteAssetEntitlements::none()));
        $this->assertSame('default', HeaderSkinPolicy::effectiveSkin([
            'header_skin' => 'curved',
        ], SiteAssetEntitlements::none()));

        // Sanobar now carries a grant, so it IS listed as a locked skin.
        $this->assertArrayHasKey('header-sanobar-net', HeaderStyleCatalog::lockedSkinGrants());
        $this->assertSame('header:header-sanobar-net', HeaderStyleCatalog::lockedSkinGrants()['header-sanobar-net']);

        // The renderer agrees in editor and public rendering, modulo the
        // editor-only inspector attributes. (Rendered with an entitled site
        // so Sanobar markup is emitted.)
        $props = SharedHeaderSchema::fullDefaultProps('header-sanobar-net');
        SanobarNetHeaderRenderer::resetDocumentState();
        $editor = SanobarNetHeaderRenderer::render($props, [], true);
        SanobarNetHeaderRenderer::resetDocumentState();
        $public = SanobarNetHeaderRenderer::render($props, [], false);
        $strip = static fn (string $html): string => (string) preg_replace(
            '/ data-(?:tb|inspector)-[a-z_-]+="[^"]*"/',
            '',
            $html
        );
        $this->assertSame($strip($editor), $strip($public));
        $this->assertStringContainsString('مدیریت مشتریان', $public);
        $this->assertStringContainsString('data-tb-inspector-target="cta"', $editor);
        $this->assertStringNotContainsString('data-tb-inspector-target', $public);
    }

    public function test_unified_sync_migration_upgrades_existing_preset_blocks(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->update([
            'blocks' => [[
                'id' => 'stale', 'type' => 'nav_header',
                'settings' => ['header_skin' => 'default', 'logo_text' => 'قدیمی'],
            ]],
        ]);

        (require database_path('migrations/2026_12_11_120000_sync_sanobar_net_unified_base_header.php'))->up();

        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertNotNull($preset);
        $this->assertSame(SanobarNetHeaderPreset::VERSION, $preset->current_version);
        $this->assertSame('header-sanobar-net', $preset->blocks[0]['props']['header_skin']);
        $this->assertSame('صنوبر نت', $preset->blocks[0]['props']['logo_text']);
        $this->assertSame($preset->blocks[0]['props'], $preset->blocks[0]['settings']);
    }

    public function test_migration_is_idempotent_and_keeps_admin_values(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->update(['price' => 150000, 'access_type' => 'paid']);
        (require database_path('migrations/2026_12_10_120000_register_sanobar_net_full_fidelity_header.php'))->up();
        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertSame(150000, (int) $preset->price);
        $this->assertSame('paid', $preset->access_type);
    }

    public function test_block_renderer_blocks_unentitled_slug_and_emits_cart_and_css_for_entitled_site(): void
    {
        $props = SharedHeaderSchema::fullDefaultProps('header-sanobar-net');
        $props['show_cart'] = true;
        $props['cta_glow_enabled'] = true;
        $props['content_max_width'] = 1320;
        $cartEndpoints = [
            'page' => '/cart',
            'mini' => '/cart/mini',
            'add' => '/cart/add',
            'remove' => '/cart/remove',
            'update' => '/cart/update',
            'count' => 3,
        ];

        // Unentitled site: even with both header_skin AND _preset_slug set,
        // no Sanobar markup or stylesheet may leak.
        SanobarNetHeaderRenderer::resetDocumentState();
        $unentitledRenderer = (new \SaaSPlatform\ThemeRuntime\BlockRenderer())->setContext([
            'site_entitlements' => SiteAssetEntitlements::none(),
            'site_endpoints' => ['cart' => $cartEndpoints],
        ]);
        $unentitledHtml = $unentitledRenderer->renderNavHeader($props, '', 'hdr-denied');
        $this->assertStringNotContainsString('sn-root', $unentitledHtml);
        $this->assertStringNotContainsString('data-sn-header-css', $unentitledHtml);

        // Entitled site: full Sanobar markup + inline stylesheet + cart.js + update URL.
        SanobarNetHeaderRenderer::resetDocumentState();
        $entitledRenderer = (new \SaaSPlatform\ThemeRuntime\BlockRenderer())->setContext([
            'site_entitlements' => SiteAssetEntitlements::make(null, [], ['header:header-sanobar-net']),
            'site_endpoints' => ['cart' => $cartEndpoints],
        ]);
        $entitledHtml = $entitledRenderer->renderNavHeader($props, '', 'hdr-allowed');
        $this->assertStringContainsString('sn-root', $entitledHtml);
        $this->assertStringContainsString('data-sn-header-css="1"', $entitledHtml);
        $this->assertStringContainsString('data-tb-block-asset="cart"', $entitledHtml);
        $this->assertStringContainsString('data-tb-cart-open', $entitledHtml);
        $this->assertStringContainsString('/cart/update', $entitledHtml);
        $this->assertStringContainsString('is-cart-active', $entitledHtml);
        $this->assertStringContainsString('sn-btn--glow', $entitledHtml);
        $this->assertStringContainsString('--sn-container:1320px', $entitledHtml);
        $this->assertStringContainsString('window.__snHeaderDelegatedBound', $entitledHtml);
        $this->assertStringContainsString('مقایسه کامل پلن‌ها', $entitledHtml);
        $this->assertStringContainsString('درخواست دموی اختصاصی', $entitledHtml);

        // Mobile logo, animations, dark toggle, responsive logo heights, and side drawer with mega content.
        SanobarNetHeaderRenderer::resetDocumentState();
        $props['logo_image'] = ['media_id' => 'desk-1'];
        $props['mobile_logo'] = ['media_id' => 'mob-1'];
        $props['logo_height'] = 60;
        $props['logo_height_tablet'] = 50;
        $props['logo_height_mobile'] = 40;
        $props['logo_animation'] = 'pulse';
        $props['logo_animation_duration'] = 3;
        $props['header_icons_animation'] = 'float';
        $props['show_dark_toggle'] = true;
        $props['drawer_side'] = 'end';
        $mediaRenderer = (new \SaaSPlatform\ThemeRuntime\BlockRenderer())->setContext([
            'site_entitlements' => SiteAssetEntitlements::make(null, [], ['header:header-sanobar-net']),
            'site_endpoints' => ['cart' => $cartEndpoints],
            'media_resolver' => static fn (mixed $v): string => match ($v['media_id'] ?? null) {
                'desk-1' => '/media/desktop-logo.png',
                'mob-1' => '/media/mobile-logo.png',
                default => '',
            },
        ]);
        $richHtml = $mediaRenderer->renderNavHeader($props, '', 'hdr-rich');
        $this->assertStringContainsString('/media/desktop-logo.png', $richHtml);
        $this->assertStringContainsString('/media/mobile-logo.png', $richHtml);
        $this->assertStringContainsString('sn-brand__mark--mobile', $richHtml);
        $this->assertStringContainsString('tb-logo-anim--pulse', $richHtml);
        $this->assertStringContainsString('tb-hdr-icons-anim--float', $richHtml);
        $this->assertStringContainsString('--tb-hdr-logo-anim-dur:3s', $richHtml);
        $this->assertStringContainsString('--sn-logo-h:60px', $richHtml);
        $this->assertStringContainsString('--sn-logo-h-tablet:50px', $richHtml);
        $this->assertStringContainsString('--sn-logo-h-mobile:40px', $richHtml);
        $this->assertStringContainsString('tb-theme-toggle', $richHtml);
        $this->assertStringContainsString('sn-drawer--end', $richHtml);
        $this->assertStringContainsString('sn-acc__prices', $richHtml);
    }

    public function test_sanobar_search_routes_and_normalization_preserve_mega_fields(): void
    {
        $this->artisan('migrate')->assertExitCode(0);

        $schema = SharedHeaderSchema::schema();
        $this->assertArrayHasKey('cta_font_size', $schema);
        $this->assertArrayHasKey('topbar_url', $schema);
        $this->assertArrayHasKey('logo_url_image', $schema);
        $this->assertArrayHasKey('logo_mobile_image', $schema);
        $this->assertArrayHasKey('drawer_tagline', $schema);
        $this->assertSame('link', $schema['nav_links']['fields']['mega_footer_items']['fields']['url']['type'] ?? null);
        $this->assertSame('boolean', $schema['nav_links']['fields']['has_mega']['type'] ?? null);
        $this->assertSame('string', $schema['nav_links']['fields']['mega_title']['type'] ?? null);
        $this->assertSame('string', $schema['nav_links']['fields']['mega_footer_cta_text']['type'] ?? null);

        $normalized = SharedHeaderSchema::normalizePresetBlocks([[
            'type' => 'nav_header',
            'props' => [
                '_preset_slug' => 'header-sanobar-net',
                'asset_version' => '2',
                'header_skin' => 'header-sanobar-net',
                'nav_links' => [[
                    'label' => 'Products',
                    'url' => '/products',
                    'has_mega' => true,
                    'mega_title' => 'Mega title',
                    'mega_subtitle' => 'Mega sub',
                    'mega_footer_cta_text' => 'Start now',
                    'mega_footer_items' => [['label' => 'Trust', 'icon' => 'shield', 'url' => '/trust']],
                    'mega_columns' => [[
                        'title' => 'Col',
                        'description' => 'Desc',
                        'icon_svg' => '<svg></svg>',
                        'footer_text' => 'More',
                        'footer_url' => '/more',
                        'cards' => [['title' => 'Plan', 'price' => '100', 'url' => '/p', 'featured' => true]],
                        'items' => [],
                    ]],
                ]],
            ],
        ]]);

        $props = $normalized[0]['props'] ?? [];
        $link = $props['nav_links'][0] ?? [];
        $col = $link['mega_columns'][0] ?? [];
        $this->assertSame('2', (string) ($props['asset_version'] ?? ''));
        $this->assertTrue((bool) ($link['has_mega'] ?? false));
        $this->assertSame('Mega title', (string) ($link['mega_title'] ?? ''));
        $this->assertSame('Mega sub', (string) ($link['mega_subtitle'] ?? ''));
        $this->assertSame('Start now', (string) ($link['mega_footer_cta_text'] ?? ''));
        $this->assertSame('/trust', (string) ($link['mega_footer_items'][0]['url'] ?? ''));
        $this->assertSame('Desc', (string) ($col['description'] ?? ''));
        $this->assertSame('<svg></svg>', (string) ($col['icon_svg'] ?? ''));
        $this->assertSame('More', (string) ($col['footer_text'] ?? ''));
        $this->assertSame('/more', (string) ($col['footer_url'] ?? ''));
        $this->assertSame('Plan', (string) ($col['cards'][0]['title'] ?? ''));
        $this->assertTrue((bool) ($col['cards'][0]['featured'] ?? false));

        $renderer = (new \SaaSPlatform\ThemeRuntime\BlockRenderer())->setContext([
            'site_entitlements' => SiteAssetEntitlements::make(null, [], ['header:header-sanobar-net']),
            'site_endpoints' => [
                'search' => [
                    'all' => ['action' => '/search', 'params' => ['source' => 'header'], 'param' => 'q'],
                    'products' => ['action' => '/shop', 'params' => [], 'param' => 'q'],
                    'posts' => ['action' => '/blog', 'params' => [], 'param' => 'q'],
                ],
                'suggest' => '/search/suggest',
                'cart' => ['page' => '/cart', 'mini' => '/cart/mini', 'add' => '/cart/add', 'update' => '/cart/update', 'remove' => '/cart/remove', 'count' => '/cart/count'],
            ],
        ]);
        $html = $renderer->renderNavHeader([
            'header_skin' => 'header-sanobar-net',
            '_preset_slug' => 'header-sanobar-net',
            'show_search' => true,
            'search_mode' => 'input',
            'search_scope' => 'all',
            'show_cart' => true,
            'drawer_show_search' => true,
            'logo_animation' => 'pulse',
            'header_icons_animation' => 'float',
        ], '', 'hdr-search');
        $this->assertStringContainsString('action="/search"', $html);
        $this->assertStringContainsString('name="source" value="header"', $html);
        $this->assertStringContainsString('data-tb-suggest="/search/suggest"', $html);
        $this->assertStringContainsString('data-tb-block-asset="site_forms"', $html);
        $this->assertStringContainsString('sn-drawer__search', $html);
        $this->assertStringContainsString('class="sn-brand__mark', $html);
        $this->assertStringContainsString('tb-logo-anim--pulse', $html);
        $this->assertStringNotContainsString('tb-logo-anim--pulse" loading="eager"', $html);
        $this->assertStringContainsString('tb-hdr-icons-anim--float', $html);

        $iconHtml = $renderer->renderNavHeader([
            'header_skin' => 'header-sanobar-net',
            '_preset_slug' => 'header-sanobar-net',
            'show_search' => true,
            'search_mode' => 'icon',
            'search_scope' => 'all',
            'drawer_show_search' => true,
        ], '', 'hdr-search-icon');
        $this->assertStringContainsString('tb-sfv1-search', $iconHtml);
        $this->assertStringContainsString('tb-sfv1-search-input', $iconHtml);
        $this->assertStringContainsString('action="/search"', $iconHtml);
    }
}