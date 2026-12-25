<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Import\Contract;

use SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy;

/**
 * Immutable per-import request context handed to region adapters.
 */
final class ImportContext
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $detectedKind = '',
        public readonly string $importTarget = 'both',
        public readonly string $mode = FidelityModePolicy::MODE_CANONICAL,
        public readonly array $raw = [],
    ) {}

    public function isFullFidelity(): bool
    {
        return $this->mode === FidelityModePolicy::MODE_FULL_FIDELITY;
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->raw[$key] ?? $default;
    }
}
