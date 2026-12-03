{{-- Shared Motion Picker & Motion Params Inspector Partial.
     Controlled by window.CanvasCapabilities.has('motion_picker') so both
     saas-platform and customer-site share one implementation without forks. --}}
<template x-if="schemaDef.type === 'motion'">
    <div>
        <template x-if="window.CanvasCapabilities?.has('motion_picker')">
            <div class="space-y-2">
                <template x-if="selectedBlock.props[propKey]">
                    <div class="flex items-center gap-2 border border-slate-200 rounded-lg px-2.5 py-2 bg-slate-50">
                        <template x-if="motionAssetById(selectedBlock.props[propKey])?.thumbnail">
                            <img :src="motionAssetById(selectedBlock.props[propKey]).thumbnail" class="w-8 h-8 rounded object-cover bg-white border border-slate-200">
                        </template>
                        <template x-if="!motionAssetById(selectedBlock.props[propKey])?.thumbnail">
                            <span class="w-8 h-8 rounded bg-indigo-50 flex items-center justify-center text-indigo-400 text-xs shrink-0">🎬</span>
                        </template>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs font-semibold text-slate-700 truncate" x-text="motionAssetById(selectedBlock.props[propKey])?.name || selectedBlock.props[propKey]"></p>
                            <p class="text-[11px] truncate" :class="motionAvailability(selectedBlock.props[propKey]) === 'available' ? 'text-slate-400' : 'text-amber-600'"
                               :data-testid="'tb-motion-status-' + propKey"
                               x-text="motionAvailabilityNotice(selectedBlock.props[propKey]) || motionAssetById(selectedBlock.props[propKey])?.category || 'در دسترس این سایت'"></p>
                        </div>
                        <button @click="clearMotionSelect(propKey)" title="حذف انتخاب" class="text-slate-400 hover:text-red-500 text-sm px-1">×</button>
                    </div>
                </template>
                <template x-if="!selectedBlock.props[propKey]">
                    <p class="text-xs text-slate-400">موشنی انتخاب نشده — این بلوک چیزی نمایش نمی‌دهد.</p>
                </template>
                <button @click="openMotionPicker(propKey)" :data-testid="'tb-motion-pick-' + propKey" class="w-full text-xs px-3 py-2 rounded-lg border border-indigo-300 text-indigo-600 hover:bg-indigo-50 transition font-medium">
                    🎬 انتخاب موشن از موشن‌های مجاز این سایت
                </button>
            </div>
        </template>
        <template x-if="!window.CanvasCapabilities?.has('motion_picker')">
            <input type="text"
                :id="'ctrl-' + propKey"
                :value="selectedBlock.props[propKey] ?? schemaDef.default ?? ''"
                @input.debounce.300ms="updateProp(propKey, $event.target.value)"
                class="w-full text-sm px-3 py-2 rounded-lg border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300 focus:border-indigo-400 transition"
                :placeholder="schemaDef.default ?? ''">
        </template>
    </div>
</template>

<template x-if="schemaDef.type === 'motion_params' && !window.CanvasCapabilities?.has('motion_picker')">
    <p class="text-xs text-slate-500 leading-6 rounded-lg bg-slate-50 border border-slate-200 px-3 py-2" data-testid="tb-motion-params-hint">
        متن‌ها، رنگ‌ها و تنظیمات انیمیشن هر موشن در ادیتور سایت مشتری و بر اساس موشن انتخاب‌شده تنظیم می‌شوند؛ قالب مادر از مقادیر پیش‌فرض موشن استفاده می‌کند.
    </p>
</template>
