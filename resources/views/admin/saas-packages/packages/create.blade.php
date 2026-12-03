@extends('layouts.admin')

@section('header', 'افزودن پکیج / محصول طراحی سایت')

@section('content')
<form action="{{ route('admin.saas-packages.packages.store') }}" method="post">
    @csrf
    @include('admin.saas-packages.packages._form', ['package' => null])
</form>
@endsection
