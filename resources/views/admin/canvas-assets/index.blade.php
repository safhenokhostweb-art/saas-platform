@extends('layouts.admin')

@section('title', 'مدیریت یکپارچه دارایی‌های Canvas')
@section('header', 'مدیریت دارایی‌ها، مارکت‌پلیس و مجوزدهی Canvas')

@php
    use SaaSPlatform\ThemeRuntime\Access\AssetRef;
    use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureRegistry;
@endphp

@section('content')
<div class="max-w-7xl mx-auto space-y-6" x-data="canvasAssetsManager">

    <!-- Alert Messages -->
    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl flex items-center gap-2 text-sm">
            <svg class="w-5 h-5 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-xl flex items-center gap-2 text-sm">
            <svg class="w-5 h-5 text-rose-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-xl text-sm space-y-1">
            <div class="font-bold">لطفاً خطاهای زیر را برطرف کنید:</div>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if(session('conversion_warnings') && count((array) session('conversion_warnings')))
        <div class="bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 rounded-xl text-sm space-y-1">
            <div class="font-bold text-xs">گزارش تبدیل خودکار (برای بازبینی):</div>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach((array) session('conversion_warnings') as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Top Navigation Tabs -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-2 flex flex-wrap gap-2 items-center justify-between">
        <div class="flex flex-wrap gap-1">
            <button type="button" @click="activeTab = 'buttons'"
                    :class="activeTab === 'buttons' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122"></path></svg>
                <span>لیست دکمه</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'buttons' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $buttonPacks->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'icons'"
                    :class="activeTab === 'icons' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                <span>لیست آیکن</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'icons' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $iconPacks->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'headers'"
                    :class="activeTab === 'headers' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path></svg>
                <span>هدرها</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'headers' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $headerPresets->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'footers'"
                    :class="activeTab === 'footers' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 18h16M4 12h16m-7-6h7"></path></svg>
                <span>فوترها</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'footers' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $footerPresets->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'sections'"
                    :class="activeTab === 'sections' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                <span>سکشن‌ها</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'sections' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $sectionPresets->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'motions'"
                    :class="activeTab === 'motions' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span>موشن گرافیک</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'motions' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $motions->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'templates'"
                    :class="activeTab === 'templates' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm4 4h8M8 13h8m-8 4h5"></path></svg>
                <span>قالب‌های کتابخانه</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'templates' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $templates->count() }}</span>
            </button>

            <button type="button" @click="activeTab = 'grants'"
                    :class="activeTab === 'grants' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-50'"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                <span>سایت‌های دارای دسترسی (Active Grants)</span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="activeTab === 'grants' ? 'bg-indigo-700 text-indigo-100' : 'bg-gray-100 text-gray-600'">{{ $activeGrants->count() }}</span>
            </button>
        </div>

        <div class="flex items-center gap-2">
            <form method="POST" action="{{ route('admin.canvas-assets.cleanup-orphans') }}" onsubmit="return confirm('آیا از پاک‌سازی تمام رکوردهای گرنت یتیم که دارایی والد آن‌ها حذف شده است اطمینان دارید؟');" class="inline">
                @csrf
                <button type="submit" class="px-3 py-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-xl text-xs font-semibold transition flex items-center gap-1.5" title="حذف گرنت‌هایی که دارایی مربوط به آن‌ها از سیستم پاک شده است">
                    <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                    <span>پاک‌سازی گرنت‌های یتیم</span>
                </button>
            </form>
            <button type="button" onclick="window.TBStudio && TBStudio.openNew('header')"
                    class="px-3.5 py-2 bg-violet-600 hover:bg-violet-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                <span>استودیوی زندهٔ دارایی</span>
            </button>
            <button type="button" @click="openAiModal()"
                    class="px-3.5 py-2 bg-gradient-to-l from-fuchsia-600 to-indigo-600 hover:from-fuchsia-700 hover:to-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path></svg>
                <span>تبدیل خودکار کد المنتور / ساخت سریع با هوش مصنوعی</span>
            </button>
            <button type="button" @click="importModalOpen = true"
                    class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                <span>ورود گروهی با JSON</span>
            </button>
            <div class="text-xs text-gray-400 px-1 hidden md:block">
                مرکز کنترل لایسنس، قیمت‌گذاری و نگارش دارایی‌های Canvas
            </div>
        </div>
    </div>

    <!-- Base Structures Registry Strip -->
    <div class="bg-amber-50/60 border border-amber-200 rounded-2xl p-4">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div class="flex items-center gap-2">
                <span class="text-xs px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold">ساختار پایه</span>
                <h2 class="text-sm font-bold text-gray-900">ساختارهای پایه استاندارد Canvas (محافظت‌شده در برابر حذف)</h2>
            </div>
            <span class="text-[11px] text-amber-800">این شناسه‌ها اسکلت اصلی هر عنصر هستند و استایل‌ها/تمپلیت‌ها روی آن‌ها سوار می‌شوند.</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
            @foreach(BaseStructureRegistry::all() as $baseItem)
                <div class="bg-white border border-amber-200/80 rounded-xl px-3 py-2.5 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-gray-900 truncate">{{ BaseStructureRegistry::formatDisplayName($baseItem['label'], $baseItem['base_id'], true) }}</div>
                        <div class="text-[11px] text-gray-500 font-mono mt-0.5" dir="ltr">{{ $baseItem['base_id'] }} · {{ $baseItem['block_type'] }}</div>
                    </div>
                    <span class="shrink-0 text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-semibold">محافظت‌شده</span>
                </div>
            @endforeach
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 1: BUTTON PACKS -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'buttons'" class="space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">کتابخانه‌های دکمه (Button Libraries)</h2>
                <p class="text-xs text-gray-500 mt-0.5">مدیریت پکیج‌های دکمه (فانتزی، شیشه‌ای، کلاسیک، مدرن) جهت قیمت‌گذاری، انتشار نسخه و فروش دسته‌ای.</p>
            </div>
            <div class="flex items-center gap-2">
                @if($buttonPacks->isNotEmpty())
                    <button type="button"
                            @click="toggleSelectAll('selectedButtons', [{{ $buttonPacks->pluck('id')->join(',') }}])"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition flex items-center gap-1.5">
                        <span x-text="selectedButtons.length === {{ $buttonPacks->count() }} ? 'لغو انتخاب همه' : 'انتخاب همه ({{ $buttonPacks->count() }})'"></span>
                    </button>
                    <button type="button"
                            x-show="selectedButtons.length > 0"
                            @click="openBulkGrantModal('button_pack', selectedButtons)"
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>اختصاص گروهی به سایت‌ها (<span x-text="selectedButtons.length"></span>)</span>
                    </button>
                    <button type="button"
                            x-show="selectedButtons.length > 0"
                            @click="openBulkDeleteModal('button_pack', 'پکیج‌های دکمه', selectedButtons, '{{ route('admin.canvas-assets.assets.bulk-destroy') }}')"
                            class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span>حذف دسته‌جمعی (<span x-text="selectedButtons.length"></span>)</span>
                    </button>
                @endif
                <button type="button" onclick="document.getElementById('modal-create-button-pack').showModal()"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-medium transition shadow-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>افزودن پکیج دکمه جدید</span>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($buttonPacks as $pack)
                @php
                    $grantCount = $grantCounts->get(AssetRef::KIND_BUTTON_PACK . ':' . $pack->slug, 0);
                @endphp
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition"
                     :class="selectedButtons.includes({{ $pack->id }}) ? 'ring-2 ring-indigo-500 bg-indigo-50/20' : ''">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-start gap-2.5">
                                <input type="checkbox" :value="{{ $pack->id }}" x-model="selectedButtons" class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <div>
                                    <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $pack->category_label ?: 'عمومی' }}</span>
                                    <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName($pack->title, AssetRef::KIND_BUTTON_PACK . ':' . $pack->slug, BaseStructureRegistry::isBasePresetSlug('button_list', $pack->slug)) }}</h3>
                                    <div class="text-xs text-gray-400 font-mono mt-0.5">{{ AssetRef::KIND_BUTTON_PACK }}:{{ $pack->slug }}</div>
                                </div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($pack->access_type === 'free')
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">پولی: {{ number_format($pack->price) }} تومان</span>
                                @endif
                                <span class="text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold" dir="ltr">v{{ $pack->current_version }}</span>
                            </div>
                        </div>

                        @if($pack->description)
                            <p class="text-xs text-gray-500 line-clamp-2 leading-5">{{ $pack->description }}</p>
                        @endif

                        <!-- Presets list preview -->
                        <div class="bg-gray-50 rounded-xl p-3 space-y-2 border border-gray-100">
                            <div class="flex items-center justify-between text-xs text-gray-500">
                                <span class="font-medium">پریست‌های دکمه ({{ $pack->presets_count }})</span>
                                <button type="button" onclick="document.getElementById('modal-add-preset-{{ $pack->id }}').showModal()"
                                        class="text-indigo-600 hover:text-indigo-800 text-xs font-medium">+ افزودن پریست</button>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @forelse($pack->presets as $preset)
                                    <span class="inline-flex items-center gap-1 text-xs px-2 py-1 rounded-lg bg-white border border-gray-200 shadow-2xs">
                                        <span>{{ BaseStructureRegistry::formatDisplayName($preset->title, $preset->slug, false) }}</span>
                                        <button type="button"
                                                @click="openSingleDeleteModal('{{ route('admin.canvas-assets.button-presets.destroy', $preset) }}', '{{ $preset->title }}', 'پریست دکمه', 0)"
                                                class="text-gray-400 hover:text-rose-600 ml-0.5">×</button>
                                    </span>
                                @empty
                                    <span class="text-xs text-gray-400 italic">هنوز پریستی افزوده نشده است.</span>
                                @endforelse
                            </div>
                        </div>

                        <div class="text-xs text-gray-500 flex items-center justify-between pt-1">
                            <span>اختصاص‌های فعال:</span>
                            <span class="font-bold text-gray-800">{{ $grantCount }} سایت</span>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        <div class="flex items-center flex-wrap gap-1.5">
                            <button type="button"
                                    data-grant-kind="{{ AssetRef::KIND_BUTTON_PACK }}"
                                    data-grant-key="{{ $pack->slug }}"
                                    data-grant-title="{{ $pack->title }}"
                                    data-grant-version="{{ $pack->current_version }}"
                                    @click="openGrantModalFrom($el)"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-medium transition">
                                اختصاص به چند سایت
                            </button>
                            <button type="button"
                                    data-price-kind="{{ AssetRef::KIND_BUTTON_PACK }}"
                                    data-price-key="{{ $pack->slug }}"
                                    data-price-title="{{ $pack->title }}"
                                    data-price-access="{{ $pack->access_type ?? 'free' }}"
                                    data-price-amount="{{ (int) ($pack->price ?? 0) }}"
                                    data-price-discount="{{ $pack->discount_price !== null ? (int) $pack->discount_price : '' }}"
                                    data-price-tab="buttons"
                                    @click="openPriceModalFrom($el)"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-medium transition">
                                تعیین قیمت
                            </button>
                            <button type="button" @click="openVersionModal('{{ AssetRef::KIND_BUTTON_PACK }}', '{{ $pack->slug }}', '{{ route('admin.canvas-assets.button-packs.publish-version', $pack) }}', '{{ $pack->current_version }}')"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium transition">
                                انتشار نسخه
                            </button>
                            <button type="button" onclick="window.TBStudio && TBStudio.openAsset('button', {{ $pack->id }})"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 font-medium transition">
                                ویرایش زنده و پیش‌نمایش
                            </button>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" onclick="document.getElementById('modal-edit-pack-{{ $pack->id }}').showModal()"
                                    class="p-1.5 text-gray-400 hover:text-indigo-600 transition" title="ویرایش مشخصات">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                            </button>
                            <button type="button"
                                    @click="openSingleDeleteModal('{{ route('admin.canvas-assets.button-packs.destroy', $pack) }}', '{{ $pack->title }}', 'پکیج دکمه', {{ $grantCount }})"
                                    class="p-1.5 text-gray-400 hover:text-rose-600 transition" title="حذف پکیج">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Modal: Add Preset to Pack -->
                <dialog id="modal-add-preset-{{ $pack->id }}" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
                    <form method="POST" action="{{ route('admin.canvas-assets.button-presets.store', $pack) }}" class="space-y-4">
                        @csrf
                        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                            <h3 class="font-bold text-gray-900 text-base">افزودن پریست به پک «{{ $pack->title }}»</h3>
                            <button type="button" onclick="document.getElementById('modal-add-preset-{{ $pack->id }}').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">عنوان پریست</label>
                            <input type="text" name="title" required placeholder="مثلاً: دکمه نئونی صورتی" class="w-full text-sm rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                            <input type="text" name="slug" placeholder="مثلاً: neon-pink" class="w-full text-sm rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500 font-mono" dir="ltr">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">توکن‌های استایل CSS (JSON)</label>
                            <textarea name="css_tokens" rows="5" required class="w-full text-xs font-mono rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500" dir="ltr">{
  "padding": "0.75rem 1.75rem",
  "border_radius": "9999px",
  "background": "linear-gradient(135deg, #ec4899, #8b5cf6)",
  "text_color": "#ffffff",
  "font_weight": "600",
  "shadow": "0 8px 20px -4px rgba(236, 72, 153, 0.5)"
}</textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                            <button type="button" onclick="document.getElementById('modal-add-preset-{{ $pack->id }}').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                            <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ذخیره پریست</button>
                        </div>
                    </form>
                </dialog>

                <!-- Modal: Edit Button Pack -->
                <dialog id="modal-edit-pack-{{ $pack->id }}" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
                    <form method="POST" action="{{ route('admin.canvas-assets.button-packs.update', $pack) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                            <h3 class="font-bold text-gray-900 text-base">ویرایش پک «{{ $pack->title }}»</h3>
                            <button type="button" onclick="document.getElementById('modal-edit-pack-{{ $pack->id }}').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">عنوان پک</label>
                                <input type="text" name="title" value="{{ $pack->title }}" required class="w-full text-sm rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                                <input type="text" name="slug" value="{{ $pack->slug }}" required class="w-full text-sm rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500 font-mono" dir="ltr">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">دسته بندی</label>
                                <input type="text" name="category_label" value="{{ $pack->category_label }}" placeholder="مدرن، کلاسیک..." class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                                <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                                    <option value="free" {{ $pack->access_type === 'free' ? 'selected' : '' }}>رایگان (همه سایت‌ها)</option>
                                    <option value="paid" {{ $pack->access_type === 'paid' ? 'selected' : '' }}>پولی (مارکت‌پلیس / نیازمند مجوز)</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">قیمت (تومان)</label>
                                <input type="number" name="price" value="{{ $pack->price }}" class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">قیمت با تخفیف (تومان)</label>
                                <input type="number" name="discount_price" value="{{ $pack->discount_price }}" class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">توضیحات</label>
                            <textarea name="description" rows="2" class="w-full text-xs rounded-xl border-gray-200">{{ $pack->description }}</textarea>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" name="is_active" id="active-{{ $pack->id }}" value="1" {{ $pack->is_active ? 'checked' : '' }} class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <label for="active-{{ $pack->id }}" class="text-xs text-gray-700">پکیج فعال و در دسترس باشد</label>
                        </div>
                        <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                            <button type="button" onclick="document.getElementById('modal-edit-pack-{{ $pack->id }}').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                            <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ذخیره تغییرات</button>
                        </div>
                    </form>
                </dialog>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هنوز هیچ پکیج دکمه‌ای ثبت نشده است.</p>
                </div>
            @endforelse
        </div>
    </div>

    <!-- Modal: Create Button Pack -->
    <dialog id="modal-create-button-pack" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
        <form method="POST" action="{{ route('admin.canvas-assets.button-packs.store') }}" class="space-y-4">
            @csrf
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <h3 class="font-bold text-gray-900 text-base">افزودن پکیج جدید دکمه‌ها</h3>
                <button type="button" onclick="document.getElementById('modal-create-button-pack').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">عنوان پک</label>
                    <input type="text" name="title" required placeholder="مثلاً: دکمه‌های نئونی ۲۰۲۶" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                    <input type="text" name="slug" placeholder="مثلاً: neon-pack" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">دسته بندی</label>
                    <input type="text" name="category_label" placeholder="مدرن، فانتزی، کلاسیک..." class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                    <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                        <option value="free">رایگان (عمومی)</option>
                        <option value="paid" selected>پولی (مارکت‌پلیس / اختصاصی)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">قیمت پکیج (تومان)</label>
                    <input type="number" name="price" value="49000" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نسخه اولیه</label>
                    <input type="text" name="current_version" value="1.0.0" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">توضیحات پکیج</label>
                <textarea name="description" rows="2" placeholder="مجموعه دکمه‌های فانتزی و گرادیان جذاب برای صفحات لندینگ" class="w-full text-xs rounded-xl border-gray-200"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="create-btn-active" value="1" checked class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <label for="create-btn-active" class="text-xs text-gray-700">پکیج فعال و در دسترس باشد</label>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-create-button-pack').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ایجاد پکیج دکمه</button>
            </div>
        </form>
    </dialog>

    <!-- ===================================================================== -->
    <!-- TAB 2: ICON PACKS -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'icons'" class="space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">کتابخانه‌های آیکن‌های اختصاصی (Icon Libraries)</h2>
                <p class="text-xs text-gray-500 mt-0.5">مدیریت پکیج‌های آیکن SVG (فانتزی، گل و گیاه، غذاها، پزشکی، معماری) جهت فروش دسته‌ای و استفاده در Canvas.</p>
            </div>
            <div class="flex items-center gap-2">
                @if($iconPacks->isNotEmpty())
                    <button type="button"
                            @click="toggleSelectAll('selectedIcons', [{{ $iconPacks->pluck('id')->join(',') }}])"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition flex items-center gap-1.5">
                        <span x-text="selectedIcons.length === {{ $iconPacks->count() }} ? 'لغو انتخاب همه' : 'انتخاب همه ({{ $iconPacks->count() }})'"></span>
                    </button>
                    <button type="button"
                            x-show="selectedIcons.length > 0"
                            @click="openBulkGrantModal('icon_pack', selectedIcons)"
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>اختصاص گروهی به سایت‌ها (<span x-text="selectedIcons.length"></span>)</span>
                    </button>
                    <button type="button"
                            x-show="selectedIcons.length > 0"
                            @click="openBulkDeleteModal('icon_pack', 'پکیج‌های آیکن', selectedIcons, '{{ route('admin.canvas-assets.assets.bulk-destroy') }}')"
                            class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span>حذف دسته‌جمعی (<span x-text="selectedIcons.length"></span>)</span>
                    </button>
                @endif
                <button type="button" onclick="document.getElementById('modal-create-icon-pack').showModal()"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-medium transition shadow-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>افزودن پکیج آیکن جدید</span>
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($iconPacks as $pack)
                @php
                    $grantCount = $grantCounts->get(AssetRef::KIND_ICON_PACK . ':' . $pack->slug, 0);
                @endphp
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col justify-between hover:border-indigo-200 transition"
                     :class="selectedIcons.includes({{ $pack->id }}) ? 'ring-2 ring-indigo-500 bg-indigo-50/20' : ''">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-start gap-2.5">
                                <input type="checkbox" :value="{{ $pack->id }}" x-model="selectedIcons" class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <div>
                                    <span class="text-xs px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 font-medium">{{ $pack->category_label ?: 'عمومی' }}</span>
                                    <h3 class="font-bold text-gray-900 text-base mt-1.5">{{ BaseStructureRegistry::formatDisplayName($pack->title, AssetRef::KIND_ICON_PACK . ':' . $pack->slug, BaseStructureRegistry::isBasePresetSlug('icon_list', $pack->slug)) }}</h3>
                                    <div class="text-xs text-gray-400 font-mono mt-0.5">{{ AssetRef::KIND_ICON_PACK }}:{{ $pack->slug }}</div>
                                </div>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                @if($pack->access_type === 'free')
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">پولی: {{ number_format($pack->price) }} تومان</span>
                                @endif
                                <span class="text-[11px] px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold" dir="ltr">v{{ $pack->current_version }}</span>
                            </div>
                        </div>

                        @if($pack->description)
                            <p class="text-xs text-gray-500 line-clamp-2 leading-5">{{ $pack->description }}</p>
                        @endif

                        <!-- Icons preview grid -->
                        <div class="bg-gray-50 rounded-xl p-3 space-y-2 border border-gray-100">
                            <div class="flex items-center justify-between text-xs text-gray-500">
                                <span class="font-medium">آیکن‌های پکیج ({{ $pack->items_count }})</span>
                                <button type="button" onclick="document.getElementById('modal-add-icon-{{ $pack->id }}').showModal()"
                                        class="text-indigo-600 hover:text-indigo-800 text-xs font-medium">+ افزودن SVG</button>
                            </div>
                            <div class="flex flex-wrap gap-2 max-h-36 overflow-y-auto p-1">
                                @forelse($pack->items as $item)
                                    <div class="relative group bg-white p-2 rounded-lg border border-gray-200 flex flex-col items-center justify-center w-12 h-12 shadow-2xs">
                                        <div class="w-6 h-6 text-gray-700 flex items-center justify-center">
                                            {!! $item->svg_content !!}
                                        </div>
                                        <button type="button"
                                                @click="openSingleDeleteModal('{{ route('admin.canvas-assets.icon-items.destroy', $item) }}', '{{ $item->title }}', 'آیکن اختصاصی', 0)"
                                                class="absolute -top-1 -right-1 hidden group-hover:block bg-rose-600 text-white rounded-full w-4 h-4 text-center text-[10px] leading-3 cursor-pointer">
                                            ×
                                        </button>
                                    </div>
                                @empty
                                    <span class="text-xs text-gray-400 italic">هنوز آیکنی اضافه نشده است.</span>
                                @endforelse
                            </div>
                        </div>

                        <div class="text-xs text-gray-500 flex items-center justify-between pt-1">
                            <span>اختصاص‌های فعال:</span>
                            <span class="font-bold text-gray-800">{{ $grantCount }} سایت</span>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-gray-100 flex items-center justify-between gap-2 mt-4">
                        <div class="flex items-center flex-wrap gap-1.5">
                            <button type="button"
                                    data-grant-kind="{{ AssetRef::KIND_ICON_PACK }}"
                                    data-grant-key="{{ $pack->slug }}"
                                    data-grant-title="{{ $pack->title }}"
                                    data-grant-version="{{ $pack->current_version }}"
                                    @click="openGrantModalFrom($el)"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-medium transition">
                                اختصاص به چند سایت
                            </button>
                            <button type="button"
                                    data-price-kind="{{ AssetRef::KIND_ICON_PACK }}"
                                    data-price-key="{{ $pack->slug }}"
                                    data-price-title="{{ $pack->title }}"
                                    data-price-access="{{ $pack->access_type ?? 'free' }}"
                                    data-price-amount="{{ (int) ($pack->price ?? 0) }}"
                                    data-price-discount="{{ $pack->discount_price !== null ? (int) $pack->discount_price : '' }}"
                                    data-price-tab="icons"
                                    @click="openPriceModalFrom($el)"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-medium transition">
                                تعیین قیمت
                            </button>
                            <button type="button" @click="openVersionModal('{{ AssetRef::KIND_ICON_PACK }}', '{{ $pack->slug }}', '{{ route('admin.canvas-assets.icon-packs.publish-version', $pack) }}', '{{ $pack->current_version }}')"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium transition">
                                انتشار نسخه
                            </button>
                            <button type="button" onclick="window.TBStudio && TBStudio.openAsset('icon', {{ $pack->id }})"
                                    class="text-xs px-3 py-1.5 rounded-lg bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 font-medium transition">
                                ویرایش زنده و پیش‌نمایش
                            </button>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" onclick="document.getElementById('modal-edit-iconpack-{{ $pack->id }}').showModal()"
                                    class="p-1.5 text-gray-400 hover:text-indigo-600 transition" title="ویرایش">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                            </button>
                            <button type="button"
                                    @click="openSingleDeleteModal('{{ route('admin.canvas-assets.icon-packs.destroy', $pack) }}', '{{ $pack->title }}', 'پکیج آیکن', {{ $grantCount }})"
                                    class="p-1.5 text-gray-400 hover:text-rose-600 transition" title="حذف">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Modal: Add SVG Item to Icon Pack -->
                <dialog id="modal-add-icon-{{ $pack->id }}" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
                    <form method="POST" action="{{ route('admin.canvas-assets.icon-items.store', $pack) }}" class="space-y-4">
                        @csrf
                        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                            <h3 class="font-bold text-gray-900 text-base">افزودن آیکن SVG به پک «{{ $pack->title }}»</h3>
                            <button type="button" onclick="document.getElementById('modal-add-icon-{{ $pack->id }}').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">عنوان آیکن</label>
                                <input type="text" name="title" required placeholder="مثلاً: برگ سبز" class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                                <input type="text" name="slug" placeholder="مثلاً: green-leaf" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">کلمات کلیدی جستجو (با کاما)</label>
                            <input type="text" name="keywords" placeholder="برگ، گل، طبیعت، سبز" class="w-full text-sm rounded-xl border-gray-200">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">محتوای کد SVG (پاک‌سازی خودکار تگ‌های اسکریپت)</label>
                            <textarea name="svg_content" rows="6" required placeholder="<svg viewBox='0 0 24 24'>...</svg>" class="w-full text-xs font-mono rounded-xl border-gray-200" dir="ltr"></textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                            <button type="button" onclick="document.getElementById('modal-add-icon-{{ $pack->id }}').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                            <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ذخیره آیکن</button>
                        </div>
                    </form>
                </dialog>

                <!-- Modal: Edit Icon Pack -->
                <dialog id="modal-edit-iconpack-{{ $pack->id }}" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
                    <form method="POST" action="{{ route('admin.canvas-assets.icon-packs.update', $pack) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                            <h3 class="font-bold text-gray-900 text-base">ویرایش پک آیکن «{{ $pack->title }}»</h3>
                            <button type="button" onclick="document.getElementById('modal-edit-iconpack-{{ $pack->id }}').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">عنوان پک</label>
                                <input type="text" name="title" value="{{ $pack->title }}" required class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                                <input type="text" name="slug" value="{{ $pack->slug }}" required class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">دسته بندی</label>
                                <input type="text" name="category_label" value="{{ $pack->category_label }}" class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                                <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                                    <option value="free" {{ $pack->access_type === 'free' ? 'selected' : '' }}>رایگان (عمومی)</option>
                                    <option value="paid" {{ $pack->access_type === 'paid' ? 'selected' : '' }}>پولی (مارکت‌پلیس / اختصاصی)</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">قیمت (تومان)</label>
                                <input type="number" name="price" value="{{ $pack->price }}" class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">قیمت با تخفیف</label>
                                <input type="number" name="discount_price" value="{{ $pack->discount_price }}" class="w-full text-sm rounded-xl border-gray-200">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">توضیحات</label>
                            <textarea name="description" rows="2" class="w-full text-xs rounded-xl border-gray-200">{{ $pack->description }}</textarea>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" name="is_active" id="active-icon-{{ $pack->id }}" value="1" {{ $pack->is_active ? 'checked' : '' }} class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <label for="active-icon-{{ $pack->id }}" class="text-xs text-gray-700">پکیج فعال و در دسترس باشد</label>
                        </div>
                        <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                            <button type="button" onclick="document.getElementById('modal-edit-iconpack-{{ $pack->id }}').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                            <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ذخیره تغییرات</button>
                        </div>
                    </form>
                </dialog>
            @empty
                <div class="col-span-full py-12 text-center bg-white rounded-2xl border border-gray-100">
                    <p class="text-sm text-gray-400">هنوز هیچ پکیج آیکنی ثبت نشده است.</p>
                </div>
            @endforelse
        </div>
    </div>

    <!-- Modal: Create Icon Pack -->
    <dialog id="modal-create-icon-pack" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
        <form method="POST" action="{{ route('admin.canvas-assets.icon-packs.store') }}" class="space-y-4">
            @csrf
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <h3 class="font-bold text-gray-900 text-base">افزودن پکیج جدید آیکن‌های اختصاصی</h3>
                <button type="button" onclick="document.getElementById('modal-create-icon-pack').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">عنوان پک</label>
                    <input type="text" name="title" required placeholder="مثلاً: پکیج آیکن‌های گل و گیاه" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                    <input type="text" name="slug" placeholder="مثلاً: plants-flowers" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">دسته بندی</label>
                    <input type="text" name="category_label" placeholder="طبیعت، پزشکی، معماری..." class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                    <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                        <option value="free">رایگان (عمومی)</option>
                        <option value="paid" selected>پولی (مارکت‌پلیس / اختصاصی)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">قیمت پکیج (تومان)</label>
                    <input type="number" name="price" value="59000" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نسخه اولیه</label>
                    <input type="text" name="current_version" value="1.0.0" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">توضیحات پکیج</label>
                <textarea name="description" rows="2" placeholder="مجموعه کامل آیکن‌های گل و گیاه برای سایت‌های گل‌فروشی و کشاورزی" class="w-full text-xs rounded-xl border-gray-200"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="create-icon-active" value="1" checked class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <label for="create-icon-active" class="text-xs text-gray-700">پکیج فعال و در دسترس باشد</label>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-create-icon-pack').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ایجاد پکیج آیکن</button>
            </div>
        </form>
    </dialog>

    <!-- ===================================================================== -->
    <!-- TAB 3: HEADER PRESETS -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'headers'" class="space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">قالب‌های آماده هدر (Header Presets)</h2>
                <p class="text-xs text-gray-500 mt-0.5">مدیریت قالب‌های هدر چندمنظوره با قابلیت فروش تکی و دسته‌ای و تزریق مستقیم به ویرایشگر Canvas.</p>
            </div>
            <div class="flex items-center gap-2">
                @if($headerPresets->isNotEmpty())
                    <button type="button"
                            @click="toggleSelectAll('selectedHeaders', [{{ $headerPresets->pluck('id')->join(',') }}])"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition flex items-center gap-1.5">
                        <span x-text="selectedHeaders.length === {{ $headerPresets->count() }} ? 'لغو انتخاب همه' : 'انتخاب همه ({{ $headerPresets->count() }})'"></span>
                    </button>
                    <button type="button"
                            x-show="selectedHeaders.length > 0"
                            @click="openBulkGrantModal('header', selectedHeaders)"
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>اختصاص گروهی به سایت‌ها (<span x-text="selectedHeaders.length"></span>)</span>
                    </button>
                    <button type="button"
                            x-show="selectedHeaders.length > 0"
                            @click="openBulkDeleteModal('header', 'قالب‌های هدر', selectedHeaders, '{{ route('admin.canvas-assets.assets.bulk-destroy') }}')"
                            class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span>حذف دسته‌جمعی (<span x-text="selectedHeaders.length"></span>)</span>
                    </button>
                @endif
                <button type="button" onclick="document.getElementById('modal-create-header').showModal()"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-medium transition shadow-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>افزودن قالب هدر جدید</span>
                </button>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <table class="w-full text-right text-sm">
                <thead class="bg-gray-50 border-b border-gray-100 text-xs text-gray-500">
                    <tr>
                        <th class="py-3.5 px-4 w-10 text-center">
                            <input type="checkbox"
                                   @click="toggleSelectAll('selectedHeaders', [{{ $headerPresets->pluck('id')->join(',') }}])"
                                   :checked="selectedHeaders.length === {{ $headerPresets->count() }} && {{ $headerPresets->count() }} > 0"
                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        </th>
                        <th class="py-3.5 px-4 font-semibold">عنوان و شناسه هدر</th>
                        <th class="py-3.5 px-4 font-semibold">کامپوننت ویجت</th>
                        <th class="py-3.5 px-4 font-semibold">نوع دسترسی / قیمت</th>
                        <th class="py-3.5 px-4 font-semibold">نسخه فعال</th>
                        <th class="py-3.5 px-4 font-semibold">اختصاص‌های فعال</th>
                        <th class="py-3.5 px-4 font-semibold text-left">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($headerPresets as $header)
                        @php
                            $grantCount = $grantCounts->get(AssetRef::KIND_HEADER . ':' . $header->slug, 0);
                            $isBaseHeader = BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_HEADER, (string) $header->slug);
                            $headerUniqueId = $isBaseHeader ? BaseStructureRegistry::baseIdForFamily('header') : (AssetRef::KIND_HEADER . ':' . $header->slug);
                        @endphp
                        <tr class="hover:bg-gray-50/60 transition {{ $isBaseHeader ? 'bg-amber-50/30' : '' }}" :class="selectedHeaders.includes({{ $header->id }}) ? 'bg-indigo-50/20' : ''">
                            <td class="py-3.5 px-4 text-center">
                                @if($isBaseHeader)
                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded bg-amber-100 text-amber-700 text-[10px] font-bold" title="ساختار پایه — محافظت‌شده">🔒</span>
                                @else
                                    <input type="checkbox" :value="{{ $header->id }}" x-model="selectedHeaders" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($isBaseHeader)
                                        <span class="text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold">ساختار پایه</span>
                                    @endif
                                    <div class="font-bold text-gray-900">{{ BaseStructureRegistry::formatDisplayName($header->title, (string) $headerUniqueId, $isBaseHeader) }}</div>
                                </div>
                                <div class="text-xs text-gray-400 font-mono">{{ $headerUniqueId }} · {{ $header->slug }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-xs font-mono text-gray-600">
                                {{ $header->component_alias ?: ($header->category_label ?: 'nav_header') }}
                            </td>
                            <td class="py-3.5 px-4">
                                @if($header->access_type === 'free')
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format($header->price) }} تومان</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold" dir="ltr">v{{ $header->current_version }}</span>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-700 font-bold">
                                {{ $grantCount }} سایت
                            </td>
                            <td class="py-3.5 px-4 text-left">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-grant-kind="{{ AssetRef::KIND_HEADER }}"
                                            data-grant-key="{{ $header->slug }}"
                                            data-grant-title="{{ $header->title }}"
                                            data-grant-version="{{ $header->current_version }}"
                                            @click="openGrantModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-medium transition">
                                        اختصاص به چند سایت
                                    </button>
                                    <button type="button" onclick="window.TBStudio && TBStudio.openAsset('header', {{ $header->id }})"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 font-medium transition">
                                        ویرایش زنده و پیش‌نمایش
                                    </button>
                                    <button type="button"
                                            data-price-kind="{{ AssetRef::KIND_HEADER }}"
                                            data-price-key="{{ $header->slug }}"
                                            data-price-title="{{ $header->title }}"
                                            data-price-access="{{ $header->access_type ?? 'free' }}"
                                            data-price-amount="{{ (int) ($header->price ?? 0) }}"
                                            data-price-discount="{{ $header->discount_price !== null ? (int) $header->discount_price : '' }}"
                                            data-price-tab="headers"
                                            @click="openPriceModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-medium transition">
                                        تعیین قیمت
                                    </button>
                                    <button type="button" @click="openVersionModal('{{ AssetRef::KIND_HEADER }}', '{{ $header->slug }}', '{{ route('admin.canvas-assets.header-presets.publish-version', $header) }}', '{{ $header->current_version }}')"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium transition">
                                        انتشار نسخه
                                    </button>
                                    @if($isBaseHeader)
                                        <span class="text-[10px] px-2 py-1 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 font-semibold" title="ساختار پایه قابل حذف نیست">محافظت‌شده</span>
                                    @else
                                        <button type="button"
                                                @click="openSingleDeleteModal('{{ route('admin.canvas-assets.header-presets.destroy', $header) }}', '{{ $header->title }}', 'قالب هدر', {{ $grantCount }})"
                                                class="p-1 text-gray-400 hover:text-rose-600 transition" title="حذف">✕</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-xs text-gray-400">هنوز قالب هدری ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: Create Header Preset -->
    <dialog id="modal-create-header" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
        <form method="POST" action="{{ route('admin.canvas-assets.header-presets.store') }}" class="space-y-4">
            @csrf
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <h3 class="font-bold text-gray-900 text-base">افزودن قالب هدر جدید</h3>
                <button type="button" onclick="document.getElementById('modal-create-header').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">عنوان هدر</label>
                    <input type="text" name="title" required placeholder="مثلاً: هدر فروشگاهی مدرن" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                    <input type="text" name="slug" required placeholder="مثلاً: header-ecommerce-v1" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نام کامپوننت / Alias</label>
                    <input type="text" name="component_alias" required value="nav_header" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                    <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                        <option value="free">رایگان (عمومی)</option>
                        <option value="paid" selected>پولی (مارکت‌پلیس / اختصاصی)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">قیمت هدر (تومان)</label>
                    <input type="number" name="price" value="89000" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نسخه اولیه</label>
                    <input type="text" name="current_version" value="1.0.0" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">ساختار بلوک‌های Canvas (JSON - اختیاری)</label>
                <textarea name="blocks" rows="3" placeholder='[{"type":"section","props":{...}}]' class="w-full text-xs rounded-xl border-gray-200 font-mono" dir="ltr"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="create-hdr-active" value="1" checked class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <label for="create-hdr-active" class="text-xs text-gray-700">قالب فعال و در دسترس باشد</label>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-create-header').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                <button type="button" onclick="(function(btn){ var form = btn.closest('form'); var area = form ? form.querySelector('textarea[name=blocks]') : null; if (window.TBStudio) { TBStudio.openNew('header', area ? area.value : ''); } })(this)"
                        class="px-4 py-2 text-xs font-medium bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 rounded-xl">پیش‌نمایش زنده</button>
                <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ایجاد قالب هدر</button>
            </div>
        </form>
    </dialog>

    <!-- ===================================================================== -->
    <!-- TAB 4: FOOTER PRESETS -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'footers'" class="space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">قالب‌های آماده فوتر (Footer Presets)</h2>
                <p class="text-xs text-gray-500 mt-0.5">مدیریت قالب‌های فوتر استاندارد با پشتیبانی از بلوک‌های Canvas و واگذاری به سایت‌ها.</p>
            </div>
            <div class="flex items-center gap-2">
                @if($footerPresets->isNotEmpty())
                    <button type="button"
                            @click="toggleSelectAll('selectedFooters', [{{ $footerPresets->pluck('id')->join(',') }}])"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition flex items-center gap-1.5">
                        <span x-text="selectedFooters.length === {{ $footerPresets->count() }} ? 'لغو انتخاب همه' : 'انتخاب همه ({{ $footerPresets->count() }})'"></span>
                    </button>
                    <button type="button"
                            x-show="selectedFooters.length > 0"
                            @click="openBulkGrantModal('footer', selectedFooters)"
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>اختصاص گروهی به سایت‌ها (<span x-text="selectedFooters.length"></span>)</span>
                    </button>
                    <button type="button"
                            x-show="selectedFooters.length > 0"
                            @click="openBulkDeleteModal('footer', 'قالب‌های فوتر', selectedFooters, '{{ route('admin.canvas-assets.assets.bulk-destroy') }}')"
                            class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span>حذف دسته‌جمعی (<span x-text="selectedFooters.length"></span>)</span>
                    </button>
                @endif
                <button type="button" onclick="document.getElementById('modal-create-footer').showModal()"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-medium transition shadow-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>افزودن قالب فوتر جدید</span>
                </button>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <table class="w-full text-right text-sm">
                <thead class="bg-gray-50 border-b border-gray-100 text-xs text-gray-500">
                    <tr>
                        <th class="py-3.5 px-4 w-10 text-center">
                            <input type="checkbox"
                                   @click="toggleSelectAll('selectedFooters', [{{ $footerPresets->pluck('id')->join(',') }}])"
                                   :checked="selectedFooters.length === {{ $footerPresets->count() }} && {{ $footerPresets->count() }} > 0"
                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        </th>
                        <th class="py-3.5 px-4 font-semibold">عنوان و شناسه فوتر</th>
                        <th class="py-3.5 px-4 font-semibold">دسته‌بندی</th>
                        <th class="py-3.5 px-4 font-semibold">نوع دسترسی / قیمت</th>
                        <th class="py-3.5 px-4 font-semibold">نسخه فعال</th>
                        <th class="py-3.5 px-4 font-semibold">اختصاص‌های فعال</th>
                        <th class="py-3.5 px-4 font-semibold text-left">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($footerPresets as $footer)
                        @php
                            $grantCount = $grantCounts->get(AssetRef::KIND_FOOTER . ':' . $footer->slug, 0);
                            $isBaseFooter = BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_FOOTER, (string) $footer->slug);
                            $footerUniqueId = $isBaseFooter ? BaseStructureRegistry::baseIdForFamily('footer') : (AssetRef::KIND_FOOTER . ':' . $footer->slug);
                        @endphp
                        <tr class="hover:bg-gray-50/60 transition {{ $isBaseFooter ? 'bg-amber-50/30' : '' }}" :class="selectedFooters.includes({{ $footer->id }}) ? 'bg-indigo-50/20' : ''">
                            <td class="py-3.5 px-4 text-center">
                                @if($isBaseFooter)
                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded bg-amber-100 text-amber-700 text-[10px] font-bold" title="ساختار پایه — محافظت‌شده">🔒</span>
                                @else
                                    <input type="checkbox" :value="{{ $footer->id }}" x-model="selectedFooters" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($isBaseFooter)
                                        <span class="text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold">ساختار پایه</span>
                                    @endif
                                    <div class="font-bold text-gray-900">{{ BaseStructureRegistry::formatDisplayName($footer->title, (string) $footerUniqueId, $isBaseFooter) }}</div>
                                </div>
                                <div class="text-xs text-gray-400 font-mono">{{ $footerUniqueId }} · {{ $footer->slug }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-600">
                                {{ $footer->category_label }}
                            </td>
                            <td class="py-3.5 px-4">
                                @if($footer->access_type === 'free')
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format($footer->price) }} تومان</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold" dir="ltr">v{{ $footer->current_version }}</span>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-700 font-bold">
                                {{ $grantCount }} سایت
                            </td>
                            <td class="py-3.5 px-4 text-left">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-grant-kind="{{ AssetRef::KIND_FOOTER }}"
                                            data-grant-key="{{ $footer->slug }}"
                                            data-grant-title="{{ $footer->title }}"
                                            data-grant-version="{{ $footer->current_version }}"
                                            @click="openGrantModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-medium transition">
                                        اختصاص به چند سایت
                                    </button>
                                    <button type="button" onclick="window.TBStudio && TBStudio.openAsset('footer', {{ $footer->id }})"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 font-medium transition">
                                        ویرایش زنده و پیش‌نمایش
                                    </button>
                                    <button type="button"
                                            data-price-kind="{{ AssetRef::KIND_FOOTER }}"
                                            data-price-key="{{ $footer->slug }}"
                                            data-price-title="{{ $footer->title }}"
                                            data-price-access="{{ $footer->access_type ?? 'free' }}"
                                            data-price-amount="{{ (int) ($footer->price ?? 0) }}"
                                            data-price-discount="{{ $footer->discount_price !== null ? (int) $footer->discount_price : '' }}"
                                            data-price-tab="footers"
                                            @click="openPriceModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-medium transition">
                                        تعیین قیمت
                                    </button>
                                    <button type="button" @click="openVersionModal('{{ AssetRef::KIND_FOOTER }}', '{{ $footer->slug }}', '{{ route('admin.canvas-assets.footer-presets.publish-version', $footer) }}', '{{ $footer->current_version }}')"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium transition">
                                        انتشار نسخه
                                    </button>
                                    @if($isBaseFooter)
                                        <span class="text-[10px] px-2 py-1 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 font-semibold" title="ساختار پایه قابل حذف نیست">محافظت‌شده</span>
                                    @else
                                        <button type="button"
                                                @click="openSingleDeleteModal('{{ route('admin.canvas-assets.footer-presets.destroy', $footer) }}', '{{ $footer->title }}', 'قالب فوتر', {{ $grantCount }})"
                                                class="p-1 text-gray-400 hover:text-rose-600 transition" title="حذف">✕</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-xs text-gray-400">هنوز قالب فوتری ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: Create Footer Preset -->
    <dialog id="modal-create-footer" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
        <form method="POST" action="{{ route('admin.canvas-assets.footer-presets.store') }}" class="space-y-4">
            @csrf
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <h3 class="font-bold text-gray-900 text-base">افزودن قالب فوتر جدید</h3>
                <button type="button" onclick="document.getElementById('modal-create-footer').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">عنوان فوتر</label>
                    <input type="text" name="title" required placeholder="مثلاً: فوتر جامع شرکتی" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                    <input type="text" name="slug" required placeholder="مثلاً: footer-corporate-v1" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">دسته‌بندی</label>
                    <input type="text" name="category_label" value="فوتر" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                    <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                        <option value="free">رایگان (عمومی)</option>
                        <option value="paid" selected>پولی (مارکت‌پلیس / اختصاصی)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">قیمت فوتر (تومان)</label>
                    <input type="number" name="price" value="69000" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نسخه اولیه</label>
                    <input type="text" name="current_version" value="1.0.0" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">ساختار بلوک‌های Canvas (JSON - اختیاری)</label>
                <textarea name="blocks" rows="3" placeholder='[{"type":"footer_block","props":{...}}]' class="w-full text-xs rounded-xl border-gray-200 font-mono" dir="ltr"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="create-ftr-active" value="1" checked class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <label for="create-ftr-active" class="text-xs text-gray-700">قالب فعال و در دسترس باشد</label>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-create-footer').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ایجاد قالب فوتر</button>
            </div>
        </form>
    </dialog>

    <!-- ===================================================================== -->
    <!-- TAB 5: SECTION PRESETS -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'sections'" class="space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">سکشن‌های آماده (Section Presets)</h2>
                <p class="text-xs text-gray-500 mt-0.5">مدیریت بخش‌های آماده از پیش طراحی‌شده (Hero، ویژگی‌ها، فراخوان، تعرفه‌ها و...).</p>
            </div>
            <div class="flex items-center gap-2">
                @if($sectionPresets->isNotEmpty())
                    <button type="button"
                            @click="toggleSelectAll('selectedSections', [{{ $sectionPresets->pluck('id')->join(',') }}])"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition flex items-center gap-1.5">
                        <span x-text="selectedSections.length === {{ $sectionPresets->count() }} ? 'لغو انتخاب همه' : 'انتخاب همه ({{ $sectionPresets->count() }})'"></span>
                    </button>
                    <button type="button"
                            x-show="selectedSections.length > 0"
                            @click="openBulkGrantModal('section', selectedSections)"
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>اختصاص گروهی به سایت‌ها (<span x-text="selectedSections.length"></span>)</span>
                    </button>
                    <button type="button"
                            x-show="selectedSections.length > 0"
                            @click="openBulkDeleteModal('section', 'سکشن‌های آماده', selectedSections, '{{ route('admin.canvas-assets.assets.bulk-destroy') }}')"
                            class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span>حذف دسته‌جمعی (<span x-text="selectedSections.length"></span>)</span>
                    </button>
                @endif
                <button type="button" onclick="document.getElementById('modal-create-section').showModal()"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-medium transition shadow-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>افزودن سکشن جدید</span>
                </button>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <table class="w-full text-right text-sm">
                <thead class="bg-gray-50 border-b border-gray-100 text-xs text-gray-500">
                    <tr>
                        <th class="py-3.5 px-4 w-10 text-center">
                            <input type="checkbox"
                                   @click="toggleSelectAll('selectedSections', [{{ $sectionPresets->pluck('id')->join(',') }}])"
                                   :checked="selectedSections.length === {{ $sectionPresets->count() }} && {{ $sectionPresets->count() }} > 0"
                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        </th>
                        <th class="py-3.5 px-4 font-semibold">عنوان و شناسه سکشن</th>
                        <th class="py-3.5 px-4 font-semibold">دسته‌بندی</th>
                        <th class="py-3.5 px-4 font-semibold">نوع دسترسی / قیمت</th>
                        <th class="py-3.5 px-4 font-semibold">نسخه فعال</th>
                        <th class="py-3.5 px-4 font-semibold">اختصاص‌های فعال</th>
                        <th class="py-3.5 px-4 font-semibold text-left">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($sectionPresets as $section)
                        @php
                            $grantCount = $grantCounts->get(AssetRef::KIND_SECTION . ':' . $section->slug, 0);
                            $isBaseSection = BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_SECTION, (string) $section->slug);
                            $sectionUniqueId = $isBaseSection ? BaseStructureRegistry::baseIdForFamily('section') : (AssetRef::KIND_SECTION . ':' . $section->slug);
                        @endphp
                        <tr class="hover:bg-gray-50/60 transition {{ $isBaseSection ? 'bg-amber-50/30' : '' }}" :class="selectedSections.includes({{ $section->id }}) ? 'bg-indigo-50/20' : ''">
                            <td class="py-3.5 px-4 text-center">
                                @if($isBaseSection)
                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded bg-amber-100 text-amber-700 text-[10px] font-bold" title="ساختار پایه — محافظت‌شده">🔒</span>
                                @else
                                    <input type="checkbox" :value="{{ $section->id }}" x-model="selectedSections" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($isBaseSection)
                                        <span class="text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 font-bold">ساختار پایه</span>
                                    @endif
                                    <div class="font-bold text-gray-900">{{ BaseStructureRegistry::formatDisplayName($section->title, (string) $sectionUniqueId, $isBaseSection) }}</div>
                                </div>
                                <div class="text-xs text-gray-400 font-mono">{{ $sectionUniqueId }} · {{ $section->slug }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-600">
                                {{ $section->category_label }}
                            </td>
                            <td class="py-3.5 px-4">
                                @if($section->access_type === 'free')
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format($section->price) }} تومان</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold" dir="ltr">v{{ $section->current_version }}</span>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-700 font-bold">
                                {{ $grantCount }} سایت
                            </td>
                            <td class="py-3.5 px-4 text-left">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-grant-kind="{{ AssetRef::KIND_SECTION }}"
                                            data-grant-key="{{ $section->slug }}"
                                            data-grant-title="{{ $section->title }}"
                                            data-grant-version="{{ $section->current_version }}"
                                            @click="openGrantModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-medium transition">
                                        اختصاص به چند سایت
                                    </button>
                                    <button type="button" onclick="window.TBStudio && TBStudio.openAsset('section', {{ $section->id }})"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 font-medium transition">
                                        ویرایش زنده و پیش‌نمایش
                                    </button>
                                    <button type="button"
                                            data-price-kind="{{ AssetRef::KIND_SECTION }}"
                                            data-price-key="{{ $section->slug }}"
                                            data-price-title="{{ $section->title }}"
                                            data-price-access="{{ $section->access_type ?? 'free' }}"
                                            data-price-amount="{{ (int) ($section->price ?? 0) }}"
                                            data-price-discount="{{ $section->discount_price !== null ? (int) $section->discount_price : '' }}"
                                            data-price-tab="sections"
                                            @click="openPriceModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-medium transition">
                                        تعیین قیمت
                                    </button>
                                    <button type="button" @click="openVersionModal('{{ AssetRef::KIND_SECTION }}', '{{ $section->slug }}', '{{ route('admin.canvas-assets.section-presets.publish-version', $section) }}', '{{ $section->current_version }}')"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium transition">
                                        انتشار نسخه
                                    </button>
                                    @if($isBaseSection)
                                        <span class="text-[10px] px-2 py-1 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 font-semibold" title="ساختار پایه قابل حذف نیست">محافظت‌شده</span>
                                    @else
                                        <button type="button"
                                                @click="openSingleDeleteModal('{{ route('admin.canvas-assets.section-presets.destroy', $section) }}', '{{ $section->title }}', 'سکشن آماده', {{ $grantCount }})"
                                                class="p-1 text-gray-400 hover:text-rose-600 transition" title="حذف">✕</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-xs text-gray-400">هنوز سکشنی ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: Create Section Preset -->
    <dialog id="modal-create-section" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-lg border border-gray-100">
        <form method="POST" action="{{ route('admin.canvas-assets.section-presets.store') }}" class="space-y-4">
            @csrf
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <h3 class="font-bold text-gray-900 text-base">افزودن سکشن جدید</h3>
                <button type="button" onclick="document.getElementById('modal-create-section').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">عنوان سکشن</label>
                    <input type="text" name="title" required placeholder="مثلاً: هیرو سکشن معرفی محصول" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">شناسه یکتا (Slug)</label>
                    <input type="text" name="slug" required placeholder="مثلاً: section-hero-intro-v1" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">دسته‌بندی</label>
                    <input type="text" name="category_label" value="هیرو" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                    <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                        <option value="free">رایگان (عمومی)</option>
                        <option value="paid" selected>پولی (مارکت‌پلیس / اختصاصی)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">قیمت سکشن (تومان)</label>
                    <input type="number" name="price" value="49000" class="w-full text-sm rounded-xl border-gray-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">نسخه اولیه</label>
                    <input type="text" name="current_version" value="1.0.0" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">ساختار بلوک‌های Canvas (JSON - اختیاری)</label>
                <textarea name="blocks" rows="3" placeholder='[{"type":"hero","props":{...}}]' class="w-full text-xs rounded-xl border-gray-200 font-mono" dir="ltr"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="create-sec-active" value="1" checked class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                <label for="create-sec-active" class="text-xs text-gray-700">سکشن فعال و در دسترس باشد</label>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-create-section').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ایجاد سکشن</button>
            </div>
        </form>
    </dialog>

    <!-- ===================================================================== -->
    <!-- TAB 4: MOTION GRAPHICS -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'motions'" class="space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">ویجت‌های موشن گرافیک (Motion Graphics)</h2>
                <p class="text-xs text-gray-500 mt-0.5">مدیریت تجاری و قیمت‌گذاری تکی موشن گرافیک‌ها، صدور لایسنس و انتشار نسخه برای Canvas.</p>
            </div>
            <div class="flex items-center gap-2">
                @if($motions->isNotEmpty())
                    <button type="button"
                            @click="toggleSelectAll('selectedMotions', [{{ $motions->pluck('id')->join(',') }}])"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition flex items-center gap-1.5">
                        <span x-text="selectedMotions.length === {{ $motions->count() }} ? 'لغو انتخاب همه' : 'انتخاب همه ({{ $motions->count() }})'"></span>
                    </button>
                    <button type="button"
                            x-show="selectedMotions.length > 0"
                            @click="openBulkGrantModal('motion', selectedMotions)"
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>اختصاص گروهی به سایت‌ها (<span x-text="selectedMotions.length"></span>)</span>
                    </button>
                    <button type="button"
                            x-show="selectedMotions.length > 0"
                            @click="openBulkDeleteModal('motion', 'موشن گرافیک‌ها', selectedMotions, '{{ route('admin.canvas-assets.assets.bulk-destroy') }}')"
                            class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span>حذف دسته‌جمعی (<span x-text="selectedMotions.length"></span>)</span>
                    </button>
                @endif
                @if(Route::has('admin.motion-graphics.catalog.index'))
                    <a href="{{ route('admin.motion-graphics.catalog.index') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-sm font-medium transition flex items-center gap-1.5">
                        <span>کاتالوگ فنی موشن‌ها</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                    </a>
                @endif
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <table class="w-full text-right text-sm">
                <thead class="bg-gray-50 border-b border-gray-100 text-xs text-gray-500">
                    <tr>
                        <th class="py-3.5 px-4 w-10 text-center">
                            <input type="checkbox"
                                   @click="toggleSelectAll('selectedMotions', [{{ $motions->pluck('id')->join(',') }}])"
                                   :checked="selectedMotions.length === {{ $motions->count() }} && {{ $motions->count() }} > 0"
                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        </th>
                        <th class="py-3.5 px-4 font-semibold">عنوان موشن گرافیک</th>
                        <th class="py-3.5 px-4 font-semibold">موتور / فرمت</th>
                        <th class="py-3.5 px-4 font-semibold">مدل تجاری / قیمت</th>
                        <th class="py-3.5 px-4 font-semibold">نسخه</th>
                        <th class="py-3.5 px-4 font-semibold">اختصاص‌های فعال</th>
                        <th class="py-3.5 px-4 font-semibold text-left">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($motions as $motion)
                        @php
                            $grantCount = $grantCounts->get(AssetRef::KIND_MOTION . ':' . $motion->slug, 0);
                        @endphp
                        <tr class="hover:bg-gray-50/60 transition" :class="selectedMotions.includes({{ $motion->id }}) ? 'bg-indigo-50/20' : ''">
                            <td class="py-3.5 px-4 text-center">
                                <input type="checkbox" :value="{{ $motion->id }}" x-model="selectedMotions" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-gray-900">{{ BaseStructureRegistry::formatDisplayName($motion->name, AssetRef::KIND_MOTION . ':' . $motion->slug, false) }}</div>
                                <div class="text-xs text-gray-400 font-mono">{{ AssetRef::KIND_MOTION }}:{{ $motion->slug }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-xs font-mono text-gray-600">
                                {{ $motion->engine ?? 'lottie' }} / {{ $motion->asset_type ?? 'json' }}
                            </td>
                            <td class="py-3.5 px-4">
                                @if(($motion->access_type ?? 'free') === 'free')
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                @else
                                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format($motion->price ?? 0) }} تومان</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold" dir="ltr">v{{ $motion->current_version ?: ($motion->published_version ? '1.0.' . $motion->published_version : '1.0.0') }}</span>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-700 font-bold">
                                {{ $grantCount }} سایت
                            </td>
                            <td class="py-3.5 px-4 text-left">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-grant-kind="{{ AssetRef::KIND_MOTION }}"
                                            data-grant-key="{{ $motion->slug }}"
                                            data-grant-title="{{ $motion->name }}"
                                            data-grant-version="{{ $motion->current_version ?: '1.0.0' }}"
                                            @click="openGrantModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-medium transition">
                                        اختصاص به چند سایت
                                    </button>
                                    <button type="button" onclick="window.TBStudio && TBStudio.openAsset('motion', {{ $motion->id }})"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-violet-50 hover:bg-violet-100 text-violet-700 border border-violet-200 font-medium transition">
                                        ویرایش زنده و پیش‌نمایش
                                    </button>
                                    <button type="button" onclick="document.getElementById('modal-edit-motion-{{ $motion->id }}').showModal()"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium transition">
                                        قیمت‌گذاری
                                    </button>
                                    <button type="button" @click="openVersionModal('{{ AssetRef::KIND_MOTION }}', '{{ $motion->slug }}', '{{ route('admin.canvas-assets.motions.publish-version', $motion->id) }}', '{{ $motion->current_version ?: '1.0.0' }}')"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium transition">
                                        انتشار نسخه
                                    </button>
                                    <button type="button"
                                            @click="openSingleDeleteModal('{{ route('admin.canvas-assets.motions.destroy', $motion->id) }}', '{{ $motion->name }}', 'موشن گرافیک', {{ $grantCount }})"
                                            class="p-1 text-gray-400 hover:text-rose-600 transition" title="حذف موشن">✕</button>
                                </div>
                            </td>
                        </tr>

                        <!-- Modal: Edit Motion Commercial -->
                        <dialog id="modal-edit-motion-{{ $motion->id }}" class="modal rounded-2xl p-6 bg-white shadow-xl backdrop:bg-black/40 w-full max-w-md border border-gray-100">
                            <form method="POST" action="{{ route('admin.canvas-assets.motions.commercial.update', $motion->id) }}" class="space-y-4">
                                @csrf
                                @method('PUT')
                                <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                                    <h3 class="font-bold text-gray-900 text-base">تنظیمات تجاری موشن «{{ $motion->name }}»</h3>
                                    <button type="button" onclick="document.getElementById('modal-edit-motion-{{ $motion->id }}').close()" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">نوع دسترسی</label>
                                    <select name="access_type" class="w-full text-sm rounded-xl border-gray-200">
                                        <option value="free" {{ ($motion->access_type ?? 'free') === 'free' ? 'selected' : '' }}>رایگان (عمومی)</option>
                                        <option value="paid" {{ ($motion->access_type ?? '') === 'paid' ? 'selected' : '' }}>پولی (مارکت‌پلیس / اختصاصی)</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">قیمت (تومان)</label>
                                        <input type="number" name="price" value="{{ $motion->price ?? 0 }}" class="w-full text-sm rounded-xl border-gray-200">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">قیمت با تخفیف</label>
                                        <input type="number" name="discount_price" value="{{ $motion->discount_price ?? '' }}" class="w-full text-sm rounded-xl border-gray-200">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-700 mb-1">نسخه فعلی</label>
                                    <input type="text" name="current_version" value="{{ $motion->current_version ?: '1.0.0' }}" class="w-full text-sm rounded-xl border-gray-200 font-mono" dir="ltr">
                                </div>
                                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                                    <button type="button" onclick="document.getElementById('modal-edit-motion-{{ $motion->id }}').close()" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                                    <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl">ذخیره قیمت</button>
                                </div>
                            </form>
                        </dialog>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-xs text-gray-400">موشن گرافیکی در پایگاه‌داده یافت نشد.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 7: LIBRARY TEMPLATES -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'templates'" class="space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">قالب‌های کتابخانه Canvas</h2>
                <p class="text-xs text-gray-500 mt-0.5">اختصاص قالب‌های هدر، فوتر، سکشن و صفحه به یک یا چند سایت مشتری.</p>
            </div>
            @if($templates->isNotEmpty())
                <div class="flex items-center gap-2">
                    <button type="button"
                            @click="toggleSelectAll('selectedTemplates', filteredTemplateIds)"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-medium transition flex items-center gap-1.5">
                        <span x-text="selectedTemplates.length === filteredTemplateIds.length ? 'لغو انتخاب همه' : 'انتخاب همه این تب (' + filteredTemplateIds.length + ')'"></span>
                    </button>
                    <button type="button"
                            x-show="selectedTemplates.length > 0"
                            @click="openBulkGrantModal('template', selectedTemplates)"
                            class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>اختصاص گروهی به سایت‌ها (<span x-text="selectedTemplates.length"></span>)</span>
                    </button>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2" data-testid="template-type-tabs">
            @foreach(['header' => 'هدرها', 'footer' => 'فوترها', 'section' => 'سکشن‌ها'] as $type => $label)
                <button type="button" @click="templateTypeFilter = '{{ $type }}'"
                        :class="templateTypeFilter === '{{ $type }}' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50'"
                        class="px-4 py-2 rounded-xl text-sm font-medium transition"
                        data-testid="template-tab-{{ $type }}">
                    {{ $label }}
                    <span class="text-xs opacity-70">({{ $templates->where('type', $type)->count() + ($type === 'section' ? $templates->where('type', 'page')->count() : 0) }})</span>
                </button>
            @endforeach
        </div>
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto">
            <table class="w-full min-w-[760px] text-right text-sm">
                <thead class="bg-gray-50 border-b border-gray-100 text-xs text-gray-500">
                    <tr>
                        <th class="py-3.5 px-4 w-10 text-center">
                            <input type="checkbox"
                                   @click="toggleSelectAll('selectedTemplates', filteredTemplateIds)"
                                   :checked="selectedTemplates.length === filteredTemplateIds.length && filteredTemplateIds.length > 0"
                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        </th>
                        <th class="py-3.5 px-4 font-semibold">عنوان و شناسه قالب</th>
                        <th class="py-3.5 px-4 font-semibold">نوع قالب</th>
                        <th class="py-3.5 px-4 font-semibold">دسته‌بندی</th>
                        <th class="py-3.5 px-4 font-semibold">نوع دسترسی / قیمت</th>
                        <th class="py-3.5 px-4 font-semibold">اختصاص‌های فعال</th>
                        <th class="py-3.5 px-4 font-semibold text-left">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($templates as $template)
                        @php
                            $grantCount = $grantCounts->get(AssetRef::KIND_TEMPLATE . ':' . $template['key'], 0);
                            $tplAccessType = $template['access_type'] ?? 'free';
                            $tplPrice = (int) ($template['price'] ?? 0);
                            $tplDiscount = $template['discount_price'] ?? null;
                        @endphp
                        <tr class="hover:bg-gray-50/60 transition" x-show="templateTypeFilter === '{{ $template['type'] }}' || (templateTypeFilter === 'section' && '{{ $template['type'] }}' === 'page')" :class="selectedTemplates.includes('{{ $template['key'] }}') ? 'bg-indigo-50/20' : ''">
                            <td class="py-3.5 px-4 text-center">
                                <input type="checkbox" value="{{ $template['key'] }}" x-model="selectedTemplates" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-gray-900">{{ $template['display_name'] ?? BaseStructureRegistry::formatDisplayName($template['name'], $template['id'] ?? ('lib:' . $template['key']), false) }}</div>
                                <div class="text-xs text-gray-400 font-mono">{{ $template['id'] ?? ('lib:' . $template['key']) }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-600">{{ $template['type_label'] }}</td>
                            <td class="py-3.5 px-4 text-xs text-gray-600">{{ $template['category_label'] }}</td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($tplAccessType === 'free')
                                        <span class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-medium">رایگان</span>
                                    @else
                                        <span class="text-xs px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200 font-medium">{{ number_format($tplPrice) }} تومان</span>
                                    @endif
                                    <span class="text-[11px] px-2 py-0.5 rounded-full border font-medium {{ $template['access_label'] === 'عمومی' ? 'bg-slate-50 text-slate-600 border-slate-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200' }}">{{ $template['access_label'] }}</span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-gray-700 font-bold">{{ $grantCount }} سایت</td>
                            <td class="py-3.5 px-4 text-left">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-grant-kind="{{ AssetRef::KIND_TEMPLATE }}"
                                            data-grant-key="{{ $template['key'] }}"
                                            data-grant-title="{{ $template['name'] }}"
                                            data-grant-version=""
                                            @click="openGrantModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-medium transition">
                                        اختصاص به چند سایت
                                    </button>
                                    <button type="button"
                                            data-price-kind="{{ AssetRef::KIND_TEMPLATE }}"
                                            data-price-key="{{ $template['key'] }}"
                                            data-price-title="{{ $template['name'] }}"
                                            data-price-access="{{ $tplAccessType }}"
                                            data-price-amount="{{ $tplPrice }}"
                                            data-price-discount="{{ $tplDiscount !== null ? (int) $tplDiscount : '' }}"
                                            data-price-tab="templates"
                                            @click="openPriceModalFrom($el)"
                                            class="text-xs px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-medium transition">
                                        تعیین قیمت
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-xs text-gray-400">قالبی در کتابخانه یافت نشد.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB 8: ACTIVE SITE GRANTS & REVOCATION -->
    <!-- ===================================================================== -->
    <div x-show="activeTab === 'grants'" class="space-y-6" style="display: none;">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <h2 class="text-lg font-bold text-gray-900">سایت‌های دارای دسترسی به دارایی‌های Canvas</h2>
                <p class="text-xs text-gray-500 mt-0.5">مشاهده، بررسی، فیلتر و لغو فوری دسترسی سایت‌های مشتری به هدرها، فوترها، دکمه‌ها، آیکن‌ها و موشن‌های تجاری.</p>
            </div>
            <div class="flex items-center flex-wrap gap-2">
                <!-- Advanced Filter: Asset Kind -->
                <select x-model="grantFilterKind" class="text-xs px-3 py-2 rounded-xl border border-gray-200 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300">
                    <option value="">همه انواع دارایی</option>
                    <option value="header">قالب‌های هدر</option>
                    <option value="footer">قالب‌های فوتر</option>
                    <option value="section">سکشن‌های آماده</option>
                    <option value="button_pack">پکیج‌های دکمه</option>
                    <option value="icon_pack">پکیج‌های آیکن</option>
                    <option value="motion">موشن گرافیک‌ها</option>
                    <option value="template">قالب‌های صفحه</option>
                </select>

                <!-- Search input -->
                <input type="text" x-model="grantSearch" placeholder="جستجوی سایت یا دارایی..." class="text-xs px-3 py-2 rounded-xl border border-gray-200 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300 w-56">

                <!-- Bulk Delete Button -->
                <button type="button"
                        x-show="selectedGrants.length > 0"
                        @click="openBulkDeleteModal('grant', 'گرنت‌های دسترسی سایت', selectedGrants, '{{ route('admin.canvas-assets.grants.bulk-destroy') }}')"
                        class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                    <span>لغو و حذف دسته‌جمعی (<span x-text="selectedGrants.length"></span>)</span>
                </button>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            @if($activeGrants->isEmpty())
                <div class="p-8 text-center text-gray-400 text-sm">
                    در حال حاضر هیچ دارایی اختصاص‌یافته‌ای برای سایت‌ها ثبت نشده است.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-right text-xs">
                        <thead class="bg-gray-50 border-b border-gray-100 text-gray-500">
                            <tr>
                                <th class="py-3 px-4 w-10 text-center">
                                    <input type="checkbox"
                                           @click="toggleSelectAll('selectedGrants', [{{ $activeGrants->pluck('id')->join(',') }}])"
                                           :checked="selectedGrants.length === {{ $activeGrants->count() }} && {{ $activeGrants->count() }} > 0"
                                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                </th>
                                <th class="py-3 px-4 font-semibold">شناسه</th>
                                <th class="py-3 px-4 font-semibold">نوع دارایی</th>
                                <th class="py-3 px-4 font-semibold">کلید دارایی</th>
                                <th class="py-3 px-4 font-semibold">سایت هدف</th>
                                <th class="py-3 px-4 font-semibold">دامنه</th>
                                <th class="py-3 px-4 font-semibold">نسخه</th>
                                <th class="py-3 px-4 font-semibold">تاریخ اعطا</th>
                                <th class="py-3 px-4 font-semibold text-center">عملیات لغو دسترسی</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($activeGrants as $grant)
                                @php
                                    $kindBadges = [
                                        'header' => ['bg' => 'bg-purple-50 text-purple-700 border-purple-200', 'label' => 'قالب هدر'],
                                        'footer' => ['bg' => 'bg-blue-50 text-blue-700 border-blue-200', 'label' => 'قالب فوتر'],
                                        'section' => ['bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'label' => 'سکشن آماده'],
                                        'button_pack' => ['bg' => 'bg-pink-50 text-pink-700 border-pink-200', 'label' => 'پک دکمه'],
                                        'icon_pack' => ['bg' => 'bg-amber-50 text-amber-700 border-amber-200', 'label' => 'پک آیکن'],
                                        'motion' => ['bg' => 'bg-indigo-50 text-indigo-700 border-indigo-200', 'label' => 'موشن گرافیک'],
                                        'template' => ['bg' => 'bg-teal-50 text-teal-700 border-teal-200', 'label' => 'قالب صفحه'],
                                    ];
                                    $kBadge = $kindBadges[$grant->asset_kind] ?? ['bg' => 'bg-gray-50 text-gray-700 border-gray-200', 'label' => $grant->asset_kind];
                                @endphp
                                <tr class="hover:bg-gray-50 transition"
                                    :class="selectedGrants.includes({{ $grant->id }}) ? 'bg-indigo-50/20' : ''"
                                    x-show="(!grantFilterKind || '{{ $grant->asset_kind }}' === grantFilterKind) && (!grantSearch || '{{ strtolower($grant->asset_key . ' ' . ($grant->site?->title ?? '') . ' ' . ($grant->site?->domain ?? '')) }}'.includes(grantSearch.toLowerCase()))">
                                    <td class="py-3 px-4 text-center">
                                        <input type="checkbox" :value="{{ $grant->id }}" x-model="selectedGrants" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    </td>
                                    <td class="py-3 px-4 font-mono text-gray-400">#{{ $grant->id }}</td>
                                    <td class="py-3 px-4">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $kBadge['bg'] }}">
                                            {{ $kBadge['label'] }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 font-bold text-gray-800 font-mono">{{ $grant->asset_key }}</td>
                                    <td class="py-3 px-4 font-medium text-gray-900">{{ $grant->site?->title ?? '—' }}</td>
                                    <td class="py-3 px-4 font-mono text-gray-500 dir-ltr text-right">{{ $grant->site?->domain ?? '—' }}</td>
                                    <td class="py-3 px-4 font-mono text-gray-600">{{ $grant->granted_version ?: '1.0.0' }}</td>
                                    <td class="py-3 px-4 text-gray-500">{{ $grant->granted_at ? \App\Helpers\Jalali::formatFa($grant->granted_at) : '—' }}</td>
                                    <td class="py-3 px-4 text-center">
                                        <button type="button"
                                                @click="openSingleDeleteModal('{{ route('admin.canvas-assets.grants.destroy', $grant) }}', '{{ $grant->asset_key }} (سایت: {{ $grant->site?->title ?? $grant->site_id }})', 'گرنت دسترسی سایت', 1)"
                                                class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-medium transition inline-flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                            <span>لغو اختصاص از سایت</span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- GLOBAL MODAL: GRANT ASSET TO SITE(S) -->
    <!-- ===================================================================== -->
    <div x-show="grantModalOpen"
         @keydown.escape.window="grantModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs"
         style="display: none;">
        <div @click.self="grantModalOpen = false"
             role="dialog"
             aria-modal="true"
             aria-labelledby="grant-modal-title"
             class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 shadow-2xl border border-gray-100 space-y-4 text-right">
            <div class="flex items-start justify-between gap-4 pb-3 border-b border-gray-100">
                <div>
                    <h3 id="grant-modal-title" class="font-bold text-gray-900 text-base">اختصاص به چند سایت</h3>
                    <p class="text-xs text-gray-500 mt-1">دارایی‌ها و سایت‌های موردنظر را انتخاب کنید؛ اختصاص‌های موجود حفظ می‌شوند.</p>
                </div>
                <button type="button" @click="grantModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg" aria-label="بستن">✕</button>
            </div>

            <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-3 space-y-1.5">
                <div class="text-xs font-semibold text-gray-700">دارایی‌های انتخاب‌شده (<span x-text="grantAssets.length"></span>)</div>
                <template x-for="(asset, index) in grantAssets" :key="asset.kind + ':' + asset.key">
                    <div class="flex items-center justify-between gap-3 text-xs">
                        <span class="font-medium text-gray-800" x-text="asset.title"></span>
                        <span class="font-mono text-gray-400" dir="ltr" x-text="asset.kind + ':' + asset.key"></span>
                    </div>
                </template>
            </div>

            <form method="POST"
                  :action="grantAssets.length === 1 ? '{{ route('admin.canvas-assets.grants.store') }}' : '{{ route('admin.canvas-assets.grants.bulk') }}'"
                  class="space-y-4">
                @csrf
                <template x-if="grantAssets.length === 1">
                    <div>
                        <input type="hidden" name="asset_kind" :value="grantAssets[0].kind">
                        <input type="hidden" name="asset_key" :value="grantAssets[0].key">
                        <input type="hidden" name="version" :value="grantAssets[0].version">
                    </div>
                </template>
                <template x-if="grantAssets.length > 1">
                    <div>
                        <template x-for="(asset, index) in grantAssets" :key="asset.kind + ':' + asset.key">
                            <div>
                                <input type="hidden" :name="`assets[${index}][asset_kind]`" :value="asset.kind">
                                <input type="hidden" :name="`assets[${index}][asset_key]`" :value="asset.key">
                                <input type="hidden" :name="`assets[${index}][version]`" :value="asset.version">
                            </div>
                        </template>
                    </div>
                </template>

                <div>
                    <input type="text"
                           x-model="grantSiteSearch"
                           placeholder="جستجو بر اساس نام یا دامنه سایت..."
                           aria-label="جستجوی سایت"
                           class="w-full text-sm rounded-xl border-gray-200 px-3 py-2 focus:ring-2 focus:ring-indigo-300">

                    <div class="flex flex-wrap items-center justify-between gap-2 mt-3 mb-1.5">
                        <div class="flex items-center gap-2">
                            <label class="flex items-center gap-1.5 text-xs font-medium text-gray-700 cursor-pointer select-none">
                                <input type="checkbox"
                                       data-testid="grant-select-all-sites"
                                       :checked="grantAllFilteredSelected"
                                       x-effect="$el.indeterminate = grantSomeFilteredSelected"
                                       @change="toggleGrantSitesSelection()"
                                       :disabled="grantFilteredSites.length === 0"
                                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40">
                                <span>انتخاب همه سایت‌ها</span>
                            </label>
                            <button type="button"
                                    data-testid="grant-clear-sites"
                                    @click="clearGrantSelection()"
                                    :disabled="grantSelectedSites.length === 0"
                                    class="text-[11px] text-gray-500 hover:underline disabled:text-gray-300 disabled:no-underline">لغو انتخاب همه</button>
                        </div>
                        <span class="text-[11px] text-indigo-700 font-semibold" data-testid="grant-site-counter">
                            <span x-text="grantSelectedSites.length"></span> از <span x-text="grantSites.length"></span> سایت انتخاب شده
                        </span>
                    </div>

                    <div class="max-h-60 overflow-y-auto border border-gray-200 rounded-xl p-2 space-y-1 bg-gray-50/50">
                        <template x-for="site in grantSites" :key="site.id">
                            <label x-show="grantSiteMatches(site)"
                                   class="flex items-center gap-2 p-2 hover:bg-white rounded-lg cursor-pointer text-xs transition">
                                <input type="checkbox"
                                       name="site_ids[]"
                                       :value="site.id"
                                       x-model="grantSelectedSites"
                                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="font-medium text-gray-800" x-text="site.title"></span>
                                <span class="text-gray-400 text-[11px] font-mono mr-auto" dir="ltr" x-text="site.domain"></span>
                                <span x-show="siteGrantCount(site.id) > 0"
                                      x-text="`دارای دسترسی به ${siteGrantCount(site.id)} از ${grantAssets.length} دارایی`"
                                      class="text-[10px] px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-semibold whitespace-nowrap"></span>
                            </label>
                        </template>
                        <p x-show="grantSites.length === 0" class="py-6 text-center text-xs text-gray-400">سایتی برای اختصاص وجود ندارد.</p>
                    </div>
                    <p class="text-[11px] text-gray-400 mt-1">
                        <span x-text="grantSites.length"></span> سایت موجود |
                        <span x-text="grantFilteredSites.length"></span> سایت منطبق با جستجو |
                        <span x-text="grantSelectedSites.length"></span> سایت انتخاب شده
                        <span x-show="grantSiteSearch.trim() !== ''">(انتخاب همه فقط سایت‌های منطبق را انتخاب می‌کند)</span>
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">توضیحات یا شناسه فاکتور / سفارش (اختیاری)</label>
                    <input type="text" name="reference" maxlength="191" placeholder="مثلاً: هدیه ثبت نام / سفارش پلن VIP" class="w-full text-sm rounded-xl border-gray-200">
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" @click="grantModalOpen = false" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                    <button type="submit"
                            :disabled="grantAssets.length === 0 || grantSelectedSites.length === 0"
                            class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl shadow-sm disabled:bg-gray-300 disabled:cursor-not-allowed">تأیید و بازگشایی دسترسی</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- GLOBAL MODAL: COMMERCIAL PRICING (ALL ASSET TABS) -->
    <!-- ===================================================================== -->
    <div x-show="priceModalOpen"
         @keydown.escape.window="priceModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs"
         style="display: none;">
        <div @click.self="priceModalOpen = false"
             role="dialog"
             aria-modal="true"
             aria-labelledby="price-modal-title"
             class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-100 space-y-4 text-right">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <div>
                    <h3 id="price-modal-title" class="font-bold text-gray-900 text-base">تعیین قیمت و وضعیت تجاری</h3>
                    <div class="text-xs text-gray-500 mt-0.5">
                        دارایی: <span class="font-bold text-indigo-700" x-text="priceTitle"></span>
                        <span class="font-mono text-gray-400 mr-1" dir="ltr" x-text="'(' + priceKind + ':' + priceKey + ')'"></span>
                    </div>
                </div>
                <button type="button" @click="priceModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg" aria-label="بستن">✕</button>
            </div>

            <form method="POST" action="{{ route('admin.canvas-assets.commercial.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="asset_kind" :value="priceKind">
                <input type="hidden" name="asset_key" :value="priceKey">
                <input type="hidden" name="tab" :value="priceTab">

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">وضعیت دسترسی (رایگان / پولی)</label>
                    <select name="access_type" x-model="priceAccessType"
                            @change="if (priceAccessType === 'free') { priceAmount = 0; priceDiscount = ''; }"
                            class="w-full text-sm rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="free">رایگان (free)</option>
                        <option value="paid">پولی (paid)</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3" x-show="priceAccessType === 'paid'">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">مبلغ قیمت (تومان)</label>
                        <input type="number" name="price" min="0" x-model="priceAmount"
                               :required="priceAccessType === 'paid'"
                               class="w-full text-sm rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">قیمت با تخفیف (اختیاری)</label>
                        <input type="number" name="discount_price" min="0" x-model="priceDiscount"
                               class="w-full text-sm rounded-xl border-gray-200 focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" @click="priceModalOpen = false" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                    <button type="submit" class="px-4 py-2 text-xs font-semibold bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl shadow-sm">ذخیره قیمت</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- GLOBAL MODAL: PUBLISH NEW VERSION -->
    <!-- ===================================================================== -->
    <div x-show="versionModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs" style="display: none;">
        <div @click.away="versionModalOpen = false" class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-100 space-y-4 text-right">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <div>
                    <h3 class="font-bold text-gray-900 text-base">انتشار نسخه جدید دارایی</h3>
                    <div class="text-xs text-gray-500 mt-0.5">
                        دارایی: <span class="font-mono text-indigo-700" x-text="versionAssetKey"></span>
                        (نسخه فعلی: <span class="font-mono text-gray-600" x-text="versionCurrent"></span>)
                    </div>
                </div>
                <button type="button" @click="versionModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>

            <form method="POST" :action="versionActionUrl" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">شماره نگارش جدید (SemVer استاندارد)</label>
                    <input type="text" name="version" required placeholder="مثلاً: 1.1.0" class="w-full text-sm rounded-xl border-gray-200 font-mono text-center" dir="ltr">
                    <span class="text-[11px] text-gray-400 mt-1 block">باید طبق ساختار Major.Minor.Patch و بزرگتر از نسخه فعلی باشد.</span>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">تاریخچه تغییرات این نگارش (Changelog)</label>
                    <textarea name="changelog" rows="3" required placeholder="مثلاً: افزودن پریست‌های جدید نئونی، بهبود گرادیان‌ها و انیمیشن هاور" class="w-full text-xs rounded-xl border-gray-200"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" @click="versionModalOpen = false" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                    <button type="submit" class="px-4 py-2 text-xs font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl shadow-sm">انتشار نسخه جدید</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL: ELEMENTOR CONVERTER / AI QUICK BUILD -->
    <!-- ===================================================================== -->
    <div x-show="aiModalOpen" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-start justify-center p-4">
        <div @click.away="aiModalOpen = false" class="bg-white rounded-2xl max-w-4xl w-full p-6 shadow-2xl border border-gray-100 space-y-4 text-right my-6">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-l from-fuchsia-600 to-indigo-600 text-white flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"></path></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-900 text-base">تبدیل خودکار کد المنتور / ساخت سریع با هوش مصنوعی</h3>
                        <p class="text-xs text-gray-500 mt-0.5">کد المنتور را بچسبانید یا قالب را با یک توضیح فارسی بسازید؛ خروجی استاندارد Canvas قبل از ذخیره در کادر JSON نمایش داده می‌شود.</p>
                    </div>
                </div>
                <button type="button" @click="aiModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>

            <div class="grid grid-cols-3 gap-2 p-1 bg-gray-100 rounded-xl text-xs font-semibold">
                <button type="button" @click="aiTab = 'elementor'"
                        :class="aiTab === 'elementor' ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-500'"
                        class="py-2 rounded-lg transition">۱) کد المنتور</button>
                <button type="button" @click="aiTab = 'assistant'"
                        :class="aiTab === 'assistant' ? 'bg-white text-fuchsia-700 shadow-sm' : 'text-gray-500'"
                        class="py-2 rounded-lg transition">۲) ساخت با توضیح فارسی</button>
                <button type="button" @click="aiTab = 'html'"
                        :class="aiTab === 'html' ? 'bg-white text-emerald-700 shadow-sm' : 'text-gray-500'"
                        class="py-2 rounded-lg transition">۳) کد HTML / Tailwind</button>
            </div>

            <form method="POST" action="{{ route('admin.canvas-assets.assets.store') }}" class="space-y-4" @submit="aiError = ''">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="md:col-span-1">
                        <label class="block text-xs font-semibold text-gray-700 mb-1">نوع دارایی</label>
                        <select name="kind" x-model="aiKind" class="w-full text-xs rounded-xl border-gray-200">
                            <option value="header">هدر (nav_header)</option>
                            <option value="footer">فوتر (nav_footer)</option>
                            <option value="section">سکشن آماده</option>
                        </select>
                        <span class="text-[11px] text-gray-400 mt-1 block">تبدیل خودکار المنتور و دستیار فارسی فعلاً برای «هدر» است.</span>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">عنوان دارایی</label>
                        <input type="text" name="title" x-model="aiTitle" required class="w-full text-xs rounded-xl border-gray-200" placeholder="مثلاً: هدر شیشه‌ای فروشگاه">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">شناسه (Slug) — اختیاری</label>
                        <input type="text" name="slug" x-model="aiSlug" dir="ltr" class="w-full text-xs font-mono rounded-xl border-gray-200" placeholder="header-glass-shop">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">دسترسی</label>
                        <select name="access_type" x-model="aiAccessType" class="w-full text-xs rounded-xl border-gray-200">
                            <option value="free">رایگان</option>
                            <option value="paid">فروشی</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">قیمت (تومان)</label>
                        <input type="number" name="price" x-model="aiPrice" min="0" :disabled="aiAccessType === 'free'"
                               class="w-full text-xs rounded-xl border-gray-200 disabled:bg-gray-50" placeholder="0">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">دسته‌بندی</label>
                        <input type="text" name="category_label" class="w-full text-xs rounded-xl border-gray-200" placeholder="ناوبری / فوتر / سکشن">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">وضعیت</label>
                        <input type="hidden" name="is_active" value="0">
                        <label class="flex items-center gap-2 text-xs text-gray-700 mt-2">
                            <input type="checkbox" name="is_active" value="1" x-model="aiIsActive" class="rounded border-gray-300">
                            <span>فعال و قابل تخصیص باشد</span>
                        </label>
                    </div>
                </div>

                <div x-show="aiTab === 'elementor'" class="space-y-2">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">کد/فایل JSON المنتور</label>
                        <textarea x-model="aiSource" rows="7" dir="ltr"
                                  class="w-full text-[11px] font-mono rounded-xl border-gray-200 bg-gray-50 focus:bg-white"
                                  placeholder='{ "title": "...", "elements": [ { "elType": "container", "elements": [ ... ] } ] }'></textarea>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <input type="file" accept=".json,application/json,text/plain" @change="aiLoadFile($event)"
                               class="text-[11px] text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-[11px] file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 border border-gray-200 rounded-xl p-1">
                        <button type="button" @click="aiSource = ''" class="text-[11px] text-gray-500 hover:text-gray-700">پاک کردن کد</button>
                        <span class="text-[11px] text-gray-400">شورت‌کدها، لینک‌های فروشگاه قالب و آیکون‌های فونت به‌صورت خودکار پاک‌سازی می‌شوند.</span>
                    </div>
                </div>

                <div x-show="aiTab === 'html'" class="space-y-2">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">کد کامل HTML / Tailwind دارایی</label>
                        <textarea x-model="aiHtml" rows="7" dir="ltr"
                                  class="w-full text-[11px] font-mono rounded-xl border-gray-200 bg-gray-50 focus:bg-white"
                                  placeholder='<header class="sticky top-0 bg-white/90 backdrop-blur-md"> ... </header>'></textarea>
                    </div>
                    <span class="text-[11px] text-gray-400 block">
                        ساختار (لوگو، منو، دکمه‌ها، جستجو)، رنگ‌ها، فاصله‌ها، گردی، سایه و ترانزیشن‌های Tailwind به فیلدهای اینسپکتور Canvas نگاشت می‌شوند؛ اسکریپت‌ها حذف و استایل‌های تگ style به‌صورت ایزوله حفظ می‌شوند.
                    </span>
                </div>

                <div x-show="aiTab === 'assistant'" class="space-y-2">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">توضیح فارسی قالب</label>
                    <textarea x-model="aiDescription" rows="5"
                              class="w-full text-xs rounded-xl border-gray-200 bg-gray-50 focus:bg-white"
                              placeholder="مثلاً: هدر شیشه‌ای چسبان با پس‌زمینهٔ نیمه‌شفاف، بلور ۱۶ پیکسل، گردی ۱۶، منوی فروشگاه، محصولات، وبلاگ و تماس با ما، جستجو، سبد خرید و دکمهٔ «شروع خرید» با گرادیان قرمز."></textarea>
                    <span class="text-[11px] text-gray-400 block">رنگ‌ها، افکت شیشه‌ای، گردی گوشه، چسبان بودن، منو، جستجو، سبد خرید و دکمهٔ اقدام از متن استخراج می‌شوند.</span>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" @click="aiConvert()" :disabled="aiBusy"
                            class="px-4 py-2 text-xs font-semibold bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                        <span x-text="aiBusy ? 'در حال تبدیل…' : 'تبدیل / تولید JSON استاندارد Canvas'"></span>
                    </button>
                    <button type="button" x-show="aiJson.trim() !== ''" style="display: none;"
                            @click="window.TBStudio && TBStudio.openNew(aiKind, aiJson)"
                            class="px-4 py-2 text-xs font-semibold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-xl">
                        نمایش در استودیوی پیش‌نمایش زنده
                    </button>
                    <span class="text-[11px] text-gray-400">ابتدا تبدیل کنید، خروجی را بازبینی و سپس ذخیره نمایید.</span>
                </div>

                <div x-show="aiError" style="display: none;" class="bg-rose-50 border border-rose-200 text-rose-800 px-3 py-2 rounded-xl text-xs" x-text="aiError"></div>

                <div x-show="aiMeta && aiMeta.features && aiFeatureLabels().length > 0" style="display: none;" class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-3 py-2 rounded-xl text-xs space-y-1">
                    <div class="font-bold">قابلیت‌های شناسایی‌شده در کد:</div>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="label in aiFeatureLabels()" :key="label">
                            <span class="px-2 py-0.5 rounded-full bg-white border border-emerald-200 text-emerald-700 text-[10px] font-semibold" x-text="label"></span>
                        </template>
                    </div>
                </div>

                <div x-show="aiWarnings.length > 0" style="display: none;" class="bg-amber-50 border border-amber-200 text-amber-900 px-3 py-2 rounded-xl text-xs space-y-1">
                    <div class="font-bold">گزارش تبدیل:</div>
                    <template x-for="warning in aiWarnings" :key="warning">
                        <div class="flex items-start gap-1"><span>•</span><span x-text="warning"></span></div>
                    </template>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">JSON استاندارد Canvas (قابل ویرایش و ذخیره)</label>
                    <textarea name="blocks" x-model="aiJson" rows="9" dir="ltr" required
                              class="w-full text-[11px] font-mono rounded-xl border-gray-200 bg-gray-50 focus:bg-white"
                              placeholder='[ { "id": "hdr_...", "type": "nav_header", "props": { ... } } ]'></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" @click="aiModalOpen = false" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                    <button type="submit" :disabled="aiBusy || aiJson.trim() === ''"
                            class="px-5 py-2 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-xl shadow-sm">ذخیره دارایی جدید</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL: BULK JSON IMPORT -->
    <!-- ===================================================================== -->
    <div x-show="importModalOpen" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.away="importModalOpen = false" class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-gray-100 space-y-4 text-right">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-900 text-base">ورود گروهی دارایی‌های Canvas (JSON)</h3>
                        <p class="text-xs text-gray-500 mt-0.5">بارگذاری یا وارد کردن دسته‌ای پک‌های دکمه، آیکن، هدر و موشن با نسخه‌بندی SemVer</p>
                    </div>
                </div>
                <button type="button" @click="importModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>

            <form method="POST" action="{{ route('admin.canvas-assets.import-json') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-600 space-y-1">
                    <div class="font-semibold text-slate-800">راهنمای ساختار فایل JSON:</div>
                    <div>می‌توانید کلیدهای <code class="bg-slate-200 px-1 py-0.5 rounded text-indigo-700">button_packs</code>، <code class="bg-slate-200 px-1 py-0.5 rounded text-indigo-700">icon_packs</code>، <code class="bg-slate-200 px-1 py-0.5 rounded text-indigo-700">header_presets</code> و <code class="bg-slate-200 px-1 py-0.5 rounded text-indigo-700">motion_graphics</code> را به صورت ترکیبی یا مجزا وارد نمایید. فیلدهای <code class="bg-slate-200 px-1 py-0.5 rounded">version</code> و <code class="bg-slate-200 px-1 py-0.5 rounded">changelog</code> خودکار در سیستم نسخه‌بندی ثبت می‌شوند.</div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">بارگذاری فایل JSON</label>
                    <input type="file" name="json_file" accept=".json,application/json,text/plain"
                           class="w-full text-xs text-slate-500 file:mr-2 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 border border-gray-200 rounded-xl p-1.5">
                </div>

                <div class="text-center text-xs text-gray-400 font-semibold">— یا چسباندن متن مستقیم JSON —</div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">متن محتوای JSON</label>
                    <textarea name="json_text" rows="6" dir="ltr" placeholder="{ &quot;button_packs&quot;: [...], &quot;icon_packs&quot;: [...] }"
                              class="w-full text-xs font-mono rounded-xl border-gray-200 bg-gray-50 focus:bg-white"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" @click="importModalOpen = false" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl">انصراف</button>
                    <button type="submit" class="px-5 py-2 text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl shadow-sm flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <span>شروع پردازش و ورود اطلاعات</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL: CONFIRMATION FOR DELETING AN ASSET (ITEM 2) -->
    <!-- ===================================================================== -->
    <div x-show="singleDeleteModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs" style="display: none;">
        <div @click.away="singleDeleteModalOpen = false" class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-100 space-y-4 text-right">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-900 text-base">تأیید حذف قطعی دارایی</h3>
                        <p class="text-xs text-gray-500 mt-0.5">این عملیات غیرقابل بازگشت است</p>
                    </div>
                </div>
                <button type="button" @click="singleDeleteModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>

            <div class="space-y-3">
                <div class="p-3 bg-gray-50 rounded-xl border border-gray-100 flex items-center justify-between">
                    <div>
                        <span class="text-xs text-gray-500 block">عنوان دارایی:</span>
                        <span class="text-sm font-bold text-gray-800" x-text="deleteModalTitle"></span>
                    </div>
                    <div>
                        <span class="text-xs px-2.5 py-1 rounded-lg bg-gray-200 text-gray-700 font-medium" x-text="deleteModalType"></span>
                    </div>
                </div>

                <template x-if="deleteModalActiveGrants > 0">
                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 space-y-1">
                        <div class="font-bold flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-amber-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                            <span>هشدار اختصاص به سایت‌ها:</span>
                        </div>
                        <p>این دارایی در حال حاضر به <strong class="text-amber-900 font-bold" x-text="deleteModalActiveGrants"></strong> سایت مشتری اختصاص داده شده است. با حذف آن، دسترسی این سایت‌ها فوراً لغو و کش آن‌ها باطل خواهد شد.</p>
                    </div>
                </template>

                <p class="text-xs text-gray-500 leading-5">
                    با تأیید، تمام رکوردهای مرتبط از جمله نگارش‌ها (Versions)، پریست‌ها و گرنت‌های فعال به صورت آبشاری حذف خواهند شد.
                </p>
            </div>

            <form method="POST" :action="deleteModalActionUrl" class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                @csrf
                @method('DELETE')
                <button type="button" @click="singleDeleteModalOpen = false" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl transition">انصراف</button>
                <button type="submit" class="px-4 py-2 text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white rounded-xl shadow-sm transition">تأیید و حذف قطعی</button>
            </form>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- MODAL: CONFIRMATION FOR BULK DELETE (ITEM 3 & 4) -->
    <!-- ===================================================================== -->
    <div x-show="bulkDeleteModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs" style="display: none;">
        <div @click.away="bulkDeleteModalOpen = false" class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-gray-100 space-y-4 text-right">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-900 text-base">تأیید حذف دسته‌جمعی</h3>
                        <p class="text-xs text-gray-500 mt-0.5">حذف گروهی اقلام انتخاب‌شده</p>
                    </div>
                </div>
                <button type="button" @click="bulkDeleteModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
            </div>

            <div class="space-y-3">
                <div class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800 space-y-1">
                    <p>شما در حال حذف دسته‌جمعی <strong class="font-bold text-rose-900" x-text="bulkDeleteCount"></strong> مورد از <span class="font-bold" x-text="bulkDeleteTypeLabel"></span> هستید.</p>
                    <p class="text-[11px] text-rose-700">با این کار، تمام داده‌های وابسته، پریست‌ها و گرنت‌های فعال سایت‌ها بلافاصله حذف شده و کش دسترسی سایت‌های متأثر پاک‌سازی خواهد شد.</p>
                </div>
            </div>

            <form method="POST" :action="bulkDeleteActionUrl" class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                @csrf
                <input type="hidden" name="asset_kind" :value="bulkDeleteKind">
                <template x-for="id in bulkDeleteIds" :key="id">
                    <div>
                        <input type="hidden" name="ids[]" :value="id">
                        <input type="hidden" name="grant_ids[]" :value="id">
                    </div>
                </template>
                <button type="button" @click="bulkDeleteModalOpen = false" class="px-4 py-2 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-xl transition">انصراف</button>
                <button type="submit" class="px-5 py-2 text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white rounded-xl shadow-sm transition">تأیید و حذف همه موارد انتخاب‌شده</button>
            </form>
        </div>
    </div>

</div>
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('canvasAssetsManager', () => ({    activeTab: '{{ $activeTab ?? 'buttons' }}',
    grantSearch: '',
    grantFilterKind: '',
    selectedGrants: [],

    // Per-tab selections for bulk delete
    selectedButtons: [],
    selectedIcons: [],
    selectedHeaders: [],
    selectedFooters: [],
    selectedSections: [],
    selectedMotions: [],
    selectedTemplates: [],
    allTemplateIds: @json($templates->pluck('key')->all()),
    templateTypeFilter: 'section',
    get filteredTemplateIds() {
        const types = @json($templates->pluck('type', 'key'));
        return this.allTemplateIds.filter((key) => this.templateTypeFilter === 'section'
            ? ['section', 'page'].includes(types[key])
            : types[key] === this.templateTypeFilter);
    },

    importModalOpen: false,
    grantModalOpen: false,
    grantAssets: [],
    grantSites: @json($grantSites),
    grantAssetCatalog: @json($grantAssetCatalog),
    siteGrantsByAsset: @json($siteGrantsByAsset),
    grantSiteSearch: '',
    grantSelectedSites: [],
    versionModalOpen: false,
    versionAssetKind: '',
    versionAssetKey: '',
    versionActionUrl: '',
    versionCurrent: '',

    // Elementor converter / Persian assistant quick build
    aiModalOpen: false,
    aiTab: 'elementor',
    aiKind: 'header',
    aiTitle: '',
    aiSlug: '',
    aiAccessType: 'free',
    aiPrice: '',
    aiIsActive: true,
    aiSource: '',
    aiDescription: '',
    aiHtml: '',
    aiJson: '',
    aiBusy: false,
    aiError: '',
    aiWarnings: [],
    aiMeta: null,

    // Unified Commercial Pricing Modal
    priceModalOpen: false,
    priceKind: '',
    priceKey: '',
    priceTitle: '',
    priceAccessType: 'free',
    priceAmount: 0,
    priceDiscount: '',
    priceTab: 'headers',

    // Single Delete Confirmation Modal
    singleDeleteModalOpen: false,
    deleteModalTitle: '',
    deleteModalType: '',
    deleteModalActiveGrants: 0,
    deleteModalActionUrl: '',

    // Bulk Delete Confirmation Modal
    bulkDeleteModalOpen: false,
    bulkDeleteKind: '',
    bulkDeleteTypeLabel: '',
    bulkDeleteActionUrl: '',
    bulkDeleteIds: [],
    bulkDeleteCount: 0,

    openGrantModal(kind, key, title, version) {
        this.setGrantAssets([{ kind, key, title, version: version || '' }]);
    },
    openGrantModalFrom(button) {
        this.openGrantModal(
            button.dataset.grantKind,
            button.dataset.grantKey,
            button.dataset.grantTitle,
            button.dataset.grantVersion,
        );
    },
    openBulkGrantModal(kind, selectedIds) {
        const selected = new Set(selectedIds.map(String));
        const assets = (this.grantAssetCatalog[kind] || [])
            .filter(asset => selected.has(String(asset.id)))
            .map(asset => ({ kind, key: asset.key, title: asset.title, version: asset.version || '' }));
        if (assets.length > 0) this.setGrantAssets(assets);
    },
    setGrantAssets(assets) {
        this.grantAssets = assets;
        this.grantSiteSearch = '';
        this.grantSelectedSites = [];
        this.grantModalOpen = true;
    },
    // Every site that matches the current search (all sites when the search
    // is empty). "Select all" never reaches beyond the filter the admin sees.
    get grantFilteredSites() {
        return this.grantSites.filter(site => this.grantSiteMatches(site));
    },
    // Checkbox `checked`: every visible site is selected.
    get grantAllFilteredSelected() {
        const visible = this.grantFilteredSites;
        return visible.length > 0 && visible.every(site => this.grantSelectedSites.includes(site.id));
    },
    // Checkbox `indeterminate`: some, but not all, visible sites are selected.
    get grantSomeFilteredSelected() {
        const visible = this.grantFilteredSites;
        const selected = visible.filter(site => this.grantSelectedSites.includes(site.id)).length;
        return selected > 0 && selected < visible.length;
    },
    toggleGrantSitesSelection() {
        const visible = this.grantFilteredSites.map(site => site.id);
        if (visible.length === 0) return;
        if (this.grantAllFilteredSelected) {
            const visibleSet = new Set(visible);
            this.grantSelectedSites = this.grantSelectedSites.filter(id => !visibleSet.has(id));
            return;
        }
        this.grantSelectedSites = Array.from(new Set([...this.grantSelectedSites, ...visible]));
    },
    // Kept for the older plain link; now identical to the checkbox action.
    selectAllGrantSites() {
        this.toggleGrantSitesSelection();
    },
    clearGrantSelection() {
        this.grantSelectedSites = [];
    },
    grantSiteMatches(site) {
        const term = this.grantSiteSearch.trim().toLowerCase();
        return term === '' || site.search.includes(term);
    },
    siteGrantCount(siteId) {
        return this.grantAssets.filter(asset =>
            (this.siteGrantsByAsset[asset.kind + ':' + asset.key] || []).includes(siteId)
        ).length;
    },
    openVersionModal(kind, key, actionUrl, current) {
        this.versionAssetKind = kind;
        this.versionAssetKey = key;
        this.versionActionUrl = actionUrl;
        this.versionCurrent = current || '1.0.0';
        this.versionModalOpen = true;
    },
    openPriceModalFrom(button) {
        this.priceKind = button.dataset.priceKind || '';
        this.priceKey = button.dataset.priceKey || '';
        this.priceTitle = button.dataset.priceTitle || '';
        this.priceAccessType = button.dataset.priceAccess || 'free';
        this.priceAmount = button.dataset.priceAmount ?? 0;
        this.priceDiscount = button.dataset.priceDiscount ?? '';
        this.priceTab = button.dataset.priceTab || this.activeTab || 'headers';
        this.priceModalOpen = true;
    },
    openSingleDeleteModal(actionUrl, title, type, activeGrantsCount = 0) {
        this.deleteModalActionUrl = actionUrl;
        this.deleteModalTitle = title;
        this.deleteModalType = type;
        this.deleteModalActiveGrants = activeGrantsCount;
        this.singleDeleteModalOpen = true;
    },
    openBulkDeleteModal(kind, typeLabel, ids, actionUrl) {
        if (!ids || ids.length === 0) return;
        this.bulkDeleteKind = kind;
        this.bulkDeleteTypeLabel = typeLabel;
        this.bulkDeleteIds = [...ids];
        this.bulkDeleteCount = ids.length;
        this.bulkDeleteActionUrl = actionUrl;
        this.bulkDeleteModalOpen = true;
    },
    openAiModal() {
        this.aiError = '';
        this.aiWarnings = [];
        this.aiModalOpen = true;
    },
    aiLoadFile(event) {
        const file = event.target.files && event.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = () => {
            this.aiSource = String(reader.result || '');
            this.aiTab = 'elementor';
        };
        reader.readAsText(file, 'utf-8');
    },
    aiFeatureLabels() {
        const features = (this.aiMeta && this.aiMeta.features) ? this.aiMeta.features : {};
        const labels = {
            sticky: 'چسبان هنگام اسکرول',
            search: 'جستجو',
            mobile_menu: 'منوی موبایل',
            topbar: 'نوار بالایی',
            dropdown: 'منوی کشویی',
            social: 'شبکه‌های اجتماعی',
            grid: 'چیدمان گرید',
            animation: 'انیمیشن/ترانزیشن',
            forms: 'فرم',
        };
        return Object.keys(labels).filter((key) => !!features[key]).map((key) => labels[key]);
    },
    aiErrorMessage(data) {
        if (data && data.errors) {
            const keys = Object.keys(data.errors);
            if (keys.length > 0 && Array.isArray(data.errors[keys[0]]) && data.errors[keys[0]].length > 0) {
                return String(data.errors[keys[0]][0]);
            }
        }
        if (data && data.message) {
            return String(data.message);
        }
        return 'تبدیل انجام نشد؛ ورودی را بررسی کنید.';
    },
    aiConvert() {
        this.aiError = '';
        this.aiWarnings = [];
        this.aiBusy = true;

        const body = new FormData();
        body.append('_token', '{{ csrf_token() }}');
        body.append('kind', this.aiKind);
        body.append('title', this.aiTitle || '');

        if (this.aiTab === 'assistant') {
            body.append('description', this.aiDescription || '');
        } else if (this.aiTab === 'html') {
            body.append('payload', this.aiHtml || '');
        } else {
            body.append('payload', this.aiSource || '');
        }

        fetch('{{ route('admin.canvas-assets.convert') }}', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body,
        })
            .then((response) => response.json().catch(() => ({})).then((data) => {
                if (!response.ok) {
                    throw new Error(this.aiErrorMessage(data));
                }
                return data;
            }))
            .then((data) => {
                this.aiJson = data.json || '';
                this.aiWarnings = Array.isArray(data.warnings) ? data.warnings : [];
                this.aiMeta = data.meta || {};
                if (!this.aiTitle && data.suggested_title) {
                    this.aiTitle = data.suggested_title;
                }
                if (!this.aiSlug && data.suggested_slug) {
                    this.aiSlug = data.suggested_slug;
                }
            })
            .catch((error) => {
                this.aiError = error && error.message ? error.message : 'تبدیل انجام نشد.';
            })
            .finally(() => {
                this.aiBusy = false;
            });
    },
    toggleSelectAll(listName, allIds) {
        if (this[listName].length === allIds.length) {
            this[listName] = [];
        } else {
            this[listName] = [...allIds];
        }
    }
}));
});
</script>

@include('admin.canvas-assets.partials.live-studio')

@endsection
