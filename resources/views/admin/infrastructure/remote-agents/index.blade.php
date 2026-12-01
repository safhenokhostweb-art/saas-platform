@extends('layouts.admin')
@section('header', 'Remote Agent Layer')

@section('content')
<div class="space-y-6" dir="rtl">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-indigo-600 to-violet-600 flex items-center justify-center shadow-sm shrink-0">
                <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </div>
            <div>
                <h1 class="text-xl font-bold text-gray-900">Remote Agent Layer</h1>
                <p class="text-sm text-gray-500">مدیریت ایجنت‌ها روی سرورهای مشتری — دستورات امضاشده با HMAC</p>
            </div>
        </div>
        <a href="{{ route('admin.infrastructure.remote-agents.create') }}" class="btn btn-primary text-sm self-start sm:self-auto">
            <svg class="w-4 h-4 ml-1" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Agent جدید
        </a>
    </div>

    @if($agents->isEmpty())
    <div class="text-center py-14 bg-white rounded-2xl border border-gray-200 shadow-sm">
        <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        <p class="text-gray-500 text-sm">هنوز هیچ Agent ثبت نشده است.</p>
        <a href="{{ route('admin.infrastructure.remote-agents.create') }}" class="btn btn-primary text-sm mt-4 inline-flex">ثبت اولین Agent</a>
    </div>
    @else
    <div class="space-y-4">
        @foreach($agents as $agent)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5" x-data="{ result: null, loading: '' }">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="inline-block w-2.5 h-2.5 rounded-full {{ $agent->statusBadgeColor() === 'green' ? 'bg-emerald-500' : ($agent->statusBadgeColor() === 'amber' ? 'bg-amber-500' : ($agent->statusBadgeColor() === 'red' ? 'bg-red-500' : 'bg-gray-400')) }}"></span>
                    <div>
                        <div class="font-bold text-gray-900 text-sm">{{ $agent->name }}</div>
                        <div class="text-xs text-gray-500 font-mono mt-0.5" dir="ltr">{{ $agent->base_url }}</div>
                    </div>
                    @if(!$agent->is_active)
                        <span class="px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-500 text-xs font-semibold">غیرفعال</span>
                    @endif
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $agent->environment === 'production' ? 'bg-red-50 text-red-700' : 'bg-blue-50 text-blue-700' }}">{{ $agent->environment }}</span>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100"
                            @click="loading='health'; fetch('{{ route('admin.infrastructure.remote-agents.health', $agent) }}').then(r=>r.json()).then(d=>{result=JSON.stringify(d,null,2);loading=''}).catch(e=>{result='Error: '+e;loading=''})">
                        <span x-text="loading==='health' ? 'در حال بررسی...' : 'Health Check'"></span>
                    </button>
                    <button type="button" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                            @click="if(confirm('بکاپ اجرا شود؟')){loading='backup'; fetch('{{ route('admin.infrastructure.remote-agents.backup', $agent) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(r=>r.json()).then(d=>{result=JSON.stringify(d,null,2);loading=''}).catch(e=>{result='Error: '+e;loading=''})}">
                        <span x-text="loading==='backup' ? 'در حال اجرا...' : 'Backup'"></span>
                    </button>
                    <button type="button" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100"
                            @click="if(confirm('دیپلوی اجرا شود؟')){loading='deploy'; fetch('{{ route('admin.infrastructure.remote-agents.deploy', $agent) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(r=>r.json()).then(d=>{result=JSON.stringify(d,null,2);loading=''}).catch(e=>{result='Error: '+e;loading=''})}">
                        <span x-text="loading==='deploy' ? 'در حال deploy...' : 'Deploy'"></span>
                    </button>
                    <a href="{{ route('admin.infrastructure.remote-agents.edit', $agent) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100">ویرایش</a>
                    <form method="POST" action="{{ route('admin.infrastructure.remote-agents.destroy', $agent) }}" onsubmit="return confirm('حذف این Agent؟')">
                        @csrf @method('DELETE')
                        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-red-200 bg-red-50 text-red-700 hover:bg-red-100">حذف</button>
                    </form>
                </div>
            </div>
            @if($agent->last_health_checked_at)
            <div class="mt-3 text-xs text-gray-400">
                آخرین بررسی: {{ \App\Helpers\Jalali::diffForHumansFa($agent->last_health_checked_at) }} —
                وضعیت: <span class="font-bold {{ $agent->isHealthy() ? 'text-emerald-600' : 'text-red-600' }}">{{ $agent->last_health_status ?? '—' }}</span>
            </div>
            @endif
            <pre x-show="result" x-cloak class="mt-3 p-3 bg-gray-50 border border-gray-200 rounded-xl text-xs font-mono whitespace-pre-wrap max-h-52 overflow-y-auto" dir="ltr" x-text="result"></pre>
        </div>
        @endforeach
    </div>
    @endif

</div>
@endsection
