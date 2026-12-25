<?php

namespace App\Services\AssetProvisioning;

use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;

/**
 * Normalizes header full-fidelity/preset-specific authoring payloads for studio preview/save.
 * Keeps controller free of preset-specific special cases.
 */
final class HeaderFullFidelityNormalizer
{
    /**
     * @param array<string,mixed> $props
     * @return array<string,mixed>
     */
    public function normalize(array $props): array
    {
        $rawSkin = strtolower(trim((string) ($props['_preset_slug'] ?? $props['preset_slug'] ?? $props['header_skin'] ?? '')));
        $isSalimi = in_array($rawSkin, ['header-salimi-mega', 'salimi_mega', 'salimi-mega', 'header_salimi_mega', 'salimi'], true);
        if ($isSalimi) {
            $props = $this->normalizeSalimi($props);
        }

        if (! empty($props['mobile_bottom_bar_enable']) && empty($props['mobile_bottom_bar_items'])) {
            $props['mobile_bottom_bar_items'] = SharedHeaderSchema::defaultMobileBottomBarItems();
        }

        // Ensure descriptor-friendly css vars are present for full-fidelity quick edit.
        if (($props['custom_render_mode'] ?? '') === 'full_fidelity') {
            $props['custom_css_vars'] = \SaaSPlatform\ThemeRuntime\Fidelity\FidelityDescriptor::cssVars($props);
            $props['custom_links'] = \SaaSPlatform\ThemeRuntime\Fidelity\FidelityDescriptor::links($props);
            $props['custom_texts'] = \SaaSPlatform\ThemeRuntime\Fidelity\FidelityDescriptor::texts($props);
        }

        return $props;
    }

    /**
     * @param array<string,mixed> $hdrProps
     * @return array<string,mixed>
     */
    private function normalizeSalimi(array $hdrProps): array
    {
        $merged = array_replace(SharedHeaderSchema::salimiDefaults(), $hdrProps);
        $authoredNavLinks = $hdrProps['nav_links'] ?? null;
        $factoryLinks = SharedHeaderSchema::salimiNavLinks();
        $factoryMega = $factoryLinks[0] ?? [];
        if (! is_array($authoredNavLinks) || $authoredNavLinks === []) {
            $merged['nav_links'] = $factoryLinks;
        } else {
            $megaCount = 0;
            $resultLinks = [];
            foreach ($authoredNavLinks as $authoredLink) {
                if (! is_array($authoredLink)) {
                    continue;
                }
                $megaCols = $authoredLink['mega_columns'] ?? null;
                $hasMega = ! empty($authoredLink['has_mega']) || (is_array($megaCols) && $megaCols !== []);
                if ($hasMega) {
                    $megaCopy = $factoryMega;
                    foreach (['label', 'url', 'icon', '_uid', '_id'] as $scalarKey) {
                        if (array_key_exists($scalarKey, $authoredLink) && is_scalar($authoredLink[$scalarKey])) {
                            $megaCopy[$scalarKey] = $authoredLink[$scalarKey];
                        }
                    }
                    $resultLinks[] = $megaCopy;
                    $megaCount++;
                } else {
                    $resultLinks[] = $authoredLink;
                }
            }
            $merged['nav_links'] = $megaCount === 0 ? $factoryLinks : $resultLinks;
        }
        $merged['header_skin'] = 'header-salimi-mega';
        $merged['_preset_slug'] = 'header-salimi-mega';

        return $merged;
    }
}
