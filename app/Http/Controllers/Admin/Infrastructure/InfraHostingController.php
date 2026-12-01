<?php
namespace App\Http\Controllers\Admin\Infrastructure;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Infrastructure\Concerns\HandlesInfraCrud;
use App\Models\Infrastructure\InfraHosting;
use App\Models\Infrastructure\InfraServer;
use Illuminate\Http\Request;

class InfraHostingController extends Controller
{
    use HandlesInfraCrud;
    public function index(Request $request)
    {
        $hosting = InfraHosting::with('server')
            ->orderBy('next_renewal_at')
            ->paginate(20);
        $servers = InfraServer::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('admin.infrastructure.hosting.index', compact('hosting', 'servers'));
    }

    public function create()
    {
        $servers = InfraServer::where('is_active', true)->orderBy('name')->get();
        return view('admin.infrastructure.hosting.form', [
            'hosting' => new InfraHosting(),
            'servers' => $servers,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->normalizeInfraDates($this->validated($request), ['billing_cycle_start', 'billing_cycle_end', 'next_renewal_at']);
        $hosting = InfraHosting::create($data);

        return $this->infraCrudSuccess($request, 'admin.infrastructure.hosting.index', 'هاستینگ با موفقیت ثبت شد.', $hosting->load('server'));
    }

    public function edit(InfraHosting $hosting)
    {
        if (request()->expectsJson() && request()->header('X-Infra-Tab') !== '1') {
            return response()->json(['ok' => true, 'item' => $hosting]);
        }

        $servers = InfraServer::where('is_active', true)->orderBy('name')->get();
        return view('admin.infrastructure.hosting.form', compact('hosting', 'servers'));
    }

    public function update(Request $request, InfraHosting $hosting)
    {
        $data = $this->normalizeInfraDates($this->validated($request), ['billing_cycle_start', 'billing_cycle_end', 'next_renewal_at']);
        $hosting->update($data);

        return $this->infraCrudSuccess($request, 'admin.infrastructure.hosting.index', 'هاستینگ با موفقیت بروزرسانی شد.', $hosting->fresh('server'));
    }

    public function destroy(Request $request, InfraHosting $hosting)
    {
        $hosting->delete();

        return $this->infraCrudSuccess($request, 'admin.infrastructure.hosting.index', 'هاستینگ حذف شد.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'                    => 'required|string|max:191',
            'server_id'               => 'nullable|exists:infra_servers,id',
            'provider'                => 'required|string|max:100',
            'plan'                    => 'nullable|string|max:100',
            'account_email'           => 'nullable|email|max:191',
            'panel_url'               => 'nullable|url|max:500',
            'environment'             => 'required|in:production,staging,development',
            'cpu_cores_allocated'     => 'nullable|integer|min:1',
            'ram_gb_allocated'        => 'nullable|integer|min:1',
            'disk_gb_allocated'       => 'nullable|integer|min:1',
            'bandwidth_gb_allocated'  => 'nullable|integer|min:0',
            'monthly_cost'            => 'nullable|numeric|min:0',
            'currency'                => 'nullable|string|size:3',
            'billing_cycle_start'     => 'nullable|string|max:20',
            'billing_cycle_end'       => 'nullable|string|max:20',
            'next_renewal_at'         => 'nullable|string|max:20',
            'status'                  => 'required|in:active,suspended,cancelled,pending',
            'notes'                   => 'nullable|string',
        ]);
    }
}
