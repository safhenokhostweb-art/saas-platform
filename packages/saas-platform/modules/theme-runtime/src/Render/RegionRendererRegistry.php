<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Render;

use SaaSPlatform\ThemeRuntime\BlockRenderer;

final class RegionRendererRegistry
{
    /** @var list<RegionRendererInterface> */
    private array $renderers = [];

    public function register(RegionRendererInterface $renderer): void
    {
        $this->renderers[] = $renderer;
    }

    /** @param array<string,mixed> $props */
    public function render(BlockRenderer $host, string $type, array $props, string $inner, string $id): ?string
    {
        foreach ($this->renderers as $renderer) {
            if ($renderer->supports($type, $props)) {
                return $renderer->render($host, $type, $props, $inner, $id);
            }
        }

        return null;
    }

    public static function defaults(): self
    {
        $registry = new self();
        $registry->register(new HeaderRegionRenderer());
        $registry->register(new FooterRegionRenderer());
        $registry->register(new SectionRegionRenderer());

        return $registry;
    }
}
