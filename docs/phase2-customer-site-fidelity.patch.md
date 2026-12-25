# Phase 2 customer-site patch (no repo changes applied)

Target repo: `C:\laragon\www\customer-site` (NOT modified)

## Required code changes
No customer-site source changes are required for Phase 2.

## Why
- `customer-site` uses the path repository package `../saas-platform/packages/saas-platform/modules/theme-runtime`, so these Phase 2 updates are already consumed:
  - `BlockRenderer` full-fidelity override/script wiring (`FidelityOverrideEngine`, `FidelityScriptRunner`)
  - `canvas/runtime.blade.php` cleanup + script re-init on `replaceNode`
  - generic inspector view: `theme-runtime::canvas.region-fidelity-inspector` (delegated by `full-fidelity-inspector`)
- `canvas-editor.blade.php` already includes `theme-runtime::canvas.full-fidelity-inspector`, which now delegates to the generic region inspector and preserves `data-testid="tb-full-fidelity-inspector"`.
- `ThemeDesignController::canvasRenderBlockAjax()` already renders through the shared `BlockRenderer`, so full-fidelity scripts/overrides execute with the same contract.

## Optional explicit include patch (only if you want to reference the new generic view name directly)
```diff
diff --git a/resources/views/admin/theme-design/canvas-editor.blade.php b/resources/views/admin/theme-design/canvas-editor.blade.php
--- a/resources/views/admin/theme-design/canvas-editor.blade.php
+++ b/resources/views/admin/theme-design/canvas-editor.blade.php
@@
-                    @include('theme-runtime::canvas.full-fidelity-inspector')
+                    @include('theme-runtime::canvas.region-fidelity-inspector')
```

## Verification to run in customer-site after pulling this package state
- Open Theme Design canvas editor, select a full-fidelity header/footer/section, confirm quick-edit color/link/text controls appear.
- Re-render/update a full-fidelity block and confirm custom JS re-initializes (no duplicate listeners/leaks).
