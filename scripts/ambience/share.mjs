// «أجواء الموسم»: the engine, the dates and the looks are the same files in the three shops. They are edited here only; then
//   node scripts/ambience/share.mjs <rafeeq>/web <sumu>/web
// copies them to the other two and writes their fingerprint into the test of each (tests/ambience.test.mjs).
// Each shop keeps its own scenes.js (colours, looks of its own, where it shows) and looks.json (the names in its dashboard).
import { createHash } from 'node:crypto';
import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const from = join(root, 'assets/ambience');
const text = (f) => readFileSync(f, 'utf8').replaceAll('\r\n', '\n');

const h = createHash('sha256');
for (const f of ['ambience.js', 'season.js', 'looks.js']) h.update(text(join(from, f)));
const test = join(root, 'tests/ambience.test.mjs');
writeFileSync(test, text(test).replace(/const SHARED = '.*';/, `const SHARED = '${h.digest('hex').slice(0, 16)}';`));

for (const web of process.argv.slice(2)) {
    for (const f of ['ambience.js', 'season.js', 'looks.js']) writeFileSync(join(web, 'public/ambience', f), text(join(from, f)));
    for (const f of ['snow.webp', 'petals.webp', 'leaves.webp', 'branches.webp']) copyFileSync(join(from, f), join(web, 'public/ambience', f));
    writeFileSync(join(web, 'app/Support/Ambience.php'), text(join(root, 'backend/app/Support/Ambience.php')));
    mkdirSync(join(web, 'tests/js'), { recursive: true });
    writeFileSync(join(web, 'tests/js/ambience.test.mjs'), text(test));
    console.log(web);
}
