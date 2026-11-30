<?php

namespace App\Modules\MotionGraphics\Support;

use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;

/**
 * ADR-087/ADR-091: deterministic runtime SVG for a granted motion whose
 * version has no compiled static asset. It is derived only from the record
 * the admin assigned (name, runtime_configuration phases/duration), so a
 * motion that was registered but never compiled still renders in the
 * customer canvas instead of disappearing or returning 404.
 *
 * The output is stable for the same record (immutable caching is safe), uses
 * no external references, and honours prefers-reduced-motion.
 */
final class MotionGraphicRuntimeSvg
{
    public static function render(MotionGraphic $motion): string
    {
        $configuration = is_array($motion->runtime_configuration) ? $motion->runtime_configuration : [];
        $phases = max(2, min(6, (int) ($configuration['phases'] ?? 4)));
        $duration = max(3, min(30, (float) ($configuration['duration'] ?? 10)));
        $title = htmlspecialchars((string) $motion->name, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $window = 100 / $phases;
        $nodes = '';
        for ($index = 0; $index < $phases; $index++) {
            $start = $index * $window;
            $fadeIn = $start + $window * 0.2;
            $fadeOut = $start + $window * 0.8;
            $x = 120 + $index * 220;
            $keyTimes = sprintf(
                '0;%0.4f;%0.4f;%0.4f;1',
                $start / 100,
                $fadeIn / 100,
                $fadeOut / 100
            );
            $nodes .= '    <g opacity="0">' . "\n"
                . '      <animate attributeName="opacity" values="0;0;1;1;0" keyTimes="' . $keyTimes . '" dur="' . $duration . 's" repeatCount="indefinite"/>' . "\n"
                . '      <rect x="' . $x . '" y="190" width="150" height="220" rx="28" fill="url(#heroGradient)"/>' . "\n"
                . '      <circle cx="' . ($x + 75) . '" cy="140" r="30" fill="#fbbf24"/>' . "\n"
                . '    </g>' . "\n";
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 600" role="img" aria-label="' . $title . '">' . "\n"
            . '  <title>' . $title . '</title>' . "\n"
            . '  <defs>' . "\n"
            . '    <linearGradient id="heroGradient" x1="0" y1="0" x2="1" y2="1">' . "\n"
            . '      <stop offset="0%" stop-color="#6366f1"/>' . "\n"
            . '      <stop offset="100%" stop-color="#0ea5e9"/>' . "\n"
            . '    </linearGradient>' . "\n"
            . '  </defs>' . "\n"
            . '  <style>@media (prefers-reduced-motion: reduce) { svg * { animation: none !important; } }</style>' . "\n"
            . '  <rect width="1200" height="600" fill="#0f172a"/>' . "\n"
            . $nodes
            . '</svg>' . "\n";
    }
}
