<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Infrastructure\Concerns\RespondsToInfraTab;
use App\Models\DiskCleanupLog;
use App\Services\DevOps\ServerDiskCleanupService;
use Illuminate\Http\Request;

class ServerDiskCleanupController extends Controller
{
    use RespondsToInfraTab;

    public function __construct(private readonly ServerDiskCleanupService $svc) {}

    public function index(Request $request)
    {
        $view = view('admin.infrastructure.disk-cleanup', [
            'logs' => DiskCleanupLog::latest()->limit(20)->get(),
        ]);
        if ($this->isInfraTabRequest($request)) {
            return $this->infraTabViewResponse($view);
        }
        return $view;
    }

    public function preview(Request $request)
    {
        $data = $request->validate(['mode'=>['required','string']]);
        $items = $this->svc->scan($data['mode']);
        return response()->json(['items'=>$items,'count'=>count($items),'bytes'=>array_sum(array_column($items,'size'))]);
    }

    public function run(Request $request)
    {
        $data = $request->validate(['mode'=>['required','string'],'confirm'=>['required','boolean']]);
        if (!$data['confirm']) return response()->json(['message'=>'confirmation required'],422);
        $res = $this->svc->cleanup($data['mode'], false);
        DiskCleanupLog::create([
            'user_id'=>auth()->id(),
            'mode'=>$data['mode'],
            'status'=>empty($res['errors'])?'succeeded':(count($res['deleted_paths'])>0?'partial':'failed'),
            'deleted_count'=>$res['deleted_count'],
            'freed_bytes'=>$res['freed_bytes'],
            'deleted_paths'=>$res['deleted_paths'],
            'errors'=>$res['errors'],
        ]);
        return response()->json($res);
    }
}