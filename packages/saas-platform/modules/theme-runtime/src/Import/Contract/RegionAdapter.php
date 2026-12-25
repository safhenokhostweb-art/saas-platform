<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Import\Contract;

use SaaSPlatform\ThemeRuntime\Import\ImportIr;

/**
 * Contract implemented by every region adapter (Phase 1).
 *
 * An adapter owns one authored region (header/top_header, footer, section):
 * it accepts the versioned Import IR plus request context and returns a
 * RegionBinding with canonical block id, type, hydrated props, part status
 * and metadata. Adapters never mutate the IR or its fidelity payload.
 */
interface RegionAdapter
{
    /** Logical authored kind matched by the registry (header|footer|section). */
    public function kind(): string;

    /** Region/part key reported in `meta.part_status` (top_header|footer|section). */
    public function region(): string;

    public function supportsKind(string $kind): bool;

    public function adapt(ImportIr $ir, ImportContext $context): RegionBinding;
}
