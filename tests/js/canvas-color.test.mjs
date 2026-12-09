import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Phase 11 tests for CanvasColor
const source = fs.readFileSync(new URL('../../packages/saas-platform/modules/theme-runtime/resources/js/canvas-color.js', import.meta.url), 'utf8');
const context = vm.createContext({ window: {}, Math, Number, String });
vm.runInContext(source, context);
const C = context.window.CanvasColor;

const theme = C.palette({ primary_color: '#e11d48', secondary_color: '#0d9488' });

test('the palette resolves theme colours and falls back to the token defaults', () => {
  const byToken = Object.fromEntries(theme.map((t) => [t.token, t.value]));
  assert.equal(byToken.primary, '#e11d48');
  assert.equal(byToken.secondary, '#0d9488');
  assert.equal(byToken.background, '#ffffff');
  assert.equal(byToken['text-muted'], '#4b5563');
  assert.equal(theme.find((t) => t.token === 'primary').css, 'var(--tb-primary, #4f46e5)');
});

test('a swatch follows the theme and keeps its alpha as color-mix', () => {
  assert.equal(C.swatch('primary', 100), 'var(--tb-primary, #4f46e5)');
  assert.equal(C.swatch('primary', 40), 'color-mix(in srgb, var(--tb-primary, #4f46e5) 40%, transparent)');
  assert.equal(C.swatch('unknown', 100), '');
});

test('a fixed colour becomes rgba() below full opacity', () => {
  assert.equal(C.fixed('#0EA5E9', 100), '#0ea5e9');
  assert.equal(C.fixed('#0ea5e9', 25), 'rgba(14, 165, 233, 0.25)');
  assert.equal(C.fixed('#abc', 50), 'rgba(170, 187, 204, 0.5)');
  assert.equal(C.fixed('red', 50), '');
});

test('parse reads every stored shape', () => {
  const t = C.parse('color-mix(in srgb, var(--tb-primary, #4f46e5) 40%, transparent)', theme);
  assert.deepEqual({ ...t }, { kind: 'token', token: 'primary', hex: '#e11d48', alpha: 40 });
  assert.deepEqual({ ...C.parse('var(--tb-secondary)', theme) }, { kind: 'token', token: 'secondary', hex: '#0d9488', alpha: 100 });
  assert.deepEqual({ ...C.parse('rgba(14, 165, 233, 0.25)', theme) }, { kind: 'rgba', token: null, hex: '#0ea5e9', alpha: 25 });
  assert.deepEqual({ ...C.parse('#0ea5e980', theme) }, { kind: 'hex', token: null, hex: '#0ea5e9', alpha: 50 });
  assert.equal(C.parse('transparent', theme).kind, 'transparent');
  assert.equal(C.parse('', theme).kind, 'empty');
  assert.equal(C.parse('primary', theme).kind, 'other');
});

test('withAlpha keeps the kind of value', () => {
  assert.equal(C.withAlpha('var(--tb-primary, #4f46e5)', 60, theme), 'color-mix(in srgb, var(--tb-primary, #4f46e5) 60%, transparent)');
  assert.equal(C.withAlpha('color-mix(in srgb, var(--tb-primary, #4f46e5) 60%, transparent)', 100, theme), 'var(--tb-primary, #4f46e5)');
  assert.equal(C.withAlpha('#0ea5e9', 30, theme), 'rgba(14, 165, 233, 0.3)');
  assert.equal(C.withAlpha('rgba(14, 165, 233, 0.3)', 100, theme), '#0ea5e9');
  assert.equal(C.withAlpha('transparent', 50, theme), 'transparent');
});

test('preview and input values resolve swatches against the theme', () => {
  assert.equal(C.previewCss('color-mix(in srgb, var(--tb-primary, #4f46e5) 50%, transparent)', theme), 'rgba(225, 29, 72, 0.5)');
  assert.equal(C.previewCss('transparent', theme), 'transparent');
  assert.equal(C.inputHex('var(--tb-primary, #4f46e5)', theme), '#e11d48');
  assert.equal(C.inputHex('primary', theme, '#123456'), '#123456');
  assert.equal(C.inputHex('', theme), '#000000');
});

test('isCssColor recognises every colour shape an authored stylesheet can declare', () => {
  for (const v of [
    '#fff', '#166a74', '#166a74cc',
    'rgb(10, 20, 30)', 'rgba(10, 20, 30, 0.5)', 'rgb(10 20 30 / 50%)',
    'hsl(180 50% 50%)', 'hsla(180, 50%, 50%, 0.4)', 'hwb(180 10% 10%)',
    'oklch(70% 0.1 180)', 'oklab(0.7 0.1 -0.1)', 'lab(60% 10 -20)', 'lch(60% 30 180)',
    'color-mix(in srgb, var(--turquoise-700) 40%, transparent)',
    'var(--turquoise-700)', 'var(--turquoise-700, #166a74)',
    'transparent', 'currentColor',
  ]) assert.equal(C.isCssColor(v), true, v);
  for (const v of ['', '12px', '1rem 2rem', 'Vazirmatn, sans-serif', 'url(x.png)', 'none', 0, null, undefined]) {
    assert.equal(C.isCssColor(v), false, String(v));
  }
});

test('resolveToHex answers DOM-free when parse already knows the colour', () => {
  assert.equal(C.resolveToHex('#aabbcc'), '#aabbcc');
  assert.equal(C.resolveToHex('#ABC'), '#aabbcc');
  assert.equal(C.resolveToHex('rgba(10, 20, 30, 0.5)'), '#0a141e');
  assert.equal(C.resolveToHex('var(--tb-primary, #4f46e5)'), '#4f46e5');
});

test('resolveToHex falls back without a document (Node) for engine-only colours', () => {
  assert.equal(C.resolveToHex('oklch(70% 0.1 180)', '#123456'), '#123456');
  assert.equal(C.resolveToHex('color-mix(in oklch, red, blue)', '#654321'), '#654321');
  assert.equal(C.resolveToHex('var(--turquoise-700)', '#ffffff'), '#ffffff');
  assert.equal(C.resolveToHex('hsl(180 50% 50%)'), '#000000');
  assert.equal(C.resolveToHex('transparent', '#abcdef'), '#abcdef');
});

test('resolveToHex never throws on invalid input and honours the fallback', () => {
  assert.equal(C.resolveToHex('', '#abcdef'), '#abcdef');
  assert.equal(C.resolveToHex(null, '#abcdef'), '#abcdef');
  assert.equal(C.resolveToHex(123, '#abcdef'), '#abcdef');
  assert.equal(C.resolveToHex('oklch(70% 0.1 180)', 'nope'), '#000000');
  assert.equal(C.resolveToHex('oklch(70% 0.1 180)', '#123456', { nodeType: 1 }), '#123456');
});

test('replaceColorInExpression keeps oklch / oklab / lab / lch wrappers via relative colour syntax', () => {
  assert.equal(C.replaceColorInExpression('oklch(70% 0.1 180)', '#ff8800'), 'oklch(from #ff8800 l c h)');
  assert.equal(C.replaceColorInExpression('oklch(70% 0.1 180 / 0.6)', '#ff8800'), 'oklch(from #ff8800 l c h / 0.6)');
  assert.equal(C.replaceColorInExpression('oklch(from #166a74 l c h / 40%)', '#ff8800'), 'oklch(from #ff8800 l c h / 40%)');
  assert.equal(C.replaceColorInExpression('oklab(0.7 0.1 -0.1)', '#ff8800'), 'oklab(from #ff8800 l a b)');
  assert.equal(C.replaceColorInExpression('lab(60% 10 -20 / 0.5)', '#ff8800'), 'lab(from #ff8800 l a b / 0.5)');
  assert.equal(C.replaceColorInExpression('lch(60% 30 180)', '#ff8800'), 'lch(from #ff8800 l c h)');
});

test('replaceColorInExpression keeps the color-mix() space, percentages and second colour', () => {
  assert.equal(
    C.replaceColorInExpression('color-mix(in srgb, var(--turquoise-700) 40%, transparent)', '#ff8800'),
    'color-mix(in srgb, #ff8800 40%, transparent)'
  );
  assert.equal(
    C.replaceColorInExpression('color-mix(in oklch, #166a74 60%, #fff)', '#ff8800'),
    'color-mix(in oklch, #ff8800 60%, #fff)'
  );
  assert.equal(
    C.replaceColorInExpression('color-mix(in oklch, #166a74, #fff 30%)', '#ff8800'),
    'color-mix(in oklch, #ff8800, #fff 30%)'
  );
  assert.equal(
    C.replaceColorInExpression('color-mix(in srgb, oklch(70% 0.1 180) 25%, rgba(0,0,0,.2))', '#ff8800'),
    'color-mix(in srgb, #ff8800 25%, rgba(0,0,0,.2))'
  );
});

test('replaceColorInExpression turns a var() reference into the picked hex so the change is visible', () => {
  assert.equal(C.replaceColorInExpression('var(--turquoise-700)', '#ff8800'), '#ff8800');
  assert.equal(C.replaceColorInExpression('var(--turquoise-700, #166a74)', '#ff8800'), '#ff8800');
});

test('replaceColorInExpression keeps alpha for rgb()/rgba() in both syntaxes', () => {
  assert.equal(C.replaceColorInExpression('rgba(10, 20, 30, 0.5)', '#ff8800'), 'rgba(255, 136, 0, 0.5)');
  assert.equal(C.replaceColorInExpression('rgb(10, 20, 30)', '#ff8800'), 'rgb(255, 136, 0)');
  assert.equal(C.replaceColorInExpression('rgb(10 20 30 / 50%)', '#ff8800'), 'rgb(255 136 0 / 50%)');
  assert.equal(C.replaceColorInExpression('rgb(10 20 30)', '#ff8800'), 'rgb(255 136 0)');
});

test('replaceColorInExpression converts hsl()/hwb() to the equivalent rgb() and keeps alpha', () => {
  assert.equal(C.replaceColorInExpression('hsl(180 50% 50%)', '#ff8800'), 'rgb(255, 136, 0)');
  assert.equal(C.replaceColorInExpression('hsla(180, 50%, 50%, 0.4)', '#ff8800'), 'rgba(255, 136, 0, 0.4)');
  assert.equal(C.replaceColorInExpression('hsl(180 50% 50% / 40%)', '#ff8800'), 'rgba(255, 136, 0, 40%)');
  assert.equal(C.replaceColorInExpression('hwb(180 10% 10%)', '#ff8800'), 'rgb(255, 136, 0)');
});

test('replaceColorInExpression falls through to the new hex for plain or unknown values', () => {
  assert.equal(C.replaceColorInExpression('#aabbcc', '#ff8800'), '#ff8800');
  assert.equal(C.replaceColorInExpression('#aabbccdd', '#ff8800'), '#ff8800');
  assert.equal(C.replaceColorInExpression('', '#ff8800'), '#ff8800');
  assert.equal(C.replaceColorInExpression('turquoise', '#ff8800'), '#ff8800');
  assert.equal(C.replaceColorInExpression('transparent', '#ff8800'), '#ff8800');
});

test('replaceColorInExpression refuses an invalid hex and returns the original untouched', () => {
  assert.equal(C.replaceColorInExpression('oklch(70% 0.1 180)', 'not-a-color'), 'oklch(70% 0.1 180)');
  assert.equal(C.replaceColorInExpression('var(--x)', '#zzzzzz'), 'var(--x)');
  assert.equal(C.replaceColorInExpression('rgba(1,2,3,.5)', ''), 'rgba(1,2,3,.5)');
});
