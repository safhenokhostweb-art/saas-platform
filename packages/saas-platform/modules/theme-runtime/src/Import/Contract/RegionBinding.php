<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Import\Contract;

/**
 * Result of adapting one authored region into a canonical Canvas block.
 */
final class RegionBinding
{
    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, string>  $partStatus
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $region,
        public readonly string $blockType,
        public readonly array $props,
        public readonly string $blockId,
        public readonly array $partStatus = [],
        public readonly array $warnings = [],
        public readonly array $meta = [],
    ) {}

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, string>  $partStatus
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $meta
     */
    public static function make(
        string $region,
        string $blockType,
        string $blockId,
        array $props,
        array $partStatus = [],
        array $warnings = [],
        array $meta = [],
    ): self {
        return new self($region, $blockType, $props, $blockId, $partStatus, $warnings, $meta);
    }

    /** @return array{id: string, type: string, props: array<string, mixed>} */
    public function toBlock(): array
    {
        return [
            'id' => $this->blockId,
            'type' => $this->blockType,
            'props' => $this->props,
        ];
    }

    public function withProps(array $props): self
    {
        return new self($this->region, $this->blockType, $props, $this->blockId, $this->partStatus, $this->warnings, $this->meta);
    }

    public function withPartStatus(array $partStatus): self
    {
        return new self($this->region, $this->blockType, $this->props, $this->blockId, $partStatus, $this->warnings, $this->meta);
    }

    public function withWarnings(array $warnings): self
    {
        return new self($this->region, $this->blockType, $this->props, $this->blockId, $this->partStatus, array_values($warnings), $this->meta);
    }
}
