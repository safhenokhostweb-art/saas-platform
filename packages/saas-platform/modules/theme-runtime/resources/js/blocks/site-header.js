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
        host.classList.toggle('tb-nav-header--drawer-open', open);
        var siteBanner = host.closest && host.closest('.tb-site-header, .canvas-site-header');
        if (siteBanner) siteBanner.classList.toggle('tb-site-header--drawer-open', open);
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
        var navLinkSelector = ':scope>a,.tb-nav-header-link,.nav-link,.tb-mega-menu-link,.tb-nav-header-drawer-acc-link';
        var allNavLinks = Array.prototype.slice.call(panel.querySelectorAll(navLinkSelector));
        var clearNavActive = function () {
          allNavLinks.forEach(function (el) {
            el.classList.remove('is-active');
            el.removeAttribute('aria-current');
          });
        };
        var markNavActive = function (a) {
          a.classList.add('is-active');
          a.setAttribute('aria-current', 'page');
          var megaParent = a.closest('.tb-mega-menu-item');
          if (megaParent) {
            var trigger = megaParent.querySelector(':scope > .tb-mega-menu-trigger');
            if (trigger) trigger.classList.add('is-active');
          }
        };
        var syncNavActive = function () {
          var currentPath = location.pathname.replace(/\/+$/, '') || '/';
          var matched = [];
          allNavLinks.forEach(function (a) {
            var rawHref = (a.getAttribute('href') || '').trim();
            if (!rawHref || rawHref === '#' || rawHref.indexOf('#') === 0 || rawHref.toLowerCase().indexOf('java' + 'script:') === 0) return;
            try {
              var u = new URL(rawHref, location.href);
              if (u.origin === location.origin && (u.pathname.replace(/\/+$/, '') || '/') === currentPath) {
                matched.push(a);
              }
            } catch (e) {}
          });
          if (matched.length > 0) {
            clearNavActive();
            matched.forEach(markNavActive);
          }
        };
        syncNavActive();
        allNavLinks.forEach(function (a) {
          a.addEventListener('click', function () {
            var rawHref = (a.getAttribute('href') || '').trim();
            if (!rawHref || rawHref === '#') return;
            clearNavActive();
            markNavActive(a);
          }, { signal: cleanupController ? cleanupController.signal : undefined });
        });
      }
      var bp = host.getAttribute('data-tb-burger') || (host.classList.contains('tb-nav-header--salimi-mega') ? 'tablet' : null);
      if (bp) {
        var wide = window.matchMedia('(min-width: 1024px)'), mid = window.matchMedia('(min-width: 768px)');
        var mode = function () {
          var tabletOrMobile = !wide.matches;
          var drawer = tabletOrMobile && (bp === 'always' || bp === 'tablet' || bp === 'mobile');
          root.classList.toggle('tb-nav-header-root--drawer', drawer);
          root.classList.toggle('tb-nav-header-root--inline', bp === 'never' && mid.matches);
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
    function itemMatchesPath(item, here) {
      const rawHref = (item.getAttribute('href') || '').trim();
      if (!rawHref || rawHref === '#' || rawHref.toLowerCase().indexOf('java' + 'script:') === 0) return false;
      try {
        const u = new URL(rawHref, location.href);
        if (u.origin !== location.origin) return false;
        const itemPath = u.pathname.replace(/\/+$/, '') || '/';
        if (itemPath === here) return true;
        if (itemPath !== '/' && (here.indexOf(itemPath + '/') === 0)) return true;
      } catch (e) {}
      return false;
    }

    function setActiveMbbItem(activeItem) {
      items.forEach((item) => {
        if (item === activeItem) {
          item.setAttribute('aria-current', 'page');
          item.classList.add('tb-mbb-item--active');
        } else {
          item.removeAttribute('aria-current');
          item.classList.remove('tb-mbb-item--active');
        }
      });
    }

    function updateActiveState() {
      const here = location.pathname.replace(/\/+$/, '') || '/';
      let bestMatch = null;
      let bestLen = -1;
      items.forEach((item) => {
        if (itemMatchesPath(item, here)) {
          try {
            const u = new URL(item.getAttribute('href') || '', location.href);
            const itemPath = u.pathname.replace(/\/+$/, '') || '/';
            if (itemPath.length > bestLen) {
              bestLen = itemPath.length;
              bestMatch = item;
            }
          } catch (e) {}
        }
      });
      if (bestMatch) {
        setActiveMbbItem(bestMatch);
      } else if (root === root.parent) {
        setActiveMbbItem(null);
      }
    }
    updateActiveState();

    items.forEach((item) => {
      item.addEventListener('click', () => {
        setActiveMbbItem(item);
      });
    });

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
    const acc = e.target.closest && e.target.closest('.tb-nav-header-drawer-acc-toggle');
    if (acc) {
      e.preventDefault();
      const wrap = acc.closest('.tb-nav-header-drawer-acc');
      const panel = wrap && wrap.closest('.tb-nav-header-menu-panel');
      const wasOpen = acc.getAttribute('aria-expanded') === 'true';
      if (panel) {
        panel.querySelectorAll('.tb-nav-header-drawer-acc-toggle[aria-expanded="true"]').forEach((b) => {
          b.setAttribute('aria-expanded', 'false');
          b.closest('.tb-nav-header-drawer-acc')?.classList.remove('is-open');
        });
      }
      if (!wasOpen) {
        acc.setAttribute('aria-expanded', 'true');
        wrap && wrap.classList.add('is-open');
      }
      return;
    }
    const trigger = e.target.closest && e.target.closest('.tb-mega-menu-trigger');
    if (trigger) {
      if (trigger.closest('.tb-nav-header--corporate-v1')) return;
      const href = (trigger.getAttribute('href') || '').trim();
      const item = trigger.closest('.tb-mega-menu-item');
      const hasPanel = item && item.querySelector('.tb-mega-menu-panel');
      if (touchMenus() || href === '' || href === '#' || hasPanel) {
        e.preventDefault();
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
  const hoverTimers = new WeakMap();
  function clearHoverTimer(item) {
    const t = hoverTimers.get(item);
    if (t) { root.clearTimeout(t); hoverTimers.delete(item); }
  }
  function scheduleHoverClose(item) {
    clearHoverTimer(item);
    hoverTimers.set(item, root.setTimeout(() => {
      hoverTimers.delete(item);
      if (!item.matches(':hover') && !item.contains(document.activeElement)) setOpen(item, false);
    }, 160));
  }
  document.addEventListener('mouseover', (e) => {
    const item = e.target.closest && e.target.closest('.tb-mega-menu-item');
    if (item && !touchMenus()) {
      const salimi = !!(item.closest && item.closest('.tb-nav-header--salimi-mega'));
      closeAll(item);
      clearHoverTimer(item);
      if (salimi) {
        item.classList.remove('tb-mega-suppress');
        setOpen(item, true);
      } else {
        item.querySelector('.tb-mega-menu-trigger')?.setAttribute('aria-expanded', 'true');
      }
    }
  });
  document.addEventListener('mouseout', (e) => {
    const item = e.target.closest && e.target.closest('.tb-mega-menu-item');
    if (!item || item.contains(e.relatedTarget) || touchMenus()) return;
    const salimi = !!(item.closest && item.closest('.tb-nav-header--salimi-mega'));
    if (salimi) {
      scheduleHoverClose(item);
      return;
    }
    if (!item.classList.contains('tb-mega-open')) {
      item.querySelector('.tb-mega-menu-trigger')?.setAttribute('aria-expanded', 'false');
    }
  });

  /* ── Storefront V1 helpers ───────────────────────────────────────────── */
  // Delegated so a re-rendered header (Canvas update) keeps working.
  // ADR-066/ADR-091: the search pill owns one attached panel — the site's
  // real advanced search — anchored under it and exactly its width. The
  // static "popular searches" list is the empty-query state; this script
  // swaps it for live `search.suggest` results as the visitor types. The
  // endpoint comes from the form's data-tb-suggest (never a hardcoded path)
  // and the results routes/scope from data-tb-search / data-tb-scope.
  var sfv1SuggestTimer = null;

  document.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || !target.closest) return;
    var close = target.closest('.tb-sfv1-topbar-close');
    if (close) {
      var bar = close.closest('.tb-sfv1-topbar');
      if (bar) bar.hidden = true;
      return;
    }
    // A popular search without its own URL fills the field instead of
    // navigating; replaying the input event puts it through the same
    // debounced live-suggestion flow as typing.
    var fill = target.closest('.tb-sfv1-suggest-item[data-tb-search-fill]');
    if (fill) {
      var wrap = fill.closest('.tb-sfv1-search-wrap');
      var input = wrap && wrap.querySelector('.tb-sfv1-search-input');
      if (input) {
        input.value = fill.getAttribute('data-tb-search-fill') || '';
        input.focus();
        input.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }
  });

  function sfv1PanelOf(wrap) {
    return wrap ? wrap.querySelector('[data-tb-sfv1-panel]') : null;
  }

  function sfv1SetExpanded(wrap, open) {
    var input = wrap && wrap.querySelector('.tb-sfv1-search-input');
    if (input) input.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (wrap) wrap.classList.toggle('is-suggest-open', open);
  }

  function sfv1OpenPanel(wrap) {
    var panel = sfv1PanelOf(wrap);
    if (!panel) return;
    panel.hidden = false;
    sfv1SetExpanded(wrap, true);
  }

  function sfv1ClosePanel(wrap) {
    var panel = sfv1PanelOf(wrap);
    if (panel) panel.hidden = true;
    sfv1SetExpanded(wrap, false);
    if (wrap) wrap.classList.remove('is-mobile-search-open');
  }

  function sfv1ShowState(wrap, state) {
    var panel = sfv1PanelOf(wrap);
    if (!panel) return;
    var staticBox = panel.querySelector('[data-tb-sfv1-static]');
    var liveBox = panel.querySelector('[data-tb-sfv1-live]');
    if (staticBox) staticBox.hidden = state !== 'static';
    if (liveBox) liveBox.hidden = state !== 'live';
  }

  function sfv1Status(wrap, text) {
    var panel = sfv1PanelOf(wrap);
    var status = panel && panel.querySelector('[data-tb-sfv1-status]');
    if (!status) return;
    status.textContent = text || '';
    status.hidden = !text;
  }

  function sfv1Routes(form) {
    var raw = form && form.getAttribute('data-tb-search');
    if (!raw) return {};
    try {
      var parsed = JSON.parse(raw);
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (e) {
      return {};
    }
  }

  function sfv1ResultsUrl(form, query) {
    var routes = sfv1Routes(form);
    var scope = (form && form.getAttribute('data-tb-scope')) || 'all';
    var route = routes[scope] || routes.all;
    if (!route || typeof route.action !== 'string') return '';
    try {
      var url = new URL(route.action, location.href);
      Object.keys(route.params || {}).forEach(function (k) { url.searchParams.set(k, String(route.params[k])); });
      url.searchParams.set(route.param || 'q', String(query || '').trim());
      return url.toString();
    } catch (e) {
      return '';
    }
  }

  function sfv1AllLink(wrap, query) {
    var panel = sfv1PanelOf(wrap);
    var link = panel && panel.querySelector('[data-tb-sfv1-all]');
    if (!link) return;
    var form = wrap.querySelector('form.tb-sfv1-search');
    var url = query ? sfv1ResultsUrl(form, query) : '';
    if (!url) {
      link.hidden = true;
      link.removeAttribute('href');
      return;
    }
    link.href = url;
    link.textContent = 'مشاهدهٔ همهٔ نتایج برای «' + query + '»';
    link.hidden = false;
  }

  function sfv1LiveItem(item) {
    var a = document.createElement('a');
    a.className = 'tb-sfv1-suggest-item';
    a.href = item.url;
    if (typeof item.image === 'string' && /^(https?:\/\/|\/)/i.test(item.image)) {
      var img = document.createElement('img');
      img.className = 'tb-sfv1-suggest-thumb';
      img.src = item.image;
      img.alt = '';
      img.loading = 'lazy';
      a.appendChild(img);
    }
    var text = document.createElement('span');
    text.className = 'tb-sfv1-suggest-text';
    var name = document.createElement('span');
    name.className = 'tb-sfv1-suggest-name';
    name.textContent = item.title || '';
    text.appendChild(name);
    var metaText = item.type === 'product' ? 'محصول' : item.type === 'post' ? 'مطلب' : '';
    if (metaText) {
      var meta = document.createElement('span');
      meta.className = 'tb-sfv1-suggest-meta';
      meta.textContent = metaText;
      text.appendChild(meta);
    }
    a.appendChild(text);
    return a;
  }

  function sfv1RunSuggest(wrap, query) {
    var form = wrap.querySelector('form.tb-sfv1-search');
    var panel = sfv1PanelOf(wrap);
    if (!form || !panel) return;
    var liveBox = panel.querySelector('[data-tb-sfv1-live]');
    var endpoint = form.getAttribute('data-tb-suggest') || '';
    if (!endpoint) {
      sfv1ShowState(wrap, 'static');
      sfv1Status(wrap, '');
      return;
    }
    if (wrap.__tbSfv1Controller) wrap.__tbSfv1Controller.abort();
    var controller = typeof AbortController === 'function' ? new AbortController() : null;
    wrap.__tbSfv1Controller = controller;
    sfv1ShowState(wrap, 'live');
    if (liveBox) liveBox.textContent = '';
    sfv1Status(wrap, 'در حال جستجو…');
    sfv1AllLink(wrap, '');
    var url;
    try {
      url = new URL(endpoint, location.href);
    } catch (e) {
      sfv1Status(wrap, 'جستجو در دسترس نیست؛ برای دیدن نتایج Enter را بزنید.');
      return;
    }
    url.searchParams.set('q', query);
    fetch(url.toString(), {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      signal: controller ? controller.signal : undefined
    })
      .then(function (res) { return res.ok ? res.json() : Promise.reject(res.status); })
      .then(function (body) {
        if (wrap.__tbSfv1Controller !== controller) return;
        var scope = form.getAttribute('data-tb-scope') || 'all';
        var want = scope === 'products' ? 'product' : scope === 'posts' ? 'post' : null;
        var items = (Array.isArray(body && body.items) ? body.items : []).filter(function (it) {
          return it && typeof it.title === 'string' && typeof it.url === 'string'
            && /^(https?:\/\/|\/)/i.test(it.url) && (!want || it.type === want);
        });
        if (!items.length) {
          sfv1Status(wrap, 'نتیجه‌ای برای «' + query + '» پیدا نشد.');
          return;
        }
        sfv1Status(wrap, items.length.toLocaleString('fa-IR') + ' پیشنهاد');
        items.forEach(function (it) { if (liveBox) liveBox.appendChild(sfv1LiveItem(it)); });
        sfv1AllLink(wrap, query);
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        if (wrap.__tbSfv1Controller !== controller) return;
        sfv1Status(wrap, 'پیشنهادها در دسترس نیست؛ برای دیدن نتایج Enter را بزنید.');
      });
  }

  ['focusin', 'click'].forEach(function (name) {
    document.addEventListener(name, function (event) {
      var target = event.target;
      if (!target || !target.closest) return;
      var submitBtn = name === 'click' && target.closest('.tb-sfv1-search-submit');
        if (submitBtn) {
        var submitWrap = submitBtn.closest('.tb-sfv1-search-wrap');
        if (submitWrap && (window.innerWidth <= 1023.98 || submitWrap.classList.contains('tb-sfv1-search-wrap--icon')) && !submitWrap.classList.contains('is-mobile-search-open')) {
          event.preventDefault();
          submitWrap.classList.add('is-mobile-search-open');
          sfv1OpenPanel(submitWrap);
          var mobileInput = submitWrap.querySelector('.tb-sfv1-search-input');
          if (mobileInput) mobileInput.focus();
          return;
        }
      }
      var input = target.closest('.tb-sfv1-search-input');
      if (input) {
        var wrap = input.closest('.tb-sfv1-search-wrap');
        if (wrap) sfv1OpenPanel(wrap);
        return;
      }
      if (!target.closest('.tb-sfv1-search-wrap')) {
        document.querySelectorAll('.tb-sfv1-search-wrap.is-suggest-open, .tb-sfv1-search-wrap.is-mobile-search-open').forEach(sfv1ClosePanel);
      }
    });
  });

  document.addEventListener('input', function (event) {
    var input = event.target && event.target.closest && event.target.closest('.tb-sfv1-search-input');
    if (!input) return;
    var wrap = input.closest('.tb-sfv1-search-wrap');
    if (!wrap) return;
    var q = (input.value || '').trim();
    sfv1OpenPanel(wrap);
    clearTimeout(sfv1SuggestTimer);
    if (q.length < 2) {
      if (wrap.__tbSfv1Controller) {
        wrap.__tbSfv1Controller.abort();
        wrap.__tbSfv1Controller = null;
      }
      sfv1ShowState(wrap, 'static');
      sfv1Status(wrap, '');
      sfv1AllLink(wrap, '');
      return;
    }
    sfv1SuggestTimer = setTimeout(function () { sfv1RunSuggest(wrap, q); }, 220);
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    var open = document.querySelector('.tb-sfv1-search-wrap.is-suggest-open');
    if (!open) return;
    sfv1ClosePanel(open);
    var input = open.querySelector('.tb-sfv1-search-input');
    if (input && input === document.activeElement) input.blur();
  });

  // Tabbing (or clicking) out of the search pill closes the attached panel;
  // moving focus to a result inside it keeps it open. A press inside the
  // panel (even on a non-focusable row such as the status text) must not
  // count as leaving: the input blurs before the click lands.
  document.addEventListener('pointerdown', function (event) {
    var target = event.target;
    if (!target || !target.closest) return;
    var wrap = target.closest('.tb-sfv1-search-wrap');
    if (!wrap) return;
    wrap.__tbSfv1Press = true;
    setTimeout(function () { wrap.__tbSfv1Press = false; }, 0);
  });
  document.addEventListener('focusout', function (event) {
    var input = event.target;
    if (!input || !input.closest || !input.closest('.tb-sfv1-search-wrap')) return;
    var wrap = input.closest('.tb-sfv1-search-wrap');
    if (wrap.__tbSfv1Press) return;
    var next = event.relatedTarget;
    if (next && wrap.contains(next)) return;
    if (wrap.classList.contains('is-suggest-open')) sfv1ClosePanel(wrap);
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.classList || !form.classList.contains('tb-sfv1-search')) return;
    var wrap = form.closest('.tb-sfv1-search-wrap');
    var input = form.querySelector('.tb-sfv1-search-input');
    if (wrap) sfv1ClosePanel(wrap);
    if (input && !(input.value || '').trim()) {
      event.preventDefault();
      if (wrap) {
        sfv1OpenPanel(wrap);
        sfv1ShowState(wrap, 'static');
      }
      input.focus();
    }
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAll);
  else initAll();
})(typeof window !== 'undefined' ? window : globalThis);

/* === Sanobar-Net Mega-Menu & Scroll Helpers === */
(function () {
  "use strict";
  // No DOM (the Node helper tests) — nothing to bind, like the block above.
  if (typeof document === 'undefined' || !document.addEventListener) return;
  if (typeof window !== 'undefined') {
    if (window.__tbCorpV1SiteHeaderBound) return;
    window.__tbCorpV1SiteHeaderBound = true;
  }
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


  // Corporate V1 (Pars Novin) header behavior.
  var CORP_FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])'
  ].join(',');
  var corpFocusEl = function (el) {
    if (!el || typeof el.focus !== 'function') return;
    try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
  };
  var corpIsVisible = function (el) {
    if (!el || el.nodeType !== 1) return false;
    var cs = window.getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden') return false;
    var r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0;
  };
  var corpGetFocusable = function (container) {
    if (!container) return [];
    var list = container.querySelectorAll(CORP_FOCUSABLE_SELECTOR);
    var out = [];
    for (var i = 0; i < list.length; i++) {
      if (corpIsVisible(list[i])) out.push(list[i]);
    }
    return out;
  };
  var corpSetBackgroundInert = function (drawer, active) {
    if (!drawer) return;
    if (!active) {
      var marked = document.querySelectorAll('[data-tb-corp-inert="1"]');
      for (var m = 0; m < marked.length; m++) {
        marked[m].removeAttribute('inert');
        marked[m].removeAttribute('data-tb-corp-inert');
      }
      return;
    }
    var node = drawer;
    while (node && node !== document.body && node.parentElement) {
      var parent = node.parentElement;
      var children = parent.children;
      for (var c = 0; c < children.length; c++) {
        var sibling = children[c];
        if (sibling === node) continue;
        var tag = sibling.tagName;
        if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'LINK' || tag === 'TEMPLATE') continue;
        if (!sibling.hasAttribute('inert')) {
          sibling.setAttribute('inert', '');
          sibling.setAttribute('data-tb-corp-inert', '1');
        }
      }
      node = parent;
    }
  };
  var corpFindVisibleBtn = function (root, sel) {
    var list = root.querySelectorAll(sel);
    for (var i = 0; i < list.length; i++) {
      if (corpIsVisible(list[i])) return list[i];
    }
    return list[0] || null;
  };
  var corpGetDrawerOpener = function (root) {
    if (root && root.__tbCorpDrawerOpener && document.contains(root.__tbCorpDrawerOpener)) {
      return root.__tbCorpDrawerOpener;
    }
    return root ? corpFindVisibleBtn(root, '[data-tb-corp-drawer-open]') : null;
  };
  var corpSyncClosedDrawers = function () {
    document.querySelectorAll('.tb-nav-header--corporate-v1 .tb-corp-drawer').forEach(function (drawer) {
      if (!drawer.classList.contains('is-open')) {
        drawer.setAttribute('aria-hidden', 'true');
        drawer.setAttribute('inert', '');
      } else {
        drawer.removeAttribute('inert');
      }
    });
  };
  var corpCloseDrawer = function (root, restoreFocus) {
    if (!root) return;
    var drawer = root.querySelector('.tb-corp-drawer');
    var btn = corpGetDrawerOpener(root);
    var wasOpen = !!(drawer && drawer.classList.contains('is-open'));
    corpSetBackgroundInert(drawer, false);
    if (drawer) {
      drawer.classList.remove('is-open');
      drawer.setAttribute('aria-hidden', 'true');
      drawer.setAttribute('inert', '');
    }
    if (btn) btn.setAttribute('aria-expanded', 'false');
    if (Object.prototype.hasOwnProperty.call(root.dataset, 'tbCorpOldOverflow')) {
      document.body.style.overflow = root.dataset.tbCorpOldOverflow;
      delete root.dataset.tbCorpOldOverflow;
    }
    root.classList.remove('tb-corp-drawer-open');
    if (restoreFocus && wasOpen && btn && document.contains(btn)) {
      corpFocusEl(btn);
      if (typeof requestAnimationFrame === 'function') {
        requestAnimationFrame(function () {
          if (document.contains(btn) && document.activeElement !== btn && corpIsVisible(btn)) {
            corpFocusEl(btn);
          }
        });
      }
    }
  };
  var corpOpenDrawer = function (root, openerBtn) {
    if (!root) return;
    var drawer = root.querySelector('.tb-corp-drawer');
    var btn = openerBtn || corpFindVisibleBtn(root, '[data-tb-corp-drawer-open]');
    root.__tbCorpDrawerOpener = btn || null;
    if (drawer) {
      drawer.removeAttribute('inert');
      drawer.classList.add('is-open');
      drawer.setAttribute('aria-hidden', 'false');
      root.dataset.tbCorpOldOverflow = document.body.style.overflow || '';
      document.body.style.overflow = 'hidden';
      corpSetBackgroundInert(drawer, true);
      var panel = drawer.querySelector('.tb-corp-drawer-panel') || drawer;
      var close = drawer.querySelector('.tb-corp-drawer-close');
      var focusTarget = close || corpGetFocusable(panel)[0] || null;
      if (focusTarget) {
        corpFocusEl(focusTarget);
        if (typeof requestAnimationFrame === 'function') {
          requestAnimationFrame(function () {
            if (drawer.classList.contains('is-open') && (!document.activeElement || !panel.contains(document.activeElement))) {
              corpFocusEl(focusTarget);
            }
          });
        }
        setTimeout(function () {
          if (drawer.classList.contains('is-open') && (!document.activeElement || !panel.contains(document.activeElement))) {
            corpFocusEl(focusTarget);
          }
        }, 40);
      }
    }
    if (btn) btn.setAttribute('aria-expanded', 'true');
    root.classList.add('tb-corp-drawer-open');
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', corpSyncClosedDrawers, { once: true });
  } else {
    corpSyncClosedDrawers();
  }
  var corpCloseSearch = function (root, restoreFocus) {
    if (!root) return;
    var panel = root.querySelector('.tb-corp-search');
    var btn = root.querySelector('[data-tb-corp-search-open]');
    var wasOpen = !!(panel && panel.classList.contains('is-open'));
    if (panel) {
      panel.classList.remove('is-open');
      panel.setAttribute('aria-hidden', 'true');
    }
    if (btn) btn.setAttribute('aria-expanded', 'false');
    if (restoreFocus && wasOpen && btn) {
      corpFocusEl(btn);
    }
  };
  var corpOpenSearch = function (root) {
    if (!root) return;
    var panel = root.querySelector('.tb-corp-search');
    var btn = root.querySelector('[data-tb-corp-search-open]');
    if (panel) {
      panel.classList.add('is-open');
      panel.setAttribute('aria-hidden', 'false');
      var input = panel.querySelector('input[type="search"], .tb-corp-search-input');
      if (input) {
        corpFocusEl(input);
        if (typeof requestAnimationFrame === 'function') {
          requestAnimationFrame(function () {
            if (panel.classList.contains('is-open') && document.activeElement !== input) {
              corpFocusEl(input);
            }
          });
        }
      }
    }
    if (btn) btn.setAttribute('aria-expanded', 'true');
  };

  document.addEventListener('click', function (event) {
    var t = event.target;
    if (!t || !t.closest) return;

    var openDrawer = t.closest('[data-tb-corp-drawer-open]');
    if (openDrawer) {
      var root = openDrawer.closest('.tb-nav-header--corporate-v1');
      if (root) { event.preventDefault(); corpOpenDrawer(root, openDrawer); }
      return;
    }
    var closeDrawer = t.closest('[data-tb-corp-drawer-close]');
    if (closeDrawer) {
      var root2 = closeDrawer.closest('.tb-nav-header--corporate-v1');
      if (root2) { event.preventDefault(); corpCloseDrawer(root2, true); }
      return;
    }
    var acc = t.closest('.tb-corp-drawer-acc-toggle');
    if (acc) {
      var group = acc.closest('.tb-corp-drawer-group');
      if (group) {
        event.preventDefault();
        var isOpen = group.classList.toggle('is-open');
        acc.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      }
      return;
    }
    var megaTrigger = t.closest('.tb-corp-nav-link.tb-mega-menu-trigger');
    if (megaTrigger) {
      var root = megaTrigger.closest('.tb-nav-header--corporate-v1');
      if (root) {
        event.preventDefault();
        var item = megaTrigger.closest('.tb-corp-nav-item');
        if (item) {
          var open = !item.classList.contains('tb-mega-open');
          root.querySelectorAll('.tb-corp-nav-item.tb-mega-open').forEach(function (el) {
            el.classList.remove('tb-mega-open');
            var trg = el.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
            if (trg) trg.setAttribute('aria-expanded', 'false');
          });
          item.classList.toggle('tb-mega-open', open);
          item.classList.toggle('tb-mega-suppress', !open);
          megaTrigger.setAttribute('aria-expanded', String(open));
        }
      }
      return;
    }
    var openSearch = t.closest('[data-tb-corp-search-open]');
    if (openSearch) {
      var root3 = openSearch.closest('.tb-nav-header--corporate-v1');
      if (root3) {
        event.preventDefault();
        var panel = root3.querySelector('.tb-corp-search');
        if (panel && panel.classList.contains('is-open')) corpCloseSearch(root3, true); else corpOpenSearch(root3);
      }
      return;
    }
    var closeSearch = t.closest('[data-tb-corp-search-close]');
    if (closeSearch) {
      var root4 = closeSearch.closest('.tb-nav-header--corporate-v1');
      if (root4) { event.preventDefault(); corpCloseSearch(root4, true); }
      return;
    }
    var drawerLink = t.closest('.tb-corp-drawer-panel a');
    if (drawerLink) {
      var root6 = drawerLink.closest('.tb-nav-header--corporate-v1');
      if (root6) corpCloseDrawer(root6);
      return;
    }
    var fill = t.closest('[data-tb-corp-search-fill]');
    if (fill) {
      var root5 = fill.closest('.tb-nav-header--corporate-v1');
      if (root5) {
        event.preventDefault();
        var input = root5.querySelector('.tb-corp-search-input');
        if (input) {
          input.value = fill.getAttribute('data-tb-corp-search-fill') || fill.textContent || '';
          try { input.focus({ preventScroll: true }); } catch (e) { input.focus(); }
        }
      }
      return;
    }
    // Clicking another nav item or outside closes any open corporate V1 mega menu.
    var clickedCorpItem = t.closest('.tb-corp-nav-item');
    document.querySelectorAll('.tb-corp-nav-item.tb-mega-open').forEach(function (el) {
      if (el !== clickedCorpItem) {
        el.classList.remove('tb-mega-open');
        var trg = el.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
        if (trg) trg.setAttribute('aria-expanded', 'false');
      }
    });
  });

  var isCorpTouchMenu = function () {
    return !window.matchMedia('(hover: hover) and (min-width: 1024px)').matches;
  };

  document.addEventListener('mouseover', function (event) {
    var item = event.target && event.target.closest && event.target.closest('.tb-nav-header--corporate-v1 .tb-corp-nav-item.tb-mega-menu-item');
    if (!item || isCorpTouchMenu() || item.classList.contains('tb-mega-suppress')) return;
    var trg = item.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
    if (trg) trg.setAttribute('aria-expanded', 'true');
  });

  document.addEventListener('mouseout', function (event) {
    var item = event.target && event.target.closest && event.target.closest('.tb-nav-header--corporate-v1 .tb-corp-nav-item.tb-mega-menu-item');
    if (!item || item.contains(event.relatedTarget)) return;
    item.classList.remove('tb-mega-suppress');
    if (!item.classList.contains('tb-mega-open')) {
      var trg = item.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
      if (trg) trg.setAttribute('aria-expanded', 'false');
    }
  });

  document.addEventListener('focusin', function (event) {
    var item = event.target && event.target.closest && event.target.closest('.tb-nav-header--corporate-v1 .tb-corp-nav-item.tb-mega-menu-item');
    if (!item || isCorpTouchMenu() || item.classList.contains('tb-mega-suppress')) return;
    var trg = item.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
    if (trg) trg.setAttribute('aria-expanded', 'true');
  });

  document.addEventListener('focusout', function (event) {
    var item = event.target && event.target.closest && event.target.closest('.tb-nav-header--corporate-v1 .tb-corp-nav-item.tb-mega-menu-item');
    if (!item || item.contains(event.relatedTarget)) return;
    item.classList.remove('tb-mega-suppress');
    item.classList.remove('tb-mega-open');
    var trg = item.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
    if (trg) trg.setAttribute('aria-expanded', 'false');
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Tab') {
      var openCorpDrawer = document.querySelector('.tb-nav-header--corporate-v1 .tb-corp-drawer.is-open');
      if (openCorpDrawer) {
        var trapPanel = openCorpDrawer.querySelector('.tb-corp-drawer-panel') || openCorpDrawer;
        var trapItems = corpGetFocusable(trapPanel);
        if (!trapItems.length) {
          event.preventDefault();
          return;
        }
        var trapFirst = trapItems[0];
        var trapLast = trapItems[trapItems.length - 1];
        var trapActive = document.activeElement;
        if (!trapPanel.contains(trapActive)) {
          event.preventDefault();
          corpFocusEl(event.shiftKey ? trapLast : trapFirst);
        } else if (event.shiftKey && trapActive === trapFirst) {
          event.preventDefault();
          corpFocusEl(trapLast);
        } else if (!event.shiftKey && trapActive === trapLast) {
          event.preventDefault();
          corpFocusEl(trapFirst);
        }
        return;
      }
    }
    if (event.key === ' ' || event.key === 'Spacebar') {
      var spaceEl = document.activeElement;
      if (spaceEl && spaceEl.matches && spaceEl.matches('.tb-nav-header--corporate-v1 .tb-corp-nav-link.tb-mega-menu-trigger')) {
        event.preventDefault();
        spaceEl.click();
        return;
      }
    }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      var activeEl = document.activeElement;
      var corpItem = activeEl && activeEl.closest && activeEl.closest('.tb-nav-header--corporate-v1 .tb-corp-nav-item');
      if (corpItem) {
        var corpTrigger = corpItem.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
        var corpLinks = Array.prototype.slice.call(corpItem.querySelectorAll('.tb-corp-mega a[href]'));
        if (event.key === 'ArrowDown' && activeEl === corpTrigger && corpLinks.length) {
          event.preventDefault();
          corpItem.classList.remove('tb-mega-suppress');
          corpItem.classList.add('tb-mega-open');
          corpTrigger.setAttribute('aria-expanded', 'true');
          corpLinks[0].focus();
        } else if (corpLinks.length && activeEl !== corpTrigger) {
          var idx = corpLinks.indexOf(activeEl);
          if (idx !== -1) {
            event.preventDefault();
            if (event.key === 'ArrowUp' && idx === 0) corpTrigger && corpTrigger.focus();
            else corpLinks[Math.max(0, Math.min(corpLinks.length - 1, idx + (event.key === 'ArrowDown' ? 1 : -1)))].focus();
          }
        }
      }
      return;
    }
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.tb-nav-header--corporate-v1').forEach(function (root) {
      var drawerOpen = root.querySelector('.tb-corp-drawer.is-open');
      if (drawerOpen) {
        event.preventDefault();
        corpCloseDrawer(root, true);
        return;
      }
      var searchPanel = root.querySelector('.tb-corp-search.is-open');
      if (searchPanel) {
        var searchBtn = root.querySelector('[data-tb-corp-search-open]');
        var restoreSearchFocus = searchPanel.contains(document.activeElement) || document.activeElement === searchBtn;
        corpCloseSearch(root, restoreSearchFocus);
      }
      root.querySelectorAll('.tb-corp-nav-item.tb-mega-open, .tb-corp-nav-item:focus-within').forEach(function (el) {
        el.classList.remove('tb-mega-open');
        el.classList.add('tb-mega-suppress');
        var trg = el.querySelector('.tb-corp-nav-link.tb-mega-menu-trigger');
        if (trg) {
          trg.setAttribute('aria-expanded', 'false');
          if (el.contains(document.activeElement)) trg.focus();
        }
      });
    });
  });

  var corpSuggestTimer = null;
  var corpSetSuggestState = function (panel, showLive) {
    if (!panel) return;
    var staticBox = panel.querySelector('.tb-corp-search-suggest');
    var liveBox = panel.querySelector('[data-tb-corp-live]');
    if (staticBox) staticBox.hidden = !!showLive;
    if (liveBox) liveBox.hidden = !showLive;
  };
  var corpRunSuggest = function (panel, form, query) {
    var liveBox = panel.querySelector('[data-tb-corp-live]');
    var status = panel.querySelector('[data-tb-corp-status]');
    var results = panel.querySelector('[data-tb-corp-results]');
    var allLink = panel.querySelector('[data-tb-corp-all]');
    var endpoint = form.getAttribute('data-tb-suggest') || '';
    if (!liveBox || !endpoint) {
      corpSetSuggestState(panel, false);
      return;
    }
    if (panel.__tbCorpController) panel.__tbCorpController.abort();
    var controller = typeof AbortController === 'function' ? new AbortController() : null;
    panel.__tbCorpController = controller;
    corpSetSuggestState(panel, true);
    if (results) results.textContent = '';
    if (allLink) { allLink.hidden = true; allLink.removeAttribute('href'); }
    if (status) { status.textContent = 'در حال جستجو…'; status.hidden = false; }
    var url;
    try { url = new URL(endpoint, location.href); } catch (e) {
      if (status) { status.textContent = 'برای دیدن نتایج Enter را بزنید.'; status.hidden = false; }
      return;
    }
    url.searchParams.set('q', query);
    fetch(url.toString(), {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      signal: controller ? controller.signal : undefined
    })
      .then(function (res) { return res.ok ? res.json() : Promise.reject(res.status); })
      .then(function (body) {
        if (panel.__tbCorpController !== controller) return;
        var scope = form.getAttribute('data-tb-scope') || 'all';
        var want = scope === 'products' ? 'product' : scope === 'posts' ? 'post' : null;
        var items = (Array.isArray(body && body.items) ? body.items : []).filter(function (it) {
          return it && typeof it.title === 'string' && typeof it.url === 'string'
            && /^(https?:\/\/|\/)/i.test(it.url) && (!want || it.type === want);
        });
        if (!items.length) {
          if (status) { status.textContent = 'نتیجه‌ای برای «' + query + '» پیدا نشد.'; status.hidden = false; }
          return;
        }
        if (status) { status.textContent = items.length.toLocaleString('fa-IR') + ' پیشنهاد'; status.hidden = false; }
        items.forEach(function (it) {
          if (!results) return;
          var a = document.createElement('a');
          a.className = 'tb-corp-search-result';
          a.href = it.url;
          if (typeof it.image === 'string' && /^(https?:\/\/|\/)/i.test(it.image)) {
            var img = document.createElement('img');
            img.src = it.image;
            img.alt = '';
            img.loading = 'lazy';
            a.appendChild(img);
          }
          var copy = document.createElement('span');
          var title = document.createElement('span');
          title.className = 'tb-corp-search-result-name';
          title.textContent = it.title;
          copy.appendChild(title);
          var metaText = it.type === 'product' ? 'محصول' : it.type === 'post' ? 'مطلب' : '';
          if (metaText) {
            var meta = document.createElement('span');
            meta.className = 'tb-corp-search-result-meta';
            meta.textContent = metaText;
            copy.appendChild(meta);
          }
          a.appendChild(copy);
          results.appendChild(a);
        });
        if (allLink) {
          var rawRoutes = form.getAttribute('data-tb-search');
          try {
            var routes = rawRoutes ? JSON.parse(rawRoutes) : {};
            var route = routes[scope] || routes.all;
            if (route && typeof route.action === 'string') {
              var resUrl = new URL(route.action, location.href);
              Object.keys(route.params || {}).forEach(function (k) { resUrl.searchParams.set(k, String(route.params[k])); });
              resUrl.searchParams.set(route.param || 'q', query);
              allLink.href = resUrl.toString();
              allLink.textContent = 'مشاهدهٔ همهٔ نتایج برای «' + query + '»';
              allLink.hidden = false;
            }
          } catch (e) {}
        }
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        if (panel.__tbCorpController !== controller) return;
        if (status) { status.textContent = 'برای دیدن نتایج Enter را بزنید.'; status.hidden = false; }
      });
  };
  document.addEventListener('input', function (event) {
    var input = event.target && event.target.closest && event.target.closest('.tb-corp-search-input');
    if (!input) return;
    var panel = input.closest('.tb-corp-search');
    var form = input.closest('.tb-corp-search-form');
    if (!panel || !form) return;
    var q = (input.value || '').trim();
    clearTimeout(corpSuggestTimer);
    if (q.length < 2) {
      if (panel.__tbCorpController) { panel.__tbCorpController.abort(); panel.__tbCorpController = null; }
      corpSetSuggestState(panel, false);
      return;
    }
    corpSuggestTimer = setTimeout(function () { corpRunSuggest(panel, form, q); }, 220);
  });

  var corpSyncScrolled = function () {
    var y = window.scrollY || window.pageYOffset || 0;
    document.querySelectorAll('.tb-nav-header--corporate-v1').forEach(function (root) {
      var flags = (root.getAttribute('data-tb-header') || '').split(/\s+/);
      var scrolled = flags.indexOf('sticky') !== -1 && y > 12;
      root.classList.toggle('tb-corp-scrolled', scrolled);
      var drawer = root.querySelector('.tb-corp-drawer');
      if (window.innerWidth > 1023 && drawer && drawer.classList.contains('is-open')) corpCloseDrawer(root);
    });
  };
  window.addEventListener('resize', corpSyncScrolled, { passive: true });
  window.addEventListener('scroll', corpSyncScrolled, { passive: true });
  window.addEventListener('load', corpSyncScrolled);
  if (document.readyState !== 'loading') corpSyncScrolled();

})();