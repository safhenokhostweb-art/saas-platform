<?php

namespace App\Services\AssetProvisioning;

use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionAdapter;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionBinding;
use SaaSPlatform\ThemeRuntime\Import\ImportIr;

/**
 * Hydrates the canonical header (and its independent mobile bottom bar)
 * from Import IR bindings, or composes the full-fidelity variant.
 */
class HeaderRegionAdapter implements RegionAdapter
{
    public function __construct(
        private readonly FidelityPayloadMapper $mapper = new FidelityPayloadMapper(),
    ) {}

    public function kind(): string
    {
        return 'header';
    }

    public function region(): string
    {
        return 'top_header';
    }

    public function supportsKind(string $kind): bool
    {
        return in_array($kind, ['header', 'nav_header'], true);
    }

    public function adapt(ImportIr $ir, ImportContext $context): RegionBinding
    {
        $binding = is_array($ir->bindings['header'] ?? null) ? $ir->bindings['header'] : [];

        return $context->isFullFidelity()
            ? $this->adaptFullFidelity($ir, $context, $binding)
            : $this->adaptCanonical($ir, $context, $binding);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $partStatus
     * @return array<string, mixed>
     */
    private function withPartStatus(array $meta, array $partStatus): array
    {
        $meta['part_status'] = $partStatus;

        return $meta;
    }

    /** @param array<string, mixed> $binding */
    private function adaptCanonical(ImportIr $ir, ImportContext $context, array $binding): RegionBinding
    {
        $isCorporateHeader = (bool) ($binding['is_corporate_header'] ?? false);
        $skin = (string) ($binding['skin'] ?? 'default');
        $baseDefaults = SharedHeaderSchema::fullDefaultProps($skin);
        unset($baseDefaults['_preset_slug']);

        $partStatus = is_array($binding['part_status'] ?? null) ? $binding['part_status'] : [];
        $warnings = is_array($binding['warnings'] ?? null) ? $binding['warnings'] : [];
        $mbbResult = is_array($binding['mbb_result'] ?? null) ? $binding['mbb_result'] : [];
        $mbbProps = is_array($mbbResult['props'] ?? null) ? $mbbResult['props'] : [];

        if (! empty($binding['use_top_base_fallback'])) {
            $props = array_replace($baseDefaults, SharedHeaderSchema::topHeaderBaseDefaults('default'));
            $props['header_skin'] = 'default';
            $props['custom_css'] = '';
            foreach ($mbbProps as $mbbKey => $mbbVal) {
                $props[$mbbKey] = $mbbVal;
            }

            return RegionBinding::make(
                $this->region(),
                'nav_header',
                'hdr_html_' . substr(md5($ir->fidelity->html), 0, 8),
                $props,
                $partStatus,
                $warnings,
                $this->withPartStatus($this->mapper->canonicalMeta($ir), $partStatus),
            );
        }

        $resolved = is_array($binding['resolved'] ?? null) ? $binding['resolved'] : [];
        $features = is_array($ir->structure['features'] ?? null) ? $ir->structure['features'] : [];
        $brand = is_array($binding['brand'] ?? null) ? $binding['brand'] : [];
        $topbar = is_array($binding['topbar'] ?? null) ? $binding['topbar'] : [];
        $search = is_array($binding['search'] ?? null) ? $binding['search'] : [];
        $buttons = is_array($binding['buttons'] ?? null) ? $binding['buttons'] : [];
        $navLinks = is_array($binding['nav_links'] ?? null) ? $binding['nav_links'] : [];
        foreach ($navLinks as &$nl) {
            if (! is_array($nl)) {
                continue;
            }
            $nl['has_mega'] = ! empty($nl['has_mega']) || ! empty($nl['mega_enabled']) || (! empty($nl['mega_columns']) && is_array($nl['mega_columns']));
            if (! is_array($nl['mega_columns'] ?? null)) {
                $nl['mega_columns'] = [];
            }
            if ($nl['has_mega'] && empty($nl['mega_title']) && ! empty($nl['mega_columns'][0]['title'])) {
                $nl['mega_title'] = (string) $nl['mega_columns'][0]['title'];
            }
            if ($nl['has_mega'] && trim((string) ($nl['mega_banner_image'] ?? '')) === '') {
                $nl['mega_banner_image'] = '/images/storefront-v1/laptop-featured.avif';
            }
        }
        unset($nl);
        $megaCount = (int) ($binding['mega_count'] ?? 0);
        $megaStyle = is_array($binding['mega_style'] ?? null) ? $binding['mega_style'] : [];

        $props = array_replace($baseDefaults, [
            'header_skin' => $skin,
            'direction' => (string) ($binding['direction'] ?? 'rtl'),
            'bg_color' => $resolved['bg_color'],
            'text_color' => $resolved['text_color'],
            'ink_color' => $resolved['text_color'],
            'border_bottom_width' => $resolved['border_bottom_width'],
            'border_bottom_color' => $resolved['border_bottom_color'],
            'min_height' => $resolved['min_height'],
            'header_radius' => $resolved['header_radius'],
            'header_shadow' => $resolved['header_shadow'],
            'backdrop_blur' => $resolved['backdrop_blur'],
            'glass_bg_opacity' => $resolved['glass_bg_opacity'],
            'glass_floating_top' => $resolved['glass_floating_top'],
            'content_width' => $resolved['content_width'],
            'content_max_width' => $resolved['content_max_width'],
            'sticky' => $resolved['sticky'],
            'shrink_on_scroll' => $resolved['shrink_on_scroll'],
            'sticky_shrink' => $resolved['sticky_shrink'],
            'shrink_height' => $resolved['shrink_height'],
            'shrink_logo_scale' => $resolved['shrink_logo_scale'],
            'scrolled_bg_color' => $resolved['scrolled_bg_color'],
            'scrolled_box_shadow' => $resolved['scrolled_box_shadow'],
            'transition_duration' => $resolved['transition_duration'],
            'transition_easing' => $resolved['transition_easing'],
            'scroll_progress_enabled' => $resolved['scroll_progress_enabled'],
            'scroll_progress_color' => $resolved['scroll_progress_color'],
            'menu_source' => 'custom_links',
            'nav_links' => $navLinks,
            'menu_align' => (string) ($binding['menu_align'] ?? 'start'),
            'menu_gap' => $resolved['menu_gap'],
            'menu_color' => $resolved['menu_color'],
            'menu_color_hover' => $resolved['menu_color_hover'],
            'menu_color_active' => $resolved['menu_color_active'],
            'menu_bg_active' => $resolved['menu_bg_active'],
            'pointer' => $resolved['pointer'],
            'menu_item_radius' => $resolved['menu_item_radius'],
            // Brand: zero-overwrite! Empty strings stay empty.
            'logo_text' => $brand['logo_text'] ?? '',
            'brand_name' => $brand['logo_text'] ?? '',
            'logo_alt' => ($brand['logo_text'] ?? '') !== '' ? ($brand['logo_text'] ?? '') : ($brand['logo_alt'] ?? ''),
            'logo_url' => $brand['logo_url'] ?? '/',
            'logo_image' => $brand['logo_image'] ?? '',
            'mobile_logo' => $brand['mobile_logo'] ?? ($brand['logo_mobile_image'] ?? ''),
            'logo_svg' => $brand['logo_svg'] ?? '',
            'logo_tagline' => $brand['tagline'] ?? '',
            'logo_badge_symbol' => '',
            'logo_badge_bg' => $brand['badge_bg'] ?? '',
            'logo_badge_color' => $brand['badge_color'] ?? '',
            'logo_badge_radius' => $brand['badge_radius'] ?? 8,
            'logo_badge_size' => $brand['badge_size'] ?? 32,
            // Topbar
            'topbar_enable' => (bool) ($topbar['enabled'] ?? false),
            'topbar_text' => (string) ($topbar['text'] ?? ''),
            // Search & Dark toggle
            'show_search' => (bool) ($search['enabled'] ?? false),
            'search_mode' => (string) ($search['mode'] ?? 'input'),
            'search_placeholder' => (string) ($search['placeholder'] ?? ''),
            'show_dark_toggle' => (bool) ($binding['dark_toggle'] ?? false),
            // CTAs: zero-overwrite! Empty when absent, full colors when present.
            'cta_text' => '',
            'cta_url' => '',
            'ctaLabel' => '',
            'ctaUrl' => '',
            'cta_style' => 'primary',
            'cta_bg_color' => '',
            'cta_text_color' => '',
            'cta_hover_bg_color' => '',
            'cta_color_start' => '',
            'cta_color_end' => '',
            'social_links' => [],
            'social_style' => 'mono',
            'cta2_text' => '',
            'cta2_url' => '',
            'cta2_style' => 'outline',
            'cta2_bg_color' => '',
            'cta2_text_color' => '',
            'cta2_border_color' => '',
            'cta2_hover_bg_color' => '',
            // Isolation
            'custom_class' => (string) ($binding['custom_class'] ?? ''),
            'custom_css' => (string) ($binding['custom_css'] ?? ''),
        ]);

        if ($isCorporateHeader) {
            $props['_preset_slug'] = 'header-corporate-v1';
        }

        // Populate CTA1 (primary / solid filled button) & CTA2 (secondary / outline button)
        $primary = null;
        $secondary = null;
        if (count($buttons) === 1) {
            $primary = $buttons[0];
        } elseif ($buttons !== []) {
            $solidButtons = array_values(array_filter($buttons, static fn (array $b): bool => (bool) $b['is_solid']));
            $nonSolidButtons = array_values(array_filter($buttons, static fn (array $b): bool => ! $b['is_solid']));
            $primary = $solidButtons[0] ?? ($nonSolidButtons[0] ?? null);
            $secondary = $solidButtons !== []
                ? ($nonSolidButtons[0] ?? ($solidButtons[1] ?? null))
                : ($nonSolidButtons[1] ?? null);
        }

        if ($primary !== null) {
            $props['cta_text'] = $primary['text'];
            $props['cta_url'] = $primary['url'];
            $props['ctaLabel'] = $primary['text'];
            $props['ctaUrl'] = $primary['url'];
            $props['cta_style'] = $primary['style'];
            if ($primary['bg_color'] !== '') {
                $props['cta_bg_color'] = $primary['bg_color'];
                $props['cta_color_start'] = $primary['bg_color'];
                $props['cta_color_end'] = $primary['bg_color'];
            }
            if ($primary['text_color'] !== '') {
                $props['cta_text_color'] = $primary['text_color'];
            }
            if ($primary['hover_bg_color'] !== '') {
                $props['cta_hover_bg_color'] = $primary['hover_bg_color'];
            }
            if ($primary['hover_text_color'] !== '') {
                $props['cta_hover_text_color'] = $primary['hover_text_color'];
            }
            if ($primary['border_color'] !== '') {
                $props['cta_border_color'] = $primary['border_color'];
            }
            if ($primary['radius'] !== null) {
                $props['cta_radius'] = max(0, min(40, $primary['radius']));
            }
            if ($primary['border_width'] !== null) {
                $props['cta_border_width'] = max(0, min(8, $primary['border_width']));
            }
            if ($primary['padding_inline'] !== null) {
                $props['cta_padding_x'] = max(0, min(80, $primary['padding_inline']));
            }
            if ($primary['padding_block'] !== null) {
                $props['cta_padding_y'] = max(0, min(60, $primary['padding_block']));
            }
            foreach ([
                'margin_top' => 'cta_margin_top',
                'margin_bottom' => 'cta_margin_bottom',
                'margin_start' => 'cta_margin_start',
                'margin_end' => 'cta_margin_end',
            ] as $source => $target) {
                if ($primary[$source] !== null) {
                    $props[$target] = max(0, min(60, $primary[$source]));
                }
            }
        }

        if ($secondary !== null) {
            $props['cta2_text'] = $secondary['text'];
            $props['cta2_url'] = $secondary['url'];
            $props['cta2_style'] = $secondary['style'] === 'gradient' ? 'primary' : $secondary['style'];
            $props['cta2_bg_color'] = $secondary['bg_color'];
            $props['cta2_text_color'] = $secondary['text_color'];
            $props['cta2_border_color'] = $secondary['border_color'];
            $props['cta2_hover_bg_color'] = $secondary['hover_bg_color'];
        }

        if ($megaCount > 0) {
            $props['mega_layout'] = 'mega-columns';
            foreach ($megaStyle as $mk => $mv) {
                if ($mv !== null && $mv !== '') {
                    $props[$mk] = $mv;
                }
            }
        }

        foreach ($mbbProps as $mbbKey => $mbbVal) {
            $props[$mbbKey] = $mbbVal;
        }

        return RegionBinding::make(
            $this->region(),
            'nav_header',
            'hdr_html_' . substr(md5($ir->fidelity->html), 0, 8),
            $props,
            $partStatus,
            $warnings,
            $this->withPartStatus($this->mapper->canonicalMeta($ir), $partStatus),
        );
    }

    /** @param array<string, mixed> $binding */
    private function adaptFullFidelity(ImportIr $ir, ImportContext $context, array $binding): RegionBinding
    {
        $props = SharedHeaderSchema::fullDefaultProps('default');
        // Clear opaque default style overrides so custom_css controls 100% of
        // the imported look until the user explicitly overrides a Style control.
        foreach (['bg_color', 'text_color', 'menu_color', 'menu_color_hover', 'menu_color_active', 'cta_bg_color', 'cta_text_color', 'topbar_bg', 'topbar_color'] as $clrKey) {
            $props[$clrKey] = '';
        }
        foreach (['min_height', 'header_radius', 'backdrop_blur', 'border_bottom_width', 'logo_badge_radius', 'logo_badge_size'] as $numKey) {
            $props[$numKey] = '';
        }
        $props['header_shadow'] = '';
        $props['sticky'] = false;
        $brand = is_array($binding['brand'] ?? null) ? $binding['brand'] : [];
        if (! empty($brand['logo_text'])) {
            $props['logo_text'] = $brand['logo_text'];
        }
        if (! empty($brand['logo_url'])) {
            $props['logo_url'] = $brand['logo_url'];
        }
        $brandImage = trim((string) ($brand['logo_image'] ?? ''));
        if ($brandImage !== '') {
            $props['logo_image'] = $brandImage;
        }
        $brandAlt = trim((string) ($brand['logo_alt'] ?? ''));
        if ($brandAlt !== '') {
            $props['logo_alt'] = $brandAlt;
        }
        $brandMobile = trim((string) ($brand['mobile_logo'] ?? ($brand['logo_mobile_image'] ?? '')));
        if ($brandMobile !== '') {
            $props['mobile_logo'] = $brandMobile;
        }
        $buttons = is_array($binding['buttons'] ?? null) ? $binding['buttons'] : [];
        $primary = is_array($buttons['primary'] ?? null) ? $buttons['primary'] : null;
        if ($primary === null && preg_match('/<a\b[^>]*class="[^"]*(?:cta|btn)[^"]*"[^>]*href="([^"]*)"[^>]*>\s*([^<]+?)\s*<\/a>/iu', (string) $ir->fidelity->html, $cm)) {
            $primary = ['url' => $cm[1], 'text' => trim($cm[2])];
        }
        if ($primary !== null) {
            if (! empty($primary['text'])) {
                $props['cta_text'] = (string) $primary['text'];
                $props['ctaLabel'] = (string) $primary['text'];
            }
            if (! empty($primary['url'])) {
                $props['cta_url'] = (string) $primary['url'];
                $props['ctaUrl'] = (string) $primary['url'];
            }
        }
        $topbar = is_array($binding['topbar'] ?? null) ? $binding['topbar'] : [];
        $topbarPhone = (string) ($topbar['phone'] ?? '');
        if ($topbarPhone === '' && preg_match('/\b(0\d{2,3}[-\s]?\d{6,8})\b/u', (string) $ir->fidelity->html, $pm)) {
            $topbarPhone = $pm[1];
        }
        if ($topbarPhone !== '') {
            $props['topbar_phone'] = $topbarPhone;
        }
        if (! empty($topbar['email'])) {
            $props['topbar_email'] = (string) $topbar['email'];
        }
        if (! empty($topbar['text'])) {
            $props['topbar_text'] = (string) $topbar['text'];
        }
        if (! empty($topbar['address'])) {
            $props['topbar_address'] = (string) $topbar['address'];
        }
        if (! empty($topbar['enabled']) || $topbarPhone !== '' || ! empty($topbar['email']) || ! empty($topbar['text']) || ! empty($topbar['address'])) {
            $props['topbar_enable'] = true;
        }
        $props['_ff_baseline'] = [
            'logo_text' => (string) ($brand['logo_text'] ?? ''),
            'logo_image' => $brandImage,
            'logo_alt' => $brandAlt,
            'mobile_logo' => $brandMobile,
            'cta_text' => (string) ($primary['text'] ?? ''),
            'cta_url' => (string) ($primary['url'] ?? ''),
            'topbar_phone' => $topbarPhone,
            'topbar_email' => (string) ($topbar['email'] ?? ''),
        ];
        $nav = is_array($binding['nav_links'] ?? null) ? $binding['nav_links'] : [];
        if ($nav !== []) {
            foreach ($nav as &$navItem) {
                if (! is_array($navItem)) {
                    continue;
                }
                $hasMega = ! empty($navItem['has_mega']) || ! empty($navItem['mega_enabled']) || (! empty($navItem['mega_columns']) && is_array($navItem['mega_columns']));
                $navItem['has_mega'] = $hasMega;
                $navItem['mega_enabled'] = $hasMega;
                if ($hasMega && empty($navItem['mega_banner_image'])) {
                    $navItem['mega_banner_image'] = '/images/storefront-v1/laptop-featured.avif';
                }
            }
            unset($navItem);
            $props['nav_links'] = $nav;
            $props['nav_source'] = 'custom_links';
            $props['_ff_baseline']['nav_links'] = array_values(array_map(
                static fn (array $item): array => [
                    'label' => trim((string) ($item['label'] ?? '')),
                    'url' => trim((string) ($item['url'] ?? '#')),
                ],
                array_filter($nav, 'is_array')
            ));
        }
        $mbbResult = is_array($binding['mbb_result'] ?? null) ? $binding['mbb_result'] : [];
        $mbbProps = is_array($mbbResult['props'] ?? null) ? $mbbResult['props'] : [];
        foreach ($mbbProps as $mbbKey => $mbbVal) {
            $props[$mbbKey] = $mbbVal;
        }
        $features = is_array($ir->structure['features'] ?? null) ? $ir->structure['features'] : [];
        $props['show_search'] = (bool) ($features['search'] ?? false) || ! empty($binding['dom_has_search']);
        $props['show_dark_toggle'] = (bool) ($features['dark_toggle'] ?? false) || ! empty($binding['dom_has_dark']);
        if (! empty($features['blur'])) {
            $props['backdrop_blur'] = (int) $features['blur'];
        }

        $props['direction'] = $this->mapper->direction($ir, $context);
        $fidelityProps = $this->mapper->fullFidelityProps($ir);
        foreach ($fidelityProps as $key => $value) {
            $props[$key] = $value;
        }

        $blockId = 'custom_' . substr(md5($fidelityProps['custom_html'] . $fidelityProps['custom_css']), 0, 10);
        $partStatus = ['top_header' => 'imported'];

        return RegionBinding::make(
            $this->region(),
            'nav_header',
            $blockId,
            $props,
            $partStatus,
            [],
            $this->withPartStatus($this->mapper->fullFidelityMeta($ir), $partStatus),
        );
    }
}
