<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Import;

use SaaSPlatform\ThemeRuntime\Fidelity\FidelityPayload;

/**
 * Versioned, immutable Import IR (Phase 1).
 *
 * The IR is the boundary between HTML/Tailwind extraction and region
 * hydration. It carries:
 *  - `fidelity`: cleaned authored HTML/CSS/JS (never mutated by hydration),
 *  - `nodes`: normalized DOM-free structure tree with semantic roles,
 *  - `bindings`: region-specific extracted values consumed by adapters,
 *  - `tokens`: normalized theme/CSS variables and keyframes,
 *  - `diagnostics`: warnings/notices with stable codes and messages.
 */
final class ImportIr
{
    public const VERSION = 1;

    /**
     * @param  list<ImportNode>  $nodes
     * @param  array<string, mixed>  $structure
     * @param  array<string, mixed>  $bindings
     * @param  array<string, mixed>  $tokens
     * @param  list<ImportDiagnostic>  $diagnostics
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly FidelityPayload $fidelity,
        public readonly array $nodes = [],
        public readonly array $structure = [],
        public readonly array $bindings = [],
        public readonly array $tokens = [],
        public readonly array $diagnostics = [],
        public readonly array $meta = [],
        public readonly int $version = self::VERSION,
    ) {}

    /** @return array<string, mixed> */
    public function structureValue(string $path, mixed $default = null): mixed
    {
        $value = $this->structure;
        foreach (explode('.', $path) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function binding(string $key, mixed $default = null): mixed
    {
        return $this->bindings[$key] ?? $default;
    }

    public function kind(): string
    {
        return (string) ($this->structure['kind'] ?? '');
    }

    public function mode(): string
    {
        return (string) ($this->structure['mode'] ?? 'canonical');
    }

    /** @return list<string> */
    public function warningMessages(): array
    {
        $messages = [];
        foreach ($this->diagnostics as $diagnostic) {
            if ($diagnostic->isWarning() && $diagnostic->message !== '') {
                $messages[] = $diagnostic->message;
            }
        }

        return array_values(array_unique($messages));
    }

    public function withStructure(array $structure): self
    {
        return new self($this->fidelity, $this->nodes, $structure, $this->bindings, $this->tokens, $this->diagnostics, $this->meta, $this->version);
    }

    public function withBindings(array $bindings): self
    {
        return new self($this->fidelity, $this->nodes, $this->structure, $bindings, $this->tokens, $this->diagnostics, $this->meta, $this->version);
    }

    /** @param list<ImportDiagnostic> $diagnostics */
    public function withDiagnostics(array $diagnostics): self
    {
        return new self($this->fidelity, $this->nodes, $this->structure, $this->bindings, $this->tokens, $diagnostics, $this->meta, $this->version);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'fidelity' => $this->fidelity->toArray(),
            'nodes' => array_map(static fn (ImportNode $node): array => $node->toArray(), $this->nodes),
            'structure' => $this->structure,
            'bindings' => $this->bindings,
            'tokens' => $this->tokens,
            'diagnostics' => array_map(static fn (ImportDiagnostic $d): array => $d->toArray(), $this->diagnostics),
            'meta' => $this->meta,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $nodes = [];
        foreach (($data['nodes'] ?? []) as $node) {
            if (is_array($node)) {
                $nodes[] = ImportNode::fromArray($node);
            }
        }
        $diagnostics = [];
        foreach (($data['diagnostics'] ?? []) as $diagnostic) {
            if (is_array($diagnostic)) {
                $diagnostics[] = ImportDiagnostic::fromArray($diagnostic);
            }
        }

        return new self(
            FidelityPayload::fromArray(is_array($data['fidelity'] ?? null) ? $data['fidelity'] : []),
            $nodes,
            is_array($data['structure'] ?? null) ? $data['structure'] : [],
            is_array($data['bindings'] ?? null) ? $data['bindings'] : [],
            is_array($data['tokens'] ?? null) ? $data['tokens'] : [],
            $diagnostics,
            is_array($data['meta'] ?? null) ? $data['meta'] : [],
            (int) ($data['version'] ?? self::VERSION),
        );
    }
}
