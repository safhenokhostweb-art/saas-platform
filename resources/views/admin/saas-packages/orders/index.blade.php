@extends('layouts.admin')

@section('header', 'سفارش‌های پکیج‌ها و خدمات')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.saas-packages.packages.index') }}" class="btn btn-secondary">بازگشت به پکیج‌ها</a>
    </div>

    <form method="get" action="{{ route('admin.saas-packages.orders.index') }}" class="flex flex-wrap items-center gap-2">
        <input type="text" name="q" value="{{ request('q') }}" class="form-control" style="min-width:14rem" placeholder="شماره سفارش، نام، موبایل یا دامنه">
        <select name="status" class="form-control">
            <option value="">همه وضعیت‌ها</option>
            @foreach(['new' => 'جدید', 'in_review' => 'در حال بررسی', 'in_progress' => 'در حال انجام', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغو‌شده'] as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="payment_status" class="form-control">
            <option value="">همه پرداخت‌ها</option>
            @foreach(['unpaid' => 'پرداخت‌نشده', 'paid' => 'پرداخت‌شده', 'failed' => 'ناموفق'] as $value => $label)
                <option value="{{ $value }}" @selected(request('payment_status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-secondary">فیلتر</button>
    </form>
</div>

<div class="bg-white rounded-2xl shadow overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="p-3 text-right">شماره</th>
                <th class="p-3 text-right">پکیج</th>
                <th class="p-3 text-right">مشتری</th>
                <th class="p-3 text-right">دامنه / کسب‌وکار</th>
                <th class="p-3 text-right">مبلغ</th>
                <th class="p-3 text-right">پرداخت</th>
                <th class="p-3 text-right">وضعیت</th>
                <th class="p-3 text-right">تاریخ</th>
                <th class="p-3 text-right">جزئیات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($orders as $order)
                <tr class="border-t hover:bg-gray-50">
                    <td class="p-3 font-mono text-xs">{{ $order->order_number }}</td>
                    <td class="p-3">{{ $order->package?->title ?? '—' }}</td>
                    <td class="p-3">
                        <div class="font-medium">{{ $order->customer_name }}</div>
                        <div class="text-xs text-gray-500 font-mono">{{ $order->customer_phone }}</div>
                    </td>
                    <td class="p-3 text-xs">{{ $order->domain_or_business ?: '—' }}</td>
                    <td class="p-3">{{ number_format($order->amount) }} تومان</td>
                    <td class="p-3">
                        <span class="inline-flex px-2 py-0.5 rounded text-xs {{ $order->payment_status === 'paid' ? 'bg-green-100 text-green-800' : ($order->payment_status === 'failed' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">
                            {{ $order->payment_status_label }}
                        </span>
                    </td>
                    <td class="p-3">
                        <span class="inline-flex px-2 py-0.5 rounded text-xs bg-gray-100 text-gray-800">{{ $order->status_label }}</span>
                    </td>
                    <td class="p-3 text-xs">{{ $order->created_at?->format('Y/m/d H:i') }}</td>
                    <td class="p-3">
                        <a href="{{ route('admin.saas-packages.orders.show', $order) }}" class="text-indigo-600 hover:underline text-xs">مشاهده</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="p-6 text-center text-gray-500">سفارشی ثبت نشده است.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">
    {{ $orders->links() }}
</div>
@endsection
