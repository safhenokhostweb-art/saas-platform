@extends('layouts.admin')

@section('header', 'هاستینگ')

@section('content')
@include('admin.infrastructure.partials.crud-modal-js')

<div x-data="infraResourceCrud({
    storeUrl: @js(route('admin.infrastructure.hosting.store')),
    updateUrlTemplate: @js(route('admin.infrastructure.hosting.update', '__ID__')),
    defaults: {
        id: null,
        name: '',
        server_id: '',
        provider: '',
        plan: '',
        account_email: '',
        panel_url: '',
        environment: 'production',
        cpu_cores_allocated: '',
        ram_gb_allocated: '',
        disk_gb_allocated: '',
        bandwidth_gb_allocated: '',
        monthly_cost: '',
        currency: 'IRR',
        billing_cycle_start: '',
        billing_cycle_end: '',
        next_renewal_at: '',
        status: 'active',
        notes: '',
    }
})" @keydown.escape.window="closeModal()">

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900">مدیریت هاستینگ</h1>
        <p class="text-sm text-gray-500">پروایدرها، پلن، تجدید و منابع تخصیص‌یافته</p>
    </div>
    <button type="button"
            @click.prevent.stop="openCreate()"
            class="btn btn-primary text-sm whitespace-nowrap">
        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        افزودن هاستینگ
    </button>
</div>

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto shadow-sm">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">نام / پروایدر</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">محیط</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">منابع</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">هزینه ماهانه</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">تجدید بعدی</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">وضعیت</th>
                <th class="text-right py-3 px-4 font-semibold text-gray-600">عملیات</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($hosting as $h)
            @php
                $rowPayload = [
                    'id' => $h->id,
                    'name' => $h->name,
                    'server_id' => $h->server_id ? (string) $h->server_id : '',
                    'provider' => $h->provider ?? '',
                    'plan' => $h->plan ?? '',
                    'account_email' => $h->account_email ?? '',
                    'panel_url' => $h->panel_url ?? '',
                    'environment' => $h->environment ?? 'production',
                    'cpu_cores_allocated' => $h->cpu_cores_allocated ?? '',
                    'ram_gb_allocated' => $h->ram_gb_allocated ?? '',
                    'disk_gb_allocated' => $h->disk_gb_allocated ?? '',
                    'bandwidth_gb_allocated' => $h->bandwidth_gb_allocated ?? '',
                    'monthly_cost' => $h->monthly_cost ?? '',
                    'currency' => $h->currency ?? 'IRR',
                    'billing_cycle_start' => $h->billing_cycle_start ? \App\Helpers\Jalali::format($h->billing_cycle_start, 'Y/m/d') : '',
                    'billing_cycle_end' => $h->billing_cycle_end ? \App\Helpers\Jalali::format($h->billing_cycle_end, 'Y/m/d') : '',
                    'next_renewal_at' => $h->next_renewal_at ? \App\Helpers\Jalali::format($h->next_renewal_at, 'Y/m/d') : '',
                    'status' => $h->status ?? 'active',
                    'notes' => $h->notes ?? '',
                ];
            @endphp
            <tr class="hover:bg-gray-50/50 transition-colors {{ $h->days_until_renewal !== null && $h->days_until_renewal <= 7 && $h->days_until_renewal >= 0 ? 'bg-amber-50/30' : '' }}">
                <td class="py-3 px-4">
                    <div class="font-semibold text-gray-800">{{ $h->name }}</div>
                    <div class="text-xs text-gray-500">{{ $h->provider }}{{ $h->plan ? ' · ' . $h->plan : '' }}</div>
                    @if($h->server)<div class="text-xs text-gray-400">سرور: {{ $h->server->name }}</div>@endif
                </td>
                <td class="py-3 px-4">
                    @php $envColors = ['production' => 'bg-green-100 text-green-700', 'staging' => 'bg-yellow-100 text-yellow-700', 'development' => 'bg-blue-100 text-blue-700']; $envLabels = ['production' => 'پروداکشن', 'staging' => 'استیجینگ', 'development' => 'دولاپمنت']; @endphp
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $envColors[$h->environment] ?? 'bg-gray-100 text-gray-600' }}">{{ $envLabels[$h->environment] ?? $h->environment }}</span>
                </td>
                <td class="py-3 px-4 text-xs text-gray-500">
                    @if($h->cpu_cores_allocated){{ \App\Helpers\NumberHelper::formatFa($h->cpu_cores_allocated) }} vCPU @endif
                    @if($h->ram_gb_allocated) · {{ \App\Helpers\NumberHelper::formatFa($h->ram_gb_allocated) }} GB @endif
                    @if($h->disk_gb_allocated) · {{ \App\Helpers\NumberHelper::formatFa($h->disk_gb_allocated) }} GB @endif
                    @if(!$h->cpu_cores_allocated && !$h->ram_gb_allocated)— @endif
                </td>
                <td class="py-3 px-4 text-sm font-semibold text-gray-700">
                    {{ $h->monthly_cost ? num_fa($h->monthly_cost) . ' ' . $h->currency : '—' }}
                </td>
                <td class="py-3 px-4 text-xs">
                    @if($h->next_renewal_at)
                        @if($h->days_until_renewal !== null && $h->days_until_renewal < 0)
                            <span class="text-red-600 font-bold">گذشته</span>
                        @elseif($h->days_until_renewal !== null && $h->days_until_renewal <= 7)
                            <span class="text-amber-600 font-semibold">{{ \App\Helpers\NumberHelper::formatFa($h->days_until_renewal) }} روز</span>
                        @else
                            <span class="text-gray-500">{{ \App\Helpers\Jalali::formatFa($h->next_renewal_at, 'Y/m/d') }}</span>
                        @endif
                    @else—@endif
                </td>
                <td class="py-3 px-4">
                    @php $stC = ['active'=>'bg-green-100 text-green-700','suspended'=>'bg-red-100 text-red-700','cancelled'=>'bg-gray-100 text-gray-600','pending'=>'bg-yellow-100 text-yellow-700']; $stL = ['active'=>'فعال','suspended'=>'معلق','cancelled'=>'لغو‌شده','pending'=>'در انتظار']; @endphp
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $stC[$h->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $stL[$h->status] ?? $h->status }}</span>
                </td>
                <td class="py-3 px-4">
                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click.prevent.stop="openEdit(@js($rowPayload))"
                                class="text-indigo-600 hover:text-indigo-800 text-xs font-medium cursor-pointer bg-transparent border-0 p-0">ویرایش</button>
                        <form method="POST" action="{{ route('admin.infrastructure.hosting.destroy', $h) }}" onsubmit="return confirm('حذف شود؟')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-red-500 hover:text-red-700 text-xs font-medium">حذف</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="py-12 text-center text-gray-400 text-sm">هنوز هاستینگی ثبت نشده است.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $hosting->links() }}</div>

{{-- Edit / Create Modal --}}
<div x-show="modalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs" @click.self="closeModal()">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden" @click.stop>
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50">
            <h3 class="font-bold text-gray-900" x-text="modalMode === 'edit' ? 'ویرایش هاستینگ: ' + form.name : 'افزودن سرویس هاستینگ'"></h3>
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
                    <label class="form-label text-xs">پروایدر <span class="text-red-500">*</span></label>
                    <input type="text" x-model="form.provider" required class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">پلن / نوع</label>
                    <input type="text" x-model="form.plan" class="form-control text-sm">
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
                        <option value="active">فعال</option>
                        <option value="suspended">معلق</option>
                        <option value="cancelled">لغو‌شده</option>
                        <option value="pending">در انتظار</option>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">ایمیل حساب</label>
                    <input type="email" x-model="form.account_email" dir="ltr" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">آدرس پنل مدیریت</label>
                    <input type="url" x-model="form.panel_url" dir="ltr" placeholder="https://..." class="form-control text-sm">
                </div>
            </div>

            <div class="border-t border-gray-100 pt-4">
                <h4 class="text-xs font-bold text-gray-700 mb-3">منابع اختصاص‌یافته</h4>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="form-label text-xs">vCPU</label>
                        <input type="number" x-model="form.cpu_cores_allocated" min="1" class="form-control text-sm">
                    </div>
                    <div>
                        <label class="form-label text-xs">RAM (GB)</label>
                        <input type="number" x-model="form.ram_gb_allocated" min="1" class="form-control text-sm">
                    </div>
                    <div>
                        <label class="form-label text-xs">دیسک (GB)</label>
                        <input type="number" x-model="form.disk_gb_allocated" min="1" class="form-control text-sm">
                    </div>
                    <div>
                        <label class="form-label text-xs">پهنای باند (GB)</label>
                        <input type="number" x-model="form.bandwidth_gb_allocated" min="0" class="form-control text-sm">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="form-label text-xs">هزینه ماهانه</label>
                    <input type="number" x-model="form.monthly_cost" min="0" step="0.01" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">ارز</label>
                    <input type="text" x-model="form.currency" maxlength="3" dir="ltr" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">تجدید بعدی (شمسی/میلادی)</label>
                    <input type="text" x-model="form.next_renewal_at" dir="ltr" placeholder="1405/10/01" class="form-control text-sm">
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
                    <span x-show="!saving" x-text="modalMode === 'edit' ? 'ذخیره تغییرات' : 'ثبت هاستینگ'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

</div>
@endsection
