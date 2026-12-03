@extends('layouts.admin')

@section('header', 'ویرایش دسته‌بندی پکیج')

@section('content')
<form action="{{ route('admin.saas-packages.categories.update', $category) }}" method="post">
    @csrf
    @method('PUT')
    @include('admin.saas-packages.categories._form', ['category' => $category])
</form>
@endsection
