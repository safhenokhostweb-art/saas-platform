@extends('layouts.admin')

@section('header', 'دسته‌بندی پکیج‌ها و محصولات طراحی سایت')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <a href="{{ route('admin.saas-packages.categories.create') }}" class="btn btn-primary">افزودن دسته‌بندی جدید</a>
    <a href="{{ route('admin.saas-packages.packages.index') }}" class="btn btn-secondary">بازگشت به پکیج‌ها</a>
</div>

<div class="bg-white rounded-2xl shadow overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="p-3 text-right">عنوان</th>
                <th class="p-3 text-right">نامک</th>
                <th class="p-3 text-right">تعداد پکیج</th>
                <th class="p-3 text-right">ترتیب</th>
                <th class="p-3 text-right">وضعیت</th>
                <th class="p-3 text-right">عملیات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($categories as $category)
                <tr class="border-t hover:bg-gray-50">
                    <td class="p-3 font-medium">{{ $category->title }}</td>
                    <td class="p-3 font-mono text-xs text-gray-500">{{ $category->slug }}</td>
                    <td class="p-3">{{ $category->packages_count }}</td>
                    <td class="p-3">{{ $category->sort_order }}</td>
                    <td class="p-3">
                        <span class="inline-flex px-2 py-0.5 rounded text-xs {{ $category->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500' }}">
                            {{ $category->is_active ? 'فعال' : 'غیرفعال' }}
                        </span>
                    </td>
                    <td class="p-3 flex gap-2">
                        <a href="{{ route('admin.saas-packages.categories.edit', $category) }}" class="text-indigo-600 hover:underline text-xs">ویرایش</a>
                        <form method="POST" action="{{ route('admin.saas-packages.categories.destroy', $category) }}" onsubmit="return confirm('حذف شود؟ پکیج‌های این دسته بدون دسته‌بندی می‌شوند.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:underline text-xs">حذف</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="p-6 text-center text-gray-500">دسته‌بندی‌ای تعریف نشده است.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
