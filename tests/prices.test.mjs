// node --test tests/prices.test.mjs
// The dashboard shows the price on the store while it is typed (backend/public/admin/prices.js). It must be the one the server charges:
// the same cases as ProductDiscountTest::prices(), against Product::salePrice() and struckPrice().
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const SRC = readFileSync(resolve(ROOT, 'backend/public/admin/prices.js'), 'utf8');

/* prices.js on a page that has only the product form; returns its fields, the box's parts and a way to type */
function form(price, old, pct) {
  const el = o => Object.assign({ hidden: false, textContent: '', on: {}, addEventListener(t, f) { this.on[t] = f; }, focus() {}, classList: { toggle() {} } }, o);
  const parts = {}, part = s => (parts[s.slice(6, -1)] ??= el());
  const box = el({ querySelector: part }), percent = el();
  const f = el({ elements: { price: el({ value: String(price) }), old_price: el({ value: old === null ? '' : String(old) }), discount_percent: el({ value: pct === null ? '' : String(pct), dataset: { max: '90' } }), discount_on: { value: pct === null ? '0' : '1' } } });
  const root = { closest: () => f, querySelector: s => (s === '[data-percent]' ? percent : box) }, page = {};
  new Function('document', SRC)({ querySelector: () => root, getElementById: () => null, addEventListener: (t, fn) => { page[t] = fn; } });
  page.DOMContentLoaded();
  return { f, parts, box, percent, type: page.input, show: () => f.on.input() };
}
const shown = ({ parts }) => [parts.now.textContent, parts.was.hidden ? null : parts.was.textContent].map(s => s && parseInt(s.replace(/,/g, ''), 10));

test('the box says what the server charges and strikes', () => {
  for (const [price, old, pct, pays, struck] of [[450, null, null, 450, null], [450, 600, null, 450, 600], [455, null, 15, 386, 455], [450, null, 20, 360, 450], [450, 600, 20, 360, 600], [1, null, 90, 1, null]]) {
    assert.deepEqual(shown(form(price, old, pct)), [pays, struck], `${price}/${old}/${pct}`);
  }
});

test('it follows every key, and the button takes the discount off this form', () => {
  const p = form(455, null, 15);
  assert.equal(p.parts.off.textContent, 'خصم 15%');
  assert.equal(p.parts.keep.textContent, 'خلّي السعر على الموقع 455 ج.م');
  p.f.elements.price.value = '1000';
  p.show();
  assert.equal(p.parts.now.textContent, '850 ج.م');
  p.parts.keep.on.click();
  assert.equal(p.f.elements.discount_on.value, '0');
  assert.deepEqual(shown(p), [1000, null]);
  assert.ok(p.parts.keep.hidden && p.parts.note.hidden && p.parts.off.hidden && p.percent.hidden);
});

test('a percent that will be refused shows no price', () => {
  assert.ok(form(455, null, 95).box.hidden);
  assert.ok(form(455, null, 0).box.hidden);
  assert.ok(form('', null, 10).box.hidden);
});

test('arabic digits become the ones the server reads', () => {
  const target = { matches: () => true, value: '٤٥٠ج' };
  form(1, null, null).type({ target });
  assert.equal(target.value, '450');
});
