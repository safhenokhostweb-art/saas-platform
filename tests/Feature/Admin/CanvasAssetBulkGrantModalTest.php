<?php

namespace Tests\Feature\Admin;

use App\Models\CanvasButtonPack;
use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasIconPack;
use App\Models\CanvasSectionPreset;
use App\Models\Customer;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Models\User;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGroup;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;
use Tests\TestCase;

class CanvasAssetBulkGrantModalTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::withTrashed()->firstOrCreate(
            ['mobile' => '09129998878'],
            [
                'name' => 'Admin Bulk Grant Test',
                'password' => Hash::make('secret123'),
                'is_admin' => true,
                'is_active' => true,
            ]
        );
    }

    private function createSite(string $label): Site
    {
        $customer = Customer::query()->create([
            'name' => "Customer {$label}",
            'mobile' => '0912' . random_int(1000000, 9999999),
        ]);

        return Site::query()->create([
            'customer_id' => $customer->id,
            'title' => "Site {$label}",
            'domain' => strtolower("{$label}.tenant.test"),
            'is_active' => true,
            'support_expires_at' => now()->addMonth(),
            'support_level' => 'pro',
        ]);
    }

    private function createManagedAssets(): array
    {
        $header = CanvasHeaderPreset::query()->create([
            'slug' => 'grant-test-header',
            'title' => 'Grant Test Header',
            'access_type' => 'paid',
            'price' => 1000,
            'current_version' => '1.1.0',
            'is_active' => true,
            'blocks' => [],
        ]);
        $footer = CanvasFooterPreset::query()->create([
            'slug' => 'grant-test-footer',
            'title' => 'Grant Test Footer',
            'access_type' => 'paid',
            'price' => 1000,
            'current_version' => '1.1.0',
            'is_active' => true,
            'blocks' => [],
        ]);
        $section = CanvasSectionPreset::query()->create([
            'slug' => 'grant-test-section',
            'title' => 'Grant Test Section',
            'access_type' => 'paid',
            'price' => 1000,
            'current_version' => '1.1.0',
            'is_active' => true,
            'blocks' => [],
        ]);
        $button = CanvasButtonPack::query()->create([
            'slug' => 'grant-test-buttons',
            'title' => 'Grant Test Buttons',
            'access_type' => 'paid',
            'price' => 1000,
            'current_version' => '1.1.0',
            'is_active' => true,
        ]);
        $icon = CanvasIconPack::query()->create([
            'slug' => 'grant-test-icons',
            'title' => 'Grant Test Icons',
            'access_type' => 'paid',
            'price' => 1000,
            'current_version' => '1.1.0',
            'is_active' => true,
        ]);
        $group = MotionGroup::query()->create([
            'name' => 'Grant Test Group',
            'slug' => 'grant-test-group',
            'ownership_type' => MotionGraphic::OWNERSHIP_GLOBAL,
        ]);
        $motion = MotionGraphic::query()->create([
            'name' => 'Grant Test Motion',
            'slug' => 'grant-test-motion',
            'ownership_type' => MotionGraphic::OWNERSHIP_GLOBAL,
            'group_id' => $group->id,
            'engine' => 'svg-js',
            'asset_type' => 'svg',
            'source_definition_json' => [],
            'editable_schema_json' => [],
            'runtime_configuration' => ['license_tier' => MotionGraphic::LICENSE_TIER_PREMIUM],
            'visibility' => MotionGraphic::VISIBILITY_PRIVATE,
            'access_type' => 'paid',
            'price' => 1000,
            'current_version' => '1.1.0',
            'created_by_actor_identifier' => 'test',
        ]);

        return [
            ['asset_kind' => AssetRef::KIND_HEADER, 'asset_key' => $header->slug, 'version' => '1.1.0', 'id' => $header->id],
            ['asset_kind' => AssetRef::KIND_FOOTER, 'asset_key' => $footer->slug, 'version' => '1.1.0', 'id' => $footer->id],
            ['asset_kind' => AssetRef::KIND_SECTION, 'asset_key' => $section->slug, 'version' => '1.1.0', 'id' => $section->id],
            ['asset_kind' => AssetRef::KIND_BUTTON_PACK, 'asset_key' => $button->slug, 'version' => '1.1.0', 'id' => $button->id],
            ['asset_kind' => AssetRef::KIND_ICON_PACK, 'asset_key' => $icon->slug, 'version' => '1.1.0', 'id' => $icon->id],
            ['asset_kind' => AssetRef::KIND_MOTION, 'asset_key' => $motion->slug, 'version' => '1.1.0', 'id' => $motion->id],
            ['asset_kind' => AssetRef::KIND_TEMPLATE, 'asset_key' => 'solar-header', 'version' => '', 'id' => 'solar-header'],
        ];
    }

    private function seedEntitlementCache(Site $site): void
    {
        Cache::put("site_asset_entitlements_{$site->id}", 'cached', now()->addHour());
        Cache::put("site_{$site->id}_entitlements", 'cached', now()->addHour());
    }

    private function assertEntitlementCachePresent(Site $site, bool $present): void
    {
        $this->assertSame($present, Cache::has("site_asset_entitlements_{$site->id}"));
        $this->assertSame($present, Cache::has("site_{$site->id}_entitlements"));
    }

    public function test_index_provides_safe_site_search_all_categories_and_bulk_modal_markup(): void
    {
        $assets = $this->createManagedAssets();
        $site = $this->createSite('modal-view');
        $hostileTitle = 'Site </script><script>alert("grant")</script>';
        $site->update(['title' => $hostileTitle]);
        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => $assets[0]['asset_key'],
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.canvas-assets.index', ['tab' => 'headers']));

        $response->assertOk();
        $response->assertViewHas('grantSites', function ($sites) use ($site, $hostileTitle) {
            $record = collect($sites)->firstWhere('id', $site->id);

            return $record !== null
                && $record['title'] === $hostileTitle
                && $record['domain'] === $site->domain
                && $record['search'] === mb_strtolower($hostileTitle . ' ' . $site->domain);
        });
        $response->assertViewHas('templates', fn ($templates) => collect($templates)->contains('key', 'solar-header'));
        $response->assertViewHas('grantAssetCatalog', function ($catalog) use ($assets) {
            foreach ($assets as $asset) {
                $match = collect($catalog[$asset['asset_kind']] ?? [])
                    ->first(fn (array $entry): bool => (string) $entry['key'] === (string) $asset['asset_key']);
                if ($match === null) {
                    return false;
                }
            }

            return true;
        });
        $response->assertViewHas('siteGrantsByAsset', fn ($map) => in_array($site->id, $map['header:grant-test-header'] ?? [], true));
        $response->assertSee('انتخاب همه سایت‌ها');
        $response->assertSee('grantSiteSearch');
        $response->assertSee('data-testid="grant-select-all-sites"', false);
        $response->assertSee('data-testid="grant-clear-sites"', false);
        $response->assertSee('data-testid="grant-site-counter"', false);
        $response->assertSee('x-effect="$el.indeterminate = grantSomeFilteredSelected"', false);
        $response->assertSee('grantAllFilteredSelected', false);
        $response->assertSee('grantFilteredSites', false);
        $response->assertSee('قالب‌های کتابخانه');
        $response->assertSee('role="dialog"', false);
        $response->assertSee('aria-modal="true"', false);
        $response->assertDontSee($hostileTitle, false);

        foreach (array_column($assets, 'asset_kind') as $kind) {
            $response->assertSee('data-grant-kind="' . $kind . '"', false);
        }
        foreach (['button_pack', 'icon_pack', 'header', 'footer', 'section', 'motion', 'template'] as $kind) {
            $response->assertSee("openBulkGrantModal('{$kind}',", false);
        }
    }

    public function test_single_asset_grant_is_idempotent_reactivates_and_busts_only_selected_site_caches(): void
    {
        $asset = collect($this->createManagedAssets())->firstWhere('asset_kind', AssetRef::KIND_BUTTON_PACK);
        $siteA = $this->createSite('single-a');
        $siteB = $this->createSite('single-b');
        SiteAssetGrant::query()->create([
            'site_id' => $siteA->id,
            'asset_kind' => $asset['asset_kind'],
            'asset_key' => $asset['asset_key'],
            'status' => SiteAssetGrant::STATUS_REVOKED,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
            'revoked_at' => now()->subDay(),
        ]);
        $this->seedEntitlementCache($siteA);
        $this->seedEntitlementCache($siteB);

        $payload = [
            'asset_kind' => $asset['asset_kind'],
            'asset_key' => $asset['asset_key'],
            'site_ids' => [$siteA->id, $siteA->id],
            'version' => '2.0.0',
            'reference' => 'Bulk grant regression',
        ];
        $this->actingAs($this->admin)->post(route('admin.canvas-assets.grants.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $grant = SiteAssetGrant::query()
            ->where('site_id', $siteA->id)
            ->where('asset_kind', $asset['asset_kind'])
            ->where('asset_key', $asset['asset_key'])
            ->firstOrFail();
        $this->assertSame(SiteAssetGrant::STATUS_ACTIVE, $grant->status);
        $this->assertSame('2.0.0', $grant->granted_version);
        $this->assertSame('Bulk grant regression', $grant->reference);
        $this->assertSame($this->admin->id, $grant->granted_by);
        $this->assertNull($grant->revoked_at);
        $this->assertEntitlementCachePresent($siteA, false);
        $this->assertEntitlementCachePresent($siteB, true);
        $this->assertTrue(app(SiteAssetEntitlementService::class)->forSite($siteA)
            ->hasGrant(AssetRef::make($asset['asset_kind'], $asset['asset_key'])));

        $this->seedEntitlementCache($siteA);
        $this->actingAs($this->admin)->post(route('admin.canvas-assets.grants.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame(1, SiteAssetGrant::query()
            ->where('site_id', $siteA->id)
            ->where('asset_kind', $asset['asset_kind'])
            ->where('asset_key', $asset['asset_key'])
            ->count());
        $this->assertEntitlementCachePresent($siteA, false);
        $this->assertEntitlementCachePresent($siteB, true);
    }

    public function test_true_bulk_grant_assigns_all_seven_managed_kinds_to_multiple_sites_idempotently(): void
    {
        $assets = $this->createManagedAssets();
        $siteA = $this->createSite('matrix-a');
        $siteB = $this->createSite('matrix-b');
        $siteC = $this->createSite('matrix-c');
        foreach ([$siteA, $siteB, $siteC] as $site) {
            $this->seedEntitlementCache($site);
        }

        $payload = [
            'assets' => array_map(fn (array $asset): array => [
                'asset_kind' => $asset['asset_kind'],
                'asset_key' => $asset['asset_key'],
                'version' => $asset['version'],
            ], [...$assets, $assets[0]]),
            'site_ids' => [$siteA->id, $siteB->id, $siteA->id],
            'reference' => 'Matrix grant',
        ];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->actingAs($this->admin)->post(route('admin.canvas-assets.grants.bulk'), $payload)
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        }

        $this->assertSame(14, SiteAssetGrant::query()
            ->whereIn('site_id', [$siteA->id, $siteB->id])
            ->whereIn('asset_kind', array_column($assets, 'asset_kind'))
            ->whereIn('asset_key', array_column($assets, 'asset_key'))
            ->count());
        foreach ([$siteA, $siteB] as $site) {
            foreach ($assets as $asset) {
                $this->assertDatabaseHas('site_asset_grants', [
                    'site_id' => $site->id,
                    'asset_kind' => $asset['asset_kind'],
                    'asset_key' => $asset['asset_key'],
                    'granted_version' => $asset['version'] ?: null,
                    'status' => SiteAssetGrant::STATUS_ACTIVE,
                ]);
            }
            $entitlements = app(SiteAssetEntitlementService::class)->forSite($site);
            foreach ($assets as $asset) {
                $this->assertTrue($entitlements->hasGrant(AssetRef::make($asset['asset_kind'], $asset['asset_key'])));
            }
            $this->assertEntitlementCachePresent($site, false);
        }
        $this->assertEntitlementCachePresent($siteC, true);
        $this->assertDatabaseMissing('site_asset_grants', ['asset_key' => 'lib:solar-header']);
    }

    public function test_grant_endpoints_reject_unknown_assets_and_bulk_validation_is_atomic(): void
    {
        $assets = $this->createManagedAssets();
        $site = $this->createSite('invalid-asset');
        $this->seedEntitlementCache($site);

        $this->actingAs($this->admin)->post(route('admin.canvas-assets.grants.store'), [
            'asset_kind' => AssetRef::KIND_BUTTON_PACK,
            'asset_key' => 'missing-button-pack',
            'site_ids' => [$site->id],
        ])->assertSessionHasErrors('asset_key');

        $this->actingAs($this->admin)->post(route('admin.canvas-assets.grants.bulk'), [
            'assets' => [
                [
                    'asset_kind' => $assets[0]['asset_kind'],
                    'asset_key' => $assets[0]['asset_key'],
                    'version' => $assets[0]['version'],
                ],
                [
                    'asset_kind' => AssetRef::KIND_FOOTER,
                    'asset_key' => 'missing-footer',
                    'version' => '1.0.0',
                ],
            ],
            'site_ids' => [$site->id],
        ])->assertSessionHasErrors('assets.1.asset_key');

        $this->actingAs($this->admin)->post(route('admin.canvas-assets.grants.bulk'), [
            'assets' => [[
                'asset_kind' => AssetRef::KIND_TEMPLATE,
                'asset_key' => TemplateLibrary::ID_PREFIX . 'solar-header',
                'version' => '',
            ]],
            'site_ids' => [$site->id],
        ])->assertSessionHasErrors('assets.0.asset_key');

        $this->assertSame(0, SiteAssetGrant::query()->where('site_id', $site->id)->count());
        $this->assertEntitlementCachePresent($site, true);
    }
}
