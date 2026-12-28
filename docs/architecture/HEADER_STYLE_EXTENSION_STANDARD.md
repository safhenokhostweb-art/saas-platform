# Header Style Extension Standard (`nav_header` / `SharedHeaderSchema`)

> Canonical developer guide for adding new Header Styles on top of the shared `nav_header` Header Base without creating parallel schemas, renderers, data models, or persistence paths (ADR-067, ADR-082, ADR-091, ADR-092).

---

## 1. Header Base Contract (`nav_header` / `SharedHeaderSchema`)

All headers—regardless of visual style—are instances of the single `nav_header` block type defined in `packages/saas-platform/modules/theme-runtime/src/Header/SharedHeaderSchema.php`.

**Owned by Header Base (`SharedHeaderSchema` + `BlockRenderer`):**
- Core structure: topbar, main row, navigation row, mobile drawer, mobile bottom bar.
- Brand & logo: `logo_text`, `logo_subtitle`, `logo_image`, `logo_url`, `logo_height`.
- Navigation & Mega Menu: unified `nav_links` repeater (`label`, `url`, `icon`, `has_mega`, `mega_enabled`, `mega_columns[]` with `title` and `items[]`).
- Actions & support: `cta_text`, `cta_url`, `cta2_text`, `cta2_url`, `phone`, `email`, `social_links`.
- Layout & ordering: `header_order` (in Content tab, `group => 'چیدمان'`), `header_rows`, `menu_align`, `direction`.
- Accessibility & behavior: semantic `<button type="button">` for Mega Menu triggers (`aria-expanded`, `aria-haspopup`, `aria-controls`), keyboard navigation (`Tab`, `Shift+Tab`, `Enter`, `Space`, `Escape`), and outside-click dismissal.
- Persistence: single `blocks` JSON payload (`CanvasHeaderPreset` in SaaS, `ThemeInstanceRevision` / `active_canvas_theme_data` in Customer Site).

**Rules:**
- Never create a new block type for a header style.
- Never duplicate `nav_links`, `mega_columns`, or `cta_*` schemas.
- Keep all general controls inside the existing three panels: `content` (محتوا), `style` (استایل), and `advanced` (پیشرفته). Keep `header_order` (چیدمان) in `content`.

---

## 2. Header Style Contract

A **Header Style** is a presentation and default-preset layer over `nav_header`. It owns:
- Visual design, colors, spacing, radii, shadows, and responsive presentation.
- Skin-specific CSS scoped under `.tb-nav-header--<skin>`.
- Style defaults and allowed visual override props.
- Canonical skin key, asset slug, and aliases.

Three registries connect every Header Style to the Header Base:
1. `HeaderStyleCatalog` (`packages/saas-platform/modules/theme-runtime/src/Header/HeaderStyleCatalog.php`) — single source of truth for style metadata, `asset_slug`, `render_skin`, `preset_slug`, `apply_mode`, and `grantFor`/`isAllowed`.
2. `HeaderSkinPolicy` (`packages/saas-platform/modules/theme-runtime/src/Header/HeaderSkinPolicy.php`) — maps skin aliases to canonical skin keys and governs skin-scoped props.
3. `HeaderLayoutResolver` (`packages/saas-platform/modules/theme-runtime/src/Header/HeaderLayoutResolver.php`) — maps each skin and its aliases to its row/slot layout definition.

---

## 3. Step-by-Step: Adding a New Header Style

### Step 1: Register the Style in `HeaderStyleCatalog`
Add an entry to `HeaderStyleCatalog` with:
- `key`: canonical snake_case skin key (e.g. `corporate_v1`)
- `asset_slug` & `preset_slug`: `header-<kebab-key>` (e.g. `header-corporate-v1`)
- `render_skin`: canonical skin key
- `label`, `apply_mode` (`fill` or `overwrite`), and default visual props
- Alias mappings in `HeaderStyleCatalog` normalization map (`corporate-v1`, `header-corporate-v1`, `header_corporate_v1` → `corporate_v1`).

### Step 2: Register Skin & Aliases in `HeaderSkinPolicy` and `FidelityModePolicy`
- Add the canonical key and all aliases to `HeaderSkinPolicy` so `SharedHeaderSchema` and `HeaderStyleService` resolve them uniformly.
- If the style has a dedicated canonical renderer branch in `BlockRenderer`, add its key to `FidelityModePolicy::CANONICAL_ONLY_SKINS` so it always renders canonically rather than falling back to `full_fidelity` HTML.

### Step 3: Define Layout Presentation in `HeaderLayoutResolver`
- Map the canonical skin key and aliases to the appropriate row/slot definition (e.g. `$threeRowCorporate`) in `HeaderLayoutResolver::definitions()`.

### Step 4: Add Canonical Render Branch (Only if Markup Structure Differs)
- In `BlockRenderer`, render from the **exact same** `$props` (`nav_links`, `mega_columns`, `cta_text`, `logo_text`, etc.).
- Add the root skin class `.tb-nav-header--<skin-kebab>` on the outer `.tb-nav-header` element.
- For Mega Menu items (`$hasMega`), always emit `<button type="button" class="... tb-mega-menu-trigger" aria-expanded="false" aria-haspopup="true" aria-controls="<panelId>">` paired with `<div id="<panelId>" class="..." role="menu">`.

### Step 5: Add Scoped CSS in `theme-runtime-header.css`
- Scope all style rules under `.tb-nav-header--<skin-kebab>`.
- For hover/focus-opened Mega Menus, **always** exclude `.tb-mega-suppress`:
  ```css
  .tb-nav-header--<skin> .tb-nav-item:is(:hover,:focus-within):not(.tb-mega-suppress) > .tb-mega-panel,
  .tb-nav-header--<skin> .tb-nav-item.tb-mega-open > .tb-mega-panel {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
  }
  ```
- Verify zero horizontal overflow (`scrollWidth <= clientWidth`) at `1440px`, `768px`, and `390px`.

### Step 6: Add JavaScript Behavior in `site-header.js` (Only if Needed)
- Reuse existing delegation in `site-header.js` whenever possible.
- Any new IIFE or listener block **must** have an idempotent `window.__tb...Bound` guard so re-evaluating `site-header.js` in Live Preview never registers duplicate `click`/`keydown` listeners.
- Handle:
  - Click toggle (`tb-mega-open` + `tb-mega-suppress = !open`, `aria-expanded`)
  - Outside click & sibling nav-item click dismissal
  - `Enter` & `Space` (`event.preventDefault()`) activation
  - `Escape` close + `.tb-mega-suppress` + focus return to trigger
  - `mouseout` / `focusout` cleanup of `.tb-mega-suppress`

### Step 7: Add Skin-Scoped Controls (Only When Necessary)
- Add fields to `SharedHeaderSchema` with explicit `'panel' => 'content'|'style'|'advanced'` and `'condition' => ['header_skin' => '<skin>']` so controls never leak into other skins (ADR-091).
- Never create a parallel Mega Menu repeater; reuse `nav_links` + `mega_columns` in both `live-studio.blade.php` and `canvas-editor.blade.php`.

### Step 8: Register Preset Asset
- Provision an idempotent migration or preset record in `canvas_header_presets` (`header:<slug>`) with valid `blocks` (`type => 'nav_header'`, `props['header_skin'] => '<skin>'`).

---

## 4. Verification & Release Checklist

1. **SaaS Platform Tests:**
   - `php -l` on modified PHP files
   - `php artisan test tests/Unit/ThemeBuilder/Adr082InspectorControlsTest.php tests/Feature/Admin/LiveAssetStudioTest.php`
   - `node --test tests/js/*.test.mjs`
2. **Package Sync & Customer Site Tests:**
   - Byte-sync `packages/saas-platform/modules/theme-runtime` → `customer-site/vendor/saas-platform/modules-theme-runtime` (or `composer update saas-platform/modules-theme-runtime`).
   - `vendor/phpunit/phpunit/phpunit -c phpunit.xml tests/Feature/ThemeCanvas/ThemeRuntimePackageDriftTest.php tests/Feature/ThemeCanvas/StructuredRepeaterAuthoringTest.php`
3. **Browser Acceptance:**
   - Live Studio (`admin/canvas-assets`): Content tab «چیدمان», visual Mega Menu edit, Save & Reload persistence.
   - Customer Site isolated preview / active site: Desktop hover/click/outside-click, `Tab`/`Shift+Tab`/`Enter`/`Space`/`Escape`, `768px` tablet, `390px` mobile drawer/accordion & `scrollWidth <= clientWidth`, `0` JS console errors.
4. **Release Order:**
   - Always release **`saas-platform` first**, then **`customer-site`** via Deployment Hub (`AGENTS.md`).

---

## 5. Reference Example: `corporate_v1` (`header:header-corporate-v1`)

| Layer | File / Component | Role for `corporate_v1` |
|---|---|---|
| Schema | `SharedHeaderSchema.php` | Defines `nav_links`, `mega_columns`, `header_order` (`panel: content`, `group: چیدمان`), and `corporate_*` fields conditioned on `header_skin = 'corporate_v1'`. |
| Catalog & Policy | `HeaderStyleCatalog.php`, `HeaderSkinPolicy.php`, `FidelityModePolicy.php` | Registers `corporate_v1` (`header-corporate-v1`), aliases, and enforces canonical rendering. |
| Layout | `HeaderLayoutResolver.php` | Maps `corporate_v1` and aliases to `$threeRowCorporate`. |
| Renderer | `BlockRenderer.php` | `renderCorporateV1NavHeaderBody()` + `renderCorporateMegaPanel()` emit `.tb-nav-header--corporate-v1`, `<button class="tb-corp-nav-link tb-mega-menu-trigger" aria-controls="...">`, and `<div id="..." class="tb-corp-mega" role="menu">`. |
| CSS & JS | `theme-runtime-header.css`, `site-header.js` | `.tb-corp-mega` uses `:is(:hover,:focus-within):not(.tb-mega-suppress)` (`200ms` CSS transition); `site-header.js` guards IIFE 2 with `window.__tbCorpV1SiteHeaderBound` and handles click, outside/sibling close, `Enter`/`Space`/`Escape`, and mobile drawer/accordion. |
| Studio | `live-studio.blade.php` | `navLinksControl()` edits `nav_links` + `mega_columns` + nested `items` in place on the unified `blocks` payload. |
| Preset | `CanvasHeaderPreset` ID `14` | `slug: header-corporate-v1`, `v1.0.5`, 7 `nav_links`, 2-column Mega Menu on `خدمات`. |
