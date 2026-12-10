{{-- Phase 6.1-B â€” the ONE include every host Canvas editor page needs.
     Hosts previously had to remember a fragile include ORDER:

         theme-runtime::canvas.runtime        (protocol bridge, required first)
         theme-runtime::canvas.block-sdk       (block SDK, required second)
         theme-runtime::canvas.identity        (identity contract, required third)
         <host's own structural services>      (hard-requires the identity contract)
         <host's own interaction runtime>      (before the structural services on
                                               the platform's live preview)

     canvas-live-preview.blade.php shipped without the identity include once
     and threw 'CanvasIdentity contract is required' at runtime. This partial
     makes the correct order un-forgettable: hosts include this one view and
     cannot get the sequence wrong. The interaction runtime is loaded here
     too (before the structural services) so the whole bridge is one line;
     @includeIf keeps hosts without interaction widgets working unchanged.

     Phase 9 / Step 1 added the block SDK at position 2: it is the standardized
     developer layer over the runtime bridge, it hard-depends on the runtime,
     and nothing below it depends on the SDK, so it can be inserted without
     disturbing any existing pair.

     Contract (do not reorder without bumping both):
       0. capabilities â€” host feature flags (window.CanvasCapabilities);
                       both hosts render the same partials and gate UI on it.
       1. runtime   â€” version-gated ThemeCanvasRuntime protocol bridge.
       2. block-sdk â€” version-gated ThemeBlockSDK (requires 1; defines no
                      blocks on its own, so pure preview surfaces are safe).
       3. identity  â€” version-gated CanvasIdentity contract; nothing below
                      it may run without window.CanvasIdentity.version === 1.
       4. host structural services partial (structural services hard-depend
          on the identity contract â€” fail-fast instead of a null deref).
       5. interaction runtime (interaction widgets render as sanitized
          data-tb-interaction intention attributes; this is the listener).

     $canvasStructuralServices: Blade view of the host's structural-services
     partial. Defaults to the platform's own partial; customer-site passes
     its own view name. Required on every editor page: identity + structure
     are a pair, and silently dropping the services half would let an editor
     type a tree the services were built to reject. Pass [] only for pure
     preview surfaces that render, never author.
--}}

@include('theme-runtime::canvas.capabilities')
@include('theme-runtime::canvas.runtime')
@include('theme-runtime::canvas.block-sdk')
@include('theme-runtime::canvas.identity')

<script>
(function () {
    'use strict';

    // Fail-fast version gate â€” a missing or mismatched contract must never
    // be silently ignored (silent drift is how "works on my machine" editor
    // bugs ship): platform and customer MUST run the same contract.
    var v = window.CanvasIdentity && window.CanvasIdentity.version;
    if (v !== 1) {
        throw 'CanvasIdentity contract is required (found ' +
            (v === undefined ? 'no version' : 'version ' + v) +
            ' â€” refresh the theme-runtime package)';
    }
    if (!window.ThemeCanvasRuntime || window.ThemeCanvasRuntime.version !== 1) {
        throw 'ThemeCanvasRuntime contract is required before structural services';
    }
    if (!window.ThemeBlockSDK || window.ThemeBlockSDK.version !== 1) {
        throw 'ThemeBlockSDK contract is required before structural services';
    }
})();
</script>

@foreach($canvasStructuralServices ?? ['theme-runtime::canvas.structural-services'] as $__canvasServicePartial)
@include($__canvasServicePartial)
@endforeach

@includeIf('theme-runtime::interaction.runtime')

@php
    $siteHeaderScriptPath = \SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider::siteHeaderScriptPath();
    $siteHeaderScript = is_file($siteHeaderScriptPath) ? file_get_contents($siteHeaderScriptPath) : '';
    if ($siteHeaderScript === false || $siteHeaderScript === '') {
        throw new \RuntimeException('Theme runtime packaging fault: site-header.js is missing.');
    }
@endphp
<script data-tb-block-asset="site_header">{!! $siteHeaderScript !!}</script>




