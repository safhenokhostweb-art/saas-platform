<?php

namespace Tests\Feature\Admin;

use App\Models\CanvasAssetChangeLog;
use App\Models\CanvasAssetVersion;
use App\Models\CanvasHeaderPreset;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\LicenseServerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use SaaSPlatform\CoreUtils\Contracts\Services\ActivityLoggerInterface;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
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
}
