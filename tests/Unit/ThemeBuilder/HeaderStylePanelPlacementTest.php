<?php

namespace Tests\Unit\ThemeBuilder;

use App\Services\ThemeBuilder\BlockRenderer;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use Tests\TestCase;

/**
 * Architecture directive 1: every appearance field of the header (glow
 * auras, icon sizes, mobile drawer dimensions) lives in the Style tab of
 * the Inspector, never in content — and the phone element's click-to-
 * inspect style target points at its own phone_glow_enabled field.
 */
class HeaderStylePanelPlacementTest extends TestCase
{
    private const STYLE_FIELDS = [
        'phone_glow_enabled',
        'phone_glow_color',
        'cta_glow_enabled',
        'cta_glow_color',
        'mobile_glow_enabled',
        'mobile_glow_color',
        'social_icon_size',
        'mobile_drawer_width',
        'mobile_drawer_height',
    ];

    private function schema(): array
    {
        return BlockRegistry::all()['nav_header']['schema'];
    }

    public function test_every_appearance_field_is_declared_in_the_style_tab(): void
    {
        $schema = $this->schema();

        foreach (self::STYLE_FIELDS as $field) {
            $this->assertArrayHasKey($field, $schema, "{$field} missing from the nav_header schema");
            $this->assertSame('style', $schema[$field]['panel'], "{$field} must sit in the Style tab");
        }
    }

    public function test_the_style_groups_of_the_moved_fields_are_contiguous(): void
    {
        $schema = $this->schema();
        // Contiguity is per tab: the Inspector renders one panel at a time, so
        // a Style section may sit between two Content sections in schema order
        // (the CTA's style group follows the CTA's content fields).
        $byPanel = [];
        foreach ($schema as $key => $field) {
            $byPanel[$field['panel'] ?? 'content'][] = $field['group'] ?? null;
        }
        foreach ($byPanel as $panel => $groups) {
            $runs = [];
            foreach ($groups as $group) {
                if (end($runs) !== $group) {
                    $runs[] = $group;
                }
            }
            $this->assertSame(array_values(array_unique($runs)), $runs, "group contiguity broken in the {$panel} tab");
        }

        // All three glow families live under the same style groups as their
        // siblings so the sidebar never fragments.
        $this->assertSame($schema['phone_glow_enabled']['group'], $schema['phone_glow_color']['group']);
        $this->assertSame($schema['cta_glow_enabled']['group'], $schema['cta_glow_color']['group']);
        $this->assertSame($schema['mobile_glow_enabled']['group'], $schema['mobile_glow_color']['group']);
        $this->assertSame($schema['mobile_glow_enabled']['group'], $schema['mobile_drawer_width']['group']);
        $this->assertSame('style', $schema['mobile_glow_enabled']['panel']);
    }

    public function test_the_phone_element_targets_the_phone_glow_control_in_the_style_tab(): void
    {
        $renderer = new BlockRenderer();
        $renderer->setContext(['editor_mode' => true]);
        $html = $renderer->renderBlock([
            'type' => 'nav_header',
            'id' => 'b1',
            'props' => [
                'phone' => '09121234567',
                'phone_glow_enabled' => true,
                'phone_glow_color' => '#0d9488',
            ],
        ]);

        $this->assertStringContainsString('data-tb-target-style="phone_glow_enabled"', $html);
        $this->assertStringContainsString('data-tb-inspector-target="phone"', $html);
    }
}
