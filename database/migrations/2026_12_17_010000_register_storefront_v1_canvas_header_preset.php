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
            'header_skin' => 'default',
            '_preset_slug' => $slug,
            'brand_name' => 'صفحه نخست',
            'logo_text' => 'صفحه نخست',
            'logo_tagline' => 'فروشگاه اینترنتی',
            'logo_url' => '/',
            'home_url' => '/',
            'menu_source' => 'custom_links',
            'topbar_enable' => true,
            'topbar_text' => 'ارسال رایگان سفارش‌های بالای ۲ میلیون تومان • ضمانت اصالت کالا • پشتیبانی ۲۴ ساعته',
            'topbar_highlight' => 'بالای ۲ میلیون تومان',
            'show_search' => true,
            'search_mode' => 'input',
            'search_placeholder' => 'جستجوی محصول (Ctrl K)',
            'show_wishlist' => true,
            'show_cart' => true,
            'show_login_btn' => true,
            'cta2_text' => 'ورود / ثبت‌نام',
            'cta2_url' => '/login',
            'cta2_style' => 'outline',
            'cta_text' => 'پیشنهاد شگفت‌انگیز امروز',
            'cta_url' => '/offers',
            'nav_links' => [
                [
                    'label' => 'دسته‌بندی کالاها',
                    'url' => '/categories',
                    'icon' => 'grid',
                    'mega_columns' => [
                        [
                            'title' => 'خانه و آشپزخانه',
                            'items' => [
                                ['label' => 'لوازم برقی خانگی', 'url' => '/cat/home-appliances'],
                                ['label' => 'سرو و پذیرایی', 'url' => '/cat/tableware'],
                                ['label' => 'دکوراسیون داخلی', 'url' => '/cat/decor'],
                                ['label' => 'نور و روشنایی', 'url' => '/cat/lighting'],
                            ],
                        ],
                        [
                            'title' => 'زیبایی و سلامت',
                            'items' => [
                                ['label' => 'مراقبت از پوست', 'url' => '/cat/skincare'],
                                ['label' => 'عطر و ادکلن', 'url' => '/cat/perfume'],
                                ['label' => 'لوازم آرایشی', 'url' => '/cat/makeup'],
                                ['label' => 'ابزار سلامت', 'url' => '/cat/health'],
                            ],
                        ],
                        [
                            'title' => 'مد و پوشاک',
                            'items' => [
                                ['label' => 'پوشاک مردانه', 'url' => '/cat/men'],
                                ['label' => 'پوشاک زنانه', 'url' => '/cat/women'],
                                ['label' => 'کیف و کفش', 'url' => '/cat/shoes'],
                                ['label' => 'ساعت و اکسسوری', 'url' => '/cat/accessories'],
                            ],
                        ],
                        [
                            'title' => 'موبایل و دیجیتال',
                            'items' => [
                                ['label' => 'گوشی موبایل', 'url' => '/cat/mobile'],
                                ['label' => 'لپ‌تاپ و تبلت', 'url' => '/cat/laptop'],
                                ['label' => 'هدفون و هندزفری', 'url' => '/cat/audio'],
                                ['label' => 'لوازم جانبی دیجیتال', 'url' => '/cat/digital-accessories'],
                            ],
                        ],
                    ],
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
