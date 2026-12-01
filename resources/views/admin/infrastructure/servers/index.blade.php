@extends('layouts.admin')

@section('header', 'سرورها')

@section('content')
@include('admin.infrastructure.partials.crud-modal-js')

<div x-data="infraResourceCrud({
    storeUrl: @js(route('admin.infrastructure.servers.store')),
    updateUrlTemplate: @js(route('admin.infrastructure.servers.update', '__ID__')),
    defaults: {
        id: null,
        name: '',
        hostname: '',
        ip_address: '',
        ipv6_address: '',
        provider: '',
        datacenter: '',
        os: '',
        environment: 'production',
        roles: [],
        cpu_cores: '',
        ram_gb: '',
        disk_gb: '',
        monthly_cost: '',
        status: 'online',
        uptime_percent: '',
        last_backup_at: '',
        last_deployment_at: '',
        notes: '',
        is_active: true,
    }
})" @keydown.escape.window="closeModal()">

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900">مدیریت سرورها</h1>
        <p class="text-sm text-gray-500">موجودی سرورها، نقش‌ها، وضعیت و منابع</p>
    </div>
    <a href="{{ route('admin.infrastructure.servers.create') }}"
       @click.prevent="openCreate()"
       class="btn btn-primary text-sm whitespace-nowrap">
        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        افزودن سرور
    </a>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.infrastructure.servers.index') }}" class="bg-white rounded-xl border border-gray-200 p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div>
        <label class="form-label text-xs">جستجو</label>
        <input type="text" name="search" value="{{ request('search') }}" placeholder="نام، IP، هاست..." class="form-control text-sm" style="min-width:200px">
    </div>
    <div>
        <label class="form-label text-xs">محیط</label>
        <select name="environment" class="form-select text-sm">
            <option value="">همه</option>
            <option value="production" {{ request('environment') === 'production' ? 'selected' : '' }}>پروداکشن</option>
            <option value="staging" {{ request('environment') === 'staging' ? 'selected' : '' }}>استیجینگ</option>
            <option value="development" {{ request('environment') === 'development' ? 'selected' : '' }}>دولاپمنت</option>
        </select>
    </div>
    <div>
        <label class="form-label text-xs">وضعیت</label>
        <select name="status" class="form-select text-sm">
            <option value="">همه</option>
            <option value="online" {{ request('status') === 'online' ? 'selected' : '' }}>آنلاین</option>
            <option value="offline" {{ request('status') === 'offline' ? 'selected' : '' }}>آفلاین</option>
            <option value="degraded" {{ request('status') === 'degraded' ? 'selected' : '' }}>ضعیف</option>
            <option value="maintenance" {{ request('status') === 'maintenance' ? 'selected' : '' }}>تعمیرات</option>
        </select>
    </div>
    <button type="submit" class="btn btn-primary text-sm">اعمال</button>
    @if(request()->hasAny(['search','environment','status']))
        <a href="{{ route('admin.infrastructure.servers.index') }}" class="btn btn-outline-secondary text-sm">پاک‌کردن</a>
    @endif
</form>

{{-- Table --}}
<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">نام / IP</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">محیط</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">نقش‌ها</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">منابع</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">وضعیت</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">آخرین بکاپ</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">عملیات</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($servers as $server)
            @php
                $rowPayload = [
                    'id' => $server->id,
                    'name' => $server->name,
                    'hostname' => $server->hostname ?? '',
                    'ip_address' => $server->ip_address ?? '',
                    'ipv6_address' => $server->ipv6_address ?? '',
                    'provider' => $server->provider ?? '',
                    'datacenter' => $server->datacenter ?? '',
                    'os' => $server->os ?? '',
                    'environment' => $server->environment ?? 'production',
                    'roles' => $server->roles ?? [],
                    'cpu_cores' => $server->cpu_cores ?? '',
                    'ram_gb' => $server->ram_gb ?? '',
                    'disk_gb' => $server->disk_gb ?? '',
                    'monthly_cost' => $server->monthly_cost ?? '',
                    'status' => $server->status ?? 'unknown',
                    'uptime_percent' => $server->uptime_percent ?? '',
                    'last_backup_at' => $server->last_backup_at ? \App\Helpers\Jalali::format($server->last_backup_at, 'Y/m/d') : '',
                    'last_deployment_at' => $server->last_deployment_at ? \App\Helpers\Jalali::format($server->last_deployment_at, 'Y/m/d') : '',
                    'notes' => $server->notes ?? '',
                    'is_active' => (bool) $server->is_active,
                ];
            @endphp
            <tr class="hover:bg-gray-50/50 transition-colors">
                <td class="py-3 px-4">
                    <div class="font-semibold text-gray-800">{{ $server->name }}</div>
                    <div class="text-xs text-gray-400">{{ $server->ip_address ?? '—' }} @if($server->hostname) · {{ $server->hostname }} @endif</div>
                    @if($server->os)<div class="text-xs text-gray-400">{{ $server->os }}</div>@endif
                </td>
                <td class="py-3 px-4">
                    @php
                        $envColors = ['production' => 'bg-green-100 text-green-700', 'staging' => 'bg-yellow-100 text-yellow-700', 'development' => 'bg-blue-100 text-blue-700'];
                        $envLabels = ['production' => 'پروداکشن', 'staging' => 'استیجینگ', 'development' => 'دولاپمنت'];
                    @endphp
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $envColors[$server->environment] ?? 'bg-gray-100 text-gray-600' }}">
                        {{ $envLabels[$server->environment] ?? $server->environment }}
                    </span>
                </td>
                <td class="py-3 px-4">
                    <div class="flex flex-wrap gap-1">
                        @foreach(($server->roles ?? []) as $role)
                        @php $roleColors = ['application'=>'bg-indigo-50 text-indigo-700','database'=>'bg-rose-50 text-rose-700','storage'=>'bg-emerald-50 text-emerald-700','cache'=>'bg-amber-50 text-amber-700','queue'=>'bg-sky-50 text-sky-700']; $roleLabels = ['application'=>'اپ','database'=>'DB','storage'=>'استوریج','cache'=>'کش','queue'=>'صف']; @endphp
                        <span class="inline-flex px-1.5 py-0.5 rounded text-xs font-medium {{ $roleColors[$role] ?? 'bg-gray-100 text-gray-600' }}">{{ $roleLabels[$role] ?? $role }}</span>
                        @endforeach
                        @if(empty($server->roles))<span class="text-gray-400 text-xs">—</span>@endif
                    </div>
                </td>
                <td class="py-3 px-4 text-xs text-gray-500">
                    @if($server->cpu_cores){{ \App\Helpers\NumberHelper::formatFa($server->cpu_cores) }} هسته @endif
                    @if($server->ram_gb) · {{ \App\Helpers\NumberHelper::formatFa($server->ram_gb) }} GB RAM @endif
                    @if($server->disk_gb) · {{ \App\Helpers\NumberHelper::formatFa($server->disk_gb) }} GB دیسک @endif
                    @if(!$server->cpu_cores && !$server->ram_gb && !$server->disk_gb)— @endif
                </td>
                <td class="py-3 px-4">
                    @php $statusColors = ['online'=>'bg-green-100 text-green-700','offline'=>'bg-red-100 text-red-700','degraded'=>'bg-yellow-100 text-yellow-700','maintenance'=>'bg-blue-100 text-blue-700','unknown'=>'bg-gray-100 text-gray-600']; $statusLabels = ['online'=>'آنلاین','offline'=>'آفلاین','degraded'=>'ضعیف','maintenance'=>'تعمیرات','unknown'=>'نامشخص']; @endphp
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$server->status] ?? 'bg-gray-100 text-gray-600' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $server->status === 'online' ? 'bg-green-500' : ($server->status === 'offline' ? 'bg-red-500' : 'bg-yellow-500') }}"></span>
                        {{ $statusLabels[$server->status] ?? $server->status }}
                    </span>
                </td>
                <td class="py-3 px-4 text-xs text-gray-500">
                    {{ $server->last_backup_at ? \App\Helpers\Jalali::formatFa($server->last_backup_at, 'Y/m/d') : '—' }}
                </td>
                <td class="py-3 px-4">
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.infrastructure.servers.edit', $server) }}"
                           @click.prevent="openEdit(@js($rowPayload))"
                           class="text-indigo-600 hover:text-indigo-800 text-xs font-medium">ویرایش</a>
                        <form method="POST" action="{{ route('admin.infrastructure.servers.destroy', $server) }}" onsubmit="return confirm('حذف این سرور؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-red-500 hover:text-red-700 text-xs font-medium">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="py-12 text-center text-gray-400 text-sm">هنوز سروری ثبت نشده است.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $servers->appends(request()->query())->links() }}</div>

{{-- Edit / Create Modal --}}
<div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" @click.self="closeModal()">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden" @click.stop>
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
            <h3 class="font-bold text-gray-900" x-text="modalMode === 'edit' ? 'ویرایش سرور: ' + form.name : 'افزودن سرور جدید'"></h3>
            <button type="button" @click="closeModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">✕</button>
        </div>

        <form @submit.prevent="submitForm()" class="flex-1 overflow-y-auto p-6 space-y-5">
            <div x-show="formError" class="alert alert-danger text-sm mb-0" x-text="formError"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label text-xs">نام سرور <span class="text-red-500">*</span></label>
                    <input type="text" x-model="form.name" required class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">هاست‌نیم</label>
                    <input type="text" x-model="form.hostname" class="form-control text-sm" dir="ltr">
                </div>
                <div>
                    <label class="form-label text-xs">آدرس IPv4</label>
                    <input type="text" x-model="form.ip_address" class="form-control text-sm" dir="ltr" placeholder="1.2.3.4">
                </div>
                <div>
                    <label class="form-label text-xs">محیط <span class="text-red-500">*</span></label>
                    <select x-model="form.environment" class="form-select text-sm">
                        <option value="production">پروداکشن</option>
                        <option value="staging">استیجینگ</option>
                        <option value="development">دولاپمنت</option>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">پروایدر</label>
                    <input type="text" x-model="form.provider" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">دیتاسنتر</label>
                    <input type="text" x-model="form.datacenter" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">سیستم‌عامل</label>
                    <input type="text" x-model="form.os" class="form-control text-sm" placeholder="Ubuntu 22.04 LTS">
                </div>
                <div>
                    <label class="form-label text-xs">وضعیت فعلی <span class="text-red-500">*</span></label>
                    <select x-model="form.status" class="form-select text-sm">
                        <option value="online">آنلاین</option>
                        <option value="offline">آفلاین</option>
                        <option value="degraded">ضعیف</option>
                        <option value="maintenance">تعمیرات</option>
                        <option value="unknown">نامشخص</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="form-label text-xs">نقش‌ها</label>
                <div class="flex flex-wrap gap-3">
                    @foreach(['application' => 'اپلیکیشن', 'database' => 'دیتابیس', 'storage' => 'استوریج', 'cache' => 'کش / Redis', 'queue' => 'صف پیام'] as $val => $label)
                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                        <input type="checkbox"
                               :checked="Array.isArray(form.roles) && form.roles.includes('{{ $val }}')"
                               @change="toggleArrayValue('roles', '{{ $val }}')"
                               class="rounded border-gray-300 text-indigo-600">
                        <span>{{ $label }}</span>
                    </label>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label class="form-label text-xs">هسته CPU</label>
                    <input type="number" x-model="form.cpu_cores" min="1" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">RAM (GB)</label>
                    <input type="number" x-model="form.ram_gb" min="1" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">دیسک (GB)</label>
                    <input type="number" x-model="form.disk_gb" min="1" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">آپتایم (%)</label>
                    <input type="number" x-model="form.uptime_percent" min="0" max="100" class="form-control text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="form-label text-xs">هزینه ماهانه</label>
                    <input type="number" x-model="form.monthly_cost" min="0" step="0.01" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">آخرین بکاپ (شمسی/میلادی)</label>
                    <input type="text" x-model="form.last_backup_at" placeholder="1405/09/10" dir="ltr" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">آخرین دیپلوی</label>
                    <input type="text" x-model="form.last_deployment_at" placeholder="1405/09/10" dir="ltr" class="form-control text-sm">
                </div>
            </div>

            <div>
                <label class="form-label text-xs">یادداشت</label>
                <textarea x-model="form.notes" rows="2" class="form-control text-sm"></textarea>
            </div>

            <div>
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                    <input type="checkbox" x-model="form.is_active" class="rounded border-gray-300 text-indigo-600">
                    <span>سرور فعال است</span>
                </label>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" @click="closeModal()" class="btn btn-outline-secondary text-sm">انصراف</button>
                <button type="submit" :disabled="saving" class="btn btn-primary text-sm">
                    <span x-show="saving">در حال ذخیره...</span>
                    <span x-show="!saving" x-text="modalMode === 'edit' ? 'ذخیره تغییرات' : 'ثبت سرور'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

</div>
@endsection
