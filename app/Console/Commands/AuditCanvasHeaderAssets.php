<?php

namespace App\Console\Commands;

use App\Models\CanvasHeaderPreset;
use App\Models\SiteAssetGrant;
use Illuminate\Console\Command;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;

/**
 * Read-only retirement audit for canvas header presets.
 *
 * It never writes, deactivates or deletes anything. It only explains which
 * rows are canonical, which are style packs, and which are candidates for the
 * later cleanup migration (deprecated/template rows with no active grants).
 */
class AuditCanvasHeaderAssets extends Command
{
    protected $signature = 'canvas:header-audit {--json : Print machine-readable JSON}';

    protected $description = 'List canvas header presets and flag duplicate, deprecated or unregistered rows (read-only)';

    public function handle(): int
    {
        $grants = SiteAssetGrant::query()
            ->where('asset_kind', AssetRef::KIND_HEADER)
            ->where('status', SiteAssetGrant::STATUS_ACTIVE)
            ->selectRaw('asset_key, COUNT(*) as total')
            ->groupBy('asset_key')
            ->pluck('total', 'asset_key');

        $rows = CanvasHeaderPreset::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (CanvasHeaderPreset $preset) use ($grants) {
                $style = HeaderStyleCatalog::find((string) $preset->slug);
                $kind = is_array($style) ? (string) $style['kind'] : 'unregistered';
                $activeGrants = (int) ($grants[$preset->slug] ?? 0);

                $action = match (true) {
                    $kind === HeaderStyleCatalog::KIND_DEPRECATED => 'retire',
                    $kind === HeaderStyleCatalog::KIND_TEMPLATE => 'keep_as_template',
                    $kind === HeaderStyleCatalog::KIND_STYLE_PACK => 'keep_as_style_pack',
                    $kind === HeaderStyleCatalog::KIND_SKIN => 'keep_as_skin',
                    default => 'review_unregistered',
                };

                return [
                    'id' => $preset->id,
                    'slug' => $preset->slug,
                    'title' => $preset->title,
                    'access_type' => $preset->access_type,
                    'price' => (int) $preset->price,
                    'is_active' => (bool) $preset->is_active,
                    'catalog_kind' => $kind,
                    'suggested_action' => $action,
                    'active_grants' => $activeGrants,
                    'safe_to_retire' => in_array($action, ['retire', 'review_unregistered'], true) && $activeGrants === 0,
                ];
            })
            ->values();

        $summary = [
            'total' => $rows->count(),
            'skins' => $rows->where('catalog_kind', HeaderStyleCatalog::KIND_SKIN)->count(),
            'style_packs' => $rows->where('catalog_kind', HeaderStyleCatalog::KIND_STYLE_PACK)->count(),
            'templates' => $rows->where('catalog_kind', HeaderStyleCatalog::KIND_TEMPLATE)->count(),
            'deprecated' => $rows->where('catalog_kind', HeaderStyleCatalog::KIND_DEPRECATED)->count(),
            'unregistered' => $rows->where('catalog_kind', 'unregistered')->count(),
            'retire_candidates' => $rows->where('safe_to_retire', true)->count(),
        ];

        if ($this->option('json')) {
            $this->line(json_encode([
                'summary' => $summary,
                'headers' => $rows->all(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info('Canvas header audit (read-only)');
        $this->table(
            ['ID', 'Slug', 'Kind', 'Active', 'Grants', 'Action', 'Safe retire'],
            $rows->map(fn (array $row) => [
                $row['id'],
                $row['slug'],
                $row['catalog_kind'],
                $row['is_active'] ? 'yes' : 'no',
                $row['active_grants'],
                $row['suggested_action'],
                $row['safe_to_retire'] ? 'yes' : 'no',
            ])->all()
        );
        $this->line(sprintf(
            'Total: %d | skins: %d | style packs: %d | templates: %d | deprecated: %d | unregistered: %d | retire candidates: %d',
            $summary['total'],
            $summary['skins'],
            $summary['style_packs'],
            $summary['templates'],
            $summary['deprecated'],
            $summary['unregistered'],
            $summary['retire_candidates'],
        ));
        $this->warn('Read-only audit: no row was changed.');

        return self::SUCCESS;
    }
}
