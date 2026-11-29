<?php

namespace App\Modules\MotionGraphics\Support;

use App\Modules\MotionGraphics\DTO\CustomerRuntimeAssetEntry;
use App\Modules\MotionGraphics\DTO\RuntimeProjectionDTO;

/**
 * ADR-081: the one place a published runtime projection becomes a
 * customer-safe manifest entry. Both the package items and the bespoke
 * assignments of /api/motion-runtime/manifest, and the separate
 * /bespoke-manifest endpoint, go through it, so every entry carries the same
 * fields (name, category, parameters).
 *
 * A private (exclusive) reference is signed for the requesting site here.
 * Public library references pass through byte for byte, so the manifest and
 * checksum of a site with only public motions do not change.
 */
final class CustomerRuntimeAssetEntryFactory
{
    public function __construct(
        private readonly MotionPrivateAssetUrl $urls = new MotionPrivateAssetUrl(),
    ) {}

    /**
     * Returns null when a private reference cannot be signed for this site.
     * Such an entry is withheld rather than shipped with an unusable URL.
     */
    public function fromProjection(RuntimeProjectionDTO $projection, int $siteId): ?CustomerRuntimeAssetEntry
    {
        $reference = $projection->optimizedReference;
        $compatibility = $projection->assetReference->compatibility;
        if (! MotionPrivateAssetUrl::isPrivateReference($reference) && ($compatibility['access_type'] ?? null) !== 'free') {
            $prefix = trim((string) config('motion-graphics.asset_path_prefix', 'motion'), '/');
            $pattern = sprintf('#^/%s/([a-z0-9-]+)/(v[1-9][0-9]{0,3})/animation\.svg$#', preg_quote($prefix, '#'));
            if (preg_match($pattern, (string) $reference, $matches) === 1) {
                $reference = MotionPrivateAssetUrl::baseReference($matches[1], $matches[2]);
            }
        }
        if (MotionPrivateAssetUrl::isPrivateReference($reference)) {
            $reference = $this->urls->sign($reference, $siteId);
            if ($reference === null) {
                return null;
            }
        }

        return new CustomerRuntimeAssetEntry(
            assetId: $projection->assetReference->assetId,
            publishedVersion: $projection->publishedVersion,
            optimizedReference: $reference,
            checksum: (string) ($compatibility['checksum'] ?? ''),
            assetType: $projection->assetReference->type,
            themeTokens: $projection->themeTokens,
            placementRules: $projection->placementRules,
            responsiveRules: [],
            name: $compatibility['name'] ?? null,
            category: $compatibility['category'] ?? null,
            parameters: $projection->parameters,
            versionLabel: is_string($compatibility['version_label'] ?? null) ? $compatibility['version_label'] : null,
            buildId: is_string($compatibility['build_id'] ?? null) ? $compatibility['build_id'] : null,
            categoryLabel: is_string($compatibility['category_label'] ?? null) ? $compatibility['category_label'] : null,
        );
    }
}
