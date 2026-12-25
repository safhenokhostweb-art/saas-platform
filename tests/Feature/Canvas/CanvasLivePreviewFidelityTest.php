<?php

namespace Tests\Feature\Canvas;

use App\Models\Role;
use App\Models\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanvasLivePreviewFidelityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $role = Role::firstOrCreate(
            ['slug' => Role::SUPER_ADMIN],
            ['name' => 'Super Admin', 'guard_name' => 'web']
        );
        $admin->roles()->syncWithoutDetaching([$role->id]);

        return $admin;
    }

    public function test_render_block_ajax_returns_full_fidelity_html_with_runtime_and_all_var_replacements(): void
    {
        $admin = $this->admin();
        $theme = Theme::query()->create([
            'name' => 'Fidelity Theme',
            'slug' => 'fidelity-theme-' . uniqid(),
            'is_active' => true,
        ]);

        $html = '<div class="hero"><a class="cta" href="/old">Old</a><span class="mm-12__avatar">SR</span></div>';
        $css = '.hero{--brand: #222; color:var(--brand);background:var(--brand);} .mm-12__avatar{--brand: #111;}';
        $js = 'document.querySelector(".cta").dataset.ready = "1"; return function(){};';

        $response = $this->actingAs($admin)->postJson(route('admin.theme-builder.canvas.render-block', ['theme' => $theme]), [
            'block' => [
                'id' => 'blk1',
                'type' => 'section',
                'props' => [
                    'custom_render_mode' => 'full_fidelity',
                    'custom_html' => $html,
                    'custom_css' => $css,
                    'custom_js' => $js,
                    'custom_css_vars' => [['name' => '--brand', 'value' => '#ff0000']],
                    'custom_links' => [['index' => 0, 'text' => 'New', 'href' => '/new']],
                    'prism_avatar_text' => 'FA',
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('descriptor.is_full_fidelity', true);
        $response->assertJsonPath('descriptor.css_vars.0.value', '#ff0000');
        $response->assertJsonPath('descriptor.links.0.href', '/new');
        $out = (string) $response->json('html');
        $this->assertStringContainsString('data-tb-custom-asset="1"', $out);
        $this->assertStringContainsString('data-tb-custom-asset-runtime="1"', $out);
        $this->assertStringContainsString('window.__tbRunCustomAsset', $out);
        $this->assertStringContainsString('window.TBFidelityRuntime', $out);
        $this->assertStringContainsString('href="/new"', $out);
        $this->assertStringContainsString('>New<', $out);
        $this->assertStringContainsString('>FA<', $out);
        $this->assertSame(2, substr_count($out, '--brand: #ff0000;'));
    }
}
