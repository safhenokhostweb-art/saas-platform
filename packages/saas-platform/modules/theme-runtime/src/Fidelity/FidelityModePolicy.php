<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Fidelity;

/**
 * Single source of truth for the full-fidelity render decision (Phase 1).
 *
 * Rules:
 *  - canonical vs full_fidelity is an explicit `custom_render_mode` (or the
 *    legacy `full_fidelity` request flag on import payloads);
 *  - the built-in corporate_v1 skin is always rendered through its native
 *    canonical renderer, regardless of the requested mode;
 *  - a full-fidelity block needs non-empty custom_html to actually render.
 */
final class FidelityModePolicy
{
    public const MODE_CANONICAL = 'canonical';
    public const MODE_FULL_FIDELITY = 'full_fidelity';

    /** Skins whose renderer is always canonical (exception list). */
    public const CANONICAL_ONLY_SKINS = ['corporate_v1'];

    public static function normalizeMode(mixed $mode): string
    {
        if (! is_string($mode)) {
            return self::MODE_CANONICAL;
        }
        $normalized = strtolower(trim($mode));

        return in_array($normalized, [self::MODE_CANONICAL, self::MODE_FULL_FIDELITY], true)
            ? $normalized
            : self::MODE_CANONICAL;
    }

    public static function isCanonicalOnlySkin(?string $skin): bool
    {
        if ($skin === null) {
            return false;
        }
        $normalized = strtolower(trim($skin));
        if ($normalized === '') {
            return false;
        }
        // Accept the catalog slug/aliases of the corporate skin as well.
        if (in_array($normalized, ['header-corporate-v1', 'corporate', 'corporate-v1'], true)) {
            return true;
        }

        return in_array($normalized, self::CANONICAL_ONLY_SKINS, true);
    }

    /**
     * Mode requested by an import payload before resolving the region skin.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function requestedImportMode(array $raw): string
    {
        if (! empty($raw['full_fidelity']) || ($raw['custom_render_mode'] ?? '') === self::MODE_FULL_FIDELITY) {
            return self::MODE_FULL_FIDELITY;
        }

        return self::normalizeMode($raw['custom_render_mode'] ?? self::MODE_CANONICAL);
    }

    /**
     * Resolve the effective import mode, honoring the corporate_v1 exception.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function resolveImportMode(array $raw, ?string $skin = null): string
    {
        if (self::isCanonicalOnlySkin($skin)) {
            return self::MODE_CANONICAL;
        }

        return self::requestedImportMode($raw);
    }

    /**
     * Resolve the effective render mode for stored props.
     *
     * @param  array<string, mixed>  $props
     */
    public static function resolvePropsMode(array $props, ?string $skin = null): string
    {
        if (self::isCanonicalOnlySkin($skin ?? self::skinFromProps($props))) {
            return self::MODE_CANONICAL;
        }

        return self::normalizeMode($props['custom_render_mode'] ?? self::MODE_CANONICAL);
    }

    /**
     * Derive the skin identity from stored props when the caller did not
     * resolve it already (e.g. `header_skin`, `_preset_slug`).
     *
     * @param  array<string, mixed>  $props
     */
    private static function skinFromProps(array $props): ?string
    {
        foreach (['header_skin', 'skin', '_preset_slug', 'preset_slug'] as $key) {
            $value = $props[$key] ?? null;
            if (is_string($value) && self::isCanonicalOnlySkin($value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * True when a stored block renders through the full-fidelity renderer.
     *
     * @param  array<string, mixed>  $props
     */
    public static function isFullFidelity(array $props, ?string $skin = null): bool
    {
        if (self::resolvePropsMode($props, $skin) !== self::MODE_FULL_FIDELITY) {
            return false;
        }

        return is_string($props['custom_html'] ?? null)
            && trim($props['custom_html']) !== '';
    }

    public function allowsFullFidelity(?string $skin): bool
    {
        return ! self::isCanonicalOnlySkin($skin);
    }
}
