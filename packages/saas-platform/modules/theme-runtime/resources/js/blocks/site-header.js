/*
 * Phase 1 (ADR-067) — the nav_header block's live behaviour, inlined once
 * per render by BlockRenderer::siteHeaderAssets().
 *
 *  - data-tb-header="sticky smart overlay" flags act on the page's banner
 *    element (the host wraps the block in its own <header>), so sticking,
 *    the scroll-shrink, hide-on-scroll-down and transparent-over-hero work
 *    whatever the host chrome is:
 *      .tb-hdr-sticky  sticks; .is-scrolled shrinks it past 8 px
 *      .tb-hdr-smart   .is-hidden while scrolling down, back when scrolling up
 *      .tb-hdr-overlay transparent over a first-section hero; solid once scrolled
 *    Overlay text colour: data-tb-overlay-text, or "auto" = light or dark
 *    text from the hero's own background.
 *  - Mega menus toggle by delegation (touch, keyboard, Esc, outside click),
 *    so a cloned copy — e.g. in the host's mobile menu — works too.
 *
 * Pure helpers are exposed on window.TbSiteHeader for the Node tests.
 */
(function (root) {
  'use strict';
  if (root.TbSiteHeader && root.TbSiteHeader.version === 1) return;

  /** Relative luminance (0..1) of an rgb()/rgba() string; null when unreadable or transparent. */
  function luminance(color) {
    const m = String(color || '').match(/rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:[,\s/]+([\d.]+%?))?\s*\)/i);
    if (!m) return null;
    if (m[4] !== undefined && parseFloat(m[4]) === 0) return null;
    const [r, g, b] = [m[1], m[2], m[3]].map((v) => {
      const c = Math.min(255, parseFloat(v)) / 255;
      return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  }

  /** Text colour for the overlay: white on dark or image heroes, near-black on light ones. */
  function overlayTextFor(background, hasImage) {
    if (hasImage) return '#ffffff';
    const l = luminance(background);
    return l !== null && l > 0.45 ? '#111827' : '#ffffff';
  }

  /** Scroll state from the previous and current offsets; `threshold` (default 8px) is when it counts as scrolled. */
  function scrollState(prevY, y, headerHeight, wasHidden, threshold) {
    const scrolled = y > (Number.isFinite(threshold) ? threshold : 8);
    let hidden = wasHidden;
    if (y <= headerHeight) hidden = false;
    else if (y > prevY + 6) hidden = true;
    else if (y < prevY - 6) hidden = false;
    return { scrolled, hidden };
  }

  const HERO = /(^|\s)tb-(hero|slider|carousel|video-hero)/;

  const api = { version: 1, luminance, overlayTextFor, scrollState, HERO };
  root.TbSiteHeader = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;

  const document = root.document;
  if (!document || typeof document.addEventListener !== 'function') return;

  function bannerOf(block) {
    return block.closest('header, [role="banner"]') || block;
  }

  /** The first rendered block after the banner, if it is a hero/slider. */
  function heroAfter(host) {
    let next = host.nextElementSibling;
    while (next && (/^(SCRIPT|STYLE|TEMPLATE)$/.test(next.tagName) || next.classList.contains('visually-hidden') || next.offsetHeight === 0)) {
      next = next.nextElementSibling;
    }
    if (!next) return null;
    const first = next.matches('[id^="tb-"]') && HERO.test(next.className) ? next : next.querySelector('[id^="tb-"]');
    return first && HERO.test(first.className) ? first : null;
  }

  function heroHasImage(hero) {
    // A photo or video under the header: light text (heroes darken media for text anyway).
    if (hero.querySelector('img, video, picture')) return true;
    return /url\(/.test(root.getComputedStyle(hero).backgroundImage || '');
  }

  function heroBackground(hero) {
    let el = hero;
    while (el && el !== document.documentElement) {
      const bg = root.getComputedStyle(el).backgroundColor;
      if (luminance(bg) !== null) return bg;
      const img = root.getComputedStyle(el).backgroundImage;
      if (img && img !== 'none') {
        const stop = img.match(/rgba?\([^)]*\)|#[0-9a-f]{3,8}/i);
        if (stop) return stop[0].startsWith('#') ? hexToRgb(stop[0]) : stop[0];
      }
      el = el.parentElement;
    }
    return 'rgb(255, 255, 255)';
  }

  function hexToRgb(hex) {
    let h = hex.slice(1);
    if (h.length <= 4) h = h.split('').map((c) => c + c).join('');
    return `rgb(${parseInt(h.slice(0, 2), 16)}, ${parseInt(h.slice(2, 4), 16)}, ${parseInt(h.slice(4, 6), 16)})`;
  }

  function init(block) {
    if (block.dataset.tbHeaderInit) return;
    block.dataset.tbHeaderInit = '1';
    const progressEl = block.querySelector('.tb-hdr-scroll-progress-bar');
    const flags = (block.getAttribute('data-tb-header') || '').split(/\s+/).filter(Boolean);
    if (!flags.length && !progressEl) return null;
    const cleanupController = new AbortController();
    let resizeObserver = null;
    const host = bannerOf(block);
    const sticky = flags.includes('sticky');
    const hero = flags.includes('overlay') ? heroAfter(host) : null;
    // ADR-082 step 4: behaviour from the block (integers / allowlisted words, set by the renderer).
    const threshold = parseInt(block.getAttribute('data-tb-scroll-threshold') || '', 10);
    const offset = parseInt(block.getAttribute('data-tb-sticky-offset') || '', 10);
    const stickyOn = block.getAttribute('data-tb-sticky-on');
    const stickyQuery = stickyOn === 'desktop' ? '(min-width: 1024px)' : stickyOn === 'tablet' ? '(min-width: 768px)' : null;

    const isCurved = block.classList.contains('tb-header-skin--curved');

    if (sticky) {
      if (host !== block) block.style.position = 'static'; // the banner sticks, not the block inside it
      if (isCurved) host.classList.add('tb-hdr-sticky--curved');
      if (flags.includes('noshrink')) host.classList.add('tb-hdr-no-shrink');
      if (/(^|\s)scrolled-shadow(\s|$)/.test(block.getAttribute('data-tb-hdr-set') || '')) host.classList.add('tb-hdr-own-shadow');
      if (offset > 0) host.style.top = offset + 'px';
      // ADR-082 step 5: the banner's stacking order (the sheet's default is 900).
      const z = parseInt(block.getAttribute('data-tb-z') || '', 10);
      if (z >= 1 && z <= 9999) host.style.zIndex = String(z);
      // Sticky on every device, or only from the tablet / desktop width up.
      const applySticky = () => {
        const on = !stickyQuery || root.matchMedia(stickyQuery).matches;
        host.classList.toggle('tb-hdr-sticky', on);
        host.classList.toggle('tb-hdr-smart', on && flags.includes('smart'));
        if (!on) host.classList.remove('is-hidden');
      };
      applySticky();
      if (stickyQuery) {
        const mq = root.matchMedia(stickyQuery);
        if (mq.addEventListener) mq.addEventListener('change', applySticky, { signal: cleanupController.signal });
        else if (mq.addListener) mq.addListener(applySticky);
      }
    }
    if (hero) {
      const wanted = block.getAttribute('data-tb-overlay-text') || 'auto';
      const text = wanted === 'auto' ? overlayTextFor(heroBackground(hero), heroHasImage(hero)) : wanted;
      host.style.setProperty('--tb-hdr-overlay-text', text);
      host.classList.add('tb-hdr-overlay');
      // The hero now sits under the header: pad its content by the header's height.
      const setHeight = () => { if (!host.classList.contains('is-scrolled')) hero.style.setProperty('--tb-hdr-h', host.offsetHeight + 'px'); }; // the unscrolled height only, so the shrink never shifts the page
      hero.classList.add('tb-under-overlay');
      setHeight();
      if (typeof root.ResizeObserver === 'function') {
        resizeObserver = new root.ResizeObserver(setHeight);
        resizeObserver.observe(host);
      }
    }
    if (!sticky && !hero && !progressEl) return;

    let prevY = root.scrollY;
    let hidden = false;
    let ticking = false;
    function update() {
      ticking = false;
      const y = root.scrollY;
      if (progressEl) {
        const doc = document.documentElement;
        const max = Math.max(0, (doc ? doc.scrollHeight : 0) - root.innerHeight);
        const pct = max > 0 ? Math.min(100, Math.max(0, (y / max) * 100)) : 0;
        progressEl.style.width = pct.toFixed(2) + '%';
      }
      if (!sticky && !hero) return;
      const state = scrollState(prevY, y, host.offsetHeight, hidden, Number.isFinite(threshold) ? threshold : undefined);
      hidden = state.hidden && host.classList.contains('tb-hdr-smart') && !host.contains(document.activeElement);
      host.classList.toggle('is-scrolled', state.scrolled);
      block.classList.toggle('tb-nav-header--scrolled', state.scrolled);
      if (!flags.includes('noshrink')) {
        if (state.scrolled) block.setAttribute('data-shrunk', 'true');
        else block.removeAttribute('data-shrunk');
      }
      host.classList.toggle('is-hidden', hidden);
      prevY = y;
    }
    root.addEventListener('scroll', () => {
      if (!ticking) {
        ticking = true;
        root.requestAnimationFrame(update);
      }
    }, { passive: true, signal: cleanupController.signal });
    host.addEventListener('focusin', () => {
      hidden = false;
      host.classList.remove('is-hidden');
    }, { signal: cleanupController.signal });
    update();
    return () => {
      cleanupController.abort();
      if (resizeObserver) resizeObserver.disconnect();
    };
  }

  function initNavigation(block) {
    if (!block || block.dataset.tbNavInit) return null;
    var host = block;
    if (!host) return null;
    var hostId = host.id, root = null, cleanupController = null;
    function bindRoot() {
      host = document.getElementById(hostId);
      root = host && host.querySelector('.tb-nav-header-root');
      return root;
    }
    function mount() {
      if (!bindRoot() || root.dataset.tbNavInit) return;
      root.dataset.tbNavInit = '1';
      cleanupController = new AbortController();
      var menu = root.querySelector('.tb-nav-header-links'), panel = root.querySelector('.tb-nav-header-menu-panel'), toggle = root.querySelector('.tb-nav-header-toggle'), close = root.querySelector('.tb-nav-header-menu-close'), overlay = root.querySelector('.tb-nav-header-overlay'), searchToggle = root.querySelector('.tb-nav-header-search-toggle'), searchForm = root.querySelector('.tb-nav-header-search-popover');
      var previousFocus = null, oldOverflow = '';
      function setInert(on) {
        var bar = menu && menu.parentNode;
        if (!bar) return;
        var mark = function (el) {
          if (el === menu || el === overlay || el === toggle) return;
          if (el.contains(toggle)) { Array.prototype.forEach.call(el.children, mark); return; }
          if (on) el.setAttribute('inert', '');
          else el.removeAttribute('inert');
        };
        Array.prototype.forEach.call(bar.children, mark);
      }
      function setMenu(open, restore) {
        if (!menu || !toggle) return;
        root.setAttribute('data-menu-open', open ? 'true' : 'false');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (overlay) overlay.hidden = !open;
        if (panel) {
          if (open) {
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('aria-modal', 'true');
            panel.setAttribute('aria-label', menu.getAttribute('aria-label') || '');
          } else {
            panel.removeAttribute('role');
            panel.removeAttribute('aria-modal');
            panel.removeAttribute('aria-label');
          }
        }
        if (open) {
          previousFocus = document.activeElement;
          oldOverflow = document.body.style.overflow;
          document.body.style.overflow = 'hidden';
          close && close.focus();
          setInert(true);
        } else {
          setInert(false);
          document.body.style.overflow = oldOverflow;
          if (restore && previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
        }
      }
      function setSearch(open) {
        if (!searchForm || !searchToggle) return;
        searchForm.hidden = !open;
        searchToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
          var input = searchForm.querySelector('input[type=search]');
          input && input.focus();
        }
      }
      toggle && toggle.addEventListener('click', function () { setMenu(root.getAttribute('data-menu-open') !== 'true', true); });
      close && close.addEventListener('click', function () { setMenu(false, true); });
      overlay && overlay.addEventListener('click', function () { setMenu(false, true); });
      searchToggle && searchToggle.addEventListener('click', function () {
        if (searchToggle.hasAttribute('data-tb-search-open') && window.TbSiteForms) return;
        setSearch(searchForm.hidden);
      });
      document.addEventListener('click', function (event) {
        if (!root.contains(event.target)) {
          if (root.getAttribute('data-menu-open') === 'true') setMenu(false, false);
          if (searchForm && !searchForm.hidden) setSearch(false);
        }
      }, { signal: cleanupController.signal });
      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
          if (searchForm && !searchForm.hidden) { setSearch(false); searchToggle && searchToggle.focus(); }
          else if (root.getAttribute('data-menu-open') === 'true') setMenu(false, true);
          return;
        }
        if (event.key !== 'Tab' || root.getAttribute('data-menu-open') !== 'true' || !panel) return;
        var items = Array.prototype.filter.call(panel.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),[tabindex]:not([tabindex="-1"])'), function (el) { return el.getClientRects().length > 0; });
        if (!items.length) return;
        var first = items[0], last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
      }, { signal: cleanupController.signal });
      if (panel) {
        var here = location.pathname.replace(/\/+$/, '') || '/';
        panel.querySelectorAll(':scope>a,.tb-nav-header-link,.nav-link').forEach(function (a) {
          if (a.hasAttribute('aria-current')) return;
          try {
            var u = new URL(a.getAttribute('href') || '', location.href);
            if (u.origin === location.origin && (u.pathname.replace(/\/+$/, '') || '/') === here) a.setAttribute('aria-current', 'page');
          } catch (e) {}
        });
      }
      var bp = host.getAttribute('data-tb-burger');
      if (bp) {
        var wide = window.matchMedia('(min-width: 1024px)'), mid = window.matchMedia('(min-width: 768px)');
        var mode = function () {
          var drawer = mid.matches && (bp === 'always' || (bp === 'tablet' && !wide.matches));
          root.classList.toggle('tb-nav-header-root--drawer', drawer);
          root.classList.toggle('tb-nav-header-root--inline', bp === 'never' && !mid.matches);
          if (!drawer && mid.matches && root.getAttribute('data-menu-open') === 'true') setMenu(false, false);
        };
        mode();
        [wide, mid].forEach(function (m) {
          if (m.addEventListener) m.addEventListener('change', mode, { signal: cleanupController.signal });
          else m.addListener(mode);
        });
      }
      var mq = window.matchMedia('(min-width: 768px)');
      var reset = function () { if (mq.matches && root.getAttribute('data-menu-open') === 'true' && !root.classList.contains('tb-nav-header-root--drawer')) setMenu(false, false); };
      if (mq.addEventListener) mq.addEventListener('change', reset, { signal: cleanupController.signal });
      else mq.addListener(reset);
    }
    mount();
    return cleanupController ? function () { cleanupController.abort(); } : null;
  }

  /* ── Mobile Bottom Bar ────────────────────────────────────────────── */
  function initMobileBottomBar(block) {
    if (block.dataset.tbMbbInit) return;
    block.dataset.tbMbbInit = '1';
    const blockId = block.getAttribute('data-tb-block-id') || '';
    const mbb = block.querySelector('.tb-mobile-bottom-bar')
      || (blockId ? document.querySelector('.tb-mobile-bottom-bar[data-tb-block-id="' + CSS.escape(blockId) + '"]') : null)
      || document.querySelector('.tb-mobile-bottom-bar');
    if (!mbb) return;
    const items = mbb.querySelectorAll('.tb-mbb-item[href]');
    if (!items.length) return;

    // Set active state based on current URL on init and on navigation
    function updateActiveState() {
      const here = location.pathname.replace(/\/+$/, '') || '/';
      const hasMatch = Array.from(items).some((item) => {
        try {
          const u = new URL(item.getAttribute('href') || '', location.href);
          return u.origin === location.origin && (u.pathname.replace(/\/+$/, '') || '/') === here;
        } catch (e) {
          return false;
        }
      });
      if (!hasMatch && root !== root.parent) return;
      items.forEach((item) => {
        try {
          const u = new URL(item.getAttribute('href') || '', location.href);
          if (u.origin === location.origin && (u.pathname.replace(/\/+$/, '') || '/') === here) {
            item.setAttribute('aria-current', 'page');
            item.classList.add('tb-mbb-item--active');
          } else {
            item.removeAttribute('aria-current');
            item.classList.remove('tb-mbb-item--active');
          }
        } catch (e) {}
      });
    }
    updateActiveState();

    // Listen for SPA navigation events if the host emits them
    document.addEventListener('tb:route-changed', updateActiveState);
    // Also listen for popstate (browser back/forward)
    root.addEventListener('popstate', updateActiveState);

    // Optional: hide on scroll down, show on scroll up (smart behavior)
    const smart = mbb.dataset.tbMbbSmart === 'true';
    if (smart) {
      let prevY = root.scrollY;
      let hidden = false;
      let ticking = false;
      function update() {
        ticking = false;
        const y = root.scrollY;
        if (y > prevY + 6 && y > 56) {
          hidden = true;
        } else if (y < prevY - 6) {
          hidden = false;
        }
        mbb.classList.toggle('tb-mbb--hidden', hidden);
        prevY = y;
      }
      root.addEventListener('scroll', () => {
        if (!ticking) {
          ticking = true;
          root.requestAnimationFrame(update);
        }
      }, { passive: true });
    }
  }

  function initCustomHeaderBurger(block) {
    const burger = block.querySelector('.tb-custom-hdr-burger');
    if (!burger) return null;
    const toggle = (open) => {
      const next = typeof open === 'boolean' ? open : !block.classList.contains('is-mobile-nav-open');
      block.classList.toggle('is-mobile-nav-open', next);
      burger.setAttribute('aria-expanded', next ? 'true' : 'false');
      if (!next) {
        block.querySelectorAll('.mm-12__panel--open').forEach((p) => p.classList.remove('mm-12__panel--open'));
        block.querySelectorAll('.mm-12__trigger[aria-expanded="true"]').forEach((t) => t.setAttribute('aria-expanded', 'false'));
      }
    };
    const onClick = (e) => {
      e.preventDefault();
      e.stopPropagation();
      toggle();
    };
    const onKey = (e) => {
      if (e.key === 'Escape' && block.classList.contains('is-mobile-nav-open')) {
        toggle(false);
        burger.focus();
      }
    };
    burger.addEventListener('click', onClick);
    block.addEventListener('keydown', onKey);
    return () => {
      burger.removeEventListener('click', onClick);
      block.removeEventListener('keydown', onKey);
    };
  }

  const headerCleanups = new WeakMap();
  function initBlock(block) {
    if (headerCleanups.has(block)) return;
    const cleanups = [init(block), initNavigation(block), initMobileBottomBar(block), initCustomHeaderBurger(block)].filter(Boolean);
    if (cleanups.length) headerCleanups.set(block, () => cleanups.forEach((cleanup) => cleanup()));
  }
  function destroyBlock(block) {
    const cleanup = headerCleanups.get(block);
    if (cleanup) cleanup();
    headerCleanups.delete(block);
  }
  function initAll() {
    document.querySelectorAll('.tb-nav-header').forEach(initBlock);
  }
  document.addEventListener('theme:canvas-lifecycle', function (event) {
    const detail = event.detail || {};
    const block = detail.root;
    if (!block || typeof block.matches !== 'function' || !block.matches('.tb-nav-header')) return;
    if (detail.phase === 'destroy') destroyBlock(block);
    else if (detail.phase === 'update' || detail.phase === 'refresh') initBlock(block);
  });

  /* ── Mega menus ──────────────────────────────────────────────────── */
  // WU-D: same desktop step as the stylesheet's hover rules (lg = 1024px).
  const touchMenus = () => !root.matchMedia('(hover: hover) and (min-width: 1024px)').matches;

  function setOpen(item, open) {
    item.classList.toggle('tb-mega-open', open);
    const trigger = item.querySelector('.tb-mega-menu-trigger');
    if (trigger) trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  function closeAll(except) {
    document.querySelectorAll('.tb-mega-menu-item.tb-mega-open').forEach((item) => {
      if (item !== except) setOpen(item, false);
    });
  }

  document.addEventListener('click', (e) => {
    const trigger = e.target.closest && e.target.closest('.tb-mega-menu-trigger');
    if (trigger) {
      const href = (trigger.getAttribute('href') || '').trim();
      if (touchMenus() || href === '' || href === '#') {
        e.preventDefault();
        const item = trigger.closest('.tb-mega-menu-item');
        if (item) {
          const open = !item.classList.contains('tb-mega-open');
          closeAll(item);
          setOpen(item, open);
        }
        return;
      }
    }
    if (!(e.target.closest && e.target.closest('.tb-mega-menu-item'))) closeAll(null);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const open = document.querySelector('.tb-mega-menu-item.tb-mega-open, .tb-mega-menu-item:focus-within');
    if (!open) return;
    closeAll(null);
    setOpen(open, false); // a desktop panel opened by focus (CSS :focus-within) has no tb-mega-open
    const trigger = open.querySelector('.tb-mega-menu-trigger');
    if (trigger) {
      // Suppress first: focusing the trigger must not report the panel as open again.
      open.classList.add('tb-mega-suppress'); // hide the focus-within panel until focus moves on
      trigger.focus();
    }
  });
  // ADR-082 step 5: keyboard. On desktop a focused trigger shows its panel
  // (CSS :focus-within), so aria-expanded follows focus as it follows hover;
  // ArrowDown moves into the panel, ArrowUp from its first link returns.
  document.addEventListener('focusin', (e) => {
    const item = e.target.closest && e.target.closest('.tb-mega-menu-item');
    if (item && !touchMenus() && !item.classList.contains('tb-mega-suppress')) {
      item.querySelector('.tb-mega-menu-trigger')?.setAttribute('aria-expanded', 'true');
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    const item = e.target.closest && e.target.closest('.tb-mega-menu-item');
    if (!item) return;
    const trigger = item.querySelector('.tb-mega-menu-trigger');
    const links = Array.from(item.querySelectorAll('.tb-mega-menu-panel a[href]')).filter((a) => a.getClientRects().length > 0);
    if (e.key === 'ArrowDown' && e.target === trigger) {
      if (touchMenus() && !item.classList.contains('tb-mega-open')) { closeAll(item); setOpen(item, true); }
      item.classList.remove('tb-mega-suppress');
      const first = links[0] || Array.from(item.querySelectorAll('.tb-mega-menu-panel a[href]')).find((a) => a.getClientRects().length > 0);
      if (first) { e.preventDefault(); first.focus(); }
    } else if (links.length && e.target !== trigger && links.includes(e.target)) {
      const i = links.indexOf(e.target);
      e.preventDefault();
      if (e.key === 'ArrowUp' && i === 0) trigger?.focus();
      else links[Math.max(0, Math.min(links.length - 1, i + (e.key === 'ArrowDown' ? 1 : -1)))].focus();
    }
  });
  document.addEventListener('focusout', (e) => {
    const item = e.target.closest && e.target.closest('.tb-mega-menu-item');
    if (item && !item.contains(e.relatedTarget)) {
      item.classList.remove('tb-mega-suppress');
      if (!touchMenus()) setOpen(item, false);
    }
  });
  // Hover on desktop is CSS; keep aria-expanded truthful and close any click-pinned sibling.
  document.addEventListener('mouseover', (e) => {
    const item = e.target.closest && e.target.closest('.tb-mega-menu-item');
    if (item && !touchMenus()) {
      closeAll(item);
      item.querySelector('.tb-mega-menu-trigger')?.setAttribute('aria-expanded', 'true');
    }
  });
  document.addEventListener('mouseout', (e) => {
    const item = e.target.closest && e.target.closest('.tb-mega-menu-item');
    if (item && !item.contains(e.relatedTarget) && !touchMenus() && !item.classList.contains('tb-mega-open')) {
      item.querySelector('.tb-mega-menu-trigger')?.setAttribute('aria-expanded', 'false');
    }
  });

  /* ── Storefront V1 helpers ───────────────────────────────────────────── */
  // Delegated so a re-rendered header (Canvas update) keeps working: the
  // close button dismisses the announcement bar, and a suggestion without a
  // URL fills the search field instead of navigating.
  document.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || !target.closest) return;
    var close = target.closest('.tb-sfv1-topbar-close');
    if (close) {
      var bar = close.closest('.tb-sfv1-topbar');
      if (bar) bar.hidden = true;
      return;
    }
    var fill = target.closest('.tb-sfv1-suggest-item[data-tb-search-fill]');
    if (fill) {
      var wrap = fill.closest('.tb-sfv1-search-wrap');
      var input = wrap && wrap.querySelector('.tb-sfv1-search-input');
      if (input) {
        input.value = fill.getAttribute('data-tb-search-fill') || '';
        input.focus();
      }
    }
  });

  // Keep Storefront V1 inline search independent from global search-modal / form-loading hooks
  // and wire live attached dropdown suggestions (/search/suggest).
  function renderInlineSuggestions(wrap, items, query) {
    var box = wrap && wrap.querySelector('.tb-sfv1-suggestions');
    if (!box) return;
    if (!items || !items.length) {
      box.innerHTML = '<strong>نتیجه‌ای برای «' + String(query).replace(/[<>&"]/g, '') + '» یافت نشد.</strong>';
      box.hidden = false;
      return;
    }
    box.innerHTML = '<strong>نتایج جستجو</strong>' + items.map(function (it) {
      var title = String(it.title || it.label || it.name || '').replace(/[<>&"]/g, '');
      var url = String(it.url || it.href || '#').replace(/"/g, '&quot;');
      return '<a href="' + url + '" class="tb-sfv1-suggest-item"><span>' + title + '</span><span>←</span></a>';
    }).join('');
    box.hidden = false;
  }

  var sfv1SuggestTimer = null;
  ['pointerdown', 'mousedown', 'click', 'focusin'].forEach(function (evtName) {
    document.addEventListener(evtName, function (event) {
      var target = event.target;
      var input = target && target.closest && target.closest('.tb-sfv1-search-input');
      if (input) {
        event.stopPropagation();
        document.querySelectorAll('[data-tb-search-modal], .tb-search-modal').forEach(function (m) { m.hidden = true; });
        var wrap = input.closest('.tb-sfv1-search-wrap');
        var box = wrap && wrap.querySelector('.tb-sfv1-suggestions');
        if (box) box.hidden = false;
        return;
      }
      if (!target || !target.closest || !target.closest('.tb-sfv1-search-wrap')) {
        document.querySelectorAll('.tb-sfv1-suggestions').forEach(function (b) { b.hidden = true; });
      }
    }, true);
  });

  document.addEventListener('input', function (event) {
    var input = event.target && event.target.closest && event.target.closest('.tb-sfv1-search-input');
    if (!input) return;
    var wrap = input.closest('.tb-sfv1-search-wrap');
    var q = (input.value || '').trim();
    clearTimeout(sfv1SuggestTimer);
    if (q.length < 2) return;
    sfv1SuggestTimer = setTimeout(function () {
      fetch('/search/suggest?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : []; })
        .then(function (data) {
          var list = Array.isArray(data) ? data : (Array.isArray(data && data.items) ? data.items : (Array.isArray(data && data.results) ? data.results : []));
          renderInlineSuggestions(wrap, list, q);
        })
        .catch(function () {});
    }, 220);
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (form && form.classList && form.classList.contains('tb-sfv1-search-form')) {
      event.stopPropagation();
      var input = form.querySelector('.tb-sfv1-search-input');
      var wrap = form.closest('.tb-sfv1-search-wrap');
      var box = wrap && wrap.querySelector('.tb-sfv1-suggestions');
      if (input && !(input.value || '').trim()) {
        event.preventDefault();
        input.focus();
        if (box) box.hidden = false;
      }
    }
  }, true);

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAll);
  else initAll();
})(typeof window !== 'undefined' ? window : globalThis);

/* === Sanobar-Net Mega-Menu & Scroll Helpers === */
(function () {
  "use strict";
  document.addEventListener("click", function (ev) {
    var trigger = ev.target.closest ? ev.target.closest(".sn-mega-trigger") : null;
    var item = trigger ? trigger.closest(".sn-nav-item") : null;
    if (trigger && item) {
      ev.preventDefault();
      var open = !item.classList.contains("is-open");
      document.querySelectorAll(".sn-nav-item.is-open").forEach(function (el) { el.classList.remove("is-open"); });
      item.classList.toggle("is-open", open);
      trigger.setAttribute("aria-expanded", String(open));
      return;
    }
    if (!ev.target.closest || !ev.target.closest(".sn-nav-item")) {
      document.querySelectorAll(".sn-nav-item.is-open").forEach(function (el) { el.classList.remove("is-open"); });
    }
  });
  window.addEventListener("scroll", function () {
    document.querySelectorAll(".sn-site-header").forEach(function (h) {
      h.classList.toggle("is-scrolled", window.scrollY > 8);
    });
  }, { passive: true });
})();