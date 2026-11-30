<?php

namespace App\Http\Controllers;

use App\Modules\MotionGraphics\Services\MotionLibraryCatalogService;
use App\Modules\MotionGraphics\Support\MotionGraphicRuntimeSvg;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;

/**
 * ADR-078/079: serves a curated motion library file at the root-relative URL
 * the runtime manifest carries (/motion/{slug}/{vN}/animation.svg, the
 * module's asset_path_prefix). The library directory is the only copy.
 *
 * ADR-087/ADR-091: the same route also serves a motion that was assigned in
 * the central panel but has no compiled static asset yet: its published
 * version's compiled file when one exists, otherwise a deterministic vector
 * runtime SVG derived from the MotionGraphic record, so a granted motion is
 * usable immediately instead of disappearing from the customer canvas.
 *
 * Query parameters are the asset version's declared runtime parameters
 * (texts, colour tokens, animate/loop/speed). They are validated and
 * applied by MotionSvgComposer: unknown or invalid values are ignored, text
 * is set as DOM text (never markup), and Vazirmatn is embedded so <img>
 * rendering never falls back to a system font.
 *
 * Registered outside the web group (no session, no cookies). The response
 * carries its own hardening: no sniffing, and a CSP that allows only the
 * SVG's inline styles and its embedded data: font.
 */
final class MotionLibraryAssetController
{
    public const MAX_QUERY_BYTES = 4096;

    public function __invoke(Request $request, string $slug, string $version): Response
    {
        abort_unless(preg_match('/^v[1-9][0-9]{0,3}$/', $version) === 1, 404);
        abort_if(strlen((string) $request->server('QUERY_STRING', '')) > self::MAX_QUERY_BYTES, 414);

        $svg = $this->librarySvg($slug, $version, $request->query()) ?? $this->databaseSvg($slug, $version);
        abort_if($svg === null, 404);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; font-src data:; img-src data:; sandbox",
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    /** @param array<string, mixed> $query */
    private function librarySvg(string $slug, string $version, array $query): ?string
    {
        if (! array_key_exists($slug, MotionLibraryCatalogService::ASSETS)) {
            return null;
        }
        // ADR-081: a file that declares an owner is never public, even if its
        // slug were ever listed here; it is served by MotionPrivateAssetController.
        abort_if(MotionLibraryCatalogService::fileOwnerSiteId($slug, $version) !== null, 404);
        // ADR-086: likewise a private (grant-only) file; only signed URLs of
        // a granted site reach it.
        abort_if(MotionLibraryCatalogService::fileVisibility($slug, $version) !== MotionGraphic::VISIBILITY_PUBLIC, 404);
        abort_unless(
            MotionGraphic::query()->where('slug', $slug)->where('access_type', 'free')->exists(),
            404
        );

        return MotionLibraryCatalogService::render($slug, $version, $query);
    }

    /**
     * A published MotionGraphic that the central panel assigned: its compiled
     * file when present, otherwise the deterministic runtime SVG. Only the
     * current published version is served, and only for a public, enabled,
     * global motion; customer-specific files keep using signed URLs.
     */
    private function databaseSvg(string $slug, string $version): ?string
    {
        $motion = MotionGraphic::query()->where('slug', $slug)->first();
        if ($motion === null || $motion->published_version === null) {
            return null;
        }
        if ($motion->ownership_type !== MotionGraphic::OWNERSHIP_GLOBAL
            || $motion->visibility() !== MotionGraphic::VISIBILITY_PUBLIC
            || ! $motion->isRuntimeEnabled()
            // Same public-file contract as the library route: only an
            // explicitly free motion is ever served without a signature.
            || $motion->access_type !== 'free') {
            return null;
        }
        if ('v' . (int) $motion->published_version !== $version) {
            return null;
        }

        $record = $motion->versions()->where('version', (int) $motion->published_version)->first();
        if ($record === null) {
            return null;
        }

        $compiled = $record->compiled_assets ?? [];
        $path = is_array($compiled[0] ?? null) ? ($compiled[0]['path'] ?? null) : null;
        if (is_string($path) && $path !== '' && ! str_starts_with($path, '/') && ! str_contains($path, '..')) {
            $absolute = public_path($path);
            if (is_file($absolute)) {
                $contents = @file_get_contents($absolute);
                if (is_string($contents) && $contents !== '') {
                    return $contents;
                }
            }
        }

        return MotionGraphicRuntimeSvg::render($motion);
    }
}
