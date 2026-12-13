// «تسوّق المشهد» (assets/js/family.js): which look a product's page shows. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = readFileSync(resolve(ROOT, 'assets/js/family.js'), 'utf8');
const win = { FL: { lsGet: () => null, lsSet() {}, L: () => 'ar' } };
vm.runInContext(src, vm.createContext({ window: win, document: {}, console }), { filename: 'family.js' });
const { lookFor } = win.FL.family;

const own = (id, cat) => ({ key: id, shop: 'florea', id, cat });
const looks = [
  { slug: 'corner', layers: [own('pot-tulip', 'decor'), { key: 'k', shop: 'sumu', product: { id: 'bouquet-peony' } }] },
  { slug: 'outing', layers: [own('bouquet-peony', 'bouquets'), own('cup-cozy', 'decor')] }
];

test('a product that is in a look gets that look, even when its category is in an earlier one', () => {
  assert.equal(lookFor(looks, 'pot-tulip', 'decor').slug, 'corner');
  assert.equal(lookFor(looks, 'cup-cozy', 'decor').slug, 'outing');
});
test("a sister's product with the same name is not this store's", () => {
  assert.equal(lookFor(looks, 'bouquet-peony', 'bouquets').slug, 'outing');
  assert.equal(lookFor([looks[0]], 'bouquet-peony', 'bouquets'), null);
});
test('otherwise the first look with a piece of its category, or none', () => {
  assert.equal(lookFor(looks, 'bouquet-rose', 'bouquets').slug, 'outing');
  assert.equal(lookFor(looks, 'frame-classic', 'frames'), null);
  assert.equal(lookFor([], 'bouquet-rose', 'bouquets'), null);
});
