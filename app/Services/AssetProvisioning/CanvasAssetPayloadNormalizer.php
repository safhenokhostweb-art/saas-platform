<?php

namespace App\Services\AssetProvisioning;

use Illuminate\Validation\ValidationException;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy;
use SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog;

/**
 * Normalizes every JSON intake shape the Canvas asset admin panel accepts into
 * canonical Canvas blocks, and turns bad input into a Persian 422 validation
 * error instead of an unhandled 500.
 *
 * Accepted shapes:
 *
 *  1. Canvas editor blocks:        [{"type":"nav_header","props":{...}}]
 *  2. Canvas editor block wrapper: {"type":"nav_header","props":{...}}
 *  3. Canonical preset definition: {"preset_key":"...","schema":{...},"default_props":{...}}
 *  4. Blocks wrapper:              {"blocks":[...]}
 *  5. A bare props object:         {"header_skin":"glass_nimbus","nav_links":[...]}
 *  6. Raw Elementor document       (delegated to ElementorToCanvasAdapter)
 */
class CanvasAssetPayloadNormalizer
{
    private const KINDS = ['header', 'footer', 'section', 'slider', 'button_list', 'icon_list', 'motion', 'button', 'icon'];

    private const KIND_ALIASES = [
        'nav_header' => 'header',
        'nav_footer' => 'footer',
        'button_pack' => 'button_list',
        'icon_pack' => 'icon_list',
        'module:motion' => 'motion',
    ];

    private const URL_KEYS = [
        'url', 'logo_url', 'home_url', 'cta_url', 'cta2_url', 'drawer_action_url',
        'curved_badge_url', 'image', 'logo_image', 'mobile_logo', 'preview_image',
        'curved_circle_bg_image', 'link', 'background_image', 'secondary_link', 'fallback_image',
    ];

    private const BOOLEAN_KEYS = [
        'is_active', 'active', 'sticky', 'sticky_hide_on_scroll', 'sticky_shrink', 'shrink_on_scroll', 'topbar_enable',
        'show_search', 'show_cart', 'show_account', 'show_login_btn', 'show_register_btn', 'show_dark_toggle',
        'show_calc_btn', 'transparent_over_hero', 'cta_glow_enabled', 'phone_glow_enabled', 'mobile_glow_enabled',
        'drawer_show_logo', 'drawer_show_search', 'drawer_show_social', 'drawer_show_ctas',
        'curved_show_badge', 'curved_hide_circle_on_scroll', 'curved_circle_show_logo',
        'topbar_hide_mobile', 'show_social_topbar', 'show_social_main', 'show_social_in_main_header', 'social_show_mobile',
        'container', 'show_brand', 'show_columns', 'show_bottom', 'show_social', 'show_newsletter',
        'newsletter_enabled', 'show_trust_seals', 'show_app_badges', 'border_top', 'box_shadow',
        'layout_wrap', 'layout_stack_mobile', 'reverse_columns_mobile', 'hide_on_desktop', 'hide_on_tablet', 'hide_on_mobile',
        'scroll_progress_enabled', 'autoplay', 'boxed', 'overlay', 'hide_controls', 'show_slider_buttons', 'enabled',
    ];

    private const RANGE_KEYS = [
        'header_radius' => [0, 80],
        'backdrop_blur' => [0, 40],
        'glass_bg_opacity' => [0, 100],
        'glass_floating_top' => [0, 80],
        'min_height' => [32, 240],
        'shrink_height' => [32, 160],
        'shrink_logo_scale' => [30, 100],
        'transition_duration' => [0, 2000],
        'scroll_threshold' => [0, 600],
        'logo_height' => [16, 120],
        'logo_height_mobile' => [16, 96],
        'logo_badge_radius' => [0, 48],
        'logo_badge_size' => [16, 80],
        'sticky_offset' => [0, 120],
        'burger_size' => [12, 64],
        'menu_gap' => [0, 80],
        'menu_item_radius' => [0, 60],
        'content_max_width' => [600, 2400],
        'curved_pill_radius' => [0, 80],
        'curved_sticky_logo_scale' => [0.4, 1.0],
        'curved_circle_overlay_opacity' => [0, 100],
        'interval' => [500, 30000],
        'columns' => [1, 6],
        'z_index' => [0, 9999],
    ];

    public function __construct(
        private readonly CanvasAssetContentSanitizer $sanitizer,
        private readonly ElementorToCanvasAdapter $elementor,
        private readonly HtmlTailwindToCanvasAdapter $html,
        private readonly CanvasAssetAiBlueprintGenerator $generator,
    ) {}

    /**
     * @return array{blocks: array<int, array>, kind: string, source: string, warnings: array<int, string>, meta: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function normalize(mixed $raw, string $kind = 'header', string $presetSlug = ''): array
    {
        $requestedAuto = ($kind === 'auto');
        $kind = self::KIND_ALIASES[$kind] ?? $kind;
        $kind = in_array($kind, self::KINDS, true) ? $kind : 'header';

        if (is_string($raw)) {
            // Accept both combined HTML/Tailwind/CSS/JS payloads (even when they
            // start with @theme or raw CSS before the <header>/<footer>/<section>)
            // and JSON strings.
            $trimmed = ltrim($raw);
            if ($this->html->supports(['payload' => $trimmed, 'html' => $trimmed])) {
                $raw = ['payload' => $trimmed, 'kind' => $requestedAuto ? 'auto' : $kind];
            } else {
                $raw = $this->decode($raw);
            }
        }

        if (! is_array($raw) || $raw === []) {
            throw ValidationException::withMessages([
                'blocks' => 'محتوای JSON خالی است؛ کد المنتور یا JSON استاندارد Canvas را وارد کنید.',
            ]);
        }

        $warnings = [];
        $source = 'canvas';
        $meta = [];

        // 1) Authored HTML / Tailwind markup (ADR-091): map structure and
        // utilities onto canonical Canvas props; keep sections' inner HTML.
        if ($this->html->supports($raw)) {
            $converted = $this->html->convert(array_merge($raw, ['kind' => $raw['kind'] ?? ($requestedAuto ? 'auto' : $kind)]));
            if ($requestedAuto && isset($converted['meta']['detected_kind'])) {
                $detected = (string) $converted['meta']['detected_kind'];
                $detected = self::KIND_ALIASES[$detected] ?? $detected;
                if (in_array($detected, self::KINDS, true)) {
                    $kind = $detected;
                }
            }

            // The payload's explicit kind still wins, so the same markup can be
            // imported as a footer when the owner selected the footer tab.
            $blocks = $this->normalizeBlocks($converted['blocks'], $kind, $presetSlug, $warnings);

            return [
                'blocks' => $blocks,
                'kind' => $kind,
                'source' => 'html',
                'warnings' => array_values(array_unique(array_merge($converted['warnings'] ?? [], $warnings))),
                'meta' => $converted['meta'] ?? [],
            ];
        }

        // 2) Raw Elementor document.
        if ($this->elementor->supports($raw)) {
            if ($kind !== 'header') {
                throw ValidationException::withMessages([
                    'blocks' => 'تبدیل خودکار کد المنتور فعلاً برای «هدر» پشتیبانی می‌شود؛ برای فوتر/سکشن، JSON استاندارد Canvas را وارد کنید.',
                ]);
            }

            $converted = $this->elementor->convert($raw);
            $blocks = $this->normalizeBlocks($converted['blocks'], 'header', $presetSlug, $warnings);
            $source = 'elementor';
            $meta = $converted['meta'] ?? [];
            $warnings = array_values(array_unique(array_merge($converted['warnings'] ?? [], $warnings)));

            return [
                'blocks' => $blocks,
                'kind' => 'header',
                'source' => $source,
                'warnings' => $warnings,
                'meta' => $meta,
            ];
        }

        // 3) Blocks wrapper / list / single editor block / canonical preset.
        $blocks = $this->extractBlocks($raw, $kind, $warnings);
        $blocks = $this->normalizeBlocks($blocks, $kind, $presetSlug, $warnings);

        if ($blocks === []) {
            throw ValidationException::withMessages([
                'blocks' => 'هیچ بلوک معتبری در JSON پیدا نشد؛ هر بلوک باید دارای type و props باشد.',
            ]);
        }

        return [
            'blocks' => $blocks,
            'kind' => $kind,
            'source' => $source,
            'warnings' => array_values(array_unique($warnings)),
            'meta' => $meta,
        ];
    }

    /**
     * Builds a blueprint from a Persian description (the fast AI assistant
     * path). See CanvasAssetAiBlueprintGenerator.
     *
     * @return array{blocks: array<int, array>, kind: string, source: string, warnings: array<int, string>, meta: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function fromDescription(string $description, string $kind = 'header'): array
    {
        if (trim($description) === '') {
            throw ValidationException::withMessages([
                'description' => 'توضیح فارسی قالب را وارد کنید (مثلاً: هدر شیشه‌ای چسبان با منوی فروشگاه، جستجو و دکمهٔ شروع).',
            ]);
        }

        $blueprint = $this->generator->generate($description, $kind);
        $result = $this->normalize($blueprint['blocks'] ?? [], $kind);

        $result['source'] = 'assistant';
        $result['warnings'] = array_values(array_unique(array_merge($blueprint['warnings'] ?? [], $result['warnings'])));
        $result['meta'] = array_merge($blueprint['meta'] ?? [], [
            'title' => $blueprint['title'] ?? '',
            'suggested_slug' => $blueprint['suggested_slug'] ?? '',
        ], $result['meta']);

        return $result;
    }

    /**
     * @throws ValidationException
     */
    public function decode(string $json): array
    {
        $json = trim($json);

        if ($json === '') {
            throw ValidationException::withMessages([
                'blocks' => 'متنی برای JSON وارد نشده است.',
            ]);
        }

        if (! mb_check_encoding($json, 'UTF-8')) {
            $json = mb_convert_encoding($json, 'UTF-8', 'UTF-8');
        }

        // A UTF-8 BOM makes json_decode fail on an otherwise valid document.
        $json = ltrim($json, " \t\n\r\0\x0B\xEF\xBB\xBF");

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $message = match ($e->getCode()) {
                JSON_ERROR_DEPTH => 'عمق ساختار JSON بیش از حد مجاز است؛ ساختار را ساده‌تر کنید.',
                JSON_ERROR_UTF8 => 'کاراکترهای نامعتبر (UTF-8) در JSON وجود دارد؛ فایل را با انکودینگ UTF-8 ذخیره کنید.',
                JSON_ERROR_CTRL_CHAR => 'کاراکتر کنترلی نامعتبر در JSON وجود دارد.',
                default => 'JSON نامعتبر است: ساختار شکسته یا ناقص است (کاما، آکولاد یا گیومهٔ جاافتاده).',
            };

            throw ValidationException::withMessages(['blocks' => $message]);
        }

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'blocks' => 'JSON باید یک شیء یا آرایه باشد؛ مقدار ساده یا رشته پذیرفته نمی‌شود.',
            ]);
        }

        return $decoded;
    }

    /**
     * @return array<int, array>
     *
     * @throws ValidationException
     */
    private function extractBlocks(array $raw, string $kind, array &$warnings): array
    {
        if (isset($raw['blocks']) && is_array($raw['blocks'])) {
            return $raw['blocks'];
        }

        // Single editor block: {"type":"nav_header","props":{...}}
        if (isset($raw['type'], $raw['props']) && is_array($raw['props'])) {
            return [$raw];
        }

        // Canonical preset definition: preset_key + schema + default_props.
        if (isset($raw['default_props']) || isset($raw['defaultProps']) || isset($raw['preset_key']) || isset($raw['schema'])) {
            $props = $this->canonicalProps($raw, $warnings);

            return [[
                'id' => $this->canonicalId($raw),
                'type' => $this->typeForKind($kind),
                'props' => $props,
            ]];
        }

        // Bare props object.
        if ($this->looksLikeProps($raw, $kind)) {
            return [[
                'id' => 'blk_' . substr(md5((string) json_encode($raw)), 0, 10),
                'type' => $this->typeForKind($kind),
                'props' => $raw,
            ]];
        }

        // A plain list of blocks.
        if (array_is_list($raw)) {
            $blocks = [];
            foreach ($raw as $item) {
                if (is_array($item)) {
                    $blocks[] = $item;
                }
            }

            if ($blocks !== []) {
                return $blocks;
            }
        }

        throw ValidationException::withMessages([
            'blocks' => 'ساختار JSON شناسایی نشد؛ باید خروجی استاندارد Canvas (type/props یا blocks) یا فایل المنتور باشد.',
        ]);
    }

    private function canonicalProps(array $raw, array &$warnings): array
    {
        $props = [];
        $schema = $raw['schema'] ?? null;

        if (is_array($schema)) {
            if (isset($schema['properties']) && is_array($schema['properties'])) {
                foreach ($schema['properties'] as $key => $definition) {
                    if (is_string($key) && is_array($definition) && array_key_exists('default', $definition)) {
                        $props[$key] = $definition['default'];
                    }
                }
            }

            foreach (['props', 'default_props', 'defaultProps'] as $key) {
                if (isset($schema[$key]) && is_array($schema[$key])) {
                    $props = array_replace($props, $schema[$key]);
                }
            }

            if ($this->looksLikeProps($schema, 'header')) {
                $props = array_replace($props, $schema);
            }

            if (isset($schema['skin']) && is_string($schema['skin']) && ! isset($props['header_skin'])) {
                $props['header_skin'] = $schema['skin'];
            }
        }

        foreach (['default_props', 'defaultProps', 'default_config'] as $key) {
            $value = $raw[$key] ?? null;
            if (is_string($value)) {
                try {
                    $value = json_decode($value, true, 64, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $value = null;
                    $warnings[] = 'default_props رشته‌ای نامعتبر بود و نادیده گرفته شد.';
                }
            }

            if (is_array($value)) {
                $props = array_replace($props, $value);
            }
        }

        if ($props === []) {
            throw ValidationException::withMessages([
                'blocks' => 'ساختار preset_key/schema/default_props شناسایی شد اما هیچ default_props معتبری نداشت.',
            ]);
        }

        return $props;
    }

    private function canonicalId(array $raw): string
    {
        $key = $raw['preset_key'] ?? $raw['presetKey'] ?? '';
        $key = is_string($key) ? preg_replace('/[^a-z0-9_]+/i', '_', strtolower($key)) : '';

        return 'blk_' . (trim((string) $key, '_') !== '' ? trim((string) $key, '_') : 'preset');
    }

    /**
     * @param  array<int, mixed>  $blocks
     * @return array<int, array{id: string, type: string, props: array}>
     *
     * @throws ValidationException
     */
    private function normalizeBlocks(array $blocks, string $kind, string $presetSlug, array &$warnings): array
    {
        $normalized = [];

        foreach (array_values($blocks) as $index => $block) {
            if (! is_array($block)) {
                continue;
            }

            $props = $block['props'] ?? null;

            if (! is_array($props) && is_array($block['settings'] ?? null)) {
                // Legacy preset shape (`settings` instead of `props`): the
                // authored values are the settings bag, never a nested key.
                $props = $block['settings'];
            }

            if (! is_array($props)) {
                // A block without props may itself be the props bag.
                $props = array_filter($block, fn ($key) => is_string($key) && ! in_array($key, ['id', 'type', 'block_type', 'skin'], true), ARRAY_FILTER_USE_KEY);
            }

            if ($props === []) {
                continue;
            }

            $props = $this->sanitizeProps($props, $kind, $warnings);

            // ADR-091: every header repeater is a plain indexed array of item
            // objects with the schema's own defaults filled in, whatever shape
            // the payload carried. The Inspector renders these with x-for, and
            // a keyed bag or a scalar item there threw during render and took
            // the whole Content tab down with it.
            if ($kind === 'header') {
                $props = $this->normalizeHeaderRepeaters($props);
            }

            if ($kind === 'header') {
                $this->assertHeaderProps($props, $index);
            }

            // ADR-091: Guarantee 100% of the canonical family base schema props
            // are preserved on normalized assets while preserving explicit overrides.
            // Resolve the skin from the full props (skin spelling OR preset
            // slug) first, so a preset-authored Sanobar block saved with
            // `header_skin=default` still receives the complete Sanobar
            // defaults instead of the plain base header's.
            $canonicalSkin = $kind === 'header'
                ? HeaderStyleCatalog::normalizeStyleKey($props)
                : (string) ($props['header_skin'] ?? 'default');
            $baseDefaults = $this->fullDefaultsForKind($kind, $canonicalSkin);
            unset($baseDefaults['_preset_slug']);
            if ($kind === 'header' && ($props['custom_render_mode'] ?? '') === FidelityModePolicy::MODE_FULL_FIDELITY) {
                // Full-fidelity headers own their entire palette/metrics via custom_css.
                // Never backfill missing/null style keys with canonical opaque defaults.
                foreach ([
                    'bg_color', 'text_color', 'menu_color', 'menu_color_hover', 'menu_color_active',
                    'cta_bg_color', 'cta_text_color', 'topbar_bg', 'topbar_color',
                    'min_height', 'header_radius', 'backdrop_blur', 'border_bottom_width',
                    'logo_badge_radius', 'logo_badge_size', 'header_shadow',
                ] as $ffClearKey) {
                    if (array_key_exists($ffClearKey, $baseDefaults)) {
                        $baseDefaults[$ffClearKey] = '';
                    }
                }
            }
            $props = array_replace($baseDefaults, $props);
            if ($kind === 'header') {
                $props['header_skin'] = $canonicalSkin;
            }

            if ($kind === 'header') {
                // ADR-091: two different identities to keep straight.
                // 1) An explicit target slug (the asset being created by
                //    this intake) is THAT asset's identity and always wins:
                //    a custom glass preset must keep its own slug so the
                //    preset-grant transitivity in HeaderSkinPolicy can
                //    unlock it for its buyers.
                // 2) Without a target slug, a payload's selected skin
                //    derives its catalog preset slug — this is what keeps
                //    `header-sanobar-net` from being lost when a Sanobar
                //    payload arrives with only `header_skin` set.
                if ($presetSlug !== '') {
                    $props['_preset_slug'] = $presetSlug;
                } else {
                    $derivedKey = HeaderStyleCatalog::normalizeStyleKey($props);
                    $derived = $derivedKey !== 'default' ? HeaderStyleCatalog::find($derivedKey) : null;
                    if (is_array($derived) && ! empty($derived['preset_slug'])) {
                        $props['_preset_slug'] = (string) $derived['preset_slug'];
                    }
                }
            } elseif ($presetSlug !== '') {
                $props['_preset_slug'] = $presetSlug;
            }

            $id = $block['id'] ?? $block['key'] ?? '';
            $id = is_string($id) ? strtolower(preg_replace('/[^a-z0-9_]+/i', '_', $id) ?? '') : '';
            $id = trim($id, '_');

            $normalized[] = [
                'id' => $id !== '' ? $id : 'blk_' . substr(md5((string) json_encode($props)), 0, 10),
                'type' => $this->typeForKind($kind),
                'props' => $props,
            ];
        }

        // Final safety net: a payload the JSON encoder rejects must never
        // reach Eloquent's array cast (that is where the 500 used to come from).
        $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded === false) {
            throw ValidationException::withMessages([
                'blocks' => 'JSON نهایی قابل ذخیره نیست: ' . json_last_error_msg(),
            ]);
        }

        return $normalized;
    }

    /**
     * ADR-091: every repeater the header schema declares, normalized to a plain
     * indexed array of item objects with valid defaults. Covers social_links,
     * nav_links, topbar_links and the mega-menu lists alike, so a converted
     * header can never hand the Inspector a list x-for cannot render.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function normalizeHeaderRepeaters(array $props): array
    {
        foreach (SharedHeaderSchema::schema() as $key => $field) {
            if (($field['type'] ?? null) !== 'repeater' || ! array_key_exists($key, $props)) {
                continue;
            }
            $props[$key] = $this->sanitizer->normalizeRepeaterItems($props[$key], $field['fields'] ?? []);
        }

        return $props;
    }

    private function assertHeaderProps(array $props, int $index): void
    {
        $hasLinks = isset($props['nav_links']) && is_array($props['nav_links']) && $props['nav_links'] !== [];
        $recognized = array_intersect(array_keys($props), array_keys(SharedHeaderSchema::schema()));

        // Partial header props are legitimate (a skin-only block such as
        // {"header_skin":"modern"} relies on the runtime defaults), but a bag
        // of unknown keys means the payload contract was not understood.
        if (! $hasLinks && $recognized === []) {
            throw ValidationException::withMessages([
                'blocks' => 'بلوک هدر ' . ($index + 1) . ' با قرارداد Canvas سازگار نیست: هیچ کلید معتبری از تنظیمات هدر ندارد (مانند nav_links، header_skin، logo_text).',
            ]);
        }
    }

    /**
     * Recursively sanitises props; unknown values are cleaned, not trusted.
     */
    private function sanitizeProps(array $props, string $kind, array &$warnings, int $depth = 0): array
    {
        if ($depth > 6) {
            return [];
        }

        $clean = [];

        foreach ($props as $key => $value) {
            if (! is_string($key) || $key === '' || str_starts_with($key, '__')) {
                continue;
            }

            if (is_array($value)) {
                if ($key === 'nav_links') {
                    $links = $this->sanitizer->normalizeNavLinks($value, [], 12);
                    if ($links === []) {
                        $warnings[] = 'آیتم‌های منوی ناوبری خالی/نامعتبر بودند و منوی استاندارد Canvas جایگزین شد.';
                    }
                    $clean[$key] = $links;
                    continue;
                }

                if (array_is_list($value)) {
                    $list = [];
                    foreach (array_slice($value, 0, 50) as $entry) {
                        if (is_array($entry)) {
                            $list[] = $this->sanitizeProps($entry, $kind, $warnings, $depth + 1);
                        } elseif (is_int($entry) || is_float($entry) || is_bool($entry)) {
                            $list[] = $entry;
                        } elseif (is_string($entry)) {
                            $list[] = $this->sanitizer->cleanText($entry, 500);
                        }
                    }
                    $clean[$key] = $list;
                    continue;
                }

                $clean[$key] = $this->sanitizeProps($value, $kind, $warnings, $depth + 1);
                continue;
            }

            if ($value === null) {
                continue;
            }

            if (in_array($key, self::BOOLEAN_KEYS, true)) {
                $clean[$key] = (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                continue;
            }

            if (in_array($key, self::URL_KEYS, true)) {
                $clean[$key] = $this->sanitizer->sanitizeUrl($value, $key === 'url' ? '#' : '');
                continue;
            }

            if (isset(self::RANGE_KEYS[$key]) && is_numeric($value)) {
                $clean[$key] = max(self::RANGE_KEYS[$key][0], min(self::RANGE_KEYS[$key][1], (float) $value));
                if (floor($clean[$key]) === $clean[$key]) {
                    $clean[$key] = (int) $clean[$key];
                }
                continue;
            }

            if ($this->isColorKey($key)) {
                if (is_string($value) && trim($value) === '') {
                    // Empty string intentionally clears a default style override
                    // (e.g. in full_fidelity mode so custom_css owns the palette).
                    // Keep '' so array_replace($baseDefaults, $props) never
                    // restores opaque canonical defaults on top of custom_css.
                    $clean[$key] = '';
                    continue;
                }
                $color = $this->sanitizer->cleanColor($value);
                if ($color === null) {
                    $warnings[] = 'رنگ نامعتبر در کلید «' . $key . '» حذف شد.';
                    continue;
                }
                $clean[$key] = $color;
                continue;
            }

            if ($key === 'direction') {
                $dir = is_string($value) ? strtolower(trim($value)) : '';
                $clean[$key] = in_array($dir, ['rtl', 'ltr'], true) ? $dir : 'rtl';
                continue;
            }

            if ($key === 'header_skin' || $key === 'skin') {
                // ADR-091: the catalog is the only skin authority. The old
                // hardcoded list silently coerced every new/unknown skin
                // (e.g. `header-sanobar-net`) to `default`, which is why a
                // saved Sanobar header came back as the base header.
                $skin = is_string($value) ? trim($value) : '';
                $clean[$key] = HeaderStyleCatalog::normalizeStyleKey(['header_skin' => $skin]);
                continue;
            }

            if (is_bool($value) || is_int($value) || is_float($value)) {
                $clean[$key] = $value;
                continue;
            }

            if (is_string($value)) {
                // Authored CSS, SVGs, and rich HTML are code, not prose: cleaning or
                // truncating them at the text limit would silently break the
                // 1:1 fidelity the HTML adapter promised.
                if ($key === 'custom_css' || $key === 'mobile_bottom_bar_custom_css') {
                    $clean[$key] = mb_substr($value, 0, 200000);
                    continue;
                }
                if ($key === 'custom_html') {
                    $clean[$key] = $this->sanitizer->sanitizeCustomHtml($value, 400000);
                    continue;
                }
                if ($key === 'custom_js') {
                    $clean[$key] = $this->sanitizer->sanitizeCustomJs($value, 200000);
                    continue;
                }
                if ($key === 'custom_render_mode') {
                    $clean[$key] = FidelityModePolicy::normalizeMode($value);
                    continue;
                }
                if ($key === 'logo_svg' || $key === 'svg_snapshot') {
                    $clean[$key] = $this->sanitizer->cleanSvg($value);
                    continue;
                }
                if (($key === 'content' || $key === 'html') && $depth > 0) {
                    $clean[$key] = mb_substr($value, 0, 400000);
                    continue;
                }
                if ($key === 'background' && preg_match('/^(?:linear|radial|conic)-gradient\(/i', trim($value))) {
                    $clean[$key] = mb_substr(trim($value), 0, 1000);
                    continue;
                }

                $clean[$key] = $this->sanitizer->cleanText($value, 1000);
                continue;
            }
        }

        return $clean;
    }

    private function isColorKey(string $key): bool
    {
        if (str_starts_with($key, 'is_') || str_starts_with($key, 'has_')) {
            return false;
        }

        return str_ends_with($key, '_color')
            || str_ends_with($key, '_bg')
            || in_array($key, [
                'bg_color', 'text_color', 'ink_color', 'menu_color', 'drawer_bg', 'drawer_text',
                'menu_color_hover', 'menu_color_active', 'menu_bg_hover',
                'ctaColor', 'burger_color', 'cta_color_start', 'cta_color_end',
                'gradient_from', 'gradient_to', 'topbar_color', 'topbar_bg',
            ], true);
    }

    private function looksLikeProps(array $value, string $kind): bool
    {
        if ($value === [] || array_is_list($value)) {
            return false;
        }

        $targetKeys = array_keys($this->schemaForKind($kind));
        if ($kind === 'header') {
            $hits = array_intersect(array_keys($value), $targetKeys);
            return count($hits) >= 1 || isset($value['nav_links']);
        }

        if ($targetKeys !== []) {
            return count(array_intersect(array_keys($value), $targetKeys)) >= 1;
        }

        return isset($value['type']) || isset($value['props']);
    }

    /** @return array<string, mixed> */
    private function schemaForKind(string $kind): array
    {
        if ($kind === 'header') {
            return SharedHeaderSchema::schema();
        }

        $definition = BlockRegistry::get($this->typeForKind($kind));

        return is_array($definition['schema'] ?? null) ? $definition['schema'] : [];
    }

    /** @return array<string, mixed> */
    private function fullDefaultsForKind(string $kind, string $skin = 'default'): array
    {
        if ($kind === 'header') {
            return SharedHeaderSchema::fullDefaultProps($skin);
        }

        return BlockRegistry::fullDefaultProps($this->typeForKind($kind));
    }

    private function typeForKind(string $kind): string
    {
        return match ($kind) {
            'footer' => FooterStyleCatalog::stylePolicy()->primaryBlockType(),
            'section' => SectionStyleCatalog::stylePolicy()->primaryBlockType(),
            'slider' => 'slider',
            'button_list' => 'button_list',
            'icon_list' => 'icon_list',
            'button' => 'button',
            'icon' => 'icon',
            'motion' => 'module:motion',
            default => 'nav_header',
        };
    }
}
