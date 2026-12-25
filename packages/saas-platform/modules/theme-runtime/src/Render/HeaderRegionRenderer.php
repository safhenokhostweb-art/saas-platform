<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Render;

use SaaSPlatform\ThemeRuntime\BlockRenderer;

final class HeaderRegionRenderer implements RegionRendererInterface
{
    public function supports(string $type, array $props = []): bool
    {
        return $type === 'nav_header';
    }

    public function render(BlockRenderer $host, string $type, array $props, string $inner, string $id): string
    {
        // Brand-specific header branches (Salimi, Sanobar, Corporate, Storefront, Curved/default)
        // remain implemented in BlockRenderer for output parity; this class owns region dispatch.
        return $host->renderNavHeader($props, $inner, $id);
    }
}
