<?php

namespace Tests\Unit\ThemeBuilder;

use Tests\TestCase;

class HeaderDoubleClickInspectorTest extends TestCase
{
    public function test_double_click_preserves_the_active_tab_and_forwards_the_matching_target(): void
    {
        $editor = $this->editor();

        $this->assertStringContainsString('selectBlock(pathOrIndex, preserveTab = false)', $editor);
        $this->assertStringContainsString('if (!preserveTab && !isSameBlock)', $editor);
        $this->assertStringContainsString('const explicitTargets = {', $editor);
        $this->assertStringContainsString('content: d.targetContent,', $editor);
        $this->assertStringContainsString('style: d.targetStyle,', $editor);
        $this->assertStringContainsString('advanced: d.targetAdvanced', $editor);
        $this->assertStringContainsString('this.selectBlock(CanvasIdentity.pathForId(this.blocks, d.blockId), true);', $editor);
        $this->assertStringContainsString('this.focusInspectorTarget(target, true, explicitTargets);', $editor);
    }

    public function test_inspector_focus_runs_in_next_tick_and_opens_the_target_group(): void
    {
        $editor = $this->editor();

        $this->assertStringContainsString('focusInspectorTarget(targetKey, preserveCurrentTab = true, explicitTargets = {})', $editor);
        $this->assertStringContainsString('let explicit = explicitTargets[currentTab] || null;', $editor);
        $this->assertStringContainsString('this.styleSection[styleSectionMap[targetField]] = true;', $editor);
        // The owning tab is activated first (only its controls exist in the
        // DOM), then the control is located by field/group hooks and focused
        // after Vue renders the switched tab.
        $this->assertStringContainsString('this.activateTabForControl(targetField);', $editor);
        $this->assertStringContainsString('findInspectorControl(field) {', $editor);
        $this->assertStringContainsString('[data-inspector-field="${field}"]', $editor);
        $this->assertStringContainsString('[data-inspector-group="${field}"]', $editor);
        $this->assertStringContainsString('this.$nextTick(() => this.focusInspectorControl(targetField, altField));', $editor);
        $this->assertStringContainsString("fieldEl.scrollIntoView({ behavior: 'smooth', block: 'center' });", $editor);
        $this->assertStringContainsString("fieldEl.querySelector('input, select, textarea, button')", $editor);
        $this->assertStringContainsString('input.focus()', $editor);
        $this->assertStringContainsString("fieldEl.classList.add('ring-2', 'ring-indigo-500'", $editor);
        $this->assertStringNotContainsString('setTimeout(locateAndFocus', $editor);
    }

    public function test_schema_and_generic_controls_expose_field_and_group_hooks(): void
    {
        $editor = $this->editor();

        $this->assertStringContainsString(':data-inspector-field="propKey" :data-inspector-group="schemaDef.group || \'\'"', $editor);
        foreach (['typography', 'colors', 'spacing', 'border', 'shadow', 'opacity'] as $group) {
            $this->assertStringContainsString('data-inspector-group="' . $group . '"', $editor);
        }
        foreach (['fontSize', 'fontWeight', 'textAlign', 'bgColor', 'textColor', 'bgGradientFrom', 'bgGradientTo', 'bgGradientDir', 'marginTop', 'borderWidth', 'borderColor', 'shadow', 'opacity'] as $field) {
            $this->assertStringContainsString('data-inspector-field="' . $field . '"', $editor);
        }
        $this->assertStringContainsString(':data-inspector-field="padding[0]"', $editor);
    }

    public function test_live_preview_emits_all_three_inspector_targets(): void
    {
        $preview = (string) file_get_contents(resource_path('views/admin/theme-builder/canvas-live-preview.blade.php'));

        $this->assertStringContainsString("targetEl.getAttribute('data-tb-target-content')", $preview);
        $this->assertStringContainsString("targetEl.getAttribute('data-tb-target-style')", $preview);
        $this->assertStringContainsString("targetEl.getAttribute('data-tb-target-advanced')", $preview);
        $this->assertStringContainsString('targetContent: targetContent,', $preview);
        $this->assertStringContainsString('targetStyle: targetStyle,', $preview);
        $this->assertStringContainsString('targetAdvanced: targetAdvanced', $preview);
    }

    public function test_live_preview_inspector_targets_take_precedence_over_inline_editing(): void
    {
        $preview = (string) file_get_contents(resource_path('views/admin/theme-builder/canvas-live-preview.blade.php'));

        $this->assertStringContainsString("var inspectorTarget = e.target.closest('[data-tb-target-content], [data-tb-inspector-target], [data-tb-target-style], [data-tb-target-advanced], [data-tb-focus-section], [data-inspector-section]');", $preview);
        $this->assertStringContainsString("if (inspectorTarget) {\n            disableInlineEditing();\n            return;\n        }", $preview);
        $this->assertStringContainsString('if (editableEl && !targetEl) {', $preview);
    }

    public function test_curved_parts_each_map_to_their_content_style_and_advanced_fields(): void
    {
        $editor = $this->editor();

        foreach ([
            "'curved_main':",
            "'curved_wing_start':",
            "'curved_wing_end':",
            "'curved_center':",
            "'curved_badge':",
            "'curved_menu_start':",
            "'curved_menu_end':",
        ] as $key) {
            $this->assertStringContainsString($key, $editor, "Curved target map is missing {$key}");
        }

        // The central medallion opens the new circle picture control, the two
        // social switches stay reachable from the icon block, and the menu
        // wings resolve to ribbon typography/background.
        $this->assertStringContainsString("style: 'curved_circle_bg_image'", $editor);
        $this->assertStringContainsString("advanced: 'show_social_main'", $editor);
        $this->assertStringContainsString("altContent: 'show_social_topbar'", $editor);
        $this->assertStringContainsString("altStyle: 'curved_ribbon_bg'", $editor);
        $this->assertStringContainsString("content: 'curved_badge_text'", $editor);
    }

    public function test_live_preview_accepts_the_public_focus_marker_as_a_target(): void
    {
        $preview = (string) file_get_contents(resource_path('views/admin/theme-builder/canvas-live-preview.blade.php'));

        $this->assertStringContainsString('[data-tb-focus-section]', $preview);
        $this->assertStringContainsString('[data-inspector-section]', $preview);
        $this->assertStringContainsString("targetEl.getAttribute('data-tb-focus-section')", $preview);
        $this->assertStringContainsString("targetEl.getAttribute('data-inspector-section')", $preview);
    }

    public function test_all_inspector_accordions_start_collapsed_and_reset_on_block_change(): void
    {
        $editor = $this->editor();

        $this->assertStringContainsString('styleSection: { typography: false, colors: false, spacing: false, border: false, shadow: false, opacity: false }', $editor);
        $this->assertStringContainsString('openInspectorGroups: {}', $editor);
        $this->assertStringContainsString('return this.openInspectorGroups[groupName] === true;', $editor);
        $this->assertStringContainsString('this.resetInspectorAccordions();', $editor);
        $this->assertStringContainsString('this.openInspectorGroup(targetGroup);', $editor);
        $this->assertStringContainsString("toggleInspectorGroup('__adv_custom_css')", $editor);
        $this->assertStringContainsString("toggleInspectorGroup('__adv_visibility')", $editor);
        $this->assertStringContainsString("toggleInspectorGroup('__adv_animation')", $editor);
    }

    private function editor(): string
    {
        return (string) file_get_contents(resource_path('views/admin/theme-builder/canvas.blade.php'));
    }
}
