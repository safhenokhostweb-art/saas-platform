<?php

namespace Tests\Feature\Admin;

use SaaSPlatform\ThemeRuntime\Canvas\CanvasHostCapabilities;
use Tests\TestCase;

/**
 * Phase 2 (Axis 1, part A) — the platform and the tenant render the ONE
 * theme-runtime editor surface; host differences are capabilities, not
 * forked views.
 */
class CanvasHostCapabilitiesTest extends TestCase
{
    public function test_platform_editor_passes_the_full_capability_set(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Admin/ThemeCanvasController.php'));
        $host = file_get_contents(app_path('Services/ThemeBuilder/SaasThemeCanvasHost.php'));

        $this->assertStringContainsString('SaasThemeCanvasHost', $controller);
        $this->assertStringContainsString('$this->host->capabilities()', $controller);
        $this->assertStringContainsString('CanvasHostContract', $host);
        $this->assertStringContainsString('CanvasHostCapabilities::platform()', $host);
    }

    public function test_bootstrap_exposes_capabilities_before_structural_services(): void
    {
        $bootstrap = file_get_contents(
            base_path('packages/saas-platform/modules/theme-runtime/resources/views/canvas/editor-bootstrap.blade.php')
        );

        $capabilities = strpos($bootstrap, "@include('theme-runtime::canvas.capabilities')");
        $runtime = strpos($bootstrap, "@include('theme-runtime::canvas.runtime')");
        $services = strpos($bootstrap, '@foreach($canvasStructuralServices');

        $this->assertNotFalse($capabilities);
        $this->assertNotFalse($runtime);
        $this->assertLessThan($runtime, $capabilities);
        $this->assertGreaterThan($runtime, $services);
    }

    public function test_capability_partial_renders_the_platform_and_tenant_flag_sets(): void
    {
        $platform = view('theme-runtime::canvas.capabilities', [
            'canvasCapabilities' => CanvasHostCapabilities::platform(),
        ])->render();

        $tenant = view('theme-runtime::canvas.capabilities', [
            'canvasCapabilities' => CanvasHostCapabilities::tenant(),
        ])->render();

        $this->assertStringContainsString('window.CanvasCapabilities', $platform);
        $this->assertStringContainsString('"data_binding":true', $platform);
        $this->assertStringContainsString('"data_binding":false', $tenant);
    }

    public function test_structural_and_section_library_partials_live_in_theme_runtime(): void
    {
        $canvas = base_path('packages/saas-platform/modules/theme-runtime/resources/views/canvas');

        $this->assertFileExists($canvas . '/structural-services.blade.php');
        $this->assertFileExists($canvas . '/section-library.blade.php');
        $this->assertFileExists($canvas . '/repeater.blade.php');
        $this->assertFileExists($canvas . '/css-contract.blade.php');

        // The host-specific copies were deleted; the package is the only source.
        $hostPartials = resource_path('views/admin/theme-builder/partials');
        $this->assertFileDoesNotExist($hostPartials . '/canvas-structural-services.blade.php');
        $this->assertFileDoesNotExist($hostPartials . '/canvas-repeater.blade.php');
        $this->assertFileDoesNotExist($hostPartials . '/canvas-section-library.blade.php');
        $this->assertFileDoesNotExist($hostPartials . '/canvas-css-contract.blade.php');
        $this->assertFileExists($canvas . '/editor.blade.php');
        $this->assertFileExists($canvas . '/motion-inspector.blade.php');
    }

    public function test_canvas_host_contract_and_motion_picker_capability(): void
    {
        $this->assertTrue(interface_exists(\SaaSPlatform\ThemeRuntime\Canvas\CanvasHostContract::class));
        $this->assertFalse(CanvasHostCapabilities::allows(CanvasHostCapabilities::platform(), CanvasHostCapabilities::MOTION_PICKER));
        $this->assertTrue(CanvasHostCapabilities::allows(CanvasHostCapabilities::tenant(), CanvasHostCapabilities::MOTION_PICKER));

        $canvasView = file_get_contents(resource_path('views/admin/theme-builder/canvas.blade.php'));
        $this->assertStringContainsString("@component('theme-runtime::canvas.editor'", $canvasView);
        $this->assertStringContainsString("@include('theme-runtime::canvas.motion-inspector')", $canvasView);
    }
}
