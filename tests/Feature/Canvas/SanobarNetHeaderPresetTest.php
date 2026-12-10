<?php

namespace Tests\Feature\Canvas;

use App\Models\CanvasHeaderPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanobarNetHeaderPresetTest extends TestCase
{
    use RefreshDatabase;
    public function test_registers_sanobar_header_as_nav_header_base_preset(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertNotNull($preset);
        $this->assertSame('nav_header', $preset->blocks[0]['type'] ?? null);
        $this->assertSame('شروع رایگان', $preset->blocks[0]['props']['cta_text'] ?? null);
    }
    public function test_migration_is_idempotent_and_keeps_admin_values(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->update(['price' => 150000, 'access_type' => 'paid']);
        (require database_path('migrations/2026_12_10_120000_register_sanobar_net_full_fidelity_header.php'))->up();
        $preset = CanvasHeaderPreset::query()->where('slug', 'header-sanobar-net')->first();
        $this->assertSame(150000, (int) $preset->price);
        $this->assertSame('paid', $preset->access_type);
    }
}