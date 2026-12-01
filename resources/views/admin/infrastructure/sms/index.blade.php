@extends('layouts.admin')

@section('header', 'آمار ارسال پیامک')

@section('content')
<div class="space-y-6" dir="rtl">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 flex items-center justify-center shadow-sm shrink-0">
                <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                </svg>
            </div>
            <div>
                <h1 class="text-xl font-bold text-gray-900">آمار ارسال پیامک</h1>
                <p class="text-sm text-gray-500">وضعیت سرویس‌دهنده‌های اصلی و پشتیبان و نرخ موفقیت ارسال</p>
            </div>
        </div>
        <div class="text-xs text-gray-400 bg-white border border-gray-200 rounded-lg px-3 py-1.5 self-start sm:self-auto">
            آخرین به‌روزرسانی: {{ \App\Helpers\NumberHelper::formatFa(now()->format('H:i')) }}
        </div>
    </div>

    {{-- Stats Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-blue-600 to-blue-900 shadow-sm">
            <div class="text-xs font-medium text-blue-100 mb-1">ارسال امروز</div>
            <div class="text-3xl font-extrabold leading-tight">@numFa($todaySent)</div>
            <div class="text-xs text-blue-200 mt-2">@numFa($todaySuccess) موفق · @numFa($todayFailed) ناموفق</div>
        </div>

        <div class="rounded-2xl p-5 text-white shadow-sm bg-gradient-to-br {{ $last30Rate >= 90 ? 'from-emerald-600 to-emerald-900' : ($last30Rate >= 70 ? 'from-amber-600 to-amber-900' : 'from-red-600 to-red-900') }}">
            <div class="text-xs font-medium opacity-85 mb-1">نرخ موفقیت ۳۰ روز</div>
            <div class="text-3xl font-extrabold leading-tight">{{ \App\Helpers\NumberHelper::formatFa($last30Rate) }}٪</div>
            <div class="text-xs opacity-80 mt-2">@numFa($last30Success) از @numFa($last30Sent)</div>
        </div>

        <div class="rounded-2xl p-5 text-white shadow-sm bg-gradient-to-br {{ $primaryRate >= 90 ? 'from-emerald-600 to-teal-900' : 'from-amber-600 to-amber-900' }}">
            <div class="text-xs font-medium opacity-85 mb-1">موفقیت Primary</div>
            <div class="text-3xl font-extrabold leading-tight">{{ \App\Helpers\NumberHelper::formatFa($primaryRate) }}٪</div>
            <div class="text-xs opacity-80 mt-2">در ۳۰ روز گذشته</div>
        </div>

        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-indigo-600 to-slate-900 shadow-sm">
            <div class="text-xs font-medium text-indigo-100 mb-1">موفقیت Failover</div>
            <div class="text-3xl font-extrabold leading-tight">{{ \App\Helpers\NumberHelper::formatFa($secondaryRate) }}٪</div>
            <div class="text-xs text-indigo-200 mt-2">در ۳۰ روز گذشته</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Provider Health --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <h3 class="text-base font-bold text-gray-900 mb-4">سلامت سرویس‌دهنده‌ها</h3>
            <div class="space-y-3">
                @foreach([['primary', 'سرویس‌دهنده اصلی (Primary)', $primaryHealth, $primaryRate], ['secondary', 'سرویس‌دهنده پشتیبان (Failover)', $secondaryHealth, $secondaryRate]] as [$slot, $label, $health, $rate])
                <div class="flex items-center gap-4 p-4 rounded-xl border border-gray-200 bg-gray-50/70">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between mb-2">
                            <span class="font-semibold text-gray-800 text-sm">{{ $label }}</span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $rate >= 90 ? 'bg-emerald-100 text-emerald-800' : ($rate >= 70 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">
                                {{ $rate >= 90 ? '✓ سالم' : ($rate >= 70 ? '⚠ هشدار' : '✕ مشکل') }}
                            </span>
                        </div>
                        <div class="h-2.5 rounded-full bg-gray-200 overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-300 {{ $rate >= 90 ? 'bg-emerald-500' : ($rate >= 70 ? 'bg-amber-500' : 'bg-red-500') }}" style="width:{{ min(100, max(0, $rate)) }}%"></div>
                        </div>
                        <div class="flex flex-wrap justify-between gap-2 mt-2 text-xs text-gray-500">
                            <span>@numFa($health['success'] ?? 0) موفق</span>
                            <span>@numFa($health['failure'] ?? 0) ناموفق</span>
                            @if(!empty($health['last_checked_at']))
                            <span>آخرین: {{ \App\Helpers\Jalali::diffForHumansFa(\Carbon\Carbon::parse($health['last_checked_at'])) }}</span>
                            @endif
                        </div>
                    </div>
                    @if(isset($avgResponseTimes[$slot]))
                    <div class="text-center px-3 py-2 bg-white rounded-xl border border-gray-200 min-w-[76px]">
                        <div class="text-lg font-extrabold text-indigo-700">{{ $avgResponseTimes[$slot] }}</div>
                        <div class="text-[11px] text-gray-500">ms میانگین</div>
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
        </div>

        {{-- 7-Day Chart --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <h3 class="text-base font-bold text-gray-900 mb-4">نمودار ارسال ۷ روز اخیر</h3>
            @if($dailyStats->isEmpty())
                <div class="text-center py-10 text-gray-400 text-sm">داده‌ای برای نمایش وجود ندارد</div>
            @else
                @php $maxTotal = $dailyStats->max('total') ?: 1; @endphp
                <div class="flex items-end gap-2 h-36 px-2 pt-4">
                    @foreach($dailyStats as $day)
                    <div class="flex-1 flex flex-col items-center gap-1">
                        <div class="text-[11px] text-gray-500 font-semibold">@numFa($day->total)</div>
                        <div class="w-full bg-gray-100 rounded-md overflow-hidden h-24 flex flex-col justify-end">
                            <div class="w-full bg-gradient-to-t from-indigo-600 to-blue-500 rounded-md transition-all" style="height:{{ round($day->total / $maxTotal * 100) }}%"></div>
                        </div>
                        <div class="text-[11px] text-gray-500">{{ \Carbon\Carbon::parse($day->date)->format('m/d') }}</div>
                    </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Recent Failures --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
        <h3 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-red-500"></span>
            آخرین ارسال‌های ناموفق
        </h3>
        @forelse($recentFailures as $log)
        <div class="flex items-start gap-3 p-3 rounded-xl border border-red-200 bg-red-50/70 mb-2 last:mb-0 text-sm">
            <div class="w-8 h-8 rounded-lg bg-red-100 flex items-center justify-center shrink-0 text-red-600">✕</div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-semibold text-gray-800" dir="ltr">{{ $log->recipient }}</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-white border border-gray-200 text-gray-600">{{ $log->provider }}</span>
                    <span class="text-xs text-gray-400">{{ \App\Helpers\Jalali::diffForHumansFa($log->created_at) }}</span>
                </div>
                @if($log->error_message)
                <div class="text-xs text-red-700 mt-1 truncate">{{ $log->error_message }}</div>
                @endif
            </div>
        </div>
        @empty
        <div class="text-center py-8 text-gray-400 text-sm">
            <svg class="w-8 h-8 mx-auto mb-2 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            هیچ ارسال ناموفقی ثبت نشده است
        </div>
        @endforelse
    </div>

</div>
@endsection
