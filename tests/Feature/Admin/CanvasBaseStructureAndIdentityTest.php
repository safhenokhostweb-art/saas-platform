<?php

namespace Tests\Feature\Admin;

use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasSectionPreset;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\BlockRenderer;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureRegistry;
use SaaSPlatform\ThemeRuntime\Canvas\BlockCatalog;
use SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;
use Tests\TestCase;

class CanvasBaseStructureAndIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_base_structure_registry_defines_distinct_ids_and_display_names(): void
    {
        $all = BaseStructureRegistry::all();

        $this->assertSame('base:header', $all['header']['base_id']);
        $this->assertSame('base:footer', $all['footer']['base_id']);
        $this->assertSame('base:section', $all['section']['base_id']);
        $this->assertSame('base:mobile-bottom-bar', $all['mobile_bottom_bar']['base_id']);
        $this->assertSame('base:button-list', $all['button_list']['base_id']);
        $this->assertSame('base:icon-list', $all['icon_list']['base_id']);

        $ids = array_column($all, 'base_id');
        $this->assertCount(count(array_unique($ids)), $ids, 'Every base structure must have a distinct base_id.');

        $formattedBase = BaseStructureRegistry::formatDisplayName('هدر پایه حرفه‌ای', 'base:header', true);
        $this->assertStringContainsString('ساختار پایه', $formattedBase);
        $this->assertStringContainsString('[base:header]', $formattedBase);
        $this->assertSame($formattedBase, BaseStructureRegistry::formatDisplayName($formattedBase, 'base:header', true));

        $formattedAsset = BaseStructureRegistry::formatDisplayName('هدر شیشه‌ای مدرن', 'header:header-glass-nimbus', false);
        $this->assertStringNotContainsString('ساختار پایه', $formattedAsset);
        $this->assertStringContainsString('[header:header-glass-nimbus]', $formattedAsset);
    }

    public function test_empty_zones_fall_back_to_base_structure_blocks(): void
    {
        $headerBlocks = BaseStructureRegistry::ensureZoneHasBaseStructure([], 'header');
        $this->assertCount(1, $headerBlocks);
        $this->assertSame('nav_header', $headerBlocks[0]['type']);
        $this->assertSame('base:header', $headerBlocks[0]['base_id']);
        $this->assertTrue($headerBlocks[0]['is_base_structure']);

        $footerBlocks = BaseStructureRegistry::ensureZoneHasBaseStructure([], 'footer');
        $this->assertCount(1, $footerBlocks);
        $this->assertSame('nav_footer', $footerBlocks[0]['type']);
        $this->assertSame('base:footer', $footerBlocks[0]['base_id']);

        $sectionBlocks = BaseStructureRegistry::ensureZoneHasBaseStructure([], 'section');
        $this->assertCount(1, $sectionBlocks);
        $this->assertSame('section', $sectionBlocks[0]['type']);
        $this->assertSame('base:section', $sectionBlocks[0]['base_id']);
    }

    public function test_registries_and_catalogs_expose_unique_ids_and_display_names(): void
    {
        $blocks = BlockRegistry::forTheme();
        $this->assertSame('base:header', $blocks['nav_header']['unique_id']);
        $this->assertTrue($blocks['nav_header']['is_base_structure']);
        $this->assertStringContainsString('[base:header]', $blocks['nav_header']['display_label']);
        $this->assertStringContainsString('ساختار پایه', $blocks['nav_header']['display_label']);

        $this->assertSame('block:heading', $blocks['heading']['unique_id']);
        $this->assertFalse($blocks['heading']['is_base_structure']);
        $this->assertStringContainsString('[block:heading]', $blocks['heading']['display_label']);

        $catalog = BlockCatalog::all();
        foreach ($catalog as $key => $preset) {
            $this->assertSame('catalog:' . $key, $preset['unique_id']);
            $this->assertStringContainsString('[catalog:' . $key . ']', $preset['display_label']);
        }

        $templates = TemplateLibrary::list();
        $this->assertNotEmpty($templates);
        foreach ($templates as $tpl) {
            $this->assertSame($tpl['id'], $tpl['unique_id']);
            $this->assertStringContainsString('[' . $tpl['id'] . ']', $tpl['display_name']);
        }

        $headerStyles = HeaderStyleCatalog::all();
        $this->assertSame('base:header', $headerStyles['default']['unique_id']);
        $this->assertTrue($headerStyles['default']['is_base_structure']);
        $this->assertStringContainsString('ساختار پایه', $headerStyles['default']['display_title']);

        $footerStyles = FooterStyleCatalog::all();
        $this->assertSame('base:footer', $footerStyles['default']['unique_id']);

        $sectionStyles = SectionStyleCatalog::all();
        $this->assertSame('base:section', $sectionStyles['default']['unique_id']);
    }

    public function test_block_renderer_emits_base_and_asset_identity_attributes_and_mobile_bottom_bar_css(): void
    {
        $renderer = new BlockRenderer();
        $html = $renderer->renderBlocks([
            [
                'id' => 'hdr-1',
                'type' => 'nav_header',
                'props' => [
                    'logo_text' => 'سایت تست',
                    'mobile_bottom_bar_enable' => true,
                    'mobile_bottom_bar_bg' => '#112233',
                    'mobile_bottom_bar_custom_css' => '.tb-mobile-bottom-bar { border-top-width: 2px; }',
                    'mobile_bottom_bar_items' => [
                        ['label' => 'خانه', 'url' => '/', 'icon' => 'home'],
                        ['label' => 'فروشگاه', 'url' => '/shop', 'icon' => 'shopping-bag'],
                    ],
                ],
            ],
        ]);

        $this->assertStringContainsString('data-tb-base-id="base:header"', $html);
        $this->assertStringContainsString('data-tb-asset-id="base:header"', $html);
        $this->assertStringContainsString('data-tb-base-id="base:mobile-bottom-bar"', $html);
        $this->assertStringContainsString('data-tb-asset-id="base:mobile-bottom-bar"', $html);
        $this->assertStringContainsString('--tb-mbb-bg:#112233', $html);
        $this->assertStringContainsString('data-tb-mbb-css="tb-hdr-1-mbb"', $html);
    }

    public function test_base_structure_presets_are_protected_from_single_and_bulk_deletion(): void
    {
        $admin = User::create([
            'mobile' => '0912' . random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'is_admin' => true,
            'is_active' => true,
        ]);
        if ($role = Role::where('slug', Role::SUPER_ADMIN)->first()) {
            $admin->roles()->attach($role->id);
        }
        $this->actingAs($admin);

        if (Schema::hasTable('canvas_header_presets')) {
            $baseHeader = CanvasHeaderPreset::firstOrCreate(
                ['slug' => 'header-classic-default'],
                [
                    'title' => 'هدر کلاسیک (پیش‌فرض)',
                    'category_label' => 'ناوبری پایه',
                    'access_type' => 'free',
                    'price' => 0,
                    'current_version' => '1.0.0',
                    'is_active' => true,
                ]
            );

            $resp = $this->delete(route('admin.canvas-assets.header-presets.destroy', $baseHeader));
            $resp->assertRedirect();
            $resp->assertSessionHas('error');
            $this->assertDatabaseHas('canvas_header_presets', ['slug' => 'header-classic-default']);

            $bulk = $this->post(route('admin.canvas-assets.assets.bulk-destroy'), [
                'asset_kind' => 'header',
                'ids' => [$baseHeader->id],
            ]);
            $bulk->assertRedirect();
            $this->assertDatabaseHas('canvas_header_presets', ['slug' => 'header-classic-default']);
        }

        if (Schema::hasTable('canvas_footer_presets')) {
            $baseFooter = CanvasFooterPreset::firstOrCreate(
                ['slug' => 'footer-classic-default'],
                [
                    'title' => 'فوتر پایه حرفه‌ای',
                    'category_label' => 'فوتر پایه',
                    'access_type' => 'free',
                    'price' => 0,
                    'current_version' => '1.0.0',
                    'is_active' => true,
                ]
            );

            $this->delete(route('admin.canvas-assets.footer-presets.destroy', $baseFooter))
                ->assertSessionHas('error');
            $this->assertDatabaseHas('canvas_footer_presets', ['slug' => 'footer-classic-default']);
        }

        if (Schema::hasTable('canvas_section_presets')) {
            $baseSection = CanvasSectionPreset::firstOrCreate(
                ['slug' => 'section-default'],
                [
                    'title' => 'سکشن پایه',
                    'category_label' => 'عمومی',
                    'access_type' => 'free',
                    'price' => 0,
                    'current_version' => '1.0.0',
                    'is_active' => true,
                ]
            );

            $this->delete(route('admin.canvas-assets.section-presets.destroy', $baseSection))
                ->assertSessionHas('error');
            $this->assertDatabaseHas('canvas_section_presets', ['slug' => 'section-default']);
        }
    }

    public function test_saas_canvas_editor_starts_with_all_property_accordions_collapsed(): void
    {
        $canvasSource = file_get_contents(resource_path('views/admin/theme-builder/canvas.blade.php'));
        $this->assertIsString($canvasSource);
        $this->assertStringContainsString('openInspectorGroups: {}', $canvasSource);
        $this->assertStringContainsString('styleSection: { typography: false, colors: false, spacing: false, border: false, shadow: false, opacity: false }', $canvasSource);
        $this->assertStringContainsString('isProtectedBaseBlock(', $canvasSource);
        $this->assertStringContainsString('blockDisplayTitle(', $canvasSource);
    }
}
