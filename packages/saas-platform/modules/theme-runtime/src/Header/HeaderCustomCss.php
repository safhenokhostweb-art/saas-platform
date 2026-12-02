<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

/**
 * ADR-091 skin-scoped isolation for an imported header's own CSS.
 *
 * The HTML/Tailwind importer never drops authored styles: it stores the
 * stylesheet on the header's `custom_css` prop. This class turns that text
 * into one `<style data-tb-hdr-css="#id">` whose every selector is scoped to
 * the header's own root, so a converted header can never restyle another
 * header, block or the page shell:
 *
 *  - page-level selectors (html, body, :root) are dropped/re-rooted,
 *  - @import, javascript:, expression(), behavior, -moz-binding, <style>
 *    and NUL bytes are removed,
 *  - @media/@supports/@layer/@container recurse, keyframe names are
 *    namespaced per header so @keyframes declarations cannot collide,
 *  - @font-face is dropped (remote font sources are not trusted from
 *    imported markup; the site's own font stack is inherited instead).
 *
 * A header without custom CSS emits nothing; the renderer never prints an
 * empty style tag.
 */
final class HeaderCustomCss
{
    private const MAX_LENGTH = 200000;

    /** Attribute value the renderer tags the emitted style with. */
    public static function rootAttr(string $rootId): string
    {
        return 'data-tb-hdr-css="' . $rootId . '"';
    }

    /**
     * The scoped <style> tag, or '' when the prop is empty or unsafe.
     */
    public static function render(string $rootId, mixed $css): string
    {
        if (!is_string($css) || trim($css) === '') {
            return '';
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $rootId) !== 1) {
            return '';
        }
        $clean = self::sanitize($css);
        if ($clean === '') {
            return '';
        }
        $clean = self::namespaceKeyframes($clean, $rootId);
        $scoped = self::scope($clean, '#' . $rootId);
        if (trim($scoped) === '') {
            return '';
        }
        return '<style ' . self::rootAttr($rootId) . '>#' . $rootId . '{--tb-hdr-custom-css:1;}' . $scoped . '</style>';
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

    /** Prefix every @keyframes name and its animation references with the root id. */
    private static function namespaceKeyframes(string $css, string $rootId): string
    {
        if (preg_match_all('/@(?:-webkit-)?keyframes\s+([A-Za-z_][\w-]*)/i', $css, $m) === 0) {
            return $css;
        }
        $prefix = 'tb-hdr-' . $rootId . '-';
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

    private static function scope(string $css, string $scope): string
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
                $name = strtolower((string) strtok(substr($prelude, 1), ' '));
                if ($name === 'theme') {
                    $out .= $scope . '{' . $body . '}';
                } elseif (in_array($name, ['media', 'supports', 'layer', 'container', 'scope'], true)) {
                    $out .= $prelude . '{' . self::scope($body, $scope) . '}';
                } elseif ($name === 'keyframes' || $name === '-webkit-keyframes' || $name === 'page') {
                    $out .= $prelude . '{' . $body . '}';
                }
                continue;
            }
            $selectors = [];
            foreach (explode(',', $prelude) as $selector) {
                $mapped = self::scopeSelector(trim($selector), $scope);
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

    /** One selector, scoped under #root, or null when it targets the page shell. */
    private static function scopeSelector(string $selector, string $scope): ?string
    {
        if ($selector === '' || str_contains($selector, '{') || str_contains($selector, '}')) {
            return null;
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
        // A selector with no element (e.g. * or .class) is scoped as a descendant.
        return $scope . ' ' . $selector;
    }
}
