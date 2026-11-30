<?php

namespace App\Modules\MotionGraphics\Support;

use App\Models\Site;
use App\Modules\MotionGraphics\DTO\LicenseCompatibilityDecision;
use App\Modules\MotionGraphics\Models\MotionBespokeAssignment;
use App\Modules\MotionGraphics\Models\MotionSiteAssetGrant;
use SaaSPlatform\CoreUtils\Contracts\Services\ModuleLicenseServiceInterface;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;

/**
 * ADR-078: per-asset commercial tier check. Replaces the
 * `LicenseCompatibilityDecision::notImplemented()` placeholder that
 * SiteAssetPackageActivationService carried since Phase 3.
 *
 * Two tiers, one existing licensing system:
 *
 * - `free`: needs nothing beyond what the site already needs to receive a
 *   manifest at all, i.e. a valid `motion-graphics` module license. That
 *   gate stays where it has always been (RealMotionLicenseGateway, checked
 *   once per manifest), so this class does not repeat it.
 * - `premium`: additionally needs the `motion-graphics-premium` module,
 *   checked through the same ModuleLicenseServiceInterface every other
 *   module uses (license-only module, granted by an admin or bought).
 *
 * ADR-086 adds visibility, checked before the tier:
 *
 * - `private`: delivered only to a site holding an ACTIVE
 *   MotionSiteAssetGrant for exactly this asset (purchase, licence or admin
 *   assignment made in the central panel), or an active bespoke assignment
 *   whose recorded purchase is the entitlement (ADR-081). The grant or
 *   assignment is the entitlement, so the tier is not consulted, and the
 *   `motion-graphics-premium` module never unlocks a private motion on its own.
 * - `public` (or a read model that predates the key): the tier rules above,
 *   unchanged.
 *
 * A missing or unknown tier is premium; an unknown visibility is private.
 * Under ADR-087 / ADR-091, only an explicit free access type may reach the
 * tier check. Paid, missing and unknown access types require a site grant.
 * Every failure denies; nothing here throws, so callers decide whether a
 * denial skips an item or fails a whole operation.
 */
final class MotionAssetLicensePolicy
{
    public const PREMIUM_MODULE_SLUG = 'motion-graphics-premium';

    /** Denial code for a private motion the site holds no grant for. */
    public const GRANT_REQUIRED = 'asset_grant_required';

    public function __construct(
        private readonly ModuleLicenseServiceInterface $licenses,
    ) {}

    /**
     * @param array<string, mixed> $compatibility the asset's read-model compatibility map
     * @param string|null $assetId the asset's canonical id; required to admit a private asset
     */
    /**
     * @param bool $packageBound true only for an item of the site's active
     *   package: that package activation is itself the admin's explicit
     *   assignment, so it replaces the per-site grant. Every other motion
     *   (catalog, free public, premium) is delivered only through
     *   site_asset_grants / motion_site_asset_grants, never as a default.
     */
    public function decide(Site $site, array $compatibility, ?string $assetId = null, bool $packageBound = false): LicenseCompatibilityDecision
    {
        if ($assetId !== null && MotionSiteAssetGrant::isGranted((int) $site->id, $assetId)) {
            return LicenseCompatibilityDecision::allow('license_asset_granted', 'The site holds a grant for this motion asset.');
        }

        if ($assetId !== null && $this->hasBespokeAssignment((int) $site->id, $assetId)) {
            return LicenseCompatibilityDecision::allow('license_bespoke_assigned', 'The site holds an active bespoke assignment for this motion asset.');
        }

        if (self::visibilityOf($compatibility) === MotionGraphic::VISIBILITY_PRIVATE) {
            return LicenseCompatibilityDecision::deny(self::GRANT_REQUIRED, 'This private motion asset has not been granted to this site.');
        }

        // ADR-087/ADR-091: no default motion list. Without a grant (or a
        // package item, whose activation is the assignment) nothing reaches
        // the site, not even a free public motion.
        if (! $packageBound) {
            return LicenseCompatibilityDecision::deny(self::GRANT_REQUIRED, 'This motion asset requires an explicit site grant.');
        }

        $accessType = $compatibility['access_type'] ?? null;
        if ($accessType === null && $assetId !== null) {
            $accessType = MotionGraphic::query()->where('uuid', $assetId)->orWhere('slug', $assetId)->value('access_type');
        }

        if ($accessType !== 'free') {
            return LicenseCompatibilityDecision::deny(self::GRANT_REQUIRED, 'This motion asset requires an explicit site grant.');
        }

        if (self::tierOf($compatibility) === MotionGraphic::LICENSE_TIER_FREE) {
            return LicenseCompatibilityDecision::allow('license_free_tier', 'Free-tier asset.');
        }

        $result = $this->licenses->checkEntitlement($site, self::PREMIUM_MODULE_SLUG);

        return ($result['allowed'] ?? false) === true
            ? LicenseCompatibilityDecision::allow('license_premium_entitled', 'The site holds a premium motion license.')
            : LicenseCompatibilityDecision::deny('premium_license_required', 'This motion asset requires a premium motion license for this site.');
    }

    private function hasBespokeAssignment(int $siteId, string $assetId): bool
    {
        $motion = MotionGraphic::query()
            ->where('uuid', $assetId)
            ->orWhere('slug', $assetId)
            ->first();
        $canonicalId = $motion?->uuid ?? $assetId;

        return MotionBespokeAssignment::query()
            ->where('site_id', $siteId)
            ->where('status', MotionBespokeAssignment::STATUS_ACTIVE)
            ->where('asset_id', $canonicalId)
            ->exists();
    }

    /**
     * @param array<string, mixed> $compatibility
     */
    public static function tierOf(array $compatibility): string
    {
        return ($compatibility['license_tier'] ?? null) === MotionGraphic::LICENSE_TIER_FREE
            ? MotionGraphic::LICENSE_TIER_FREE
            : MotionGraphic::LICENSE_TIER_PREMIUM;
    }

    /**
     * ADR-086. A read model without the key predates visibility and is
     * public, exactly as every asset behaved before; an explicit unknown
     * value is private.
     *
     * @param array<string, mixed> $compatibility
     */
    public static function visibilityOf(array $compatibility): string
    {
        return array_key_exists('visibility', $compatibility)
            ? MotionGraphic::normalizeVisibility($compatibility['visibility'])
            : MotionGraphic::VISIBILITY_PUBLIC;
    }

    /**
     * ADR-086: false only when the read model says an admin switched the
     * motion off. A read model without the key is enabled.
     *
     * @param array<string, mixed> $compatibility
     */
    public static function isRuntimeEnabled(array $compatibility): bool
    {
        return ($compatibility['runtime_enabled'] ?? true) !== false;
    }
}
