<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\StealthAdminLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StealthAdminLoginTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $user = User::create([
            'mobile' => '09123456789',
            'name' => 'مدیر کل',
            'email' => 'stealth-admin@example.com',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);

        $role = Role::firstOrCreate(
            ['slug' => 'super_admin'],
            ['name' => 'Super Admin', 'is_system' => true]
        );
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    public function test_public_root_login_register_and_unauthenticated_admin_return_404_when_enabled(): void
    {
        $this->get('/')->assertStatus(404);
        $this->get('/login')->assertStatus(404);
        $this->post('/login', ['mobile' => '09123456789', 'password' => 'secret'])->assertStatus(404);
        $this->get('/register')->assertStatus(404);
        $this->post('/register', ['mobile' => '09123456789', 'password' => 'secret123'])->assertStatus(404);
        $this->get('/admin')->assertStatus(404);
        $this->get('/admin/platform-settings')->assertStatus(404);

        // System health route remains unaffected
        $this->get('/health/live')->assertStatus(200);
    }

    public function test_stealth_slug_renders_login_and_authenticates_admin_to_dashboard(): void
    {
        $admin = $this->adminUser();
        $slug = StealthAdminLoginService::DEFAULT_SLUG;

        $page = $this->get('/' . $slug);
        $page->assertStatus(200);
        $page->assertSee('action="' . url('/' . $slug) . '"', false);
        $page->assertDontSee(route('register'), false);

        $loginResponse = $this->post('/' . $slug, [
            'mobile' => '09123456789',
            'password' => 'AdminPass123!',
        ]);

        $loginResponse->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        // Authenticated admin can access /admin/platform-settings normally
        $this->get(route('admin.platform-settings.index'))
            ->assertStatus(200)
            ->assertSee('امنیت ورود و مخفی‌سازی پنل')
            ->assertSee('کپی لینک ورود');
    }

    public function test_updating_slug_and_toggling_stealth_in_admin_settings_works_immediately(): void
    {
        $admin = $this->adminUser();
        $oldSlug = StealthAdminLoginService::DEFAULT_SLUG;
        $newSlug = 'gate-panel-2026';
        $themeDefaults = \App\Helpers\PlatformSettings::THEME_KEYS;

        // Reserved slugs and invalid formats must be rejected
        $this->actingAs($admin)
            ->post(route('admin.platform-settings.update'), array_merge($themeDefaults, [
                'platform_name' => 'پلتفرم صفحه‌نخست',
                'admin_stealth_login_enabled' => '1',
                'admin_login_slug' => 'admin',
            ]))
            ->assertSessionHasErrors('admin_login_slug');

        // Valid slug update
        $this->actingAs($admin)
            ->post(route('admin.platform-settings.update'), array_merge($themeDefaults, [
                'platform_name' => 'پلتفرم صفحه‌نخست',
                'admin_stealth_login_enabled' => '1',
                'admin_login_slug' => $newSlug,
            ]))
            ->assertSessionHasNoErrors();

        // Log out to verify old slug is 404 and new slug is 200
        $this->post(route('logout'))->assertRedirect(url('/' . $newSlug));

        $this->get('/' . $oldSlug)->assertStatus(404);
        $this->get('/' . $newSlug)->assertStatus(200);

        // Disable stealth login from settings -> default behavior returns
        $this->actingAs($admin)
            ->post(route('admin.platform-settings.update'), array_merge($themeDefaults, [
                'platform_name' => 'پلتفرم صفحه‌نخست',
                'admin_login_slug' => $newSlug,
            ]))
            ->assertSessionHasNoErrors();

        $this->post(route('logout'));
        $this->get('/')->assertStatus(200);
        $this->get('/login')->assertStatus(200);
        $this->get('/' . $newSlug)->assertStatus(404);
    }

    public function test_artisan_command_updates_and_validates_stealth_login_url(): void
    {
        $this->artisan('admin:login-url', ['--slug' => 'emergency-gate-99'])
            ->assertExitCode(0);

        $this->assertSame('emergency-gate-99', Setting::get(StealthAdminLoginService::SETTING_SLUG));

        $this->artisan('admin:login-url', ['--slug' => 'login'])
            ->assertExitCode(1);
    }
}
