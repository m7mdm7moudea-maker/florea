// measure.js: what Meta and Google are told, each thing once, and nothing about the customer. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = readFileSync(resolve(ROOT, 'assets/js/measure.js'), 'utf8');
const common = readFileSync(resolve(ROOT, 'assets/js/common.js'), 'utf8');
const PIXEL = '100000000000003', GA = 'G-TEST000003';

function run(tracking, { told = [], store = {}, search = '', referrer = '' } = {}) {
  const scripts = [], location = { origin: 'https://florea.test', pathname: '/products/tulip.html', search };
  const document = { title: 'توليب', referrer, head: { append: s => scripts.push(s.src) }, createElement: () => ({}) };
  const products = [{ id: 'tulip', cat: 'bouquets', ar: 'توليب', price: 590 }, { id: 'rose', cat: 'bouquets', ar: 'ورد', price: 540, old: 600 }];
  const FL = { told, catalog: { settings: { tracking } }, prodOf: id => products.find(p => p.id === id), catOf: () => ({ ar: 'بوكيهات' }) };
  const history = { pushState() {}, replaceState() {} };
  const localStorage = { getItem: k => store[k] ?? null, setItem: (k, v) => { store[k] = v; } };
  const win = { FL };
  vm.runInNewContext(src, { window: win, document, location, history, localStorage, URL, URLSearchParams, console, setTimeout, addEventListener() {} });
  const list = a => JSON.parse(JSON.stringify([...a].map(x => [...x])));
  return { FL, scripts, store, document, meta: () => win.fbq ? list(win.fbq.queue).filter(e => e[0] === 'track').map(e => e.slice(1)) : [], google: () => list(win.dataLayer || []).filter(e => e[0] === 'event').map(e => e.slice(1)) };
}
const tell = (r, ...e) => r.FL.told.push(e);

test('an empty field loads nothing of its own', () => {
  assert.deepEqual(run({}).scripts, []);
  assert.deepEqual(run({ pixel: PIXEL }).scripts, ['https://connect.facebook.net/en_US/fbevents.js']);
  assert.deepEqual(run({ ga4: GA }).scripts, [`https://www.googletagmanager.com/gtag/js?id=${GA}`]);
  assert.deepEqual(run({ pixel: 'x"1', ga4: 'UA-1' }).scripts, []);
  assert.match(common, /const measured = \(\) => !!\(FL\.catalog && FL\.catalog\.settings\.tracking\) && !document\.body\.classList\.contains\("track-page"\);/);
});

test('what waited goes out once, then every event at once, to both', () => {
  const r = run({ pixel: PIXEL, ga4: GA }, { told: [['page'], ['product', 'rose']] });
  tell(r, 'added', 'rose', 2);
  tell(r, 'checkout', [{ id: 'rose', qty: 2 }, { qty: 1 }]);
  assert.deepEqual(r.meta().map(e => e[0]), ['PageView', 'ViewContent', 'AddToCart', 'InitiateCheckout']);
  assert.deepEqual(r.google().map(e => e[0]), ['page_view', 'view_item', 'add_to_cart', 'begin_checkout']);
  const [, , added, checkout] = r.meta();
  assert.deepEqual(added[1], { content_type: 'product', content_ids: ['rose'], contents: [{ id: 'rose', quantity: 2, item_price: 540 }], content_name: 'ورد', value: 1080, currency: 'EGP' });
  assert.equal(checkout[1].num_items, 3, 'a custom design is counted');
  assert.deepEqual(checkout[1].content_ids, ['rose']);
  assert.deepEqual(r.google()[2][1].items, [{ item_id: 'rose', item_name: 'ورد', item_category: 'بوكيهات', price: 540, quantity: 2 }]);
});

test('an order is one purchase, whatever asks again', () => {
  const store = {}, r = run({ pixel: PIXEL, ga4: GA }, { store });
  tell(r, 'bought', 'FL-0007', [{ id: 'tulip', qty: 1 }], 550);
  tell(r, 'bought', 'FL-0007', [{ id: 'tulip', qty: 1 }], 550);
  const again = run({ pixel: PIXEL, ga4: GA }, { store });
  tell(again, 'bought', 'FL-0007', [{ id: 'tulip', qty: 1 }], 550);
  assert.equal(r.meta().length + again.meta().length, 1);
  assert.equal(r.google().length + again.google().length, 1);
  assert.equal(r.meta()[0][1].value, 550);
  assert.deepEqual(r.meta()[0][2], { eventID: 'order-FL-0007' });
  assert.equal(r.google()[0][1].transaction_id, 'FL-0007');
});

test('the addresses say where the visit came from and nothing else', () => {
  const r = run({ pixel: PIXEL, ga4: GA }, { told: [['page']], search: '?code=FL-0007&phone=010&utm_source=ig', referrer: 'https://florea.test/track.html?code=FL-0007' });
  assert.equal(r.google()[0][1].page_location, 'https://florea.test/products/tulip.html?utm_source=ig');
  assert.equal(r.google()[0][1].page_referrer, 'https://florea.test/');
  assert.equal(r.document.referrer, 'https://florea.test/');
  assert.equal(run({ pixel: PIXEL }, { referrer: 'https://www.instagram.com/p/1' }).document.referrer, 'https://www.instagram.com/p/1');
});
