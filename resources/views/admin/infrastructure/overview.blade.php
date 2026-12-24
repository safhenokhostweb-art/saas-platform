@extends('layouts.admin')

@section('header', 'مدیریت زیرساخت')

@push('head')
<style>
.infra-stat{position:relative;overflow:hidden;border-radius:1rem;padding:1.25rem 1.5rem;color:#fff;text-decoration:none;display:block;transition:all .3s;border:1px solid rgba(255,255,255,0.12)}
.infra-stat:hover{transform:translateY(-4px);box-shadow:0 20px 48px rgba(15,23,42,0.2)}
.infra-stat--blue{background:linear-gradient(135deg,#2563eb,#1e3a8a)}
.infra-stat--green{background:linear-gradient(135deg,#059669,#064e3b)}
.infra-stat--red{background:linear-gradient(135deg,#dc2626,#7f1d1d)}
.infra-stat--amber{background:linear-gradient(135deg,#d97706,#451a03)}
.infra-stat--violet{background:linear-gradient(135deg,#7c3aed,#2e1065)}
.infra-stat--sky{background:linear-gradient(135deg,#0284c7,#082f49)}
.infra-stat__label{font-size:.8rem;font-weight:500;opacity:.85;margin-bottom:.4rem}
.infra-stat__value{font-size:2rem;font-weight:800;line-height:1}
.infra-stat__sub{font-size:.75rem;opacity:.7;margin-top:.4rem}
.infra-card{background:#fff;border-radius:1rem;border:1px solid #e2e8f0;box-shadow:0 2px 12px rgba(15,23,42,0.05);padding:1.25rem 1.5rem}
.infra-section-btn{display:flex;align-items:center;gap:1rem;padding:1rem 1.25rem;border-radius:.875rem;border:1px solid #e2e8f0;background:#fff;text-decoration:none;color:#374151;transition:all .2s;box-shadow:0 1px 4px rgba(15,23,42,0.04)}
.infra-section-btn:hover{border-color:#6366f1;background:#f5f3ff;color:#4f46e5;transform:translateX(-2px);box-shadow:0 4px 16px rgba(99,102,241,0.15)}
.infra-section-btn__icon{width:2.75rem;height:2.75rem;border-radius:.75rem;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.alert-row{display:flex;align-items:center;gap:.75rem;padding:.75rem 1rem;border-radius:.75rem;margin-bottom:.5rem;font-size:.875rem}
.alert-row--red{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
.alert-row--amber{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.alert-row--blue{background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe}
.infra-tab-btn{padding:.55rem .9rem;font-size:.8125rem;font-weight:500;border-radius:.625rem;color:#475569;white-space:nowrap;transition:all .15s ease;border:1px solid transparent;background:transparent}
.infra-tab-btn:hover{background:#f1f5f9;color:#1e293b}
.infra-tab-btn.is-active{background:#4f46e5;color:#fff;font-weight:600;box-shadow:0 2px 8px rgba(79,70,229,.25)}
</style>
@endpush

@section('content')
@php
    $infraTabs = [
        ['slug' => 'overview',            'label' => 'نمای کلی',          'url' => route('admin.infrastructure.overview')],
        ['slug' => 'servers',             'label' => 'سرورها',            'url' => route('admin.infrastructure.servers.index')],
        ['slug' => 'domains',             'label' => 'دامنه‌ها',          'url' => route('admin.infrastructure.domains.index')],
        ['slug' => 'hosting',             'label' => 'هاستینگ',           'url' => route('admin.infrastructure.hosting.index')],
        ['slug' => 'storage',             'label' => 'فضای ذخیره‌سازی',   'url' => route('admin.infrastructure.storage.index')],
        ['slug' => 'databases',           'label' => 'دیتابیس‌ها',        'url' => route('admin.infrastructure.databases.index')],
        ['slug' => 'site-resources',      'label' => 'منابع سایت‌ها و پاکسازی', 'url' => route('admin.infrastructure.site-resources.index')],
        ['slug' => 'sms',                 'label' => 'آمار پیامک',        'url' => route('admin.infrastructure.sms')],
        ['slug' => 'remote-agents',       'label' => 'Remote Agents',     'url' => route('admin.infrastructure.remote-agents.index')],
        ['slug' => 'monitoring',          'label' => 'مرکز سلامت',        'url' => route('admin.infrastructure.monitoring.index')],
        ['slug' => 'customer-deployment', 'label' => 'استقرار مشتریان',   'url' => route('admin.infrastructure.customer-deployment.dashboard')],
        ['slug' => 'auth-center',         'label' => 'مرکز احراز هویت',   'url' => route('admin.infrastructure.auth-center.index')],
        ['slug' => 'dns-provider',        'label' => 'DNS آروان',         'url' => route('admin.infrastructure.dns-provider.index')],
        ['slug' => 'recovery-repository', 'label' => 'خزانه بازیابی',     'url' => route('admin.infrastructure.recovery-repository.index')],
        ['slug' => 'disk-cleanup',      'label' => 'پاک‌سازی دیسک',     'url' => route('admin.infrastructure.disk-cleanup.index')],
    ];
@endphp

@include('admin.infrastructure.partials.crud-modal-js')

<div id="infra-tabs-root"
     x-data="infraTabsWorkspace(
        @js($infraTabs),
        @js($liveSnapshot ?? []),
        @js(route('admin.infrastructure.live-snapshot')),
        @js([
            'audit'   => route('admin.infrastructure.server-disk-audit'),
            'cleanup' => route('admin.infrastructure.server-disk-cleanup'),
        ])
     )"
     x-init="init()"
     data-testid="infra-tabs-root">

    <div id="infra-tab-head" class="hidden"></div>

    {{-- Tab Bar --}}
    <div class="bg-white border border-gray-200 rounded-xl p-2 mb-5 shadow-sm overflow-x-auto">
        <div class="flex items-center gap-1 min-w-max" role="tablist" aria-label="بخش‌های زیرساخت">
            <template x-for="t in tabs" :key="t.slug">
                <button type="button"
                        role="tab"
                        :aria-selected="activeTab === t.slug"
                        :data-tab="t.slug"
                        @click="switchTab(t.slug)"
                        :class="activeTab === t.slug ? 'infra-tab-btn is-active' : 'infra-tab-btn'"
                        x-text="t.label"></button>
            </template>
        </div>
    </div>

    {{-- Inline Flash & Validation Feedback inside active tab --}}
    <template x-if="flashSuccess">
        <div class="alert alert-success flex items-center justify-between gap-2 mb-4">
            <span x-text="flashSuccess"></span>
            <button type="button" @click="flashSuccess = ''" class="text-xs underline">بستن</button>
        </div>
    </template>
    <template x-if="flashError">
        <div class="alert alert-danger flex items-center justify-between gap-2 mb-4">
            <span x-text="flashError"></span>
            <button type="button" @click="flashError = ''" class="text-xs underline">بستن</button>
        </div>
    </template>
    <template x-if="validationErrors.length">
        <div class="alert alert-danger mb-4">
            <ul class="list-disc list-inside text-right mb-0 text-sm">
                <template x-for="(err, idx) in validationErrors" :key="idx">
                    <li x-text="err"></li>
                </template>
            </ul>
        </div>
    </template>

    {{-- Overview Tab (Server-rendered default) --}}
    <div x-show="activeTab === 'overview'">

{{-- Header --}}
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">زیرساخت پلتفرم</h1>
        <p class="text-gray-500 text-sm mt-1">نمای کلی و برخط از سرورها، دامنه‌ها، SSL، منابع سایت‌ها و ایجنت‌ها</p>
    </div>
    <div class="flex items-center gap-2">
        <button type="button" @click="refreshLive(true)" :disabled="liveLoading"
                class="px-3 py-2 text-xs font-medium rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-emerald-500" :class="liveLoading && 'animate-ping'"></span>
            <span x-text="liveLoading ? 'در حال بروزرسانی...' : 'همگام‌سازی برخط'"></span>
        </button>
        <a href="{{ route('admin.infrastructure.site-resources.index') }}"
           @click.prevent="switchTab('site-resources')"
           class="px-3 py-2 text-xs font-medium rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100">
            منابع سایت‌ها و پاک‌سازی
        </a>
        <a href="{{ route('admin.infrastructure.servers.create') }}"
           @click.prevent="openTabUrl('servers', '{{ route('admin.infrastructure.servers.create') }}')"
           class="btn btn-primary text-sm">
            <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            افزودن سرور
        </a>
    </div>
</div>

{{-- Live Hardware & SSL Strip --}}
<div class="infra-card mb-6 bg-slate-900 text-white border-slate-800">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div class="text-sm font-bold flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
            <span>وضعیت سخت‌افزار و سلامت شبکه (بروزرسانی خودکار هر ۲۵ ثانیه)</span>
        </div>
        <div class="text-xs text-slate-400">
            <span x-show="live.uptime">آپتایم: <span class="text-slate-200" x-text="live.uptime"></span> • </span>
            آخرین نمونه: <span class="text-slate-200 font-mono" dir="ltr" x-text="live.metrics?.collected_at ? new Date(live.metrics.collected_at).toLocaleTimeString('fa-IR') : '—'"></span>
        </div>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
        <div class="bg-slate-800/80 rounded-lg p-3">
            <div class="text-slate-400">مصرف CPU</div>
            <div class="text-lg font-bold mt-1" x-text="live.metrics?.cpu_percent !== null && live.metrics?.cpu_percent !== undefined ? live.metrics.cpu_percent + '%' : (live.metrics?.cpu_load_1m ?? '—')"></div>
            <div class="text-[11px] text-slate-400" x-text="live.metrics?.cpu_cores ? live.metrics.cpu_cores + ' هسته' : 'بار سیستم'"></div>
        </div>
        <div class="bg-slate-800/80 rounded-lg p-3">
            <div class="text-slate-400">حافظه RAM</div>
            <div class="text-lg font-bold mt-1" x-text="live.metrics?.ram_percent !== null && live.metrics?.ram_percent !== undefined ? live.metrics.ram_percent + '%' : '—'"></div>
            <div class="text-[11px] text-slate-400" x-text="formatBytes(live.metrics?.ram_used_bytes) + ' / ' + formatBytes(live.metrics?.ram_total_bytes)"></div>
        </div>
        <div class="bg-slate-800/80 rounded-lg p-3">
            <div class="text-slate-400">فضای دیسک میزبان</div>
            <div class="text-lg font-bold mt-1" x-text="live.metrics?.disk_percent !== null && live.metrics?.disk_percent !== undefined ? live.metrics.disk_percent + '%' : '—'"></div>
            <div class="text-[11px] text-slate-400" x-text="'آزاد: ' + formatBytes(live.metrics?.disk_free_bytes)"></div>
        </div>
        <div class="bg-slate-800/80 rounded-lg p-3">
            <div class="text-slate-400">گواهی‌های SSL معتبر</div>
            <div class="text-lg font-bold text-emerald-400 mt-1" x-text="live.counters?.ssl_valid ?? {{ $domains }}"></div>
            <div class="text-[11px] text-slate-400" x-text="'در حال انقضا: ' + (live.counters?.ssl_expiring ?? {{ $sslExpiring }})"></div>
        </div>
        <div class="bg-slate-800/80 rounded-lg p-3">
            <div class="text-slate-400">سرورهای آنلاین</div>
            <div class="text-lg font-bold text-sky-400 mt-1" x-text="(live.counters?.online_servers ?? {{ $onlineServers }}) + ' / ' + (live.counters?.servers ?? {{ $servers }})"></div>
            <div class="text-[11px] text-slate-400" x-text="'دامنه‌های فعال: ' + (live.counters?.domains ?? {{ $domains }})"></div>
        </div>
    </div>
</div>

{{-- Comprehensive Server-Wide Disk Audit & Cleanup Card (Section 3) --}}
<div class="infra-card mb-6 border-indigo-200/80" data-testid="server-disk-audit-panel">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
        <div>
            <h3 class="font-bold text-slate-900 text-base flex items-center gap-2">
                <i class="fa-solid fa-hard-drive text-indigo-600"></i>
                <span>ممیزی و پاک‌سازی جامع فضای دیسک سرور</span>
            </h3>
            <p class="text-xs text-slate-500 mt-1">
                اسکن کل دیسک سرور (آرتیفکت‌ها و ریلیزهای قدیمی، لاگ‌ها و ژورنال، کش‌ها، فایل‌های موقت) و پاک‌سازی امن با محافظت از هسته و دیتابیس‌ها
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    @click.prevent="runServerDiskAudit()"
                    :disabled="serverDiskAuditLoading || serverDiskCleaning"
                    class="px-3.5 py-2 text-xs font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50 flex items-center gap-1.5 cursor-pointer">
                <i class="fa-solid fa-magnifying-glass-chart" :class="serverDiskAuditLoading && 'animate-spin'"></i>
                <span x-text="serverDiskAuditLoading ? 'در حال اسکن دیسک سرور...' : 'اسکن و آنالیز دیسک سرور'"></span>
            </button>
            <button type="button"
                    x-show="serverDiskAudit && serverDiskAudit.categories?.length"
                    x-cloak
                    @click.prevent="openServerDiskConfirm()"
                    :disabled="serverDiskCleaning || (selectedServerDiskCategories.length === 0 && selectedServerDiskPaths.length === 0)"
                    class="px-3.5 py-2 text-xs font-semibold rounded-lg bg-red-600 text-white hover:bg-red-700 disabled:opacity-50 flex items-center gap-1.5 cursor-pointer">
                <i class="fa-solid fa-broom"></i>
                <span x-text="serverDiskCleaning ? 'در حال پاک‌سازی...' : 'پاک‌سازی موارد انتخاب‌شده'"></span>
            </button>
        </div>
    </div>

    {{-- Live Server Disk Bar --}}
    <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 mb-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs mb-1.5">
            <span class="font-semibold text-slate-700">
                وضعیت فعلی دیسک (<span class="font-mono" dir="ltr" x-text="serverDiskAudit?.disk?.device || '/dev/vda1'"></span>):
                <span class="font-bold text-slate-900" x-text="(live.metrics?.disk_percent ?? serverDiskAudit?.disk?.used_percent ?? 0) + '%'"></span>
            </span>
            <span class="text-slate-600">
                آزاد: <span class="font-semibold text-emerald-700" x-text="formatBytes(live.metrics?.disk_free_bytes ?? serverDiskAudit?.disk?.free_bytes)"></span>
                از <span x-text="formatBytes(live.metrics?.disk_total_bytes ?? serverDiskAudit?.disk?.total_bytes)"></span>
            </span>
        </div>
        <div class="w-full h-2.5 bg-slate-200 rounded-full overflow-hidden">
            <div class="h-full rounded-full transition-all duration-500"
                 :class="(live.metrics?.disk_percent ?? 0) >= 85 ? 'bg-red-500' : ((live.metrics?.disk_percent ?? 0) >= 75 ? 'bg-amber-500' : 'bg-emerald-500')"
                 :style="'width: ' + Math.min(100, Number(live.metrics?.disk_percent ?? serverDiskAudit?.disk?.used_percent ?? 0)) + '%'"></div>
        </div>
    </div>

    {{-- Feedback banner --}}
    <template x-if="serverDiskNotice.message">
        <div :class="serverDiskNotice.type === 'error' ? 'bg-red-50 border-red-200 text-red-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800'"
             class="border rounded-xl px-4 py-2.5 text-xs mb-4 flex items-center justify-between gap-2">
            <span x-text="serverDiskNotice.message"></span>
            <button type="button" @click="serverDiskNotice.message = ''" class="underline opacity-75">بستن</button>
        </div>
    </template>

    {{-- Audit Results Categories --}}
    <template x-if="serverDiskAudit">
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 bg-emerald-50 border border-emerald-200 rounded-xl px-3.5 py-2.5 text-xs text-emerald-900">
                <div>
                    <i class="fa-solid fa-shield-halved ml-1"></i>
                    <span x-text="serverDiskAudit.protected_notice"></span>
                </div>
                <div class="font-bold">
                    مجموع قابل آزادسازی: <span x-text="serverDiskAudit.total_reclaimable_human"></span>
                </div>
            </div>

            <template x-if="serverDiskAudit.customer_packages_retention">
                <div class="flex flex-wrap items-center justify-between gap-2 bg-indigo-50/70 border border-indigo-200 rounded-xl px-3.5 py-2 text-xs text-indigo-900">
                    <div>
                        <i class="fa-solid fa-box-archive ml-1"></i>
                        <span>سیاست نگهداری بسته‌های آپدیت مشتری:</span>
                        <strong x-text="'نگهداری ' + serverDiskAudit.customer_packages_retention.keep_count + ' نسخه آخر + بسته فعال'"></strong>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 font-medium">
                        <span x-text="'کل بسته‌ها: ' + serverDiskAudit.customer_packages_retention.total_packages"></span>
                        <span x-text="'نگهداری‌شده: ' + serverDiskAudit.customer_packages_retention.kept_count"></span>
                        <span x-text="'محافظت‌شده: ' + serverDiskAudit.customer_packages_retention.protected_count"></span>
                        <span x-text="'قابل پاک‌سازی: ' + serverDiskAudit.customer_packages_retention.prunable_count"></span>
                    </div>
                </div>
            </template>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <template x-for="cat in serverDiskAudit.categories" :key="cat.key">
                    <div class="border border-slate-200 rounded-xl p-3.5 bg-white hover:border-indigo-200 transition-colors">
                        <div class="flex items-start justify-between gap-2">
                            <label class="flex items-start gap-2.5 cursor-pointer flex-1">
                                <input type="checkbox"
                                       :value="cat.key"
                                       :checked="selectedServerDiskCategories.includes(cat.key)"
                                       @change="toggleServerDiskCategory(cat)"
                                       class="mt-1 rounded border-slate-300 text-indigo-600">
                                <div>
                                    <div class="font-bold text-slate-800 text-sm" x-text="cat.label"></div>
                                    <div class="text-xs text-slate-500 mt-0.5" x-text="cat.description"></div>
                                </div>
                            </label>
                            <div class="text-left shrink-0">
                                <div class="font-bold text-sm text-indigo-700" x-text="cat.total_human"></div>
                                <div class="text-[11px] text-slate-400" x-text="cat.file_count + ' فایل'"></div>
                            </div>
                        </div>

                        <div class="mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                            <span class="px-2 py-0.5 rounded-full text-[11px]"
                                  :class="cat.safety === 'safe' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                  x-text="cat.safety === 'safe' ? 'حذف ایمن' : 'نیازمند بررسی'"></span>
                            <button type="button"
                                    x-show="cat.items?.length"
                                    @click.prevent="expandedDiskCategory = expandedDiskCategory === cat.key ? null : cat.key"
                                    class="text-indigo-600 hover:underline text-xs cursor-pointer">
                                <span x-text="expandedDiskCategory === cat.key ? 'بستن مسیرها' : ('مشاهده ' + (cat.items?.length || 0) + ' مورد')"></span>
                            </button>
                        </div>

                        <div x-show="expandedDiskCategory === cat.key" x-cloak class="mt-2 max-h-40 overflow-y-auto space-y-1 bg-slate-50 rounded-lg p-2">
                            <template x-for="item in (cat.items || [])" :key="item.id">
                                <label class="flex items-center justify-between gap-2 text-[11px] py-1 border-b border-slate-200/60 last:border-0 cursor-pointer">
                                    <span class="flex items-center gap-1.5 min-w-0">
                                        <input type="checkbox"
                                               :value="item.path"
                                               x-model="selectedServerDiskPaths"
                                               class="rounded border-slate-300 text-indigo-600">
                                        <span class="font-mono text-slate-700 truncate" dir="ltr" :title="item.path" x-text="item.path"></span>
                                    </span>
                                    <span class="font-semibold text-slate-600 whitespace-nowrap" x-text="item.size_human"></span>
                                </label>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </template>

    {{-- Confirmation Modal --}}
    <div x-show="serverDiskConfirmOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4"
         @keydown.escape.window="serverDiskConfirmOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-5 space-y-4" @click.stop>
            <h4 class="font-bold text-slate-900 text-base flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-amber-500"></i>
                <span>تایید پاک‌سازی جامع دیسک سرور</span>
            </h4>
            <p class="text-xs text-slate-600 leading-relaxed">
                آیا مطمئن هستید که می‌خواهید <strong x-text="selectedServerDiskCategories.length"></strong> دسته
                (و <strong x-text="selectedServerDiskPaths.length"></strong> مسیر اختصاصی) انتخاب‌شده را از دیسک سرور حذف کنید؟
                فایل‌های هسته، دیتابیس‌ها، <code class="text-slate-800">.env</code> و رسانه‌های فعال دست‌نخورده می‌مانند.
            </p>
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" @click="serverDiskConfirmOpen = false" class="px-4 py-2 text-xs rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer">انصراف</button>
                <button type="button" @click="executeServerDiskCleanup()" :disabled="serverDiskCleaning"
                        class="px-4 py-2 text-xs font-semibold rounded-lg bg-red-600 text-white hover:bg-red-700 disabled:opacity-50 cursor-pointer">
                    <span x-text="serverDiskCleaning ? 'در حال پاک‌سازی...' : 'تایید و پاک‌سازی نهایی'"></span>
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Alert Banner --}}
@if($expiringDomains > 0 || $expiredDomains > 0 || $sslExpiring > 0 || $offlineServers > 0)
<div class="infra-card mb-6">
    <h3 class="font-bold text-gray-800 mb-3 flex items-center gap-2">
        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
        هشدارها و موارد نیازمند توجه
    </h3>
    @if($offlineServers > 0)
    <div class="alert-row alert-row--red">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        <span>{{ $offlineServers }} سرور آفلاین شناسایی شد</span>
        <a href="{{ route('admin.infrastructure.servers.index', ['status' => 'offline']) }}" class="mr-auto text-xs underline">مشاهده</a>
    </div>
    @endif
    @if($expiredDomains > 0)
    <div class="alert-row alert-row--red">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2"/></svg>
        <span>{{ $expiredDomains }} دامنه منقضی شده است</span>
        <a href="{{ route('admin.infrastructure.domains.index') }}" class="mr-auto text-xs underline">مشاهده</a>
    </div>
    @endif
    @if($expiringDomains > 0)
    <div class="alert-row alert-row--amber">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span>{{ $expiringDomains }} دامنه در ۳۰ روز آینده منقضی می‌شود</span>
        <a href="{{ route('admin.infrastructure.domains.index', ['expiring' => 1]) }}" class="mr-auto text-xs underline">مشاهده</a>
    </div>
    @endif
    @if($sslExpiring > 0)
    <div class="alert-row alert-row--amber">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
        <span>{{ $sslExpiring }} گواهی SSL در ۱۴ روز آینده منقضی می‌شود</span>
        <a href="{{ route('admin.infrastructure.domains.index', ['ssl_expiring' => 1]) }}" class="mr-auto text-xs underline">مشاهده</a>
    </div>
    @endif
</div>
@endif

{{-- Stats Grid --}}
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 mb-8">
    <a href="{{ route('admin.infrastructure.servers.index') }}" @click.prevent="switchTab('servers')" class="infra-stat infra-stat--blue">
        <div class="infra-stat__label">سرورها</div>
        <div class="infra-stat__value" x-text="live.counters?.servers ?? {{ $servers }}"></div>
        <div class="infra-stat__sub"><span x-text="live.counters?.online_servers ?? {{ $onlineServers }}"></span> آنلاین</div>
    </a>
    <a href="{{ route('admin.infrastructure.domains.index') }}" @click.prevent="switchTab('domains')" class="infra-stat infra-stat--violet">
        <div class="infra-stat__label">دامنه‌ها</div>
        <div class="infra-stat__value" x-text="live.counters?.domains ?? {{ $domains }}"></div>
        <div class="infra-stat__sub"><span x-text="live.counters?.expiring_domains ?? {{ $expiringDomains }}"></span> رو به انقضا</div>
    </a>
    <a href="{{ route('admin.infrastructure.domains.index', ['ssl_expiring' => 1]) }}" @click.prevent="openTabUrl('domains', '{{ route('admin.infrastructure.domains.index', ['ssl_expiring' => 1]) }}')" class="infra-stat {{ $sslExpiring > 0 ? 'infra-stat--amber' : 'infra-stat--green' }}">
        <div class="infra-stat__label">SSL</div>
        <div class="infra-stat__value" x-text="live.counters?.ssl_expiring ?? {{ $sslExpiring }}"></div>
        <div class="infra-stat__sub">رو به انقضا</div>
    </a>
    <a href="{{ route('admin.infrastructure.hosting.index') }}" @click.prevent="switchTab('hosting')" class="infra-stat infra-stat--sky">
        <div class="infra-stat__label">هاستینگ</div>
        <div class="infra-stat__value">—</div>
        <div class="infra-stat__sub">مشاهده جزئیات</div>
    </a>
    <a href="{{ route('admin.infrastructure.storage.index') }}" @click.prevent="switchTab('storage')" class="infra-stat infra-stat--green">
        <div class="infra-stat__label">استوریج</div>
        <div class="infra-stat__value">{{ \App\Helpers\NumberHelper::formatFa($storageProviders) }}</div>
        <div class="infra-stat__sub">سرویس فعال</div>
    </a>
    <a href="{{ route('admin.infrastructure.databases.index') }}" @click.prevent="switchTab('databases')" class="infra-stat infra-stat--red">
        <div class="infra-stat__label">دیتابیس</div>
        <div class="infra-stat__value">{{ \App\Helpers\NumberHelper::formatFa($dbServers) }}</div>
        <div class="infra-stat__sub">سرور فعال</div>
    </a>
</div>

{{-- Navigation Cards --}}
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">

    <a href="{{ route('admin.infrastructure.servers.index') }}" @click.prevent="switchTab('servers')" class="infra-section-btn">
        <div class="infra-section-btn__icon bg-blue-50">
            <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">مدیریت سرورها</div>
            <div class="text-xs text-gray-500 mt-0.5">نقش، IP، وضعیت، منابع</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

    <a href="{{ route('admin.infrastructure.domains.index') }}" @click.prevent="switchTab('domains')" class="infra-section-btn">
        <div class="infra-section-btn__icon bg-violet-50">
            <svg class="w-6 h-6 text-violet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">مدیریت دامنه‌ها</div>
            <div class="text-xs text-gray-500 mt-0.5">SSL، ثبت‌کننده، انقضا، DNS</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

    <a href="{{ route('admin.infrastructure.hosting.index') }}" @click.prevent="switchTab('hosting')" class="infra-section-btn">
        <div class="infra-section-btn__icon bg-sky-50">
            <svg class="w-6 h-6 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">مدیریت هاستینگ</div>
            <div class="text-xs text-gray-500 mt-0.5">پروایدر، تجدید، منابع</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

    <a href="{{ route('admin.infrastructure.storage.index') }}" @click.prevent="switchTab('storage')" class="infra-section-btn">
        <div class="infra-section-btn__icon bg-emerald-50">
            <svg class="w-6 h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">مدیریت استوریج</div>
            <div class="text-xs text-gray-500 mt-0.5">ظرفیت، مصرف، رشد</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

    <a href="{{ route('admin.infrastructure.databases.index') }}" @click.prevent="switchTab('databases')" class="infra-section-btn">
        <div class="infra-section-btn__icon bg-rose-50">
            <svg class="w-6 h-6 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">مدیریت دیتابیس</div>
            <div class="text-xs text-gray-500 mt-0.5">نسخه، اندازه، پشتیبان‌گیری</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

    <a href="{{ route('admin.infrastructure.sms') }}" @click.prevent="switchTab('sms')" class="infra-section-btn">
        <div class="infra-section-btn__icon bg-sky-50">
            <svg class="w-6 h-6 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">آمار پیامک</div>
            <div class="text-xs text-gray-500 mt-0.5">نرخ موفقیت، failover، لاگ‌ها</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

    <a href="{{ route('admin.infrastructure.remote-agents.index') }}" @click.prevent="switchTab('remote-agents')" class="infra-section-btn">
        <div class="infra-section-btn__icon" style="background:#f5f3ff">
            <svg class="w-6 h-6" style="color:#7c3aed" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">Remote Agents</div>
            <div class="text-xs text-gray-500 mt-0.5">اجرای command روی سرورهای مشتری</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

    <a href="{{ route('admin.infrastructure.site-resources.index') }}" @click.prevent="switchTab('site-resources')" class="infra-section-btn">
        <div class="infra-section-btn__icon bg-amber-50">
            <svg class="w-6 h-6 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2z"/>
            </svg>
        </div>
        <div>
            <div class="font-semibold text-sm">منابع سایت‌ها و پاک‌سازی ایجنت</div>
            <div class="text-xs text-gray-500 mt-0.5">سهمیه CPU/RAM/دیسک/DB و ممیزی فایل‌ها</div>
        </div>
        <svg class="w-4 h-4 text-gray-400 mr-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    </a>

</div>

{{-- Recent Servers + Critical Domains --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

    <div class="infra-card">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-gray-800">آخرین سرورها</h3>
            <a href="{{ route('admin.infrastructure.servers.index') }}" class="text-xs text-indigo-600 hover:underline">همه سرورها</a>
        </div>
        @forelse($recentServers as $server)
        <div class="flex items-center justify-between py-2 border-b border-gray-100 last:border-0">
            <div class="flex items-center gap-2">
                <span class="inline-block w-2 h-2 rounded-full {{ $server->status === 'online' ? 'bg-green-500' : ($server->status === 'offline' ? 'bg-red-500' : 'bg-yellow-500') }}"></span>
                <div>
                    <div class="text-sm font-medium text-gray-800">{{ $server->name }}</div>
                    <div class="text-xs text-gray-400">{{ $server->ip_address ?? '—' }}</div>
                </div>
            </div>
            <div class="text-xs text-gray-500">{{ $server->roles_label ?: '—' }}</div>
        </div>
        @empty
        <p class="text-sm text-gray-400 text-center py-4">هنوز سروری ثبت نشده است.</p>
        @endforelse
    </div>

    <div class="infra-card">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-gray-800">دامنه‌های در معرض خطر</h3>
            <a href="{{ route('admin.infrastructure.domains.index', ['expiring' => 1]) }}" class="text-xs text-indigo-600 hover:underline">همه</a>
        </div>
        @forelse($criticalDomains as $domain)
        <div class="flex items-center justify-between py-2 border-b border-gray-100 last:border-0">
            <div class="text-sm font-medium text-gray-800">{{ $domain->domain }}</div>
            <div class="text-xs {{ $domain->days_until_expiry < 0 ? 'text-red-600 font-bold' : ($domain->days_until_expiry <= 7 ? 'text-red-500' : 'text-amber-600') }}">
                @if($domain->days_until_expiry < 0)
                    منقضی شده
                @else
                    {{ \App\Helpers\NumberHelper::formatFa($domain->days_until_expiry) }} روز مانده
                @endif
            </div>
        </div>
        @empty
        <p class="text-sm text-gray-400 text-center py-4">هیچ دامنه‌ای در معرض انقضا نیست.</p>
        @endforelse
    </div>

</div>

    </div> {{-- end overview tab --}}

    {{-- Lazy AJAX Tab Panel --}}
    <div x-show="activeTab !== 'overview'" x-cloak>
        <div x-show="loading" class="infra-card flex items-center justify-center py-12 text-sm text-gray-500 gap-2">
            <svg class="w-5 h-5 animate-spin text-indigo-600" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            <span>در حال بارگذاری بخش...</span>
        </div>
        <div id="infra-tab-panel"
             x-show="!loading"
             @click="handlePanelClick($event)"
             @submit="handlePanelSubmit($event)">
        </div>
    </div>
</div>

<script>
function infraTabsWorkspace(tabs, initialLive, liveSnapshotUrl, serverDiskUrls) {
    return {
        tabs: tabs,
        activeTab: 'overview',
        loading: false,
        liveLoading: false,
        live: initialLive || { metrics: {}, counters: {}, agents: [], site_health: [] },
        liveTimer: null,
        liveAbort: null,
        cache: {},
        flashSuccess: '',
        flashError: '',
        validationErrors: [],
        csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',
        serverDiskUrls: serverDiskUrls || {},
        serverDiskAuditLoading: false,
        serverDiskCleaning: false,
        serverDiskAudit: null,
        selectedServerDiskCategories: [],
        selectedServerDiskPaths: [],
        expandedDiskCategory: null,
        serverDiskConfirmOpen: false,
        serverDiskNotice: { type: 'success', message: '' },

        init() {
            const fromHash = this.parseHash();
            if (fromHash && fromHash !== 'overview') {
                this.switchTab(fromHash, false);
            }
            window.addEventListener('hashchange', () => {
                const next = this.parseHash() || 'overview';
                if (next !== this.activeTab) {
                    this.switchTab(next, false);
                }
            });
            window.addEventListener('infra:tab-refresh', (ev) => {
                if (ev?.detail?.message) {
                    this.flashSuccess = ev.detail.message;
                }
                const slug = ev?.detail?.slug || this.activeTab;
                if (slug && slug !== 'overview') {
                    delete this.cache[slug];
                    const tab = this.tabs.find(t => t.slug === slug);
                    if (tab) {
                        this.loadUrl(tab.url, slug, true);
                    }
                }
                this.refreshLive(false);
            });

            if (liveSnapshotUrl) {
                this.liveTimer = setInterval(() => {
                    if (document.visibilityState === 'visible' && this.activeTab === 'overview') {
                        this.refreshLive(false);
                    }
                }, 25000);
            }
        },

        async refreshLive(fresh = false) {
            if (!liveSnapshotUrl || this.liveLoading) return;
            if (this.liveAbort) {
                try { this.liveAbort.abort(); } catch (_) {}
            }
            this.liveAbort = new AbortController();
            this.liveLoading = true;
            try {
                const url = fresh ? (liveSnapshotUrl + '?fresh=1') : liveSnapshotUrl;
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: this.liveAbort.signal,
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data && data.metrics) {
                        this.live = data;
                    }
                }
            } catch (_) {
                // Silent fail on aborted/transient polls so UI never blocks
            } finally {
                this.liveLoading = false;
            }
        },

        formatBytes(bytes) {
            if (bytes === null || bytes === undefined) return '—';
            const n = Number(bytes);
            if (!Number.isFinite(n) || n <= 0) return '0 B';
            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
            let i = 0;
            let v = n;
            while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
            return (v >= 10 || i === 0 ? v.toFixed(0) : v.toFixed(1)) + ' ' + units[i];
        },

        parseHash() {
            const m = (window.location.hash || '').match(/tab=([a-z0-9-]+)/i);
            const slug = m ? m[1] : null;
            return this.tabs.some(t => t.slug === slug) ? slug : null;
        },

        switchTab(slug, updateHash = true) {
            const tab = this.tabs.find(t => t.slug === slug);
            if (!tab) return;
            this.activeTab = slug;
            this.validationErrors = [];
            if (updateHash) {
                window.location.hash = 'tab=' + slug;
            }
            if (slug === 'overview') {
                this.refreshLive(false);
                return;
            }

            if (this.cache[slug]) {
                this.renderPanel(this.cache[slug]);
                return;
            }
            this.loadUrl(tab.url, slug, true);
        },

        openTabUrl(slug, url) {
            this.activeTab = slug;
            this.validationErrors = [];
            window.location.hash = 'tab=' + slug;
            this.loadUrl(url, slug, false);
        },

        async loadUrl(url, slug, storeCache = true) {
            this.loading = true;
            try {
                const res = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Infra-Tab': '1', 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                const ct = res.headers.get('content-type') || '';
                const tab = this.tabs.find(t => t.slug === slug);
                const isRootTabUrl = tab && (url === tab.url || url.split('?')[0] === tab.url.split('?')[0]);

                if (ct.includes('application/json')) {
                    const data = await res.json();
                    if (data.html !== undefined) {
                        if (data.html.includes('data-testid="infra-tabs-root"')) {
                            this.switchTab('overview', false);
                            return;
                        }
                        if (storeCache && isRootTabUrl) {
                            this.cache[slug] = { html: data.html, head: data.head || '', scripts: data.scripts || '' };
                        }
                        this.renderPanel({ html: data.html, head: data.head || '', scripts: data.scripts || '' });
                    }
                } else {
                    const html = await res.text();
                    if (html.includes('data-testid="infra-tabs-root"')) {
                        this.switchTab('overview', false);
                        return;
                    }
                    if (storeCache && isRootTabUrl) {
                        this.cache[slug] = { html, head: '', scripts: '' };
                    }
                    this.renderPanel({ html, head: '', scripts: '' });
                }
            } catch (e) {
                this.flashError = 'خطا در بارگذاری محتوای تب.';
            } finally {
                this.loading = false;
            }
        },

        renderPanel(payload) {
            const panel = document.getElementById('infra-tab-panel');
            const headBox = document.getElementById('infra-tab-head');
            if (!panel) return;

            const html = typeof payload === 'string' ? payload : (payload?.html || '');
            const head = typeof payload === 'object' ? (payload?.head || '') : '';
            const extraScripts = typeof payload === 'object' ? (payload?.scripts || '') : '';

            // Guard against nesting the overview root shell inside itself
            if (html.includes('data-testid="infra-tabs-root"')) {
                return;
            }

            if (window.Alpine && typeof window.Alpine.destroyTree === 'function') {
                try { window.Alpine.destroyTree(panel); } catch (_) {}
            }

            if (headBox) {
                headBox.innerHTML = head;
            }

            panel.innerHTML = html;

            panel.querySelectorAll('script').forEach((oldScript) => {
                const s = document.createElement('script');
                if (oldScript.src) s.src = oldScript.src;
                else s.textContent = oldScript.textContent;
                oldScript.replaceWith(s);
            });

            if (extraScripts && extraScripts.trim() !== '') {
                const tmp = document.createElement('div');
                tmp.innerHTML = extraScripts;
                tmp.querySelectorAll('script').forEach((scr) => {
                    const s = document.createElement('script');
                    if (scr.src) s.src = scr.src;
                    else s.textContent = scr.textContent;
                    panel.appendChild(s);
                });
            }

            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                try { window.Alpine.initTree(panel); } catch (_) {}
            }
        },

        handlePanelClick(e) {
            if (e.defaultPrevented) return;
            const link = e.target.closest('a[href]');
            if (!link) return;
            const href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || link.target === '_blank' || link.hasAttribute('download')) return;
            if (href.includes('/download/') || href.includes('/stream') || href.includes('/progress')) return;
            try {
                const u = new URL(href, window.location.origin);
                if (u.origin === window.location.origin && u.pathname.startsWith('/admin/infrastructure')) {
                    e.preventDefault();
                    this.flashSuccess = '';
                    this.flashError = '';
                    this.validationErrors = [];
                    this.loadUrl(u.toString(), this.activeTab, false);
                }
            } catch (_) {}
        },

        async handlePanelSubmit(e) {
            if (e.defaultPrevented) return;
            const form = e.target.closest('form');
            if (!form) return;
            const action = form.getAttribute('action') || window.location.href;
            const method = (form.getAttribute('method') || 'GET').toUpperCase();
            e.preventDefault();
            this.flashSuccess = '';
            this.flashError = '';
            this.validationErrors = [];

            const headers = {
                'X-Requested-With': 'XMLHttpRequest',
                'X-Infra-Tab': '1',
                'X-CSRF-TOKEN': this.csrfToken,
                'Accept': 'application/json',
            };

            try {
                let res;
                if (method === 'GET') {
                    const qs = new URLSearchParams(new FormData(form)).toString();
                    const sep = action.includes('?') ? '&' : '?';
                    res = await fetch(qs ? action + sep + qs : action, { headers, credentials: 'same-origin' });
                } else {
                    res = await fetch(action, {
                        method: 'POST',
                        headers,
                        body: new FormData(form),
                        credentials: 'same-origin',
                    });
                }

                if (res.status === 422) {
                    const errData = await res.json();
                    const msgs = [];
                    Object.values(errData.errors || {}).forEach((arr) => {
                        if (Array.isArray(arr)) msgs.push(...arr);
                    });
                    this.validationErrors = msgs.length ? msgs : [errData.message || 'لطفاً خطاهای فرم را بررسی کنید.'];
                    return;
                }

                const data = await res.json();
                if (data.flash_success) this.flashSuccess = data.flash_success;
                if (data.flash_error) this.flashError = data.flash_error;

                if (data.html !== undefined) {
                    this.cache[this.activeTab] = { html: data.html, head: data.head || '', scripts: data.scripts || '' };
                    this.renderPanel(this.cache[this.activeTab]);
                } else if (data.redirect_url) {
                    delete this.cache[this.activeTab];
                    await this.loadUrl(data.redirect_url, this.activeTab, true);
                } else if (data.message && !data.flash_success && !data.flash_error) {
                    if (data.ok === false) this.flashError = data.message;
                    else this.flashSuccess = data.message;
                }
            } catch (err) {
                this.flashError = 'خطا در ارسال درخواست. لطفاً دوباره تلاش کنید.';
            }
        },

        async runServerDiskAudit(preserveNotice = false) {
            if (!this.serverDiskUrls?.audit || this.serverDiskAuditLoading) return;
            this.serverDiskAuditLoading = true;
            if (!preserveNotice) {
                this.serverDiskNotice = { type: 'success', message: '' };
            }
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content || this.csrfToken || '';
                const res = await fetch(this.serverDiskUrls.audit, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token,
                    },
                    credentials: 'same-origin',
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok || !data.audit_token) {
                    this.serverDiskNotice = { type: 'error', message: data.message || 'خطا در ممیزی دیسک سرور یا دریافت توکن معتبر.' };
                    return;
                }
                this.serverDiskAudit = data;
                this.selectedServerDiskCategories = (data.categories || [])
                    .filter(c => c.safety === 'safe' && (c.total_bytes || 0) > 0)
                    .map(c => c.key);
                this.selectedServerDiskPaths = [];
                if (data.disk && this.live?.metrics) {
                    this.live.metrics.disk_percent = data.disk.used_percent;
                    this.live.metrics.disk_free_bytes = data.disk.free_bytes;
                    this.live.metrics.disk_total_bytes = data.disk.total_bytes;
                }
            } catch (e) {
                this.serverDiskNotice = { type: 'error', message: 'خطای ارتباط با سرور در اسکن دیسک.' };
            } finally {
                this.serverDiskAuditLoading = false;
            }
        },

        toggleServerDiskCategory(cat) {
            const idx = this.selectedServerDiskCategories.indexOf(cat.key);
            if (idx >= 0) {
                this.selectedServerDiskCategories.splice(idx, 1);
            } else {
                this.selectedServerDiskCategories.push(cat.key);
            }
        },

        openServerDiskConfirm() {
            if (this.selectedServerDiskCategories.length === 0 && this.selectedServerDiskPaths.length === 0) return;
            if (!this.serverDiskAudit?.audit_token) {
                this.serverDiskNotice = { type: 'error', message: 'توکن ممیزی دیسک در دسترس نیست یا مصرف شده است. لطفاً مجدداً «اسکن و آنالیز دیسک سرور» را اجرا کنید.' };
                return;
            }
            this.serverDiskConfirmOpen = true;
        },

        async executeServerDiskCleanup() {
            if (!this.serverDiskUrls?.cleanup || this.serverDiskCleaning) return;
            if (!this.serverDiskAudit?.audit_token) {
                this.serverDiskConfirmOpen = false;
                this.serverDiskNotice = { type: 'error', message: 'توکن ممیزی دیسک در دسترس نیست یا مصرف شده است. لطفاً مجدداً اسکن را اجرا کنید.' };
                return;
            }
            this.serverDiskCleaning = true;
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content || this.csrfToken || '';
                const res = await fetch(this.serverDiskUrls.cleanup, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        audit_token: this.serverDiskAudit.audit_token,
                        selected_categories: this.selectedServerDiskCategories,
                        selected_paths: this.selectedServerDiskPaths,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                this.serverDiskConfirmOpen = false;
                if (!res.ok || !data.ok) {
                    const firstValidationError = data?.errors && typeof data.errors === 'object'
                        ? Object.values(data.errors).flat().find(v => typeof v === 'string' && v.length > 0)
                        : null;
                    if (data.requires_rescan && this.serverDiskAudit) {
                        this.serverDiskAudit.audit_token = null;
                    }
                    this.serverDiskNotice = { type: 'error', message: firstValidationError || data.message || 'خطا در اجرای پاک‌سازی دیسک سرور.' };
                    return;
                }
                this.serverDiskNotice = { type: 'success', message: data.message || 'پاک‌سازی با موفقیت انجام شد.' };
                if (data.disk_after && this.live?.metrics) {
                    this.live.metrics.disk_percent = data.disk_after.used_percent;
                    this.live.metrics.disk_free_bytes = data.disk_after.free_bytes;
                    this.live.metrics.disk_total_bytes = data.disk_after.total_bytes;
                }
                await this.runServerDiskAudit(true);
                this.refreshLive(true);
            } catch (e) {
                this.serverDiskConfirmOpen = false;
                this.serverDiskNotice = { type: 'error', message: 'خطای ارتباطی هنگام پاک‌سازی دیسک سرور.' };
            } finally {
                this.serverDiskCleaning = false;
            }
        },
    };
}
</script>

@endsection
