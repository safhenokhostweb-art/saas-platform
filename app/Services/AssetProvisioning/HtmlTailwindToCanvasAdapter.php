<?php

namespace App\Services\AssetProvisioning;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionRegistry;
use SaaSPlatform\ThemeRuntime\Import\ImportIr;

/**
 * Universal HTML + Tailwind v3/v4 + CSS + JS to Canvas converter (ADR-091).
 *
 * Phase 1: this class is the backward-compatible facade. DOM/CSS/JS analysis
 * is owned by {@see HtmlToIrExtractor} which emits a versioned {@see ImportIr};
 * region props are hydrated by {@see HeaderRegionAdapter},
 * {@see FooterRegionAdapter} and {@see SectionRegionAdapter} through the
 * {@see RegionRegistry}. Only the legacy non-region kinds (slider, button
 * lists, icon lists, motion) still decompose directly from the IR's clean DOM.
 */
class HtmlTailwindToCanvasAdapter
{
    private const MAX_HTML = 400000;

    private const HTML_ROOT_TAGS = 'header|nav|footer|section|main|aside|article|div|form|ul|ol|table|figure|svg|template|p|h[1-6]|span|a|button|img';

    private readonly TailwindCssTokenCompiler $compiler;

    private readonly HtmlToIrExtractor $extractor;

    private readonly FidelityPayloadMapper $mapper;

    private readonly RegionRegistry $registry;

    public function __construct(
        private readonly CanvasAssetContentSanitizer $sanitizer,
        ?TailwindCssTokenCompiler $compiler = null,
    ) {
        $this->compiler = $compiler ?? new TailwindCssTokenCompiler($this->sanitizer);
        $this->extractor = new HtmlToIrExtractor($this->sanitizer, $this->compiler);
        $this->mapper = new FidelityPayloadMapper();
        $this->registry = new RegionRegistry([
            new HeaderRegionAdapter($this->mapper),
            new FooterRegionAdapter($this->mapper),
            new SectionRegionAdapter($this->mapper),
        ]);
    }

    public function extractor(): HtmlToIrExtractor
    {
        return $this->extractor;
    }

    public function regionRegistry(): RegionRegistry
    {
        return $this->registry;
    }

    public function supports(array $raw): bool
    {
        $html = $raw['html'] ?? $raw['markup'] ?? $raw['tailwind_html'] ?? $raw['code'] ?? $raw['payload'] ?? $raw['mbb_html'] ?? $raw['mbb_payload'] ?? null;
        if (! is_string($html) || trim($html) === '') {
            $mbbCss = $raw['mbb_css'] ?? null;
            return is_string($mbbCss) && trim($mbbCss) !== '';
        }

        if (($raw['format'] ?? '') === 'html' || ($raw['source'] ?? '') === 'html') {
            return true;
        }

        $trimmed = ltrim($html);
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return false;
            }
        }

        if (preg_match('/<\s*(' . self::HTML_ROOT_TAGS . ')(?=[\s>\/])/i', $html) === 1) {
            return true;
        }

        return (bool) preg_match('/(?:@theme\b|@keyframes\b|:root\s*\{)/i', $html);
    }

    /**
     * @return array{blocks: array<int, array>, warnings: array<int, string>, meta: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function convert(array $raw): array
    {
        $ir = $this->extractor->extract($raw);
        $structure = $ir->structure;
        $kind = (string) ($structure['kind'] ?? 'header');
        $context = new ImportContext(
            $kind,
            (string) ($structure['detected_kind'] ?? ''),
            (string) ($structure['import_target'] ?? 'both'),
            (string) ($structure['mode'] ?? FidelityModePolicy::MODE_CANONICAL),
            $raw,
        );

        $adapter = $this->registry->forKind($kind);
        $isRegion = $adapter !== null && in_array($kind, ['header', 'footer', 'section'], true);

        if ($context->isFullFidelity()) {
            if ($isRegion) {
                $binding = $adapter->adapt($ir, $context);
                $block = $binding->toBlock();
                $meta = $binding->meta;
            } else {
                $block = $this->convertGenericFullFidelity($ir, $context);
                $meta = $this->mapper->fullFidelityMeta($ir);
                $meta['part_status'] = [];
            }

            return [
                'blocks' => [$block],
                'warnings' => $ir->warningMessages(),
                'meta' => $meta,
            ];
        }

        if ($isRegion) {
            $binding = $adapter->adapt($ir, $context);

            return [
                'blocks' => [$binding->toBlock()],
                'warnings' => $ir->warningMessages(),
                'meta' => $binding->meta,
            ];
        }

        return $this->convertNonRegion($ir, $kind);
    }

    /**
     * @return array{id: string, type: string, props: array<string, mixed>}
     */
    private function convertGenericFullFidelity(ImportIr $ir, ImportContext $context): array
    {
        $kind = $ir->kind();
        $type = match ($kind) {
            'footer' => 'nav_footer',
            'section' => 'section',
            'slider' => 'slider',
            'button_list', 'button' => 'button_list',
            'icon_list', 'icon' => 'icon_list',
            'motion' => 'module:motion',
            default => 'nav_header',
        };

        $props = $type === 'nav_header'
            ? SharedHeaderSchema::fullDefaultProps('default')
            : BlockRegistry::fullDefaultProps($type);

        $props['direction'] = $this->mapper->direction($ir, $context);
        $fidelityProps = $this->mapper->fullFidelityProps($ir);
        foreach ($fidelityProps as $key => $value) {
            $props[$key] = $value;
        }

        $sanitizedHtml = (string) ($ir->bindings['fidelity']['sanitized_html'] ?? $ir->fidelity->sanitizedHtml());
        $sanitizedCss = (string) ($ir->bindings['fidelity']['sanitized_css'] ?? $ir->fidelity->sanitizedCss());

        return [
            'id' => 'custom_' . substr(md5($sanitizedHtml . $sanitizedCss), 0, 10),
            'type' => $type,
            'props' => $props,
        ];
    }

    /**
     * Legacy decomposition path for non-region kinds (slider, button/icon
     * lists, motion). Comes from the same Import IR (clean DOM + tokens).
     *
     * @return array{blocks: array<int, array>, warnings: array<int, string>, meta: array<string, mixed>}
     *
     * @throws ValidationException
     */
    private function convertNonRegion(ImportIr $ir, string $kind): array
    {
        $cleanHtml = $ir->fidelity->html;
        $preparedCss = (string) ($ir->structure['prepared_css'] ?? '');
        $themeTokens = is_array($ir->tokens['theme_tokens'] ?? null) ? $ir->tokens['theme_tokens'] : [];
        $keyframes = is_array($ir->tokens['keyframes'] ?? null) ? $ir->tokens['keyframes'] : [];

        $dom = $this->extractor->loadDocument($cleanHtml);
        if (! $dom instanceof DOMDocument) {
            throw ValidationException::withMessages([
                'blocks' => 'ساختار HTML قابل پردازش نبود؛ بسته‌شدن تگ‌ها را بررسی کنید.',
            ]);
        }
        $xpath = new DOMXPath($dom);
        $root = $this->extractor->findRoot($xpath, $kind);
        $rootClasses = $this->extractor->classTokens($root);

        $warnings = [];
        $tailWarnings = [];
        foreach ($ir->diagnostics as $diagnostic) {
            if ($diagnostic->message === '') {
                continue;
            }
            if (in_array($diagnostic->code, ['css.theme_tokens', 'js.shrink_ignored', 'css.scoped'], true)) {
                $tailWarnings[] = $diagnostic->message;
            } elseif ($diagnostic->isWarning()) {
                $warnings[] = $diagnostic->message;
            }
        }

        if ($kind === 'slider') {
            $block = $this->convertSlider($xpath, $root, $rootClasses, $cleanHtml, $preparedCss, $themeTokens, $warnings);
        } elseif ($kind === 'button_list' || $kind === 'button') {
            $block = $this->convertButtonList($xpath, $root, $kind, $cleanHtml, $preparedCss, $themeTokens, $warnings);
        } elseif ($kind === 'icon_list' || $kind === 'icon') {
            $block = $this->convertIconList($xpath, $root, $kind, $cleanHtml, $preparedCss, $themeTokens, $warnings);
        } else {
            $block = $this->convertMotion($xpath, $root, $cleanHtml, $preparedCss, $keyframes, $warnings);
        }

        $warnings = array_values(array_unique(array_merge($warnings, $tailWarnings)));
        $meta = $this->mapper->canonicalMeta($ir);
        $meta['part_status'] = [];

        return [
            'blocks' => [$block],
            'warnings' => $warnings,
            'meta' => $meta,
        ];
    }

    private function convertSlider(
        DOMXPath $xpath,
        ?DOMElement $root,
        array $rootClasses,
        string $cleanHtml,
        string $preparedCss,
        array $themeTokens,
        array &$warnings
    ): array {
        $baseDefaults = BlockRegistry::fullDefaultProps('slider');
        $scanClasses = $this->extractor->allDocumentClasses($xpath, $root);
        $slideNodes = $xpath->query('.//*[contains(concat(" ", @class, " "), " slide ") or contains(concat(" ", @class, " "), " swiper-slide ") or contains(concat(" ", @class, " "), " carousel-item ") or @data-slide]', $root);
        if ($slideNodes === false || $slideNodes->length === 0) {
            $slideNodes = $root instanceof DOMElement ? $xpath->query('./div/div | ./ul/li | ./article | ./figure', $root) : false;
        }

        $slides = [];
        if ($slideNodes !== false) {
            foreach ($slideNodes as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }
                $img = $xpath->query('.//img[1]', $node)->item(0);
                $h = $xpath->query('.//h1 | .//h2 | .//h3', $node)->item(0);
                $p = $xpath->query('.//p[1]', $node)->item(0);
                $a = $xpath->query('.//a[@href][1]', $node)->item(0);

                $title = $h instanceof DOMElement ? $this->extractor->text($h, 120) : '';
                $subtitle = $p instanceof DOMElement ? $this->extractor->text($p, 300) : '';
                $image = $img instanceof DOMElement ? $this->sanitizer->sanitizeUrl($img->getAttribute('src'), '') : '';
                $ctaText = $a instanceof DOMElement ? $this->extractor->text($a, 50) : '';
                $link = $a instanceof DOMElement ? $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '') : '';

                if ($title === '' && $subtitle === '' && $image === '') {
                    continue;
                }

                $slides[] = [
                    'image' => $image,
                    'badge' => '',
                    'title' => $title,
                    'highlight' => '',
                    'subtitle' => $subtitle,
                    'description' => '',
                    'cta_text' => $ctaText,
                    'link' => $link,
                    'secondary_cta_text' => '',
                    'secondary_link' => '',
                    'align' => 'auto',
                ];
            }
        }

        $direction = 'rtl';
        $hasControls = $xpath->query('.//button[contains(@aria-label,"prev") or contains(@aria-label,"next") or contains(@class,"prev") or contains(@class,"next") or contains(@class,"arrow")]', $root)->length > 0;

        $props = array_replace($baseDefaults, [
            'slides' => $slides,
            'autoplay' => str_contains(strtolower($cleanHtml), 'autoplay'),
            'transition' => str_contains(strtolower($cleanHtml), 'fade') ? 'fade' : 'slide',
            'boxed' => $this->extractor->hasAnyClass($scanClasses, ['max-w-7xl', 'max-w-6xl', 'rounded-2xl', 'rounded-3xl']),
            'show_slider_buttons' => $hasControls,
            'hide_controls' => ! $hasControls,
            'direction' => $direction,
            'custom_css' => $preparedCss,
        ]);

        $warnings[] = sprintf('اسلایدر با %d اسلاید استخراج شد.', count($slides));

        return [
            'id' => 'sld_html_' . substr(md5($cleanHtml), 0, 8),
            'type' => 'slider',
            'props' => $props,
        ];
    }

    private function convertButtonList(
        DOMXPath $xpath,
        ?DOMElement $root,
        string $kind,
        string $cleanHtml,
        string $preparedCss,
        array $themeTokens,
        array &$warnings
    ): array {
        $items = [];
        $nodes = $xpath->query('.//a | .//button', $root);
        $transitionMs = 200;

        if ($nodes !== false) {
            foreach ($nodes as $btnEl) {
                if (! $btnEl instanceof DOMElement) {
                    continue;
                }
                $parsed = $this->extractor->parseStyledButton($xpath, $btnEl, $themeTokens);
                if ($parsed['text'] === '' && $parsed['svg_snapshot'] === '') {
                    continue;
                }
                if ($parsed['transition_duration'] !== null) {
                    $transitionMs = $parsed['transition_duration'];
                }
                $items[] = [
                    'text' => $parsed['text'],
                    'url' => $parsed['url'],
                    'icon' => '',
                    'svg_snapshot' => $parsed['svg_snapshot'],
                    'style' => $parsed['style'],
                    'bg_color' => $parsed['bg_color'],
                    'text_color' => $parsed['text_color'],
                    'border_color' => $parsed['border_color'],
                    'hover_bg_color' => $parsed['hover_bg_color'],
                    'hover_text_color' => $parsed['hover_text_color'],
                    'border_radius' => $parsed['radius'] !== null ? $parsed['radius'] . 'px' : '',
                ];
            }
        }

        if ($kind === 'button' && count($items) === 1) {
            return [
                'id' => 'btn_html_' . substr(md5($cleanHtml), 0, 8),
                'type' => 'button',
                'props' => array_replace(BlockRegistry::fullDefaultProps('button'), [
                    'text' => $items[0]['text'],
                    'url' => $items[0]['url'],
                    'style' => in_array($items[0]['style'], ['primary', 'secondary'], true) ? $items[0]['style'] : 'primary',
                    'style_mode' => 'custom',
                ]),
            ];
        }

        $rootClasses = $this->extractor->classTokens($root);
        $layout = $this->extractor->hasAnyClass($rootClasses, ['flex-col']) ? 'column' : ($this->extractor->hasAnyClass($rootClasses, ['flex-wrap']) ? 'wrap' : 'row');
        $gapPx = $this->compiler->resolveSpacing($rootClasses, 'gap', $themeTokens);
        $direction = 'rtl';

        $props = array_replace(BlockRegistry::fullDefaultProps('button_list'), [
            'items' => $items,
            'layout' => $layout,
            'gap' => $gapPx !== null ? $gapPx . 'px' : '12px',
            'align' => $this->extractor->hasAnyClass($rootClasses, ['justify-center', 'text-center']) ? 'center' : 'start',
            'direction' => $direction,
            'transition_duration' => $transitionMs,
            'custom_css' => $preparedCss,
        ]);

        $warnings[] = sprintf('%d دکمه با استایل و ترانزیشن اختصاصی استخراج شد.', count($items));

        return [
            'id' => 'btnl_html_' . substr(md5($cleanHtml), 0, 8),
            'type' => 'button_list',
            'props' => $props,
        ];
    }

    private function convertIconList(
        DOMXPath $xpath,
        ?DOMElement $root,
        string $kind,
        string $cleanHtml,
        string $preparedCss,
        array $themeTokens,
        array &$warnings
    ): array {
        $items = [];
        $listNodes = $xpath->query('.//li | ./div/div | ./div/a', $root);
        if ($listNodes === false || $listNodes->length === 0) {
            $listNodes = $xpath->query('./*', $root);
        }

        if ($listNodes !== false) {
            foreach ($listNodes as $row) {
                if (! $row instanceof DOMElement) {
                    continue;
                }
                $rowClasses = $this->extractor->classTokens($row);
                $svgEl = $xpath->query('.//*[local-name()="svg"][1]', $row)->item(0);
                $svgSnapshot = $svgEl instanceof DOMElement
                    ? $this->sanitizer->cleanSvg($this->extractor->outerHtml($svgEl))
                    : '';

                $label = '';
                $desc = '';
                $titleNode = $xpath->query('.//h3 | .//h4 | .//strong | .//span[not(*[local-name()="svg"])]', $row)->item(0);
                if ($titleNode instanceof DOMElement) {
                    $label = $this->extractor->text($titleNode, 140);
                }
                if ($label === '') {
                    $label = $this->extractor->text($row, 140);
                }
                $descNode = $xpath->query('.//p[1]', $row)->item(0);
                if ($descNode instanceof DOMElement && $this->extractor->text($descNode, 240) !== $label) {
                    $desc = $this->extractor->text($descNode, 240);
                }

                $url = '';
                if (strtolower($row->tagName) === 'a' && $row->hasAttribute('href')) {
                    $url = $this->sanitizer->sanitizeUrl($row->getAttribute('href'), '');
                } else {
                    $a = $xpath->query('.//a[@href][1]', $row)->item(0);
                    if ($a instanceof DOMElement) {
                        $url = $this->sanitizer->sanitizeUrl($a->getAttribute('href'), '');
                    }
                }

                if ($label === '' && $svgSnapshot === '') {
                    continue;
                }

                $iconHolder = $svgEl?->parentNode instanceof DOMElement ? $svgEl->parentNode : $row;
                $iconClasses = $this->extractor->classTokens($iconHolder);
                $iconColor = $this->compiler->resolveColor($iconClasses, 'text', $themeTokens) ?? '';
                $iconBg = $this->compiler->resolveColor($iconClasses, 'bg', $themeTokens) ?? '';
                $textColor = $this->compiler->resolveColor($rowClasses, 'text', $themeTokens) ?? '';

                $items[] = [
                    'label' => $label,
                    'description' => $desc,
                    'url' => $url,
                    'icon' => $svgSnapshot !== '' ? '' : 'check',
                    'svg_snapshot' => $svgSnapshot,
                    'icon_color' => $iconColor,
                    'icon_bg_color' => $iconBg,
                    'text_color' => $textColor,
                ];
            }
        }

        if ($kind === 'icon' && $items !== []) {
            return [
                'id' => 'ico_html_' . substr(md5($cleanHtml), 0, 8),
                'type' => 'icon',
                'props' => array_replace(BlockRegistry::fullDefaultProps('icon'), [
                    'name' => $items[0]['icon'] ?: 'sparkles',
                    'svg_snapshot' => $items[0]['svg_snapshot'],
                ]),
            ];
        }

        $rootClasses = $this->extractor->classTokens($root);
        $cols = $this->extractor->detectGridColumns($rootClasses);
        $layout = $cols > 1 ? 'grid' : ($this->extractor->hasAnyClass($rootClasses, ['flex-row', 'inline-flex']) ? 'horizontal' : 'vertical');
        $gapPx = $this->compiler->resolveSpacing($rootClasses, 'gap', $themeTokens);
        $direction = 'rtl';

        $props = array_replace(BlockRegistry::fullDefaultProps('icon_list'), [
            'items' => $items,
            'layout' => $layout,
            'columns' => max(1, min(6, $cols)),
            'gap' => $gapPx !== null ? $gapPx . 'px' : '12px',
            'direction' => $direction,
            'custom_css' => $preparedCss,
        ]);

        $warnings[] = sprintf('لیست آیکون با %d آیتم و SVGهای بومی استخراج شد.', count($items));

        return [
            'id' => 'icol_html_' . substr(md5($cleanHtml), 0, 8),
            'type' => 'icon_list',
            'props' => $props,
        ];
    }

    private function convertMotion(
        DOMXPath $xpath,
        ?DOMElement $root,
        string $cleanHtml,
        string $preparedCss,
        array $keyframes,
        array &$warnings
    ): array {
        $innerHtml = $root instanceof DOMElement ? $this->extractor->outerHtml($root) : $cleanHtml;
        $direction = 'rtl';

        $props = array_replace(BlockRegistry::fullDefaultProps('module:motion'), [
            'motion_asset_id' => '',
            'placement' => 'section',
            'enabled' => true,
            'motion_params' => [
                'html' => $innerHtml,
                'custom_css' => $preparedCss,
                'keyframes' => array_keys($keyframes),
                'direction' => $direction,
            ],
        ]);

        $warnings[] = sprintf('موشن گرافیک با %d انیمیشن @keyframes آماده پیش‌نمایش و ویرایش شد.', count($keyframes));

        return [
            'id' => 'mot_html_' . substr(md5($cleanHtml), 0, 8),
            'type' => 'module:motion',
            'props' => $props,
        ];
    }
}
