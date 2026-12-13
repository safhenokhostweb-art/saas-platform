<?php

declare(strict_types=1);

return [
    'id' => 'hdr_salimi_mega_01',
    'type' => 'nav_header',
    'props' => [
        'header_skin' => 'default',
        '_preset_slug' => 'header-salimi-mega',
        'brand_name' => 'نگارین',
        'logo_text' => 'نگارین',
        'logo_tagline' => 'سامانه مدیریت کسب‌وکار',
        'logo_url' => '/',
        'home_url' => '/',
        'menu_source' => 'custom_links',
        'selected_menu_id' => 'primary',
        'selected_page_ids' => [],
        'topbar_enable' => true,
        'topbar_badge' => 'ویژه',
        'topbar_text' => 'تا پایان آذر: ۲ ماه رایگان روی تمام پلن‌های سالانه + استقرار رایگان برای تیم‌های بالای ۲۰ نفر',
        'topbar_highlight' => '۲ ماه رایگان',
        'topbar_end_text' => 'مشاهده دمو',
        'topbar_end_url' => '/demo',
        'topbar_accent_color' => '#C9A227',
        'topbar_gradient_start' => '#15286B',
        'topbar_gradient_end' => '#0E7F78',
        'topbar_pattern' => 'geometric',
        'topbar_pattern_opacity' => 14,
        'nav_links' => [
            [
                'label' => 'محصولات و راهکارها',
                'url' => '/services',
                'icon' => 'layers',
                'mega_columns' => [
                    [
                        'title' => 'محصولات',
                        'subtitle' => 'ابزارهای اصلی سامانه',
                        'items' => [
                            [
                                'label' => 'مدیریت مشتریان (CRM)',
                                'url' => '/products/crm',
                                'description' => 'پیگیری سرنخ، فروش و پشتیبانی در یک‌جا',
                                'icon' => 'users',
                            ],
                            [
                                'label' => 'فاکتور و حسابداری',
                                'url' => '/products/invoice',
                                'description' => 'صدور فاکتور رسمی، سامانه مودیان و گزارش مالی',
                                'icon' => 'file-text',
                                'badge' => 'جدید',
                            ],
                        ],
                    ],
                    [
                        'title' => 'راهکارها',
                        'subtitle' => 'بر اساس نوع کسب‌وکار شما',
                        'items' => [
                            [
                                'label' => 'فروشگاه‌ها و خرده‌فروشی',
                                'url' => '/solutions/retail',
                                'description' => 'صندوق، باشگاه مشتریان، اتصال به سایت',
                                'icon' => 'shopping-bag',
                            ],
                            [
                                'label' => 'شرکت‌های خدماتی',
                                'url' => '/solutions/services',
                                'description' => 'قرارداد، تیکت پشتیبانی، قراردادهای دوره‌ای',
                                'icon' => 'briefcase',
                            ],
                        ],
                    ],
                    [
                        'title' => 'قیمت‌گذاری',
                        'subtitle' => 'شفاف، ماهانه یا سالانه، بدون هزینه پنهان',
                        'items' => [
                            [
                                'item_type' => 'plan',
                                'label' => 'پایه',
                                'url' => '/pricing#starter',
                                'plan_meta' => 'تا ۳ کاربر • ۱ ماژول',
                                'plan_price' => 'رایگان',
                                'plan_hot' => false,
                            ],
                            [
                                'item_type' => 'plan',
                                'label' => 'حرفه‌ای',
                                'url' => '/pricing#pro',
                                'plan_meta' => 'تا ۱۵ کاربر • همه ماژول‌ها',
                                'plan_price' => '۸۹۰ هزار تومان/ماه',
                                'plan_hot' => true,
                                'badge' => 'محبوب',
                            ],
                            [
                                'item_type' => 'plan',
                                'label' => 'سازمانی',
                                'url' => '/pricing#business',
                                'plan_meta' => 'کاربر نامحدود • SLA اختصاصی',
                                'plan_price' => 'تماس بگیرید',
                                'plan_hot' => false,
                            ],
                        ],
                    ],
                    [
                        'title' => 'منابع',
                        'subtitle' => 'یادگیری، پشتیبانی و توسعه',
                        'items' => [
                            [
                                'label' => 'مرکز راهنما',
                                'url' => '/docs',
                                'description' => 'آموزش قدم‌به‌قدم و ویدیوهای کوتاه',
                                'icon' => 'book-open',
                            ],
                            [
                                'label' => 'API و توسعه‌دهندگان',
                                'url' => '/developers',
                                'description' => 'مستندات REST، وب‌هوک و SDK',
                                'icon' => 'code',
                            ],
                        ],
                    ],
                ],
                'mega_footer_items' => [
                    'پشتیبانی ۲۴/۷ به زبان فارسی',
                    'میزبانی داده در ایران',
                ],
                'mega_footer_text' => 'پشتیبانی ۲۴/۷ به زبان فارسی • میزبانی داده در ایران',
                'mega_footer_demo_label' => 'درخواست دموی اختصاصی',
                'mega_footer_demo_url' => '/demo',
                'mega_footer_cta_label' => '۱۴ روز رایگان شروع کنید',
                'mega_footer_cta_url' => '/signup',
            ],
            [
                'label' => 'مشتریان',
                'url' => '/customers',
            ],
            [
                'label' => 'قیمت‌گذاری',
                'url' => '/pricing',
            ],
            [
                'label' => 'تماس با ما',
                'url' => '/contact',
            ],
        ],
        'sticky' => true,
        'asset_version' => '1.3.0',
        'cta_text' => 'شروع رایگان',
        'cta_url' => '/signup',
        'cta2_text' => 'ورود',
        'cta2_url' => '/login',
        'cta2_style' => 'outline',
    ],
];
