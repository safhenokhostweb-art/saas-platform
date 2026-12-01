<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Modules\MotionGraphics\DTO\CustomerRuntimeAssetEntry;
use App\Modules\MotionGraphics\DTO\MotionAdapterContext;
use App\Modules\MotionGraphics\Exceptions\MotionAdapterFailClosedException;
use App\Modules\MotionGraphics\Services\MotionBespokeCustomerRuntimeService;
use App\Modules\MotionGraphics\Services\MotionCustomerRuntimeService;
use App\Modules\MotionGraphics\Models\MotionSiteAssetGrant;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use SaaSPlatform\CoreUtils\Contracts\SiteContextContract;

/**
 * Phase 8 (docs/motion-customer-runtime-phase8/CUSTOMER_RUNTIME_ARCHITECTURE.md):
 * the single customer-facing Motion Graphics endpoint. Auth: `tenant.api`
 * middleware (license_key + domain), the same canonical channel already
 * used by ThemeMarketplaceApiController, ApiLifecycleController, etc. —
 * no new authentication mechanism.
 *
 * Fails closed to a safe, empty `{"available": false}` shape for every
 * gate failure (flag off, no entitlement, no active package) — never a
 * 500, so a disabled/not-yet-enabled site's normal page rendering is
 * never disrupted by this endpoint (task requirement: "preserve existing
 * site behavior when disabled").
 */
class MotionCustomerRuntimeApiController extends Controller
{
    public function __construct(
        private readonly MotionCustomerRuntimeService $runtimeService,
        private readonly MotionBespokeCustomerRuntimeService $bespokeRuntimeService,
        private readonly SiteContextContract $siteContext,
    ) {}

    // GET /api/motion-runtime/manifest
    public function manifest(Request $request): JsonResponse
    {
        /** @var Site $site */
        $site = $this->currentSite();

        $context = new MotionAdapterContext(
            actorId: 'customer-site:'.$site->id,
            siteId: (string) $site->id,
            correlationId: (string) Str::uuid(),
        );

        try {
            $manifest = $this->runtimeService->buildManifestForSite($site, $context);
        } catch (MotionAdapterFailClosedException $e) {
            return response()->json(['available' => false, 'reason' => $e->failureCode]);
        }

        return response()->json(['available' => true, ...$manifest->toArray()]);
    }

    /**
     * DELETE /api/motion-runtime/grants/{assetId}
     *
     * ADR-091: a tenant may revoke a motion grant it owns from its canvas
     * widget. The platform is authoritative: it disables BOTH grant tables
     * and busts the site cache, so the next manifest fetch drops the asset.
     */
    public function revokeGrant(Request $request, string $assetId): JsonResponse
    {
        /** @var Site $site */
        $site = $this->currentSite();

        if (! preg_match('/^[a-z0-9-]+$/', $assetId)) {
            return response()->json(['success' => false, 'message' => 'شناسهٔ موشن نامعتبر است.'], 422);
        }

        $motion = MotionGraphic::query()->where('uuid', $assetId)->orWhere('slug', $assetId)->first(['uuid', 'slug']);
        $keys = array_values(array_unique(array_filter([
            $assetId,
            $motion?->uuid,
            $motion?->slug,
            'motion:' . $assetId,
            $motion?->slug ? 'motion:' . $motion->slug : null,
            $motion?->uuid ? 'motion:' . $motion->uuid : null,
        ])));

        $revoked = SiteAssetGrant::query()
            ->where('site_id', (int) $site->id)
            ->where('asset_kind', 'motion')
            ->whereIn('asset_key', $keys)
            ->active()
            ->update([
                'status' => SiteAssetGrant::STATUS_REVOKED,
                'revoked_at' => now(),
            ]);

        $legacy = MotionSiteAssetGrant::query()
            ->where('site_id', $site->id)
            ->whereIn('asset_id', array_values(array_unique(array_filter([
                $assetId,
                $motion?->uuid,
                $motion?->slug,
                'motion:' . $assetId,
            ]))))
            ->where('status', MotionSiteAssetGrant::STATUS_ACTIVE)
            ->update([
                'status' => MotionSiteAssetGrant::STATUS_REVOKED,
                'revoked_by_actor_identifier' => 'customer-site:' . $site->id,
                'revoked_at' => now(),
            ]);

        SiteAssetEntitlementService::bustSiteCache((int) $site->id);

        return response()->json([
            'success' => true,
            'revoked' => $revoked + $legacy,
            'message' => $revoked + $legacy > 0 ? 'دسترسی موشن لغو شد.' : 'گرنتی برای این موشن وجود نداشت.',
        ]);
    }

    // GET /api/motion-runtime/bespoke-manifest — Phase X, a separate
    // endpoint from manifest() by design (see
    // MotionBespokeCustomerRuntimeService's class docblock).
    public function bespokeManifest(Request $request): JsonResponse
    {
        /** @var Site $site */
        $site = $this->currentSite();

        $context = new MotionAdapterContext(
            actorId: 'customer-site:'.$site->id,
            siteId: (string) $site->id,
            correlationId: (string) Str::uuid(),
        );

        try {
            $assets = $this->bespokeRuntimeService->bespokeAssetsForSite($site, $context);
        } catch (MotionAdapterFailClosedException $e) {
            return response()->json(['available' => false, 'reason' => $e->failureCode]);
        }

        return response()->json([
            'available' => true,
            'assets' => array_map(fn (CustomerRuntimeAssetEntry $entry): array => $entry->toArray(), $assets),
        ]);
    }

    // GET /api/motion-runtime/bespoke-commissions — customer-panel status
    // list (purchased flag, business status, currently assigned version).
    public function bespokeCommissions(Request $request): JsonResponse
    {
        /** @var Site $site */
        $site = $this->currentSite();

        return response()->json([
            'commissions' => $this->bespokeRuntimeService->commissionsStatusForSite($site),
        ]);
    }

    private function currentSite(): Site
    {
        return Site::query()->findOrFail($this->siteContext->requireSiteId());
    }
}
