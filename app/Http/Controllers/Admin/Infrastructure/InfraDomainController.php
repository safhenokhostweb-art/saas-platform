<?php
namespace App\Http\Controllers\Admin\Infrastructure;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Infrastructure\Concerns\HandlesInfraCrud;
use App\Models\Infrastructure\InfraDomain;
use App\Models\Infrastructure\InfraServer;
use App\Models\Site;
use Illuminate\Http\Request;

class InfraDomainController extends Controller
{
    use HandlesInfraCrud;
    public function index(Request $request)
    {
        $query = InfraDomain::with(['site', 'server']);

        if ($search = $request->get('search')) {
            $query->where('domain', 'like', "%{$search}%");
        }

        if ($type = $request->get('type')) {
            $query->where('type', $type);
        }

        if ($request->boolean('expiring')) {
            $query->whereNotNull('expires_at')
                  ->whereDate('expires_at', '<=', now()->addDays(30));
        }

        if ($request->boolean('ssl_expiring')) {
            $query->where('ssl_enabled', true)
                  ->whereNotNull('ssl_expires_at')
                  ->whereDate('ssl_expires_at', '<=', now()->addDays(14));
        }

        $domains = $query->orderBy('expires_at')->paginate(20);
        $servers = InfraServer::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $sites   = Site::orderBy('title')->get(['id', 'title', 'domain']);

        return view('admin.infrastructure.domains.index', compact('domains', 'servers', 'sites'));
    }

    public function create()
    {
        $servers = InfraServer::where('is_active', true)->orderBy('name')->get();
        $sites   = Site::orderBy('title')->get();
        return view('admin.infrastructure.domains.form', [
            'domain'  => new InfraDomain(),
            'servers' => $servers,
            'sites'   => $sites,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->normalizeInfraDates($this->validated($request), ['registered_at', 'expires_at', 'ssl_expires_at']);
        $data['ssl_enabled'] = $request->boolean('ssl_enabled');
        $data['redirects_to_https'] = $request->boolean('redirects_to_https');
        $domain = InfraDomain::create($data);

        return $this->infraCrudSuccess($request, 'admin.infrastructure.domains.index', 'دامنه با موفقیت ثبت شد.', $domain->load(['site', 'server']));
    }

    public function edit(InfraDomain $domain)
    {
        if (request()->expectsJson() && request()->header('X-Infra-Tab') !== '1') {
            return response()->json(['ok' => true, 'item' => $domain]);
        }

        $servers = InfraServer::where('is_active', true)->orderBy('name')->get();
        $sites   = Site::orderBy('title')->get();
        return view('admin.infrastructure.domains.form', compact('domain', 'servers', 'sites'));
    }

    public function update(Request $request, InfraDomain $domain)
    {
        $data = $this->normalizeInfraDates($this->validated($request, $domain->id), ['registered_at', 'expires_at', 'ssl_expires_at']);
        $data['ssl_enabled'] = $request->boolean('ssl_enabled');
        $data['redirects_to_https'] = $request->boolean('redirects_to_https');
        $domain->update($data);

        return $this->infraCrudSuccess($request, 'admin.infrastructure.domains.index', 'دامنه با موفقیت بروزرسانی شد.', $domain->fresh(['site', 'server']));
    }

    public function destroy(Request $request, InfraDomain $domain)
    {
        $domain->delete();

        return $this->infraCrudSuccess($request, 'admin.infrastructure.domains.index', 'دامنه حذف شد.');
    }

    private function validated(Request $request, ?int $excludeId = null): array
    {
        return $request->validate([
            'domain'             => 'required|string|max:255|unique:infra_domains,domain,' . $excludeId,
            'type'               => 'required|in:tenant,platform,cdn,api,mail',
            'site_id'            => 'nullable|exists:sites,id',
            'server_id'          => 'nullable|exists:infra_servers,id',
            'registrar'          => 'nullable|string|max:100',
            'registered_at'      => 'nullable|string|max:20',
            'expires_at'         => 'nullable|string|max:20',
            'ssl_enabled'        => 'boolean',
            'ssl_provider'       => 'nullable|string|max:100',
            'ssl_expires_at'     => 'nullable|string|max:20',
            'ssl_status'         => 'required|in:valid,expiring_soon,expired,unknown',
            'dns_provider'       => 'nullable|string|max:100',
            'dns_notes'          => 'nullable|string',
            'status'             => 'required|in:active,inactive,parked,transferred',
            'redirects_to_https' => 'boolean',
            'notes'              => 'nullable|string',
        ]);
    }
}
