<?php

namespace SaaSPlatform\Modules\MotionGraphics\Support\Read;

use SaaSPlatform\Modules\MotionGraphics\Contracts\Read\Model\RuntimeProjectionReadModel;
use SaaSPlatform\Modules\MotionGraphics\Contracts\Read\MotionAssetReadContract;
use SaaSPlatform\Modules\MotionGraphics\Contracts\Read\MotionRuntimeProjectionReadContract;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\Modules\MotionGraphics\Support\MotionSvgComposer;

/**
 * Database-backed MotionRuntimeProjectionReadContract. Builds the
 * published-only, customer-safe projection by composing
 * MotionAssetReadContract with the module's own tenant isolation rule
 * (the same ownership check MotionLibraryService::runtimeManifest()
 * enforces) — it never queries version snapshot/schema/AI columns.
 */
final class PublishedRuntimeProjectionProvider implements MotionRuntimeProjectionReadContract
{
    public function __construct(
        private readonly MotionAssetReadContract $assets,
    ) {}

    public function projectAsset(string $assetId, ?string $siteIdentifier = null): ?RuntimeProjectionReadModel
    {
        $cleanId = str_starts_with($assetId, 'motion:') ? substr($assetId, 7) : $assetId;
        $motion = MotionGraphic::query()
            ->where(function ($q) use ($assetId, $cleanId) {
                $q->where('uuid', $assetId)
                  ->orWhere('uuid', $cleanId)
                  ->orWhere('slug', $assetId)
                  ->orWhere('slug', $cleanId);
            })
            ->first();
        if ($motion === null || $motion->published_version === null) {
            return null;
        }

        if ($motion->ownership_type === MotionGraphic::OWNERSHIP_CUSTOMER_SPECIFIC
            && $motion->owner_site_identifier !== $siteIdentifier) {
            // Never leak a customer-specific asset to another (or no) site.
            return null;
        }

        $asset = $this->assets->findByCanonicalId($motion->uuid, $motion->published_version);
        if ($asset === null) {
            return null;
        }

        $publishedRecord = $motion->versions()->where('version', $motion->published_version)->where('status', 'published')->first();
        if ($publishedRecord === null) {
            $publishedRecord = $motion->versions()->where('version', $motion->published_version)->first()
                ?? $motion->versions()->latest('version')->first();
        }
        if ($publishedRecord === null) {
            return null;
        }

        // ADR-087/ADR-091: a granted motion must not disappear just because
        // its version was never compiled into a static asset. The runtime
        // reference is deterministic (the same public file route the library
        // assets use), and MotionLibraryAssetController serves the compiled
        // asset or a deterministic vector fallback for exactly this URL.
        $optimizedReference = $this->firstAssetUrl($publishedRecord->compiled_assets ?? [])
            ?? $this->runtimeReference($motion);

        return new RuntimeProjectionReadModel(
            assetReference: $asset,
            publishedVersion: $motion->published_version,
            optimizedReference: $optimizedReference,
            themeTokens: $this->safeThemeTokens($motion->runtime_configuration ?? []),
            placementRules: $this->safePlacementRules($motion->dimensions ?? [], $motion->accessibility ?? []),
            // ADR-079: re-normalized on the way out, so only the public
            // runtime-parameter contract can ever cross this boundary.
            parameters: MotionSvgComposer::normalizeDefinitions((array) (($motion->runtime_configuration ?? [])['parameters'] ?? [])),
        );
    }

    /**
     * The canonical runtime URL of a motion that has no compiled static asset
     * yet: /{prefix}/{slug}/vN/animation.svg. It matches the reference
     * MotionLibraryAssetController already serves, so a granted motion works
     * immediately after assignment without a manual compile step.
     */
    private function runtimeReference(MotionGraphic $motion): string
    {
        $prefix = trim((string) config('motion-graphics.asset_path_prefix', 'motion'), '/');

        return '/' . $prefix . '/' . $motion->slug . '/v' . (int) $motion->published_version . '/animation.svg';
    }

    /**
     * @param array<int, array<string, mixed>> $compiledAssets
     */
    private function firstAssetUrl(array $compiledAssets): ?string
    {
        $first = $compiledAssets[0] ?? null;

        return is_array($first) && isset($first['url']) && is_string($first['url']) ? $first['url'] : null;
    }

    /**
     * @param array<string, mixed> $runtimeConfiguration
     * @return array<string, mixed>
     */
    private function safeThemeTokens(array $runtimeConfiguration): array
    {
        $tokens = $runtimeConfiguration['theme_tokens'] ?? [];

        return is_array($tokens) ? $tokens : [];
    }

    /**
     * @param array<string, mixed> $dimensions
     * @param array<string, mixed> $accessibility
     * @return array<string, mixed>
     */
    private function safePlacementRules(array $dimensions, array $accessibility): array
    {
        return [
            'dimensions' => $dimensions,
            'reduced_motion_label' => $accessibility['label'] ?? null,
        ];
    }
}
