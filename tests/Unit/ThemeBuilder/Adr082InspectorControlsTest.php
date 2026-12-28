<?php

namespace Tests\Unit\ThemeBuilder;

use App\Services\ThemeBuilder\BlockRenderer;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;
use SaaSPlatform\ThemeRuntime\Layout\LayoutContract;
use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;
use SaaSPlatform\ThemeRuntime\Widget\WidgetSchemaContract;
use Tests\TestCase;

/**
 * ADR-082: the Elementor-grade Inspector vocabulary — explicit tabs
 * (`panel`), `condition`, per-device values (`responsive`), Normal / Hover /
 * Active (`state_group`), the range / spacing / typography / shadow
 * controls, `editor.hideGenericStyle` — and the 768px mobile breakpoint.
 */
class Adr082InspectorControlsTest extends TestCase
{
    private const BASE = ['name' => 'W', 'category' => 'content', 'icon' => 'box', 'defaultProps' => []];

    private static function field(array $extra = []): array
    {
        return ['type' => 'string', 'label' => 'A'] + $extra;
    }

    // ── Contract ──────────────────────────────────────────────────────

    public function test_the_whole_registry_meets_the_extended_contract(): void
    {
        $this->assertSame([], WidgetSchemaContract::violations(BlockRegistry::all()));
    }

    public function test_the_contract_names_each_new_kind_of_drift(): void
    {
        $state = fn (string $s, array $x = []) => ['type' => 'color', 'label' => $s, 'state_group' => 'menu', 'state' => $s] + $x;
        $cases = [
            'w.a: panel must be one of content/style/advanced' => ['a' => self::field(['panel' => 'responsive'])],
            'w.a: condition must map field names to values' => ['a' => self::field(['condition' => ['b']]), 'b' => self::field()],
            "w.a: condition references unknown field 'zz'" => ['a' => self::field(['condition' => ['zz' => true]])],
            'w.a: condition cannot depend on the field itself' => ['a' => self::field(['condition' => ['a!' => '']])],
            "w.a: condition value for 'b' must be a scalar or a list of scalars" => ['a' => self::field(['condition' => ['b' => [['x']]]]), 'b' => self::field()],
            'w.a: responsive is supported on number/range/select/spacing/typography only' => ['a' => ['type' => 'color', 'label' => 'A', 'responsive' => true]],
            "w.a: 'a_mobile' is this responsive field's mobile value and cannot be a field of its own" => ['a' => ['type' => 'range', 'label' => 'A', 'responsive' => true], 'a_mobile' => ['type' => 'range', 'label' => 'M']],
            'w.a: mobile_default applies to responsive fields only' => ['a' => ['type' => 'range', 'label' => 'A', 'mobile_default' => 3]],
            'w.a: units must be a list of px/rem/em/%/vw/vh' => ['a' => ['type' => 'range', 'label' => 'A', 'units' => ['pt']]],
            'w.a: unit is not one of its units' => ['a' => ['type' => 'range', 'label' => 'A', 'units' => ['px', '%'], 'unit' => 'rem']],
            'w.a: min must be below max' => ['a' => ['type' => 'range', 'label' => 'A', 'min' => 10, 'max' => 10]],
            'w.a: state needs a state_group' => ['a' => self::field(['state' => 'hover'])],
            "w: state_group 'menu' needs at least two states" => ['a' => $state('normal')],
            "w: state_group 'menu' has no normal state" => ['a' => $state('hover'), 'b' => $state('active')],
            "w: state_group 'menu' repeats a state" => ['a' => $state('normal'), 'b' => $state('normal')],
            "w: state_group 'menu' fields must be adjacent" => ['a' => $state('normal'), 'x' => self::field(), 'b' => $state('hover')],
            "w: state_group 'menu' spans several tabs or sections" => ['a' => $state('normal'), 'b' => $state('hover', ['panel' => 'style'])],
            'w.b: state must be one of normal/hover/active' => ['a' => $state('normal'), 'b' => $state('focus')],
        ];
        foreach ($cases as $expected => $schema) {
            $violations = WidgetSchemaContract::definitionViolations('w', self::BASE + ['schema' => $schema]);
            $this->assertContains($expected, $violations, $expected . ' — got: ' . implode(' | ', $violations));
        }

        $hidden = WidgetSchemaContract::definitionViolations('w', self::BASE + ['schema' => [], 'editor' => ['hideGenericStyle' => ['colors', 'glow']]]);
        $this->assertContains('w: editor.hideGenericStyle must be true or a list of typography/colors/spacing/border/shadow/opacity', $hidden);
    }

    public function test_a_complete_header_style_schema_is_valid(): void
    {
        $schema = [
            'show_search' => ['type' => 'boolean', 'label' => 'S', 'default' => false],
            'search_mode' => ['type' => 'select', 'label' => 'M', 'options' => ['input' => 'I', 'icon' => 'C'], 'default' => 'input', 'condition' => ['show_search' => true]],
            'logo_height' => ['type' => 'range', 'label' => 'H', 'unit' => 'px', 'min' => 16, 'max' => 120, 'default' => 40, 'mobile_default' => 32, 'responsive' => true],
            'logo_max_width' => ['type' => 'range', 'label' => 'W', 'units' => ['px', '%'], 'unit' => 'px', 'default' => 224, 'unit_limits' => ['%' => ['min' => 0, 'max' => 100]]],
            'padding' => ['type' => 'spacing', 'label' => 'P', 'panel' => 'style', 'responsive' => true],
            'menu_typography' => ['type' => 'typography', 'label' => 'T', 'panel' => 'style', 'group' => 'منو', 'responsive' => true],
            'menu_color' => ['type' => 'color', 'label' => 'C', 'panel' => 'style', 'group' => 'منو', 'state_group' => 'menu_colors', 'state' => 'normal'],
            'menu_color_hover' => ['type' => 'color', 'label' => 'C', 'panel' => 'style', 'group' => 'منو', 'state_group' => 'menu_colors', 'state' => 'hover'],
            'menu_color_active' => ['type' => 'color', 'label' => 'C', 'panel' => 'style', 'group' => 'منو', 'state_group' => 'menu_colors', 'state' => 'active'],
            'shadow' => ['type' => 'shadow', 'label' => 'S', 'panel' => 'style'],
            'sticky' => ['type' => 'boolean', 'label' => 'St', 'panel' => 'advanced', 'default' => false],
        ];
        $definition = self::BASE + ['schema' => $schema, 'editor' => ['hideGenericStyle' => true], 'defaultProps' => ['logo_height_mobile' => 30]];
        $this->assertSame([], WidgetSchemaContract::definitionViolations('w', $definition), 'a responsive device key may be a default prop');

        $normalized = InspectorFieldRegistry::normalizeDefinition($definition);
        $this->assertSame(array_keys(InspectorFieldRegistry::GENERIC_STYLE_SECTIONS), $normalized['editor']['hideGenericStyle']);
        $this->assertSame('style', $normalized['schema']['menu_color']['panel'], 'declared panels are kept');
        $this->assertSame('content', $normalized['schema']['logo_height']['panel']);
        $this->assertSame('shadow', $normalized['schema']['shadow']['control']);
        $this->assertSame('range', $normalized['schema']['logo_height']['control']);
        $this->assertTrue($normalized['schema']['logo_height']['responsive']);
    }

    // ── Normalisation ─────────────────────────────────────────────────

    public function test_a_field_without_a_panel_stays_in_the_content_tab_whatever_its_type(): void
    {
        foreach (['color', 'spacing', 'typography', 'alignment', 'shadow'] as $type) {
            $this->assertSame('content', InspectorFieldRegistry::normalizeField('a', ['type' => $type])['panel'], $type);
        }
        $this->assertSame([], InspectorFieldRegistry::normalizeDefinition(['schema' => []])['editor']['hideGenericStyle']);
        $this->assertSame(['colors'], InspectorFieldRegistry::normalizeHiddenStyleSections(['colors', 'bogus']));
    }

    public function test_responsive_values_inherit_down_the_devices_with_device_defaults(): void
    {
        $field = ['default' => 40, 'mobile_default' => 32];
        $this->assertSame(40, InspectorFieldRegistry::responsiveValue([], 'h', 'desktop', $field));
        $this->assertSame(56, InspectorFieldRegistry::responsiveValue(['h' => 56], 'h', 'tablet', $field));
        $this->assertSame(32, InspectorFieldRegistry::responsiveValue(['h' => 56], 'h', 'mobile', $field), 'a device default wins over inheritance');
        $this->assertSame(44, InspectorFieldRegistry::responsiveValue(['h' => 56, 'h_tablet' => 44], 'h', 'tablet', $field));
        $this->assertSame(28, InspectorFieldRegistry::responsiveValue(['h_mobile' => 28], 'h', 'mobile', $field));
        $this->assertSame(44, InspectorFieldRegistry::responsiveValue(['h_tablet' => 44], 'h', 'mobile'), 'no device default: the tablet value');
        $this->assertSame('h_tablet', InspectorFieldRegistry::deviceKey('h', 'tablet'));
    }

    public function test_shadow_and_multi_unit_range_values_are_normalised_safely(): void
    {
        $shadow = InspectorFieldRegistry::normalizeValue(['type' => 'shadow'], ['x' => 0, 'y' => 500, 'blur' => -4, 'spread' => '2', 'color' => 'rgba(0, 0, 0, 0.2)', 'inset' => true]);
        $this->assertSame(['x' => 0, 'y' => 100, 'blur' => 0, 'spread' => 2, 'color' => 'rgba(0, 0, 0, 0.2)', 'inset' => true], $shadow);
        $this->assertNull(InspectorFieldRegistry::normalizeValue(['type' => 'shadow'], ''));
        try {
            InspectorFieldRegistry::normalizeValue(['type' => 'shadow'], ['color' => 'red;background:url(x)']);
            $this->fail('an unsafe shadow colour must be rejected');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $range = ['type' => 'range', 'units' => ['px', '%'], 'unit' => 'px', 'min' => 0, 'max' => 400, 'unit_limits' => ['%' => ['min' => 0, 'max' => 100]]];
        $this->assertSame(['size' => 100, 'unit' => '%'], InspectorFieldRegistry::normalizeValue($range, ['size' => 180, 'unit' => '%']));
        $this->assertSame(['size' => 224, 'unit' => 'px'], InspectorFieldRegistry::normalizeValue($range, 224), 'a legacy number keeps the default unit');
        $this->assertSame(120, InspectorFieldRegistry::normalizeValue(['type' => 'range', 'min' => 16, 'max' => 120], 500));
        $this->expectException(\InvalidArgumentException::class);
        InspectorFieldRegistry::normalizeValue($range, ['size' => 10, 'unit' => 'vw']);
    }

    public function test_the_js_model_uses_the_php_vocabulary(): void
    {
        $js = (string) file_get_contents(ThemeRuntimeServiceProvider::canvasControlsPath());
        $list = function (string $name) use ($js): array {
            $this->assertSame(1, preg_match('/const ' . $name . ' = (\[[^\]]*\]);/', $js, $m), $name);
            return json_decode(str_replace("'", '"', $m[1]), true);
        };
        $this->assertSame(InspectorFieldRegistry::EDITOR_PANELS, $list('PANELS'));
        $this->assertSame(InspectorFieldRegistry::RESPONSIVE_CONTROLS, $list('RESPONSIVE_CONTROLS'));
        $this->assertSame(InspectorFieldRegistry::STATES, $list('STATES'));
        $this->assertSame(InspectorFieldRegistry::UNITS, $list('UNITS'));
        $this->assertSame(array_keys(InspectorFieldRegistry::DEVICE_SUFFIXES), $list('DEVICES'));
        foreach (InspectorFieldRegistry::DEVICE_SUFFIXES as $device => $suffix) {
            $this->assertStringContainsString("{$device}: '{$suffix}'", $js);
        }
        foreach (InspectorFieldRegistry::GENERIC_STYLE_SECTIONS as $section => $keys) {
            $this->assertStringContainsString("{$section}: ['" . implode("', '", $keys) . "']", $js, $section);
        }
        $this->assertStringContainsString("x: [-100, 100], y: [-100, 100], blur: [0, 200], spread: [-100, 100]", $js, 'shadow limits');
    }

    // ── Breakpoints ───────────────────────────────────────────────────

    public function test_the_mobile_override_is_the_768px_platform_breakpoint(): void
    {
        $this->assertSame(['tablet' => 1024, 'mobile' => 768], LayoutContract::BREAKPOINT_MAX_WIDTH_BY_NAME);
        $html = (new BlockRenderer())->renderBlock([
            'type' => 'heading', 'id' => 'h1', 'props' => ['text' => 'عنوان'],
            'responsive' => ['mobile' => ['paddingTop' => 8]],
        ]);
        $this->assertStringContainsString('@media(max-width:767.98px){.tb-blk-h1{padding-top:8px}}', $html);
    }

    // ── nav_header ────────────────────────────────────────────────────

    public function test_the_header_splits_its_fields_into_content_style_and_advanced(): void
    {
        $definition = BlockRegistry::all()['nav_header'];
        $schema = InspectorFieldRegistry::normalizeDefinition($definition)['schema'];
        $byPanel = [];
        foreach ($schema as $key => $field) {
            $byPanel[$field['panel']][] = $key;
        }
        $this->assertSame([
            'logo_height', 'logo_height_tablet', 'logo_height_mobile',
            'logo_badge_bg', 'logo_badge_color', 'logo_badge_radius', 'logo_badge_size',
            'logo_tagline_color', 'logo_animation', 'logo_animation_duration',
            'topbar_bg', 'topbar_color', 'topbar_accent_color', 'topbar_gradient_start', 'topbar_gradient_end',
            'topbar_pattern', 'topbar_pattern_opacity', 'topbar_height', 'topbar_align',
            'topbar_padding_start', 'topbar_padding_end', 'topbar_items_gap', 'topbar_msgs_offset', 'topbar_social_offset',
            // Scoped «اسلیمی» tokens, kept after the whole top-bar group so the
            // Style tab never fragments its «نوار بالایی» section.
            'salimi_lapis_color', 'salimi_navy_color', 'salimi_turquoise_color',
            'salimi_teal_dark_color', 'salimi_gold_color',
            'cta_style', 'cta_font_size', 'cta_bg_color', 'cta_color_start', 'cta_color_end', 'cta_text_color', 'cta_hover_bg_color',
            // ADR-091: the CTA's full visual surface — border, radius, padding
            // and margins are real Inspector controls, never frozen into
            // custom_css, so a converted header stays editable.
            'cta_hover_text_color', 'cta_border_color', 'cta_border_width', 'cta_radius',
            'cta_padding_x', 'cta_padding_y',
            'cta_margin_top', 'cta_margin_bottom', 'cta_margin_start', 'cta_margin_end',
            'cta_transition_duration', 'cta_transition_easing', 'cta_glow_enabled', 'cta_glow_color',
            'cta2_style', 'cta2_bg_color', 'cta2_text_color', 'cta2_border_color', 'cta2_hover_bg_color',
            // Mobile Bottom Bar (style panel)
            'mobile_bottom_bar_position', 'mobile_bottom_bar_bg', 'mobile_bottom_bar_text_color', 'mobile_bottom_bar_active_color',
            'mobile_bottom_bar_border_color', 'mobile_bottom_bar_border_width', 'mobile_bottom_bar_height',
            'mobile_bottom_bar_item_padding', 'mobile_bottom_bar_icon_size', 'mobile_bottom_bar_label_size',
            'mobile_bottom_bar_shadow', 'mobile_bottom_bar_blur',
            'header_skin', 'bg_color', 'text_color',
            // Header container and navigation styling.
            'min_height', 'padding', 'items_gap', 'content_width', 'content_max_width', 'border_bottom_width', 'border_bottom_color', 'header_shadow', 'header_radius',
            // Sanobar skin controls. Glass/curved controls are grant-gated and
            // therefore intentionally absent from the default entitlement view.
            'sanobar_blur', 'sanobar_brand_font', 'sanobar_body_font',
            'sanobar_transition_duration', 'sanobar_transition_easing',
            'menu_typography', 'menu_gap', 'menu_item_padding_x', 'menu_item_padding_y', 'menu_color', 'menu_color_hover', 'menu_color_active', 'menu_bg_hover',
            'pointer', 'menu_item_radius', 'menu_icon_size', 'menu_icon_color',
            // Actions and independent CTA/phone glow.
            'social_icon_size', 'action_icon_bg', 'action_icon_bg_hover', 'action_icon_border', 'action_icon_color', 'action_icon_radius',
            'wishlist_bg_color', 'wishlist_icon_color', 'wishlist_icon_size',
            'account_logged_in_bg', 'account_logged_in_color',
            'account_logged_out_bg', 'account_logged_out_color',
            'cart_active_effect', 'cart_active_bg', 'cart_active_border_color', 'cart_active_color',
            'header_icons_animation', 'phone_glow_enabled', 'phone_glow_color',
            'phone_color', 'phone_hover_color', 'phone_transition_duration', 'phone_transition_easing',
            // Mobile drawer dimensions and appearance.
            'mobile_drawer_width', 'mobile_drawer_height', 'drawer_width', 'drawer_bg', 'drawer_text', 'drawer_divider_color', 'drawer_overlay_color', 'burger_color', 'burger_size',
            'mobile_glow_enabled', 'mobile_glow_color',
            'scroll_progress_color',
            'mega_layout', 'mega_icon_style',
            'prism_accent_color', 'prism_surface_color', 'prism_line_color', 'prism_blur',
        ], $byPanel['style']);
        $this->assertSame(['menu_color', 'menu_color_hover', 'menu_color_active'], array_keys(array_filter($schema, fn ($f) => ($f['state_group'] ?? null) === 'menu_text')));
        $this->assertSame([
            'topbar_hide_mobile', 'search_scope',
            // Mobile Bottom Bar (advanced panel)
            'mobile_bottom_bar_safe_area', 'mobile_bottom_bar_z_index', 'mobile_bottom_bar_smart', 'mobile_bottom_bar_custom_css',
            'sticky', 'sticky_hide_on_scroll',
            'sticky_devices', 'sticky_offset', 'scroll_threshold', 'sticky_shrink',
            'z_index', 'transparent_over_hero', 'transparent_text_color',
            // ADR-091: Transitions & Scroll Motion (one consolidated section).
            'shrink_on_scroll', 'shrink_height', 'shrink_logo_scale', 'transition_duration', 'transition_easing',
            'scrolled_bg_color', 'scrolled_text_color', 'scrolled_box_shadow',
            'scroll_progress_enabled',
            'burger_breakpoint', 'drawer_style', 'drawer_side',
            'compact_below', 'menu_aria_label', 'direction',
            // ADR-091: authored CSS, scoped to this header only.
            'custom_css',
            // Full-Fidelity Custom Asset Mode
            'custom_render_mode', 'custom_html', 'custom_js',
            'prism_panel_transition_ms',
        ], $byPanel['advanced']);

        // ADR-091: the two independent social visibility switches are Content
        // fields; the legacy single-select stays hidden and is no longer in the
        // inspector panel list.
        $topbarKey = array_search('show_social_topbar', $byPanel['content'], true);
        $this->assertNotFalse($topbarKey, 'show_social_topbar must be a Content field');
        $this->assertSame('show_social_main', $byPanel['content'][$topbarKey + 1]);
        $this->assertNotContains('header_social_display', $byPanel['advanced']);

        $this->assertContains('logo_image', $byPanel['content']);
        $this->assertContains('header_order', $byPanel['content'], 'header_order (Layout / چیدمان) must be a Content field so the «چیدمان» section returns to the Content tab');
        $this->assertContains('mobile_bottom_bar_enable', $byPanel['content']);
        $this->assertContains('mobile_bottom_bar_items', $byPanel['content']);
        $this->assertSame(true, $definition['editor']['hideGenericStyle']);

        $this->assertSame(['menu_source' => 'custom_links'], $schema['nav_links']['condition']);
        $this->assertSame(['show_search' => true], $schema['search_mode']['condition']);
        $this->assertSame(['sticky' => true], $schema['sticky_hide_on_scroll']['condition']);
        $this->assertSame(['transparent_over_hero' => true], $schema['transparent_text_color']['condition']);
        $this->assertSame(['cta_glow_enabled' => true], $schema['cta_glow_color']['condition']);
        $this->assertSame(['mobile_bottom_bar_enable' => true], $schema['mobile_bottom_bar_items']['condition']);
        $this->assertSame(['mobile_bottom_bar_enable' => true], $schema['mobile_bottom_bar_position']['condition']);
        $this->assertSame(['mobile_bottom_bar_enable' => true], $schema['mobile_bottom_bar_bg']['condition']);
        $this->assertSame(['mobile_bottom_bar_enable' => true], $schema['mobile_bottom_bar_safe_area']['condition']);
        $this->assertSame(['mobile_bottom_bar_enable' => true], $schema['mobile_bottom_bar_custom_css']['condition']);
        $this->assertSame(['range', 'px'], [$schema['logo_height']['type'], $schema['logo_height']['unit']]);
    }

    public function test_the_header_still_renders_from_the_same_props(): void
    {
        $html = (new BlockRenderer())->renderBlock(['type' => 'nav_header', 'id' => 'h', 'props' => [
            'logo_image' => '/l.png', 'logo_height' => 48, 'logo_height_mobile' => 30, 'sticky' => true, 'bg_color' => '#0f172a',
        ]]);
        $this->assertStringContainsString('--tb-logo-h:48px;--tb-logo-h-m:30px', $html);
        $this->assertStringContainsString('data-tb-header="sticky"', $html);
        $this->assertStringContainsString('background:#0f172a', $html);
    }

    // ── Editors ───────────────────────────────────────────────────────

    public function test_the_platform_editor_renders_every_tab_from_the_schema(): void
    {
        $canvas = (string) file_get_contents(resource_path('views/admin/theme-builder/canvas.blade.php'));
        $this->assertStringContainsString("@include('theme-runtime::canvas.controls')", $canvas);
        $this->assertStringContainsString('...window.CanvasControls.editorMixin(),', $canvas);
        $this->assertStringContainsString('ctlSetProp(key, value) {', $canvas);
        $this->assertStringContainsString('x-for="(schemaDef, propKey) in panelFields(selectedTab)"', $canvas);
        $this->assertStringNotContainsString('in selectedSchema"', $canvas, 'the field loop is filtered per tab');
        foreach (['control-states', 'control-devices', 'control-field'] as $partial) {
            $this->assertStringContainsString("@include('theme-runtime::canvas.{$partial}')", $canvas);
        }
        foreach (array_keys(InspectorFieldRegistry::GENERIC_STYLE_SECTIONS) as $section) {
            $this->assertStringContainsString("x-show=\"genericStyleVisible('{$section}')\"", $canvas, $section);
        }
        $this->assertStringContainsString("schemaDef.type === 'number' && !ctlIsResponsive(propKey)", $canvas);
    }

    public function test_the_shared_controls_render_and_carry_their_model(): void
    {
        $view = $this->app['view'];
        $controls = $view->make('theme-runtime::canvas.controls')->render();
        $this->assertStringContainsString('root.CanvasControls = api;', $controls);
        $this->assertStringContainsString('.tbc-sides', $controls);

        $field = $view->make('theme-runtime::canvas.control-field')->render();
        foreach (["schemaDef.type === 'range'", "schemaDef.type === 'spacing'", "schemaDef.type === 'typography'", "schemaDef.type === 'shadow'"] as $needle) {
            $this->assertStringContainsString($needle, $field);
        }
        // Scope variables are `tbc`-prefixed: a loop variable named `device`
        // swallowed the editor's own setDevice() write (Alpine scope shadowing).
        $devices = $view->make('theme-runtime::canvas.control-devices')->render();
        $this->assertStringContainsString('ctlSetDevice(tbcDevice)', $devices);
        $this->assertStringNotContainsString('x-for="device in', $devices);
        $this->assertStringContainsString('ctlSetState(propKey, tbcState.state)', $view->make('theme-runtime::canvas.control-states')->render());
        $this->assertDoesNotMatchRegularExpression('/x-for="(?!tbc)[a-zA-Z]+ in/', (string) file_get_contents(base_path('packages/saas-platform/modules/theme-runtime/resources/views/canvas/control-field.blade.php')), 'every loop variable is prefixed');
    }
}
