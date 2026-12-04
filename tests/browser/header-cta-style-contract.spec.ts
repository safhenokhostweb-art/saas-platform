import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

// ADR-091 — the one regression a pure PHP assertion cannot prove: a converted
// header pins its authored CTA rules in a style block scoped under its own id,
// and an id selector outranks the shared header sheet. These tests load the
// real stylesheet into a browser, inject exactly that imported rule, and read
// the computed style after a Style-tab value changes. If the shared rules were
// not gated/!important the custom rule would win and every assertion fails.
const css = fs.readFileSync(
  path.resolve(process.cwd(), 'packages/saas-platform/modules/theme-runtime/resources/css/theme-runtime-header.css'),
  'utf8',
);

const modernCss = fs.readFileSync(
  path.resolve(process.cwd(), 'packages/saas-platform/modules/theme-runtime/resources/js/blocks/header-modern/header-modern.css'),
  'utf8',
);

const importedRule = `#h .tb-nav-header-cta {
  background: #4f46e5;
  color: #ffffff;
  padding: 12px 32px;
  margin: 8px 20px 16px 12px;
  border-radius: 16px;
  border: 2px solid #a5b4fc;
}`;

function html(set: string, vars: string): string {
  return `<!doctype html><html><head>
    <style>${css}</style>
    <style>${importedRule}</style>
    <style>*{transition:none!important;animation:none!important;}</style>
  </head><body>
    <div id="h" class="tb-nav-header" data-tb-hdr-set="${set}" style="${vars}">
      <div class="tb-nav-header-root">
        <a class="tb-btn tb-btn-primary tb-nav-header-cta" href="/start">try free</a>
      </div>
    </div>
  </body></html>`;
}

async function styleOf(page: import('@playwright/test').Page) {
  return page.locator('.tb-nav-header-cta').evaluate((el) => {
    const s = getComputedStyle(el);
    return {
      background: s.backgroundColor,
      backgroundImage: s.backgroundImage,
      color: s.color,
      paddingTop: s.paddingTop,
      paddingLeft: s.paddingLeft,
      marginTop: s.marginTop,
      marginLeft: s.marginLeft,
      marginRight: s.marginRight,
      radius: s.borderRadius,
      borderWidth: s.borderTopWidth,
      borderColor: s.borderTopColor,
    };
  });
}

test('the Style tab wins over the imported CTA custom_css', async ({ page }) => {
  await page.setContent(html(
    'cta-bg cta-color cta-pad-inline cta-pad-block cta-radius cta-border-w cta-border-c cta-mt cta-mb cta-ms cta-me',
    '--tb-hdr-cta-bg:#10b981;--tb-hdr-cta-color:#111827;--tb-hdr-cta-pad-inline:10px;--tb-hdr-cta-pad-block:4px;--tb-hdr-cta-radius:2px;--tb-hdr-cta-border-w:5px;--tb-hdr-cta-border-c:#ef4444;--tb-hdr-cta-mt:1px;--tb-hdr-cta-mb:2px;--tb-hdr-cta-ms:24px;--tb-hdr-cta-me:6px;',
  ));

  const s = await styleOf(page);
  expect(s.background).toBe('rgb(16, 185, 129)');
  expect(s.color).toBe('rgb(17, 24, 39)');
  expect(s.paddingTop).toBe('4px');
  expect(s.paddingLeft).toBe('10px');
  expect(s.marginTop).toBe('1px');
  // The shared header root is RTL, so inline-start is the right side.
  expect(s.marginRight).toBe('24px');
  expect(s.marginLeft).toBe('6px');
  expect(s.radius).toBe('2px');
  expect(s.borderWidth).toBe('5px');
  expect(s.borderColor).toBe('rgb(239, 68, 68)');
});

test('the hover controls win over the imported CTA :hover rule', async ({ page }) => {
  await page.setContent(html(
    'cta-bg-hover cta-color-hover',
    '--tb-hdr-cta-bg-hover:#0ea5e9;--tb-hdr-cta-color-hover:#fde68a;',
  ).replace('</head>', '<style>#h .tb-nav-header-cta:hover { background: #111827; color: #ffffff; }</style></head>'));

  await page.hover('.tb-nav-header-cta');
  const s = await styleOf(page);
  expect(s.background).toBe('rgb(14, 165, 233)');
  expect(s.color).toBe('rgb(253, 230, 138)');
});

test('two gradient stops paint a gradient over the imported flat background', async ({ page }) => {
  await page.setContent(html(
    'cta-bg-start cta-bg-end',
    '--tb-hdr-cta-bg-start:#0ea5e9;--tb-hdr-cta-bg-end:#8b5cf6;',
  ));

  const s = await styleOf(page);
  expect(s.backgroundImage).toContain('linear-gradient');
  expect(s.backgroundImage).toContain('rgb(14, 165, 233)');
  expect(s.backgroundImage).toContain('rgb(139, 92, 246)');
});

test('the modern skin CTA follows the same Style-tab controls', async ({ page }) => {
  await page.setContent(`<!doctype html><html><head>
    <style>${css}</style>
    <style>${modernCss}</style>
    <style>*{transition:none!important;animation:none!important;}</style>
  </head><body>
    <div id="h" class="tb-nav-header" data-tb-hdr-set="cta-bg cta-color cta-radius cta-pad-inline cta-pad-block" style="--tb-hdr-cta-bg:#10b981;--tb-hdr-cta-color:#111827;--tb-hdr-cta-radius:3px;--tb-hdr-cta-pad-inline:7px;--tb-hdr-cta-pad-block:5px;">
      <div class="tb-nav-header-root tb-header-modern">
        <a class="tb-header-modern__cta" href="/start">try free</a>
      </div>
    </div>
  </body></html>`);

  const s = await page.locator('.tb-header-modern__cta').evaluate((el) => {
    const cs = getComputedStyle(el);
    return { bg: cs.backgroundColor, color: cs.color, radius: cs.borderRadius, padX: cs.paddingLeft, padY: cs.paddingTop };
  });
  expect(s.bg).toBe('rgb(16, 185, 129)');
  expect(s.color).toBe('rgb(17, 24, 39)');
  expect(s.radius).toBe('3px');
  expect(s.padX).toBe('7px');
  expect(s.padY).toBe('5px');
});
