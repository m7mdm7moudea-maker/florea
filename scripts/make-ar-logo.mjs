// يعمل لوجو عربي مؤقت (lockup): الرمز على اليمين + كلمة «فلوريدا».
// بيقرا responsive/micro.svg و arabic/florida-arabic.svg من حزمة الهوية، ويطلّع assets/img/logo/ar.svg و ar-white.svg.
// الاستخدام: node scripts/make-ar-logo.mjs [مسار-حزمة-الهوية]   (الافتراضي ../florida)
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { join, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const PKG = resolve(process.argv[2] || join(ROOT, '..', 'florida'));
const OUT = join(ROOT, 'assets/img/logo');
const SYMBOL_RATIO = 1.2, GAP_RATIO = 0.25;
const r = n => Math.round(n * 1000) / 1000;

// bbox لمسار SVG (أوامر M m L l H h V v C c Q q Z z) بالتجزئة على المنحنيات
function pathBBox(d) {
  const toks = d.match(/[a-zA-Z]|-?\d*\.?\d+(?:e-?\d+)?/g);
  let i = 0, cmd = '', x = 0, y = 0, sx = 0, sy = 0;
  const pts = [], num = () => parseFloat(toks[i++]);
  const quad = (p0, p1, p2) => { for (let t = 0; t <= 1; t += 1 / 40) { const u = 1 - t; pts.push([u * u * p0[0] + 2 * u * t * p1[0] + t * t * p2[0], u * u * p0[1] + 2 * u * t * p1[1] + t * t * p2[1]]); } };
  const cubic = (p0, p1, p2, p3) => { for (let t = 0; t <= 1; t += 1 / 40) { const u = 1 - t; pts.push([0, 1].map(k => u ** 3 * p0[k] + 3 * u * u * t * p1[k] + 3 * u * t * t * p2[k] + t ** 3 * p3[k])); } };
  while (i < toks.length) {
    if (/[a-zA-Z]/.test(toks[i])) cmd = toks[i++];
    const rel = cmd === cmd.toLowerCase(), C = cmd.toUpperCase(), ox = rel ? x : 0, oy = rel ? y : 0;
    if (C === 'Z') { x = sx; y = sy; continue; }
    if (C === 'M') { x = ox + num(); y = oy + num(); sx = x; sy = y; pts.push([x, y]); cmd = rel ? 'l' : 'L'; }
    else if (C === 'L') { x = ox + num(); y = oy + num(); pts.push([x, y]); }
    else if (C === 'H') { x = ox + num(); pts.push([x, y]); }
    else if (C === 'V') { y = oy + num(); pts.push([x, y]); }
    else if (C === 'Q') { const p1 = [ox + num(), oy + num()], p2 = [ox + num(), oy + num()]; quad([x, y], p1, p2); [x, y] = p2; }
    else if (C === 'C') { const p1 = [ox + num(), oy + num()], p2 = [ox + num(), oy + num()], p3 = [ox + num(), oy + num()]; cubic([x, y], p1, p2, p3); [x, y] = p3; }
    else throw new Error('unsupported path command ' + cmd);
  }
  const xs = pts.map(p => p[0]), ys = pts.map(p => p[1]);
  return { x0: Math.min(...xs), y0: Math.min(...ys), x1: Math.max(...xs), y1: Math.max(...ys) };
}

const attr = (tag, name) => (tag.match(new RegExp(`\\b${name}="([^"]*)"`)) || [])[1];

// الحروف: كل الـ <path> في florida-arabic.svg (جوه g translate)
const arSvg = readFileSync(join(PKG, '03-logos/arabic/florida-arabic.svg'), 'utf8');
const arPaths = [...arSvg.matchAll(/<path\b[^>]*>/g)].map(m => attr(m[0], 'd')).filter(Boolean);
const arBoxes = arPaths.map(pathBBox);
const L = { x0: Math.min(...arBoxes.map(b => b.x0)), y0: Math.min(...arBoxes.map(b => b.y0)), x1: Math.max(...arBoxes.map(b => b.x1)), y1: Math.max(...arBoxes.map(b => b.y1)) };
const H = L.y1 - L.y0;

// الرمز: micro.svg (ساق بخط + ورقة بـ transform)
const microSvg = readFileSync(join(PKG, '03-logos/responsive/micro.svg'), 'utf8');
const stem = microSvg.match(/<path\b[^>]*>/)[0];
const leafG = microSvg.match(/<g\b[^>]*transform="([^"]*)"[^>]*>\s*(<path\b[^>]*>)/);
const [, leafT, leaf] = leafG;
const tm = leafT.match(/translate\(\s*([-\d.]+)[ ,]+([-\d.]+)\s*\)\s*scale\(\s*([-\d.]+)/);
const [tx, ty, sc] = [parseFloat(tm[1]), parseFloat(tm[2]), parseFloat(tm[3])];
const sb = pathBBox(attr(stem, 'd')), sh = parseFloat(attr(stem, 'stroke-width')) / 2;
const lb = pathBBox(attr(leaf, 'd')), lh = parseFloat(attr(leaf, 'stroke-width')) / 2 * sc;
const S = {
  x0: Math.min(sb.x0 - sh, tx + lb.x0 * sc - lh), y0: Math.min(sb.y0 - sh, ty + lb.y0 * sc - lh),
  x1: Math.max(sb.x1 + sh, tx + lb.x1 * sc + lh), y1: Math.max(sb.y1 + sh, ty + lb.y1 * sc + lh),
};
const sw = S.x1 - S.x0, shh = S.y1 - S.y0;

const k = (SYMBOL_RATIO * H) / shh;          // مقياس الرمز: ارتفاعه = ١٫٢ × ارتفاع الحروف
const gap = GAP_RATIO * H;
const W = r(L.x1 - L.x0 + gap + sw * k), T = r(SYMBOL_RATIO * H);
// الحروف على اليسار ومتوسّطة رأسيًا، والرمز على اليمين
const lettersT = `translate(${r(-L.x0)} ${r((T - H) / 2 - L.y0)})`;
const symbolT = `translate(${r(L.x1 - L.x0 + gap)} 0) scale(${r(k)}) translate(${r(-S.x0)} ${r(-S.y0)})`;

// الحروف في الملف الأصلي جوه <g transform="translate(0 5)"> (إزاحة بسيطة، لسه بتتحسب جوه الـ bbox)
const build = color => {
  const recolor = tag => tag.replace(/(fill|stroke)="(?!none)[^"]*"/g, `$1="${color}"`).replace(/\s*id="[^"]*"/g, '');
  const letters = arPaths.map(d => `<path d="${d}" fill="${color}"/>`).join('');
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${T}" width="${W}" height="${T}">` +
    `<g transform="${lettersT}">${letters}</g>` +
    `<g transform="${symbolT}">${recolor(stem)}<g transform="${leafT}">${recolor(leaf)}</g></g></svg>\n`;
};

mkdirSync(OUT, { recursive: true });
writeFileSync(join(OUT, 'ar.svg'), build('#482D43'));
writeFileSync(join(OUT, 'ar-white.svg'), build('#FFF9F3'));
console.log(`ar.svg / ar-white.svg: ${W} x ${T} (letters H=${r(H)}, symbol k=${r(k)})`);
