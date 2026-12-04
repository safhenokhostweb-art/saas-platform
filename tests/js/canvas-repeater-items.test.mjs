import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// ADR-091: the Content tab's repeater renders with x-for, which is only safe
// over a real array of item objects. A converted header can store social_links
// as a JSON string, a scalar list or an associative array (which serialises to
// a JSON *object*); anything but a plain array threw during render and took the
// whole Content tab down with it.
const runtime = '../../packages/saas-platform/modules/theme-runtime/resources/js/';
const context = vm.createContext({ window: {}, Math, Number, String, Object, Array, Set, Map, JSON });
vm.runInContext(fs.readFileSync(new URL(runtime + 'canvas-color.js', import.meta.url), 'utf8'), context);
vm.runInContext(fs.readFileSync(new URL(runtime + 'canvas-controls.js', import.meta.url), 'utf8'), context);
const C = context.window.CanvasControls;
const plain = (v) => JSON.parse(JSON.stringify(v));

// The shape the header registry actually publishes for social_links.
const socialDef = {
  type: 'repeater',
  fields: {
    url: { control: 'link', default: '#' },
    label: { control: 'text', default: '' },
    network: { control: 'select', default: 'auto' },
    custom_color: { control: 'color', default: '' },
  },
};

test('repeater items: an empty or missing prop is an empty array', () => {
  assert.deepEqual(plain(C.repeaterItems(undefined, socialDef)), []);
  assert.deepEqual(plain(C.repeaterItems(null, socialDef)), []);
  assert.deepEqual(plain(C.repeaterItems('', socialDef)), []);
  assert.deepEqual(plain(C.repeaterItems([], socialDef)), []);
});

test('repeater items: a JSON string is parsed, a broken one is empty (never throws)', () => {
  assert.equal(C.repeaterItems('[{"url":"https://t.me/x"}]', socialDef).length, 1);
  assert.deepEqual(plain(C.repeaterItems('{not json', socialDef)), []);
  assert.deepEqual(plain(C.repeaterItems('"scalar"', socialDef)), []);
});

test('repeater items: an associative array (JSON object) becomes an indexed list', () => {
  // PHP ['a' => [...], 'b' => [...]] serialises exactly like this.
  const keyed = { first: { url: 'https://instagram.com/x', label: 'اینستاگرام' }, second: { url: 'https://t.me/x', label: 'تلگرام' } };
  const items = plain(C.repeaterItems(keyed, socialDef));
  assert.equal(Array.isArray(items), true);
  assert.equal(items.length, 2);
  assert.equal(items[0].label, 'اینستاگرام');
  assert.equal(items[1].label, 'تلگرام');
  // and it survives a JSON round trip as an array, which x-for can iterate
  assert.equal(Array.isArray(JSON.parse(JSON.stringify(items))), true);
});

test('repeater items: every item carries the schema defaults, so no control reads undefined', () => {
  const items = plain(C.repeaterItems([{ url: 'https://eitaa.com/x' }], socialDef));
  assert.equal(items.length, 1);
  assert.equal(items[0].url, 'https://eitaa.com/x');
  assert.equal(items[0].label, '');
  assert.equal(items[0].network, 'auto', 'the network select has a real default');
  assert.equal(items[0].custom_color, '');
  Object.values(items[0]).forEach((v) => assert.notEqual(v, undefined));
});

test('repeater items: scalar items and non-objects never reach the loop as scalars', () => {
  const items = plain(C.repeaterItems(['a', 2, null, ['nested'], 'b'], socialDef));
  assert.equal(items.length, 5);
  items.forEach((item) => assert.equal(typeof item, 'object'));
  assert.equal(items[0].url, 'a', 'a legacy scalar becomes {firstField: value}');
  assert.equal(items[1].url, 2);
  assert.equal(items[2].url, '#', 'null becomes an all-default item');
});

test('repeater items: an added item keeps its identity and unknown keys', () => {
  const items = plain(C.repeaterItems([{ _id: 'item_abc', url: '#', extra: 'keep' }], socialDef));
  assert.equal(items[0]._id, 'item_abc');
  assert.equal(items[0].extra, 'keep');
});

test('repeater item keys are stable and never mutate the item', () => {
  const withId = { _id: 'item_abc' };
  assert.equal(C.repeaterItemKey(withId, 0), 'item_abc');
  assert.equal(C.repeaterItemKey({ _uid: 'item_uid' }, 0), 'item_uid');
  assert.equal(C.repeaterItemKey({}, 3), 'legacy-3');
  assert.equal(C.repeaterItemKey(null, 4), 'legacy-4');
  assert.equal(C.repeaterItemKey({ _id: 'bad id!' }, 5), 'legacy-5', 'an unsafe id falls back to the index');
  assert.deepEqual(Object.keys(withId), ['_id'], 'the key helper does not stamp ids');
});

test('the editor mixin exposes the normalized list for the active tab', () => {
  const mixin = C.editorMixin();
  const component = {
    ...mixin,
    selectedTab: 'content',
    activeBreakpoint: 'desktop',
    selectedBlock: { props: { social_links: { a: { url: '#', label: 'x' } } } },
    selectedSchema: { social_links: socialDef },
  };
  const items = plain(component.repeaterItems('social_links'));
  assert.equal(items.length, 1);
  assert.equal(items[0].network, 'auto');
});
