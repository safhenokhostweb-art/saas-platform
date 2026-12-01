@extends('layouts.admin')

@section('header', 'دامنه‌ها')

@section('content')
@include('admin.infrastructure.partials.crud-modal-js')

<div x-data="infraResourceCrud({
    storeUrl: @js(route('admin.infrastructure.domains.store')),
    updateUrlTemplate: @js(route('admin.infrastructure.domains.update', '__ID__')),
    defaults: {
        id: null,
        domain: '',
        type: 'tenant',
        site_id: '',
        server_id: '',
        registrar: '',
        dns_provider: '',
        registered_at: '',
        expires_at: '',
        dns_notes: '',
        ssl_enabled: false,
        ssl_provider: '',
        ssl_expires_at: '',
        ssl_status: 'unknown',
        redirects_to_https: false,
        status: 'active',
        notes: '',
    }
})" @keydown.escape.window="closeModal()">

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900">مدیریت دامنه‌ها</h1>
        <p class="text-sm text-gray-500">ثبت‌کننده، SSL، انقضا و اتصال به تِننت</p>
    </div>
    <a href="{{ route('admin.infrastructure.domains.create') }}"
       @click.prevent="openCreate()"
       class="btn btn-primary text-sm whitespace-nowrap">
        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        افزودن دامنه
    </a>
</div>

{{-- Quick Filters --}}
<div class="flex flex-wrap gap-2 mb-4">
    <a href="{{ route('admin.infrastructure.domains.index') }}" class="px-3 py-1.5 rounded-lg text-xs font-medium {{ !request()->hasAny(['expiring','ssl_expiring','type']) ? 'bg-indigo-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:border-indigo-300' }}">همه</a>
    <a href="{{ route('admin.infrastructure.domains.index', ['expiring' => 1]) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium {{ request('expiring') ? 'bg-amber-500 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:border-amber-300' }}">رو به انقضا</a>
    <a href="{{ route('admin.infrastructure.domains.index', ['ssl_expiring' => 1]) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium {{ request('ssl_expiring') ? 'bg-rose-500 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:border-rose-300' }}">SSL رو به انقضا</a>
    <a href="{{ route('admin.infrastructure.domains.index', ['type' => 'tenant']) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium {{ request('type') === 'tenant' ? 'bg-violet-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:border-violet-300' }}">تِننت</a>
    <a href="{{ route('admin.infrastructure.domains.index', ['type' => 'platform']) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium {{ request('type') === 'platform' ? 'bg-blue-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:border-blue-300' }}">پلتفرم</a>
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">دامنه</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">نوع</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">تِننت</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">انقضای دامنه</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">SSL</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">وضعیت</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">عملیات</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($domains as $domain)
            @php
                $rowPayload = [
                    'id' => $domain->id,
                    'domain' => $domain->domain,
                    'type' => $domain->type ?? 'tenant',
                    'site_id' => $domain->site_id ? (string) $domain->site_id : '',
                    'server_id' => $domain->server_id ? (string) $domain->server_id : '',
                    'registrar' => $domain->registrar ?? '',
                    'dns_provider' => $domain->dns_provider ?? '',
                    'registered_at' => $domain->registered_at ? \App\Helpers\Jalali::format($domain->registered_at, 'Y/m/d') : '',
                    'expires_at' => $domain->expires_at ? \App\Helpers\Jalali::format($domain->expires_at, 'Y/m/d') : '',
                    'dns_notes' => $domain->dns_notes ?? '',
                    'ssl_enabled' => (bool) $domain->ssl_enabled,
                    'ssl_provider' => $domain->ssl_provider ?? '',
                    'ssl_expires_at' => $domain->ssl_expires_at ? \App\Helpers\Jalali::format($domain->ssl_expires_at, 'Y/m/d') : '',
                    'ssl_status' => $domain->ssl_status ?? 'unknown',
                    'redirects_to_https' => (bool) $domain->redirects_to_https,
                    'status' => $domain->status ?? 'active',
                    'notes' => $domain->notes ?? '',
                ];
            @endphp
            <tr class="hover:bg-gray-50/50 transition-colors {{ $domain->days_until_expiry !== null && $domain->days_until_expiry < 0 ? 'bg-red-50/30' : ($domain->is_expiring ? 'bg-amber-50/30' : '') }}">
                <td class="py-3 px-4">
                    <div class="font-semibold text-gray-800" dir="ltr">{{ $domain->domain }}</div>
                    @if($domain->registrar)<div class="text-xs text-gray-400">ثبت‌کننده: {{ $domain->registrar }}</div>@endif
                    @if($domain->dns_provider)<div class="text-xs text-gray-400">DNS: {{ $domain->dns_provider }}</div>@endif
                </td>
                <td class="py-3 px-4">
                    @php $typeColors = ['tenant'=>'bg-violet-50 text-violet-700','platform'=>'bg-blue-50 text-blue-700','cdn'=>'bg-sky-50 text-sky-700','api'=>'bg-indigo-50 text-indigo-700','mail'=>'bg-pink-50 text-pink-700']; $typeLabels = ['tenant'=>'تِننت','platform'=>'پلتفرم','cdn'=>'CDN','api'=>'API','mail'=>'ایمیل']; @endphp
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $typeColors[$domain->type] ?? 'bg-gray-100 text-gray-600' }}">{{ $typeLabels[$domain->type] ?? $domain->type }}</span>
                </td>
                <td class="py-3 px-4 text-xs text-gray-600">{{ $domain->site?->title ?? '—' }}</td>
                <td class="py-3 px-4 text-xs">
                    @if($domain->expires_at)
                        @if($domain->days_until_expiry < 0)
                            <span class="text-red-600 font-bold">منقضی شده</span>
                        @elseif($domain->days_until_expiry <= 7)
                            <span class="text-red-600 font-semibold">{{ \App\Helpers\NumberHelper::formatFa($domain->days_until_expiry) }} روز</span>
                        @elseif($domain->is_expiring)
                            <span class="text-amber-600">{{ \App\Helpers\NumberHelper::formatFa($domain->days_until_expiry) }} روز</span>
                        @else
                            <span class="text-gray-500">{{ \App\Helpers\Jalali::formatFa($domain->expires_at, 'Y/m/d') }}</span>
                        @endif
                    @else
                        <span class="text-gray-400">—</span>
                    @endif
                </td>
                <td class="py-3 px-4">
                    @if($domain->ssl_enabled)
                        @if($domain->days_until_ssl_expiry !== null && $domain->days_until_ssl_expiry <= 0)
                            <span class="px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700">منقضی</span>
                        @elseif($domain->is_ssl_expiring)
                            <span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-700">{{ \App\Helpers\NumberHelper::formatFa($domain->days_until_ssl_expiry) }} روز</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">معتبر</span>
                        @endif
                    @else
                        <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">بدون SSL</span>
                    @endif
                </td>
                <td class="py-3 px-4">
                    @php $stColors = ['active'=>'bg-green-100 text-green-700','inactive'=>'bg-gray-100 text-gray-600','parked'=>'bg-blue-100 text-blue-700','transferred'=>'bg-purple-100 text-purple-700']; $stLabels = ['active'=>'فعال','inactive'=>'غیرفعال','parked'=>'پارک‌شده','transferred'=>'منتقل‌شده']; @endphp
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $stColors[$domain->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $stLabels[$domain->status] ?? $domain->status }}</span>
                </td>
                <td class="py-3 px-4">
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.infrastructure.domains.edit', $domain) }}"
                           @click.prevent="openEdit(@js($rowPayload))"
                           class="text-indigo-600 hover:text-indigo-800 text-xs font-medium">ویرایش</a>
                        <form method="POST" action="{{ route('admin.infrastructure.domains.destroy', $domain) }}" onsubmit="return confirm('حذف این دامنه؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-red-500 hover:text-red-700 text-xs font-medium">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="py-12 text-center text-gray-400 text-sm">هنوز دامنه‌ای ثبت نشده است.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $domains->appends(request()->query())->links() }}</div>

{{-- Edit / Create Modal --}}
<div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" @click.self="closeModal()">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden" @click.stop>
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
            <h3 class="font-bold text-gray-900" x-text="modalMode === 'edit' ? 'ویرایش دامنه: ' + form.domain : 'افزودن دامنه جدید'"></h3>
            <button type="button" @click="closeModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">✕</button>
        </div>

        <form @submit.prevent="submitForm()" class="flex-1 overflow-y-auto p-6 space-y-5">
            <div x-show="formError" class="alert alert-danger text-sm mb-0" x-text="formError"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label text-xs">دامنه <span class="text-red-500">*</span></label>
                    <input type="text" x-model="form.domain" required dir="ltr" placeholder="example.com" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">نوع <span class="text-red-500">*</span></label>
                    <select x-model="form.type" class="form-select text-sm">
                        <option value="tenant">تِننت (مشتری)</option>
                        <option value="platform">پلتفرم (ادمین)</option>
                        <option value="cdn">CDN</option>
                        <option value="api">API</option>
                        <option value="mail">ایمیل</option>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">سایت تِننت مرتبط</label>
                    <select x-model="form.site_id" class="form-select text-sm">
                        <option value="">— بدون تِننت —</option>
                        @foreach(($sites ?? collect()) as $site)
                        <option value="{{ $site->id }}">{{ $site->title }} ({{ $site->domain }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">سرور</label>
                    <select x-model="form.server_id" class="form-select text-sm">
                        <option value="">— انتخاب سرور —</option>
                        @foreach(($servers ?? collect()) as $server)
                        <option value="{{ $server->id }}">{{ $server->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">ثبت‌کننده</label>
                    <input type="text" x-model="form.registrar" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">پروایدر DNS</label>
                    <input type="text" x-model="form.dns_provider" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">تاریخ ثبت (شمسی/میلادی)</label>
                    <input type="text" x-model="form.registered_at" dir="ltr" placeholder="1405/01/01" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">تاریخ انقضا (شمسی/میلادی)</label>
                    <input type="text" x-model="form.expires_at" dir="ltr" placeholder="1406/01/01" class="form-control text-sm">
                </div>
            </div>

            <div class="border-t border-gray-100 pt-4">
                <h4 class="text-xs font-bold text-gray-700 mb-3">تنظیمات گواهی SSL</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label text-xs">وضعیت SSL <span class="text-red-500">*</span></label>
                        <select x-model="form.ssl_status" class="form-select text-sm">
                            <option value="valid">معتبر</option>
                            <option value="expiring_soon">رو به انقضا</option>
                            <option value="expired">منقضی</option>
                            <option value="unknown">نامشخص</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label text-xs">پروایدر SSL</label>
                        <input type="text" x-model="form.ssl_provider" class="form-control text-sm" placeholder="Let's Encrypt">
                    </div>
                    <div>
                        <label class="form-label text-xs">انقضای SSL</label>
                        <input type="text" x-model="form.ssl_expires_at" dir="ltr" placeholder="1405/12/01" class="form-control text-sm">
                    </div>
                    <div>
                        <label class="form-label text-xs">وضعیت دامنه <span class="text-red-500">*</span></label>
                        <select x-model="form.status" class="form-select text-sm">
                            <option value="active">فعال</option>
                            <option value="inactive">غیرفعال</option>
                            <option value="parked">پارک‌شده</option>
                            <option value="transferred">منتقل‌شده</option>
                        </select>
                    </div>
                </div>
                <div class="flex flex-wrap gap-6 mt-3">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                        <input type="checkbox" x-model="form.ssl_enabled" class="rounded border-gray-300 text-indigo-600">
                        <span>SSL فعال است</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                        <input type="checkbox" x-model="form.redirects_to_https" class="rounded border-gray-300 text-indigo-600">
                        <span>ریدایرکت HTTPS فعال است</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="form-label text-xs">یادداشت DNS / توضیحات</label>
                <textarea x-model="form.notes" rows="2" class="form-control text-sm"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" @click="closeModal()" class="btn btn-outline-secondary text-sm">انصراف</button>
                <button type="submit" :disabled="saving" class="btn btn-primary text-sm">
                    <span x-show="saving">در حال ذخیره...</span>
                    <span x-show="!saving" x-text="modalMode === 'edit' ? 'ذخیره تغییرات' : 'ثبت دامنه'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

</div>
@endsection
