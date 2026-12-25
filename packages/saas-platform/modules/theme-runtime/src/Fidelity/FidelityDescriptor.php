<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Fidelity;

/**
 * Generic descriptor for full-fidelity quick-edit.
 *
 * This is the shared data contract used by inspectors/editors/controllers:
 * - css vars (including color detection)
 * - links/text bindings
 * - slot/binding overrides (generic extension point)
 */
final class FidelityDescriptor
{
    /**
     * @param array<string,mixed> $props
     * @return array{
     *   render_mode:string,
     *   is_full_fidelity:bool,
     *   css_vars:array<int,array{name:string,value:string,is_color:bool}>,
     *   links:array<int,array{index:int,text:string,href:string,selector?:string}>,
     *   texts:array<int,array{index:int,text:string,tag?:string,selector?:string}>,
     *   slots:array<int,array<string,mixed>>
     * }
     */
    public static function fromProps(array $props): array
    {
        $mode = (string) ($props['custom_render_mode'] ?? 'canonical');
        $vars = self::cssVars($props);
        return [
            'render_mode' => $mode,
            'is_full_fidelity' => $mode === 'full_fidelity',
            'css_vars' => $vars,
            'links' => self::links($props),
            'texts' => self::texts($props),
            'slots' => self::slots($props),
        ];
    }

    /**
     * Normalize legacy and current full-fidelity props to the shared descriptor shape.
     * Non-full-fidelity props are returned unchanged.
     *
     * @param array<string,mixed> $props
     * @return array<string,mixed>
     */
    public static function normalizeProps(array $props): array
    {
        if (($props['custom_render_mode'] ?? null) !== 'full_fidelity') {
            return $props;
        }

        $props['custom_css_vars'] = self::cssVars($props);
        $props['custom_links'] = self::links($props);
        $props['custom_texts'] = self::texts($props);
        $props['custom_slots'] = self::slots($props);

        return $props;
    }

    /**
     * @param array<string,mixed> $props
     * @return array<int,array{name:string,value:string,is_color:bool}>
     */
    public static function cssVars(array $props): array
    {
        $existing = is_array($props['custom_css_vars'] ?? null) ? $props['custom_css_vars'] : [];
        $byName = [];

        $push = static function (string $name, string $value, bool $isColor) use (&$byName): void {
            $name = trim($name);
            $value = trim($value);
            if ($name === '' || $value === '' || ! str_starts_with($name, '--')) {
                return;
            }
            if (! isset($byName[$name])) {
                $byName[$name] = ['name' => $name, 'value' => $value, 'is_color' => $isColor];
                return;
            }
            // Prefer explicit color-marked value; keep latest value for same name.
            $byName[$name]['value'] = $value;
            if ($isColor) {
                $byName[$name]['is_color'] = true;
            }
        };

        if (is_string($props['custom_css'] ?? null) && trim((string) $props['custom_css']) !== '') {
            $css = (string) $props['custom_css'];
            if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+);/', $css, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $name = $match[1] ?? '';
                    $value = $match[2] ?? '';
                    $push($name, $value, self::isColorValue($value));
                    if (count($byName) >= 120) {
                        break;
                    }
                }
            }
        }

        foreach ($existing as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = (string) ($item['name'] ?? '');
            $value = (string) ($item['value'] ?? '');
            $isColor = ! empty($item['is_color']) || self::isColorValue($value);
            $push($name, $value, $isColor);
        }

        return array_values($byName);
    }

    /** @param array<string,mixed> $props @return array<int,array{index:int,text:string,href:string,selector?:string}> */
    public static function links(array $props): array
    {
        $raw = is_array($props['custom_links'] ?? null) ? $props['custom_links'] : [];
        $out = [];
        foreach (array_values($raw) as $i => $item) {
            if (! is_array($item)) {
                continue;
            }
            $row = [
                'index' => isset($item['index']) ? (int) $item['index'] : $i,
                'text' => trim((string) ($item['text'] ?? $item['label'] ?? '')),
                'href' => trim((string) ($item['href'] ?? $item['url'] ?? '#')),
            ];
            if (isset($item['selector']) && is_string($item['selector']) && trim($item['selector']) !== '') {
                $row['selector'] = trim($item['selector']);
            }
            $out[] = $row;
        }
        return $out;
    }

    /** @param array<string,mixed> $props @return array<int,array{index:int,text:string,tag?:string,selector?:string}> */
    public static function texts(array $props): array
    {
        $raw = is_array($props['custom_texts'] ?? null) ? $props['custom_texts'] : [];
        $out = [];
        foreach (array_values($raw) as $i => $item) {
            if (! is_array($item)) {
                continue;
            }
            $row = [
                'index' => isset($item['index']) ? (int) $item['index'] : $i,
                'text' => trim((string) ($item['text'] ?? $item['value'] ?? '')),
            ];
            if (isset($item['tag']) && is_string($item['tag']) && trim($item['tag']) !== '') {
                $row['tag'] = trim($item['tag']);
            }
            if (isset($item['selector']) && is_string($item['selector']) && trim($item['selector']) !== '') {
                $row['selector'] = trim($item['selector']);
            }
            $out[] = $row;
        }
        return $out;
    }

    /** @param array<string,mixed> $props @return array<int,array<string,mixed>> */
    public static function slots(array $props): array
    {
        $raw = is_array($props['custom_slots'] ?? null) ? $props['custom_slots'] : [];
        $out = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $out[] = $item;
            }
        }
        return $out;
    }

    public static function isColorValue(string $value): bool
    {
        $v = trim($value);
        if ($v === '') {
            return false;
        }
        return (bool) preg_match('/^(?:#[0-9a-f]{3,8}|rgba?\(|hsla?\(|hwb\(|oklch\(|oklab\(|lab\(|lch\(|color-mix\(|var\(|transparent|currentColor)/i', $v);
    }
}
