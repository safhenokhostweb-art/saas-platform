<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Rendering;

use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;
use SaaSPlatform\ThemeRuntime\Support\IconLibrary;
use SaaSPlatform\ThemeRuntime\Support\SocialNetworks;

final class SanobarNetHeaderRenderer
{
    public const SLUG = 'header-sanobar-net';

    private static bool $spriteEmitted = false;

    private static bool $styleEmitted = false;

    /** Editor rendering gets the canonical Inspector target contract. */
    private static bool $editor = false;

    /** Host context (site endpoints, account url, block id) for this render. */
    private static array $context = [];

    private static int $formSeq = 0;

    private static string $drawerId = 'sn-drawer';

    /** Every historical spelling that means "render Sanobar Net". */
    private const SKIN_ALIASES = [
        'header-sanobar-net',
        'header_sanobar_net',
        'sanobar_net',
        'sanobar-net',
        'sanobar',
    ];

    public static function resetDocumentState(): void
    {
        self::$spriteEmitted = false;
        self::$styleEmitted = false;
        self::$formSeq = 0;
    }

    public static function supports(array $props): bool
    {
        // Only an explicit Sanobar signal selects this renderer, from
        // either identity field and in any historical spelling. The former
        // `use_mega_shell` check hijacked unrelated headers that merely
        // contained a mega menu, so the flag alone never selects it; the
        // canonical defaults always write skin + slug together.
        foreach (['_preset_slug', 'preset_slug', 'header_skin'] as $key) {
            $value = $props[$key] ?? '';
            if (is_scalar($value) && in_array(strtolower(trim((string) $value)), self::SKIN_ALIASES, true)) {
                return true;
            }
        }

        return false;
    }

    public static function render(array $props, array $context = [], bool $editor = false): string
    {
        self::$editor = $editor;
        self::$context = $context;
        self::$formSeq++;
        $blockKey = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($context['block_id'] ?? 'header')) ?? 'header';
        self::$drawerId = 'sn-drawer-' . trim($blockKey, '-') . '-' . self::$formSeq;

        $vars  = self::styleVars($props);
        $style = '';
        foreach ($vars as $name => $value) {
            $style .= $name . ':' . self::attr((string) $value) . ';';
        }

        $iconsAnim = preg_replace('/[^a-zA-Z0-9_-]+/', '', trim((string) ($props['header_icons_animation'] ?? 'none'))) ?: 'none';
        $iconsAnimClass = ($iconsAnim !== '' && $iconsAnim !== 'none') ? ' tb-hdr-icons-anim--' . $iconsAnim : '';

        $html  = self::stylesheet();
        $html .= '<div class="sn-root' . $iconsAnimClass . '" data-tb-preset="' . self::attr(self::SLUG) . '"'
               . ' data-inspector-group="header" style="' . $style . '"'
               . self::inspector('header', 'header_skin', 'sticky') . '>';
        $html .= self::sprite();
        $html .= self::topbar($props);
        $html .= self::header($props);
        $html .= self::drawer($props);
        $html .= '</div>';
        $html .= self::behaviourScript();

        return $html;
    }

    /**
     * Canonical Canvas Inspector contract: one stable target plus the exact
     * field each tab should open. Emitted only inside the editor so the public
     * site stays free of authoring attributes.
     */
    private static function inspector(string $target, ?string $style = null, ?string $advanced = null): string
    {
        if (! self::$editor) {
            return '';
        }

        $attrs = ' data-tb-inspector-target="' . self::attr($target) . '"'
               . ' data-tb-target-content="' . self::attr($target) . '"';
        if ($style !== null && $style !== '') {
            $attrs .= ' data-tb-target-style="' . self::attr($style) . '"';
        }
        if ($advanced !== null && $advanced !== '') {
            $attrs .= ' data-tb-target-advanced="' . self::attr($advanced) . '"';
        }

        return $attrs;
    }

    private static function inspectorField(string $field): string
    {
        if (! self::$editor) {
            return '';
        }
        return ' data-inspector-field="' . self::attr($field) . '"';
    }

    private static function styleVars(array $props): array
    {
        $out = [];

        $authored = $props['custom_css_vars'] ?? [];
        if (is_array($authored)) {
            foreach ($authored as $name => $value) {
                if (is_array($value) && isset($value['name'], $value['value'])) {
                    $name  = (string) $value['name'];
                    $value = $value['value'];
                }
                $name = '--' . ltrim((string) $name, '-');
                if (preg_match('/^--[A-Za-z0-9_-]+$/', $name) && is_scalar($value)) {
                    $out[$name] = (string) $value;
                }
            }
        }

        $map = [
            'topbar_bg'          => '--sn-topbar-bg',
            'topbar_color'       => '--sn-topbar-color',
            'topbar_accent_color' => '--sn-topbar-accent',
            'bg_color'           => '--sn-header-bg',
            'text_color'         => '--sn-ink',
            'menu_color'         => '--sn-menu',
            'menu_color_hover'   => '--sn-menu-hover',
            'menu_color_active'  => '--sn-menu-active',
            'menu_bg_hover'      => '--sn-menu-bg-hover',
            'logo_tagline_color' => '--sn-tagline',
            'cta_color_start'    => '--sn-cta-start',
            'cta_color_end'      => '--sn-cta-end',
            'cta_glow_color'     => '--sn-cta-glow',
            // The CTA's own surface (independent from every other element).
            'cta_bg_color'       => '--sn-cta-bg',
            'cta_text_color'     => '--sn-cta-text',
            'cta_hover_bg_color' => '--sn-cta-hover-bg',
            'cta_hover_text_color' => '--sn-cta-hover-text',
            'cta_border_color'   => '--sn-cta-border',
            // The phone number's own colors (independent from the CTA).
            'phone_color'        => '--sn-phone-color',
            'phone_hover_color'  => '--sn-phone-hover',
            'phone_glow_color'   => '--sn-phone-glow',
            // Action icon buttons share one ring unless overridden below.
            'action_icon_bg'     => '--sn-action-bg',
            'action_icon_border' => '--sn-action-border',
            'action_icon_color'  => '--sn-action-color',
            'wishlist_bg_color'  => '--sn-wishlist-bg',
            'burger_color'       => '--sn-burger-color',
            'drawer_bg'          => '--sn-drawer-bg',
            'drawer_text'        => '--sn-drawer-text',
        ];

        foreach ($map as $prop => $token) {
            if (isset($props[$prop]) && $props[$prop] !== '' && is_scalar($props[$prop])) {
                $out[$token] = (string) $props[$prop];
            }
        }

        // Compose topbar gradient when gradient stops are authored and no flat
        // topbar_bg override forces a solid color (or when gradient is explicit).
        $tgStart = trim((string) ($props['topbar_gradient_start'] ?? ''));
        $tgEnd = trim((string) ($props['topbar_gradient_end'] ?? ''));
        if (($tgStart !== '' || $tgEnd !== '') && empty($props['topbar_bg'])) {
            $start = $tgStart !== '' ? $tgStart : '#0c1931';
            $end = $tgEnd !== '' ? $tgEnd : '#166a74';
            $out['--sn-topbar-bg'] = "linear-gradient(100deg, {$start}, {$end})";
        }

        if (($n = self::numVal($props['logo_height'] ?? null)) !== null) {
            $h = max(20, min(120, (int) round($n)));
            $out['--sn-logo-h'] = $h . 'px';
        }
        if (($n = self::numVal($props['logo_height_tablet'] ?? null)) !== null) {
            $ht = max(16, min(110, (int) round($n)));
            $out['--sn-logo-h-tablet'] = $ht . 'px';
        }
        if (($n = self::numVal($props['logo_height_mobile'] ?? null)) !== null) {
            $hm = max(16, min(96, (int) round($n)));
            $out['--sn-logo-h-mobile'] = $hm . 'px';
        }
        $logoAnimDurRaw = trim((string) ($props['logo_animation_duration'] ?? '5'));
        $logoAnimDur = is_numeric($logoAnimDurRaw) ? max(1, min(20, (float) $logoAnimDurRaw)) . 's' : ($logoAnimDurRaw !== '' ? $logoAnimDurRaw : '5s');
        $out['--tb-hdr-logo-anim-dur'] = $logoAnimDur;
        $blur = self::numVal($props['sanobar_blur'] ?? $props['backdrop_blur'] ?? null);
        if ($blur !== null) {
            $out['--sn-blur'] = ((int) round($blur)) . 'px';
        }
        if (($n = self::numVal($props['content_max_width'] ?? null)) !== null && (int) round($n) > 0) {
            $out['--sn-container'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['min_height'] ?? null)) !== null && (int) round($n) > 0) {
            $out['--sn-header-min-h'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['header_radius'] ?? null)) !== null) {
            $out['--sn-header-radius'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['topbar_height'] ?? null)) !== null && (int) round($n) > 0) {
            $out['--sn-topbar-height'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['menu_gap'] ?? null)) !== null) {
            $out['--sn-menu-gap'] = ((int) round($n)) . 'px';
        }
        foreach ([
            'topbar_items_gap' => '--sn-topbar-gap',
            'topbar_padding_start' => '--sn-topbar-pad-start',
            'topbar_padding_end' => '--sn-topbar-pad-end',
            'topbar_msgs_offset' => '--sn-topbar-msgs-offset',
            'topbar_social_offset' => '--sn-topbar-social-offset',
        ] as $prop => $token) {
            if (($n = self::numVal($props[$prop] ?? null)) !== null) {
                $out[$token] = ((int) round($n)) . 'px';
            }
        }
        if (($n = self::numVal($props['menu_item_radius'] ?? null)) !== null) {
            $out['--sn-menu-radius'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['cta_border_width'] ?? null)) !== null) {
            $out['--sn-cta-border-w'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['cta_radius'] ?? null)) !== null) {
            $out['--sn-cta-radius'] = ((int) round($n)) . 'px';
        }
        foreach (['cta_padding_x' => '--sn-cta-pad-x', 'cta_padding_y' => '--sn-cta-pad-y',
            'cta_margin_top' => '--sn-cta-mt', 'cta_margin_bottom' => '--sn-cta-mb',
            'cta_margin_start' => '--sn-cta-ms', 'cta_margin_end' => '--sn-cta-me'] as $prop => $token) {
            if (($n = self::numVal($props[$prop] ?? null)) !== null) {
                $out[$token] = ((int) round($n)) . 'px';
            }
        }
        if (($n = self::numVal($props['cta_font_size'] ?? null)) !== null) {
            $out['--sn-cta-size'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['action_icon_radius'] ?? null)) !== null) {
            $out['--sn-action-radius'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['social_icon_size'] ?? null)) !== null) {
            $out['--sn-social-size'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['burger_size'] ?? null)) !== null) {
            $out['--sn-burger-size'] = ((int) round($n)) . 'px';
        }
        if (($n = self::numVal($props['drawer_width'] ?? null)) !== null) {
            $out['--sn-drawer-w'] = ((int) round($n)) . 'px';
        }

        // Fonts: brand/body stacks are separate variables so a text edit can
        // never change typography — only these two fields can.
        $out['--sn-font-brand'] = self::fontStack((string) ($props['sanobar_brand_font'] ?? 'lalezar'), '"Lalezar","Vazirmatn",Tahoma,sans-serif');
        $out['--sn-font-body'] = self::fontStack((string) ($props['sanobar_body_font'] ?? 'vazirmatn'), '"Vazirmatn",Tahoma,sans-serif');

        // Menu typography (the shared `menu_typography` object): size/weight/
        // leading/tracking/family token, consumed only by the nav links.
        $typo = is_array($props['menu_typography'] ?? null) ? $props['menu_typography'] : [];
        if ($typo !== []) {
            if (isset($typo['size']) && is_numeric($typo['size'])) {
                $out['--sn-menu-size'] = ((int) $typo['size']) . 'px';
            }
            if (isset($typo['weight']) && is_numeric($typo['weight'])) {
                $out['--sn-menu-weight'] = (string) (int) $typo['weight'];
            }
            if (isset($typo['lineHeight']) && is_numeric($typo['lineHeight'])) {
                $out['--sn-menu-lh'] = (string) (float) $typo['lineHeight'];
            }
            if (isset($typo['letterSpacing']) && is_numeric($typo['letterSpacing'])) {
                $out['--sn-menu-ls'] = ((int) $typo['letterSpacing']) . 'px';
            }
            $token = (string) ($typo['fontToken'] ?? '');
            if ($token === 'heading') {
                $out['--sn-menu-font'] = 'var(--sn-font-brand)';
            } elseif ($token === 'body') {
                $out['--sn-menu-font'] = 'var(--sn-font-body)';
            }
        }

        // Transitions: Sanobar-specific header-wide pair first, then generic
        // sticky-scoped ones as fallback, plus independent CTA and phone
        // pairs that fall back to the header-wide values only when unset.
        $dur = self::durationMs($props['sanobar_transition_duration'] ?? $props['transition_duration'] ?? null);
        $ease = self::easing((string) ($props['sanobar_transition_easing'] ?? $props['transition_easing'] ?? ''));
        $out['--sn-trans-dur'] = $dur . 'ms';
        $out['--sn-trans-ease'] = $ease;
        $out['--sn-cta-trans-dur'] = (isset($props['cta_transition_duration']) && is_numeric($props['cta_transition_duration'])
            ? self::durationMs($props['cta_transition_duration']) : $dur) . 'ms';
        $out['--sn-cta-trans-ease'] = isset($props['cta_transition_easing']) && (string) $props['cta_transition_easing'] !== ''
            ? self::easing((string) $props['cta_transition_easing']) : $ease;
        $out['--sn-phone-trans-dur'] = (isset($props['phone_transition_duration']) && is_numeric($props['phone_transition_duration'])
            ? self::durationMs($props['phone_transition_duration']) : $dur) . 'ms';
        $out['--sn-phone-trans-ease'] = isset($props['phone_transition_easing']) && (string) $props['phone_transition_easing'] !== ''
            ? self::easing((string) $props['phone_transition_easing']) : $ease;

        return $out;
    }

    private static function fontStack(string $value, string $fallback): string
    {
        return match (strtolower(trim($value))) {
            'lalezar' => '"Lalezar","Vazirmatn",Tahoma,sans-serif',
            'vazirmatn' => '"Vazirmatn",Tahoma,sans-serif',
            'system' => 'Tahoma,sans-serif',
            default => $fallback,
        };
    }

    private static function numVal(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (is_array($value) && isset($value['size']) && is_numeric($value['size'])) {
            return (float) $value['size'];
        }
        if (is_string($value) && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*(?:px|rem|em|%)?\s*$/i', $value, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    private static function durationMs(mixed $value): int
    {
        return is_numeric($value) ? max(0, min(2000, (int) $value)) : 250;
    }

    private static function easing(string $value): string
    {
        $value = trim($value);
        if (in_array($value, ['ease', 'ease-in', 'ease-out', 'ease-in-out', 'linear'], true)) {
            return $value;
        }
        if (preg_match('/^cubic-bezier\(\s*[-\d.]+\s*(?:,\s*[-\d.]+\s*){3}\)$/', $value) === 1) {
            return $value;
        }

        return 'ease-in-out';
    }

    /** Boolean prop with an explicit schema default when the key is absent. */
    private static function flag(array $props, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $props)) {
            return $default;
        }

        return filter_var($props[$key], FILTER_VALIDATE_BOOLEAN);
    }

    private static function formId(string $variant): string
    {
        self::$formSeq++;
        $block = (string) (self::$context['block_id'] ?? 'header');
        $block = preg_replace('/[^A-Za-z0-9_-]+/', '-', $block) ?? 'header';

        return 'sn-' . $variant . '-' . trim($block, '-') . '-' . self::$formSeq;
    }

    private static function topbar(array $props): string
    {
        if (empty($props['topbar_enable'])) {
            return '';
        }

        $badge = trim((string) ($props['topbar_badge'] ?? 'پیشنهاد ویژه'));
        $text  = trim((string) ($props['topbar_text'] ?? ''));
        $cta   = trim((string) ($props['topbar_end_text'] ?? ''));
        $url   = trim((string) ($props['topbar_end_url'] ?? ($props['topbar_url'] ?? '/pricing')));
        $hideMobile = self::flag($props, 'topbar_hide_mobile', false) ? ' sn-topbar--hide-mobile' : '';
        $topbarAlign = (string) ($props['topbar_align'] ?? 'center');
        if (!in_array($topbarAlign, ['center', 'start', 'end', 'between'], true)) {
            $topbarAlign = 'center';
        }

        $h  = '<div class="sn-topbar' . $hideMobile . '"'
            . self::inspectorField('topbar_text')
            . self::inspector('topbar', 'topbar_bg', 'topbar_hide_mobile')
            . '><div class="sn-topbar__inner sn-topbar__inner--align-' . $topbarAlign . '">';
        $msgsHtml = '';
        if ($badge !== '') {
            $msgsHtml .= '<span class="sn-topbar__badge"' . self::inspectorField('topbar_badge') . '>'
                . self::text($badge) . '</span>';
        }
        if ($text !== '') {
            $msgsHtml .= '<span>' . self::text($text) . '</span>';
        }
        foreach ((array) ($props['topbar_links'] ?? []) as $link) {
            if (! is_array($link)) {
                continue;
            }
            $label = trim((string) ($link['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $msgsHtml .= '<a class="sn-topbar__link" href="' . self::attr(self::url((string) ($link['url'] ?? '#'))) . '"'
                . self::inspectorField('topbar_links')
                . self::inspector('topbar', 'topbar_bg', 'topbar_hide_mobile') . '>'
                . self::text($label) . '</a>';
        }
        if ($cta !== '') {
            $msgsHtml .= '<a class="sn-topbar__link" href="' . self::attr(self::url($url)) . '"'
                . self::inspectorField('topbar_end_text') . '>'
                . self::text($cta) . '</a>';
        }

        $contacts = '';
        $phone = trim((string) ($props['topbar_phone'] ?? ''));
        if ($phone !== '') {
            $contacts .= '<a class="sn-topbar__contact" href="' . self::attr(self::telHref($phone)) . '"'
                . self::inspectorField('topbar_phone') . '>' . self::icon('phone', 'sn-icon') . '<span>' . self::text($phone) . '</span></a>';
        }
        $email = trim((string) ($props['topbar_email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $contacts .= '<a class="sn-topbar__contact" href="mailto:' . self::attr($email) . '"'
                . self::inspectorField('topbar_email') . '>' . self::icon('mail', 'sn-icon') . '<span>' . self::text($email) . '</span></a>';
        }
        $address = trim((string) ($props['topbar_address'] ?? ''));
        if ($address !== '') {
            $contacts .= '<span class="sn-topbar__contact"' . self::inspectorField('topbar_address') . '>'
                . self::icon('map-pin', 'sn-icon') . '<span>' . self::text($address) . '</span></span>';
        }
        if ($contacts !== '') {
            $msgsHtml .= '<span class="sn-topbar__contacts">' . $contacts . '</span>';
        }

        $topbarSlots = [
            'topbar_msgs' => $msgsHtml,
            'topbar_social' => self::socialHtml($props, 'topbar'),
        ];
        $layout = \SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver::resolve($props);
        $topbarOrder = $layout['rows']['topbar'] ?? ['topbar_msgs', 'topbar_social'];
        $orderedTopbar = '';
        foreach ($topbarOrder as $slotKey) {
            $orderedTopbar .= $topbarSlots[$slotKey] ?? '';
        }

        return $h . $orderedTopbar . '</div></div>';
    }

    /** Digits-only tel: href from an authored (possibly Persian) number. */
    private static function telHref(string $phone): string
    {
        $latin = strtr($phone, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $digits = preg_replace('/[^0-9+]/', '', $latin) ?? '';

        return $digits !== '' ? 'tel:' . $digits : '#';
    }

    /** @return list<array<string, mixed>> */
    private static function socialLinks(array $props): array
    {
        $links = $props['social_links'] ?? [];

        return is_array($links) ? array_values(array_filter($links, 'is_array')) : [];
    }

    /**
     * The shared social visibility resolution (mirrors HeaderDataResolver):
     * absent keys keep the pre-split legacy behaviour exactly.
     */
    private static function socialVisible(array $props, string $variant): bool
    {
        if ($variant === 'topbar') {
            return array_key_exists('show_social_topbar', $props)
                ? (bool) $props['show_social_topbar']
                : (bool) ($props['topbar_social_links'] ?? true);
        }
        if (array_key_exists('show_social_main', $props)) {
            return (bool) $props['show_social_main'];
        }
        if (array_key_exists('show_social_in_main_header', $props)) {
            return (bool) $props['show_social_in_main_header'];
        }
        if (array_key_exists('header_social_display', $props)) {
            return in_array((string) $props['header_social_display'], ['main_header', 'all'], true);
        }

        return true;
    }

    private static function socialHtml(array $props, string $variant): string
    {
        $links = self::socialLinks($props);
        $visible = $variant === 'drawer'
            ? self::flag($props, 'drawer_show_social', true)
            : self::socialVisible($props, $variant);
        if ($links === [] || ! $visible) {
            return '';
        }
        $brand = ($props['social_style'] ?? '') === 'brand';
        $field = $variant === 'topbar' ? 'show_social_topbar' : ($variant === 'drawer' ? 'drawer_show_social' : 'show_social_main');
        $target = $variant === 'drawer' ? 'mobile' : ($variant === 'topbar' ? 'topbar' : 'social');
        $items = '';
        foreach ($links as $link) {
            $url = trim((string) ($link['url'] ?? ''));
            if ($url === '' || $url === '#') {
                continue;
            }
            $network = (string) ($link['network'] ?? '');
            if (! SocialNetworks::has($network)) {
                $network = SocialNetworks::detect($url) ?? '';
            }
            $label = trim((string) ($link['label'] ?? ''));
            $name = $label !== '' ? $label : ($network !== '' ? SocialNetworks::label($network) : '');
            if ($name === '' && $network === '') {
                continue;
            }
            $inner = $network !== '' ? SocialNetworks::svg($network) : self::text($name);
            $external = $network === '' || SocialNetworks::opensExternally($network)
                ? ' target="_blank" rel="noopener noreferrer"' : '';
            $style = '';
            $custom = trim((string) ($link['custom_color'] ?? ''));
            if ($custom !== '') {
                $style = ' style="--sn-social-custom:' . self::attr($custom) . '"';
            } elseif ($brand && $network !== '' && SocialNetworks::brandColor($network) !== '') {
                $style = ' style="--sn-social-custom:' . self::attr(SocialNetworks::brandColor($network)) . '"';
            }
            $items .= '<a class="sn-social__link' . ($network !== '' ? ' sn-social__link--' . self::attr($network) : '') . '" href="'
                . self::attr(self::url($url)) . '"' . $external . $style
                . ' aria-label="' . self::attr($name) . '" title="' . self::attr($name) . '"'
                . self::inspectorField('social_links')
                . self::inspector($target, 'social_icon_size', 'show_social_main') . '>'
                . $inner . '</a>';
        }
        if ($items === '') {
            return '';
        }

        return '<span class="sn-social sn-social--' . $variant . '"' . self::inspectorField($field)
            . self::inspector($target, 'social_icon_size', 'show_social_main') . '>' . $items . '</span>';
    }

    private static function header(array $props): string
    {
        $sticky = empty($props['sticky']) ? '' : ' sn-header--sticky';
        $layout = \SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver::resolve($props);
        $mainOrder = $layout['rows']['main'] ?? ['logo', 'menu', 'search', 'social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle', 'cta2', 'cta', 'burger'];

        $h  = '<header class="sn-header' . $sticky . '" data-sn-header>';
        $h .= '<div class="sn-container sn-row">';

        // Preserve default order rendering verbatim (actions grouped inside .sn-actions),
        // while honoring menu <-> logo ordering changes from the N-row layout resolver.
        $logoIdx = array_search('logo', $mainOrder, true);
        $menuIdx = array_search('menu', $mainOrder, true);
        if ($logoIdx !== false && $menuIdx !== false && $menuIdx < $logoIdx) {
            $h .= self::nav($props);
            $h .= self::brand($props);
        } else {
            $h .= self::brand($props);
            $h .= self::nav($props);
        }
        $h .= self::actions($props);
        $h .= '</div></header>';

        return $h;
    }

    private static function mediaSrc(mixed $value): string
    {
        if (isset(self::$context['media_resolver']) && is_callable(self::$context['media_resolver'])) {
            $resolved = (string) (self::$context['media_resolver'])($value);
            if ($resolved !== '') {
                return $resolved;
            }
        }
        if (is_string($value)) {
            $trimmed = trim($value);

            return preg_match('/^\s*(javascript|data|vbscript):/i', $trimmed) === 1 ? '' : $trimmed;
        }
        if (is_array($value)) {
            foreach (['url', 'src', 'path', 'original_url'] as $k) {
                if (! empty($value[$k]) && is_string($value[$k])) {
                    $trimmed = trim($value[$k]);
                    if (preg_match('/^\s*(javascript|data|vbscript):/i', $trimmed) !== 1) {
                        return $trimmed;
                    }
                }
            }
        }

        return '';
    }

    private static function brand(array $props): string
    {
        $name        = (string) ($props['logo_text'] ?? ($props['brand_name'] ?? ''));
        $tagline     = (string) ($props['logo_tagline'] ?? '');
        $desktopLogo = self::mediaSrc($props['logo_image'] ?? ($props['logo_url_image'] ?? ''));
        $mobileLogo  = self::mediaSrc($props['mobile_logo'] ?? ($props['logo_mobile_image'] ?? ''));
        $logoAlt     = trim((string) ($props['logo_alt'] ?? '')) ?: $name;
        $href        = self::url((string) ($props['logo_url'] ?? '/'));

        $logoAnim = preg_replace('/[^a-zA-Z0-9_-]+/', '', trim((string) ($props['logo_animation'] ?? 'none'))) ?: 'none';
        $logoAnimClass = ($logoAnim !== '' && $logoAnim !== 'none') ? ' tb-logo-anim--' . $logoAnim : '';

        $h  = '<a class="sn-brand" href="' . self::attr($href) . '"'
            . self::inspectorField('logo_text')
            . self::inspector('logo', 'logo_height', 'sticky') . '>';

        $hasMobileSpecific = $mobileLogo !== '';
        $desktopClass = 'sn-brand__mark' . ($hasMobileSpecific ? ' sn-brand__mark--desktop' : '') . ($desktopLogo !== '' ? ' sn-brand__mark--img' : '') . $logoAnimClass;

        if ($desktopLogo !== '') {
            $h .= '<span class="' . self::attr($desktopClass) . '"><img src="' . self::attr($desktopLogo) . '" alt="'
                . self::attr($logoAlt) . '" loading="eager" decoding="async"></span>';
        } else {
            $h .= '<span class="' . self::attr($desktopClass) . '" aria-hidden="true">' . self::brandMark() . '</span>';
        }

        if ($hasMobileSpecific) {
            $mobileClass = 'sn-brand__mark sn-brand__mark--mobile sn-brand__mark--img' . $logoAnimClass;
            $h .= '<span class="' . self::attr($mobileClass) . '"><img src="' . self::attr($mobileLogo) . '" alt="'
                . self::attr($logoAlt) . '" loading="eager" decoding="async"></span>';
        }

        $h .= '<span class="sn-brand__name"><strong>' . self::text($name) . '</strong>';
        if ($tagline !== '') {
            $h .= '<small' . self::inspectorField('logo_tagline') . '>' . self::text($tagline) . '</small>';
        }

        return $h . '</span></a>';
    }

    private static function nav(array $props): string
    {
        $links = self::links($props);
        if ($links === []) {
            return '';
        }

        $h = '<nav class="sn-nav" aria-label="ناوبری اصلی"' . self::inspectorField('nav_links')
           . self::inspector('menu', 'menu_typography', 'burger_breakpoint')
           . '><ul class="sn-nav__list">';

        foreach ($links as $i => $link) {
            $label   = (string) ($link['label'] ?? '');
            $url     = self::url((string) ($link['url'] ?? '#'));
            $columns = self::columns($link);

            if ($columns === []) {
                $icon = trim((string) ($link['icon'] ?? ''));
                $h .= '<li class="sn-nav__item"><a class="sn-nav__link" href="'
                    . self::attr($url) . '"'
                    . self::inspectorField('nav_links')
                    . self::inspector('menu', 'menu_typography', 'burger_breakpoint') . '>'
                    . ($icon !== '' ? self::icon($icon, 'sn-icon sn-nav__icon') : '')
                    . self::text($label) . '</a></li>';
                continue;
            }

            $id = 'sn-mega-' . $i;
            $h .= '<li class="sn-nav__item sn-nav__item--mega" data-sn-mega-item>';
            $h .= '<button class="sn-nav__link sn-nav__trigger" type="button" aria-expanded="false"'
                . ' aria-controls="' . self::attr($id) . '" data-sn-mega-trigger'
                . self::inspectorField('nav_links')
                . self::inspector('menu', 'menu_typography', 'burger_breakpoint') . '>'
                . self::text($label) . self::icon('chevron', 'sn-icon sn-chevron') . '</button>';
            $h .= '<div class="sn-mega" id="' . self::attr($id) . '">'
                . self::megaShell($link, $columns) . '</div>';
            $h .= '</li>';
        }

        return $h . '</ul></nav>';
    }

    private static function megaShell(array $link, array $columns): string
    {
        $h  = '<div class="sn-mega__shell">';
        $h .= '<span class="sn-mega__ornament sn-mega__ornament--start" aria-hidden="true">'
            . self::ornament() . '</span>';
        $h .= '<span class="sn-mega__ornament sn-mega__ornament--end" aria-hidden="true">'
            . self::ornament() . '</span>';

        $title = (string) ($link['mega_title'] ?? '');
        $sub   = (string) ($link['mega_subtitle'] ?? '');
        if ($title !== '' || $sub !== '') {
            $h .= '<div class="sn-mega__heading">' . self::motif()
                . '<span><strong>' . self::text($title) . '</strong>'
                . '<span>' . self::text($sub) . '</span></span></div>';
        }

        $colCount = count($columns);
        $gridClass = 'sn-mega__grid' . ($colCount === 4 ? ' sn-mega__grid--4' : '');
        $h .= '<div class="' . $gridClass . '" style="--sn-mega-cols:' . $colCount . '">';
        foreach ($columns as $col) {
            $h .= self::megaColumn($col);
        }
        $h .= '</div>';

        $h .= self::megaFooter($link);

        return $h . '</div>';
    }

    private static function megaColumn(array $col): string
    {
        $h  = '<section class="sn-col">';
        $h .= '<h2 class="sn-col__title"><span class="sn-col__motif">'
            . self::icon((string) ($col['icon'] ?? 'box'), 'sn-icon') . '</span>'
            . self::text((string) ($col['title'] ?? '')) . '</h2>';

        $desc = (string) ($col['description'] ?? ($col['subtitle'] ?? ''));
        if ($desc !== '') {
            $h .= '<p class="sn-col__desc">' . self::text($desc) . '</p>';
        }

        $rawItems = is_array($col['items'] ?? ($col['links'] ?? null)) ? ($col['items'] ?? $col['links']) : [];
        $cards = is_array($col['cards'] ?? ($col['plans'] ?? null)) ? ($col['cards'] ?? $col['plans']) : [];
        $plainItems = [];
        foreach ($rawItems as $rawItem) {
            if (!is_array($rawItem)) {
                continue;
            }
            $isPlan = (($rawItem['item_type'] ?? '') === 'plan') || trim((string) ($rawItem['plan_price'] ?? '')) !== '';
            if ($isPlan) {
                if (($col['cards'] ?? ($col['plans'] ?? null)) === null) {
                    $cards[] = [
                        'title' => $rawItem['label'] ?? ($rawItem['title'] ?? ''),
                        'price' => $rawItem['plan_price'] ?? ($rawItem['badge'] ?? ''),
                        'description' => $rawItem['description'] ?? ($rawItem['plan_meta'] ?? ''),
                        'url' => $rawItem['url'] ?? '#',
                        'featured' => !empty($rawItem['plan_hot']) || !empty($rawItem['featured']),
                    ];
                }
                continue;
            }
            $plainItems[] = $rawItem;
        }

        if ($cards !== []) {
            $h .= '<div class="sn-prices">';
            foreach ($cards as $card) {
                $featured = empty($card['featured']) ? '' : ' sn-price--featured';
                $h .= '<a class="sn-price' . $featured . '" href="'
                    . self::attr(self::url((string) ($card['url'] ?? '#'))) . '">'
                    . '<span class="sn-price__top"><strong>'
                    . self::text((string) ($card['title'] ?? '')) . '</strong>'
                    . '<em>' . self::text((string) ($card['price'] ?? ($card['badge'] ?? ''))) . '</em>'
                    . '</span><small>' . self::text((string) ($card['description'] ?? ($card['desc'] ?? ''))) . '</small></a>';
            }
            $h .= '</div>';
        }

        if ($plainItems !== []) {
            $h .= '<div class="sn-links">';
            foreach ($plainItems as $item) {
                $badge = trim((string) ($item['badge'] ?? ''));
                $desc2 = (string) ($item['description'] ?? ($item['desc'] ?? ''));

                $h .= '<a class="sn-link" href="'
                    . self::attr(self::url((string) ($item['url'] ?? '#'))) . '"'
                    . self::inspectorField('nav_links')
                    . self::inspector('menu', 'menu_typography', 'burger_breakpoint') . '>'
                    . '<span class="sn-link__icon">'
                    . self::icon((string) ($item['icon'] ?? 'box'), 'sn-icon') . '</span>'
                    . '<span class="sn-link__copy"><strong>'
                    . self::text((string) ($item['label'] ?? ($item['title'] ?? '')));
                if ($badge !== '') {
                    $h .= '<em class="sn-pill">' . self::text($badge) . '</em>';
                }
                $h .= '</strong>';
                if ($desc2 !== '') {
                    $h .= '<small>' . self::text($desc2) . '</small>';
                }
                $h .= '</span></a>';
            }
            $h .= '</div>';
        }

        $more = trim((string) ($col['footer_text'] ?? ($col['show_all_label'] ?? '')));
        $moreUrl = (string) ($col['footer_url'] ?? ($col['show_all_url'] ?? '#'));
        if ($more !== '') {
            $h .= '<a class="sn-col__more" href="'
                . self::attr(self::url($moreUrl)) . '"'
                . self::inspectorField('nav_links')
                . self::inspector('menu', 'menu_typography', 'burger_breakpoint') . '>'
                . self::icon('arrow', 'sn-icon') . self::text($more) . '</a>';
        }

        return $h . '</section>';
    }

    /** @return array{trust: array<int, mixed>, cta: string, cta_url: string} */
    private static function resolveMegaFooter(array $link): array
    {
        $trust = $link['mega_footer_items'] ?? $link['trust_items'] ?? [];
        $cta   = trim((string) ($link['mega_footer_cta_text'] ?? ($link['mega_footer_cta_label'] ?? ($link['mega_footer_demo_label'] ?? ''))));
        $ctaUrl = (string) ($link['mega_footer_cta_url'] ?? ($link['mega_footer_demo_url'] ?? '#'));

        // Reference fallback: a mega menu should still render its footer bar when
        // legacy/sparse props omitted footer fields.
        if ((! is_array($trust) || $trust === []) && $cta === '') {
            $defaults = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::sanobarNavLinks();
            $fallback = is_array($defaults[0] ?? null) ? $defaults[0] : [];
            $trust = $fallback['mega_footer_items'] ?? [];
            $cta = trim((string) ($fallback['mega_footer_cta_text'] ?? ($fallback['mega_footer_cta_label'] ?? '')));
            $ctaUrl = (string) ($fallback['mega_footer_cta_url'] ?? '#');
        }

        return [
            'trust' => is_array($trust) ? $trust : [],
            'cta' => $cta,
            'cta_url' => $ctaUrl,
        ];
    }

    private static function megaFooter(array $link): string
    {
        $resolved = self::resolveMegaFooter($link);
        $trust = $resolved['trust'];
        $cta = $resolved['cta'];
        $ctaUrl = $resolved['cta_url'];

        if ($trust === [] && $cta === '') {
            return '';
        }

        $h = '<div class="sn-mega__footer">';
        if (is_array($trust)) {
            foreach ($trust as $item) {
                $label = is_array($item) ? (string) ($item['label'] ?? '') : (string) $item;
                $ic    = is_array($item) ? (string) ($item['icon'] ?? 'check') : 'check';
                $h    .= '<span class="sn-trust"><span class="sn-trust__symbol">'
                       . self::icon($ic, 'sn-icon') . '</span>' . self::text($label) . '</span>';
            }
        }
        if ($cta !== '') {
            $h .= '<a class="sn-btn sn-btn--orange sn-mega__action" href="'
                . self::attr(self::url($ctaUrl)) . '"'
                . self::inspectorField('mega_footer_cta_text')
                . self::inspector('cta', 'cta_style', 'sticky') . '>'
                . self::text($cta) . self::icon('arrow', 'sn-icon') . '</a>';
        }

        return $h . '</div>';
    }

    /**
     * The host search routes from context (same contract as the base
     * header's searchForm): scope => [action, params, param]. Validated
     * the same way; [] means the inert preview form.
     *
     * @return array{routes: array<string, array{action: string, params: array<string, string>, param: string}>, scope: string, param: string, attrs: string, hidden: string}
     */
    private static function searchContext(array $props): array
    {
        $scope = (string) ($props['search_scope'] ?? 'all');
        $scope = in_array($scope, ['all', 'products', 'posts'], true) ? $scope : 'all';
        $search = self::$context['site_endpoints']['search'] ?? null;
        $routes = [];
        foreach (['all', 'products', 'posts'] as $key) {
            $route = is_array($search) ? ($search[$key] ?? null) : null;
            $action = is_array($route) ? (string) ($route['action'] ?? '') : '';
            if ($action === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $action) === 1) {
                continue;
            }
            $params = [];
            foreach ((array) ($route['params'] ?? []) as $k => $v) {
                if (is_string($k) && preg_match('/^[a-z_]{1,32}$/', $k) === 1 && is_scalar($v)) {
                    $params[$k] = (string) $v;
                }
            }
            $param = preg_match('/^[a-z_]{1,32}$/', (string) ($route['param'] ?? 'q')) === 1
                ? (string) ($route['param'] ?? 'q') : 'q';
            $routes[$key] = ['action' => $action, 'params' => $params, 'param' => $param];
        }
        if ($routes === []) {
            return ['routes' => [], 'scope' => $scope, 'param' => 'q', 'attrs' => ' action="#" onsubmit="event.preventDefault();"', 'hidden' => ''];
        }
        if (! isset($routes[$scope])) {
            $scope = isset($routes['all']) ? 'all' : (string) array_key_first($routes);
        }
        $primary = $routes[$scope];
        $suggest = (string) (is_array(self::$context['site_endpoints'] ?? null) ? (self::$context['site_endpoints']['suggest'] ?? '') : '');
        $attrs = ' method="get" action="' . self::attr($primary['action']) . '"'
            . ' data-tb-search="' . self::attr((string) json_encode($routes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"'
            . ' data-tb-scope="' . self::attr($scope) . '"';
        if ($suggest !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($suggest)) {
            $attrs .= ' data-tb-suggest="' . self::attr($suggest) . '"';
        }
        $hidden = '';
        foreach ($primary['params'] as $k => $v) {
            $hidden .= '<input type="hidden" name="' . self::attr($k) . '" value="' . self::attr($v) . '">';
        }

        return ['routes' => $routes, 'scope' => $scope, 'param' => $primary['param'], 'attrs' => $attrs, 'hidden' => $hidden];
    }

    private static function searchFormHtml(array $props, string $variant): string
    {
        $ctx = self::searchContext($props);
        $placeholder = trim((string) ($props['search_placeholder'] ?? '')) ?: 'جستجو...';
        $formId = self::formId('search');
        $inputId = $formId . '-input';

        $suggestTitle = trim((string) ($props['storefront_search_suggestions_title'] ?? ''));
        $suggestItems = is_array($props['storefront_search_suggestions'] ?? null) ? $props['storefront_search_suggestions'] : [];
        $suggestHtml = '';
        foreach ($suggestItems as $suggestion) {
            if (! is_array($suggestion)) {
                continue;
            }
            $label = trim((string) ($suggestion['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $url = trim((string) ($suggestion['url'] ?? ''));
            $suggestHtml .= $url !== ''
                ? '<a class="tb-sfv1-suggest-item" href="' . self::attr(self::url($url)) . '">' . self::text($label) . '</a>'
                : '<button type="button" class="tb-sfv1-suggest-item" data-tb-search-fill="' . self::attr($label) . '">' . self::text($label) . '</button>';
        }

        $suggestEndpoint = (string) (is_array(self::$context['site_endpoints'] ?? null) ? (self::$context['site_endpoints']['suggest'] ?? '') : '');
        $hasLiveSuggest = $suggestEndpoint !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($suggestEndpoint);
        $panelId = $formId . '-suggest';
        $panel = '';
        if ($suggestTitle !== '' || $suggestHtml !== '' || $hasLiveSuggest) {
            $panel = '<div id="' . self::attr($panelId) . '" class="tb-sfv1-suggest" data-tb-sfv1-panel hidden>'
                . '<div class="tb-sfv1-suggest-static" data-tb-sfv1-static>'
                . ($suggestTitle !== '' ? '<strong class="tb-sfv1-suggest-title">' . self::text($suggestTitle) . '</strong>' : '')
                . $suggestHtml
                . '</div>'
                . '<div class="tb-sfv1-suggest-live" data-tb-sfv1-live hidden></div>'
                . '<p class="tb-sfv1-suggest-status" data-tb-sfv1-status role="status" aria-live="polite" hidden></p>'
                . '<a class="tb-sfv1-suggest-all" data-tb-sfv1-all href="#" hidden></a>'
                . '</div>';
        }

        $inspectorAttrs = $variant === 'drawer'
            ? self::inspectorField('drawer_show_search') . self::inspector('search', 'action_icon_bg', 'search_scope')
            : self::inspector('search', 'action_icon_bg', 'search_scope');

        $mode = ($props['search_mode'] ?? 'icon') === 'input' ? 'input' : 'icon';
        $wrapClass = 'tb-sfv1-search-wrap' . ($variant !== 'drawer' && $mode === 'icon' ? ' tb-sfv1-search-wrap--icon' : '');
        $formClass = $variant === 'drawer' ? 'tb-sfv1-search sn-drawer__search' : 'tb-sfv1-search';

        return '<div class="' . $wrapClass . '"' . $inspectorAttrs . '>'
            . '<form id="' . self::attr($formId) . '" class="' . $formClass . '" role="search"' . $ctx['attrs'] . '>'
            . '<input id="' . self::attr($inputId) . '" type="search" name="' . self::attr($ctx['param']) . '" class="tb-sfv1-search-input"'
            . ' placeholder="' . self::attr($placeholder) . '" autocomplete="off" enterkeyhint="search"'
            . ($panel !== '' ? ' aria-controls="' . self::attr($panelId) . '" aria-expanded="false"' : '') . '>'
            . $ctx['hidden']
            . '<button type="submit" class="tb-sfv1-search-submit" aria-label="جستجو">' . self::icon('search', 'sn-icon') . '</button>'
            . '</form>'
            . $panel
            . '</div>';
    }

    private static function cartHtml(array $props): string
    {
        $cart = self::$context['site_endpoints']['cart'] ?? null;
        $valid = is_array($cart);
        $urls = [];
        if ($valid) {
            foreach (['page', 'mini', 'add', 'remove'] as $key) {
                $url = is_string($cart[$key] ?? null) ? trim($cart[$key]) : '';
                if ($url === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $url) === 1) {
                    $valid = false;
                    break;
                }
                $urls[$key] = $url;
            }
            if ($valid) {
                $update = is_string($cart['update'] ?? null) ? trim($cart['update']) : '';
                if ($update !== '' && preg_match('/^\s*(javascript|data|vbscript):/i', $update) !== 1) {
                    $urls['update'] = $update;
                }
            }
        }
        $icon = self::icon('cart', 'sn-icon');
        if (! $valid) {
            return '<button class="sn-iconbtn sn-cart-trigger" type="button" aria-expanded="false" aria-haspopup="dialog" aria-label="سبد خرید"'
                . self::inspectorField('show_cart')
                . self::inspector('cart', 'action_icon_bg', 'sticky') . '>' . $icon . '</button>';
        }
        $count = max(0, (int) ($cart['count'] ?? 0));
        $activeClass = $count > 0 ? ' is-cart-active' : '';
        $effect = trim((string) ($props['cart_active_effect'] ?? 'shake'));
        $badge = '<span class="sn-cart-badge tb-cart-badge" data-tb-cart-count' . ($count > 0 ? '' : ' hidden') . '>' . $count . '</span>';

        return '<button class="sn-iconbtn sn-cart-trigger tb-cart-trigger' . $activeClass . '" type="button" aria-expanded="false" aria-haspopup="dialog" aria-label="سبد خرید"'
            . ' data-tb-cart-open'
            . ' data-tb-cart-effect="' . self::attr($effect) . '"'
            . ' data-tb-cart="' . self::attr((string) json_encode($urls, JSON_UNESCAPED_SLASHES)) . '"'
            . self::inspectorField('show_cart')
            . self::inspector('cart', 'action_icon_bg', 'sticky') . '>'
            . $icon . $badge . '</button>';
    }

    private static function phoneHtml(array $props): string
    {
        $phone = trim((string) ($props['phone'] ?? ''));
        if ($phone === '') {
            return '';
        }
        $glow = self::flag($props, 'phone_glow_enabled', false) || trim((string) ($props['phone_glow_color'] ?? '')) !== '';

        return '<a class="sn-phone' . ($glow ? ' sn-phone--glow' : '') . '" href="' . self::attr(self::telHref($phone)) . '"'
            . self::inspectorField('phone')
            . self::inspector('phone', 'phone_color', 'phone_glow_enabled') . '>'
            . self::icon('phone', 'sn-icon') . '<span>' . self::text($phone) . '</span></a>';
    }

    private static function actions(array $props): string
    {
        $h = '<div class="sn-actions" data-inspector-group="actions">';

        if (! empty($props['show_search'])) {
            $h .= self::searchFormHtml($props, 'main');
        }
        $h .= self::socialHtml($props, 'main');
        $h .= self::phoneHtml($props);
        if (! empty($props['show_cart'])) {
            $h .= self::cartHtml($props);
        }
        if (! empty($props['show_wishlist'])) {
            $rawWishUrl = trim((string) ($props['wishlist_url'] ?? ''));
            if ($rawWishUrl === '' || $rawWishUrl === '/wishlist') {
                $rawWishUrl = '/shop/wishlist';
            }
            $wishUrl = self::url($rawWishUrl);
            $wishCount = (int) (self::$context['site_endpoints']['wishlist']['count'] ?? 0);
            $h .= '<a class="sn-iconbtn tb-nav-header-wishlist" href="' . self::attr($wishUrl) . '" aria-label="علاقه‌مندی‌ها"'
                . self::inspectorField('show_wishlist')
                . self::inspector('wishlist', 'wishlist_bg_color', 'sticky') . '>'
                . self::icon('heart', 'sn-icon')
                . ($wishCount > 0 ? '<span class="sn-badge" data-tb-wishlist-count>' . $wishCount . '</span>' : '')
                . '</a>';
        }
        if (! empty($props['show_account'])) {
            $accountUrl = self::url((string) (self::$context['account_url'] ?? '/account'));
            $h .= '<a class="sn-iconbtn" href="' . self::attr($accountUrl) . '" aria-label="حساب کاربری"'
                . self::inspectorField('show_account')
                . self::inspector('account', 'action_icon_bg', 'sticky') . '>'
                . self::icon('users', 'sn-icon') . '</a>';
        }
        if (! empty($props['show_dark_toggle'])) {
            $darkHtml = self::$context['dark_toggle_html'] ?? '';
            if (is_string($darkHtml) && $darkHtml !== '') {
                $h .= str_replace('class="tb-theme-toggle tb-nav-header-icon-link"', 'class="sn-iconbtn tb-theme-toggle tb-nav-header-icon-link"', $darkHtml);
            } else {
                $h .= '<button type="button" class="sn-iconbtn tb-theme-toggle" aria-label="تغییر به حالت شب"'
                    . self::inspectorField('show_dark_toggle')
                    . self::inspector('dark_toggle', 'action_icon_bg', 'sticky') . '>'
                    . self::icon('moon', 'sn-icon') . '</button>';
            }
        }

        $cta2 = trim((string) ($props['cta2_text'] ?? ''));
        if ($cta2 === '' && self::flag($props, 'show_login_btn', false)) {
            $cta2 = 'ورود';
        }
        if ($cta2 !== '') {
            $cta2Icon = trim((string) ($props['cta2_icon'] ?? ''));
            $h .= '<a class="sn-btn sn-btn--outline" href="'
                . self::attr(self::url((string) ($props['cta2_url'] ?? '#'))) . '"'
                . self::inspectorField('cta2_text')
                . self::inspector('login', 'cta2_style', 'sticky') . '>'
                . ($cta2Icon !== '' ? self::icon($cta2Icon, 'sn-icon') : self::icon('login', 'sn-icon'))
                . self::text($cta2) . '</a>';
        }

        $cta = trim((string) ($props['cta_text'] ?? ($props['cta_label'] ?? '')));
        if ($cta === '' && self::flag($props, 'show_register_btn', false)) {
            $cta = 'ثبت‌نام';
        }
        if ($cta !== '') {
            $ctaIcon = trim((string) ($props['cta_icon'] ?? ''));
            $ctaGlow = self::flag($props, 'cta_glow_enabled', false) || trim((string) ($props['cta_glow_color'] ?? '')) !== '';
            $h .= '<a class="sn-btn sn-btn--primary' . ($ctaGlow ? ' sn-btn--glow' : '') . '" href="'
                . self::attr(self::url((string) ($props['cta_url'] ?? ($props['ctaUrl'] ?? '#')))) . '"'
                . self::inspectorField('cta_text')
                . self::inspector('cta', 'cta_style', 'sticky') . '>'
                . ($ctaIcon !== '' ? self::icon($ctaIcon, 'sn-icon') : '')
                . self::text($cta) . '</a>';
        }

        $showBurger = (string) ($props['burger_breakpoint'] ?? 'tablet') !== 'never';
        if ($showBurger) {
            $h .= '<button class="sn-burger" type="button" aria-label="باز کردن منو"'
                . ' aria-expanded="false" aria-controls="' . self::attr(self::$drawerId) . '" data-sn-drawer-open'
                . self::inspector('burger', 'burger_color', 'burger_breakpoint') . '>'
                . self::icon('menu', 'sn-icon') . '</button>';
        }

        return $h . '</div>';
    }

    private static function drawer(array $props): string
    {
        if ((string) ($props['burger_breakpoint'] ?? 'tablet') === 'never') {
            return '';
        }
        $links = self::links($props);
        $side = strtolower(trim((string) ($props['drawer_side'] ?? 'start')));
        if (! in_array($side, ['start', 'end', 'left', 'right'], true)) {
            $side = 'start';
        }

        $h  = '<aside class="sn-drawer sn-drawer--' . self::attr($side) . '" id="' . self::attr(self::$drawerId) . '" aria-hidden="true" aria-label="منوی موبایل">';
        $h .= '<button class="sn-drawer__backdrop" type="button" aria-label="بستن منو" data-sn-drawer-close'
            . self::inspectorField('drawer_style')
            . self::inspector('mobile', 'burger_color', 'burger_breakpoint') . '></button>';
        $h .= '<div class="sn-drawer__panel" role="dialog" aria-modal="true"'
            . self::inspectorField('drawer_style')
            . self::inspector('mobile', 'burger_color', 'burger_breakpoint') . '>';
        $h .= '<div class="sn-drawer__header">';
        if (self::flag($props, 'drawer_show_logo', true)) {
            $name = (string) ($props['logo_text'] ?? ($props['brand_name'] ?? 'صنوبر نت'));
            $drawerTagline = trim((string) ($props['drawer_tagline'] ?? ($props['logo_tagline'] ?? 'مدیریت یکپارچه کسب‌وکار')));
            $drawerLogo = self::mediaSrc($props['mobile_logo'] ?? ($props['logo_mobile_image'] ?? ($props['logo_image'] ?? ($props['logo_url_image'] ?? ''))));
            $h .= '<a class="sn-brand" href="' . self::attr(self::url((string) ($props['logo_url'] ?? '/'))) . '">';
            if ($drawerLogo !== '') {
                $h .= '<span class="sn-brand__mark sn-brand__mark--img"><img src="' . self::attr($drawerLogo) . '" alt="' . self::attr($name) . '" loading="lazy" decoding="async"></span>';
            } else {
                $h .= '<span class="sn-brand__mark" aria-hidden="true">' . self::brandMark() . '</span>';
            }
            $h .= '<span class="sn-brand__name"><strong>' . self::text($name) . '</strong>'
                . ($drawerTagline !== '' ? '<small>' . self::text($drawerTagline) . '</small>' : '')
                . '</span></a>';
        }
        $h .= '<button class="sn-drawer__close" type="button" aria-label="بستن منو" data-sn-drawer-close'
            . self::inspectorField('drawer_style')
            . self::inspector('mobile', 'burger_color', 'burger_breakpoint') . '>'
            . self::icon('close', 'sn-icon') . '</button>';
        $h .= '</div>';

        $h .= '<div class="sn-drawer__body">';

        if (! empty($props['show_search']) && self::flag($props, 'drawer_show_search', true)) {
            $h .= self::searchFormHtml($props, 'drawer');
        }

        $h .= '<nav class="sn-mobile" aria-label="ناوبری موبایل">';

        foreach ($links as $link) {
            $label   = (string) ($link['label'] ?? '');
            $columns = self::columns($link);

            if ($columns === []) {
                $icon = trim((string) ($link['icon'] ?? ''));
                $h .= '<a class="sn-mobile__link" href="'
                    . self::attr(self::url((string) ($link['url'] ?? '#'))) . '"'
                    . self::inspectorField('nav_links')
                    . self::inspector('mobile', 'burger_color', 'burger_breakpoint') . '>'
                    . ($icon !== '' ? self::icon($icon, 'sn-icon') : '')
                    . self::text($label) . '</a>';
                continue;
            }

            $h .= '<div class="sn-acc" data-sn-acc>';
            $h .= '<button class="sn-acc__trigger" type="button" aria-expanded="false" data-sn-acc-trigger'
                . self::inspectorField('nav_links')
                . self::inspector('mobile', 'burger_color', 'burger_breakpoint') . '>'
                . self::text($label) . self::icon('chevron', 'sn-icon sn-chevron') . '</button>';
            $h .= '<div class="sn-acc__panel"><div class="sn-acc__inner">';

            $megaTitle = trim((string) ($link['mega_title'] ?? ''));
            $megaSub   = trim((string) ($link['mega_subtitle'] ?? ''));
            if ($megaTitle !== '' || $megaSub !== '') {
                $h .= '<div class="sn-acc__heading"><div class="sn-acc__heading-copy">';
                if ($megaTitle !== '') {
                    $h .= '<strong>' . self::text($megaTitle) . '</strong>';
                }
                if ($megaSub !== '') {
                    $h .= '<small>' . self::text($megaSub) . '</small>';
                }
                $h .= '</div></div>';
            }

            foreach ($columns as $col) {
                $colTitle = (string) ($col['title'] ?? '');
                $colSub   = trim((string) ($col['subtitle'] ?? ($col['description'] ?? '')));
                $h .= '<section class="sn-acc__group"><h3>'
                    . self::text($colTitle) . '</h3>'
                    . ($colSub !== '' ? '<p class="sn-acc__col-sub">' . self::text($colSub) . '</p>' : '');

                $rawItems = is_array($col['items'] ?? ($col['links'] ?? null)) ? ($col['items'] ?? $col['links']) : [];
                $cards = is_array($col['cards'] ?? ($col['plans'] ?? null)) ? ($col['cards'] ?? $col['plans']) : [];
                $plainItems = [];
                foreach ($rawItems as $rawItem) {
                    if (! is_array($rawItem)) {
                        continue;
                    }
                    $isPlan = (($rawItem['item_type'] ?? '') === 'plan') || trim((string) ($rawItem['plan_price'] ?? '')) !== '';
                    if ($isPlan) {
                        if (($col['cards'] ?? ($col['plans'] ?? null)) === null) {
                            $cards[] = [
                                'title' => $rawItem['label'] ?? ($rawItem['title'] ?? ''),
                                'price' => $rawItem['plan_price'] ?? ($rawItem['badge'] ?? ''),
                                'description' => $rawItem['description'] ?? ($rawItem['plan_meta'] ?? ''),
                                'url' => $rawItem['url'] ?? '#',
                                'featured' => ! empty($rawItem['plan_hot']) || ! empty($rawItem['featured']),
                            ];
                        }
                        continue;
                    }
                    $plainItems[] = $rawItem;
                }

                if ($cards !== []) {
                    $h .= '<div class="sn-acc__prices">';
                    foreach ($cards as $card) {
                        $featured = empty($card['featured']) ? '' : ' sn-price--featured';
                        $h .= '<a class="sn-price' . $featured . '" href="'
                            . self::attr(self::url((string) ($card['url'] ?? '#'))) . '">'
                            . '<span class="sn-price__top"><strong>'
                            . self::text((string) ($card['title'] ?? '')) . '</strong>'
                            . '<em>' . self::text((string) ($card['price'] ?? ($card['badge'] ?? ''))) . '</em>'
                            . '</span><small>' . self::text((string) ($card['description'] ?? ($card['desc'] ?? ''))) . '</small></a>';
                    }
                    $h .= '</div>';
                }

                if ($plainItems !== []) {
                    foreach ($plainItems as $item) {
                        $badge = trim((string) ($item['badge'] ?? ''));
                        $desc2 = trim((string) ($item['description'] ?? ($item['desc'] ?? '')));
                        $h .= '<a class="sn-acc__link" href="'
                            . self::attr(self::url((string) ($item['url'] ?? '#'))) . '"'
                            . self::inspectorField('nav_links')
                            . self::inspector('mobile', 'burger_color', 'burger_breakpoint') . '>'
                            . self::icon((string) ($item['icon'] ?? 'box'), 'sn-icon')
                            . '<span class="sn-acc__copy"><strong>'
                            . self::text((string) ($item['label'] ?? ($item['title'] ?? '')))
                            . ($badge !== '' ? ' <em class="sn-pill">' . self::text($badge) . '</em>' : '')
                            . '</strong>'
                            . ($desc2 !== '' ? '<small>' . self::text($desc2) . '</small>' : '')
                            . '</span></a>';
                    }
                }

                $more = trim((string) ($col['footer_text'] ?? ($col['show_all_label'] ?? '')));
                $moreUrl = (string) ($col['footer_url'] ?? ($col['show_all_url'] ?? '#'));
                if ($more !== '') {
                    $h .= '<a class="sn-col__more" href="' . self::attr(self::url($moreUrl)) . '">'
                        . self::icon('arrow', 'sn-icon') . self::text($more) . '</a>';
                }

                $h .= '</section>';
            }

            $promos = is_array($link['mega_promo_cards'] ?? null) ? $link['mega_promo_cards'] : [];
            if ($promos !== []) {
                $h .= '<div class="sn-acc__promos">';
                foreach ($promos as $promo) {
                    if (! is_array($promo)) {
                        continue;
                    }
                    $h .= '<a class="sn-acc__promo" href="' . self::attr(self::url((string) ($promo['url'] ?? '#'))) . '">'
                        . '<span>';
                    if (trim((string) ($promo['eyebrow'] ?? '')) !== '') {
                        $h .= '<small>' . self::text((string) $promo['eyebrow']) . '</small>';
                    }
                    $h .= '<strong>' . self::text((string) ($promo['title'] ?? '')) . '</strong></span>'
                        . self::icon((string) ($promo['icon'] ?? 'arrow-left'), 'sn-icon') . '</a>';
                }
                $h .= '</div>';
            }

            $resolvedMegaFooter = self::resolveMegaFooter($link);
            $trust = $resolvedMegaFooter['trust'];
            $fCtaLabel = $resolvedMegaFooter['cta'];
            $fCtaUrl = $resolvedMegaFooter['cta_url'];
            if ($trust !== [] || $fCtaLabel !== '') {
                $h .= '<div class="sn-acc__footer">';
                if ($trust !== []) {
                    $h .= '<div class="sn-acc__trust">';
                    foreach ($trust as $item) {
                        $tLabel = is_array($item) ? (string) ($item['label'] ?? ($item['text'] ?? '')) : (string) $item;
                        $tUrl   = is_array($item) ? trim((string) ($item['url'] ?? '')) : '';
                        $tIcon  = is_array($item) ? trim((string) ($item['icon'] ?? 'check')) : 'check';
                        $inner  = self::icon($tIcon, 'sn-icon') . '<span>' . self::text($tLabel) . '</span>';
                        $h .= $tUrl !== ''
                            ? '<a class="sn-acc__trust-item" href="' . self::attr(self::url($tUrl)) . '">' . $inner . '</a>'
                            : '<span class="sn-acc__trust-item">' . $inner . '</span>';
                    }
                    $h .= '</div>';
                }
                if ($fCtaLabel !== '') {
                    $h .= '<a class="sn-btn sn-btn--primary" style="width:100%;justify-content:center;margin:0" href="' . self::attr(self::url($fCtaUrl)) . '">'
                        . self::text($fCtaLabel) . '</a>';
                }
                $h .= '</div>';
            }

            $h .= '</div></div></div>';
        }

        $h .= '</nav>';

        $drawerSocial = self::socialHtml($props, 'drawer');
        if ($drawerSocial !== '') {
            $h .= '<div class="sn-drawer__social">' . $drawerSocial . '</div>';
        }

        $h .= '</div>';

        if (self::flag($props, 'drawer_show_ctas', true)) {
            $cta = trim((string) ($props['cta_text'] ?? ($props['cta_label'] ?? '')));
            if ($cta === '' && self::flag($props, 'show_register_btn', false)) {
                $cta = 'ثبت‌نام';
            }
            $cta2 = trim((string) ($props['cta2_text'] ?? ''));
            if ($cta2 === '' && self::flag($props, 'show_login_btn', false)) {
                $cta2 = 'ورود';
            }
            $actionText = trim((string) ($props['drawer_action_text'] ?? ''));
            $btnCount = ($cta !== '' ? 1 : 0) + ($cta2 !== '' ? 1 : 0) + ($actionText !== '' ? 1 : 0);
            $h .= '<div class="sn-drawer__actions' . ($btnCount <= 1 ? ' sn-drawer__actions--single' : '') . '">';
            if ($cta !== '') {
                $ctaIcon = trim((string) ($props['cta_icon'] ?? ''));
                $ctaGlow = self::flag($props, 'cta_glow_enabled', false) || trim((string) ($props['cta_glow_color'] ?? '')) !== '';
                $h .= '<a class="sn-btn sn-btn--primary' . ($ctaGlow ? ' sn-btn--glow' : '') . '" href="'
                    . self::attr(self::url((string) ($props['cta_url'] ?? ($props['ctaUrl'] ?? '#')))) . '"'
                    . self::inspectorField('cta_text')
                    . self::inspector('cta', 'cta_style', 'sticky') . '>'
                    . ($ctaIcon !== '' ? self::icon($ctaIcon, 'sn-icon') : '')
                    . self::text($cta) . '</a>';
            }
            if ($cta2 !== '') {
                $cta2Icon = trim((string) ($props['cta2_icon'] ?? ''));
                $h .= '<a class="sn-btn sn-btn--outline" href="'
                    . self::attr(self::url((string) ($props['cta2_url'] ?? '#'))) . '"'
                    . self::inspectorField('cta2_text')
                    . self::inspector('login', 'cta2_style', 'sticky') . '>'
                    . ($cta2Icon !== '' ? self::icon($cta2Icon, 'sn-icon') : '')
                    . self::text($cta2) . '</a>';
            }
            if ($actionText !== '') {
                $actionClass = (($props['drawer_action_style'] ?? 'primary') === 'outline')
                    ? 'sn-btn sn-btn--outline' : 'sn-btn sn-btn--primary';
                $actionIcon = trim((string) ($props['drawer_action_icon'] ?? ''));
                $h .= '<a class="' . $actionClass . '" href="'
                    . self::attr(self::url((string) ($props['drawer_action_url'] ?? '#'))) . '"'
                    . self::inspectorField('drawer_action_text')
                    . self::inspector('cta', 'cta_style', 'sticky') . '>'
                    . ($actionIcon !== '' ? self::icon($actionIcon, 'sn-icon') : '')
                    . self::text($actionText) . '</a>';
            }
            $h .= '</div>';
        }

        return $h . '</div></aside>';
    }

    private static function links(array $props): array
    {
        $links = $props['nav_links'] ?? $props['menu_items'] ?? [];

        return is_array($links) ? array_values(array_filter($links, 'is_array')) : [];
    }

    private static function columns(array $link): array
    {
        $cols = $link['mega_columns'] ?? $link['columns'] ?? [];

        return is_array($cols) ? array_values(array_filter($cols, 'is_array')) : [];
    }

    private static function url(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '#';
        }
        if (preg_match('/^\s*(javascript|data|vbscript):/i', $url)) {
            return '#';
        }

        return $url;
    }

    private static function text(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function attr(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private const ICON_ALIASES = [
        'cog' => 'bolt', 'cog-6-tooth' => 'bolt', 'adjustments-horizontal' => 'bolt',
        'banknotes' => 'invoice', 'currency-dollar' => 'invoice', 'receipt' => 'invoice',
        'receipt-percent' => 'invoice', 'document-text' => 'article',
        'clipboard-check' => 'check', 'clipboard-document-check' => 'check',
        'clipboard-document-list' => 'article', 'check-circle' => 'check',
        'chart-bar' => 'chart', 'chart-bar-square' => 'chart', 'chart-pie' => 'chart',
        'presentation-chart-line' => 'chart', 'arrow-trending-up' => 'chart',
        'play-circle' => 'play', 'video-camera' => 'video',
        'newspaper' => 'article', 'book-open' => 'book', 'academic-cap' => 'book',
        'chat-bubble-left-right' => 'headset', 'chat-bubble-oval-left' => 'headset',
        'lifebuoy' => 'headset', 'phone' => 'headset',
        'archive-box' => 'box', 'archive-box-arrow-down' => 'box', 'cube' => 'box',
        'shopping-bag' => 'shop', 'building-storefront' => 'shop', 'shopping-cart' => 'cart',
        'building-office' => 'factory', 'building-office-2' => 'factory', 'truck' => 'factory',
        'wrench-screwdriver' => 'service', 'briefcase' => 'service',
        'user-group' => 'users', 'identification' => 'users', 'user' => 'users',
        'calendar-days' => 'calendar', 'clock' => 'calendar',
        'server-stack' => 'server', 'circle-stack' => 'server', 'cloud' => 'server',
        'shield-check' => 'shield', 'lock-closed' => 'shield',
        'sparkles' => 'star', 'star' => 'star', 'heart' => 'star',
        'code-bracket' => 'code', 'command-line' => 'code',
        'arrow-left-on-rectangle' => 'login', 'arrow-right-on-rectangle' => 'login',
        'arrow-long-left' => 'arrow', 'arrow-left' => 'arrow', 'arrow-small-left' => 'arrow',
        'magnifying-glass' => 'search', 'bars-3' => 'menu', 'x-mark' => 'close',
        'heart-pulse' => 'clinic', 'plus-circle' => 'clinic',
    ];

    private const SPRITE_SYMBOLS = [
        'chevron'  => '<path d="m6 9 6 6 6-6"/>',
        'login'    => '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/><path d="m9 16 4-4-4-4M13 12H3"/>',
        'menu'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close'    => '<path d="m6 6 12 12M18 6 6 18"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'cart'     => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 12h11L21 7H6"/>',
        'users'    => '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0M16 5.5a3 3 0 0 1 0 5.8M21 20a5.5 5.5 0 0 0-5-5.4"/>',
        'invoice'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'box'      => '<path d="m3 8 9-5 9 5-9 5-9-5Z"/><path d="M3 8v8l9 5 9-5V8M12 13v8"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M8 14h2M14 14h2M8 17h2"/>',
        'bolt'     => '<path d="m13 2-9 12h7l-1 8 10-13h-7V2Z"/>',
        'shop'     => '<path d="m4 4-2 6h20l-2-6H4Z"/><path d="M3 10v2a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0v-2M5 15v6h14v-6"/>',
        'service'  => '<path d="M14.5 6.5a4 4 0 0 0-5 5L3 18l3 3 6.5-6.5a4 4 0 0 0 5-5l-2.3 2.3-3-3 2.3-2.3Z"/>',
        'factory'  => '<path d="M3 21V9l6 4V9l6 4V5l6 3v13H3Z"/><path d="M7 17h2M12 17h2M17 17h1"/>',
        'clinic'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M7 12h10"/>',
        'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/><path d="m4 8 5-4 6 6 6-5"/>',
        'book'     => '<path d="M4 4h6a4 4 0 0 1 4 4v12a3 3 0 0 0-3-3H4V4Z"/><path d="M20 4h-6a4 4 0 0 0-4 4v12a3 3 0 0 1 3-3h7V4Z"/>',
        'article'  => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/>',
        'video'    => '<rect x="3" y="4" width="18" height="14" rx="2"/><path d="m10 8 5 3-5 3V8ZM8 22h8M12 18v4"/>',
        'code'     => '<path d="m8 7-5 5 5 5M16 7l5 5-5 5M14 4l-4 16"/>',
        'star'     => '<path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z"/>',
        'shield'   => '<path d="M12 3 4 6v6c0 5 3.4 8 8 9 4.6-1 8-4 8-9V6l-8-3Z"/><path d="m8.5 12 2.2 2.2 4.8-5"/>',
        'headset'  => '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><path d="M4 13h3v6H5a1 1 0 0 1-1-1v-5ZM20 13h-3v6h2a1 1 0 0 0 1-1v-5ZM17 19c0 2-2 2-5 2"/>',
        'server'   => '<rect x="3" y="4" width="18" height="6" rx="2"/><rect x="3" y="14" width="18" height="6" rx="2"/><path d="M7 7h.01M7 17h.01M11 7h6M11 17h6"/>',
        'arrow'    => '<path d="M19 12H5M10 7l-5 5 5 5"/>',
        'check'    => '<path d="m5 12 4 4L19 6"/>',
        'play'     => '<circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4V8Z"/>',
    ];

    private static function icon(string $name, string $class = 'sn-icon'): string
    {
        $key = strtolower(trim($name));
        $key = preg_replace('/^(fas|far|fab|fa|heroicon(-[a-z]+)?)\s+fa-|^fa-|^i-/', '', $key) ?? $key;
        $key = self::ICON_ALIASES[$key] ?? $key;

        // Prefer Sanobar's exact reference sprite icons first so every built-in
        // mega-menu, action and mobile-drawer icon matches the reference HTML
        // verbatim; fall back to IconLibrary for any custom icon chosen in
        // the base header inspector.
        if (isset(self::SPRITE_SYMBOLS[$key])) {
            return '<svg class="' . self::attr($class) . '" aria-hidden="true" focusable="false">'
                 . '<use href="#sn-i-' . self::attr($key) . '"></use></svg>';
        }

        $catalog = IconLibrary::svg($name, null, $class);
        if ($catalog !== '') {
            return $catalog;
        }

        return '<svg class="' . self::attr($class) . '" aria-hidden="true" focusable="false">'
             . '<use href="#sn-i-check"></use></svg>';
    }

    private static function stylesheet(): string
    {
        if (self::$styleEmitted && ! self::$editor) {
            return '';
        }
        $path = ThemeRuntimeServiceProvider::cssSanobarHeaderPath();
        $css = is_file($path) ? (string) @file_get_contents($path) : '';
        if ($css === '') {
            return '';
        }
        $fontCss = '';
        foreach ([ThemeRuntimeServiceProvider::lalezarFontFacesPath(), ThemeRuntimeServiceProvider::fontFacesPath()] as $fontPath) {
            if (is_file($fontPath)) {
                $content = (string) @file_get_contents($fontPath);
                if ($content !== '') {
                    $fontCss .= $content . "\n";
                }
            }
        }
        self::$styleEmitted = true;

        return '<style data-sn-header-css="1">' . $fontCss . $css . '</style>';
    }

    private static function sprite(): string
    {
        if (self::$spriteEmitted) {
            return '';
        }
        self::$spriteEmitted = true;

        $h = '<svg width="0" height="0" aria-hidden="true" focusable="false"'
           . ' style="position:absolute;width:0;height:0;overflow:hidden"><defs>';
        foreach (self::SPRITE_SYMBOLS as $id => $body) {
            $h .= '<symbol id="sn-i-' . $id . '" viewBox="0 0 24 24">' . $body . '</symbol>';
        }

        return $h . '</defs></svg>';
    }

    private static function brandMark(): string
    {
        return '<svg viewBox="0 0 64 64" fill="none" aria-hidden="true">'
            . '<defs>'
            . '<linearGradient id="snBrandTurquoise" x1="9" y1="8" x2="53" y2="56" gradientUnits="userSpaceOnUse">'
            . '<stop stop-color="#65B3B2"/><stop offset="1" stop-color="#166A74"/>'
            . '</linearGradient>'
            . '<linearGradient id="snBrandOrange" x1="16" y1="16" x2="50" y2="51" gradientUnits="userSpaceOnUse">'
            . '<stop stop-color="#F79B43"/><stop offset="1" stop-color="#E55F12"/>'
            . '</linearGradient>'
            . '</defs>'
            . '<path d="M49 12C37 9 23 13 16 24c-8 12-3 27 9 33-5-6-6-14-2-21 5-10 16-14 26-10-4-6-4-10 0-14Z" fill="#10213F"/>'
            . '<path d="M47 18c-10-1-20 3-25 12-5 9-2 19 5 24-3-6-2-13 2-18 5-7 13-9 20-6-2-4-3-8-2-12Z" fill="url(#snBrandTurquoise)"/>'
            . '<path d="M36 18c8 3 13 10 13 18 0 10-8 18-18 18-9 0-16-6-18-14" stroke="#10213F" stroke-width="4" stroke-linecap="round"/>'
            . '<path d="M21 27c-5 2-9 7-9 13 0 8 7 15 15 15" stroke="#3F9AA2" stroke-width="3" stroke-linecap="round"/>'
            . '<circle cx="36" cy="36" r="8" fill="#FFFDF8" stroke="#10213F" stroke-width="3"/>'
            . '<circle cx="36" cy="36" r="4" fill="url(#snBrandOrange)"/>'
            . '<path d="m42 31 9-7-4 11 8 4-12 1-3-9 2 0Z" fill="url(#snBrandOrange)" stroke="#10213F" stroke-width="2" stroke-linejoin="round"/>'
            . '<path d="M13 19c4-6 9-8 14-8-1 4-3 7-7 9" stroke="#F2761A" stroke-width="3" stroke-linecap="round"/>'
            . '</svg>';
    }

    private static function motif(): string
    {
        return '<svg class="sn-mega__motif" viewBox="0 0 40 40" fill="none" aria-hidden="true">'
            . '<path d="M20 2c4 8 10 10 18 18-8 8-14 10-18 18C16 30 10 28 2 20 10 12 16 10 20 2Z" fill="var(--turquoise-100,#E8F5F2)" stroke="var(--navy-900,#10213F)" stroke-width="2"/>'
            . '<path d="M20 9c2 5 6 7 11 11-5 4-9 6-11 11-2-5-6-7-11-11 5-4 9-6 11-11Z" fill="var(--turquoise-500,#3F9AA2)"/>'
            . '<circle cx="20" cy="20" r="4" fill="var(--orange-500,#F2761A)"/></svg>';
    }

    private static function ornament(): string
    {
        return '<svg viewBox="0 0 150 100" fill="none" aria-hidden="true">'
            . '<path d="M4 6c23 0 23 18 45 18 20 0 21-17 39-17 15 0 25 10 25 23 0 14-11 22-23 19-10-3-11-14-4-20 6-5 15-2 15 5" stroke="currentColor" stroke-width="7" stroke-linecap="round"/>'
            . '<path d="M45 24c-16 7-24 20-19 34 5 14 20 19 32 13 11-5 13-17 7-25-6-7-18-5-20 3" stroke="currentColor" stroke-width="5" stroke-linecap="round"/>'
            . '<path d="M113 30c17 3 28 14 32 31M25 59C13 66 8 77 10 91" stroke="var(--orange-500,#F2761A)" stroke-width="5" stroke-linecap="round"/></svg>';
    }

    private static function behaviourScript(): string
    {
        // Delegated (one document-level binding) on purpose: the canvas
        // live update replaces this header's DOM node, and per-element
        // bindings died with the old node — the mobile menu, mega menu and
        // search popover all went dead after the first prop edit. Every
        // handler below resolves its elements from the event target, so
        // freshly replaced markup works without any re-bind step.
        //
        // The script tracks initialized roots via WeakMap so live updates
        // (ThemeCanvasRuntime.replaceNode) re-initialize only the new header
        // instance without adding duplicate document listeners.
        return <<<'HTML'
<script>(function(){"use strict";
if(window.__snHeaderDelegatedBound)return;
window.__snHeaderDelegatedBound=true;
function all(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s));}
function closest(el,s){return el&&el.closest?el.closest(s):null;}
function rootOf(el){return closest(el,".sn-root")||document;}
function setMega(item,open){if(!item)return;item.classList.toggle("is-open",open);
var t=item.querySelector("[data-sn-mega-trigger]");if(t)t.setAttribute("aria-expanded",String(open));}
function closeMegas(scope){all("[data-sn-mega-item].is-open",scope).forEach(function(i){setMega(i,false);});}
function drawerOf(el){var r=rootOf(el),id=null,b=closest(el,"[data-sn-drawer-open]");
if(b)id=b.getAttribute("aria-controls");
return (id&&document.getElementById(id))||r.querySelector(".sn-drawer");}
function setDrawer(el,open){var dr=drawerOf(el);if(!dr)return;
dr.classList.toggle("is-open",open);dr.setAttribute("aria-hidden",String(!open));
document.body.classList.toggle("sn-locked",open);
all("[data-sn-drawer-open]",rootOf(dr)).forEach(function(b){b.setAttribute("aria-expanded",String(open));});}
function closeSearches(scope){all("[data-sn-search-open][aria-expanded='true']",scope).forEach(function(b){
b.setAttribute("aria-expanded","false");var f=document.getElementById(b.getAttribute("aria-controls")||"");if(f)f.hidden=true;});}
var megaTimer=null;
document.addEventListener("click",function(e){
var t;
if((t=closest(e.target,"[data-sn-mega-trigger]"))){e.preventDefault();var item=t.closest("[data-sn-mega-item]");
if(item){var was=item.classList.contains("is-open");closeMegas(rootOf(item));setMega(item,!was);}return;}
if((t=closest(e.target,"[data-sn-drawer-open]"))){e.preventDefault();setDrawer(t,true);return;}
if((t=closest(e.target,"[data-sn-drawer-close]"))){e.preventDefault();setDrawer(t,false);return;}
if((t=closest(e.target,"[data-sn-acc-trigger]"))){e.preventDefault();var acc=t.closest("[data-sn-acc]");if(!acc)return;
var openIt=!acc.classList.contains("is-open");
all("[data-sn-acc].is-open",rootOf(acc)).forEach(function(i){i.classList.remove("is-open");
var it=i.querySelector("[data-sn-acc-trigger]");if(it)it.setAttribute("aria-expanded","false");});
acc.classList.toggle("is-open",openIt);t.setAttribute("aria-expanded",String(openIt));return;}
if((t=closest(e.target,"[data-sn-search-open]"))){e.preventDefault();
var form=document.getElementById(t.getAttribute("aria-controls")||"");if(!form)return;
var willOpen=form.hidden;closeSearches(rootOf(t));form.hidden=!willOpen;
t.setAttribute("aria-expanded",String(willOpen));
if(willOpen){var inp=form.querySelector("input[type='search']");if(inp)inp.focus();}return;}
if(closest(e.target,".sn-mobile__link")||closest(e.target,".sn-acc__link")){
all(".sn-drawer.is-open").forEach(function(dr){setDrawer(dr,false);});
}
if(!closest(e.target,".sn-drawer")&&!closest(e.target,"[data-sn-drawer-open]")){all(".sn-drawer.is-open").forEach(function(dr){dr.classList.remove("is-open");dr.setAttribute("aria-hidden","true");});document.body.classList.remove("sn-locked");}
if(!closest(e.target,".sn-search__wrap"))closeSearches(document);
var mi=closest(e.target,"[data-sn-mega-item]");if(mi&&!closest(e.target,"[data-sn-mega-trigger]")){/* links inside an open mega keep working on the public site */}else if(!mi){closeMegas(document);}
});
document.addEventListener("mouseover",function(e){var item=closest(e.target,"[data-sn-mega-item]");if(!item)return;
clearTimeout(megaTimer);var r=rootOf(item);
all("[data-sn-mega-item].is-open",r).forEach(function(i){if(i!==item)setMega(i,false);});setMega(item,true);});
document.addEventListener("mouseout",function(e){var item=closest(e.target,"[data-sn-mega-item]");if(!item)return;
if(e.relatedTarget&&item.contains(e.relatedTarget))return;
clearTimeout(megaTimer);megaTimer=setTimeout(function(){setMega(item,false);},140);});
document.addEventListener("focusin",function(e){var item=closest(e.target,"[data-sn-mega-item]");if(item)setMega(item,true);});
document.addEventListener("focusout",function(e){var item=closest(e.target,"[data-sn-mega-item]");
if(item&&!(e.relatedTarget&&item.contains(e.relatedTarget)))setMega(item,false);});
document.addEventListener("keydown",function(e){if(e.key!=="Escape")return;
closeMegas(document);closeSearches(document);
all(".sn-drawer.is-open").forEach(function(dr){setDrawer(dr,false);});});
window.addEventListener("scroll",function(){all("[data-sn-header]").forEach(function(h){h.classList.toggle("is-scrolled",window.scrollY>8);});},{passive:true});
window.addEventListener("resize",function(){if(window.innerWidth>1160){all(".sn-drawer.is-open").forEach(function(dr){setDrawer(dr,false);});}});
})();</script>
HTML;
    }
}