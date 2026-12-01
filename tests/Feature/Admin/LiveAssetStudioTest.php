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
}
