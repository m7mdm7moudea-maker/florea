// data.js: API-first catalog with static fallback. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const good = (tag) => ({ settings: { whatsapp: '201000000000', governorates: ['القاهرة'], theme: { mood: 'romantic', season: 'none', scheme: 'auto' } }, categories: [{ id: 'c' }], occasions: [], products: [{ id: tag }] });
const reply = (status, body) => Promise.resolve({ ok: status >= 200 && status < 300, status, json: () => Promise.resolve(body) });

function load({ api, stat, copy = () => reply(404, {}), search = '', timeout = 50 }) {
  const calls = [];
  const fetch = (url, opts = {}) => {
    calls.push(url);
    const h = /\/api\/catalog$/.test(url) ? api : url === 'products/catalog.json' ? copy : stat;
    if (h === 'hang') return new Promise((_, rej) => opts.signal && opts.signal.addEventListener('abort', () => rej(new Error('aborted'))));
    return h();
  };
  const win = { FLOREA: { catalogUrl: 'data/catalog.json', apiUrl: 'https://x.test/api', apiTimeoutMs: timeout, siteUrl: 'https://s.test' } };
  const ctx = vm.createContext({ window: win, fetch, AbortController, URLSearchParams, setTimeout, clearTimeout, console, location: { search, hostname: 's.test' }, document: { readyState: 'complete' }, Promise, Error });
  vm.runInContext(readFileSync(resolve(ROOT, 'assets/js/data.js'), 'utf8'), ctx, { filename: 'data.js' });
  return { FL: win.FL, calls };
}

test('uses api catalog when it answers', async () => {
  const { FL, calls } = load({ api: () => reply(200, good('from-api')), stat: () => reply(200, good('from-static')) });
  const c = await FL.loadCatalog();
  assert.equal(FL.catalogSource, 'api');
  assert.equal(c.products[0].id, 'from-api');
  assert.equal(calls.length, 1);
});

test('falls back to static on api 500', async () => {
  const { FL } = load({ api: () => reply(500, {}), stat: () => reply(200, good('from-static')) });
  const c = await FL.loadCatalog();
  assert.equal(FL.catalogSource, 'static');
  assert.equal(c.products[0].id, 'from-static');
});

test('falls back to static when api hangs', async () => {
  const { FL } = load({ api: 'hang', stat: () => reply(200, good('from-static')), timeout: 50 });
  const t0 = Date.now();
  await FL.loadCatalog();
  assert.equal(FL.catalogSource, 'static');
  assert.ok(Date.now() - t0 < 200, 'fell back within 200ms');
});

test('falls back when api shape is invalid', async () => {
  const { FL } = load({ api: () => reply(200, { products: [] }), stat: () => reply(200, good('from-static')) });
  await FL.loadCatalog();
  assert.equal(FL.catalogSource, 'static');
});

test('prefers the server copy written by the dashboard over the repo file', async () => {
  const { FL, calls } = load({ api: () => reply(500, {}), copy: () => reply(200, good('from-copy')), stat: () => reply(200, good('from-static')) });
  const c = await FL.loadCatalog();
  assert.equal(FL.catalogSource, 'copy');
  assert.equal(c.products[0].id, 'from-copy');
  assert.deepEqual(calls.slice(1), ['products/catalog.json']);
});

test('a broken server copy still falls back to the repo file', async () => {
  const { FL } = load({ api: 'hang', copy: () => reply(200, { products: [] }), stat: () => reply(200, good('from-static')) });
  const c = await FL.loadCatalog();
  assert.equal(FL.catalogSource, 'static');
  assert.equal(c.products[0].id, 'from-static');
});

test('rejects with Error("catalog") when both fail', async () => {
  const { FL } = load({ api: () => reply(500, {}), stat: () => reply(404, {}) });
  await assert.rejects(FL.loadCatalog(), e => e.message === 'catalog');
});

test('concurrent callers share one load (no double render)', async () => {
  const { FL, calls } = load({ api: () => reply(200, good('a')), stat: () => reply(200, good('s')) });
  await Promise.all([FL.loadCatalog(), FL.loadCatalog()]);
  assert.equal(calls.length, 1);
});

test('theme query overrides settings.theme for this page only', async () => {
  const { FL } = load({ api: () => reply(200, good('a')), stat: () => reply(200, good('s')), search: '?mood=night&season=winter&scheme=dark' });
  const c = await FL.loadCatalog();
  assert.deepEqual({ ...c.settings.theme }, { mood: 'night', season: 'winter', scheme: 'dark' });
  assert.equal(FL.themePreview, true);
});

test('theme query with unsafe values is ignored', async () => {
  const { FL } = load({ api: () => reply(200, good('a')), stat: () => reply(200, good('s')), search: '?mood=../x&season=a.b&scheme=%3Cb%3E' });
  const c = await FL.loadCatalog();
  assert.deepEqual({ ...c.settings.theme }, { mood: 'romantic', season: 'none', scheme: 'auto' });
  assert.notEqual(FL.themePreview, true);
});

test('falls back when api catalog is empty (no products, categories or governorates)', async () => {
  for (const mut of [c => { c.products = []; }, c => { c.categories = []; }, c => { c.settings.governorates = []; }, c => { delete c.settings.whatsapp; }]) {
    const bad = good('from-api'); mut(bad);
    const { FL } = load({ api: () => reply(200, bad), stat: () => reply(200, good('from-static')) });
    await FL.loadCatalog();
    assert.equal(FL.catalogSource, 'static');
  }
});
