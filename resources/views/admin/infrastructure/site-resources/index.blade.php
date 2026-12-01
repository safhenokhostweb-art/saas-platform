@extends('layouts.admin')

@section('title', 'مدیریت منابع سخت‌افزاری سایت‌ها و پاک‌سازی ایجنت')

@section('content')
<div dir="rtl"
     x-data="window.infraSiteResourceManager({
        sites: @js($sites),
        search: @js($search),
        indexUrl: @js(route('admin.infrastructure.site-resources.index')),
        quotaUrlTemplate: @js(route('admin.infrastructure.site-resources.quotas.update', ['site' => '__SITE__'])),
        auditUrlTemplate: @js(route('admin.infrastructure.site-resources.audit-files', ['site' => '__SITE__'])),
        cleanupUrlTemplate: @js(route('admin.infrastructure.site-resources.cleanup-files', ['site' => '__SITE__'])),
        csrfToken: @js(csrf_token())
     })"
     class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white border border-slate-200 rounded-xl p-5 shadow-xs">
        <div>
            <h1 class="text-xl font-bold text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-microchip text-indigo-600"></i>
                <span>منابع سخت‌افزاری سایت‌ها و ممیزی ایجنت سرور</span>
            </h1>
            <p class="text-sm text-slate-500 mt-1">
                تنظیم سقف دیسک، CPU، RAM، دیتابیس و پهنای باند هر سایت + ممیزی و پاک‌سازی ایمن فایل‌های بلااستفاده با ایجنت سرور
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative">
                <input type="text"
                       x-model="search"
                       @input.debounce.300ms="applySearch()"
                       placeholder="جستجوی نام یا دامنه سایت..."
                       class="form-control text-sm w-64 pr-3 pl-8">
                <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
            </div>
            <button type="button" @click="reloadMatrix()" :disabled="reloading"
                    class="px-3 py-2 text-xs font-medium rounded-lg border border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 flex items-center gap-1.5">
                <i class="fa-solid fa-rotate" :class="reloading && 'animate-spin'"></i>
                <span>بروزرسانی</span>
            </button>
        </div>
    </div>

    {{-- Alert Banner --}}
    <template x-if="notice.message">
        <div :class="notice.type === 'error'
                ? 'bg-red-50 border-red-200 text-red-800'
                : 'bg-emerald-50 border-emerald-200 text-emerald-800'"
             class="border rounded-xl px-4 py-3 text-sm flex items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <i :class="notice.type === 'error' ? 'fa-solid fa-circle-exclamation' : 'fa-solid fa-circle-check'"></i>
                <span x-text="notice.message"></span>
            </div>
            <button type="button" @click="notice.message = ''" class="text-xs opacity-70 hover:opacity-100">بستن</button>
        </div>
    </template>

    {{-- Summary Strip --}}
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <div class="text-xs text-slate-500">تعداد سایت‌های فعال</div>
            <div class="text-2xl font-bold text-slate-800 mt-1" x-text="filteredSites.length"></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <div class="text-xs text-slate-500">سایت‌های نزدیک یا بیش از سقف دیسک</div>
            <div class="text-2xl font-bold text-amber-600 mt-1" x-text="warningCount"></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <div class="text-xs text-slate-500">سایت‌های متصل به سرور / ایجنت</div>
            <div class="text-2xl font-bold text-indigo-600 mt-1" x-text="connectedCount"></div>
        </div>
        <div class="bg-slate-900 text-white rounded-xl p-4">
            <div class="text-xs text-slate-300">حفاظت مسیرهای حیاتی</div>
            <div class="text-xs font-medium text-emerald-300 mt-1 leading-relaxed">
                فایل‌های هسته، <code class="text-white">.env</code>، دیتابیس و رسانه‌های فعال هرگز پاک‌سازی نمی‌شوند.
            </div>
        </div>
    </div>

    {{-- Sites Resource Matrix Table --}}
    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-right">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 text-xs">
                    <tr>
                        <th class="px-4 py-3 font-semibold">سایت و دامنه</th>
                        <th class="px-4 py-3 font-semibold">سرور / ایجنت</th>
                        <th class="px-4 py-3 font-semibold">مصرف و سهمیه دیسک</th>
                        <th class="px-4 py-3 font-semibold">CPU / RAM / دیتابیس / پهنای باند</th>
                        <th class="px-4 py-3 font-semibold">آخرین پاک‌سازی</th>
                        <th class="px-4 py-3 font-semibold text-left">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="site in filteredSites" :key="site.site_id">
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-4 py-3.5">
                                <div class="font-semibold text-slate-800" x-text="site.title"></div>
                                <div class="text-xs text-slate-500 font-mono" dir="ltr" x-text="site.domain"></div>
                            </td>
                            <td class="px-4 py-3.5 text-xs">
                                <template x-if="site.server_host">
                                    <div>
                                        <div class="font-medium text-slate-700" x-text="site.server_label || site.server_host"></div>
                                        <div class="text-slate-400 font-mono" dir="ltr" x-text="site.server_host"></div>
                                        <template x-if="site.agent">
                                            <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full text-[11px] bg-indigo-50 text-indigo-700">
                                                <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                                                <span x-text="site.agent.name"></span>
                                            </span>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="!site.server_host">
                                    <span class="text-slate-400">بدون نصب ریموت</span>
                                </template>
                            </td>
                            <td class="px-4 py-3.5 min-w-[210px]">
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-medium text-slate-700" x-text="site.usage.disk_human"></span>
                                    <span class="text-slate-500">
                                        از <span x-text="site.limits.disk_soft_mb"></span> MB
                                        <template x-if="site.limits.disk_hard_mb">
                                            <span class="text-slate-400" x-text="'(سخت: ' + site.limits.disk_hard_mb + ' MB)'"></span>
                                        </template>
                                    </span>
                                </div>
                                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full transition-all"
                                         :class="site.usage.disk_percent >= 90 ? 'bg-red-500' : (site.usage.disk_percent >= 75 ? 'bg-amber-500' : 'bg-emerald-500')"
                                         :style="'width: ' + Math.min(100, site.usage.disk_percent) + '%'"></div>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-1" x-text="site.usage.audited_at ? ('آخرین بررسی: ' + site.usage.audited_at) : 'هنوز ممیزی نشده'"></div>
                            </td>
                            <td class="px-4 py-3.5 text-xs text-slate-600 space-y-1">
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700" x-text="site.limits.cpu_cores + ' vCPU'"></span>
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700" x-text="site.limits.ram_mb + ' MB RAM'"></span>
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700" x-text="(site.limits.db_limit_mb ? site.limits.db_limit_mb + ' MB DB' : 'DB نامحدود')"></span>
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700" x-text="site.limits.bandwidth_gb + ' GB BW'"></span>
                                </div>
                                <div class="text-[11px] text-slate-400">
                                    مصرف دیتابیس: <span x-text="site.usage.db_human"></span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-xs">
                                <template x-if="site.last_prune">
                                    <div>
                                        <span class="font-medium text-emerald-700" x-text="site.last_prune.reclaimed_human + ' آزاد شد'"></span>
                                        <div class="text-[11px] text-slate-400" x-text="site.last_prune.items_count + ' فایل • ' + site.last_prune.finished_at"></div>
                                    </div>
                                </template>
                                <template x-if="!site.last_prune">
                                    <span class="text-slate-400">—</span>
                                </template>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button"
                                            @click="openQuotaModal(site)"
                                            class="px-2.5 py-1.5 text-xs font-medium rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 whitespace-nowrap">
                                        <i class="fa-solid fa-sliders ml-1"></i>تنظیم سهمیه
                                    </button>
                                    <button type="button"
                                            @click="runAudit(site)"
                                            :disabled="auditLoading && auditingSite?.site_id === site.site_id"
                                            class="px-2.5 py-1.5 text-xs font-medium rounded-lg border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100 whitespace-nowrap disabled:opacity-50">
                                        <i class="fa-solid fa-broom ml-1"></i>
                                        <span x-text="(auditLoading && auditingSite?.site_id === site.site_id) ? 'در حال ممیزی...' : 'ممیزی فایل‌های بلااستفاده'"></span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>

                    <template x-if="filteredSites.length === 0">
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-400 text-sm">
                                هیچ سایتی با فیلتر فعلی یافت نشد.
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal 1: Per-Site Hardware Quota Editor --}}
    <div x-show="quotaModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4"
         @keydown.escape.window="quotaModalOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-lg overflow-hidden" @click.stop>
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-800">تنظیم سهمیه سخت‌افزاری سایت</h3>
                    <p class="text-xs text-slate-500 mt-0.5" x-text="quotaSite ? (quotaSite.title + ' (' + quotaSite.domain + ')') : ''"></p>
                </div>
                <button type="button" @click="quotaModalOpen = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="saveQuotas()" class="p-5 space-y-4">
                <template x-if="quotaErrors.length">
                    <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-3 text-xs space-y-1">
                        <template x-for="(err, idx) in quotaErrors" :key="idx">
                            <div x-text="err"></div>
                        </template>
                    </div>
                </template>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">حداکثر فضای دیسک نرم (MB)</label>
                        <input type="number" min="128" step="1" required x-model="quotaForm.disk_limit_mb" class="form-control w-full text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">حداکثر فضای دیسک سخت (MB - اختیاری)</label>
                        <input type="number" min="128" step="1" x-model="quotaForm.disk_hard_limit_mb" class="form-control w-full text-sm" placeholder="مثلاً 10240">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">سهمیه هسته پردازنده (CPU Cores)</label>
                        <input type="number" min="0.1" max="256" step="0.1" required x-model="quotaForm.cpu_cores_limit" class="form-control w-full text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">محدودیت حافظه RAM (MB)</label>
                        <input type="number" min="64" step="64" required x-model="quotaForm.ram_limit_mb" class="form-control w-full text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">سقف حجم دیتابیس (MB - اختیاری)</label>
                        <input type="number" min="32" step="32" x-model="quotaForm.db_limit_mb" class="form-control w-full text-sm" placeholder="مثلاً 2048">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">پهنای باند ماهانه (GB)</label>
                        <input type="number" min="1" step="0.5" required x-model="quotaForm.bandwidth_limit_gb" class="form-control w-full text-sm">
                    </div>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-xs text-slate-600">
                    با ذخیره، مقادیر هم در دیتابیس پلتفرم ثبت و هم از طریق ایجنت / درایور سرور روی محیط سایت اعمال می‌شوند.
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="quotaModalOpen = false" class="px-4 py-2 text-xs font-medium rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50">انصراف</button>
                    <button type="submit" :disabled="quotaSaving"
                            class="px-4 py-2 text-xs font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">
                        <span x-text="quotaSaving ? 'در حال ذخیره و همگام‌سازی...' : 'ذخیره و اعمال روی سرور'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal 2: Server Agent Audit & Approved Cleanup --}}
    <div x-show="auditModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4"
         @keydown.escape.window="auditModalOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden" @click.stop>
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-800 flex items-center gap-2">
                        <i class="fa-solid fa-shield-halved text-amber-600"></i>
                        <span>نتایج ممیزی فایل‌های بلااستفاده توسط ایجنت سرور</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5" x-text="auditResult ? (auditResult.domain + ' — مسیر: ' + auditResult.web_root + ' (منبع: ' + (auditResult.source === 'remote_agent' ? 'ایجنت HTTP' : 'درایور سرور') + ')') : ''"></p>
                </div>
                <button type="button" @click="auditModalOpen = false" class="text-slate-400 hover:text-slate-600">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-5 overflow-y-auto flex-1 space-y-4">
                <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 text-xs text-emerald-900 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <i class="fa-solid fa-lock ml-1"></i>
                        فایل‌های هسته (`app/`, `vendor/`, `.env`)، دیتابیس و رسانه‌های فعال (`public/`, `uploads/`) در این فهرست مجاز نیستند.
                    </div>
                    <div class="font-bold">
                        مجموع قابل آزادسازی: <span x-text="auditResult?.total_reclaimable_human || '0 B'"></span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 text-xs">
                        <button type="button" @click="selectAllSafe()" class="px-2.5 py-1 rounded border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100">
                            انتخاب موارد کاملاً ایمن
                        </button>
                        <button type="button" @click="toggleSelectAll()" class="px-2.5 py-1 rounded border border-slate-200 bg-white text-slate-700 hover:bg-slate-50">
                            انتخاب / لغو انتخاب همه
                        </button>
                    </div>
                    <div class="text-xs text-slate-600">
                        <span class="font-bold text-indigo-700" x-text="selectedIds.length"></span> مورد انتخاب شده
                    </div>
                </div>

                <div class="border border-slate-200 rounded-xl overflow-hidden">
                    <table class="w-full text-xs text-right">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <tr>
                                <th class="px-3 py-2.5 w-10">انتخاب</th>
                                <th class="px-3 py-2.5">مسیر فایل</th>
                                <th class="px-3 py-2.5">دسته‌بندی</th>
                                <th class="px-3 py-2.5">سطح ایمنی</th>
                                <th class="px-3 py-2.5">حجم</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="item in (auditResult?.items || [])" :key="item.id">
                                <tr class="hover:bg-slate-50">
                                    <td class="px-3 py-2">
                                        <input type="checkbox" :value="item.id" x-model="selectedIds" class="rounded border-slate-300 text-indigo-600">
                                    </td>
                                    <td class="px-3 py-2 font-mono text-[11px] text-slate-700 break-all" dir="ltr" x-text="item.relative_path || item.path"></td>
                                    <td class="px-3 py-2" x-text="item.category_label"></td>
                                    <td class="px-3 py-2">
                                        <span class="px-2 py-0.5 rounded-full text-[11px]"
                                              :class="item.safety_level === 'safe' ? 'bg-emerald-100 text-emerald-800' : (item.safety_level === 'caution' ? 'bg-amber-100 text-amber-800' : 'bg-orange-100 text-orange-800')"
                                              x-text="item.safety_label"></span>
                                    </td>
                                    <td class="px-3 py-2 font-medium whitespace-nowrap" x-text="item.size_human"></td>
                                </tr>
                            </template>
                            <template x-if="!auditResult?.items?.length">
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-slate-400">
                                        فایل بلااستفاده یا موقتی قابل حذفی در این سایت یافت نشد.
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="px-5 py-4 border-t border-slate-100 bg-slate-50 flex items-center justify-between gap-3">
                <button type="button" @click="auditModalOpen = false" class="px-4 py-2 text-xs font-medium rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100">
                    بستن
                </button>
                <button type="button"
                        @click="executeCleanup()"
                        :disabled="cleanupRunning || selectedIds.length === 0"
                        class="px-4 py-2 text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700 disabled:opacity-50 flex items-center gap-1.5">
                    <i class="fa-solid fa-trash-can"></i>
                    <span x-text="cleanupRunning ? 'در حال پاک‌سازی توسط ایجنت...' : 'پاک‌سازی تاییدشده (' + selectedIds.length + ' مورد)'"></span>
                </button>
            </div>
        </div>
    </div>

</div>

<script>
window.infraSiteResourceManager = function(cfg) {
    return {
        sites: cfg.sites || [],
        search: cfg.search || '',
        reloading: false,
        notice: { type: 'success', message: '' },

        quotaModalOpen: false,
        quotaSite: null,
        quotaSaving: false,
        quotaErrors: [],
        quotaForm: {
            disk_limit_mb: 5120,
            disk_hard_limit_mb: '',
            cpu_cores_limit: 1,
            ram_limit_mb: 1024,
            db_limit_mb: '',
            bandwidth_limit_gb: 20,
        },

        auditLoading: false,
        auditingSite: null,
        auditModalOpen: false,
        auditResult: null,
        selectedIds: [],
        cleanupRunning: false,

        get filteredSites() {
            const q = (this.search || '').trim().toLowerCase();
            if (!q) return this.sites;
            return this.sites.filter(s =>
                (s.title || '').toLowerCase().includes(q) ||
                (s.domain || '').toLowerCase().includes(q) ||
                (s.server_host || '').toLowerCase().includes(q)
            );
        },

        get warningCount() {
            return this.sites.filter(s => (s.usage?.disk_percent || 0) >= 75).length;
        },

        get connectedCount() {
            return this.sites.filter(s => !!s.server_host || !!s.agent).length;
        },

        applySearch() {
            // Live client-side filter; reloadMatrix() refreshes from server.
        },

        async reloadMatrix() {
            this.reloading = true;
            try {
                const url = cfg.indexUrl + (this.search ? ('?q=' + encodeURIComponent(this.search)) : '');
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const json = await res.json();
                if (res.ok && Array.isArray(json.sites)) {
                    this.sites = json.sites;
                }
            } catch (e) {
                this.showNotice('error', 'خطا در دریافت وضعیت منابع سایت‌ها.');
            } finally {
                this.reloading = false;
            }
        },

        openQuotaModal(site) {
            this.quotaSite = site;
            this.quotaErrors = [];
            this.quotaForm = {
                disk_limit_mb: site.limits?.disk_soft_mb || 5120,
                disk_hard_limit_mb: site.limits?.disk_hard_mb || '',
                cpu_cores_limit: site.limits?.cpu_cores || 1,
                ram_limit_mb: site.limits?.ram_mb || 1024,
                db_limit_mb: site.limits?.db_limit_mb || '',
                bandwidth_limit_gb: site.limits?.bandwidth_gb || 20,
            };
            this.quotaModalOpen = true;
        },

        async saveQuotas() {
            if (!this.quotaSite) return;
            this.quotaSaving = true;
            this.quotaErrors = [];
            const url = cfg.quotaUrlTemplate.replace('__SITE__', String(this.quotaSite.site_id));

            try {
                const res = await fetch(url, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        disk_limit_mb: Number(this.quotaForm.disk_limit_mb),
                        disk_hard_limit_mb: this.quotaForm.disk_hard_limit_mb ? Number(this.quotaForm.disk_hard_limit_mb) : null,
                        cpu_cores_limit: Number(this.quotaForm.cpu_cores_limit),
                        ram_limit_mb: Number(this.quotaForm.ram_limit_mb),
                        db_limit_mb: this.quotaForm.db_limit_mb ? Number(this.quotaForm.db_limit_mb) : null,
                        bandwidth_limit_gb: Number(this.quotaForm.bandwidth_limit_gb),
                    })
                });

                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    if (json.errors) {
                        this.quotaErrors = Object.values(json.errors).flat();
                    } else {
                        this.quotaErrors = [json.message || 'خطا در ذخیره سهمیه سایت.'];
                    }
                    return;
                }

                if (json.site) {
                    this.replaceSiteRow(json.site);
                }
                this.quotaModalOpen = false;
                this.showNotice('success', json.message || 'سهمیه سایت ذخیره شد.');
            } catch (e) {
                this.quotaErrors = ['خطای ارتباطی هنگام ذخیره سهمیه.'];
            } finally {
                this.quotaSaving = false;
            }
        },

        async runAudit(site) {
            this.auditLoading = true;
            this.auditingSite = site;
            const url = cfg.auditUrlTemplate.replace('__SITE__', String(site.site_id));

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || !json.ok) {
                    this.showNotice('error', json.message || 'ممیزی فایل‌های سایت ناموفق بود.');
                    return;
                }

                this.auditResult = json;
                this.selectedIds = (json.items || []).filter(i => i.safety_level === 'safe').map(i => i.id);
                this.auditModalOpen = true;
            } catch (e) {
                this.showNotice('error', 'خطای ارتباط با سرور هنگام ممیزی فایل‌ها.');
            } finally {
                this.auditLoading = false;
            }
        },

        selectAllSafe() {
            this.selectedIds = (this.auditResult?.items || [])
                .filter(i => i.safety_level === 'safe')
                .map(i => i.id);
        },

        toggleSelectAll() {
            const all = (this.auditResult?.items || []).map(i => i.id);
            this.selectedIds = this.selectedIds.length === all.length ? [] : all;
        },

        async executeCleanup() {
            if (!this.auditResult || this.selectedIds.length === 0) return;
            this.cleanupRunning = true;
            const url = cfg.cleanupUrlTemplate.replace('__SITE__', String(this.auditResult.site_id));

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        audit_token: this.auditResult.audit_token,
                        selected_ids: this.selectedIds,
                    }),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || !json.ok) {
                    this.showNotice('error', json.message || 'پاک‌سازی ناموفق بود.');
                    return;
                }

                if (json.site) {
                    this.replaceSiteRow(json.site);
                }
                this.auditModalOpen = false;
                this.auditResult = null;
                this.selectedIds = [];
                this.showNotice('success', json.message || 'پاک‌سازی با موفقیت انجام شد.');
            } catch (e) {
                this.showNotice('error', 'خطا هنگام اجرای پاک‌سازی تاییدشده.');
            } finally {
                this.cleanupRunning = false;
            }
        },

        replaceSiteRow(updated) {
            const idx = this.sites.findIndex(s => s.site_id === updated.site_id);
            if (idx >= 0) {
                this.sites.splice(idx, 1, updated);
            }
        },

        showNotice(type, message) {
            this.notice = { type, message };
        }
    };
};
</script>
@endsection
