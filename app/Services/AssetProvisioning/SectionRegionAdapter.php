<?php

namespace App\Services\AssetProvisioning;

use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionAdapter;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionBinding;
use SaaSPlatform\ThemeRuntime\Import\ImportIr;

/**
 * Hydrates the canonical section from Import IR bindings, in canonical and
 * full-fidelity modes alike (Phase 1).
 */
class SectionRegionAdapter implements RegionAdapter
{
    public function __construct(
        private readonly FidelityPayloadMapper $mapper = new FidelityPayloadMapper(),
    ) {}

    public function kind(): string
    {
        return 'section';
    }

    public function region(): string
    {
        return 'section';
    }

    public function supportsKind(string $kind): bool
    {
        return in_array($kind, ['section', 'section_base'], true);
    }

    public function adapt(ImportIr $ir, ImportContext $context): RegionBinding
    {
        $binding = is_array($ir->bindings['section'] ?? null) ? $ir->bindings['section'] : [];

        return $context->isFullFidelity()
            ? $this->adaptFullFidelity($ir, $context, $binding)
            : $this->adaptCanonical($ir, $context, $binding);
    }

    /** @param array<string, mixed> $binding */
    private function adaptCanonical(ImportIr $ir, ImportContext $context, array $binding): RegionBinding
    {
        $props = $this->canonicalProps($binding);
        $status = array_key_exists('blocks', $binding) ? 'imported' : 'base_fallback';
        $meta = $this->mapper->canonicalMeta($ir);
        $meta['part_status'] = ['section' => $status];

        return RegionBinding::make(
            $this->region(),
            'section',
            'sec_html_' . substr(md5($ir->fidelity->html), 0, 8),
            $props,
            ['section' => $status],
            is_array($binding['warnings'] ?? null) ? $binding['warnings'] : [],
            $meta,
        );
    }

    /** @param array<string, mixed> $binding */
    private function adaptFullFidelity(ImportIr $ir, ImportContext $context, array $binding): RegionBinding
    {
        $props = array_replace(BlockRegistry::fullDefaultProps('section'), $this->canonicalProps($binding));

        $props['direction'] = $this->mapper->direction($ir, $context);
        $fidelityProps = $this->mapper->fullFidelityProps($ir);
        foreach ($fidelityProps as $key => $value) {
            $props[$key] = $value;
        }

        $status = array_key_exists('blocks', $binding) ? 'imported' : 'base_fallback';
        $blockId = 'custom_' . substr(md5($fidelityProps['custom_html'] . $fidelityProps['custom_css']), 0, 10);
        $meta = $this->mapper->fullFidelityMeta($ir);
        $meta['part_status'] = ['section' => $status];

        return RegionBinding::make(
            $this->region(),
            'section',
            $blockId,
            $props,
            ['section' => $status],
            [],
            $meta,
        );
    }

    /**
     * @param  array<string, mixed>  $binding
     * @return array<string, mixed>
     */
    private function canonicalProps(array $binding): array
    {
        $baseDefaults = BlockRegistry::fullDefaultProps('section');
        if ($binding === []) {
            return $baseDefaults;
        }

        return array_replace($baseDefaults, [
            'padding' => (string) ($binding['padding'] ?? 'md'),
            'background' => (string) ($binding['background'] ?? 'transparent'),
            'container' => (bool) ($binding['container'] ?? false),
            'direction' => (string) ($binding['direction'] ?? 'rtl'),
            'custom_css' => (string) ($binding['custom_css'] ?? ''),
            'blocks' => is_array($binding['blocks'] ?? null) ? $binding['blocks'] : [],
        ]);
    }
}
