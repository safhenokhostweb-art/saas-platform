<?php

namespace App\Modules\MotionGraphics\Support;

use App\Models\Site;
use App\Modules\MotionGraphics\DTO\LicenseCompatibilityDecision;
use App\Modules\MotionGraphics\Models\MotionBespokeAssignment;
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
 * - `private`/`public`: delivered only to a site holding an ACTIVE
 *   canonical `site_asset_grant` for exactly this asset, or an active
 *   bespoke assignment whose recorded purchase is the entitlement
 *   (ADR-081). Package membership, the legacy MotionSiteAssetGrant row, a
 *   tier, a free access type and the premium module never unlock a motion on
 *   their own.
 *
 * A missing or unknown tier is premium; an unknown visibility is private.
 * Package activation passes `packageBound` plus `requiredItem` for its own
 * required items, and `packageBound` alone for optional free items, then
 * writes their canonical grants in the same transaction. No runtime or
 * delivery path passes either flag.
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
     * @param bool $packageBound true only while an active package is being
     *   activated. Optional package items may be admitted only when they are
     *   free and public; required items are the admin's explicit package
     *   declaration. Every later runtime read is strictly grant-only.
     * @param bool $requiredItem true only for an item listed in the package's
     *   required_assets. It never applies to catalog/default delivery.
     */
    public function decide(Site $site, array $compatibility, ?string $assetId = null, bool $packageBound = false, bool $requiredItem = false): LicenseCompatibilityDecision
    {
        // ADR-091: the ONLY motion entitlement is an active canonical
        // site_asset_grants row (what the canvas admin panel writes). Package
        // membership, the legacy motion_site_asset_grants row, a free access
        // type, a premium module or any catalog default never substitutes
        // for it.
        if ($assetId !== null && self::siteHoldsCanonicalGrant((int) $site->id, $assetId)) {
            return LicenseCompatibilityDecision::allow('license_asset_granted', 'The site holds a canonical motion grant.');
        }

        if ($assetId !== null && $this->hasBespokeAssignment((int) $site->id, $assetId)) {
            return LicenseCompatibilityDecision::allow('license_bespoke_assigned', 'The site holds an active bespoke assignment for this motion asset.');
        }

        // Activation-time only. Required items are the admin's explicit
        // package declaration; optional items are admitted only when free
        // and public, so a premium asset never becomes a package default.
        // The caller writes their canonical grant in the same transaction.
        // No runtime/delivery path passes true.
        if ($packageBound && (
            self::tierOf($compatibility) === MotionGraphic::LICENSE_TIER_FREE
            || ($compatibility['access_type'] ?? null) === MotionGraphic::LICENSE_TIER_FREE
        )) {
            return LicenseCompatibilityDecision::allow('license_free_tier', 'Package activation assigns this free item and writes its grant.');
        }

        if ($packageBound && $requiredItem) {
            return LicenseCompatibilityDecision::allow('license_required_item', 'The admin explicitly listed this item as required by the package.');
        }

        return LicenseCompatibilityDecision::deny(self::GRANT_REQUIRED, 'This motion asset requires an explicit site grant.');
    }

    /**
     * ADR-091: a site may hold the canonical grant under its uuid, its slug
     * or a historical "motion:" prefixed alias. Every consumer (runtime,
     * signed-file delivery) must ask this one question.
     */
    public static function siteHoldsCanonicalGrant(int $siteId, string $assetId): bool
    {
        if (! class_exists(\App\Models\SiteAssetGrant::class)) {
            return false;
        }

        $assetId = str_starts_with($assetId, 'motion:') ? substr($assetId, 7) : $assetId;
        $motion = MotionGraphic::query()
            ->where('uuid', $assetId)
            ->orWhere('slug', $assetId)
            ->first(['uuid', 'slug']);
        $candidates = array_values(array_unique(array_filter([
            $assetId,
            $motion?->uuid,
            $motion?->slug,
            'motion:' . $assetId,
            $motion?->slug ? 'motion:' . $motion->slug : null,
            $motion?->uuid ? 'motion:' . $motion->uuid : null,
        ])));

        return \App\Models\SiteAssetGrant::query()
            ->where('site_id', $siteId)
            ->where('asset_kind', 'motion')
            ->whereIn('asset_key', $candidates)
            ->where('status', \App\Models\SiteAssetGrant::STATUS_ACTIVE)
            ->exists();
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
