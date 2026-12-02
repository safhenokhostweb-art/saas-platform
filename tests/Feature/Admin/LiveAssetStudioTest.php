<?php

namespace Tests\Feature\Admin;

use App\Models\CanvasHeaderPreset;
use App\Models\Customer;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

/**
 * ADR-091 — Live Asset Studio contract.
 *
 * The studio must render through the same runtime as the customer site, save
 * with a real version bump, apply to selected sites, and never answer a
 * broken JSON payload with a 500.
 */
class LiveAssetStudioTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function headerPreset(): CanvasHeaderPreset
    {
        return CanvasHeaderPreset::query()->create([
            'slug' => 'studio-header-'.uniqid(),
            'title' => 'هدر استودیو',
            'category_label' => 'عمومی',
            'blocks' => [[
                'id' => 'hdr_studio',
                'type' => 'nav_header',
                'props' => array_merge(SharedHeaderSchema::defaultProps('default'), [
                    'logo_text' => 'فروشگاه استودیو',
                    'shrink_on_scroll' => true,
                ]),
            ]],
            'access_type' => 'free',
            'current_version' => '1.0.0',
            'is_active' => true,
            'sort_order' => 0,
        ]);
    }

    private function site(string $label): Site
    {
        $customer = Customer::query()->create([
            'name' => 'Customer '.$label,
            'mobile' => '0912'.random_int(1000000, 9999999),
        ]);

        return Site::query()->create([
            'customer_id' => $customer->id,
            'title' => 'Site '.$label,
            'domain' => strtolower($label).'.studio.test',
            'is_active' => true,
            'support_expires_at' => now()->addMonth(),
            'support_level' => 'pro',
        ]);
    }

    public function test_live_preview_renders_a_real_header_through_the_shared_renderer(): void
    {
        $preset = $this->headerPreset();

        $response = $this->actingAs($this->admin())->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => $preset->blocks,
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $html = (string) $response->json('html');

        $this->assertStringContainsString('data-tb-header', $html);
        $this->assertStringContainsString('فروشگاه استودیو', $html);
        $this->assertStringContainsString('tb-live-demo-content', $html);
        $this->assertStringContainsString('theme-runtime', strtolower($html));
    }

    public function test_live_preview_renders_footer_and_section_content(): void
    {
        $admin = $this->admin();

        $footerResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'footer',
            'blocks' => [[
                'id' => 'ftr_studio',
                'type' => 'nav_footer',
                'props' => ['copyright' => 'تمام حقوق برای استودیو محفوظ است.'],
            ]],
        ]);

        $footerResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'footer']);
        $this->assertStringContainsString('تمام حقوق برای استودیو محفوظ است.', (string) $footerResponse->json('html'));

        $sectionResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'section',
            'blocks' => [[
                'id' => 'sec_studio',
                'type' => 'section',
                'props' => [
                    'padding' => 'md',
                    'background' => 'transparent',
                    'container' => true,
                    'blocks' => [
                        ['id' => 'sec_head', 'type' => 'heading', 'props' => ['level' => 2, 'text' => 'سکشن آزمایشی استودیو']],
                        ['id' => 'sec_text', 'type' => 'text', 'props' => ['content' => 'متن نمونه']],
                    ],
                ],
            ]],
        ]);

        $sectionResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'section']);
        $this->assertStringContainsString('سکشن آزمایشی استودیو', (string) $sectionResponse->json('html'));
    }

    public function test_the_canvas_assets_page_embeds_the_live_studio_dialog_and_bridge(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.canvas-assets.index'));

        $response->assertOk();
        $this->assertStringContainsString('id="tb-live-studio"', $response->getContent());
        $this->assertStringContainsString('window.TBStudio', $response->getContent());
        $this->assertStringContainsString('TBStudio.openAsset', $response->getContent());
        $this->assertStringContainsString("TBStudio.openNew('header')", $response->getContent());
    }

    public function test_live_preview_rejects_malformed_json_with_a_clean_422(): void
    {
        $response = $this->actingAs($this->admin())->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => '[{"type":"nav_header"',
        ]);

        $response->assertStatus(422)->assertJson(['ok' => false]);
        $this->assertStringContainsString('JSON', (string) $response->json('message'));
    }

    public function test_html_tailwind_intake_converts_through_the_convert_endpoint(): void
    {
        $response = $this->actingAs($this->admin())->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'header',
            'payload' => '<header class="sticky top-0 bg-white/90 rounded-xl"><nav><a href="/">خانه</a><a href="/shop">فروشگاه</a></nav><a href="/start" class="btn">شروع خرید</a></header>',
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'source' => 'html']);
        $blocks = json_decode((string) $response->json('json'), true);

        $this->assertIsArray($blocks);
        $this->assertSame('nav_header', $blocks[0]['type']);
        $this->assertTrue($blocks[0]['props']['sticky']);
        $this->assertSame('شروع خرید', $blocks[0]['props']['cta_text']);
    }

    public function test_saving_the_studio_persists_blocks_bumps_the_version_and_applies_to_sites(): void
    {
        $preset = $this->headerPreset();
        $site = $this->site('studio-apply');

        $blocks = [[
            'id' => 'hdr_studio',
            'type' => 'nav_header',
            'props' => array_merge(SharedHeaderSchema::defaultProps('default'), [
                'logo_text' => 'نسخه تازه استودیو',
                'shrink_on_scroll' => false,
                'transition_duration' => 500,
            ]),
        ]];

        $response = $this->actingAs($this->admin())->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'header',
            'id' => $preset->id,
            'blocks' => $blocks,
            'apply_site_ids' => [$site->id],
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'version' => '1.0.1']);

        $preset->refresh();
        $this->assertSame('1.0.1', $preset->current_version);
        $this->assertSame('نسخه تازه استودیو', $preset->blocks[0]['props']['logo_text']);
        $this->assertFalse($preset->blocks[0]['props']['shrink_on_scroll']);

        $this->assertDatabaseHas('canvas_asset_versions', [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => $preset->slug,
            'version' => '1.0.1',
        ]);

        $this->assertDatabaseHas('site_asset_grants', [
            'site_id' => $site->id,
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => $preset->slug,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
        ]);
    }

    public function test_saving_a_rejected_json_payload_is_a_persian_422_not_a_500(): void
    {
        $preset = $this->headerPreset();

        $response = $this->actingAs($this->admin())->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'header',
            'id' => $preset->id,
            'blocks' => '[{"type":"nav_header"',
        ]);

        $response->assertStatus(422)->assertJson(['ok' => false]);
        $this->assertStringContainsString('JSON', (string) $response->json('message'));
    }

    public function test_combined_verdant_html_theme_tailwind_and_js_converts_and_renders_live_preview(): void
    {
        $admin = $this->admin();

        $combined = <<<'CODE'
@theme {
  --color-verdant-950: #022c22;
  --color-verdant-600: #059669;
  --color-verdant-300: #6ee7b7;
}
.tnv-06-pill { border: 1px solid rgba(110, 231, 183, 0.35); }

<header id="tnv-06" class="sticky top-0 bg-verdant-950/90 text-white backdrop-blur-md rounded-2xl transition duration-300 data-shrunk:h-16">
  <div class="max-w-7xl h-20 group-data-shrunk:h-16 flex items-center justify-between">
    <a href="/" class="brand">Verdant Studio</a>
    <nav>
      <a href="/">خانه</a>
      <a href="/shop">فروشگاه</a>
    </nav>
    <a href="/start" class="btn bg-verdant-600 text-white rounded-full">شروع کنید</a>
  </div>
</header>

const hdr = document.getElementById('tnv-06');
const observer = new IntersectionObserver(([e]) => hdr.toggleAttribute('data-shrunk', !e.isIntersecting));
observer.observe(document.body);
CODE;

        $convertResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'header',
            'payload' => $combined,
        ]);

        $convertResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'header', 'source' => 'html']);
        $blocks = $convertResponse->json('blocks');
        $this->assertSame('nav_header', $blocks[0]['type']);
        $this->assertTrue((bool) $blocks[0]['props']['shrink_on_scroll']);
        $this->assertSame(64, $blocks[0]['props']['shrink_height']);
        $this->assertSame('Verdant Studio', $blocks[0]['props']['logo_text']);
        $this->assertArrayHasKey('topbar_enable', $blocks[0]['props']);
        $this->assertArrayHasKey('show_dark_toggle', $blocks[0]['props']);
        $this->assertArrayHasKey('show_cart', $blocks[0]['props']);

        $previewResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => $blocks,
        ]);

        $previewResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $html = (string) $previewResponse->json('html');
        $this->assertStringContainsString('tb-nav-header', $html);
        $this->assertStringContainsString('Verdant Studio', $html);
        $this->assertStringContainsString('data-tb-hdr-css=', $html);
        $this->assertStringContainsString('.tnv-06-pill', $html);
    }

    public function test_live_preview_accepts_direct_props_object_and_single_block_object(): void
    {
        $admin = $this->admin();

        $directProps = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'props' => [
                'header_skin' => 'modern',
                'logo_text' => 'هدر مستقیم تست',
                'bg_color' => '#0f172a',
            ],
        ]);

        $directProps->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $this->assertStringContainsString('هدر مستقیم تست', (string) $directProps->json('html'));
        $this->assertStringContainsString('tb-header-skin--modern', (string) $directProps->json('html'));

        $singleBlock = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => [
                'type' => 'nav_header',
                'props' => [
                    'header_skin' => 'default',
                    'logo_text' => 'تک بلوک استاندارد',
                ],
            ],
        ]);

        $singleBlock->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $this->assertStringContainsString('تک بلوک استاندارد', (string) $singleBlock->json('html'));
    }

    public function test_live_studio_page_includes_locked_layout_drag_json_apply_and_code_intake(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.canvas-assets.index'));
        $response->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringContainsString('height: 90vh; max-height: 90vh;', $html);
        $this->assertStringContainsString('flex-shrink: 0; cursor: move;', $html);
        $this->assertStringContainsString('max-height: 360px; overflow-y: auto; resize: vertical;', $html);
        $this->assertStringContainsString('data-action="apply-json"', $html);
        $this->assertStringContainsString('data-action="reset-position"', $html);
        $this->assertStringContainsString('data-action="fullscreen"', $html);
        $this->assertStringContainsString('data-tab="code"', $html);
        $this->assertStringContainsString('data-action="convert-and-apply"', $html);
        $this->assertStringContainsString('تبدیل و اعمال فوری در پیش‌نمایش زنده', $html);
    }

    public function test_saving_new_asset_from_live_studio_creates_preset_and_version(): void
    {
        $admin = $this->admin();
        $site = $this->site('new-studio');

        $response = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'header',
            'id' => 0,
            'title' => 'هدر جدید استودیو',
            'blocks' => [[
                'type' => 'nav_header',
                'props' => ['logo_text' => 'برند تازه', 'shrink_on_scroll' => true],
            ]],
            'apply_site_ids' => [$site->id],
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'version' => '1.0.0']);
        $this->assertDatabaseHas('canvas_header_presets', ['title' => 'هدر جدید استودیو']);
        $this->assertDatabaseHas('site_asset_grants', ['site_id' => $site->id, 'asset_kind' => AssetRef::KIND_HEADER]);
    }

    public function test_live_studio_converts_and_previews_all_asset_families_with_direction_and_zero_overwrite(): void
    {
        $admin = $this->admin();

        // 1) Verdant English Header defaults to RTL on convert + live-preview, and respects explicit LTR toggle
        $hdrRes = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'header',
            'payload' => '<header class="sticky top-0 bg-white/85"><div class="h-18 px-6"><a href="/"><span class="w-8 h-8 rounded-lg bg-emerald-600 text-white"><svg viewBox="0 0 24 24"><path d="M5 12h14"/></svg></span><span>Verdant</span></a><nav><ul><li><a href="/" aria-current="page">Home</a></li><li><a href="/docs">Docs</a></li></ul></nav><a href="/login" class="border border-slate-300 text-slate-900">Log in</a><a href="/trial" class="bg-emerald-600 text-white">Try free</a></div></header>',
        ]);
        $hdrRes->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $hdrBlocks = $hdrRes->json('blocks');
        $this->assertSame('rtl', $hdrBlocks[0]['props']['direction']);
        $this->assertSame('Verdant', $hdrBlocks[0]['props']['logo_text']);

        $hdrPreview = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => $hdrBlocks,
        ]);
        $hdrPreview->assertOk();
        $this->assertStringContainsString('dir="rtl"', (string) $hdrPreview->json('html'));
        $this->assertStringNotContainsString('برند شما', (string) $hdrPreview->json('html'));

        $hdrBlocks[0]['props']['direction'] = 'ltr';
        $hdrLtrPreview = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => $hdrBlocks,
        ]);
        $hdrLtrPreview->assertOk();
        $this->assertStringContainsString('dir="ltr"', (string) $hdrLtrPreview->json('html'));

        // 2) Button List & Icon List convert + live-preview
        $btnRes = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'button_list',
            'payload' => '<div class="flex gap-3"><a href="/go" class="bg-emerald-600 text-white rounded-lg">Launch App</a></div>',
        ]);
        $btnRes->assertOk()->assertJson(['ok' => true, 'kind' => 'button_list']);
        $btnPreview = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'button_list',
            'blocks' => $btnRes->json('blocks'),
        ]);
        $btnPreview->assertOk();
        $this->assertStringContainsString('Launch App', (string) $btnPreview->json('html'));

        // 3) Motion @keyframes convert + live-preview
        $motionRes = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'motion',
            'payload' => '@keyframes floatOrb { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-10px); } } <div class="orb">Animated Orb</div>',
        ]);
        $motionRes->assertOk()->assertJson(['ok' => true, 'kind' => 'motion']);
        $motionPreview = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'motion',
            'blocks' => $motionRes->json('blocks'),
        ]);
        $motionPreview->assertOk();
        $this->assertStringContainsString('Animated Orb', (string) $motionPreview->json('html'));
        $this->assertStringContainsString('floatOrb', (string) $motionPreview->json('html'));
    }
}
