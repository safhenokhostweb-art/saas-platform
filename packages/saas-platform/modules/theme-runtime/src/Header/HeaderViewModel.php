<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

/**
 * Immutable, render-time ViewModel for Header rendering.
 *
 * Wraps the normalized output of HeaderDataResolver::resolve() together with
 * the resolved style metadata and configuration ownership map. This class is
 * strictly a render-time projection and MUST NOT be used as a persistence model.
 */
final class HeaderViewModel
{
    /**
     * @param  array<string, mixed>  $data  Normalized output from HeaderDataResolver::resolve()
     * @param  array<string, mixed>  $resolvedProps
     * @param  list<string>  $cssAssets
     * @param  array<string, mixed>  $responsiveRules
     * @param  array<string, mixed>  $previewConfig
     * @param  array<string, string>  $ownership
     * @param  array<string, mixed>  $runtimeContext  Trusted host/runtime context (never persisted as customer content)
     */
    public function __construct(
        public readonly string $styleId,
        public readonly string $baseType,
        public readonly string $baseVersion,
        public readonly array $data,
        public readonly array $resolvedProps,
        public readonly array $cssAssets = [],
        public readonly ?string $jsAdapter = null,
        public readonly array $responsiveRules = [],
        public readonly array $previewConfig = [],
        public readonly array $ownership = [],
        public readonly array $runtimeContext = [],
    ) {}

    /** @return array<string, mixed> */
    public function runtimeContext(): array
    {
        return $this->runtimeContext;
    }

    public function runtime(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->runtimeContext) ? $this->runtimeContext[$key] : $default;
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->data;
    }

    /** @return array<string, mixed> */
    public function brand(): array
    {
        return is_array($this->data['brand'] ?? null) ? $this->data['brand'] : [];
    }

    /** @return array<string, mixed> */
    public function topbar(): array
    {
        return is_array($this->data['topbar'] ?? null) ? $this->data['topbar'] : [];
    }

    /** @return array<string, mixed> */
    public function navigation(): array
    {
        return is_array($this->data['navigation'] ?? null) ? $this->data['navigation'] : [];
    }

    /** @return array<string, mixed> */
    public function actions(): array
    {
        return is_array($this->data['actions'] ?? null) ? $this->data['actions'] : [];
    }

    public function prop(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->resolvedProps) ? $this->resolvedProps[$key] : $default;
    }
}
