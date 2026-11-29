<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Models\PlatformAssetPolicy;
use App\Models\Theme;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessCatalog;
use SaaSPlatform\ThemeRuntime\Access\BusinessVerticals;
use Illuminate\Support\Facades\Route;
use App\Models\ThemeLicense;
use App\Models\ThemeRelease;
use App\Models\ThemeRevision;
use App\Services\ThemeBuilder\BlockRegistry;
use App\Services\ThemeBuilder\BlockRenderer;
use App\Services\ThemeBuilder\Dependency\ThemeExtensionBlockTypeExtractor;
use App\Services\ThemeBuilder\Extension\ExtensionCanvasPaletteAdapter;
use App\Services\ThemeBuilder\GlobalStyleEngine;
use App\Services\ThemeBuilder\QualityGate\ThemeQualityGateFailedException;
use App\Services\ThemeBuilder\ThemeBuilderService;
use App\Services\PublishedThemeAssignmentService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ThemeBuilderController extends Controller
{
    public function __construct(
        protected ThemeBuilderService $themeService,
        protected BlockRenderer $renderer,
        protected GlobalStyleEngine $styleEngine,
        protected PublishedThemeAssignmentService $assignments,
    ) {}

    public function index(Request $request)
    {
        $siteId = $request->integer('site_id');
        $themes = Theme::query()
            ->when($siteId > 0, fn ($q) => $q->where('site_id', $siteId))
            ->when($siteId <= 0, fn ($q) => $q->whereNull('site_id'))
            ->orderByDesc('updated_at')
            ->paginate(20);
        $sites = Site::orderBy('title')->get(['id', 'title']);
        $overrides = PlatformAssetPolicy::query()->orderBy('asset_kind')->orderBy('asset_key')->get()->keyBy(fn (PlatformAssetPolicy $p) => $p->ref());
        $grantCounts = SiteAssetGrant::query()->active()
            ->selectRaw('asset_kind, asset_key, COUNT(*) as aggregate')
            ->groupBy('asset_kind', 'asset_key')->get()
            ->mapWithKeys(fn ($row) => [$row->asset_kind . ':' . $row->asset_key => (int) $row->aggregate]);

        return view('admin.theme-builder.index', [
            'themes' => $themes,
            'sites' => $sites,
            'siteId' => $siteId,
            'restricted' => AssetAccessCatalog::restrictedAssets(),
            'listed' => AssetAccessCatalog::listedAssets(),
            'overrides' => $overrides,
            'grantCounts' => $grantCounts,
            'verticals' => BusinessVerticals::LABELS,
            'motionCatalogUrl' => Route::has('admin.motion-graphics.catalog.index') ? route('admin.motion-graphics.catalog.index') : null,
        ]);
    }

    public function create(Request $request)
    {
        $siteId = $request->integer('site_id');
        $sites = Site::orderBy('title')->get(['id', 'title']);
        $blockRegistry = [
            'blocks' => BlockRegistry::all(),
            'byCategory' => BlockRegistry::byCategory(),
            'categoryLabels' => BlockRegistry::categoryLabels(),
        ];
        return view('admin.theme-builder.create', compact('sites', 'siteId', 'blockRegistry'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:500',
            'site_id' => 'nullable|exists:sites,id',
        ]);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']) . '-' . uniqid();
        $theme = $data['site_id']
            ? $this->themeService->createForSite(Site::findOrFail($data['site_id']), $data)
            : $this->themeService->createTemplate($data);
        return redirect()->route('admin.theme-builder.canvas', $theme)
            ->with('success', 'تم ایجاد شد. اکنون می‌توانید آن را در قالب‌ساز طراحی کنید.');
    }

    public function edit(Theme $theme_builder)
    {
        $theme = $theme_builder;
        $themeSlug = $theme->slug ?? ($theme->settings['meta']['id'] ?? null);
        $blockRegistry = [
            'blocks' => BlockRegistry::forTheme($themeSlug),
            'byCategory' => BlockRegistry::byCategory($themeSlug),
            'categoryLabels' => BlockRegistry::categoryLabels($themeSlug),
        ];
        $defaultStyles = $this->themeService->defaultGlobalStyles();
        return view('admin.theme-builder.edit', compact('theme', 'blockRegistry', 'defaultStyles'));
    }

    public function update(Request $request, Theme $theme_builder)
    {
        $theme = $theme_builder;
        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'slug' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:500',
            // در ادیتور، این فیلدها به صورت JSON string ارسال می‌شوند
            'header_blocks' => 'nullable',
            'footer_blocks' => 'nullable',
            'global_styles' => 'nullable',
            'settings' => 'nullable',
        ]);

        foreach (['header_blocks', 'footer_blocks', 'global_styles', 'settings'] as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key]) && $data[$key] !== '') {
                $decoded = json_decode($data[$key], true);
                if (is_array($decoded)) {
                    $data[$key] = $decoded;
                } else {
                    $data[$key] = $key === 'global_styles' ? $this->themeService->defaultGlobalStyles() : [];
                }
            }
        }

        // Phase 3H-B — this raw editor is the only authoring path for
        // header_blocks/footer_blocks besides canonical Canvas, so it must
        // reuse the exact same B-6 save-boundary ownership gate Canvas's
        // own save() uses (ExtensionCanvasPaletteAdapter::
        // validateBlocksAgainstSelections()) — never a second validator.
        // global_styles/settings are not block trees and are deliberately
        // left out of this gate.
        if (array_key_exists('header_blocks', $data) || array_key_exists('footer_blocks', $data)) {
            $headerToValidate = array_key_exists('header_blocks', $data) ? $data['header_blocks'] : ($theme->header_blocks ?? []);
            $footerToValidate = array_key_exists('footer_blocks', $data) ? $data['footer_blocks'] : ($theme->footer_blocks ?? []);

            $previousInstances = (new ThemeExtensionBlockTypeExtractor())->extractInstancesFromSnapshot(
                $theme->header_blocks ?? [],
                $theme->footer_blocks ?? [],
                $theme->pages ?? $theme->getPageList()
            );

            $selections = $theme->settings['extension_selections'] ?? [];

            $validation = ExtensionCanvasPaletteAdapter::validateBlocksAgainstSelections(
                array_merge($headerToValidate, $footerToValidate),
                $selections,
                $previousInstances
            );

            if (!$validation['ok']) {
                if ($request->wantsJson()) {
                    return response()->json(['error' => $validation['error']], 422);
                }
                return back()->withInput()->with('error', $validation['error']);
            }
        }

        $this->themeService->updateTheme($theme, $data);
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'theme' => $theme->fresh()]);
        }
        return redirect()->route('admin.theme-builder.edit', $theme)->with('success', 'تم ذخیره شد.');
    }

    /**
     * Part 6 (7-part local audit task, 2026-09-19) root-cause fix: this
     * used to call $theme_builder->delete() with zero guard/cascade
     * logic. Real local reproduction confirmed that deleting a Theme with
     * a current release throws an uncaught Illuminate\Database\
     * QueryException (SQLSTATE 23000 / MySQL 1451) — theme_releases.
     * theme_id is a RESTRICT foreign key (database/migrations/
     * 2026_08_25_090000_create_theme_releases_table.php) — which
     * surfaced as a bare 500 locally (production reported 503; the
     * app-level defect is the same uncaught exception either way, the
     * exact 500-vs-503 distinction is a deployment/proxy-layer detail
     * outside this local checkout). Deletion is now explicit and
     * predictable instead of "attempt and see what the database says":
     *
     *   - sites.theme_id and theme_licenses.theme_id are NOT RESTRICT
     *     (nullOnDelete / cascadeOnDelete respectively) — the database
     *     would have silently unassigned a live site's theme, or
     *     silently destroyed real customer license grants, with no error
     *     at all. Both are checked explicitly here instead of relying on
     *     the database to catch them.
     *   - theme_revisions.theme_id and theme_marketplace/theme_
     *     purchase_orders/theme_quality_reports are genuine CASCADE
     *     relations — safe to let the database remove them once every
     *     blocking condition below is clear.
     *   - theme_releases.theme_id is RESTRICT even for a superseded,
     *     no-longer-current release, so a theme that is otherwise safe
     *     to delete (no current release, no site, no license) but still
     *     has old release history is cleared explicitly, inside the same
     *     transaction, rather than left to a raw FK failure.
     */
    public function destroy(Theme $theme_builder)
    {
        $blockingReasons = [];

        if ($theme_builder->current_release_id !== null) {
            $blockingReasons[] = 'این تم دارای نسخه منتشرشده (Release) فعال است.';
        }
        if (Site::where('theme_id', $theme_builder->id)->exists()) {
            $blockingReasons[] = 'این تم به یک یا چند سایت اختصاص داده شده است.';
        }
        if (ThemeLicense::where('theme_id', $theme_builder->id)->exists()) {
            $blockingReasons[] = 'برای این تم مجوز (License) فعال صادر شده است.';
        }
        if ($theme_builder->is_marketplace && $theme_builder->isPublished()) {
            $blockingReasons[] = 'این تم در Marketplace منتشر شده است.';
        }

        if ($blockingReasons !== []) {
            $message = 'حذف این تم امکان‌پذیر نیست: ' . implode(' ', $blockingReasons);
            if (request()->wantsJson()) {
                return response()->json(['error' => 'theme_in_use', 'message' => $message, 'reasons' => $blockingReasons], 409);
            }
            return redirect()->route('admin.theme-builder.index')->with('error', $message);
        }

        DB::transaction(function () use ($theme_builder) {
            ThemeRelease::where('theme_id', $theme_builder->id)->delete();
            $theme_builder->delete();
        });

        return redirect()->route('admin.theme-builder.index')->with('success', 'تم حذف شد.');
    }

    /**
     * Phase 2c — Mandatory Commercial Theme Publish Gate. No quality logic
     * lives here: ThemeBuilderService::publish() already ran the Commercial
     * Quality Gate before this method regains control, and either succeeded
     * (a real ThemeRelease now exists) or threw ThemeQualityGateFailedException
     * (nothing was written). This method only formats that already-decided
     * outcome for the caller — the structured diagnostics come straight from
     * the persisted ThemeQualityReport the gate produced.
     */
    public function publish(Request $request, Theme $theme_builder)
    {
        $data = $request->validate([
            'version' => 'nullable|string|max:32',
            'changelog' => 'nullable|string|max:2000',
            'release_notes' => 'nullable|string|max:5000',
        ]);

        try {
            $publishedTheme = $this->themeService->publish(
                $theme_builder,
                $data['version'] ?? null,
                $data['changelog'] ?? null,
                $data['release_notes'] ?? null,
                $request->user()?->id
            );
        } catch (ThemeQualityGateFailedException $e) {
            $failures = array_map(
                fn (array $f) => ['code' => $f['code'], 'category' => $f['category'], 'message' => $f['message']],
                $e->report->blockingFailures()
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'قالب منتشر نشد: دروازه کیفیت تجاری رد شد.',
                    'quality_report_id' => $e->report->id,
                    'blocking_failures' => $failures,
                ], 422);
            }

            return redirect()->route('admin.theme-builder.edit', $theme_builder)
                ->with('error', 'انتشار انجام نشد — دروازه کیفیت تجاری رد شد: ' . implode('، ', array_column($failures, 'message')));
        }

        $release = $publishedTheme->currentRelease;
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'نسخه جدید تم منتشر شد' . ($release ? ' (v' . $release->version . ')' : '') . '.',
                'release_id' => $release?->id,
                'version' => $release?->version,
            ]);
        }
        return redirect()->route('admin.theme-builder.edit', $theme_builder)->with('success', 'نسخه جدید تم منتشر شد.');
    }

    public function unpublish(Request $request, Theme $theme_builder)
    {
        $this->themeService->unpublish($theme_builder);
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'قالب از انتشار خارج شد.']);
        }
        return redirect()->route('admin.theme-builder.edit', $theme_builder)->with('success', 'تم از حالت انتشار خارج شد.');
    }

    public function saveRevision(Request $request, Theme $theme_builder)
    {
        $label = $request->input('label', 'نسخه ' . now()->format('Y/m/d H:i'));
        $rev = $this->themeService->saveRevision($theme_builder, $label, $request->user()?->id);
        return response()->json(['success' => true, 'revision' => $rev]);
    }

    /** UI-C2D — checkpoint list for the canonical Canvas's history panel. */
    public function listRevisions(Theme $theme_builder)
    {
        $revisions = $theme_builder->revisions()
            ->orderByDesc('version')
            ->get(['id', 'version', 'label', 'created_at']);

        return response()->json(['success' => true, 'revisions' => $revisions]);
    }

    public function restoreRevision(Request $request, ThemeRevision $revision)
    {
        $theme = $revision->theme;
        $this->themeService->restoreRevision($revision);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'نسخه بازیابی شد.']);
        }
        return redirect()->route('admin.theme-builder.edit', $theme)->with('success', 'نسخه بازیابی شد.');
    }

    public function cloneTheme(Request $request, Theme $theme_builder)
    {
        $newName = $request->validate(['name' => 'required|string|max:255'])['name'];
        $siteId = $request->integer('site_id') ?: null;
        $newTheme = $this->themeService->cloneTheme($theme_builder, $newName, $siteId ?: null);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'theme' => ['id' => $newTheme->id, 'name' => $newTheme->name, 'slug' => $newTheme->slug],
                'canvas_url' => route('admin.theme-builder.canvas', $newTheme),
            ]);
        }
        // UI-C3: a clone made from the normal Theme list lands on the
        // canonical Canvas, not the raw editor — the raw editor's own
        // internal clone-and-stay-in-raw-editor loop is preserved nowhere
        // because it never existed; clone-form.blade.php is only linked
        // from the list, never from edit.blade.php.
        return redirect()->route('admin.theme-builder.canvas', $newTheme)->with('success', 'تم کپی شد.');
    }

    public function export(Theme $theme_builder)
    {
        $json = $this->themeService->exportTheme($theme_builder);
        return response()->json($json, 200, [
            'Content-Disposition' => 'attachment; filename="theme-' . $theme_builder->slug . '.json"',
            'Content-Type' => 'application/json',
        ]);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:json|max:10240']);
        // Phase 2B-R: UploadedFile::getRealPath() can legitimately return an
        // empty string on some local stacks (Laragon php.ini: upload_tmp_dir
        // set to a nonexistent directory — realpath('') === ''). getPathname()
        // returns the temp filename Laravel/PHP actually assigned, so reading
        // through it keeps the import endpoint working on such stacks without
        // changing behavior on healthy ones.
        $content = file_get_contents(
            $request->file('file')->getRealPath() ?: $request->file('file')->getPathname()
        );
        $data = json_decode($content, true);
        if (!is_array($data)) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => 'فایل JSON نامعتبر است.'], 422);
            }
            return redirect()->route('admin.theme-builder.index')->with('error', 'فایل JSON نامعتبر است.');
        }
        $siteId = $request->integer('site_id') ?: null;

        try {
            $theme = $this->themeService->importTheme($data, $siteId);
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
            }
            return redirect()->route('admin.theme-builder.index')->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'theme' => ['id' => $theme->id, 'name' => $theme->name, 'slug' => $theme->slug],
                'canvas_url' => route('admin.theme-builder.canvas', $theme),
            ]);
        }
        // UI-C3: same reasoning as cloneTheme() — importing from the list's
        // own upload form must not land the admin in the raw editor.
        return redirect()->route('admin.theme-builder.canvas', $theme)->with('success', 'تم با موفقیت وارد شد.');
    }

    /** Preview: render header/footer HTML for iframe. */
    public function preview(Request $request, Theme $theme_builder)
    {
        $zone = $request->input('zone', 'header');
        $blocks = $zone === 'footer' ? ($theme_builder->footer_blocks ?? []) : ($theme_builder->header_blocks ?? []);
        $menuHtml = '';
        if ($theme_builder->site_id && $zone === 'header') {
            $menus = \App\Models\Menu::where('site_id', $theme_builder->site_id)
                ->with(['items' => fn ($q) => $q->where('is_active', true)->orderBy('order')])
                ->where('location', 'header')
                ->first();
            if ($menus && $menus->items->isNotEmpty()) {
                $items = $menus->items->map(fn ($i) => '<a href="' . e($i->url ?? '#') . '">' . e($i->title) . '</a>')->implode(' ');
                $menuHtml = $items;
            }
        }
        $this->renderer->setContext([
            'menu_html' => $menuHtml,
            'site_entitlements' => app(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)->forTheme($theme_builder),
        ]);
        $html = $this->renderer->renderBlocks($blocks);
        $globalStyles = $theme_builder->global_styles ?? $this->themeService->defaultGlobalStyles();
        $css = $this->styleEngine->renderCssBlock($globalStyles, $theme_builder->site_id);
        return response()->view('admin.theme-builder.preview-frame', [
            'html' => $html,
            'css' => $css,
            'zone' => $zone,
        ])->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** Assign theme to site. */
    public function assign(Request $request)
    {
        $data = $request->validate([
            'site_id' => 'required|exists:sites,id',
            'theme_id' => 'nullable|exists:themes,id',
        ]);
        $site = Site::findOrFail($data['site_id']);

        try {
            if (empty($data['theme_id'])) {
                if ($site->theme_id && ($current = Theme::find($site->theme_id))) {
                    $this->assignments->unassign($site, $current);
                }

                return redirect()->back()->with('success', 'اختصاص قالب از سایت برداشته شد؛ مجوزهای قبلی حفظ شدند.');
            }

            $result = $this->assignments->assign(
                $site,
                Theme::findOrFail((int) $data['theme_id']),
                assignedBy: $request->user()?->id,
            );
        } catch (DomainException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        return redirect()->back()->with('success', sprintf(
            'قالب اختصاص یافت؛ Release #%d، PlatformLicense #%d و ThemeLicense #%d فعال هستند.',
            $result->release->id,
            $result->platformLicense->id,
            $result->themeLicense->id,
        ));
    }
}
