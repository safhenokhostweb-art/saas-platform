<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Render;

use SaaSPlatform\ThemeRuntime\Fidelity\FidelityDescriptor;
use SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine;
use SaaSPlatform\ThemeRuntime\Fidelity\FidelityScriptRunner;

/**
 * Generic full-fidelity region render service.
 *
 * Centralizes descriptor + override + script lifecycle for header/footer/section
 * custom assets so renderer/controllers/views don't duplicate logic.
 */
final class RegionRenderService
{
    public function __construct(
        private readonly FidelityOverrideEngine $overrideEngine = new FidelityOverrideEngine(),
    ) {}

    /**
     * @param array<string,mixed> $props
     * @return array{html:string,css:string,js:string,descriptor:array<string,mixed>}
     */
    public function prepare(string $html, string $css, string $js, array $props): array
    {
        [$html, $css] = $this->overrideEngine->apply($html, $css, $props);
        $descriptor = FidelityDescriptor::fromProps($props + ['custom_html' => $html, 'custom_css' => $css, 'custom_js' => $js]);

        return [
            'html' => $html,
            'css' => $css,
            'js' => $js,
            'descriptor' => $descriptor,
        ];
    }

    /**
     * @param array<string,mixed> $props
     */
    public function descriptor(array $props): array
    {
        return FidelityDescriptor::fromProps($props);
    }

    public function renderScript(string $rootId, string $customJs, bool $emitBootstrap): string
    {
        $customJs = trim($customJs);
        if ($customJs === '') {
            return '';
        }

        return FidelityScriptRunner::render($rootId, $customJs, $emitBootstrap);
    }
}
