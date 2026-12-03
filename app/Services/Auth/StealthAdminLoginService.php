<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Setting;
use Illuminate\Http\Request;

final class StealthAdminLoginService
{
    public const SETTING_ENABLED = 'admin_stealth_login_enabled';
    public const SETTING_SLUG = 'admin_login_slug';
    public const DEFAULT_SLUG = 'safhe-admin-portal';
    public const SLUG_REGEX = '/^[a-z0-9\-]{4,64}$/';

    public const RESERVED_SLUGS = [
        'admin',
        'login',
        'register',
        'logout',
        'api',
        'health',
        'up',
        'webhooks',
        'assets',
        'storage',
        'sanctum',
        'page',
        'dashboard',
        'profile',
        'complete-profile',
        'install',
    ];

    public static function isEnabled(): bool
    {
        $override = config('auth.stealth_login_override');
        if (is_bool($override)) {
            return $override;
        }

        try {
            return (string) Setting::get(self::SETTING_ENABLED, '1') === '1';
        } catch (\Throwable) {
            return true;
        }
    }

    public static function slug(): string
    {
        try {
            $stored = trim((string) Setting::get(self::SETTING_SLUG, self::DEFAULT_SLUG));
        } catch (\Throwable) {
            $stored = self::DEFAULT_SLUG;
        }

        if ($stored !== '' && self::validateSlug($stored) === null) {
            return $stored;
        }

        return self::DEFAULT_SLUG;
    }

    public static function matchesSlug(string $candidate): bool
    {
        if (!self::isEnabled()) {
            return false;
        }

        return hash_equals(self::slug(), trim($candidate));
    }

    public static function loginUrl(?string $slug = null): string
    {
        $resolved = $slug !== null && trim($slug) !== '' ? trim($slug) : self::slug();

        return url('/' . ltrim($resolved, '/'));
    }

    public static function validateSlug(string $slug): ?string
    {
        $slug = trim($slug);
        if (!preg_match(self::SLUG_REGEX, $slug)) {
            return 'مسیر ورود اختصاصی باید بین ۴ تا ۶۴ کاراکتر و فقط شامل حروف کوچک انگلیسی (a-z)، اعداد (0-9) و خط تیره (-) باشد.';
        }

        if (in_array($slug, self::RESERVED_SLUGS, true)) {
            return "نام «{$slug}» رزرو شده است و نمی‌تواند به عنوان مسیر ورود اختصاصی انتخاب شود.";
        }

        return null;
    }

    public static function isSystemPath(Request $request): bool
    {
        return $request->is(
            'api/*',
            'health/*',
            'up',
            'webhooks/*',
            'sanctum/*',
            'storage/*',
            'assets/*'
        );
    }
}
