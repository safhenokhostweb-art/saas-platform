@extends('layouts.admin')

@section('title', 'DNS آروان کلاد')
@section('header', 'DNS آروان کلاد')

@section('content')
<div class="space-y-6" dir="rtl"
     x-data="arvanDnsManager({
         selectedDomain: @js($effectiveRootDomain),
         defaultTtl: @js((int) ($setting?->default_ttl ?? 120)),
         defaultCloud: @js((bool) ($setting?->cloud_proxy ?? false)),
         healthUrl: @js(route('admin.infrastructure.dns-provider.health')),
         recordsUrl: @js(route('admin.infrastructure.dns-provider.records')),
         storeRecordUrl: @js(route('admin.infrastructure.dns-provider.records.store')),
         updateRecordUrlTemplate: @js(route('admin.infrastructure.dns-provider.records.update', '__ID__')),
         deleteRecordUrlTemplate: @js(route('admin.infrastructure.dns-provider.records.destroy', '__ID__')),
     })"
     x-init="init()"
     @keydown.escape.window="modalOpen = false">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg>
            </div>
            <div>
                <h1 class="text-xl font-bold text-gray-900">DNS Provider — آروان‌کلاد</h1>
                <p class="text-sm text-gray-500">مدیریت دامنه‌ها، رکوردهای DNS و یکپارچگی خودکار زیردامنه‌ها</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="checkHealth()" :disabled="checkingHealth" class="btn btn-outline-primary text-sm">
                <span x-text="checkingHealth ? 'در حال بررسی...' : 'تست سلامت Token'"></span>
            </button>
            <button type="button" @click="loadRecords()" :disabled="loadingRecords" class="btn btn-outline-secondary text-sm">
                <span x-text="loadingRecords ? 'در حال دریافت...' : 'بروزرسانی رکوردها'"></span>
            </button>
            <button type="button" @click="openAddRecord()" class="btn btn-primary text-sm">
                + افزودن رکورد DNS
            </button>
        </div>
    </div>

    <div x-show="healthMessage" x-cloak
         class="rounded-xl border px-4 py-3 text-sm"
         :class="healthOk ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800'"
         x-text="healthMessage"></div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {{-- Left: Settings Form --}}
        <div class="lg:col-span-5 space-y-4">
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="font-bold text-sm text-gray-900">پیکربندی اتصال آروان‌کلاد</h2>
                    @if($setting?->api_token_encrypted)
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">توکن پنل فعال</span>
                    @elseif($hasEnvToken)
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">توکن .env فعال</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">بدون توکن</span>
                    @endif
                </div>

                <form action="{{ route('admin.infrastructure.dns-provider.save') }}" method="POST" class="p-5 space-y-4">
                    @csrf
                    <input type="hidden" name="provider" value="arvan">

                    <div>
                        <label class="form-label text-xs">دامنه ریشه <span class="text-red-500">*</span></label>
                        <input type="text" name="root_domain" required dir="ltr" placeholder="safhenokhost.ir"
                               value="{{ old('root_domain', $effectiveRootDomain) }}"
                               class="form-control text-sm">
                        <p class="text-xs text-gray-400 mt-1">زیردامنه‌های مشتریان زیر این دامنه ساخته می‌شوند.</p>
                    </div>

                    <div>
                        <label class="form-label text-xs">API Token آروان</label>
                        <input type="password" name="api_token" autocomplete="new-password" dir="ltr"
                               placeholder="{{ $setting?->api_token_encrypted ? '●●●●●●●● (بدون تغییر)' : 'کلید API را وارد کنید یا از ARVANCLOUD_API_KEY در .env استفاده کنید' }}"
                               class="form-control text-sm">
                        <p class="text-xs text-gray-400 mt-1">به‌صورت رمزنگاری‌شده (AES-256-GCM) ذخیره می‌شود؛ در صورت خالی بودن از <code>ARVANCLOUD_API_KEY</code> خوانده می‌شود.</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs">TTL پیش‌فرض (ثانیه)</label>
                            <input type="number" name="default_ttl" min="60" max="86400"
                                   value="{{ old('default_ttl', $setting?->default_ttl ?? 120) }}"
                                   class="form-control text-sm">
                        </div>
                        <div>
                            <label class="form-label text-xs">Base URL</label>
                            <input type="text" name="api_base_url" dir="ltr"
                                   placeholder="https://napi.arvancloud.ir/cdn/4.0/domains"
                                   value="{{ old('api_base_url', $setting?->api_base_url) }}"
                                   class="form-control text-sm">
                        </div>
                    </div>

                    <div class="space-y-2 pt-1">
                        <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                            <input type="checkbox" name="cloud_proxy" value="1" {{ old('cloud_proxy', $setting?->cloud_proxy) ? 'checked' : '' }} class="rounded border-gray-300 text-indigo-600">
                            <span>پروکسی ابر آروان (CDN) روی رکوردها فعال باشد</span>
                        </label>
                        <br>
                        <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $setting?->is_active ?? true) ? 'checked' : '' }} class="rounded border-gray-300 text-indigo-600">
                            <span>DNS Provider فعال است</span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary text-sm w-full">ذخیره تنظیمات</button>
                </form>
            </div>

            {{-- Health Status Card --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
                <h3 class="font-bold text-sm text-gray-900 mb-3">وضعیت سلامت</h3>
                @if($setting)
                    <div class="flex items-center gap-3">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold {{ $setting->health_status === 'ok' ? 'bg-emerald-100 text-emerald-800' : ($setting->health_status === 'error' ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-600') }}">
                            {{ match($setting->health_status) { 'ok' => '✓ سالم', 'error' => '✗ خطا', default => '؟ بررسی نشده' } }}
                        </span>
                        @if($setting->health_checked_at)
                            <span class="text-xs text-gray-400">آخرین بررسی: @datetimeFa($setting->health_checked_at)</span>
                        @endif
                    </div>
                    @if($setting->health_message)
                        <p class="text-xs text-gray-600 font-mono mt-2" dir="ltr">{{ $setting->health_message }}</p>
                    @endif
                @else
                    <p class="text-xs text-gray-500">تنظیمات در دیتابیس ذخیره نشده است؛ در صورت تنظیم <code>ARVANCLOUD_API_KEY</code> در <code>.env</code> اتصال برقرار خواهد شد.</p>
                @endif
            </div>
        </div>

        {{-- Right: Domains & DNS Records CRUD --}}
        <div class="lg:col-span-7 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-sm text-gray-900">دامنه‌ها و رکوردهای DNS آروان</h2>
                    <p class="text-xs text-gray-500" x-text="selectedDomain ? ('دامنه فعال: ' + selectedDomain) : 'انتخاب دامنه'"></p>
                </div>
                <div class="flex items-center gap-2">
                    <select x-model="selectedDomain" @change="loadRecords()" class="form-select text-xs min-w-[180px]" dir="ltr">
                        <option value="" x-show="!domains.length && !selectedDomain">بدون دامنه</option>
                        <template x-if="selectedDomain && !domains.some(d => d.domain === selectedDomain)">
                            <option :value="selectedDomain" x-text="selectedDomain"></option>
                        </template>
                        <template x-for="d in domains" :key="d.id || d.domain">
                            <option :value="d.domain" x-text="d.domain + (d.status ? ' (' + d.status + ')' : '')"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div x-show="recordsError" x-cloak class="m-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-800" x-text="recordsError"></div>
            <div x-show="recordsSuccess" x-cloak class="m-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-800" x-text="recordsSuccess"></div>

            <div x-show="loadingRecords" class="py-12 text-center text-sm text-gray-500">در حال دریافت رکوردهای DNS از آروان‌کلاد...</div>

            <div x-show="!loadingRecords" class="overflow-x-auto flex-1">
                <table class="w-full text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-600">
                        <tr>
                            <th class="py-3 px-4 text-right font-semibold">نوع</th>
                            <th class="py-3 px-4 text-right font-semibold">نام</th>
                            <th class="py-3 px-4 text-right font-semibold">مقدار</th>
                            <th class="py-3 px-4 text-right font-semibold">ابر / Proxy</th>
                            <th class="py-3 px-4 text-right font-semibold">TTL</th>
                            <th class="py-3 px-4 text-right font-semibold">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="rec in records" :key="rec.id">
                            <tr class="hover:bg-gray-50">
                                <td class="py-2.5 px-4"><span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono font-bold" x-text="rec.type"></span></td>
                                <td class="py-2.5 px-4 font-mono text-gray-800" dir="ltr" x-text="rec.name"></td>
                                <td class="py-2.5 px-4 font-mono text-gray-600 max-w-[220px] truncate" dir="ltr" :title="rec.value_display" x-text="rec.value_display"></td>
                                <td class="py-2.5 px-4">
                                    <span class="px-2 py-0.5 rounded-full font-semibold"
                                          :class="rec.cloud ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-600'"
                                          x-text="rec.cloud ? '☁ ابری' : 'DNS فقط'"></span>
                                </td>
                                <td class="py-2.5 px-4 font-mono text-gray-600" x-text="rec.ttl"></td>
                                <td class="py-2.5 px-4">
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="openEditRecord(rec)" class="text-indigo-600 hover:underline font-medium">ویرایش</button>
                                        <button type="button" @click="deleteRecord(rec)" class="text-red-600 hover:underline font-medium">حذف</button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="records.length === 0">
                            <td colspan="6" class="py-10 text-center text-gray-400">رکوردی برای نمایش وجود ندارد.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Add / Edit Record Modal --}}
    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" @click.self="modalOpen = false">
        <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-lg overflow-hidden" @click.stop>
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
                <h3 class="font-bold text-gray-900 text-sm" x-text="editingId ? 'ویرایش رکورد DNS' : 'افزودن رکورد DNS جدید'"></h3>
                <button type="button" @click="modalOpen = false" class="text-gray-400 hover:text-gray-600 p-1">✕</button>
            </div>
            <form @submit.prevent="saveRecord()" class="p-6 space-y-4">
                <div x-show="modalError" class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-800" x-text="modalError"></div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="form-label text-xs">نوع رکورد <span class="text-red-500">*</span></label>
                        <select x-model="recForm.type" class="form-select text-sm">
                            <option value="A">A</option>
                            <option value="AAAA">AAAA</option>
                            <option value="CNAME">CNAME</option>
                            <option value="MX">MX</option>
                            <option value="TXT">TXT</option>
                            <option value="NS">NS</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label text-xs">TTL (ثانیه)</label>
                        <input type="number" x-model="recForm.ttl" min="60" max="86400" class="form-control text-sm">
                    </div>
                </div>

                <div>
                    <label class="form-label text-xs">نام رکورد (یا @ برای ریشه) <span class="text-red-500">*</span></label>
                    <input type="text" x-model="recForm.name" required dir="ltr" placeholder="@ یا sub" class="form-control text-sm">
                </div>

                <div>
                    <label class="form-label text-xs">مقدار (IP / Host / Text) <span class="text-red-500">*</span></label>
                    <input type="text" x-model="recForm.value" required dir="ltr" placeholder="87.107.12.81" class="form-control text-sm">
                </div>

                <div x-show="recForm.type === 'MX'">
                    <label class="form-label text-xs">اولویت (Priority)</label>
                    <input type="number" x-model="recForm.priority" min="0" max="65535" class="form-control text-sm">
                </div>

                <div x-show="['A', 'AAAA', 'CNAME'].includes(recForm.type)">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                        <input type="checkbox" x-model="recForm.cloud" class="rounded border-gray-300 text-indigo-600">
                        <span>عبور ترافیک از ابر آروان (Cloud Proxy)</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" @click="modalOpen = false" class="btn btn-outline-secondary text-sm">انصراف</button>
                    <button type="submit" :disabled="savingRecord" class="btn btn-primary text-sm">
                        <span x-text="savingRecord ? 'در حال ذخیره...' : (editingId ? 'ذخیره تغییرات' : 'ایجاد رکورد')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
window.arvanDnsManager = function(cfg) {
    return {
        selectedDomain: cfg.selectedDomain || '',
        domains: [],
        records: [],
        loadingRecords: false,
        checkingHealth: false,
        savingRecord: false,
        healthOk: false,
        healthMessage: '',
        recordsError: '',
        recordsSuccess: '',
        modalOpen: false,
        modalError: '',
        editingId: null,
        recForm: { type: 'A', name: '', value: '', ttl: cfg.defaultTtl || 120, cloud: !!cfg.defaultCloud, priority: 10 },
        csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',

        init() {
            this.loadRecords();
        },

        async checkHealth() {
            this.checkingHealth = true;
            this.healthMessage = '';
            try {
                const res = await fetch(cfg.healthUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                this.healthOk = !!data.ok;
                this.healthMessage = data.message || (data.ok ? 'اتصال برقرار است.' : 'خطا در بررسی توکن.');
            } catch (e) {
                this.healthOk = false;
                this.healthMessage = 'خطا در ارتباط با سرور.';
            } finally {
                this.checkingHealth = false;
            }
        },

        async loadRecords() {
            this.loadingRecords = true;
            this.recordsError = '';
            try {
                const url = this.selectedDomain
                    ? cfg.recordsUrl + '?domain=' + encodeURIComponent(this.selectedDomain)
                    : cfg.recordsUrl;
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                if (Array.isArray(data.domains)) this.domains = data.domains;
                if (data.domain && !this.selectedDomain) this.selectedDomain = data.domain;
                if (!data.ok) {
                    this.records = [];
                    this.recordsError = data.message || 'خطا در دریافت رکوردها از آروان‌کلاد.';
                } else {
                    this.records = data.records || [];
                }
            } catch (e) {
                this.records = [];
                this.recordsError = 'خطا در برقراری ارتباط برای دریافت رکوردهای DNS.';
            } finally {
                this.loadingRecords = false;
            }
        },

        openAddRecord() {
            this.editingId = null;
            this.modalError = '';
            this.recForm = { type: 'A', name: '', value: '', ttl: cfg.defaultTtl || 120, cloud: !!cfg.defaultCloud, priority: 10 };
            this.modalOpen = true;
        },

        openEditRecord(rec) {
            this.editingId = rec.id;
            this.modalError = '';
            let rawVal = rec.value_display || '';
            if (rec.type === 'MX' && rawVal.includes(' (prio:')) {
                rawVal = rawVal.split(' (prio:')[0];
            }
            this.recForm = {
                type: rec.type || 'A',
                name: rec.name || '@',
                value: rawVal,
                ttl: rec.ttl || 120,
                cloud: !!rec.cloud,
                priority: (rec.value && rec.value.priority) ? rec.value.priority : 10,
            };
            this.modalOpen = true;
        },

        async saveRecord() {
            if (this.savingRecord) return;
            this.savingRecord = true;
            this.modalError = '';
            this.recordsSuccess = '';
            const isEdit = !!this.editingId;
            const url = isEdit
                ? cfg.updateRecordUrlTemplate.replace('__ID__', encodeURIComponent(this.editingId))
                : cfg.storeRecordUrl;

            try {
                const res = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ ...this.recForm, domain: this.selectedDomain }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                    this.modalError = firstErr || data.message || 'خطا در ذخیره رکورد DNS.';
                    return;
                }
                this.modalOpen = false;
                this.recordsSuccess = data.message || 'عملیات با موفقیت انجام شد.';
                await this.loadRecords();
            } catch (e) {
                this.modalError = 'خطا در برقراری ارتباط با سرور.';
            } finally {
                this.savingRecord = false;
            }
        },

        async deleteRecord(rec) {
            if (!confirm(`رکورد ${rec.type} (${rec.name}) حذف شود؟`)) return;
            this.recordsError = '';
            this.recordsSuccess = '';
            try {
                const url = cfg.deleteRecordUrlTemplate.replace('__ID__', encodeURIComponent(rec.id))
                    + '?domain=' + encodeURIComponent(this.selectedDomain);
                const res = await fetch(url, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                    credentials: 'same-origin',
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.recordsError = data.message || 'خطا در حذف رکورد DNS.';
                    return;
                }
                this.recordsSuccess = data.message || 'رکورد حذف شد.';
                await this.loadRecords();
            } catch (e) {
                this.recordsError = 'خطا در حذف رکورد DNS.';
            }
        },
    };
};
</script>
@endsection
