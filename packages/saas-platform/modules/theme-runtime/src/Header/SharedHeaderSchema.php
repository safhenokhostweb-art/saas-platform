<?php

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Support\SocialNetworks;

/**
 * Unified Header Contract for Canvas inspectors.
 *
 * Provides a canonical, host-neutral schema covering 100% of header capabilities
 * across all visual skins (nav_header, header_glass_nimbus, header_modern_v1).
 */
final class SharedHeaderSchema
{
    /**
     * Complete categorized schema for the Canvas Inspector.
     * When $entitlements is supplied, gated fields and locked `header_skin`
     * options are filtered dynamically against the site's active grants.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(?SiteAssetEntitlements $entitlements = null): array
    {
        $schema = [
            // ─── Brand & Logo ────────────────────────────────────────────────────────
            'logo_image'         => ['type' => 'image', 'label' => 'تصویر لوگو', 'default' => '', 'group' => 'لوگو و برند'],
            'mobile_logo'        => ['type' => 'image', 'label' => 'لوگوی اختصاصی موبایل', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_alt'           => ['type' => 'string', 'label' => 'متن جایگزین لوگو', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_height'        => ['type' => 'range', 'unit' => 'px', 'label' => 'ارتفاع لوگو در دسکتاپ', 'default' => 40, 'min' => 20, 'max' => 120, 'step' => 1, 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_height_tablet' => ['type' => 'range', 'unit' => 'px', 'label' => 'ارتفاع لوگو در تبلت', 'default' => 36, 'min' => 16, 'max' => 110, 'step' => 1, 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_height_mobile' => ['type' => 'range', 'unit' => 'px', 'label' => 'ارتفاع لوگو در موبایل', 'default' => 32, 'min' => 16, 'max' => 96, 'step' => 1, 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_text'          => ['type' => 'string', 'label' => 'متن / نام برند', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_svg'           => ['type' => 'textarea', 'label' => 'کد SVG لوگو (اختیاری)', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_badge_bg'      => ['type' => 'color', 'label' => 'رنگ پس‌زمینه بج لوگو', 'default' => '', 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_badge_color'   => ['type' => 'color', 'label' => 'رنگ آیکون/متن بج لوگو', 'default' => '', 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_badge_radius'  => ['type' => 'range', 'unit' => 'px', 'label' => 'گردی گوشه بج لوگو', 'default' => 8, 'min' => 0, 'max' => 48, 'step' => 1, 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_badge_size'    => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازه بج لوگو', 'default' => 32, 'min' => 16, 'max' => 80, 'step' => 1, 'panel' => 'style', 'group' => 'لوگو و برند'],
            'brand_name'         => ['type' => 'string', 'label' => 'نام برند (جایگزین متن لوگو)', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_url'           => ['type' => 'link', 'label' => 'لینک لوگو', 'default' => '/', 'group' => 'لوگو و برند'],
            'logo_url_image'     => ['type' => 'image', 'label' => 'تصویر لوگو دسکتاپ (جایگزین)', 'default' => '', 'group' => 'لوگو و برند', 'hidden' => true],
            'logo_mobile_image'  => ['type' => 'image', 'label' => 'تصویر لوگو موبایل (جایگزین)', 'default' => '', 'group' => 'لوگو و برند', 'hidden' => true],
            'logo_badge_symbol'  => ['type' => 'string', 'label' => 'نشان متنی / نماد برند (مانند ◆)', 'default' => '◆', 'group' => 'لوگو و برند'],
            'logo_icon'          => ['type' => 'icon', 'label' => 'آیکون کنار نام برند (اختیاری)', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_text_accent'   => ['type' => 'string', 'label' => 'بخش رنگی نام برند', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_tagline'       => ['type' => 'string', 'label' => 'شعار زیر نام برند', 'default' => '', 'group' => 'لوگو و برند'],
            'logo_tagline_color' => ['type' => 'color', 'label' => 'رنگ شعار زیر نام برند', 'default' => '', 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_animation'     => ['type' => 'select', 'label' => 'انیمیشن لوگو / آیکون برند', 'options' => ['none' => 'بدون انیمیشن', 'rotate_pop' => 'چرخش و جهش (Rotate & Pop 360°)', 'pulse' => 'پالس (Pulse)', 'float' => 'شناور (Float)', 'bounce' => 'پرش (Bounce)', 'spin' => 'چرخش مداوم (Spin)'], 'default' => 'none', 'panel' => 'style', 'group' => 'لوگو و برند'],
            'logo_animation_duration' => ['type' => 'number', 'label' => 'مدت چرخه انیمیشن (ثانیه)', 'default' => 5, 'min' => 1, 'max' => 20, 'step' => 1, 'panel' => 'style', 'group' => 'لوگو و برند', 'condition' => ['logo_animation!' => 'none']],

            // ─── Top Bar ─────────────────────────────────────────────────────────────
            'topbar_enable'      => ['type' => 'boolean', 'label' => 'فعال‌سازی نوار بالایی (Top Bar)', 'default' => false, 'group' => 'نوار بالایی (Top Bar)'],
            'topbar_hide_mobile' => ['type' => 'boolean', 'label' => 'مخفی‌سازی نوار بالایی در موبایل', 'default' => false, 'panel' => 'advanced', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_text'        => ['type' => 'string', 'label' => 'متن اطلاعیه / پیام خوش‌آمد (سمت راست)', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_highlight'   => ['type' => 'string', 'label' => 'عبارت برجسته داخل متن نوار بالا', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_end_text'    => ['type' => 'string', 'label' => 'متن سمت چپ نوار بالایی (اختیاری)', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_badge'       => ['type' => 'string', 'label' => 'برچسب کوتاه نوار بالایی (Badge)', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_end_url'     => ['type' => 'link', 'label' => 'لینک متن سمت چپ نوار بالایی', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_url'         => ['type' => 'link', 'label' => 'لینک نوار بالایی (جایگزین)', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'hidden' => true, 'condition' => ['topbar_enable' => true]],
            'topbar_phone'       => ['type' => 'string', 'label' => 'شماره تماس نوار بالایی', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_show_phone'  => ['type' => 'boolean', 'label' => 'نمایش شماره تماس در نوار بالا', 'default' => true, 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_email'       => ['type' => 'string', 'label' => 'آدرس ایمیل نوار بالایی', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_show_email'  => ['type' => 'boolean', 'label' => 'نمایش ایمیل در نوار بالا', 'default' => true, 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_address'     => ['type' => 'string', 'label' => 'آدرس یا موقعیت مکانی', 'default' => '', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_bg'          => ['type' => 'color', 'label' => 'رنگ پس‌زمینه نوار بالایی', 'default' => '', 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_color'       => ['type' => 'color', 'label' => 'رنگ متن نوار بالایی', 'default' => '', 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_accent_color' => ['type' => 'color', 'label' => 'رنگ طلایی تأکید نوار بالایی', 'default' => '', 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_gradient_start' => ['type' => 'color', 'label' => 'رنگ شروع گرادیان نوار بالا', 'default' => '', 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_gradient_end' => ['type' => 'color', 'label' => 'رنگ پایان گرادیان نوار بالا', 'default' => '', 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_pattern'    => ['type' => 'select', 'label' => 'نقش اسلیمی نوار بالا', 'options' => ['none' => 'بدون نقش', 'geometric' => 'نقش هندسی اسلیمی'], 'default' => 'none', 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_pattern_opacity' => ['type' => 'range', 'unit' => '%', 'label' => 'شدت نقش اسلیمی', 'default' => 12, 'min' => 0, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true, 'topbar_pattern' => 'geometric']],
            'topbar_height'      => ['type' => 'range', 'unit' => 'px', 'label' => 'ارتفاع نوار بالایی (۰ = خودکار)', 'default' => 0, 'min' => 0, 'max' => 200, 'step' => 1, 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_align'       => ['type' => 'select', 'ui' => 'segmented', 'label' => 'چینش محتوای نوار بالایی', 'options' => ['center' => 'وسط', 'start' => 'راست', 'end' => 'چپ', 'between' => 'دو طرف'], 'default' => 'center', 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_padding_start' => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله از راست نوار بالایی', 'default' => 0, 'min' => 0, 'max' => 200, 'step' => 2, 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_padding_end'   => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله از چپ نوار بالایی', 'default' => 0, 'min' => 0, 'max' => 200, 'step' => 2, 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_items_gap'     => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله بین اجزای نوار بالایی', 'default' => 16, 'min' => 0, 'max' => 64, 'step' => 2, 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_msgs_offset'   => ['type' => 'range', 'unit' => 'px', 'label' => 'جابجایی افقی متن نوار بالا (چپ/راست)', 'default' => 0, 'min' => -200, 'max' => 200, 'step' => 2, 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_social_offset' => ['type' => 'range', 'unit' => 'px', 'label' => 'جابجایی افقی آیکون‌های نوار بالا (چپ/راست)', 'default' => 0, 'min' => -200, 'max' => 200, 'step' => 2, 'panel' => 'style', 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            'topbar_links'       => ['type' => 'repeater', 'label' => 'لینک‌های سفارشی نوار بالایی', 'item_label' => 'لینک', 'fields' => ['label' => ['type' => 'string', 'label' => 'عنوان لینک', 'default' => ''], 'url' => ['type' => 'link', 'label' => 'آدرس لینک', 'default' => '#'], 'icon' => ['type' => 'icon', 'label' => 'آیکون (اختیاری)', 'default' => '']], 'default' => [], 'group' => 'نوار بالایی (Top Bar)', 'condition' => ['topbar_enable' => true]],
            // Scoped skin tokens: kept after the full top-bar group so the
            // Style tab never fragments the «نوار بالایی» section.
            'salimi_lapis_color' => ['type' => 'color', 'label' => 'رنگ لاجوردی اسلیمی', 'default' => '#1F3A93', 'panel' => 'style', 'group' => 'رنگ‌های اسلیمی', 'condition' => ['header_skin' => ['header-salimi-mega', 'salimi_mega']]],
            'salimi_navy_color' => ['type' => 'color', 'label' => 'رنگ سرمه‌ای اسلیمی', 'default' => '#15286B', 'panel' => 'style', 'group' => 'رنگ‌های اسلیمی', 'condition' => ['header_skin' => ['header-salimi-mega', 'salimi_mega']]],
            'salimi_turquoise_color' => ['type' => 'color', 'label' => 'رنگ فیروزه‌ای اسلیمی', 'default' => '#13A89E', 'panel' => 'style', 'group' => 'رنگ‌های اسلیمی', 'condition' => ['header_skin' => ['header-salimi-mega', 'salimi_mega']]],
            'salimi_teal_dark_color' => ['type' => 'color', 'label' => 'رنگ فیروزه‌ای تیره اسلیمی', 'default' => '#0E7F78', 'panel' => 'style', 'group' => 'رنگ‌های اسلیمی', 'condition' => ['header_skin' => ['header-salimi-mega', 'salimi_mega']]],
            'salimi_gold_color' => ['type' => 'color', 'label' => 'رنگ طلایی اسلیمی', 'default' => '#C9A227', 'panel' => 'style', 'group' => 'رنگ‌های اسلیمی', 'condition' => ['header_skin' => ['header-salimi-mega', 'salimi_mega']]],

            // ─── Navigation & Menu Source (3-way) ────────────────────────────────────
            'menu_align'         => ['type' => 'select', 'ui' => 'segmented', 'label' => 'چیدمان منو', 'options' => ['start' => 'راست (کنار لوگو)', 'center' => 'وسط', 'end' => 'چپ (کنار اکشن‌ها)'], 'default' => 'end', 'group' => 'ناوبری و منو'],
            'menu_source'        => [
                'type' => 'select',
                'label' => 'منبع منوی ناوبری',
                'options' => [
                    'custom_links' => 'لینک‌های سفارشی دستی (اینسپکتور)',
                    'menu_module'  => 'منوی تعریف‌شده در ماژول «منو و ناوبری» (/admin/menus)',
                    'pages_module' => 'صفحات منتشرشده در ماژول «صفحات» (/admin/pages)',
                ],
                'default' => 'custom_links',
                'group' => 'ناوبری و منو',
            ],
            'menu_items'         => [
                'type' => 'repeater',
                'label' => 'آیتم‌های منو (قدیمی)',
                'item_label' => 'آیتم منو',
                'hidden' => true,
                'storage' => 'array',
                'fields' => [
                    'label' => ['type' => 'string', 'label' => 'عنوان لینک', 'default' => ''],
                    'url' => ['type' => 'link', 'label' => 'آدرس لینک', 'default' => '#'],
                    'bg_color' => ['type' => 'color', 'label' => 'رنگ پس‌زمینه اختصاصی (اختیاری)', 'default' => ''],
                    'text_color' => ['type' => 'color', 'label' => 'رنگ متن اختصاصی (اختیاری)', 'default' => ''],
                ],
                'default' => [],
                'group' => 'ناوبری و منو',
                'condition' => ['menu_source' => 'custom_links'],
            ],
            'selected_menu_id'   => [
                'type' => 'select',
                'label' => 'انتخاب منو از ماژول منو',
                'options' => [
                    'primary' => 'منوی اصلی',
                    'header' => 'منوی هدر',
                    'footer' => 'منوی پاورقی',
                ],
                'options_source' => 'customer_menus',
                'default' => 'primary',
                'group' => 'ناوبری و منو',
                'condition' => ['menu_source' => 'menu_module'],
            ],
            'selected_page_ids'  => [
                'type' => 'array',
                'label' => 'انتخاب صفحات از ماژول صفحات',
                'options' => [], // Populated dynamically in editor
                'options_source' => 'customer_pages',
                'default' => [],
                'group' => 'ناوبری و منو',
                'condition' => ['menu_source' => 'pages_module'],
            ],
            'page_icons'         => [
                'type' => 'array',
                'label' => 'آیکون‌های صفحات',
                'default' => [],
                'group' => 'ناوبری و منو',
                'hidden' => true,
            ],
            'nav_links'          => [
                'type' => 'repeater',
                'label' => 'آیتم‌های منوی ناوبری (لینک‌ها و مگامنو)',
                'item_label' => 'آیتم منو',
                'storage' => 'array',
                'fields' => [
                    'label' => ['type' => 'string', 'label' => 'متن لینک', 'default' => ''],
                    'url' => ['type' => 'link', 'label' => 'آدرس لینک', 'default' => '#'],
                    'icon' => ['type' => 'icon', 'label' => 'آیکون کنار عنوان (اختیاری)', 'default' => ''],
                    'bg_color' => ['type' => 'color', 'label' => 'رنگ پس‌زمینه اختصاصی لینک (اختیاری)', 'default' => ''],
                    'text_color' => ['type' => 'color', 'label' => 'رنگ متن اختصاصی لینک (اختیاری)', 'default' => ''],
                    'has_mega' => ['type' => 'boolean', 'label' => 'نمایش به صورت مگامنو', 'default' => false],
                    'mega_title' => ['type' => 'string', 'label' => 'عنوان مگامنو (اختیاری)', 'default' => ''],
                    'mega_subtitle' => ['type' => 'string', 'label' => 'زیرعنوان مگامنو (اختیاری)', 'default' => ''],
                    'mega_columns' => [
                        'type' => 'repeater',
                        'label' => 'ستون‌های Mega Menu (اختیاری)',
                        'item_label' => 'ستون',
                        'fields' => [
                            'title' => ['type' => 'string', 'label' => 'عنوان ستون', 'default' => ''],
                            'subtitle' => ['type' => 'string', 'label' => 'زیرعنوان ستون (اختیاری)', 'default' => ''],
                            'description' => ['type' => 'string', 'label' => 'توضیح ستون (اختیاری)', 'default' => ''],
                            'icon' => ['type' => 'icon', 'label' => 'آیکون کنار عنوان ستون (اختیاری)', 'default' => ''],
                            'image' => ['type' => 'image', 'label' => 'تصویر پایین ستون (اختیاری)', 'default' => ''],
                            'icon_svg' => ['type' => 'textarea', 'label' => 'SVG آیکون عنوان ستون (اختیاری)', 'default' => ''],
                            'show_all_label' => ['type' => 'string', 'label' => 'متن لینک «مشاهده همه» (اختیاری)', 'default' => ''],
                            'show_all_url' => ['type' => 'link', 'label' => 'لینک «مشاهده همه» (اختیاری)', 'default' => ''],
                            'footer_text' => ['type' => 'string', 'label' => 'متن لینک پایینی ستون (اختیاری)', 'default' => ''],
                            'footer_url' => ['type' => 'link', 'label' => 'لینک پایینی ستون (اختیاری)', 'default' => ''],
                            'cards' => [
                                'type' => 'repeater',
                                'label' => 'کارت‌های پلن/ویژه ستون (اختیاری)',
                                'item_label' => 'کارت',
                                'fields' => [
                                    'title' => ['type' => 'string', 'label' => 'عنوان', 'default' => ''],
                                    'description' => ['type' => 'string', 'label' => 'توضیح', 'default' => ''],
                                    'price' => ['type' => 'string', 'label' => 'قیمت/برچسب', 'default' => ''],
                                    'url' => ['type' => 'link', 'label' => 'لینک', 'default' => '#'],
                                    'badge' => ['type' => 'string', 'label' => 'نشان', 'default' => ''],
                                    'featured' => ['type' => 'boolean', 'label' => 'ویژه', 'default' => false],
                                ],
                                'default' => [],
                            ],
                            'items' => [
                                'type' => 'repeater',
                                'label' => 'آیتم‌های این ستون',
                                'item_label' => 'آیتم',
                                'fields' => [
                                    'label' => ['type' => 'string', 'label' => 'متن لینک', 'default' => ''],
                                    'url' => ['type' => 'link', 'label' => 'آدرس لینک', 'default' => '#'],
                                    'icon' => ['type' => 'icon', 'label' => 'آیکون (اختیاری)', 'default' => ''],
                                    'image' => ['type' => 'image', 'label' => 'تصویر آیتم (اختیاری)', 'default' => ''],
                                    'badge' => ['type' => 'string', 'label' => 'نشان کنار عنوان', 'default' => ''],
                                    'badge_variant' => ['type' => 'select', 'label' => 'رنگ نشان', 'options' => ['primary' => 'رنگ اصلی', 'accent' => 'رنگ تأکیدی', 'success' => 'سبز', 'warning' => 'هشدار', 'neutral' => 'خنثی'], 'default' => 'primary'],
                                    'description' => ['type' => 'string', 'label' => 'توضیح کوتاه آیتم', 'default' => ''],
                                    'item_type' => ['type' => 'select', 'label' => 'نوع آیتم', 'options' => ['link' => 'لینک عادی', 'plan' => 'کارت پلن قیمت‌گذاری'], 'default' => 'link'],
                                    'plan_meta' => ['type' => 'string', 'label' => 'جزئیات پلن', 'default' => ''],
                                    'plan_price' => ['type' => 'string', 'label' => 'قیمت / برچسب پلن', 'default' => ''],
                                    'plan_hot' => ['type' => 'boolean', 'label' => 'پلن محبوب', 'default' => false],
                                    'bg_color' => ['type' => 'color', 'label' => 'رنگ پس‌زمینه اختصاصی (اختیاری)', 'default' => ''],
                                    'text_color' => ['type' => 'color', 'label' => 'رنگ متن اختصاصی (اختیاری)', 'default' => ''],
                                ],
                            ],
                        ],
                    ],
                    'mega_banner_image' => ['type' => 'image', 'label' => 'تصویر بنر Mega Menu', 'default' => ''],
                    'mega_banner_url' => ['type' => 'link', 'label' => 'لینک بنر', 'default' => '#'],
                    'mega_banner_text' => ['type' => 'string', 'label' => 'متن روی بنر', 'default' => ''],
                    'mega_feature_subtitle' => ['type' => 'string', 'label' => 'زیرعنوان کارت ویژه مگامنو (اختیاری)', 'default' => ''],
                    'mega_banner_cta' => ['type' => 'string', 'label' => 'متن دکمه بنر', 'default' => ''],
                    'mega_promo_cards' => [
                        'type' => 'repeater',
                        'label' => 'کارت‌های پیشنهادی پایین مگامنو',
                        'item_label' => 'کارت',
                        'fields' => [
                            'eyebrow' => ['type' => 'string', 'label' => 'برچسب کوچک', 'default' => ''],
                            'title' => ['type' => 'string', 'label' => 'عنوان کارت', 'default' => ''],
                            'url' => ['type' => 'link', 'label' => 'لینک کارت', 'default' => '#'],
                            'icon' => ['type' => 'icon', 'label' => 'آیکون', 'default' => 'arrow-left'],
                        ],
                    ],
                    'mega_footer_text' => ['type' => 'string', 'label' => 'متن نوار پایین مگامنو', 'default' => ''],
                    'mega_footer_demo_label' => ['type' => 'string', 'label' => 'عنوان لینک دمو', 'default' => ''],
                    'mega_footer_demo_url' => ['type' => 'link', 'label' => 'لینک دمو', 'default' => ''],
                    'mega_footer_cta_label' => ['type' => 'string', 'label' => 'عنوان CTA پایین مگامنو', 'default' => ''],
                    'mega_footer_cta_text' => ['type' => 'string', 'label' => 'متن CTA پایین مگامنو (جایگزین)', 'default' => ''],
                    'mega_footer_cta_url' => ['type' => 'link', 'label' => 'لینک CTA پایین مگامنو', 'default' => ''],
                    'mega_footer_items' => ['type' => 'repeater', 'label' => 'موارد اعتماد در فوتر مگامنو', 'item_label' => 'مورد اعتماد', 'fields' => ['label' => ['type' => 'string', 'label' => 'متن', 'default' => ''], 'url' => ['type' => 'link', 'label' => 'لینک (اختیاری)', 'default' => ''], 'icon' => ['type' => 'icon', 'label' => 'نماد کوتاه', 'default' => 'sparkles']], 'default' => []],
                    'mega_show_desktop' => ['type' => 'boolean', 'label' => 'نمایش Mega Menu در دسکتاپ', 'default' => true],
                    'mega_mobile_behavior' => ['type' => 'select', 'label' => 'رفتار در موبایل', 'options' => ['accordion' => 'آکاردئونی', 'flat' => 'فهرست تخت', 'hidden' => 'مخفی در موبایل'], 'default' => 'accordion'],
                ],
                'default' => [],
                'group' => 'ناوبری و منو',
                'condition' => ['menu_source' => 'custom_links'],
            ],

            // ─── Actions & Quick Access ──────────────────────────────────────────────
            'phone'              => ['type' => 'string', 'label' => 'شماره تماس', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها'],
            'cta_text'           => ['type' => 'string', 'label' => 'متن دکمه اصلی (CTA)', 'default' => 'شروع کنید', 'group' => 'دسترسی سریع و اکشن‌ها'],
            'cta_label'          => ['type' => 'string', 'label' => 'متن دکمه اصلی', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'cta_url'            => ['type' => 'link', 'label' => 'لینک دکمه اصلی', 'default' => '/contact', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta_text!' => '']],
            'cta_icon'           => ['type' => 'icon', 'label' => 'آیکون دکمه اصلی (اختیاری)', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta_text!' => '']],
            'cta_style'          => ['type' => 'select', 'ui' => 'segmented', 'label' => 'ظاهر دکمه اصلی', 'options' => ['primary' => 'توپر', 'outline' => 'خطی', 'gradient' => 'گرادیانی'], 'default' => 'primary', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_font_size'      => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازه فونت دکمه اصلی', 'default' => '', 'min' => 10, 'max' => 28, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            // ADR-091: the CTA's full visual surface lives in one Style-tab
            // group and is driven only by --tb-hdr-cta-* variables (see
            // HeaderStyleVars::FIELDS), so a header converted from code keeps
            // every one of these editable: an authored stylesheet can never
            // out-prioritise a value the owner changes in the Inspector.
            'cta_bg_color'       => ['type' => 'color', 'label' => 'رنگ پس‌زمینه دکمه اصلی', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_color_start'    => ['type' => 'color', 'label' => 'رنگ شروع گرادیان / رنگ اصلی دکمه', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_color_end'      => ['type' => 'color', 'label' => 'رنگ پایان گرادیان دکمه', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_text_color'     => ['type' => 'color', 'label' => 'رنگ متن دکمه اصلی', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_hover_bg_color' => ['type' => 'color', 'label' => 'رنگ پس‌زمینه در هاور', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_hover_text_color' => ['type' => 'color', 'label' => 'رنگ متن در هاور', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_border_color'   => ['type' => 'color', 'label' => 'رنگ حاشیه دکمه', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_border_width'   => ['type' => 'range', 'unit' => 'px', 'label' => 'ضخامت حاشیه دکمه', 'default' => '', 'min' => 0, 'max' => 8, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_radius'         => ['type' => 'range', 'unit' => 'px', 'label' => 'گردی گوشه دکمه', 'default' => '', 'min' => 0, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_padding_x'      => ['type' => 'range', 'unit' => 'px', 'label' => 'پدینگ افقی دکمه', 'default' => '', 'min' => 0, 'max' => 80, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_padding_y'      => ['type' => 'range', 'unit' => 'px', 'label' => 'پدینگ عمودی دکمه', 'default' => '', 'min' => 0, 'max' => 60, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_margin_top'     => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله بیرونی بالا', 'default' => '', 'min' => 0, 'max' => 60, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_margin_bottom'  => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله بیرونی پایین', 'default' => '', 'min' => 0, 'max' => 60, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_margin_start'   => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله بیرونی ابتدای سطر (راست)', 'default' => '', 'min' => 0, 'max' => 60, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_margin_end'     => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله بیرونی انتهای سطر (چپ)', 'default' => '', 'min' => 0, 'max' => 60, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            // Sanobar Net only: the CTA's own transition, independent of the
            // header-wide transition_duration/easing the base header shares.
            // Changing it must never move any other element.
            'cta_transition_duration' => ['type' => 'number', 'label' => 'مدت ترانزیشن دکمه CTA (میلی‌ثانیه)', 'default' => 250, 'min' => 0, 'max' => 2000, 'step' => 10, 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_transition_easing'   => ['type' => 'select', 'label' => 'نوع حرکت دکمه CTA', 'options' => ['ease' => 'ease', 'ease-in' => 'ease-in', 'ease-out' => 'ease-out', 'ease-in-out' => 'ease-in-out', 'linear' => 'linear', 'cubic-bezier(.4,0,.2,1)' => 'cubic-bezier(0.4, 0, 0.2, 1) — Material', 'cubic-bezier(.16,1,.3,1)' => 'cubic-bezier(0.16, 1, 0.3, 1) — Expo'], 'default' => 'ease-in-out', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_text!' => '']],
            'cta_glow_enabled'        => ['type' => 'boolean', 'label' => 'افکت نورانی / رنگ ترانزیشن CTA', 'default' => false, 'panel' => 'style', 'group' => 'دکمه CTA'],
            'cta_glow_color'          => ['type' => 'color', 'label' => 'رنگ افکت نورانی / ترانزیشن CTA', 'default' => '', 'panel' => 'style', 'group' => 'دکمه CTA', 'condition' => ['cta_glow_enabled' => true]],

            'cta2_text'          => ['type' => 'string', 'label' => 'متن دکمه ثانویه (مانند ورود)', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها'],
            'secondary_label'    => ['type' => 'string', 'label' => 'متن لینک ثانویه', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'cta2_url'           => ['type' => 'link', 'label' => 'لینک دکمه ثانویه', 'default' => '/login', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta2_text!' => '']],
            'secondary_url'      => ['type' => 'link', 'label' => 'آدرس لینک ثانویه', 'default' => '/login', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'cta2_icon'          => ['type' => 'icon', 'label' => 'آیکون دکمه ثانویه (اختیاری)', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta2_text!' => '']],
            'cta2_style'         => ['type' => 'select', 'ui' => 'segmented', 'label' => 'ظاهر دکمه ثانویه', 'options' => ['primary' => 'توپر', 'outline' => 'خطی', 'subtle' => 'ساده'], 'default' => 'outline', 'panel' => 'style', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta2_text!' => '']],
            'cta2_bg_color'      => ['type' => 'color', 'label' => 'رنگ پس‌زمینه دکمه ثانویه', 'default' => '', 'panel' => 'style', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta2_text!' => '']],
            'cta2_text_color'    => ['type' => 'color', 'label' => 'رنگ متن دکمه ثانویه', 'default' => '', 'panel' => 'style', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta2_text!' => '']],
            'cta2_border_color'  => ['type' => 'color', 'label' => 'رنگ حاشیه دکمه ثانویه', 'default' => '', 'panel' => 'style', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta2_text!' => '']],
            'cta2_hover_bg_color'=> ['type' => 'color', 'label' => 'رنگ هاور دکمه ثانویه', 'default' => '', 'panel' => 'style', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['cta2_text!' => '']],

            'show_login_btn'     => ['type' => 'boolean', 'label' => 'نمایش دکمه ورود', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها'],
            'show_register_btn'  => ['type' => 'boolean', 'label' => 'نمایش دکمه ثبت‌نام', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها'],
            'show_search'        => ['type' => 'boolean', 'label' => 'نمایش جستجو', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها'],
            'show_cart'          => ['type' => 'boolean', 'label' => 'نمایش سبد خرید (با شمارنده زنده)', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها'],
            'show_wishlist'      => ['type' => 'boolean', 'label' => 'نمایش علاقه‌مندی‌ها', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها'],
            'wishlist_url'       => ['type' => 'link', 'label' => 'لینک علاقه‌مندی‌ها', 'default' => '/wishlist', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['show_wishlist' => true]],
            'show_account'       => ['type' => 'boolean', 'label' => 'نمایش حساب کاربری', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها'],
            'show_calc_btn'      => ['type' => 'boolean', 'label' => 'نمایش دکمه ماشین‌حساب خورشیدی', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها', 'theme_scope' => 'solar-industry'],
            'show_dark_toggle'   => ['type' => 'boolean', 'label' => 'نمایش تغییر حالت روشن/تاریک', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها'],
            'search_mode'        => ['type' => 'select', 'label' => 'حالت جستجو', 'options' => ['input' => 'فیلد جستجوی ثابت', 'icon' => 'آیکون با پنجره بازشو'], 'default' => 'icon', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['show_search' => true]],
            'search_placeholder' => ['type' => 'string', 'label' => 'متن جای‌گزین جستجو', 'default' => 'جستجو...', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['show_search' => true]],
            'search_scope'       => ['type' => 'select', 'label' => 'محدوده جستجو', 'options' => ['all' => 'همه (محصولات و مطالب)', 'products' => 'فقط محصولات', 'posts' => 'فقط مطالب'], 'default' => 'all', 'panel' => 'advanced', 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['show_search' => true]],
            'ctaText'            => ['type' => 'string', 'label' => 'متن دکمه اصلی (قدیمی)', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'ctaLabel'           => ['type' => 'string', 'label' => 'متن دکمه (قدیمی)', 'default' => 'شروع کنید', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'ctaUrl'             => ['type' => 'link', 'label' => 'لینک دکمه اصلی (قدیمی)', 'default' => '/contact', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'secondary_text'     => ['type' => 'string', 'label' => 'متن دکمه ثانویه (قدیمی)', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'secondary_style'    => ['type' => 'string', 'label' => 'ظاهر دکمه ثانویه (قدیمی)', 'default' => '', 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'ctaGlow'            => ['type' => 'boolean', 'label' => 'افکت نورانی دکمه اصلی (قدیمی)', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'phoneGlow'          => ['type' => 'boolean', 'label' => 'افکت نورانی تلفن (قدیمی)', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها', 'hidden' => true],
            'social_links'       => [
                'type' => 'repeater',
                'label' => 'شبکه‌های اجتماعی و پیام‌رسان‌ها',
                'item_label' => 'شبکه',
                'storage' => 'array',
                'fields' => [
                    'url' => ['type' => 'link', 'label' => 'آدرس', 'default' => '#'],
                    'label' => ['type' => 'string', 'label' => 'عنوان', 'default' => ''],
                    'network' => ['type' => 'select', 'label' => 'شبکه (آیکون)', 'options' => SocialNetworks::options(), 'default' => 'auto'],
                    'custom_color' => ['type' => 'color', 'label' => 'رنگ سفارشی آیکون', 'default' => ''],
                ],
                'default' => [],
                'group' => 'دسترسی سریع و اکشن‌ها',
            ],
            'social_style'       => [
                'type' => 'select',
                'ui' => 'segmented',
                'label' => 'سبک رنگ آیکون‌ها',
                'options' => ['mono' => 'هم‌رنگ متن', 'brand' => 'رنگ برند هر شبکه', 'custom' => 'سفارشی'],
                'default' => 'mono',
                'group' => 'دسترسی سریع و اکشن‌ها',
                'condition' => ['social_links!' => ''],
            ],
            'social_show_mobile' => ['type' => 'boolean', 'label' => 'نمایش شبکه‌های اجتماعی در موبایل', 'default' => false, 'group' => 'دسترسی سریع و اکشن‌ها', 'condition' => ['social_links!' => '']],

            // ADR-091: two independent social visibility keys (Top Bar vs Main
            // Header). The legacy keys remain as hidden, read-only fallbacks so
            // every header saved before the split keeps rendering its choice.
            'topbar_social_links'=> ['type' => 'boolean', 'label' => 'نمایش شبکه‌های اجتماعی در نوار بالا (قدیمی)', 'default' => true, 'group' => 'شبکه‌های اجتماعی', 'hidden' => true],
            'show_social_topbar' => ['type' => 'boolean', 'label' => 'نمایش آیکن شبکه‌های اجتماعی در نوار بالایی (Top Bar)', 'default' => true, 'group' => 'شبکه‌های اجتماعی'],
            'show_social_main'   => ['type' => 'boolean', 'label' => 'نمایش آیکن شبکه‌های اجتماعی در هدر اصلی', 'default' => false, 'group' => 'شبکه‌های اجتماعی'],
            'topbar_social_align' => ['type' => 'select', 'ui' => 'segmented', 'label' => 'جایگاه شبکه‌های اجتماعی نوار بالا', 'options' => ['inline' => 'کنار متن', 'start' => 'راست', 'center' => 'وسط', 'end' => 'چپ'], 'default' => 'inline', 'group' => 'شبکه‌های اجتماعی', 'condition' => ['show_social_topbar' => true]],
            'show_social_in_main_header' => ['type' => 'boolean', 'label' => 'نمایش شبکه‌های اجتماعی در هدر اصلی (قدیمی)', 'default' => false, 'group' => 'شبکه‌های اجتماعی', 'hidden' => true],
            'header_social_display' => [
                'type' => 'select',
                'label' => 'محل نمایش شبکه‌های اجتماعی',
                'options' => [
                    'topbar' => 'نوار بالایی (Top Bar)',
                    'main_header' => 'بدنه اصلی هدر',
                    'mobile_drawer' => 'منوی موبایل (Drawer)',
                    'all' => 'همه بخش‌ها (نوار بالا، بدنه و موبایل)',
                ],
                'default' => 'topbar',
                'panel' => 'advanced',
                'group' => 'شبکه‌های اجتماعی',
                'hidden' => true,
            ],

            // ─── Mobile Menu Content & Actions (Content Tab) ─────────────────────────
            'burger_icon'        => [
                'type' => 'select',
                'label' => 'شکل آیکون منوی همبرگری موبایل',
                'options' => [
                    'menu' => 'کلاسیک (۳ خط هم‌اندازه)',
                    'staggered' => 'مدرن (۳ خط پلکانی / نامتقارن)',
                    'minimal' => 'مینیمال (۲ خط موازی)',
                    'dots_lines' => 'نقطه و خط (لیست فانتزی)',
                    'grid' => 'شبکه‌ای ۹ نقطه‌ای (App Grid)',
                    'squares' => 'مربعی ۴ خانه (بنتو)',
                    'rounded_bars' => 'کپسولی ضخیم (Bold Pill)',
                ],
                'default' => 'menu',
                'panel' => 'content',
                'group' => 'محتوا و تنظیمات منوی موبایل',
            ],
            'drawer_show_logo'   => ['type' => 'boolean', 'label' => 'نمایش لوگو در منوی موبایل', 'default' => true, 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_show_search' => ['type' => 'boolean', 'label' => 'نمایش جستجو در منوی موبایل', 'default' => true, 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_show_social' => ['type' => 'boolean', 'label' => 'نمایش شبکه‌های اجتماعی در منوی موبایل', 'default' => true, 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_show_ctas'   => ['type' => 'boolean', 'label' => 'نمایش دکمه‌های اقدام در منوی موبایل', 'default' => true, 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_tagline'     => ['type' => 'string', 'label' => 'شعار/توضیح زیر برند در منوی موبایل', 'default' => '', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_action_text' => ['type' => 'string', 'label' => 'متن دکمه اختصاصی موبایل', 'default' => '', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_action_url'  => ['type' => 'link', 'label' => 'آدرس دکمه اختصاصی موبایل', 'default' => '#', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_action_icon' => ['type' => 'icon', 'label' => 'آیکون دکمه اختصاصی موبایل', 'default' => '', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_action_style'=> ['type' => 'select', 'ui' => 'segmented', 'label' => 'ظاهر دکمه اختصاصی موبایل', 'options' => ['primary' => 'توپر', 'outline' => 'خطی'], 'default' => 'primary', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_cta_text'    => ['type' => 'string', 'label' => 'متن دکمه اصلی منوی موبایل', 'default' => '', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_cta_url'     => ['type' => 'link', 'label' => 'آدرس دکمه اصلی منوی موبایل', 'default' => '', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_cta2_text'   => ['type' => 'string', 'label' => 'متن دکمه دوم منوی موبایل', 'default' => '', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            'drawer_cta2_url'    => ['type' => 'link', 'label' => 'آدرس دکمه دوم منوی موبایل', 'default' => '', 'panel' => 'content', 'group' => 'محتوا و تنظیمات منوی موبایل'],
            // (افکت‌های نورانی و مقادیر ظاهری دیگر منوی موبایل به تب استایل
            // منتقل شدند — گروه «استایل منوی موبایل» در انتهای همین اسکیما.)

            // ─── Mobile Bottom Bar ─────────────────────────────────────────────────────
            'mobile_bottom_bar_enable' => ['type' => 'boolean', 'label' => 'فعال‌سازی نوار پایین موبایل', 'default' => false, 'panel' => 'content', 'group' => 'نوار پایین موبایل'],
            'mobile_bottom_bar_items' => [
                'type' => 'repeater',
                'label' => 'آیتم‌های نوار پایین موبایل',
                'item_label' => 'آیتم',
                'storage' => 'array',
                'fields' => [
                    'label' => ['type' => 'string', 'label' => 'برچسب / عنوان کوتاه', 'default' => ''],
                    'url' => ['type' => 'link', 'label' => 'آدرس لینک', 'default' => '#'],
                    'page_id' => ['type' => 'string', 'label' => 'شناسه صفحه (برای انتخاب از صفحات سایت)', 'default' => ''],
                    'page_id_source' => ['type' => 'select', 'label' => 'منبع انتخاب صفحه', 'options' => ['custom' => 'لینک سفارشی', 'site_page' => 'صفحه از سایت'], 'default' => 'custom'],
                    'icon' => ['type' => 'icon', 'label' => 'آیکون', 'default' => ''],
                    'custom_icon' => ['type' => 'image', 'label' => 'آیکون سفارشی (آپلود)', 'default' => ''],
                    'icon_active' => ['type' => 'icon', 'label' => 'آیکون حالت فعال (اختیاری)', 'default' => ''],
                    'custom_icon_active' => ['type' => 'image', 'label' => 'آیکون فعال سفارشی (آپلود)', 'default' => ''],
                    'icon_color' => ['type' => 'color', 'label' => 'رنگ آیکون و متن (حالت عادی / قبل از انتخاب)', 'default' => ''],
                    'icon_active_color' => ['type' => 'color', 'label' => 'رنگ آیکون و متن (حالت فعال / پس از انتخاب)', 'default' => ''],
                    'badge' => ['type' => 'string', 'label' => 'نشان (Badge) کنار آیتم', 'default' => ''],
                    'badge_variant' => ['type' => 'select', 'label' => 'رنگ نشان', 'options' => ['primary' => 'رنگ اصلی', 'accent' => 'رنگ تأکیدی', 'success' => 'سبز', 'warning' => 'هشدار', 'neutral' => 'خنثی'], 'default' => 'primary'],
                ],
                'default' => [],
                'panel' => 'content',
                'group' => 'نوار پایین موبایل',
                'condition' => ['mobile_bottom_bar_enable' => true],
            ],
            'mobile_bottom_bar_position' => ['type' => 'select', 'ui' => 'segmented', 'label' => 'موقعیت نوار', 'options' => ['fixed' => 'ثابت در پایین صفحه', 'sticky' => 'چسبان به پایین'], 'default' => 'fixed', 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_bg' => ['type' => 'color', 'label' => 'رنگ پس‌زمینه نوار', 'default' => '', 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_text_color' => ['type' => 'color', 'label' => 'رنگ متن و آیکون‌ها', 'default' => '', 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_active_color' => ['type' => 'color', 'label' => 'رنگ آیتم فعال', 'default' => '', 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_border_color' => ['type' => 'color', 'label' => 'رنگ خط بالا', 'default' => '', 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_border_width' => ['type' => 'range', 'unit' => 'px', 'label' => 'ضخامت خط بالا', 'default' => 1, 'min' => 0, 'max' => 4, 'step' => 1, 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_height' => ['type' => 'range', 'unit' => 'px', 'label' => 'ارتفاع نوار', 'default' => 56, 'min' => 44, 'max' => 80, 'step' => 1, 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_item_padding' => ['type' => 'spacing', 'label' => 'پدینگ آیتم‌ها', 'units' => ['px'], 'responsive' => false, 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_icon_size' => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازه آیکون', 'default' => 24, 'min' => 16, 'max' => 32, 'step' => 1, 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_label_size' => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازه فونت برچسب', 'default' => 11, 'min' => 9, 'max' => 14, 'step' => 1, 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_shadow' => ['type' => 'shadow', 'label' => 'سایه نوار', 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_blur' => ['type' => 'range', 'unit' => 'px', 'label' => 'محوشدگی پس‌زمینه (Backdrop Blur)', 'default' => 0, 'min' => 0, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_safe_area' => ['type' => 'boolean', 'label' => 'احترام به Safe Area (نوار_home/گیز موبایل)', 'default' => true, 'panel' => 'advanced', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_z_index' => ['type' => 'number', 'label' => 'زایندکس (z-index)', 'default' => 1000, 'min' => 100, 'max' => 9999, 'step' => 1, 'panel' => 'advanced', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_smart' => ['type' => 'boolean', 'label' => 'پنهان در اسکرول پایین، آشکار در اسکرول بالا', 'default' => false, 'panel' => 'advanced', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],
            'mobile_bottom_bar_custom_css' => ['type' => 'textarea', 'label' => 'CSS سفارشی نوار پایین موبایل', 'default' => '', 'panel' => 'advanced', 'group' => 'نوار پایین موبایل', 'condition' => ['mobile_bottom_bar_enable' => true]],

            // ─── Curved Skin Scoped Content (ADR-091) ─────────────────────────────────
            'curved_show_badge'  => ['type' => 'boolean', 'label' => 'نمایش نشانگر ویژه هدر', 'default' => true, 'panel' => 'content', 'group' => 'نشانگر ویژه هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_badge_text'  => ['type' => 'string', 'label' => 'متن نشانگر ویژه', 'default' => 'ارسال روز', 'panel' => 'content', 'group' => 'نشانگر ویژه هدر منحنی', 'condition' => ['header_skin' => 'curved', 'curved_show_badge' => true], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_badge_icon'  => ['type' => 'icon', 'label' => 'آیکن SVG نشانگر ویژه', 'default' => 'delivery-scooter', 'panel' => 'content', 'group' => 'نشانگر ویژه هدر منحنی', 'condition' => ['header_skin' => 'curved', 'curved_show_badge' => true], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_badge_url'   => ['type' => 'link', 'label' => 'لینک اختیاری نشانگر ویژه', 'default' => '', 'panel' => 'content', 'group' => 'نشانگر ویژه هدر منحنی', 'condition' => ['header_skin' => 'curved', 'curved_show_badge' => true], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],

            // ─── Storefront V1 Skin Scoped Content (ADR-091) ────────────────────
            'storefront_topbar_close' => ['type' => 'boolean', 'label' => 'نمایش دکمه بستن نوار بالایی', 'default' => true, 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_search_suggestions_title' => ['type' => 'string', 'label' => 'عنوان جستجوهای پیشنهادی', 'default' => 'جستجوهای پرطرفدار', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_search_suggestions' => [
                'type' => 'repeater',
                'label' => 'جستجوهای پیشنهادی',
                'item_label' => 'جستجو',
                'storage' => 'array',
                'fields' => [
                    'label' => ['type' => 'string', 'label' => 'عبارت جستجو', 'default' => ''],
                    'url' => ['type' => 'link', 'label' => 'آدرس لینک نتایج', 'default' => ''],
                ],
                'default' => [],
                'panel' => 'content',
                'group' => 'هدر فروشگاهی شماره 1',
                'condition' => ['header_skin' => 'storefront_v1'],
            ],
            'storefront_account_label' => ['type' => 'string', 'label' => 'متن دکمه حساب کاربری', 'default' => 'حساب کاربری', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_wishlist_badge' => ['type' => 'string', 'label' => 'عدد نشان علاقه‌مندی‌ها', 'default' => '۱', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_cart_label' => ['type' => 'string', 'label' => 'عنوان سبد خرید', 'default' => 'سبد خرید', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_cart_total' => ['type' => 'string', 'label' => 'مبلغ سبد خرید', 'default' => '۲,۸۵۰,۰۰۰ تومان', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_cart_badge' => ['type' => 'string', 'label' => 'عدد نشان سبد خرید (نمایشی)', 'default' => '۲', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_category_label' => ['type' => 'string', 'label' => 'عنوان دکمه دسته‌بندی کالاها', 'default' => 'دسته‌بندی کالاها', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            'storefront_daily_icon' => ['type' => 'icon', 'label' => 'آیکون دکمه پیشنهاد روز', 'default' => 'gift', 'panel' => 'content', 'group' => 'هدر فروشگاهی شماره 1', 'condition' => ['header_skin' => 'storefront_v1']],
            // ── Corporate V1 Skin Scoped Content (Pars Novin) ─────────────────────
            'corporate_topbar_login_label' => ['type' => 'string', 'label' => 'متن لینک ورود مشتریان', 'default' => 'ورود مشتریان', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_topbar_login_url' => ['type' => 'link', 'label' => 'لینک ورود مشتریان', 'default' => '#', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_lang_active' => ['type' => 'string', 'label' => 'زبان فعال', 'default' => 'FA', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_lang_active_url' => ['type' => 'link', 'label' => 'لینک زبان فعال', 'default' => '#', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_lang_alt' => ['type' => 'string', 'label' => 'زبان دوم', 'default' => 'EN', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_lang_alt_url' => ['type' => 'link', 'label' => 'لینک زبان دوم', 'default' => '#', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_search_title' => ['type' => 'string', 'label' => 'عنوان جستجو', 'default' => 'جستجو در سایت', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_search_suggestions' => [
                'type' => 'repeater',
                'label' => 'چیپ‌های پیشنهادی جستجو',
                'item_label' => 'چیپ',
                'storage' => 'array',
                'fields' => [
                    'label' => ['type' => 'string', 'label' => 'متن', 'default' => ''],
                    'url' => ['type' => 'link', 'label' => 'لینک', 'default' => ''],
                ],
                'default' => [],
                'panel' => 'content',
                'group' => 'هدر شرکتی شماره ۱',
                'condition' => ['header_skin' => 'corporate_v1'],
            ],
            'corporate_drawer_support_title' => ['type' => 'string', 'label' => 'عنوان پشتیبانی دراور موبایل', 'default' => 'پشتیبانی و فروش', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_drawer_support_phone' => ['type' => 'string', 'label' => 'شماره پشتیبانی دراور موبایل', 'default' => '۰۲۱ - ۹۱۰۰ ۹۱۰۰', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],
            'corporate_drawer_support_text' => ['type' => 'string', 'label' => 'متن پشتیبانی دراور موبایل', 'default' => 'شنبه تا پنجشنبه ۸:۰۰ تا ۱۷:۰۰', 'panel' => 'content', 'group' => 'هدر شرکتی شماره ۱', 'condition' => ['header_skin' => 'corporate_v1']],

            // ─── Style: Colors, Spacing & Container ──────────────────────────────────
            'header_skin'        => [
                'type' => 'select',
                'label' => 'پوسته ظاهری هدر',
                // ADR-091: options are built from HeaderStyleCatalog. No
                // static skin list lives here; a purchased/granted style is
                // added by the common grant filter, so the editor, platform
                // preview and tenant marketplace can never drift apart.
                'options' => HeaderStyleCatalog::baseOptions(),
                'option_grants' => HeaderStyleCatalog::optionGrants(),
                'default' => 'default',
                'panel' => 'style',
                'group' => 'رنگ‌ها و کانتینر',
            ],
            'bg_color'           => ['type' => 'color', 'label' => 'رنگ پس‌زمینه', 'default' => '#ffffff', 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],
            'text_color'         => ['type' => 'color', 'label' => 'رنگ متن و لینک‌ها', 'default' => '#111827', 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],
            'min_height'          => ['type' => 'range', 'unit' => 'px', 'label' => 'حداقل ارتفاع هدر', 'default' => 64, 'mobile_default' => 56, 'min' => 40, 'max' => 200, 'step' => 1, 'responsive' => true, 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],
            'padding'             => ['type' => 'spacing', 'label' => 'فاصله داخلی هدر', 'units' => ['px', 'rem'], 'responsive' => true, 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],
            'items_gap'           => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله بین اجزای اصلی', 'default' => '', 'min' => 0, 'max' => 80, 'step' => 1, 'responsive' => true, 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],
            'content_width'       => ['type' => 'select', 'ui' => 'segmented', 'label' => 'عرض محتوای هدر', 'options' => ['boxed' => 'محدود (کادر)', 'full' => 'تمام‌عرض'], 'default' => 'boxed', 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],
            'content_max_width'   => ['type' => 'range', 'unit' => 'px', 'label' => 'حداکثر عرض محتوا', 'default' => 1280, 'min' => 600, 'max' => 2400, 'step' => 10, 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر', 'condition' => ['content_width' => 'boxed']],
            'border_bottom_width' => ['type' => 'range', 'unit' => 'px', 'label' => 'ضخامت خط حاشیه پایین', 'default' => 0, 'min' => 0, 'max' => 10, 'step' => 1, 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],
            'border_bottom_color' => ['type' => 'color', 'label' => 'رنگ خط حاشیه پایین', 'default' => '', 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر', 'condition' => ['border_bottom_width!' => [0, '']]],
            'header_shadow'       => ['type' => 'shadow', 'label' => 'سایه هدر', 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر', 'condition' => ['_preset_slug!' => 'header-glass-nimbus']],
            'header_radius'       => ['type' => 'range', 'unit' => 'px', 'label' => 'گردی گوشه هدر (Radius)', 'default' => 16, 'min' => 0, 'max' => 50, 'step' => 1, 'panel' => 'style', 'group' => 'رنگ‌ها و کانتینر'],

            // ─── Glass Skin Scoped Properties (ADR-091) ────────────────────────
            'ink_color'           => ['type' => 'color', 'label' => 'رنگ جوهر متن و المان‌های شناور (Ink)', 'default' => '#211c48', 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر شیشه‌ای', 'condition' => ['_preset_slug' => 'header-glass-nimbus'], 'required_grant' => HeaderSkinPolicy::GLASS_GRANT],
            'backdrop_blur'       => ['type' => 'range', 'unit' => 'px', 'label' => 'شدت محوشدگی شیشه‌ای (Backdrop blur)', 'default' => 16, 'min' => 0, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر شیشه‌ای', 'condition' => ['_preset_slug' => 'header-glass-nimbus'], 'required_grant' => HeaderSkinPolicy::GLASS_GRANT],
            'glass_bg_opacity'    => ['type' => 'range', 'unit' => '%', 'label' => 'شفافیت پس‌زمینه شیشه‌ای', 'default' => 52, 'min' => 10, 'max' => 100, 'step' => 1, 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر شیشه‌ای', 'condition' => ['_preset_slug' => 'header-glass-nimbus'], 'required_grant' => HeaderSkinPolicy::GLASS_GRANT],
            'glass_floating_top'  => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله شناور هدر از بالا', 'default' => 12, 'min' => 0, 'max' => 100, 'step' => 1, 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر شیشه‌ای', 'condition' => ['_preset_slug' => 'header-glass-nimbus'], 'required_grant' => HeaderSkinPolicy::GLASS_GRANT],
            'glass_shadow'        => ['type' => 'shadow', 'label' => 'سایه هدر شیشه‌ای', 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر شیشه‌ای', 'condition' => ['_preset_slug' => 'header-glass-nimbus'], 'required_grant' => HeaderSkinPolicy::GLASS_GRANT],

            // ─── Sanobar Net Skin Scoped Properties (ADR-091) ────────────────────────
            // Its own blur key keeps the glass `backdrop_blur` control (and its
            // required grant) out of this free skin while still driving the
            // same --sn-blur token.
            'sanobar_blur'        => ['type' => 'range', 'unit' => 'px', 'label' => 'شدت محوشدگی پس‌زمینه هدر سانوبار', 'default' => 16, 'min' => 0, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر سانوبار', 'condition' => ['header_skin' => 'header-sanobar-net']],
            // Shipped Font Awesome-free stacks: Vazirmatn (body, weights
            // 400-800 vendored in both hosts) and Lalezar (brand display).
            // `system` is the operating-system stack, always available.
            'sanobar_brand_font'  => ['type' => 'select', 'label' => 'فونت نام برند (سانوبار)', 'options' => ['lalezar' => 'لاله‌زار (نمایشی برند)', 'vazirmatn' => 'وزیرمتن', 'system' => 'فونت سیستم'], 'default' => 'lalezar', 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر سانوبار', 'condition' => ['header_skin' => 'header-sanobar-net']],
            'sanobar_body_font'   => ['type' => 'select', 'label' => 'فونت متن هدر (سانوبار)', 'options' => ['vazirmatn' => 'وزیرمتن', 'lalezar' => 'لاله‌زار', 'system' => 'فونت سیستم'], 'default' => 'vazirmatn', 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر سانوبار', 'condition' => ['header_skin' => 'header-sanobar-net']],
            // Sanobar Net: independent header-wide transition (not tied to sticky)
            'sanobar_transition_duration' => ['type' => 'number', 'label' => 'مدت ترانزیشن کل هدر (میلی‌ثانیه)', 'default' => 250, 'min' => 0, 'max' => 2000, 'step' => 10, 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر سانوبار', 'condition' => ['header_skin' => 'header-sanobar-net']],
            'sanobar_transition_easing'   => ['type' => 'select', 'label' => 'نوع حرکت ترانزیشن هدر', 'options' => ['ease' => 'ease', 'ease-in' => 'ease-in', 'ease-out' => 'ease-out', 'ease-in-out' => 'ease-in-out', 'linear' => 'linear', 'cubic-bezier(.4,0,.2,1)' => 'cubic-bezier(0.4, 0, 0.2, 1) — Material', 'cubic-bezier(.16,1,.3,1)' => 'cubic-bezier(0.16, 1, 0.3, 1) — Expo'], 'default' => 'ease-in-out', 'panel' => 'style', 'group' => 'تنظیمات اختصاصی هدر سانوبار', 'condition' => ['header_skin' => 'header-sanobar-net']],

            // ─── Curved Skin Scoped Properties (ADR-091) ─────────────────────────────
            'curved_capsule_bg'           => ['type' => 'color', 'label' => 'رنگ پس‌زمینه بال‌های کپسولی اصلی', 'default' => '#FFFFFF', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_medallion_bg'         => ['type' => 'color', 'label' => 'رنگ مدالیون منحنی بیرونی', 'default' => '#FFFFFF', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_inner_circle_bg'      => ['type' => 'color', 'label' => 'رنگ دایره مرکزی داخلی', 'default' => '#F5F5F5', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_ribbon_bg'            => ['type' => 'color', 'label' => 'رنگ نوار منوی پایین', 'default' => '#3060CB', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_ribbon_text_color'    => ['type' => 'color', 'label' => 'رنگ متن لینک‌های نوار منو', 'default' => '#FFFFFF', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_topbar_accent_color'  => ['type' => 'color', 'label' => 'رنگ آیکن‌ها و لینک‌های نوار بالایی', 'default' => '#3060CB', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_topbar_social_bg'     => ['type' => 'color', 'label' => 'پس‌زمینه دایره‌ای شبکه‌های اجتماعی', 'default' => 'rgba(4, 60, 204, 0.13)', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_pill_radius'          => ['type' => 'range', 'unit' => 'px', 'label' => 'میزان گردی گوشه‌های بال‌ها و نوار منو', 'default' => 50, 'min' => 0, 'max' => 80, 'step' => 1, 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_hide_circle_on_scroll'=> ['type' => 'boolean', 'label' => 'مخفی‌سازی دایره مرکزی هنگام اسکرول', 'default' => true, 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_sticky_logo_scale'    => ['type' => 'number', 'label' => 'مقیاس لوگو در حالت چسبان', 'default' => 0.8, 'min' => 0.4, 'max' => 1.0, 'step' => 0.05, 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_circle_bg_image'      => ['type' => 'media', 'label' => 'تصویر پس‌زمینه دایره مرکزی', 'default' => '', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved'], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_circle_overlay_color' => ['type' => 'color', 'label' => 'رنگ لایه روی تصویر دایره (اختیاری)', 'default' => '', 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved', 'curved_circle_bg_image!' => ''], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_circle_overlay_opacity' => ['type' => 'range', 'unit' => '%', 'label' => 'شفافیت لایه روی تصویر دایره', 'default' => 0, 'min' => 0, 'max' => 100, 'step' => 1, 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved', 'curved_circle_bg_image!' => ''], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],
            'curved_circle_show_logo'     => ['type' => 'boolean', 'label' => 'نمایش لوگو روی تصویر دایره', 'default' => true, 'panel' => 'style', 'group' => 'هدر منحنی', 'condition' => ['header_skin' => 'curved', 'curved_circle_bg_image!' => ''], 'required_grant' => HeaderSkinPolicy::CURVED_GRANT],

            // Style: Menu Navigation Typography & Interaction
            'menu_typography'     => ['type' => 'typography', 'label' => 'تایپوگرافی منو', 'responsive' => true, 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'menu_gap'            => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله بین آیتم‌ها', 'default' => '', 'min' => 0, 'max' => 80, 'step' => 1, 'responsive' => true, 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'menu_item_padding_x' => ['type' => 'range', 'unit' => 'px', 'label' => 'پدینگ افقی آیتم', 'default' => '', 'min' => 0, 'max' => 40, 'step' => 1, 'responsive' => true, 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'menu_item_padding_y' => ['type' => 'range', 'unit' => 'px', 'label' => 'پدینگ عمودی آیتم', 'default' => '', 'min' => 0, 'max' => 40, 'step' => 1, 'responsive' => true, 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'menu_color'          => ['type' => 'color', 'label' => 'رنگ متن آیتم', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی ناوبری', 'state_group' => 'menu_text', 'state' => 'normal'],
            'menu_color_hover'    => ['type' => 'color', 'label' => 'رنگ متن آیتم (هاور)', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی ناوبری', 'state_group' => 'menu_text', 'state' => 'hover'],
            'menu_color_active'   => ['type' => 'color', 'label' => 'رنگ متن آیتم فعال', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی ناوبری', 'state_group' => 'menu_text', 'state' => 'active'],
            'menu_bg_hover'       => ['type' => 'color', 'label' => 'رنگ پس‌زمینه آیتم در هاور', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'pointer'             => ['type' => 'select', 'label' => 'افکت اشاره‌گر (Pointer)', 'options' => ['underline' => 'زیرخط', 'overline' => 'روخط', 'double' => 'دوخط', 'framed' => 'قاب', 'background' => 'پس‌زمینه', 'pill' => 'کپسول شیشه‌ای (Pill)', 'text' => 'فقط رنگ متن', 'none' => 'بدون افکت'], 'default' => 'pill', 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'menu_item_radius'    => ['type' => 'range', 'unit' => 'px', 'label' => 'گردی گوشه کپسول', 'default' => 12, 'min' => 0, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'menu_icon_size'      => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازه آیکون منو', 'default' => 18, 'min' => 10, 'max' => 32, 'step' => 1, 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],
            'menu_icon_color'     => ['type' => 'color', 'label' => 'رنگ آیکون منو', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی ناوبری'],

            // Style: Action Buttons & Icons
            'social_icon_size'   => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازه آیکون‌های شبکه‌های اجتماعی', 'default' => 18, 'min' => 14, 'max' => 32, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'action_icon_bg'      => ['type' => 'color', 'label' => 'پس‌زمینه دکمه‌های آیکونی', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'action_icon_bg_hover' => ['type' => 'color', 'label' => 'پس‌زمینه هاور دکمه‌های آیکونی', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'action_icon_border'  => ['type' => 'color', 'label' => 'رنگ قاب دکمه‌های آیکونی', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'action_icon_color'   => ['type' => 'color', 'label' => 'رنگ آیکون‌های اکشن', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'action_icon_radius'  => ['type' => 'range', 'unit' => 'px', 'label' => 'گردی گوشه دکمه‌های آیکونی', 'default' => 8, 'min' => 0, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'wishlist_bg_color'   => ['type' => 'color', 'label' => 'پس‌زمینه کادر علاقه‌مندی‌ها', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'wishlist_icon_color' => ['type' => 'color', 'label' => 'رنگ آیکون علاقه‌مندی‌ها', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'wishlist_icon_size'  => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازه آیکون علاقه‌مندی‌ها', 'default' => 20, 'min' => 14, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی', 'condition' => ['show_wishlist' => true]],
            'account_logged_in_bg'     => ['type' => 'color', 'label' => 'پس‌زمینه حساب کاربری (وارد شده)', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'account_logged_in_color'  => ['type' => 'color', 'label' => 'رنگ آیکون و متن حساب (وارد شده)', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'account_logged_out_bg'    => ['type' => 'color', 'label' => 'پس‌زمینه حساب کاربری (خارج شده)', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'account_logged_out_color' => ['type' => 'color', 'label' => 'رنگ آیکون و متن حساب (خارج شده)', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'cart_active_effect'       => ['type' => 'select', 'label' => 'افکت آیکون سبد خرید (دارای کالا)', 'options' => ['none' => 'بدون افکت (غیرفعال)', 'shake' => 'لرزش توجه (Shake)', 'swing' => 'تاب‌خوردن زنگوله‌ای (Swing)', 'bounce' => 'جهش نرم (Bounce)', 'pulse' => 'تپش نرم (Pulse)', 'heartbeat' => 'ضربان توجه (Heartbeat)', 'glow' => 'درخشش چشمک‌زن آیکون (Glow)'], 'default' => 'shake', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'cart_active_bg'           => ['type' => 'color', 'label' => 'پس‌زمینه سبد خرید (دارای کالا)', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'cart_active_border_color' => ['type' => 'color', 'label' => 'رنگ قاب سبد خرید (دارای کالا)', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'cart_active_color'        => ['type' => 'color', 'label' => 'رنگ آیکون و متن سبد (دارای کالا)', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'header_icons_animation'   => ['type' => 'select', 'label' => 'انیمیشن آیکون‌های اکشن هدر', 'options' => ['none' => 'بدون انیمیشن', 'rotate_pop' => 'چرخش و جهش (Rotate & Pop 360°)', 'pulse' => 'پالس (Pulse)', 'float' => 'شناور (Float)', 'bounce' => 'پرش (Bounce)', 'spin' => 'چرخش مداوم (Spin)'], 'default' => 'none', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'phone_glow_enabled'  => ['type' => 'boolean', 'label' => 'افکت نورانی شماره تلفن', 'default' => false, 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی'],
            'phone_glow_color'    => ['type' => 'color', 'label' => 'رنگ افکت نورانی تلفن', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی', 'condition' => ['phone_glow_enabled' => true]],
            // Sanobar Net only: the phone number's own surface + transition,
            // fully independent from the CTA controls above.
            'phone_color'             => ['type' => 'color', 'label' => 'رنگ شماره تماس', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی', 'condition' => ['header_skin' => 'header-sanobar-net', 'phone!' => '']],
            'phone_hover_color'       => ['type' => 'color', 'label' => 'رنگ شماره تماس در هاور', 'default' => '', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی', 'condition' => ['header_skin' => 'header-sanobar-net', 'phone!' => '']],
            'phone_transition_duration' => ['type' => 'number', 'label' => 'مدت ترانزیشن شماره تماس (میلی‌ثانیه)', 'default' => 250, 'min' => 0, 'max' => 2000, 'step' => 10, 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی', 'condition' => ['header_skin' => 'header-sanobar-net', 'phone!' => '']],
            'phone_transition_easing'   => ['type' => 'select', 'label' => 'نوع حرکت شماره تماس', 'options' => ['ease' => 'ease', 'ease-in' => 'ease-in', 'ease-out' => 'ease-out', 'ease-in-out' => 'ease-in-out', 'linear' => 'linear', 'cubic-bezier(.4,0,.2,1)' => 'cubic-bezier(0.4, 0, 0.2, 1) — Material', 'cubic-bezier(.16,1,.3,1)' => 'cubic-bezier(0.16, 1, 0.3, 1) — Expo'], 'default' => 'ease-in-out', 'panel' => 'style', 'group' => 'دکمه‌های اکشن و آیکونی', 'condition' => ['header_skin' => 'header-sanobar-net', 'phone!' => '']],

            // Style: Mobile Menu Dimensions & Styling (ADR-082)
            'mobile_drawer_width' => ['type' => 'range', 'unit' => 'px', 'label' => 'عرض کشوی منوی موبایل', 'default' => 320, 'min' => 240, 'max' => 600, 'step' => 10, 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'mobile_drawer_height'=> ['type' => 'range', 'unit' => 'vh', 'label' => 'حداکثر ارتفاع منوی موبایل', 'default' => 100, 'min' => 40, 'max' => 100, 'step' => 5, 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'drawer_width'        => ['type' => 'range', 'units' => ['px', '%'], 'unit' => 'px', 'unit_limits' => ['%' => ['min' => 40, 'max' => 100]], 'label' => 'عرض کشو (خالی = خودکار)', 'default' => '', 'min' => 200, 'max' => 600, 'step' => 1, 'panel' => 'style', 'group' => 'استایل منوی موبایل', 'condition' => ['drawer_style' => 'side']],
            'drawer_bg'           => ['type' => 'color', 'label' => 'رنگ پس‌زمینهٔ منوی بازشو', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'drawer_text'         => ['type' => 'color', 'label' => 'رنگ متن منوی بازشو', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'drawer_divider_color'=> ['type' => 'color', 'label' => 'رنگ خط جداکنندهٔ آیتم‌ها', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'drawer_overlay_color'=> ['type' => 'color', 'label' => 'رنگ پوشش پشت منو', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'burger_color'        => ['type' => 'color', 'label' => 'رنگ دکمهٔ همبرگری', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'burger_size'         => ['type' => 'range', 'unit' => 'px', 'label' => 'اندازهٔ آیکون همبرگری (خالی = پیش‌فرض)', 'default' => '', 'min' => 14, 'max' => 40, 'step' => 1, 'panel' => 'style', 'group' => 'استایل منوی موبایل'],
            'mobile_glow_enabled'=> ['type' => 'boolean', 'label' => 'افکت نورانی مستقل دکمه موبایل', 'default' => false, 'panel' => 'style', 'group' => 'استایل منوی موبایل', 'condition' => ['drawer_action_text!' => '']],
            'mobile_glow_color'  => ['type' => 'color', 'label' => 'رنگ افکت نورانی دکمه موبایل', 'default' => '', 'panel' => 'style', 'group' => 'استایل منوی موبایل', 'condition' => ['mobile_glow_enabled' => true]],

            // ─── Advanced: Sticky, Responsive & Mobile ───────────────────────────────
            'sticky'                => ['type' => 'boolean', 'label' => 'چسبان به بالا (Sticky)', 'default' => true, 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول'],
            'sticky_hide_on_scroll' => ['type' => 'boolean', 'label' => 'هوشمند: پنهان در اسکرول پایین، آشکار در اسکرول بالا', 'default' => false, 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول', 'condition' => ['sticky' => true]],
            'sticky_devices'        => ['type' => 'select', 'label' => 'چسبان در دستگاه‌های', 'options' => ['all' => 'همه دستگاه‌ها', 'desktop_tablet' => 'دسکتاپ و تبلت', 'desktop' => 'فقط دسکتاپ'], 'default' => 'all', 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول', 'condition' => ['sticky' => true]],
            'sticky_offset'         => ['type' => 'range', 'unit' => 'px', 'label' => 'فاصله از بالای صفحه هنگام چسبیدن', 'default' => 12, 'min' => 0, 'max' => 300, 'step' => 1, 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول', 'condition' => ['sticky' => true]],
            'scroll_threshold'      => ['type' => 'range', 'unit' => 'px', 'label' => 'میزان اسکرول تا تغییر حالت', 'default' => 8, 'min' => 0, 'max' => 600, 'step' => 1, 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول', 'condition' => ['sticky' => true]],
            // Legacy shrink switch: kept so pre-existing presets keep rendering.
            // New work uses shrink_on_scroll below; the renderer treats either
            // explicit false as `noshrink`.
            'sticky_shrink'         => ['type' => 'boolean', 'label' => 'کوچک‌شدن هدر هنگام اسکرول (قدیمی)', 'default' => false, 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول', 'condition' => ['sticky' => true]],
            'z_index'               => ['type' => 'number', 'label' => 'ترتیب لایه (z-index)', 'default' => 900, 'min' => 1, 'max' => 9999, 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول', 'condition' => ['sticky' => true]],
            'transparent_over_hero' => ['type' => 'boolean', 'label' => 'شفاف روی بنر بالای صفحه', 'default' => false, 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول'],
            'transparent_text_color' => ['type' => 'color', 'label' => 'رنگ متن روی پس‌زمینه شفاف', 'default' => '', 'panel' => 'advanced', 'group' => 'هدر چسبان و اسکرول', 'condition' => ['transparent_over_hero' => true]],

            // ─── Advanced: Transitions & Scroll Motion (ADR-091) ──────────────
            // One consolidated section for the shrink behaviour, its geometry
            // and the duration/easing every header transition shares. Every
            // value is read by HeaderStyleVars::forHeader() and consumed by
            // theme-runtime-header.css / theme-runtime-blocks.css; nothing is
            // hardcoded per header. The initial height is the existing
            // `min_height` field (--tb-hdr-min-h), so there is one control per
            // variable, not two writing the same property.
            'shrink_on_scroll'      => ['type' => 'boolean', 'label' => 'فعال‌سازی کوچک‌شدن هدر هنگام اسکرول (Shrink on Scroll)', 'default' => false, 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true]],
            'shrink_height'         => ['type' => 'range', 'unit' => 'px', 'label' => 'ارتفاع هدر پس از اسکرول (Shrink Height)', 'default' => 56, 'min' => 32, 'max' => 160, 'step' => 1, 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true, 'shrink_on_scroll' => true]],
            'shrink_logo_scale'     => ['type' => 'range', 'unit' => '%', 'label' => 'مقیاس لوگو پس از اسکرول (Shrink Logo Scale)', 'default' => 80, 'min' => 30, 'max' => 100, 'step' => 1, 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true, 'shrink_on_scroll' => true]],
            // Stored in milliseconds; `number` because the shared Inspector
            // unit vocabulary has no `ms` unit and the label carries it.
            'transition_duration'   => ['type' => 'number', 'label' => 'مدت ترانزیشن (میلی‌ثانیه)', 'default' => 300, 'min' => 0, 'max' => 2000, 'step' => 10, 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true]],
            'transition_easing'     => ['type' => 'select', 'label' => 'نوع حرکت (Transition Easing)', 'options' => ['ease' => 'ease', 'ease-in' => 'ease-in', 'ease-out' => 'ease-out', 'ease-in-out' => 'ease-in-out', 'linear' => 'linear', 'cubic-bezier(.4,0,.2,1)' => 'cubic-bezier(0.4, 0, 0.2, 1) — Material', 'cubic-bezier(.16,1,.3,1)' => 'cubic-bezier(0.16, 1, 0.3, 1) — Expo'], 'default' => 'ease-in-out', 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true]],
            'scrolled_bg_color'     => ['type' => 'color', 'label' => 'رنگ پس‌زمینه پس از اسکرول', 'default' => '', 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true]],
            'scrolled_text_color'   => ['type' => 'color', 'label' => 'رنگ متن پس از اسکرول', 'default' => '', 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true]],
            'scrolled_box_shadow'   => ['type' => 'shadow', 'label' => 'سایه پس از اسکرول', 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['sticky' => true]],
            'scroll_progress_enabled' => ['type' => 'boolean', 'label' => 'نمایش نوار پیشرفت اسکرول', 'default' => false, 'panel' => 'advanced', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)'],
            'scroll_progress_color'   => ['type' => 'color', 'label' => 'رنگ نوار پیشرفت اسکرول', 'default' => '', 'panel' => 'style', 'group' => 'ترانزیشن و رفتار اسکرول (Transitions & Scroll Motion)', 'condition' => ['scroll_progress_enabled' => true]],

            // Advanced: Mobile Menu (Drawer / Popover)
            'burger_breakpoint'     => ['type' => 'select', 'label' => 'نمایش منوی همبرگری', 'options' => ['mobile' => 'موبایل (کمتر از ۷۶۸ پیکسل)', 'tablet' => 'تبلت و موبایل (کمتر از ۱۰۲۴ پیکسل)', 'always' => 'همیشه', 'never' => 'هرگز'], 'default' => 'mobile', 'panel' => 'advanced', 'group' => 'منوی موبایل'],
            'drawer_style'          => ['type' => 'select', 'ui' => 'segmented', 'label' => 'سبک منوی موبایل', 'options' => ['popover' => 'پنجره شیشه‌ای (Popover)', 'side' => 'کشوی کناری', 'full' => 'تمام‌صفحه', 'dropdown' => 'زیر هدر'], 'default' => 'popover', 'panel' => 'advanced', 'group' => 'منوی موبایل', 'condition' => ['burger_breakpoint!' => 'never']],
            'drawer_side'           => ['type' => 'select', 'ui' => 'segmented', 'label' => 'جهت بازشدن کشو', 'options' => ['start' => 'راست', 'end' => 'چپ'], 'default' => 'start', 'panel' => 'advanced', 'group' => 'منوی موبایل', 'condition' => ['burger_breakpoint!' => 'never', 'drawer_style' => 'side']],
            'compact_below'         => ['type' => 'select', 'label' => 'حالت فشردهٔ دسکتاپ (برای منوهای پرآیتم)', 'options' => ['off' => 'خاموش', '1280' => 'از ۱۰۲۴ تا ۱۲۷۹ پیکسل'], 'default' => 'off', 'panel' => 'advanced', 'group' => 'حالت فشردهٔ دسکتاپ'],

            // Mega menu style
            'mega_layout'           => ['type' => 'select', 'label' => 'چیدمان پنل مگامنو', 'options' => ['full' => 'نوار تمام‌عرض', 'card' => 'کارت شناور'], 'default' => 'full', 'panel' => 'style', 'group' => 'مگامنو'],
            'mega_icon_style'       => ['type' => 'select', 'label' => 'سبک آیکون آیتم‌های مگامنو', 'options' => ['bare' => 'ساده (بدون کادر)', 'boxed' => 'کادر رنگی (Boxed)'], 'default' => 'bare', 'panel' => 'style', 'group' => 'مگامنو'],

            // Advanced: Order & A11y
            'header_order'          => ['type' => 'array', 'label' => 'ترتیب اجزای هدر', 'default' => ['burger', 'logo', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'category', 'menu', 'cta2', 'cta', 'topbar_msgs', 'topbar_social'], 'panel' => 'advanced', 'group' => 'چیدمان'],
            'header_order_tablet'   => ['type' => 'array', 'label' => 'ترتیب اجزای هدر (تبلت)', 'default' => null, 'group' => 'چیدمان', 'hidden' => true],
            'header_order_mobile'   => ['type' => 'array', 'label' => 'ترتیب اجزای هدر (موبایل)', 'default' => null, 'group' => 'چیدمان', 'hidden' => true],
            'header_rows'           => ['type' => 'array', 'label' => 'چیدمان سطرهای هدر', 'default' => ['row1' => ['topbar_msgs', 'topbar_social'], 'row2' => ['burger', 'logo', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle'], 'row3' => ['category', 'menu', 'cta2', 'cta']], 'group' => 'چیدمان', 'hidden' => true],
            'header_rows_tablet'    => ['type' => 'array', 'label' => 'چیدمان سطرهای هدر (تبلت)', 'default' => null, 'group' => 'چیدمان', 'hidden' => true],
            'header_rows_mobile'    => ['type' => 'array', 'label' => 'چیدمان سطرهای هدر (موبایل)', 'default' => null, 'group' => 'چیدمان', 'hidden' => true],
            'menu_aria_label'       => ['type' => 'string', 'label' => 'نام منو برای صفحه‌خوان', 'default' => 'منوی اصلی', 'panel' => 'advanced', 'group' => 'دسترس‌پذیری'],
            'direction'             => ['type' => 'select', 'ui' => 'segmented', 'label' => 'جهت چیدمان', 'options' => ['rtl' => 'راست‌به‌چپ (RTL)', 'ltr' => 'چپ‌به‌راست (LTR)'], 'default' => 'rtl', 'panel' => 'advanced', 'group' => 'دسترس‌پذیری'],

            // ─── Advanced: authored CSS (ADR-091 skin-scoped isolation) ───────
            // The importer keeps the source stylesheet here instead of
            // dropping it. BlockRenderer scopes every selector under this
            // header's #id and strips page-level selectors, so one imported
            // header can never restyle another header or block. Editable in
            // the Canvas inspector like any other field.
            'custom_css'            => ['type' => 'textarea', 'label' => 'CSS سفارشی (فقط همین هدر)', 'default' => '', 'panel' => 'advanced', 'group' => 'کد سفارشی (Custom CSS)'],
            'custom_render_mode'    => ['type' => 'select', 'label' => 'حالت رندر سفارشی', 'options' => ['canonical' => 'رندر استاندارد Canvas', 'full_fidelity' => 'رندر کامل سفارشی (۱۰۰٪ وفاداری)'], 'default' => 'canonical', 'panel' => 'advanced', 'group' => 'کد سفارشی (Custom CSS)'],
            'custom_html'           => ['type' => 'textarea', 'label' => 'HTML کامل سفارشی', 'default' => '', 'panel' => 'advanced', 'group' => 'کد سفارشی (Custom CSS)', 'condition' => ['custom_render_mode' => 'full_fidelity']],
            'custom_js'             => ['type' => 'textarea', 'label' => 'JS ایزوله سفارشی', 'default' => '', 'panel' => 'advanced', 'group' => 'کد سفارشی (Custom CSS)', 'condition' => ['custom_render_mode' => 'full_fidelity']],
            'custom_css_vars'       => ['type' => 'array', 'label' => 'متغیرهای CSS استخراج‌شده', 'default' => [], 'panel' => 'advanced', 'group' => 'کد سفارشی (Custom CSS)', 'hidden' => true],
            'custom_links'          => ['type' => 'array', 'label' => 'لینک‌های استخراج‌شده', 'default' => [], 'panel' => 'advanced', 'group' => 'کد سفارشی (Custom CSS)', 'hidden' => true],
            'custom_texts'          => ['type' => 'array', 'label' => 'متن‌های استخراج‌شده', 'default' => [], 'panel' => 'advanced', 'group' => 'کد سفارشی (Custom CSS)', 'hidden' => true],
            // Prism TV (header-prism-tv) isolated controls — never leak into other headers (ADR-091)
            'prism_avatar_text'         => ['type' => 'string', 'label' => 'متن آواتار (Prism TV)', 'default' => 'SR', 'panel' => 'content', 'group' => 'امکانات اختصاصی Prism TV', 'condition' => ['_preset_slug' => 'header-prism-tv']],
            'prism_accent_color'        => ['type' => 'color', 'label' => 'رنگ تاکیدی (Prism TV)', 'default' => '#6aa8ff', 'panel' => 'style', 'group' => 'استایل اختصاصی Prism TV', 'condition' => ['_preset_slug' => 'header-prism-tv']],
            'prism_surface_color'       => ['type' => 'color', 'label' => 'رنگ سطح پنل (Prism TV)', 'default' => '#101728', 'panel' => 'style', 'group' => 'استایل اختصاصی Prism TV', 'condition' => ['_preset_slug' => 'header-prism-tv']],
            'prism_line_color'          => ['type' => 'color', 'label' => 'رنگ حاشیه و خطوط (Prism TV)', 'default' => '#223052', 'panel' => 'style', 'group' => 'استایل اختصاصی Prism TV', 'condition' => ['_preset_slug' => 'header-prism-tv']],
            'prism_blur'                => ['type' => 'range', 'label' => 'تاری شیشه‌ای پنل (Prism TV)', 'unit' => 'px', 'min' => 0, 'max' => 40, 'default' => 16, 'panel' => 'style', 'group' => 'استایل اختصاصی Prism TV', 'condition' => ['_preset_slug' => 'header-prism-tv']],
            'prism_panel_transition_ms' => ['type' => 'number', 'label' => 'سرعت بازشدن پنل (ms)', 'min' => 0, 'max' => 1500, 'default' => 280, 'panel' => 'advanced', 'group' => 'تنظیمات اختصاصی Prism TV', 'condition' => ['_preset_slug' => 'header-prism-tv']],
            'asset_version'         => ['type' => 'string', 'label' => 'نسخه هدر', 'default' => '1.2.0', 'panel' => 'advanced', 'group' => 'پیشرفته', 'hidden' => true],
            '_preset_slug'          => ['type' => 'string', 'label' => 'شناسه preset هدر', 'default' => '', 'group' => 'پیشرفته', 'hidden' => true],

            // Legacy camelCase Aliases for 100% Backwards Compatibility
            'bgColor'               => ['type' => 'color', 'label' => 'رنگ پس‌زمینه (قدیمی)', 'default' => '#ffffff', 'group' => 'پیشرفته', 'hidden' => true],
            'textColor'             => ['type' => 'color', 'label' => 'رنگ متن (قدیمی)', 'default' => '#111827', 'group' => 'پیشرفته', 'hidden' => true],
            'ctaColor'              => ['type' => 'color', 'label' => 'رنگ دکمه (قدیمی)', 'default' => '#e20c35', 'group' => 'پیشرفته', 'hidden' => true],
            'brandName'             => ['type' => 'string', 'label' => 'نام برند (قدیمی)', 'default' => '', 'group' => 'پیشرفته', 'hidden' => true],
            'logoUrl'               => ['type' => 'link', 'label' => 'لوگو / خانه (قدیمی)', 'default' => '/', 'group' => 'پیشرفته', 'hidden' => true],
            'menuItems'             => ['type' => 'repeater', 'label' => 'آیتم‌های منو (قدیمی)', 'fields' => ['label' => ['type' => 'string', 'label' => 'عنوان'], 'url' => ['type' => 'link', 'label' => 'آدرس']], 'default' => [], 'group' => 'پیشرفته', 'hidden' => true],
        ];

        return $entitlements !== null
            ? self::filterSchemaForEntitlements($schema, $entitlements)
            : $schema;
    }

    /**
     * Filter header schema fields and `header_skin` options by site entitlements.
     *
     * @param  array<string, array<string, mixed>>  $schema
     * @return array<string, array<string, mixed>>
     */
    public static function filterSchemaForEntitlements(
        array $schema,
        ?SiteAssetEntitlements $entitlements = null,
        array $props = [],
    ): array {
        $filtered = [];
        foreach ($schema as $key => $field) {
            if (! is_array($field)) {
                $filtered[$key] = $field;
                continue;
            }
            if (isset($field['required_grant'])
                && (! is_string($field['required_grant']) || $entitlements?->hasGrant($field['required_grant']) !== true)
            ) {
                continue;
            }
            if ($key === 'header_skin' || (isset($field['option_grants']) && is_array($field['option_grants']))) {
                $options = is_array($field['options'] ?? null) ? $field['options'] : [];
                $optionGrants = is_array($field['option_grants'] ?? null) ? $field['option_grants'] : [];
                $field['options'] = HeaderSkinPolicy::filterHeaderSkinOptions($options, $optionGrants, $entitlements, $props);
                unset($field['option_grants']);
            }
            $filtered[$key] = $field;
        }

        return $filtered;
    }

    /**
     * @return array<string, string>
     */
    public static function allowedSkinOptions(?SiteAssetEntitlements $entitlements = null, array $props = []): array
    {
        $skinField = self::schema()['header_skin'] ?? [];

        return HeaderSkinPolicy::filterHeaderSkinOptions(
            is_array($skinField['options'] ?? null) ? $skinField['options'] : [],
            is_array($skinField['option_grants'] ?? null) ? $skinField['option_grants'] : [],
            $entitlements,
            $props
        );
    }

    /**
     * Default properties tailored to each visual skin.
     *
     * @param string $skin
     * @return array<string, mixed>
     */
    public static function defaultProps(string $skin = 'nav_header'): array
    {
        $base = [
            'header_skin' => 'default',
            'asset_version' => '1.3.0',
            'logo_text' => 'برند شما',
            'logo_url' => '/',
            'logo_badge_symbol' => '◆',
            'menu_source' => 'custom_links',
            'selected_menu_id' => 'primary',
            'selected_page_ids' => [],
            'nav_links' => [
                ['label' => 'صفحه اصلی', 'url' => '/', 'icon' => 'home'],
                ['label' => 'محصولات', 'url' => '/shop', 'icon' => 'shopping-bag'],
                ['label' => 'تعرفه‌ها', 'url' => '/pricing', 'icon' => 'tag'],
                ['label' => 'وبلاگ', 'url' => '/blog', 'icon' => 'book-open'],
                ['label' => 'تماس با ما', 'url' => '/contact', 'icon' => 'phone'],
            ],
            'sticky' => true,
            'burger_breakpoint' => 'mobile',
            'cta_text' => 'شروع کنید',
            'cta_url' => '/contact',
            'ctaUrl' => '/contact',
            'ctaLabel' => 'شروع کنید',
            'ctaColor' => '#4f46e5',
            'cta2_text' => 'ورود',
            'cta2_url' => '/login',
            'show_search' => false,
            'show_cart' => false,
            'show_account' => false,
            'topbar_align' => 'center',
            'topbar_padding_start' => 0,
            'topbar_padding_end' => 0,
            'topbar_items_gap' => 16,
            'topbar_msgs_offset' => 0,
            'topbar_social_offset' => 0,
            'topbar_social_align' => 'inline',
            'wishlist_bg_color' => '',
            'wishlist_icon_color' => '',
            'account_logged_in_bg' => '',
            'account_logged_in_color' => '',
            'account_logged_out_bg' => '',
            'account_logged_out_color' => '',
            'cart_active_effect' => 'shake',
            'cart_active_bg' => '',
            'cart_active_border_color' => '',
            'cart_active_color' => '',
            'cta_glow_enabled' => false,
            'cta_glow_color' => '',
            'phone_glow_enabled' => false,
            'phone_glow_color' => '',
            // ADR-091: the CTA's own visual surface. '' means "stylesheet
            // default", so an un-styled header emits no --tb-hdr-cta-* value.
            'cta_bg_color' => '',
            'cta_color_start' => '',
            'cta_color_end' => '',
            'cta_text_color' => '',
            'cta_hover_bg_color' => '',
            'cta_hover_text_color' => '',
            'cta_border_color' => '',
            'cta_border_width' => '',
            'cta_radius' => '',
            'cta_padding_x' => '',
            'cta_padding_y' => '',
            'cta_margin_top' => '',
            'cta_margin_bottom' => '',
            'cta_margin_start' => '',
            'cta_margin_end' => '',
            'header_order' => ['burger', 'logo', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'category', 'menu', 'cta2', 'cta', 'topbar_msgs', 'topbar_social'],
            'header_rows' => [
                'row1' => ['topbar_msgs', 'topbar_social'],
                'row2' => ['burger', 'logo', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle'],
                'row3' => ['category', 'menu', 'cta2', 'cta'],
            ],
        ];

        if ($skin === 'header_glass_nimbus' || $skin === 'glass_nimbus') {
            return array_merge($base, [
                '_preset_slug' => HeaderSkinPolicy::GLASS_PRESET,
                'header_skin' => 'glass_nimbus',
                'bg_color' => 'rgba(255, 255, 255, 0.52)',
                'text_color' => '#211c48',
                'ink_color' => '#211c48',
                'cta_style' => 'gradient',
                'cta_color_start' => '#e20c35',
                'cta_color_end' => '#c4008d',
                'cta2_style' => 'subtle',
                'pointer' => 'pill',
                'backdrop_blur' => 16,
                'glass_bg_opacity' => 52,
                'glass_floating_top' => 12,
                'drawer_style' => 'popover',
                'sticky_offset' => 12,
                'header_radius' => 16,
            ]);
        }

        if ($skin === 'header_modern_v1' || $skin === 'modern') {
            return array_merge($base, [
                'header_skin' => 'modern',
                'bg_color' => '#ffffff',
                'text_color' => '#172033',
                'cta_style' => 'primary',
                'cta_color_start' => '#4f46e5',
                'cta_color_end' => '#4f46e5',
                'pointer' => 'underline',
                'backdrop_blur' => 0,
                'drawer_style' => 'side',
                'sticky_offset' => 0,
            ]);
        }

        if ($skin === 'header_curved' || $skin === 'curved' || $skin === 'header-curved') {
            return array_merge($base, [
                '_preset_slug' => HeaderSkinPolicy::CURVED_PRESET,
                'header_skin' => 'curved',
                'bg_color' => 'transparent',
                'text_color' => '#1e293b',
                'topbar_enable' => true,
                'topbar_hide_mobile' => true,
                'topbar_social_links' => true,
                'show_social_topbar' => true,
                'show_social_main' => false,
                'topbar_links' => [
                    ['label' => 'فروشگاه', 'url' => '/shop'],
                    ['label' => 'پیگیری سفارش', 'url' => '/track-order'],
                    ['label' => 'وبلاگ', 'url' => '/blog'],
                    ['label' => 'تماس با ما', 'url' => '/contact'],
                ],
                'social_links' => [
                    ['network' => 'instagram', 'url' => 'https://instagram.com/example', 'label' => 'اینستاگرام'],
                    ['network' => 'telegram', 'url' => 'https://t.me/example', 'label' => 'تلگرام'],
                    ['network' => 'eitaa', 'url' => 'https://eitaa.com/example', 'label' => 'ایتا'],
                ],
                'social_icon_size' => 24,
                'nav_links' => [
                    ['label' => 'صفحه اصلی', 'url' => '/', 'icon' => 'home'],
                    ['label' => 'محصولات', 'url' => '/shop', 'icon' => 'shopping-bag'],
                    ['label' => 'تخفیف‌ها', 'url' => '/offers', 'icon' => 'tag'],
                    ['label' => 'پیگیری سفارش', 'url' => '/track-order', 'icon' => 'package'],
                    ['label' => 'وبلاگ', 'url' => '/blog', 'icon' => 'book-open'],
                    ['label' => 'تماس با ما', 'url' => '/contact', 'icon' => 'phone'],
                ],
                'show_search' => true,
                'search_mode' => 'icon',
                'search_placeholder' => 'جستجو کردن...',
                'show_cart' => true,
                'show_account' => true,
                'show_login_btn' => true,
                'cta_text' => '',
                'cta2_text' => 'ورود / ثبت نام',
                'cta2_url' => '/login',
                'burger_breakpoint' => 'tablet',
                'drawer_style' => 'side',
                'drawer_side' => 'start',
                'sticky' => true,
                'sticky_offset' => 0,
                'curved_capsule_bg' => '#FFFFFF',
                'curved_medallion_bg' => '#FFFFFF',
                'curved_inner_circle_bg' => '#F5F5F5',
                'curved_ribbon_bg' => '#3060CB',
                'curved_ribbon_text_color' => '#FFFFFF',
                'curved_topbar_accent_color' => '#3060CB',
                'curved_topbar_social_bg' => 'rgba(4, 60, 204, 0.13)',
                'curved_pill_radius' => 50,
                'curved_hide_circle_on_scroll' => true,
                'curved_sticky_logo_scale' => 0.8,
                'curved_circle_bg_image' => '',
                'curved_circle_overlay_color' => '',
                'curved_circle_overlay_opacity' => 0,
                'curved_circle_show_logo' => true,
                'curved_show_badge' => true,
                'curved_badge_text' => 'ارسال روز',
                'curved_badge_icon' => 'delivery-scooter',
                'curved_badge_url' => '',
            ]);
        }

        if (in_array($skin, ['header-salimi-mega', 'salimi_mega', 'salimi-mega', 'header_salimi_mega', 'salimi'], true)) {
            return array_merge($base, self::salimiDefaults());
        }

        if (in_array($skin, ['header-sanobar-net', 'sanobar_net', 'sanobar-net', 'header_sanobar_net', 'sanobar'], true)) {            // The unified Sanobar Net header on the canonical base
            // (`nav_header` + `header_skin=header-sanobar-net`): concrete
            // palette, complete factory content (brand, topbar, mega-menu
            // navigation, actions) and the skin's CSS/design tokens. This
            // is the single factory source both hosts render from — the
            // SaaS preset asset delegates here so Live Studio, Canvas and
            // the customer site can never drift apart. Content keys below
            // are factory defaults for a NEW header only; HeaderStyleCatalog
            // still protects them when a style is applied to an existing
            // customer-authored header.
            return array_merge($base, [
                '_preset_slug' => 'header-sanobar-net',
                'header_skin' => 'header-sanobar-net',
                'use_mega_shell' => true,
                // Surface palette (tokens in sanobar-net-header.css).
                'bg_color' => '#FFFDF8',
                'text_color' => '#10213F',
                'topbar_enable' => true,
                'topbar_bg' => '',
                'topbar_color' => '#ffffff',
                'topbar_badge' => 'پیشنهاد ویژه',
                'topbar_text' => 'دو ماه استفاده رایگان با خرید اشتراک سالانه',
                'topbar_end_text' => 'مشاهده شرایط ←',
                'topbar_end_url' => '/pricing',
                'topbar_links' => [],
                'topbar_gradient_start' => '#0c1931',
                'topbar_gradient_end' => '#166a74',
                'logo_text' => 'صنوبر نت',
                'logo_tagline' => 'نرم‌افزار مدیریت کسب‌وکار',
                'logo_tagline_color' => '#166a74',
                'logo_height' => 52,
                'logo_height_tablet' => 48,
                'logo_height_mobile' => 45,
                'menu_source' => 'custom_links',
                'menu_align' => 'center',
                'nav_links' => self::sanobarNavLinks(),
                'custom_css_vars' => self::sanobarCssVars(),
                'menu_color' => '#263751',
                'menu_color_hover' => '#166a74',
                'menu_color_active' => '#166a74',
                'menu_bg_hover' => 'rgba(22, 106, 116, 0.08)',
                'cta_style' => 'gradient',
                'cta_color_start' => '#173052',
                'cta_color_end' => '#166a74',
                'cta_text' => 'شروع رایگان',
                'cta_url' => '/signup',
                'ctaUrl' => '/signup',
                'ctaLabel' => 'شروع رایگان',
                'cta2_text' => 'ورود',
                'cta2_url' => '/login',
                'cta2_style' => 'outline',
                'show_search' => true,
                'show_cart' => true,
                'show_account' => true,
                'show_login_btn' => true,
                'show_social_topbar' => true,
                'show_social_main' => false,
                'social_links' => [
                    ['network' => 'instagram', 'url' => 'https://instagram.com/example', 'label' => 'اینستاگرام'],
                    ['network' => 'telegram', 'url' => 'https://t.me/example', 'label' => 'تلگرام'],
                    ['network' => 'whatsapp', 'url' => 'https://wa.me/example', 'label' => 'واتس‌اپ'],
                ],
                'sanobar_brand_font' => 'lalezar',
                'sanobar_body_font' => 'vazirmatn',
                'cta_transition_duration' => 250,
                'cta_transition_easing' => 'ease-in-out',
                'phone_transition_duration' => 250,
                'phone_transition_easing' => 'ease-in-out',
                'search_mode' => 'icon',
                'search_placeholder' => 'جستجو در محصولات…',
                'pointer' => 'pill',
                'menu_item_radius' => 11,
                'backdrop_blur' => 16,
                'sanobar_blur' => 16,
                'sticky' => true,
                'sticky_offset' => 0,
                'drawer_style' => 'side',
                'drawer_side' => 'start',
                'burger_breakpoint' => 'tablet',
            ]);
        }

        if (in_array($skin, ['storefront_v1', 'storefront-v1', 'header-storefront-v1', 'header_storefront_v1'], true)) {
            return array_merge($base, self::storefrontDefaults());
        }
        if (in_array($skin, ['corporate_v1', 'corporate-v1', 'header-corporate-v1', 'header_corporate_v1'], true)) {
            return array_merge($base, self::corporateDefaults());
        }

        // nav_header default
        return array_merge($base, [
            'bg_color' => '#ffffff',
            'text_color' => '#111827',
            'cta_style' => 'primary',
            'cta2_style' => 'outline',
            'pointer' => 'underline',
            'drawer_style' => 'side',
            'drawer_side' => 'start',
            'sticky_offset' => 0,
            'search_mode' => 'input',
        ]);
    }

    /**
     * ADR-091: Complete canonical base defaults across 100% of SharedHeaderSchema
     * controls for studio editing and converted assets, keeping skin-gated fields
     * isolated to their owning skin.
     *
     * @return array<string, mixed>
     */
    public static function fullDefaultProps(string $skin = 'nav_header'): array
    {
        $resolvedSkin = match ($skin) {
            'header_glass_nimbus', 'glass_nimbus' => 'glass_nimbus',
            'header_modern_v1', 'modern' => 'modern',
            'header_curved', 'curved', 'header-curved' => 'curved',
            'header-salimi-mega', 'salimi_mega', 'salimi-mega', 'header_salimi_mega', 'salimi' => 'header-salimi-mega',
            'header-sanobar-net', 'sanobar_net', 'sanobar-net', 'header_sanobar_net', 'sanobar' => 'header-sanobar-net',
            'storefront_v1', 'storefront-v1', 'header-storefront-v1', 'header_storefront_v1' => 'storefront_v1',
            'corporate_v1', 'corporate-v1', 'header-corporate-v1', 'header_corporate_v1' => 'corporate_v1',
            default => 'default',
        };

        $full = [];
        foreach (self::schema() as $key => $field) {
            if (!is_array($field) || !empty($field['hidden']) || !empty($field['theme_scope'])) {
                continue;
            }
            // Skin-scoped controls are only part of that skin's base defaults.
            // Without this, a base/default header would inherit sanobar_blur
            // (or another skin's scoped controls) from the full schema sweep.
            $conditionSkin = $field['condition']['header_skin'] ?? null;
            if (is_string($conditionSkin) && $conditionSkin !== '' && $resolvedSkin !== $conditionSkin) {
                continue;
            }
            if (is_array($conditionSkin) && $conditionSkin !== [] && ! in_array($resolvedSkin, $conditionSkin, true)) {
                continue;
            }
            if (!empty($field['required_grant'])) {
                $grant = $field['required_grant'];
                if ($grant === HeaderSkinPolicy::CURVED_GRANT && $resolvedSkin !== 'curved') {
                    continue;
                }
                if ($grant === HeaderSkinPolicy::GLASS_GRANT && $resolvedSkin !== 'glass_nimbus') {
                    continue;
                }
            }
            if (array_key_exists('default', $field)) {
                $full[$key] = $field['default'];
            }
        }

        return array_replace($full, self::defaultProps($skin));
    }

    /**
     * ADR-091: the complete factory content of the free Storefront V1 skin
     * («هدر فروشگاهی شماره 1»). This is the single source the package
     * renderer, the Canvas preset asset and the customer site read, so the
     * three can never drift apart. Content keys here are factory defaults
     * for a NEW header only; HeaderStyleCatalog still protects authored
     * content when a style is applied to an existing header.
     *
     * @return array<string, mixed>
     */
    public static function storefrontDefaults(): array
    {
        return [
            '_preset_slug' => 'header-storefront-v1',
            'header_skin' => 'storefront_v1',
            'bg_color' => '#ffffff',
            'text_color' => '#172b45',
            'logo_text' => 'صفحه نخست',
            'logo_text_accent' => 'نخست',
            'logo_tagline' => 'فروشگاه اینترنتی',
            'logo_url' => '/',
            'topbar_enable' => true,
            'topbar_bg' => '#102e50',
            'topbar_color' => '#ffffff',
            'topbar_height' => 42,
            'topbar_links' => [
                ['label' => 'ارسال رایگان سفارش‌های بالای ۲ میلیون تومان', 'url' => '/shipping', 'icon' => 'sparkles'],
                ['label' => 'ضمانت اصالت کالا', 'url' => '/guarantee', 'icon' => 'shield-check'],
                ['label' => 'پشتیبانی ۲۴ ساعته', 'url' => '/support', 'icon' => 'headset'],
            ],
            'storefront_topbar_close' => true,
            'menu_source' => 'custom_links',
            'menu_align' => 'start',
            'show_search' => true,
            'search_mode' => 'input',
            'search_placeholder' => 'جستجوی محصول، برند و دسته‌بندی...',
            'storefront_search_suggestions_title' => 'جستجوهای پرطرفدار',
            'storefront_search_suggestions' => [
                ['label' => 'گوشی موبایل', 'url' => ''],
                ['label' => 'هدفون بی‌سیم', 'url' => ''],
                ['label' => 'لوازم خانه', 'url' => ''],
                ['label' => 'کفش ورزشی', 'url' => ''],
            ],
            'show_account' => true,
            'storefront_account_label' => 'حساب کاربری',
            'show_wishlist' => true,
            'wishlist_url' => '/wishlist',
            'storefront_wishlist_badge' => '۱',
            'show_cart' => true,
            'storefront_cart_label' => 'سبد خرید',
            'storefront_cart_total' => '۲,۸۵۰,۰۰۰ تومان',
            'storefront_cart_badge' => '۲',
            'storefront_category_label' => 'دسته‌بندی کالاها',
            'cta_text' => 'پیشنهاد شگفت‌انگیز امروز',
            'cta_url' => '/offers',
            'cta_icon' => '',
            'storefront_daily_icon' => 'gift',
            'cta2_text' => '',
            'show_login_btn' => false,
            'nav_links' => self::storefrontNavLinks(),
            'sticky' => true,
            'sticky_offset' => 0,
            'drawer_show_logo' => true,
            'burger_breakpoint' => 'mobile',
            'drawer_style' => 'side',
            'drawer_side' => 'start',
        ];
    }

    /**
     * Complete factory content for the canonical Salimi Mega header.
     *
     * This is the single source used by new/legacy blocks, the Canvas preset,
     * and the base nav_header renderer. Authored existing content is protected
     * by HeaderStyleCatalog's overwrite/apply rules.
     */
    public static function salimiDefaults(): array
    {
        return [
            '_preset_slug' => 'header-salimi-mega',
            'header_skin' => 'header-salimi-mega',
            'bg_color' => '#FFFFFF',
            'text_color' => '#1B2437',
            'salimi_lapis_color' => '#1F3A93',
            'salimi_navy_color' => '#15286B',
            'salimi_turquoise_color' => '#13A89E',
            'salimi_teal_dark_color' => '#0E7F78',
            'salimi_gold_color' => '#C9A227',
            'topbar_enable' => true,
            'topbar_pattern' => 'geometric',
            'topbar_pattern_opacity' => 14,
            'topbar_badge' => '',
            'topbar_text' => '🎁 تا پایان آذر: ۲ ماه رایگان روی تمام پلن‌های سالانه + استقرار رایگان برای تیم‌های بالای ۲۰ نفر',
            'topbar_highlight' => '۲ ماه رایگان',
            'topbar_end_text' => '',
            'topbar_end_url' => '',
            'topbar_gradient_start' => '#15286B',
            'topbar_gradient_end' => '#0E7F78',
            'topbar_accent_color' => '#C9A227',
            'logo_text' => 'نگارین',
            'logo_tagline' => 'سامانه مدیریت کسب‌وکار',
            'logo_svg' => '<svg viewBox="0 0 48 48" fill="none"><path d="M24 3l5 13 13 5-13 5-5 13-5-13-13-5 13-5z" fill="#1F3A93"/><path d="M24 3l5 13 13 5-13 5-5 13-5-13-13-5 13-5z" fill="none" stroke="#C9A227" stroke-width="1.2"/><path d="M24 10l3.5 9 9 3.5-9 3.5-3.5 9-3.5-9-9-3.5 9-3.5z" fill="#13A89E"/><circle cx="24" cy="22.5" r="3" fill="#fff"/></svg>',
            'logo_url' => '/',
            'menu_source' => 'custom_links',
            'menu_align' => 'start',
            'nav_links' => self::salimiNavLinks(),
            'show_search' => false,
            'search_mode' => 'icon',
            'search_placeholder' => 'جستجو...',
            'show_cart' => false,
            'show_account' => false,
            'show_login_btn' => true,
            'cta_text' => 'شروع رایگان',
            'cta_url' => '/signup',
            'cta_style' => 'gradient',
            'cta2_text' => 'ورود',
            'cta2_url' => '/login',
            'cta2_style' => 'outline',
            'cta2_icon' => 'log-in',
            'drawer_show_logo' => true,
            'drawer_show_ctas' => true,
            'drawer_cta_text' => 'شروع رایگان ۱۴ روزه',
            'drawer_cta_url' => '/signup',
            'drawer_cta2_text' => 'ورود به حساب',
            'drawer_cta2_url' => '/login',
            'pointer' => 'pill',
            'menu_item_radius' => 10,
            'mega_layout' => 'card',
            'mega_icon_style' => 'boxed',
            'sticky' => true,
            'sticky_offset' => 0,
            'drawer_style' => 'side',
            'drawer_side' => 'start',
            'burger_breakpoint' => 'tablet',
            'header_order' => ['topbar_msgs', 'topbar_social', 'burger', 'logo', 'menu', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'cta2', 'cta'],
            'header_rows' => [
                'topbar' => ['topbar_msgs', 'topbar_social'],
                'main' => ['burger', 'logo', 'menu', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'cta2', 'cta'],
            ],
        ];
    }

    public static function salimiNavLinks(): array
    {
        $knot = '<svg viewBox="0 0 24 24" fill="none" stroke="#13A89E" stroke-width="1.6"><path d="M12 2c3 5 5 5 10 10-5 5-7 5-10 10C9 17 7 17 2 12 7 7 9 7 12 2z"/><circle cx="12" cy="12" r="2.5" fill="#C9A227" stroke="none"/></svg>';

        return [
            [
                'label' => 'محصولات و راهکارها',
                'url' => '#',
                'icon' => '',
                'has_mega' => true,
                'mega_show_desktop' => true,
                'mega_mobile_behavior' => 'accordion',
                'mega_columns' => [
                    [
                        'title' => 'محصولات',
                        'subtitle' => 'ابزارهای اصلی سامانه',
                        'icon' => 'box',
                        'icon_svg' => $knot,
                        'items' => [
                            ['label' => 'مدیریت مشتریان (CRM)', 'url' => '/products/crm', 'description' => 'پیگیری سرنخ، فروش و پشتیبانی در یک‌جا', 'icon' => 'users', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4a3.5 3.5 0 010 7M21.5 20a6.5 6.5 0 00-5-6.3"/></svg>', 'badge' => ''],
                            ['label' => 'فاکتور و حسابداری', 'url' => '/products/invoice', 'description' => 'صدور فاکتور رسمی، سامانه مودیان و گزارش مالی', 'icon' => 'receipt', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg>', 'badge' => 'جدید'],
                            ['label' => 'انبار و موجودی', 'url' => '/products/inventory', 'description' => 'چند انباره، بارکد، هشدار کسری کالا', 'icon' => 'box', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 8l9-5 9 5v8l-9 5-9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>', 'badge' => ''],
                            ['label' => 'حضور و غیاب و حقوق', 'url' => '/products/hr', 'description' => 'شیفت‌بندی، مرخصی، فیش حقوقی خودکار', 'icon' => 'calendar', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>', 'badge' => ''],
                            ['label' => 'اتوماسیون فرایند', 'url' => '/products/automation', 'description' => 'گردش کار بدون کدنویسی، یادآوری و تأییدیه', 'icon' => 'zap', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg>', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'راهکارها',
                        'subtitle' => 'بر اساس نوع کسب‌وکار شما',
                        'icon' => 'briefcase',
                        'icon_svg' => $knot,
                        'items' => [
                            ['label' => 'فروشگاه‌ها و خرده‌فروشی', 'url' => '/solutions/retail', 'description' => 'صندوق، باشگاه مشتریان، اتصال به سایت', 'icon' => 'store', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9l1.5-5h15L21 9M3 9h18v3a3 3 0 01-6 0 3 3 0 01-6 0 3 3 0 01-6 0zM5 14v7h14v-7"/></svg>', 'badge' => ''],
                            ['label' => 'شرکت‌های خدماتی', 'url' => '/solutions/services', 'description' => 'قرارداد، تیکت پشتیبانی، قراردادهای دوره‌ای', 'icon' => 'briefcase', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.2 2.2-2.1-2.1z"/></svg>', 'badge' => ''],
                            ['label' => 'تولیدی و صنعتی', 'url' => '/solutions/manufacturing', 'description' => 'سفارش تولید، BOM، بهای تمام‌شده', 'icon' => 'factory', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 21V9l6 4V9l6 4V5l6 3v13z"/><path d="M8 17h2M13 17h2"/></svg>', 'badge' => ''],
                            ['label' => 'مطب و کلینیک', 'url' => '/solutions/clinic', 'description' => 'نوبت‌دهی آنلاین، پرونده بیمار، پیامک یادآوری', 'icon' => 'heart-pulse', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="9"/></svg>', 'badge' => ''],
                            ['label' => 'آژانس‌ها و استارتاپ‌ها', 'url' => '/solutions/agency', 'description' => 'مدیریت پروژه، تایم‌شیت، صورت‌حساب مشتری', 'icon' => 'chart-line', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="14" rx="2"/><path d="M8 21h8M12 18v3M7 12l3-3 3 3 4-5"/></svg>', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'قیمت‌گذاری',
                        'subtitle' => 'شفاف، ماهانه یا سالانه، بدون هزینه پنهان',
                        'icon' => 'tag',
                        'icon_svg' => $knot,
                        'items' => [
                            ['item_type' => 'plan', 'label' => 'پایه', 'url' => '/pricing#starter', 'plan_meta' => 'تا ۳ کاربر • ۱ ماژول', 'plan_price' => 'رایگان', 'plan_hot' => false],
                            ['item_type' => 'plan', 'label' => 'حرفه‌ای', 'url' => '/pricing#pro', 'plan_meta' => 'تا ۱۵ کاربر • همه ماژول‌ها', 'plan_price' => '۸۹۰ هزار تومان/ماه', 'plan_hot' => true, 'badge' => 'محبوب', 'badge_variant' => 'accent'],
                            ['item_type' => 'plan', 'label' => 'سازمانی', 'url' => '/pricing#business', 'plan_meta' => 'کاربر نامحدود • SLA اختصاصی', 'plan_price' => 'تماس بگیرید', 'plan_hot' => false],
                            ['label' => 'مقایسه کامل پلن‌ها', 'url' => '/pricing/compare', 'description' => 'جدول ویژگی‌ها، محدودیت‌ها و افزونه‌ها', 'icon' => 'list', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16M4 12h10M4 18h7"/></svg>', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'منابع',
                        'subtitle' => 'یادگیری، پشتیبانی و توسعه',
                        'icon' => 'book-open',
                        'icon_svg' => $knot,
                        'items' => [
                            ['label' => 'مرکز راهنما', 'url' => '/docs', 'description' => 'آموزش قدم‌به‌قدم و ویدیوهای کوتاه', 'icon' => 'book-open', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h7a3 3 0 013 3v13a2 2 0 00-2-2H4zM20 4h-7a3 3 0 00-3 3v13a2 2 0 012-2h8z"/></svg>', 'badge' => ''],
                            ['label' => 'وبلاگ', 'url' => '/blog', 'description' => 'مقالات مدیریت، فروش و مالیات', 'icon' => 'file-text', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5h16v14H4zM8 9h8M8 13h5"/></svg>', 'badge' => ''],
                            ['label' => 'وبینارها و رویدادها', 'url' => '/webinars', 'description' => 'جلسات زنده با کارشناسان هر هفته', 'icon' => 'video', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M10 8l5 2.5-5 2.5zM8 21h8"/></svg>', 'badge' => ''],
                            ['label' => 'API و توسعه‌دهندگان', 'url' => '/developers', 'description' => 'مستندات REST، وب‌هوک و SDK', 'icon' => 'code', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 7l-5 5 5 5M16 7l5 5-5 5M14 4l-4 16"/></svg>', 'badge' => ''],
                            ['label' => 'داستان مشتریان', 'url' => '/customers', 'description' => 'نتایج واقعی کسب‌وکارهای ایرانی', 'icon' => 'star', 'icon_svg' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/></svg>', 'badge' => ''],
                        ],
                    ],
                ],
                'mega_footer_items' => [
                    'پشتیبانی ۲۴/۷ به زبان فارسی',
                    'میزبانی داده در ایران',
                ],
                'mega_footer_demo_label' => 'درخواست دموی اختصاصی ←',
                'mega_footer_demo_url' => '/demo',
                'mega_footer_cta_label' => '۱۴ روز رایگان شروع کنید',
                'mega_footer_cta_url' => '/signup',
            ],
            ['label' => 'مشتریان', 'url' => '/customers', 'icon' => '', 'has_mega' => false],
            ['label' => 'قیمت‌گذاری', 'url' => '/pricing', 'icon' => '', 'has_mega' => false],
            ['label' => 'وبلاگ', 'url' => '/blog', 'icon' => '', 'has_mega' => false],
            ['label' => 'تماس با ما', 'url' => '/contact', 'icon' => '', 'has_mega' => false],
        ];
    }

    /**
     * Storefront V1 factory navigation: one mega-menu category trigger (four
     * columns, sale card, feature card) plus the plain store links. The
     * trailing `٪`/`★` in a label is a presentation badge parsed by the
     * renderer only; the stored label stays plain text.
     *
     * @return list<array<string, mixed>>
     */
    public static function storefrontNavLinks(): array
    {
        return [
            [
                'label' => 'دسته‌بندی کالاها',
                'url' => '#',
                'icon' => '',
                'mega_columns' => [
                    [
                        'title' => 'خانه و آشپزخانه',
                        'icon' => 'house',
                        'image' => '/images/storefront-v1/home-appliances.avif',
                        'show_all_label' => 'مشاهده همه',
                        'show_all_url' => '/cat/home',
                        'items' => [
                            ['label' => 'لوازم آشپزخانه', 'url' => '/cat/kitchen'],
                            ['label' => 'لوازم خانگی', 'url' => '/cat/home-appliances'],
                            ['label' => 'دکوراسیون', 'url' => '/cat/decor'],
                            ['label' => 'لوازم نظافتی', 'url' => '/cat/cleaning'],
                        ],
                    ],
                    [
                        'title' => 'زیبایی و سلامت',
                        'icon' => 'heart',
                        'image' => '/images/storefront-v1/beauty-health.avif',
                        'show_all_label' => 'مشاهده همه',
                        'show_all_url' => '/cat/beauty',
                        'items' => [
                            ['label' => 'آرایشی و بهداشتی', 'url' => '/cat/cosmetics'],
                            ['label' => 'محصولات مراقبتی', 'url' => '/cat/skincare'],
                            ['label' => 'عطر و ادکلن', 'url' => '/cat/perfume'],
                            ['label' => 'ورزش و سلامت', 'url' => '/cat/health'],
                        ],
                    ],
                    [
                        'title' => 'مد و پوشاک',
                        'icon' => 'shopping-bag',
                        'image' => '/images/storefront-v1/fashion.avif',
                        'show_all_label' => 'مشاهده همه',
                        'show_all_url' => '/cat/fashion',
                        'items' => [
                            ['label' => 'پوشاک زنانه', 'url' => '/cat/women'],
                            ['label' => 'پوشاک مردانه', 'url' => '/cat/men'],
                            ['label' => 'کفش و کیف', 'url' => '/cat/shoes'],
                            ['label' => 'اکسسوری', 'url' => '/cat/accessories'],
                        ],
                    ],
                    [
                        'title' => 'موبایل و دیجیتال',
                        'icon' => 'smartphone',
                        'image' => '/images/storefront-v1/mobile-digital.avif',
                        'show_all_label' => 'مشاهده همه',
                        'show_all_url' => '/cat/digital',
                        'items' => [
                            ['label' => 'موبایل و تبلت', 'url' => '/cat/mobile'],
                            ['label' => 'لپ‌تاپ و کامپیوتر', 'url' => '/cat/laptop'],
                            ['label' => 'لوازم جانبی', 'url' => '/cat/accessories-digital'],
                            ['label' => 'هدفون و اسپیکر', 'url' => '/cat/audio'],
                        ],
                    ],
                ],
                'mega_promo_cards' => [
                    ['eyebrow' => 'فروش ویژه', 'title' => 'تخفیف تا ۷۰٪', 'url' => '/discounts', 'icon' => 'headphones'],
                ],
                'mega_banner_image' => '/images/storefront-v1/laptop-featured.avif',
                'mega_banner_url' => '/featured',
                'mega_banner_text' => 'جدیدترین محصولات',
                'mega_feature_subtitle' => 'با بهترین قیمت',
                'mega_banner_cta' => 'مشاهده محصولات',
                'mega_footer_items' => [
                    ['label' => 'ارسال سریع', 'icon' => 'sparkles'],
                    ['label' => 'ضمانت اصالت کالا', 'icon' => 'sparkles'],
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
        ];
    }

    /**
     * Complete factory content for the free Corporate V1 / Pars Novin header.
     *
     * @return array<string, mixed>
     */
    public static function corporateDefaults(): array
    {
        return [
            '_preset_slug' => 'header-corporate-v1',
            'header_skin' => 'corporate_v1',
            'bg_color' => '#ffffff',
            'text_color' => '#1a2a4a',
            'content_max_width' => 1280,
            'min_height' => 74,
            'header_radius' => 0,
            'border_bottom_width' => 0,
            'header_rows' => [
                'row1' => ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'],
                'row2' => ['logo', 'menu', 'search', 'cta', 'burger'],
                'row3' => [],
            ],
            'header_rows_tablet' => [
                'row1' => ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'],
                'row2' => ['burger', 'logo', 'search', 'cta', 'menu'],
                'row3' => [],
            ],
            'header_rows_mobile' => [
                'row1' => ['topbar_msgs', 'corp_login', 'corp_lang', 'topbar_social'],
                'row2' => ['logo', 'search', 'burger', 'cta', 'menu'],
                'row3' => [],
            ],
            'pointer' => 'underline',
            'menu_align' => 'start',
            'sticky' => true,
            'sticky_offset' => 0,
            'shadow_on_scroll' => true,
            'topbar_enable' => true,
            'topbar_bg' => '#071a3d',
            'topbar_color' => '#cfe0ff',
            'topbar_gradient_start' => '#071a3d',
            'topbar_gradient_end' => '#0d3470',
            'topbar_text' => 'شنبه تا پنجشنبه ۸:۰۰ تا ۱۷:۰۰',
            'topbar_phone' => '۰۲۱ - ۹۱۰۰ ۹۱۰۰',
            'topbar_email' => 'info@parsnovin.ir',
            'topbar_end_text' => '',
            'topbar_end_url' => '',
            'topbar_show_phone' => true,
            'topbar_show_email' => true,
            'topbar_hide_mobile' => false,
            'topbar_height' => 38,
            'topbar_align' => 'between',
            'topbar_items_gap' => 22,
            'logo_image' => '',
            'logo_text' => 'پارس نوین',
            'logo_text_accent' => 'نوین',
            'logo_tagline' => 'راهکارهای یکپارچه سازمانی',
            'logo_badge_symbol' => 'پ',
            'logo_badge_size' => 50,
            'logo_badge_radius' => 15,
            'logo_height' => 50,
            'logo_height_mobile' => 44,
            'mobile_drawer_width' => 340,
            'show_search' => true,
            'show_cart' => false,
            'show_wishlist' => false,
            'show_account' => false,
            'show_login_btn' => false,
            'show_dark_toggle' => false,
            'search_placeholder' => 'جستجو در خدمات، محصولات و مقالات...',
            'search_mode' => 'icon',
            'cta_text' => 'درخواست مشاوره رایگان',
            'cta_url' => '#',
            'cta_bg_color' => '#0d3470',
            'cta_text_color' => '#ffffff',
            'cta_radius' => 10,
            'burger_breakpoint' => 'mobile',
            'drawer_side' => 'start',
            'drawer_show_logo' => true,
            'drawer_show_search' => true,
            'drawer_show_social' => false,
            'drawer_show_ctas' => true,
            'menu_gap' => 4,
            'menu_item_radius' => 8,
            'menu_color' => '#334e6f',
            'menu_color_hover' => '#0d3470',
            'menu_color_active' => '#0d3470',
            'corporate_topbar_login_label' => 'ورود مشتریان',
            'corporate_topbar_login_url' => '#',
            'corporate_lang_active' => 'FA',
            'corporate_lang_active_url' => '#',
            'corporate_lang_alt' => 'EN',
            'corporate_lang_alt_url' => '#',
            'corporate_search_title' => 'جستجو در سایت',
            'corporate_search_suggestions' => [
                ['label' => 'اتوماسیون اداری', 'url' => '#'],
                ['label' => 'مدیریت ارتباط با مشتری', 'url' => '#'],
                ['label' => 'امنیت شبکه', 'url' => '#'],
                ['label' => 'طراحی سایت سازمانی', 'url' => '#'],
            ],
            'corporate_drawer_support_title' => 'پشتیبانی و فروش',
            'corporate_drawer_support_phone' => '۰۲۱ - ۹۱۰۰ ۹۱۰۰',
            'corporate_drawer_support_text' => 'شنبه تا پنجشنبه ۸:۰۰ تا ۱۷:۰۰',
            'nav_links' => self::corporateNavLinks(),
        ];
    }

    public static function corporateNavLinks(): array
    {
        return [
            ['label' => 'خانه', 'url' => '/', 'active' => true, 'has_mega' => false, 'mega_columns' => []],
            [
                'label' => 'خدمات',
                'url' => '#',
                'active' => false,
                'has_mega' => true,
                'mega_columns' => [
                    [
                        'title' => 'راهکارهای نرم‌افزاری',
                        'items' => [
                            ['label' => 'اتوماسیون اداری', 'url' => '#', 'description' => 'مدیریت اسناد، گردش کار و نامه‌نگاری سازمانی', 'icon' => 'file-text'],
                            ['label' => 'مدیریت ارتباط با مشتری', 'url' => '#', 'description' => 'CRM یکپارچه برای فروش، بازاریابی و پشتیبانی', 'icon' => 'users'],
                        ],
                    ],
                    [
                        'title' => 'زیرساخت و توسعه',
                        'items' => [
                            ['label' => 'امنیت شبکه و داده', 'url' => '#', 'description' => 'حفاظت، پشتیبان‌گیری و مانیتورینگ لحظه‌ای', 'icon' => 'shield'],
                            ['label' => 'طراحی سایت سازمانی', 'url' => '#', 'description' => 'وب‌سایت شرکتی سریع، سئومحور و راست‌چین', 'icon' => 'monitor'],
                        ],
                    ],
                ],
            ],
            ['label' => 'محصولات', 'url' => '#', 'active' => false, 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'درباره ما', 'url' => '#', 'active' => false, 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'پروژه‌ها', 'url' => '#', 'active' => false, 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'مجله کسب‌وکار', 'url' => '#', 'active' => false, 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'تماس با ما', 'url' => '#', 'active' => false, 'has_mega' => false, 'mega_columns' => []],
        ];
    }

    /**
     * Sanobar Net design tokens (`custom_css_vars` rows: name/value/is_color).
     *
     * @return list<array{name: string, value: string, is_color: bool}>
     */
    public static function sanobarCssVars(): array
    {
        return [
            ['name' => '--navy-900', 'value' => '#10213f', 'is_color' => true],
            ['name' => '--navy-800', 'value' => '#1b3157', 'is_color' => true],
            ['name' => '--turquoise-700', 'value' => '#166a74', 'is_color' => true],
            ['name' => '--turquoise-600', 'value' => '#3f9aa2', 'is_color' => true],
            ['name' => '--turquoise-400', 'value' => '#65b3b2', 'is_color' => true],
            ['name' => '--orange-600', 'value' => '#e55f12', 'is_color' => true],
            ['name' => '--orange-500', 'value' => '#f2761a', 'is_color' => true],
            ['name' => '--orange-400', 'value' => '#f79b43', 'is_color' => true],
            ['name' => '--surface-soft', 'value' => 'color-mix(in srgb, var(--turquoise-400) 14%, #ffffff)', 'is_color' => true],
            ['name' => '--surface-card', 'value' => '#fffdf8', 'is_color' => true],
            ['name' => '--header-ring', 'value' => 'oklch(62% 0.07 205 / 0.18)', 'is_color' => true],
            ['name' => '--mega-shadow', 'value' => 'rgba(12, 25, 49, 0.09)', 'is_color' => true],
        ];
    }

    /**
     * Sanobar Net factory navigation: one mega-menu link (four columns)
     * plus the plain links, in the exact shape SanobarNetHeaderRenderer
     * and the base header repeater both consume (label/url/icon/description).
     *
     * @return list<array<string, mixed>>
     */
    public static function sanobarNavLinks(): array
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
                            ['label' => 'مدیریت مشتریان', 'url' => '/products/crm', 'icon' => 'users', 'description' => 'سرنخ، فروش، پیگیری و پشتیبانی', 'badge' => ''],
                            ['label' => 'حسابداری و فاکتور', 'url' => '/products/accounting', 'icon' => 'invoice', 'description' => 'فاکتور رسمی، مالیات و گزارش مالی', 'badge' => 'جدید'],
                            ['label' => 'انبار و موجودی', 'url' => '/products/inventory', 'icon' => 'box', 'description' => 'کنترل کالا، بارکد و چند انباره', 'badge' => ''],
                            ['label' => 'منابع انسانی', 'url' => '/products/hr', 'icon' => 'calendar', 'description' => 'حضور، مرخصی، شیفت و حقوق', 'badge' => ''],
                            ['label' => 'اتوماسیون فرایند', 'url' => '/products/automation', 'icon' => 'bolt', 'description' => 'گردش کار و تأیید خودکار درخواست‌ها', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'راهکارها',
                        'icon' => 'chart',
                        'description' => 'متناسب با مدل و اندازه کسب‌وکار',
                        'items' => [
                            ['label' => 'فروشگاه و خرده‌فروشی', 'url' => '/solutions/retail', 'icon' => 'shop', 'description' => 'صندوق، مشتریان و فروش آنلاین', 'badge' => ''],
                            ['label' => 'شرکت‌های خدماتی', 'url' => '/solutions/services', 'icon' => 'service', 'description' => 'قرارداد، پروژه و خدمات دوره‌ای', 'badge' => ''],
                            ['label' => 'تولیدی و صنعتی', 'url' => '/solutions/manufacturing', 'icon' => 'factory', 'description' => 'مواد اولیه، تولید و بهای تمام‌شده', 'badge' => ''],
                            ['label' => 'مطب و کلینیک', 'url' => '/solutions/clinic', 'icon' => 'clinic', 'description' => 'نوبت، پرونده و پیامک یادآوری', 'badge' => ''],
                            ['label' => 'استارتاپ و آژانس', 'url' => '/solutions/startups', 'icon' => 'chart', 'description' => 'پروژه، تایم‌شیت و صورتحساب', 'badge' => ''],
                        ],
                    ],
                    [
                        'title' => 'قیمت‌گذاری',
                        'icon' => 'star',
                        'description' => 'شفاف، منعطف و بدون هزینه پنهان',
                        'items' => [],
                        'cards' => [
                            ['title' => 'پلن پایه', 'price' => 'رایگان', 'description' => '۳ کاربر و امکانات اصلی فروش', 'url' => '/pricing#starter', 'badge' => 'رایگان'],
                            ['title' => 'پلن حرفه‌ای', 'price' => 'محبوب‌ترین', 'description' => '۱۵ کاربر و همه ماژول‌های اصلی', 'url' => '/pricing#professional', 'badge' => 'محبوب‌ترین', 'featured' => true],
                            ['title' => 'پلن سازمانی', 'price' => 'اختصاصی', 'description' => 'کاربر نامحدود، SLA و استقرار ویژه', 'url' => '/pricing#enterprise', 'badge' => 'اختصاصی'],
                        ],
                        'footer_text' => 'مقایسه کامل پلن‌ها',
                        'footer_url' => '/pricing',
                    ],
                    [
                        'title' => 'منابع',
                        'icon' => 'book',
                        'description' => 'آموزش، پشتیبانی و توسعه نرم‌افزار',
                        'items' => [
                            ['label' => 'مرکز راهنما', 'url' => '/help', 'icon' => 'book', 'description' => 'آموزش قدم‌به‌قدم امکانات', 'badge' => ''],
                            ['label' => 'مجله کسب‌وکار', 'url' => '/blog', 'icon' => 'article', 'description' => 'فروش، مدیریت، مالیات و رشد', 'badge' => ''],
                            ['label' => 'وبینارها', 'url' => '/webinars', 'icon' => 'video', 'description' => 'جلسات آموزشی با متخصصان', 'badge' => ''],
                            ['label' => 'API توسعه‌دهندگان', 'url' => '/developers', 'icon' => 'code', 'description' => 'مستندات، وب‌هوک و یکپارچه‌سازی', 'badge' => ''],
                            ['label' => 'داستان مشتریان', 'url' => '/customers', 'icon' => 'star', 'description' => 'تجربه کسب‌وکارهای ایرانی', 'badge' => ''],
                        ],
                    ],
                ],
                'mega_footer_items' => [
                    ['label' => 'پشتیبانی فارسی', 'url' => '/support', 'icon' => 'headset'],
                    ['label' => 'میزبانی داخل ایران', 'url' => '/hosting', 'icon' => 'server'],
                    ['label' => 'پشتیبان‌گیری روزانه', 'url' => '/security', 'icon' => 'shield'],
                ],
                'mega_footer_cta_text' => 'درخواست دموی اختصاصی',
                'mega_footer_cta_url' => '/demo',
            ],
            ['label' => 'امکانات', 'url' => '/features', 'icon' => '', 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'مشتریان', 'url' => '/customers', 'icon' => '', 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'قیمت‌گذاری', 'url' => '/pricing', 'icon' => '', 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'مجله', 'url' => '/blog', 'icon' => '', 'has_mega' => false, 'mega_columns' => []],
            ['label' => 'تماس با ما', 'url' => '/contact', 'icon' => '', 'has_mega' => false, 'mega_columns' => []],
        ];
    }

    /**
     * Sample items for Mobile Bottom Bar live preview when enabled without authored items.
     *
     * @return list<array<string, string>>
     */
    public static function defaultMobileBottomBarItems(): array
    {
        return [
            ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
            ['label' => 'محصولات', 'url' => '/shop', 'icon' => 'shopping-bag'],
            ['label' => 'سبد خرید', 'url' => '/cart', 'icon' => 'shopping-cart'],
            ['label' => 'حساب کاربری', 'url' => '/account', 'icon' => 'user'],
        ];
    }

    /**
     * Canonical Base Style visual/advanced props for Mobile Bottom Bar (`base:mobile-bottom-bar`).
     * Excludes `mobile_bottom_bar_items` (authored content) and `mobile_bottom_bar_enable`.
     *
     * @return array<string, mixed>
     */
    public static function mobileBottomBarBaseDefaults(): array
    {
        $out = [
            'mobile_bottom_bar_position' => 'fixed',
            'mobile_bottom_bar_bg' => '',
            'mobile_bottom_bar_text_color' => '',
            'mobile_bottom_bar_active_color' => '',
            'mobile_bottom_bar_border_color' => '',
            'mobile_bottom_bar_border_width' => 1,
            'mobile_bottom_bar_height' => 56,
            'mobile_bottom_bar_item_padding' => ['top' => 4, 'right' => 8, 'bottom' => 4, 'left' => 8, 'unit' => 'px'],
            'mobile_bottom_bar_icon_size' => 24,
            'mobile_bottom_bar_label_size' => 11,
            'mobile_bottom_bar_shadow' => null,
            'mobile_bottom_bar_blur' => 0,
            'mobile_bottom_bar_safe_area' => true,
            'mobile_bottom_bar_z_index' => 1000,
            'mobile_bottom_bar_smart' => false,
            'mobile_bottom_bar_custom_css' => '',
        ];

        return $out;
    }

    /**
     * Canonical Base Style visual/advanced props for Top Header (`base:header`),
     * isolated from Mobile Bottom Bar props.
     *
     * @return array<string, mixed>
     */
    public static function topHeaderBaseDefaults(string $skin = 'default'): array
    {
        $full = self::fullDefaultProps($skin);
        foreach (array_keys($full) as $key) {
            if (str_starts_with((string) $key, 'mobile_bottom_bar_')) {
                unset($full[$key]);
            }
        }
        $full['custom_css'] = '';
        $full['custom_render_mode'] = 'canonical';
        $full['custom_html'] = '';
        $full['custom_js'] = '';
        $full['custom_css_vars'] = [];
        $full['custom_links'] = [];
        $full['custom_texts'] = [];
        $full['prism_avatar_text'] = 'SR';
        $full['prism_accent_color'] = '#6aa8ff';
        $full['prism_surface_color'] = '#101728';
        $full['prism_line_color'] = '#223052';
        $full['prism_blur'] = 16;
        $full['prism_panel_transition_ms'] = 280;

        return $full;
    }

    /**
     * Normalize a header preset's blocks to the canonical SharedHeaderSchema.
     *
     * This ensures that presets created from the live editor or imported from
     * external sources conform to the base structure (base:header) and use
     * proper schema fields (color pickers, repeaters, etc.) instead of raw
     * CSS variables or ad-hoc structures.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function normalizePresetBlocks(array $blocks): array
    {
        $schema = self::schema();
        $schemaKeys = array_keys($schema);

        $normalized = [];
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            if (! in_array($type, ['nav_header', 'header_glass_nimbus', 'header_modern_v1'], true)) {
                // Keep non-header blocks as-is (e.g., child blocks)
                $normalized[] = $block;
                continue;
            }

            $rawProps = $block['props'] ?? [];
            if (is_string($rawProps)) {
                $rawProps = json_decode($rawProps, true) ?: [];
            }
            $props = is_array($rawProps) ? $rawProps : [];

            // Normalize props: keep only schema-defined keys, convert raw CSS vars to proper fields
            $normalizedProps = [];
            foreach ($schemaKeys as $key) {
                $field = $schema[$key];
                if (isset($props[$key])) {
                    $value = $props[$key];
                    // Ensure color fields are proper hex/rgba values, not CSS variable references
                    if (($field['type'] ?? '') === 'color' && is_string($value) && str_starts_with(trim($value), '--')) {
                        // Skip raw CSS variable references; let the schema default apply
                        continue;
                    }
                    // Ensure repeater fields are arrays
                    if (($field['type'] ?? '') === 'repeater' && ! is_array($value)) {
                        $value = [];
                    }
                    // Ensure array fields are arrays
                    if (($field['type'] ?? '') === 'array' && ! is_array($value)) {
                        $value = [];
                    }
                    $normalizedProps[$key] = $value;
                }
            }

            // Preserve identity/skin metadata used by preset flows and live rendering.
            foreach (['_preset_slug', 'header_skin', 'asset_version'] as $metaKey) {
                if (isset($props[$metaKey]) && $props[$metaKey] !== '') {
                    $normalizedProps[$metaKey] = $props[$metaKey];
                }
            }

            // Ensure header_skin is set. A built-in free skin identity carried
            // by its canonical preset slug must survive canonicalization even
            // when an importer has reset the visible selector to `default`
            // (for example after disabling full-fidelity HTML mode).
            if (! isset($normalizedProps['header_skin'])) {
                $normalizedProps['header_skin'] = 'default';
            }
            $effectiveSkin = HeaderSkinPolicy::effectiveSkin($normalizedProps, null);
            if ($normalizedProps['header_skin'] === 'default' && $effectiveSkin !== 'default') {
                $normalizedProps['header_skin'] = $effectiveSkin;
            }
            if ($normalizedProps['header_skin'] === 'corporate_v1') {
                $normalizedProps['_preset_slug'] = 'header-corporate-v1';
                $normalizedProps['custom_render_mode'] = 'canonical';
                $normalizedProps['custom_html'] = '';
                $normalizedProps['custom_js'] = '';
            }

            // Normalize nav_links structure if present
            if (isset($normalizedProps['nav_links']) && is_array($normalizedProps['nav_links'])) {
                $normalizedProps['nav_links'] = self::normalizeNavLinks($normalizedProps['nav_links']);
            }

            $normalized[] = [
                'id' => $block['id'] ?? 'hdr_' . uniqid(),
                'type' => 'nav_header',
                'props' => $normalizedProps,
            ];
        }

        return $normalized;
    }

    /**
     * Normalize nav_links array to canonical structure.
     *
     * @param  list<array<string, mixed>>  $links
     * @return list<array<string, mixed>>
     */
    private static function normalizeNavLinks(array $links): array
    {
        $normalized = [];
        foreach ($links as $link) {
            if (! is_array($link)) {
                continue;
            }
            $item = [
                'label' => (string) ($link['label'] ?? ''),
                'url'   => (string) ($link['url'] ?? '#'),
                'icon'  => (string) ($link['icon'] ?? ''),
            ];
            foreach (['has_mega', 'mega_show_desktop'] as $boolKey) {
                if (array_key_exists($boolKey, $link)) {
                    $item[$boolKey] = (bool) $link[$boolKey];
                }
            }
            foreach ([
                'bg_color',
                'text_color',
                'mega_title',
                'mega_subtitle',
                'mega_footer_text',
                'mega_footer_demo_label',
                'mega_footer_demo_url',
                'mega_footer_cta_label',
                'mega_footer_cta_text',
                'mega_footer_cta_url',
                'mega_banner_image',
                'mega_banner_url',
                'mega_banner_text',
                'mega_feature_subtitle',
                'mega_banner_cta',
                'mega_mobile_behavior',
            ] as $stringKey) {
                if (isset($link[$stringKey]) && is_scalar($link[$stringKey])) {
                    $item[$stringKey] = (string) $link[$stringKey];
                }
            }
            // Preserve mega menu structure if present
            if (isset($link['mega_columns']) && is_array($link['mega_columns'])) {
                $item['mega_columns'] = self::normalizeMegaColumns($link['mega_columns']);
            }
            if (isset($link['mega_footer_items']) && is_array($link['mega_footer_items'])) {
                $footerItems = [];
                foreach ($link['mega_footer_items'] as $fItem) {
                    if (is_array($fItem)) {
                        $fLabel = trim((string) ($fItem['label'] ?? ''));
                        if ($fLabel !== '') {
                            $footerItems[] = [
                                'label' => $fLabel,
                                'icon'  => (string) ($fItem['icon'] ?? '✦'),
                                'url'   => (string) ($fItem['url'] ?? ''),
                            ];
                        }
                    } elseif (is_scalar($fItem) && trim((string) $fItem) !== '') {
                        $footerItems[] = (string) $fItem;
                    }
                }
                $item['mega_footer_items'] = $footerItems;
            }
            if (isset($link['mega_promo_cards']) && is_array($link['mega_promo_cards'])) {
                $item['mega_promo_cards'] = $link['mega_promo_cards'];
            }
            $normalized[] = $item;
        }
        return $normalized;
    }

    /**
     * Normalize mega menu columns.
     *
     * @param  list<array<string, mixed>>  $columns
     * @return list<array<string, mixed>>
     */
    private static function normalizeMegaColumns(array $columns): array
    {
        $normalized = [];
        foreach ($columns as $column) {
            if (!is_array($column)) {
                continue;
            }
            $col = [
                'title'    => (string) ($column['title'] ?? ''),
                'subtitle' => is_scalar($column['subtitle'] ?? null) ? mb_substr(trim((string) $column['subtitle']), 0, 120) : '',
                'description' => is_scalar($column['description'] ?? null) ? mb_substr(trim((string) $column['description']), 0, 220) : '',
                'icon'     => (string) ($column['icon'] ?? ''),
                'icon_svg' => (string) ($column['icon_svg'] ?? ''),
                'image'    => (string) ($column['image'] ?? ''),
                'show_all_label' => (string) ($column['show_all_label'] ?? ''),
                'show_all_url'   => (string) ($column['show_all_url'] ?? ''),
                'footer_text'    => (string) ($column['footer_text'] ?? ''),
                'footer_url'     => (string) ($column['footer_url'] ?? ''),
                'items'    => [],
            ];
            foreach (['cards', 'plans'] as $cardsKey) {
                if (isset($column[$cardsKey]) && is_array($column[$cardsKey])) {
                    $cards = [];
                    foreach ($column[$cardsKey] as $card) {
                        if (! is_array($card)) {
                            continue;
                        }
                        $cards[] = [
                            'title' => (string) ($card['title'] ?? ''),
                            'description' => is_scalar($card['description'] ?? null) ? mb_substr(trim((string) $card['description']), 0, 220) : '',
                            'price' => (string) ($card['price'] ?? ($card['badge'] ?? '')),
                            'url' => (string) ($card['url'] ?? '#'),
                            'badge' => (string) ($card['badge'] ?? ''),
                            'featured' => (bool) ($card['featured'] ?? false),
                        ];
                    }
                    $col[$cardsKey] = $cards;
                }
            }
            if (isset($column['items']) && is_array($column['items'])) {
                foreach ($column['items'] as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $normalizedItem = [
                        'label'         => (string) ($item['label'] ?? ''),
                        'url'           => (string) ($item['url'] ?? '#'),
                        'description'   => is_scalar($item['description'] ?? null) ? mb_substr(trim((string) $item['description']), 0, 160) : '',
                        'icon'          => (string) ($item['icon'] ?? ''),
                        'icon_svg'      => (string) ($item['icon_svg'] ?? ''),
                        'image'         => (string) ($item['image'] ?? ''),
                        'badge'         => (string) ($item['badge'] ?? ''),
                        'badge_variant' => (string) ($item['badge_variant'] ?? 'primary'),
                        'bg_color'      => (string) ($item['bg_color'] ?? ''),
                        'text_color'    => (string) ($item['text_color'] ?? ''),
                    ];
                    if (isset($item['item_type'])) {
                        $normalizedItem['item_type'] = (string) $item['item_type'];
                    }
                    if (isset($item['plan_meta'])) {
                        $normalizedItem['plan_meta'] = (string) $item['plan_meta'];
                    }
                    if (isset($item['plan_price'])) {
                        $normalizedItem['plan_price'] = (string) $item['plan_price'];
                    }
                    if (array_key_exists('plan_hot', $item)) {
                        $normalizedItem['plan_hot'] = (bool) $item['plan_hot'];
                    }
                    $col['items'][] = $normalizedItem;
                }
            }
            $normalized[] = $col;
        }
        return $normalized;
    }
}
