<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Auth\StealthAdminLoginService;
use Illuminate\Console\Command;

class AdminLoginUrlCommand extends Command
{
    protected $signature = 'admin:login-url
        {--slug= : تغییر اضطراری مسیر (slug) ورود اختصاصی ادمین}
        {--enable : فعال‌سازی ورود اختصاصی ادمین}
        {--disable : غیرفعال‌سازی ورود اختصاصی ادمین}';

    protected $description = 'مشاهده یا تغییر اضطراری نشانی ورود اختصاصی ادمین (Stealth Admin Login)';

    public function handle(): int
    {
        $slugOption = $this->option('slug');
        if ($slugOption !== null) {
            $slugOption = trim((string) $slugOption);
            $error = StealthAdminLoginService::validateSlug($slugOption);
            if ($error !== null) {
                $this->error($error);
                return self::FAILURE;
            }

            Setting::updateOrCreate(
                ['key' => StealthAdminLoginService::SETTING_SLUG],
                ['value' => $slugOption]
            );
            $this->info("مسیر ورود اختصاصی ادمین به «{$slugOption}» تغییر یافت.");
        }

        if ($this->option('enable') && $this->option('disable')) {
            $this->error('نمی‌توانید هم‌زمان --enable و --disable را ارسال کنید.');
            return self::FAILURE;
        }

        if ($this->option('enable')) {
            Setting::updateOrCreate(
                ['key' => StealthAdminLoginService::SETTING_ENABLED],
                ['value' => '1']
            );
            $this->info('حالت ورود اختصاصی ادمین فعال شد.');
        } elseif ($this->option('disable')) {
            Setting::updateOrCreate(
                ['key' => StealthAdminLoginService::SETTING_ENABLED],
                ['value' => '0']
            );
            $this->info('حالت ورود اختصاصی ادمین غیرفعال شد.');
        }

        $enabled = StealthAdminLoginService::isEnabled();
        $slug = StealthAdminLoginService::slug();
        $url = StealthAdminLoginService::loginUrl($slug);

        $this->line('وضعیت ورود اختصاصی: ' . ($enabled ? 'فعال' : 'غیرفعال'));
        $this->line('Slug فعلی: ' . $slug);
        $this->line('نشانی ورود ادمین: ' . $url);

        return self::SUCCESS;
    }
}
