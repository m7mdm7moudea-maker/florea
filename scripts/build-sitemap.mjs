// Generates sitemap.xml from assets/js/config.js (run: node scripts/build-sitemap.mjs)
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import vm from "node:vm";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const ctx = { window: {} };
vm.runInNewContext(readFileSync(join(root, "assets/js/config.js"), "utf8"), ctx);
const { siteUrl, products } = ctx.window.LAFFORA;

const esc = s => String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
const urls = [`${siteUrl}/`, ...products.map(p => `${siteUrl}/product.html?id=${encodeURIComponent(p.id)}`)];

const xml = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${urls.map(u => `  <url><loc>${esc(u)}</loc></url>`).join("\n")}
</urlset>
`;
writeFileSync(join(root, "sitemap.xml"), xml);
console.log(`sitemap.xml: ${urls.length} URLs`);
