<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Fidelity;

/**
 * Generic override engine for full-fidelity custom assets.
 *
 * Responsibilities (Phase 2):
 * - apply CSS variable overrides to ALL matching occurrences in scoped CSS
 * - apply slot/binding style/text/link overrides from props
 * - allow registered contributors to derive extra var/link/text overrides
 *   (e.g. Prism TV mappings moved out of BlockRenderer)
 */
final class FidelityOverrideEngine
{
    /** @var array<int, callable(array<string,mixed>):array<string,mixed>> */
    private static array $contributors = [];
    private static bool $defaultsRegistered = false;

    /**
     * @param callable(array<string,mixed>):array<string,mixed> $contributor
     */
    public static function registerContributor(callable $contributor): void
    {
        self::$contributors[] = $contributor;
    }

    public static function resetContributors(): void
    {
        self::$contributors = [];
        self::$defaultsRegistered = false;
    }

    private static function ensureDefaults(): void
    {
        if (self::$defaultsRegistered) {
            return;
        }
        self::$defaultsRegistered = true;
        self::registerContributor([self::class, 'prismTvContributor']);
        self::registerContributor([self::class, 'navHeaderBaseContributor']);
    }

    /**
     * Apply overrides to full-fidelity HTML/CSS.
     *
     * @param array<string,mixed> $props
     * @return array{0:string,1:string}
     */
    public function apply(string $html, string $css, array $props): array
    {
        self::ensureDefaults();
        $contrib = $this->collectContributorOverrides($props);

        $css = $this->applyCssVarOverrides($css, $props, $contrib['css_vars']);
        [$html] = $this->applyDomOverrides($html, $props, $contrib);

        return [$html, $css];
    }

    /**
     * @param array<string,mixed> $props
     * @return array{css_vars:array<int,array{name:string,value:string}>,links:array<int,array<string,mixed>>,texts:array<int,array<string,mixed>>,attrs:array<int,array<string,mixed>>,replacements:array<int,array<string,mixed>>,images:array<int,array<string,mixed>>}
     */
    private function collectContributorOverrides(array $props): array
    {
        $out = ['css_vars' => [], 'links' => [], 'texts' => [], 'attrs' => [], 'replacements' => [], 'images' => []];
        foreach (self::$contributors as $contributor) {
            $result = $contributor($props);
            if (! is_array($result)) {
                continue;
            }
            foreach (['css_vars', 'links', 'texts', 'attrs', 'replacements', 'images'] as $key) {
                if (! empty($result[$key]) && is_array($result[$key])) {
                    foreach ($result[$key] as $item) {
                        if (is_array($item)) {
                            $out[$key][] = $item;
                        }
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Bridge Base Header (nav_header) Content tab edits into full-fidelity HTML
     * when edited props diverge from the imported _ff_baseline snapshot.
     *
     * @param array<string,mixed> $props
     * @return array<string,mixed>
     */
    public static function navHeaderBaseContributor(array $props): array
    {
        $baseline = $props['_ff_baseline'] ?? null;
        if (! is_array($baseline) || $baseline === []) {
            return [];
        }

        $replacements = [];
        foreach (['logo_text', 'topbar_phone', 'topbar_email', 'topbar_address', 'phone'] as $key) {
            $old = trim((string) ($baseline[$key] ?? ''));
            $new = trim((string) ($props[$key] ?? ''));
            if ($old !== '' && $new !== '' && $old !== $new) {
                $replacements[] = ['from' => $old, 'to' => $new];
            }
        }

        $oldCta = trim((string) ($baseline['cta_text'] ?? ''));
        $newCta = trim((string) ($props['cta_text'] ?? ''));
        $oldCtaUrl = trim((string) ($baseline['cta_url'] ?? ''));
        $rawCtaUrl = $props['cta_url'] ?? '';
        $newCtaUrl = is_array($rawCtaUrl) ? trim((string) ($rawCtaUrl['url'] ?? '')) : trim((string) $rawCtaUrl);
        if ($oldCta !== '' && (($newCta !== '' && $newCta !== $oldCta) || ($newCtaUrl !== '' && $newCtaUrl !== $oldCtaUrl))) {
            $replacements[] = [
                'from' => $oldCta,
                'to' => $newCta !== '' ? $newCta : $oldCta,
                'href' => $newCtaUrl !== '' ? $newCtaUrl : null,
            ];
        }

        $oldCta2 = trim((string) ($baseline['cta2_text'] ?? ''));
        $newCta2 = trim((string) ($props['cta2_text'] ?? ''));
        $oldCta2Url = trim((string) ($baseline['cta2_url'] ?? ''));
        $rawCta2Url = $props['cta2_url'] ?? '';
        $newCta2Url = is_array($rawCta2Url) ? trim((string) ($rawCta2Url['url'] ?? '')) : trim((string) $rawCta2Url);
        if ($oldCta2 !== '' && (($newCta2 !== '' && $newCta2 !== $oldCta2) || ($newCta2Url !== '' && $newCta2Url !== $oldCta2Url))) {
            $replacements[] = [
                'from' => $oldCta2,
                'to' => $newCta2 !== '' ? $newCta2 : $oldCta2,
                'href' => $newCta2Url !== '' ? $newCta2Url : null,
            ];
        }

        $baseNav = is_array($baseline['nav_links'] ?? null) ? $baseline['nav_links'] : [];
        $curNav = is_array($props['nav_links'] ?? null) ? $props['nav_links'] : [];
        foreach ($baseNav as $idx => $oldItem) {
            if (! is_array($oldItem) || ! isset($curNav[$idx]) || ! is_array($curNav[$idx])) {
                continue;
            }
            $oldLabel = trim((string) ($oldItem['label'] ?? ''));
            $newLabel = trim((string) ($curNav[$idx]['label'] ?? $curNav[$idx]['title'] ?? ''));
            $oldUrl = trim((string) ($oldItem['url'] ?? ''));
            $rawNewUrl = $curNav[$idx]['url'] ?? $curNav[$idx]['href'] ?? '';
            $newUrl = is_array($rawNewUrl) ? trim((string) ($rawNewUrl['url'] ?? '')) : trim((string) $rawNewUrl);
            if ($oldLabel !== '' && (($newLabel !== '' && $newLabel !== $oldLabel) || ($newUrl !== '' && $newUrl !== $oldUrl))) {
                $replacements[] = [
                    'from' => $oldLabel,
                    'to' => $newLabel !== '' ? $newLabel : $oldLabel,
                    'href' => $newUrl !== '' ? $newUrl : null,
                ];
            }
            $oldMegaTitle = trim((string) ($oldItem['mega_title'] ?? ''));
            $newMegaTitle = trim((string) ($curNav[$idx]['mega_title'] ?? ''));
            if ($oldMegaTitle !== '' && $newMegaTitle !== '' && $oldMegaTitle !== $newMegaTitle) {
                $replacements[] = ['from' => $oldMegaTitle, 'to' => $newMegaTitle];
            }
            $oldMegaSub = trim((string) ($oldItem['mega_subtitle'] ?? ''));
            $newMegaSub = trim((string) ($curNav[$idx]['mega_subtitle'] ?? ''));
            if ($oldMegaSub !== '' && $newMegaSub !== '' && $oldMegaSub !== $newMegaSub) {
                $replacements[] = ['from' => $oldMegaSub, 'to' => $newMegaSub];
            }
            $oldDesc = trim((string) ($oldItem['description'] ?? ''));
            $newDesc = trim((string) ($curNav[$idx]['description'] ?? ''));
            if ($oldDesc !== '' && $newDesc !== '' && $oldDesc !== $newDesc) {
                $replacements[] = ['from' => $oldDesc, 'to' => $newDesc];
            }
        }

        // Bridge explicit Base Header Style props into matching custom CSS variables
        // when the user edits standard Style controls (only for non-empty values).
        $existingVars = [];
        foreach ((is_array($props['custom_css_vars'] ?? null) ? $props['custom_css_vars'] : []) as $v) {
            if (is_array($v) && ! empty($v['name'])) {
                $existingVars[(string) $v['name']] = true;
            }
        }
        $cssVars = [];
        $presetSlug = (string) ($props['_preset_slug'] ?? '');
        $isCorpHeader1 = $presetSlug === 'header-hdr-shrkty-1';
        $isCorpHeader4 = $presetSlug === 'header-hdr-shrkty-4';
        $isCorpMapped = $isCorpHeader1 || $isCorpHeader4;
        $styleVarCandidates = $isCorpMapped
            ? [
                'bg_color' => ['--corp-surface'],
                'text_color' => $isCorpHeader4 ? ['--corp-text'] : ['--corp-text', '--corp-page-text'],
                'menu_color' => ['--corp-nav-text'],
                'menu_bg_hover' => ['--corp-panel-hover'],
                'border_bottom_color' => ['--corp-border'],
                'cta_bg_color' => ['--corp-cta-bg', '--corp-accent'],
                'cta_text_color' => ['--corp-cta-text'],
                'min_height' => ['--corp-height'],
                'header_radius' => ['--corp-radius'],
                'menu_gap' => ['--corp-nav-gap'],
                'content_max_width' => ['--corp-container'],
            ]
            : [
                'bg_color' => ['--corp-surface', '--corp-panel-bg', '--hdr-bg'],
                'text_color' => ['--corp-text', '--corp-page-text', '--hdr-text'],
                'menu_color' => ['--corp-nav-text', '--hdr-nav-text'],
                'cta_bg_color' => ['--corp-cta-bg', '--corp-accent', '--hdr-cta-bg'],
                'cta_text_color' => ['--corp-cta-text', '--hdr-cta-text'],
                'min_height' => ['--corp-height', '--hdr-height'],
                'header_radius' => ['--corp-radius', '--hdr-radius'],
            ];
        $canonicalFallbacks = [
            'bg_color' => '#ffffff',
            'text_color' => '#111827',
        ];
        foreach ($styleVarCandidates as $propKey => $varNames) {
            $rawVal = $props[$propKey] ?? '';
            if (! is_scalar($rawVal)) {
                continue;
            }
            $val = trim((string) $rawVal);
            if ($val === '' || preg_match('/[;{}<>]/', $val)) {
                continue;
            }
            // Guard against stale/backfilled canonical defaults overwriting an
            // imported full-fidelity theme palette when _ff_baseline has no override.
            if (isset($canonicalFallbacks[$propKey])
                && strtolower($val) === $canonicalFallbacks[$propKey]
                && strtolower(trim((string) ($baseline[$propKey] ?? ''))) !== $canonicalFallbacks[$propKey]) {
                continue;
            }
            if (in_array($propKey, ['min_height', 'header_radius', 'menu_gap', 'content_max_width'], true) && is_numeric($val)) {
                $val .= 'px';
            }
            foreach ($varNames as $varName) {
                if ($isCorpMapped || isset($existingVars[$varName])) {
                    $cssVars[] = ['name' => $varName, 'value' => $val];
                }
            }
        }
        if ($isCorpMapped && is_array($props['menu_typography'] ?? null)) {
            $fontFamily = trim((string) ($props['menu_typography']['family'] ?? $props['menu_typography']['font_family'] ?? ''));
            if ($fontFamily !== '' && ! preg_match('/[;{}<>]/', $fontFamily)) {
                $cssVars[] = ['name' => '--corp-font', 'value' => $fontFamily];
            }
        }

        // Bridge desktop/mobile logo media + alt text into the imported DOM.
        $images = [];
        $currentLogo = self::mediaValue($props['logo_image'] ?? '');
        if ($currentLogo === '') {
            $currentLogo = self::mediaValue($props['logo_url_image'] ?? '');
        }
        $baseLogo = self::mediaValue($baseline['logo_image'] ?? '');
        $baseAlt = trim((string) ($baseline['logo_alt'] ?? ''));
        $currentAlt = trim((string) ($props['logo_alt'] ?? ''));
        if (($currentLogo !== '' && $currentLogo !== $baseLogo) || ($currentAlt !== '' && $currentAlt !== $baseAlt)) {
            $images[] = [
                'src' => $currentLogo,
                'alt' => $currentAlt !== '' ? $currentAlt : null,
                'selectors' => [
                    '.brand img',
                    '.corp-brand img',
                    '.logo img',
                    '.site-brand img',
                    '.navbar-brand img',
                    '.header-brand img',
                    'a.brand img',
                    'a.logo img',
                    '[class*="corp-brand"] img',
                    '[class*="-brand"] img',
                    '[class*="__brand"] img',
                    '[class*="-logo"] img',
                    '[class*="__logo"] img',
                ],
                'fallback_selectors' => [
                    '.corp-brand .corp-logo-box',
                    '.brand .brand-mark',
                    '.logo .logo-mark',
                    '[class*="logo-box"]',
                    '[class*="brand-mark"]',
                    '[class*="logo-mark"]',
                    '.brand',
                    '.corp-brand',
                    '.logo',
                    '.site-brand',
                    '.navbar-brand',
                    '.header-brand',
                    'a.brand',
                    'a.logo',
                    '[class*="corp-brand"]',
                    '[class*="-brand"]',
                    '[class*="__brand"]',
                ],
            ];
        }
        $currentMobile = self::mediaValue($props['mobile_logo'] ?? '');
        if ($currentMobile === '') {
            $currentMobile = self::mediaValue($props['logo_mobile_image'] ?? '');
        }
        $baseMobile = self::mediaValue($baseline['mobile_logo'] ?? '');
        if ($currentMobile !== '' && $currentMobile !== $baseMobile) {
            $images[] = [
                'src' => $currentMobile,
                'alt' => $currentAlt !== '' ? $currentAlt : null,
                'selectors' => [
                    '.mobile-logo img',
                    '.logo-mobile img',
                    '.brand-mobile img',
                    '.mobile-brand img',
                    '[class*="mobile-logo"] img',
                    '[class*="mobile-brand"] img',
                    '[class*="drawer"] [class*="brand"] img',
                    '[class*="drawer"] [class*="logo"] img',
                    '[class*="mobile"] [class*="brand"] img',
                    '[class*="mobile"] [class*="logo"] img',
                ],
                'fallback_selectors' => [
                    '[class*="drawer"] .corp-logo-box',
                    '[class*="drawer"] [class*="logo-box"]',
                    '[class*="drawer"] [class*="brand-mark"]',
                    '[class*="drawer"] [class*="logo-mark"]',
                    '.mobile-drawer .brand',
                    '.mobile-menu .brand',
                    '.drawer .brand',
                    '.offcanvas .brand',
                    '.mobile-drawer .logo',
                    '.mobile-menu .logo',
                    '[class*="drawer"] [class*="brand"]',
                    '[class*="drawer"] [class*="logo"]',
                    '[class*="mobile-drawer"] [class*="brand"]',
                    '[class*="mobile-menu"] [class*="brand"]',
                ],
            ];
        }

        return ['replacements' => $replacements, 'css_vars' => $cssVars, 'images' => $images];
    }

    private static function mediaValue(mixed $value): string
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

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Default contributor: Prism TV mappings (moved out of BlockRenderer).
     *
     * @param array<string,mixed> $props
     * @return array<string,mixed>
     */
    public static function prismTvContributor(array $props): array
    {
        $vars = [];
        $prismVarMap = [
            'prism_accent_color' => '--mm-12-acc',
            'prism_surface_color' => '--mm-12-solid',
            'prism_line_color' => '--mm-12-line',
        ];
        foreach ($prismVarMap as $propKey => $cssVar) {
            $val = trim((string) ($props[$propKey] ?? ''));
            if ($val !== '' && ! preg_match('/[;{}<>]/', $val)) {
                $vars[] = ['name' => $cssVar, 'value' => $val];
            }
        }
        if (isset($props['prism_blur']) && is_numeric($props['prism_blur'])) {
            $vars[] = ['name' => '--mm-12-blur', 'value' => max(0, min(60, (int) $props['prism_blur'])) . 'px'];
        }
        if (isset($props['prism_panel_transition_ms']) && is_numeric($props['prism_panel_transition_ms'])) {
            $vars[] = ['name' => '--mm-12-swap', 'value' => max(0, min(3000, (int) $props['prism_panel_transition_ms'])) . 'ms'];
        }

        $attrs = [];
        $avatar = isset($props['prism_avatar_text']) && is_string($props['prism_avatar_text']) ? trim($props['prism_avatar_text']) : '';
        if ($avatar !== '') {
            $attrs[] = ['selector' => '.mm-12__avatar', 'text' => mb_substr($avatar, 0, 8)];
        }
        if (array_key_exists('show_search', $props) && $props['show_search'] === false) {
            $attrs[] = ['selector' => '.mm-12__search', 'hidden' => true];
        }
        if (array_key_exists('show_dark_toggle', $props) && $props['show_dark_toggle'] === false) {
            $attrs[] = ['selector' => '.mm-12__theme', 'hidden' => true];
        }

        return ['css_vars' => $vars, 'attrs' => $attrs];
    }

    /**
     * Replace CSS variable values in ALL occurrences.
     *
     * @param array<string,mixed> $props
     * @param array<int,array{name:string,value:string}> $extraVars
     */
    private function applyCssVarOverrides(string $css, array $props, array $extraVars): string
    {
        $vars = is_array($props['custom_css_vars'] ?? null) ? $props['custom_css_vars'] : [];
        foreach ($extraVars as $var) {
            $vars[] = $var;
        }

        foreach ($vars as $var) {
            if (! is_array($var)) {
                continue;
            }
            $name = trim((string) ($var['name'] ?? ''));
            $value = trim((string) ($var['value'] ?? ''));
            if ($name === '' || $value === '' || ! str_starts_with($name, '--') || preg_match('/[;{}<>]/', $value)) {
                continue;
            }
            $pattern = '/(' . preg_quote($name, '/') . '\s*:\s*)([^;{}]+)(;|(?=\s*\}))/i';
            $css = (string) preg_replace_callback(
                $pattern,
                static fn (array $m): string => $m[1] . $value . $m[3],
                $css
            );
        }

        return $css;
    }

    /**
     * Apply link/text/slot/attr overrides on HTML.
     *
     * @param array<string,mixed> $props
     * @param array{links:array<int,array<string,mixed>>,texts:array<int,array<string,mixed>>,attrs:array<int,array<string,mixed>>} $contrib
     * @return array{0:string}
     */
    private function applyDomOverrides(string $html, array $props, array $contrib): array
    {
        $links = is_array($props['custom_links'] ?? null) ? $props['custom_links'] : [];
        $texts = is_array($props['custom_texts'] ?? null) ? $props['custom_texts'] : [];
        $slots = is_array($props['custom_slots'] ?? null) ? $props['custom_slots'] : [];
        $attrs = $contrib['attrs'] ?? [];
        $replacements = $contrib['replacements'] ?? [];
        $images = $contrib['images'] ?? [];

        $needsDom = $links !== []
            || $texts !== []
            || $slots !== []
            || $attrs !== []
            || ($contrib['links'] ?? []) !== []
            || ($contrib['texts'] ?? []) !== []
            || $replacements !== []
            || $images !== [];
        if ($html === '' || ! $needsDom || ! class_exists(\DOMDocument::class)) {
            return [$html];
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = @$dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="__tb_cf_root">' . $html . '</div></body></html>', LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return [$html];
        }

        $xpath = new \DOMXPath($dom);
        $wrap = $xpath->query('//*[@id="__tb_cf_root"]')->item(0);
        if (! $wrap instanceof \DOMElement) {
            return [$html];
        }

        $changed = false;

        foreach (array_merge(is_array($contrib['links'] ?? null) ? $contrib['links'] : [], $links) as $i => $item) {
            if (! is_array($item)) {
                continue;
            }
            $node = $this->resolveNode($xpath, $wrap, $item, 'a', $i);
            if (! $node instanceof \DOMElement) {
                continue;
            }
            if (isset($item['href']) && is_string($item['href'])) {
                $safeHref = $this->sanitizeHref($item['href']);
                if ($node->getAttribute('href') !== $safeHref) {
                    $node->setAttribute('href', $safeHref);
                    $changed = true;
                }
            }
            $newText = $this->bindingText($item);
            if ($newText !== null) {
                $currentText = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
                if ($newText !== $currentText && $this->replaceElementTextPreservingSvg($dom, $node, $newText)) {
                    $changed = true;
                }
            }
        }

        $textQuery = './/h1 | .//h2 | .//h3 | .//h4 | .//button | .//p';
        $allTexts = array_merge(is_array($contrib['texts'] ?? null) ? $contrib['texts'] : [], $texts);
        if (! $this->isStaleTextSnapshot($xpath, $wrap, $textQuery, $allTexts)) {
            foreach ($allTexts as $i => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $node = $this->resolveNode($xpath, $wrap, $item, $textQuery, $i);
                if (! $node instanceof \DOMElement) {
                    continue;
                }
                $newText = $this->bindingText($item);
                if ($newText === null) {
                    continue;
                }
                $currentText = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
                if ($newText !== $currentText && $this->replaceElementTextPreservingSvg($dom, $node, $newText)) {
                    $changed = true;
                }
            }
        }

        foreach ($images as $image) {
            if (! is_array($image)) {
                continue;
            }
            $src = trim((string) ($image['src'] ?? ''));
            $alt = isset($image['alt']) && is_string($image['alt']) ? $image['alt'] : null;
            if ($src === '' && $alt === null) {
                continue;
            }
            $matched = false;
            foreach ((is_array($image['selectors'] ?? null) ? $image['selectors'] : []) as $selector) {
                if (! is_string($selector) || trim($selector) === '') {
                    continue;
                }
                foreach ($this->querySelectorAll($xpath, $wrap, $selector) as $node) {
                    if (! $node instanceof \DOMElement || strtolower($node->tagName) !== 'img') {
                        continue;
                    }
                    $matched = true;
                    if ($src !== '' && $node->getAttribute('src') !== $src) {
                        $node->setAttribute('src', $src);
                        $changed = true;
                    }
                    if ($alt !== null && $node->getAttribute('alt') !== $alt) {
                        $node->setAttribute('alt', $alt);
                        $changed = true;
                    }
                }
            }
            if ($matched || $src === '') {
                continue;
            }
            foreach ((is_array($image['fallback_selectors'] ?? null) ? $image['fallback_selectors'] : []) as $selector) {
                if (! is_string($selector) || trim($selector) === '') {
                    continue;
                }
                $nodes = $this->querySelectorAll($xpath, $wrap, $selector);
                if (! isset($nodes[0]) || ! $nodes[0] instanceof \DOMElement) {
                    continue;
                }
                $node = $nodes[0];
                if (strtolower($node->tagName) === 'img') {
                    continue;
                }
                while ($node->firstChild) {
                    $node->removeChild($node->firstChild);
                }
                $img = $dom->createElement('img');
                $img->setAttribute('src', $src);
                $img->setAttribute('alt', $alt ?? '');
                $img->setAttribute('class', 'tb-injected-logo');
                $img->setAttribute('style', 'height:var(--tb-logo-h,42px);width:auto;max-width:100%;object-fit:contain;display:block;');
                $img->setAttribute('decoding', 'async');
                $node->appendChild($img);
                $changed = true;
                break;
            }
        }

        foreach (is_array($contrib['replacements'] ?? null) ? $contrib['replacements'] : [] as $rep) {
            if (! is_array($rep)) {
                continue;
            }
            $from = trim((string) ($rep['from'] ?? ''));
            $to = (string) ($rep['to'] ?? '');
            $href = isset($rep['href']) && is_string($rep['href']) ? $rep['href'] : null;
            if ($from === '') {
                continue;
            }
            $candidates = $xpath->query('.//a | .//button | .//span | .//strong | .//h1 | .//h2 | .//p | .//div', $wrap);
            if (! $candidates) {
                continue;
            }
            foreach ($candidates as $node) {
                if (! $node instanceof \DOMElement) {
                    continue;
                }
                $text = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
                if ($text !== $from) {
                    continue;
                }
                if ($to !== $text) {
                    $this->replaceElementTextPreservingSvg($dom, $node, $to);
                    $changed = true;
                }
                if ($href !== null && strtolower($node->tagName) === 'a') {
                    $safeHref = $this->sanitizeHref($href);
                    if ($node->getAttribute('href') !== $safeHref) {
                        $node->setAttribute('href', $safeHref);
                        $changed = true;
                    }
                }
            }
        }

        foreach ($slots as $item) {
            if (! is_array($item)) {
                continue;
            }
            $selector = trim((string) ($item['selector'] ?? $item['slot'] ?? $item['role'] ?? ''));
            if ($selector === '') {
                continue;
            }
            $nodes = $this->querySelectorAll($xpath, $wrap, $selector);
            foreach ($nodes as $node) {
                if (! $node instanceof \DOMElement) {
                    continue;
                }
                $newText = $this->bindingText($item);
                if ($newText !== null) {
                    $currentText = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
                    if ($newText !== $currentText) {
                        $this->replaceElementTextPreservingSvg($dom, $node, $newText);
                        $changed = true;
                    }
                }
                if (isset($item['href']) && is_string($item['href']) && strtolower($node->tagName) === 'a') {
                    $safeHref = $this->sanitizeHref($item['href']);
                    if ($node->getAttribute('href') !== $safeHref) {
                        $node->setAttribute('href', $safeHref);
                        $changed = true;
                    }
                }
                if (! empty($item['hidden'])) {
                    $node->setAttribute('hidden', 'hidden');
                    $node->setAttribute('style', trim($node->getAttribute('style') . ';display:none;'), ';');
                    $changed = true;
                }
                if (array_key_exists('remove', $item) && $item['remove'] === true && $node->parentNode) {
                    $node->parentNode->removeChild($node);
                    $changed = true;
                }
            }
        }

        foreach ($attrs as $item) {
            if (! is_array($item)) {
                continue;
            }
            $selector = trim((string) ($item['selector'] ?? ''));
            if ($selector === '') {
                continue;
            }
            foreach ($this->querySelectorAll($xpath, $wrap, $selector) as $node) {
                if (! $node instanceof \DOMElement) {
                    continue;
                }
                $newText = $this->bindingText($item);
                if ($newText !== null && trim($node->textContent) !== $newText) {
                    $this->replaceElementTextPreservingSvg($dom, $node, $newText);
                    $changed = true;
                }
                if (! empty($item['hidden'])) {
                    $node->setAttribute('hidden', 'hidden');
                    $node->setAttribute('style', 'display:none;');
                    $changed = true;
                }
            }
        }

        if (! $changed) {
            return [$html];
        }

        $out = '';
        foreach ($wrap->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return [trim($out) !== '' ? $out : $html];
    }

    /**
     * @param array<string,mixed> $item
     */
    private function bindingText(array $item): ?string
    {
        foreach (['text', 'label', 'value'] as $key) {
            if (isset($item[$key]) && is_string($item[$key])) {
                $next = trim($item[$key]);
                if ($next !== '') {
                    return $next;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $item
     */
    private function resolveNode(\DOMXPath $xpath, \DOMElement $wrap, array $item, string $defaultQuery, int $fallbackIndex): ?\DOMElement
    {
        $selector = trim((string) ($item['selector'] ?? $item['slot'] ?? ''));
        if ($selector !== '') {
            $nodes = $this->querySelectorAll($xpath, $wrap, $selector);
            if (isset($nodes[0]) && $nodes[0] instanceof \DOMElement) {
                return $nodes[0];
            }
        }

        $query = $defaultQuery;
        if (isset($item['tag']) && is_string($item['tag']) && preg_match('/^[a-z][a-z0-9_-]*$/i', $item['tag'])) {
            $query = './/' . strtolower($item['tag']);
        } elseif (str_starts_with($defaultQuery, './/')) {
            $query = $defaultQuery;
        } else {
            $query = './/' . $defaultQuery;
        }

        $nodes = $xpath->query($query, $wrap);
        $idx = isset($item['index']) ? (int) $item['index'] : $fallbackIndex;
        $node = $nodes ? $nodes->item($idx) : null;

        return $node instanceof \DOMElement ? $node : null;
    }

    /**
     * Very small selector support for slot/binding targeting: tag, .class, #id, [attr="value"].
     * @return list<\DOMElement>
     */
    private function querySelectorAll(\DOMXPath $xpath, \DOMElement $wrap, string $selector): array
    {
        $selector = trim($selector);
        if ($selector === '') {
            return [];
        }
        $parts = preg_split('/\s+/', $selector) ?: [];
        $expr = '.';
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || $part === '>') {
                continue;
            }
            $expr .= '//' . $this->selectorTokenToXpath($part);
        }
        $nodes = $xpath->query($expr, $wrap);
        $out = [];
        if (! $nodes) {
            return $out;
        }
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $out[] = $node;
            }
        }
        return $out;
    }

    private function selectorTokenToXpath(string $token): string
    {
        if (preg_match('/^#([A-Za-z_][A-Za-z0-9_\-:.]*)$/', $token, $m)) {
            return '*[@id="' . $m[1] . '"]';
        }
        if (preg_match('/^\.([A-Za-z_][A-Za-z0-9_\-:.]*)$/', $token, $m)) {
            return '*[contains(concat(" ", normalize-space(@class), " "), " ' . $m[1] . ' ")]';
        }
        if (preg_match('/^([A-Za-z][A-Za-z0-9_-]*)\.([A-Za-z_][A-Za-z0-9_\-:.]*)$/', $token, $m)) {
            return strtolower($m[1]) . '[contains(concat(" ", normalize-space(@class), " "), " ' . $m[2] . ' ")]';
        }
        if (preg_match('/^([A-Za-z][A-Za-z0-9_-]*)\[([a-zA-Z0-9_\-:]+)="([^"]*)"\]$/', $token, $m)) {
            return strtolower($m[1]) . '[@' . $m[2] . '="' . str_replace('"', '', $m[3]) . '"]';
        }
        if (preg_match('/^\*?\[([a-zA-Z0-9_\-:]+)\*="([^"]+)"\]$/', $token, $m)) {
            return '*[contains(@' . $m[1] . ', "' . str_replace('"', '', $m[2]) . '")]';
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $token)) {
            return strtolower($token);
        }

        return '*';
    }

    /**
     * Detect legacy or shifted auto-extracted `custom_texts` snapshots
     * (e.g. combined index across `h1|h2|h3|h4|button|p`, or per-tag index
     * shifted when empty-text icon buttons were skipped without incrementing).
     *
     * @param array<int,mixed> $items
     */
    private function isStaleTextSnapshot(\DOMXPath $xpath, \DOMElement $wrap, string $combinedQuery, array $items): bool
    {
        $combinedNodes = $xpath->query($combinedQuery, $wrap);
        if (! $combinedNodes || $combinedNodes->length === 0) {
            return false;
        }
        $combinedHits = 0;
        $perTagMismatches = 0;
        $shiftedTagHits = 0;
        $tagTextCache = [];

        foreach ($items as $item) {
            if (! is_array($item) || isset($item['selector']) || isset($item['slot'])) {
                continue;
            }
            if (! isset($item['index'], $item['tag']) || ! is_string($item['tag'])) {
                continue;
            }
            $newText = $this->bindingText($item);
            if ($newText === null) {
                continue;
            }
            $idx = (int) $item['index'];
            $tag = strtolower($item['tag']);
            $combinedNode = $combinedNodes->item($idx);
            if ($combinedNode instanceof \DOMElement && strtolower($combinedNode->tagName) === $tag) {
                $combinedText = trim((string) preg_replace('/\s+/', ' ', $combinedNode->textContent));
                if ($combinedText === $newText) {
                    $combinedHits++;
                }
            }
            if (! isset($tagTextCache[$tag])) {
                $tagTextCache[$tag] = [];
                $tagNodes = $xpath->query('.//' . $tag, $wrap);
                if ($tagNodes) {
                    foreach ($tagNodes as $n) {
                        $tagTextCache[$tag][] = trim((string) preg_replace('/\s+/', ' ', $n->textContent));
                    }
                }
            }
            $actualAtIdx = $tagTextCache[$tag][$idx] ?? null;
            if ($actualAtIdx !== $newText) {
                $perTagMismatches++;
                if (in_array($newText, $tagTextCache[$tag], true)) {
                    $shiftedTagHits++;
                }
            }
        }

        return $perTagMismatches >= 2 && ($combinedHits >= 2 || $shiftedTagHits >= 2);
    }

    private function sanitizeHref(string $href): string
    {
        $href = trim($href);
        if ($href === '') {
            return '#';
        }
        if (preg_match('/^(https?:\/\/|\/|#|mailto:|tel:)/i', $href)) {
            return $href;
        }

        return '#';
    }

    private function replaceElementTextPreservingSvg(\DOMDocument $dom, \DOMElement $node, string $newText): bool
    {
        foreach (['div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'small', 'article', 'aside', 'figure', 'footer', 'ul', 'ol'] as $structuredTag) {
            if ($node->getElementsByTagName($structuredTag)->length > 0) {
                return false;
            }
        }

        $preserved = [];
        $textSpan = null;
        $nonMediaElementCount = 0;
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (
                in_array($tag, ['svg', 'img', 'picture'], true)
                || $child->getElementsByTagName('svg')->length > 0
                || $child->getElementsByTagName('img')->length > 0
            ) {
                $preserved[] = $child;
            } else {
                $nonMediaElementCount++;
                if ($tag === 'span' && $textSpan === null) {
                    $textSpan = $child;
                }
            }
        }
        if ($nonMediaElementCount > 1) {
            return false;
        }
        if ($nonMediaElementCount === 1 && $textSpan instanceof \DOMElement) {
            $textSpan->textContent = $newText;

            return true;
        }
        while ($node->firstChild) {
            $node->removeChild($node->firstChild);
        }
        foreach ($preserved as $el) {
            $node->appendChild($el);
        }
        $node->appendChild($dom->createTextNode($newText));

        return true;
    }
}
