<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CanvasAssetVersion;
use App\Models\CanvasAssetChangeLog;
use App\Models\CanvasButtonPack;
use App\Models\CanvasButtonPreset;
use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasIconItem;
use App\Models\CanvasIconPack;
use App\Models\CanvasSectionPreset;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Services\AssetProvisioning\CanvasAssetAiBlueprintGenerator;
use App\Services\AssetProvisioning\CanvasAssetPayloadNormalizer;
use App\Services\AssetProvisioning\CanvasAssetProvisioningService;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use App\Services\Canvas\CanvasAssetChangeRecorder;
use App\Services\ThemeBuilder\BlockRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessCatalog;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\BlockRegistry;
use SaaSPlatform\ThemeRuntime\Canvas\BaseStructureRegistry;
use SaaSPlatform\ThemeRuntime\Contracts\AssetVersionMetadata;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;

/**
 * Unified Admin Controller for Canvas Assets:
 * 1. Motion Graphics (individual licensing & pricing)
 * 2. Header Presets (individual & pack licensing & pricing)
 * 3. Button Libraries (pack/batch licensing & pricing)
 * 4. Icon Libraries (pack/batch licensing & pricing)
 */
class CanvasAssetAdminController extends Controller
{
    private const GRANTABLE_KINDS = [
        AssetRef::KIND_HEADER,
        AssetRef::KIND_FOOTER,
        AssetRef::KIND_SECTION,
        AssetRef::KIND_BUTTON_PACK,
        AssetRef::KIND_ICON_PACK,
        AssetRef::KIND_MOTION,
        AssetRef::KIND_TEMPLATE,
    ];

    public function __construct(
        protected CanvasAssetProvisioningService $provisioningService,
        protected CanvasAssetChangeRecorder $canvasChanges,
    ) {}

    public function index(Request $request): View
    {
        $activeTab = $request->query('tab', 'buttons');

        $buttonPacks = CanvasButtonPack::query()
            ->withCount('presets')
            ->with(['presets' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $iconPacks = CanvasIconPack::query()
            ->withCount('items')
            ->with(['items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $headerPresets = CanvasHeaderPreset::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $footerPresets = CanvasFooterPreset::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $sectionPresets = CanvasSectionPreset::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $motions = class_exists(MotionGraphic::class)
            ? MotionGraphic::query()->whereNull('archived_at')->orderBy('id')->get()
            : collect();

        $presetsBySlug = [];
        foreach ($headerPresets as $p) {
            $presetsBySlug[$p->slug] = $p;
        }
        foreach ($footerPresets as $p) {
            $presetsBySlug[$p->slug] = $p;
        }
        foreach ($sectionPresets as $p) {
            $presetsBySlug[$p->slug] = $p;
        }

        $templates = collect(TemplateLibrary::list())->map(function (array $template) use ($presetsBySlug): array {
            $key = substr($template['id'], strlen(TemplateLibrary::ID_PREFIX));
            $rule = AssetAccessCatalog::declaredRule(AssetRef::KIND_TEMPLATE, $key);
            $preset = $presetsBySlug[$key] ?? null;

            return [
                ...$template,
                'key' => $key,
                'access_label' => $rule?->isPublic ? 'عمومی' : 'اختصاصی',
                'access_type' => $preset?->access_type ?? 'free',
                'price' => (int) ($preset?->price ?? 0),
                'discount_price' => $preset?->discount_price !== null ? (int) $preset->discount_price : null,
            ];
        })->values();

        $sites = Site::query()->orderBy('title')->get(['id', 'title', 'domain']);
        $grantSites = $sites->map(fn (Site $site): array => [
            'id' => $site->id,
            'title' => $site->title,
            'domain' => $site->domain,
            'search' => mb_strtolower($site->title . ' ' . $site->domain),
        ])->values();

        // Versions for quick lookup
        $versions = CanvasAssetVersion::query()
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn ($v) => $v->asset_kind . ':' . ($v->asset_slug ?? $v->asset_key));

        $activeGrants = SiteAssetGrant::query()->active()
            ->with('site:id,title,domain')
            ->orderByDesc('id')
            ->get();

        // Build site-grant map and counts merging <kind>:<slug> with template:<slug>
        // so existing template:* grants remain visible under headers/footers/sections.
        $libraryDocs = TemplateLibrary::documents();
        $siteGrantsByAsset = [];
        foreach ($activeGrants as $grant) {
            $ref = $grant->asset_kind . ':' . $grant->asset_key;
            $siteGrantsByAsset[$ref][] = (int) $grant->site_id;
            if ($grant->asset_kind === AssetRef::KIND_TEMPLATE && isset($libraryDocs[$grant->asset_key])) {
                $docType = (string) ($libraryDocs[$grant->asset_key]['type'] ?? 'section');
                $presetKind = match ($docType) {
                    'header' => AssetRef::KIND_HEADER,
                    'footer' => AssetRef::KIND_FOOTER,
                    default => AssetRef::KIND_SECTION,
                };
                $siteGrantsByAsset[$presetKind . ':' . $grant->asset_key][] = (int) $grant->site_id;
            } elseif (in_array($grant->asset_kind, [AssetRef::KIND_HEADER, AssetRef::KIND_FOOTER, AssetRef::KIND_SECTION], true) && isset($libraryDocs[$grant->asset_key])) {
                $siteGrantsByAsset[AssetRef::KIND_TEMPLATE . ':' . $grant->asset_key][] = (int) $grant->site_id;
            }
        }
        $siteGrantsByAsset = collect($siteGrantsByAsset)->map(fn (array $ids) => array_values(array_unique($ids)));
        $grantCounts = $siteGrantsByAsset->map(fn (array $ids) => count($ids));

        $grantAssetCatalog = [
            AssetRef::KIND_BUTTON_PACK => $buttonPacks->map(fn (CanvasButtonPack $asset): array => [
                'id' => $asset->id,
                'key' => $asset->slug,
                'title' => $asset->title,
                'version' => $asset->current_version,
            ])->values(),
            AssetRef::KIND_ICON_PACK => $iconPacks->map(fn (CanvasIconPack $asset): array => [
                'id' => $asset->id,
                'key' => $asset->slug,
                'title' => $asset->title,
                'version' => $asset->current_version,
            ])->values(),
            AssetRef::KIND_HEADER => $headerPresets->map(fn (CanvasHeaderPreset $asset): array => [
                'id' => $asset->id,
                'key' => $asset->slug,
                'title' => $asset->title,
                'version' => $asset->current_version,
            ])->values(),
            AssetRef::KIND_FOOTER => $footerPresets->map(fn (CanvasFooterPreset $asset): array => [
                'id' => $asset->id,
                'key' => $asset->slug,
                'title' => $asset->title,
                'version' => $asset->current_version,
            ])->values(),
            AssetRef::KIND_SECTION => $sectionPresets->map(fn (CanvasSectionPreset $asset): array => [
                'id' => $asset->id,
                'key' => $asset->slug,
                'title' => $asset->title,
                'version' => $asset->current_version,
            ])->values(),
            AssetRef::KIND_MOTION => $motions->map(fn (MotionGraphic $asset): array => [
                'id' => $asset->id,
                'key' => $asset->slug,
                'title' => $asset->name,
                'version' => $asset->current_version ?: '1.0.0',
            ])->values(),
            AssetRef::KIND_TEMPLATE => $templates->map(fn (array $asset): array => [
                'id' => $asset['key'],
                'key' => $asset['key'],
                'title' => $asset['name'],
                'version' => '',
            ])->values(),
        ];

        return view('admin.canvas-assets.index', [
            'activeTab' => $activeTab,
            'buttonPacks' => $buttonPacks,
            'iconPacks' => $iconPacks,
            'headerPresets' => $headerPresets,
            'footerPresets' => $footerPresets,
            'sectionPresets' => $sectionPresets,
            'motions' => $motions,
            'templates' => $templates,
            'sites' => $sites,
            'grantSites' => $grantSites,
            'grantAssetCatalog' => $grantAssetCatalog,
            'grantCounts' => $grantCounts,
            'versions' => $versions,
            'activeGrants' => $activeGrants,
            'siteGrantsByAsset' => $siteGrantsByAsset,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // BUTTON PACKS & PRESETS
    // ─────────────────────────────────────────────────────────────

    public function storeButtonPack(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'nullable|string|max:100|unique:canvas_button_packs,slug',
            'category_label' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:1000',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'current_version' => 'nullable|string|max:20',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = !empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($data['title']);
        $data['current_version'] = ($data['current_version'] ?? null) ?: '1.0.0';
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;

        $pack = CanvasButtonPack::create($data);

        // Record initial version
        CanvasAssetVersion::firstOrCreate(
            [
                'asset_kind' => AssetRef::KIND_BUTTON_PACK,
                'asset_slug' => $pack->slug,
                'version' => $pack->current_version,
            ],
            [
                'changelog' => 'نسخه اولیه کتابخانه دکمه',
                'published_by_admin_id' => Auth::id(),
                'published_at' => now(),
            ]
        );

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'buttons'])
            ->with('success', "پک دکمه «{$pack->title}» با موفقیت ایجاد شد.");
    }

    public function updateButtonPack(Request $request, CanvasButtonPack $pack): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => ['required', 'string', 'max:100', Rule::unique('canvas_button_packs', 'slug')->ignore($pack->id)],
            'category_label' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:1000',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;

        $before = $this->canvasChanges->snapshot($pack, AssetRef::KIND_BUTTON_PACK);
        $pack->update($data);
        $this->canvasChanges->record($pack, AssetRef::KIND_BUTTON_PACK, $before, CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, Auth::id());

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'buttons'])
            ->with('success', "پک دکمه «{$pack->title}» بروزرسانی شد.");
    }

    public function destroyButtonPack(CanvasButtonPack $pack): RedirectResponse
    {
        $title = $pack->title;
        $slug = $pack->slug;

        // Cascade delete presets
        $pack->presets()->delete();

        // Cascade delete versions
        CanvasAssetVersion::where('asset_kind', AssetRef::KIND_BUTTON_PACK)
            ->where('asset_slug', $slug)
            ->delete();

        // Cascade delete grants & bust site cache
        $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_BUTTON_PACK)
            ->where('asset_key', $slug)
            ->pluck('site_id')
            ->unique()
            ->all();

        SiteAssetGrant::where('asset_kind', AssetRef::KIND_BUTTON_PACK)
            ->where('asset_key', $slug)
            ->delete();

        foreach ($siteIds as $siteId) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        $pack->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'buttons'])
            ->with('success', "پک دکمه «{$title}» و دسترسی‌ها و نسخه‌های مرتبط با موفقیت حذف شدند.");
    }

    public function storeButtonPreset(Request $request, CanvasButtonPack $pack): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'nullable|string|max:100',
            'css_tokens' => 'required',
            'preview_html' => 'nullable|string',
            'sort_order' => 'nullable|integer',
        ]);

        $data['pack_id'] = $pack->id;
        $data['slug'] = !empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($data['title']);

        if (is_string($data['css_tokens'])) {
            $decoded = json_decode($data['css_tokens'], true);
            $data['css_tokens'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

        $preset = CanvasButtonPreset::create($data);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'buttons'])
            ->with('success', "پریست «{$preset->title}» به پک افزوده شد.");
    }

    public function updateButtonPreset(Request $request, CanvasButtonPack $pack, CanvasButtonPreset $preset): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'required|string|max:100',
            'css_tokens' => 'required',
            'preview_html' => 'nullable|string',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);

        if (is_string($data['css_tokens'])) {
            $decoded = json_decode($data['css_tokens'], true);
            $data['css_tokens'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

        $preset->update($data);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'buttons'])
            ->with('success', "پریست «{$preset->title}» ویرایش شد.");
    }

    public function destroyButtonPreset(CanvasButtonPreset $preset): RedirectResponse
    {
        $title = $preset->title;
        $preset->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'buttons'])
            ->with('success', "پریست «{$title}» حذف شد.");
    }

    public function publishButtonPackVersion(Request $request, CanvasButtonPack $pack): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|string|max:20|regex:/^\d+\.\d+\.\d+$/',
            'changelog' => 'required|string|max:2000',
        ]);

        $newVer = $data['version'];
        $current = $pack->current_version;

        if (version_compare($newVer, $current, '<=')) {
            return redirect()->back()
                ->withErrors(['version' => "نسخه جدید ({$newVer}) باید بزرگتر از نسخه فعلی ({$current}) باشد."]);
        }

        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_BUTTON_PACK,
            'asset_slug' => $pack->slug,
            'version' => $newVer,
            'changelog' => $data['changelog'],
            'published_by_admin_id' => Auth::id(),
            'published_at' => now(),
        ]);

        $pack->update(['current_version' => $newVer]);
        CanvasAssetVersion::promote(AssetRef::KIND_BUTTON_PACK, $pack->slug, $newVer);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'buttons'])
            ->with('success', "نسخه {$newVer} پک «{$pack->title}» با موفقیت منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // ICON PACKS & ITEMS
    // ─────────────────────────────────────────────────────────────

    public function storeIconPack(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'nullable|string|max:100|unique:canvas_icon_packs,slug',
            'category_label' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:1000',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'current_version' => 'nullable|string|max:20',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = !empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($data['title']);
        $data['current_version'] = ($data['current_version'] ?? null) ?: '1.0.0';
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;

        $pack = CanvasIconPack::create($data);

        // Record initial version
        CanvasAssetVersion::firstOrCreate(
            [
                'asset_kind' => AssetRef::KIND_ICON_PACK,
                'asset_slug' => $pack->slug,
                'version' => $pack->current_version,
            ],
            [
                'changelog' => 'نسخه اولیه کتابخانه آیکن',
                'published_by_admin_id' => Auth::id(),
                'published_at' => now(),
            ]
        );

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'icons'])
            ->with('success', "پک آیکن «{$pack->title}» با موفقیت ایجاد شد.");
    }

    public function updateIconPack(Request $request, CanvasIconPack $pack): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => ['required', 'string', 'max:100', Rule::unique('canvas_icon_packs', 'slug')->ignore($pack->id)],
            'category_label' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:1000',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;

        $before = $this->canvasChanges->snapshot($pack, AssetRef::KIND_ICON_PACK);
        $pack->update($data);
        $this->canvasChanges->record($pack, AssetRef::KIND_ICON_PACK, $before, CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, Auth::id());

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'icons'])
            ->with('success', "پک آیکن «{$pack->title}» بروزرسانی شد.");
    }

    public function destroyIconPack(CanvasIconPack $pack): RedirectResponse
    {
        $title = $pack->title;
        $slug = $pack->slug;

        // Cascade delete items
        $pack->items()->delete();

        // Cascade delete versions
        CanvasAssetVersion::where('asset_kind', AssetRef::KIND_ICON_PACK)
            ->where('asset_slug', $slug)
            ->delete();

        // Cascade delete grants & bust site cache
        $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_ICON_PACK)
            ->where('asset_key', $slug)
            ->pluck('site_id')
            ->unique()
            ->all();

        SiteAssetGrant::where('asset_kind', AssetRef::KIND_ICON_PACK)
            ->where('asset_key', $slug)
            ->delete();

        foreach ($siteIds as $siteId) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        $pack->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'icons'])
            ->with('success', "پک آیکن «{$title}» و دسترسی‌ها و نسخه‌های مرتبط با موفقیت حذف شدند.");
    }

    public function storeIconItem(Request $request, CanvasIconPack $pack): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'nullable|string|max:100',
            'keywords' => 'nullable|string|max:255',
            'svg_content' => 'required|string',
            'view_box' => 'nullable|string|max:50',
            'sort_order' => 'nullable|integer',
        ]);

        $data['pack_id'] = $pack->id;
        $data['slug'] = !empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($data['title']);
        $data['view_box'] = $data['view_box'] ?: '0 0 24 24';

        // Sanitize SVG (strip malicious scripts / event handlers)
        $cleanSvg = $this->sanitizeSvg($data['svg_content']);
        if (empty($cleanSvg)) {
            return redirect()->back()
                ->withErrors(['svg_content' => 'محتوای SVG معتبر نیست یا شامل تگ‌های غیرمجاز است.']);
        }
        $data['svg_content'] = $cleanSvg;

        $item = CanvasIconItem::create($data);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'icons'])
            ->with('success', "آیکن «{$item->title}» به پک افزوده شد.");
    }

    public function destroyIconItem(CanvasIconItem $item): RedirectResponse
    {
        $title = $item->title;
        $item->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'icons'])
            ->with('success', "آیکن «{$title}» حذف شد.");
    }

    public function publishIconPackVersion(Request $request, CanvasIconPack $pack): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|string|max:20|regex:/^\d+\.\d+\.\d+$/',
            'changelog' => 'required|string|max:2000',
        ]);

        $newVer = $data['version'];
        $current = $pack->current_version;

        if (version_compare($newVer, $current, '<=')) {
            return redirect()->back()
                ->withErrors(['version' => "نسخه جدید ({$newVer}) باید بزرگتر از نسخه فعلی ({$current}) باشد."]);
        }

        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_ICON_PACK,
            'asset_slug' => $pack->slug,
            'version' => $newVer,
            'changelog' => $data['changelog'],
            'published_by_admin_id' => Auth::id(),
            'published_at' => now(),
        ]);

        $pack->update(['current_version' => $newVer]);
        CanvasAssetVersion::promote(AssetRef::KIND_ICON_PACK, $pack->slug, $newVer);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'icons'])
            ->with('success', "نسخه {$newVer} پک «{$pack->title}» با موفقیت منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // HEADER PRESETS
    // ─────────────────────────────────────────────────────────────

    public function storeHeaderPreset(Request $request, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'required|string|max:100|unique:canvas_header_presets,slug',
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'component_alias' => 'nullable|string|max:100',
            'blocks' => 'nullable',
            'current_version' => 'nullable|string|max:20',
            'default_config' => 'nullable',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['current_version'] = ($data['current_version'] ?? null) ?: '1.0.0';
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;
        $data['category_label'] = trim((string) ($data['category_label'] ?? '')) !== '' ? $data['category_label'] : 'ناوبری';

        // component_alias / default_config are legacy editor inputs and are not
        // columns on canvas_header_presets; keeping them in the payload was one
        // of the ways a valid-looking form could still 500.
        unset($data['component_alias'], $data['default_config']);

        $rawBlocks = $data['blocks'] ?? null;
        $data['blocks'] = ($rawBlocks === null || $rawBlocks === '' || $rawBlocks === '[]')
            ? []
            : $this->normalizeSafely($normalizer, $rawBlocks, 'header', $data['slug'])['blocks'];

        try {
            $preset = CanvasHeaderPreset::create($data);

            // Record initial version
            CanvasAssetVersion::firstOrCreate(
                [
                    'asset_kind' => AssetRef::KIND_HEADER,
                    'asset_slug' => $preset->slug,
                    'version' => $preset->current_version,
                ],
                [
                    'changelog' => 'نسخه اولیه قالب هدر',
                    'published_by_admin_id' => Auth::id(),
                    'published_at' => now(),
                ]
            );
        } catch (\Throwable $e) {
            throw $this->persistFailure('ایجاد قالب هدر', $e);
        }

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', "قالب هدر «{$preset->title}» ایجاد شد.");
    }

    public function updateHeaderPreset(Request $request, CanvasHeaderPreset $preset, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => ['required', 'string', 'max:100', Rule::unique('canvas_header_presets', 'slug')->ignore($preset->id)],
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'component_alias' => 'nullable|string|max:100',
            'blocks' => 'nullable',
            'default_config' => 'nullable',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;
        $data['category_label'] = trim((string) ($data['category_label'] ?? '')) !== '' ? $data['category_label'] : 'ناوبری';

        unset($data['component_alias'], $data['default_config']);

        if (array_key_exists('blocks', $data)) {
            $rawBlocks = $data['blocks'];
            $data['blocks'] = ($rawBlocks === null || $rawBlocks === '' || $rawBlocks === '[]')
                ? []
                : $this->normalizeSafely($normalizer, $rawBlocks, 'header', $data['slug'])['blocks'];
        }

        $before = $this->canvasChanges->snapshot($preset, AssetRef::KIND_HEADER);
        $preset->update($data);
        $this->canvasChanges->record($preset, AssetRef::KIND_HEADER, $before, CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, Auth::id());

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', "قالب هدر «{$preset->title}» بروزرسانی شد.");
    }

    public function destroyHeaderPreset(CanvasHeaderPreset $preset): RedirectResponse
    {
        if (BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_HEADER, (string) $preset->slug)) {
            return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
                ->with('error', 'ساختار پایه («' . $preset->title . '» — ' . BaseStructureRegistry::baseIdForFamily('header') . ') قابل حذف نیست و در برابر حذف محافظت شده است.');
        }

        $title = $preset->title;
        $slug = $preset->slug;

        // Cascade delete versions
        CanvasAssetVersion::where('asset_kind', AssetRef::KIND_HEADER)
            ->where('asset_slug', $slug)
            ->delete();

        // Cascade delete grants & bust site cache
        $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_HEADER)
            ->where('asset_key', $slug)
            ->pluck('site_id')
            ->unique()
            ->all();

        SiteAssetGrant::where('asset_kind', AssetRef::KIND_HEADER)
            ->where('asset_key', $slug)
            ->delete();

        foreach ($siteIds as $siteId) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        $preset->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', "قالب هدر «{$title}» و تمام دسترسی‌ها و نسخه‌های مرتبط با موفقیت حذف شدند.");
    }

    public function publishHeaderPresetVersion(Request $request, CanvasHeaderPreset $preset): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|string|max:20|regex:/^\d+\.\d+\.\d+$/',
            'changelog' => 'required|string|max:2000',
        ]);

        $newVer = $data['version'];
        $current = $preset->current_version;

        if (version_compare($newVer, $current, '<=')) {
            return redirect()->back()
                ->withErrors(['version' => "نسخه جدید ({$newVer}) باید بزرگتر از نسخه فعلی ({$current}) باشد."]);
        }

        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_HEADER,
            'asset_slug' => $preset->slug,
            'version' => $newVer,
            'changelog' => $data['changelog'],
            'published_by_admin_id' => Auth::id(),
            'published_at' => now(),
        ]);

        $preset->update(['current_version' => $newVer]);
        CanvasAssetVersion::promote(AssetRef::KIND_HEADER, $preset->slug, $newVer);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', "نسخه {$newVer} هدر «{$preset->title}» منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // FOOTER PRESETS
    // ─────────────────────────────────────────────────────────────

    public function storeFooterPreset(Request $request, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'required|string|max:100|unique:canvas_footer_presets,slug',
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'blocks' => 'nullable',
            'current_version' => 'nullable|string|max:20',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['current_version'] = ($data['current_version'] ?? null) ?: '1.0.0';
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;
        $data['category_label'] = trim((string) ($data['category_label'] ?? '')) !== '' ? $data['category_label'] : 'فوتر';

        $rawBlocks = $data['blocks'] ?? null;
        $data['blocks'] = ($rawBlocks === null || $rawBlocks === '' || $rawBlocks === '[]')
            ? []
            : $this->normalizeSafely($normalizer, $rawBlocks, 'footer', $data['slug'])['blocks'];

        try {
            $preset = CanvasFooterPreset::create($data);

            CanvasAssetVersion::firstOrCreate(
                [
                    'asset_kind' => AssetRef::KIND_FOOTER,
                    'asset_slug' => $preset->slug,
                    'version' => $preset->current_version,
                ],
                [
                    'changelog' => 'نسخه اولیه قالب فوتر',
                    'published_by_admin_id' => Auth::id(),
                    'published_at' => now(),
                ]
            );
        } catch (\Throwable $e) {
            throw $this->persistFailure('ایجاد قالب فوتر', $e);
        }

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
            ->with('success', "قالب فوتر «{$preset->title}» ایجاد شد.");
    }

    public function updateFooterPreset(Request $request, CanvasFooterPreset $preset, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => ['required', 'string', 'max:100', Rule::unique('canvas_footer_presets', 'slug')->ignore($preset->id)],
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'blocks' => 'nullable',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;
        $data['category_label'] = trim((string) ($data['category_label'] ?? '')) !== '' ? $data['category_label'] : 'فوتر';

        if (array_key_exists('blocks', $data)) {
            $rawBlocks = $data['blocks'];
            $data['blocks'] = ($rawBlocks === null || $rawBlocks === '' || $rawBlocks === '[]')
                ? []
                : $this->normalizeSafely($normalizer, $rawBlocks, 'footer', $data['slug'])['blocks'];
        }

        try {
            $before = $this->canvasChanges->snapshot($preset, AssetRef::KIND_FOOTER);
            $preset->update($data);
            $this->canvasChanges->record($preset, AssetRef::KIND_FOOTER, $before, CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, Auth::id());
        } catch (\Throwable $e) {
            throw $this->persistFailure('بروزرسانی قالب فوتر', $e);
        }

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
            ->with('success', "قالب فوتر «{$preset->title}» بروزرسانی شد.");
    }

    public function destroyFooterPreset(CanvasFooterPreset $preset): RedirectResponse
    {
        if (BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_FOOTER, (string) $preset->slug)) {
            return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
                ->with('error', 'ساختار پایه («' . $preset->title . '» — ' . BaseStructureRegistry::baseIdForFamily('footer') . ') قابل حذف نیست و در برابر حذف محافظت شده است.');
        }

        $title = $preset->title;
        $slug = $preset->slug;

        // Cascade delete versions
        CanvasAssetVersion::where('asset_kind', AssetRef::KIND_FOOTER)
            ->where('asset_slug', $slug)
            ->delete();

        // Cascade delete grants & bust site cache
        $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_FOOTER)
            ->where('asset_key', $slug)
            ->pluck('site_id')
            ->unique()
            ->all();

        SiteAssetGrant::where('asset_kind', AssetRef::KIND_FOOTER)
            ->where('asset_key', $slug)
            ->delete();

        foreach ($siteIds as $siteId) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        $preset->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
            ->with('success', "قالب فوتر «{$title}» و تمام دسترسی‌ها و نسخه‌های مرتبط با موفقیت حذف شدند.");
    }

    public function publishFooterPresetVersion(Request $request, CanvasFooterPreset $preset): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|string|max:20|regex:/^\d+\.\d+\.\d+$/',
            'changelog' => 'required|string|max:2000',
        ]);

        $newVer = $data['version'];
        $current = $preset->current_version;

        if (version_compare($newVer, $current, '<=')) {
            return redirect()->back()
                ->withErrors(['version' => "نسخه جدید ({$newVer}) باید بزرگتر از نسخه فعلی ({$current}) باشد."]);
        }

        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_FOOTER,
            'asset_slug' => $preset->slug,
            'version' => $newVer,
            'changelog' => $data['changelog'],
            'published_by_admin_id' => Auth::id(),
            'published_at' => now(),
        ]);

        $preset->update(['current_version' => $newVer]);
        CanvasAssetVersion::promote(AssetRef::KIND_FOOTER, $preset->slug, $newVer);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
            ->with('success', "نسخه {$newVer} فوتر «{$preset->title}» منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // SECTION PRESETS
    // ─────────────────────────────────────────────────────────────

    public function storeSectionPreset(Request $request, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'required|string|max:100|unique:canvas_section_presets,slug',
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'blocks' => 'nullable',
            'current_version' => 'nullable|string|max:20',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['current_version'] = ($data['current_version'] ?? null) ?: '1.0.0';
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;
        $data['category_label'] = trim((string) ($data['category_label'] ?? '')) !== '' ? $data['category_label'] : 'سکشن';

        $rawBlocks = $data['blocks'] ?? null;
        $data['blocks'] = ($rawBlocks === null || $rawBlocks === '' || $rawBlocks === '[]')
            ? []
            : $this->normalizeSafely($normalizer, $rawBlocks, 'section', $data['slug'])['blocks'];

        try {
            $preset = CanvasSectionPreset::create($data);

            CanvasAssetVersion::firstOrCreate(
                [
                    'asset_kind' => AssetRef::KIND_SECTION,
                    'asset_slug' => $preset->slug,
                    'version' => $preset->current_version,
                ],
                [
                    'changelog' => 'نسخه اولیه سکشن آماده',
                    'published_by_admin_id' => Auth::id(),
                    'published_at' => now(),
                ]
            );
        } catch (\Throwable $e) {
            throw $this->persistFailure('ایجاد سکشن آماده', $e);
        }

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'sections'])
            ->with('success', "سکشن آماده «{$preset->title}» ایجاد شد.");
    }

    public function updateSectionPreset(Request $request, CanvasSectionPreset $preset, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => ['required', 'string', 'max:100', Rule::unique('canvas_section_presets', 'slug')->ignore($preset->id)],
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'blocks' => 'nullable',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $data['slug'] = Str::slug($data['slug']);
        $data['is_active'] = $request->has('is_active');
        $data['price'] = $data['price'] ?? 0;

        if (array_key_exists('blocks', $data)) {
            $rawBlocks = $data['blocks'];
            $data['blocks'] = ($rawBlocks === null || $rawBlocks === '' || $rawBlocks === '[]')
                ? []
                : $this->normalizeSafely($normalizer, $rawBlocks, 'section', $data['slug'])['blocks'];
        }

        try {
            $before = $this->canvasChanges->snapshot($preset, AssetRef::KIND_SECTION);
            $preset->update($data);
            $this->canvasChanges->record($preset, AssetRef::KIND_SECTION, $before, CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, Auth::id());
        } catch (\Throwable $e) {
            throw $this->persistFailure('بروزرسانی سکشن آماده', $e);
        }

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'sections'])
            ->with('success', "سکشن آماده «{$preset->title}» بروزرسانی شد.");
    }

    public function destroySectionPreset(CanvasSectionPreset $preset): RedirectResponse
    {
        if (BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_SECTION, (string) $preset->slug)) {
            return redirect()->route('admin.canvas-assets.index', ['tab' => 'sections'])
                ->with('error', 'ساختار پایه («' . $preset->title . '» — ' . BaseStructureRegistry::baseIdForFamily('section') . ') قابل حذف نیست و در برابر حذف محافظت شده است.');
        }

        $title = $preset->title;
        $slug = $preset->slug;

        // Cascade delete versions
        CanvasAssetVersion::where('asset_kind', AssetRef::KIND_SECTION)
            ->where('asset_slug', $slug)
            ->delete();

        // Cascade delete grants & bust site cache
        $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_SECTION)
            ->where('asset_key', $slug)
            ->pluck('site_id')
            ->unique()
            ->all();

        SiteAssetGrant::where('asset_kind', AssetRef::KIND_SECTION)
            ->where('asset_key', $slug)
            ->delete();

        foreach ($siteIds as $siteId) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        $preset->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'sections'])
            ->with('success', "سکشن آماده «{$title}» و تمام دسترسی‌ها و نسخه‌های مرتبط با موفقیت حذف شدند.");
    }

    public function publishSectionPresetVersion(Request $request, CanvasSectionPreset $preset): RedirectResponse
    {
        $data = $request->validate([
            'version' => 'required|string|max:20|regex:/^\d+\.\d+\.\d+$/',
            'changelog' => 'required|string|max:2000',
        ]);

        $newVer = $data['version'];
        $current = $preset->current_version;

        if (version_compare($newVer, $current, '<=')) {
            return redirect()->back()
                ->withErrors(['version' => "نسخه جدید ({$newVer}) باید بزرگتر از نسخه فعلی ({$current}) باشد."]);
        }

        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_SECTION,
            'asset_slug' => $preset->slug,
            'version' => $newVer,
            'changelog' => $data['changelog'],
            'published_by_admin_id' => Auth::id(),
            'published_at' => now(),
        ]);

        $preset->update(['current_version' => $newVer]);
        CanvasAssetVersion::promote(AssetRef::KIND_SECTION, $preset->slug, $newVer);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'sections'])
            ->with('success', "نسخه {$newVer} سکشن «{$preset->title}» منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // MOTION GRAPHICS COMMERCIAL & VERSIONS
    // ─────────────────────────────────────────────────────────────

    public function updateMotionCommercial(Request $request, int $id): RedirectResponse
    {
        $motion = MotionGraphic::findOrFail($id);

        $data = $request->validate([
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'current_version' => 'nullable|string|max:20',
        ]);

        $data['current_version'] = ($data['current_version'] ?? null) ?: ($motion->current_version ?: '1.0.0');
        $data['price'] = $data['access_type'] === 'free' ? 0 : (int) ($data['price'] ?? 0);
        if ($data['access_type'] === 'free') {
            $data['discount_price'] = null;
        }

        $before = $this->canvasChanges->snapshot($motion, AssetRef::KIND_MOTION);
        $motion->update($data);
        $this->canvasChanges->record($motion, AssetRef::KIND_MOTION, $before, CanvasAssetChangeLog::SOURCE_SAAS_ADMIN, Auth::id());

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'motions'])
            ->with('success', "تنظیمات تجاری موشن «{$motion->name}» ذخیره شد.");
    }

    /**
     * Unified commercial pricing & free/paid toggle across ALL Canvas asset tabs:
     * buttons, icons, headers, footers, sections, motions, and library templates.
     */
    public function updateCommercial(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_kind' => ['required', Rule::in(self::GRANTABLE_KINDS)],
            'asset_key' => 'required|string|max:120',
            'access_type' => ['required', Rule::in(['free', 'paid'])],
            'price' => 'nullable|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'tab' => 'nullable|string|max:40',
        ]);

        $kind = (string) $data['asset_kind'];
        $key = (string) $data['asset_key'];
        $accessType = (string) $data['access_type'];
        $price = $accessType === 'free' ? 0 : (int) ($data['price'] ?? 0);
        $discountPrice = ($accessType === 'paid' && isset($data['discount_price']) && $data['discount_price'] !== '' && $data['discount_price'] !== null)
            ? (int) $data['discount_price']
            : null;

        if ($accessType === 'paid' && ($data['price'] === null || $data['price'] === '')) {
            throw ValidationException::withMessages(['price' => 'برای دارایی پولی، وارد کردن مبلغ قیمت الزامی است.']);
        }

        $payload = [
            'access_type' => $accessType,
            'price' => $price,
            'discount_price' => $discountPrice,
        ];

        $defaultTab = match ($kind) {
            AssetRef::KIND_BUTTON_PACK => 'buttons',
            AssetRef::KIND_ICON_PACK => 'icons',
            AssetRef::KIND_HEADER => 'headers',
            AssetRef::KIND_FOOTER => 'footers',
            AssetRef::KIND_SECTION => 'sections',
            AssetRef::KIND_MOTION => 'motions',
            AssetRef::KIND_TEMPLATE => 'templates',
            default => 'headers',
        };
        $tab = $data['tab'] ?: $defaultTab;

        $title = $key;
        if ($kind === AssetRef::KIND_BUTTON_PACK) {
            $model = CanvasButtonPack::where('slug', $key)->firstOrFail();
            $model->update($payload);
            $title = $model->title;
        } elseif ($kind === AssetRef::KIND_ICON_PACK) {
            $model = CanvasIconPack::where('slug', $key)->firstOrFail();
            $model->update($payload);
            $title = $model->title;
        } elseif ($kind === AssetRef::KIND_HEADER) {
            $model = CanvasHeaderPreset::where('slug', $key)->firstOrFail();
            $model->update($payload);
            $title = $model->title;
        } elseif ($kind === AssetRef::KIND_FOOTER) {
            $model = CanvasFooterPreset::where('slug', $key)->firstOrFail();
            $model->update($payload);
            $title = $model->title;
        } elseif ($kind === AssetRef::KIND_SECTION) {
            $model = CanvasSectionPreset::where('slug', $key)->firstOrFail();
            $model->update($payload);
            $title = $model->title;
        } elseif ($kind === AssetRef::KIND_MOTION) {
            $model = MotionGraphic::where('slug', $key)->firstOrFail();
            $model->update($payload);
            $title = $model->name;
        } elseif ($kind === AssetRef::KIND_TEMPLATE) {
            $libId = TemplateLibrary::ID_PREFIX . $key;
            if (! TemplateLibrary::isLibraryId($libId)) {
                throw ValidationException::withMessages(['asset_key' => 'قالب کتابخانه یافت نشد.']);
            }
            $doc = TemplateLibrary::documents()[$key];
            $docType = (string) ($doc['type'] ?? 'section');
            $modelClass = match ($docType) {
                'header' => CanvasHeaderPreset::class,
                'footer' => CanvasFooterPreset::class,
                default => CanvasSectionPreset::class,
            };
            $preset = $modelClass::query()->firstOrNew(['slug' => $key]);
            if (! $preset->exists) {
                $found = TemplateLibrary::find($libId);
                $preset->fill([
                    'title' => (string) ($doc['name'] ?? $key),
                    'description' => (string) ($doc['description'] ?? ''),
                    'category_label' => (string) ($doc['category'] ?? 'عمومی'),
                    'preview_image' => isset($doc['thumbnail']) ? TemplateLibrary::mediaUrl($doc['thumbnail']) : null,
                    'blocks' => $found['blocks'] ?? [],
                    'current_version' => '1.0.0',
                    'is_active' => true,
                    'sort_order' => 50,
                ]);
            }
            $preset->fill($payload)->save();
            $title = $preset->title;
        }

        SiteAssetEntitlementService::bustAssetCache($kind, $key);
        if ($kind === AssetRef::KIND_TEMPLATE) {
            foreach ([AssetRef::KIND_HEADER, AssetRef::KIND_FOOTER, AssetRef::KIND_SECTION] as $presetKind) {
                SiteAssetEntitlementService::bustAssetCache($presetKind, $key);
            }
        } else {
            SiteAssetEntitlementService::bustAssetCache(AssetRef::KIND_TEMPLATE, $key);
        }

        $statusText = $accessType === 'free' ? 'رایگان' : ('پولی (' . number_format($price) . ' تومان)');

        return redirect()->route('admin.canvas-assets.index', ['tab' => $tab])
            ->with('success', "قیمت‌گذاری «{$title}» به حالت {$statusText} بروزرسانی شد.");
    }

    public function publishMotionVersion(Request $request, int $id): RedirectResponse
    {
        $motion = MotionGraphic::findOrFail($id);

        $data = $request->validate([
            'version' => 'required|string|max:20|regex:/^\d+\.\d+\.\d+$/',
            'changelog' => 'required|string|max:2000',
        ]);

        $newVer = $data['version'];
        $current = $motion->current_version ?: '1.0.0';

        if (version_compare($newVer, $current, '<=')) {
            return redirect()->back()
                ->withErrors(['version' => "نسخه جدید ({$newVer}) باید بزرگتر از نسخه فعلی ({$current}) باشد."]);
        }

        CanvasAssetVersion::create([
            'asset_kind' => AssetRef::KIND_MOTION,
            'asset_slug' => $motion->slug,
            'version' => $newVer,
            'changelog' => $data['changelog'],
            'published_by_admin_id' => Auth::id(),
            'published_at' => now(),
        ]);

        $motion->update(['current_version' => $newVer]);
        CanvasAssetVersion::promote(AssetRef::KIND_MOTION, $motion->slug, $newVer);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'motions'])
            ->with('success', "نسخه {$newVer} موشن «{$motion->name}» منتشر شد.");
    }

    public function destroyMotion(int $id): RedirectResponse
    {
        $motion = MotionGraphic::findOrFail($id);
        $name = $motion->name;
        $slug = $motion->slug;
        $uuid = $motion->uuid;

        // Cascade delete versions
        CanvasAssetVersion::where('asset_kind', AssetRef::KIND_MOTION)
            ->whereIn('asset_slug', [$slug, $uuid])
            ->delete();

        // Cascade delete grants & bust site cache
        $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_MOTION)
            ->where(fn ($q) => $q->where('asset_key', $slug)->orWhere('asset_key', $uuid))
            ->pluck('site_id')
            ->unique()
            ->all();

        SiteAssetGrant::where('asset_kind', AssetRef::KIND_MOTION)
            ->where(fn ($q) => $q->where('asset_key', $slug)->orWhere('asset_key', $uuid))
            ->delete();

        if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
            foreach ($siteIds as $siteId) {
                SiteAssetEntitlementService::bustSiteCache($siteId);
            }
        }

        $motion->versions()->delete();
        $motion->delete();

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'motions'])
            ->with('success', "موشن گرافیک «{$name}» و تمام دسترسی‌ها و نسخه‌های مرتبط با موفقیت حذف شدند.");
    }

    // ─────────────────────────────────────────────────────────────
    // GRANT & REVOKE TO SITES (SINGLE & BULK)
    // ─────────────────────────────────────────────────────────────

    public function grantAsset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_kind' => ['required', Rule::in(self::GRANTABLE_KINDS)],
            'asset_key' => 'required|string|max:120',
            'site_ids' => 'required|array|min:1',
            'site_ids.*' => 'integer|exists:sites,id',
            'version' => 'nullable|string|max:20',
            'reference' => 'nullable|string|max:191',
        ]);

        $this->assertManagedAsset($data['asset_kind'], $data['asset_key'], 'asset_key');
        $siteIds = array_values(array_unique(array_map('intval', $data['site_ids'])));
        $count = $this->provisioningService->grantToMultipleSites(
            $siteIds,
            $data['asset_kind'],
            $data['asset_key'],
            $data['version'] ?? null,
            SiteAssetGrant::SOURCE_ADMIN_GRANT,
            $data['reference'] ?? null,
            Auth::id()
        );

        foreach ($siteIds as $siteId) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        return redirect()->back()
            ->with('success', "دسترسی دارایی «{$data['asset_key']}» برای {$count} سایت با موفقیت فعال شد.");
    }

    public function bulkGrantAssets(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'assets' => 'required|array|min:1|max:500',
            'assets.*' => 'required|array',
            'assets.*.asset_kind' => ['required', Rule::in(self::GRANTABLE_KINDS)],
            'assets.*.asset_key' => 'required|string|max:120',
            'assets.*.version' => 'nullable|string|max:20',
            'site_ids' => 'required|array|min:1',
            'site_ids.*' => 'integer|exists:sites,id',
            'reference' => 'nullable|string|max:191',
        ]);

        foreach ($data['assets'] as $index => $asset) {
            $this->assertManagedAsset($asset['asset_kind'], $asset['asset_key'], "assets.{$index}.asset_key");
        }

        $siteIds = array_values(array_unique(array_map('intval', $data['site_ids'])));
        $count = $this->provisioningService->grantAssetsToMultipleSites(
            $siteIds,
            $data['assets'],
            SiteAssetGrant::SOURCE_ADMIN_GRANT,
            $data['reference'] ?? null,
            Auth::id(),
        );

        foreach ($siteIds as $siteId) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        $siteCount = count($siteIds);
        $assetCount = intdiv($count, $siteCount);

        return redirect()->back()
            ->with('success', "{$count} اختصاص برای {$assetCount} دارایی و {$siteCount} سایت با موفقیت فعال شد.");
    }

    private function assertManagedAsset(string $kind, string $key, string $field): void
    {
        $exists = match ($kind) {
            AssetRef::KIND_HEADER => CanvasHeaderPreset::query()->where('slug', $key)->exists(),
            AssetRef::KIND_FOOTER => CanvasFooterPreset::query()->where('slug', $key)->exists(),
            AssetRef::KIND_SECTION => CanvasSectionPreset::query()->where('slug', $key)->exists(),
            AssetRef::KIND_BUTTON_PACK => CanvasButtonPack::query()->where('slug', $key)->exists(),
            AssetRef::KIND_ICON_PACK => CanvasIconPack::query()->where('slug', $key)->exists(),
            AssetRef::KIND_MOTION => class_exists(MotionGraphic::class)
                && MotionGraphic::query()->where('slug', $key)->whereNull('archived_at')->exists(),
            AssetRef::KIND_TEMPLATE => TemplateLibrary::isLibraryId(TemplateLibrary::ID_PREFIX . $key),
            default => false,
        };

        if (!$exists || !AssetRef::isValid($kind . ':' . $key)) {
            throw ValidationException::withMessages([$field => 'دارایی انتخاب‌شده در مدیریت Canvas یافت نشد.']);
        }
    }

    public function revokeAsset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'asset_kind' => ['required', Rule::in(AssetRef::KINDS)],
            'asset_key' => 'required|string|max:100',
            'site_ids' => 'required|array|min:1',
            'site_ids.*' => 'integer|exists:sites,id',
        ]);

        $siteIds = array_map('intval', $data['site_ids']);
        $count = $this->provisioningService->revokeFromMultipleSites(
            $siteIds,
            $data['asset_kind'],
            $data['asset_key'],
            Auth::id()
        );

        return redirect()->back()
            ->with('success', "دسترسی دارایی «{$data['asset_key']}» از {$count} سایت لغو شد.");
    }

    public function destroyGrant($grant): RedirectResponse
    {
        $grantModel = $grant instanceof SiteAssetGrant ? $grant : SiteAssetGrant::findOrFail($grant);
        $siteId = $grantModel->site_id;
        $kind = (string) $grantModel->asset_kind;
        $key = (string) $grantModel->asset_key;
        $label = "{$kind}:{$key}";

        $grantModel->delete();

        if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
            SiteAssetEntitlementService::bustSiteCache($siteId);
        }

        return redirect()->back()
            ->with('success', "دسترسی دارایی «{$label}» از سایت با موفقیت لغو و حذف شد.");
    }

    public function bulkDestroyGrants(Request $request): RedirectResponse
    {
        $grantIds = $request->input('grant_ids', []);
        if (is_string($grantIds)) {
            $grantIds = json_decode($grantIds, true) ?: explode(',', $grantIds);
        }
        $grantIds = array_filter(array_map('intval', (array) $grantIds));

        if (empty($grantIds)) {
            return redirect()->back()->with('warning', 'هیچ گرنتی برای حذف انتخاب نشده است.');
        }

        $grants = SiteAssetGrant::whereIn('id', $grantIds)->get();
        $siteIds = $grants->pluck('site_id')->unique()->all();
        $count = $grants->count();

        SiteAssetGrant::whereIn('id', $grantIds)->delete();

        if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
            foreach ($siteIds as $siteId) {
                SiteAssetEntitlementService::bustSiteCache($siteId);
            }
        }

        return redirect()->back()->with('success', "تعداد {$count} گرنت فعال با موفقیت حذف شدند.");
    }

    public function bulkDestroyAssets(Request $request): RedirectResponse
    {
        $assetKind = (string) $request->input('asset_kind');
        $ids = $request->input('ids', []);
        if (is_string($ids)) {
            $ids = json_decode($ids, true) ?: explode(',', $ids);
        }
        $ids = array_filter(array_map('intval', (array) $ids));

        if (empty($ids)) {
            return redirect()->back()->with('warning', 'هیچ دارایی برای حذف انتخاب نشده است.');
        }

        $count = 0;
        $tab = 'buttons';

        switch ($assetKind) {
            case AssetRef::KIND_BUTTON_PACK:
            case 'button_pack':
            case 'buttons':
                $tab = 'buttons';
                $packs = CanvasButtonPack::whereIn('id', $ids)->get();
                foreach ($packs as $pack) {
                    $slug = $pack->slug;
                    CanvasAssetVersion::where('asset_kind', AssetRef::KIND_BUTTON_PACK)
                        ->where('asset_slug', $slug)
                        ->delete();
                    $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_BUTTON_PACK)
                        ->where('asset_key', $slug)->pluck('site_id')->unique()->all();
                    SiteAssetGrant::where('asset_kind', AssetRef::KIND_BUTTON_PACK)->where('asset_key', $slug)->delete();
                    if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
                        foreach ($siteIds as $siteId) {
                            SiteAssetEntitlementService::bustSiteCache($siteId);
                        }
                    }
                    $pack->presets()->delete();
                    $pack->delete();
                    $count++;
                }
                break;

            case AssetRef::KIND_ICON_PACK:
            case 'icon_pack':
            case 'icons':
                $tab = 'icons';
                $packs = CanvasIconPack::whereIn('id', $ids)->get();
                foreach ($packs as $pack) {
                    $slug = $pack->slug;
                    CanvasAssetVersion::where('asset_kind', AssetRef::KIND_ICON_PACK)
                        ->where('asset_slug', $slug)
                        ->delete();
                    $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_ICON_PACK)
                        ->where('asset_key', $slug)->pluck('site_id')->unique()->all();
                    SiteAssetGrant::where('asset_kind', AssetRef::KIND_ICON_PACK)->where('asset_key', $slug)->delete();
                    if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
                        foreach ($siteIds as $siteId) {
                            SiteAssetEntitlementService::bustSiteCache($siteId);
                        }
                    }
                    $pack->items()->delete();
                    $pack->delete();
                    $count++;
                }
                break;

            case AssetRef::KIND_HEADER:
            case 'header':
            case 'headers':
                $tab = 'headers';
                $presets = CanvasHeaderPreset::whereIn('id', $ids)->get();
                foreach ($presets as $preset) {
                    $slug = (string) $preset->slug;
                    if (BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_HEADER, $slug)) {
                        continue;
                    }
                    CanvasAssetVersion::where('asset_kind', AssetRef::KIND_HEADER)
                        ->where('asset_slug', $slug)
                        ->delete();
                    $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_HEADER)
                        ->where('asset_key', $slug)->pluck('site_id')->unique()->all();
                    SiteAssetGrant::where('asset_kind', AssetRef::KIND_HEADER)->where('asset_key', $slug)->delete();
                    if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
                        foreach ($siteIds as $siteId) {
                            SiteAssetEntitlementService::bustSiteCache($siteId);
                        }
                    }
                    $preset->delete();
                    $count++;
                }
                break;

            case AssetRef::KIND_FOOTER:
            case 'footer':
            case 'footers':
                $tab = 'footers';
                $presets = CanvasFooterPreset::whereIn('id', $ids)->get();
                foreach ($presets as $preset) {
                    $slug = (string) $preset->slug;
                    if (BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_FOOTER, $slug)) {
                        continue;
                    }
                    CanvasAssetVersion::where('asset_kind', AssetRef::KIND_FOOTER)
                        ->where('asset_slug', $slug)
                        ->delete();
                    $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_FOOTER)
                        ->where('asset_key', $slug)->pluck('site_id')->unique()->all();
                    SiteAssetGrant::where('asset_kind', AssetRef::KIND_FOOTER)->where('asset_key', $slug)->delete();
                    if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
                        foreach ($siteIds as $siteId) {
                            SiteAssetEntitlementService::bustSiteCache($siteId);
                        }
                    }
                    $preset->delete();
                    $count++;
                }
                break;

            case AssetRef::KIND_SECTION:
            case 'section':
            case 'sections':
                $tab = 'sections';
                $presets = CanvasSectionPreset::whereIn('id', $ids)->get();
                foreach ($presets as $preset) {
                    $slug = (string) $preset->slug;
                    if (BaseStructureRegistry::isBasePresetSlug(AssetRef::KIND_SECTION, $slug)) {
                        continue;
                    }
                    CanvasAssetVersion::where('asset_kind', AssetRef::KIND_SECTION)
                        ->where('asset_slug', $slug)
                        ->delete();
                    $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_SECTION)
                        ->where('asset_key', $slug)->pluck('site_id')->unique()->all();
                    SiteAssetGrant::where('asset_kind', AssetRef::KIND_SECTION)->where('asset_key', $slug)->delete();
                    if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
                        foreach ($siteIds as $siteId) {
                            SiteAssetEntitlementService::bustSiteCache($siteId);
                        }
                    }
                    $preset->delete();
                    $count++;
                }
                break;

            case AssetRef::KIND_MOTION:
            case 'motion':
            case 'motions':
                $tab = 'motions';
                if (class_exists(MotionGraphic::class)) {
                    $motions = MotionGraphic::whereIn('id', $ids)->get();
                    foreach ($motions as $motion) {
                        $slug = $motion->slug;
                        $uuid = $motion->uuid;
                        $siteIds = SiteAssetGrant::where('asset_kind', AssetRef::KIND_MOTION)
                            ->where(fn ($q) => $q->where('asset_key', $slug)->orWhere('asset_key', $uuid))
                            ->pluck('site_id')->unique()->all();
                        SiteAssetGrant::where('asset_kind', AssetRef::KIND_MOTION)
                            ->where(fn ($q) => $q->where('asset_key', $slug)->orWhere('asset_key', $uuid))
                            ->delete();
                        if (class_exists(\App\Services\AssetProvisioning\SiteAssetEntitlementService::class)) {
                            foreach ($siteIds as $siteId) {
                                SiteAssetEntitlementService::bustSiteCache($siteId);
                            }
                        }
                        $motion->versions()->delete();
                        $motion->delete();
                        $count++;
                    }
                }
                break;
        }

        return redirect()->route('admin.canvas-assets.index', ['tab' => $tab])
            ->with('success', "تعداد {$count} دارایی با موفقیت به همراه تمام وابستگی‌ها و دسترسی‌ها حذف شدند.");
    }

    public function cleanupOrphans(): RedirectResponse
    {
        $deletedCount = 0;

        // Headers
        if (Schema::hasTable('canvas_header_presets')) {
            $validHeaders = CanvasHeaderPreset::pluck('slug')->filter()->all();
            $deletedCount += SiteAssetGrant::where('asset_kind', AssetRef::KIND_HEADER)
                ->whereNotIn('asset_key', $validHeaders)
                ->delete();
        }

        // Footers
        if (Schema::hasTable('canvas_footer_presets')) {
            $validFooters = CanvasFooterPreset::pluck('slug')->filter()->all();
            $deletedCount += SiteAssetGrant::where('asset_kind', AssetRef::KIND_FOOTER)
                ->whereNotIn('asset_key', $validFooters)
                ->delete();
        }

        // Sections
        if (Schema::hasTable('canvas_section_presets')) {
            $validSections = CanvasSectionPreset::pluck('slug')->filter()->all();
            $deletedCount += SiteAssetGrant::where('asset_kind', AssetRef::KIND_SECTION)
                ->whereNotIn('asset_key', $validSections)
                ->delete();
        }

        // Button Packs
        if (Schema::hasTable('canvas_button_packs')) {
            $validButtons = CanvasButtonPack::pluck('slug')->filter()->all();
            $deletedCount += SiteAssetGrant::where('asset_kind', AssetRef::KIND_BUTTON_PACK)
                ->whereNotIn('asset_key', $validButtons)
                ->delete();
        }

        // Icon Packs
        if (Schema::hasTable('canvas_icon_packs')) {
            $validIcons = CanvasIconPack::pluck('slug')->filter()->all();
            $deletedCount += SiteAssetGrant::where('asset_kind', AssetRef::KIND_ICON_PACK)
                ->whereNotIn('asset_key', $validIcons)
                ->delete();
        }

        // Motions — ADR-091: the only canonical key is the motion uuid.
        // Legacy rows may carry a slug, a "motion:" prefix or a revoked /
        // pending status; all of them are normalized or purged here, and
        // every affected site's entitlement cache is busted.
        if (class_exists(MotionGraphic::class) && Schema::hasTable('motion_graphics')) {
            $motions = MotionGraphic::query()->get(['uuid', 'slug']);
            $uuidByUuid = $motions->pluck('uuid', 'uuid')->all();
            $uuidBySlug = $motions->pluck('uuid', 'slug')->all();
            $affectedSites = [];

            // Inactive/pending rows are purged first so a revoked uuid row
            // can never collide with the normalization of an active one.
            SiteAssetGrant::query()
                ->where('asset_kind', AssetRef::KIND_MOTION)
                ->where('status', '!=', SiteAssetGrant::STATUS_ACTIVE)
                ->get()
                ->each(function (SiteAssetGrant $grant) use (&$affectedSites, &$deletedCount): void {
                    $affectedSites[(int) $grant->site_id] = true;
                    $grant->delete();
                    $deletedCount++;
                });

            SiteAssetGrant::query()
                ->where('asset_kind', AssetRef::KIND_MOTION)
                ->orderBy('id')
                ->each(function (SiteAssetGrant $grant) use ($uuidByUuid, $uuidBySlug, &$affectedSites, &$deletedCount): void {
                    $raw = trim((string) $grant->asset_key);
                    $key = str_starts_with($raw, 'motion:') ? substr($raw, 7) : $raw;
                    $uuid = $uuidByUuid[$key] ?? ($uuidBySlug[$key] ?? null);
                    if ($uuid === null || $grant->status !== SiteAssetGrant::STATUS_ACTIVE) {
                        $affectedSites[(int) $grant->site_id] = true;
                        $grant->delete();
                        $deletedCount++;
                        return;
                    }

                    if ((string) $grant->asset_key === $uuid) {
                        return;
                    }

                    // A slug key and a uuid key can point at the same motion;
                    // collapsing both would violate the unique site+kind+key
                    // index, so keep the first canonical row and drop the rest.
                    $duplicate = SiteAssetGrant::query()
                        ->where('site_id', $grant->site_id)
                        ->where('asset_kind', AssetRef::KIND_MOTION)
                        ->where('asset_key', $uuid)
                        ->where('status', SiteAssetGrant::STATUS_ACTIVE)
                        ->where('id', '!=', $grant->id)
                        ->exists();

                    if ($duplicate) {
                        $affectedSites[(int) $grant->site_id] = true;
                        $grant->delete();
                        $deletedCount++;

                        return;
                    }

                    $grant->forceFill(['asset_key' => $uuid])->save();
                });

            foreach (array_keys($affectedSites) as $siteId) {
                \App\Services\AssetProvisioning\SiteAssetEntitlementService::bustSiteCache((int) $siteId);
            }
        }

        return redirect()->back()
            ->with('success', "پاک‌سازی رکوردهای یتیم انجام شد. تعداد {$deletedCount} رکورد حذف شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // ─────────────────────────────────────────────────────────────
    // FLEXIBLE CANVAS ASSET INTAKE (Elementor / assistant / canonical)
    // ─────────────────────────────────────────────────────────────

    /**
     * Single entry point behind the "convert & save" dialog.
     *
     * Accepts a standard Canvas JSON document, the canonical preset format
     * ({preset_key, schema, default_props}), an editor block, a raw Elementor
     * export or a Persian description (description is turned into a header
     * blueprint before it reaches this method). Every invalid document is
     * answered with a Persian 422; nothing reaches the DB unvalidated.
     */
    public function storeAsset(Request $request, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['header', 'footer', 'section'])],
            'title' => 'required|string|max:191',
            'slug' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:2000',
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'access_type' => ['nullable', Rule::in(['free', 'paid'])],
            'price' => 'nullable|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'current_version' => 'nullable|string|max:20',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
            'blocks' => 'required',
        ]);

        $kind = (string) $data['kind'];
        [$table, $modelClass, $assetKind] = $this->presetTarget($kind);

        if (! Schema::hasTable($table)) {
            throw ValidationException::withMessages([
                'blocks' => 'جدول ' . $table . ' روی این نسخه نصب نشده است؛ ابتدا مایگریشن‌ها را اجرا کنید.',
            ]);
        }

        $slug = Str::slug((string) ($data['slug'] ?? ''));
        if ($slug === '') {
            $slug = Str::slug($kind . '-' . (string) $data['title']);
        }
        if ($slug === '') {
            $slug = $kind . '-' . Str::lower(Str::random(8));
        }
        $slug = $this->uniquePresetSlug($table, $slug);

        $normalized = $this->normalizeSafely($normalizer, $data['blocks'], $kind, $slug);

        $accessType = $data['access_type'] ?? 'free';
        $price = $accessType === 'free' ? 0 : (int) ($data['price'] ?? 0);
        $version = ($data['current_version'] ?? null) ?: '1.0.0';

        $payload = [
            'title' => $data['title'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'category_label' => trim((string) ($data['category_label'] ?? '')) !== ''
                ? $data['category_label']
                : $this->defaultCategoryLabel($kind),
            'preview_image' => $data['preview_image'] ?? null,
            'blocks' => $normalized['blocks'],
            'access_type' => $accessType,
            'price' => $price,
            'discount_price' => $data['discount_price'] ?? null,
            'current_version' => $version,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];

        try {
            $preset = $this->createPreset($kind, $payload, $normalized, $version);
        } catch (\Throwable $e) {
            throw $this->persistFailure('ذخیرهٔ دارایی Canvas', $e);
        }

        $message = sprintf('دارایی «%s» با شناسهٔ %s ایجاد شد.', $preset->title, $preset->slug);
        if ($normalized['source'] === 'elementor') {
            $message .= ' کد المنتور به صورت خودکار به هدر Canvas تبدیل شد.';
        } elseif ($normalized['source'] === 'assistant') {
            $message .= ' قالب از توضیح فارسی ساخته شد.';
        }
        if ($normalized['warnings'] !== []) {
            $message .= sprintf(' (%d هشدار تبدیل ثبت شد.)', count($normalized['warnings']));
        }

        return redirect()
            ->route('admin.canvas-assets.index', ['tab' => $this->presetTab($kind)])
            ->with('success', $message)
            ->with('conversion_warnings', $normalized['warnings']);
    }

    /**
     * Converts a pasted Elementor document or a Persian description into
     * canonical Canvas JSON without saving anything (the admin reviews it in
     * the JSON box first). Always JSON, always 200 or a Persian 422.
     */
    public function convertPayload(Request $request, CanvasAssetPayloadNormalizer $normalizer): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['nullable', Rule::in(['auto', 'header', 'footer', 'section', 'slider', 'button_list', 'icon_list', 'button', 'icon', 'motion'])],
            'import_target' => ['nullable', Rule::in(['both', 'top_header', 'mobile_bottom_bar'])],
            'mbb_enable' => ['nullable', 'boolean'],
            'full_fidelity' => ['nullable', 'boolean'],
            'custom_render_mode' => ['nullable', Rule::in(['canonical', 'full_fidelity'])],
            'direction' => ['nullable', Rule::in(['rtl', 'ltr'])],
            'payload' => 'nullable|string',
            'html' => 'nullable|string',
            'css' => 'nullable|string',
            'tailwind_css' => 'nullable|string',
            'js' => 'nullable|string',
            'mbb_payload' => 'nullable|string',
            'mbb_html' => 'nullable|string',
            'mbb_css' => 'nullable|string',
            'mbb_js' => 'nullable|string',
            'description' => 'nullable|string|max:2000',
            'title' => 'nullable|string|max:191',
            'elementor_file' => 'nullable|file|max:10240',
        ]);

        $kind = $data['kind'] ?? 'header';
        $hasMbbFields = trim((string) ($data['mbb_payload'] ?? '')) !== ''
            || trim((string) ($data['mbb_html'] ?? '')) !== ''
            || trim((string) ($data['mbb_css'] ?? '')) !== ''
            || trim((string) ($data['mbb_js'] ?? '')) !== '';

        $fullFidelity = ! empty($data['full_fidelity'])
            || ($data['custom_render_mode'] ?? '') === 'full_fidelity';

        $raw = null;
        if ($request->hasFile('elementor_file')) {
            $raw = (string) file_get_contents($request->file('elementor_file')->getRealPath());
        } elseif (
            trim((string) ($data['html'] ?? '')) !== ''
            || trim((string) ($data['css'] ?? '')) !== ''
            || trim((string) ($data['tailwind_css'] ?? '')) !== ''
            || trim((string) ($data['js'] ?? '')) !== ''
            || $hasMbbFields
            || ! empty($data['import_target'])
            || ! empty($data['mbb_enable'])
            || $fullFidelity
        ) {
            $raw = [
                'kind' => $kind,
                'import_target' => (string) ($data['import_target'] ?? 'both'),
                'mbb_enable' => (bool) ($data['mbb_enable'] ?? false),
                'full_fidelity' => $fullFidelity,
                'direction' => (string) ($data['direction'] ?? ''),
                'title' => (string) ($data['title'] ?? ''),
                'html' => (string) ($data['html'] ?? ''),
                'css' => trim((string) ($data['css'] ?? '') . "\n" . (string) ($data['tailwind_css'] ?? '')),
                'js' => (string) ($data['js'] ?? ''),
                'payload' => (string) ($data['payload'] ?? ''),
                'mbb_payload' => (string) ($data['mbb_payload'] ?? ''),
                'mbb_html' => (string) ($data['mbb_html'] ?? ''),
                'mbb_css' => (string) ($data['mbb_css'] ?? ''),
                'mbb_js' => (string) ($data['mbb_js'] ?? ''),
            ];
        } elseif (isset($data['payload']) && trim((string) $data['payload']) !== '') {
            $raw = $data['payload'];
        }

        if ($raw !== null) {
            $result = $this->normalizeSafely($normalizer, $raw, $kind);
        } elseif (trim((string) ($data['description'] ?? '')) !== '') {
            $result = $this->describeSafely($normalizer, (string) $data['description'], $kind);
        } else {
            throw ValidationException::withMessages([
                'payload' => 'کد/فایل المنتور، HTML/CSS/JS یا توضیح فارسی قالب را وارد کنید.',
            ]);
        }

        $json = json_encode($result['blocks'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response()->json([
            'ok' => true,
            'kind' => $result['kind'],
            'source' => $result['source'],
            'blocks' => $result['blocks'],
            'json' => $json !== false ? $json : '[]',
            'warnings' => array_values($result['warnings']),
            'meta' => $result['meta'],
            'part_status' => $result['meta']['part_status'] ?? [],
            'suggested_title' => $result['meta']['title'] ?? ($data['title'] ?? ''),
            'suggested_slug' => $result['meta']['suggested_slug'] ?? '',
        ]);
    }

    /**
     * @return array{0: string, 1: class-string, 2: string}
     */
    // ─────────────────────────────────────────────────────────────
    // LIVE ASSET STUDIO (ADR-091)
    // One isolated, real-runtime preview + two-way editor + apply path for
    // every Canvas asset family. The preview never invents a second renderer:
    // it calls the shared BlockRenderer with the real theme-runtime CSS/JS,
    // exactly like customer-site's Canvas editor does.
    // ─────────────────────────────────────────────────────────────

    private const STUDIO_KINDS = ['header', 'footer', 'section', 'slider', 'button_list', 'icon_list', 'button', 'icon', 'motion'];

    /**
     * POST /admin/canvas-assets/live-preview
     *
     * Renders the current editor state of an asset as a complete, isolated
     * HTML document for an <iframe srcdoc>. Every failure is a Persian 422
     * (never a 500), so a half-typed JSON payload cannot take down the studio.
     */
    public function livePreview(Request $request, CanvasAssetPayloadNormalizer $normalizer): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['nullable', Rule::in(self::STUDIO_KINDS)],
            'blocks' => ['nullable'],
            'props' => ['nullable'],
            'payload' => ['nullable'],
            'html' => ['nullable', 'string'],
            'css' => ['nullable', 'string'],
            'js' => ['nullable', 'string'],
            'full_fidelity' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:4000'],
            'preview_html' => ['nullable', 'string', 'max:200000'],
            'theme' => ['nullable', Rule::in(['light', 'dark'])],
            'viewport' => ['nullable', Rule::in(['desktop', 'tablet', 'mobile'])],
        ]);

        $kind = (string) ($data['kind'] ?? 'header');
        $theme = ($data['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
        $viewport = (string) ($data['viewport'] ?? 'desktop');

        try {
            [$blocks, $source, $warnings] = $this->studioBlocks($normalizer, $data, $kind);

            if ($kind === 'header' && ! empty($blocks[0]['props']) && is_array($blocks[0]['props'])) {
                $hdrProps = $blocks[0]['props'];
                $rawSkin = strtolower(trim((string) ($hdrProps['_preset_slug'] ?? $hdrProps['preset_slug'] ?? $hdrProps['header_skin'] ?? '')));
                $isSalimi = in_array($rawSkin, ['header-salimi-mega', 'salimi_mega', 'salimi-mega', 'header_salimi_mega', 'salimi'], true);

                if ($isSalimi) {
                    $blocks[0]['props'] = array_replace(SharedHeaderSchema::salimiDefaults(), $hdrProps);
                    $authoredNavLinks = $hdrProps['nav_links'] ?? null;
                    $factoryLinks = SharedHeaderSchema::salimiNavLinks();
                    $factoryMega = $factoryLinks[0] ?? [];
                    if (!is_array($authoredNavLinks) || $authoredNavLinks === []) {
                        $blocks[0]['props']['nav_links'] = $factoryLinks;
                    } else {
                        $megaCount = 0;
                        $resultLinks = [];
                        foreach ($authoredNavLinks as $authoredLink) {
                            if (!is_array($authoredLink)) continue;
                            $megaCols = $authoredLink['mega_columns'] ?? null;
                            $hasMega = !empty($authoredLink['has_mega']) || (is_array($megaCols) && $megaCols !== []);
                            if ($hasMega) {
                                $megaCopy = $factoryMega;
                                foreach (['label','url','icon','_uid','_id'] as $scalarKey) {
                                    if (array_key_exists($scalarKey, $authoredLink) && is_scalar($authoredLink[$scalarKey])) {
                                        $megaCopy[$scalarKey] = $authoredLink[$scalarKey];
                                    }
                                }
                                $resultLinks[] = $megaCopy;
                                $megaCount++;
                            } else {
                                $resultLinks[] = $authoredLink;
                            }
                        }
                        if ($megaCount === 0) {
                            $resultLinks = $factoryLinks;
                        }
                        $blocks[0]['props']['nav_links'] = $resultLinks;
                    }
                    $blocks[0]['props']['header_skin'] = 'header-salimi-mega';
                    $blocks[0]['props']['_preset_slug'] = 'header-salimi-mega';
                }

                if (! empty($hdrProps['mobile_bottom_bar_enable']) && empty($hdrProps['mobile_bottom_bar_items'])) {
                    $blocks[0]['props']['mobile_bottom_bar_items'] = SharedHeaderSchema::defaultMobileBottomBarItems();
                }
            }

            $body = (in_array($kind, ['button', 'icon', 'motion'], true) && $blocks === [])
                ? $this->studioAssetBody($kind, (string) ($data['preview_html'] ?? ''))
                : $this->renderStudioBlocks($blocks);

            $rawDir = $blocks[0]['props']['direction'] ?? $blocks[0]['props']['motion_params']['direction'] ?? 'rtl';
            $direction = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : 'rtl';
            $isFullFidelity = ($blocks[0]['props']['custom_render_mode'] ?? '') === 'full_fidelity';

            $html = view('admin.canvas-assets.live-preview', [
                'kind' => $kind,
                'body' => $body,
                'direction' => $direction,
                'theme' => $theme,
                'viewport' => $viewport,
                'blocks' => $blocks,
                'warnings' => $warnings,
                'source' => $source,
                'isFullFidelity' => $isFullFidelity,
            ])->render();
        } catch (ValidationException $e) {
            return response()->json([
                'ok' => false,
                'message' => $this->firstValidationMessage($e),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::warning('Canvas live preview failed', [
                'kind' => $kind,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'پیش‌نمایش زنده ساخته نشد: '.$e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'kind' => $kind,
            'source' => $source,
            'warnings' => $warnings,
            'blocks' => $blocks,
            'html' => $html,
            'meta' => [
                'kind' => $kind,
                'theme' => $theme,
                'viewport' => $viewport,
                'block_count' => count($blocks),
            ],
        ]);
    }

    /**
     * GET /admin/canvas-assets/live-asset
     *
     * Loads one stored asset (header/footer/section/button pack/icon pack/
     * motion) into the studio, including its current blocks and a safe
     * preview body for the non-block families.
     */
    public function liveAsset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(self::STUDIO_KINDS)],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $kind = (string) $data['kind'];
        $id = (int) $data['id'];

        try {
            if ($kind === 'header') {
                $preset = CanvasHeaderPreset::query()->find($id);
            } elseif ($kind === 'footer') {
                $preset = CanvasFooterPreset::query()->find($id);
            } elseif ($kind === 'section') {
                $preset = CanvasSectionPreset::query()->find($id);
            } else {
                $preset = null;
            }

            if (in_array($kind, ['header', 'footer', 'section'], true)) {
                if (! $preset) {
                    return response()->json(['ok' => false, 'message' => 'دارایی موردنظر پیدا نشد.'], 422);
                }

                $blocks = is_array($preset->blocks) ? $preset->blocks : [];
                if ($blocks === []) {
                    $blocks = [$this->studioDefaultBlock($kind)];
                }

                return response()->json([
                    'ok' => true,
                    'kind' => $kind,
                    'id' => (int) $preset->id,
                    'title' => $preset->title,
                    'slug' => $preset->slug,
                    'version' => $preset->current_version ?: '1.0.0',
                    'blocks' => $blocks,
                    'preview_html' => '',
                ]);
            }

            if ($kind === 'button') {
                $pack = CanvasButtonPack::query()->with('presets')->find($id);
                if (! $pack) {
                    return response()->json(['ok' => false, 'message' => 'پکیج دکمه پیدا نشد.'], 422);
                }

                return response()->json([
                    'ok' => true,
                    'kind' => $kind,
                    'id' => (int) $pack->id,
                    'title' => $pack->title,
                    'slug' => $pack->slug,
                    'version' => $pack->current_version ?: '1.0.0',
                    'blocks' => [],
                    'preview_html' => $this->buttonPackPreview($pack),
                ]);
            }

            if ($kind === 'icon') {
                $pack = CanvasIconPack::query()->with('items')->find($id);
                if (! $pack) {
                    return response()->json(['ok' => false, 'message' => 'پکیج آیکن پیدا نشد.'], 422);
                }

                return response()->json([
                    'ok' => true,
                    'kind' => $kind,
                    'id' => (int) $pack->id,
                    'title' => $pack->title,
                    'slug' => $pack->slug,
                    'version' => $pack->current_version ?: '1.0.0',
                    'blocks' => [],
                    'preview_html' => $this->iconPackPreview($pack),
                ]);
            }

            $motion = MotionGraphic::query()->find($id);
            if (! $motion) {
                return response()->json(['ok' => false, 'message' => 'موشن گرافیک پیدا نشد.'], 422);
            }

            return response()->json([
                'ok' => true,
                'kind' => 'motion',
                'id' => (int) $motion->id,
                'title' => $motion->name,
                'slug' => $motion->slug,
                'version' => $motion->current_version ?: ('1.0.'.(int) ($motion->published_version ?: 0)),
                'blocks' => [],
                'preview_html' => $this->motionPreview($motion),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Canvas live asset load failed', ['kind' => $kind, 'id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'message' => 'بارگذاری دارایی در استودیو ناموفق بود.'], 422);
        }
    }

    /**
     * POST /admin/canvas-assets/live-asset/save
     *
     * Persists the studio's latest state, bumps the SemVer (patch by default),
     * writes the version row, busts the grant cache and optionally applies the
     * new version to the chosen customer sites.
     */
    public function saveLiveAsset(Request $request, CanvasAssetPayloadNormalizer $normalizer): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['header', 'footer', 'section'])],
            'id' => ['nullable', 'integer', 'min:0'],
            'title' => ['nullable', 'string', 'max:191'],
            'blocks' => ['required'],
            'changelog' => ['nullable', 'string', 'max:2000'],
            'version' => ['nullable', 'string', 'max:20'],
            'apply_site_ids' => ['nullable', 'array'],
            'apply_site_ids.*' => ['integer', 'exists:sites,id'],
        ]);

        $kind = (string) $data['kind'];
        [$table, $modelClass, $assetKind] = $this->presetTarget($kind);
        $presetId = (int) ($data['id'] ?? 0);
        $preset = $presetId > 0 ? $modelClass::query()->find($presetId) : null;

        if ($presetId > 0 && ! $preset) {
            return response()->json(['ok' => false, 'message' => 'دارایی موردنظر پیدا نشد.'], 422);
        }

        try {
            $raw = $data['blocks'];
            if (is_string($raw)) {
                $raw = $normalizer->decode($raw);
            }

            if ($preset) {
                $normalized = $normalizer->normalize($raw, $kind, $preset->slug);
                if (($normalized['blocks'] ?? []) === []) {
                    throw ValidationException::withMessages([
                        'blocks' => 'هیچ بلوک معتبری برای ذخیره وجود ندارد.',
                    ]);
                }

                $nextVersion = $this->nextStudioVersion((string) ($preset->current_version ?: '1.0.0'), $data['version'] ?? null);
                $before = $this->canvasChanges->snapshot($preset, $assetKind);
                $prevVersion = (string) ($preset->current_version ?: '1.0.0');

                DB::transaction(function () use ($preset, $normalized, $nextVersion, $data, $assetKind, $kind): void {
                    $attributes = [
                        'blocks' => $normalized['blocks'],
                        'current_version' => $nextVersion,
                    ];

                    if (trim((string) ($data['title'] ?? '')) !== '') {
                        $attributes['title'] = trim((string) $data['title']);
                    }

                    $preset->update($attributes);

                    CanvasAssetVersion::updateOrCreate([
                        'asset_kind' => $assetKind,
                        'asset_slug' => $preset->slug,
                        'version' => $nextVersion,
                    ], [
                        'changelog' => trim((string) ($data['changelog'] ?? '')) !== ''
                            ? trim((string) $data['changelog'])
                            : 'ذخیره آخرین تغییرات از استودیوی زنده دارایی',
                        'snapshot_summary' => [
                            'name' => $preset->title,
                            'block_type' => $normalized['blocks'][0]['type'] ?? null,
                            'blocks' => count($normalized['blocks']),
                            'source' => 'live_studio',
                            'kind' => $kind,
                            'studio' => true,
                        ],
                        'published_by_admin_id' => Auth::id(),
                        'published_at' => now(),
                    ]);
                });

                $freshPreset = $preset->fresh();
                $changeLog = $this->canvasChanges->recordSnapshots(
                    $assetKind,
                    (string) $preset->slug,
                    (string) $freshPreset->title,
                    $before,
                    $this->canvasChanges->snapshot($freshPreset, $assetKind),
                    CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
                    Auth::id(),
                    $prevVersion,
                    $nextVersion,
                );

                $explicitChangelog = trim((string) ($data['changelog'] ?? ''));
                if (! $changeLog && $explicitChangelog !== '') {
                    $occurredAt = now();
                    CanvasAssetChangeLog::create([
                        'asset_kind'   => $assetKind,
                        'asset_slug'   => (string) $preset->slug,
                        'version_from' => $prevVersion,
                        'version_to'   => $nextVersion,
                        'source'       => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
                        'actor_id'     => Auth::id(),
                        'changes'      => [],
                        'summary_fa'   => $freshPreset->title . ': ' . $explicitChangelog,
                        'fingerprint'  => sha1(implode('|', [
                            $assetKind,
                            (string) $preset->slug,
                            CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
                            $nextVersion,
                            $occurredAt->format('Y-m-d H:i:s.u'),
                            $explicitChangelog,
                        ])),
                        'occurred_at'  => $occurredAt,
                    ]);
                }
            } else {
                $title = trim((string) ($data['title'] ?? ''));
                if ($title === '' || $title === 'دارایی جدید (ذخیره‌نشده)') {
                    $title = $this->defaultCategoryLabel($kind) . ' استودیو ' . now()->format('Y-m-d H:i');
                }
                $slug = Str::slug($kind . '-' . $title);
                if ($slug === '') {
                    $slug = $kind . '-' . Str::lower(Str::random(8));
                }
                $slug = $this->uniquePresetSlug($table, $slug);
                $normalized = $normalizer->normalize($raw, $kind, $slug);
                if (($normalized['blocks'] ?? []) === []) {
                    throw ValidationException::withMessages([
                        'blocks' => 'هیچ بلوک معتبری برای ذخیره وجود ندارد.',
                    ]);
                }
                $nextVersion = ($data['version'] ?? null) ?: '1.0.0';
                $preset = $this->createPreset($kind, [
                    'title' => $title,
                    'slug' => $slug,
                    'description' => null,
                    'category_label' => $this->defaultCategoryLabel($kind),
                    'preview_image' => null,
                    'blocks' => $normalized['blocks'],
                    'access_type' => 'free',
                    'price' => 0,
                    'discount_price' => null,
                    'current_version' => $nextVersion,
                    'is_active' => true,
                    'sort_order' => 0,
                ], $normalized, $nextVersion);
            }

            SiteAssetEntitlementService::bustAssetCache($assetKind, $preset->slug);

            $applied = [];
            $siteIds = array_values(array_unique(array_map('intval', $data['apply_site_ids'] ?? [])));
            foreach ($siteIds as $siteId) {
                $site = Site::query()->find($siteId);
                if (! $site) {
                    continue;
                }

                $this->provisioningService->grantToSite(
                    $site,
                    $assetKind,
                    $preset->slug,
                    $nextVersion,
                    SiteAssetGrant::SOURCE_ADMIN_GRANT,
                    'live-studio',
                    Auth::id(),
                );
                $applied[] = (int) $site->id;
            }

            return response()->json([
                'ok' => true,
                'message' => $applied === []
                    ? "آخرین تغییرات ذخیره شد؛ نسخه {$nextVersion} ثبت شد."
                    : "آخرین تغییرات ذخیره و نسخه {$nextVersion} روی ".count($applied).' سایت اعمال شد.',
                'kind' => $kind,
                'id' => (int) $preset->id,
                'slug' => $preset->slug,
                'version' => $nextVersion,
                'blocks' => $normalized['blocks'],
                'applied_site_ids' => $applied,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'ok' => false,
                'message' => $this->firstValidationMessage($e),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::warning('Canvas live asset save failed', ['kind' => $kind, 'id' => $data['id'] ?? null, 'error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => 'ذخیره آخرین تغییرات ناموفق بود: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * @return array{0: array<int, array>, 1: string, 2: array<int, string>}
     */
    private function studioBlocks(CanvasAssetPayloadNormalizer $normalizer, array $data, string $kind): array
    {

        if (in_array($kind, ['button', 'icon'], true)) {
            return [[], 'studio', []];
        }

        if (trim((string) ($data['html'] ?? '')) !== '' || trim((string) ($data['css'] ?? '')) !== '' || trim((string) ($data['js'] ?? '')) !== '') {
            $normalized = $normalizer->normalize([
                'kind' => $kind,
                'full_fidelity' => ! empty($data['full_fidelity']),
                'html' => (string) ($data['html'] ?? ''),
                'css' => (string) ($data['css'] ?? ''),
                'js' => (string) ($data['js'] ?? ''),
                'payload' => (string) ($data['payload'] ?? ''),
            ], $kind);

            return [$normalized['blocks'], $normalized['source'], $normalized['warnings']];
        }

        $raw = null;
        foreach (['blocks', 'props', 'payload'] as $key) {
            if (! empty($data[$key])) {
                $raw = $data[$key];
                break;
            }
        }

        if ($raw === null && trim((string) ($data['description'] ?? '')) !== '') {
            $built = $normalizer->fromDescription((string) $data['description'], $kind);

            return [$built['blocks'], $built['source'], $built['warnings']];
        }

        if ($raw === null) {
            $raw = [$this->studioDefaultBlock($kind)];
        }

        $normalized = $normalizer->normalize($raw, $kind);

        return [$normalized['blocks'], $normalized['source'], $normalized['warnings']];
    }

    /**
     * @return array{id: string, type: string, props: array<string, mixed>}
     */
    private function studioDefaultBlock(string $kind): array
    {
        $type = match ($kind) {
            'footer' => 'nav_footer',
            'section' => 'section',
            'slider' => 'slider',
            'button_list' => 'button_list',
            'icon_list' => 'icon_list',
            'button' => 'button',
            'icon' => 'icon',
            'motion' => 'module:motion',
            default => 'nav_header',
        };

        $props = $type === 'nav_header'
            ? SharedHeaderSchema::defaultProps('default')
            : BlockRegistry::defaultProps($type);

        if ($props === []) {
            $props = ['text' => 'نمونهٔ پیش‌نمایش زنده'];
        }

        return [
            'id' => 'studio_'.substr(md5($kind.(string) json_encode($props)), 0, 10),
            'type' => $type,
            'props' => $props,
        ];
    }

    /**
     * Render blocks through the one shared runtime renderer, with editor-only
     * bridges off so the output matches customer-site's public page.
     */
    private function renderStudioBlocks(array $blocks): string
    {
        /** @var BlockRenderer $renderer */
        $renderer = app(BlockRenderer::class);
        $renderer->setContext([
            'editor_mode' => false,
            'preview_mode' => true,
            'canvas_preview' => true,
            'site_entitlements' => \SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements::platformDesigner(),
        ]);

        return $renderer->renderBlocks($blocks);
    }

    private function studioAssetBody(string $kind, string $previewHtml): string
    {
        $previewHtml = $this->sanitizeStudioHtml($previewHtml);

        if ($previewHtml !== '') {
            return '<div class="tb-live-asset-stage" data-tb-live-asset="'.$kind.'">'.$previewHtml.'</div>';
        }

        if ($kind === 'motion') {
            return '<div class="tb-live-asset-stage" data-tb-live-asset="motion">'
                .'<div class="tb-live-motion-demo"><span class="tb-live-motion-orb"></span>'
                .'<strong>پیش‌نمایش موشن گرافیک</strong>'
                .'<p>کد موشن برای این دارایی ثبت نشده است؛ این نمونهٔ حرکت را در استودیو ببینید.</p>'
                .'</div></div>';
        }

        return '<div class="tb-live-asset-stage" data-tb-live-asset="'.$kind.'">'
            .'<div class="tb-live-motion-demo"><strong>پیش‌نمایش '.($kind === 'button' ? 'دکمه‌ها' : 'آیکن‌ها').'</strong>'
            .'<p>نمونه‌ای برای این دارایی ذخیره نشده است.</p></div></div>';
    }

    private function sanitizeStudioHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $html = (string) preg_replace('#<\s*(script|iframe|object|embed|link|meta|base)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
        $html = (string) preg_replace('#<\s*(script|iframe|object|embed|link|meta|base)\b[^>]*/?>#is', '', $html);
        $html = (string) preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = (string) preg_replace('#(javascript|vbscript)\s*:#i', '', $html);

        return $html;
    }

    private function buttonPackPreview(CanvasButtonPack $pack): string
    {
        $items = [];
        foreach ($pack->presets as $preset) {
            $custom = $this->sanitizeStudioHtml((string) ($preset->preview_html ?? ''));
            if ($custom !== '') {
                $items[] = '<div class="tb-live-button-sample">'.$custom.'</div>';
                continue;
            }

            $tokens = is_array($preset->css_tokens) ? $preset->css_tokens : [];
            $style = [];
            foreach ($tokens as $key => $value) {
                if (is_string($key) && is_scalar($value) && preg_match('/^[a-z0-9-]+$/i', (string) $key)) {
                    $style[] = $key.': '.$value;
                }
            }

            $items[] = '<div class="tb-live-button-sample">'
                .'<button type="button" class="tb-live-sample-button" style="'.e(implode('; ', $style)).'">'
                .e((string) $preset->title).'</button></div>';
        }

        return '<div class="tb-live-button-gallery">'.implode('', $items).'</div>';
    }

    private function iconPackPreview(CanvasIconPack $pack): string
    {
        $items = [];
        foreach ($pack->items as $item) {
            $svg = $this->sanitizeSvg((string) ($item->svg_content ?? ''));
            $items[] = '<figure class="tb-live-icon-sample">'
                .'<div class="tb-live-icon-svg">'.($svg ?: '<span>◆</span>').'</div>'
                .'<figcaption>'.e((string) $item->title).'</figcaption></figure>';
        }

        return '<div class="tb-live-icon-gallery">'.implode('', $items).'</div>';
    }

    private function motionPreview(MotionGraphic $motion): string
    {
        $definition = $motion->source_definition_json;
        $html = is_array($definition) ? (string) ($definition['html'] ?? '') : '';
        $html = $this->sanitizeStudioHtml($html);

        if ($html !== '') {
            return $html;
        }

        return '<div class="tb-live-motion-demo"><span class="tb-live-motion-orb"></span>'
            .'<strong>'.e((string) $motion->name).'</strong>'
            .'<p>'.e(trim((string) ($motion->description ?? '')) ?: 'نمونهٔ حرکت این موشن گرافیک در محیط ایزوله.').'</p></div>';
    }

    private function nextStudioVersion(string $current, ?string $requested): string
    {
        $current = trim($current) !== '' ? trim($current) : '1.0.0';
        $next = $this->bumpPatchVersion($current);

        $requested = trim((string) $requested);
        if ($requested === '') {
            return $next;
        }

        if (! preg_match('/^\d+\.\d+\.\d+$/', $requested)) {
            throw ValidationException::withMessages([
                'version' => 'شماره نسخه باید در قالب SemVer باشد؛ مثلاً 1.0.2.',
            ]);
        }

        if (version_compare($requested, $current, '<=')) {
            throw ValidationException::withMessages([
                'version' => "نسخه جدید ({$requested}) باید بزرگ‌تر از نسخه فعلی ({$current}) باشد.",
            ]);
        }

        return $requested;
    }

    private function bumpPatchVersion(string $current): string
    {
        $parts = explode('.', $current);
        if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1]) || ! ctype_digit($parts[2])) {
            return '1.0.1';
        }

        return $parts[0].'.'.$parts[1].'.'.((int) $parts[2] + 1);
    }

    private function presetTarget(string $kind): array
    {
        return match ($kind) {
            'footer' => ['canvas_footer_presets', CanvasFooterPreset::class, AssetRef::KIND_FOOTER],
            'section' => ['canvas_section_presets', CanvasSectionPreset::class, AssetRef::KIND_SECTION],
            default => ['canvas_header_presets', CanvasHeaderPreset::class, AssetRef::KIND_HEADER],
        };
    }

    /**
     * Writes the preset row and its first SemVer record in one transaction.
     */
    private function createPreset(string $kind, array $payload, array $normalized, string $version)
    {
        [, $modelClass, $assetKind] = $this->presetTarget($kind);

        return DB::transaction(function () use ($modelClass, $payload, $assetKind, $version, $normalized) {
            $preset = $modelClass::create($payload);

            CanvasAssetVersion::firstOrCreate(
                [
                    'asset_kind' => $assetKind,
                    'asset_slug' => $preset->slug,
                    'version' => $version,
                ],
                [
                    'changelog' => $normalized['source'] === 'elementor'
                        ? 'نسخه اولیه — تبدیل خودکار از المنتور'
                        : ($normalized['source'] === 'assistant'
                            ? 'نسخه اولیه — ساخت سریع از توضیح فارسی'
                            : 'نسخه اولیه دارایی Canvas'),
                    'snapshot_summary' => [
                        'name' => $preset->title,
                        'block_type' => $normalized['blocks'][0]['type'] ?? null,
                        'blocks' => count($normalized['blocks']),
                        'source' => $normalized['source'],
                        'access_type' => $payload['access_type'],
                        'price' => $payload['price'],
                    ],
                    'published_by_admin_id' => Auth::id(),
                    'published_at' => now(),
                ]
            );

            return $preset;
        });
    }

    private function firstValidationMessage(ValidationException $e): string
    {
        $messages = collect($e->errors())->flatten()->filter()->values();

        return (string) ($messages->first() ?? 'دادهٔ ورودی نامعتبر است.');
    }

    private function defaultCategoryLabel(string $kind): string
    {
        return match ($kind) {
            'footer' => 'فوتر',
            'section' => 'سکشن',
            default => 'ناوبری',
        };
    }

    private function presetTab(string $kind): string
    {
        return match ($kind) {
            'footer' => 'footers',
            'section' => 'sections',
            default => 'headers',
        };
    }

    private function uniquePresetSlug(string $table, string $slug): string
    {
        $slug = trim((string) Str::limit($slug, 90, ''), '-');
        $base = $slug !== '' ? $slug : 'canvas-asset';
        $candidate = $base;
        $suffix = 2;

        while (DB::table($table)->where('slug', $candidate)->exists()) {
            $candidate = $base . '-' . $suffix;
            $suffix++;

            if ($suffix > 99) {
                $candidate = $base . '-' . Str::lower(Str::random(6));
                break;
            }
        }

        return $candidate;
    }

    /**
     * Turns any persistence failure into a Persian validation error so the
     * admin form never receives an HTTP 500.
     */
    /**
     * @param  mixed  $raw
     * @return array{blocks: array, kind: string, source: string, warnings: array, meta: array}
     */
    private function normalizeSafely(CanvasAssetPayloadNormalizer $normalizer, $raw, string $kind, string $slug = ''): array
    {
        try {
            return $normalizer->normalize($raw, $kind, $slug);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $this->persistFailure('اعتبارسنجی JSON دارایی Canvas', $e);
        }
    }

    private function describeSafely(CanvasAssetPayloadNormalizer $normalizer, string $description, string $kind): array
    {
        try {
            return $normalizer->fromDescription($description, $kind);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $this->persistFailure('ساخت دارایی از توضیح فارسی', $e);
        }
    }

    private function persistFailure(string $action, \Throwable $e): ValidationException
    {
        if ($e instanceof ValidationException) {
            return $e;
        }

        Log::error('Canvas asset persistence failed', [
            'action' => $action,
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);

        return ValidationException::withMessages([
            'blocks' => $action . ' انجام نشد: ' . Str::limit($e->getMessage(), 180, '…') . ' — جزئیات در لاگ سرور ثبت شد.',
        ]);
    }

    // BULK JSON IMPORT
    // ─────────────────────────────────────────────────────────────

    public function importJson(
        Request $request,
        \App\Services\AssetProvisioning\CanvasAssetImportService $importer,
        CanvasAssetPayloadNormalizer $normalizer
    ): RedirectResponse {
        $request->validate([
            'json_file' => 'nullable|file|max:10240',
            'json_text' => 'nullable|string',
        ]);

        $raw = null;
        if ($request->hasFile('json_file')) {
            $raw = file_get_contents($request->file('json_file')->getRealPath());
        } elseif (!empty($request->input('json_text'))) {
            $raw = $request->input('json_text');
        }

        if (empty($raw)) {
            return redirect()->back()->with('error', 'لطفاً فایل JSON را انتخاب کرده یا متن JSON را وارد کنید.');
        }

        try {
            $data = $normalizer->decode((string) $raw);
        } catch (ValidationException $e) {
            return redirect()->back()
                ->with('error', 'فرمت فایل یا متن JSON نامعتبر است. ' . $this->firstValidationMessage($e))
                ->withErrors($e->validator);
        }

        $bulkKeys = [
            'button_packs', 'button_presets', 'icon_packs', 'icon_items', 'header_presets',
            'footer_presets', 'section_presets', 'motion_graphics', 'button_libraries', 'icon_libraries',
        ];

        // A single Elementor/canonical/editor document pasted into the bulk
        // dialog used to reach the importer and fail. Route it through the
        // converter and store it as one header asset instead.
        if (array_intersect(array_keys($data), $bulkKeys) === []) {
            return $this->importSingleAsset($data, $normalizer);
        }

        try {
            $summary = $importer->import($data);
            $msg = sprintf(
                'ورود دارایی‌ها با موفقیت انجام شد: %d پک دکمه (%d پریست)، %d پک آیکن (%d آیکن)، %d قالب هدر، %d موشن گرافیک (%d نسخه ثبت شد).',
                $summary['button_packs'],
                $summary['button_presets'],
                $summary['icon_packs'],
                $summary['icon_items'],
                $summary['header_presets'],
                $summary['motion_graphics'],
                $summary['versions']
            );
            return redirect()->back()->with('success', $msg);
        } catch (ValidationException $e) {
            return redirect()->back()
                ->with('error', $this->firstValidationMessage($e))
                ->withErrors($e->validator);
        } catch (\Throwable $e) {
            Log::error('Canvas bulk import failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'خطا در ورود اطلاعات: ' . Str::limit($e->getMessage(), 200, '…'));
        }
    }

    private function importSingleAsset(array $data, CanvasAssetPayloadNormalizer $normalizer): RedirectResponse
    {
        try {
            $normalized = $this->normalizeSafely($normalizer, $data, 'header');
        } catch (ValidationException $e) {
            return redirect()->back()
                ->with('error', $this->firstValidationMessage($e))
                ->withErrors($e->validator);
        }

        if (! Schema::hasTable('canvas_header_presets')) {
            return redirect()->back()->with('error', 'جدول canvas_header_presets نصب نشده است.');
        }

        $title = trim((string) ($normalized['meta']['title'] ?? ''));
        if ($title === '') {
            $title = 'هدر واردشده ' . now()->format('Y-m-d H:i');
        }

        $slug = Str::slug('header-import-' . now()->format('YmdHis'));
        if ($slug === '') {
            $slug = 'header-import-' . Str::lower(Str::random(6));
        }
        $slug = $this->uniquePresetSlug('canvas_header_presets', $slug);

        $payload = [
            'title' => $title,
            'slug' => $slug,
            'description' => null,
            'category_label' => 'ناوبری',
            'preview_image' => null,
            'blocks' => $normalized['blocks'],
            'access_type' => 'free',
            'price' => 0,
            'discount_price' => null,
            'current_version' => '1.0.0',
            'is_active' => true,
            'sort_order' => 0,
        ];

        try {
            $preset = $this->createPreset('header', $payload, $normalized, '1.0.0');
        } catch (\Throwable $e) {
            Log::error('Canvas single asset import failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'خطا در ورود اطلاعات: ' . Str::limit($e->getMessage(), 200, '…'));
        }

        $msg = sprintf('دارایی «%s» (شناسه: %s) از فایل ورودی ساخته شد.', $preset->title, $preset->slug);
        if ($normalized['source'] === 'elementor') {
            $msg .= ' کد المنتور به صورت خودکار تبدیل شد.';
        }

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', $msg)
            ->with('conversion_warnings', $normalized['warnings']);
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER: SVG SANITIZATION
    // ─────────────────────────────────────────────────────────────

    protected function sanitizeSvg(string $svg): ?string
    {
        $svg = trim($svg);
        if (!str_contains($svg, '<svg')) {
            return null;
        }

        // Remove <script> tags and contents
        $svg = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $svg);

        // Remove inline javascript event attributes (onload, onclick, onerror, etc.)
        $svg = preg_replace('#\son[a-zA-Z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $svg);

        // Remove dangerous href/xlink with javascript:
        $svg = preg_replace('#(href|xlink:href)\s*=\s*("|\')\s*javascript:[^"\']*("|\')#i', '', $svg);

        return $svg;
    }
}
