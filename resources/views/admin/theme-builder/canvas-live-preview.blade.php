<!DOCTYPE html>
@php
    $seoService = app(\App\Services\Seo\SeoService::class);
    $metaData = $seoService->resolveForPreview();
    $metaArray = $metaData->toArray();
@endphp
{{-- Phase 3A: direction from the canonical projection (settings envelope →
    legacy global_styles → locale → host default), resolved in
    ThemeCanvasController::livePreview() — no longer hardcoded rtl. --}}
<html lang="{{ $metaArray['language'] }}" dir="{{ $metaArray['direction'] }}">
<head>
<meta charset="UTF-8">
<script>(function(){
    var KEY = 'tb-theme';
    function apply(p) {
        var resolved = p === 'dark' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', resolved);
        document.documentElement.setAttribute('data-theme-pref', resolved);
        document.documentElement.classList.toggle('dark', resolved === 'dark');
        document.documentElement.classList.toggle('tb-dark-mode', resolved === 'dark');
        if (document.body) {
            document.body.classList.toggle('dark', resolved === 'dark');
            document.body.classList.toggle('tb-dark-mode', resolved === 'dark');
        }
        try {
            localStorage.setItem('theme', resolved);
            localStorage.setItem(KEY, resolved);
        } catch (e) {}
    }
    var pref = 'light';
    try {
        var stored = localStorage.getItem(KEY) || localStorage.getItem('theme');
        pref = stored === 'dark' ? 'dark' : 'light';
    } catch (e) {}
    apply(pref);
    window.__tbTheme = {
        get: function () { return pref; },
        set: function (p) {
            pref = p === 'dark' ? 'dark' : 'light';
            apply(pref);
            document.dispatchEvent(new CustomEvent('tb-theme-change', { detail: { pref: pref, resolved: pref } }));
        },
        cycle: function () {
            this.set(pref === 'dark' ? 'light' : 'dark');
        }
    };
    document.addEventListener('DOMContentLoaded', function () { apply(pref); });
})();</script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<x-seo-meta :meta-data="$metaData" />
{{-- Phase 0.4 (ADR-063): local Vazirmatn, exactly as customer-site's live
     page loads it — no Google Fonts. --}}
<link rel="preload" as="font" href="{{ asset('assets/fonts/vazirmatn/Vazirmatn-Regular.woff2') }}" type="font/woff2" crossorigin>
<link rel="preload" as="font" href="{{ asset('assets/fonts/vazirmatn/Vazirmatn-Bold.woff2') }}" type="font/woff2" crossorigin>
<style>@include('theme-runtime::css.fonts')</style>
<style>
*, *::before, *::after { box-sizing: border-box; }
html, body { max-width: 100%; overflow-x: clip; }
html { scroll-behavior: smooth; }
{{-- Canvas fidelity fix (2026-09-20): this iframe is what the Canvas
     editor's WYSIWYG surface actually shows — it used to carry its own
     independently hand-maintained, materially incomplete CSS subset (no
     theme-runtime::css.contract at all; zero rules for nav_header/
     nav_footer, hero_split/hero_gradient, gallery, promo_banner/countdown,
     wishlist/loyalty/installment) that had silently drifted from
     canvas-preview.blade.php's parity-audited copy. Root cause of the
     "navigation renders as raw unstyled links" / "hero renders as a
     placeholder" symptoms: the real block markup was always correct, it
     simply had no CSS to render with in this specific view. Now shares the
     exact same partial (which itself pulls in theme-runtime::css.contract)
     as canvas-preview.blade.php — a single, un-driftable source for both.
     Do not re-add any of these rules locally; edit the partial. --}}
@include('theme-runtime::canvas.css-contract')

/* ── Editor canvas overlay styles ── */
.tb-canvas-block {
    position: relative;
    cursor: pointer;
    outline: 2px solid transparent;
    outline-offset: 0;
    transition: outline-color 0.12s ease;
    min-height: 16px;
}
.tb-canvas-block:hover {
    outline: 2px solid rgba(99, 102, 241, 0.55);
}
.tb-canvas-block.tb-selected {
    outline: 2px solid #4f46e5;
    box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.12);
}
.tb-mobile-bottom-bar[data-tb-block-id] {
    outline-offset: -2px;
}
.tb-block-badge {
    display: none;
    position: absolute;
    top: 0;
    right: 0;
    z-index: 200;
    background: #4f46e5;
    color: #fff;
    font-size: 10px;
    font-family: 'Vazirmatn', sans-serif;
    font-weight: 600;
    padding: 2px 7px;
    border-radius: 0 0 0 5px;
    pointer-events: none;
    white-space: nowrap;
    line-height: 1.6;
}
.tb-canvas-block:hover .tb-block-badge,
.tb-canvas-block.tb-selected .tb-block-badge {
    display: block;
}
.tb-drag-handle {
    display: none; position: absolute; inset-block-start: 4px; inset-inline-start: 4px;
    z-index: 240; width: 28px; height: 28px; border: 0; border-radius: 6px;
    background: #4338ca; color: #fff; cursor: grab; touch-action: none;
    align-items: center; justify-content: center; font-weight: 800; letter-spacing: -3px;
    box-shadow: 0 2px 8px rgba(15,23,42,.24);
}
.tb-canvas-block:hover > .tb-drag-handle,
.tb-canvas-block.tb-selected > .tb-drag-handle { display: flex; }
.tb-drag-handle:focus-visible { display: flex; outline: 3px solid #f59e0b; outline-offset: 2px; }
body.tb-pointer-dragging { cursor: grabbing; user-select: none; }
.tb-canvas-block.tb-drop-before { box-shadow: inset 0 4px 0 #4f46e5 !important; }
.tb-canvas-block.tb-drop-after { box-shadow: inset 0 -4px 0 #4f46e5 !important; }
.tb-canvas-block.tb-drop-inside { outline: 3px dashed #4f46e5 !important; outline-offset: -5px; }
.tb-canvas-block.tb-drop-invalid { outline: 3px dashed #dc2626 !important; cursor: not-allowed; }

/* ── Drop zones (TB3-03) ── */
.tb-drop-zone {
    height: 0;
    margin: 0;
    transition: height 0.15s ease, opacity 0.15s ease;
    position: relative;
    overflow: visible;
    opacity: 0;
}
body.tb-drag-active .tb-drop-zone {
    height: 10px;
    opacity: 1;
    background: rgba(99, 102, 241, 0.08);
    border-radius: 5px;
}
.tb-drop-zone.tb-drop-active {
    height: 10px !important;
    opacity: 1 !important;
    background: #4f46e5 !important;
    border-radius: 5px;
}
.tb-drop-zone.tb-drop-active::before {
    content: '';
    position: absolute;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    width: 14px;
    height: 14px;
    background: #4f46e5;
    border-radius: 50%;
    border: 3px solid #fff;
    box-shadow: 0 0 0 2px #4f46e5;
}

/* ── Visibility toggles (TB3-05 advanced tab) ── */
@media (min-width: 1024px) { .tb-hide-desktop { display: none !important; } }
@media (min-width: 768px) and (max-width: 1023px) { .tb-hide-tablet { display: none !important; } }
@media (max-width: 767px) { .tb-hide-mobile { display: none !important; } }

/* ── Entrance animations (TB3-05) ── */
@keyframes tb-fade-in    { from { opacity: 0; } to { opacity: 1; } }
@keyframes tb-slide-up   { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }
@keyframes tb-slide-right{ from { opacity: 0; transform: translateX(-30px); } to { opacity: 1; transform: translateX(0); } }
@keyframes tb-zoom-in    { from { opacity: 0; transform: scale(0.88); } to { opacity: 1; transform: scale(1); } }
@keyframes tb-bounce-in  { 0% { opacity:0; transform:scale(0.3); } 50% { opacity:1; transform:scale(1.05); } 70% { transform:scale(0.9); } 100% { transform:scale(1); } }
.tb-animate-fade-in     { animation: tb-fade-in     var(--tb-animate-dur, 600ms) ease both; }
.tb-animate-slide-up    { animation: tb-slide-up    var(--tb-animate-dur, 600ms) ease both; }
.tb-animate-slide-right { animation: tb-slide-right var(--tb-animate-dur, 600ms) ease both; }
.tb-animate-zoom-in     { animation: tb-zoom-in     var(--tb-animate-dur, 600ms) ease both; }
.tb-animate-bounce-in   { animation: tb-bounce-in   var(--tb-animate-dur, 700ms) ease both; }

/* ── Inline editing (TB3-04) ── */
[data-tb-editable][contenteditable="true"] {
    outline: 2px dashed #6366f1;
    outline-offset: 2px;
    border-radius: 3px;
    cursor: text;
    min-width: 20px;
    min-height: 1em;
    padding: 2px 4px;
    white-space: pre-wrap;
}

/* ── TB4: Flex Container ── */
.tb-flex-container { width: 100%; }
.tb-fc-empty {
    display: flex; align-items: center; justify-content: center;
    min-height: 80px; border: 2px dashed #c7d2fe; border-radius: 8px;
    color: #818cf8; font-size: 0.8rem; font-weight: 500;
    background: rgba(99,102,241,0.04); width: 100%;
}

/* ── TB4: Nested block highlight (selected child inside container) ── */
.tb-canvas-block[data-tb-container="1"] > .tb-canvas-block:hover {
    outline: 2px solid rgba(99,102,241,0.45);
}
.tb-canvas-block[data-tb-container="1"].tb-selected {
    outline: 2px solid #10b981;
    box-shadow: 0 0 0 4px rgba(16,185,129,0.12);
}

/* ── TB4: Container drop zone during drag ── */
.tb-canvas-block[data-tb-container="1"].tb-container-drag-over {
    outline: 2px dashed #6366f1 !important;
    background: rgba(99,102,241,0.04) !important;
}

/* ── Module placeholder (admin canvas, no live data) ── */
.tb-module-placeholder {
    background: linear-gradient(135deg, #f0f4ff 0%, #e8effe 100%);
    border: 2px dashed #a5b4fc;
    border-radius: 0.75rem;
    padding: 2.5rem 2rem;
    text-align: center;
    color: #6366f1;
    font-size: 0.95rem;
    font-weight: 600;
}
.tb-module-placeholder .tb-module-icon { font-size: 2rem; margin-bottom: 0.5rem; }

{!! $css !!}
</style>
@foreach(($extAssets['css'] ?? []) as $__extHref)
<link rel="stylesheet" href="{{ $__extHref }}">
@endforeach
</head>
<body>

@if(empty($blocks))
<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:80vh;text-align:center;color:#9ca3af;padding:2rem;">
    <div style="font-size:3.5rem;margin-bottom:1rem;opacity:0.4;">🧩</div>
    <p style="font-size:1rem;font-weight:600;margin:0 0 0.5rem;">صفحه هنوز بلوکی ندارد</p>
    <p style="font-size:0.85rem;margin:0;">از کتابخانه بلوک بکشید یا روی آن کلیک کنید</p>
</div>
@else

{{-- First drop zone (before first block) --}}
<div class="tb-drop-zone"
     data-before="{{ $blocks[0]['id'] ?? '__end__' }}"
     data-index="0"></div>

@foreach($blocks as $index => $block)
@php
    $bid = $block['id'] ?? '';
    $nextBlock = $blocks[$index + 1] ?? null;
@endphp
{{-- Rendered block (already wrapped in .tb-canvas-block by BlockRenderer editor_mode) --}}
{!! $renderedBlocks[$bid] ?? '' !!}

{{-- Drop zone after this block --}}
<div class="tb-drop-zone"
     data-before="{{ $nextBlock['id'] ?? '__end__' }}"
     data-index="{{ $index + 1 }}"></div>
@endforeach

@endif

@foreach(($extAssets['js'] ?? []) as $__extSrc)
<script src="{{ $__extSrc }}" defer></script>
@endforeach

@include('theme-runtime::canvas.editor-bootstrap', ['canvasStructuralServices' => ['theme-runtime::canvas.structural-services']])
@include('theme-runtime::canvas.inspect')
<script>
(function () {
    'use strict';

    var state = {
        selectedBlockId: null,
        dragActive: false
    };

    function notifyParent(msg) {
        try { ThemeCanvasRuntime.post(parent, msg.action, Object.fromEntries(Object.entries(msg).filter(([key]) => key !== 'action'))); } catch (_) {}
    }

    /* ── TB3-04: Inline editing ──────────────────────────────────── */
    var inlineState = { editing: false, propKey: null, inlineType: null, debounceTimer: null };

    function enableInlineEditing(editableEl) {
        if (inlineState.editing && inlineState.el === editableEl) return;
        disableInlineEditing();
        inlineState.editing   = true;
        inlineState.el        = editableEl;
        inlineState.propKey   = editableEl.getAttribute('data-tb-editable');
        inlineState.inlineType = editableEl.getAttribute('data-tb-inline-type') || 'text';
        editableEl.contentEditable = 'true';
        editableEl.setAttribute('spellcheck', 'false');
        // For plain text, prevent rich paste
        if (inlineState.inlineType === 'text') {
            editableEl.addEventListener('paste', onInlinePaste, { once: false });
        }
        editableEl.addEventListener('input',   onInlineInput);
        editableEl.addEventListener('blur',    onInlineBlur);
        editableEl.addEventListener('keydown', onInlineKeydown);
        // Place cursor at end
        var sel = window.getSelection();
        var range = document.createRange();
        range.selectNodeContents(editableEl);
        range.collapse(false);
        sel.removeAllRanges();
        sel.addRange(range);
    }

    function disableInlineEditing() {
        if (!inlineState.el) return;
        var el = inlineState.el;
        el.contentEditable = 'false';
        el.removeEventListener('input',   onInlineInput);
        el.removeEventListener('blur',    onInlineBlur);
        el.removeEventListener('keydown', onInlineKeydown);
        el.removeEventListener('paste',   onInlinePaste);
        inlineState.editing = false;
        inlineState.el      = null;
    }

    function onInlinePaste(e) {
        e.preventDefault();
        var text = (e.clipboardData || window.clipboardData).getData('text/plain');
        document.execCommand('insertText', false, text);
    }

    function onInlineInput() {
        clearTimeout(inlineState.debounceTimer);
        inlineState.debounceTimer = setTimeout(function () {
            sendInlineChange(false);
        }, 250);
    }

    function onInlineBlur() {
        clearTimeout(inlineState.debounceTimer);
        sendInlineChange(true);
        disableInlineEditing();
    }

    function onInlineKeydown(e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            disableInlineEditing();
        } else if (e.key === 'Enter' && inlineState.inlineType === 'text') {
            e.preventDefault();
            clearTimeout(inlineState.debounceTimer);
            sendInlineChange(true);
            disableInlineEditing();
        }
    }

    function sendInlineChange(isFinal) {
        if (!inlineState.el) return;
        var val = inlineState.inlineType === 'html'
            ? inlineState.el.innerHTML
            : inlineState.el.textContent;
        notifyParent({ action: 'inlinePropChange', propKey: inlineState.propKey, value: val, final: !!isFinal });
    }

    /* ── Block click → select (or inline edit on double-click) ─── */
    document.addEventListener('dblclick', function (e) {
        var inspectorFieldEl = e.target.closest('[data-inspector-field]');
        if (inspectorFieldEl && e.target.closest('a[href]')) {
            e.preventDefault();
            var field = inspectorFieldEl.getAttribute('data-inspector-field');
            notifyParent({ action: 'inspectorFocus', field: field });
            return;
        }
        var inspectorTarget = e.target.closest('[data-tb-target-content], [data-tb-inspector-target], [data-tb-target-style], [data-tb-target-advanced], [data-tb-focus-section], [data-inspector-section]');
        if (inspectorTarget) {
            disableInlineEditing();
            return;
        }
        var editableEl = e.target.closest('[data-tb-editable]');
        if (editableEl) {
            e.stopPropagation();
            enableInlineEditing(editableEl);
        }
    }, true);

    function handleBlockSelect(e) {
        // Item 7: Exclude theme toggle button from selecting block & execute full-page toggle directly
        var themeToggleEl = e.target.closest('.tb-theme-toggle, [data-tb-action="toggle-theme"], #tb-theme-toggle');
        if (themeToggleEl) {
            e.preventDefault();
            e.stopPropagation();
            if (window.__tbTheme) {
                var cur = window.__tbTheme.get();
                var next = cur === 'dark' ? 'light' : 'dark';
                window.__tbTheme.set(next);
            }
            return;
        }

        // If clicking on active contenteditable, don't re-select block
        if (inlineState.editing && e.target.closest('[data-tb-editable][contenteditable="true"]')) return;
        // If clicking outside editable while editing, blur it
        if (inlineState.editing && !e.target.closest('[data-tb-editable]')) {
            disableInlineEditing();
        }
        var blockEl = e.target.closest('[data-tb-block-id], [data-canvas-block-id], .tb-nav-header, [data-layout-slot="header"], [data-layout-slot="footer"]');
        if (blockEl) {
            var interactive = e.target.closest('a, button, input, select, textarea, form, [role="button"]');
            if (interactive && interactive.closest('a[href]')) e.preventDefault();
            var blockId = blockEl.getAttribute('data-tb-block-id')
                || blockEl.getAttribute('data-canvas-block-id')
                || (blockEl.closest('[data-tb-block-id]') ? blockEl.closest('[data-tb-block-id]').getAttribute('data-tb-block-id') : null)
                || (blockEl.querySelector('[data-tb-block-id]') ? blockEl.querySelector('[data-tb-block-id]').getAttribute('data-tb-block-id') : null);
            if (!blockId && (blockEl.classList.contains('tb-nav-header') || blockEl.getAttribute('data-layout-slot') === 'header')) {
                blockId = 'header';
            }
            if (!blockId && (blockEl.classList.contains('tb-nav-footer') || blockEl.getAttribute('data-layout-slot') === 'footer')) {
                blockId = 'footer';
            }
            if (blockId) {
                selectBlock(blockId);
                var isHeaderSlot = !!(blockEl.classList.contains('tb-nav-header') || blockEl.getAttribute('data-layout-slot') === 'header' || blockEl.closest('[data-layout-slot="header"], .tb-nav-header') || blockId === 'header');
                var isFooterSlot = !isHeaderSlot && !!(blockEl.classList.contains('tb-nav-footer') || blockEl.getAttribute('data-layout-slot') === 'footer' || blockEl.closest('[data-layout-slot="footer"], .tb-nav-footer') || blockId === 'footer');
                var inspectorTargetEl = e.target.closest('[data-tb-inspector-target]');
                var inspectorTarget = inspectorTargetEl ? inspectorTargetEl.getAttribute('data-tb-inspector-target') : null;
                notifyParent({ action: 'blockSelected', blockId: blockId, slot: isHeaderSlot ? 'header' : (isFooterSlot ? 'footer' : null), inspectorTarget: inspectorTarget });
            }
        }
    }

    document.addEventListener('click', handleBlockSelect, true);
    document.addEventListener('dblclick', function (e) {
        if (e.target.closest('.tb-theme-toggle, [data-tb-action="toggle-theme"], #tb-theme-toggle')) {
            e.preventDefault();
            e.stopPropagation();
            return;
        }
        var targetEl = e.target.closest('[data-tb-target-content], [data-tb-inspector-target], [data-tb-target-style], [data-tb-target-advanced], [data-tb-focus-section], [data-inspector-section]');
        var editableEl = e.target.closest('[data-tb-editable]');
        if (editableEl && !targetEl) {
            e.stopPropagation();
            enableInlineEditing(editableEl);
            return;
        }
        var blockEl = e.target.closest('[data-tb-block-id], [data-canvas-block-id], .tb-nav-header, [data-layout-slot="header"], [data-layout-slot="footer"]');
        if (blockEl) {
            e.preventDefault();
            e.stopPropagation();
            var blockId = blockEl.getAttribute('data-tb-block-id')
                || blockEl.getAttribute('data-canvas-block-id')
                || (blockEl.closest('[data-tb-block-id]') ? blockEl.closest('[data-tb-block-id]').getAttribute('data-tb-block-id') : null)
                || (blockEl.querySelector('[data-tb-block-id]') ? blockEl.querySelector('[data-tb-block-id]').getAttribute('data-tb-block-id') : null);
            if (!blockId && (blockEl.classList.contains('tb-nav-header') || blockEl.getAttribute('data-layout-slot') === 'header')) {
                blockId = 'header';
            }
            if (!blockId && (blockEl.classList.contains('tb-nav-footer') || blockEl.getAttribute('data-layout-slot') === 'footer')) {
                blockId = 'footer';
            }
            if (blockId) {
                selectBlock(blockId);
                var isHeaderSlot = !!(blockEl.classList.contains('tb-nav-header') || blockEl.getAttribute('data-layout-slot') === 'header' || blockEl.closest('[data-layout-slot="header"], .tb-nav-header') || blockId === 'header');
                var isFooterSlot = !isHeaderSlot && !!(blockEl.classList.contains('tb-nav-footer') || blockEl.getAttribute('data-layout-slot') === 'footer' || blockEl.closest('[data-layout-slot="footer"], .tb-nav-footer') || blockId === 'footer');
                var targetContent = targetEl
                    ? (targetEl.getAttribute('data-tb-target-content') || targetEl.getAttribute('data-tb-inspector-target') || targetEl.getAttribute('data-tb-focus-section') || targetEl.getAttribute('data-inspector-section'))
                    : (isHeaderSlot ? 'header' : null);
                var targetStyle = targetEl ? targetEl.getAttribute('data-tb-target-style') : null;
                var targetAdvanced = targetEl ? targetEl.getAttribute('data-tb-target-advanced') : null;
                notifyParent({
                    action: 'blockDblClicked',
                    blockId: blockId,
                    slot: isHeaderSlot ? 'header' : (isFooterSlot ? 'footer' : null),
                    inspectorTarget: targetContent,
                    targetContent: targetContent,
                    targetStyle: targetStyle,
                    targetAdvanced: targetAdvanced
                });
            }
        }
    }, true);

    /* ── Selection ────────────────────────────────────────────── */
    function selectBlock(blockId) {
        document.querySelectorAll('.tb-selected').forEach(function (prev) {
            prev.classList.remove('tb-selected');
        });
        state.selectedBlockId = blockId;
        if (blockId) {
            var safeId = (window.CSS && typeof window.CSS.escape === 'function') ? window.CSS.escape(String(blockId)) : String(blockId);
            var el = document.querySelector('[data-tb-block-id="' + safeId + '"]');
            if (!el && blockId === 'header') {
                el = document.querySelector('[data-layout-slot="header"], .tb-nav-header');
            }
            if (!el && blockId === 'footer') {
                el = document.querySelector('[data-layout-slot="footer"], .tb-nav-footer');
            }
            if (el) {
                el.classList.add('tb-selected');
                el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
    }

    /* ── Block HTML update (live prop edit) ───────────────────── */
    function syncMbbDraggable() {
        document.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]').forEach(function (el) {
            el.setAttribute('draggable', 'true');
            el.querySelectorAll('img').forEach(function (img) {
                img.setAttribute('draggable', 'false');
            });
        });
    }

    (function initMbbDragReorder() {
        var dragFromIndex = null;
        var dragBlockId = null;

        document.addEventListener('pointerdown', function (e) {
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (item && !item.hasAttribute('draggable')) {
                item.setAttribute('draggable', 'true');
            }
        }, true);

        document.addEventListener('dragstart', function (e) {
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (!item) return;
            var bar = item.closest('.tb-mobile-bottom-bar[data-tb-block-id]');
            if (!bar) return;
            e.stopPropagation();
            dragFromIndex = parseInt(item.getAttribute('data-tb-mbb-index'), 10);
            dragBlockId = bar.getAttribute('data-tb-block-id');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', String(dragFromIndex));
            }
            item.style.opacity = '0.5';
        }, true);

        document.addEventListener('dragover', function (e) {
            if (dragFromIndex === null) return;
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (!item) return;
            e.preventDefault();
            e.stopPropagation();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            item.style.outline = '2px dashed #4f46e5';
        }, true);

        document.addEventListener('dragleave', function (e) {
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (item && (!e.relatedTarget || !item.contains(e.relatedTarget))) {
                item.style.outline = '';
            }
        }, true);

        document.addEventListener('drop', function (e) {
            if (dragFromIndex === null) return;
            var item = e.target.closest && e.target.closest('.tb-mbb-item[data-tb-mbb-index]');
            if (!item) return;
            e.preventDefault();
            e.stopPropagation();
            item.style.outline = '';
            var toIndex = parseInt(item.getAttribute('data-tb-mbb-index'), 10);
            var fromIndex = dragFromIndex;
            var blockId = dragBlockId;
            dragFromIndex = null;
            dragBlockId = null;
            if (!Number.isInteger(fromIndex) || !Number.isInteger(toIndex) || fromIndex === toIndex || !blockId) return;
            var barInner = item.closest('.tb-mobile-bottom-bar-inner');
            if (barInner) {
                var allItems = Array.from(barInner.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]'));
                var draggedEl = allItems[fromIndex];
                var targetEl = allItems[toIndex];
                if (draggedEl && targetEl && draggedEl !== targetEl) {
                    if (fromIndex < toIndex) targetEl.after(draggedEl);
                    else targetEl.before(draggedEl);
                    Array.from(barInner.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]')).forEach(function (el, idx) {
                        el.setAttribute('data-tb-mbb-index', String(idx));
                        el.setAttribute('data-tb-logical-index', String(idx));
                    });
                }
            }
            notifyParent({ action: 'reorderMbbItems', blockId: blockId, fromIndex: fromIndex, toIndex: toIndex });
        }, true);

        document.addEventListener('dragend', function () {
            document.querySelectorAll('.tb-mbb-item[data-tb-mbb-index]').forEach(function (el) {
                el.style.opacity = '';
                el.style.outline = '';
            });
            dragFromIndex = null;
            dragBlockId = null;
        }, true);

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', syncMbbDraggable);
        } else {
            syncMbbDraggable();
        }
    })();

    function syncMbbStyles(blockId, props) {
        if (!props || typeof props !== 'object') return;
        var bar = document.querySelector('.tb-mobile-bottom-bar[data-tb-block-id="' + CSS.escape(blockId) + '"]')
            || document.querySelector('.tb-mobile-bottom-bar[data-tb-block-type="nav_header_mobile_bottom_bar"]')
            || document.querySelector('.tb-mobile-bottom-bar');
        if (!bar) return;

        var setVar = function (name, val) {
            if (val !== undefined && val !== null && String(val).trim() !== '') {
                bar.style.setProperty(name, String(val).trim());
            } else {
                bar.style.removeProperty(name);
            }
        };
        var extractNum = function (val) {
            if (typeof val === 'number' && Number.isFinite(val)) return val;
            if (val && typeof val === 'object' && val.size !== undefined && Number.isFinite(Number(val.size))) return Number(val.size);
            if (typeof val === 'string') {
                var m = val.trim().match(/^(-?\d+(?:\.\d+)?)\s*(?:px|rem|em)?$/i);
                if (m) return Number(m[1]);
            }
            return null;
        };

        setVar('--tb-mbb-bg', props.mobile_bottom_bar_bg);
        setVar('--tb-mbb-color', props.mobile_bottom_bar_text_color);
        setVar('--tb-mbb-active-color', props.mobile_bottom_bar_active_color);
        setVar('--tb-mbb-border-color', props.mobile_bottom_bar_border_color);

        var bw = extractNum(props.mobile_bottom_bar_border_width);
        setVar('--tb-mbb-border-width', (bw !== null ? Math.max(0, Math.min(4, Math.round(bw))) : 1) + 'px');

        var h = extractNum(props.mobile_bottom_bar_height);
        setVar('--tb-mbb-height', (h !== null ? Math.max(44, Math.min(80, Math.round(h))) : 56) + 'px');

        var isz = extractNum(props.mobile_bottom_bar_icon_size);
        setVar('--tb-mbb-icon-size', (isz !== null ? Math.max(16, Math.min(32, Math.round(isz))) : 24) + 'px');

        var lsz = extractNum(props.mobile_bottom_bar_label_size);
        setVar('--tb-mbb-label-size', (lsz !== null ? Math.max(9, Math.min(14, Math.round(lsz))) : 11) + 'px');

        var blur = extractNum(props.mobile_bottom_bar_blur);
        setVar('--tb-mbb-blur', blur !== null && blur > 0 ? Math.max(0, Math.min(40, Math.round(blur))) + 'px' : '');

        var z = extractNum(props.mobile_bottom_bar_z_index);
        setVar('--tb-mbb-z-index', z !== null ? Math.max(100, Math.min(9999, Math.round(z))) : 1000);

        var pad = props.mobile_bottom_bar_item_padding;
        if (pad && typeof pad === 'object') {
            var u = ['px', 'rem', 'em'].includes(pad.unit) ? pad.unit : 'px';
            var t = pad.top ?? pad['block-start']; var r = pad.right ?? pad['inline-start'];
            var b = pad.bottom ?? pad['block-end']; var l = pad.left ?? pad['inline-end'];
            setVar('--tb-mbb-item-padding', (t ?? 4) + u + ' ' + (r ?? 8) + u + ' ' + (b ?? 4) + u + ' ' + (l ?? 8) + u);
        } else if (typeof pad === 'string') {
            setVar('--tb-mbb-item-padding', pad);
        }

        var sh = props.mobile_bottom_bar_shadow;
        if (typeof sh === 'string') {
            setVar('--tb-mbb-shadow', sh);
        } else if (sh && typeof sh === 'object') {
            var sx = Number(sh.x ?? 0), sy = Number(sh.y ?? 0), sb = Number(sh.blur ?? 0), ss = Number(sh.spread ?? 0), sc = sh.color || 'rgba(15,23,42,0.15)';
            setVar('--tb-mbb-shadow', (sh.inset ? 'inset ' : '') + sx + 'px ' + sy + 'px ' + sb + 'px ' + ss + 'px ' + sc);
        }

        bar.classList.toggle('tb-mbb--sticky', props.mobile_bottom_bar_position === 'sticky');
        var safeArea = props.mobile_bottom_bar_safe_area === undefined ? true : !!props.mobile_bottom_bar_safe_area;
        bar.classList.toggle('tb-mbb--safe-area', safeArea);
    }

    function updateBlockHtml(blockId, html) {
        disableInlineEditing();
        var replaced = ThemeCanvasRuntime.replaceNode(blockId, html);
        if (!replaced) {
            var tpl = document.createElement('template');
            tpl.innerHTML = (html || '').trim();
            var mbbSibling = tpl.content.querySelector('.tb-mobile-bottom-bar[data-tb-block-id="' + blockId + '"], .tb-mobile-bottom-bar[data-tb-block-type="nav_header_mobile_bottom_bar"]');
            var existingBar = document.querySelector('.tb-mobile-bottom-bar[data-tb-block-id="' + blockId + '"]');
            if (mbbSibling && existingBar && existingBar.parentNode) {
                existingBar.replaceWith(mbbSibling);
            }
        }
        // A replaced subtree loses its measured handles.
        requestAnimationFrame(syncColumnResizers);
        syncMbbDraggable();
    }

    /* ── Drop zone helpers (TB3-03 + TB4) ────────────────────── */
    function setDropTarget(beforeId) {
        document.querySelectorAll('.tb-drop-zone').forEach(function (el) {
            el.classList.toggle('tb-drop-active', el.getAttribute('data-before') === beforeId);
        });
    }

    // TB4: highlight a container as the drag target
    var currentContainerTarget = null;
    function setContainerTarget(containerId) {
        if (currentContainerTarget) {
            currentContainerTarget.classList.remove('tb-container-drag-over');
            currentContainerTarget = null;
        }
        if (containerId) {
            var el = document.querySelector('[data-tb-block-id="' + containerId + '"][data-tb-container="1"]');
            if (el) { el.classList.add('tb-container-drag-over'); currentContainerTarget = el; }
        }
    }

    // Phase 2C pointer drag uses rendered iframe geometry as the sole drop
    // projection authority. Canonical parent/index validation still happens
    // in the editor service and again on the server.
    var pointerDrag = null;
    var structuralDropEl = null;
    function clearStructuralDrop() {
        if (structuralDropEl) structuralDropEl.classList.remove('tb-drop-before', 'tb-drop-after', 'tb-drop-inside', 'tb-drop-invalid');
        structuralDropEl = null;
    }
    function nearestCanonicalParent(el) {
        var parent = el.parentElement;
        while (parent) {
            if (parent.matches?.('[data-tb-block-id]')) return parent;
            parent = parent.parentElement;
        }
        return null;
    }
    function canonicalSiblings(parentEl) {
        return Array.from(document.querySelectorAll('[data-tb-block-id]')).filter(function (candidate) {
            return nearestCanonicalParent(candidate) === parentEl;
        });
    }
    function structuralCandidate(x, y) {
        var hit = document.elementFromPoint(x, y)?.closest?.('[data-tb-block-id]');
        if (!hit || !pointerDrag) return null;
        var dragged = document.querySelector('[data-tb-block-id="' + CSS.escape(pointerDrag.nodeId) + '"]');
        var rect = hit.getBoundingClientRect();
        var parentEl = nearestCanonicalParent(hit);
        var parentStyle = parentEl ? getComputedStyle(parentEl) : getComputedStyle(document.body);
        var horizontal = parentStyle.display.includes('flex') && parentStyle.flexDirection.startsWith('row');
        var position = CanvasDragDrop.resolve(rect, x, y, document.documentElement.dir || 'rtl', hit.dataset.tbContainer === '1', horizontal);
        var invalid = hit === dragged || !!dragged?.contains(hit);
        var targetParentId;
        var targetIndex;
        if (position === 'inside') {
            targetParentId = hit.dataset.tbBlockId;
            targetIndex = canonicalSiblings(hit).length;
        } else {
            targetParentId = parentEl?.dataset.tbBlockId || 'page';
            var siblings = canonicalSiblings(parentEl);
            targetIndex = Math.max(0, siblings.indexOf(hit)) + (position === 'after' ? 1 : 0);
        }
        return { hit, invalid, nodeId: pointerDrag.nodeId, targetParentId, targetIndex, position };
    }
    document.addEventListener('pointerdown', function (event) {
        var handle = event.target.closest('.tb-drag-handle');
        if (!handle || event.button !== 0) return;
        var block = handle.closest('[data-tb-block-id]');
        if (!block) return;
        event.preventDefault();
        handle.setPointerCapture?.(event.pointerId);
        pointerDrag = { pointerId: event.pointerId, nodeId: block.dataset.tbBlockId, candidate: null };
        document.body.classList.add('tb-pointer-dragging');
        notifyParent({ action: 'dragStart', nodeId: pointerDrag.nodeId });
    }, true);
    document.addEventListener('pointermove', function (event) {
        if (!pointerDrag || event.pointerId !== pointerDrag.pointerId) return;
        event.preventDefault();
        if (event.clientY < 48) window.scrollBy({ top: -18, behavior: 'auto' });
        else if (event.clientY > window.innerHeight - 48) window.scrollBy({ top: 18, behavior: 'auto' });
        var candidate = structuralCandidate(event.clientX, event.clientY);
        clearStructuralDrop();
        pointerDrag.candidate = candidate;
        if (!candidate) return;
        structuralDropEl = candidate.hit;
        structuralDropEl.classList.add(candidate.invalid ? 'tb-drop-invalid' : 'tb-drop-' + candidate.position);
        notifyParent({ action: 'dragOver', nodeId: candidate.nodeId, targetParentId: candidate.targetParentId, targetIndex: candidate.targetIndex, position: candidate.position });
    }, true);
    function finishPointerDrag(event, cancelled) {
        if (!pointerDrag || event.pointerId !== pointerDrag.pointerId) return;
        var active = pointerDrag;
        pointerDrag = null;
        document.body.classList.remove('tb-pointer-dragging');
        clearStructuralDrop();
        if (!cancelled && active.candidate && !active.candidate.invalid) notifyParent({
            action: 'dropNode', nodeId: active.candidate.nodeId,
            targetParentId: active.candidate.targetParentId,
            targetIndex: active.candidate.targetIndex,
            position: active.candidate.position
        });
        else notifyParent({ action: 'dragCancel', nodeId: active.nodeId });
    }
    document.addEventListener('pointerup', function (event) { finishPointerDrag(event, false); }, true);
    document.addEventListener('pointercancel', function (event) { finishPointerDrag(event, true); }, true);

    /* ── Column resizers (2026-11-10) ──────────────────────────
       The row is a CSS grid. Each handle sits on a track boundary and, while
       dragged, rewrites the row's inline grid-template-columns so the preview
       follows the pointer without a server round-trip. Releasing posts the
       final percentages to the editor, which persists them as
       props.columns[i].width. Disabled below 768px (the row stacks). */
    var COLUMN_MIN_PX = 100;
    var COLUMN_MIN_FRACTION = 0.1;
    var columnResize = null;

    function columnCells(colsEl) {
        return Array.prototype.filter.call(colsEl.children, function (el) {
            return el.nodeType === 1 && !el.matches('style, link, script, .tb-col-splitters');
        });
    }

    function columnsBlockId(colsEl) {
        var block = colsEl.closest('[data-tb-block-id]');
        return block ? block.getAttribute('data-tb-block-id') : null;
    }

    function applyColumnWidths(colsEl, widths) {
        var total = widths.reduce(function (sum, width) { return sum + width; }, 0);
        if (!total) return;
        var count = widths.length;
        colsEl.style.gridTemplateColumns = widths.map(function (width) {
            var weight = Math.round((width / total) * count * 1000) / 1000;
            return 'minmax(0,' + weight + 'fr)';
        }).join(' ');
    }

    // Inspector → Canvas: a number/slider edit applies the same live track
    // rewrite a drag does, without waiting for the debounced re-render.
    function setBlockColumnWidths(blockId, columns) {
        var colsEl = document.getElementById('tb-' + blockId);
        if (!colsEl || !colsEl.classList.contains('tb-columns')) {
            var block = document.querySelector('[data-tb-block-id="' + blockId.replace(/"/g, '\\"') + '"]');
            colsEl = block ? block.querySelector('.tb-columns') : null;
        }
        if (!colsEl) return;
        var cells = columnCells(colsEl);
        if (!cells.length) return;
        var widths = columns.map(function (column) { return Number(column && column.width); })
            .filter(function (width) { return Number.isFinite(width) && width > 0; });
        // A count mismatch means the two documents disagree; the next block
        // re-render is authoritative, so leave this frame alone.
        if (widths.length !== cells.length) return;
        applyColumnWidths(colsEl, widths);
        syncColumnResizers();
    }

    function roundedColumnPercents(widths) {
        var total = widths.reduce(function (sum, width) { return sum + width; }, 0);
        if (!total) return [];
        var percents = widths.map(function (width) {
            return Math.round((width / total) * 1000) / 10;
        });
        var drift = Math.round((100 - percents.reduce(function (sum, value) { return sum + value; }, 0)) * 10) / 10;
        percents[percents.length - 1] = Math.round((percents[percents.length - 1] + drift) * 10) / 10;
        return percents;
    }

    // Handles are re-measured from the live DOM, so they stay correct after
    // block replacement, image loading, font swap and window resizes.
    function syncColumnResizers() {
        document.querySelectorAll('.tb-columns[data-tb-resizable="1"]').forEach(function (colsEl) {
            var cells = columnCells(colsEl);
            var overlay = colsEl.querySelector(':scope > .tb-col-splitters');
            if (cells.length < 2) {
                if (overlay) overlay.remove();
                return;
            }
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.className = 'tb-col-splitters';
                overlay.setAttribute('aria-hidden', 'true');
                colsEl.appendChild(overlay);
            }
            var wanted = cells.length - 1;
            while (overlay.children.length > wanted) overlay.removeChild(overlay.lastChild);
            while (overlay.children.length < wanted) {
                var handle = document.createElement('button');
                handle.type = 'button';
                handle.className = 'tb-col-resizer';
                handle.setAttribute('role', 'separator');
                handle.setAttribute('aria-orientation', 'vertical');
                handle.setAttribute('aria-label', 'تغییر عرض ستون');
                handle.title = 'بکشید تا عرض ستون تغییر کند · دوبار کلیک برای عرض مساوی';
                overlay.appendChild(handle);
            }

            var box = colsEl.getBoundingClientRect();
            var rtl = (document.documentElement.dir || '').toLowerCase() === 'rtl';
            for (var index = 1; index < cells.length; index++) {
                var previous = cells[index - 1].getBoundingClientRect();
                var current = cells[index].getBoundingClientRect();
                var boundary = rtl
                    ? (previous.left + current.right) / 2
                    : (previous.right + current.left) / 2;
                overlay.children[index - 1].style.left = (boundary - box.left) + 'px';
            }
        });
    }

    function finishColumnResize(event, cancelled) {
        if (!columnResize || event.pointerId !== columnResize.pointerId) return;
        var active = columnResize;
        columnResize = null;
        document.body.classList.remove('tb-col-resizing');
        if (cancelled) {
            active.colsEl.style.gridTemplateColumns = '';
            syncColumnResizers();
            return;
        }
        commitColumnWidths(active.colsEl, active.widths);
    }

    function commitColumnWidths(colsEl, widths) {
        var blockId = columnsBlockId(colsEl);
        var percents = roundedColumnPercents(widths);
        if (!blockId || percents.length < 2) {
            colsEl.style.gridTemplateColumns = '';
            syncColumnResizers();
            return;
        }
        applyColumnWidths(colsEl, widths);
        syncColumnResizers();
        notifyParent({
            action: 'columnResize',
            blockId: blockId,
            columns: percents.map(function (width) { return { width: width }; })
        });
    }

    document.addEventListener('pointerdown', function (event) {
        var handle = event.target.closest('.tb-col-resizer');
        if (!handle || event.button !== 0) return;
        if (window.innerWidth <= 768) return;
        var colsEl = handle.closest('.tb-columns');
        if (!colsEl) return;
        var cells = columnCells(colsEl);
        if (cells.length < 2) return;

        event.preventDefault();
        event.stopPropagation();
        handle.setPointerCapture?.(event.pointerId);

        var rtl = (document.documentElement.dir || '').toLowerCase() === 'rtl';
        var index = Array.prototype.indexOf.call(handle.parentElement.children, handle);
        var rects = cells.map(function (cell) {
            var rect = cell.getBoundingClientRect();
            return rect.width;
        });
        columnResize = {
            pointerId: event.pointerId,
            colsEl: colsEl,
            startX: event.clientX,
            rowWidth: colsEl.getBoundingClientRect().width,
            widths: rects,
            leftIndex: rtl ? index + 1 : index,
            rightIndex: rtl ? index : index + 1
        };
        document.body.classList.add('tb-col-resizing');
    }, true);

    document.addEventListener('pointermove', function (event) {
        if (!columnResize || event.pointerId !== columnResize.pointerId) return;
        event.preventDefault();
        var delta = event.clientX - columnResize.startX;
        var pair = columnResize.widths[columnResize.leftIndex] + columnResize.widths[columnResize.rightIndex];
        var minimum = Math.max(COLUMN_MIN_PX, columnResize.rowWidth * COLUMN_MIN_FRACTION);
        minimum = Math.min(minimum, pair / 2);
        var left = columnResize.widths[columnResize.leftIndex] + delta;
        var right = columnResize.widths[columnResize.rightIndex] - delta;
        left = Math.max(minimum, Math.min(pair - minimum, left));
        right = pair - left;
        var widths = columnResize.widths.slice();
        widths[columnResize.leftIndex] = left;
        widths[columnResize.rightIndex] = right;
        columnResize.liveWidths = widths;
        applyColumnWidths(columnResize.colsEl, widths);
        syncColumnResizers();
    }, true);

    document.addEventListener('pointerup', function (event) {
        if (!columnResize || event.pointerId !== columnResize.pointerId) return;
        if (columnResize.liveWidths) columnResize.widths = columnResize.liveWidths;
        finishColumnResize(event, false);
    }, true);
    document.addEventListener('pointercancel', function (event) { finishColumnResize(event, true); }, true);

    // Keyboard: arrows resize by 2% of the row; Home/Enter/Space distribute;
    // double-click also distributes. Keyboard distribution is its own committed
    // edit so Ctrl+Z returns to the layout before the shortcut.
    document.addEventListener('keydown', function (event) {
        var handle = event.target.closest && event.target.closest('.tb-col-resizer');
        if (!handle) return;
        var colsEl = handle.closest('.tb-columns');
        if (!colsEl) return;
        var cells = columnCells(colsEl);
        if (cells.length < 2) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            var rtl = (document.documentElement.dir || '').toLowerCase() === 'rtl';
            var index = Array.prototype.indexOf.call(handle.parentElement.children, handle);
            var rects = cells.map(function (cell) { return cell.getBoundingClientRect().width; });
            var pair = rects[rtl ? index + 1 : index] + rects[rtl ? index : index + 1];
            var rowRect = colsEl.getBoundingClientRect();
            var minimum = Math.min(Math.max(COLUMN_MIN_PX, rowRect.width * COLUMN_MIN_FRACTION), pair / 2);
            var minimumPercent = pair > 0 ? (minimum / pair) * 100 : 5;
            var currentIndex = rtl ? index + 1 : index;
            var currentPercent = pair > 0 ? (rects[currentIndex] / pair) * 100 : 50;
            var step = 2;
            var delta = event.key === 'ArrowRight' ? step : -step;
            if (rtl) delta = -delta;
            var newPercent = Math.max(minimumPercent, Math.min(100 - minimumPercent, currentPercent + delta));
            var widths = rects.slice();
            widths[currentIndex] = pair * (newPercent / 100);
            widths[rtl ? index : index + 1] = pair - widths[currentIndex];
            commitColumnWidths(colsEl, widths);
        } else if (event.key === 'Home' || event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            var count = cells.length;
            commitColumnWidths(colsEl, new Array(count).fill(100 / count));
        }
    }, true);

    document.addEventListener('dblclick', function (event) {
        var handle = event.target.closest && event.target.closest('.tb-col-resizer');
        if (!handle) return;
        var colsEl = handle.closest('.tb-columns');
        if (!colsEl) return;
        var count = columnCells(colsEl).length;
        if (count < 2) return;
        event.preventDefault();
        event.stopPropagation();
        commitColumnWidths(colsEl, new Array(count).fill(100 / count));
    }, true);

    // TB4: only searches top-level blocks (direct children of body)
    function getTopLevelBlocks() {
        return Array.from(document.body.querySelectorAll(':scope > [data-tb-block-id], :scope > .tb-style-wrap > [data-tb-block-id]'));
    }

    function getDropIndexAtY(clientY) {
        var blocks = getTopLevelBlocks();
        var result = { index: blocks.length, beforeId: '__end__', containerId: null };
        for (var i = 0; i < blocks.length; i++) {
            var rect = blocks[i].getBoundingClientRect();
            if (clientY < rect.top + rect.height / 2) {
                result = { index: i, beforeId: blocks[i].getAttribute('data-tb-block-id'), containerId: null };
                break;
            }
        }
        return result;
    }

    // TB4: find the innermost container block under the cursor
    function getContainerAtPoint(x, y) {
        var els = document.elementsFromPoint(x, y);
        for (var i = 0; i < els.length; i++) {
            var el = els[i].closest('[data-tb-container="1"]');
            if (el) return el.getAttribute('data-tb-block-id');
        }
        return null;
    }

    /* ── Height notification ──────────────────────────────────── */
    function sendHeight() {
        notifyParent({ action: 'iframeHeight', height: Math.max(200, document.body.scrollHeight) });
    }

    /* ── postMessage bridge (parent → iframe) ─────────────────── */
    window.addEventListener('message', function (e) {
        if (!ThemeCanvasRuntime.sameOrigin(e.origin) || e.source !== parent) return;
        var d = e.data;
        if (!ThemeCanvasRuntime.valid(d, 'to-preview')) return;

        switch (d.action) {
            case 'select':
                selectBlock(d.blockId);
                break;
            case 'updateBlock':
                updateBlockHtml(d.blockId, d.html || '');
                sendHeight();
                break;
            case 'syncMbbStyles':
                syncMbbStyles(d.blockId, d.props || {});
                break;
            case 'updateHeaderLogoAnim': {
                var anim = d.logoAnimation || 'none';
                var dur = d.logoAnimDur ? (typeof d.logoAnimDur === 'number' ? d.logoAnimDur + 's' : d.logoAnimDur) : '5s';
                var iconAnim = d.headerIconsAnimation || d.iconsAnimation || null;
                var headerRoots = document.querySelectorAll('.tb-nav-header-root, .tb-nav-header, .sn-root');
                headerRoots.forEach(function(root) {
                    root.style.setProperty('--tb-hdr-logo-anim-dur', dur);
                    if (iconAnim !== null) {
                        root.className = root.className.replace(/\btb-hdr-icons-anim--[a-zA-Z0-9_-]+\b/g, '').trim();
                        if (iconAnim !== 'none' && iconAnim !== '') {
                            root.classList.add('tb-hdr-icons-anim--' + iconAnim);
                        }
                    }
                });
                document.querySelectorAll('.tb-nav-header-logo, .tb-nav-header-logo-slot, .tb-nav-header-logo-text, .tb-nav-header-logo-lockup, .tb-nav-header-logo-title, .tb-nav-header-logo-tagline, .tb-nav-header-root, .sn-brand, .sn-brand__name, .sn-root, .sn-brand__mark, .sn-brand__mark img, .tb-nav-header-logo-icon, .tb-nav-header-logo-img, .tb-sfv1-brand-mark, .tb-sfv1-brand-img, .site-brand-icon, .tb-brand-icon, .tb-nav-header-logo svg, .tb-nav-header-logo img, .tb-nav-header-logo > i').forEach(function(el) {
                    el.className = el.className.replace(/\btb-logo-anim--[a-zA-Z0-9_-]+\b/g, '').trim();
                });
                if (anim !== 'none' && anim !== '') {
                    document.querySelectorAll('.sn-brand__mark, .tb-nav-header-logo-icon, .tb-nav-header-logo-img, .tb-nav-header-logo-slot, .tb-sfv1-brand-mark, .tb-sfv1-brand-img, .site-brand-icon, .tb-brand-icon').forEach(function(el) {
                        el.classList.add('tb-logo-anim--' + anim);
                    });
                }
                break;
            }
            case 'setProp':
                try {
                    if (typeof d.blockId !== 'string' || d.blockId === ''
                        || typeof d.propKey !== 'string' || d.propKey === '') {
                        throw new TypeError('setProp requires non-empty blockId and propKey strings');
                    }
                    if (!window.ThemeBlockSDK || typeof window.ThemeBlockSDK.setProp !== 'function') {
                        throw new TypeError('ThemeBlockSDK.setProp is unavailable');
                    }
                    window.ThemeBlockSDK.setProp(d.blockId, d.propKey, d.value);
                } catch (error) {
                    console.error('[CanvasPreview] setProp failed:', error);
                }
                break;
            case 'setColumnWidths':
                setBlockColumnWidths(d.blockId, Array.isArray(d.columns) ? d.columns : []);
                break;
            case 'showDropZones':
                document.body.classList.toggle('tb-drag-active', !!d.visible);
                if (!d.visible) { setDropTarget(null); setContainerTarget(null); }
                break;
            case 'setDropTarget':
                setDropTarget(d.beforeId || null);
                break;
            // TB4: highlight container for drag-into
            case 'setContainerTarget':
                setContainerTarget(d.containerId || null);
                break;
            case 'setStructuralDrop':
                if (structuralDropEl && !d.valid) {
                    structuralDropEl.classList.remove('tb-drop-before', 'tb-drop-after', 'tb-drop-inside');
                    structuralDropEl.classList.add('tb-drop-invalid');
                }
                break;
            case 'getDropIndex':
                var clientY = d.clientY || 0;
                var clientX = d.clientX || 0;
                var res = getDropIndexAtY(clientY);
                // TB4: also check if hovering a container
                var cid = getContainerAtPoint(clientX, clientY);
                notifyParent({ action: 'dropIndexResult', index: res.index, beforeId: res.beforeId, containerId: cid });
                break;
        }
    });

    /* ── Signal ready + initial height ───────────────────────── */
    if (document.readyState === 'complete') {
        sendHeight();
        syncColumnResizers();
    } else {
        window.addEventListener('load', function () { sendHeight(); syncColumnResizers(); });
    }
    notifyParent({ action: 'ready' });

    // Also watch for DOM resizes (images loading, fonts, block replacement)
    if (typeof ResizeObserver !== 'undefined') {
        var columnSyncFrame = 0;
        new ResizeObserver(function () {
            sendHeight();
            if (columnSyncFrame) return;
            columnSyncFrame = requestAnimationFrame(function () {
                columnSyncFrame = 0;
                syncColumnResizers();
            });
        }).observe(document.body);
    }
    window.addEventListener('resize', syncColumnResizers);
}());
</script>
</body>
</html>
