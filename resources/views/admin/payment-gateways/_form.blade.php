@php
    $gw = $paymentGateway ?? new \App\Models\PaymentGateway();
    $driversList = $drivers ?? \App\Models\PaymentGateway::drivers();
    $allFields = $driverFields ?? \App\Models\PaymentGateway::allDriverFields();
    $currentDriver = old('driver', $gw->driver ?: \App\Models\PaymentGateway::DRIVER_ZARINPAL);
    $storedConfig = is_array($gw->config) ? $gw->config : [];
    $isEdit = $gw->exists;

    $isActiveChecked = (bool) old('is_active', $isEdit ? $gw->is_active : true);
    $isDefaultChecked = (bool) old('is_default', $isEdit ? $gw->is_default : false);
@endphp

@if ($errors->any())
    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
        <div class="font-semibold mb-1.5 flex items-center gap-2">
            <svg class="w-4 h-4 shrink-0 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span>لطفاً خطاهای زیر را بررسی و اصلاح کنید:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5 text-xs text-red-700">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="space-y-6" id="payment-gateway-form-root">
    {{-- بخش ۱: اطلاعات پایه --}}
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-base font-bold text-slate-800">اطلاعات پایه درگاه</h3>
            <p class="text-xs text-slate-500 mt-1">نام نمایشی و نوع درگاه بانکی مورد نظر خود را مشخص کنید.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="pg-name" class="block text-sm font-semibold text-slate-700 mb-1.5">
                    نام نمایشی <span class="text-red-500">*</span>
                </label>
                <input
                    id="pg-name"
                    type="text"
                    name="name"
                    class="form-control @error('name') border-red-400 focus:border-red-500 @enderror"
                    value="{{ old('name', $gw->name) }}"
                    placeholder="مثلاً: درگاه بانک ملی اصلی"
                    required
                >
                <p class="text-xs text-slate-500 mt-1">این نام برای تشخیص درگاه در پنل مدیریت و تخصیص به سایت‌ها نمایش داده می‌شود.</p>
                @error('name')
                    <p class="text-xs text-red-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="pg-driver" class="block text-sm font-semibold text-slate-700 mb-1.5">
                    نوع درگاه بانکی <span class="text-red-500">*</span>
                </label>
                <select
                    id="pg-driver"
                    name="driver"
                    class="form-select @error('driver') border-red-400 focus:border-red-500 @enderror"
                    required
                >
                    @foreach($driversList as $key => $label)
                        <option value="{{ $key }}" {{ $currentDriver === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-500 mt-1">با تغییر نوع درگاه، فیلدهای اختصاصی مربوط به همان درگاه نمایش داده می‌شوند.</p>
                @error('driver')
                    <p class="text-xs text-red-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="mt-4 max-w-xs">
            <label for="pg-sort-order" class="block text-sm font-semibold text-slate-700 mb-1.5">
                ترتیب نمایش
            </label>
            <input
                id="pg-sort-order"
                type="number"
                name="sort_order"
                min="0"
                max="9999"
                dir="ltr"
                class="form-control @error('sort_order') border-red-400 focus:border-red-500 @enderror"
                value="{{ old('sort_order', $gw->sort_order ?? 0) }}"
            >
            <p class="text-xs text-slate-500 mt-1">اعداد کوچک‌تر در فهرست درگاه‌ها و انتخاب خودکار اولویت بالاتری دارند.</p>
            @error('sort_order')
                <p class="text-xs text-red-600 mt-1 font-medium">{{ $message }}</p>
            @enderror
        </div>
    </div>

    {{-- بخش ۲: تنظیمات اختصاصی هر درگاه --}}
    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-5 shadow-sm" id="gateway-config-fields">
        <div class="mb-4 pb-3 border-b border-slate-200/80 flex items-center justify-between gap-3 flex-wrap">
            <div>
                <h3 class="text-base font-bold text-slate-800">تنظیمات و کلیدهای اتصال</h3>
                <p class="text-xs text-slate-500 mt-1">تمام کلیدهای محرمانه به‌صورت رمزنگاری‌شده در پایگاه داده ذخیره می‌شوند.</p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 border border-indigo-100" id="pg-active-driver-badge">
                {{ $driversList[$currentDriver] ?? $currentDriver }}
            </span>
        </div>

        @foreach($allFields as $driverKey => $fields)
            @php
                $isCurrent = $currentDriver === $driverKey;
                $driverConfigSource = ($isEdit && $gw->driver === $driverKey) ? $storedConfig : [];
            @endphp
            <div
                class="gateway-driver-panel space-y-4"
                data-driver="{{ $driverKey }}"
                style="{{ $isCurrent ? '' : 'display: none;' }}"
            >
                @foreach($fields as $fieldKey => $meta)
                    @php
                        $inputName = "config[{$driverKey}][{$fieldKey}]";
                        $errorKey = "config.{$driverKey}.{$fieldKey}";
                        $inputId = "pg-{$driverKey}-{$fieldKey}";
                        $fieldType = $meta['type'] ?? 'text';
                        $isRequired = !empty($meta['required']);
                        $defaultValue = $meta['default'] ?? '';
                        $fieldValue = old($errorKey, old($fieldKey, $driverConfigSource[$fieldKey] ?? $defaultValue));
                    @endphp

                    @if($fieldType === 'boolean')
                        <div class="rounded-lg border border-slate-200 bg-white p-3.5">
                            <input type="hidden" name="{{ $inputName }}" value="0" @if(!$isCurrent) disabled @endif>
                            <label for="{{ $inputId }}" class="flex items-start gap-3 cursor-pointer">
                                <input
                                    id="{{ $inputId }}"
                                    type="checkbox"
                                    name="{{ $inputName }}"
                                    value="1"
                                    {{ filter_var($fieldValue, FILTER_VALIDATE_BOOLEAN) ? 'checked' : '' }}
                                    @if(!$isCurrent) disabled @endif
                                    class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                >
                                <span class="flex-1">
                                    <span class="block text-sm font-semibold text-slate-800">{{ $meta['label'] }}</span>
                                    @if(!empty($meta['help']))
                                        <span class="block text-xs text-slate-500 mt-0.5">{{ $meta['help'] }}</span>
                                    @endif
                                </span>
                            </label>
                            @error($errorKey)
                                <p class="text-xs text-red-600 mt-1.5 font-medium">{{ $message }}</p>
                            @enderror
                        </div>
                    @else
                        <div>
                            <label for="{{ $inputId }}" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                {{ $meta['label'] }}
                                @if($isRequired)
                                    <span class="text-red-500">*</span>
                                @endif
                            </label>

                            @if($fieldType === 'secret')
                                <div class="relative flex items-center">
                                    <input
                                        id="{{ $inputId }}"
                                        type="password"
                                        name="{{ $inputName }}"
                                        value="{{ $fieldValue }}"
                                        placeholder="{{ $meta['placeholder'] ?? '' }}"
                                        dir="{{ $meta['dir'] ?? 'ltr' }}"
                                        autocomplete="off"
                                        @if($isRequired && $isCurrent) required @endif
                                        @if(!$isCurrent) disabled @endif
                                        data-required="{{ $isRequired ? '1' : '0' }}"
                                        class="form-control font-mono text-sm pe-24 @error($errorKey) border-red-400 focus:border-red-500 @enderror"
                                    >
                                    <button
                                        type="button"
                                        class="pg-toggle-secret absolute end-2 inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-800 transition"
                                        data-target="{{ $inputId }}"
                                        aria-label="نمایش یا مخفی‌سازی مقدار"
                                    >
                                        <svg class="w-3.5 h-3.5 pg-eye-show" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <svg class="w-3.5 h-3.5 pg-eye-hide hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                        </svg>
                                        <span class="pg-secret-label">نمایش</span>
                                    </button>
                                </div>
                            @else
                                <input
                                    id="{{ $inputId }}"
                                    type="text"
                                    name="{{ $inputName }}"
                                    value="{{ $fieldValue }}"
                                    placeholder="{{ $meta['placeholder'] ?? '' }}"
                                    dir="{{ $meta['dir'] ?? 'ltr' }}"
                                    @if($isRequired && $isCurrent) required @endif
                                    @if(!$isCurrent) disabled @endif
                                    data-required="{{ $isRequired ? '1' : '0' }}"
                                    class="form-control font-mono text-sm @error($errorKey) border-red-400 focus:border-red-500 @enderror"
                                >
                            @endif

                            @if(!empty($meta['help']))
                                <p class="text-xs text-slate-500 mt-1">{{ $meta['help'] }}</p>
                            @endif
                            @error($errorKey)
                                <p class="text-xs text-red-600 mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                @endforeach
            </div>
        @endforeach
    </div>

    {{-- بخش ۳: وضعیت و پیش‌فرض --}}
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-base font-bold text-slate-800">وضعیت انتشار و اولویت پلتفرم</h3>
        </div>

        <div class="space-y-3">
            <div class="rounded-lg border border-slate-200 p-3.5">
                <input type="hidden" name="is_active" value="0">
                <label for="pg-is-active" class="flex items-start gap-3 cursor-pointer">
                    <input
                        id="pg-is-active"
                        type="checkbox"
                        name="is_active"
                        value="1"
                        {{ $isActiveChecked ? 'checked' : '' }}
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                    >
                    <span>
                        <span class="block text-sm font-semibold text-slate-800">درگاه فعال باشد</span>
                        <span class="block text-xs text-slate-500 mt-0.5">درگاه‌های غیرفعال در انتخاب خودکار و فهرست تخصیص به سایت‌ها نمایش داده نمی‌شوند.</span>
                    </span>
                </label>
                @error('is_active')
                    <p class="text-xs text-red-600 mt-1.5 font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div class="rounded-lg border border-slate-200 p-3.5">
                <input type="hidden" name="is_default" value="0">
                <label for="pg-is-default" class="flex items-start gap-3 cursor-pointer">
                    <input
                        id="pg-is-default"
                        type="checkbox"
                        name="is_default"
                        value="1"
                        {{ $isDefaultChecked ? 'checked' : '' }}
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                    >
                    <span>
                        <span class="block text-sm font-semibold text-slate-800">درگاه پیش‌فرض پلتفرم</span>
                        <span class="block text-xs text-slate-500 mt-0.5">اگر به سایتی درگاه اختصاصی تخصیص داده نشده باشد، پرداخت‌ها از این درگاه انجام می‌شوند.</span>
                    </span>
                </label>
                @error('is_default')
                    <p class="text-xs text-red-600 mt-1.5 font-medium">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var driverSelect = document.getElementById('pg-driver');
    var panels = document.querySelectorAll('.gateway-driver-panel');
    var badge = document.getElementById('pg-active-driver-badge');
    var driverLabels = @json($driversList);

    function syncDriverPanels() {
        var selected = driverSelect ? driverSelect.value : 'zarinpal';
        if (badge) {
            badge.textContent = driverLabels[selected] || selected;
        }
        panels.forEach(function (panel) {
            var active = panel.dataset.driver === selected;
            panel.style.display = active ? '' : 'none';
            panel.querySelectorAll('input, select, textarea').forEach(function (el) {
                el.disabled = !active;
                if (el.dataset.required === '1') {
                    el.required = active;
                }
            });
        });
    }

    if (driverSelect) {
        driverSelect.addEventListener('change', syncDriverPanels);
        syncDriverPanels();
    }

    document.querySelectorAll('.pg-toggle-secret').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.dataset.target);
            if (!target) {
                return;
            }
            var showing = target.type === 'text';
            target.type = showing ? 'password' : 'text';
            var showIcon = btn.querySelector('.pg-eye-show');
            var hideIcon = btn.querySelector('.pg-eye-hide');
            var label = btn.querySelector('.pg-secret-label');
            if (showIcon) showIcon.classList.toggle('hidden', !showing);
            if (hideIcon) hideIcon.classList.toggle('hidden', showing);
            if (label) label.textContent = showing ? 'نمایش' : 'مخفی';
        });
    });
});
</script>
@endpush
