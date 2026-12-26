<!DOCTYPE html>
<html lang="{{ ($direction ?? 'rtl') === 'ltr' ? 'en' : 'fa' }}" dir="{{ ($direction ?? 'rtl') === 'ltr' ? 'ltr' : 'rtl' }}" data-theme="{{ $theme }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>پیش‌نمایش زندهٔ دارایی Canvas</title>
{{-- ADR-091: the preview must render with the exact customer-site runtime,
     not a reduced copy. Both sheets come from the shared package through
     the same partial the real Canvas preview uses. --}}
<style>@include('theme-runtime::css.fonts')</style>
<style>
*, *::before, *::after { box-sizing: border-box; }
html { scroll-behavior: smooth; }
html, body { margin: 0; padding: 0; }
@include('theme-runtime::canvas.css-contract')
body.tb-live-preview-body {
    font-family: var(--tb-font-body, 'Vazirmatn', sans-serif);
    background: var(--tb-background, #f6f7fb);
    color: var(--tb-text, #1f2937);
    min-height: 100vh;
}
html[data-theme="dark"] body.tb-live-preview-body {
    background: #0b1220;
    color: #e5e7eb;
}
.tb-live-preview-page { position: relative; }
.tb-live-demo-content {
    max-width: 1120px;
    margin: 0 auto;
    padding: 72px 24px 96px;
    display: grid;
    gap: 32px;
}
.tb-live-demo-hero {
    min-height: 66vh;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 20px;
    border-radius: 28px;
    padding: 56px 40px;
    background: linear-gradient(135deg, #eef2ff 0%, #fdf2f8 55%, #ecfeff 100%);
    color: #1e1b4b;
    box-shadow: 0 24px 60px rgba(30, 27, 75, 0.10);
}
html[data-theme="dark"] .tb-live-demo-hero {
    background: linear-gradient(135deg, #111827 0%, #1f2937 55%, #0f172a 100%);
    color: #f8fafc;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
}
.tb-live-demo-hero small {
    font-size: 13px;
    letter-spacing: .08em;
    opacity: .7;
}
.tb-live-demo-hero h1 { font-size: clamp(28px, 4vw, 46px); margin: 0; line-height: 1.35; }
.tb-live-demo-hero p { margin: 0; max-width: 62ch; line-height: 2; opacity: .85; }
.tb-live-demo-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px; }
.tb-live-demo-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 13px 26px;
    border-radius: 14px;
    background: #4f46e5;
    color: #fff;
    font-weight: 700;
    text-decoration: none;
    transition: transform .25s ease, box-shadow .25s ease, background-color .25s ease;
}
.tb-live-demo-btn:hover { transform: translateY(-2px); box-shadow: 0 14px 30px rgba(79, 70, 229, .35); }
.tb-live-demo-btn.is-ghost { background: transparent; color: inherit; border: 1.5px solid currentColor; }
.tb-live-demo-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; }
.tb-live-demo-card {
    border-radius: 20px;
    padding: 24px;
    background: var(--tb-surface, #fff);
    border: 1px solid rgba(148, 163, 184, .25);
    box-shadow: 0 10px 30px rgba(15, 23, 42, .06);
    line-height: 1.9;
}
html[data-theme="dark"] .tb-live-demo-card { background: #111827; border-color: rgba(148, 163, 184, .18); }
.tb-live-demo-card h3 { margin: 0 0 8px; font-size: 17px; }
.tb-live-demo-card p { margin: 0; font-size: 14px; opacity: .8; }
.tb-live-demo-spacer { height: 44vh; }
.tb-live-asset-stage {
    min-height: 70vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 56px 24px;
}
.tb-live-button-gallery, .tb-live-icon-gallery {
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    align-items: center;
    justify-content: center;
    max-width: 1000px;
}
.tb-live-sample-button {
    padding: 14px 30px;
    border: 0;
    border-radius: 14px;
    background: linear-gradient(135deg, #4f46e5, #7c3aed);
    color: #fff;
    font: inherit;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 12px 26px rgba(79, 70, 229, .25);
}
.tb-live-icon-sample {
    margin: 0;
    width: 132px;
    padding: 18px 12px;
    border-radius: 18px;
    background: var(--tb-surface, #fff);
    border: 1px solid rgba(148, 163, 184, .25);
    text-align: center;
}
.tb-live-icon-svg { width: 44px; height: 44px; margin: 0 auto 10px; }
.tb-live-icon-svg svg { width: 100%; height: 100%; }
.tb-live-icon-sample figcaption { font-size: 12px; opacity: .75; }
.tb-live-motion-demo {
    position: relative;
    max-width: 460px;
    padding: 42px 34px;
    border-radius: 26px;
    text-align: center;
    background: radial-gradient(circle at 20% 10%, rgba(99,102,241,.18), transparent 55%), var(--tb-surface, #fff);
    border: 1px solid rgba(148, 163, 184, .25);
    overflow: hidden;
}
.tb-live-motion-demo strong { display: block; font-size: 20px; margin-bottom: 10px; }
.tb-live-motion-demo p { margin: 0; line-height: 1.9; opacity: .8; font-size: 14px; }
.tb-live-motion-orb {
    display: block;
    width: 76px;
    height: 76px;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: linear-gradient(135deg, #6366f1, #ec4899);
    box-shadow: 0 18px 44px rgba(99, 102, 241, .45);
    animation: tbLiveOrb 3.2s ease-in-out infinite;
}
@keyframes tbLiveOrb {
    0%, 100% { transform: translateY(0) scale(1); }
    50% { transform: translateY(-14px) scale(1.06); }
}
</style>
</head>
<body class="tb-live-preview-body" data-tb-live-kind="{{ $kind }}" data-tb-live-source="{{ $source }}"@if(!empty($isFullFidelity)) data-tb-full-fidelity="1"@endif>
<div class="tb-live-preview-page" data-tb-live-preview="1">
@if($kind === 'footer')
    @include('admin.canvas-assets.partials.live-demo-content')
{!! $body !!}
@elseif(in_array($kind, ['header', 'section', 'slider'], true))
{!! $body !!}
@include('admin.canvas-assets.partials.live-demo-content')
@else
{!! $body !!}
@endif
</div>
<script>{!! file_get_contents(\SaaSPlatform\ThemeRuntime\Providers\ThemeRuntimeServiceProvider::siteHeaderScriptPath()) !!}</script>
<script>
(function () {
    'use strict';
    var root = document.documentElement;
    function setTheme(value) {
        var mode = value === 'dark' ? 'dark' : 'light';
        root.setAttribute('data-theme', mode);
        root.classList.toggle('dark', mode === 'dark');
        root.classList.toggle('tb-dark-mode', mode === 'dark');
        document.body.classList.toggle('dark', mode === 'dark');
        document.body.classList.toggle('tb-dark-mode', mode === 'dark');
    }
    setTheme(root.getAttribute('data-theme') || 'light');
    window.addEventListener('message', function (event) {
        var data = event.data || {};
        if (data.__tbLivePreview !== true) { return; }
        if (data.action === 'theme') { setTheme(data.value); }
        if (data.action === 'scroll-top') { window.scrollTo({ top: 0, behavior: 'smooth' }); }
        if (data.action === 'scroll-test') {
            var hero = document.querySelector('.tb-live-demo-hero');
            var target = hero ? hero.getBoundingClientRect().height + 320 : 900;
            window.scrollTo({ top: Math.max(600, target), behavior: 'smooth' });
            window.setTimeout(function () { window.scrollTo({ top: 0, behavior: 'smooth' }); }, 1800);
        }
    });
    function announce() {
        if (window.parent === window) { return; }
        window.parent.postMessage({
            __tbLivePreview: true,
            action: 'ready',
            kind: document.body.getAttribute('data-tb-live-kind'),
            height: Math.max(document.body.scrollHeight, document.documentElement.scrollHeight)
        }, '*');
    }
    announce();
    window.addEventListener('load', announce);
})();
</script>
</body>
</html>
