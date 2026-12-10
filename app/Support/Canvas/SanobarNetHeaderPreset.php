<?php

namespace App\Support\Canvas;

final class SanobarNetHeaderPreset
{
    public const SLUG = 'header-sanobar-net';
    public const VERSION = '1.2.0';

    public static function cssVars(): array
    {
        return [
            ['name' => '--navy-900',      'value' => '#10213f',                                              'is_color' => true],
            ['name' => '--navy-800',      'value' => '#1b3157',                                              'is_color' => true],
            ['name' => '--turquoise-700', 'value' => '#166a74',                                              'is_color' => true],
            ['name' => '--turquoise-600', 'value' => '#3f9aa2',                                              'is_color' => true],
            ['name' => '--turquoise-400', 'value' => '#65b3b2',                                              'is_color' => true],
            ['name' => '--orange-600',    'value' => '#e55f12',                                              'is_color' => true],
            ['name' => '--orange-500',    'value' => '#f2761a',                                              'is_color' => true],
            ['name' => '--orange-400',    'value' => '#f79b43',                                              'is_color' => true],
            ['name' => '--surface-soft',  'value' => 'color-mix(in srgb, var(--turquoise-400) 14%, #ffffff)', 'is_color' => true],
            ['name' => '--surface-card',  'value' => '#fffdf8',                                              'is_color' => true],
            ['name' => '--header-ring',   'value' => 'oklch(62% 0.07 205 / 0.18)',                           'is_color' => true],
            ['name' => '--mega-shadow',   'value' => 'rgba(12, 25, 49, 0.09)',                               'is_color' => true],
        ];
    }

    public static function navLinks(): array
    {
        return [
            [
                'label' => 'محصولات و راهکارها',
                'url' => '#',
                'icon' => 'squares-2x2',
                'has_mega' => true,
                'mega_title' => 'راهکار مناسب کسب‌وکار خود را پیدا کنید',
                'mega_subtitle' => 'همه ابزارهای فروش، مالی، عملیات و منابع انسانی در یک سامانه',
                'mega_columns' => [
                    [
                        'title' => 'محصولات',
                        'icon' => 'box',
                        'description' => 'ابزارهای یکپارچه برای مدیریت روزانه',
                        'items' => [
                            ['label' => 'مدیریت مشتریان', 'url' => '/products/crm', 'icon' => 'users', 'description' => 'پیگیری سرنخ، فرصت و قرارداد', 'badge' => 'محبوب'],
                            ['label' => 'حسابداری و مالی', 'url' => '/products/accounting', 'icon' => 'calculator', 'description' => 'دفاتر، اسناد و صورت‌های مالی', 'badge' => ''],
                            ['label' => 'فروش و فاکتور', 'url' => '/products/sales', 'icon' => 'receipt', 'description' => 'پیش‌فاکتور، فاکتور و وصول', 'badge' => ''],
                            ['label' => 'انبار و موجودی', 'url' => '/products/inventory', 'icon' => 'archive-box', 'description' => 'کاردکس، شمارش و انتقال', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'راهکارهای صنعتی',
                        'icon' => 'building-office',
                        'description' => 'بسته‌های آماده بر اساس نوع کسب‌وکار',
                        'items' => [
                            ['label' => 'تولیدی و صنعتی', 'url' => '/solutions/manufacturing', 'icon' => 'cog', 'description' => 'BOM، سفارش کار و بهای تمام‌شده', 'badge' => ''],
                            ['label' => 'خرده‌فروشی', 'url' => '/solutions/retail', 'icon' => 'shopping-bag', 'description' => 'صندوق فروش و باشگاه مشتریان', 'badge' => ''],
                            ['label' => 'پخش و توزیع', 'url' => '/solutions/distribution', 'icon' => 'truck', 'description' => 'ویزیتور، مسیر فروش و تسویه', 'badge' => 'جدید'],
                            ['label' => 'شرکت‌های خدماتی', 'url' => '/solutions/services', 'icon' => 'briefcase', 'description' => 'قرارداد، پروژه و صورت‌وضعیت', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'عملیات و منابع انسانی',
                        'icon' => 'identification',
                        'description' => 'از حضور و غیاب تا گزارش مدیریتی',
                        'items' => [
                            ['label' => 'حضور و غیاب', 'url' => '/products/attendance', 'icon' => 'clock', 'description' => 'شیفت، مرخصی و ماموریت', 'badge' => ''],
                            ['label' => 'حقوق و دستمزد', 'url' => '/products/payroll', 'icon' => 'banknotes', 'description' => 'فیش حقوقی و لیست بیمه', 'badge' => ''],
                            ['label' => 'مدیریت وظایف', 'url' => '/products/tasks', 'icon' => 'clipboard-check', 'description' => 'کارتابل، وظیفه و یادآور', 'badge' => ''],
                            ['label' => 'گزارش‌های مدیریتی', 'url' => '/products/reports', 'icon' => 'chart-bar', 'description' => 'داشبورد زنده و خروجی اکسل', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'منابع و پشتیبانی',
                        'icon' => 'lifebuoy',
                        'description' => 'آموزش، مستندات و تیم پشتیبانی',
                        'items' => [
                            ['label' => 'راهنمای شروع', 'url' => '/docs', 'icon' => 'book-open', 'description' => 'راه‌اندازی در کمتر از یک روز', 'badge' => ''],
                            ['label' => 'آموزش ویدیویی', 'url' => '/academy', 'icon' => 'play-circle', 'description' => 'دوره‌های کوتاه کاربردی', 'badge' => ''],
                            ['label' => 'مجله صنوبر', 'url' => '/blog', 'icon' => 'newspaper', 'description' => 'تجربه‌های مدیریت کسب‌وکار', 'badge' => ''],
                            ['label' => 'پشتیبانی', 'url' => '/support', 'icon' => 'chat-bubble-left-right', 'description' => 'پاسخ‌گویی در ساعات کاری', 'badge' => ''],
                        ],
                    ],
                ],
            ],
            ['label' => 'امکانات',    'url' => '/features',  'icon' => 'sparkles',   'has_mega' => false, 'mega_columns' => []],
            ['label' => 'مشتریان',    'url' => '/customers', 'icon' => 'user-group', 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'قیمت‌گذاری', 'url' => '/pricing',   'icon' => 'tag',        'has_mega' => false, 'mega_columns' => []],
            ['label' => 'مجله',       'url' => '/blog',      'icon' => 'book-open',  'has_mega' => false, 'mega_columns' => []],
            ['label' => 'تماس با ما', 'url' => '/contact',   'icon' => 'phone',      'has_mega' => false, 'mega_columns' => []],
        ];
    }

    public static function props(): array
    {
        return [
            'header_skin' => 'default',
            '_preset_slug' => self::SLUG,
            'asset_version' => self::VERSION,

            // نوار بالایی (قرارداد واقعی رزولور: topbar_*)
            'topbar_enable' => true,
            'topbar_text' => 'پیشنهاد ویژه: دو ماه استفاده رایگان با خرید اشتراک سالانه',
            'topbar_end_text' => 'مشاهده شرایط ←',
            'topbar_bg' => 'var(--navy-900)',
            'topbar_color' => '#ffffff',
            'topbar_links' => [
                ['label' => 'مشاهده شرایط', 'url' => '/pricing', 'icon' => ''],
            ],

            // برند و لوگو
            'brand_name' => 'صنوبر نت',
            'logo_text' => 'صنوبر نت',
            'logo_tagline' => 'نرم‌افزار مدیریت کسب‌وکار',
            'logo_tagline_color' => 'var(--turquoise-700)',
            'logo_url' => '/',
            'logo_badge_symbol' => '◆',

            // منبع منو و مگامنو
            'menu_source' => 'custom_links',
            'menu_align' => 'center',
            'selected_menu_id' => 'primary',
            'selected_page_ids' => [],
            'nav_links' => self::navLinks(),

            // اکشن‌ها (قرارداد واقعی: show_search / show_cart / cta* / cta2*)
            'show_search' => true,
            'search_mode' => 'icon',
            'search_placeholder' => 'جستجو در محصولات…',
            'show_cart' => false,
            'cta2_text' => 'ورود',
            'cta2_url' => '/login',
            'cta2_style' => 'outline',
            'cta2_icon' => 'arrow-left-on-rectangle',
            'cta_text' => 'شروع رایگان',
            'cta_url' => '/signup',
            'cta_style' => 'primary',
            'cta_color_start' => '#166a74',
            'cta_color_end' => '#238390',

            // رنگ‌های منو (قرارداد واقعی: menu_color*)
            'bg_color' => '#ffffff',
            'text_color' => '#263751',
            'menu_color' => '#263751',
            'menu_color_hover' => 'var(--turquoise-700)',
            'menu_color_active' => 'var(--turquoise-700)',
            'menu_bg_hover' => 'var(--surface-soft)',
            'menu_item_radius' => 11,

            // استیکی و موبایل
            'sticky' => true,
            'backdrop_blur' => 16,
            'burger_breakpoint' => 'mobile',
            'drawer_style' => 'popover',
            'drawer_side' => 'end',

            // رنگ‌های اختصاصی دارایی برای گروه رنگ‌ها در تب استایل
            'custom_css_vars' => self::cssVars(),
        ];
    }

    public static function blocks(): array
    {
        return [
            [
                'id' => 'sanobar-net-header-block',
                'type' => 'nav_header',
                'settings' => self::props(),
            ],
        ];
    }
}