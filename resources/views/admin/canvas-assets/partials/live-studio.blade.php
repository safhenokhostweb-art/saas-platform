{{-- ADR-091 — Live Asset Studio: isolated real-runtime preview + two-way
     visual/JSON editor + unified code/file intake + draggable locked-height
     shell + persist & apply. Rendered once on the Canvas assets page. --}}
<style>
.tb-studio { width: min(96vw, 1520px); height: 90vh; max-height: 90vh; max-width: none; padding: 0; border: 0; border-radius: 22px; background: #fff; color: #111827; box-shadow: 0 40px 90px rgba(15, 23, 42, .35); overflow: hidden; }
.tb-studio[open] { display: flex; flex-direction: column; }
.tb-studio.is-fullscreen { width: 100vw !important; height: 100vh !important; max-height: 100vh !important; left: 0 !important; top: 0 !important; margin: 0 !important; border-radius: 0; }
.tb-studio::backdrop { background: rgba(15, 23, 42, .55); backdrop-filter: blur(3px); }
.tb-studio-shell { display: flex; flex-direction: column; flex: 1; min-height: 0; height: 100%; overflow: hidden; }
.tb-studio-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 16px; border-bottom: 1px solid #e5e7eb; background: #f8fafc; flex-shrink: 0; cursor: move; user-select: none; }
.tb-studio-bar button, .tb-studio-bar input, .tb-studio-bar select, .tb-studio-bar a { cursor: pointer; }
.tb-studio-heading { display: flex; align-items: baseline; gap: 8px; margin-inline-end: auto; min-width: 200px; }
.tb-studio-drag-grip { font-size: 13px; color: #94a3b8; letter-spacing: 1px; line-height: 1; }
.tb-studio-eyebrow { font-size: 10px; font-weight: 800; letter-spacing: .12em; color: #4f46e5; text-transform: uppercase; }
.tb-studio-heading strong { font-size: 14px; }
.tb-studio-version { font-size: 11px; font-family: monospace; background: #eef2ff; color: #3730a3; border-radius: 999px; padding: 3px 9px; }
.tb-studio-tools, .tb-studio-save { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.tb-studio button { font: inherit; font-size: 12px; border-radius: 10px; border: 1px solid #d1d5db; background: #fff; color: #374151; padding: 6px 10px; cursor: pointer; transition: background-color .18s ease, border-color .18s ease, color .18s ease, opacity .18s ease; }
.tb-studio button:hover { background: #f3f4f6; }
.tb-studio button:disabled { opacity: .6; cursor: wait; }
.tb-studio button.is-active { background: #4f46e5; border-color: #4f46e5; color: #fff; }
.tb-studio button[data-action="save"] { background: #eef2ff; border-color: #c7d2fe; color: #3730a3; font-weight: 700; }
.tb-studio button[data-action="apply"] { background: #4f46e5; border-color: #4f46e5; color: #fff; font-weight: 700; }
.tb-studio button[data-action="apply-json"], .tb-studio button[data-action="convert-and-apply"] { background: #059669; border-color: #059669; color: #fff; font-weight: 700; }
.tb-studio button[data-action="apply-json"]:hover, .tb-studio button[data-action="convert-and-apply"]:hover { background: #047857; }
.tb-studio-seg { display: inline-flex; gap: 4px; background: #eef2f7; border-radius: 12px; padding: 3px; }
.tb-studio-seg button { border: 0; background: transparent; }
.tb-studio-body { display: grid; grid-template-columns: minmax(0, 1fr) 460px; flex: 1; min-height: 0; overflow: hidden; }
.tb-studio-stage-wrap { display: flex; flex-direction: column; min-width: 0; min-height: 0; overflow-y: auto; background: #eef1f6; position: relative; }
.tb-studio-stage { flex: 1; display: flex; justify-content: center; overflow: auto; padding: 14px; min-height: 0; }
.tb-studio-stage[data-loading="true"]::after { content: "در حال بارگذاری پیش‌نمایش زنده…"; position: absolute; inset-block-start: 18px; inset-inline-start: 18px; background: rgba(15, 23, 42, .85); color: #fff; font-size: 11px; padding: 6px 12px; border-radius: 999px; pointer-events: none; z-index: 5; }
.tb-studio-stage iframe { border: 0; background: #fff; border-radius: 14px; box-shadow: 0 10px 30px rgba(15, 23, 42, .12); width: 100%; height: 100%; transition: width .2s ease; }
.tb-studio-stage-meta { display: flex; justify-content: space-between; gap: 12px; padding: 8px 16px; font-size: 11px; color: #64748b; border-top: 1px solid #e2e8f0; background: #f8fafc; flex-shrink: 0; }
.tb-studio-stage-meta [data-status].is-error { color: #b91c1c; font-weight: 700; }
.tb-studio-panel-wrap { display: flex; flex-direction: column; min-height: 0; overflow-y: auto; border-inline-start: 1px solid #e5e7eb; background: #fff; }
.tb-studio-tabs, .tb-studio-panel-tabs { display: flex; gap: 6px; padding: 10px 12px; border-bottom: 1px solid #eef2f7; flex-shrink: 0; }
.tb-studio-tabs button, .tb-studio-panel-tabs button { flex: 1; font-size: 11.5px; }
.tb-studio-panel { flex: 1; overflow-y: auto; padding: 12px; min-height: 0; }
.tb-studio-panel[hidden] { display: none; }
.tb-studio-group { border: 1px solid #e5e7eb; border-radius: 12px; margin-bottom: 10px; overflow: hidden; }
.tb-studio-group > summary { cursor: pointer; padding: 9px 12px; font-size: 12px; font-weight: 700; background: #f8fafc; color: #334155; }
.tb-studio-group-body { padding: 10px 12px; display: grid; gap: 10px; }
.tb-studio-field { display: grid; gap: 4px; }
.tb-studio-field label { font-size: 11px; color: #475569; display: flex; justify-content: space-between; gap: 8px; }
.tb-studio-field label code { font-size: 10px; color: #94a3b8; direction: ltr; }
.tb-studio-field input[type="text"], .tb-studio-field input[type="number"], .tb-studio-field input[type="url"], .tb-studio-field select, .tb-studio-field textarea, .tb-studio-code-row select, .tb-studio-code-row input[type="text"] { width: 100%; border: 1px solid #d1d5db; border-radius: 9px; padding: 7px 9px; font: inherit; font-size: 12px; background: #fff; color: #111827; }
.tb-studio-field textarea { min-height: 76px; max-height: 360px; overflow-y: auto; resize: vertical; font-family: ui-monospace, monospace; direction: ltr; }
.tb-studio-field input[type="color"] { width: 42px; height: 30px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; padding: 2px; }
.tb-studio-field .tb-studio-color-row { display: flex; gap: 8px; align-items: center; }
.tb-studio-field .tb-studio-toggle { display: flex; align-items: center; gap: 8px; }
.tb-studio-json-tools { display: flex; gap: 8px; margin-bottom: 10px; flex-wrap: wrap; align-items: center; }
.tb-studio-panel textarea[data-json], .tb-studio-panel textarea[data-code-input] { width: 100%; min-height: 220px; max-height: 360px; overflow-y: auto; resize: vertical; border: 1px solid #d1d5db; border-radius: 12px; padding: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11.5px; line-height: 1.6; direction: ltr; text-align: left; background: #0f172a; color: #e2e8f0; }
.tb-studio-panel textarea[data-code-input].is-compact { min-height: 120px; }
.tb-studio-json-error { margin-top: 8px; padding: 8px 10px; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; font-size: 11.5px; color: #b91c1c; white-space: pre-wrap; line-height: 1.7; }
.tb-studio-json-error:empty { display: none; }
.tb-studio-code-feedback { margin-top: 8px; padding: 8px 10px; border-radius: 10px; background: #ecfdf5; border: 1px solid #a7f3d0; font-size: 11.5px; color: #065f46; line-height: 1.7; }
.tb-studio-code-feedback:empty { display: none; }
.tb-studio-code-stack { display: grid; gap: 10px; }
.tb-studio-code-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.tb-studio-code-mode { display: flex; gap: 6px; background: #f1f5f9; padding: 4px; border-radius: 10px; }
.tb-studio-code-mode button { flex: 1; border: 0; background: transparent; font-size: 11px; padding: 5px 8px; }
.tb-studio-code-mode button.is-active { background: #fff; color: #3730a3; box-shadow: 0 1px 2px rgba(15,23,42,.08); font-weight: 700; }
.tb-studio-code-label { display: flex; justify-content: space-between; align-items: center; font-size: 11px; font-weight: 700; color: #334155; margin-bottom: 4px; }
.tb-studio-sites { border-top: 1px solid #eef2f7; padding: 10px 12px; max-height: 130px; overflow-y: auto; flex-shrink: 0; }
.tb-studio-sites strong { display: block; font-size: 11px; color: #334155; margin-bottom: 6px; }
.tb-studio-site { display: flex; align-items: center; gap: 7px; font-size: 11px; color: #475569; padding: 3px 0; }
.tb-studio-message { min-height: 18px; padding: 0 12px 10px; font-size: 11.5px; color: #047857; flex-shrink: 0; }
.tb-studio-message.is-error { color: #b91c1c; }
.tb-studio-repeater { display: grid; gap: 8px; }
.tb-studio-repeater-row { display: grid; grid-template-columns: 1fr 1fr 80px 28px; gap: 6px; align-items: center; }
.tb-studio-repeater-row input { width: 100%; border: 1px solid #d1d5db; border-radius: 8px; padding: 6px 8px; font-size: 11px; }
.tb-studio-repeater-row button { padding: 4px 7px; }
@media (max-width: 1100px) { .tb-studio-body { grid-template-columns: 1fr; } .tb-studio-panel-wrap { border-inline-start: 0; border-top: 1px solid #e5e7eb; max-height: 46vh; } }
</style>

<dialog id="tb-live-studio" class="tb-studio" aria-label="استودیوی زندهٔ دارایی Canvas">
    <div class="tb-studio-shell">
        <header class="tb-studio-bar" data-drag-handle title="برای جابجایی پنجره بکشید">
            <div class="tb-studio-heading">
                <span class="tb-studio-drag-grip" aria-hidden="true">⋮⋮</span>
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
                <button type="button" data-action="reset-position" title="بازنشانی موقعیت پنجره">بازنشانی موقعیت</button>
                <button type="button" data-action="fullscreen" title="تمام‌صفحه / بازگردانی اندازه">تمام‌صفحه</button>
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
                    <button type="button" data-tab="code">ورودی کد / فایل</button>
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
                    <textarea data-json dir="ltr" spellcheck="false" aria-label="ویرایشگر JSON" placeholder='{"type":"nav_header","title":"...","props":{...}} یا [{"type":"nav_header","props":{...}}] یا {"header_skin":"modern","logo_text":"..."}'></textarea>
                    <div class="tb-studio-json-error" data-json-error role="alert"></div>
                </div>
                <div data-panel="code" class="tb-studio-panel" hidden>
                    <div class="tb-studio-code-stack">
                        <div class="tb-studio-code-row">
                            <div>
                                <label class="tb-studio-code-label" for="tb-studio-code-kind">نوع دارایی</label>
                                <select id="tb-studio-code-kind" data-code-kind>
                                    <option value="auto">تشخیص خودکار</option>
                                    <option value="header">هدر (nav_header)</option>
                                    <option value="footer">فوتر (nav_footer)</option>
                                    <option value="section">سکشن آماده (section)</option>
                                    <option value="slider">اسلایدر (slider)</option>
                                    <option value="button_list">لیست دکمه (button_list)</option>
                                    <option value="icon_list">لیست آیکون (icon_list)</option>
                                    <option value="motion">موشن گرافیک (module:motion)</option>
                                </select>
                            </div>
                            <div>
                                <label class="tb-studio-code-label" for="tb-studio-code-title">عنوان دارایی</label>
                                <input id="tb-studio-code-title" type="text" data-code-title placeholder="مثلاً: هدر Verdant / tnv-06">
                            </div>
                        </div>

                        <div class="tb-studio-code-row" data-code-header-target-wrap>
                            <div>
                                <label class="tb-studio-code-label" for="tb-studio-code-import-target">بخش هدف ورود استایل هدر</label>
                                <select id="tb-studio-code-import-target" data-code-import-target>
                                    <option value="both">هم‌زمان: منوی بالا + منوی پایین موبایل</option>
                                    <option value="top_header">فقط منوی بالا (منوی پایین موبایل مستقل بماند)</option>
                                    <option value="mobile_bottom_bar">فقط منوی پایین موبایل (منوی بالا مستقل بماند)</option>
                                </select>
                            </div>
                            <div>
                                <label class="tb-studio-code-label" for="tb-studio-style-preset-select">اعمال سریع استایل روی هر بخش</label>
                                <div style="display:flex;gap:4px;">
                                    <select id="tb-studio-style-preset-select" data-studio-style-select style="flex:1;"></select>
                                    <button type="button" data-action="apply-style-top" title="اعمال روی منوی بالا" style="padding:4px 8px;font-size:11px;">منوی بالا</button>
                                    <button type="button" data-action="apply-style-mbb" title="اعمال روی منوی پایین موبایل" style="padding:4px 8px;font-size:11px;">پایین موبایل</button>
                                </div>
                            </div>
                        </div>

                        <div class="tb-studio-code-mode" role="group" aria-label="حالت ورود کد">
                            <button type="button" data-code-mode="unified" class="is-active">کادر ترکیبی (HTML+CSS+JS+JSON)</button>
                            <button type="button" data-code-mode="split">کادرهای مجزا (HTML / CSS / JS)</button>
                        </div>

                        <div>
                            <label style="display:flex;align-items:center;gap:8px;font-size:12px;font-weight:600;color:#0f172a;background:#eef2ff;padding:8px 10px;border-radius:10px;border:1px solid #c7d2fe;cursor:pointer;">
                                <input type="checkbox" data-code-full-fidelity>
                                <span>حالت وفاداری ۱۰۰٪ (حفظ کامل HTML / CSS / JS بدون خرد شدن به بلوک استاندارد)</span>
                            </label>
                        </div>

                        <div>
                            <label class="tb-studio-code-label">
                                <span>بارگذاری از فایل (.html, .css, .js, .json)</span>
                            </label>
                            <input type="file" data-code-files accept=".html,.htm,.css,.js,.json,.txt" multiple style="font-size:11px;width:100%;">
                        </div>

                        <div data-code-box="unified">
                            <div class="tb-studio-code-label">
                                <span>پیست یکپارچه کد (HTML، @theme Tailwind، CSS، JS، Elementor یا JSON)</span>
                            </div>
                            <textarea data-code-input data-code-unified dir="ltr" spellcheck="false" placeholder="@theme { --color-brand: #10b981; }&#10;&lt;header class=&quot;sticky top-0 ...&quot;&gt;...&lt;/header&gt;&#10;const observer = new IntersectionObserver(...);"></textarea>
                        </div>

                        <details class="tb-studio-group" data-code-mbb-box>
                            <summary>کد اختصاصی منوی پایین موبایل (اختیاری — در صورت جدا بودن از کد هدر)</summary>
                            <div class="tb-studio-group-body">
                                <textarea data-code-input data-code-mbb-payload class="is-compact" dir="ltr" spellcheck="false" placeholder="&lt;nav class=&quot;tb-mobile-bottom-bar fixed bottom-0 ...&quot;&gt;...&lt;/nav&gt;&#10;&lt;style&gt;.tb-mobile-bottom-bar { ... }&lt;/style&gt;"></textarea>
                                <div class="tb-studio-json-tools" style="margin-bottom:0;">
                                    <button type="button" data-action="reset-base-top">بازنشانی منوی بالا به استایل پایه</button>
                                    <button type="button" data-action="reset-base-mbb">بازنشانی منوی پایین موبایل به استایل پایه</button>
                                </div>
                            </div>
                        </details>

                        <div data-code-box="split" hidden class="tb-studio-code-stack">
                            <div>
                                <div class="tb-studio-code-label"><span>HTML / Tailwind Markup</span></div>
                                <textarea data-code-input data-code-html class="is-compact" dir="ltr" spellcheck="false" placeholder="&lt;header class=&quot;...&quot;&gt;...&lt;/header&gt;"></textarea>
                            </div>
                            <div>
                                <div class="tb-studio-code-label"><span>CSS / Tailwind v4 @theme</span></div>
                                <textarea data-code-input data-code-css class="is-compact" dir="ltr" spellcheck="false" placeholder="@theme { --color-verdant: #10b981; }&#10;[data-shrunk=&quot;true&quot;] { height: 60px; }"></textarea>
                            </div>
                            <div>
                                <div class="tb-studio-code-label"><span>JavaScript (اختیاری — مثل IntersectionObserver)</span></div>
                                <textarea data-code-input data-code-js class="is-compact" dir="ltr" spellcheck="false" placeholder="const observer = new IntersectionObserver(...);"></textarea>
                            </div>
                        </div>

                        <div class="tb-studio-json-tools" style="margin-bottom:0;">
                            <button type="button" data-action="convert-and-apply">تبدیل و اعمال فوری در پیش‌نمایش زنده</button>
                            <button type="button" data-action="clear-code">پاک‌سازی</button>
                        </div>
                        <div class="tb-studio-json-error" data-code-error role="alert"></div>
                        <div class="tb-studio-code-feedback" data-code-feedback role="status"></div>
                    </div>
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

    @php($studioDesigner = \SaaSPlatform\ThemeRuntime\Access\SiteAssetEntitlements::platformDesigner())
    var SCHEMAS = {
        header: @json(\SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::schema($studioDesigner)),
        footer: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('nav_footer')['schema'] ?? []),
        section: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('section')['schema'] ?? []),
        slider: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('slider')['schema'] ?? []),
        button_list: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('button_list')['schema'] ?? []),
        icon_list: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('icon_list')['schema'] ?? []),
        button: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('button')['schema'] ?? []),
        icon: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('icon')['schema'] ?? []),
        motion: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::get('module:motion')['schema'] ?? [])
    };
    var DEFAULTS = {
        header: @json(\SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::fullDefaultProps('default')),
        footer: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('nav_footer')),
        section: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('section')),
        slider: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('slider')),
        button_list: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('button_list')),
        icon_list: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('icon_list')),
        button: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('button')),
        icon: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('icon')),
        motion: @json(\SaaSPlatform\ThemeRuntime\BlockRegistry::fullDefaultProps('module:motion'))
    };
    var BASE_STYLES = {
        top_header: @json(\SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog::baseStylePropsForTarget('top_header')),
        mobile_bottom_bar: @json(\SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog::baseStylePropsForTarget('mobile_bottom_bar')),
        mbb_items: @json(\SaaSPlatform\ThemeRuntime\Header\SharedHeaderSchema::defaultMobileBottomBarItems())
    };
    var HEADER_STYLE_CATALOG = @json(\SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog::catalogFor($studioDesigner));
    // ADR-091: the exact visual/feature defaults of every catalog style, per
    // target. The studio used to switch only `header_skin`/`_preset_slug`, so
    // a newly chosen skin kept the old header's colors until a manual reset.
    // Computed by HeaderStyleCatalog::styleDefaultsByTarget() — never build
    // collections/closures inside a Blade directive again: the compiler
    // miscounts nested brackets and the whole page dies with a 500.
    var STYLE_DEFAULTS = @json(\SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog::styleDefaultsByTarget($studioDesigner));
    var SITES = @json($grantSites ?? []);
    var GRANTS = @json($siteGrantsByAsset ?? []);
    var ROUTES = {
        load: @json(route('admin.canvas-assets.live-asset.load')),
        preview: @json(route('admin.canvas-assets.live-preview')),
        convert: @json(route('admin.canvas-assets.convert')),
        save: @json(route('admin.canvas-assets.live-asset.save'))
    };
    var CSRF = @json(csrf_token());
    var VIEWPORTS = { desktop: 1440, tablet: 768, mobile: 390 };
    var TYPE_BY_KIND = {
        header: 'nav_header', footer: 'nav_footer', section: 'section',
        slider: 'slider', button_list: 'button_list', icon_list: 'icon_list',
        button: 'button', icon: 'icon', motion: 'module:motion'
    };
    var KIND_BY_TYPE = {
        nav_header: 'header', header_modern_v1: 'header', header_glass_nimbus: 'header', header: 'header',
        nav_footer: 'footer', footer: 'footer',
        section: 'section', slider: 'slider',
        button_list: 'button_list', icon_list: 'icon_list',
        button: 'button', icon: 'icon', 'module:motion': 'motion'
    };

    var studioState = {
        kind: 'header', id: 0, title: '', slug: '', version: '',
        blocks: [], props: {}, previewHtml: '', savedJson: '',
        tab: 'visual', panel: 'content', viewport: 'desktop', theme: 'light',
        codeMode: 'unified', selectedSites: []
    };
    var state = studioState;
    var previewTimer = null, jsonTimer = null, jsonFocused = false;
    var dragState = { active: false, startX: 0, startY: 0, startLeft: 0, startTop: 0, positioned: false };

    var el = {
        bar: dialog.querySelector('[data-drag-handle]'),
        title: dialog.querySelector('[data-title]'),
        version: dialog.querySelector('[data-version]'),
        frame: dialog.querySelector('[data-frame]'),
        stage: dialog.querySelector('[data-stage]'),
        status: dialog.querySelector('[data-status]'),
        dimensions: dialog.querySelector('[data-dimensions]'),
        fields: dialog.querySelector('[data-fields]'),
        json: dialog.querySelector('[data-json]'),
        jsonError: dialog.querySelector('[data-json-error]'),
        applyJsonBtn: dialog.querySelector('[data-action="apply-json"]'),
        codeKind: dialog.querySelector('[data-code-kind]'),
        codeTitle: dialog.querySelector('[data-code-title]'),
        codeImportTarget: dialog.querySelector('[data-code-import-target]'),
        codeMbbPayload: dialog.querySelector('[data-code-mbb-payload]'),
        studioStyleSelect: dialog.querySelector('[data-studio-style-select]'),
        codeUnified: dialog.querySelector('[data-code-unified]'),
        codeHtml: dialog.querySelector('[data-code-html]'),
        codeCss: dialog.querySelector('[data-code-css]'),
        codeJs: dialog.querySelector('[data-code-js]'),
        codeFiles: dialog.querySelector('[data-code-files]'),
        codeFullFidelity: dialog.querySelector('[data-code-full-fidelity]'),
        codeError: dialog.querySelector('[data-code-error]'),
        codeFeedback: dialog.querySelector('[data-code-feedback]'),
        convertBtn: dialog.querySelector('[data-action="convert-and-apply"]'),
        fullscreenBtn: dialog.querySelector('[data-action="fullscreen"]'),
        sites: dialog.querySelector('[data-sites]'),
        message: dialog.querySelector('[data-message]')
    };

    function clone(value) { return JSON.parse(JSON.stringify(value === undefined ? null : value)); }
    function props() {
        if (!state.blocks[0]) {
            state.blocks = [{ id: 'studio_new', type: typeFor(state.kind), props: clone(DEFAULTS[state.kind] || {}) }];
        }
        if (!state.blocks[0].props || typeof state.blocks[0].props !== 'object') {
            state.blocks[0].props = clone(DEFAULTS[state.kind] || {});
        }
        state.props = state.blocks[0].props;
        return state.blocks[0].props;
    }
    function typeFor(kind) { return TYPE_BY_KIND[kind] || 'nav_header'; }
    function setStatus(text, error) {
        el.status.textContent = text;
        el.status.classList.toggle('is-error', !!error);
    }
    function setMessage(text, error) {
        el.message.textContent = text || '';
        el.message.classList.toggle('is-error', !!error);
    }
    function setLoading(loading) {
        el.stage.setAttribute('data-loading', loading ? 'true' : 'false');
        if (el.applyJsonBtn) { el.applyJsonBtn.disabled = !!loading; }
        if (el.convertBtn) { el.convertBtn.disabled = !!loading; }
    }

    function resetWindowPosition() {
        dialog.classList.remove('is-fullscreen');
        dialog.style.position = '';
        dialog.style.left = '';
        dialog.style.top = '';
        dialog.style.margin = '';
        dragState.positioned = false;
        if (el.fullscreenBtn) { el.fullscreenBtn.textContent = 'تمام‌صفحه'; }
        if (dialog.open) { applyViewport(state.viewport); }
    }

    function clampDialogPosition(left, top) {
        var rect = dialog.getBoundingClientRect();
        var maxLeft = Math.max(0, window.innerWidth - rect.width);
        var maxTop = Math.max(0, window.innerHeight - rect.height);
        return {
            left: Math.min(maxLeft, Math.max(0, left)),
            top: Math.min(maxTop, Math.max(0, top))
        };
    }

    function initDrag() {
        if (!el.bar) { return; }
        el.bar.addEventListener('pointerdown', function (event) {
            if (event.button !== 0 || dialog.classList.contains('is-fullscreen')) { return; }
            if (event.target.closest('button, input, select, textarea, a, [data-no-drag]')) { return; }
            var rect = dialog.getBoundingClientRect();
            dialog.style.position = 'fixed';
            dialog.style.margin = '0';
            dialog.style.left = rect.left + 'px';
            dialog.style.top = rect.top + 'px';
            dragState.active = true;
            dragState.positioned = true;
            dragState.startX = event.clientX;
            dragState.startY = event.clientY;
            dragState.startLeft = rect.left;
            dragState.startTop = rect.top;
            if (el.bar.setPointerCapture) {
                try { el.bar.setPointerCapture(event.pointerId); } catch (e) {}
            }
        });

        window.addEventListener('pointermove', function (event) {
            if (!dragState.active) { return; }
            var dx = event.clientX - dragState.startX;
            var dy = event.clientY - dragState.startY;
            var clamped = clampDialogPosition(dragState.startLeft + dx, dragState.startTop + dy);
            dialog.style.left = clamped.left + 'px';
            dialog.style.top = clamped.top + 'px';
        });

        function stopDrag() { dragState.active = false; }
        window.addEventListener('pointerup', stopDrag);
        window.addEventListener('pointercancel', stopDrag);
    }

    function mergeWithDefaults(kind, rawProps) {
        var base = clone(DEFAULTS[kind] || {});
        if (!rawProps || typeof rawProps !== 'object') { return base; }
        Object.keys(rawProps).forEach(function (key) {
            base[key] = rawProps[key];
        });
        return base;
    }

    function normalizeStudioBlocks(blocks, kind) {
        if (!Array.isArray(blocks) || !blocks.length) {
            return [{ id: 'studio_new', type: typeFor(kind), props: clone(DEFAULTS[kind] || {}) }];
        }
        return blocks.map(function (blk, idx) {
            blk = blk && typeof blk === 'object' ? blk : {};
            var resolvedKind = KIND_BY_TYPE[String(blk.type || '').toLowerCase()] || kind;
            var mergedProps = mergeWithDefaults(resolvedKind, blk.props || {});
            return {
                id: blk.id || ('studio_' + (idx + 1)),
                type: typeFor(resolvedKind),
                props: mergedProps
            };
        });
    }

    function open(kind, id, seedBlocks) {
        state.kind = kind || 'header';
        state.id = id || 0;
        state.selectedSites = [];
        state.tab = 'visual';
        state.panel = 'content';
        state.theme = 'light';
        state.viewport = 'desktop';
        setMessage('');
        if (el.jsonError) { el.jsonError.textContent = ''; }
        if (el.codeError) { el.codeError.textContent = ''; }
        if (el.codeFeedback) { el.codeFeedback.textContent = ''; }
        jsonFocused = false;
        resetWindowPosition();
        setStatus('در حال ساخت پیش‌نمایش…');
        if (!dialog.open) { dialog.showModal(); }
        syncTabs();
        syncCodeInputsMeta();
        renderSites();
        if (!id) {
            state.title = 'دارایی جدید (ذخیره‌نشده)';
            state.slug = '';
            state.version = '—';
            state.previewHtml = '';
            state.blocks = normalizeStudioBlocks(seedBlocks, state.kind);
            state.props = state.blocks[0].props;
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
            state.blocks = normalizeStudioBlocks(data.blocks, state.kind);
            state.props = state.blocks[0].props;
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
        syncCodeInputsMeta();
        state.savedJson = JSON.stringify(state.blocks);
        renderVisual();
        syncJson();
        renderSites();
        applyViewport(state.viewport);
        requestPreview();
    }

    function syncCodeInputsMeta() {
        if (el.codeKind && ['header', 'footer', 'section'].indexOf(state.kind) !== -1) {
            el.codeKind.value = state.kind;
        }
        if (el.codeTitle) {
            el.codeTitle.value = (state.title && state.title !== 'دارایی جدید (ذخیره‌نشده)') ? state.title : '';
        }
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
        dialog.querySelectorAll('[data-code-mode]').forEach(function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-code-mode') === state.codeMode);
        });
        dialog.querySelectorAll('[data-code-box]').forEach(function (box) {
            box.hidden = box.getAttribute('data-code-box') !== state.codeMode;
        });
    }

    function setTab(tab) { state.tab = tab; syncTabs(); }
    function setPanel(panel) { state.panel = panel; syncTabs(); renderVisual(); }
    function setCodeMode(mode) { state.codeMode = mode === 'split' ? 'split' : 'unified'; syncTabs(); }

    function conditionMatches(condition) {
        if (!condition || typeof condition !== 'object') { return true; }
        var current = props();
        return Object.keys(condition).every(function (key) {
            var negate = key.slice(-1) === '!';
            var cleanKey = negate ? key.slice(0, -1) : key;
            var expected = condition[key];
            var actual = current[cleanKey];
            var matched;
            if (expected === true) { matched = actual === true || actual === 1 || actual === '1'; }
            else if (expected === false) { matched = actual === false || actual === 0 || actual === '0' || actual === undefined; }
            else if (Array.isArray(expected)) { matched = expected.map(String).indexOf(String(actual === undefined ? '' : actual)) !== -1; }
            else { matched = String(actual === undefined ? '' : actual) === String(expected); }
            return negate ? !matched : matched;
        });
    }

    function schemaFor(kind) { return SCHEMAS[kind] || null; }

    function inferPanel(key, field) {
        if (field && field.panel) { return field.panel; }
        var group = String((field && field.group) || '');
        if (/استایل|رنگ|تیپوگرافی|نوار پایین/.test(group) || /color|bg|gradient|font|opacity|divider/i.test(key)) { return 'style'; }
        if (/ریسپانسیو|فاصله و حاشیه|رفتار|پیشرفته|custom_css|padding|margin|border|shadow|z_index|hide_on/i.test(group + ' ' + key)) { return 'advanced'; }
        return 'content';
    }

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
        if (!schema || !Object.keys(schema).length) { schema = genericFields(kind); }

        var html = [];
        var groups = {};
        var groupOrder = [];
        fieldOrder(schema).forEach(function (key) {
            var field = schema[key];
            if (!field || field.hidden || field.theme_scope) { return; }
            var panel = inferPanel(key, field);
            if (panel !== state.panel) { return; }
            if (!conditionMatches(field.condition)) { return; }
            var group = field.group || (panel === 'advanced' ? 'پیشرفته' : (panel === 'style' ? 'استایل' : 'محتوا'));
            if (!groups[group]) { groups[group] = []; groupOrder.push(group); }
            groups[group].push([key, field]);
        });

        var currentProps = props();
        var corpH1 = currentProps._preset_slug === 'header-hdr-shrkty-1';
        if (currentProps.custom_render_mode === 'full_fidelity' && !corpH1) {
            // Generic descriptor normalization (shared concept with FidelityDescriptor): derive missing css vars from CSS.
            if ((!Array.isArray(currentProps.custom_css_vars) || currentProps.custom_css_vars.length === 0) && typeof currentProps.custom_css === 'string' && currentProps.custom_css.indexOf('--') !== -1) {
                var seen = {};
                var vars = [];
                var re = /(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+)(?:;|(?=\s*\}))/g;
                var m;
                while ((m = re.exec(currentProps.custom_css)) !== null) {
                    var name = m[1].trim();
                    var val = m[2].trim();
                    if (!name || !val) continue;
                    var color = /^(?:#[0-9a-f]{3,8}|rgba?\(|hsla?\(|hwb\(|oklch\(|oklab\(|lab\(|lch\(|color-mix\(|var\()/i.test(val);
                    if (!seen[name]) { seen[name] = { name: name, value: val, is_color: color }; vars.push(seen[name]); }
                    else { seen[name].value = val; if (color) seen[name].is_color = true; }
                    if (vars.length >= 120) break;
                }
                if (vars.length) currentProps.custom_css_vars = vars;
            }
            if (Array.isArray(currentProps.custom_css_vars)) {
                currentProps.custom_css_vars.forEach(function(v){ if(v && !v.is_color){ var vv=String(v.value||''); if(/^(?:#[0-9a-f]{3,8}|rgba?\(|hsla?\(|hwb\(|oklch\(|oklab\(|lab\(|lch\(|color-mix\(|var\()/i.test(vv)) v.is_color=true; } });
            }
        }

        if (state.panel === 'style' && !corpH1 && Array.isArray(currentProps.custom_css_vars) && currentProps.custom_css_vars.length > 0) {
            html.push('<details class="tb-studio-group" open data-inspector-group="متغیرهای رنگ و ظاهر (--*)"><summary>متغیرهای رنگ و ظاهر (--*)</summary><div class="tb-studio-group-body">');
            currentProps.custom_css_vars.forEach(function (v, idx) {
                if (!v || !v.name) { return; }
                var valStr = String(v.value === undefined || v.value === null ? '' : v.value);
                if (v.is_color) {
                    var hexMatch = valStr.match(/#[0-9a-f]{6}\b/i);
                    var hexVal = hexMatch ? hexMatch[0] : '#4f46e5';
                    html.push('<div class="tb-studio-field"><label><span>' + escapeHtml(v.name) + '</span><code dir="ltr">' + escapeHtml(v.name) + '</code></label><div class="tb-studio-color-row"><input type="color" value="' + escapeAttr(hexVal) + '" data-cf-var-picker="' + idx + '"><input type="text" dir="ltr" data-cf-var-idx="' + idx + '" value="' + escapeAttr(valStr) + '"></div></div>');
                } else {
                    html.push('<div class="tb-studio-field"><label><span>' + escapeHtml(v.name) + '</span><code dir="ltr">' + escapeHtml(v.name) + '</code></label><input type="text" dir="ltr" data-cf-var-idx="' + idx + '" value="' + escapeAttr(valStr) + '"></div>');
                }
            });
            html.push('</div></details>');
        }

        if (!groupOrder.length && !html.length) {
            el.fields.innerHTML = '<p style="font-size:12px;color:#64748b;line-height:1.9;">برای این بخش، کنترلی در این تب وجود ندارد؛ سایر تب‌های محتوا/استایل/پیشرفته یا ویرایشگر JSON را بررسی کنید.</p>';
            return;
        }

        groupOrder.forEach(function (group, index) {
            html.push('<details class="tb-studio-group"' + (index < 3 && currentProps.custom_render_mode !== 'full_fidelity' ? ' open' : '') + ' data-inspector-group="' + escapeAttr(group) + '"><summary>' + escapeHtml(group) + '</summary><div class="tb-studio-group-body">');
            groups[group].forEach(function (pair) { html.push(control(pair[0], pair[1], props()[pair[0]])); });
            html.push('</div></details>');
        });

        el.fields.innerHTML = html.join('');
    }

    var CORP_H1_PROP_TO_VARS = {
        bg_color: ['--corp-surface'],
        text_color: ['--corp-text', '--corp-page-text'],
        menu_color: ['--corp-nav-text'],
        menu_bg_hover: ['--corp-panel-hover'],
        border_bottom_color: ['--corp-border'],
        cta_bg_color: ['--corp-cta-bg', '--corp-accent'],
        cta_text_color: ['--corp-cta-text'],
        min_height: ['--corp-height'],
        header_radius: ['--corp-radius'],
        menu_gap: ['--corp-nav-gap'],
        content_max_width: ['--corp-container']
    };

    function parseCssColorToHex(value) {
        var v = String(value || '').trim();
        var m6 = v.match(/#([0-9a-f]{6})\b/i);
        if (m6) { return '#' + m6[1].toLowerCase(); }
        var m3 = v.match(/#([0-9a-f]{3})\b/i);
        if (m3) {
            var s = m3[1];
            return '#' + s[0] + s[0] + s[1] + s[1] + s[2] + s[2];
        }
        var rgb = v.match(/rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/i);
        if (rgb) {
            var toHex = function (n) {
                var c = Math.max(0, Math.min(255, Number(n) || 0)).toString(16);
                return c.length === 1 ? '0' + c : c;
            };
            return '#' + toHex(rgb[1]) + toHex(rgb[2]) + toHex(rgb[3]);
        }
        return '#ffffff';
    }

    function swatchPickerHtml(value, pickerAttr) {
        var valStr = String(value === undefined || value === null ? '' : value).trim();
        var hexVal = parseCssColorToHex(valStr);
        var bg = valStr || 'transparent';
        return '<span style="position:relative;display:inline-block;width:32px;height:30px;border-radius:8px;border:1px solid #cbd5e1;overflow:hidden;flex-shrink:0;background-image:conic-gradient(#e2e8f0 25%,#fff 0 50%,#e2e8f0 0 75%,#fff 0);background-size:10px 10px;">' +
            '<span data-swatch-for="' + escapeAttr(pickerAttr) + '" style="position:absolute;inset:0;background:' + escapeAttr(bg) + ';"></span>' +
            '<input type="color" value="' + escapeAttr(hexVal) + '" ' + pickerAttr + ' style="position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer;border:0;padding:0;">' +
            '</span>';
    }

    function applyCorpHeader1PropSync(key, value) {
        var current = props();
        if (current._preset_slug !== 'header-hdr-shrkty-1') { return; }
        var targets = CORP_H1_PROP_TO_VARS[key];
        if (!targets || !targets.length) { return; }
        var valStr = String(value === undefined || value === null ? '' : value).trim();
        if (valStr === '') { return; }
        if (['min_height', 'header_radius', 'menu_gap', 'content_max_width'].indexOf(key) !== -1 && /^-?\d+(\.\d+)?$/.test(valStr)) {
            valStr += 'px';
        }
        var css = String(current.custom_css || '');
        targets.forEach(function (varName) {
            var escaped = varName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            css = css.replace(new RegExp('(' + escaped + '\\s*:\\s*)([^;{}]+)(;|(?=\\s*\\}))', 'gi'), '$1' + valStr + '$3');
        });
        current.custom_css = css;
    }

    function applyCustomCssVarChange(idx, newValue) {
        var current = props();
        var vars = Array.isArray(current.custom_css_vars) ? current.custom_css_vars : [];
        var item = vars[idx];
        if (!item || !item.name) { return; }
        item.value = newValue;
        var css = String(current.custom_css || '');
        var escapedName = item.name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        var re = new RegExp('(' + escapedName + '\\s*:\\s*)([^;{}]+)(;|(?=\\s*\\}))', 'gi');
        current.custom_css = css.replace(re, '$1' + newValue + '$3');
        syncJson(true);
        schedulePreview();
    }

    function applyCustomLinkChange(idx, key, newValue) {
        var current = props();
        var links = Array.isArray(current.custom_links) ? current.custom_links : [];
        var item = links[idx];
        if (!item) { return; }
        item[key] = newValue;
        if (current.custom_html && window.DOMParser) {
            try {
                var doc = new DOMParser().parseFromString('<div id="__tb_dp">' + current.custom_html + '</div>', 'text/html');
                var wrap = doc.getElementById('__tb_dp');
                var nodes = wrap ? wrap.querySelectorAll('a') : [];
                var targetNode = nodes[Number(item.index !== undefined ? item.index : idx)];
                if (targetNode) {
                    if (key === 'href') { targetNode.setAttribute('href', newValue || '#'); }
                    else if (key === 'text') { targetNode.textContent = newValue; }
                    current.custom_html = wrap.innerHTML;
                }
            } catch (e) {}
        }
        syncJson(true);
        schedulePreview();
    }

    function applyCustomTextChange(idx, newValue) {
        var current = props();
        var texts = Array.isArray(current.custom_texts) ? current.custom_texts : [];
        var item = texts[idx];
        if (!item) { return; }
        item.text = newValue;
        if (current.custom_html && window.DOMParser) {
            try {
                var doc = new DOMParser().parseFromString('<div id="__tb_dp">' + current.custom_html + '</div>', 'text/html');
                var wrap = doc.getElementById('__tb_dp');
                var nodes = wrap ? wrap.querySelectorAll('h1, h2, h3, h4, button, p') : [];
                var targetNode = nodes[Number(item.index !== undefined ? item.index : idx)];
                if (targetNode) {
                    targetNode.textContent = newValue;
                    current.custom_html = wrap.innerHTML;
                }
            } catch (e) {}
        }
        syncJson(true);
        schedulePreview();
    }

    function control(key, field, value) {
        var type = field.type || 'text';
        var label = escapeHtml(field.label || key);
        var meta = '<label><span>' + label + '</span><code>' + escapeHtml(key) + '</code></label>';
        var attrs = 'data-prop="' + escapeAttr(key) + '" data-type="' + escapeAttr(type) + '"';
        var unit = field.unit ? ' <span style="font-size:10px;color:#94a3b8;">' + escapeHtml(field.unit) + '</span>' : '';

        if (key === 'nav_links' && Array.isArray(value)) { return navLinksControl(value); }
        if (key === 'mobile_bottom_bar_items' && Array.isArray(value)) { return mobileBottomBarItemsControl(value); }

        if (type === 'toggle' || type === 'boolean') {
            var boolVal = value === true || value === 1 || value === '1' || value === 'true';
            return '<div class="tb-studio-field">' + meta + '<div class="tb-studio-toggle"><input type="checkbox" ' + attrs + (boolVal ? ' checked' : '') + '><span style="font-size:11px;color:#64748b;">' + (boolVal ? 'فعال' : 'غیرفعال') + '</span></div></div>';
        }

        if (type === 'select') {
            var options = field.options && typeof field.options === 'object' ? field.options : {};
            var optionHtml = Object.keys(options).map(function (optionKey) {
                var optionLabel = options[optionKey] && typeof options[optionKey] === 'object' ? (options[optionKey].label || optionKey) : options[optionKey];
                return '<option value="' + escapeAttr(optionKey) + '"' + (String(value === undefined ? (field.default || '') : value) === String(optionKey) ? ' selected' : '') + '>' + escapeHtml(String(optionLabel)) + '</option>';
            }).join('');
            return '<div class="tb-studio-field">' + meta + '<select ' + attrs + '>' + optionHtml + '</select></div>';
        }

        if (type === 'color') {
            var color = String(value === undefined || value === null ? '' : value).trim();
            if (props()._preset_slug === 'header-hdr-shrkty-1') {
                return '<div class="tb-studio-field">' + meta + '<div class="tb-studio-color-row">' + swatchPickerHtml(color, 'data-color-picker="' + escapeAttr(key) + '"') + '<input type="text" dir="ltr" ' + attrs + ' value="' + escapeAttr(color) + '" placeholder="#RRGGBB یا rgba(...)"></div></div>';
            }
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

        if (type === 'array' || type === 'repeater' || type === 'shadow' || type === 'spacing' || type === 'typography' || type === 'blocks') {
            var encoded = '';
            try { encoded = JSON.stringify(value === undefined ? null : value, null, 2); } catch (error) { encoded = ''; }
            return '<div class="tb-studio-field">' + meta + '<textarea ' + attrs + ' data-json-value="1" dir="ltr">' + escapeHtml(encoded) + '</textarea></div>';
        }

        if (type === 'image' || type === 'media') {
            var mediaVal = mediaString(value);
            var previewHtml = mediaVal ? '<img src="' + escapeAttr(mediaVal) + '" alt="" style="width:32px;height:32px;object-fit:contain;border-radius:6px;border:1px solid #e2e8f0;background:#f8fafc;flex-shrink:0;">' : '';
            return '<div class="tb-studio-field">' + meta + '<div style="display:flex;gap:8px;align-items:center;">' + previewHtml + '<input type="text" ' + attrs + ' value="' + escapeAttr(mediaVal) + '" dir="ltr" placeholder="https://... یا /images/..."></div></div>';
        }

        return '<div class="tb-studio-field">' + meta + '<input type="text" ' + attrs + ' value="' + escapeAttr(value === null || value === undefined ? '' : String(value)) + '"></div>';
    }

    function mediaString(value) {
        if (value && typeof value === 'object') {
            var keys = ['url', 'href', 'src', 'path', 'image', 'media_url', 'public_url'];
            for (var i = 0; i < keys.length; i++) {
                var candidate = value[keys[i]];
                if (candidate !== undefined && candidate !== null && String(candidate).trim() !== '') {
                    return String(candidate).trim();
                }
            }
            return '';
        }
        return value === null || value === undefined ? '' : String(value).trim();
    }

    function navLinksControl(links) {
        var rows = links.map(function (link, index) {
            link = link && typeof link === 'object' ? link : {};
            var hasMega = !!(link.has_mega || link.mega_enabled);
            var cols = Array.isArray(link.mega_columns) ? link.mega_columns : [];
            var megaHtml = '';
            if (hasMega) {
                var colsHtml = cols.map(function (col, colIndex) {
                    col = col && typeof col === 'object' ? col : {};
                    var colItems = Array.isArray(col.items) ? col.items : (Array.isArray(col.links) ? col.links : []);
                    var itemsHtml = colItems.map(function (item, itemIndex) {
                        item = item && typeof item === 'object' ? item : {};
                        return '<div class="tb-studio-mega-item" data-mega-item="' + index + ':' + colIndex + ':' + itemIndex + '" style="display:grid;grid-template-columns:1fr 1fr 24px;gap:4px;padding:4px;background:#fff;border:1px solid #e5e7eb;border-radius:6px;">' +
                            '<input type="text" data-mega-link-index="' + index + '" data-mega-col-index="' + colIndex + '" data-mega-item-index="' + itemIndex + '" data-mega-item-key="label" value="' + escapeAttr(item.label || item.title || '') + '" placeholder="عنوان لینک">' +
                            '<input type="text" data-mega-link-index="' + index + '" data-mega-col-index="' + colIndex + '" data-mega-item-index="' + itemIndex + '" data-mega-item-key="url" value="' + escapeAttr(item.url || item.href || '#') + '" placeholder="لینک" dir="ltr">' +
                            '<button type="button" data-action="remove-mega-item" data-link-index="' + index + '" data-col-index="' + colIndex + '" data-item-index="' + itemIndex + '" title="حذف لینک" style="padding:2px 4px;">✕</button>' +
                            '<input type="text" data-mega-link-index="' + index + '" data-mega-col-index="' + colIndex + '" data-mega-item-index="' + itemIndex + '" data-mega-item-key="description" value="' + escapeAttr(item.description || '') + '" placeholder="توضیح کوتاه" style="grid-column:span 2;">' +
                            '<input type="text" data-mega-link-index="' + index + '" data-mega-col-index="' + colIndex + '" data-mega-item-index="' + itemIndex + '" data-mega-item-key="icon" value="' + escapeAttr(item.icon || '') + '" placeholder="آیکن" dir="ltr">' +
                        '</div>';
                    }).join('');
                    return '<div class="tb-studio-mega-col" data-mega-col="' + index + ':' + colIndex + '" style="padding:6px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;display:grid;gap:6px;">' +
                        '<div style="display:grid;grid-template-columns:1fr 24px;gap:6px;align-items:center;">' +
                            '<input type="text" data-mega-col-title="1" data-link-index="' + index + '" data-col-index="' + colIndex + '" value="' + escapeAttr(col.title || '') + '" placeholder="عنوان ستون مگامنو">' +
                            '<button type="button" data-action="remove-mega-col" data-link-index="' + index + '" data-col-index="' + colIndex + '" title="حذف ستون" style="padding:2px 4px;">✕</button>' +
                        '</div>' +
                        itemsHtml +
                        '<button type="button" data-action="add-mega-item" data-link-index="' + index + '" data-col-index="' + colIndex + '" style="font-size:11px;padding:4px 8px;">+ افزودن لینک به ستون</button>' +
                    '</div>';
                }).join('');
                megaHtml = '<div class="tb-studio-mega-editor" data-mega-editor="' + index + '" style="grid-column:1/-1;margin-top:4px;padding:8px;background:#f1f5f9;border-radius:8px;display:grid;gap:6px;">' +
                    '<div style="font-size:11px;font-weight:700;color:#334155;">ستون‌های مگامنو (' + cols.length + ')</div>' +
                    colsHtml +
                    '<button type="button" data-action="add-mega-col" data-link-index="' + index + '" style="font-size:11px;padding:5px 8px;">+ افزودن ستون مگامنو</button>' +
                '</div>';
            }
            return '<div class="tb-studio-repeater-row" data-link-row="' + index + '" style="grid-template-columns: 1fr 1fr 70px auto 28px;">' +
                '<input type="text" data-link-index="' + index + '" data-link-key="label" value="' + escapeAttr(link.label || link.title || '') + '" placeholder="عنوان">' +
                '<input type="text" data-link-index="' + index + '" data-link-key="url" value="' + escapeAttr(link.url || '#') + '" placeholder="لینک" dir="ltr">' +
                '<input type="text" data-link-index="' + index + '" data-link-key="icon" value="' + escapeAttr(link.icon || '') + '" placeholder="آیکن">' +
                '<label style="display:inline-flex;align-items:center;gap:4px;font-size:11px;white-space:nowrap;cursor:pointer;"><input type="checkbox" data-link-mega-toggle="1" data-link-index="' + index + '" ' + (hasMega ? 'checked' : '') + '> مگامنو</label>' +
                '<button type="button" data-action="remove-link" data-link-index="' + index + '" title="حذف آیتم">✕</button>' +
                megaHtml +
            '</div>';
        }).join('');
        return '<div class="tb-studio-field"><label><span>آیتم‌های منو</span><code>nav_links</code></label><div class="tb-studio-repeater" data-repeater="nav_links">' + rows + '<button type="button" data-action="add-link">+ افزودن آیتم منو</button></div></div>';
    }

    function mobileBottomBarItemsControl(items) {
        var rows = items.map(function (item, index) {
            item = item && typeof item === 'object' ? item : {};
            var pageIdSource = item.page_id_source || 'custom';
            var pageIdOptions = pageIdSource === 'site_page' ? 'selected' : '';
            var customOptions = pageIdSource === 'custom' ? 'selected' : '';
            return '<div class="tb-studio-repeater-row" data-mbb-row="' + index + '" style="grid-template-columns: 1fr 1fr 1fr 80px 28px;">' +
                '<input type="text" data-mbb-index="' + index + '" data-mbb-key="label" value="' + escapeAttr(item.label || '') + '" placeholder="برچسب">' +
                '<input type="text" data-mbb-index="' + index + '" data-mbb-key="url" value="' + escapeAttr(item.url || '#') + '" placeholder="لینک" dir="ltr">' +
                '<select data-mbb-index="' + index + '" data-mbb-key="page_id_source" class="tb-studio-select" style="font-size:11px;">' +
                    '<option value="custom" ' + customOptions + '>لینک سفارشی</option>' +
                    '<option value="site_page" ' + pageIdOptions + '>صفحه از سایت</option>' +
                '</select>' +
                '<input type="text" data-mbb-index="' + index + '" data-mbb-key="icon" value="' + escapeAttr(item.icon || '') + '" placeholder="آیکن" style="font-size:11px;">' +
                '<button type="button" data-action="remove-mbb-item" data-mbb-index="' + index + '" title="حذف آیتم" style="font-size:11px;">✕</button>' +
            '</div>';
        }).join('');
        return '<div class="tb-studio-field"><label><span>آیتم‌های نوار پایین موبایل</span><code>mobile_bottom_bar_items</code></label><div class="tb-studio-repeater" data-repeater="mobile_bottom_bar_items">' + rows + '<button type="button" data-action="add-mbb-item">+ افزودن آیتم</button></div></div>';
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function escapeAttr(value) { return escapeHtml(value); }

    function syncJson(force) {
        if (jsonFocused && !force) { return; }
        try { el.json.value = JSON.stringify(state.blocks, null, 2); } catch (error) { el.json.value = ''; }
    }

    function translateJsonSyntaxMessage(message) {
        var msg = String(message || '');
        if (/Unexpected end of JSON input|end of data/i.test(msg)) { return 'ساختار JSON ناتمام است (احتمالاً آکولاد `}` یا براکت `]` بسته نشده است).'; }
        if (/Unexpected token/i.test(msg)) { return 'کاراکتر یا توکن غیرمنتظره در JSON وجود دارد (' + msg + ').'; }
        if (/Expected property name|double-quoted property name/i.test(msg)) { return 'نام کلید در JSON باید داخل گیومه دوتایی `"` باشد و کامای اضافی انتهایی نداشته باشد.'; }
        if (/Expected ',' or '}'|Expected ',' or ']'/i.test(msg)) { return 'احتمالاً کاما `,` یا آکولاد/براکت بسته جا افتاده است (' + msg + ').'; }
        if (/Unterminated string/i.test(msg)) { return 'رشته متنی در JSON با گیومه `"` بسته نشده است.'; }
        return msg;
    }

    function showJsonError(error, source) {
        var message = String(error && error.message ? error.message : error);
        var line = 0, column = 0;
        var lineColMatch = message.match(/line\s+(\d+)\s+column\s+(\d+)/i);
        if (lineColMatch) {
            line = Number(lineColMatch[1]);
            column = Number(lineColMatch[2]);
        } else {
            var posMatch = message.match(/position\s+(\d+)/i);
            if (posMatch && typeof source === 'string') {
                var position = Math.min(Number(posMatch[1]), source.length);
                var before = source.slice(0, position).split('\n');
                line = before.length;
                column = before[before.length - 1].length + 1;
            }
        }
        var prefix = line ? ('خط ' + line + '، ستون ' + column + ' — ') : 'خطای نحوی JSON — ';
        el.jsonError.textContent = prefix + translateJsonSyntaxMessage(message);
    }

    function inferKindFromBareProps(raw) {
        if (!raw || typeof raw !== 'object') { return state.kind || 'header'; }
        if ('nav_links' in raw || 'header_skin' in raw || 'sticky' in raw || 'topbar_enable' in raw || 'cta_text' in raw || 'logo_text' in raw) {
            if ('columns' in raw || 'copyright' in raw || 'layout_columns' in raw) { return 'footer'; }
            return 'header';
        }
        if ('columns' in raw || 'copyright' in raw || 'layout_columns' in raw || 'show_newsletter' in raw) { return 'footer'; }
        if ('padding' in raw && 'container' in raw && 'blocks' in raw) { return 'section'; }
        return state.kind || 'header';
    }

    /**
     * Parses JSON from the live JSON editor supporting all 3 shapes:
     *  1. { "type": "nav_header", "title": "...", "props": { ... } } (or { "blocks": [...] })
     *  2. [ { "type": "nav_header", "props": { ... } } ]
     *  3. { "header_skin": "...", "logo_text": "...", ... }
     */
    function applyJsonEditor(options) {
        options = options || {};
        clearTimeout(jsonTimer);
        clearTimeout(previewTimer);

        var source = el.json.value;
        var parsed;
        try {
            parsed = JSON.parse(source);
        } catch (error) {
            showJsonError(error, source);
            setStatus('خطای نحوی در JSON', true);
            return false;
        }

        if (!parsed || typeof parsed !== 'object') {
            el.jsonError.textContent = 'خطای ساختاری JSON — ریشه JSON باید یک آبجکت `{...}` یا آرایه‌ای `[...]` باشد.';
            return false;
        }

        var nextKind = state.kind;
        var nextTitle = null;
        var nextBlocks = [];

        if (Array.isArray(parsed)) {
            if (!parsed.length) {
                el.jsonError.textContent = 'آرایه بلوک‌ها خالی است؛ حداقل یک بلوک وارد کنید.';
                return false;
            }
            var first = parsed[0] && typeof parsed[0] === 'object' ? parsed[0] : {};
            if (typeof first.title === 'string' && first.title.trim() !== '') { nextTitle = first.title.trim(); }
            if (first.type && KIND_BY_TYPE[String(first.type).toLowerCase()]) {
                nextKind = KIND_BY_TYPE[String(first.type).toLowerCase()];
            }
            nextBlocks = normalizeStudioBlocks(parsed, nextKind);
        } else if (Array.isArray(parsed.blocks)) {
            if (typeof parsed.title === 'string' && parsed.title.trim() !== '') { nextTitle = parsed.title.trim(); }
            var firstBlk = parsed.blocks[0] && typeof parsed.blocks[0] === 'object' ? parsed.blocks[0] : {};
            if (firstBlk.type && KIND_BY_TYPE[String(firstBlk.type).toLowerCase()]) {
                nextKind = KIND_BY_TYPE[String(firstBlk.type).toLowerCase()];
            }
            nextBlocks = normalizeStudioBlocks(parsed.blocks, nextKind);
        } else if (typeof parsed.type === 'string' && parsed.props && typeof parsed.props === 'object') {
            if (typeof parsed.title === 'string' && parsed.title.trim() !== '') { nextTitle = parsed.title.trim(); }
            if (KIND_BY_TYPE[String(parsed.type).toLowerCase()]) {
                nextKind = KIND_BY_TYPE[String(parsed.type).toLowerCase()];
            }
            nextBlocks = normalizeStudioBlocks([parsed], nextKind);
        } else {
            // Direct props object: { "header_skin": "...", "logo_text": "...", ... }
            if (typeof parsed.title === 'string' && parsed.title.trim() !== '') { nextTitle = parsed.title.trim(); }
            var propsBag = clone(parsed);
            var explicitType = typeof propsBag.type === 'string' ? propsBag.type.toLowerCase() : '';
            delete propsBag.title;
            delete propsBag.type;
            delete propsBag.id;
            delete propsBag.block_type;
            nextKind = (explicitType && KIND_BY_TYPE[explicitType]) ? KIND_BY_TYPE[explicitType] : inferKindFromBareProps(propsBag);
            nextBlocks = normalizeStudioBlocks([{ id: 'studio_json', type: typeFor(nextKind), props: propsBag }], nextKind);
        }

        state.kind = nextKind;
        if (nextTitle !== null) {
            state.title = nextTitle;
            el.title.textContent = nextTitle;
        }
        state.blocks = nextBlocks;
        state.props = state.blocks[0].props;
        el.jsonError.textContent = '';

        syncCodeInputsMeta();
        renderVisual();

        if (options.immediate) {
            requestPreview();
        } else {
            schedulePreview();
        }
        return true;
    }

    function updateProp(key, value, type, element) {
        var current = props();
        if (type === 'array' || type === 'repeater' || type === 'shadow' || type === 'spacing' || type === 'typography' || type === 'blocks') {
            try { value = JSON.parse(value); }
            catch (error) {
                element.style.borderColor = '#dc2626';
                setMessage('JSON این فیلد نامعتبر است: ' + error.message, true);
                return;
            }
            element.style.borderColor = '';
        }
        current[key] = value;
        applyCorpHeader1PropSync(key, value);
        state.blocks[0].props = current;
        state.props = current;
        syncJson();
        if (type === 'toggle' || type === 'boolean' || type === 'select') {
            renderVisual();
        }
        schedulePreview();
    }

    function schedulePreview() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(requestPreview, 250);
    }

    function requestPreview() {
        clearTimeout(previewTimer);
        var body = {
            kind: state.kind,
            blocks: state.blocks,
            preview_html: state.previewHtml,
            theme: state.theme,
            viewport: state.viewport
        };
        setLoading(true);
        setStatus('در حال به‌روزرسانی پیش‌نمایش…');
        return fetch(ROUTES.preview, {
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
            setLoading(false);
            return data;
        }).catch(function (error) {
            var msg = error.message || 'پیش‌نمایش ساخته نشد.';
            setStatus(msg, true);
            setMessage(msg, true);
            if (state.tab === 'json' && el.jsonError && !el.jsonError.textContent) {
                el.jsonError.textContent = msg;
            }
            setLoading(false);
        });
    }

    function convertAndApply() {
        if (el.codeError) { el.codeError.textContent = ''; }
        if (el.codeFeedback) { el.codeFeedback.textContent = ''; }

        var chosenKind = el.codeKind ? el.codeKind.value : state.kind;
        var chosenTitle = el.codeTitle ? el.codeTitle.value.trim() : '';
        var importTarget = el.codeImportTarget ? el.codeImportTarget.value : 'both';
        var mbbPayload = el.codeMbbPayload ? el.codeMbbPayload.value : '';
        var payloadObj = {
            kind: chosenKind,
            title: chosenTitle,
            import_target: importTarget,
            mbb_payload: mbbPayload,
            full_fidelity: el.codeFullFidelity ? !!el.codeFullFidelity.checked : false
        };

        if (state.codeMode === 'split') {
            payloadObj.html = el.codeHtml ? el.codeHtml.value : '';
            payloadObj.css = el.codeCss ? el.codeCss.value : '';
            payloadObj.js = el.codeJs ? el.codeJs.value : '';
        } else {
            payloadObj.payload = el.codeUnified ? el.codeUnified.value : '';
        }

        setLoading(true);
        setStatus('در حال تبدیل کد و ساخت پیش‌نمایش زنده…');

        return fetch(ROUTES.convert, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payloadObj)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok || !data.ok) {
                    var msg = data.message || 'تبدیل کد انجام نشد.';
                    if (data.errors) {
                        var keys = Object.keys(data.errors);
                        if (keys.length && Array.isArray(data.errors[keys[0]]) && data.errors[keys[0]].length) {
                            msg = data.errors[keys[0]][0];
                        }
                    }
                    throw new Error(msg);
                }
                return data;
            });
        }).then(function (data) {
            state.kind = data.kind || chosenKind;
            if (chosenTitle) {
                state.title = chosenTitle;
            } else if (data.suggested_title) {
                state.title = data.suggested_title;
            }
            el.title.textContent = state.title || 'استودیوی زندهٔ دارایی';

            var convertedBlocks = normalizeStudioBlocks(data.blocks, state.kind);
            if (state.kind === 'header' && (importTarget === 'top_header' || importTarget === 'mobile_bottom_bar') && state.blocks[0]) {
                var currentProps = clone(props());
                var incomingProps = convertedBlocks[0] && convertedBlocks[0].props ? convertedBlocks[0].props : {};
                Object.keys(incomingProps).forEach(function (k) {
                    var isMbbKey = k.indexOf('mobile_bottom_bar_') === 0;
                    if (importTarget === 'top_header' && !isMbbKey) {
                        currentProps[k] = incomingProps[k];
                    } else if (importTarget === 'mobile_bottom_bar' && isMbbKey) {
                        currentProps[k] = incomingProps[k];
                    }
                });
                state.blocks[0].props = currentProps;
                state.props = currentProps;
            } else {
                state.blocks = convertedBlocks;
                state.props = state.blocks[0].props;
            }

            if (importTarget === 'mobile_bottom_bar' && state.viewport !== 'mobile') {
                applyViewport('mobile');
            }

            el.jsonError.textContent = '';
            el.json.value = JSON.stringify(state.blocks, null, 2);
            syncCodeInputsMeta();
            renderVisual();

            var warnings = Array.isArray(data.warnings) ? data.warnings : [];
            var partStatus = data.part_status || {};
            var statusParts = [];
            if (partStatus.top_header) {
                statusParts.push('منوی بالا: ' + (partStatus.top_header === 'imported' ? 'استایل واردشده' : 'استایل پایه'));
            }
            if (partStatus.mobile_bottom_bar) {
                statusParts.push('منوی پایین موبایل: ' + (partStatus.mobile_bottom_bar === 'imported' ? 'استایل واردشده' : 'استایل پایه'));
            }
            var summary = 'تبدیل انجام شد (' + (data.source || 'canvas') + ').';
            if (statusParts.length) { summary += ' [' + statusParts.join(' | ') + ']'; }
            if (warnings.length) { summary += ' ' + warnings.join(' | '); }
            if (el.codeFeedback) { el.codeFeedback.textContent = summary; }

            return requestPreview();
        }).catch(function (error) {
            var msg = error.message || 'تبدیل کد انجام نشد.';
            if (el.codeError) { el.codeError.textContent = msg; }
            setStatus(msg, true);
            setLoading(false);
        });
    }

    function populateStyleSelect() {
        if (!el.studioStyleSelect || !HEADER_STYLE_CATALOG) { return; }
        var html = [];
        Object.keys(HEADER_STYLE_CATALOG).forEach(function (key) {
            var item = HEADER_STYLE_CATALOG[key];
            if (!item || item.deprecated || item.selectable === false || item.kind === 'template') { return; }
            html.push('<option value="' + escapeHtml(key) + '">' + escapeHtml(item.title || key) + '</option>');
        });
        el.studioStyleSelect.innerHTML = html.join('');
    }
    populateStyleSelect();

    function applyStyleToTarget(styleKey, target) {
        if (state.kind !== 'header') {
            setMessage('اعمال مجزای استایل منوی بالا / پایین موبایل فقط برای خانواده هدر است.', true);
            return;
        }
        var styleInfo = HEADER_STYLE_CATALOG && HEADER_STYLE_CATALOG[styleKey] ? HEADER_STYLE_CATALOG[styleKey] : null;
        var targetDefaults = STYLE_DEFAULTS[target] && STYLE_DEFAULTS[target][styleKey] ? STYLE_DEFAULTS[target][styleKey] : null;
        if (!styleInfo || !targetDefaults || styleInfo.deprecated || styleInfo.selectable === false || styleInfo.kind === 'template') {
            setMessage('این استایل برای سایت/هدرمجاز نیست یا در دسترس نیست.', true);
            return;
        }
        var current = clone(props());
        if (target === 'top_header') {
            var patch = clone(targetDefaults);
            Object.keys(patch).forEach(function (k) {
                current[k] = clone(patch[k]);
            });
            current.header_skin = styleInfo.render_skin || styleKey || 'default';
            if (styleInfo.kind === 'style_pack' || styleKey === 'header-salimi-mega') { current.header_skin = styleKey; }
            if (styleInfo.preset_slug || styleInfo.asset_slug) { current._preset_slug = styleInfo.preset_slug || styleInfo.asset_slug; }
            if (Array.isArray(current.custom_css_vars) && typeof current.custom_css === 'string') {
                current.custom_css_vars.forEach(function (v) {
                    if (!v || !v.name || v.value === undefined) return;
                    var esc = String(v.name).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                    current.custom_css = current.custom_css.replace(new RegExp('(' + esc + '\\s*:\\s*)([^;{}]+)(;)', 'gi'), '$1' + v.value + '$3');
                });
            }
            setMessage('استایل انتخابی روی منوی بالا اعمال شد.', false);
        } else if (target === 'mobile_bottom_bar') {
            var mbbPatch = clone(targetDefaults);
            if (styleKey === 'glass_nimbus') {
                mbbPatch.mobile_bottom_bar_bg = 'rgba(255, 255, 255, 0.72)';
                mbbPatch.mobile_bottom_bar_blur = 16;
                mbbPatch.mobile_bottom_bar_active_color = '#e20c35';
            } else if (styleKey === 'modern') {
                mbbPatch.mobile_bottom_bar_bg = '#0f172a';
                mbbPatch.mobile_bottom_bar_text_color = '#cbd5e1';
                mbbPatch.mobile_bottom_bar_active_color = '#38bdf8';
            } else if (styleKey === 'curved') {
                mbbPatch.mobile_bottom_bar_bg = '#ffffff';
                mbbPatch.mobile_bottom_bar_active_color = '#4f46e5';
            }
            Object.keys(mbbPatch).forEach(function (k) {
                current[k] = clone(mbbPatch[k]);
            });
            current.mobile_bottom_bar_enable = true;
            if (!Array.isArray(current.mobile_bottom_bar_items) || !current.mobile_bottom_bar_items.length) {
                current.mobile_bottom_bar_items = clone(BASE_STYLES.mbb_items || []);
            }
            if (state.viewport !== 'mobile') { applyViewport('mobile'); }
            setMessage('استایل انتخابی روی منوی پایین موبایل اعمال شد.', false);
        } else {
            setMessage('هدف اعمال استایل نامعتبر است.', true);
            return;
        }
        state.blocks[0].props = current;
        state.props = current;
        syncJson(true);
        renderVisual();
        requestPreview();
    }

    function resetTargetToBase(target) {
        if (state.kind !== 'header') { return; }
        var current = clone(props());
        var baseMap = BASE_STYLES[target] || {};
        Object.keys(baseMap).forEach(function (k) {
            if (target === 'top_header' && (k === 'logo_text' || k === 'nav_links' || k === 'cta_text' || k === 'cta_url' || k === 'social_links')) {
                return;
            }
            current[k] = clone(baseMap[k]);
        });
        if (target === 'top_header') {
            current.header_skin = 'default';
            current.custom_css = '';
            setMessage('منوی بالا به استایل پایه (Base Style) بازنشانی شد.', false);
        } else {
            current.mobile_bottom_bar_enable = true;
            if (!Array.isArray(current.mobile_bottom_bar_items) || !current.mobile_bottom_bar_items.length) {
                current.mobile_bottom_bar_items = clone(BASE_STYLES.mbb_items || []);
            }
            setMessage('منوی پایین موبایل به استایل پایه (Base Style) بازنشانی شد.', false);
        }
        state.blocks[0].props = current;
        state.props = current;
        syncJson(true);
        renderVisual();
        requestPreview();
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
        el.frame.style.height = Math.max(460, (el.stage.clientHeight - 28) / scale) + 'px';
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
        if (['button', 'icon', 'motion'].indexOf(state.kind) !== -1) {
            setMessage('ذخیره از استودیو برای هدر، فوتر و سکشن فعال است؛ برای این خانواده از فرم ویرایش همین صفحه استفاده کنید.', true);
            return;
        }
        var sites = apply ? state.selectedSites.map(Number) : [];
        var effectiveTitle = (el.codeTitle && el.codeTitle.value.trim()) ? el.codeTitle.value.trim() : state.title;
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
                id: state.id || 0,
                title: effectiveTitle,
                blocks: state.blocks,
                apply_site_ids: sites
            })
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok || !data.ok) { throw new Error(data.message || 'ذخیره ناموفق بود.'); }
                return data;
            });
        }).then(function (data) {
            state.id = data.id || state.id;
            state.slug = data.slug || state.slug;
            state.version = data.version;
            state.blocks = normalizeStudioBlocks(data.blocks || state.blocks, state.kind);
            state.props = state.blocks[0].props;
            state.savedJson = JSON.stringify(state.blocks);
            el.version.textContent = 'v' + state.version;
            setMessage(data.message || 'ذخیره شد.', false);
            renderVisual();
            syncJson(true);
            requestPreview();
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
        if (target.hasAttribute('data-code-mode')) { setCodeMode(target.getAttribute('data-code-mode')); return; }
        if (target.hasAttribute('data-vp') && target.closest('[data-viewports]')) { applyViewport(target.getAttribute('data-vp')); postToFrame({ action: 'scroll-top' }); return; }

        var action = target.getAttribute('data-action');
        if (action === 'theme') {
            state.theme = state.theme === 'dark' ? 'light' : 'dark';
            target.textContent = state.theme === 'dark' ? 'حالت روشن' : 'حالت تاریک';
            postToFrame({ action: 'theme', value: state.theme });
            return;
        }
        if (action === 'scroll-test') { postToFrame({ action: 'scroll-test' }); return; }
        if (action === 'reset-position') { resetWindowPosition(); return; }
        if (action === 'fullscreen') {
            var isFull = dialog.classList.toggle('is-fullscreen');
            if (!isFull) { resetWindowPosition(); }
            target.textContent = isFull ? 'بازگردانی اندازه' : 'تمام‌صفحه';
            applyViewport(state.viewport);
            return;
        }
        if (action === 'save') { save(false); return; }
        if (action === 'apply') { save(true); return; }
        if (action === 'format') {
            try { el.json.value = JSON.stringify(JSON.parse(el.json.value), null, 2); el.jsonError.textContent = ''; }
            catch (error) { showJsonError(error, el.json.value); }
            return;
        }
        if (action === 'apply-json') { applyJsonEditor({ immediate: true }); return; }
        if (action === 'convert-and-apply') { convertAndApply(); return; }
        if (action === 'apply-style-top') { applyStyleToTarget(el.studioStyleSelect ? el.studioStyleSelect.value : 'default', 'top_header'); return; }
        if (action === 'apply-style-mbb') { applyStyleToTarget(el.studioStyleSelect ? el.studioStyleSelect.value : 'default', 'mobile_bottom_bar'); return; }
        if (action === 'reset-base-top') { resetTargetToBase('top_header'); return; }
        if (action === 'reset-base-mbb') { resetTargetToBase('mobile_bottom_bar'); return; }
        if (action === 'clear-code') {
            if (el.codeUnified) { el.codeUnified.value = ''; }
            if (el.codeHtml) { el.codeHtml.value = ''; }
            if (el.codeCss) { el.codeCss.value = ''; }
            if (el.codeJs) { el.codeJs.value = ''; }
            if (el.codeMbbPayload) { el.codeMbbPayload.value = ''; }
            if (el.codeError) { el.codeError.textContent = ''; }
            if (el.codeFeedback) { el.codeFeedback.textContent = ''; }
            return;
        }
        if (action === 'add-link') {
            var links = props().nav_links;
            if (!Array.isArray(links)) { links = []; }
            links.push({ label: 'آیتم جدید', url: '#', icon: '', has_mega: false, mega_enabled: false, mega_columns: [] });
            props().nav_links = links;
            renderVisual(); syncJson(true); schedulePreview();
            return;
        }
        if (action === 'remove-link') {
            var index = Number(target.getAttribute('data-link-index'));
            var list = props().nav_links;
            if (Array.isArray(list) && index >= 0) { list.splice(index, 1); }
            props().nav_links = list;
            renderVisual(); syncJson(true); schedulePreview();
            return;
        }
        if (action === 'add-mega-col') {
            var linkIdx = Number(target.getAttribute('data-link-index'));
            var navList = props().nav_links;
            if (Array.isArray(navList) && navList[linkIdx]) {
                if (!Array.isArray(navList[linkIdx].mega_columns)) { navList[linkIdx].mega_columns = []; }
                navList[linkIdx].has_mega = true;
                navList[linkIdx].mega_enabled = true;
                navList[linkIdx].mega_columns.push({ title: 'ستون جدید', items: [{ label: 'لینک جدید', url: '#', description: '', icon: 'file-text' }] });
                renderVisual(); syncJson(true); schedulePreview();
            }
            return;
        }
        if (action === 'remove-mega-col') {
            var linkIdx = Number(target.getAttribute('data-link-index'));
            var colIdx = Number(target.getAttribute('data-col-index'));
            var navList = props().nav_links;
            if (Array.isArray(navList) && navList[linkIdx] && Array.isArray(navList[linkIdx].mega_columns) && colIdx >= 0) {
                navList[linkIdx].mega_columns.splice(colIdx, 1);
                renderVisual(); syncJson(true); schedulePreview();
            }
            return;
        }
        if (action === 'add-mega-item') {
            var linkIdx = Number(target.getAttribute('data-link-index'));
            var colIdx = Number(target.getAttribute('data-col-index'));
            var navList = props().nav_links;
            if (Array.isArray(navList) && navList[linkIdx] && Array.isArray(navList[linkIdx].mega_columns) && navList[linkIdx].mega_columns[colIdx]) {
                var col = navList[linkIdx].mega_columns[colIdx];
                var itemsKey = Array.isArray(col.links) && !Array.isArray(col.items) ? 'links' : 'items';
                if (!Array.isArray(col[itemsKey])) { col[itemsKey] = []; }
                col[itemsKey].push({ label: 'لینک جدید', url: '#', description: '', icon: 'file-text' });
                renderVisual(); syncJson(true); schedulePreview();
            }
            return;
        }
        if (action === 'remove-mega-item') {
            var linkIdx = Number(target.getAttribute('data-link-index'));
            var colIdx = Number(target.getAttribute('data-col-index'));
            var itemIdx = Number(target.getAttribute('data-item-index'));
            var navList = props().nav_links;
            if (Array.isArray(navList) && navList[linkIdx] && Array.isArray(navList[linkIdx].mega_columns) && navList[linkIdx].mega_columns[colIdx]) {
                var col = navList[linkIdx].mega_columns[colIdx];
                var arr = Array.isArray(col.items) ? col.items : (Array.isArray(col.links) ? col.links : null);
                if (arr && itemIdx >= 0) {
                    arr.splice(itemIdx, 1);
                    renderVisual(); syncJson(true); schedulePreview();
                }
            }
            return;
        }
        if (action === 'add-mbb-item') {
            var items = props().mobile_bottom_bar_items;
            if (!Array.isArray(items)) { items = []; }
            items.push({ label: 'آیتم جدید', url: '#', icon: '', page_id_source: 'custom', page_id: '' });
            props().mobile_bottom_bar_items = items;
            renderVisual(); syncJson(true); schedulePreview();
            return;
        }
        if (action === 'remove-mbb-item') {
            var index = Number(target.getAttribute('data-mbb-index'));
            var list = props().mobile_bottom_bar_items;
            if (Array.isArray(list) && index >= 0) { list.splice(index, 1); }
            props().mobile_bottom_bar_items = list;
            renderVisual(); syncJson(true); schedulePreview();
            return;
        }
    });

    el.fields.addEventListener('input', function (event) {
        var input = event.target;
        if (input.hasAttribute('data-cf-var-idx')) {
            applyCustomCssVarChange(Number(input.getAttribute('data-cf-var-idx')), input.value);
            return;
        }
        if (input.hasAttribute('data-cf-link-idx')) {
            applyCustomLinkChange(Number(input.getAttribute('data-cf-link-idx')), input.getAttribute('data-cf-link-key'), input.value);
            return;
        }
        if (input.hasAttribute('data-cf-text-idx')) {
            applyCustomTextChange(Number(input.getAttribute('data-cf-text-idx')), input.value);
            return;
        }
        if (input.hasAttribute('data-link-mega-toggle')) {
            var toggleIdx = Number(input.getAttribute('data-link-index'));
            var navList = props().nav_links;
            if (Array.isArray(navList) && navList[toggleIdx]) {
                var checked = !!input.checked;
                navList[toggleIdx].has_mega = checked;
                navList[toggleIdx].mega_enabled = checked;
                if (checked && !Array.isArray(navList[toggleIdx].mega_columns)) {
                    navList[toggleIdx].mega_columns = [];
                }
                renderVisual(); syncJson(true); schedulePreview();
            }
            return;
        }
        if (input.hasAttribute('data-mega-col-title')) {
            var linkIdx = Number(input.getAttribute('data-link-index'));
            var colIdx = Number(input.getAttribute('data-col-index'));
            var navList = props().nav_links;
            if (Array.isArray(navList) && navList[linkIdx] && Array.isArray(navList[linkIdx].mega_columns) && navList[linkIdx].mega_columns[colIdx]) {
                navList[linkIdx].mega_columns[colIdx].title = input.value;
                syncJson(true); schedulePreview();
            }
            return;
        }
        if (input.hasAttribute('data-mega-item-key')) {
            var linkIdx = Number(input.getAttribute('data-mega-link-index'));
            var colIdx = Number(input.getAttribute('data-mega-col-index'));
            var itemIdx = Number(input.getAttribute('data-mega-item-index'));
            var itemKey = input.getAttribute('data-mega-item-key');
            var navList = props().nav_links;
            if (Array.isArray(navList) && navList[linkIdx] && Array.isArray(navList[linkIdx].mega_columns) && navList[linkIdx].mega_columns[colIdx]) {
                var col = navList[linkIdx].mega_columns[colIdx];
                var arr = Array.isArray(col.items) ? col.items : (Array.isArray(col.links) ? col.links : null);
                if (arr && arr[itemIdx]) {
                    arr[itemIdx][itemKey] = input.value;
                    syncJson(true); schedulePreview();
                }
            }
            return;
        }
        if (input.hasAttribute('data-link-index')) {
            var index = Number(input.getAttribute('data-link-index'));
            var key = input.getAttribute('data-link-key');
            var list = props().nav_links;
            if (Array.isArray(list) && list[index]) { list[index][key] = input.value; }
            syncJson(true); schedulePreview();
            return;
        }
        if (input.hasAttribute('data-mbb-index')) {
            var index = Number(input.getAttribute('data-mbb-index'));
            var key = input.getAttribute('data-mbb-key');
            var list = props().mobile_bottom_bar_items;
            if (Array.isArray(list) && list[index]) { list[index][key] = input.value; }
            syncJson(true); schedulePreview();
            return;
        }
        var key = input.getAttribute('data-prop');
        if (!key) { return; }
        var type = input.getAttribute('data-type') || 'text';
        var value = input.type === 'checkbox' ? input.checked : ((type === 'number' || type === 'range') && input.value !== '' ? Number(input.value) : input.value);
        updateProp(key, value, type, input);
    });

    el.fields.addEventListener('change', function (event) {
        var target = event.target;
        if (target.hasAttribute('data-cf-var-picker')) {
            var cfIdx = Number(target.getAttribute('data-cf-var-picker'));
            var cfInput = el.fields.querySelector('[data-cf-var-idx="' + cfIdx + '"]');
            if (cfInput) { cfInput.value = target.value; }
            var cfSwatch = target.parentElement && target.parentElement.querySelector('span');
            if (cfSwatch) { cfSwatch.style.background = target.value; }
            applyCustomCssVarChange(cfIdx, target.value);
            return;
        }
        if (target.hasAttribute('data-color-picker')) {
            var key = target.getAttribute('data-color-picker');
            props()[key] = target.value;
            applyCorpHeader1PropSync(key, target.value);
            var text = el.fields.querySelector('[data-prop="' + key + '"]');
            if (text) { text.value = target.value; }
            var sw = target.parentElement && target.parentElement.querySelector('span');
            if (sw) { sw.style.background = target.value; }
            syncJson(true); schedulePreview();
            return;
        }
        if (target.tagName === 'SELECT' && target.hasAttribute('data-prop')) {
            updateProp(target.getAttribute('data-prop'), target.value, target.getAttribute('data-type') || 'select', target);
        }
        if (target.tagName === 'SELECT' && target.hasAttribute('data-mbb-key')) {
            var index = Number(target.getAttribute('data-mbb-index'));
            var key = target.getAttribute('data-mbb-key');
            var list = props().mobile_bottom_bar_items;
            if (Array.isArray(list) && list[index]) { list[index][key] = target.value; }
            syncJson(true); schedulePreview();
        }
    });

    if (el.codeKind) {
        el.codeKind.addEventListener('change', function () {
            state.kind = el.codeKind.value;
        });
    }
    if (el.codeTitle) {
        el.codeTitle.addEventListener('input', function () {
            state.title = el.codeTitle.value;
            el.title.textContent = state.title || 'استودیوی زندهٔ دارایی';
        });
    }
    if (el.codeFiles) {
        el.codeFiles.addEventListener('change', function (event) {
            var files = Array.prototype.slice.call(event.target.files || []);
            if (!files.length) { return; }
            files.forEach(function (file) {
                var reader = new FileReader();
                reader.onload = function () {
                    var content = String(reader.result || '');
                    var name = (file.name || '').toLowerCase();
                    if (state.codeMode === 'split') {
                        if (name.endsWith('.css')) { el.codeCss.value = (el.codeCss.value ? el.codeCss.value + '\n' : '') + content; }
                        else if (name.endsWith('.js')) { el.codeJs.value = (el.codeJs.value ? el.codeJs.value + '\n' : '') + content; }
                        else { el.codeHtml.value = (el.codeHtml.value ? el.codeHtml.value + '\n' : '') + content; }
                    } else {
                        el.codeUnified.value = (el.codeUnified.value ? el.codeUnified.value + '\n\n' : '') + content;
                    }
                };
                reader.readAsText(file, 'utf-8');
            });
        });
    }

    el.json.addEventListener('focus', function () { jsonFocused = true; });
    el.json.addEventListener('blur', function () { jsonFocused = false; });
    el.json.addEventListener('input', function () {
        clearTimeout(jsonTimer);
        jsonTimer = setTimeout(function () { applyJsonEditor({ immediate: false }); }, 350);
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
        if (!dialog.open) { return; }
        if (dragState.positioned && !dialog.classList.contains('is-fullscreen')) {
            var rect = dialog.getBoundingClientRect();
            var clamped = clampDialogPosition(rect.left, rect.top);
            dialog.style.left = clamped.left + 'px';
            dialog.style.top = clamped.top + 'px';
        }
        applyViewport(state.viewport);
    });

    initDrag();

    window.TBStudio = {
        state: studioState,
        applyJson: function () { return applyJsonEditor({ immediate: true }); },
        convertAndApply: convertAndApply,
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
