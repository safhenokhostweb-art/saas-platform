<?php

namespace SaaSPlatform\ThemeRuntime;

use SaaSPlatform\ThemeRuntime\Rendering\SanobarNetHeaderRenderer;
use Illuminate\Support\Str;
use SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements;
use SaaSPlatform\ThemeRuntime\Header\HeaderDataResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderSkinPolicy;
use SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema;
use SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider;
use SaaSPlatform\ThemeRuntime\Support\IconLibrary;
use SaaSPlatform\ThemeRuntime\Support\JalaliDate;
use SaaSPlatform\ThemeRuntime\Support\PersianNumber;
use SaaSPlatform\ThemeRuntime\Support\SocialNetworks;
use SaaSPlatform\ThemeRuntime\Widget\FooterStyleVars;

/**
 * Phase 2h (ADR-029) — the ONE canonical structural Theme block renderer
 * shared by the saas-platform Builder preview and customer-site's tenant
 * runtime. Sanitized, SEO-friendly, RTL-aware.
 *
 * This class owns NO host-specific data access. Two extension seams a host
 * uses instead of forking this class:
 *   - `setContext(['module_renderer' => callable])` for `module:*` types
 *     (see ModuleRendererContract) — or a host may override renderBlock()
 *     itself for a richer dispatch (see customer-site's ThemeCanvasRenderer).
 *   - Plain method overriding for genuinely data-driven canonical types
 *     (renderBlogPosts()/renderTestimonials() below render an honest,
 *     non-fabricated "will show once available" placeholder by default —
 *     a host with real data overrides the method, exactly like any other
 *     protected method in a base class).
 *
 * A host's own BlockRenderer should `extends \SaaSPlatform\ThemeRuntime\BlockRenderer`
 * and add ONLY its own genuinely host-specific block types/overrides —
 * never re-declare a method already defined here.
 */
class BlockRenderer
{
    use FoodMartBlockRendererTrait;
    use SleepShimanBlockRendererTrait;
    use DynamicBlockRendererTrait;
    use CommercialBlockRendererTrait;
    use SolarIndustryBlockRendererTrait;

    /**
     * Smart Public Rendering — canonical dual-mode contract, mirroring
     * ThemeRuntimeDocument (app/Services/ThemeCanvas) on the saas-platform
     * host. MODE_EDITOR (the historical default) renders the full editor
     * bridge surface; MODE_PUBLIC renders a public, indexable page.
     */
    public const MODE_EDITOR = 'editor';
    public const MODE_PUBLIC = 'public';

    /** Phase 3 (ADR-068): the «پرامتیاز» product badge — see productCard(). */
    public const TOP_RATED_MIN_RATING = 4.5;
    public const TOP_RATED_MIN_REVIEWS = 5;

    protected array $context = [];

    /**
     * ADR-091: the public per-part Inspector section markers are a curved-skin
     * contract (each curved part maps to its schema group). Other skins keep
     * their historical markup and rely on data-tb-inspector-target alone.
     */
    protected bool $curvedInspectorSections = false;

    /**
     * Smart Public Rendering — the document mode. NULL means "not forced":
     * rendering then behaves exactly as before (context['editor_mode'] is
     * the single editor-output authority), so every existing caller — and
     * the shared package's own unit tests, which construct the renderer
     * with no context — is untouched.
     */
    protected ?string $mode = null;

    /**
     * Phase 9 / Step 1 — the reference block's client script is emitted at
     * most once per PHP process (see renderReferenceCounter()). Static
     * because a single page can render many reference blocks through
     * several short-lived renderer instances, and each instance would
     * otherwise re-emit the identical script text.
     */
    private static bool $referenceBlockScriptEmitted = false;

    /** Phase 0.7 (ADR-066): blocks/site-forms.js is inlined once per render. */
    private bool $siteFormsAssetsEmitted = false;

    /** Phase 1/2 (ADR-067): site-header.js and cart.js, each once per render. */
    private bool $siteHeaderAssetsEmitted = false;
    private bool $cartAssetsEmitted = false;
    private string $currentCartActiveEffect = 'pulse';
    private bool $headerNeedsScript = false;

    /** Phase 3b (ADR-069): blocks/pricing.js, once per render. */
    private bool $pricingAssetsEmitted = false;

    /** Global Scroll-to-Top block runtime asset emitted once per render. */
    private bool $scrollToTopAssetsEmitted = false;

    /** Full-Fidelity Custom Asset JS isolation runner emitted once per render. */
    private bool $customAssetRunnerEmitted = false;

    /**
     * Controlled Phase 3 internal seam: opt-in Registry-driven Header Template
     * Adapter dispatch. Never readable from block props, URL params, HTTP input,
     * marketplace data, or database values. Default remains Legacy Renderer.
     */
    private bool $useHeaderTemplateAdapter = false;

    /**
     * Phase 9 / Step 2 — same once-per-document rule for the shared
     * carousel asset, and for the same reason: several short-lived renderer
     * instances render the several carousels of one page, and each would
     * otherwise re-inline the identical ~11 KB controller.
     *
     * Keyed BY MODE, not a single flag. A single boolean would let one
     * render starve the next within the same PHP process, and unlike the
     * reference counter a carousel is meaningless without its script: a
     * document that lost the carrier would render its arrows and dots and
     * then do nothing when they were clicked. Anything that renders both
     * modes in one process (a test, a preview inside a canvas response) now
     * gets a carrier for each.
     *
     * @var array<string, bool>
     */
    private static array $carouselScriptEmitted = [];

    /**
     * Phase 9.3 — once-per-document gate for the countdown adapter.
     *
     * A plain boolean, NOT keyed by mode like $carouselScriptEmitted. The
     * carousel needed per-mode keys because its script only carries one mode
     * of behaviour. The countdown adapter ships BOTH carriers (an SDK block
     * for canvas surfaces, a DOM scan for public pages), so every mode is
     * served by the same bytes and there is nothing for a second render to
     * starve.
     */
    private static bool $countdownAdapterEmitted = false;

    /** Test-only: lets a test re-assert the once-per-document emission. */
    public static function resetReferenceBlockScriptEmission(): void
    {
        self::$referenceBlockScriptEmitted = false;
    }

    /** Test-only: lets a test re-assert the once-per-document emission. */
    public static function resetCountdownAdapterEmission(): void
    {
        self::$countdownAdapterEmitted = false;
    }

    /** Test-only: lets a test re-assert the once-per-document emission. */
    public static function resetCarouselScriptEmission(): void
    {
        self::$carouselScriptEmitted = [];
    }

    public function setContext(array $context): self
    {
        $this->context = $context;
        // A forced mode and an editor_mode context flag are two descriptions
        // of the same thing; letting them disagree would make public-mode
        // guarantees depend on call order. The mode always wins, and the
        // flag is re-derived from it at the single point where it is read.
        if (isset($this->context['mode'])) {
            $this->setMode(is_string($this->context['mode']) ? $this->context['mode'] : '');
        }
        return $this;
    }

    /**
     * Execute a single rendering callback with Registry-driven Header Template
     * Adapter dispatch enabled strictly for the duration of the callback.
     *
     * Restores the previous dispatch state in a `finally` block even when an
     * exception is thrown, ensuring reused BlockRenderer instances never leak
     * Adapter mode into subsequent renders. Nested scopes restore deterministically.
     *
     * Never activatable from block props, URL params, HTTP input, marketplace
     * asset content, or database values. Default remains Legacy Renderer.
     *
     * @template T
     * @param  callable(self): T  $callback
     * @return T
     */
    public function withHeaderTemplateAdapter(callable $callback): mixed
    {
        $previous = $this->useHeaderTemplateAdapter;
        $this->useHeaderTemplateAdapter = true;

        try {
            return $callback($this);
        } finally {
            $this->useHeaderTemplateAdapter = $previous;
        }
    }

    /**
     * Controlled Registry-driven Header Template Adapter dispatch seam.
     *
     * Returns rendered body HTML when opt-in scoped dispatch is active AND the
     * style resolves to a compatible, validated adapter in HeaderStyleRegistry.
     * Builds trusted runtime context exclusively from host context and canonical
     * searchRoutes() — never from customer block properties.
     */
    private function renderHeaderBodyViaAdapter(
        string $styleKey,
        array $props,
        string $rootId,
        string $menuLabel,
        array $resolvedHeader = []
    ): ?string {
        if (!$this->useHeaderTemplateAdapter) {
            return null;
        }

        $adapter = Header\HeaderStyleRegistry::resolveAdapter($styleKey);
        if ($adapter === null) {
            return null;
        }

        $resolution = Header\HeaderConfigurationResolver::resolve($styleKey, $props);
        if (!($resolution['compatible'] ?? false)) {
            return null;
        }

        /** @var Header\HeaderViewModel $baseVm */
        $baseVm = $resolution['view_model'];
        $effectiveProps = array_replace(
            $resolution['style_defaults'],
            $resolution['customer_overrides'],
            [
                '_root_id' => $rootId,
                'menu_label' => $menuLabel,
            ]
        );

        // Trusted host/runtime context — strictly separated from customer props.
        $searchScope = trim($this->stringify($effectiveProps['search_scope'] ?? 'all'));
        if (!in_array($searchScope, ['all', 'products', 'posts'], true)) {
            $searchScope = 'all';
        }
        $searchRoutes = $this->searchRoutes();
        $resolvedScope = isset($searchRoutes[$searchScope])
            ? $searchScope
            : (isset($searchRoutes['all']) ? 'all' : ($searchRoutes !== [] ? (string) array_key_first($searchRoutes) : $searchScope));
        $primarySearchRoute = $searchRoutes[$resolvedScope] ?? null;
        $suggest = (string) ($this->siteEndpoints()['suggest'] ?? '');
        $cartEndpoints = $this->cartEndpoints();
        $cartAssets = '';
        if ($cartEndpoints !== null && $this->flag($effectiveProps['show_cart'] ?? false)) {
            // Note: BlockRenderer::renderNavHeader() line 6442 may have already
            // set $this->cartAssetsEmitted = true inside a generic $cartHtml variable
            // that the corporate_v1 branch discards. Read cart.js directly for the
            // Adapter runtime context so the Adapter emits it exactly once.
            $cartJs = @file_get_contents(ThemeRuntimeServiceProvider::cartScriptPath());
            if (!is_string($cartJs) || $cartJs === '') {
                throw new \RuntimeException('Theme runtime packaging fault: cart.js is missing.');
            }
            $this->cartAssetsEmitted = true;
            $cartAssets = '<script data-tb-block-asset="cart">' . $cartJs . '</script>';
        }
        $runtimeContext = [
            'is_logged_in' => $this->flag($this->context['is_logged_in'] ?? false),
            'search_scope' => $resolvedScope,
            'search_action' => is_array($primarySearchRoute) ? (string) ($primarySearchRoute['action'] ?? '') : '',
            'search_param' => is_array($primarySearchRoute) ? (string) ($primarySearchRoute['param'] ?? 'q') : 'q',
            'search_params' => is_array($primarySearchRoute['params'] ?? null) ? $primarySearchRoute['params'] : [],
            'search_routes' => $searchRoutes,
            'search_suggest' => ($suggest !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($suggest)) ? $suggest : '',
            'cart' => $cartEndpoints,
            'cart_assets' => $cartAssets,
            'digits' => $this->context['digits'] ?? null,
        ];

        $viewData = $resolvedHeader !== [] ? $resolvedHeader : $baseVm->data();
        $viewModel = new Header\HeaderViewModel(
            styleId: $baseVm->styleId,
            baseType: $baseVm->baseType,
            baseVersion: $baseVm->baseVersion,
            data: $viewData,
            resolvedProps: $effectiveProps,
            cssAssets: $baseVm->cssAssets,
            jsAdapter: $baseVm->jsAdapter,
            responsiveRules: $baseVm->responsiveRules,
            previewConfig: $baseVm->previewConfig,
            ownership: $baseVm->ownership,
            runtimeContext: $runtimeContext,
        );

        $this->headerNeedsScript = true;

        return $adapter->render($viewModel);
    }

    protected function siteAssetEntitlements(): ?SiteAssetEntitlements
    {
        $explicit = $this->context['site_entitlements'] ?? null;
        if ($explicit instanceof SiteAssetEntitlements) {
            return $explicit;
        }
        if (function_exists('app') && app()->bound(SiteAssetEntitlements::class)) {
            $resolved = app(SiteAssetEntitlements::class);

            return $resolved instanceof SiteAssetEntitlements ? $resolved : null;
        }

        return null;
    }

    /**
     * Force the document mode. MODE_PUBLIC fail-closes every editor-output
     * gate in this class regardless of any editor_mode context flag.
     * Unknown values are rejected — mode is explicit, never fuzzy.
     */
    public function setMode(?string $mode): self
    {
        if ($mode !== null && !in_array($mode, [self::MODE_EDITOR, self::MODE_PUBLIC], true)) {
            throw new \InvalidArgumentException(
                "Unknown BlockRenderer mode \"{$mode}\" (expected 'editor', 'public' or null)"
            );
        }
        $this->mode = $mode;
        return $this;
    }

    /**
     * The authoritative editor-output gate. TRUE only when no mode is forced
     * AND the host opted into editor rendering via its existing context flag.
     * In MODE_PUBLIC this is FALSE unconditionally — the mode is the harder
     * gate, and an editor_mode flag leaking in through setContext() can never
     * re-enable editor output on a public surface.
     */
    protected function isEditorRendering(): bool
    {
        if ($this->mode === self::MODE_PUBLIC) {
            return false;
        }
        return (bool) ($this->context['editor_mode'] ?? false);
    }

    /**
     * Render a list of blocks (e.g. header_blocks or footer_blocks).
     */
    public function renderBlocks(?array $blocks): string
    {
        if (empty($blocks) || !is_array($blocks)) {
            return '';
        }
        $html = [];
        foreach ($blocks as $block) {
            // Part 5 (7-part local audit task, 2026-09-19) root-cause fix:
            // a genuinely legacy/corrupted theme (real repro: Theme ID=56,
            // an old pre-refactor test theme) can contain a block entry
            // that is not an array at all (e.g. a bare string) — calling
            // renderBlock() on it threw an uncaught TypeError
            // ("Argument #1 ($block) must be of type array, string given"),
            // taking down the ENTIRE preview/canvas page for one bad
            // element among otherwise-valid content. Skip only that one
            // entry, visibly (an HTML comment, never a silent drop), so
            // the rest of the theme still renders.
            if (!is_array($block)) {
                $html[] = '<!-- theme block skipped: expected an object, got ' . gettype($block) . ' -->';
                continue;
            }
            $html[] = $this->renderBlock($block);
        }
        // Zero-gap enforcement (2026-11-09): inject a defensive <style> at the
        // START of every renderBlocks() output so it appears AFTER any
        // per-block <style data-tb-block-asset="..."> tags that otherwise
        // neutralize layout.blade.css, guaranteeing .tb-section /
        // .tb-padding-* / .tb-style-wrap always win regardless of block
        // ordering, hard-coded styles, or inline overrides.
        $zeroGapStyle = '<style>
            .tb-section, .tb-padding-xl, .tb-padding-lg, .tb-padding-md, .tb-padding-sm, .tb-padding-xs, .tb-padding-none { padding-top: 0 !important; padding-bottom: 0 !important; }
            .tb-style-wrap { margin: 0 !important; }
        </style>';
        return $zeroGapStyle . implode("\n", $html);
    }

    public function renderBlock(array $block): string
    {
        $type = $block['type'] ?? 'text';
        $id = $block['id'] ?? Str::random(8);
        $props = $block['props'] ?? $block['data'] ?? [];
        if (!is_array($props)) {
            $props = [];
        }

        // ADR-088: Transparent migration and 100% backwards compatibility for legacy standalone header blocks
        if ($type === 'header_glass_nimbus') {
            $type = 'nav_header';
            if (!isset($props['header_skin']) || $props['header_skin'] === '') {
                $props['header_skin'] = 'glass_nimbus';
            }
            if (!isset($props['_preset_slug']) || $props['_preset_slug'] === '') {
                $props['_preset_slug'] = 'header-glass-nimbus';
            }
        } elseif ($type === 'header_modern_v1') {
            $type = 'nav_header';
            // ADR-088: legacy camelCase props stay authoritative for content
            // authored before the migration. Map them onto the canonical keys
            // the unified renderer reads; canonical values always win.
            $props = $this->normalizeLegacyModernHeaderProps($props);
            if (!isset($props['header_skin']) || $props['header_skin'] === '') {
                $props['header_skin'] = 'modern';
            }
        }
        // TB4: children may be at top-level (block.children), legacy top-level (block.blocks),
        // or inside props (block.props.blocks) — check all three for backward compat.
        $children = $block['children'] ?? $block['blocks'] ?? ($props['blocks'] ?? []);
        // TASK 3/3 Phase 5 (BLD-16 follow-up): a dispatch method like
        // renderTabs() below only ever receives $props (never the raw
        // $block), but needs the real per-child data (e.g. each tab_panel's
        // own title) to build a nav bar — not just $inner's already-
        // rendered HTML. Writing the resolved children back into
        // $props['blocks'] makes that ONE guaranteed channel regardless of
        // which of the three shapes above the block actually used —
        // exactly the class of gap real browser certification caught:
        // canonical Canvas-authored content (top-level `children`) built a
        // nav bar with no labels because renderTabs() only ever checked
        // `props.blocks`, the seeder's own (different, also-legitimate)
        // shape.
        if (!empty($children)) {
            $props['blocks'] = $children;
        }

        $inner = '';
        if ($this->isStructuralContainer($type) && !empty($children)) {
            $inner = $this->renderBlocks($children);
        }
        // BLD-01 (Full Product Commercial Audit, TASK 1/3): the generic
        // dispatch below (`$method = 'render'.Str::studly(...); $this->
        // {$method}($props, $inner, $id)`) used to ALSO resolve to
        // `renderAccordion(array $items)` and re-invoke it with 3
        // positional args — PHP silently discards the extra two against the
        // single-array signature, rebinding the WHOLE `$props` (not
        // `$props['items']`) to the method's only parameter and discarding
        // the correct `$inner` computed here. This special case still
        // short-circuits straight to the same style/editor-mode wrapping
        // every other type goes through below, instead of falling into
        // that re-dispatch.
        //
        // `tabs` no longer needs this special case (Full Product
        // Commercial Audit, TASK 2A — tabs container authoring fix): it is
        // now a real structural container (see isStructuralContainer()
        // below), so it falls through to the normal dispatch, where
        // renderTabs() receives the standard ($props, $inner, $id) — $inner
        // already holding every real tab_panel child's rendered HTML.
        if ($type === 'accordion') {
            $html = !empty($props['items']) ? $this->renderAccordion($props['items']) : '';
            return $this->finalizeBlock(
                $this->wrapEditorMode($html, $id, $type, $props),
                $block['style'] ?? [],
                $block['responsive'] ?? [],
                $id,
                $type
            );
        }
        // Builder integrity fix (2026-09-12): a `slider` slide is plain
        // {image,title,subtitle,link} data, never a self-describing block
        // (it has no `type` key) — recursing through renderBlocks() here
        // fed each slide into schema-aware validation elsewhere and, at
        // best, produced blank per-slide output nothing downstream used.
        // renderSlider() below builds each slide directly from its own
        // fields instead.

        // Module blocks: render as styled placeholder (admin preview) or delegate (customer-site)
        if (str_starts_with($type, 'module:')) {
            $renderer = $this->context['module_renderer'] ?? null;
            if (is_callable($renderer)) {
                $html = $renderer($type, $props, $id);
            } else {
                $html = $this->renderModulePlaceholder($type, $props, $id);
            }
            return $this->finalizeBlock(
                $this->wrapEditorMode($html, $id, $type, $props),
                $block['style'] ?? [],
                $block['responsive'] ?? [],
                $id,
                $type
            );
        }

        $method = 'render' . Str::studly(str_replace(':', '_', $type));
        if ($this->isCustomFullFidelity($props)) {
            $html = $this->renderCustomFullFidelity($type, $props, $id);
        } else {
            $registryHtml = $this->regionRendererRegistry()->render($this, $type, is_array($props) ? $props : [], $inner, $id);
            if ($registryHtml !== null) {
                $html = $registryHtml;
            } elseif (method_exists($this, $method)) {
                $html = $this->{$method}($props, $inner, $id);
            } else {
                $html = $this->renderFallback($type, $props, $inner, $id);
            }
        }

        $output = $this->finalizeBlock(
            $this->wrapEditorMode($html, $id, $type, $props),
            $block['style'] ?? [],
            $block['responsive'] ?? [],
            $id,
            $type
        );
        return $this->annotateLayoutSlot($output, $block, $id, $type);
    }

    /** Shared by host dispatchers after their normal root/identity decoration. */
    protected function annotateLayoutSlot(string $output, array $block, string $id, string $type): string
    {
        $slot = $block['layout_slot'] ?? null;
        if (in_array($slot, ['header', 'footer'], true) && str_contains($type, $slot)) {
            // Annotate the existing root carrying this block's identity;
            // never add wrappers or alter the child tree.
            // Non-editable chrome in the live iframe has its DOM id but
            // deliberately omits editor identity metadata.
            $safeId = preg_quote($this->escapeAttr($id), '/');
            $pattern = '/<([a-z][a-z0-9-]*)\b(?![^>]*\bdata-layout-slot\s*=)([^>]*(?:\bdata-tb-block-id="' . $safeId . '"|(?<![\w-])id="tb-' . $safeId . '")[^>]*)>/i';
            $output = preg_replace_callback($pattern, static function (array $match) use ($slot): string {
                $role = strtolower($match[1]) === 'div' && !preg_match('/\brole\s*=/i', $match[2])
                    ? ' role="' . ($slot === 'header' ? 'banner' : 'contentinfo') . '"'
                    : '';

                return '<' . $match[1] . $match[2] . ' data-layout-slot="' . $slot . '"' . $role . '>';
            }, $output, 1) ?? $output;
        }

        return $output;
    }

    /**
     * Smart Public Rendering — the ONE shared finalization seam every
     * renderBlock() return passes through.
     *
     * MODE_PUBLIC (task spec): the output MUST retain the structural
     * attributes the JS runtime addresses (data-tb-block-id,
     * data-tb-block-type, data-tb-container) — wrapEditorMode() is a no-op
     * there, so this wrapper IS their only carrier — while every editor-only
     * attribute is stripped (sanitizeEditorOutput()). In editor/default
     * rendering this is exactly the historical
     * applyBlockStyle(wrapEditorMode(html)) composition, byte-identical.
     */
    protected function finalizeBlock(string $html, array $style, array $responsive, string $id, string $type): string
    {
        $styled = $this->applyBlockStyle($html, $style, $responsive, $id);
        if ($this->mode === self::MODE_PUBLIC) {
            return $this->sanitizeEditorOutput($styled, $id, $type);
        }
        return $styled;
    }

    /**
     * Phase 9 / Step 1 — the ONE props carrier for the client runtime.
     *
     * ThemeCanvasRuntime.initBlock() has always read `data-tb-block-props`
     * (canvas/runtime.blade.php) to build `ctx.props`, but no renderer ever
     * emitted the attribute, so ctx.props was permanently `{}`. This is the
     * additive fix: the attribute is emitted on the SAME wrapper that already
     * carries data-tb-block-id/-type, in both editor and public mode, so the
     * two wrappers stay a pair.
     *
     * The payload is the resolved block props MINUS the nested `blocks` child
     * tree, which renderBlocks() copies into $props before dispatch. That
     * tree is already rendered into $inner; re-serialising it would duplicate
     * the whole subtree into a DOM attribute on every block.
     *
     * Empty props emit nothing: an empty attribute would still be re-parsed on
     * every block on every page for no benefit, and omitting it keeps the
     * rendered output byte-identical for every existing block that has no
     * props of its own.
     */
    protected function blockPropsAttr(array $props): string
    {
        $clientProps = $props;
        unset($clientProps['blocks']);

        if (empty($clientProps)) {
            return '';
        }

        $json = json_encode($clientProps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return '';
        }

        return ' data-tb-block-props="' . htmlspecialchars($json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }

    /**
     * Smart Public Rendering — public structural wrapper.
     *
     * Emits the runtime-facing structural attributes ONLY (never the editor
     * selection overlay, drag handle, or block badge), so ThemeCanvasRuntime
     * (replaceNode) and CanvasIdentity can address every block on a public
     * page while no editor chrome is present.
     *
     * ADR-076: data-widget-type repeats the type as the stable hook browser
     * checks and the Sentinel verifier select widgets by; data-tb-block-type
     * stays the runtime's own contract.
     */
    protected function wrapPublicStructural(string $html, string $id, string $type, array $props = []): string
    {
        $esc   = htmlspecialchars($type, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $idEsc = htmlspecialchars($id,   ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $containerAttr = $this->isStructuralContainer($type)
            ? ' data-tb-container="1"' : '';
        return "<div class=\"tb-block\" data-tb-block-id=\"{$idEsc}\" data-tb-block-type=\"{$esc}\" data-widget-type=\"{$esc}\"{$containerAttr}"
            . $this->blockIdentityAttrs($type, $props)
            . $this->blockPropsAttr($props)
            . ">{$html}</div>";
    }

    private function blockIdentityAttrs(string $type, array $props = []): string
    {
        $baseId = Canvas\BaseStructureRegistry::baseIdForBlockType($type);
        $explicitAssetId = isset($props['asset_id']) && is_string($props['asset_id']) && $props['asset_id'] !== ''
            ? $props['asset_id']
            : null;
        if ($baseId === null && $explicitAssetId === null) {
            return '';
        }
        $assetId = $explicitAssetId ?? $baseId;
        $attrs = '';
        if (is_string($baseId) && $baseId !== '') {
            $attrs .= ' data-tb-base-id="' . $this->escapeAttr($baseId) . '"';
        }
        if (is_string($assetId) && $assetId !== '') {
            $attrs .= ' data-tb-asset-id="' . $this->escapeAttr($assetId) . '"';
        }
        return $attrs;
    }

    /**
     * Smart Public Rendering — defense-in-depth editor-attribute stripper,
     * run over the FINAL block HTML in MODE_PUBLIC (after all renderers and
     * wrappers have run, so nothing can smuggle an editor attribute past the
     * per-renderer gates).
     *
     * Strips exactly the editor-only family: every `data-tb-edit*` attribute
     * (data-tb-editable, data-tb-inline-type, and any future data-tb-edit-*
     * authoring attribute — the task's data-tb-edit-action names no real
     * attribute in this codebase, but the family prefix covers it), plus the
     * editor selection overlay's drag handle and block badge, which are
     * editor chrome by definition. Runtime attributes are deliberately NOT
     * touched: data-tb-interaction (the interaction dispatcher's hook) and
     * the structural data-tb-block-* family are required on public pages.
     */
    protected function sanitizeEditorOutput(string $html, string $id, string $type): string
    {
        if ($html === '') {
            return $html;
        }

        // data-tb-edit* (data-tb-editable, data-tb-edit-action, any future
        // edit-* authoring attribute) plus data-tb-inline-type, which carries
        // no edit prefix but is editor-only by contract. Quoted values
        // (single or double) and bare boolean forms both match; [^>]* is
        // bounded by the tag close, so a value containing '>' cannot
        // over-match.
        $html = preg_replace('/\s(?:data-tb-edit[^=>\\s]*|data-tb-inline-type[^=>\\s]*)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\\s>]+))?/i', '', $html) ?? $html;

        // Editor selection-overlay chrome: the drag handle button and the
        // type badge (only ever emitted by wrapEditorMode()).
        $html = preg_replace('/<button[^>]*\\bclass=["\'][^"\']*\\btb-drag-handle\\b[^"\']*["\'][^>]*>.*?<\\/button>/is', '', $html) ?? $html;
        $html = preg_replace('/<div[^>]*\\bclass=["\'][^"\']*\\btb-block-badge\\b[^"\']*["\'][^>]*>.*?<\\/div>/is', '', $html) ?? $html;

        return $html;
    }

    /**
     * True if `$type`'s children should be rendered as a plain nested block
     * list (the `$inner` this class's canonical container types — section/
     * container/grid/columns/flex_container — all pass through renderBlocks()
     * for). A host extending this class (e.g. saas-platform's own
     * BlockRenderer subclass, for its 3G-B-6 Extension elements) overrides
     * this to also recognize its own host/extension container types,
     * exactly the same override seam this class's docblock already
     * documents for host-specific behavior — never by duplicating this
     * method's canonical list, only by widening it.
     */
    protected function isStructuralContainer(string $type): bool
    {
        // BLD-04..09: `modal` added — its `blocks` prop is real nested
        // content (a dialog body), the same shape every other container
        // type here already has; it needs the same automatic $inner
        // population, not a bespoke re-implementation in renderModal().
        //
        // TASK 2A (tabs container authoring fix): `tabs`/`tab_panel` added
        // — each tab is a real tab_panel child block, and each tab_panel's
        // own content is its own children, so both need the identical
        // automatic $inner population every other container gets.
        return BlockRegistry::isContainerType($type);
    }

    /**
     * Phase 2j — the delegation seam Section 2 asked for: an extension
     * layer (customer-site's Element SDK, or any future one) that wants to
     * keep its own validation/schema/dynamic-data/asset-collection pipeline
     * but must NOT independently reimplement canonical structural markup
     * calls this instead of maintaining a second render() body. Returns
     * null (never a placeholder) when no canonical method exists for
     * $type, so the caller's own fallback semantics decide what happens —
     * this method makes no assumption about what "unknown type" means for
     * a caller that isn't the block-tree dispatcher above.
     */
    public function dispatchStructural(string $type, array $props, string $inner, string $id): ?string
    {
        $method = 'render' . Str::studly(str_replace(':', '_', $type));
        if (!method_exists($this, $method)) {
            return null;
        }
        return $this->{$method}($props, $inner, $id);
    }

    // TB5: Build CSS declaration array from a style object (shared by desktop + responsive breakpoints)
    // Phase 2i: was `private` — a private method is invisible to a subclass,
    // which is exactly why customer-site had to keep its own full copy of
    // applyBlockStyle() (which calls this) even though the two had drifted
    // to different CSS class names (tb-anim- vs tb-animate-). `protected`
    // makes this genuinely inheritable/overridable, closing that gap.
    protected function buildCssDeclarations(array $style): array
    {
        $css = [];
        $shadowMap = [
            'sm'   => '0 1px 2px 0 rgba(0,0,0,0.05)',
            'md'   => '0 4px 6px -1px rgba(0,0,0,0.1),0 2px 4px -2px rgba(0,0,0,0.1)',
            'lg'   => '0 10px 15px -3px rgba(0,0,0,0.1),0 4px 6px -4px rgba(0,0,0,0.1)',
            'xl'   => '0 20px 25px -5px rgba(0,0,0,0.1),0 8px 10px -6px rgba(0,0,0,0.1)',
            'none' => 'none',
        ];

        if (!empty($style['bgColor']))   $css[] = 'background-color:' . $this->escapeAttr($style['bgColor']);
        if (!empty($style['textColor'])) $css[] = 'color:' . $this->escapeAttr($style['textColor']);

        if (!empty($style['bgGradientFrom']) && !empty($style['bgGradientTo'])) {
            $dir  = $this->escapeAttr($style['bgGradientDir'] ?? 'to bottom');
            $from = $this->escapeAttr($style['bgGradientFrom']);
            $to   = $this->escapeAttr($style['bgGradientTo']);
            $css[] = "background-image:linear-gradient({$dir},{$from},{$to})";
        }

        if (($style['fontSize']      ?? '') !== '') $css[] = 'font-size:'      . (int)$style['fontSize']      . 'px';
        if (!empty($style['fontWeight']))            $css[] = 'font-weight:'    . $this->escapeAttr($style['fontWeight']);
        if (($style['lineHeight']    ?? '') !== '') $css[] = 'line-height:'    . $this->escapeAttr($style['lineHeight']);
        if (!empty($style['textAlign']))             $css[] = 'text-align:'     . $this->escapeAttr($style['textAlign']);
        if (($style['letterSpacing'] ?? '') !== '') $css[] = 'letter-spacing:' . $this->escapeAttr($style['letterSpacing']) . 'px';

        if (isset($style['paddingTop']) || isset($style['paddingRight']) || isset($style['paddingBottom']) || isset($style['paddingLeft'])) {
            if (($style['paddingTop']    ?? '') !== '') $css[] = 'padding-top:'    . (int)$style['paddingTop']    . 'px';
            if (($style['paddingRight']  ?? '') !== '') $css[] = 'padding-right:'  . (int)$style['paddingRight']  . 'px';
            if (($style['paddingBottom'] ?? '') !== '') $css[] = 'padding-bottom:' . (int)$style['paddingBottom'] . 'px';
            if (($style['paddingLeft']   ?? '') !== '') $css[] = 'padding-left:'   . (int)$style['paddingLeft']   . 'px';
        } else {
            if (($style['paddingY'] ?? '') !== '') $css[] = "padding-top:{$style['paddingY']}px;padding-bottom:{$style['paddingY']}px";
            if (($style['paddingX'] ?? '') !== '') $css[] = "padding-left:{$style['paddingX']}px;padding-right:{$style['paddingX']}px";
        }

        if (($style['marginTop']    ?? '') !== '') $css[] = 'margin-top:'    . (int)$style['marginTop']    . 'px';
        if (($style['marginBottom'] ?? '') !== '') $css[] = 'margin-bottom:' . (int)$style['marginBottom'] . 'px';

        if (($style['borderWidth'] ?? '') !== '' && (int)$style['borderWidth'] > 0) {
            $css[] = 'border-width:' . (int)$style['borderWidth'] . 'px';
            $css[] = 'border-style:' . $this->escapeAttr($style['borderStyle'] ?? 'solid');
        }
        if (!empty($style['borderColor'])) $css[] = 'border-color:' . $this->escapeAttr($style['borderColor']);
        if (($style['borderRadius']  ?? '') !== '') $css[] = 'border-radius:' . (int)$style['borderRadius'] . 'px';

        if (!empty($style['shadow'])) {
            $shadow = $shadowMap[$style['shadow']] ?? $style['shadow'];
            $css[] = 'box-shadow:' . $this->escapeAttr($shadow);
        }

        if (isset($style['opacity']) && $style['opacity'] != 1 && $style['opacity'] !== '') {
            $css[] = 'opacity:' . $style['opacity'];
        }

        if (!empty($style['animationDuration'])) {
            $css[] = '--tb-animate-dur:' . (int)$style['animationDuration'] . 'ms';
        }

        // TB5: responsive-only — display:none for hidden breakpoint
        if (!empty($style['hidden'])) {
            $css[] = 'display:none';
        }

        return $css;
    }

    // TB5: Apply desktop + responsive breakpoint styles to a block's HTML wrapper
    // Phase 2i: was `private` — see buildCssDeclarations()'s note above;
    // customer-site's own renderBlock() override calls this directly.
    protected function applyBlockStyle(string $html, array $style, array $responsive = [], string $id = ''): string
    {
        $desktopCss = $this->buildCssDeclarations($style);
        $classes    = ['tb-style-wrap'];

        // Custom class (sanitized)
        if (!empty($style['customClass'])) {
            foreach (explode(' ', $style['customClass']) as $cls) {
                $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim($cls));
                if ($safe !== '') $classes[] = $safe;
            }
        }

        // Visibility classes (desktop/tablet/mobile hide)
        if (!empty($style['hideDesktop'])) $classes[] = 'tb-hide-desktop';
        if (!empty($style['hideTablet']))  $classes[] = 'tb-hide-tablet';
        if (!empty($style['hideMobile']))  $classes[] = 'tb-hide-mobile';

        // Animation class
        if (!empty($style['animation']) && $style['animation'] !== 'none') {
            $anim = preg_replace('/[^a-z\-]/', '', $style['animation']);
            $classes[] = 'tb-animate-' . $anim;
        }

        // TB5: add block-specific class for responsive targeting
        $blkClass = '';
        if ($id !== '' && !empty($responsive)) {
            $blkId    = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
            $blkClass = " tb-blk-{$blkId}";
            $classes[] = "tb-blk-{$blkId}";
        }

        $hasContent = !empty($desktopCss) || count($classes) > 1;
        if (!$hasContent && empty($responsive)) return $html;

        $classAttr = implode(' ', $classes);
        $styleStr  = implode(';', $desktopCss);
        $styleAttr = $styleStr ? " style=\"{$styleStr}\"" : '';
        $wrapped   = "<div class=\"{$classAttr}\"{$styleAttr}>{$html}</div>";

        // TB5: inject responsive breakpoint <style> block
        if (!empty($responsive) && $id !== '') {
            $blkId      = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
            $selector   = ".tb-blk-{$blkId}";
            $mediaCss   = '';

            $tabletStyle = $responsive['tablet'] ?? [];
            if (!empty($tabletStyle)) {
                $tabletCss = $this->buildCssDeclarations($tabletStyle);
                if (!empty($tabletCss)) {
                    $mediaCss .= "@media(max-width:1023.98px){{$selector}{" . implode(';', $tabletCss) . "}}";
                }
            }

            // ADR-082 (owner decision 2026-11-08): the Inspector's mobile
            // override is the platform mobile breakpoint, below 768px — the
            // width every widget's own phone layout switches at — not 480px.
            $mobileStyle = $responsive['mobile'] ?? [];
            if (!empty($mobileStyle)) {
                $mobileCss = $this->buildCssDeclarations($mobileStyle);
                if (!empty($mobileCss)) {
                    $mediaCss .= "@media(max-width:767.98px){{$selector}{" . implode(';', $mobileCss) . "}}";
                }
            }

            if ($mediaCss !== '') {
                $wrapped .= "<style data-tb-blk=\"{$blkId}\">{$mediaCss}</style>";
            }
        }

        return $wrapped;
    }

    /**
     * Smart Public Rendering — the ONE editor-output authority for the
     * inline-editing hook (data-tb-editable / data-tb-inline-type). Routes
     * through isEditorRendering() so MODE_PUBLIC fail-closes here too: even
     * with an editor_mode flag present in context, a forced public mode can
     * never emit an editor attribute.
     */
    protected function editableAttr(string $propKey, string $inlineType = 'text'): string
    {
        if (!$this->isEditorRendering()) return '';
        return " data-tb-editable=\"{$propKey}\" data-tb-inline-type=\"{$inlineType}\"";
    }

    /**
     * In editor_mode, wraps block HTML with canvas selection overlay.
     * No-op in public/production rendering: in MODE_PUBLIC the structural
     * attributes (data-tb-block-id/-type/-container) are emitted instead by
     * wrapPublicStructural() — same runtime-addressable data, zero editor
     * chrome. Gated through isEditorRendering(), so a leaked editor_mode
     * flag can never re-enable the overlay on a public surface.
     */
    protected function wrapEditorMode(string $html, string $id, string $type, array $props = []): string
    {
        if (!$this->isEditorRendering()) {
            if ($this->mode === self::MODE_PUBLIC) {
                return $this->wrapPublicStructural($html, $id, $type, $props);
            }
            return $html;
        }
        $esc   = htmlspecialchars($type, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $idEsc = htmlspecialchars($id,   ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // TB4: use the same capability seam as recursive rendering so every
        // registered or host-declared container exposes a nested drop zone.
        $containerAttr = $this->isStructuralContainer($type)
            ? ' data-tb-container="1"' : '';
        return "<div class=\"tb-canvas-block\" data-tb-block-id=\"{$idEsc}\" data-tb-block-type=\"{$esc}\" data-widget-type=\"{$esc}\"{$containerAttr}"
            . $this->blockIdentityAttrs($type, $props)
            . $this->blockPropsAttr($props)
            . ">"
            . "<button type=\"button\" class=\"tb-drag-handle\" aria-label=\"Move {$esc}\" title=\"Drag to move\">⋮⋮</button>"
            . "<div class=\"tb-block-badge\">{$esc}</div>"
            . $html
            . "</div>";
    }

    /**
     * Phase 2j: absorbed the `_style.background/layout/effects` custom-
     * styling capability — found, identically, duplicated in customer-site's
     * own BlockRenderer::renderSection() override AND in the Element SDK's
     * SectionElement, both now redundant and deletable.
     */
    protected function renderSection(array $props, string $inner, string $id): string
    {
        $padding = $this->spacingClass($props['padding'] ?? 'md');
        $rawBg = trim($this->stringify($props['background'] ?? 'transparent'));
        $bg = $this->escapeAttr($rawBg !== '' ? $rawBg : 'transparent');
        $isCssGradient = preg_match('/^(?:linear|radial|conic)-gradient\(/i', $rawBg) === 1
            && !preg_match('/[;{}]|\b(?:expression|javascript)\b/i', $rawBg);
        // Phase 0.5: a token reference or rgba() from the colour control is a
        // colour, not a class name (it used to become `tb-bg-var(--…)`).
        $bgColor = (!$isCssGradient && !str_starts_with($bg, '#') && !preg_match('/^[a-z][a-z0-9-]*$/', $bg))
            ? $this->cssColor($props['background'] ?? null, '') : '';
        if ($isCssGradient || $bgColor !== '') {
            $bg = 'transparent';
        }
        $bgImg = $this->escapeAttr($props['background_image'] ?? '');
        $useContainer = ($props['container'] ?? true);
        $inlineStyles = [];
        if ($isCssGradient) {
            $inlineStyles[] = 'background:' . $this->escapeAttr($rawBg);
        }
        if ($bgImg) {
            $inlineStyles[] = "background-image: url({$bgImg})";
            $inlineStyles[] = "background-size: cover";
        }
        if ($bgColor !== '') {
            $inlineStyles[] = 'background-color:' . $this->escapeAttr($bgColor);
        }
        $customBg = $props['_style']['background']['color'] ?? null;
        if ($customBg) {
            $inlineStyles[] = "background-color:" . $this->escapeAttr($customBg);
        }
        $class = "tb-section tb-padding-{$padding}";
        if ($bg !== 'transparent' && !str_starts_with($bg, '#')) {
            $class .= " tb-bg-{$bg}";
        }
        if ($bg !== 'transparent' && str_starts_with($bg, '#')) {
            $inlineStyles[] = "background-color:{$bg}";
        }
        $layoutStyle = $props['_style']['layout'] ?? [];
        $effectsStyle = $props['_style']['effects'] ?? [];
        if (in_array($layoutStyle['radius'] ?? null, ['sm', 'md', 'lg'], true)) {
            $class .= " tb-radius-" . $layoutStyle['radius'];
        }
        if (in_array($layoutStyle['shadow'] ?? null, ['sm', 'md', 'lg'], true)) {
            $class .= " tb-shadow-" . $layoutStyle['shadow'];
        }
        if (($effectsStyle['hover'] ?? null) === 'lift') {
            $class .= " tb-hover-lift";
        }
        $rawDir = $props['direction'] ?? '';
        $dir = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : '';
        $dirAttr = $dir !== '' ? ' dir="' . $dir . '"' : '';
        $styleAttr = $inlineStyles ? ' style="' . implode(';', $inlineStyles) . '"' : '';
        $open = $useContainer ? '<div class="tb-container">' : '';
        $close = $useContainer ? '</div>' : '';
        $customCssStyle = Header\HeaderCustomCss::render('tb-' . $id, $props['custom_css'] ?? '');
        return $customCssStyle . "<section id=\"tb-{$id}\" class=\"{$class}\"{$dirAttr}{$styleAttr}><div class=\"tb-section-inner\">{$open}{$inner}{$close}</div></section>";
    }

    protected function renderContainer(array $props, string $inner, string $id): string
    {
        $max = $this->escapeAttr($props['maxWidth'] ?? '7xl');
        return "<div id=\"tb-{$id}\" class=\"tb-container tb-max-{$max}\">{$inner}</div>";
    }

    protected function renderGrid(array $props, string $inner, string $id): string
    {
        $cols = max(1, min(6, (int) ($props['columns'] ?? 3)));
        $gap = $this->spacingClass($props['gap'] ?? 'md');
        // WU-D: .tb-layout-grid tells this layout block apart from the card
        // grids that share .tb-grid, so only its children become tb-slot
        // containers (theme-runtime-contract.css).
        return "<div id=\"tb-{$id}\" class=\"tb-grid tb-grid-cols-{$cols} tb-gap-{$gap} tb-layout-grid\">{$inner}</div>";
    }

    /**
     * Columns layout.
     *
     * 2026-11-10 (owner, column widget rework): the row is a real CSS grid
     * — `ratios` produces weighted tracks, and a Canvas drag writes the
     * author's own widths into `props.columns[i].width` (percent). Grid
     * cells stretch to the tallest cell by default, which is what keeps
     * side-by-side cards equal-height; the shared contract CSS turns each
     * cell into a flex column so an inner card can fill it and pin its
     * last action to the baseline.
     *
     * Ratios parsing is deliberately defensive: malformed author data
     * ('', 'abc', '1/0', injected CSS) falls back to two equal columns
     * instead of reaching the inline <style>.
     */
    protected function renderColumns(array $props, string $inner, string $id): string
    {
        [$count, $fractions] = $this->columnFractions((string) ($props['ratios'] ?? '1/2,1/2'));

        // Canvas-written widths win over ratios; they carry the count too,
        // so adding/removing a child never leaves a fixed track behind.
        $widths = $this->columnWidths($props['columns'] ?? null);
        if ($widths !== null) {
            $count = count($widths);
            $total = array_sum($widths);
            $fractions = array_map(static fn (float $width): float => $width / $total, $widths);
        }

        $gap = ['none' => '0', 'xs' => '0.5rem', 'sm' => '0.75rem', 'md' => '1.5rem', 'lg' => '2rem', 'xl' => '3rem'][$props['gap'] ?? 'md'] ?? '1.5rem';
        $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
        $tracks = $this->columnTrackList($fractions, $count);
        // The drag handles exist only in the editor; public output stays
        // byte-compatible with the previous structural markup.
        $resizable = $this->isEditorRendering() ? ' data-tb-resizable="1"' : '';
        $style = "<style>#tb-{$safeId}{display:grid;grid-template-columns:{$tracks};gap:{$gap};}#tb-{$safeId}>*{min-width:0;}@media(max-width:768px){#tb-{$safeId}{grid-template-columns:minmax(0,1fr);}}</style>";
        return "{$style}<div id=\"tb-{$id}\" class=\"tb-columns\" data-columns=\"{$count}\"{$resizable}>{$inner}</div>";
    }

    /**
     * Parse the allowlisted `ratios` string ('1/2,1/2') into track
     * fractions. Any malformed token collapses the whole row to two equal
     * columns — never a partial layout, never raw input in the CSS.
     *
     * @return array{0:int,1:array<int,float>}
     */
    private function columnFractions(string $ratios): array
    {
        // The picker's single-column option is the literal "1" (full width).
        if (trim($ratios) === '1') {
            return [1, [1.0]];
        }

        $fractions = [];
        foreach (explode(',', $ratios) as $part) {
            if (!preg_match('/^(\d+(?:\.\d+)?)\/(\d+(?:\.\d+)?)$/', trim($part), $match)) {
                return [2, [0.5, 0.5]];
            }
            $numerator = (float) $match[1];
            $denominator = (float) $match[2];
            if ($denominator <= 0 || $numerator <= 0 || $numerator > $denominator) {
                return [2, [0.5, 0.5]];
            }
            $fractions[] = $numerator / $denominator;
        }

        if (count($fractions) < 1 || count($fractions) > 6) {
            return [2, [0.5, 0.5]];
        }

        $sum = array_sum($fractions);

        return [count($fractions), array_map(static fn (float $fraction): float => $fraction / $sum, $fractions)];
    }

    /**
     * Read Canvas-authored column widths (percent). A single invalid entry
     * rejects the whole list rather than producing a half-sized row.
     *
     * @return array<int,float>|null
     */
    private function columnWidths(mixed $columns): ?array
    {
        if (!is_array($columns) || count($columns) < 2 || count($columns) > 6) {
            return null;
        }

        $widths = [];
        foreach ($columns as $column) {
            $width = is_array($column) ? ($column['width'] ?? null) : null;
            if (!is_numeric($width)) {
                return null;
            }
            // Requirement: no column may collapse below 10% of the row.
            $widths[] = max(10.0, min(90.0, (float) $width));
        }

        return $widths;
    }

    /**
     * Equal fractions become one `repeat()`; weighted fractions become
     * explicit fr tracks (same weighting the ratio picker always implied:
     * each fraction is scaled by the column count).
     *
     * @param array<int,float> $fractions
     */
    private function columnTrackList(array $fractions, int $count): string
    {
        if (max($fractions) - min($fractions) < 0.0005) {
            return 'repeat(' . $count . ',minmax(0,1fr))';
        }

        $tracks = [];
        foreach ($fractions as $fraction) {
            $weight = rtrim(rtrim(number_format($fraction * $count, 3, '.', ''), '0'), '.');
            $tracks[] = 'minmax(0,' . ($weight === '' ? '1' : $weight) . 'fr)';
        }

        return implode(' ', $tracks);
    }


    /**
     * Phase 2i: was `renderFlex_container` — Str::studly('flex_container')
     * produces 'FlexContainer' (no underscore), so this method was never
     * actually dispatchable in either host; a flex_container block silently
     * fell through to renderFallback(). Not currently authored by any of
     * the 28 canonical themes (RenderIntegrityCheck's real-renderability
     * contract test would have caught it otherwise), so this is a
     * dead-code fix, not a behavior change to any existing content.
     */
    protected function renderFlexContainer(array $props, string $inner, string $id): string
    {
        $allowDir = ['column', 'row', 'column-reverse', 'row-reverse'];
        // Smart Public Rendering (incidental pre-existing fix): the true
        // branch used to re-read $props['direction'] without a fallback —
        // an "Undefined array key" warning (ErrorException under strict
        // hosts/tests) for every direction-less flex_container. Bind once.
        $requestedDirection = (string) ($props['direction'] ?? 'column');
        $direction = in_array($requestedDirection, $allowDir, true) ? $requestedDirection : 'column';

        $gapMap = ['none' => '0', 'xs' => '4px', 'sm' => '8px', 'md' => '16px', 'lg' => '24px', 'xl' => '40px'];
        $gap = $gapMap[$props['gap'] ?? 'md'] ?? '16px';

        $wrap = ($props['wrap'] ?? false) ? 'wrap' : 'nowrap';

        $allowAlign = ['stretch', 'flex-start', 'center', 'flex-end', 'baseline'];
        $align = in_array($requestedAlign = $props['alignItems'] ?? 'stretch', $allowAlign, true)
            ? $requestedAlign : 'stretch';

        $allowJustify = ['flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly'];
        $justify = in_array($requestedJustify = $props['justifyContent'] ?? 'flex-start', $allowJustify, true)
            ? $requestedJustify : 'flex-start';

        $minH = max(0, (int)($props['minHeight'] ?? 0));
        $minHStyle = $minH > 0 ? "min-height:{$minH}px;" : '';

        $emptyPlaceholder = '';
        // Smart Public Rendering: editor-only authoring hint — gated through
        // the mode-aware authority (a forced public mode can never show it).
        if (empty(trim($inner)) && $this->isEditorRendering()) {
            $emptyPlaceholder = '<div class="tb-fc-empty"><span>کانتینر خالی — بلوک اضافه کنید</span></div>';
        }

        $style = "display:flex;flex-direction:{$direction};gap:{$gap};flex-wrap:{$wrap};align-items:{$align};justify-content:{$justify};{$minHStyle}";
        return "<div id=\"tb-{$id}\" class=\"tb-flex-container\" style=\"{$style}\">{$inner}{$emptyPlaceholder}</div>";
    }

    protected function renderHero(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $btnText  = $this->escape($props['button_text'] ?? '');
        $btnUrl   = $this->linkHref($props['button_url'] ?? '', '#');
        // Phase 0.5: both were interpolated into the class attribute
        // unescaped. Same background contract as renderCta().
        [$bgClass, $bgStyle] = $this->themeBackground($props['background'] ?? 'primary');
        $align = $props['align'] ?? 'center';
        $align = in_array($align, ['left', 'center', 'right'], true) ? $align : 'center';
        $eaTitle = $this->editableAttr('title', 'text');
        $eaSub   = $this->editableAttr('subtitle', 'text');
        $eaBtn   = $this->editableAttr('button_text', 'text');
        $btn = $btnText ? "<a href=\"{$btnUrl}\" class=\"tb-btn tb-btn-primary\"{$eaBtn}>{$btnText}</a>" : '';
        // Builder integrity audit (2026-09-11): background_image is a real,
        // long-declared schema field this method never consumed — a
        // background image selected/uploaded through the Builder silently
        // had zero runtime effect. Same inline-style pattern renderSection()
        // already uses for the identical field.
        $bgImg = $this->escapeAttr($props['background_image'] ?? '');
        $styles = array_filter([$bgStyle, $bgImg ? "background-image:url({$bgImg});background-size:cover;background-position:center;" : '']);
        $styleAttr = $styles ? ' style="' . implode(';', $styles) . '"' : '';
        return "<section id=\"tb-{$id}\" class=\"tb-hero {$bgClass} tb-align-{$align}\"{$styleAttr}><div class=\"tb-hero-inner\"><h1 class=\"tb-hero-title\"{$eaTitle}>{$title}</h1><p class=\"tb-hero-subtitle\"{$eaSub}>{$subtitle}</p>{$btn}</div></section>";
    }

    /**
     * Builder integrity fix (2026-09-12): `slider` had no canonical renderer
     * at all — `renderBlock()` fell through to `renderFallback()`, which (via
     * the pre-`$inner` computation just removed above) showed blank/empty
     * slide boxes in the master-authoring preview. This canonical version
     * builds each slide directly from its own {image,title,subtitle,link}
     * fields — never through renderBlock()/schema validation, which slide
     * records don't satisfy (no `type` key). It is a static, non-interactive
     * row by design: a host that needs a real interactive carousel overrides
     * this method with one, exactly the seam this class's docblock already
     * documents for renderTestimonials()/renderBlogPosts() (see
     * customer-site's ThemeCanvasRenderer::renderSlider() for that override).
     */
    // ── Carousel runtime (canonical, shared) ─────────────────────────────
    //
    // Universal Multipurpose Slider Overhaul: this used to exist ONLY as a
    // customer-site-only override (App\Services\ThemeCanvas\
    // ThemeCanvasRenderer::renderCarousel()), so saas-platform's own admin
    // preview never showed real slider behavior for ANY slider-shaped type
    // — a genuine preview/runtime parity gap. This is now the ONE
    // canonical carousel engine for every slider-shaped canonical type in
    // this class (renderSlider, renderTestimonialsSlider, renderClientLogos'
    // carousel mode) and for any host override that wants real carousel
    // behavior without reimplementing it (customer-site's real
    // renderProductSlider()/renderCategorySlider()/renderBlogPosts()
    // override call $this->renderCarousel(...) — no second implementation
    // belongs anywhere).
    //
    // Direction-aware (reads the resolved `direction` CSS property at
    // render time rather than hardcoding RTL, even though this platform is
    // Persian/RTL by default), keyboard-navigable (ArrowLeft/ArrowRight —
    // bound to the same physical side as the prev/next buttons, which are
    // laid out RTL-first: prev on the visual right, next on the visual
    // left, matching this platform's only real deployment direction),
    // touch/swipe-enabled, pausable on hover/focus, and supports a
    // responsive "items visible at once" count (desktop/tablet/mobile) via
    // a CSS custom property so a single mechanism covers both a classic
    // one-slide-at-a-time slider and an N-columns-visible carousel (e.g.
    // testimonials_slider's `columns`, previously honored only by the
    // static-grid render path and silently dropped by the old carousel
    // override — see renderTestimonialsSlider() below).
    //
    // Known simplification: one dot is rendered per underlying slide, not
    // per distinct scroll "page" when itemsPerView > 1 — clicking a dot
    // past the last valid stopping position simply clamps to it. This is a
    // cosmetic simplification, not a functional defect.

    /**
     * @param string[] $slidesHtml Pre-rendered inner HTML for each individual slide/item — already
     *   filtered/validated by the caller (e.g. a deleted product silently excluded upstream).
     * @param array{desktop?:int,tablet?:int,mobile?:int} $itemsPerView How many slides are visible
     *   at once per breakpoint. Omit (or leave at 1/1/1) for a classic single-item slider.
     * @param array{script?:string} $options 'script' selects the client-script carrier.
     *   Both values now emit the SAME carrier: the packaged shared assets
     *   (resources/js/blocks/carousel.js — the controller — plus
     *   resources/js/blocks/legacy_carousel.js — the adapter registering the
     *   formerly inline-carried types against the SDK) ONCE per document.
     *   The parameter survives for call-site compatibility; 'inline' is
     *   accepted and treated as 'shared' (the per-instance inline controller
     *   was deleted in this phase, following its introduction in Phase 9.2).
     *
     *   Both carriers run the SAME controller and share the same
     *   data-tb-carousel-init guard, so a page mixing carriers behaves
     *   correctly and no carousel can be initialised twice.
     */
    protected function renderCarousel(
        array $slidesHtml,
        string $id,
        bool $autoplay,
        int $interval,
        string $extraClass = '',
        array $itemsPerView = [],
        bool $pauseOnHover = true,
        bool $fade = false,
        bool $showProgress = false,
        array $thumbnailUrls = [],
        array $options = []
    ): string {
        $slidesHtml = array_values(array_filter($slidesHtml, fn($s) => trim((string) $s) !== ''));
        if (empty($slidesHtml)) {
            return '';
        }

        $desktop = max(1, (int) ($itemsPerView['desktop'] ?? 1));
        $tablet  = max(1, min($desktop, (int) ($itemsPerView['tablet'] ?? $desktop)));
        $mobile  = max(1, min($tablet, (int) ($itemsPerView['mobile'] ?? 1)));
        // Fade mode only makes sense one-slide-at-a-time — a multi-item
        // crossfade has no well-defined "current page" to fade between.
        if ($fade) {
            $desktop = $tablet = $mobile = 1;
        }

        if (count($slidesHtml) === 1 && $desktop <= 1) {
            return "<div id=\"tb-{$id}\" class=\"tb-carousel-single {$extraClass}\">{$slidesHtml[0]}</div>";
        }

        $interval = max(1500, $interval);
        $slideCount = count($slidesHtml);
        $slides = [];
        $dots = [];
        // WU-B: the slide, track and dot styling lives in the shared sheet
        // (.tb-carousel-*), so a theme token or a reduced-motion rule can
        // reach it. Fade mode stacks every slide in one grid cell (the
        // container auto-sizes to the tallest slide); the first slide and
        // the first dot carry their active state from the server, so the
        // carousel is correct before (or without) its script.
        $countLabel = $this->displayNumber($slideCount);
        foreach ($slidesHtml as $i => $html) {
            $num = $this->displayNumber($i + 1);
            $active = $i === 0;
            $slides[] = "<div class=\"tb-carousel-slide\" role=\"group\" aria-roledescription=\"slide\" aria-label=\"اسلاید {$num} از {$countLabel}\">{$html}</div>";
            $dots[] = '<button type="button" class="tb-carousel-dot' . ($active ? ' is-active' : '') . "\" aria-label=\"رفتن به اسلاید {$num}\" aria-current=\"" . ($active ? 'true' : 'false') . '"></button>';
        }

        $autoplayAttr = $autoplay ? 'true' : 'false';
        $pauseAttr = $pauseOnHover ? 'true' : 'false';
        $fadeAttr = $fade ? 'true' : 'false';
        $fadeClass = $fade ? ' tb-carousel--fade' : '';

        $hideControls = (bool) ($options['hide_controls'] ?? false) || !($options['show_controls'] ?? true);
        if ($hideControls) {
            $showProgress = false;
            $thumbnailUrls = [];
            if (!str_contains($extraClass, 'tb-carousel--no-controls')) {
                $extraClass = trim($extraClass . ' tb-carousel--no-controls');
            }
        }

        $statusHtml = $showProgress
            ? '<div class="tb-carousel-status"><div class="tb-carousel-progress" aria-hidden="true"><span class="tb-carousel-progress-fill"></span></div><button type="button" class="tb-carousel-pause" aria-pressed="false" aria-label="توقف پخش خودکار">Ⅱ</button></div>'
            : '';
        $thumbnailHtml = '';
        if (!empty($thumbnailUrls)) {
            $buttons = [];
            foreach (array_values($thumbnailUrls) as $i => $url) {
                $num = $this->displayNumber($i + 1);
                $buttons[] = '<button type="button" class="tb-carousel-thumb" aria-label="نمایش اسلاید ' . $num . '"><img src="' . $this->escapeAttr((string) $url) . '" alt="" loading="lazy"></button>';
            }
            $thumbnailHtml = '<div class="tb-carousel-thumbs">' . implode('', $buttons) . '</div>';
        }

        $controlsHtml = '';
        if (!$hideControls) {
            // The template already puts this on its own indented line, so the
            // shown-controls markup stays byte-identical to before hide_controls.
            $controlsHtml = "<button type=\"button\" class=\"tb-carousel-prev\" aria-label=\"اسلاید قبلی\">" . $this->iconHtml('chevron-right') . "</button>\n"
                . "            <button type=\"button\" class=\"tb-carousel-next\" aria-label=\"اسلاید بعدی\">" . $this->iconHtml('chevron-left') . "</button>\n"
                . "            <div class=\"tb-carousel-dots\" role=\"group\" aria-label=\"انتخاب اسلاید\">" . implode('', $dots) . "</div>";
        }

        // Phase 2 (ADR-067): arrows on logical sides (previous at the reading
        // start, next at the end) pointing outward, styled by the shared sheet;
        // the LTR mirror flips the glyphs.
        // WU-B: the accessible name is the block's own title when the caller
        // has one ($options['label'], plain text), never the internal id.
        $label = trim(is_string($options['label'] ?? null) ? $options['label'] : '');
        $carouselLabel = $this->escapeAttr($label !== '' ? $label : 'اسلایدر');

        // WU-D: the mobile count starts below 480px (portrait phones), so a
        // 480–767px landscape phone keeps the tablet count instead of one
        // stretched card. Inside a columns/grid slot the slot's own width
        // picks the count (@container tb-slot).
        return "<div id=\"tb-{$id}\" class=\"tb-carousel{$fadeClass} {$extraClass}\" role=\"region\" aria-roledescription=\"carousel\" aria-label=\"{$carouselLabel}\" tabindex=\"0\"
            data-autoplay=\"{$autoplayAttr}\" data-interval=\"{$interval}\" data-pause-hover=\"{$pauseAttr}\" data-fade=\"{$fadeAttr}\"
            style=\"--tb-items-desktop:{$desktop};--tb-items-tablet:{$tablet};--tb-items-mobile:{$mobile};\">
            <style>
                /* Real bug found via a full-page Playwright screenshot pass
                   (tablet/mobile columns silently stayed at the desktop
                   count): --tb-items must NOT be set inline on the root —
                   an inline style declaration always wins over every rule
                   in this <style> block regardless of media query, so the
                   two overrides below could never take effect. All three
                   assignments now live here, at equal (ID-selector)
                   specificity, so source order + the media queries
                   actually matching decides the final value. */
                #tb-{$id}{--tb-items:var(--tb-items-desktop);}
                #tb-{$id} .tb-carousel-slide{flex:0 0 calc(100% / var(--tb-items,1));min-width:0;}
                @media (max-width:1023.98px){ #tb-{$id}{--tb-items:var(--tb-items-tablet);} }
                @media (max-width:479.98px){ #tb-{$id}{--tb-items:var(--tb-items-mobile);} }
                @container tb-slot (max-width:1023.98px){ #tb-{$id}{--tb-items:var(--tb-items-tablet);} }
                @container tb-slot (max-width:479.98px){ #tb-{$id}{--tb-items:var(--tb-items-mobile);} }
            </style>
            <div class=\"tb-carousel-viewport\">
                <div class=\"tb-carousel-track\">" . implode('', $slides) . "</div>
            </div>
            {$statusHtml}
            {$controlsHtml}
            {$thumbnailHtml}
            {$this->carouselScript($id,$options)}
        </div>";
    }

    /**
     * The client-script carrier for every carousel.
     *
     * In this phase the packaged shared assets became the ONLY carrier: the
     * controller (carousel.js) plus the legacy adapter (legacy_carousel.js,
     * which registers the formerly inline-carried types against the SDK and
     * gives them the destroy() the inline copy never had) are inlined once
     * per document, then reused for every later carousel, so a page with N
     * carousels pays the cost once instead of N times.
     *
     * A missing file throws rather than falling back: the inline carrier is
     * gone BY DESIGN (it was the SDK-002 leak class — an anonymous window
     * listener nothing could ever remove), and a page that silently loses
     * its only interactivity is the failure mode this whole refactor exists
     * to prevent. A packaging fault must be loud.
     */
    private function carouselScript(string $id, array $options): string
    {
        $emissionKey = $this->mode ?? 'neutral';
        if (self::$carouselScriptEmitted[$emissionKey] ?? false) {
            return '';
        }
        self::$carouselScriptEmitted[$emissionKey] = true;

        $controller = @file_get_contents(ThemeRuntimeServiceProvider::carouselBlockScriptPath());
        if (!is_string($controller) || $controller === '') {
            throw new \RuntimeException(
                'Theme runtime packaging fault: the shared carousel controller is missing at '
                    . ThemeRuntimeServiceProvider::carouselBlockScriptPath()
            );
        }

        $adapter = @file_get_contents(ThemeRuntimeServiceProvider::legacyCarouselScriptPath());
        if (!is_string($adapter) || $adapter === '') {
            throw new \RuntimeException(
                'Theme runtime packaging fault: the legacy carousel adapter is missing at '
                    . ThemeRuntimeServiceProvider::legacyCarouselScriptPath()
            );
        }

        return "<script>{$controller}</script>\n<script>{$adapter}</script>";
    }

    /**
     * The client-script carrier for the countdown block.
     *
     * Phase 9.3: the ticking logic used to be written inline into every
     * countdown by renderCountdown(). It now lives in the packaged adapter
     * (countdown_adapter.js) and is inlined from there, once per document,
     * through the same provider-path seam as the carousel carrier.
     *
     * The rendered MARKUP is unchanged — renderCountdown() still emits a
     * <script> element in the same position with the same surrounding
     * whitespace, it just carries the asset instead of an inline copy. What
     * changes is what those bytes can do:
     *
     *   - the interval handle is finally reachable, so onDestroy() can clear
     *     it. The inline copy could only clear its own timer when the
     *     countdown expired, never when the block was replaced;
     *   - the self-guard is no longer poisoned by an unparseable date;
     *   - the same file registers an SDK block on canvas surfaces and
     *     self-initialises on public pages, so the countdown is no longer a
     *     public-only behaviour with no editor lifecycle at all.
     *
     * A missing file throws, for the same reason carouselScript() throws: a
     * countdown that silently ships markup with no ticker is exactly the
     * failure this refactor exists to surface. A packaging fault must be loud.
     */
    private function countdownAdapterScript(): string
    {
        if (self::$countdownAdapterEmitted) {
            // '' and NOT a bare body: returning only the asset would leave the
            // second countdown in a document wrapping an empty string in its
            // own <script> element. The caller interpolates the complete tag,
            // so 'already emitted' means this instance contributes no script
            // at all. Same contract as carouselScript().
            return '';
        }
        self::$countdownAdapterEmitted = true;

        $adapter = @file_get_contents(ThemeRuntimeServiceProvider::countdownAdapterScriptPath());
        if (!is_string($adapter) || $adapter === '') {
            throw new \RuntimeException(
                'Theme runtime packaging fault: the countdown adapter is missing at '
                    . ThemeRuntimeServiceProvider::countdownAdapterScriptPath()
            );
        }

        return "<script>{$adapter}</script>";
    }

    /**
     * Phase 9 / Step 1 — the reference block for the ThemeBlockSDK.
     *
     * This type is deliberately NOT in BlockRegistry: it is a documentation
     * artifact, not a product block. Registering it would change
     * BlockRegistry::all()'s cardinality and therefore the canonical
     * registry-count and registry-coverage invariants that
     * UniversalMultipurposeQaThemeSeederTest owns, and it would put a demo
     * block in the editor palette. Dispatch is unaffected — renderBlock()
     * resolves render{Studly}() by method existence, so any type with a
     * renderer method renders regardless of registry membership.
     *
     * The markup is server-rendered and complete on its own (the block is
     * usable with JS disabled, as every canonical block is); the SDK script
     * only layers interactivity on top.
     *
     * The client script is inlined from the packaged asset via the same
     * provider-path seam as the block SDK itself, so the file a developer
     * copies and the file this renderer emits can never drift. It is emitted
     * ONCE per document: the asset is self-guarding
     * (__tbReferenceCounterRegistered), but re-inlining identical script
     * text once per block instance would be pure page weight.
     */
    protected function renderReferenceCounter(array $props, string $inner, string $id): string
    {
        $step  = (int) ($props['step'] ?? 1);
        $min   = (int) ($props['min'] ?? 0);
        $max   = (int) ($props['max'] ?? 99);
        $value = (int) ($props['value'] ?? $min);
        $value = max($min, min($max, $value));
        $step  = $step === 0 ? 1 : $step;

        $label = $this->escapeAttr($props['label'] ?? 'Block SDK reference counter');
        $stepAttr = $this->escapeAttr((string) $step);
        $valAttr  = $this->escapeAttr((string) $value);

        $script = '';
        if (!self::$referenceBlockScriptEmitted) {
            self::$referenceBlockScriptEmitted = true;
            $source = @file_get_contents(ThemeRuntimeServiceProvider::referenceBlockScriptPath());
            if (is_string($source) && $source !== '') {
                $script = "<script>{$source}</script>";
            }
        }

        return "<div class=\"tb-ref-counter\" data-step=\"{$stepAttr}\" data-value=\"{$valAttr}\" role=\"group\" aria-label=\"{$label}\""
            . " style=\"display:inline-flex;align-items:center;gap:.5rem;padding:.5rem .75rem;border:1px solid #e5e7eb;border-radius:.5rem;background:#fff;\">"
            . "<button type=\"button\" class=\"tb-ref-counter__decrease\" aria-label=\"کاهش\" style=\"min-width:2rem;height:2rem;border:1px solid #d1d5db;border-radius:.375rem;background:#fff;cursor:pointer;font-size:1.1rem;line-height:1;\">−</button>"
            . "<span class=\"tb-ref-counter__value\" aria-live=\"polite\" style=\"min-width:2.5rem;text-align:center;font-weight:600;font-variant-numeric:tabular-nums;\">{$valAttr}</span>"
            . "<button type=\"button\" class=\"tb-ref-counter__increase\" aria-label=\"افزایش\" style=\"min-width:2rem;height:2rem;border:1px solid #d1d5db;border-radius:.375rem;background:#fff;cursor:pointer;font-size:1.1rem;line-height:1;\">+</button>"
            . "<button type=\"button\" class=\"tb-ref-counter__reset\" style=\"border:1px solid #d1d5db;border-radius:.375rem;background:#fff;cursor:pointer;font-size:.75rem;padding:.25rem .5rem;\">بازنشانی</button>"
            . $script
            . "</div>";
    }

    /**
     * A safe, real fallback for a missing or genuinely broken image URL —
     * never a black block, never a raw broken-image browser icon. Empty
     * `$url` renders the fallback immediately (server-side); a non-empty
     * URL that fails to actually load at runtime is caught client-side via
     * `onerror` (there is no safe, fast way to verify an image URL
     * resolves from inside a server-side render call).
     */
    /**
     * WU-B: `$priority` marks the likely LCP image (a hero slider's first
     * slide) — fetched eagerly at high priority instead of lazily.
     */
    protected function imageWithFallback(string $url, string $alt, string $style = '', string $icon = '', bool $priority = false): string
    {
        // Phase 0.6 (ADR-065): $icon is ready HTML; '' = the SVG image icon.
        if ($icon === '') {
            $icon = $this->iconHtml('image');
        }
        $altAttr = $this->escapeAttr($alt);
        if ($url === '') {
            return "<div class=\"tb-img-fallback\" style=\"display:flex;align-items:center;justify-content:center;background:var(--tb-media-placeholder, linear-gradient(135deg,#eef2ff,#f5f3ff));color:#a5b4fc;font-size:2rem;{$style}\" role=\"img\" aria-label=\"{$altAttr}\">{$icon}</div>";
        }
        $urlAttr = $this->escapeAttr($url);
        $loading = $priority ? 'loading="eager" fetchpriority="high" decoding="async"' : 'loading="lazy"';
        return "<div class=\"tb-img-frame\" style=\"position:relative;overflow:hidden;{$style}\">"
            . "<img src=\"{$urlAttr}\" alt=\"{$altAttr}\" {$loading} style=\"width:100%;height:100%;object-fit:cover;display:block;\" onerror=\"this.style.display='none';this.nextElementSibling.style.display='flex';\">"
            . "<div class=\"tb-img-fallback\" style=\"display:none;position:absolute;inset:0;align-items:center;justify-content:center;background:var(--tb-media-placeholder, linear-gradient(135deg,#eef2ff,#f5f3ff));color:#a5b4fc;font-size:2rem;\" role=\"img\" aria-label=\"{$altAttr}\">{$icon}</div>"
            . "</div>";
    }

    /**
     * Commercial Productization fase-4: the one shared Badge primitive —
     * previously every "badge"-shaped bit of UI (pricing's "محبوب‌ترین",
     * product cards' "جدید"/"حراج") was its own independently hardcoded
     * inline-style span (e.g. a fixed `#ef4444` red regardless of what the
     * badge actually meant), with no token binding, no size scale, and no
     * shared contrast guarantee. Every semantic color routes through
     * ThemeTokenNormalizer's real WCAG-AA `--tb-{variant}-text`/
     * `--tb-on-{variant}` derivation, the same authority every other
     * token-bound color in this file already uses — never a second,
     * independently-drifting color decision.
     */
    protected function badgeHtml(string $label, string $variant = 'neutral', string $size = 'md', string $icon = ''): string
    {
        $variant = in_array($variant, ['success', 'warning', 'error', 'info', 'neutral', 'primary'], true) ? $variant : 'neutral';
        $size    = in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md';
        $labelEsc = $this->escape($this->displayNumber($label));
        if ($labelEsc === '') {
            return '';
        }
        $iconHtml = $icon !== '' ? "<span class=\"tb-badge-icon\" aria-hidden=\"true\">" . $this->escape($icon) . "</span>" : '';

        return "<span class=\"tb-badge tb-badge-{$variant} tb-badge-{$size}\">{$iconHtml}<span class=\"tb-badge-label\">{$labelEsc}</span></span>";
    }

    protected function renderSlider(array $props, string $inner, string $id): string
    {
        $slides = $props['slides'] ?? [];
        if (!is_array($slides)) {
            $slides = [];
        }

        $transitionRaw = $props['transition'] ?? 'slide';
        $transition = in_array($transitionRaw, ['slide', 'fade'], true) ? $transitionRaw : 'slide';
        $boxed      = (bool) ($props['boxed'] ?? false);
        $aspect     = $this->escapeAttr($props['aspect_ratio'] ?? '16/9');
        $overlay    = (bool) ($props['overlay'] ?? true);
        $overlayStyle = $props['overlay_style'] ?? 'gradient';
        $contentAlign = $props['content_align'] ?? ($props['text_align'] ?? 'right');
        if (!in_array($contentAlign, ['right', 'center', 'left'], true)) {
            $contentAlign = 'right';
        }
        $contentWidth = $props['content_width'] ?? 'normal';
        if (!in_array($contentWidth, ['narrow', 'normal', 'wide', 'full'], true)) {
            $contentWidth = 'normal';
        }

        $overlayModifier = '';
        if (!$overlay || $overlayStyle === 'none') {
            $overlayModifier = ' tb-slide-overlay--off';
        } elseif ($overlayStyle === 'dark') {
            $overlayModifier = ' tb-slide-overlay--dark';
        } elseif ($overlayStyle === 'glass') {
            $overlayModifier = ' tb-slide-overlay--glass';
        } elseif ($overlayStyle === 'radial') {
            $overlayModifier = ' tb-slide-overlay--radial';
        }
        $overlayClass = 'tb-slide-overlay' . $overlayModifier;

        $slidesHtml = [];
        $thumbnailUrls = [];
        foreach ($slides as $slide) {
            if (!is_array($slide)) {
                continue;
            }
            $image       = trim($this->mediaSrc($slide['image'] ?? ''));
            $title       = $this->escape($slide['title'] ?? '');
            $highlight   = $this->escape($slide['highlight'] ?? '');
            $subtitle    = $this->escape($slide['subtitle'] ?? '');
            $description = $this->escape($slide['description'] ?? '');
            $badge       = $this->escape($slide['badge'] ?? ($slide['badge_text'] ?? ''));
            $link        = $this->linkHref($slide['link'] ?? ($slide['button_link'] ?? ''), '');
            $ctaText     = $this->escape($slide['cta_text'] ?? ($slide['button_text'] ?? ''));
            $secLink     = $this->linkHref($slide['secondary_link'] ?? ($slide['secondary_url'] ?? ''), '');
            $secCtaText  = $this->escape($slide['secondary_cta_text'] ?? ($slide['secondary_label'] ?? ''));

            $slideAlign  = $slide['align'] ?? 'auto';
            if (!in_array($slideAlign, ['right', 'center', 'left'], true)) {
                $slideAlign = $contentAlign;
            }

            // The visible slide heading already names the same content;
            // treating the background image as decorative avoids announcing
            // that title twice to screen-reader users.
            // The first slide is the likely LCP image of a hero slider (B4).
            $imgHtml = $this->imageWithFallback($image, '', "position:absolute;inset:0;width:100%;height:100%;", '', $slidesHtml === []);

            $titleHtml = '';
            if ($title !== '') {
                if ($highlight !== '') {
                    if (str_contains($title, $highlight)) {
                        $titleHtml = str_replace($highlight, "<span class=\"tb-slide-title-highlight\">{$highlight}</span>", $title);
                    } else {
                        $titleHtml = "{$title} <span class=\"tb-slide-title-highlight\">{$highlight}</span>";
                    }
                } else {
                    $titleHtml = $title;
                }
            } elseif ($highlight !== '') {
                $titleHtml = "<span class=\"tb-slide-title-highlight\">{$highlight}</span>";
            }

            $primaryCtaHtml = ($ctaText !== '' && $link !== '')
                ? "<a href=\"{$link}\" class=\"tb-btn tb-btn-primary tb-slide-cta\">{$ctaText}</a>"
                : '';
            $secondaryCtaHtml = ($secCtaText !== '' && $secLink !== '')
                ? "<a href=\"{$secLink}\" class=\"tb-btn tb-btn-secondary tb-slide-cta-sec\">{$secCtaText}</a>"
                : '';

            $actionsHtml = '';
            if ($primaryCtaHtml !== '' || $secondaryCtaHtml !== '') {
                $actionsHtml = "<div class=\"tb-slide-actions\">{$primaryCtaHtml}{$secondaryCtaHtml}</div>";
            }

            $hasCaption = ($badge !== '' || $titleHtml !== '' || $subtitle !== '' || $description !== '' || $actionsHtml !== '');
            $captionHtml = '';
            if ($hasCaption) {
                $captionAlignClass = 'tb-slide-caption--align-' . $slideAlign;
                $captionWidthClass = 'tb-slide-caption--width-' . $contentWidth;
                $captionGlassClass = ($overlayStyle === 'glass') ? ' tb-slide-caption--glass' : '';

                $captionHtml = "<div class=\"tb-slide-caption {$captionAlignClass} {$captionWidthClass}{$captionGlassClass}\">"
                    . ($badge !== '' ? "<div class=\"tb-slide-badge\"><span class=\"tb-badge\">{$badge}</span></div>" : '')
                    . ($titleHtml !== '' ? "<h2 class=\"tb-slide-title\">{$titleHtml}</h2>" : '')
                    . ($subtitle !== '' ? "<p class=\"tb-slide-subtitle\">{$subtitle}</p>" : '')
                    . ($description !== '' ? "<div class=\"tb-slide-description\">" . nl2br($description) . "</div>" : '')
                    . $actionsHtml
                    . '</div>';
            }

            $slideInner = "<div class=\"tb-slide tb-slide--align-{$slideAlign}\" style=\"aspect-ratio:{$aspect};\">"
                . $imgHtml . "<div class=\"{$overlayClass}\"></div>" . $captionHtml . '</div>';

            $slidesHtml[] = ($link !== '' && $primaryCtaHtml === '' && $secondaryCtaHtml === '')
                ? '<a href="' . $link . '" class="tb-slide-link">' . $slideInner . '</a>'
                : $slideInner;
            if ($image !== '') {
                $thumbnailUrls[] = $image;
            }
        }

        if (empty($slidesHtml)) {
            return '';
        }

        $hideControls = (bool) ($props['hide_controls'] ?? false);
        if (isset($props['show_slider_buttons'])) {
            $hideControls = !(bool) $props['show_slider_buttons'];
        }
        if (isset($props['show_controls'])) {
            $hideControls = !(bool) $props['show_controls'];
        }

        $wrapClass = 'tb-slider' . ($boxed ? ' tb-slider-boxed' : ' tb-slider-full') . ($transition === 'fade' ? ' tb-slider-fade' : '') . ($hideControls ? ' tb-carousel--no-controls' : '');

        $carousel = $this->renderCarousel(
            $slidesHtml,
            $id,
            (bool) ($props['autoplay'] ?? true),
            (int) ($props['interval'] ?? 5000),
            $wrapClass,
            [],
            true,
            $transition === 'fade',
            $hideControls ? false : true,
            $hideControls ? [] : $thumbnailUrls,
            [
                'hide_controls' => $hideControls,
                'show_controls' => !$hideControls,
            ]
        );

        $customCssStyle = Header\HeaderCustomCss::render('tb-' . $id, $props['custom_css'] ?? '');
        $rawDir = $props['direction'] ?? '';
        $dir = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : '';
        $html = $boxed ? "<div class=\"tb-slider-box\">{$carousel}</div>" : $carousel;
        if ($dir !== '' && $html !== '') {
            $html = "<div dir=\"{$dir}\">{$html}</div>";
        }
        return $customCssStyle . $html;
    }

    /**
     * Phase 2j: absorbed the `_style.typography` (color/textAlign)
     * capability from customer-site's BlockRenderer override / HeadingElement
     * (both identical, both now redundant).
     */
    protected function renderHeading(array $props, string $inner, string $id): string
    {
        $level = max(1, min(6, (int) ($props['level'] ?? 2)));
        $text  = $this->escape($props['text'] ?? '');
        $style = $props['_style']['typography'] ?? [];
        $inline = [];
        if (!empty($style['color'])) {
            $inline[] = 'color:' . $this->escapeAttr($style['color']);
        }
        if (!empty($style['textAlign']) && in_array($style['textAlign'], ['left', 'right', 'center'], true)) {
            $inline[] = 'text-align:' . $this->escapeAttr($style['textAlign']);
        }
        // display:block;width:100% — preserved from the Element SDK's
        // HeadingElement (a real defensive rule for headings nested inside
        // a flex layout, e.g. .tb-column, where they'd otherwise shrink to
        // content width); harmless for a normal block-level heading.
        $inline[] = 'display:block';
        $inline[] = 'width:100%';
        $styleAttr = ' style="' . implode(';', $inline) . '"';
        $ea    = $this->editableAttr('text', 'text');
        return "<h{$level} id=\"tb-{$id}\" class=\"tb-heading\"{$styleAttr}{$ea}>{$text}</h{$level}>";
    }

    /**
     * Phase 2j: absorbed the `_style.typography` capability (see
     * renderHeading()) — kept the canonical "prose" class this time (the
     * customer-site override had silently dropped it) and only adds the
     * inner wrapper div when an inline style actually needs to attach to
     * the text itself, instead of unconditionally restructuring the markup.
     */
    protected function renderText(array $props, string $inner, string $id): string
    {
        $content = $this->sanitizeHtml($props['content'] ?? '');
        $style = $props['_style']['typography'] ?? [];
        $wrapperStyles = [];
        $innerStyles = [];
        if (!empty($style['color'])) {
            $wrapperStyles[] = 'color:' . $this->escapeAttr($style['color']);
        }
        if (!empty($style['textAlign']) && in_array($style['textAlign'], ['left', 'right', 'center'], true)) {
            $wrapperStyles[] = 'text-align:' . $this->escapeAttr($style['textAlign']);
            $innerStyles[] = 'text-align:' . $this->escapeAttr($style['textAlign']);
        }
        $wrapperAttr = $wrapperStyles ? ' style="' . implode(';', $wrapperStyles) . '"' : '';
        $ea = $this->editableAttr('content', 'html');
        if (empty($innerStyles)) {
            return "<div id=\"tb-{$id}\" class=\"tb-text prose\"{$wrapperAttr}{$ea}>{$content}</div>";
        }
        $innerAttr = ' style="' . implode(';', $innerStyles) . '"';
        return "<div id=\"tb-{$id}\" class=\"tb-text prose\"{$wrapperAttr}><div{$innerAttr}{$ea}>{$content}</div></div>";
    }

    // ─── Phase 3A basic commercial foundation renderers ────────────────
    // Conventions match the canonical set: tb-* contract classes, escape/
    // escapeAttr/escapeUrl/sanitizeHtml, editableAttr() inline edit hook,
    // logical (start/end) alignment that the contract CSS resolves per
    // document direction — no physical left/right persisted.

    protected function renderSpacer(array $props, string $inner, string $id): string
    {
        $h = max(0, min(600, (int) ($props['height'] ?? 48)));
        return "<div id=\"tb-{$id}\" class=\"tb-spacer\" style=\"height:{$h}px\" aria-hidden=\"true\"></div>";
    }

    protected function renderRichText(array $props, string $inner, string $id): string
    {
        $content = $this->sanitizeHtml($props['content'] ?? '');
        $ea = $this->editableAttr('content', 'html');
        return "<div id=\"tb-{$id}\" class=\"tb-rich-text prose\"{$ea}>{$content}</div>";
    }

    protected function renderIconBox(array $props, string $inner, string $id): string
    {
        $svgSnapshot = trim($this->stringify($props['svg_snapshot'] ?? ''));
        $icon = $svgSnapshot !== ''
            ? $this->isolateAndSanitizeSvg($svgSnapshot, $id . '-icon')
            : '';
        if ($icon === '') {
            $icon = $this->iconHtml($props['icon'] ?? '');
        }
        $title = $this->escape($props['title'] ?? '');
        $text = $this->escape($props['text'] ?? '');
        $url = $this->linkHref($props['link'] ?? '', '');
        $alignMap = ['start' => 'tb-align-start', 'center' => 'tb-align-center', 'end' => 'tb-align-end'];
        $align = $alignMap[$props['align'] ?? 'start'] ?? 'tb-align-start';
        $styleMap = ['plain' => 'tb-icon-box-plain', 'card' => 'tb-icon-box-card', 'outline' => 'tb-icon-box-outline', 'solid' => 'tb-icon-box-solid'];
        $style = $styleMap[$props['style'] ?? 'card'] ?? 'tb-icon-box-card';
        $anim = trim($this->stringify($props['icon_animation'] ?? 'none'));
        $animClass = in_array($anim, ['rotate_pop', 'pulse', 'float', 'bounce', 'spin'], true) ? " tb-logo-anim--{$anim}" : '';
        $titleHtml = $title !== '' ? "<h3 class=\"tb-icon-box-title\">{$title}</h3>" : '';
        $textHtml = $text !== '' ? "<p class=\"tb-icon-box-text\">{$text}</p>" : '';
        $iconHtml = $icon !== '' ? "<span class=\"tb-icon-box-icon{$animClass}\" aria-hidden=\"true\">{$icon}</span>" : '';
        $body = "{$iconHtml}{$titleHtml}{$textHtml}";
        if ($url !== '') {
            return "<a id=\"tb-{$id}\" href=\"{$url}\" class=\"tb-icon-box {$align} {$style}\">{$body}</a>";
        }
        return "<div id=\"tb-{$id}\" class=\"tb-icon-box {$align} {$style}\">{$body}</div>";
    }

    protected function renderImageBox(array $props, string $inner, string $id): string
    {
        $url = $this->escapeUrl($this->mediaSrc($props['url'] ?? ''), '');
        $title = $this->escape($props['title'] ?? '');
        $text = $this->escape($props['text'] ?? '');
        $link = $this->linkHref($props['link'] ?? '', '');
        $ratioMap = ['16/9' => 'tb-ratio-16-9', '4/3' => 'tb-ratio-4-3', '1/1' => 'tb-ratio-1-1'];
        $ratio = $ratioMap[$props['ratio'] ?? '4/3'] ?? 'tb-ratio-4-3';
        $align = ($props['align'] ?? 'start') === 'center' ? 'tb-align-center' : 'tb-align-start';
        $style = ($props['style'] ?? 'card') === 'plain' ? 'tb-image-box-plain' : 'tb-image-box-card';
        $img = $url !== ''
            ? "<img src=\"{$url}\" alt=\"{$this->escapeAttr($title)}\" loading=\"lazy\" class=\"tb-img\">"
            : '<span class="tb-image-box-placeholder">تصویر انتخاب نشده</span>';
        $imgHtml = "<div class=\"tb-image-box-media {$ratio}\">{$img}</div>";
        $titleHtml = $title !== '' ? "<h3 class=\"tb-image-box-title\">{$title}</h3>" : '';
        $textHtml = $text !== '' ? "<p class=\"tb-image-box-text\">{$text}</p>" : '';
        $body = "{$imgHtml}<div class=\"tb-image-box-body\">{$titleHtml}{$textHtml}</div>";
        if ($link !== '') {
            return "<a id=\"tb-{$id}\" href=\"{$link}\" class=\"tb-image-box {$align} {$style}\">{$body}</a>";
        }
        return "<div id=\"tb-{$id}\" class=\"tb-image-box {$align} {$style}\">{$body}</div>";
    }

    protected function renderBadge(array $props, string $inner, string $id): string
    {
        $text = $this->escape($props['text'] ?? '');
        $rawStyle = $props['style'] ?? 'primary';
        $style = in_array($rawStyle, ['primary', 'secondary', 'accent', 'outline'], true) ? $rawStyle : 'primary';
        return "<span id=\"tb-{$id}\" class=\"tb-badge tb-badge-{$style}\">{$text}</span>";
    }

    // ─── Phase 3B — professional Persian hero family renderers ──────────
    // Additive only: containers receive $inner automatically through
    // isStructuralContainer() → BlockRegistry::isContainerType() — zero
    // changes to renderBlock() dispatch. Every enum value is allowlisted
    // BEFORE interpolation (defense in depth alongside escapeAttr — same
    // discipline as renderButton()'s style fix). All geometry is logical
    // (block/inline; text-align start/end resolves per document direction
    // natively) — no dir attribute, no RTL/LTR branching here; direction
    // projection stays with DirectionProjector + live-preview (3A fix).

    protected function renderHeroSection(array $props, string $inner, string $id): string
    {
        $bgType = in_array($props['background_type'] ?? '', ['color', 'gradient', 'image'], true)
            ? $props['background_type'] : 'gradient';
        // Logical alignment (start/center/end) — direction-resolved by CSS.
        $align = in_array($props['text_align'] ?? '', ['start', 'center', 'end'], true)
            ? $props['text_align'] : 'start';
        $vAlignMap = ['start' => 'tb-hero-vstart', 'center' => 'tb-hero-vcenter', 'end' => 'tb-hero-vend'];
        $vAlign = $vAlignMap[$props['v_align'] ?? 'center'] ?? 'tb-hero-vcenter';
        $widthMap = ['narrow' => 'tb-hero-w-narrow', 'normal' => 'tb-hero-w-normal', 'wide' => 'tb-hero-w-wide', 'full' => 'tb-hero-w-full'];
        $width = $widthMap[$props['content_width'] ?? 'normal'] ?? 'tb-hero-w-normal';

        $style = sprintf(
            'min-height:%dpx;padding-block:%dpx;',
            max(0, min(1200, (int) ($props['min_height'] ?? 520))),
            max(0, min(240, (int) ($props['padding_v'] ?? 96)))
        );
        if ($bgType === 'color') {
            $style .= 'background-color:' . $this->escapeAttr($this->cssColor($props['bg_color'] ?? null, 'var(--tb-primary, #4f46e5)')) . ';';
        } elseif ($bgType === 'gradient') {
            $style .= sprintf(
                'background-image:linear-gradient(115deg,%s,%s);',
                $this->escapeAttr($this->cssColor($props['gradient_from'] ?? null, 'var(--tb-primary, #4f46e5)')),
                $this->escapeAttr($this->cssColor($props['gradient_to'] ?? null, 'var(--tb-secondary, #7c3aed)'))
            );
        } elseif ($bgType === 'image' && $this->mediaSrc($props['bg_image'] ?? '') !== '') {
            // Same inline background pattern renderSection()/renderHero()
            // already use for background_image.
            $style .= 'background-image:url(' . $this->escapeAttr($props['bg_image']) . ');background-size:cover;background-position:center;';
        }
        // Image scrim: fixed dark color, author controls ONLY the opacity —
        // contrast can never be broken by a bad color choice.
        $overlay = '';
        if ($bgType === 'image') {
            $opacity = max(0, min(90, (int) ($props['overlay_opacity'] ?? 40))) / 100;
            $overlay = '<div class="tb-hero-overlay" style="opacity:' . $opacity . '" aria-hidden="true"></div>';
        }

        return "<section id=\"tb-{$id}\" class=\"tb-hero-section tb-hero-align-{$align} {$vAlign} {$width}\" style=\"{$style}\">"
            . $overlay
            . '<div class="tb-hero-frame">' . $inner . '</div>'
            . '</section>';
    }

    protected function renderHeroContainer(array $props, string $inner, string $id): string
    {
        $maxWidth = max(0, min(1600, (int) ($props['max_width'] ?? 1200)));
        $gap = max(0, min(96, (int) ($props['gap'] ?? 32)));
        $style = ($maxWidth > 0 ? "max-width:{$maxWidth}px;" : 'max-width:none;')
            . "padding-inline:24px;gap:{$gap}px;";
        return "<div id=\"tb-{$id}\" class=\"tb-hero-container\" style=\"{$style}\">{$inner}</div>";
    }

    protected function renderHeroContentWrapper(array $props, string $inner, string $id): string
    {
        $gap = max(0, min(64, (int) ($props['gap'] ?? 20)));
        $maxWidth = max(0, min(900, (int) ($props['max_width'] ?? 640)));
        $titleSize = max(1.5, min(6, (float) ($props['title_size'] ?? 3.25)));
        // Title size/color ride CSS custom properties scoped to this
        // subtree — heading/text children remain untouched primitives.
        $style = "gap:{$gap}px;max-width:{$maxWidth}px;"
            . '--tb-hero-title-size:' . $titleSize . 'rem;'
            . '--tb-hero-title-color:' . $this->escapeAttr($this->cssColor($props['title_color'] ?? null, 'var(--tb-on-primary, #ffffff)')) . ';';
        return "<div id=\"tb-{$id}\" class=\"tb-hero-content\" style=\"{$style}\">{$inner}</div>";
    }

    protected function renderHeroActions(array $props, string $inner, string $id): string
    {
        $gap = max(0, min(48, (int) ($props['gap'] ?? 16)));
        $radius = max(0, min(32, (int) ($props['radius'] ?? 12)));
        $align = in_array($requestedAlign = $props['align'] ?? '', ['start', 'center', 'end'], true)
            ? $requestedAlign : 'start';
        // Radius is scoped via --tb-hero-btn-radius; the canonical .tb-btn
        // primitive is untouched outside this subtree.
        $style = "gap:{$gap}px;--tb-hero-btn-radius:{$radius}px;";
        return "<div id=\"tb-{$id}\" class=\"tb-hero-actions tb-hero-actions-{$align}\" style=\"{$style}\">{$inner}</div>";
    }

    protected function renderList(array $props, string $inner, string $id): string
    {
        $items = $props['items'] ?? [];
        if (!is_array($items)) {
            $items = [];
        }
        $rawStyle = $props['style'] ?? 'disc';
        $style = in_array($rawStyle, ['disc', 'ordered', 'check', 'plain'], true) ? $rawStyle : 'disc';
        $lis = '';
        $i = 0;
        foreach ($items as $item) {
            $text = is_array($item) ? ($item['text'] ?? '') : (string) $item;
            $text = $this->escape($text);
            if (trim($text) === '') {
                continue;
            }
            $ea = $this->editableAttr("items.{$i}.text", 'text');
            $lis .= "<li{$ea}>{$text}</li>";
            $i++;
        }
        if ($lis === '') {
            $lis = '<li></li>';
        }
        if ($style === 'ordered') {
            return "<ol id=\"tb-{$id}\" class=\"tb-list tb-list-ordered\">{$lis}</ol>";
        }
        $cls = $style === 'check' ? ' tb-list-check' : ($style === 'plain' ? ' tb-list-plain' : '');
        return "<ul id=\"tb-{$id}\" class=\"tb-list{$cls}\">{$lis}</ul>";
    }

    protected function renderImage(array $props, string $inner, string $id): string
    {
        $url     = $this->escapeUrl($this->mediaSrc($props['url'] ?? ''), '');
        $alt     = $this->escapeAttr($props['alt'] ?? '');
        $caption = $this->escape($props['caption'] ?? '');
        if ($url === '') {
            return "<figure id=\"tb-{$id}\" class=\"tb-image tb-image-placeholder\"><span>تصویر انتخاب نشده</span></figure>";
        }
        // Builder integrity audit (2026-09-11): align is a real, long-
        // declared schema field this method never consumed — the
        // .tb-img-center/.tb-img-right classes it needs already existed in
        // the shared CSS contract (theme-runtime-contract.css) with no
        // renderer ever emitting them.
        $align = $props['align'] ?? 'center';
        $alignClass = $align === 'right' ? ' tb-img-right' : ($align === 'left' ? '' : ' tb-img-center');
        $img   = "<img src=\"{$url}\" alt=\"{$alt}\" loading=\"lazy\" class=\"tb-img{$alignClass}\">";
        $eaCap = $this->editableAttr('caption', 'text');
        $cap   = $caption ? "<figcaption class=\"tb-image-caption\"{$eaCap}>{$caption}</figcaption>" : '';
        return "<figure id=\"tb-{$id}\" class=\"tb-image\">{$img}{$cap}</figure>";
    }

    protected function renderButton(array $props, string $inner, string $id): string
    {
        $text  = $this->escape($props['text'] ?? '');
        $url   = $this->linkHref($props['url'] ?? '', '#');
        // Phase 2j: was interpolated into a class attribute with no
        // validation/escaping at all — an arbitrary prop value could break
        // out of the attribute. Element SDK's ButtonElement already
        // allowlisted this; canonical did not.
        $rawStyle = $props['style'] ?? 'primary';
        $style = in_array($rawStyle, ['primary', 'secondary'], true) ? $rawStyle : 'primary';
        $ea    = $this->editableAttr('text', 'text');

        $styleMode = trim((string) ($props['style_mode'] ?? 'inherit'));
        $presetSlug = trim((string) ($props['preset_slug'] ?? ''));
        $packSlug = trim((string) ($props['pack_slug'] ?? ''));
        $assetVersion = trim((string) ($props['asset_version'] ?? ''));

        // Zero-diff baseline: inherit mode (default) renders standard button classes
        // which seamlessly inherit global theme preset tokens (--tb-btn-global-*) without breaking layout.
        if ($styleMode !== 'custom' || $presetSlug === '') {
            $versionAttr = $assetVersion !== '' ? ' data-asset-version="' . $this->escapeAttr($assetVersion) . '"' : '';
            return "<a id=\"tb-{$id}\" href=\"{$url}\" class=\"tb-btn tb-btn-{$style}\"{$ea}{$versionAttr}>{$text}</a>";
        }

        // Granular Widget-Level Custom Override:
        $safePreset = preg_replace('/[^a-zA-Z0-9_-]/', '', $presetSlug);
        $safePack = preg_replace('/[^a-zA-Z0-9_-]/', '', $packSlug);
        $safeVersion = preg_replace('/[^a-zA-Z0-9._-]/', '', $assetVersion);

        $customClasses = 'tb-btn tb-btn-' . $style . ' tb-btn--custom tb-btn--preset-' . $safePreset;
        if ($safePack !== '') {
            $customClasses .= ' tb-btn-pack-' . $safePack;
        }

        $dataAttrs = ' data-style-mode="custom" data-preset="' . $this->escapeAttr($safePreset) . '"';
        if ($safePack !== '') {
            $dataAttrs .= ' data-pack="' . $this->escapeAttr($safePack) . '"';
        }
        if ($safeVersion !== '') {
            $dataAttrs .= ' data-asset-version="' . $this->escapeAttr($safeVersion) . '"';
        }

        // Scoped inline style overrides from preset_snapshot if provided
        $inlineStyle = '';
        $snapshot = $props['preset_snapshot'] ?? null;
        if (is_array($snapshot) && !empty($snapshot['tokens']) && is_array($snapshot['tokens'])) {
            $declarations = [];
            foreach ($snapshot['tokens'] as $k => $v) {
                if (is_scalar($v)) {
                    $sanitizedK = preg_replace('/[^a-z0-9_-]/i', '', (string) $k);
                    $declarations[] = '--tb-btn-custom-' . $sanitizedK . ':' . $this->escapeAttr((string) $v);
                }
            }
            if (!empty($declarations)) {
                $inlineStyle = ' style="' . implode(';', $declarations) . ';"';
            }
        }

        return "<a id=\"tb-{$id}\" href=\"{$url}\" class=\"{$customClasses}\"{$inlineStyle}{$ea}{$dataAttrs}>{$text}</a>";
    }

    protected function renderButtonList(array $props, string $inner, string $id): string
    {
        $items = is_array($props['items'] ?? null) ? $props['items'] : [];
        $layout = in_array($props['layout'] ?? 'row', ['row', 'column', 'wrap'], true) ? $props['layout'] : 'row';
        $alignMap = ['start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end'];
        $alignKey = in_array($props['align'] ?? 'start', ['start', 'center', 'end'], true) ? $props['align'] : 'start';
        $justify = $alignMap[$alignKey];
        $gapRaw = trim($this->stringify($props['gap'] ?? '12px'));
        $gap = preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|%)$/', $gapRaw) === 1 ? $gapRaw : '12px';
        $rawDir = $props['direction'] ?? 'rtl';
        $dir = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : 'rtl';
        $transMs = max(0, min(2000, (int) ($props['transition_duration'] ?? 200)));

        $customCss = Header\HeaderCustomCss::render('tb-' . $id, $props['custom_css'] ?? '');
        $extraCss = '';
        $btnsHtml = '';
        foreach ($items as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $text = $this->escape($item['text'] ?? '');
            $url = $this->linkHref($item['url'] ?? '#', '#');
            $style = in_array($item['style'] ?? 'primary', ['primary', 'secondary', 'outline', 'ghost'], true)
                ? $item['style'] : 'primary';
            $svgSnapshot = trim($this->stringify($item['svg_snapshot'] ?? ''));
            $iconHtml = $svgSnapshot !== ''
                ? $this->isolateAndSanitizeSvg($svgSnapshot, $id . '-btn-' . $idx)
                : '';
            if ($iconHtml === '' && trim($this->stringify($item['icon'] ?? '')) !== '') {
                $iconHtml = $this->iconHtml($item['icon']);
            }
            if ($text === '' && $iconHtml === '') {
                continue;
            }

            $btnStyles = ["display:inline-flex", "align-items:center", "gap:0.5rem", "transition:all {$transMs}ms ease"];
            $bg = $this->cssColor($item['bg_color'] ?? null, '');
            $fg = $this->cssColor($item['text_color'] ?? null, '');
            $border = $this->cssColor($item['border_color'] ?? null, '');
            $radius = trim($this->stringify($item['border_radius'] ?? ''));
            if ($bg !== '') {
                $btnStyles[] = 'background:' . $this->escapeAttr($bg);
            }
            if ($fg !== '') {
                $btnStyles[] = 'color:' . $this->escapeAttr($fg);
            }
            if ($border !== '') {
                $btnStyles[] = 'border:1px solid ' . $this->escapeAttr($border);
            }
            if ($radius !== '' && preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|%)$/', $radius) === 1) {
                $btnStyles[] = 'border-radius:' . $this->escapeAttr($radius);
            }

            $hoverBg = $this->cssColor($item['hover_bg_color'] ?? null, '');
            $hoverFg = $this->cssColor($item['hover_text_color'] ?? null, '');
            $itemClass = 'tb-btn tb-btn-' . $style . ' tb-button-list-item tb-button-list-item--' . $idx;
            if ($hoverBg !== '' || $hoverFg !== '') {
                $decl = ($hoverBg !== '' ? 'background:' . $this->escapeAttr($hoverBg) . ';' : '')
                    . ($hoverFg !== '' ? 'color:' . $this->escapeAttr($hoverFg) . ';' : '');
                $extraCss .= "#tb-{$id} .tb-button-list-item--{$idx}:hover{{$decl}}";
            }

            $iconWrap = $iconHtml !== '' ? '<span class="tb-button-list-icon" aria-hidden="true">' . $iconHtml . '</span>' : '';
            $labelWrap = $text !== '' ? '<span>' . $text . '</span>' : '';
            $btnsHtml .= '<a href="' . $url . '" class="' . $itemClass . '" style="' . implode(';', $btnStyles) . '">' . $iconWrap . $labelWrap . '</a>';
        }

        if ($extraCss !== '') {
            $customCss .= '<style>' . $extraCss . '</style>';
        }
        $flexDir = $layout === 'column' ? 'column' : 'row';
        $flexWrap = $layout === 'row' ? 'nowrap' : 'wrap';
        $wrapStyle = "display:flex;flex-direction:{$flexDir};flex-wrap:{$flexWrap};gap:{$gap};justify-content:{$justify};align-items:center;";
        return $customCss . "<div id=\"tb-{$id}\" class=\"tb-button-list tb-button-list--{$layout} tb-align-{$alignKey}\" dir=\"{$dir}\" style=\"{$wrapStyle}\">{$btnsHtml}</div>";
    }

    protected function renderIconList(array $props, string $inner, string $id): string
    {
        $items = is_array($props['items'] ?? null) ? $props['items'] : [];
        $layout = in_array($props['layout'] ?? 'vertical', ['vertical', 'horizontal', 'grid'], true)
            ? $props['layout'] : 'vertical';
        $cols = max(1, min(6, (int) ($props['columns'] ?? 3)));
        $gapRaw = trim($this->stringify($props['gap'] ?? '12px'));
        $gap = preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|%)$/', $gapRaw) === 1 ? $gapRaw : '12px';
        $iconSizeRaw = trim($this->stringify($props['icon_size'] ?? '20px'));
        $iconSize = preg_match('/^\d+(?:\.\d+)?(?:px|rem|em)$/', $iconSizeRaw) === 1 ? $iconSizeRaw : '20px';
        $iconRadiusRaw = trim($this->stringify($props['icon_radius'] ?? '8px'));
        $iconRadius = preg_match('/^\d+(?:\.\d+)?(?:px|rem|em|%)$/', $iconRadiusRaw) === 1 ? $iconRadiusRaw : '8px';
        $rawDir = $props['direction'] ?? 'rtl';
        $dir = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : 'rtl';

        $customCss = Header\HeaderCustomCss::render('tb-' . $id, $props['custom_css'] ?? '');
        $itemsHtml = '';
        foreach ($items as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = $this->escape($item['label'] ?? ($item['text'] ?? ''));
            $desc = $this->escape($item['description'] ?? '');
            $url = $this->linkHref($item['url'] ?? '', '');
            $svgSnapshot = trim($this->stringify($item['svg_snapshot'] ?? ''));
            $iconHtml = $svgSnapshot !== ''
                ? $this->isolateAndSanitizeSvg($svgSnapshot, $id . '-ico-' . $idx)
                : '';
            if ($iconHtml === '' && trim($this->stringify($item['icon'] ?? '')) !== '') {
                $iconHtml = $this->iconHtml($item['icon']);
            }
            if ($label === '' && $iconHtml === '') {
                continue;
            }
            $icoFg = $this->cssColor($item['icon_color'] ?? null, '');
            $icoBg = $this->cssColor($item['icon_bg_color'] ?? null, '');
            $txtFg = $this->cssColor($item['text_color'] ?? null, '');
            $badgeStyle = "display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;width:calc({$iconSize} + 12px);height:calc({$iconSize} + 12px);border-radius:{$iconRadius};";
            if ($icoFg !== '') {
                $badgeStyle .= 'color:' . $this->escapeAttr($icoFg) . ';';
            }
            if ($icoBg !== '') {
                $badgeStyle .= 'background:' . $this->escapeAttr($icoBg) . ';';
            }
            $icoEl = $iconHtml !== '' ? "<span class=\"tb-icon-list-badge\" style=\"{$badgeStyle}\" aria-hidden=\"true\">{$iconHtml}</span>" : '';
            $textStyle = $txtFg !== '' ? ' style="color:' . $this->escapeAttr($txtFg) . '"' : '';
            $body = $icoEl . "<span class=\"tb-icon-list-body\"{$textStyle}><span class=\"tb-icon-list-label\">{$label}</span>"
                . ($desc !== '' ? "<span class=\"tb-icon-list-desc\">{$desc}</span>" : '')
                . '</span>';
            $itemContent = $url !== ''
                ? "<a href=\"{$url}\" class=\"tb-icon-list-link\" style=\"display:inline-flex;align-items:center;gap:0.625rem;text-decoration:none;color:inherit;\">{$body}</a>"
                : "<span class=\"tb-icon-list-row\" style=\"display:inline-flex;align-items:center;gap:0.625rem;\">{$body}</span>";
            $itemsHtml .= "<li class=\"tb-icon-list-item tb-icon-list-item--{$idx}\">{$itemContent}</li>";
        }

        $containerStyle = match ($layout) {
            'grid' => "list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat({$cols},minmax(0,1fr));gap:{$gap};",
            'horizontal' => "list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;align-items:center;gap:{$gap};",
            default => "list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:{$gap};",
        };
        return $customCss . "<ul id=\"tb-{$id}\" class=\"tb-icon-list tb-icon-list--{$layout}\" dir=\"{$dir}\" style=\"{$containerStyle}\">{$itemsHtml}</ul>";
    }

    protected function renderDivider(array $props, string $inner, string $id): string
    {
        return "<hr id=\"tb-{$id}\" class=\"tb-divider\">";
    }

    // Phase 2e (ADR-026): renamed from renderNav_menu — Str::studly('nav_menu')
    // produces 'NavMenu', not 'Nav_menu', so the underscore-retaining name
    // was never actually reachable by renderBlock()'s dispatch; every
    // nav_menu block silently fell through to renderFallback() until this
    // fix (caught by the new Builder↔Registry↔Renderer contract test).
    protected function renderNavMenu(array $props, string $inner, string $id): string
    {
        // Phase 0.2c: allowlisted — the raw value was interpolated into
        // the class attribute unescaped.
        $location = ($props['location'] ?? 'header') === 'footer' ? 'footer' : 'header';
        $menuHtml = $this->context['menu_html'] ?? '';
        return "<nav id=\"tb-{$id}\" class=\"tb-nav tb-nav-{$location}\" aria-label=\"منوی اصلی\">{$menuHtml}</nav>";
    }

    // Phase 2e (ADR-026): renamed from renderSocial_icons — same dispatch
    // mismatch as renderNavMenu above.
    /**
     * Phase 2i: absorbed customer-site's richer (previously dead, due to an
     * unreachable `renderSocial_icons` naming bug) implementation — a
     * `context['social_links']` fallback for host-injected link lists, and
     * `target="_blank" rel="noopener noreferrer"` on outbound links.
     */
    protected function renderSocialIcons(array $props, string $inner, string $id): string
    {
        $links = $props['links'] ?? [];
        if (empty($links) && !empty($this->context['social_links'])) {
            $links = $this->context['social_links'];
        }
        if (isset($props['style'])) {
            return $this->renderStyledSocialIcons(is_array($links) ? $links : [], (string) $props['style'], $id);
        }
        $items = [];
        foreach ($links as $link) {
            $url = $this->linkHref(is_array($link) ? ($link['url'] ?? '') : $link, '#');
            $label = $this->escape(is_array($link) ? ($link['label'] ?? '') : '');
            $items[] = "<a href=\"{$url}\" class=\"tb-social-link\" target=\"_blank\" rel=\"noopener noreferrer\" aria-label=\"{$label}\">{$label}</a>";
        }
        return "<div id=\"tb-{$id}\" class=\"tb-social-icons\">" . implode('', $items) . "</div>";
    }

    /**
     * Phase 0.2c: the `style` variants promoted from customer-site, with
     * its markup unchanged — `icons` shows each label's first letter,
     * `buttons` renders secondary buttons, `text` full labels. Unauthored
     * `style` keeps the original markup above.
     */
    protected function renderStyledSocialIcons(array $links, string $style, string $id): string
    {
        $style = in_array($style, ['buttons', 'text'], true) ? $style : 'icons';
        $items = [];
        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }
            $url   = $this->linkHref($link['url'] ?? '#', '#');
            $label = $this->escape($link['label'] ?? '');
            $shown = $style === 'icons' ? mb_substr($label, 0, 1) : $label;
            $cls = $style === 'buttons' ? 'tb-btn tb-btn-secondary' : 'tb-social-link';
            $items[] = "<a href=\"{$url}\" target=\"_blank\" rel=\"noopener noreferrer\" class=\"{$cls}\" aria-label=\"{$label}\">{$shown}</a>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-social-icons tb-social-icons-{$style}\" style=\"display:flex;gap:0.5rem;flex-wrap:wrap;\">" . implode('', $items) . "</div>";
    }

    /** Theme colour tokens with a `.tb-bg-*` rule in the shared CSS contracts. */
    private const CTA_BACKGROUND_TOKENS = ['primary', 'secondary', 'surface', 'background', 'text', 'dark', 'light', 'gray'];

    /**
     * The background contract shared by renderCta() and renderHero()
     * (Phase 0.2c, extended in 0.5): a theme token keeps its `tb-bg-*`
     * class; a valid CSS colour — hex, rgba(), or a var(--tb-…) the colour
     * control stores — is applied inline with a readable text colour when
     * one can be computed; anything else falls back to the primary token.
     *
     * @return array{0: string, 1: string} [class, inline style ('' for none)]
     */
    protected function themeBackground(mixed $value): array
    {
        $bg = trim($this->stringify($value));
        if (in_array($bg, self::CTA_BACKGROUND_TOKENS, true)) {
            return ["tb-bg-{$bg}", ''];
        }
        $color = $this->cssColor($bg, '');
        if ($color === '') {
            return ['tb-bg-primary', ''];
        }
        $text = $this->readableTextColorOn($color);
        return ['tb-bg-custom', 'background:' . $this->escapeAttr($color) . ($text ? ';color:' . $text : '')];
    }

    protected function renderCta(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $btnText  = $this->escape($props['button_text'] ?? '');
        $btnUrl   = $this->linkHref($props['button_url'] ?? '', '#');
        // Phase 0.2c: `background` was interpolated into the class
        // attribute unescaped, and a CSS colour (what customer-site's colour
        // control stores) became a class with no rule, so the chosen colour
        // never showed. See themeBackground().
        [$bgClass, $bgStyle] = $this->themeBackground($props['background'] ?? 'primary');
        $styleAttr = $bgStyle !== '' ? ' style="' . $bgStyle . '"' : '';
        $eaTitle  = $this->editableAttr('title', 'text');
        $eaSub    = $this->editableAttr('subtitle', 'text');
        $eaBtn    = $this->editableAttr('button_text', 'text');
        $btn = $btnText ? "<a href=\"{$btnUrl}\" class=\"tb-btn tb-btn-primary\"{$eaBtn}>{$btnText}</a>" : '';
        return "<section id=\"tb-{$id}\" class=\"tb-cta {$bgClass}\"{$styleAttr}><h2 class=\"tb-cta-title\"{$eaTitle}>{$title}</h2><p class=\"tb-cta-subtitle\"{$eaSub}>{$subtitle}</p>{$btn}</section>";
    }

    /**
     * BLD-04 (Full Product Commercial Audit, TASK 1/3): `icon` (name, size)
     * was registered with no renderer anywhere — always empty. `name`
     * follows this codebase's own existing convention for icon-shaped
     * fields elsewhere (e.g. `features_grid`/`services_cards` item icons,
     * all authored as a literal emoji character, never an icon-font
     * class name) — rendering it as literal text content is therefore the
     * correct match for how every other icon field in this Builder is
     * already authored, not a shortcut.
     */
    protected function renderIcon(array $props, string $inner, string $id): string
    {
        $name = trim((string) ($props['name'] ?? ''));
        $sizeMap = ['small' => '1.25rem', 'medium' => '2rem', 'large' => '3rem'];
        $rawSize = (string) ($props['size'] ?? 'medium');
        $size = $sizeMap[$rawSize] ?? (preg_match('/^[\d.]+(px|rem|em)$/', $rawSize) ? $rawSize : $sizeMap['medium']);
        $safeSize = $this->escapeAttr($size);

        $iconSlug = trim((string) ($props['icon_slug'] ?? ''));
        $packSlug = trim((string) ($props['pack_slug'] ?? ''));
        $version = trim((string) ($props['asset_version'] ?? ''));
        $svgSnapshot = trim((string) ($props['svg_snapshot'] ?? ''));

        // Case 1: Custom Icon Pack selection on this specific widget (Individual Override)
        if ($iconSlug !== '') {
            $safeIconSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', $iconSlug);
            $safePackSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', $packSlug);
            $safeVersion = preg_replace('/[^a-zA-Z0-9._-]/', '', $version);

            $customClasses = 'tb-icon tb-icon--custom';
            if ($safePackSlug !== '') {
                $customClasses .= ' tb-icon-pack-' . $safePackSlug;
            }
            if ($safeIconSlug !== '') {
                $customClasses .= ' tb-icon--' . $safeIconSlug;
            }

            $dataAttrs = ' data-icon="' . $this->escapeAttr($safeIconSlug) . '"';
            if ($safePackSlug !== '') {
                $dataAttrs .= ' data-pack="' . $this->escapeAttr($safePackSlug) . '"';
            }
            if ($safeVersion !== '') {
                $dataAttrs .= ' data-asset-version="' . $this->escapeAttr($safeVersion) . '"';
            }

            // Attempt to isolate and sanitize SVG snapshot
            $customSvg = '';
            if ($svgSnapshot !== '') {
                $customSvg = $this->isolateAndSanitizeSvg($svgSnapshot, $id, $safeIconSlug);
            }

            // Safe fallback if svg_snapshot is missing or malformed:
            if ($customSvg === '') {
                if ($name !== '' && IconLibrary::has($name)) {
                    $customSvg = IconLibrary::svg($name, IconLibrary::label($name));
                } else {
                    $customSvg = IconLibrary::svg('star', 'ستاره');
                }
            }

            return "<span id=\"tb-{$id}\" class=\"{$customClasses}\" style=\"display:inline-block;font-size:{$safeSize};line-height:1;\"{$dataAttrs}>{$customSvg}</span>";
        }

        // Case 2: Standard Lucide or legacy emoji icon (Untouched backward compatibility)
        if ($name === '') {
            return '';
        }
        $safeName = $this->escape($name);
        $versionAttr = $version !== '' ? ' data-asset-version="' . $this->escapeAttr($version) . '"' : '';

        // Phase 0.6 (ADR-065): a catalog name is an SVG labelled in Persian;
        // a legacy emoji/text keeps its original markup.
        if (IconLibrary::has($name)) {
            $svg = IconLibrary::svg($name, IconLibrary::label($name));
            return "<span id=\"tb-{$id}\" class=\"tb-icon\" style=\"display:inline-block;font-size:{$safeSize};line-height:1;\"{$versionAttr}>{$svg}</span>";
        }
        return "<span id=\"tb-{$id}\" class=\"tb-icon\" style=\"display:inline-block;font-size:{$safeSize};line-height:1;\" role=\"img\" aria-label=\"{$safeName}\"{$versionAttr}>{$safeName}</span>";
    }

    /**
     * Sanitizes and isolates an SVG markup snapshot, namespacing internal IDs
     * (gradients, masks, clips) to prevent collisions across the page.
     */
    protected function isolateAndSanitizeSvg(string $svg, string $blockId, ?string $label = null): string
    {
        if (!str_contains($svg, '<svg') || !str_contains($svg, '</svg>')) {
            return '';
        }

        // Remove dangerous tags and attributes
        $clean = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $svg);
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);

        // Ensure default viewBox if missing
        if (!preg_match('/\bviewBox\s*=/i', $clean)) {
            $clean = preg_replace('/<svg\b/i', '<svg viewBox="0 0 24 24"', $clean, 1);
        }

        // Ensure class="tb-icon-svg" and accessibility attributes
        if (preg_match('/<svg\b([^>]*)>/i', $clean, $m)) {
            $attrs = $m[1];
            if (!preg_match('/\bclass\s*=/i', $attrs)) {
                $attrs .= ' class="tb-icon-svg"';
            } elseif (!str_contains($attrs, 'tb-icon-svg')) {
                $attrs = preg_replace('/class\s*=\s*"([^"]*)"/i', 'class="tb-icon-svg $1"', $attrs);
            }
            if ($label !== null && $label !== '') {
                $attrs .= ' role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            } else {
                $attrs .= ' aria-hidden="true"';
            }
            $clean = preg_replace('/<svg\b[^>]*>/i', '<svg' . $attrs . '>', $clean, 1);
        }

        // Isolate internal element IDs (gradients, clipPath, filters)
        $uniquePrefix = 'tb-ico-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $blockId) . '-';
        if (preg_match_all('/\bid\s*=\s*["\']([^"\']+)["\']/i', $clean, $idMatches)) {
            $ids = array_unique($idMatches[1]);
            foreach ($ids as $originalId) {
                $newId = $uniquePrefix . $originalId;
                $clean = preg_replace('/\bid\s*=\s*(["\'])' . preg_quote($originalId, '/') . '\1/i', 'id="' . $newId . '"', $clean);
                $clean = preg_replace('/url\(\s*(["\']?)#' . preg_quote($originalId, '/') . '\1\s*\)/i', 'url(#' . $newId . ')', $clean);
                $clean = preg_replace('/href\s*=\s*(["\'])#' . preg_quote($originalId, '/') . '\1/i', 'href="#' . $newId . '"', $clean);
            }
        }

        return $clean;
    }

    /**
     * BLD-05 (Full Product Commercial Audit, TASK 1/3): `progress_bar`
     * (value, label) was registered with no renderer anywhere — always
     * empty. Real, accessible progress bar: value is clamped to 0-100 and
     * reflected both visually (track width) and via `aria-valuenow` so the
     * control has genuine behavioral effect, not just a saved number.
     */
    protected function renderProgressBar(array $props, string $inner, string $id): string
    {
        $value = max(0, min(100, (int) ($props['value'] ?? 0)));
        $label = $this->escape($props['label'] ?? '');
        $labelHtml = $label !== '' ? "<div class=\"tb-progress-label\" style=\"display:flex;justify-content:space-between;margin-bottom:0.35rem;font-size:0.85rem;\"><span>{$label}</span><span>{$value}%</span></div>" : '';
        return "<div id=\"tb-{$id}\" class=\"tb-progress-bar\">
            {$labelHtml}
            <div class=\"tb-progress-track\" style=\"background:var(--tb-border, #e5e7eb);border-radius:999px;height:0.6rem;overflow:hidden;\" role=\"progressbar\" aria-valuenow=\"{$value}\" aria-valuemin=\"0\" aria-valuemax=\"100\"" . ($label !== '' ? " aria-label=\"{$label}\"" : '') . ">
                <div class=\"tb-progress-fill\" style=\"background:var(--tb-primary,#4f46e5);height:100%;width:{$value}%;transition:width .3s ease;\"></div>
            </div>
        </div>";
    }

    /**
     * BLD-08 (Full Product Commercial Audit, TASK 1/3): `modal` (trigger_text,
     * blocks) was registered with a real container schema (`is_container`,
     * see BlockRegistry) and no renderer anywhere — always empty. `$inner`
     * (this type's `blocks` rendered through the standard container path,
     * per isStructuralContainer()) becomes the dialog body. Dependency-free
     * vanilla JS open/close, matching this file's existing inline-`<script>`
     * pattern for renderCarousel() rather than introducing a UI library.
     */
    protected function renderModal(array $props, string $inner, string $id): string
    {
        $triggerText = $this->escape($props['trigger_text'] ?? 'باز کردن');
        return "<div id=\"tb-{$id}\" class=\"tb-modal-wrap\">
            <button type=\"button\" class=\"tb-btn tb-btn-primary tb-modal-trigger\" data-modal-trigger=\"tb-{$id}-dialog\" aria-haspopup=\"dialog\">{$triggerText}</button>
            <div id=\"tb-{$id}-dialog\" class=\"tb-modal-overlay\" style=\"display:none;position:fixed;inset:0;background:var(--tb-backdrop, rgba(15,23,42,.55));z-index:1000;align-items:center;justify-content:center;padding:1rem;\" role=\"dialog\" aria-modal=\"true\">
                <div class=\"tb-modal-panel\" style=\"background:var(--tb-background, #fff);border-radius:0.75rem;max-width:36rem;width:100%;max-height:85vh;overflow-y:auto;padding:1.5rem;position:relative;\">
                    <button type=\"button\" class=\"tb-modal-close\" aria-label=\"بستن\" style=\"position:absolute;top:0.75rem;left:0.75rem;background:none;border:0;font-size:1.25rem;cursor:pointer;line-height:1;\">×</button>
                    <div class=\"tb-modal-body\">{$inner}</div>
                </div>
            </div>
            <script>(function(){
                var wrap = document.currentScript.closest('.tb-modal-wrap');
                if (!wrap || wrap.dataset.tbModalInit) return;
                wrap.dataset.tbModalInit = '1';
                var dialog = wrap.querySelector('.tb-modal-overlay');
                var openBtn = wrap.querySelector('.tb-modal-trigger');
                var closeBtn = wrap.querySelector('.tb-modal-close');
                function open(){ dialog.style.display = 'flex'; document.body.style.overflow = 'hidden'; }
                function close(){ dialog.style.display = 'none'; document.body.style.overflow = ''; }
                if (openBtn) openBtn.addEventListener('click', open);
                if (closeBtn) closeBtn.addEventListener('click', close);
                dialog.addEventListener('click', function(e){ if (e.target === dialog) close(); });
                document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && dialog.style.display === 'flex') close(); });
            })();</script>
        </div>";
    }

    /**
     * TASK 2A (Full Product Commercial Audit — tabs container authoring
     * fix): `tabs` is now a real structural container (isStructuralContainer()
     * above) — each tab is a real `tab_panel` child block, so $inner already
     * holds every tab's fully-rendered HTML (title + its own children,
     * built by renderTabPanel() below) by the time this method runs, the
     * exact same contract every other container renderer here has.
     *
     * The `props.tabs` branch is a READ-ONLY compatibility fallback for
     * content saved before this fix that a customer has never reopened in
     * the Canvas editor (which migrates it to real tab_panel children on
     * load — canvas-editor.blade.php's normalizeBlock()). It reproduces
     * the exact previous markup for that legacy shape; it is never written
     * by this renderer and is not a second authoring path — once an author
     * touches the block again, the editor saves real children and this
     * branch is never consulted again for that block.
     */
    /**
     * TASK 3/3 Phase 5 (BLD-16): before this fix, `.tb-tabs { }` had no CSS
     * rule and no script anywhere rendered — every tab_panel's own
     * <h3>+content rendered permanently visible, stacked one after another,
     * with no click-to-switch mechanism at all. Real browser certification
     * (not the PHPUnit/render-unit checks that already passed against this
     * exact markup) caught it: "Tabs" never behaved like tabs on any real
     * page. Fixed the same way this file already handles `renderModal()`'s
     * open/close and `renderCarousel()`'s prev/next/dots — a self-
     * initializing inline `<script>`, vanilla JS, one instance per block
     * id, no global hook chain, no framework. A real nav-button row is
     * built here from each panel's own title (still real prop-authored
     * metadata, unchanged); only the FIRST panel is visible until a nav
     * button is clicked, matching real tab semantics. Legacy `props.tabs`
     * fallback (pre-TASK-2A content never reopened in the Canvas editor)
     * gets the same real nav bar and switching, not just the panels.
     */
    protected function renderTabs(array $props, string $inner, string $id): string
    {
        $titles = [];
        if ($inner === '' && !empty($props['tabs']) && is_array($props['tabs'])) {
            $out = [];
            $idx = 0;
            foreach ($props['tabs'] as $tab) {
                $title = $this->escape(is_array($tab) ? ($tab['title'] ?? "تب " . (++$idx)) : "تب " . (++$idx));
                $titles[] = $title;
                $blocks = is_array($tab) ? ($tab['blocks'] ?? []) : [];
                $content = $this->renderBlocks($blocks);
                $out[] = "<div class=\"tb-tab-panel\"><div class=\"tb-tab-content\">{$content}</div></div>";
            }
            $inner = implode('', $out);
        } else {
            foreach (($props['blocks'] ?? []) as $child) {
                $childProps = $child['props'] ?? $child['data'] ?? [];
                $titles[] = $this->escape($childProps['title'] ?? 'تب');
            }
        }

        if ($titles === []) {
            return "<div id=\"tb-{$id}\" class=\"tb-tabs\">{$inner}</div>";
        }

        $navButtons = [];
        foreach ($titles as $i => $title) {
            $selected = $i === 0 ? 'true' : 'false';
            $navButtons[] = "<button type=\"button\" class=\"tb-tab-nav-btn\" role=\"tab\" aria-selected=\"{$selected}\" data-tab-index=\"{$i}\">{$title}</button>";
        }
        $nav = '<div class="tb-tabs-nav" role="tablist">' . implode('', $navButtons) . '</div>';

        return "<div id=\"tb-{$id}\" class=\"tb-tabs\">{$nav}<div class=\"tb-tabs-panels\">{$inner}</div>
            <script>(function(){
                function init(root){
                    if (!root || root.dataset.tbTabsInit) return;
                    root.dataset.tbTabsInit = '1';
                    var buttons = Array.prototype.slice.call(root.querySelectorAll(':scope > .tb-tabs-nav > .tb-tab-nav-btn'));
                    var panels = Array.prototype.slice.call(root.querySelectorAll(':scope > .tb-tabs-panels > .tb-tab-panel'));
                    function activate(i){
                        panels.forEach(function(p, j){ p.style.display = (j === i) ? '' : 'none'; });
                        buttons.forEach(function(b, j){ b.setAttribute('aria-selected', j === i ? 'true' : 'false'); });
                    }
                    buttons.forEach(function(b){
                        b.addEventListener('click', function(){ activate(parseInt(b.dataset.tabIndex, 10) || 0); });
                        b.addEventListener('keydown', function(e){
                            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                            e.preventDefault();
                            var idx = buttons.indexOf(document.activeElement);
                            var dir = e.key === 'ArrowRight' ? 1 : -1;
                            var next = buttons[((idx + dir) % buttons.length + buttons.length) % buttons.length];
                            next.focus(); next.click();
                        });
                    });
                    activate(0);
                }
                init(document.getElementById('tb-{$id}'));
            })();</script>
        </div>";
    }

    /**
     * One real Canvas child block per tab — `title` is real prop-panel-
     * authored metadata (a plain `string` field, same as any other block's
     * text prop); the tab's actual content is this block's own `children`,
     * rendered into $inner by the exact same generic container mechanism
     * every other container type uses — never a second, JSON-shaped
     * content path. The nav bar/switching behavior lives in the parent
     * `renderTabs()` above (it needs every sibling panel's title at once);
     * this method stays a plain panel body, unaware of its siblings, the
     * same contract every other container child in this class has.
     */
    protected function renderTabPanel(array $props, string $inner, string $id): string
    {
        return "<div id=\"tb-{$id}\" class=\"tb-tab-panel\"><div class=\"tb-tab-content\">{$inner}</div></div>";
    }

    protected function renderAccordion(array $items): string
    {
        $out = [];
        foreach ($items as $i => $item) {
            $title = $this->escape($item['title'] ?? '');
            $content = $this->renderBlocks($item['blocks'] ?? []);
            $out[] = "<details class=\"tb-accordion-item\"><summary>{$title}</summary><div class=\"tb-accordion-body\">{$content}</div></details>";
        }
        return "<div class=\"tb-accordion\">" . implode('', $out) . "</div>";
    }

    protected function renderModulePlaceholder(string $type, array $props, string $id): string
    {
        if ($type === 'module:saas_packages_grid') {
            $title = $this->escape($props['title'] ?? 'پکیج‌های طراحی سایت');
            $subtitle = $this->escape($props['subtitle'] ?? '');
            $button = $this->escape($props['button_text'] ?? 'ثبت سفارش');
            $color = $this->escapeAttr($props['highlight_color'] ?? '#4f46e5');

            return '<section id="tb-' . $this->escapeAttr($id) . '" class="tb-saas-packages-grid" dir="rtl" '
                . 'style="padding:1.5rem 0">'
                . '<div style="text-align:center;margin-bottom:1rem">'
                . '<h2 style="margin:0 0 .35rem;font-size:1.4rem;font-weight:800">' . $title . '</h2>'
                . ($subtitle !== '' ? '<p style="margin:0;color:#6b7280">' . $subtitle . '</p>' : '')
                . '</div>'
                . '<div style="border:1px dashed ' . $color . ';border-radius:1rem;padding:1.25rem;text-align:center;color:#374151;background:#fff">'
                . '<strong>پیش‌نمایش بلوک «پکیج‌ها و خدمات طراحی سایت»</strong>'
                . '<div style="margin-top:.5rem;font-size:.85rem;color:#6b7280">'
                . 'کاتالوگ واقعی، قیمت‌ها و دکمه «' . $button . '» در ویترین سایت مشتری رندر می‌شوند.'
                . '</div></div></section>';
        }

        if ($type === 'module:motion') {
            $motionParams = is_array($props['motion_params'] ?? null) ? $props['motion_params'] : [];
            $motionHtml = trim($this->stringify($motionParams['html'] ?? ''));
            $motionCss = trim($this->stringify($motionParams['custom_css'] ?? ($props['custom_css'] ?? '')));
            if ($motionHtml !== '' || $motionCss !== '') {
                $cleanMotion = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $motionHtml) ?? '';
                $cleanMotion = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $cleanMotion) ?? $cleanMotion;
                $scopedCss = Header\HeaderCustomCss::render('tb-' . $id, $motionCss);
                return $scopedCss . '<div id="tb-' . $this->escapeAttr($id) . '" class="tb-motion-block" data-module-block="module:motion">' . $cleanMotion . '</div>';
            }
        }

        $moduleLabels = BlockRegistry::all();
        $def = $moduleLabels[$type] ?? null;
        $name = $def['name'] ?? $type;
        $requires = $def['requires'] ?? null;

        $moduleColors = [
            'blog'            => ['bg' => '#dbeafe', 'border' => '#3b82f6', 'text' => '#1d4ed8', 'badge' => '#eff6ff'],
            'shop'            => ['bg' => '#d1fae5', 'border' => '#10b981', 'text' => '#065f46', 'badge' => '#ecfdf5'],
            'courses'         => ['bg' => '#ede9fe', 'border' => '#7c3aed', 'text' => '#4c1d95', 'badge' => '#f5f3ff'],
            'forms'           => ['bg' => '#fef3c7', 'border' => '#f59e0b', 'text' => '#92400e', 'badge' => '#fffbeb'],
            'subscription'    => ['bg' => '#fce7f3', 'border' => '#ec4899', 'text' => '#9d174d', 'badge' => '#fdf2f8'],
            'reviews'         => ['bg' => '#fff7ed', 'border' => '#f97316', 'text' => '#7c2d12', 'badge' => '#fff7ed'],
            'whatsapp'        => ['bg' => '#dcfce7', 'border' => '#22c55e', 'text' => '#14532d', 'badge' => '#f0fdf4'],
            'referral'        => ['bg' => '#fef9c3', 'border' => '#eab308', 'text' => '#713f12', 'badge' => '#fefce8'],
            'social_links'    => ['bg' => '#e0f2fe', 'border' => '#0ea5e9', 'text' => '#0c4a6e', 'badge' => '#f0f9ff'],
            'advanced_search' => ['bg' => '#f1f5f9', 'border' => '#64748b', 'text' => '#1e293b', 'badge' => '#f8fafc'],
            'saas_packages'   => ['bg' => '#e0e7ff', 'border' => '#4f46e5', 'text' => '#312e81', 'badge' => '#eef2ff'],
        ];

        $c = $moduleColors[$requires] ?? ['bg' => '#f3f4f6', 'border' => '#6366f1', 'text' => '#312e81', 'badge' => '#eef2ff'];

        $title = $this->escape($props['title'] ?? $name);
        $reqLabel = $requires ? '<span style="font-size:10px;background:' . $c['badge'] . ';color:' . $c['text'] . ';border:1px solid ' . $c['border'] . ';border-radius:4px;padding:1px 6px;margin-right:6px;">' . $this->escape($requires) . '</span>' : '';

        $extraInfo = '';
        // Phase 2g: was hardcoded #6b7280 (gray-500) regardless of $c['bg'] —
        // failed WCAG AA (3.96:1) against lighter category backgrounds like
        // blog's #dbeafe. $c['text'] is already the per-category color tuned
        // for contrast against $c['bg'] (used for the <strong> title above).
        if (!empty($props['limit'])) $extraInfo .= '<span style="font-size:11px;color:' . $c['text'] . ';margin-left:8px;">تعداد: ' . (int)$props['limit'] . '</span>';
        if (!empty($props['layout'])) $extraInfo .= '<span style="font-size:11px;color:' . $c['text'] . ';margin-left:8px;">چیدمان: ' . $this->escape($props['layout']) . '</span>';
        if (!empty($props['style']))  $extraInfo .= '<span style="font-size:11px;color:' . $c['text'] . ';margin-left:8px;">استایل: ' . $this->escape($props['style']) . '</span>';

        return '<div id="tb-' . $id . '" style="border:2px dashed ' . $c['border'] . ';background:' . $c['bg'] . ';border-radius:10px;padding:20px 16px;text-align:center;direction:rtl;" data-module-block="' . $this->escape($type) . '">'
            . '<div style="margin-bottom:8px;">' . $reqLabel . '<strong style="color:' . $c['text'] . ';font-size:14px;">' . $title . '</strong></div>'
            // Same fix as $extraInfo above: was a flat #9ca3af (gray-400)
            // regardless of $c['bg'], failing WCAG AA far worse (~2.1:1)
            // than the gray-500 case — $name wrapped in its own span so it
            // carries $c['text'] rather than inheriting a non-leaf div color.
            . '<div style="font-size:12px;">' . '<span style="color:' . $c['text'] . ';">' . $this->escape($name) . '</span>' . ($extraInfo ? ' &nbsp;·&nbsp; ' . $extraInfo : '') . '</div>'
            . '</div>';
    }

    // ── NEXUS PRO PREMIUM BLOCKS ─────────────────────────────────────────────

    protected function renderHeroSplit(array $props, string $inner, string $id): string
    {
        $badge   = $this->escape($props['badge'] ?? '');
        $title   = $this->escape($props['title'] ?? '');
        $sub     = $this->escape($props['subtitle'] ?? '');
        $btn1t   = $this->escape($props['button_text'] ?? '');
        $btn1u   = $this->linkHref($props['button_url'] ?? '', '#');
        $btn2t   = $this->escape($props['button2_text'] ?? '');
        $btn2u   = $this->linkHref($props['button2_url'] ?? '#');
        $imgUrl  = $this->escapeAttr($props['image_url'] ?? '');
        $imgSide = $props['image_side'] ?? 'left';
        $bg      = $this->escapeAttr($this->cssColor($props['background'] ?? null, 'var(--tb-background, #ffffff)'));

        $badgeHtml = $badge ? "<span class=\"tb-hero-split-badge\">{$badge}</span>" : '';
        $btn1Html  = $btn1t ? "<a href=\"{$btn1u}\" class=\"tb-btn tb-btn-primary\">{$btn1t}</a>" : '';
        $btn2Html  = $btn2t ? "<a href=\"{$btn2u}\" class=\"tb-btn tb-btn-secondary\">{$btn2t}</a>" : '';
        $imgHtml   = $imgUrl
            ? "<img src=\"{$imgUrl}\" alt=\"{$title}\" class=\"tb-hero-split-img\" loading=\"eager\">"
            : "<div class=\"tb-hero-split-img-placeholder\">" . $this->iconHtml('image') . "</div>";

        $textCol = "<div class=\"tb-hero-split-text\">{$badgeHtml}<h1 class=\"tb-hero-split-title\">{$title}</h1><p class=\"tb-hero-split-sub\">{$sub}</p><div class=\"tb-hero-split-actions\">{$btn1Html}{$btn2Html}</div></div>";
        $imgCol  = "<div class=\"tb-hero-split-visual\">{$imgHtml}</div>";

        $cols = $imgSide === 'right' ? $textCol . $imgCol : $imgCol . $textCol;

        return "<section id=\"tb-{$id}\" class=\"tb-section tb-padding-none\" style=\"background:{$bg};\">
            <div class=\"tb-container\">
                <div class=\"tb-hero-split\">{$cols}</div>
            </div>
        </section>";
    }

    protected function renderHeroGradient(array $props, string $inner, string $id): string
    {
        $badge   = $this->escape($props['badge'] ?? '');
        $title   = $this->escape($props['title'] ?? '');
        $sub     = $this->escape($props['subtitle'] ?? '');
        $btn1t   = $this->escape($props['button_text'] ?? '');
        $btn1u   = $this->linkHref($props['button_url'] ?? '', '#');
        $btn2t   = $this->escape($props['button2_text'] ?? '');
        $btn2u   = $this->linkHref($props['button2_url'] ?? '#');
        // Commercial Productization fase-3 (visual identity audit): a real,
        // confirmed bug — these defaults were hardcoded generic indigo/
        // violet hex values, completely independent of the Theme's own
        // configured --tb-primary/--tb-secondary. Every Theme whose hero
        // used this block's default colors (i.e. never overrode
        // gradient_from/gradient_to) rendered the same generic purple
        // regardless of its actual brand palette — an explicit author
        // override of course still wins.
        $gFrom   = $this->escapeAttr($this->cssColor($props['gradient_from'] ?? null, 'var(--tb-primary, #4f46e5)'));
        $gTo     = $this->escapeAttr($this->cssColor($props['gradient_to'] ?? null, 'var(--tb-secondary, #7c3aed)'));
        $tColor  = $this->escapeAttr($this->cssColor($props['text_color'] ?? null, 'var(--tb-on-primary, #ffffff)'));

        $badgeHtml = $badge ? "<span class=\"tb-hero-gradient-badge\">{$badge}</span><br>" : '';
        $btn1Html  = $btn1t ? "<a href=\"{$btn1u}\" class=\"tb-btn\" style=\"background:var(--tb-on-primary, #fff);color:{$gFrom};font-weight:700;\">{$btn1t}</a>" : '';
        $btn2Html  = $btn2t ? "<a href=\"{$btn2u}\" class=\"tb-btn\" style=\"background:rgba(255,255,255,0.15);color:{$tColor};border:2px solid rgba(255,255,255,0.4);\">{$btn2t}</a>" : '';
        $actions   = ($btn1Html || $btn2Html) ? "<div class=\"tb-hero-split-actions\" style=\"justify-content:center;margin-top:2rem;\">{$btn1Html}{$btn2Html}</div>" : '';

        return "<section id=\"tb-{$id}\" class=\"tb-hero-gradient\" style=\"background:linear-gradient(135deg,{$gFrom} 0%,{$gTo} 100%);color:{$tColor};\">
            <div class=\"tb-hero-gradient-inner\">
                {$badgeHtml}
                <h1 class=\"tb-hero-gradient-title\">{$title}</h1>
                <p class=\"tb-hero-gradient-sub\">{$sub}</p>
                {$actions}
            </div>
        </section>";
    }

    protected function renderFeaturesGrid(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $columns  = max(2, min(4, (int) ($props['columns'] ?? 3)));
        $style    = in_array($props['style'] ?? 'cards', ['cards', 'bordered', 'minimal']) ? ($props['style'] ?? 'cards') : 'cards';

        $rawFeatures = $props['features'] ?? '[]';
        $features    = is_array($rawFeatures) ? $rawFeatures : (json_decode($rawFeatures, true) ?? []);

        $headerHtml = ($title || $subtitle) ? "<div class=\"tb-features-section-header\">
            " . ($title ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '') . "
            " . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "
        </div>" : '';

        // Phase 3C: prefer the canonical child tree whenever children are
        // present. The JSON path below is intentionally retained verbatim as
        // the migration-free fallback for existing themes.
        if ($inner !== '') {
            return "<section id=\"tb-{$id}\" class=\"tb-commercial-features-grid tb-commercial-features-{$style}\">
                <div class=\"tb-container\">{$headerHtml}
                    <div class=\"tb-commercial-grid tb-commercial-grid-cols-{$columns}\">{$inner}</div>
                </div>
            </section>";
        }

        $cards = [];
        foreach ($features as $f) {
            $icon  = $this->iconHtml($f['icon'] ?? 'sparkles');
            $ftitle = $this->escape($f['title'] ?? '');
            $ftext  = $this->escape($f['text'] ?? '');
            $cards[] = "<div class=\"tb-feature-card tb-feature-card-{$style}\">
                <div class=\"tb-feature-icon\">{$icon}</div>
                <h3 class=\"tb-feature-title\">{$ftitle}</h3>
                <p class=\"tb-feature-text\">{$ftext}</p>
            </div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-features-grid tb-section\">
            <div class=\"tb-container\">{$headerHtml}
                <div class=\"tb-grid tb-grid-cols-{$columns} tb-gap-md\">" . implode('', $cards) . "</div>
            </div>
        </div>";
    }

    protected function renderStatsRow(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $bg       = $this->escapeAttr($this->cssColor($props['background'] ?? null, 'var(--tb-surface, #f8fafc)'));
        $backgroundImage = $this->escapeUrl($this->mediaSrc($props['background_image'] ?? ''), '');
        $dividers = (bool) ($props['dividers'] ?? true);
        // Phase 2k: applied as an INLINE style on every text-bearing child
        // element directly, not just the wrapper — .tb-stat-value/
        // .tb-stat-label carry their own explicit CSS color rules, which
        // win over a color merely inherited from an ancestor's inline
        // style (CSS specificity, not inheritance, decides here). A real
        // browser-measured failure on acool-hvac-service proved the
        // wrapper-only version silently did nothing for these children.
        $onBg = $this->readableTextColorOn($props['background'] ?? '');
        $textColorAttr = $onBg ? " style=\"color:{$onBg};\"" : '';

        $rawStats = $props['stats'] ?? '[]';
        $stats    = is_array($rawStats) ? $rawStats : (json_decode($rawStats, true) ?? []);

        $titleColorStyle = $onBg ? "color:{$onBg};" : '';
        $titleHtml = $title ? "<h2 class=\"tb-features-section-title\" style=\"text-align:center;margin-bottom:1.5rem;{$titleColorStyle}\">{$title}</h2>" : '';

        $items = [];
        foreach ($stats as $i => $s) {
            $val    = $this->escape((string) ($s['value'] ?? '0'));
            $shown  = $this->escape($this->displayNumber($s['value'] ?? '0'));
            $suffix = $this->escape($this->displayNumber($s['suffix'] ?? ''));
            $label  = $this->escape($s['label'] ?? '');
            if ($dividers && $i > 0) {
                $items[] = '<div class="tb-stat-divider" aria-hidden="true"></div>';
            }
            $items[] = "<div class=\"tb-stat-item\">
                <span class=\"tb-stat-value\"{$textColorAttr} data-count=\"{$val}\">{$shown}<span class=\"tb-stat-suffix\"{$textColorAttr}>{$suffix}</span></span>
                <span class=\"tb-stat-label\"{$textColorAttr}>{$label}</span>
            </div>";
        }

        $backgroundStyle = $backgroundImage !== ''
            ? "background-color:{$bg};background-image:linear-gradient(90deg,var(--tb-overlay, rgba(5,28,43,.94)),var(--tb-overlay, rgba(5,28,43,.68))),url('{$backgroundImage}');background-size:cover;background-position:center;"
            : "background:{$bg};";

        // Phase 3C compositional path. Existing JSON-authored stats continue
        // through the unchanged fallback below when no children exist.
        if ($inner !== '') {
            $dividerClass = $dividers ? ' tb-commercial-stats-divided' : '';
            return "<section id=\"tb-{$id}\" class=\"tb-commercial-stats-row{$dividerClass}\" style=\"{$backgroundStyle}\">
                <div class=\"tb-container\">{$titleHtml}
                    <div class=\"tb-commercial-stats-grid\">{$inner}</div>
                </div>
            </section>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-stats-row\" style=\"{$backgroundStyle}\">
            <div class=\"tb-container\">{$titleHtml}
                <div class=\"tb-stats-grid\">" . implode('', $items) . "</div>
            </div>
        </div>";
    }

    protected function renderStatItem(array $props, string $inner, string $id): string
    {
        $value = $this->escape((string) ($props['value'] ?? '100'));
        $shown = $this->escape($this->displayNumber($props['value'] ?? '100'));
        $suffix = $this->escape($this->displayNumber($props['suffix'] ?? '+'));
        $label = $this->escape((string) ($props['label'] ?? ''));
        $emphasis = (bool) ($props['emphasis'] ?? false) ? ' tb-stat-item-emphasis' : '';

        return "<div id=\"tb-{$id}\" class=\"tb-stat-item{$emphasis}\">"
            . "<span class=\"tb-stat-value\" data-count=\"{$value}\">{$shown}<span class=\"tb-stat-suffix\">{$suffix}</span></span>"
            . "<span class=\"tb-stat-label\">{$label}</span>"
            . '</div>';
    }

    protected function renderCtaBand(array $props, string $inner, string $id): string
    {
        $align = in_array($requestedAlign = $props['align'] ?? '', ['start', 'center', 'end'], true)
            ? $requestedAlign : 'center';
        $padding = max(16, min(160, (int) ($props['padding'] ?? 48)));
        $radius = max(0, min(48, (int) ($props['radius'] ?? 16)));
        $background = $this->escapeAttr($this->cssColor($props['background'] ?? null, 'var(--tb-primary, #4f46e5)'));
        $textColor = $this->escapeAttr($this->cssColor($props['text_color'] ?? null, 'var(--tb-on-primary, #ffffff)'));
        $style = "--tb-cta-band-bg:{$background};--tb-cta-band-text:{$textColor};"
            . "--tb-cta-band-padding:{$padding}px;--tb-cta-band-radius:{$radius}px;";

        return "<section id=\"tb-{$id}\" class=\"tb-cta-band tb-cta-band-align-{$align}\" style=\"{$style}\">"
            . '<div class="tb-cta-band-inner">' . $inner . '</div>'
            . '</section>';
    }

    protected function renderTrustBadgesRow(array $props, string $inner, string $id): string
    {
        $columns = max(2, min(4, (int) ($props['columns'] ?? 4)));
        $gap = max(0, min(64, (int) ($props['gap'] ?? 20)));
        $background = $this->escapeAttr($this->cssColor($props['background'] ?? null, 'var(--tb-background, #ffffff)'));
        $style = "--tb-trust-gap:{$gap}px;--tb-trust-bg:{$background};";

        return "<section id=\"tb-{$id}\" class=\"tb-trust-badges-row tb-commercial-grid-cols-{$columns}\" style=\"{$style}\">"
            . $inner
            . '</section>';
    }

    protected function renderTrustItem(array $props, string $inner, string $id): string
    {
        $icon = $this->iconHtml($props['icon'] ?? 'badge-check');
        $label = $this->escape((string) ($props['label'] ?? ''));
        $description = $this->escape((string) ($props['description'] ?? ''));
        $style = in_array($requestedStyle = $props['style'] ?? '', ['plain', 'card', 'outline'], true)
            ? $requestedStyle : 'plain';
        $content = '<span class="tb-trust-item-icon" aria-hidden="true">' . $icon . '</span>'
            . '<span class="tb-trust-item-content">'
            . '<strong class="tb-trust-item-label">' . $label . '</strong>'
            . ($description !== '' ? '<span class="tb-trust-item-description">' . $description . '</span>' : '')
            . '</span>';
        $url = $this->linkValue($props['url'] ?? '');

        if ($url !== '') {
            $content = '<a class="tb-trust-item-link" href="' . $this->escapeUrl($url, '#') . '">' . $content . '</a>';
        } else {
            $content = '<span class="tb-trust-item-body">' . $content . '</span>';
        }

        return "<div id=\"tb-{$id}\" class=\"tb-trust-item tb-trust-item-{$style}\">{$content}</div>";
    }

    // ─── Phase 3C / Milestone 3 — Interaction widgets ──────────────────────
    // Additive: these are host-registered types (not canonical) and render
    // purely as sanitized intention emitters — zero business logic in the
    // output. All targets are revalidated server-side by InteractionPolicy
    // before any side effect executes.

    protected function renderInteractiveForm(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? '');
        $submitLabel = $this->escape($props['submit_label'] ?? '');
        $endpoint = $this->linkHref($props['endpoint_url'] ?? '', '');
        $successMessage = $this->escape($props['success_message'] ?? '');
        $errorMessage = $this->escape($props['error_message'] ?? '');

        $policy = $this->context['interaction_policy'] ?? null;
        $interactionConfig = $props['interaction_config'] ?? [];

        $allowed = true;
        if ($policy instanceof \SaaSPlatform\ThemeRuntime\Interaction\InteractionPolicy) {
            $event = \SaaSPlatform\ThemeRuntime\Interaction\InteractionEvent::fromArray([
                'event_type' => 'submit',
                'target_id' => $id,
                'payload' => ['target' => $endpoint],
                'action_trigger' => 'call_api',
            ]);
            $allowed = $policy->allows($event);
        }

        $interactionData = [
            'event_type' => 'submit',
            'target_id' => $id,
            'payload' => ['target' => $endpoint],
            'action_trigger' => 'call_api',
        ];
        $interactionJson = htmlspecialchars(json_encode($interactionData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');

        $blockedAttr = $allowed ? '' : ' data-tb-interaction-blocked="1"';
        $interactionAttr = $allowed ? " data-tb-interaction=\"{$interactionJson}\"" : '';

        $titleHtml = $title ? "<h3 class=\"tb-form-title\">{$title}</h3>" : '';
        $successHtml = $successMessage ? "<div class=\"tb-form-success\" hidden>{$successMessage}</div>" : '';
        $errorHtml = $errorMessage ? "<div class=\"tb-form-error\" hidden>{$errorMessage}</div>" : '';

        $formFields = $inner ?: '
            <div class="tb-form-field">
                <label for="tb-' . $id . '-email" class="tb-form-label">ایمیل</label>
                <input type="email" id="tb-' . $id . '-email" name="email" class="tb-form-input" required>
            </div>
            <div class="tb-form-field">
                <label for="tb-' . $id . '-message" class="tb-form-label">پیام</label>
                <textarea id="tb-' . $id . '-message" name="message" class="tb-form-input" rows="4"></textarea>
            </div>';

        return "<form id=\"tb-{$id}\" class=\"tb-interactive-form\"{$interactionAttr}{$blockedAttr} novalidate>"
            . $titleHtml
            . $formFields
            . $successHtml
            . $errorHtml
            . "<button type=\"submit\" class=\"tb-btn tb-btn-primary\">{$submitLabel}</button>"
            . '</form>';
    }

    protected function renderActionButton(array $props, string $inner, string $id): string
    {
        $label = $this->escape($props['label'] ?? '');
        $actionType = $props['action_type'] ?? 'link';
        $targetValue = $props['target_value'] ?? '#';
        $style = in_array($requestedStyle = $props['style'] ?? '', ['primary', 'secondary', 'outline', 'ghost'], true)
            ? $requestedStyle : 'primary';
        $icon = $this->iconHtml($props['icon'] ?? '');

        $policy = $this->context['interaction_policy'] ?? null;

        $actionTriggerMap = [
            'link' => 'navigate',
            'api_call' => 'call_api',
            'scroll_to' => 'scroll_to',
        ];
        $actionTrigger = $actionTriggerMap[$actionType] ?? 'navigate';

        $allowed = true;
        if ($policy instanceof \SaaSPlatform\ThemeRuntime\Interaction\InteractionPolicy) {
            $event = \SaaSPlatform\ThemeRuntime\Interaction\InteractionEvent::fromArray([
                'event_type' => 'click',
                'target_id' => $id,
                'payload' => ['target' => $targetValue],
                'action_trigger' => $actionTrigger,
            ]);
            $allowed = $policy->allows($event);
        }

        $interactionData = [
            'event_type' => 'click',
            'target_id' => $id,
            'payload' => ['target' => $targetValue],
            'action_trigger' => $actionTrigger,
        ];
        $interactionJson = htmlspecialchars(json_encode($interactionData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');

        $blockedAttr = $allowed ? '' : ' data-tb-interaction-blocked="1"';
        $interactionAttr = $allowed ? " data-tb-interaction=\"{$interactionJson}\"" : '';

        $iconHtml = $icon ? "<span class=\"tb-btn-icon\" aria-hidden=\"true\">{$icon}</span>" : '';

        $styleClass = match ($style) {
            'secondary' => 'tb-btn-secondary',
            'outline' => 'tb-btn-outline',
            'ghost' => 'tb-btn-ghost',
            default => 'tb-btn-primary',
        };

        return "<button id=\"tb-{$id}\" type=\"button\" class=\"tb-btn {$styleClass} tb-action-button\"{$interactionAttr}{$blockedAttr}>"
            . $iconHtml
            . "<span class=\"tb-btn-label\">{$label}</span>"
            . '</button>';
    }

    /**
     * Phase 2f (ADR-027) root-cause fix: this used to `return ''` when no
     * logos were authored — 4 canonical themes have a real title
     * ("مشتریان"/"برندهای ما"/...) but never got a logos array, so the
     * whole section (title included) silently vanished, tripping
     * render.empty_output. Real client/partner names are never invented
     * (see BlockRegistry's emptyOutputPolicy: 'placeholder' contract for
     * this type) — an honest, styled hint is shown instead, exactly
     * mirroring renderTeam()'s established precedent for the same
     * situation.
     */
    /**
     * Logo/Partner Slider. Backward-compatible: existing content authored
     * with only {name} entries and the legacy `scroll` boolean keeps
     * rendering exactly as before (plain text badges in a CSS marquee) —
     * `image`/`url`/`alt`/`mode`/`grayscale`/`speed`/`visible_count` are
     * all new, additive, optional fields.
     */
    protected function renderClientLogos(array $props, string $inner, string $id): string
    {
        $title  = $this->escape($props['title'] ?? 'مشتریان و همکاران');
        $scroll = (bool) ($props['scroll'] ?? true);
        // 'marquee' (legacy default) | 'carousel' (real slider, arrows/dots/autoplay) | 'static' (grid)
        $mode = $props['mode'] ?? ($scroll ? 'marquee' : 'static');
        if (!in_array($mode, ['marquee', 'carousel', 'static'], true)) {
            $mode = 'marquee';
        }
        $grayscale = (bool) ($props['grayscale'] ?? true);
        $speed = max(10, (int) ($props['speed'] ?? 25)); // marquee: seconds per full loop
        $visibleDesktop = max(2, (int) ($props['visible_count'] ?? 5));

        $rawLogos = $props['logos'] ?? '[]';
        $logos    = is_array($rawLogos) ? $rawLogos : (json_decode($rawLogos, true) ?? []);

        if (empty($logos)) {
            return "<div id=\"tb-{$id}\" class=\"tb-client-logos tb-client-logos-empty\">
                <div class=\"tb-container\">
                    <p class=\"tb-client-logos-title\">{$title}</p>
                    <p class=\"tb-text\" style=\"text-align:center;color:var(--tb-text-muted,#4b5563);\">لوگوی مشتریان/همکاران پس از افزودن در تنظیمات المان در این‌جا نمایش داده می‌شود.</p>
                </div>
            </div>";
        }

        $titleHtml = $title ? "<p class=\"tb-client-logos-title\">{$title}</p>" : '';
        $filterCss = $grayscale ? 'filter:grayscale(1);opacity:.75;transition:filter .2s,opacity .2s;' : '';
        $filterHoverAttr = $grayscale ? ' onmouseover="this.style.filter=\'none\';this.style.opacity=1;" onmouseout="this.style.filter=\'grayscale(1)\';this.style.opacity=.75;"' : '';

        $items = [];
        foreach ($logos as $l) {
            if (!is_array($l)) {
                $l = ['name' => (string) $l];
            }
            $name  = (string) ($l['name'] ?? '');
            $image = trim($this->mediaSrc($l['image'] ?? ''));
            $url   = $this->linkHref($l['url'] ?? '', '');
            $alt   = $this->escapeAttr($l['alt'] ?? $name);

            // A genuinely broken logo URL (unreachable host, deleted media)
            // swaps itself for the same text-badge fallback an empty
            // `image` already renders — never a raw broken-image icon.
            // Real-runtime bug found via a full-page Playwright screenshot
            // pass (Universal Multipurpose Slider Overhaul): every other
            // slider's image already had this via imageWithFallback(), but
            // this inline, non-frame logo `<img>` did not. Same safe
            // hide-self/reveal-sibling technique as imageWithFallback(),
            // never string-building HTML inside an onerror attribute.
            $content = $image !== ''
                ? "<span style=\"display:inline-flex;align-items:center;\">"
                . "<img src=\"" . $this->escapeAttr($image) . "\" alt=\"{$alt}\" loading=\"lazy\" style=\"max-height:2.5rem;max-width:9rem;width:auto;height:auto;object-fit:contain;{$filterCss}\"{$filterHoverAttr} onerror=\"this.style.display='none';this.nextElementSibling.style.display='inline-flex';\">"
                . "<span class=\"tb-logo-item\" style=\"display:none;\">" . $this->escape($name) . "</span>"
                . "</span>"
                : "<span class=\"tb-logo-item\">" . $this->escape($name) . "</span>";

            $items[] = $url !== ''
                ? "<a href=\"{$url}\" target=\"_blank\" rel=\"noopener\" style=\"display:inline-flex;align-items:center;\" aria-label=\"{$alt}\">{$content}</a>"
                : "<span style=\"display:inline-flex;align-items:center;\">{$content}</span>";
        }

        if ($mode === 'carousel') {
            $inner = $this->renderCarousel(
                $items,
                $id . '-track',
                true,
                max(1500, $speed * 200),
                'tb-logos-carousel',
                ['desktop' => $visibleDesktop, 'tablet' => max(2, (int) round($visibleDesktop / 2)), 'mobile' => 2],
                true,
                options: ['label' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')]
            );
        } elseif ($mode === 'static') {
            // Reuses the real shared .tb-logos-static rule (theme-runtime-contract.css)
            // loaded by both hosts — no inline layout duplication needed.
            $inner = "<div class=\"tb-logos-static\">" . implode('', $items) . "</div>";
        } else {
            // Reuses the real shared .tb-logos-marquee-wrap/.tb-logos-marquee
            // rules and the tb-marquee keyframe (theme-runtime-contract.css,
            // already loaded by both hosts) — only animation-duration is
            // overridden per-instance for the configurable `speed` prop.
            $logoHtml = implode('', $items);
            $doubled = $logoHtml . $logoHtml;
            $inner   = "<div class=\"tb-logos-marquee-wrap\"><div class=\"tb-logos-marquee\" style=\"animation-duration:{$speed}s;\">{$doubled}</div></div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-client-logos\">
            <div class=\"tb-container\">{$titleHtml}{$inner}</div>
        </div>";
    }

    /**
     * Shared product-card markup — used by BOTH this canonical demo-fixture
     * renderer and any host's real-data override (customer-site's
     * ThemeCanvasRenderer::renderProductSlider() calls this too), so the
     * admin preview and the real customer-site render are pixel-identical
     * in card structure and only ever differ in which data feeds them —
     * genuine preview/runtime parity at the markup level, not just "both
     * happen to use a carousel".
     */
    protected function productCardHtml(
        string $title,
        string $image,
        ?float $price,
        ?float $originalPrice,
        ?string $badge,
        ?string $stockLabel,
        string $url,
        string $priceFormatted,
        ?string $originalPriceFormatted = null,
        string $addToCartHtml = ''
    ): string {
        // Phase 2 (ADR-067): every product card is productCard(); this
        // positional signature stays for existing callers.
        $stockState = $stockLabel === null ? null : (str_contains($stockLabel, 'ناموجود') ? 'out' : (str_contains($stockLabel, 'باقی') ? 'low' : 'in'));
        return $this->productCard([
            'title' => $title,
            'image' => $image,
            'url' => $url,
            'price' => $price,
            'original' => $originalPrice,
            'price_html' => $priceFormatted,
            'original_html' => $originalPriceFormatted,
            'badge' => $badge,
            'stock' => $stockState,
            'stock_label' => $stockLabel,
            'action_html' => $addToCartHtml !== '' ? $addToCartHtml : null,
        ]);
    }

    /**
     * Phase 2 (ADR-067): the one commercial product card — demo fixtures in
     * the Builder preview, real products on customer-site.
     *
     * Keys: title, image, url, price, original, price_html (Toman, ready
     * HTML), original_html, badge (free text), is_new (bool), stock
     * (in|low|out), stock_label, rating (0–5), reviews, product_id,
     * needs_options (bool), action_html (overrides the button).
     *
     *  - the image carries derived badge overlays (Phase 3, ADR-068), in this
     *    order: the real discount percentage («۲۱٪ تخفیف»), «پرامتیاز» for an
     *    approved-review average of TOP_RATED_MIN_RATING over at least
     *    TOP_RATED_MIN_REVIEWS reviews, «جدید» for is_new, then the free-text
     *    badge — never more than three;
     *  - stock is a coloured pill; out of stock disables the action;
     *  - with host cart endpoints the action is an instant add-to-cart form
     *    (blocks/cart.js posts it with fetch and opens the mini-cart; without
     *    JavaScript it is a plain POST); a product with options links to its
     *    page; the Builder preview shows the same button as a link.
     */
    protected function productCard(array $p): string
    {
        $title = (string) ($p['title'] ?? '');
        $titleEsc = $this->escape($title);
        $urlAttr = $this->escapeUrl($this->linkValue($p['url'] ?? '#'), '#');
        $imgHtml = $this->imageWithFallback($this->mediaSrc($p['image'] ?? ''), $title, 'aspect-ratio:1/1;', $this->iconHtml('package'));
        $price = isset($p['price']) ? (float) $p['price'] : null;
        $original = isset($p['original']) ? (float) $p['original'] : null;

        $percent = ($original !== null && $price !== null && $original > $price && $original > 0) ? (int) round(($original - $price) / $original * 100) : 0;
        $rating = isset($p['rating']) ? max(0.0, min(5.0, (float) $p['rating'])) : 0.0;
        $reviews = max(0, (int) ($p['reviews'] ?? 0));

        // The shared Badge primitive (badgeHtml()), never a second badge style.
        $ribbons = [];
        if ($percent > 0) {
            $ribbons['تخفیف'] = $this->badgeHtml($this->displayNumber($percent . '%') . ' تخفیف', 'error', 'sm');
        }
        if ($rating >= self::TOP_RATED_MIN_RATING && $reviews >= self::TOP_RATED_MIN_REVIEWS) {
            $ribbons['پرامتیاز'] = $this->badgeHtml('پرامتیاز', 'warning', 'sm');
        }
        if (!empty($p['is_new'])) {
            $ribbons['جدید'] = $this->badgeHtml('جدید', 'info', 'sm');
        }
        $badge = trim((string) ($p['badge'] ?? ''));
        if ($badge !== '' && !isset($ribbons[$badge])) {
            $ribbons[$badge] = $this->badgeHtml($badge, 'primary', 'sm');
        }
        $ribbons = implode('', array_slice($ribbons, 0, 3));
        $ribbonsHtml = $ribbons !== '' ? "<div class=\"tb-product-ribbons\">{$ribbons}</div>" : '';

        $oldHtml = ($percent > 0 && !empty($p['original_html']))
            ? '<span class="tb-product-price-old">' . $p['original_html'] . '</span>' : '';

        $stock = in_array($p['stock'] ?? null, ['in', 'low', 'out'], true) ? $p['stock'] : null;
        $stockLabel = trim((string) ($p['stock_label'] ?? ''));
        if ($stock !== null && $stockLabel === '') {
            $stockLabel = ['in' => 'موجود', 'low' => 'موجودی محدود', 'out' => 'ناموجود'][$stock];
        }
        $stockHtml = $stockLabel !== ''
            ? '<span class="tb-product-stock tb-product-stock--' . ($stock ?? 'in') . '">' . $this->escape($this->displayNumber($stockLabel)) . '</span>'
            : '';

        $ratingHtml = '';
        if ($rating > 0) {
            $stars = $this->starsHtml($rating);
            $value = $this->displayNumber(number_format($rating, 1));
            $count = $reviews;
            $label = "امتیاز {$value} از ۵" . ($count > 0 ? ' از ' . $this->displayNumber($count) . ' نظر' : '');
            $ratingHtml = '<div class="tb-product-rating" role="img" aria-label="' . $this->escapeAttr($label) . '">'
                . '<span class="tb-product-stars" aria-hidden="true">' . $stars . '</span>'
                . '<span class="tb-product-rating-value" aria-hidden="true">' . $value . '</span>'
                . ($count > 0 ? '<span class="tb-product-rating-count" aria-hidden="true">(' . $this->displayNumber($count) . ')</span>' : '')
                . '</div>';
        }

        $action = array_key_exists('action_html', $p) && $p['action_html'] !== null
            ? (string) $p['action_html']
            : $this->productActionHtml($p, $stock, $urlAttr, $title);

        return "<div class=\"tb-product-card" . ($stock === 'out' ? ' is-out' : '') . "\">
            {$ribbonsHtml}
            <a href=\"{$urlAttr}\" class=\"tb-product-card-img\" tabindex=\"-1\" aria-hidden=\"true\">{$imgHtml}</a>
            <div class=\"tb-product-card-inner\">
                <a href=\"{$urlAttr}\" class=\"tb-product-card-link\"><h3 class=\"tb-product-title\">{$titleEsc}</h3></a>
                {$ratingHtml}
                <div class=\"tb-product-price\">{$oldHtml}<span class=\"tb-product-price-now\">" . ($p['price_html'] ?? '') . "</span></div>
                {$stockHtml}
                {$action}
            </div>
        </div>";
    }

    /** Five SVG stars for a 0–5 rating, in half steps — product and review cards. */
    protected function starsHtml(float $rating): string
    {
        $stars = '';
        for ($i = 1; $i <= 5; $i++) {
            $state = $rating >= $i - 0.25 ? 'is-on' : ($rating >= $i - 0.75 ? 'is-half' : 'is-off');
            $stars .= IconLibrary::svg($state === 'is-half' ? 'star-half' : 'star', null, "tb-star {$state}");
        }
        return $stars;
    }

    /**
     * Phase 3b (ADR-069): the one review card — testimonials and customer
     * reviews.
     *
     * Keys: name, avatar (URL), show_avatar (bool, default true), role,
     * text, rating (0–5), verified (bool),
     * date (Jalali or Gregorian, shown as «۲ آبان ۱۴۰۵»), title, and
     * `schema`: null (no microdata — authored testimonials are not reviews of
     * an item), 'nested' (a schema.org Review inside the caller's Product,
     * itemprop="review") or 'standalone' with `item` = [name, url] as its
     * itemReviewed Product.
     */
    protected function reviewCardHtml(array $r): string
    {
        $name = trim($this->stringify($r['name'] ?? '')) ?: 'کاربر';
        $rating = max(0.0, min(5.0, (float) ($r['rating'] ?? 0)));
        $schema = in_array($r['schema'] ?? null, ['nested', 'standalone'], true) ? $r['schema'] : null;
        $item = is_array($r['item'] ?? null) ? $r['item'] : [];
        if ($schema === 'standalone' && trim($this->stringify($item['name'] ?? '')) === '') {
            $schema = null;
        }
        $prop = static fn(string $p): string => $schema !== null ? " itemprop=\"{$p}\"" : '';

        $avatar = trim($this->stringify($r['avatar'] ?? ''));
        $avatarHtml = !$this->flag($r['show_avatar'] ?? true) ? '' : ($avatar !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($avatar)
            ? '<img class="tb-testimonial-avatar tb-review-avatar" src="' . $this->escapeAttr($avatar) . '" alt="" loading="lazy" width="44" height="44">'
            : '<span class="tb-testimonial-avatar tb-review-avatar" aria-hidden="true">' . $this->escape(mb_substr($name, 0, 1, 'UTF-8')) . '</span>');

        $starsHtml = '';
        if ($rating > 0) {
            $shown = $this->displayNumber(rtrim(rtrim(number_format($rating, 1), '0'), '.'));
            $starsHtml = '<div class="tb-testimonial-stars tb-review-stars" role="img" aria-label="' . $this->escapeAttr("امتیاز {$shown} از ۵") . '">'
                . $this->starsHtml($rating) . '</div>'
                . ($schema !== null ? '<span itemprop="reviewRating" itemscope itemtype="https://schema.org/Rating"><meta itemprop="ratingValue" content="' . $this->escapeAttr((string) $rating) . '"><meta itemprop="bestRating" content="5"><meta itemprop="worstRating" content="1"></span>' : '');
        }

        $date = JalaliDate::parse($this->stringify($r['date'] ?? ''));
        $dateHtml = $date !== null
            ? '<time class="tb-review-date" datetime="' . sprintf('%04d-%02d-%02d', ...$date['gregorian']) . '"' . $prop('datePublished') . '>' . JalaliDate::format(...$date['jalali']) . '</time>'
            : '';
        $verifiedHtml = $this->flag($r['verified'] ?? false)
            ? '<span class="tb-review-verified">' . IconLibrary::svg('badge-check') . 'خریدار تاییدشده</span>'
            : '';
        $role = trim($this->stringify($r['role'] ?? ''));
        $title = trim($this->stringify($r['title'] ?? ''));
        $text = trim($this->stringify($r['text'] ?? ''));

        $itemReviewed = '';
        if ($schema === 'standalone') {
            $url = $this->escapeUrl($this->stringify($item['url'] ?? ''), '');
            $itemReviewed = '<span itemprop="itemReviewed" itemscope itemtype="https://schema.org/Product"><meta itemprop="name" content="' . $this->escapeAttr($item['name']) . '">'
                . ($url !== '' ? '<link itemprop="url" href="' . $url . '">' : '') . '</span>';
        }
        $product = trim($this->stringify($item['name'] ?? ''));
        $productUrl = $this->escapeUrl($this->stringify($item['url'] ?? ''), '');
        $productHtml = $product !== '' && $schema !== 'nested'
            ? '<p class="tb-review-product">' . ($productUrl !== '' ? '<a href="' . $productUrl . '">' . $this->escape($product) . '</a>' : $this->escape($product)) . '</p>'
            : '';

        $scope = $schema !== null ? ($schema === 'nested' ? ' itemprop="review"' : '') . ' itemscope itemtype="https://schema.org/Review"' : '';
        return "<article class=\"tb-testimonial-card tb-review-card\"{$scope}>"
            . $itemReviewed
            . '<div class="tb-review-head">' . $starsHtml . $dateHtml . '</div>'
            . ($title !== '' ? '<h3 class="tb-review-title"' . $prop('name') . '>' . $this->escape($title) . '</h3>' : '')
            . ($text !== '' ? '<p class="tb-testimonial-text"' . $prop('reviewBody') . '>' . $this->escape($text) . '</p>' : '')
            . $productHtml
            . '<div class="tb-testimonial-author">' . $avatarHtml
            . '<div class="tb-review-who"><div class="tb-testimonial-name"' . ($schema !== null ? ' itemprop="author" itemscope itemtype="https://schema.org/Person"><span itemprop="name">' . $this->escape($name) . '</span>' : '>' . $this->escape($name)) . '</div>'
            . ($role !== '' ? '<div class="tb-testimonial-role">' . $this->escape($role) . '</div>' : '')
            . $verifiedHtml . '</div></div>'
            . '</article>';
    }

    /**
     * Phase 3b (ADR-069): the average, star count and a Persian bar per
     * star level («۵ ستاره ۶۰٪»). $counts maps 1–5 to review counts. With
     * $aggregate the figures carry schema.org AggregateRating microdata as
     * itemprop="aggregateRating" — only inside a caller's Product scope.
     * No reviews → ''.
     *
     * @param array<int,int> $counts
     */
    protected function ratingSummaryHtml(array $counts, bool $aggregate = false): string
    {
        $total = 0;
        $sum = 0;
        for ($star = 1; $star <= 5; $star++) {
            $n = max(0, (int) ($counts[$star] ?? 0));
            $total += $n;
            $sum += $n * $star;
        }
        if ($total === 0) {
            return '';
        }
        $avg = round($sum / $total, 1);
        $avgText = $this->displayNumber(number_format($avg, 1));
        $rows = '';
        for ($star = 5; $star >= 1; $star--) {
            $n = max(0, (int) ($counts[$star] ?? 0));
            $pct = (int) round($n / $total * 100);
            $rows .= '<li class="tb-rating-row">'
                . '<span class="tb-rating-row-label">' . $this->displayNumber($star) . ' ستاره</span>'
                . '<span class="tb-rating-bar" aria-hidden="true"><span style="width:' . $pct . '%"></span></span>'
                . '<span class="tb-rating-row-pct">' . $this->displayNumber($pct . '%') . '<span class="tb-visually-hidden"> (' . $this->displayNumber($n) . ' نظر)</span></span>'
                . '</li>';
        }
        $micro = $aggregate
            ? '<span itemprop="aggregateRating" itemscope itemtype="https://schema.org/AggregateRating"><meta itemprop="ratingValue" content="' . $avg . '"><meta itemprop="reviewCount" content="' . $total . '"><meta itemprop="bestRating" content="5"><meta itemprop="worstRating" content="1"></span>'
            : '';
        return '<div class="tb-rating-summary">' . $micro
            . '<div class="tb-rating-score"><span class="tb-rating-average">' . $avgText . '</span>'
            . '<div class="tb-review-stars" role="img" aria-label="' . $this->escapeAttr("میانگین {$avgText} از ۵") . '">' . $this->starsHtml($avg) . '</div>'
            . '<span class="tb-rating-total">از ' . $this->displayNumber($total) . ' نظر</span></div>'
            . '<ul class="tb-rating-rows" aria-label="توزیع امتیازها">' . $rows . '</ul>'
            . '</div>';
    }

    /** The card's call to action — see productCard(). */
    private function productActionHtml(array $p, ?string $stock, string $urlAttr, string $title): string
    {
        $cartIcon = $this->iconHtml('shopping-cart');
        if ($stock === 'out') {
            return '<span class="tb-btn tb-product-add is-disabled" aria-disabled="true">ناموجود</span>';
        }
        if (!empty($p['needs_options'])) {
            return "<a href=\"{$urlAttr}\" class=\"tb-btn tb-btn-secondary tb-product-add\">انتخاب گزینه‌ها</a>";
        }
        $cart = $this->cartEndpoints();
        $productId = trim($this->stringify($p['product_id'] ?? ''));
        if ($cart === null || !preg_match('/^\d{1,20}$/', $productId)) {
            return "<a href=\"{$urlAttr}\" class=\"tb-btn tb-btn-primary tb-product-add\">{$cartIcon}<span>افزودن به سبد خرید</span></a>";
        }
        $csrf = $this->siteEndpoints()['csrf'] ?? null;
        $config = $this->escapeAttr(json_encode(array_diff_key($cart, ['count' => 1]), JSON_UNESCAPED_SLASHES));
        return '<form class="tb-product-add-form" method="post" action="' . $this->escapeAttr($cart['add']) . '" data-tb-cart="' . $config . '">'
            . (is_string($csrf) && $csrf !== '' ? '<input type="hidden" name="_token" value="' . $this->escapeAttr($csrf) . '">' : '')
            . '<input type="hidden" name="product_id" value="' . $productId . '"><input type="hidden" name="quantity" value="1">'
            . '<button type="submit" class="tb-btn tb-btn-primary tb-product-add" data-tb-add-to-cart data-open-cart data-product-id="' . $productId . '" aria-label="' . $this->escapeAttr('افزودن «' . $title . '» به سبد خرید') . '">'
            . $cartIcon . '<span>افزودن به سبد خرید</span></button></form>'
            . $this->cartAssets();
    }

    /**
     * Phase 2 (ADR-067): the one blog card — category pill, title, excerpt,
     * author avatar (or initial), Persian date and reading time.
     *
     * Keys: title, url, image, excerpt, date (display text), date_iso,
     * reading_minutes, category, category_url, author, author_avatar.
     */
    protected function blogCardHtml(array $p): string
    {
        $title = (string) ($p['title'] ?? '');
        $url = $this->escapeUrl($this->linkValue($p['url'] ?? '#'), '#');
        $img = $this->imageWithFallback($this->mediaSrc($p['image'] ?? ''), $title, 'aspect-ratio:16/10;', $this->iconHtml('file-text'));
        $category = trim((string) ($p['category'] ?? ''));
        $catHtml = $category !== ''
            ? '<a class="tb-blog-card-cat" href="' . $this->escapeUrl((string) ($p['category_url'] ?? '#'), '#') . '">' . $this->escape($category) . '</a>'
            : '';
        $excerpt = trim((string) ($p['excerpt'] ?? ''));
        $author = trim((string) ($p['author'] ?? ''));
        $avatar = trim((string) ($p['author_avatar'] ?? ''));
        $avatarHtml = $avatar !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($avatar)
            ? '<img class="tb-blog-card-avatar" src="' . $this->escapeAttr($avatar) . '" alt="" loading="lazy" width="32" height="32">'
            : ($author !== '' ? '<span class="tb-blog-card-avatar tb-blog-card-avatar--initial" aria-hidden="true">' . $this->escape(mb_substr($author, 0, 1)) . '</span>' : '');
        $minutes = max(0, (int) ($p['reading_minutes'] ?? 0));
        $date = trim((string) ($p['date'] ?? ''));
        $info = [];
        if ($date !== '') {
            $iso = trim((string) ($p['date_iso'] ?? ''));
            $info[] = '<time' . ($iso !== '' ? ' datetime="' . $this->escapeAttr($iso) . '"' : '') . '>' . $this->escape($this->displayNumber($date)) . '</time>';
        }
        if ($minutes > 0) {
            $info[] = '<span class="tb-blog-card-read">' . $this->iconHtml('clock') . ' ' . $this->displayNumber($minutes) . ' دقیقه مطالعه</span>';
        }

        return '<article class="tb-blog-card">'
            . "<a href=\"{$url}\" class=\"tb-blog-card-media\" tabindex=\"-1\" aria-hidden=\"true\">{$img}</a>"
            . '<div class="tb-blog-card-body">'
            . ($catHtml !== '' ? "<div class=\"tb-blog-card-cats\">{$catHtml}</div>" : '')
            . "<h3 class=\"tb-blog-card-title\"><a href=\"{$url}\">" . $this->escape($title) . '</a></h3>'
            . ($excerpt !== '' ? '<p class="tb-blog-card-excerpt">' . $this->escape($excerpt) . '</p>' : '')
            . (($author !== '' || $info !== []) ? '<div class="tb-blog-card-meta">'
                . ($author !== '' ? '<span class="tb-blog-card-author">' . $avatarHtml . '<span>' . $this->escape($author) . '</span></span>' : '')
                . ($info !== [] ? '<span class="tb-blog-card-info">' . implode('<span aria-hidden="true">·</span>', $info) . '</span>' : '')
                . '</div>' : '')
            . '</div></article>';
    }

    /** Renders a block's blog cards as grid, list or carousel. */
    protected function blogCardsLayout(array $cards, array $props, string $id, string $title): string
    {
        $layout = $props['layout'] ?? 'grid';
        $layout = in_array($layout, ['grid', 'list', 'slider'], true) ? $layout : 'grid';
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $subHtml  = $subtitle !== '' ? "<p class=\"tb-section-subtitle\" style=\"margin-top:-0.5rem;margin-bottom:1.75rem;text-align:center;color:var(--tb-text-muted);\">{$subtitle}</p>" : '';
        $titleHtml = $title !== '' ? "<h2 class=\"tb-heading tb-section-title\">{$title}</h2>{$subHtml}" : '';
        if ($layout === 'slider') {
            $body = $this->renderCarousel($cards, $id . '-track', $this->flag($props['autoplay'] ?? true), (int) ($props['interval'] ?? 5000), 'tb-blog-slider', ['desktop' => 3, 'tablet' => 2, 'mobile' => 1], options: ['label' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')]);
        } else {
            $body = '<div class="tb-grid ' . ($layout === 'list' ? 'tb-grid-cols-1 tb-blog-list' : 'tb-grid-cols-3') . ' tb-gap-lg tb-blog-grid">' . implode('', $cards) . '</div>';
        }
        return "<div id=\"tb-{$id}\" class=\"tb-blog-posts\">{$titleHtml}{$body}</div>";
    }

    /**
     * Canonical (shared) Product Slider. This package has no database
     * access by design — real product data is always a host concern
     * (customer-site's ThemeCanvasRenderer::renderProductSlider()
     * overrides this with a real Product query). Rendering a small,
     * realistic Persian demo fixture here — rather than an empty div —
     * closes a real, confirmed defect: the shared package previously had
     * NO renderer for this type at all, so saas-platform's own admin
     * preview showed nothing when this block was selected, while
     * customer-site's real render worked — a genuine preview/runtime
     * parity gap. `source`/`category_id`/`manual_ids` are accepted here
     * only for schema/serialization compatibility with the host's real
     * renderer; this canonical version intentionally ignores them and
     * always shows the demo fixture, since it has nothing real to filter.
     */
    protected function renderProductSlider(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? 'محصولات منتخب');

        $demo = [
            ['title' => 'کیف چرم دست‌دوز', 'price' => 1250000, 'original' => 1590000, 'badge' => 'تخفیف', 'stock' => 'موجود'],
            ['title' => 'ساعت هوشمند مدل ایکس', 'price' => 3450000, 'original' => null, 'badge' => 'جدید', 'stock' => 'موجود'],
            ['title' => 'هدفون بی‌سیم پرومکس', 'price' => 890000, 'original' => 1100000, 'badge' => null, 'stock' => 'تنها ۳ عدد باقی مانده'],
        ];

        $cards = [];
        foreach ($demo as $i => $p) {
            $cards[] = $this->productCard($this->demoProductCard($p, $i));
        }

        $titleHtml = $title ? "<h2 class=\"tb-heading tb-section-title\">{$title}</h2>" : '';
        $carousel = $this->renderCarousel(
            $cards,
            $id,
            (bool) ($props['autoplay'] ?? true),
            (int) ($props['interval'] ?? 5000),
            'tb-module-products',
            ['desktop' => (int) ($props['columns'] ?? 3), 'tablet' => 2, 'mobile' => 1],
            true,
            false,
            false,
            [],
            // Phase 9 / Step 2 opted this caller into the shared asset;
            // every caller has emitted it since this phase deleted the
            // per-instance inline controller, so the opt-in is now a
            // no-op kept for call-site compatibility.
            ['script' => 'shared', 'label' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')]
        );

        return "<div id=\"tb-{$id}-wrap\" class=\"tb-module-products tb-section\">
            <div class=\"tb-container\">{$titleHtml}{$carousel}</div>
        </div>";
    }

    /** Phase 2 (ADR-067): a Builder-preview demo product as productCard() data. */
    private function demoProductCard(array $p, int $i): array
    {
        $ratings = [[4.6, 128], [4.2, 37], [4.8, 412], [3.9, 18]];
        return [
            'title' => $p['title'],
            'image' => '',
            'url' => '#',
            'price' => (float) $p['price'],
            'original' => $p['original'] !== null ? (float) $p['original'] : null,
            'price_html' => $this->displayToman($p['price']),
            'original_html' => $p['original'] !== null ? $this->displayToman($p['original']) : null,
            'badge' => in_array($p['badge'], ['تخفیف', 'جدید'], true) ? null : $p['badge'],
            'is_new' => $p['badge'] === 'جدید',
            'stock' => str_contains((string) $p['stock'], 'باقی') ? 'low' : 'in',
            'stock_label' => $p['stock'],
            'rating' => $ratings[$i % 4][0],
            'reviews' => $ratings[$i % 4][1],
        ];
    }

    /**
     * Canonical (shared) Product Grid. Real bug found via a full-page     * Playwright screenshot pass (Commercial Productization phase):
     * `product_grid` is a real registered ECOMMERCE type with no canonical
     * renderer at all — every use of it on saas-platform's own admin
     * preview fell through to renderFallback(), which dumps
     * json_encode($props) as raw visible text (exactly the stray
     * `{"columns":4,"limit":8}`-shaped text found sitting in the middle of
     * the real rendered home page). customer-site already has a real,
     * working Product-bound override (App\Services\ThemeBuilder\
     * BlockRenderer::renderProductGrid()) — this canonical version only
     * closes the admin-preview gap, same demo-fixture convention as
     * renderProductSlider()/renderCategorySlider() above.
     */
    protected function renderProductGrid(array $props, string $inner, string $id): string
    {
        $columns = max(2, min(4, (int) ($props['columns'] ?? 4)));

        $demo = [
            ['title' => 'کیف چرم دست‌دوز', 'price' => 1250000, 'original' => 1590000, 'badge' => 'تخفیف', 'stock' => 'موجود'],
            ['title' => 'ساعت هوشمند مدل ایکس', 'price' => 3450000, 'original' => null, 'badge' => 'جدید', 'stock' => 'موجود'],
            ['title' => 'هدفون بی‌سیم پرومکس', 'price' => 890000, 'original' => 1100000, 'badge' => null, 'stock' => 'تنها ۳ عدد باقی مانده'],
            ['title' => 'کفش ورزشی طرح رانینگ', 'price' => 1680000, 'original' => null, 'badge' => null, 'stock' => 'موجود'],
        ];

        $cards = [];
        foreach ($demo as $i => $p) {
            $cards[] = $this->productCard($this->demoProductCard($p, $i));
        }

        return "<div id=\"tb-{$id}\" class=\"tb-grid tb-grid-cols-{$columns} tb-gap-md tb-product-grid-wrap\">" . implode('', $cards) . "</div>";
    }

    /**
     * Canonical (shared) `video`. Same audit-found class of bug as
     * renderProductGrid() above (registered type, no canonical renderer,
     * silent json_encode($props) text dump) — customer-site already has a
     * real, working override (real <video>, real empty-state message).
     * Mirrored here exactly (same empty-state copy) rather than fabricated
     * "demo" video content: this package has no real local video asset,
     * and inventing one (e.g. relabeling a static image as .mp4) would be
     * a worse defect than an honest, clearly-labeled empty state — see the
     * Commercial Productization phase's own report for this explicit
     * scope decision.
     */
    protected function renderVideo(array $props, string $inner, string $id): string
    {
        // Phase 0.2c: src/poster go through escapeUrl() (a javascript: or
        // data: URL is refused), a non-string value (an unresolved
        // {media_id}) counts as absent instead of raising an array-to-
        // string error, and the switches read through flag() so a legacy
        // "false" string is false.
        $url = $this->escapeUrl(trim($this->stringify($props['url'] ?? '')), '');
        if ($url === '') {
            return "<div id=\"tb-{$id}\" class=\"tb-video tb-empty-state\"><p class=\"tb-text\">ویدیویی انتخاب نشده است.</p></div>";
        }

        $poster   = $this->escapeUrl(trim($this->stringify($props['poster'] ?? '')), '');
        $caption  = $this->escape($props['caption'] ?? '');
        $autoplay = $this->flag($props['autoplay'] ?? false);
        $loop     = $this->flag($props['loop'] ?? false);
        $controls = $this->flag($props['controls'] ?? true);

        $attrs = [];
        if ($controls) $attrs[] = 'controls';
        if ($autoplay) $attrs[] = 'autoplay muted playsinline';
        if ($loop) $attrs[] = 'loop';
        $attrStr = implode(' ', $attrs);
        $posterAttr = $poster !== '' ? ' poster="' . $poster . '"' : '';
        $captionHtml = $caption ? "<figcaption class=\"tb-video-caption\">{$caption}</figcaption>" : '';

        return "<figure id=\"tb-{$id}\" class=\"tb-video\">
            <video src=\"" . $url . "\"{$posterAttr} {$attrStr} style=\"width:100%;border-radius:0.5rem;display:block;\"></video>
            {$captionHtml}
        </figure>";
    }

    /** Canonical `cart_icon` — same audit-found gap class as renderVideo() above. */
    protected function renderCartIcon(array $props, string $inner, string $id): string
    {
        $count = (int) ($props['count'] ?? 0);
        $badge = $count > 0 ? "<span class=\"tb-cart-icon-badge\">" . $this->displayNumber($count) . "</span>" : '';
        return "<a href=\"/cart\" id=\"tb-{$id}\" class=\"tb-cart-icon\" aria-label=\"سبد خرید\" style=\"position:relative;display:inline-flex;\">" . $this->iconHtml('shopping-cart') . "{$badge}</a>";
    }

    /**
     * Canonical `add_to_cart`. `product_id` is empty by design here (same
     * "will show once available" rule the seeder's own docblock already
     * applies to every dynamic/tenant-data type) — a real add-to-cart POST
     * needs a real host cart service this shared package cannot have.
     */
    protected function renderAddToCart(array $props, string $inner, string $id): string
    {
        $text = $this->escape($props['text'] ?? 'افزودن به سبد');
        $productId = trim((string) ($props['product_id'] ?? ''));
        $disabledAttr = $productId === '' ? ' disabled aria-disabled="true"' : '';
        return "<button type=\"button\" id=\"tb-{$id}\" class=\"tb-btn tb-btn-primary tb-add-to-cart\"{$disabledAttr}>{$text}</button>";
    }

    /**
     * Canonical `language_switcher`. customer-site overrides this with its
     * real <x-language-switcher> component (real SetLocale middleware +
     * lang.switch route) — this package has no such host-specific i18n
     * system, so the canonical preview shows a plain, honest single-
     * language label rather than fabricating a working switcher with
     * nothing behind it.
     */
    protected function renderLanguageSwitcher(array $props, string $inner, string $id): string
    {
        return "<div id=\"tb-{$id}\" class=\"tb-language-switcher\"><span class=\"tb-language-switcher-current\">فارسی</span></div>";
    }

    /**
     * Canonical (shared) Category Slider — new type, was entirely absent
     * from the registry before this change. Demo-fixture-based for the
     * same reason as renderProductSlider() above; customer-site overrides
     * this with a real ProductCategory query (real name + real product
     * count per category).
     */
    protected function renderCategorySlider(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? 'دسته‌بندی‌ها');
        $layout = ($props['layout'] ?? 'carousel') === 'grid' ? 'grid' : 'carousel';
        $columns = max(2, min(6, (int) ($props['columns'] ?? 4)));

        $demo = [
            ['name' => 'پوشاک', 'count' => 128, 'icon' => 'shirt'],
            ['name' => 'دیجیتال و لوازم الکترونیکی', 'count' => 76, 'icon' => 'smartphone'],
            ['name' => 'خانه و آشپزخانه', 'count' => 54, 'icon' => 'house'],
            ['name' => 'زیبایی و سلامت', 'count' => 39, 'icon' => 'sparkles'],
        ];

        $cards = [];
        foreach ($demo as $c) {
            $cards[] = "<a href=\"#\" class=\"tb-category-card\" style=\"display:block;text-align:center;padding:1.5rem 1rem;border:1px solid var(--tb-border, #e5e7eb);border-radius:.75rem;text-decoration:none;color:inherit;\">
                <div class=\"tb-category-card-icon\" style=\"font-size:2rem;margin-bottom:.5rem;\">" . $this->iconHtml($c['icon']) . "</div>
                <div class=\"tb-category-name\" style=\"font-weight:700;\">" . $this->escape($c['name']) . "</div>
                <div class=\"tb-category-count\" style=\"font-size:.8rem;color:var(--tb-text-muted, #6b7280);margin-top:.2rem;\">" . $this->displayNumber($c['count']) . " محصول</div>
            </a>";
        }

        $titleHtml = $title ? "<h2 class=\"tb-heading tb-section-title\">{$title}</h2>" : '';

        $body = $layout === 'grid'
            ? "<div class=\"tb-grid tb-grid-cols-{$columns} tb-gap-md\">" . implode('', $cards) . "</div>"
            : $this->renderCarousel($cards, $id . '-track', (bool) ($props['autoplay'] ?? true), (int) ($props['interval'] ?? 5000), 'tb-category-slider', ['desktop' => $columns, 'tablet' => max(2, (int) round($columns / 2)), 'mobile' => 1], options: ['label' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')]);

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">{$titleHtml}{$body}</div>
        </div>";
    }

    protected function renderProcessSteps(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');

        $rawSteps = $props['steps'] ?? '[]';
        $steps    = is_array($rawSteps) ? $rawSteps : (json_decode($rawSteps, true) ?? []);

        $headerHtml = ($title || $subtitle) ? "<div class=\"tb-features-section-header\">
            " . ($title ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '') . "
            " . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "
        </div>" : '';

        $stepItems = [];
        foreach ($steps as $s) {
            $num   = $this->escape($s['number'] ?? '');
            $stitle = $this->escape($s['title'] ?? '');
            $stext  = $this->escape($s['text'] ?? '');
            $stepItems[] = "<div class=\"tb-step-item\">
                <div class=\"tb-step-number\">{$num}</div>
                <h3 class=\"tb-step-title\">{$stitle}</h3>
                <p class=\"tb-step-text\">{$stext}</p>
            </div>";
        }

        $cols = min(4, max(1, count($steps)));

        return "<div id=\"tb-{$id}\" class=\"tb-process-steps tb-section\">
            <div class=\"tb-container\">{$headerHtml}
                <div class=\"tb-grid tb-grid-cols-{$cols} tb-gap-md tb-steps-grid\">" . implode('', $stepItems) . "</div>
            </div>
        </div>";
    }

    /**
     * Commercial Productization fase-2: Timeline was a real, confirmed gap
     * (no registry entry, no renderer at all) found during the 22-element
     * Builder audit. Supports vertical (default) and horizontal layout,
     * per-item icon OR image (never both empty-broken — falls back to the
     * step index), an optional CTA link per item, and an honest empty
     * placeholder when no items are configured (never a blank section).
     */
    protected function renderTimeline(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $layout   = ($props['layout'] ?? 'vertical') === 'horizontal' ? 'horizontal' : 'vertical';

        $rawItems = $props['items'] ?? '[]';
        $items    = is_array($rawItems) ? $rawItems : (json_decode($rawItems, true) ?? []);

        $headerHtml = ($title || $subtitle) ? "<div class=\"tb-features-section-header\">
            " . ($title ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '') . "
            " . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "
        </div>" : '';

        if (empty($items)) {
            return "<div id=\"tb-{$id}\" class=\"tb-timeline tb-timeline-{$layout} tb-section\">
                <div class=\"tb-container\">{$headerHtml}
                    <div class=\"tb-timeline-empty\">هنوز رویدادی برای این خط زمانی ثبت نشده است.</div>
                </div>
            </div>";
        }

        $nodes = [];
        foreach ($items as $index => $it) {
            $date  = $this->escape($it['date'] ?? '');
            $itemTitle = $this->escape($it['title'] ?? '');
            $text  = $this->escape($it['text'] ?? '');
            $icon  = $this->iconHtml($it['icon'] ?? '');
            $image = $this->mediaSrc($it['image'] ?? '');
            $linkLabel = $this->escape($it['link_label'] ?? '');
            $linkUrl   = $this->linkHref($it['link_url'] ?? '', '');

            $mediaHtml = $image !== ''
                ? $this->imageWithFallback($image, $itemTitle, 'width:64px;height:64px;border-radius:50%;', $icon !== '' ? $icon : '')
                : "<div class=\"tb-timeline-marker\">" . ($icon !== '' ? $icon : ($index + 1)) . "</div>";

            $ctaHtml = ($linkLabel !== '' && $linkUrl !== '')
                ? "<a href=\"{$linkUrl}\" class=\"tb-timeline-cta\">{$linkLabel}</a>"
                : '';

            $nodes[] = "<div class=\"tb-timeline-item\">
                <div class=\"tb-timeline-marker-wrap\">{$mediaHtml}</div>
                <div class=\"tb-timeline-content\">
                    " . ($date ? "<span class=\"tb-timeline-date\">{$date}</span>" : '') . "
                    <h3 class=\"tb-timeline-title\">{$itemTitle}</h3>
                    " . ($text ? "<p class=\"tb-timeline-text\">{$text}</p>" : '') . "
                    {$ctaHtml}
                </div>
            </div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-timeline tb-timeline-{$layout} tb-section\">
            <div class=\"tb-container\">{$headerHtml}
                <div class=\"tb-timeline-track\">" . implode('', $nodes) . "</div>
            </div>
        </div>";
    }

    protected function renderTeamCards(array $props, string $inner, string $id): string
    {
        $title   = $this->escape($props['title'] ?? 'تیم ما');
        $columns = max(2, min(4, (int) ($props['columns'] ?? 3)));

        $rawMembers = $props['members'] ?? '[]';
        $members    = is_array($rawMembers) ? $rawMembers : (json_decode($rawMembers, true) ?? []);

        $titleHtml = "<div class=\"tb-features-section-header\"><h2 class=\"tb-features-section-title\">{$title}</h2></div>";

        $cards = [];
        foreach ($members as $m) {
            $name  = $this->escape($m['name'] ?? '');
            $role  = $this->escape($m['role'] ?? '');
            $bio   = $this->escape($m['bio'] ?? '');
            $img   = $this->escapeAttr($m['image'] ?? '');
            $avatarHtml = $img
                ? "<img src=\"{$img}\" alt=\"{$name}\" class=\"tb-team-avatar\">"
                : "<div class=\"tb-team-avatar-placeholder\">" . mb_substr($name, 0, 1) . "</div>";
            $cards[] = "<div class=\"tb-team-member\">
                {$avatarHtml}
                <h3 class=\"tb-team-name\">{$name}</h3>
                <p class=\"tb-team-role\">{$role}</p>
                " . ($bio ? "<p class=\"tb-team-bio\">{$bio}</p>" : '') . "
            </div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">{$titleHtml}
                <div class=\"tb-grid tb-grid-cols-{$columns} tb-gap-md\">" . implode('', $cards) . "</div>
            </div>
        </div>";
    }

    protected function renderSkillsBars(array $props, string $inner, string $id): string
    {
        $title  = $this->escape($props['title'] ?? 'مهارت‌ها');

        $rawSkills = $props['skills'] ?? '[]';
        $skills    = is_array($rawSkills) ? $rawSkills : (json_decode($rawSkills, true) ?? []);

        $bars = [];
        foreach ($skills as $s) {
            $name    = $this->escape($s['name'] ?? '');
            $percent = max(0, min(100, (int) ($s['percent'] ?? 0)));
            $bars[] = "<div class=\"tb-skill-item\">
                <div class=\"tb-skill-header\"><span>{$name}</span><span>{$percent}٪</span></div>
                <div class=\"tb-skill-bar-track\">
                    <div class=\"tb-skill-bar-fill\" style=\"width:{$percent}%;\" data-width=\"{$percent}\"></div>
                </div>
            </div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-skills tb-section\">
            <div class=\"tb-container\">
                <h2 class=\"tb-features-section-title\">{$title}</h2>
                <div class=\"tb-skills-list\">" . implode('', $bars) . "</div>
            </div>
        </div>";
    }

    /**
     * Universal Multipurpose Slider Overhaul: fixes a real schema/renderer
     * mismatch found during audit — this canonical (static-grid) renderer
     * DID honor `columns`, but the customer-site host override that made
     * it a real carousel silently dropped `columns` entirely (always one
     * card per slide). Both `mode: 'static'` and `mode: 'carousel'` now
     * honor `columns` identically via renderCarousel()'s itemsPerView, so
     * there is exactly one place columns-per-breakpoint logic lives.
     * Backward-compatible: no `mode` prop → 'carousel' (matches the
     * previously-shipped host behavior everyone already sees live),
     * existing `columns`/`items` content renders unchanged either way.
     */
    protected function renderTestimonialsSlider(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? 'نظرات مشتریان');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $columns  = max(1, min(3, (int) ($props['columns'] ?? 3)));
        $mode     = in_array($props['mode'] ?? 'carousel', ['static', 'carousel'], true) ? ($props['mode'] ?? 'carousel') : 'carousel';

        $rawItems = $props['items'] ?? '[]';
        $items    = is_array($rawItems) ? $rawItems : (json_decode($rawItems, true) ?? []);

        // Phase 3b (ADR-069): every card is reviewCardHtml() — SVG stars,
        // verified-buyer badge, Jalali date, avatar or initial. Authored
        // testimonials carry no Review microdata: they review no item, and
        // reviews of the site's own business are not eligible.
        $cards = [];
        $counts = [];
        foreach ($items as $t) {
            if (!is_array($t)) {
                continue;
            }
            $rating = max(0, min(5, (int) ($t['rating'] ?? 5)));
            if ($rating > 0) {
                $counts[$rating] = ($counts[$rating] ?? 0) + 1;
            }
            $cards[] = $this->reviewCardHtml([
                'name' => $t['name'] ?? '',
                'avatar' => $t['avatar'] ?? $t['image'] ?? '',
                'role' => implode(' · ', array_filter([trim($this->stringify($t['role'] ?? '')), trim($this->stringify($t['company'] ?? ''))])),
                'text' => $t['text'] ?? '',
                'rating' => $rating,
                'verified' => $t['verified'] ?? false,
                'date' => $t['date'] ?? '',
            ]);
        }
        $summary = $this->flag($props['show_summary'] ?? false) ? $this->ratingSummaryHtml($counts) : '';

        if (empty($cards)) {
            return "<div id=\"tb-{$id}\" class=\"tb-testimonials tb-section\"><div class=\"tb-container\"><h2 class=\"tb-features-section-title\">{$title}</h2></div></div>";
        }

        $body = $mode === 'static'
            ? "<div class=\"tb-testimonials-grid cols-{$columns}\">" . implode('', $cards) . "</div>"
            : $this->renderCarousel(
                $cards,
                $id . '-track',
                (bool) ($props['autoplay'] ?? true),
                (int) ($props['interval'] ?? 5000),
                'tb-testimonials-slider',
                ['desktop' => $columns, 'tablet' => max(1, min(2, $columns)), 'mobile' => 1],
                options: ['label' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')]
            );

        $subHtml = $subtitle !== '' ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '';
        return "<div id=\"tb-{$id}\" class=\"tb-testimonials tb-section\">
            <div class=\"tb-container\">
                <div class=\"tb-testimonials-header\"><h2 class=\"tb-features-section-title\">{$title}</h2>{$subHtml}</div>
                {$summary}
                {$body}
            </div>
        </div>";
    }

    protected function renderTrustBadges(array $props, string $inner, string $id): string
    {
        $bg = $this->escapeAttr($this->cssColor($props['background'] ?? null, 'var(--tb-surface, #f8fafc)'));

        $rawBadges = $props['badges'] ?? '[]';
        $badges    = is_array($rawBadges) ? $rawBadges : (json_decode($rawBadges, true) ?? []);

        $items = [];
        foreach ($badges as $b) {
            $icon  = $this->iconHtml($b['icon'] ?? 'badge-check');
            $btitle = $this->escape($b['title'] ?? '');
            $btext  = $this->escape($b['text'] ?? '');
            $items[] = "<div class=\"tb-trust-badge\">
                <span class=\"tb-trust-icon\">{$icon}</span>
                <div>
                    <p class=\"tb-trust-info-title\">{$btitle}</p>
                    <p class=\"tb-trust-info-text\">{$btext}</p>
                </div>
            </div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-trust-badges\" style=\"background:{$bg};\">
            <div class=\"tb-container\">
                <div class=\"tb-trust-grid\">" . implode('', $items) . "</div>
            </div>
        </div>";
    }

    protected function renderPricingCards(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? 'پلن‌های ما');
        $subtitle = $this->escape($props['subtitle'] ?? '');

        $rawPlans = $props['plans'] ?? '[]';
        $plans    = is_array($rawPlans) ? $rawPlans : (json_decode($rawPlans, true) ?? []);

        $colCount = min(4, max(1, count($plans)));
        $headerHtml = "<div class=\"tb-pricing-header\">
            <h2 class=\"tb-features-section-title\">{$title}</h2>
            " . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "
        </div>";

        // Phase 3b (ADR-069): the monthly / yearly switch shows only when it
        // is on and some plan has a yearly price; plans without one keep
        // their monthly price in both modes. Both prices are in the markup
        // (yearly `hidden`), so without JavaScript the monthly ones show.
        $plans = array_values(array_filter($plans, 'is_array'));
        $hasYearly = false;
        foreach ($plans as $p) {
            $hasYearly = $hasYearly || trim($this->stringify($p['price_yearly'] ?? '')) !== '';
        }
        $toggle = $hasYearly && $this->flag($props['billing_toggle'] ?? true);
        $toggleHtml = '';
        if ($toggle) {
            $pill = trim($this->stringify($props['yearly_discount_label'] ?? ''));
            $toggleHtml = '<div class="tb-billing-toggle" role="group" aria-label="دورهٔ پرداخت">'
                . '<button type="button" class="tb-billing-option is-active" data-tb-billing="monthly" aria-pressed="true">ماهانه</button>'
                . '<button type="button" class="tb-billing-option" data-tb-billing="yearly" aria-pressed="false">سالانه'
                . ($pill !== '' ? '<span class="tb-billing-pill">' . $this->escape($this->displayNumber($pill)) . '</span>' : '')
                . '</button></div>';
        }

        $cards = [];
        foreach ($plans as $pi => $p) {
            $name      = $this->escape($p['name'] ?? '');
            $price     = $this->escape($this->displayNumber($p['price'] ?? ''));
            $period    = $this->escape($p['period'] ?? '');
            $badge     = trim($this->stringify($p['badge'] ?? ''));
            $highlight = $this->flag($p['highlight'] ?? false);
            $ctaText   = $this->escape($p['cta_text'] ?? 'انتخاب');
            $ctaUrl    = $this->linkHref($p['cta_url'] ?? '#', '#');
            $rawFeat   = $p['features'] ?? [];
            $features  = is_array($rawFeat) ? $rawFeat : (json_decode((string) $rawFeat, true) ?? []);
            $hlClass   = $highlight ? ' highlighted' : '';

            // The popular plan wears a ribbon on the card edge; any other
            // badge stays the shared Badge primitive.
            $badgeHtml = $highlight
                ? '<div class="tb-plan-ribbon">' . $this->escape($this->displayNumber($badge !== '' ? $badge : 'محبوب‌ترین')) . '</div>'
                : ($badge !== '' ? "<div class=\"tb-plan-badge-wrap\">" . $this->badgeHtml($badge, 'primary', 'md') . "</div>" : '');

            $yearly = trim($this->stringify($p['price_yearly'] ?? ''));
            if ($toggle && $yearly !== '') {
                $yearlyPeriod = $this->escape(trim($this->stringify($p['period_yearly'] ?? '')) ?: '/ سال');
                $priceHtml = "<div class=\"tb-plan-price\" data-tb-cycle=\"monthly\">{$price}</div><p class=\"tb-plan-period\" data-tb-cycle=\"monthly\">{$period}</p>"
                    . '<div class="tb-plan-price" data-tb-cycle="yearly" hidden>' . $this->escape($this->displayNumber($yearly)) . '</div>'
                    . "<p class=\"tb-plan-period\" data-tb-cycle=\"yearly\" hidden>{$yearlyPeriod}</p>";
            } else {
                $priceHtml = "<div class=\"tb-plan-price\">{$price}</div><p class=\"tb-plan-period\">{$period}</p>";
            }

            $featureHtml = '';
            foreach ($features as $fi => $f) {
                // Canvas saves {text, included, tooltip}; a bare string is
                // legacy data and counts as included.
                $f = is_array($f) ? $f : ['text' => $f];
                $text = trim($this->stringify($f['text'] ?? ''));
                if ($text === '') {
                    continue;
                }
                $included = $this->flag($f['included'] ?? true);
                $tip = trim($this->stringify($f['tooltip'] ?? ''));
                $tipId = "tb-{$id}-tip-{$pi}-{$fi}";
                $tipHtml = $tip !== ''
                    ? '<span class="tb-tip"><button type="button" class="tb-tip-trigger" aria-label="' . $this->escapeAttr('توضیح «' . $text . '»') . '" aria-describedby="' . $tipId . '">' . IconLibrary::svg('info') . '</button>'
                    . '<span class="tb-tip-bubble" role="tooltip" id="' . $tipId . '">' . $this->escape($this->displayNumber($tip)) . '</span></span>'
                    : '';
                $featureHtml .= '<li class="tb-plan-feature ' . ($included ? 'is-included' : 'is-excluded') . '">'
                    . '<span class="tb-plan-feature-icon">' . IconLibrary::svg($included ? 'check' : 'x') . '</span>'
                    . '<span class="tb-plan-feature-text">' . $this->escape($this->displayNumber($text))
                    . ($included ? '' : '<span class="tb-visually-hidden"> (در این پلن نیست)</span>') . '</span>'
                    . $tipHtml . '</li>';
            }

            $cards[] = "<div class=\"tb-pricing-card{$hlClass}\">
                {$badgeHtml}
                <p class=\"tb-plan-name\">{$name}</p>
                {$priceHtml}
                <ul class=\"tb-plan-features\">{$featureHtml}</ul>
                <a href=\"{$ctaUrl}\" class=\"tb-btn " . ($highlight ? 'tb-btn-primary' : 'tb-btn-secondary') . "\" style=\"width:100%;text-align:center;\">{$ctaText}</a>
            </div>";
        }

        $tips = str_contains(implode('', $cards), 'tb-tip-trigger');
        return "<div id=\"tb-{$id}\" class=\"tb-pricing-cards tb-section\"" . ($toggle || $tips ? ' data-tb-pricing' : '') . ">
            <div class=\"tb-container\">{$headerHtml}{$toggleHtml}
                <div class=\"tb-pricing-grid cols-{$colCount}\">" . implode('', $cards) . "</div>
            </div>
        </div>" . ($toggle || $tips ? $this->pricingAssets() : '');
    }

    /** Phase 3b (ADR-069): blocks/pricing.js — once per render. */
    private function pricingAssets(): string
    {
        if ($this->pricingAssetsEmitted) {
            return '';
        }
        $js = @file_get_contents(ThemeRuntimeServiceProvider::pricingScriptPath());
        if (!is_string($js) || $js === '') {
            throw new \RuntimeException('Theme runtime packaging fault: pricing.js is missing.');
        }
        $this->pricingAssetsEmitted = true;
        return '<script data-tb-block-asset="pricing">' . $js . '</script>';
    }

    protected function renderNewsletterForm(array $props, string $inner, string $id): string
    {
        $title      = $this->escape($props['title'] ?? 'در خبرنامه عضو شوید');
        $subtitle   = $this->escape($props['subtitle'] ?? '');
        $placeholder = $this->escapeAttr($props['placeholder'] ?? 'ایمیل یا شماره موبایل');
        $btnText    = $this->escape($props['button_text'] ?? 'عضویت');
        // Commercial Productization fase-3: same class of bug as
        // renderHeroGradient() — a hardcoded generic-indigo default
        // independent of the Theme's own --tb-primary.
        $bg         = $this->escapeAttr($this->cssColor($props['background'] ?? null, 'var(--tb-primary, #4f46e5)'));
        $tc         = $this->escapeAttr($this->cssColor($props['text_color'] ?? null, 'var(--tb-on-primary, #ffffff)'));

        $form = $this->newsletterFormHtml($props, $id, $placeholder, $btnText, $bg);

        return "<div id=\"tb-{$id}\" class=\"tb-newsletter\" style=\"background:{$bg};color:{$tc};\">
            <div class=\"tb-container\">
                <h2 class=\"tb-newsletter-title\">{$title}</h2>
                " . ($subtitle ? "<p class=\"tb-newsletter-sub\">{$subtitle}</p>" : '') . "
                {$form}
            </div>
        </div>";
    }

    /**
     * Phase 0.7 (ADR-066): the newsletter form. With a host endpoint it is a
     * real POST (CSRF via the page token, a honeypot, a live status line;
     * blocks/site-forms.js sends it with fetch). Without one — the Builder
     * preview — it stays the inert form it always was.
     */
    private function newsletterFormHtml(array $props, string $id, string $placeholder, string $btnText, string $bg, ?string $buttonStyle = 'block'): string
    {
        $label = $this->visuallyHiddenLabel("tb-{$id}-newsletter-email", $props['placeholder'] ?? 'ایمیل یا شماره موبایل');
        // The block's button is white on its coloured band; other placements
        // (the footer, $buttonStyle null) style it from the stylesheet.
        $style = $buttonStyle === 'block' ? " style=\"background:var(--tb-on-primary, #fff);color:{$bg};\"" : '';
        $button = "<button type=\"submit\" class=\"tb-newsletter-btn tb-btn\"{$style}>{$btnText}</button>";
        $endpoints = $this->siteEndpoints();
        $endpoint = is_string($endpoints['newsletter'] ?? null) ? trim($endpoints['newsletter']) : '';
        $action = $endpoint !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($endpoint) ? $this->escapeAttr($endpoint) : '';
        if ($action === '') {
            return "<form class=\"tb-newsletter-form\" onsubmit=\"event.preventDefault();this.reset();\" novalidate>
                    {$label}
                    <input id=\"tb-{$id}-newsletter-email\" type=\"text\" class=\"tb-newsletter-input\" placeholder=\"{$placeholder}\" autocomplete=\"off\">
                    {$button}
                </form>";
        }
        $token = is_string($endpoints['csrf'] ?? null) && $endpoints['csrf'] !== ''
            ? '<input type="hidden" name="_token" value="' . $this->escapeAttr($endpoints['csrf']) . '">' : '';
        $status = "tb-{$id}-newsletter-status";

        return "<form class=\"tb-newsletter-form\" method=\"post\" action=\"{$action}\" data-tb-newsletter novalidate>"
            . $token
            . '<input type="hidden" name="source" value="' . $this->escapeAttr($id) . '">'
            . $label
            . "<input id=\"tb-{$id}-newsletter-email\" type=\"text\" name=\"contact\" inputmode=\"email\" autocomplete=\"email\" maxlength=\"190\" required dir=\"auto\" class=\"tb-newsletter-input\" placeholder=\"{$placeholder}\" aria-describedby=\"{$status}\">"
            . '<span class="tb-hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></span>'
            . $button
            . "<p id=\"{$status}\" class=\"tb-newsletter-status\" role=\"status\" aria-live=\"polite\"></p>"
            . '</form>'
            . $this->siteFormsAssets();
    }

    /**
     * Phase 0.7 (ADR-066): where this site's forms go. Hosts pass
     * context['site_endpoints'] (customer-site overrides this with its real
     * routes); none — the Builder preview — keeps every form inert.
     *
     *   newsletter: POST URL        csrf: token for the no-JS fallback
     *   search:     ['all'|'products'|'posts' => ['action' => URL, 'params' => [...], 'param' => 'q']]
     *   suggest:    GET URL answering {items: [{type, title, url, image, price}]}
     *
     * @return array<string, mixed>
     */
    protected function siteEndpoints(): array
    {
        $endpoints = $this->context['site_endpoints'] ?? null;
        return is_array($endpoints) ? $endpoints : [];
    }

    /** The search routes per scope, each URL checked; [] when the site has no search. */
    private function searchRoutes(): array
    {
        $routes = [];
        $search = $this->siteEndpoints()['search'] ?? null;
        foreach (['all', 'products', 'posts'] as $scope) {
            $route = is_array($search) ? ($search[$scope] ?? null) : null;
            $action = is_array($route) ? (string) ($route['action'] ?? '') : '';
            if ($action === '' || !\SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($action)) {
                continue;
            }
            $params = [];
            foreach ((array) ($route['params'] ?? []) as $k => $v) {
                if (is_string($k) && preg_match('/^[a-z_]{1,32}$/', $k) && is_scalar($v)) {
                    $params[$k] = (string) $v;
                }
            }
            $param = preg_match('/^[a-z_]{1,32}$/', (string) ($route['param'] ?? 'q')) ? (string) ($route['param'] ?? 'q') : 'q';
            $routes[$scope] = ['action' => $action, 'params' => $params, 'param' => $param];
        }
        return $routes;
    }

    /**
     * The attributes, hidden inputs and assets a search form needs. With
     * host routes it is a real GET form that blocks/site-forms.js upgrades
     * to the search dialog; without, the inert preview form.
     *
     * @return array{0: string, 1: string, 2: string, 3: string} attrs, hidden inputs, assets, field name
     */
    private function searchForm(string $scope): array
    {
        $routes = $this->searchRoutes();
        if ($routes === []) {
            return [' action="#" onsubmit="event.preventDefault();"', '', '', 'q'];
        }
        $scope = isset($routes[$scope]) ? $scope : (isset($routes['all']) ? 'all' : (string) array_key_first($routes));
        $primary = $routes[$scope];
        $suggest = (string) ($this->siteEndpoints()['suggest'] ?? '');
        $attrs = ' method="get" action="' . $this->escapeAttr($primary['action']) . '"'
            . ' data-tb-search="' . $this->escapeAttr(json_encode($routes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"'
            . ' data-tb-scope="' . $this->escapeAttr($scope) . '"'
            . ($suggest !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($suggest) ? ' data-tb-suggest="' . $this->escapeAttr($suggest) . '"' : '');
        $hidden = '';
        foreach ($primary['params'] as $k => $v) {
            $hidden .= '<input type="hidden" name="' . $this->escapeAttr($k) . '" value="' . $this->escapeAttr($v) . '">';
        }
        return [$attrs, $hidden, $this->siteFormsAssets(), $primary['param']];
    }

    private function siteFormsAssets(): string
    {
        if ($this->siteFormsAssetsEmitted) {
            return '';
        }
        $js = @file_get_contents(ThemeRuntimeServiceProvider::siteFormsScriptPath());
        if (!is_string($js) || $js === '') {
            throw new \RuntimeException('Theme runtime packaging fault: site-forms.js is missing.');
        }
        $this->siteFormsAssetsEmitted = true;
        return '<script data-tb-block-asset="site_forms">' . $js . '</script>';
    }

    protected function renderBentoGrid(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? '');

        $rawItems = $props['items'] ?? '[]';
        $items    = is_array($rawItems) ? $rawItems : (json_decode($rawItems, true) ?? []);

        $titleHtml = $title ? "<div class=\"tb-bento-header\"><h2 class=\"tb-features-section-title\">{$title}</h2></div>" : '';

        $cells = [];
        foreach ($items as $item) {
            $ititle = $this->escape($item['title'] ?? '');
            $itext  = $this->escape($item['text'] ?? '');
            $icon   = $this->iconHtml($item['icon'] ?? '');
            $image  = $this->escapeUrl($this->mediaSrc($item['image'] ?? ''), '');
            $linkUrl = $this->escapeUrl($this->linkValue($item['link_url'] ?? ''), '');
            $linkLabel = $this->escape($item['link_label'] ?? 'مشاهده');
            // Strict allowlist — the only classes the CSS contract defines.
            // Anything else (incl. the legacy 'normal') renders as small.
            $size   = in_array($item['size'] ?? '', ['large', 'tall', 'featured', 'small', 'half', 'full'], true) ? $item['size'] : 'small';
            // Same colour allowlist as the gradient stops: an escaped but
            // unvalidated value could still inject extra CSS declarations.
            $bgc    = $this->escapeAttr($this->bentoColorToken($item['bg_color'] ?? '', '#f8fafc') ?: '#f8fafc');
            $tc     = $this->escapeAttr($this->bentoColorToken($item['text_color'] ?? '', '#0f172a') ?: '#0f172a');

            // ── Card background: image + dual-stop gradient overlay ──────
            // Every value is sanitized before it reaches the inline style:
            // the URL must be a renderable asset reference and each colour
            // must be a legal CSS colour token, so a corrupted/malicious
            // authored value degrades to "no image / no gradient" instead of
            // breaking out of the style attribute.
            $bgImage = trim($this->mediaSrc($item['bg_image'] ?? ''));
            if ($bgImage !== '' && (!$this->isValidUrl($bgImage) || preg_match('/[\'\"()<>\\\\]/', $bgImage) === 1)) {
                $bgImage = '';
            }
            $fromColor = $this->bentoColorToken($item['bg_color_from'] ?? '');
            $toColor   = $this->bentoColorToken($item['bg_color_to'] ?? '');

            // The gradient is an overlay for a background image (it exists to
            // keep text readable over a photo). On a plain colour card it would
            // only muddy the authored bg_color/text_color pair — e.g. darken a
            // light card under dark text — so it never applies without an image.
            if ($bgImage === '') {
                $fromColor = $toColor = '';
            }

            $gradientOverlay = '';
            if ($fromColor !== '' && $toColor !== '') {
                $gradientOverlay = "linear-gradient(to bottom, {$fromColor}, {$toColor})";
            } elseif ($fromColor !== '') {
                $gradientOverlay = "linear-gradient(to bottom, {$fromColor}, transparent)";
            } elseif ($toColor !== '') {
                $gradientOverlay = "linear-gradient(to bottom, transparent, {$toColor})";
            }

            if ($bgImage !== '' && $gradientOverlay !== '') {
                // The gradient is the top layer, the image sits beneath it.
                $backgroundStyle = "background: {$gradientOverlay}, url('{$bgImage}') center/cover no-repeat;";
            } elseif ($bgImage !== '') {
                $backgroundStyle = "background: url('{$bgImage}') center/cover no-repeat;";
            } elseif ($gradientOverlay !== '') {
                // No image: the overlay composites over the card's own colour
                // instead of replacing it (bg_color stays authored, visible).
                $backgroundStyle = "background: {$gradientOverlay}, {$bgc};";
            } else {
                $backgroundStyle = "background: {$bgc};";
            }

            // ── Pulse border glow: tolerant boolean + bounded speed ──────
            // Persisted values arrive as real booleans, 1/0 or '1'/'0'
            // (JSON round-trips, legacy string props) — all are accepted;
            // anything else stays off. Speed must be a positive number.
            $glowVal = $item['glow_enabled'] ?? false;
            $isGlow = filter_var($glowVal, FILTER_VALIDATE_BOOLEAN) || $glowVal === 1 || $glowVal === '1';

            $glowColor = $this->escapeAttr($this->bentoColorToken($item['glow_color'] ?? '') ?: '#6366f1');
            $glowSpeed = floatval($item['glow_speed'] ?? 2);
            if ($glowSpeed <= 0) {
                $glowSpeed = 2;
            }

            $glowClass = $isGlow ? ' tb-bento-pulse-card' : '';
            $glowStyle = $isGlow ? "--tb-glow-color:{$glowColor};--tb-glow-speed:{$glowSpeed}s;" : '';

            $altText = is_scalar($item['title'] ?? null) ? (string) $item['title'] : '';
            $mediaHtml = $image !== '' ? $this->imageWithFallback($image, $altText, '', 'تصویر') : '';
            $mediaClass = $image !== '' ? ' has-media' : '';

            // Whole-card link: `link` (Canvas field, plain URL or structured
            // {url,…} link object), falling back to the legacy `link_url`.
            // Scheme-validated through escapeUrl() — '' fallback means an
            // unsafe or empty URL simply yields a non-link card. Both fields
            // go through linkValue(): an imported card can hold link_url as
            // a structured {url,…} too, which a string cast turned into a
            // whole-block "Array to string conversion".
            $rawLink = trim($this->linkValue($item['link'] ?? ''));
            if ($rawLink === '') {
                $rawLink = trim($this->linkValue($item['link_url'] ?? ''));
            }
            $cardHref = $rawLink !== '' ? $this->escapeUrl($rawLink, '') : '';
            $hasLink = $cardHref !== '';

            // The label reads as a link affordance; the card itself is the one
            // anchor, so no <a> is ever nested inside another <a>.
            $linkHtml = ($hasLink && $linkLabel !== '' && $linkUrl !== '')
                ? "<span class=\"tb-bento-item-link\">{$linkLabel}<span aria-hidden=\"true\"> ←</span></span>"
                : '';

            // Phase 3b (ADR-069): dynamic cells. A product cell holds its own
            // links and add-to-cart form, so it is never itself a link.
            $kind = $item['kind'] ?? 'content';
            $kind = in_array($kind, ['content', 'product', 'countdown', 'metric'], true) ? $kind : 'content';
            if ($kind === 'product') {
                $hasLink = false;
                $linkHtml = '';
            }

            $tag = $hasLink ? 'a' : 'div';
            $hrefAttr = $hasLink ? " href=\"{$cardHref}\"" : '';
            $cursorStyle = $hasLink ? 'cursor:pointer;text-decoration:none;' : '';
            $pointerClass = $hasLink ? ' cursor-pointer group' : '';
            $iconBlock = $icon ? "<div class=\"tb-bento-item-icon\">{$icon}</div>" : '';
            $textHtml = $itext !== '' ? "<p class=\"tb-bento-item-text\">{$itext}</p>" : '';

            $body = match ($kind) {
                'product' => ($ititle !== '' ? "<p class=\"tb-bento-eyebrow\">{$ititle}</p>" : '') . $this->bentoProductHtml($item),
                'countdown' => "{$iconBlock}<h3 class=\"tb-bento-item-title\">{$ititle}</h3>{$textHtml}"
                    . $this->renderCountdown(['end_date' => $item['end_date'] ?? '', 'end_time' => $item['end_time'] ?? '', 'show_end_date' => true], '', "{$id}-cd" . count($cells)),
                'metric' => $iconBlock
                    . '<p class="tb-bento-metric-value">' . $this->escape($this->displayNumber($item['metric_value'] ?? '')) . '</p>'
                    . "<h3 class=\"tb-bento-item-title\">{$ititle}</h3>{$textHtml}",
                // Byte-identical to the pre-3b content cell.
                default => "{$iconBlock}
                <h3 class=\"tb-bento-item-title\">{$ititle}</h3>
                <p class=\"tb-bento-item-text\">{$itext}</p>",
            };
            $kindClass = $kind !== 'content' ? " kind-{$kind}" : '';

            $cells[] = "<{$tag}{$hrefAttr} class=\"tb-bento-item {$size}{$kindClass}{$mediaClass}{$pointerClass}{$glowClass}\" style=\"{$backgroundStyle}color:{$tc};{$cursorStyle}{$glowStyle}\">
                {$mediaHtml}
                <div class=\"tb-bento-item-content\">
                {$body}
                {$linkHtml}
                </div>
            </{$tag}>";
        }

        // Scoped to this block's own markup: the pulse keyframes travel with
        // the block so the live Canvas preview and the published tenant page
        // animate identically, with the card's own colour/speed custom
        // properties (--tb-glow-color / --tb-glow-speed) driving each card.
        $styleTag = "<style data-tb-block-asset=\"bento_grid\">
@keyframes tb-bento-pulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(0, 0, 0, 0); border-color: rgba(226, 232, 240, 0.8); }
    50% { box-shadow: 0 0 16px 2px var(--tb-glow-color, rgba(99, 102, 241, 0.5)); border-color: var(--tb-glow-color, rgba(99, 102, 241, 0.9)); }
}
.tb-bento-pulse-card {
    position: relative;
    border: 2px solid transparent !important;
    animation: tb-bento-pulse var(--tb-glow-speed, 2s) infinite ease-in-out;
}
@media (prefers-reduced-motion: reduce) {
    .tb-bento-pulse-card { animation: none; }
}
</style>";

        return $styleTag . "<div id=\"tb-{$id}\" class=\"tb-bento tb-section\">
            <div class=\"tb-container\">{$titleHtml}
                <div class=\"tb-bento-grid\">" . implode('', $cells) . "</div>
            </div>
        </div>";
    }

    /**
     * Phase 3b (ADR-069): a bento cell's live product. This package has no
     * products, so the Builder preview shows a labelled sample card;
     * customer-site overrides this with the real product (`product_id`, or
     * the newest when 0).
     */
    protected function bentoProductHtml(array $item): string
    {
        $card = $this->productCard($this->demoProductCard(['title' => 'محصول نمونه', 'price' => 1250000, 'original' => 1590000, 'badge' => null, 'stock' => 'موجود'], 2));
        return $card . '<p class="tb-bento-note">نمونه؛ در سایت، محصول انتخاب‌شده نمایش داده می‌شود.</p>';
    }

    /**
     * Sanitize a persisted Bento card colour into a token that is safe to
     * interpolate into an inline style attribute: hex, a bare keyword
     * (transparent/currentColor/…), an rgb()/hsl()-family function or a
     * var(--token[, fallback]) reference. Anything else — quotes,
     * semicolons, `url(...)`, `expression(...)` — returns `$fallback`
     * ('' meaning "treat as not authored"), so a corrupted or malicious
     * authored value degrades to a missing gradient instead of breaking out
     * of the style attribute. Mirrors InspectorFieldRegistry::normalizeColor
     * at render time for values that were saved before that boundary existed.
     */
    protected function bentoColorToken(mixed $value, string $fallback = ''): string
    {
        if (!is_scalar($value)) {
            return $fallback;
        }

        $token = trim((string) $value);
        if ($token === '') {
            return '';
        }

        $numberish = '[0-9a-zA-Z%,.\s/*+-]+';
        // A token's fallback may be a hex colour: the registry's own default
        // glow_color is `var(--tb-primary, #6366f1)`, which this allowlist
        // used to reject (Unit 5, ADR-075). `#` cannot leave a style value.
        $pattern = '~^(?:#[0-9a-f]{3,8}|transparent|currentcolor|inherit|initial|unset|'
            . '(?:rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch)\(\s*' . $numberish . '\)|'
            . 'var\(\s*--[A-Za-z0-9_-]+(?:\s*,\s*(?:#[0-9a-f]{3,8}|' . $numberish . '))?\s*\))$~i';

        return preg_match($pattern, $token) === 1 ? $token : $fallback;
    }

    /**
     * Phase 0.5 (ADR-064) — the one reader for an author colour prop. It
     * accepts what the Canvas colour control stores: a hex value, an
     * rgb()/rgba()/hsl()-family function, a theme token reference
     * `var(--tb-…)` (optionally with a colour fallback), `transparent`, or a
     * named colour. Anything else (quotes, `;`, `url(…)`, arrays) returns
     * $fallback, so an authored value can never break out of a style
     * attribute. $fallback is trusted renderer code, e.g.
     * 'var(--tb-primary, #4f46e5)'.
     */
    protected function cssColor(mixed $value, string $fallback): string
    {
        if (!is_string($value)) {
            return $fallback;
        }
        $color = trim($value);
        return $color !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isCssColor($color) ? $color : $fallback;
    }

    /**
     * Phase 0.5 (ADR-064): a counter, badge or count as Persian pages read
     * it (Support\PersianNumber::localize — Persian digits, ٬/٫, ٪). A host
     * rendering a Latin-digit site sets the context key `digits` => 'latin'.
     */
    protected function displayNumber(mixed $value): string
    {
        $text = $this->stringify($value);
        return ($this->context['digits'] ?? null) === 'latin' ? $text : PersianNumber::localize($text);
    }

    /** A price in Toman: «۱٬۲۵۰٬۰۰۰ تومان» (or Latin digits, see displayNumber()). */
    protected function displayToman(int|float $amount): string
    {
        return ($this->context['digits'] ?? null) === 'latin'
            ? number_format($amount) . ' ' . PersianNumber::TOMAN
            : PersianNumber::toman($amount);
    }

    /**
     * Phase 0.6 (ADR-065): an icon prop. A Support\IconLibrary name renders
     * as inline SVG (stroke = currentColor); anything else — a legacy emoji
     * or text — is escaped exactly as before, so stored content is
     * unchanged. '' stays '' (callers test it for "no icon").
     */
    protected function iconHtml(mixed $value): string
    {
        if (is_string($value)) {
            $val = trim($value);
            if ($val === 'plus-circle') {
                $val = 'plus';
            }
            if ($val === '') {
                return '';
            }
            if (IconLibrary::has($val)) {
                return IconLibrary::svg($val);
            }
            if (preg_match('/\bfa[srbld]?\s+fa-[\w-]+|\bfa-[\w-]+/', $val)) {
                $iconClass = $this->escapeAttr($val);
                if (str_contains($val, 'fa-sun')) {
                    // The catalog's own sun (not a Font Awesome path: the icon set is ISC).
                    return '<i class="' . $iconClass . '" aria-hidden="true">' . str_replace('class="tb-icon-svg ', 'class="tb-icon-svg tb-fa-sun-svg ', $this->iconHtml('sun-solar')) . '</i>';
                }
                return '<i class="' . $iconClass . '" aria-hidden="true"></i>';
            }
        }
        return IconLibrary::has($value) ? IconLibrary::svg((string) $value) : $this->escape($value);
    }

    protected function renderServicesCards(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? 'خدمات ما');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $columns  = max(2, min(4, (int) ($props['columns'] ?? 3)));
        $style    = in_array($props['style'] ?? '', ['bordered', 'filled', 'minimal']) ? ($props['style'] ?? 'bordered') : 'bordered';

        $rawServices = $props['services'] ?? '[]';
        $services    = is_array($rawServices) ? $rawServices : (json_decode($rawServices, true) ?? []);

        $headerHtml = "<div class=\"tb-features-section-header\">
            <h2 class=\"tb-features-section-title\">{$title}</h2>
            " . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "
        </div>";

        $cards = [];
        foreach ($services as $svc) {
            $icon     = $this->iconHtml($svc['icon'] ?? '');
            $stitle   = $this->escape($svc['title'] ?? '');
            $stext    = $this->escape($svc['text'] ?? '');
            $link     = $this->linkHref($svc['link'] ?? '#', '');
            $linkText = $this->escape($svc['link_text'] ?? 'بیشتر بدانید');
            $linkHtml = $link && $linkText ? "<a href=\"{$link}\" class=\"tb-service-link\">{$linkText} ←</a>" : '';
            $cards[] = "<div class=\"tb-service-card style-{$style}\">
                " . ($icon ? "<div class=\"tb-service-icon\">{$icon}</div>" : '') . "
                <h3 class=\"tb-service-title\">{$stitle}</h3>
                <p class=\"tb-service-text\">{$stext}</p>
                {$linkHtml}
            </div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">{$headerHtml}
                <div class=\"tb-services-grid tb-grid tb-grid-cols-{$columns} tb-gap-md\">" . implode('', $cards) . "</div>
            </div>
        </div>";
    }

    protected function renderContactSplit(array $props, string $inner, string $id): string
    {
        $title   = $this->escape($props['title'] ?? 'با ما در ارتباط باشید');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $phone   = $this->escape($props['phone'] ?? '');
        $email   = $this->escape($props['email'] ?? '');
        $address = $this->escape($props['address'] ?? '');
        $hours   = $this->escape($props['hours'] ?? '');
        $showForm = (bool) ($props['show_form'] ?? true);

        $infoItems = [];
        if ($phone) {
            $infoItems[] = "<div class=\"tb-contact-info-item\"><span class=\"tb-contact-info-icon\">" . $this->iconHtml('phone') . "</span><div><p class=\"tb-contact-info-label\">تلفن</p><p class=\"tb-contact-info-value\">{$phone}</p></div></div>";
        }
        if ($email) {
            $infoItems[] = "<div class=\"tb-contact-info-item\"><span class=\"tb-contact-info-icon\">" . $this->iconHtml('mail') . "</span><div><p class=\"tb-contact-info-label\">ایمیل</p><p class=\"tb-contact-info-value\">{$email}</p></div></div>";
        }
        if ($address) {
            $infoItems[] = "<div class=\"tb-contact-info-item\"><span class=\"tb-contact-info-icon\">" . $this->iconHtml('map-pin') . "</span><div><p class=\"tb-contact-info-label\">آدرس</p><p class=\"tb-contact-info-value\">{$address}</p></div></div>";
        }
        if ($hours) {
            $infoItems[] = "<div class=\"tb-contact-info-item\"><span class=\"tb-contact-info-icon\">" . $this->iconHtml('clock') . "</span><div><p class=\"tb-contact-info-label\">ساعات کاری</p><p class=\"tb-contact-info-value\">{$hours}</p></div></div>";
        }

        // Stable, block-scoped field ids ("tb-{$id}-...") — $id is already
        // unique per block instance (see renderBlock()), so two
        // renderContactSplit() blocks on the same page can never collide.
        $nameFieldId = "tb-{$id}-name";
        $contactFieldId = "tb-{$id}-contact";
        $messageFieldId = "tb-{$id}-message";

        $formHtml = $showForm ? "<div class=\"tb-contact-form-wrap\">
            <div class=\"tb-contact-form-simple\">
                <form onsubmit=\"event.preventDefault();\" novalidate>
                    <div style=\"margin-bottom:1rem;\">"
            . $this->visuallyHiddenLabel($nameFieldId, 'نام شما')
            . "<input id=\"{$nameFieldId}\" type=\"text\" placeholder=\"نام شما\" style=\"width:100%;padding:0.65rem 1rem;border:1px solid var(--tb-border, #e5e7eb);border-radius:0.5rem;font-family:inherit;font-size:0.95rem;\"></div>
                    <div style=\"margin-bottom:1rem;\">"
            . $this->visuallyHiddenLabel($contactFieldId, 'شماره موبایل یا ایمیل')
            . "<input id=\"{$contactFieldId}\" type=\"text\" placeholder=\"شماره موبایل یا ایمیل\" style=\"width:100%;padding:0.65rem 1rem;border:1px solid var(--tb-border, #e5e7eb);border-radius:0.5rem;font-family:inherit;font-size:0.95rem;\"></div>
                    <div style=\"margin-bottom:1rem;\">"
            . $this->visuallyHiddenLabel($messageFieldId, 'پیام شما')
            . "<textarea id=\"{$messageFieldId}\" placeholder=\"پیام شما\" rows=\"4\" style=\"width:100%;padding:0.65rem 1rem;border:1px solid var(--tb-border, #e5e7eb);border-radius:0.5rem;font-family:inherit;font-size:0.95rem;resize:vertical;\"></textarea></div>
                    <button type=\"submit\" class=\"tb-btn tb-btn-primary\" style=\"width:100%;\">ارسال پیام</button>
                </form>
            </div>
        </div>" : '';

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">
                <div class=\"tb-features-section-header\">
                    <h2 class=\"tb-features-section-title\">{$title}</h2>
                    " . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "
                </div>
                <div class=\"tb-contact-split\">
                    <div class=\"tb-contact-info\">" . implode('', $infoItems) . "</div>
                    {$formHtml}
                </div>
            </div>
        </div>";
    }

    // Ported from customer-site's app/Services/ThemeBuilder/BlockRenderer.php
    // (already-proven working implementations) so admin preview/screenshots
    // stop dumping raw JSON for these block types.
    protected function renderGallery(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? '');
        $items = $props['items'] ?? [];
        $h = $title ? "<h2 class=\"tb-heading tb-section-title\">{$title}</h2>" : '';
        $cells = [];
        foreach ($items as $item) {
            $url = $this->escapeUrl($this->mediaSrc(is_array($item) ? ($item['url'] ?? '') : $item), '');
            $alt = $this->escape(is_array($item) ? ($item['alt'] ?? '') : '');
            if ($url === '') {
                continue;
            }
            $cells[] = "<div class=\"tb-gallery-cell\"><img src=\"{$url}\" alt=\"{$alt}\" loading=\"lazy\" class=\"tb-gallery-img\"></div>";
        }
        if ($cells === []) {
            return "<div id=\"tb-{$id}\" class=\"tb-gallery tb-gallery-empty\"><p class=\"tb-text\">تصاویر گالری را در تنظیمات المان اضافه کنید.</p></div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-gallery\">{$h}<div class=\"tb-gallery-grid\">" . implode('', $cells) . '</div></div>';
    }

    /**
     * Phase 2f (ADR-027): a promo banner with no text is deliberately
     * different from client_logos above — it has no other field an author
     * could have set to signal "I want a banner here"; an empty one is the
     * ordinary, expected way to leave this optional accent unused this
     * page. This is the registry's `emptyOutputPolicy: 'optional'`
     * contract for this type — RenderIntegrityCheck reports it as an
     * explicit, non-accidental empty state, never a defect, and no
     * placeholder is invented for an element the author may simply not
     * want visible at all.
     */
    protected function renderPromoBanner(array $props, string $inner, string $id): string
    {
        $text = $this->escape($props['text'] ?? '');
        $link = $this->linkHref($props['link'] ?? '#', '');
        $variant = $this->escapeAttr($props['style'] ?? 'info');
        if ($text === '') {
            return '';
        }

        return "<div id=\"tb-{$id}\" class=\"tb-promo-banner tb-promo-{$variant}\"><a href=\"{$link}\" class=\"tb-promo-banner__link\">{$text}</a></div>";
    }

    // No 'team' data source exists anywhere in the platform today (unlike
    // team_cards, which carries its own members JSON in props) — only a
    // title/limit. Rendering fabricated member names would misrepresent the
    // template, so this renders an honest, styled placeholder (reusing the
    // same section-header classes every other premium block uses) instead of
    // a raw JSON dump.
    protected function renderTeam(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? 'تیم ما');
        $limit = max(0, (int) ($props['limit'] ?? 6));

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">
                <div class=\"tb-features-section-header\"><h2 class=\"tb-features-section-title\">{$title}</h2></div>
                <p class=\"tb-text\" style=\"text-align:center;color:var(--tb-text-muted,#4b5563);\">اعضای تیم ({$limit} نفر) پس از افزودن در تنظیمات نمایش داده می‌شوند.</p>
            </div>
        </div>";
    }

    // ── END NEXUS PRO PREMIUM BLOCKS ─────────────────────────────────────────

    // ── PHASE 2E — CANONICAL BLOCK RENDERING COVERAGE ────────────────────────
    // Closes the render.unsupported_block_type backlog for real, legitimate
    // block types actually authored by the canonical commercial catalog
    // (see ADR-026). Every one of these has real data behind it in the
    // catalog — no fabricated defaults are invented for missing content;
    // an absent optional field simply omits that piece of markup.

    /**
     * The site header/navigation bar used by 24 of the 28 canonical themes.
     * Accepts `nav_links` (canonical) or `links` (defensive alias — some
     * historical data used this key; never rejected, never fabricated).
     * Optional fields (phone, cta, search/cart/account toggles) render only
     * when actually supplied — a `show_search` toggle with no other data
     * needed still renders a real, functional (if data-less) search field,
     * since search UI chrome is not "content" that could be fabricated.
     */
    /**
     * Corporate V1 header (پارس نوین) — free skin on the canonical nav_header base.
     * Uses HeaderLayoutResolver so header_rows/order/visibility stay base-compatible.
     */
    private function renderCorporateV1NavHeaderBody(array $props, string $rootId, string $menuLabel, array $resolvedHeader = []): string
    {
        $this->headerNeedsScript = true;

        $props = array_replace(SharedHeaderSchema::corporateDefaults(), $props);
        $corpDef = Header\HeaderLayoutResolver::definitions()['corporate_v1'];
        $rows = Header\HeaderLayoutResolver::resolve($props, $corpDef);
        $layoutRows = is_array($rows['rows'] ?? null) ? $rows['rows'] : [];

        $navLinks = $props['nav_links'] ?? [];
        if (is_string($navLinks)) {
            $decodedLinks = json_decode($navLinks, true);
            $navLinks = is_array($decodedLinks) ? $decodedLinks : [];
        }
        $navLinks = is_array($navLinks) ? array_values(array_filter($navLinks, 'is_array')) : [];
        $menuSource = trim($this->stringify($props['menu_source'] ?? 'custom_links'));
        if ($menuSource === '') {
            $menuSource = 'custom_links';
        }
        $resolvedItems = $resolvedHeader['navigation']['items'] ?? [];
        if ($menuSource !== 'custom_links' && is_array($resolvedItems) && $resolvedItems !== []) {
            $navLinks = array_values(array_filter($resolvedItems, 'is_array'));
        }
        if ($navLinks === []) {
            $navLinks = SharedHeaderSchema::corporateNavLinks();
        }
        foreach ($navLinks as &$navLink) {
            if (! isset($navLink['label']) && isset($navLink['title'])) {
                $navLink['label'] = $navLink['title'];
            }
            if (! isset($navLink['url']) && isset($navLink['href'])) {
                $navLink['url'] = $navLink['href'];
            }
            $columns = $navLink['mega_columns'] ?? [];
            if (is_string($columns)) {
                $decodedColumns = json_decode($columns, true);
                $columns = is_array($decodedColumns) ? $decodedColumns : [];
            }
            if ($columns === [] && is_array($navLink['children'] ?? null) && $navLink['children'] !== []) {
                $columns = [['title' => '', 'items' => $navLink['children']]];
                $navLink['has_mega'] = true;
            }
            if (is_array($columns)) {
                foreach ($columns as &$column) {
                    if (!is_array($column)) continue;
                    if (!is_array($column['links'] ?? null) && is_array($column['items'] ?? null)) {
                        $column['links'] = $column['items'];
                    }
                }
                unset($column);
            }
            $navLink['mega_columns'] = is_array($columns) ? $columns : [];
        }
        unset($navLink);
        $id = $rootId;
        $escRoot = $this->escapeAttr($rootId);
        $safeId = preg_replace('/[^A-Za-z0-9_\-:.]/', '_', $id);
        $safeId = is_string($safeId) && $safeId !== '' ? $safeId : 'tb_nav_header';

        $phone = trim($this->stringify($props['topbar_phone'] ?? ''));
        $email = trim($this->stringify($props['topbar_email'] ?? ''));
        $topbarPhone = $this->flag($props['topbar_show_phone'] ?? true) ? $phone : '';
        $topbarEmail = $this->flag($props['topbar_show_email'] ?? true) ? $email : '';
        $hours = trim($this->stringify($props['topbar_text'] ?? ''));
        $address = trim($this->stringify($props['topbar_address'] ?? ''));
        $topbarLinks = is_array($props['topbar_links'] ?? null) ? $props['topbar_links'] : [];
        $topbarEndText = trim($this->stringify($props['topbar_end_text'] ?? ''));
        $topbarEndUrl = $this->linkHref($props['topbar_end_url'] ?? '#', '#');
        $loginLabel = trim($this->stringify($props['corporate_topbar_login_label'] ?? 'ورود مشتریان'));
        $loginUrl = $this->linkHref($props['corporate_topbar_login_url'] ?? '#', '#');
        $langActive = trim($this->stringify($props['corporate_lang_active'] ?? 'FA')) ?: 'FA';
        $langAlt = trim($this->stringify($props['corporate_lang_alt'] ?? 'EN')) ?: 'EN';
        $langActiveUrl = $this->linkHref($props['corporate_lang_active_url'] ?? '#', '#');
        $langAltUrl = $this->linkHref($props['corporate_lang_alt_url'] ?? '#', '#');

        $logoText = trim($this->stringify($props['logo_text'] ?? ''));
        if ($logoText === '') {
            $logoText = trim($this->stringify($props['brand_name'] ?? 'پارس نوین'));
        }
        if (in_array($logoText, ['برند شما', 'نام برند', 'Your Brand', 'Brand Name'], true)) {
            $logoText = 'پارس نوین';
        }
        $logoAlt = trim($this->stringify($props['logo_alt'] ?? ''));
        if ($logoAlt === '') {
            $logoAlt = $logoText;
        }
        $logoTagline = trim($this->stringify($props['logo_tagline'] ?? 'راهکارهای یکپارچه سازمانی'));
        $logoAccent = trim($this->stringify($props['logo_text_accent'] ?? 'نوین'));
        $logoSymbol = trim($this->stringify($props['logo_badge_symbol'] ?? 'پ'));
        $rawLogoAnim = trim($this->stringify($props['logo_animation'] ?? 'none'));
        $logoAnimClass = in_array($rawLogoAnim, ['rotate_pop', 'pulse', 'float', 'bounce', 'spin'], true)
            ? ' tb-logo-anim-' . str_replace('_', '-', $rawLogoAnim)
            : '';
        $logoHeightRaw = $props['logo_height'] ?? 50;
        $logoHeightMobileRaw = $props['logo_height_mobile'] ?? 44;
        $logoHeight = max(20, min(120, is_numeric($logoHeightRaw) ? (int) $logoHeightRaw : 50));
        $logoHeightMobile = max(16, min(96, is_numeric($logoHeightMobileRaw) ? (int) $logoHeightMobileRaw : 44));
        $logoBadgeSizeRaw = $props['logo_badge_size'] ?? 50;
        $logoBadgeSize = max(20, min(80, is_numeric($logoBadgeSizeRaw) ? (int) $logoBadgeSizeRaw : 50));
        if ($logoSymbol === '') {
            $logoSymbol = mb_substr($logoText !== '' ? $logoText : 'پ', 0, 1);
        }
        $logoHref = $this->linkHref($props['logo_url'] ?? '/', '/');
        $logoImg = $this->escapeUrl($this->mediaSrc($props['logo_image'] ?? ''), '');
        if ($logoImg === '') {
            $logoImg = $this->escapeUrl($this->mediaSrc($props['logo_url_image'] ?? ''), '');
        }
        $mobileLogoImg = $this->escapeUrl($this->mediaSrc($props['mobile_logo'] ?? ''), '');
        if ($mobileLogoImg === '') {
            $mobileLogoImg = $this->escapeUrl($this->mediaSrc($props['logo_mobile_image'] ?? ''), '');
        }

        $searchEnabled = $this->flag($props['show_search'] ?? true);
        $searchScope = trim($this->stringify($props['search_scope'] ?? 'all'));
        if (!in_array($searchScope, ['all', 'products', 'posts'], true)) {
            $searchScope = 'all';
        }
        $searchPlaceholder = trim($this->stringify($props['search_placeholder'] ?? 'جستجو در خدمات، محصولات و مقالات...'));
        $searchTitle = trim($this->stringify($props['corporate_search_title'] ?? 'جستجو در سایت'));
        $ctaText = trim($this->stringify($props['cta_text'] ?? 'درخواست مشاوره رایگان'));
        $ctaUrl = $this->linkHref($props['cta_url'] ?? '#', '#');
        $showCta = $ctaText !== '';

        $supportTitle = trim($this->stringify($props['corporate_drawer_support_title'] ?? 'پشتیبانی و فروش'));
        $supportPhone = trim($this->stringify($props['corporate_drawer_support_phone'] ?? $phone));
        $supportText = trim($this->stringify($props['corporate_drawer_support_text'] ?? $hours));

        $searchSuggestions = is_array($props['corporate_search_suggestions'] ?? null) ? $props['corporate_search_suggestions'] : [];
        $suggestChips = '';
        foreach ($searchSuggestions as $sug) {
            if (!is_array($sug)) continue;
            $label = trim($this->stringify($sug['label'] ?? ''));
            if ($label === '') continue;
            $suggestChips .= '<button type="button" class="tb-corp-search-chip" data-tb-corp-search-fill="' . $this->escapeAttr($label) . '">' . $this->escape($label) . '</button>';
        }

        $row1 = $layoutRows['row1'] ?? ['topbar_msgs'];
        $row2 = $layoutRows['row2'] ?? ['logo', 'search', 'cta', 'burger'];
        $row3 = $layoutRows['row3'] ?? ['menu'];

        // Row 1: topbar
        $topbar = '';

        // Main row: brand, inline navigation, and the action controls.
        $logoTextHtml = $this->escape($logoText);
        if ($logoAccent !== '' && str_contains($logoText, $logoAccent)) {
            $parts = explode($logoAccent, $logoText, 2);
            $logoTextHtml = $this->escape($parts[0]) . '<em>' . $this->escape($logoAccent) . '</em>' . $this->escape($parts[1]);
        }
        $brandImageSizeStyle = ' style="--tb-corp-logo-img-size:' . $logoHeight . 'px;--tb-corp-logo-img-size-mobile:' . $logoHeightMobile . 'px"';
        $brandMarkSizeStyle = ' style="--tb-corp-logo-size:' . $logoBadgeSize . 'px"';
        $logoRespCss = '';
        if ($mobileLogoImg !== '') {
            $logoRespCss = '<style>'
                . '#' . $escRoot . ' .tb-corp-brand-img--mobile{display:none}'
                . '@media(max-width:1023.98px){'
                . '#' . $escRoot . ' .tb-corp-brand-img--desktop,#' . $escRoot . ' .tb-corp-brand-mark--desktop-only{display:none}'
                . '#' . $escRoot . ' .tb-corp-brand-img--mobile{display:block;height:var(--tb-corp-logo-img-size-mobile,44px);width:auto}'
                . '}'
                . '</style>';
        }
        if ($logoImg !== '' && $mobileLogoImg !== '') {
            $brandMark = '<img class="tb-corp-brand-img tb-corp-brand-img--desktop' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $logoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">'
                . '<img class="tb-corp-brand-img tb-corp-brand-img--mobile' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $mobileLogoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">';
        } elseif ($logoImg !== '') {
            $brandMark = '<img class="tb-corp-brand-img' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $logoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">';
        } elseif ($mobileLogoImg !== '') {
            $brandMark = '<span class="tb-corp-brand-mark tb-corp-brand-mark--desktop-only' . $logoAnimClass . '"' . $brandMarkSizeStyle . '>' . $this->escape($logoSymbol) . '</span>'
                . '<img class="tb-corp-brand-img tb-corp-brand-img--mobile' . $logoAnimClass . '"' . $brandImageSizeStyle . ' src="' . $mobileLogoImg . '" alt="' . $this->escapeAttr($logoAlt) . '" loading="eager" decoding="async">';
        } else {
            $brandMark = '<span class="tb-corp-brand-mark' . $logoAnimClass . '"' . $brandMarkSizeStyle . '>' . $this->escape($logoSymbol) . '</span>';
        }
        $brand = $logoRespCss . '<a class="tb-corp-brand" href="' . $logoHref . '" data-tb-header-element="logo" data-widget-slot="logo"' . $this->inspectorSectionAttrs('logo', 'logo_image', 'logo_text', 'logo_url', 'logo_height') . ' aria-label="' . $this->escapeAttr($logoText) . '">'
            . $brandMark
            . '<span class="tb-corp-brand-text">'
            . '<span class="tb-corp-brand-name">' . $logoTextHtml . '</span>'
            . ($logoTagline !== '' ? '<span class="tb-corp-brand-tagline">' . $this->escape($logoTagline) . '</span>' : '')
            . '</span></a>';

        $slotHtml = ['logo' => $brand];
        if ($searchEnabled) {
            $slotHtml['search'] = '<button type="button" class="tb-corp-search-trigger" data-tb-corp-search-open aria-expanded="false" aria-controls="' . $escRoot . '-search" aria-label="جستجو"' . $this->inspectorSectionAttrs('search', 'show_search', 'action_icon_bg', 'search_scope') . '><span class="tb-corp-search-trigger-ico" aria-hidden="true">' . $this->iconHtml('search') . '</span></button>';
        }
        $mainPhone = trim($this->stringify($props['phone'] ?? ''));
        if ($mainPhone !== '') {
            $slotHtml['phone'] = '<a class="tb-corp-action tb-corp-phone" href="tel:' . $this->escapeAttr($this->corporatePhoneNumber($mainPhone)) . '" data-tb-header-element="phone"' . $this->inspectorSectionAttrs('phone', 'phone', 'action_icon_bg', 'sticky') . ' aria-label="' . $this->escapeAttr($mainPhone) . '">' . $this->iconHtml('phone') . '<span class="tb-corp-phone-text" dir="ltr">' . $this->escape($mainPhone) . '</span></a>';
        }
        if ($this->flag($props['show_account'] ?? false)) {
            $authUrl = $this->flag($props['is_logged_in'] ?? false) ? '/account' : '/auth';
            $slotHtml['account'] = '<a class="tb-corp-action" href="' . $this->escapeAttr($authUrl) . '" data-tb-header-element="account"' . $this->inspectorSectionAttrs('account', 'show_account', 'action_icon_bg', 'sticky') . ' aria-label="حساب کاربری">' . $this->iconHtml('user') . '</a>';
        }
        if ($this->flag($props['show_wishlist'] ?? false)) {
            $slotHtml['wishlist'] = '<a class="tb-corp-action" href="' . $this->linkHref($props['wishlist_url'] ?? '/wishlist', '/wishlist') . '" data-tb-header-element="wishlist"' . $this->inspectorSectionAttrs('wishlist', 'show_wishlist', 'action_icon_bg', 'sticky') . ' aria-label="علاقه‌مندی‌ها">' . $this->iconHtml('heart') . '</a>';
        }
        if ($this->flag($props['show_cart'] ?? false)) {
            $slotHtml['cart'] = $this->cartTriggerHtml('tb-corp-action tb-corp-cart', $this->iconHtml('cart'), ' data-tb-header-element="cart"' . $this->inspectorSectionAttrs('cart', 'show_cart', 'action_icon_bg', 'sticky') . ' aria-label="سبد خرید"');
        }
        if ($this->flag($props['show_dark_toggle'] ?? false)) {
            $slotHtml['dark_toggle'] = $this->renderDarkModeToggle($safeId, 'corp');
        }
        if ($ctaText !== '') {
            $slotHtml['cta'] = '<a class="tb-corp-cta" href="' . $ctaUrl . '" data-tb-header-element="cta"' . $this->inspectorSectionAttrs('cta', 'cta_text', 'cta_url', 'cta_style') . '>' . $this->escape($ctaText) . '</a>';
        }
        $cta2Text = trim($this->stringify($props['cta2_text'] ?? ''));
        if ($cta2Text !== '') {
            $slotHtml['cta2'] = '<a class="tb-corp-cta tb-corp-cta--secondary" href="' . $this->linkHref($props['cta2_url'] ?? '#', '#') . '" data-tb-header-element="cta2"' . $this->inspectorSectionAttrs('login', 'cta2_text', 'cta2_url', 'cta2_style') . '>' . $this->escape($cta2Text) . '</a>';
        }
        $slotHtml['burger'] = '<button type="button" class="tb-corp-burger tb-nav-header-burger" data-tb-corp-drawer-open aria-expanded="false" aria-controls="' . $escRoot . '-drawer" aria-label="' . $this->escapeAttr($menuLabel) . '"' . $this->inspectorSectionAttrs('mobile', 'burger_breakpoint', 'burger_color', 'drawer_width') . '><span></span><span></span><span></span></button>';
        $topbarItems = array_filter([
            $topbarPhone !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml('phone') . '</span><a class="tb-corp-topbar-link" href="tel:' . $this->escapeAttr($this->corporatePhoneNumber($topbarPhone)) . '" dir="ltr">' . $this->escape($topbarPhone) . '</a></span>' : '',
            $topbarEmail !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml('mail') . '</span><a class="tb-corp-topbar-link" href="mailto:' . $this->escapeAttr($topbarEmail) . '" dir="ltr">' . $this->escape($topbarEmail) . '</a></span>' : '',
            $hours !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml('clock') . '</span><span class="tb-corp-topbar-text">' . $this->escape($hours) . '</span></span>' : '',
            $address !== '' ? '<span class="tb-corp-topbar-item"><span class="tb-corp-topbar-text">' . $this->escape($address) . '</span></span>' : '',
            $topbarEndText !== '' ? '<a class="tb-corp-topbar-item tb-corp-topbar-link" href="' . $topbarEndUrl . '">' . $this->escape($topbarEndText) . '</a>' : '',
        ]);
        foreach ($topbarLinks as $topbarLink) {
            if (!is_array($topbarLink)) continue;
            $label = trim($this->stringify($topbarLink['label'] ?? ''));
            if ($label === '') continue;
            $url = $this->linkHref($topbarLink['url'] ?? '#', '#');
            $icon = trim($this->stringify($topbarLink['icon'] ?? ''));
            $topbarItems[] = '<a class="tb-corp-topbar-item tb-corp-topbar-link" href="' . $url . '">' . ($icon !== '' ? '<span class="tb-corp-topbar-ico" aria-hidden="true">' . $this->iconHtml($icon) . '</span>' : '') . $this->escape($label) . '</a>';
        }
        $slotHtml['topbar_msgs'] = '<div class="tb-corp-topbar-meta" data-tb-header-element="topbar_msgs"' . $this->inspectorSectionAttrs('topbar', 'topbar_enable', 'topbar_text', 'topbar_phone', 'topbar_email') . '>' . implode('<span class="tb-corp-topbar-sep" aria-hidden="true"></span>', $topbarItems) . '</div>';
        $corpLoginHtml = $loginLabel !== ''
            ? '<a class="tb-corp-topbar-link tb-corp-topbar-login" href="' . $loginUrl . '" data-tb-header-element="corp_login"' . $this->inspectorSectionAttrs('topbar', 'corporate_topbar_login_label', 'topbar_color', 'topbar_enable') . '>' . $this->escape($loginLabel) . '</a>'
            : '';
        $corpLangHtml = '<span class="tb-corp-lang" role="group" data-tb-header-element="corp_lang" aria-label="Language switch"' . $this->inspectorSectionAttrs('topbar', 'corporate_lang_active', 'topbar_color', 'topbar_enable') . '><a class="tb-corp-lang-link is-active" href="' . $langActiveUrl . '">' . $this->escape($langActive) . '</a><span class="tb-corp-lang-sep" aria-hidden="true">|</span><a class="tb-corp-lang-link" href="' . $langAltUrl . '">' . $this->escape($langAlt) . '</a></span>';
        if ($corpLoginHtml !== '') {
            $slotHtml['corp_login'] = $corpLoginHtml;
        }
        $slotHtml['corp_lang'] = $corpLangHtml;
        $hasExplicitCorpTopbarParts = in_array('corp_login', array_merge(...array_values($layoutRows)), true)
            || in_array('corp_lang', array_merge(...array_values($layoutRows)), true);
        $topbarSocialInner = ((!empty($resolvedHeader['actions']['show_social_topbar']) && !empty($resolvedHeader['actions']['social_links'])) ? $this->socialIconsHtml($resolvedHeader['actions']['social_links'], $safeId . '-corp-topbar', 'topbar') : '');
        if (! $hasExplicitCorpTopbarParts) {
            $topbarSocialInner = $corpLoginHtml . $corpLangHtml . $topbarSocialInner;
        }
        if ($topbarSocialInner !== '') {
            $slotHtml['topbar_social'] = '<div class="tb-corp-topbar-actions" data-tb-header-element="topbar_social"' . $this->inspectorSectionAttrs('topbar', 'topbar_enable', 'show_social_topbar', 'corporate_topbar_login_label') . '>' . $topbarSocialInner . '</div>';
        }
        $socialLinks = is_array($resolvedHeader['actions']['social_links'] ?? null) ? $resolvedHeader['actions']['social_links'] : (is_array($props['social_links'] ?? null) ? $props['social_links'] : []);
        if (!empty($resolvedHeader['actions']['show_social_main']) && $socialLinks !== []) {
            $slotHtml['social'] = $this->socialIconsHtml($socialLinks, $safeId . '-corp-main', 'main');
        }

        $renderRowSlots = static function (array $elements, array $slots): string {
            $html = '';
            foreach ($elements as $element) {
                if (isset($slots[$element])) $html .= $slots[$element];
            }
            return $html;
        };
        $topbarEnable = $this->flag($props['topbar_enable'] ?? true);
        $topbarStyleAttr = '';
        $topbarMobileClass = '';
        if ($topbarEnable) {
            $rawTopbarBg = trim($this->stringify($props['topbar_bg'] ?? ''));
            $rawGradStart = trim($this->stringify($props['topbar_gradient_start'] ?? ''));
            $rawGradEnd = trim($this->stringify($props['topbar_gradient_end'] ?? ''));
            $startColor = $this->cssColor($rawGradStart !== '' ? $rawGradStart : '#071a3d', '#071a3d');
            $endColor = $this->cssColor($rawGradEnd !== '' ? $rawGradEnd : '#0d3470', '#0d3470');
            $useSolidTopbarBg = $rawTopbarBg !== ''
                && $this->cssColor($rawTopbarBg, '') !== ''
                && (
                    ($rawGradStart === '' && $rawGradEnd === '')
                    || (strtolower($rawTopbarBg) !== '#071a3d' && strtolower($startColor) === '#071a3d' && strtolower($endColor) === '#0d3470')
                );
            $topbarBgCss = $useSolidTopbarBg
                ? $this->cssColor($rawTopbarBg, '#071a3d')
                : 'linear-gradient(90deg,' . $startColor . ',' . $endColor . ')';
            $topbarColor = $this->cssColor($props['topbar_color'] ?? '#cfe0ff', '#cfe0ff');
            $topbarAccent = $this->cssColor($props['topbar_accent_color'] ?? '', '');
            $topbarHeightRaw = $props['topbar_height'] ?? 38;
            $topbarHeight = max(0, min(200, is_numeric($topbarHeightRaw) ? (int) $topbarHeightRaw : 38));
            $topbarAlign = match ($props['topbar_align'] ?? 'between') {
                'center' => 'center', 'start' => 'flex-start', 'end' => 'flex-end', default => 'space-between',
            };
            $topbarItemsGapRaw = $props['topbar_items_gap'] ?? 22;
            $topbarItemsGap = max(0, min(64, is_numeric($topbarItemsGapRaw) ? (int) $topbarItemsGapRaw : 22));
            $topbarStyleAttr = ' style="' . $this->escapeAttr(
                'background:' . $topbarBgCss . ';color:' . $topbarColor . ';'
                . ($topbarAccent !== '' ? '--tb-hdr-topbar-accent:' . $topbarAccent . ';' : '')
                . '--tb-corp-topbar-align:' . $topbarAlign . ';--tb-corp-topbar-items-gap:' . $topbarItemsGap . 'px;'
                . ($topbarHeight > 0 ? '--tb-corp-topbar-h:' . $topbarHeight . 'px;' : '')
            ) . '"';
            $topbarMobileClass = $this->flag($props['topbar_hide_mobile'] ?? false) ? ' tb-corp-topbar--hide-mobile' : '';
        }
        $topbarInspector = $this->inspectorSectionAttrs('topbar', 'topbar_enable', 'topbar_bg', 'topbar_color', 'topbar_hide_mobile');

        // Row 3: nav + mega
        $navItems = '';
        foreach ($navLinks as $index => $link) {
            if (!is_array($link)) continue;
            $label = trim($this->stringify($link['label'] ?? ''));
            if ($label === '') continue;
            $url = $this->linkHref($link['url'] ?? '#', '#');
            $active = $this->flag($link['active'] ?? $link['is_active'] ?? false) || $index === 0 && !array_filter($navLinks, fn($l) => is_array($l) && $this->flag($l['active'] ?? $l['is_active'] ?? false));
            $activeClass = $active ? ' is-active' : '';
            $megaCols = is_array($link['mega_columns'] ?? null) ? $link['mega_columns'] : [];
            $hasMegaFlag = $this->flag($link['has_mega'] ?? false) || $this->flag($link['mega_enabled'] ?? false);
            $hasMegaPayload = $megaCols !== []
                || trim($this->stringify($link['mega_title'] ?? '')) !== ''
                || trim($this->stringify($link['mega_banner_image'] ?? '')) !== ''
                || trim($this->stringify($link['mega_banner_text'] ?? '')) !== ''
                || (! empty($link['mega_promo_cards']) && is_array($link['mega_promo_cards']));
            $hasMega = $hasMegaFlag && $hasMegaPayload;
            if ($hasMega) {
                $panelId = $safeId . '_mega_' . $index;
                $panel = $this->renderCorporateMegaPanel($megaCols, $panelId, $link);
                $navItems .= '<div class="tb-corp-nav-item tb-mega-menu-item' . $activeClass . '" data-tb-header-element="menu">'
                    . '<button type="button" class="tb-corp-nav-link tb-mega-menu-trigger" aria-expanded="false" aria-haspopup="true" aria-controls="' . $this->escapeAttr($panelId) . '">' . $this->escape($label)
                    . '<svg class="tb-corp-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>'
                    . '</button>'
                    . $panel
                    . '</div>';
            } else {
                $navItems .= '<div class="tb-corp-nav-item' . $activeClass . '" data-tb-header-element="menu">'
                    . '<a class="tb-corp-nav-link" href="' . $url . '"' . ($active ? ' aria-current="page"' : '') . '>' . $this->escape($label) . '</a>'
                    . '</div>';
            }
        }
        $slotHtml['menu'] = '<nav class="tb-corp-nav-list" data-tb-header-element="menu" data-widget-slot="menu"' . $this->inspectorSectionAttrs('menu', 'nav_links', 'menu_source', 'menu_align', 'menu_gap') . ' aria-label="' . $this->escapeAttr($menuLabel) . '">' . $navItems . '</nav>';

        $buildRowsMarkup = static function (array $rowsMap, string $bpSuffix = '') use ($slotHtml, $renderRowSlots, $topbarEnable, $topbarMobileClass, $topbarInspector, $topbarStyleAttr, $safeId): array {
            $bpSlots = $slotHtml;
            if ($bpSuffix !== '' && isset($bpSlots['menu'])) {
                $idPrefix = preg_quote($safeId . '_mega_', '/');
                $bpSlots['menu'] = (string) preg_replace(
                    '/\b(id|aria-controls)="' . $idPrefix . '(\d+)"/',
                    '$1="' . $safeId . '_mega_$2_' . $bpSuffix . '"',
                    $bpSlots['menu']
                );
            }
            $r1 = $rowsMap['row1'] ?? ['topbar_msgs'];
            $r2 = $rowsMap['row2'] ?? ['logo', 'search', 'cta', 'burger'];
            $r3 = $rowsMap['row3'] ?? ['menu'];
            $tb = '';
            if ($topbarEnable) {
                $tbContent = $renderRowSlots($r1, $bpSlots);
                $tb = '<div class="tb-corp-topbar' . $topbarMobileClass . '" data-tb-header-row="row1"' . $topbarInspector . $topbarStyleAttr . '><div class="tb-corp-topbar-inner">' . $tbContent . '</div></div>';
            }
            $mainHtml = '<div class="tb-corp-main" data-tb-header-row="row2"><div class="tb-corp-main-inner">' . $renderRowSlots($r2, $bpSlots) . '</div></div>';
            $r3Content = $renderRowSlots($r3, $bpSlots);
            $navHtml = $r3Content !== '' ? '<div class="tb-corp-nav" data-tb-header-row="row3"><div class="tb-corp-nav-inner">' . $r3Content . '</div></div>' : '';
            return [$tb, $mainHtml . $navHtml];
        };

        $tabletRaw = $props['header_rows_tablet'] ?? null;
        $mobileRaw = $props['header_rows_mobile'] ?? null;
        $hasResponsiveRows = (is_array($tabletRaw) && $tabletRaw !== []) || (is_array($mobileRaw) && $mobileRaw !== []);
        [$topbar, $stickyRowsHtml] = $buildRowsMarkup($layoutRows);
        if ($hasResponsiveRows) {
            $tabletRows = is_array($tabletRaw) && $tabletRaw !== []
                ? Header\HeaderLayoutResolver::resolve(array_replace($props, ['header_rows' => $tabletRaw]), $corpDef)['rows']
                : $layoutRows;
            $mobileRows = is_array($mobileRaw) && $mobileRaw !== []
                ? Header\HeaderLayoutResolver::resolve(array_replace($props, ['header_rows' => $mobileRaw]), $corpDef)['rows']
                : $layoutRows;
            [$tbTablet, $stickyTablet] = $buildRowsMarkup($tabletRows, 'tablet');
            [$tbMobile, $stickyMobile] = $buildRowsMarkup($mobileRows, 'mobile');
            $topbar = '<div class="tb-corp-bp tb-corp-bp--desktop">' . $topbar . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--tablet">' . $tbTablet . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--mobile">' . $tbMobile . '</div>';
            $stickyRowsHtml = '<div class="tb-corp-bp tb-corp-bp--desktop">' . $stickyRowsHtml . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--tablet">' . $stickyTablet . '</div>'
                . '<div class="tb-corp-bp tb-corp-bp--mobile">' . $stickyMobile . '</div>';
        }
        // Search panel
        $searchPanel = '';
        if ($searchEnabled) {
            [$searchAttrs, $hiddenSearchInputs, , $searchParam] = $this->searchForm($searchScope);
            $chipsBlock = $suggestChips !== '' ? '<div class="tb-corp-search-suggest"><span class="tb-corp-search-suggest-title">پیشنهادها:</span><div class="tb-corp-search-chips">' . $suggestChips . '</div></div>' : '';
            $liveBlock = '<div class="tb-corp-search-live" data-tb-corp-live hidden>'
                . '<p class="tb-corp-search-status" data-tb-corp-status aria-live="polite" hidden></p>'
                . '<div class="tb-corp-search-results" data-tb-corp-results></div>'
                . '<a class="tb-corp-search-all" data-tb-corp-all hidden></a>'
                . '</div>';
            $searchPanel = '<div class="tb-corp-search" id="' . $escRoot . '-search" aria-hidden="true">'
                . '<div class="tb-corp-search-inner">'
                . '<div class="tb-corp-search-head"><span class="tb-corp-search-title">' . $this->escape($searchTitle) . '</span><button type="button" class="tb-corp-search-close" data-tb-corp-search-close aria-label="بستن">×</button></div>'
                . '<form class="tb-corp-search-form"' . $searchAttrs . ' role="search">'
                . $hiddenSearchInputs
                . '<span class="tb-corp-search-ico" aria-hidden="true">' . $this->iconHtml('search') . '</span>'
                . '<input class="tb-corp-search-input" type="search" name="' . $this->escapeAttr($searchParam) . '" placeholder="' . $this->escapeAttr($searchPlaceholder) . '" aria-label="' . $this->escapeAttr($searchPlaceholder !== '' ? $searchPlaceholder : ($searchTitle !== '' ? $searchTitle : 'جستجو در سایت')) . '" autocomplete="off">'
                . '<button class="tb-corp-search-submit" type="submit">جستجو</button>'
                . '</form>'
                . $chipsBlock
                . $liveBlock
                . '</div></div>';
        }

        $drawer = $this->renderCorporateDrawer($props, $navLinks, $rootId, $menuLabel, $loginLabel, $loginUrl, $supportTitle, $supportPhone, $supportText, $searchScope);

        return $topbar . '<div class="tb-corp-sticky">' . $stickyRowsHtml . $searchPanel . '</div>' . $drawer;
    }

    private function corporatePhoneNumber(string $phone): string
    {
        $digits = strtr($phone, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $digits = preg_replace('/[^\d+]/', '', $digits) ?: '';
        if (str_starts_with($digits, '0')) {
            return '+98' . substr($digits, 1);
        }
        if (preg_match('/^98\d+$/', $digits) === 1) {
            return '+' . $digits;
        }

        return $digits !== '' ? $digits : $phone;
    }

    private function renderCorporateMegaPanel(array $columns, string $idBase, array $link = []): string
    {
        $cols = '';
        $count = 0;
        foreach ($columns as $col) {
            if (!is_array($col)) continue;
            $links = is_array($col['links'] ?? null) ? $col['links'] : (is_array($col['items'] ?? null) ? $col['items'] : []);
            $cards = is_array($col['cards'] ?? null) ? $col['cards'] : [];
            $items = '';
            foreach ($links as $item) {
                if (!is_array($item)) continue;
                $label = trim($this->stringify($item['label'] ?? $item['title'] ?? ''));
                if ($label === '') continue;
                $url = $this->linkHref($item['url'] ?? $item['href'] ?? '#', '#');
                $desc = trim($this->stringify($item['description'] ?? ''));
                $icon = $this->iconHtml($item['icon'] ?? 'file-text');
                $items .= '<a class="tb-corp-mega-item" href="' . $url . '">'
                    . '<span class="tb-corp-mega-icon" aria-hidden="true">' . $icon . '</span>'
                    . '<span class="tb-corp-mega-copy">'
                    . '<span class="tb-corp-mega-label">' . $this->escape($label) . '</span>'
                    . ($desc !== '' ? '<span class="tb-corp-mega-desc">' . $this->escape($desc) . '</span>' : '')
                    . '</span></a>';
            }
            foreach ($cards as $card) {
                if (!is_array($card)) continue;
                $label = trim($this->stringify($card['title'] ?? ''));
                if ($label === '') continue;
                $url = $this->linkHref($card['url'] ?? '#', '#');
                $desc = trim($this->stringify($card['description'] ?? ''));
                $items .= '<a class="tb-corp-mega-item" href="' . $url . '">'
                    . '<span class="tb-corp-mega-icon" aria-hidden="true">' . $this->iconHtml('sparkles') . '</span>'
                    . '<span class="tb-corp-mega-copy">'
                    . '<span class="tb-corp-mega-label">' . $this->escape($label) . '</span>'
                    . ($desc !== '' ? '<span class="tb-corp-mega-desc">' . $this->escape($desc) . '</span>' : '')
                    . '</span></a>';
            }
            if ($items === '') continue;
            $title = trim($this->stringify($col['title'] ?? ''));
            $cols .= '<div class="tb-corp-mega-col">'
                . ($title !== '' ? '<div class="tb-corp-mega-col-title">' . $this->escape($title) . '</div>' : '')
                . '<div class="tb-corp-mega-items">' . $items . '</div>'
                . '</div>';
            $count++;
        }
        $bannerImg = $this->escapeUrl($this->mediaSrc($link['mega_banner_image'] ?? ''), '');
        $bannerText = trim($this->stringify($link['mega_banner_text'] ?? ''));
        $bannerUrl = $this->linkHref($link['mega_banner_url'] ?? '#', '#');
        $bannerCta = trim($this->stringify($link['mega_banner_cta'] ?? ''));
        if ($bannerImg !== '' || $bannerText !== '') {
            $imgSrc = $bannerImg !== '' ? $bannerImg : '/images/storefront-v1/laptop-featured.avif';
            $cols .= '<div class="tb-corp-mega-col tb-corp-mega-col--banner">'
                . '<a class="tb-corp-mega-item" href="' . $bannerUrl . '" style="display:block;padding:10px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">'
                . '<img src="' . $imgSrc . '" alt="' . $this->escapeAttr($bannerText) . '" style="width:100%;height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;">'
                . ($bannerText !== '' ? '<span class="tb-corp-mega-label" style="display:block;font-weight:700;">' . $this->escape($bannerText) . '</span>' : '')
                . ($bannerCta !== '' ? '<span class="tb-corp-mega-desc" style="display:block;margin-top:4px;color:#1d4ed8;">' . $this->escape($bannerCta) . '</span>' : '')
                . '</a></div>';
            $count++;
        }
        if ($cols === '') return '';
        $megaHeader = '';
        $megaTitle = trim($this->stringify($link['mega_title'] ?? ''));
        $megaSub = trim($this->stringify($link['mega_subtitle'] ?? ''));
        if ($megaTitle !== '' || $megaSub !== '') {
            $megaHeader = '<div class="tb-corp-mega-head" style="margin-bottom:10px;padding-bottom:8px;border-bottom:1px solid #e2e8f0;">'
                . ($megaTitle !== '' ? '<div style="font-size:13px;font-weight:700;color:#0f172a;">' . $this->escape($megaTitle) . '</div>' : '')
                . ($megaSub !== '' ? '<div style="font-size:11.5px;color:#64748b;margin-top:2px;">' . $this->escape($megaSub) . '</div>' : '')
                . '</div>';
        }
        return '<div id="' . $this->escapeAttr($idBase) . '" class="tb-corp-mega" role="menu">' . $megaHeader . '<div class="tb-corp-mega-inner tb-corp-mega-inner--cols-' . max(1, min(4, $count)) . '">' . $cols . '</div></div>';
    }

    private function renderCorporateDrawer(array $props, array $navLinks, string $rootId, string $menuLabel, string $loginLabel, string $loginUrl, string $supportTitle, string $supportPhone, string $supportText, string $searchScope = 'all'): string
    {
        $escRoot = $this->escapeAttr($rootId);
        $items = '';
        foreach ($navLinks as $index => $link) {
            if (!is_array($link)) continue;
            $label = trim($this->stringify($link['label'] ?? ''));
            if ($label === '') continue;
            $url = $this->linkHref($link['url'] ?? '#', '#');
            $megaCols = is_array($link['mega_columns'] ?? null) ? $link['mega_columns'] : [];
            $hasMega = $this->flag($link['has_mega'] ?? false) && $megaCols !== [];
            $active = $this->flag($link['active'] ?? false) ? ' is-active' : '';
            if ($hasMega) {
                $sub = '';
                foreach ($megaCols as $col) {
                    if (!is_array($col)) continue;
                    foreach ((is_array($col['links'] ?? null) ? $col['links'] : (is_array($col['items'] ?? null) ? $col['items'] : [])) as $item) {
                        if (!is_array($item)) continue;
                        $l = trim($this->stringify($item['label'] ?? ''));
                        if ($l === '') continue;
                        $u = $this->linkHref($item['url'] ?? '#', '#');
                        $sub .= '<a class="tb-corp-drawer-sublink" href="' . $u . '">' . $this->escape($l) . '</a>';
                    }
                }
                $items .= '<div class="tb-corp-drawer-group' . $active . '">'
                    . '<button type="button" class="tb-corp-drawer-acc-toggle" aria-expanded="false"><span>' . $this->escape($label) . '</span><svg class="tb-corp-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>'
                    . '<div class="tb-corp-drawer-sub">' . $sub . '</div>'
                    . '</div>';
            } else {
                $items .= '<a class="tb-corp-drawer-link' . $active . '" href="' . $url . '">' . $this->escape($label) . '</a>';
            }
        }

        $ctaText = trim($this->stringify($props['cta_text'] ?? ''));
        $ctaUrl = $this->linkHref($props['cta_url'] ?? '#', '#');
        $cta = ($this->flag($props['drawer_show_ctas'] ?? true) && $ctaText !== '') ? '<a class="tb-corp-drawer-cta" href="' . $ctaUrl . '">' . $this->escape($ctaText) . '</a>' : '';
        $login = $loginLabel !== '' ? '<a class="tb-corp-drawer-login" href="' . $loginUrl . '">' . $this->escape($loginLabel) . '</a>' : '';
        $phoneHref = $supportPhone !== '' ? 'tel:' . $this->corporatePhoneNumber($supportPhone) : '#';
        $drawerLogo = '';
        if ($this->flag($props['drawer_show_logo'] ?? true)) {
            $brandName = trim($this->stringify($props['logo_text'] ?? ''));
            if ($brandName === '') {
                $brandName = trim($this->stringify($props['brand_name'] ?? 'پارس نوین'));
            }
            $brandTagline = trim($this->stringify($props['logo_tagline'] ?? ''));
            $brandMark = trim($this->stringify($props['logo_badge_symbol'] ?? 'پ')) ?: 'پ';
            $drawerImg = $this->escapeUrl($this->mediaSrc($props['mobile_logo'] ?? ''), '');
            if ($drawerImg === '') {
                $drawerImg = $this->escapeUrl($this->mediaSrc($props['logo_mobile_image'] ?? ''), '');
            }
            if ($drawerImg === '') {
                $drawerImg = $this->escapeUrl($this->mediaSrc($props['logo_image'] ?? ''), '');
            }
            if ($drawerImg === '') {
                $drawerImg = $this->escapeUrl($this->mediaSrc($props['logo_url_image'] ?? ''), '');
            }
            $drawerMarkHtml = $drawerImg !== ''
                ? '<img class="tb-corp-brand-img" style="height:36px;width:auto" src="' . $drawerImg . '" alt="' . $this->escapeAttr($brandName) . '" loading="lazy" decoding="async">'
                : '<span class="tb-corp-brand-mark">' . $this->escape($brandMark) . '</span>';
            $drawerLogo = '<a class="tb-corp-drawer-brand" href="' . $this->linkHref($props['logo_url'] ?? '/', '/') . '">' . $drawerMarkHtml . '<span class="tb-corp-brand-text"><span class="tb-corp-brand-name">' . $this->escape($brandName) . '</span>' . ($brandTagline !== '' ? '<span class="tb-corp-brand-tagline">' . $this->escape($brandTagline) . '</span>' : '') . '</span></a>';
        }
        $drawerSearch = '';
        if ($this->flag($props['drawer_show_search'] ?? false) && $this->flag($props['show_search'] ?? true)) {
            [$drawerSearchAttrs, $drawerSearchHiddenInputs, , $drawerSearchParam] = $this->searchForm($searchScope);
            $drawerSearch = '<form class="tb-corp-drawer-search"' . $drawerSearchAttrs . '>' . $drawerSearchHiddenInputs
                . '<input type="search" name="' . $this->escapeAttr($drawerSearchParam) . '" placeholder="' . $this->escapeAttr($props['search_placeholder'] ?? 'جستجو...') . '"><button type="submit" aria-label="جستجو">' . $this->iconHtml('search') . '</button></form>';
        }
        $drawerSocial = '';
        $drawerSocialLinks = is_array($props['social_links'] ?? null) ? $props['social_links'] : [];
        if ($this->flag($props['drawer_show_social'] ?? false) && $drawerSocialLinks !== []) {
            $drawerSocial = $this->socialIconsHtml($drawerSocialLinks, $rootId . '-corp-drawer', 'drawer');
        }
        $side = in_array($props['drawer_side'] ?? 'start', ['end', 'left'], true) ? 'left' : 'right';
        $width = $props['drawer_width'] ?? $props['mobile_drawer_width'] ?? 340;
        $width = is_numeric($width) ? max(240, min(600, (int) $width)) : 340;
        $drawerPanelStyle = '--tb-corp-drawer-width:' . $width . 'px;';
        if (trim($this->stringify($props['drawer_bg'] ?? '')) !== '') {
            $drawerPanelStyle .= '--tb-corp-drawer-bg:' . $this->cssColor($props['drawer_bg'], '#ffffff') . ';';
        }
        if (trim($this->stringify($props['drawer_text'] ?? '')) !== '') {
            $drawerPanelStyle .= '--tb-corp-drawer-text:' . $this->cssColor($props['drawer_text'], '#16233f') . ';';
        }

        return '<div class="tb-corp-drawer" id="' . $escRoot . '-drawer" aria-hidden="true">'
            . '<div class="tb-corp-drawer-overlay" data-tb-corp-drawer-close></div>'
            . '<aside class="tb-corp-drawer-panel tb-corp-drawer-panel--' . $side . '" style="' . $this->escapeAttr($drawerPanelStyle) . '" role="dialog" aria-modal="true" aria-label="' . $this->escapeAttr($menuLabel) . '"' . $this->inspectorSectionAttrs('mobile', 'drawer_side', 'drawer_width', 'drawer_show_ctas', 'drawer_show_logo') . '>'
            . '<div class="tb-corp-drawer-head">' . $drawerLogo . '<button type="button" class="tb-corp-drawer-close" data-tb-corp-drawer-close aria-label="بستن">×</button></div>'
            . $drawerSearch
            . '<div class="tb-corp-drawer-body">' . $items . '</div>'
            . '<div class="tb-corp-drawer-foot">'
            . $cta
            . $login
            . $drawerSocial
            . '<div class="tb-corp-drawer-support">'
            . '<div class="tb-corp-drawer-support-title">' . $this->escape($supportTitle) . '</div>'
            . ($supportPhone !== '' ? '<a class="tb-corp-drawer-support-phone" href="' . $this->escapeAttr($phoneHref) . '" dir="ltr">' . $this->escape($supportPhone) . '</a>' : '')
            . ($supportText !== '' ? '<div class="tb-corp-drawer-support-text">' . $this->escape($supportText) . '</div>' : '')
            . '</div></div>'
            . '</aside></div>';
    }

    /**
     * One Mega Menu dropdown item — real multi-column layout, an optional
     * promotional banner, hover/focus reveal on desktop (pure CSS, no JS
     * needed there) and a tap-to-toggle fallback on touch devices (the
     * inline script below, scoped to this exact item via a unique id, safe
     * to include once per item since each carries its own idempotency
     * guard matching this file's renderCarousel() convention).
     */
    /**
     * @return array{columns: array<int, array{title: string, links: array<int, array{url: string, label: string}>}>, banner_image?: string, banner_url?: string, banner_text?: string}|null
     */
    private function normalizeMegaMenuData(array $link): ?array
    {
        $common = [
            'banner_image' => $this->mediaSrc($link['mega_banner_image'] ?? ''),
            'banner_url' => $this->linkValue($link['mega_banner_url'] ?? ''),
            'banner_text' => (string) ($link['mega_banner_text'] ?? ''),
            'banner_cta' => (string) ($link['mega_banner_cta'] ?? ''),
            'feature_subtitle' => (string) ($link['mega_feature_subtitle'] ?? ''),
            'show_desktop' => array_key_exists('mega_show_desktop', $link) ? $this->flag($link['mega_show_desktop']) : true,
            'mobile_behavior' => in_array($link['mega_mobile_behavior'] ?? '', ['accordion', 'flat', 'hidden'], true) ? $link['mega_mobile_behavior'] : 'accordion',
            'promo_cards' => $this->normalizeMegaPromoCards($link['mega_promo_cards'] ?? null),
        ];

        // Commercial Productization fase-2 (real column/group structure):
        // `mega_columns` is a genuine nested repeater — [{title, items:[
        // {label,url,icon,image}]}] — each column an independently authored
        // group, never inferred by matching duplicate text. This is now the
        // primary, preferred shape the Canvas editor writes.
        $columnsRaw = $link['mega_columns'] ?? null;
        if (is_string($columnsRaw) && trim($columnsRaw) !== '') {
            $columnsRaw = json_decode($columnsRaw, true);
        }
        if (is_array($columnsRaw) && !empty($columnsRaw)) {
            $columns = [];
            foreach ($columnsRaw as $col) {
                if (!is_array($col)) {
                    continue;
                }
                $links = [];
                foreach ((array) ($col['items'] ?? $col['links'] ?? []) as $it) {
                    if (!is_array($it)) {
                        continue;
                    }
                    $itLabel = (string) ($it['label'] ?? '');
                    if ($itLabel === '') {
                        continue;
                    }
                    $links[] = [
                        'url' => $this->linkValue($it['url'] ?? '#'),
                        'label' => $itLabel,
                        'icon' => (string) ($it['icon'] ?? ''),
                        'image' => $this->mediaSrc($it['image'] ?? ''),
                        // ADR-084: an optional short badge and its token colour.
                        'badge' => is_scalar($it['badge'] ?? null) ? mb_substr(trim((string) $it['badge']), 0, 24) : '',
                        'badge_variant' => in_array($it['badge_variant'] ?? '', self::MEGA_BADGE_VARIANTS, true) ? $it['badge_variant'] : 'primary',
                        'description' => is_scalar($it['description'] ?? null) ? mb_substr(trim((string) $it['description']), 0, 160) : '',
                        'icon_svg' => (string) ($it['icon_svg'] ?? ''),
                        'item_type' => in_array($it['item_type'] ?? '', ['link', 'plan'], true) ? $it['item_type'] : 'link',
                        'plan_meta' => is_scalar($it['plan_meta'] ?? null) ? mb_substr(trim((string) $it['plan_meta']), 0, 120) : '',
                        'plan_price' => is_scalar($it['plan_price'] ?? null) ? mb_substr(trim((string) $it['plan_price']), 0, 80) : '',
                        'plan_hot' => !empty($it['plan_hot']),
                    ];
                }
                if (empty($links) && trim((string) ($col['title'] ?? '')) === '') {
                    continue;
                }
                $columns[] = [
                    'title' => (string) ($col['title'] ?? ''),
                    'subtitle' => is_scalar($col['subtitle'] ?? null) ? mb_substr(trim((string) $col['subtitle']), 0, 120) : '',
                    'icon' => (string) ($col['icon'] ?? ''),
                    'image' => $this->mediaSrc($col['image'] ?? ''),
                    'show_all_label' => is_scalar($col['show_all_label'] ?? null) ? mb_substr(trim((string) $col['show_all_label']), 0, 60) : '',
                    'show_all_url' => $this->linkValue($col['show_all_url'] ?? ''),
                    'icon_svg' => (string) ($col['icon_svg'] ?? ''),
                    'links' => $links,
                ];
            }
            if (!empty($columns)) {
                return $common + ['columns' => $columns, 'footer_text' => (string) ($link['mega_footer_text'] ?? ''), 'footer_items' => is_array($link['mega_footer_items'] ?? null) ? $link['mega_footer_items'] : [], 'footer_demo_label' => (string) ($link['mega_footer_demo_label'] ?? 'مشاهده دمو'), 'footer_demo_url' => $this->linkValue($link['mega_footer_demo_url'] ?? ''), 'footer_cta_label' => (string) ($link['mega_footer_cta_label'] ?? 'شروع رایگان'), 'footer_cta_url' => $this->linkValue($link['mega_footer_cta_url'] ?? '')];
            }
        }

        // Older flat-repeater shape (grouped by duplicate column_title) —
        // kept as a fallback for previously authored content only; the
        // editor no longer writes this shape.
        $flatItems = $link['mega_items'] ?? null;
        if (is_string($flatItems) && trim($flatItems) !== '') {
            $flatItems = json_decode($flatItems, true);
        }
        if (is_array($flatItems) && !empty($flatItems)) {
            $columns = [];
            foreach ($flatItems as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $colTitle = (string) ($row['column_title'] ?? '');
                $linkLabel = (string) ($row['link_label'] ?? '');
                if ($linkLabel === '') {
                    continue;
                }
                if (!isset($columns[$colTitle])) {
                    $columns[$colTitle] = ['title' => $colTitle, 'links' => []];
                }
                $columns[$colTitle]['links'][] = ['url' => (string) ($row['link_url'] ?? '#'), 'label' => $linkLabel];
            }
            if (!empty($columns)) {
                return $common + ['columns' => array_values($columns)];
            }
        }

        // Legacy raw-JSON shape (programmatic/seeder authoring).
        $mega = $link['mega'] ?? null;
        if (is_string($mega) && trim($mega) !== '') {
            $mega = json_decode($mega, true);
        }
        if (is_array($mega) && !empty($mega['columns'])) {
            return $mega + $common;
        }

        return null;
    }

    /** ADR-084: the badge colours a mega sub-item may use (theme tokens only). */
    private const MEGA_BADGE_VARIANTS = ['primary', 'accent', 'success', 'warning', 'neutral'];

    /** ADR-084: a mega panel shows at most two promo cards. */
    private const MEGA_PROMO_LIMIT = 2;

    /**
     * ADR-084: the promo cards under a mega panel's columns — the first
     * two with a title, each {eyebrow, title, url, icon}.
     *
     * @return list<array{eyebrow: string, title: string, url: mixed, icon: string}>
     */
    private function normalizeMegaPromoCards(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return [];
        }
        $cards = [];
        foreach ($raw as $card) {
            if (!is_array($card) || !is_scalar($card['title'] ?? null) || trim((string) $card['title']) === '') {
                continue;
            }
            $cards[] = [
                'eyebrow' => is_scalar($card['eyebrow'] ?? null) ? mb_substr(trim((string) $card['eyebrow']), 0, 60) : '',
                'title' => mb_substr(trim((string) $card['title']), 0, 90),
                'url' => $this->linkValue($card['url'] ?? '#'),
                'icon' => array_key_exists('icon', $card) ? (is_scalar($card['icon']) ? (string) $card['icon'] : '') : 'arrow-left',
            ];
            if (count($cards) === self::MEGA_PROMO_LIMIT) {
                break;
            }
        }

        return $cards;
    }

    private function burgerIconSvg(string $variant): string
    {
        return match ($variant) {
            'staggered' => '<svg class="tb-icon-svg tb-burger-svg tb-burger-svg--staggered" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="6.5" x2="20" y2="6.5"/><line x1="4" y1="12" x2="15" y2="12"/><line x1="4" y1="17.5" x2="11" y2="17.5"/></svg>',
            'minimal' => '<svg class="tb-icon-svg tb-burger-svg tb-burger-svg--minimal" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/></svg>',
            'dots_lines' => '<svg class="tb-icon-svg tb-burger-svg tb-burger-svg--dots-lines" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="5" cy="7" r="1.2" fill="currentColor" stroke="none"/><line x1="9" y1="7" x2="20" y2="7"/><circle cx="5" cy="12" r="1.2" fill="currentColor" stroke="none"/><line x1="9" y1="12" x2="20" y2="12"/><circle cx="5" cy="17" r="1.2" fill="currentColor" stroke="none"/><line x1="9" y1="17" x2="20" y2="17"/></svg>',
            'grid' => '<svg class="tb-icon-svg tb-burger-svg tb-burger-svg--grid" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="6" cy="6" r="1.8"/><circle cx="12" cy="6" r="1.8"/><circle cx="18" cy="6" r="1.8"/><circle cx="6" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="18" cy="12" r="1.8"/><circle cx="6" cy="18" r="1.8"/><circle cx="12" cy="18" r="1.8"/><circle cx="18" cy="18" r="1.8"/></svg>',
            'squares' => '<svg class="tb-icon-svg tb-burger-svg tb-burger-svg--squares" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.6"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.6"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.6"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.6"/></svg>',
            'rounded_bars' => '<svg class="tb-icon-svg tb-burger-svg tb-burger-svg--rounded-bars" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="3.5" y="5" width="17" height="2.8" rx="1.4"/><rect x="3.5" y="10.6" width="17" height="2.8" rx="1.4"/><rect x="3.5" y="16.2" width="17" height="2.8" rx="1.4"/></svg>',
            default => $this->iconHtml('menu'),
        };
    }

    private function isNavUrlActive(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || $url === '#' || str_starts_with($url, '#') || str_starts_with($url, 'javascript:') || str_starts_with($url, 'tel:') || str_starts_with($url, 'mailto:')) {
            return false;
        }
        $currentUrl = trim($this->stringify($this->context['current_url'] ?? ''));
        if ($currentUrl === '' && function_exists('request')) {
            try {
                $currentUrl = (string) request()->getPathInfo();
            } catch (\Throwable) {
                $currentUrl = '';
            }
        }
        if ($currentUrl === '') {
            return false;
        }
        $currPath = '/' . ltrim((string) (parse_url($currentUrl, PHP_URL_PATH) ?: '/'), '/');
        $currPath = $currPath === '/' ? '/' : rtrim($currPath, '/');
        $linkPath = '/' . ltrim((string) (parse_url($url, PHP_URL_PATH) ?: '/'), '/');
        $linkPath = $linkPath === '/' ? '/' : rtrim($linkPath, '/');
        return $currPath === $linkPath;
    }

    /**
     * @param array<string, mixed> $link
     * @return array{class: string, style: string}
     */
    private function navLinkCustomStyleAttrs(array $link): array
    {
        $bg = $this->escapeAttr($this->cssColor($link['bg_color'] ?? null, ''));
        $fg = $this->escapeAttr($this->cssColor($link['text_color'] ?? null, ''));
        if ($bg === '' && $fg === '') {
            return ['class' => '', 'style' => ''];
        }
        $style = '';
        if ($bg !== '') {
            $style .= '--tb-link-custom-bg:' . $bg . ';';
        }
        if ($fg !== '') {
            $style .= '--tb-link-custom-color:' . $fg . ';';
        }
        return [
            'class' => ' tb-nav-link--custom-bg',
            'style' => ' style="' . $style . '"',
        ];
    }

    /**
     * Complete Salimi drawer: every mega column, item detail, plan, footer and CTA.
     * It is rendered once inside the shared drawer and has no desktop panel copy.
     */
    private function renderSalimiDrawerAccordions(string $parentId, array $mega): string
    {
        $html = '';
        foreach ((array) ($mega['columns'] ?? []) as $i => $col) {
            if (!is_array($col)) continue;
            $title = trim((string) ($col['title'] ?? ''));
            if ($title === '') continue;
            $subtitle = trim((string) ($col['subtitle'] ?? ''));
            $links = '';
            foreach ((array) ($col['links'] ?? []) as $link) {
                if (!is_array($link)) continue;
                $label = trim((string) ($link['label'] ?? ''));
                if ($label === '') continue;
                $url = $this->linkHref($link['url'] ?? '#', '#');
                $isActive = !empty($link['is_active']) || $this->isNavUrlActive($url);
                $activeClass = $isActive ? ' is-active' : '';
                $ariaCurrent = $isActive ? ' aria-current="page"' : '';
                $customStyle = $this->navLinkCustomStyleAttrs($link);
                $description = trim((string) ($link['description'] ?? ''));
                $badge = trim((string) ($link['badge'] ?? ''));
                $itemType = (string) ($link['item_type'] ?? 'link');
                if ($itemType === 'plan') {
                    $meta = trim((string) ($link['plan_meta'] ?? ''));
                    $price = trim((string) ($link['plan_price'] ?? ''));
                    $hot = !empty($link['plan_hot']) ? ' tb-nav-header-drawer-plan--hot' : '';
                    $links .= '<a href="' . $url . '" class="tb-nav-header-drawer-acc-link tb-nav-header-drawer-plan' . $hot . $activeClass . $customStyle['class'] . '"' . $ariaCurrent . $customStyle['style'] . '>'
                        . '<span class="tb-nav-header-drawer-plan-main"><strong>' . $this->escape($label) . '</strong>'
                        . ($meta !== '' ? '<small>' . $this->escape($meta) . '</small>' : '') . '</span>'
                        . ($price !== '' ? '<b>' . $this->escape($price) . '</b>' : '')
                        . '</a>';
                } else {
                    $linkIconSvg = trim((string) ($link['icon_svg'] ?? ''));
                    $linkIconHtml = $linkIconSvg !== ''
                        ? $this->isolateAndSanitizeSvg($linkIconSvg, $parentId . '-drawer-item', null)
                        : $this->iconHtml((string) ($link['icon'] ?? ''));
                    $drawerIconBox = $linkIconHtml !== '' ? '<span class="tb-nav-header-drawer-link-icon" aria-hidden="true">' . $linkIconHtml . '</span>' : '';
                    $links .= '<a href="' . $url . '" class="tb-nav-header-drawer-acc-link' . $activeClass . $customStyle['class'] . '"' . $ariaCurrent . $customStyle['style'] . '>'
                        . $drawerIconBox
                        . '<span class="tb-nav-header-drawer-link-main"><strong>' . $this->escape($label) . '</strong>'
                        . ($description !== '' ? '<small>' . $this->escape($description) . '</small>' : '') . '</span>'
                        . ($badge !== '' ? '<span class="tb-mega-badge">' . $this->escape($badge) . '</span>' : '')
                        . '</a>';
                }
            }
            $accId = 'tb-salimi-acc-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $parentId) . '-' . ($i + 1);
            $html .= '<div class="tb-nav-header-drawer-acc tb-nav-header-drawer-only">'
                . '<button type="button" class="tb-nav-header-drawer-acc-toggle" aria-expanded="false" aria-controls="' . $this->escapeAttr($accId) . '">'
                . '<span><strong>' . $this->escape($title) . '</strong>'
                . ($subtitle !== '' ? '<small>' . $this->escape($subtitle) . '</small>' : '') . '</span>'
                . '<span class="tb-nav-header-drawer-acc-chev" aria-hidden="true">' . $this->iconHtml('chevron-down') . '</span>'
                . '</button>'
                . '<div class="tb-nav-header-drawer-acc-body" id="' . $this->escapeAttr($accId) . '">' . $links . '</div>'
                . '</div>';
        }
        $footerItems = is_array($mega['footer_items'] ?? null) ? $mega['footer_items'] : [];
        if ($footerItems !== []) {
            $footerHtml = '';
            foreach ($footerItems as $footerItem) {
                $footerLabel = is_array($footerItem) ? ($footerItem['label'] ?? '') : (string) $footerItem;
                if (trim((string) $footerLabel) === '') continue;
                $footerHtml .= '<span class="tb-nav-header-drawer-footer-item"><span class="tb-nav-header-drawer-footer-star" aria-hidden="true">✦</span><span>' . $this->escape($footerLabel) . '</span></span>';
            }
            $html .= '<div class="tb-nav-header-drawer-footer tb-nav-header-drawer-only">' . $footerHtml
                . (($mega['footer_demo_url'] ?? '') !== '' ? '<a href="' . $this->linkHref($mega['footer_demo_url'], '#') . '">' . $this->escape($mega['footer_demo_label'] ?? '') . '</a>' : '')
                . (($mega['footer_cta_url'] ?? '') !== '' ? '<a class="tb-nav-header-drawer-footer-cta" href="' . $this->linkHref($mega['footer_cta_url'], '#') . '">' . $this->escape($mega['footer_cta_label'] ?? '') . '</a>' : '')
                . '</div>';
        }
        return $html;
    }

    private function renderMegaMenuItem(string $parentId, string $url, string $label, array $mega, string $iconHtml = ''): string
    {
        static $counter = 0;
        $itemId = "tb-mega-{$parentId}-" . (++$counter);

        $hasActiveChild = false;
        $columnsHtml = '';
        foreach ((array) ($mega['columns'] ?? []) as $col) {
            $colTitle = $this->escape(is_array($col) ? ($col['title'] ?? '') : '');
            $colLinks = is_array($col) ? ($col['links'] ?? []) : [];
            $linksHtml = '';
            foreach ((array) $colLinks as $l) {
                $lUrl = $this->linkHref(is_array($l) ? ($l['url'] ?? '') : '', '#');
                $lLabel = $this->escape(is_array($l) ? ($l['label'] ?? '') : (string) $l);
                if ($lLabel === '') {
                    continue;
                }
                $lActive = (is_array($l) && !empty($l['is_active'])) || $this->isNavUrlActive($lUrl);
                if ($lActive) {
                    $hasActiveChild = true;
                }
                $lActiveClass = $lActive ? ' is-active' : '';
                $lAriaCurrent = $lActive ? ' aria-current="page"' : '';
                $lCustomStyle = is_array($l) ? $this->navLinkCustomStyleAttrs($l) : ['class' => '', 'style' => ''];
                $lIconSvg = is_array($l) ? trim((string) ($l['icon_svg'] ?? '')) : '';
                $lIcon = $lIconSvg !== ''
                    ? $this->isolateAndSanitizeSvg($lIconSvg, $parentId . '-item', null)
                    : $this->iconHtml(is_array($l) ? ($l['icon'] ?? '') : '');
                $lImage = trim((string) (is_array($l) ? ($l['image'] ?? '') : ''));
                $mediaHtml = '';
                if ($lImage !== '') {
                    $mediaHtml = $this->imageWithFallback($lImage, $lLabel, 'width:1.75rem;height:1.75rem;border-radius:0.375rem;flex-shrink:0;');
                } elseif ($lIcon !== '') {
                    $mediaHtml = "<span class=\"tb-mega-menu-link-icon\">{$lIcon}</span>";
                }
                $lBadge = is_array($l) ? trim((string) ($l['badge'] ?? '')) : '';
                $itemType = is_array($l) ? ($l['item_type'] ?? 'link') : 'link';
                if ($itemType === 'plan') {
                    $planMeta = is_array($l) ? trim((string) ($l['plan_meta'] ?? '')) : '';
                    $planPrice = is_array($l) ? trim((string) ($l['plan_price'] ?? '')) : '';
                    $planHot = is_array($l) && !empty($l['plan_hot']);
                    $planClasses = 'tb-mega-menu-link tb-mega-menu-plan' . ($planHot ? ' tb-mega-menu-plan--hot' : '') . $lActiveClass . $lCustomStyle['class'];
                    $linksHtml .= "<a href=\"{$lUrl}\" class=\"{$planClasses}\"{$lAriaCurrent}{$lCustomStyle['style']}>"
                        . '<span class="tb-mega-menu-plan-body">'
                        . '<span class="tb-mega-menu-plan-title">' . $lLabel . ($lBadge !== '' ? '<span class="tb-mega-badge tb-mega-badge--' . (in_array($l['badge_variant'] ?? '', self::MEGA_BADGE_VARIANTS, true) ? $l['badge_variant'] : 'primary') . '">' . $this->escape($lBadge) . '</span>' : '') . '</span>'
                        . ($planMeta !== '' ? '<small class="tb-mega-menu-plan-meta">' . $this->escape($planMeta) . '</small>' : '')
                        . '</span>'
                        . ($planPrice !== '' ? '<span class="tb-mega-menu-plan-price">' . $this->escape($planPrice) . '</span>' : '')
                        . '</a>';
                    continue;
                }
                if ($lBadge !== '') {
                    $variant = in_array($l['badge_variant'] ?? '', self::MEGA_BADGE_VARIANTS, true) ? $l['badge_variant'] : 'primary';
                    $textHtml = "<span class=\"tb-mega-menu-link-text\"><span>{$lLabel}</span><span class=\"tb-mega-badge tb-mega-badge--{$variant}\">" . $this->escape($lBadge) . '</span></span>';
                } else {
                    $textHtml = "<span>{$lLabel}</span>";
                }
                $description = is_array($l) ? trim((string) ($l['description'] ?? '')) : '';
                if ($description !== '') {
                    $textHtml .= '<small class="tb-mega-menu-link-description">' . $this->escape($description) . '</small>';
                }
                $linksHtml .= "<a href=\"{$lUrl}\" class=\"tb-mega-menu-link{$lActiveClass}{$lCustomStyle['class']}\"{$lAriaCurrent}{$lCustomStyle['style']}>{$mediaHtml}<span class=\"tb-mega-menu-link-body\">{$textHtml}</span></a>";
            }
            if ($colTitle === '' && $linksHtml === '') {
                continue;
            }
            $colSubtitle = $this->escape(is_array($col) ? ($col['subtitle'] ?? '') : '');
            $colIconSvg = is_array($col) ? trim((string) ($col['icon_svg'] ?? '')) : '';
            $colIconHtml = $colIconSvg !== '' ? '<span class="tb-mega-menu-col-icon" aria-hidden="true">' . $colIconSvg . '</span>' : '';
            $colImage = trim((string) (is_array($col) ? ($col['image'] ?? '') : ''));
            $colImageHtml = '';
            if ($colImage !== '') {
                $colImageHtml = $this->imageWithFallback($colImage, $colTitle !== '' ? $colTitle : 'تصویر ستون', 'width:100%;height:auto;max-height:8rem;border-radius:0.5rem;margin-bottom:0.75rem;');
            }
            $columnsHtml .= "<div class=\"tb-mega-menu-col\">"
                . ($colImageHtml !== '' ? "<div class=\"tb-mega-menu-col-image\">{$colImageHtml}</div>" : '')
                . ($colTitle !== '' ? "<div class=\"tb-mega-menu-col-title\">{$colIconHtml}{$colTitle}</div>" : '')
                . ($colSubtitle !== '' ? "<div class=\"tb-mega-menu-col-subtitle\">{$colSubtitle}</div>" : '')
                . "<div class=\"tb-mega-menu-col-links\">{$linksHtml}</div>"
                . "</div>";
        }

        // Phase 1 (ADR-067): the promo slot — image, title and an optional
        // call to action, all from the nested repeater item.
        $bannerImage = trim((string) ($mega['banner_image'] ?? ''));
        $bannerTextRaw = trim((string) ($mega['banner_text'] ?? ''));
        $bannerCtaRaw = trim((string) ($mega['banner_cta'] ?? ''));
        $bannerHtml = '';
        if ($bannerImage !== '' || $bannerTextRaw !== '' || $bannerCtaRaw !== '') {
            $bannerImage = $bannerImage !== '' ? $bannerImage : '/images/storefront-v1/laptop-featured.avif';
            $bannerUrl = $this->linkHref($mega['banner_url'] ?? '', '#');
            $bannerText = $this->escape($bannerTextRaw);
            $bannerCta = $this->escape($bannerCtaRaw);
            $bannerImgHtml = $this->imageWithFallback($bannerImage, (string) ($mega['banner_text'] ?? $label), 'width:100%;height:100%;');
            $bannerHtml = "<a href=\"{$bannerUrl}\" class=\"tb-mega-menu-banner\">"
                . "<div class=\"tb-mega-menu-banner-img\">{$bannerImgHtml}</div>"
                . ($bannerText !== '' ? "<div class=\"tb-mega-menu-banner-text\">{$bannerText}</div>" : '')
                . ($bannerCta !== '' ? "<span class=\"tb-mega-menu-banner-cta\">{$bannerCta} " . $this->iconHtml('arrow-left') . '</span>' : '')
                . "</a>";
        }

        // ADR-084: up to two promo cards under the columns (desktop only).
        $promoHtml = '';
        $promos = is_array($mega['promo_cards'] ?? null) ? array_slice($mega['promo_cards'], 0, self::MEGA_PROMO_LIMIT) : [];
        foreach ($promos as $card) {
            if (!is_array($card) || trim((string) ($card['title'] ?? '')) === '') {
                continue;
            }
            $cardUrl = $this->linkHref($card['url'] ?? '', '#');
            $cardIcon = trim((string) ($card['icon'] ?? ''));
            $promoHtml .= "<a href=\"{$cardUrl}\" class=\"tb-mega-menu-promo\">"
                . (trim((string) ($card['eyebrow'] ?? '')) !== '' ? '<span class="tb-mega-menu-promo-eyebrow">' . $this->escape($card['eyebrow']) . '</span>' : '')
                . '<span class="tb-mega-menu-promo-title">' . ($cardIcon !== '' ? '<span class="tb-mega-menu-promo-icon" aria-hidden="true">' . $this->iconHtml($cardIcon) . '</span>' : '') . '<span>' . $this->escape($card['title']) . '</span></span>'
                . '</a>';
        }
        $panelBody = "<div class=\"tb-mega-menu-cols\">{$columnsHtml}</div>";
        if ($promoHtml !== '') {
            $promoClass = 'tb-mega-menu-promos' . (substr_count($promoHtml, 'class="tb-mega-menu-promo"') === 1 ? ' tb-mega-menu-promos--single' : '');
            $panelBody = "<div class=\"tb-mega-menu-main\">{$panelBody}<div class=\"{$promoClass}\">{$promoHtml}</div></div>";
        }
        $footerHtml = '';
        $footerText = trim((string) ($mega['footer_text'] ?? ''));
        $demoLabel = trim((string) ($mega['footer_demo_label'] ?? ''));
        $demoUrl = $this->linkHref($mega['footer_demo_url'] ?? '', '');
        $ctaLabel = trim((string) ($mega['footer_cta_label'] ?? ''));
        $ctaUrl = $this->linkHref($mega['footer_cta_url'] ?? '', '');
        $footerItemsHtml = '';
        $footerScalarCount = 0;
        $footerItems = is_array($mega['footer_items'] ?? null) ? $mega['footer_items'] : [];
        foreach ($footerItems as $fItem) {
            if (is_array($fItem)) {
                $fLabel = trim((string) ($fItem['label'] ?? ''));
                $fIcon = trim((string) ($fItem['icon'] ?? 'sparkles'));
                if ($fLabel !== '') {
                    $footerItemsHtml .= '<span class="tb-mega-menu-footer-item">' . ($fIcon !== '' ? '<span aria-hidden="true">' . $this->iconHtml($fIcon) . '</span> ' : '') . $this->escape($fLabel) . '</span>';
                }
            } elseif (is_scalar($fItem) && trim((string) $fItem) !== '') {
                if ($footerScalarCount > 0) {
                    $footerItemsHtml .= '<span class="tb-mega-menu-footer-sep" aria-hidden="true"></span>';
                }
                $footerItemsHtml .= '<span class="tb-mega-menu-footer-item"><span aria-hidden="true">✦</span> ' . $this->escape(trim((string) $fItem)) . '</span>';
                $footerScalarCount++;
            }
        }
        if ($footerText !== '' || $footerItemsHtml !== '' || ($demoLabel !== '' && $demoUrl !== '') || ($ctaLabel !== '' && $ctaUrl !== '')) {
            $demoArrow = preg_match('/[←→]/u', $demoLabel) === 1 ? '' : ' ' . $this->iconHtml('arrow-left');
            $footerSepDemo = ($footerScalarCount > 0 && $demoLabel !== '' && $demoUrl !== '')
                ? '<span class="tb-mega-menu-footer-sep" aria-hidden="true"></span>'
                : '';
            $footerHtml = '<div class="tb-mega-menu-footer">'
                . ($footerText !== '' ? '<span class="tb-mega-menu-footer-text">' . $this->escape($footerText) . '</span>' : '')
                . ($footerItemsHtml !== '' ? '<div class="tb-mega-menu-footer-items">' . $footerItemsHtml . '</div>' : '')
                . $footerSepDemo
                . (($demoLabel !== '' && $demoUrl !== '') ? '<a class="tb-mega-menu-footer-demo" href="' . $demoUrl . '">' . $this->escape($demoLabel) . $demoArrow . '</a>' : '')
                . (($ctaLabel !== '' && $ctaUrl !== '') ? '<a class="tb-mega-menu-footer-cta" href="' . $ctaUrl . '">' . $this->escape($ctaLabel) . '</a>' : '')
                . '</div>';
        }

        $showDesktop = ($mega['show_desktop'] ?? true) !== false;
        $mobileBehavior = $mega['mobile_behavior'] ?? 'accordion';
        $mobileBehavior = in_array($mobileBehavior, ['accordion', 'flat', 'hidden'], true) ? $mobileBehavior : 'accordion';
        $itemClasses = 'tb-mega-menu-item tb-mega-mobile-' . $mobileBehavior . ($showDesktop ? '' : ' tb-mega-desktop-hidden');
        $this->headerNeedsScript = true;

        // Toggling (touch, keyboard, Esc, outside click) is delegated in
        // blocks/site-header.js, so a cloned copy (the host's mobile menu)
        // works too — no per-item inline script.
        $triggerDirectActive = $this->isNavUrlActive($url);
        $triggerActiveClass = ($triggerDirectActive || $hasActiveChild) ? ' is-active' : '';
        $triggerAriaCurrent = $triggerDirectActive ? ' aria-current="page"' : '';
        $triggerCustomStyle = $this->navLinkCustomStyleAttrs($mega);
        return "<div class=\"{$itemClasses}\" id=\"{$itemId}\">
            <a href=\"{$url}\" class=\"tb-nav-header-link tb-mega-menu-trigger{$triggerActiveClass}{$triggerCustomStyle['class']}\"{$triggerAriaCurrent}{$triggerCustomStyle['style']} aria-haspopup=\"true\" aria-expanded=\"false\" aria-controls=\"{$itemId}-panel\">{$iconHtml}{$label}<span class=\"tb-mega-menu-caret\" aria-hidden=\"true\">" . $this->iconHtml('chevron-down') . "</span></a>
            <div class=\"tb-mega-menu-panel\" id=\"{$itemId}-panel\">
                {$panelBody}
                {$bannerHtml}
                {$footerHtml}
            </div>
        </div>";
    }

    public function headerIconHtml(mixed $value): string
    {
        $raw = $this->iconHtml($value);
        if ($raw === '') {
            return '';
        }

        return '<span class="tb-header-icon-slot" aria-hidden="true">' . $raw . '</span>';
    }

    public function renderTopBarHtml(array $topbar, array $socialLinks = []): string
    {
        if (empty($topbar['enabled'])) {
            return '';
        }

        $topbarHideMobile = !empty($topbar['hide_mobile']) ? ' tb-topbar--hide-mobile' : '';
        $topbarBg = $this->escapeAttr($this->cssColor($topbar['bg'] ?? '', ''));
        $topbarColor = $this->escapeAttr($this->cssColor($topbar['color'] ?? '', ''));
        $topbarAccent = $this->escapeAttr($this->cssColor($topbar['accent_color'] ?? '', 'var(--tb-primary,#c8a253)'));
        $gradientStart = $this->escapeAttr($this->cssColor($topbar['gradient_start'] ?? '', ''));
        $gradientEnd = $this->escapeAttr($this->cssColor($topbar['gradient_end'] ?? '', ''));
        $topbarPattern = ($topbar['pattern'] ?? 'none') === 'geometric' ? ' tb-topbar--pattern' : '';
        $patternOpacity = max(0, min(40, (int) ($topbar['pattern_opacity'] ?? 12))) / 100;
        $topbarStyle = '';
        if ($topbarBg !== '') $topbarStyle .= "background:{$topbarBg};";
        if ($gradientStart !== '' && $gradientEnd !== '') $topbarStyle .= "background:linear-gradient(90deg,{$gradientStart},{$gradientEnd});";
        if ($topbarColor !== '') $topbarStyle .= "color:{$topbarColor};";
        $topbarStyle .= "--tb-hdr-topbar-accent:{$topbarAccent};--tb-hdr-topbar-pattern-opacity:{$patternOpacity};";
        $topbarHeight = isset($topbar['height']) && is_numeric($topbar['height']) ? max(0, min(200, (int) $topbar['height'])) : 0;
        if ($topbarHeight > 0) {
            $topbarStyle .= "--tb-hdr-topbar-h:{$topbarHeight}px;height:{$topbarHeight}px;min-height:{$topbarHeight}px;";
        }
        $topbarStyleAttr = $topbarStyle !== '' ? ' style="' . $topbarStyle . '"' : '';

        $topbarStart = '';
        $topbarPhone = trim($this->stringify($topbar['phone'] ?? ''));
        if ($topbarPhone !== '') {
            $phoneClean = preg_replace('/[^\d+]/', '', $topbarPhone);
            $topbarStart .= '<a href="tel:' . $this->escapeAttr($phoneClean) . '" class="tb-topbar-item">' . $this->iconHtml('phone') . '<span>' . $this->escape($topbarPhone) . '</span></a>';
        }
        $topbarEmail = trim($this->stringify($topbar['email'] ?? ''));
        if ($topbarEmail !== '') {
            $topbarStart .= '<a href="mailto:' . $this->escapeAttr($topbarEmail) . '" class="tb-topbar-item">' . $this->iconHtml('mail') . '<span>' . $this->escape($topbarEmail) . '</span></a>';
        }
        $topbarAddress = trim($this->stringify($topbar['address'] ?? ''));
        if ($topbarAddress !== '') {
            $topbarStart .= '<span class="tb-topbar-item">' . $this->iconHtml('map-pin') . '<span>' . $this->escape($topbarAddress) . '</span></span>';
        }
        $topbarText = trim($this->stringify($topbar['text'] ?? ''));
        $badge = trim($this->stringify($topbar['badge'] ?? ''));
        $badgeHtml = $badge !== '' ? '<span class="tb-topbar-badge">' . $this->escape($badge) . '</span>' : '';
        if (empty($topbar['hide_msgs']) && ($topbarText !== '' || $badgeHtml !== '')) {
            $highlight = trim($this->stringify($topbar['highlight'] ?? ''));
            $textHtml = $this->escape($topbarText);
            if ($highlight !== '' && $topbarText !== '') {
                if (str_contains($topbarText, $highlight)) {
                    $parts = explode($highlight, $topbarText, 2);
                    $textHtml = $this->escape($parts[0]) . '<b>' . $this->escape($highlight) . '</b>' . $this->escape($parts[1]);
                } else {
                    $toLatinDigits = static fn (string $s): string => strtr($s, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
                    $normText = $toLatinDigits($topbarText);
                    $normHigh = $toLatinDigits($highlight);
                    $pos = mb_stripos($normText, $normHigh);
                    if ($pos !== false) {
                        $len = mb_strlen($normHigh);
                        $before = mb_substr($topbarText, 0, $pos);
                        $match = mb_substr($topbarText, $pos, $len);
                        $after = mb_substr($topbarText, $pos + $len);
                        $textHtml = $this->escape($before) . '<b>' . $this->escape($match) . '</b>' . $this->escape($after);
                    }
                }
            }
            if ($textHtml !== '' && str_contains($textHtml, '🎁')) {
                $giftSvg = '<span class="tb-topbar-gift-icon" aria-hidden="true" style="display:inline-flex;align-items:center;vertical-align:-0.2em;color:#FFE08A;margin-inline-end:4px;">' . $this->iconHtml('gift') . '</span>';
                $textHtml = str_replace('🎁', $giftSvg, $textHtml);
            }
            $topbarStart .= '<span class="tb-topbar-item tb-topbar-text">' . $badgeHtml . ($textHtml !== '' ? '<span>' . $textHtml . '</span>' : '') . '</span>';
        }

        $topbarEnd = '';
        $topbarEndText = trim($this->stringify($topbar['end_text'] ?? ''));
        if ($topbarEndText !== '') {
            $endUrl = $this->linkHref($topbar['end_url'] ?? '', '');
            $endTag = $endUrl !== '' ? 'a href="' . $endUrl . '"' : 'span';
            $endClose = $endUrl !== '' ? 'a' : 'span';
            $topbarEnd .= '<' . $endTag . ' class="tb-topbar-item tb-topbar-end-text"><span>' . $this->escape($topbarEndText) . '</span></' . $endClose . '>';
        }
        $topbarLinks = is_array($topbar['links'] ?? null) ? $topbar['links'] : [];
        if (!empty($topbarLinks)) {
            $linksHtml = '';
            foreach ($topbarLinks as $tbLink) {
                if (!is_array($tbLink)) continue;
                $lbl = trim($this->stringify($tbLink['label'] ?? ''));
                $url = $this->linkHref($tbLink['url'] ?? '#', '#');
                $icn = trim($this->stringify($tbLink['icon'] ?? ''));
                if ($lbl === '' && $icn === '') continue;
                $icnHtml = $icn !== '' ? $this->iconHtml($icn) . ' ' : '';
                $linksHtml .= '<a href="' . $url . '" class="tb-topbar-link">' . $icnHtml . $this->escape($lbl) . '</a>';
            }
            if ($linksHtml !== '') {
                $topbarEnd .= '<div class="tb-topbar-links">' . $linksHtml . '</div>';
            }
        }
        if (!empty($topbar['social_links_enabled']) && !empty($socialLinks)) {
            $topbarSocial = $this->socialIconsHtml($socialLinks, 'topbar-social', 'topbar', false, 'tb-topbar-social', true);
            if ($topbarSocial !== '') {
                if ($topbarEnd !== '') {
                    $topbarEnd .= '<span class="tb-topbar-divider" aria-hidden="true"></span>';
                }
                $topbarEnd .= $topbarSocial;
            }
        }

        if ($topbarStart === '' && $topbarEnd === '' && empty($topbar['custom_slots'])) {
            return '';
        }

        $itemOrder = is_array($topbar['item_order'] ?? null) ? $topbar['item_order'] : null;
        $customSlots = is_array($topbar['custom_slots'] ?? null) ? $topbar['custom_slots'] : [];
        if ($itemOrder !== null && ($customSlots !== [] || $itemOrder !== ['topbar_msgs', 'topbar_social'])) {
            $orderedInnerHtml = '';
            $msgsRendered = false;
            $socialRendered = false;
            $msgsBlock = $topbarStart !== '' ? '<div class="tb-topbar-start">' . $topbarStart . '</div>' : '';
            $socialBlock = $topbarEnd !== '' ? '<div class="tb-topbar-end">' . $topbarEnd . '</div>' : '';
            foreach ($itemOrder as $slotKey) {
                $slotKey = (string) $slotKey;
                if ($slotKey === 'topbar_msgs' && !$msgsRendered) {
                    $orderedInnerHtml .= $msgsBlock;
                    $msgsRendered = true;
                } elseif ($slotKey === 'topbar_social' && !$socialRendered) {
                    $orderedInnerHtml .= $socialBlock;
                    $socialRendered = true;
                } elseif (isset($customSlots[$slotKey]) && $customSlots[$slotKey] !== '') {
                    $orderedInnerHtml .= '<div class="tb-topbar-custom-items">' . $customSlots[$slotKey] . '</div>';
                }
            }
            if (!$msgsRendered && $msgsBlock !== '') {
                $orderedInnerHtml .= $msgsBlock;
            }
            if (!$socialRendered && $socialBlock !== '') {
                $orderedInnerHtml .= $socialBlock;
            }
            $topbarBodyHtml = $orderedInnerHtml;
        } else {
            $topbarBodyHtml = ($topbarStart !== '' ? '<div class="tb-topbar-start">' . $topbarStart . '</div>' : '')
                . ($topbarEnd !== '' ? '<div class="tb-topbar-end">' . $topbarEnd . '</div>' : '');
        }

        if ($topbarBodyHtml === '') {
            return '';
        }

        return '<div class="tb-nav-header-topbar' . $topbarHideMobile . $topbarPattern . '"' . $topbarStyleAttr . $this->inspectorTargetAttrs('topbar', 'topbar_bg', 'topbar_hide_mobile', 'topbar_badge', 'topbar_accent_color') . '>'
            . '<div class="tb-nav-header-topbar-inner">'
            . $topbarBodyHtml
            . '</div></div>';
    }

    /**
     * ADR-088 — the legacy header_modern_v1 editor stored camelCase props.
     * Rendering now happens through the canonical nav_header base, so those
     * keys are translated here once instead of every reader growing legacy
     * branches. A canonical key that already carries a value is never
     * overridden. Navigation/brand aliases are also handled by
     * HeaderDataResolver; the duplicates are deliberate: this map keeps the
     * direct render path (Canvas admin, tests) identical to the host path.
     */
    private const LEGACY_MODERN_HEADER_ALIASES = [
        'bgColor' => 'bg_color',
        'textColor' => 'text_color',
        'ctaColor' => 'cta_color_start',
        'ctaGlowColor' => 'cta_glow_color',
        'ctaGlow' => 'cta_glow_enabled',
        'phoneGlowColor' => 'phone_glow_color',
        'phoneGlow' => 'phone_glow_enabled',
        'brandName' => 'logo_text',
        'logoUrl' => 'logo_image',
        'homeUrl' => 'logo_url',
        'mobileLogoUrl' => 'mobile_logo',
        'menuItems' => 'nav_links',
        'ctaText' => 'cta_text',
        'ctaUrl' => 'cta_url',
    ];

    /** @param array<string, mixed> $props */
    private function normalizeLegacyModernHeaderProps(array $props): array
    {
        foreach (self::LEGACY_MODERN_HEADER_ALIASES as $legacy => $canonical) {
            // brandName is the legacy spelling of the canonical brand_name;
            // either canonical key outranks it.
            if ($legacy === 'brandName' && (isset($props['brand_name']) || isset($props['logo_text']))) {
                continue;
            }
            $canonicalMissing = !array_key_exists($canonical, $props)
                || $props[$canonical] === ''
                || $props[$canonical] === null;
            if (!$canonicalMissing) {
                continue;
            }
            if (array_key_exists($legacy, $props) && $props[$legacy] !== '' && $props[$legacy] !== null) {
                $props[$canonical] = $props[$legacy];
            }
        }

        // The legacy schema named the search control `box`/`icon`; the
        // canonical schema names the same states `input`/`icon`.
        if (!isset($props['search_mode']) && isset($props['searchMode'])) {
            $props['search_mode'] = $props['searchMode'] === 'icon' ? 'icon' : 'input';
        }

        return $props;
    }

    public function renderNavHeader(array $props, string $inner, string $id): string
    {
        $siteEntitlements = $this->siteAssetEntitlements();
        $props = HeaderSkinPolicy::sanitizeProps($props, $siteEntitlements);
        $skin = HeaderSkinPolicy::effectiveSkin($props, $siteEntitlements);

        // Canonical Salimi data backfill: preserve every authored field, fill
        // only missing factory content (brand/topbar/navigation/mega/footer)
        // so older saved blocks and newly applied skins render identically.
        $rawSkinKey = strtolower(trim($this->stringify($props['_preset_slug'] ?? $props['preset_slug'] ?? $props['header_skin'] ?? '')));
        $isSalimiProps = in_array($rawSkinKey, ['header-salimi-mega', 'salimi_mega', 'salimi-mega', 'header_salimi_mega', 'salimi'], true)
            || $skin === 'header-salimi-mega';
        if ($isSalimiProps) {
            $authoredProps = $props;
            $defaults = SharedHeaderSchema::salimiDefaults();
            $props = array_replace($defaults, $props);
            // Fill missing reference fields for legacy payloads without stomping authored values.
            foreach (['logo_svg', 'topbar_badge', 'topbar_text', 'topbar_highlight', 'topbar_end_text', 'topbar_end_url', 'cta2_icon', 'drawer_cta_text', 'drawer_cta_url', 'drawer_cta2_text', 'drawer_cta2_url'] as $k) {
                $av = $authoredProps[$k] ?? null;
                $isEmpty = !is_scalar($av) || trim((string) $av) === '';
                if ($isEmpty && isset($defaults[$k])) {
                    $props[$k] = $defaults[$k];
                }
            }
            // Preserve authored CTA labels/urls when present; otherwise use reference defaults.
            foreach (['cta_text', 'cta_url'] as $k) {
                $av = $authoredProps[$k] ?? null;
                if (!is_scalar($av) || trim((string) $av) === '') {
                    $props[$k] = $defaults[$k];
                }
            }
            if ($this->flag($authoredProps['show_login_btn'] ?? true)) {
                foreach (['cta2_text', 'cta2_url'] as $k) {
                    $av = $authoredProps[$k] ?? null;
                    if (!is_scalar($av) || trim((string) $av) === '') {
                        $props[$k] = $defaults[$k];
                    }
                }
            }
            $authoredNavLinks = $authoredProps['nav_links'] ?? null;
            $hasAuthoredMega = false;
            if (is_array($authoredNavLinks)) {
                foreach ($authoredNavLinks as $authoredLink) {
                    if (is_array($authoredLink) && is_array($authoredLink['mega_columns'] ?? null) && $authoredLink['mega_columns'] !== []) {
                        $hasAuthoredMega = true;
                        break;
                    }
                }
            }
            $factoryLinks = SharedHeaderSchema::salimiNavLinks();
            $factoryMega = $factoryLinks[0] ?? [];
            if (! is_array($authoredNavLinks) || $authoredNavLinks === []) {
                $props['nav_links'] = $factoryLinks;
            } else {
                // Canonical mega payload: replace every authored mega_columns/footer
                // with the factory menu, while preserving authored scalar fields
                // (label, url, icon, identity) on each link.
                $megaIndex = 0;
                $resultLinks = [];
                foreach ($authoredNavLinks as $idx => $authoredLink) {
                    if (!is_array($authoredLink)) continue;
                    $megaCols = $authoredLink['mega_columns'] ?? null;
                    $hasMega = (!empty($authoredLink['has_mega'])) || (is_array($megaCols) && $megaCols !== []);
                    if ($hasMega) {
                        $factoryMegaCopy = $factoryMega;
                        foreach (['label','url','icon','_uid','_id'] as $scalarKey) {
                            if (array_key_exists($scalarKey, $authoredLink) && is_scalar($authoredLink[$scalarKey])) {
                                $factoryMegaCopy[$scalarKey] = $authoredLink[$scalarKey];
                            }
                        }
                        $resultLinks[] = $factoryMegaCopy;
                        $megaIndex++;
                        continue;
                    }
                    $resultLinks[] = $authoredLink;
                }
                if ($megaIndex === 0) {
                    $resultLinks = $factoryLinks;
                } else {
                    // Keep authored plain links, but append missing canonical plain links
                    // only when an old payload has none after the mega link.
                    $hasPlain = false;
                    foreach ($resultLinks as $resultLink) {
                        if (!is_array($resultLink)) continue;
                        if (empty($resultLink['has_mega']) && (!is_array($resultLink['mega_columns'] ?? null) || $resultLink['mega_columns'] === [])) {
                            $hasPlain = true;
                            break;
                        }
                    }
                    if (!$hasPlain) {
                        foreach (array_slice($factoryLinks, 1) as $factoryPlain) $resultLinks[] = $factoryPlain;
                    }
                }
                $props['nav_links'] = $resultLinks;
            }
            $props['_preset_slug'] = 'header-salimi-mega';
            $props['header_skin'] = 'header-salimi-mega';
        }

        // Sanobar Net owns its markup and must only run when HeaderSkinPolicy
        // confirms the site holds `header:header-sanobar-net` entitlement.
        // Emit the shared cart drawer script whenever cart is enabled with
        // valid host endpoints so the mini-cart drawer opens/closes identically
        // to the base nav_header.
        if ($skin === 'header-sanobar-net') {
            $siteEndpoints = $this->siteEndpoints();
            $rendered = SanobarNetHeaderRenderer::render(
                $props,
                array_merge($this->context ?? [], [
                    'block_id' => $id,
                    'media_resolver' => is_callable($this->context['media_resolver'] ?? null)
                        ? $this->context['media_resolver']
                        : fn (mixed $value): string => $this->mediaSrc($value),
                    'dark_toggle_html' => ! empty($props['show_dark_toggle'])
                        ? $this->renderDarkModeToggle($id, 'desktop')
                        : '',
                    'site_endpoints' => $siteEndpoints,
                ]),
                $this->isEditorRendering()
            );

            $cartEndpoints = $this->cartEndpoints();
            $showCart = ! empty($props['show_cart']) && $cartEndpoints !== null;
            $searchRoutes = is_array($siteEndpoints['search'] ?? null) ? $siteEndpoints['search'] : [];
            $searchAll = is_array($searchRoutes['all'] ?? null) ? $searchRoutes['all'] : [];
            $hasSearchRoute = ! empty($props['show_search']) && trim((string) ($searchAll['action'] ?? '')) !== '';
            if ($showCart || $hasSearchRoute) {
                $rendered .= $this->siteFormsAssets();
            }
            if (! empty($props['show_search'])) {
                $rendered .= $this->siteHeaderAssets();
            }
            if ($showCart) {
                $rendered .= $this->cartAssets();
            }

            return $rendered;
        }
        $isGlass = $skin === 'glass_nimbus';
        $isModern = $skin === 'modern';
        $isCurved = $skin === 'curved';
        $this->curvedInspectorSections = $isCurved;
        $rawCartEffect = trim($this->stringify($props['cart_active_effect'] ?? 'shake'));
        if ($rawCartEffect === 'blink_glow') {
            $rawCartEffect = 'glow';
        } elseif ($rawCartEffect === 'shimmer') {
            $rawCartEffect = 'pulse';
        }
        $this->currentCartActiveEffect = in_array($rawCartEffect, ['none', 'shake', 'swing', 'bounce', 'pulse', 'heartbeat', 'glow'], true) ? $rawCartEffect : 'shake';
        // ADR-091: the header's neutral data model (top bar, social sides,
        // search mode, curved circle) is resolved once through the canonical
        // resolver so every skin renders the same persisted settings.
        $resolvedHeader = HeaderDataResolver::resolve($props, array_replace($this->context, ['site_entitlements' => $siteEntitlements]));
        $showSocialMainResolved = (bool) ($resolvedHeader['actions']['show_social_main'] ?? false);
        $showSocialTopbarResolved = (bool) ($resolvedHeader['actions']['show_social_topbar'] ?? true);

        $safeId = preg_replace('/[^A-Za-z0-9_-]/', '-', $id) ?: 'header';
        $rootId = 'tb-' . $safeId;
        $menuPanelId = $rootId . '-menu-panel';
        $searchFormId = $rootId . '-search-form';
        $searchInputId = $rootId . '-search';

        $background = $this->escapeAttr($this->cssColor($props['bg_color'] ?? null, 'var(--tb-surface, #fff)'));
        $textColor = $this->escapeAttr($this->cssColor($props['text_color'] ?? null, 'var(--tb-text, #172033)'));
        $rawGlowColor = trim($this->stringify($props['cta_glow_color'] ?? ''));
        $glowEnabled = $this->flag($props['cta_glow_enabled'] ?? false) || $rawGlowColor !== '';
        $glowColor = $this->escapeAttr($this->cssColor($rawGlowColor, 'var(--tb-primary, #c2410c)'));

        $logoText = trim($this->stringify($props['logo_text'] ?? ($props['brand_name'] ?? '')));
        $escapedLogoText = $this->escape($logoText);
        $badgeSymbol = trim($this->stringify($props['logo_badge_symbol'] ?? ''));
        $badgeSymbolHtml = $badgeSymbol !== '' ? '<span class="tb-nav-header-logo-badge tb-header-nimbus__badge" aria-hidden="true">' . $this->escape($badgeSymbol) . '</span>' : '';
        $logoSvgRaw = trim($this->stringify($props['logo_svg'] ?? ''));
        $logoSvgSanitized = $logoSvgRaw !== '' ? $this->isolateAndSanitizeSvg($logoSvgRaw, $safeId . '-logo', $logoText !== '' ? $logoText : null) : '';
        $badgeSvgHtml = $logoSvgSanitized !== '' ? '<span class="tb-nav-header-logo-badge tb-nav-header-logo-badge--svg" aria-hidden="true">' . $logoSvgSanitized . '</span>' : '';
        $logoAlt = $this->escapeAttr($props['logo_alt'] ?? ($logoText !== '' ? $logoText : 'لوگو'));
        $logoUrl = $this->linkHref($props['logo_url'] ?? ($props['home_url'] ?? '/'), '/');
        $desktopLogoImage = $this->escapeUrl($this->mediaSrc($props['logo_image'] ?? ''), '');
        if ($desktopLogoImage === '') {
            $desktopLogoImage = $this->escapeUrl($this->mediaSrc($props['logo_url_image'] ?? ''), '');
        }
        $mobileLogoImage = $this->escapeUrl($this->mediaSrc($props['mobile_logo'] ?? ''), '');
        if ($mobileLogoImage === '') {
            $mobileLogoImage = $this->escapeUrl($this->mediaSrc($props['logo_mobile_image'] ?? ''), '');
        }
        $rawLogoHeight = $props['logo_height'] ?? 40;
        $rawMobileLogoHeight = $props['logo_height_mobile'] ?? 32;
        $logoHeight = max(20, min(120, is_numeric($rawLogoHeight) ? (int) $rawLogoHeight : 40));
        $mobileLogoHeight = max(16, min(96, is_numeric($rawMobileLogoHeight) ? (int) $rawMobileLogoHeight : 32));

        $logoAnim = $this->escapeAttr(trim($this->stringify($props['logo_animation'] ?? 'none')));
        $logoAnimClass = ($logoAnim !== '' && $logoAnim !== 'none') ? ' tb-logo-anim--' . $logoAnim : '';
        $logoAnimDurRaw = trim($this->stringify($props['logo_animation_duration'] ?? '5s'));
        $logoAnimDur = is_numeric($logoAnimDurRaw) ? $logoAnimDurRaw . 's' : ($logoAnimDurRaw !== '' ? $logoAnimDurRaw : '5s');
        $animDurStyle = ($logoAnim !== '' && $logoAnim !== 'none') ? ' style="--tb-hdr-logo-anim-dur:' . $logoAnimDur . ';"' : '';

        $iconsAnim = $this->escapeAttr(trim($this->stringify($props['header_icons_animation'] ?? 'none')));
        $iconsAnimClass = ($iconsAnim !== '' && $iconsAnim !== 'none') ? ' tb-hdr-icons-anim--' . $iconsAnim : '';

        $logoImageHtml = '';
        if ($desktopLogoImage !== '') {
            $logoImageHtml = '<img src="' . $desktopLogoImage . '" alt="' . $logoAlt . '" class="tb-nav-header-logo-img' . $logoAnimClass . '"' . $animDurStyle . ' height="' . $logoHeight . '" decoding="async">';
        }
        $siteLogoHtml = '';
        if ($logoImageHtml === '' && $badgeSvgHtml === '' && $logoText === '' && is_string($this->context['site_logo_html'] ?? null)) {
            $siteLogoHtml = $this->context['site_logo_html'];
        }
        if ($logoImageHtml === '' && $badgeSvgHtml === '' && $logoText === '' && $siteLogoHtml === '') {
            if (class_exists('\Illuminate\Support\Facades\View') && \Illuminate\Support\Facades\View::exists('components.site-brand')) {
                $siteLogoHtml = \Illuminate\Support\Facades\View::make('components.site-brand', [
                    'class' => 'tb-nav-header-logo',
                    'anim' => $logoAnim,
                    'animDur' => $logoAnimDur,
                ])->render();
            } else {
                $sunSvg = str_replace(['class="tb-icon-svg ', 'width="24" height="24"'], ['class="tb-fa-sun-svg tb-icon-svg ', 'width="26" height="26"'], $this->iconHtml('sun-solar'));
                $siteLogoHtml = '<a href="' . $logoUrl . '" class="tb-nav-header-logo" style="display:inline-flex;align-items:center;gap:0.6rem;text-decoration:none;color:inherit;font-weight:700;"><span class="tb-nav-header-logo-icon' . $logoAnimClass . '" style="color:var(--tb-primary, var(--platform-primary, #FF7900));font-size:1.4rem;display:inline-flex;align-items:center;' . ($logoAnim !== '' && $logoAnim !== 'none' ? '--tb-hdr-logo-anim-dur:' . $logoAnimDur . ';' : '') . '" aria-hidden="true">' . $sunSvg . '</span><span>خانه</span></a>';
            }
        }
        if ($siteLogoHtml !== '') {
            $siteLogoHtml = preg_replace('/<a([^>]*?)class="([^"]*)\btb-logo-anim--[a-zA-Z0-9_-]+\b([^"]*)"/i', '<a$1class="$2$3"', $siteLogoHtml);
            if ($logoAnim !== '' && $logoAnim !== 'none') {
                if (preg_match('/<span[^>]*\btb-nav-header-logo-icon\b[^>]*>/i', $siteLogoHtml)) {
                    $siteLogoHtml = preg_replace('/class="([^"]*\btb-nav-header-logo-icon\b[^"]*)"/i', 'class="$1' . $logoAnimClass . '"', $siteLogoHtml);
                } elseif (preg_match('/<img[^>]*\btb-nav-header-logo-img\b[^>]*>/i', $siteLogoHtml)) {
                    $siteLogoHtml = preg_replace('/class="([^"]*\btb-nav-header-logo-img\b[^"]*)"/i', 'class="$1' . $logoAnimClass . '"', $siteLogoHtml);
                } elseif (preg_match('/<img\b[^>]*>/i', $siteLogoHtml)) {
                    $siteLogoHtml = preg_replace('/<img\b([^>]*?)class="([^"]*)"/i', '<img$1class="$2' . $logoAnimClass . '"', $siteLogoHtml);
                }
                if (!str_contains($siteLogoHtml, '--tb-hdr-logo-anim-dur')) {
                    $siteLogoHtml = preg_replace('/style="([^"]*)"/', 'style="$1;--tb-hdr-logo-anim-dur:' . $logoAnimDur . ';"', $siteLogoHtml, 1);
                }
            } else {
                $siteLogoHtml = preg_replace('/\s*\btb-logo-anim--[a-zA-Z0-9_-]+\b/', '', $siteLogoHtml);
            }
        }
        // ADR-084: the text lockup (icon, coloured second part, tagline). It
        // applies only to a text name; without any of the three the markup is
        // exactly as before.
        $logoIconName = trim($this->stringify($props['logo_icon'] ?? ''));
        $logoAccent = $this->escape(mb_substr(trim($this->stringify($props['logo_text_accent'] ?? '')), 0, 60));
        $logoTagline = $this->escape(mb_substr(trim($this->stringify($props['logo_tagline'] ?? '')), 0, 90));
        $effectiveBadgeHtml = $desktopLogoImage === '' ? ($badgeSvgHtml !== '' ? $badgeSvgHtml : $badgeSymbolHtml) : '';
        $logoLockup = $logoText !== '' && ($logoIconName !== '' || $logoAccent !== '' || $logoTagline !== '');
        if ($logoLockup) {
            $desktopLogoContent = $logoImageHtml
                . $effectiveBadgeHtml
                . ($desktopLogoImage === '' && $badgeSvgHtml === '' && $logoIconName !== '' ? '<span class="tb-nav-header-logo-icon' . $logoAnimClass . '"' . $animDurStyle . ' aria-hidden="true">' . $this->iconHtml($logoIconName) . '</span>' : '')
                . '<span class="tb-nav-header-logo-text tb-nav-header-logo-lockup">'
                . '<span class="tb-nav-header-logo-title">' . $escapedLogoText . ($logoAccent !== '' ? ' <span class="tb-nav-header-logo-accent">' . $logoAccent . '</span>' : '') . '</span>'
                . ($logoTagline !== '' ? '<span class="tb-nav-header-logo-tagline">' . $logoTagline . '</span>' : '')
                . '</span>';
        } else {
            $desktopLogoContent = $logoImageHtml
                . $effectiveBadgeHtml
                . ($logoIconName !== '' && $desktopLogoImage === '' && $badgeSvgHtml === '' ? '<span class="tb-nav-header-logo-icon' . $logoAnimClass . '"' . $animDurStyle . ' aria-hidden="true">' . $this->iconHtml($logoIconName) . '</span>' : '')
                . ($escapedLogoText !== '' && ($desktopLogoImage !== '' || $badgeSvgHtml !== '') ? '<span class="tb-nav-header-logo-text">' . $escapedLogoText . '</span>' : '')
                . ($logoImageHtml === '' && $siteLogoHtml === '' && $badgeSvgHtml === '' ? ($logoIconName !== '' ? '<span class="tb-nav-header-logo-icon' . $logoAnimClass . '"' . $animDurStyle . ' aria-hidden="true">' . $this->iconHtml($logoIconName) . '</span>' : '') . $escapedLogoText : '');
        }
        $desktopLogo = '';
        if ($siteLogoHtml !== '') {
            $desktopLogo = '<div class="tb-nav-header-logo-slot tb-nav-header-logo-slot--desktop"' . $this->inspectorTargetAttrs('logo', 'logo_height', 'sticky') . '>' . $siteLogoHtml . '</div>';
        } elseif ($desktopLogoContent !== '') {
            $desktopLogoStyle = ($desktopLogoImage !== '')
                ? ' style="--tb-logo-h:' . $logoHeight . 'px;--tb-logo-h-m:' . $mobileLogoHeight . 'px"'
                : '';
            $desktopLogo = '<div class="tb-nav-header-logo-slot tb-nav-header-logo-slot--desktop"' . $this->inspectorTargetAttrs('logo', 'logo_height', 'sticky') . '><a href="' . $logoUrl . '" class="tb-nav-header-logo' . ($desktopLogoImage !== '' ? ' tb-nav-header-logo--image' : '') . '"' . $desktopLogoStyle . ' data-widget-slot="logo"' . $this->inspectorTargetAttrs('logo', 'logo_height', 'sticky') . '>' . $desktopLogoContent . '</a></div>';
        }

        $mobileLogo = '';
        if ($mobileLogoImage !== '') {
            $mobileLogo = '<div class="tb-nav-header-logo-slot tb-nav-header-logo-slot--mobile"' . $this->inspectorTargetAttrs('logo', 'logo_height_mobile', 'sticky') . '><a href="' . $logoUrl . '" class="tb-nav-header-logo tb-nav-header-logo--image tb-nav-header-logo--mobile" style="--tb-logo-h:' . $mobileLogoHeight . 'px;--tb-logo-h-m:' . $mobileLogoHeight . 'px" data-widget-slot="logo"' . $this->inspectorTargetAttrs('logo', 'logo_height_mobile', 'sticky') . '><img src="' . $mobileLogoImage . '" alt="' . $logoAlt . '" class="tb-nav-header-logo-img' . $logoAnimClass . '" style="--tb-hdr-logo-anim-dur:' . $logoAnimDur . ';" height="' . $mobileLogoHeight . '" decoding="async"></a></div>';
        }
        if ($desktopLogo === '' && $mobileLogo === '') {
            $desktopLogo = '<div class="tb-nav-header-logo-slot tb-nav-header-logo-slot--desktop"' . $this->inspectorTargetAttrs('logo', 'logo_height', 'sticky') . '><span class="tb-nav-header-logo" data-widget-slot="logo"' . $this->inspectorTargetAttrs('logo', 'logo_height', 'sticky') . '>' . ($logoText !== '' ? $logoText : 'خانه') . '</span></div>';
        }

        $menuHtml = '';
        $menuItemHtmls = [];
        $hasMegaMenu = false;
        if (trim($inner) !== '') {
            $menuHtml = $inner;
        } elseif (($props['nav_source'] ?? '') === 'menu' && is_string($this->context['menu_html'] ?? null) && trim($this->context['menu_html']) !== '') {
            $menuHtml = $this->context['menu_html'];
        } else {
            $resolvedHeader = \SaaSPlatform\ThemeRuntime\Header\HeaderDataResolver::resolve(
                $props,
                array_replace($this->context, ['site_entitlements' => $siteEntitlements])
            );
            $links = $resolvedHeader['navigation']['items'];
            foreach ($links as $link) {
                if (!is_array($link)) {
                    continue;
                }
                $label = $this->escape($link['label'] ?? '');
                if ($label === '') {
                    continue;
                }
                $url = $this->linkHref($link['url'] ?? '#', '#');
                // ADR-084: an optional icon before the item's label with bounding-box lock.
                $linkIcon = trim($this->stringify($link['icon'] ?? ''));
                $resolvedLinkIcon = $linkIcon !== '' ? $this->iconHtml($linkIcon) : '';
                if ($resolvedLinkIcon === '' && $isSalimiProps) {
                    $resolvedLinkIcon = '<svg class="tb-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                        . (str_contains($label, 'مشتری')
                            ? '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'
                            : '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/>')
                        . '</svg>';
                }
                $linkIconHtml = $resolvedLinkIcon !== '' ? '<span class="tb-nav-header-link-icon tb-header-icon-slot" aria-hidden="true">' . $resolvedLinkIcon . '</span>' : '';
                $mega = $this->normalizeMegaMenuData($link);
                if ($mega === null && !empty($link['mega_columns']) && is_array($link['mega_columns'])) {
                    $mega = $this->normalizeMegaMenuData(array_merge($link, ['has_mega' => true]));
                }
                if ($mega !== null) {
                    if (!isset($mega['bg_color']) && isset($link['bg_color'])) {
                        $mega['bg_color'] = $link['bg_color'];
                    }
                    if (!isset($mega['text_color']) && isset($link['text_color'])) {
                        $mega['text_color'] = $link['text_color'];
                    }
                    $itemHtml = $this->renderMegaMenuItem($safeId, $url, $label, $mega, $linkIconHtml);
                    $menuHtml .= $itemHtml;
                    $menuItemHtmls[] = $itemHtml;
                    $hasMegaMenu = true;
                } else {
                    $isCurrentPage = !empty($link['is_active']) || $this->isNavUrlActive($url);
                    $ariaCurrent = $isCurrentPage ? ' aria-current="page"' : '';
                    $activeClass = $isCurrentPage ? ' is-active' : '';
                    $customStyle = $this->navLinkCustomStyleAttrs($link);
                    $itemHtml = '<a href="' . $url . '" class="tb-nav-header-link' . $activeClass . $customStyle['class'] . '"' . $ariaCurrent . $customStyle['style'] . $this->deadLinkMark($url) . '>' . $linkIconHtml . '<span>' . $label . '</span></a>';
                    $menuHtml .= $itemHtml;
                    $menuItemHtmls[] = $itemHtml;
                }
            }
        }
        $hasMegaMenu = $hasMegaMenu || str_contains($menuHtml, 'tb-mega-menu');

        $menuAlign = $props['menu_align'] ?? 'end';
        $menuAlignment = in_array($menuAlign, ['start', 'center'], true)
            ? ' tb-nav-header--menu-' . $menuAlign
            : '';
        // ADR-082 step 5: a menu with no link renders no navigation landmark,
        // no burger and no drawer (every authored link may lack a label, e.g.
        // a top bar that only carries the logo and the CTA). Child blocks
        // count as content.
        $hasMenu = trim($inner) !== '' || preg_match('/<a\b/i', $menuHtml) === 1;
        $menuLabel = trim($this->stringify($props['menu_aria_label'] ?? ''));
        $menuLabel = $this->escapeAttr($menuLabel !== '' ? mb_substr($menuLabel, 0, 80) : 'منوی اصلی');
        // The <nav> is assembled once the search and the buttons exist (ADR-084:
        // the drawer may carry copies of them).
        $menuItemsHtml = $menuHtml;
        if ($isSalimiProps && $hasMegaMenu) {
            foreach ($resolvedHeader['navigation']['items'] as $salimiLink) {
                if (!is_array($salimiLink)) continue;
                $salimiMega = $this->normalizeMegaMenuData($salimiLink);
                if ($salimiMega !== null) {
                    $menuItemsHtml .= $this->renderSalimiDrawerAccordions($safeId, $salimiMega);
                    break;
                }
            }
        }
        $menuHtml = '';

        $actions = '';
        $searchHtml = '';
        $searchAssets = '';
        $showSearchFlag = $isCurved
            ? $this->flag($props['show_search'] ?? true)
            : $this->flag($props['show_search'] ?? false);
        if ($showSearchFlag) {
            $requestedScope = $props['search_scope'] ?? 'all';
            $scope = in_array($requestedScope, ['all', 'products', 'posts'], true) ? $requestedScope : 'all';
            [$searchAttrs, $hiddenSearchInputs, $searchAssets, $searchParam] = $this->searchForm($scope);
            $defaultSearchPlaceholder = $isCurved ? 'جستجو کردن...' : 'جستجو...';
            $rawPlaceholder = trim($this->stringify($props['search_placeholder'] ?? ''));
            $placeholder = $this->escapeAttr($rawPlaceholder !== '' ? $rawPlaceholder : $defaultSearchPlaceholder);
            $searchInput = '<label class="tb-nav-header-visually-hidden" for="' . $this->escapeAttr($searchInputId) . '">' . $placeholder . '</label>'
                . '<input id="' . $this->escapeAttr($searchInputId) . '" type="search" name="' . $this->escapeAttr($searchParam) . '" class="tb-nav-header-search-input" placeholder="' . $placeholder . '" autocomplete="off" enterkeyhint="search">'
                . $hiddenSearchInputs;
            $searchMode = ($props['search_mode'] ?? 'icon') === 'icon' ? 'icon' : 'input';
            if ($searchMode === 'icon') {
                // With host routes the icon opens the one search dialog
                // (site-forms.js, data-tb-search-open) and nothing else. The
                // local popover is only the fallback where that script is
                // absent (the Builder preview); opening both stacked the
                // popover under the dialog, because focusing its field
                // opened the dialog as well.
                $toggleAttrs = str_contains($searchAttrs, ' data-tb-search=')
                    ? ' aria-haspopup="dialog" data-tb-search-open="' . $this->escapeAttr($searchFormId) . '"'
                    : ' aria-expanded="false" aria-controls="' . $this->escapeAttr($searchFormId) . '"';
                $curvedTriggerInner = $isCurved
                    ? '<span class="tb-hdr-curved-search-text">' . $placeholder . '</span><span class="tb-hdr-curved-search-icon" aria-hidden="true">' . $this->iconHtml('search') . '</span>'
                    : $this->iconHtml('search');
                $searchBtnClass = 'tb-nav-header-search-toggle ' . ($isCurved ? 'tb-hdr-curved-search-btn' : 'tb-nav-header-icon-link');
                $searchHtml = '<div class="tb-nav-header-search-wrap tb-nav-header-search-wrap--icon"' . $this->inspectorSectionAttrs('search', 'show_search', 'action_icon_bg', 'search_scope') . '>'
                    . '<button type="button" class="' . $searchBtnClass . '" aria-label="باز کردن جستجو"' . $toggleAttrs . '>' . $curvedTriggerInner . '</button>'
                    . '<form id="' . $this->escapeAttr($searchFormId) . '" class="tb-nav-header-search tb-nav-header-search-popover" role="search" hidden' . $searchAttrs . '>' . $searchInput . '<button type="submit" class="tb-nav-header-search-submit" aria-label="جستجو">' . $this->iconHtml('search') . '</button></form>'
                    . '</div>';
            } else {
                $searchHtml = '<form id="' . $this->escapeAttr($searchFormId) . '" class="tb-nav-header-search' . ($isCurved ? ' tb-hdr-curved-search-inline' : '') . '" role="search"' . $searchAttrs . $this->inspectorSectionAttrs('search', 'show_search', 'action_icon_bg', 'search_scope') . '>'
                    . $searchInput
                    . '</form>';
            }
        }

        $socialLinks = is_array($props['social_links'] ?? null) ? $props['social_links'] : [];
        $socialStyle = ($props['social_style'] ?? '') === 'brand';
        // ADR-091: the two Inspector keys are independent; the resolver keeps
        // their legacy fallback for headers saved before the split.
        $showInMainHeader = $showSocialMainResolved;
        $socialClasses = 'tb-nav-header-social' . ($this->flag($props['social_show_mobile'] ?? false) ? ' tb-nav-header-social--mobile' : '');
        $socialHtml = ($showInMainHeader && !empty($socialLinks)) ? '<div class="tb-nav-header-social-wrap"' . $this->inspectorSectionAttrs('social', 'social_links', 'social_icon_size', 'show_social_main', 'social_icon_size', 'header_social_display') . '>' . $this->socialIconsHtml($socialLinks, $safeId . '-quick', 'quick-access', $socialStyle, $socialClasses, true) . '</div>' : '';

        $phoneHtml = '';
        $phone = trim($this->stringify($props['phone'] ?? ''));
        if ($phone !== '') {
            $phoneHref = strtr($phone, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
            $phoneHref = preg_replace('/[^0-9+]/', '', $phoneHref) ?: '';
            $safePhoneUrl = $phoneHref !== '' ? $this->linkHref('tel:' . $phoneHref, '') : '';
            if ($safePhoneUrl !== '') {
                $rawPhoneGlowColor = trim($this->stringify($props['phone_glow_color'] ?? ''));
                $phoneGlow = $this->flag($props['phone_glow_enabled'] ?? false) || $rawPhoneGlowColor !== '';
                $phoneGlowColor = $this->escapeAttr($this->cssColor($rawPhoneGlowColor, 'var(--tb-primary, #c2410c)'));
                $phoneGlowClass = $phoneGlow ? ' tb-phone--glow' : '';
                $phoneGlowStyle = $phoneGlow ? ' style="--tb-phone-glow-color:' . $phoneGlowColor . ';--phone-glow-color:' . $phoneGlowColor . '"' : '';
                $phoneIconSvg = '<svg class="tb-phone-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>';
                $phoneHtml = '<a href="' . $safePhoneUrl . '" class="tb-nav-header-phone' . $phoneGlowClass . '"' . $phoneGlowStyle . ' data-widget-slot="contact"' . $this->inspectorSectionAttrs('phone', 'phone', 'phone_glow_enabled', 'sticky') . '>' . $phoneIconSvg . '<span class="tb-phone-digits">' . $this->escape($phone) . '</span></a>';
            }
        }

        $cartHtml = '';
        $showCartFlag = $isCurved
            ? $this->flag($props['show_cart'] ?? true)
            : $this->flag($props['show_cart'] ?? false);
        if ($showCartFlag) {
            $cartClass = 'tb-nav-header-icon-link tb-nav-header-cart' . ($isCurved ? ' tb-hdr-curved-cart-btn' : '');
            $cartHtml = '<span' . $this->inspectorSectionAttrs('cart', 'show_cart', 'action_icon_bg', 'sticky') . '>' . $this->cartTriggerHtml($cartClass, $this->iconHtml('shopping-cart')) . '</span>';
        }
        $accountHtml = '';
        $phone = trim($this->stringify($props['phone'] ?? ''));
        if ($phone !== '') {
            $phoneHref = strtr($phone, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
            $phoneHref = preg_replace('/[^0-9+]/', '', $phoneHref) ?: '';
            $safePhoneUrl = $phoneHref !== '' ? $this->linkHref('tel:' . $phoneHref, '') : '';
            if ($safePhoneUrl !== '') {
                $rawPhoneGlowColor = trim($this->stringify($props['phone_glow_color'] ?? ''));
                $phoneGlow = $this->flag($props['phone_glow_enabled'] ?? false) || $rawPhoneGlowColor !== '';
                $phoneGlowColor = $this->escapeAttr($this->cssColor($rawPhoneGlowColor, 'var(--tb-primary, #0867db)'));
                $phoneGlowClass = $phoneGlow ? ' tb-phone--glow' : '';
                $phoneGlowStyle = $phoneGlow ? ' style="--tb-phone-glow-color:' . $phoneGlowColor . ';--phone-glow-color:' . $phoneGlowColor . '"' : '';
                $actions .= '<a href="' . $safePhoneUrl . '" class="tb-nav-header-phone tb-sfv1-phone' . $phoneGlowClass . '"' . $phoneGlowStyle . ' data-widget-slot="contact"'
                    . $this->inspectorSectionAttrs('phone', 'phone', 'phone_glow_enabled', 'sticky') . '>'
                    . '<span class="tb-sfv1-phone-icon" aria-hidden="true">' . $this->iconHtml('phone') . '</span>'
                    . '<span class="tb-phone-digits">' . $this->escape($phone) . '</span></a>';
            }
        }
        if ($this->flag($props['show_dark_toggle'] ?? false)) {
            $actions .= $this->renderDarkModeToggle($rootId, 'desktop');
        }
        if ($this->flag($props['show_account'] ?? false)) {
            $accountUrl = $this->linkHref($this->context['account_url'] ?? '/account', '/account');
            $isLoggedIn = (bool) ($this->siteEndpoints()['auth']['logged_in'] ?? ($this->context['is_authenticated'] ?? false));
            $authClass = $isLoggedIn ? ' is-logged-in' : ' is-logged-out';
            $authAttr = ' data-tb-auth-state="' . ($isLoggedIn ? 'in' : 'out') . '"';
            $accountHtml = '<a href="' . $accountUrl . '" class="tb-nav-header-icon-link tb-nav-header-account' . $authClass . '"' . $authAttr . ' aria-label="حساب کاربری"' . $this->inspectorSectionAttrs('account', 'show_account', 'action_icon_bg', 'sticky') . '>' . $this->iconHtml('user') . '</a>';
        }
        $wishlistHtml = '';
        if ($this->flag($props['show_wishlist'] ?? false)) {
            $rawWishlistUrl = trim($this->stringify($props['wishlist_url'] ?? ''));
            if ($rawWishlistUrl === '' || $rawWishlistUrl === '/wishlist') {
                $rawWishlistUrl = '/shop/wishlist';
            }
            $wishlistUrl = $this->linkHref($rawWishlistUrl, '/shop/wishlist');
            $wishlistCount = (int) ($this->siteEndpoints()['wishlist']['count'] ?? 0);
            $wishlistBadge = '<span class="tb-cart-badge tb-wishlist-badge" data-tb-wishlist-count' . ($wishlistCount > 0 ? '' : ' hidden') . '>' . $this->displayNumber($wishlistCount) . '</span>';
            $wishlistIcon = '<svg class="tb-wishlist-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"/></svg>';
            $wishlistHtml = '<a href="' . $wishlistUrl . '" class="tb-nav-header-icon-link tb-nav-header-wishlist" aria-label="علاقه‌مندی‌ها"' . $this->inspectorSectionAttrs('wishlist', 'show_wishlist', 'wishlist_url', 'sticky') . '>' . $wishlistIcon . $wishlistBadge . '</a>';
        }
        $darkToggleHtml = '';
        if ($this->flag($props['show_dark_toggle'] ?? false)) {
            $darkToggleHtml = $this->renderDarkModeToggle($safeId, 'desktop');
        }

        $ctaHtml = '';
        $ctaPlainHtml = '';
        $showRegisterBtn = $this->flag($props['show_register_btn'] ?? false);
        $ctaText = $this->escape($props['cta_text'] ?? $props['cta_label'] ?? $props['ctaText'] ?? '');
        if ($ctaText === '' && $showRegisterBtn) {
            $ctaText = 'ثبت‌نام';
        }
        $ctaUrl = $this->linkHref($props['cta_url'] ?? $props['ctaUrl'] ?? '', $ctaText === 'ثبت‌نام' ? '/register' : '#');
        if ($ctaText !== '' && (!$isModern || $this->showsLink($ctaUrl))) {
            $rawCtaGlowColor = trim($this->stringify($props['cta_glow_color'] ?? ''));
            $ctaGlow = $this->flag($props['cta_glow_enabled'] ?? false) || $rawCtaGlowColor !== '';
            $ctaGlowColor = $this->escapeAttr($this->cssColor($rawCtaGlowColor, 'var(--tb-primary, #c2410c)'));
            $ctaGlowClass = $ctaGlow ? ' tb-cta--glow tb-nav-header-glow' : '';
            $ctaGlowStyle = $ctaGlow ? ' style="--tb-nav-header-glow:' . $ctaGlowColor . ';--cta-glow-color:' . $ctaGlowColor . '"' : '';
            $ctaArrow = ($isGlass || !empty($props['cta_arrow'])) ? ' <span class="tb-btn-arrow" aria-hidden="true">←</span>' : '';
            $ctaOutline = ($props['cta_style'] ?? 'primary') === 'outline';
            $ctaInner = $this->headerButtonIcon($props['cta_icon'] ?? '') . ($isGlass ? '<span>' . $ctaText . '</span>' . $ctaArrow : $ctaText);
            $ctaTargetAttrs = $this->inspectorSectionAttrs('cta', 'cta_text', 'cta_style', 'sticky');
            if ($isModern) {
                $ctaHtml = '<a class="tb-header-modern__cta' . $ctaGlowClass . '" href="' . $ctaUrl . '"' . $ctaGlowStyle . $this->deadLinkMark($ctaUrl) . $ctaTargetAttrs . '>' . $ctaInner . '</a>';
                $ctaPlainHtml = $ctaHtml;
            } else {
                $ctaSkinClass = $isGlass ? ' tb-header-cta-primary' : '';
                $ctaClass = 'tb-btn ' . ($ctaOutline ? 'tb-nav-header-cta--outline' : 'tb-btn-primary') . ' tb-nav-header-cta' . $ctaSkinClass;
                $ctaHtml = '<a href="' . $ctaUrl . '" class="' . $ctaClass . $ctaGlowClass . '"' . $ctaGlowStyle . $this->deadLinkMark($ctaUrl) . $ctaTargetAttrs . '>' . $ctaInner . '</a>';
                $ctaPlainHtml = '<a href="' . $ctaUrl . '" class="' . $ctaClass . '"' . $this->deadLinkMark($ctaUrl) . $ctaTargetAttrs . '>' . $ctaInner . '</a>';
            }
        }
        if ($showRegisterBtn && $ctaText !== '' && $ctaText !== 'ثبت‌نام') {
            $regUrl = $this->linkHref($this->context['register_url'] ?? '/register', '/register');
            $regBtn = '<a href="' . $regUrl . '" class="tb-btn tb-nav-header-cta--outline tb-nav-header-cta tb-nav-header-cta--register"' . $this->deadLinkMark($regUrl) . $this->inspectorSectionAttrs('cta', 'show_register_btn', 'cta_style', 'sticky') . '>ثبت‌نام</a>';
            $ctaHtml = $regBtn . $ctaHtml;
            $ctaPlainHtml = $regBtn . $ctaPlainHtml;
        }
        // ADR-084: the second button sits before the first one in the same slot.
        $cta2Html = '';
        $hasShowLoginProp = array_key_exists('show_login_btn', $props);
        $showLoginBtn = $this->flag($props['show_login_btn'] ?? false);
        $cta2Text = $this->escape(mb_substr(trim($this->stringify($props['cta2_text'] ?? $props['secondary_label'] ?? '')), 0, 40));
        if ($hasShowLoginProp && !$showLoginBtn && ($isSalimiProps || $cta2Text === '' || $cta2Text === 'ورود')) {
            $cta2Text = '';
        } elseif ($cta2Text === '' && $showLoginBtn) {
            $cta2Text = 'ورود';
        }
        $cta2Url = $this->linkHref($props['cta2_url'] ?? $props['secondary_url'] ?? '', '/login');
        if ($cta2Text !== '' && (!$isModern || $this->showsLink($cta2Url))) {
            $cta2Class = 'tb-btn ' . (($props['cta2_style'] ?? 'outline') === 'primary' ? 'tb-btn-primary' : 'tb-nav-header-cta--outline') . ' tb-nav-header-cta tb-nav-header-cta--second' . ($isModern ? ' tb-header-modern__cta tb-header-modern__cta--second' : '');
            $cta2Html = '<a href="' . $cta2Url . '" class="' . $cta2Class . '"' . $this->deadLinkMark($cta2Url) . $this->inspectorTargetAttrs('login', 'cta2_style', 'sticky') . '>' . $this->headerButtonIcon($props['cta2_icon'] ?? '') . $cta2Text . '</a>';
        }

        // ADR-084: what the open drawer carries besides the menu (phones move
        // the bar's search and buttons into it; the CSS hides the copies
        // everywhere else).
        $drawerEnabled = ($props['burger_breakpoint'] ?? 'mobile') !== 'never';
        $drawerLogo = $drawerEnabled && $this->flag($props['drawer_show_logo'] ?? false) && $desktopLogoContent !== '' && $siteLogoHtml === ''
            ? '<a href="' . $logoUrl . '" class="tb-nav-header-logo tb-nav-header-drawer-logo' . ($desktopLogoImage !== '' ? ' tb-nav-header-logo--image' : '') . '"' . ($desktopLogoImage !== '' ? ' style="--tb-logo-h:' . $mobileLogoHeight . 'px;--tb-logo-h-m:' . $mobileLogoHeight . 'px"' : '') . ' data-tb-inspector-target="logo">' . $desktopLogoContent . '</a>'
            : '';
        $drawerSearch = '';
        if ($drawerEnabled && $searchHtml !== '' && $this->flag($props['drawer_show_search'] ?? false)) {
            $drawerInputId = $rootId . '-drawer-search';
            $drawerSearch = '<form class="tb-nav-header-search tb-nav-header-drawer-search tb-nav-header-drawer-only" role="search"' . $searchAttrs . ' data-tb-inspector-target="search">'
                . '<label class="tb-nav-header-visually-hidden" for="' . $this->escapeAttr($drawerInputId) . '">' . $placeholder . '</label>'
                . '<input id="' . $this->escapeAttr($drawerInputId) . '" type="search" name="' . $this->escapeAttr($searchParam) . '" class="tb-nav-header-search-input" placeholder="' . $placeholder . '" autocomplete="off" enterkeyhint="search">'
                . $hiddenSearchInputs
                . '<button type="submit" class="tb-nav-header-search-submit" aria-label="جستجو">' . $this->iconHtml('search') . '</button></form>';
        }
        $drawerExtraAction = '';
        $drawerActionText = trim($this->stringify($props['drawer_action_text'] ?? ''));
        $showCalcBtn = filter_var($props['show_calc_btn'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($drawerActionText === '' && $showCalcBtn) {
            $drawerActionText = 'ماشین‌حساب آنلاین خورشیدی';
        }
        if ($drawerActionText !== '') {
            $defaultActionUrl = $showCalcBtn ? '/page/solar-calculator' : '#';
            $defaultActionIcon = $showCalcBtn ? 'calculator' : '';
            $rawActionUrl = trim($this->stringify($props['drawer_action_url'] ?? ''));
            $rawActionIcon = trim($this->stringify($props['drawer_action_icon'] ?? ''));
            $drawerActionUrl = $this->linkHref($rawActionUrl !== '' ? $props['drawer_action_url'] : $defaultActionUrl);
            $drawerActionIcon = $this->headerButtonIcon($rawActionIcon !== '' ? $rawActionIcon : $defaultActionIcon);
            $drawerActionStyle = ($props['drawer_action_style'] ?? 'primary') === 'outline' ? ' tb-nav-header-cta--outline' : '';
            // Item 8: Independent mobile glow effect decoupled from desktop CTA glow
            $rawMobileGlowColor = trim($this->stringify($props['mobile_glow_color'] ?? ''));
            $mobileGlow = $this->flag($props['mobile_glow_enabled'] ?? false) || $rawMobileGlowColor !== '';
            $mobileGlowColor = $this->escapeAttr($this->cssColor($rawMobileGlowColor !== '' ? $rawMobileGlowColor : 'var(--tb-primary, #e20c35)', 'var(--tb-primary, #e20c35)'));
            $mobileGlowClass = $mobileGlow ? ' tb-cta--glow tb-nav-header-glow' : '';
            $mobileGlowStyle = $mobileGlow ? ' style="--cta-glow-color:' . $mobileGlowColor . ';--tb-nav-header-glow:' . $mobileGlowColor . '"' : '';
            $drawerExtraAction = '<a href="' . $this->escapeAttr($drawerActionUrl) . '" class="tb-btn tb-nav-header-cta tb-nav-header-drawer-action-btn tb-nav-header-drawer-calc-btn' . $drawerActionStyle . $mobileGlowClass . '"' . $mobileGlowStyle . ' data-tb-inspector-target="mobile">' . $drawerActionIcon . '<span>' . $this->escape($drawerActionText) . '</span></a>';
        }

        $drawerShowCtas = $drawerEnabled && $this->flag($props['drawer_show_ctas'] ?? false);
        $drawerCta1Text = $this->escape(mb_substr(trim($this->stringify($props['drawer_cta_text'] ?? '')), 0, 60));
        $drawerCta1Url = $this->linkHref($props['drawer_cta_url'] ?? '', '');
        $drawerCta2Text = $this->escape(mb_substr(trim($this->stringify($props['drawer_cta2_text'] ?? '')), 0, 60));
        $drawerCta2Url = $this->linkHref($props['drawer_cta2_url'] ?? '', '');
        $drawerCta1Html = '';
        $drawerCta2Html = '';
        if ($drawerCta1Text !== '' && $drawerCta1Url !== '') {
            $drawerCta1Html = '<a href="' . $drawerCta1Url . '" class="tb-btn tb-btn-primary tb-nav-header-cta tb-nav-header-drawer-cta"' . $this->deadLinkMark($drawerCta1Url) . ' data-tb-inspector-target="mobile">' . $drawerCta1Text . '</a>';
        }
        if ($drawerCta2Text !== '' && $drawerCta2Url !== '') {
            $drawerCta2Html = '<a href="' . $drawerCta2Url . '" class="tb-btn tb-nav-header-cta--outline tb-nav-header-cta tb-nav-header-cta--second tb-nav-header-drawer-cta"' . $this->deadLinkMark($drawerCta2Url) . ' data-tb-inspector-target="mobile">' . $drawerCta2Text . '</a>';
        }
        $useDrawerCustomCtas = $drawerShowCtas && ($drawerCta1Html !== '' || $drawerCta2Html !== '');
        $drawerBtnGroup = $useDrawerCustomCtas ? ($drawerCta2Html . $drawerCta1Html) : ($cta2Html . $ctaPlainHtml);
        $hasDrawerButtons = $drawerEnabled && ($drawerBtnGroup !== '' || $drawerExtraAction !== '');
        $drawerCtas = $hasDrawerButtons
            ? '<div class="tb-nav-header-drawer-ctas tb-nav-header-drawer-only" data-tb-inspector-target="mobile">' . ($drawerExtraAction !== '' ? $drawerExtraAction . '<div class="tb-nav-header-drawer-btns" style="display:flex;gap:0.5rem;width:100%;">' . $drawerBtnGroup . '</div>' : $drawerBtnGroup) . '</div>'
            : '';

        $showDrawerSocial = $this->flag($props['drawer_show_social'] ?? ($props['social_show_mobile'] ?? false))
            || in_array($props['header_social_display'] ?? '', ['mobile_drawer', 'all'], true);
        // The drawer keeps its own social copy, independent of the main header
        // toggle, so turning the main-header icons off never empties the drawer.
        $drawerSocial = ($showDrawerSocial && !empty($socialLinks))
            ? '<div class="tb-nav-header-drawer-social tb-nav-header-drawer-only"' . $this->inspectorTargetAttrs('social', 'social_icon_size', 'show_social_main') . ' style="display:flex;gap:0.5rem;justify-content:center;padding:0.75rem 0;">' . $this->socialIconsHtml($socialLinks, $safeId . '-drawer', 'drawer', $socialStyle, $socialClasses, true) . '</div>'
            : '';
        $drawerDarkToggleHtml = '';
        if ($this->flag($props['show_dark_toggle'] ?? false)) {
            $drawerDarkToggleHtml = $this->renderDarkModeToggle($safeId, 'mobile');
        }
        $drawerDark = ($this->flag($props['show_dark_toggle'] ?? false) && $drawerDarkToggleHtml !== '')
            ? '<div class="tb-nav-header-drawer-dark tb-nav-header-drawer-only"' . $this->inspectorTargetAttrs('dark_toggle', 'action_icon_bg', 'sticky') . '>' . $drawerDarkToggleHtml . '</div>'
            : '';

        $closeButton = '<button type="button" class="tb-nav-header-menu-close" aria-label="بستن منو"' . $this->inspectorSectionAttrs('mobile', 'drawer_show_logo', 'burger_color', 'burger_breakpoint') . '>' . $this->iconHtml('x') . '</button>';
        $menuHtml = $hasMenu
            ? '<nav class="tb-nav-header-links" aria-label="' . $menuLabel . '" data-widget-slot="menu"' . $this->inspectorSectionAttrs('menu', 'menu_items', 'menu_typography', 'burger_breakpoint') . '>'
                . '<div id="' . $this->escapeAttr($menuPanelId) . '" class="tb-nav-header-menu-panel"' . $this->inspectorSectionAttrs('mobile', 'drawer_show_logo', 'burger_color', 'burger_breakpoint') . '>'
                . ($drawerLogo !== '' ? '<div class="tb-nav-header-drawer-head">' . $drawerLogo . $closeButton . '</div>' : $closeButton)
                . $drawerSearch
                . $menuItemsHtml
                . $drawerCtas
                . $drawerSocial
                . $drawerDark
                . '</div></nav>'
            : '';
        $drawerClasses = ($drawerSearch !== '' ? ' tb-nav-header--drawer-search' : '') . ($drawerCtas !== '' ? ' tb-nav-header--drawer-ctas' : '');

        $burger = $menuHtml !== ''
            ? '<button type="button" class="tb-nav-header-toggle tb-nav-header-icon-link" aria-label="باز کردن منو" aria-expanded="false" aria-controls="' . $this->escapeAttr($menuPanelId) . '"' . $this->inspectorSectionAttrs('mobile', 'burger_icon', 'burger_color', 'burger_breakpoint') . '>' . $this->burgerIconSvg(trim($this->stringify($props['burger_icon'] ?? 'menu'))) . '</button>'
            : '';

        $resolvedLayout = class_exists('SaaSPlatform\\ThemeRuntime\\Header\\HeaderLayoutResolver')
            ? \SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver::resolve($props)
            : ['rows' => ['main' => ['logo', 'menu', 'search', 'cta', 'cta2', 'burger']], 'row_meta' => [['id' => 'main', 'title' => 'ردیف اصلی هدر', 'hint' => 'Main', 'items' => ['logo', 'menu', 'search', 'cta', 'cta2', 'burger']]], 'displaced' => [], 'flat_order' => ['logo', 'menu', 'search', 'cta', 'cta2', 'burger'], 'is_custom_row2' => false, 'skin_key' => 'default'];
        $defaultOrder = ['logo', 'menu', 'search', 'social', 'phone', 'cta2', 'cta', 'wishlist', 'cart', 'account', 'dark_toggle', 'burger'];
        // The canonical resolver owns every row: keep backward compatibility with
        // flat `header_order`, but never flatten N-row layouts into one inner row.
        $headerRows = is_array($resolvedLayout['rows'] ?? null) ? $resolvedLayout['rows'] : [];
        $rowMeta = is_array($resolvedLayout['row_meta'] ?? null) ? $resolvedLayout['row_meta'] : [];
        $candidateOrder = $headerRows['main'] ?? (($rowMeta[0]['items'] ?? null) ?: ($resolvedLayout['flat_order'] ?? []));
        $displacedForSingle = is_array($resolvedLayout['displaced'] ?? null) ? $resolvedLayout['displaced'] : [];
        $candidateOrder = array_merge(is_array($candidateOrder) ? $candidateOrder : [], $displacedForSingle);
        $headerOrder = array_values(array_unique(array_filter(
            array_map(fn($k) => is_scalar($k) ? (string) $k : '', $candidateOrder),
            fn($k) => in_array($k, $defaultOrder, true),
        )));
        $headerOrder = array_merge($headerOrder, array_values(array_diff($defaultOrder, $headerOrder)));

        $topbarRowItems = is_array($headerRows['topbar'] ?? null) ? $headerRows['topbar'] : ['topbar_msgs', 'topbar_social'];
        $topbarMsgsInTopbar = in_array('topbar_msgs', $topbarRowItems, true);
        $topbarSocialInTopbar = in_array('topbar_social', $topbarRowItems, true);

        $inlineTopbarMsgsHtml = '';
        if (!$topbarMsgsInTopbar) {
            $tbInlineText = trim($this->stringify($props['topbar_text'] ?? ''));
            $tbInlineBadge = trim($this->stringify($props['topbar_badge'] ?? ''));
            if ($tbInlineText !== '' || $tbInlineBadge !== '') {
                $inlineTopbarMsgsHtml = '<span class="tb-topbar-item tb-topbar-text">'
                    . ($tbInlineBadge !== '' ? '<span class="tb-topbar-badge">' . $this->escape($tbInlineBadge) . '</span>' : '')
                    . ($tbInlineText !== '' ? '<span>' . $this->escape($tbInlineText) . '</span>' : '')
                    . '</span>';
            }
        }
        $inlineTopbarSocialHtml = (!$topbarSocialInTopbar && $showSocialTopbarResolved && !empty($socialLinks))
            ? $this->socialIconsHtml($socialLinks, 'topbar-inline-social', 'topbar', false, 'tb-topbar-social', true)
            : '';

        $sectionHtml = [
            'logo' => $desktopLogo . $mobileLogo,
            'menu' => $menuHtml,
            'search' => $searchHtml,
            'social' => $socialHtml,
            'phone' => $phoneHtml,
            'cta2' => $cta2Html,
            'cta' => $ctaHtml,
            'cart' => $cartHtml,
            'wishlist' => $wishlistHtml,
            'account' => $accountHtml,
            'dark_toggle' => $darkToggleHtml,
            'burger' => $burger,
            'topbar_msgs' => $inlineTopbarMsgsHtml,
            'topbar_social' => $inlineTopbarSocialHtml,
        ];

        $actionKeys = ['search', 'social', 'phone', 'cta2', 'cta', 'wishlist', 'cart', 'account', 'dark_toggle', 'burger'];
        $skinKeyForLayout = strtolower(trim($this->stringify($props['_preset_slug'] ?? $props['preset_slug'] ?? $props['header_skin'] ?? $props['skin'] ?? $props['preset'] ?? '')));
        $isSalimiMega = in_array($skinKeyForLayout, ['salimi_mega', 'salimi-mega', 'header-salimi-mega', 'header_salimi_mega', 'salimi'], true);

        $renderOneHeaderInnerRow = function(array $items) use ($sectionHtml, $actionKeys): string {
            $inner = '';
            $actionsInner = '';
            foreach ($items as $key) {
                $html = $sectionHtml[$key] ?? '';
                if ($html === '') continue;
                if (in_array($key, $actionKeys, true)) {
                    $actionsInner .= $html;
                } else {
                    if ($actionsInner !== '') {
                        $inner .= '<div class="tb-nav-header-actions" data-widget-slot="actions">' . $actionsInner . '</div>';
                        $actionsInner = '';
                    }
                    $inner .= $html;
                }
            }
            if ($actionsInner !== '') {
                $inner .= '<div class="tb-nav-header-actions" data-widget-slot="actions">' . $actionsInner . '</div>';
            }
            return $inner;
        };

        $orderedInner = '';
        $useMultiRowLayout = count($rowMeta) > 1 && $isSalimiMega;
        $topbarRowMarker = '<!--TB_SALIMI_TOPBAR_ROW-->';
        $topbarCustomItemsHtml = '';
        $topbarCustomSlots = [];
        if ($useMultiRowLayout) {
            $displaced = is_array($resolvedLayout['displaced'] ?? null) ? $resolvedLayout['displaced'] : [];
            $hasLogoInRenderedRows = false;
            foreach ($rowMeta as $metaCheck) {
                $rItems = is_array($metaCheck['items'] ?? null) ? $metaCheck['items'] : [];
                if (in_array('logo', $rItems, true)) {
                    $hasLogoInRenderedRows = true;
                    break;
                }
            }
            $displacedAppended = false;
            foreach ($rowMeta as $meta) {
                $rowId = (string) ($meta['id'] ?? '');
                $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];
                if ($rowId === 'topbar') {
                    foreach ($items as $tk) {
                        $tkStr = is_scalar($tk) ? (string) $tk : '';
                        if ($tkStr !== '' && !in_array($tkStr, ['topbar_msgs', 'topbar_social'], true)) {
                            $slotRendered = $renderOneHeaderInnerRow([$tkStr]);
                            if ($slotRendered !== '') {
                                $topbarCustomSlots[$tkStr] = $slotRendered;
                            }
                        }
                    }
                    $orderedInner .= $topbarRowMarker;
                    continue;
                }
                if (!$displacedAppended) {
                    if (!$hasLogoInRenderedRows && !in_array('logo', $items, true)) {
                        array_unshift($items, 'logo');
                    }
                    foreach ($displaced as $dk) { if (is_scalar($dk) && !in_array((string)$dk, $items, true)) $items[] = (string)$dk; }
                    $displacedAppended = true;
                }
                $rowInner = $renderOneHeaderInnerRow($items);
                if ($rowInner !== '') {
                    $orderedInner .= '<div class="tb-nav-header-inner tb-nav-header-inner--row tb-nav-header-inner--' . $this->escapeAttr($rowId) . '" data-tb-header-row="' . $this->escapeAttr($rowId) . '">' . $rowInner . '</div>';
                }
            }
        } else {
            $orderedInner = $renderOneHeaderInnerRow($headerOrder);
        }
        $headerFlags = [];
        if ($this->flag($props['sticky'] ?? false)) {
            $headerFlags[] = 'sticky';
            if ($this->flag($props['sticky_hide_on_scroll'] ?? false)) {
                $headerFlags[] = 'smart';
            }
            // ADR-082 step 4 / ADR-091: the scroll shrink can be turned off.
            // The canonical shrink_on_scroll wins when set; an absent key
            // falls back to the legacy sticky_shrink, and when both are
            // absent the stylesheet default (shrink on) is untouched.
            $shrinkSwitch = array_key_exists('shrink_on_scroll', $props)
                ? $this->flag($props['shrink_on_scroll'])
                : (array_key_exists('sticky_shrink', $props) ? $this->flag($props['sticky_shrink']) : null);
            if ($shrinkSwitch === false) {
                $headerFlags[] = 'noshrink';
            }
        }
        if ($this->flag($props['transparent_over_hero'] ?? false)) {
            $headerFlags[] = 'overlay';
        }
        $overlayText = trim($this->stringify($props['transparent_text_color'] ?? ''));
        $overlayText = $overlayText !== '' && $this->cssColor($overlayText, '') !== '' ? $this->escapeAttr($overlayText) : 'auto';
        // On the outer .tb-nav-header element: site-header.js initialises
        // '.tb-nav-header[data-tb-header]' and makes the page banner around it
        // sticky. On any inner element the selector matches nothing and the
        // sticky / hide-on-scroll / overlay settings silently do nothing.
        $headerAttrs = $headerFlags !== []
            ? ' data-tb-header="' . implode(' ', $headerFlags) . '" data-tb-overlay-text="' . $overlayText . '"'
            : '';
        // ADR-082 step 4: behaviour read by blocks/site-header.js (integers
        // and allowlisted words only; nothing when the value is the default).
        if ($headerFlags !== []) {
            $threshold = $props['scroll_threshold'] ?? null;
            if (is_numeric($threshold) && (int) $threshold !== 8 && (int) $threshold >= 0 && (int) $threshold <= 600) {
                $headerAttrs .= ' data-tb-scroll-threshold="' . (int) $threshold . '"';
            }
        }
        if (in_array('sticky', $headerFlags, true)) {
            $offset = $props['sticky_offset'] ?? null;
            if (is_numeric($offset) && (int) $offset > 0 && (int) $offset <= 300) {
                $headerAttrs .= ' data-tb-sticky-offset="' . (int) $offset . '"';
            }
            $stickyOn = ['desktop' => 'desktop', 'desktop_tablet' => 'tablet'][$props['sticky_devices'] ?? ''] ?? null;
            if ($stickyOn !== null) {
                $headerAttrs .= ' data-tb-sticky-on="' . $stickyOn . '"';
            }
            // ADR-082 step 5: the sticky banner's stacking order (sheet default 900).
            $zIndex = $props['z_index'] ?? null;
            if (is_numeric($zIndex) && (int) $zIndex !== 900 && (int) $zIndex >= 1 && (int) $zIndex <= 9999) {
                $headerAttrs .= ' data-tb-z="' . (int) $zIndex . '"';
            }
        }
        // ADR-091 fix: the breakpoint is a data attribute, never the burger
        // button markup. The old name collision echoed `tablet`/`mobile` as raw
        // text into the curved header's start wing.
        $burgerBreakpoint = $props['burger_breakpoint'] ?? 'mobile';
        if (in_array($burgerBreakpoint, ['tablet', 'always', 'never'], true)) {
            $headerAttrs .= ' data-tb-burger="' . $burgerBreakpoint . '"';
        }
        if (!empty($props['asset_version'])) {
            $headerAttrs .= ' data-asset-version="' . $this->escapeAttr((string) $props['asset_version']) . '"';
        }
        if ($this->flag($props['show_cart'] ?? false) && $this->currentCartActiveEffect !== 'none') {
            $headerAttrs .= ' data-tb-icon-motion="' . $this->escapeAttr($this->currentCartActiveEffect) . '"';
            if ($this->isEditorRendering()) {
                $headerAttrs .= ' data-tb-icon-motion-preview="1"';
            }
        }

        $scripts = $this->siteHeaderAssets();


        // ADR-082 step 2: the header layout lives in the shared CSS
        // (theme-runtime-header.css, shipped by theme-runtime::css.blocks and
        // css.header), driven by --tb-hdr-* properties; no per-header <style>.

        $skinKey = strtolower(trim($this->stringify($props['_preset_slug'] ?? $props['preset_slug'] ?? $props['header_skin'] ?? $props['skin'] ?? $props['preset'] ?? '')));
        $isSalimiMega = in_array($skinKey, ['salimi_mega', 'salimi-mega', 'header-salimi-mega', 'header_salimi_mega', 'salimi'], true);
        // ADR-091/092: the storefront skin is resolved once by HeaderSkinPolicy,
        // so the renderer branches on that single canonical value instead of
        // re-reading every stored spelling here.
        $isStorefrontV1 = $skin === 'storefront_v1';
        $isCorporateV1 = $skin === 'corporate_v1';

        $skinClass = '';
        $curvedHideCircle = $isCurved && $this->flag($props['curved_hide_circle_on_scroll'] ?? true);
        if ($isGlass) {
            $skinClass = ' tb-header-skin--glass-nimbus tb-header-nimbus';
        } elseif ($isModern) {
            $skinClass = ' tb-header-skin--modern tb-header-modern';
        } elseif ($isCurved) {
            $skinClass = ' tb-header-skin--curved' . ($curvedHideCircle ? ' tb-hdr-curved--hide-circle-scroll' : '');
        } elseif ($isSalimiMega) {
            $skinClass = ' tb-nav-header--salimi-mega';
        } elseif ($isStorefrontV1) {
            $skinClass = ' tb-nav-header--storefront-v1';
        } elseif ($isCorporateV1) {
            $skinClass = ' tb-nav-header--corporate-v1';
            $corporateMenuAlign = trim($this->stringify($props['menu_align'] ?? 'end'));
            if (in_array($corporateMenuAlign, ['start', 'center', 'end'], true)) {
                $skinClass .= ' tb-corp-menu-align-' . $corporateMenuAlign;
            }
            $corporateBurgerBreakpoint = trim($this->stringify($props['burger_breakpoint'] ?? 'mobile'));
            if (in_array($corporateBurgerBreakpoint, ['tablet', 'always', 'never'], true)) {
                $skinClass .= ' tb-corp-burger--' . $corporateBurgerBreakpoint;
            }
        }

        $rootClass = 'tb-nav-header-root' . ($mobileLogo !== '' ? ' tb-nav-header-root--has-mobile-logo' : '');
        $headerClass = 'tb-nav-header' . $skinClass . $menuAlignment . $drawerClasses . $iconsAnimClass;
        if (($props['content_width'] ?? 'boxed') === 'full') {
            $headerClass .= ' tb-nav-header--full';
        }
        $variantClass = trim($this->stringify($props['variant'] ?? $props['custom_class'] ?? ''));
        if ($variantClass !== '') {
            $headerClass .= ' ' . $this->escapeAttr($variantClass);
        }
        // ADR-082 step 3: the Style tab (menu, states, spacing, shadow, blur)
        // as the header's own --tb-hdr-* values; nothing when nothing is set.
        $headerStyle = Widget\HeaderStyleVars::forHeader($rootId, $props);
        if ($headerStyle['classes'] !== []) {
            $headerClass .= ' ' . implode(' ', $headerStyle['classes']);
        }
        $headerSetAttr = $headerStyle['set'] !== [] ? ' data-tb-hdr-set="' . implode(' ', $headerStyle['set']) . '"' : '';
        // ADR-091: the authored stylesheet is scoped to this header only.
        $customCssStyle = Header\HeaderCustomCss::render($rootId, $props['custom_css'] ?? '');
        $salimiVarMap = [
            'salimi_lapis_color' => '--salimi-lapis',
            'salimi_navy_color' => '--salimi-lapis-d',
            'salimi_turquoise_color' => '--salimi-turq',
            'salimi_teal_dark_color' => '--salimi-turq-d',
            'salimi_gold_color' => '--salimi-gold',
        ];
        $salimiDecls = [];
        foreach ($salimiVarMap as $propKey => $cssVar) {
            if (!empty($props[$propKey]) && is_string($props[$propKey])) {
                $salimiDecls[] = $cssVar . ':' . $this->escapeAttr($this->cssColor($props[$propKey], '')) . ' !important';
            }
        }
        if ($salimiDecls !== []) {
            $customCssStyle .= '<style data-tb-salimi-vars="' . $this->escapeAttr($rootId) . '">#' . $this->escapeAttr($rootId) . '{' . implode(';', $salimiDecls) . '}</style>';
        }
        // Double-clicking the header's own (non-part) surface opens the
        // Transitions & Scroll Motion accordion; the Canvas handler switches
        // to the Style tab for this target, so the transition field resolves.
        $motionInspectorAttrs = $this->inspectorTargetAttrs('motion', 'transition_duration', 'shrink_on_scroll');

        $topbarHtml = $isCurved
            ? ''
            : $this->renderTopBarHtml([
                'enabled' => $this->flag($props['topbar_enable'] ?? ($props['show_topbar'] ?? false)),
                'hide_mobile' => $this->flag($props['topbar_hide_mobile'] ?? false),
                'bg' => $props['topbar_bg'] ?? '',
                'color' => $props['topbar_color'] ?? '',
                'accent_color' => $props['topbar_accent_color'] ?? '',
                'gradient_start' => $props['topbar_gradient_start'] ?? '',
                'gradient_end' => $props['topbar_gradient_end'] ?? '',
                'pattern' => $props['topbar_pattern'] ?? 'none',
                'pattern_opacity' => $props['topbar_pattern_opacity'] ?? 12,
                'badge' => $props['topbar_badge'] ?? '',
                'end_url' => $props['topbar_end_url'] ?? '',
                'phone' => $props['topbar_phone'] ?? '',
                'email' => $props['topbar_email'] ?? '',
                'address' => $props['topbar_address'] ?? '',
                'text' => $props['topbar_text'] ?? '',
                'highlight' => $props['topbar_highlight'] ?? '',
                'end_text' => $props['topbar_end_text'] ?? '',
                'height' => $props['topbar_height'] ?? 0,
                'links' => is_array($props['topbar_links'] ?? null) ? $props['topbar_links'] : [],
                'social_links_enabled' => $showSocialTopbarResolved && ($topbarSocialInTopbar ?? true),
                'hide_msgs' => !($topbarMsgsInTopbar ?? true),
                'item_order' => $topbarRowItems,
                'custom_slots' => $topbarCustomSlots ?? [],
            ], $socialLinks);

        $animStyleVar = $logoAnimClass !== '' ? ';--tb-hdr-logo-anim-dur:' . $logoAnimDur : '';
        $ctaTransDur = isset($props['cta_transition_duration']) && is_numeric($props['cta_transition_duration'])
            ? max(0, min(2000, (int) $props['cta_transition_duration']))
            : 250;
        $rawCtaEase = trim($this->stringify($props['cta_transition_easing'] ?? 'ease-in-out'));
        $ctaTransEase = in_array($rawCtaEase, ['ease', 'ease-in', 'ease-out', 'ease-in-out', 'linear'], true)
            ? $rawCtaEase
            : (preg_match('/^cubic-bezier\([^;{}]+\)$/', $rawCtaEase) ? $rawCtaEase : 'ease-in-out');
        $wishlistIconSizeRaw = $props['wishlist_icon_size'] ?? null;
        $wishlistIconSizeNum = is_array($wishlistIconSizeRaw) ? ($wishlistIconSizeRaw['size'] ?? null) : $wishlistIconSizeRaw;
        $wishlistIconSizeVar = is_numeric($wishlistIconSizeNum)
            ? ';--tb-wishlist-icon-size:' . max(14, min(40, (int) round((float) $wishlistIconSizeNum))) . 'px'
            : '';
        // Keep the logo dimensions on the header root so the initial canvas
        // document and every incremental render consume the same values.
        $colorVars = ';--tb-logo-h:' . $logoHeight . 'px;--tb-logo-h-m:' . $mobileLogoHeight . 'px;--tb-cta-trans-dur:' . $ctaTransDur . 'ms;--tb-cta-trans-ease:' . $this->escapeAttr($ctaTransEase) . $wishlistIconSizeVar . ';';

        $socialIconSize = isset($props['social_icon_size']) && is_numeric($props['social_icon_size'])
            ? (int)$props['social_icon_size'] . 'px'
            : '';
        if ($socialIconSize !== '') {
            $colorVars .= ";--tb-social-icon-size:{$socialIconSize};--tb-hdr-social-icon-h:{$socialIconSize};";
        }

        $drawerWidth = isset($props['mobile_drawer_width']) && is_numeric($props['mobile_drawer_width'])
            ? (int)$props['mobile_drawer_width'] . 'px'
            : (isset($props['drawer_width']) && $props['drawer_width'] !== '' ? $this->escapeAttr($props['drawer_width']) : '');
        if ($drawerWidth !== '') {
            $colorVars .= ";--tb-drawer-width:{$drawerWidth};--tb-hdr-drawer-w:{$drawerWidth};";
        }

        $drawerHeight = isset($props['mobile_drawer_height']) && is_numeric($props['mobile_drawer_height'])
            ? (int)$props['mobile_drawer_height'] . 'vh'
            : '';
        if ($drawerHeight !== '') {
            $colorVars .= ";--tb-drawer-height:{$drawerHeight};";
        }

        if ($isCurved) {
            $background = 'transparent';
            $capsuleBg = $this->escapeAttr($this->cssColor($props['curved_capsule_bg'] ?? null, '#FFFFFF'));
            $medallionBg = $this->escapeAttr($this->cssColor($props['curved_medallion_bg'] ?? null, '#FFFFFF'));
            $innerCircleBg = $this->escapeAttr($this->cssColor($props['curved_inner_circle_bg'] ?? null, '#F5F5F5'));
            $ribbonBg = $this->escapeAttr($this->cssColor($props['curved_ribbon_bg'] ?? null, '#3060CB'));
            $ribbonText = $this->escapeAttr($this->cssColor($props['curved_ribbon_text_color'] ?? null, '#FFFFFF'));
            $topbarAccent = $this->escapeAttr($this->cssColor($props['curved_topbar_accent_color'] ?? null, '#3060CB'));
            $topbarSocialBg = $this->escapeAttr($this->cssColor($props['curved_topbar_social_bg'] ?? null, 'rgba(4, 60, 204, 0.13)'));
            $pillRadius = isset($props['curved_pill_radius']) && is_numeric($props['curved_pill_radius'])
                ? max(0, min(80, (int) $props['curved_pill_radius']))
                : 50;
            $stickyLogoScale = isset($props['curved_sticky_logo_scale']) && is_numeric($props['curved_sticky_logo_scale'])
                ? max(0.4, min(1.0, (float) $props['curved_sticky_logo_scale']))
                : 0.8;
            $curvedSocialSize = isset($props['social_icon_size']) && is_numeric($props['social_icon_size'])
                ? max(14, min(32, (int) $props['social_icon_size']))
                : 24;

            $customVars = '';
            if (strtoupper(trim((string) ($props['curved_capsule_bg'] ?? ''))) !== '' && strtoupper(trim((string) ($props['curved_capsule_bg'] ?? ''))) !== '#FFFFFF') {
                $customVars .= "--tb-curved-capsule-bg-custom:{$capsuleBg};";
            }
            if (strtoupper(trim((string) ($props['curved_medallion_bg'] ?? ''))) !== '' && strtoupper(trim((string) ($props['curved_medallion_bg'] ?? ''))) !== '#FFFFFF') {
                $customVars .= "--tb-curved-medallion-bg-custom:{$medallionBg};";
            }
            if (strtoupper(trim((string) ($props['curved_inner_circle_bg'] ?? ''))) !== '' && strtoupper(trim((string) ($props['curved_inner_circle_bg'] ?? ''))) !== '#F5F5F5') {
                $customVars .= "--tb-curved-circle-bg-custom:{$innerCircleBg};";
            }

            // ADR-091: an authored top bar height wins over the 114px design
            // default; the same value travels to the sticky offset through
            // --tb-curved-topbar-h so the scroll behaviour stays consistent.
            $curvedTopbarH = isset($props['topbar_height']) && is_numeric($props['topbar_height']) && (int) $props['topbar_height'] > 0
                ? max(0, min(200, (int) $props['topbar_height']))
                : 114;

            // ADR-091: optional circle background image + overlay + logo toggle.
            $circleImage = $this->escapeUrl($this->mediaSrc($props['curved_circle_bg_image'] ?? ''), '');
            $circleOverlayOpacity = isset($props['curved_circle_overlay_opacity']) && is_numeric($props['curved_circle_overlay_opacity'])
                ? max(0, min(100, (int) $props['curved_circle_overlay_opacity']))
                : 0;
            $circleOverlayColor = $this->colorWithAlpha(
                trim($this->stringify($props['curved_circle_overlay_color'] ?? '')),
                $circleOverlayOpacity / 100
            );
            $circleVars = '';
            $headerAttrs .= ' data-tb-curved-circle="' . ($circleImage !== '' ? 'image' : 'plain') . '"';
            if ($circleImage !== '') {
                $circleVars .= '--tb-curved-circle-image:url("' . $circleImage . '");';
                if ($circleOverlayColor !== '' && $circleOverlayOpacity > 0) {
                    $circleVars .= '--tb-curved-circle-overlay:' . $this->escapeAttr($circleOverlayColor) . ';';
                }
                if (!$this->flag($props['curved_circle_show_logo'] ?? true)) {
                    $headerAttrs .= ' data-tb-curved-logo="off"';
                }
            }

            $colorVars .= ";--tb-curved-topbar-h:{$curvedTopbarH}px;--tb-curved-capsule-bg:{$capsuleBg};--tb-curved-medallion-bg:{$medallionBg};--tb-curved-circle-bg:{$innerCircleBg};--tb-curved-ribbon-bg:{$ribbonBg};--tb-curved-ribbon-text:{$ribbonText};--tb-curved-topbar-accent:{$topbarAccent};--tb-curved-topbar-social-bg:{$topbarSocialBg};--tb-curved-pill-radius:{$pillRadius}px;--tb-curved-sticky-logo-scale:{$stickyLogoScale};--tb-curved-social-size:{$curvedSocialSize}px;{$circleVars}{$customVars}";
        } elseif ($isGlass) {
            $cta1 = $this->escapeAttr($props['cta_color_start'] ?? '#e20c35');
            $cta2 = $this->escapeAttr($props['cta_color_end'] ?? '#c4008d');
            $ink = $this->escapeAttr($props['ink_color'] ?? '#211c48');
            $blurVal = isset($props['backdrop_blur']) && $props['backdrop_blur'] !== '' ? (int)$props['backdrop_blur'] : 16;
            $rawTop = $props['glass_floating_top'] ?? ($props['sticky_offset'] ?? 12);
            $offsetVal = is_numeric($rawTop) ? (int)$rawTop : 12;
            $opacityVal = isset($props['glass_bg_opacity']) && is_numeric($props['glass_bg_opacity'])
                ? ((float)$props['glass_bg_opacity'] > 1 ? (float)$props['glass_bg_opacity'] / 100 : (float)$props['glass_bg_opacity'])
                : 0.52;
            $glassShadow = $this->formatShadowValue($props['glass_shadow'] ?? ($props['header_shadow'] ?? null), '0 8px 30px -6px rgba(45, 30, 95, 0.28)');

            $background = !empty($props['bg_color']) && $props['bg_color'] !== '#ffffff' && $props['bg_color'] !== 'var(--tb-surface, #fff)'
                ? $this->escapeAttr($this->cssColor($props['bg_color'], "rgba(255, 255, 255, {$opacityVal})"))
                : "rgba(255, 255, 255, {$opacityVal})";
            $textColor = !empty($props['text_color']) && $props['text_color'] !== '#111827'
                ? $this->escapeAttr($props['text_color'])
                : $ink;
            $zIndex = isset($props['z_index']) && is_numeric($props['z_index']) ? (int)$props['z_index'] : 40;
            $radius = isset($props['header_radius']) && is_numeric($props['header_radius']) ? (int)$props['header_radius'] . 'px' : '1rem';
            $minHeight = isset($props['min_height']) && is_numeric($props['min_height']) ? (int)$props['min_height'] . 'px' : '4rem';
            $borderWidth = isset($props['border_bottom_width']) && is_numeric($props['border_bottom_width']) ? (int)$props['border_bottom_width'] . 'px' : '1px';
            $borderColor = !empty($props['border_bottom_color']) ? $this->escapeAttr($props['border_bottom_color']) : 'rgba(255, 255, 255, 0.6)';

            $scrolledBg = !empty($props['scrolled_bg_color']) ? $this->escapeAttr($props['scrolled_bg_color']) : '';
            $scrolledBgVar = $scrolledBg !== '' ? "--tgn01-glass-scrolled-bg:{$scrolledBg};" : '';

            $colorVars .= ";--color-tgn01-cta1:{$cta1};--color-tgn01-cta2:{$cta2};--color-tgn01-ink:{$ink};--tgn01-glass-blur:{$blurVal}px;--tgn01-glass-top:{$offsetVal}px;--tgn01-glass-bg:{$background};--tgn01-glass-shadow:{$glassShadow};--tgn01-glass-z:{$zIndex};--tgn01-glass-radius:{$radius};--tgn01-glass-min-h:{$minHeight};--tgn01-glass-border-w:{$borderWidth};--tgn01-glass-border-c:{$borderColor};--tgn01-glass-text:{$textColor};{$scrolledBgVar}";
        }

        $rawDir = $props['direction'] ?? 'rtl';
        $dir = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : 'rtl';
        $scrollProgressHtml = $this->flag($props['scroll_progress_enabled'] ?? false)
            ? '<div class="tb-hdr-scroll-progress" aria-hidden="true"><span class="tb-hdr-scroll-progress-bar"></span></div>'
            : '';

        // Mobile Bottom Bar
        $mobileBottomBarHtml = $this->renderMobileBottomBar($props, $safeId, $resolvedHeader, $id);

        if ($isCorporateV1) {
            $headerAssetId = Header\HeaderStyleCatalog::uniqueIdFor($skin);
            $corporateBodyHtml = $this->renderHeaderBodyViaAdapter($skin, $props, $rootId, $menuLabel, $resolvedHeader)
                ?? $this->renderCorporateV1NavHeaderBody($props, $rootId, $menuLabel, $resolvedHeader);

            return $headerStyle['style']
                . $customCssStyle
                . '<div id="' . $this->escapeAttr($rootId) . '" class="' . $headerClass . '"' . $headerSetAttr . ' style="background:' . $background . ';color:' . $textColor . ';--tb-nav-header-glow:' . $glowColor . $animStyleVar . $colorVars . ';" dir="' . $dir . '" data-tb-block-id="' . $this->escapeAttr($id) . '" data-canvas-block-id="' . $this->escapeAttr($id) . '" data-tb-block-type="nav_header" data-tb-base-id="base:header" data-tb-asset-id="' . $this->escapeAttr($headerAssetId) . '"' . $headerAttrs . $motionInspectorAttrs . '>'
                . '<div class="' . $rootClass . '">'
                . $corporateBodyHtml
                . $scrollProgressHtml
                . '</div></div>'
                . $mobileBottomBarHtml
                . $searchAssets
                . $scripts;
        }
        if ($isStorefrontV1) {
            $headerAssetId = Header\HeaderStyleCatalog::uniqueIdFor($skin);

            return $headerStyle['style']
                . $customCssStyle
                . '<div id="' . $this->escapeAttr($rootId) . '" class="' . $headerClass . '"' . $headerSetAttr . ' style="background:' . $background . ';color:' . $textColor . ';--tb-nav-header-glow:' . $glowColor . $animStyleVar . $colorVars . ';" dir="' . $dir . '" data-tb-block-id="' . $this->escapeAttr($id) . '" data-canvas-block-id="' . $this->escapeAttr($id) . '" data-tb-block-type="nav_header" data-tb-base-id="base:header" data-tb-asset-id="' . $this->escapeAttr($headerAssetId) . '"' . $headerAttrs . $motionInspectorAttrs . '>'
                . '<div class="' . $rootClass . '">'
                . $this->renderStorefrontV1NavHeaderBody($props, $rootId, $menuLabel)
                . $scrollProgressHtml
                . '</div></div>'
                . $mobileBottomBarHtml
                . $searchAssets
                . $scripts;
        }

        if ($isCurved) {
            $curvedBody = $this->renderCurvedNavHeaderBody(
                $props,
                $resolvedHeader,
                $safeId,
                $menuLabel,
                $menuItemHtmls,
                $menuHtml,
                $desktopLogo . $mobileLogo,
                $searchHtml,
                $cartHtml,
                $burger,
                $cta2Url,
                $cta2Text,
                $phoneHtml,
                $ctaHtml,
                $accountHtml,
                $darkToggleHtml,
                $socialHtml,
                $socialLinks,
                $hasMenu
            );

            $headerAssetId = Header\HeaderStyleCatalog::uniqueIdFor($skin);

            return $headerStyle['style']
                . $customCssStyle
                . '<div id="' . $this->escapeAttr($rootId) . '" class="' . $headerClass . '"' . $headerSetAttr . ' style="background:' . $background . ';color:' . $textColor . ';--tb-nav-header-glow:' . $glowColor . $animStyleVar . $colorVars . ';" dir="' . $dir . '" data-tb-block-id="' . $this->escapeAttr($id) . '" data-canvas-block-id="' . $this->escapeAttr($id) . '" data-tb-block-type="nav_header" data-tb-base-id="base:header" data-tb-asset-id="' . $this->escapeAttr($headerAssetId) . '"' . $headerAttrs . $motionInspectorAttrs . '>'
                . '<div class="' . $rootClass . '">'
                . $curvedBody
                . $scrollProgressHtml
                . '</div></div>'
                . $mobileBottomBarHtml
                . $searchAssets
                . $scripts;
        }

        $headerAssetId = Header\HeaderStyleCatalog::uniqueIdFor($skin);
        $overlayHtml = $hasMenu ? '<button type="button" class="tb-nav-header-overlay" aria-label="بستن منو" tabindex="-1" hidden></button>' : '';
        $useMultiRowLayout = $useMultiRowLayout ?? (count($rowMeta) > 1 && $isSalimiMega);

        if ($useMultiRowLayout) {
            $resolvedTopbarHtml = $topbarHtml;
            if ($topbarCustomItemsHtml !== '') {
                $customWrap = '<div class="tb-topbar-custom-items">' . $topbarCustomItemsHtml . '</div>';
                if ($resolvedTopbarHtml !== '' && str_ends_with($resolvedTopbarHtml, '</div></div>')) {
                    $resolvedTopbarHtml = substr($resolvedTopbarHtml, 0, -12) . $customWrap . '</div></div>';
                } elseif ($resolvedTopbarHtml !== '') {
                    $resolvedTopbarHtml .= $customWrap;
                } else {
                    $resolvedTopbarHtml = '<div class="tb-nav-header-topbar tb-nav-header-topbar--layout"><div class="tb-nav-header-topbar-inner">' . $customWrap . '</div></div>';
                }
            }
            $topbarRowHtml = $resolvedTopbarHtml !== ''
                ? '<div class="tb-nav-header-row tb-nav-header-row--topbar" data-tb-header-row="topbar">' . $resolvedTopbarHtml . '</div>'
                : '';
            $orderedInner = str_replace($topbarRowMarker ?? '<!--TB_SALIMI_TOPBAR_ROW-->', $topbarRowHtml, $orderedInner);
            $headerBody = $orderedInner . $overlayHtml . $scrollProgressHtml;
        } else {
            $headerBody = $topbarHtml
                . '<div class="tb-nav-header-inner">'
                . $orderedInner
                . $overlayHtml
                . '</div>' . $scrollProgressHtml;
        }

        return $headerStyle['style']
            . $customCssStyle
            . '<div id="' . $this->escapeAttr($rootId) . '" class="' . $headerClass . '"' . $headerSetAttr . ' style="background:' . $background . ';color:' . $textColor . ';--tb-nav-header-glow:' . $glowColor . $animStyleVar . $colorVars . ';" dir="' . $dir . '" data-tb-block-id="' . $this->escapeAttr($id) . '" data-canvas-block-id="' . $this->escapeAttr($id) . '" data-tb-block-type="nav_header" data-tb-base-id="base:header" data-tb-asset-id="' . $this->escapeAttr($headerAssetId) . '"' . $headerAttrs . $motionInspectorAttrs . '>'
            . '<div class="' . $rootClass . '">'
            . $headerBody
            . '</div></div>'
            . $mobileBottomBarHtml
            . $searchAssets
            . $scripts;
    }

    /**
     * ADR-091: Render the 3-row Persian Curved Header ("هدر منحنی") layout on top of
     * the unified nav_header engine.
     *
     * @param list<string> $menuItemHtmls
     */
    private function renderCurvedNavHeaderBody(
        array $props,
        array $resolved,
        string $safeId,
        string $menuLabel,
        array $menuItemHtmls,
        string $drawerMenuHtml,
        string $logoHtml,
        string $searchHtml,
        string $cartHtml,
        string $burgerHtml,
        string $cta2Url,
        string $cta2Text,
        string $phoneHtml,
        string $ctaHtml,
        string $accountHtml,
        string $darkToggleHtml,
        string $socialHtml,
        array $socialLinks,
        bool $hasMenu
    ): string {
        // 1. Top Bar — driven entirely by the resolved Top Bar model (ADR-091):
        // announcement/welcome text, phone, email, address, start/end text,
        // custom links, social icons, background, text color and height. No
        // hardcoded fallback content is rendered here.
        $topbar = is_array($resolved['topbar'] ?? null) ? $resolved['topbar'] : [];
        $topbarEnabled = !empty($topbar['enabled']);
        $topbarBg = $this->escapeAttr($this->cssColor($topbar['bg'] ?? '', ''));
        $topbarColor = $this->escapeAttr($this->cssColor($topbar['color'] ?? '', ''));
        $topbarHeight = isset($topbar['height']) && is_numeric($topbar['height']) ? max(0, min(200, (int) $topbar['height'])) : 0;
        $topbarStyle = '';
        if ($topbarBg !== '') {
            $topbarStyle .= "background:{$topbarBg};";
        }
        if ($topbarColor !== '') {
            $topbarStyle .= "color:{$topbarColor};";
        }
        if ($topbarHeight > 0) {
            $topbarStyle .= "--tb-curved-topbar-h:{$topbarHeight}px;height:{$topbarHeight}px;min-height:{$topbarHeight}px;";
        }
        $topbarStyleAttr = $topbarStyle !== '' ? ' style="' . $topbarStyle . '"' : '';

        $topbarStartHtml = '';
        $topbarText = trim($this->stringify($topbar['text'] ?? ''));
        if ($topbarText !== '') {
            $topbarStartHtml .= '<span class="tb-curved-topbar-text tb-topbar-item"><span>' . $this->escape($topbarText) . '</span></span>';
        }
        $topbarPhone = trim($this->stringify($topbar['phone'] ?? ''));
        if ($topbarPhone !== '') {
            $topbarPhoneClean = preg_replace('/[^\d+]/', '', $topbarPhone) ?: '';
            if ($topbarPhoneClean !== '') {
                $topbarStartHtml .= '<a href="' . $this->linkHref('tel:' . $topbarPhoneClean, '') . '" class="tb-curved-topbar-item tb-topbar-item">'
                    . $this->iconHtml('phone') . '<span>' . $this->escape($topbarPhone) . '</span></a>';
            }
        }
        $topbarEmail = trim($this->stringify($topbar['email'] ?? ''));
        if ($topbarEmail !== '') {
            $topbarStartHtml .= '<a href="' . $this->linkHref('mailto:' . $topbarEmail, '') . '" class="tb-curved-topbar-item tb-topbar-item">'
                . $this->iconHtml('mail') . '<span>' . $this->escape($topbarEmail) . '</span></a>';
        }
        $topbarAddress = trim($this->stringify($topbar['address'] ?? ''));
        if ($topbarAddress !== '') {
            $topbarStartHtml .= '<span class="tb-curved-topbar-item tb-topbar-item">'
                . $this->iconHtml('map-pin') . '<span>' . $this->escape($topbarAddress) . '</span></span>';
        }

        $topbarLinks = is_array($topbar['links'] ?? null) ? $topbar['links'] : [];
        $topbarLinksHtml = '';
        foreach ($topbarLinks as $tbLink) {
            if (!is_array($tbLink)) {
                continue;
            }
            $lbl = trim($this->stringify($tbLink['label'] ?? ''));
            $icn = trim($this->stringify($tbLink['icon'] ?? ''));
            if ($lbl === '' && $icn === '') {
                continue;
            }
            $url = $this->linkHref($tbLink['url'] ?? '#', '#');
            $icnHtml = $icn !== '' ? '<span class="tb-curved-topbar-link-icon" aria-hidden="true">' . $this->iconHtml($icn) . '</span>' : '';
            $topbarLinksHtml .= '<a href="' . $url . '" class="tb-curved-topbar-link tb-topbar-link"' . $this->deadLinkMark($url) . '>' . $icnHtml . '<span>' . $this->escape($lbl) . '</span></a>';
        }

        $topbarEndHtml = '';
        $topbarEndText = trim($this->stringify($topbar['end_text'] ?? ''));
        if ($topbarEndText !== '') {
            $topbarEndHtml .= '<span class="tb-curved-topbar-text tb-topbar-end-text tb-topbar-item"><span>' . $this->escape($topbarEndText) . '</span></span>';
        }
        $topbarSocialEnabled = !empty($topbar['social_links_enabled']);
        $topbarSocialHtml = ($topbarEnabled && $topbarSocialEnabled && !empty($socialLinks))
            ? $this->socialIconsHtml($socialLinks, $safeId . '-curved-topbar-social', 'topbar', false, 'tb-curved-topbar-social tb-topbar-social', false)
            : '';

        $topbarRow = '';
        if ($topbarEnabled && ($topbarStartHtml !== '' || $topbarLinksHtml !== '' || $topbarEndHtml !== '' || $topbarSocialHtml !== '')) {
            $topbarStartBlock = ($topbarStartHtml !== '' ? '<div class="tb-curved-topbar-group">' . $topbarStartHtml . '</div>' : '')
                . ($topbarLinksHtml !== '' ? '<div class="tb-curved-topbar-links">' . $topbarLinksHtml . '</div>' : '');
            $topbarRow = '<div class="tb-curved-topbar tb-nav-header-topbar"' . $topbarStyleAttr . $this->inspectorSectionAttrs('topbar', 'topbar_enable', 'topbar_bg', 'topbar_hide_mobile') . '>'
                . '<div class="tb-curved-topbar-inner">'
                . '<div class="tb-curved-topbar-start">' . $topbarStartBlock . '</div>'
                . '<div class="tb-curved-topbar-end">' . $topbarEndHtml . $topbarSocialHtml . '</div>'
                . '</div></div>';
        }

        // 2. Main White Capsule Bar + Central Curved Medallion (.tb-hdr-curved-main)
        $authName = trim($this->stringify($this->context['auth_user_name'] ?? ''));
        if ($authName === '' && !($this->context['editor_mode'] ?? false) && class_exists('\Illuminate\Support\Facades\Auth')) {
            try {
                if (\Illuminate\Support\Facades\Auth::check()) {
                    $u = \Illuminate\Support\Facades\Auth::user();
                    $authName = trim((string) ($u->name ?? $u->mobile ?? ''));
                }
            } catch (\Throwable) {
                $authName = '';
            }
        }
        $showAuth = $this->flag($props['show_login_btn'] ?? true) || $cta2Text !== '' || $authName !== '';
        $authHtml = '';
        if ($showAuth) {
            $authLabel = $authName !== ''
                ? 'خوش آمدید، ' . $authName
                : ($cta2Text !== '' ? $cta2Text : 'ورود / ثبت نام');
            $authTargetUrl = $authName !== ''
                ? $this->linkHref($this->context['account_url'] ?? '/account', '/account')
                : ($cta2Url !== '#' ? $cta2Url : '/login');
            $authHtml = '<a href="' . $authTargetUrl . '" class="tb-hdr-curved-auth-btn"' . $this->inspectorSectionAttrs('login', 'cta2_text', 'cta2_style', 'show_login_btn') . '>'
                . '<span class="tb-hdr-curved-auth-icon" aria-hidden="true">' . $this->iconHtml('user') . '</span>'
                . '<span class="tb-hdr-curved-auth-label">' . $this->escape($authLabel) . '</span>'
                . '</a>';
        }

        $badgeHtml = '';
        if ($this->flag($props['curved_show_badge'] ?? true)) {
            $badgeText = trim($this->stringify($props['curved_badge_text'] ?? 'ارسال روز'));
            if ($badgeText === '') {
                $badgeText = 'ارسال روز';
            }
            $badgeIconName = trim($this->stringify($props['curved_badge_icon'] ?? 'delivery-scooter'));
            $badgeIconSvg = ($badgeIconName === '' || $badgeIconName === 'delivery-scooter')
                ? $this->curvedDeliveryScooterSvg()
                : '<span class="tb-hdr-curved-badge-icon-std" aria-hidden="true">' . $this->iconHtml($badgeIconName) . '</span>';
            $badgeUrlRaw = $props['curved_badge_url'] ?? '';
            $badgeHref = $this->linkHref($badgeUrlRaw, '');
            $badgeTargetAttrs = $this->inspectorSectionAttrs('curved_badge', 'curved_badge_text', 'curved_topbar_social_bg', 'curved_badge_url');
            $badgeInner = $badgeIconSvg . '<span class="tb-hdr-curved-badge-text">' . $this->escape($badgeText) . '</span>';
            $badgeHtml = ($badgeHref !== '' && $badgeHref !== '#')
                ? '<a href="' . $badgeHref . '" class="tb-hdr-curved-badge"' . $badgeTargetAttrs . '>' . $badgeInner . '</a>'
                : '<div class="tb-hdr-curved-badge"' . $badgeTargetAttrs . '>' . $badgeInner . '</div>';
        }

        $startWing = '<div class="tb-hdr-curved-wing tb-hdr-curved-wing-start"' . $this->inspectorSectionAttrs('curved_wing_start', 'curved_show_badge', 'curved_capsule_bg', 'burger_breakpoint') . '>'
            . $burgerHtml
            . $authHtml
            . $badgeHtml
            . '</div>';

        $centerLogo = '<div class="tb-hdr-curved-center"' . $this->inspectorSectionAttrs('curved_center', 'logo_image', 'curved_circle_bg_image', 'curved_hide_circle_on_scroll') . '>' . $logoHtml . '</div>';

        // ADR-091: main-header social icons are independent of the Top Bar ones.
        $showCurvedMainSocial = !empty($resolved['social']['show_main']);
        $endActionsInner = $searchHtml . $cartHtml . $phoneHtml . $ctaHtml . $darkToggleHtml . ($showAuth ? '' : $accountHtml) . ($showCurvedMainSocial ? $socialHtml : '');
        $endWing = '<div class="tb-hdr-curved-wing tb-hdr-curved-wing-end"' . $this->inspectorSectionAttrs('curved_wing_end', 'show_cart', 'action_icon_bg', 'sticky') . '>'
            . '<div class="tb-nav-header-actions tb-hdr-curved-actions" data-widget-slot="actions">' . $endActionsInner . '</div>'
            . '</div>';

        $mainRow = '<div class="tb-hdr-curved-main"' . $this->inspectorSectionAttrs('curved_main', 'curved_capsule_bg', 'curved_capsule_bg', 'curved_hide_circle_on_scroll') . '>'
            . $startWing
            . $centerLogo
            . $endWing
            . '</div>';

        // 3. Bottom Navigation Ribbon (90% centered, split into two 45% wings)
        $ribbonRow = '';
        if ($hasMenu && !empty($menuItemHtmls)) {
            $splitIndex = (int) ceil(count($menuItemHtmls) / 2);
            $rightItems = implode('', array_slice($menuItemHtmls, 0, $splitIndex));
            $leftItems = implode('', array_slice($menuItemHtmls, $splitIndex));
            $ribbonRow = '<nav class="tb-hdr-curved-ribbon" aria-label="' . $menuLabel . '" data-widget-slot="menu"' . $this->inspectorSectionAttrs('menu', 'menu_items', 'curved_ribbon_bg', 'burger_breakpoint') . '>'
                . '<div class="tb-hdr-curved-ribbon-wing tb-hdr-curved-ribbon-wing--start"' . $this->inspectorSectionAttrs('curved_menu_start', 'nav_links', 'menu_typography', 'burger_breakpoint') . '>' . $rightItems . '</div>'
                . '<div class="tb-hdr-curved-ribbon-wing tb-hdr-curved-ribbon-wing--end"' . $this->inspectorSectionAttrs('curved_menu_end', 'nav_links', 'menu_typography', 'burger_breakpoint') . '>' . $leftItems . '</div>'
                . '</nav>';
        } elseif ($hasMenu) {
            $ribbonRow = '<nav class="tb-hdr-curved-ribbon" aria-label="' . $menuLabel . '" data-widget-slot="menu"' . $this->inspectorSectionAttrs('menu', 'menu_items', 'curved_ribbon_bg', 'burger_breakpoint') . '>'
                . '<div class="tb-hdr-curved-ribbon-wing tb-hdr-curved-ribbon-wing--start"' . $this->inspectorSectionAttrs('curved_menu_start', 'nav_links', 'menu_typography', 'burger_breakpoint') . '></div>'
                . '<div class="tb-hdr-curved-ribbon-wing tb-hdr-curved-ribbon-wing--end"' . $this->inspectorSectionAttrs('curved_menu_end', 'nav_links', 'menu_typography', 'burger_breakpoint') . '></div>'
                . '</nav>';
        }

        $overlay = $hasMenu ? '<button type="button" class="tb-nav-header-overlay" aria-label="بستن منو" tabindex="-1" hidden></button>' : '';

        return $topbarRow . $mainRow . $ribbonRow . $drawerMenuHtml . $overlay;
    }

    /**
     * ADR-091/ADR-092: the Persian storefront header («هدر فروشگاهی شماره 1»)
     * rendered on top of the canonical `nav_header` engine — top bar, brand +
     * search + account/wishlist/cart row, and the category/nav row carrying
     * the full-width mega panel. Every value comes from the shared schema;
     * nothing here invents data the Inspector cannot edit.
     */
    private function renderStorefrontV1NavHeaderBody(array $props, string $rootId, string $menuLabel): string
    {
        // ADR-091: a theme published before this skin's content fields existed
        // carries no `storefront_*`/`show_wishlist` keys at all. Fill only the
        // MISSING keys from the factory content so the live site renders the
        // same header the Canvas preview shows; authored values always win.
        $authored = $props;
        $props = array_replace(SharedHeaderSchema::storefrontDefaults(), $props);
        // A header authored with the legacy single `topbar_text` (+
        // `topbar_highlight`) must keep it: the factory `topbar_links`
        // default is only for headers that carry neither shape.
        $authoredLinks = $authored['topbar_links'] ?? null;
        $authoredText = trim($this->stringify($authored['topbar_text'] ?? ''));
        if ($authoredText !== '' && (!is_array($authoredLinks) || $authoredLinks === [])) {
            unset($props['topbar_links']);
        }
        $props = $this->storefrontFillMegaPresentation($props);

        $items = $this->storefrontNavItems($props);
        $megaItem = null;
        foreach ($items as $item) {
            if ($item['mega'] !== null) {
                $megaItem = $item;
                break;
            }
        }
        $plainItems = array_values(array_filter($items, static fn(array $i): bool => $i['mega'] === null));

        $topbarData = $this->storefrontTopbarData($props);
        $allSlots = array_merge(
            [
                'topbar_msgs' => $topbarData['msgs'],
                'topbar_social' => $topbarData['social'],
            ],
            $this->storefrontMainSlots($props, $rootId),
            $this->storefrontNavSlots($props, $rootId, $megaItem, $plainItems)
        );
        $rows = $this->resolveStorefrontRows($props);

        $topbarAlign = (string) ($props['topbar_align'] ?? 'center');
        if (!in_array($topbarAlign, ['center', 'start', 'end', 'between'], true)) {
            $topbarAlign = 'center';
        }
        $topbarInnerClass = 'tb-sfv1-topbar-inner tb-sfv1-topbar-inner--align-' . $topbarAlign
            . ($topbarData['close'] !== '' ? ' tb-sfv1-topbar-inner--has-close' : '');
        $topbarHtml = $this->renderStorefrontSlotSequence($rows['row1'], $allSlots);
        $topbar = $topbarHtml !== ''
            ? '<div class="tb-sfv1-topbar"' . $topbarData['attrs'] . ' style="' . $topbarData['style'] . '">'
                . '<div class="' . $topbarInnerClass . '">' . $topbarHtml . $topbarData['close'] . '</div></div>'
            : '';

        $mainInner = $this->renderStorefrontSlotSequence($rows['row2'], $allSlots);
        $mainClass = 'tb-nav-header-inner tb-sfv1-main' . ($rows['isCustomRow2'] ? ' tb-sfv1-main--flex' : '');
        $main = $mainInner !== '' ? '<div class="' . $mainClass . '">' . $mainInner . '</div>' : '';

        $navInner = $this->renderStorefrontSlotSequence($rows['row3'], $allSlots);
        $navRow = $navInner !== ''
            ? '<nav class="tb-sfv1-nav" aria-label="' . $menuLabel . '" data-widget-slot="menu">'
                . '<div class="tb-sfv1-nav-inner">' . $navInner . '</div></nav>'
            : '';

        $drawer = $this->storefrontDrawerHtml($props, $rootId, $menuLabel, $megaItem, $plainItems);
        $overlay = $items !== []
            ? '<button type="button" class="tb-nav-header-overlay" aria-label="بستن منو" tabindex="-1" hidden></button>'
            : '';

        $this->headerNeedsScript = true;

        return $topbar . $main . $navRow . $drawer . $overlay;
    }

    /**
     * Storefront V1 navigation, read from the same `nav_links` source the
     * canonical header uses. Each item keeps its raw mega payload so the
     * mega panel can render the sale/feature cards the base mega does not.
     *
     * @return list<array{label: string, url: string, icon: string, active: bool, mega: array<string, mixed>|null}>
     */
    private function storefrontNavItems(array $props): array
    {
        $raw = $props['nav_links'] ?? [];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $currentUrl = rtrim(trim($this->stringify($this->context['current_url'] ?? '')), '/');
        $out = [];
        foreach ($raw as $link) {
            if (!is_array($link)) {
                continue;
            }
            $label = trim($this->stringify($link['label'] ?? $link['title'] ?? ''));
            if ($label === '') {
                continue;
            }
            $url = $this->linkHref($link['url'] ?? '#', '#');
            $active = !empty($link['is_active'])
                || !empty($link['active'])
                || ($currentUrl !== '' && rtrim($url, '/') === $currentUrl);
            $out[] = [
                'label' => $label,
                'url' => $url,
                'icon' => trim($this->stringify($link['icon'] ?? '')),
                'active' => $active,
                'mega' => $this->normalizeMegaMenuData($link),
            ];
        }

        return $out;
    }

    /**
     * ADR-091 data backfill, presentation-only: a storefront header published
     * before the per-column `icon`/`image`/`show_all_*` and
     * `mega_feature_subtitle` fields existed has columns with a title and
     * links only, so the mega panel renders without its bottom images and
     * the feature card without its subtitle. Match the factory columns by
     * title and fill only the MISSING presentation keys; every authored
     * value (and any authored column the factory does not know) is kept.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function storefrontFillMegaPresentation(array $props): array
    {
        $links = $props['nav_links'] ?? null;
        if (!is_array($links)) {
            return $props;
        }

        $factoryByTitle = [];
        $factorySubtitle = '';
        foreach (SharedHeaderSchema::storefrontNavLinks() as $factoryLink) {
            foreach ((array) ($factoryLink['mega_columns'] ?? []) as $factoryColumn) {
                $title = trim($this->stringify($factoryColumn['title'] ?? ''));
                if ($title !== '') {
                    $factoryByTitle[$title] = $factoryColumn;
                }
            }
            if (!empty($factoryLink['mega_feature_subtitle'])) {
                $factorySubtitle = trim($this->stringify($factoryLink['mega_feature_subtitle']));
            }
        }

        $presentationKeys = ['icon', 'image', 'show_all_label', 'show_all_url'];

        foreach ($links as $index => $link) {
            if (!is_array($link)) {
                continue;
            }
            if ($factorySubtitle !== '' && trim($this->stringify($link['mega_feature_subtitle'] ?? '')) === '') {
                $links[$index]['mega_feature_subtitle'] = $factorySubtitle;
            }
            $columns = $link['mega_columns'] ?? null;
            if (!is_array($columns)) {
                continue;
            }
            foreach ($columns as $columnIndex => $column) {
                if (!is_array($column)) {
                    continue;
                }
                $factoryColumn = $factoryByTitle[trim($this->stringify($column['title'] ?? ''))] ?? null;
                if ($factoryColumn === null) {
                    continue;
                }
                foreach ($presentationKeys as $key) {
                    $current = $column[$key] ?? null;
                    if ($current === null || $current === '' || $current === []) {
                        $links[$index]['mega_columns'][$columnIndex][$key] = $factoryColumn[$key] ?? '';
                    }
                }
            }
        }

        $props['nav_links'] = $links;

        return $props;
    }

    /**
     * A nav label with its presentation badge: a trailing `٪` becomes the red
     * discount disc, a trailing `★` the gold star. The stored label stays
     * plain text; this is render-time only.
     */
    private function storefrontNavLabelHtml(string $label): string
    {
        $label = trim($label);
        $badge = '';
        if (mb_substr($label, -1) === '٪') {
            $label = rtrim(mb_substr($label, 0, -1));
            $badge = '<b class="tb-sfv1-discount" aria-hidden="true">٪</b>';
        } elseif (mb_substr($label, -1) === '★') {
            $label = rtrim(mb_substr($label, 0, -1));
            $badge = '<b class="tb-sfv1-star" aria-hidden="true">★</b>';
        }

        return $this->escape($label) . $badge;
    }

    /** The 42px announcement bar: repeater links first, then the legacy text split on «•». */
    /** @return array{msgs: string, social: string, style: string, close: string, attrs: string} */
    private function storefrontTopbarData(array $props): array
    {
        $empty = ['msgs' => '', 'social' => '', 'style' => '', 'close' => '', 'attrs' => ''];
        if (!$this->flag($props['topbar_enable'] ?? ($props['show_topbar'] ?? false))) {
            return $empty;
        }

        $messages = '';
        $links = is_array($props['topbar_links'] ?? null) ? $props['topbar_links'] : [];
        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }
            $label = trim($this->stringify($link['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $url = trim($this->linkValue($link['url'] ?? ''));
            $icon = trim($this->stringify($link['icon'] ?? ''));
            $inner = ($icon !== '' ? '<span class="tb-sfv1-topbar-icon" aria-hidden="true">' . $this->iconHtml($icon) . '</span>' : '')
                . '<span>' . $this->escape($label) . '</span>';
            $messages .= $url !== ''
                ? '<a class="tb-sfv1-topbar-msg" href="' . $this->linkHref($url, '#') . '"' . $this->deadLinkMark($url) . '>' . $inner . '</a>'
                : '<span class="tb-sfv1-topbar-msg">' . $inner . '</span>';
        }

        if ($messages === '') {
            $text = trim($this->stringify($props['topbar_text'] ?? ''));
            if ($text !== '') {
                $highlight = trim($this->stringify($props['topbar_highlight'] ?? ''));
                $parts = preg_split('/\s*•\s*/u', $text) ?: [$text];
                $rendered = [];
                foreach ($parts as $part) {
                    $part = trim($part);
                    if ($part === '') {
                        continue;
                    }
                    $safe = $this->escape($part);
                    if ($highlight !== '') {
                        $safeHighlight = $this->escape($highlight);
                        $safe = str_replace($safeHighlight, '<b>' . $safeHighlight . '</b>', $safe);
                    }
                    $rendered[] = '<span class="tb-sfv1-topbar-msg">' . $safe . '</span>';
                }
                $messages = implode('<i class="tb-sfv1-sep" aria-hidden="true"></i>', $rendered);
            }
        }

        $bg = $this->escapeAttr($this->cssColor($props['topbar_bg'] ?? '', '#102e50'));
        $gradientStart = trim($this->stringify($props['topbar_gradient_start'] ?? ''));
        $gradientEnd = trim($this->stringify($props['topbar_gradient_end'] ?? ''));
        $color = $this->escapeAttr($this->cssColor($props['topbar_color'] ?? '', '#ffffff'));
        $height = isset($props['topbar_height']) && is_numeric($props['topbar_height'])
            ? max(0, min(200, (int) $props['topbar_height']))
            : 42;

        $style = '--tb-sfv1-topbar-h:' . $height . 'px;';
        if ($gradientStart !== '' && $gradientEnd !== '') {
            $style .= 'background:linear-gradient(90deg,' . $this->escapeAttr($this->cssColor($gradientStart, $bg)) . ',' . $this->escapeAttr($this->cssColor($gradientEnd, $bg)) . ');';
        } else {
            $style .= 'background:' . $bg . ';';
        }
        $style .= 'color:' . $color . ';';

        $socialLinks = is_array($props['social_links'] ?? null) ? $props['social_links'] : [];
        $socialStyle = ($props['social_style'] ?? '') === 'brand';
        $showSocialTopbar = $this->flag($props['show_social_topbar'] ?? ($props['topbar_show_social'] ?? false));
        $topbarSocialAlign = (string) ($props['topbar_social_align'] ?? 'inline');
        if (!in_array($topbarSocialAlign, ['inline', 'start', 'center', 'end'], true)) {
            $topbarSocialAlign = 'inline';
        }
        $topbarSocialHtml = ($showSocialTopbar && $socialLinks !== [])
            ? '<div class="tb-sfv1-topbar-social tb-sfv1-topbar-social--' . $topbarSocialAlign . '"' . $this->inspectorSectionAttrs('social', 'social_links', 'social_icon_size', 'show_social_topbar', 'topbar_social_align') . '>'
                . $this->socialIconsHtml($socialLinks, 'sfv1-topbar', 'topbar', $socialStyle, 'tb-nav-header-social tb-nav-header-social--topbar', true)
                . '</div>'
            : '';

        $msgsHtml = $messages !== '' ? '<div class="tb-sfv1-topbar-msgs">' . $messages . '</div>' : '';
        $close = $this->flag($props['storefront_topbar_close'] ?? true)
            ? '<button type="button" class="tb-sfv1-topbar-close" aria-label="بستن نوار اطلاع‌رسانی">×</button>'
            : '';

        return [
            'msgs' => $msgsHtml,
            'social' => $topbarSocialHtml,
            'style' => $style,
            'close' => $close,
            'attrs' => $this->inspectorSectionAttrs('topbar', 'topbar_enable', 'topbar_bg', 'topbar_hide_mobile'),
        ];
    }

    /** Brand + search + actions slots (the reference `.head-main`). @return array<string, string> */
    private function storefrontMainSlots(array $props, string $rootId): array
    {
        $logoText = trim($this->stringify($props['logo_text'] ?? ''));
        $accent = trim($this->stringify($props['logo_text_accent'] ?? ''));
        $mainText = $logoText;
        if ($accent !== '' && $logoText !== '' && mb_substr($logoText, -mb_strlen($accent)) === $accent) {
            $mainText = rtrim(mb_substr($logoText, 0, mb_strlen($logoText) - mb_strlen($accent)));
        }
        $tagline = trim($this->stringify($props['logo_tagline'] ?? ''));
        $logoUrl = $this->linkHref($props['logo_url'] ?? ($props['home_url'] ?? '/'), '/');

        $logoAnim = $this->escapeAttr(trim($this->stringify($props['logo_animation'] ?? 'none')));
        $logoAnimClass = ($logoAnim !== '' && $logoAnim !== 'none') ? ' tb-logo-anim--' . $logoAnim : '';
        $logoAnimDurRaw = trim($this->stringify($props['logo_animation_duration'] ?? ''));
        if ($logoAnimDurRaw !== '' && is_numeric($logoAnimDurRaw)) {
            $logoAnimDurRaw .= 's';
        }
        $logoAnimStyle = ($logoAnimClass !== '' && $logoAnimDurRaw !== '')
            ? ' style="--tb-hdr-logo-anim-dur:' . $this->escapeAttr($logoAnimDurRaw) . ';"'
            : '';

        $logoAlt = $this->escapeAttr($mainText !== '' ? $logoText : 'لوگو');
        $logoImage = $this->escapeUrl($this->mediaSrc($props['logo_image'] ?? ''), '');
        if ($logoImage === '') {
            $logoImage = $this->escapeUrl($this->mediaSrc($props['logo_url_image'] ?? ''), '');
        }
        $mobileLogoImage = $this->escapeUrl($this->mediaSrc($props['mobile_logo'] ?? ''), '');
        if ($mobileLogoImage === '') {
            $mobileLogoImage = $this->escapeUrl($this->mediaSrc($props['logo_mobile_image'] ?? ''), '');
        }

        $mark = '<span class="tb-sfv1-brand-mark' . $logoAnimClass . '"' . $logoAnimStyle . ' aria-hidden="true">'
            . '<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" focusable="false">'
            . '<path d="M8 20 32 7l24 13v25L32 58 8 45Z" fill="#1267d8"/>'
            . '<path d="m8 20 24 13 24-13M32 33v25" fill="none" stroke="white" stroke-width="3"/>'
            . '<path d="M44 9q10 4 12 14" fill="none" stroke="#ffc928" stroke-width="5" stroke-linecap="round"/>'
            . '</svg></span>';

        if ($logoImage !== '' && $mobileLogoImage !== '') {
            $mark = '<span class="tb-nav-header-logo-slot tb-nav-header-logo-slot--desktop">'
                . '<img class="tb-sfv1-brand-img' . $logoAnimClass . '"' . $logoAnimStyle . ' src="' . $logoImage . '" alt="' . $logoAlt . '" decoding="async">'
                . '</span>'
                . '<span class="tb-nav-header-logo-slot tb-nav-header-logo-slot--mobile">'
                . '<img class="tb-sfv1-brand-img' . $logoAnimClass . '"' . $logoAnimStyle . ' src="' . $mobileLogoImage . '" alt="' . $logoAlt . '" decoding="async">'
                . '</span>';
        } elseif ($mobileLogoImage !== '') {
            $mark = '<span class="tb-nav-header-logo-slot tb-nav-header-logo-slot--desktop">'
                . '<span class="tb-sfv1-brand-mark' . $logoAnimClass . '"' . $logoAnimStyle . ' aria-hidden="true">'
                . '<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" focusable="false">'
                . '<path d="M8 20 32 7l24 13v25L32 58 8 45Z" fill="#1267d8"/>'
                . '<path d="m8 20 24 13 24-13M32 33v25" fill="none" stroke="white" stroke-width="3"/>'
                . '<path d="M44 9q10 4 12 14" fill="none" stroke="#ffc928" stroke-width="5" stroke-linecap="round"/>'
                . '</svg></span></span>'
                . '<span class="tb-nav-header-logo-slot tb-nav-header-logo-slot--mobile">'
                . '<img class="tb-sfv1-brand-img' . $logoAnimClass . '"' . $logoAnimStyle . ' src="' . $mobileLogoImage . '" alt="' . $logoAlt . '" decoding="async">'
                . '</span>';
        } elseif ($logoImage !== '') {
            $mark = '<img class="tb-sfv1-brand-img' . $logoAnimClass . '"' . $logoAnimStyle . ' src="' . $logoImage . '" alt="' . $logoAlt . '" decoding="async">';
        }

        $brandText = '<span class="tb-sfv1-brand-text">'
            . ($tagline !== '' ? '<small class="tb-nav-header-logo-tagline">' . $this->escape($tagline) . '</small>' : '')
            . '<strong class="tb-nav-header-logo-title">' . $this->escape($mainText)
            . ($accent !== '' ? ' <em class="tb-nav-header-logo-accent">' . $this->escape($accent) . '</em>' : '')
            . '</strong></span>';

        $brand = '<a href="' . $logoUrl . '" class="tb-nav-header-logo tb-sfv1-brand" data-widget-slot="logo"' . $this->inspectorTargetAttrs('logo', 'logo_height', 'sticky') . '>'
            . $mark . $brandText . '</a>';

        $search = $this->storefrontSearchHtml($props, $rootId);

        $actionSlots = [
            'social' => '',
            'phone' => '',
            'dark_toggle' => '',
            'account' => '',
            'wishlist' => '',
            'cart' => '',
        ];
        $socialLinks = is_array($props['social_links'] ?? null) ? $props['social_links'] : [];
        $socialStyle = ($props['social_style'] ?? '') === 'brand';
        $showSocialMain = $this->flag($props['show_social_main'] ?? ($props['header_show_social'] ?? false));
        if ($showSocialMain && $socialLinks !== []) {
            $socialClasses = 'tb-nav-header-social' . ($this->flag($props['social_show_mobile'] ?? false) ? ' tb-nav-header-social--mobile' : '');
            $actionSlots['social'] = '<div class="tb-nav-header-social-wrap"'
                . $this->inspectorSectionAttrs('social', 'social_links', 'social_icon_size', 'show_social_main', 'header_social_display') . '>'
                . $this->socialIconsHtml($socialLinks, $rootId . '-quick', 'quick-access', $socialStyle, $socialClasses, true)
                . '</div>';
        }
        $phone = trim($this->stringify($props['phone'] ?? ''));
        if ($phone !== '') {
            $phoneHref = strtr($phone, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
            $phoneHref = preg_replace('/[^0-9+]/', '', $phoneHref) ?: '';
            $safePhoneUrl = $phoneHref !== '' ? $this->linkHref('tel:' . $phoneHref, '') : '';
            if ($safePhoneUrl !== '') {
                $rawPhoneGlowColor = trim($this->stringify($props['phone_glow_color'] ?? ''));
                $phoneGlow = $this->flag($props['phone_glow_enabled'] ?? false) || $rawPhoneGlowColor !== '';
                $phoneGlowColor = $this->escapeAttr($this->cssColor($rawPhoneGlowColor, 'var(--tb-primary, #0867db)'));
                $phoneGlowClass = $phoneGlow ? ' tb-phone--glow' : '';
                $phoneGlowStyle = $phoneGlow ? ' style="--tb-phone-glow-color:' . $phoneGlowColor . ';--phone-glow-color:' . $phoneGlowColor . '"' : '';
                $actionSlots['phone'] = '<a href="' . $safePhoneUrl . '" class="tb-nav-header-phone tb-sfv1-phone' . $phoneGlowClass . '"' . $phoneGlowStyle . ' data-widget-slot="contact"'
                    . $this->inspectorSectionAttrs('phone', 'phone', 'phone_glow_enabled', 'sticky') . '>'
                    . '<span class="tb-sfv1-phone-icon" aria-hidden="true">' . $this->iconHtml('phone') . '</span>'
                    . '<span class="tb-phone-digits">' . $this->escape($phone) . '</span></a>';
            }
        }
        if ($this->flag($props['show_dark_toggle'] ?? false)) {
            $actionSlots['dark_toggle'] = $this->renderDarkModeToggle($rootId, 'desktop');
        }
        if ($this->flag($props['show_account'] ?? false)) {
            $accountUrl = $this->linkHref($this->context['account_url'] ?? '/account', '/account');
            $accountLabel = trim($this->stringify($props['storefront_account_label'] ?? '')) ?: 'حساب کاربری';
            $isLoggedIn = (bool) ($this->siteEndpoints()['auth']['logged_in'] ?? ($this->context['is_authenticated'] ?? false));
            $authClass = $isLoggedIn ? ' is-logged-in' : ' is-logged-out';
            $authAttr = ' data-tb-auth-state="' . ($isLoggedIn ? 'in' : 'out') . '"';
            $actionSlots['account'] = '<a href="' . $accountUrl . '" class="tb-sfv1-account tb-nav-header-account' . $authClass . '"' . $authAttr
                . $this->inspectorSectionAttrs('account', 'show_account', 'action_icon_bg', 'sticky') . '>'
                . '<span class="tb-sfv1-account-chev" aria-hidden="true">' . $this->iconHtml('chevron-down') . '</span>'
                . '<span class="tb-sfv1-account-icon" aria-hidden="true">' . $this->iconHtml('user') . '</span>'
                . '<span class="tb-sfv1-account-label">' . $this->escape($accountLabel) . '</span></a>';
        }
        if ($this->flag($props['show_wishlist'] ?? false)) {
            $rawWishlistUrl = trim($this->stringify($props['wishlist_url'] ?? ''));
            if ($rawWishlistUrl === '' || $rawWishlistUrl === '/wishlist') {
                $rawWishlistUrl = '/shop/wishlist';
            }
            $wishlistUrl = $this->linkHref($rawWishlistUrl, '/shop/wishlist');
            $wishlistBadge = trim($this->stringify($props['storefront_wishlist_badge'] ?? ''));
            $wishlistIcon = '<svg class="tb-wishlist-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 8.8c0 5-8.5 10.2-8.5 10.2S3.5 13.8 3.5 8.8A4.3 4.3 0 0 1 12 6.5a4.3 4.3 0 0 1 8.5 2.3Z"/></svg>';
            $wishlistCount = (int) ($this->siteEndpoints()['wishlist']['count'] ?? 0);
            $actionSlots['wishlist'] = '<a href="' . $wishlistUrl . '" class="tb-sfv1-icon-action tb-nav-header-wishlist" aria-label="علاقه‌مندی‌ها"'
                . $this->inspectorSectionAttrs('wishlist', 'show_wishlist', 'wishlist_url', 'sticky') . '>'
                . $wishlistIcon
                . ($this->cartEndpoints() === null
                    ? ($wishlistBadge !== '' ? '<b class="tb-sfv1-badge">' . $this->escape($wishlistBadge) . '</b>' : '')
                    : '<b class="tb-sfv1-badge" data-tb-wishlist-count' . ($wishlistCount > 0 ? '' : ' hidden') . '>' . $this->displayNumber($wishlistCount) . '</b>')
                . '</a>';
        }
        if ($this->flag($props['show_cart'] ?? false)) {
            $cartLabel = trim($this->stringify($props['storefront_cart_label'] ?? '')) ?: 'سبد خرید';
            $cartTotal = trim($this->stringify($props['storefront_cart_total'] ?? ''));
            $cartBadge = trim($this->stringify($props['storefront_cart_badge'] ?? ''));
            $hasLiveCart = $this->cartEndpoints() !== null;
            $cartInner = '<span class="tb-sfv1-cart-symbol" aria-hidden="true">' . $this->iconHtml('shopping-cart')
                . (!$hasLiveCart && $cartBadge !== '' ? '<b class="tb-sfv1-badge">' . $this->escape($cartBadge) . '</b>' : '')
                . '</span>'
                . '<span class="tb-sfv1-cart-text"><strong>' . $this->escape($cartLabel) . '</strong>'
                . ($hasLiveCart
                    ? '<small data-tb-cart-total hidden></small>'
                    : ($cartTotal !== '' ? '<small>' . $this->escape($cartTotal) . '</small>' : ''))
                . '</span>';
            $actionSlots['cart'] = '<span' . $this->inspectorSectionAttrs('cart', 'show_cart', 'action_icon_bg', 'sticky') . '>'
                . $this->cartTriggerHtml('tb-sfv1-cart tb-nav-header-cart', $cartInner)
                . '</span>';
        }

        $toggle = '<button type="button" class="tb-nav-header-toggle tb-nav-header-icon-link tb-sfv1-burger" aria-label="باز کردن منو" aria-expanded="false" aria-controls="' . $this->escapeAttr($rootId . '-menu-panel') . '">'
            . '<span class="tb-sfv1-hamb" aria-hidden="true"><i></i><i></i><i></i></span></button>';

        return [
            'burger' => $toggle,
            'logo' => $brand,
            'search' => $search,
            'social' => $actionSlots['social'],
            'phone' => $actionSlots['phone'],
            'dark_toggle' => $actionSlots['dark_toggle'],
            'account' => $actionSlots['account'],
            'wishlist' => $actionSlots['wishlist'],
            'cart' => $actionSlots['cart'],
        ];
    }

    /** The 64px pill search with the suggestions popover (revealed on focus by CSS). */
    private function storefrontSearchHtml(array $props, string $rootId): string
    {
        if (!$this->flag($props['show_search'] ?? false)) {
            return '';
        }
        $requestedScope = $props['search_scope'] ?? 'all';
        $scope = in_array($requestedScope, ['all', 'products', 'posts'], true) ? $requestedScope : 'all';
        [$searchAttrs, $hiddenInputs, , $searchParam] = $this->searchForm($scope);

        $placeholder = trim($this->stringify($props['search_placeholder'] ?? ''));
        if ($placeholder === '') {
            $placeholder = 'جستجو...';
        }
        $placeholderAttr = $this->escapeAttr($placeholder);
        $inputId = $rootId . '-search';
        $formId = $rootId . '-search-form';

        $suggestTitle = trim($this->stringify($props['storefront_search_suggestions_title'] ?? ''));
        $suggestItems = is_array($props['storefront_search_suggestions'] ?? null) ? $props['storefront_search_suggestions'] : [];
        $suggestHtml = '';
        foreach ($suggestItems as $suggestion) {
            if (!is_array($suggestion)) {
                continue;
            }
            $label = trim($this->stringify($suggestion['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $url = trim($this->linkValue($suggestion['url'] ?? ''));
            $suggestHtml .= $url !== ''
                ? '<a class="tb-sfv1-suggest-item" href="' . $this->linkHref($url, '#') . '">' . $this->escape($label) . '</a>'
                : '<button type="button" class="tb-sfv1-suggest-item" data-tb-search-fill="' . $this->escapeAttr($label) . '">' . $this->escape($label) . '</button>';
        }

        // ADR-066/ADR-091: the attached panel is the site's real advanced
        // search (live suggestions from `search.suggest` + "all results"),
        // anchored to the header field and exactly as wide as it. The static
        // "popular searches" list is the empty-query state; site-header.js
        // replaces it with live results as the visitor types, reading the
        // endpoint from the form's data-tb-suggest (never a hardcoded path).
        $suggestEndpoint = (string) ($this->siteEndpoints()['suggest'] ?? '');
        $hasLiveSuggest = $suggestEndpoint !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($suggestEndpoint);
        $panel = '';
        if ($suggestTitle !== '' || $suggestHtml !== '' || $hasLiveSuggest) {
            $panel = '<div class="tb-sfv1-suggest" data-tb-sfv1-panel hidden>'
                . '<div class="tb-sfv1-suggest-static" data-tb-sfv1-static>'
                . ($suggestTitle !== '' ? '<strong class="tb-sfv1-suggest-title">' . $this->escape($suggestTitle) . '</strong>' : '')
                . $suggestHtml
                . '</div>'
                . '<div class="tb-sfv1-suggest-live" data-tb-sfv1-live hidden></div>'
                . '<p class="tb-sfv1-suggest-status" data-tb-sfv1-status role="status" aria-live="polite" hidden></p>'
                . '<a class="tb-sfv1-suggest-all" data-tb-sfv1-all href="#" hidden></a>'
                . '</div>';
        }

        return '<div class="tb-sfv1-search-wrap"' . $this->inspectorSectionAttrs('search', 'show_search', 'action_icon_bg', 'search_scope') . '>'
            . '<form id="' . $this->escapeAttr($formId) . '" class="tb-sfv1-search" role="search"' . $searchAttrs . '>'
            . '<label class="tb-nav-header-visually-hidden" for="' . $this->escapeAttr($inputId) . '">' . $placeholderAttr . '</label>'
            . '<input id="' . $this->escapeAttr($inputId) . '" type="search" name="' . $this->escapeAttr($searchParam) . '" class="tb-sfv1-search-input" placeholder="' . $placeholderAttr . '" autocomplete="off" enterkeyhint="search"'
            . ($panel !== '' ? ' aria-controls="' . $this->escapeAttr($formId . '-suggest') . '" aria-expanded="false"' : '')
            . '>'
            . $hiddenInputs
            . '<button type="submit" class="tb-sfv1-search-submit" aria-label="جستجو">' . $this->iconHtml('search') . '</button>'
            . '</form>'
            . ($panel !== '' ? str_replace('data-tb-sfv1-panel', 'id="' . $this->escapeAttr($formId . '-suggest') . '" data-tb-sfv1-panel', $panel) : '')
            . '</div>';
    }

    /** Category button + links + daily pill slots. @return array<string, string> */
    private function storefrontNavSlots(array $props, string $rootId, ?array $megaItem, array $plainItems): array
    {

        $categoryHtml = '';
        if ($megaItem !== null) {
            $megaId = $rootId . '-mega';
            $categoryLabel = trim($this->stringify($props['storefront_category_label'] ?? '')) ?: 'دسته‌بندی کالاها';
            $categoryHtml = '<div class="tb-mega-menu-item tb-mega-mobile-flat tb-sfv1-mega-item">'
                . '<button type="button" class="tb-sfv1-cat tb-mega-menu-trigger" aria-haspopup="true" aria-expanded="false" aria-controls="' . $this->escapeAttr($megaId . '-panel') . '">'
                . '<span class="tb-sfv1-hamb" aria-hidden="true"><i></i><i></i><i></i></span>'
                . '<span class="tb-sfv1-cat-label">' . $this->escape($categoryLabel) . '</span>'
                . '<span class="tb-sfv1-cat-caret" aria-hidden="true">' . $this->iconHtml('chevron-down') . '</span>'
                . '</button>'
                . $this->storefrontMegaPanelHtml($megaItem['mega'], $megaId . '-panel')
                . '</div>';
        }

        $linksHtml = '';
        foreach ($plainItems as $item) {
            $linksHtml .= '<a href="' . $item['url'] . '" class="tb-nav-header-link tb-sfv1-link' . ($item['active'] ? ' is-active' : '') . '"'
                . ($item['active'] ? ' aria-current="page"' : '') . $this->deadLinkMark($item['url']) . '>'
                . $this->storefrontNavLabelHtml($item['label']) . '</a>';
        }

        $dailyHtml = '';
        $dailyText = trim($this->stringify($props['cta_text'] ?? $props['cta_label'] ?? $props['ctaText'] ?? ''));
        if ($dailyText !== '') {
            $dailyUrl = $this->linkHref($props['cta_url'] ?? $props['ctaUrl'] ?? '', '#');
            $dailyIcon = trim($this->stringify($props['cta_icon'] ?? ($props['storefront_daily_icon'] ?? '')));
            $rawCtaGlowColor = trim($this->stringify($props['cta_glow_color'] ?? ''));
            $ctaGlow = $this->flag($props['cta_glow_enabled'] ?? false) || $rawCtaGlowColor !== '';
            $ctaGlowColor = $this->escapeAttr($this->cssColor($rawCtaGlowColor, 'var(--tb-primary, #0870ed)'));
            $ctaGlowClass = $ctaGlow ? ' tb-cta--glow tb-nav-header-glow' : '';
            $ctaGlowStyle = $ctaGlow ? ' style="--tb-nav-header-glow:' . $ctaGlowColor . ';--cta-glow-color:' . $ctaGlowColor . '"' : '';
            $ctaOutlineClass = ($props['cta_style'] ?? 'primary') === 'outline' ? ' tb-nav-header-cta--outline' : '';
            $ctaIconHtml = $dailyIcon !== '' ? '<span class="tb-sfv1-daily-icon" aria-hidden="true">' . $this->iconHtml($dailyIcon) . '</span>' : '';
            $dailyHtml = '<a href="' . $dailyUrl . '" class="tb-sfv1-daily tb-nav-header-cta' . $ctaOutlineClass . $ctaGlowClass . '"' . $ctaGlowStyle . $this->deadLinkMark($dailyUrl)
                . $this->inspectorSectionAttrs('cta', 'cta_text', 'cta_style', 'sticky') . '>'
                . $ctaIconHtml
                . '<span>' . $this->escape($dailyText) . '</span>'
                . '<span class="tb-sfv1-daily-arrow" aria-hidden="true">‹</span></a>';
        }

        $cta2Html = '';
        $cta2Text = trim($this->stringify($props['cta2_text'] ?? $props['secondary_label'] ?? ''));
        if ($cta2Text === '' && filter_var($props['show_login_btn'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $cta2Text = 'ورود';
        }
        if ($cta2Text !== '') {
            $cta2Url = $this->linkHref($props['cta2_url'] ?? $props['secondary_url'] ?? '', '#');
            $cta2StyleClass = ($props['cta2_style'] ?? 'outline') === 'primary' ? 'tb-btn-primary' : 'tb-nav-header-cta--outline';
            $cta2Icon = trim($this->stringify($props['cta2_icon'] ?? ''));
            $cta2Html = '<a href="' . $cta2Url . '" class="tb-btn ' . $cta2StyleClass . ' tb-nav-header-cta tb-nav-header-cta--second tb-sfv1-cta2"' . $this->deadLinkMark($cta2Url)
                . $this->inspectorTargetAttrs('login', 'cta2_style', 'sticky') . '>'
                . ($cta2Icon !== '' ? '<span class="tb-sfv1-daily-icon" aria-hidden="true">' . $this->iconHtml($cta2Icon) . '</span>' : '')
                . '<span>' . $this->escape($cta2Text) . '</span></a>';
        }

        $linksWrap = $linksHtml !== '' ? '<div class="tb-sfv1-links">' . $linksHtml . '</div>' : '';

        return [
            'category' => $categoryHtml,
            'menu' => $linksWrap,
            'cta2' => $cta2Html,
            'cta' => $dailyHtml,
        ];
    }

    /**
     * Resolve row1/row2/row3 element keys from `header_rows` (or `header_order` fallback).
     *
     * @return array{row1: list<string>, row2: list<string>, row3: list<string>, isCustomRow2: bool}
     */
    private function resolveStorefrontRows(array $props): array
    {
        $resolved = class_exists('SaaSPlatform\\ThemeRuntime\\Header\\HeaderLayoutResolver')
            ? \SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver::resolve(
                $props,
                \SaaSPlatform\ThemeRuntime\Header\HeaderLayoutResolver::definitions()['storefront_v1']
            )
            : [
                'rows' => [
                    'row1' => ['topbar_msgs', 'topbar_social'],
                    'row2' => ['logo', 'search', 'cart'],
                    'row3' => ['category', 'menu', 'cta', 'cta2'],
                ],
                'is_custom_row2' => false,
            ];

        return [
            'row1' => $resolved['rows']['row1'] ?? [],
            'row2' => $resolved['rows']['row2'] ?? [],
            'row3' => $resolved['rows']['row3'] ?? [],
            'isCustomRow2' => $resolved['is_custom_row2'],
        ];
    }

    /** Render an ordered list of slot keys, grouping adjacent action-bar items into `.tb-sfv1-actions`. */
    private function renderStorefrontSlotSequence(array $keys, array $slots): string
    {
        $actionKeys = ['social', 'phone', 'account', 'wishlist', 'cart', 'dark_toggle'];
        $out = '';
        $actionBuffer = '';

        $flushActions = static function () use (&$out, &$actionBuffer): void {
            if ($actionBuffer !== '') {
                $out .= '<div class="tb-nav-header-actions tb-sfv1-actions" data-widget-slot="actions">' . $actionBuffer . '</div>';
                $actionBuffer = '';
            }
        };

        foreach ($keys as $key) {
            $html = $slots[$key] ?? '';
            if ($html === '') {
                continue;
            }
            if (in_array($key, $actionKeys, true)) {
                $actionBuffer .= $html;
            } else {
                $flushActions();
                $out .= $html;
            }
        }
        $flushActions();

        return $out;
    }

    /**
     * The mega panel: sale card, the four authored columns, the feature card
     * and the trust/footer strip. Column elements keep the bare
     * `tb-mega-menu-col` class the base mega contract and its tests expect.
     */
    private function storefrontMegaPanelHtml(array $mega, string $panelId): string
    {
        $saleHtml = '';
        $promo = is_array($mega['promo_cards'] ?? null) ? ($mega['promo_cards'][0] ?? null) : null;
        if (is_array($promo) && trim($this->stringify($promo['title'] ?? '')) !== '') {
            $saleUrl = $this->linkHref($promo['url'] ?? '', '#');
            $eyebrow = trim($this->stringify($promo['eyebrow'] ?? ''));
            $title = trim($this->stringify($promo['title']));
            $titleHtml = $this->escape($title);
            if (preg_match('/^(.*?)\s*(٪[\d۰-۹]*)$/u', $title, $m) === 1) {
                $titleHtml = $this->escape(trim($m[1])) . ' <em>' . $this->escape($m[2]) . '</em>';
            }
            $saleIcon = trim($this->stringify($promo['icon'] ?? ''));
            $saleHtml = '<a href="' . $saleUrl . '" class="tb-sfv1-sale"' . $this->deadLinkMark($saleUrl) . '>'
                . ($eyebrow !== '' ? '<small class="tb-sfv1-sale-eyebrow">' . $this->escape($eyebrow) . '</small>' : '')
                . '<strong class="tb-sfv1-sale-title">' . $titleHtml . '</strong>'
                . ($saleIcon !== '' ? '<span class="tb-sfv1-sale-icon" aria-hidden="true">' . $this->iconHtml($saleIcon) . '</span>' : '')
                . '<span class="tb-sfv1-sale-cta">خرید همین حالا <span aria-hidden="true">‹</span></span>'
                . '</a>';
        }

        $columnsHtml = '';
        foreach ((array) ($mega['columns'] ?? []) as $col) {
            if (!is_array($col)) {
                continue;
            }
            $colTitle = trim($this->stringify($col['title'] ?? ''));
            $colLinks = '';
            foreach ((array) ($col['links'] ?? []) as $link) {
                if (!is_array($link)) {
                    continue;
                }
                $linkLabel = trim($this->stringify($link['label'] ?? ''));
                if ($linkLabel === '') {
                    continue;
                }
                $linkUrl = $this->linkHref($link['url'] ?? '', '#');
                $colLinks .= '<a class="tb-sfv1-mega-link" href="' . $linkUrl . '"' . $this->deadLinkMark($linkUrl) . '>'
                    . $this->escape($linkLabel) . ' <span aria-hidden="true">‹</span></a>';
            }
            $showAllLabel = trim($this->stringify($col['show_all_label'] ?? ''));
            $showAllUrl = trim($this->linkValue($col['show_all_url'] ?? ''));
            $showAllHtml = ($showAllLabel !== '' && $showAllUrl !== '')
                ? '<a class="tb-sfv1-mega-all" href="' . $this->linkHref($showAllUrl, '#') . '">' . $this->escape($showAllLabel) . ' <span aria-hidden="true">‹</span></a>'
                : '';
            $colIcon = trim($this->stringify($col['icon'] ?? ''));
            $colIconSvg = trim($this->stringify($col['icon_svg'] ?? ''));
            $colIconHtml = $colIconSvg !== ''
                ? '<span class="tb-sfv1-mega-icon" aria-hidden="true">' . $colIconSvg . '</span>'
                : ($colIcon !== '' ? '<span class="tb-sfv1-mega-icon" aria-hidden="true">' . $this->iconHtml($colIcon) . '</span>' : '');
            $colImage = trim($this->stringify($col['image'] ?? ''));
            $colImageHtml = $colImage !== ''
                ? '<img class="tb-sfv1-mega-img" src="' . $this->escapeAttr($this->escapeUrl($colImage, '')) . '" alt="' . $this->escapeAttr($colTitle) . '" loading="lazy" decoding="async">'
                : '';

            if ($colTitle === '' && $colLinks === '') {
                continue;
            }
            $columnsHtml .= '<div class="tb-mega-menu-col">'
                . ($colTitle !== '' ? '<h3 class="tb-sfv1-mega-title">' . $colIconHtml . $this->escape($colTitle) . '</h3>' : '')
                . '<div class="tb-sfv1-mega-links">' . $colLinks . $showAllHtml . '</div>'
                . $colImageHtml
                . '</div>';
        }

        $featureHtml = '';
        $featureText = trim($this->stringify($mega['banner_text'] ?? ''));
        $featureImage = trim($this->stringify($mega['banner_image'] ?? ''));
        if ($featureText !== '' || $featureImage !== '') {
            $featureUrl = $this->linkHref($mega['banner_url'] ?? '', '#');
            $featureSubtitle = trim($this->stringify($mega['feature_subtitle'] ?? ''));
            $featureCta = trim($this->stringify($mega['banner_cta'] ?? ''));
            $featureHtml = '<a href="' . $featureUrl . '" class="tb-sfv1-feature"' . $this->deadLinkMark($featureUrl) . '>'
                . ($featureText !== '' ? '<span class="tb-sfv1-feature-title">' . $this->escape($featureText) . '</span>' : '')
                . ($featureSubtitle !== '' ? '<strong class="tb-sfv1-feature-sub">' . $this->escape($featureSubtitle) . '</strong>' : '')
                . ($featureImage !== '' ? '<img class="tb-sfv1-feature-img" src="' . $this->escapeAttr($this->escapeUrl($featureImage, '')) . '" alt="' . $this->escapeAttr($featureText) . '" loading="lazy" decoding="async">' : '')
                . ($featureCta !== '' ? '<b class="tb-sfv1-feature-cta">' . $this->escape($featureCta) . ' <span aria-hidden="true">‹</span></b>' : '')
                . '</a>';
        }

        $footerItemsHtml = '';
        foreach ((array) ($mega['footer_items'] ?? []) as $footerItem) {
            if (is_array($footerItem)) {
                $footerLabel = trim($this->stringify($footerItem['label'] ?? ''));
                $footerIcon = trim($this->stringify($footerItem['icon'] ?? 'sparkles'));
                if ($footerLabel === '') {
                    continue;
                }
                $footerItemsHtml .= '<span class="tb-mega-menu-footer-item">'
                    . ($footerIcon !== '' ? '<span aria-hidden="true">' . $this->iconHtml($footerIcon) . '</span> ' : '')
                    . $this->escape($footerLabel) . '</span>';
            } elseif (is_scalar($footerItem) && trim((string) $footerItem) !== '') {
                $footerItemsHtml .= '<span class="tb-mega-menu-footer-item"><span aria-hidden="true">✦</span> ' . $this->escape(trim((string) $footerItem)) . '</span>';
            }
        }
        $demoLabel = trim($this->stringify($mega['footer_demo_label'] ?? ''));
        $demoUrl = trim($this->linkValue($mega['footer_demo_url'] ?? ''));
        $ctaLabel = trim($this->stringify($mega['footer_cta_label'] ?? ''));
        $ctaUrl = trim($this->linkValue($mega['footer_cta_url'] ?? ''));

        $footerHtml = '';
        if ($footerItemsHtml !== '' || ($demoLabel !== '' && $demoUrl !== '') || ($ctaLabel !== '' && $ctaUrl !== '')) {
            $footerHtml = '<div class="tb-mega-menu-footer tb-sfv1-mega-footer">'
                . ($footerItemsHtml !== '' ? '<div class="tb-mega-menu-footer-items">' . $footerItemsHtml . '</div>' : '')
                . (($demoLabel !== '' && $demoUrl !== '') ? '<a class="tb-mega-menu-footer-demo" href="' . $this->linkHref($demoUrl, '#') . '">' . $this->escape($demoLabel) . '</a>' : '')
                . (($ctaLabel !== '' && $ctaUrl !== '') ? '<a class="tb-mega-menu-footer-cta" href="' . $this->linkHref($ctaUrl, '#') . '">' . $this->escape($ctaLabel) . '</a>' : '')
                . '</div>';
        }

        return '<div class="tb-mega-menu-panel tb-sfv1-mega" id="' . $this->escapeAttr($panelId) . '">'
            . '<div class="tb-sfv1-mega-grid">'
            . $saleHtml
            . '<div class="tb-mega-menu-cols">' . $columnsHtml . '</div>'
            . $featureHtml
            . $footerHtml
            . '</div></div>';
    }

    /** The phone drawer: brand head, plain links, the category accordion and the rest. */
    private function storefrontDrawerHtml(array $props, string $rootId, string $menuLabel, ?array $megaItem, array $plainItems): string
    {
        if ($megaItem === null && $plainItems === []) {
            return '';
        }

        $logoText = trim($this->stringify($props['logo_text'] ?? ''));
        $drawerAccent = trim($this->stringify($props['logo_text_accent'] ?? ''));
        $drawerBrandText = $logoText !== '' ? $logoText : 'منو';
        if ($drawerAccent !== '' && $logoText !== '' && !str_contains($logoText, $drawerAccent)) {
            $drawerBrandText = $logoText . ' ' . $drawerAccent;
        }
        $head = '<div class="tb-sfv1-drawer-head">'
            . '<b class="tb-sfv1-drawer-brand">' . $this->escape($drawerBrandText) . '</b>'
            . '<button type="button" class="tb-nav-header-menu-close tb-sfv1-drawer-close" aria-label="بستن منو">' . $this->iconHtml('x') . '</button>'
            . '</div>';

        $linkHtml = static function (array $item): string {
            return '<a href="' . $item['url'] . '" class="tb-nav-header-link tb-sfv1-drawer-link"'
                . ($item['active'] ? ' aria-current="page"' : '') . '>'
                . htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') . '</a>';
        };

        $first = implode('', array_map($linkHtml, array_slice($plainItems, 0, 3)));
        $rest = implode('', array_map($linkHtml, array_slice($plainItems, 3)));

        $accordion = '';
        if ($megaItem !== null) {
            $categoryLabel = trim($this->stringify($props['storefront_category_label'] ?? '')) ?: $megaItem['label'];
            $rows = '';
            foreach ((array) ($megaItem['mega']['columns'] ?? []) as $col) {
                if (!is_array($col)) {
                    continue;
                }
                $colTitle = trim($this->stringify($col['title'] ?? ''));
                if ($colTitle === '') {
                    continue;
                }
                $colUrl = trim($this->linkValue($col['show_all_url'] ?? ''));
                $colHref = $this->linkHref($colUrl !== '' ? $colUrl : '#', '#');
                $colImg = $this->escapeUrl($this->mediaSrc($col['image'] ?? ''), '');
                $colSubLinks = '';
                foreach ((array) ($col['links'] ?? []) as $sub) {
                    if (!is_array($sub)) {
                        continue;
                    }
                    $subLabel = trim($this->stringify($sub['label'] ?? ''));
                    if ($subLabel === '') {
                        continue;
                    }
                    $subUrl = $this->linkHref($sub['url'] ?? '#', '#');
                    $colSubLinks .= '<a class="tb-sfv1-drawer-sublink" href="' . $subUrl . '">' . $this->escape($subLabel) . '</a>';
                }
                $rows .= '<div class="tb-sfv1-drawer-cat">'
                    . '<a class="tb-sfv1-drawer-cat-head" href="' . $colHref . '">'
                    . ($colImg !== '' ? '<img class="tb-sfv1-drawer-cat-img" src="' . $colImg . '" alt="' . $this->escapeAttr($colTitle) . '" loading="lazy">' : '')
                    . '<span class="tb-sfv1-drawer-cat-title">' . $this->escape($colTitle) . '</span>'
                    . '</a>'
                    . ($colSubLinks !== '' ? '<div class="tb-sfv1-drawer-cat-links">' . $colSubLinks . '</div>' : '')
                    . '</div>';
            }
            $drawerCards = '';
            $promo = is_array($megaItem['mega']['promo_cards'] ?? null) ? ($megaItem['mega']['promo_cards'][0] ?? null) : null;
            if (is_array($promo) && trim($this->stringify($promo['title'] ?? '')) !== '') {
                $saleUrl = $this->linkHref($promo['url'] ?? '', '#');
                $eyebrow = trim($this->stringify($promo['eyebrow'] ?? ''));
                $saleTitle = trim($this->stringify($promo['title']));
                $drawerCards .= '<a href="' . $saleUrl . '" class="tb-sfv1-drawer-card tb-sfv1-drawer-sale">'
                    . ($eyebrow !== '' ? '<span class="tb-sfv1-drawer-card-badge">' . $this->escape($eyebrow) . '</span>' : '')
                    . '<strong class="tb-sfv1-drawer-card-title">' . $this->escape($saleTitle) . '</strong>'
                    . '<span class="tb-sfv1-drawer-card-cta">خرید همین حالا ‹</span>'
                    . '</a>';
            }
            $featureTitle = trim($this->stringify($megaItem['mega']['banner_title'] ?? ($megaItem['mega']['banner_text'] ?? '')));
            $featureSub = trim($this->stringify($megaItem['mega']['feature_subtitle'] ?? ''));
            $featureImg = trim($this->stringify($megaItem['mega']['banner_image'] ?? ''));
            if ($featureTitle !== '' || $featureImg !== '') {
                $featUrl = $this->linkHref($megaItem['mega']['banner_url'] ?? '', '#');
                $featCta = trim($this->stringify($megaItem['mega']['banner_cta'] ?? '')) ?: 'مشاهده محصولات';
                $drawerCards .= '<a href="' . $featUrl . '" class="tb-sfv1-drawer-card tb-sfv1-drawer-feature">'
                    . ($featureImg !== '' ? '<img class="tb-sfv1-drawer-feature-img" src="' . $this->escapeAttr($this->escapeUrl($featureImg, '')) . '" alt="' . $this->escapeAttr($featureTitle) . '" loading="lazy" decoding="async">' : '')
                    . ($featureTitle !== '' ? '<span class="tb-sfv1-drawer-card-title">' . $this->escape($featureTitle) . '</span>' : '')
                    . ($featureSub !== '' ? '<small class="tb-sfv1-drawer-card-sub">' . $this->escape($featureSub) . '</small>' : '')
                    . '<span class="tb-sfv1-drawer-card-cta">' . $this->escape($featCta) . ' ‹</span>'
                    . '</a>';
            }

            $accordion = '<details class="tb-sfv1-drawer-acc" open>'
                . '<summary>' . $this->escape($categoryLabel) . '</summary>'
                . '<div class="tb-sfv1-drawer-cats">' . $rows . '</div>'
                . ($drawerCards !== '' ? '<div class="tb-sfv1-drawer-cards">' . $drawerCards . '</div>' : '')
                . '</details>';
        }

        return '<nav class="tb-nav-header-links tb-sfv1-drawer" aria-label="' . $menuLabel . '" data-widget-slot="menu">'
            . '<div id="' . $this->escapeAttr($rootId . '-menu-panel') . '" class="tb-nav-header-menu-panel">'
            . $head . $first . $accordion . $rest
            . '</div></nav>';
    }

    /**
     * Dedicated 41x24 inline SVG delivery scooter for the Persian "ارسال روز" badge.
     */
    private function curvedDeliveryScooterSvg(): string
    {
        return '<svg class="tb-hdr-curved-scooter-svg" xmlns="http://www.w3.org/2000/svg" width="41" height="24" viewBox="0 0 41 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<circle cx="10.5" cy="18.5" r="3.5"/>'
            . '<circle cx="31.5" cy="18.5" r="3.5"/>'
            . '<path d="M14 18.5h14"/>'
            . '<path d="M6 14.5h15.5l3-6.5h4.5l3.5 6.5"/>'
            . '<path d="M24.5 8V4.5h4.5"/>'
            . '<rect x="7.5" y="7" width="9" height="5.5" rx="1.5"/>'
            . '<line x1="2" y1="9" x2="5.5" y2="9"/>'
            . '<line x1="1" y1="12.5" x2="4.5" y2="12.5"/>'
            . '<line x1="2.5" y1="16" x2="5.5" y2="16"/>'
            . '</svg>';
    }

    /**
     * Render the Mobile Bottom Bar for nav_header.
     *
     * @param array<string, mixed> $props
     * @param string $safeId
     * @param array<string, mixed> $resolvedHeader
     * @return string
     */
    private function renderMobileBottomBar(array $props, string $safeId, array $resolvedHeader, ?string $blockId = null): string
    {
        $enable = $this->flag($props['mobile_bottom_bar_enable'] ?? false);
        $isSalimi = in_array(strtolower(trim($this->stringify($props['_preset_slug'] ?? $props['header_skin'] ?? ''))), ['header-salimi-mega','salimi_mega','salimi-mega','header_salimi_mega','salimi'], true);
        if (!$enable && !$isSalimi) {
            return '';
        }

        $rawItems = $props['mobile_bottom_bar_items'] ?? null;
        if (is_string($rawItems) && trim($rawItems) !== '') {
            $decodedItems = json_decode($rawItems, true);
            $rawItems = is_array($decodedItems) ? $decodedItems : [];
        }
        $items = is_array($rawItems) ? array_values($rawItems) : [];
        $validItems = [];
        foreach ($items as $item) {
            if (is_array($item) && trim($this->stringify($item['label'] ?? '')) !== '') {
                $validItems[] = $item;
            }
        }
        $items = $validItems;
        if (empty($items) && $isSalimi) {
            $items = SharedHeaderSchema::defaultMobileBottomBarItems();
        } elseif (empty($items)) {
            return '';
        }

        $rawPosition = $props['mobile_bottom_bar_position'] ?? 'fixed';
        $position = in_array($rawPosition, ['fixed', 'sticky'], true) ? $rawPosition : 'fixed';
        $bg = $this->escapeAttr($this->cssColor($props['mobile_bottom_bar_bg'] ?? null, ''));
        $textColor = $this->escapeAttr($this->cssColor($props['mobile_bottom_bar_text_color'] ?? null, ''));
        $activeColor = $this->escapeAttr($this->cssColor($props['mobile_bottom_bar_active_color'] ?? null, ''));
        $borderColor = $this->escapeAttr($this->cssColor($props['mobile_bottom_bar_border_color'] ?? null, ''));
        $extractNum = static function (mixed $val): ?float {
            if (is_numeric($val)) {
                return (float) $val;
            }
            if (is_array($val) && isset($val['size']) && is_numeric($val['size'])) {
                return (float) $val['size'];
            }
            if (is_string($val) && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*(?:px|rem|em)?\s*$/i', $val, $m)) {
                return (float) $m[1];
            }
            return null;
        };

        $rawBorderWidth = $extractNum($props['mobile_bottom_bar_border_width'] ?? null);
        $borderWidth = $rawBorderWidth !== null ? max(0, min(4, (int) round($rawBorderWidth))) : 1;
        $rawHeight = $extractNum($props['mobile_bottom_bar_height'] ?? null);
        $height = $rawHeight !== null ? max(44, min(80, (int) round($rawHeight))) : 56;
        $rawIconSize = $extractNum($props['mobile_bottom_bar_icon_size'] ?? null);
        $iconSize = $rawIconSize !== null ? max(16, min(32, (int) round($rawIconSize))) : 24;
        $rawLabelSize = $extractNum($props['mobile_bottom_bar_label_size'] ?? null);
        $labelSize = $rawLabelSize !== null ? max(9, min(14, (int) round($rawLabelSize))) : 11;
        $shadow = $this->formatShadowValue($props['mobile_bottom_bar_shadow'] ?? null, '');
        $rawBlur = $extractNum($props['mobile_bottom_bar_blur'] ?? null);
        $blur = $rawBlur !== null ? max(0, min(40, (int) round($rawBlur))) : 0;
        $itemPadding = '';
        $rawItemPadding = $props['mobile_bottom_bar_item_padding'] ?? null;
        if (is_array($rawItemPadding)) {
            $unit = in_array($rawItemPadding['unit'] ?? 'px', ['px', 'rem', 'em'], true) ? $rawItemPadding['unit'] : 'px';
            $topVal = $rawItemPadding['top'] ?? $rawItemPadding['block-start'] ?? null;
            $rightVal = $rawItemPadding['right'] ?? $rawItemPadding['inline-start'] ?? null;
            $bottomVal = $rawItemPadding['bottom'] ?? $rawItemPadding['block-end'] ?? null;
            $leftVal = $rawItemPadding['left'] ?? $rawItemPadding['inline-end'] ?? null;
            $top = is_numeric($topVal) ? (float) $topVal : 4;
            $right = is_numeric($rightVal) ? (float) $rightVal : 8;
            $bottom = is_numeric($bottomVal) ? (float) $bottomVal : 4;
            $left = is_numeric($leftVal) ? (float) $leftVal : 8;
            $itemPadding = $top . $unit . ' ' . $right . $unit . ' ' . $bottom . $unit . ' ' . $left . $unit;
        } elseif (is_string($rawItemPadding) && trim($rawItemPadding) !== '') {
            $itemPadding = $this->escapeAttr(trim($rawItemPadding));
        }
        $safeArea = $this->flag($props['mobile_bottom_bar_safe_area'] ?? true);
        $smart = $this->flag($props['mobile_bottom_bar_smart'] ?? false);
        $zIndex = isset($props['mobile_bottom_bar_z_index']) && is_numeric($props['mobile_bottom_bar_z_index'])
            ? max(100, min(9999, (int) $props['mobile_bottom_bar_z_index']))
            : 1000;

        // Current URL for active state detection
        $currentUrl = trim($this->stringify($this->context['current_url'] ?? ''));

        // Build CSS custom properties for the bottom bar
        $styleVars = [];
        if ($bg !== '') $styleVars[] = '--tb-mbb-bg:' . $bg;
        if ($textColor !== '') $styleVars[] = '--tb-mbb-color:' . $textColor;
        if ($activeColor !== '') $styleVars[] = '--tb-mbb-active-color:' . $activeColor;
        if ($borderColor !== '') $styleVars[] = '--tb-mbb-border-color:' . $borderColor;
        $styleVars[] = '--tb-mbb-border-width:' . $borderWidth . 'px';
        $styleVars[] = '--tb-mbb-height:' . $height . 'px';
        $styleVars[] = '--tb-mbb-icon-size:' . $iconSize . 'px';
        $styleVars[] = '--tb-mbb-label-size:' . $labelSize . 'px';
        if ($shadow !== '') $styleVars[] = '--tb-mbb-shadow:' . $shadow;
        if ($blur > 0) $styleVars[] = '--tb-mbb-blur:' . $blur . 'px';
        if ($itemPadding !== '') $styleVars[] = '--tb-mbb-item-padding:' . $itemPadding;
        $styleVars[] = '--tb-mbb-z-index:' . $zIndex;
        if ($safeArea) $styleVars[] = '--tb-mbb-safe-area:1';

        $styleAttr = $styleVars !== [] ? ' style="' . implode(';', $styleVars) . '"' : '';

        // Position class
        $positionClass = $position === 'sticky' ? ' tb-mbb--sticky' : '';

        // Safe area class
        $safeAreaClass = $safeArea ? ' tb-mbb--safe-area' : '';

        // Smart behavior data attribute
        $smartAttr = $smart ? ' data-tb-mbb-smart="true"' : '';

        $barId = 'tb-' . $safeId . '-mbb';
        $itemsHtml = '';

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = $this->escape(mb_substr(trim($this->stringify($item['label'] ?? '')), 0, 20));
            if ($label === '') {
                continue;
            }

            // Determine URL: page_id takes precedence if page_id_source is 'site_page'
            $pageIdSource = $item['page_id_source'] ?? 'custom';
            $pageId = trim($this->stringify($item['page_id'] ?? ''));
            $url = '#';
            if ($pageIdSource === 'site_page' && $pageId !== '') {
                // In a real implementation, this would resolve to the page URL
                // For now, we use the custom URL field
                $url = $this->linkHref($item['url'] ?? '#', '#');
            } else {
                $url = $this->linkHref($item['url'] ?? '#', '#');
            }

            // Check if this item is active (current page)
            $isActive = $this->isNavUrlActive($url);
            if (!$isActive && $this->isEditorRendering() && $index === 0) {
                $isActive = true;
            }

            // Per-item inactive and active colors
            $itemColor = $this->escapeAttr($this->cssColor($item['icon_color'] ?? null, ''));
            $itemActiveColor = $this->escapeAttr($this->cssColor($item['icon_active_color'] ?? null, ''));
            $itemStyleParts = [];
            if ($itemColor !== '') {
                $itemStyleParts[] = '--tb-mbb-item-color:' . $itemColor;
            }
            if ($itemActiveColor !== '') {
                $itemStyleParts[] = '--tb-mbb-item-active-color:' . $itemActiveColor;
            }
            $itemStyleAttr = $itemStyleParts !== [] ? ' style="' . implode(';', $itemStyleParts) . '"' : '';

            // Icon handling
            $iconName = trim($this->stringify($item['icon'] ?? ''));
            $customIcon = $this->escapeUrl($this->mediaSrc($item['custom_icon'] ?? ''), '');
            $iconActiveName = trim($this->stringify($item['icon_active'] ?? ''));
            $customIconActive = $this->escapeUrl($this->mediaSrc($item['custom_icon_active'] ?? ''), '');

            $iconHtml = '';
            $iconActiveHtml = '';
            if ($customIcon !== '') {
                $iconHtml = '<img src="' . $customIcon . '" alt="" class="tb-mbb-item-icon tb-mbb-item-icon--custom" aria-hidden="true" style="width:var(--tb-mbb-icon-size);height:var(--tb-mbb-icon-size);object-fit:contain;">';
            } elseif ($iconName !== '') {
                $iconHtml = '<span class="tb-mbb-item-icon tb-mbb-item-icon--standard" aria-hidden="true">' . $this->iconHtml($iconName) . '</span>';
            }

            if ($customIconActive !== '') {
                $iconActiveHtml = '<img src="' . $customIconActive . '" alt="" class="tb-mbb-item-icon tb-mbb-item-icon--custom tb-mbb-item-icon--active" aria-hidden="true" style="width:var(--tb-mbb-icon-size);height:var(--tb-mbb-icon-size);object-fit:contain;">';
            } elseif ($iconActiveName !== '') {
                $iconActiveHtml = '<span class="tb-mbb-item-icon tb-mbb-item-icon--standard tb-mbb-item-icon--active" aria-hidden="true">' . $this->iconHtml($iconActiveName) . '</span>';
            }

            // Badge
            $badgeHtml = '';
            $badge = trim($this->stringify($item['badge'] ?? ''));
            if ($badge !== '') {
                $rawBadgeVariant = $item['badge_variant'] ?? 'primary';
                $badgeVariant = in_array($rawBadgeVariant, ['primary', 'accent', 'success', 'warning', 'neutral'], true)
                    ? $rawBadgeVariant
                    : 'primary';
                $badgeHtml = '<span class="tb-mbb-badge tb-mbb-badge--' . $badgeVariant . '">' . $this->escape($badge) . '</span>';
            }

            $activeClass = $isActive ? ' tb-mbb-item--active' : '';
            $ariaCurrent = $isActive ? ' aria-current="page"' : '';

            $itemsHtml .= '<a href="' . $this->escapeAttr($url) . '" class="tb-mbb-item' . $activeClass . '"' . $ariaCurrent . $itemStyleAttr . $this->deadLinkMark($url) . ' data-tb-mbb-index="' . $index . '" data-tb-logical-group="mobile_bottom_bar_items" data-tb-logical-index="' . $index . '" data-tb-target-content="mobile_bottom_bar" data-tb-target-style="mobile_bottom_bar" data-tb-target-advanced="mobile_bottom_bar">'
                . '<span class="tb-mbb-item-icon-wrap">' . $iconHtml . $iconActiveHtml . '</span>'
                . '<span class="tb-mbb-item-label">' . $label . '</span>'
                . $badgeHtml
                . '</a>';
        }

        if ($itemsHtml === '') {
            return '';
        }

        $dataBlockId = $blockId !== null && $blockId !== '' ? $blockId : $safeId;
        $mbbCustomCssStyle = Header\HeaderCustomCss::renderForMobileBottomBar($barId, $props['mobile_bottom_bar_custom_css'] ?? '');

        return '<nav id="' . $this->escapeAttr($barId) . '" class="tb-mobile-bottom-bar' . $positionClass . $safeAreaClass . '"' . $styleAttr . $smartAttr . ' role="navigation" aria-label="نوار دسترسی سریع موبایل" data-tb-block-id="' . $this->escapeAttr($dataBlockId) . '" data-tb-block-type="nav_header_mobile_bottom_bar" data-tb-base-id="base:mobile-bottom-bar" data-tb-asset-id="base:mobile-bottom-bar" data-tb-target-content="mobile_bottom_bar" data-tb-target-style="mobile_bottom_bar" data-tb-target-advanced="mobile_bottom_bar">'
            . $mbbCustomCssStyle
            . '<div class="tb-mobile-bottom-bar-inner">' . $itemsHtml . '</div>'
            . '</nav>';
    }

    /** ADR-084: a header button's optional leading icon. */
    private function headerButtonIcon(mixed $name): string
    {
        $name = trim($this->stringify($name));

        return $name === '' ? '' : '<span class="tb-nav-header-cta-icon" aria-hidden="true">' . $this->iconHtml($name) . '</span>';
    }

    private function formatShadowValue(mixed $value, string $default): string
    {
        if (is_string($value) && trim($value) !== '') {
            return $this->escapeAttr(trim($value));
        }
        if (is_array($value)) {
            try {
                $s = \SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry::normalizeShadow($value);
                if ($s !== null) {
                    return ($s['inset'] ? 'inset ' : '') . "{$s['x']}px {$s['y']}px {$s['blur']}px {$s['spread']}px {$s['color']}";
                }
            } catch (\Throwable) {}
        }
        return $default;
    }

    /**
     * ADR-091: a CSS-ready color carrying the authored opacity, used by the
     * curved header's circle image overlay. Hex and rgb() inputs are converted
     * to rgba(); any other valid CSS color passes through unchanged.
     */
    private function colorWithAlpha(string $color, float $alpha): string
    {
        $color = trim($color);
        if ($color === '') {
            return '';
        }
        $alpha = max(0.0, min(1.0, $alpha));
        $alphaStr = $alpha <= 0 ? '0' : ($alpha >= 1 ? '1' : rtrim(rtrim(number_format($alpha, 3, '.', ''), '0'), '.'));

        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color, $m)) {
            $hex = $m[1];
            if (strlen($hex) === 3) {
                $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
            }
            return 'rgba(' . hexdec(substr($hex, 0, 2)) . ', ' . hexdec(substr($hex, 2, 2)) . ', ' . hexdec(substr($hex, 4, 2)) . ', ' . $alphaStr . ')';
        }
        if (preg_match('/^rgba?\(\s*([0-9.]+)\s*,\s*([0-9.]+)\s*,\s*([0-9.]+)/i', $color, $m)) {
            return 'rgba(' . (int) $m[1] . ', ' . (int) $m[2] . ', ' . (int) $m[3] . ', ' . $alphaStr . ')';
        }
        return $color;
    }

    private function siteHeaderAssets(): string
    {
        if ($this->siteHeaderAssetsEmitted) {
            return '';
        }
        $js = @file_get_contents(ThemeRuntimeServiceProvider::siteHeaderScriptPath());
        if (!is_string($js) || $js === '') {
            throw new \RuntimeException('Theme runtime packaging fault: site-header.js is missing.');
        }
        $this->siteHeaderAssetsEmitted = true;
        return '<script data-tb-block-asset="site_header">' . $js . '</script>';
    }

    /**
     * Phase 1 (ADR-067): a cart icon. With the host's cart endpoints
     * (siteEndpoints()['cart']) it links to the cart page and opens the
     * mini-cart drawer, with a live count badge; without them (the Builder
     * preview) it is the plain `/cart` link it always was.
     */
    protected function cartTriggerHtml(string $class, string $inner, string $extraAttrs = ''): string
    {
        $cart = $this->cartEndpoints();
        if ($cart === null) {
            return "<a href=\"/cart\" class=\"{$class}\"{$extraAttrs} aria-label=\"سبد خرید\">{$inner}</a>";
        }
        $count = $cart['count'];
        $badge = '<span class="tb-cart-badge" data-tb-cart-count' . ($count > 0 ? '' : ' hidden') . '>' . $this->displayNumber($count) . '</span>';
        $activeClass = $count > 0 ? ' is-cart-active' : '';

        return '<a href="' . $this->escapeAttr($cart['page']) . "\" class=\"{$class} tb-cart-trigger{$activeClass}\"{$extraAttrs} data-tb-cart-open"
            . ' data-tb-cart="' . $this->escapeAttr(json_encode(array_diff_key($cart, ['count' => 1]), JSON_UNESCAPED_SLASHES)) . '"'
            . ' aria-haspopup="dialog" aria-label="سبد خرید">' . $inner . $badge . '</a>'
            . $this->cartAssets();
    }

    /** @return array{page:string,mini:string,add:string,remove:string,count:int}|null */
    protected function cartEndpoints(): ?array
    {
        $cart = $this->siteEndpoints()['cart'] ?? null;
        if (!is_array($cart)) {
            return null;
        }
        $out = [];
        foreach (['page', 'mini', 'add', 'remove'] as $key) {
            $url = is_string($cart[$key] ?? null) ? trim($cart[$key]) : '';
            if ($url === '' || !\SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($url)) {
                return null;
            }
            $out[$key] = $url;
        }
        // Phase 3 (ADR-068): optional — without it the drawer has no stepper.
        $update = is_string($cart['update'] ?? null) ? trim($cart['update']) : '';
        if ($update !== '' && \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($update)) {
            $out['update'] = $update;
        }
        $out['count'] = max(0, (int) ($cart['count'] ?? 0));
        return $out;
    }

    /** Phase 1/2 (ADR-067): blocks/cart.js — drawer + add-to-cart — once per render. */
    protected function cartAssets(): string
    {
        if ($this->cartAssetsEmitted) {
            return '';
        }
        $js = @file_get_contents(ThemeRuntimeServiceProvider::cartScriptPath());
        if (!is_string($js) || $js === '') {
            throw new \RuntimeException('Theme runtime packaging fault: cart.js is missing.');
        }
        $this->cartAssetsEmitted = true;
        return '<script data-tb-block-asset="cart">' . $js . '</script>';
    }

    /**
     * Commercial Productization fase-4: a real, usable dark-mode toggle —
     * not just backend token capability. Wires up to the `window.__tbTheme`
     * API the host page's own head-bootstrap script defines (see
     * layouts/canvas-theme.blade.php on customer-site and canvas-preview.
     * blade.php / canvas-live-preview.blade.php on saas-platform) — that
     * script runs synchronously before first paint to prevent a flash of
     * the wrong theme, and is the single source of truth for the current
     * light/dark preference so every toggle instance on the page
     * (this block can appear more than once, e.g. header + a duplicate in
     * a footer) stays in sync via the `tb-theme-change` event.
     */
    private function renderDarkModeToggle(string $parentId, string $instance = 'desktop'): string
    {
        $toggleId = "tb-{$parentId}-theme-toggle-{$instance}";

        $lightSvg = IconLibrary::svg('sun') ?: '';
        $darkSvg = IconLibrary::svg('moon') ?: '';

        // Strictly 2 states: light and dark.
        // In light mode, the button shows moon icon to switch to night.
        // In dark mode, the button shows sun icon to switch to day.
        $icons = json_encode(['light' => $darkSvg, 'dark' => $lightSvg], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);

        return "<button type=\"button\" id=\"{$toggleId}\" class=\"tb-theme-toggle tb-nav-header-icon-link\" aria-label=\"تغییر به حالت شب\"" . $this->inspectorTargetAttrs('dark_toggle', 'action_icon_bg', 'sticky') . ">
            <span class=\"tb-theme-toggle-icon\" aria-hidden=\"true\">" . $darkSvg . "</span>
        </button>
        <script>(function(){
            var KEY = 'tb-theme';
            function resolvePref(p) {
                return p === 'dark' ? 'dark' : 'light';
            }
            function applyTheme(p) {
                var res = resolvePref(p);
                document.documentElement.setAttribute('data-theme', res);
                document.documentElement.setAttribute('data-theme-pref', res);
                if (res === 'dark') {
                    document.documentElement.classList.add('dark', 'tb-dark-mode');
                    if (document.body) document.body.classList.add('dark', 'tb-dark-mode');
                } else {
                    document.documentElement.classList.remove('dark', 'tb-dark-mode');
                    if (document.body) document.body.classList.remove('dark', 'tb-dark-mode');
                }
                try {
                    localStorage.setItem('theme', res);
                    localStorage.setItem(KEY, res);
                } catch(e) {}
            }
            if (!window.__tbTheme) {
                var pref = 'light';
                try {
                    var stored = localStorage.getItem('theme') || localStorage.getItem(KEY);
                    if (stored === 'dark' || stored === 'light') {
                        pref = stored;
                    }
                } catch (e) {}
                applyTheme(pref);
                window.__tbTheme = {
                    get: function () { return pref; },
                    set: function (p) {
                        pref = p === 'dark' ? 'dark' : 'light';
                        applyTheme(pref);
                        document.dispatchEvent(new CustomEvent('tb-theme-change', { detail: { pref: pref, resolved: pref } }));
                    },
                    cycle: function () {
                        this.set(pref === 'dark' ? 'light' : 'dark');
                    }
                };
            }
            window.ThemeColorScheme = window.__tbTheme;

            var btn = document.getElementById('{$toggleId}');
            if (!btn || btn.dataset.tbInit) return;
            btn.dataset.tbInit = '1';
            var ICONS = {$icons};
            var LABELS = {
                light: 'تغییر به حالت شب',
                dark: 'تغییر به حالت روز'
            };
            function render() {
                var p = (window.__tbTheme && window.__tbTheme.get) ? window.__tbTheme.get() : 'light';
                var icon = btn.querySelector('.tb-theme-toggle-icon');
                if (icon) icon.innerHTML = (p === 'dark' ? ICONS.dark : ICONS.light);
                btn.setAttribute('aria-label', p === 'dark' ? LABELS.dark : LABELS.light);
            }
            btn.addEventListener('click', function () {
                if (window.__tbTheme && window.__tbTheme.cycle) window.__tbTheme.cycle();
                render();
            });
            document.addEventListener('tb-theme-change', render);
            render();
        })();</script>";
    }

    /**
     * The site footer used by 23 of the 28 canonical themes. `columns`
     * carries the real link groups every theme authors; `social_links` (a
     * real array of {url, icon, label}) is rendered via the existing
     * renderSocialIcons() — reused, not duplicated. `show_socials` alone,
     * with no social_links array behind it, is a real, honest state some
     * themes are currently in (no social data was ever authored for them)
     * and renders nothing for that section rather than fabricating profile
     * links that do not exist.
     *
     * Step 2 (ADR-082 parity): uses FooterStyleVars for scoped --footer-*
     * CSS variables + dedicated nav-footer.css asset (zero inline styles).
     */
    protected function renderNavFooter(array $props, string $inner, string $id): string
    {
        // Build scoped CSS variables via FooterStyleVars (inline style only)
        $styleAttr = FooterStyleVars::build($props, $id);

        // Include the CSS asset once per document (like headerModernAssets)
        $cssAsset = $this->navFooterAssets();

        $copyright = $this->escape($props['copyright'] ?? '');
        $tagline   = $this->escape($props['tagline'] ?? '');
        $logoText  = $this->escape($props['logo_text'] ?? '');
        $logoSvgRaw = trim($this->stringify($props['logo_svg'] ?? ''));
        $logoSvgHtml = $logoSvgRaw !== '' ? $this->isolateAndSanitizeSvg($logoSvgRaw, $id . '-footer-logo', $logoText !== '' ? $logoText : null) : '';

        $rawColumns = $props['columns'] ?? [];
        $columns    = is_array($rawColumns) ? $rawColumns : [];
        $rawLegal   = $props['links'] ?? [];
        $legalLinks = is_array($rawLegal) ? $rawLegal : [];
        $socialLinks = is_array($props['social_links'] ?? null) ? $props['social_links'] : [];

        // TASK 3/3 Phase 6.5C (BLD-26) — footer half of the Menu <-> Header/
        // Footer convergence (see renderNavHeader()'s nav_source for the
        // header equivalent). When nav_source=menu, this footer's own
        // multi-column `columns` repeater is replaced by the real Menu the
        // host resolved for the 'footer' location ($context['footer_menu_html']),
        // rendered by the SAME partials/site-menu.blade.php the header
        // uses (its 'footer' variant — a flat link list, matching this
        // block's own single .tb-nav-footer-cols column shape for a
        // Menu-driven footer). Default stays 'custom' — zero behavior
        // change for every existing theme/instance.
        if (($props['nav_source'] ?? 'custom') === 'menu') {
            // partials/site-menu.blade.php's 'footer' variant renders plain
            // <a> tags (no <li> wrapper — it is meant to sit inside a flex
            // container, not a list), so this uses a <div>, not the
            // custom-columns branch's <ul>, to stay valid HTML. Both are
            // targeted by the exact same .tb-nav-footer-links CSS
            // (`.tb-nav-footer-links a`, not `li a`).
            $menuHtml = $this->context['footer_menu_html'] ?? '';
            $colHtml = $menuHtml !== '' ? "<div class=\"tb-nav-footer-col\" role=\"region\" aria-label=\"منوی پاورقی\"><div class=\"tb-nav-footer-links\">{$menuHtml}</div></div>" : '';
        } else {
            $colHtml = '';
            $i = 0;
            foreach ($columns as $col) {
                $ctitle = $this->escape(is_array($col) ? ($col['title'] ?? '') : '');
                $clinks = is_array($col) ? ($col['links'] ?? []) : [];
                $clinks = is_array($clinks) ? $clinks : [];

                $linkItems = '';
                foreach ($clinks as $link) {
                    $url   = $this->linkHref(is_array($link) ? ($link['url'] ?? '') : '', '#');
                    $label = $this->escape(is_array($link) ? ($link['label'] ?? '') : (string) $link);
                    if ($label === '') {
                        continue;
                    }
                    $linkItems .= "<li><a href=\"{$url}\">{$label}</a></li>";
                }
                if ($linkItems === '' && $ctitle === '') {
                    continue;
                }
                $colHtml .= "<div class=\"tb-nav-footer-col\" role=\"region\" aria-labelledby=\"{$id}-col-title-{$i}\">"
                    . ($ctitle ? "<h3 id=\"{$id}-col-title-{$i}\" class=\"tb-nav-footer-col-title\">{$ctitle}</h3>" : '')
                    . "<ul class=\"tb-nav-footer-links\">{$linkItems}</ul></div>";
                $i++;
            }
        }

        // Phase 1 (ADR-067): social links as catalog icons (network chosen or
        // recognised from the URL; an unknown one keeps its text label).
        $socialHtml = $socialLinks !== [] ? $this->socialIconsHtml($socialLinks, "{$id}-social", 'social', ($props['social_style'] ?? 'mono') === 'brand') : '';
        $extrasHtml = $this->footerExtrasHtml($props, $id);

        $legalHtml = '';
        foreach ($legalLinks as $link) {
            $url   = $this->linkHref(is_array($link) ? ($link['url'] ?? '') : '', '#');
            $label = $this->escape(is_array($link) ? ($link['label'] ?? '') : (string) $link);
            if ($label === '') {
                continue;
            }
            $legalHtml .= "<a href=\"{$url}\" class=\"tb-nav-footer-legal-link\">{$label}</a>";
        }

        // Section visibility checks
        $showBrand   = filter_var($props['show_brand'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $showColumns = filter_var($props['show_columns'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $showBottom  = filter_var($props['show_bottom'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $showSocial  = filter_var($props['show_social'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $brandHtml = ($showBrand && ($logoSvgHtml !== '' || $logoText || $tagline))
            ? "<div class=\"tb-nav-footer-brand\" data-widget-slot=\"brand\">"
            . ($logoSvgHtml !== '' || $logoText ? "<p class=\"tb-nav-footer-logo\" style=\"display:inline-flex;align-items:center;gap:0.625rem;\">{$logoSvgHtml}" . ($logoText ? "<span>{$logoText}</span>" : '') . "</p>" : '')
            . ($tagline ? "<p class=\"tb-nav-footer-tagline\">{$tagline}</p>" : '')
            . "</div>"
            : '';

        $colsHtml = ($showColumns && $colHtml !== '')
            ? "<nav class=\"tb-nav-footer-cols\" data-widget-slot=\"columns\" aria-label=\"منوی پاورقی\">{$colHtml}</nav>"
            : '';

        $bottomHtml = ($showBottom && ($copyright !== '' || $legalHtml !== '' || ($showSocial && $socialHtml !== '')))
            ? "<div class=\"tb-nav-footer-bottom\" data-widget-slot=\"bottom\">"
            . ($copyright ? "<p class=\"tb-nav-footer-copyright\">{$copyright}</p>" : '')
            . $legalHtml
            . ($showSocial ? $socialHtml : '')
            . "</div>"
            : '';

        // Data attributes for CSS to consume (mirrors header-modern pattern)
        $bgType      = $this->escapeAttr($props['background_type'] ?? 'color');
        $borderTop   = filter_var($props['border_top'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        $boxShadow   = filter_var($props['box_shadow'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        $positionMode = $this->escapeAttr($props['position_mode'] ?? 'static');
        $layoutStackMobile = filter_var($props['layout_stack_mobile'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        $reverseColumnsMobile = filter_var($props['reverse_columns_mobile'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        $hideOnDesktop = filter_var($props['hide_on_desktop'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        $hideOnTablet = filter_var($props['hide_on_tablet'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
        $hideOnMobile = filter_var($props['hide_on_mobile'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';

        // BLD-19 (real axe-core scan): same nested-landmark issue as
        // renderNavHeader() above (landmark-contentinfo-is-top-level /
        // landmark-no-duplicate-contentinfo) — every real consumer already
        // wraps this in its own <footer role="contentinfo">, so the root
        // element here is a plain <div>, not a second nested <footer>.
        $customCssStyle = Header\HeaderCustomCss::render('tb-' . $id, $props['custom_css'] ?? '');
        $rawDir = $props['direction'] ?? '';
        $dir = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : '';
        $dirAttr = $dir !== '' ? ' dir="' . $dir . '"' : '';

        return $customCssStyle . "<div id=\"tb-{$id}\" class=\"tb-nav-footer\" {$styleAttr}{$dirAttr}
            data-bg-type=\"{$bgType}\"
            data-border-top=\"{$borderTop}\"
            data-box-shadow=\"{$boxShadow}\"
            data-position-mode=\"{$positionMode}\"
            data-layout-stack-mobile=\"{$layoutStackMobile}\"
            data-reverse-columns-mobile=\"{$reverseColumnsMobile}\"
            data-hide-on-desktop=\"{$hideOnDesktop}\"
            data-hide-on-tablet=\"{$hideOnTablet}\"
            data-hide-on-mobile=\"{$hideOnMobile}\"
            data-tb-block-id=\"{$id}\"
            data-canvas-block-id=\"{$id}\"
            data-tb-block-type=\"nav_footer\"
            data-tb-base-id=\"base:footer\"
            data-tb-asset-id=\"base:footer\">
            <div class=\"tb-container\">
                {$brandHtml}
                {$colsHtml}
                {$extrasHtml}
                {$bottomHtml}
            </div>
        </div>{$cssAsset}";
    }

    /**
     * Inline the nav-footer CSS asset once per document (like headerModernAssets).
     */
    private function navFooterAssets(): string
    {
        static $emitted = false;
        if ($emitted) {
            return '';
        }
        $emitted = true;

        $css = @file_get_contents(ThemeRuntimeServiceProvider::navFooterStylePath());
        if (!is_string($css) || $css === '') {
            throw new \RuntimeException('Theme runtime packaging fault: nav-footer CSS asset is missing.');
        }

        return '<style data-tb-block-asset="nav_footer">' . $css . '</style>';
    }

    /**
     * The network a social link points at: its `network`, else recognised
     * from the URL. ADR-076: the list lives in Support\SocialNetworks, shared
     * with the registry's `network` options.
     */
    protected function socialNetwork(array $link): ?string
    {
        $chosen = (string) ($link['network'] ?? '');
        if (SocialNetworks::has($chosen)) {
            return $chosen;
        }
        $url = $link['url'] ?? '';
        $url = trim(is_array($url) ? $this->linkValue($url['url'] ?? '') : $this->stringify($url));
        return SocialNetworks::detect($url);
    }

    /**
     * ADR-076: `$slot` names the container's data-widget-slot; `$brand`
     * fills each icon with its network colour (white glyph, AA contrast)
     * instead of following the text colour.
     */
    private function socialIconsHtml(array $links, string $id, string $slot = 'social', bool $brand = false, string $extraClass = '', bool $officialVectors = false): string
    {
        $items = '';
        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }
            $url = $this->linkHref($link['url'] ?? '', '');
            if ($url === '') {
                continue;
            }
            $network = $this->socialNetwork($link);
            $label = trim($this->stringify($link['label'] ?? ''));
            $name = $label !== '' ? $label : ($network !== null ? SocialNetworks::label($network) : '');
            if ($network === null && $name === '') {
                continue;
            }
            $officialSvg = $officialVectors && $network !== null ? SocialNetworks::officialSvgDataUri($network) : '';
            $inner = $officialSvg !== ''
                ? '<img class="tb-social-icon-svg" src="' . $this->escapeAttr($officialSvg) . '" alt="" aria-hidden="true">'
                : ($network !== null ? SocialNetworks::svg($network) : $this->escape($name));
            $external = $network === null || SocialNetworks::opensExternally($network) ? ' target="_blank" rel="noopener noreferrer"' : '';
            $customColor = trim($this->stringify($link['custom_color'] ?? ''));
            $customStyle = '';
            $customClass = '';
            if ($customColor !== '') {
                $safeColor = $this->escapeAttr($customColor);
                $customStyle = " style=\"--tb-social-custom-color: {$safeColor}; background-color: {$safeColor} !important; color: #fff !important;\"";
                $customClass = ' tb-social-icon--custom';
            }
            $items .= "<a href=\"{$url}\" class=\"tb-social-icon" . ($network === null ? ' tb-social-icon--text' : " tb-social-icon--{$network}") . "{$customClass}\"{$customStyle}{$external} aria-label=\"" . $this->escapeAttr($name) . "\" title=\"" . $this->escapeAttr($name) . "\">{$inner}</a>";
        }
        $class = 'tb-social-icons tb-social-icons--svg' . ($brand ? ' tb-social-icons--brand' : '') . ($extraClass !== '' ? ' ' . $extraClass : '');
        return $items === '' ? '' : "<div id=\"tb-{$id}\" class=\"{$class}\" data-widget-slot=\"" . $this->escapeAttr($slot) . "\">{$items}</div>";
    }

    /** store => [catalog icon, prefix, store name] */
    private const APP_STORES = [
        'google_play' => ['play', 'دریافت از', 'گوگل‌پلی'],
        'app_store' => ['smartphone', 'دانلود از', 'اپ‌استور'],
        'bazaar' => ['shopping-bag', 'دریافت از', 'کافه‌بازار'],
        'myket' => ['store', 'دریافت از', 'مایکت'],
        'direct' => ['download', 'دانلود', 'مستقیم اپلیکیشن'],
    ];

    /**
     * Phase 1 (ADR-067): the footer's conversion row — newsletter (the
     * Phase 0.7 endpoint), app badges and trust seals. '' when the footer
     * uses none of them, so existing footers render unchanged.
     */
    private function footerExtrasHtml(array $props, string $id): string
    {
        $newsletter = '';
        if ($this->flag($props['newsletter_enabled'] ?? false)) {
            $title = $this->escape($props['newsletter_title'] ?? 'عضویت در خبرنامه');
            $text = $this->escape($props['newsletter_text'] ?? '');
            $newsletter = '<div class="tb-nav-footer-newsletter">'
                . ($title !== '' ? "<p class=\"tb-nav-footer-newsletter-title\">{$title}</p>" : '')
                . ($text !== '' ? "<p class=\"tb-nav-footer-newsletter-text\">{$text}</p>" : '')
                . $this->newsletterFormHtml(
                    ['placeholder' => $props['newsletter_placeholder'] ?? 'ایمیل یا شماره موبایل'],
                    "{$id}-footer",
                    $this->escapeAttr($props['newsletter_placeholder'] ?? 'ایمیل یا شماره موبایل'),
                    $this->escape($props['newsletter_button'] ?? 'عضویت'),
                    '',
                    null,
                )
                . '</div>';
        }

        $apps = '';
        foreach ((array) ($props['app_links'] ?? []) as $app) {
            $store = is_array($app) ? (string) ($app['store'] ?? '') : '';
            $url = is_array($app) ? $this->linkHref($app['url'] ?? '', '') : '';
            if (!isset(self::APP_STORES[$store]) || $url === '' || $url === '#') {
                continue;
            }
            [$icon, $prefix, $name] = self::APP_STORES[$store];
            $apps .= "<a href=\"{$url}\" class=\"tb-app-badge tb-app-badge--{$store}\" target=\"_blank\" rel=\"noopener noreferrer\">"
                . '<span class="tb-app-badge__icon">' . IconLibrary::svg($icon) . '</span>'
                . "<span class=\"tb-app-badge__text\"><small>{$prefix}</small><strong>{$name}</strong></span></a>";
        }
        $apps = $apps !== '' ? "<div class=\"tb-nav-footer-apps\" aria-label=\"دریافت اپلیکیشن\">{$apps}</div>" : '';
        $seals = $this->trustSealsHtml($props);

        if ($newsletter === '' && $apps === '' && $seals === '') {
            return '';
        }
        return "<div class=\"tb-nav-footer-extras\">{$newsletter}"
            . ($apps !== '' || $seals !== '' ? "<div class=\"tb-nav-footer-badges\">{$apps}{$seals}</div>" : '')
            . '</div>';
    }

    /**
     * Phase 1 (ADR-067): Enamad / Samandehi seals. Only the numeric id and
     * the alphanumeric code are taken from the author (or parsed out of a
     * pasted official snippet); the markup and the two official hosts are
     * ours, so a pasted snippet can never inject script. The seals verify
     * the page's Referer, hence referrerpolicy="origin" and no iframe.
     */
    protected function trustSealsHtml(array $props): string
    {
        $html = '';
        $enamad = $this->sealIds($props['enamad_id'] ?? '', $props['enamad_code'] ?? '', 'Code');
        if ($enamad !== null) {
            [$sid, $code] = $enamad;
            $q = "id={$sid}&amp;Code={$code}";
            $html .= "<a class=\"tb-trust-seal\" href=\"https://trustseal.enamad.ir/?{$q}\" target=\"_blank\" rel=\"noopener\" referrerpolicy=\"origin\">"
                . "<img src=\"https://trustseal.enamad.ir/logo.aspx?{$q}\" alt=\"نماد اعتماد الکترونیکی\" referrerpolicy=\"origin\" loading=\"lazy\" width=\"86\" height=\"94\"></a>";
        }
        $samandehi = $this->sealIds($props['samandehi_id'] ?? '', $props['samandehi_code'] ?? '', 'p');
        if ($samandehi !== null) {
            [$sid, $code] = $samandehi;
            $q = "id={$sid}&amp;p={$code}";
            $html .= "<a class=\"tb-trust-seal\" href=\"https://logo.samandehi.ir/Verify.aspx?{$q}\" target=\"_blank\" rel=\"noopener\" referrerpolicy=\"origin\">"
                . "<img src=\"https://logo.samandehi.ir/logo.aspx?{$q}\" alt=\"نشان ملی ثبت رسانه‌های دیجیتال\" referrerpolicy=\"origin\" loading=\"lazy\" width=\"86\" height=\"94\"></a>";
        }
        return $html !== '' ? "<div class=\"tb-trust-seals\" aria-label=\"نمادهای اعتماد\">{$html}</div>" : '';
    }

    /** [id, code] from plain fields or a pasted official snippet; null when either is missing. */
    private function sealIds(mixed $idField, mixed $codeField, string $codeParam): ?array
    {
        $raw = html_entity_decode($this->stringify($idField), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $code = trim($this->stringify($codeField));
        if (preg_match('~[?&]id=(\d{1,20})~i', $raw, $m)) {
            $id = $m[1];
            if (preg_match('~[?&]' . $codeParam . '=([A-Za-z0-9]{1,64})~i', $raw, $c)) {
                $code = $c[1];
            }
        } else {
            $id = trim(\SaaSPlatform\ThemeRuntime\Support\PersianNumber::latinDigits($raw));
        }
        return preg_match('/^\d{1,20}$/', $id) && preg_match('/^[A-Za-z0-9]{1,64}$/', $code) ? [$id, $code] : null;
    }

    /**
     * A hero variant with a trust signal (rating) and a direct-contact
     * (phone) call to action alongside the standard dual-button pattern —
     * genuinely distinct from hero/hero_split/hero_gradient's schemas, not
     * a rename of any of them. Reuses the already-styled
     * .tb-hero-split-badge/.tb-hero-split-title/.tb-hero-split-sub/
     * .tb-hero-split-actions classes rather than inventing parallel ones.
     */
    protected function renderHeroTrust(array $props, string $inner, string $id): string
    {
        $badge    = $this->escape($props['badge'] ?? '');
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $rating      = $props['rating'] ?? null;
        $ratingLabel = $this->escape($props['rating_label'] ?? '');
        $phone    = $this->escape($props['phone'] ?? '');
        $btn1Text = $this->escape($props['btn_primary_text'] ?? '');
        $btn1Url  = $this->linkHref($props['btn_primary_url'] ?? '#');
        $btn2Text = $this->escape($props['btn_secondary_text'] ?? '');
        $btn2Url  = $this->linkHref($props['btn_secondary_url'] ?? '#');

        $badgeHtml = $badge ? "<span class=\"tb-hero-split-badge\">{$badge}</span>" : '';
        $btn1Html  = $btn1Text ? "<a href=\"{$btn1Url}\" class=\"tb-btn tb-btn-primary\">{$btn1Text}</a>" : '';
        $btn2Html  = $btn2Text ? "<a href=\"{$btn2Url}\" class=\"tb-btn tb-btn-secondary\">{$btn2Text}</a>" : '';

        $ratingHtml = '';
        if ($rating !== null && $rating !== '') {
            $full  = (int) round(max(0, min(5, (float) $rating)));
            $stars = str_repeat('★', $full) . str_repeat('☆', 5 - $full);
            $ratingText = $this->escape((string) $rating) . '/5' . ($ratingLabel ? ' · ' . $ratingLabel : '');
            $ratingHtml = "<div class=\"tb-hero-trust-rating\"><span aria-hidden=\"true\">{$stars}</span><span>{$ratingText}</span></div>";
        }
        $phoneHtml = $phone ? "<a href=\"tel:" . $this->escapeAttr(preg_replace('/[^+0-9]/', '', $props['phone'])) . "\" class=\"tb-hero-trust-phone\">{$phone}</a>" : '';
        $metaHtml  = ($ratingHtml || $phoneHtml) ? "<div class=\"tb-hero-trust-meta\">{$ratingHtml}{$phoneHtml}</div>" : '';

        return "<section id=\"tb-{$id}\" class=\"tb-hero-split-single tb-section\">
            <div class=\"tb-container\">
                <div class=\"tb-hero-trust-inner\">
                    {$badgeHtml}
                    <h1 class=\"tb-hero-split-title\">{$title}</h1>
                    <p class=\"tb-hero-split-sub\">{$subtitle}</p>
                    <div class=\"tb-hero-split-actions\">{$btn1Html}{$btn2Html}</div>
                    {$metaHtml}
                </div>
            </div>
        </section>";
    }

    /**
     * A composite "about us" section (badge + title + description + bullet
     * features + optional mini stats + CTA) — richer than stats_row alone
     * and structurally distinct from it, so it is not merged into that
     * type. Reuses the already-styled .tb-stats-grid/.tb-stat-item classes
     * for the optional stats strip.
     */
    protected function renderAboutSection(array $props, string $inner, string $id): string
    {
        $badge    = $this->escape($props['badge'] ?? '');
        $title    = $this->escape($props['title'] ?? '');
        $description = $this->sanitizeHtml($props['description'] ?? '');
        $btnText  = $this->escape($props['btn_text'] ?? '');
        $btnUrl   = $this->linkHref($props['btn_url'] ?? '#', '#');
        $features = is_array($props['features'] ?? null) ? $props['features'] : [];
        $stats    = is_array($props['stats'] ?? null) ? $props['stats'] : [];

        $badgeHtml = $badge ? "<span class=\"tb-hero-split-badge\">{$badge}</span>" : '';

        $featuresHtml = '';
        foreach ($features as $f) {
            $label = $this->escape(is_array($f) ? ($f['label'] ?? '') : (string) $f);
            if ($label === '') {
                continue;
            }
            $featuresHtml .= "<li class=\"tb-about-feature\"><span aria-hidden=\"true\">" . $this->iconHtml('check') . "</span> {$label}</li>";
        }

        $statsHtml = '';
        foreach ($stats as $s) {
            $val   = $this->escape($this->displayNumber(is_array($s) ? ($s['value'] ?? '') : ''));
            $label = $this->escape(is_array($s) ? ($s['label'] ?? '') : '');
            if ($val === '' && $label === '') {
                continue;
            }
            $statsHtml .= "<div class=\"tb-stat-item\"><span class=\"tb-stat-value\">{$val}</span><span class=\"tb-stat-label\">{$label}</span></div>";
        }

        $btnHtml = $btnText ? "<a href=\"{$btnUrl}\" class=\"tb-btn tb-btn-primary\">{$btnText}</a>" : '';

        return "<section id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container tb-about-section\">
                {$badgeHtml}
                " . ($title ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '') . "
                " . ($description ? "<div class=\"tb-text prose\">{$description}</div>" : '') . "
                " . ($featuresHtml ? "<ul class=\"tb-about-features\">{$featuresHtml}</ul>" : '') . "
                {$btnHtml}
                " . ($statsHtml ? "<div class=\"tb-stats-grid tb-about-stats\">{$statsHtml}</div>" : '') . "
            </div>
        </section>";
    }

    /**
     * A card grid for services (icon + title + description + optional
     * link), structurally distinct from the existing `services_cards`
     * (which authors its list as a single JSON-string textarea field with
     * different field names — text/link/link_text vs description/url
     * here). Deliberately kept as its own type rather than forced into
     * services_cards, per the "never merge semantically different blocks"
     * rule — see ADR-026. Reuses the already-styled .tb-service-card
     * family of classes.
     */
    protected function renderServiceCards(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $columns  = max(2, min(4, (int) ($props['columns'] ?? 3)));
        $rawCards = $props['cards'] ?? [];
        $cards    = is_array($rawCards) ? $rawCards : [];

        $headerHtml = ($title || $subtitle)
            ? "<div class=\"tb-features-section-header\">" . ($title ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '') . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "</div>"
            : '';

        $items = '';
        foreach ($cards as $card) {
            $icon   = $this->iconHtml(is_array($card) ? ($card['icon'] ?? '') : '');
            $ctitle = $this->escape(is_array($card) ? ($card['title'] ?? '') : '');
            $desc   = $this->escape(is_array($card) ? ($card['description'] ?? '') : '');
            $url    = $this->linkHref(is_array($card) ? ($card['url'] ?? '') : '', '');
            if ($ctitle === '' && $desc === '') {
                continue;
            }
            $body = ($icon ? "<div class=\"tb-service-icon\">{$icon}</div>" : '')
                . "<h3 class=\"tb-service-title\">{$ctitle}</h3><p class=\"tb-service-text\">{$desc}</p>";
            $items .= $url !== ''
                ? "<a href=\"{$url}\" class=\"tb-service-card\">{$body}</a>"
                : "<div class=\"tb-service-card\">{$body}</div>";
        }

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">{$headerHtml}
                <div class=\"tb-services-grid tb-grid tb-grid-cols-{$columns} tb-gap-md\">{$items}</div>
            </div>
        </div>";
    }

    /**
     * A card grid for portfolio/case-study entries (category + title +
     * description + link) — a distinct content shape from service_cards
     * (no icon, has a category badge) and from every other registered
     * card-grid type.
     */
    protected function renderProjectCards(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $columns  = max(2, min(4, (int) ($props['columns'] ?? 2)));
        $rawCards = $props['cards'] ?? [];
        $cards    = is_array($rawCards) ? $rawCards : [];

        $headerHtml = ($title || $subtitle)
            ? "<div class=\"tb-features-section-header\">" . ($title ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '') . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "</div>"
            : '';

        $items = '';
        foreach ($cards as $card) {
            $cat      = $this->escape(is_array($card) ? ($card['category'] ?? '') : '');
            $badge    = $this->escape(is_array($card) ? ($card['badge'] ?? '') : '');
            $ctitle   = $this->escape(is_array($card) ? ($card['title'] ?? '') : '');
            $desc     = $this->escape(is_array($card) ? ($card['description'] ?? '') : '');
            $url      = $this->linkHref(is_array($card) ? ($card['url'] ?? '') : '', '');
            $imgSrc   = $this->mediaSrc(is_array($card) ? ($card['image'] ?? '') : '');
            $imgAlt   = $this->escape(is_array($card) ? ($card['image_alt'] ?? '') : '') ?: $ctitle;
            if ($ctitle === '' && $desc === '') {
                continue;
            }
            $mediaHtml = $imgSrc !== ''
                ? "<div class=\"tb-project-card-media\"><img src=\"{$this->escapeUrl($imgSrc, '')}\" alt=\"{$imgAlt}\" loading=\"lazy\" decoding=\"async\"></div>"
                : '';
            $badgesHtml = '';
            if ($cat !== '' || $badge !== '') {
                $badgesHtml = "<div class=\"tb-project-card-meta\">"
                    . ($cat ? "<span class=\"tb-project-card-category\">{$cat}</span>" : '')
                    . ($badge ? "<span class=\"tb-project-card-badge\">{$badge}</span>" : '')
                    . "</div>";
            }
            $body = $mediaHtml . $badgesHtml
                . "<h3 class=\"tb-project-card-title\">{$ctitle}</h3><p class=\"tb-project-card-text\">{$desc}</p>";
            $items .= $url !== ''
                ? "<a href=\"{$url}\" class=\"tb-project-card\">{$body}</a>"
                : "<div class=\"tb-project-card\">{$body}</div>";
        }

        $viewAll = $this->escape($props['view_all_label'] ?? '');
        $viewAllUrl = $this->linkHref($props['view_all_url'] ?? '', '#');
        $footerHtml = $viewAll !== ''
            ? "<div class=\"tb-project-cards-footer\"><a href=\"{$viewAllUrl}\" class=\"tb-btn tb-btn-primary\">{$viewAll}</a></div>"
            : '';

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">{$headerHtml}
                <div class=\"tb-project-cards-grid tb-grid tb-grid-cols-{$columns} tb-gap-md\">{$items}</div>
                {$footerHtml}
            </div>
        </div>";
    }

    /**
     * A simple contact-details display (icon + label + value per item) —
     * distinct from contact_split, which is a two-column form block.
     * Reuses the already-styled .tb-contact-info-item/-icon/-label/-value
     * classes contact_split's own info column already established.
     */
    protected function renderContactInfo(array $props, string $inner, string $id): string
    {
        $title    = $this->escape($props['title'] ?? '');
        $subtitle = $this->escape($props['subtitle'] ?? '');
        $bg       = $this->escapeAttr($this->cssColor($props['background'] ?? null, ''));
        $rawItems = $props['items'] ?? [];
        $items    = is_array($rawItems) ? $rawItems : [];

        $headerHtml = ($title || $subtitle)
            ? "<div class=\"tb-features-section-header\">" . ($title ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '') . ($subtitle ? "<p class=\"tb-features-section-sub\">{$subtitle}</p>" : '') . "</div>"
            : '';

        $itemsHtml = '';
        foreach ($items as $item) {
            $icon  = $this->iconHtml(is_array($item) ? ($item['icon'] ?? '') : '');
            $label = $this->escape(is_array($item) ? ($item['label'] ?? '') : '');
            $value = $this->escape(is_array($item) ? ($item['value'] ?? '') : '');
            if ($label === '' && $value === '') {
                continue;
            }
            $itemsHtml .= "<div class=\"tb-contact-info-item\">"
                . ($icon ? "<span class=\"tb-contact-info-icon\">{$icon}</span>" : '')
                . "<div>" . ($label ? "<p class=\"tb-contact-info-label\">{$label}</p>" : '') . "<p class=\"tb-contact-info-value\">{$value}</p></div></div>";
        }

        $style = $bg !== '' ? " style=\"background:{$bg};\"" : '';

        return "<div id=\"tb-{$id}\" class=\"tb-section\"{$style}>
            <div class=\"tb-container\">{$headerHtml}
                <div class=\"tb-contact-info-grid\">{$itemsHtml}</div>
            </div>
        </div>";
    }

    /**
     * Phase 2e follow-up: the Builder↔Registry↔Renderer contract test
     * (CanonicalBlockRegistryContractTest) proved that "registered in
     * BlockRegistry" and "actually renderable" were not the same guarantee
     * — these 7 types are genuinely authored by the canonical catalog and
     * had no renderer at all (not merely a naming mismatch, unlike
     * nav_menu/social_icons above). Closing them here, honestly: none
     * invents data it doesn't have.
     */

    /**
     * Always authored with empty props — real page-hierarchy context isn't
     * available to a standalone Theme Builder render (this class has no
     * concept of "current page"), so this never fabricates a fake trail. A
     * caller that has real hierarchy can inject it via
     * setContext(['breadcrumb_html' => ...]), mirroring nav_menu's
     * menu_html pattern; without it, only the one link that's always
     * honestly true (the home page) is rendered.
     */
    protected function renderBreadcrumb(array $props, string $inner, string $id): string
    {
        $injected = $this->context['breadcrumb_html'] ?? null;
        if ($injected !== null) {
            return "<nav id=\"tb-{$id}\" class=\"tb-breadcrumb\" aria-label=\"مسیر صفحه\">{$injected}</nav>";
        }
        return "<nav id=\"tb-{$id}\" class=\"tb-breadcrumb\" aria-label=\"مسیر صفحه\"><a href=\"/\">خانه</a></nav>";
    }

    /**
     * Commercial Grade Global Scroll-to-Top Widget
     */
    public function renderScrollToTop(array $props, string $inner = '', string $id = ''): string
    {
        $id = $id !== '' ? $id : Str::random(8);
        $iconType = $props['icon_type'] ?? 'svg';
        $iconName = $props['icon'] ?? 'chevron-up';
        $customIconClass = trim($this->stringify($props['custom_icon_class'] ?? ''));
        $customIconImage = trim($this->stringify($props['custom_icon_image'] ?? ''));

        $showLabel = (bool) ($props['show_label'] ?? false);
        $label = trim($this->stringify($props['label'] ?? 'برو بالا'));
        $orientation = ($props['orientation'] ?? 'horizontal') === 'vertical' ? 'vertical' : 'horizontal';

        $position = ($props['position'] ?? 'bottom-right') === 'bottom-left' ? 'bottom-left' : 'bottom-right';
        $offsetX = is_numeric($props['offset_x'] ?? null) ? (int) $props['offset_x'] : 24;
        $offsetY = is_numeric($props['offset_y'] ?? null) ? (int) $props['offset_y'] : 24;
        $rawSize = $props['size'] ?? 'md';
        $size = in_array($rawSize, ['sm', 'md', 'lg'], true) ? $rawSize : 'md';
        $borderRadius = is_numeric($props['border_radius'] ?? null) ? (int) $props['border_radius'] : 9999;
        $scrollThreshold = is_numeric($props['scroll_threshold'] ?? null) ? (int) $props['scroll_threshold'] : 300;
        $zIndex = is_numeric($props['z_index'] ?? null) ? (int) $props['z_index'] : 999;

        $bgColor = $this->cssColor($props['bg_color'] ?? null, 'var(--tb-primary, #2563eb)');
        $textColor = $this->cssColor($props['text_color'] ?? null, '#ffffff');
        $hoverBgColor = $this->cssColor($props['hover_bg_color'] ?? null, '#1d4ed8');
        $hoverTextColor = $this->cssColor($props['hover_text_color'] ?? null, '#ffffff');
        $glowColor = $this->cssColor($props['glow_color'] ?? null, 'rgba(37, 99, 235, 0.45)');

        $glowEffect = (bool) ($props['glow_effect'] ?? true);
        $hoverLift = (bool) ($props['hover_lift'] ?? true);

        // Icon resolution
        $iconHtml = '';
        if ($iconType === 'image' && $customIconImage !== '') {
            $iconHtml = '<img src="' . $this->escapeAttr($customIconImage) . '" alt="" class="tb-stt-custom-img" loading="lazy" decoding="async">';
        } elseif ($iconType === 'custom_class' && $customIconClass !== '') {
            $iconHtml = '<i class="' . $this->escapeAttr($customIconClass) . ' tb-stt-custom-icon" aria-hidden="true"></i>';
        } else {
            $svgIcon = $iconName !== '' ? $iconName : 'chevron-up';
            $iconHtml = $this->iconHtml($svgIcon);
            if ($iconHtml === '') {
                $iconHtml = $this->iconHtml('chevron-up');
            }
        }

        $labelHtml = '';
        if ($showLabel && $label !== '') {
            $labelHtml = '<span class="tb-stt-label">' . $this->escape($label) . '</span>';
        }

        $glowClass = $glowEffect ? ' tb-scroll-to-top--glow' : '';
        $liftClass = $hoverLift ? ' tb-scroll-to-top--lift' : '';
        $ariaLabel = $showLabel && $label !== '' ? $label : 'بازگشت به بالای صفحه';

        $inlineVars = [
            '--tb-stt-bg:' . $bgColor,
            '--tb-stt-color:' . $textColor,
            '--tb-stt-hover-bg:' . $hoverBgColor,
            '--tb-stt-hover-color:' . $hoverTextColor,
            '--tb-stt-glow:' . $glowColor,
            '--tb-stt-offset-x:' . $offsetX . 'px',
            '--tb-stt-offset-y:' . $offsetY . 'px',
            '--tb-stt-radius:' . $borderRadius . 'px',
            '--tb-stt-z:' . $zIndex,
        ];
        $styleAttr = implode(';', $inlineVars);

        $isEditor = $this->isEditorRendering();
        $editorClass = $isEditor ? ' is-editor-mode' : '';

        $btnId = 'tb-stt-btn-' . $id;

        $html = '<div class="tb-scroll-to-top-wrap" id="tb-' . $this->escapeAttr($id) . '" data-tb-scroll-to-top-wrap>'
            . '<button type="button"'
            . ' id="' . $this->escapeAttr($btnId) . '"'
            . ' class="tb-scroll-to-top tb-scroll-to-top--' . $this->escapeAttr($size)
            . ' tb-scroll-to-top--' . $this->escapeAttr($position)
            . ' tb-scroll-to-top--' . $this->escapeAttr($orientation)
            . $glowClass . $liftClass . $editorClass . '"'
            . ' aria-label="' . $this->escapeAttr($ariaLabel) . '"'
            . ' data-tb-threshold="' . $scrollThreshold . '"'
            . ' data-tb-position="' . $this->escapeAttr($position) . '"'
            . ' style="' . $this->escapeAttr($styleAttr) . '">'
            . '<span class="tb-stt-icon-wrap" aria-hidden="true">' . $iconHtml . '</span>'
            . $labelHtml
            . '</button>'
            . '</div>'
            . $this->scrollToTopAssets();

        return $html;
    }

    private function scrollToTopAssets(): string
    {
        if ($this->scrollToTopAssetsEmitted) {
            return '';
        }
        $path = ThemeRuntimeServiceProvider::scrollToTopScriptPath();
        $js = @file_get_contents($path);
        if (!is_string($js) || $js === '') {
            return '';
        }
        $this->scrollToTopAssetsEmitted = true;
        return '<script data-tb-block-asset="scroll_to_top">' . $js . '</script>';
    }

    /**
     * A real, statically-authored FAQ list (question/answer pairs) — a
     * simpler, top-level counterpart to the generic `accordion` container
     * (which holds arbitrary nested blocks, not just Q/A text). Uses the
     * native <details>/<summary> disclosure widget for a real accessible
     * expand/collapse with zero JavaScript, matching renderAccordion()'s
     * own approach.
     *
     * Phase 3 (ADR-068): the commercial accordion, and the one FAQ renderer
     * on both hosts (customer-site's override is merged here):
     *  - `exclusive` names every <details> alike, so opening one closes the
     *    rest (native exclusive accordion; older browsers simply allow
     *    several open); `open_first` opens the first answer;
     *  - answers keep their line breaks; an answer with markup goes through
     *    the shared rich-HTML sanitizer;
     *  - `title`/`content` are read as aliases of `question`/`answer`;
     *  - no questions → the editing hint, not an empty box.
     * FAQPage JSON-LD is page-level and host-owned (customer-site
     * CanvasStructuredData reads these same items), so a page with several
     * FAQ blocks still publishes exactly one FAQPage.
     */
    protected function renderFaq(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? '');
        $titleHtml = $title !== '' ? "<h2 class=\"tb-features-section-title\">{$title}</h2>" : '';
        $rawItems = $props['items'] ?? [];
        $items = is_array($rawItems) ? $rawItems : (json_decode((string) $rawItems, true) ?? []);
        $items = is_array($items) ? $items : [];
        $exclusive = $this->flag($props['exclusive'] ?? false);
        $openFirst = $this->flag($props['open_first'] ?? false);

        $itemsHtml = '';
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $q = $this->escape($item['question'] ?? $item['title'] ?? '');
            if ($q === '') {
                continue;
            }
            $a = $this->faqAnswerHtml($this->stringify($item['answer'] ?? $item['content'] ?? ''));
            $attrs = ($exclusive ? " name=\"tb-faq-{$id}\"" : '') . ($openFirst && $itemsHtml === '' ? ' open' : '');
            $itemsHtml .= "<details class=\"tb-faq-item\"{$attrs}><summary class=\"tb-faq-question\"><span class=\"tb-faq-question-text\">{$q}</span>"
                . '<span class="tb-faq-chevron" aria-hidden="true">' . $this->iconHtml('chevron-down') . '</span></summary>'
                . "<div class=\"tb-faq-answer\">{$a}</div></details>";
        }

        $body = $itemsHtml !== ''
            ? "<div class=\"tb-faq-list\">{$itemsHtml}</div>"
            : '<p class="tb-text tb-faq-empty">سوالات متداول از پنل مدیریت قابل ویرایش است.</p>';

        return "<div id=\"tb-{$id}\" class=\"tb-section tb-faq\">
            <div class=\"tb-container\">
                {$titleHtml}
                {$body}
            </div>
        </div>";
    }

    /** An FAQ answer: plain text keeps its line breaks; markup is sanitized. */
    private function faqAnswerHtml(string $answer): string
    {
        $answer = trim($answer);
        if ($answer === '') {
            return '';
        }
        return preg_match('/<[a-z][^>]*>/i', $answer) === 1
            ? $this->sanitizeHtml($answer)
            : nl2br($this->escape($answer), false);
    }

    protected function renderSearchBar(array $props, string $inner, string $id): string
    {
        $placeholder = $props['placeholder'] ?? 'جستجو...';
        $fieldId = "tb-{$id}-search";
        // Phase 0.7 (ADR-066): a real GET search (host routes, scope →
        // products/posts) upgraded to the search dialog on live pages.
        $scope = $props['scope'] ?? 'all';
        $scope = in_array($scope, ['all', 'products', 'posts'], true) ? $scope : 'all';
        [$attrs, $hidden, $assets, $param] = $this->searchForm($scope);
        return "<form id=\"tb-{$id}\" class=\"tb-search-bar-wrap\" role=\"search\"{$attrs}>"
            . $this->visuallyHiddenLabel($fieldId, $placeholder)
            . '<span class="tb-search-bar-icon" aria-hidden="true">' . $this->iconHtml('search') . '</span>'
            . "<input id=\"{$fieldId}\" type=\"search\" name=\"" . $this->escapeAttr($param) . "\" class=\"tb-search-bar-input\" placeholder=\"" . $this->escapeAttr($placeholder) . "\" autocomplete=\"off\" enterkeyhint=\"search\">"
            . $hidden
            . '<button type="submit" class="tb-search-bar-btn">جستجو</button>'
            . "</form>" . $assets;
    }

    /**
     * Same real-world purpose as newsletter_form (collect an email/phone
     * for a mailing list) authored under a different type name by a later
     * theme generation — delegates rather than duplicating the markup.
     */
    protected function renderEmailCapture(array $props, string $inner, string $id): string
    {
        return $this->renderNewsletterForm($props, $inner, $id);
    }

    /**
     * A single labeled statistic (value + suffix + label) — the
     * one-at-a-time counterpart to stats_row's own internal item markup,
     * meant to be placed individually inside a grid/columns layout by the
     * author rather than supplied as one aggregate list.
     */
    protected function renderCounter(array $props, string $inner, string $id): string
    {
        $value  = $this->escape((string) ($props['value'] ?? ''));
        $shown  = $this->escape($this->displayNumber($props['value'] ?? ''));
        $suffix = $this->escape($this->displayNumber($props['suffix'] ?? ''));
        $label  = $this->escape($props['label'] ?? '');

        return "<div id=\"tb-{$id}\" class=\"tb-stat-item\">
            <span class=\"tb-stat-value\" data-count=\"{$value}\">{$shown}<span class=\"tb-stat-suffix\">{$suffix}</span></span>
            <span class=\"tb-stat-label\">{$label}</span>
        </div>";
    }

    public function renderAuthCanvas(array $props, string $inner, string $id): string
    {
        return $this->buildAuthCanvasHtml($props, $id);
    }

    protected function renderLoginRegister(array $props, string $inner, string $id): string
    {
        // If this is configured as the universal auth canvas builder:
        if (isset($props['auth_mode']) || isset($props['layout_type']) || isset($props['brand_name']) || isset($props['login_title'])) {
            return $this->buildAuthCanvasHtml($props, $id);
        }

        // Legacy header login/register link buttons fallback
        $loginText    = $this->escape($props['login_text'] ?? 'ورود');
        $registerText = $this->escape($props['register_text'] ?? 'ثبت‌نام');
        $loginUrl     = $this->escapeUrl(is_string($props['login_url'] ?? null) ? $props['login_url'] : '/login', '/login');
        $registerUrl  = $this->escapeUrl(is_string($props['register_url'] ?? null) ? $props['register_url'] : '/register', '/register');

        return "<div id=\"tb-{$id}\" class=\"tb-login-register\">
            <a href=\"{$loginUrl}\" class=\"tb-nav-header-icon-link\">{$loginText}</a>
            <a href=\"{$registerUrl}\" class=\"tb-btn tb-btn-secondary\">{$registerText}</a>
        </div>";
    }

    protected function buildAuthCanvasHtml(array $props, string $id): string
    {
        // Block-unique field ids, so every label is tied to its input (screen
        // readers, the commercial accessibility gate).
        $fid = 'tb-auth-' . preg_replace('/[^A-Za-z0-9_-]/', '', $id) . '-';
        $safeId = preg_replace('/[^A-Za-z0-9_-]/', '-', $id) ?: 'auth';
        $rootId = 'tb-' . $safeId;

        $authMode = in_array($props['auth_mode'] ?? 'dual', ['dual', 'login_only', 'register_only'], true)
            ? ($props['auth_mode'] ?? 'dual')
            : 'dual';

        $layoutType = in_array($props['layout_type'] ?? 'split', ['split', 'centered', 'minimal'], true)
            ? ($props['layout_type'] ?? 'split')
            : 'split';

        $splitReverse = $this->flag($props['split_reverse'] ?? false);
        $cardMaxW = max(320, min(700, is_numeric($props['card_max_width'] ?? null) ? (int) $props['card_max_width'] : 440));

        // Brand
        $brandLogo = $this->escapeUrl($this->mediaSrc($props['brand_logo'] ?? ''), '');
        $brandName = $this->escape($props['brand_name'] ?? '');
        $brandTagline = $this->escape($props['brand_tagline'] ?? '');
        $brandUrl = $this->linkHref($props['brand_url'] ?? '/', '/');

        // Form texts
        $loginTitle = $this->escape($props['login_title'] ?? 'ورود به حساب کاربری');
        $loginSubtitle = $this->escape($props['login_subtitle'] ?? 'برای دسترسی به پنل کاربری، اطلاعات خود را وارد کنید.');
        $loginBtnText = $this->escape($props['login_btn_text'] ?? 'ورود به حساب');

        $registerTitle = $this->escape($props['register_title'] ?? 'ایجاد حساب کاربری جدید');
        $registerSubtitle = $this->escape($props['register_subtitle'] ?? 'عضویت سریع و امن در کمتر از یک دقیقه.');
        $registerBtnText = $this->escape($props['register_btn_text'] ?? 'ثبت‌نام در سامانه');

        $showRemember = $this->flag($props['show_remember_me'] ?? true);
        $showForgot = $this->flag($props['show_forgot_password'] ?? true);
        $forgotUrl = $this->linkHref($props['forgot_password_url'] ?? '/forgot-password', '/forgot-password');

        $showTerms = $this->flag($props['show_terms'] ?? true);
        $termsText = $this->escape($props['terms_text'] ?? 'با ثبت‌نام در سایت، شرایط و قوانین را می‌پذیرم.');
        $termsUrl = $this->linkHref($props['terms_url'] ?? '/terms', '/terms');

        $loginUrl = $this->linkHref($props['login_url'] ?? '/login', '/login');
        $registerUrl = $this->linkHref($props['register_url'] ?? '/register', '/register');

        // Hero
        $showHero = $layoutType === 'split' && $this->flag($props['show_hero'] ?? true);
        $heroTitle = $this->escape($props['hero_title'] ?? 'به حساب کاربری خود خوش آمدید');
        $heroSubtitle = $this->escape($props['hero_subtitle'] ?? 'دسترسی امن به سفارش‌ها، دوره‌ها و پشتیبانی، همه در یک حساب.');
        $heroIcon = trim($this->stringify($props['hero_icon'] ?? 'user'));
        $heroImage = $this->escapeUrl($this->mediaSrc($props['hero_image'] ?? ''), '');

        // CSRF & Alerts
        $csrf = function_exists('csrf_token') ? csrf_token() : ($this->context['csrf_token'] ?? '');
        $csrfInput = $csrf !== '' ? '<input type="hidden" name="_token" value="' . $this->escapeAttr($csrf) . '">' : '';
        $errorsBag = $this->context['errors'] ?? (function_exists('session') ? session('errors') : null);
        $alertHtml = '';
        if ($errorsBag && is_object($errorsBag) && method_exists($errorsBag, 'any') && $errorsBag->any()) {
            $alertHtml = '<div class="alert alert-danger" style="margin-bottom:1.25rem;padding:0.75rem 1rem;background:rgba(220,38,38,0.15);border:1px solid rgba(220,38,38,0.35);border-radius:0.75rem;color:#fca5a5;font-size:0.875rem;line-height:1.5;">' . htmlspecialchars($errorsBag->first(), ENT_QUOTES, 'UTF-8') . '</div>';
        }
        if (function_exists('session')) {
            if (session('success')) {
                $alertHtml .= '<div class="alert alert-success" style="margin-bottom:1.25rem;padding:0.75rem 1rem;background:rgba(22,163,74,0.15);border:1px solid rgba(74,222,128,0.35);border-radius:0.75rem;color:#86efac;font-size:0.875rem;line-height:1.5;">' . htmlspecialchars(session('success'), ENT_QUOTES, 'UTF-8') . '</div>';
            }
            if (session('error')) {
                $alertHtml .= '<div class="alert alert-danger" style="margin-bottom:1.25rem;padding:0.75rem 1rem;background:rgba(220,38,38,0.15);border:1px solid rgba(220,38,38,0.35);border-radius:0.75rem;color:#fca5a5;font-size:0.875rem;line-height:1.5;">' . htmlspecialchars(session('error'), ENT_QUOTES, 'UTF-8') . '</div>';
            }
        }

        // Styling vars
        $pageBgColor = $this->escapeAttr($this->cssColor($props['page_bg_color'] ?? '#0B0B0B', '#0B0B0B'));
        $pageBgImage = $this->escapeUrl($this->mediaSrc($props['page_bg_image'] ?? ''), '');
        $pageOverlay = $this->escapeAttr($this->cssColor($props['page_overlay_color'] ?? 'rgba(11, 11, 11, 0.85)', 'rgba(11, 11, 11, 0.85)'));

        $cardBg = $this->escapeAttr($this->cssColor($props['card_bg_color'] ?? '#1E1E1E', '#1E1E1E'));
        $cardBorder = $this->escapeAttr($this->cssColor($props['card_border_color'] ?? '#2A2A2A', '#2A2A2A'));
        $cardRadius = max(0, min(48, is_numeric($props['card_border_radius'] ?? null) ? (int) $props['card_border_radius'] : 20));
        $cardPadding = max(12, min(64, is_numeric($props['card_padding'] ?? null) ? (int) $props['card_padding'] : 32));

        $inputBg = $this->escapeAttr($this->cssColor($props['input_bg_color'] ?? '#12121F', '#12121F'));
        $inputBorder = $this->escapeAttr($this->cssColor($props['input_border_color'] ?? '#2A2A2A', '#2A2A2A'));
        $inputText = $this->escapeAttr($this->cssColor($props['input_text_color'] ?? '#ffffff', '#ffffff'));
        $inputRadius = max(0, min(30, is_numeric($props['input_radius'] ?? null) ? (int) $props['input_radius'] : 12));

        $btnBg = $this->escapeAttr($this->cssColor($props['btn_bg_color'] ?? '#FF7900', '#FF7900'));
        $btnText = $this->escapeAttr($this->cssColor($props['btn_text_color'] ?? '#ffffff', '#ffffff'));
        $btnRadius = max(0, min(30, is_numeric($props['btn_radius'] ?? null) ? (int) $props['btn_radius'] : 12));

        $textColor = $this->escapeAttr($this->cssColor($props['text_color'] ?? '#F5F5F5', '#F5F5F5'));
        $textMuted = $this->escapeAttr($this->cssColor($props['text_muted_color'] ?? '#A3A3A3', '#A3A3A3'));

        $heroBg = $this->escapeAttr($this->cssColor($props['hero_bg_color'] ?? '#12121F', '#12121F'));
        $heroText = $this->escapeAttr($this->cssColor($props['hero_text_color'] ?? '#ffffff', '#ffffff'));
        $heroAccent = $this->escapeAttr($this->cssColor($props['hero_accent_color'] ?? '#FF7900', '#FF7900'));

        $styleVars = "--tb-auth-page-bg:{$pageBgColor};"
            . "--tb-auth-overlay:{$pageOverlay};"
            . "--tb-auth-card-bg:{$cardBg};"
            . "--tb-auth-card-border:{$cardBorder};"
            . "--tb-auth-card-radius:{$cardRadius}px;"
            . "--tb-auth-card-padding:{$cardPadding}px;"
            . "--tb-auth-card-max-w:{$cardMaxW}px;"
            . "--tb-auth-input-bg:{$inputBg};"
            . "--tb-auth-input-border:{$inputBorder};"
            . "--tb-auth-input-text:{$inputText};"
            . "--tb-auth-input-radius:{$inputRadius}px;"
            . "--tb-auth-btn-bg:{$btnBg};"
            . "--tb-auth-btn-text:{$btnText};"
            . "--tb-auth-btn-radius:{$btnRadius}px;"
            . "--tb-auth-text:{$textColor};"
            . "--tb-auth-text-muted:{$textMuted};"
            . "--tb-auth-hero-bg:{$heroBg};"
            . "--tb-auth-hero-text:{$heroText};"
            . "--tb-auth-hero-accent:{$heroAccent};";

        $pageBgStyle = $pageBgImage !== '' ? "background-image:url('{$pageBgImage}');background-size:cover;background-position:center;" : '';

        // Brand Lockup HTML
        $brandHtml = '<a href="' . $brandUrl . '" class="tb-auth-brand">';
        if ($brandLogo !== '') {
            $brandHtml .= '<img src="' . $brandLogo . '" alt="' . $brandName . '" class="tb-auth-brand-logo">';
        }
        $brandHtml .= '<span class="tb-auth-brand-name">' . $brandName . '</span>';
        if ($brandTagline !== '') {
            $brandHtml .= '<span class="tb-auth-brand-tagline">' . $brandTagline . '</span>';
        }
        $brandHtml .= '</a>';

        // Dual tabs switcher
        $tabsHtml = '';
        if ($authMode === 'dual') {
            $tabsHtml = '<div class="tb-auth-tabs" role="tablist">'
                . '<button type="button" class="tb-auth-tab is-active" data-tb-auth-target="login" role="tab" aria-selected="true">ورود به حساب</button>'
                . '<button type="button" class="tb-auth-tab" data-tb-auth-target="register" role="tab" aria-selected="false">ثبت‌نام جدید</button>'
                . '</div>';
        }

        // Login Form
        $loginStyle = ($authMode === 'register_only') ? 'display:none;' : '';
        $loginFormHtml = '<div class="tb-auth-pane tb-auth-pane-login" data-tb-auth-pane="login" style="' . $loginStyle . '">'
            . '<div class="tb-auth-pane-head">'
            . '<h2 class="tb-auth-title">' . $loginTitle . '</h2>'
            . ($loginSubtitle !== '' ? '<p class="tb-auth-lead">' . $loginSubtitle . '</p>' : '')
            . '</div>'
            . $alertHtml
            . '<form action="' . $loginUrl . '" method="POST" class="tb-auth-form">'
            . $csrfInput
            . '<div class="tb-auth-field">'
            . '<label class="tb-auth-label" for="' . $fid . 'login-mobile">شماره همراه</label>'
            . '<input id="' . $fid . 'login-mobile" type="text" name="mobile" required class="tb-auth-input" placeholder="مثال: ۰۹۱۲۳۴۵۶۷۸۹" dir="ltr" autocomplete="tel">'
            . '</div>'
            . '<div class="tb-auth-field">'
            . '<label class="tb-auth-label" for="' . $fid . 'login-password">رمز عبور</label>'
            . '<input id="' . $fid . 'login-password" type="password" name="password" required class="tb-auth-input" placeholder="رمز عبور خود را وارد کنید" dir="ltr" autocomplete="current-password">'
            . '</div>'
            . '<div class="tb-auth-options">'
            . ($showRemember ? '<label class="tb-auth-checkbox" for="' . $fid . 'login-remember"><input id="' . $fid . 'login-remember" type="checkbox" name="remember" value="1"><span>مرا به خاطر بسپار</span></label>' : '<span></span>')
            . ($showForgot ? '<a href="' . $forgotUrl . '" class="tb-auth-link">فراموشی رمز عبور؟</a>' : '')
            . '</div>'
            . '<button type="submit" class="tb-auth-btn">' . $this->iconHtml('log-in') . '<span>' . $loginBtnText . '</span></button>'
            . '</form>'
            . ($authMode === 'login_only' ? '<div class="tb-auth-footer-text">حساب کاربری ندارید؟ <a href="' . $registerUrl . '" class="tb-auth-link">ثبت‌نام کنید</a></div>' : '')
            . '</div>';

        // Register Form
        $registerStyle = ($authMode === 'login_only' || $authMode === 'dual') ? 'display:none;' : '';
        $registerFormHtml = '<div class="tb-auth-pane tb-auth-pane-register" data-tb-auth-pane="register" style="' . $registerStyle . '">'
            . '<div class="tb-auth-pane-head">'
            . '<h2 class="tb-auth-title">' . $registerTitle . '</h2>'
            . ($registerSubtitle !== '' ? '<p class="tb-auth-lead">' . $registerSubtitle . '</p>' : '')
            . '</div>'
            . $alertHtml
            . '<form action="' . $registerUrl . '" method="POST" class="tb-auth-form">'
            . $csrfInput
            . '<div class="tb-auth-field">'
            . '<label class="tb-auth-label" for="' . $fid . 'register-name">نام و نام خانوادگی</label>'
            . '<input id="' . $fid . 'register-name" type="text" name="name" required class="tb-auth-input" placeholder="نام خود را وارد کنید" autocomplete="name">'
            . '</div>'
            . '<div class="tb-auth-field">'
            . '<label class="tb-auth-label" for="' . $fid . 'register-mobile">شماره همراه</label>'
            . '<input id="' . $fid . 'register-mobile" type="tel" name="mobile" required class="tb-auth-input" placeholder="مثال: ۰۹۱۲۳۴۵۶۷۸۹" dir="ltr" autocomplete="tel">'
            . '</div>'
            . '<div class="tb-auth-field">'
            . '<label class="tb-auth-label" for="' . $fid . 'register-password">رمز عبور</label>'
            . '<input id="' . $fid . 'register-password" type="password" name="password" required class="tb-auth-input" placeholder="حداقل ۶ کاراکتر" dir="ltr" autocomplete="new-password">'
            . '</div>'
            . '<div class="tb-auth-field">'
            . '<label class="tb-auth-label" for="' . $fid . 'register-password_confirmation">تکرار رمز عبور</label>'
            . '<input id="' . $fid . 'register-password_confirmation" type="password" name="password_confirmation" required class="tb-auth-input" placeholder="تکرار رمز عبور" dir="ltr" autocomplete="new-password">'
            . '</div>'
            . ($showTerms ? '<div class="tb-auth-field"><label class="tb-auth-checkbox" for="' . $fid . 'register-terms"><input id="' . $fid . 'register-terms" type="checkbox" name="terms" required value="1"><span>' . $termsText . ' (<a href="' . $termsUrl . '" class="tb-auth-link" target="_blank">مطالعه قوانین</a>)</span></label></div>' : '')
            . '<button type="submit" class="tb-auth-btn">' . $this->iconHtml('user-plus') . '<span>' . $registerBtnText . '</span></button>'
            . '</form>'
            . ($authMode === 'register_only' ? '<div class="tb-auth-footer-text">از قبل حساب کاربری دارید؟ <a href="' . $loginUrl . '" class="tb-auth-link">وارد شوید</a></div>' : '')
            . '</div>';

        // Hero Side HTML
        $heroHtml = '';
        if ($showHero) {
            $heroBgImgStyle = $heroImage !== '' ? "background-image:url('{$heroImage}');background-size:cover;background-position:center;" : '';
            $heroIconClass = (str_contains($heroIcon, 'sun') || str_contains($heroIcon, 'fa-')) ? ' tb-logo-anim--rotate_pop' : '';
            $heroHtml = '<div class="tb-auth-hero" style="' . $heroBgImgStyle . '">'
                . '<span class="tb-auth-glow tb-auth-glow-1"></span>'
                . '<span class="tb-auth-glow tb-auth-glow-2"></span>'
                . '<div class="auth-login-hero-inner tb-auth-hero-inner">'
                . ($heroIcon !== '' ? '<div class="tb-auth-hero-icon' . $heroIconClass . '">' . $this->iconHtml($heroIcon) . '</div>' : '')
                . '<h3 class="tb-auth-hero-title">' . $heroTitle . '</h3>'
                . '<p class="tb-auth-hero-desc">' . $heroSubtitle . '</p>'
                . '</div></div>';
        }

        // Layout classes
        $layoutClass = 'tb-auth-layout--' . $layoutType;
        if ($splitReverse && $layoutType === 'split') {
            $layoutClass .= ' tb-auth-reverse';
        }

        $formCardHtml = '<div class="tb-auth-card-wrap">'
            . $brandHtml
            . '<div class="tb-auth-card">'
            . $tabsHtml
            . $loginFormHtml
            . $registerFormHtml
            . '</div></div>';

        $scriptRootId = json_encode($rootId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?: '""';
        $inlineScript = '<script>(function(){var el=document.getElementById(' . $scriptRootId . ');if(!el)return;'
            . 'var tabs=el.querySelectorAll(".tb-auth-tab");'
            . 'tabs.forEach(function(t){t.addEventListener("click",function(){'
            . 'tabs.forEach(function(x){x.classList.remove("is-active");x.setAttribute("aria-selected","false");});'
            . 't.classList.add("is-active");t.setAttribute("aria-selected","true");'
            . 'var target=t.getAttribute("data-tb-auth-target");'
            . 'var panes=el.querySelectorAll(".tb-auth-pane");'
            . 'panes.forEach(function(p){p.style.display=p.getAttribute("data-tb-auth-pane")===target?"block":"none";});'
            . '});});})();</script>';

        return '<div id="' . $rootId . '" class="tb-auth-canvas" style="' . $styleVars . $pageBgStyle . '" data-tb-block-id="' . $this->escapeAttr($id) . '" data-canvas-block-id="' . $this->escapeAttr($id) . '" data-tb-block-type="auth_canvas">'
            . ($pageBgImage !== '' ? '<div class="tb-auth-overlay"></div>' : '')
            . '<div class="tb-auth-container ' . $layoutClass . '">'
            . '<div class="tb-auth-form-panel">'
            . $formCardHtml
            . '</div>'
            . $heroHtml
            . '</div>'
            . $inlineScript
            . '</div>';
    }

    /**
     * Authored only with `limit`/`title` (a query, not static content) —
     * real post data is sourced by the Blog module at actual render time
     * on customer-site (see module:blog_posts), which a standalone Theme
     * Builder render has no access to. Renders an honest placeholder
     * exactly like renderTeam() does for the same reason, never fabricated
     * post titles/excerpts.
     */
    protected function renderBlogPosts(array $props, string $inner, string $id): string
    {
        // Phase 2 (ADR-067): the Builder preview shows the real card and
        // layout with clearly-labelled sample posts, so grid/list/slider can
        // be judged before any post exists; the host renders real posts
        // through the same blogCardHtml()/blogCardsLayout().
        $title = $this->escape($props['title'] ?? 'وبلاگ');
        $samples = [
            ['title' => 'راهنمای انتخاب بهترین محصول برای خانه', 'category' => 'راهنمای خرید', 'author' => 'تیم تحریریه', 'date' => '۵ آبان ۱۴۰۵', 'reading_minutes' => 6],
            ['title' => 'ده نکته برای خریدی مطمئن‌تر از فروشگاه‌های اینترنتی', 'category' => 'آموزش', 'author' => 'سارا محمدی', 'date' => '۲۸ مهر ۱۴۰۵', 'reading_minutes' => 4],
            ['title' => 'تازه‌های فصل: محصولاتی که نباید از دست بدهید', 'category' => 'اخبار', 'author' => 'علی رضایی', 'date' => '۲۰ مهر ۱۴۰۵', 'reading_minutes' => 3],
        ];
        $cards = array_map(fn($s) => $this->blogCardHtml($s + ['url' => '#', 'excerpt' => 'متن نمونه؛ پس از انتشار مطالب، نوشته‌های واقعی سایت در این بخش نمایش داده می‌شوند.']), $samples);
        return $this->blogCardsLayout($cards, $props, $id, $title);
    }

    /**
     * Same query-not-content shape and honest-placeholder reasoning as
     * blog_posts above — real testimonials are customer-submitted content
     * this Theme has never captured (unlike testimonials_slider, which
     * carries its own static `items` prop).
     */
    protected function renderTestimonials(array $props, string $inner, string $id): string
    {
        $title = $this->escape($props['title'] ?? 'نظرات مشتریان');
        $limit = max(0, (int) ($props['limit'] ?? 3));

        return "<div id=\"tb-{$id}\" class=\"tb-section\">
            <div class=\"tb-container\">
                <div class=\"tb-features-section-header\"><h2 class=\"tb-features-section-title\">{$title}</h2></div>
                <p class=\"tb-text\" style=\"text-align:center;color:var(--tb-text-muted,#4b5563);\">{$limit} نظر مشتری پس از ثبت نظرات در این‌جا نمایش داده می‌شود.</p>
            </div>
        </div>";
    }

    /**
     * Authored with only a `product_id` (often empty — a template
     * placeholder for a page that renders per-product at runtime, see
     * malltina-international's `page:product`). No fabricated price/name
     * is invented; a real product_id resolved via setContext() would be
     * the correct future extension point (mirroring nav_menu's pattern),
     * not implemented here since no such context exists anywhere yet.
     */
    protected function renderPriceBox(array $props, string $inner, string $id): string
    {
        $productId = $props['product_id'] ?? '';
        $injected  = $this->context['price_box_html'] ?? null;
        if ($injected !== null) {
            return "<div id=\"tb-{$id}\" class=\"tb-price-box\">{$injected}</div>";
        }
        if ($productId === '' || $productId === null) {
            return "<div id=\"tb-{$id}\" class=\"tb-price-box tb-price-box-empty\"><p class=\"tb-text\">قیمت پس از انتخاب محصول نمایش داده می‌شود.</p></div>";
        }
        return "<div id=\"tb-{$id}\" class=\"tb-price-box tb-price-box-empty\"><p class=\"tb-text\">قیمت محصول " . $this->escape((string) $productId) . " پس از اتصال به فروشگاه نمایش داده می‌شود.</p></div>";
    }

    /**
     * Placeholder re-evaluation, `countdown` (Full Product Commercial
     * Audit, TASK 2A): previously rendered a static hint span and NO
     * JavaScript anywhere ever read its `data-end` attribute — the "hint"
     * text showed forever, even once a real `end_date` was authored, and
     * no actual countdown ever ran. No fabricated end date is invented
     * here either (a real countdown still needs a real target date the
     * author sets) — but once one IS set, this now runs an honest, real,
     * dependency-free ticking countdown.
     *
     * Phase 9.3: the ticker itself was moved out of this string into the
     * packaged adapter (resources/js/blocks/countdown_adapter.js) and is
     * carried in by countdownAdapterScript(). The markup below — including
     * the <script> element's position and the surrounding whitespace — is
     * deliberately unchanged, so the render snapshots pinned for both the
     * with-date and without-date shapes still hold.
     *
     * Phase 3 (ADR-068): a campaign countdown.
     *  - `end_date` may be Jalali («۱۴۰۵/۰۸/۱۵», any digit script, - / or .
     *    separators). It ends at `end_time` (HH:MM) or, without one, at the
     *    end of that day, Tehran time (+03:30). The target ships as an ISO
     *    8601 instant with that offset, so every visitor's clock agrees.
     *  - A Gregorian value without `end_time` is emitted exactly as stored,
     *    as before this phase, so existing countdowns keep their instant.
     *  - Digits are Persian, the target is shown as «پایان: ۱۵ آبان ۱۴۰۵»,
     *    `expired_text` replaces the expiry line, and `style` is a card or a
     *    promo banner. The markup moved from inline styles to the shared
     *    sheet, so the structural snapshots were re-pinned on purpose.
     */
    protected function renderCountdown(array $props, string $inner, string $id): string
    {
        $label = $this->escape($props['label'] ?? '');
        $end = trim($this->stringify($props['end_date'] ?? ''));
        $labelHtml = $label !== '' ? "<span class=\"tb-countdown__label\">{$label}</span>" : '';
        $style = $props['style'] ?? 'card';
        $class = 'tb-countdown' . ($style === 'banner' ? ' tb-countdown--banner' : '');

        $target = $end !== '' ? $this->countdownTarget($end, trim($this->stringify($props['end_time'] ?? ''))) : null;
        if ($target === null) {
            $hint = $end === ''
                ? 'تاریخ پایان را در تنظیمات المان وارد کنید تا شمارش معکوس فعال شود.'
                : 'تاریخ پایان معتبر نیست؛ آن را به شکل ۱۴۰۵/۰۸/۱۵ وارد کنید.';
            return "<div id=\"tb-{$id}\" class=\"{$class}\">{$labelHtml}<span class=\"tb-countdown__hint\">{$hint}</span></div>";
        }

        $units = '';
        foreach (['d' => 'روز', 'h' => 'ساعت', 'm' => 'دقیقه', 's' => 'ثانیه'] as $key => $word) {
            $units .= "<div class=\"tb-countdown__unit\"><span class=\"tb-countdown__num tb-countdown__{$key}\">--</span><small class=\"tb-countdown__word\">{$word}</small></div>";
        }
        $endHtml = ($target['display'] !== null && $this->flag($props['show_end_date'] ?? true))
            ? '<p class="tb-countdown__end">پایان: <time datetime="' . $this->escapeAttr($target['iso']) . '">' . $target['display'] . '</time></p>'
            : '';
        $expired = trim($this->stringify($props['expired_text'] ?? ''));
        $expiredHtml = $this->escape($expired !== '' ? $expired : 'این پیشنهاد به پایان رسیده است.');

        $safeEnd = $this->escapeAttr($target['iso']);
        return "<div id=\"tb-{$id}\" class=\"{$class}\" data-end-date=\"{$safeEnd}\">
            {$labelHtml}
            <div class=\"tb-countdown__timer\" role=\"timer\" aria-label=\"زمان باقی‌مانده\">{$units}</div>
            {$endHtml}
            <p class=\"tb-countdown__expired\" hidden>{$expiredHtml}</p>
            {$this->countdownAdapterScript()}
        </div>";
    }

    /**
     * The countdown's target — see renderCountdown().
     *
     * @return array{iso:string, display:?string}|null null when the date is
     *   recognisably a date but not a real one (e.g. ۱۴۰۵/۱۳/۰۱).
     */
    private function countdownTarget(string $end, string $time): ?array
    {
        $clockOf = static fn(string $h, string $m): ?array => ((int) $h < 24 && (int) $m < 60) ? [(int) $h, (int) $m, 0] : null;
        $timeClock = preg_match('/^(\d{1,2}):(\d{2})$/', PersianNumber::latinDigits($time), $t) === 1 ? $clockOf($t[1], $t[2]) : null;
        if (preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})(?:[ T](\d{1,2}):(\d{2}))?$#', PersianNumber::latinDigits($end), $m) !== 1) {
            return ['iso' => $end, 'display' => null]; // full ISO and other legacy strings: as stored
        }
        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        if ($y >= 1700) {
            if (!checkdate($mo, $d, $y)) {
                return null;
            }
            // Gregorian: only an explicit end_time opts into Tehran time.
            if ($timeClock === null) {
                return ['iso' => $end, 'display' => null];
            }
            $clock = $timeClock;
            [$gy, $gm, $gd] = [$y, $mo, $d];
            [$jy, $jm, $jd] = JalaliDate::fromGregorian($y, $mo, $d);
        } else {
            if (!JalaliDate::isValid($y, $mo, $d)) {
                return null;
            }
            $clock = $timeClock ?? (isset($m[4]) ? $clockOf($m[4], $m[5]) : null);
            [$jy, $jm, $jd] = [$y, $mo, $d];
            [$gy, $gm, $gd] = JalaliDate::toGregorian($y, $mo, $d);
        }

        $display = JalaliDate::format($jy, $jm, $jd);
        if ($clock !== null) {
            $display .= '، ساعت ' . PersianNumber::digits(sprintf('%02d:%02d', $clock[0], $clock[1]));
        }
        $clock ??= [23, 59, 59];
        $iso = sprintf('%04d-%02d-%02dT%02d:%02d:%02d', $gy, $gm, $gd, ...$clock) . JalaliDate::TEHRAN_OFFSET;

        return ['iso' => $iso, 'display' => $display];
    }

    // ── END PHASE 2E CANONICAL BLOCKS ────────────────────────────────────────

    protected function renderFallback(string $type, array $props, string $inner, string $id): string
    {
        $content = $inner ?: '';
        return "<div id=\"tb-{$id}\" class=\"tb-block tb-block-{$type}\" data-type=\"{$type}\">{$content}</div>";
    }

    protected function spacingClass(string $v): string
    {
        // Phase 2i: 'xs' was only in customer-site's copy — the shared CSS
        // contract's .tb-padding-xs rule already exists (Phase 2h), so this
        // was a real, silent gap rather than an intentional difference.
        $map = ['none' => 'none', 'xs' => 'xs', 'sm' => 'sm', 'md' => 'md', 'lg' => 'lg', 'xl' => 'xl'];
        return $map[$v] ?? 'md';
    }

    /**
     * The single reusable accessible-labeling helper for every hand-authored
     * form field this renderer produces (renderContactSplit(),
     * renderNewsletterForm(), and any future block that needs one) — fixed
     * here once, at the render boundary, so every Theme using these blocks
     * inherits the fix automatically instead of needing per-Theme data
     * patches (Phase 2b root-cause fix for accessibility.form_field_missing_label).
     *
     * Renders a real <label for="..."> associated with the field's id — not
     * a fake/aria-only trick — visually hidden via inline CSS (not a class,
     * so it works regardless of what stylesheet the host page loads) so the
     * placeholder-driven visual design is completely unchanged. This is the
     * standard, W3C-documented "visually hidden but screen-reader visible"
     * pattern, not a hack to satisfy a checker: a screen reader announces
     * the field's real purpose exactly as a sighted user infers it from the
     * placeholder.
     */
    protected function visuallyHiddenLabel(string $forId, string $text): string
    {
        $forId = $this->escapeAttr($forId);
        $text = $this->escape($text);
        return "<label for=\"{$forId}\" style=\"position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;\">{$text}</label>";
    }

    /**
     * Phase 2g: a block that accepts an arbitrary author-chosen background
     * color (e.g. stats_row) but never sets a matching text color relies
     * entirely on inherited body text color — invisible-on-dark-background
     * text the moment an author picks a dark background, since nothing in
     * this codebase defines per-component color rules for these classes.
     * WCAG relative-luminance threshold (same formula quality-check.mjs
     * uses browser-side) picks white text on a dark background, or leaves
     * the existing inherited default alone on a light one.
     */
    /**
     * Phase 2k: was a brightness-threshold heuristic (luminance < 0.35 =>
     * white, else null/"leave it alone") — real browser-measured WCAG AA
     * failures on acool-hvac-service proved this insufficient: it never
     * covered the *label* text (a separate, lighter CSS-class-driven
     * color), and "null" for a mid-luminance background just left whatever
     * color was already there, unverified. Delegates to
     * ThemeTokenNormalizer's real WCAG contrast-ratio math (shared with the
     * CSS token derivation, not a second algorithm) and ALWAYS returns a
     * real answer for a parseable background — never a silent "do nothing".
     */
    protected function readableTextColorOn(string $hexBg): ?string
    {
        if (!preg_match('/^#?[0-9a-f]{6}$/i', trim($hexBg))) {
            return null;
        }
        return (new \SaaSPlatform\ThemeRuntime\ThemeTokenNormalizer())->pickReadableOn($hexBg);
    }

    /**
     * Phase 2j: accepts `mixed`, not `string` — a real crash found by
     * ThemeRuntimeSecurityTest: a malformed authored `_style` value (an
     * array where a color string is expected) previously threw a TypeError
     * instead of degrading gracefully. Corrupted authored data must never
     * 500 a real tenant's page.
     */
    protected function escape(mixed $s): string
    {
        return htmlspecialchars($this->stringify($s), ENT_QUOTES, 'UTF-8');
    }

    protected function escapeAttr(mixed $s): string
    {
        return htmlspecialchars($this->stringify($s), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Canvas overhaul Unit 2c: read an `image` control value. The host
     * resolves a Media Library pick ({media_id}) to a URL before rendering;
     * if one still arrives unresolved (deleted media, a render path without
     * a resolver, the platform preview), it counts as "no image" instead of
     * raising "Array to string conversion" and replacing the whole block
     * with an error placeholder (bento_grid, nav_header mega banner,
     * production log 2026-10-30/31).
     */
    protected function mediaSrc(mixed $value): string
    {
        $resolver = $this->context['media_resolver'] ?? null;
        if (is_callable($resolver) && (is_array($value) || is_object($value))) {
            try {
                $resolved = $resolver($value);
                if (is_scalar($resolved) && trim((string) $resolved) !== '') {
                    return trim((string) $resolved);
                }
            } catch (\Throwable) {
                // fall through to structural extraction
            }
        }
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            foreach (['url', 'href', 'src', 'path', 'image', 'media_url', 'public_url'] as $key) {
                if (isset($value[$key]) && is_scalar($value[$key]) && trim((string) $value[$key]) !== '') {
                    return trim((string) $value[$key]);
                }
            }
            return '';
        }

        return trim($this->stringify($value));
    }

    private function stringify(mixed $s): string
    {
        if (is_string($s)) {
            return $s;
        }
        if (is_scalar($s) || $s === null) {
            return (string) $s;
        }
        return ''; // array/object/resource: never guess a string representation
    }

    /**
     * Phase 0.2b (ADR-061): the one reader for a `link` field. A link is
     * authored either as a plain URL string or as a structured {url, …}
     * object (Canvas keeps whichever shape the value already has); any
     * other shape is no link at all.
     */
    protected function linkValue(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value['url'] ?? '';
        }
        return is_string($value) ? $value : '';
    }

    /**
     * Sentinel DEAD_LINK (Constitution §16, honest interactions): a header
     * CTA without a destination is left out of the site. The editor keeps
     * it, marked by deadLinkMark(), so the author sees what is missing.
     */
    protected function showsLink(string $href): bool
    {
        return $href !== '#' || $this->isEditorRendering();
    }

    protected function deadLinkMark(string $href): string
    {
        return $href === '#' ? ' data-tb-dead-link title="لینک مقصد تنظیم نشده است"' : '';
    }

    protected function inspectorTarget(string $target): string
    {
        return $this->isEditorRendering() ? ' data-tb-inspector-target="' . $this->escapeAttr($target) . '"' : '';
    }

    protected function inspectorTargetAttrs(string $target, ?string $styleTarget = null, ?string $advancedTarget = null): string
    {
        if (!$this->isEditorRendering()) {
            return '';
        }
        $attrs = ' data-tb-inspector-target="' . $this->escapeAttr($target) . '"';
        $attrs .= ' data-tb-target-content="' . $this->escapeAttr($target) . '"';
        if ($styleTarget !== null && $styleTarget !== '') {
            $attrs .= ' data-tb-target-style="' . $this->escapeAttr($styleTarget) . '"';
        }
        if ($advancedTarget !== null && $advancedTarget !== '') {
            $attrs .= ' data-tb-target-advanced="' . $this->escapeAttr($advancedTarget) . '"';
        }
        return $attrs;
    }

    /**
     * ADR-091: a skinned header part points at its Inspector section by the
     * schema group id. The two data-inspector-section attributes stay on the
     * live site so host tooling can target the same part; the editor-only
     * data-tb-target-* values carry the exact field of each tab, which lets
     * the Canvas open the matching accordion without switching the active tab.
     */
    protected function inspectorSectionAttrs(
        string $section,
        string $content,
        string $style,
        string $advanced,
        ?string $legacyStyle = null,
        ?string $legacyAdvanced = null
    ): string {
        if (!$this->curvedInspectorSections) {
            // Other skins keep their pre-ADR-091 editor contract untouched.
            return $this->inspectorTargetAttrs($section, $legacyStyle ?? $style, $legacyAdvanced ?? $advanced);
        }
        $attrs = ' data-inspector-section="' . $this->escapeAttr($section) . '"'
            . ' data-tb-focus-section="' . $this->escapeAttr($section) . '"'
            . ' data-tb-inspector-target="' . $this->escapeAttr($section) . '"';
        if ($this->isEditorRendering()) {
            $attrs .= ' data-tb-target-content="' . $this->escapeAttr($content) . '"'
                . ' data-tb-target-style="' . $this->escapeAttr($style) . '"'
                . ' data-tb-target-advanced="' . $this->escapeAttr($advanced) . '"';
        }
        return $attrs;
    }

    /** A `link` field as a validated, attribute-safe href (see escapeUrl()). */
    protected function linkHref(mixed $value, string $fallback = '#'): string
    {
        return $this->escapeUrl($this->linkValue($value), $fallback);
    }

    /**
     * A `boolean` field value. Older authoring stored these as free text,
     * so "false", "0" and "" must read as false — a bare (bool) cast reads
     * every non-empty string, "false" included, as true.
     */
    protected function flag(mixed $value): bool
    {
        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * Phase 3E-C: delegates to the single shared sanitization authority
     * (SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer) rather than
     * maintaining its own copy of this logic — kept as a thin protected
     * wrapper so every existing internal call site (`$this->isValidUrl()`)
     * and BlockRenderer's public protected API contract are unchanged.
     */
    protected function isValidUrl(string $url): bool
    {
        return \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::isValidUrl($url);
    }

    /**
     * Phase 3E-C: delegates to HtmlSanitizer::escapeUrl() — see isValidUrl().
     */
    protected function escapeUrl(string $url, string $fallback = '#'): string
    {
        return \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::escapeUrl($url, $fallback);
    }

    /**
     * Phase 3E-C: delegates to HtmlSanitizer::sanitizeRichHtml() — the
     * Phase 3C attribute/URL-scheme hardening now lives in exactly one
     * place, reachable by both this renderer and the Element SDK (which
     * cannot inherit from this class), instead of being duplicated.
     */
    protected function sanitizeHtml(string $s): string
    {
        return \SaaSPlatform\ThemeRuntime\Security\HtmlSanitizer::sanitizeRichHtml($s);
    }

    /**
     * Full-Fidelity Custom Asset Mode: true when the block explicitly selects
     * `custom_render_mode = 'full_fidelity'` and carries non-empty `custom_html`.
     */
    protected function isCustomFullFidelity(array $props): bool
    {
        $skin = Header\HeaderSkinPolicy::effectiveSkin($props, null);
        if (! \SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy::isFullFidelity($props, $skin)) {
            return false;
        }
        $presetSlug = trim((string) ($props['_preset_slug'] ?? ''));
        if ($presetSlug !== '') {
            $entitlements = $this->siteAssetEntitlements();
            if ($entitlements !== null && ! Header\HeaderStyleCatalog::isAllowedForEntitlements($presetSlug, $entitlements)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Render a custom HTML + CSS + JS asset on top of its canonical Base Engine
     * wrapper (`nav_header`, `nav_footer`, `section`, etc.) with 100% DOM, SVG,
     * CSS, and scoped JS fidelity, plus mobile hamburger and quick-edit overrides.
     */
    protected function renderCustomFullFidelity(string $type, array $props, string $id): string
    {
        $safeId = preg_replace('/[^A-Za-z0-9_-]/', '-', $id) ?: 'custom';
        $rootId = 'tb-' . $safeId;
        $safeType = $this->escapeAttr($type);
        $rawDir = $props['direction'] ?? '';
        $dir = in_array($rawDir, ['ltr', 'rtl'], true) ? $rawDir : '';
        $dirAttr = $dir !== '' ? ' dir="' . $dir . '"' : '';

        $baseId = \SaaSPlatform\ThemeRuntime\Canvas\BaseStructureRegistry::baseIdForBlockType($type);
        $baseAttr = $baseId !== null ? ' data-tb-base-id="' . $this->escapeAttr($baseId) . '"' : '';
        $assetSlug = trim((string) ($props['_preset_slug'] ?? ''));
        $assetAttr = $assetSlug !== '' ? ' data-tb-asset-id="' . $this->escapeAttr($assetSlug) . '"' : '';

        $customHtml = $this->sanitizeCustomAssetHtml((string) ($props['custom_html'] ?? ''));
        $customCss = (string) ($props['custom_css'] ?? '');
        [$customHtml, $customCss] = $this->applyCustomFidelityOverrides($customHtml, $customCss, $props);
        if ($type === 'nav_header' && $this->isEditorRendering()) {
            $customHtml = $this->injectHeaderInspectorTargets($customHtml);
        }

        $cssStyle = Header\HeaderCustomCss::render($rootId, $customCss);
        $customJs = $this->sanitizeCustomAssetJs((string) ($props['custom_js'] ?? ''));
        $jsRunner = $customJs !== '' ? $this->renderCustomAssetScript($rootId, $customJs) : '';

        if ($type === 'nav_header') {
            $siteEntitlements = $this->siteAssetEntitlements();
            $resolvedHeader = HeaderDataResolver::resolve($props, array_replace($this->context, ['site_entitlements' => $siteEntitlements]));
            $styleVars = Widget\HeaderStyleVars::forHeader($rootId, $props);
            $hdrSet = $styleVars['set'];
            foreach ([
                'bg_color' => 'bg',
                'text_color' => 'text',
                'min_height' => 'h',
                'header_radius' => 'radius',
                'header_shadow' => 'shadow',
                'menu_color' => 'menu-color',
                'menu_color_hover' => 'menu-color-hover',
                'burger_color' => 'burger-color',
                'cta_bg_color' => 'cta-bg',
                'cta_text_color' => 'cta-color',
                'cta_radius' => 'cta-radius',
            ] as $pKey => $sKey) {
                if (isset($props[$pKey]) && $props[$pKey] !== '' && $props[$pKey] !== []) {
                    $hdrSet[] = $sKey;
                }
            }
            $hdrSet = array_values(array_unique($hdrSet));
            $hdrSetAttr = $hdrSet !== [] ? ' data-tb-hdr-set="' . $this->escapeAttr(implode(' ', $hdrSet)) . '"' : '';
            $sticky = $this->flag($props['sticky'] ?? false);
            $stickyHide = $this->flag($props['sticky_hide_on_scroll'] ?? false);
            $shrinkOnScroll = $this->flag($props['shrink_on_scroll'] ?? false);
            $scrollProgress = $this->flag($props['scroll_progress_enabled'] ?? false);
            $zIndex = max(1, min(9999, (int) ($props['z_index'] ?? 40)));
            $stickyOffset = max(0, min(300, (int) ($props['sticky_offset'] ?? 0)));
            $stickyAttr = $sticky ? ' data-tb-sticky="1"' : '';
            $stickyHideAttr = $stickyHide ? ' data-tb-sticky-hide="1"' : '';
            $shrinkAttr = $shrinkOnScroll ? ' data-tb-shrink="1"' : '';
            $bg = trim((string) ($props['bg_color'] ?? ''));
            $txt = trim((string) ($props['text_color'] ?? ''));
            $inlineVars = ['--tb-hdr-z:' . $zIndex, '--tb-hdr-sticky-top:' . $stickyOffset . 'px'];
            if ($bg !== '' && !preg_match('/[;{}<>]/', $bg)) {
                $inlineVars[] = '--tb-hdr-bg:' . $this->escapeAttr($bg);
            }
            if ($txt !== '' && !preg_match('/[;{}<>]/', $txt)) {
                $inlineVars[] = '--tb-hdr-text:' . $this->escapeAttr($txt);
            }
            if ($sticky) {
                $inlineVars[] = 'position:sticky';
                $inlineVars[] = 'top:' . $stickyOffset . 'px';
                $inlineVars[] = 'z-index:' . $zIndex;
            }
            $styleAttr = ' style="' . implode(';', $inlineVars) . ';"';
            $extraClasses = [];
            $customClass = trim((string) ($props['custom_class'] ?? ''));
            if ($customClass !== '' && preg_match('/^[A-Za-z0-9_\-\s]+$/', $customClass)) {
                $extraClasses[] = $customClass;
            }
            if ($this->flag($props['hide_on_mobile'] ?? false)) {
                $extraClasses[] = 'tb-hide-mobile';
            }
            if ($this->flag($props['hide_on_tablet'] ?? false)) {
                $extraClasses[] = 'tb-hide-tablet';
            }
            if ($this->flag($props['hide_on_desktop'] ?? false)) {
                $extraClasses[] = 'tb-hide-desktop';
            }
            $extraClassStr = $extraClasses !== [] ? ' ' . $this->escapeAttr(implode(' ', $extraClasses)) : '';
            $ffStyleBridge = "<style>"
                . "#{$rootId}[data-tb-hdr-set~=\"bg\"] .tb-custom-asset-body,#{$rootId}[data-tb-hdr-set~=\"bg\"] .tb-custom-asset-body>header{background:var(--tb-hdr-bg);}"
                . "#{$rootId}[data-tb-hdr-set~=\"text\"] .tb-custom-asset-body{color:var(--tb-hdr-text);}"
                . "#{$rootId}[data-tb-hdr-set~=\"h\"] .tb-custom-asset-body>header,#{$rootId}[data-tb-hdr-set~=\"h\"] .tb-custom-asset-body>nav{min-height:var(--tb-hdr-h);}"
                . "#{$rootId}[data-tb-hdr-set~=\"radius\"] .tb-custom-asset-body,#{$rootId}[data-tb-hdr-set~=\"radius\"] .tb-custom-asset-body>header{border-radius:var(--tb-hdr-radius);overflow:visible;}"
                . "#{$rootId}[data-tb-hdr-set~=\"shadow\"]{box-shadow:var(--tb-hdr-shadow);}"
                . "#{$rootId}[data-tb-hdr-set~=\"menu-color\"] .tb-custom-asset-body nav a{color:var(--tb-hdr-menu-color);}"
                . "#{$rootId}[data-tb-hdr-set~=\"menu-color-hover\"] .tb-custom-asset-body nav a:hover{color:var(--tb-hdr-menu-color-hover);}"
                . "#{$rootId}[data-tb-hdr-set~=\"cta-bg\"] .tb-custom-asset-body :is(a.cta,a.btn,button.cta,button.btn,[class*=\"cta\"]:not([class*=\"featured-cta\"]),[class*=\"btn-primary\"]){background:var(--tb-hdr-cta-bg);}"
                . "#{$rootId}[data-tb-hdr-set~=\"cta-color\"] .tb-custom-asset-body :is(a.cta,a.btn,button.cta,button.btn,[class*=\"cta\"]:not([class*=\"featured-cta\"]),[class*=\"btn-primary\"]){color:var(--tb-hdr-cta-color);}"
                . "</style>";

            // Full-fidelity: the custom HTML usually already contains its own
            // top/announcement row. When the importer hydrates that same copy
            // into the canonical topbar props for standard editing, rendering
            // the canonical top bar here would stack a second, overlapping row
            // of text above the asset. Render the canonical top bar only when
            // its text is NOT already present in the asset HTML.
            $renderTopbar = ! empty($resolvedHeader['topbar']['enabled']);
            if ($renderTopbar) {
                foreach (['topbar_text', 'topbar_end_text', 'topbar_phone', 'topbar_email', 'topbar_address'] as $topbarProbeKey) {
                    $probeVal = isset($props[$topbarProbeKey]) && is_string($props[$topbarProbeKey]) ? trim($props[$topbarProbeKey]) : '';
                    if ($probeVal !== '' && mb_strpos($customHtml, $probeVal) !== false) {
                        $renderTopbar = false;
                        break;
                    }
                }
            }
            $topbarHtml = $renderTopbar
                ? $this->renderTopBarHtml($resolvedHeader['topbar'], is_array($props['social_links'] ?? null) ? $props['social_links'] : [])
                : '';
            $progressHtml = $scrollProgress ? '<div class="tb-hdr-scroll-progress" aria-hidden="true"><span class="tb-hdr-scroll-progress-bar"></span></div>' : '';
            $hasCustomBurger = (bool) preg_match('/(?:data-open-drawer|corp-menu-btn|tb-nav-header-toggle|aria-label=["\']باز کردن منو["\'])/u', $customHtml);
            $burgerHtml = $hasCustomBurger ? '' : '<button type="button" class="tb-custom-hdr-burger" aria-expanded="false" aria-label="باز کردن منو">'
                . '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">'
                . '<line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="20" y2="17"/>'
                . '</svg></button>';
            $customHtml = (string) preg_replace(
                '/(<img\b[^>]*?\bsrc=)(["\'])\s*(?:#)?\s*\2/i',
                '$1$2/images/storefront-v1/laptop-featured.avif$2',
                $customHtml
            );
            $customHtml = (string) preg_replace(
                '/<img\b(?![^>]*\bsrc=)([^>]*?)(\s*\/?)>/i',
                '<img src="/images/storefront-v1/laptop-featured.avif"$1$2>',
                $customHtml
            );
            $hasCustomBottomNav = (bool) preg_match('/(?:corp-bottom-nav|corp-bnav|tb-mobile-bottom-bar|data-bnav-tab|class="[^"]*(?:bottom-nav|bnav))/iu', $customHtml);
            $mobileBottomBarHtml = $hasCustomBottomNav ? '' : $this->renderMobileBottomBar($props, $safeId, $resolvedHeader, $id);
            $this->headerNeedsScript = true;
            $headerAssets = $this->siteHeaderAssets();

            return $styleVars['style']
                . $cssStyle
                . $ffStyleBridge
                . '<header id="' . $rootId . '" class="tb-nav-header tb-nav-header--full-fidelity tb-custom-asset tb-custom-asset--nav_header tb-custom-header-root' . $extraClassStr . '"'
                . ' data-tb-custom-asset="1" data-tb-custom-header="1" data-tb-custom-id="' . $this->escapeAttr($safeId) . '"'
                . $hdrSetAttr . $baseAttr . $assetAttr . $stickyAttr . $stickyHideAttr . $shrinkAttr . $dirAttr . $styleAttr . '>'
                . $topbarHtml
                . $progressHtml
                . $burgerHtml
                . '<div class="tb-custom-asset-body">' . $customHtml . '</div>'
                . '</header>'
                . $mobileBottomBarHtml
                . $headerAssets
                . $jsRunner;
        }

        if ($type === 'nav_footer') {
            $footerStyleAttr = FooterStyleVars::build($props, $id);

            return $cssStyle
                . '<footer id="' . $rootId . '" class="tb-nav-footer tb-nav-footer--full-fidelity tb-custom-asset tb-custom-asset--nav_footer"'
                . ' data-tb-custom-asset="1" data-tb-custom-id="' . $this->escapeAttr($safeId) . '"'
                . $baseAttr . $assetAttr . $dirAttr . ' ' . $footerStyleAttr . '>'
                . $customHtml
                . '</footer>'
                . $jsRunner;
        }

        if ($type === 'section') {
            $padding = $this->spacingClass($props['padding'] ?? 'md');

            return $cssStyle
                . '<section id="' . $rootId . '" class="tb-section tb-padding-' . $padding . ' tb-section--full-fidelity tb-custom-asset tb-custom-asset--section"'
                . ' data-tb-custom-asset="1" data-tb-custom-id="' . $this->escapeAttr($safeId) . '"'
                . $baseAttr . $assetAttr . $dirAttr . '>'
                . $customHtml
                . '</section>'
                . $jsRunner;
        }

        return $cssStyle
            . '<div id="' . $rootId . '" class="tb-custom-asset tb-custom-asset--' . $safeType . '"'
            . ' data-tb-custom-asset="1" data-tb-custom-id="' . $this->escapeAttr($safeId) . '"'
            . $baseAttr . $assetAttr . $dirAttr . '>'
            . $customHtml
            . '</div>'
            . $jsRunner;
    }

    /**
     * Apply non-destructive quick-edit overrides (custom_links, custom_texts,
     * custom_css_vars) onto custom HTML and CSS at render time so edits made in
     * any Canvas editor or Live Studio persist identically.
     *
     * @return array{0: string, 1: string}
     */
    private function applyCustomFidelityOverrides(string $html, string $css, array $props): array
    {
        $engine = new \SaaSPlatform\ThemeRuntime\Fidelity\FidelityOverrideEngine();

        return $engine->apply($html, $css, $props);
    }

    private function injectHeaderInspectorTargets(string $html): string
    {
        if ($html === '' || ! class_exists(\DOMDocument::class)) {
            return $html;
        }
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<div id="__tb_hdr_wrap">' . $html . '</div>';
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (! $loaded) {
            return $html;
        }
        $xpath = new \DOMXPath($dom);
        $rules = [
            ['.//*[contains(@class,"corp-brand") or contains(@class,"brand") or contains(@class,"logo")][not(ancestor::nav)]', 'logo', 'logo_text', 'logo_height', 'sticky'],
            ['.//*[contains(@class,"topbar") or contains(@class,"top-bar") or contains(@class,"utility")]', 'topbar', 'topbar_enable', 'topbar_bg', 'topbar_hide_mobile'],
            ['.//nav[not(contains(@class,"bottom-nav")) and not(contains(@class,"mobile-bottom-bar"))]', 'menu', 'nav_links', 'menu_typography', 'burger_breakpoint'],
            ['.//*[@data-open-search or contains(@class,"search-btn") or contains(@class,"search-trigger")]', 'search', 'show_search', 'action_icon_bg', 'search_scope'],
            ['.//*[self::a or self::button][contains(@class,"cta") or contains(@class,"btn-primary")]', 'cta', 'cta_text', 'cta_bg_color', 'sticky'],
            ['.//*[@data-open-drawer or contains(@class,"menu-btn") or contains(@class,"corp-drawer-root")]', 'mobile', 'drawer_show_logo', 'burger_color', 'burger_breakpoint'],
            ['.//*[contains(@class,"corp-bottom-nav") or contains(@class,"bottom-nav") or contains(@class,"mobile-bottom-bar")]', 'mobile_bottom_bar', 'mobile_bottom_bar_items', 'mobile_bottom_bar_bg', 'mobile_bottom_bar_safe_area'],
        ];
        foreach ($rules as [$query, $target, $c, $s, $a]) {
            $nodes = $xpath->query($query);
            if ($nodes === false) {
                continue;
            }
            foreach ($nodes as $node) {
                if (! $node instanceof \DOMElement || $node->hasAttribute('data-tb-inspector-target')) {
                    continue;
                }
                $node->setAttribute('data-tb-inspector-target', $target);
                $node->setAttribute('data-tb-target-content', $c);
                $node->setAttribute('data-tb-target-style', $s);
                $node->setAttribute('data-tb-target-advanced', $a);
            }
        }
        $wrap = $dom->getElementById('__tb_hdr_wrap');
        if (! $wrap) {
            return $html;
        }
        $out = '';
        foreach ($wrap->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out !== '' ? $out : $html;
    }

    private function replaceElementTextPreservingSvg(\DOMDocument $dom, \DOMElement $node, string $newText): void
    {
        $svgNodes = [];
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMElement && strtolower($child->tagName) === 'svg') {
                $svgNodes[] = $child;
            }
        }
        while ($node->firstChild) {
            $node->removeChild($node->firstChild);
        }
        foreach ($svgNodes as $svg) {
            $node->appendChild($svg);
        }
        $node->appendChild($dom->createTextNode($newText));
    }

    /**
     * Preserve full custom HTML, SVG, classes, data-*, aria-*, hidden, inputs,
     * and labels while stripping inline scripts, style tags, and unsafe URLs.
     */
    private function sanitizeCustomAssetHtml(string $html): string
    {
        $html = substr($html, 0, 400000);
        $html = str_replace("\0", '', $html);
        $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        $html = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);
        $html = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = (string) preg_replace('/\b(href|src)\s*=\s*("|\')\s*(?:javascript|vbscript|data:text\/html):[^"\']*\2/i', '$1=$2#$2', $html);

        return trim($html);
    }

    private function sanitizeCustomAssetJs(string $js): string
    {
        $js = substr($js, 0, 200000);
        $js = str_replace("\0", '', $js);
        $js = (string) preg_replace('#<\s*/\s*script#i', '<\/script', $js);

        return trim($js);
    }

    private function renderCustomAssetScript(string $rootId, string $customJs): string
    {
        $emitBootstrap = ! $this->customAssetRunnerEmitted;
        if ($emitBootstrap) {
            $this->customAssetRunnerEmitted = true;
        }

        return \SaaSPlatform\ThemeRuntime\Fidelity\FidelityScriptRunner::render($rootId, $customJs, $emitBootstrap);
    }

    private ?\SaaSPlatform\ThemeRuntime\Render\RegionRendererRegistry $regionRendererRegistry = null;

    protected function regionRendererRegistry(): \SaaSPlatform\ThemeRuntime\Render\RegionRendererRegistry
    {
        if ($this->regionRendererRegistry === null) {
            $this->regionRendererRegistry = \SaaSPlatform\ThemeRuntime\Render\RegionRendererRegistry::defaults();
        }

        return $this->regionRendererRegistry;
    }

    /** @param array<string,mixed> $props */
    public function renderNavFooterRegion(array $props, string $inner, string $id): string
    {
        return $this->renderNavFooter($props, $inner, $id);
    }

    /** @param array<string,mixed> $props */
    public function renderSectionRegion(string $type, array $props, string $inner, string $id): string
    {
        // section_base currently maps to section rendering in canonical base model.
        return $this->renderSection($props, $inner, $id);
    }
}
