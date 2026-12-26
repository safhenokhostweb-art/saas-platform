<?php

namespace App\Services\AssetProvisioning;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

/**
 * Phase 1 Import IR extractor.
 *
 * Owns all DOM/CSS/JS analysis for imported authored markup and produces a
 * versioned, serializable ImportIr: cleaned fidelity payload, structured
 * nodes with semantic roles, normalized tokens and diagnostics. Region
 * adapters hydrate canonical props from the IR bindings.
 */
class HtmlToIrExtractor
{
    private const MAX_HTML = 400000;

    private readonly TailwindCssTokenCompiler $compiler;

    private readonly RoleRegistry $roles;

    public function __construct(
        private readonly CanvasAssetContentSanitizer $sanitizer,
        ?TailwindCssTokenCompiler $compiler = null,
        ?RoleRegistry $roles = null,
    ) {
        $this->compiler = $compiler ?? new TailwindCssTokenCompiler($this->sanitizer);
        $this->roles = $roles ?? new RoleRegistry();
    }

    public function compiler(): TailwindCssTokenCompiler
    {
        return $this->compiler;
    }

    public function sanitizer(): CanvasAssetContentSanitizer
    {
        return $this->sanitizer;
    }

    public function roles(): RoleRegistry
    {
        return $this->roles;
    }

        /**
     * Extract authored markup into the versioned Import IR.
     *
     * @param  array<string, mixed>  $raw
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function extract(array $raw): \SaaSPlatform\ThemeRuntime\Import\ImportIr
    {
        $rawHtml = (string) ($raw['html'] ?? $raw['markup'] ?? $raw['tailwind_html'] ?? $raw['code'] ?? $raw['payload'] ?? '');
        $rawCss = (string) ($raw['css'] ?? $raw['custom_css'] ?? '');
        $rawJs = (string) ($raw['js'] ?? $raw['javascript'] ?? '');
        $rawMbbHtml = (string) ($raw['mbb_html'] ?? $raw['mbb_payload'] ?? '');
        $rawMbbCss = (string) ($raw['mbb_css'] ?? '');
        $rawMbbJs = (string) ($raw['mbb_js'] ?? '');
        $importTarget = strtolower(trim((string) ($raw['import_target'] ?? 'both')));
        if (! in_array($importTarget, ['both', 'top_header', 'mobile_bottom_bar'], true)) {
            $importTarget = 'both';
        }

        $split = $this->compiler->splitCombinedCode($rawHtml);
        $combinedCss = trim($split['css'] . "\n" . $rawCss);
        $combinedJs = trim($split['js'] . "\n" . $rawJs);
        $sourceHtml = $split['html'] !== '' ? $split['html'] : $rawHtml;
        $hadJs = $split['had_script_tag'] || $combinedJs !== '';

        $hasDedicatedMbb = trim($rawMbbHtml) !== '' || trim($rawMbbCss) !== '' || trim($rawMbbJs) !== '';
        if (trim($sourceHtml) === '' && $hasDedicatedMbb) {
            $sourceHtml = '<div class="tb-mbb-only-placeholder"></div>';
        } elseif (trim($sourceHtml) === '' && trim($combinedCss) !== '' && $importTarget === 'mobile_bottom_bar') {
            $sourceHtml = '<div class="tb-mbb-only-placeholder"></div>';
        }

        if (trim($sourceHtml) === '') {
            throw ValidationException::withMessages([
                'blocks' => 'کد HTML معتبری برای تبدیل یافت نشد.',
            ]);
        }

        $requestedMode = \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::requestedImportMode($raw);
        $fullRequested = $requestedMode === \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::MODE_FULL_FIDELITY;

        $themeTokens = $this->compiler->extractThemeTokens($combinedCss);
        $keyframes = $this->compiler->extractKeyframes($combinedCss);
        $jsSignals = $this->analyzeJs($combinedJs);

        $diagnostics = [];
        [$cleanHtml, $htmlWarnings] = $this->cleanHtml($sourceHtml, $fullRequested ? false : $hadJs);
        foreach ($htmlWarnings as $htmlWarning) {
            $diagnostics[] = \SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic::warning('html.scripts_sanitized', $htmlWarning, ['had_js' => $hadJs]);
        }

        $dom = $this->loadDocument($cleanHtml);
        if (! $dom instanceof DOMDocument) {
            throw ValidationException::withMessages([
                'blocks' => 'ساختار HTML قابل پردازش نبود؛ بسته‌شدن تگ‌ها را بررسی کنید.',
            ]);
        }
        $xpath = new DOMXPath($dom);
        $requestedKind = strtolower(trim((string) ($raw['kind'] ?? 'auto')));
        $detectedKind = $hasDedicatedMbb && trim($rawHtml) === ''
            ? 'header'
            : $this->detectKindFromDom($xpath, $cleanHtml, $combinedCss);
        $kind = $this->resolveKind($requestedKind, $detectedKind);
        $root = $this->findRoot($xpath, $kind);

        $rootIdAttr = $root instanceof DOMElement ? trim($root->getAttribute('id')) : '';
        $rootClasses = $this->classTokens($root);
        $wrapperClasses = ($root instanceof DOMElement && $root->parentNode instanceof DOMElement && in_array(strtolower($root->parentNode->tagName), ['section', 'div', 'main'], true))
            ? $this->classTokens($root->parentNode)
            : [];
        $scanClasses = $this->headerScanClasses($xpath, $root, $rootClasses);
        $isCorporateHeader = $kind === 'header' && $this->hasCorporateHeaderIdentity($xpath, $root, $cleanHtml);

        if ($kind === 'header') {
            $rawSkin = $raw['header_skin'] ?? null;
            $skinCandidate = $isCorporateHeader
                ? 'corporate_v1'
                : (is_string($rawSkin) && trim($rawSkin) !== '' ? trim($rawSkin) : null);
        } else {
            $skinCandidate = isset($raw['header_skin']) && is_string($raw['header_skin']) ? $raw['header_skin'] : null;
        }
        $mode = \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::resolveImportMode($raw, $skinCandidate);
        $fullFidelity = $mode === \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::MODE_FULL_FIDELITY;

        if ($fullRequested && ! $fullFidelity) {
            // The corporate_v1 exception downgraded a full-fidelity request to
            // the canonical path, so re-clean with the canonical JS policy and
            // keep its diagnostics (mirrors the pre-Phase-1 canonical path).
            [$cleanHtml, $htmlWarnings] = $this->cleanHtml($sourceHtml, $hadJs);
            $diagnostics = [];
            foreach ($htmlWarnings as $htmlWarning) {
                $diagnostics[] = \SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic::warning('html.scripts_sanitized', $htmlWarning, ['had_js' => $hadJs]);
            }
            $dom = $this->loadDocument($cleanHtml);
            if (! $dom instanceof DOMDocument) {
                throw ValidationException::withMessages([
                    'blocks' => 'ساختار HTML قابل پردازش نبود؛ بسته‌شدن تگ‌ها را بررسی کنید.',
                ]);
            }
            $xpath = new DOMXPath($dom);
            $root = $this->findRoot($xpath, $kind);
            $rootIdAttr = $root instanceof DOMElement ? trim($root->getAttribute('id')) : '';
            $rootClasses = $this->classTokens($root);
            $wrapperClasses = ($root instanceof DOMElement && $root->parentNode instanceof DOMElement && in_array(strtolower($root->parentNode->tagName), ['section', 'div', 'main'], true))
                ? $this->classTokens($root->parentNode)
                : [];
            $scanClasses = $this->headerScanClasses($xpath, $root, $rootClasses);
            $isCorporateHeader = $kind === 'header' && $this->hasCorporateHeaderIdentity($xpath, $root, $cleanHtml);
        }

        $features = $this->extractFeatures($xpath, $root, $scanClasses, $cleanHtml, $combinedCss, $jsSignals, $themeTokens);
        $synthesizedRules = $fullFidelity ? [] : $this->synthesizeComponentCss($xpath, $root, $kind, $themeTokens);
        $preparedCss = $fullFidelity ? '' : $this->compiler->prepareScopedCss(
            $combinedCss,
            $kind,
            $rootIdAttr,
            $themeTokens,
            $cleanHtml,
            $synthesizedRules,
            [],
            array_values(array_unique(array_merge($rootClasses, $wrapperClasses)))
        );

        $sanitizedHtml = $this->sanitizer->sanitizeCustomHtml($cleanHtml);
        if ($fullFidelity && $kind === 'header' && stripos($sanitizedHtml, '<header') !== false) {
            $stripped = (string) preg_replace('#<main\b[^>]*>.*?</main>#is', '', $sanitizedHtml);
            if (trim($stripped) !== '') {
                $sanitizedHtml = trim($stripped);
            }
        }
        $sanitizedCss = \SaaSPlatform\ThemeRuntime\Css\ScopedCssRewriter::sanitize($combinedCss);
        $sanitizedJs = $this->sanitizer->sanitizeCustomJs($combinedJs);
        $fidelityPayload = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityPayload(
            $cleanHtml,
            $combinedCss,
            $combinedJs,
            $sanitizedHtml,
            $sanitizedCss,
            $sanitizedJs,
        );

        $fidelityBindings = $this->buildFidelityBindings($xpath, $fidelityPayload, $raw);
        $bindings = [
            'fidelity' => $fidelityBindings,
        ];

        if ($fullFidelity) {
            if ($kind === 'header') {
                try {
                    $bindings['header'] = $this->buildHeaderBindings(
                        $xpath,
                        $root,
                        $rootIdAttr,
                        $rootClasses,
                        $scanClasses,
                        $cleanHtml,
                        $sanitizedCss,
                        $features,
                        $themeTokens,
                        $raw,
                        $combinedCss,
                        $importTarget,
                        $isCorporateHeader,
                        true
                    );
                } catch (\Throwable) {
                    $bindings['header'] = $this->emptyHeaderBindings();
                }
            } elseif ($kind === 'footer') {
                try {
                    $bindings['footer'] = $this->buildFooterBindings($xpath, $root, $rootClasses, $cleanHtml, $sanitizedCss, $themeTokens);
                    $diagnostics = array_merge($diagnostics, $this->diagnosticsFromBinding('footer', $bindings['footer']));
                } catch (\Throwable) {
                    $bindings['footer'] = $this->emptyFooterBindings();
                }
            } elseif ($kind === 'section') {
                try {
                    $bindings['section'] = $this->buildSectionBindings($xpath, $root, $rootClasses, $cleanHtml, $sanitizedCss, $themeTokens, $combinedCss);
                } catch (\Throwable) {
                    $bindings['section'] = $this->emptySectionBindings($preparedCss);
                }
            }
            $fidelityWarningMessage = 'حالت وفاداری ۱۰۰٪ فعال شد: ساختار HTML، استایل CSS و کد JS به‌صورت کامل و ایزوله حفظ شدند.';
            $diagnostics[] = \SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic::warning('fidelity.preserved', $fidelityWarningMessage);
        } else {
            if ($kind === 'header') {
                $headerBinding = $this->buildHeaderBindings(
                    $xpath,
                    $root,
                    $rootIdAttr,
                    $rootClasses,
                    $scanClasses,
                    $cleanHtml,
                    $preparedCss,
                    $features,
                    $themeTokens,
                    $raw,
                    $combinedCss,
                    $importTarget,
                    $isCorporateHeader
                );
                $bindings['header'] = $headerBinding;
                $diagnostics = array_merge($diagnostics, $this->diagnosticsFromBinding('header', $headerBinding));
            } elseif ($kind === 'footer') {
                $footerBinding = $this->buildFooterBindings($xpath, $root, $rootClasses, $cleanHtml, $preparedCss, $themeTokens);
                $bindings['footer'] = $footerBinding;
                $diagnostics = array_merge($diagnostics, $this->diagnosticsFromBinding('footer', $footerBinding));
            } elseif ($kind === 'section') {
                $bindings['section'] = $this->buildSectionBindings($xpath, $root, $rootClasses, $cleanHtml, $preparedCss, $themeTokens, $combinedCss);
            }

            if ($themeTokens['colors'] !== [] || $themeTokens['fonts'] !== []) {
                $diagnostics[] = \SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic::warning(
                    'css.theme_tokens',
                    sprintf(
                '%d متغیر @theme/:root شناسایی و به استایل Canvas ترجمه شد.',
                count($themeTokens['colors']) + count($themeTokens['fonts'])
            ),
                    ['count' => count($themeTokens['colors']) + count($themeTokens['fonts'])]
                );
            }
            if ($jsSignals['intersection_shrink']) {
                $diagnostics[] = \SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic::warning(
                    'js.shrink_ignored',
                    'رفتار اسکرول JS (IntersectionObserver / shrink) به تنظیمات بومی shrink_on_scroll تبدیل شد و کد JS اجرا نمی‌شود.',
                    []
                );
            }
            if ($preparedCss !== '') {
                $diagnostics[] = \SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic::warning(
                    'css.scoped',
                    'قوانین CSS، هاورها و ترانزیشن‌ها به‌صورت ایزوله در custom_css (#tb-...) ذخیره شدند تا روی بخش‌های دیگر نشت نکنند.',
                    []
                );
            }
        }

        $tokens = [
            'theme_tokens' => $themeTokens,
            'keyframes' => $keyframes,
            'css_vars' => $fidelityBindings['css_vars'],
            'js_signals' => $jsSignals,
        ];

        $structure = [
            'kind' => $kind,
            'requested_kind' => $requestedKind,
            'detected_kind' => $detectedKind,
            'import_target' => $importTarget,
            'mode' => $mode,
            'root_id' => $rootIdAttr,
            'root_tag' => $root instanceof DOMElement ? strtolower($root->tagName) : '',
            'root_classes' => $rootClasses,
            'wrapper_classes' => $wrapperClasses,
            'scan_classes' => $scanClasses,
            'is_corporate_header' => $isCorporateHeader,
            'skin' => $skinCandidate,
            'features' => $features,
            'prepared_css' => $preparedCss,
            'synthesized_rules' => $synthesizedRules,
            'had_js' => $hadJs,
            'has_dedicated_mbb' => $hasDedicatedMbb,
        ];

        $nodes = $this->roles->classifyTree($kind, $xpath);

        return new \SaaSPlatform\ThemeRuntime\Import\ImportIr(
            $fidelityPayload,
            $nodes,
            $structure,
            $bindings,
            $tokens,
            $diagnostics,
            ['source' => 'html'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFidelityBindings(DOMXPath $xpath, \SaaSPlatform\ThemeRuntime\Fidelity\FidelityPayload $payload, array $raw): array
    {
        $cssVars = $this->extractCustomCssVariables($payload->sanitizedCss());
        $extractXpath = $xpath;
        $sanitizedHtml = $payload->sanitizedHtml();
        if ($sanitizedHtml !== '' && $sanitizedHtml !== $payload->html) {
            $sanitizedDom = $this->loadDocument($sanitizedHtml);
            if ($sanitizedDom instanceof DOMDocument) {
                $extractXpath = new DOMXPath($sanitizedDom);
            }
        }
        $extracted = $this->extractCustomLinksAndTexts($extractXpath);
        $suggestedTitle = $this->extractSuggestedTitle($xpath, $raw);

        return [
            'sanitized_html' => $sanitizedHtml,
            'sanitized_css' => $payload->sanitizedCss(),
            'sanitized_js' => $payload->sanitizedJs(),
            'css_vars' => $cssVars,
            'links' => $extracted['links'],
            'texts' => $extracted['texts'],
            'suggested_title' => $suggestedTitle,
            'has_custom_css' => $payload->hasCss(),
            'has_custom_js' => $payload->hasJs(),
        ];
    }

    /** @return array<string, mixed> */
    private function buildHeaderBindings(
        DOMXPath $xpath,
        ?DOMElement $root,
        string $rootIdAttr,
        array $rootClasses,
        array $scanClasses,
        string $cleanHtml,
        string $preparedCss,
        array $features,
        array $themeTokens,
        array $raw,
        string $combinedCss,
        string $importTarget,
        bool $isCorporateHeader,
        bool $forceExtract = false
    ): array {
        $warnings = [];
        $warningCodes = [];
        $skin = $features['glass'] ? 'modern' : ($isCorporateHeader ? 'corporate_v1' : 'default');
        $claimedNodes = new \SplObjectStorage();
        $mbbRoot = $this->findMobileBottomBarRoot($xpath);
        if ($mbbRoot instanceof DOMElement) {
            $claimedNodes->attach($mbbRoot);
        }

        $hasTopHeader = $this->hasTopHeaderMarkup($xpath, $root, $mbbRoot);
        $useTopBaseFallback = ! $forceExtract && (($importTarget === 'mobile_bottom_bar') || ! $hasTopHeader);

        $binding = [
            'skin' => $skin,
            'is_corporate_header' => $isCorporateHeader,
            'use_top_base_fallback' => $useTopBaseFallback,
            'mega_count' => 0,
            'mega_style' => [],
            'mbb_result' => [],
            'part_status' => [],
        ];

        if ($useTopBaseFallback) {
            $binding['part_status']['top_header'] = 'base_fallback';
            $warnings[] = 'منوی بالا در کد ورودی یافت نشد؛ استایل پایه (Base Style) به‌صورت مستقل روی منوی بالا اعمال شد.';
            $warningCodes[] = 'header.top_fallback';
        } else {
            $topbar = $this->extractHeaderTopbar($xpath, $root, $claimedNodes);
            $brand = $this->extractHeaderBrand($xpath, $root, $claimedNodes, $themeTokens, $combinedCss);
            $navLinks = $this->extractHeaderNavLinks($xpath, $root, $claimedNodes);
            $navStyle = $this->extractHeaderNavStyle($xpath, $root, $themeTokens, $combinedCss);
            $search = $this->extractHeaderSearch($xpath, $root, $claimedNodes);
            $buttons = $this->extractHeaderActions($xpath, $root, $claimedNodes, $themeTokens, $combinedCss);
            $darkToggle = $this->detectHeaderDarkToggle($xpath, $root);

            $direction = 'rtl';

            $cssDecls = $this->resolveHeaderCssDeclarations($xpath, $root, $combinedCss, $themeTokens);
            $bgColor = $this->inlineColor($root, 'background-color')
                ?? $this->inlineColor($root, 'background')
                ?? $this->compiler->resolveColor($scanClasses, 'bg', $themeTokens)
                ?? $cssDecls['bg_color']
                ?? ($features['dark'] ? '#0f172a' : '#ffffff');
            $textColor = $this->inlineColor($root, 'color')
                ?? $this->compiler->resolveColor($scanClasses, 'text', $themeTokens)
                ?? $cssDecls['text_color']
                ?? ($this->isDarkColor($bgColor) ? '#f8fafc' : '#111827');
            $borderColor = $this->inlineColor($root, 'border-color')
                ?? $this->compiler->resolveColor($scanClasses, 'border', $themeTokens)
                ?? $cssDecls['border_color'];
            $borderWidth = ($this->hasAnyClass($scanClasses, ['border-b', 'border']) || $cssDecls['border_width'] > 0) ? 1 : 0;

            $blur = $features['blur'] ?? 0;
            $radius = $this->compiler->resolveRadius($scanClasses, $themeTokens) ?? $cssDecls['radius'] ?? ($features['glass'] ? 16 : 0);
            $maxWidth = $this->maxWidth($scanClasses) ?? $cssDecls['max_width'] ?? 1280;
            $minHeight = $this->firstPositiveInt([
                $this->compiler->resolveSpacing($rootClasses, 'h', $themeTokens),
                $this->compiler->resolveSpacing($rootClasses, 'min-h', $themeTokens),
                $this->compiler->resolveSpacing($scanClasses, 'h', $themeTokens),
                $this->compiler->resolveSpacing($scanClasses, 'min-h', $themeTokens),
                $cssDecls['min_height'],
            ]) ?? 72;

            $shrinkHeight = $this->firstPositiveInt([
                $this->compiler->resolveSpacing($scanClasses, 'h', $themeTokens, '(?:group-)?data-(?:shrunk|\[shrunk=true\])'),
                $this->compiler->resolveSpacing($scanClasses, 'min-h', $themeTokens, '(?:group-)?data-(?:shrunk|\[shrunk=true\])'),
                $this->cssShrinkHeight($preparedCss),
            ]);
            $shrinkScale = $this->extractShrinkScale($this->allDocumentClasses($xpath, $root), $preparedCss);
            $shrinkOnScroll = (bool) $features['sticky'] && ($shrinkHeight !== null || $shrinkScale !== null || $features['shrink']);
            if ($shrinkOnScroll && $shrinkHeight === null) {
                $shrinkHeight = max(48, $minHeight - 16);
            }

            $scrolledBg = $this->compiler->resolveColor($scanClasses, 'bg', $themeTokens, '(?:group-)?data-(?:shrunk|\[shrunk=true\])');
            $scrolledShadow = $this->compiler->resolveShadow($scanClasses, $themeTokens, '(?:group-)?data-(?:shrunk|\[shrunk=true\])')
                ?? $this->compiler->resolveShadow($scanClasses, $themeTokens);

            [$transitionDuration, $transitionEasing] = $this->compiler->resolveTransition($scanClasses, $themeTokens);
            $headerShadow = $this->compiler->resolveShadow($rootClasses);
            $scrollProgress = $this->extractScrollProgress($xpath, $root, $cleanHtml, $preparedCss, $themeTokens);

            if ($isCorporateHeader && $navLinks === []) {
                $navLinks = SharedHeaderSchema::corporateNavLinks();
            }

            $megaCount = count(array_filter($navLinks, static fn (array $l): bool => ! empty($l['mega_enabled'])));
            $megaStyle = [];
            if ($megaCount > 0) {
                $megaStyle = $this->extractMegaPanelStyle($xpath, $root, $themeTokens, $combinedCss);
                $warnings[] = sprintf('%d آیتم مگامنو با ساختار ستون‌بندی استخراج شد.', $megaCount);
                $warningCodes[] = 'header.mega_menu';
            }

            if ($navLinks === []) {
                $warnings[] = 'هیچ لینک منویی داخل <ul> یا <nav> پیدا نشد.';
                $warningCodes[] = 'header.nav_links';
            } else {
                $warnings[] = sprintf('%d آیتم منو با حفظ حالت فعال/هاور استخراج شد.', count($navLinks));
                $warningCodes[] = 'header.nav_links';
            }

            $binding = array_replace($binding, [
                'topbar' => $topbar,
                'brand' => $brand,
                'nav_links' => $navLinks,
                'nav_style' => $navStyle,
                'search' => $search,
                'buttons' => $buttons,
                'dark_toggle' => $darkToggle,
                'direction' => $direction,
                'bg_color' => $bgColor,
                'text_color' => $textColor,
                'border_color' => $borderColor,
                'border_width' => $borderWidth,
                'blur' => $blur,
                'radius' => $radius,
                'max_width' => $maxWidth,
                'min_height' => $minHeight,
                'shrink_height' => $shrinkHeight,
                'shrink_scale' => $shrinkScale,
                'shrink_on_scroll' => $shrinkOnScroll,
                'scrolled_bg' => $scrolledBg,
                'scrolled_shadow' => $scrolledShadow,
                'transition_duration' => $transitionDuration,
                'transition_easing' => $transitionEasing,
                'header_shadow' => $headerShadow,
                'scroll_progress' => $scrollProgress,
                'menu_align' => $this->detectMenuAlign($xpath, $root),
                'menu_gap' => $navStyle['gap'] ?? 16,
                'mega_count' => $megaCount,
                'mega_style' => $megaStyle,
                'custom_class' => $this->isolatedSkinClass($rootIdAttr, $cleanHtml),
                'custom_css' => $this->stripMbbRulesFromTopHeaderCss($preparedCss),
                'resolved' => [
                    'bg_color' => $bgColor,
                    'text_color' => $textColor,
                    'border_bottom_width' => $borderWidth,
                    'border_bottom_color' => $borderColor ?? '',
                    'min_height' => max(32, min(240, $minHeight)),
                    'header_radius' => max(0, min(80, $radius)),
                    'header_shadow' => $headerShadow ? $this->shadowToStructured($headerShadow) : null,
                    'backdrop_blur' => $blur > 0 ? max(0, min(40, $blur)) : 0,
                    'glass_bg_opacity' => $features['glass'] ? (int) round(($this->sanitizer->colorAlpha($bgColor) ?: 0.8) * 100) : 52,
                    'glass_floating_top' => $features['glass'] ? 12 : 0,
                    'content_width' => $maxWidth >= 1400 ? 'full' : 'boxed',
                    'content_max_width' => max(600, min(2400, $maxWidth)),
                    'sticky' => (bool) $features['sticky'],
                    'shrink_on_scroll' => $shrinkOnScroll,
                    'sticky_shrink' => $shrinkOnScroll,
                    'shrink_height' => $shrinkHeight !== null ? max(32, min(160, $shrinkHeight)) : 56,
                    'shrink_logo_scale' => $shrinkScale ?? 80,
                    'scrolled_bg_color' => $scrolledBg ?? '',
                    'scrolled_box_shadow' => $scrolledShadow ? $this->shadowToStructured($scrolledShadow) : null,
                    'transition_duration' => $transitionDuration ?? 300,
                    'transition_easing' => $transitionEasing ?? 'ease-in-out',
                    'scroll_progress_enabled' => $scrollProgress['enabled'],
                    'scroll_progress_color' => $scrollProgress['color'],
                    'menu_color' => $navStyle['color'] ?? $textColor,
                    'menu_color_hover' => $navStyle['color_hover'] ?? '',
                    'menu_color_active' => $navStyle['color_active'] ?? '',
                    'menu_bg_active' => $navStyle['bg_active'] ?? '',
                    'pointer' => $navStyle['pointer'] ?? 'underline',
                    'menu_item_radius' => $navStyle['item_radius'] ?? 8,
                    'menu_gap' => $navStyle['gap'] ?? 16,
                ],
                'part_status' => ['top_header' => 'imported'],
            ]);
        }

        $binding['dom_has_search'] = $xpath->query('.//*[contains(@class,"search")]', $root)->length > 0;
        $binding['dom_has_dark'] = $xpath->query('.//*[contains(@class,"theme")]', $root)->length > 0;

        $mbbResult = $this->extractMobileBottomBar($xpath, $mbbRoot, $raw, $combinedCss, $themeTokens, $importTarget);
        $binding['mbb_result'] = $mbbResult;
        $binding['part_status']['mobile_bottom_bar'] = $mbbResult['status'];
        foreach ($mbbResult['warnings'] as $mbbWarn) {
            $warnings[] = $mbbWarn;
            $warningCodes[] = 'mobile_bottom_bar.fallback';
        }

        $binding['warnings'] = $warnings;
        $binding['warning_codes'] = $warningCodes;

        return $binding;
    }

    /** @return array<string, mixed> */
    private function emptyHeaderBindings(): array
    {
        return [
            'skin' => 'default',
            'is_corporate_header' => false,
            'use_top_base_fallback' => true,
            'mega_count' => 0,
            'mega_style' => [],
            'mbb_result' => [],
            'part_status' => ['top_header' => 'imported'],
            'warnings' => [],
            'warning_codes' => [],
            'dom_has_search' => false,
            'dom_has_dark' => false,
        ];
    }

    /** @return array<string, mixed> */
    private function buildFooterBindings(
        DOMXPath $xpath,
        ?DOMElement $root,
        array $rootClasses,
        string $cleanHtml,
        string $preparedCss,
        array $themeTokens
    ): array {
        $warnings = [];
        $claimed = new \SplObjectStorage();

        $logoSvg = '';
        $logoText = '';
        $brandEl = $this->firstByClass($xpath, ['brand', 'logo', 'footer-brand', 'site-brand'], $root);
        if (! $brandEl instanceof DOMElement && $root instanceof DOMElement) {
            $firstCol = $xpath->query('./div/*[1] | ./div[1]', $root)->item(0);
            if ($firstCol instanceof DOMElement && $xpath->query('.//ul', $firstCol)->length === 0) {
                $brandEl = $firstCol;
            }
        }

        if ($brandEl instanceof DOMElement) {
            $claimed->attach($brandEl);
            $svgNode = $xpath->query('.//*[local-name()="svg"]', $brandEl)->item(0);
            if ($svgNode instanceof DOMElement) {
                $logoSvg = $this->sanitizer->cleanSvg($this->outerHtml($svgNode));
            }
            $brandTextNode = $xpath->query('.//span[1] | .//strong[1] | .//a[1] | .//h2[1] | .//h3[1]', $brandEl)->item(0);
            $logoText = $brandTextNode instanceof DOMElement
                ? $this->text($brandTextNode, 80)
                : $this->directText($brandEl, 80);
            $descNode = $xpath->query('.//p[1]', $brandEl)->item(0);
            $tagline = $descNode instanceof DOMElement ? $this->text($descNode, 240) : '';
        } else {
            $tagline = '';
        }

        $socialLinks = $this->extractFooterSocialLinks($xpath, $root, $claimed);
        $newsletter = $this->extractFooterNewsletter($xpath, $root, $claimed);
        $columns = $this->extractFooterColumns($xpath, $root, $claimed);
        $copyright = $this->extractFooterCopyright($xpath, $root, $claimed);
        $legalLinks = $this->extractFooterLegalLinks($xpath, $root, $claimed);

        $direction = 'rtl';

        $bgColor = $this->inlineColor($root, 'background-color')
            ?? $this->inlineColor($root, 'background')
            ?? $this->compiler->resolveColor($rootClasses, 'bg', $themeTokens)
            ?? '#111827';
        $textColor = $this->inlineColor($root, 'color')
            ?? $this->compiler->resolveColor($rootClasses, 'text', $themeTokens)
            ?? ($this->isDarkColor($bgColor) ? '#e5e7eb' : '#111827');
        $linkColor = $this->firstDescendantColor($xpath, $root, 'text', $themeTokens, './/a') ?? '';
        $linkHoverColor = $this->firstDescendantColor($xpath, $root, 'text', $themeTokens, './/a', 'hover') ?? '';
        $borderTopColor = $this->inlineColor($root, 'border-top-color')
            ?? $this->compiler->resolveColor($rootClasses, 'border', $themeTokens)
            ?? '';

        $padY = $this->compiler->resolveSpacing($rootClasses, 'py', $themeTokens)
            ?? $this->compiler->resolveSpacing($rootClasses, 'p', $themeTokens)
            ?? 64;

        $colCount = max(1, min(6, count($columns) > 0 ? count($columns) + ($logoText !== '' || $tagline !== '' ? 1 : 0) : 3));

        $warnings[] = sprintf('فوتر با %d ستون لینک و %d شبکه اجتماعی تبدیل شد.', count($columns), count($socialLinks));

        return [
            'logo_text' => $logoText,
            'logo_svg' => $logoSvg,
            'tagline' => $tagline,
            'columns' => $columns,
            'social_links' => $socialLinks,
            'newsletter' => $newsletter,
            'copyright' => $copyright,
            'links' => $legalLinks,
            'direction' => $direction,
            'show_social' => $socialLinks !== [],
            'show_newsletter' => $newsletter['enabled'],
            'show_brand' => $logoText !== '' || $logoSvg !== '' || $tagline !== '',
            'show_columns' => $columns !== [],
            'show_bottom' => $copyright !== '' || $legalLinks !== [] || $socialLinks !== [],
            'layout_columns' => $colCount,
            'bg_color' => $bgColor,
            'text_color' => $textColor,
            'link_color' => $linkColor,
            'link_hover_color' => $linkHoverColor,
            'border_top' => $this->hasAnyClass($rootClasses, ['border-t', 'border']) || $borderTopColor !== '',
            'border_top_color' => $borderTopColor,
            'padding_top' => max(16, min(200, $padY)),
            'padding_bottom' => max(16, min(200, $padY)),
            'custom_css' => $preparedCss,
            'warnings' => $warnings,
            'warning_codes' => array_fill(0, count($warnings), 'footer.extracted'),
        ];
    }

    /** @return array<string, mixed> */
    private function emptyFooterBindings(): array
    {
        return ['warnings' => [], 'warning_codes' => [], 'custom_css' => ''];
    }

    /** @return array<string, mixed> */
    private function buildSectionBindings(
        DOMXPath $xpath,
        ?DOMElement $root,
        array $rootClasses,
        string $cleanHtml,
        string $preparedCss,
        array $themeTokens,
        string $combinedCss
    ): array {
        $innerRoot = $root instanceof DOMElement ? $root : $xpath->query('/html/body/*[1]')->item(0);
        $scanClasses = $this->allDocumentClasses($xpath, $root);
        $direction = 'rtl';

        $gradient = $this->compiler->resolveGradient($scanClasses, $themeTokens);
        $bgColor = $gradient
            ?? $this->inlineColor($root, 'background')
            ?? $this->inlineColor($root, 'background-color')
            ?? $this->compiler->resolveColor($rootClasses, 'bg', $themeTokens)
            ?? 'transparent';

        $padY = $this->compiler->resolveSpacing($rootClasses, 'py', $themeTokens)
            ?? $this->compiler->resolveSpacing($rootClasses, 'p', $themeTokens);
        $padding = match (true) {
            $padY === null => 'md',
            $padY <= 16 => 'sm',
            $padY >= 64 => 'xl',
            $padY >= 40 => 'lg',
            default => 'md',
        };

        $nestedBlocks = $this->decomposeSectionIntoNestedBlocks($xpath, $innerRoot, $themeTokens, $direction, $combinedCss);

        if ($nestedBlocks === []) {
            $innerHtml = $innerRoot instanceof DOMElement ? $this->innerHtml($innerRoot) : $cleanHtml;
            $nestedBlocks = [[
                'id' => 'rt_' . substr(md5($innerHtml), 0, 8),
                'type' => 'rich_text',
                'props' => ['content' => $innerHtml],
            ]];
        }

        return [
            'direction' => $direction,
            'padding' => $padding,
            'background' => $bgColor,
            'container' => $this->hasAnyClass($scanClasses, ['container', 'mx-auto', 'max-w-7xl', 'max-w-6xl']),
            'custom_css' => $preparedCss,
            'blocks' => $nestedBlocks,
            'warnings' => [],
            'warning_codes' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function emptySectionBindings(string $preparedCss = ''): array
    {
        return [
            'direction' => 'rtl',
            'padding' => 'md',
            'background' => 'transparent',
            'container' => false,
            'custom_css' => $preparedCss,
            'blocks' => [],
            'warnings' => [],
            'warning_codes' => [],
        ];
    }

    /** @return list<\SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic> */
    private function diagnosticsFromBinding(string $kind, array $binding): array
    {
        $warnings = is_array($binding['warnings'] ?? null) ? $binding['warnings'] : [];
        $codes = is_array($binding['warning_codes'] ?? null) ? $binding['warning_codes'] : [];
        $diagnostics = [];
        foreach (array_values($warnings) as $i => $message) {
            $diagnostics[] = \SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic::warning(
                (string) ($codes[$i] ?? ($kind . '.extracted')),
                (string) $message,
            );
        }

        return $diagnostics;
    }



    public function hasCorporateHeaderIdentity(DOMXPath $xpath, ?DOMElement $root, string $html): bool
    {
        $markers = [
            'tb-nav-header--corporate-v1',
            'tb-corp-topbar',
            'tb-corp-nav-list',
            'tb-corp-brand',
            'data-tb-asset-id="header-corporate-v1"',
            'data-tb-base-id="header-corporate-v1"',
        ];
        foreach ($markers as $marker) {
            if (str_contains($html, $marker)) {
                return true;
            }
        }

        if (! $root instanceof DOMElement) {
            return false;
        }

        $identity = strtolower(trim($root->getAttribute('data-tb-asset-id') . ' ' . $root->getAttribute('data-tb-base-id')));
        if (str_contains($identity, 'header-corporate-v1')) {
            return true;
        }

        $class = ' ' . strtolower($root->getAttribute('class')) . ' ';
        if (str_contains($class, ' tb-nav-header--corporate-v1 ')) {
            return true;
        }

        // The parsed root may be an inner section; inspect only this header
        // subtree for the distinctive corporate skin classes/asset identity.
        $nodes = $xpath->query('.//*[@data-tb-asset-id="header-corporate-v1" or contains(concat(" ", normalize-space(@class), " "), " tb-nav-header--corporate-v1 ") or contains(concat(" ", normalize-space(@class), " "), " tb-corp-nav-list ")]', $root);

        return $nodes !== false && $nodes->length > 0;
    }

    public function decomposeSectionIntoNestedBlocks(
        DOMXPath $xpath,
        ?DOMElement $scope,
        array $themeTokens,
        string $direction,
        string $combinedCss
    ): array {
        if (! $scope instanceof DOMElement) {
            return [];
        }

        // Locate repeated card grid / flex container first.
        $cardGrids = $this->findRepeatedCardGrids($xpath, $scope);
        $hasBadge = $this->findEyebrowBadge($xpath, $scope) !== null;
        $hasH1 = $xpath->query('.//h1', $scope)->length > 0;
        $ctaButtons = $this->findSectionCtaButtons($xpath, $scope, $cardGrids, $themeTokens, $combinedCss);

        // Simple <h2><p>...</p> sections without card grids, hero H1, eyebrow badges, or button groups
        // stay as canonical rich_text for 1:1 markup preservation.
        if ($cardGrids === [] && ! $hasBadge && ! $hasH1 && count($ctaButtons) === 0) {
            return [];
        }

        $blocks = [];
        $claimed = new \SplObjectStorage();

        // Mark card grids so hero heading/CTA extractors don't swallow card content.
        foreach ($cardGrids as $gridInfo) {
            $claimed->attach($gridInfo['container']);
            foreach ($gridInfo['cards'] as $cardNode) {
                $claimed->attach($cardNode);
            }
        }

        // 1) Eyebrow / Badge
        $badgeEl = $this->findEyebrowBadge($xpath, $scope);
        if ($badgeEl instanceof DOMElement && ! $this->isInsideClaimed($badgeEl, $claimed)) {
            $claimed->attach($badgeEl);
            $blocks[] = [
                'id' => 'bdg_' . substr(md5($badgeEl->textContent), 0, 6),
                'type' => 'badge',
                'props' => ['text' => $this->text($badgeEl, 60), 'style' => 'primary'],
            ];
        }

        // 2) Section / Hero Headings & Lead paragraphs outside card grids
        foreach ($xpath->query('.//h1 | .//h2', $scope) as $headingNode) {
            if (! $headingNode instanceof DOMElement || $this->isInsideClaimed($headingNode, $claimed)) {
                continue;
            }
            $text = $this->text($headingNode, 200);
            if ($text === '') {
                continue;
            }
            $claimed->attach($headingNode);
            $classes = $this->classTokens($headingNode);
            $color = $this->inlineColor($headingNode, 'color')
                ?? $this->compiler->resolveColor($classes, 'text', $themeTokens);
            $blocks[] = [
                'id' => 'hdg_' . substr(md5($text), 0, 6),
                'type' => 'heading',
                'props' => array_filter([
                    'text' => $text,
                    'tag' => strtolower($headingNode->tagName),
                    'align' => $this->hasAnyClass($classes, ['text-center', 'mx-auto']) ? 'center' : 'start',
                    '_style' => $color ? ['typography' => ['color' => $color]] : null,
                ], fn ($v) => $v !== null),
            ];
            break; // main hero/section headline first
        }

        foreach ($xpath->query('.//p', $scope) as $pNode) {
            if (! $pNode instanceof DOMElement || $this->isInsideClaimed($pNode, $claimed)) {
                continue;
            }
            $text = $this->text($pNode, 500);
            if ($text === '' || mb_strlen($text) < 4) {
                continue;
            }
            $claimed->attach($pNode);
            $classes = $this->classTokens($pNode);
            $color = $this->inlineColor($pNode, 'color')
                ?? $this->compiler->resolveColor($classes, 'text', $themeTokens);
            $blocks[] = [
                'id' => 'txt_' . substr(md5($text), 0, 6),
                'type' => 'text',
                'props' => array_filter([
                    'content' => $text,
                    'align' => $this->hasAnyClass($classes, ['text-center', 'mx-auto']) ? 'center' : 'start',
                    '_style' => $color ? ['typography' => ['color' => $color]] : null,
                ], fn ($v) => $v !== null),
            ];
            break; // lead subtitle
        }

        // 3) Section CTA buttons
        if ($ctaButtons !== []) {
            $blocks[] = [
                'id' => 'btns_' . substr(md5((string) json_encode($ctaButtons)), 0, 6),
                'type' => 'button_list',
                'props' => array_replace(BlockRegistry::fullDefaultProps('button_list'), [
                    'items' => $ctaButtons,
                    'layout' => 'row',
                    'align' => $this->hasAnyClass($this->classTokens($scope), ['text-center']) ? 'center' : 'start',
                    'direction' => $direction,
                ]),
            ];
        }

        // 4) Repeated Feature Cards Grid
        foreach ($cardGrids as $gIdx => $gridInfo) {
            $gridClasses = $this->classTokens($gridInfo['container']);
            $cols = $gridInfo['columns'];
            $cardBlocks = [];
            foreach ($gridInfo['cards'] as $cIdx => $cardNode) {
                $cardClasses = $this->classTokens($cardNode);
                $cardTitle = '';
                $tNode = $xpath->query('.//h3 | .//h4 | .//h2 | .//strong[1]', $cardNode)->item(0);
                if ($tNode instanceof DOMElement) {
                    $cardTitle = $this->text($tNode, 120);
                }
                $cardDesc = '';
                $pNode = $xpath->query('.//p[1]', $cardNode)->item(0);
                if ($pNode instanceof DOMElement) {
                    $cardDesc = $this->text($pNode, 400);
                }
                $cardLink = '';
                $aNode = $xpath->query('.//a[@href][1]', $cardNode)->item(0);
                if ($aNode instanceof DOMElement) {
                    $cardLink = $this->sanitizer->sanitizeUrl($aNode->getAttribute('href'), '');
                }
                $svgEl = $xpath->query('.//*[local-name()="svg"][1]', $cardNode)->item(0);
                $svgSnapshot = $svgEl instanceof DOMElement
                    ? $this->sanitizer->cleanSvg($this->outerHtml($svgEl))
                    : '';

                $cardBg = $this->inlineColor($cardNode, 'background-color')
                    ?? $this->compiler->resolveColor($cardClasses, 'bg', $themeTokens);
                $cardText = $this->inlineColor($cardNode, 'color')
                    ?? $this->compiler->resolveColor($cardClasses, 'text', $themeTokens);
                $cardRadius = $this->compiler->resolveRadius($cardClasses, $themeTokens);
                $cardShadow = $this->compiler->resolveShadow($cardClasses);

                $cardStyle = [];
                if ($cardBg !== null) {
                    $cardStyle['background'] = ['color' => $cardBg];
                }
                if ($cardText !== null) {
                    $cardStyle['typography'] = ['color' => $cardText];
                }
                if ($cardRadius !== null || $cardShadow !== null) {
                    $cardStyle['layout'] = array_filter([
                        'radius' => $cardRadius !== null ? ($cardRadius >= 16 ? 'lg' : ($cardRadius >= 8 ? 'md' : 'sm')) : null,
                        'shadow' => $cardShadow !== null ? 'md' : null,
                    ]);
                }
                $hasHover = preg_match('/(?:hover:|transition)/', implode(' ', $cardClasses)) === 1;
                if ($hasHover) {
                    $cardStyle['effects'] = ['hover' => 'lift'];
                }

                $cardBlocks[] = [
                    'id' => "card_{$gIdx}_{$cIdx}_" . substr(md5($cardTitle . $cardDesc), 0, 6),
                    'type' => 'icon_box',
                    'props' => array_filter([
                        'icon' => $svgSnapshot !== '' ? '' : 'sparkles',
                        'svg_snapshot' => $svgSnapshot,
                        'title' => $cardTitle,
                        'text' => $cardDesc,
                        'link' => $cardLink,
                        'align' => $this->hasAnyClass($cardClasses, ['text-center']) ? 'center' : 'start',
                        'style' => 'card',
                        '_style' => $cardStyle !== [] ? $cardStyle : null,
                    ], fn ($v) => $v !== null),
                ];
            }

            $blocks[] = [
                'id' => "grid_{$gIdx}_" . substr(md5((string) count($cardBlocks)), 0, 6),
                'type' => 'grid',
                'props' => [
                    'columns' => $cols,
                    'gap' => $this->hasAnyClass($gridClasses, ['gap-8', 'gap-10', 'gap-12']) ? 'lg' : 'md',
                    'blocks' => $cardBlocks,
                ],
            ];
        }

        return $blocks;
    }

    public function extractHeaderBrand(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed, array $themeTokens, string $combinedCss = ''): array
    {
        $brand = [
            'logo_text' => '',
            'logo_alt' => '',
            'logo_url' => '/',
            'logo_image' => '',
            'mobile_logo' => '',
            'logo_svg' => '',
            'tagline' => '',
            'badge_bg' => '',
            'badge_color' => '',
            'badge_radius' => 8,
            'badge_size' => 32,
        ];

        $scope = $root;
        $candidate = $this->firstByClass($xpath, ['brand', 'logo', 'site-brand', 'navbar-brand'], $scope);

        if (! $candidate instanceof DOMElement && $scope instanceof DOMElement) {
            $prefixed = $xpath->query('.//*[contains(@class,"-brand") or contains(@class,"__brand") or contains(@class,"-logo") or contains(@class,"__logo")][not(ancestor::nav) and not(ancestor::*[contains(@class,"utility") or contains(@class,"topbar") or contains(@class,"top-bar") or contains(@class,"drawer") or contains(@class,"mega")])]', $scope);
            if ($prefixed !== false) {
                foreach ($prefixed as $el) {
                    if ($el instanceof DOMElement && ! $this->hasAnyClass($this->classTokens($el), ['logo-box', 'logo-icon', 'logo-mark', 'brand-mark'])) {
                        $candidate = $el;
                        break;
                    }
                }
            }
        }

        // If no explicit .brand/.logo class, look for the first non-contact <a> outside <ul>/<nav>/utility/topbar.
        if (! $candidate instanceof DOMElement) {
            $outsideLinks = $xpath->query('.//a[not(ancestor::ul) and not(ancestor::nav) and not(ancestor::*[contains(@class,"utility") or contains(@class,"topbar") or contains(@class,"top-bar")])]', $scope);
            if ($outsideLinks !== false) {
                foreach ($outsideLinks as $firstA) {
                    if (! $firstA instanceof DOMElement || $this->hasButtonStyling($firstA)) {
                        continue;
                    }
                    $href = strtolower(trim($firstA->getAttribute('href')));
                    if (str_starts_with($href, 'tel:') || str_starts_with($href, 'mailto:')) {
                        continue;
                    }
                    $candidate = $firstA;
                    break;
                }
            }
        }

        // Still check first <a> inside header even if directly inside a flex row before <nav>.
        if (! $candidate instanceof DOMElement && $scope instanceof DOMElement) {
            foreach ($xpath->query('.//a[@href]', $scope) as $a) {
                if (! $a instanceof DOMElement) {
                    continue;
                }
                if ($xpath->query('./ancestor::ul | ./ancestor::nav', $a)->length > 0) {
                    continue;
                }
                $hasSvgOrImg = $xpath->query('.//*[local-name()="svg" or local-name()="img"]', $a)->length > 0;
                $href = trim($a->getAttribute('href'));
                if ($hasSvgOrImg || $href === '/' || $href === '#home' || $href === '#top') {
                    $candidate = $a;
                    break;
                }
            }
        }

        if (! $candidate instanceof DOMElement) {
            return $brand;
        }

        $claimed->attach($candidate);
        foreach ($xpath->query('.//a', $candidate) as $nestedA) {
            if ($nestedA instanceof DOMElement) {
                $claimed->attach($nestedA);
            }
        }

        if (strtolower($candidate->tagName) === 'a' && $candidate->hasAttribute('href')) {
            $brand['logo_url'] = $this->sanitizer->sanitizeUrl($candidate->getAttribute('href'), '/');
        } else {
            $link = $xpath->query('.//a[@href][1]', $candidate)->item(0);
            if ($link instanceof DOMElement) {
                $brand['logo_url'] = $this->sanitizer->sanitizeUrl($link->getAttribute('href'), '/');
            }
        }

        $img = $xpath->query('.//img[1]', $candidate)->item(0);
        if ($img instanceof DOMElement) {
            $brand['logo_image'] = $this->sanitizer->sanitizeUrl($img->getAttribute('src'), '');
            $brand['logo_alt'] = $this->sanitizer->cleanText($img->getAttribute('alt'), 120);
        }

        $brand['mobile_logo'] = '';
        $mobileImg = null;
        if ($scope instanceof DOMElement) {
            foreach ([
                './/*[contains(@class,"mobile-logo") or contains(@class,"logo-mobile") or contains(@class,"brand-mobile") or contains(@class,"mobile-brand")]//img[1]',
                './/img[contains(@class,"mobile-logo") or contains(@class,"logo-mobile") or contains(@class,"mobile-brand")][1]',
                './/*[contains(@class,"mobile-drawer") or contains(@class,"mobile-menu") or contains(@class,"offcanvas")]//*[contains(@class,"logo") or contains(@class,"brand")]//img[1]',
            ] as $mobileXpath) {
                $found = $xpath->query($mobileXpath, $scope);
                if ($found !== false && $found->length > 0 && $found->item(0) instanceof DOMElement) {
                    $mobileImg = $found->item(0);
                    break;
                }
            }
        }
        if ($mobileImg instanceof DOMElement) {
            $brand['mobile_logo'] = $this->sanitizer->sanitizeUrl($mobileImg->getAttribute('src'), '');
        }

        $svg = $xpath->query('.//*[local-name()="svg"][1]', $candidate)->item(0);
        if ($svg instanceof DOMElement) {
            $brand['logo_svg'] = $this->sanitizer->cleanSvg($this->outerHtml($svg));
            $badgeHolder = $svg->parentNode instanceof DOMElement ? $svg->parentNode : $svg;
            $badgeClasses = $this->classTokens($badgeHolder);
            $badgeDecls = ($combinedCss !== '' && $badgeClasses !== [])
                ? $this->compiler->extractRuleDeclarations($combinedCss, array_map(static fn (string $c): string => '.' . $c, $badgeClasses), $themeTokens)
                : [];
            $brand['badge_bg'] = $this->inlineColor($badgeHolder, 'background-color')
                ?? $this->compiler->resolveColor($badgeClasses, 'bg', $themeTokens)
                ?? $this->extractCssColorDecl($badgeDecls, ['background-color', 'background'])
                ?? '';
            $brand['badge_color'] = $this->inlineColor($badgeHolder, 'color')
                ?? $this->compiler->resolveColor($badgeClasses, 'text', $themeTokens)
                ?? $this->extractCssColorDecl($badgeDecls, ['color'])
                ?? '';
            $rad = $this->compiler->resolveRadius($badgeClasses, $themeTokens);
            if ($rad !== null) {
                $brand['badge_radius'] = max(0, min(48, $rad));
            }
            $size = $this->compiler->resolveSpacing($badgeClasses, 'w', $themeTokens)
                ?? $this->compiler->resolveSpacing($badgeClasses, 'h', $themeTokens);
            if ($size !== null) {
                $brand['badge_size'] = max(16, min(80, $size));
            }
        }

        $brand['logo_text'] = $this->textWithoutSvgOrHidden($candidate, 80);

        return $brand;
    }

    public function isInsideMegaPanel(DOMElement $el): bool
    {
        $curr = $el->parentNode;
        while ($curr instanceof DOMElement) {
            $cls = ' ' . strtolower($curr->getAttribute('class')) . ' ';
            $role = strtolower(trim($curr->getAttribute('role')));
            if ($role === 'menu'
                || str_contains($cls, 'mm-panel')
                || str_contains($cls, '__panel')
                || str_contains($cls, '-panel')
                || str_contains($cls, '__sections')
                || str_contains($cls, '__section')
                || str_contains($cls, '__cols')
                || str_contains($cls, '__tiles')
                || str_contains($cls, 'mega-menu')
                || str_contains($cls, 'megamenu')
                || str_contains($cls, 'mega-panel')
                || str_contains($cls, 'mega-drawer')
                || str_contains($cls, 'dropdown-menu')) {
                return true;
            }
            $curr = $curr->parentNode;
        }

        return false;
    }

    public function findDirectNavTrigger(DOMXPath $xpath, DOMElement $li, \SplObjectStorage $claimed): ?DOMElement
    {
        $candidates = $xpath->query('.//a[@href] | .//button', $li);
        if ($candidates === false) {
            return null;
        }
        foreach ($candidates as $node) {
            if (! $node instanceof DOMElement || $this->isInsideClaimed($node, $claimed)) {
                continue;
            }
            // Must not be inside a nested <ul> or megamenu panel inside this <li>
            $nested = false;
            $curr = $node->parentNode;
            while ($curr instanceof DOMElement && $curr !== $li) {
                $tag = strtolower($curr->tagName);
                $cls = ' ' . strtolower($curr->getAttribute('class')) . ' ';
                if ($tag === 'ul'
                    || str_contains($cls, 'mm-panel')
                    || str_contains($cls, 'mega-menu')
                    || str_contains($cls, 'megamenu')
                    || str_contains($cls, 'mega-panel')
                    || str_contains($cls, 'dropdown-menu')
                    || strtolower(trim($curr->getAttribute('role'))) === 'menu') {
                    $nested = true;
                    break;
                }
                $curr = $curr->parentNode;
            }
            if (! $nested) {
                return $node;
            }
        }

        return null;
    }

    public function findMegaPanelForItem(DOMXPath $xpath, DOMElement $root, ?DOMElement $li, DOMElement $trigger): ?DOMElement
    {
        // 1) Prefer section-specific targeting attributes (e.g. data-mm12-for, data-for, data-section, data-tab)
        //    before shared container attributes like aria-controls="mm-12-panel".
        $sectionAttrs = ['data-for', 'data-section', 'data-tab', 'data-panel-target', 'data-mega-section'];
        if ($trigger->hasAttributes()) {
            foreach ($trigger->attributes as $attrNode) {
                if (preg_match('/^data-[a-z0-9_-]*for$/i', $attrNode->nodeName) === 1 && ! in_array($attrNode->nodeName, $sectionAttrs, true)) {
                    $sectionAttrs[] = $attrNode->nodeName;
                }
            }
        }
        foreach (array_merge($sectionAttrs, ['aria-controls', 'data-target', 'data-panel', 'data-mega-panel']) as $attr) {
            $targetId = ltrim(trim($trigger->getAttribute($attr)), '#');
            if ($targetId === '') {
                continue;
            }
            $escapedId = str_replace('"', '', $targetId);
            $panel = $xpath->query('.//*[@id="' . $escapedId . '"]', $root)->item(0)
                ?? $xpath->query('//*[@id="' . $escapedId . '"]')->item(0);
            if ($panel instanceof DOMElement && $panel !== $trigger) {
                return $panel;
            }
        }

        if ($li instanceof DOMElement) {
            $panel = $xpath->query('./*[contains(@class,"mm-panel") or contains(@class,"__panel") or contains(@class,"-panel") or contains(@class,"mega-menu") or contains(@class,"megamenu") or contains(@class,"mega-panel") or contains(@class,"dropdown-menu") or @role="menu"] | ./ul', $li)->item(0);
            if ($panel instanceof DOMElement) {
                return $panel;
            }
            $deepPanel = $xpath->query('.//*[contains(@class,"mm-panel") or contains(@class,"__panel") or contains(@class,"-panel") or contains(@class,"mega-menu") or contains(@class,"megamenu") or contains(@class,"mega-panel") or contains(@class,"dropdown-menu")]', $li)->item(0);
            if ($deepPanel instanceof DOMElement) {
                return $deepPanel;
            }
        }

        return null;
    }

    public function extractMegaColumnsFromPanel(DOMXPath $xpath, DOMElement $panel): array
    {
        $columns = [];
        $candidates = $xpath->query('.//div | .//section | .//ul', $panel);
        $colNodes = [];
        if ($candidates !== false) {
            foreach ($candidates as $node) {
                if ($node instanceof DOMElement && $this->isMegaColumnNode($node, $panel)) {
                    $colNodes[] = $node;
                }
            }
        }

        if ($colNodes !== []) {
            $usedLinks = new \SplObjectStorage();
            foreach ($colNodes as $colNode) {
                // Skip container wrappers that enclose other matched column nodes.
                $hasNestedCol = false;
                foreach ($colNodes as $other) {
                    if ($other !== $colNode && $this->isDescendantOf($other, $colNode)) {
                        $hasNestedCol = true;
                        break;
                    }
                }
                if ($hasNestedCol) {
                    continue;
                }

                $links = $xpath->query('.//a[@href]', $colNode);
                if ($links === false || $links->length === 0) {
                    continue;
                }
                $titleNode = $xpath->query('.//h2 | .//h3 | .//h4 | .//h5 | .//*[contains(@class,"col-head") or contains(@class,"col-title") or contains(@class,"title") or contains(@class,"heading")]', $colNode)->item(0);
                $title = $titleNode instanceof DOMElement ? $this->textWithoutSvgOrHidden($titleNode, 40) : '';

                $colItems = [];
                foreach ($links as $a) {
                    if (! $a instanceof DOMElement || $usedLinks->contains($a)) {
                        continue;
                    }
                    $label = $this->extractMegaLinkLabel($a, 60);
                    if ($label === '') {
                        continue;
                    }
                    $usedLinks->attach($a);
                    $item = [
                        'label' => $label,
                        'url' => $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '#'),
                    ];
                    $itemImg = $xpath->query('.//img[1]', $a)->item(0);
                    if ($itemImg instanceof DOMElement) {
                        $itemImageUrl = $this->sanitizer->sanitizeUrl($itemImg->getAttribute('src'), '');
                        if ($itemImageUrl !== '') {
                            $item['image'] = $itemImageUrl;
                        }
                    }
                    $colItems[] = $item;
                }
                if ($colItems !== []) {
                    $col = [
                        'title' => $title,
                        'items' => $colItems,
                    ];
                    $colImg = $xpath->query('.//img[1]', $colNode)->item(0);
                    if ($colImg instanceof DOMElement) {
                        $colImageUrl = $this->sanitizer->sanitizeUrl($colImg->getAttribute('src'), '');
                        if ($colImageUrl !== '') {
                            $col['image'] = $colImageUrl;
                        }
                    }
                    $columns[] = $col;
                }
            }
        }

        if ($columns === []) {
            $allLinks = $xpath->query('.//a[@href]', $panel);
            $flatItems = [];
            if ($allLinks !== false) {
                foreach ($allLinks as $a) {
                    if (! $a instanceof DOMElement) {
                        continue;
                    }
                    $label = $this->extractMegaLinkLabel($a, 60);
                    if ($label === '') {
                        continue;
                    }
                    $flatItem = [
                        'label' => $label,
                        'url' => $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '#'),
                    ];
                    $flatImg = $xpath->query('.//img[1]', $a)->item(0);
                    if ($flatImg instanceof DOMElement) {
                        $flatImageUrl = $this->sanitizer->sanitizeUrl($flatImg->getAttribute('src'), '');
                        if ($flatImageUrl !== '') {
                            $flatItem['image'] = $flatImageUrl;
                        }
                    }
                    $flatItems[] = $flatItem;
                }
            }
            if ($flatItems !== []) {
                $chunkSize = count($flatItems) > 6 ? (int) ceil(count($flatItems) / 3) : max(1, count($flatItems));
                foreach (array_chunk($flatItems, $chunkSize) as $idx => $chunk) {
                    $columns[] = [
                        'title' => count($flatItems) > 6 ? 'دسته ' . ($idx + 1) : '',
                        'items' => $chunk,
                    ];
                }
            }
        }

        return $columns;
    }

    public function isMegaColumnNode(DOMElement $node, DOMElement $panel): bool
    {
        if (strtolower($node->tagName) === 'ul' && $node->parentNode === $panel) {
            return true;
        }
        foreach ($this->classTokens($node) as $token) {
            $lower = strtolower($token);
            if (preg_match('/(?:^|[-_])(?:cols|columns|col-head|col-title|col-header|links|sections|rail)$/i', $lower) === 1) {
                continue;
            }
            if (preg_match('/(?:^|[-_])(?:col|column|group|tiles|tile-list)(?:[-_]\d+)?$/i', $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    public function extractMegaLinkLabel(DOMElement $a, int $limit = 60): string
    {
        $parts = [];
        foreach ($a->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $t = trim((string) $child->textContent);
                if ($t !== '') {
                    $parts[] = $t;
                }
                continue;
            }
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if ($tag === 'svg' || $child->getAttribute('aria-hidden') === 'true') {
                    continue;
                }
                $t = $this->textWithoutSvgOrHidden($child, $limit);
                if ($t !== '') {
                    $parts[] = $t;
                }
            }
        }
        if (count($parts) > 1) {
            return $this->sanitizer->cleanText(implode(' — ', $parts), $limit);
        }

        return $this->textWithoutSvgOrHidden($a, $limit);
    }

    public function extractMegaPanelStyle(DOMXPath $xpath, DOMElement $root, array $themeTokens, string $combinedCss = ''): array
    {
        $panel = $xpath->query('.//*[contains(@class,"mm-panel") or contains(@class,"__panel") or contains(@class,"-panel") or contains(@class,"mega-menu") or contains(@class,"megamenu") or contains(@class,"mega-panel")]', $root)->item(0);
        if (! $panel instanceof DOMElement) {
            return [];
        }
        $classes = $this->classTokens($panel);
        $scan = $this->headerScanClasses($xpath, $panel, $classes);

        $panelDecls = $this->compiler->extractRuleDeclarations($combinedCss, array_map(static fn (string $c): string => '.' . $c, $classes), $themeTokens);
        $bg = $this->inlineColor($panel, 'background-color')
            ?? $this->inlineColor($panel, 'background')
            ?? $this->compiler->resolveColor($scan, 'bg', $themeTokens)
            ?? $this->extractCssColorDecl($panelDecls, ['background-color', 'background']);
        if (($bg === null || $bg === '') && isset($themeTokens['all']['--mm-12-solid'])) {
            $bg = $this->sanitizer->cleanColor($themeTokens['all']['--mm-12-solid']);
        }
        if (($bg === null || $bg === '') && $combinedCss !== '') {
            $shellDecls = $this->compiler->extractRuleDeclarations($combinedCss, ['.mm-12__shell', '.mm-12'], $themeTokens);
            $bg = $this->extractCssColorDecl($shellDecls, ['background-color', 'background']);
        }
        $border = $this->inlineColor($panel, 'border-color')
            ?? $this->compiler->resolveColor($scan, 'border', $themeTokens)
            ?? $this->extractCssBorderColor($panelDecls);
        if (($border === null || $border === '') && isset($themeTokens['all']['--mm-12-line'])) {
            $border = $this->sanitizer->cleanColor($themeTokens['all']['--mm-12-line']);
        }

        $linkNodes = $xpath->query('.//a[@href]', $panel);
        $linkSelectors = [];
        if ($linkNodes !== false && $linkNodes->length > 0 && $linkNodes->item(0) instanceof DOMElement) {
            $firstLink = $linkNodes->item(0);
            foreach ($this->classTokens($firstLink) as $c) {
                $linkSelectors[] = '.' . $c;
            }
            if ($firstLink->parentNode instanceof DOMElement && $firstLink->parentNode->parentNode instanceof DOMElement) {
                foreach ($this->classTokens($firstLink->parentNode->parentNode) as $pc) {
                    $linkSelectors[] = '.' . $pc . ' a';
                }
            }
        }
        $linkDecls = $this->compiler->extractRuleDeclarations($combinedCss, $linkSelectors, $themeTokens);
        $linkColor = $this->firstDescendantColor($xpath, $panel, 'text', $themeTokens, './/a[@href]')
            ?? $this->extractCssColorDecl($linkDecls, ['color']);

        $titleNodes = $xpath->query('.//h3 | .//h4 | .//*[contains(@class,"col-head") or contains(@class,"title")]', $panel);
        $titleSelectors = [];
        if ($titleNodes !== false && $titleNodes->length > 0 && $titleNodes->item(0) instanceof DOMElement) {
            foreach ($this->classTokens($titleNodes->item(0)) as $tc) {
                $titleSelectors[] = '.' . $tc;
            }
        }
        $titleDecls = $this->compiler->extractRuleDeclarations($combinedCss, $titleSelectors, $themeTokens);
        $titleColor = $this->firstDescendantColor($xpath, $panel, 'text', $themeTokens, './/h3 | .//h4 | .//*[contains(@class,"title")]')
            ?? $this->extractCssColorDecl($titleDecls, ['color']);

        return array_filter([
            'mega_bg' => $bg,
            'mega_border_color' => $border,
            'mega_link_color' => $linkColor,
            'mega_title_color' => $titleColor,
        ], static fn ($v): bool => $v !== null && $v !== '');
    }

    public function extractHeaderNavStyle(DOMXPath $xpath, ?DOMElement $root, array $themeTokens, string $combinedCss = ''): array
    {
        $style = [
            'gap' => null,
            'color' => null,
            'color_hover' => null,
            'color_active' => null,
            'bg_active' => null,
            'pointer' => 'underline',
            'item_radius' => null,
        ];

        $list = $xpath->query('.//ul[1] | .//nav[1]', $root)->item(0);
        if ($list instanceof DOMElement) {
            $style['gap'] = $this->compiler->resolveSpacing($this->classTokens($list), 'gap', $themeTokens);
        }

        $navLinkNodes = $xpath->query('.//ul//a | .//nav//a | .//nav//button', $root);
        if ($navLinkNodes === false) {
            return $style;
        }

        $linkSelectors = [];
        foreach ($navLinkNodes as $a) {
            if (! $a instanceof DOMElement || $this->isInsideMegaPanel($a)) {
                continue;
            }
            $classes = $this->classTokens($a);
            foreach ($classes as $c) {
                $linkSelectors[] = '.' . $c;
                $linkSelectors[] = '.' . $c . '[aria-expanded="true"]';
                $linkSelectors[] = '.' . $c . ':hover';
            }
            $style['color'] ??= $this->compiler->resolveColor($classes, 'text', $themeTokens);
            $style['color_hover'] ??= $this->compiler->resolveColor($classes, 'text', $themeTokens, 'hover');

            $isActive = in_array(strtolower($a->getAttribute('aria-current')), ['page', 'true'], true)
                || $this->hasAnyClass($classes, ['active', 'is-active', 'current']);
            if ($isActive) {
                $style['color_active'] = $this->compiler->resolveColor($classes, 'text', $themeTokens, 'aria-current[^:]*')
                    ?? $this->compiler->resolveColor($classes, 'text', $themeTokens);
                $style['bg_active'] = $this->compiler->resolveColor($classes, 'bg', $themeTokens, 'aria-current[^:]*')
                    ?? $this->compiler->resolveColor($classes, 'bg', $themeTokens);
                $rad = $this->compiler->resolveRadius($classes, $themeTokens);
                if ($rad !== null) {
                    $style['item_radius'] = $rad;
                    $style['pointer'] = $rad >= 16 || $this->hasAnyClass($classes, ['rounded-full', 'rounded-lg', 'rounded-md']) ? 'pill' : 'background';
                }
            } elseif ($this->hasAnyClass($classes, ['aria-current:bg-', 'hover:bg-']) || str_contains(implode(' ', $classes), 'aria-current:bg-')) {
                $style['bg_active'] ??= $this->compiler->resolveColor($classes, 'bg', $themeTokens, 'aria-current[^:]*');
                $style['color_active'] ??= $this->compiler->resolveColor($classes, 'text', $themeTokens, 'aria-current[^:]*');
                if ($this->hasAnyClass($classes, ['rounded-full'])) {
                    $style['pointer'] = 'pill';
                }
            }
        }

        if ($combinedCss !== '' && $linkSelectors !== []) {
            $linkSelectors = array_values(array_unique($linkSelectors));
            $baseSelectors = array_values(array_filter($linkSelectors, static fn (string $s): bool => ! str_contains($s, '[')));
            $activeSelectors = array_values(array_filter($linkSelectors, static fn (string $s): bool => str_contains($s, '[aria-expanded="true"]')));
            $baseDecls = $this->compiler->extractRuleDeclarations($combinedCss, $baseSelectors, $themeTokens);
            $activeDecls = $this->compiler->extractRuleDeclarations($combinedCss, $activeSelectors, $themeTokens);
            $style['color'] ??= $this->extractCssColorDecl($baseDecls, ['color']);
            $style['color_active'] ??= $this->extractCssColorDecl($activeDecls, ['color']);
            $style['color_hover'] ??= $this->extractCssColorDecl($activeDecls, ['color']);
            $style['bg_active'] ??= $this->extractCssColorDecl($activeDecls, ['background-color', 'background']);
        }

        return $style;
    }

    public function extractHeaderNavLinks(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): array
    {
        $items = [];
        $seen = [];

        if (! $root instanceof DOMElement) {
            return [];
        }

        // Priority 1: top-level <li> items inside top-level <ul> elements (supports both <a> and <button> triggers, and extracts child/linked megamenu panels without flattening sub-links)
        $topListItems = $xpath->query('.//ul[not(ancestor::ul) and not(ancestor::*[contains(@class,"mm-panel") or contains(@class,"__panel") or contains(@class,"-panel") or contains(@class,"mega-menu") or contains(@class,"megamenu") or contains(@class,"mega-panel") or contains(@class,"dropdown-menu") or @role="menu"])]/li', $root);
        if ($topListItems !== false && $topListItems->length > 0) {
            foreach ($topListItems as $li) {
                if (! $li instanceof DOMElement || $this->isInsideClaimed($li, $claimed) || $this->isInsideMegaPanel($li)) {
                    continue;
                }

                $trigger = $this->findDirectNavTrigger($xpath, $li, $claimed);
                if (! $trigger instanceof DOMElement) {
                    continue;
                }

                $triggerClasses = $this->classTokens($trigger);
                if ($this->hasAnyClass($triggerClasses, ['btn', 'button', 'cta', 'menu-toggle', 'burger', 'hamburger']) && ! $this->hasAnyClass($triggerClasses, ['mm-trigger', 'mega-trigger', 'nav-link'])) {
                    continue;
                }

                $label = $this->textWithoutSvgOrHidden($trigger, 60);
                if ($label === '') {
                    continue;
                }

                $url = strtolower($trigger->tagName) === 'a'
                    ? $this->sanitizer->sanitizeUrl($trigger->getAttribute('href'), '#')
                    : '#';
                $dedupe = mb_strtolower($label) . '|' . $url;
                if (isset($seen[$dedupe])) {
                    continue;
                }
                $seen[$dedupe] = true;

                $liClasses = $this->classTokens($li);
                $ariaCurrent = strtolower(trim($trigger->getAttribute('aria-current')));
                $dataActive = strtolower(trim($trigger->getAttribute('data-active')));
                $isActive = in_array($ariaCurrent, ['page', 'true', 'step'], true)
                    || $dataActive === 'true'
                    || $this->hasAnyClass($triggerClasses, ['active', 'is-active', 'current', 'current-menu-item'])
                    || $this->hasAnyClass($liClasses, ['active', 'is-active', 'current', 'current-menu-item']);

                $claimed->attach($trigger);

                $panel = $this->findMegaPanelForItem($xpath, $root, $li, $trigger);
                $megaColumns = $panel instanceof DOMElement ? $this->extractMegaColumnsFromPanel($xpath, $panel) : [];
                if ($panel instanceof DOMElement) {
                    $claimed->attach($panel);
                }

                $item = array_filter([
                    'label' => $label,
                    'url' => $url,
                    'icon' => '',
                    'active' => $isActive ? true : null,
                ], static fn ($v): bool => $v !== null);

                if ($megaColumns !== []) {
                    $item['has_mega'] = true;
                    $item['mega_enabled'] = true;
                    $item['mega_columns'] = $megaColumns;
                } else {
                    $item['has_mega'] = false;
                    $item['mega_columns'] = [];
                }

                $items[] = $item;
            }
        }

        // Priority 2: links/triggers directly inside <nav> if no <ul>/<li> was used
        if ($items === []) {
            $linkNodes = $xpath->query('.//nav//a[@href] | .//nav//button', $root);
            if ($linkNodes !== false) {
                foreach ($linkNodes as $link) {
                    if (! $link instanceof DOMElement || $this->isInsideClaimed($link, $claimed) || $this->isInsideMegaPanel($link)) {
                        continue;
                    }
                    $classes = $this->classTokens($link);
                    if ($this->hasAnyClass($classes, ['btn', 'button', 'cta', 'menu-toggle', 'burger', 'hamburger']) && ! $this->hasAnyClass($classes, ['mm-trigger', 'mega-trigger', 'nav-link'])) {
                        continue;
                    }
                    $label = $this->textWithoutSvgOrHidden($link, 60);
                    if ($label === '') {
                        continue;
                    }
                    $url = strtolower($link->tagName) === 'a'
                        ? $this->sanitizer->sanitizeUrl($link->getAttribute('href'), '#')
                        : '#';
                    $dedupe = mb_strtolower($label) . '|' . $url;
                    if (isset($seen[$dedupe])) {
                        continue;
                    }
                    $seen[$dedupe] = true;

                    $parentClasses = $link->parentNode instanceof DOMElement ? $this->classTokens($link->parentNode) : [];
                    $ariaCurrent = strtolower(trim($link->getAttribute('aria-current')));
                    $dataActive = strtolower(trim($link->getAttribute('data-active')));

                    $isActive = in_array($ariaCurrent, ['page', 'true', 'step'], true)
                        || $dataActive === 'true'
                        || $this->hasAnyClass($classes, ['active', 'is-active', 'current', 'current-menu-item'])
                        || $this->hasAnyClass($parentClasses, ['active', 'is-active', 'current', 'current-menu-item']);

                    $claimed->attach($link);

                    $panel = $this->findMegaPanelForItem($xpath, $root, $link->parentNode instanceof DOMElement ? $link->parentNode : null, $link);
                    $megaColumns = $panel instanceof DOMElement ? $this->extractMegaColumnsFromPanel($xpath, $panel) : [];
                    if ($panel instanceof DOMElement) {
                        $claimed->attach($panel);
                    }

                    $item = array_filter([
                        'label' => $label,
                        'url' => $url,
                        'icon' => '',
                        'active' => $isActive ? true : null,
                    ], static fn ($v): bool => $v !== null);

                    if ($megaColumns !== []) {
                        $item['has_mega'] = true;
                        $item['mega_enabled'] = true;
                        $item['mega_columns'] = $megaColumns;
                    } else {
                        $item['has_mega'] = false;
                        $item['mega_columns'] = [];
                    }

                    $items[] = $item;
                }
            }
        }

        // Claim any remaining standalone megamenu panels in the header so their sub-links never leak into CTAs
        $remainingPanels = $xpath->query('.//*[contains(@class,"mm-panel") or contains(@class,"__panel") or contains(@class,"-panel") or contains(@class,"mega-menu") or contains(@class,"megamenu") or contains(@class,"mega-panel") or contains(@class,"dropdown-menu") or @role="menu"]', $root);
        if ($remainingPanels !== false) {
            foreach ($remainingPanels as $p) {
                if ($p instanceof DOMElement) {
                    $claimed->attach($p);
                }
            }
        }

        return $items;
    }

    public function extractHeaderSearch(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): array
    {
        $input = $xpath->query('.//input[@type="search" or contains(translate(@placeholder, "SEARCHجستجو", "searchجستجو"), "search") or contains(@placeholder, "جستجو")]', $root)->item(0);
        if ($input instanceof DOMElement) {
            $claimed->attach($input);
            $placeholder = $this->sanitizer->cleanText($input->getAttribute('placeholder'), 60);

            return [
                'enabled' => true,
                'mode' => 'input',
                'placeholder' => $placeholder !== '' ? $placeholder : 'جستجو...',
            ];
        }

        $btn = $xpath->query('.//*[(self::button or self::a or self::span or self::div) and (contains(translate(@aria-label, "SEARCH", "search"), "search") or contains(@aria-label, "جستجو") or contains(concat(" ", @class, " "), " search") or contains(@class, "__search") or contains(@class, "-search"))]', $root)->item(0);
        if ($btn instanceof DOMElement && ! $this->isInsideMegaPanel($btn)) {
            $claimed->attach($btn);

            return [
                'enabled' => true,
                'mode' => 'icon',
                'placeholder' => 'جستجو...',
            ];
        }

        return ['enabled' => false, 'mode' => 'icon', 'placeholder' => ''];
    }

    public function detectHeaderDarkToggle(DOMXPath $xpath, ?DOMElement $root): bool
    {
        $scopes = [];
        if ($root instanceof DOMElement) {
            $scopes[] = $root;
            if ($root->parentNode instanceof DOMElement) {
                $scopes[] = $root->parentNode;
            }
        }
        foreach ($scopes as $scope) {
            $nodes = $xpath->query('.//*[contains(@class,"theme-toggle") or contains(@class,"dark-toggle") or contains(@class,"theme-input") or contains(@class,"__theme") or contains(translate(@aria-label, "THEME DARK", "theme dark"), "dark") or contains(translate(., "DARK THEME", "dark theme"), "dark theme")]', $scope);
            if ($nodes !== false && $nodes->length > 0) {
                return true;
            }
        }

        return false;
    }

    public function resolveHeaderCssDeclarations(DOMXPath $xpath, ?DOMElement $root, string $css, array $themeTokens): array
    {
        $out = [
            'bg_color' => null,
            'text_color' => null,
            'border_color' => null,
            'border_width' => 0,
            'radius' => null,
            'max_width' => null,
            'min_height' => null,
        ];
        if (trim($css) === '' || ! $root instanceof DOMElement) {
            return $out;
        }

        $rootSelectors = array_map(static fn (string $c): string => '.' . $c, $this->classTokens($root));
        if ($root->parentNode instanceof DOMElement) {
            foreach ($this->classTokens($root->parentNode) as $wc) {
                $rootSelectors[] = '.' . $wc;
            }
        }
        $rootDecls = $this->compiler->extractRuleDeclarations($css, $rootSelectors, $themeTokens);
        $out['bg_color'] = $this->extractCssColorDecl($rootDecls, ['background-color', 'background']);
        $out['text_color'] = $this->extractCssColorDecl($rootDecls, ['color']);
        $out['border_color'] = $this->extractCssBorderColor($rootDecls);
        if (isset($rootDecls['border']) || isset($rootDecls['border-bottom']) || isset($rootDecls['border-block-end'])) {
            $out['border_width'] = 1;
        }
        if (isset($rootDecls['border-radius']) && preg_match('/(\d+(?:\.\d+)?)px/i', $rootDecls['border-radius'], $rm) === 1) {
            $out['radius'] = (int) round((float) $rm[1]);
        }

        $bar = $xpath->query('.//*[contains(@class,"__bar") or contains(@class,"-bar") or contains(@class,"header-inner") or contains(@class,"navbar")]', $root)->item(0);
        if ($bar instanceof DOMElement) {
            $barDecls = $this->compiler->extractRuleDeclarations($css, array_map(static fn (string $c): string => '.' . $c, $this->classTokens($bar)), $themeTokens);
            foreach (['min-height', 'min-block-size', 'height', 'block-size'] as $hProp) {
                if (isset($barDecls[$hProp]) && preg_match('/(\d+(?:\.\d+)?)px/i', $barDecls[$hProp], $hm) === 1) {
                    $out['min_height'] = (int) round((float) $hm[1]);
                    break;
                }
            }
            if ($out['border_color'] === null) {
                $out['border_color'] = $this->extractCssBorderColor($barDecls);
            }
            if ($out['border_width'] === 0 && (isset($barDecls['border-bottom']) || isset($barDecls['border-block-end']))) {
                $out['border_width'] = 1;
            }
        }

        return $out;
    }

    public function extractCssColorDecl(array $decls, array $keys): ?string
    {
        foreach ($keys as $k) {
            if (! isset($decls[$k])) {
                continue;
            }
            $val = trim($decls[$k]);
            if ($val === '' || preg_match('/gradient\(|var\(/i', $val) === 1) {
                continue;
            }
            $clean = $this->sanitizer->cleanColor($val);
            if ($clean !== '') {
                return $clean;
            }
        }

        return null;
    }

    public function extractCssBorderColor(array $decls): ?string
    {
        foreach (['border-color', 'border-bottom-color', 'border-block-end-color', 'border', 'border-bottom', 'border-block-end'] as $k) {
            if (! isset($decls[$k])) {
                continue;
            }
            if (preg_match('/(#[0-9a-f]{3,8}|rgba?\([^)]+\)|hsla?\([^)]+\))/i', $decls[$k], $m) === 1) {
                $clean = $this->sanitizer->cleanColor($m[1]);
                if ($clean !== '') {
                    return $clean;
                }
            }
        }

        return null;
    }

    public function extractHeaderActions(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed, array $themeTokens, string $combinedCss = ''): array
    {
        $buttons = [];
        $nodes = $xpath->query('.//a | .//button', $root);
        if ($nodes === false) {
            return [];
        }

        foreach ($nodes as $el) {
            if (! $el instanceof DOMElement || $claimed->contains($el)) {
                continue;
            }
            // Skip nav list links (only trailing action buttons outside <ul>/<nav>)
            if ($xpath->query('./ancestor::ul', $el)->length > 0) {
                continue;
            }
            $classes = $this->classTokens($el);
            // Skip mobile burger toggle buttons
            if ($this->hasAnyClass($classes, ['menu-toggle', 'burger', 'hamburger'])
                || str_contains(strtolower($el->getAttribute('aria-label')), 'menu')) {
                continue;
            }

            // Inside <nav> only capture explicit button-styled anchors
            if ($xpath->query('./ancestor::nav', $el)->length > 0 && ! $this->hasButtonStyling($el)) {
                continue;
            }

            $parsed = $this->parseStyledButton($xpath, $el, $themeTokens, $combinedCss);
            if ($parsed['text'] === '') {
                continue;
            }

            $claimed->attach($el);
            $buttons[] = $parsed;
        }

        return $buttons;
    }

    public function extractHeaderTopbar(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): array
    {
        $bar = $this->firstByClass($xpath, ['topbar', 'top-bar', 'announcement', 'promo-bar'], $root);
        if (! $bar instanceof DOMElement) {
            return ['enabled' => false, 'text' => ''];
        }
        $claimed->attach($bar);
        foreach ($xpath->query('.//a | .//button', $bar) as $child) {
            if ($child instanceof DOMElement) {
                $claimed->attach($child);
            }
        }

        return [
            'enabled' => true,
            'text' => $this->text($bar, 160),
        ];
    }

    public function extractFooterColumns(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): array
    {
        $columns = [];
        $lists = $xpath->query('.//ul | .//ol', $root);
        if ($lists !== false) {
            foreach ($lists as $list) {
                if (! $list instanceof DOMElement || $claimed->contains($list) || $this->isInsideClaimed($list, $claimed)) {
                    continue;
                }
                $links = [];
                foreach ($xpath->query('.//a[@href]', $list) as $a) {
                    if (! $a instanceof DOMElement || $claimed->contains($a)) {
                        continue;
                    }
                    $label = $this->textWithoutSvgOrHidden($a, 60);
                    if ($label === '') {
                        continue;
                    }
                    $links[] = [
                        'label' => $label,
                        'url' => $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '#'),
                    ];
                    $claimed->attach($a);
                }
                if ($links === []) {
                    continue;
                }
                $claimed->attach($list);
                $title = '';
                $container = $list->parentNode instanceof DOMElement ? $list->parentNode : null;
                if ($container instanceof DOMElement) {
                    $heading = $xpath->query('.//h2[1] | .//h3[1] | .//h4[1] | .//strong[1] | .//p[contains(@class,"title") or contains(@class,"heading")][1]', $container)->item(0);
                    if ($heading instanceof DOMElement) {
                        $title = $this->text($heading, 60);
                    }
                }
                $columns[] = ['title' => $title, 'links' => $links];
            }
        }

        // Also handle heading + sibling div of <a> links (without <ul>)
        if ($columns === []) {
            foreach ($xpath->query('.//h3 | .//h4 | .//h2', $root) as $heading) {
                if (! $heading instanceof DOMElement || $claimed->contains($heading) || $this->isInsideClaimed($heading, $claimed)) {
                    continue;
                }
                $links = [];
                $container = $heading->parentNode instanceof DOMElement ? $heading->parentNode : null;
                if ($container instanceof DOMElement) {
                    foreach ($xpath->query('.//a[@href]', $container) as $a) {
                        if (! $a instanceof DOMElement || $claimed->contains($a)) {
                            continue;
                        }
                        $label = $this->textWithoutSvgOrHidden($a, 60);
                        if ($label === '') {
                            continue;
                        }
                        $links[] = [
                            'label' => $label,
                            'url' => $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '#'),
                        ];
                        $claimed->attach($a);
                    }
                }
                if ($links !== []) {
                    $columns[] = ['title' => $this->text($heading, 60), 'links' => $links];
                }
            }
        }

        return array_slice($columns, 0, 8);
    }

    public function extractFooterSocialLinks(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): array
    {
        $socials = [];
        $knownHosts = ['instagram', 't.me', 'telegram', 'twitter', 'x.com', 'linkedin', 'github', 'youtube', 'facebook', 'aparat', 'wa.me'];
        foreach ($xpath->query('.//a[@href]', $root) as $a) {
            if (! $a instanceof DOMElement || $claimed->contains($a)) {
                continue;
            }
            $href = strtolower($a->getAttribute('href'));
            $hasSvg = $xpath->query('.//*[local-name()="svg"]', $a)->length > 0;
            $labelText = $this->textWithoutSvgOrHidden($a, 40);
            $aria = trim($a->getAttribute('aria-label'));

            $matchedHost = null;
            foreach ($knownHosts as $h) {
                if (str_contains($href, $h)) {
                    $matchedHost = $h === 't.me' ? 'telegram' : ($h === 'x.com' ? 'twitter' : ($h === 'wa.me' ? 'whatsapp' : $h));
                    break;
                }
            }

            if ($matchedHost === null && ! ($hasSvg && $labelText === '' && $aria !== '')) {
                continue;
            }

            $network = $matchedHost ?? $this->guessNetworkFromText($aria ?: $href);
            $claimed->attach($a);
            $socials[] = [
                'network' => $network,
                'label' => $aria ?: ucfirst($network),
                'url' => $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '#'),
            ];
        }

        return $socials;
    }

    public function extractFooterNewsletter(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): array
    {
        $form = $xpath->query('.//form[.//input[@type="email" or contains(@placeholder,"email") or contains(@placeholder,"ایمیل")]]', $root)->item(0);
        if (! $form instanceof DOMElement) {
            return ['enabled' => false, 'title' => 'عضویت در خبرنامه', 'placeholder' => 'ایمیل خود را وارد کنید', 'button' => 'عضویت'];
        }
        $claimed->attach($form);
        $input = $xpath->query('.//input[1]', $form)->item(0);
        $btn = $xpath->query('.//button[1]', $form)->item(0);
        $title = '';
        if ($form->parentNode instanceof DOMElement) {
            $h = $xpath->query('.//h3 | .//h4 | .//p[1]', $form->parentNode)->item(0);
            if ($h instanceof DOMElement) {
                $title = $this->text($h, 80);
            }
        }

        return [
            'enabled' => true,
            'title' => $title ?: 'عضویت در خبرنامه',
            'placeholder' => $input instanceof DOMElement ? ($this->sanitizer->cleanText($input->getAttribute('placeholder'), 60) ?: 'ایمیل') : 'ایمیل',
            'button' => $btn instanceof DOMElement ? ($this->text($btn, 40) ?: 'عضویت') : 'عضویت',
        ];
    }

    public function extractFooterCopyright(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): string
    {
        $el = $this->firstByClass($xpath, ['copyright', 'copy'], $root);
        if ($el instanceof DOMElement) {
            $claimed->attach($el);
            return $this->text($el, 200);
        }
        foreach ($xpath->query('.//p | .//span | .//small', $root) as $node) {
            if (! $node instanceof DOMElement || $claimed->contains($node)) {
                continue;
            }
            $t = $this->text($node, 200);
            if (preg_match('/©|کپی|حقوق|copyright|all rights/i', $t)) {
                $claimed->attach($node);
                return $t;
            }
        }

        return '';
    }

    public function extractFooterLegalLinks(DOMXPath $xpath, ?DOMElement $root, \SplObjectStorage $claimed): array
    {
        $legal = [];
        foreach ($xpath->query('.//a[@href]', $root) as $a) {
            if (! $a instanceof DOMElement || $claimed->contains($a) || $this->isInsideClaimed($a, $claimed)) {
                continue;
            }
            $label = $this->textWithoutSvgOrHidden($a, 50);
            if ($label === '') {
                continue;
            }
            $claimed->attach($a);
            $legal[] = [
                'label' => $label,
                'url' => $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '#'),
            ];
        }

        return array_slice($legal, 0, 8);
    }

    public function parseStyledButton(DOMXPath $xpath, DOMElement $el, array $themeTokens, string $combinedCss = ''): array
    {
        $classes = $this->classTokens($el);
        $text = $this->textWithoutSvgOrHidden($el, 60);
        // ADR-091: converted output is canonical RTL (see convertHeader's
        // direction note), so a physical margin-left/right utility has to land
        // on the logical start/end the Style tab's controls write. An explicit
        // dir="ltr" on an ancestor still wins.
        $rtl = strtolower((string) ($el->getAttribute('dir') ?: $xpath->query('./ancestor-or-self::*[@dir][1]', $el)->item(0)?->getAttribute('dir'))) !== 'ltr';
        $url = strtolower($el->tagName) === 'a'
            ? $this->sanitizer->sanitizeUrl($el->getAttribute('href'), '#')
            : '#';
        $svgEl = $xpath->query('.//*[local-name()="svg"][1]', $el)->item(0);
        $svgSnapshot = $svgEl instanceof DOMElement ? $this->sanitizer->cleanSvg($this->outerHtml($svgEl)) : '';

        $btnDecls = ($combinedCss !== '' && $classes !== [])
            ? $this->compiler->extractRuleDeclarations($combinedCss, array_map(static fn (string $c): string => '.' . $c, $classes), $themeTokens)
            : [];
        $bgColor = $this->inlineColor($el, 'background-color')
            ?? $this->inlineColor($el, 'background')
            ?? $this->compiler->resolveColor($classes, 'bg', $themeTokens)
            ?? $this->extractCssColorDecl($btnDecls, ['background-color', 'background'])
            ?? '';
        $textColor = $this->inlineColor($el, 'color')
            ?? $this->compiler->resolveColor($classes, 'text', $themeTokens)
            ?? $this->extractCssColorDecl($btnDecls, ['color'])
            ?? '';
        $borderColor = $this->inlineColor($el, 'border-color')
            ?? $this->compiler->resolveColor($classes, 'border', $themeTokens)
            ?? $this->extractCssBorderColor($btnDecls)
            ?? '';
        $hoverBg = $this->compiler->resolveColor($classes, 'bg', $themeTokens, 'hover') ?? '';
        $hoverText = $this->compiler->resolveColor($classes, 'text', $themeTokens, 'hover') ?? '';

        $isTransparentBg = $bgColor === '' || strtolower($bgColor) === 'transparent' || $this->sanitizer->colorAlpha($bgColor) <= 0.05;
        $hasBorderClass = $this->hasAnyClass($classes, ['btn-outline', 'outline', 'border', 'border-2', 'ring-1', 'ring-2']) || $borderColor !== '';
        $isSolid = ! $isTransparentBg && ! $this->hasAnyClass($classes, ['btn-outline', 'btn-ghost']);

        $style = 'primary';
        if ($this->compiler->resolveGradient($classes, $themeTokens) !== null) {
            $style = 'gradient';
        } elseif (! $isSolid && $hasBorderClass) {
            $style = 'outline';
        } elseif (! $isSolid) {
            $style = 'secondary';
        }

        [$btnTransDuration] = $this->compiler->resolveTransition($classes, $themeTokens);

        return [
            'text' => $text,
            'url' => $url,
            'svg_snapshot' => $svgSnapshot,
            'style' => $style,
            'is_solid' => $isSolid,
            'bg_color' => $bgColor,
            'text_color' => $textColor,
            'border_color' => $borderColor,
            'border_width' => $this->inlineLength($el, 'border-width') ?? $this->classBorderWidth($classes),
            'hover_bg_color' => $hoverBg,
            'hover_text_color' => $hoverText,
            'radius' => $this->compiler->resolveRadius($classes, $themeTokens),
            'padding_inline' => $this->inlineLength($el, 'padding-inline-start')
                ?? $this->inlineLength($el, 'padding-left')
                ?? $this->inlineLength($el, 'padding-inline')
                ?? $this->classSpacing($classes, 'px', $themeTokens),
            'padding_block' => $this->inlineLength($el, 'padding-block-start')
                ?? $this->inlineLength($el, 'padding-top')
                ?? $this->inlineLength($el, 'padding-block')
                ?? $this->classSpacing($classes, 'py', $themeTokens),
            'margin_top' => $this->inlineLength($el, 'margin-top') ?? $this->classSpacing($classes, 'mt', $themeTokens),
            'margin_bottom' => $this->inlineLength($el, 'margin-bottom') ?? $this->classSpacing($classes, 'mb', $themeTokens),
            'margin_start' => $this->inlineLength($el, 'margin-inline-start')
                ?? $this->classSpacing($classes, 'ms', $themeTokens)
                ?? $this->inlineLength($el, $rtl ? 'margin-right' : 'margin-left')
                ?? $this->classSpacing($classes, $rtl ? 'mr' : 'ml', $themeTokens),
            'margin_end' => $this->inlineLength($el, 'margin-inline-end')
                ?? $this->classSpacing($classes, 'me', $themeTokens)
                ?? $this->inlineLength($el, $rtl ? 'margin-left' : 'margin-right')
                ?? $this->classSpacing($classes, $rtl ? 'ml' : 'mr', $themeTokens),
            'transition_duration' => $btnTransDuration,
        ];
    }

    public function findRepeatedCardGrids(DOMXPath $xpath, DOMElement $scope): array
    {
        $grids = [];
        foreach ($xpath->query('.//div | .//ul', $scope) as $container) {
            if (! $container instanceof DOMElement) {
                continue;
            }
            $classes = $this->classTokens($container);
            $cols = $this->detectGridColumns($classes);
            $isGrid = $cols > 1 || $this->hasAnyClass($classes, ['grid', 'cards', 'features', 'pricing-grid']);
            if (! $isGrid) {
                continue;
            }
            $cards = [];
            foreach ($container->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $cards[] = $child;
                }
            }
            if (count($cards) >= 2 && count($cards) <= 12) {
                $grids[] = [
                    'container' => $container,
                    'columns' => max(2, min(6, $cols > 1 ? $cols : min(4, count($cards)))),
                    'cards' => $cards,
                ];
            }
        }

        return $grids;
    }

    public function findEyebrowBadge(DOMXPath $xpath, DOMElement $scope): ?DOMElement
    {
        $badge = $this->firstByClass($xpath, ['eyebrow', 'badge', 'kicker', 'pill'], $scope);
        if ($badge instanceof DOMElement) {
            return $badge;
        }
        $first = $xpath->query('.//span[contains(@class,"rounded-full")][1]', $scope)->item(0);
        if ($first instanceof DOMElement && mb_strlen($this->text($first, 80)) >= 2) {
            return $first;
        }

        return null;
    }

    public function findSectionCtaButtons(DOMXPath $xpath, DOMElement $scope, array $cardGrids, array $themeTokens, string $combinedCss): array
    {
        $buttons = [];
        foreach ($xpath->query('.//a | .//button', $scope) as $el) {
            if (! $el instanceof DOMElement || ! $this->hasButtonStyling($el)) {
                continue;
            }
            $insideGrid = false;
            foreach ($cardGrids as $g) {
                if ($this->isDescendantOf($el, $g['container'])) {
                    $insideGrid = true;
                    break;
                }
            }
            if ($insideGrid) {
                continue;
            }
            $parsed = $this->parseStyledButton($xpath, $el, $themeTokens, $combinedCss);
            if ($parsed['text'] !== '') {
                $buttons[] = [
                    'text' => $parsed['text'],
                    'url' => $parsed['url'],
                    'icon' => '',
                    'svg_snapshot' => $parsed['svg_snapshot'],
                    'style' => in_array($parsed['style'], ['primary', 'secondary', 'outline', 'ghost'], true) ? $parsed['style'] : 'primary',
                    'bg_color' => $parsed['bg_color'],
                    'text_color' => $parsed['text_color'],
                    'border_color' => $parsed['border_color'],
                    'hover_bg_color' => $parsed['hover_bg_color'],
                    'hover_text_color' => $parsed['hover_text_color'],
                    'border_radius' => $parsed['radius'] !== null ? $parsed['radius'] . 'px' : '',
                ];
            }
        }

        return $buttons;
    }

    public function extractScrollProgress(DOMXPath $xpath, ?DOMElement $root, string $cleanHtml, string $css, array $themeTokens): array
    {
        $el = $xpath->query('.//*[@data-scroll-progress or contains(@class,"progress") or (contains(@class,"bottom-0") and (contains(@class,"h-0.5") or contains(@class,"h-[2px]") or contains(@class,"h-1")))]', $root)->item(0);
        if ($el instanceof DOMElement) {
            $classes = $this->classTokens($el);
            $color = $this->inlineColor($el, 'background-color')
                ?? $this->compiler->resolveColor($classes, 'bg', $themeTokens)
                ?? '';
            if ($color === '' && $el->firstChild instanceof DOMElement) {
                $color = $this->inlineColor($el->firstChild, 'background-color')
                    ?? $this->compiler->resolveColor($this->classTokens($el->firstChild), 'bg', $themeTokens)
                    ?? '';
            }

            return ['enabled' => true, 'color' => $color];
        }

        $enabled = preg_match('/scroll[-_]progress|data-scroll-progress/i', $cleanHtml . "\n" . $css) === 1;

        return ['enabled' => $enabled, 'color' => ''];
    }

    public function synthesizeComponentCss(DOMXPath $xpath, ?DOMElement $root, string $kind, array $themeTokens): array
    {
        $rules = [];
        if ($kind === 'header' && $root instanceof DOMElement) {
            foreach ($xpath->query('.//ul//a | .//nav//a', $root) as $a) {
                if ($a instanceof DOMElement && ! $this->hasButtonStyling($a)) {
                    $compiled = $this->compiler->compileElementClassesToCss('.tb-nav-header-link', $this->classTokens($a), $themeTokens);
                    if ($compiled !== '') {
                        $rules[] = $compiled;
                    }
                    break;
                }
            }
            $ctaClasses = [];
            foreach ($xpath->query('.//a | .//button', $root) as $btn) {
                if ($btn instanceof DOMElement && $this->hasButtonStyling($btn)) {
                    $compiled = $this->compiler->compileElementClassesToCss('.tb-nav-header-cta', $this->classTokens($btn), $themeTokens, true);
                    if ($compiled !== '') {
                        $rules[] = $compiled;
                    }
                    break;
                }
            }
        } elseif ($kind === 'section' && $root instanceof DOMElement) {
            $grids = $this->findRepeatedCardGrids($xpath, $root);
            if ($grids !== [] && isset($grids[0]['cards'][0])) {
                $compiledCard = $this->compiler->compileElementClassesToCss('.tb-icon-box-card', $this->classTokens($grids[0]['cards'][0]), $themeTokens);
                if ($compiledCard !== '') {
                    $rules[] = $compiledCard;
                }
            }
        } elseif ($kind === 'button_list' && $root instanceof DOMElement) {
            foreach ($xpath->query('.//a | .//button', $root) as $i => $btn) {
                if ($btn instanceof DOMElement) {
                    $compiled = $this->compiler->compileElementClassesToCss('.tb-button-list-item--' . $i, $this->classTokens($btn), $themeTokens);
                    if ($compiled !== '') {
                        $rules[] = $compiled;
                    }
                }
            }
        } elseif ($kind === 'icon_list' && $root instanceof DOMElement) {
            foreach ($xpath->query('.//li | ./div/div', $root) as $i => $row) {
                if ($row instanceof DOMElement) {
                    $compiled = $this->compiler->compileElementClassesToCss('.tb-icon-list-item--' . $i, $this->classTokens($row), $themeTokens);
                    if ($compiled !== '') {
                        $rules[] = $compiled;
                    }
                }
            }
        }

        return array_values(array_unique($rules));
    }

    public function analyzeJs(string $js): array
    {
        if (trim($js) === '') {
            return ['intersection_shrink' => false, 'scroll_progress' => false];
        }

        return [
            'intersection_shrink' => (bool) preg_match('/IntersectionObserver|data-shrunk|scrollY|pageYOffset|scrolled/i', $js),
            'scroll_progress' => (bool) preg_match('/scrollHeight|clientHeight|progress/i', $js) && str_contains(strtolower($js), 'scroll'),
        ];
    }

    public function cleanHtml(string $html, bool $hadJs = false): array
    {
        $warnings = [];
        $html = mb_substr($html, 0, self::MAX_HTML);

        if ($hadJs || preg_match('#<script\b#i', $html) || preg_match('/\bon[a-z]+\s*=/i', $html)) {
            $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
            $html = (string) preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
            $warnings[] = 'اسکریپت و رفتارهای JS استخراج و از خروجی نهایی پاک‌سازی شد (اسکریپت هرگز اجرا نمی‌شود).';
        }

        $html = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);
        $html = (string) preg_replace('/\b(href|src)\s*=\s*("|\')\s*(javascript|vbscript|data:text\/html):[^"\']*\2/i', '$1=$2#$2', $html);

        return [trim($html), $warnings];
    }

    public function detectKindFromDom(DOMXPath $xpath, string $html, string $css): string
    {
        if ($xpath->query('//header')->length > 0) {
            return 'header';
        }
        if ($this->findMobileBottomBarRoot($xpath) instanceof DOMElement) {
            return 'header';
        }
        if ($xpath->query('//footer')->length > 0) {
            return 'footer';
        }
        if ($xpath->query('//*[contains(@class,"swiper") or contains(@class,"carousel") or @data-slide]')->length > 0) {
            return 'slider';
        }
        if (preg_match('/@keyframes\b/i', $css) && $xpath->query('//nav|//h1|//section')->length === 0) {
            return 'motion';
        }
        if ($xpath->query('//section|//main|//h1|//h2')->length > 0) {
            return 'section';
        }
        $btnCount = $xpath->query('//a | //button')->length;
        $ulCount = $xpath->query('//ul//li')->length;
        if ($ulCount >= 2 && $xpath->query('//ul//*[local-name()="svg"]')->length >= 2) {
            return 'icon_list';
        }
        if ($btnCount >= 1 && $xpath->query('//p|//ul')->length === 0) {
            return 'button_list';
        }

        return 'section';
    }

    public function resolveKind(string $requested, string $detected): string
    {
        $aliases = ['nav_header' => 'header', 'nav_footer' => 'footer', 'button_pack' => 'button_list', 'icon_pack' => 'icon_list', 'module:motion' => 'motion'];
        $requested = $aliases[$requested] ?? $requested;
        $allowed = ['header', 'footer', 'section', 'slider', 'button_list', 'icon_list', 'motion', 'button', 'icon'];

        if (in_array($requested, $allowed, true)) {
            return $requested;
        }

        return $detected;
    }

    public function loadDocument(string $html): ?DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>';
        $ok = @$dom->loadHTML($wrapped, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $ok ? $dom : null;
    }

    public function findRoot(DOMXPath $xpath, string $kind): ?DOMElement
    {
        $query = match ($kind) {
            'footer' => '//footer | //body/*[1]',
            'section' => '//section | //main | //body/*[1]',
            'header' => '//header | //nav | //body/*[1]',
            default => '//body/*[1]',
        };

        $node = $xpath->query($query)->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    public function classTokens(?DOMElement $element): array
    {
        if (! $element instanceof DOMElement) {
            return [];
        }

        $raw = trim($element->getAttribute('class'));
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(preg_split('/\s+/', $raw) ?: []));
    }

    public function headerScanClasses(DOMXPath $xpath, ?DOMElement $root, array $rootClasses): array
    {
        $classes = $rootClasses;
        if (! $root instanceof DOMElement) {
            return $classes;
        }

        foreach ($xpath->query('./div | ./div/div | ./nav', $root) as $child) {
            if ($child instanceof DOMElement) {
                $classes = array_merge($classes, $this->classTokens($child));
            }
        }

        return array_values(array_unique($classes));
    }

    public function allDocumentClasses(DOMXPath $xpath, ?DOMElement $root): array
    {
        $classes = [];
        foreach ($xpath->query($root ? './/*[@class]' : '//*[@class]', $root) as $node) {
            if ($node instanceof DOMElement) {
                $classes = array_merge($classes, $this->classTokens($node));
            }
        }

        return array_values(array_unique($classes));
    }

    public function extractFeatures(
        DOMXPath $xpath,
        ?DOMElement $root,
        array $classes,
        string $html,
        string $css,
        array $jsSignals,
        array $themeTokens
    ): array {
        $blur = $this->compiler->resolveBlur($classes);
        if ($blur === null && $css !== '') {
            $resolvedCss = $css;
            if (is_array($themeTokens['all'] ?? null) && $themeTokens['all'] !== []) {
                $resolvedCss = (string) preg_replace_callback('/var\(\s*(--[a-z0-9_-]+)\s*\)/i', static fn (array $m): string => $themeTokens['all'][strtolower($m[1])] ?? $m[0], $css);
            }
            if (preg_match('/backdrop-filter\s*:\s*blur\((\d+(?:\.\d+)?)px\)/i', $resolvedCss, $bm) === 1) {
                $blur = (int) round((float) $bm[1]);
            }
        }
        $hasDataShrink = $this->hasAnyClass($classes, ['data-shrunk:', 'group-data-shrunk:'])
            || preg_match('/data-shrunk/i', $html . "\n" . $css) === 1
            || ($jsSignals['intersection_shrink'] ?? false);
        $sticky = $this->hasAnyClass($classes, ['sticky', 'fixed'])
            || preg_match('/position\s*:\s*(sticky|fixed)/i', $css) === 1
            || $hasDataShrink;
        $bg = $this->compiler->resolveColor($classes, 'bg', $themeTokens);
        if ($bg === null && $root instanceof DOMElement && $css !== '') {
            $cssDecls = $this->resolveHeaderCssDeclarations($xpath, $root, $css, $themeTokens);
            $bg = $cssDecls['bg_color'];
        }
        $alpha = $bg !== null ? $this->sanitizer->colorAlpha($bg) : 1.0;

        return [
            'sticky' => $sticky,
            'shrink' => $hasDataShrink,
            'glass' => ($blur !== null && $blur > 0) || ($alpha > 0.05 && $alpha < 0.96),
            'blur' => $blur,
            'dark' => $bg !== null && $this->isDarkColor($bg),
            'search' => $xpath->query('.//input[@type="search" or contains(@placeholder,"جستجو") or contains(translate(@placeholder,"SEARCH","search"),"search")]', $root)->length > 0,
            'scroll_progress' => $jsSignals['scroll_progress'] || preg_match('/scroll-progress|data-scroll-progress/i', $html . $css) === 1,
        ];
    }

    public function text(?DOMElement $element, int $limit = 160): string
    {
        if (! $element instanceof DOMElement) {
            return '';
        }

        return $this->sanitizer->cleanText($element->textContent ?? '', $limit);
    }

    public function directText(DOMElement $element, int $limit = 120): string
    {
        $text = '';
        foreach ($element->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text .= ' ' . $child->nodeValue;
            }
        }

        return $this->sanitizer->cleanText($text, $limit);
    }

    public function textWithoutSvgOrHidden(DOMElement $element, int $limit = 80): string
    {
        $clone = $element->cloneNode(true);
        if (! $clone instanceof DOMElement || ! $clone->ownerDocument) {
            return $this->text($element, $limit);
        }
        $docXpath = new DOMXPath($clone->ownerDocument);
        foreach ($docXpath->query('.//*[local-name()="svg"] | .//*[contains(concat(" ", @class, " "), " sr-only ")]', $clone) as $rm) {
            $rm->parentNode?->removeChild($rm);
        }

        return $this->sanitizer->cleanText($clone->textContent ?? '', $limit);
    }

    public function hasAnyClass(array $classes, array $needles): bool
    {
        foreach ($classes as $class) {
            foreach ($needles as $needle) {
                if ($class === $needle || str_contains($class, $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function hasButtonStyling(DOMElement $el): bool
    {
        if (strtolower($el->tagName) === 'button') {
            return true;
        }
        $classes = $this->classTokens($el);

        return $this->hasAnyClass($classes, ['btn', 'button', 'cta', 'border', 'ring-', 'bg-'])
            && ! $this->hasAnyClass($classes, ['nav-link', 'menu-link']);
    }

    public function firstByClass(DOMXPath $xpath, array $needles, ?DOMElement $scope = null): ?DOMElement
    {
        $conditions = array_map(
            fn (string $needle): string => 'contains(concat(" ", normalize-space(@class), " "), " ' . $needle . ' ")',
            $needles
        );
        $query = ($scope ? './/*[' : '//*[') . implode(' or ', $conditions) . ']';
        $node = $xpath->query($query, $scope)->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    public function detectGridColumns(array $classes): int
    {
        foreach ($classes as $c) {
            if (preg_match('/^(?:lg:|md:|xl:)?grid-cols-(\d+)$/', $c, $m)) {
                return (int) $m[1];
            }
        }

        return 1;
    }

    public function detectMenuAlign(DOMXPath $xpath, ?DOMElement $root): string
    {
        $nav = $xpath->query('.//nav[1] | .//ul[1]', $root)->item(0);
        if (! $nav instanceof DOMElement) {
            return 'center';
        }
        $classes = $this->classTokens($nav);
        if ($this->hasAnyClass($classes, ['justify-start'])) {
            return 'start';
        }
        if ($this->hasAnyClass($classes, ['justify-end'])) {
            return 'end';
        }

        return 'center';
    }

    public function extractShrinkScale(array $classes, string $css): ?int
    {
        foreach ($classes as $c) {
            if (preg_match('/^(?:group-)?data-(?:shrunk|\[shrunk=true\]):scale-(\d+)$/', $c, $m)) {
                return max(30, min(100, (int) $m[1]));
            }
        }
        if (preg_match('/data-shrunk[^}]*transform\s*:\s*scale\(([0-9.]+)\)/is', $css, $m)) {
            $val = (float) $m[1];
            return max(30, min(100, (int) round($val <= 1.0 ? $val * 100 : $val)));
        }

        return null;
    }

    public function cssShrinkHeight(string $css): ?int
    {
        if (preg_match('/data-shrunk[^}]*(?:min-height|height)\s*:\s*(\d{2,3})px/is', $css, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    public function shadowToStructured(string $shadow): ?array
    {
        if ($shadow === '' || $shadow === 'none') {
            return null;
        }
        if (preg_match('/(-?\d+)px\s+(-?\d+)px\s+(\d+)px(?:\s+(-?\d+)px)?\s+(.+)$/i', $shadow, $m)) {
            return [
                'inset' => str_contains(strtolower($shadow), 'inset'),
                'x' => (int) $m[1],
                'y' => (int) $m[2],
                'blur' => (int) $m[3],
                'spread' => isset($m[4]) && $m[4] !== '' ? (int) $m[4] : 0,
                'color' => trim($m[5]),
            ];
        }

        return null;
    }

    public function firstPositiveInt(array $candidates): ?int
    {
        foreach ($candidates as $c) {
            if (is_int($c) && $c > 0) {
                return $c;
            }
        }

        return null;
    }

    public function isolatedSkinClass(string $rootIdAttr, string $seed): string
    {
        $base = $rootIdAttr !== '' ? $rootIdAttr : substr(md5($seed), 0, 8);
        $clean = strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '-', $base));
        $clean = trim($clean, '-');

        return 'tb-skin-' . ($clean !== '' ? $clean : 'custom');
    }

    public function inlineColor(?DOMElement $element, string $property): ?string
    {
        if (! $element instanceof DOMElement) {
            return null;
        }
        $style = $element->getAttribute('style');
        if ($style === '') {
            return null;
        }
        if (preg_match('/(?:^|;)\s*' . preg_quote($property, '/') . '\s*:\s*([^;]+)/i', $style, $m)) {
            $val = trim($m[1]);
            if (preg_match('/^(?:linear|radial|conic)-gradient\(/i', $val)) {
                return $val;
            }
            return $this->sanitizer->cleanColor($val);
        }

        return null;
    }

    public function inlineLength(?DOMElement $element, string $property): ?int
    {
        if (! $element instanceof DOMElement) {
            return null;
        }
        $style = $element->getAttribute('style');
        if ($style === '') {
            return null;
        }
        if (preg_match('/(?:^|;)\s*' . preg_quote($property, '/') . '\s*:\s*([^;]+)/i', $style, $m) !== 1) {
            return null;
        }
        $value = trim($m[1]);
        if (preg_match('/^(-?\d+(?:\.\d+)?)px$/', $value, $px) === 1) {
            return (int) round((float) $px[1]);
        }
        if (preg_match('/^(-?\d+(?:\.\d+)?)rem$/', $value, $rem) === 1) {
            return (int) round((float) $rem[1] * 16);
        }
        if ($value === '0') {
            return 0;
        }

        return null;
    }

    public function classSpacing(array $classes, string $prefix, array $themeTokens): ?int
    {
        $base = array_values(array_filter(
            $classes,
            static fn (string $c): bool => ! str_contains($c, ':') && preg_match('/^' . preg_quote($prefix, '/') . '-/', $c) === 1
        ));

        return $base === [] ? null : $this->compiler->resolveSpacing($base, $prefix, $themeTokens);
    }

    public function classBorderWidth(array $classes): ?int
    {
        foreach ($classes as $class) {
            if (str_contains($class, ':')) {
                continue;
            }
            if ($class === 'border') {
                return 1;
            }
            if (preg_match('/^border-(\d{1,2})$/', $class, $m) === 1) {
                return (int) $m[1];
            }
            if (preg_match('/^border-\[(\d+(?:\.\d+)?)px\]$/', $class, $m) === 1) {
                return (int) round((float) $m[1]);
            }
        }

        return null;
    }

    public function firstDescendantColor(DOMXPath $xpath, ?DOMElement $root, string $prefix, array $themeTokens, string $query, ?string $variantPattern = null): ?string
    {
        $nodes = $xpath->query($query, $root);
        if (! $nodes) {
            return null;
        }
        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $color = $this->compiler->resolveColor($this->classTokens($node), $prefix, $themeTokens, $variantPattern);
            if ($color !== null) {
                return $color;
            }
        }

        return null;
    }

    public function maxWidth(array $classes): ?int
    {
        $map = ['max-w-3xl' => 768, 'max-w-4xl' => 896, 'max-w-5xl' => 1024, 'max-w-6xl' => 1152, 'max-w-7xl' => 1280, 'max-w-screen-xl' => 1280, 'max-w-screen-2xl' => 1536];
        foreach ($classes as $c) {
            if (isset($map[$c])) {
                return $map[$c];
            }
            if (preg_match('/^max-w-\[(\d+)px\]$/', $c, $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }

    public function isDarkColor(string $color): bool
    {
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i', ltrim($color), $m)) {
            $luminance = (0.299 * hexdec($m[1]) + 0.587 * hexdec($m[2]) + 0.114 * hexdec($m[3])) / 255;
            return $luminance < 0.45;
        }

        return false;
    }

    public function guessNetworkFromText(string $text): string
    {
        $lower = strtolower($text);
        foreach (['instagram', 'telegram', 'twitter', 'linkedin', 'github', 'youtube', 'facebook', 'whatsapp'] as $net) {
            if (str_contains($lower, $net)) {
                return $net;
            }
        }

        return 'website';
    }

    public function isInsideClaimed(DOMElement $el, \SplObjectStorage $claimed): bool
    {
        $curr = $el->parentNode;
        while ($curr instanceof DOMElement) {
            if ($claimed->contains($curr)) {
                return true;
            }
            $curr = $curr->parentNode;
        }

        return false;
    }

    public function isDescendantOf(DOMElement $el, DOMElement $ancestor): bool
    {
        $curr = $el->parentNode;
        while ($curr instanceof DOMElement) {
            if ($curr === $ancestor) {
                return true;
            }
            $curr = $curr->parentNode;
        }

        return false;
    }

    public function outerHtml(DOMElement $el): string
    {
        return $el->ownerDocument?->saveHTML($el) ?: '';
    }

    public function innerHtml(DOMElement $el): string
    {
        $out = '';
        foreach ($el->childNodes as $child) {
            $out .= $el->ownerDocument?->saveHTML($child) ?: '';
        }

        return trim($out);
    }

    public function findMobileBottomBarRoot(DOMXPath $xpath): ?DOMElement
    {
        $queries = [
            '//*[contains(concat(" ", normalize-space(@class), " "), " tb-mobile-bottom-bar ") or contains(concat(" ", normalize-space(@class), " "), " mobile-bottom-bar ") or contains(concat(" ", normalize-space(@class), " "), " bottom-nav ") or contains(concat(" ", normalize-space(@class), " "), " bottom-bar ") or contains(@class, "bottom-nav") or contains(@class, "bottom-bar") or @data-mobile-bottom-bar]',
            '//nav[.//*[@data-bnav-tab]]',
            '//nav[contains(concat(" ", normalize-space(@class), " "), " fixed ") and contains(concat(" ", normalize-space(@class), " "), " bottom-0 ")]',
            '//div[contains(concat(" ", normalize-space(@class), " "), " fixed ") and contains(concat(" ", normalize-space(@class), " "), " bottom-0 ") and .//a]',
        ];
        foreach ($queries as $query) {
            $node = $xpath->query($query)->item(0);
            if ($node instanceof DOMElement && strtolower($node->tagName) !== 'header') {
                return $node;
            }
        }

        return null;
    }

    public function hasTopHeaderMarkup(DOMXPath $xpath, ?DOMElement $root, ?DOMElement $mbbRoot): bool
    {
        if (! $root instanceof DOMElement) {
            return false;
        }
        if ($root->hasAttribute('class') && str_contains($root->getAttribute('class'), 'tb-mbb-only-placeholder')) {
            return false;
        }
        if ($mbbRoot instanceof DOMElement && $root === $mbbRoot) {
            return false;
        }
        if ($xpath->query('//header')->length > 0) {
            return true;
        }
        if ($mbbRoot instanceof DOMElement) {
            // Only MBB was present in the document, no separate top header.
            $nonMbbNodes = $xpath->query('//body/*[not(contains(@class,"tb-mobile-bottom-bar")) and not(contains(@class,"mobile-bottom-bar")) and not(contains(@class,"bottom-nav")) and not(contains(@class,"bottom-bar"))]');
            return $nonMbbNodes->length > 0 && $xpath->query('//nav|//a|//button')->length > $xpath->query('.//a', $mbbRoot)->length;
        }

        return true;
    }

    public function extractMobileBottomBar(
        DOMXPath $mainXpath,
        ?DOMElement $mainMbbRoot,
        array $raw,
        string $mainCss,
        array $mainTokens,
        string $importTarget
    ): array {
        $baseMbb = SharedHeaderSchema::mobileBottomBarBaseDefaults();
        $warnings = [];

        if ($importTarget === 'top_header') {
            return [
                'props' => array_merge($baseMbb, ['mobile_bottom_bar_enable' => false]),
                'status' => 'base_fallback',
                'warnings' => [],
            ];
        }

        $rawMbbHtml = trim((string) ($raw['mbb_html'] ?? $raw['mbb_payload'] ?? ''));
        $rawMbbCss = trim((string) ($raw['mbb_css'] ?? ''));
        $rawMbbJs = trim((string) ($raw['mbb_js'] ?? ''));
        $explicitMbbInput = $rawMbbHtml !== '' || $rawMbbCss !== '' || $rawMbbJs !== '';
        $mbbRequested = $explicitMbbInput || $importTarget === 'mobile_bottom_bar' || ! empty($raw['mbb_enable']);

        $mbbXpath = $mainXpath;
        $mbbRoot = $mainMbbRoot;
        $mbbCssSource = $mainCss;
        $mbbTokens = $mainTokens;
        $mbbJsSource = (string) ($raw['js'] ?? $raw['javascript'] ?? '');

        if ($explicitMbbInput) {
            $splitMbb = $this->compiler->splitCombinedCode($rawMbbHtml);
            $combinedMbbCss = trim($splitMbb['css'] . "\n" . $rawMbbCss);
            $combinedMbbJs = trim($splitMbb['js'] . "\n" . $rawMbbJs);
            $mbbHtmlDoc = $splitMbb['html'] !== '' ? $splitMbb['html'] : $rawMbbHtml;

            if ($combinedMbbCss !== '') {
                $mbbCssSource = trim($mainCss . "\n" . $combinedMbbCss);
                $mbbTokens = $this->compiler->extractThemeTokens($mbbCssSource);
            }
            if ($combinedMbbJs !== '') {
                $mbbJsSource = $combinedMbbJs;
            }
            if ($mbbHtmlDoc !== '') {
                [$cleanMbbHtml] = $this->cleanHtml($mbbHtmlDoc, $combinedMbbJs !== '');
                $mbbDom = $this->loadDocument($cleanMbbHtml);
                if ($mbbDom instanceof DOMDocument) {
                    $mbbXpath = new DOMXPath($mbbDom);
                    $mbbRoot = $this->findMobileBottomBarRoot($mbbXpath) ?? $mbbXpath->query('//nav')->item(0);
                    if (! $mbbRoot instanceof DOMElement) {
                        $mbbRoot = null;
                    }
                } else {
                    $mbbRoot = null;
                }
            }
        }

        $extractedMbbCss = $this->extractMbbCustomCss($mbbCssSource, $mbbRoot, $mbbTokens);
        $hasMbbSignal = ($mbbRoot instanceof DOMElement) || $extractedMbbCss !== '';

        if (! $hasMbbSignal) {
            if ($mbbRequested) {
                $warnings[] = 'استایل منوی پایین موبایل در کد ورودی یافت نشد یا نامعتبر بود؛ استایل پایه (Base Style) به‌صورت مستقل روی منوی پایین موبایل اعمال شد.';

                return [
                    'props' => array_merge($baseMbb, [
                        'mobile_bottom_bar_enable' => true,
                        'mobile_bottom_bar_items' => SharedHeaderSchema::defaultMobileBottomBarItems(),
                    ]),
                    'status' => 'base_fallback',
                    'warnings' => $warnings,
                ];
            }

            return [
                'props' => array_merge($baseMbb, ['mobile_bottom_bar_enable' => false]),
                'status' => 'base_fallback',
                'warnings' => [],
            ];
        }

        $mbbProps = $baseMbb;
        $mbbProps['mobile_bottom_bar_enable'] = true;

        if ($mbbRoot instanceof DOMElement) {
            $mbbClasses = $this->classTokens($mbbRoot);
            $scanMbbClasses = $this->headerScanClasses($mbbXpath, $mbbRoot, $mbbClasses);

            $mbbBg = $this->inlineColor($mbbRoot, 'background-color')
                ?? $this->inlineColor($mbbRoot, 'background')
                ?? $this->compiler->resolveColor($scanMbbClasses, 'bg', $mbbTokens);
            if ($mbbBg !== null) {
                $mbbProps['mobile_bottom_bar_bg'] = $mbbBg;
            }

            $mbbText = $this->inlineColor($mbbRoot, 'color')
                ?? $this->compiler->resolveColor($scanMbbClasses, 'text', $mbbTokens);
            if ($mbbText !== null) {
                $mbbProps['mobile_bottom_bar_text_color'] = $mbbText;
            }

            $mbbBorder = $this->inlineColor($mbbRoot, 'border-top-color')
                ?? $this->inlineColor($mbbRoot, 'border-color')
                ?? $this->compiler->resolveColor($scanMbbClasses, 'border', $mbbTokens);
            if ($mbbBorder !== null) {
                $mbbProps['mobile_bottom_bar_border_color'] = $mbbBorder;
            }
            if ($this->hasAnyClass($scanMbbClasses, ['border-t', 'border'])) {
                $mbbProps['mobile_bottom_bar_border_width'] = 1;
            } elseif ($this->hasAnyClass($scanMbbClasses, ['border-0', 'border-t-0'])) {
                $mbbProps['mobile_bottom_bar_border_width'] = 0;
            }

            $mbbHeight = $this->firstPositiveInt([
                $this->inlineLength($mbbRoot, 'height'),
                $this->inlineLength($mbbRoot, 'min-height'),
                $this->compiler->resolveSpacing($mbbClasses, 'h', $mbbTokens),
                $this->compiler->resolveSpacing($scanMbbClasses, 'h', $mbbTokens),
            ]);
            if ($mbbHeight !== null) {
                $mbbProps['mobile_bottom_bar_height'] = max(44, min(80, $mbbHeight));
            }

            if ($this->hasAnyClass($scanMbbClasses, ['sticky'])) {
                $mbbProps['mobile_bottom_bar_position'] = 'sticky';
            } elseif ($this->hasAnyClass($scanMbbClasses, ['fixed'])) {
                $mbbProps['mobile_bottom_bar_position'] = 'fixed';
            }

            foreach ($scanMbbClasses as $cls) {
                if (preg_match('/^backdrop-blur(?:-(none|sm|md|lg|xl|2xl|3xl|\[(\d+)px\]))?$/', $cls, $m)) {
                    $mbbProps['mobile_bottom_bar_blur'] = match ($m[1] ?? '') {
                        'none' => 0,
                        'sm' => 4,
                        '' => 8,
                        'md' => 12,
                        'lg' => 16,
                        'xl' => 24,
                        '2xl' => 32,
                        '3xl' => 40,
                        default => isset($m[2]) ? max(0, min(40, (int) $m[2])) : 12,
                    };
                }
                if (preg_match('/^z-\[?(\d+)\]?$/', $cls, $zm)) {
                    $mbbProps['mobile_bottom_bar_z_index'] = max(100, min(9999, (int) $zm[1]));
                }
            }

            $mbbShadow = $this->compiler->resolveShadow($scanMbbClasses, $mbbTokens);
            if ($mbbShadow !== null) {
                $mbbProps['mobile_bottom_bar_shadow'] = $this->shadowToStructured($mbbShadow);
            }

            if (preg_match('/safe-area-inset/i', $this->outerHtml($mbbRoot) . $mbbCssSource)) {
                $mbbProps['mobile_bottom_bar_safe_area'] = true;
            }
            if (preg_match('/scroll|hide|tb-mbb--hidden/i', $mbbJsSource . $mbbCssSource)) {
                $mbbProps['mobile_bottom_bar_smart'] = true;
            }

            $activeColor = $this->firstDescendantColor($mbbXpath, $mbbRoot, 'text', $mbbTokens, './/*[contains(@class,"active") or @aria-current="page"]');
            if ($activeColor !== null) {
                $mbbProps['mobile_bottom_bar_active_color'] = $activeColor;
            }

            $items = $this->extractMobileBottomBarItems($mbbXpath, $mbbRoot);
            $mbbProps['mobile_bottom_bar_items'] = $items !== [] ? $items : SharedHeaderSchema::defaultMobileBottomBarItems();
            $warnings[] = $items !== []
                ? sprintf('منوی پایین موبایل با %d آیتم و استایل اختصاصی استخراج شد.', count($items))
                : 'استایل منوی پایین موبایل استخراج شد و آیتم‌های پیش‌نمایش پایه متصل شدند.';
        } else {
            $mbbProps['mobile_bottom_bar_items'] = SharedHeaderSchema::defaultMobileBottomBarItems();
            $warnings[] = 'قوانین CSS منوی پایین موبایل به‌صورت مستقل استخراج و اعمال شد.';
        }

        if ($extractedMbbCss !== '') {
            $mbbProps['mobile_bottom_bar_custom_css'] = $extractedMbbCss;
        }

        return [
            'props' => $mbbProps,
            'status' => 'imported',
            'warnings' => $warnings,
        ];
    }

    public function extractMobileBottomBarItems(DOMXPath $xpath, DOMElement $mbbRoot): array
    {
        $items = [];
        $links = $xpath->query('.//a | .//button', $mbbRoot);
        if (! $links) {
            return [];
        }
        $defaultIcons = ['home', 'shopping-bag', 'shopping-cart', 'user', 'heart'];
        foreach ($links as $idx => $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $label = $this->textWithoutSvgOrHidden($node, 20);
            if ($label === '') {
                $label = trim($node->getAttribute('aria-label'));
            }
            if ($label === '') {
                continue;
            }
            $href = strtolower($node->tagName) === 'a' ? trim($node->getAttribute('href')) : '#';
            if ($href === '') {
                $href = '#';
            }
            $icon = $defaultIcons[$idx % count($defaultIcons)];
            $dataIcon = trim($node->getAttribute('data-icon'));
            $bnavTab = strtolower(trim($node->getAttribute('data-bnav-tab')));
            if ($dataIcon !== '') {
                $icon = $dataIcon;
            } elseif ($bnavTab !== '') {
                $icon = match ($bnavTab) {
                    'home' => 'home',
                    'services', 'categories', 'solutions' => 'grid',
                    'search' => 'search',
                    'action', 'consult', 'contact', 'chat' => 'message-circle',
                    'menu' => 'menu',
                    'cart' => 'shopping-cart',
                    'account', 'profile' => 'user',
                    default => $icon,
                };
            } elseif (preg_match('/جستجو/u', $label)) {
                $icon = 'search';
            } elseif (preg_match('/منو/u', $label)) {
                $icon = 'menu';
            } elseif (preg_match('/مشاوره|تماس|پشتیبانی/u', $label)) {
                $icon = 'message-circle';
            } elseif (preg_match('/راهکار|خدمات|دسته/u', $label)) {
                $icon = 'grid';
            }
            $item = [
                'label' => $label,
                'url' => $href,
                'icon' => $icon,
                'page_id_source' => 'custom',
            ];
            $badgeNode = $xpath->query('.//*[contains(@class,"badge") or contains(@class,"count")]', $node)->item(0);
            if ($badgeNode instanceof DOMElement) {
                $badgeText = $this->text($badgeNode, 12);
                if ($badgeText !== '') {
                    $item['badge'] = $badgeText;
                }
            }
            $items[] = $item;
            if (count($items) >= 6) {
                break;
            }
        }

        return $items;
    }

    public function extractMbbCustomCss(string $css, ?DOMElement $mbbRoot, array $themeTokens): string
    {
        $css = $this->compiler->cleanCss($css);
        if ($css === '') {
            return '';
        }

        $mbbId = $mbbRoot instanceof DOMElement ? trim($mbbRoot->getAttribute('id')) : '';
        $blocks = [];
        $len = strlen($css);
        $i = 0;
        while ($i < $len) {
            $brace = strpos($css, '{', $i);
            if ($brace === false) {
                break;
            }
            $prelude = trim(substr($css, $i, $brace - $i));
            $depth = 1;
            $j = $brace + 1;
            while ($j < $len && $depth > 0) {
                if ($css[$j] === '{') {
                    $depth++;
                } elseif ($css[$j] === '}') {
                    $depth--;
                }
                $j++;
            }
            $body = substr($css, $brace + 1, max(0, $j - $brace - 2));
            $i = $j;

            if ($prelude === '' || str_starts_with($prelude, '@theme')) {
                continue;
            }
            $isMbbRule = (bool) preg_match('/\b(tb-mobile-bottom-bar|tb-mbb-|mobile-bottom-bar|bottom-nav|bottom-bar)\b/i', $prelude)
                || ($mbbId !== '' && str_contains($prelude, '#' . $mbbId));
            if ($isMbbRule) {
                $rewritten = (string) preg_replace('/\.(?:mobile-bottom-bar|bottom-nav|bottom-bar)\b/i', '.tb-mobile-bottom-bar', $prelude);
                if ($mbbId !== '') {
                    $rewritten = str_replace('#' . $mbbId, '.tb-mobile-bottom-bar', $rewritten);
                }
                $blocks[] = $rewritten . ' {' . $body . '}';
            }
        }

        $out = trim(implode("\n", $blocks));
        if ($out !== '' && ! empty($themeTokens['colors'])) {
            foreach ($themeTokens['colors'] as $name => $val) {
                $out = str_replace('var(--color-' . $name . ')', $val, $out);
                $out = str_replace('var(--' . $name . ')', $val, $out);
            }
        }

        return $out;
    }

    public function stripMbbRulesFromTopHeaderCss(string $css): string
    {
        if (trim($css) === '' || ! preg_match('/\b(tb-mobile-bottom-bar|tb-mbb-|mobile-bottom-bar|bottom-nav|bottom-bar)\b/i', $css)) {
            return $css;
        }

        $kept = [];
        $len = strlen($css);
        $i = 0;
        while ($i < $len) {
            $brace = strpos($css, '{', $i);
            if ($brace === false) {
                $tail = trim(substr($css, $i));
                if ($tail !== '') {
                    $kept[] = $tail;
                }
                break;
            }
            $prelude = trim(substr($css, $i, $brace - $i));
            $depth = 1;
            $j = $brace + 1;
            while ($j < $len && $depth > 0) {
                if ($css[$j] === '{') {
                    $depth++;
                } elseif ($css[$j] === '}') {
                    $depth--;
                }
                $j++;
            }
            $fullBlock = substr($css, $i, $j - $i);
            $i = $j;
            if (! preg_match('/\b(tb-mobile-bottom-bar|tb-mbb-|mobile-bottom-bar|bottom-nav|bottom-bar)\b/i', $prelude)) {
                $kept[] = trim($fullBlock);
            }
        }

        return trim(implode("\n", $kept));
    }

    public function extractCustomCssVariables(string $css): array
    {
        if (trim($css) === '') {
            return [];
        }

        // Strip @media / :has() override blocks first so we capture base defaults first.
        $vars = [];
        if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+);/', $css, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $name = trim($m[1]);
                $value = trim($m[2]);
                if ($name === '' || $value === '') {
                    continue;
                }
                $isColor = (bool) preg_match('/^(?:#[0-9a-f]{3,8}|rgba?\(|hsla?\(|oklch\(|color-mix\()/i', $value);
                if (! isset($vars[$name])) {
                    $vars[$name] = [
                        'name' => $name,
                        'value' => $value,
                        'is_color' => $isColor,
                    ];
                } elseif (preg_match('/^#[0-9a-f]{3,8}$/i', $value) === 1 && preg_match('/^#[0-9a-f]{3,8}$/i', $vars[$name]['value']) !== 1) {
                    // Prefer plain hex fallback when multiple declarations exist
                    $vars[$name]['value'] = $value;
                    $vars[$name]['is_color'] = true;
                }
            }
        }

        return array_values(array_slice($vars, 0, 60));
    }

    public function extractCustomLinksAndTexts(DOMXPath $xpath): array
    {
        $links = [];
        $linkIndex = 0;
        foreach ($xpath->query('//a') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $text = trim(preg_replace('/\s+/', ' ', $node->textContent) ?? '');
            $href = trim($node->getAttribute('href'));
            if ($text !== '' || $href !== '') {
                $links[] = [
                    'index' => $linkIndex,
                    'text' => mb_substr($text, 0, 1000),
                    'href' => mb_substr($href !== '' ? $href : '#', 0, 300),
                ];
            }
            $linkIndex++;
            if (count($links) >= 40) {
                break;
            }
        }

        $texts = [];
        $tagCounts = [];
        foreach ($xpath->query('//h1 | //h2 | //h3 | //h4 | //button | //p') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            $perTagIndex = $tagCounts[$tag] ?? 0;
            $tagCounts[$tag] = $perTagIndex + 1;
            $text = trim(preg_replace('/\s+/', ' ', $node->textContent) ?? '');
            if ($text !== '') {
                $texts[] = [
                    'index' => $perTagIndex,
                    'tag' => $tag,
                    'text' => mb_substr($text, 0, 1000),
                ];
            }
            if (count($texts) >= 40) {
                break;
            }
        }

        return ['links' => $links, 'texts' => $texts];
    }

    public function extractSuggestedTitle(DOMXPath $xpath, array $raw): string
    {
        $explicit = trim((string) ($raw['title'] ?? ''));
        if ($explicit !== '') {
            return mb_substr($explicit, 0, 120);
        }

        foreach (['//h1', '//h2', '//a[contains(@class,"brand")]', '//header//a[1]'] as $query) {
            $node = $xpath->query($query)->item(0);
            if ($node instanceof DOMElement) {
                $text = trim(preg_replace('/\s+/', ' ', $node->textContent) ?? '');
                if ($text !== '' && mb_strlen($text) <= 80) {
                    return $text;
                }
            }
        }

        return '';
    }
}
