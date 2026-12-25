<?php

namespace App\Services\AssetProvisioning;

use Illuminate\Support\Str;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;
use SaaSPlatform\ThemeRuntime\Import\ImportIr;

/**
 * Maps the Import IR fidelity payload and normalized bindings onto canonical
 * Canvas props and metadata (Phase 1).
 *
 * The mapper is deliberately DOM-free: authored HTML/CSS/JS come from the
 * immutable FidelityPayload, and extracted variables/links/texts come from
 * the IR bindings/tokens prepared by HtmlToIrExtractor.
 */
class FidelityPayloadMapper
{
    /**
     * Props that put a block into full-fidelity render mode.
     *
     * @return array<string, mixed>
     */
    public function fullFidelityProps(ImportIr $ir): array
    {
        $fidelity = is_array($ir->bindings['fidelity'] ?? null) ? $ir->bindings['fidelity'] : [];
        $payload = $ir->fidelity;

        return [
            'custom_render_mode' => 'full_fidelity',
            'custom_html' => (string) ($fidelity['sanitized_html'] ?? $payload->sanitizedHtml()),
            'custom_css' => (string) ($fidelity['sanitized_css'] ?? $payload->sanitizedCss()),
            'custom_js' => (string) ($fidelity['sanitized_js'] ?? $payload->sanitizedJs()),
            'custom_css_vars' => is_array($fidelity['css_vars'] ?? null) ? $fidelity['css_vars'] : ($ir->tokens['css_vars'] ?? []),
            'custom_links' => is_array($fidelity['links'] ?? null) ? $fidelity['links'] : [],
            'custom_texts' => is_array($fidelity['texts'] ?? null) ? $fidelity['texts'] : [],
        ];
    }

    public function direction(ImportIr $ir, ImportContext $context): string
    {
        $rawDir = strtolower(trim((string) $context->option('direction', '')));

        return in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : 'rtl';
    }

    public function suggestedTitle(ImportIr $ir): string
    {
        $fidelity = is_array($ir->bindings['fidelity'] ?? null) ? $ir->bindings['fidelity'] : [];

        return (string) ($fidelity['suggested_title'] ?? '');
    }

    /**
     * Full-fidelity meta (without part_status, which the facade derives from
     * the region binding).
     *
     * @return array<string, mixed>
     */
    public function fullFidelityMeta(ImportIr $ir): array
    {
        $fidelity = is_array($ir->bindings['fidelity'] ?? null) ? $ir->bindings['fidelity'] : [];
        $cssVars = is_array($fidelity['css_vars'] ?? null) ? $fidelity['css_vars'] : [];
        $links = is_array($fidelity['links'] ?? null) ? $fidelity['links'] : [];
        $texts = is_array($fidelity['texts'] ?? null) ? $fidelity['texts'] : [];
        $title = $this->suggestedTitle($ir);

        return [
            'source' => 'html',
            'full_fidelity' => true,
            'detected_kind' => (string) ($ir->structure['detected_kind'] ?? ''),
            'resolved_kind' => (string) ($ir->structure['kind'] ?? ''),
            'title' => $title,
            'suggested_slug' => $title !== '' ? Str::slug($title) : '',
            'theme_tokens' => count($cssVars),
            'custom_css_vars' => $cssVars,
            'custom_links' => $links,
            'custom_texts' => $texts,
            'has_custom_css' => (bool) ($fidelity['has_custom_css'] ?? $ir->fidelity->hasCss()),
            'has_custom_js' => (bool) ($fidelity['has_custom_js'] ?? $ir->fidelity->hasJs()),
        ];
    }

    /**
     * Canonical-mode meta (without part_status).
     *
     * @return array<string, mixed>
     */
    public function canonicalMeta(ImportIr $ir): array
    {
        $themeTokens = is_array($ir->tokens['theme_tokens'] ?? null) ? $ir->tokens['theme_tokens'] : [];
        $colors = is_array($themeTokens['colors'] ?? null) ? $themeTokens['colors'] : [];
        $fonts = is_array($themeTokens['fonts'] ?? null) ? $themeTokens['fonts'] : [];
        $keyframes = is_array($ir->tokens['keyframes'] ?? null) ? $ir->tokens['keyframes'] : [];

        return [
            'source' => 'html',
            'detected_kind' => (string) ($ir->structure['detected_kind'] ?? ''),
            'resolved_kind' => (string) ($ir->structure['kind'] ?? ''),
            'features' => is_array($ir->structure['features'] ?? null) ? $ir->structure['features'] : [],
            'theme_tokens' => count($colors) + count($fonts),
            'keyframes' => count($keyframes),
            'has_custom_css' => (string) ($ir->structure['prepared_css'] ?? '') !== '',
        ];
    }
}
