# Header Base + Header Style Architecture Contract

> **Status:** Frozen — Phase 0 (Architecture Contract)  
> **Scope:** `saas-platform`, `theme-runtime`, and `customer-site`  
> **Related ADRs:** ADR-060, ADR-082, ADR-091, ADR-092  
> **Target First Adoption:** `header:header-corporate-v1` (Preset ID `14`, «هدر شرکتی شماره ۱ — پارس نوین»)  
> **Protected Legacy Asset (Untouched):** `header:header-hdr-shrkty-1` (Preset ID `20`)

---

## 1. Purpose & Non-Duplication Principle

This contract defines the canonical boundary between **Header Base Assets** (`nav_header`) and **Header Style Assets** (visual presentations such as `corporate_v1`) without introducing parallel sources of truth.

Existing canonical authorities retain their single responsibility:

| Existing Class | Retained Canonical Responsibility |
|---|---|
| `SharedHeaderSchema` | Single source of truth for Base Header inspector fields, panels, conditions, and base defaults |
| `HeaderStyleCatalog` | Marketplace/DB catalog, entitlement grants, scopes, `CONTENT_KEYS`, and backward-compatible API |
| `HeaderDataResolver` | Normalizes raw block `props` + render context (including 3-way `menu_source`) into a skin-neutral array |
| `HeaderSkinPolicy` | Runtime grant enforcement and legacy skin alias sanitization |
| `HeaderLayoutResolver` | N-row layout slot resolution (`header_rows`, `header_order`) |
| `InspectorFieldRegistry` | Schema-to-control normalization contract (`content`, `style`, `advanced`, `responsive`, `condition`) |
| `BaseStructureRegistry` | Protected `base:header` / `base:mobile-bottom-bar` identity and display formatting |
| `BlockRenderer` | Shared render dispatch (`renderBlock` → `renderNavHeader`) |
| `HeaderStyleService` (`customer-site`) | Grant-checked preview and non-destructive draft style application |

New Phase 1 classes **compose** these existing authorities:
- `HeaderStyleManifest`: immutable validated descriptor for a style asset.
- `HeaderStyleManifestValidator`: validates manifest structure, base compatibility, 3-tab inspector rules, and non-content-leakage.
- `HeaderStyleRegistry`: holds validated manifests and connects cleanly to `HeaderStyleCatalog`.
- `HeaderConfigurationResolver`: deterministic `Base Defaults → Style Defaults → Customer Overrides` pipeline with ownership auditing.
- `HeaderViewModel`: read-only render-time wrapper around `HeaderDataResolver::resolve()` (never a persistence model).
- `HeaderTemplateAdapterInterface`: contract for future Phase 2+ template adapters.

---

## 2. Base Header Contract (`base:header` / `nav_header`, version `1.0.0`)

All headers share a single canonical block type: `nav_header`. Visual variants are never standalone block types.

### 2.1 Public Base Capabilities & Data Paths

| Capability | Canonical Data Path(s) (`block.props.*`) | Required / Optional | Common Behavior |
|---|---|---|---|
| **Logo & Brand** | `logo_image`, `mobile_logo`, `logo_alt`, `logo_text`, `logo_svg`, `logo_url`, `logo_badge_*`, `logo_tagline`, `logo_height*` | Required slot (graceful fallback) | Home link, accessible alt/aria-label, responsive height |
| **Topbar** | `topbar_enable`, `topbar_text`, `topbar_phone`, `topbar_email`, `topbar_address`, `topbar_links`, `topbar_end_*`, `topbar_hide_mobile` | Optional (`topbar_enable`) | Renders only when enabled; disabling hides output, never removes capability |
| **Navigation** | `menu_source`, `nav_links`, `selected_menu_id`, `selected_page_ids`, `menu_align` | Required slot | 3-way source (`custom_links`, `menu_module`, `pages_module`) |
| **Mega Menu** | `nav_links[].has_mega`, `nav_links[].mega_columns`, `mega_layout`, `mega_icon_style` | Optional per item | Hover/click/keyboard toggle, ESC close, accessible `aria-expanded` |
| **Search** | `show_search`, `search_mode`, `search_placeholder`, `search_scope` | Optional (`show_search`) | Overlay/inline/icon mode; live form action |
| **CTA Actions** | `cta_text`, `cta_url`, `cta_icon`, `cta2_text`, `cta2_url`, `cta2_icon`, `phone` | Optional | Scheme-validated links, WCAG contrast, hover/focus states |
| **E-commerce & Utility Actions** | `show_cart`, `show_wishlist`, `show_account`, `show_login_btn`, `show_register_btn`, `show_dark_toggle` | Optional | Integrated with host endpoints & dark-mode toggle |
| **Social Links** | `social_links`, `show_social_topbar`, `show_social_main`, `social_style` | Optional | Uses shared `SocialNetworks` icon registry |
| **Mobile Drawer** | `burger_breakpoint`, `drawer_side`, `drawer_style`, `drawer_show_*` | Required on mobile | Focus-friendly open/close, backdrop, ESC close |
| **Mobile Bottom Bar** | `mobile_bottom_bar_enable`, `mobile_bottom_bar_items`, `mobile_bottom_bar_*` | Optional | Rendered outside `.canvas-site-header` with active route sync |
| **Sticky & Scroll** | `sticky`, `sticky_offset`, `sticky_shrink`, `shrink_on_scroll`, `scroll_progress_*` | Optional | Respects `prefers-reduced-motion` |
| **Accessibility & Direction** | `direction`, `menu_aria_label` | Base invariant | RTL-first logical properties, landmark `<header>`/`<nav>` |
| **Persistence** | `themes.header_blocks` (SaaS) / `settings.canvas_draft_data` → `active_canvas_theme_data` (Tenant) | Base invariant | Saved and published via `CanvasHostContract` |

### 2.2 Disabled vs Removed

- **Disabled capability:** Author toggles e.g. `show_search = false` or `topbar_enable = false`. Output is hidden, **but** the control and schema capability remain available for re-enabling.
- **Removed capability (FORBIDDEN):** A Style Manifest or Template Adapter is strictly forbidden from removing, suppressing, or permanently disabling any public Base capability.

---

## 3. Header Style Manifest Contract

Every Header Style registered in `HeaderStyleRegistry` MUST provide a valid manifest with these fields:

| Field | Type | Required | Description |
|---|---|---|---|
| `id` | `string` | Yes | Unique canonical style key (e.g., `corporate_v1`) |
| `version` | `string` | Yes | Semver string (`MAJOR.MINOR.PATCH`) |
| `base_type` | `string` | Yes | Must equal `'nav_header'` |
| `base_compatibility` | `string` | Yes | Semver constraint against `HeaderStyleCatalog::BASE_VERSION` (e.g., `'^1.0'`, `'1.0.*'`, `'>=1.0.0 <2.0.0'`) |
| `template_adapter` | `?string` | No | FQCN implementing `HeaderTemplateAdapterInterface` (null when using legacy/base renderer) |
| `css_assets` | `list<string>` | No | Style-scoped CSS asset identifiers/paths |
| `optional_js_adapter` | `?string` | No | Optional JS interaction hook identifier |
| `style_defaults` | `array<string, mixed>` | No | Visual/layout defaults ONLY (must NEVER contain `CONTENT_KEYS`) |
| `inspector_controls` | `array<string, array<string, mixed>>` | No | Additional style-specific fields injected into the 3 standard tabs |
| `responsive_rules` | `array<string, mixed>` | No | Breakpoint-level presentation metadata (`desktop`, `tablet`, `mobile`) |
| `preview_config` | `array<string, mixed>` | No | Read-only preview configuration (demo viewport, background, theme mode) |

Additional optional metadata: `title`, `preset_slug`, `grant`, `scope`, `apply_mode` (`fill` | `overwrite`), `render_skin`, `aliases`, `legacy_renderer` (`bool`).

---

## 4. Three-Tab Unified Inspector Rules

1. The Canvas Inspector preserves **exactly 3 tabs**: `content`, `style`, `advanced`. No new tab may be created for any style.
2. Duplicate style-named accordion groups are **forbidden** and rejected by `HeaderStyleManifestValidator`:
   - e.g. `هدر شرکتی شماره ۱`, `تنظیمات corporate_v1`, `رنگ‌های هدر شرکتی`, `تنظیمات اختصاصی corporate_v1`.
3. Shared controls are defined **once** in `SharedHeaderSchema`.
4. Style Manifest `inspector_controls` must declare an explicit `panel` in `['content', 'style', 'advanced']` and merge into the existing standard groups via `HeaderStyleRegistry::effectiveSchema($styleId, $entitlements)`.
5. Raw HTML and CSS are internal Style assets, never mixed into customer content fields.

---

## 5. Property Ownership & Configuration Resolver

### 5.1 Ownership Classes

| Class | Meaning | Examples |
|---|---|---|
| `base_owned` | Structural/runtime invariant owned by the Base Engine | `header_skin`, `_preset_slug`, `asset_version`, `direction`, `menu_aria_label` |
| `content_owned` | Authored customer content; **never overwritten by Style Defaults** | `logo_text`, `logo_url`, `logo_image`, `nav_links`, `menu_source`, `cta_text`, `cta_url`, `social_links`, `topbar_text`, `topbar_phone`, `topbar_email`, `mobile_bottom_bar_items` |
| `style_owned` | Visual/layout properties themeable by Style Defaults and overridable by the customer | `bg_color`, `text_color`, `min_height`, `content_max_width`, `header_radius`, `cta_bg_color`, `cta_radius`, `menu_color*`, `topbar_bg`, `topbar_gradient_*` |
| `customer_override_allowed` | Explicit flag indicating customer `block.props` may override the resolved value | `true` for all `content_owned`, `style_owned`, and `base_owned` editable props |
| `runtime_computed` | Derived strictly at render time; never persisted as raw config | resolved menu items, active route states, scoped CSS vars, `HeaderViewModel` |

### 5.2 Deterministic Resolution Order

```text
1. Base Defaults      (SharedHeaderSchema::defaultProps('default'))
2. Style Defaults     (HeaderStyleManifest::$styleDefaults — CONTENT_KEYS rejected!)
3. Customer Overrides (block.props — only recognized/allowed keys applied)
   ─────────────────────────────────────────────────────────────────
   → Resolved Header Configuration (resolved_props)
   → HeaderViewModel (read-only wrapper around HeaderDataResolver::resolve())
```

Unrecognized or disallowed keys in `style_defaults` or `customer_overrides` are reported in `rejected_style_keys` / `rejected_override_keys` for full auditability without silently mutating stored data.

---

## 6. Template Adapter Contract

Any future Template Adapter implementing `HeaderTemplateAdapterInterface` MUST:
1. Accept a read-only `HeaderViewModel` instance (`render(HeaderViewModel $viewModel): string`).
2. Support **all** public Base capabilities (`supportedCapabilities(): array`).
3. Consume real customer data from `$viewModel->data()` — never hardcode customer content.
4. Emit shared Canvas inspector attributes (`data-tb-inspector-target`, `data-tb-header-element`) and shared JS action contracts (`data-tb-hdr-*`).
5. Produce accessible, RTL-first, responsive HTML with scoped CSS classes (`.tb-nav-header--{style_id}`).

---

## 7. Live Canvas Compatibility (Phase 1)

- `panelFields(selectedTab)` in both `canvas.blade.php` and `canvas-editor.blade.php` remains untouched in Phase 1.
- `HeaderStyleRegistry::effectiveSchema($styleId, $entitlements)` produces the exact normalized array shape expected by `InspectorFieldRegistry::normalizeDefinition()` and `panelFields(selectedTab)`.
- `corporate_v1` is registered in `HeaderStyleRegistry` with `legacy_renderer = true`, so its current runtime render path (`BlockRenderer::renderNavHeader()` → `renderCorporateV1NavHeaderBody()`) runs identically with zero behavior change.
- Save, Undo/Redo, Live Preview (`render-block` → `replaceNode`), `active_canvas_theme_data`, `canvas_draft_data`, `ThemeInstanceRevision`, Preset ID `14`, `prism_*` props, and Preset ID `20` (`header-hdr-shrkty-1`) are all untouched.
