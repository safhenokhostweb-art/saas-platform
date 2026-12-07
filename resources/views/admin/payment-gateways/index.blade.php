@extends('layouts.admin')

@section('title', 'درگاه‌های پرداخت بانکی')
@section('header', 'درگاه‌های پرداخت بانکی')

@section('content')
<div class="flex items-center justify-between gap-3 flex-wrap mb-4">
    <p class="text-sm text-slate-600">مدیریت درگاه‌های پرداخت پلتفرم و تخصیص به سایت‌ها (زرین‌پال، آی‌دی‌پی، بانک ملی)</p>
    <a href="{{ route('admin.payment-gateways.create') }}" class="btn btn-primary">افزودن درگاه جدید</a>
</div>

<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
            <tr>
                <th class="p-3.5 text-right font-semibold">نام درگاه</th>
                <th class="p-3.5 text-right font-semibold">نوع</th>
                <th class="p-3.5 text-right font-semibold">محیط</th>
                <th class="p-3.5 text-right font-semibold">وضعیت</th>
                <th class="p-3.5 text-right font-semibold">پیش‌فرض</th>
                <th class="p-3.5 text-right font-semibold">ترتیب</th>
                <th class="p-3.5 text-right font-semibold">عملیات</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($gateways as $gw)
                @php
                    $isSandbox = !empty(($gw->config ?? [])['sandbox']);
                    $driverBadge = match($gw->driver) {
                        \App\Models\PaymentGateway::DRIVER_MELLI => 'bg-rose-50 text-rose-700 border-rose-200',
                        \App\Models\PaymentGateway::DRIVER_IDPAY => 'bg-amber-50 text-amber-700 border-amber-200',
                        default => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                    };
                @endphp
                <tr class="hover:bg-slate-50/70 transition">
                    <td class="p-3.5 font-semibold text-slate-800">{{ $gw->name }}</td>
                    <td class="p-3.5">
                        <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $driverBadge }}">
                            {{ $gw->driver_label }}
                        </span>
                    </td>
                    <td class="p-3.5">
                        @if($isSandbox)
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700">تست (سندباکس)</span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">عملیاتی</span>
                        @endif
                    </td>
                    <td class="p-3.5">
                        @if($gw->is_active)
                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">فعال</span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-500">غیرفعال</span>
                        @endif
                    </td>
                    <td class="p-3.5">
                        @if($gw->is_default)
                            <span class="inline-flex items-center rounded-full bg-indigo-600 px-2.5 py-0.5 text-xs font-semibold text-white">پیش‌فرض</span>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="p-3.5 text-slate-600 font-mono text-xs">{{ $gw->sort_order }}</td>
                    <td class="p-3.5">
                        <div class="flex items-center gap-3">
                            <a href="{{ route('admin.payment-gateways.edit', $gw) }}" class="text-indigo-600 hover:text-indigo-800 font-medium">ویرایش</a>
                            @if(!$gw->invoices()->exists())
                                <form method="POST" action="{{ route('admin.payment-gateways.destroy', $gw) }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:text-red-800 font-medium" onclick="return confirm('آیا از حذف این درگاه مطمئن هستید؟');">حذف</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="p-8 text-center text-slate-500">
                        هنوز درگاهی تعریف نشده است. برای شروع روی «افزودن درگاه جدید» کلیک کنید.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@include('admin.payment-gateways.guide')
@endsection
