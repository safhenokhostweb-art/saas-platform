<?php

namespace Tests\Unit\Modules\MotionGraphics\Support;

use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Modules\MotionGraphics\Support\MotionAssetLicensePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Support\CreatesMotionTestSite;
use SaaSPlatform\CoreUtils\Contracts\Services\ModuleLicenseServiceInterface;
use Tests\TestCase;

final class MotionAssetLicensePolicyTest extends TestCase
{
    use RefreshDatabase;
    use CreatesMotionTestSite;

    private function policy(?bool $premiumAllowed): MotionAssetLicensePolicy
    {
        $licenses = Mockery::mock(ModuleLicenseServiceInterface::class);
        if ($premiumAllowed === null) {
            $licenses->shouldNotReceive('checkEntitlement');
        } else {
            $licenses->shouldReceive('checkEntitlement')
                ->with(Mockery::type(Site::class), MotionAssetLicensePolicy::PREMIUM_MODULE_SLUG)
                ->andReturn(['allowed' => $premiumAllowed, 'reason' => null]);
        }

        return new MotionAssetLicensePolicy($licenses);
    }

    public function test_a_package_bound_free_asset_is_allowed_without_consulting_the_license_service(): void
    {
        $decision = $this->policy(null)->decide(new Site(), ['license_tier' => 'free', 'access_type' => 'free'], null, true);

        $this->assertTrue($decision->allowed);
        $this->assertSame('license_free_tier', $decision->code);
    }

    public function test_a_free_public_asset_still_requires_a_grant_when_it_is_not_package_bound(): void
    {
        $decision = $this->policy(null)->decide(new Site(), ['license_tier' => 'free', 'access_type' => 'free', 'visibility' => 'public']);

        $this->assertFalse($decision->allowed);
        $this->assertSame(MotionAssetLicensePolicy::GRANT_REQUIRED, $decision->code);
    }

    public function test_a_premium_package_item_still_needs_an_explicit_grant_even_with_the_premium_module(): void
    {
        $this->assertFalse($this->policy(true)->decide(new Site(), ['license_tier' => 'premium', 'access_type' => 'paid'], null, true)->allowed);
        $this->assertFalse($this->policy(false)->decide(new Site(), ['license_tier' => 'premium', 'access_type' => 'paid'], null, true)->allowed);
    }

    public function test_a_missing_or_unknown_tier_is_treated_as_premium(): void
    {
        $this->assertFalse($this->policy(false)->decide(new Site(), ['access_type' => 'free'])->allowed);
        $this->assertFalse($this->policy(false)->decide(new Site(), ['license_tier' => 'gratis', 'access_type' => 'free'])->allowed);
        $this->assertSame('premium', MotionAssetLicensePolicy::tierOf(['license_tier' => null]));
    }

    public function test_paid_missing_and_unknown_access_types_require_an_explicit_grant(): void
    {
        $site = $this->createSite('Grant required');
        foreach ([['access_type' => 'paid'], ['license_tier' => 'free'], ['access_type' => 'unknown', 'license_tier' => 'free']] as $compatibility) {
            $decision = $this->policy(null)->decide($site, $compatibility);
            $this->assertFalse($decision->allowed);
            $this->assertSame(MotionAssetLicensePolicy::GRANT_REQUIRED, $decision->code);
        }

        SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => 'unknown-motion',
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
            'granted_at' => now(),
        ]);
        $decision = $this->policy(null)->decide($site, ['access_type' => 'unknown'], 'unknown-motion');
        $this->assertTrue($decision->allowed);
        $this->assertSame('license_asset_granted', $decision->code);
    }

    public function test_a_private_asset_needs_an_active_grant_and_never_the_premium_licence(): void
    {
        $site = $this->createSite('A');
        $other = $this->createSite('B');
        $private = ['license_tier' => 'premium', 'visibility' => 'private'];

        // The premium licence is never consulted for a private asset.
        $denied = $this->policy(null)->decide($site, $private, 'asset-1');
        $this->assertFalse($denied->allowed);
        $this->assertSame(MotionAssetLicensePolicy::GRANT_REQUIRED, $denied->code);

        $grant = SiteAssetGrant::query()->create([
            'site_id' => $site->id,
            'asset_kind' => 'motion',
            'asset_key' => 'asset-1',
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
            'granted_at' => now(),
        ]);
        $allowed = $this->policy(null)->decide($site, $private, 'asset-1');
        $this->assertTrue($allowed->allowed);
        $this->assertSame('license_asset_granted', $allowed->code);

        // Per site and per asset, never wider.
        $this->assertFalse($this->policy(null)->decide($other, $private, 'asset-1')->allowed);
        $this->assertFalse($this->policy(null)->decide($site, $private, 'asset-2')->allowed);
        $this->assertFalse($this->policy(null)->decide($site, $private)->allowed, 'no asset id, no grant check, deny');

        $grant->update(['status' => SiteAssetGrant::STATUS_REVOKED]);
        $this->assertFalse($this->policy(null)->decide($site, $private, 'asset-1')->allowed);
    }

    public function test_visibility_defaults_public_when_absent_and_private_when_unknown(): void
    {
        $this->assertSame('public', MotionAssetLicensePolicy::visibilityOf([]));
        $this->assertSame('public', MotionAssetLicensePolicy::visibilityOf(['visibility' => 'public']));
        $this->assertSame('private', MotionAssetLicensePolicy::visibilityOf(['visibility' => 'private']));
        $this->assertSame('private', MotionAssetLicensePolicy::visibilityOf(['visibility' => 'Public ']));
        $this->assertSame('private', MotionAssetLicensePolicy::visibilityOf(['visibility' => null]));

        // A package-bound free asset is assigned by activation; a premium
        // one still needs an explicit grant even when the projection is public.
        $this->assertTrue($this->policy(null)->decide(new Site(), ['license_tier' => 'free', 'access_type' => 'free', 'visibility' => 'public'], null, true)->allowed);
        $this->assertFalse($this->policy(false)->decide(new Site(), ['license_tier' => 'premium', 'access_type' => 'paid', 'visibility' => 'public'], null, true)->allowed);
    }

    public function test_runtime_enabled_is_false_only_when_explicitly_switched_off(): void
    {
        $this->assertTrue(MotionAssetLicensePolicy::isRuntimeEnabled([]));
        $this->assertTrue(MotionAssetLicensePolicy::isRuntimeEnabled(['runtime_enabled' => true]));
        $this->assertFalse(MotionAssetLicensePolicy::isRuntimeEnabled(['runtime_enabled' => false]));
    }
}
