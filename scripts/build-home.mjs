// Writes into index.html what its scripts would otherwise draw, for readers that run no JavaScript (most AI crawlers and
// link previews): the links to every product by category, the questions, and the FAQPage data.
// Run: node scripts/build-home.mjs   (after changing data/catalog.json or the Arabic FAQ in assets/js/common.js)
// No prices here: the dashboard owns them, and this file is not rebuilt when one changes (products/<id>.html pages are).
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const esc = s => String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);

/** [[question, answer], …] from UI.ar.faq in common.js, the one place the questions are written. */
export const readFaq = () => {
  const m = readFileSync(join(root, "assets/js/common.js"), "utf8").match(/\n    ar: \{[\s\S]*?\n      faq: (\[[\s\S]*?\n      \])/);
  if (!m) throw new Error("common.js: UI.ar.faq not found");
  return new Function(`return ${m[1]}`)();
};

export function buildHome(html) {
  const eol = html.includes("\r\n") ? "\r\n" : "\n";
  const { categories, products } = JSON.parse(readFileSync(join(root, "data/catalog.json"), "utf8"));
  const faq = readFaq();
  const fill = (name, content) => {
    const re = new RegExp(`(<!-- ${name}:begin -->)[\\s\\S]*?(<!-- ${name}:end -->)`);
    if (!re.test(html)) throw new Error(`index.html: ${name} markers missing`);
    html = html.replace(re, (_, a, b) => a + content.replace(/\n/g, eol) + b);
  };

  fill("static-grid", `<div class="static-list">${categories.map(c => {
    const own = products.filter(p => p.cat === c.id);
    return own.length ? `\n<h4>${esc(c.ar)}</h4>\n<ul>${own.map(p => `\n<li><a href="products/${p.id}.html">${esc(p.ar)}</a>: ${esc(p.dAr)}</li>`).join("")}\n</ul>` : "";
  }).join("")}\n</div>`);
  fill("static-faq", faq.map(([q, a], i) => `\n<details${i ? "" : " open"}><summary>${esc(q)}<i></i></summary><div class="faq-a">${esc(a)}</div></details>`).join("") + "\n");
  fill("faq-data", `<script type="application/ld+json" id="ld-faq">${JSON.stringify({
    "@context": "https://schema.org", "@type": "FAQPage",
    mainEntity: faq.map(([q, a]) => ({ "@type": "Question", name: q, acceptedAnswer: { "@type": "Answer", text: a } }))
  }).replace(/</g, "\\u003c")}</script>`);
  return html;
}

if (import.meta.url === pathToFileURL(process.argv[1]).href) {
  const file = join(root, "index.html");
  writeFileSync(file, buildHome(readFileSync(file, "utf8")));
  console.log("index.html: product links and questions written");
}
