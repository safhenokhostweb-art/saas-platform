@extends('layouts.admin')

@section('header', 'سرورهای دیتابیس')

@section('content')
@include('admin.infrastructure.partials.crud-modal-js')

<div x-data="infraResourceCrud({
    storeUrl: @js(route('admin.infrastructure.databases.store')),
    updateUrlTemplate: @js(route('admin.infrastructure.databases.update', '__ID__')),
    defaults: {
        id: null,
        name: '',
        server_id: '',
        engine: 'mysql',
        version: '',
        host: '',
        port: '',
        environment: 'production',
        status: 'online',
        size_mb: '',
        size_mb_prev_month: '',
        active_connections: '',
        max_connections: '',
        last_backup_at: '',
        backup_storage: '',
        backup_frequency: '',
        replication_enabled: false,
        replication_role: '',
        notes: '',
        is_active: true,
    }
})" @keydown.escape.window="closeModal()">

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900">مدیریت دیتابیس‌ها</h1>
        <p class="text-sm text-gray-500">موجودی سرورهای دیتابیس، نسخه، اندازه و پشتیبان‌گیری</p>
    </div>
    <a href="{{ route('admin.infrastructure.databases.create') }}"
       @click.prevent="openCreate()"
       class="btn btn-primary text-sm whitespace-nowrap">
        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        افزودن سرور دیتابیس
    </a>
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">نام / موتور</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">محیط</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">اندازه</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">کانکشن‌ها</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">پشتیبان‌گیری</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">رپلیکاسیون</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">وضعیت</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">عملیات</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($databases as $db)
            @php
                $rowPayload = [
                    'id' => $db->id,
                    'name' => $db->name,
                    'server_id' => $db->server_id ? (string) $db->server_id : '',
                    'engine' => $db->engine ?? 'mysql',
                    'version' => $db->version ?? '',
                    'host' => $db->host ?? '',
                    'port' => $db->port ?? '',
                    'environment' => $db->environment ?? 'production',
                    'status' => $db->status ?? 'online',
                    'size_mb' => $db->size_mb ?? '',
                    'size_mb_prev_month' => $db->size_mb_prev_month ?? '',
                    'active_connections' => $db->active_connections ?? '',
                    'max_connections' => $db->max_connections ?? '',
                    'last_backup_at' => $db->last_backup_at ? \App\Helpers\Jalali::format($db->last_backup_at, 'Y/m/d H:i') : '',
                    'backup_storage' => $db->backup_storage ?? '',
                    'backup_frequency' => $db->backup_frequency ?? '',
                    'replication_enabled' => (bool) $db->replication_enabled,
                    'replication_role' => $db->replication_role ?? '',
                    'notes' => $db->notes ?? '',
                    'is_active' => (bool) $db->is_active,
                ];
            @endphp
            <tr class="hover:bg-gray-50/50 transition-colors">
                <td class="py-3 px-4">
                    <div class="font-semibold text-gray-800">{{ $db->name }}</div>
                    <div class="text-xs text-gray-400">{{ strtoupper($db->engine) }}{{ $db->version ? ' ' . $db->version : '' }}</div>
                    @if($db->server)<div class="text-xs text-gray-400">سرور: {{ $db->server->name }}</div>@endif
                </td>
                <td class="py-3 px-4">
                    @php $envColors = ['production' => 'bg-green-100 text-green-700', 'staging' => 'bg-yellow-100 text-yellow-700', 'development' => 'bg-blue-100 text-blue-700']; $envLabels = ['production' => 'پروداکشن', 'staging' => 'استیجینگ', 'development' => 'دولاپمنت']; @endphp
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $envColors[$db->environment] ?? 'bg-gray-100 text-gray-600' }}">{{ $envLabels[$db->environment] ?? $db->environment }}</span>
                </td>
                <td class="py-3 px-4 text-xs text-gray-600">
                    {{ $db->size_gb !== null ? num_fa($db->size_gb, 1) . ' GB' : '—' }}
                    @if($db->monthly_growth_mb !== null)
                    <div class="text-gray-400">رشد: {{ $db->monthly_growth_mb >= 0 ? '+' : '' }}@numFa($db->monthly_growth_mb) MB/ماه</div>
                    @endif
                </td>
                <td class="py-3 px-4 text-xs text-gray-600">
                    @if($db->active_connections !== null)
                        {{ \App\Helpers\NumberHelper::formatFa($db->active_connections) }}
                        @if($db->max_connections) / {{ \App\Helpers\NumberHelper::formatFa($db->max_connections) }} @endif
                    @else —@endif
                </td>
                <td class="py-3 px-4 text-xs text-gray-600">
                    {{ $db->last_backup_at ? \App\Helpers\Jalali::formatFa($db->last_backup_at, 'Y/m/d') : '—' }}
                    @if($db->backup_frequency)<div class="text-gray-400">{{ $db->backup_frequency }}</div>@endif
                </td>
                <td class="py-3 px-4">
                    @if($db->replication_enabled)
                        <span class="px-2 py-0.5 rounded-full text-xs bg-indigo-50 text-indigo-700">{{ $db->replication_role === 'primary' ? 'Primary' : 'Replica' }}</span>
                    @else
                        <span class="text-gray-400 text-xs">—</span>
                    @endif
                </td>
                <td class="py-3 px-4">
                    @php $stC = ['online'=>'bg-green-100 text-green-700','offline'=>'bg-red-100 text-red-700','degraded'=>'bg-yellow-100 text-yellow-700','maintenance'=>'bg-blue-100 text-blue-700']; $stL = ['online'=>'آنلاین','offline'=>'آفلاین','degraded'=>'ضعیف','maintenance'=>'تعمیرات']; @endphp
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $stC[$db->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $stL[$db->status] ?? $db->status }}</span>
                </td>
                <td class="py-3 px-4">
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.infrastructure.databases.edit', $db) }}"
                           @click.prevent="openEdit(@js($rowPayload))"
                           class="text-indigo-600 hover:text-indigo-800 text-xs font-medium">ویرایش</a>
                        <form method="POST" action="{{ route('admin.infrastructure.databases.destroy', $db) }}" onsubmit="return confirm('حذف شود؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-red-500 hover:text-red-700 text-xs font-medium">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="8" class="py-12 text-center text-gray-400 text-sm">هنوز سرور دیتابیسی ثبت نشده است.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

{{-- Edit / Create Modal --}}
<div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" @click.self="closeModal()">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden" @click.stop>
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
            <h3 class="font-bold text-gray-900" x-text="modalMode === 'edit' ? 'ویرایش دیتابیس: ' + form.name : 'افزودن سرور دیتابیس'"></h3>
            <button type="button" @click="closeModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">✕</button>
        </div>

        <form @submit.prevent="submitForm()" class="flex-1 overflow-y-auto p-6 space-y-5">
            <div x-show="formError" class="alert alert-danger text-sm mb-0" x-text="formError"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label text-xs">نام <span class="text-red-500">*</span></label>
                    <input type="text" x-model="form.name" required class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">موتور <span class="text-red-500">*</span></label>
                    <select x-model="form.engine" class="form-select text-sm">
                        <option value="mysql">MySQL</option>
                        <option value="pgsql">PostgreSQL</option>
                        <option value="sqlite">SQLite</option>
                        <option value="redis">Redis</option>
                        <option value="mongodb">MongoDB</option>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">نسخه</label>
                    <input type="text" x-model="form.version" dir="ltr" placeholder="8.0.35" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">سرور مرتبط</label>
                    <select x-model="form.server_id" class="form-select text-sm">
                        <option value="">— انتخاب سرور —</option>
                        @foreach(($servers ?? collect()) as $server)
                        <option value="{{ $server->id }}">{{ $server->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">هاست اتصال</label>
                    <input type="text" x-model="form.host" dir="ltr" placeholder="127.0.0.1" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">پورت</label>
                    <input type="number" x-model="form.port" dir="ltr" placeholder="3306" class="form-control text-sm">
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
                    <label class="form-label text-xs">وضعیت <span class="text-red-500">*</span></label>
                    <select x-model="form.status" class="form-select text-sm">
                        <option value="online">آنلاین</option>
                        <option value="offline">آفلاین</option>
                        <option value="degraded">ضعیف</option>
                        <option value="maintenance">تعمیرات</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 border-t border-gray-100 pt-4">
                <div>
                    <label class="form-label text-xs">اندازه فعلی (MB)</label>
                    <input type="number" x-model="form.size_mb" min="0" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">اندازه ماه قبل (MB)</label>
                    <input type="number" x-model="form.size_mb_prev_month" min="0" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">کانکشن فعال</label>
                    <input type="number" x-model="form.active_connections" min="0" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">حداکثر کانکشن</label>
                    <input type="number" x-model="form.max_connections" min="0" class="form-control text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="form-label text-xs">آخرین پشتیبان‌گیری</label>
                    <input type="text" x-model="form.last_backup_at" dir="ltr" placeholder="1405/09/10 14:30" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">مقصد پشتیبان</label>
                    <input type="text" x-model="form.backup_storage" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">دوره پشتیبان‌گیری</label>
                    <input type="text" x-model="form.backup_frequency" class="form-control text-sm">
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-6">
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                    <input type="checkbox" x-model="form.replication_enabled" class="rounded border-gray-300 text-indigo-600">
                    <span>رپلیکاسیون فعال است</span>
                </label>
                <select x-model="form.replication_role" class="form-select text-sm w-40">
                    <option value="">— نقش —</option>
                    <option value="primary">Primary</option>
                    <option value="replica">Replica</option>
                </select>
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                    <input type="checkbox" x-model="form.is_active" class="rounded border-gray-300 text-indigo-600">
                    <span>سرور فعال است</span>
                </label>
            </div>

            <div>
                <label class="form-label text-xs">یادداشت</label>
                <textarea x-model="form.notes" rows="2" class="form-control text-sm"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" @click="closeModal()" class="btn btn-outline-secondary text-sm">انصراف</button>
                <button type="submit" :disabled="saving" class="btn btn-primary text-sm">
                    <span x-show="saving">در حال ذخیره...</span>
                    <span x-show="!saving" x-text="modalMode === 'edit' ? 'ذخیره تغییرات' : 'ثبت سرور دیتابیس'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

</div>
@endsection
