<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Canvas;

/**
 * Phase 1/3 region style contract (backward-compatible with Phase 3 apply).
 *
 * Describes the authored region a style catalog belongs to (region part key
 * reported in `meta.part_status`), the canonical block types it can hydrate,
 * the content keys that a style patch must never overwrite, and the catalog
 * that owns `styles()` / `filterPatch()`.
 */
final class RegionStylePolicy
{
    /**
     * @param  list<string>  $blockTypes
     * @param  list<string>  $contentKeys
     * @param  array<string,mixed> $defaults
     */
    public function __construct(
        public readonly string $region,
        public readonly array $blockTypes,
        public readonly array $contentKeys,
        public readonly string $catalogClass,
        public readonly string $defaultStyleKey = 'default',
        public readonly string $applyMode = 'fill',
        public readonly string $renderSkin = 'default',
        public readonly array $defaults = [],
    ) {}

    public function primaryBlockType(): string
    {
        return $this->blockTypes[0] ?? '';
    }

    public function supportsBlockType(string $blockType): bool
    {
        return in_array($blockType, $this->blockTypes, true);
    }

    public function isContentKey(string $key): bool
    {
        return in_array($key, $this->contentKeys, true);
    }

    /** @return list<string> */
    public function editableContentKeys(): array
    {
        return $this->contentKeys;
    }

    /** @return array{region: string, block_types: list<string>, content_keys: list<string>, catalog: string, default_style_key: string, apply_mode: string, render_skin: string, defaults: array<string,mixed>} */
    public function toArray(): array
    {
        return [
            'region' => $this->region,
            'block_types' => $this->blockTypes,
            'content_keys' => $this->contentKeys,
            'catalog' => $this->catalogClass,
            'default_style_key' => $this->defaultStyleKey,
            'apply_mode' => $this->applyMode,
            'render_skin' => $this->renderSkin,
            'defaults' => $this->defaults,
        ];
    }
}
