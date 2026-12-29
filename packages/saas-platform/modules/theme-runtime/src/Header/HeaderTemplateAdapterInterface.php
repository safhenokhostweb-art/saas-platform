<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

/**
 * Contract for future Header Style Template Adapters.
 *
 * Every adapter consumes a read-only HeaderViewModel produced by the Base Engine
 * and Configuration Resolver, preserves all public Base capabilities, and emits
 * accessible, RTL-first markup with shared action/inspector contracts.
 */
interface HeaderTemplateAdapterInterface
{
    /**
     * Render the header HTML from the resolved, read-only ViewModel.
     */
    public function render(HeaderViewModel $viewModel): string;

    /**
     * Return the list of public Base Header capabilities supported by this adapter.
     *
     * @return list<string>
     */
    public function supportedCapabilities(): array;
}
