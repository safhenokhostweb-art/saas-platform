<?php

namespace App\Services\AssetProvisioning;

/**
 * Layer 1 — Universal Token & Style Compiler for HTML + Tailwind v3/v4 + CSS + JS.
 *
 * Responsibilities:
 *  1. Smart separation of combined HTML / CSS / JS even without <style> or <script> tags.
 *  2. Full extraction of @theme and :root custom properties (--color-*, --font-*,
 *     --radius-*, --shadow-*, --spacing-*, --ease-*, --duration-*), handling
 *     consecutive re-declarations (e.g. hex fallback followed by oklch(...))
 *     while preserving the highest-compatibility renderable color.
 *  3. Translation of Tailwind v3/v4 utility classes (spacing, arbitrary values,
 *     opacity modifiers, @theme colors, shadows, blurs, radii, gradients,
 *     hover/focus-visible/aria-current/data-shrunk/group-data-shrunk states,
 *     transitions, transforms, and @keyframes) into native design values and
 *     isolated CSS rules.
 */
class TailwindCssTokenCompiler
{
    private const HTML_ROOT_TAGS = 'header|nav|footer|section|main|aside|article|div|form|ul|ol|table|figure|svg|template|p|h[1-6]|span|a|button|img';

    /** Tailwind palette shades 50..950. */
    public const PALETTE = [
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

    public const SHADOWS = [
        '2xs' => '0 1px rgb(15 23 42 / 0.05)',
        'xs' => '0 1px 2px 0 rgb(15 23 42 / 0.06)',
        'sm' => '0 1px 3px 0 rgba(15, 23, 42, 0.08), 0 1px 2px -1px rgba(15, 23, 42, 0.06)',
        'DEFAULT' => '0 1px 3px rgba(15, 23, 42, 0.12), 0 1px 2px rgba(15, 23, 42, 0.08)',
        'md' => '0 4px 6px -1px rgba(15, 23, 42, 0.12), 0 2px 4px -2px rgba(15, 23, 42, 0.08)',
        'lg' => '0 10px 15px -3px rgba(15, 23, 42, 0.12), 0 4px 6px -4px rgba(15, 23, 42, 0.08)',
        'xl' => '0 20px 25px -5px rgba(15, 23, 42, 0.14), 0 8px 10px -6px rgba(15, 23, 42, 0.08)',
        '2xl' => '0 25px 50px -12px rgba(15, 23, 42, 0.28)',
        'none' => 'none',
    ];

    public const RADII = [
        'none' => 0,
        'xs' => 2,
        'sm' => 4,
        'DEFAULT' => 4,
        'md' => 6,
        'lg' => 8,
        'xl' => 12,
        '2xl' => 16,
        '3xl' => 24,
        'full' => 999,
    ];

    public const BLURS = [
        'none' => 0,
        'xs' => 4,
        'sm' => 8,
        'DEFAULT' => 8,
        'md' => 12,
        'lg' => 16,
        'xl' => 24,
        '2xl' => 40,
        '3xl' => 40,
    ];

    public const EASINGS = [
        'linear' => 'linear',
        'in' => 'ease-in',
        'out' => 'ease-out',
        'in-out' => 'ease-in-out',
    ];

    public function __construct(
        private readonly CanvasAssetContentSanitizer $sanitizer,
    ) {}

    /**
     * Separates mixed HTML + @theme/raw CSS + raw JS pasted together (even
     * without <style> and <script> tags) without leaking CSS/JS text into DOM.
     *
     * @return array{html: string, css: string, js: string, had_script_tag: bool}
     */
    public function splitCombinedCode(string $input): array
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

            // Avoid splitting inside a JS template literal or comparison like `a < p`.
            $before = substr($input, $pos, $tagStart - $pos);
            if ($tagStart > $pos && preg_match('/[a-z0-9_)\]]\s*$/i', rtrim($before)) && ! str_contains($before, '>') && ! str_contains($before, '}')) {
                // Looks like `<` operator in JS rather than HTML tag if it doesn't close with `>`.
                $closeBracket = $this->findTagCloseBracket($input, $tagStart);
                if ($closeBracket === null) {
                    $outsideParts[] = trim(substr($input, $pos));
                    break;
                }
            }

            if ($tagStart > $pos) {
                $beforeTrimmed = trim($before);
                if ($beforeTrimmed !== '') {
                    $outsideParts[] = $beforeTrimmed;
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
     * Parses @theme { ... } and :root { ... } CSS variables (including nested
     * inside @layer), resolving consecutive re-declarations with color-priority
     * preservation (#hex > rgb/rgba > hsl/hsla > oklch/oklab/lch/lab/hwb).
     *
     * @return array{
     *   colors: array<string, string>,
     *   fonts: array<string, string>,
     *   radii: array<string, string>,
     *   shadows: array<string, string>,
     *   spacing: array<string, string>,
     *   easings: array<string, string>,
     *   durations: array<string, string>,
     *   all: array<string, string>,
     *   raw_all: array<string, string>
     * }
     */
    public function extractThemeTokens(string $css): array
    {
        $colors = [];
        $fonts = [];
        $radii = [];
        $shadows = [];
        $spacing = [];
        $easings = [];
        $durations = [];
        $all = [];
        $rawAll = [];

        if (trim($css) === '') {
            return compact('colors', 'fonts', 'radii', 'shadows', 'spacing', 'easings', 'durations', 'all', 'rawAll');
        }

        // Collect bodies from @theme { ... } and :root { ... } (supports nested braces like @layer base { :root { ... } }).
        $bodies = $this->extractTokenBodies($css);

        foreach ($bodies as $body) {
            if (! preg_match_all('/(--[a-z0-9_-]+)\s*:\s*([^;{}]+);/i', $body, $vars, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($vars as $var) {
                $name = strtolower(trim($var[1]));
                $val = trim($var[2]);
                if ($val === '') {
                    continue;
                }

                $rawAll[$name] = $val;

                if (isset($all[$name]) && $this->isColorLike($all[$name]) && $this->isColorLike($val)) {
                    $existingRank = $this->colorCompatibilityRank($all[$name]);
                    $newRank = $this->colorCompatibilityRank($val);
                    if ($newRank >= $existingRank) {
                        $all[$name] = $val;
                    }
                } else {
                    $all[$name] = $val;
                }
            }
        }

        // Resolve var(--other) references up to depth 4.
        foreach ($all as $name => $val) {
            $resolved = $this->resolveVarValue($val, $all);
            $all[$name] = $resolved;

            if (str_starts_with($name, '--color-')) {
                $colors[substr($name, strlen('--color-'))] = $resolved;
            } elseif (str_starts_with($name, '--font-')) {
                $fonts[substr($name, strlen('--font-'))] = $resolved;
            } elseif (str_starts_with($name, '--radius-')) {
                $radii[substr($name, strlen('--radius-'))] = $resolved;
            } elseif (str_starts_with($name, '--shadow-')) {
                $shadows[substr($name, strlen('--shadow-'))] = $resolved;
            } elseif (str_starts_with($name, '--spacing-')) {
                $spacing[substr($name, strlen('--spacing-'))] = $resolved;
            } elseif (str_starts_with($name, '--ease-')) {
                $easings[substr($name, strlen('--ease-'))] = $resolved;
            } elseif (str_starts_with($name, '--duration-')) {
                $durations[substr($name, strlen('--duration-'))] = $resolved;
            } elseif ($this->isColorLike($resolved)) {
                // Also index custom root variables like `--accent: #059669` or `--tnv06-acc: #059669`.
                $colors[ltrim($name, '-')] = $resolved;
            }
        }

        return compact('colors', 'fonts', 'radii', 'shadows', 'spacing', 'easings', 'durations', 'all', 'rawAll');
    }

    /**
     * Extracts @keyframes definitions from CSS.
     *
     * @return array<int, array{name: string, css: string}>
     */
    public function extractKeyframes(string $css): array
    {
        $frames = [];
        if ($css === '') {
            return [];
        }

        $len = strlen($css);
        $offset = 0;
        while (preg_match('/@(?:-webkit-)?keyframes\s+([A-Za-z_][\w-]*)\s*\{/i', $css, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = (int) $m[0][1];
            $bracePos = strpos($css, '{', $start);
            if ($bracePos === false) {
                break;
            }
            $end = $this->findMatchingBraceEnd($css, $bracePos);
            $frames[] = [
                'name' => $m[1][0],
                'css' => trim(substr($css, $start, $end - $start)),
            ];
            $offset = $end;
        }

        return $frames;
    }

    /**
     * Resolves spacing/size utility tokens (including Tailwind v4 h-18, h-13, 0.5,
     * arbitrary [72px]/[4.5rem], and @theme --spacing-*).
     *
     * @param  array<int, string>  $classes
     * @param  array<string, mixed>  $themeTokens
     */
    public function resolveSpacing(array $classes, string $prefix, array $themeTokens = [], ?string $variantPattern = null): ?int
    {
        foreach ($classes as $class) {
            $token = $this->extractVariantToken($class, $variantPattern);
            if ($token === null) {
                continue;
            }

            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+(?:\.\d+)?)$/', $token, $match)) {
                return (int) round(((float) $match[1]) * 4);
            }
            if ($token === $prefix . '-px') {
                return 1;
            }
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[(\d+(?:\.\d+)?)px\]$/', $token, $match)) {
                return (int) round((float) $match[1]);
            }
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[(\d+(?:\.\d+)?)rem\]$/', $token, $match)) {
                return (int) round(((float) $match[1]) * 16);
            }
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[(\d+(?:\.\d+)?)em\]$/', $token, $match)) {
                return (int) round(((float) $match[1]) * 16);
            }
            if (preg_match('/^' . preg_quote($prefix, '/') . '-([a-z0-9-]+)$/', $token, $match)) {
                $key = $match[1];
                $raw = $themeTokens['spacing'][$key] ?? null;
                if (is_string($raw)) {
                    $px = $this->cssLengthToPx($raw);
                    if ($px !== null) {
                        return $px;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Resolves a Tailwind color class (including opacity modifiers like `/85`,
     * @theme custom colors like `bg-tnv06-acc`, arbitrary `[#...]` / `[var(--...)]`).
     *
     * @param  array<int, string>  $classes
     * @param  array<string, mixed>  $themeTokens
     */
    public function resolveColor(
        array $classes,
        string $prefix,
        array $themeTokens = [],
        ?string $variantPattern = null,
        bool $excludeStates = true
    ): ?string {
        foreach ($classes as $class) {
            if ($variantPattern !== null) {
                if (! preg_match('/^(?:' . $variantPattern . '):(.+)$/', $class, $vm)) {
                    continue;
                }
                $token = $vm[1];
            } else {
                if ($excludeStates && preg_match('/^(?:hover|focus|focus-visible|active|aria-[^:]+|data-[^:]+|group-data-[^:]+|group-hover|dark):/', $class)) {
                    continue;
                }
                $token = (string) preg_replace('/^(?:[a-z0-9\[\]-]+:)+/', '', $class);
            }

            // Arbitrary color: bg-[#123456], bg-[#123456]/80, bg-[var(--color-x)], bg-[rgba(...)]
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[([^\]]+)\](?:\/(\d{1,3}))?$/', $token, $arb)) {
                $val = str_replace('_', ' ', trim($arb[1]));
                $val = $this->resolveVarValue($val, $themeTokens['all'] ?? []);
                $alpha = isset($arb[2]) && $arb[2] !== '' ? max(0, min(100, (int) $arb[2])) / 100 : null;
                $cleaned = $this->sanitizer->cleanColor($val);
                if ($cleaned !== null) {
                    return $this->applyAlpha($cleaned, $alpha);
                }
            }

            if (! preg_match('/^' . preg_quote($prefix, '/') . '-([a-z0-9-]+?)(?:-(\d{2,3}))?(?:\/(\d{1,3}))?$/', $token, $match)) {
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
            // Also check full @theme var name without `--color-` e.g. `bg-tnv06-acc` -> `--tnv06-acc` or `--color-tnv06-acc`.
            if (isset($themeTokens['all']['--' . $tokenKey])) {
                $resolved = $this->sanitizer->cleanColor($themeTokens['all']['--' . $tokenKey]);
                if ($resolved !== null) {
                    return $this->applyAlpha($resolved, $alpha);
                }
            }

            if ($family === 'transparent') {
                return 'transparent';
            }
            if ($family === 'current') {
                return 'currentColor';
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

    /**
     * Resolves Tailwind gradient classes (`bg-gradient-to-r`, `bg-linear-to-br`, `from-*`, `via-*`, `to-*`).
     *
     * @param  array<int, string>  $classes
     * @param  array<string, mixed>  $themeTokens
     */
    public function resolveGradient(array $classes, array $themeTokens = [], ?string $variantPattern = null): ?string
    {
        $direction = null;
        foreach ($classes as $class) {
            $token = $this->extractVariantToken($class, $variantPattern);
            if ($token === null) {
                continue;
            }
            if (preg_match('/^bg-(?:gradient|linear)-to-(t|tr|r|br|b|bl|l|tl)$/', $token, $m)) {
                $direction = match ($m[1]) {
                    't' => 'to top',
                    'tr' => 'to top right',
                    'r' => 'to right',
                    'br' => 'to bottom right',
                    'b' => 'to bottom',
                    'bl' => 'to bottom left',
                    'l' => 'to left',
                    'tl' => 'to top left',
                };
                break;
            }
            if (preg_match('/^bg-linear-(\d+)$/', $token, $m)) {
                $direction = $m[1] . 'deg';
                break;
            }
        }

        $from = $this->resolveColor($classes, 'from', $themeTokens, $variantPattern, $variantPattern === null);
        $via = $this->resolveColor($classes, 'via', $themeTokens, $variantPattern, $variantPattern === null);
        $to = $this->resolveColor($classes, 'to', $themeTokens, $variantPattern, $variantPattern === null);

        if ($direction === null && $from === null && $to === null) {
            return null;
        }
        if ($from === null && $to === null) {
            return null;
        }

        $stops = array_values(array_filter([$from, $via, $to], static fn ($c) => $c !== null && $c !== ''));
        if (count($stops) === 1) {
            $stops[] = 'transparent';
        }

        return 'linear-gradient(' . ($direction ?? '135deg') . ', ' . implode(', ', $stops) . ')';
    }

    /**
     * Resolves border radius (`rounded-*`, `rounded-[14px]`, `rounded-[1rem]`, `@theme --radius-*`).
     *
     * @param  array<int, string>  $classes
     * @param  array<string, mixed>  $themeTokens
     */
    public function resolveRadius(array $classes, array $themeTokens = [], ?string $variantPattern = null): ?int
    {
        foreach ($classes as $class) {
            $token = $this->extractVariantToken($class, $variantPattern);
            if ($token === null) {
                continue;
            }

            if (preg_match('/^rounded(?:-[a-z0-9]+)?$/', $token)) {
                $suffix = str_contains($token, '-') ? substr($token, strrpos($token, '-') + 1) : 'DEFAULT';
                if (isset(self::RADII[$suffix])) {
                    return self::RADII[$suffix];
                }
                if (isset($themeTokens['radii'][$suffix])) {
                    $px = $this->cssLengthToPx($themeTokens['radii'][$suffix]);
                    if ($px !== null) {
                        return $px;
                    }
                }
                if (is_numeric($suffix)) {
                    return (int) $suffix;
                }
            }
            if (preg_match('/^rounded-\[(\d+(?:\.\d+)?)px\]$/', $token, $match)) {
                return (int) round((float) $match[1]);
            }
            if (preg_match('/^rounded-\[(\d+(?:\.\d+)?)rem\]$/', $token, $match)) {
                return (int) round(((float) $match[1]) * 16);
            }
        }

        return null;
    }

    /**
     * Resolves box-shadow (`shadow-*`, `shadow-[...]`, `@theme --shadow-*`).
     *
     * @param  array<int, string>  $classes
     * @param  array<string, mixed>  $themeTokens
     */
    public function resolveShadow(array $classes, array $themeTokens = [], ?string $variantPattern = null): ?string
    {
        foreach ($classes as $class) {
            $token = $this->extractVariantToken($class, $variantPattern);
            if ($token === null) {
                continue;
            }

            if (preg_match('/^shadow-\[([^\]]+)\]$/', $token, $arb)) {
                $val = str_replace('_', ' ', trim($arb[1]));
                $val = $this->resolveVarValue($val, $themeTokens['all'] ?? []);
                if (! preg_match('/[{}<>;"\']|expression|javascript/i', $val)) {
                    return $val;
                }
            }

            if (preg_match('/^shadow(?:-(2xs|xs|sm|md|lg|xl|2xl|none|[a-z0-9-]+))?$/', $token, $match)) {
                $key = $match[1] ?? 'DEFAULT';
                if (isset($themeTokens['shadows'][$key])) {
                    return $themeTokens['shadows'][$key];
                }
                if (isset(self::SHADOWS[$key])) {
                    return self::SHADOWS[$key];
                }
            }
        }

        return null;
    }

    /**
     * Resolves backdrop-blur (`backdrop-blur-md`, `backdrop-blur-[16px]`).
     *
     * @param  array<int, string>  $classes
     */
    public function resolveBlur(array $classes, ?string $variantPattern = null): ?int
    {
        foreach ($classes as $class) {
            $token = $this->extractVariantToken($class, $variantPattern);
            if ($token === null) {
                continue;
            }
            if (preg_match('/^backdrop-blur-\[(\d+(?:\.\d+)?)px\]$/', $token, $m)) {
                return (int) round((float) $m[1]);
            }
            if (preg_match('/^backdrop-blur(?:-(none|xs|sm|md|lg|xl|2xl|3xl))?$/', $token, $m)) {
                $key = $m[1] ?? 'DEFAULT';
                return self::BLURS[$key] ?? 8;
            }
        }

        return null;
    }

    /**
     * Resolves transition duration and easing (`duration-*`, `ease-*`, `transition-*`).
     *
     * @param  array<int, string>  $classes
     * @param  array<string, mixed>  $themeTokens
     * @return array{0: ?int, 1: ?string}
     */
    public function resolveTransition(array $classes, array $themeTokens = []): array
    {
        $duration = null;
        $easing = null;
        foreach ($classes as $class) {
            if (str_contains($class, ':')) {
                continue;
            }
            if (preg_match('/^duration-(\d+)$/', $class, $match)) {
                $duration = (int) $match[1];
            } elseif (preg_match('/^duration-\[(\d+)(?:ms)?\]$/', $class, $match)) {
                $duration = (int) $match[1];
            } elseif (preg_match('/^duration-\[(\d+(?:\.\d+)?)s\]$/', $class, $match)) {
                $duration = (int) round(((float) $match[1]) * 1000);
            }

            if (preg_match('/^ease-(linear|in|out|in-out)$/', $class, $match)) {
                $easing = self::EASINGS[$match[1]] ?? 'ease-in-out';
            } elseif (preg_match('/^ease-\[([^\]]+)\]$/', $class, $match)) {
                $raw = str_replace('_', ' ', trim($match[1]));
                if (preg_match('/^(?:cubic-bezier\([0-9.,\s-]+\)|linear|ease(?:-in|-out|-in-out)?)$/', $raw)) {
                    $easing = $raw;
                }
            } elseif (preg_match('/^ease-([a-z0-9-]+)$/', $class, $match) && isset($themeTokens['easings'][$match[1]])) {
                $easing = $themeTokens['easings'][$match[1]];
            }

            if ($class === 'transition' || str_starts_with($class, 'transition-')) {
                $duration ??= 150;
            }
        }

        return [$duration, $easing];
    }

    /**
     * Compiles interactive & visual Tailwind classes on a specific target element
     * (hover:*, focus-visible:*, aria-current:*, data-*:*, group-data-*:*,
     * transition, duration-*, ease-*, scale-*, translate-*, border-*, shadow-*,
     * bg-*, text-*) into pure scoped CSS declarations for `$selector`.
     *
     * `$inspectorOwnedCta` marks the header's primary CTA: its background,
     * text colour, border, radius and box model are written by the Inspector
     * as --tb-hdr-cta-* variables (HeaderStyleVars), so emitting them here as
     * hard declarations on the same selector would silently out-prioritise
     * every Style-tab change. Only the state/animation utilities survive.
     *
     * @param  array<int, string>  $classes
     * @param  array<string, mixed>  $themeTokens
     */
    public function compileElementClassesToCss(string $selector, array $classes, array $themeTokens = [], bool $inspectorOwnedCta = false): string
    {
        $buckets = [
            '' => [],
            ':hover' => [],
            ':focus-visible' => [],
            ':active' => [],
            '[aria-current="page"]' => [],
            '[data-shrunk="true"]' => [],
        ];

        $transforms = [];

        foreach ($classes as $class) {
            $pseudo = '';
            $utility = $class;

            if (str_starts_with($class, 'hover:')) {
                $pseudo = ':hover';
                $utility = substr($class, 6);
            } elseif (str_starts_with($class, 'focus-visible:')) {
                $pseudo = ':focus-visible';
                $utility = substr($class, 14);
            } elseif (str_starts_with($class, 'focus:')) {
                $pseudo = ':focus-visible';
                $utility = substr($class, 6);
            } elseif (str_starts_with($class, 'active:')) {
                $pseudo = ':active';
                $utility = substr($class, 7);
            } elseif (preg_match('/^(?:aria-current|aria-\[current=[^\]]+\]):(.+)$/', $class, $m)) {
                $pseudo = '[aria-current="page"]';
                $utility = $m[1];
            } elseif (preg_match('/^(?:group-)?data-(?:shrunk|\[shrunk=true\]):(.+)$/', $class, $m)) {
                $pseudo = '[data-shrunk="true"]';
                $utility = $m[1];
            } elseif (str_contains($class, ':')) {
                // Handle responsive or other prefixes gracefully when compiling base fallback rules? Skip unknown complex variants.
                continue;
            }

            $decls = $this->utilityToDeclarations($utility, $themeTokens, $transforms[$pseudo] ?? []);
            if ($decls === [] || $this->isLayoutOrPositioningUtility($utility)) {
                continue;
            }
            if ($this->isHeaderOrNavContainerSelector($selector)) {
                $decls = $this->filterHeaderContainerDeclarations($decls);
                if ($decls === []) {
                    continue;
                }
            }
            if ($inspectorOwnedCta) {
                $decls = $this->filterInspectorOwnedCtaDeclarations($decls);
                if ($decls === []) {
                    continue;
                }
            }
            if (isset($decls['_transform'])) {
                $transforms[$pseudo] = array_merge($transforms[$pseudo] ?? [], $decls['_transform']);
                unset($decls['_transform']);
            }
            foreach ($decls as $prop => $val) {
                $buckets[$pseudo][$prop] = $val;
            }
        }

        foreach ($transforms as $pseudo => $parts) {
            if ($parts !== []) {
                $buckets[$pseudo]['transform'] = implode(' ', array_values($parts));
            }
        }

        $rules = [];
        foreach ($buckets as $pseudo => $decls) {
            if ($decls === []) {
                continue;
            }
            $body = [];
            foreach ($decls as $prop => $val) {
                $body[] = $prop . ': ' . $val . ';';
            }
            if ($pseudo === '[data-shrunk="true"]') {
                $rules[] = ':root[data-shrunk="true"] ' . $selector . ' { ' . implode(' ', $body) . ' }';
            } elseif ($pseudo === '[aria-current="page"]') {
                $rules[] = $selector . '[aria-current="page"], ' . $selector . '.is-active { ' . implode(' ', $body) . ' }';
            } else {
                $rules[] = $selector . $pseudo . ' { ' . implode(' ', $body) . ' }';
            }
        }

        return implode("\n", $rules);
    }

    /**
     * Prepares authored + synthesized CSS for HeaderCustomCss::render().
     *
     * @param  array<string, mixed>  $themeTokens
     * @param  array<int, string>  $synthesizedRules
     */
    public function prepareScopedCss(
        string $css,
        string $kind,
        string $rootIdAttr,
        array $themeTokens,
        string $cleanHtml,
        array $synthesizedRules = [],
        array $ctaSelectors = [],
        array $rootClasses = []
    ): string {
        $css = $this->cleanCss($css);

        $targets = $kind === 'footer' ? ['footer'] : ($kind === 'header' ? ['header'] : []);
        if ($rootIdAttr !== '') {
            $targets[] = '#' . $rootIdAttr;
        }
        foreach ($rootClasses as $cls) {
            $cls = trim((string) $cls);
            if ($cls !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/', $cls) === 1) {
                $targets[] = '.' . $cls;
            }
        }
        $targets = array_values(array_unique($targets));
        if ($targets !== [] && $css !== '') {
            $pattern = '/(^|[,}\s])(' . implode('|', array_map(static fn (string $t): string => preg_quote($t, '/'), $targets)) . ')(?=[\s.,:\[{>]|$)(?![_-])/m';
            $css = (string) preg_replace($pattern, '$1:root', $css);
        }

        if ($kind === 'header' && $css !== '') {
            $css = $this->stripHeaderContainerLayoutDeclarations($css);
        }

        // ADR-091: an imported CTA keeps its authored look, but the Style tab
        // must be able to change it. Its colours, border, radius and box model
        // are rewritten to read the Inspector's --tb-hdr-cta-* variables with
        // the authored value as the fallback, so the variables win the moment
        // the owner touches a control and nothing changes until then.
        if ($kind === 'header' && $css !== '' && $ctaSelectors !== []) {
            $css = $this->bindCtaDeclarationsToInspectorVars($css, $ctaSelectors);
        }

        // Synthesize isolated font-family rule if @theme defined a display/sans font.
        $fontVal = $themeTokens['fonts']['display'] ?? $themeTokens['fonts']['sans'] ?? '';
        if ($fontVal !== '' && ! preg_match('/font-family\s*:/i', $css)) {
            $safeFont = preg_replace('/[{}<>;"\'\r\n]/', '', $fontVal);
            if ($safeFont !== '') {
                $css = trim($css . "\n:root { font-family: " . $safeFont . '; }');
            }
        }

        if ($kind === 'header' && preg_match('/(?:data-shrunk|group-data-shrunk)/i', $cleanHtml)) {
            $css = trim($css . "\n:root[data-shrunk=\"true\"] .tb-nav-header-inner, :root.tb-nav-header--scrolled .tb-nav-header-inner { transition: min-height var(--tb-hdr-transition-dur, 300ms) var(--tb-hdr-transition-ease, ease-in-out), padding var(--tb-hdr-transition-dur, 300ms) var(--tb-hdr-transition-ease, ease-in-out); }");
        }

        foreach ($synthesizedRules as $rule) {
            $rule = trim($rule);
            if ($rule !== '') {
                $css = trim($css . "\n" . $rule);
            }
        }

        return trim($css);
    }

    public function cleanCss(string $css, int $maxLength = 200000): string
    {
        $css = mb_substr($css, 0, $maxLength);
        $css = (string) preg_replace('#@import\b[^;]+;#i', '', $css);
        $css = (string) preg_replace('#@custom-variant\b[^;]+;#i', '', $css);
        $css = (string) preg_replace('#</?style\b[^>]*>#i', '', $css);
        $css = (string) preg_replace('#(expression|javascript)\s*:#i', '', $css);
        $css = (string) preg_replace('#behavior\s*:#i', '', $css);

        return trim($css);
    }

    public function applyAlpha(string $color, ?float $alpha): string
    {
        if ($alpha === null) {
            return $color;
        }
        if (preg_match('/^#([0-9a-f]{6})$/i', $color, $m)) {
            [$r, $g, $b] = array_map('hexdec', str_split($m[1], 2));

            return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . $alpha . ')';
        }
        if (preg_match('/^#([0-9a-f]{3})$/i', $color, $m)) {
            $r = hexdec($m[1][0] . $m[1][0]);
            $g = hexdec($m[1][1] . $m[1][1]);
            $b = hexdec($m[1][2] . $m[1][2]);

            return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . $alpha . ')';
        }
        if ($alpha < 1.0 && $color !== 'transparent' && $color !== 'currentColor') {
            $pct = (int) round($alpha * 100);
            return "color-mix(in srgb, {$color} {$pct}%, transparent)";
        }

        return $color;
    }

    /**
     * Converts a single Tailwind utility (already stripped of state prefix) into CSS declarations.
     *
     * @param  array<string, mixed>  $themeTokens
     * @param  array<string, string>  $existingTransforms
     * @return array<string, mixed>
     */
    private function utilityToDeclarations(string $utility, array $themeTokens, array $existingTransforms): array
    {
        $decls = [];

        if (str_starts_with($utility, 'bg-gradient-') || str_starts_with($utility, 'bg-linear-')) {
            $grad = $this->resolveGradient([$utility], $themeTokens);
            if ($grad !== null) {
                $decls['background-image'] = $grad;
            }
            return $decls;
        }

        if (str_starts_with($utility, 'bg-')) {
            $color = $this->resolveColor([$utility], 'bg', $themeTokens, null, false);
            if ($color !== null) {
                $decls['background-color'] = $color;
            }
            return $decls;
        }

        if (str_starts_with($utility, 'text-')) {
            $color = $this->resolveColor([$utility], 'text', $themeTokens, null, false);
            if ($color !== null) {
                $decls['color'] = $color;
                return $decls;
            }
        }

        if (str_starts_with($utility, 'border-')) {
            $color = $this->resolveColor([$utility], 'border', $themeTokens, null, false);
            if ($color !== null) {
                $decls['border-color'] = $color;
                return $decls;
            }
            if (preg_match('/^border-(\d+)$/', $utility, $m)) {
                $decls['border-width'] = $m[1] . 'px';
                $decls['border-style'] = 'solid';
                return $decls;
            }
        } elseif ($utility === 'border') {
            $decls['border-width'] = '1px';
            $decls['border-style'] = 'solid';
            return $decls;
        }

        if ($utility === 'shadow' || str_starts_with($utility, 'shadow-')) {
            $shadow = $this->resolveShadow([$utility], $themeTokens);
            if ($shadow !== null) {
                $decls['box-shadow'] = $shadow;
            }
            return $decls;
        }

        if ($utility === 'rounded' || str_starts_with($utility, 'rounded-')) {
            $radius = $this->resolveRadius([$utility], $themeTokens);
            if ($radius !== null) {
                $decls['border-radius'] = $radius >= 999 ? '9999px' : $radius . 'px';
            }
            return $decls;
        }

        if ($utility === 'backdrop-blur' || str_starts_with($utility, 'backdrop-blur-')) {
            $blur = $this->resolveBlur([$utility]);
            if ($blur !== null) {
                $decls['-webkit-backdrop-filter'] = "blur({$blur}px)";
                $decls['backdrop-filter'] = "blur({$blur}px)";
            }
            return $decls;
        }

        if (preg_match('/^opacity-(\d{1,3})$/', $utility, $m)) {
            $decls['opacity'] = (string) (max(0, min(100, (int) $m[1])) / 100);
            return $decls;
        }

        if (preg_match('/^(-?)translate-y-(\d+(?:\.\d+)?|\[[^\]]+\])$/', $utility, $m)) {
            $sign = $m[1];
            $val = $this->parseTransformUnit($m[2]);
            if ($val !== null) {
                $decls['_transform'] = ['ty' => "translateY({$sign}{$val})"];
            }
            return $decls;
        }

        if (preg_match('/^(-?)translate-x-(\d+(?:\.\d+)?|\[[^\]]+\])$/', $utility, $m)) {
            $sign = $m[1];
            $val = $this->parseTransformUnit($m[2]);
            if ($val !== null) {
                $decls['_transform'] = ['tx' => "translateX({$sign}{$val})"];
            }
            return $decls;
        }

        if (preg_match('/^scale-(\d{1,3})$/', $utility, $m)) {
            $s = round(((int) $m[1]) / 100, 3);
            $decls['_transform'] = ['scale' => "scale({$s})"];
            return $decls;
        }

        if (preg_match('/^rotate-(\d{1,3})$/', $utility, $m) || preg_match('/^-rotate-(\d{1,3})$/', $utility, $m)) {
            $sign = str_starts_with($utility, '-') ? '-' : '';
            $decls['_transform'] = ['rotate' => "rotate({$sign}{$m[1]}deg)"];
            return $decls;
        }

        if ($utility === 'transition' || str_starts_with($utility, 'transition-')) {
            $decls['transition-property'] = match ($utility) {
                'transition-colors' => 'color, background-color, border-color, text-decoration-color, fill, stroke',
                'transition-transform' => 'transform',
                'transition-shadow' => 'box-shadow',
                'transition-opacity' => 'opacity',
                default => 'all',
            };
            $decls['transition-duration'] = '150ms';
            $decls['transition-timing-function'] = 'cubic-bezier(0.4, 0, 0.2, 1)';
            return $decls;
        }

        if (preg_match('/^duration-(\d+)$/', $utility, $m)) {
            $decls['transition-duration'] = $m[1] . 'ms';
            return $decls;
        }

        if (preg_match('/^ease-(linear|in|out|in-out)$/', $utility, $m)) {
            $decls['transition-timing-function'] = self::EASINGS[$m[1]] ?? 'ease-in-out';
            return $decls;
        }

        if (preg_match('/^ring-(\d+)$/', $utility, $m)) {
            $decls['outline'] = $m[1] . 'px solid currentColor';
            $decls['outline-offset'] = '2px';
            return $decls;
        }

        return $decls;
    }

    private function isLayoutOrPositioningUtility(string $utility): bool
    {
        return (bool) preg_match(
            '/^(?:hidden|block|inline(?:-block|-flex|-grid)?|flex(?:-(?:row|col|wrap|nowrap|1|auto|initial|none))?|grid|table|contents|visible|invisible|collapse|static|fixed|absolute|relative|sticky|left-|right-|top-|bottom-|inset-|start-|end-|ml-|mr-|ms-|me-|mx-auto|justify-|items-|content-|self-|place-|order-|origin-|z-|w-|min-w-|max-w-|float-|clear-)/i',
            $utility
        );
    }

    private function isHeaderOrNavContainerSelector(string $selector): bool
    {
        return (bool) preg_match('/(?:^|\s|>)(?::root|header|nav|ul|\.tb-(?:nav-)?header-(?:inner|links|nav))\b/i', $selector);
    }

    /**
     * @param  array<string, mixed>  $decls
     * @return array<string, mixed>
     */
    private function filterHeaderContainerDeclarations(array $decls): array
    {
        $blocked = [
            'display', 'visibility', 'position', 'left', 'right', 'inset',
            'inset-inline', 'inset-inline-start', 'inset-inline-end',
            'margin-left', 'margin-right', 'margin-inline', 'margin-inline-start', 'margin-inline-end',
            'justify-content', 'align-items', 'flex', 'flex-direction', 'flex-wrap',
            'grid-template-columns', 'order', 'transform-origin', 'width', 'max-width', 'min-width',
        ];
        foreach ($blocked as $prop) {
            unset($decls[$prop]);
        }

        return $decls;
    }

    /**
     * ADR-091: the properties the header's CTA Style-tab controls own. An
     * imported button's utilities for these are not emitted, so the
     * `--tb-hdr-cta-*` variables (and therefore the Inspector) always win.
     *
     * @param  array<string, mixed>  $decls
     * @return array<string, mixed>
     */
    private function filterInspectorOwnedCtaDeclarations(array $decls): array
    {
        $owned = [
            'background', 'background-color', 'background-image',
            'color',
            'border', 'border-color', 'border-width', 'border-style',
            'border-radius', 'border-top-left-radius', 'border-top-right-radius',
            'border-bottom-left-radius', 'border-bottom-right-radius',
            'padding', 'padding-inline', 'padding-block',
            'padding-inline-start', 'padding-inline-end',
            'padding-block-start', 'padding-block-end',
            'padding-left', 'padding-right', 'padding-top', 'padding-bottom',
            'margin', 'margin-inline', 'margin-block',
            'margin-inline-start', 'margin-inline-end',
            'margin-block-start', 'margin-block-end',
            'margin-left', 'margin-right', 'margin-top', 'margin-bottom',
        ];
        foreach ($owned as $prop) {
            unset($decls[$prop]);
        }

        return $decls;
    }

    /**
     * ADR-091: rewrites the CTA's authored declarations so each one reads the
     * Inspector variable that owns it, keeping the authored value as the
     * fallback — `background-color: #4f46e5` becomes
     * `background-color: var(--tb-hdr-cta-bg, #4f46e5)`.
     *
     * The imported header therefore renders exactly as authored until the
     * owner changes a Style-tab control, and that control then wins without
     * needing `!important` or a specificity race against `custom_css`.
     *
     * @param  list<string>  $ctaSelectors  selectors of the imported CTA element
     */
    private function bindCtaDeclarationsToInspectorVars(string $css, array $ctaSelectors): string
    {
        $targets = [];
        foreach ($ctaSelectors as $selector) {
            $selector = trim((string) $selector);
            if ($selector !== '') {
                $targets[$selector] = true;
            }
        }
        if ($targets === []) {
            return $css;
        }

        $out = '';
        $i = 0;
        $length = strlen($css);
        while ($i < $length) {
            $brace = strpos($css, '{', $i);
            if ($brace === false) {
                $out .= substr($css, $i);
                break;
            }
            $prelude = trim(substr($css, $i, $brace - $i));
            $end = $this->findMatchingBraceEnd($css, $brace);
            $body = substr($css, $brace + 1, max(0, $end - $brace - 2));
            $i = $end;

            if ($prelude === '') {
                continue;
            }
            if ($prelude[0] === '@') {
                $atName = strtolower((string) strtok(substr($prelude, 1), " \t\r\n("));
                if (in_array($atName, ['media', 'supports', 'layer', 'container', 'scope'], true)) {
                    $inner = $this->bindCtaDeclarationsToInspectorVars($body, $ctaSelectors);
                    if (trim($inner) !== '') {
                        $out .= $prelude . ' {' . $inner . "}\n";
                    }
                } else {
                    $out .= $prelude . ' {' . $body . "}\n";
                }
                continue;
            }

            $matchesCta = false;
            foreach (explode(',', $prelude) as $selector) {
                if (isset($targets[trim($selector)])) {
                    $matchesCta = true;
                    break;
                }
            }

            $out .= $matchesCta
                ? $prelude . ' {' . $this->rewriteCtaBodyToVars($body) . "}\n"
                : $prelude . ' {' . $body . "}\n";
        }

        return trim($out);
    }

    /**
     * Rewrites one declaration block's CTA-owned properties to
     * `var(--tb-hdr-cta-*, <authored value>)`. Shorthands are split so each
     * side keeps its own variable, and a property without an authored value
     * is left untouched.
     */
    private function rewriteCtaBodyToVars(string $body): string
    {
        // property => the Inspector variable that owns it
        $single = [
            'background-color' => 'cta-bg',
            'background' => 'cta-bg',
            'color' => 'cta-color',
            'border-radius' => 'cta-radius',
            'border-color' => 'cta-border-c',
            'border-width' => 'cta-border-w',
            'margin-top' => 'cta-mt',
            'margin-bottom' => 'cta-mb',
            'margin-left' => 'cta-ms',
            'margin-right' => 'cta-me',
            'padding-top' => 'cta-pad-block',
            'padding-bottom' => 'cta-pad-block',
            'padding-left' => 'cta-pad-inline',
            'padding-right' => 'cta-pad-inline',
        ];
        // shorthand => [variable per logical side, in the order it expands]
        $shorthand = [
            'padding' => ['cta-pad-block', 'cta-pad-inline', 'cta-pad-block', 'cta-pad-inline'],
            'margin' => ['cta-mt', 'cta-me', 'cta-mb', 'cta-ms'],
        ];
        $longhand = [
            'padding' => ['padding-top', 'padding-right', 'padding-bottom', 'padding-left'],
            'margin' => ['margin-top', 'margin-right', 'margin-bottom', 'margin-left'],
        ];

        $kept = [];
        foreach (explode(';', $body) as $declaration) {
            $declaration = trim($declaration);
            if ($declaration === '' || ! str_contains($declaration, ':')) {
                continue;
            }
            [$prop, $value] = explode(':', $declaration, 2);
            $name = strtolower(trim($prop));
            $value = trim($value);
            if ($value === '' || stripos($value, 'var(--tb-hdr-cta-') !== false) {
                $kept[] = trim($prop) . ': ' . $value;
                continue;
            }

            if (isset($single[$name])) {
                $kept[] = trim($prop) . ': var(--tb-hdr-' . $single[$name] . ', ' . $value . ')';
                continue;
            }

            if (isset($shorthand[$name])) {
                $expanded = $this->expandShorthand(preg_split('/\s+/', $value) ?: []);
                if ($expanded === null) {
                    $kept[] = trim($prop) . ': ' . $value;
                    continue;
                }
                foreach ($shorthand[$name] as $index => $var) {
                    $kept[] = $longhand[$name][$index] . ': var(--tb-hdr-' . $var . ', ' . $expanded[$index] . ')';
                }
                continue;
            }

            // `border: 2px solid #312e81` — split into its three owned parts.
            if ($name === 'border') {
                $split = $this->splitBorderShorthand($value);
                if ($split === null) {
                    $kept[] = trim($prop) . ': ' . $value;
                    continue;
                }
                $kept[] = 'border-style: ' . $split['style'];
                $kept[] = 'border-width: var(--tb-hdr-cta-border-w, ' . $split['width'] . ')';
                $kept[] = 'border-color: var(--tb-hdr-cta-border-c, ' . $split['color'] . ')';
                continue;
            }

            $kept[] = trim($prop) . ': ' . $value;
        }

        return $kept === [] ? '' : implode('; ', $kept) . ';';
    }

    /**
     * A 1–4 value CSS shorthand expanded to four logical positions
     * (top, right, bottom, left), or null when it is not a plain shorthand.
     *
     * @param  list<string>  $parts
     * @return array<int, string>|null
     */
    private function expandShorthand(array $parts): ?array
    {
        return match (count($parts)) {
            1 => [$parts[0], $parts[0], $parts[0], $parts[0]],
            2 => [$parts[0], $parts[1], $parts[0], $parts[1]],
            3 => [$parts[0], $parts[1], $parts[2], $parts[1]],
            4 => [$parts[0], $parts[1], $parts[2], $parts[3]],
            default => null,
        };
    }

    /**
     * `border: <width> <style> <color>` in any order, or null when a token is
     * not one of the three (so the declaration is kept verbatim).
     *
     * @return array{width:string, style:string, color:string}|null
     */
    private function splitBorderShorthand(string $value): ?array
    {
        $width = '1px';
        $style = 'solid';
        $color = '';
        foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
            if (preg_match('/^-?(?:\d+|\d*\.\d+)(?:px|rem|em)$|^0$/', $token) === 1) {
                $width = $token;
            } elseif (in_array(strtolower($token), ['none', 'solid', 'dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset'], true)) {
                $style = $token;
            } elseif (HtmlSanitizer::isCssColor($token)) {
                $color = $token;
            } else {
                return null;
            }
        }

        return $color === '' ? null : ['width' => $width, 'style' => $style, 'color' => $color];
    }

    /**
     * Strips authored CSS layout/visibility/positioning declarations that target
     * header/nav containers so they cannot override Canvas's 3-zone RTL/LTR bar.
     */
    private function stripHeaderContainerLayoutDeclarations(string $css): string
    {
        $out = '';
        $i = 0;
        $length = strlen($css);
        while ($i < $length) {
            $brace = strpos($css, '{', $i);
            if ($brace === false) {
                $out .= substr($css, $i);
                break;
            }
            $prelude = trim(substr($css, $i, $brace - $i));
            $end = $this->findMatchingBraceEnd($css, $brace);
            $body = substr($css, $brace + 1, max(0, $end - $brace - 2));
            $i = $end;

            if ($prelude === '') {
                continue;
            }
            if ($prelude[0] === '@') {
                $atName = strtolower((string) strtok(substr($prelude, 1), " \t\r\n("));
                if (in_array($atName, ['media', 'supports', 'layer', 'container', 'scope'], true)) {
                    $inner = $this->stripHeaderContainerLayoutDeclarations($body);
                    if (trim($inner) !== '') {
                        $out .= $prelude . ' {' . $inner . "}\n";
                    }
                } else {
                    $out .= $prelude . ' {' . $body . "}\n";
                }
                continue;
            }

            $targetsContainer = false;
            foreach (explode(',', $prelude) as $sel) {
                $trimmedSel = trim($sel);
                if ($this->isHeaderOrNavContainerSelector($trimmedSel)
                    || preg_match('/(?:^|\s)(?:nav|ul|ol|li)$/i', $trimmedSel)
                    || preg_match('/\.(?:nav|menu|header|mm-nav|mm-list|mm-links)(?:[-_][a-z0-9-]+)*$/i', $trimmedSel)) {
                    $targetsContainer = true;
                    break;
                }
            }

            if ($targetsContainer) {
                $cleanBody = $this->filterCssBodyDeclarations($body);
                if (trim($cleanBody) !== '') {
                    $out .= $prelude . ' { ' . trim($cleanBody) . " }\n";
                }
            } else {
                $out .= $prelude . ' {' . $body . "}\n";
            }
        }

        return trim($out);
    }

    private function filterCssBodyDeclarations(string $body): string
    {
        $kept = [];
        foreach (explode(';', $body) as $decl) {
            $decl = trim($decl);
            if ($decl === '' || ! str_contains($decl, ':')) {
                continue;
            }
            [$prop, $val] = explode(':', $decl, 2);
            $propName = strtolower(trim($prop));
            $valLower = strtolower(trim($val));
            if (in_array($propName, [
                'display', 'visibility', 'position', 'left', 'right', 'inset',
                'inset-inline', 'inset-inline-start', 'inset-inline-end',
                'justify-content', 'flex-direction', 'transform-origin',
            ], true)) {
                continue;
            }
            if (in_array($propName, ['margin-left', 'margin-right', 'margin-inline', 'margin-inline-start', 'margin-inline-end'], true) && str_contains($valLower, 'auto')) {
                continue;
            }
            $kept[] = trim($prop) . ': ' . trim($val) . ';';
        }

        return implode(' ', $kept);
    }

    private function parseTransformUnit(string $raw): ?string
    {
        if (str_starts_with($raw, '[') && str_ends_with($raw, ']')) {
            $inner = trim(substr($raw, 1, -1));
            return preg_match('/^[0-9.]+(?:px|rem|em|%)$/', $inner) ? $inner : null;
        }
        if (is_numeric($raw)) {
            return (((float) $raw) * 4) . 'px';
        }
        return null;
    }

    private function extractVariantToken(string $class, ?string $variantPattern): ?string
    {
        if ($variantPattern !== null) {
            if (! preg_match('/^(?:' . $variantPattern . '):(.+)$/', $class, $vm)) {
                return null;
            }
            return $vm[1];
        }

        if (str_contains($class, ':')) {
            return null;
        }

        return $class;
    }

    /**
     * Resolves CSS declarations for the given selector tokens from top-level rules
     * (outside @media / pseudo-state overrides), resolving var(--*) tokens.
     *
     * @param  array<int, string>  $selectors
     * @param  array<string, mixed>  $themeTokens
     * @return array<string, string>
     */
    public function extractRuleDeclarations(string $css, array $selectors, array $themeTokens = []): array
    {
        if (trim($css) === '' || $selectors === []) {
            return [];
        }

        $vars = is_array($themeTokens['all'] ?? null) ? $themeTokens['all'] : [];
        $normalizedTargets = array_map(static fn (string $s): string => strtolower(trim($s)), $selectors);
        $props = [];
        $len = strlen($css);
        $i = 0;

        while ($i < $len) {
            $brace = strpos($css, '{', $i);
            if ($brace === false) {
                break;
            }
            $prelude = trim(substr($css, $i, $brace - $i));
            $end = $this->findMatchingBraceEnd($css, $brace);
            $body = substr($css, $brace + 1, max(0, $end - $brace - 2));
            $i = $end;

            if ($prelude === '' || $prelude[0] === '@') {
                continue;
            }

            $matched = false;
            foreach (explode(',', $prelude) as $part) {
                $sel = strtolower(trim((string) preg_replace('/\s+/', ' ', $part)));
                if (in_array($sel, $normalizedTargets, true)) {
                    $matched = true;
                    break;
                }
            }
            if (! $matched) {
                continue;
            }

            foreach (explode(';', $body) as $decl) {
                $decl = trim($decl);
                if ($decl === '' || ! str_contains($decl, ':')) {
                    continue;
                }
                [$k, $v] = explode(':', $decl, 2);
                $k = strtolower(trim($k));
                $v = trim($v);
                if ($k === '' || $v === '' || str_starts_with($k, '--')) {
                    continue;
                }
                $resolved = $this->resolveVarValue($v, $vars);
                if (isset($props[$k]) && $this->isColorLike($props[$k]) && $this->isColorLike($resolved)) {
                    if ($this->colorCompatibilityRank($resolved) >= $this->colorCompatibilityRank($props[$k])) {
                        $props[$k] = $resolved;
                    }
                } else {
                    $props[$k] = $resolved;
                }
            }
        }

        return $props;
    }

    /** @return array<int, string> */
    private function extractTokenBodies(string $css): array
    {
        $bodies = [];
        $offset = 0;

        while (preg_match('/(?:@theme(?:\s+[a-z-]+)?|:root)\s*\{/i', $css, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $bracePos = strpos($css, '{', (int) $m[0][1]);
            if ($bracePos === false) {
                break;
            }
            $end = $this->findMatchingBraceEnd($css, $bracePos);
            $bodies[] = substr($css, $bracePos + 1, max(0, $end - $bracePos - 2));
            $offset = $end;
        }

        // Also extract top-level base component custom properties (e.g. `.mm-12 { --mm-12-bg: #070a14; }`),
        // skipping @media/conditional pseudo-states like :has(), :hover, .dark, [data-theme].
        $len = strlen($css);
        $i = 0;
        while ($i < $len) {
            $brace = strpos($css, '{', $i);
            if ($brace === false) {
                break;
            }
            $prelude = trim(substr($css, $i, $brace - $i));
            $end = $this->findMatchingBraceEnd($css, $brace);
            $body = substr($css, $brace + 1, max(0, $end - $brace - 2));
            $i = $end;

            if ($prelude === '' || $prelude[0] === '@') {
                continue;
            }
            if (preg_match('/^([.#][A-Za-z_][A-Za-z0-9_-]*|header|nav|section)$/', $prelude) === 1 && str_contains($body, '--')) {
                $bodies[] = $body;
            }
        }

        return $bodies;
    }

    private function findMatchingBraceEnd(string $text, int $openBracePos): int
    {
        $len = strlen($text);
        $depth = 1;
        $quote = null;
        for ($i = $openBracePos + 1; $i < $len; $i++) {
            $ch = $text[$i];
            if ($quote !== null) {
                if ($ch === $quote && $text[$i - 1] !== '\\') {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                continue;
            }
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i + 1;
                }
            }
        }

        return $len;
    }

    private function isColorLike(string $value): bool
    {
        $v = strtolower(trim($value));
        return str_starts_with($v, '#')
            || (bool) preg_match('/^(?:rgb|rgba|hsl|hsla|oklch|oklab|lch|lab|hwb|color-mix)\(/', $v)
            || in_array($v, ['transparent', 'currentcolor', 'white', 'black'], true);
    }

    private function colorCompatibilityRank(string $value): int
    {
        $v = strtolower(trim($value));
        if (str_starts_with($v, '#')) {
            return 4;
        }
        if (preg_match('/^rgba?\(/', $v)) {
            return 3;
        }
        if (preg_match('/^hsla?\(/', $v)) {
            return 2;
        }
        if (preg_match('/^(?:oklch|oklab|lch|lab|hwb)\(/', $v)) {
            return 1;
        }
        return 1;
    }

    /** @param array<string, string> $vars */
    private function resolveVarValue(string $value, array $vars, int $depth = 0): string
    {
        if ($depth > 4 || ! str_contains($value, 'var(')) {
            return $value;
        }

        $resolved = preg_replace_callback('/var\(\s*(--[a-z0-9_-]+)(?:\s*,\s*([^)]+))?\s*\)/i', function (array $m) use ($vars, $depth): string {
            $key = strtolower(trim($m[1]));
            if (isset($vars[$key])) {
                return $this->resolveVarValue($vars[$key], $vars, $depth + 1);
            }
            return isset($m[2]) ? trim($m[2]) : $m[0];
        }, $value);

        return is_string($resolved) ? $resolved : $value;
    }

    private function cssLengthToPx(string $raw): ?int
    {
        $raw = trim($raw);
        if (preg_match('/^(\d+(?:\.\d+)?)px$/i', $raw, $m)) {
            return (int) round((float) $m[1]);
        }
        if (preg_match('/^(\d+(?:\.\d+)?)(?:rem|em)$/i', $raw, $m)) {
            return (int) round(((float) $m[1]) * 16);
        }
        return null;
    }

    private function findClosingHtmlTagEnd(string $input, int $start, string $tagName): int
    {
        $len = strlen($input);
        $voidTags = ['img', 'input', 'br', 'hr', 'meta', 'link'];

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

    /** @return array{css: string, js: string} */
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

            if (substr($chunk, $i, 4) === '<!--') {
                $endComment = strpos($chunk, '-->', $i + 4);
                $i = $endComment === false ? $len : $endComment + 3;
                continue;
            }

            if (substr($chunk, $i, 2) === '/*') {
                $endComment = strpos($chunk, '*/', $i + 2);
                $i = $endComment === false ? $len : $endComment + 2;
                continue;
            }

            if (substr($chunk, $i, 2) === '//') {
                $nl = strpos($chunk, "\n", $i);
                $line = $nl === false ? substr($chunk, $i) : substr($chunk, $i, $nl - $i);
                $js[] = trim($line);
                $i = $nl === false ? $len : $nl + 1;
                continue;
            }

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
        if (preg_match('/^\s*@(?:import|theme|layer|media|supports|keyframes|custom-variant|utility|plugin|font-face)\b/i', $text)) {
            return true;
        }

        return (bool) preg_match('/\{[\s\S]*:[\s\S]*\}/', $text);
    }
}
