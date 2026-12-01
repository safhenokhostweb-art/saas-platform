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
     * Customer-side grant revocation is strictly forbidden: site_asset_grants
     * are managed exclusively by the SaaS platform admin panel.
     */
    public function revokeGrant(Request $request, string $assetId): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'لغو دسترسی موشن گرافیک از سمت سایت مشتری مجاز نیست و منحصراً در اختیار مدیریت پلتفرم است.',
        ], 403);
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
