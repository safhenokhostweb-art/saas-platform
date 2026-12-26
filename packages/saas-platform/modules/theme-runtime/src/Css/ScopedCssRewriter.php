<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Css;

/**
 * Region-scoped CSS rewriter extracted from HeaderCustomCss (Phase 1).
 *
 * The HTML/Tailwind importer stores authored styles as text on a block's
 * `custom_css` prop. This rewriter turns that text into one `<style>` tag
 * whose every selector is scoped under the block's own root id, so a
 * converted asset can never restyle another block or the page shell:
 *
 *  - page-level selectors (html, body, :root) are dropped/re-rooted,
 *  - @import, javascript:, expression(), behavior, -moz-binding, <style>
 *    and NUL bytes are removed,
 *  - @media/@supports/@layer/@container recurse, keyframe names are
 *    namespaced per asset so @keyframes declarations cannot collide,
 *  - @font-face is dropped (remote font sources are not trusted from
 *    imported markup; the site's own font stack is inherited instead).
 *
 * HeaderCustomCss remains the backward-compatible facade for headers; the
 * mobile bottom bar reuses the same primitive with its own attributes and
 * self-class rewriting rules.
 */
final class ScopedCssRewriter
{
    private const MAX_LENGTH = 200000;

    /** Build the marker attribute written on the emitted `<style>` tag. */
    public static function rootAttr(string $rootId, string $attribute = 'data-tb-hdr-css'): string
    {
        return $attribute . '="' . $rootId . '"';
    }

    /** Scoped header `<style>` tag (canonical header contract). */
    public static function render(string $rootId, mixed $css): string
    {
        return self::renderScoped(
            $rootId,
            $css,
            self::rootAttr($rootId),
            '--tb-hdr-custom-css:1;',
            'tb-hdr-' . $rootId . '-'
        );
    }

    /** Scoped mobile-bottom-bar `<style>` tag isolated to `#barId`. */
    public static function renderForMobileBottomBar(string $barId, mixed $css): string
    {
        return self::renderScoped(
            $barId,
            $css,
            self::rootAttr($barId, 'data-tb-mbb-css'),
            '--tb-mbb-custom-css:1;',
            'tb-mbb-' . $barId . '-',
            ['nav.tb-mobile-bottom-bar', '.tb-mobile-bottom-bar']
        );
    }

    /**
     * Generic scoped style renderer used by any region.
     *
     * @param  list<string>  $selfClasses
     */
    public static function renderScoped(
        string $rootId,
        mixed $css,
        string $attr,
        string $flagDeclaration,
        string $keyframePrefix,
        array $selfClasses = []
    ): string {
        if (! is_string($css) || trim($css) === '') {
            return '';
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $rootId) !== 1) {
            return '';
        }
        $clean = self::sanitize($css);
        if ($clean === '') {
            return '';
        }
        $clean = self::namespaceKeyframes($clean, $keyframePrefix);
        $scoped = self::scope($clean, '#' . $rootId, $selfClasses);
        if (trim($scoped) === '') {
            return '';
        }

        return '<style ' . $attr . '>#' . $rootId . '{' . $flagDeclaration . '}' . $scoped . '</style>';
    }

    /** Rewrite authored CSS to a scoped body string (no `<style>` wrapper). */
    public static function rewrite(string $css, string $rootId, array $selfClasses = [], string $keyframePrefix = ''): string
    {
        if (trim($css) === '' || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $rootId) !== 1) {
            return '';
        }
        $clean = self::sanitize($css);
        if ($clean === '') {
            return '';
        }
        if ($keyframePrefix !== '') {
            $clean = self::namespaceKeyframes($clean, $keyframePrefix);
        }

        return self::scope($clean, '#' . $rootId, $selfClasses);
    }

    public static function sanitize(string $css): string
    {
        $css = substr($css, 0, self::MAX_LENGTH);
        $css = (string) preg_replace('/\/\*.*?\*\//s', '', $css);
        $css = (string) preg_replace('/@import[^;]*;?/i', '', $css);
        $css = (string) preg_replace('/@charset[^;]*;?/i', '', $css);
        $css = (string) preg_replace('/expression\s*\(/i', '', $css);
        $css = (string) preg_replace('/javascript\s*:/i', '', $css);
        $css = (string) preg_replace('/-moz-binding\s*:/i', '', $css);
        $css = (string) preg_replace('/\bbehavior\s*:/i', '', $css);
        $css = str_ireplace(['</style', '<style', '<!--', '-->'], '', $css);
        $css = str_replace("\0", '', $css);

        return trim($css);
    }

    /** Prefix every @keyframes name and its animation references with the given prefix. */
    public static function namespaceKeyframes(string $css, string $prefix): string
    {
        if (preg_match_all('/@(?:-webkit-)?keyframes\s+([A-Za-z_][\w-]*)/i', $css, $m) === 0) {
            return $css;
        }
        $names = array_values(array_unique($m[1]));
        foreach ($names as $name) {
            $css = (string) preg_replace('/@((?:-webkit-)?keyframes\s+)' . preg_quote($name, '/') . '\b/', '@$1' . $prefix . $name, $css);
        }
        $css = (string) preg_replace_callback(
            '/(animation(?:-name)?\s*:\s*)([^;{}]+)/i',
            static function (array $match) use ($names, $prefix): string {
                $value = (string) preg_replace_callback(
                    '/\b(' . implode('|', array_map(static fn (string $n): string => preg_quote($n, '/'), $names)) . ')\b/',
                    static fn (array $hit): string => $prefix . $hit[1],
                    $match[2]
                );

                return $match[1] . $value;
            },
            $css
        );

        return $css;
    }

    /**
     * @param  list<string>  $selfClasses
     */
    public static function scope(string $css, string $scope, array $selfClasses = []): string
    {
        $out = '';
        $i = 0;
        $length = strlen($css);
        while ($i < $length) {
            $brace = strpos($css, '{', $i);
            if ($brace === false) {
                break;
            }
            $semicolon = strpos($css, ';', $i);
            if ($semicolon !== false && $semicolon < $brace) {
                // A stray statement (@charset/@import survived sanitising).
                $i = $semicolon + 1;
                continue;
            }
            $prelude = trim(substr($css, $i, $brace - $i));
            $depth = 1;
            $j = $brace + 1;
            while ($j < $length && $depth > 0) {
                if ($css[$j] === '{') {
                    $depth++;
                } elseif ($css[$j] === '}') {
                    $depth--;
                }
                $j++;
            }
            $body = substr($css, $brace + 1, $j - $brace - 2);
            $i = $j;
            if ($prelude === '') {
                continue;
            }
            if ($prelude[0] === '@') {
                $name = strtolower((string) strtok(substr($prelude, 1), " \t\r\n("));
                if ($name === 'theme') {
                    $out .= $scope . '{' . $body . '}';
                } elseif (in_array($name, ['media', 'supports', 'layer', 'container', 'scope'], true)) {
                    $out .= $prelude . '{' . self::scope($body, $scope, $selfClasses) . '}';
                } elseif ($name === 'keyframes' || $name === '-webkit-keyframes' || $name === 'page') {
                    $out .= $prelude . '{' . $body . '}';
                }
                continue;
            }
            $selectors = [];
            foreach (self::splitSelectors($prelude) as $selector) {
                $mapped = self::scopeSelector(trim($selector), $scope, $selfClasses);
                if ($mapped !== null) {
                    $selectors[] = $mapped;
                }
            }
            if ($selectors === []) {
                continue;
            }
            $out .= implode(',', $selectors) . '{' . $body . '}';
        }

        return $out;
    }

    /**
     * One selector, scoped under #root, or null when it targets the page shell.
     *
     * @param  list<string>  $selfClasses
     */
    public static function scopeSelector(string $selector, string $scope, array $selfClasses = []): ?string
    {
        if ($selector === '' || str_contains($selector, '{') || str_contains($selector, '}')) {
            return null;
        }
        if (preg_match('/^(html|body)([.\[:].*)$/i', $selector, $bm) === 1) {
            $rootTag = strtolower($bm[1]);
            $rest = $bm[2];
            if (preg_match('/^([.\[:][^\s>+~]+)(.*)$/', $rest, $rm) === 1) {
                $qualifier = $rm[1];
                $tail = $rm[2];
                $tailWithSpace = $tail !== '' ? (preg_match('/^[\s>+~]/', $tail) ? $tail : ' ' . $tail) : '';

                return $scope . $rest . ',' . $rootTag . $qualifier . ' ' . $scope . $tailWithSpace;
            }

            return $scope . $rest;
        }
        if (preg_match('/^(?:html|body)\s*(?:>\s*)?(?!body\b)(.+)$/i', $selector, $dm) === 1) {
            return $scope . ' ' . ltrim($dm[1]);
        }
        if (preg_match('/^(html|body)(?![\w-])/i', $selector) === 1) {
            return null;
        }
        if (str_starts_with($selector, ':root')) {
            return $scope . substr($selector, strlen(':root'));
        }
        if (str_contains($selector, ':root')) {
            return null;
        }
        if (preg_match('/^(\[(?:dir|data-theme|data-mode)[^\]]*\])(.*)$/i', $selector, $am) === 1) {
            $attr = $am[1];
            $tail = $am[2];
            $tailWithSpace = $tail !== '' ? (preg_match('/^[\s>+~]/', $tail) ? $tail : ' ' . $tail) : '';

            return $scope . $attr . $tailWithSpace . ',' . $attr . ' ' . $scope . $tailWithSpace;
        }
        foreach ($selfClasses as $selfClass) {
            if ($selfClass !== '' && preg_match('/^' . preg_quote($selfClass, '/') . '(?=$|[\s.:\[>+~])/', $selector) === 1) {
                $prefix = str_starts_with($selfClass, 'nav.') ? 'nav' . $scope : $scope;

                return $prefix . substr($selector, strlen($selfClass));
            }
        }
        // A selector with no element (e.g. * or .class) is scoped as a descendant.
        return $scope . ' ' . $selector;
    }

    /**
     * Split a comma-separated selector list while respecting parentheses and
     * brackets (so `:has(.a, .b)` or `:is(.a, .b)` is never torn apart).
     *
     * @return list<string>
     */
    public static function splitSelectors(string $prelude): array
    {
        $parts = [];
        $current = '';
        $parenDepth = 0;
        $bracketDepth = 0;
        $inQuote = null;
        $len = strlen($prelude);

        for ($i = 0; $i < $len; $i++) {
            $ch = $prelude[$i];
            if ($inQuote !== null) {
                $current .= $ch;
                if ($ch === $inQuote && ($i === 0 || $prelude[$i - 1] !== '\\')) {
                    $inQuote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $inQuote = $ch;
                $current .= $ch;
                continue;
            }
            if ($ch === '(') {
                $parenDepth++;
            } elseif ($ch === ')' && $parenDepth > 0) {
                $parenDepth--;
            } elseif ($ch === '[') {
                $bracketDepth++;
            } elseif ($ch === ']' && $bracketDepth > 0) {
                $bracketDepth--;
            } elseif ($ch === ',' && $parenDepth === 0 && $bracketDepth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $ch;
        }

        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }
}
