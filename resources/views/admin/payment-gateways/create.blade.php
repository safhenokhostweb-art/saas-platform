@extends('layouts.admin')

@section('title', 'افزودن درگاه پرداخت')
@section('header', 'افزودن درگاه پرداخت بانکی')

@section('content')
<div class="max-w-3xl mx-auto">
    <div class="mb-4 flex items-center justify-between gap-3">
        <p class="text-sm text-slate-600">درگاه جدید را انتخاب کرده و کلیدهای اتصال آن را وارد کنید.</p>
        <a href="{{ route('admin.payment-gateways.index') }}" class="btn btn-secondary btn-sm">بازگشت به فهرست</a>
    </div>

    <form method="POST" action="{{ route('admin.payment-gateways.store') }}" class="space-y-6">
        @csrf
        @include('admin.payment-gateways._form')

        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="{{ route('admin.payment-gateways.index') }}" class="btn btn-secondary">انصراف</a>
            <button type="submit" class="btn btn-primary">ثبت و ذخیره درگاه</button>
        </div>
    </form>
</div>
@endsection
