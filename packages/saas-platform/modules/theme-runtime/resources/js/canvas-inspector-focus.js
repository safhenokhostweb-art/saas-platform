(function (root) {
  'use strict';
  var SEL = '[data-tb-inspector-target],[data-inspector-field],[data-inspector-group]';
  function pick(el) { try { return el && el.closest ? el.closest(SELECTOR) : null; } catch (e) { return null; } }
  function desc(n) {
    if (!n) return null;
    var d = { target: n.getAttribute('data-tb-inspector-target') || '', field: n.getAttribute('data-inspector-field') || '', group: n.getAttribute('data-inspector-group') || '' };
    return (d.target || d.field || d.group) ? d : null;
  }
  function fire(kind, info, ev) {
    try { if (root.CanvasInspectorBridge && typeof root.CanvasInspectorBridge[kind] === 'function') { root.CanvasInspectorBridge[kind](info, ev); return; } } catch (e) {}
    try { document.dispatchEvent(new CustomEvent('tb-inspector-' + kind, { bubbles: true, detail: info })); } catch (e) {}
  }
  function focusCtrl(info) {
    if (!info) return;
    try {
      var qSel = [];
      if (info.field) qSel.push('[data-inspector-field='' + info.field + '']');
      if (info.group) qSel.push('[data-inspector-group='' + info.group + '']');
      if (info.target) qSel.push('[data-inspector-control='' + info.target + '']');
      var el = qSel.length ? document.querySelector(qSel.join(',')) : null;
      if (!el) return;
      if (el.scrollIntoView) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      el.classList.add('tb-inspector-flash');
      root.setTimeout(function () { try { el.classList.remove('tb-inspector-flash'); } catch (e) {} }, 1200);
      var f = el.matches && el.matches('input,select,textarea,button') ? el : (el.querySelector && el.querySelector('input,select,textarea,button'));
      if (f && f.focus) f.focus({ preventScroll: true });
    } catch (e) {}
  }
  function bindDoc(doc) {
    if (!doc || !doc.addEventListener || doc.__tbFocusBound) return;
    doc.__tbFocusBound = true;
    doc.addEventListener('click', function (ev) { var info = desc(pick(ev.target)); if (info) fire('select', info, ev); }, true);
    doc.addEventListener('dblclick', function (ev) { var info = desc(pick(ev.target)); if (!info) return; ev.preventDefault(); fire('focus', info, ev); focusCtrl(info); }, true);
  }
  function init() {
    bindDoc(document);
    try { var fr = document.querySelector('iframe[data-tb-canvas-preview],iframe#tb-canvas-preview'); if (fr && fr.contentDocument) bindDoc(fr.contentDocument); } catch (e) {}
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true }); else init();
  root.addEventListener('load', init, true);
  root.CanvasInspectorFocus = { bind: bindDoc, focusControl: focusCtrl };
})(typeof window !== 'undefined' ? window : globalThis);