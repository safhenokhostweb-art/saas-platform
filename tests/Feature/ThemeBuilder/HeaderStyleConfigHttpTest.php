<?php

declare(strict_types=1);

namespace Tests\Feature\ThemeBuilder;

use App\Models\Role;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class HeaderStyleConfigHttpTest extends TestCase
{
    use RefreshDatabase;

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

    private function themeWithHeader(array $headerProps = []): Theme
    {
        return Theme::create([
            'name' => 'Header Style Config HTTP Test',
            'slug' => 'hdr-sc-http-' . uniqid(),
            'type' => Theme::TYPE_FULL,
            'source' => Theme::SOURCE_SEEDER,
            'status' => Theme::STATUS_DRAFT,
            'category' => Theme::CATEGORY_SAAS,
            'header_blocks' => [[
                'id' => 'hdr-http-1',
                'type' => 'nav_header',
                'props' => array_merge([
                    'header_skin' => 'corporate_v1',
                    'logo_text' => 'شرکت تستی',
                    'cta_text' => 'تماس با ما',
                    'style_config' => [
                        'panel' => ['accent_color' => '#0d3470'],
                    ],
                ], $headerProps),
            ]],
            'footer_blocks' => [],
            'pages' => [
                'home' => [
                    'title' => 'خانه',
                    'slug' => '',
                    'blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'Hello']]],
                ],
            ],
            'global_styles' => [],
            'settings' => [],
        ]);
    }

    public function test_valid_declared_style_config_persists_and_reloads(): void
    {
        $theme = $this->themeWithHeader();
        $admin = $this->admin();

        $blocks = $theme->header_blocks;
        $blocks[0]['props']['style_config'] = ['panel' => ['accent_color' => '#1e40af']];

        $response = $this->actingAs($admin)->putJson(
            route('admin.theme-builder.canvas.save', $theme),
            ['target' => 'header', 'blocks' => $blocks]
        );

        $response->assertOk()->assertJson(['success' => true]);

        $reloaded = $theme->fresh();
        $this->assertSame('#1e40af', $reloaded->header_blocks[0]['props']['style_config']['panel']['accent_color']);
        $this->assertSame('شرکت تستی', $reloaded->header_blocks[0]['props']['logo_text']);
        $this->assertSame('تماس با ما', $reloaded->header_blocks[0]['props']['cta_text']);
    }

    public function test_invalid_style_config_payloads_return_422_and_preserve_saved_state(): void
    {
        $theme = $this->themeWithHeader();
        $admin = $this->admin();

        $invalidCases = [
            'undeclared path' => ['panel' => ['undeclared_leaf' => '#fff']],
            'content-owned key' => ['panel' => ['logo_text' => 'forged']],
            'forbidden __proto__' => ['__proto__' => ['pollute' => 'yes']],
            'forbidden constructor' => ['constructor' => ['x' => 'y']],
            'excessive depth' => ['a' => ['b' => ['c' => ['d' => 'too-deep']]]],
            'invalid value type' => ['panel' => ['accent_color' => ['not-a-string']]],
            'non-array style_config' => 'not-an-object',
        ];

        foreach ($invalidCases as $label => $badStyleConfig) {
            $blocks = $theme->fresh()->header_blocks;
            $blocks[0]['props']['style_config'] = $badStyleConfig;

            $response = $this->actingAs($admin)->putJson(
                route('admin.theme-builder.canvas.save', $theme),
                [
                    'target' => 'header',
                    'blocks' => $blocks,
                    // Client tampering attempts — must be ignored by server
                    'ownership' => ['style_config.panel.undeclared_leaf' => 'style_owned'],
                    'allowed_paths' => ['style_config.panel.undeclared_leaf'],
                ]
            );

            $response->assertStatus(422, "Failed for case: {$label}");
            $response->assertJsonStructure(['error', 'style_config_errors']);

            $persisted = $theme->fresh()->header_blocks[0]['props'];
            $this->assertSame('#0d3470', $persisted['style_config']['panel']['accent_color'], "Saved value mutated for case: {$label}");
            $this->assertSame('شرکت تستی', $persisted['logo_text'], "Customer logo mutated for case: {$label}");
        }
    }

    public function test_unregistered_style_with_style_config_is_rejected_with_422(): void
    {
        $theme = $this->themeWithHeader();
        $admin = $this->admin();

        $blocks = $theme->header_blocks;
        $blocks[0]['props']['header_skin'] = 'default';
        $blocks[0]['props']['style_config'] = ['panel' => ['accent_color' => '#111111']];

        $response = $this->actingAs($admin)->putJson(
            route('admin.theme-builder.canvas.save', $theme),
            ['target' => 'header', 'blocks' => $blocks]
        );

        $response->assertStatus(422)->assertJsonStructure(['error', 'style_config_errors']);
        $this->assertSame('corporate_v1', $theme->fresh()->header_blocks[0]['props']['header_skin']);
    }

    public function test_ordinary_non_header_page_blocks_still_save_normally(): void
    {
        $theme = $this->themeWithHeader();
        $admin = $this->admin();

        $response = $this->actingAs($admin)->putJson(
            route('admin.theme-builder.canvas.save', $theme),
            [
                'target' => 'page',
                'page_key' => 'home',
                'blocks' => [['id' => 'h1', 'type' => 'heading', 'props' => ['text' => 'Updated Heading']]],
            ]
        );

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertSame('Updated Heading', $theme->fresh()->pages['home']['blocks'][0]['props']['text']);
    }
}
