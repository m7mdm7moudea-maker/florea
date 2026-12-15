// «أجواء الموسم»: the right one on the right day, every look there is, and the preview link. The same file in the three shops.
// node --test tests/ (Florea) · node --test tests/js/ (Rafeeq and Sumu)
import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const DIR = [resolve(HERE, '../assets/ambience'), resolve(HERE, '../../public/ambience')].find(existsSync);

// The files that are the same in the three shops, as they were when they were last shared: scripts/ambience/share.mjs in Florea's
// repository copies them and writes this line. A change made in one shop only fails here.
const SHARED = '7730a3d46bdee34d';
// the files are ES modules without a package.json beside them: read as data, so node needs no setting
const load = (f) => import(`data:text/javascript;base64,${Buffer.from(readFileSync(resolve(DIR, f), 'utf8').replaceAll('import.meta.url', JSON.stringify(pathToFileURL(resolve(DIR, f)).href))).toString('base64')}`);
const { choose, dayOf, shamElNessim, preview, WHEN } = await load('season.js');
const { looks, parts, thin } = await load('looks.js');
const shop = await load('scenes.js');
const { items } = JSON.parse(readFileSync(resolve(DIR, 'looks.json'), 'utf8'));

const auto = { mode: 'auto', looks: Object.fromEntries(items.map((i) => [i.key, i.looks[0].key])) };
const on = (day, s = auto) => choose(s, new Date(`${day}T12:00:00+02:00`))?.key;

test('the shared files are the ones the other two shops have', () => {
    const h = createHash('sha256');
    for (const f of ['ambience.js', 'season.js', 'looks.js']) h.update(readFileSync(resolve(DIR, f), 'utf8').replaceAll('\r\n', '\n'));
    assert.equal(h.digest('hex').slice(0, 16), SHARED, 'run scripts/ambience/share.mjs in the Florea repository');
});

test('the seasons follow each other through the year', () => {
    assert.deepEqual(['2027-01-20', '2027-04-10', '2027-07-10', '2027-10-10', '2026-12-15'].map((d) => on(d)), ['winter', 'spring', 'summer', 'autumn', 'winter']);
    for (let t = Date.UTC(2026, 11, 1); t < Date.UTC(2030, 0, 1); t += 864e5) assert.ok(choose(auto, new Date(t + 36e5 * 10)), new Date(t).toISOString());
});

test('Sham el-Nessim is the Monday after the Coptic Easter', () => {
    const day = (y) => new Date(shamElNessim(y)).toISOString().slice(0, 10);
    assert.deepEqual([2024, 2025, 2026, 2027, 2028].map(day), ['2024-05-06', '2025-04-21', '2026-04-13', '2027-05-03', '2028-04-17']);
    assert.deepEqual(['2027-04-28', '2027-04-29', '2027-05-03', '2027-05-04'].map((d) => on(d)), ['spring', 'sham-el-nessim', 'sham-el-nessim', 'spring']);
});

test('the Hijri occasions come from the calendar', () => {
    assert.deepEqual(dayOf(new Date('2027-02-20T12:00:00Z')), { d: 20, m: 2, y: 2027, hd: 13, hm: 9 });
    assert.equal(on('2027-02-20'), 'ramadan');
    assert.equal(on('2027-03-10'), 'eid-fitr');
    assert.equal(on('2027-05-16'), 'eid-adha');
    assert.equal(on('2027-08-14'), 'mawlid');
});

test('the fixed days of the year', () => {
    assert.deepEqual(['2027-03-21', '2028-02-14', '2027-11-04', '2027-12-31', '2027-01-03', '2027-01-04'].map((d) => on(d)), ['mothers-day', 'ramadan', 'valentine', 'new-year', 'new-year', 'winter']);
});

test('the day is the day in Egypt, wherever the visitor is', () => {
    assert.equal(dayOf(new Date('2026-12-31T22:30:00Z')).d, 1);
});

test('off shows nothing, and an occasion that is off leaves the day to its season', () => {
    assert.equal(choose({ ...auto, mode: 'off' }), null);
    assert.equal(choose(undefined), null);
    assert.equal(on('2027-03-21', { ...auto, looks: { ...auto.looks, 'mothers-day': 'off' } }), 'spring');
    assert.equal(on('2027-01-20', { ...auto, looks: { ...auto.looks, winter: 'off' } }), undefined);
    assert.equal(on('2027-07-01', { ...auto, mode: 'fixed', fixed: 'winter' }), 'winter');
});

test('the preview link shows one look and takes only known values', () => {
    assert.equal(preview('?hero=calm'), null);
    assert.equal(preview('?ambience=lava'), null);
    const p = preview('?ambience=winter.snow&amount=full&play=loop&seconds=20&clarity=80&banner=0&pile=0');
    assert.deepEqual([p.fixed, p.looks.winter, p.amount, p.play, p.seconds, p.clarity, p.hero, p.dividers, p.pile], ['winter', 'snow', 'full', 'loop', 20, 80, false, true, false]);
    assert.equal(preview('?ambience=winter&amount=storm').amount, undefined);
});

test('every look of the dashboard is drawn, by day and by night, and every picture is there', () => {
    const all = shop.scenes({ looks, parts });
    assert.deepEqual(items.map((i) => i.key).sort(), Object.keys(WHEN).sort());
    for (const i of items) {
        assert.deepEqual(Object.keys(all[i.key]).sort(), i.looks.map((l) => l.key).sort(), i.key);
        for (const l of i.looks) for (const dark of [false, true]) for (const s of [all[i.key][l.key]({ dark }), thin(all[i.key][l.key]({ dark }))]) {
            assert.ok(['fall', 'glass'].includes(s.kind));
            for (const f of [s.view, s.snow?.sheet, s.shade?.sheet, ...[s.pieces || []].flat().map((p) => p.sheet)]) if (f) assert.ok(existsSync(resolve(DIR, f)), f);
            for (const c of JSON.stringify(s).match(/"#[^"]*"/g) || []) assert.match(c, /^"#[0-9a-f]{6}"$/);
        }
    }
});

test('what falls has a ground to lie on, and every shader it needs', () => {
    assert.ok(shop.GROUND.at ? shop.GROUND.into >= 0 : shop.GROUND.up >= 0);
    const code = readFileSync(resolve(DIR, 'ambience.js'), 'utf8');
    for (const act of ['poke', 'breeze', 'sweep']) assert.match(code, new RegExp(`${act}: \\(s, d\\) => s\\.stir\\('${act}'`));
});

test('the files hold to their budget: nothing of it is asked for while it is off', () => {
    const kb = (...f) => f.reduce((n, x) => n + readFileSync(resolve(DIR, x)).length, 0) / 1024;
    assert.ok(kb('season.js', 'looks.js', 'scenes.js', 'ambience.js') < 120);
    assert.ok(kb('snow.webp', 'petals.webp', 'leaves.webp', 'branches.webp') < 130);
});
