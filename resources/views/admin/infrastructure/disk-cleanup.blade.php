@extends('layouts.admin')

@section('header', 'پاک‌سازی بکاپ‌ها و فایل‌های اضافی سرور')

@section('content')
<div class="space-y-6" dir="rtl">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h2 class="text-lg font-bold text-gray-900 mb-2">پاک‌سازی بکاپ‌ها و فایل‌های اضافی سرور</h2>
        <p class="text-sm text-gray-600 mb-4">
            بازه زمانی یا حالت حذف را انتخاب کنید. ابتدا می‌توانید موارد واجد شرایط را پیش‌نمایش ببینید و سپس با تایید نهایی اجرا کنید.
        </p>

        <form id="cleanup-form" class="flex flex-wrap items-center gap-3">
            @csrf
            <select id="cleanup-mode" name="mode" class="rounded-lg border-gray-300 text-sm px-3 py-2 bg-white text-gray-900">
                <option value="1d">قدیمی‌تر از ۱ روز</option>
                <option value="3d">قدیمی‌تر از ۳ روز</option>
                <option value="7d">قدیمی‌تر از ۷ روز</option>
                <option value="14d">قدیمی‌تر از ۱۴ روز</option>
                <option value="30d" selected>ماهانه (۳۰ روز)</option>
                <option value="all_eligible">حذف کلی واجد شرایط</option>
            </select>

            <button type="button" id="btn-preview" onclick="runCleanupAction('preview')" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium transition">
                پیش‌نمایش
            </button>

            <button type="button" id="btn-run" onclick="runCleanupAction('run')" class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-sm font-medium transition">
                اجرای حذف
            </button>
        </form>

        <div id="preview-box" class="mt-4 hidden rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-800"></div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h3 class="text-base font-bold text-gray-900 mb-4">تاریخچه عملیات حذف</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-right border-collapse text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-gray-600 bg-gray-50">
                        <th class="py-2.5 px-3">زمان</th>
                        <th class="py-2.5 px-3">حالت</th>
                        <th class="py-2.5 px-3">تعداد</th>
                        <th class="py-2.5 px-3">حجم آزاد</th>
                        <th class="py-2.5 px-3">وضعیت</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($logs as $l)
                    <tr>
                        <td class="py-2.5 px-3 whitespace-nowrap">{{ $l->created_at }}</td>
                        <td class="py-2.5 px-3">{{ $l->mode }}</td>
                        <td class="py-2.5 px-3">{{ $l->deleted_count }}</td>
                        <td class="py-2.5 px-3">{{ number_format((float) $l->freed_bytes / (1024 * 1024), 2) }} MB</td>
                        <td class="py-2.5 px-3">{{ $l->status }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-4 px-3 text-center text-gray-500">هنوز گزارشی ثبت نشده است.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
function formatBytes(bytes) {
    const num = Number(bytes || 0);
    if (!num) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    const i = Math.min(units.length - 1, Math.floor(Math.log(num) / Math.log(1024)));
    return (num / Math.pow(1024, i)).toFixed(2) + ' ' + units[i];
}

async function runCleanupAction(type) {
    const mode = document.getElementById('cleanup-mode').value;
    const csrfToken = document.querySelector('#cleanup-form input[name="_token"]')?.value || '{{ csrf_token() }}';
    const box = document.getElementById('preview-box');

    if (type === 'run') {
        const ok = confirm('آیا از اجرای حذف برای حالت "' + mode + '" مطمئن هستید؟');
        if (!ok) return;
    }

    const url = type === 'preview'
        ? "{{ route('admin.infrastructure.disk-cleanup.preview') }}"
        : "{{ route('admin.infrastructure.disk-cleanup.run') }}";

    const payload = type === 'preview' ? { mode } : { mode, confirm: true };

    box.classList.remove('hidden');
    box.innerHTML = '<div class="text-gray-600">در حال پردازش...</div>';

    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        });

        const data = await res.json();
        if (!res.ok) {
            box.innerHTML = '<div class="text-red-600 font-medium">خطا: ' + (data.message || ('کد ' + res.status)) + '</div>';
            return;
        }

        if (type === 'preview') {
            const paths = Array.isArray(data.items)
                ? data.items.slice(0, 20).map(item => '<li class="truncate" dir="ltr">' + (item.path || item) + '</li>').join('')
                : '';
            box.innerHTML =
                '<div class="font-bold text-gray-900 mb-2">نتیجه پیش‌نمایش: ' + (data.count ?? 0) + ' مورد — حجم کل: ' + formatBytes(data.bytes ?? 0) + '</div>' +
                (paths ? '<ul class="list-disc pr-5 space-y-1 text-xs text-gray-700 max-h-48 overflow-y-auto">' + paths + '</ul>' : '<div class="text-gray-500">موردی برای نمایش جزئیات پیدا نشد.</div>');
        } else {
            box.innerHTML =
                '<div class="font-bold text-green-700 mb-1">عملیات حذف انجام شد و در تاریخچه ثبت گردید.</div>' +
                '<div class="text-xs text-gray-700">تعداد حذف‌شده: ' + (data.deleted_count ?? 0) + ' | حجم آزادشده: ' + formatBytes(data.freed_bytes ?? 0) + '</div>';
            setTimeout(() => window.location.reload(), 900);
        }
    } catch (err) {
        box.innerHTML = '<div class="text-red-600 font-medium">خطای ارتباط با سرور: ' + err.message + '</div>';
    }
}
</script>
@endsection
