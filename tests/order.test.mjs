// order.js: orders register through the API and always continue on WhatsApp. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = f => readFileSync(resolve(ROOT, 'assets/js', f), 'utf8');
const catalog = {
  settings: { whatsapp: '201000000000', instagram: '', depositPercent: 50, governorates: ['القاهرة'] },
  categories: [{ id: 'bouquets', ar: 'بوكيهات', en: 'Bouquets' }, { id: 'frames', ar: 'براويز', en: 'Frames' }],
  occasions: [{ id: 'birthday', ar: 'عيد ميلاد', en: 'Birthday' }],
  products: [{ id: 'tulip', cat: 'bouquets', ar: 'توليب', en: 'Tulip', price: 590, images: ['assets/img/products/tulip-800.webp'] }]
};
const reply = (status, body) => Promise.resolve({ ok: status < 300, status, json: () => Promise.resolve(body) });

function setup({ fetchImpl, popupBlocked = false, orderTimeoutMs, ig = '' } = {}) {
  const els = {};
  const el = (id, value = '') => (els[id] = { value, hidden: false, textContent: '', innerHTML: '', dataset: {}, disabled: false,
    classList: { add() {}, remove() {}, toggle() {}, contains: () => false }, closest: () => ({ classList: { toggle() {} } }), setAttribute() {}, removeAttribute() {}, offsetWidth: 0, onclick: null });
  el('#c-name', ' سلمى '); el('#c-phone', '٠١٠١٢٣٤٥٦٧٨'); el('#c-gov', 'القاهرة'); el('#c-date', ''); el('#c-notes', '');
  const doc = { readyState: 'complete', querySelector: s => els[s] || el(s), querySelectorAll: () => [] };
  const opened = [];
  const popup = { location: { href: '' }, close() { this.closed = true; } };
  const store = {};
  const win = {
    FLOREA: { siteUrl: 'https://florea.test', brand: { ar: 'فلوريا', en: 'Floréa' }, catalogUrl: 'x', apiUrl: 'https://api.test/api', apiTimeoutMs: 50, orderTimeoutMs },
    localStorage: { getItem: k => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); } },
    open: (...a) => { opened.push(a); return popupBlocked ? null : popup; },
    location: { href: '', search: '' }
  };
  win.FL = {};
  const copies = [];
  const calls = [];
  const fetch = (url, opts = {}) => {
    calls.push({ url, body: opts.body ? JSON.parse(opts.body) : null });
    if (fetchImpl === 'hang') return new Promise((_, rej) => opts.signal && opts.signal.addEventListener('abort', () => rej(new Error('aborted'))));
    return fetchImpl(url, opts);
  };
  const ctx = vm.createContext({ window: win, document: doc, fetch, AbortController, URLSearchParams, URL, setTimeout, clearTimeout, console, Promise, Error,
    location: win.location, localStorage: win.localStorage, navigator: { clipboard: { writeText: async t => { copies.push(t); } } }, matchMedia: () => ({ matches: false }), addEventListener() {} });
  for (const f of ['data.js', 'common.js', 'order.js']) vm.runInContext(src(f), ctx, { filename: f });
  const FL = win.FL;
  FL.catalog = catalog;
  FL.catalog.settings.instagram = ig;
  FL.state.cart.length = 0;
  FL.state.cart.push({ id: 'tulip', qty: 1, colors: 'pink', card: '' });
  return { FL, win, opened, popup, calls, copies, els };
}
const decoded = href => decodeURIComponent(href.split('?text=')[1] || '');

test('deposit rounds up to multiples of 5 and never above the total', () => {
  const { FL } = setup({ fetchImpl: () => reply(500, {}) });
  assert.equal(FL.deposit(590, 50), 295);
  assert.equal(FL.deposit(1231, 50), 620);
  assert.equal(FL.deposit(0, 50), 0);
  assert.equal(FL.deposit(3, 100), 3);
  assert.equal(FL.deposit(100, 0), 0);
});

test('opens window synchronously before fetch settles', async () => {
  let release; const gate = new Promise(r => { release = r; });
  const { FL, opened, calls } = setup({ fetchImpl: () => gate });
  const p = FL.submitOrder('wa');
  assert.equal(opened.length, 1, 'window.open ran on the click');
  assert.equal(calls.length, 1, 'fetch started');
  release({ status: 201, json: async () => ({ code: 'FL-0001' }) });
  await p;
  assert.equal(opened.length, 1);
});

test('success: message has code and track link, cart cleared', async () => {
  const { FL, popup } = setup({ fetchImpl: () => reply(201, { code: 'FL-0001' }) });
  await FL.submitOrder('wa');
  assert.ok(popup.location.href.includes(encodeURIComponent('FL-0001')));
  assert.ok(popup.location.href.includes('track.html%3Fcode%3DFL-0001'));
  assert.match(decoded(popup.location.href), /^طلب رقم FL-0001/);
  assert.match(decoded(popup.location.href), /https:\/\/florea\.test\/track\.html\?code=FL-0001$/);
  assert.equal(FL.state.cart.length, 0);
  assert.equal(FL.state.done, 'FL-0001');
});

test('a 200 (same client_ref seen before) counts as registered too', async () => {
  const { FL, popup } = setup({ fetchImpl: () => reply(200, { code: 'FL-0007' }) });
  await FL.submitOrder('wa');
  assert.match(decoded(popup.location.href), /FL-0007/);
  assert.equal(FL.state.cart.length, 0);
});

test('failure: message ends with unregistered marker, cart kept', async () => {
  const { FL, popup } = setup({ fetchImpl: () => Promise.reject(new Error('net')) });
  await FL.submitOrder('wa');
  assert.ok(decoded(popup.location.href).endsWith('اتبعت من غير تسجيل'));
  assert.equal(FL.state.cart.length, 1);
});

test('a 422 or 500 also falls back to whatsapp without registration', async () => {
  for (const st of [422, 500, 429]) {
    const { FL, popup } = setup({ fetchImpl: () => reply(st, { message: 'x' }) });
    await FL.submitOrder('wa');
    assert.ok(decoded(popup.location.href).endsWith('اتبعت من غير تسجيل'), String(st));
    assert.equal(FL.state.cart.length, 1);
  }
});

test('english message ends with "Sent without registration"', async () => {
  const { FL, popup } = setup({ fetchImpl: () => reply(500, {}) });
  FL.state.lang = 'en';
  await FL.submitOrder('wa');
  assert.ok(decoded(popup.location.href).endsWith('Sent without registration'));
});

test('times out to whatsapp fallback', async () => {
  const { FL, popup } = setup({ fetchImpl: 'hang', orderTimeoutMs: 50 });
  const t0 = Date.now();
  await FL.submitOrder('wa');
  assert.ok(Date.now() - t0 < 1000);
  assert.ok(decoded(popup.location.href).endsWith('اتبعت من غير تسجيل'));
  assert.equal(FL.state.cart.length, 1);
});

test('retry reuses client_ref until success, a changed bag gets a new one', async () => {
  let n = 0;
  const { FL, calls } = setup({ fetchImpl: () => (++n < 3 ? Promise.reject(new Error('net')) : reply(201, { code: 'FL-0002' })) });
  await FL.submitOrder('wa');
  await FL.submitOrder('wa');
  assert.equal(calls[0].body.client_ref, calls[1].body.client_ref);
  assert.match(calls[0].body.client_ref, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
  FL.state.cart[0].qty = 2;
  await FL.submitOrder('wa');
  assert.notEqual(calls[2].body.client_ref, calls[0].body.client_ref);
});

test('payload sends no prices and server derives source', async () => {
  const { FL, calls } = setup({ fetchImpl: () => reply(201, { code: 'FL-0003' }) });
  await FL.submitOrder('wa');
  const b = calls[0].body;
  assert.equal(calls[0].url, 'https://api.test/api/orders');
  assert.ok(!('source' in b));
  assert.deepEqual(b.customer, { name: 'سلمى', phone: '01012345678', governorate: 'القاهرة' });
  assert.deepEqual(b.items, [{ kind: 'product', product_id: 'tulip', qty: 1, colors: 'pink' }]);
  assert.ok(!JSON.stringify(b).match(/price/));
});

test('custom line survives sanitizeCart, is excluded from the total and sent as spec', async () => {
  const { FL, calls, popup } = setup({ fetchImpl: () => reply(201, { code: 'FL-0004' }) });
  FL.state.cart.push({ kind: 'custom', qty: 1, spec: { type: 'frames', colors: ['وردي'], occ: 'عيد ميلاد', card: 'كل سنة' } });
  FL.state.cart.push({ kind: 'custom', qty: 1, spec: { type: 'nope' } });
  FL.state.cart.push({ id: 'ghost', qty: 1 });
  const before = FL.state.cart.length;
  assert.equal(before, 4);
  FL.sanitizeCart();
  assert.equal(FL.state.cart.length, 2);
  assert.equal(FL.itemsTotal(), 590);
  await FL.submitOrder('wa');
  assert.deepEqual(calls[0].body.items[1], { kind: 'custom', qty: 1, spec: { type: 'frames', colors: ['وردي'], occ: 'عيد ميلاد', card: 'كل سنة' } });
  assert.match(decoded(popup.location.href), /السعر هيتحدد على واتساب/);
});

test('popup blocked falls back to location.href', async () => {
  const { FL, win } = setup({ fetchImpl: () => reply(201, { code: 'FL-0005' }), popupBlocked: true });
  await FL.submitOrder('wa');
  assert.ok(win.location.href.startsWith('https://wa.me/201000000000?text='));
});

test('instagram: copies the text with the code and opens the profile', async () => {
  const { FL, copies, popup, opened } = setup({ fetchImpl: () => reply(201, { code: 'FL-0006' }), ig: 'florea' });
  await FL.submitOrder('ig');
  assert.equal(opened.length, 1);
  assert.match(copies[0], /FL-0006/);
  assert.equal(popup.location.href, 'https://instagram.com/florea');
  assert.equal(FL.state.cart.length, 0);
});

test('a second click while sending is ignored', async () => {
  let release; const gate = new Promise(r => { release = r; });
  const { FL, calls, opened } = setup({ fetchImpl: () => gate });
  const a = FL.submitOrder('wa'), b = FL.submitOrder('wa');
  release({ status: 201, json: async () => ({ code: 'FL-0009' }) });
  await Promise.all([a, b]);
  assert.equal(calls.length, 1);
  assert.equal(opened.length, 1);
});

test('unregistered fallback asks for an already uploaded frame photo', async () => {
  const { FL, popup } = setup({ fetchImpl: () => reply(500, {}) });
  FL.state.cart[0].photo = 'pending/' + 'a'.repeat(40) + '.webp';
  await FL.submitOrder('wa');
  assert.match(decoded(popup.location.href), /ابعت الصورة على واتساب بعد الطلب/);
});

test('closed blank tab falls back to location.href', async () => {
  const { FL, win, popup } = setup({ fetchImpl: () => reply(201, { code: 'FL-0010' }) });
  popup.closed = true;
  await FL.submitOrder('wa');
  assert.ok(win.location.href.startsWith('https://wa.me/'));
});

test('the device remembers a registered order, and not an unregistered one', async () => {
  const ok = setup({ fetchImpl: () => reply(201, { code: 'FL-0011' }) });
  await ok.FL.submitOrder('wa');
  assert.deepEqual(JSON.parse(JSON.stringify(ok.FL.myOrders())), [{ code: 'FL-0011', phone: '01012345678' }]);
  const failed = setup({ fetchImpl: () => reply(500, {}) });
  await failed.FL.submitOrder('wa');
  assert.equal(failed.FL.myOrders().length, 0);
});

test('a pasted Google Maps link goes with the order and the message; any other link stops it', async () => {
  const { FL, calls, popup, els } = setup({ fetchImpl: () => reply(201, { code: 'FL-0012' }) });
  els['#c-map-in'] = null; FL.renderMap();
  const paste = v => els['#c-map-in'].oninput({ target: { value: v } });
  els['#c-map-in'].focus = () => {};
  paste('https://evil.example/maps');
  assert.equal(FL.mapOk(), false);
  paste('مكاني https://maps.app.goo.gl/AbC123');
  assert.equal(FL.mapOk(), true);
  await FL.submitOrder('wa');
  assert.equal(calls[0].body.customer.map_url, 'https://maps.app.goo.gl/AbC123');
  assert.match(decoded(popup.location.href), /المكان على الخريطة: https:\/\/maps\.app\.goo\.gl\/AbC123/);
});

/* ---------- a sister shop's code (family.js): only the server can give the price, so nothing is sent without its answer ---------- */
const CODE = 'F1.abc.def';
function withCode(opts) {
  const s = setup(opts);
  vm.runInContext(src('family.js'), vm.createContext({ window: s.win, document: {}, console, Number, Date, JSON, setTimeout, clearTimeout }));
  const quote = { items_total: 590, discount: 50, total: 540, deposit_due: 270, title: { ar: 'هديتك من عائلتنا', en: 'A gift' }, gift: null };
  const told = s.FL.family.told, refused = [];
  s.FL.family = { benefit: () => ({ token: CODE, ...quote }), told, refused: r => refused.push(r), used: () => { s.used = true; }, cart() {}, ready: () => true };
  return Object.assign(s, { refused });
}

test('with a code: the numbers she saw go with the order, the message has the discount the server saved', async () => {
  const s = withCode({ fetchImpl: () => reply(201, { code: 'FL-0009', total: 540, deposit_due: 270, family_discount: 50, family_gift: null }) });
  await s.FL.submitOrder('wa');
  assert.deepEqual({ ...s.calls[0].body.family }, { token: CODE, items_total: 590, discount: 50 });
  const text = decoded(s.popup.location.href);
  assert.match(text, /عائلة المتاجر \(هديتك من عائلتنا\): − /);
  assert.match(text, /الإجمالي: [^\n]*٥٤٠/);
  assert.match(text, /العربون[^\n]*٢٧٠/);
  assert.ok(s.used);
});

test('with a code and no answer, a refusal or an error: no message goes out, the window closes, the bag stays', async () => {
  for (const fetchImpl of ['hang', () => Promise.reject(new Error('net')), () => reply(500, {}), () => reply(422, { errors: { family_code: ['x'] } })]) {
    const s = withCode({ fetchImpl, orderTimeoutMs: 30 });
    await s.FL.submitOrder('wa');
    assert.equal(s.popup.location.href, '');
    assert.equal(s.popup.closed, true);
    assert.equal(s.refused.length, 1);
    assert.equal(s.FL.state.cart.length, 1);
    await s.FL.submitOrder('ig');
    assert.equal(s.copies.length, 0);
  }
});

test('taking the code off keeps the same client_ref: one bag makes one order', async () => {
  const s = withCode({ fetchImpl: () => reply(422, { errors: { family_code: ['x'] } }) });
  await s.FL.submitOrder('wa');
  s.FL.family.benefit = () => null;
  await s.FL.submitOrder('wa');
  assert.equal(s.calls[0].body.client_ref, s.calls[1].body.client_ref);
  assert.equal('family' in s.calls[1].body, false);
});

test('an order the server had already saved without the code is told at its own total', async () => {
  const s = withCode({ fetchImpl: () => reply(200, { code: 'FL-0010', deposit_due: 295 }) });
  await s.FL.submitOrder('wa');
  const text = decoded(s.popup.location.href);
  assert.doesNotMatch(text, /عائلة المتاجر/);
  assert.match(text, /الإجمالي: [^\n]*٥٩٠/);
});

/* ---------- the optional email: for the confirmation mail, never a reason to hold an order back ---------- */
test('the email goes with the order, and only an unregistered message carries it', async () => {
  const ok = setup({ fetchImpl: () => reply(201, { code: 'FL-0011' }) });
  ok.els['#c-email'] = { ...ok.els['#c-notes'], value: ' salma@gmail.com ' };
  await ok.FL.submitOrder('wa');
  assert.equal(ok.calls[0].body.customer.email, 'salma@gmail.com');
  assert.doesNotMatch(decoded(ok.popup.location.href), /salma@gmail\.com/);
  assert.equal(JSON.parse(ok.win.localStorage.getItem('fl-me')).email, 'salma@gmail.com');

  const lost = setup({ fetchImpl: () => reply(500, {}) });
  lost.els['#c-email'] = { ...lost.els['#c-notes'], value: 'salma@gmail.com' };
  await lost.FL.submitOrder('wa');
  assert.match(decoded(lost.popup.location.href), /الإيميل: salma@gmail\.com/);
});

test('no email: the order is as it always was', async () => {
  const { FL, calls, popup } = setup({ fetchImpl: () => reply(500, {}) });
  await FL.submitOrder('wa');
  assert.equal('email' in calls[0].body.customer, false);
  assert.doesNotMatch(decoded(popup.location.href), /الإيميل/);
});

test('validCart: empty email is fine, a broken one is said before the order goes', () => {
  const { FL, els } = setup({ fetchImpl: () => reply(201, {}) });
  els['#c-email'] = { ...els['#c-notes'], focus() { this.focused = true; } };
  for (const v of ['', '  ', 'salma@gmail.com', 'a.b+c@mail.co.uk', '  x@y.eg ']) { els['#c-email'].value = v; assert.equal(FL.validCart(), true, v); }
  for (const v of ['salma', 'salma@', 'salma@gmail', 'a b@gmail.com', 'a@b.com,c@d.com', 'سلمى@', 'a@gmail..com', 'x'.repeat(190) + '@a.co']) { els['#c-email'].value = v; assert.equal(FL.validCart(), false, v); }
});

test('the remembered email fills the form, but not for an account with another mobile', () => {
  const fill = phone => {
    const { FL, win, els } = setup({ fetchImpl: () => reply(201, {}) });
    win.localStorage.setItem('fl-me', JSON.stringify({ name: 'سلمى', phone: '01012345678', gov: 'القاهرة', email: 'salma@gmail.com' }));
    if (phone) FL.accountMe = () => ({ name: 'منى', phone });
    els['#c-email'] = { ...els['#c-notes'], value: '' };
    FL.renderGov();
    return els['#c-email'].value;
  };
  assert.equal(fill(), 'salma@gmail.com');
  assert.equal(fill('+201012345678'), 'salma@gmail.com');
  assert.equal(fill('01112345678'), '');
});
