<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Import\Contract;

use SaaSPlatform\ThemeRuntime\Import\ImportIr;
use SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic;

/**
 * Registry of region adapters keyed by authored kind. Later phases can add
 * adapters (slider, button_list, ...) without touching the import facade.
 */
final class RegionRegistry
{
    /** @var array<string, RegionAdapter> */
    private array $adapters = [];

    /** @param iterable<RegionAdapter> $adapters */
    public function __construct(iterable $adapters = [])
    {
        foreach ($adapters as $adapter) {
            $this->register($adapter);
        }
    }

    public function register(RegionAdapter $adapter): void
    {
        $this->adapters[$adapter->kind()] = $adapter;
    }

    public function forKind(string $kind): ?RegionAdapter
    {
        $normalized = match ($kind) {
            'nav_header' => 'header',
            'nav_footer' => 'footer',
            'section_base' => 'section',
            default => $kind,
        };
        $adapter = $this->adapters[$normalized] ?? $this->adapters[$kind] ?? null;

        return $adapter instanceof RegionAdapter && $adapter->supportsKind($normalized) ? $adapter : null;
    }

    public function has(string $kind): bool
    {
        return $this->forKind($kind) !== null;
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_keys($this->adapters);
    }

    /** @return array<string, RegionAdapter> */
    public function all(): array
    {
        return $this->adapters;
    }

    public function adapt(ImportIr $ir, ImportContext $context): ?RegionBinding
    {
        $adapter = $this->forKind($context->kind);
        if ($adapter === null) {
            return null;
        }

        return $adapter->adapt($ir, $context);
    }

    /**
     * Registry diagnostic used when a kind has no region adapter yet.
     */
    public static function unsupportedDiagnostic(string $kind): ImportDiagnostic
    {
        return ImportDiagnostic::info(
            'import.unsupported_region',
            'No region adapter registered for kind "' . $kind . '"; using generic import path.',
            ['kind' => $kind],
        );
    }
}
