<?php

namespace Tests\Feature\ThemeBuilder;

use App\Models\CanvasButtonPack;
use App\Models\Customer;
use App\Models\Site;
use App\Models\Theme;
use App\Models\ThemeFleetUpdate;
use App\Models\ThemeRelease;
use App\Models\User;
use App\Services\LicenseServerService;
use App\Services\ThemeBuilder\ThemeFleetUpgradeService;
use App\Services\ThemeBuilder\ThemeInstallGateway;
use App\Services\ThemeBuilder\ThemeInstallResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Mockery;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use Tests\TestCase;

class FleetAuditAndBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_paginates_auto_archives_beyond_three_pages_and_filters(): void
    {
        $customer = Customer::create(['name' => 'مشتری تست', 'mobile' => '09120000101']);
        $siteA = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت آلفا',
            'domain' => 'alpha.example.ir',
            'slug' => 'alpha',
            'status' => 'active',
        ]);
        $siteB = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت بتا',
            'domain' => 'beta.example.ir',
            'slug' => 'beta',
            'status' => 'active',
        ]);

        // Create 50 audit log records (3 pages * 15 = 45 active, 5 should auto-archive)
        for ($i = 1; $i <= 50; $i++) {
            ThemeFleetUpdate::create([
                'site_id' => $i % 2 === 0 ? $siteA->id : $siteB->id,
                'update_type' => ThemeFleetUpdate::TYPE_THEME,
                'component_versions' => [
                    'theme' => ['from' => '1.0.0', 'to' => $i === 50 ? '2.5.0' : '1.0.' . $i],
                ],
                'status' => ThemeFleetUpdate::STATUS_COMPLETED,
                'changelog_summary' => $i === 50 ? 'ارتقای ویژه نسخه طلایی' : "به‌روزرسانی شماره {$i}",
            ]);
        }

        $this->assertTrue(Schema::hasColumn('theme_fleet_updates', 'archived_at'));

        /** @var ThemeFleetUpgradeService $service */
        $service = app(ThemeFleetUpgradeService::class);

        $activePage1 = $service->getAuditHistoryPaginated([], 15);
        $this->assertSame(45, $activePage1->total());
        $this->assertSame(3, $activePage1->lastPage());
        $this->assertCount(15, $activePage1->items());

        $archivedPage = $service->getAuditHistoryPaginated(['archived' => true], 15);
        $this->assertSame(5, $archivedPage->total());

        // Filter by version
        $byVersion = $service->getAuditHistoryPaginated(['version' => '2.5.0'], 15);
        $this->assertSame(1, $byVersion->total());

        // Filter by site_id
        $bySite = $service->getAuditHistoryPaginated(['site_id' => $siteA->id], 15);
        $this->assertGreaterThan(0, $bySite->total());
        foreach ($bySite->items() as $row) {
            $this->assertSame($siteA->id, $row->site_id);
        }

        // Filter by search query (domain/name)
        $byQuery = $service->getAuditHistoryPaginated(['q' => 'طلایی'], 15);
        $this->assertSame(1, $byQuery->total());
    }

    public function test_bulk_fleet_theme_update_dispatches_for_selected_sites(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $customer = Customer::create(['name' => 'مشتری گروهی', 'mobile' => '09120000102']);
        $theme = Theme::create([
            'name' => 'قالب آزمایشی',
            'slug' => 'test-bulk-theme',
            'is_active' => true,
            'current_version' => '1.1.0',
        ]);
        $release = ThemeRelease::create([
            'theme_id' => $theme->id,
            'version' => '1.1.0',
            'status' => 'published',
            'snapshot' => ['pages' => ['home' => ['blocks' => []]], 'global_styles' => []],
            'changelog' => 'نسخه ۱.۱.۰',
        ]);
        $site1 = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت اول',
            'domain' => 'one.example.ir',
            'slug' => 'one',
            'status' => 'active',
            'theme_id' => $theme->id,
        ]);
        $site2 = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت دوم',
            'domain' => 'two.example.ir',
            'slug' => 'two',
            'status' => 'active',
            'theme_id' => $theme->id,
        ]);

        $gateway = Mockery::mock(ThemeInstallGateway::class);
        $gateway->shouldReceive('upgrade')->twice()->andReturn(
            ThemeInstallResult::ok(['revision_number' => 2])
        );
        $this->app->instance(ThemeInstallGateway::class, $gateway);

        $resp = $this->actingAs($admin)->post(route('admin.onboarding.fleet-updates.apply-bulk'), [
            'items' => [
                "{$site1->id}:{$release->id}",
                "{$site2->id}:{$release->id}",
            ],
        ]);

        $resp->assertRedirect(route('admin.onboarding.create', ['tab' => 'fleet-updates']));
        $resp->assertSessionHas('success');
        $this->assertSame(2, ThemeFleetUpdate::where('status', ThemeFleetUpdate::STATUS_COMPLETED)->count());
    }

    public function test_priced_asset_marked_free_cannot_be_claimed_without_payment(): void
    {
        $customer = Customer::create(['name' => 'مشتری پرداخت', 'mobile' => '09120000103']);
        $site = Site::create([
            'title' => 'سایت تست پرداخت',
            'domain' => 'paytest.example.ir',
            'slug' => 'paytest',
            'status' => 'active',
            'is_active' => true,
            'customer_id' => $customer->id,
        ]);
        $key = $this->app->make(LicenseServerService::class)->issue($site, 'paytest.example.ir');

        CanvasButtonPack::create([
            'slug' => 'priced-but-marked-free',
            'title' => 'بسته دکمه قیمت‌دار',
            'access_type' => 'free',
            'price' => 150000,
            'is_active' => true,
            'current_version' => '1.0.0',
        ]);

        $resp = $this->withToken($key)->postJson('/api/canvas-marketplace/claim', [
            'domain' => 'paytest.example.ir',
            'asset_kind' => 'button_pack',
            'asset_key' => 'priced-but-marked-free',
        ]);

        $resp->assertStatus(403);
    }

    public function test_mobile_bottom_bar_supports_logical_padding_and_color_variables(): void
    {
        $renderer = app(BlockRenderer::class);
        $html = $renderer->renderBlock([
            'id' => 'hdr-mbb-test',
            'type' => 'nav_header',
            'props' => [
                'mobile_bottom_bar_enable' => true,
                'mobile_bottom_bar_text_color' => '#dc2626',
                'mobile_bottom_bar_item_padding' => [
                    'block-start' => 10,
                    'inline-start' => 12,
                    'block-end' => 10,
                    'inline-end' => 12,
                    'unit' => 'px',
                ],
                'mobile_bottom_bar_items' => [
                    ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                    ['label' => 'فروشگاه', 'url' => '/shop', 'icon' => 'shopping-bag'],
                ],
            ],
        ]);

        $this->assertStringContainsString('--tb-mbb-color:#dc2626', $html);
        $this->assertStringContainsString('--tb-mbb-item-padding:10px 12px 10px 12px', $html);
        $this->assertStringNotContainsString('--tb-mbb-active-color:', $html);
    }
}
