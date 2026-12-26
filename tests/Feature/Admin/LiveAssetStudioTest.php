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

    public function test_prism_tv_mm12_header_converts_with_separate_megamenu_columns_dark_glass_colors_and_interactive_preview(): void
    {
        $admin = $this->admin();

        $html = <<<'HTML'
<section class="mm-12" aria-labelledby="mm-12-title">
  <h2 class="mm-12__sr" id="mm-12-title">Prism TV</h2>
  <div class="mm-12__theme">
    <input class="mm-12__theme-input" type="checkbox" id="mm-12-theme">
    <label class="mm-12__theme-label" for="mm-12-theme">
      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 3.5a8.5 8.5 0 0 0 0 17Z" fill="currentColor"/></svg>
      <span class="mm-12__sr">Toggle dark theme</span>
    </label>
  </div>
  <header class="mm-12__shell">
    <div class="mm-12__bar">
      <a class="mm-12__brand" href="#mm-12-title">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 3 19h18Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
        Prism<b>TV</b>
      </a>
      <nav class="mm-12__nav" aria-label="Primary">
        <ul class="mm-12__list">
          <li><button class="mm-12__trigger" type="button" data-mm12-for="mm-12-sec-browse" aria-expanded="false" aria-controls="mm-12-panel">Browse</button></li>
          <li><button class="mm-12__trigger" type="button" data-mm12-for="mm-12-sec-live" aria-expanded="false" aria-controls="mm-12-panel">Live</button></li>
          <li><button class="mm-12__trigger" type="button" data-mm12-for="mm-12-sec-kids" aria-expanded="false" aria-controls="mm-12-panel">Kids</button></li>
          <li><a class="mm-12__plain" href="#mm-12-title">My list</a></li>
        </ul>
      </nav>
      <div class="mm-12__utils">
        <span class="mm-12__search" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/></svg></span>
        <span class="mm-12__avatar" aria-hidden="true">SR</span>
      </div>
    </div>
    <div class="mm-12__panel" id="mm-12-panel" aria-label="Browse">
      <div class="mm-12__sections">
        <div class="mm-12__rail" role="presentation">
          <span class="mm-12__rail-tab" data-mm12-tab="mm-12-sec-browse">Browse</span>
          <span class="mm-12__rail-tab" data-mm12-tab="mm-12-sec-live">Live</span>
          <span class="mm-12__rail-tab" data-mm12-tab="mm-12-sec-kids">Kids</span>
        </div>
        <section class="mm-12__section" id="mm-12-sec-browse" aria-label="Browse">
          <div class="mm-12__cols">
            <div class="mm-12__col"><h3 class="mm-12__col-head">Genres</h3><ul class="mm-12__links"><li><a href="#mm-12-title">Drama</a></li><li><a href="#mm-12-title">Documentary</a></li><li><a href="#mm-12-title">Comedy</a></li><li><a href="#mm-12-title">Thriller</a></li></ul></div>
            <div class="mm-12__col"><h3 class="mm-12__col-head">Collections</h3><ul class="mm-12__links"><li><a href="#mm-12-title">Prism Originals</a></li><li><a href="#mm-12-title">Award winners</a></li><li><a href="#mm-12-title">Leaving soon</a></li></ul></div>
            <ul class="mm-12__tiles">
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--a"></span><b>Northwind</b><span>S2 &middot; new episode</span></a></li>
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--b"></span><b>The Long Coast</b><span>Documentary</span></a></li>
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--c"></span><b>Basalt</b><span>Limited series</span></a></li>
            </ul>
          </div>
        </section>
        <section class="mm-12__section" id="mm-12-sec-live" aria-label="Live" hidden>
          <div class="mm-12__cols">
            <div class="mm-12__col"><h3 class="mm-12__col-head">Channels</h3><ul class="mm-12__links"><li><a href="#mm-12-title">Prism One</a></li><li><a href="#mm-12-title">Prism News</a></li><li><a href="#mm-12-title">Prism Sport</a></li></ul></div>
            <div class="mm-12__col"><h3 class="mm-12__col-head">Tonight</h3><ul class="mm-12__links"><li><a href="#mm-12-title">20:00 &mdash; Match of the week</a></li><li><a href="#mm-12-title">21:30 &mdash; Late review</a></li></ul></div>
            <ul class="mm-12__tiles">
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--d"></span><b>On now</b><span>Prism News at Six</span></a></li>
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--a"></span><b>Up next</b><span>Coastal Rescue</span></a></li>
            </ul>
          </div>
        </section>
        <section class="mm-12__section" id="mm-12-sec-kids" aria-label="Kids" hidden>
          <div class="mm-12__cols">
            <div class="mm-12__col"><h3 class="mm-12__col-head">Ages</h3><ul class="mm-12__links"><li><a href="#mm-12-title">Under 5</a></li><li><a href="#mm-12-title">5 to 8</a></li><li><a href="#mm-12-title">9 and up</a></li></ul></div>
            <div class="mm-12__col"><h3 class="mm-12__col-head">Controls</h3><ul class="mm-12__links"><li><a href="#mm-12-title">Profile PIN</a></li><li><a href="#mm-12-title">Watch limits</a></li></ul></div>
            <ul class="mm-12__tiles">
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--e"></span><b>Fern and Friends</b><span>S4</span></a></li>
              <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--b"></span><b>Orbit Explorers</b><span>New</span></a></li>
            </ul>
          </div>
        </section>
      </div>
    </div>
  </header>
</section>
HTML;

        $css = <<<'CSS'
.mm-12 {
  --mm-12-bg: #070a14;
  --mm-12-solid: #101728;
  --mm-12-surf: rgba(16, 23, 40, 0.72);
  --mm-12-surf: color-mix(in oklab, #101728 76%, transparent);
  --mm-12-line: #223052;
  --mm-12-ink: #e9eefb;
  --mm-12-mut: #93a3c6;
  --mm-12-acc: #6aa8ff;
  --mm-12-acc: oklch(74% 0.15 258);
  --mm-12-blur: 16px;
  background-color: var(--mm-12-bg);
  color: var(--mm-12-ink);
}
.mm-12__shell {
  border: 1px solid var(--mm-12-line);
  border-radius: 20px;
  background: var(--mm-12-surf);
  backdrop-filter: blur(var(--mm-12-blur));
}
.mm-12__bar { min-block-size: 68px; border-block-end: 1px solid var(--mm-12-line); }
.mm-12__trigger, .mm-12__plain { color: var(--mm-12-ink); }
.mm-12__trigger[aria-expanded="true"] { color: var(--mm-12-acc); }
.mm-12__col-head { color: var(--mm-12-mut); }
.mm-12__links a { color: var(--mm-12-ink); }
CSS;

        $js = <<<'JS'
const root = document.querySelector('.mm-12');
const panel = root.querySelector('.mm-12__panel');
const triggers = Array.from(root.querySelectorAll('.mm-12__trigger'));
triggers.forEach((t) => t.addEventListener('click', () => panel.classList.add('mm-12__panel--open')));
JS;

        $convertResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'header',
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ]);

        $convertResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'header', 'source' => 'html']);
        $blocks = $convertResponse->json('blocks');
        $props = $blocks[0]['props'];

        $this->assertSame('PrismTV', $props['logo_text']);
        $this->assertTrue((bool) $props['show_search']);
        $this->assertTrue((bool) $props['show_dark_toggle']);
        $this->assertSame('modern', $props['header_skin']);
        $this->assertSame(16, $props['backdrop_blur']);
        $this->assertSame('#e9eefb', $props['text_color']);
        $this->assertSame('#101728', $props['mega_bg']);
        $this->assertSame('#223052', $props['mega_border_color']);
        $this->assertSame('#93a3c6', $props['mega_title_color']);
        $this->assertSame('#e9eefb', $props['mega_link_color']);

        // Exactly 4 top-level nav links (Browse, Live, Kids, My list) with distinct per-trigger megamenu columns
        $this->assertCount(4, $props['nav_links']);
        $this->assertSame('Browse', $props['nav_links'][0]['label']);
        $this->assertCount(3, $props['nav_links'][0]['mega_columns']);
        $this->assertSame('Genres', $props['nav_links'][0]['mega_columns'][0]['title']);
        $this->assertSame('Collections', $props['nav_links'][0]['mega_columns'][1]['title']);
        $this->assertStringContainsString('Northwind', $props['nav_links'][0]['mega_columns'][2]['items'][0]['label']);

        $this->assertSame('Live', $props['nav_links'][1]['label']);
        $this->assertCount(3, $props['nav_links'][1]['mega_columns']);
        $this->assertSame('Channels', $props['nav_links'][1]['mega_columns'][0]['title']);
        $this->assertSame('Tonight', $props['nav_links'][1]['mega_columns'][1]['title']);

        $this->assertSame('Kids', $props['nav_links'][2]['label']);
        $this->assertCount(3, $props['nav_links'][2]['mega_columns']);
        $this->assertSame('Ages', $props['nav_links'][2]['mega_columns'][0]['title']);
        $this->assertSame('Controls', $props['nav_links'][2]['mega_columns'][1]['title']);

        $this->assertSame('My list', $props['nav_links'][3]['label']);
        $this->assertEmpty($props['nav_links'][3]['mega_enabled'] ?? false);

        // Live preview renders Canvas megamenu structure, scoped CSS variables, and interactive site-header.js
        $previewResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => $blocks,
        ]);
        $previewResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $previewHtml = (string) $previewResponse->json('html');
        $this->assertStringContainsString('PrismTV', $previewHtml);
        $this->assertStringContainsString('tb-mega-menu-item', $previewHtml);
        $this->assertStringContainsString('tb-mega-menu-cols', $previewHtml);
        $this->assertStringContainsString('Genres', $previewHtml);
        $this->assertStringContainsString('Channels', $previewHtml);
        $this->assertStringContainsString('Ages', $previewHtml);
        $this->assertStringContainsString('Northwind', $previewHtml);
        $this->assertStringContainsString('--mm-12-bg', $previewHtml);
        $this->assertStringContainsString('tb-mega-open', $previewHtml);
    }

    public function test_prism_tv_mm12_full_fidelity_mode_converts_previews_and_saves_with_100_percent_fidelity(): void
    {
        $admin = $this->admin();

        $html = <<<'HTML'
<section class="mm-12" aria-labelledby="mm-12-title">
  <h2 class="mm-12__sr" id="mm-12-title">Prism TV</h2>
  <div class="mm-12__theme">
    <input class="mm-12__theme-input" type="checkbox" id="mm-12-theme">
    <label class="mm-12__theme-label" for="mm-12-theme">Toggle dark theme</label>
  </div>
  <header class="mm-12__shell">
    <div class="mm-12__bar">
      <a class="mm-12__brand" href="#mm-12-title">Prism<b>TV</b></a>
      <nav class="mm-12__nav" aria-label="Primary">
        <ul class="mm-12__list">
          <li><button class="mm-12__trigger" type="button" data-mm12-for="mm-12-sec-browse" aria-expanded="false" aria-controls="mm-12-panel">Browse</button></li>
          <li><a class="mm-12__plain" href="#mm-12-title">My list</a></li>
        </ul>
      </nav>
    </div>
    <div class="mm-12__panel" id="mm-12-panel" aria-label="Browse">
      <section class="mm-12__section" id="mm-12-sec-browse">
        <ul class="mm-12__tiles">
          <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--a"></span><b>Northwind</b><span>S2</span></a></li>
          <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--b"></span><b>The Long Coast</b><span>Documentary</span></a></li>
          <li><a href="#mm-12-title"><span class="mm-12__art mm-12__art--c"></span><b>Basalt</b><span>Limited series</span></a></li>
        </ul>
      </section>
    </div>
  </header>
</section>
HTML;

        $css = <<<'CSS'
.mm-12 { --mm-12-bg: #070a14; --mm-12-acc: #6aa8ff; background: var(--mm-12-bg); }
.mm-12:has(.mm-12__theme-input:checked) { --mm-12-bg: #eef2fb; }
.mm-12__shell { border-radius: 20px; backdrop-filter: blur(16px); }
.mm-12__panel { display: grid; grid-template-rows: 0fr; transition: grid-template-rows 280ms ease; }
.mm-12__panel--open { grid-template-rows: 1fr; }
.mm-12__art--a { background: linear-gradient(140deg, #3b82f6, #8b5cf6); }
.mm-12__art--b { background: linear-gradient(140deg, #0ea5e9, #14b8a6); }
.mm-12__art--c { background: linear-gradient(140deg, #f43f5e, #f59e0b); }
CSS;

        $js = <<<'JS'
const root = document.querySelector('.mm-12');
const nav = root.querySelector('.mm-12__nav');
const panel = root.querySelector('.mm-12__panel');
const onClick = (e) => { if (e.target.closest('.mm-12__trigger')) panel.classList.add('mm-12__panel--open'); };
nav.addEventListener('click', onClick);
root.__mmCleanup = () => nav.removeEventListener('click', onClick);
JS;

        $convertResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.convert'), [
            'kind' => 'header',
            'full_fidelity' => true,
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ]);

        $convertResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'header', 'source' => 'html']);
        $blocks = $convertResponse->json('blocks');
        $this->assertSame('full_fidelity', $blocks[0]['props']['custom_render_mode']);
        $this->assertStringContainsString('mm-12__shell', $blocks[0]['props']['custom_html']);
        $this->assertStringContainsString('border-radius: 20px;', $blocks[0]['props']['custom_css']);
        $this->assertStringContainsString('__mmCleanup', $blocks[0]['props']['custom_js']);

        $previewResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
            'kind' => 'header',
            'blocks' => $blocks,
        ]);

        $previewResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $previewHtml = (string) $previewResponse->json('html');
        $this->assertStringContainsString('data-tb-full-fidelity="1"', $previewHtml);
        $this->assertStringContainsString('data-tb-custom-asset="1"', $previewHtml);
        $this->assertStringContainsString('border-radius: 20px;', $previewHtml);
        $this->assertStringContainsString('Northwind', $previewHtml);
        $this->assertStringContainsString('The Long Coast', $previewHtml);
        $this->assertStringContainsString('Basalt', $previewHtml);
        $this->assertStringContainsString('window.__tbRunCustomAsset', $previewHtml);
        $this->assertStringContainsString('data-tb-base-id="base:header"', $previewHtml);
        $this->assertStringContainsString('tb-custom-hdr-burger', $previewHtml);
        $this->assertStringNotContainsString('tb-nav-header-auth', $previewHtml);

        $saveResponse = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'header',
            'id' => 0,
            'title' => 'Prism TV Full Fidelity',
            'blocks' => $blocks,
        ]);

        $saveResponse->assertOk()->assertJson(['ok' => true, 'kind' => 'header']);
        $savedId = (int) $saveResponse->json('id');
        $this->assertGreaterThan(0, $savedId);

        $loadResponse = $this->actingAs($admin)->getJson(route('admin.canvas-assets.live-asset.load', [
            'kind' => 'header',
            'id' => $savedId,
        ]));
        $loadResponse->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('full_fidelity', $loadResponse->json('blocks.0.props.custom_render_mode'));
        $this->assertStringContainsString('mm-12__shell', (string) $loadResponse->json('blocks.0.props.custom_html'));
    }

    public function test_full_fidelity_quick_edit_roundtrip_for_header_footer_section(): void
    {
        $admin = $this->admin();

        $cases = [
            'header' => [
                'id' => 'hdr_ff',
                'type' => 'nav_header',
                'html' => '<div class="hero"><a class="cta" href="/old">Old</a><h2 class="title">Hello</h2></div>',
                'css' => '.hero{--brand:#111; color:var(--brand); background:var(--brand);} .title{--brand:#222; color:var(--brand);} .cta{--brand:#333;}',
            ],
            'footer' => [
                'id' => 'ftr_ff',
                'type' => 'nav_footer',
                'html' => '<div class="foot"><a class="cta" href="/old">Old</a><p class="title">Hello</p></div>',
                'css' => '.foot{--brand:#111; color:var(--brand); background:var(--brand);} .title{--brand:#222; color:var(--brand);} .cta{--brand:#333;}',
            ],
            'section' => [
                'id' => 'sec_ff',
                'type' => 'section',
                'html' => '<div class="sec"><a class="cta" href="/old">Old</a><h3 class="title">Hello</h3></div>',
                'css' => '.sec{--brand:#111; color:var(--brand); background:var(--brand);} .title{--brand:#222; color:var(--brand);} .cta{--brand:#333;}',
            ],
        ];

        foreach ($cases as $kind => $case) {
            $blocks = [[
                'id' => $case['id'],
                'type' => $case['type'],
                'props' => [
                    'custom_render_mode' => 'full_fidelity',
                    'custom_html' => $case['html'],
                    'custom_css' => $case['css'],
                    'custom_js' => 'window.__tbFfRuns = (window.__tbFfRuns||0)+1; return function(){};',
                    'custom_css_vars' => [['name' => '--brand', 'value' => '#ff0000']],
                    'custom_links' => [['index' => 0, 'text' => 'New Link', 'href' => '/new-link']],
                    'custom_texts' => [['index' => 0, 'text' => 'New Title']],
                ],
            ]];

            $preview = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-preview'), [
                'kind' => $kind,
                'blocks' => $blocks,
            ]);
            $preview->assertOk()->assertJson(['ok' => true, 'kind' => $kind]);
            $html = (string) $preview->json('html');
            $this->assertStringContainsString('New Link', $html);
            $this->assertStringContainsString('/new-link', $html);
            $this->assertStringContainsString('New Title', $html);
            $this->assertSame(3, preg_match_all('/--brand\s*:\s*#ff0000\s*;/', $html));
            $this->assertStringContainsString('data-tb-custom-asset-runtime="1"', $html);
            $this->assertStringContainsString('window.__tbRunCustomAsset', $html);

            $save = $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-asset.save'), [
                'kind' => $kind,
                'id' => 0,
                'title' => 'FF ' . $kind,
                'blocks' => $blocks,
            ]);
            $save->assertOk()->assertJson(['ok' => true, 'kind' => $kind]);
            $id = (int) $save->json('id');
            $this->assertGreaterThan(0, $id);

            $load = $this->actingAs($admin)->getJson(route('admin.canvas-assets.live-asset.load', ['kind' => $kind, 'id' => $id]));
            $load->assertOk()->assertJson(['ok' => true]);
            $props = $load->json('blocks.0.props');
            $this->assertSame('full_fidelity', $props['custom_render_mode']);
            $this->assertSame('#ff0000', $props['custom_css_vars'][0]['value'] ?? null);
            $this->assertSame('/new-link', $props['custom_links'][0]['href'] ?? null);
            $this->assertSame('New Title', $props['custom_texts'][0]['text'] ?? null);
        }
    }

    public function test_full_fidelity_runtime_contract_supports_update_block_reexecution_hooks(): void
    {
        $runtime = file_get_contents(base_path('packages/saas-platform/modules/theme-runtime/resources/views/canvas/runtime.blade.php'));
        $livePreview = file_get_contents(resource_path('views/admin/theme-builder/canvas-live-preview.blade.php'));
        $runner = file_get_contents(base_path('packages/saas-platform/modules/theme-runtime/src/Fidelity/FidelityScriptRunner.php'));

        $this->assertIsString($runtime);
        $this->assertStringContainsString('cleanupFidelityRoot', $runtime);
        $this->assertStringContainsString('executeScripts', $runtime);
        $this->assertStringContainsString('__tbCleanupCustomAsset', $runtime);

        $this->assertIsString($livePreview);
        $this->assertStringContainsString("case 'updateBlock':", $livePreview);
        $this->assertStringContainsString("updateBlockHtml(d.blockId, d.html || '');", $livePreview);
        $this->assertStringContainsString("case 'setProp':", $livePreview);

        $this->assertIsString($runner);
        $this->assertStringContainsString('window.TBFidelityRuntime', $runner);
        $this->assertStringContainsString('api.init', $runner);
        $this->assertStringContainsString('api.cleanup', $runner);
        $this->assertStringContainsString('window.__tbRunCustomAsset', $runner);
    }

    public function test_header_1_live_save_strips_extra_props_and_sync_service_patches_customer_site_payload(): void
    {
        $preset = CanvasHeaderPreset::query()->updateOrCreate(
            ['slug' => 'header-hdr-shrkty-1'],
            [
                'title' => 'هدر شرکتی 1',
                'category_label' => 'شرکتی',
                'blocks' => [[
                    'id' => 'hdr_corp_glass_01',
                    'type' => 'nav_header',
                    'props' => array_merge(SharedHeaderSchema::defaultProps('default'), [
                        '_preset_slug' => 'header-hdr-shrkty-1',
                        'custom_render_mode' => 'full_fidelity',
                        'custom_html' => '<header class="corp-header"><div class="corp-bar">آرسین</div></header>',
                        'custom_css' => ':root { --corp-surface: rgba(255, 255, 255, 0.88); --corp-accent: #1E3A8A; }',
                        'bg_color' => 'rgba(255, 255, 255, 0.88)',
                    ]),
                ]],
                'access_type' => 'free',
                'current_version' => '1.0.0',
                'is_active' => true,
                'sort_order' => 0,
            ]
        );

        $site = $this->site('header1-sync');
        $response = $this->actingAs($this->admin())->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'header',
            'id' => $preset->id,
            'blocks' => [[
                'id' => 'hdr_corp_glass_01',
                'type' => 'nav_header',
                'props' => [
                    '_preset_slug' => 'header-hdr-shrkty-1',
                    'custom_render_mode' => 'full_fidelity',
                    'custom_html' => '<header class="corp-header"><div class="corp-bar">آرسین به‌روز</div></header>',
                    'custom_css' => ':root { --corp-surface: rgba(255, 255, 255, 0.88); --corp-accent: #0F766E; }',
                    'custom_css_vars' => [['name' => '--corp-accent', 'value' => '#0F766E', 'is_color' => true]],
                    'prism_avatar_text' => 'SR',
                    'prism_accent_color' => '#6aa8ff',
                    'bg_color' => 'rgba(255, 255, 255, 0.88)',
                    'cta_bg_color' => '#0F766E',
                ],
            ]],
            'apply_site_ids' => [$site->id],
        ]);

        $response->assertOk()->assertJson(['ok' => true, 'slug' => 'header-hdr-shrkty-1']);
        $savedProps = $response->json('blocks.0.props');
        $this->assertSame([], $savedProps['custom_css_vars']);
        $this->assertArrayNotHasKey('prism_avatar_text', $savedProps);
        $this->assertArrayNotHasKey('prism_accent_color', $savedProps);
        $this->assertSame('#0F766E', $savedProps['cta_bg_color']);

        // Verify payload patch helper updates mismatched block IDs cleanly and leaves unrelated headers alone
        $sync = app(\App\Services\AssetProvisioning\CustomerSiteHeaderSyncService::class);
        $newBlock = $response->json('blocks.0');

        $draftPayload = [
            'header_blocks' => [[
                'id' => 'blk_old_random_id',
                'type' => 'nav_header',
                'props' => ['_preset_slug' => 'header-hdr-shrkty-1', 'cta_bg_color' => '#1E3A8A'],
            ]],
        ];
        $this->assertTrue($sync->patchPayloadHeader($draftPayload, $newBlock, 'header-hdr-shrkty-1'));
        $this->assertSame('hdr_corp_glass_01', $draftPayload['header_blocks'][0]['id']);
        $this->assertSame('#0F766E', $draftPayload['header_blocks'][0]['props']['cta_bg_color']);

        $otherPayload = [
            'header_blocks' => [[
                'id' => 'hdr_other',
                'type' => 'nav_header',
                'props' => ['_preset_slug' => 'header-hdr-shrkty-5'],
            ]],
        ];
        $this->assertFalse($sync->patchPayloadHeader($otherPayload, $newBlock, 'header-hdr-shrkty-1', false));
        $this->assertSame('header-hdr-shrkty-5', $otherPayload['header_blocks'][0]['props']['_preset_slug']);
    }
}
