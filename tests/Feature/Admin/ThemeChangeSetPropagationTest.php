<?php

namespace Tests\Feature\Admin;

use App\Events\ThemeReleasePublished;
use App\Models\Customer;
use App\Models\Site;
use App\Models\Theme;
use App\Models\ThemeChangeSet;
use App\Models\ThemeQualityReport;
use App\Models\ThemeRelease;
use App\Services\ThemeBuilder\QualityGate\ThemeQualityGateFailedException;
use App\Services\ThemeBuilder\ThemeBuilderService;
use App\Services\ThemeBuilder\ThemeChangeRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Phase 2 (Axis 1, part B) — a real theme save becomes a change set, and:
 *  - a passing quality gate auto-publishes the next patch and notifies every
 *    site on that theme (site_updates + theme_fleet_updates);
 *  - a refusing gate keeps the change set in `draft` with the reason and
 *    never creates a release or a customer notification;
 *  - an identical save records nothing.
 */
class ThemeChangeSetPropagationTest extends TestCase
{
    use RefreshDatabase;

    private function theme(): Theme
    {
        return Theme::create([
            'name' => 'قالب تغییرات',
            'slug' => 'change-set-theme-' . random_int(1000, 9999),
            'status' => Theme::STATUS_DRAFT,
            'header_blocks' => [['id' => 'h1', 'type' => 'text', 'props' => ['content' => 'قدیمی']]],
            'footer_blocks' => [],
            'pages' => [],
            'global_styles' => ['primary_color' => '#111111'],
            'settings' => [],
        ]);
    }

    private function site(Theme $theme): Site
    {
        $customer = Customer::create([
            'name' => 'مشتری قالب',
            'mobile' => '0912' . random_int(1000000, 9999999),
        ]);

        return Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت قالب',
            'domain' => 'theme-change-' . random_int(1000, 9999) . '.test',
            'is_active' => true,
            'theme_id' => $theme->id,
        ]);
    }

    private function release(Theme $theme, string $version = '2.0.1'): ThemeRelease
    {
        return ThemeRelease::create([
            'theme_id' => $theme->id,
            'version' => $version,
            'changelog' => 'انتشار خودکار',
            'status' => ThemeRelease::STATUS_PUBLISHED,
            'snapshot' => ['header_blocks' => $theme->header_blocks],
            'published_at' => now(),
        ]);
    }

    public function test_real_change_with_passing_gate_auto_publishes_and_notifies_every_site(): void
    {
        $theme = $this->theme();
        $site = $this->site($theme);
        $release = $this->release($theme);

        $this->mock(ThemeBuilderService::class, function ($mock) use ($theme, $release) {
            $mock->shouldReceive('publish')->once()->andReturnUsing(function () use ($theme, $release) {
                $theme->forceFill([
                    'current_release_id' => $release->id,
                    'status' => Theme::STATUS_PUBLISHED,
                ])->save();

                return $theme->fresh();
            });
        });

        $recorder = $this->app->make(ThemeChangeRecorder::class);
        $before = $recorder->snapshot($theme);

        $theme->update([
            'header_blocks' => [['id' => 'h1', 'type' => 'text', 'props' => ['content' => 'جدید']]],
        ]);

        Event::fake([ThemeReleasePublished::class]);

        $changeSet = $recorder->record($theme, $before, 'theme_builder', 7);

        $this->assertNotNull($changeSet);
        $this->assertSame(ThemeChangeSet::STATUS_PUBLISHED, $changeSet->status);
        $this->assertSame($release->version, $changeSet->version_to);
        $this->assertSame($release->id, $changeSet->release_id);
        $this->assertGreaterThanOrEqual(1, $changeSet->change_count);
        $this->assertStringContainsString('قدیمی', $changeSet->summary_fa);
        $this->assertStringContainsString('جدید', $changeSet->summary_fa);
        $this->assertSame(
            $changeSet->change_count,
            \App\Models\ThemeChangeItem::query()->where('change_set_id', $changeSet->id)->count()
        );

        Event::assertDispatched(ThemeReleasePublished::class);
    }

    public function test_propagation_listener_creates_site_update_and_fleet_update_rows(): void
    {
        $theme = $this->theme();
        $site = $this->site($theme);
        $release = $this->release($theme, '2.0.2');

        $this->mock(ThemeBuilderService::class, function ($mock) use ($theme, $release) {
            $mock->shouldReceive('publish')->once()->andReturnUsing(function () use ($theme, $release) {
                $theme->forceFill(['current_release_id' => $release->id, 'status' => Theme::STATUS_PUBLISHED])->save();

                return $theme->fresh();
            });
        });

        $recorder = $this->app->make(ThemeChangeRecorder::class);
        $before = $recorder->snapshot($theme);
        $theme->update(['header_blocks' => [['id' => 'h1', 'type' => 'text', 'props' => ['content' => 'نسخه دوم']]]]);

        $recorder->record($theme, $before, 'theme_builder', 9);

        $this->assertDatabaseHas('site_updates', [
            'site_id' => $site->id,
            'version' => '2.0.2',
            'is_published' => true,
        ]);

        $row = \App\Models\SiteUpdate::query()->where('site_id', $site->id)->latest('id')->first();
        $this->assertStringContainsString($theme->name, (string) $row->title);
        $this->assertNotEmpty($row->shamsi_date);
        $this->assertNotEmpty($row->notes);

        $this->assertDatabaseHas('theme_fleet_updates', [
            'site_id' => $site->id,
            'theme_id' => $theme->id,
            'to_release_id' => $release->id,
            'status' => \App\Models\ThemeFleetUpdate::STATUS_PENDING,
        ]);
    }

    public function test_gate_refusal_keeps_the_change_set_in_draft_with_a_clear_reason(): void
    {
        $theme = $this->theme();
        $site = $this->site($theme);

        $report = new ThemeQualityReport([
            'theme_id' => $theme->id,
            'version' => '2.0.1',
            'status' => ThemeQualityReport::STATUS_FAILED,
            'checks' => [
                ['code' => 'contrast', 'status' => 'failed', 'severity' => 'blocking'],
            ],
            'evaluated_at' => now(),
        ]);
        $report->id = 999;

        $this->mock(ThemeBuilderService::class, function ($mock) use ($report) {
            $mock->shouldReceive('publish')->once()->andThrow(new ThemeQualityGateFailedException($report));
        });

        $recorder = $this->app->make(ThemeChangeRecorder::class);
        $before = $recorder->snapshot($theme);
        $theme->update(['global_styles' => ['primary_color' => '#222222']]);

        $changeSet = $recorder->record($theme, $before, 'theme_builder', 3);

        $this->assertNotNull($changeSet);
        $this->assertSame(ThemeChangeSet::STATUS_DRAFT, $changeSet->status);
        $this->assertNull($changeSet->release_id);
        $this->assertStringContainsString('contrast', (string) $changeSet->failure_reason);
        $this->assertSame(Theme::STATUS_DRAFT, $theme->fresh()->status);
        $this->assertDatabaseCount('theme_releases', 0);
        $this->assertDatabaseMissing('site_updates', ['site_id' => $site->id]);
        $this->assertDatabaseMissing('theme_fleet_updates', ['site_id' => $site->id]);
    }

    public function test_identical_save_records_no_change_set_or_release(): void
    {
        $theme = $this->theme();

        $recorder = $this->app->make(ThemeChangeRecorder::class);
        $before = $recorder->snapshot($theme);

        $result = $recorder->record($theme, $before, 'theme_builder', 1);

        $this->assertNull($result);
        $this->assertDatabaseCount('theme_change_sets', 0);
        $this->assertDatabaseCount('theme_change_items', 0);
    }
}
