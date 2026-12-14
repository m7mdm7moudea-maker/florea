// Generates the fallback sitemap.xml (the live one is products/sitemap.xml, from the dashboard) from data/catalog.json (run: node scripts/build-sitemap.mjs)
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { PATHS, guidePages, listingPages, pageUrl } from "./build-pages.mjs";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const { products } = JSON.parse(readFileSync(join(root, "data/catalog.json"), "utf8"));

/* same entries as StorePages::sitemap(), without dates: this copy has none that are true */
const links = path => [["ar", "ar"], ["en", "en"], ["x-default", "ar"]].map(([code, lang]) => `<xhtml:link rel="alternate" hreflang="${code}" href="${pageUrl(lang, path)}"/>`).join("");
const entry = (path, image) => ["ar", "en"].map(lang => `  <url><loc>${pageUrl(lang, path)}</loc>${links(path)}${image ? `<image:image><image:loc>${image}</image:loc></image:image>` : ""}</url>`).join("\n");
const absolute = src => /^https?:/.test(src) ? src : pageUrl("ar", src);
const urls = [...PATHS.map(p => entry(p)), entry("guides/"), ...guidePages().map(g => entry(g.path, absolute(g.first.images[0]))), ...listingPages().map(c => entry(c.path, absolute(c.first.images[0]))),
  ...products.map(p => entry(`products/${encodeURIComponent(p.id)}.html`, absolute(p.images[0])))];

writeFileSync(join(root, "sitemap.xml"), `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
${urls.join("\n")}
</urlset>
`);
console.log(`sitemap.xml: ${urls.length * 2} URLs`);
