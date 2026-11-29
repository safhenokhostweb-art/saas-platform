<?php

namespace Tests\Feature\Modules\MotionGraphics\CustomerRuntime;

use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Modules\MotionGraphics\Models\SiteAssetPackage;
use App\Modules\MotionGraphics\Models\SiteAssetPackageItem;
use App\Modules\MotionGraphics\Services\MotionLibraryCatalogService;
use App\Modules\MotionGraphics\Models\TemplateAssetPackage;
use App\Modules\MotionGraphics\Support\MotionAssetLicensePolicy;
use App\Services\LicenseServerService;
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
        $this->assertEqualsCanonicalizing([
            ['asset_id' => $business->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
            ['asset_id' => $hero->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
        ], $this->lockedAssets($withoutGrant));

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
        $this->assertSame([
            ['asset_id' => $business->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
        ], $this->lockedAssets($withGrant));

        $grant->update([
            'status' => SiteAssetGrant::STATUS_REVOKED,
            'revoked_at' => now(),
        ]);
        $afterRevoke = $this->manifest($site);
        $afterRevoke->assertOk()->assertJsonPath('available', true);
        $this->assertSame([], $this->assetIds($afterRevoke));
        $this->assertEqualsCanonicalizing([
            ['asset_id' => $business->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
            ['asset_id' => $hero->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
        ], $this->lockedAssets($afterRevoke));
    }

    public function test_only_explicitly_free_motions_are_public_and_uuid_grants_unlock_paid_motions(): void
    {
        $this->seed(MotionGraphicsDefaultSeeder::class);
        $hero = MotionGraphic::query()->where('slug', 'hero-motion')->firstOrFail();
        $business = MotionGraphic::query()->where('slug', 'business-growth-motion')->firstOrFail();
        $hero->update(['access_type' => 'free']);

        $site = $this->enabledSite();
        $this->activePackageFor($site, [$hero->uuid, $business->uuid]);

        $publicOnly = $this->manifest($site);
        $publicOnly->assertOk();
        $this->assertSame([$hero->uuid], $this->assetIds($publicOnly));
        $this->assertSame([
            ['asset_id' => $business->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
        ], $publicOnly->json('locked_assets'));

        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => $business->uuid,
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);
        $withGrant = $this->manifest($site);
        $withGrant->assertOk();
        $expectedIds = [$hero->uuid, $business->uuid];
        sort($expectedIds);
        $this->assertSame($expectedIds, $this->assetIds($withGrant));
        $this->assertSame([], $withGrant->json('locked_assets'));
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
        $this->assertSame([
            ['asset_id' => $hero->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
        ], $this->lockedAssets($response));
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
        $this->assertSame([
            ['asset_id' => $hero->uuid, 'reason' => MotionAssetLicensePolicy::GRANT_REQUIRED],
        ], $this->lockedAssets($response));
    }
}
