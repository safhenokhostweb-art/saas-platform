<?php

namespace App\Services\AssetProvisioning;

use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionAdapter;
use SaaSPlatform\ThemeRuntime\Import\Contract\RegionBinding;
use SaaSPlatform\ThemeRuntime\Import\ImportIr;

/**
 * Hydrates the canonical footer from Import IR bindings, in canonical and
 * full-fidelity modes alike (Phase 1).
 */
class FooterRegionAdapter implements RegionAdapter
{
    public function __construct(
        private readonly FidelityPayloadMapper $mapper = new FidelityPayloadMapper(),
    ) {}

    public function kind(): string
    {
        return 'footer';
    }

    public function region(): string
    {
        return 'footer';
    }

    public function supportsKind(string $kind): bool
    {
        return in_array($kind, ['footer', 'nav_footer'], true);
    }

    public function adapt(ImportIr $ir, ImportContext $context): RegionBinding
    {
        $binding = is_array($ir->bindings['footer'] ?? null) ? $ir->bindings['footer'] : [];

        return $context->isFullFidelity()
            ? $this->adaptFullFidelity($ir, $context, $binding)
            : $this->adaptCanonical($ir, $context, $binding);
    }

    /** @param array<string, mixed> $binding */
    private function adaptCanonical(ImportIr $ir, ImportContext $context, array $binding): RegionBinding
    {
        $props = $this->canonicalProps($binding);
        $status = array_key_exists('logo_text', $binding) ? 'imported' : 'base_fallback';
        $warnings = is_array($binding['warnings'] ?? null) ? $binding['warnings'] : [];
        $meta = $this->mapper->canonicalMeta($ir);
        $meta['part_status'] = ['footer' => $status];

        return RegionBinding::make(
            $this->region(),
            'nav_footer',
            'ftr_html_' . substr(md5($ir->fidelity->html), 0, 8),
            $props,
            ['footer' => $status],
            $warnings,
            $meta,
        );
    }

    /** @param array<string, mixed> $binding */
    private function adaptFullFidelity(ImportIr $ir, ImportContext $context, array $binding): RegionBinding
    {
        $props = array_replace(BlockRegistry::fullDefaultProps('nav_footer'), $this->canonicalProps($binding));

        $props['direction'] = $this->mapper->direction($ir, $context);
        $fidelityProps = $this->mapper->fullFidelityProps($ir);
        foreach ($fidelityProps as $key => $value) {
            $props[$key] = $value;
        }

        $status = array_key_exists('logo_text', $binding) ? 'imported' : 'base_fallback';
        $blockId = 'custom_' . substr(md5($fidelityProps['custom_html'] . $fidelityProps['custom_css']), 0, 10);
        $meta = $this->mapper->fullFidelityMeta($ir);
        $meta['part_status'] = ['footer' => $status];

        return RegionBinding::make(
            $this->region(),
            'nav_footer',
            $blockId,
            $props,
            ['footer' => $status],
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
        $baseDefaults = BlockRegistry::fullDefaultProps('nav_footer');
        if ($binding === []) {
            return $baseDefaults;
        }

        $newsletter = is_array($binding['newsletter'] ?? null) ? $binding['newsletter'] : [];
        $newsletterEnabled = (bool) ($newsletter['enabled'] ?? false);

        return array_replace($baseDefaults, [
            'direction' => (string) ($binding['direction'] ?? 'rtl'),
            'logo_text' => (string) ($binding['logo_text'] ?? ''),
            'logo_svg' => (string) ($binding['logo_svg'] ?? ''),
            'tagline' => (string) ($binding['tagline'] ?? ''),
            'columns' => is_array($binding['columns'] ?? null) ? $binding['columns'] : [],
            'social_links' => is_array($binding['social_links'] ?? null) ? $binding['social_links'] : [],
            'show_social' => (bool) ($binding['show_social'] ?? false),
            'newsletter_enabled' => $newsletterEnabled,
            'show_newsletter' => $newsletterEnabled,
            'newsletter_title' => (string) ($newsletter['title'] ?? ''),
            'newsletter_placeholder' => (string) ($newsletter['placeholder'] ?? ''),
            'newsletter_button' => (string) ($newsletter['button'] ?? ''),
            'copyright' => (string) ($binding['copyright'] ?? ''),
            'links' => is_array($binding['links'] ?? null) ? $binding['links'] : [],
            'show_brand' => (bool) ($binding['show_brand'] ?? false),
            'show_columns' => (bool) ($binding['show_columns'] ?? false),
            'show_bottom' => (bool) ($binding['show_bottom'] ?? false),
            'layout_columns' => (int) ($binding['layout_columns'] ?? 3),
            'bg_color' => (string) ($binding['bg_color'] ?? '#111827'),
            'text_color' => (string) ($binding['text_color'] ?? '#e5e7eb'),
            'link_color' => (string) ($binding['link_color'] ?? ''),
            'link_hover_color' => (string) ($binding['link_hover_color'] ?? ''),
            'border_top' => (bool) ($binding['border_top'] ?? false),
            'border_top_color' => (string) ($binding['border_top_color'] ?? ''),
            'padding_top' => (int) ($binding['padding_top'] ?? 64),
            'padding_bottom' => (int) ($binding['padding_bottom'] ?? 64),
            'custom_css' => (string) ($binding['custom_css'] ?? ''),
        ]);
    }
}
