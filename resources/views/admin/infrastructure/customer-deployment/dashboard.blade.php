@extends('layouts.admin')

@section('header', 'استقرار مشتریان')

@section('content')
<div class="space-y-6" dir="rtl">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-gray-900">استقرار مشتریان (Customer Deployments)</h1>
            <p class="text-sm text-gray-500">وضعیت استقرار، نسخه هسته و ویجت‌ها، تاریخچه ارتقا و وضعیت آنلاین بودن سایت‌های مشتریان</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.infrastructure.customer-deployment.history') }}" class="btn btn-outline-secondary text-sm">تاریخچه نصب‌ها</a>
            <a href="{{ route('admin.infrastructure.customer-deployment.packages') }}" class="btn btn-outline-secondary text-sm">پکیج‌های انتشار</a>
            <a href="{{ route('admin.onboarding.create') }}" class="btn btn-primary text-sm">
                <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                نصب جدید
            </a>
        </div>
    </div>

    {{-- Stats Row --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <div class="rounded-2xl p-4 text-white bg-gradient-to-br from-emerald-600 to-emerald-900 shadow-sm">
            <div class="text-xs opacity-85">سایت‌های مستقر</div>
            <div class="text-2xl font-extrabold mt-1">@numFa($siteDeployments->count())</div>
            <div class="text-[11px] opacity-75 mt-1">@numFa($siteDeployments->where('is_online', true)->count()) آنلاین</div>
        </div>
        <a href="{{ route('admin.infrastructure.customer-deployment.history', ['status' => 'running']) }}" class="rounded-2xl p-4 text-white bg-gradient-to-br from-blue-600 to-blue-900 shadow-sm block">
            <div class="text-xs opacity-85">در حال اجرا</div>
            <div class="text-2xl font-extrabold mt-1">@numFa($active->where('status', 'running')->count())</div>
            <div class="text-[11px] opacity-75 mt-1">پایپ‌لاین فعال</div>
        </a>
        <a href="{{ route('admin.infrastructure.customer-deployment.history', ['status' => 'pending']) }}" class="rounded-2xl p-4 text-white bg-gradient-to-br from-amber-600 to-amber-900 shadow-sm block">
            <div class="text-xs opacity-85">در صف</div>
            <div class="text-2xl font-extrabold mt-1">@numFa($queued)</div>
            <div class="text-[11px] opacity-75 mt-1">در انتظار اجرا</div>
        </a>
        <a href="{{ route('admin.infrastructure.customer-deployment.history', ['status' => 'complete']) }}" class="rounded-2xl p-4 text-white bg-gradient-to-br from-teal-600 to-teal-900 shadow-sm block">
            <div class="text-xs opacity-85">نصب موفق</div>
            <div class="text-2xl font-extrabold mt-1">@numFa($complete)</div>
            <div class="text-[11px] opacity-75 mt-1">تکمیل‌شده</div>
        </a>
        <a href="{{ route('admin.infrastructure.customer-deployment.history', ['status' => 'failed']) }}" class="rounded-2xl p-4 text-white bg-gradient-to-br from-red-600 to-red-900 shadow-sm block">
            <div class="text-xs opacity-85">ناموفق</div>
            <div class="text-2xl font-extrabold mt-1">@numFa($failed)</div>
            <div class="text-[11px] opacity-75 mt-1">نیازمند بررسی</div>
        </a>
        <a href="{{ route('admin.infrastructure.customer-deployment.packages') }}" class="rounded-2xl p-4 text-white bg-gradient-to-br from-violet-600 to-purple-900 shadow-sm block">
            <div class="text-xs opacity-85">نسخه مرجع هسته</div>
            <div class="text-xl font-extrabold mt-1 font-mono" dir="ltr">v{{ $activePackageVersion }}</div>
            <div class="text-[11px] opacity-75 mt-1">@numFa($packages) پکیج فعال</div>
        </a>
    </div>

    {{-- Platform Component Reference Versions --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
        <h2 class="text-sm font-bold text-gray-900 mb-3">نسخه‌های مرجع هسته، Canvas و ویجت‌ها</h2>
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            @foreach($componentRegistry as $compKey => $compInfo)
            <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                <div class="text-xs text-gray-500">{{ $compInfo['label'] ?? $compKey }}</div>
                <div class="text-sm font-bold font-mono text-indigo-700 mt-1" dir="ltr">v{{ $compInfo['version'] ?? '—' }}</div>
            </div>
            @endforeach
        </div>
    </div>

    {{-- Per-Site Deployment & Live Online Status Table --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-base font-bold text-gray-900">وضعیت استقرار و نسخه‌های سایت‌های مشتریان</h2>
            <a href="{{ route('admin.updates.index') }}" class="text-xs text-indigo-600 hover:underline font-medium">مدیریت بروزرسانی‌ها ↗</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 text-xs text-gray-600">
                    <tr>
                        <th class="py-3 px-4 text-right font-semibold">سایت / دامنه</th>
                        <th class="py-3 px-4 text-right font-semibold">وضعیت آنلاین</th>
                        <th class="py-3 px-4 text-right font-semibold">نسخه هسته</th>
                        <th class="py-3 px-4 text-right font-semibold">نسخه Canvas / ویجت</th>
                        <th class="py-3 px-4 text-right font-semibold">قالب فعال</th>
                        <th class="py-3 px-4 text-right font-semibold">سرور / مقصد</th>
                        <th class="py-3 px-4 text-right font-semibold">وضعیت استقرار</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($siteDeployments as $row)
                    <tr class="hover:bg-gray-50/70">
                        <td class="py-3 px-4">
                            <div class="font-semibold text-gray-900">{{ $row['site']->title }}</div>
                            <div class="text-xs text-indigo-600 font-mono" dir="ltr">{{ $row['site']->domain ?: '—' }}</div>
                        </td>
                        <td class="py-3 px-4">
                            @if($row['health_status'] === 'healthy')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    آنلاین @if($row['response_ms']) ({{ $row['response_ms'] }}ms) @endif
                                </span>
                            @elseif($row['health_status'] === 'warning')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    هشدار
                                </span>
                            @elseif($row['is_online'])
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-sky-100 text-sky-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                                    فعال
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                    آفلاین
                                </span>
                            @endif
                        </td>
                        <td class="py-3 px-4 font-mono text-xs text-gray-700" dir="ltr">v{{ $row['core_version'] }}</td>
                        <td class="py-3 px-4 text-xs text-gray-600 font-mono" dir="ltr">
                            Canvas {{ $row['canvas_version'] }} · Widgets {{ $row['widgets_version'] }}
                        </td>
                        <td class="py-3 px-4 text-xs text-gray-700">
                            {{ $row['theme_name'] }}
                            @if($row['theme_version'] !== '—')
                                <span class="text-gray-400 font-mono">({{ $row['theme_version'] }})</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-xs text-gray-500">{{ $row['server_label'] }}</td>
                        <td class="py-3 px-4">
                            @php
                                $stMap = ['complete'=>['مستقر شده','bg-emerald-100 text-emerald-800'],'running'=>['در حال استقرار','bg-blue-100 text-blue-800'],'pending'=>['در صف','bg-amber-100 text-amber-800'],'failed'=>['خطا','bg-red-100 text-red-800']];
                                [$stLbl, $stCls] = $stMap[$row['deploy_status']] ?? [$row['deploy_status'], 'bg-gray-100 text-gray-700'];
                            @endphp
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $stCls }}">{{ $stLbl }}</span>
                            @if($row['installation'])
                                <a href="{{ route('admin.infrastructure.customer-deployment.installations.show', $row['installation']) }}" class="text-xs text-indigo-600 hover:underline mr-2">جزئیات</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-10 text-center text-gray-400 text-sm">هنوز سایت مشتری مستقر نشده است.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Active Installations & Upgrade History --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Upgrade History --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-base font-bold text-gray-900">تاریخچه ارتقا (هسته و قالب‌ها)</h2>
                <a href="{{ route('admin.updates.index') }}" class="text-xs text-indigo-600 hover:underline">همه</a>
            </div>
            @if($upgradeHistory->isEmpty())
                <p class="text-sm text-gray-400 text-center py-8">هنوز ارتقایی ثبت نشده است.</p>
            @else
                <div class="divide-y divide-gray-100">
                    @foreach($upgradeHistory as $upd)
                    <div class="py-2.5 flex items-center justify-between gap-3 text-xs">
                        <div class="min-w-0">
                            <div class="font-semibold text-gray-800 truncate">{{ $upd->site?->title ?? 'پلتفرم' }}</div>
                            <div class="text-gray-500 mt-0.5">
                                {{ $upd->update_type }}
                                @if($upd->from_version || $upd->to_version)
                                    · <span class="font-mono" dir="ltr">{{ $upd->from_version ?? '?' }} → {{ $upd->to_version ?? '?' }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="text-left shrink-0">
                            <span class="inline-flex px-2 py-0.5 rounded-full font-medium {{ $upd->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($upd->status === 'failed' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800') }}">
                                {{ $upd->status }}
                            </span>
                            <div class="text-[11px] text-gray-400 mt-0.5">{{ \App\Helpers\Jalali::diffForHumansFa($upd->created_at) }}</div>
                        </div>
                    </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Recent Installations --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-base font-bold text-gray-900">آخرین استقرارها و نصب‌ها</h2>
                <a href="{{ route('admin.infrastructure.customer-deployment.history') }}" class="text-xs text-indigo-600 hover:underline">همه تاریخچه</a>
            </div>
            @if($recent->isEmpty())
                <p class="text-sm text-gray-400 text-center py-8">هنوز نصبی انجام نشده است.</p>
            @else
                <div class="divide-y divide-gray-100">
                    @foreach($recent as $inst)
                    <div class="py-2.5 flex items-center justify-between gap-3 text-xs">
                        <div class="min-w-0">
                            <a href="{{ route('admin.infrastructure.customer-deployment.installations.show', $inst) }}" class="font-semibold text-gray-900 hover:text-indigo-600 truncate block">{{ $inst->customer_company }}</a>
                            <div class="text-gray-500 font-mono truncate" dir="ltr">{{ $inst->customer_domain }}</div>
                        </div>
                        <div class="text-left shrink-0">
                            <span class="inline-flex px-2 py-0.5 rounded-full font-medium {{ $inst->status === 'complete' ? 'bg-emerald-100 text-emerald-800' : ($inst->status === 'failed' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">
                                {{ $inst->status }}
                            </span>
                            <div class="text-[11px] text-gray-400 mt-0.5">{{ \App\Helpers\Jalali::diffForHumansFa($inst->created_at) }}</div>
                        </div>
                    </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

</div>
@endsection
