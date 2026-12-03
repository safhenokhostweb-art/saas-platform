<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Canvas;

/**
 * Unified host contract for Canvas editor surfaces (SaaS Theme Builder & Tenant Site Editor).
 *
 * Controllers delegate document lifecycle, revision listing, capability flags,
 * and asset scope resolution to a host adapter implementing this contract so
 * both environments speak one canonical protocol.
 */
interface CanvasHostContract
{
    /**
     * Load the canonical Canvas document and editor payload for the given context.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function loadDocument(array $context = []): array;

    /**
     * Persist a Canvas document update.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function saveDocument(array $payload, array $context = []): array;

    /**
     * Publish the current Canvas document.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function publishDocument(array $payload = [], array $context = []): array;

    /**
     * List available revisions for the current document.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    public function listRevisions(array $context = []): array;

    /**
     * Return normalized host capability flags (see CanvasHostCapabilities).
     *
     * @return array<string, bool>
     */
    public function capabilities(): array;

    /**
     * Return asset entitlement / scope metadata for the given context.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function assetScope(array $context = []): array;
}
