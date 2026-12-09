{{-- Shared Full-Fidelity Custom Asset Inspector (SaaS & Customer Canvas Editors).

     Base-first contract: a full-fidelity asset (header / footer / section) is the
     complete canonical block. Its content, menu and CTA surfaces are edited through
     the standard base-structure controls (logo, nav menu, CTA, etc.), and its colors
     are edited through native color pickers driven by the asset's own CSS variables.

     This panel deliberately does NOT expose the raw extracted arrays
     (custom_links / custom_texts / custom_css_vars) as free-text lists: that produced
     long stray "asset link (40)" lists and raw color-code text fields (e.g. #166a74)
     for CSS-variable names like --turquoise-700. Color variables are surfaced here as
     real color pickers only; every edit is written back to the asset stylesheet by the
     renderer (BlockRenderer::applyCustomFidelityOverrides). --}}
<template x-if="selectedBlock && selectedBlock.props && selectedBlock.props.custom_render_mode === 'full_fidelity'">
    <div class="order-first border-b border-slate-200 bg-emerald-50/40"
        data-testid="tb-full-fidelity-inspector"
        x-effect="
            (() => {
                const p = selectedBlock && selectedBlock.props;
                if (!p || p.custom_render_mode !== 'full_fidelity') return;
                // Derive the asset color palette from the authored stylesheet once,
                // so the Style tab can present native color pickers instead of raw
                // CSS-variable text fields. No link/text extraction happens here.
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
                        if (vars.length >= 80) break;
                    }
                    if (vars.length) p.custom_css_vars = vars;
                }
            })()
        ">
        <div x-show="selectedTab === 'content'" class="p-3">
            <div class="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] leading-relaxed">
                <strong>حالت وفاداری ۱۰۰٪ فعال است:</strong> ساختار، محتوا، منو و دکمه‌های این دارایی مستقیماً روی ساختار پایه رندر می‌شوند. محتوا و منو از کنترل‌های استاندارد هدر/فوتر/سکشن ویرایش می‌شوند و رنگ‌ها از انتخابگر رنگ در تب «استایل».
            </div>
        </div>

        <div x-show="selectedTab === 'style'" class="p-3 space-y-2">
            <template x-if="(selectedBlock.props.custom_css_vars || []).filter(v => /^(#([0-9a-f]{3,8})|rgba?\(|hsla?\(|oklch\(|color-mix\()/i.test(String((v && v.value) || '').trim())).length > 0">
                <div class="space-y-2">
                    <div class="text-[11px] font-bold text-slate-700">رنگ‌های دارایی (تنظیم با انتخابگر رنگ)</div>
                    <div class="grid grid-cols-1 gap-1.5">
                        <template x-for="item in (selectedBlock.props.custom_css_vars || []).filter(v => /^(#([0-9a-f]{3,8})|rgba?\(|hsla?\(|oklch\(|color-mix\()/i.test(String((v && v.value) || '').trim()))" :key="'cfv-' + item.name">
                            <label class="flex items-center gap-2 p-2 rounded-lg border border-slate-200 bg-white">
                                <span class="relative w-9 h-9 rounded-md border border-slate-200 overflow-hidden shrink-0" style="background-image:conic-gradient(#e2e8f0 25%,#fff 0 50%,#e2e8f0 0 75%,#fff 0);background-size:10px 10px;" aria-hidden="true">
                                    <span class="absolute inset-0" :style="'background:' + item.value"></span>
                                    <input type="color" :value="colorInputValue(item.value)" @input="item.value = $event.target.value; schedulePropUpdate()"
                                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" aria-label="انتخاب رنگ">
                                </span>
                                <span class="flex-1 min-w-0">
                                    <span class="block text-[10px] font-mono text-slate-500 truncate" dir="ltr" x-text="item.name"></span>
                                    <span class="block text-[11px] font-mono text-slate-700" dir="ltr" x-text="item.value"></span>
                                </span>
                            </label>
                        </template>
                    </div>
                    <p class="text-[10px] text-emerald-700 leading-4">رنگ‌های عمومی هدر (پس‌زمینه، متن، منو و دکمه‌ها) از گروه «رنگ‌ها و کانتینر» در تب استایل به‌صورت استاندارد قابل تنظیم‌اند.</p>
                </div>
            </template>
        </div>
    </div>
</template>
