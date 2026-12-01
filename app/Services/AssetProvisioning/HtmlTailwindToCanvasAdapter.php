<?php

namespace App\Services\AssetProvisioning;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Converts an authored HTML/Tailwind header, footer or section into canonical
 * Canvas blocks (ADR-091).
 *
 * Fidelity rules:
 *  - structure is mapped, never silently dropped: menu labels, links, CTA
 *    text, logo, search, topbar and footer columns all survive;
 *  - authored CSS is preserved in a scoped custom_css slot (HeaderCustomCss
 *    scopes it to the asset root, so it cannot leak into the host page);
 *  - common Tailwind utilities (colour, spacing, radius, shadow, transition,
 *    sticky, blur) are translated to the canonical inspector fields so the
 *    owner can keep editing them in the Canvas inspector;
 *  - scripts, event handlers and javascript: URLs are removed and reported
 *    as warnings, never executed; sections keep their full inner HTML inside
 *    a rich_text block so layout survives exactly.
 */
class HtmlTailwindToCanvasAdapter
{
    private const MAX_HTML = 400000;

    private const MAX_CSS = 200000;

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
        $html = $raw['html'] ?? $raw['markup'] ?? $raw['tailwind_html'] ?? $raw['code'] ?? null;
        if (! is_string($html) || trim($html) === '') {
            return false;
        }

        if (($raw['format'] ?? '') === 'html' || ($raw['source'] ?? '') === 'html') {
            return true;
        }

        return (bool) preg_match('/<\s*(header|nav|footer|section|div|main)\b/i', $html);
    }

    /**
     * @return array{blocks: array<int, array>, warnings: array<int, string>, meta: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function convert(array $raw): array
    {
        $html = (string) ($raw['html'] ?? $raw['markup'] ?? $raw['tailwind_html'] ?? $raw['code'] ?? '');
        $html = trim($html);

        if ($html === '') {
            throw ValidationException::withMessages([
                'blocks' => 'کد HTML خالی است؛ markup هدر، فوتر یا سکشن را وارد کنید.',
            ]);
        }

        if (mb_strlen($html) > self::MAX_HTML) {
            throw ValidationException::withMessages([
                'blocks' => 'حجم HTML بیش از حد مجاز است (حداکثر ۴۰۰ هزار کاراکتر).',
            ]);
        }

        $warnings = [];
        [$cleanHtml, $extractedCss, $cleanWarnings] = $this->cleanHtml($html);
        $warnings = array_merge($warnings, $cleanWarnings);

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
        $features = $this->features($xpath, $root, $classes, $cleanHtml);

        if ($kind === 'section') {
            $blocks = $this->sectionBlocks($root, $dom, $cleanHtml, $warnings);
        } else {
            $props = $kind === 'footer'
                ? $this->footerProps($xpath, $root, $classes, $features, $cleanHtml)
                : $this->headerProps($xpath, $root, $classes, $features, $extractedCss, $warnings);

            $blocks = [[
                'id' => 'blk_' . substr(md5($kind . $cleanHtml), 0, 10),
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
            'tailwind' => (bool) preg_match('/\b(?:flex|grid|gap-\d|px-\d|py-\d|rounded-|bg-|text-)/', $cleanHtml),
        ];

        return ['blocks' => $blocks, 'warnings' => array_values(array_unique($warnings)), 'meta' => $meta];
    }

    /** @return array{0: string, 1: string, 2: array<int, string>} */
    private function cleanHtml(string $html): array
    {
        $warnings = [];

        if (preg_match('/<\s*script\b/i', $html)) {
            $warnings[] = 'اسکریپت‌های HTML حذف شدند؛ Canvas کد JavaScript دلخواه را اجرا نمی‌کند. رفتار تعاملی از تنظیمات موشن/منو بازسازی می‌شود.';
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
        $css = (string) preg_replace('#@import[^;]+;#i', '', $css);
        $css = (string) preg_replace('#</?style\b[^>]*>#i', '', $css);
        $css = (string) preg_replace('#(expression|javascript)\s*:#i', '', $css);
        $css = (string) preg_replace('#behavior\s*:#i', '', $css);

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

    /** @return array<string, mixed> */
    private function features(DOMXPath $xpath, ?DOMElement $root, array $classes, string $html): array
    {
        $tags = [];
        foreach ($xpath->query('//*') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $tags[strtolower($node->tagName)] = ($tags[strtolower($node->tagName)] ?? 0) + 1;
            }
        }

        return [
            'sticky' => $this->isSticky($classes),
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
    private function utilityNumber(array $classes, string $prefix): ?int
    {
        foreach ($classes as $class) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+(?:\.\d+)?)$/', $class, $match)) {
                return (int) round(((float) $match[1]) * 4);
            }
            if (preg_match('/^' . preg_quote($prefix, '/') . '-\[(\d+(?:\.\d+)?)px\]$/', $class, $match)) {
                return (int) round((float) $match[1]);
            }
        }

        return null;
    }

    /** @param  array<int, string>  $classes */
    private function colorFromClasses(array $classes, string $prefix): ?string
    {
        foreach ($classes as $class) {
            $class = (string) preg_replace('/^(?:[a-z-]+:)+/', '', $class);
            if (! preg_match('/^' . preg_quote($prefix, '/') . '-([a-z]+)(?:-(\d{2,3}))?(?:\/(\d{1,3}))?$/', $class, $match)) {
                continue;
            }

            $family = $match[1];
            $shade = $match[2] ?? '';
            $alpha = isset($match[3]) && $match[3] !== '' ? max(0, min(100, (int) $match[3])) / 100 : null;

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

            if ($alpha === null) {
                return $hex;
            }

            [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));

            return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . $alpha . ')';
        }

        return null;
    }

    /** @param  array<int, string>  $classes */
    private function radiusFromClasses(array $classes): ?int
    {
        foreach ($classes as $class) {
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
    private function shadowFromClasses(array $classes): ?string
    {
        foreach ($classes as $class) {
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
            if ($this->hasAnyClass($classes, ['btn', 'button', 'cta'])) {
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

    /** @return array<int, array{text: string, url: string, style: string}> */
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
            ];

            if (count($buttons) >= 4) {
                break;
            }
        }

        return $buttons;
    }

    /**
     * @param  array<string, mixed>  $features
     * @return array<string, mixed>
     */
    private function headerProps(DOMXPath $xpath, ?DOMElement $root, array $classes, array $features, string $css, array &$warnings): array
    {
        $props = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::defaultProps('default');
        unset($props['_preset_slug']);

        $props['header_skin'] = 'default';
        $props['sticky'] = (bool) ($features['sticky'] ?? false);
        $props['show_search'] = (bool) ($features['search'] ?? false);
        $props['topbar_enable'] = (bool) ($features['topbar'] ?? false);
        $props['transparent_over_hero'] = $this->hasAnyClass($classes, ['absolute', 'overlay', 'transparent']);

        $bg = $this->colorFromClasses($classes, 'bg')
            ?? $this->inlineColor($root, 'background-color')
            ?? $this->firstDescendantColor($xpath, $root, 'bg');
        $textColor = $this->colorFromClasses($classes, 'text')
            ?? $this->inlineColor($root, 'color')
            ?? $this->firstDescendantColor($xpath, $root, 'text');

        if ($bg !== null) {
            $props['bg_color'] = $bg;
        }
        if ($textColor !== null) {
            $props['text_color'] = $textColor;
        } elseif ($bg !== null && $this->isDarkColor($bg)) {
            $props['text_color'] = '#f8fafc';
        }

        if (($radius = $this->radiusFromClasses($classes)) !== null) {
            $props['header_radius'] = min(80, max(0, $radius));
        }
        if (($shadow = $this->shadowFromClasses($classes)) !== null) {
            $props['header_shadow'] = $shadow;
        }
        if (($height = $this->utilityNumber($classes, 'h')) !== null && $height >= 32 && $height <= 240) {
            $props['min_height'] = $height;
        }
        if (($gap = $this->utilityNumber($classes, 'gap')) !== null) {
            $props['items_gap'] = min(80, $gap);
            $props['menu_gap'] = min(80, $gap);
        }
        if (($paddingX = $this->utilityNumber($classes, 'px')) !== null) {
            $props['menu_item_padding_x'] = min(60, $paddingX);
        }
        if (($paddingY = $this->utilityNumber($classes, 'py')) !== null) {
            $props['menu_item_padding_y'] = min(60, $paddingY);
        }
        if (($width = $this->maxWidth($classes)) !== null) {
            $props['content_max_width'] = $width;
        }
        if (($blur = $this->utilityNumber($classes, 'backdrop-blur')) !== null) {
            $props['backdrop_blur'] = min(40, $blur);
        } elseif (preg_match('/backdrop-blur-(sm|md|lg|xl)/', implode(' ', $classes), $match)) {
            $props['backdrop_blur'] = match ($match[1]) { 'sm' => 4, 'md' => 12, 'lg' => 16, default => 24 };
        }

        [$duration, $easing] = $this->transitionFromClasses($classes);
        if ($duration !== null) {
            $props['transition_duration'] = min(2000, $duration);
        }
        if ($easing !== null) {
            $props['transition_easing'] = $easing;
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

        $links = $this->links($xpath, $root);
        if ($links !== []) {
            $props['nav_links'] = array_map(fn (array $link) => [
                'label' => $link['label'],
                'url' => $link['url'],
                'icon' => $link['icon'],
                'active' => $link['active'],
            ], $links);
            $props['menu_source'] = 'custom';
        }

        $buttons = $this->buttons($xpath, $root);
        if ($buttons !== []) {
            $primary = $buttons[0];
            $props['cta_text'] = $primary['text'];
            $props['cta_label'] = $primary['text'];
            $props['cta_url'] = $primary['url'];
            $props['cta_style'] = $primary['style'] === 'outline' ? 'outline' : 'gradient';
            $ctaColor = $this->colorFromClasses($classes, 'bg');
            if ($ctaColor !== null && ! in_array($ctaColor, ['transparent', '#ffffff'], true)) {
                $props['cta_color_start'] = $ctaColor;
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
        $props['custom_css'] = $css;
        $props['asset_version'] = '1.0.0';

        if ($props['nav_links'] === [] && $props['cta_text'] === '' && $props['logo_text'] === '' && $props['logo_image'] === '') {
            $warnings[] = 'هیچ عنصر شناخته‌شده‌ای (لوگو، منو یا دکمه) در HTML پیدا نشد؛ ساختار را بررسی کنید.';
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $features
     * @return array<string, mixed>
     */
    private function footerProps(DOMXPath $xpath, ?DOMElement $root, array $classes, array $features, string $html): array
    {
        $props = \SaaSPlatform\ThemeRuntime\BlockRegistry::defaultProps('nav_footer');

        $bg = $this->colorFromClasses($classes, 'bg') ?? $this->inlineColor($root, 'background-color');
        $textColor = $this->colorFromClasses($classes, 'text') ?? $this->inlineColor($root, 'color');
        if ($bg !== null) {
            $props['bg_color'] = $bg;
        }
        if ($textColor !== null) {
            $props['text_color'] = $textColor;
        }

        $columns = [];
        foreach ($xpath->query('.//h[2-6]', $root) ?: [] as $heading) {
            if (! $heading instanceof DOMElement) {
                continue;
            }
            $title = $this->text($heading, 60);
            $links = [];
            $sibling = $heading->nextSibling;
            while ($sibling instanceof DOMElement && ! preg_match('/^h[2-6]$/i', $sibling->tagName)) {
                foreach ($xpath->query('.//a[@href]', $sibling) ?: [] as $link) {
                    if ($link instanceof DOMElement) {
                        $label = $this->text($link, 80);
                        if ($label !== '') {
                            $links[] = ['label' => $label, 'url' => $this->sanitizer->sanitizeUrl($link->getAttribute('href'), '#')];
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

        if (($padding = $this->utilityNumber($classes, 'p')) !== null) {
            $props['padding_top'] = $props['padding_bottom'] = $padding;
        }
        if (($paddingTop = $this->utilityNumber($classes, 'pt')) !== null) {
            $props['padding_top'] = $paddingTop;
        }
        if (($paddingBottom = $this->utilityNumber($classes, 'pb')) !== null) {
            $props['padding_bottom'] = $paddingBottom;
        }

        return $props;
    }

    /**
     * @return array<int, array>
     */
    private function sectionBlocks(?DOMElement $root, DOMDocument $dom, string $cleanHtml, array &$warnings): array
    {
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

        return [[
            'id' => 'blk_' . substr(md5($cleanHtml), 0, 10),
            'type' => 'section',
            'props' => [
                'padding' => 'md',
                'background' => 'transparent',
                'container' => true,
                'blocks' => [[
                    'id' => 'blk_richtext_' . substr(md5($inner), 0, 8),
                    'type' => 'rich_text',
                    'props' => ['content' => $inner],
                ]],
            ],
        ]];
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

    private function firstDescendantColor(DOMXPath $xpath, ?DOMElement $root, string $prefix): ?string
    {
        if (! $root) {
            return null;
        }

        foreach ($xpath->query('.//*[@class]', $root) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $color = $this->colorFromClasses($this->classTokens($node), $prefix);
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
