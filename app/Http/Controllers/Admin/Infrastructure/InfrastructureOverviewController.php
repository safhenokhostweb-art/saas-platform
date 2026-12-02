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

        return response()->json($res, !empty($res['ok']) ? 200 : 422);
    }

    public function serverDiskCleanup(Request $request, SiteResourceAgentService $service): JsonResponse
    {
        $data = $request->validate([
            'audit_token'          => ['required', 'string', 'size:48', 'alpha_num'],
            'selected_categories'  => ['nullable', 'array'],
            'selected_categories.*'=> ['string', 'in:' . implode(',', SiteResourceAgentService::SERVER_DISK_ALLOWED_CATEGORIES)],
            'selected_paths'       => ['nullable', 'array'],
            'selected_paths.*'     => ['string', 'max:500'],
        ], [], [
            'audit_token'         => 'توکن ممیزی',
            'selected_categories' => 'دسته‌های انتخاب‌شده',
            'selected_paths'      => 'مسیرهای انتخاب‌شده',
        ]);

        $res = $service->cleanupServerDisk(
            auditToken: $data['audit_token'],
            selectedCategories: $data['selected_categories'] ?? [],
            selectedPaths: $data['selected_paths'] ?? [],
            userId: (int) $request->user()->id,
            actorName: $request->user()->mobile ?: ($request->user()->email ?: 'admin#' . $request->user()->id),
        );

        return response()->json($res, (int) ($res['status'] ?? 200));
    }
}
