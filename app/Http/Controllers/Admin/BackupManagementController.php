<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DevOps\BackupManagementService;
use Illuminate\Http\Request;

class BackupManagementController extends Controller
{
    public function __construct(private readonly BackupManagementService $service) {}

    public function index()
    {
        return view('admin.backups.index', [
            'backups' => $this->service->listBackups(),
        ]);
    }

    public function list(Request $request)
    {
        return response()->json(['backups' => $this->service->listBackups()]);
    }

    public function deleteOne(Request $request)
    {
        $data = $request->validate(['path' => ['required', 'string']]);
        $result = $this->service->deleteOne($data['path']);
        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function deleteMany(Request $request)
    {
        $data = $request->validate(['paths' => ['required', 'array'], 'paths.*' => ['string']]);
        $result = $this->service->deleteMany($data['paths']);
        return response()->json($result);
    }

    public function retention(Request $request)
    {
        $data = $request->validate([
            'keep'    => ['required', 'integer', 'min:1', 'max:100'],
            'dry_run' => ['nullable', 'boolean'],
        ]);
        $result = $this->service->retentionCleanup((int) $data['keep'], (bool) ($data['dry_run'] ?? true));
        return response()->json($result);
    }
}
PHP