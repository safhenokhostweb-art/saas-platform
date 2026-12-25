<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Render;

use SaaSPlatform\ThemeRuntime\BlockRenderer;

final class SectionRegionRenderer implements RegionRendererInterface
{
    public function supports(string $type, array $props = []): bool
    {
        return $type === 'section' || $type === 'section_base';
    }

    public function render(BlockRenderer $host, string $type, array $props, string $inner, string $id): string
    {
        return $host->renderSectionRegion($type, $props, $inner, $id);
    }
}
