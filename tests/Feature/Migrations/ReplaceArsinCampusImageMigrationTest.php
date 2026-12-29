<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Models\CanvasAssetChangeLog;
use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Isolated migration test verifying idempotent replacement of
 * `/images/corporate/arsin-energy-campus.jpg` inside `header-hdr-shrkty-1`.
 *
 * Runs strictly against the isolated testing database.
 */
final class ReplaceArsinCampusImageMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_FILE = 'database/migrations/2026_12_30_003000_replace_arsin_campus_image_in_header_1_preset.php';

    protected function setUp(): void
    {
        parent::setUp();

        $dbName = (string) DB::connection()->getDatabaseName();
        $this->assertNotSame(
            'saas_platform',
            $dbName,
            'SAFETY ABORT: migration test must never run against the live saas_platform database.'
        );
    }

    private function runMigration(): void
    {
        $migration = require base_path(self::MIGRATION_FILE);
        $migration->up();
    }

    public function test_replaces_old_references_bumps_version_once_and_is_idempotent(): void
    {
        CanvasAssetVersion::where('asset_slug', 'header-hdr-shrkty-1')->delete();
        CanvasAssetChangeLog::where('asset_slug', 'header-hdr-shrkty-1')->delete();

        $preset = CanvasHeaderPreset::updateOrCreate(
            ['slug' => 'header-hdr-shrkty-1'],
            [
                'title' => 'هدر شرکتی 1',
                'category_label' => 'ناوبری',
                'access_type' => 'free',
                'price' => 0,
                'current_version' => '1.0.31',
                'is_active' => true,
                'blocks' => [[
                    'type' => 'nav_header',
                    'props' => [
                        'custom_html' => implode("\n", [
                            '<div class="card-1"><img src="/images/corporate/arsin-energy-campus.jpg" alt="مجتمع تحقیق و مهندسی انرژی غرب" decoding="async" /></div>',
                            '<div class="card-2"><img src="/images/corporate/arsin-energy-campus.jpg" alt="عملکرد مالی و چشم‌انداز راهبردی" decoding="async" /></div>',
                        ]),
                    ],
                ]],
            ]
        );

        $other = CanvasHeaderPreset::updateOrCreate(
            ['slug' => 'header-corporate-v1'],
            [
                'title' => 'هدر شرکتی شماره ۱ — پارس نوین',
                'category_label' => 'ناوبری',
                'access_type' => 'free',
                'price' => 0,
                'current_version' => '1.0.21',
                'is_active' => true,
                'blocks' => [[
                    'type' => 'nav_header',
                    'props' => ['header_skin' => 'corporate_v1'],
                ]],
            ]
        );

        // First run: replaces both references, creates exactly ONE version & changelog.
        $this->runMigration();

        $preset->refresh();
        $other->refresh();
        $html = (string) $preset->blocks[0]['props']['custom_html'];

        $this->assertStringNotContainsString('arsin-energy-campus.jpg', $html);
        $this->assertSame(1, substr_count($html, '/theme-runtime/library/team-collaboration.webp'));
        $this->assertSame(1, substr_count($html, '/theme-runtime/library/office-hero.webp'));
        $this->assertSame('1.0.32', $preset->current_version);
        $this->assertSame(
            1,
            CanvasAssetVersion::where('asset_slug', 'header-hdr-shrkty-1')->where('is_current', true)->count()
        );
        $this->assertSame(
            1,
            CanvasAssetVersion::where('asset_slug', 'header-hdr-shrkty-1')->count()
        );
        $this->assertSame(
            1,
            CanvasAssetChangeLog::where('asset_slug', 'header-hdr-shrkty-1')->count()
        );

        // Other preset untouched.
        $this->assertSame('1.0.21', $other->current_version);
        $this->assertSame('corporate_v1', $other->blocks[0]['props']['header_skin']);

        // Second run: strictly idempotent — no extra version or changelog row.
        $this->runMigration();

        $preset->refresh();
        $this->assertSame('1.0.32', $preset->current_version);
        $this->assertSame(
            1,
            CanvasAssetVersion::where('asset_slug', 'header-hdr-shrkty-1')->count()
        );
        $this->assertSame(
            1,
            CanvasAssetChangeLog::where('asset_slug', 'header-hdr-shrkty-1')->count()
        );
    }

    public function test_fresh_install_without_preset_completes_cleanly(): void
    {
        CanvasHeaderPreset::where('slug', 'header-hdr-shrkty-1')->delete();
        $beforeCount = CanvasHeaderPreset::count();
        $beforeVers = CanvasAssetVersion::count();
        $beforeLogs = CanvasAssetChangeLog::count();

        $this->runMigration();

        $this->assertSame($beforeCount, CanvasHeaderPreset::count());
        $this->assertSame($beforeVers, CanvasAssetVersion::count());
        $this->assertSame($beforeLogs, CanvasAssetChangeLog::count());
    }
}
