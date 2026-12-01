<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CanvasAssetVersion;
use App\Models\CanvasButtonPack;
use App\Models\CanvasButtonPreset;
use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasIconItem;
use App\Models\CanvasIconPack;
use App\Models\CanvasSectionPreset;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Services\AssetProvisioning\CanvasAssetProvisioningService;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessCatalog;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\Contracts\AssetVersionMetadata;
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

        $pack->update($data);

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

        $pack->update($data);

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

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'icons'])
            ->with('success', "نسخه {$newVer} پک «{$pack->title}» با موفقیت منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // HEADER PRESETS
    // ─────────────────────────────────────────────────────────────

    public function storeHeaderPreset(Request $request): RedirectResponse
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

        if (isset($data['default_config']) && is_string($data['default_config'])) {
            $decoded = json_decode($data['default_config'], true);
            $data['default_config'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

        if (isset($data['blocks']) && is_string($data['blocks'])) {
            $decoded = json_decode($data['blocks'], true);
            $data['blocks'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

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

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', "قالب هدر «{$preset->title}» ایجاد شد.");
    }

    public function updateHeaderPreset(Request $request, CanvasHeaderPreset $preset): RedirectResponse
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

        if (isset($data['default_config']) && is_string($data['default_config'])) {
            $decoded = json_decode($data['default_config'], true);
            $data['default_config'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

        if (isset($data['blocks']) && is_string($data['blocks'])) {
            $decoded = json_decode($data['blocks'], true);
            $data['blocks'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

        $preset->update($data);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', "قالب هدر «{$preset->title}» بروزرسانی شد.");
    }

    public function destroyHeaderPreset(CanvasHeaderPreset $preset): RedirectResponse
    {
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

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'headers'])
            ->with('success', "نسخه {$newVer} هدر «{$preset->title}» منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // FOOTER PRESETS
    // ─────────────────────────────────────────────────────────────

    public function storeFooterPreset(Request $request): RedirectResponse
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

        if (isset($data['blocks']) && is_string($data['blocks'])) {
            $decoded = json_decode($data['blocks'], true);
            $data['blocks'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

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

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
            ->with('success', "قالب فوتر «{$preset->title}» ایجاد شد.");
    }

    public function updateFooterPreset(Request $request, CanvasFooterPreset $preset): RedirectResponse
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

        if (isset($data['blocks']) && is_string($data['blocks'])) {
            $decoded = json_decode($data['blocks'], true);
            $data['blocks'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

        $preset->update($data);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
            ->with('success', "قالب فوتر «{$preset->title}» بروزرسانی شد.");
    }

    public function destroyFooterPreset(CanvasFooterPreset $preset): RedirectResponse
    {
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

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'footers'])
            ->with('success', "نسخه {$newVer} فوتر «{$preset->title}» منتشر شد.");
    }

    // ─────────────────────────────────────────────────────────────
    // SECTION PRESETS
    // ─────────────────────────────────────────────────────────────

    public function storeSectionPreset(Request $request): RedirectResponse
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

        if (isset($data['blocks']) && is_string($data['blocks'])) {
            $decoded = json_decode($data['blocks'], true);
            $data['blocks'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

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

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'sections'])
            ->with('success', "سکشن آماده «{$preset->title}» ایجاد شد.");
    }

    public function updateSectionPreset(Request $request, CanvasSectionPreset $preset): RedirectResponse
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

        if (isset($data['blocks']) && is_string($data['blocks'])) {
            $decoded = json_decode($data['blocks'], true);
            $data['blocks'] = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
        }

        $preset->update($data);

        return redirect()->route('admin.canvas-assets.index', ['tab' => 'sections'])
            ->with('success', "سکشن آماده «{$preset->title}» بروزرسانی شد.");
    }

    public function destroySectionPreset(CanvasSectionPreset $preset): RedirectResponse
    {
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

        $motion->update($data);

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
                    $slug = $preset->slug;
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
                    $slug = $preset->slug;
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
                    $slug = $preset->slug;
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
    // BULK JSON IMPORT
    // ─────────────────────────────────────────────────────────────

    public function importJson(Request $request, \App\Services\AssetProvisioning\CanvasAssetImportService $importer): RedirectResponse
    {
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

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return redirect()->back()->with('error', 'فرمت فایل یا متن JSON نامعتبر است.');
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
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'خطا در ورود اطلاعات: ' . $e->getMessage());
        }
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
