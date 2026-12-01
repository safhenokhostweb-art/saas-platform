@extends('layouts.admin')

@section('header', 'مرکز احراز هویت')

@section('content')
<div class="space-y-6" dir="rtl" x-data="{ activeSection: 'tokens' }">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-gray-900">مرکز احراز هویت (Authentication Center)</h1>
            <p class="text-sm text-gray-500">مدیریت توکن‌های API، کلیدهای اتصال ایجنت‌ها و SSH، نشست‌های فعال، لاگ‌های امنیتی ورود و تنظیمات احراز هویت پلتفرم</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.infrastructure.auth-center.ssh-keys.generate') }}" class="btn btn-primary text-sm">
                <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                تولید کلید SSH
            </a>
            <a href="{{ route('admin.infrastructure.auth-center.security-audit') }}" class="btn btn-outline-secondary text-sm">حسابرسی امنیتی</a>
        </div>
    </div>

    {{-- One-time revealed tokens --}}
    @if(session('new_plain_token'))
    <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        <div class="font-bold mb-1">توکن API جدید صادر شد (فقط همین یک‌بار نمایش داده می‌شود):</div>
        <code class="block bg-white border border-amber-200 rounded-lg px-3 py-2 font-mono text-xs select-all" dir="ltr">{{ session('new_plain_token') }}</code>
    </div>
    @endif
    @if(session('rotated_agent_secret'))
    <div class="rounded-2xl border border-indigo-300 bg-indigo-50 p-4 text-sm text-indigo-900">
        <div class="font-bold mb-1">کلید جدید اتصال ایجنت «{{ session('rotated_agent_name') }}» (یک‌بار نمایش):</div>
        <code class="block bg-white border border-indigo-200 rounded-lg px-3 py-2 font-mono text-xs select-all" dir="ltr">{{ session('rotated_agent_secret') }}</code>
    </div>
    @endif

    {{-- Security KPI Cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 text-center">
            <div class="text-2xl font-extrabold {{ $securityScore >= 80 ? 'text-emerald-600' : ($securityScore >= 50 ? 'text-amber-500' : 'text-red-600') }}">{{ \App\Helpers\NumberHelper::formatFa($securityScore) }}٪</div>
            <div class="text-xs text-gray-500 mt-1">امتیاز امنیتی</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 text-center">
            <div class="text-2xl font-extrabold text-indigo-700">@numFa($platformTokens->count())</div>
            <div class="text-xs text-gray-500 mt-1">توکن API پلتفرم</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 text-center">
            <div class="text-2xl font-extrabold text-violet-700">@numFa($remoteAgents->count())</div>
            <div class="text-xs text-gray-500 mt-1">کلید ایجنت‌ها</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 text-center">
            <div class="text-2xl font-extrabold text-sky-700">@numFa($sshKeyCount)</div>
            <div class="text-xs text-gray-500 mt-1">کلید SSH فعال</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 text-center">
            <div class="text-2xl font-extrabold text-emerald-700">@numFa($activeSessions->count())</div>
            <div class="text-xs text-gray-500 mt-1">نشست‌های فعال</div>
        </div>
    </div>

    {{-- Sub-section Tabs --}}
    <div class="flex flex-wrap gap-2 bg-white border border-gray-200 rounded-xl p-2 shadow-sm">
        @foreach([
            'tokens'   => 'توکن‌های API',
            'agents'   => 'کلیدهای ایجنت و SSH',
            'sessions' => 'نشست‌های فعال',
            'logs'     => 'لاگ‌های امنیتی ورود',
            'settings' => 'تنظیمات احراز هویت',
        ] as $secKey => $secLabel)
        <button type="button"
                @click="activeSection = '{{ $secKey }}'"
                :class="activeSection === '{{ $secKey }}' ? 'bg-indigo-600 text-white font-semibold' : 'text-gray-600 hover:bg-gray-100'"
                class="px-3 py-1.5 rounded-lg text-xs transition-colors">{{ $secLabel }}</button>
        @endforeach
    </div>

    {{-- Section 1: Platform API Tokens --}}
    <div x-show="activeSection === 'tokens'" class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
            <h2 class="text-base font-bold text-gray-900 mb-3">صدور توکن API پلتفرم (Sanctum)</h2>
            <form method="POST" action="{{ route('admin.infrastructure.auth-center.platform-tokens.store') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div class="flex-1 min-w-[200px]">
                    <label class="form-label text-xs">عنوان توکن <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required placeholder="مثلاً: CI/CD Hub Token یا Monitoring Client" class="form-control text-sm">
                </div>
                <div class="w-40">
                    <label class="form-label text-xs">اعتبار (روز، اختیاری)</label>
                    <input type="number" name="expires_days" min="1" max="3650" placeholder="90" class="form-control text-sm">
                </div>
                <button type="submit" class="btn btn-primary text-sm">صدور توکن جدید</button>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-800">توکن‌های API صادرشده</h2>
                <a href="{{ route('admin.infrastructure.auth-center.api-tokens') }}" class="text-xs text-indigo-600 hover:underline">توکن‌های کنترل‌پنل هاست (@numFa($apiTokenCount)) ↗</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500">
                        <tr>
                            <th class="px-4 py-2.5 text-right font-semibold">عنوان</th>
                            <th class="px-4 py-2.5 text-right font-semibold">دارنده</th>
                            <th class="px-4 py-2.5 text-right font-semibold">آخرین استفاده</th>
                            <th class="px-4 py-2.5 text-right font-semibold">انقضا</th>
                            <th class="px-4 py-2.5 text-right font-semibold">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($platformTokens as $tok)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 font-medium text-gray-900">{{ $tok->name }}</td>
                            <td class="px-4 py-2.5 text-xs text-gray-600">{{ $tok->tokenable?->mobile ?? ('#' . $tok->tokenable_id) }}</td>
                            <td class="px-4 py-2.5 text-xs text-gray-500">{{ $tok->last_used_at ? \App\Helpers\Jalali::diffForHumansFa($tok->last_used_at) : 'استفاده نشده' }}</td>
                            <td class="px-4 py-2.5 text-xs text-gray-500">{{ $tok->expires_at ? \App\Helpers\Jalali::formatFa($tok->expires_at, 'Y/m/d') : 'نامحدود' }}</td>
                            <td class="px-4 py-2.5">
                                <form method="POST" action="{{ route('admin.infrastructure.auth-center.platform-tokens.revoke', $tok->id) }}" onsubmit="return confirm('این توکن ابطال شود؟')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-xs text-red-600 hover:underline font-medium">ابطال</button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-8 text-center text-sm text-gray-400">هنوز توکن API پلتفرمی صادر نشده است.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Section 2: Agent Keys & SSH Keys --}}
    <div x-show="activeSection === 'agents'" x-cloak class="space-y-4">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-800">کلیدهای اتصال ایجنت‌ها (HMAC Remote Agents)</h2>
                <a href="{{ route('admin.infrastructure.remote-agents.index') }}" class="text-xs text-indigo-600 hover:underline">مدیریت Remote Agents ↗</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500">
                        <tr>
                            <th class="px-4 py-2.5 text-right font-semibold">نام ایجنت</th>
                            <th class="px-4 py-2.5 text-right font-semibold">آدرس</th>
                            <th class="px-4 py-2.5 text-right font-semibold">محیط</th>
                            <th class="px-4 py-2.5 text-right font-semibold">وضعیت سلامت</th>
                            <th class="px-4 py-2.5 text-right font-semibold">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($remoteAgents as $agent)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 font-medium text-gray-900">{{ $agent->name }}</td>
                            <td class="px-4 py-2.5 text-xs font-mono text-gray-500" dir="ltr">{{ $agent->base_url }}</td>
                            <td class="px-4 py-2.5 text-xs">{{ $agent->environment }}</td>
                            <td class="px-4 py-2.5 text-xs">
                                <span class="px-2 py-0.5 rounded-full {{ $agent->isHealthy() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $agent->last_health_status ?? 'بررسی‌نشده' }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5">
                                <form method="POST" action="{{ route('admin.infrastructure.auth-center.agent-keys.rotate', $agent) }}" onsubmit="return confirm('کلید اتصال این ایجنت چرخش یابد؟')">
                                    @csrf
                                    <button type="submit" class="text-xs text-indigo-600 hover:underline font-medium">چرخش کلید (Rotate)</button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-8 text-center text-sm text-gray-400">هیچ ایجنتی ثبت نشده است.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-800">کلیدهای SSH سرورها</h2>
                <a href="{{ route('admin.infrastructure.auth-center.ssh-keys.index') }}" class="text-xs text-indigo-600 hover:underline">مدیریت کامل SSH Keys ↗</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500">
                        <tr>
                            <th class="px-4 py-2.5 text-right font-semibold">نام</th>
                            <th class="px-4 py-2.5 text-right font-semibold">نوع</th>
                            <th class="px-4 py-2.5 text-right font-semibold">وضعیت</th>
                            <th class="px-4 py-2.5 text-right font-semibold">Fingerprint</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($recentKeys as $key)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5"><a href="{{ route('admin.infrastructure.auth-center.ssh-keys.show', $key) }}" class="font-medium text-indigo-600 hover:underline">{{ $key->label }}</a></td>
                            <td class="px-4 py-2.5 text-xs text-gray-600">{{ $key->keyTypeLabel() }}</td>
                            <td class="px-4 py-2.5 text-xs">
                                <span class="px-2 py-0.5 rounded-full {{ $key->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">{{ $key->status }}</span>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs text-gray-400" dir="ltr">{{ $key->shortFingerprint() }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-8 text-center text-sm text-gray-400">کلید SSH ثبت نشده است.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Section 3: Active Sessions --}}
    <div x-show="activeSection === 'sessions'" x-cloak class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-sm font-bold text-gray-800">نشست‌های فعال پلتفرم</h2>
            <span class="text-xs text-gray-400">درایور نشست: {{ config('session.driver') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        <th class="px-4 py-2.5 text-right font-semibold">کاربر</th>
                        <th class="px-4 py-2.5 text-right font-semibold">IP</th>
                        <th class="px-4 py-2.5 text-right font-semibold">مرورگر / کلاینت</th>
                        <th class="px-4 py-2.5 text-right font-semibold">آخرین فعالیت</th>
                        <th class="px-4 py-2.5 text-right font-semibold">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($activeSessions as $sess)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-medium text-gray-900">
                            {{ $sess['user_label'] }}
                            @if($sess['is_current'])
                                <span class="px-2 py-0.5 rounded-full text-[11px] bg-indigo-100 text-indigo-700 mr-1">نشست فعلی</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 font-mono text-xs text-gray-600" dir="ltr">{{ $sess['ip_address'] }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $sess['user_agent'] }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ \App\Helpers\Jalali::diffForHumansFa($sess['last_activity']) }}</td>
                        <td class="px-4 py-2.5">
                            @if(!$sess['is_current'])
                            <form method="POST" action="{{ route('admin.infrastructure.auth-center.sessions.revoke', $sess['id']) }}" onsubmit="return confirm('این نشست قطع شود؟')">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-xs text-red-600 hover:underline font-medium">خاتمه نشست</button>
                            </form>
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-8 text-center text-sm text-gray-400">نشست فعالی در جدول نشست‌ها یافت نشد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Section 4: Security Login & Auth Logs --}}
    <div x-show="activeSection === 'logs'" x-cloak class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-sm font-bold text-gray-800">لاگ‌های امنیتی ورود و دسترسی</h2>
            <a href="{{ route('admin.activity-log.index') }}" class="text-xs text-indigo-600 hover:underline">لاگ کامل فعالیت‌ها ↗</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        <th class="px-4 py-2.5 text-right font-semibold">رویداد</th>
                        <th class="px-4 py-2.5 text-right font-semibold">کاربر</th>
                        <th class="px-4 py-2.5 text-right font-semibold">شرح</th>
                        <th class="px-4 py-2.5 text-right font-semibold">IP</th>
                        <th class="px-4 py-2.5 text-right font-semibold">زمان</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($securityLogs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 text-xs font-medium text-indigo-700">{{ \App\Models\ActivityLog::actionLabel($log->action) }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-700">{{ $log->user?->mobile ?? 'سیستم' }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-600">{{ $log->description }}</td>
                        <td class="px-4 py-2.5 font-mono text-xs text-gray-500" dir="ltr">{{ $log->ip_address ?? '—' }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-400">{{ \App\Helpers\Jalali::diffForHumansFa($log->created_at) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-8 text-center text-sm text-gray-400">لاگ امنیتی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Section 5: Platform Auth Settings --}}
    <div x-show="activeSection === 'settings'" x-cloak class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
        <h2 class="text-base font-bold text-gray-900 mb-4">تنظیمات احراز هویت و امنیت پلتفرم</h2>
        <form method="POST" action="{{ route('admin.infrastructure.auth-center.settings.update') }}" class="space-y-4 max-w-2xl">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label text-xs">مدت اعتبار نشست (دقیقه)</label>
                    <input type="number" name="auth_session_lifetime_minutes" min="5" max="43200" value="{{ $authSettings['auth_session_lifetime_minutes'] }}" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">حداکثر تلاش ناموفق ورود</label>
                    <input type="number" name="auth_max_login_attempts" min="1" max="50" value="{{ $authSettings['auth_max_login_attempts'] }}" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">مدت اعتبار توکن‌های API (روز)</label>
                    <input type="number" name="auth_api_token_ttl_days" min="1" max="3650" value="{{ $authSettings['auth_api_token_ttl_days'] }}" class="form-control text-sm">
                </div>
                <div>
                    <label class="form-label text-xs">بازه مجاز HMAC ایجنت (ثانیه)</label>
                    <input type="number" name="auth_agent_hmac_window_sec" min="30" max="3600" value="{{ $authSettings['auth_agent_hmac_window_sec'] }}" class="form-control text-sm">
                </div>
            </div>
            <div>
                <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                    <input type="checkbox" name="auth_require_captcha_on_login" value="1" {{ $authSettings['auth_require_captcha_on_login'] ? 'checked' : '' }} class="rounded border-gray-300 text-indigo-600">
                    <span>الزامی بودن کپچا هنگام ورود به پنل مدیریت</span>
                </label>
            </div>
            <button type="submit" class="btn btn-primary text-sm">ذخیره تنظیمات احراز هویت</button>
        </form>
    </div>

</div>
@endsection
