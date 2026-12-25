<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Render;

use SaaSPlatform\ThemeRuntime\BlockRenderer;

final class FooterRegionRenderer implements RegionRendererInterface
{
    public function supports(string $type, array $props = []): bool
    {
        return $type === 'nav_footer';
    }

    public function render(BlockRenderer $host, string $type, array $props, string $inner, string $id): string
    {
        return $host->renderNavFooterRegion($props, $inner, $id);
    }
}
