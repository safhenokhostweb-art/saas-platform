@php($category = $category ?? null)
<div class="card p-4 max-w-2xl">
    @if($errors->any())
        <div class="mb-3 rounded-lg bg-red-50 text-red-700 p-3 text-sm">
            <ul class="list-disc pr-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="form-group mb-3">
        <label class="form-label">عنوان دسته‌بندی</label>
        <input type="text" name="title" class="form-control" value="{{ old('title', $category->title ?? '') }}" required>
    </div>

    <div class="form-group mb-3">
        <label class="form-label">نامک (slug) — اختیاری</label>
        <input type="text" name="slug" class="form-control" dir="ltr" value="{{ old('slug', $category->slug ?? '') }}" placeholder="website-design-packages">
        <small class="text-gray-500">اگر خالی بماند از عنوان ساخته می‌شود.</small>
    </div>

    <div class="form-group mb-3">
        <label class="form-label">آیکون (اختیاری)</label>
        <input type="text" name="icon" class="form-control" dir="ltr" value="{{ old('icon', $category->icon ?? '') }}" placeholder="layout">
    </div>

    <div class="form-group mb-3">
        <label class="form-label">توضیح</label>
        <textarea name="description" class="form-control" rows="3">{{ old('description', $category->description ?? '') }}</textarea>
    </div>

    <div class="form-group mb-3">
        <label class="form-label">ترتیب نمایش</label>
        <input type="number" name="sort_order" class="form-control" min="0" value="{{ old('sort_order', $category->sort_order ?? 0) }}">
    </div>

    <div class="form-group mb-4">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $category->is_active ?? true) ? 'checked' : '' }}>
            <span>فعال</span>
        </label>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">ذخیره</button>
        <a href="{{ route('admin.saas-packages.categories.index') }}" class="btn btn-secondary">انصراف</a>
    </div>
</div>
