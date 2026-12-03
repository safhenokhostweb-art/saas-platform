@extends('layouts.admin')

@section('header', 'جزئیات سفارش ' . $order->order_number)

@section('content')
<div class="mb-4">
    <a href="{{ route('admin.saas-packages.orders.index') }}" class="btn btn-secondary">بازگشت به سفارش‌ها</a>
</div>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="lg:col-span-2 card p-4">
        <h3 class="font-bold mb-3">اطلاعات سفارش</h3>
        <dl class="grid gap-2 md:grid-cols-2 text-sm">
            <div><dt class="text-gray-500">شماره سفارش</dt><dd class="font-mono">{{ $order->order_number }}</dd></div>
            <div><dt class="text-gray-500">تاریخ ثبت</dt><dd>{{ $order->created_at?->format('Y/m/d H:i') }}</dd></div>
            <div><dt class="text-gray-500">پکیج</dt><dd>{{ $order->package?->title ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">دسته</dt><dd>{{ $order->package?->category?->title ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">مبلغ</dt><dd>{{ number_format($order->amount) }} تومان</dd></div>
            <div><dt class="text-gray-500">حالت فروش</dt><dd>{{ $order->checkout_mode_label }}</dd></div>
            <div><dt class="text-gray-500">وضعیت پرداخت</dt><dd>{{ $order->payment_status_label }}</dd></div>
            <div><dt class="text-gray-500">کد رهگیری درگاه</dt><dd class="font-mono text-xs">{{ $order->gateway_ref ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">وضعیت سفارش</dt><dd>{{ $order->status_label }}</dd></div>
            <div><dt class="text-gray-500">سایت ویترین</dt><dd>{{ $order->site?->title ?? $order->site?->domain ?? '—' }}</dd></div>
        </dl>

        <h3 class="font-bold mt-5 mb-3">اطلاعات مشتری</h3>
        <dl class="grid gap-2 md:grid-cols-2 text-sm">
            <div><dt class="text-gray-500">نام</dt><dd>{{ $order->customer_name }}</dd></div>
            <div><dt class="text-gray-500">موبایل</dt><dd class="font-mono">{{ $order->customer_phone }}</dd></div>
            <div><dt class="text-gray-500">ایمیل</dt><dd class="font-mono">{{ $order->customer_email ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">دامنه / کسب‌وکار</dt><dd>{{ $order->domain_or_business ?: '—' }}</dd></div>
        </dl>

        @if($order->notes)
            <h3 class="font-bold mt-5 mb-2">توضیحات مشتری</h3>
            <p class="text-sm whitespace-pre-line bg-gray-50 rounded-lg p-3">{{ $order->notes }}</p>
        @endif
    </div>

    <div class="card p-4">
        <h3 class="font-bold mb-3">مدیریت سفارش</h3>
        @if($errors->any())
            <div class="mb-3 rounded-lg bg-red-50 text-red-700 p-3 text-sm">
                <ul class="list-disc pr-5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="post" action="{{ route('admin.saas-packages.orders.update', $order) }}">
            @csrf
            @method('PATCH')

            <div class="form-group mb-3">
                <label class="form-label">وضعیت سفارش</label>
                <select name="status" class="form-control">
                    @foreach(['new' => 'جدید', 'in_review' => 'در حال بررسی', 'in_progress' => 'در حال انجام', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغو‌شده'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $order->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group mb-3">
                <label class="form-label">وضعیت پرداخت</label>
                <select name="payment_status" class="form-control">
                    @foreach(['unpaid' => 'پرداخت‌نشده', 'paid' => 'پرداخت‌شده', 'failed' => 'ناموفق'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('payment_status', $order->payment_status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group mb-3">
                <label class="form-label">یادداشت ادمین</label>
                <textarea name="admin_notes" class="form-control" rows="5">{{ old('admin_notes', $order->admin_notes) }}</textarea>
            </div>

            <button type="submit" class="btn btn-primary">ذخیره تغییرات</button>
        </form>
    </div>
</div>
@endsection
