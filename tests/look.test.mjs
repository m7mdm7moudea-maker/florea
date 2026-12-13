// «تسوّق المشهد» (assets/js/family.js): which look a product's page shows. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = readFileSync(resolve(ROOT, 'assets/js/family.js'), 'utf8');
const win = { FL: { lsGet: () => null, lsSet() {}, L: () => 'ar', esc: s => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;') } };
/* the script's own clock: wait(ms) lets that much of its time pass */
let now = 0, jobs = [];
const clock = { setTimeout: (fn, ms) => { const j = { fn, at: now + ms }; jobs.push(j); return j; }, clearTimeout: j => { jobs = jobs.filter(x => x !== j); }, Date: { now: () => now } };
const settle = async () => { for (let i = 0; i < 20; i++) await null; };
async function wait(ms) {
  const end = now + ms;
  await settle();
  for (let j; (j = jobs.filter(x => x.at <= end).sort((a, b) => a.at - b.at)[0]);) { jobs = jobs.filter(x => x !== j); now = j.at; j.fn(); await settle(); }
  now = end;
}
vm.runInContext(src, vm.createContext({ window: win, document: {}, console, encodeURIComponent, ...clock }), { filename: 'family.js' });
const { lookFor, thumbHTML, player, tagAt, alike, picsOf, fitIn, zoomTo } = win.FL.family;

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

test("a piece in the list has its product's photo, and its cut-out from the scene only when that photo fails", () => {
  const html = thumbHTML({ slug: 'corner', v: 'abc' }, { key: 'dress', image: 'https://sumuhijab.com/img/dress.webp?a=1&b=2' });
  assert.match(html, /<img src="https:\/\/sumuhijab\.com\/img\/dress\.webp\?a=1&amp;b=2" data-cut="family-looks\/corner\/dress-800\.webp\?v=abc"/);
  assert.match(html, /loading="lazy" width="64" height="80" referrerpolicy="no-referrer"/);
  /* what happens when the photo does not come, and that a cut-out that fails too does not start again */
  const classes = [], img = { dataset: { cut: 'cut.webp' }, src: 'photo', parentNode: { classList: { add: c => classes.push(c) } } };
  img.onerror = new Function(/onerror="([^"]+)"/.exec(html)[1]);
  img.onerror();
  assert.equal(img.src, 'cut.webp');
  assert.deepEqual(classes, ['cut']);
  assert.equal(img.onerror, null);
});

/* ---------- the pieces that light up, and the moments ---------- */
function scene({ pieces = [2, 2], bad = [], ...over } = {}) {
  jobs = [];
  const on = { seen: true, free: true, calm: false, ...over }, log = [], asked = [];
  const p = player({
    size: pieces.length, count: n => pieces[n], quiet: !!over.quiet, hold: () => on.hold, seen: () => on.seen, free: () => on.free, calm: () => on.calm,
    load: async n => { asked.push(n); return !bad.includes(n); }, swap: n => { log.push(`moment ${n}`); return on.calm ? 0 : 900; },
    light: i => { p.lit = i; if (i !== null) log.push(`piece ${i}`); }, draw() {}
  });
  return { p, on, log, asked };
}

test('the pieces light up one at a time, then a short rest, then the next moment, and round again', async () => {
  const { p, log } = scene();
  p.arm(); await wait(500); assert.deepEqual(log, []);
  await wait(200); assert.deepEqual(log, ['piece 0']);
  await wait(1300); assert.deepEqual(log, ['piece 0', 'piece 1']);
  await wait(2600); assert.deepEqual(log, ['piece 0', 'piece 1'], 'the rest after the last piece');
  await wait(300); assert.deepEqual(log.slice(2), ['moment 1']);
  await wait(12000); assert.deepEqual(log.slice(3, 7), ['piece 0', 'piece 1', 'moment 0', 'piece 0']);
});
test('a look of one moment lights its pieces once, and once more when it comes back on the screen', async () => {
  const { p, log, asked } = scene({ pieces: [3] });
  p.arm(); await wait(20000); assert.deepEqual(log, ['piece 0', 'piece 1', 'piece 2']);
  p.again(); await wait(20000); assert.equal(log.length, 6);
  assert.deepEqual(asked, []);
});
test('nothing moves off the screen, and nothing while the visitor is busy with it', async () => {
  const { p, on, log, asked } = scene({ seen: false });
  p.arm(); await wait(9000); assert.deepEqual([log, asked], [[], []]);
  on.seen = true; on.free = false; p.arm(); await wait(9000); assert.deepEqual(log, []);
  on.free = true; await wait(700); assert.deepEqual(log, ['piece 0']);
  /* cut off in the middle of its turn: it has its turn again afterwards */
  on.free = false; p.arm(); await wait(9000); assert.deepEqual(log, ['piece 0']);
  on.free = true; await wait(700); assert.deepEqual(log, ['piece 0', 'piece 0']);
});
test('a tag under the mouse stays until the mouse leaves it', async () => {
  const { p, on, log } = scene({ hold: true });
  p.arm(); await wait(700); on.free = false; await wait(9000); assert.deepEqual([log, p.lit], [['piece 0'], 0]);
  on.hold = false; await wait(400); assert.equal(p.lit, null);
});
test('a card that was opened stops it for the visit; only the play button starts it again', async () => {
  const { p, log } = scene();
  p.arm(); await wait(700); p.stop(); p.arm(); p.again(); await wait(30000);
  assert.deepEqual(log, ['piece 0']); assert.equal(p.moving, false);
  await p.go(1); await wait(30000); assert.deepEqual(log, ['piece 0', 'moment 1'], 'a moment can still be chosen');
  p.toggle(); await wait(700); assert.deepEqual(log.slice(2), ['piece 0']); assert.equal(p.moving, true);
  const later = scene({ quiet: true }); later.p.arm(); later.p.again(); await wait(30000); assert.deepEqual(later.log, [], 'the next page of the same visit');
});
test('a moment the visitor chose stays', async () => {
  const { p, log } = scene();
  p.arm(); await wait(700); const went = p.go(1); await wait(0); assert.equal(await went, true);
  await wait(60000); assert.deepEqual(log, ['piece 0', 'moment 1', 'piece 0', 'piece 1']); assert.equal(p.at, 1);
});
test('with less motion wanted nothing plays, and the moment buttons still work', async () => {
  const { p, log } = scene({ calm: true });
  p.arm(); p.again(); await wait(60000); assert.deepEqual(log, []);
  const went = p.go(1); await wait(0); assert.equal(await went, true); await wait(60000); assert.deepEqual(log, ['moment 1']);
});
test('a moment whose pictures do not come is out, and the rest goes on', async () => {
  const { p, log } = scene({ pieces: [1, 1, 1], bad: [1] });
  p.arm(); await wait(15000);
  assert.ok(log.includes('moment 2') && !log.includes('moment 1')); assert.ok(p.out.has(1));
  const all = scene({ pieces: [1, 1], bad: [1] }); all.p.ahead(); all.p.arm(); await wait(30000); assert.deepEqual(all.log, ['piece 0']);
});

test("a piece's tag is inside the picture and not over the piece, in every look of the site, on a phone and on a wide screen", () => {
  let n = 0;
  for (const slug of readdirSync(resolve(ROOT, 'family-looks'))) {
    const j = JSON.parse(readFileSync(resolve(ROOT, 'family-looks', slug, 'look.json'), 'utf8'));
    for (const { layers } of [j, ...(j.frames || [])]) for (const [W, w, h] of [[284, 125, 62], [339, 149, 72], [560, 168, 72]]) for (const l of layers) {
      const H = W * j.height / j.width, px = ([x, y]) => [x * W, y * H], t = tagAt({ W, H, w, h, poly: l.hit.map(px), at: px(l.spot), dots: layers.map(x => px(x.spot)) });
      assert.ok(t.x >= 0 && t.y >= 0 && t.x + w <= W && t.y + h <= H, `${slug} ${l.key} at ${W}: inside`);
      assert.equal(t.over, 0, `${slug} ${l.key} at ${W}: not over the piece`);
      n++;
    }
  }
  assert.ok(n > 0);
});

/* ---------- the card: pieces like it, its photos, and the full-screen look ---------- */
test('pieces like one: its category, the nearest in price first, without itself or what is in the scene; fewer than two is none', () => {
  const p = (id, price, cat = 'pots') => ({ id, price, cat }), shop = [p('a', 100), p('me', 500), p('b', 480), p('c', 900), p('d', 530), p('scene', 500), p('x', 500, 'bags'), p('e', 505), p('f', 700), p('g', 650), p('h', 3000)];
  assert.deepEqual(Array.from(alike(shop, shop[1], ['me', 'scene']), x => x.id), ['e', 'b', 'd', 'g', 'f', 'a']);
  assert.equal(alike(shop.slice(0, 2), shop[1], []).length, 0);
  assert.equal(alike(shop.slice(0, 3), shop[1], []).length, 2);
});
test('a product from a shop that gives no photos list has its one photo, and no size is made up', () => {
  assert.deepEqual(JSON.parse(JSON.stringify(picsOf({ image: 'one.webp' }))), [{ src: 'one.webp', full: { src: 'one.webp' } }]);
  assert.deepEqual(JSON.parse(JSON.stringify(picsOf({ image: 'one.webp', images: [{ src: 's.webp', w: 400, h: 500, full: { src: 'b.webp', w: 800, h: 1000 } }, { src: 't.webp', w: 40, h: 50 }] }))),
    [{ src: 's.webp', full: { src: 'b.webp', w: 800, h: 1000 } }, { src: 't.webp', full: { src: 't.webp', w: 40, h: 50 } }]);
});
test('the full-screen photo: whole at first, never past one and a half times its real size, and never dragged off the window', () => {
  const f = fitIn(800, 1000, 375, 700), home = { s: 1, x: 0, y: 0 };
  assert.equal(f.w, 375); assert.equal(Math.round(f.h), 469); assert.equal(f.w * f.max, 1200);
  assert.equal(zoomTo(home, 99, 0, 0, f).s, f.max); assert.equal(zoomTo(home, .2, 0, 0, f).s, 1);
  const tiny = fitIn(100, 100, 1000, 1000); assert.deepEqual([tiny.w, tiny.max], [150, 1]);
  /* what is under the finger stays under it */
  const z = zoomTo(home, 3, 60, 40, f); assert.ok(Math.abs((60 - z.x) / z.s - 60) < 1e-9 && Math.abs((40 - z.y) / z.s - 40) < 1e-9);
  const edge = zoomTo({ s: 3, x: 9999, y: -9999 }, 3, 0, 0, f); assert.equal(edge.x, (f.w * 3 - 375) / 2); assert.equal(edge.y, -(f.h * 3 - 700) / 2);
  const back = zoomTo(z, 1, 60, 40, f); assert.deepEqual([back.x, back.y], [0, 0]);
});
