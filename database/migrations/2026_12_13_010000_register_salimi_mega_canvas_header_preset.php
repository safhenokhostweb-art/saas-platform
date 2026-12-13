<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $slug = 'header-salimi-mega';
        $now = now();

        $blocks = [
            [
                'id' => 'hdr_salimi_mega_01',
                'type' => 'nav_header',
                'props' => [
                    'header_skin' => 'default',
                    '_preset_slug' => $slug,
                    'brand_name' => 'صفحه نخست',
                    'logo_text' => 'صفحه نخست',
                    'logo_url' => '/',
                    'logo_badge_symbol' => '◆',
                    'home_url' => '/',
                    'menu_source' => 'custom_links',
                    'selected_menu_id' => 'primary',
                    'selected_page_ids' => [],
                    'topbar_enable' => true,
                    'topbar_badge' => 'ویژه',
                    'topbar_text' => 'پیشنهاد ویژه برای شروع همکاری',
                    'topbar_end_text' => 'مشاهده دمو',
                    'topbar_end_url' => '/demo',
                    'topbar_accent_color' => '#C8A253',
                    'topbar_gradient_start' => '#071026',
                    'topbar_gradient_end' => '#10213F',
                    'topbar_pattern' => 'geometric',
                    'topbar_pattern_opacity' => 14,
                    'nav_links' => [
                        [
                            'label' => 'صفحه اصلی',
                            'url' => '/',
                            'icon' => 'home',
                        ],
                        [
                            'label' => 'خدمات و امکانات',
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
                                            'label' => 'پایه — رایگان',
                                            'url' => '/pricing#starter',
                                            'description' => 'تا ۳ کاربر • ۱ ماژول',
                                            'icon' => 'check-circle',
                                        ],
                                        [
                                            'label' => 'حرفه‌ای — ۸۹۰ هزار تومان/ماه',
                                            'url' => '/pricing#pro',
                                            'description' => 'تا ۱۵ کاربر • همه ماژول‌ها',
                                            'icon' => 'star',
                                        ],
                                    ],
                                ],
                                [
                                    'title' => 'منابع',
                                    'subtitle' => 'یادگیری، پشتیبانی و توسعه',
                                    'items' => [
                                        [
                                            'label' => 'راهنمای شروع',
                                            'url' => '/guide',
                                            'description' => 'مسیر کوتاه راه‌اندازی پروژه',
                                            'icon' => 'book-open',
                                        ],
                                    ],
                                ],
                            ],
                            'mega_footer_text' => 'برای انتخاب بهتر، نسخه نمایشی را ببینید.',
                            'mega_footer_demo_label' => 'مشاهده دمو',
                            'mega_footer_demo_url' => '/demo',
                            'mega_footer_cta_label' => 'شروع رایگان',
                            'mega_footer_cta_url' => '/start',
                        ],
                        [
                            'label' => 'تماس با ما',
                            'url' => '/contact',
                            'icon' => 'phone',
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
            ],
        ];

        $payload = [
            'title' => 'هدر مگامنو اسلیمی',
            'description' => 'هدر پایهٔ nav_header همراه با نوار بالایی گرادیانی/اسلیمی، نشان تأکید و مگامنو چندستونه با زیرعنوان، توضیح آیتم و نوار اقدام پایین.',
            'category_label' => 'ناوبری ویژه',
            'preview_image' => null,
            'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
            'access_type' => 'paid',
            'price' => 0,
            'discount_price' => null,
            'current_version' => '1.3.0',
            'is_active' => true,
            'sort_order' => 15,
            'updated_at' => $now,
        ];

        $exists = DB::table('canvas_header_presets')->where('slug', $slug)->exists();
        if ($exists) {
            DB::table('canvas_header_presets')->where('slug', $slug)->update($payload);
        } else {
            DB::table('canvas_header_presets')->insert($payload + [
                'slug' => $slug,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('canvas_header_presets')) {
            DB::table('canvas_header_presets')->where('slug', 'header-salimi-mega')->delete();
        }
    }
};