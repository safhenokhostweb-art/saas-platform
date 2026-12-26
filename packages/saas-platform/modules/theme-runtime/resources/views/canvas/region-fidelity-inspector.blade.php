<template x-if="selectedBlock && selectedBlock.props && selectedBlock.props.custom_render_mode === 'full_fidelity'">
    <div class="bg-white"
        data-testid="tb-full-fidelity-inspector"
        data-inspector-group="colors"
        data-inspector-field="custom_css_vars"
        x-data="{
            previewScope() {
                try {
                    const frame = document.querySelector('iframe[data-tb-canvas-preview], iframe#tb-canvas-preview, iframe#tb-preview-frame, iframe[name=&quot;tb-preview&quot;]');
                    const doc = frame && frame.contentDocument;
                    return (doc && doc.documentElement) ? doc.documentElement : null;
                } catch (e) {
                    return null;
                }
            },
            pickerHex(value) {
                try {
                    return window.CanvasColor
                        ? window.CanvasColor.resolveToHex(value, '#000000', this.previewScope())
                        : '#000000';
                } catch (e) {
                    return '#000000';
                }
            },
            previewColor(value) {
                const v = String(value || '').trim();
                if (/^var\(/i.test(v)) return this.pickerHex(v);
                return v || 'transparent';
            },
            applyPick(item, hex) {
                try {
                    item.value = window.CanvasColor
                        ? window.CanvasColor.replaceColorInExpression(item.value, hex)
                        : hex;
                } catch (e) {
                    item.value = hex;
                }
                this.syncCssVar(item);
                schedulePropUpdate();
            },
            applyVarValue(item, val) {
                item.value = val;
                this.syncCssVar(item);
                schedulePropUpdate();
            },
            syncCssVar(item) {
                const p = selectedBlock && selectedBlock.props;
                if (!p || typeof p.custom_css !== 'string' || !item || !item.name) return;
                const escaped = item.name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                const re = new RegExp('(' + escaped + '\\s*:\\s*)([^;{}]+)(;)', 'gi');
                p.custom_css = p.custom_css.replace(re, '$1' + item.value + '$3');
            },
            colorVars() {
                const list = (selectedBlock && selectedBlock.props && selectedBlock.props.custom_css_vars) || [];
                return Array.isArray(list) ? list.filter((v) => v && v.is_color) : [];
            },
            otherVars() {
                const list = (selectedBlock && selectedBlock.props && selectedBlock.props.custom_css_vars) || [];
                return Array.isArray(list) ? list.filter((v) => v && !v.is_color) : [];
            },
            linkItems() {
                const list = (selectedBlock && selectedBlock.props && selectedBlock.props.custom_links) || [];
                return Array.isArray(list) ? list : [];
            },
            textItems() {
                const list = (selectedBlock && selectedBlock.props && selectedBlock.props.custom_texts) || [];
                return Array.isArray(list) ? list : [];
            }
        }"
        x-effect="
            (() => {
                const p = selectedBlock && selectedBlock.props;
                if (!p || p.custom_render_mode !== 'full_fidelity') return;

                const isColor = (val) => {
                    try {
                        return window.CanvasColor
                            ? window.CanvasColor.isCssColor(val)
                            : /^(?:#[0-9a-f]{3,8}|rgba?\(|hsla?\(|hwb\(|oklch\(|oklab\(|lab\(|lch\(|color-mix\(|var\()/i.test(String(val || '').trim());
                    } catch (e) {
                        return false;
                    }
                };

                if ((!Array.isArray(p.custom_css_vars) || p.custom_css_vars.length === 0) && typeof p.custom_css === 'string' && p.custom_css.includes('--')) {
                    const seen = {};
                    const vars = [];
                    const re = /(--[A-Za-z0-9_-]+)\s*:\s*([^;{}]+);/g;
                    let m;
                    while ((m = re.exec(p.custom_css)) !== null) {
                        const name = m[1].trim();
                        const val = m[2].trim();
                        if (!name || !val) continue;
                        const colour = isColor(val);
                        if (!seen[name]) {
                            seen[name] = { name, value: val, is_color: colour };
                            vars.push(seen[name]);
                        } else {
                            seen[name].value = val;
                            if (colour) seen[name].is_color = true;
                        }
                        if (vars.length >= 120) break;
                    }
                    if (vars.length) p.custom_css_vars = vars;
                } else if (Array.isArray(p.custom_css_vars)) {
                    p.custom_css_vars.forEach((v) => {
                        if (!v || typeof v !== 'object') return;
                        try { if (v.is_color !== true && isColor(v.value)) v.is_color = true; } catch (e) { /* ignore */ }
                    });
                }
            })()
        ">
        <div x-show="selectedTab === 'content' && (linkItems().length > 0 || textItems().length > 0)" class="border-b border-slate-100">
            <details x-show="linkItems().length > 0" class="border-b border-slate-100">
                <summary class="px-3 py-2.5 text-[11px] font-bold text-slate-700 cursor-pointer select-none flex items-center justify-between">
                    <span>لینک‌های سریع هدر</span>
                    <span class="text-[10px] font-normal text-slate-400" x-text="linkItems().length"></span>
                </summary>
                <div class="px-3 pb-3 space-y-1.5">
                    <template x-for="(item, idx) in linkItems()" :key="'ff-link-' + idx">
                        <div class="p-2 rounded-lg border border-slate-200 bg-slate-50/50 space-y-1">
                            <input type="text" class="w-full text-[11px] border border-slate-200 rounded px-2 py-1 bg-white" x-model="item.text" @input="schedulePropUpdate()" placeholder="متن لینک">
                            <input type="text" dir="ltr" class="w-full text-[11px] border border-slate-200 rounded px-2 py-1 font-mono bg-white" x-model="item.href" @input="schedulePropUpdate()" placeholder="href">
                        </div>
                    </template>
                </div>
            </details>

            <details x-show="textItems().length > 0">
                <summary class="px-3 py-2.5 text-[11px] font-bold text-slate-700 cursor-pointer select-none flex items-center justify-between">
                    <span>متن‌های سریع هدر</span>
                    <span class="text-[10px] font-normal text-slate-400" x-text="textItems().length"></span>
                </summary>
                <div class="px-3 pb-3 space-y-1.5">
                    <template x-for="(item, idx) in textItems()" :key="'ff-text-' + idx">
                        <div class="p-2 rounded-lg border border-slate-200 bg-slate-50/50">
                            <input type="text" class="w-full text-[11px] border border-slate-200 rounded px-2 py-1 bg-white" x-model="item.text" @input="schedulePropUpdate()" placeholder="متن">
                        </div>
                    </template>
                </div>
            </details>
        </div>

        <div x-show="selectedTab === 'style' && (colorVars().length > 0 || otherVars().length > 0)" class="border-b border-slate-100"
            data-inspector-group="colors"
            data-inspector-field="custom_css_vars">
            <details open>
                <summary class="px-3 py-2.5 text-[11px] font-bold text-slate-700 cursor-pointer select-none flex items-center justify-between">
                    <span>متغیرهای رنگ و ظاهر (--*)</span>
                    <span class="text-[10px] font-normal text-slate-400" x-text="colorVars().length + otherVars().length"></span>
                </summary>
                <div class="px-3 pb-3 space-y-2">
                    <div x-show="colorVars().length > 0" class="grid grid-cols-1 gap-1.5">
                        <template x-for="item in colorVars()" :key="'cfv-' + item.name">
                            <label class="flex items-center gap-2 p-2 rounded-lg border border-slate-200 bg-white">
                                <span class="relative w-8 h-8 rounded-md border border-slate-200 overflow-hidden shrink-0"
                                      style="background-image:conic-gradient(#e2e8f0 25%,#fff 0 50%,#e2e8f0 0 75%,#fff 0);background-size:10px 10px;"
                                      aria-hidden="true">
                                    <span class="absolute inset-0" :style="'background:' + previewColor(item.value)"></span>
                                    <input type="color"
                                        :value="pickerHex(item.value)"
                                        @input="applyPick(item, $event.target.value)"
                                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                        data-testid="tb-ff-color-picker"
                                        :data-var="item.name"
                                        aria-label="انتخاب رنگ">
                                </span>

                                <span class="flex-1 min-w-0">
                                    <span class="block text-[10px] font-mono text-slate-500 truncate" dir="ltr" x-text="item.name"></span>
                                    <span class="block text-[11px] font-mono text-slate-700 truncate" dir="ltr" x-text="item.value" :title="item.value"></span>
                                </span>
                            </label>
                        </template>
                    </div>

                    <div x-show="otherVars().length > 0" class="grid grid-cols-1 gap-1.5 pt-1">
                        <template x-for="item in otherVars()" :key="'ofv-' + item.name">
                            <label class="block p-2 rounded-lg border border-slate-200 bg-white space-y-1">
                                <span class="block text-[10px] font-mono text-slate-500 truncate" dir="ltr" x-text="item.name"></span>
                                <input type="text" dir="ltr"
                                    class="w-full text-[11px] border border-slate-200 rounded px-2 py-1 font-mono"
                                    :value="item.value"
                                    @input="applyVarValue(item, $event.target.value)">
                            </label>
                        </template>
                    </div>
                </div>
            </details>
        </div>
    </div>
</template>
