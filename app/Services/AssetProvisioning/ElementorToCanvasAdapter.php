<?php

namespace App\Services\AssetProvisioning;

use InvalidArgumentException;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

/**
 * Converts a raw Elementor document (page / container / template export) into
 * a canonical Canvas \`nav_header\` block.
 *
 * Elementor stores design decisions in nested \`settings\` bags and embeds
 * WordPress shortcodes, icon-font classes and the template shop's external
 * links. The Canvas runtime understands none of that, so this adapter:
 *
 *  - detects Elementor by \`elType\` / \`widgetType\` / \`elements\` shape,
 *  - extracts the background colour, backdrop blur, corner radius, menu items,
 *    search box, action button and the mobile navigation hints,
 *  - sanitises shortcodes, foreign links and icon-font classes into the
 *    internal SVG icon catalog,
 *  - returns canonical { id, type: "nav_header", props: {...} } blocks that
 *    are directly storable in \`canvas_header_presets.blocks\`.
 */
class ElementorToCanvasAdapter
{
    private const MAX_NODES = 4000;
    private const MAX_DEPTH = 40;

    /** @var array<int, array{depth: int, elType: string, widgetType: string, settings: array, trail: array}> */
    private array $nodes = [];

    /** @var array<int, string> */
    private array $warnings = [];

    private int $shortcodesRemoved = 0;
    private int $blockedLinks = 0;
    private int $iconsMapped = 0;

    public function __construct(
        private readonly CanvasAssetContentSanitizer $sanitizer,
    ) {}

    /**
     * True when the payload is an Elementor document or a single Elementor
     * element (container / widget).
     */
    public function supports(mixed $payload): bool
    {
        if (! is_array($payload) || $payload === []) {
            return false;
        }

        if ($this->looksLikeNode($payload)) {
            return true;
        }

        foreach (['elements', 'content'] as $key) {
            if (! isset($payload[$key]) || ! is_array($payload[$key])) {
                continue;
            }

            foreach ($payload[$key] as $child) {
                if (is_array($child) && $this->looksLikeNode($child)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{blocks: array<int, array>, warnings: array<int, string>, meta: array<string, mixed>}
     *
     * @throws InvalidArgumentException when the payload has no Elementor structure
     */
    public function convert(mixed $payload): array
    {
        if (! is_array($payload) || $payload === []) {
            throw new InvalidArgumentException('دادهٔ المنتور خالی یا نامعتبر است.');
        }

        $this->nodes = [];
        $this->warnings = [];
        $this->shortcodesRemoved = 0;
        $this->blockedLinks = 0;
        $this->iconsMapped = 0;

        $roots = $this->roots($payload);
        if ($roots === []) {
            throw new InvalidArgumentException('ساختار المنتور در این JSON شناسایی نشد؛ فایل باید شامل elType/elements باشد.');
        }

        foreach ($roots as $root) {
            $this->collect($root, 0);
        }

        if ($this->nodes === []) {
            throw new InvalidArgumentException('هیچ عنصر قابل تبدیل در فایل المنتور پیدا نشد.');
        }

        $background = $this->firstColor(['background_color', '_background_color', 'bg_color', 'background_color_b', 'background_overlay_color']);
        $textColor = $this->firstColor(['title_color', 'text_color', '_text_color', 'menu_color', 'color']);
        $blur = $this->detectBlur();
        $radius = $this->detectRadius();
        $sticky = $this->detectSticky();
        $alpha = $background !== null ? $this->sanitizer->colorAlpha($background) : 1.0;

        $links = $this->extractMenuLinks();
        $linksFromFile = $links !== [];
        if (! $linksFromFile) {
            $links = $this->sanitizer->normalizeNavLinks([], SharedHeaderSchema::defaultProps()['nav_links']);
            $this->warnings[] = 'آیتم منو در فایل المنتور یافت نشد؛ منوی استاندارد Canvas جایگزین شد.';
        }

        [$logoImage, $logoAlt] = $this->extractLogo();
        $logoText = $this->extractBrandText();
        $buttons = $this->extractButtons();
        $hasSearch = $this->detectSearch();
        $searchPlaceholder = $this->firstText(['search_placeholder', 'placeholder', 'input_placeholder']);
        $mobileDetected = $this->detectMobile();

        $skin = ($blur >= 4 && $alpha < 0.95) ? 'glass_nimbus' : 'default';
        $props = SharedHeaderSchema::defaultProps($skin);

        // A converted asset is its own preset; it must never inherit the
        // built-in glass preset slug (which drives its paid grant identity).
        unset($props['_preset_slug']);

        $props['header_skin'] = $skin;
        $props['nav_links'] = $links;
        $props['sticky'] = $sticky;
        $props['sticky_offset'] = $skin === 'glass_nimbus' ? 12 : 0;
        $props['burger_breakpoint'] = count($links) > 5 ? 'tablet' : 'mobile';
        $props['drawer_style'] = $skin === 'glass_nimbus' ? 'popover' : 'side';
        $props['show_search'] = $hasSearch;

        if ($hasSearch) {
            $props['search_mode'] = 'icon';
            $props['search_placeholder'] = $searchPlaceholder !== '' ? $searchPlaceholder : 'جستجو...';
        }

        if ($background !== null) {
            $props['bg_color'] = $background;
        }

        if ($textColor !== null) {
            $props['text_color'] = $textColor;
        }

        if ($skin === 'glass_nimbus') {
            $props['ink_color'] = $props['text_color'];
            $props['backdrop_blur'] = max(4, min(40, $blur));
            $props['glass_bg_opacity'] = max(0, min(100, (int) round($alpha * 100)));
            $props['header_radius'] = $radius > 0 ? max(4, min(40, $radius)) : 16;
            $props['glass_floating_top'] = 12;
            $this->warnings[] = sprintf(
                'افکت شیشه‌ای شناسایی شد: بلور %d پیکسل، شفافیت %d%% و گردی گوشه %d پیکسل.',
                $props['backdrop_blur'],
                $props['glass_bg_opacity'],
                $props['header_radius']
            );
        } elseif ($radius > 0) {
            $props['header_radius'] = max(0, min(40, $radius));
        }

        if ($logoImage !== '') {
            $props['logo_image'] = $logoImage;
            $props['logo_alt'] = $logoAlt !== '' ? $logoAlt : ($logoText !== '' ? $logoText : 'لوگو');
        }

        if ($logoText !== '') {
            $props['logo_text'] = $logoText;
            $props['brand_name'] = $logoText;
        }

        if ($buttons !== []) {
            $primary = $buttons[0];
            $props['cta_text'] = $primary['text'];
            $props['cta_url'] = $primary['url'];
            $props['ctaLabel'] = $primary['text'];
            $props['ctaUrl'] = $primary['url'];
            $props['cta_style'] = $primary['style'];

            if ($primary['color_start'] !== '') {
                $props['cta_color_start'] = $primary['color_start'];
                $props['cta_color_end'] = $primary['color_end'] !== '' ? $primary['color_end'] : $primary['color_start'];
                $props['ctaColor'] = $primary['color_start'];
            }

            if (isset($buttons[1])) {
                $props['cta2_text'] = $buttons[1]['text'];
                $props['cta2_url'] = $buttons[1]['url'];
                $props['cta2_style'] = $buttons[1]['style'] === 'gradient' ? 'primary' : $buttons[1]['style'];
            }

            $this->warnings[] = 'دکمهٔ اقدام هدر از فایل استخراج شد: «' . $primary['text'] . '».';
        }

        if ($mobileDetected) {
            $this->warnings[] = 'تنظیمات منوی موبایل فایل المنتور شناسایی و به کشوی موبایل Canvas نگاشت شد.';
        }

        if ($this->shortcodesRemoved > 0) {
            $this->warnings[] = sprintf('شورت‌کدهای وردپرس/المنتور پاک‌سازی شد (%d مورد).', $this->shortcodesRemoved);
        }

        if ($this->blockedLinks > 0) {
            $this->warnings[] = sprintf('لینک‌های دامنهٔ فروشگاه قالب به مسیر داخلی «/» تغییر کرد (%d مورد).', $this->blockedLinks);
        }

        if ($this->iconsMapped > 0) {
            $this->warnings[] = sprintf('%d آیکون فونت به آیکون SVG داخلی نگاشت شد.', $this->iconsMapped);
        }

        if ($linksFromFile) {
            $this->warnings[] = sprintf('%d آیتم منو از فایل استخراج شد.', count($links));
        }

        $title = $this->deriveTitle($payload, $logoText);
        $slugSuffix = substr(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $title))) ?? '', 0, 40);
        $slugSuffix = trim((string) $slugSuffix, '-');

        $block = [
            'id' => 'hdr_' . ($slugSuffix !== '' ? $slugSuffix : 'elementor_' . substr(md5((string) json_encode($props)), 0, 8)),
            'type' => 'nav_header',
            'props' => $props,
        ];

        return [
            'blocks' => [$block],
            'warnings' => array_values(array_unique($this->warnings)),
            'meta' => [
                'source' => 'elementor',
                'element_count' => count($this->nodes),
                'title' => $title,
                'background' => $background,
                'backdrop_blur' => $blur,
                'radius' => $radius,
                'nav_items' => count($links),
                'has_search' => $hasSearch,
                'has_cta' => $buttons !== [],
                'mobile_detected' => $mobileDetected,
                'sanitized_shortcodes' => $this->shortcodesRemoved,
                'rewritten_links' => $this->blockedLinks,
                'mapped_icons' => $this->iconsMapped,
            ],
        ];
    }

    private function looksLikeNode(array $node): bool
    {
        if (isset($node['elType']) || isset($node['widgetType'])) {
            return true;
        }

        return isset($node['elements']) && is_array($node['elements']) && (isset($node['settings']) || isset($node['id']));
    }

    /**
     * @return array<int, array>
     */
    private function roots(array $payload): array
    {
        if ($this->looksLikeNode($payload)) {
            return [$payload];
        }

        foreach (['elements', 'content'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                $roots = array_values(array_filter($payload[$key], fn ($child) => is_array($child) && $this->looksLikeNode($child)));
                if ($roots !== []) {
                    return $roots;
                }
            }
        }

        return [];
    }

    private function collect(array $node, int $depth, array $trail = []): void
    {
        if (count($this->nodes) >= self::MAX_NODES || $depth > self::MAX_DEPTH) {
            return;
        }

        $settings = isset($node['settings']) && is_array($node['settings']) ? $node['settings'] : [];

        $this->nodes[] = [
            'depth' => $depth,
            'elType' => strtolower((string) ($node['elType'] ?? '')),
            'widgetType' => strtolower((string) ($node['widgetType'] ?? '')),
            'settings' => $settings,
            'trail' => $trail,
        ];

        $children = [];
        if (isset($node['elements']) && is_array($node['elements'])) {
            $children = $node['elements'];
        } elseif (isset($node['content']) && is_array($node['content'])) {
            $children = $node['content'];
        }

        $id = (string) ($node['id'] ?? '');
        foreach ($children as $child) {
            if (is_array($child)) {
                $this->collect($child, $depth + 1, array_merge($trail, [$id]));
            }
        }
    }

    /**
     * Flattens one settings bag into key/value pairs (up to three levels).
     *
     * @return array<int, array{0: string, 1: mixed}>
     */
    private function flatten(array $settings, int $depth = 0): array
    {
        $pairs = [];

        foreach ($settings as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if (is_array($value)) {
                if ($depth < 2) {
                    foreach ($this->flatten($value, $depth + 1) as $pair) {
                        $pairs[] = $pair;
                    }
                }

                continue;
            }

            $pairs[] = [$key, $value];
        }

        return $pairs;
    }

    private function firstColor(array $keys): ?string
    {
        foreach ($this->nodes as $node) {
            foreach ($keys as $key) {
                if (! array_key_exists($key, $node['settings'])) {
                    continue;
                }

                $color = $this->sanitizer->cleanColor($node['settings'][$key]);
                if ($color !== null) {
                    return $color;
                }
            }
        }

        return null;
    }

    private function firstText(array $keys): string
    {
        foreach ($this->nodes as $node) {
            foreach ($keys as $key) {
                if (! isset($node['settings'][$key]) || is_array($node['settings'][$key])) {
                    continue;
                }

                $text = $this->text($node['settings'][$key], 60);
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return '';
    }

    private function detectBlur(): int
    {
        $max = 0;

        foreach ($this->nodes as $node) {
            foreach ($this->flatten($node['settings']) as [$key, $value]) {
                $lower = strtolower($key);

                if (is_numeric($value) && str_contains($lower, 'blur')) {
                    $max = max($max, (int) round((float) $value));
                    continue;
                }

                if (is_array($value) || ! is_string($value)) {
                    continue;
                }

                if (preg_match_all('/blur\s*\(\s*([0-9]+(?:\.[0-9]+)?)\s*px\s*\)/i', $value, $matches)) {
                    foreach ($matches[1] as $px) {
                        $max = max($max, (int) round((float) $px));
                    }
                }
            }

            // Elementor Pro store-form for backdrop filters.
            $filter = $node['settings']['backdrop_filter'] ?? null;
            if (is_array($filter)) {
                $size = $filter['size'] ?? $filter['blur'] ?? null;
                if (is_numeric($size)) {
                    $max = max($max, (int) round((float) $size));
                }
            }
        }

        return $max;
    }

    private function detectRadius(): int
    {
        foreach ($this->nodes as $node) {
            foreach (['border_radius', '_border_radius', 'radius'] as $key) {
                if (! array_key_exists($key, $node['settings'])) {
                    continue;
                }

                $value = $node['settings'][$key];

                if (is_numeric($value)) {
                    return max(0, (int) round((float) $value));
                }

                if (is_string($value) && preg_match('/([0-9]+(?:\.[0-9]+)?)\s*px/i', $value, $m)) {
                    return max(0, (int) round((float) $m[1]));
                }

                if (is_array($value)) {
                    $sizes = [];
                    foreach (['top', 'right', 'bottom', 'left', 'size'] as $side) {
                        if (isset($value[$side]) && is_numeric($value[$side])) {
                            $sizes[] = (float) $value[$side];
                        }
                    }

                    if ($sizes !== []) {
                        return max(0, (int) round(max($sizes)));
                    }
                }
            }
        }

        return 0;
    }

    private function detectSticky(): bool
    {
        foreach ($this->nodes as $node) {
            $sticky = $node['settings']['sticky'] ?? null;
            if ($sticky === true || $sticky === 1 || (is_string($sticky) && in_array(strtolower($sticky), ['top', 'bottom', 'yes', 'true'], true))) {
                return true;
            }

            $position = $node['settings']['_position'] ?? $node['settings']['position'] ?? null;
            if (is_string($position) && strtolower($position) === 'sticky') {
                return true;
            }
        }

        return true; // Canvas headers are sticky by default.
    }

    private function detectMobile(): bool
    {
        foreach ($this->nodes as $node) {
            foreach (array_keys($node['settings']) as $key) {
                if (str_starts_with(strtolower((string) $key), 'mobile') || in_array($key, ['hide_on_mobile', 'hide_on_desktop', 'mobile_menu'], true)) {
                    return true;
                }
            }

            if (in_array($node['widgetType'], ['off-canvas', 'offcanvas', 'mobile-menu'], true)) {
                return true;
            }
        }

        return false;
    }

    private function detectSearch(): bool
    {
        foreach ($this->nodes as $node) {
            if (str_contains($node['widgetType'], 'search')) {
                return true;
            }

            if (! empty($node['settings']['show_search']) && $node['settings']['show_search'] !== 'false') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, array{label: string, url: string, icon: string}>
     */
    private function extractMenuLinks(): array
    {
        $candidates = [];

        foreach ($this->nodes as $node) {
            if (! in_array($node['widgetType'], ['nav-menu', 'mega-menu', 'menu', 'wp-menu', 'elementskit-megamenu', 'jet-mega-menu', 'nav-menu-widget'], true)) {
                continue;
            }

            foreach (['menu_items', 'items', 'links', 'menu'] as $key) {
                if (empty($node['settings'][$key]) || ! is_array($node['settings'][$key])) {
                    continue;
                }

                foreach ($node['settings'][$key] as $item) {
                    if (is_array($item)) {
                        $candidates[] = $item;
                    }
                }
            }
        }

        // Header kits often build their navigation from text-editor anchors
        // instead of the Pro nav widget.
        foreach ($this->nodes as $node) {
            if ($node['depth'] > 4 || ! in_array($node['widgetType'], ['text-editor', 'heading', 'icon-list', 'button'], true)) {
                continue;
            }

            $html = (string) ($node['settings']['editor'] ?? $node['settings']['text'] ?? '');
            if ($html === '' || ! str_contains($html, '<a')) {
                continue;
            }

            if (! preg_match_all('/<a\b[^>]*href\s*=\s*("|\')(.*?)\1[^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $label = $this->text(strip_tags($match[3] ?? ''), 40);
                if ($label === '' || mb_strlen($label) > 40) {
                    continue;
                }

                $candidates[] = [
                    'title' => $label,
                    'url' => $match[2] ?? '#',
                ];
            }
        }

        return $this->sanitizer->normalizeNavLinks($candidates, [], 10);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function extractLogo(): array
    {
        foreach ($this->nodes as $node) {
            if (! in_array($node['widgetType'], ['image', 'site-logo', 'logo', 'theme-site-logo'], true)) {
                continue;
            }

            $image = $node['settings']['image'] ?? null;
            $url = is_array($image) ? ($image['url'] ?? '') : ($node['settings']['url'] ?? '');
            $url = $this->url($url);

            if ($url === '' || $url === '#' || $url === '/') {
                continue;
            }

            $alt = is_array($image) ? $this->text($image['alt'] ?? '', 60) : '';

            return [$url, $alt];
        }

        return ['', ''];
    }

    private function extractBrandText(): string
    {
        foreach ($this->nodes as $node) {
            if ($node['depth'] > 3 || ! in_array($node['widgetType'], ['heading', 'text-editor', 'site-title'], true)) {
                continue;
            }

            if ($node['widgetType'] === 'text-editor' && str_contains((string) ($node['settings']['editor'] ?? ''), '<a')) {
                continue;
            }

            $text = $this->text($node['settings']['title'] ?? $node['settings']['editor'] ?? $node['settings']['text'] ?? '', 40);

            if ($text !== '' && mb_strlen($text) <= 40 && ! preg_match('/[،,.!?؟]/u', $text)) {
                return $text;
            }
        }

        return '';
    }

    /**
     * @return array<int, array{text: string, url: string, style: string, color_start: string, color_end: string}>
     */
    private function extractButtons(): array
    {
        $buttons = [];

        foreach ($this->nodes as $node) {
            if ($node['widgetType'] !== 'button') {
                continue;
            }

            $text = $this->text($node['settings']['text'] ?? '', 40);
            if ($text === '') {
                continue;
            }

            $style = 'primary';
            $bg = $node['settings']['button_background_color'] ?? $node['settings']['background_color'] ?? null;
            $backgroundType = $node['settings']['background_background'] ?? null;

            if ($backgroundType === 'gradient') {
                $style = 'gradient';
            } elseif (($node['settings']['border_border'] ?? '') !== '' && ($bg === null || $bg === '')) {
                $style = 'outline';
            }

            $start = $this->sanitizer->cleanColor($bg) ?? '';
            $end = $this->sanitizer->cleanColor($node['settings']['button_background_color_b'] ?? '') ?? '';

            $buttons[] = [
                'text' => $text,
                'url' => $this->url($node['settings']['link'] ?? '#'),
                'style' => $style,
                'color_start' => $start,
                'color_end' => $end,
            ];

            if (count($buttons) >= 2) {
                break;
            }
        }

        return $buttons;
    }

    private function deriveTitle(array $payload, string $brand): string
    {
        $candidates = [
            $payload['title'] ?? null,
            $payload['page_settings']['post_title'] ?? null,
            $payload['settings']['post_title'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $title = $this->text($candidate, 60);
            if ($title !== '' && ! preg_match('/^[a-z0-9_-]+$/i', $title)) {
                return $title;
            }
        }

        if ($brand !== '') {
            return 'هدر ' . $brand;
        }

        return 'هدر تبدیل‌شده از المنتور';
    }

    private function text(mixed $value, int $limit = 120): string
    {
        $raw = is_string($value) ? $value : '';
        if ($raw !== '' && $this->sanitizer->stripShortcodes($raw) !== $raw) {
            $this->shortcodesRemoved++;
        }

        return $this->sanitizer->cleanText($value, $limit);
    }

    private function url(mixed $value): string
    {
        $raw = is_array($value) ? (string) ($value['url'] ?? '') : (is_string($value) ? $value : '');
        $clean = $this->sanitizer->sanitizeUrl($value);

        if ($clean === '/' && $raw !== '' && preg_match('/proelement\.ir|shomastudio\.ir/i', $raw)) {
            $this->blockedLinks++;
        }

        return $clean;
    }
}
