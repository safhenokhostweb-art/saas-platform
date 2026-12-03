{{-- Host capability contract for the shared Canvas editor.
     Every host passes $canvasCapabilities (an explicit map or the string
     "platform"/"tenant"); the shared partials read window.CanvasCapabilities
     instead of forking per host. Defaults to the platform set so existing
     preview surfaces that do not pass anything keep working unchanged. --}}
@php
    $__canvasCapabilities = \SaaSPlatform\ThemeRuntime\Canvas\CanvasHostCapabilities::normalize($canvasCapabilities ?? null);
@endphp
<script>
window.CANVAS_CAPABILITIES = @json($__canvasCapabilities);
window.CanvasCapabilities = Object.freeze({
    all: window.CANVAS_CAPABILITIES,
    has: function (feature) { return window.CANVAS_CAPABILITIES[feature] === true; },
    any: function (features) {
        return (features || []).some(function (feature) { return window.CANVAS_CAPABILITIES[feature] === true; });
    },
});
</script>
