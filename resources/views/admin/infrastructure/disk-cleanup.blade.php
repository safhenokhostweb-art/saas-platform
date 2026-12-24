@extends('layouts.admin')
@section('content')
<div class="container">
    <h1>پاک‌سازی بکاپ‌ها و فایل‌های اضافی سرور</h1>
    <form id="f">
        <select name="mode">
            <option value="1d">قدیمی‌تر از ۱ روز</option>
            <option value="3d">قدیمی‌تر از ۳ روز</option>
            <option value="7d">قدیمی‌تر از ۷ روز</option>
            <option value="14d">قدیمی‌تر از ۱۴ روز</option>
            <option value="30d">ماهانه (۳۰ روز)</option>
            <option value="all_eligible">حذف کلی واجد شرایط</option>
        </select>
        <button type="button" onclick="preview()">پیش‌نمایش</button>
    </form>
    <div id="preview"></div>
    <h2>تاریخچه</h2>
    <table class="table">
        <thead><tr><th>زمان</th><th>حالت</th><th>تعداد</th><th>حجم آزاد</th><th>وضعیت</th></tr></thead>
        <tbody>
        @foreach($logs as $l)
            <tr>
                <td>{{ $l->created_at }}</td>
                <td>{{ $l->mode }}</td>
                <td>{{ $l->deleted_count }}</td>
                <td>{{ $l->freed_bytes }}</td>
                <td>{{ $l->status }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection