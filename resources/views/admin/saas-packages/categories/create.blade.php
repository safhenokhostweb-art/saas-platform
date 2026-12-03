@extends('layouts.admin')

@section('header', 'افزودن دسته‌بندی پکیج')

@section('content')
<form action="{{ route('admin.saas-packages.categories.store') }}" method="post">
    @csrf
    @include('admin.saas-packages.categories._form', ['category' => null])
</form>
@endsection
