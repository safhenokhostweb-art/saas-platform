@extends('layouts.admin')
@section('content')
<div class="container">
    <h1>مدیریت بکاپ‌ها</h1>
    <table class="table">
        <thead><tr><th>نام</th><th>نوع</th><th>حجم</th><th>تاریخ</th><th></th></tr></thead>
        <tbody>
        @foreach($backups as $b)
            <tr>
                <td>{{ $b['name'] }}</td>
                <td>{{ $b['type'] }}</td>
                <td>{{ $b['size_human'] }}</td>
                <td>{{ $b['modified'] }}</td>
                <td><button onclick="del('{{ $b['path'] }}')">حذف</button></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection