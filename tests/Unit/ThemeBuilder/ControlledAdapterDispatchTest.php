<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeBuilder;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Header\HeaderConfigurationResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleManifest;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;
use SaaSPlatform\ThemeRuntime\Header\HeaderTemplateAdapterInterface;
use SaaSPlatform\ThemeRuntime\Header\HeaderViewModel;
use SaaSPlatform\ThemeRuntime\Header\Styles\CorporateV1TemplateAdapter;

final class ControlledAdapterDispatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HeaderStyleRegistry::reset();
        SpyCorporateAdapter::$calls = 0;
        SpyCorporateAdapter::$lastViewModel = null;
        SpyCorporateAdapter::$throwException = false;
    }

    protected function tearDown(): void
    {
        HeaderStyleRegistry::reset();
        SpyCorporateAdapter::$calls = 0;
        SpyCorporateAdapter::$lastViewModel = null;
        SpyCorporateAdapter::$throwException = false;
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Group 1: Registry and dispatch
    // ------------------------------------------------------------------

    public function test_registered_corporate_v1_adapter_resolves_by_id_and_aliases(): void
    {
        foreach (['corporate_v1', 'header-corporate-v1', 'header:header-corporate-v1'] as $key) {
            $adapter = HeaderStyleRegistry::resolveAdapter($key);
            $this->assertInstanceOf(HeaderTemplateAdapterInterface::class, $adapter);
            $this->assertInstanceOf(CorporateV1TemplateAdapter::class, $adapter);
        }
    }

    public function test_unregistered_style_cannot_resolve_adapter(): void
    {
        $this->assertNull(HeaderStyleRegistry::resolveAdapter('nonexistent_style_xyz'));
        $this->assertNull(HeaderStyleRegistry::resolveAdapter(''));
    }

    public function test_incompatible_base_version_rejects_adapter_resolution(): void
    {
        $this->assertNull(HeaderStyleRegistry::resolveAdapter('corporate_v1', '2.0.0'));
        $this->assertInstanceOf(
            CorporateV1TemplateAdapter::class,
            HeaderStyleRegistry::resolveAdapter('corporate_v1', HeaderStyleCatalog::BASE_VERSION)
        );
    }

    public function test_missing_or_non_existent_adapter_class_returns_null(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = null;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);
        $this->assertNull(HeaderStyleRegistry::resolveAdapter('corporate_v1'));

        $raw['template_adapter'] = 'SaaSPlatform\\ThemeRuntime\\Header\\Styles\\DoesNotExistAdapter';
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);
        $this->assertNull(HeaderStyleRegistry::resolveAdapter('corporate_v1'));
    }

    public function test_block_renderer_has_no_hardcoded_adapter_and_no_persistent_setter(): void
    {
        $ref = new ReflectionClass(BlockRenderer::class);
        $source = (string) file_get_contents((string) $ref->getFileName());

        $this->assertStringNotContainsString('CorporateV1TemplateAdapter', $source);
        $this->assertFalse($ref->hasMethod('setUseHeaderTemplateAdapter'));
        $this->assertTrue($ref->hasMethod('withHeaderTemplateAdapter'));
    }

    // ------------------------------------------------------------------
    // Group 2: ViewModel construction & trusted runtime context
    // ------------------------------------------------------------------

    public function test_viewmodel_preserves_customer_content_and_escapes_unsafe_values(): void
    {
        $customerProps = [
            'header_skin' => 'corporate_v1',
            'logo_text' => 'شرکت <b>آرسین</b>',
            'logo_url' => 'javascript:alert(1)',
            'brand_name' => 'آرسین',
            'logo_tagline' => 'توسعه نرم‌افزار سازمانی',
            'phone' => '۰۲۱-۸۸۹۹۰۰۱۱',
            'cta_text' => 'مشاوره رایگان',
            'cta_url' => '/consult',
            'cta2_text' => 'ورود',
            'cta2_url' => '/login',
            'show_search' => true,
            'drawer_side' => 'end',
            'drawer_width' => 360,
            'nav_links' => [
                ['label' => 'خانه', 'url' => '/', 'active' => true],
                [
                    'label' => 'خدمات',
                    'url' => '/services',
                    'has_mega' => true,
                    'mega_columns' => [
                        ['title' => 'بخش اول', 'links' => [['label' => 'سامانه', 'url' => '/system']]],
                    ],
                ],
            ],
        ];

        $resolution = HeaderConfigurationResolver::resolve('corporate_v1', $customerProps);
        $this->assertTrue($resolution['compatible']);
        $this->assertSame([], $resolution['rejected_style_keys']);

        /** @var HeaderViewModel $vm */
        $vm = $resolution['view_model'];
        $this->assertSame('corporate_v1', $vm->styleId);
        $this->assertSame('شرکت <b>آرسین</b>', $vm->prop('logo_text'));
        $this->assertSame('۰۲۱-۸۸۹۹۰۰۱۱', $vm->prop('phone'));
        $this->assertSame('مشاوره رایگان', $vm->prop('cta_text'));
        $this->assertSame('ورود', $vm->prop('cta2_text'));
        $this->assertSame(HeaderConfigurationResolver::OWNER_CONTENT, $vm->ownership['logo_text'] ?? null);

        $adapterHtml = HeaderStyleRegistry::resolveAdapter('corporate_v1')?->render($vm) ?? '';
        $this->assertStringNotContainsString('<b>آرسین</b>', $adapterHtml);
        $this->assertStringContainsString('&lt;b&gt;آرسین&lt;/b&gt;', $adapterHtml);
        $this->assertStringNotContainsString('javascript:', strtolower($adapterHtml));
        $this->assertStringContainsString('tel:+982188990011', $adapterHtml);
        $this->assertStringContainsString('tb-corp-mega', $adapterHtml);
        $this->assertStringContainsString('tb-corp-drawer-panel--left', $adapterHtml);
    }

    public function test_trusted_runtime_context_reaches_adapter_and_blocks_customer_spoofing(): void
    {
        $block = [
            'id' => 'rt-ctx',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'corporate_v1',
                'logo_text' => 'پارس نوین',
                'show_account' => true,
                'show_search' => true,
                'search_scope' => 'products',
                // Malicious/conflicting customer props — must never override trusted runtime context:
                'is_logged_in' => true,
                'search_action' => 'https://evil.example/steal',
                'search_param' => 'evil_q',
            ],
        ];

        $renderer = (new BlockRenderer())->setContext([
            'mode' => BlockRenderer::MODE_PUBLIC,
            'is_logged_in' => false,
            'site_endpoints' => [
                'search' => [
                    'products' => [
                        'action' => '/shop/search',
                        'param' => 'query',
                        'params' => ['type' => 'product'],
                    ],
                ],
            ],
        ]);

        // Unauthenticated host context overrides spoofed props['is_logged_in'] = true
        $loggedOutHtml = $renderer->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock($block));
        $this->assertStringContainsString('href="/auth"', $loggedOutHtml);
        $this->assertStringNotContainsString('href="/account"', $loggedOutHtml);
        $this->assertStringContainsString('action="/shop/search"', $loggedOutHtml);
        $this->assertStringContainsString('name="query"', $loggedOutHtml);
        $this->assertStringContainsString('name="type" value="product"', $loggedOutHtml);
        $this->assertStringNotContainsString('action="https://evil.example', $loggedOutHtml);
        $this->assertStringNotContainsString('name="evil_q"', $loggedOutHtml);

        // Authenticated host context reaches Adapter cleanly
        $renderer->setContext([
            'mode' => BlockRenderer::MODE_PUBLIC,
            'is_logged_in' => true,
            'site_endpoints' => [
                'search' => [
                    'products' => [
                        'action' => '/shop/search',
                        'param' => 'query',
                    ],
                ],
            ],
        ]);
        $loggedInHtml = $renderer->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock($block));
        $this->assertStringContainsString('href="/account"', $loggedInHtml);

        // Verify runtime keys are never persisted in customer_overrides / resolvedProps
        $res = HeaderConfigurationResolver::resolve('corporate_v1', $block['props']);
        $this->assertArrayNotHasKey('is_logged_in', $res['customer_overrides']);
        $this->assertArrayNotHasKey('search_action', $res['customer_overrides']);
        $this->assertArrayNotHasKey('search_param', $res['customer_overrides']);
        $this->assertContains('is_logged_in', $res['rejected_override_keys']);
        $this->assertContains('search_action', $res['rejected_override_keys']);
        $this->assertContains('search_param', $res['rejected_override_keys']);
    }

    // ------------------------------------------------------------------
    // Group 3 & 4: Actual Runtime parity (full BlockRenderer output)
    // ------------------------------------------------------------------

    /**
     * @dataProvider corporateScenarioProvider
     */
    public function test_full_runtime_output_matches_legacy_byte_for_byte(string $blockId, array $props, array $context = []): void
    {
        $block = [
            'id' => $blockId,
            'type' => 'nav_header',
            'props' => array_replace([
                'header_skin' => 'corporate_v1',
                'menu_label' => 'منوی اصلی',
            ], $props),
        ];

        $legacyRenderer = (new BlockRenderer())->setContext(array_replace(['mode' => BlockRenderer::MODE_PUBLIC], $context));
        $legacyHtml = $legacyRenderer->renderBlock($block);

        $adapterRenderer = (new BlockRenderer())->setContext(array_replace(['mode' => BlockRenderer::MODE_PUBLIC], $context));
        $adapterHtml = $adapterRenderer->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock($block));

        $this->assertSame($legacyHtml, $adapterHtml);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2?: array<string, mixed>}>
     */
    public static function corporateScenarioProvider(): array
    {
        return [
            'standard_corporate_v1' => [
                'rt-std',
                [
                    'logo_text' => 'پارس نوین',
                    'logo_text_accent' => 'نوین',
                    'logo_tagline' => 'راهکارهای یکپارچه سازمانی',
                    'topbar_phone' => '۰۲۱-۸۸۰۰۱۲۳۴',
                    'topbar_email' => 'info@parsnovin.ir',
                    'topbar_text' => 'شنبه تا چهارشنبه ۸ تا ۱۷',
                    'cta_text' => 'درخواست مشاوره رایگان',
                    'cta_url' => '/consultation',
                    'cta2_text' => 'ورود',
                    'cta2_url' => '/login',
                    'phone' => '۰۲۱-۹۱۰۰۰۰۰۰',
                    'show_search' => true,
                    'nav_links' => [
                        ['label' => 'خانه', 'url' => '/', 'active' => true],
                        ['label' => 'درباره ما', 'url' => '/about'],
                    ],
                ],
            ],
            'mega_menu_and_banner' => [
                'rt-mega',
                [
                    'logo_text' => 'پارس نوین',
                    'nav_links' => [
                        ['label' => 'خانه', 'url' => '/', 'active' => true],
                        [
                            'label' => 'خدمات',
                            'url' => '/services',
                            'has_mega' => true,
                            'mega_title' => 'راهکارها',
                            'mega_subtitle' => 'خدمات سازمانی',
                            'mega_banner_image' => '/images/corporate/banner.jpg',
                            'mega_banner_text' => 'تحول دیجیتال',
                            'mega_banner_url' => '/dx',
                            'mega_banner_cta' => 'مشاهده',
                            'mega_columns' => [
                                [
                                    'title' => 'فناوری',
                                    'links' => [['label' => 'ابر', 'url' => '/cloud', 'description' => 'سریع']],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'minimal_empty_optional_fields' => [
                'rt-min',
                [
                    'topbar_enable' => false,
                    'show_search' => false,
                    'cta_text' => '',
                    'cta2_text' => '',
                    'phone' => '',
                    'logo_tagline' => '',
                    'logo_text' => 'برند ساده',
                    'logo_text_accent' => '',
                    'drawer_show_logo' => false,
                    'drawer_show_ctas' => false,
                    'nav_links' => [['label' => 'خانه', 'url' => '/']],
                ],
            ],
            'defaults_only' => [
                'rt-def',
                [
                    'logo_text' => 'پارس نوین',
                ],
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Group 5: Scoped dispatch & production-path protection
    // ------------------------------------------------------------------

    public function test_scoped_dispatch_never_leaks_and_blocks_customer_activation(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = SpyCorporateAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $block = [
            'id' => 'prod-guard',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'corporate_v1',
                'logo_text' => 'مشتری واقعی',
                'use_header_template_adapter' => true,
                'use_adapter' => true,
                '_use_adapter' => true,
                'render_via_adapter' => true,
                'template_adapter' => SpyCorporateAdapter::class,
            ],
        ];

        $renderer = (new BlockRenderer())->setMode(BlockRenderer::MODE_PUBLIC);

        // 1. Default render uses Legacy
        $defaultHtml = $renderer->renderBlock($block);
        $this->assertSame(0, SpyCorporateAdapter::$calls);
        $this->assertStringNotContainsString('data-spy-adapter="1"', $defaultHtml);

        // 2. Scoped render uses Adapter
        $scopedHtml = $renderer->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock($block));
        $this->assertSame(1, SpyCorporateAdapter::$calls);
        $this->assertStringContainsString('data-spy-adapter="1"', $scopedHtml);

        // 3. Immediately following render on SAME reused instance uses Legacy again
        $afterHtml = $renderer->renderBlock($block);
        $this->assertSame(1, SpyCorporateAdapter::$calls);
        $this->assertStringNotContainsString('data-spy-adapter="1"', $afterHtml);
    }

    public function test_scoped_dispatch_restores_state_on_exception_and_nested_scopes(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = SpyCorporateAdapter::class;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $block = [
            'id' => 'scope-err',
            'type' => 'nav_header',
            'props' => ['header_skin' => 'corporate_v1', 'logo_text' => 'Scoped Brand'],
        ];

        $renderer = (new BlockRenderer())->setMode(BlockRenderer::MODE_PUBLIC);

        // Exception inside Adapter propagates and restores prior state (Legacy)
        SpyCorporateAdapter::$throwException = true;
        $caught = false;
        try {
            $renderer->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock($block));
        } catch (RuntimeException $e) {
            $caught = $e->getMessage() === 'Simulated adapter failure';
        }
        $this->assertTrue($caught);

        SpyCorporateAdapter::$throwException = false;
        SpyCorporateAdapter::$calls = 0;

        // Reused instance is back in Legacy mode after exception
        $afterErrHtml = $renderer->renderBlock($block);
        $this->assertSame(0, SpyCorporateAdapter::$calls);
        $this->assertStringNotContainsString('data-spy-adapter="1"', $afterErrHtml);

        // Nested scopes keep outer scope active after inner scope exits, then restore Legacy
        $renderer->withHeaderTemplateAdapter(function (BlockRenderer $r) use ($block): void {
            $r->withHeaderTemplateAdapter(function (BlockRenderer $inner) use ($block): void {
                $this->assertStringContainsString('data-spy-adapter="1"', $inner->renderBlock($block));
            });
            $this->assertStringContainsString('data-spy-adapter="1"', $r->renderBlock($block));
        });
        $this->assertSame(2, SpyCorporateAdapter::$calls);
        $this->assertStringNotContainsString('data-spy-adapter="1"', $renderer->renderBlock($block));
        $this->assertSame(2, SpyCorporateAdapter::$calls);
    }

    public function test_missing_adapter_metadata_falls_back_cleanly_to_legacy_even_when_scoped(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['template_adapter'] = null;
        HeaderStyleRegistry::register(HeaderStyleManifest::fromArray($raw), true);

        $html = (new BlockRenderer())
            ->setMode(BlockRenderer::MODE_PUBLIC)
            ->withHeaderTemplateAdapter(fn (BlockRenderer $r): string => $r->renderBlock([
                'id' => 'fallback-1',
                'type' => 'nav_header',
                'props' => ['header_skin' => 'corporate_v1', 'logo_text' => 'Fallback Brand'],
            ]));

        $this->assertStringContainsString('tb-corp-topbar', $html);
        $this->assertStringContainsString('Fallback Brand', $html);
    }
}

final class SpyCorporateAdapter implements HeaderTemplateAdapterInterface
{
    public static int $calls = 0;

    public static ?HeaderViewModel $lastViewModel = null;

    public static bool $throwException = false;

    public function render(HeaderViewModel $viewModel): string
    {
        self::$calls++;
        self::$lastViewModel = $viewModel;
        if (self::$throwException) {
            throw new RuntimeException('Simulated adapter failure');
        }

        return '<div class="tb-corp-spy" data-spy-adapter="1">' . htmlspecialchars((string) $viewModel->prop('logo_text', ''), ENT_QUOTES, 'UTF-8') . '</div>';
    }

    public function supportedCapabilities(): array
    {
        return ['brand'];
    }
}
