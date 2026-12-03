@php
    $package = $package ?? null;
    $featureValues = old('features', $package?->feature_list ?? []);
    $featureValues = is_array($featureValues) ? array_values($featureValues) : [];
    if (empty($featureValues)) {
        $featureValues = [''];
    }
@endphp

<div class="card p-4 max-w-3xl">
    @if($errors->any())
        <div class="mb-3 rounded-lg bg-red-50 text-red-700 p-3 text-sm">
            <ul class="list-disc pr-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-3 md:grid-cols-2">
        <div class="form-group">
            <label class="form-label">دسته‌بندی</label>
            <select name="category_id" class="form-control">
                <option value="">بدون دسته‌بندی</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $package->category_id ?? '') === (string) $category->id)>{{ $category->title }}</option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label class="form-label">نامک (slug) — اختیاری</label>
            <input type="text" name="slug" dir="ltr" class="form-control" value="{{ old('slug', $package->slug ?? '') }}" placeholder="business-website">
        </div>
    </div>

    <div class="form-group mb-3 mt-3">
        <label class="form-label">عنوان</label>
        <input type="text" name="title" class="form-control" value="{{ old('title', $package->title ?? '') }}" required>
    </div>

    <div class="form-group mb-3">
        <label class="form-label">زیرعنوان</label>
        <input type="text" name="subtitle" class="form-control" value="{{ old('subtitle', $package->subtitle ?? '') }}">
    </div>

    <div class="form-group mb-3">
        <label class="form-label">توضیحات</label>
        <textarea name="description" class="form-control" rows="4">{{ old('description', $package->description ?? '') }}</textarea>
    </div>

    <div class="grid gap-3 md:grid-cols-3">
        <div class="form-group">
            <label class="form-label">قیمت (تومان)</label>
            <input type="number" name="price" class="form-control" min="0" value="{{ old('price', $package->price ?? 0) }}" required>
        </div>
        <div class="form-group">
            <label class="form-label">قیمت با تخفیف (اختیاری)</label>
            <input type="number" name="discount_price" class="form-control" min="0" value="{{ old('discount_price', $package->discount_price ?? '') }}">
        </div>
        <div class="form-group">
            <label class="form-label">دوره پرداخت</label>
            <select name="billing_cycle" class="form-control">
                @foreach(['one_time' => 'یک‌باره', 'monthly' => 'ماهانه', 'yearly' => 'سالانه'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('billing_cycle', $package->billing_cycle ?? 'one_time') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="grid gap-3 md:grid-cols-3 mt-3">
        <div class="form-group">
            <label class="form-label">زمان تحویل (روز)</label>
            <input type="number" name="delivery_days" class="form-control" min="0" value="{{ old('delivery_days', $package->delivery_days ?? '') }}">
        </div>
        <div class="form-group">
            <label class="form-label">متن نشان (badge)</label>
            <input type="text" name="badge_text" class="form-control" value="{{ old('badge_text', $package->badge_text ?? '') }}" placeholder="محبوب‌ترین / پیشنهاد ویژه">
        </div>
        <div class="form-group">
            <label class="form-label">ترتیب نمایش</label>
            <input type="number" name="sort_order" class="form-control" min="0" value="{{ old('sort_order', $package->sort_order ?? 0) }}">
        </div>
    </div>

    <div class="form-group mb-3 mt-3">
        <label class="form-label">حالت فروش</label>
        <div class="flex flex-col gap-2 mt-1">
            <label class="inline-flex items-center gap-2">
                <input type="radio" name="checkout_mode" value="direct_payment" @checked(old('checkout_mode', $package->checkout_mode ?? 'order_request') === 'direct_payment')>
                <span>پرداخت آنلاین مستقیم از درگاه ویترین</span>
            </label>
            <label class="inline-flex items-center gap-2">
                <input type="radio" name="checkout_mode" value="order_request" @checked(old('checkout_mode', $package->checkout_mode ?? 'order_request') === 'order_request')>
                <span>ثبت درخواست / پیش‌فاکتور</span>
            </label>
        </div>
    </div>

    <div class="form-group mb-3">
        <div class="flex items-center justify-between gap-2 mb-2">
            <label class="form-label" style="margin:0">ویژگی‌های پکیج (هر ردیف یک تیک)</label>
            <button type="button" id="add-feature" class="btn btn-secondary text-xs">افزودن ویژگی</button>
        </div>
        <div id="features-list" class="flex flex-col gap-2">
            @foreach($featureValues as $feature)
                <div class="flex gap-2 feature-row">
                    <input type="text" name="features[]" class="form-control" value="{{ $feature }}" placeholder="مثلاً: طراحی واکنش‌گرا و موبایل‌پسند">
                    <button type="button" class="btn btn-secondary remove-feature" aria-label="حذف">حذف</button>
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap gap-4 mb-4">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $package->is_featured ?? false) ? 'checked' : '' }}>
            <span>پکیج ویژه (برجسته در ویترین)</span>
        </label>
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $package->is_active ?? true) ? 'checked' : '' }}>
            <span>فعال</span>
        </label>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">ذخیره</button>
        <a href="{{ route('admin.saas-packages.packages.index') }}" class="btn btn-secondary">انصراف</a>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var list = document.getElementById('features-list');
    var add = document.getElementById('add-feature');
    if (!list || !add) return;

    add.addEventListener('click', function () {
        var row = document.createElement('div');
        row.className = 'flex gap-2 feature-row';
        row.innerHTML = '<input type="text" name="features[]" class="form-control" placeholder="مثلاً: پشتیبانی یک‌ساله">'
            + '<button type="button" class="btn btn-secondary remove-feature" aria-label="حذف">حذف</button>';
        list.appendChild(row);
    });

    list.addEventListener('click', function (event) {
        var btn = event.target.closest('.remove-feature');
        if (!btn) return;
        var rows = list.querySelectorAll('.feature-row');
        if (rows.length <= 1) {
            var input = btn.closest('.feature-row').querySelector('input');
            if (input) input.value = '';
            return;
        }
        btn.closest('.feature-row').remove();
    });
})();
</script>
@endpush
