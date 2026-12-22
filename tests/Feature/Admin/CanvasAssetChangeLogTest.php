<?php

namespace Tests\Feature\Admin;

use App\Models\CanvasAssetChangeLog;
use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasSectionPreset;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\LicenseServerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use SaaSPlatform\CoreUtils\Contracts\Services\ActivityLoggerInterface;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

/**
 * Phase 2 (Axis 2) — platform-side asset edits must become versioned,
 * narrated change-log rows and be readable by a tenant through the dedicated
 * change feed.
 */
class CanvasAssetChangeLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ActivityLoggerInterface::class, new class implements ActivityLoggerInterface {
            public function log(string $action, ?string $description = null, ?object $subject = null, array $properties = []): void {}
        });
    }

    private function admin(): User
    {
        $user = User::create([
            'mobile' => '0912' . random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'is_admin' => true,
            'is_active' => true,
        ]);

        if ($role = Role::where('slug', Role::SUPER_ADMIN)->first()) {
            $user->roles()->attach($role->id);
        }

        return $user;
    }

    private function licensedSite(string $domain): array
    {
        $customer = Customer::create([
            'name' => 'مشتری تغییرات',
            'mobile' => '0912' . random_int(1000000, 9999999),
        ]);

        $site = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت تغییرات',
            'domain' => $domain,
            'is_active' => true,
            'business_vertical' => 'general',
        ]);

        $key = $this->app->make(LicenseServerService::class)->issue($site, $domain);

        return [$site, $key, $domain];
    }

    private function headerPreset(string $slug = 'change-log-header'): CanvasHeaderPreset
    {
        return CanvasHeaderPreset::create([
            'title' => 'هدر تغییرات',
            'slug' => $slug,
            'category_label' => 'ناوبری',
            'access_type' => 'free',
            'price' => 0,
            'current_version' => '1.0.0',
            'is_active' => true,
        ]);
    }

    public function test_admin_header_update_records_a_versioned_persian_change_log(): void
    {
        $admin = $this->admin();
        $preset = $this->headerPreset();

        $response = $this->actingAs($admin)->put(
            route('admin.canvas-assets.header-presets.update', $preset),
            [
                'title' => 'هدر تغییرات جدید',
                'slug' => $preset->slug,
                'access_type' => 'free',
                'price' => 0,
                'is_active' => 1,
            ]
        );

        $response->assertRedirect(route('admin.canvas-assets.index', ['tab' => 'headers']));

        $log = CanvasAssetChangeLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(AssetRef::KIND_HEADER, $log->asset_kind);
        $this->assertSame($preset->slug, $log->asset_slug);
        $this->assertSame(CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, $log->source);
        $this->assertSame('1.0.0', $log->version_from);
        $this->assertSame('1.0.1', $log->version_to);
        $this->assertNotEmpty($log->changes);
        $this->assertStringContainsString('هدر تغییرات', $log->summary_fa);
        $this->assertStringContainsString('هدر تغییرات جدید', $log->summary_fa);
        $this->assertStringNotContainsString('{', $log->summary_fa);

        $preset->refresh();
        $this->assertSame('1.0.1', $preset->current_version);

        $this->assertDatabaseHas('canvas_asset_versions', [
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => $preset->slug,
            'version' => '1.0.1',
            'is_current' => true,
        ]);
    }

    public function test_saving_identical_content_records_nothing_and_keeps_the_version(): void
    {
        $admin = $this->admin();
        $preset = $this->headerPreset('identical-header');

        $payload = [
            'title' => $preset->title,
            'slug' => $preset->slug,
            'access_type' => 'free',
            'price' => 0,
            'is_active' => 1,
        ];

        $this->actingAs($admin)->put(route('admin.canvas-assets.header-presets.update', $preset), $payload)
            ->assertRedirect();

        $this->assertSame(0, CanvasAssetChangeLog::query()->count());
        $this->assertSame(0, CanvasAssetVersion::query()
            ->where('asset_kind', AssetRef::KIND_HEADER)
            ->where('asset_slug', $preset->slug)
            ->count());
        $this->assertSame('1.0.0', $preset->fresh()->current_version);
    }

    public function test_change_feed_exposes_persian_sentences_and_jalali_time_to_a_tenant(): void
    {
        [$site, $key, $domain] = $this->licensedSite('change-feed.test');

        $log = CanvasAssetChangeLog::create([
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => 'feed-header',
            'version_from' => '1.0.0',
            'version_to' => '1.0.1',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'changes' => [['path' => 'title', 'kind' => 'modified', 'old' => 'قدیم', 'new' => 'جدید']],
            'summary_fa' => 'عنوان از «قدیم» به «جدید» تغییر کرد.',
            'fingerprint' => sha1('feed-row'),
            'occurred_at' => now(),
        ]);

        $response = $this->withToken($key)->getJson('/api/canvas-marketplace/changes?domain=' . $domain);

        $response->assertOk()->assertJsonPath('success', true);
        $response->assertJsonPath('changes.0.id', $log->id);
        $response->assertJsonPath('changes.0.summary_fa', 'عنوان از «قدیم» به «جدید» تغییر کرد.');
        $response->assertJsonPath('changes.0.source', CanvasAssetChangeLog::SOURCE_SAAS_ADMIN);
        $response->assertJsonPath('changes.0.fingerprint', sha1('feed-row'));

        $jalali = $response->json('changes.0.occurred_at_jalali');
        $this->assertMatchesRegularExpression('/^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}$/', (string) $jalali);
    }

    public function test_change_feed_can_be_filtered_by_asset_and_since_id(): void
    {
        [$site, $key, $domain] = $this->licensedSite('change-filter.test');

        $first = CanvasAssetChangeLog::create([
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => 'one',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'اول',
            'fingerprint' => sha1('one'),
            'occurred_at' => now()->subMinute(),
        ]);

        CanvasAssetChangeLog::create([
            'asset_kind' => AssetRef::KIND_ICON_PACK,
            'asset_slug' => 'two',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'دوم',
            'fingerprint' => sha1('two'),
            'occurred_at' => now(),
        ]);

        $response = $this->withToken($key)->getJson(
            '/api/canvas-marketplace/changes?domain=' . $domain . '&kind=' . AssetRef::KIND_HEADER . '&since_id=' . ($first->id - 1)
        );

        $response->assertOk();
        $this->assertCount(1, $response->json('changes'));
        $this->assertSame('one', $response->json('changes.0.asset_slug'));
    }

    public function test_save_live_asset_records_change_log_and_explicit_changelog_note(): void
    {
        $admin = $this->admin();
        $preset = CanvasHeaderPreset::create([
            'title' => 'هدر استودیو',
            'slug' => 'studio-header',
            'category_label' => 'ناوبری',
            'access_type' => 'free',
            'price' => 0,
            'current_version' => '1.0.0',
            'is_active' => true,
            'blocks' => [
                [
                    'id' => 'hdr-1',
                    'type' => 'nav_header',
                    'props' => array_merge(SharedHeaderSchema::defaultProps('default'), [
                        'logo_text' => 'قدیمی',
                    ]),
                ],
            ],
        ]);

        $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'header',
            'id' => $preset->id,
            'title' => 'هدر استودیو',
            'blocks' => [
                [
                    'id' => 'hdr-1',
                    'type' => 'nav_header',
                    'props' => array_merge(SharedHeaderSchema::defaultProps('default'), [
                        'logo_text' => 'جدید',
                    ]),
                ],
            ],
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('version', '1.0.1');

        $firstLog = CanvasAssetChangeLog::query()->latest('id')->first();
        $this->assertNotNull($firstLog);
        $this->assertSame(AssetRef::KIND_HEADER, $firstLog->asset_kind);
        $this->assertSame('studio-header', $firstLog->asset_slug);
        $this->assertSame('1.0.0', $firstLog->version_from);
        $this->assertSame('1.0.1', $firstLog->version_to);
        $this->assertSame(CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, $firstLog->source);
        $this->assertNotEmpty($firstLog->changes);

        // Saving identical blocks with an explicit changelog note still records a version-note entry.
        $sectionPreset = CanvasSectionPreset::create([
            'title' => 'سکشن استودیو',
            'slug' => 'studio-section',
            'category_label' => 'سکشن',
            'access_type' => 'free',
            'price' => 0,
            'current_version' => '1.0.0',
            'is_active' => true,
            'blocks' => [
                ['id' => 'sec-1', 'type' => 'heading', 'props' => ['text' => 'تیتر ثابت']],
            ],
        ]);

        // Normalize once without changelog, then save identical normalized blocks with explicit changelog.
        $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'section',
            'id' => $sectionPreset->id,
            'title' => 'سکشن استودیو',
            'blocks' => $sectionPreset->blocks,
        ])->assertOk();

        $beforeCount = CanvasAssetChangeLog::query()->count();

        $this->actingAs($admin)->postJson(route('admin.canvas-assets.live-asset.save'), [
            'kind' => 'section',
            'id' => $sectionPreset->id,
            'title' => 'سکشن استودیو',
            'blocks' => $sectionPreset->fresh()->blocks,
            'changelog' => 'یادداشت انتشار دستی',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('version', '1.0.2');

        $this->assertSame($beforeCount + 1, CanvasAssetChangeLog::query()->count());
        $secondLog = CanvasAssetChangeLog::query()->latest('id')->first();
        $this->assertNotNull($secondLog);
        $this->assertSame(AssetRef::KIND_SECTION, $secondLog->asset_kind);
        $this->assertSame('studio-section', $secondLog->asset_slug);
        $this->assertSame('1.0.1', $secondLog->version_from);
        $this->assertSame('1.0.2', $secondLog->version_to);
        $this->assertStringContainsString('یادداشت انتشار دستی', $secondLog->summary_fa);
    }

    public function test_change_feed_falls_back_to_canvas_asset_versions_when_change_logs_are_sparse(): void
    {
        CanvasAssetVersion::query()->delete();
        [$site, $key, $domain] = $this->licensedSite('version-fallback.test');

        CanvasAssetChangeLog::create([
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => 'logged-header',
            'version_from' => '1.0.0',
            'version_to' => '1.0.1',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'تغییر ثبت‌شده در لاگ',
            'fingerprint' => sha1('logged-header-1.0.1'),
            'occurred_at' => now()->subMinutes(1),
        ]);

        // Matching version for logged-header 1.0.1 must NOT be duplicated.
        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => 'logged-header',
            'version' => '1.0.1',
            'changelog' => 'توضیح نسخه که نباید تکراری شود',
            'published_at' => now()->subMinutes(2),
        ]);

        // Version with explicit changelog and matching preset title.
        \App\Models\CanvasFooterPreset::create([
            'title' => 'فوتر مدرن',
            'slug' => 'modern-footer',
            'category_label' => 'فوتر',
            'access_type' => 'free',
            'price' => 0,
            'current_version' => '1.2.0',
            'is_active' => true,
        ]);

        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_FOOTER,
            'asset_slug' => 'modern-footer',
            'version' => '1.2.0',
            'changelog' => 'بهبود چیدمان ستون‌های فوتر',
            'published_at' => now()->subMinutes(3),
        ]);

        // Version without changelog -> synthesized summary.
        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_SECTION,
            'asset_slug' => 'hero-pro',
            'version' => '2.0.0',
            'changelog' => '',
            'snapshot_summary' => ['name' => 'هیرو حرفه‌ای'],
            'published_at' => now()->subMinutes(4),
        ]);

        $response = $this->withToken($key)->getJson('/api/canvas-marketplace/changes?domain=' . $domain);
        $response->assertOk()->assertJsonPath('success', true);

        $changes = collect($response->json('changes'));
        $this->assertCount(3, $changes);

        $this->assertSame('تغییر ثبت‌شده در لاگ', $changes[0]['summary_fa']);
        $this->assertSame('فوتر مدرن: بهبود چیدمان ستون‌های فوتر', $changes[1]['summary_fa']);
        $this->assertSame(sha1('version|footer|modern-footer|1.2.0'), $changes[1]['fingerprint']);
        $this->assertSame('پنل مدیریت ساس', $changes[1]['source_label']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $changes[1]['occurred_at']);
        $this->assertMatchesRegularExpression('/^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}$/', (string) $changes[1]['occurred_at_jalali']);

        $this->assertSame('انتشار نسخه 2.0.0 از هیرو حرفه‌ای', $changes[2]['summary_fa']);

        // When since_id is set, version fallback is skipped.
        $sinceResponse = $this->withToken($key)->getJson('/api/canvas-marketplace/changes?domain=' . $domain . '&since_id=0');
        $sinceResponse->assertOk();
        $this->assertCount(3, $sinceResponse->json('changes'));

        $sinceHighResponse = $this->withToken($key)->getJson('/api/canvas-marketplace/changes?domain=' . $domain . '&since_id=999999');
        $sinceHighResponse->assertOk();
        $this->assertCount(0, $sinceHighResponse->json('changes'));
    }

    public function test_change_feed_preserves_subminute_chronological_order_with_seconds_precision(): void
    {
        CanvasAssetVersion::query()->delete();
        [$site, $key, $domain] = $this->licensedSite('subminute-order.test');
        $base = now()->startOfMinute()->addSeconds(10);

        CanvasAssetChangeLog::create([
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => 'sanobar-header',
            'version_from' => '1.3.7',
            'version_to' => '1.3.8',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'تغییر ۱.۳.۸',
            'fingerprint' => sha1('submin-138'),
            'occurred_at' => $base,
        ]);

        CanvasAssetChangeLog::create([
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => 'sanobar-header',
            'version_from' => '1.3.8',
            'version_to' => '1.3.9',
            'source' => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
            'summary_fa' => 'تغییر ۱.۳.۹',
            'fingerprint' => sha1('submin-139'),
            'occurred_at' => $base->copy()->addSeconds(25),
        ]);

        $response = $this->withToken($key)->getJson('/api/canvas-marketplace/changes?domain=' . $domain);
        $response->assertOk()->assertJsonPath('success', true);

        $changes = $response->json('changes');
        $this->assertSame('1.3.9', $changes[0]['version_to']);
        $this->assertSame('1.3.8', $changes[1]['version_to']);
        $this->assertSame($base->copy()->addSeconds(25)->format('Y-m-d H:i:s'), $changes[0]['occurred_at']);
        $this->assertSame($base->format('Y-m-d H:i:s'), $changes[1]['occurred_at']);
    }
}
