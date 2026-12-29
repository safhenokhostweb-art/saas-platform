<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header\Styles;

use SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderTemplateAdapterInterface;
use SaaSPlatform\ThemeRuntime\Header\HeaderViewModel;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer;
use SaaSPlatform\ThemeRuntime\Support\IconLibrary;
use SaaSPlatform\ThemeRuntime\Support\PersianNumber;
use SaaSPlatform\ThemeRuntime\Support\SocialNetworks;

/**
 * Corporate V1 Header Template Adapter (`header:header-corporate-v1`, Preset ID 14).
 *
 * Implements HeaderTemplateAdapterInterface independently of BlockRenderer,
 * database connections, or request globals. Consumes an immutable
 * HeaderViewModel and emits the Corporate V1 body markup (topbar, sticky rows,
 * search overlay, mega menu, and mobile drawer) with strict parity to the
 * legacy renderer.
 *
 * Note: During Phase 3 initial rollout the legacy BlockRenderer path remains
 * active (`legacy_renderer = true` in HeaderStyleRegistry).
 */
final class CorporateV1TemplateAdapter implements HeaderTemplateAdapterInterface
{
    /** @var list<string> */
    private const SUPPORTED_CAPABILITIES = [
        'topbar',
        'brand',
        'logo',
        'navigation',
        'mega_menu',
        'search',
        'phone',
        'account',
        'wishlist',
        'cart',
        'dark_toggle',
        'cta',
        'cta2',
        'social',
        'mobile_drawer',
        'responsive_rows',
        'accessibility',
    ];

    public function supportedCapabilities(): array
    {
        return self::SUPPORTED_CAPABILITIES;
    }

    public function render(HeaderViewModel $viewModel): string
    {
        $rawProps = $viewModel->resolvedProps;
        $resolvedHeader = $viewModel->data();
        $runtime = $viewModel->runtimeContext();

        $props = array_replace(SharedHeaderSchema::corporateDefaults(), $rawProps);
        $corpDef = HeaderLayoutResolver::definitions()['corporate_v1'];
        $rows = HeaderLayoutResolver::resolve($props, $corpDef);
        $layoutRows = is_array($rows['rows'] ?? null) ? $rows['rows'] : [];

        $rootId = $this->resolveRootId($rawProps);
        $menuLabel = trim($this->stringify($props['menu_label'] ?? $props['nav_aria_label'] ?? 'منوی اصلی'));
        if ($menuLabel === '') {
            $menuLabel = 'منوی اصلی';
        }

        $escRoot = $this->escapeAttr($rootId);
        $safeId = preg_replace('/[^A-Za-z0-9_\-:.]/', '_', $rootId);
        $safeId = is_string($safeId) && $safeId !== '' ? $safeId : 'tb_nav_header';

        $navLinks = $this->resolveNavLinks($props, $resolvedHeader);

        $phone = trim($this->stringify($props['topbar_phone'] ?? ''));
        $email = trim($this->stringify($props['topbar_email'] ?? ''));
        $topbarPhone = $this->flag($props['topbar_show_phone'] ?? true) ? $phone : '';
        $topbarEmail = $this->flag($props['topbar_show_email'] ?? true) ? $email : '';
        $hours = trim($this->stringify($props['topbar_text'] ?? ''));
        $address = trim($this->stringify($props['topbar_address'] ?? ''));
        $topbarLinks = is_array($props['topbar_links'] ?? null) ? $props['topbar_links'] : [];
        $topbarEndText = trim($this->stringify($props['topbar_end_text'] ?? ''));
        $topbarEndUrl = $this->linkHref($props['topbar_end_url'] ?? '#', '#');
        $loginLabel = trim($this->stringify($props['corporate_topbar_login_label'] ?? 'ورود مشتریان'));
        $loginUrl = $this->linkHref($props['corporate_topbar_login_url'] ?? '#', '#');
        $langActive = trim($this->stringify($props['corporate_lang_active'] ?? 'FA')) ?: 'FA';
        $langAlt = trim($this->stringify($props['corporate_lang_alt'] ?? 'EN')) ?: 'EN';
        $langActiveUrl = $this->linkHref($props['corporate_lang_active_url'] ?? '#', '#');
        $langAltUrl = $this->linkHref($props['corporate_lang_alt_url'] ?? '#', '#');

        $logoText = trim($this->stringify($props['logo_text'] ?? ''));
        if ($logoText === '') {
            $logoText = trim($this->stringify($props['brand_name'] ?? 'پارس نوین'));
        }
        if (in_array($logoText, ['برند شما', 'نام برند', 'Your Brand', 'Brand Name'], true)) {
            $logoText = 'پارس نوین';
        }
        $logoAlt = trim($this->stringify($props['logo_alt'] ?? ''));
        if ($logoAlt === '') {
            $logoAlt = $logoText;
        }
        $logoTagline = trim($this->stringify($props['logo_tagline'] ?? 'راهکارهای یکپارچه سازمانی'));
        $logoAccent = trim($this->stringify($props['logo_text_accent'] ?? 'نوین'));
        $logoSymbol = trim($this->stringify($props['logo_badge_symbol'] ?? 'پ'));
        $rawLogoAnim = trim($this->stringify($props['logo_animation'] ?? 'none'));
        $logoAnimClass = in_array($rawLogoAnim, ['rotate_pop', 'pulse', 'float', 'bounce', 'spin'], true)
            ? ' tb-logo-anim-' . str_replace('_', '-', $rawLogoAnim)
            : '';
        $logoHeightRaw = $props['logo_height'] ?? 50;
        $logoHeightMobileRaw = $props['logo_height_mobile'] ?? 44;
        $logoHeight = max(20, min(120, is_numeric($logoHeightRaw) ? (int) $logoHeightRaw : 50));
        $logoHeightMobile = max(16, min(96, is_numeric($logoHeightMobileRaw) ? (int) $logoHeightMobileRaw : 44));
        $logoBadgeSizeRaw = $props['logo_badge_size'] ?? 50;
        $logoBadgeSize = max(20, min(80, is_numeric($logoBadgeSizeRaw) ? (int) $logoBadgeSizeRaw : 50));
        if ($logoSymbol === '') {
            $logoSymbol = mb_substr($logoText !== '' ? $logoText : 'پ', 0, 1);
        }
        $logoHref = $this->linkHref($props['logo_url'] ?? '/', '/');
        $logoImg = $this->escapeUrl($this->mediaSrc($props['logo_image'] ?? ''), '');
        if ($logoImg === '') {
            $logoImg = $this->escapeUrl($this->mediaSrc($props['logo_url_image'] ?? ''), '');
        }
        $mobileLogoImg = $this->escapeUrl($this->mediaSrc($props['mobile_logo'] ?? ''), '');
        if ($mobileLogoImg === '') {
            $mobileLogoImg = $this->escapeUrl($this->mediaSrc($props['logo_mobile_image'] ?? ''), '');
        }

        $searchEnabled = $this->flag($props['show_search'] ?? true);
        $searchScope = trim($this->stringify($props['search_scope'] ?? 'all'));
        if (!in_array($searchScope, ['all', 'products', 'posts'], true)) {
            $searchScope = 'all';
        }
        $searchPlaceholder = trim($this->stringify($props['search_placeholder'] ?? 'جستجو در خدمات، محصولات و مقالات...'));
        $searchTitle = trim($this->stringify($props['corporate_search_title'] ?? 'جستجو در سایت'));
        $ctaText = trim($this->stringify($props['cta_text'] ?? 'درخواست مشاوره رایگان'));
        $ctaUrl = $this->linkHref($props['cta_url'] ?? '#', '#');

        $supportTitle = trim($this->stringify($props['corporate_drawer_support_title'] ?? 'پشتیبانی و فروش'));
        $supportPhone = trim($this->stringify($props['corporate_drawer_support_phone'] ?? $phone));
        $supportText = trim($this->stringify($props['corporate_drawer_support_text'] ?? $hours));

        $searchSuggestions = is_array($props['corporate_search_suggestions'] ?? null) ? $props['corporate_search_suggestions'] : [];
        $suggestChips = '';
        foreach ($searchSuggestions as $sug) {
            if (!is_array($sug)) {
                continue;
            }
            $label = trim($this->stringify($sug['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $suggestChips .= '<button type="button" class="tb-corp-search-chip" data-tb-corp-search-fill="' . $this->escapeAttr($label) . '">' . $this->escape($label) . '</button>';
        }

        // Brand mark & text
        $logoTextHtml = $this->escape($logoText);
        if ($logoAccent !== '' && str_contains($logoText, $logoAccent)) {
            $parts = explode($logoAccent, $logoText, 2);
            $logoTextHtml = $this->escape($parts[0]) . '<em>' . $this->escape($logoAccent) . '</em>' . $this->escape($parts[1]);
        }
        $brandImageSizeStyle = ' style="--tb-corp-logo-img-size:' . $logoHeight . 'px;--tb-corp-logo-img-size-mobile:' . $logoHeightMobile . 'px"';
        $brandMarkSizeStyle = ' style="--tb-corp-logo-size:' . $logoBadgeSize . 'px"';
        $logoRespCss = '';
        if ($mobileLogoImg !== '') {
            $logoRespCss = '<style>'
                . '#' . $escRoot . ' .tb-corp-brand-img--mobile{display:none}'
                . '@media(max-width:1023.98px){'
                . '#' . $escRoot . ' .tb-corp-brand-img--desktop,#' . $escRoot . ' .tb-corp-brand-mark--desktop-only{display:none}'
                . '#' . $escRoot . ' .tb-corp-brand-img--mobile{display:block;height:var(--tb-corp-logo-img-size-mobile,44px);width:auto}'
                . '}'
                . '</style>';
        }
        if ($logoImg !== '' && $mobileLogoImg !== '') {
            $brandMark = '<img class="tb-corp-brand-img tb-corp-brand-img--desktop' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $logoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">'
                . '<img class="tb-corp-brand-img tb-corp-brand-img--mobile' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $mobileLogoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">';
        } elseif ($logoImg !== '') {
            $brandMark = '<img class="tb-corp-brand-img' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $logoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">';
        } elseif ($mobileLogoImg !== '') {
            $brandMark = '<span class="tb-corp-brand-mark tb-corp-brand-mark--desktop-only' . $logoAnimClass . '"' . $brandMarkSizeStyle . '>' . $this->escape($logoSymbol) . '</span>'
                . '<img class="tb-corp-brand-img tb-corp-brand-img--mobile' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $mobileLogoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">';
        } else {
            $brandMark = '<span class="tb-corp-brand-mark' . $logoAnimClass . '"' . $brandMarkSizeStyle . '>' . $this->escape($logoSymbol) . '</span>';
        }
        $brand = $logoRespCss . '<a class="tb-corp-brand" href="' . $logoHref . '" data-tb-header-element="logo" data-widget-slot="logo" aria-label="' . $this->escapeAttr($logoText) . '">'
            . $brandMark
            . '<span class="tb-corp-brand-text">'
            . '<span class="tb-corp-brand-name">' . $logoTextHtml . '</span>'
            . ($logoTagline !== '' ? '<span class="tb-corp-brand-tagline">' . $this->escape($logoTagline) . '</span>' : '')
            . '</span></a>';

        $slotHtml = ['logo' => $brand];
        if ($searchEnabled) {
            $slotHtml['search'] = '<button type="button" class="tb-corp-search-trigger" data-tb-corp-search-open aria-expanded="false" aria-controls="' . $escRoot . '-search" aria-label="جستجو"><span class="tb-corp-search-trigger-ico" aria-hidden="true">' . $this->iconHtml('search') . '</span></button>';
        }
        $mainPhone = trim($this->stringify($props['phone'] ?? ''));
        if ($mainPhone !== '') {
            $slotHtml['phone'] = '<a class="tb-corp-action tb-corp-phone" href="tel:' . $this->escapeAttr($this->corporatePhoneNumber($mainPhone)) . '" data-tb-header-element="phone" aria-label="' . $this->escapeAttr($mainPhone) . '">' . $this->iconHtml('phone') . '<span class="tb-corp-phone-text" dir="ltr">' . $this->escape($mainPhone) . '</span></a>';
        }
        if ($this->flag($props['show_account'] ?? false)) {
            // Strictly sourced from trusted host runtime context, never customer props.
            $authUrl = $this->flag($runtime['is_logged_in'] ?? false) ? '/account' : '/auth';
            $slotHtml['account'] = '<a class="tb-corp-action" href="' . $this->escapeAttr($authUrl) . '" data-tb-header-element="account" aria-label="حساب کاربری">' . $this->iconHtml('user') . '</a>';
        }
        if ($this->flag($props['show_wishlist'] ?? false)) {
            $slotHtml['wishlist'] = '<a class="tb-corp-action" href="' . $this->linkHref($props['wishlist_url'] ?? '/wishlist', '/wishlist') . '" data-tb-header-element="wishlist" aria-label="علاقه‌مندی‌ها">' . $this->iconHtml('heart') . '</a>';
        }
        $cartAssetScript = '';
        if ($this->flag($props['show_cart'] ?? false)) {
            $slotHtml['cart'] = $this->renderCartTrigger($runtime, $cartAssetScript);
        }
        if ($this->flag($props['show_dark_toggle'] ?? false)) {
            $slotHtml['dark_toggle'] = $this->renderDarkModeToggle($safeId, 'corp');
        }
        if ($ctaText !== '') {
            $slotHtml['cta'] = '<a class="tb-corp-cta" href="' . $ctaUrl . '" data-tb-header-element="cta">' . $this->escape($ctaText) . '</a>';
        }
        $cta2Text = trim($this->stringify($props['cta2_text'] ?? ''));
        if ($cta2Text !== '') {
            $slotHtml['cta2'] = '<a class="tb-corp-cta tb-corp-cta--secondary" href="' . $this->linkHref($props['cta2_url'] ?? '#', '#') . '" data-tb-header-element="cta2">' . $this->escape($cta2Text) . '</a>';
        }
        $slotHtml['burger'] = '<button type="button" class="tb-corp-burger tb-nav-header-burger" data-tb-corp-drawer-open aria-expanded="false" aria-controls="' . $escRoot . '-drawer" aria-label="' . $this->escapeAttr($menuLabel) . '"><span></span><span></span><span></span></button>';

        $topbarItems = array_filter([
            $topbarPhone !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml('phone') . '</span><a class="tb-corp-topbar-link" href="tel:' . $this->escapeAttr($this->corporatePhoneNumber($topbarPhone)) . '" dir="ltr">' . $this->escape($topbarPhone) . '</a></span>' : '',
            $topbarEmail !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml('mail') . '</span><a class="tb-corp-topbar-link" href="mailto:' . $this->escapeAttr($topbarEmail) . '" dir="ltr">' . $this->escape($topbarEmail) . '</a></span>' : '',
            $hours !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml('clock') . '</span><span class="tb-corp-topbar-text">' . $this->escape($hours) . '</span></span>' : '',
            $address !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-text">' . $this->escape($address) . '</span></span>' : '',
            $topbarEndText !== '' ? '<a class="tb-corp-topbar-item tb-corp-topbar-link" href="' . $topbarEndUrl . '">' . $this->escape($topbarEndText) . '</a>' : '',
        ]);
        foreach ($topbarLinks as $topbarLink) {
            if (!is_array($topbarLink)) {
                continue;
            }
            $label = trim($this->stringify($topbarLink['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $url = $this->linkHref($topbarLink['url'] ?? '#', '#');
            $icon = trim($this->stringify($topbarLink['icon'] ?? ''));
            $topbarItems[] = '<a class="tb-corp-topbar-item tb-corp-topbar-link" href="' . $url . '">' . ($icon !== '' ? '<span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml($icon) . '</span>' : '') . $this->escape($label) . '</a>';
        }
        $slotHtml['topbar_msgs'] = '<div class="tb-corp-topbar-meta" data-tb-header-element="topbar_msgs">' . implode('<span class="tb-corp-topbar-sep" aria-hidden="true"></span>', $topbarItems) . '</div>';

        $corpLoginHtml = $loginLabel !== ''
            ? '<a class="tb-corp-topbar-link tb-corp-topbar-login" href="' . $loginUrl . '" data-tb-header-element="corp_login">' . $this->escape($loginLabel) . '</a>'
            : '';
        $corpLangHtml = '<span class="tb-corp-lang" role="group" data-tb-header-element="corp_lang" aria-label="Language switch"><a class="tb-corp-lang-link is-active" href="' . $langActiveUrl . '">' . $this->escape($langActive) . '</a><span class="tb-corp-lang-sep" aria-hidden="true">|</span><a class="tb-corp-lang-link" href="' . $langAltUrl . '">' . $this->escape($langAlt) . '</a></span>';
        if ($corpLoginHtml !== '') {
            $slotHtml['corp_login'] = $corpLoginHtml;
        }
        $slotHtml['corp_lang'] = $corpLangHtml;

        $mergedRows = $layoutRows !== [] ? array_merge(...array_values($layoutRows)) : [];
        $hasExplicitCorpTopbarParts = in_array('corp_login', $mergedRows, true)
            || in_array('corp_lang', $mergedRows, true);

        $actions = $viewModel->actions();
        $socialLinks = is_array($actions['social_links'] ?? null)
            ? $actions['social_links']
            : (is_array($props['social_links'] ?? null) ? $props['social_links'] : []);
        $topbarSocialInner = (!empty($actions['show_social_topbar']) && $socialLinks !== [])
            ? $this->socialIconsHtml($socialLinks, $safeId . '-corp-topbar', 'topbar')
            : '';
        if (!$hasExplicitCorpTopbarParts) {
            $topbarSocialInner = $corpLoginHtml . $corpLangHtml . $topbarSocialInner;
        }
        if ($topbarSocialInner !== '') {
            $slotHtml['topbar_social'] = '<div class="tb-corp-topbar-actions" data-tb-header-element="topbar_social">' . $topbarSocialInner . '</div>';
        }
        if (!empty($actions['show_social_main']) && $socialLinks !== []) {
            $slotHtml['social'] = $this->socialIconsHtml($socialLinks, $safeId . '-corp-main', 'main');
        }

        $renderRowSlots = static function (array $elements, array $slots): string {
            $html = '';
            foreach ($elements as $element) {
                if (isset($slots[$element])) {
                    $html .= $slots[$element];
                }
            }
            return $html;
        };

        $topbarEnable = $this->flag($props['topbar_enable'] ?? true);
        $topbarStyleAttr = '';
        $topbarMobileClass = '';
        if ($topbarEnable) {
            $rawTopbarBg = trim($this->stringify($props['topbar_bg'] ?? ''));
            $rawGradStart = trim($this->stringify($props['topbar_gradient_start'] ?? ''));
            $rawGradEnd = trim($this->stringify($props['topbar_gradient_end'] ?? ''));
            $startColor = $this->cssColor($rawGradStart !== '' ? $rawGradStart : '#071a3d', '#071a3d');
            $endColor = $this->cssColor($rawGradEnd !== '' ? $rawGradEnd : '#0d3470', '#0d3470');
            $useSolidTopbarBg = $rawTopbarBg !== ''
                && $this->cssColor($rawTopbarBg, '') !== ''
                && (
                    ($rawGradStart === '' && $rawGradEnd === '')
                    || (strtolower($rawTopbarBg) !== '#071a3d' && strtolower($startColor) === '#071a3d' && strtolower($endColor) === '#0d3470')
                );
            $topbarBgCss = $useSolidTopbarBg
                ? $this->cssColor($rawTopbarBg, '#071a3d')
                : 'linear-gradient(90deg,' . $startColor . ',' . $endColor . ')';
            $topbarColor = $this->cssColor($props['topbar_color'] ?? '#cfe0ff', '#cfe0ff');
            $topbarAccent = $this->cssColor($props['topbar_accent_color'] ?? '', '');
            $topbarHeightRaw = $props['topbar_height'] ?? 38;
            $topbarHeight = max(0, min(200, is_numeric($topbarHeightRaw) ? (int) $topbarHeightRaw : 38));
            $topbarAlign = match ($props['topbar_align'] ?? 'between') {
                'center' => 'center',
                'start' => 'flex-start',
                'end' => 'flex-end',
                default => 'space-between',
            };
            $topbarItemsGapRaw = $props['topbar_items_gap'] ?? 22;
            $topbarItemsGap = max(0, min(64, is_numeric($topbarItemsGapRaw) ? (int) $topbarItemsGapRaw : 22));
            $topbarStyleAttr = ' style="' . $this->escapeAttr(
                'background:' . $topbarBgCss . ';color:' . $topbarColor . ';'
                . ($topbarAccent !== '' ? '--tb-hdr-topbar-accent:' . $topbarAccent . ';' : '')
                . '--tb-corp-topbar-align:' . $topbarAlign . ';--tb-corp-topbar-items-gap:' . $topbarItemsGap . 'px;'
                . ($topbarHeight > 0 ? '--tb-corp-topbar-h:' . $topbarHeight . 'px;' : '')
            ) . '"';
            $topbarMobileClass = $this->flag($props['topbar_hide_mobile'] ?? false) ? ' tb-corp-topbar--hide-mobile' : '';
        }

        // Navigation & Mega Menu
        $hasExplicitActive = false;
        foreach ($navLinks as $l) {
            if (is_array($l) && $this->flag($l['active'] ?? $l['is_active'] ?? false)) {
                $hasExplicitActive = true;
                break;
            }
        }
        $navItems = '';
        foreach ($navLinks as $index => $link) {
            if (!is_array($link)) {
                continue;
            }
            $label = trim($this->stringify($link['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $url = $this->linkHref($link['url'] ?? '#', '#');
            $active = $this->flag($link['active'] ?? $link['is_active'] ?? false) || ($index === 0 && !$hasExplicitActive);
            $activeClass = $active ? ' is-active' : '';
            $megaCols = is_array($link['mega_columns'] ?? null) ? $link['mega_columns'] : [];
            $hasMegaFlag = $this->flag($link['has_mega'] ?? false) || $this->flag($link['mega_enabled'] ?? false);
            $hasMegaPayload = $megaCols !== []
                || trim($this->stringify($link['mega_title'] ?? '')) !== ''
                || trim($this->stringify($link['mega_banner_image'] ?? '')) !== ''
                || trim($this->stringify($link['mega_banner_text'] ?? '')) !== ''
                || (!empty($link['mega_promo_cards']) && is_array($link['mega_promo_cards']));
            $hasMega = $hasMegaFlag && $hasMegaPayload;
            if ($hasMega) {
                $panelId = $safeId . '_mega_' . $index;
                $panel = $this->renderMegaPanel($megaCols, $panelId, $link);
                $navItems .= '<div class="tb-corp-nav-item tb-mega-menu-item' . $activeClass . '" data-tb-header-element="menu">'
                    . '<button type="button" class="tb-corp-nav-link tb-mega-menu-trigger" aria-expanded="false" aria-haspopup="true" aria-controls="' . $this->escapeAttr($panelId) . '">' . $this->escape($label)
                    . '<svg class="tb-corp-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>'
                    . '</button>'
                    . $panel
                    . '</div>';
            } else {
                $navItems .= '<div class="tb-corp-nav-item' . $activeClass . '" data-tb-header-element="menu">'
                    . '<a class="tb-corp-nav-link" href="' . $url . '"' . ($active ? ' aria-current="page"' : '') . '>' . $this->escape($label) . '</a>'
                    . '</div>';
            }
        }
        $slotHtml['menu'] = '<nav class="tb-corp-nav-list" data-tb-header-element="menu" data-widget-slot="menu" aria-label="' . $this->escapeAttr($menuLabel) . '">' . $navItems . '</nav>';

        $buildRowsMarkup = static function (array $rowsMap, string $bpSuffix = '') use ($slotHtml, $renderRowSlots, $topbarEnable, $topbarMobileClass, $topbarStyleAttr, $safeId): array {
            $bpSlots = $slotHtml;
            if ($bpSuffix !== '' && isset($bpSlots['menu'])) {
                $idPrefix = preg_quote($safeId . '_mega_', '/');
                $bpSlots['menu'] = (string) preg_replace(
                    '/\b(id|aria-controls)="' . $idPrefix . '(\d+)"/',
                    '$1="' . $safeId . '_mega_$2_' . $bpSuffix . '"',
                    $bpSlots['menu']
                );
            }
            $r1 = $rowsMap['row1'] ?? ['topbar_msgs'];
            $r2 = $rowsMap['row2'] ?? ['logo', 'search', 'cta', 'burger'];
            $r3 = $rowsMap['row3'] ?? ['menu'];
            $tb = '';
            if ($topbarEnable) {
                $tbContent = $renderRowSlots($r1, $bpSlots);
                $tb = '<div class="tb-corp-topbar' . $topbarMobileClass . '" data-tb-header-row="row1"' . $topbarStyleAttr . '><div class="tb-corp-topbar-inner">' . $tbContent . '</div></div>';
            }
            $mainHtml = '<div class="tb-corp-main" data-tb-header-row="row2"><div class="tb-corp-main-inner">' . $renderRowSlots($r2, $bpSlots) . '</div></div>';
            $r3Content = $renderRowSlots($r3, $bpSlots);
            $navHtml = $r3Content !== '' ? '<div class="tb-corp-nav" data-tb-header-row="row3"><div class="tb-corp-nav-inner">' . $r3Content . '</div></div>' : '';
            return [$tb, $mainHtml . $navHtml];
        };

        $tabletRaw = $props['header_rows_tablet'] ?? null;
        $mobileRaw = $props['header_rows_mobile'] ?? null;
        $hasResponsiveRows = (is_array($tabletRaw) && $tabletRaw !== []) || (is_array($mobileRaw) && $mobileRaw !== []);
        [$topbar, $stickyRowsHtml] = $buildRowsMarkup($layoutRows);
        if ($hasResponsiveRows) {
            $tabletRows = is_array($tabletRaw) && $tabletRaw !== []
                ? HeaderLayoutResolver::resolve(array_replace($props, ['header_rows' => $tabletRaw]), $corpDef)['rows']
                : $layoutRows;
            $mobileRows = is_array($mobileRaw) && $mobileRaw !== []
                ? HeaderLayoutResolver::resolve(array_replace($props, ['header_rows' => $mobileRaw]), $corpDef)['rows']
                : $layoutRows;
            [$tbTablet, $stickyTablet] = $buildRowsMarkup($tabletRows, 'tablet');
            [$tbMobile, $stickyMobile] = $buildRowsMarkup($mobileRows, 'mobile');
            $topbar = '<div class="tb-corp-bp tb-corp-bp--desktop">' . $topbar . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--tablet">' . $tbTablet . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--mobile">' . $tbMobile . '</div>';
            $stickyRowsHtml = '<div class="tb-corp-bp tb-corp-bp--desktop">' . $stickyRowsHtml . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--tablet">' . $stickyTablet . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--mobile">' . $stickyMobile . '</div>';
        }

        // Search panel
        $searchPanel = '';
        if ($searchEnabled) {
            [$searchAttrs, $hiddenSearchInputs, $searchParam] = $this->searchFormAttributes($runtime, $searchScope);
            $chipsBlock = $suggestChips !== '' ? '<div class="tb-corp-search-suggest"><span class="tb-corp-search-suggest-title">پیشنهادها:</span><div class="tb-corp-search-chips">' . $suggestChips . '</div></div>' : '';
            $liveBlock = '<div class="tb-corp-search-live" data-tb-corp-live hidden>'
                . '<p class="tb-corp-search-status" data-tb-corp-status aria-live="polite" hidden></p>'
                . '<div class="tb-corp-search-results" data-tb-corp-results></div>'
                . '<a class="tb-corp-search-all" data-tb-corp-all hidden></a>'
                . '</div>';
            $searchPanel = '<div class="tb-corp-search" id="' . $escRoot . '-search" aria-hidden="true">'
                . '<div class="tb-corp-search-inner">'
                . '<div class="tb-corp-search-head"><span class="tb-corp-search-title">' . $this->escape($searchTitle) . '</span><button type="button" class="tb-corp-search-close" data-tb-corp-search-close aria-label="بستن">×</button></div>'
                . '<form class="tb-corp-search-form"' . $searchAttrs . ' role="search">'
                . $hiddenSearchInputs
                . '<span class="tb-corp-search-ico" aria-hidden="true">' . $this->iconHtml('search') . '</span>'
                . '<input class="tb-corp-search-input" type="search" name="' . $this->escapeAttr($searchParam) . '" placeholder="' . $this->escapeAttr($searchPlaceholder) . '" aria-label="' . $this->escapeAttr($searchPlaceholder !== '' ? $searchPlaceholder : ($searchTitle !== '' ? $searchTitle : 'جستجو در سایت')) . '" autocomplete="off">'
                . '<button class="tb-corp-search-submit" type="submit">جستجو</button>'
                . '</form>'
                . $chipsBlock
                . $liveBlock
                . '</div></div>';
        }

        $drawer = $this->renderDrawer($props, $runtime, $navLinks, $rootId, $menuLabel, $loginLabel, $loginUrl, $supportTitle, $supportPhone, $supportText, $searchScope);

        return $topbar . '<div class="tb-corp-sticky">' . $stickyRowsHtml . $searchPanel . '</div>' . $drawer . $cartAssetScript;
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $resolvedHeader
     * @return list<array<string, mixed>>
     */
    private function resolveNavLinks(array $props, array $resolvedHeader): array
    {
        $navLinks = $props['nav_links'] ?? [];
        if (is_string($navLinks)) {
            $decodedLinks = json_decode($navLinks, true);
            $navLinks = is_array($decodedLinks) ? $decodedLinks : [];
        }
        $navLinks = is_array($navLinks) ? array_values(array_filter($navLinks, 'is_array')) : [];
        $menuSource = trim($this->stringify($props['menu_source'] ?? 'custom_links'));
        if ($menuSource === '') {
            $menuSource = 'custom_links';
        }
        $resolvedItems = $resolvedHeader['navigation']['items'] ?? [];
        if ($menuSource !== 'custom_links' && is_array($resolvedItems) && $resolvedItems !== []) {
            $navLinks = array_values(array_filter($resolvedItems, 'is_array'));
        }
        if ($navLinks === []) {
            $navLinks = SharedHeaderSchema::corporateNavLinks();
        }
        foreach ($navLinks as &$navLink) {
            if (!isset($navLink['label']) && isset($navLink['title'])) {
                $navLink['label'] = $navLink['title'];
            }
            if (!isset($navLink['url']) && isset($navLink['href'])) {
                $navLink['url'] = $navLink['href'];
            }
            $columns = $navLink['mega_columns'] ?? [];
            if (is_string($columns)) {
                $decodedColumns = json_decode($columns, true);
                $columns = is_array($decodedColumns) ? $decodedColumns : [];
            }
            if ($columns === [] && is_array($navLink['children'] ?? null) && $navLink['children'] !== []) {
                $columns = [['title' => '', 'items' => $navLink['children']]];
                $navLink['has_mega'] = true;
            }
            if (is_array($columns)) {
                foreach ($columns as &$column) {
                    if (!is_array($column)) {
                        continue;
                    }
                    if (!is_array($column['links'] ?? null) && is_array($column['items'] ?? null)) {
                        $column['links'] = $column['items'];
                    }
                }
                unset($column);
            }
            $navLink['mega_columns'] = is_array($columns) ? $columns : [];
        }
        unset($navLink);

        return $navLinks;
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @param  array<string, mixed>  $link
     */
    private function renderMegaPanel(array $columns, string $idBase, array $link = []): string
    {
        $cols = '';
        $count = 0;
        foreach ($columns as $col) {
            if (!is_array($col)) {
                continue;
            }
            $links = is_array($col['links'] ?? null) ? $col['links'] : (is_array($col['items'] ?? null) ? $col['items'] : []);
            $cards = is_array($col['cards'] ?? null) ? $col['cards'] : [];
            $items = '';
            foreach ($links as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $label = trim($this->stringify($item['label'] ?? $item['title'] ?? ''));
                if ($label === '') {
                    continue;
                }
                $url = $this->linkHref($item['url'] ?? $item['href'] ?? '#', '#');
                $desc = trim($this->stringify($item['description'] ?? ''));
                $icon = $this->iconHtml($item['icon'] ?? 'file-text');
                $items .= '<a class="tb-corp-mega-item" href="' . $url . '">'
                    . '<span class="tb-corp-mega-icon" aria-hidden="true">' . $icon . '</span>'
                    . '<span class="tb-corp-mega-copy">'
                    . '<span class="tb-corp-mega-label">' . $this->escape($label) . '</span>'
                    . ($desc !== '' ? '<span class="tb-corp-mega-desc">' . $this->escape($desc) . '</span>' : '')
                    . '</span></a>';
            }
            foreach ($cards as $card) {
                if (!is_array($card)) {
                    continue;
                }
                $label = trim($this->stringify($card['title'] ?? ''));
                if ($label === '') {
                    continue;
                }
                $url = $this->linkHref($card['url'] ?? '#', '#');
                $desc = trim($this->stringify($card['description'] ?? ''));
                $items .= '<a class="tb-corp-mega-item" href="' . $url . '">'
                    . '<span class="tb-corp-mega-icon" aria-hidden="true">' . $this->iconHtml('sparkles') . '</span>'
                    . '<span class="tb-corp-mega-copy">'
                    . '<span class="tb-corp-mega-label">' . $this->escape($label) . '</span>'
                    . ($desc !== '' ? '<span class="tb-corp-mega-desc">' . $this->escape($desc) . '</span>' : '')
                    . '</span></a>';
            }
            if ($items === '') {
                continue;
            }
            $title = trim($this->stringify($col['title'] ?? ''));
            $cols .= '<div class="tb-corp-mega-col">'
                . ($title !== '' ? '<div class="tb-corp-mega-col-title">' . $this->escape($title) . '</div>' : '')
                . '<div class="tb-corp-mega-items">' . $items . '</div>'
                . '</div>';
            $count++;
        }
        $bannerImg = $this->escapeUrl($this->mediaSrc($link['mega_banner_image'] ?? ''), '');
        $bannerText = trim($this->stringify($link['mega_banner_text'] ?? ''));
        $bannerUrl = $this->linkHref($link['mega_banner_url'] ?? '#', '#');
        $bannerCta = trim($this->stringify($link['mega_banner_cta'] ?? ''));
        if ($bannerImg !== '' || $bannerText !== '') {
            $imgSrc = $bannerImg !== '' ? $bannerImg : '/images/storefront-v1/laptop-featured.avif';
            $cols .= '<div class="tb-corp-mega-col tb-corp-mega-col--banner">'
                . '<a class="tb-corp-mega-item" href="' . $bannerUrl . '" style="display:block;padding:10px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">'
                . '<img src="' . $imgSrc . '" alt="' . $this->escapeAttr($bannerText) . '" style="width:100%;height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;">'
                . ($bannerText !== '' ? '<span class="tb-corp-mega-label" style="display:block;font-weight:700;">' . $this->escape($bannerText) . '</span>' : '')
                . ($bannerCta !== '' ? '<span class="tb-corp-mega-desc" style="display:block;margin-top:4px;color:#1d4ed8;">' . $this->escape($bannerCta) . '</span>' : '')
                . '</a></div>';
            $count++;
        }
        if ($cols === '') {
            return '';
        }
        $megaHeader = '';
        $megaTitle = trim($this->stringify($link['mega_title'] ?? ''));
        $megaSub = trim($this->stringify($link['mega_subtitle'] ?? ''));
        if ($megaTitle !== '' || $megaSub !== '') {
            $megaHeader = '<div class="tb-corp-mega-head" style="margin-bottom:10px;padding-bottom:8px;border-bottom:1px solid #e2e8f0;">'
                . ($megaTitle !== '' ? '<div style="font-size:13px;font-weight:700;color:#0f172a;">' . $this->escape($megaTitle) . '</div>' : '')
                . ($megaSub !== '' ? '<div style="font-size:11.5px;color:#64748b;margin-top:2px;">' . $this->escape($megaSub) . '</div>' : '')
                . '</div>';
        }
        return '<div id="' . $this->escapeAttr($idBase) . '" class="tb-corp-mega" role="menu">' . $megaHeader . '<div class="tb-corp-mega-inner tb-corp-mega-inner--cols-' . max(1, min(4, $count)) . '">' . $cols . '</div></div>';
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $runtime
     * @param  list<array<string, mixed>>  $navLinks
     */
    private function renderDrawer(
        array $props,
        array $runtime,
        array $navLinks,
        string $rootId,
        string $menuLabel,
        string $loginLabel,
        string $loginUrl,
        string $supportTitle,
        string $supportPhone,
        string $supportText,
        string $searchScope = 'all',
    ): string {
        $escRoot = $this->escapeAttr($rootId);
        $items = '';
        foreach ($navLinks as $link) {
            if (!is_array($link)) {
                continue;
            }
            $label = trim($this->stringify($link['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $url = $this->linkHref($link['url'] ?? '#', '#');
            $megaCols = is_array($link['mega_columns'] ?? null) ? $link['mega_columns'] : [];
            $hasMega = $this->flag($link['has_mega'] ?? false) && $megaCols !== [];
            $active = $this->flag($link['active'] ?? false) ? ' is-active' : '';
            if ($hasMega) {
                $sub = '';
                foreach ($megaCols as $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    foreach ((is_array($col['links'] ?? null) ? $col['links'] : (is_array($col['items'] ?? null) ? $col['items'] : [])) as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $l = trim($this->stringify($item['label'] ?? ''));
                        if ($l === '') {
                            continue;
                        }
                        $u = $this->linkHref($item['url'] ?? '#', '#');
                        $sub .= '<a class="tb-corp-drawer-sublink" href="' . $u . '">' . $this->escape($l) . '</a>';
                    }
                }
                $items .= '<div class="tb-corp-drawer-group' . $active . '">'
                    . '<button type="button" class="tb-corp-drawer-acc-toggle" aria-expanded="false"><span>' . $this->escape($label) . '</span><svg class="tb-corp-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>'
                    . '<div class="tb-corp-drawer-sub">' . $sub . '</div>'
                    . '</div>';
            } else {
                $items .= '<a class="tb-corp-drawer-link' . $active . '" href="' . $url . '">' . $this->escape($label) . '</a>';
            }
        }

        $ctaText = trim($this->stringify($props['cta_text'] ?? ''));
        $ctaUrl = $this->linkHref($props['cta_url'] ?? '#', '#');
        $cta = ($this->flag($props['drawer_show_ctas'] ?? true) && $ctaText !== '') ? '<a class="tb-corp-drawer-cta" href="' . $ctaUrl . '">' . $this->escape($ctaText) . '</a>' : '';
        $login = $loginLabel !== '' ? '<a class="tb-corp-drawer-login" href="' . $loginUrl . '">' . $this->escape($loginLabel) . '</a>' : '';
        $phoneHref = $supportPhone !== '' ? 'tel:' . $this->corporatePhoneNumber($supportPhone) : '#';
        $drawerLogo = '';
        if ($this->flag($props['drawer_show_logo'] ?? true)) {
            $brandName = trim($this->stringify($props['logo_text'] ?? ''));
            if ($brandName === '') {
                $brandName = trim($this->stringify($props['brand_name'] ?? 'پارس نوین'));
            }
            $brandTagline = trim($this->stringify($props['logo_tagline'] ?? ''));
            $brandMark = trim($this->stringify($props['logo_badge_symbol'] ?? 'پ')) ?: 'پ';
            $drawerImg = $this->escapeUrl($this->mediaSrc($props['mobile_logo'] ?? ''), '');
            if ($drawerImg === '') {
                $drawerImg = $this->escapeUrl($this->mediaSrc($props['logo_mobile_image'] ?? ''), '');
            }
            if ($drawerImg === '') {
                $drawerImg = $this->escapeUrl($this->mediaSrc($props['logo_image'] ?? ''), '');
            }
            if ($drawerImg === '') {
                $drawerImg = $this->escapeUrl($this->mediaSrc($props['logo_url_image'] ?? ''), '');
            }
            $drawerMarkHtml = $drawerImg !== ''
                ? '<img class="tb-corp-brand-img" style="height:36px;width:auto" src="' . $drawerImg . '" alt="' . $this->escapeAttr($brandName) . '" loading="lazy" decoding="async">'
                : '<span class="tb-corp-brand-mark">' . $this->escape($brandMark) . '</span>';
            $drawerLogo = '<a class="tb-corp-drawer-brand" href="' . $this->linkHref($props['logo_url'] ?? '/', '/') . '">' . $drawerMarkHtml . '<span class="tb-corp-brand-text"><span class="tb-corp-brand-name">' . $this->escape($brandName) . '</span>' . ($brandTagline !== '' ? '<span class="tb-corp-brand-tagline">' . $this->escape($brandTagline) . '</span>' : '') . '</span></a>';
        }
        $drawerSearch = '';
        if ($this->flag($props['drawer_show_search'] ?? false) && $this->flag($props['show_search'] ?? true)) {
            [$drawerSearchAttrs, $drawerSearchHiddenInputs, $drawerSearchParam] = $this->searchFormAttributes($runtime, $searchScope);
            $drawerSearch = '<form class="tb-corp-drawer-search"' . $drawerSearchAttrs . '>' . $drawerSearchHiddenInputs
                . '<input type="search" name="' . $this->escapeAttr($drawerSearchParam) . '" placeholder="' . $this->escapeAttr($props['search_placeholder'] ?? 'جستجو...') . '"><button type="submit" aria-label="جستجو">' . $this->iconHtml('search') . '</button></form>';
        }
        $drawerSocial = '';
        $drawerSocialLinks = is_array($props['social_links'] ?? null) ? $props['social_links'] : [];
        if ($this->flag($props['drawer_show_social'] ?? false) && $drawerSocialLinks !== []) {
            $drawerSocial = $this->socialIconsHtml($drawerSocialLinks, $rootId . '-corp-drawer', 'drawer');
        }
        $side = in_array($props['drawer_side'] ?? 'start', ['end', 'left'], true) ? 'left' : 'right';
        $width = $props['drawer_width'] ?? $props['mobile_drawer_width'] ?? 340;
        $width = is_numeric($width) ? max(240, min(600, (int) $width)) : 340;
        $drawerPanelStyle = '--tb-corp-drawer-width:' . $width . 'px;';
        if (trim($this->stringify($props['drawer_bg'] ?? '')) !== '') {
            $drawerPanelStyle .= '--tb-corp-drawer-bg:' . $this->cssColor($props['drawer_bg'], '#ffffff') . ';';
        }
        if (trim($this->stringify($props['drawer_text'] ?? '')) !== '') {
            $drawerPanelStyle .= '--tb-corp-drawer-text:' . $this->cssColor($props['drawer_text'], '#16233f') . ';';
        }

        return '<div class="tb-corp-drawer" id="' . $escRoot . '-drawer" aria-hidden="true">'
            . '<div class="tb-corp-drawer-overlay" data-tb-corp-drawer-close></div>'
            . '<aside class="tb-corp-drawer-panel tb-corp-drawer-panel--' . $side . '" style="' . $this->escapeAttr($drawerPanelStyle) . '" role="dialog" aria-modal="true" aria-label="' . $this->escapeAttr($menuLabel) . '">'
            . '<div class="tb-corp-drawer-head">' . $drawerLogo . '<button type="button" class="tb-corp-drawer-close" data-tb-corp-drawer-close aria-label="بستن">×</button></div>'
            . $drawerSearch
            . '<div class="tb-corp-drawer-body">' . $items . '</div>'
            . '<div class="tb-corp-drawer-foot">'
            . $cta
            . $login
            . $drawerSocial
            . '<div class="tb-corp-drawer-support">'
            . '<div class="tb-corp-drawer-support-title">' . $this->escape($supportTitle) . '</div>'
            . ($supportPhone !== '' ? '<a class="tb-corp-drawer-support-phone" href="' . $this->escapeAttr($phoneHref) . '" dir="ltr">' . $this->escape($supportPhone) . '</a>' : '')
            . ($supportText !== '' ? '<div class="tb-corp-drawer-support-text">' . $this->escape($supportText) . '</div>' : '')
            . '</div></div>'
            . '</aside></div>';
    }

    /**
     * Build search form attributes strictly from trusted host runtime context.
     *
     * @param  array<string, mixed>  $runtime
     * @return array{0: string, 1: string, 2: string}
     */
    private function searchFormAttributes(array $runtime, string $scope): array
    {
        $routes = is_array($runtime['search_routes'] ?? null) ? $runtime['search_routes'] : [];
        if ($routes !== []) {
            $resolvedScope = isset($routes[$scope]) ? $scope : (isset($routes['all']) ? 'all' : (string) array_key_first($routes));
            $primary = is_array($routes[$resolvedScope] ?? null) ? $routes[$resolvedScope] : null;
            $action = is_array($primary) ? $this->escapeUrl(trim($this->stringify($primary['action'] ?? '')), '') : '';
            if ($action !== '') {
                $suggest = trim($this->stringify($runtime['search_suggest'] ?? ''));
                $attrs = ' method="get" action="' . $this->escapeAttr($action) . '"'
                    . ' data-tb-search="' . $this->escapeAttr(json_encode($routes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"'
                    . ' data-tb-scope="' . $this->escapeAttr($resolvedScope) . '"'
                    . ($suggest !== '' && HtmlSanitizer::isValidUrl($suggest) ? ' data-tb-suggest="' . $this->escapeAttr($suggest) . '"' : '');
                $hidden = '';
                foreach ((array) ($primary['params'] ?? []) as $k => $v) {
                    if (is_string($k) && is_scalar($v)) {
                        $hidden .= '<input type="hidden" name="' . $this->escapeAttr($k) . '" value="' . $this->escapeAttr((string) $v) . '">';
                    }
                }
                $param = trim($this->stringify($primary['param'] ?? 'q')) ?: 'q';

                return [$attrs, $hidden, $param];
            }
        }

        $action = $this->escapeUrl(trim($this->stringify($runtime['search_action'] ?? '')), '');
        if ($action === '') {
            return [' action="#" onsubmit="event.preventDefault();"', '', 'q'];
        }
        $param = trim($this->stringify($runtime['search_param'] ?? 'q')) ?: 'q';
        $attrs = ' method="get" action="' . $this->escapeAttr($action) . '" data-tb-scope="' . $this->escapeAttr($scope) . '"';
        $hidden = '';
        foreach ((array) ($runtime['search_params'] ?? []) as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $hidden .= '<input type="hidden" name="' . $this->escapeAttr($k) . '" value="' . $this->escapeAttr((string) $v) . '">';
            }
        }

        return [$attrs, $hidden, $param];
    }

    /**
     * Render cart trigger strictly from trusted host runtime context.
     *
     * Never reads cart endpoints from customer props. Emits a single valid
     * aria-label="سبد خرید" and preserves data-tb-cart-open, tb-cart-badge,
     * and cart_assets when valid host endpoints are present.
     *
     * @param  array<string, mixed>  $runtime
     */
    private function renderCartTrigger(array $runtime, string &$cartAssetScript): string
    {
        $inner = $this->iconHtml('cart');
        $cart = $runtime['cart'] ?? null;
        if (!is_array($cart)) {
            return '<a href="/cart" class="tb-corp-action tb-corp-cart" data-tb-header-element="cart" aria-label="سبد خرید">' . $inner . '</a>';
        }

        $validated = [];
        foreach (['page', 'mini', 'add', 'remove'] as $key) {
            $url = is_string($cart[$key] ?? null) ? trim($cart[$key]) : '';
            if ($url === '' || !HtmlSanitizer::isValidUrl($url)) {
                return '<a href="/cart" class="tb-corp-action tb-corp-cart" data-tb-header-element="cart" aria-label="سبد خرید">' . $inner . '</a>';
            }
            $validated[$key] = $url;
        }
        $update = is_string($cart['update'] ?? null) ? trim($cart['update']) : '';
        if ($update !== '' && HtmlSanitizer::isValidUrl($update)) {
            $validated['update'] = $update;
        }

        $count = max(0, (int) ($cart['count'] ?? 0));
        $countLabel = ($runtime['digits'] ?? null) === 'latin' ? (string) $count : PersianNumber::localize((string) $count);
        $badge = '<span class="tb-cart-badge" data-tb-cart-count' . ($count > 0 ? '' : ' hidden') . '>' . $countLabel . '</span>';
        $activeClass = $count > 0 ? ' is-cart-active' : '';
        if ($cartAssetScript === '' && is_string($runtime['cart_assets'] ?? null) && $runtime['cart_assets'] !== '') {
            $cartAssetScript = $runtime['cart_assets'];
        }

        return '<a href="' . $this->escapeAttr($validated['page']) . '" class="tb-corp-action tb-corp-cart tb-cart-trigger' . $activeClass . '" data-tb-header-element="cart" data-tb-cart-open'
            . ' data-tb-cart="' . $this->escapeAttr(json_encode($validated, JSON_UNESCAPED_SLASHES)) . '"'
            . ' aria-haspopup="dialog" aria-label="سبد خرید">' . $inner . $badge . '</a>';
    }

    private function renderDarkModeToggle(string $parentId, string $instance = 'desktop'): string
    {
        $toggleId = "tb-{$parentId}-theme-toggle-{$instance}";
        $darkSvg = IconLibrary::svg('moon') ?: '';

        return "<button type=\"button\" id=\"{$toggleId}\" class=\"tb-theme-toggle tb-nav-header-icon-link\" aria-label=\"تغییر به حالت شب\">"
            . '<span class="tb-theme-toggle-icon" aria-hidden="true">' . $darkSvg . '</span>'
            . '</button>';
    }

    /**
     * @param  list<mixed>  $links
     */
    private function socialIconsHtml(array $links, string $id, string $slot = 'social'): string
    {
        $items = '';
        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }
            $url = $this->linkHref($link['url'] ?? '', '');
            if ($url === '') {
                continue;
            }
            $chosen = (string) ($link['network'] ?? '');
            $network = SocialNetworks::has($chosen) ? $chosen : SocialNetworks::detect(trim($this->stringify($link['url'] ?? '')));
            $label = trim($this->stringify($link['label'] ?? ''));
            $name = $label !== '' ? $label : ($network !== null ? SocialNetworks::label($network) : '');
            if ($network === null && $name === '') {
                continue;
            }
            $inner = $network !== null ? SocialNetworks::svg($network) : $this->escape($name);
            $external = $network === null || SocialNetworks::opensExternally($network) ? ' target="_blank" rel="noopener noreferrer"' : '';
            $customColor = trim($this->stringify($link['custom_color'] ?? ''));
            $customStyle = '';
            $customClass = '';
            if ($customColor !== '') {
                $safeColor = $this->escapeAttr($customColor);
                $customStyle = " style=\"--tb-social-custom-color: {$safeColor}; background-color: {$safeColor} !important; color: #fff !important;\"";
                $customClass = ' tb-social-icon--custom';
            }
            $items .= "<a href=\"{$url}\" class=\"tb-social-icon" . ($network === null ? ' tb-social-icon--text' : " tb-social-icon--{$network}") . "{$customClass}\"{$customStyle}{$external} aria-label=\"" . $this->escapeAttr($name) . "\" title=\"" . $this->escapeAttr($name) . "\">{$inner}</a>";
        }

        return $items === '' ? '' : "<div id=\"tb-{$id}\" class=\"tb-social-icons tb-social-icons--svg\" data-widget-slot=\"" . $this->escapeAttr($slot) . "\">{$items}</div>";
    }

    /**
     * @param  array<string, mixed>  $rawProps
     */
    private function resolveRootId(array $rawProps): string
    {
        $candidate = trim($this->stringify($rawProps['_root_id'] ?? $rawProps['root_id'] ?? ''));
        if ($candidate !== '') {
            return $candidate;
        }
        $blockId = trim($this->stringify($rawProps['_block_id'] ?? $rawProps['id'] ?? ''));
        if ($blockId !== '') {
            $safe = preg_replace('/[^A-Za-z0-9_\-:.]/', '_', $blockId);
            return 'tb-' . (is_string($safe) && $safe !== '' ? $safe : 'nav_header');
        }

        return 'tb-nav_header';
    }

    private function corporatePhoneNumber(string $phone): string
    {
        $digits = strtr($phone, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $digits = preg_replace('/[^\d+]/', '', $digits) ?: '';
        if (str_starts_with($digits, '0')) {
            return '+98' . substr($digits, 1);
        }
        if (preg_match('/^98\d+$/', $digits) === 1) {
            return '+' . $digits;
        }

        return $digits !== '' ? $digits : $phone;
    }

    private function escape(mixed $value): string
    {
        return htmlspecialchars($this->stringify($value), ENT_QUOTES, 'UTF-8');
    }

    private function escapeAttr(mixed $value): string
    {
        return htmlspecialchars($this->stringify($value), ENT_QUOTES, 'UTF-8');
    }

    private function escapeUrl(string $url, string $fallback = '#'): string
    {
        return HtmlSanitizer::escapeUrl($url, $fallback);
    }

    private function linkHref(mixed $value, string $fallback = '#'): string
    {
        if (is_array($value)) {
            $value = $value['url'] ?? '';
        }

        return $this->escapeUrl(is_string($value) ? $value : '', $fallback);
    }

    private function mediaSrc(mixed $value): string
    {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            foreach (['url', 'href', 'src', 'path', 'image', 'media_url', 'public_url'] as $key) {
                if (isset($value[$key]) && is_scalar($value[$key]) && trim((string) $value[$key]) !== '') {
                    return trim((string) $value[$key]);
                }
            }
            return '';
        }

        return trim($this->stringify($value));
    }

    private function cssColor(mixed $value, string $fallback): string
    {
        if (!is_string($value)) {
            return $fallback;
        }
        $color = trim($value);

        return $color !== '' && HtmlSanitizer::isCssColor($color) ? $color : $fallback;
    }

    private function iconHtml(mixed $value): string
    {
        if (is_string($value)) {
            $val = trim($value);
            if ($val === 'plus-circle') {
                $val = 'plus';
            }
            if ($val === '') {
                return '';
            }
            if (IconLibrary::has($val)) {
                return IconLibrary::svg($val);
            }
            if (preg_match('/\bfa[srbld]?\s+fa-[\w-]+|\bfa-[\w-]+/', $val)) {
                $iconClass = $this->escapeAttr($val);
                if (str_contains($val, 'fa-sun')) {
                    return '<i class="' . $iconClass . '" aria-hidden="true">' . str_replace('class="tb-icon-svg ', 'class="tb-icon-svg tb-fa-sun-svg ', $this->iconHtml('sun-solar')) . '</i>';
                }
                return '<i class="' . $iconClass . '" aria-hidden="true"></i>';
            }
        }

        return IconLibrary::has($value) ? IconLibrary::svg((string) $value) : $this->escape($value);
    }

    private function flag(mixed $value): bool
    {
        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    private function stringify(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_scalar($value) || $value === null) {
            return (string) $value;
        }

        return '';
    }
}
