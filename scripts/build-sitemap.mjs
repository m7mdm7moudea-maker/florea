// Generates the fallback sitemap.xml (the live one is products/sitemap.xml, from the dashboard) from data/catalog.json and assets/js/config.js (run: node scripts/build-sitemap.mjs)
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const cfg = {};
new Function("window", "location", readFileSync(join(root, "assets/js/config.js"), "utf8"))(cfg, { hostname: "" });
const { siteUrl } = cfg.FLOREA;
const { products } = JSON.parse(readFileSync(join(root, "data/catalog.json"), "utf8"));

const esc = s => String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
const urls = [`${siteUrl}/`, ...products.map(p => `${siteUrl}/products/${encodeURIComponent(p.id)}.html`)];

const xml = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${urls.map(u => `  <url><loc>${esc(u)}</loc></url>`).join("\n")}
</urlset>
`;
writeFileSync(join(root, "sitemap.xml"), xml);
console.log(`sitemap.xml: ${urls.length} URLs`);
