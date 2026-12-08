# PROJECT STATE
> Primary checkpoint. Read this first at the start of every session.
> Last Updated: 2026-12-08

---

## Full-Fidelity Custom Asset Mode (`custom_html`, `custom_css`, `custom_js`) (2026-12-08)

- **Shared Runtime (`theme-runtime`):** Added `custom_render_mode`, `custom_html`, `custom_js`, `custom_css_vars`, `custom_links`, `custom_texts` to `SharedHeaderSchema` and `BlockRegistry`; implemented `BlockRenderer::renderCustomFullFidelity()` (untouched HTML/SVG, `#tb-<id>` scoped CSS via `HeaderCustomCss` with `:has()`/`:is()` comma-safe `splitSelectors()`, and isolated `window.__tbRunCustomAsset` JS runner with cleanup); synced to `customer-site` and wired into `customer-site/app/Services/ThemeBuilder/BlockRenderer::renderBlockUnsafe()`.
- **Studio & Intake:** Added `full_fidelity` mode in `HtmlTailwindToCanvasAdapter`, `CanvasAssetContentSanitizer`, `CanvasAssetPayloadNormalizer`, `CanvasAssetAdminController`, `live-studio.blade.php` (default-on checkbox + quick-edit panel for `--*` CSS vars, links, and texts), and `live-preview.blade.php`.
- **Validation:** `saas-platform` 42/42 PASS (766 assertions); `customer-site` drift/surface/host tests 6/6 PASS (27 assertions) + `ci-lint.php` 1012/1012 PASS; `pre-push-gate` `0 blocker(s)` in both repos.

---

## Canvas Asset Unique IDs, Base Structure Registry & Protection, Collapsed Accordions, and Mobile Bottom Bar (2026-12-07)

- **Base Structure & Unique IDs (`theme-runtime`):** Added `BaseStructureRegistry` (`base:header`, `base:footer`, `base:section`, `base:mobile-bottom-bar`, `base:button-list`, `base:icon-list`), `formatDisplayName()`, and `ensureZoneHasBaseStructure()`. Enriched `BaseStructureStyleAsset`, `BlockRegistry`, `BlockCatalog`, `TemplateLibrary`, and `BlockRenderer` (`data-tb-base-id` / `data-tb-asset-id`).
- **UI & Protection:** Added visible `[unique_id]` + `ساختار پایه` badges across `canvas-assets/index.blade.php`, `canvas.blade.php`, `canvas-editor.blade.php`, `block-library.blade.php`, and `canvas-marketplace/index.blade.php`, plus delete protection in `CanvasAssetAdminController` and both editors, and Base Structure fallback in `ThemeDesignController::activeVariantBlocks()`.
- **Collapsed Accordions & Mobile Bottom Bar:** Both editors start with all inspector groups collapsed (`openInspectorGroups: {}`, `styleSection` all `false`); Mobile Bottom Bar renders cleanly outside `.canvas-site-header`, fits all items in mobile inspect, and is isolated from pagination `nav[role="navigation"]` CSS on non-homepage pages.
- **Permanent Rule:** Added permanent artifact delivery rule to `AGENTS.md`.

---

## Mobile Bottom Bar for nav_header Base Structure (2026-12-05)

- **Schema (`SharedHeaderSchema`):** Added `mobile_bottom_bar` section with enable/disable toggle, item repeater (label, URL, page_id for site page selection, icon, custom_icon upload, active_icon for selected state, badge), positioning (fixed/sticky), styling (bg, text/active colors, border, height, padding, icon/label size, shadow, blur, safe_area, z_index), and smart hide-on-scroll behavior (`mobile_bottom_bar_smart`).
- **Renderer (`BlockRenderer::renderMobileBottomBar`):** Builds the bottom bar with CSS custom properties, active state detection via current URL, standard/custom icons with active-state swap, badge variants, and inspector section targets.
- **Styles (`theme-runtime-header.css`):** `.tb-mobile-bottom-bar` with fixed/sticky positioning, safe-area inset support, backdrop blur, RTL/LTR direction, dark mode, reduced motion, and smart hide/show animation (`tb-mbb--hidden`).
- **JavaScript (`site-header.js`):** `initMobileBottomBar()` syncs active state on SPA navigation (`tb:route-changed`), `popstate`, and implements optional smart scroll behavior (hide on scroll down, show on scroll up).
- **Inspector Visual Control (2026-12-05 follow-up):**
  - Fixed repeater rendering in `canvas.blade.php`: corrected `list` parameter from literal `'[propKey]'` to JS expression `'selectedBlock.props[propKey]'`.
  - Added `mobileBottomBarItemsControl()` in Live Asset Studio (`live-studio.blade.php`) with visual inputs for label, URL, page source selector (custom/site_page), icon, and add/remove buttons.
  - Event handlers for item add/remove, input changes, and select changes (`page_id_source`) with JSON editor sync and preview refresh.
- **Test Coverage:** Updated `Adr082InspectorControlsTest` to assert new fields in content/style/advanced panels and their conditions.
- **Validation (serial):** All 205 header tests PASS; `ThemeRuntimePackageDriftTest` PASS; `theme-runtime` synced to `customer-site` via Composer path repository; `pre-push-gate` READY (0 blockers) in both repositories.
- **Delivery:** `saas-platform` commit `97b46dac` pushed to `origin/main`; `customer-site` automatically receives changes via path repository (no separate commit needed).

---

## ADR-092 Implementation — Unified Header Style Catalog, Marketplace Live Preview, and Non-Destructive Apply (2026-12-05)

- **Unified catalog (`theme-runtime/src/Header/HeaderStyleCatalog.php`):** one registry for `default`, `modern`, `glass_nimbus`, `curved` and the allowed style packs (`header-mega-store`, `header-mobile-standard`, `solar-header`, `safhe-header`), with Persian titles, `grant_ref`, `kind`, `render_skin`, `asset_slug`, scope, visual default props and a content-safe patch allow-list. `SharedHeaderSchema::header_skin` options and `HeaderSkinPolicy` now read this registry instead of a static list; glass becomes selectable only with its grant, and style packs preserve their selected key while rendering on the canonical base.
- **Access and grant symmetry (`policy.json`, `CanvasAssetMarketplaceApiController`, `SiteAssetEntitlementService`):** every header preset is classified in the `headers` policy section; `safhe-header` and `solar-header` can no longer be claimed for free outside `safhenokhost` / `solar-industry`; header and template grants now project in both directions so a paid template purchase immediately appears in the tenant header-skin list.
- **Tenant live preview (`CanvasMarketplaceController::previewHeader` + `header-demo`):** `GET /admin/canvas-marketplace/preview?kind=header&slug=...&device=desktop|tablet|mobile&theme=light|dark` renders the purchased preset through the canonical `BlockRenderer` with full defaults, demo nav/search/CTA/social/hero content, desktop/tablet/mobile widths and real light/dark switching. Paid ungranted assets are watermarked; nothing is persisted.
- **Non-destructive apply (`HeaderStyleService`, `apply-header-style`):** merges only allow-listed style props into the existing `nav_header` in the draft, preserves `logo_text`, `logo_url`, `nav_links`, CTA copy, social links and menu source, records an immutable draft snapshot plus Canvas change log, and redirects to the live editor's header zone.
- **Editor integration:** the customer marketplace modal exposes device/theme/scroll controls and buy/claim/apply actions; the tenant editor's `header_skin` change now fetches server-approved visual defaults and applies them without replacing authored content.
- **Read-only cleanup audit:** `php artisan canvas:header-audit [--json]` lists each preset, its catalog kind, active grants and whether it is a safe retirement candidate. It never writes.
- **Validation (serial):** saas header catalog/curved/glass/isolation suites, marketplace API and provisioning suites PASS; customer preview/apply/marketplace/runtime suites PASS; targeted Playwright Chromium header-preview spec PASS (desktop/mobile + light/dark); `theme-runtime` vendor copies verified byte-identical and the two stale non-autoloaded vendor copies removed.

---

## ADR-091 Follow-up — CTA Ownership on Already-Converted Headers & Repeater Duplicate Identity (2026-12-04)

- **Root cause 1 (render-time cascade, not conversion):** a header converted before the previous fix still stores its authored CTA rules in `custom_css`. `HeaderCustomCss::render()` scopes them as `#tb-<id> .tb-nav-header-cta`, and an id selector outranks the shared sheet no matter what the Style tab writes. The shared CTA rules are now gated **and `!important`**, `cta-pad-inline`/`cta-pad-block`/`cta-radius` joined `HeaderStyleVars::GATED`, and normal-state background/text rules are scoped to `:not(:hover):not(:focus-visible)` so authored hover states survive. The same surface now also targets `.tb-header-modern__cta` (the adapter maps glass-feature code headers to `header_skin = 'modern'`). `HeaderStyleVars` also resolves the flat colour vs. gradient model: equal/single stops collapse to `cta-bg`, only a real two-stop gradient keeps `cta-bg-start`/`cta-bg-end`, so changing the background control is no longer masked.
- **Root cause 2 (duplicate x-for keys):** the tenant editor cloned a repeater item but refreshed only `_id`, while its `repeaterItemKey` read `_uid` first. The copy therefore shared the source's Alpine key, `x-for` threw, the Content tab collapsed, and the add button stopped responding. `CanvasControls.cloneRepeaterItem` now deep-clones and refreshes `_id`/`_uid` (`CanvasListPath.cloneWithFreshIds` agrees), and both editors delegate to the shared `repeaterItemKey` (`_id` first, `_uid` legacy fallback, positional otherwise).
- **Validation (serial):** saas-platform targeted header suites **59 tests / 1499 assertions PASS**; full Node suite **175/175 PASS**; Playwright `header-cta-style-contract.spec.ts` **4/4 PASS** on real Chromium computed styles (normal, hover, gradient and modern skin); customer-site related suites **20 tests / 192 assertions PASS**; `ci-lint.php` **1006 files PASS**; `theme-runtime` vendor **byte-identical**. Known pre-existing, out-of-scope failure: `ThemeCanvasPaletteCompatibilityTest` pins 171 canonical types while the current registry exposes 172; none of this work changed the palette.
- **Delivery:** `saas-platform` `8caa7d7f` (code; docs commit follows) and `customer-site` `7b042f7`; both pushed to `origin/main`; `pre-push-gate` **READY (0 blockers, 0 warnings)** in both repositories.

---

## ADR-091 Continuation — CTA Style Tab on Converted Headers & Social Repeater Stability (2026-12-04)

- **CTA Style Surface:** A header converted from HTML/Tailwind maps its authored CTA background/gradient, text, hover, border, radius, padding and margins onto the canonical `cta_*` props. `HeaderStyleVars` emits them as `--tb-hdr-cta-*`, `theme-runtime-header.css` gates the surface on `data-tb-hdr-set`, `HeaderSkinPolicy` no longer strips `cta_color_start/end` as glass-only, and `TailwindCssTokenCompiler` drops inspector-owned CTA declarations from synthesized `custom_css`. Changing a Style-tab control now updates the live preview and the published site.
- **Social Repeater Stability:** `CanvasAssetContentSanitizer::normalizeRepeaterItems` + `CanvasAssetPayloadNormalizer::normalizeHeaderRepeaters` + `InspectorFieldRegistry::normalizeList` guarantee indexed arrays of complete item objects; `canvas-controls.js` normalizes every stored shape and memoises completed items (the missing `completed` Map was the runtime bug that emptied the Content tab). Adding the first `social_links` item is now safe in both editors.
- **Access policy:** `safhe-header` restored to the `safhenokhost` exclusive family; `HeaderGlassNimbusTest` aligned with universal CTA gradient stops.
- **Validation:** Listed header CTA/repeater, header suite and customer-site host tests PASS; full Node JS suite 171/171; `customer-site` `ci-lint.php` 1006 files PASS; `theme-runtime` vendor byte-identical. `AssetAccessCatalogContractTest`'s unclassified-widget failures are pre-existing and unrelated.
- **Delivery:** `saas-platform` pushed `5de8ace5` (ADR-091 CTA/repeater fix); `customer-site` pushed `a4432f3` (tenant editor normalization + host contracts). Both `pre-push-gate` runs are **READY** (0 blockers, 0 warnings).

---

## Phase 2 Complete — Canvas Asset Change Logs, Theme Auto-Publish & Canvas Single Source of Truth (2026-12-03)

- **Step 1 & Step 2:** Persian Canvas asset change logs (`canvas_asset_change_logs`, `/api/canvas-marketplace/changes`, customer history modal) and automatic Theme Builder change-set propagation (`theme_change_sets`, `theme_change_items`, `SiteUpdate` / `ThemeFleetUpdate`) verified passing (`CanvasAssetChangeLogTest`, `ThemeChangeSetPropagationTest`, `AssetChangeDiffTest`, `tests/Feature/Canvas`).
- **Step 3 (`CanvasHostContract` & Unified Canvas Surface):** Added `CanvasHostContract`, `SaasThemeCanvasHost`, `TenantCanvasHost`, `CanvasHostCapabilities::MOTION_PICKER`, `theme-runtime::canvas.editor`, `theme-runtime::canvas.motion-inspector`, and `SaaSPlatform\ThemeRuntime\Canvas\BlockCatalog`. Deleted `customer-site/resources/views/canvas/*` and `resources/views/vendor/theme-runtime/canvas/*`, thinned `customer-site` `BlockCatalog`/`BlockRegistry`, byte-synced `theme-runtime`, and added `ThemeRuntimePackageDriftTest`, `CanvasHostCapabilitiesTest`, and `CanvasSharedSurfaceTest`.
- **Validation:** `saas-platform` **48 PHPUnit tests (632 assertions)** + **30 Node.js tests** PASS; `customer-site` **42 PHPUnit tests (802 assertions)** + **999/999 `ci-lint.php`** PASS; `pre-push-gate` **0 blocker(s)** in both repos.

---

## RTL Default, Header 3-Zone RTL/LTR Layout & Dynamic `header_skin` Entitlement Filtering (2026-12-02)

- **RTL Default:** All converted assets (`HtmlTailwindToCanvasAdapter`, `ElementorToCanvasAdapter`, `CanvasAssetContentSanitizer`) now unconditionally default to `'direction' => 'rtl'`, while `CanvasAssetPayloadNormalizer` respects explicit user overrides (`'ltr'`/`'rtl'`).
- **Header RTL/LTR Layout & CSS Isolation:** `TailwindCssTokenCompiler` strips container layout/visibility utilities and rules from header `custom_css`, `theme-runtime-blocks.css` removes `margin-inline-start: auto` on `.tb-nav-header-links`, and `theme-runtime-header.css` enforces desktop visibility + centered 3-zone layout across both `[dir="rtl"]` and `[dir="ltr"]` (plus drawer-only scoping for `glass_nimbus` mobile drawer styles).
- **`header_skin` Entitlement Gating:** `HeaderSkinPolicy`, `SharedHeaderSchema`, `InspectorFieldRegistry`, `BlockRegistry::forTheme()` (shared + `customer-site`), `ThemeCanvasController`, `ThemeDesignController`, and Canvas views/JS dynamically hide `curved` and any locked skins when ungranted.
- **Validation & Gate Status:** All targeted suites passed across `saas-platform` (`HtmlTailwindToCanvasAdapterTest`, `LiveAssetStudioTest`, `HeaderCurvedTest`, `HeaderStyleVarsTest`, `Adr082InspectorControlsTest`, `TypographyScaleWiringTest`, `CanvasAssetMarketplaceApiTest`, `ThemeCanvasZoneSaveTest`, `ThemePublishReleaseIntegrationTest`, `Phase03`/`Phase06`) and `customer-site` (`scripts/ci-lint.php` 994/994, `HeaderCurvedRuntimeTest`, `PlatformAssetAccessTest`, `Adr082InspectorControlsHostTest`, `ThemeCustomizationDiffTest`, `CanvasHeaderIntegrityTest`); all 3 `2026_12_02_*` migrations reviewed in `.deployment/release-policy.json` (`0 blocker(s)` in `pre-push-gate`).

---

## Universal HTML/Tailwind/CSS/JS & Elementor Converter + ThemeRuntime Upgrade (2026-12-02)

- **Layer 1 (`TailwindCssTokenCompiler`) & Layer 2 (`HtmlTailwindToCanvasAdapter`, `ElementorToCanvasAdapter`, `CanvasAssetContentSanitizer`, `CanvasAssetPayloadNormalizer`):** Built token/CSS/JS splitter & Tailwind v3/v4 compiler (`@theme` priority `#hex > rgba > hsl > oklch`), Zero-Overwrite merging (no synthetic Persian demo defaults), auto `ltr`/`rtl` detection, and semantic DOM extraction across `nav_header`, `nav_footer`, `section`, `slider`, `button_list`, `icon_list`, and `module:motion`.
- **Layer 3 (`theme-runtime` & Live Studio):** Added `logo_svg`, `logo_badge_*`, `cta_*`/`cta2_*` custom colors, `scroll_progress_enabled`/`scroll_progress_color`, `direction`, `button_list`, `icon_list`, `icon_box` SVG snapshots, gradient/LTR sections, `module:motion` HTML/`@keyframes` live preview, and multi-family Live Studio inspector/converter UI. Synced `theme-runtime` to `customer-site` and updated `customer-site/app/Services/ThemeBuilder/BlockRenderer.php::renderSection()`.
- **Validation:** `php -l`, `git diff --check`, `node --check`, `customer-site` `scripts/ci-lint.php` (**991/991 PASS**), `saas-platform` targeted unit/feature/contract suites (**PASS**), `pre-push-gate` (**0 blocker(s)** in both repos).

---

## Live Asset Studio Overhaul, Unified Code Intake & ADR-091 Base+Skin Isolation (2026-12-02)

- **Live Studio UI & Immediate «اعمال JSON» (`live-studio.blade.php`):** Locked `90vh` flex shell with fixed `flex-shrink: 0` draggable header bar (viewport-clamped + «بازنشانی موقعیت» / «تمام‌صفحه»), independent column scroll, `max-height: 360px` code textareas, synchronous 3-shape «اعمال JSON» immediate preview dispatch + line/column Persian errors, and new «ورودی کد / فایل» tab with «تبدیل و اعمال فوری در پیش‌نمایش زنده».
- **Unified Adapter & Controller (`HtmlTailwindToCanvasAdapter`, `CanvasAssetPayloadNormalizer`, `CanvasAssetAdminController`):** Separated mixed `HTML + @theme Tailwind v4 + raw CSS + raw JS` without `<style>`/`<script>` tags, mapped `data-shrunk:` / `group-data-shrunk:` / `IntersectionObserver` scroll shrink to native props, fixed `menu_source = 'custom_links'` and direct `props` in `livePreview`, and supported saving new Studio assets (`id: 0`).
- **ADR-091 Base + Isolated Skin (`theme-runtime`):** Added `SharedHeaderSchema::fullDefaultProps()`, `BlockRegistry::fullDefaultProps()`, scoped `custom_css` on `nav_footer` & `section` (`BlockRenderer` + `HeaderCustomCss` `@theme` scoping), and `data-shrunk` sync in `site-header.js`; byte-synced to `customer-site/vendor/saas-platform/modules-theme-runtime`.
- **Validation:** `php -l`, `git diff --check`, `node --check`, byte-parity (`0` diffs), `saas-platform` targeted suites (**113 tests, 1,280 assertions PASS**), `customer-site` lint (**991/991 PASS**).

---

## Current Operational Checkpoint (2026-12-02 — Fleet Package Self-Healing)

- **Fleet Package Preservation (`87.107.12.81`)**: `/var/www/saas-platform/storage/app/install-packages/customer-site-v1.1.30.zip` restored (`41,522,759` bytes, `www-data:www-data`, SHA-256 verified); `storage/app/install-packages` added to `artifact_preserve_paths` in `/opt/deployment-server-agent/config.php` and Hub DB (`deployment-server-agent.service` active); `/usr/local/sbin/deployment-disk-ctl` protects `is_active = 1` packages and sorts versions semantically.
- **Self-Healing Fallback (`saas-platform`)**: `CustomerPackageSyncService::ensurePackageFileAvailable()` wired into `CustomerPackageUpgradePipeline::verifyLocalPackage()` and `CustomerReleasePackageService::downloadLocally()` with fallback to `customer_site_source_path` and `deployment_artifacts_dir` (`config/customer_installation.php`).
- **Validation**: `23 passed (124 assertions)` across `PackageSelfHealingFallbackTest`, `CustomerPackageUpgradePipelineTest`, `CustomerPackageSyncServiceTest`, and `PackageGuardAndSyncTest`.

---

## Infrastructure Modal Edit Fix, Server Disk Guard & Full-Server Audit Panel

**IMPLEMENTED & VERIFIED — 2026-12-02.**
- **Section 1 (Modal Edit Non-Refresh Fix):** Registered `Alpine.data('infraResourceCrud', ...)` globally on `alpine:init` in `crud-modal-js.blade.php` + `layouts/admin.blade.php`; added `Alpine.destroyTree`/`initTree` and `e.defaultPrevented` guards in `overview.blade.php`; converted all Add/Edit triggers across `servers`, `domains`, `hosting`, `storage`, and `databases` to `<button type="button" @click.prevent.stop="...">` with JSON `PUT`/`POST` updates.
- **Section 2 (Server `87.107.12.81` Cleanup & Auto Guard):** Freed ~11 GB on `/dev/vda1` (from `96%` / `27G` used at initial scan to `55.9%` / `13.9 GB` free) keeping live code, DBs, `.env`, active uploads, `sandogh-current`/`previous`, and latest 2 deployed artifacts; installed `/usr/local/sbin/deployment-disk-ctl`, `ServerDiskGuardService`, `system:prune-server-bloat` (every 6h + post-deploy + `>=75%` threshold), and `DEPLOYMENT_ARTIFACT_PRUNE_DEPLOYED_AUTO=true`.
- **Section 3 (`server-disk-audit` / `server-disk-cleanup`):** Added HMAC-authenticated `VerifyServerDiskAgentSignature` + `ServerDiskAgentController` on `/var/www/deployment-system/service` (verified live `200 OK` on `127.0.0.1:8180/api/agent/health`), paired with `RemoteAgentClient`, `SiteResourceAgentService`, `InfrastructureOverviewController`, and the interactive `server-disk-audit-panel` in `overview.blade.php`.
- **Validation:** `php -l` & `git diff --check` clean; `InfrastructureOverhaulTest` + `PlatformWorkspaceConsolidationTest` **12/12 PASS (248 assertions)**.

---

## Persian Curved Header Skin (`header-curved` / ADR-091)

**IMPLEMENTED & VERIFIED — 2026-12-01.**
- Added grant-gated `header_skin = 'curved'` («هدر منحنی», preset `header-curved`, grant `header:header-curved`) on unified `nav_header` (`HeaderSkinPolicy`, `AssetAccessGate`, `AssetAccessCatalog`, `InspectorFieldRegistry::normalizeDefinition()` `option_grants`, `SharedHeaderSchema`, `BlockRenderer`, `theme-runtime-header.css`, `site-header.js`) with zero leakage into default/modern/glass skins, 100% Persian defaults, inline SVG delivery scooter (`41×24px`) & medallion mask (`364×325px` outer curve + `239px` inner `#F5F5F5` circle + `90%` auto-split nav ribbon), and canonical breakpoints (`1024px` / `1023.98px` / `479.98px`).
- Registered idempotent migration `2026_12_01_120000_register_curved_canvas_header_preset.php` (`canvas_header_presets` + `canvas_asset_versions`, SHA-256 in `.deployment/release-policy.json`), byte-synced `theme-runtime` to `customer-site`, and updated `customer-site`'s `ThemeDesignController::lockedWidgetRefusal()` (`403` `locked_skin: 'curved'` without grant).
- Validation: `HeaderCurvedTest` (4/4, 124 assertions PASS), `BreakpointScaleTest` + `HeaderCurvedTest` (15/15, 155 assertions PASS), `CanvasHeaderPresetsRegisteredTest` (3/3, 27 assertions PASS); `customer-site` `HeaderCurvedRuntimeTest` (3/3, 27 assertions PASS), `PlatformAssetAccessTest` (8/8, 57 assertions PASS), `scripts/ci-lint.php` (991/991 PASS), `deployment.readiness` 0 blockers.

---

## Infrastructure Management Overhaul (Bands 1–5)

**IMPLEMENTED & VERIFIED LOCALLY — 2026-12-01.**
- **Band 1 (Browser Hang Fix & 5-Section Modal Edit/Update):** Fixed `InfraTabMiddleware`/`RespondsToInfraTab` `@push` capture, closed `jalali-datepicker` lazy DOM rendering, `HandlesInfraCrud` shared normalization/JSON responses, `crud-modal-js` (`window.infraResourceCrud`) single-modal Edit/Create for `servers`, `domains` (also fixed invalid `sites.slug` query), `hosting`, `storage`, and `databases`, plus `#infra-tabs-root` self-nesting/cache/defaultPrevented guards in `overview.blade.php`.
- **Band 2 (Tailwind Unification & Auth Center Separation):** Rewrote `sms`, `monitoring`, `remote-agents`, `customer-deployment/dashboard` (fixed `ThemeAssignment::STATUS_ASSIGNED` filter), and `auth-center/index` in Tailwind v4; separated `admin.infrastructure.auth-center.*` routes + `AdminMenu::MENU_KEYS['auth_center']`; added Sanctum tokens, `RemoteAgent` HMAC key rotation (plus `2026_12_01_210000_add_secret_key_ciphertext_to_remote_agents.php` fixing 128-char truncation), active sessions, security login logs, and `Setting::updateOrCreate` auth settings.
- **Band 3 (ArvanCloud DNS Repair):** Added `config/services.php` `arvancloud` config + `DnsProviderSetting` `.env` fallback; added Arvan domain listing and full DNS record CRUD (`A`/`AAAA`/`CNAME`/`MX`/`TXT`/`NS`, proxy/TTL, explicit 422/network errors) with pure Tailwind UI in `dns-provider/index.blade.php`.
- **Band 4 (Real-Time Sync & Live Metrics):** Added `InfrastructureSyncService` + `liveSnapshot()` endpoint hooked into `SiteObserver`, installation/SSL/domain provisioners, remote server controller, and quota/resource controllers, with 25s non-blocking `AbortController` polling in `overview.blade.php`.
- **Band 5 (Per-Site Hardware Quotas & Agent Unused-File Audit/Cleanup):** Added `2026_12_01_200000_add_db_limit_bytes_to_site_resource_limits.php`, `RemoteAgentClient` HMAC quota/audit/cleanup methods, `SiteResourceAgentService` + `SiteResourceAgentController` (`PrunePathGuard`-enforced safe audit & single-use token approved cleanup), and `site-resources/index.blade.php` tab.
- **Validation:** `php -l` PASS; `git diff --check` clean; `InfrastructureOverhaulTest` **5/5 (136 assertions) PASS**; `tests/Feature/Admin/Infrastructure` + `tests/Feature/DevOps` + `PlatformWorkspaceConsolidationTest` + `tests/Unit/DevOps` **125/125 (597 assertions) PASS**; `pre-push-gate` **0 blocker(s)**.

---

## Canvas Asset Commercialization, Tab Distribution, Paid Catalog & Product Strict-Mode Fix (Bands 1–6)

**IMPLEMENTED & TESTED — 2026-12-01.**
- **Band 1 (`customer-site` `POST /admin/products` HTTP 500 fix):** Diagnosed live `safhenokhost.ir` (`/var/www/cust_site_62`) failure in `storage/logs/laravel.log` (`SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'stock' cannot be null`; migration `2026_12_01_100000_add_product_short_description_focus_keyword_specifications` already `[3] Ran`). Normalized empty inputs (`stock`, `order`, `price`, `category_id`, `bundle_discount_percent`) in `ProductController::validateProduct()`/`store()` and added MySQL strict-mode `saving` defaults in `Product::booted()`.
- **Band 2 (Motion Graphics tenant revoke removed):** Removed UI delete/revoke button and JS action in `canvas-editor.blade.php`, removed `PlatformApiService::revokeMotionGrant()`, and blocked tenant revoke endpoints (`ThemeDesignController::canvasRevokeMotionGrant()` & `MotionCustomerRuntimeApiController::revokeGrant()`) fail-closed with HTTP `403`.
- **Band 3 (`TemplateLibrary` 53 items distributed into specialized tabs):** Added idempotent migration `2026_12_01_100000_distribute_template_library_assets_to_tabs.php` (SHA-256 registered in `.deployment/release-policy.json`) seeding the 53 items across `canvas_header_presets` (+6), `canvas_footer_presets` (+4), and `canvas_section_presets` (+43), preserving existing prices/grants, and converting `platform_asset_policies` `template:*` `teaser` rows to `hidden`. Merged `template:<slug>` grant counts in `CanvasAssetAdminController` and projected `header:/footer:/section:` grants to `template:<slug>` in `SiteAssetEntitlementService::forSite()`.
- **Band 4 (Locked section removed from Canvas template picker):** Filtered out any locked card (`!empty($card['access']['locked'])`) in `ThemeDesignController::canvasTemplates()` alongside `platform_asset_policies` teaser-to-hidden cleanup.
- **Band 5 (Paid templates catalog & ungranted apply block):** Added `GET /api/canvas-marketplace/paid-templates` (`tenant.api`) and `GET /api/paid-templates` in `CanvasAssetMarketplaceApiController`; rendered paid templates catalog with preview modal, price, and «خرید / درخواست فعال‌سازی» CTA in `customer-site` (`canvas-marketplace?tab=paid-templates` and `theme-marketplace`), with disabled locked button and backend HTTP `403` enforcement (`POST /admin/canvas-marketplace/apply-template`) until granted.
- **Band 6 (Universal pricing modal across all 7 Canvas asset tabs):** Added `PUT /admin/canvas-assets/commercial` (`CanvasAssetAdminController::updateCommercial()`) and universal «تعیین قیمت» buttons/modal in `admin/canvas-assets/index.blade.php` across `buttons`, `icons`, `headers`, `footers`, `sections`, `templates`, and `motions`, with automatic cache busting via `SiteAssetEntitlementService::bustAssetCache()`.
- Validation: `saas-platform` targeted asset/access/API/motion suite **74 tests, 1,182 assertions PASS**; `customer-site` targeted product/motion/access/paid-catalog/parity suite **44 tests, 433 assertions PASS**; `customer-site` PHP lint **990/990 PASS**; `customer-site` ReleaseGate checks (`known-issues`, `known-issue-groups`, `ReleaseGate/run.php`) **PASS**; `theme-runtime` byte-identical across both repos. Pre-existing baseline failures outside scope: `SafheHeaderAccessTest` (2 in `saas-platform` `Unit/ThemeBuilder` due to earlier `policy.json` change in `f9fd44c1`), and `CanonicalListSchemaParityTest` (`header_modern_v1.homeUrl` ×2) + `DefaultHomepageTest` (×1) in `customer-site`.

---

## ADR-091 Header Skin Assets, Inspector Style Tab & Canvas Asset Page Integrity

**IMPLEMENTED, VALIDATED & READY FOR FINAL REVIEW — 2026-11-30.**
- Asset provisioning: `2026_11_30_000000_register_all_canvas_header_presets.php` registers every shipped header skin as a `nav_header` preset in `canvas_header_presets` — `header-classic-default` (default), `header-modern` (modern) and `header-glass-nimbus` (glass_nimbus) — with exact Persian names, unique slugs, a `header_skin` block and 1.3.0 version snapshots. It is idempotent: `access_type`, `price`, `is_active`, `sort_order` and admin-edited `blocks` survive re-runs; `down()` removes only the two rows it creates. SHA-256 is pinned in `.deployment/release-policy.json`.
- Inspector Style tab: `mobile_glow_enabled` / `mobile_glow_color` moved out of Content into Style (group «استایل منوی موبایل»), gated by `drawer_action_text!` and `mobile_glow_enabled`, so mobile-only appearance never appears in the content editor.
- Legacy compatibility: `header_modern_v1` camelCase props (`bgColor`, `brandName`, `logoUrl`, `homeUrl`, `menuItems`, `ctaText`, …) are normalized onto canonical `nav_header` keys before rendering; canonical values always win.
- Header CSS contract: `social_icon_size` now drives `--tb-hdr-social-icon-h` in the main header, the top bar and the drawer (the fixed 1.05rem topbar height is gone); mega-card shadow uses `--tb-shadow-lg`; dark-toggle hover uses `color-mix(currentColor)`.
- Canvas asset admin page: the inline `x-data` state object (its `@json` payloads emitted double quotes, closing the attribute and printing JavaScript as page text) moved into `Alpine.data('canvasAssetsManager', () => ({ … }))` inside a `<script>`; the integrity test also pins the object-literal factory shape so a missing brace cannot silently break every modal.
- Delivery: committed and pushed as `333f0a22` on 2026-11-30; `release-prepare check` returns `NO RELEASE CANDIDATE` (it consumes only an uncommitted owned delta after the release base). Policy checks pass: theme-builder regression suite and `DefaultHomepagePersistenceTest` (2 tests).
- Validation: `tests/Unit/ThemeBuilder` 572 tests / 24,177 assertions PASS; `tests/Feature/Admin` 96 / 466 PASS; header glass + theme-runtime asset integration feature tests PASS. `tests/Feature/ThemeBuilder` keeps 8 pre-existing failures reproduced unchanged at HEAD (TemplateLibrary schema, SleepShiman/Fleet/Published-assignment ledger, preview fallback, QA seeder block count) — outside this unit, recorded in `AUDIT_HISTORY.md` and `KNOWN_ISSUES.md`.

---

## Unified Header Architecture (ADR-091) & Modern Glassmorphic Sticky Header

**IMPLEMENTED, VALIDATED & READY FOR RELEASE — 2026-11-28.**
- Architecture: Unified all Canvas header variants (`header_glass_nimbus`, `header_modern_v1`, `nav_header`) onto a single canonical base engine (`nav_header`) under ADR-091.
- Unified Contract & Inspector: Complete parity across Content, Style, and Advanced tabs via `SharedHeaderSchema`. Retired standalone header blocks from the Canvas palette while maintaining 100% zero-downtime backwards compatibility for existing customer pages.
- Glassmorphic Skin (`header_skin: glass_nimbus`): Floating layout, 16px backdrop-blur, pill CTA gradient arrow, glass mobile drawer popover, `.tb-header-icon-slot` dimensions lock (18px), and SVG icon rendering.
- Frontend Parity & Repeater Fix: Complete resolution of the Alpine.js nested repeater cursor-jump bug in `canvas-editor.blade.php` using stable `_uid` tracking and in-place field mutation across all 3 tiers (nav links, columns, items).
- Commercial Asset Protection: `header-glass-nimbus` preset updated to version `1.3.0` (`block_type = 'nav_header'`, `props.header_skin = 'glass_nimbus'`), registered in `canvas_header_presets` with `access_type = 'paid'` (490,000 tomans), gated by `AssetAccessGate` and `AssetEntitlementClient`.
- Migration & Policy: Idempotent migration `2026_11_28_080000_unify_header_glass_nimbus_to_nav_header.php` reviewed and registered in `.deployment/release-policy.json`.
- Validation: Unit and feature test suites (`HeaderGlassNimbusTest`, `AssetAccessCatalogContractTest`, `BlockRendererCustomHtmlSanitizationTest`) passing with 100% assertion coverage.

---

## Safhe Nokhost Architectural Header Template & Canvas Integration

**IMPLEMENTED, VALIDATED & DELIVERED — 2026-11-23.**
- Safhe Nokhost architectural Persian luxury header variant (`safhe-header`) with Gereh-chini backdrop, gold-line borders, and 3-column megamenu card structure.
- Public SVG assets (`safhe-favicon.svg`, `safhe-icon.svg`, `safhe-logo.svg`, `safhe-pattern.svg`) synced to `public/theme-assets/safhenokhost/` across both repositories with 0 404s.
- `policy.json` access governance (ADR-087) with `safhenokhost` family, fail-closed isolation, and explicit grant unlocking.
- Canvas editor postMessage bridge and deep navigation: direct block selection on iframe click and auto-switch to `__header__` / `__footer__` virtual pages.
- Persistence roundtrip and live preview parity verified with 100% passing tests (`SafheHeaderPersistenceAndPreviewTest`, `TemplateLibraryInsertTest`, `SafheHeaderAccessTest`, `SafheHeaderRenderingTest`, `CommercialWidgetResilienceTest`, `ThemeRuntimeCanonicalParityTest`).
- Delivered per `WORK_UNIT_DELIVERY_WORKFLOW.md`:
  - `saas-platform`: `ebe0e21b3abdce47c6148e516daa6388f5d676cb`
  - `customer-site`: `d49d353e5e4712f6c833e90e547ebfe97b74ca9f`

---

## Fleet Package Manual Sync & Direct Apply Pipeline

**IMPLEMENTATION VERIFIED & GATED FOR RELEASE — 2026-11-19.** Scope,
evidence and specifications: `OPEN_TASKS.md`, `TESTING_AND_DELIVERY_GOVERNANCE.md`.

- Platform admin can manually select target customer sites from a dedicated dropdown to apply packages directly.
- Automated file synchronization and view cache clearing (`artisan view:clear`) on the target site.
- Comprehensive end-to-end integration tests passing with 0 regressions.

---

## Component SemVer Versioning, Fleet Audit Logging, and One-Click Rollback

**IMPLEMENTATION VERIFIED & GATED FOR RELEASE — 2026-11-18.** Scope,
evidence and specifications: `OPEN_TASKS.md`, `TESTING_AND_DELIVERY_GOVERNANCE.md`, and
delivery manifests.

- `saas-platform` excluded from fleet updates forms by constitutional deployment boundary; Hub direct deploy only.
- `customer-site` releases packaged and discovered as `CustomerInstallationPackage` for admin-approved fleet dispatch.
- Authoritative SemVer versioning and changelogs across Themes, Canvas Engine, Widgets, Customer Core/Dashboard, and Motion Graphics via `ComponentVersionRegistry`.
- Detailed audit logs with component version diffs and one-click rollback on `/builder/api/theme/rollback`.
- Automated serverless HTTPS operations without SSH intervention.

---

## Fleet Theme & Package Update Pipeline, Non-Destructive Reconciliation, and Theme Isolation (ADR-089)

**IMPLEMENTATION VERIFIED & GATED FOR RELEASE — 2026-11-18.** Scope,
evidence and specifications: ADR-089 in `DECISIONS.md`, `OPEN_TASKS.md`, and
delivery manifests.

- Dual-mode Onboarding & Fleet Updates console implemented in `saas-platform` with smart eligibility guards.
- Theme commercial distribution models (`marketplace`, `private_license`, `free`) active in `Theme` & database.
- Non-destructive 3-way reconciliation on `/builder/api/theme/upgrade` preserving customer edits in `customer-site`.
- Absolute component and authentication style isolation between themes.
- Zero-SSH and serverless compliance enforced.

---

## Commercial Widget Program — Phase 3b (Bento v2, reviews, pricing)

**DELIVERED — deployed to production 2026-10-30; Phase 3b closed.** Scope,
evidence and remaining items: `docs/theme-builder/COMMERCIAL_WIDGET_ROADMAP.md`
§15 and ADR-069 in `DECISIONS.md`.

| Project | Release commit on `main` | Hub deployment | Result |
|---|---|---|---|
| saas-platform | `26877fb9` (supersedes `f5ffc2f5` / Hub `04a89771`, which lacked the editor `show_if` fix) | `7475212e-9230-4994-95e8-32f20eb78e1e` | HTTP 200, completed |
| customer-site | `86777d9` | `75860a62-6042-44eb-9bae-8d0f0b897dac` | HTTP 200, completed |

- Deployment IDs and results are as reported by the owner from the Hub
  dashboard. The commits were checked locally: both are the tips of their
  `origin/main` releases, and `86777d9`'s tree equals the customer-site
  feature branch, Phase 3b host work included.
- saas-platform `main` has since moved to `af1cf224` (`a0c8a84d` settings
  secret removal, `cff426e0` constitution §16, `af1cf224` test fixes). None
  of these touch runtime code, so production needs no redeploy for them.
- **Open:** the post-deploy Sentinel verification
  (`sentinel_verification_runs`) is not yet independently confirmed. There
  is no read path to the Hub database from this workspace, and the local
  agents journal holds no events for these deployment IDs.

---

## Ariana MultiPlus — Persian Multipurpose Commercial Theme

**READY_FOR_FINAL_REVIEW_LOCAL (2026-10-12).** `Database\Seeders\ArianaMultiPlusThemeSeeder`
(seed `ariana-multiplus`, v1.0.0) delivers the requested multipurpose
corporate/store/personal Persian template using only existing canonical
block types — five professional slider families, Vazirmatn RTL (fa-IR),
virtual placeholder imagery, fully Canvas-editable props, and a
mobile-number-only identity (zero email anywhere in the persisted document;
`contact_split` deliberately excluded because its shared renderer
hardcodes an email placeholder). Seeds published + marketplace with an
honest `ThemeMarketplace` row; registered as a canonical source in
`ThemeCatalogRebuildCommand::CANONICAL_SOURCES`. Validation:
`ArianaMultiPlusThemeSeederTest` 6/6 (157 assertions),
`ThemeCatalogRebuildCommandTest` 8/8. Next gates: `theme-release:backfill`
for commercial eligibility, then explicit commit/push/deploy authorization
(ADR-019) — neither was run.

---

## Theme Builder Phase 11 — Modern RTL Header Step 1

**READY_FOR_FINAL_REVIEW_LOCAL (2026-10-01).** The first production UI block,
`header_modern_v1`, is registered in the canonical shared `theme-runtime`
registry with portable JSON metadata, server-side sanitized markup, packaged
RTL/responsive CSS, and a Block SDK subscriber. `bgColor`, `textColor`, and
`ctaColor` use the ADR-059 fast-path; structural `logoUrl` and `menuItems`
edits remain on the canonical POST slow-path. The public customer runtime now
loads the SDK after its lifecycle runtime so the accessible hamburger works
outside Canvas as well. Focused PHP (96 tests / 473 assertions), Node (48/48),
Chromium fast-path/responsive (2/2), and customer public-runtime contract
(1 test / 3 assertions) pass. No dependency, authoritative database,
commit, push, deployment, or production action occurred.

---

## Theme Builder Phase 3C — Dynamic Data Binding Milestone 2

**READY_FOR_FINAL_REVIEW_LOCAL (2026-09-26).** Two host-registered shared-runtime widgets (`dynamic_product_grid`, `dynamic_feed_slider`) now use a per-renderer `DataFetcher` and immutable, fail-closed `DataSourceConfig`. Static, allowlisted internal-query, and exact-host-allowlisted HTTPS API modes expose explicit loading/empty/error/success states. Customer-site reuses its tenant-scoped `ThemeDataBindingRegistry`; products support bounded `category_id` and `collection_slug` filters. The canonical `BlockRegistry` table and generic `BlockRenderer::renderBlock()` dispatch are unchanged; registration and rendering use the existing host/trait seams. Validation passes: Phase 3A/3B/3C 55/55 (1,027 assertions), FoodMart 20/20 (1,009 assertions and 70 golden hashes), structural JS 7/7, customer dynamic/FoodMart binding 11/11 (72 assertions), and Chrome browser acceptance 1/1. Commit, push, deployment, and production validation were not authorized and were not run.

---

## Theme Builder Phase 3C — Commercial Widget Library Milestone 1

**READY_FOR_FINAL_REVIEW_LOCAL (2026-09-26).** The shared runtime now exposes compositional feature, stats, CTA-band, and trust-badge building blocks without changing Canvas/Inspector core logic. Legacy `features_grid`/`stats_row` JSON documents retain their original fallback renderer; child-based documents use canonical `$inner` dispatch. Two Persian Section Library packages exercise the new hierarchy. Focused contracts, Phase 3A/3B compatibility, all 70 FoodMart golden hashes, structural JS, and real-browser insert/edit/save/reload/preview responsive acceptance pass. Commit, push, deployment, and production validation are not authorized and were not run.

---

## SleepShiman Home blue

**READY_FOR_FINAL_REVIEW_LOCAL (2026-09-24).** A draft-only 22-block RTL theme preset, versioned local assets, shared platform/customer renderer, Manual-first schemas, optional Products/Product Categories/Blog/Reviews bindings, real cart identity, asset localization inventory, scoped sliders, and responsive visual/browser acceptance are implemented. The isolated Canvas journey passes edit → live preview → save → reload → publish fixture → public render. No production publish, assignment, migration, deploy, commit, or push occurred. Exact Figma comparison remains pending because the configured Starter account exhausted its MCP call allowance; frame `2014:755` is therefore explicitly unverified. See `docs/theme-builder/SLEEPSHIMAN_HOME_BLUE_IMPLEMENTATION.md`.

---

## FoodMart Theme Continuation

**FOODMART_CANVAS_COMPLETION_GATE_COMPLETE_LOCAL (2026-09-23).** Manual-acceptance defects were reproduced and fixed: schema-driven logical item selection now focuses the clicked Hero slide; Hero structural repeater changes use complete defaults and a declarative document-level lifecycle refresh; `/canvas-preview` now builds the same `ThemeRuntimeDocument` and `layouts.canvas-theme` document as Public/Canvas with draft data and no editor bridge; and the existing palette now exposes a theme-presentation capability bridge for Products and Product Categories with deterministic before/after insertion. All 19 FoodMart types were schema-audited; empty schemas carry explicit infrastructure/domain-binding reasons. No migration, authoritative local DB write, git operation, or production operation occurred. Validation: ThemeCanvas 377/377 (1,844 assertions; two PHPUnit deprecations), focused customer 43/43 (563 assertions), focused platform 38/38 (1,051 assertions), and three isolated real-browser FoodMart journeys PASS.

**PHASE-4B_REAL_DATA_BINDING_COMPLETE_LOCAL (2026-09-23).** The accepted Phase 4A shared public/Canvas document runtime is unchanged. A narrow, generic, allowlisted binding layer now resolves existing customer-site Products and Product Categories into semantic data keyed by block ID; the shared FoodMart renderer retains presentation ownership. Five FoodMart sections can opt in, while unbound blocks retain byte-exact static reference output. No migration, new domain module, external API, authoritative database write, production operation, commit, push, or deployment occurred. Validation: customer-site ThemeCanvas 364/364 (1,710 assertions; two PHPUnit deprecations), focused Phase 4B 8/8 (58 assertions), saas-platform FoodMart/shared-runtime 45/45 (1,061 assertions), browser acceptance 1/1 with desktop/mobile/Canvas screenshots.

---

## Current Project

**Name:** SaaS Platform  
**Stack:** Laravel 10, PHP 8.4, MySQL, Redis, Tailwind CSS v4, Alpine.js, Flutter (mobile)  
**Repo root:** `c:\laragon\www\saas-platform`  
**Customer site repo:** `c:\laragon\www\customer-site`  
**Package namespace:** `saas-platform/modules-*`  

---

## Governance Status

**PHASE-008_ENTERPRISE_GOVERNANCE_V2_COMPLETE (2026-07-02), DELIVERY AMENDMENT ACTIVE (2026-07-03).** `PROJECT_CONSTITUTION.md` is the permanent authority; `AGENTS.md` is vendor-neutral orchestration; agent and workspace entrypoints are thin wrappers. ADR-018 defines the architecture. ADR-019 requires every completed task to be committed, pushed, synchronized to affected production servers, and health-verified.

---

## Current Module

**PHASE-009_INSTALLER_RECOVERY_CERTIFICATION_CONDITIONAL_DEPLOYED (2026-07-03).** Full code-level gap analysis completed. Critical restore, package-integrity, delete-resume, durable-final-backup, and recovery-cleanup defects were corrected and selectively deployed to production with SHA-256 verification and rollback archive `/var/backups/saas-platform/phase009-20260703-013616.tar.gz`. Full enterprise certification is withheld because four deployment drivers remain stubs, three install modes lack distinct execution, tenant-storage/multi-customer restore is incomplete, destructive failure drills and performance samples are absent, and PHPUnit is blocked by the local Composer dev autoloader. Canonical evidence: `FINAL_GAP_ANALYSIS.md` and the four PHASE-009 certification reports.

**PHASE-003H2_LOCAL_PC_DISASTER_RECOVERY_COMPLETE (2026-07-01). LEVEL 3 DR implemented: LocalPcPackageBuilder service builds portable ZIP packages (platform-only or full+customers) with zero absolute paths, zero server IPs, SHA-256 self-signed manifest, and zip-slip protection on extraction. Admin download UI in recovery-repository index. RestoreAdapter extended for local_pc source. PlatformInstallerController handles file upload, extract, verify. Source-select wizard now shows Local PC upload section with enctype=multipart/form-data. 6 files created/modified. Portable backup restores on any VPS/cPanel/Docker without modification. Deploy complete.**

**Previous: PHASE-003I_ARVAN_DNS_INTEGRATION_CERTIFIED (2026-06-30). Full Arvan DNS API integration, fully verified end-to-end in production. DnsProviderSetting (AES-256-GCM token storage), ArvanDnsProvider service (create/update/delete A records, propagation via Google DoH, health check), ConfigureDnsStage (pipeline stage 16, before ConfigureWebServerStage, with rollback), admin panel at /admin/infrastructure/dns-provider/, CredentialVault.rotate() covers DNS token. Token live (root_domain=safhenokhost.ir, is_active=true). 2 post-deploy bugs found+fixed: wrong layout (`admin.layouts.app`→`layouts.admin`), stored token had stray `apikey ` prefix (now auto-stripped in controller). Health check ok=true, domain recognized, create+delete A record verified live against Arvan API, listing 5 existing records verified. System ready for real customer installations to auto-provision DNS.**

**Previous: PHASE-003H_POST_DEPLOY_FIXES_COMPLETE (2026-06-30). Restore wizard end-to-end verified. MobilePatchRegistryAdapter log spam fixed. RestoreWizardController stream() return type fixed (StreamedResponse not Response). Stale restore queue/lock cleared. `E:\Backup-Platform` stray dir removed from public/. DR score "لاگ بازیابی" now OK. All workers running. Platform stable.**

**Previous: PHASE-003H_ENTERPRISE_DELETE_ENGINE_COMPLETE (2026-06-29). 14-stage reverse pipeline for complete customer deletion. Zero hardcoded values — all paths resolved from CustomerInstallation metadata. Transactional, idempotent, resumable. 4 delete policies. Comprehensive verification (12+ checks). Domain confirmation guard. SSE live progress. Post-deploy: php artisan migrate --force (2 migrations).**

**Previous: PHASE-003G_POST_INSTALL_COMPLETE (2026-06-29). 6 critical post-install bugs fixed. Tenant `tenent.safhenokhost.ir` fully operational: login→ForcePasswordChange→profile (200). Install package v1.0.1 activated. ProvisionLicenseStage uses LicenseServerService::issue() for PlatformLicense HMAC. CustomerReadyStage creates storage/installed.lock. GenerateEnvironmentStage adds LICENSE_VERIFY_SSL=false. CustomerPlatformSeeder seeds license record. EnsureLicenseValid allows admin.profile.* routes. Remaining: restore test + certification docs.**

**Previous: INFRA_WORKER_RECOVERY_COMPLETE (2026-06-29). Production infrastructure stabilized. deploy.sh on server fixed: BOM removed, supervisor group names corrected (saas-install-worker / saas-platform-worker), find syntax fixed. saas-install-worker stuck in STOPPING recovered via pkill+supervisorctl restart. Zombie reserved job for installation_id=13 cleared from Redis. Installation 13 marked failed (can be retried with fixed ExtractPackageStage). All 5 workers RUNNING. Queue [0] OK.**

**Previous: CUSTOMER_INSTALLATION_CERTIFIED (2026-06-29). Full 21-stage pipeline audit. 5 bugs fixed: BUG-CIE-001 Persian slug CRITICAL, BUG-CIE-002 PHP-FPM hardcoded socket CRITICAL, BUG-CIE-003 ZIP subdirectory HIGH, BUG-CIE-004 storage:link unverified MEDIUM, BUG-CIE-005 license key not in platform DB HIGH. Migration: add_license_key_to_sites. Certification: docs/CUSTOMER_INSTALLATION_CERTIFICATION.md.**

**Previous: P0_UPLOAD_PACKAGE_TIMEOUT_FIX_COMPLETE (2026-06-28). Critical fix for production UPLOAD_PACKAGE failure. Root cause: phpseclib3 SFTP session created with 10s default timeout; timeout_upload=1800 was in config but never applied. 7 root causes fixed: SFTP timeout, put() return value, empty rollback snapshot, duplicate checkpoint records, no upload retry, no partial cleanup, 1-retry rollback job. Added buildPreSnapshot() pattern, upload 5-phase logging, resumable upload/extraction, .cie_installing sentinel, rollback job 3-retry with backoff. Full analysis: docs/UPLOAD_PACKAGE_TIMEOUT_ANALYSIS.md.**

**Previous:** P1-004_LOCAL_RECOVERY_REPOSITORY_COMPLETE (2026-06-28). Local Recovery Repository implemented as part of Installer Core — Enterprise Recovery. New service LocalRecoveryRepository: disk-based backup copies with SHA-256 streaming verification, policy-driven (local/arvan/both), priority selection (local_first/arvan_first). Admin UI at /admin/infrastructure/recovery-repository. 7 new files, 8 modified. Restore wizard extended to 4 source types. Failure policy: local-fails→arvan continues; arvan-fails→local continues; BOTH-fail→abort. Migration: local_recovery_logs. All 33 specification requirements certified PASS.**

**Previous:** HOTFIX-003_PIPELINE_FIX_COMPLETE (2026-06-28). Customer Installation Pipeline fully operational. Root cause: no release package registered in DB → `UPLOAD_PACKAGE` stage failed. Fixes: (1) `local_path` column on `customer_installation_packages` bypasses Arvan cloud; (2) `customer-install:register-local-package` artisan command; (3) `CustomerPlatformSeeder` in customer-site creates tenant admin from .env; (4) `GenerateEnvironmentStage` generates random admin password + stores in installation `metadata`; (5) Show page displays admin credentials card (amber, select-all); (6) Delete (destroy) functionality for non-running installations with graceful SSH cleanup; (7) Package v1.0.0 registered + activated on production. Pipeline ready for end-to-end test.**

**Previous:** HOTFIX-003_AUTHENTICATION_UI_COMPLETE (2026-06-28). Enterprise Authentication UI completion. SSH driver: 3-option selector (existing key / generate new Ed25519 / password), 6-step key generation wizard with AJAX backend, SSH Education Panel with connection diagram. cPanel/DirectAdmin: 2-option selector (API Token recommended / Username+Password). Edit form: auth method selector, inline key generation, migration wizard banner for password-auth SSH servers. New route: POST /servers/generate-ssh-key. Controller: generateSshKeyPair() + credentialRules() for panel password auth. 3 docs created. ENTERPRISE_READY.**

**Previous:** PHASE-003D6: ENTERPRISE_AUTHENTICATION_ENGINE — COMPLETE (2026-06-28). SshKeyManager (Ed25519/RSA-4096 generate, import, install, test, activate, rotate, revoke), ApiTokenManager (store/replace/rotate/test/delete, masked display, health check), AuthenticationCenterController (6 sections: overview, ssh-keys, api-tokens, security-audit, migration-wizard), CredentialVault extended to rotate SshKey credentials. 6 views. 28 routes. 4 security docs. SecurityScore metric. BACKWARD COMPATIBLE.**

**Previous:** PHASE-003D.5: DEPLOYMENT_TARGET_UI_REFACTOR — COMPLETE (2026-06-28). Full UI refactor of Customer Deployment admin. All "سرور" renamed to "مقصد استقرار". Driver-aware create form with 5-type selector + Alpine.js dynamic fields. Driver-aware edit form (type locked). Capability preview grid auto-rendered from driver metadata. Index enhanced with type badges + capability chips + 5-driver support banner. driverMetaMap() as single source of truth — zero hardcoded driver logic in views.**

---

## Current Phase

**PHASE-003D5_COMPLETE (2026-06-28). Deployment Target UI refactor complete. create.blade.php: Step 1 type selector grid (VPS/DA/cPanel/SFTP/Docker + disabled K8s) + Step 2 Alpine.js dynamic form + capability preview. edit.blade.php: driver-aware static form (type locked), optional credential update, capability grid. index.blade.php: deployment target terminology throughout, 5-driver support banner, type badges, capability chips. Controller: driverMetaMap() single source of truth. 3 new docs generated.**

**Previous:** ARCHITECTURE_UPGRADE_001_COMPLETE (2026-06-27). Universal Deployment Engine architecture upgrade complete. DeploymentDriverInterface declared. SshDeploymentDriver (full). CpanelDeploymentDriver, DirectAdminDeploymentDriver, SftpDeploymentDriver, DockerDeploymentDriver (stubs). DeploymentTarget model + migration. 4 docs generated. All existing code backward compatible. ADR-014 recorded.

**Previous:** HOTFIX-003_COMPLETE (2026-06-27). Additional production bugs fixed: source-select Alpine CDN broken (same pattern as mode-select — replaced with vanilla JS), SlackAlertService ArgumentCountError in UpgradeAdapter.php (critical() 1-arg at rollback), SiteResourceAlertService.php (critical() 1-arg), CustomerReadyStage.php (wrong type for context arg). Customer-deployment/servers 500 was transient mid-deploy — key present, page returns 200. Deployed in `50ea792`.**

**Previous:** HOTFIX-002_COMPLETE (2026-06-27). Production acceptance failures fixed: sites.name SQL column missing (RestoreWizardController, fixed to orderBy('title')), Alpine x-show on mode-select button never re-evaluates (rewrote to vanilla JS with data-mode attributes). Deployed in `a5a1a09` + `f663f66`.**

**Previous:** HOTFIX-001_COMPLETE (2026-06-27). All 4 infrastructure module pages fixed. 3 root causes: InstallerService ParseError (];→};), RestoreWizardController::validate() method conflict (renamed to checkBackup), INSTALLER_MASTER_KEY missing. All pages verified: 302/200. Production STABLE.**

**Previous:** PHASE-003C_COMPLETE (2026-06-27). Real execution engine delivered. PostInstallValidationService (8 checks), SSH reconnect (MAX_RECONNECTS=2), INITIAL_CUSTOMER_BASELINE (mysqldump→SFTP→Arvan), CustomerInstallAcceptanceCommand. Migration for baseline/validation columns. Deployed to 87.107.12.81:9011.

**Previous:** PHASE-003B_COMPLETE (2026-06-27). Customer Installation Admin Center delivered. 3 controllers, 8 Blade views (dashboard, 8-step Alpine.js wizard, history, show, packages, server CRUD), 15 routes, AdminMenu entry. SSE real-time monitor, credential vault integration, manual rollback. 4 certification docs. Reuses PHASE-003A services without duplication.

**Previous:** PHASE-003A_FOUNDATION_CERTIFIED (2026-06-27). Customer Installation Engine Foundation complete and certified. 40+ files: 5 migrations, 5 models, 4 DTOs, 4 contracts, CredentialVault (AES-256-GCM), SshRemoteDriver (phpseclib3), FakeRemoteDriver, 20 stage classes, InstallationOrchestrator, RollbackService, 3 jobs, 2 commands, CustomerInstallationServiceProvider. All 31 tests pass (17 unit + 14 feature). Redis eager-connect bug fixed in SecurityPatchRegistry + MobilePatchRegistryAdapter. Deployed to 87.107.12.81:9011.

**Previous:** PHASE-002_ARCHITECTURE_COMPLETE (2026-06-27). Customer Installation Engine fully designed. 5 documents: ENGINE, PIPELINE, REMOTE_DEPLOYMENT, SECURITY, ROADMAP. No code written. 16-day implementation plan ready. Prerequisites: phpseclib, INSTALLER_MASTER_KEY, Arvan package bucket.

**Previous:** CORE_ENTERPRISE_CERTIFIED (2026-06-27). CORE_FREEZE_ACCEPTANCE_FINAL complete. 12/12 acceptance scenarios PASS. 0 critical blockers. Core Health 95/100. 4 certification docs generated. Phase 3 (Restore Engine Enterprise) APPROVED TO START.**

**Previous:** CORE_BLOCKERS_IMPLEMENTATION_COMPLETE (2026-06-27). All P0/P1/P2 blockers from certification audit resolved. Core Health raised 73→95/100. CORE_READY_FOR_FREEZE. 13 changes across 12 files. 3 new docs. Migration pending on production. Awaiting user approval to start Phase 3 (Restore Engine Enterprise).**

**Previous:** CORE_CERTIFICATION_PHASE1_COMPLETE (2026-06-27). Full audit of 12 core subsystems. Overall Core Health: 73/100. CORE_NOT_READY_FOR_FREEZE. 9 critical/high blockers identified. 5 docs generated: CORE_CERTIFICATION_MATRIX, CORE_SECURITY_AUDIT, CORE_SCALABILITY_AUDIT, CORE_RECOVERY_AUDIT, CORE_FREEZE_READINESS. No code built — audit only.

**Previous:** PLATFORM_INSTALLER_FOUNDATION_FINALIZED (2026-06-26). Installer Foundation upgraded to Enterprise level. New BaselineManifestService: SHA-256 streaming checksums, manifest.json (self-covering), auto-naming (INITIAL never overwritten), full integrity verification, read-only lock. Two-phase baseline: Phase 1 core (DB+.env+meta+manifest), Phase 2 finalize (reports+manifest update+read-only). InstallationReportService enrichWithBaseline() adds 8 new fields (baseline_path, manifest_checksum, snapshot_verification, overall_status, installation_certification, recovery_readiness_score, snapshot_status). Admin Panel: /admin/installer (InstallerAdminController — read-only, no delete/overwrite). Download manifest.json, baseline_meta.json, HTML/PDF reports. On-demand verification via POST /admin/installer/verify with path traversal guard. Admin menu: installer_status key added. 3 certification docs generated.**

**Previous:** PLATFORM_INSTALLER_STEP65_COMPLETE (2026-06-26). Installation Report (HTML+PDF) + POST-INSTALL SNAPSHOT implemented. InstallationReportService generates 30-field reports with PASS/WARNING/FAILED classification. DomPDF (v3.1.2) added for PDF generation. Reports stored permanently in storage/app/installation-reports/. UpgradeAdapter::createInstallationBaseline() creates INITIAL_INSTALLATION_BASELINE snapshot (DB+.env+reports). Download buttons on completion page. Middleware updated to allow complete+download routes when locked.**

**Previous:** PLATFORM_INSTALLER_PHASE1_COMPLETE (2026-06-26). Platform Installer scaffolding complete. 3 installation modes (Fresh/Restore/Upgrade), 7 service classes, 1 controller, 1 middleware, 20 installer views, 9 routes, admin menu entry. Reuses RestoreService, ArvanBackupService, DrReadinessScoreService, SlackAlertService. install.lock security mechanism. Standalone RTL dark mode Persian UI wizard. Architecture: PASS, Security: PASS, Reuse: PASS.**

**Previous:** PERSIAN_LOCALIZATION_GLOBAL_STANDARD_DEPLOYED (2026-06-26). Full Persian digit + Jalali date localization implemented across both repos. Centralized PersianFormatter layer, 8 Blade directives, global helpers autoloaded, all number_format() violations fixed, all date inputs converted to Jalali pickers, controllers updated for Jalali→Gregorian conversion. 4 certification docs generated.**

**Previous:** SITE_THEME_PRESET_FIX_DEPLOYED (2026-06-26). Bug fix: site theme presets now apply to the public customer site frontend; custom mode fully operational with 9 comprehensive color fields.

**Previous:** DISASTER_RECOVERY_CENTER_ENTERPRISE_READY (2026-06-26). DR Center Phase 2 Completion deployed — readiness score, backup age, simulation history, Arvan status.

**Previous:** DR_CENTER_OPERATIONAL (2026-06-26). Phase 2 complete. Full DR Center dashboard implemented and deployed.

**Previous:** RESTORE_WIZARD_OPERATIONAL (2026-06-26). Phase 1 complete.

**Previous:** INSTALLER_ARCHITECTURE_DECISION_COMPLETE (2026-06-26). Architecture-only phase. 5 decision documents produced. Zero code changes. LAUNCH FREEZE still active.

**Previous:** FINANCE_LEDGER_OPERATIONAL. 7-phase finance module complete.

**Previous:** LICENSE_SYNC_FALSE_WARNING_ELIMINATED. Customer dashboard no longer shows false "هشدار موقت لایسنس".

**Previous phase:** GO_LIVE_READY_WITH_WARNINGS (97/100). All pre-launch verification complete.

Fixes applied on production server (87.107.12.81):
- customer-site-worker FATAL → RUNNING (critical fix)
- PLATFORM_URL http → https on customer-site
- LOG_LEVEL debug → error on customer-site
- VITE_APP_URL corrected on saas-platform
- deploy.sh hardened to restart FATAL workers

**Previous:** PRE_LAUNCH_POLISH_AND_HARDENING complete. 6 phases done: Customer UX Polish (score 89→92), Admin UX Polish (score 90→93), SSL Hardening, Offsite Backup Audit, Monitoring Hardening (3 gaps implemented in ScanRuntimeAnomaliesCommand), Launch Day Runbook generated.

### TB3 Sprint 10 Summary (in progress)
- **GAP-001 CRITICAL ✅**: `MarketplaceThemeSeedCommand` — 12 themes across all 15 categories
- **GAP-002 CRITICAL ✅**: Migration rewritten with raw SQL + `Schema::hasColumn()` guards
- **GAP-003 CRITICAL ✅**: `MarketplaceSeedScoresCommand` + `scoreTheme` HTTP endpoint
- **BRK-001 ✅**: `ThemeMarketplaceQualityService` wired to `ThemeMarketplaceAdminController`
- **BRK-002 ✅**: `installs_count` increment endpoint + auto-bestseller at 10+ installs
- **BRK-003 ✅**: Backfill existing themes with `category` field
- **GAP-004 HIGH ✅**: Scoring dashboard view (`/admin/theme-marketplace/scoring`)
- **GAP-005 HIGH ✅**: Marketplace search (name/slug filter in index)
- **GAP-006 HIGH ✅**: Category filter dropdown in admin marketplace index
- **GAP-007 MEDIUM ✅**: Bestseller badge display + auto-promote logic
- **GAP-008 MEDIUM ✅**: New release badge display in index view
- **GAP-009 MEDIUM ✅**: Annual/Lifetime pricing UI + form inputs + updateListing() validation + persistence
- **GAP-011 LOW ✅**: Update notifications — installed_theme_version column + isOutdated() + outdatedLicensesCount() + admin badge
- **GAP-012 LOW ✅**: Demo data manifest — ThemeDemoDataService block scanner (14 types), preview page panel, POST /{theme}/demo-manifest
- **GAP-013 LOW ✅**: Preview page — /admin/theme-marketplace/{theme}/preview with full metadata, pricing cards, quality scores, screenshots
- **GAP-010 LOW ⏳**: Theme Bundle System — DEFERRED (requires theme_bundles table + separate purchase flow)

### Also completed in this session
- **SIDEBAR_UI_CERTIFIED**: Platform admin + customer-site sidebar spacing/height fixes
- **DATE_LOCALIZATION_CERTIFIED**: 72 Jalali/Persian date fixes across both repos
- **TB3_SPRINT9_5_CERTIFIED**: Visual Reverse Engineering Engine (7-phase pipeline)
- **Duplicate Notification Fix**: 51 view files cleaned, admin.blade.php auto-dismiss alerts

### TB3 Sprint 9.5 Summary
- 7-phase pipeline: DOM Extraction → Layout → Visual → Commerce → Similarity → Reconstruction → Validation
- 4 input modes: URL (HTTP fetch + DOMXPath), Screenshot (Claude Vision API), HTML (DOMDocument), Prompt (keyword heuristics)
- 6 reference sites for similarity scoring: Apple, Amazon, Malltina, Digikala, Stripe, Shopify
- Similarity engine: 4 dimensions × 6 sites, Euclidean RGB color distance, type-weighted overall score
- AI enrichment: Claude claude-sonnet-4-6 + PHP fallback (ThemePlaceholderService)
- Safe mode: no copyright copy — only design tokens (colors/fonts/layout) extracted
- Admin panel: `/admin/theme-builder/reverse-engineer` — form, result, export, install into Canvas
- `reverse_engineering_jobs` DB table with full phase-by-phase JSON columns

### Previous: TB-AI Studio + Import Pipeline — TB_AI_STUDIO_CERTIFIED (2026-06-20)
- Standalone PHP app at `c:\laragon\www\tb-ai-studio\`
- 4 AI providers: Claude, OpenAI, DeepSeek, Custom
- ZipExporter, SaasPlatformUploader, 5 Studio API endpoints, admin UI

### Previous: TB3 Sprint 8 — AI Theme Generator — CERTIFIED COMPLETE (2026-06-20)
- 4 input methods, 11 sections, ThemePack output, safe mode, PHP fallback, ai_generation_jobs table

TB3-01: block.props canonical everywhere (data→props normalization on load)  
TB3-02: Live iframe center panel replacing block-card-list  
TB3-03: Drag widget from library directly into canvas  

---

## Current Sprint

TB3 Sprint 2 (TB3-04+) — pending, awaiting user decision.

---

## Current Objective

TB3 Sprint 1 کامل شد. Canvas editor هر دو ریپو (platform + customer-site) اکنون دارای:
- live iframe preview با postMessage bridge
- device toggle (desktop/tablet/mobile)
- drag from library with drop zones
- 350ms debounce live prop updates (no reload for edits)
- block.props canonical everywhere

---

## Completed Work

### Platform Infrastructure (Phases 8.x)
- **Phase 8.0** — Security hardening (10 tasks, all complete)
- **Phase 8.1** — Package boundary repair — zero App\ imports in packages
- **Phase 8.2** — Production deployment & release safety
- **Phase 8.3** — Observability & telemetry governance — `telemetry_events` table, TelemetryManager, StructuredLogger, anomaly detection
- **Phase 8.4** — Autonomous runtime governance — circuit breakers, self-healing, policy engine, incident response
- **Phase 8.5** — Distributed scalability — tenant resource isolation, noisy-neighbor protection, queue sharding
- **Phase 8.6** — Plugin sandbox runtime & capability governance

### Ecosystem (Phase 9, Step 1+)
- **Phase 9 / Step 1** — Standardized Block SDK & DX — `ThemeBlockSDK` (`BaseBlock` + `defineBlock`), both authoring forms, unified `init`/`onUpdate`/`onRefresh`/`onDestroy` bridging, `data-tb-block-props` channel closed, published event schema, `reference_counter` worked example. See ADR-036.

### Frontend System (Phases 10.x)
- **Phase 10.0** — Canonical design-tokens.css, 13 x-core-ui:: components
- **Phase 10.1** — Enterprise Frontend Authority (100/100) — 28 canonical components, governance commands
- **Phase 10.2** — Zero-drift enforcement, CI pipeline
- **Phase 10.2.7** — Forms builder runtime perfection (Alpine/Blade `:attr` bug fixed)
- **Phase 10.2.8** — Tailwind v4.3.0 migration (postcss removed, @theme block, vite plugin)

### Forms Module (Phases 9.x)
- **Phase 9.0** — Enterprise form builder (templates, automations, analytics)
- **Phase 9.1** — Canonical frontend parity (97/100)
- **Phase 9.2** — Runtime stabilization (97/100)
- **Phase 9.4** — Realtime collaboration, AI-assisted operations
- **Phase 9.5-A** — Real AI provider integration (OpenAI + Claude, circuit breaker, quota management)

### Mobile & Messaging (Phases M2.x, M3.x)
- **Phase M2.0** — Flutter single-codebase client (Android/iOS/Windows/Linux/macOS)
- **Phase M2.1/M2.1.5** — OTA updates, offline cache, secure tokens
- **Phase M3.0** — Enterprise Theme Engine (8 presets, ThemeProfile, mobile API)
- **Phase M3.2** — Dual Messaging Architecture (Domain A: tenant, Domain B: platform)

### Education Module (Phases EDU-12 → EDU-15)
- **EDU (base)** — 12 migrations, 12 models, full service layer, 34 admin routes, AI stub
- **EDU-12** — Customer-site sync, differential sync, hash manifests
- **EDU-13** — (see EDU-13.5)
- **EDU-13.5 / 13.6 / 13.7** — Production hardening, security, data integrity, performance — **CERTIFIED BETA**
- **EDU-14A** — AI Engine Foundation: UserLearningProfile, KnowledgeGap, AIRecommendationScore, ContentReadiness
- **EDU-14A.1** — Stability & isolation remediation (all 5 FAIL findings resolved)
- **EDU-14B** — Intelligence Orchestration Layer: 4 services, 3 commands, /analytics API, 47+ tests
- **EDU-15** — AI Content Generation: 3 draft generators, 5 commands, /generated-content API, 13 test files, 100+ tests
- **EDU-15.2** — Forensic audit remediation: F-01 (module_slug bug), F-02 (failure logging), RC-01 (dedup index), S-02 (policy gate)
- **EDU-16** — Human Review Workflow: approve/reject endpoints, admin review dashboard, simplified state machine (draft→published|archived), 30 new tests, pending_review removed

---

## In Progress Work

None active. Last completed: RESTORE_WIZARD_OPERATIONAL (2026-06-26).

---

## Pending Work

| ID | Description | Depends On |
|----|-------------|------------|
| EDU-16 | Human review & approval workflow | EDU-15 ✅ |
| EDU-17 | AI provider live wiring (EDUCATION_AI_PROVIDER env) | EDU-16 |
| Phase 8.3a | Private Satis/Packagist package distribution | — |
| Phase 8.3b | Automated DB backup before deploy | — |
| Phase 8.3c | GitHub Actions / Envoyer CI pipeline | — |
| Phase 8.3d | Slack webhook alerting | — |
| Phase 8.4a | DB indexes on site_id columns | — |
| Phase 8.4b | Cache for domain resolution in TenantContext | — |
| Phase 8.4c | External alerting (critical anomaly → Slack) | — |
| Phase 8.4d | OpenTelemetry export (Jaeger/Tempo) | — |
| M2.1 remaining | iOS code signing, Firebase FCM injection, deep-link routing | — |

---

## Blocked Work

| ID | Description | Blocker |
|----|-------------|---------|
| AI provider live | Real LLM calls in education module | `EDUCATION_AI_PROVIDER` env + EDU-16 must be done first |
| Redis shared cache | Multi-node circuit breaker | Infrastructure decision |

---

## Current Risks

1. **EDU-16 prerequisite**: `STATUS_VALIDATION_FAILED` / `STATUS_PROVIDER_ERROR` constants exist in `EducationGenerationLog` but are never written. Analytics `generation_success_rate` always returns 1.0. Must wire failure log writes before analytics go live.
2. **Dedup index**: `edu_articles_ai_draft_unique` migration exists but must be run on all environments.
3. **`GET /api/v1/education/generated-content`** lacks full policy protection beyond `auth:sanctum` — `viewGeneratedContent` policy was added but review-action endpoints for EDU-16 must also have Gate checks.
4. **Tailwind v4 optimizer warnings**: `shadow-[var(--ui-shadow-*)]` produces Lightning CSS notices on build — non-breaking but should be resolved.

---

## Overall Platform Score

| Dimension | Score |
|-----------|-------|
| Security | 96/100 |
| Plugin Capability Governance | 98/100 |
| Observability | 82/100 |
| Runtime Governance | 98/100 |
| Scalability | 90/100 |
| Frontend Authority | 100/100 |
| Forms Module | 97/100 |
| Education Module (EDU-15) | ~93/100 (post-audit) |

---

## Restore Wizard (Phase 1) — COMPLETE

**Files created (2026-06-26):**
- `database/migrations/2026_06_26_000001_create_restore_logs_table.php`
- `app/Models/Infrastructure/RestoreLog.php`
- `database/factories/RestoreLogFactory.php`
- `app/Services/Infrastructure/RestoreService.php`
- `app/Jobs/RestoreTenantDatabaseJob.php`
- `app/Jobs/RestorePlatformStorageJob.php`
- `app/Http/Controllers/Admin/RestoreWizardController.php`
- `resources/views/admin/disaster-recovery/index.blade.php`
- `resources/views/admin/disaster-recovery/logs.blade.php`
- `resources/views/admin/disaster-recovery/log-show.blade.php`
- `tests/Feature/DisasterRecovery/RestoreWizardTest.php`
- `docs/RESTORE_WIZARD_SECURITY_AUDIT.md`
- `docs/RESTORE_WIZARD_TEST_PLAN.md`
- `docs/RESTORE_WIZARD_CERTIFICATION.md`

**Files modified:**
- `app/Services/Infrastructure/ArvanBackupService.php` (added listFiles, download, lastModified)
- `routes/web.php` (added 9 disaster-recovery routes)
- `app/Helpers/AdminMenu.php` (added disaster_recovery + restore_wizard menu entries)
- `resources/views/admin/partials/sidebar-icon.blade.php` (added 2 icons)

**Production steps required:**
1. `php artisan migrate` — creates restore_logs table
2. `php artisan queue:work --queue=restore` — start restore worker
3. Verify Nginx `fastcgi_read_timeout 300` for SSE

---

## Next Immediate Step

Begin **Phase 2 (DR Center)** or **EDU-16**: Human Review & Approval Workflow.

Steps:
1. Add `status` field transitions: `draft → pending_review → approved | rejected`
2. Implement `POST /api/v1/education/generated-content/{id}/approve`
3. Implement `POST /api/v1/education/generated-content/{id}/reject`
4. Build admin review dashboard view
5. Wire failure log writes (`STATUS_VALIDATION_FAILED`, `STATUS_PROVIDER_ERROR`)
6. Add Gate checks on all review-action endpoints (S-02 condition)
