// Puts one ?v=<number> on every CSS/JS link in the pages, worked out from the files themselves, so browsers can keep them for
// a year (.htaccess) and still get every change at once. Run after any CSS/JS change: node scripts/stamp-assets.mjs
import { createHash } from "node:crypto";
import { readFileSync, readdirSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
export const PAGES = ["index.html", "product.html", "track.html"];

export function version() {
  const h = createHash("sha256");
  for (const dir of ["assets/css", "assets/js", "assets/fonts"])
    for (const f of readdirSync(join(root, dir)).filter(f => /\.(css|js)$/.test(f)).sort())
      h.update(f).update(readFileSync(join(root, dir, f), "utf8").replace(/\r\n/g, "\n")); // same number on Windows and Linux checkouts
  for (const f of readdirSync(join(root, "assets/ambience")).sort()) // loaded by app.js with the same ?v=
    h.update(f).update(/\.webp$/.test(f) ? readFileSync(join(root, "assets/ambience", f)) : readFileSync(join(root, "assets/ambience", f), "utf8").replace(/\r\n/g, "\n"));
  return String(parseInt(h.digest("hex").slice(0, 12), 16));
}

if (import.meta.url === pathToFileURL(process.argv[1]).href) {
  const v = version();
  for (const f of PAGES) writeFileSync(join(root, f), readFileSync(join(root, f), "utf8").replace(/(assets\/[\w/-]+\.(?:css|js))\?v=\d+/g, `$1?v=${v}`));
  console.log(`?v=${v}`);
}
