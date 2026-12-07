@extends('layouts.admin')

@section('title', 'ویرایش درگاه: ' . $paymentGateway->name)
@section('header', 'ویرایش درگاه: ' . $paymentGateway->name)

@section('content')
<div class="max-w-3xl mx-auto">
    <div class="mb-4 flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-2 text-sm text-slate-600">
            <span>نوع فعلی:</span>
            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                {{ $paymentGateway->driver_label }}
            </span>
        </div>
        <a href="{{ route('admin.payment-gateways.index') }}" class="btn btn-secondary btn-sm">بازگشت به فهرست</a>
    </div>

    <form method="POST" action="{{ route('admin.payment-gateways.update', $paymentGateway) }}" class="space-y-6">
        @csrf
        @method('PUT')
        @include('admin.payment-gateways._form', ['paymentGateway' => $paymentGateway])

        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="{{ route('admin.payment-gateways.index') }}" class="btn btn-secondary">انصراف</a>
            <button type="submit" class="btn btn-primary">بروزرسانی و ذخیره تنظیمات</button>
        </div>
    </form>
</div>
@endsection
