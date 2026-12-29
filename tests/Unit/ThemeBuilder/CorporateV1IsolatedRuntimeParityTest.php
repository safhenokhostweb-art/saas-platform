<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeBuilder;

use PHPUnit\Framework\TestCase;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;

final class CorporateV1IsolatedRuntimeParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HeaderStyleRegistry::reset();
    }

    protected function tearDown(): void
    {
        HeaderStyleRegistry::reset();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $context
     * @return array{0: string, 1: string} [legacyHtml, adapterHtml]
     */
    private function renderBoth(string $blockId, array $props, array $context = []): array
    {
        $block = [
            'id' => $blockId,
            'type' => 'nav_header',
            'props' => array_replace([
                'header_skin' => 'corporate_v1',
                'menu_label' => 'منوی اصلی',
            ], $props),
        ];
        $ctx = array_replace(['mode' => BlockRenderer::MODE_PUBLIC], $context);

        $legacy = (new BlockRenderer())->setContext($ctx)->renderBlock($block);
        $adapter = (new BlockRenderer())->setContext($ctx)
            ->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock($block));

        return [$legacy, $adapter];
    }

    public function test_logo_and_mobile_logo_and_brand_escaping_parity(): void
    {
        [$legacy, $adapter] = $this->renderBoth('iso-logo', [
            'logo_text' => 'گروه <script>x</script>آرسین',
            'logo_text_accent' => 'آرسین',
            'brand_name' => 'آرسین',
            'logo_tagline' => 'راهکار <b>هوشمند</b>',
            'logo_image' => '/images/corporate/logo-desktop.png',
            'mobile_logo' => '/images/corporate/logo-mobile.png',
            'logo_height' => 54,
            'logo_height_mobile' => 38,
            'logo_alt' => 'لوگوی "آرسین"',
            'logo_url' => 'javascript:alert(1)',
        ]);

        $this->assertSame($legacy, $adapter);
        $this->assertStringContainsString('tb-corp-brand-img--desktop', $adapter);
        $this->assertStringContainsString('tb-corp-brand-img--mobile', $adapter);
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $adapter);
        $this->assertStringNotContainsString('href="javascript:', strtolower($adapter));
    }

    public function test_no_logo_image_fallback_to_symbol_parity(): void
    {
        [$legacy, $adapter] = $this->renderBoth('iso-nologo', [
            'logo_text' => 'پارس نوین',
            'logo_image' => '',
            'mobile_logo' => '',
            'logo_badge_symbol' => 'پ',
            'logo_badge_size' => 48,
        ]);

        $this->assertSame($legacy, $adapter);
        $this->assertStringContainsString('tb-corp-brand-mark', $adapter);
    }

    public function test_navigation_empty_and_full_mega_menu_parity(): void
    {
        [$legacyEmpty, $adapterEmpty] = $this->renderBoth('iso-nav-empty', [
            'logo_text' => 'پارس نوین',
            'nav_links' => [],
        ]);
        $this->assertSame($legacyEmpty, $adapterEmpty);

        [$legacyMega, $adapterMega] = $this->renderBoth('iso-nav-mega', [
            'logo_text' => 'پارس نوین',
            'nav_links' => [
                ['label' => 'خانه', 'url' => '/', 'active' => true],
                [
                    'label' => 'خدمات سازمانی',
                    'url' => '/services',
                    'has_mega' => true,
                    'mega_title' => 'راهکارها',
                    'mega_subtitle' => 'توضیح مگامنو',
                    'mega_banner_image' => '/images/corporate/banner.jpg',
                    'mega_banner_text' => 'مشاوره رایگان',
                    'mega_banner_url' => 'vbscript:bad()',
                    'mega_banner_cta' => 'جزئیات',
                    'mega_columns' => [
                        [
                            'title' => 'ستون اول',
                            'links' => [
                                ['label' => 'ابر', 'url' => '/cloud', 'description' => 'زیرساخت', 'icon' => 'file-text'],
                                ['label' => 'خطرناک', 'url' => 'javascript:void(0)', 'description' => '<b>desc</b>'],
                            ],
                        ],
                        [
                            'title' => 'کارت‌ها',
                            'cards' => [
                                ['title' => 'پکیج ویژه', 'url' => '/pkg', 'description' => 'توضیح کارت'],
                            ],
                        ],
                    ],
                ],
                ['label' => 'تماس', 'url' => '/contact'],
            ],
        ]);
        $this->assertSame($legacyMega, $adapterMega);
        $this->assertStringContainsString('role="menu"', $adapterMega);
        $this->assertStringContainsString('aria-haspopup="true"', $adapterMega);
        $this->assertStringNotContainsString('href="vbscript:', strtolower($adapterMega));
        $this->assertStringNotContainsString('href="javascript:', strtolower($adapterMega));
    }

    public function test_social_links_enabled_and_disabled_parity(): void
    {
        $socialLinks = [
            ['network' => 'linkedin', 'url' => 'https://linkedin.com/company/parsnovin', 'label' => 'لینکدین'],
            ['network' => 'instagram', 'url' => 'https://instagram.com/parsnovin', 'label' => 'اینستاگرام'],
            ['network' => 'telegram', 'url' => 'javascript:alert(1)', 'label' => 'نامعتبر'],
        ];

        [$legacyOn, $adapterOn] = $this->renderBoth('iso-soc-on', [
            'logo_text' => 'پارس نوین',
            'show_social_topbar' => true,
            'show_social_main' => true,
            'drawer_show_social' => true,
            'social_links' => $socialLinks,
        ]);
        $this->assertSame($legacyOn, $adapterOn);
        $this->assertStringContainsString('linkedin.com/company/parsnovin', $adapterOn);
        $this->assertStringNotContainsString('href="javascript:', strtolower($adapterOn));

        [$legacyOff, $adapterOff] = $this->renderBoth('iso-soc-off', [
            'logo_text' => 'پارس نوین',
            'show_social_topbar' => false,
            'show_social_main' => false,
            'drawer_show_social' => false,
            'social_links' => $socialLinks,
        ]);
        $this->assertSame($legacyOff, $adapterOff);
        $this->assertStringNotContainsString('tb-social-icons', $adapterOff);
    }

    public function test_responsive_rows_desktop_tablet_mobile_parity(): void
    {
        [$legacy, $adapter] = $this->renderBoth('iso-resp', [
            'logo_text' => 'پارس نوین',
            'header_rows' => [
                'row1' => ['topbar_msgs', 'corp_login', 'corp_lang'],
                'row2' => ['logo', 'menu', 'search', 'cta'],
                'row3' => [],
            ],
            'header_rows_tablet' => [
                'row1' => ['topbar_msgs'],
                'row2' => ['burger', 'logo', 'search', 'cta'],
                'row3' => [],
            ],
            'header_rows_mobile' => [
                'row1' => [],
                'row2' => ['logo', 'burger'],
                'row3' => [],
            ],
        ]);

        $this->assertSame($legacy, $adapter);
        $this->assertStringContainsString('tb-corp-bp--desktop', $adapter);
        $this->assertStringContainsString('tb-corp-bp--tablet', $adapter);
        $this->assertStringContainsString('tb-corp-bp--mobile', $adapter);
    }

    public function test_search_routes_valid_invalid_suggest_and_missing_context_parity(): void
    {
        $validCtx = [
            'site_endpoints' => [
                'search' => [
                    'all' => ['action' => '/search', 'param' => 'q', 'params' => ['lang' => 'fa']],
                    'products' => ['action' => '/shop/search', 'param' => 'term', 'params' => ['type' => 'product']],
                    'posts' => ['action' => 'javascript:bad()', 'param' => '123!invalid'],
                ],
                'suggest' => '/api/suggest',
            ],
        ];

        [$legacyValid, $adapterValid] = $this->renderBoth('iso-srch-ok', [
            'logo_text' => 'پارس نوین',
            'show_search' => true,
            'search_scope' => 'products',
            'drawer_show_search' => true,
        ], $validCtx);
        $this->assertSame($legacyValid, $adapterValid);
        $this->assertStringContainsString('action="/shop/search"', $adapterValid);
        $this->assertStringContainsString('name="term"', $adapterValid);
        $this->assertStringContainsString('data-tb-suggest="/api/suggest"', $adapterValid);
        $this->assertStringNotContainsString('javascript:bad()', $adapterValid);

        // Invalid action & param fall back safely to inert form
        [$legacyBad, $adapterBad] = $this->renderBoth('iso-srch-bad', [
            'logo_text' => 'پارس نوین',
            'show_search' => true,
            'search_scope' => 'all',
        ], [
            'site_endpoints' => [
                'search' => [
                    'all' => ['action' => 'javascript:alert(1)', 'param' => 'bad!param'],
                ],
            ],
        ]);
        $this->assertSame($legacyBad, $adapterBad);
        $this->assertStringContainsString('action="#" onsubmit="event.preventDefault();"', $adapterBad);

        // Missing context uses safe inert default
        [$legacyNone, $adapterNone] = $this->renderBoth('iso-srch-none', [
            'logo_text' => 'پارس نوین',
            'show_search' => true,
        ]);
        $this->assertSame($legacyNone, $adapterNone);
    }

    public function test_cart_wishlist_account_and_dark_toggle_documents_exact_gaps(): void
    {
        // Wishlist alone matches byte-for-byte
        [$legacyW, $adapterW] = $this->renderBoth('iso-wish', [
            'logo_text' => 'پارس نوین',
            'show_wishlist' => true,
            'wishlist_url' => '/favorites',
        ]);
        $this->assertSame($legacyW, $adapterW);

        // Cart without cart endpoints: Legacy emits duplicate aria-label="سبد خرید" (legacy HTML defect);
        // Adapter emits valid single aria-label="سبد خرید". Assert exact documented difference.
        [$legacyC, $adapterC] = $this->renderBoth('iso-cart-plain', [
            'logo_text' => 'پارس نوین',
            'show_cart' => true,
        ]);
        $this->assertStringContainsString('aria-label="سبد خرید" aria-label="سبد خرید"', $legacyC);
        $this->assertStringNotContainsString('aria-label="سبد خرید" aria-label="سبد خرید"', $adapterC);
        $this->assertSame(
            str_replace('aria-label="سبد خرید" aria-label="سبد خرید"', 'aria-label="سبد خرید"', $legacyC),
            $adapterC
        );

        $rowsWithActions = [
            'row1' => ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'],
            'row2' => ['logo', 'menu', 'search', 'cart', 'wishlist', 'account', 'dark_toggle', 'cta', 'burger'],
            'row3' => [],
        ];

        // Cart WITH valid cart endpoints: full parity (single valid aria-label vs legacy duplicate)
        [$legacyCE, $adapterCE] = $this->renderBoth('iso-cart-ep', [
            'logo_text' => 'پارس نوین',
            'header_rows' => $rowsWithActions,
            'show_cart' => true,
            'show_wishlist' => true,
            'show_account' => true,
            'show_dark_toggle' => true,
            // Attempted spoofed cart prop — must never override trusted runtime context
            'cart' => ['page' => 'https://evil.example/cart', 'mini' => 'https://evil.example/mini', 'add' => '/x', 'remove' => '/y', 'count' => 99],
        ], [
            'is_logged_in' => false,
            'site_endpoints' => [
                'cart' => [
                    'page' => '/cart',
                    'mini' => '/cart/mini',
                    'add' => '/cart/add',
                    'remove' => '/cart/remove',
                    'update' => '/cart/update',
                    'count' => 2,
                ],
            ],
        ]);
        $this->assertStringContainsString('data-tb-cart-open', $adapterCE);
        $this->assertStringContainsString('tb-cart-badge', $adapterCE);
        $this->assertStringContainsString('href="/cart"', $adapterCE);
        $this->assertStringContainsString('۲', $adapterCE);
        $this->assertStringNotContainsString('href="https://evil.example/cart"', $adapterCE);
        // Pre-existing BlockRenderer.php:6442 bug: Legacy consumes cartAssets() in the discarded
        // generic $cartHtml branch before `if ($isCorporateV1)`. The Adapter path now emits it EXACTLY ONCE.
        $this->assertSame(0, substr_count($legacyCE, 'data-tb-block-asset="cart"'));
        $this->assertSame(1, substr_count($adapterCE, 'data-tb-block-asset="cart"'));
        $adapterMarkupOnly = explode('<script data-tb-block-asset="cart">', $adapterCE)[0];
        $this->assertSame(substr_count($legacyCE, 'data-tb-cart-open'), substr_count($adapterMarkupOnly, 'data-tb-cart-open'));
        $this->assertStringNotContainsString('aria-label="سبد خرید" aria-label="سبد خرید"', $adapterCE);

        // Cart with count=0 hides badge cleanly
        [, $adapterC0] = $this->renderBoth('iso-cart-zero', [
            'logo_text' => 'پارس نوین',
            'header_rows' => $rowsWithActions,
            'show_cart' => true,
        ], [
            'site_endpoints' => [
                'cart' => [
                    'page' => '/cart',
                    'mini' => '/cart/mini',
                    'add' => '/cart/add',
                    'remove' => '/cart/remove',
                    'count' => 0,
                ],
            ],
        ]);
        $this->assertStringContainsString('data-tb-cart-count hidden', $adapterC0);

        // Cart with invalid/unsafe endpoint URL falls back safely to plain /cart link
        [$legacyBadCart, $adapterBadCart] = $this->renderBoth('iso-cart-bad', [
            'logo_text' => 'پارس نوین',
            'header_rows' => $rowsWithActions,
            'show_cart' => true,
        ], [
            'site_endpoints' => [
                'cart' => [
                    'page' => 'javascript:alert(1)',
                    'mini' => '/cart/mini',
                    'add' => '/cart/add',
                    'remove' => '/cart/remove',
                    'count' => 3,
                ],
            ],
        ]);
        $this->assertStringNotContainsString('data-tb-cart-open', $adapterBadCart);
        $this->assertStringNotContainsString('javascript:alert', strtolower($adapterBadCart));
        $this->assertSame(
            str_replace('aria-label="سبد خرید" aria-label="سبد خرید"', 'aria-label="سبد خرید"', $legacyBadCart),
            $adapterBadCart
        );

        // Dark toggle: Host Layout owns window.__tbTheme (documented contract — no duplicate inline script in Adapter)
        [$legacyDark, $adapterDark] = $this->renderBoth('iso-dark', [
            'logo_text' => 'پارس نوین',
            'header_rows' => $rowsWithActions,
            'show_dark_toggle' => true,
        ]);
        $this->assertStringContainsString('tb-theme-toggle', $legacyDark);
        $this->assertStringContainsString('tb-theme-toggle', $adapterDark);
        $this->assertStringContainsString('window.__tbTheme', $legacyDark);
        $this->assertStringNotContainsString('window.__tbTheme', $adapterDark);
    }

    public function test_account_auth_context_difference_legacy_vs_adapter_documented(): void
    {
        $props = [
            'logo_text' => 'پارس نوین',
            'show_account' => true,
            'is_logged_in' => true, // spoofed customer prop
        ];
        $ctx = ['is_logged_in' => false]; // trusted unauthenticated host

        [$legacy, $adapter] = $this->renderBoth('iso-auth-diff', $props, $ctx);
        // Legacy still reads $props['is_logged_in'] (intentional documented gap)
        $this->assertStringContainsString('href="/account"', $legacy);
        // Adapter strictly obeys trusted runtimeContext['is_logged_in'] = false
        $this->assertStringContainsString('href="/auth"', $adapter);
        $this->assertStringNotContainsString('href="/account"', $adapter);
    }

    public function test_non_header_blocks_unaffected_by_scoped_adapter(): void
    {
        $block = [
            'id' => 'txt-1',
            'type' => 'text',
            'props' => ['content' => '<p>متن عادی</p>'],
        ];
        $legacy = (new BlockRenderer())->setMode(BlockRenderer::MODE_PUBLIC)->renderBlock($block);
        $scoped = (new BlockRenderer())->setMode(BlockRenderer::MODE_PUBLIC)
            ->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock($block));

        $this->assertSame($legacy, $scoped);
    }
}
