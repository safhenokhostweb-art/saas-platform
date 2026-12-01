<?php

namespace Tests\Feature\Admin;

use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use App\Models\User;
use App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards the Canvas asset intake contract:
 *  - standard Canvas JSON is stored untouched-ish (normalized),
 *  - the canonical preset format ({preset_key, schema, default_props}) maps in,
 *  - raw Elementor documents are converted and sanitized,
 *  - broken JSON is a Persian 422, never a 500.
 */
class CanvasAssetFlexibleIntakeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function elementorDocument(): array
    {
        return [
            'title' => 'قالب هدر فروشگاه',
            'type' => 'page',
            'version' => '0.4',
            'page_settings' => ['post_title' => 'هدر فروشگاه نمونه'],
            'elements' => [
                [
                    'id' => 'a1b2c3',
                    'elType' => 'container',
                    'settings' => [
                        'background_color' => 'rgba(255, 255, 255, 0.45)',
                        'backdrop_filter' => ['size' => 18],
                        'border_radius' => ['top' => 16, 'right' => 16, 'bottom' => 16, 'left' => 16],
                    ],
                    'elements' => [
                        [
                            'id' => 'm1n2',
                            'elType' => 'widget',
                            'widgetType' => 'nav-menu',
                            'settings' => [
                                'menu_items' => [
                                    ['title' => 'خانه', 'url' => 'https://proelement.ir/demo/home', 'icon' => 'eicon-home'],
                                    ['title' => '[elementor-tag id="1" name="title"]فروشگاه[/elementor-tag]', 'url' => 'https://example.com/shop', 'icon' => 'fas fa-shopping-cart'],
                                    ['title' => 'وبلاگ', 'url' => 'https://shomastudio.ir/blog', 'icon' => 'eicon-post-list'],
                                ],
                            ],
                        ],
                        [
                            'id' => 's1r2',
                            'elType' => 'widget',
                            'widgetType' => 'search',
                            'settings' => ['placeholder' => 'در فروشگاه جستجو کنید'],
                        ],
                        [
                            'id' => 'b1t2',
                            'elType' => 'widget',
                            'widgetType' => 'button',
                            'settings' => [
                                'text' => '[elementor-tag id="2" name="cta"]شروع خرید[/elementor-tag]',
                                'link' => ['url' => 'https://shomastudio.ir/start'],
                                'background_background' => 'gradient',
                                'button_background_color' => '#e20c35',
                                'button_background_color_b' => '#c4008d',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_standard_canvas_json_is_saved_as_a_header_preset(): void
    {
        $admin = $this->admin();

        $blocks = [
            [
                'id' => 'hdr_standard',
                'type' => 'nav_header',
                'props' => [
                    'header_skin' => 'modern',
                    'logo_text' => 'فروشگاه نمونه',
                    'nav_links' => [
                        ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                        ['label' => 'فروشگاه', 'url' => '/shop', 'icon' => 'shopping-cart'],
                    ],
                    'cta_text' => 'شروع کنید',
                    'cta_url' => '/contact',
                    'bg_color' => '#0f172a',
                ],
            ],
        ];

        $response = $this->actingAs($admin)->post(route('admin.canvas-assets.assets.store'), [
            'kind' => 'header',
            'title' => 'هدر استاندارد تست',
            'slug' => 'header-standard-test',
            'access_type' => 'free',
            'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertRedirect(route('admin.canvas-assets.index', ['tab' => 'headers']));
        $response->assertSessionHas('success');

        $preset = CanvasHeaderPreset::where('slug', 'header-standard-test')->firstOrFail();
        $this->assertSame('هدر استاندارد تست', $preset->title);
        $this->assertSame('nav_header', $preset->blocks[0]['type']);
        $this->assertSame('modern', $preset->blocks[0]['props']['header_skin']);
        $this->assertSame('header-standard-test', $preset->blocks[0]['props']['_preset_slug']);
        // "home" is not in the internal icon catalog; the sanitizer maps it.
        $this->assertSame('house', $preset->blocks[0]['props']['nav_links'][0]['icon']);

        $this->assertDatabaseHas('canvas_asset_versions', [
            'asset_kind' => 'header',
            'asset_slug' => 'header-standard-test',
            'version' => '1.0.0',
        ]);
    }

    public function test_canonical_preset_format_is_accepted(): void
    {
        $admin = $this->admin();

        $canonical = [
            'preset_key' => 'header_glass_neon',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'header_skin' => ['type' => 'string', 'default' => 'glass_nimbus'],
                    'backdrop_blur' => ['type' => 'integer', 'default' => 16],
                ],
            ],
            'default_props' => [
                'header_skin' => 'glass_nimbus',
                'logo_text' => 'نئون استودیو',
                'nav_links' => [
                    ['label' => 'خانه', 'url' => '/', 'icon' => 'house'],
                    ['label' => 'خدمات', 'url' => '/services', 'icon' => 'sparkles'],
                ],
                'bg_color' => 'rgba(255, 255, 255, 0.52)',
                'glass_bg_opacity' => 52,
            ],
        ];

        $response = $this->actingAs($admin)->post(route('admin.canvas-assets.assets.store'), [
            'kind' => 'header',
            'title' => 'هدر کانونیکال تست',
            'slug' => 'header-canonical-test',
            'access_type' => 'free',
            'blocks' => json_encode($canonical, JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $preset = CanvasHeaderPreset::where('slug', 'header-canonical-test')->firstOrFail();
        $props = $preset->blocks[0]['props'];

        $this->assertSame('nav_header', $preset->blocks[0]['type']);
        $this->assertSame('glass_nimbus', $props['header_skin']);
        $this->assertSame(16, (int) $props['backdrop_blur']);
        $this->assertSame('نئون استودیو', $props['logo_text']);
        $this->assertCount(2, $props['nav_links']);
        $this->assertSame('header-canonical-test', $props['_preset_slug']);
    }

    public function test_raw_elementor_json_is_converted_sanitized_and_saved(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.canvas-assets.assets.store'), [
            'kind' => 'header',
            'title' => 'هدر تبدیل‌شده المنتور',
            'slug' => 'header-elementor-test',
            'access_type' => 'free',
            'blocks' => json_encode($this->elementorDocument(), JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $preset = CanvasHeaderPreset::where('slug', 'header-elementor-test')->firstOrFail();
        $block = $preset->blocks[0];
        $props = $block['props'];

        $this->assertSame('nav_header', $block['type']);
        $this->assertSame('glass_nimbus', $props['header_skin']);
        $this->assertGreaterThanOrEqual(10, (int) $props['backdrop_blur']);
        $this->assertGreaterThanOrEqual(3, count($props['nav_links']));
        $this->assertTrue((bool) $props['show_search']);
        $this->assertSame('شروع خرید', $props['cta_text']);
        $this->assertSame('gradient', $props['cta_style']);

        $flat = json_encode($preset->blocks, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('elementor-tag', $flat);
        $this->assertStringNotContainsString('proelement.ir', $flat);
        $this->assertStringNotContainsString('shomastudio.ir', $flat);
        $this->assertStringNotContainsString('eicon-', $flat);
        $this->assertStringNotContainsString('fa-shopping-cart', $flat);

        foreach ($props['nav_links'] as $link) {
            $this->assertStringNotContainsString('proelement.ir', (string) $link['url']);
            $this->assertStringNotContainsString('shomastudio.ir', (string) $link['url']);
            $this->assertStringNotContainsString('eicon', (string) $link['icon']);
            $this->assertStringNotContainsString('fa-', (string) $link['icon']);
        }

        $this->assertDatabaseHas('canvas_asset_versions', [
            'asset_kind' => 'header',
            'asset_slug' => 'header-elementor-test',
        ]);
    }

    public function test_broken_json_is_a_persian_422_and_never_a_500(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-assets.assets.store'), [
            'kind' => 'header',
            'title' => 'هدر شکسته',
            'slug' => 'header-broken',
            'blocks' => '{"blocks": [{"type": "nav_header", "props": {]',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('blocks');

        $message = collect($response->json('errors.blocks'))->first();
        $this->assertIsString($message);
        $this->assertStringContainsString('JSON', $message);
        $this->assertSame(0, CanvasHeaderPreset::where('slug', 'header-broken')->count());
    }

    public function test_broken_json_on_the_html_form_redirects_with_an_error_instead_of_500(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.canvas-assets.assets.store'), [
            'kind' => 'header',
            'title' => 'هدر شکسته فرم',
            'slug' => 'header-broken-form',
            'blocks' => 'not-json-at-all',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('blocks');
        $this->assertSame(0, CanvasHeaderPreset::where('slug', 'header-broken-form')->count());
    }

    public function test_elementor_payload_for_a_footer_returns_a_clear_422(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-assets.assets.store'), [
            'kind' => 'footer',
            'title' => 'فوتر المنتور',
            'slug' => 'footer-elementor',
            'blocks' => json_encode($this->elementorDocument(), JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertStatus(422);
        $message = collect($response->json('errors.blocks'))->first();
        $this->assertStringContainsString('هدر', (string) $message);
    }

    public function test_convert_endpoint_returns_canonical_canvas_json(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'header',
            'payload' => json_encode($this->elementorDocument(), JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'source' => 'elementor']);

        $json = json_decode($response->json('json'), true);
        $this->assertIsArray($json);
        $this->assertSame('nav_header', $json[0]['type']);
        $this->assertArrayHasKey('props', $json[0]);
        $this->assertStringNotContainsString('elementor-tag', $response->json('json'));
    }

    public function test_convert_endpoint_builds_a_header_from_a_persian_description(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'header',
            'description' => 'هدر شیشه‌ای چسبان با منوی فروشگاه، محصولات، وبلاگ و تماس با ما و دکمه شروع خرید',
        ]);

        $response->assertOk();
        $response->assertJson(['ok' => true, 'source' => 'assistant']);

        $json = json_decode($response->json('json'), true);
        $this->assertSame('nav_header', $json[0]['type']);
        $this->assertSame('glass_nimbus', $json[0]['props']['header_skin']);
        $this->assertCount(4, $json[0]['props']['nav_links']);
        $this->assertSame('شروع خرید', $json[0]['props']['cta_text']);
        $this->assertTrue((bool) $json[0]['props']['sticky']);
    }

    public function test_convert_endpoint_rejects_empty_input_with_422(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('payload');
    }

    public function test_invalid_json_pasted_into_bulk_import_is_reported_without_500(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.canvas-assets.import-json'), [
            'json_text' => '{"button_packs": [}',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        $this->assertStringContainsString('نامعتبر', (string) session('error'));
    }

    public function test_elementor_pasted_into_bulk_import_is_stored_as_one_header_asset(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.canvas-assets.import-json'), [
            'json_text' => json_encode($this->elementorDocument(), JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertRedirect(route('admin.canvas-assets.index', ['tab' => 'headers']));
        $response->assertSessionHas('success');

        $preset = CanvasHeaderPreset::query()->latest('id')->first();
        $this->assertNotNull($preset);
        $this->assertSame('nav_header', $preset->blocks[0]['type']);
        $this->assertStringContainsString('المنتور', (string) DB::table('canvas_asset_versions')->where('asset_slug', $preset->slug)->value('changelog'));
    }

    public function test_the_index_page_exposes_the_elementor_and_assistant_converter(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.canvas-assets.index'));

        $response->assertOk();
        $response->assertSee('تبدیل خودکار کد المنتور / ساخت سریع با هوش مصنوعی', false);
        $response->assertSee(route('admin.canvas-assets.convert'), false);
        $response->assertSee('aiConvert()', false);
        $response->assertSee('aiJson', false);
    }

    public function test_normalizer_accepts_an_array_of_blocks_with_a_minimal_skin_prop(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-assets.assets.store'), [
            'kind' => 'header',
            'title' => 'هدر مینیمال',
            'slug' => 'header-minimal-skin',
            'blocks' => [
                ['id' => 'skin_only', 'type' => 'nav_header', 'props' => ['header_skin' => 'modern']],
            ],
        ]);

        $response->assertStatus(302);
        $preset = CanvasHeaderPreset::where('slug', 'header-minimal-skin')->firstOrFail();
        $this->assertSame('modern', $preset->blocks[0]['props']['header_skin']);
    }
}
