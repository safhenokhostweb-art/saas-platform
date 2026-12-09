<template x-if="selectedBlock && selectedBlock.props && selectedBlock.props.custom_render_mode === 'full_fidelity'">
    <div class="order-first border-b border-slate-200 bg-emerald-50/40"
        data-testid="tb-full-fidelity-inspector"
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
                schedulePropUpdate();
            },
            colorVars() {
                const list = (selectedBlock && selectedBlock.props && selectedBlock.props.custom_css_vars) || [];
                return Array.isArray(list) ? list.filter((v) => v && v.is_color) : [];
            }
        }"
        x-effect="
            (() => {
                const p = selectedBlock && selectedBlock.props;
                if (!p || p.custom_render_mode !== 'full_fidelity') return;
                if ((!Array.isArray(p.custom_css_vars) || p.custom_css_vars.length === 0) && typeof p.custom_css === 'string' && p.custom_css.includes('--')) {
                    const isColor = (val) => {
                        try {
                            return window.CanvasColor
                                ? window.CanvasColor.isCssColor(val)
                                : /^(?:#[0-9a-f]{3,8}|rgba?\(|hsla?\(|hwb\(|oklch\(|oklab\(|lab\(|lch\(|color-mix\(|var\()/i.test(val);
                        } catch (e) { return false; }
                    };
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
                        } else if (colour && !seen[name].is_color) {
                            seen[name].value = val;
                            seen[name].is_color = true;
                        }
                        if (vars.length >= 80) break;
                    }
                    if (vars.length) p.custom_css_vars = vars;
                } else if (Array.isArray(p.custom_css_vars)) {
                    p.custom_css_vars.forEach((v) => {
                        if (!v || typeof v !== 'object') return;
                        try {
                            if (window.CanvasColor && v.is_color !== true && window.CanvasColor.isCssColor(v.value)) v.is_color = true;
                        } catch (e) { /* ignore */ }
                    });
                }
            })()
        ">
        <div x-show="selectedTab === 'content'" class="p-3">
            <div class="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] leading-relaxed">
                <strong>حالت وفاداری ۱۰۰٪ فعال است:</strong> ساختار، محتوا، منو و دکمه‌های این دارایی مستقیماً روی ساختار پایه رندر می‌شوند. محتوا و منو از کنترل‌های استاندارد هدر/فوتر/سکشن ویرایش می‌شوند و رنگ‌ها از انتخابگر رنگ در تب «استایل».
            </div>
        </div>

        <div x-show="selectedTab === 'style'" class="p-3 space-y-2">
            <template x-if="colorVars().length > 0">
                <div class="space-y-2">
                    <div class="text-[11px] font-bold text-slate-700">رنگ‌های دارایی (تنظیم با انتخابگر رنگ)</div>
                    <div class="grid grid-cols-1 gap-1.5">
                        <template x-for="item in colorVars()" :key="'cfv-' + item.name">
                            <label class="flex items-center gap-2 p-2 rounded-lg border border-slate-200 bg-white">
                                <span class="relative w-9 h-9 rounded-md border border-slate-200 overflow-hidden shrink-0"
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
                    <p class="text-[10px] text-emerald-700 leading-4">رنگ‌های عمومی هدر (پس‌زمینه، متن، منو و دکمه‌ها) از گروه «رنگ‌ها و کانتینر» در تب استایل به‌صورت استاندارد قابل تنظیم‌اند. ساختار رنگ‌های پیشرفته (<code dir="ltr">oklch</code>، <code dir="ltr">color-mix</code>) پس از ویرایش حفظ می‌شود.</p>
                </div>
            </template>
        </div>
    </div>
</template>
