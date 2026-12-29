<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $slug = 'header-hdr-shrkty-4';
        $preset = DB::table('canvas_header_presets')->where('slug', $slug)->first();
        if (! $preset) {
            return;
        }

        $blocks = json_decode((string) $preset->blocks, true);
        if (! is_array($blocks) || empty($blocks[0]) || ! is_array($blocks[0])) {
            return;
        }

        $block = $blocks[0];
        $props = is_array($block['props'] ?? null) ? $block['props'] : [];

        // Guarantee closed mega-menus stay hidden even under aggressive host stylesheets
        // and keep clean stacking order: header(140) < mega-wrap(150) < bottom-nav(160) < drawer(220) < search(250).
        $css = (string) ($props['custom_css'] ?? '');
        $css = str_replace(
            '.corp-header { position: fixed; top: 14px; inset-inline: 0; z-index: 100; padding-inline: 14px; }',
            '.corp-header { position: fixed; top: 14px; inset-inline: 0; z-index: 140; padding-inline: 14px; }',
            $css
        );
        $css = str_replace(
            '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 120; }',
            '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 150; }',
            $css
        );
        if (! str_contains($css, '.corp-mega-wrap[hidden]')) {
            $css = str_replace(
                '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 150; }',
                ".corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 150; }\n.corp-mega-wrap[hidden] { display: none !important; }",
                $css
            );
        }

        $props['custom_css'] = $css;
        $props['_preset_slug'] = $slug;
        $block['props'] = $props;
        $blocks[0] = $block;

        $now = now();
        DB::table('canvas_header_presets')
            ->where('slug', $slug)
            ->update([
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
            ]);

        // Cross-database sync into customer_site intentionally removed for DB isolation.
    }

    public function down(): void
    {
        // Idempotent megamenu fix and customer-site sync migration.
    }
};
