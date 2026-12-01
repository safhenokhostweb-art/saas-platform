{{-- ADR-091 — Live Asset Studio: isolated real-runtime preview + two-way
     visual/JSON editor + persist & apply. Rendered once on the Canvas assets
     page; every asset row opens it with TBStudio.openAsset(kind, id). --}}
<style>
.tb-studio { width: min(1500px, 96vw); max-width: none; padding: 0; border: 0; border-radius: 22px; background: #fff; color: #111827; box-shadow: 0 40px 90px rgba(15, 23, 42, .35); overflow: hidden; }
.tb-studio::backdrop { background: rgba(15, 23, 42, .55); backdrop-filter: blur(3px); }
.tb-studio-shell { display: flex; flex-direction: column; max-height: 92vh; }
.tb-studio-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 14px 18px; border-bottom: 1px solid #e5e7eb; background: #f8fafc; }
.tb-studio-heading { display: flex; align-items: baseline; gap: 10px; margin-inline-end: auto; min-width: 220px; }
.tb-studio-eyebrow { font-size: 10px; font-weight: 800; letter-spacing: .12em; color: #4f46e5; text-transform: uppercase; }
.tb-studio-heading strong { font-size: 15px; }
.tb-studio-version { font-size: 11px; font-family: monospace; background: #eef2ff; color: #3730a3; border-radius: 999px; padding: 3px 9px; }
.tb-studio-tools, .tb-studio-save { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.tb-studio button { font: inherit; font-size: 12px; border-radius: 10px; border: 1px solid #d1d5db; background: #fff; color: #374151; padding: 7px 11px; cursor: pointer; transition: background-color .18s ease, border-color .18s ease, color .18s ease; }
.tb-studio button:hover { background: #f3f4f6; }
.tb-studio button.is-active { background: #4f46e5; border-color: #4f46e5; color: #fff; }
.tb-studio button[data-action="save"] { background: #eef2ff; border-color: #c7d2fe; color: #3730a3; font-weight: 700; }
.tb-studio button[data-action="apply"] { background: #4f46e5; border-color: #4f46e5; color: #fff; font-weight: 700; }
.tb-studio-seg { display: inline-flex; gap: 4px; background: #eef2f7; border-radius: 12px; padding: 3px; }
.tb-studio-seg button { border: 0; background: transparent; }
.tb-studio-body { display: grid; grid-template-columns: minmax(0, 1fr) 420px; min-height: 0; flex: 1; }
.tb-studio-stage-wrap { display: flex; flex-direction: column; min-width: 0; background: #eef1f6; }
.tb-studio-stage { flex: 1; display: flex; justify-content: center; overflow: hidden; padding: 14px; min-height: 520px; }
.tb-studio-stage iframe { border: 0; background: #fff; border-radius: 14px; box-shadow: 0 10px 30px rgba(15, 23, 42, .12); width: 100%; height: 100%; transition: width .2s ease; }
.tb-studio-stage-meta { display: flex; justify-content: space-between; gap: 12px; padding: 8px 16px; font-size: 11px; color: #64748b; border-top: 1px solid #e2e8f0; background: #f8fafc; }
.tb-studio-stage-meta [data-status].is-error { color: #b91c1c; font-weight: 700; }
.tb-studio-panel-wrap { display: flex; flex-direction: column; min-height: 0; border-inline-start: 1px solid #e5e7eb; background: #fff; }
.tb-studio-tabs, .tb-studio-panel-tabs { display: flex; gap: 6px; padding: 10px 12px; border-bottom: 1px solid #eef2f7; }
.tb-studio-tabs button, .tb-studio-panel-tabs button { flex: 1; }
.tb-studio-panel { flex: 1; overflow: auto; padding: 12px; min-height: 0; }
.tb-studio-panel[hidden] { display: none; }
.tb-studio-group { border: 1px solid #e5e7eb; border-radius: 12px; margin-bottom: 10px; overflow: hidden; }
.tb-studio-group > summary { cursor: pointer; padding: 9px 12px; font-size: 12px; font-weight: 700; background: #f8fafc; color: #334155; }
.tb-studio-group-body { padding: 10px 12px; display: grid; gap: 10px; }
.tb-studio-field { display: grid; gap: 4px; }
.tb-studio-field label { font-size: 11px; color: #475569; display: flex; justify-content: space-between; gap: 8px; }
.tb-studio-field label code { font-size: 10px; color: #94a3b8; direction: ltr; }
.tb-studio-field input[type="text"], .tb-studio-field input[type="number"], .tb-studio-field input[type="url"], .tb-studio-field select, .tb-studio-field textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 9px; padding: 7px 9px; font: inherit; font-size: 12px; background: #fff; color: #111827; }
.tb-studio-field textarea { min-height: 76px; resize: vertical; font-family: ui-monospace, monospace; direction: ltr; }
.tb-studio-field input[type="color"] { width: 42px; height: 30px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; padding: 2px; }
.tb-studio-field .tb-studio-color-row { display: flex; gap: 8px; align-items: center; }
.tb-studio-field .tb-studio-toggle { display: flex; align-items: center; gap: 8px; }
.tb-studio-json-tools { display: flex; gap: 8px; margin-bottom: 10px; }
.tb-studio-panel textarea[data-json] { width: 100%; min-height: 420px; border: 1px solid #d1d5db; border-radius: 12px; padding: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11.5px; line-height: 1.6; direction: ltr; text-align: left; background: #0f172a; color: #e2e8f0; }
.tb-studio-json-error { margin-top: 8px; font-size: 11px; color: #b91c1c; white-space: pre-wrap; }
.tb-studio-json-error:empty { display: none; }
.tb-studio-sites { border-top: 1px solid #eef2f7; padding: 10px 12px; max-height: 150px; overflow: auto; }
.tb-studio-sites strong { display: block; font-size: 11px; color: #334155; margin-bottom: 6px; }
.tb-studio-site { display: flex; align-items: center; gap: 7px; font-size: 11px; color: #475569; padding: 3px 0; }
.tb-studio-message { min-height: 18px; padding: 0 12px 10px; font-size: 11.5px; color: #047857; }
.tb-studio-message.is-error { color: #b91c1c; }
.tb-studio-repeater { display: grid; gap: 8px; }
.tb-studio-repeater-row { display: grid; grid-template-columns: 1fr 1fr 80px 28px; gap: 6px; align-items: center; }
.tb-studio-repeater-row input { width: 100%; border: 1px solid #d1d5db; border-radius: 8px; padding: 6px 8px; font-size: 11px; }
.tb-studio-repeater-row button { padding: 4px 7px; }
@media (max-width: 1100px) { .tb-studio-body { grid-template-columns: 1fr; } .tb-studio-panel-wrap { border-inline-start: 0; border-top: 1px solid #e5e7eb; max-height: 46vh; } }
</style>

<dialog id="tb-live-studio" class="tb-studio" aria-label="استودیوی زندهٔ دارایی Canvas">
    <div class="tb-studio-shell">
        <header class="tb-studio-bar">
            <div class="tb-studio-heading">
                <span class="tb-studio-eyebrow">Live Asset Studio</span>
                <strong data-title>استودیوی زندهٔ دارایی</strong>
                <span class="tb-studio-version" data-version dir="ltr">v—</span>
            </div>
            <div class="tb-studio-tools" role="group" aria-label="ابزار نمایش">
                <div class="tb-studio-seg" data-viewports>
                    <button type="button" data-vp="desktop" class="is-active">دسکتاپ ۱۴۴۰</button>
                    <button type="button" data-vp="tablet">تبلت ۷۶۸</button>
                    <button type="button" data-vp="mobile">موبایل ۳۹۰</button>
                </div>
                <button type="button" data-action="theme">حالت تاریک</button>
                <button type="button" data-action="scroll-test">تست اسکرول خودکار</button>
            </div>
            <div class="tb-studio-save">
                <button type="button" data-action="save">ذخیره آخرین تغییرات</button>
                <button type="button" data-action="apply">ذخیره و اعمال روی سایت مشتری</button>
                <button type="button" data-close aria-label="بستن استودیو">✕</button>
            </div>
        </header>
        <div class="tb-studio-body">
            <section class="tb-studio-stage-wrap">
                <div class="tb-studio-stage" data-stage data-vp="desktop">
                    <iframe data-frame title="پیش‌نمایش زندهٔ دارایی" sandbox="allow-scripts allow-same-origin allow-forms allow-popups"></iframe>
                </div>
                <div class="tb-studio-stage-meta">
                    <span data-status>آماده</span>
                    <span data-dimensions dir="ltr">1440 × 900</span>
                </div>
            </section>
            <aside class="tb-studio-panel-wrap">
                <div class="tb-studio-tabs" role="tablist">
                    <button type="button" data-tab="visual" class="is-active">ویرایش بصری خصوصیات</button>
                    <button type="button" data-tab="json">ویرایشگر زنده JSON</button>
                </div>
                <div data-panel="visual" class="tb-studio-panel">
                    <div class="tb-studio-panel-tabs" data-panel-tabs>
                        <button type="button" data-panel-tab="content" class="is-active">محتوا</button>
                        <button type="button" data-panel-tab="style">استایل</button>
                        <button type="button" data-panel-tab="advanced">پیشرفته</button>
                    </div>
                    <div data-fields></div>
                </div>
                <div data-panel="json" class="tb-studio-panel" hidden>
                    <div class="tb-studio-json-tools">
                        <button type="button" data-action="format">قالب‌بندی</button>
                        <button type="button" data-action="apply-json">اعمال JSON</button>
                    </div>
                    <textarea data-json dir="ltr" spellcheck="false" aria-label="ویرایشگر JSON"></textarea>
                    <div data-json-error role="alert"></div>
                </div>
                <div class="tb-studio-sites" data-sites></div>
                <div class="tb-studio-message" data-message role="status"></div>
            </aside>
        </div>
    </div>
</dialog>

<script>
(function () {
    'use strict';

    var dialog = document.getElementById('tb-live-studio');
    if (!dialog) { return; }

    var SCHEMAS = { header: @json(\SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::schema()) };
    var DEFAULTS = {
        header: @json(\SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::defaultProps('default')),
        footer: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::defaultProps('nav_footer')),
        section: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::defaultProps('section'))
    };
    var SITES = @json($grantSites ?? []);
    var GRANTS = @json($siteGrantsByAsset ?? []);
    var ROUTES = {
        load: @json(route('admin.canvas-assets.live-asset.load')),
        preview: @json(route('admin.canvas-assets.live-preview')),
        save: @json(route('admin.canvas-assets.live-asset.save'))
    };
    var CSRF = @json(csrf_token());
    var VIEWPORTS = { desktop: 1440, tablet: 768, mobile: 390 };
    var TYPE_BY_KIND = { header: 'nav_header', footer: 'nav_footer', section: 'section', button: 'button', icon: 'icon', motion: 'section' };

    var state = {
        kind: 'header', id: 0, title: '', slug: '', version: '',
        blocks: [], previewHtml: '', savedJson: '',
        tab: 'visual', panel: 'content', viewport: 'desktop', theme: 'light',
        selectedSites: []
    };
    var previewTimer = null, jsonTimer = null, jsonFocused = false;

    var el = {
        title: dialog.querySelector('[data-title]'),
        version: dialog.querySelector('[data-version]'),
        frame: dialog.querySelector('[data-frame]'),
        stage: dialog.querySelector('[data-stage]'),
        status: dialog.querySelector('[data-status]'),
        dimensions: dialog.querySelector('[data-dimensions]'),
        fields: dialog.querySelector('[data-fields]'),
        json: dialog.querySelector('[data-json]'),
        jsonError: dialog.querySelector('[data-json-error]'),
        sites: dialog.querySelector('[data-sites]'),
        message: dialog.querySelector('[data-message]')
    };

    function clone(value) { return JSON.parse(JSON.stringify(value === undefined ? null : value)); }
    function props() { return (state.blocks[0] && state.blocks[0].props) ? state.blocks[0].props : {}; }
    function typeFor(kind) { return TYPE_BY_KIND[kind] || 'nav_header'; }
    function setStatus(text, error) {
        el.status.textContent = text;
        el.status.classList.toggle('is-error', !!error);
    }
    function setMessage(text, error) {
        el.message.textContent = text || '';
        el.message.classList.toggle('is-error', !!error);
    }

    function open(kind, id, seedBlocks) {
        state.kind = kind;
        state.id = id || 0;
        state.selectedSites = [];
        state.tab = 'visual';
        state.panel = 'content';
        state.theme = 'light';
        state.viewport = 'desktop';
        setMessage('');
        jsonFocused = false;
        setStatus('در حال ساخت پیش‌نمایش…');
        if (!dialog.open) { dialog.showModal(); }
        syncTabs();
        renderSites();
        if (!id) {
            state.title = 'دارایی جدید (ذخیره‌نشده)';
            state.slug = '';
            state.version = '—';
            state.previewHtml = '';
            var base = { id: 'studio_new', type: typeFor(kind), props: clone(DEFAULTS[kind] || {}) };
            state.blocks = seedBlocks && seedBlocks.length ? seedBlocks : [base];
            finishOpen();
            return;
        }
        fetch(ROUTES.load + '?kind=' + encodeURIComponent(kind) + '&id=' + encodeURIComponent(id), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok || !data.ok) { throw new Error(data.message || 'بارگذاری دارایی ناموفق بود.'); }
                return data;
            });
        }).then(function (data) {
            state.title = data.title || '';
            state.slug = data.slug || '';
            state.version = data.version || '—';
            state.blocks = (data.blocks && data.blocks.length) ? data.blocks : [{ id: 'studio_new', type: typeFor(kind), props: clone(DEFAULTS[kind] || {}) }];
            state.previewHtml = data.preview_html || '';
            var known = GRANTS[kind + ':' + state.slug] || [];
            state.selectedSites = known.map(Number);
            finishOpen();
        }).catch(function (error) {
            setStatus(error.message || 'بارگذاری ناموفق بود.', true);
            setMessage(error.message || 'بارگذاری ناموفق بود.', true);
        });
    }

    function finishOpen() {
        el.title.textContent = state.title || 'استودیوی زندهٔ دارایی';
        el.version.textContent = 'v' + (state.version || '—');
        state.savedJson = JSON.stringify(state.blocks);
        renderVisual();
        syncJson();
        renderSites();
        applyViewport(state.viewport);
        requestPreview();
    }

    function syncTabs() {
        dialog.querySelectorAll('[data-tab]').forEach(function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-tab') === state.tab);
        });
        dialog.querySelectorAll('[data-panel]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-panel') !== state.tab;
        });
        dialog.querySelectorAll('[data-panel-tab]').forEach(function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-panel-tab') === state.panel);
        });
    }

    function setTab(tab) { state.tab = tab; syncTabs(); }
    function setPanel(panel) { state.panel = panel; syncTabs(); renderVisual(); }

    function conditionMatches(condition) {
        if (!condition || typeof condition !== 'object') { return true; }
        var current = props();
        return Object.keys(condition).every(function (key) {
            var expected = condition[key];
            var actual = current[key];
            if (expected === true) { return actual === true || actual === 1 || actual === '1'; }
            if (expected === false) { return actual === false || actual === 0 || actual === '0' || actual === undefined; }
            if (Array.isArray(expected)) { return expected.map(String).indexOf(String(actual)) !== -1; }
            return String(actual) === String(expected);
        });
    }

    function schemaFor(kind) { return SCHEMAS[kind] || null; }

    function genericFields(kind) {
        var current = props();
        var fields = {};
        var order = 0;
        Object.keys(current).forEach(function (key) {
            if (key.charAt(0) === '_') { return; }
            var value = current[key];
            var type = 'text';
            if (typeof value === 'boolean') { type = 'toggle'; }
            else if (typeof value === 'number') { type = 'number'; }
            else if (Array.isArray(value) || (value && typeof value === 'object')) { type = 'array'; }
            else if (/(color|colour|bg|background|ink|shadow)/i.test(key)) { type = 'color'; }
            fields[key] = { type: type, label: key, panel: /color|radius|shadow|gap|size|height|width|blur/i.test(key) ? 'style' : 'content', group: 'خصوصیات ' + kind, order: order++ };
        });
        return fields;
    }

    function fieldOrder(schema) {
        return Object.keys(schema).map(function (key, index) {
            return [key, schema[key].order === undefined ? index : Number(schema[key].order)];
        }).sort(function (a, b) { return a[1] - b[1]; }).map(function (pair) { return pair[0]; });
    }

    function renderVisual() {
        var kind = state.kind;
        var schema = schemaFor(kind);
        if (!schema) { schema = genericFields(kind); }
        else if (kind !== 'header') { schema = genericFields(kind); }

        var html = [];
        var groups = {};
        var groupOrder = [];
        fieldOrder(schema).forEach(function (key) {
            var field = schema[key];
            if (!field || field.hidden) { return; }
            var panel = field.panel || 'content';
            if (panel !== state.panel) { return; }
            if (!conditionMatches(field.condition)) { return; }
            var group = field.group || (panel === 'advanced' ? 'پیشرفته' : (panel === 'style' ? 'استایل' : 'محتوا'));
            if (!groups[group]) { groups[group] = []; groupOrder.push(group); }
            groups[group].push([key, field]);
        });

        if (!groupOrder.length) {
            el.fields.innerHTML = '<p style="font-size:12px;color:#64748b;line-height:1.9;">برای این خانواده، پیش‌نمایش زنده و ویرایشگر JSON فعال است؛ ویرایش بصری خصوصیات در فرم همین صفحه انجام می‌شود.</p>';
            return;
        }

        groupOrder.forEach(function (group, index) {
            html.push('<details class="tb-studio-group"' + (index < 3 ? ' open' : '') + ' data-inspector-group="' + escapeAttr(group) + '"><summary>' + escapeHtml(group) + '</summary><div class="tb-studio-group-body">');
            groups[group].forEach(function (pair) { html.push(control(pair[0], pair[1], props()[pair[0]])); });
            html.push('</div></details>');
        });

        el.fields.innerHTML = html.join('');
    }

    function control(key, field, value) {
        var type = field.type || 'text';
        var label = escapeHtml(field.label || key);
        var meta = '<label><span>' + label + '</span><code>' + escapeHtml(key) + '</code></label>';
        var attrs = 'data-prop="' + escapeAttr(key) + '" data-type="' + escapeAttr(type) + '"';
        var unit = field.unit ? ' <span style="font-size:10px;color:#94a3b8;">' + escapeHtml(field.unit) + '</span>' : '';

        if (key === 'nav_links' && Array.isArray(value)) { return navLinksControl(value); }

        if (type === 'toggle') {
            return '<div class="tb-studio-field">' + meta + '<div class="tb-studio-toggle"><input type="checkbox" ' + attrs + (value ? ' checked' : '') + '><span style="font-size:11px;color:#64748b;">' + (value ? 'فعال' : 'غیرفعال') + '</span></div></div>';
        }

        if (type === 'select') {
            var options = field.options && typeof field.options === 'object' ? field.options : {};
            var optionHtml = Object.keys(options).map(function (optionKey) {
                var optionLabel = options[optionKey] && typeof options[optionKey] === 'object' ? (options[optionKey].label || optionKey) : options[optionKey];
                return '<option value="' + escapeAttr(optionKey) + '"' + (String(value) === String(optionKey) ? ' selected' : '') + '>' + escapeHtml(String(optionLabel)) + '</option>';
            }).join('');
            return '<div class="tb-studio-field">' + meta + '<select ' + attrs + '>' + optionHtml + '</select></div>';
        }

        if (type === 'color') {
            var color = String(value || '').trim();
            var hex = /^#[0-9a-f]{6}$/i.test(color) ? color : '#ffffff';
            return '<div class="tb-studio-field">' + meta + '<div class="tb-studio-color-row"><input type="color" value="' + escapeAttr(hex) + '" data-color-picker="' + escapeAttr(key) + '"><input type="text" ' + attrs + ' value="' + escapeAttr(color) + '" placeholder="#RRGGBB یا rgba(...)"></div></div>';
        }

        if (type === 'number' || type === 'range') {
            var numeric = value === null || value === undefined || value === '' ? '' : Number(value);
            var numberAttrs = attrs + (field.min !== undefined ? ' min="' + escapeAttr(String(field.min)) + '"' : '') + (field.max !== undefined ? ' max="' + escapeAttr(String(field.max)) + '"' : '') + (field.step !== undefined ? ' step="' + escapeAttr(String(field.step)) + '"' : '');
            return '<div class="tb-studio-field">' + meta + '<div style="display:flex;gap:8px;align-items:center;"><input type="number" ' + numberAttrs + ' value="' + escapeAttr(String(numeric)) + '">' + unit + '</div></div>';
        }

        if (type === 'textarea' || type === 'rich_text') {
            return '<div class="tb-studio-field">' + meta + '<textarea ' + attrs + '>' + escapeHtml(String(value || '')) + '</textarea></div>';
        }

        if (type === 'array' || type === 'repeater' || type === 'shadow') {
            var encoded = '';
            try { encoded = JSON.stringify(value === undefined ? null : value, null, 2); } catch (error) { encoded = ''; }
            return '<div class="tb-studio-field">' + meta + '<textarea ' + attrs + ' data-json-value="1" dir="ltr">' + escapeHtml(encoded) + '</textarea></div>';
        }

        return '<div class="tb-studio-field">' + meta + '<input type="text" ' + attrs + ' value="' + escapeAttr(value === null || value === undefined ? '' : String(value)) + '"></div>';
    }

    function navLinksControl(links) {
        var rows = links.map(function (link, index) {
            link = link && typeof link === 'object' ? link : {};
            return '<div class="tb-studio-repeater-row" data-link-row="' + index + '">' +
                '<input type="text" data-link-index="' + index + '" data-link-key="label" value="' + escapeAttr(link.label || link.title || '') + '" placeholder="عنوان">' +
                '<input type="text" data-link-index="' + index + '" data-link-key="url" value="' + escapeAttr(link.url || '#') + '" placeholder="لینک" dir="ltr">' +
                '<input type="text" data-link-index="' + index + '" data-link-key="icon" value="' + escapeAttr(link.icon || '') + '" placeholder="آیکن">' +
                '<button type="button" data-action="remove-link" data-link-index="' + index + '" title="حذف آیتم">✕</button>' +
            '</div>';
        }).join('');
        return '<div class="tb-studio-field"><label><span>آیتم‌های منو</span><code>nav_links</code></label><div class="tb-studio-repeater" data-repeater="nav_links">' + rows + '<button type="button" data-action="add-link">+ افزودن آیتم منو</button></div></div>';
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function escapeAttr(value) { return escapeHtml(value); }

    function syncJson() {
        if (jsonFocused) { return; }
        try { el.json.value = JSON.stringify(state.blocks, null, 2); } catch (error) { el.json.value = ''; }
    }

    function showJsonError(error, source) {
        var message = String(error && error.message ? error.message : error);
        var line = 0, column = 0;
        var match = message.match(/position\s+(\d+)/i) || message.match(/at position\s+(\d+)/i);
        if (match && typeof source === 'string') {
            var position = Math.min(Number(match[1]), source.length);
            var before = source.slice(0, position).split('\n');
            line = before.length;
            column = before[before.length - 1].length + 1;
        } else {
            var lineMatch = message.match(/line\s+(\d+)/i);
            var columnMatch = message.match(/column\s+(\d+)/i);
            if (lineMatch) { line = Number(lineMatch[1]); }
            if (columnMatch) { column = Number(columnMatch[1]); }
        }
        el.jsonError.textContent = (line ? 'خط ' + line + '، ستون ' + column + ' — ' : 'خطای نحوی JSON — ') + message;
    }

    function parseJsonEditor() {
        try {
            var parsed = JSON.parse(el.json.value);
            if (!Array.isArray(parsed)) { throw new Error('ریشهٔ JSON باید آرایه‌ای از بلوک‌ها باشد.'); }
            state.blocks = parsed;
            el.jsonError.textContent = '';
            renderVisual();
            schedulePreview();
        } catch (error) {
            showJsonError(error, el.json.value);
        }
    }

    function updateProp(key, value, type, element) {
        var current = props();
        if (type === 'array' || type === 'repeater' || type === 'shadow') {
            try { value = JSON.parse(value); }
            catch (error) {
                element.style.borderColor = '#dc2626';
                setMessage('JSON این فیلد نامعتبر است: ' + error.message, true);
                return;
            }
            element.style.borderColor = '';
        }
        current[key] = value;
        state.blocks[0].props = current;
        syncJson();
        schedulePreview();
    }

    function schedulePreview() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(requestPreview, 250);
    }

    function requestPreview() {
        var body = {
            kind: state.kind,
            blocks: state.blocks,
            preview_html: state.previewHtml,
            theme: state.theme,
            viewport: state.viewport
        };
        setStatus('در حال به‌روزرسانی پیش‌نمایش…');
        fetch(ROUTES.preview, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok || !data.ok) { throw new Error(data.message || 'پیش‌نمایش ساخته نشد.'); }
                return data;
            });
        }).then(function (data) {
            el.frame.srcdoc = data.html;
            setStatus('پیش‌نمایش به‌روز شد');
            setMessage('');
        }).catch(function (error) {
            setStatus(error.message || 'پیش‌نمایش ساخته نشد.', true);
            setMessage(error.message || 'پیش‌نمایش ساخته نشد.', true);
        });
    }

    function postToFrame(payload) {
        if (el.frame.contentWindow) {
            payload.__tbLivePreview = true;
            el.frame.contentWindow.postMessage(payload, '*');
        }
    }

    function applyViewport(viewport) {
        state.viewport = VIEWPORTS[viewport] ? viewport : 'desktop';
        var width = VIEWPORTS[state.viewport];
        var available = Math.max(280, el.stage.clientWidth - 28);
        var scale = Math.min(1, available / width);
        el.stage.setAttribute('data-vp', state.viewport);
        el.frame.style.width = width + 'px';
        el.frame.style.transform = 'scale(' + scale + ')';
        el.frame.style.transformOrigin = 'top center';
        el.frame.style.flex = '0 0 auto';
        el.frame.style.height = Math.max(520, (el.stage.clientHeight - 28) / scale) + 'px';
        el.dimensions.textContent = width + ' × ' + Math.round(el.frame.clientHeight || 900);

        dialog.querySelectorAll('[data-vp]').forEach(function (button) {
            if (button.hasAttribute('data-vp') && button.closest('[data-viewports]')) {
                button.classList.toggle('is-active', button.getAttribute('data-vp') === state.viewport);
            }
        });
    }

    function renderSites() {
        if (!SITES.length) {
            el.sites.innerHTML = '<strong>اعمال روی سایت مشتری</strong><span style="font-size:11px;color:#94a3b8;">سایتی ثبت نشده است.</span>';
            return;
        }
        var selected = new Set(state.selectedSites.map(Number));
        var html = ['<strong>اعمال روی سایت مشتری (اختیاری)</strong>'];
        SITES.forEach(function (site) {
            var id = Number(site.id);
            html.push('<label class="tb-studio-site"><input type="checkbox" data-site-id="' + id + '"' + (selected.has(id) ? ' checked' : '') + '><span>' + escapeHtml(site.title || '') + ' <code style="font-size:10px;color:#94a3b8;direction:ltr;">' + escapeHtml(site.domain || '') + '</code></span></label>');
        });
        el.sites.innerHTML = html.join('');
    }

    function save(apply) {
        if (!state.id) {
            setMessage('این دارایی هنوز ذخیره نشده است؛ ابتدا آن را با فرم ایجاد دارایی بسازید، سپس از جدول ویرایش زنده را باز کنید.', true);
            return;
        }
        if (['button', 'icon', 'motion'].indexOf(state.kind) !== -1) {
            setMessage('ذخیره از استودیو برای هدر، فوتر و سکشن فعال است؛ برای این خانواده از فرم ویرایش همین صفحه استفاده کنید.', true);
            return;
        }
        var sites = apply ? state.selectedSites.map(Number) : [];
        setMessage('در حال ذخیره…');
        fetch(ROUTES.save, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                kind: state.kind,
                id: state.id,
                title: state.title,
                blocks: state.blocks,
                apply_site_ids: sites
            })
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok || !data.ok) { throw new Error(data.message || 'ذخیره ناموفق بود.'); }
                return data;
            });
        }).then(function (data) {
            state.version = data.version;
            state.blocks = data.blocks || state.blocks;
            state.savedJson = JSON.stringify(state.blocks);
            el.version.textContent = 'v' + state.version;
            setMessage(data.message || 'ذخیره شد.', false);
            renderVisual();
            syncJson();
            schedulePreview();
        }).catch(function (error) {
            setMessage(error.message || 'ذخیره ناموفق بود.', true);
        });
    }

    dialog.addEventListener('click', function (event) {
        var target = event.target.closest('button');
        if (!target) { return; }

        if (target.hasAttribute('data-close')) { dialog.close(); return; }
        if (target.hasAttribute('data-tab')) { setTab(target.getAttribute('data-tab')); return; }
        if (target.hasAttribute('data-panel-tab')) { setPanel(target.getAttribute('data-panel-tab')); return; }
        if (target.hasAttribute('data-vp') && target.closest('[data-viewports]')) { applyViewport(target.getAttribute('data-vp')); postToFrame({ action: 'scroll-top' }); return; }

        var action = target.getAttribute('data-action');
        if (action === 'theme') {
            state.theme = state.theme === 'dark' ? 'light' : 'dark';
            target.textContent = state.theme === 'dark' ? 'حالت روشن' : 'حالت تاریک';
            postToFrame({ action: 'theme', value: state.theme });
            return;
        }
        if (action === 'scroll-test') { postToFrame({ action: 'scroll-test' }); return; }
        if (action === 'save') { save(false); return; }
        if (action === 'apply') { save(true); return; }
        if (action === 'format') {
            try { el.json.value = JSON.stringify(JSON.parse(el.json.value), null, 2); el.jsonError.textContent = ''; }
            catch (error) { showJsonError(error, el.json.value); }
            return;
        }
        if (action === 'apply-json') { parseJsonEditor(); return; }
        if (action === 'add-link') {
            var links = props().nav_links;
            if (!Array.isArray(links)) { links = []; }
            links.push({ label: 'آیتم جدید', url: '#', icon: '' });
            props().nav_links = links;
            renderVisual(); syncJson(); schedulePreview();
            return;
        }
        if (action === 'remove-link') {
            var index = Number(target.getAttribute('data-link-index'));
            var list = props().nav_links;
            if (Array.isArray(list) && index >= 0) { list.splice(index, 1); }
            props().nav_links = list;
            renderVisual(); syncJson(); schedulePreview();
            return;
        }
    });

    el.fields.addEventListener('input', function (event) {
        var input = event.target;
        if (input.hasAttribute('data-link-index')) {
            var index = Number(input.getAttribute('data-link-index'));
            var key = input.getAttribute('data-link-key');
            var list = props().nav_links;
            if (Array.isArray(list) && list[index]) { list[index][key] = input.value; }
            syncJson(); schedulePreview();
            return;
        }
        var key = input.getAttribute('data-prop');
        if (!key) { return; }
        var type = input.getAttribute('data-type') || 'text';
        var value = input.type === 'checkbox' ? input.checked : (type === 'number' || type === 'range' ? Number(input.value) : input.value);
        updateProp(key, value, type, input);
    });

    el.fields.addEventListener('change', function (event) {
        var picker = event.target;
        if (!picker.hasAttribute('data-color-picker')) { return; }
        var key = picker.getAttribute('data-color-picker');
        props()[key] = picker.value;
        var text = el.fields.querySelector('[data-prop="' + key + '"]');
        if (text) { text.value = picker.value; }
        syncJson(); schedulePreview();
    });

    el.json.addEventListener('focus', function () { jsonFocused = true; });
    el.json.addEventListener('blur', function () { jsonFocused = false; });
    el.json.addEventListener('input', function () {
        clearTimeout(jsonTimer);
        jsonTimer = setTimeout(parseJsonEditor, 250);
    });

    el.sites.addEventListener('change', function (event) {
        var input = event.target;
        if (!input.hasAttribute('data-site-id')) { return; }
        var id = Number(input.getAttribute('data-site-id'));
        var index = state.selectedSites.indexOf(id);
        if (input.checked && index === -1) { state.selectedSites.push(id); }
        if (!input.checked && index !== -1) { state.selectedSites.splice(index, 1); }
    });

    window.addEventListener('resize', function () {
        if (dialog.open) { applyViewport(state.viewport); }
    });

    window.TBStudio = {
        openAsset: function (kind, id) { open(kind, id, null); },
        openNew: function (kind, blocksJson) {
            var blocks = null;
            if (blocksJson) {
                try { blocks = JSON.parse(blocksJson); } catch (error) { blocks = null; }
                if (blocks && !Array.isArray(blocks)) { blocks = [blocks]; }
            }
            open(kind || 'header', 0, blocks);
        }
    };
})();
</script>
