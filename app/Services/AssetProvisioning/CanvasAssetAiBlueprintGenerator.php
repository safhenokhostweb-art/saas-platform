<?php

namespace App\Services\AssetProvisioning;

use Illuminate\Validation\ValidationException;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

/**
 * Fast local Canvas header blueprint generator.
 *
 * The production VPS has no reliable access to foreign AI providers, so the
 * "quick build with the assistant" button is backed by a deterministic,
 * offline Persian parser: it reads colours, glass/blur, radius, stickiness,
 * menu labels, search/account/cart toggles and the CTA text from the owner's
 * description and produces the exact canonical nav_header block. It never
 * invents external calls and always returns storable Canvas JSON.
 */
class CanvasAssetAiBlueprintGenerator
{
    private const COLOR_WORDS = [
        'مشکی' => '#0f172a',
        'سیاه' => '#0f172a',
        'سفید' => '#ffffff',
        'آبی' => '#2563eb',
        'آبی روشن' => '#38bdf8',
        'قرمز' => '#dc2626',
        'سبز' => '#16a34a',
        'نارنجی' => '#ea580c',
        'زرد' => '#facc15',
        'طلایی' => '#d4af37',
        'نقره‌ای' => '#cbd5e1',
        'بنفش' => '#7c3aed',
        'صورتی' => '#db2777',
        'خاکستری' => '#6b7280',
        'فیروزه‌ای' => '#0d9488',
        'سرمه‌ای' => '#1e3a8a',
    ];

    private const LABEL_ICONS = [
        'صفحه اصلی' => 'house',
        'خانه' => 'house',
        'فروشگاه' => 'store',
        'محصولات' => 'package',
        'خدمات' => 'sparkles',
        'تعرفه' => 'tag',
        'قیمت' => 'tag',
        'تخفیف' => 'badge-percent',
        'وبلاگ' => 'book-open',
        'مقالات' => 'book-open',
        'اخبار' => 'book-open',
        'درباره' => 'info',
        'تماس' => 'phone',
        'پشتیبانی' => 'headphones',
        'سوالات' => 'message-circle',
        'گالری' => 'layout-grid',
        'نمونه کار' => 'layout-grid',
        'داشبورد' => 'layout-grid',
        'حساب' => 'circle-user',
        'ورود' => 'log-in',
        'سبد خرید' => 'shopping-cart',
        'سفارش' => 'package',
        'پیگیری' => 'truck',
        'فرصت شغلی' => 'building',
    ];

    public function __construct(
        private readonly CanvasAssetContentSanitizer $sanitizer,
    ) {}

    /**
     * @return array{blocks: array<int, array>, warnings: array<int, string>, meta: array<string, mixed>, title: string, suggested_slug: string}
     *
     * @throws ValidationException
     */
    public function generate(string $description, string $kind = 'header'): array
    {
        if ($kind !== 'header') {
            throw ValidationException::withMessages([
                'description' => 'دستیار هوشمند فعلاً قالب «هدر» می‌سازد؛ برای فوتر/سکشن از تبدیل JSON استاندارد استفاده کنید.',
            ]);
        }

        $description = $this->normalizeDigits(trim($description));
        if ($description === '') {
            throw ValidationException::withMessages([
                'description' => 'توضیح فارسی قالب را وارد کنید.',
            ]);
        }

        $text = $this->sanitizer->cleanText($description, 1200);
        $lower = mb_strtolower($text, 'UTF-8');
        $warnings = [];

        $quoted = $this->quotedPhrases($text);
        $title = $quoted[0] ?? '';
        if ($title === '' || mb_strlen($title) > 60) {
            $title = $this->containsAny($lower, ['شیشه', 'بلور', 'glass'])
                ? 'هدر شیشه‌ای هوشمند'
                : 'هدر سفارشی هوشمند';
        }

        $dark = $this->containsAny($lower, ['تیره', 'دارک', 'dark', 'مشکی', 'سیاه']);
        $glass = $this->containsAny($lower, ['شیشه', 'بلور', 'glass', 'backdrop', 'نیمه‌شفاف']);
        $gradient = $this->containsAny($lower, ['گرادیان', 'gradient', 'طیف']);
        $search = $this->containsAny($lower, ['جستجو', 'search']);
        $cart = $this->containsAny($lower, ['سبد خرید', 'سبد', 'cart']);
        $account = $this->containsAny($lower, ['حساب کاربری', 'اکانت', 'پروفایل', 'ورود']);
        $sticky = ! $this->containsAny($lower, ['غیرچسبان', 'نچسبان', 'غیر چسبان', 'static', 'ثابت نباشد']);
        $topbar = $this->containsAny($lower, ['نوار بالا', 'تاپ بار', 'topbar', 'نوار بالایی']);

        $hexColors = $this->hexColors($text);
        $namedColor = $this->namedColor($lower);

        $blur = $glass ? 16 : 0;
        if (preg_match('/(?:بلور|blur)[^\d]{0,8}(\d{1,2})/iu', $text, $m)) {
            $blur = max(0, min(40, (int) $m[1]));
        }

        $radius = $glass ? 16 : 0;
        if (preg_match('/(?:گردی|شعاع|رادیوس|radius)[^\d]{0,8}(\d{1,3})/iu', $text, $m)) {
            $radius = max(0, min(40, (int) $m[1]));
        } elseif (! $glass && $this->containsAny($lower, ['مدرن', 'مدرن'])) {
            $radius = 12;
        }

        $bgColor = null;
        $ctaStart = null;
        $ctaEnd = null;

        if ($hexColors !== []) {
            $bgColor = $hexColors[0];
            $ctaStart = $hexColors[1] ?? null;
            $ctaEnd = $hexColors[2] ?? null;
        } elseif ($namedColor !== null) {
            $bgColor = $namedColor;
        }

        if ($dark) {
            $bgColor = $glass ? 'rgba(15, 23, 42, 0.55)' : '#0f172a';
        } elseif ($glass && $bgColor === null) {
            $bgColor = 'rgba(255, 255, 255, 0.52)';
        }

        $textColor = $dark ? '#f8fafc' : '#111827';
        $skin = $glass ? 'glass_nimbus' : 'default';
        $props = SharedHeaderSchema::defaultProps($skin);
        unset($props['_preset_slug']);

        $props['header_skin'] = $skin;
        $props['bg_color'] = $bgColor ?? $props['bg_color'];
        $props['text_color'] = $textColor;
        $props['sticky'] = $sticky;
        $props['sticky_offset'] = $glass && $sticky ? 12 : 0;
        $props['show_search'] = $search;
        $props['show_cart'] = $cart;
        $props['show_account'] = $account;
        $props['topbar_enable'] = $topbar;

        if ($search) {
            $props['search_mode'] = 'icon';
            $props['search_placeholder'] = 'جستجو...';
        }

        if ($glass) {
            $props['ink_color'] = $textColor;
            $props['backdrop_blur'] = $blur;
            $props['glass_bg_opacity'] = $this->glassOpacity($props['bg_color']);
            $props['glass_floating_top'] = 12;
            $props['header_radius'] = $radius;
            $props['drawer_style'] = 'popover';
            $warnings[] = sprintf('افکت شیشه‌ای اعمال شد (بلور %d پیکسل، گردی %d پیکسل).', $blur, $radius);
        } else {
            $props['header_radius'] = $radius;
        }

        if ($dark) {
            $props['drawer_bg'] = '#111827';
            $props['drawer_text'] = '#f8fafc';
        }

        $menu = $this->parseMenu($text);
        if ($menu !== []) {
            $props['nav_links'] = $menu;
            $warnings[] = sprintf('%d آیتم منو از توضیح شما ساخته شد.', count($menu));
        } else {
            $props['nav_links'] = $this->sanitizer->normalizeNavLinks([], $props['nav_links']);
        }

        $brand = $this->parseBrand($text);
        if ($brand !== '') {
            $props['logo_text'] = $brand;
            $props['brand_name'] = $brand;
        }

        $cta = $this->parseCta($text);
        if ($cta !== '') {
            $props['cta_text'] = $cta;
            $props['ctaLabel'] = $cta;
            $props['cta_url'] = '/contact';
            $props['ctaUrl'] = '/contact';
            $props['cta_style'] = $gradient ? 'gradient' : 'primary';

            if ($gradient) {
                $props['cta_color_start'] = $ctaStart ?? '#e20c35';
                $props['cta_color_end'] = $ctaEnd ?? '#c4008d';
                $props['ctaColor'] = $props['cta_color_start'];
            } elseif ($ctaStart !== null) {
                $props['cta_color_start'] = $ctaStart;
                $props['cta_color_end'] = $ctaStart;
            }

            $warnings[] = 'دکمهٔ اقدام «' . $cta . '» ساخته شد.';
        } elseif ($gradient) {
            $props['cta_text'] = 'شروع کنید';
            $props['ctaLabel'] = 'شروع کنید';
            $props['cta_url'] = '/contact';
            $props['ctaUrl'] = '/contact';
            $props['cta_style'] = 'gradient';
            $props['cta_color_start'] = $ctaStart ?? '#e20c35';
            $props['cta_color_end'] = $ctaEnd ?? '#c4008d';
            $props['ctaColor'] = $props['cta_color_start'];
        }

        if ($account) {
            $props['cta2_text'] = 'ورود / ثبت‌نام';
            $props['cta2_url'] = '/login';
        }

        if ($this->containsAny($lower, ['موبایل', 'همبرگری', 'موبایل‌'])) {
            $props['burger_breakpoint'] = 'tablet';
        }

        $props = $this->dropEmpty($props);

        $slugSuffix = substr(md5($text), 0, 8);

        return [
            'blocks' => [[
                'id' => 'hdr_ai_' . $slugSuffix,
                'type' => 'nav_header',
                'props' => $props,
            ]],
            'warnings' => $warnings,
            'meta' => [
                'source' => 'assistant',
                'parsed' => [
                    'glass' => $glass,
                    'dark' => $dark,
                    'gradient' => $gradient,
                    'search' => $search,
                    'cart' => $cart,
                    'account' => $account,
                    'sticky' => $sticky,
                    'topbar' => $topbar,
                    'blur' => $blur,
                    'radius' => $radius,
                    'menu_items' => count($props['nav_links'] ?? []),
                ],
            ],
            'title' => $title,
            'suggested_slug' => 'ai-header-' . $slugSuffix,
        ];
    }

    private function normalizeDigits(string $text): string
    {
        return str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $text
        );
    }

    /**
     * @return array<int, string>
     */
    private function quotedPhrases(string $text): array
    {
        $phrases = [];

        if (preg_match_all('/[«"“\']([^»"”\']{2,60})[»"”\']/u', $text, $matches)) {
            foreach ($matches[1] as $phrase) {
                $clean = $this->sanitizer->cleanText($phrase, 60);
                if ($clean !== '') {
                    $phrases[] = $clean;
                }
            }
        }

        return $phrases;
    }

    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && mb_strpos($haystack, $needle, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function hexColors(string $text): array
    {
        if (! preg_match_all('/#(?:[0-9a-f]{3}|[0-9a-f]{6})\b/i', $text, $matches)) {
            return [];
        }

        $colors = [];
        foreach ($matches[0] as $color) {
            $clean = $this->sanitizer->cleanColor($color);
            if ($clean !== null && ! in_array($clean, $colors, true)) {
                $colors[] = $clean;
            }
        }

        return $colors;
    }

    private function namedColor(string $lower): ?string
    {
        foreach (self::COLOR_WORDS as $word => $color) {
            if (mb_strpos($lower, $word, 0, 'UTF-8') !== false) {
                return $color;
            }
        }

        return null;
    }

    private function glassOpacity(string $color): int
    {
        $alpha = $this->sanitizer->colorAlpha($color);

        if ($alpha >= 1.0) {
            return 52;
        }

        return max(10, min(95, (int) round($alpha * 100)));
    }

    /**
     * @return array<int, array{label: string, url: string, icon: string}>
     */
    private function parseMenu(string $text): array
    {
        $segment = '';

        if (preg_match('/منو(?:ی)?\s*(?:[:：]|شامل|با)\s*(.+)$/u', $text, $m)) {
            $segment = $m[1];
        } elseif (preg_match('/منو(?:ی)?\s+(.+)$/u', $text, $m)) {
            $segment = $m[1];
        }

        if ($segment === '') {
            return [];
        }

        $segment = preg_split('/(?:و\s+|با\s+)?(?:دکمه|جستجو|search|cta)/iu', $segment)[0] ?? $segment;
        $segment = preg_split('/[.؛;!?؟\n]/u', $segment)[0] ?? $segment;
        $parts = preg_split('/[,،|]+/u', $segment) ?: [];

        $expanded = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            foreach (preg_split('/\s+و\s+/u', $part) ?: [$part] as $piece) {
                $piece = $this->sanitizer->cleanText($piece, 40);
                if ($piece !== '') {
                    $expanded[] = $piece;
                }
            }
        }

        if (count($expanded) < 2) {
            return [];
        }

        $links = [];
        foreach ($expanded as $label) {
            $links[] = [
                'label' => $label,
                'url' => $this->urlForLabel($label),
                'icon' => $this->iconForLabel($label),
            ];
        }

        return $this->sanitizer->normalizeNavLinks($links, [], 10);
    }

    private function urlForLabel(string $label): string
    {
        $map = [
            'خانه' => '/',
            'صفحه اصلی' => '/',
            'فروشگاه' => '/shop',
            'محصولات' => '/shop',
            'تعرفه' => '/pricing',
            'قیمت' => '/pricing',
            'وبلاگ' => '/blog',
            'مقالات' => '/blog',
            'درباره' => '/about',
            'تماس' => '/contact',
            'پشتیبانی' => '/contact',
            'سبد خرید' => '/cart',
            'حساب' => '/account',
        ];

        foreach ($map as $word => $url) {
            if (mb_strpos($label, $word, 0, 'UTF-8') !== false) {
                return $url;
            }
        }

        return '/';
    }

    private function iconForLabel(string $label): string
    {
        foreach (self::LABEL_ICONS as $word => $icon) {
            if (mb_strpos($label, $word, 0, 'UTF-8') !== false) {
                return $icon;
            }
        }

        return 'arrow-left';
    }

    private function parseBrand(string $text): string
    {
        if (preg_match('/برند(?:ی|ِ)?\s*(?:[:：]|به نام|با نام)\s*[«"“\']?([^»"”\'.,،؛\n]{2,40})/u', $text, $m)) {
            return $this->sanitizer->cleanText($m[1], 40);
        }

        return '';
    }

    private function parseCta(string $text): string
    {
        if (preg_match('/دکمه(?:ٔ|ه|ی)?\s*(?:[:：\-–]|با متن|با عنوان)?\s*[«"“\']([^»"”\']{2,30})[»"”\']/u', $text, $m)) {
            return $this->sanitizer->cleanText($m[1], 30);
        }

        if (preg_match('/(?:دکمه|cta|CTA)\s*[:：\-–]?\s*([^\n.,،؛]{2,30})/u', $text, $m)) {
            $phrase = trim($m[1]);
            $phrase = preg_split('/\s+و\s+/u', $phrase)[0] ?? $phrase;
            $candidate = $this->sanitizer->cleanText($phrase, 30);
            if ($candidate !== '' && ! in_array($candidate, ['را', 'با', 'و', 'برای'], true)) {
                return $candidate;
            }
        }

        if (preg_match('/دکمه\s+(?:به نام\s+)?([^\n.،؛]{2,30})/u', $text, $m)) {
            return $this->sanitizer->cleanText($m[1], 30);
        }

        return '';
    }

    private function dropEmpty(array $props): array
    {
        return array_filter($props, function ($value) {
            if ($value === null || $value === '' || $value === []) {
                return false;
            }

            return true;
        });
    }
}
