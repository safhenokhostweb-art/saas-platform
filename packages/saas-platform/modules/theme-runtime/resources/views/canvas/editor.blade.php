{{-- Unified Canvas Editor Shell (Single Source of Truth in theme-runtime).
     Both saas-platform (ThemeCanvasController) and customer-site
     (ThemeDesignController) render this shared shell, passing host-specific
     actions/panels via slots or @includeIf partials and gating features via
     $canvasCapabilities (window.CanvasCapabilities). --}}
<div
    id="tb-canvas-editor-shell"
    class="{{ $shellClass ?? 'flex flex-col h-screen bg-slate-100 overflow-hidden select-none' }}"
    x-data="{{ $alpineComponent ?? 'themeCanvas()' }}"
    x-init="{{ $alpineInit ?? 'init()' }}"
    x-cloak
    data-canvas-host="{{ $hostName ?? 'platform' }}"
    dir="rtl"
    @if(!empty($saveShortcut)) @keydown.ctrl.s.window.prevent="{{ $saveShortcut }}" @endif
    @if(!empty($extraDirectives)) {!! $extraDirectives !!} @endif
    @if(!empty($layoutAttributes)) {!! $layoutAttributes !!} @endif
>
    @if(isset($slot) && trim((string) $slot) !== '')
        {{ $slot }}
    @else
        @if(!empty($toolbarPartial))
            @includeIf($toolbarPartial)
        @elseif(isset($toolbar))
            {{ $toolbar }}
        @endif

        <div class="flex flex-1 min-h-0 overflow-hidden">
            @if(!empty($sidebarPartial))
                @includeIf($sidebarPartial)
            @elseif(isset($sidebar))
                {{ $sidebar }}
            @endif

            @if(!empty($stagePartial))
                @includeIf($stagePartial)
            @elseif(isset($stage))
                {{ $stage }}
            @endif

            @if(!empty($inspectorPartial))
                @includeIf($inspectorPartial)
            @elseif(isset($inspector))
                {{ $inspector }}
            @endif
        </div>

        @if(!empty($modalsPartial))
            @includeIf($modalsPartial)
        @elseif(isset($modals))
            {{ $modals }}
        @endif
    @endif
</div>

@if(!empty($includeSharedScripts))
@push('scripts')
@if(isset($canvasTreeLimits))
<script>
window.CANVAS_TREE_LIMITS = @json($canvasTreeLimits);
</script>
@endif
@include('theme-runtime::canvas.color')
@include('theme-runtime::canvas.controls')
@include('theme-runtime::canvas.icons')
@include('theme-runtime::canvas.tab-strip')
@include('theme-runtime::canvas.inspect')
@include('theme-runtime::canvas.editor-bootstrap', ['canvasStructuralServices' => ['theme-runtime::canvas.structural-services']])
@include('theme-runtime::canvas.section-library')
@if(!empty($hostScriptsPartial))
    @includeIf($hostScriptsPartial)
@elseif(isset($hostScripts))
    {{ $hostScripts }}
@endif
@endpush
@endif
