<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

use SaaSPlatform\ThemeRuntime\Css\ScopedCssRewriter;

/**
 * ADR-091 skin-scoped isolation for an imported header's own CSS.
 *
 * Phase 1: the scoping engine lives in {@see ScopedCssRewriter}; this class is
 * the backward-compatible header facade and produces byte-identical output.
 */
final class HeaderCustomCss
{
    /** Attribute value the renderer tags the emitted style with. */
    public static function rootAttr(string $rootId): string
    {
        return ScopedCssRewriter::rootAttr($rootId);
    }

    /**
     * The scoped <style> tag, or '' when the prop is empty or unsafe.
     */
    public static function render(string $rootId, mixed $css): string
    {
        return ScopedCssRewriter::render($rootId, $css);
    }

    /**
     * Scoped <style> tag for the mobile bottom bar, isolated to its own #barId.
     * Selectors targeting `.tb-mobile-bottom-bar` rewrite to `#barId` so authored
     * rules apply to the bar without leaking to the header or other sections.
     */
    public static function renderForMobileBottomBar(string $barId, mixed $css): string
    {
        return ScopedCssRewriter::renderForMobileBottomBar($barId, $css);
    }

    public static function sanitize(string $css): string
    {
        return ScopedCssRewriter::sanitize($css);
    }
}
