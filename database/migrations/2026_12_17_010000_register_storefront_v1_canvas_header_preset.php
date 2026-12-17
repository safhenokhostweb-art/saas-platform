<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $slug = 'header-storefront-v1';
        $props = array_replace(SharedHeaderSchema::defaultProps('default'), [
            'header_skin' => 'storefront_v1',
            '_preset_slug' => $slug,
            'brand_name' => 'صفحه نخست',
            'logo_text' => 'صفحه نخست',
            'logo_tagline' => 'فروشگاه اینترنتی',
            'logo_text_accent' => 'نخست',
            'logo_icon' => 'shopping-bag',
            'logo_url' => '/',
            'home_url' => '/',
            'menu_source' => 'custom_links',
            'topbar_enable' => true,
            'topbar_bg' => '#12365F',
            'topbar_color' => '#FFFFFF',
            'topbar_gradient_start' => '#0C2C4D',
            'topbar_gradient_end' => '#12365F',
            'topbar_text' => 'ارسال رایگان سفارش‌های بالای ۲ میلیون تومان • ضمانت اصالت کالا • پشتیبانی ۲۴ ساعته',
            'topbar_highlight' => 'بالای ۲ میلیون تومان',
            'topbar_pattern' => 'geometric',
            'topbar_pattern_opacity' => 10,
            'topbar_height' => 42,
            'show_search' => true,
            'search_mode' => 'input',
            'search_placeholder' => 'جستجوی محصول (Ctrl K)',
            'show_wishlist' => true,
            'wishlist_url' => '/wishlist',
            'show_cart' => true,
            'show_account' => true,
            'show_login_btn' => true,
            'cta2_text' => 'ورود / ثبت‌نام',
            'cta2_url' => '/login',
            'cta2_style' => 'outline',
            'cta_text' => 'پیشنهاد شگفت‌انگیز امروز',
            'cta_url' => '/offers',
            'cta_color_start' => '#0867DB',
            'cta_color_end' => '#0754B6',
            'menu_color' => '#374A62',
            'menu_color_hover' => '#0867DB',
            'nav_links' => [
                [
                    'label' => 'دسته‌بندی کالاها',
                    'url' => '/categories',
                    'icon' => 'grid',
                    'mega_columns' => [
                        [
                            'title' => 'خانه و آشپزخانه',
                            'subtitle' => 'برای خانه‌ای بهتر',
                            'items' => [
                                ['label' => 'لوازم آشپزخانه', 'url' => '/cat/kitchen', 'icon' => 'home'],
                                ['label' => 'لوازم خانگی', 'url' => '/cat/home-appliances', 'icon' => 'home'],
                                ['label' => 'دکوراسیون داخلی', 'url' => '/cat/decor', 'icon' => 'sparkles'],
                                ['label' => 'لوازم نظافتی', 'url' => '/cat/cleaning', 'icon' => 'sparkles'],
                            ],
                        ],
                        [
                            'title' => 'زیبایی و سلامت',
                            'subtitle' => 'مراقبت روزانه',
                            'items' => [
                                ['label' => 'آرایشی و بهداشتی', 'url' => '/cat/beauty', 'icon' => 'sparkles'],
                                ['label' => 'محصولات مراقبتی', 'url' => '/cat/skincare', 'icon' => 'sparkles'],
                                ['label' => 'عطر و ادکلن', 'url' => '/cat/perfume', 'icon' => 'sparkles'],
                                ['label' => 'ورزش و سلامت', 'url' => '/cat/health', 'icon' => 'plus'],
                            ],
                        ],
                        [
                            'title' => 'مد و پوشاک',
                            'subtitle' => 'استایل شما',
                            'items' => [
                                ['label' => 'پوشاک زنانه', 'url' => '/cat/women', 'icon' => 'shopping-bag'],
                                ['label' => 'پوشاک مردانه', 'url' => '/cat/men', 'icon' => 'shopping-bag'],
                                ['label' => 'کفش و کیف', 'url' => '/cat/shoes', 'icon' => 'shopping-bag'],
                                ['label' => 'اکسسوری', 'url' => '/cat/accessories', 'icon' => 'sparkles'],
                            ],
                        ],
                        [
                            'title' => 'موبایل و دیجیتال',
                            'subtitle' => 'تکنولوژی روز',
                            'items' => [
                                ['label' => 'موبایل و تبلت', 'url' => '/cat/mobile', 'icon' => 'smartphone'],
                                ['label' => 'لپ‌تاپ و کامپیوتر', 'url' => '/cat/laptop', 'icon' => 'monitor'],
                                ['label' => 'لوازم جانبی', 'url' => '/cat/digital-accessories', 'icon' => 'shopping-bag'],
                                ['label' => 'هدفون و اسپیکر', 'url' => '/cat/audio', 'icon' => 'headphones'],
                            ],
                        ],
                    ],
                    'mega_banner_text' => 'جدیدترین محصولات',
                    'mega_banner_cta' => 'مشاهده محصولات',
                    'mega_banner_url' => '/featured',
                    'mega_promo_cards' => [
                        ['eyebrow' => 'پیشنهاد ویژه', 'title' => 'تخفیف تا ۷۰٪', 'url' => '/discounts', 'icon' => 'tag'],
                        ['eyebrow' => 'ارسال سریع', 'title' => 'خرید مطمئن ایرانی', 'url' => '/about', 'icon' => 'truck'],
                    ],
                    'mega_footer_items' => [
                        ['label' => 'ارسال سریع به سراسر ایران', 'icon' => '✦'],
                        ['label' => 'ضمانت اصالت کالا', 'icon' => '✦'],
                    ],
                    'mega_footer_demo_label' => 'مشاهده همه دسته‌بندی‌ها',
                    'mega_footer_demo_url' => '/categories',
                    'mega_footer_cta_label' => 'شروع خرید',
                    'mega_footer_cta_url' => '/shop',
                ],
                ['label' => 'صفحه اصلی', 'url' => '/'],
                ['label' => 'تخفیف‌ها ٪', 'url' => '/discounts'],
                ['label' => 'محصولات ویژه ★', 'url' => '/featured'],
                ['label' => 'وبلاگ', 'url' => '/blog'],
                ['label' => 'درباره ما', 'url' => '/about'],
                ['label' => 'تماس با ما', 'url' => '/contact'],
            ],
            'sticky' => true,
            'custom_render_mode' => 'canonical',
            'custom_html' => '',
        ]);

        $block = [
            'id' => 'hdr_storefront_v1_01',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $now = now();
        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => $slug],
            [
                'title' => 'هدر فروشگاهی شماره 1',
                'description' => 'هدر فروشگاهی کامل با نوار اطلاع‌رسانی، جستجوی محصول، سبد خرید، علاقه‌مندی‌ها و مگامنو ۴ ستونه دسته‌بندی کالاها',
                'is_active' => true,
                'blocks' => json_encode([$block], JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('canvas_header_presets')) {
            DB::table('canvas_header_presets')->where('slug', 'header-storefront-v1')->delete();
        }
    }
};
