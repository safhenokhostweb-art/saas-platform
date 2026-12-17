# گزارش فنی هدر فروشگاهی شماره ۱

## خلاصه

استایل فارسی و RTL هدر مرجع روی دارایی واقعی Canvas با identity زیر پیاده‌سازی شد:

- عنوان: `هدر فروشگاهی شماره 1`
- slug: `header-storefront-v1`
- block id: `hdr_storefront_v1_01`
- skin: `storefront_v1`
- renderer: `BlockRenderer` canonical

هیچ HTML مستقل یا renderer موازی برای این دارایی ساخته نشده است؛ داده از preset/migration به `SharedHeaderSchema` و `HeaderDataResolver` می‌رسد و توسط `BlockRenderer` رندر می‌شود.

## علت اختلاف نسخه قبلی

نسخه قبلی asset با style مرجع هم‌راستا نبود: skin فروشگاهی فعال نشده بود، داده‌های رنگ/گرادیان/pattern و wishlist در preset وجود نداشت، `topbar_highlight` در فراخوانی canonical به topbar منتقل نمی‌شد و wishlist در renderer خروجی واقعی نداشت. همچنین CSS storefront ناقص و دارای بلوک‌های متناقض بود. اکنون این موارد در مسیر واقعی schema → resolver → renderer → CSS اصلاح شده‌اند.

## فایل‌های تغییرکرده

1. `database/migrations/2026_12_17_010000_register_storefront_v1_canvas_header_preset.php`
   - فعال‌سازی `storefront_v1` و حفظ slug/identity.
   - افزودن رنگ‌ها، گرادیان topbar، pattern، ارتفاع topbar، logo accent/icon، search، wishlist، account، CTA و رنگ منو.
   - افزودن مگامنو چهارستونه با title/subtitle/icon/items.
   - افزودن promo card و footer trust/demo/CTA.
   - اصلاح نام آیکون صوتی به `headphones`؛ همه آیکون‌های payload اکنون در `IconLibrary` معتبرند.

2. `packages/saas-platform/modules/theme-runtime/src/Header/HeaderDataResolver.php`
   - انتقال `topbar_highlight` به مدل unified topbar.
   - افزودن `show_wishlist` و `wishlist_url` به unified actions.

3. `packages/saas-platform/modules/theme-runtime/src/Header/SharedHeaderSchema.php`
   - افزودن کنترل بصری `show_wishlist` و فیلد `wishlist_url`.
   - فیلدهای موجود mega repeater و topbar از مسیر schema قابل ویرایش باقی می‌مانند.

4. `packages/saas-platform/modules/theme-runtime/src/BlockRenderer.php`
   - رندر واقعی لینک wishlist با SVG inline، `aria-label` و کلاس `tb-nav-header-wishlist`.
   - قرار دادن wishlist در action order و section HTML.
   - انتقال highlight به `renderTopBarHtml()` در مسیر canonical.

5. `packages/saas-platform/modules/theme-runtime/resources/css/theme-runtime-header.css`
   - یکپارچه‌سازی بلوک skin فروشگاهی از marker مربوط به `storefront_v1` تا انتهای فایل.
   - پوشش Vazirmatn، topbar گرادیانی/geometric، جست‌وجو، لوگو، actionها، مگامنو چهارستونه، iconها، promo، footer و mobile drawer.

6. `tests/Unit/ThemeBuilder/SafheHeaderRenderingTest.php`
   - تست خروجی canonical storefront، highlight، wishlist، چهار ستون، footer/CTA.
   - تست وجود فیلدهای جدید schema.

## فیلدهای قابل ویرایش در پنل

| بخش | کلیدهای اصلی | نتیجه ویرایش |
|---|---|---|
| پوست و هویت | `header_skin`, `_preset_slug`, `logo_text`, `logo_text_accent`, `logo_tagline`, `logo_icon` | انتخاب skin فروشگاهی و متن/آیکون لوگو |
| نوار بالایی | `topbar_enable`, `topbar_text`, `topbar_highlight`, `topbar_gradient_start`, `topbar_gradient_end`, `topbar_pattern`, `topbar_pattern_opacity`, `topbar_height` | متن، عبارت bold، گرادیان، pattern و ارتفاع |
| جست‌وجو و actionها | `show_search`, `search_placeholder`, `show_wishlist`, `wishlist_url`, `show_cart`, `show_account`, `cta2_text`, `cta2_url`, `cta_text`, `cta_url` | کنترل زنده نمایش/متن/لینک actionهای هدر |
| مگامنو | `nav_links[].label`, `mega_columns[].title`, `subtitle`, `items[].label`, `url`, `icon`, `description`, `badge` | ویرایش عنوان، زیرعنوان، آیتم، لینک، آیکون و توضیح هر ستون |
| promo و footer | `mega_promo_cards[]`, `mega_footer_items[]`, `mega_footer_demo_label/url`, `mega_footer_cta_label/url` | کارت‌های ترویجی، trust item، لینک دسته‌بندی و CTA پایین مگامنو |
| ظاهر منو | `menu_color`, `menu_color_hover`, `cta_color_start`, `cta_color_end` | رنگ لینک‌ها و دکمه‌ها |

در پنل Canvas، asset `header-storefront-v1` را باز کنید، block `nav_header` را انتخاب کنید و فیلدهای بالا را از Inspector تغییر دهید. برای افزودن ستون یا آیتم جدید از repeaterهای `mega_columns` و `items` استفاده کنید؛ داده پس از normalize شدن حذف نمی‌شود.

## راستی‌آزمایی خروجی واقعی

HTML زیر مستقیماً با `BlockRenderer::renderBlock()` تولید شده و HTML دستی نیست:

[دانلود HTML رندر واقعی storefront-v1](../storage/app/storefront-v1-rendered.html)

شاخص‌های خروجی:

- `tb-nav-header--storefront-v1`: یک مورد
- `<b>بالای ۲ میلیون تومان</b>`: یک مورد
- `tb-nav-header-wishlist`: یک مورد
- `tb-mega-menu-col`: چهار ستون در assertion تست canonical
- `tb-mega-menu-footer`: موجود
- `tb-mega-menu-footer-cta`: یک مورد

## نتایج تست

موفق:

```text
./vendor/bin/phpunit tests/Unit/ThemeBuilder/SafheHeaderRenderingTest.php --testdox
OK (9 tests, 69 assertions)
```

همه فایل‌های PHP تغییرکرده با `php -l` بررسی شدند و `No syntax errors detected` گرفتند. `git diff --check` نیز بدون خطا است. اعتبارسنجی catalog آیکون‌های storefront نیز موفق است.

تست‌های Feature زیر در این sandbox قابل اجرا نشدند، چون به MySQL نیاز دارند و سرویس در محیط اجرا در دسترس نبود (`SQLSTATE[HY000] [2002] Connection refused`):

```text
 tests/Feature/Admin/CanvasHeaderPresetsRegisteredTest.php
 tests/Feature/Admin/ThemeCanvasRenderTest.php
```

این دو تست باید در لوکال/CI دارای MySQL با تنظیم `DB_DATABASE=saas_platform_test` اجرا شوند.

## commit و push

- branch: `main`
- commit محلی تغییرات: `542d402`
- remote: `origin` → `https://github.com/safhenokhostweb-art/saas-platform.git`
- وضعیت push در زمان تهیه این گزارش: هنوز انجام نشده و بعد از commit گزارش انجام می‌شود.

## همگام‌سازی و استقرار لوکال

```bash
git fetch origin
git checkout main
git pull --ff-only origin main
composer install --no-interaction --prefer-dist
php artisan migrate
php artisan optimize:clear
php artisan view:clear
php artisan config:clear
php artisan route:clear
php artisan cache:clear
./vendor/bin/phpunit tests/Unit/ThemeBuilder/SafheHeaderRenderingTest.php --testdox
```

برای ثبت/به‌روزرسانی asset در Canvas، migration را اجرا کنید؛ migration با `updateOrInsert` idempotent است:

```bash
php artisan migrate --force
```

پس از آن asset با slug `header-storefront-v1` را در Canvas انتخاب کنید. اگر preset قبلاً با داده قدیمی ذخیره شده، migration را در محیط staging/production اجرا و سپس cache را پاک کنید.

## استقرار سرور

```bash
cd /var/www/saas-platform
git fetch origin
git checkout main
git pull --ff-only origin main
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo systemctl reload php8.4-fpm
```

سپس در مرورگر یک hard refresh انجام دهید (`Ctrl+Shift+R`) و در Live Asset Studio این موارد را بررسی کنید:

1. asset با عنوان «هدر فروشگاهی شماره 1» و slug `header-storefront-v1` فعال باشد.
2. عبارت highlight در topbar به‌صورت bold دیده شود.
3. قلب wishlist در actionها دیده شود.
4. بازکردن «دسته‌بندی کالاها» چهار ستون، subtitle و آیکون‌ها را نشان دهد.
5. footer شامل trust itemها، لینک «مشاهده همه دسته‌بندی‌ها» و CTA «شروع خرید» باشد.

اگر customer-site از package به‌صورت symlink=false استفاده می‌کند، package/commit جدید را طبق سازوکار mirror پروژه در آن repository sync کنید، سپس در customer-site نیز `composer install`/`composer dump-autoload -o` و `php artisan optimize:clear` را اجرا کنید. این تغییرات در این task فقط در مخزن `saas-platform` انجام شده است.
