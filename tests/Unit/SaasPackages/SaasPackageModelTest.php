<?php

namespace Tests\Unit\SaasPackages;

use App\Helpers\AdminMenu;
use App\Models\SaasPackage;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use Tests\TestCase;

class SaasPackageModelTest extends TestCase
{
    public function test_effective_price_prefers_a_lower_discount_price(): void
    {
        $package = new SaasPackage(['price' => 1_000_000, 'discount_price' => 800_000]);

        $this->assertSame(800_000, $package->effective_price);
        $this->assertTrue($package->has_discount);
        $this->assertSame(20, $package->discount_percent);
    }

    public function test_discount_equal_to_or_above_price_is_ignored(): void
    {
        $package = new SaasPackage(['price' => 500_000, 'discount_price' => 500_000]);

        $this->assertSame(500_000, $package->effective_price);
        $this->assertFalse($package->has_discount);
        $this->assertSame(0, $package->discount_percent);
    }

    public function test_feature_list_filters_empty_entries(): void
    {
        $package = new SaasPackage(['features' => ['طراحی واکنش‌گرا', '', '  ', 'پشتیبانی']]);

        $this->assertSame(['طراحی واکنش‌گرا', 'پشتیبانی'], $package->feature_list);
    }

    public function test_canonical_canvas_block_requires_the_saas_packages_module(): void
    {
        $definition = BlockRegistry::all()['module:saas_packages_grid'] ?? null;

        $this->assertIsArray($definition);
        $this->assertSame('saas_packages', $definition['requires']);
        $this->assertArrayHasKey('category_slug', $definition['schema']);
        $this->assertArrayHasKey('highlight_color', $definition['schema']);
    }

    public function test_admin_sidebar_exposes_the_unified_packages_module_and_hides_support_plans(): void
    {
        $this->assertArrayNotHasKey('support_plans', AdminMenu::MENU_KEYS);
        $this->assertArrayHasKey('saas_packages', AdminMenu::MENU_KEYS);
        $this->assertSame('admin.saas-packages.packages.index', AdminMenu::getRoute('saas_packages'));
    }
}
