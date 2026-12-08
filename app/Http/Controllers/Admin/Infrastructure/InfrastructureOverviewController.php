<?php
namespace App\Http\Controllers\Admin\Infrastructure;

use App\Http\Controllers\Controller;
use App\Models\Infrastructure\InfraServer;
use App\Models\Infrastructure\InfraDomain;
use App\Models\Infrastructure\InfraHosting;
use App\Models\Infrastructure\InfraStorageProvider;
use App\Models\Infrastructure\InfraDatabaseServer;
use App\Services\Infrastructure\InfrastructureSyncService;
use App\Services\Infrastructure\SiteResourceAgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InfrastructureOverviewController extends Controller
{
    public function __construct(
        private readonly InfrastructureSyncService $syncService,
    ) {}

    public function index()
    {
        $servers        = InfraServer::where('is_active', true)->count();
        $onlineServers  = InfraServer::where('status', 'online')->count();
        $offlineServers = InfraServer::where('status', 'offline')->count();
        $domains        = InfraDomain::count();
        $expiringDomains = InfraDomain::whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', now()->addDays(30))
            ->whereDate('expires_at', '>=', now())
            ->count();
        $expiredDomains = InfraDomain::whereNotNull('expires_at')
            ->whereDate('expires_at', '<', now())
            ->count();
        $sslExpiring = InfraDomain::where('ssl_enabled', true)
            ->whereNotNull('ssl_expires_at')
            ->whereDate('ssl_expires_at', '<=', now()->addDays(14))
            ->whereDate('ssl_expires_at', '>=', now())
            ->count();
        $storageProviders = InfraStorageProvider::where('is_active', true)->count();
        $dbServers        = InfraDatabaseServer::where('is_active', true)->count();

        $recentServers = InfraServer::latest()->take(5)->get();
        $criticalDomains = InfraDomain::whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', now()->addDays(30))
            ->orderBy('expires_at')
            ->take(5)
            ->get();

        $liveSnapshot = $this->syncService->liveSnapshot(false);

        return view('admin.infrastructure.overview', compact(
            'servers', 'onlineServers', 'offlineServers',
            'domains', 'expiringDomains', 'expiredDomains',
            'sslExpiring', 'storageProviders', 'dbServers',
            'recentServers', 'criticalDomains', 'liveSnapshot'
        ));
    }

    public function liveSnapshot(Request $request): JsonResponse
    {
        return response()->json(
            $this->syncService->liveSnapshot($request->boolean('fresh'))
        );
    }

    public function serverDiskAudit(Request $request, SiteResourceAgentService $service): JsonResponse
    {
        $res = $service->auditServerDisk((int) $request->user()->id);

        if (!empty($res['ok']) && !empty($res['audit_token_jti']) && is_array($res['audit_grant'] ?? null) && $request->hasSession()) {
            $jti = (string) $res['audit_token_jti'];
            $grants = (array) $request->session()->get('infra.server_disk_audit_grants', []);
            $now = time();
            $grants = array_filter(
                $grants,
                fn ($entry) => is_array($entry) && (int) ($entry['expires_at'] ?? 0) > $now
            );
            $grants[$jti] = $res['audit_grant'];
            if (count($grants) > 5) {
                $grants = array_slice($grants, -5, 5, true);
            }
            $request->session()->put('infra.server_disk_audit_grants', $grants);
        }

        unset($res['audit_grant'], $res['audit_token_jti'], $res['cache_stored']);

        return response()->json($res, !empty($res['ok']) ? 200 : 422);
    }

    public function serverDiskCleanup(Request $request, SiteResourceAgentService $service): JsonResponse
    {
        $data = $request->validate([
            'audit_token'          => ['required', 'string', 'min:32', 'max:2048', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'selected_categories'  => ['nullable', 'array'],
            'selected_categories.*'=> ['string', 'in:' . implode(',', SiteResourceAgentService::SERVER_DISK_ALLOWED_CATEGORIES)],
            'selected_paths'       => ['nullable', 'array'],
            'selected_paths.*'     => ['string', 'max:500'],
        ], [], [
            'audit_token'         => 'توکن ممیزی',
            'selected_categories' => 'دسته‌های انتخاب‌شده',
            'selected_paths'      => 'مسیرهای انتخاب‌شده',
        ]);

        $tokenKey = $service->extractServerDiskAuditTokenKey($data['audit_token']);
        $sessionGrant = null;
        $sessionConsumed = false;

        if ($tokenKey !== null && $request->hasSession()) {
            $grants = (array) $request->session()->get('infra.server_disk_audit_grants', []);
            if (is_array($grants[$tokenKey] ?? null)) {
                $sessionGrant = $grants[$tokenKey];
            }
            $consumed = (array) $request->session()->get('infra.server_disk_audit_consumed', []);
            $sessionConsumed = isset($consumed[$tokenKey]);
        }

        $res = $service->cleanupServerDisk(
            auditToken: $data['audit_token'],
            selectedCategories: $data['selected_categories'] ?? [],
            selectedPaths: $data['selected_paths'] ?? [],
            userId: (int) $request->user()->id,
            actorName: $request->user()->mobile ?: ($request->user()->email ?: 'admin#' . $request->user()->id),
            sessionGrant: $sessionGrant,
            sessionConsumed: $sessionConsumed,
        );

        $errorCode = (string) ($res['error_code'] ?? '');
        $wasDispatched = !in_array($errorCode, [
            'NO_VALID_SELECTION',
            'AGENT_NOT_FOUND',
            'AUDIT_TOKEN_MISSING',
            'AUDIT_TOKEN_MALFORMED',
            'AUDIT_TOKEN_INVALID_SIGNATURE',
            'AUDIT_TOKEN_USER_MISMATCH',
            'AUDIT_TOKEN_EXPIRED',
            'AUDIT_TOKEN_CONSUMED',
            'AUDIT_TOKEN_NOT_FOUND',
        ], true);

        if ($wasDispatched && $tokenKey !== null && $request->hasSession()) {
            $grants = (array) $request->session()->get('infra.server_disk_audit_grants', []);
            unset($grants[$tokenKey]);
            $request->session()->put('infra.server_disk_audit_grants', $grants);

            $consumed = (array) $request->session()->get('infra.server_disk_audit_consumed', []);
            $now = time();
            $consumed = array_filter($consumed, fn ($exp) => is_int($exp) && $exp > $now);
            $consumed[$tokenKey] = $now + SiteResourceAgentService::SERVER_DISK_AUDIT_TOKEN_TTL_SECONDS;
            if (count($consumed) > 10) {
                $consumed = array_slice($consumed, -10, 10, true);
            }
            $request->session()->put('infra.server_disk_audit_consumed', $consumed);
        }

        return response()->json($res, (int) ($res['status'] ?? 200));
    }
}
