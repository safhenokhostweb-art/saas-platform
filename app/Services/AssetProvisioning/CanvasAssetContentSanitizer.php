<?php

namespace App\Services\AssetProvisioning;

/**
 * Shared text / URL / icon / color sanitizer for Canvas asset intake.
 *
 * Elementor exports (and hand-written payloads) routinely carry WordPress
 * shortcodes, foreign landing-page links, icon-font class names and
 * non-UTF-8 bytes. Every value that reaches a Canvas preset must be neutral
 * before it is stored, so both the Elementor converter and the flexible
 * payload normalizer go through this single implementation.
 */
class CanvasAssetContentSanitizer
{
    /** Domains of the template shops that must never leak into a Canvas asset. */
    public const BLOCKED_HOSTS = ['proelement.ir', 'shomastudio.ir'];

    /**
     * Font-icon / eicon class tokens mapped onto the internal SVG catalog
     * (packages/saas-platform/modules/theme-runtime/resources/icons).
     *
     * @var array<string, string>
     */
    private const ICONS = [
        'home' => 'house',
        'house' => 'house',
        'homepage' => 'house',
        'cart' => 'shopping-cart',
        'cart-icon' => 'shopping-cart',
        'shopping-cart' => 'shopping-cart',
        'basket' => 'shopping-basket',
        'shopping-basket' => 'shopping-basket',
        'bag' => 'shopping-bag',
        'shopping-bag' => 'shopping-bag',
        'shop' => 'store',
        'store' => 'store',
        'storefront' => 'store',
        'package' => 'package',
        'box' => 'box',
        'truck' => 'truck',
        'shipping' => 'truck',
        'credit-card' => 'credit-card',
        'wallet' => 'wallet',
        'banknote' => 'banknote',
        'coins' => 'coins',
        'receipt' => 'receipt',
        'tag' => 'tag',
        'tags' => 'tags',
        'price' => 'tag',
        'pricing' => 'tag',
        'percent' => 'percent',
        'discount' => 'badge-percent',
        'sale' => 'badge-percent',
        'offer' => 'badge-percent',
        'gift' => 'gift',
        'barcode' => 'barcode',
        'product' => 'package',
        'book' => 'book-open',
        'book-open' => 'book-open',
        'blog' => 'book-open',
        'news' => 'book-open',
        'article' => 'file-text',
        'file' => 'file-text',
        'file-text' => 'file-text',
        'phone' => 'phone',
        'call' => 'phone',
        'telephone' => 'phone',
        'headset' => 'headphones',
        'headphones' => 'headphones',
        'support' => 'headphones',
        'user' => 'user',
        'users' => 'user',
        'account' => 'circle-user',
        'profile' => 'circle-user',
        'circle-user' => 'circle-user',
        'login' => 'log-in',
        'log-in' => 'log-in',
        'sign-in' => 'log-in',
        'search' => 'search',
        'loupe' => 'search',
        'mail' => 'mail',
        'email' => 'mail',
        'envelope' => 'mail',
        'contact' => 'contact',
        'info' => 'info',
        'star' => 'star',
        'heart' => 'heart',
        'grid' => 'layout-grid',
        'layout' => 'layout-grid',
        'dashboard' => 'layout-grid',
        'menu' => 'menu',
        'bars' => 'menu',
        'close' => 'x',
        'times' => 'x',
        'chevron-down' => 'chevron-down',
        'chevron-left' => 'chevron-left',
        'chevron-right' => 'chevron-right',
        'arrow-left' => 'arrow-left',
        'arrow-right' => 'arrow-right',
        'arrow-up' => 'arrow-up',
        'arrow-down' => 'arrow-down',
        'map-marker' => 'map-pin',
        'map-pin' => 'map-pin',
        'location' => 'map-pin',
        'globe' => 'globe',
        'world' => 'globe',
        'building' => 'building',
        'company' => 'building',
        'plane' => 'plane',
        'car' => 'car',
        'clock' => 'clock',
        'time' => 'clock',
        'calendar' => 'calendar',
        'download' => 'download',
        'upload' => 'upload',
        'link' => 'link',
        'external-link' => 'external-link',
        'settings' => 'settings',
        'shield' => 'shield',
        'lock' => 'lock',
        'eye' => 'eye',
        'filter' => 'filter',
        'plus' => 'plus',
        'minus' => 'minus',
        'check' => 'check',
        'trash' => 'trash-2',
        'delete' => 'trash-2',
        'send' => 'send',
        'message' => 'message-circle',
        'sparkles' => 'sparkles',
        'gem' => 'gem',
        'crown' => 'crown',
        'flag' => 'flag',
        'compass' => 'compass',
        'navigation' => 'navigation',
        'route' => 'route',
        'handshake' => 'handshake',
        'trending-up' => 'trending-up',
        'chart' => 'chart-column',
        'instagram' => 'instagram',
        'telegram' => 'send',
        'whatsapp' => 'message-circle',
    ];

    /** CSS colour keywords accepted as-is. */
    private const NAMED_COLORS = [
        'transparent', 'white', 'black', 'red', 'blue', 'green', 'gray', 'grey',
        'orange', 'purple', 'yellow', 'pink', 'silver', 'gold', 'navy', 'teal',
        'brown', 'currentcolor', 'inherit', 'initial', 'unset', 'revert', 'revert-layer',
        'none',
    ];

    public function cleanText(mixed $value, int $limit = 120): string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return '';
        }

        // Windows-1256 / mixed-encoding exports are converted instead of
        // reaching json_encode() (which would fail with a 500).
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = strip_tags($value);
        $value = $this->stripShortcodes($value);
        $value = str_replace(["\u{200b}", "\u{feff}", "\u{00a0}"], [' ', '', ' '], $value);
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value);

        if ($limit > 0 && mb_strlen($value, 'UTF-8') > $limit) {
            $value = rtrim(mb_substr($value, 0, $limit, 'UTF-8'), " \t\n\r\0\x0B.,،;");
        }

        return $value;
    }

    /**
     * Removes WordPress / Elementor shortcodes, including unbalanced leftovers
     * such as a truncated "[elementor-tag id=...".
     */
    public function stripShortcodes(string $text): string
    {
        $text = preg_replace('/\[elementor-tag\b[^\]]*\]?/iu', ' ', $text) ?? $text;
        $text = preg_replace('/\[elementor-[a-z0-9_-]+\b[^\]]*\]?/iu', ' ', $text) ?? $text;
        $text = preg_replace('/\[\/?[a-z][a-z0-9_-]*(?:\s[^\[\]]*)?\]/iu', ' ', $text) ?? $text;

        return $text;
    }

    /**
     * Keeps internal links intact, rewrites foreign template-shop links to the
     * site root and neutralises script/data URLs.
     */
    public function sanitizeUrl(mixed $value, string $fallback = '#'): string
    {
        if (is_array($value)) {
            $value = $value['url'] ?? '';
        }

        if (! is_string($value)) {
            return $fallback;
        }

        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        $value = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = $this->stripShortcodes($value);
        $value = trim(preg_replace('/\s+/u', '', $value) ?? $value);

        if ($value === '' || $value === '#') {
            return $fallback;
        }

        if (preg_match('/^(javascript|data|vbscript|file):/i', $value)) {
            return $fallback;
        }

        $host = parse_url($value, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $host = strtolower($host);

            foreach (self::BLOCKED_HOSTS as $blocked) {
                if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                    return '/';
                }
            }

            return $value;
        }

        if (! str_starts_with($value, '/') && ! str_starts_with($value, '#')) {
            $value = '/' . ltrim($value, './');
        }

        return $value;
    }

    /**
     * Maps an eicon / Font Awesome class (or an already valid internal name)
     * to an icon that exists in the internal SVG catalog. Unknown classes are
     * dropped instead of leaking a font dependency into the site.
     */
    public function mapIcon(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value['value'] ?? $value['class'] ?? '';
        }

        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $raw = strtolower(trim($value));
        $raw = str_replace(['eicon-', 'elementor-icon', 'icon-'], '', $raw);
        $tokens = preg_split('/\s+/', $raw) ?: [];

        foreach ($tokens as $token) {
            $token = trim($token, " \t\n\r\0\x0B\"'");
            if ($token === '') {
                continue;
            }

            $token = preg_replace('/^fa[srlb]?-/', '', $token) ?? $token;
            $token = preg_replace('/^fa[srlb]$/', '', $token) ?? $token;
            $token = ltrim($token, '-');

            if ($token === '' || in_array($token, ['solid', 'regular', 'light', 'brands', 'far', 'fas', 'fab', 'fal'], true)) {
                continue;
            }

            if (isset(self::ICONS[$token])) {
                return self::ICONS[$token];
            }

            // Combined classes such as "fa-solid fa-arrow-left" are already
            // split; a remaining token may still be a valid internal name.
            if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $token) && isset(self::ICONS[$token])) {
                return self::ICONS[$token];
            }
        }

        return '';
    }

    /**
     * Detects a leading icon-font token inside a menu label, returns the icon
     * and the label with the class removed.
     *
     * @return array{0: string, 1: string}
     */
    public function extractIconFromLabel(string $label): array
    {
        $icon = '';
        $tokens = preg_split('/\s+/', trim($label)) ?: [];
        $kept = [];

        foreach ($tokens as $token) {
            if ($icon === '' && preg_match('/^(eicon-|fa[srlb]?-|fa[srlb]$|icon-)/i', $token)) {
                $mapped = $this->mapIcon($token);
                if ($mapped !== '') {
                    $icon = $mapped;
                    continue;
                }
            }

            $kept[] = $token;
        }

        $clean = $this->cleanText(implode(' ', $kept), 60);

        return [$icon, $clean];
    }

    /**
     * Accepts hex / rgb / rgba / hsl / known keyword colours only.
     */
    public function cleanColor(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($value === '') {
            return null;
        }

        $lower = strtolower($value);

        if (in_array($lower, self::NAMED_COLORS, true)) {
            return $lower === 'currentcolor' ? 'currentColor' : $lower;
        }

        if (preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)) {
            return $value;
        }

        if (strlen($value) <= 512 && ! preg_match('/[;{}<>]/', $value) && $this->hasBalancedParens($value)) {
            if (preg_match('/^(?:rgb|hsl|hwb|lab|lch|oklab|oklch|color|color-mix)a?\(.+\)$/i', $value)) {
                return $value;
            }

            if (preg_match('/^(?:repeating-)?(?:linear|radial|conic)-gradient\(.+\)$/i', $value)) {
                return $value;
            }

            if (preg_match('/^var\(\s*--[a-z0-9_-]+(?:\s*,\s*.+)?\s*\)$/i', $value)) {
                return $value;
            }
        }

        return null;
    }

    private function hasBalancedParens(string $value): bool
    {
        $depth = 0;
        $len = strlen($value);
        for ($i = 0; $i < $len; $i++) {
            if ($value[$i] === '(') {
                $depth++;
            } elseif ($value[$i] === ')') {
                $depth--;
                if ($depth < 0) {
                    return false;
                }
            }
        }

        return $depth === 0;
    }

    /**
     * Parses an alpha channel out of rgba()/hsla() and #rrggbbaa colours.
     */
    public function colorAlpha(mixed $value): float
    {
        if (! is_string($value)) {
            return 1.0;
        }

        $value = trim($value);

        if (preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})$/i', $value, $m)) {
            return hexdec($m[2]) / 255;
        }

        if (preg_match('/^#([0-9a-f]{3})([0-9a-f])$/i', $value, $m)) {
            return hexdec($m[2] . $m[2]) / 255;
        }

        if (preg_match('/^rgba?\(([^)]+)\)$/i', $value, $m)) {
            $parts = array_map('trim', explode(',', $m[1]));
            if (count($parts) >= 4) {
                $alpha = $parts[3];
                if (str_ends_with($alpha, '%')) {
                    return max(0.0, min(1.0, ((float) $alpha) / 100));
                }

                return max(0.0, min(1.0, (float) $alpha));
            }

            if (preg_match('/\/\s*([0-9.]+)%?$/', $m[1], $alphaMatch)) {
                $alpha = (float) $alphaMatch[1];
                if (str_ends_with($m[1], '%')) {
                    $alpha /= 100;
                }

                return max(0.0, min(1.0, $alpha));
            }
        }

        if (in_array(strtolower($value), ['transparent'], true)) {
            return 0.0;
        }

        return 1.0;
    }

    /**
     * Normalizes a list of nav links: label, internal URL and internal icon.
     *
     * @param  array<int, mixed>  $links
     * @param  array<int, mixed>  $defaults
     * @return array<int, array{label: string, url: string, icon: string}>
     */
    public function normalizeNavLinks(mixed $links, array $defaults = [], int $max = 12): array
    {
        $normalized = [];
        $seen = [];

        if (is_array($links)) {
            foreach ($links as $link) {
                if (! is_array($link)) {
                    continue;
                }

                $label = $this->cleanText($link['label'] ?? $link['title'] ?? $link['text'] ?? $link['menu_title'] ?? '', 40);
                [$labelIcon, $label] = $this->extractIconFromLabel($label);
                $url = $this->sanitizeUrl($link['url'] ?? $link['link'] ?? $link['href'] ?? '#');

                if ($label === '') {
                    continue;
                }

                $key = mb_strtolower($label) . '|' . $url;
                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $icon = $this->mapIcon($link['icon'] ?? '') ?: $labelIcon;

                $item = ['label' => $label, 'url' => $url, 'icon' => $icon];
                if (! empty($link['active'])) {
                    $item['active'] = true;
                }
                if (! empty($link['has_mega']) || ! empty($link['mega_enabled'])) {
                    $item['has_mega'] = true;
                    $item['mega_enabled'] = true;
                } else {
                    $item['has_mega'] = false;
                }
                if (isset($link['mega_columns']) && is_array($link['mega_columns'])) {
                    $item['mega_columns'] = $link['mega_columns'];
                }
                if (isset($link['mega_promo_cards']) && is_array($link['mega_promo_cards'])) {
                    $item['mega_promo_cards'] = $link['mega_promo_cards'];
                }
                foreach (['mega_title', 'mega_subtitle', 'mega_banner_image', 'mega_banner_url', 'mega_banner_text', 'mega_banner_cta', 'mega_mobile_behavior'] as $megaStrKey) {
                    if (isset($link[$megaStrKey]) && is_string($link[$megaStrKey]) && $link[$megaStrKey] !== '') {
                        $item[$megaStrKey] = $link[$megaStrKey];
                    }
                }
                if (array_key_exists('mega_show_desktop', $link)) {
                    $item['mega_show_desktop'] = (bool) $link['mega_show_desktop'];
                }

                $normalized[] = $item;

                if (count($normalized) >= $max) {
                    break;
                }
            }
        }

        if ($normalized !== []) {
            return $normalized;
        }

        foreach ($defaults as $link) {
            if (! is_array($link)) {
                continue;
            }

            $label = $this->cleanText($link['label'] ?? '', 40);
            if ($label === '') {
                continue;
            }

                $normalized[] = [
                'label' => $label,
                'url' => $this->sanitizeUrl($link['url'] ?? '#'),
                'icon' => $this->mapIcon($link['icon'] ?? ''),
            ];
        }

        return $normalized;
    }

    /**
     * ADR-091: a header repeater (social_links, nav_links, topbar_links, …) as
     * a plain indexed array of item objects. A converted or imported header can
     * carry the list as a JSON string, a bag of scalars, or a PHP associative
     * array that serialises to a JSON *object*; the Inspector's x-for throws on
     * a non-iterable or scalar item and the whole Content tab goes with it.
     *
     * Each item is guaranteed to hold a value for every field the schema
     * declares, so an added item always has valid defaults (a social item keeps
     * network / url / label / icon) and no control ever reads `undefined`.
     *
     * @param  array<string, array<string, mixed>>  $fields  the schema's item fields
     * @return array<int, array<string, mixed>>
     */
    public function normalizeRepeaterItems(mixed $items, array $fields, int $max = 50): array
    {
        if (is_string($items)) {
            $decoded = json_decode($items, true);
            $items = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }
        if (! is_array($items)) {
            return [];
        }

        $normalized = [];
        $firstField = array_key_first($fields);

        // A keyed bag is still a list: only its values matter, in stored order.
        foreach (array_values($items) as $item) {
            if (is_string($item) || is_int($item) || is_float($item)) {
                $item = $firstField !== null ? [$firstField => $item] : [];
            }
            if (! is_array($item)) {
                continue;
            }

            $row = $item;
            foreach ($fields as $key => $field) {
                if (! array_key_exists($key, $row)) {
                    $row[$key] = $field['default'] ?? '';
                }
            }

            $normalized[] = $row;

            if (count($normalized) >= $max) {
                break;
            }
        }

        return $normalized;
    }

    /**
     * Sanitize inline SVG geometry for brand logos and custom icons without
     * letting cleanText() strip the SVG elements.
     */
    public function cleanSvg(mixed $value, int $maxLength = 65535): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        if (! preg_match('/<svg\b[^>]*>.*?<\/svg>/is', $value, $match)) {
            return '';
        }

        $svg = $match[0];
        $svg = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $svg) ?? '';
        $svg = preg_replace('/<foreignObject\b[^>]*>.*?<\/foreignObject>/is', '', $svg) ?? $svg;
        $svg = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $svg) ?? $svg;
        $svg = preg_replace('/\b(?:href|xlink:href|src)\s*=\s*(?:"\s*(?:javascript|vbscript|data:text\/html)[^"]*"|\'\s*(?:javascript|vbscript|data:text\/html)[^\']*\')/i', '', $svg) ?? $svg;
        $svg = trim($svg);

        if (mb_strlen($svg) > $maxLength) {
            return '';
        }

        return $svg;
    }

    /**
     * Platform assets are built for Persian businesses and always default to RTL
     * on conversion, regardless of English/Latin strings or dir="ltr" in source
     * code. Users can still switch a block explicitly in the Canvas inspector.
     */
    public function detectDirection(string $text, string $html = ''): string
    {
        return 'rtl';
    }

    /**
     * Sanitize Full-Fidelity custom HTML while keeping all structural tags,
     * classes, SVGs, inputs, labels, hidden attributes, data-*, and aria-*.
     */
    public function sanitizeCustomHtml(mixed $value, int $maxLength = 400000): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $html = mb_substr($value, 0, $maxLength);
        $html = str_replace("\0", '', $html);
        // Unwrap full HTML documents so <head>/<title>/<meta>/<link> never leak
        // visible text (e.g. page <title>) inside a scoped block container.
        if (preg_match('/<body\b[^>]*>(.*?)<\/body>/is', $html, $bodyMatch)) {
            $html = $bodyMatch[1];
        } else {
            $html = (string) preg_replace('#<!doctype\b[^>]*>#i', '', $html);
            $html = (string) preg_replace('#<head\b[^>]*>.*?</head>#is', '', $html);
            $html = (string) preg_replace('#<title\b[^>]*>.*?</title>#is', '', $html);
            $html = (string) preg_replace('#</?(?:html|body|meta|link)\b[^>]*>#i', '', $html);
        }
        $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        $html = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);
        $html = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = (string) preg_replace('/\b(href|src)\s*=\s*("|\')\s*(?:javascript|vbscript|data:text\/html):[^"\']*\2/i', '$1=$2#$2', $html);

        return trim($html);
    }

    /**
     * Sanitize Full-Fidelity custom JS without altering valid client logic.
     */
    public function sanitizeCustomJs(mixed $value, int $maxLength = 200000): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $js = mb_substr($value, 0, $maxLength);
        $js = str_replace("\0", '', $js);
        $js = (string) preg_replace('#<\s*/\s*script#i', '<\/script', $js);

        return trim($js);
    }
}
