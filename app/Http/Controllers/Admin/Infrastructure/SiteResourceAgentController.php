<?php

namespace App\Http\Controllers\Admin\Infrastructure;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\Infrastructure\SiteResourceAgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteResourceAgentController extends Controller
{
    public function __construct(
        private readonly SiteResourceAgentService $service,
    ) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $sites  = $this->service->listSitesMatrix($search !== '' ? $search : null);

        if ($request->wantsJson() && !$request->header('X-Infra-Tab')) {
            return response()->json(['sites' => $sites]);
        }

        return view('admin.infrastructure.site-resources.index', [
            'sites'  => $sites,
            'search' => $search,
        ]);
    }

    public function updateQuotas(Request $request, Site $site): JsonResponse
    {
        $validated = $request->validate([
            'disk_limit_mb'      => ['required', 'integer', 'min:128', 'max:10485760'],
            'disk_hard_limit_mb' => ['nullable', 'integer', 'gte:disk_limit_mb', 'max:10485760'],
            'cpu_cores_limit'    => ['required', 'numeric', 'min:0.1', 'max:256'],
            'ram_limit_mb'       => ['required', 'integer', 'min:64', 'max:1048576'],
            'db_limit_mb'        => ['nullable', 'integer', 'min:32', 'max:1048576'],
            'bandwidth_limit_gb' => ['required', 'numeric', 'min:1', 'max:100000'],
        ], [], [
            'disk_limit_mb'      => 'سقف فضای دیسک (MB)',
            'disk_hard_limit_mb' => 'سقف سخت دیسک (MB)',
            'cpu_cores_limit'    => 'سهمیه هسته CPU',
            'ram_limit_mb'       => 'محدودیت حافظه RAM (MB)',
            'db_limit_mb'        => 'سقف حجم دیتابیس (MB)',
            'bandwidth_limit_gb' => 'سهمیه پهنای باند (GB)',
        ]);

        $result = $this->service->updateSiteQuotas($site, $validated);
        $updatedRow = collect($this->service->listSitesMatrix())->firstWhere('site_id', $site->id);

        return response()->json([
            'ok'            => true,
            'message'       => $result['agent_message'],
            'agent_synced'  => $result['agent_synced'],
            'agent_channel' => $result['agent_channel'],
            'site'          => $updatedRow,
        ]);
    }

    public function auditFiles(Request $request, Site $site): JsonResponse
    {
        $result = $this->service->auditUnusedFiles($site, (int) $request->user()->id);

        if (empty($result['ok'])) {
            return response()->json([
                'ok'      => false,
                'message' => $result['message'] ?? 'ممیزی فایل‌های سایت ناموفق بود.',
            ], 422);
        }

        return response()->json($result);
    }

    public function cleanupFiles(Request $request, Site $site): JsonResponse
    {
        $data = $request->validate([
            'audit_token'    => ['required', 'string', 'size:48', 'alpha_num'],
            'selected_ids'   => ['required', 'array', 'min:1'],
            'selected_ids.*' => ['required', 'string', 'max:32'],
        ], [], [
            'audit_token'  => 'توکن ممیزی',
            'selected_ids' => 'موارد انتخاب‌شده',
        ]);

        $result = $this->service->cleanupApprovedFiles(
            $site,
            $data['audit_token'],
            $data['selected_ids'],
            (int) $request->user()->id
        );

        $updatedRow = collect($this->service->listSitesMatrix())->firstWhere('site_id', $site->id);
        $result['site'] = $updatedRow;

        return response()->json($result, (int) ($result['status'] ?? 200));
    }
}
