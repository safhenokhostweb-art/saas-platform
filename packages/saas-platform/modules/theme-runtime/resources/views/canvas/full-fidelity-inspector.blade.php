{{-- Shared Full-Fidelity Custom Asset Inspector (SaaS & Customer Canvas Editors) --}}
<template x-if="selectedBlock && selectedBlock.props && selectedBlock.props.custom_render_mode === 'full_fidelity'">
    <div class="order-first border-b border-slate-200 bg-emerald-50/40"
        data-testid="tb-full-fidelity-inspector"
        x-effect="
            (() => {
                const p = selectedBlock && selectedBlock.props;
                if (!p || p.custom_render_mode !== 'full_fidelity') return;
                if (!p._preset_slug && typeof p.custom_html === 'string' && p.custom_html.includes('mm-12')) {
                    p._preset_slug = 'header-prism-tv';
                }
                if ((!Array.isArray(p.custom_links) || p.custom_links.length === 0) && typeof p.custom_html === 'string' && p.custom_html.includes('<a') && window.DOMParser) {
                    try {
                        const doc = new DOMParser().parseFromString('<div id=__tb_h>' + p.custom_html + '</div>', 'text/html');
                        const links = [];
                        doc.querySelectorAll('#__tb_h a').forEach((a, i) => {
                            if (links.length >= 40) return;
                            const txt = (a.textContent || '').replace(/\s+/g, ' ').trim();
                            const href = (a.getAttribute('href') || '#').trim();
                            if (txt || href) links.push({ index: i, text: txt, href });
                        });
                        if (links.length) p.custom_links = links;
                    } catch (e) {}
                }
                if ((!Array.isArray(p.custom_texts) || p.custom_texts.length === 0) && typeof p.custom_html === 'string' && window.DOMParser) {
                    try {
                        const doc = new DOMParser().parseFromString('<div id=__tb_t>' + p.custom_html + '</div>', 'text/html');
                        const texts = [];
                        doc.querySelectorAll('#__tb_t h1, #__tb_t h2, #__tb_t h3, #__tb_t h4, #__tb_t button, #__tb_t p').forEach((el, i) => {
                            if (texts.length >= 40) return;
                            const txt = (el.textContent || '').replace(/\s+/g, ' ').trim();
                            if (txt) texts.push({ index: i, tag: el.tagName.toLowerCase(), text: txt });
                        });
                        if (texts.length) p.custom_texts = texts;
                    } catch (e) {}
                }
                if ((!Array.isArray(p.custom_css_vars) || p.custom_css_vars.length === 0) && typeof p.custom_css === 'string' && p.custom_css.includes('--')) {
                    const seen = {};
                    const vars = [];
                    const re = /(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+);/g;
                    let m;
                    while ((m = re.exec(p.custom_css)) !== null) {
                        const name = m[1].trim();
                        const val = m[2].trim();
                        if (!name || !val) continue;
                        const isColor = /^(?:#[0-9a-f]{3,8}|rgba?\(|hsla?\(|oklch\(|color-mix\()/i.test(val);
                        if (!seen[name]) {
                            seen[name] = { name, value: val, is_color: isColor };
                            vars.push(seen[name]);
                        } else if (/^#[0-9a-f]{3,8}$/i.test(val) && !/^#[0-9a-f]{3,8}$/i.test(seen[name].value)) {
                            seen[name].value = val;
                            seen[name].is_color = true;
                        }
                        if (vars.length >= 60) break;
                    }
                    if (vars.length) p.custom_css_vars = vars;
                }
            })()
        ">
        <div x-show="selectedTab === 'content'" class="p-3 space-y-3">
            <div class="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] leading-relaxed">
                <strong>حالت وفاداری ۱۰۰٪ فعال است:</strong> ساختار HTML، SVGها، استایل CSS و کد JS به‌صورت کامل روی ساختار پایه رندر می‌شوند و همه بخش‌ها قابل ویرایش هستند.
            </div>

            {{-- Editable Links --}}
            <template x-if="Array.isArray(selectedBlock.props.custom_links) && selectedBlock.props.custom_links.length > 0">
                <div class="space-y-2">
                    <div class="text-[11px] font-bold text-slate-700" x-text="'لینک‌های دارایی (' + selectedBlock.props.custom_links.length + ')'"></div>
                    <template x-for="(item, idx) in selectedBlock.props.custom_links" :key="'cfl-' + idx">
                        <div class="p-2 rounded-lg border border-slate-200 bg-white space-y-1.5">
                            <div class="text-[10px] font-mono text-slate-400" dir="ltr" x-text="'a[' + (item.index ?? idx) + ']'"></div>
                            <input type="text" x-model="item.text" @input="schedulePropUpdate()" placeholder="متن لینک"
                                class="w-full px-2 py-1 text-xs border border-slate-200 rounded-md focus:border-indigo-400 focus:outline-none">
                            <input type="text" dir="ltr" x-model="item.href" @input="schedulePropUpdate()" placeholder="آدرس (URL)"
                                class="w-full px-2 py-1 text-xs border border-slate-200 rounded-md font-mono focus:border-indigo-400 focus:outline-none">
                        </div>
                    </template>
                </div>
            </template>

            {{-- Editable Texts --}}
            <template x-if="Array.isArray(selectedBlock.props.custom_texts) && selectedBlock.props.custom_texts.length > 0">
                <div class="space-y-2">
                    <div class="text-[11px] font-bold text-slate-700" x-text="'متن‌ها و دکمه‌ها (' + selectedBlock.props.custom_texts.length + ')'"></div>
                    <template x-for="(item, idx) in selectedBlock.props.custom_texts" :key="'cft-' + idx">
                        <div class="p-2 rounded-lg border border-slate-200 bg-white space-y-1">
                            <div class="text-[10px] font-mono text-slate-400 uppercase" dir="ltr" x-text="(item.tag || 'text') + ' #' + (idx + 1)"></div>
                            <input type="text" x-model="item.text" @input="schedulePropUpdate()"
                                class="w-full px-2 py-1 text-xs border border-slate-200 rounded-md focus:border-indigo-400 focus:outline-none">
                        </div>
                    </template>
                </div>
            </template>
        </div>

        <div x-show="selectedTab === 'style'" class="p-3 space-y-2">
            <template x-if="Array.isArray(selectedBlock.props.custom_css_vars) && selectedBlock.props.custom_css_vars.length > 0">
                <div class="space-y-2">
                    <div class="text-[11px] font-bold text-slate-700">متغیرهای CSS دارایی (--*)</div>
                    <template x-for="(item, idx) in selectedBlock.props.custom_css_vars" :key="'cfv-' + idx">
                        <div class="p-2 rounded-lg border border-slate-200 bg-white space-y-1">
                            <div class="text-[10px] font-mono text-slate-500" dir="ltr" x-text="item.name"></div>
                            <div class="flex items-center gap-1.5">
                                <input x-show="item.is_color && /^#[0-9a-f]{3,8}$/i.test((item.value || '').trim())" type="color"
                                    x-model="item.value" @input="schedulePropUpdate()"
                                    class="w-7 h-7 p-0.5 rounded border border-slate-200 cursor-pointer shrink-0">
                                <input type="text" dir="ltr" x-model="item.value" @input="schedulePropUpdate()"
                                    class="w-full px-2 py-1 text-xs border border-slate-200 rounded-md font-mono focus:border-indigo-400 focus:outline-none">
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </div>
</template>
