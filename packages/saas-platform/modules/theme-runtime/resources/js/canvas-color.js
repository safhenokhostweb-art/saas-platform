(function (root) {
  'use strict';

  const TOKENS = [
    { token: 'primary', label: 'رنگ اصلی', key: 'primary_color', fallback: '#4f46e5' },
    { token: 'secondary', label: 'رنگ ثانویه', key: 'secondary_color', fallback: '#6366f1' },
    { token: 'accent', label: 'رنگ تأکیدی', key: 'accent_color', fallback: '#818cf8' },
    { token: 'background', label: 'پس‌زمینه', key: 'background_color', fallback: '#ffffff' },
    { token: 'surface', label: 'سطح کارت‌ها', key: 'surface_color', fallback: '#f9fafb' },
    { token: 'text', label: 'متن اصلی', key: 'text_color', fallback: '#111827' },
    { token: 'text-muted', label: 'متن کم‌رنگ', key: 'muted_text_color', fallback: '#4b5563' },
    { token: 'border', label: 'خط جداکننده', key: 'border_color', fallback: '#e5e7eb' },
  ];

  const HEX = /^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i;

  function normalizeHex(hex) {
    if (typeof hex !== 'string' || !HEX.test(hex.trim())) return null;
    let h = hex.trim().slice(1).toLowerCase();
    if (h.length === 3) h = h.split('').map((c) => c + c).join('');
    return '#' + h.slice(0, 6);
  }

  function hexAlpha(hex) {
    const h = typeof hex === 'string' ? hex.trim() : '';
    return /^#[0-9a-f]{8}$/i.test(h) ? Math.round((parseInt(h.slice(7, 9), 16) / 255) * 100) : 100;
  }

  function toRgb(hex) {
    const h = normalizeHex(hex);
    return h ? [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16)) : null;
  }

  function toHex(r, g, b) {
    return '#' + [r, g, b].map((n) => Math.max(0, Math.min(255, Math.round(n))).toString(16).padStart(2, '0')).join('');
  }

  function palette(globalStyles) {
    const gs = globalStyles || {};
    const colors = gs.colors || {};
    return TOKENS.map((t) => ({
      ...t,
      value: normalizeHex(gs[t.key]) || normalizeHex(colors[t.token.replace('-', '_')]) || t.fallback,
      css: tokenValue(t.token),
    }));
  }

  function tokenValue(token) {
    const t = TOKENS.find((x) => x.token === token);
    return t ? `var(--tb-${t.token}, ${t.fallback})` : '';
  }

  function parse(value, pal) {
    const v = typeof value === 'string' ? value.trim() : '';
    const resolve = (token) => ((pal || palette({})).find((t) => t.token === token) || {}).value || null;
    if (v === '') return { kind: 'empty', token: null, hex: null, alpha: 100 };
    if (v.toLowerCase() === 'transparent') return { kind: 'transparent', token: null, hex: null, alpha: 0 };
    let m = v.match(/^var\(\s*--tb-([a-z-]+)\s*(?:,\s*([^)]+))?\)$/i);
    if (m) return { kind: 'token', token: m[1], hex: resolve(m[1]) || normalizeHex(m[2]), alpha: 100 };
    m = v.match(/^color-mix\(\s*in srgb\s*,\s*var\(\s*--tb-([a-z-]+)\s*(?:,\s*([^)]+))?\)\s+(\d{1,3})%\s*,\s*transparent\s*\)$/i);
    if (m) return { kind: 'token', token: m[1], hex: resolve(m[1]) || normalizeHex(m[2]), alpha: Math.min(100, Number(m[3])) };
    if (HEX.test(v)) return { kind: 'hex', token: null, hex: normalizeHex(v), alpha: hexAlpha(v) };
    m = v.match(/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*([\d.]+)\s*)?\)$/i);
    if (m) {
      const a = m[4] === undefined ? 1 : Math.max(0, Math.min(1, Number(m[4])));
      return { kind: 'rgba', token: null, hex: toHex(m[1], m[2], m[3]), alpha: Math.round(a * 100) };
    }
    return { kind: 'other', token: null, hex: null, alpha: 100 };
  }

  function swatch(token, alpha) {
    const base = tokenValue(token);
    if (!base) return '';
    const a = Math.round(Math.max(0, Math.min(100, alpha ?? 100)));
    return a >= 100 ? base : `color-mix(in srgb, ${base} ${a}%, transparent)`;
  }

  function fixed(hex, alpha) {
    const rgb = toRgb(hex);
    if (!rgb) return '';
    const a = Math.round(Math.max(0, Math.min(100, alpha ?? 100)));
    return a >= 100 ? normalizeHex(hex) : `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${a / 100})`;
  }

  function withAlpha(value, alpha, pal) {
    const p = parse(value, pal);
    if (p.kind === 'token') return swatch(p.token, alpha);
    if (p.kind === 'hex' || p.kind === 'rgba') return fixed(p.hex, alpha);
    return value;
  }

  function previewCss(value, pal) {
    const p = parse(value, pal);
    if (p.kind === 'transparent' || p.kind === 'empty') return 'transparent';
    if (!p.hex) return typeof value === 'string' ? value : 'transparent';
    const rgb = toRgb(p.hex);
    return `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${p.alpha / 100})`;
  }

  function inputHex(value, pal, fallback) {
    return parse(value, pal).hex || normalizeHex(fallback) || '#000000';
  }

  const CSS_COLOR_FN = /^(?:rgba?|hsla?|hwb|oklch|oklab|lab|lch|color-mix|color|var)\(/i;
  const CSS_COLOR_KEYWORD = /^(?:transparent|currentcolor)$/i;

  function isCssColor(value) {
    const v = typeof value === 'string' ? value.trim() : '';
    if (!v) return false;
    if (HEX.test(v)) return true;
    if (CSS_COLOR_KEYWORD.test(v)) return true;
    return CSS_COLOR_FN.test(v);
  }

  function computedToHex(str) {
    const s = String(str || '').trim();
    let m = s.match(/^rgba?\(\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)\s*[, ]\s*(\d+(?:\.\d+)?)\s*(?:[,/]\s*[\d.%]+\s*)?\)$/i);
    if (m) return toHex(Number(m[1]), Number(m[2]), Number(m[3]));
    m = s.match(/^color\(\s*srgb\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\s*(?:\/\s*[\d.%]+\s*)?\)$/i);
    if (m) return toHex(Number(m[1]) * 255, Number(m[2]) * 255, Number(m[3]) * 255);
    return normalizeHex(s);
  }

  function documentOf(scope) {
    try {
      if (!scope) return typeof document !== 'undefined' ? document : null;
      if (scope.nodeType === 9) return scope;
      if (scope.ownerDocument) return scope.ownerDocument;
    } catch (e) { /* ignore */ }
    return typeof document !== 'undefined' ? document : null;
  }

  function resolveToHex(value, fallback, scope) {
    const fb = normalizeHex(fallback) || '#000000';
    const v = typeof value === 'string' ? value.trim() : '';
    if (!v) return fb;
    const parsed = parse(v);
    if (parsed.hex) return parsed.hex;
    if (parsed.kind === 'transparent') return fb;

    let probe = null;
    try {
      const doc = documentOf(scope);
      if (!doc || !doc.createElement) return fb;
      const host = (scope && scope.nodeType === 1) ? scope : (doc.documentElement || doc.body);
      if (!host) return fb;
      const win = doc.defaultView;
      if (!win || typeof win.getComputedStyle !== 'function') return fb;

      probe = doc.createElement('span');
      probe.setAttribute('aria-hidden', 'true');
      probe.setAttribute('data-tb-color-probe', '');
      probe.style.cssText = 'position:absolute!important;left:-9999px!important;top:-9999px!important;width:0!important;height:0!important;pointer-events:none!important;visibility:hidden!important;';
      probe.style.color = v;
      if (!probe.style.color) return fb;
      host.appendChild(probe);
      const hex = computedToHex(win.getComputedStyle(probe).color);
      return hex || fb;
    } catch (e) {
      return fb;
    } finally {
      try { if (probe && probe.parentNode) probe.parentNode.removeChild(probe); } catch (e) { /* ignore */ }
    }
  }

  function replaceColorInExpression(value, newHex) {
    const hex = normalizeHex(newHex);
    if (!hex) return value;
    const v = typeof value === 'string' ? value.trim() : '';
    if (!v) return hex;
    const rgb = toRgb(hex);
    let m;

    if (/^var\(/i.test(v)) return hex;

    m = v.match(/^color-mix\(\s*in\s+([^,]+?)\s*,\s*(.+?)(\s+\d{1,3}(?:\.\d+)?%)?\s*,\s*(.+?)\s*\)$/i);
    if (m) {
      const space = m[1].trim();
      const p1 = m[3] ? m[3] : '';
      const second = m[4].trim();
      return `color-mix(in ${space}, ${hex}${p1}, ${second})`;
    }

    m = v.match(/^(oklch|lch|oklab|lab)\(\s*(?:from\s+\S+\s+)?([^/)]*?)(?:\s*\/\s*([^)]+?))?\s*\)$/i);
    if (m) {
      const fn = m[1].toLowerCase();
      const channels = (fn === 'oklch' || fn === 'lch') ? 'l c h' : 'l a b';
      const alpha = (m[3] || '').trim();
      return alpha ? `${fn}(from ${hex} ${channels} / ${alpha})` : `${fn}(from ${hex} ${channels})`;
    }

    m = v.match(/^rgba?\(\s*[\d.]+\s*,\s*[\d.]+\s*,\s*[\d.]+\s*(?:,\s*([\d.]+%?)\s*)?\)$/i);
    if (m) {
      return m[1] !== undefined
        ? `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${m[1]})`
        : `rgb(${rgb[0]}, ${rgb[1]}, ${rgb[2]})`;
    }

    m = v.match(/^rgba?\(\s*[\d.]+%?\s+[\d.]+%?\s+[\d.]+%?\s*(?:\/\s*([\d.]+%?)\s*)?\)$/i);
    if (m) {
      return m[1] !== undefined
        ? `rgb(${rgb[0]} ${rgb[1]} ${rgb[2]} / ${m[1]})`
        : `rgb(${rgb[0]} ${rgb[1]} ${rgb[2]})`;
    }

    m = v.match(/^(?:hsla?|hwb)\(\s*[^/,)]+(?:\s*,\s*[^,)]+){0,2}\s*(?:[,/]\s*([\d.]+%?)\s*)?\)$/i);
    if (m) {
      return m[1] !== undefined
        ? `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${m[1]})`
        : `rgb(${rgb[0]}, ${rgb[1]}, ${rgb[2]})`;
    }

    return hex;
  }

  const api = {
    TOKENS, palette, tokenValue, parse, swatch, fixed, withAlpha, previewCss, inputHex, normalizeHex,
    isCssColor, resolveToHex, replaceColorInExpression,
  };
  root.CanvasColor = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
