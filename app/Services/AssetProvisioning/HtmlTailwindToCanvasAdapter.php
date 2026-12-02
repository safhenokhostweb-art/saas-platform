<?php

namespace App\Services\AssetProvisioning;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

/**
 * Converts an authored HTML/Tailwind/CSS/JS header, footer or section into
 * canonical Canvas blocks (ADR-091: Base Structure + Isolated Skin).
 *
 * Fidelity & Isolation rules:
 *  - supports unified combined paste (HTML + Tailwind v4 @theme + raw CSS + JS
 *    even without <style>/<script> tags) as well as separate html/css/js inputs;
 *  - preserves 100% of the canonical family schema (SharedHeaderSchema for
 *    nav_header, BlockRegistry for nav_footer and section) so every standard
 *    inspector control remains editable;
 *  - extracts Tailwind v4 @theme variables, data-shrunk: / group-data-shrunk
 *    shrink rules, and JS IntersectionObserver / scroll shrink signals into
 *    native Canvas props;
 *  - stores authored CSS in the block's scoped `custom_css` slot (rendered
 *    under `#tb-...` via HeaderCustomCss so styles never leak);
 *  - scripts, event handlers and javascript: URLs are never executed.
 */
class HtmlTailwindToCanvasAdapter
{
    private const MAX_HTML = 400000;

    private const MAX_CSS = 200000;

    private const HTML_ROOT_TAGS = 'header|nav|footer|section|main|aside|article|div|form|ul|ol|table|figure|svg|template|p|h[1-6]|span|a|button|img';

    /** Tailwind palette shades 50..950 for the families used in real headers. */
    private const PALETTE = [
        'slate' => ['#f8fafc', '#f1f5f9', '#e2e8f0', '#cbd5e1', '#94a3b8', '#64748b', '#475569', '#334155', '#1e293b', '#0f172a', '#020617'],
        'gray' => ['#f9fafb', '#f3f4f6', '#e5e7eb', '#d1d5db', '#9ca3af', '#6b7280', '#4b5563', '#374151', '#1f2937', '#111827', '#030712'],
        'zinc' => ['#fafafa', '#f4f4f5', '#e4e4e7', '#d4d4d8', '#a1a1aa', '#71717a', '#52525b', '#3f3f46', '#27272a', '#18181b', '#09090b'],
        'neutral' => ['#fafafa', '#f5f5f5', '#e5e5e5', '#d4d4d4', '#a3a3a3', '#737373', '#525252', '#404040', '#262626', '#171717', '#0a0a0a'],
        'stone' => ['#fafaf9', '#f5f5f4', '#e7e5e4', '#d6d3d1', '#a8a29e', '#78716c', '#57534e', '#44403c', '#292524', '#1c1917', '#0c0a09'],
        'red' => ['#fef2f2', '#fee2e2', '#fecaca', '#fca5a5', '#f87171', '#ef4444', '#dc2626', '#b91c1c', '#991b1b', '#7f1d1d', '#450a0a'],
        'orange' => ['#fff7ed', '#ffedd5', '#fed7aa', '#fdba74', '#fb923c', '#f97316', '#ea580c', '#c2410c', '#9a3412', '#7c2d12', '#431407'],
        'amber' => ['#fffbeb', '#fef3c7', '#fde68a', '#fcd34d', '#fbbf24', '#f59e0b', '#d97706', '#b45309', '#92400e', '#78350f', '#451a03'],
        'yellow' => ['#fefce8', '#fef9c3', '#fef08a', '#fde047', '#facc15', '#eab308', '#ca8a04', '#a16207', '#854d0e', '#713f12', '#422006'],
        'lime' => ['#f7fee7', '#ecfccb', '#d9f99d', '#bef264', '#a3e635', '#84cc16', '#65a30d', '#4d7c0f', '#3f6212', '#365314', '#1a2e05'],
        'green' => ['#f0fdf4', '#dcfce7', '#bbf7d0', '#86efac', '#4ade80', '#22c55e', '#16a34a', '#15803d', '#166534', '#14532d', '#052e16'],
        'emerald' => ['#ecfdf5', '#d1fae5', '#a7f3d0', '#6ee7b7', '#34d399', '#10b981', '#059669', '#047857', '#065f46', '#064e3b', '#022c22'],
        'teal' => ['#f0fdfa', '#ccfbf1', '#99f6e4', '#5eead4', '#2dd4bf', '#14b8a6', '#0d9488', '#0f766e', '#115e59', '#134e4a', '#042f2e'],
        'cyan' => ['#ecfeff', '#cffafe', '#a5f3fc', '#67e8f9', '#22d3ee', '#06b6d4', '#0891b2', '#0e7490', '#155e75', '#164e63', '#083344'],
        'sky' => ['#f0f9ff', '#e0f2fe', '#bae6fd', '#7dd3fc', '#38bdf8', '#0ea5e9', '#0284c7', '#0369a1', '#075985', '#0c4a6e', '#082f49'],
        'blue' => ['#eff6ff', '#dbeafe', '#bfdbfe', '#93c5fd', '#60a5fa', '#3b82f6', '#2563eb', '#1d4ed8', '#1e40af', '#1e3a8a', '#172554'],
        'indigo' => ['#eef2ff', '#e0e7ff', '#c7d2fe', '#a5b4fc', '#818cf8', '#6366f1', '#4f46e5', '#4338ca', '#3730a3', '#312e81', '#1e1b4b'],
        'violet' => ['#f5f3ff', '#ede9fe', '#ddd6fe', '#c4b5fd', '#a78bfa', '#8b5cf6', '#7c3aed', '#6d28d9', '#5b21b6', '#4c1d95', '#2e1065'],
        'purple' => ['#faf5ff', '#f3e8ff', '#e9d5ff', '#d8b4fe', '#c084fc', '#a855f7', '#9333ea', '#7e22ce', '#6b21a8', '#581c87', '#3b0764'],
        'fuchsia' => ['#fdf4ff', '#fae8ff', '#f5d0fe', '#f0abfc', '#e879f9', '#d946ef', '#c026d3', '#a21caf', '#86198f', '#701a75', '#4a044e'],
        'pink' => ['#fdf2f8', '#fce7f3', '#fbcfe8', '#f9a8d4', '#f472b6', '#ec4899', '#db2777', '#be185d', '#9d174d', '#831843', '#500724'],
        'rose' => ['#fff1f2', '#ffe4e6', '#fecdd3', '#fda4af', '#fb7185', '#f43f5e', '#e11d48', '#be123c', '#9f1239', '#881337', '#4c0519'],
    ];

    private const SHADOWS = [
        'sm' => '0 1px 2px rgba(15, 23, 42, 0.08)',
        'DEFAULT' => '0 1px 3px rgba(15, 23, 42, 0.12), 0 1px 2px rgba(15, 23, 42, 0.08)',
        'md' => '0 4px 6px -1px rgba(15, 23, 42, 0.12), 0 2px 4px -2px rgba(15, 23, 42, 0.08)',
        'lg' => '0 10px 15px -3px rgba(15, 23, 42, 0.12), 0 4px 6px -4px rgba(15, 23, 42, 0.08)',
        'xl' => '0 20px 25px -5px rgba(15, 23, 42, 0.14), 0 8px 10px -6px rgba(15, 23, 42, 0.08)',
        '2xl' => '0 25px 50px -12px rgba(15, 23, 42, 0.28)',
        'none' => 'none',
    ];

    public function __construct(
        private readonly CanvasAssetContentSanitizer $sanitizer,
    ) {}

    public function supports(array $raw): bool
    {
        $html = $raw['html'] ?? $raw['markup'] ?? $raw['tailwind_html'] ?? $raw['code'] ?? $raw['payload'] ?? null;
        if (! is_string($html) || trim($html) === '') {
            return false;
        }

        if (($raw['format'] ?? '') === 'html' || ($raw['source'] ?? '') === 'html') {
            return true;
        }

        $trimmed = ltrim($html);
        // Never hijack a JSON document (Canvas JSON / Elementor JSON).
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return false;
            }
        }

        return (bool) preg_match('/<\s*(header|nav|footer|section|div|main|aside|article)\b/i', $html);
    }

    /**
     * @return array{blocks: array<int, array>, warnings: array<int, string>, meta: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function convert(array $raw): array
    {
        $separateHtml = trim((string) ($raw['html'] ?? $raw['markup'] ?? $raw['tailwind_html'] ?? $raw['code'] ?? ''));
        $separateCss = trim((string) ($raw['css'] ?? $raw['tailwind_css'] ?? $raw['tailwind'] ?? ''));
        $separateJs = trim((string) ($raw['js'] ?? $raw['javascript'] ?? ''));
        $combinedPayload = trim((string) ($raw['payload'] ?? ''));

        $sourceText = $separateHtml !== '' ? $separateHtml : $combinedPayload;

        if ($sourceText === '' && $separateCss === '' && $separateJs === '') {
            throw ValidationException::withMessages([
                'blocks' => 'کد HTML خالی است؛ markup هدر، فوتر یا سکشن را وارد کنید.',
            ]);
        }

        if (mb_strlen($sourceText . $separateCss . $separateJs) > self::MAX_HTML + self::MAX_CSS) {
            throw ValidationException::withMessages([
                'blocks' => 'حجم کد ورودی بیش از حد مجاز است.',
            ]);
        }

        $warnings = [];
        $split = $this->splitCombinedCode($sourceText);
        $rawHtml = $split['html'];
        $rawCss = trim($split['css'] . ($separateCss !== '' ? "\n" . $separateCss : ''));
        $rawJs = trim($split['js'] . ($separateJs !== '' ? "\n" . $separateJs : ''));
        $hadScriptTag = $split['had_script_tag'];

        if (trim($rawHtml) === '') {
            throw ValidationException::withMessages([
                'blocks' => 'تگ HTML معتبری (مانند header، footer یا section) در کد ورودی پیدا نشد.',
            ]);
        }

        [$cleanHtml, $styleFromHtml, $cleanWarnings] = $this->cleanHtml($rawHtml, $hadScriptTag || $rawJs !== '');
        $warnings = array_merge($warnings, $cleanWarnings);

        $combinedCss = trim($rawCss . ($styleFromHtml !== '' ? "\n" . $styleFromHtml : ''));
        $themeTokens = $this->extractThemeTokens($combinedCss);
        $jsSignals = $this->analyzeJs($rawJs);

        $kind = $this->detectKind($raw, $cleanHtml);
        $dom = $this->loadDocument($cleanHtml);
        if (! $dom) {
            throw ValidationException::withMessages([
                'blocks' => 'HTML ارسالی قابل تجزیه نبود؛ ساختار تگ‌ها (باز/بسته) را بررسی کنید.',
            ]);
        }

        $xpath = new DOMXPath($dom);
        $root = $this->findRoot($xpath, $kind);
        $classes = $root ? $this->classTokens($root) : [];
        $rootIdAttr = $root ? trim($root->getAttribute('id')) : '';
        $features = $this->features($xpath, $root, $classes, $cleanHtml, $combinedCss, $jsSignals);

        $extractedCss = $this->prepareScopedCss($combinedCss, $kind, $rootIdAttr, $themeTokens, $cleanHtml);

        if ($kind === 'section') {
            $blocks = $this->sectionBlocks($root, $dom, $cleanHtml, $extractedCss, $themeTokens, $classes, $rootIdAttr, $warnings);
        } else {
            $props = $kind === 'footer'
                ? $this->footerProps($xpath, $root, $classes, $features, $extractedCss, $themeTokens, $rootIdAttr)
                : $this->headerProps($xpath, $root, $classes, $features, $extractedCss, $themeTokens, $jsSignals, $cleanHtml, $rootIdAttr, $warnings);

            $blocks = [[
                'id' => 'blk_' . substr(md5($kind . $cleanHtml . $extractedCss), 0, 10),
                'type' => $kind === 'footer' ? 'nav_footer' : 'nav_header',
                'props' => $props,
            ]];
        }

        $meta = [
            'source' => 'html',
            'kind' => $kind,
            'features' => $features,
            'html_length' => mb_strlen($cleanHtml),
            'class_count' => count($classes),
            'preserved_css_bytes' => mb_strlen($extractedCss),
            'theme_tokens_count' => count($themeTokens['all']),
            'js_signals' => $jsSignals,
            'tailwind' => (bool) preg_match('/\b(?:flex|grid|gap-\d|px-\d|py-\d|rounded-|bg-|text-|data-shrunk:)/', $cleanHtml) || $themeTokens['all'] !== [],
        ];

        return ['blocks' => $blocks, 'warnings' => array_values(array_unique($warnings)), 'meta' => $meta];
    }

    /**
     * Separates mixed HTML + @theme/raw CSS + raw JS pasted together (even
     * without <style> and <script> tags) without leaking CSS/JS text into DOM.
     *
     * @return array{html: string, css: string, js: string, had_script_tag: bool}
     */
    private function splitCombinedCode(string $input): array
    {
        $cssParts = [];
        $jsParts = [];
        $hadScriptTag = (bool) preg_match('/<\s*script\b/i', $input);

        if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $input, $styleMatches)) {
            foreach ($styleMatches[1] as $sheet) {
                if (trim((string) $sheet) !== '') {
                    $cssParts[] = trim((string) $sheet);
                }
            }
            $input = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', "\n", $input);
        }

        if (preg_match_all('#<script\b[^>]*>(.*?)</script>#is', $input, $scriptMatches)) {
            foreach ($scriptMatches[1] as $script) {
                if (trim((string) $script) !== '') {
                    $jsParts[] = trim((string) $script);
                }
            }
            $input = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', "\n", $input);
        }

        $htmlParts = [];
        $outsideParts = [];
        $len = strlen($input);
        $pos = 0;

        while ($pos < $len) {
            if (! preg_match('/<\s*(' . self::HTML_ROOT_TAGS . ')(?=[\s>\/])/i', $input, $tagMatch, PREG_OFFSET_CAPTURE, $pos)) {
                $tail = trim(substr($input, $pos));
                if ($tail !== '') {
                    $outsideParts[] = $tail;
                }
                break;
            }

            $tagStart = (int) $tagMatch[0][1];
            $tagName = strtolower((string) $tagMatch[1][0]);

            // Ensure `<header` isn't inside an expression like `x<header` or JS string when preceded by `=`.
            if ($tagStart > $pos) {
                $before = trim(substr($input, $pos, $tagStart - $pos));
                if ($before !== '') {
                    $outsideParts[] = $before;
                }
            }

            $endPos = $this->findClosingHtmlTagEnd($input, $tagStart, $tagName);
            $htmlParts[] = substr($input, $tagStart, $endPos - $tagStart);
            $pos = $endPos;
        }

        foreach ($outsideParts as $chunk) {
            $classified = $this->classifyOutsideChunk($chunk);
            if ($classified['css'] !== '') {
                $cssParts[] = $classified['css'];
            }
            if ($classified['js'] !== '') {
                $jsParts[] = $classified['js'];
            }
        }

        return [
            'html' => trim(implode("\n", $htmlParts)),
            'css' => trim(implode("\n\n", $cssParts)),
            'js' => trim(implode("\n\n", $jsParts)),
            'had_script_tag' => $hadScriptTag,
        ];
    }

    /**
     * Finds the byte offset immediately after the matching closing HTML tag (or self-closing tag).
     */
    private function findClosingHtmlTagEnd(string $input, int $start, string $tagName): int
    {
        $len = strlen($input);
        $voidTags = ['img', 'input', 'br', 'hr', 'meta', 'link'];

        // Find end of opening tag respecting quotes.
        $openEnd = $this->findTagCloseBracket($input, $start);
        if ($openEnd === null) {
            return $len;
        }

        if (in_array($tagName, $voidTags, true) || ($openEnd >= 2 && $input[$openEnd - 1] === '/')) {
            return $openEnd + 1;
        }

        $depth = 1;
        $cursor = $openEnd + 1;
        $pattern = '/<\s*(\/?)\s*' . preg_quote($tagName, '/') . '(?=[\s>\/])/i';

        while ($cursor < $len && preg_match($pattern, $input, $m, PREG_OFFSET_CAPTURE, $cursor)) {
            $matchOffset = (int) $m[0][1];
            $isClosing = $m[1][0] === '/';
            $bracket = $this->findTagCloseBracket($input, $matchOffset);
            if ($bracket === null) {
                return $len;
            }
            $selfClosing = ! $isClosing && $bracket > 0 && $input[$bracket - 1] === '/';

            if ($isClosing) {
                $depth--;
                if ($depth === 0) {
                    return $bracket + 1;
                }
            } elseif (! $selfClosing) {
                $depth++;
            }

            $cursor = $bracket + 1;
        }

        return $len;
    }

    private function findTagCloseBracket(string $input, int $start): ?int
    {
        $len = strlen($input);
        $quote = null;
        for ($i = $start; $i < $len; $i++) {
            $ch = $input[$i];
            if ($quote !== null) {
                if ($ch === $quote && ($i === 0 || $input[$i - 1] !== '\\')) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                continue;
            }
            if ($ch === '>') {
                return $i;
            }
        }

        return null;
    }

    /**
     * Splits an outside-HTML chunk into CSS blocks vs JS statements.
     *
     * @return array{css: string, js: string}
     */
    private function classifyOutsideChunk(string $chunk): array
    {
        $css = [];
        $js = [];
        $len = strlen($chunk);
        $i = 0;

        while ($i < $len) {
            while ($i < $len && ctype_space($chunk[$i])) {
                $i++;
            }
            if ($i >= $len) {
                break;
            }

            // Skip HTML comments outside root tags.
            if (substr($chunk, $i, 4) === '<!--') {
                $endComment = strpos($chunk, '-->', $i + 4);
                $i = $endComment === false ? $len : $endComment + 3;
                continue;
            }

            // CSS /* ... */ comments — keep with CSS if followed by CSS, else skip harmlessly.
            if (substr($chunk, $i, 2) === '/*') {
                $endComment = strpos($chunk, '*/', $i + 2);
                $blockEnd = $endComment === false ? $len : $endComment + 2;
                $i = $blockEnd;
                continue;
            }

            // JS // single-line comment.
            if (substr($chunk, $i, 2) === '//') {
                $nl = strpos($chunk, "\n", $i);
                $line = $nl === false ? substr($chunk, $i) : substr($chunk, $i, $nl - $i);
                $js[] = trim($line);
                $i = $nl === false ? $len : $nl + 1;
                continue;
            }

            // Find next brace or semicolon / newline boundary at depth 0.
            $block = $this->readStatementOrBraceBlock($chunk, $i);
            $text = trim($block['text']);
            $i = $block['next'];

            if ($text === '') {
                continue;
            }

            if ($this->looksLikeJs($text)) {
                $js[] = $text;
            } elseif ($this->looksLikeCss($text)) {
                $css[] = $text;
            }
        }

        return [
            'css' => implode("\n", $css),
            'js' => implode("\n", $js),
        ];
    }

    /** @return array{text: string, next: int} */
    private function readStatementOrBraceBlock(string $chunk, int $start): array
    {
        $len = strlen($chunk);
        $depth = 0;
        $paren = 0;
        $quote = null;

        for ($i = $start; $i < $len; $i++) {
            $ch = $chunk[$i];

            if ($quote !== null) {
                if ($ch === $quote && ($i === 0 || $chunk[$i - 1] !== '\\')) {
                    $quote = null;
                }
                continue;
            }

            if ($ch === '"' || $ch === "'" || $ch === '`') {
                $quote = $ch;
                continue;
            }

            if ($ch === '(') {
                $paren++;
            } elseif ($ch === ')' && $paren > 0) {
                $paren--;
            } elseif ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                if ($depth > 0) {
                    $depth--;
                    if ($depth === 0 && $paren === 0) {
                        // Consume trailing `)` / `;` if part of an IIFE or call like `observer.observe(...)`? Only consume `;` or `();`.
                        $end = $i + 1;
                        while ($end < $len && in_array($chunk[$end], [';', ' '], true)) {
                            if ($chunk[$end] === ';') {
                                $end++;
                                break;
                            }
                            $end++;
                        }
                        return ['text' => substr($chunk, $start, $end - $start), 'next' => $end];
                    }
                }
            } elseif ($ch === ';' && $depth === 0 && $paren === 0) {
                return ['text' => substr($chunk, $start, $i - $start + 1), 'next' => $i + 1];
            } elseif ($ch === "\n" && $depth === 0 && $paren === 0) {
                // Only split on newline if the current buffer already looks like a complete JS statement without braces.
                $soFar = trim(substr($chunk, $start, $i - $start));
                if ($soFar !== '' && $this->looksLikeJs($soFar) && ! str_ends_with($soFar, '(') && ! str_ends_with($soFar, ',') && ! str_ends_with($soFar, '=')) {
                    return ['text' => $soFar, 'next' => $i + 1];
                }
            }
        }

        return ['text' => substr($chunk, $start), 'next' => $len];
    }

    private function looksLikeJs(string $text): bool
    {
        if (preg_match('/^\s*@(?:import|theme|layer|media|supports|keyframes|custom-variant|utility|plugin|font-face|charset)\b/i', $text)) {
            return false;
        }

        if (preg_match('/^\s*(?:const|let|var|function|async\s+function|class|if|for|while|switch|try|return|export)\b/', $text)) {
            return true;
        }

        return (bool) preg_match('/(?:IntersectionObserver|ResizeObserver|MutationObserver|document\.|window\.|addEventListener|querySelector|getElementById|classList\.|setAttribute|toggleAttribute|removeAttribute|requestAnimationFrame|console\.|=>)/', $text);
    }

    private function looksLikeCss(string $text): bool
    {
        if (preg_match('/^\s*@(?:import|theme|layer|media|supports|keyframes|custom-variant|utility|font-face)\b/i', $text)) {
            return true;
        }

        if (preg_match('/\{[\s\S]*:[\s\S]*\}/', $text)) {
            return true;
        }

        return false;
    }

    /**
     * Parses @theme { ... } and :root { ... } CSS variables.
     *
     * @return array{colors: array<string, string>, fonts: array<string, string>, radii: array<string, string>, all: array<string, string>}
     */
    private function extractThemeTokens(string $css): array
    {
        $colors = [];
        $fonts = [];
        $radii = [];
        $all = [];

        if ($css === '') {
            return ['colors' => [], 'fonts' => [], 'radii' => [], 'all' => []];
        }

        if (preg_match_all('/(?:@theme(?:\s+[a-z-]+)?|:root)\s*\{([^}]*)\}/is', $css, $blocks)) {
            foreach ($blocks[1] as $body) {
                if (preg_match_all('/(--[a-z0-9_-]+)\s*:\s*([^;]+);/i', $body, $vars, PREG_SET_ORDER)) {
                    foreach ($vars as $var) {
                        $name = strtolower(trim($var[1]));
                        $val = trim($var[2]);
                        $all[$name] = $val;

                        if (str_starts_with($name, '--color-')) {
                            $colors[substr($name, strlen('--color-'))] = $val;
                        } elseif (str_starts_with($name, '--font-')) {
                            $fonts[substr($name, strlen('--font-'))] = $val;
                        } elseif (str_starts_with($name, '--radius-')) {
                            $radii[substr($name, strlen('--radius-'))] = $val;
                        }
                    }
                }
            }
        }

        return ['colors' => $colors, 'fonts' => $fonts, 'radii' => $radii, 'all' => $all];
    }

    /**
     * Extracts behavioral signals from JS (e.g. IntersectionObserver / scroll
     * listeners toggling `data-shrunk`, `is-scrolled`, or header height).
     *
     * @return array{shrink_on_scroll: bool, sticky: bool, threshold: ?int, shrink_height: ?int}
     */
    private function analyzeJs(string $js): array
    {
        if ($js === '') {
            return ['shrink_on_scroll' => false, 'sticky' => false, 'threshold' => null, 'shrink_height' => null];
        }

        $hasObserver = (bool) preg_match('/IntersectionObserver|addEventListener\s*\(\s*[\'"]scroll[\'"]|onscroll|scrollY|pageYOffset/i', $js);
        $hasShrinkIntent = (bool) preg_match('/data-shrunk|shrunk|is-scrolled|scrolled|compact|shrink|minHeight|height/i', $js);

        $threshold = null;
        if (preg_match('/scrollY\s*[>=]+\s*(\d{1,3})/i', $js, $m)) {
            $threshold = (int) $m[1];
        }

        $shrinkHeight = null;
        if (preg_match('/(?:height|minHeight)\s*[:=]\s*[\'"]?(\d{2,3})px/i', $js, $m)) {
            $shrinkHeight = max(32, min(160, (int) $m[1]));
        }

        return [
            'shrink_on_scroll' => $hasObserver && $hasShrinkIntent,
            'sticky' => $hasObserver,
            'threshold' => $threshold,
            'shrink_height' => $shrinkHeight,
        ];
    }

    /** @return array{0: string, 1: string, 2: array<int, string>} */
    private function cleanHtml(string $html, bool $hadJs = false): array
    {
        $warnings = [];

        if ($hadJs || preg_match('/<\s*script\b/i', $html)) {
            $warnings[] = 'اسکریپت‌های HTML/JS برای امنیت اجرا نشدند؛ رفتارهای تعاملی (مانند تغییر ارتفاع هنگام اسکرول) به تنظیمات بومی Canvas نگاشت شدند.';
        }
        if (preg_match('/<\s*link\b[^>]*stylesheet/i', $html)) {
            $warnings[] = 'فایل CSS خارجی (link stylesheet) وارد نشد؛ استایل‌های داخل تگ <style> و کلاس‌های Tailwind حفظ شدند.';
        }
        if (preg_match('/\son[a-z]+\s*=/i', $html)) {
            $warnings[] = 'هندلرهای رویداد inline (onclick و مانند آن) برای امنیت حذف شدند.';
        }

        $css = '';
        if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $matches)) {
            foreach ($matches[1] as $sheet) {
                $css .= trim((string) $sheet) . "\n";
            }
        }
        if (preg_match_all('#<link\b[^>]*href=["\']([^"\']+)["\'][^>]*>#is', $html, $links)) {
            foreach ($links[1] as $href) {
                if (str_ends_with(strtolower((string) $href), '.css')) {
                    $warnings[] = 'استایل خارجی ' . $this->sanitizer->sanitizeUrl($href, '#') . ' به‌صورت خودکار واکشی نشد.';
                }
            }
        }

        $html = (string) preg_replace('#<\s*(script|iframe|object|embed|link|meta|base)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
        $html = (string) preg_replace('#<\s*(script|iframe|object|embed|link|meta|base)\b[^>]*/?>#is', '', $html);
        $html = (string) preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = (string) preg_replace('#(javascript|vbscript)\s*:#i', '', $html);
        $html = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);

        return [trim($html), $this->cleanCss($css), array_values(array_unique($warnings))];
    }

    private function cleanCss(string $css): string
    {
        $css = mb_substr($css, 0, self::MAX_CSS);
        $css = (string) preg_replace('#@import\b[^;]+;#i', '', $css);
        $css = (string) preg_replace('#@custom-variant\b[^;]+;#i', '', $css);
        $css = (string) preg_replace('#</?style\b[^>]*>#i', '', $css);
        $css = (string) preg_replace('#(expression|javascript)\s*:#i', '', $css);
        $css = (string) preg_replace('#behavior\s*:#i', '', $css);

        return trim($css);
    }

    /**
     * Prepares extracted CSS for HeaderCustomCss::render() so root selectors
     * (`header`, `footer`, `#<imported-id>`) map to `:root` (=> `#tb-...`),
     * `@theme` variables are preserved, and any `data-shrunk` / `@theme`
     * font rules also apply cleanly on the canonical Canvas DOM.
     *
     * @param  array{colors: array<string, string>, fonts: array<string, string>, radii: array<string, string>, all: array<string, string>}  $themeTokens
     */
    private function prepareScopedCss(string $css, string $kind, string $rootIdAttr, array $themeTokens, string $cleanHtml): string
    {
        $css = $this->cleanCss($css);

        // Re-root bare root-tag selectors (`header`, `footer`) and imported root #id
        // onto `:root` so HeaderCustomCss scopes them directly to `#tb-...`.
        $targets = $kind === 'footer' ? ['footer'] : ($kind === 'header' ? ['header'] : []);
        if ($rootIdAttr !== '') {
            $targets[] = '#' . $rootIdAttr;
        }
        if ($targets !== [] && $css !== '') {
            $pattern = '/(^|[,}\s])(' . implode('|', array_map(static fn (string $t): string => preg_quote($t, '/'), $targets)) . ')(?=[\s.,:\[{>]|$)/m';
            $css = (string) preg_replace($pattern, '$1:root', $css);
        }

        // Synthesize isolated font-family rule if @theme defined a display/sans font.
        $fontVal = $themeTokens['fonts']['display'] ?? $themeTokens['fonts']['sans'] ?? '';
        if ($fontVal !== '' && ! preg_match('/font-family\s*:/i', $css)) {
            $safeFont = preg_replace('/[{}<>;"\'\r\n]/', '', $fontVal);
            if ($safeFont !== '') {
                $css = trim($css . "\n:root { font-family: " . $safeFont . '; }');
            }
        }

        // If HTML has data-shrunk:h-* / group-data-shrunk:h-* / transition classes,
        // ensure scoped [data-shrunk="true"] rule reinforces the shrink transition.
        if ($kind === 'header' && preg_match('/(?:data-shrunk|group-data-shrunk)/i', $cleanHtml)) {
            $css = trim($css . "\n:root[data-shrunk=\"true\"] .tb-nav-header-inner, :root.tb-nav-header--scrolled .tb-nav-header-inner { transition: min-height var(--tb-hdr-transition-dur, 300ms) var(--tb-hdr-transition-ease, ease-in-out), padding var(--tb-hdr-transition-dur, 300ms) var(--tb-hdr-transition-ease, ease-in-out); }");
        }

        return trim($css);
    }

    private function detectKind(array $raw, string $html): string
    {
        $hint = strtolower((string) ($raw['kind'] ?? $raw['asset_kind'] ?? ''));
        if (in_array($hint, ['header', 'footer', 'section'], true)) {
            return $hint;
        }

        if (preg_match('/<\s*footer\b/i', $html) && ! preg_match('/<\s*header\b/i', $html)) {
            return 'footer';
        }
        if (preg_match('/<\s*(header|nav)\b/i', $html)) {
            return 'header';
        }

        return 'section';
    }

    private function loadDocument(string $html): ?DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8"><div id="__tb_html_root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $dom : null;
    }

    private function findRoot(DOMXPath $xpath, string $kind): ?DOMElement
    {
        $preferred = $kind === 'footer' ? ['footer'] : ($kind === 'header' ? ['header', 'nav'] : ['section', 'main', 'div']);
        foreach ($preferred as $tag) {
            foreach ($xpath->query('//' . $tag) ?: [] as $node) {
                if ($node instanceof DOMElement && ! $this->isInsideNested($node, $kind)) {
                    return $node;
                }
            }
        }

        $root = $xpath->query('//*[@id="__tb_html_root"]')?->item(0);
        if ($root instanceof DOMElement) {
            foreach ($root->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    return $child;
                }
            }
        }

        return null;
    }

    private function isInsideNested(DOMElement $element, string $kind): bool
    {
        $parent = $element->parentNode;
        while ($parent instanceof DOMElement) {
            $tag = strtolower($parent->tagName);
            if (($kind === 'header' && in_array($tag, ['header', 'nav'], true)) || ($kind === 'footer' && $tag === 'footer')) {
                return true;
            }
            $parent = $parent->parentNode;
        }

        return false;
    }

    /** @return array<int, string> */
    private function classTokens(?DOMElement $element): array
    {
        if (! $element) {
            return [];
        }

        $raw = $element->getAttribute('class');
        $tokens = preg_split('/\s+/', trim($raw)) ?: [];

        return array_values(array_unique(array_filter($tokens, fn ($token) => $token !== '')));
    }

    /**
     * Collects Tailwind classes from root and its immediate layout wrappers so
     * utilities placed on `<div class="max-w-7xl h-20 ...">` inside `<header>`
     * are still discovered.
     *
     * @return array<int, string>
     */
    private function headerScanClasses(DOMXPath $xpath, ?DOMElement $root, array $rootClasses): array
    {
        if (! $root) {
            return $rootClasses;
        }

        $merged = $rootClasses;
        foreach ($xpath->query('./div|./nav', $root) ?: [] as $child) {
            if ($child instanceof DOMElement) {
                foreach ($this->classTokens($child) as $token) {
                    $merged[] = $token;
                }
            }
        }

        return array_values(array_unique($merged));
    }

    private function text(?DOMElement $element, int $limit = 160): string
    {
        if (! $element) {
            return '';
        }

        return $this->sanitizer->cleanText($element->textContent, $limit);
    }

    private function hasAnyClass(array $classes, array $needles): bool
    {
        foreach ($classes as $class) {
            foreach ($needles as $needle) {
                if (str_contains(strtolower($class), $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function firstByClass(DOMXPath $xpath, array $needles, ?DOMElement $scope = null): ?DOMElement
    {
        $base = $scope ? '.' : '//*';
        foreach ($xpath->query($base . '//*[@class]', $scope) ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if ($this->hasAnyClass($this->classTokens($node), $needles)) {
                return $node;
            }
        }

        return null;
    }

    /**
     * @param  array{shrink_on_scroll: bool, sticky: bool, threshold: ?int, shrink_height: ?int}  $jsSignals
     * @return array<string, mixed>
     */
    private function features(DOMXPath $xpath, ?DOMElement $root, array $classes, string $html, string $css, array $jsSignals): array
    {
        $tags = [];
        foreach ($xpath->query('//*') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $tags[strtolower($node->tagName)] = ($tags[strtolower($node->tagName)] ?? 0) + 1;
            }
        }

        $hasDataShrunk = (bool) preg_match('/(?:data-shrunk|group-data-shrunk|data-scrolled|is-shrunk)/i', $html . ' ' . $css);

        return [
            'sticky' => $this->isSticky($classes) || ($jsSignals['sticky'] ?? false) || $hasDataShrunk,
            'shrink_on_scroll' => ($jsSignals['shrink_on_scroll'] ?? false) || $hasDataShrunk,
            'search' => (bool) ($xpath->query('//input[@type="search"]')?->length)
                || $this->hasAnyClass($classes, ['search'])
                || (bool) preg_match('/search/i', $html),
            'mobile_menu' => $this->hasAnyClass($classes, ['burger', 'hamburger', 'menu-toggle', 'drawer', 'mobile-menu'])
                || (bool) ($xpath->query('//button[@aria-label]')?->length),
            'topbar' => $this->hasAnyClass($classes, ['topbar', 'top-bar'])
                || (bool) preg_match('/topbar|top-bar/i', $html),
            'dropdown' => (bool) ($xpath->query('//*[contains(@class,"dropdown") or contains(@class,"mega")]')?->length),
            'social' => (bool) preg_match('#(instagram|facebook|twitter|x\.com|telegram|linkedin|whatsapp|youtube|aparat)#i', $html),
            'grid' => $this->hasAnyClass($classes, ['grid']) || (bool) ($xpath->query('//*[contains(@class,"grid")]')?->length),
            'animation' => (bool) preg_match('/animate-|transition|duration-|ease-/i', $html),
            'forms' => (bool) ($xpath->query('//form')?->length),
            'tags' => $tags,
        ];
    }

    private function isSticky(array $classes): bool
    {
        return $this->hasAnyClass($classes, ['sticky', 'fixed'])
            || (bool) preg_match('/(?:^|\s)(?:sticky|fixed)(?:\s|$)/', implode(' ', $classes));
    }

    /** @param  array<int, string>  $classes */
    private function utilityNumber(array $classes, string $prefix, ?string $variantPrefix = null): ?int
    {
        foreach ($classes as $class) {
            if ($variantPrefix !== null) {
                if (! preg_match('/^(?:' . $variantPrefix . '):(.+)$/', $class, $vm)) {
                    continue;
                }
                $class = $vm[1];
            } elseif (str_contains($class, ':')) {
                continue;
            }

            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+(?:\.\d+)?)$/', $class, $match)) {
                return (int) round(((float) $match[1]) * 4);
            }
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[(\d+(?:\.\d+)?)px\]$/', $class, $match)) {
                return (int) round((float) $match[1]);
            }
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[(\d+(?:\.\d+)?)rem\]$/', $class, $match)) {
                return (int) round(((float) $match[1]) * 16);
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $classes
     * @param  array{colors: array<string, string>, fonts: array<string, string>, radii: array<string, string>, all: array<string, string>}  $themeTokens
     */
    private function colorFromClasses(array $classes, string $prefix, array $themeTokens = ['colors' => [], 'all' => []], ?string $variantPattern = null): ?string
    {
        foreach ($classes as $class) {
            if ($variantPattern !== null) {
                if (! preg_match('/^(?:' . $variantPattern . '):(.+)$/', $class, $vm)) {
                    continue;
                }
                $class = $vm[1];
            } else {
                // Skip state/shrunk variants for base colors so `data-shrunk:bg-*` or `hover:text-*` doesn't overwrite base color.
                if (preg_match('/^(?:hover|focus|active|data-[^:]+|group-data-[^:]+):/', $class)) {
                    continue;
                }
                $class = (string) preg_replace('/^(?:[a-z-]+:)+/', '', $class);
            }

            // Arbitrary color: bg-[#123456] or bg-[var(--color-verdant-600)]
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[([^\]]+)\](?:\/(\d{1,3}))?$/', $class, $arb)) {
                $val = trim($arb[1]);
                if (preg_match('/^var\(\s*(--[a-z0-9_-]+)\s*\)$/i', $val, $vm) && isset($themeTokens['all'][strtolower($vm[1])])) {
                    $val = $themeTokens['all'][strtolower($vm[1])];
                }
                $cleaned = $this->sanitizer->cleanColor($val);
                if ($cleaned !== null) {
                    return $cleaned;
                }
            }

            if (! preg_match('/^' . preg_quote($prefix, '/') . '-([a-z0-9-]+?)(?:-(\d{2,3}))?(?:\/(\d{1,3}))?$/', $class, $match)) {
                continue;
            }

            $family = $match[1];
            $shade = $match[2] ?? '';
            $alpha = isset($match[3]) && $match[3] !== '' ? max(0, min(100, (int) $match[3])) / 100 : null;

            $tokenKey = $shade !== '' ? $family . '-' . $shade : $family;
            if (isset($themeTokens['colors'][$tokenKey])) {
                $resolved = $this->sanitizer->cleanColor($themeTokens['colors'][$tokenKey]);
                if ($resolved !== null) {
                    return $this->applyAlpha($resolved, $alpha);
                }
            }

            if ($family === 'transparent') {
                return 'transparent';
            }
            if ($family === 'white') {
                return $alpha === null ? '#ffffff' : 'rgba(255, 255, 255, ' . $alpha . ')';
            }
            if ($family === 'black') {
                return $alpha === null ? '#000000' : 'rgba(0, 0, 0, ' . $alpha . ')';
            }
            if (! isset(self::PALETTE[$family])) {
                continue;
            }

            $palette = self::PALETTE[$family];
            if ($shade === '') {
                $hex = $palette[5];
            } else {
                $index = match ((int) $shade) {
                    50 => 0, 100 => 1, 200 => 2, 300 => 3, 400 => 4, 500 => 5,
                    600 => 6, 700 => 7, 800 => 8, 900 => 9, 950 => 10,
                    default => 5,
                };
                $hex = $palette[$index];
            }

            return $this->applyAlpha($hex, $alpha);
        }

        return null;
    }

    private function applyAlpha(string $color, ?float $alpha): string
    {
        if ($alpha === null) {
            return $color;
        }
        if (preg_match('/^#([0-9a-f]{6})$/i', $color, $m)) {
            [$r, $g, $b] = array_map('hexdec', str_split($m[1], 2));

            return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . $alpha . ')';
        }

        return $color;
    }

    /** @param  array<int, string>  $classes */
    private function radiusFromClasses(array $classes): ?int
    {
        foreach ($classes as $class) {
            if (str_contains($class, ':')) {
                continue;
            }
            if (preg_match('/^rounded(?:-[a-z0-9]+)?$/', $class)) {
                $suffix = str_contains($class, '-') ? substr($class, strrpos($class, '-') + 1) : '';

                return match ($suffix) {
                    '', 'DEFAULT' => 4,
                    'none' => 0,
                    'sm' => 2,
                    'md' => 6,
                    'lg' => 8,
                    'xl' => 12,
                    '2xl' => 16,
                    '3xl' => 24,
                    'full' => 999,
                    default => is_numeric($suffix) ? (int) $suffix : 8,
                };
            }
            if (preg_match('/^rounded-\[(\d+)px\]$/', $class, $match)) {
                return (int) $match[1];
            }
        }

        return null;
    }

    /** @param  array<int, string>  $classes */
    private function shadowFromClasses(array $classes, ?string $variantPattern = null): ?string
    {
        foreach ($classes as $class) {
            if ($variantPattern !== null) {
                if (! preg_match('/^(?:' . $variantPattern . '):(.+)$/', $class, $vm)) {
                    continue;
                }
                $class = $vm[1];
            } elseif (str_contains($class, ':')) {
                continue;
            }

            if (! preg_match('/^shadow(?:-(sm|md|lg|xl|2xl|none))?$/', $class, $match)) {
                continue;
            }

            $key = $match[1] ?? 'DEFAULT';

            return self::SHADOWS[$key] ?? self::SHADOWS['DEFAULT'];
        }

        return null;
    }

    /** @param  array<int, string>  $classes */
    private function transitionFromClasses(array $classes): array
    {
        $duration = null;
        $easing = null;
        foreach ($classes as $class) {
            if (preg_match('/^duration-(\d+)$/', $class, $match)) {
                $duration = (int) $match[1];
            }
            if (preg_match('/^ease-(linear|in|out|in-out)$/', $class, $match)) {
                $easing = match ($match[1]) {
                    'linear' => 'linear',
                    'in' => 'ease-in',
                    'out' => 'ease-out',
                    default => 'ease-in-out',
                };
            }
            if ($class === 'transition' || str_starts_with($class, 'transition-')) {
                $duration ??= 150;
            }
        }

        return [$duration, $easing];
    }

    /** @return array<int, array{label: string, url: string, icon: string, active: bool}> */
    private function links(DOMXPath $xpath, ?DOMElement $root, string $scopeQuery = './/a[@href]'): array
    {
        if (! $root) {
            return [];
        }

        $links = [];
        foreach ($xpath->query($scopeQuery, $root) ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $classes = $this->classTokens($node);
            if ($this->hasAnyClass($classes, ['btn', 'button', 'cta', 'brand', 'logo'])) {
                continue;
            }

            $label = $this->text($node, 80);
            $url = $this->sanitizer->sanitizeUrl($node->getAttribute('href'), '#');
            if ($label === '') {
                continue;
            }
            if (in_array($url, ['#', ''], true) && count($links) > 0) {
                continue;
            }

            $icon = '';
            if (preg_match('/\b(?:fa|icon|eicon)-([a-z0-9-]+)/i', implode(' ', $classes), $match)) {
                $icon = $match[1];
            }

            $links[] = [
                'label' => $label,
                'url' => $url,
                'icon' => $icon,
                'active' => $this->hasAnyClass($classes, ['active', 'current']),
            ];

            if (count($links) >= 12) {
                break;
            }
        }

        return $links;
    }

    /** @return array<int, array{text: string, url: string, style: string, classes: array<int, string>}> */
    private function buttons(DOMXPath $xpath, ?DOMElement $root): array
    {
        if (! $root) {
            return [];
        }

        $buttons = [];
        foreach ($xpath->query('.//a[@href] | .//button', $root) ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $classes = $this->classTokens($node);
            if (! $this->hasAnyClass($classes, ['btn', 'button', 'cta'])) {
                continue;
            }

            $text = $this->text($node, 60);
            if ($text === '') {
                continue;
            }

            $buttons[] = [
                'text' => $text,
                'url' => $this->sanitizer->sanitizeUrl($node->getAttribute('href'), '#'),
                'style' => $this->hasAnyClass($classes, ['outline', 'ghost', 'secondary', 'light']) ? 'outline' : 'solid',
                'classes' => $classes,
            ];

            if (count($buttons) >= 4) {
                break;
            }
        }

        return $buttons;
    }

    /**
     * @param  array<string, mixed>  $features
     * @param  array{colors: array<string, string>, fonts: array<string, string>, radii: array<string, string>, all: array<string, string>}  $themeTokens
     * @param  array{shrink_on_scroll: bool, sticky: bool, threshold: ?int, shrink_height: ?int}  $jsSignals
     * @return array<string, mixed>
     */
    private function headerProps(
        DOMXPath $xpath,
        ?DOMElement $root,
        array $classes,
        array $features,
        string $css,
        array $themeTokens,
        array $jsSignals,
        string $cleanHtml,
        string $rootIdAttr,
        array &$warnings
    ): array {
        // ADR-091: Start from 100% of SharedHeaderSchema base controls.
        $props = SharedHeaderSchema::fullDefaultProps('default');
        unset($props['_preset_slug']);

        $scanClasses = $this->headerScanClasses($xpath, $root, $classes);
        $allHtmlClasses = $this->allDocumentClasses($xpath, $root);

        $props['header_skin'] = 'default';
        $props['sticky'] = (bool) ($features['sticky'] ?? false);
        $props['show_search'] = (bool) ($features['search'] ?? false);
        $props['topbar_enable'] = (bool) ($features['topbar'] ?? false);
        $props['transparent_over_hero'] = $this->hasAnyClass($classes, ['absolute', 'overlay', 'transparent']);

        $bg = $this->colorFromClasses($scanClasses, 'bg', $themeTokens)
            ?? $this->inlineColor($root, 'background-color')
            ?? $this->firstDescendantColor($xpath, $root, 'bg', $themeTokens);
        $textColor = $this->colorFromClasses($scanClasses, 'text', $themeTokens)
            ?? $this->inlineColor($root, 'color')
            ?? $this->firstDescendantColor($xpath, $root, 'text', $themeTokens);

        if ($bg !== null) {
            $props['bg_color'] = $bg;
            $alpha = $this->sanitizer->colorAlpha($bg);
            if ($alpha > 0.0 && $alpha < 1.0) {
                $props['glass_bg_opacity'] = (int) round($alpha * 100);
            }
        }
        if ($textColor !== null) {
            $props['text_color'] = $textColor;
        } elseif ($bg !== null && $this->isDarkColor($bg)) {
            $props['text_color'] = '#f8fafc';
        }

        if (($radius = $this->radiusFromClasses($scanClasses)) !== null) {
            $props['header_radius'] = min(80, max(0, $radius));
        }
        if (($shadow = $this->shadowFromClasses($scanClasses)) !== null) {
            $props['header_shadow'] = $shadow;
        }
        if (($height = $this->utilityNumber($scanClasses, 'h')) !== null && $height >= 32 && $height <= 240) {
            $props['min_height'] = $height;
        }
        if (($gap = $this->utilityNumber($scanClasses, 'gap')) !== null) {
            $props['items_gap'] = min(80, $gap);
            $props['menu_gap'] = min(80, $gap);
        }
        if (($paddingX = $this->utilityNumber($scanClasses, 'px')) !== null) {
            $props['menu_item_padding_x'] = min(60, $paddingX);
        }
        if (($paddingY = $this->utilityNumber($scanClasses, 'py')) !== null) {
            $props['menu_item_padding_y'] = min(60, $paddingY);
        }
        if (($width = $this->maxWidth($scanClasses)) !== null) {
            $props['content_max_width'] = $width;
        }
        if (($blur = $this->utilityNumber($scanClasses, 'backdrop-blur')) !== null) {
            $props['backdrop_blur'] = min(40, $blur);
        } elseif (preg_match('/backdrop-blur-(sm|md|lg|xl)/', implode(' ', $scanClasses), $match)) {
            $props['backdrop_blur'] = match ($match[1]) { 'sm' => 4, 'md' => 12, 'lg' => 16, default => 24 };
        }

        [$duration, $easing] = $this->transitionFromClasses($allHtmlClasses);
        if ($duration !== null) {
            $props['transition_duration'] = min(2000, $duration);
        }
        if ($easing !== null) {
            $props['transition_easing'] = $easing;
        }

        // Shrink-on-scroll from Tailwind data-shrunk: / group-data-shrunk: / CSS / JS IntersectionObserver.
        $shrunkVariant = 'data-shrunk|group-data-shrunk|data-\[shrunk=true\]|group-data-\[shrunk=true\]|data-scrolled';
        $shrinkHeight = $this->utilityNumber($allHtmlClasses, 'h', $shrunkVariant)
            ?? ($jsSignals['shrink_height'] ?? null)
            ?? $this->cssShrinkHeight($css);

        $shrinkActive = (bool) ($features['shrink_on_scroll'] ?? false) || $shrinkHeight !== null;
        if ($shrinkActive) {
            $props['sticky'] = true;
            $props['shrink_on_scroll'] = true;
            $props['sticky_shrink'] = true;
            if ($shrinkHeight !== null) {
                $props['shrink_height'] = max(32, min(160, $shrinkHeight));
            }
            if (($jsSignals['threshold'] ?? null) !== null) {
                $props['scroll_threshold'] = max(0, min(600, (int) $jsSignals['threshold']));
            }
            if (($scrolledBg = $this->colorFromClasses($allHtmlClasses, 'bg', $themeTokens, $shrunkVariant)) !== null) {
                $props['scrolled_bg_color'] = $scrolledBg;
            }
            if (($scrolledShadow = $this->shadowFromClasses($allHtmlClasses, $shrunkVariant)) !== null) {
                $props['scrolled_box_shadow'] = $scrolledShadow;
            }
        }

        // Logo: image first, then brand text.
        $logoImage = null;
        foreach ($xpath->query('.//img', $root) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $logoImage = $node;
                break;
            }
        }
        if ($logoImage) {
            $props['logo_image'] = $this->sanitizer->sanitizeUrl($logoImage->getAttribute('src'), '');
            $props['logo_alt'] = $this->sanitizer->cleanText($logoImage->getAttribute('alt'), 80);
        }

        $brandElement = $this->firstByClass($xpath, ['brand', 'logo', 'site-title', 'site-name'], $root);
        $brandText = $brandElement ? $this->text($brandElement, 80) : '';
        if ($brandText === '') {
            $brandText = $this->sanitizer->cleanText($props['logo_text'] ?? '', 80);
        }
        $props['logo_text'] = $brandText;
        $props['brand_name'] = $brandText;

        $logoLink = $brandElement && $brandElement->tagName === 'a' ? $brandElement : null;
        if (! $logoLink) {
            foreach ($xpath->query('.//a[@href]', $root) ?: [] as $link) {
                if ($link instanceof DOMElement && $this->hasAnyClass($this->classTokens($link), ['logo', 'brand'])) {
                    $logoLink = $link;
                    break;
                }
            }
        }
        $props['logo_url'] = $logoLink ? $this->sanitizer->sanitizeUrl($logoLink->getAttribute('href'), '/') : '/';

        // Menu items + menu colors (including hover:text-*).
        $links = $this->links($xpath, $root);
        if ($links !== []) {
            $props['nav_links'] = array_map(fn (array $link) => [
                'label' => $link['label'],
                'url' => $link['url'],
                'icon' => $link['icon'],
                'active' => $link['active'],
            ], $links);
            $props['menu_source'] = 'custom_links';
        }
        foreach ($xpath->query('.//nav//a | .//*[contains(@class,"menu")]//a', $root) ?: [] as $navAnchor) {
            if (! $navAnchor instanceof DOMElement) {
                continue;
            }
            $navClasses = $this->classTokens($navAnchor);
            if (($mc = $this->colorFromClasses($navClasses, 'text', $themeTokens)) !== null && ($props['menu_color'] ?? '') === '') {
                $props['menu_color'] = $mc;
            }
            if (($mch = $this->colorFromClasses($navClasses, 'text', $themeTokens, 'hover')) !== null && ($props['menu_color_hover'] ?? '') === '') {
                $props['menu_color_hover'] = $mch;
            }
        }

        $buttons = $this->buttons($xpath, $root);
        if ($buttons !== []) {
            $primary = $buttons[0];
            $props['cta_text'] = $primary['text'];
            $props['cta_label'] = $primary['text'];
            $props['cta_url'] = $primary['url'];
            $props['cta_style'] = $primary['style'] === 'outline' ? 'outline' : 'gradient';
            $ctaColor = $this->colorFromClasses($primary['classes'], 'bg', $themeTokens)
                ?? $this->colorFromClasses($primary['classes'], 'from', $themeTokens);
            if ($ctaColor !== null && ! in_array($ctaColor, ['transparent', '#ffffff'], true)) {
                $props['cta_color_start'] = $ctaColor;
                $props['ctaColor'] = $ctaColor;
            }
            if (($ctaEnd = $this->colorFromClasses($primary['classes'], 'to', $themeTokens)) !== null) {
                $props['cta_color_end'] = $ctaEnd;
            } elseif ($ctaColor !== null) {
                $props['cta_color_end'] = $ctaColor;
            }
            if (($ctaRadius = $this->radiusFromClasses($primary['classes'])) !== null) {
                $props['cta_radius'] = min(40, $ctaRadius);
            }
            if (isset($buttons[1])) {
                $props['cta2_text'] = $buttons[1]['text'];
                $props['cta2_url'] = $buttons[1]['url'];
                $props['cta2_style'] = $buttons[1]['style'] === 'outline' ? 'outline' : 'solid';
            }
        }

        if ($props['show_search'] && ($placeholder = $this->searchPlaceholder($xpath, $root)) !== '') {
            $props['search_placeholder'] = $placeholder;
        }

        $topbar = $this->firstByClass($xpath, ['topbar', 'top-bar'], $root);
        if ($topbar) {
            $props['topbar_enable'] = true;
            $props['topbar_text'] = $this->text($topbar, 160);
            if ($phone = $this->firstMatch('#(?:\+?98|0)?9\d{9}#', $topbar->textContent)) {
                $props['topbar_phone'] = $phone;
            }
            if ($email = $this->firstMatch('#[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}#i', $topbar->textContent)) {
                $props['topbar_email'] = $email;
            }
        }

        $props['show_social_main'] = (bool) ($features['social'] ?? false);
        $props['custom_class'] = $this->isolatedSkinClass($rootIdAttr, $cleanHtml . $css);
        $props['custom_css'] = $css;
        $props['asset_version'] = '1.0.0';

        if ($props['nav_links'] === [] && $props['cta_text'] === '' && $props['logo_text'] === '' && $props['logo_image'] === '') {
            $warnings[] = 'هیچ عنصر شناخته‌شده‌ای (لوگو، منو یا دکمه) در HTML پیدا نشد؛ ساختار را بررسی کنید.';
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $features
     * @param  array{colors: array<string, string>, fonts: array<string, string>, radii: array<string, string>, all: array<string, string>}  $themeTokens
     * @return array<string, mixed>
     */
    private function footerProps(
        DOMXPath $xpath,
        ?DOMElement $root,
        array $classes,
        array $features,
        string $css,
        array $themeTokens,
        string $rootIdAttr
    ): array {
        // ADR-091: Start from 100% of nav_footer canonical base controls.
        $props = BlockRegistry::fullDefaultProps('nav_footer');
        $scanClasses = $this->headerScanClasses($xpath, $root, $classes);

        $bg = $this->colorFromClasses($scanClasses, 'bg', $themeTokens) ?? $this->inlineColor($root, 'background-color');
        $textColor = $this->colorFromClasses($scanClasses, 'text', $themeTokens) ?? $this->inlineColor($root, 'color');
        if ($bg !== null) {
            $props['bg_color'] = $bg;
        }
        if ($textColor !== null) {
            $props['text_color'] = $textColor;
        }

        $brandEl = $this->firstByClass($xpath, ['brand', 'logo', 'site-title'], $root);
        if ($brandEl) {
            $brandText = $this->text($brandEl, 80);
            if ($brandText !== '') {
                $props['logo_text'] = $brandText;
            }
        }

        $columns = [];
        foreach ($xpath->query('.//h[2-6]', $root) ?: [] as $heading) {
            if (! $heading instanceof DOMElement) {
                continue;
            }
            $title = $this->text($heading, 60);
            $links = [];
            $sibling = $heading->nextSibling;
            while ($sibling !== null) {
                if ($sibling instanceof DOMElement) {
                    if (preg_match('/^h[2-6]$/i', $sibling->tagName)) {
                        break;
                    }
                    foreach ($xpath->query('.//a[@href]', $sibling) ?: [] as $link) {
                        if ($link instanceof DOMElement) {
                            $label = $this->text($link, 80);
                            if ($label !== '') {
                                $links[] = ['label' => $label, 'url' => $this->sanitizer->sanitizeUrl($link->getAttribute('href'), '#')];
                            }
                        }
                    }
                }
                $sibling = $sibling->nextSibling;
            }
            if ($title !== '' && $links !== []) {
                $columns[] = ['title' => $title, 'links' => array_slice($links, 0, 10)];
            }
        }

        if ($columns === []) {
            $links = $this->links($xpath, $root);
            if ($links !== []) {
                $columns[] = [
                    'title' => 'دسترسی سریع',
                    'links' => array_map(fn (array $link) => ['label' => $link['label'], 'url' => $link['url']], array_slice($links, 0, 10)),
                ];
            }
        }

        if ($columns !== []) {
            $props['columns'] = $columns;
            $props['layout_columns'] = min(4, count($columns));
        }

        $copyright = $this->firstByClass($xpath, ['copyright', 'bottom', 'legal'], $root);
        if ($copyright) {
            $props['copyright'] = $this->text($copyright, 200);
        }

        $props['show_social'] = (bool) ($features['social'] ?? false);
        $props['show_newsletter'] = (bool) ($xpath->query('.//input[@type="email"]', $root)?->length);
        $props['newsletter_enabled'] = $props['show_newsletter'];

        if (($padding = $this->utilityNumber($scanClasses, 'p')) !== null) {
            $props['padding_top'] = $props['padding_bottom'] = $padding;
        }
        if (($paddingTop = $this->utilityNumber($scanClasses, 'pt')) !== null) {
            $props['padding_top'] = $paddingTop;
        }
        if (($paddingBottom = $this->utilityNumber($scanClasses, 'pb')) !== null) {
            $props['padding_bottom'] = $paddingBottom;
        }

        $props['custom_css'] = $css;
        if ($rootIdAttr !== '') {
            $props['custom_class'] = $this->isolatedSkinClass($rootIdAttr, $css);
        }

        return $props;
    }

    /**
     * @param  array{colors: array<string, string>, fonts: array<string, string>, radii: array<string, string>, all: array<string, string>}  $themeTokens
     * @param  array<int, string>  $classes
     * @return array<int, array>
     */
    private function sectionBlocks(
        ?DOMElement $root,
        DOMDocument $dom,
        string $cleanHtml,
        string $css,
        array $themeTokens,
        array $classes,
        string $rootIdAttr,
        array &$warnings
    ): array {
        $inner = $cleanHtml;
        if ($root) {
            $inner = '';
            foreach ($root->childNodes as $child) {
                $inner .= $dom->saveHTML($child);
            }
        }

        if (trim($inner) === '') {
            $inner = $cleanHtml;
        }

        if (preg_match('/<(form|input|select|textarea)\b/i', $inner)) {
            $warnings[] = 'فرم‌های HTML به‌صورت ظاهری حفظ شدند؛ ارسال آن‌ها به بک‌اند Canvas متصل نیست.';
        }

        $props = BlockRegistry::fullDefaultProps('section');
        $bg = $this->colorFromClasses($classes, 'bg', $themeTokens) ?? $this->inlineColor($root, 'background-color');
        if ($bg !== null) {
            $props['background'] = $bg;
        }
        $props['custom_css'] = $css;
        if ($rootIdAttr !== '') {
            $props['custom_class'] = $this->isolatedSkinClass($rootIdAttr, $css);
        }
        $props['blocks'] = [[
            'id' => 'blk_richtext_' . substr(md5($inner), 0, 8),
            'type' => 'rich_text',
            'props' => ['content' => $inner],
        ]];

        return [[
            'id' => 'blk_' . substr(md5($cleanHtml . $css), 0, 10),
            'type' => 'section',
            'props' => $props,
        ]];
    }

    /** @return array<int, string> */
    private function allDocumentClasses(DOMXPath $xpath, ?DOMElement $root): array
    {
        if (! $root) {
            return [];
        }

        $tokens = $this->classTokens($root);
        foreach ($xpath->query('.//*[@class]', $root) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                foreach ($this->classTokens($node) as $token) {
                    $tokens[] = $token;
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    private function cssShrinkHeight(string $css): ?int
    {
        if ($css === '') {
            return null;
        }

        if (preg_match('/(?:data-shrunk|is-scrolled|is-shrunk)[^{]*\{[^}]*(?:min-)?height\s*:\s*(\d{2,3})px/is', $css, $m)) {
            return max(32, min(160, (int) $m[1]));
        }

        return null;
    }

    private function isolatedSkinClass(string $rootIdAttr, string $seed): string
    {
        $slug = strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '-', $rootIdAttr));
        $slug = trim($slug, '-');
        if ($slug !== '') {
            return 'tb-skin-' . $slug;
        }

        return 'tb-skin-' . substr(md5($seed), 0, 8);
    }

    private function inlineColor(?DOMElement $element, string $property): ?string
    {
        if (! $element) {
            return null;
        }

        $style = $element->getAttribute('style');
        if (! preg_match('/' . preg_quote($property, '/') . '\s*:\s*([^;]+)/i', $style, $match)) {
            return null;
        }

        return $this->sanitizer->cleanColor(trim($match[1]));
    }

    /** @param array{colors: array<string, string>, fonts: array<string, string>, radii: array<string, string>, all: array<string, string>} $themeTokens */
    private function firstDescendantColor(DOMXPath $xpath, ?DOMElement $root, string $prefix, array $themeTokens = ['colors' => [], 'all' => []]): ?string
    {
        if (! $root) {
            return null;
        }

        foreach ($xpath->query('.//*[@class]', $root) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $color = $this->colorFromClasses($this->classTokens($node), $prefix, $themeTokens);
                if ($color !== null) {
                    return $color;
                }
            }
        }

        return null;
    }

    private function maxWidth(array $classes): ?int
    {
        $map = ['sm' => 640, 'md' => 768, 'lg' => 1024, 'xl' => 1280, '2xl' => 1536, '3xl' => 1792, '4xl' => 2048, '5xl' => 2560, '6xl' => 1152, '7xl' => 1280, 'full' => 2400, 'screen' => 2400];
        foreach ($classes as $class) {
            if (preg_match('/^max-w-(sm|md|lg|xl|2xl|3xl|4xl|5xl|6xl|7xl|full|screen)$/', $class, $match)) {
                return $map[$match[1]] ?? null;
            }
            if (preg_match('/^max-w-\[(\d+)px\]$/', $class, $match)) {
                return max(600, min(2400, (int) $match[1]));
            }
        }

        return null;
    }

    private function searchPlaceholder(DOMXPath $xpath, ?DOMElement $root): string
    {
        if (! $root) {
            return '';
        }

        foreach ($xpath->query('.//input', $root) ?: [] as $input) {
            if ($input instanceof DOMElement && ($input->getAttribute('type') === 'search' || $this->hasAnyClass($this->classTokens($input), ['search']))) {
                return $this->sanitizer->cleanText($input->getAttribute('placeholder'), 80);
            }
        }

        return '';
    }

    private function firstMatch(string $pattern, string $text): string
    {
        return preg_match($pattern, $text, $match) ? trim((string) $match[0]) : '';
    }

    private function isDarkColor(string $color): bool
    {
        if (preg_match('/^#([0-9a-f]{6})$/i', $color, $match)) {
            [$r, $g, $b] = array_map('hexdec', str_split($match[1], 2));

            return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) < 110;
        }
        if (preg_match('/rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)/', $color, $match)) {
            return (0.2126 * (int) $match[1] + 0.7152 * (int) $match[2] + 0.0722 * (int) $match[3]) < 110;
        }

        return false;
    }
}
