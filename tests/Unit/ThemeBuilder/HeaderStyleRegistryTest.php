<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeBuilder;

use InvalidArgumentException;
use SaaSPlatform\ThemeRuntime\Header\HeaderConfigurationResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleManifest;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleManifestValidator;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleRegistry;
use SaaSPlatform\ThemeRuntime\Header\HeaderViewModel;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use Tests\TestCase;

final class HeaderStyleRegistryTest extends TestCase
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

    public function test_corporate_v1_is_registered_by_default_with_legacy_renderer_flag(): void
    {
        $manifest = HeaderStyleRegistry::get('corporate_v1');

        $this->assertInstanceOf(HeaderStyleManifest::class, $manifest);
        $this->assertSame('corporate_v1', $manifest->id);
        $this->assertSame('1.0.17', $manifest->version);
        $this->assertSame('nav_header', $manifest->baseType);
        $this->assertSame('header-corporate-v1', $manifest->presetSlug);
        $this->assertTrue($manifest->legacyRenderer);
        $this->assertTrue($manifest->isCompatibleWith(HeaderStyleCatalog::baseVersion()));

        // Accessible via aliases and HeaderStyleCatalog facade
        $this->assertSame($manifest, HeaderStyleCatalog::manifest('corporate_v1'));
        $this->assertSame($manifest, HeaderStyleCatalog::manifest('header-corporate-v1'));
        $this->assertSame($manifest, HeaderStyleCatalog::manifest('header:header-corporate-v1'));
    }

    public function test_validator_rejects_invalid_manifest_fields(): void
    {
        $result = HeaderStyleManifestValidator::validate([
            'id' => 'bad id!',
            'version' => 'not-semver',
            'base_type' => 'standalone_header',
            'base_compatibility' => 'INVALID',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertCount(4, $result['errors']);

        $this->expectException(InvalidArgumentException::class);
        HeaderStyleRegistry::registerFromArray([
            'id' => 'invalid_base',
            'version' => '1.0.0',
            'base_type' => 'custom_header_engine',
            'base_compatibility' => '^1.0',
        ]);
    }

    public function test_validator_rejects_content_keys_in_style_defaults(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['id'] = 'test_bad_content';
        $raw['style_defaults']['logo_text'] = 'نام جعلی';
        $raw['style_defaults']['nav_links'] = [['label' => 'خانه', 'url' => '/']];

        $result = HeaderStyleManifestValidator::validate($raw);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('logo_text', implode(' ', $result['errors']));
        $this->assertStringContainsString('nav_links', implode(' ', $result['errors']));
    }

    public function test_validator_rejects_forbidden_style_groups_and_invalid_panels(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['id'] = 'test_bad_inspector';
        $raw['inspector_controls'] = [
            'custom_accent' => [
                'type' => 'color',
                'label' => 'رنگ خاص',
                'panel' => 'custom_tab',
                'group' => 'هدر شرکتی شماره ۱',
            ],
        ];

        $result = HeaderStyleManifestValidator::validate($raw);

        $this->assertFalse($result['ok']);
        $joined = implode(' ', $result['errors']);
        $this->assertStringContainsString('invalid panel', $joined);
        $this->assertStringContainsString('forbidden style-named group', $joined);
    }

    public function test_validator_rejects_removing_base_capability(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $raw['id'] = 'test_remove_base';
        $raw['inspector_controls'] = [
            'show_search' => [
                'type' => 'boolean',
                'label' => 'جستجو',
                'panel' => 'content',
                'hidden' => true,
            ],
        ];

        $result = HeaderStyleManifestValidator::validate($raw);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('may not remove or hide', implode(' ', $result['errors']));
    }

    public function test_base_compatibility_constraints(): void
    {
        $this->assertTrue(HeaderStyleManifestValidator::matchesCompatibility('^1.0', '1.0.0'));
        $this->assertTrue(HeaderStyleManifestValidator::matchesCompatibility('^1.0', '1.5.2'));
        $this->assertFalse(HeaderStyleManifestValidator::matchesCompatibility('^1.0', '2.0.0'));
        $this->assertTrue(HeaderStyleManifestValidator::matchesCompatibility('1.0.*', '1.0.9'));
        $this->assertFalse(HeaderStyleManifestValidator::matchesCompatibility('1.0.*', '1.1.0'));
        $this->assertTrue(HeaderStyleManifestValidator::matchesCompatibility('>=1.0.0 <2.0.0', '1.2.0'));
        $this->assertFalse(HeaderStyleManifestValidator::matchesCompatibility('>=1.0.0 <2.0.0', '2.0.0'));
        $this->assertTrue(HeaderStyleManifestValidator::matchesCompatibility('1.0.0', '1.0.0'));
        $this->assertFalse(HeaderStyleManifestValidator::matchesCompatibility('1.0.0', '1.0.1'));

        $this->assertTrue(HeaderStyleRegistry::isCompatible('corporate_v1', '1.0.0'));
        $this->assertFalse(HeaderStyleRegistry::isCompatible('corporate_v1', '2.0.0'));
    }

    public function test_configuration_resolver_preserves_customer_content_and_filters_unknown_overrides(): void
    {
        $resolved = HeaderStyleCatalog::resolveConfiguration('corporate_v1', [
            'logo_text' => 'شرکت واقعی مشتری',
            'cta_text' => 'تماس با ما',
            'bg_color' => '#fafafa',
            'unknown_rogue_prop' => 'should-be-rejected',
        ]);

        $this->assertTrue($resolved['compatible']);
        $this->assertInstanceOf(HeaderViewModel::class, $resolved['view_model']);
        $this->assertSame([], $resolved['rejected_style_keys']);
        $this->assertSame(['unknown_rogue_prop'], $resolved['rejected_override_keys']);

        // Customer overrides win over style & base defaults
        $this->assertSame('شرکت واقعی مشتری', $resolved['resolved_props']['logo_text']);
        $this->assertSame('تماس با ما', $resolved['resolved_props']['cta_text']);
        $this->assertSame('#fafafa', $resolved['resolved_props']['bg_color']);

        // Style defaults fill untouched visual keys
        $this->assertSame(74, $resolved['resolved_props']['min_height']);
        $this->assertSame('#0d3470', $resolved['resolved_props']['cta_bg_color']);

        // Ownership classification
        $this->assertSame(HeaderConfigurationResolver::OWNER_BASE, $resolved['ownership']['header_skin']);
        $this->assertSame(HeaderConfigurationResolver::OWNER_CONTENT, $resolved['ownership']['logo_text']);
        $this->assertSame(HeaderConfigurationResolver::OWNER_STYLE, $resolved['ownership']['bg_color']);

        // ViewModel wraps HeaderDataResolver output
        $this->assertSame('corporate_v1', $resolved['view_model']->styleId);
        $this->assertSame('شرکت واقعی مشتری', $resolved['view_model']->brand()['name']);
    }

    public function test_effective_schema_keeps_all_base_controls_and_merges_valid_style_controls(): void
    {
        HeaderStyleRegistry::registerFromArray([
            'id' => 'custom_test_style',
            'version' => '1.0.0',
            'base_type' => 'nav_header',
            'base_compatibility' => '^1.0',
            'inspector_controls' => [
                'custom_test_accent' => [
                    'type' => 'color',
                    'label' => 'رنگ تأکید تست',
                    'panel' => 'style',
                    'group' => 'رنگ‌ها و کانتینر',
                    'default' => '#123456',
                ],
            ],
        ]);

        $baseSchema = SharedHeaderSchema::schema();
        $effective = HeaderStyleRegistry::effectiveSchema('custom_test_style');

        // Every single Base control remains present
        foreach (array_keys($baseSchema) as $baseKey) {
            $this->assertArrayHasKey($baseKey, $effective, "Base key {$baseKey} must remain in effective schema.");
        }

        // Style control merged into standard tab & group
        $this->assertArrayHasKey('custom_test_accent', $effective);
        $this->assertSame('style', $effective['custom_test_accent']['panel']);
        $this->assertSame('رنگ‌ها و کانتینر', $effective['custom_test_accent']['group']);
    }

    public function test_duplicate_manifest_id_is_rejected(): void
    {
        $raw = HeaderStyleRegistry::corporateV1Manifest();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already registered');
        HeaderStyleRegistry::registerFromArray($raw);
    }

    public function test_nested_style_config_data_path_validation(): void
    {
        $this->assertTrue(HeaderStyleManifestValidator::isValidStyleDataPath('style_config.panel.accent_color'));
        $this->assertTrue(HeaderStyleManifestValidator::isValidStyleDataPath('style_config.topbar.background'));
        $this->assertFalse(HeaderStyleManifestValidator::isValidStyleDataPath('logo_text'));
        $this->assertFalse(HeaderStyleManifestValidator::isValidStyleDataPath('props.logo_text'));
        $this->assertFalse(HeaderStyleManifestValidator::isValidStyleDataPath('style_config.__proto__.pollute'));
        $this->assertFalse(HeaderStyleManifestValidator::isValidStyleDataPath('style_config.constructor.x'));
        $this->assertFalse(HeaderStyleManifestValidator::isValidStyleDataPath('style_config.panel.logo_text'));
        $this->assertFalse(HeaderStyleManifestValidator::isValidStyleDataPath('style_config.a.b.c.d.e'));
    }

    public function test_corporate_v1_poc_control_resolves_nested_path_and_filters_unknown_paths(): void
    {
        $effective = HeaderStyleRegistry::effectiveSchema('corporate_v1');
        $this->assertArrayHasKey('corporate_v1_panel_accent', $effective);
        $this->assertSame('style', $effective['corporate_v1_panel_accent']['panel']);
        $this->assertSame('رنگ‌ها و کانتینر', $effective['corporate_v1_panel_accent']['group']);
        $this->assertSame('style_config.panel.accent_color', $effective['corporate_v1_panel_accent']['data_path']);

        $styleSchemas = HeaderStyleRegistry::styleInspectorSchemas();
        $this->assertArrayHasKey('corporate_v1', $styleSchemas);
        $this->assertArrayHasKey('corporate_v1_panel_accent', $styleSchemas['corporate_v1']['controls']);

        $resolved = HeaderStyleCatalog::resolveConfiguration('corporate_v1', [
            'logo_text' => 'مشتری واقعی',
            'style_config' => [
                'panel' => [
                    'accent_color' => '#1e40af',
                    'undeclared_leaf' => 'blocked',
                ],
                '__proto__' => ['pollute' => 'yes'],
            ],
        ]);

        $this->assertSame('#1e40af', HeaderConfigurationResolver::readByPath($resolved['resolved_props'], 'style_config.panel.accent_color'));
        $this->assertContains('style_config.panel.undeclared_leaf', $resolved['rejected_override_keys']);
        $this->assertContains('style_config.__proto__', $resolved['rejected_override_keys']);
        $this->assertSame('مشتری واقعی', $resolved['resolved_props']['logo_text']);
        $this->assertSame(HeaderConfigurationResolver::OWNER_STYLE, HeaderConfigurationResolver::ownershipOf('style_config.panel.accent_color'));

        // Single authoritative path: flat key of a data_path control must be rejected
        $flatRejected = HeaderStyleCatalog::resolveConfiguration('corporate_v1', [
            'corporate_v1_panel_accent' => '#ff0000',
        ]);
        $this->assertContains('corporate_v1_panel_accent', $flatRejected['rejected_override_keys']);
        $this->assertArrayNotHasKey('corporate_v1_panel_accent', $flatRejected['resolved_props']);

        // Nested empty object creation & read/write round trip
        $roundTrip = HeaderConfigurationResolver::writeByPath([], 'style_config.panel.accent_color', '#123456');
        $this->assertSame('#123456', HeaderConfigurationResolver::readByPath($roundTrip, 'style_config.panel.accent_color'));
    }

    public function test_incompatible_or_unregistered_manifest_falls_back_to_base_schema(): void
    {
        HeaderStyleRegistry::registerFromArray([
            'id' => 'future_v2_style',
            'version' => '1.0.0',
            'base_type' => 'nav_header',
            'base_compatibility' => '^2.0',
            'inspector_controls' => [
                'future_only_ctrl' => [
                    'type' => 'color',
                    'label' => 'آینده',
                    'panel' => 'style',
                    'group' => 'رنگ‌ها و کانتینر',
                    'data_path' => 'style_config.panel.future',
                ],
            ],
        ]);

        $effectiveFuture = HeaderStyleRegistry::effectiveSchema('future_v2_style');
        $this->assertArrayNotHasKey('future_only_ctrl', $effectiveFuture);
        $this->assertArrayNotHasKey('future_v2_style', HeaderStyleRegistry::styleInspectorSchemas());

        $effectiveUnknown = HeaderStyleRegistry::effectiveSchema('nonexistent_style');
        $this->assertSame(array_keys(SharedHeaderSchema::schema()), array_keys($effectiveUnknown));
    }

    public function test_existing_header_style_catalog_api_remains_backward_compatible(): void
    {
        $style = HeaderStyleCatalog::find('header-corporate-v1');
        $this->assertIsArray($style);
        $this->assertSame('corporate_v1', $style['key']);
        $this->assertSame('corporate_v1', HeaderStyleCatalog::renderSkin('corporate_v1'));
        $this->assertContains('logo_text', HeaderStyleCatalog::contentKeys());
        $this->assertArrayHasKey('default', HeaderStyleCatalog::baseOptions());
        $this->assertSame('1.0.0', HeaderStyleCatalog::baseVersion());
    }

    public function test_content_keys_are_unique_and_protect_customer_contact_cta_and_drawer_copy(): void
    {
        $contentKeys = HeaderStyleCatalog::contentKeys();
        // Zero duplicates (logo_badge_symbol duplication resolved)
        $this->assertSame(count($contentKeys), count(array_unique($contentKeys)));

        // Customer-owned contact, CTA icons, and mobile drawer copy are protected
        $mustProtect = [
            'phone',
            'cta_icon',
            'cta2_icon',
            'drawer_tagline',
            'drawer_cta_text',
            'drawer_cta_url',
            'drawer_cta2_text',
            'drawer_cta2_url',
            'nav_links',
            'logo_badge_symbol',
        ];
        foreach ($mustProtect as $key) {
            $this->assertContains($key, $contentKeys, "Expected {$key} in CONTENT_KEYS.");
            $this->assertFalse(HeaderStyleCatalog::isPatchKeyAllowed($key, 'corporate_v1'), "{$key} must not be patchable by styles.");
            $this->assertSame(HeaderConfigurationResolver::OWNER_CONTENT, HeaderConfigurationResolver::ownershipOf($key));
        }

        // Style-owned animation properties align with SharedHeaderSchema panel='style'
        foreach (['logo_animation', 'logo_animation_duration'] as $animKey) {
            $this->assertNotContains($animKey, $contentKeys, "{$animKey} is style-owned, not content-owned.");
            $this->assertSame(HeaderConfigurationResolver::OWNER_STYLE, HeaderConfigurationResolver::ownershipOf($animKey));
            $this->assertTrue(HeaderStyleCatalog::isPatchKeyAllowed($animKey, 'header-sanobar-net'));
        }

        // Verify full customer preservation including phone, icons, drawer, and mega menu
        $mega = [['title' => 'Col 1', 'items' => [['label' => 'Item A', 'url' => '/a']]]];
        $resolved = HeaderStyleCatalog::resolveConfiguration('corporate_v1', [
            'phone' => '021-88887777',
            'cta_icon' => 'phone',
            'cta2_icon' => 'user',
            'drawer_tagline' => 'شعار مشتری',
            'drawer_cta_text' => 'تماس فوری',
            'nav_links' => [['label' => 'خدمات', 'url' => '/s', 'has_mega' => true, 'mega_columns' => $mega]],
        ]);
        $this->assertSame('021-88887777', $resolved['resolved_props']['phone']);
        $this->assertSame('phone', $resolved['resolved_props']['cta_icon']);
        $this->assertSame('user', $resolved['resolved_props']['cta2_icon']);
        $this->assertSame('شعار مشتری', $resolved['resolved_props']['drawer_tagline']);
        $this->assertSame('تماس فوری', $resolved['resolved_props']['drawer_cta_text']);
        $this->assertSame($mega, $resolved['resolved_props']['nav_links'][0]['mega_columns']);
    }
}
