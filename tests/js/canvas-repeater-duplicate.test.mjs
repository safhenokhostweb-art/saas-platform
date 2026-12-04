import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// ADR-091 regression: duplicating a repeater item used to keep the source's
// identity keys. The tenant editor keys Alpine's x-for off `_uid`, so the copy
// produced two identical keys, the loop threw, and the whole Content tab
// emptied — after which the add button appeared dead. The shared clone helper
// must refresh both keys for the root and every nested item that had one.
const runtime = '../../packages/saas-platform/modules/theme-runtime/resources/js/';
const context = vm.createContext({ window: {}, Math, Number, String, Object, Array, Set, Map, JSON, Date });
vm.runInContext(fs.readFileSync(new URL(runtime + 'canvas-color.js', import.meta.url), 'utf8'), context);
vm.runInContext(fs.readFileSync(new URL(runtime + 'canvas-controls.js', import.meta.url), 'utf8'), context);
const C = context.window.CanvasControls;

const socialDef = {
  type: 'repeater',
  fields: {
    url: { control: 'link', default: '#' },
    label: { control: 'text', default: '' },
    network: { control: 'select', default: 'auto' },
    custom_color: { control: 'color', default: '' },
  },
};

test('duplicate: a copied item never shares an x-for key with its source', () => {
  const source = { _id: 'item_a', _uid: 'item_a', url: '#', label: 'x', network: 'auto', custom_color: '' };
  const copy = C.cloneRepeaterItem(source, () => 'item_b');

  assert.notEqual(C.repeaterItemKey(copy, 1), C.repeaterItemKey(source, 0));
  assert.equal(copy._id, 'item_b');
  assert.equal(copy._uid, 'item_b');
  assert.equal(copy.url, '#', 'the content is preserved');
  assert.equal(source._id, 'item_a', 'the source is never mutated');
  assert.equal(source._uid, 'item_a');
});

test('duplicate: a legacy item with only _uid gets both keys refreshed', () => {
  const source = { _uid: 'legacy_uid', url: 'https://t.me/x', network: 'telegram' };
  const copy = C.cloneRepeaterItem(source, () => 'item_new');

  assert.equal(copy._id, 'item_new');
  assert.equal(copy._uid, 'item_new');
  assert.notEqual(C.repeaterItemKey(copy, 1), C.repeaterItemKey(source, 0));
});

test('duplicate: nested repeater items get fresh identities too', () => {
  const source = {
    _id: 'parent_a', _uid: 'parent_a', title: 'menu',
    links: [
      { _id: 'child_a', _uid: 'child_a', url: '/a' },
      { _id: 'child_b', _uid: 'child_b', url: '/b' },
    ],
  };
  let n = 0;
  const copy = C.cloneRepeaterItem(source, () => 'fresh_' + (++n));

  assert.equal(copy._id, copy._uid);
  assert.equal(copy.links[0]._id, copy.links[0]._uid);
  assert.notEqual(copy.links[0]._id, 'child_a');
  assert.notEqual(copy.links[1]._id, 'child_b');
  assert.notEqual(copy.links[0]._id, copy.links[1]._id);
});

test('the add -> duplicate -> add sequence keeps every key unique', () => {
  const newId = () => 'id_' + Math.random().toString(36).slice(2, 10);
  const newItem = () => ({ _id: newId(), url: '#', label: '', network: 'auto', custom_color: '' });

  let items = [];
  items.push(newItem());
  items.push(C.cloneRepeaterItem(items[0], newId));
  items.push(newItem());

  const keys = items.map((item, index) => C.repeaterItemKey(item, index));
  assert.equal(new Set(keys).size, 3, 'three items, three distinct keys: ' + keys.join(','));
  assert.equal(C.repeaterItems(items, socialDef).length, 3, 'the list still normalizes for x-for');
});
