# Phase 3 — customer-site region style apply alignment (patch note)

Applied in `C:\laragon\www\customer-site`. The customer app consumes `theme-runtime` via the local path package, so Phase 2/3 runtime changes (fidelity override/script/descriptor, region renderer registry, region layout resolver, normalized preview descriptor metadata) are available automatically. Customer-side alignment now adds `RegionStyleService`, generic region style apply/default endpoints, and full-fidelity descriptor normalization while leaving the existing header endpoints and response contracts intact.

## Goal
Generalize customer-site header-only style apply into a reusable `RegionStyleService` while preserving existing `HeaderStyleService` behavior and `mergeCorporateFactoryContent` semantics.

## Recommended patch (apply in `C:\laragon\www\customer-site`)

1. **Introduce `RegionStyleService` (new)**
   - API:
     - `applyStyle(string $region, array $props, string $styleKey, ?SiteAssetEntitlements $entitlements = null, string $target = 'both'): array`
     - `defaultProps(string $region, string $styleKey, string $target = 'both'): array`
     - `normalizeStyleKey(string $region, array $props): string`
   - Dispatch by region:
     - `header` -> delegates to existing `HeaderStyleService` (no behavior change).
     - `footer` -> uses `SaaSPlatform\ThemeRuntime\Footer\FooterStyleCatalog` (`filterPatchForTarget` / `defaultPropsForTarget` / `applyMode` / `regionStylePolicy`).
     - `section` -> uses `SaaSPlatform\ThemeRuntime\Section\SectionStyleCatalog`.
   - Keep `HeaderStyleService` as the header implementation; `RegionStyleService` composes it.

2. **Keep `mergeCorporateFactoryContent` header-specific**
   - Do not move corporate factory merge into generic footer/section apply.
   - In `RegionStyleService::applyStyle()`, only call `mergeCorporateFactoryContent` when `$region === 'header' && $normalizedStyle === 'corporate_v1'` (same as current `HeaderStyleService`).

3. **Controller alignment (`ThemeDesignController` / canvas controllers)**
   - Replace header-only style-apply calls with `RegionStyleService` where the block type is `nav_footer` or `section`/`section_base`.
   - Preserve current header endpoints/payload shape (`header_style_key`, `header_style_target`) for backward compatibility; add generic aliases (`region_style_key`, `region_style_target`, `region`) when convenient.

4. **Metadata / descriptor normalization**
   - When applying style to full-fidelity custom assets, preserve `custom_html/custom_css/custom_js/custom_render_mode` and run `FidelityDescriptor::normalizeProps()` so quick-edit metadata stays consistent (same as saas-platform Phase 2/3).

## Minimal behavioral contract
- Existing header style apply responses remain byte/shape compatible.
- `corporate_v1` keeps factory-content merge behavior (no regression).
- Footer/section style apply only patches allow-listed style keys (content keys remain protected by catalog policy).
- Full-fidelity assets keep descriptor/quick-edit fields after style apply.

## Suggested tests in customer-site
- Feature: header corporate_v1 apply still merges factory content (existing behavior).
- Feature: footer style apply patches style keys but preserves brand/menu/content keys.
- Feature: section style apply preserves content keys and normalizes full-fidelity descriptor props.
