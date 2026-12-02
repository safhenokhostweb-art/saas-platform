@extends('layouts.admin')

@section('header', 'استوریج')

@section('content')
@include('admin.infrastructure.partials.crud-modal-js')

<div x-data="infraResourceCrud({
    storeUrl: @js(route('admin.infrastructure.storage.store')),
    updateUrlTemplate: @js(route('admin.infrastructure.storage.update', '__ID__')),
    defaults: {
        id: null,
        name: '',
        driver: 'local',
        endpoint: '',
        bucket: '',
        region: '',
        disk_name: '',
        purpose: 'primary',
        capacity_gb: '',
        used_gb: '',
        used_gb_prev_month: '',
        monthly_cost: '',
        last_measured_at: '',
        status: 'active',
        notes: '',
        is_active: true,
    }
})" @keydown.escape.window="closeModal()">

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900">مدیریت استوریج</h1>
        <p class="text-sm text-gray-500">پروایدرها، ظرفیت، مصرف و رشد ماهانه</p>
    </div>
    <button type="button"
            @click.prevent.stop="openCreate()"
            class="btn btn-primary text-sm whitespace-nowrap">
        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        افزودن سرویس استوریج
    </button>
</div>

{{-- Summary --}}
@if($totalCapacityGb)
<div class="bg-white rounded-xl border border-gray-200 p-4 mb-6">
    <div class="flex items-center justify-between mb-2">
        <span class="text-sm font-medium text-gray-600">مصرف کل</span>
        <span class="text-sm text-gray-500">@numFa($totalUsedGb) / @numFa($totalCapacityGb) GB</span>
    </div>
    <div class="h-3 rounded-full bg-gray-100 overflow-hidden">
        @php $overallPercent = $totalCapacityGb ? round(($totalUsedGb / $totalCapacityGb) * 100) : 0; @endphp
        <div class="h-full rounded-full {{ $overallPercent >= 90 ? 'bg-red-500' : ($overallPercent >= 70 ? 'bg-amber-500' : 'bg-emerald-500') }}"
             style="width: {{ min($overallPercent, 100) }}%"></div>
    </div>
    <p class="text-xs text-gray-400 mt-1">{{ \App\Helpers\NumberHelper::formatFa($overallPercent) }}% استفاده‌شده</p>
</div>
@endif

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">نام / درایور</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">هدف</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">ظرفیت / مصرف</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">رشد ماهانه</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">دیسک Laravel</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">وضعیت</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">عملیات</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($providers as $p)
            @php
                $usagePct = $p->usage_percent;
                $rowPayload = [
                    'id' => $p->id,
                    'name' => $p->name,
                    'driver' => $p->driver ?? 'local',
                    'endpoint' => $p->endpoint ?? '',
                    'bucket' => $p->bucket ?? '',
                    'region' => $p->region ?? '',
                    'disk_name' => $p->disk_name ?? '',
                    'purpose' => $p->purpose ?? 'primary',
                    'capacity_gb' => $p->capacity_gb ?? '',
                    'used_gb' => $p->used_gb ?? '',
                    'used_gb_prev_month' => $p->used_gb_prev_month ?? '',
                    'monthly_cost' => $p->monthly_cost ?? '',
                    'last_measured_at' => $p->last_measured_at ? \App\Helpers\Jalali::format($p->last_measured_at, 'Y/m/d') : '',
                    'status' => $p->status ?? 'active',
                    'notes' => $p->notes ?? '',
                    'is_active' => (bool) $p->is_active,
                ];
            @endphp
            <tr class="hover:bg-gray-50/50 transition-colors {{ $usagePct !== null && $usagePct >= 90 ? 'bg-red-50/30' : '' }}">
                <td class="py-3 px-4">
                    <div class="font-semibold text-gray-800">{{ $p->name }}</div>
                    <div class="text-xs text-gray-400">{{ strtoupper($p->driver) }}{{ $p->endpoint ? ' · ' . parse_url($p->endpoint, PHP_URL_HOST) : '' }}</div>
                    @if($p->bucket)<div class="text-xs text-gray-400">Bucket: {{ $p->bucket }}</div>@endif
                </td>
                <td class="py-3 px-4">
                    @php $pColors = ['primary'=>'bg-indigo-50 text-indigo-700','backup'=>'bg-blue-50 text-blue-700','cdn'=>'bg-sky-50 text-sky-700','tenant-uploads'=>'bg-violet-50 text-violet-700','exports'=>'bg-amber-50 text-amber-700']; $pLabels = ['primary'=>'اصلی','backup'=>'بکاپ','cdn'=>'CDN','tenant-uploads'=>'آپلود تِننت','exports'=>'خروجی']; @endphp
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $pColors[$p->purpose] ?? 'bg-gray-100 text-gray-600' }}">{{ $pLabels[$p->purpose] ?? $p->purpose }}</span>
                </td>
                <td class="py-3 px-4">
                    @if($p->capacity_gb)
                    <div class="text-xs font-medium text-gray-700">@numFa($p->used_gb ?? 0) / @numFa($p->capacity_gb) GB</div>
                    @if($usagePct !== null)
                    <div class="h-1.5 rounded-full bg-gray-100 overflow-hidden mt-1 w-24">
                        <div class="h-full rounded-full {{ $usagePct >= 90 ? 'bg-red-500' : ($usagePct >= 70 ? 'bg-amber-500' : 'bg-emerald-500') }}"
                             style="width: {{ min($usagePct, 100) }}%"></div>
                    </div>
                    <div class="text-xs text-gray-400 mt-0.5">{{ $usagePct }}%</div>
                    @endif
                    @else
                        <span class="text-gray-400">—</span>
                    @endif
                </td>
                <td class="py-3 px-4 text-xs text-gray-600">
                    {{ $p->monthly_growth_gb !== null ? (($p->monthly_growth_gb >= 0 ? '+' : '') . num_fa($p->monthly_growth_gb) . ' GB') : '—' }}
                </td>
                <td class="py-3 px-4">
                    @if($p->disk_name)
                        <code class="text-xs bg-gray-100 px-2 py-0.5 rounded text-gray-700">{{ $p->disk_name }}</code>
                    @else
                        <span class="text-gray-400 text-xs">—</span>
                    @endif
                </td>
                <td class="py-3 px-4">
                    @php $stC = ['active'=>'bg-green-100 text-green-700','degraded'=>'bg-yellow-100 text-yellow-700','full'=>'bg-red-100 text-red-700','inactive'=>'bg-gray-100 text-gray-600']; $stL = ['active'=>'فعال','degraded'=>'ضعیف','full'=>'پر','inactive'=>'غیرفعال']; @endphp
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $stC[$p->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $stL[$p->status] ?? $p->status }}</span>
                </td>
                <td class="py-3 px-4">
                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click.prevent.stop="openEdit(@js($rowPayload))"
                                class="text-indigo-600 hover:text-indigo-800 text-xs font-medium cursor-pointer bg-transparent border-0 p-0">ویرایش</button>
                        <form method="POST" action="{{ route('admin.infrastructure.storage.destroy', $p) }}" onsubmit="return confirm('حذف شود؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-red-500 hover:text-red-700 text-xs font-medium">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="py-12 text-center text-gray-400 text-sm">هنوز سرویس استوریجی ثبت نشده است.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

{{-- Edit / Create Modal --}}
<div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" @click.self="closeModal()">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden" @click.stop>
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
            <h3 class="font-bold text-gray-900" x-text="modalMode === 'edit' ? 'ویرایش استوریج: ' + form.name : 'افزودن سرویس استوریج'"></h3>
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
                    <label class="form-label text-xs">درایور <span class="text-red-500">*</span></label>
                    <select x-model="form.driver" class="form-select text-sm">
                        <option value="local">Local</option>
                        <option value="s3">S3 (AWS)</option>
                        <option value="minio">MinIO</option>
                        <option value="ftp">FTP</option>
                        <option value="sftp">SFTP</option>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">Endpoint</label>
                    <input type="url" x-model="form.endpoint" dir="ltr" placeholder="https://s3.ir-thr-at1.arvanstorage.ir" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">Bucket</label>
                    <input type="text" x-model="form.bucket" dir="ltr" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">Region</label>
                    <input type="text" x-model="form.region" dir="ltr" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">نام دیسک Laravel</label>
                    <input type="text" x-model="form.disk_name" dir="ltr" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">هدف / نقش <span class="text-red-500">*</span></label>
                    <select x-model="form.purpose" class="form-select text-sm">
                        <option value="primary">اصلی</option>
                        <option value="backup">پشتیبان‌گیری</option>
                        <option value="cdn">CDN</option>
                        <option value="tenant-uploads">آپلود تِننت</option>
                        <option value="exports">خروجی / گزارش</option>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">وضعیت <span class="text-red-500">*</span></label>
                    <select x-model="form.status" class="form-select text-sm">
                        <option value="active">فعال</option>
                        <option value="degraded">ضعیف</option>
                        <option value="full">پر</option>
                        <option value="inactive">غیرفعال</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 border-t border-gray-100 pt-4">
                <div>
                    <label class="form-label text-xs">ظرفیت کل (GB)</label>
                    <input type="number" x-model="form.capacity_gb" min="0" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">مصرف فعلی (GB)</label>
                    <input type="number" x-model="form.used_gb" min="0" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">مصرف ماه قبل (GB)</label>
                    <input type="number" x-model="form.used_gb_prev_month" min="0" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">هزینه ماهانه</label>
                    <input type="number" x-model="form.monthly_cost" min="0" step="0.01" class="form-control text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label text-xs">تاریخ آخرین اندازه‌گیری</label>
                    <input type="text" x-model="form.last_measured_at" dir="ltr" placeholder="1405/09/10" class="form-control text-sm">
                </div>
                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                        <input type="checkbox" x-model="form.is_active" class="rounded border-gray-300 text-indigo-600">
                        <span>سرویس فعال است</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="form-label text-xs">یادداشت</label>
                <textarea x-model="form.notes" rows="2" class="form-control text-sm"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" @click="closeModal()" class="btn btn-outline-secondary text-sm">انصراف</button>
                <button type="submit" :disabled="saving" class="btn btn-primary text-sm">
                    <span x-show="saving">در حال ذخیره...</span>
                    <span x-show="!saving" x-text="modalMode === 'edit' ? 'ذخیره تغییرات' : 'ثبت سرویس'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

</div>
@endsection
