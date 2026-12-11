// فحوصات ثابتة من غير dependencies: node tests/check-site.mjs
import { readFileSync, readdirSync, existsSync, statSync } from 'node:fs';
import { join, dirname, resolve, extname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const checks = [];
const check = (name, fn) => checks.push({ name, fn });

const list = (dir, exts) => {
  const d = join(ROOT, dir);
  return existsSync(d) ? readdirSync(d).filter(f => statSync(join(d, f)).isFile() && (!exts || exts.includes(extname(f)))).map(f => join(dir, f)) : [];
};
const read = rel => readFileSync(join(ROOT, rel), 'utf8');
const textFiles = () => [...list('', ['.html']), ...list('assets/js', ['.js']), ...list('assets/css', ['.css']), ...list('scripts'), 'manifest.webmanifest'].filter(f => existsSync(join(ROOT, f)));

check('no-laffora', () => {
  const re = /laffora|لافورا|lf-(cart|lang)/i, errors = [];
  for (const f of textFiles()) read(f).split(/\r?\n/).forEach((l, i) => { if (re.test(l)) errors.push(`${f}:${i + 1}: ${l.trim().slice(0, 80)}`); });
  return errors;
});

check('local-refs-exist', () => {
  const errors = [], skip = /^(https?:|\/\/|#|data:|mailto:|tel:|javascript:)/i;
  const test = (file, ref) => {
    ref = ref.trim();
    if (!ref || skip.test(ref) || ref.includes('${')) return;
    const p = ref.split(/[?#]/)[0];
    const target = p.startsWith('/') ? join(ROOT, p) : join(ROOT, dirname(file), p);
    if (!existsSync(target)) errors.push(`${file}: ${ref}`);
  };
  for (const f of [...list('', ['.html']), ...list('assets/css', ['.css'])]) {
    const s = read(f);
    for (const m of s.matchAll(/\b(?:src|href)\s*=\s*["']([^"']*)["']/g)) test(f, m[1]);
    for (const m of s.matchAll(/\bsrcset\s*=\s*["']([^"']*)["']/g)) m[1].split(',').forEach(c => test(f, c.trim().split(/\s+/)[0]));
    for (const m of s.matchAll(/url\(\s*["']?([^"')]*)["']?\s*\)/g)) test(f, m[1]);
  }
  return errors;
});

const allFiles = () => [...textFiles(), ...list('assets/fonts', ['.css'])];

check('no-google-fonts', () => {
  const errors = [];
  for (const f of allFiles()) read(f).split(/\r?\n/).forEach((l, i) => { if (/fonts\.googleapis|fonts\.gstatic/i.test(l)) errors.push(`${f}:${i + 1}`); });
  return errors;
});

check('logo-per-language', () => {
  const errors = [];
  for (const f of list('', ['.html'])) {
    const s = read(f);
    const logo = s.match(/<a\b[^>]*class="[^"]*\blogo\b[^"]*"[^>]*>([\s\S]*?)<\/a>/);
    if (!logo || !/<img\b[^>]*class="logo-ar"/.test(logo[1]) || !/<img\b[^>]*class="logo-en"/.test(logo[1])) errors.push(`${f}: a.logo must contain img.logo-ar and img.logo-en`);
    if (!/<img\b[^>]*class="[^"]*\blogo-ar\b/.test(s) || !/<img\b[^>]*class="[^"]*\blogo-en\b/.test(s)) errors.push(`${f}: missing logo-ar/logo-en`);
  }
  for (const f of allFiles()) if (/bilingual/i.test(read(f))) errors.push(`${f}: mentions bilingual`);
  const css = read('assets/css/style.css').replace(/\s+/g, ' ');
  if (!css.includes('html[lang="ar"] .logo-en, html[lang="en"] .logo-ar { display: none }') && !css.includes('html[lang="ar"] .logo-en,html[lang="en"] .logo-ar{display:none}')) errors.push('style.css: missing per-language logo rule');
  for (const n of ['ar', 'ar-white', 'en', 'en-white']) if (!existsSync(join(ROOT, `assets/img/logo/${n}.svg`))) errors.push(`missing assets/img/logo/${n}.svg`);
  for (const f of list('assets/img/logo', ['.svg'])) {
    const s = read(f);
    if (f.endsWith('-white.svg') && /#482d43|#2d202c/i.test(s)) errors.push(`${f}: dark colour in white logo`);
    if (/[\u0600-\u06FF]/.test(s.match(/<(title|desc)[\s\S]*?<\/(title|desc)>/g)?.join('') || '') && /Floréa/.test(s.match(/<(title|desc)[\s\S]*?<\/(title|desc)>/g)?.join('') || '')) errors.push(`${f}: mixed-language metadata`);
  }
  return errors;
});

check('tokens', () => {
  const css = read('assets/css/style.css'), root = (css.match(/:root\s*\{([\s\S]*?)\}/) || [, ''])[1];
  const want = { plum: '#482D43', ink: '#2D202C', ivory: '#F7EFE7', paper: '#FFF9F3', mauve: '#875369', rose: '#E4A6B2', lilac: '#C4A4D3', cream: '#F5DCB3', olive: '#52623A', line: '#DDD0CA', success: '#386449', error: '#9B3446', focus: '#704D86' };
  const errors = [];
  for (const [k, v] of Object.entries(want)) if (!new RegExp(`--${k}\\s*:\\s*${v}\\b`, 'i').test(root)) errors.push(`--${k} should be ${v}`);
  for (const [k, v] of [['display', '"Cormorant Garamond"'], ['body', '"DM Sans"'], ['arabic', '"Noto Naskh Arabic"']]) if (!new RegExp(`--${k}\\s*:\\s*${v}`).test(css)) errors.push(`--${k} should start with ${v}`);
  css.split(/\r?\n/).forEach((l, i) => { if (!/^\s*--[\w-]+\s*:/.test(l) && /#[0-9A-Fa-f]{6}\b/.test(l.replace(/^\s*--.*$/, ''))) errors.push(`style.css:${i + 1}: hardcoded hex`); });
  return errors;
});

check('lang-before-paint', () => {
  const errors = [];
  for (const f of list('', ['.html'])) {
    const s = read(f), head = s.slice(0, s.indexOf('</head>'));
    const sc = head.indexOf('<script'), ln = head.indexOf('<link rel="stylesheet"');
    if (sc < 0 || ln < 0 || sc > ln) errors.push(`${f}: first <script> must come before first stylesheet link`);
    const first = head.slice(sc, head.indexOf('</script>', sc));
    if (!/fl-lang/.test(first) || !/\.lang\s*=/.test(first) || !/\.dir\s*=/.test(first)) errors.push(`${f}: first script must set lang/dir from fl-lang`);
  }
  return errors;
});

check('storage-guarded', () => {
  const errors = [];
  for (const f of list('assets/js', ['.js'])) read(f).split(/\r?\n/).forEach((l, i) => {
    if (!/\blocalStorage\b/.test(l) || /^\s*(\/\*|\/\/)/.test(l)) return;
    if (!/\btry\s*\{/.test(l)) errors.push(`${f}:${i + 1}: localStorage used outside try/catch`);
  });
  return errors;
});

check('fl-storage-keys', () => {
  const errors = [];
  for (const f of list('assets/js', ['.js'])) read(f).split(/\r?\n/).forEach((l, i) => { if (/["']lf-/.test(l)) errors.push(`${f}:${i + 1}`); });
  return errors;
});

const catalog = () => JSON.parse(read('data/catalog.json'));

check('catalog-valid', () => {
  const errors = [];
  let c;
  try { c = catalog(); } catch (e) { return [`data/catalog.json: ${e.message}`]; }
  const kebab = /^[a-z0-9]+(-[a-z0-9]+)*$/;
  const ids = (arr, what) => {
    const seen = new Set();
    for (const x of arr || []) {
      if (!kebab.test(x.id || '')) errors.push(`${what} id not kebab-case: ${x.id}`);
      if (seen.has(x.id)) errors.push(`${what} id duplicated: ${x.id}`);
      seen.add(x.id);
    }
    return seen;
  };
  const catIds = ids(c.categories, 'category');
  ids(c.products, 'product');
  for (const p of c.products || []) {
    if (!catIds.has(p.cat)) errors.push(`${p.id}: unknown cat ${p.cat}`);
    if (typeof p.price !== 'number' || !(p.price > 0)) errors.push(`${p.id}: price must be a number > 0`);
    if (!Number.isInteger(p.leadDays) || p.leadDays < 1 || p.leadDays > 30) errors.push(`${p.id}: leadDays must be an integer 1-30`);
    for (const k of ['ar', 'en', 'dAr', 'dEn']) if (typeof p[k] !== 'string' || !p[k].trim()) errors.push(`${p.id}: ${k} is empty`);
    if (!Array.isArray(p.images) || !p.images.length) errors.push(`${p.id}: images missing`);
    for (const img of p.images || []) if (!existsSync(join(ROOT, img))) errors.push(`${p.id}: image not on disk: ${img}`);
  }
  for (const k of ['settings', 'occasions']) if (!c[k]) errors.push(`missing ${k}`);
  return errors;
});

check('catalog-size', () => {
  let c;
  try { c = catalog(); } catch (e) { return [e.message]; }
  const errors = [];
  if (c.products.length < 21) errors.push(`expected at least 21 products, got ${c.products.length}`);
  for (const cat of c.categories) {
    const n = c.products.filter(p => p.cat === cat.id).length;
    if (n < 3) errors.push(`category ${cat.id} has ${n} products (min 3)`);
  }
  if (c.categories.length !== 7) errors.push(`expected 7 categories, got ${c.categories.length}`);
  return errors;
});

check('no-config-data', () => {
  const s = read('assets/js/config.js');
  return ['products', 'categories'].filter(k => new RegExp(`\\b${k}\\b`).test(s)).map(k => `config.js still mentions ${k}`);
});

check('ls-prefix', () => {
  const errors = [];
  for (const f of [...list('assets/js', ['.js']), ...list('scripts', ['.js', '.mjs'])])
    read(f).split(/\r?\n/).forEach((l, i) => { if (l.includes('"lf-')) errors.push(`${f}:${i + 1}`); });
  return errors;
});

check('bdi-prices', () => {
  const errors = [], s = read('assets/js/common.js');
  const m = s.match(/const money\s*=[^\n]*/);
  if (!m || !/<bdi>/.test(m[0]) || !/<\/bdi>/.test(m[0])) errors.push('common.js: money() must return its text inside <bdi>');
  if (!/const moneyText\s*=/.test(s)) errors.push('common.js: moneyText() (plain text, for WhatsApp messages) is missing');
  for (const f of list('assets/js', ['.js'])) read(f).split(/\r?\n/).forEach((l, i) => { if (/textContent\s*=\s*money\(/.test(l)) errors.push(`${f}:${i + 1}: money() assigned to textContent`); });
  return errors;
});

check('no-unsupported-claims', () => {
  const errors = [], re = /توصيل لكل|لكل محافظات|لكل المحافظات|الدفع كامل|سنين|for years|across Egypt|All governorates|full payment|delivered to/i;
  for (const f of [...list('', ['.html']), ...list('assets/js', ['.js']), 'data/catalog.json']) read(f).split(/\r?\n/).forEach((l, i) => { if (re.test(l)) errors.push(`${f}:${i + 1}: ${l.trim().slice(0, 70)}`); });
  return errors;
});

check('no-mixed-brand', () => {
  const errors = [];
  for (const f of list('', ['.html'])) read(f).split(/\r?\n/).forEach((l, i) => {
    const t = l;
    if (/فلوريا/.test(t) && /Floréa/.test(t)) errors.push(`${f}:${i + 1}: both brand names on one line`);
    if (/فلوريا\s*[·|\-–—/]\s*Floréa|Floréa\s*[·|\-–—/]\s*فلوريا/.test(l)) errors.push(`${f}:${i + 1}: separator between brand names`);
  });
  return errors;
});

check('img-onerror-guarded', () => {
  const errors = [];
  for (const f of [...list('', ['.html']), ...list('assets/js', ['.js'])]) read(f).split(/\r?\n/).forEach((l, i) => {
    if (/onerror="FL\.imgFallback/.test(l)) errors.push(`${f}:${i + 1}: onerror must be window.FL&&FL.imgFallback(this)`);
  });
  return errors;
});

check('brand-emblem', () => {
  const errors = [], h = read('index.html');
  for (const n of ['bouquet-chenille', 'bouquet-chenille-sm']) if (!existsSync(join(ROOT, `assets/img/brand/${n}.webp`))) errors.push(`missing assets/img/brand/${n}.webp`);
  const tag = (h.match(/<img[^>]*brand-emblem[^>]*>/) || [''])[0];
  if (!tag) errors.push('index.html: .brand-emblem image missing');
  else {
    if (!/alt=""/.test(tag)) errors.push('emblem must be decorative (alt="")');
    if (!/srcset="[^"]*bouquet-chenille-sm\.webp 1x[^"]*bouquet-chenille\.webp 2x/.test(tag)) errors.push('emblem srcset must be sm 1x, full 2x');
  }
  return errors;
});

check('slogan', () => {
  const c = read('assets/js/common.js'), errors = [];
  for (const x of ['ورد يزهر للأبد', 'Forever in Bloom']) if (!c.includes(x)) errors.push(`common.js missing slogan: ${x}`);
  const en = (c.match(/const EN = \{[\s\S]*?\n  \};/) || [''])[0];
  if (!en) errors.push('EN dictionary not found');
  if (/[\u0600-\u06FF]/.test(en)) errors.push('EN dictionary contains Arabic text');
  if (en.includes('ورد يزهر للأبد')) errors.push('Arabic slogan inside EN dictionary');
  const ui = (c.match(/const UI = \{[\s\S]*?\n  \};/) || [''])[0], ar = (ui.match(/\n    ar: \{[\s\S]*?\n    en: \{/) || [''])[0], enUi = ui.slice(ui.indexOf('\n    en: {'));
  if (/Forever in Bloom/.test(ar)) errors.push('English slogan inside UI.ar');
  if (/ورد يزهر للأبد/.test(enUi)) errors.push('Arabic slogan inside UI.en');
  return errors;
});

check('search-favs', () => {
  const errors = [];
  for (const f of ['index.html', 'product.html']) {
    const s = read(f);
    const c = s.indexOf('assets/js/common.js'), q = s.indexOf('assets/js/search.js');
    if (q < 0) errors.push(`${f}: search.js not loaded`);
    else if (c < 0 || q < c) errors.push(`${f}: search.js must load after common.js`);
    for (const id of ['search-btn', 'fav-btn']) {
      const m = s.match(new RegExp(`<button\\b[^>]*id="${id}"[^>]*>[\\s\\S]*?</button>`));
      if (!m) errors.push(`${f}: #${id} missing`);
      else if (!/<svg\b/.test(m[0]) || !/data-i18n-aria=/.test(m[0]) || !/aria-label=/.test(m[0])) errors.push(`${f}: #${id} needs an inline svg and a translated aria-label`);
    }
  }
  if (!existsSync(join(ROOT, 'assets/img/empty-wishlist.svg'))) errors.push('missing assets/img/empty-wishlist.svg');
  if (!existsSync(join(ROOT, 'tests/search.test.mjs'))) errors.push('missing tests/search.test.mjs');
  if (existsSync(join(ROOT, 'assets/js/search.js'))) {
    const s = read('assets/js/search.js');
    if (!/"fl-favs"|'fl-favs'/.test(s)) errors.push('search.js must store favourites under fl-favs');
    if (/[\u0600-\u06FF]/.test(s.replace(/\/\/ synonyms:begin[\s\S]*?\/\/ synonyms:end/, '').replace(/\/\*[\s\S]*?\*\/|\/\/.*$/gm, '').replace(/\[[^\]]*\\u06[^\]]*\]/g, ''))) errors.push('search.js: Arabic literal outside the normalisation (UI strings belong in common.js UI/EN)');
  } else errors.push('missing assets/js/search.js');
  const c = read('assets/js/common.js');
  const heart = (c.match(/const heartHTML[^\n]*/) || [''])[0], card = c.slice(c.indexOf('const cardHTML'), c.indexOf('const bindCards'));
  if (!/data-fav=/.test(heart) || !/aria-pressed/.test(heart) || !/heartHTML\(/.test(card)) errors.push('common.js: cardHTML needs the heartHTML toggle (data-fav + aria-pressed)');
  return errors;
});

const SITE = 'https://florea.rafeeqbooks.com';

check('share-pages', () => {
  const errors = [];
  let c;
  try { c = catalog(); } catch (e) { return [e.message]; }
  for (const p of c.products) {
    const f = `p/${p.id}.html`;
    if (!existsSync(join(ROOT, f))) { errors.push(`missing ${f}`); continue; }
    const s = read(f);
    const og = (s.match(/<meta property="og:image" content="([^"]*)"/) || [])[1];
    if (og !== `${SITE}/assets/img/og/${p.id}.jpg`) errors.push(`${f}: og:image should be .../assets/img/og/${p.id}.jpg (got ${og})`);
    else if (!existsSync(join(ROOT, `assets/img/og/${p.id}.jpg`))) errors.push(`${f}: og image file missing`);
    else if (statSync(join(ROOT, `assets/img/og/${p.id}.jpg`)).size >= 120 * 1024) errors.push(`${p.id}: og image >= 120 KB`);
    if (!/<meta property="og:site_name" content="فلوريا">/.test(s)) errors.push(`${f}: og:site_name must be فلوريا`);
    if (/Floréa/.test(s)) errors.push(`${f}: English brand name in Arabic share page`);
    if (!s.includes(`product.html?id=${p.id}`)) errors.push(`${f}: no redirect to product.html?id=${p.id}`);
  }
  for (const f of ['index.html', 'product.html']) {
    const s = read(f), og = (s.match(/<meta property="og:image" content="([^"]*)"/) || [])[1];
    if (og !== `${SITE}/assets/img/og.jpg`) errors.push(`${f}: og:image should be assets/img/og.jpg`);
  }
  if (!existsSync(join(ROOT, 'assets/img/og.jpg'))) errors.push('missing assets/img/og.jpg');
  return errors;
});

check('sitemap', () => {
  if (!existsSync(join(ROOT, 'sitemap.xml'))) return ['missing sitemap.xml'];
  const locs = [...read('sitemap.xml').matchAll(/<loc>([^<]*)<\/loc>/g)].map(m => m[1]);
  const errors = [];
  const expected = catalog().products.length + 1;
  if (locs.length !== expected) errors.push(`expected ${expected} URLs (home + one per product), got ${locs.length}`);
  for (const l of locs) if (!l.startsWith(SITE)) errors.push(`not under siteUrl: ${l}`);
  return errors;
});

check('robots', () => {
  const s = read('robots.txt'), errors = [];
  if (!/^Disallow: \/admin\/\s*$/m.test(s)) errors.push('robots.txt: missing Disallow: /admin/');
  if (!s.includes(`Sitemap: ${SITE}/sitemap.xml`)) errors.push('robots.txt: missing Sitemap line');
  return errors;
});

/* nothing shipped may still say the old brand (docs/, scripts/, tests/ and README are not shipped) */
const shippedFiles = (dir = '') => {
  const out = [], skip = /^(\.git|\.superpowers|\.claude|\.playwright-mcp|node_modules|docs|scripts|tests|backend|vendor)$/;
  for (const n of readdirSync(join(ROOT, dir))) {
    const rel = dir ? `${dir}/${n}` : n, st = statSync(join(ROOT, rel));
    if (st.isDirectory()) { if (!skip.test(n)) out.push(...shippedFiles(rel)); }
    else if (/\.(html|css|js|mjs|json|svg|xml|txt|webmanifest)$/.test(n)) out.push(rel);
  }
  return out;
};
check('no-old-brand', () => {
  const re = /florida|فلوريدا/i, errors = [];
  for (const f of shippedFiles()) read(f).split(/\r?\n/).forEach((l, i) => { if (re.test(l)) errors.push(`${f}:${i + 1}: ${l.trim().slice(0, 80)}`); });
  return errors;
});

/* Instagram: no hard-coded instagram.com links in pages; every IG element is data-ig/data-ig-only and starts hidden; JS hides them when the handle is empty */
check('instagram-hidden-when-empty', () => {
  const errors = [];
  for (const f of [...list('', ['.html']), ...list('p', ['.html'])]) {
    const s = read(f);
    if (/instagram\.com/i.test(s)) errors.push(`${f}: hard-coded instagram.com link`);
    for (const m of s.matchAll(/<(?:a|button)\b[^>]*\bdata-(?:ig|ig-only)\b[^>]*>/g)) if (!/\shidden(\s|>|=)/.test(m[0])) errors.push(`${f}: Instagram element not hidden by default: ${m[0].slice(0, 70)}`);
  }
  const html = read('index.html') + read('product.html');
  if (/href="#"[^>]*data-i18n="(?:ig|cta_ig|st_cta)"/.test(html) && !/data-ig/.test(html)) errors.push('Instagram links without data-ig');
  const js = read('assets/js/common.js');
  if (!/return h \? `https:\/\/instagram\.com\/\$\{h\}` : ""/.test(js)) errors.push('common.js: igLink must return "" for an empty handle');
  if (!/\.hidden = !ig/.test(js)) errors.push('common.js: Instagram elements must be hidden when igLink() is empty');
  if (!/\bdata-ig-only\b/.test(read('index.html')) || !/id="copy-order"[^>]*data-ig-only/.test(read('product.html'))) errors.push('copy-order must be tied to Instagram (data-ig-only)');
  if (catalog().settings.instagram !== '' && !/^[A-Za-z0-9._]+$/.test(catalog().settings.instagram)) errors.push('catalog settings.instagram must be empty or a plain handle');
  return errors;
});

/* cross-page anchors: after start() renders, the hash target is scrolled into view (content is built async) */
check('hash-scroll-after-render', () => {
  const js = read('assets/js/app.js'), errors = [];
  if (!/location\.hash[\s\S]{0,200}getElementById[\s\S]{0,300}scrollIntoView/.test(js)) errors.push('app.js: start() must scrollIntoView the location.hash target after rendering');
  if (!/scroll-padding-top/.test(read('assets/css/style.css'))) errors.push('style.css: html needs scroll-padding-top for the sticky header');
  return errors;
});

/* backend/ lives inside this repo: Apache must never serve it from the store host, and no secrets may be tracked */
check('htaccess-blocks-backend', () => {
  const m = read('.htaccess').match(/RewriteRule \^\(([^)]*)\)[^\n]*R=404/);
  return m && m[1].split('|').includes('backend') ? [] : ['root .htaccess: the 404 RewriteRule must include backend'];
});

check('no-secrets-tracked', () => {
  const files = execFileSync('git', ['ls-files'], { cwd: ROOT, encoding: 'utf8' }).split(/\r?\n/).filter(Boolean);
  const errors = [];
  for (const f of files) {
    const base = f.split('/').pop();
    if (/^\.env(\.|$)/.test(base) && !base.endsWith('.example')) errors.push(`${f}: tracked env file`);
    if (/^backend\/vendor\//.test(f)) errors.push(`${f}: vendor must not be tracked`);
  }
  return errors;
});

let failed = 0;
for (const { name, fn } of checks) {
  let errs;
  try { errs = fn(); } catch (e) { errs = [e.message]; }
  if (errs.length) { failed++; errs.forEach(e => console.log(`FAIL ${name}: ${e}`)); }
}
if (failed) process.exit(1);
console.log('OK');
