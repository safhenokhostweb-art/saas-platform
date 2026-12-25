<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Import;

/**
 * One node of the normalized Import IR structure tree.
 *
 * The tree is a serializable, DOM-free snapshot of the authored markup. Every
 * node keeps its tag, attributes and normalized text together with the
 * semantic role resolved by the RoleRegistry and any slot bindings attached
 * to it. It never carries PHP objects or live DOM references.
 */
final class ImportNode
{
    /**
     * @param  array<string, string>  $attributes
     * @param  list<ImportNode>  $children
     * @param  array<string, mixed>  $bindings
     */
    public function __construct(
        public readonly string $tag,
        public readonly array $attributes = [],
        public readonly string $text = '',
        public readonly array $children = [],
        public readonly string $role = '',
        public readonly array $bindings = [],
    ) {}

    public function attribute(string $name, ?string $default = null): ?string
    {
        return $this->attributes[$name] ?? $default;
    }

    public function hasClass(string $class): bool
    {
        $raw = ' ' . strtolower($this->attributes['class'] ?? '') . ' ';

        return str_contains($raw, ' ' . strtolower($class) . ' ');
    }

    public function is(string $tag): bool
    {
        return strtolower($this->tag) === strtolower($tag);
    }

    /** @return list<ImportNode> */
    public function descendants(): array
    {
        $out = [];
        foreach ($this->children as $child) {
            $out[] = $child;
            foreach ($child->descendants() as $descendant) {
                $out[] = $descendant;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $role */
    public function withRole(string $role, array $bindings = []): self
    {
        return new self($this->tag, $this->attributes, $this->text, $this->children, $role, $bindings);
    }

    /** @param array<string, mixed> $bindings */
    public function withBindings(array $bindings): self
    {
        return new self($this->tag, $this->attributes, $this->text, $this->children, $this->role, $bindings);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'tag' => $this->tag,
            'attributes' => $this->attributes,
            'text' => $this->text,
            'role' => $this->role,
            'bindings' => $this->bindings,
            'children' => array_map(static fn (self $child): array => $child->toArray(), $this->children),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $attributes = [];
        foreach (($data['attributes'] ?? []) as $name => $value) {
            if (is_string($name)) {
                $attributes[$name] = (string) $value;
            }
        }
        $children = [];
        foreach (($data['children'] ?? []) as $child) {
            if (is_array($child)) {
                $children[] = self::fromArray($child);
            }
        }

        return new self(
            (string) ($data['tag'] ?? 'div'),
            $attributes,
            (string) ($data['text'] ?? ''),
            $children,
            (string) ($data['role'] ?? ''),
            is_array($data['bindings'] ?? null) ? $data['bindings'] : [],
        );
    }
}
