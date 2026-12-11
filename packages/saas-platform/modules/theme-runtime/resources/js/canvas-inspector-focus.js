(function (root) {
  'use strict';

  var SEL = '[data-tb-inspector-target],[data-inspector-field],[data-inspector-group]';

  function pick(el) {
    if (!el || typeof el.closest !== 'function') return null;
    return el.closest(SEL);
  }

  function desc(n) {
    if (!n || typeof n.getAttribute !== 'function') return null;
    var d = {
      target: n.getAttribute('data-tb-inspector-target') || '',
      field: n.getAttribute('data-inspector-field') || '',
      group: n.getAttribute('data-inspector-group') || ''
    };
    return (d.target || d.field || d.group) ? d : null;
  }

  function fire(kind, info, ev) {
    if (root.CanvasInspectorBridge && typeof root.CanvasInspectorBridge[kind] === 'function') {
      root.CanvasInspectorBridge[kind](info, ev);
      return;
    }
    document.dispatchEvent(new CustomEvent('tb-inspector-' + kind, { bubbles: true, detail: info }));
  }

  function esc(v) {
    v = String(v == null ? '' : v);
    if (root.CSS && typeof root.CSS.escape === 'function') return root.CSS.escape(v);
    return v.replace(/["\\\]\[]/g, '\\$&');
  }

  function activateTabForControl(el) {
    if (!el || typeof el.closest !== "function") return;
    var panel = el.closest("[role=\"tabpanel\"],[data-inspector-panel],[data-tab-panel],[data-panel]");
    if (!panel) return;
    var isHidden = panel.hidden || panel.getAttribute("aria-hidden") === "true" ||
      (root.getComputedStyle && root.getComputedStyle(panel).display === "none");
    if (!isHidden) return;
    var tabId = panel.id || panel.getAttribute("data-tab-panel") || panel.getAttribute("data-inspector-panel") || "";
    var tabBtn = null;
    if (tabId) {
      tabBtn = document.querySelector("[role=\"tab\"][aria-controls=\"" + esc(tabId) + "\"]," +
        "[data-inspector-tab=\"" + esc(tabId) + "\"]," +
        "[data-tab-target=\"" + esc(tabId) + "\"]");
    }
    if (!tabBtn) {
      var panelKey = panel.getAttribute("data-panel") || "";
      if (panelKey) {
        tabBtn = document.querySelector("[data-inspector-tab=\"" + esc(panelKey) + "\"]," +
          "[data-tab=\"" + esc(panelKey) + "\"]");
      }
    }
    if (tabBtn && typeof tabBtn.click === "function") tabBtn.click();
  }
  function focusCtrl(info) {
    if (!info) return;
    var qSel = [];
    if (info.field) qSel.push('[data-inspector-field="' + esc(info.field) + '"]');
    if (info.group) qSel.push('[data-inspector-group="' + esc(info.group) + '"]');
    if (info.target) qSel.push('[data-inspector-control="' + esc(info.target) + '"]');
    if (info.target) qSel.push('[data-tb-inspector-target="' + esc(info.target) + '"]');

    var el = null;
    for (var i = 0; i < qSel.length && !el; i++) {
      try { el = document.querySelector(qSel[i]); } catch (e) { el = null; }
    }
    if (!el) return;
    activateTabForControl(el);

    if (el.scrollIntoView) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
    el.classList.add('tb-inspector-flash');
    root.setTimeout(function () {
      if (el && el.classList) el.classList.remove('tb-inspector-flash');
    }, 1200);

    var f = (el.matches && el.matches('input,select,textarea,button'))
      ? el
      : (el.querySelector && el.querySelector('input,select,textarea,button'));
    if (f && f.focus) f.focus({ preventScroll: true });
  }

  function bindDoc(doc) {
    if (!doc || !doc.addEventListener || doc.__tbFocusBound) return;
    doc.__tbFocusBound = true;

    doc.addEventListener('click', function (ev) {
      var info = desc(pick(ev.target));
      if (!info) return;
      fire('select', info, ev);
      focusCtrl(info);
    }, true);

    doc.addEventListener('dblclick', function (ev) {
      var info = desc(pick(ev.target));
      if (!info) return;
      ev.preventDefault();
      fire('focus', info, ev);
      focusCtrl(info);
    }, true);
  }

  function init() {
    bindDoc(document);
    try {
      var fr = document.querySelector('iframe[data-tb-canvas-preview],iframe#tb-canvas-preview');
      if (fr && fr.contentDocument) bindDoc(fr.contentDocument);
    } catch (e) { /* cross-origin preview: ignore */ }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
  root.addEventListener('load', init, true);
  root.CanvasInspectorFocus = { bind: bindDoc, focusControl: focusCtrl };
})(typeof window !== 'undefined' ? window : globalThis);