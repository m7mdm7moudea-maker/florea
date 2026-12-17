// Generates p/<id>.html share pages (static OG meta for WhatsApp/Facebook/Telegram previews)
// Run: node scripts/build-share-pages.mjs   (after scripts/build-og-images.php if you want JPEG previews)
import { readFileSync, writeFileSync, mkdirSync, existsSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const cfg = {};
new Function("window", "location", readFileSync(join(root, "assets/js/config.js"), "utf8"))(cfg, { hostname: "" });
const { siteUrl, brand } = cfg.FLOREA;
const { products } = JSON.parse(readFileSync(join(root, "data/catalog.json"), "utf8"));

const esc = s => String(s ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#39;");
const abs = path => `${siteUrl}/${path.replace(/^\/+/, "")}`;
const brandAr = brand.ar;
mkdirSync(join(root, "p"), { recursive: true });

let withJpg = 0;
for (const p of products) {
  const id = encodeURIComponent(p.id);
  const jpg = existsSync(join(root, `assets/img/og/${p.id}.jpg`));
  const img = jpg ? `assets/img/og/${p.id}.jpg` : (p.images?.[0] || `assets/img/products/${p.id}-800.webp`);
  if (jpg) withJpg++;
  const type = jpg ? "image/jpeg" : "image/webp";
  const title = `${p.ar} | ${brandAr}`;
  const target = abs(`products/${id}.html`); // the product's own page: the one address search engines and share counters should keep
  const dims = jpg ? `<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
` : "";
  const html = `<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(title)}</title>
<meta name="description" content="${esc(p.dAr)}">
<meta name="theme-color" content="#482D43">
<link rel="icon" href="../assets/icons/favicon.svg" type="image/svg+xml">
<link rel="icon" href="../assets/icons/favicon.ico" sizes="any">
<link rel="canonical" href="${esc(target)}">
<meta property="og:type" content="product">
<meta property="og:site_name" content="${esc(brandAr)}">
<meta property="og:title" content="${esc(title)}">
<meta property="og:description" content="${esc(p.dAr)}">
<meta property="og:url" content="${esc(target)}">
<meta property="og:locale" content="ar_EG">
<meta property="og:locale:alternate" content="en_US">
<meta property="og:image" content="${esc(abs(img))}">
${dims}<meta property="og:image:type" content="${type}">
<meta property="og:image:alt" content="${esc(p.ar)}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="${esc(title)}">
<meta name="twitter:description" content="${esc(p.dAr)}">
<meta name="twitter:image" content="${esc(abs(img))}">
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;text-align:center;background:#F7EFE7;color:#482D43;font-family:system-ui,sans-serif;padding:24px}h1{font-size:1.4rem;margin:0 0 16px}a{display:inline-block;padding:10px 24px;border-radius:999px;background:#482D43;color:#F7EFE7;text-decoration:none}</style>
</head>
<body>
<main><h1>${esc(p.ar)}</h1><a href="../product.html?id=${esc(id)}">افتح المنتج</a></main>
<script>location.replace("../product.html?id=${id}" + location.hash)</script>
</body>
</html>
`;
  writeFileSync(join(root, `p/${p.id}.html`), html);
}
console.log(`p/: ${products.length} share pages (${withJpg} with JPEG og image)`);
