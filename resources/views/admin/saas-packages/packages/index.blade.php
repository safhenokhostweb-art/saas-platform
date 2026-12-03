@extends('layouts.admin')

@section('header', 'پکیج‌ها و محصولات طراحی سایت')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.saas-packages.packages.create') }}" class="btn btn-primary">افزودن پکیج / محصول</a>
        <a href="{{ route('admin.saas-packages.categories.index') }}" class="btn btn-secondary">دسته‌بندی‌ها</a>
        <a href="{{ route('admin.saas-packages.orders.index') }}" class="btn btn-secondary">سفارش‌های دریافتی</a>
    </div>

    <form method="get" action="{{ route('admin.saas-packages.packages.index') }}" class="flex flex-wrap items-center gap-2">
        <input type="text" name="q" value="{{ request('q') }}" class="form-control" style="min-width:14rem" placeholder="جستجو در عنوان یا نامک">
        <select name="category" class="form-control" style="min-width:12rem">
            <option value="">همه دسته‌ها</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->title }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-secondary">فیلتر</button>
    </form>
</div>

<div class="bg-white rounded-2xl shadow overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="p-3 text-right">عنوان</th>
                <th class="p-3 text-right">دسته</th>
                <th class="p-3 text-right">قیمت</th>
                <th class="p-3 text-right">حالت فروش</th>
                <th class="p-3 text-right">دوره</th>
                <th class="p-3 text-right">ویژه</th>
                <th class="p-3 text-right">وضعیت</th>
                <th class="p-3 text-right">عملیات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($packages as $package)
                <tr class="border-t hover:bg-gray-50 align-top">
                    <td class="p-3">
                        <div class="font-medium">{{ $package->title }}</div>
                        <div class="text-xs text-gray-500 font-mono">{{ $package->slug }}</div>
                    </td>
                    <td class="p-3">{{ $package->category?->title ?? '—' }}</td>
                    <td class="p-3">
                        @if($package->has_discount)
                            <div class="text-gray-400 line-through text-xs">{{ number_format($package->price) }}</div>
                            <div class="font-medium text-green-700">{{ number_format($package->effective_price) }} تومان</div>
                        @else
                            <div class="font-medium">{{ number_format($package->price) }} تومان</div>
                        @endif
                    </td>
                    <td class="p-3">
                        <span class="inline-flex px-2 py-0.5 rounded text-xs {{ $package->checkout_mode === \App\Models\SaasPackage::CHECKOUT_DIRECT ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800' }}">
                            {{ $package->checkout_mode_label }}
                        </span>
                    </td>
                    <td class="p-3 text-xs">{{ $package->billing_cycle_label }}</td>
                    <td class="p-3">
                        @if($package->is_featured)
                            <span class="inline-flex px-2 py-0.5 rounded text-xs bg-purple-100 text-purple-800">ویژه</span>
                        @else
                            <span class="text-gray-400 text-xs">—</span>
                        @endif
                    </td>
                    <td class="p-3">
                        <span class="inline-flex px-2 py-0.5 rounded text-xs {{ $package->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500' }}">
                            {{ $package->is_active ? 'فعال' : 'غیرفعال' }}
                        </span>
                    </td>
                    <td class="p-3 flex flex-col gap-1">
                        <a href="{{ route('admin.saas-packages.packages.edit', $package) }}" class="text-indigo-600 hover:underline text-xs">ویرایش</a>
                        <form method="POST" action="{{ route('admin.saas-packages.packages.destroy', $package) }}" onsubmit="return confirm('این پکیج حذف شود؟')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:underline text-xs">حذف</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="p-6 text-center text-gray-500">پکیجی تعریف نشده است.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">
    {{ $packages->links() }}
</div>
@endsection
