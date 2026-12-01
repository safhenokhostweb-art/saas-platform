<?php

namespace Tests\Feature\Modules\MotionGraphics\CustomerRuntime;

use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Modules\MotionGraphics\Models\MotionSiteAssetGrant;
use App\Modules\MotionGraphics\Models\SiteAssetPackage;
use App\Modules\MotionGraphics\Models\SiteAssetPackageItem;
use App\Modules\MotionGraphics\Services\MotionCatalogAdminService;
use App\Modules\MotionGraphics\Services\MotionLibraryCatalogService;
use App\Modules\MotionGraphics\Models\TemplateAssetPackage;
use App\Modules\MotionGraphics\Support\MotionAssetLicensePolicy;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use App\Services\LicenseServerService;
use Illuminate\Support\Facades\Cache;
use Database\Seeders\MotionGraphicsDefaultSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use Tests\Support\CreatesMotionTestSite;
use Tests\Support\InteractsWithMotionRuntimeInstallation;
use Tests\TestCase;

class CanvasMotionGrantRestrictionTest extends TestCase
{
    use RefreshDatabase;
    use CreatesMotionTestSite;
    use InteractsWithMotionRuntimeInstallation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerMotionGraphicsModule();
    }

    private function enabledSite(string $name = 'Customer Site', string $domain = 'customer.test'): Site
    {
        $site = $this->createSite($name);
        $site->update([
            'domain' => $domain,
            'features' => ['motion_graphics_integration' => true],
        ]);

        return $site;
    }

    /** @param list<string> $assetIds */
    private function activePackageFor(Site $site, array $assetIds): void
    {
        $requiredAssets = array_map(fn (string $assetId): array => [
            'asset_id' => $assetId,
            'version' => (int) MotionGraphic::query()->where('uuid', $assetId)->valueOrFail('published_version'),
        ], $assetIds);
        $templatePackage = TemplateAssetPackage::query()->create([
            'template_reference' => 'motion-library:grant-test',
            'required_assets' => $requiredAssets,
            'package_version' => 1,
        ]);
        $sitePackage = SiteAssetPackage::query()->create([
            'site_id' => $site->id,
            'template_reference' => 'motion-library:grant-test',
            'template_asset_package_id' => $templatePackage->id,
            'activation_status' => SiteAssetPackage::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        foreach ($requiredAssets as $required) {
            SiteAssetPackageItem::query()->create([
                'site_asset_package_id' => $sitePackage->id,
                'asset_id' => $required['asset_id'],
                'active_version' => $required['version'],
                'bound_checksum' => 'checksum-'.$required['asset_id'],
                'installed_at' => now(),
            ]);
        }
    }

    private function manifest(Site $site, string $domain = 'customer.test'): \Illuminate\Testing\TestResponse
    {
        $key = $this->app->make(LicenseServerService::class)->issue($site, $domain);

        return $this->withToken($key)->getJson('/api/motion-runtime/manifest?domain='.urlencode($domain));
    }

    /** @return list<string> */
    private function assetIds(\Illuminate\Testing\TestResponse $response): array
    {
        $ids = array_column($response->json('assets') ?? [], 'asset_id');
        sort($ids);

        return $ids;
    }

    /** @return list<array{asset_id: string, reason: string}> */
    private function lockedAssets(\Illuminate\Testing\TestResponse $response): array
    {
        $locked = $response->json('locked_assets') ?? [];
        usort($locked, static fn (array $a, array $b): int => strcmp($a['asset_id'], $b['asset_id']));

        return $locked;
    }

    public function test_seeded_paid_motions_require_a_site_grant_and_revocation_takes_effect(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $business = MotionGraphic::query()->where('slug', 'business-growth-motion')->firstOrFail();
        $this->assertSame('paid', $hero->access_type);
        $this->assertSame('paid', $business->access_type);

        $site = $this->enabledSite();
        $this->activePackageFor($site, [$hero->uuid, $business->uuid]);

        $withoutGrant = $this->manifest($site);
        $withoutGrant->assertOk()->assertJsonPath('available', true);
        $this->assertSame([], $this->assetIds($withoutGrant));
        $this->assertSame([], $this->lockedAssets($withoutGrant), 'an ungranted package item is not even advertised as locked');

        $grant = SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => 'motion:hero-motion',
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $withGrant = $this->manifest($site);
        $withGrant->assertOk()->assertJsonPath('available', true);
        $this->assertSame([$hero->uuid], $this->assetIds($withGrant));
        $this->assertSame([], $this->lockedAssets($withGrant));

        $grant->update([
            'status' => SiteAssetGrant::STATUS_REVOKED,
            'revoked_at' => now(),
        ]);
        $afterRevoke = $this->manifest($site);
        $afterRevoke->assertOk()->assertJsonPath('available', true);
        $this->assertSame([], $this->assetIds($afterRevoke));
        $this->assertSame([], $this->lockedAssets($afterRevoke));
    }

    public function test_slug_and_prefixed_grants_are_canonical_and_the_tenant_revoke_endpoint_drops_the_asset_at_once(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $site = $this->enabledSite();
        $this->activePackageFor($site, [$hero->uuid]);

        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => 'motion:' . $hero->slug,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);
        Cache::put("site_asset_entitlements_{$site->id}", 'stale', 3600);

        $this->assertSame([$hero->uuid], $this->assetIds($this->manifest($site)));

        $key = $this->app->make(LicenseServerService::class)->issue($site, 'customer.test');
        $this->withToken($key)
            ->withHeaders(['X-Tenant-Domain' => 'customer.test'])
            ->deleteJson('/api/motion-runtime/grants/' . $hero->uuid)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('revoked', SiteAssetGrant::query()->where('site_id', $site->id)->where('asset_kind', 'motion')->value('status'));
        $this->assertFalse(Cache::has("site_asset_entitlements_{$site->id}"));

        $after = $this->manifest($site);
        $this->assertSame([], $this->assetIds($after));
        $this->assertSame([], $after->json('locked_assets') ?? []);
    }

    public function test_a_legacy_motion_grant_without_a_canonical_row_never_reaches_the_manifest(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $site = $this->enabledSite();
        $this->activePackageFor($site, [$hero->uuid]);

        MotionSiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_id' => $hero->uuid,
            'status' => MotionSiteAssetGrant::STATUS_ACTIVE,
            'source' => MotionSiteAssetGrant::SOURCE_ADMIN_GRANT,
            'granted_at' => now(),
        ]);

        $manifest = $this->manifest($site)->assertOk()->assertJsonPath('available', true);
        $this->assertSame([], $this->assetIds($manifest));
        $this->assertNotContains($hero->uuid, array_column($manifest->json('locked_assets') ?? [], 'asset_id'));
    }

    public function test_the_admin_catalog_revoke_also_disables_a_slug_keyed_canonical_grant(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $site = $this->enabledSite();

        $legacy = MotionSiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_id' => $hero->uuid,
            'status' => MotionSiteAssetGrant::STATUS_ACTIVE,
            'source' => MotionSiteAssetGrant::SOURCE_ADMIN_GRANT,
            'granted_at' => now(),
        ]);
        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => $hero->slug,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);
        Cache::put("site_asset_entitlements_{$site->id}", 'stale', 3600);

        $this->app->make(MotionCatalogAdminService::class)->revoke($legacy, 'user:1');

        $this->assertSame('revoked', $legacy->fresh()->status);
        $this->assertSame('revoked', SiteAssetGrant::query()
            ->where('site_id', $site->id)
            ->where('asset_kind', 'motion')
            ->where('asset_key', $hero->slug)
            ->value('status'));
        $this->assertFalse(Cache::has("site_asset_entitlements_{$site->id}"));
    }

    public function test_asset_edit_busts_every_holding_site_cache(): void
    {
        $siteA = $this->enabledSite('A', 'a.test');
        $siteB = $this->enabledSite('B', 'b.test');
        foreach ([$siteA, $siteB] as $site) {
            SiteAssetGrant::query()->create([
                'site_id' => $site->id,
                'asset_kind' => 'header',
                'asset_key' => 'shared-header',
                'status' => SiteAssetGrant::STATUS_ACTIVE,
                'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
            ]);
            Cache::put("site_asset_entitlements_{$site->id}", 'stale', 3600);
        }

        SiteAssetEntitlementService::bustAssetCache('header', 'shared-header');

        $this->assertFalse(Cache::has("site_asset_entitlements_{$siteA->id}"));
        $this->assertFalse(Cache::has("site_asset_entitlements_{$siteB->id}"));
    }

    public function test_editing_a_motion_busts_sites_that_hold_its_uuid_or_slug_grant(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $uuidSite = $this->enabledSite('UUID Site', 'uuid.test');
        $slugSite = $this->enabledSite('Slug Site', 'slug.test');

        foreach ([
            [$uuidSite, $hero->uuid],
            [$slugSite, $hero->slug],
        ] as [$site, $key]) {
            SiteAssetGrant::query()->create([
                'site_id' => $site->id,
                'asset_kind' => 'motion',
                'asset_key' => $key,
                'status' => SiteAssetGrant::STATUS_ACTIVE,
                'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
            ]);
            Cache::put("site_asset_entitlements_{$site->id}", 'stale', 3600);
        }

        $hero->update(['name' => 'Edited Motion']);

        $this->assertFalse(Cache::has("site_asset_entitlements_{$uuidSite->id}"));
        $this->assertFalse(Cache::has("site_asset_entitlements_{$slugSite->id}"));
    }

    public function test_a_free_access_type_never_makes_a_motion_default_and_uuid_grants_unlock_it(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $hero->update(['access_type' => 'free']);

        $site = $this->enabledSite();

        // A free/public motion is metadata, not an entitlement: with no
        // active package and no grant the runtime stays closed, so nothing
        // is delivered (and nothing is even listed as available).
        $this->manifest($site)->assertOk()->assertJson([
            'available' => false,
            'reason' => 'no_active_package',
        ]);

        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => $hero->uuid,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $withGrant = $this->manifest($site);
        $withGrant->assertOk()->assertJsonPath('available', true);
        $this->assertSame([$hero->uuid], $this->assetIds($withGrant));
    }

    public function test_paid_motion_files_are_never_public_and_signed_delivery_rechecks_the_grant(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $site = $this->enabledSite();
        $this->activePackageFor($site, [$hero->uuid]);

        $this->get('/motion/hero-motion/v2/animation.svg')->assertNotFound();
        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => $hero->uuid,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $reference = $this->manifest($site)->assertOk()->json('assets.0.optimized_reference');
        $this->assertMatchesRegularExpression(
            '#^/motion/private/hero-motion/v2/\d+/\d+/[a-f0-9]{64}/animation\.svg$#',
            $reference
        );
        $this->get($reference)->assertOk();
        $this->get(MotionLibraryCatalogService::assetPath('hero-motion', 'v2'))->assertNotFound();

        SiteAssetGrant::query()->where('site_id', $site->id)->update(['status' => SiteAssetGrant::STATUS_REVOKED]);
        $this->get($reference)->assertNotFound();
    }

    public function test_explicitly_free_motion_survives_reseeding_and_uses_the_public_file_route(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $hero->update(['access_type' => 'free', 'price' => 0]);
        $this->seed(MotionGraphicsDefaultSeeder::class);

        $hero->refresh();
        $this->assertSame('free', $hero->access_type);
        $this->assertSame(0, $hero->price);
        $this->app->make(MotionLibraryCatalogService::class)->sync();
        $this->assertSame(
            '/motion/hero-motion/v2/animation.svg',
            $hero->versions()->where('version', $hero->published_version)->firstOrFail()->compiled_assets[0]['url']
        );
        $this->get('/motion/hero-motion/v2/animation.svg')->assertOk();
    }

    public function test_restriction_migration_preserves_an_explicitly_free_motion(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $hero->update(['access_type' => 'free', 'price' => 0]);
        $business = MotionGraphic::query()->where('slug', 'business-growth-motion')->firstOrFail();
        $business->update(['access_type' => 'unknown', 'price' => 0]);

        $migration = require base_path('database/migrations/2026_11_29_090000_restrict_seeded_motion_graphics_to_paid.php');
        $migration->up();

        $this->assertSame('free', $hero->fresh()->access_type);
        $this->assertSame(0, $hero->fresh()->price);
        $this->assertSame('paid', $business->fresh()->access_type);
        $this->assertSame(290000, $business->fresh()->price);
    }

    public function test_unknown_access_type_is_never_treated_as_free(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $hero->update(['access_type' => '']);

        $site = $this->enabledSite();
        $this->activePackageFor($site, [$hero->uuid]);

        $response = $this->manifest($site);
        $response->assertOk()->assertJsonPath('available', true);
        $this->assertSame([], $this->assetIds($response));
        $this->assertSame([], $this->lockedAssets($response));
    }

    public function test_a_grant_for_another_site_never_unlocks_a_motion(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $siteA = $this->enabledSite('Site A', 'site-a.test');
        $siteB = $this->enabledSite('Site B', 'site-b.test');
        $this->activePackageFor($siteB, [$hero->uuid]);
        SiteAssetGrant::query()->create([
            'site_id' => $siteA->id,
            'asset_kind' => 'motion',
            'asset_key' => $hero->uuid,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $response = $this->manifest($siteB, 'site-b.test');
        $response->assertOk();
        $this->assertSame([], $this->assetIds($response));
        $this->assertSame([], $this->lockedAssets($response));
    }

    public function test_a_granted_motion_without_a_static_projection_is_delivered_and_renders(): void
    {
        $groupId = \Illuminate\Support\Facades\DB::table('motion_groups')->insertGetId([
            'name' => 'Hero',
            'slug' => 'hero-test',
            'ownership_type' => 'global',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $motion = MotionGraphic::query()->create([
            'uuid' => 'dba55d37-627a-4a6f-981d-659c5127b999',
            'name' => 'موشن وکتوری هیرو ۴ فاز',
            'slug' => 'hero_motion_test',
            'ownership_type' => MotionGraphic::OWNERSHIP_GLOBAL,
            'group_id' => $groupId,
            'category_id' => null,
            'engine' => 'svg',
            'asset_type' => 'svg',
            'created_by_actor_identifier' => 'test',
            'source_definition_json' => [],
            'editable_schema_json' => [],
            'visibility' => MotionGraphic::VISIBILITY_PUBLIC,
            'runtime_enabled' => true,
            'access_type' => 'free',
            'price' => 0,
            'status' => 'published',
            'current_version' => 1,
            'published_version' => 1,
            'runtime_configuration' => ['loop' => true, 'phases' => 4, 'duration' => 10],
        ]);
        // Published version with no compiled asset at all: the exact shape of
        // the reported 4-phase hero, which previously vanished from the canvas.
        $motion->versions()->create([
            'version' => 1,
            'status' => 'published',
            'compiled_assets' => [],
            'source_snapshot' => [],
            'editable_schema_snapshot' => [],
            'source_checksum' => str_repeat('a', 64),
            'change_description' => 'test',
            'created_by_actor_identifier' => 'test',
            'published_at' => now(),
        ]);

        $site = $this->enabledSite();

        $withoutGrant = $this->manifest($site);
        $withoutGrant->assertOk();
        $this->assertSame([], $this->assetIds($withoutGrant), 'a free motion is not granted by default');

        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => 'motion:' . $motion->slug,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $withGrant = $this->manifest($site);
        $withGrant->assertOk();
        $this->assertSame([$motion->uuid], $this->assetIds($withGrant));
        $this->assertSame(
            '/motion/' . $motion->slug . '/v1/animation.svg',
            $withGrant->json('assets.0.optimized_reference')
        );
        $this->assertSame('موشن وکتوری هیرو ۴ فاز', $withGrant->json('assets.0.name'));

        $this->get('/motion/' . $motion->slug . '/v1/animation.svg')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=utf-8')
            ->assertSee('<svg', false);
    }
}