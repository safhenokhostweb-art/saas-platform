<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CanvasAssetChangeLog;
use App\Models\CanvasAssetPurchaseOrder;
use App\Models\CanvasAssetVersion;
use App\Models\CanvasButtonPack;
use App\Models\CanvasFooterPreset;
use App\Models\CanvasHeaderPreset;
use App\Models\CanvasIconPack;
use App\Models\CanvasSectionPreset;
use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Models\Site;
use App\Models\SiteAssetGrant;
use App\Services\AssetProvisioning\CanvasAssetProvisioningService;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use App\Services\Payment\PaymentGatewayResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Hekmatinasser\Verta\Verta;
use SaaSPlatform\CoreUtils\Contracts\SiteContextContract;
use SaaSPlatform\Modules\MotionGraphics\Models\MotionGraphic;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessCatalog;
use SaaSPlatform\ThemeRuntime\Access\AssetRef;
use SaaSPlatform\ThemeRuntime\TemplateLibrary;

/**
 * Tenant Marketplace API for Canvas Assets:
 * Provides catalog with version changelog, free claiming, and
 * payment-gateway integrated purchasing for buttons, icons, headers, and motion graphics.
 *
 * Auth: license_key + domain via `tenant.api` middleware.
 */
class CanvasAssetMarketplaceApiController extends Controller
{
    public function __construct(
        protected SiteContextContract $siteContext,
        protected CanvasAssetProvisioningService $provisioningService,
        protected PaymentGatewayResolver $gatewayResolver,
        protected SiteAssetEntitlementService $siteEntitlements,
    ) {}

    /**
     * Resolves the authenticated tenant Site.
     */
    protected function resolveSite(Request $request): Site
    {
        $site = $request->attributes->get('tenant_site');
        if ($site instanceof Site) {
            return $site;
        }

        $siteId = $this->siteContext->requireSiteId();
        return Site::query()->findOrFail($siteId);
    }

    /**
     * GET /api/canvas-marketplace
     * Returns the full commercial asset catalog with ownership status and version history.
     */
    public function index(Request $request): JsonResponse
    {
        $site = $this->resolveSite($request);

        // Preload active grants for this site
        $activeGrants = SiteAssetGrant::query()
            ->where('site_id', $site->id)
            ->active()
            ->get()
            ->keyBy(fn (SiteAssetGrant $g) => $g->asset_kind . ':' . $g->asset_key);

        // Preload version history for all assets
        $allVersions = CanvasAssetVersion::query()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (CanvasAssetVersion $v) => $v->asset_kind . ':' . $v->asset_slug);

        $formatVersions = function (string $kind, string $slug, string $currentVersion) use ($allVersions): array {
            $ref = $kind . ':' . $slug;
            $items = $allVersions->get($ref);
            if ($items && $items->isNotEmpty()) {
                return $items->map(fn (CanvasAssetVersion $v) => [
                    'version'      => $v->version,
                    'changelog'    => $v->changelog,
                    'is_current'   => (bool) $v->is_current,
                    'published_at' => $v->published_at?->format('Y-m-d H:i') ?? $v->created_at?->format('Y-m-d H:i'),
                ])->values()->all();
            }

            return [
                [
                    'version'      => $currentVersion ?: '1.0.0',
                    'changelog'    => 'نسخه اولیه منتشر شده در مارکت‌پلیس',
                    'is_current'   => true,
                    'published_at' => null,
                ],
            ];
        };

        // Phase 2 (Axis 2) — the customer changelog modal is a projection of
        // this ledger. Preloaded once per request and sliced per asset so the
        // catalog stays a single query, not one per item.
        $allChangeLogs = CanvasAssetChangeLog::query()
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(2000)
            ->get()
            ->groupBy(fn (CanvasAssetChangeLog $l) => $l->asset_kind . ':' . $l->asset_slug);

        $formatChanges = function (string $kind, string $slug) use ($allChangeLogs): array {
            $items = $allChangeLogs->get($kind . ':' . $slug);
            if (!$items || $items->isEmpty()) {
                return [];
            }

            return $items->take(15)->map(fn (CanvasAssetChangeLog $l) => [
                'fingerprint'  => $l->fingerprint,
                'summary_fa'   => $l->summary_fa,
                'source'       => $l->source,
                'source_label' => $l->source_label,
                'version_from' => $l->version_from,
                'version_to'   => $l->version_to,
                'occurred_at'  => $l->occurred_at?->format('Y-m-d H:i'),
                'occurred_at_jalali' => $l->occurred_at
                    ? Verta::instance($l->occurred_at)->format('Y/m/d H:i')
                    : null,
                'changes'      => $l->changes,
            ])->values()->all();
        };

        // 1. Button Packs
        $buttonPacks = CanvasButtonPack::query()
            ->where('is_active', true)
            ->withCount('presets')
            ->with(['presets' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->get()
            ->map(function (CanvasButtonPack $p) use ($activeGrants, $formatVersions, $formatChanges) {
                $ref = AssetRef::KIND_BUTTON_PACK . ':' . $p->slug;
                $grant = $activeGrants->get($ref);
                $curVer = $p->current_version ?: '1.0.0';
                return [
                    'kind' => AssetRef::KIND_BUTTON_PACK,
                    'slug' => $p->slug,
                    'title' => $p->title,
                    'description' => $p->description,
                    'category_label' => $p->category_label ?: 'عمومی',
                    'preview_image' => $p->preview_image,
                    'access_type' => $p->access_type,
                    'price' => (int) $p->price,
                    'discount_price' => $p->discount_price !== null ? (int) $p->discount_price : null,
                    'current_version' => $curVer,
                    'versions_history' => $formatVersions(AssetRef::KIND_BUTTON_PACK, $p->slug, $curVer),
                    'change_log' => $formatChanges(AssetRef::KIND_BUTTON_PACK, $p->slug),
                    'presets_count' => $p->presets_count,
                    'presets' => $p->presets->map(fn ($pr) => [
                        'slug' => $pr->slug,
                        'title' => $pr->title,
                        'css_tokens' => $pr->css_tokens,
                        'preview_html' => $pr->preview_html,
                    ])->all(),
                    'is_granted' => $grant !== null,
                    'granted_version' => $grant?->granted_version,
                ];
            });

        // 2. Icon Packs
        $iconPacks = CanvasIconPack::query()
            ->where('is_active', true)
            ->withCount('items')
            ->with(['items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->get()
            ->map(function (CanvasIconPack $p) use ($activeGrants, $formatVersions, $formatChanges) {
                $ref = AssetRef::KIND_ICON_PACK . ':' . $p->slug;
                $grant = $activeGrants->get($ref);
                $isGranted = $grant !== null;
                $curVer = $p->current_version ?: '1.0.0';
                $items = $isGranted ? $p->items : $p->items->take(12);
                $itemsPayload = $items->map(fn ($it) => [
                    'slug' => $it->slug,
                    'title' => $it->title,
                    'keywords' => $it->keywords,
                    'svg_content' => $it->svg_content,
                ])->all();

                return [
                    'kind' => AssetRef::KIND_ICON_PACK,
                    'slug' => $p->slug,
                    'title' => $p->title,
                    'description' => $p->description,
                    'category_label' => $p->category_label ?: 'عمومی',
                    'preview_image' => $p->preview_image,
                    'access_type' => $p->access_type,
                    'price' => (int) $p->price,
                    'discount_price' => $p->discount_price !== null ? (int) $p->discount_price : null,
                    'current_version' => $curVer,
                    'versions_history' => $formatVersions(AssetRef::KIND_ICON_PACK, $p->slug, $curVer),
                    'change_log' => $formatChanges(AssetRef::KIND_ICON_PACK, $p->slug),
                    'items_count' => $p->items_count,
                    'sample_items' => $itemsPayload,
                    'items' => $itemsPayload,
                    'is_granted' => $isGranted,
                    'granted_version' => $grant?->granted_version,
                ];
            });

        $resolveGrant = function (string $kind, string $slug) use ($activeGrants): ?SiteAssetGrant {
            return $activeGrants->get($kind . ':' . $slug)
                ?? $activeGrants->get(AssetRef::KIND_TEMPLATE . ':' . $slug);
        };

        // 3. Header Presets
        $headerPresets = CanvasHeaderPreset::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (CanvasHeaderPreset $h) use ($resolveGrant, $formatVersions, $formatChanges) {
                $grant = $resolveGrant(AssetRef::KIND_HEADER, $h->slug);
                $curVer = $h->current_version ?: '1.0.0';
                return [
                    'kind' => AssetRef::KIND_HEADER,
                    'slug' => $h->slug,
                    'title' => $h->title,
                    'description' => $h->description,
                    'category_label' => $h->category_label ?: 'ناوبری',
                    'preview_image' => $h->preview_image,
                    'blocks' => $h->blocks,
                    'access_type' => $h->access_type,
                    'price' => (int) $h->price,
                    'discount_price' => $h->discount_price !== null ? (int) $h->discount_price : null,
                    'current_version' => $curVer,
                    'versions_history' => $formatVersions(AssetRef::KIND_HEADER, $h->slug, $curVer),
                    'change_log' => $formatChanges(AssetRef::KIND_HEADER, $h->slug),
                    'is_granted' => $grant !== null,
                    'granted_version' => $grant?->granted_version,
                ];
            });

        // 4. Footer Presets
        $footerPresets = CanvasFooterPreset::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (CanvasFooterPreset $f) use ($resolveGrant, $formatVersions, $formatChanges) {
                $grant = $resolveGrant(AssetRef::KIND_FOOTER, $f->slug);
                $curVer = $f->current_version ?: '1.0.0';
                return [
                    'kind' => AssetRef::KIND_FOOTER,
                    'slug' => $f->slug,
                    'title' => $f->title,
                    'description' => $f->description,
                    'category_label' => $f->category_label ?: 'فوتر',
                    'preview_image' => $f->preview_image,
                    'blocks' => $f->blocks,
                    'access_type' => $f->access_type,
                    'price' => (int) $f->price,
                    'discount_price' => $f->discount_price !== null ? (int) $f->discount_price : null,
                    'current_version' => $curVer,
                    'versions_history' => $formatVersions(AssetRef::KIND_FOOTER, $f->slug, $curVer),
                    'change_log' => $formatChanges(AssetRef::KIND_FOOTER, $f->slug),
                    'is_granted' => $grant !== null,
                    'granted_version' => $grant?->granted_version,
                ];
            });

        // 5. Section Presets
        $sectionPresets = CanvasSectionPreset::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (CanvasSectionPreset $s) use ($resolveGrant, $formatVersions, $formatChanges) {
                $grant = $resolveGrant(AssetRef::KIND_SECTION, $s->slug);
                $curVer = $s->current_version ?: '1.0.0';
                return [
                    'kind' => AssetRef::KIND_SECTION,
                    'slug' => $s->slug,
                    'title' => $s->title,
                    'description' => $s->description,
                    'category_label' => $s->category_label ?: 'سکشن',
                    'preview_image' => $s->preview_image,
                    'blocks' => $s->blocks,
                    'access_type' => $s->access_type,
                    'price' => (int) $s->price,
                    'discount_price' => $s->discount_price !== null ? (int) $s->discount_price : null,
                    'current_version' => $curVer,
                    'versions_history' => $formatVersions(AssetRef::KIND_SECTION, $s->slug, $curVer),
                    'change_log' => $formatChanges(AssetRef::KIND_SECTION, $s->slug),
                    'is_granted' => $grant !== null,
                    'granted_version' => $grant?->granted_version,
                ];
            });

        // 6. Motion Graphics
        $motions = collect();
        if (class_exists(MotionGraphic::class)) {
            $motions = MotionGraphic::query()
                ->whereNull('archived_at')
                ->orderBy('id')
                ->get()
                ->map(function (MotionGraphic $m) use ($activeGrants, $formatVersions, $formatChanges) {
                    $ref = AssetRef::KIND_MOTION . ':' . $m->slug;
                    $grant = $activeGrants->get($ref);
                    $curVer = $m->current_version ?: '1.0.0';
                    return [
                        'kind' => AssetRef::KIND_MOTION,
                        'slug' => $m->slug,
                        'title' => $m->name,
                        'description' => $m->description,
                        'engine' => $m->engine ?? 'lottie',
                        'asset_type' => $m->asset_type ?? 'json',
                        'access_type' => $m->access_type ?? 'free',
                        'price' => (int) ($m->price ?? 0),
                        'discount_price' => $m->discount_price !== null ? (int) $m->discount_price : null,
                        'current_version' => $curVer,
                        'versions_history' => $formatVersions(AssetRef::KIND_MOTION, $m->slug, $curVer),
                        'change_log' => $formatChanges(AssetRef::KIND_MOTION, $m->slug),
                        'is_granted' => $grant !== null,
                        'granted_version' => $grant?->granted_version,
                    ];
                });
        }

        $paidTemplates = $this->buildPaidTemplatesCatalog($site, $activeGrants, $allVersions);

        return response()->json([
            'success' => true,
            'catalog' => [
                'buttons' => $buttonPacks->values()->all(),
                'icons' => $iconPacks->values()->all(),
                'headers' => $headerPresets->values()->all(),
                'footers' => $footerPresets->values()->all(),
                'sections' => $sectionPresets->values()->all(),
                'motions' => $motions->values()->all(),
                'paid_templates' => $paidTemplates,
            ],
            'site' => [
                'id' => $site->id,
                'title' => $site->title,
                'domain' => $site->domain,
            ],
        ]);
    }

    /**
     * GET /api/canvas-marketplace/changes
     * Phase 2 (Axis 2) — the customer-facing Canvas asset change feed.
     *
     * Optional filters: `kind`, `slug`, `since_id`, `limit` (max 200).
     * The customer dashboard mirrors these rows locally and renders the
     * Persian `summary_fa` sentences plus the Jalali timestamp verbatim, so
     * no client-side translation or diffing is ever needed.
     */
    public function changes(Request $request): JsonResponse
    {
        $site = $this->resolveSite($request);

        $validator = Validator::make($request->all(), [
            'kind'     => ['nullable', Rule::in(AssetRef::KINDS)],
            'slug'     => 'nullable|string|max:120',
            'since_id' => 'nullable|integer|min:0',
            'limit'    => 'nullable|integer|min:1|max:200',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'پارامترهای ارسالی نامعتبر است.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $limit = (int) ($data['limit'] ?? 100);

        $query = CanvasAssetChangeLog::query()
            ->when(!empty($data['kind']), fn ($q) => $q->where('asset_kind', $data['kind']))
            ->when(!empty($data['slug']), fn ($q) => $q->where('asset_slug', $data['slug']))
            ->when(!empty($data['since_id']), fn ($q) => $q->where('id', '>', (int) $data['since_id']))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit);

        $items = $query->get()->map(fn (CanvasAssetChangeLog $l) => [
            'id'           => $l->id,
            'asset_kind'   => $l->asset_kind,
            'asset_slug'   => $l->asset_slug,
            'version_from' => $l->version_from,
            'version_to'   => $l->version_to,
            'source'       => $l->source,
            'source_label' => $l->source_label,
            'summary_fa'   => $l->summary_fa,
            'changes'      => $l->changes,
            'fingerprint'  => $l->fingerprint,
            'occurred_at'  => $l->occurred_at?->format('Y-m-d H:i:s'),
            'occurred_at_jalali' => $l->occurred_at
                ? Verta::instance($l->occurred_at)->format('Y/m/d H:i')
                : null,
            '_sort_ts'     => sprintf('%012d-%012d', $l->occurred_at?->getTimestamp() ?? 0, $l->id ?? 0),
        ]);

        if ($items->count() < $limit && empty($data['since_id'])) {
            $existingFingerprints = $items->pluck('fingerprint')->filter()->flip();
            $existingVersions = $items
                ->filter(fn (array $row) => !empty($row['version_to']))
                ->map(fn (array $row) => $row['asset_kind'] . '|' . $row['asset_slug'] . '|' . $row['version_to'])
                ->flip();

            $versions = CanvasAssetVersion::query()
                ->when(!empty($data['kind']), fn ($q) => $q->where('asset_kind', $data['kind']))
                ->when(!empty($data['slug']), fn ($q) => $q->where('asset_slug', $data['slug']))
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get();

            $assetTitles = $this->resolveAssetTitlesForVersions($versions);

            $fallbackItems = collect();
            foreach ($versions as $v) {
                $verKey = $v->asset_kind . '|' . $v->asset_slug . '|' . $v->version;
                $fingerprint = sha1("version|{$v->asset_kind}|{$v->asset_slug}|{$v->version}");

                if ($existingFingerprints->has($fingerprint) || $existingVersions->has($verKey)) {
                    continue;
                }

                $occurredAt = $v->published_at ?? $v->created_at;
                $title = trim((string) (
                    data_get($v->snapshot_summary, 'name')
                    ?: data_get($v->snapshot_summary, 'title')
                    ?: ($assetTitles[$v->asset_kind . '|' . $v->asset_slug] ?? '')
                    ?: $v->asset_slug
                ));
                $changelog = trim((string) ($v->changelog ?? ''));
                $summaryFa = $changelog !== ''
                    ? (str_starts_with($changelog, $title) ? $changelog : "{$title}: {$changelog}")
                    : "انتشار نسخه {$v->version} از {$title}";

                $fallbackItems->push([
                    'id'           => null,
                    'asset_kind'   => $v->asset_kind,
                    'asset_slug'   => $v->asset_slug,
                    'version_from' => null,
                    'version_to'   => $v->version,
                    'source'       => CanvasAssetChangeLog::SOURCE_SAAS_ADMIN,
                    'source_label' => 'پنل مدیریت ساس',
                    'summary_fa'   => $summaryFa,
                    'changes'      => null,
                    'fingerprint'  => $fingerprint,
                    'occurred_at'  => $occurredAt?->format('Y-m-d H:i:s'),
                    'occurred_at_jalali' => $occurredAt
                        ? Verta::instance($occurredAt)->format('Y/m/d H:i')
                        : null,
                    '_sort_ts'     => sprintf('%012d-%012d', $occurredAt?->getTimestamp() ?? 0, $v->id ?? 0),
                ]);
            }

            $items = $items->concat($fallbackItems);
        }

        $items = $items
            ->sortByDesc('_sort_ts')
            ->take($limit)
            ->map(function (array $row): array {
                unset($row['_sort_ts']);
                return $row;
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'changes' => $items,
            'site'    => [
                'id'     => $site->id,
                'title'  => $site->title,
                'domain' => $site->domain,
            ],
        ]);
    }

    /**
     * Resolves display titles keyed by `asset_kind|asset_slug` for fallback
     * `CanvasAssetVersion` entries whose `snapshot_summary` has no name.
     *
     * @return array<string, string>
     */
    protected function resolveAssetTitlesForVersions(\Illuminate\Support\Collection $versions): array
    {
        if ($versions->isEmpty()) {
            return [];
        }

        $modelMap = [
            AssetRef::KIND_HEADER      => [CanvasHeaderPreset::class, 'title'],
            AssetRef::KIND_FOOTER      => [CanvasFooterPreset::class, 'title'],
            AssetRef::KIND_SECTION     => [CanvasSectionPreset::class, 'title'],
            AssetRef::KIND_BUTTON_PACK => [CanvasButtonPack::class, 'title'],
            AssetRef::KIND_ICON_PACK   => [CanvasIconPack::class, 'title'],
        ];

        if (class_exists(MotionGraphic::class)) {
            $modelMap[AssetRef::KIND_MOTION] = [MotionGraphic::class, 'name'];
        }

        $titles = [];
        foreach ($versions->groupBy('asset_kind') as $kind => $group) {
            if (!isset($modelMap[$kind])) {
                continue;
            }

            [$modelClass, $column] = $modelMap[$kind];
            $slugs = $group->pluck('asset_slug')->filter()->unique()->values()->all();
            if ($slugs === []) {
                continue;
            }

            foreach ($modelClass::query()->whereIn('slug', $slugs)->pluck($column, 'slug') as $slug => $title) {
                if (is_string($title) && trim($title) !== '') {
                    $titles[$kind . '|' . $slug] = trim($title);
                }
            }
        }

        return $titles;
    }

    /**
     * GET /api/canvas-marketplace/paid-templates (tenant.api authenticated)
     * Returns all paid templates/presets with preview, price, and site grant status.
     */
    public function paidTemplates(Request $request): JsonResponse
    {
        $site = $this->resolveSite($request);

        return response()->json([
            'success' => true,
            'templates' => $this->buildPaidTemplatesCatalog($site),
            'site' => [
                'id' => $site->id,
                'title' => $site->title,
                'domain' => $site->domain,
            ],
        ]);
    }

    /**
     * GET /api/paid-templates (public or optionally tenant-authenticated)
     */
    public function paidTemplatesPublic(Request $request): JsonResponse
    {
        $site = $this->resolveOptionalTenantSite($request);

        return response()->json([
            'success' => true,
            'templates' => $this->buildPaidTemplatesCatalog($site),
            'site' => $site ? [
                'id' => $site->id,
                'title' => $site->title,
                'domain' => $site->domain,
            ] : null,
        ]);
    }

    protected function resolveOptionalTenantSite(Request $request): ?Site
    {
        $bearer = $request->bearerToken();
        if (! $bearer) {
            return null;
        }
        $domain = (string) ($request->header('X-Tenant-Domain') ?: $request->query('domain', ''));
        $license = \App\Models\PlatformLicense::query()
            ->where('license_key_hash', hash('sha256', $bearer))
            ->whereNull('revoked_at')
            ->first();

        if (! $license || ! $license->site_id) {
            return null;
        }

        $site = Site::query()->find($license->site_id);
        if (! $site || ! $site->is_active) {
            return null;
        }
        if ($domain !== '' && strcasecmp((string) $site->domain, $domain) !== 0) {
            return null;
        }

        return $site;
    }

    protected function buildPaidTemplatesCatalog(?Site $site = null, $activeGrants = null, $allVersions = null, $allChanges = null): array
    {
        if ($activeGrants === null) {
            $activeGrants = $site
                ? SiteAssetGrant::query()
                    ->where('site_id', $site->id)
                    ->active()
                    ->get()
                    ->keyBy(fn (SiteAssetGrant $g) => $g->asset_kind . ':' . $g->asset_key)
                : collect();
        }

        if ($allVersions === null) {
            $allVersions = CanvasAssetVersion::query()
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy(fn (CanvasAssetVersion $v) => $v->asset_kind . ':' . $v->asset_slug);
        }

        if ($allChanges === null) {
            $allChanges = CanvasAssetChangeLog::query()
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(2000)
                ->get()
                ->groupBy(fn (CanvasAssetChangeLog $l) => $l->asset_kind . ':' . $l->asset_slug);
        }

        $formatItem = function (object $preset, string $kind, string $typeLabel) use ($activeGrants, $allVersions, $allChanges): array {
            $grant = $activeGrants->get($kind . ':' . $preset->slug)
                ?? $activeGrants->get(AssetRef::KIND_TEMPLATE . ':' . $preset->slug);
            $curVer = $preset->current_version ?: '1.0.0';
            $versions = $allVersions->get($kind . ':' . $preset->slug);
            $price = (int) $preset->price;
            $discount = $preset->discount_price !== null ? (int) $preset->discount_price : null;
            $effectivePrice = $discount !== null ? $discount : $price;

            return [
                'kind' => $kind,
                'slug' => $preset->slug,
                'title' => $preset->title,
                'description' => $preset->description ?: '',
                'category' => $preset->category_label ?: $typeLabel,
                'category_label' => $preset->category_label ?: $typeLabel,
                'type' => $kind,
                'type_label' => $typeLabel,
                'preview_image' => $preset->preview_image,
                'demo_url' => $preset->preview_image,
                'access_type' => 'paid',
                'price' => $price,
                'discount_price' => $discount,
                'effective_price' => $effectivePrice,
                'current_version' => $curVer,
                'versions_history' => $versions && $versions->isNotEmpty()
                    ? $versions->map(fn (CanvasAssetVersion $v) => [
                        'version' => $v->version,
                        'changelog' => $v->changelog,
                        'is_current' => (bool) $v->is_current,
                        'published_at' => $v->published_at?->format('Y-m-d H:i') ?? $v->created_at?->format('Y-m-d H:i'),
                    ])->values()->all()
                    : [[
                        'version' => $curVer,
                        'changelog' => 'نسخه اولیه منتشر شده در مارکت‌پلیس',
                        'is_current' => true,
                        'published_at' => null,
                    ]],
                'change_log' => ($allChanges->get($kind . ':' . $preset->slug) ?? collect())
                    ->take(15)
                    ->map(fn (CanvasAssetChangeLog $l) => [
                        'fingerprint'  => $l->fingerprint,
                        'summary_fa'   => $l->summary_fa,
                        'source'       => $l->source,
                        'source_label' => $l->source_label,
                        'version_from' => $l->version_from,
                        'version_to'   => $l->version_to,
                        'occurred_at'  => $l->occurred_at?->format('Y-m-d H:i'),
                        'occurred_at_jalali' => $l->occurred_at
                            ? Verta::instance($l->occurred_at)->format('Y/m/d H:i')
                            : null,
                        'changes'      => $l->changes,
                    ])->values()->all(),
                'is_granted' => $grant !== null,
                'granted_version' => $grant?->granted_version,
            ];
        };

        $items = [];

        foreach (CanvasHeaderPreset::query()->where('is_active', true)->where('access_type', 'paid')->orderBy('sort_order')->get() as $h) {
            $items[] = $formatItem($h, AssetRef::KIND_HEADER, 'قالب هدر');
        }
        foreach (CanvasFooterPreset::query()->where('is_active', true)->where('access_type', 'paid')->orderBy('sort_order')->get() as $f) {
            $items[] = $formatItem($f, AssetRef::KIND_FOOTER, 'قالب فوتر');
        }
        foreach (CanvasSectionPreset::query()->where('is_active', true)->where('access_type', 'paid')->orderBy('sort_order')->get() as $s) {
            $items[] = $formatItem($s, AssetRef::KIND_SECTION, 'سکشن / قالب صفحه');
        }

        return $items;
    }

    /**
     * POST /api/canvas-marketplace/claim
     * Claim free assets and activate immediately in site_asset_grants.
     */
    public function claim(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'asset_kind' => ['required', Rule::in(AssetRef::KINDS)],
            'asset_key' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $site = $this->resolveSite($request);
        $kind = (string) $request->input('asset_kind');
        $key = (string) $request->input('asset_key');

        if ($denied = $this->claimAccessDenial($site, $kind, $key)) {
            return $denied;
        }

        [$isFree, $version, $priceToman] = $this->resolveAssetDetails($kind, $key);
        if (!$isFree || $priceToman > 0) {
            return response()->json([
                'success' => false,
                'message' => 'این دارایی رایگان نیست و بدون تکمیل پرداخت امکان فعال‌سازی آن وجود ندارد.',
            ], 403);
        }

        $grant = $this->provisioningService->grantToSite(
            $site,
            $kind,
            $key,
            $version,
            SiteAssetGrant::SOURCE_ADMIN_GRANT,
            'دریافت رایگان مارکت‌پلیس',
            null
        );

        return response()->json([
            'success' => true,
            'message' => 'دارایی با موفقیت برای سایت شما فعال شد.',
            'asset_ref' => AssetRef::make($kind, $key),
            'version' => $grant->granted_version,
        ]);
    }

    /**
     * POST /api/canvas-marketplace/purchase
     * Purchases a paid asset: initiates payment gateway order or immediate test fallback.
     */
    public function purchase(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'asset_kind'        => ['required', Rule::in(AssetRef::KINDS)],
            'asset_key'         => 'required|string|max:100',
            'redirect_back_url' => 'nullable|string|url|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $site = $this->resolveSite($request);
        $kind = (string) $request->input('asset_kind');
        $key = (string) $request->input('asset_key');
        $redirectBack = (string) $request->input('redirect_back_url');

        [$isFree, $version, $priceToman, $title] = $this->resolveAssetDetails($kind, $key);

        // 1. Free asset claim fallback. A free row is still subject to the
        // same family/entitlement policy as the claim endpoint; otherwise a
        // free exclusive header would be claimable through purchase too.
        if ($isFree && $priceToman <= 0) {
            if ($denied = $this->claimAccessDenial($site, $kind, $key)) {
                return $denied;
            }

            $grant = $this->provisioningService->grantToSite(
                $site,
                $kind,
                $key,
                $version,
                SiteAssetGrant::SOURCE_ADMIN_GRANT,
                'دریافت رایگان دارایی',
                null
            );

            return response()->json([
                'success'   => true,
                'free'      => true,
                'message'   => 'دارایی رایگان با موفقیت فعال گردید.',
                'asset_ref' => AssetRef::make($kind, $key),
                'version'   => $grant->granted_version,
            ]);
        }

        // 2. Already granted check
        $alreadyGranted = SiteAssetGrant::query()
            ->where('site_id', $site->id)
            ->where('asset_kind', $kind)
            ->where('asset_key', $key)
            ->active()
            ->exists();

        if ($alreadyGranted) {
            return response()->json([
                'success'         => true,
                'already_granted' => true,
                'message'         => 'این دارایی قبلاً برای سایت شما فعال شده است.',
                'asset_ref'       => AssetRef::make($kind, $key),
                'version'         => $version,
            ]);
        }

        $amountRial = $priceToman * 10;

        // 3. Create purchase order
        $order = CanvasAssetPurchaseOrder::create([
            'site_id'           => $site->id,
            'customer_id'       => $site->customer_id,
            'asset_kind'        => $kind,
            'asset_key'         => $key,
            'asset_version'     => $version,
            'amount_toman'      => $priceToman,
            'amount_rial'       => $amountRial,
            'status'            => CanvasAssetPurchaseOrder::STATUS_PENDING,
            'redirect_back_url' => $redirectBack ?: null,
        ]);

        // Optional central invoice linkage
        $invoice = null;
        if ($site->customer_id && Schema::hasTable('invoices')) {
            try {
                $invoice = Invoice::create([
                    'customer_id' => $site->customer_id,
                    'amount_irr'  => $amountRial,
                    'status'      => Invoice::STATUS_PENDING,
                ]);
                $order->update(['invoice_id' => $invoice->id]);
            } catch (\Throwable) {}
        }

        // 4. Gateway check: only PHPUnit testing environment may simulate settlement.
        // In production/staging, priced assets MUST complete real payment through an active gateway.
        $hasActiveGateway = Schema::hasTable('payment_gateways') && PaymentGateway::where('is_active', true)->exists();
        $isSimulationMode = app()->environment('testing');

        if (!$hasActiveGateway && !$isSimulationMode) {
            $order->update(['status' => CanvasAssetPurchaseOrder::STATUS_FAILED]);

            return response()->json([
                'success' => false,
                'message' => 'درگاه پرداخت فعالی برای تکمیل خرید پیکربندی نشده است؛ دارایی‌های قیمت‌دار بدون تکمیل پرداخت قابل افزودن نیستند.',
            ], 422);
        }

        if ($isSimulationMode) {
            // Instant simulated settlement
            $order->update([
                'status'      => CanvasAssetPurchaseOrder::STATUS_PAID,
                'gateway_ref' => 'SIMULATED-' . time(),
                'paid_at'     => now(),
            ]);

            if ($invoice) {
                $invoice->update([
                    'status'      => Invoice::STATUS_PAID,
                    'gateway_ref' => $order->gateway_ref,
                    'paid_at'     => now(),
                ]);
            }

            $grant = $this->provisioningService->grantToSite(
                $site,
                $kind,
                $key,
                $version,
                SiteAssetGrant::SOURCE_PURCHASE,
                'خرید تستی/شبیه‌سازی‌شده مارکت‌پلیس',
                null
            );

            return response()->json([
                'success'   => true,
                'free'      => false,
                'simulated' => true,
                'order_id'  => $order->id,
                'message'   => 'خرید با موفقیت ثبت و مجوز دارایی بلافاصله فعال گردید.',
                'asset_ref' => AssetRef::make($kind, $key),
                'version'   => $grant->granted_version,
            ]);
        }

        // 5. Normal Payment Gateway Workflow
        try {
            $gateway     = $this->gatewayResolver->resolveForSite($site->id);
            $callbackUrl = route('canvas-marketplace.payment-callback', ['order' => $order->id]);
            $desc        = 'خرید دارایی Canvas: ' . $title;

            $result = $gateway->request($amountRial, $callbackUrl, $desc, (string) $order->id);

            if (empty($result['success']) || empty($result['redirect_url'])) {
                $order->update(['status' => CanvasAssetPurchaseOrder::STATUS_FAILED]);
                return response()->json([
                    'success' => false,
                    'error'   => $result['error'] ?? 'خطا در ارتباط با درگاه بانکی.',
                ], 502);
            }

            $order->update([
                'gateway'           => $gateway->name(),
                'gateway_authority' => $result['authority'] ?? null,
            ]);

            if ($invoice) {
                $invoice->update(['gateway' => $gateway->name()]);
            }

            return response()->json([
                'success'      => true,
                'free'         => false,
                'redirect_url' => $result['redirect_url'],
                'order_id'     => $order->id,
            ]);

        } catch (\Throwable $e) {
            $order->update(['status' => CanvasAssetPurchaseOrder::STATUS_FAILED]);
            return response()->json([
                'success' => false,
                'error'   => 'خطا در هدایت به درگاه پرداخت: ' . $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Resolves asset details [isFree, version, priceToman, title].
     * @return array{0: bool, 1: string, 2: int, 3: string}
     */
    protected function resolveAssetDetails(string $kind, string $key): array
    {
        return match ($kind) {
            AssetRef::KIND_BUTTON_PACK => (function () use ($key) {
                $pack = CanvasButtonPack::where('slug', $key)->firstOrFail();
                $price = $pack->discount_price !== null ? (int) $pack->discount_price : (int) $pack->price;
                return [$pack->access_type === 'free', $pack->current_version ?: '1.0.0', $price, $pack->title];
            })(),
            AssetRef::KIND_ICON_PACK => (function () use ($key) {
                $pack = CanvasIconPack::where('slug', $key)->firstOrFail();
                $price = $pack->discount_price !== null ? (int) $pack->discount_price : (int) $pack->price;
                return [$pack->access_type === 'free', $pack->current_version ?: '1.0.0', $price, $pack->title];
            })(),
            AssetRef::KIND_HEADER => (function () use ($key) {
                $preset = CanvasHeaderPreset::where('slug', $key)->firstOrFail();
                $price = $preset->discount_price !== null ? (int) $preset->discount_price : (int) $preset->price;
                return [$preset->access_type === 'free', $preset->current_version ?: '1.0.0', $price, $preset->title];
            })(),
            AssetRef::KIND_FOOTER => (function () use ($key) {
                $preset = CanvasFooterPreset::where('slug', $key)->firstOrFail();
                $price = $preset->discount_price !== null ? (int) $preset->discount_price : (int) $preset->price;
                return [$preset->access_type === 'free', $preset->current_version ?: '1.0.0', $price, $preset->title];
            })(),
            AssetRef::KIND_SECTION => (function () use ($key) {
                $preset = CanvasSectionPreset::where('slug', $key)->firstOrFail();
                $price = $preset->discount_price !== null ? (int) $preset->discount_price : (int) $preset->price;
                return [$preset->access_type === 'free', $preset->current_version ?: '1.0.0', $price, $preset->title];
            })(),
            AssetRef::KIND_MOTION => (function () use ($key) {
                $motion = MotionGraphic::where('slug', $key)->firstOrFail();
                $price = $motion->discount_price !== null ? (int) $motion->discount_price : (int) ($motion->price ?? 0);
                return [($motion->access_type ?? 'free') === 'free', $motion->current_version ?: '1.0.0', $price, $motion->name];
            })(),
            AssetRef::KIND_TEMPLATE => (function () use ($key) {
                $preset = CanvasHeaderPreset::where('slug', $key)->first()
                    ?? CanvasFooterPreset::where('slug', $key)->first()
                    ?? CanvasSectionPreset::where('slug', $key)->first();
                if ($preset !== null) {
                    $price = $preset->discount_price !== null ? (int) $preset->discount_price : (int) $preset->price;
                    return [$preset->access_type === 'free', $preset->current_version ?: '1.0.0', $price, $preset->title];
                }
                $found = TemplateLibrary::documents()[$key] ?? null;
                abort_if($found === null, 404);
                return [true, '1.0.0', 0, (string) ($found['name'] ?? $key)];
            })(),
            default => [false, '1.0.0', 0, 'نامشخص'],
        };
    }

    /**
     * ADR-087/ADR-091: a free claim must still pass the central policy.
     * This is what keeps `safhe-header` and `solar-header` from being
     * claimed by every tenant merely because their preset row says "free".
     * Paid purchases remain the explicit acquisition path (the policy gates
     * use, not the commercial checkout).
     */
    protected function claimAccessDenial(Site $site, string $kind, string $key): ?JsonResponse
    {
        if (! AssetAccessCatalog::isGoverned($kind, $key)) {
            return null;
        }

        $decision = AssetAccessCatalog::decide(
            $kind,
            $key,
            $this->siteEntitlements->forSite($site)
        );

        if ($decision === null || $decision->allowed()) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'این دارایی در محدوده مجاز این سایت نیست و دریافت رایگان آن ممکن نیست.',
            'reason' => $decision->reason,
        ], 403);
    }

    /**
     * Helper to verify if an asset is free and extract current version.
     * @return array{0: bool, 1: string} [isFree, version]
     */
    protected function verifyAssetAccess(string $kind, string $key): array
    {
        [$isFree, $version] = $this->resolveAssetDetails($kind, $key);
        return [$isFree, $version];
    }

    /**
     * POST /api/canvas-marketplace/headers/create-from-editor
     *
     * Register a live-editor header style as a grantable CanvasHeaderPreset.
     * Called from the customer-site's live editor when a user saves a custom
     * header style as a reusable asset.
     *
     * Payload:
     * - title: string (required)
     * - slug: string (required, unique)
     * - base_skin: string (required) - the base render skin (default, glass_nimbus, curved)
     * - blocks: array (required) - the header block(s) with props
     * - access_type: free|paid (default: paid)
     * - price: integer (required if paid)
     * - category_label: string (optional)
     * - preview_image: string (optional)
     * - scope: general|solar_industry|safhenokhost (default: general)
     */
    public function createHeaderFromEditor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'required|string|max:100',
            'base_skin' => ['required', 'string', Rule::in(['default', 'glass_nimbus', 'curved'])],
            'blocks' => 'required|array|min:1',
            'access_type' => ['sometimes', Rule::in(['free', 'paid'])],
            'price' => 'nullable|required_if:access_type,paid|numeric|min:0',
            'discount_price' => 'nullable|numeric|min:0',
            'category_label' => 'nullable|string|max:100',
            'preview_image' => 'nullable|string|max:255',
            'scope' => ['sometimes', Rule::in(['general', 'solar_industry', 'safhenokhost'])],
        ]);

        $site = $request->user()->site;

        // Ensure slug is unique
        $baseSlug = Str::slug($data['slug']);
        $slug = $baseSlug;
        $counter = 1;
        while (CanvasHeaderPreset::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        // Validate that the base skin is allowed for this site's scope
        $styleKey = HeaderStyleCatalog::keyForAssetSlug('header-' . $data['base_skin']);
        if ($styleKey !== null && ! HeaderStyleCatalog::isAllowed($styleKey, $this->siteEntitlements->forSite($site))) {
            return response()->json([
                'success' => false,
                'message' => 'پایه انتخاب‌شده برای این سایت مجاز نیست.',
            ], 403);
        }

        // Normalize blocks to canonical SharedHeaderSchema structure
        // This ensures presets integrate properly with base:header and use
        // proper schema fields (color pickers, repeaters) instead of raw CSS vars
        $blocks = \SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::normalizePresetBlocks($data['blocks']);

        // Inject base_skin into the nav_header block's props as header_skin
        // This ensures the preset carries its base render skin (default/glass_nimbus/curved)
        foreach ($blocks as &$block) {
            if (($block['type'] ?? '') === 'nav_header') {
                if (!isset($block['props']) || !is_array($block['props'])) {
                    $block['props'] = [];
                }
                // Preserve any existing header_skin from the editor, otherwise use base_skin
                $block['props']['header_skin'] = $block['props']['header_skin'] ?? $data['base_skin'];
                break;
            }
        }
        unset($block);

        $presetData = [
            'title' => $data['title'],
            'slug' => $slug,
            'category_label' => $data['category_label'] ?? 'ناوبری',
            'preview_image' => $data['preview_image'],
            'access_type' => $data['access_type'] ?? 'paid',
            'price' => (int) ($data['price'] ?? 0),
            'discount_price' => $data['discount_price'] !== null ? (int) $data['discount_price'] : null,
            'blocks' => $blocks,
            'current_version' => '1.0.0',
            'is_active' => true,
            'sort_order' => CanvasHeaderPreset::max('sort_order') + 1,
        ];

        try {
            $preset = CanvasHeaderPreset::create($presetData);

            // Record initial version
            CanvasAssetVersion::firstOrCreate(
                [
                    'asset_kind' => AssetRef::KIND_HEADER,
                    'asset_slug' => $preset->slug,
                    'version' => $preset->current_version,
                ],
                [
                    'changelog' => 'ایجاد شده از ویرایشگر زنده',
                    'published_by_admin_id' => $request->user()->id,
                    'published_at' => now(),
                ]
            );

            // Also register in HeaderStyleCatalog if it's a new style pack
            // This allows it to appear in the editor's skin selector
            $styleKey = 'editor-' . $slug;
            // Note: The catalog is code-defined; dynamic entries would need a database-backed catalog.
            // For now, the preset is available in the marketplace and can be granted to sites.

            return response()->json([
                'success' => true,
                'message' => 'قالب هدر به‌عنوان دارایی ثبت شد.',
                'preset' => [
                    'slug' => $preset->slug,
                    'title' => $preset->title,
                    'asset_slug' => $preset->slug,
                    'kind' => AssetRef::KIND_HEADER,
                    'access_type' => $preset->access_type,
                    'price' => $preset->price,
                    'current_version' => $preset->current_version,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Create header from editor failed', [
                'site_id' => $site->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'خطا در ثبت قالب هدر: ' . $e->getMessage(),
            ], 500);
        }
    }
}
