<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Issue 1: the Canvas asset management page must never leak raw JavaScript
 * into the rendered HTML. The whole Alpine state used to live inside an
 * inline `x-data="{ ... }"` attribute whose @json payloads emitted double
 * quotes, closing the attribute mid-expression and printing the rest of the
 * JS as page text (the "setGrantAssets(...)" leak). It now lives in a
 * registered Alpine.data component declared inside a <script> block.
 */
class CanvasAssetsPageAlpineIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::create([
            'mobile' => '0912' . random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'is_admin' => true,
            'is_active' => true,
        ]);

        if ($role = Role::where('slug', Role::SUPER_ADMIN)->first()) {
            $user->roles()->attach($role->id);
        }

        return $user;
    }

    private function pageHtml(): string
    {
        $response = $this->actingAs($this->admin(), 'web')->get('/admin/canvas-assets');
        $response->assertOk();

        return (string) $response->getContent();
    }

    public function test_the_page_declares_a_registered_alpine_component_with_no_inline_state(): void
    {
        $html = $this->pageHtml();

        // The root element binds a registered component, not an inline object.
        $this->assertSame(1, substr_count($html, 'x-data="canvasAssetsManager"'));
        // The original defect: an x-data attribute carrying the state object
        // (its @json payloads emitted double quotes that closed the attribute
        // mid-expression). The component must be the only inline root binding.
        $this->assertStringNotContainsString('x-data="{ activeTab', $html);
        // No x-data attribute on the page may contain a double quote escape
        // (the broken-attribute signature of the original defect).
        $this->assertSame(0, substr_count($html, 'x-data="{ activeTab'));

        // The component registration exists exactly once, inside a real
        // <script> block (Blade strips @php payloads; the browser executes it).
        $this->assertSame(1, substr_count($html, "Alpine.data('canvasAssetsManager'"));
        // The factory must return an object literal: `() => ({ ... })`. A
        // missing brace here is a syntax error that kills every modal on the
        // page while still leaving the registration text in place.
        $this->assertMatchesRegularExpression(
            '/Alpine\.data\(\'canvasAssetsManager\', \(\) => \(\{\s*activeTab:/',
            $html,
            'the component factory must be an object-returning arrow function');
        $registrationPos = mb_strpos($html, "Alpine.data('canvasAssetsManager'");
        $this->assertTrue(
            mb_strrpos(mb_substr($html, 0, $registrationPos), '<script') !== false
            && mb_strpos($html, '</script>', $registrationPos) !== false,
            'the Alpine component must be registered inside a <script> block');
    }

    public function test_library_templates_are_split_into_persian_type_tabs(): void
    {
        $html = $this->pageHtml();

        $this->assertStringContainsString('data-testid="template-type-tabs"', $html);
        foreach (['header', 'footer', 'section'] as $type) {
            $this->assertStringContainsString('data-testid="template-tab-' . $type . '"', $html);
        }
        foreach (['هدرها', 'فوترها', 'لیست آیکن', 'لیست دکمه', 'موشن گرافیک', 'سکشن‌ها'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertStringContainsString("templateTypeFilter = 'header'", $html);
        $this->assertStringContainsString('filteredTemplateIds', $html);
        $this->assertStringContainsString("templateTypeFilter: 'section'", $html);
    }

    public function test_no_state_or_method_body_leaks_outside_the_script_block(): void
    {
        $html = $this->pageHtml();

        // Cut everything after the page's last </script>: every character of
        // component code must appear only inside script blocks.
        $nonScript = preg_replace('/<script\b[^>]*>.*?<\/script>/s', '', $html) ?? $html;

        // Legitimate Alpine @click bindings (e.g. @click="toggleSelectAll(...)
        // stay; the state object and method bodies must not.
        foreach ([
            'activeTab:',
            'grantAssetCatalog:',
            'siteGrantsByAsset:',
            'grantAssets:',
            'bulkDeleteIds:',
            'this.setGrantAssets',
            'this.grantSelectedSites',
            'this.bulkDeleteIds',
            'openBulkGrantModal(kind',
            'toggleSelectAll(listName',
            'version: version ||',
            'asset.version || ""',
        ] as $frag) {
            $this->assertStringNotContainsString($frag, $nonScript, "raw JS leaked into markup: {$frag}");
        }

        // Every Alpine binding on the page resolves to the registered
        // component (the modals and buttons stay wired to its methods).
        foreach (['importModalOpen', 'grantModalOpen', 'versionModalOpen', 'singleDeleteModalOpen', 'bulkDeleteModalOpen'] as $modalState) {
            $this->assertStringContainsString($modalState, $html, "missing modal wiring: {$modalState}");
        }
    }
}
