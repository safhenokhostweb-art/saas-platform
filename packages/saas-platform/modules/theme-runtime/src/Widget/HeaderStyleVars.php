<?php

namespace SaaSPlatform\ThemeRuntime\Widget;

use InvalidArgumentException;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;
use SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer;

/**
 * ADR-082 step 2 — the nav_header's CSS custom properties.
 *
 * resources/css/theme-runtime-header.css reads every design value of the
 * header from a --tb-hdr-<name> property whose fallback is the value below.
 * A header with its own values gets one scoped rule on its root,
 * `#tb-<id>{--tb-hdr-<name>:<value>;…}`, built here. Only known names are
 * emitted, every value is checked against the grammar of its kind, and a
 * value equal to the default is dropped, so a default header emits
 * nothing. HeaderStyleVarsTest keeps DEFAULTS equal to the stylesheet's
 * fallbacks.
 *
 * Kinds: length (a number with an allowlisted unit), color (the renderer's
 * colour grammar, incl. var(--tb-*) swatches), shadow (a structured
 * InspectorFieldRegistry shadow), weight (100–900), time (s / ms), number
 * (a unitless line height, 0–5) and font (a theme font token).
 * Suffix -m = phones (< 768px). A null default marks a gated value: its
 * rule has no fallback and applies only through data-tb-hdr-set (step 3).
 */
final class HeaderStyleVars
{
    /** name => [kind, default (the stylesheet fallback)] */
    public const VARS = [
        'gap' => ['length', 'clamp(.65rem,2vw,1.5rem)'],
        'max-w' => ['length', '80rem'],
        'min-h' => ['length', '4.25rem'],
        'radius' => ['length', null],
        'pad-block' => ['length', '.5rem'],
        'pad-inline' => ['length', '1rem'],
        'logo-gap' => ['length', '.55rem'],
        'logo-weight' => ['weight', '800'],
        'logo-max-w' => ['length', 'min(14rem,35vw)'],
        'menu-gap' => ['length', 'clamp(.75rem,1.7vw,1.5rem)'],
        'actions-gap' => ['length', '.55rem'],
        'search-gap' => ['length', '.35rem'],
        'popover-offset' => ['length', '.55rem'],
        'popover-w' => ['length', 'min(22rem,calc(100vw - 2rem))'],
        'popover-pad' => ['length', '.65rem'],
        'popover-bg' => ['color', 'var(--tb-surface,#fff)'],
        'popover-text' => ['color', 'var(--tb-text,#172033)'],
        'popover-border' => ['color', 'var(--tb-border,#d1d5db)'],
        'popover-radius' => ['length', '.5rem'],
        'popover-shadow' => ['shadow', '0 12px 32px rgb(15 23 42 / 18%)'],
        'search-w' => ['length', 'min(12rem,32vw)'],
        'search-h' => ['length', '2.5rem'],
        'search-pad-block' => ['length', '.5rem'],
        'search-pad-inline' => ['length', '.75rem'],
        'search-border' => ['color', 'var(--tb-border,#d1d5db)'],
        'search-radius' => ['length', '.35rem'],
        'search-bg' => ['color', 'var(--tb-surface,#fff)'],
        'icon-size' => ['length', '2.5rem'],
        'icon-pad' => ['length', '.45rem'],
        'icon-radius' => ['length', '.375rem'],
        'icon-bg' => ['color', 'transparent'],
        // Wishlist/account/cart state overrides fall back to the action-icon
        // tokens so a header that sets none matches the shared action styling.
        'wishlist-bg' => ['color', 'var(--tb-hdr-icon-bg, #f7f9fb)'],
        'wishlist-color' => ['color', 'var(--tb-hdr-icon-color, #273d59)'],
        'account-in-bg' => ['color', 'var(--tb-hdr-icon-bg, #f7f9fb)'],
        'account-in-color' => ['color', 'var(--tb-hdr-icon-color, #273d59)'],
        'account-out-bg' => ['color', 'var(--tb-hdr-icon-bg, #f7f9fb)'],
        'account-out-color' => ['color', 'var(--tb-hdr-icon-color, #273d59)'],
        'cart-active-bg' => ['color', '#fff'],
        'cart-active-border' => ['color', 'var(--tb-primary, #0867db)'],
        'cart-active-color' => ['color', 'inherit'],
        'icon-bg-hover' => ['color', 'color-mix(in srgb,currentColor 9%,transparent)'],
        'phone-h' => ['length', '2.5rem'],
        'topbar-pad-start' => ['length', '0px'],
        'topbar-pad-end' => ['length', '0px'],
        'topbar-gap' => ['length', '16px'],
        'topbar-msgs-x' => ['length', '0px'],
        'topbar-social-x' => ['length', '0px'],
        'phone-pad-inline' => ['length', '.35rem'],
        'phone-weight' => ['weight', '700'],
        'social-icon-h' => ['length', '1.2rem'],
        'social-chip-bg' => ['color', 'var(--tb-surface,#fff)'],
        'social-chip-border' => ['color', 'var(--tb-border,#d1d5db)'],
        'cta-h' => ['length', '2.5rem'],
        'cta-pad-block' => ['length', '.55rem'],
        'cta-pad-inline' => ['length', '1rem'],
        'cta-radius' => ['length', '.375rem'],
        // ADR-091: the CTA button's own visual surface. Every one of these is
        // gated (null default), so a header that sets none renders exactly as
        // before, and a converted header's authored CSS keeps the last word
        // until the owner actually changes the control.
        'cta-bg-start' => ['color', null],
        'cta-bg-end' => ['color', null],
        'cta-color-hover' => ['color', null],
        'cta-border-w' => ['length', null],
        'cta-border-c' => ['color', null],
        'cta-mt' => ['length', null],
        'cta-mb' => ['length', null],
        'cta-ms' => ['length', null],
        'cta-me' => ['length', null],
        'glow-duration' => ['time', '2.2s'],
        'logo-anim-dur' => ['time', '5s'],
        'drawer-dur' => ['time', '.38s'],
        'drawer-ease' => ['string', 'cubic-bezier(.16,1,.3,1)'],
        'min-h-m' => ['length', '3.75rem'],
        'gap-m' => ['length', '.5rem'],
        'pad-inline-m' => ['length', '.75rem'],
        'drawer-w' => ['length', 'min(22rem,88vw)'],
        'drawer-pad' => ['length', '1rem'],
        'drawer-bg' => ['color', 'var(--tb-surface,#fff)'],
        'drawer-text' => ['color', 'var(--tb-text,#172033)'],
        'drawer-shadow' => ['shadow', '-12px 0 32px rgb(15 23 42 / 18%)'],
        'drawer-gap' => ['length', '.5rem'],
        'drawer-item-h' => ['length', '2.75rem'],
        'drawer-item-pad-block' => ['length', '.6rem'],
        'drawer-item-pad-inline' => ['length', '.5rem'],
        'drawer-divider' => ['color', 'var(--tb-border,#e5e7eb)'],
        'backdrop' => ['color', 'rgb(15 23 42 / 52%)'],
        'actions-gap-m' => ['length', '.3rem'],
        'search-w-m' => ['length', 'min(9rem,32vw)'],
        'popover-offset-m' => ['length', '.25rem'],
        'popover-inset-m' => ['length', '.75rem'],
        'phone-max-w-m' => ['length', '7rem'],
        'phone-size-m' => ['length', '.8rem'],
        // The phone rule chains the desktop value, exactly like pad-*-m below,
        // so a device without its own value inherits desktop; the registered
        // default is the innermost literal, reached only when neither is set.
        'cta-pad-inline-m' => ['length', '.65rem'],
        'cta-size-m' => ['length', '.82rem'],
        // ADR-082 step 3: one padding value per logical side, per device.
        'pad-bs' => ['length', 'var(--tb-hdr-pad-block, .5rem)'],
        'pad-be' => ['length', 'var(--tb-hdr-pad-block, .5rem)'],
        'pad-is' => ['length', 'var(--tb-hdr-pad-inline, 1rem)'],
        'pad-ie' => ['length', 'var(--tb-hdr-pad-inline, 1rem)'],
        'pad-bs-m' => ['length', 'var(--tb-hdr-pad-bs, var(--tb-hdr-pad-block, .5rem))'],
        'pad-be-m' => ['length', 'var(--tb-hdr-pad-be, var(--tb-hdr-pad-block, .5rem))'],
        'pad-is-m' => ['length', 'var(--tb-hdr-pad-inline-m, .75rem)'],
        'pad-ie-m' => ['length', 'var(--tb-hdr-pad-inline-m, .75rem)'],
        // Gated values (default null): their rules apply only while the
        // header lists them in data-tb-hdr-set (see GATED).
        'border-w' => ['length', null],
        'border-c' => ['color', 'var(--tb-border,#e5e7eb)'],
        'shadow' => ['shadow', null],
        'blur' => ['length', null],
        'menu-size' => ['length', '.95rem'],
        'menu-weight' => ['weight', '600'],
        'menu-lh' => ['number', null],
        'menu-ls' => ['length', null],
        'menu-font' => ['font', null],
        'menu-pad-y' => ['length', '.4rem'],
        'menu-pad-x' => ['length', '0'],
        'menu-color' => ['color', null],
        'menu-color-hover' => ['color', null],
        'menu-color-active' => ['color', null],
        'menu-bg' => ['color', null],
        'menu-bg-hover' => ['color', 'color-mix(in srgb,currentColor 10%,transparent)'],
        'menu-bg-active' => ['color', null],
        'pointer-color' => ['color', 'currentColor'],
        'pointer-h' => ['length', '2px'],
        // Custom header background/text (BlockRenderer emits both; CSS consumes them
        // only under data-tb-hdr-set="bg"/"text").
        'bg' => ['color', null],
        'text' => ['color', null],
        // Top bar: divider line, row height, badge/pattern accent and pattern opacity.
        'topbar-border' => ['color', 'color-mix(in srgb, currentColor 12%, transparent)'],
        'topbar-accent' => ['color', '#c8a253'],
        'topbar-pattern-opacity' => ['number', '.12'],
        'topbar-h' => ['length', '2rem'],
        // Runtime measured header height (site-header.js); the block sheet falls
        // back to 4.5rem when it has not run yet.
        'h' => ['length', '4.5rem'],
        // ADR-082 step 4: scrolled look, sticky shrink (theme-runtime-blocks.css), burger, drawer side.
        'shrink-h' => ['length', '3.5rem'],
        'logo-scale' => ['number', '0.8'],
        'scrolled-bg' => ['color', null],
        'scrolled-text' => ['color', null],
        'scrolled-shadow' => ['shadow', null],
        // ADR-091: one duration/easing pair drives every header transition
        // (background, colour, shadow, shrink height, logo scale). The
        // defaults equal the stylesheet fallbacks in theme-runtime-header.css.
        'transition-dur' => ['time', '300ms'],
        'transition-ease' => ['string', 'ease-in-out'],
        'burger-color' => ['color', null],
        'burger-size' => ['length', null],
        'drawer-shadow-end' => ['shadow', '12px 0 32px rgb(15 23 42 / 18%)'],
        // ADR-082 step 5: the keyboard focus ring (falls back to the element's own colour).
        'focus' => ['color', 'currentColor'],
        // ADR-084: logo lockup (its elements exist only when their props are set).
        'logo-title-size' => ['length', '.88em'],
        'logo-icon-size' => ['length', '2.125rem'],
        'logo-icon-color' => ['color', 'var(--tb-primary,currentColor)'],
        'logo-accent' => ['color', 'var(--tb-primary,currentColor)'],
        'tagline-size' => ['length', '.66rem'],
        'tagline-color' => ['color', 'var(--tb-text-muted,currentColor)'],
        // ADR-084: top-level item icons and the pill pointer.
        'menu-icon-size' => ['length', '.9375rem'],
        'menu-icon-color' => ['color', 'currentColor'],
        'menu-radius' => ['length', '.5rem'],
        'menu-border-hover' => ['color', 'color-mix(in srgb,currentColor 20%,transparent)'],
        'pill-pad-x' => ['length', '.8rem'],
        // ADR-084: the compact desktop bar.
        'compact-menu-size' => ['length', '.84rem'],
        'compact-pill-pad-x' => ['length', '.45rem'],
        'compact-cta-pad-inline' => ['length', '.6rem'],
        // ADR-084: the mega panel. Card values apply only with .tb-nav-header--mega-card.
        'mega-max-w' => ['length', '57.5rem'],
        'mega-radius' => ['length', '1rem'],
        'mega-offset' => ['length', '.25rem'],
        'mega-pad' => ['length', '1.75rem'],
        'mega-bg' => ['color', null],
        'mega-border' => ['color', null],
        'mega-shadow' => ['shadow', null],
        'mega-title-color' => ['color', '#c8a253'],
        'mega-divider' => ['color', 'var(--tb-border,#e5e7eb)'],
        'mega-link-color' => ['color', null],
        'mega-link-bg-hover' => ['color', null],
        'mega-icon-color' => ['color', 'var(--tb-primary-text,var(--tb-primary,#4f46e5))'],
        'mega-icon-box' => ['length', '2.625rem'],
        'mega-icon-radius' => ['length', '.625rem'],
        'mega-icon-bg' => ['color', 'color-mix(in srgb,currentColor 6%,transparent)'],
        'mega-icon-border' => ['color', 'color-mix(in srgb,currentColor 10%,transparent)'],
        'mega-icon-size' => ['length', '1.125rem'],
        'promo-bg' => ['color', 'color-mix(in srgb,var(--tb-primary,#4f46e5) 7%,transparent)'],
        'promo-border' => ['color', 'color-mix(in srgb,var(--tb-primary,#4f46e5) 22%,transparent)'],
        'promo-radius' => ['length', '.75rem'],
        // ADR-084: boxed action icons (search, cart, account; the burger keeps burger-color).
        'icon-border' => ['color', null],
        'icon-color' => ['color', null],
        // ADR-084: the buttons' text size from 768px up (phones keep cta-size-m).
        'cta-size' => ['length', null],
        'logo-anim-dur' => ['time', '5s'],
        // Universal asset styling: logo badge, CTA/CTA2 colors, scroll progress.
        'logo-badge-bg' => ['color', null],
        'logo-badge-color' => ['color', null],
        'logo-badge-radius' => ['length', '8px'],
        'logo-badge-size' => ['length', '32px'],
        'cta-bg' => ['color', null],
        'cta-color' => ['color', null],
        'cta-bg-hover' => ['color', null],
        'cta2-bg' => ['color', null],
        'cta2-color' => ['color', null],
        'cta2-border' => ['color', null],
        'cta2-bg-hover' => ['color', null],
        'scroll-progress-color' => ['color', null],
    ];

    /** Variables read by theme-runtime-blocks.css (the sticky shrink) rather than the header sheet. */
    public const BLOCK_SHEET_VARS = ['shrink-h', 'logo-scale'];

    /**
     * ADR-082 step 3: values whose rules replace something the default
     * cascade sets elsewhere, so they apply only while the header lists the
     * name in data-tb-hdr-set. A header that sets none renders as before.
     */
    public const GATED = [
        'bg', 'text',
        'border-w', 'shadow', 'blur', 'radius', 'menu-size', 'menu-weight', 'menu-lh', 'menu-ls', 'menu-font',
        'menu-pad-y', 'menu-pad-x', 'menu-color', 'menu-color-hover', 'menu-color-active',
        'menu-bg', 'menu-bg-hover', 'menu-bg-active', 'pointer-color', 'pointer-h',
        'scrolled-bg', 'scrolled-text', 'scrolled-shadow', 'burger-color', 'burger-size',
        // step 5: the CTA keeps the shared button ring unless the header sets its own colour.
        'focus',
        // ADR-084
        'mega-bg', 'mega-border', 'mega-shadow', 'mega-title-color', 'mega-link-color', 'mega-link-bg-hover',
        'icon-bg', 'icon-bg-hover', 'icon-border', 'icon-color', 'icon-radius', 'cta-size',
        // Universal logo badge, CTA colors, and scroll progress
        'logo-badge-bg', 'logo-badge-color', 'logo-badge-radius', 'logo-badge-size',
        'cta-bg', 'cta-color', 'cta-bg-hover',
        'cta2-bg', 'cta2-color', 'cta2-border', 'cta2-bg-hover',
        // ADR-091: the CTA's own surface — gated so authored CSS is untouched
        // until the owner changes the control. Padding and radius belong here
        // too: a converted header stores the authored values as custom_css,
        // and its scoped selector outranks the shared sheet, so the variables
        // only take effect once the matching data-tb-hdr-set token is present.
        'cta-pad-inline', 'cta-pad-block', 'cta-radius',
        'cta-bg-start', 'cta-bg-end', 'cta-color-hover', 'cta-border-w', 'cta-border-c',
        'cta-mt', 'cta-mb', 'cta-ms', 'cta-me',
        'scroll-progress-color',
    ];

    /** ADR-084: mega panel layouts and sub-item icon styles; full and bare are the defaults and have no class. */
    public const MEGA_LAYOUTS = ['full', 'card'];
    public const MEGA_ICON_STYLES = ['bare', 'boxed'];
    /** ADR-084: the compact desktop bar's upper width, on the breakpoint scale ('off' has no class). */
    public const COMPACT_WIDTHS = ['1280'];

    /** ADR-082 step 4: phone drawer style and side; side + start is the default and has no class. */
    public const DRAWER_STYLES = ['side', 'full', 'dropdown'];
    public const DRAWER_SIDES = ['start', 'end'];

    /** Pointer styles and animations; the defaults (underline, grow) have no class. */
    public const POINTERS = ['underline', 'overline', 'double', 'framed', 'background', 'pill', 'text', 'none'];
    public const POINTER_ANIMATIONS = ['grow', 'fade', 'slide', 'none'];

    /**
     * Style-tab field => the variable each device writes. A field without a
     * mobile entry writes its base variable inside the phone media query.
     * `padding` is a logical spacing value: one variable per side.
     */
    private const FIELDS = [
        'min_height' => ['min-h', 'min-h-m'],
        'content_max_width' => ['max-w', null],
        'topbar_padding_start' => ['topbar-pad-start', null],
        'topbar_padding_end' => ['topbar-pad-end', null],
        'topbar_items_gap' => ['topbar-gap', null],
        'topbar_msgs_offset' => ['topbar-msgs-x', null],
        'topbar_social_offset' => ['topbar-social-x', null],
        'header_radius' => ['radius', null],
        'items_gap' => ['gap', 'gap-m'],
        'menu_gap' => ['menu-gap', 'drawer-gap'],
        'menu_item_padding_x' => ['menu-pad-x', 'drawer-item-pad-inline'],
        'menu_item_padding_y' => ['menu-pad-y', 'drawer-item-pad-block'],
        'border_bottom_width' => ['border-w', null],
        'border_bottom_color' => ['border-c', null],
        'header_shadow' => ['shadow', null],
        'backdrop_blur' => ['blur', null],
        'menu_color' => ['menu-color', null],
        'menu_color_hover' => ['menu-color-hover', null],
        'menu_color_active' => ['menu-color-active', null],
        'menu_bg' => ['menu-bg', null],
        'menu_bg_hover' => ['menu-bg-hover', null],
        'menu_bg_active' => ['menu-bg-active', null],
        'pointer_color' => ['pointer-color', null],
        'pointer_thickness' => ['pointer-h', null],
        // step 4 — legacy aliases first, canonical keys last: the loop in
        // forHeader() overwrites, so the Inspector's own field wins when a
        // preset carries both.
        'sticky_shrink_height' => ['shrink-h', null],
        'scrolled_shadow' => ['scrolled-shadow', null],
        'shrink_height' => ['shrink-h', null],
        'scrolled_bg_color' => ['scrolled-bg', null],
        'scrolled_text_color' => ['scrolled-text', null],
        'scrolled_box_shadow' => ['scrolled-shadow', null],
        'transition_duration' => ['transition-dur', null],
        'transition_easing' => ['transition-ease', null],
        'drawer_bg' => ['drawer-bg', null],
        'drawer_text' => ['drawer-text', null],
        'drawer_width' => ['drawer-w', null],
        'mobile_drawer_width' => ['drawer-w', null],
        'drawer_overlay_color' => ['backdrop', null],
        'drawer_divider_color' => ['drawer-divider', null],
        'burger_color' => ['burger-color', null],
        'burger_size' => ['burger-size', null],
        // step 5
        'focus_color' => ['focus', null],
        // ADR-084
        'logo_icon_size' => ['logo-icon-size', null],
        'logo_icon_color' => ['logo-icon-color', null],
        'logo_accent_color' => ['logo-accent', null],
        'logo_tagline_color' => ['tagline-color', null],
        'menu_icon_size' => ['menu-icon-size', null],
        'menu_icon_color' => ['menu-icon-color', null],
        'menu_item_radius' => ['menu-radius', null],
        'menu_border_hover' => ['menu-border-hover', null],
        'mega_max_width' => ['mega-max-w', null],
        'mega_radius' => ['mega-radius', null],
        'mega_offset' => ['mega-offset', null],
        'mega_padding' => ['mega-pad', null],
        'mega_bg' => ['mega-bg', null],
        'mega_border_color' => ['mega-border', null],
        'mega_shadow' => ['mega-shadow', null],
        'mega_col_title_color' => ['mega-title-color', null],
        'mega_link_color' => ['mega-link-color', null],
        'mega_link_bg_hover' => ['mega-link-bg-hover', null],
        'mega_icon_box_size' => ['mega-icon-box', null],
        'mega_icon_box_radius' => ['mega-icon-radius', null],
        'mega_icon_box_bg' => ['mega-icon-bg', null],
        'mega_icon_box_border' => ['mega-icon-border', null],
        'mega_icon_color' => ['mega-icon-color', null],
        'action_icon_bg' => ['icon-bg', null],
        'action_icon_bg_hover' => ['icon-bg-hover', null],
        'action_icon_border' => ['icon-border', null],
        'action_icon_color' => ['icon-color', null],
        'action_icon_radius' => ['icon-radius', null],
        'wishlist_bg_color' => ['wishlist-bg', null],
        'wishlist_icon_color' => ['wishlist-color', null],
        'account_logged_in_bg' => ['account-in-bg', null],
        'account_logged_in_color' => ['account-in-color', null],
        'account_logged_out_bg' => ['account-out-bg', null],
        'account_logged_out_color' => ['account-out-color', null],
        'cart_active_bg' => ['cart-active-bg', null],
        'cart_active_border_color' => ['cart-active-border', null],
        'cart_active_color' => ['cart-active-color', null],
        'social_icon_size' => ['social-icon-h', null],
        'cta_radius' => ['cta-radius', null],
        'cta_font_size' => ['cta-size', null],
        // ADR-091: the CTA's full visual surface. Padding and height are the
        // pre-existing cta-pad-*/cta-h variables, so the Inspector writes the
        // same properties the stylesheet already reads.
        'cta_padding_x' => ['cta-pad-inline', null],
        'cta_padding_y' => ['cta-pad-block', null],
        'cta_color_start' => ['cta-bg-start', null],
        'cta_color_end' => ['cta-bg-end', null],
        'cta_hover_text_color' => ['cta-color-hover', null],
        'cta_border_width' => ['cta-border-w', null],
        'cta_border_color' => ['cta-border-c', null],
        'cta_margin_top' => ['cta-mt', null],
        'cta_margin_bottom' => ['cta-mb', null],
        'cta_margin_start' => ['cta-ms', null],
        'cta_margin_end' => ['cta-me', null],
        'logo_badge_bg' => ['logo-badge-bg', null],
        'logo_badge_color' => ['logo-badge-color', null],
        'logo_badge_radius' => ['logo-badge-radius', null],
        'logo_badge_size' => ['logo-badge-size', null],
        'cta_bg_color' => ['cta-bg', null],
        'cta_text_color' => ['cta-color', null],
        'cta_hover_bg_color' => ['cta-bg-hover', null],
        'cta2_bg_color' => ['cta2-bg', null],
        'cta2_text_color' => ['cta2-color', null],
        'cta2_border_color' => ['cta2-border', null],
        'cta2_hover_bg_color' => ['cta2-bg-hover', null],
        'scroll_progress_color' => ['scroll-progress-color', null],
        'logo_animation_duration' => ['logo-anim-dur', null],
        'drawer_duration' => ['drawer-dur', null],
        'drawer_easing' => ['drawer-ease', null],
    ];

    private const PADDING_SIDES = ['block-start' => 'bs', 'block-end' => 'be', 'inline-start' => 'is', 'inline-end' => 'ie'];
    private const TYPOGRAPHY = ['size' => 'menu-size', 'weight' => 'menu-weight', 'lineHeight' => 'menu-lh', 'letterSpacing' => 'menu-ls', 'fontToken' => 'menu-font'];
    private const FONT_TOKENS = ['body' => 'var(--tb-font-body, inherit)', 'heading' => 'var(--tb-font-heading, var(--tb-font-body, inherit))'];
    private const SIGNED_LENGTHS = ['menu-ls', 'topbar-msgs-x', 'topbar-social-x'];
    private const TABLET_QUERY = '@media(max-width:1023.98px)';
    private const MOBILE_QUERY = '@media(max-width:767.98px)';

    private const LENGTH = '/^-?(?:\d+|\d*\.\d+)(?:px|rem|em|%|vw|vh)$|^0$/';

    public static function property(string $name): string
    {
        if (!isset(self::VARS[$name])) {
            throw new InvalidArgumentException("Unknown header variable '{$name}'.");
        }
        return '--tb-hdr-' . $name;
    }

    /**
     * A value in its emitted CSS form, or null when it does not fit the
     * variable's kind (dropped, never emitted).
     */
    public static function value(string $name, mixed $value): ?string
    {
        $kind = self::VARS[$name][0] ?? null;
        return match ($kind) {
            // Only letter-spacing may go below zero; a negative size, gap,
            // padding or thickness is never a design value.
            'length' => ($css = self::length($value)) !== null && ($css[0] !== '-' || in_array($name, self::SIGNED_LENGTHS, true)) ? $css : null,
            'color' => is_string($value) && HtmlSanitizer::isCssColor($value) ? trim($value) : null,
            'shadow' => self::shadow($value),
            'weight' => is_numeric($value) && (int) $value >= 100 && (int) $value <= 900 && (int) $value % 100 === 0 ? (string) (int) $value : null,
            'time' => (is_numeric($value) && (float) $value > 0) ? ((float) $value . 's') : (is_string($value) && preg_match('/^(?:\d+|\d*\.\d+)m?s$/', trim($value)) === 1 ? trim($value) : null),
            'string' => is_string($value) && preg_match('/^[a-zA-Z0-9_\-(),.\s]+$/', trim($value)) === 1 ? trim($value) : null,
            'number' => is_numeric($value) && (float) $value > 0 && (float) $value <= 5 ? (string) (0 + $value) : null,
            'font' => is_string($value) ? (self::FONT_TOKENS[$value] ?? null) : null,
            default => null,
        };
    }

    /**
     * ADR-082 step 3: a header's Style-tab props as CSS.
     *
     * Each device writes only its own value (key, key_tablet, key_mobile):
     * desktop on the root, tablet and phone in their media queries. A device
     * without its own value inherits from the stylesheet, which already
     * chains phone → desktop where the design does. Returns the scoped
     * `<style>` ('' when nothing is set), the gated names for
     * data-tb-hdr-set, and the pointer modifier classes.
     *
     * @return array{style: string, set: list<string>, classes: list<string>}
     */
    public static function forHeader(string $rootId, array $props): array
    {
        $devices = ['desktop' => [], 'tablet' => [], 'mobile' => []];
        $suffix = InspectorFieldRegistry::DEVICE_SUFFIXES;

        foreach (self::FIELDS as $field => [$base, $mobile]) {
            foreach ($devices as $device => $_) {
                $raw = $props[$field . $suffix[$device]] ?? null;
                if ($raw === null || $raw === '' || $raw === []) {
                    continue;
                }
                if (in_array($base, ['border-w', 'blur'], true) && (float) (is_array($raw) ? ($raw['size'] ?? 0) : $raw) <= 0) {
                    continue; // 0 = off: no border / no blur layer
                }
                // ADR-091: transitions are authored in milliseconds; `time`
                // would read a bare 300 as 300s, so the unit is made explicit.
                if ($base === 'transition-dur' && is_numeric($raw)) {
                    $raw = (0 + $raw) . 'ms';
                }
                $devices[$device][$device === 'mobile' && $mobile !== null ? $mobile : $base] = $raw;
            }
        }

        foreach ($devices as $device => $_) {
            $padding = $props['padding' . $suffix[$device]] ?? null;
            if (is_array($padding)) {
                $unit = in_array($padding['unit'] ?? 'px', InspectorFieldRegistry::UNITS, true) ? ($padding['unit'] ?? 'px') : 'px';
                foreach (self::PADDING_SIDES as $side => $short) {
                    if (isset($padding[$side]) && is_numeric($padding[$side])) {
                        $devices[$device]['pad-' . $short . ($device === 'mobile' ? '-m' : '')] = ['size' => 0 + $padding[$side], 'unit' => $unit];
                    }
                }
            }
            $typography = $props['menu_typography' . $suffix[$device]] ?? null;
            if (is_array($typography)) {
                foreach (self::TYPOGRAPHY as $sub => $name) {
                    if (isset($typography[$sub]) && $typography[$sub] !== '') {
                        $devices[$device][$name] = $typography[$sub];
                    }
                }
            }
        }

        // Logo size once scrolled: a percentage of its height. The canonical
        // shrink_logo_scale wins over the legacy sticky_logo_scale.
        $logScale = $props['shrink_logo_scale'] ?? $props['sticky_logo_scale'] ?? null;
        if (is_numeric($logScale)) {
            $pct = (float) $logScale;
            if ($pct >= 30 && $pct <= 100) {
                $devices['desktop']['logo-scale'] = round($pct / 100, 3);
            }
        }

        // ADR-084: the pill pointer pads its items itself; an authored item
        // padding still wins, so it is copied onto the pill's own value.
        if (($props['pointer'] ?? '') === 'pill') {
            foreach ($devices as $device => $values) {
                if (array_key_exists('menu-pad-x', $values)) {
                    $devices[$device]['pill-pad-x'] = $values['menu-pad-x'];
                }
            }
        }

        // Content width is desktop only: full width, or a boxed maximum.
        if (($props['content_width'] ?? 'boxed') === 'full') {
            $devices['desktop']['max-w'] = '100%';
        } elseif (isset($props['content_max_width']) && $props['content_max_width'] !== '') {
            $devices['desktop']['max-w'] = $props['content_max_width'];
        }

        // ADR-091: a converted CTA carries the authored background in both
        // `cta_bg_color` and the two gradient stops. Emitting both would make
        // one control mask the other (the gradient image always paints over a
        // flat background colour), so resolve them to a single model: a real
        // two-stop gradient keeps the stops, an equal/single stop becomes the
        // flat `cta-bg` colour, and an explicit solid colour wins otherwise.
        foreach ($devices as $device => $_) {
            $values = $devices[$device];
            $hasStart = array_key_exists('cta-bg-start', $values);
            $hasEnd = array_key_exists('cta-bg-end', $values);
            if (! $hasStart && ! $hasEnd) {
                continue;
            }
            $start = $hasStart ? self::value('cta-bg-start', $values['cta-bg-start']) : null;
            $end = $hasEnd ? self::value('cta-bg-end', $values['cta-bg-end']) : null;
            $solid = array_key_exists('cta-bg', $values) ? self::value('cta-bg', $values['cta-bg']) : null;

            if ($start !== null && $end !== null && $start !== $end) {
                // A genuine gradient owns the background image; dropping the
                // flat token keeps the two controls from fighting.
                unset($devices[$device]['cta-bg']);
            } else {
                $flat = $solid ?? $start ?? $end;
                if ($flat !== null) {
                    $devices[$device]['cta-bg'] = $flat;
                }
                unset($devices[$device]['cta-bg-start'], $devices[$device]['cta-bg-end']);
            }
        }

        $set = [];
        $css = '';
        foreach ($devices as $device => $values) {
            $declarations = self::declarations($values, $device !== 'desktop');
            if ($declarations === '') {
                continue;
            }
            foreach (array_keys($values) as $name) {
                if (in_array($name, self::GATED, true) && self::value($name, $values[$name]) !== null) {
                    $set[$name] = true;
                }
            }
            $rule = '#' . $rootId . '{' . $declarations . '}';
            $css .= match ($device) {
                'tablet' => self::TABLET_QUERY . '{' . $rule . '}',
                'mobile' => self::MOBILE_QUERY . '{' . $rule . '}',
                default => $rule,
            };
        }

        $classes = [];
        $pointer = $props['pointer'] ?? 'underline';
        if (in_array($pointer, self::POINTERS, true) && $pointer !== 'underline') {
            $classes[] = 'tb-nav-header--pointer-' . $pointer;
        }
        $animation = $props['pointer_animation'] ?? 'grow';
        if (in_array($animation, self::POINTER_ANIMATIONS, true) && $animation !== 'grow' && in_array($pointer, ['underline', 'overline', 'double'], true)) {
            $classes[] = 'tb-nav-header--pointer-anim-' . $animation;
        }

        $drawer = $props['drawer_style'] ?? 'side';
        if (in_array($drawer, self::DRAWER_STYLES, true) && $drawer !== 'side') {
            $classes[] = 'tb-nav-header--drawer-' . $drawer;
        } elseif (($props['drawer_side'] ?? 'start') === 'end') {
            $classes[] = 'tb-nav-header--drawer-end';
        }

        // ADR-084: mega panel layout, sub-item icon style, column divider, compact bar.
        if (($props['mega_layout'] ?? 'full') === 'card') {
            $classes[] = 'tb-nav-header--mega-card';
        }
        if (($props['mega_icon_style'] ?? 'bare') === 'boxed') {
            $classes[] = 'tb-nav-header--mega-icons-boxed';
        }
        $divider = $props['mega_col_title_divider'] ?? false;
        if ($divider === true || $divider === 1 || $divider === '1' || $divider === 'true') {
            $classes[] = 'tb-nav-header--mega-divider';
        }
        $compact = (string) ($props['compact_below'] ?? 'off');
        if (in_array($compact, self::COMPACT_WIDTHS, true)) {
            $classes[] = 'tb-nav-header--compact-' . $compact;
        }

        if ($css !== '' && preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $rootId) !== 1) {
            throw new InvalidArgumentException('Header root id must be a plain DOM id.');
        }

        return [
            'style' => $css === '' ? '' : '<style data-tb-hdr="' . $rootId . '">' . $css . '</style>',
            'set' => array_values(array_intersect(self::GATED, array_keys($set))),
            'classes' => $classes,
        ];
    }

    /**
     * `--tb-hdr-a:x;--tb-hdr-b:y` for the given name => value pairs, in
     * VARS order; unknown names, invalid values and defaults are left out.
     *
     * A tablet / phone value is kept even when it equals the default: it
     * overrides a wider device's value there.
     *
     * @param array<string, mixed> $values
     */
    public static function declarations(array $values, bool $keepDefaults = false): string
    {
        $out = [];
        foreach (self::VARS as $name => [, $default]) {
            if (!array_key_exists($name, $values)) {
                continue;
            }
            $css = self::value($name, $values[$name]);
            if ($css !== null && ($keepDefaults || $css !== $default)) {
                $out[] = self::property($name) . ':' . $css;
            }
        }
        return implode(';', $out);
    }

    /**
     * The header's own scoped rule, `<style data-tb-hdr="…">#tb-…{…}</style>`,
     * or '' when it has nothing to change.
     *
     * @param array<string, mixed> $values
     */
    public static function style(string $rootId, array $values): string
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $rootId) !== 1) {
            throw new InvalidArgumentException('Header root id must be a plain DOM id.');
        }
        $declarations = self::declarations($values);
        return $declarations === '' ? '' : '<style data-tb-hdr="' . $rootId . '">#' . $rootId . '{' . $declarations . '}</style>';
    }

    private static function length(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = $value . 'px';
        }
        if (is_array($value) && isset($value['size'], $value['unit'])) {
            $value = $value['size'] . $value['unit'];
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        return preg_match(self::LENGTH, $value) === 1 ? $value : null;
    }

    private static function shadow(mixed $value): ?string
    {
        if (!is_array($value)) {
            return null;
        }
        try {
            $s = InspectorFieldRegistry::normalizeShadow($value);
        } catch (InvalidArgumentException) {
            return null;
        }
        if ($s === null) {
            return 'none';
        }
        return ($s['inset'] ? 'inset ' : '') . "{$s['x']}px {$s['y']}px {$s['blur']}px {$s['spread']}px {$s['color']}";
    }
}
