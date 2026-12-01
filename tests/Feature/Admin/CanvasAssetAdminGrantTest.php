<?php

namespace Tests\Feature\Admin;

use App\Models\Customer;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGroup;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use Tests\TestCase;

class CanvasAssetAdminGrantTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::firstOrCreate(
            ['mobile' => '09129998877'],
            [
                'name' => 'Admin Test',
                'password' => Hash::make('secret123'),
                'is_admin' => true,
                'is_active' => true,
            ]
        );
    }

    private function createSite(string $label): Site
    {
        $customer = Customer::query()->create([
            'name' => "Customer {$label}",
            'mobile' => '0912' . random_int(1000000, 9999999),
        ]);

        return Site::query()->create([
            'customer_id' => $customer->id,
            'title' => "Site {$label}",
            'domain' => strtolower("{$label}.tenant.test"),
            'is_active' => true,
            'support_expires_at' => now()->addMonth(),
            'support_level' => 'pro',
        ]);
    }

    public function test_cleanup_orphans_normalizes_motion_grants_to_uuid_and_drops_inactive_rows(): void
    {
        $site = $this->createSite('motion-orphan-test');
        $group = MotionGroup::query()->create([
            'name' => 'Cleanup Group',
            'slug' => 'cleanup-group-' . uniqid(),
            'ownership_type' => 'global',
        ]);
        $motion = MotionGraphic::query()->create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'slug' => 'cleanup-motion-' . uniqid(),
            'name' => 'Cleanup Motion',
            'group_id' => $group->id,
            'engine' => 'svg',
            'asset_type' => 'svg',
            'source_definition_json' => [],
            'editable_schema_json' => [],
            'status' => 'published',
            'visibility' => 'public',
            'ownership_type' => 'global',
            'access_type' => 'free',
            'created_by_actor_identifier' => 'test',
        ]);

        $prefixed = SiteAssetGrant::create([
            'site_id' => $site->id, 'asset_kind' => 'motion',
            'asset_key' => 'motion:' . $motion->uuid,
            'status' => SiteAssetGrant::STATUS_ACTIVE, 'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);
        $slugKeyed = SiteAssetGrant::create([
            'site_id' => $site->id, 'asset_kind' => 'motion',
            'asset_key' => $motion->slug,
            'status' => SiteAssetGrant::STATUS_ACTIVE, 'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);
        $inactive = SiteAssetGrant::create([
            'site_id' => $site->id, 'asset_kind' => 'motion',
            'asset_key' => $motion->uuid,
            'status' => SiteAssetGrant::STATUS_REVOKED, 'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $this->actingAs($this->admin)->post(route('admin.canvas-assets.cleanup-orphans'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('site_asset_grants', ['id' => $prefixed->id, 'asset_key' => $motion->uuid, 'status' => 'active']);
        $this->assertDatabaseMissing('site_asset_grants', ['id' => $prefixed->id, 'asset_key' => 'motion:' . $motion->uuid]);
        $this->assertDatabaseMissing('site_asset_grants', ['id' => $slugKeyed->id]);
        $this->assertDatabaseMissing('site_asset_grants', ['id' => $inactive->id]);
    }

    public function test_admin_can_destroy_grant(): void
    {
        $site = $this->createSite('grant-test');
        $grant = SiteAssetGrant::create([
            'site_id' => $site->id,
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'test-header',
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $response = $this->actingAs($this->admin)->delete(route('admin.canvas-assets.grants.destroy', $grant->id));

        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('site_asset_grants', ['id' => $grant->id]);
    }

    public function test_admin_can_cleanup_orphans(): void
    {
        $site = $this->createSite('orphan-test');
        $grant = SiteAssetGrant::create([
            'site_id' => $site->id,
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_key' => 'non-existent-header-orphan-12345',
            'status' => SiteAssetGrant::STATUS_ACTIVE,
            'source' => SiteAssetGrant::SOURCE_ADMIN_GRANT,
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.canvas-assets.cleanup-orphans'));

        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('site_asset_grants', ['id' => $grant->id]);
    }
}
