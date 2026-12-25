<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Render;

use SaaSPlatform\ThemeRuntime\BlockRenderer;

interface RegionRendererInterface
{
    /** @param array<string,mixed> $props */
    public function supports(string $type, array $props = []): bool;

    /** @param array<string,mixed> $props */
    public function render(BlockRenderer $host, string $type, array $props, string $inner, string $id): string;
}
