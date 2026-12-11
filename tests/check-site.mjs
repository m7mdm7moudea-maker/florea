// فحوصات ثابتة من غير dependencies: node tests/check-site.mjs
import { readFileSync, readdirSync, existsSync, statSync } from 'node:fs';
import { join, dirname, resolve, extname } from 'node:path';
import { fileURLToPath } from 'node:url';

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

let failed = 0;
for (const { name, fn } of checks) {
  let errs;
  try { errs = fn(); } catch (e) { errs = [e.message]; }
  if (errs.length) { failed++; errs.forEach(e => console.log(`FAIL ${name}: ${e}`)); }
}
if (failed) process.exit(1);
console.log('OK');
