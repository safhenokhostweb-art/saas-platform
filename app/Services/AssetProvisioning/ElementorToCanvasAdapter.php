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

    /** @var array<int, array{depth: int, elType: string, widgetType: string, settings: array, trail: array, excluded: bool}> */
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

        // Elementor headers often put a transparent wrapper around the real
        // header container. The first background colour is then #FFFFFF00
        // (alpha 0), while the visible glass background (#00000099 and the
        // backdrop blur) lives on a child container such as .mheader. Pick the
        // first background that is actually visible, not merely the first one
        // in document order.
        [$background, $alpha] = $this->firstVisibleBackground([
            'background_color',
            '_background_color',
            'bg_color',
            'background_color_b',
            'background_overlay_color',
        ]);
        $textColor = $this->firstColor(['title_color', 'text_color', '_text_color', 'menu_color', 'color']);
        $blur = $this->detectBlur();
        $radius = $this->detectRadius();
        $sticky = $this->detectSticky();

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

        // A converted glass header must not claim the licensed glass_nimbus
        // preset. Modern carries the same semi-transparent background and
        // backdrop blur without a preset licence lock.
        $hasGlassEffect = $blur >= 4 && $alpha > 0 && $alpha < 0.95;
        $skin = $hasGlassEffect ? 'modern' : 'default';
        $props = SharedHeaderSchema::fullDefaultProps($skin);

        // A converted asset is its own preset; it must never inherit the
        // built-in glass preset slug (which drives its paid grant identity).
        unset($props['_preset_slug']);

        $props['header_skin'] = $skin;
        $props['nav_links'] = $links;
        $props['sticky'] = $sticky;
        $props['sticky_offset'] = $hasGlassEffect ? 12 : 0;
        $props['burger_breakpoint'] = count($links) > 5 ? 'tablet' : 'mobile';
        $props['drawer_style'] = $hasGlassEffect ? 'popover' : 'side';
        $props['show_search'] = $hasSearch;

        if ($hasSearch) {
            $props['search_mode'] = $this->detectSearchMode();
            $props['search_placeholder'] = $searchPlaceholder !== '' ? $searchPlaceholder : 'جستجو...';
        }

        if ($background !== null) {
            $props['bg_color'] = $background;
        }

        if ($textColor !== null) {
            $props['text_color'] = $textColor;
        }

        if ($hasGlassEffect) {
            $props['ink_color'] = $props['text_color'];
            $props['backdrop_blur'] = max(4, min(40, $blur));
            $props['glass_bg_opacity'] = max(0, min(100, (int) round($alpha * 100)));
            $props['header_radius'] = $radius > 0 ? max(4, min(40, $radius)) : 16;
            $props['glass_floating_top'] = 12;
            $this->warnings[] = sprintf(
                'افکت شیشه‌ای شناسایی شد: بلور %d پیکسل، شفافیت %d%% و گردی گوشه %d پیکسل (پوسته مدرن).',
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
        } else {
            // Zero-Overwrite: do not fabricate a Persian default logo text when absent.
            $props['logo_text'] = '';
            $props['brand_name'] = '';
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
                $props['cta_bg_color'] = $primary['color_start'];
                $props['ctaColor'] = $primary['color_start'];
            }

            if ($primary['ink_color'] !== '') {
                $props['ink_color'] = $primary['ink_color'];
                $props['cta_text_color'] = $primary['ink_color'];
            } elseif (! empty($props['text_color'])) {
                $props['ink_color'] = $props['text_color'];
            }

            if (isset($buttons[1])) {
                $props['cta2_text'] = $buttons[1]['text'];
                $props['cta2_url'] = $buttons[1]['url'];
                $props['cta2_style'] = $buttons[1]['style'] === 'gradient' ? 'primary' : $buttons[1]['style'];
            } else {
                $props['cta2_text'] = '';
            }

            $this->warnings[] = 'دکمهٔ اقدام هدر از فایل استخراج شد: «'.$primary['text'].'».';
        } else {
            // Zero-Overwrite: absent CTA buttons stay empty rather than falling
            // back to SharedHeaderSchema's Persian starter label.
            $props['cta_text'] = '';
            $props['ctaLabel'] = '';
            $props['cta2_text'] = '';
        }

        $directionSample = implode(' ', array_merge(
            [$logoText, $props['cta_text'] ?? '', $props['cta2_text'] ?? '', $searchPlaceholder],
            array_column($links, 'label')
        ));
        $props['direction'] = $this->sanitizer->detectDirection($directionSample);

        if ($mobileDetected) {
            $this->warnings[] = 'تنظیمات منوی موبایل فایل المنتور شناسایی و به کشوی موبایل Canvas نگاشت شد.';
        }

        if ($this->shortcodesRemoved > 0) {
            $this->warnings[] = sprintf('شورت‌کدهای وردپرس/المنتور پاک‌سازی شد (%d مورد).', $this->shortcodesRemoved);
        }

        if ($this->blockedLinks > 0) {
            $this->warnings[] = sprintf('دامنهٔ فروشگاه قالب حذف و مسیر داخلی امن جایگزین شد (%d مورد).', $this->blockedLinks);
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
            'id' => 'hdr_'.($slugSuffix !== '' ? $slugSuffix : 'elementor_'.substr(md5((string) json_encode($props)), 0, 8)),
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

    private function collect(array $node, int $depth, array $trail = [], bool $excluded = false): void
    {
        if (count($this->nodes) >= self::MAX_NODES || $depth > self::MAX_DEPTH) {
            return;
        }

        $settings = isset($node['settings']) && is_array($node['settings']) ? $node['settings'] : [];
        $excluded = $excluded || $this->isExcludedNode($node);

        $this->nodes[] = [
            'depth' => $depth,
            'elType' => strtolower((string) ($node['elType'] ?? '')),
            'widgetType' => strtolower((string) ($node['widgetType'] ?? '')),
            'settings' => $settings,
            'trail' => $trail,
            'excluded' => $excluded,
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
                $this->collect($child, $depth + 1, array_merge($trail, [$id]), $excluded);
            }
        }
    }

    /**
     * Off-canvas drawers and desktop-hidden containers are separate from the
     * main desktop header. Buttons inside them must never become cta_text or
     * cta2_text, otherwise the drawer's "close" action wins the primary CTA.
     */
    private function isExcludedNode(array $node): bool
    {
        $type = strtolower((string) ($node['widgetType'] ?? ''));
        if ($type !== '' && (str_contains($type, 'off-canvas') || str_contains($type, 'offcanvas'))) {
            return true;
        }

        $settings = isset($node['settings']) && is_array($node['settings']) ? $node['settings'] : [];
        $classes = [];
        foreach (['css_classes', '_css_classes', 'classes', 'class'] as $key) {
            if (is_string($settings[$key] ?? null)) {
                $classes[] = $settings[$key];
            }
        }
        $classString = strtolower(implode(' ', $classes));
        if ($classString !== '' && preg_match('/(?:^|\s)(?:off-canvas|offcanvas|hidden-desktop)(?:\s|$)/', $classString)) {
            return true;
        }

        $hideDesktop = $settings['hide_desktop'] ?? null;
        if ($hideDesktop === true) {
            return true;
        }
        if (is_string($hideDesktop) && ! in_array(strtolower(trim($hideDesktop)), ['', '0', 'false', 'no'], true)) {
            return true;
        }

        return false;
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
            if (! empty($node['excluded'])) {
                continue;
            }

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

    /**
     * Returns the first background with non-zero alpha. A transparent wrapper
     * (for example #FFFFFF00) is not the header's visual background; the real
     * glass container usually sits one level below it.
     *
     * @param  list<string>  $keys
     * @return array{0: ?string, 1: float}
     */
    private function firstVisibleBackground(array $keys): array
    {
        foreach ($this->nodes as $node) {
            if (! empty($node['excluded'])) {
                continue;
            }

            foreach ($keys as $key) {
                if (! array_key_exists($key, $node['settings'])) {
                    continue;
                }

                $color = $this->sanitizer->cleanColor($node['settings'][$key]);
                if ($color === null) {
                    continue;
                }

                $alpha = $this->sanitizer->colorAlpha($color);
                if ($alpha > 0.0) {
                    return [$color, $alpha];
                }
            }
        }

        return [null, 1.0];
    }

    private function firstText(array $keys): string
    {
        foreach ($this->nodes as $node) {
            if (! empty($node['excluded'])) {
                continue;
            }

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
            if (! empty($node['excluded'])) {
                continue;
            }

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
            if (! empty($node['excluded'])) {
                continue;
            }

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
            if (! empty($node['excluded'])) {
                continue;
            }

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
     * Elementor's search-form skins: full_screen/minimal collapse to an icon,
     * every other skin (default, custom_width, etc.) keeps an inline box.
     */
    private function detectSearchMode(): string
    {
        foreach ($this->nodes as $node) {
            if (! empty($node['excluded']) || ! str_contains($node['widgetType'], 'search')) {
                continue;
            }

            $skin = strtolower(trim((string) ($node['settings']['skin'] ?? '')));
            if (in_array($skin, ['full_screen', 'full-screen', 'minimal'], true)) {
                return 'icon';
            }

            return 'box';
        }

        return 'box';
    }

    /**
     * @return array<int, array{label: string, url: string, icon: string}>
     */
    private function extractMenuLinks(): array
    {
        $candidates = [];

        foreach ($this->nodes as $node) {
            if (! empty($node['excluded']) || ! in_array($node['widgetType'], ['nav-menu', 'mega-menu', 'menu', 'wp-menu', 'elementskit-megamenu', 'jet-mega-menu', 'nav-menu-widget'], true)) {
                continue;
            }

            foreach (['menu_items', 'items', 'links', 'menu'] as $key) {
                if (empty($node['settings'][$key]) || ! is_array($node['settings'][$key])) {
                    continue;
                }

                foreach ($node['settings'][$key] as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    // Mega Menu Pro / ElementsKit store menu rows as
                    // item_title + item_link (sometimes item_icon), while the
                    // native nav-menu widget uses title + url. Accept both.
                    $label = $item['item_title'] ?? $item['title'] ?? $item['menu_title'] ?? $item['label'] ?? $item['text'] ?? '';
                    $link = $item['item_link'] ?? $item['url'] ?? $item['link'] ?? $item['href'] ?? '#';
                    $icon = $item['item_icon'] ?? $item['icon'] ?? '';

                    if (is_array($label) || is_array($icon)) {
                        continue;
                    }

                    $candidates[] = [
                        'title' => (string) $label,
                        'url' => $this->url($link),
                        'icon' => is_string($icon) ? $icon : '',
                    ];
                }
            }
        }

        // Header kits often build their navigation from text-editor anchors
        // instead of the Pro nav widget.
        foreach ($this->nodes as $node) {
            if (! empty($node['excluded']) || $node['depth'] > 4 || ! in_array($node['widgetType'], ['text-editor', 'heading', 'icon-list', 'button'], true)) {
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
            if (! empty($node['excluded']) || ! in_array($node['widgetType'], ['image', 'site-logo', 'logo', 'theme-site-logo'], true)) {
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
            if (! empty($node['excluded']) || $node['depth'] > 3 || ! in_array($node['widgetType'], ['heading', 'text-editor', 'site-title'], true)) {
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
     * @return array<int, array{text: string, url: string, style: string, color_start: string, color_end: string, ink_color: string}>
     */
    private function extractButtons(): array
    {
        $buttons = [];

        foreach ($this->nodes as $node) {
            if ($node['widgetType'] !== 'button' || ! empty($node['excluded'])) {
                continue;
            }

            $text = $this->text($node['settings']['text'] ?? '', 40);
            if ($text === '') {
                continue;
            }

            $settings = $node['settings'];
            $bg = $settings['button_background_color'] ?? $settings['background_color'] ?? null;
            $textColor = $this->sanitizer->cleanColor($settings['button_text_color'] ?? '') ?? '';
            $border = $this->sanitizer->cleanColor($settings['border_color'] ?? '') ?? '';
            $hover = $this->sanitizer->cleanColor($settings['button_background_hover_color'] ?? '') ?? '';
            $gradientEnd = $this->sanitizer->cleanColor($settings['button_background_color_b'] ?? $settings['background_color_b'] ?? '') ?? '';
            $iconColor = $this->sanitizer->cleanColor($settings['icon_color'] ?? '') ?? '';
            $backgroundType = $settings['background_background'] ?? null;

            $start = $this->sanitizer->cleanColor($bg) ?? '';
            // A white/transparent fill would produce white text on white. The
            // real brand colour then lives in the text, border or icon colour.
            if (! $this->isUsableButtonFill($start) || ($textColor !== '' && $this->sameColor($start, $textColor))) {
                $start = $border !== '' ? $border : ($textColor !== '' ? $textColor : $iconColor);
            }

            $end = $hover !== '' ? $hover : ($gradientEnd !== '' ? $gradientEnd : ($border !== '' ? $border : $start));
            $ink = $iconColor !== '' ? $iconColor : $textColor;

            $style = 'primary';
            if ($backgroundType === 'gradient') {
                $style = 'gradient';
            } elseif (($settings['border_border'] ?? '') !== '' && $start === '') {
                $style = 'outline';
            }

            $buttons[] = [
                'text' => $text,
                'url' => $this->url($settings['link'] ?? '#'),
                'style' => $style,
                'color_start' => $start,
                'color_end' => $end,
                'ink_color' => $ink,
            ];

            if (count($buttons) >= 2) {
                break;
            }
        }

        return $buttons;
    }

    private function isUsableButtonFill(string $color): bool
    {
        if ($color === '') {
            return false;
        }

        if ($this->sanitizer->colorAlpha($color) <= 0.05) {
            return false;
        }

        $normalized = strtolower(ltrim($color));
        if (in_array($normalized, ['#fff', '#ffffff', '#ffffffff', 'white'], true)) {
            return false;
        }

        return true;
    }

    private function sameColor(string $a, string $b): bool
    {
        $a = strtolower($a);
        $b = strtolower($b);
        if (strlen($a) === 9) {
            $a = substr($a, 0, 7);
        }
        if (strlen($b) === 9) {
            $b = substr($b, 0, 7);
        }

        return $a !== '' && $a === $b;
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
            return 'هدر '.$brand;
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

            // The shop domain is blocked, but its path is still the correct
            // internal route (/shop, /blog, ...). Keep it instead of sending
            // every menu item to the site root.
            $path = parse_url($raw, PHP_URL_PATH);
            if (is_string($path) && trim($path, '/') !== '') {
                $query = parse_url($raw, PHP_URL_QUERY);

                return '/'.ltrim($path, '/').(is_string($query) && $query !== '' ? '?'.$query : '');
            }
        }

        return $clean;
    }
}
