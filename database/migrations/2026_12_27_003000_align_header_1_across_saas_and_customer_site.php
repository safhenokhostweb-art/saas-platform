<?php

declare(strict_types=1);

use App\Services\AssetProvisioning\CustomerSiteHeaderSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUG = 'header-hdr-shrkty-1';

    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $row = DB::table('canvas_header_presets')->where('slug', self::SLUG)->first();
        if (! $row) {
            return;
        }

        $sync = app(CustomerSiteHeaderSyncService::class);
        $blocks = json_decode((string) $row->blocks, true);
        if (! is_array($blocks) || ! isset($blocks[0]) || ! is_array($blocks[0])) {
            return;
        }

        $canonicalBlock = $blocks[0];
        $canonicalBlock['props'] = $sync->sanitizeHeaderProps(
            self::SLUG,
            is_array($canonicalBlock['props'] ?? null) ? $canonicalBlock['props'] : []
        );

        DB::table('canvas_header_presets')
            ->where('slug', self::SLUG)
            ->update([
                'blocks' => json_encode([$canonicalBlock], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        // Cross-database sync into customer-site intentionally removed for DB isolation.
    }

    public function down(): void
    {
        // Idempotent alignment migration for هدر شرکتی 1.
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadCanonicalBlockFromCustomerSiteActiveRevision(): ?array
    {
        // Cross-database PDO read intentionally disabled for DB isolation.
        return null;
    }
};
