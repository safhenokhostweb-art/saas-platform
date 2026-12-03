@extends('layouts.admin')

@section('header', 'ویرایش پکیج / محصول طراحی سایت')

@section('content')
<form action="{{ route('admin.saas-packages.packages.update', $package) }}" method="post">
    @csrf
    @method('PUT')
    @include('admin.saas-packages.packages._form', ['package' => $package])
</form>
@endsection
