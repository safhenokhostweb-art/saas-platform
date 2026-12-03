<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ThemeCanvasRenderTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::create([
            'mobile' => '0912' . random_int(1000000, 9999999),
            'name' => 'ادمین تم‌بیلدر',
            'email' => 'canvas-admin-' . random_int(100, 9999) . '@example.com',
            'password' => Hash::make('secret1234'),
            'status' => 'active',
        ]);
        $role = Role::firstOrCreate(
            ['slug' => 'super_admin'],
            ['name' => 'Super Admin', 'is_system' => true]
        );
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    public function test_canvas_editor_route_renders_200_with_full_editor_dom(): void
    {
        $admin = $this->admin();

        $theme = Theme::create([
            'name' => 'قالب تست کانواس',
            'slug' => 'canvas-render-test-' . random_int(100, 9999),
            'status' => Theme::STATUS_DRAFT,
            'header_blocks' => [
                [
                    'id' => 'hdr-1',
                    'type' => 'nav_header',
                    'props' => [
                        'logo_text' => 'فروشگاه نمونه',
                        'header_skin' => 'classic',
                    ],
                ],
            ],
            'footer_blocks' => [
                [
                    'id' => 'ftr-1',
                    'type' => 'nav_footer',
                    'props' => [
                        'logo_text' => 'فروشگاه نمونه',
                    ],
                ],
            ],
            'pages' => [
                'home' => [
                    'title' => 'صفحه اصلی',
                    'slug' => '/',
                    'is_home' => true,
                    'blocks' => [
                        [
                            'id' => 'sec-1',
                            'type' => 'section',
                            'props' => ['padding' => 'md'],
                            'children' => [],
                        ],
                    ],
                ],
            ],
            'global_styles' => [
                'primary_color' => '#4f46e5',
                'secondary_color' => '#7c3aed',
                'background_color' => '#ffffff',
                'text_color' => '#111827',
            ],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.theme-builder.canvas', $theme));

        $response->assertStatus(200);
        $response->assertSee('id="tb-canvas-editor-shell"', false);
        $response->assertSee('data-canvas-host="platform"', false);
        $response->assertSee('window.CanvasCapabilities', false);
        $response->assertSee('window.CANVAS_SECTION_LIBRARY', false);
        $response->assertSee('CanvasTreeOperations', false);
        $response->assertSee('قالب تست کانواس');

        $previewHome = $this->actingAs($admin)->get(route('admin.theme-builder.canvas.page-preview', ['theme' => $theme, 'pageKey' => 'home']));
        $previewHome->assertStatus(200);

        $liveHeader = $this->actingAs($admin)->get(route('admin.theme-builder.canvas.live-preview', ['theme' => $theme, 'target' => 'header']));
        $liveHeader->assertStatus(200);

        $liveFooter = $this->actingAs($admin)->get(route('admin.theme-builder.canvas.live-preview', ['theme' => $theme, 'target' => 'footer']));
        $liveFooter->assertStatus(200);

        $livePage = $this->actingAs($admin)->get(route('admin.theme-builder.canvas.live-preview', ['theme' => $theme, 'target' => 'page', 'page' => 'home']));
        $livePage->assertStatus(200);
    }
}
