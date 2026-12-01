@extends('layouts.admin')

@section('header', 'مرکز سلامت و مانیتورینگ')

@section('content')
<div class="space-y-6" dir="rtl">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-gray-900">مرکز سلامت و مانیتورینگ</h1>
            <p class="text-gray-500 text-sm mt-1 flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 inline-block animate-pulse"></span>
                آخرین بررسی: <span dir="ltr">{{ now()->format('H:i:s') }}</span>
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.infrastructure.monitoring.index') }}" class="btn btn-secondary text-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                بروزرسانی
            </a>
            <a href="{{ route('admin.infrastructure.overview') }}" class="btn btn-outline-secondary text-sm">نمای کلی زیرساخت</a>
        </div>
    </div>

    {{-- Critical Alert Banner --}}
    @if($criticalCount > 0)
    <div class="bg-red-50 border border-red-200 rounded-2xl p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-red-100 flex items-center justify-center shrink-0 text-red-600">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
        </div>
        <div>
            <p class="font-bold text-red-800 text-sm">{{ \App\Helpers\NumberHelper::formatFa($criticalCount) }} رویداد بحرانی باز وجود دارد</p>
            <p class="text-red-600 text-xs mt-0.5">فوری بررسی کنید — جزئیات در بخش رویدادها</p>
        </div>
    </div>
    @endif

    {{-- Platform Status Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-blue-600 to-blue-900 shadow-sm">
            <div class="text-xs opacity-85 mb-1">کل سایت‌ها</div>
            <div class="text-3xl font-extrabold">{{ \App\Helpers\NumberHelper::formatFa($totalSites) }}</div>
            <div class="text-xs opacity-75 mt-1">سایت فعال</div>
        </div>
        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-emerald-600 to-emerald-900 shadow-sm">
            <div class="text-xs opacity-85 mb-1">سالم</div>
            <div class="text-3xl font-extrabold">{{ \App\Helpers\NumberHelper::formatFa($healthySites) }}</div>
            <div class="text-xs opacity-75 mt-1">سایت سالم</div>
        </div>
        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-amber-600 to-amber-900 shadow-sm">
            <div class="text-xs opacity-85 mb-1">هشدار</div>
            <div class="text-3xl font-extrabold">{{ \App\Helpers\NumberHelper::formatFa($warningSites) }}</div>
            <div class="text-xs opacity-75 mt-1">نیازمند توجه</div>
        </div>
        <div class="rounded-2xl p-5 text-white shadow-sm bg-gradient-to-br {{ $criticalSites > 0 ? 'from-red-600 to-red-900' : 'from-violet-600 to-purple-900' }}">
            <div class="text-xs opacity-85 mb-1">بحرانی</div>
            <div class="text-3xl font-extrabold">{{ \App\Helpers\NumberHelper::formatFa($criticalSites) }}</div>
            <div class="text-xs opacity-75 mt-1">سایت در مشکل</div>
        </div>
    </div>

    {{-- Infrastructure Health + Trend Charts --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Platform Health --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <h3 class="font-bold text-gray-900 mb-4 flex items-center gap-2 text-base">
                <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18"/></svg>
                سلامت زیرساخت پلتفرم
            </h3>

            @php
            $componentNames = [
                'database' => 'دیتابیس MySQL',
                'redis'    => 'Redis Cache',
                'queue'    => 'Queue Workers',
                'reverb'   => 'Reverb WebSocket',
                'web'      => 'وب‌سرور',
                'failed_jobs' => 'Failed Jobs',
                'sms'      => 'ارسال پیامک',
                'ai'       => 'سرویس هوش مصنوعی',
                'storage'  => 'حافظه پشتیبان',
            ];
            $statusDots = ['online'=>'bg-emerald-500','warning'=>'bg-amber-500','critical'=>'bg-red-500','disabled'=>'bg-gray-400'];
            $statusBadges = ['online'=>'bg-emerald-100 text-emerald-800','warning'=>'bg-amber-100 text-amber-800','critical'=>'bg-red-100 text-red-800','disabled'=>'bg-gray-100 text-gray-600'];
            $statusLabels = ['online'=>'آنلاین','warning'=>'هشدار','critical'=>'بحرانی','disabled'=>'غیرفعال'];
            @endphp

            <div class="space-y-2">
                @foreach($componentNames as $key => $label)
                    @if(isset($platformChecks[$key]))
                        @php $check = $platformChecks[$key]; $st = $check['status']; @endphp
                        <div class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl border border-gray-200 bg-gray-50/70">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0 {{ $statusDots[$st] ?? 'bg-gray-400' }}"></span>
                            <span class="font-semibold text-sm text-gray-800 flex-1">{{ $label }}</span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusBadges[$st] ?? 'bg-gray-100 text-gray-600' }}">{{ $statusLabels[$st] ?? $st }}</span>
                            <span class="text-xs text-gray-500 hidden sm:inline">{{ Str::limit($check['message'] ?? '', 36) }}</span>
                        </div>
                    @endif
                @endforeach
            </div>

            @if($platformLog)
            <div class="mt-4 p-4 rounded-xl border border-gray-200 bg-gray-50">
                <div class="text-xs font-semibold text-gray-600 mb-3">منابع سرور (آخرین اندازه‌گیری)</div>
                @php
                    $disk = $platformLog->disk_used_percent ?? 0;
                    $mem  = $platformLog->memory_used_percent ?? 0;
                    $cpu  = round($platformLog->cpu_load_1m ?? 0, 1);
                    $cpuPct = min(100, $cpu * 10);
                @endphp
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <div class="text-[11px] text-gray-500 font-semibold">دیسک</div>
                        <div class="h-1.5 rounded-full bg-gray-200 overflow-hidden my-1.5">
                            <div class="h-full rounded-full {{ $disk >= 90 ? 'bg-red-500' : ($disk >= 75 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width:{{ $disk }}%"></div>
                        </div>
                        <div class="text-xs font-bold text-gray-800">{{ \App\Helpers\NumberHelper::formatFa($disk) }}٪</div>
                    </div>
                    <div>
                        <div class="text-[11px] text-gray-500 font-semibold">حافظه RAM</div>
                        <div class="h-1.5 rounded-full bg-gray-200 overflow-hidden my-1.5">
                            <div class="h-full rounded-full {{ $mem >= 90 ? 'bg-red-500' : ($mem >= 75 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width:{{ $mem }}%"></div>
                        </div>
                        <div class="text-xs font-bold text-gray-800">{{ \App\Helpers\NumberHelper::formatFa($mem) }}٪</div>
                    </div>
                    <div>
                        <div class="text-[11px] text-gray-500 font-semibold">بار CPU</div>
                        <div class="h-1.5 rounded-full bg-gray-200 overflow-hidden my-1.5">
                            <div class="h-full rounded-full {{ $cpu >= 8 ? 'bg-red-500' : ($cpu >= 5 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width:{{ $cpuPct }}%"></div>
                        </div>
                        <div class="text-xs font-bold text-gray-800">{{ \App\Helpers\NumberHelper::formatFa($cpu) }}</div>
                    </div>
                </div>
            </div>
            @endif

            <div class="mt-4 pt-3 border-t border-gray-100 flex items-center justify-between text-xs text-gray-500">
                <span>وضعیت کلی پلتفرم:</span>
                <span class="px-2.5 py-0.5 rounded-full font-bold {{ $platformStatus === 'online' ? 'bg-emerald-100 text-emerald-800' : ($platformStatus === 'warning' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">
                    @if($platformStatus === 'online') همه سرویس‌ها آنلاین
                    @elseif($platformStatus === 'warning') یک یا چند هشدار
                    @else بحران فعال @endif
                </span>
            </div>
        </div>

        {{-- Response Time Trend --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <h3 class="font-bold text-gray-900 mb-4 flex items-center gap-2 text-base">
                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                روند زمان پاسخ (۲۴ ساعت اخیر)
            </h3>
            @if($responseTrend->isEmpty())
                <div class="text-center py-10 text-gray-400">
                    <p class="text-sm">هنوز داده‌ای ثبت نشده</p>
                    <p class="text-xs mt-1">اجرای <code class="bg-gray-100 px-1.5 py-0.5 rounded">monitor:sites</code> داده‌ها را پر می‌کند</p>
                </div>
            @else
                @php $maxMs = $responseTrend->max('avg_ms') ?: 1; @endphp
                <div class="flex items-end gap-1 h-24 px-1">
                    @foreach($responseTrend as $point)
                        @php
                            $h = max(4, (int) ($point->avg_ms / $maxMs * 88));
                            $cls = $point->avg_ms > 2000 ? 'bg-red-500' : ($point->avg_ms > 800 ? 'bg-amber-500' : 'bg-emerald-500');
                        @endphp
                        <div class="flex-1 rounded-t {{ $cls }}" style="height:{{ $h }}px" title="{{ $point->hour }} — {{ num_fa($point->avg_ms) }}ms"></div>
                    @endforeach
                </div>
                <div class="flex justify-between text-xs text-gray-400 mt-2">
                    <span>{{ $responseTrend->first()->hour ?? '' }}</span>
                    <span>{{ $responseTrend->last()->hour ?? '' }}</span>
                </div>
                <div class="mt-3 flex gap-4 text-xs text-gray-500">
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-xs bg-emerald-500 inline-block"></span> خوب &lt;800ms</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-xs bg-amber-500 inline-block"></span> هشدار &lt;2000ms</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-xs bg-red-500 inline-block"></span> بد &gt;2000ms</span>
                </div>
            @endif
        </div>
    </div>

    {{-- Scheduler & Backup --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <h3 class="font-bold text-gray-900 mb-4 text-base">وضعیت زمان‌بند (Scheduler)</h3>
            @if(empty($schedulerRuns))
                <p class="text-sm text-gray-400 text-center py-6">هنوز هیچ دستوری ثبت نشده</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead class="bg-gray-50 border-b border-gray-200 text-gray-500">
                            <tr>
                                <th class="py-2 px-3 text-right font-semibold">دستور</th>
                                <th class="py-2 px-3 text-right font-semibold">آخرین اجرا</th>
                                <th class="py-2 px-3 text-right font-semibold">مدت</th>
                                <th class="py-2 px-3 text-right font-semibold">وضعیت</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($schedulerRuns as $cmd => $run)
                            <tr>
                                <td class="py-2 px-3 font-mono text-gray-700" dir="ltr">{{ $cmd }}</td>
                                <td class="py-2 px-3 text-gray-500">{{ $run && $run->started_at ? \App\Helpers\Jalali::diffForHumansFa($run->started_at) : 'اجرا نشده' }}</td>
                                <td class="py-2 px-3 text-gray-500">{{ $run && $run->duration_ms ? \App\Helpers\NumberHelper::formatFa($run->duration_ms / 1000, 1) . 'ث' : '—' }}</td>
                                <td class="py-2 px-3">
                                    @if(!$run)
                                        <span class="text-gray-400">بدون سابقه</span>
                                    @elseif($run->status === 'success')
                                        <span class="text-emerald-600 font-semibold">● موفق</span>
                                    @else
                                        <span class="text-red-600 font-semibold">● خطا</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <h3 class="font-bold text-gray-900 mb-4 text-base">آخرین پشتیبان‌گیری</h3>
            @if(!$latestBackup)
                <div class="text-center py-8 text-gray-400 text-sm">هنوز پشتیبانی انجام نشده است.</div>
            @else
                <div class="space-y-3">
                    <div class="flex items-center gap-3 p-3.5 rounded-xl {{ $latestBackup->status === 'success' ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800' }}">
                        <span class="font-bold text-sm">{{ $latestBackup->status === 'success' ? '✓ پشتیبان‌گیری موفق' : '✕ پشتیبان‌گیری ناموفق' }}</span>
                        <span class="text-xs mr-auto">{{ $latestBackup->started_at ? \App\Helpers\Jalali::diffForHumansFa($latestBackup->started_at) : '' }}</span>
                    </div>
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div><span class="text-gray-400 block">نوع:</span><span class="font-semibold text-gray-800">{{ $latestBackup->backup_type }}</span></div>
                        @if($latestBackup->file_size_mb)
                        <div><span class="text-gray-400 block">حجم:</span><span class="font-semibold text-gray-800">{{ \App\Helpers\NumberHelper::formatFa($latestBackup->file_size_mb, 1) }} MB</span></div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Site Status Table --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-bold text-gray-900 text-base">وضعیت سلامت سایت‌ها</h3>
            <span class="text-xs text-gray-500">{{ \App\Helpers\NumberHelper::formatFa($latestLogs->count()) }} سایت بررسی‌شده</span>
        </div>
        @if($latestLogs->isEmpty())
            <div class="text-center py-10 text-gray-400 text-sm">هنوز هیچ سایتی بررسی نشده است.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-600">
                        <tr>
                            <th class="py-3 px-4 text-right font-semibold">سایت</th>
                            <th class="py-3 px-4 text-right font-semibold">دامنه</th>
                            <th class="py-3 px-4 text-right font-semibold">وضعیت</th>
                            <th class="py-3 px-4 text-right font-semibold">زمان پاسخ</th>
                            <th class="py-3 px-4 text-right font-semibold">SSL</th>
                            <th class="py-3 px-4 text-right font-semibold">دیتابیس / Redis</th>
                            <th class="py-3 px-4 text-right font-semibold">جزئیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($latestLogs as $log)
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 font-semibold text-gray-900">
                                <a href="{{ route('admin.infrastructure.monitoring.site', $log->site_id) }}" class="hover:text-indigo-600">{{ $log->site->title ?? "سایت #{$log->site_id}" }}</a>
                            </td>
                            <td class="py-3 px-4 font-mono text-indigo-600" dir="ltr">{{ $log->domain }}</td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded-full font-semibold {{ $log->status === 'healthy' ? 'bg-emerald-100 text-emerald-800' : ($log->status === 'warning' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">
                                    {{ $log->status === 'healthy' ? 'سالم' : ($log->status === 'warning' ? 'هشدار' : 'بحرانی') }}
                                </span>
                            </td>
                            <td class="py-3 px-4 font-mono">{{ $log->response_time_ms !== null ? num_fa($log->response_time_ms) . 'ms' : '—' }}</td>
                            <td class="py-3 px-4">{{ $log->ssl_status ?? '—' }} @if($log->ssl_days_remaining !== null) ({{ $log->ssl_days_remaining }} روز) @endif</td>
                            <td class="py-3 px-4">DB: {{ $log->db_status ?? '—' }} · Redis: {{ $log->redis_status ?? '—' }}</td>
                            <td class="py-3 px-4">
                                <a href="{{ route('admin.infrastructure.monitoring.site', $log->site_id) }}" class="text-indigo-600 hover:underline">مشاهده ↗</a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Open Incidents --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5"
         x-data="{
            resolveIncident(id, el) {
                fetch('/admin/api/monitoring/incidents/' + id + '/resolve', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=\"csrf-token\"]')?.content || '',
                        'Accept': 'application/json'
                    }
                }).then(r => r.json()).then(d => {
                    if (d.ok) { const row = document.getElementById('incident-' + id); if (row) row.remove(); }
                }).catch(() => {});
            }
         }">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-gray-900 text-base">رویدادهای باز</h3>
            <a href="{{ route('admin.incidents.index') }}" class="text-xs text-indigo-600 hover:underline">مدیریت حوادث ↗</a>
        </div>
        @if($openIncidents->isEmpty())
            <div class="text-center py-8 text-emerald-600 text-sm font-medium">✓ همه رویدادها حل شده‌اند</div>
        @else
            <div class="space-y-2">
                @foreach($openIncidents as $incident)
                <div class="flex items-start gap-3 p-3.5 rounded-xl border border-amber-200 bg-amber-50/50" id="incident-{{ $incident->id }}">
                    <div class="flex-1 min-w-0">
                        <div class="font-bold text-sm text-gray-900">{{ $incident->title }}</div>
                        <div class="text-xs text-gray-500 mt-0.5">{{ $incident->site->title ?? 'پلتفرم' }} · {{ \App\Helpers\Jalali::diffForHumansFa($incident->created_at) }}</div>
                        @if($incident->message)<div class="text-xs text-gray-700 mt-1">{{ Str::limit($incident->message, 120) }}</div>@endif
                    </div>
                    <div class="flex gap-2 shrink-0">
                        <a href="{{ route('admin.incidents.show', $incident->id) }}" class="btn btn-outline-primary btn-sm text-xs">جزئیات</a>
                        <button type="button" @click="resolveIncident({{ $incident->id }}, $el)" class="btn btn-secondary btn-sm text-xs">حل شد</button>
                    </div>
                </div>
                @endforeach
            </div>
        @endif
    </div>

</div>
@endsection
