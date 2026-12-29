<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeBuilder;

use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderConfigurationResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;
use Tests\TestCase;

final class HeaderStyleConfigValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HeaderStyleRegistry::reset();
    }

    protected function tearDown(): void
    {
        HeaderStyleRegistry::reset();
        parent::tearDown();
    }

    public function test_valid_declared_style_path_is_accepted(): void
    {
        $blocks = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'corporate_v1',
                'logo_text' => 'شرکت مشتری',
                'style_config' => [
                    'panel' => ['accent_color' => '#1e40af'],
                ],
            ],
        ]];

        $result = HeaderConfigurationResolver::validateStyleConfigForBlocks($blocks);
        $this->assertTrue($result['ok']);
        $this->assertSame([], $result['errors']);
    }

    public function test_undeclared_style_path_is_rejected(): void
    {
        $blocks = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'corporate_v1',
                'style_config' => [
                    'panel' => ['unknown_key' => '#fff'],
                ],
            ],
        ]];

        $result = HeaderConfigurationResolver::validateStyleConfigForBlocks($blocks);
        $this->assertFalse($result['ok']);
        $this->assertSame('style_config.panel.unknown_key', $result['errors'][0]['path']);
    }

    public function test_content_owned_and_forbidden_keys_and_deep_paths_are_rejected(): void
    {
        $blocks = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'corporate_v1',
                'style_config' => [
                    'panel' => ['logo_text' => 'hacked'],
                    '__proto__' => ['pollute' => 'yes'],
                    'constructor' => ['x' => 'y'],
                    'a' => ['b' => ['c' => ['d' => 'too-deep']]],
                ],
            ],
        ]];

        $result = HeaderConfigurationResolver::validateStyleConfigForBlocks($blocks);
        $this->assertFalse($result['ok']);
        $paths = array_column($result['errors'], 'path');
        $this->assertContains('style_config.panel.logo_text', $paths);
        $this->assertContains('style_config.__proto__', $paths);
        $this->assertContains('style_config.constructor', $paths);
    }

    public function test_invalid_value_type_is_rejected(): void
    {
        $blocks = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'corporate_v1',
                'style_config' => [
                    'panel' => ['accent_color' => ['not-a-color-string']],
                ],
            ],
        ]];

        $result = HeaderConfigurationResolver::validateStyleConfigForBlocks($blocks);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('field type', $result['errors'][0]['reason']);
    }

    public function test_unregistered_and_incompatible_style_ids_are_rejected(): void
    {
        $unregistered = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'default',
                'style_config' => ['panel' => ['accent_color' => '#000']],
            ],
        ]];
        $this->assertFalse(HeaderConfigurationResolver::validateStyleConfigForBlocks($unregistered)['ok']);

        HeaderStyleRegistry::registerFromArray([
            'id' => 'future_incompatible_style',
            'version' => '1.0.0',
            'base_type' => 'nav_header',
            'base_compatibility' => '^2.0',
            'inspector_controls' => [
                'future_accent' => [
                    'type' => 'color',
                    'label' => 'آینده',
                    'panel' => 'style',
                    'group' => 'رنگ‌ها و کانتینر',
                    'data_path' => 'style_config.panel.accent_color',
                ],
            ],
        ]);

        $incompatible = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'future_incompatible_style',
                'style_config' => ['panel' => ['accent_color' => '#000']],
            ],
        ]];
        $result = HeaderConfigurationResolver::validateStyleConfigForBlocks($incompatible);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('not registered', $result['errors'][0]['reason']);
    }

    public function test_entitlement_violation_is_rejected_and_non_style_config_blocks_pass(): void
    {
        $entitlements = SiteAssetEntitlements::none();
        HeaderStyleRegistry::registerFromArray([
            'id' => 'glass_nimbus',
            'version' => '1.0.0',
            'base_type' => 'nav_header',
            'base_compatibility' => '^1.0',
            'grant' => 'header:header-glass-nimbus',
            'inspector_controls' => [
                'glass_accent' => [
                    'type' => 'color',
                    'label' => 'تأکید شیشه‌ای',
                    'panel' => 'style',
                    'group' => 'رنگ‌ها و کانتینر',
                    'data_path' => 'style_config.panel.glass_accent',
                ],
            ],
        ]);

        $blocked = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'glass_nimbus',
                'style_config' => ['panel' => ['glass_accent' => '#fff']],
            ],
        ]];
        $result = HeaderConfigurationResolver::validateStyleConfigForBlocks($blocked, $entitlements);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('not entitled', $result['errors'][0]['reason']);

        // Regular header without style_config passes untouched
        $regular = [[
            'id' => 'hdr-2',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'default',
                'logo_text' => 'هدر معمولی',
            ],
        ]];
        $this->assertTrue(HeaderConfigurationResolver::validateStyleConfigForBlocks($regular, $entitlements)['ok']);
    }

    public function test_non_array_style_config_and_nested_children_are_validated(): void
    {
        $nonArray = [[
            'id' => 'hdr-1',
            'type' => 'nav_header',
            'props' => [
                'header_skin' => 'corporate_v1',
                'style_config' => 'invalid-string',
            ],
        ]];
        $this->assertFalse(HeaderConfigurationResolver::validateStyleConfigForBlocks($nonArray)['ok']);

        $nested = [[
            'id' => 'sec-1',
            'type' => 'section',
            'children' => [[
                'id' => 'hdr-nested',
                'type' => 'nav_header',
                'props' => [
                    'header_skin' => 'corporate_v1',
                    'style_config' => ['panel' => ['undeclared' => 'bad']],
                ],
            ]],
        ]];
        $nestedResult = HeaderConfigurationResolver::validateStyleConfigForBlocks($nested);
        $this->assertFalse($nestedResult['ok']);
        $this->assertSame('hdr-nested', $nestedResult['errors'][0]['block_id']);
    }
}
