// Writes every page that is not edited by hand, from index.html, product.html, data/catalog.json and the texts in assets/js/common.js:
// - the marked parts of index.html and product.html that readers without JavaScript need (most AI crawlers and link previews):
//   the links to every product, the first questions, and the structured data (store, most loved list)
// - faq/, about/ and how-to-order/: the full version of what the home page sums up (texts below)
// - en/: the same pages in English, and en/product.html, the template of the server's English product pages (backend StorePages)
// Run: node scripts/build-pages.mjs   (after changing any of those files; then node scripts/build-sitemap.mjs if a page was added)
// No prices here: the dashboard owns them, and these files are not rebuilt when one changes (products/<id>.html pages are).
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const read = f => readFileSync(join(root, f), "utf8");
const esc = s => String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);

/* the store's own settings, dictionary and questions, as the browser reads them */
const win = {};
new Function("window", "location", read("assets/js/config.js"))(win, { hostname: "" });
const { siteUrl, brand } = win.FLOREA;
new Function("window", "document", "location", read("assets/js/common.js"))(Object.assign(win, { FL: {} }), {}, { hostname: "" });
const { EN, UI } = win.FL;
const { categories, products, settings } = JSON.parse(read("data/catalog.json"));
const PHONE = `+${settings.whatsapp}`; // the store's WhatsApp and phone; also in the dashboard settings

/** The full name, the same everywhere: it tells this store from others called فلوريا. Also in the footer and StorePages::llms(). */
const FULL_NAME = { ar: "فلوريا للورد والهدايا هاند ميد", en: "Floréa Handmade Flowers & Gifts" };
const RAFEEQ = { ar: "https://rafeeqbooks.com/", en: "https://rafeeqbooks.com/en" };

/** Pages with an address of their own in both languages, "" = home. */
export const PATHS = ["", "faq/", "about/", "how-to-order/"];
export const pageUrl = (lang, path) => `${siteUrl}/${lang === "en" ? "en/" : ""}${path}`;

/* ---------- structured data ---------- */
const ld = (data, id) => `<script type="application/ld+json"${id ? ` id="${id}"` : ""}>${JSON.stringify(data, null, 1).replace(/</g, "\\u003c")}</script>`;
const STORE = { "@id": `${siteUrl}/#store` };
const names = lang => [FULL_NAME[lang], FULL_NAME[lang === "ar" ? "en" : "ar"], brand[lang === "ar" ? "en" : "ar"],
  "Florea", "Florea Handmade", "فلوريا هاند ميد", "فلوريا ورد", "فلوريه", "فلورية", "فلورييا", "فلورا هاند ميد", "Floria Handmade", "ورد يزهر للأبد"];
/* no address or sameAs: the store has not published any yet (docs/HOSTING.md lists what is missing) */
const storeLd = lang => ({
  "@context": "https://schema.org", "@type": "OnlineStore", ...STORE, name: brand[lang], alternateName: names(lang),
  slogan: lang === "ar" ? "ورد يزهر للأبد" : "Forever in Bloom", url: `${siteUrl}/`,
  logo: `${siteUrl}/assets/icons/app-regular-512.png`, image: `${siteUrl}/assets/img/og.jpg`,
  description: lang === "ar" ? "ورد يزهر للأبد. ورد شنيل وأباجورات ورد وبراويز وكروشيه هاند ميد بتتعمل بالطلب في مصر."
    : "Forever in Bloom. Handmade chenille flowers, flower lamps, keepsake frames and crochet, made to order in Egypt.",
  telephone: PHONE, currenciesAccepted: "EGP", areaServed: { "@type": "Country", name: lang === "ar" ? "مصر" : "Egypt" }
});
const homeLd = lang => [
  ld({ "@context": "https://schema.org", "@type": "WebSite", "@id": `${siteUrl}/#website`, name: brand[lang], alternateName: names(lang), url: `${siteUrl}/`, inLanguage: ["ar", "en"], publisher: STORE }),
  ld({ "@context": "https://schema.org", "@type": "ItemList", name: lang === "ar" ? "الأكثر طلباً" : EN.shop_title, /* kept in step with the dashboard by renderLoved() in app.js */
    itemListElement: products.filter(p => p.best).map((p, i) => ({ "@type": "ListItem", position: i + 1, name: p[lang], url: pageUrl(lang, `products/${p.id}.html`) })) }, "ld-loved")
].join("\n");
const faqLd = lang => ({ "@context": "https://schema.org", "@type": "FAQPage", inLanguage: lang,
  mainEntity: UI[lang].faq.map(([q, a]) => ({ "@type": "Question", name: q, acceptedAnswer: { "@type": "Answer", text: a } })) });

/* ---------- marked parts ---------- */
const fill = (html, name, content) => {
  const re = new RegExp(`(<!-- ${name}:begin -->)[\\s\\S]*?(<!-- ${name}:end -->)`);
  if (!re.test(html)) throw new Error(`${name} markers missing`);
  return html.replace(re, (_, a, b) => a + content + b);
};
const faqList = faq => faq.map(([q, a], i) => `\n<details${i ? "" : " open"}><summary>${esc(q)}<i></i></summary><div class="faq-a">${esc(a)}</div></details>`).join("") + "\n";
const staticGrid = lang => `<div class="static-list">${categories.map(c => {
  const own = products.filter(p => p.cat === c.id);
  return own.length ? `\n<h4>${esc(c[lang])}</h4>\n<ul>${own.map(p => `\n<li><a href="products/${p.id}.html">${esc(p[lang])}</a>: ${esc(lang === "ar" ? p.dAr : p.dEn)}</li>`).join("")}\n</ul>` : "";
}).join("")}\n</div>`;
/* the home page shows the first three questions (renderFaq() in app.js); all of them, and the FAQPage data, are on /faq/ */
const fillHome = (html, lang) => fill(fill(fill(fill(html, "store-data", ld(storeLd(lang), "ld-store")), "home-data", homeLd(lang)), "static-grid", staticGrid(lang)), "static-faq", faqList(UI[lang].faq.slice(0, 3)));
const fillTemplate = (html, lang) => fill(html, "store-data", ld(storeLd(lang), "ld-store"));

/* ---------- head ---------- */
const swap = (html, re, to) => {
  if (!re.test(html)) throw new Error(`nothing matches ${re}`);
  return html.replace(re, typeof to === "function" ? to : () => to);
};
const alternates = path => [["ar", "ar"], ["en", "en"], ["x-default", "ar"]].map(([code, lang]) => `<link rel="alternate" hreflang="${code}" href="${pageUrl(lang, path)}">`).join("\n");
/** m: title, desc, og (a shorter description for shares, optional) */
function setHead(html, lang, path, m) {
  const url = pageUrl(lang, path), og = m.og || m.desc;
  const meta = { 'name="description"': m.desc, 'property="og:site_name"': brand[lang], 'property="og:title"': m.title, 'property="og:description"': og, 'property="og:url"': url,
    'property="og:locale"': lang === "ar" ? "ar_EG" : "en_US", 'property="og:locale:alternate"': lang === "ar" ? "en_US" : "ar_EG", 'name="twitter:title"': m.title, 'name="twitter:description"': og };
  for (const [k, v] of Object.entries(meta)) html = swap(html, new RegExp(`<meta ${k} content="[^"]*">`), `<meta ${k} content="${esc(v)}">`);
  html = swap(html, /<title>[^<]*<\/title>/, `<title>${esc(m.title)}</title>`);
  return swap(html, /<link rel="canonical" href="[^"]*">/, `<link rel="canonical" href="${url}">`);
}

/* ---------- English ---------- */
/** One Arabic page -> its English twin under en/. Texts come from the same keys the browser would use. */
function toEnglish(html, path, m) {
  const t = k => { if (EN[k] === undefined) throw new Error(`common.js: EN.${k} missing`); return EN[k]; };
  const at = path.replace(/[^/]*$/, ""); // folder of the page
  html = swap(html, /<html lang="ar" dir="rtl"/, '<html lang="en" dir="ltr"');
  html = swap(html, /<meta charset="utf-8">(?:\s*<base [^>]*>)?/, `<meta charset="utf-8">\n<base href="../${at.replace(/[^/]+\//g, "../")}">`);
  html = setHead(html, "en", path, m);
  html = html.replace(/(<(\w+)\b[^>]*\bdata-i18n="(\w+)"[^>]*>)[\s\S]*?(<\/\2>)/g, (_, open, tag, k, close) => open + t(k) + close)
    .replace(/<[^>]*\bdata-i18n-aria="(\w+)"[^>]*>/g, (tag, k) => tag.replace(/aria-label="[^"]*"/, `aria-label="${esc(t(k))}"`))
    .replace(/<[^>]*\bdata-i18n-ph="(\w+)"[^>]*>/g, (tag, k) => tag.replace(/placeholder="[^"]*"/, `placeholder="${esc(t(k))}"`))
    .replace(/alt="[^"]*" data-en-alt="([^"]*)"/g, 'alt="$1"');
  // with a <base>, "#shop" alone would point at the Arabic home page
  html = html.replace(/href="#([\w-]+)"/g, `href="en/${path}#$1"`)
    .replace(/href="\.\/([^"]*)"/g, 'href="en/$1"')
    .replace(/href="((?:faq|about|how-to-order|products)\/[^"]*)"/g, 'href="en/$1"')
    .replaceAll(`href="${RAFEEQ.ar}"`, `href="${RAFEEQ.en}"`);
  return swap(html, /<a class="lang-btn"[^>]*>[^<]*<\/a>/, `<a class="lang-btn" id="lang-btn" href="./${path}" hreflang="ar" lang="ar">عربي</a>`);
}

/* ---------- faq/, about/, how-to-order/ ---------- */
const CRUMB = { ar: { nav: "مسار الصفحة", home: "الرئيسية" }, en: { nav: "Breadcrumb", home: "Home" } };
const dir = lang => lang === "en" ? "en/" : "./";
const crumbs = (lang, h1) => `<nav class="crumbs" aria-label="${CRUMB[lang].nav}"><ol><li><a href="${dir(lang)}">${CRUMB[lang].home}</a></li><li aria-current="page">${h1}</li></ol></nav>`;
const crumbsLd = (lang, path, h1) => ({ "@context": "https://schema.org", "@type": "BreadcrumbList", itemListElement: [[brand[lang], pageUrl(lang, "")], [h1, pageUrl(lang, path)]].map(([name, item], i) => ({ "@type": "ListItem", position: i + 1, name, item })) });

const PAGE = {
  "faq/": {
    ar: { h1: "أسئلة شائعة", title: "أسئلة شائعة عن ورد الشنيل والطلب | فلوريا", desc: "إجابات فلوريا عن العناية بورد الشنيل والكروشيه، تغيير الألوان، مدة التنفيذ، الشحن حسب المحافظة، والدفع بعربون ٥٠٪." },
    en: { h1: "Frequently asked questions", title: "Questions about chenille flowers and ordering | Floréa", desc: "Floréa's answers on caring for chenille and crochet flowers, changing the colours, making time, shipping by governorate and paying a 50% deposit." },
    data: lang => [ld(faqLd(lang), "ld-faq")],
    body: lang => `<div class="faq-list">${faqList(UI[lang].faq)}</div>
<div class="doc-next">${lang === "ar" ? `<a class="btn btn-dark" href="./#shop">شوف الهدايا</a><a class="btn btn-outline" href="how-to-order/">إزاي تطلب</a><a class="btn btn-outline" href="track.html">تتبّع طلبك</a>`
    : `<a class="btn btn-dark" href="en/#shop">See the gifts</a><a class="btn btn-outline" href="en/how-to-order/">How to order</a><a class="btn btn-outline" href="track.html">Track your order</a>`}</div>`
  },
  "how-to-order/": {
    ar: { h1: "إزاي تطلب من فلوريا", title: "إزاي تطلب: الخطوات والعربون والشحن | فلوريا", desc: "خطوات الطلب من فلوريا: اختار هديتك أو صمّمها، ابعت الطلب على واتساب، أكّد بعربون ٥٠٪ والباقي عند الاستلام. والشحن حسب المحافظة." },
    en: { h1: "How to order from Floréa", title: "How to order: steps, deposit and shipping | Floréa", desc: "Ordering from Floréa: choose a gift or design your own, send the order on WhatsApp, confirm with a 50% deposit and pay the rest on delivery. Shipping depends on your governorate." },
    body: (lang, home) => {
      const steps = home.match(/<ol class="steps reveal">[\s\S]*?<\/ol>/)[0].replace(" reveal", "");
      return lang === "ar" ? `<p>كل قطعة في فلوريا بتتعمل لما تطلبها. الطلب بيبدأ من الموقع ويتأكد معاك على واتساب.</p>
<h2>الخطوات</h2>
${steps}
<h2>عن العربون</h2>
<p>الطلب بيتأكد بعربون ٥٠٪ عشان نبدأ الشغل، والباقي عند الاستلام. بنقولك طرق الدفع المتاحة وقت التأكيد.</p>
<h2>عن الشحن</h2>
<p>الشحن غالبًا من ٧٠ لـ ١٢٠ جنيه حسب المحافظة وحجم القطعة. بنأكدلك المبلغ على واتساب قبل ما تدفع العربون.</p>
<h2>مدة التنفيذ والتوصيل</h2>
<p>التجهيز من ٣ لـ ١٠ أيام بعد العربون، والمدة مكتوبة في صفحة كل منتج. الهدية اللي من تصميمك بتاخد حوالي ٧ أيام.</p>
<p>التوصيل بعد التجهيز من ٣ لـ ١٠ أيام حسب المحافظة. لو عندك ميعاد قريب قولنا الأول.</p>
<h2>الإلغاء والاستبدال</h2>
<p>لو لغيت قبل ما نبدأ الشغل، العربون بيرجعلك كامل. بعد ما نبدأ مش بيرجع، لأن القطعة بتتعمل مخصوص ليك.</p>
<p>كل قطعة بتتعمل مخصوص بألوانك، فمش بترجع لو غيّرت رأيك. لكن لو وصلتك مكسورة أو فيها عيب أو مختلفة عن اللي اتفقنا عليه، ابعتلنا صورتها على واتساب أول ما تستلم، وبحد أقصى ٣٠ يوم. هنصلّحها أو نعملها من جديد أو نرجّعلك فلوسك، والشحن علينا.</p>
<h2>لو الهدية من تصميمك</h2>
<p>من قسم <a href="./#custom">صمّم هديتك</a> اختار نوع الهدية ولحد ٣ ألوان والمناسبة، واكتب كلام الكارت (لحد ١٦٠ حرف). السعر بنبعته لك على واتساب بعد ما نشوف التفاصيل، ومعاه صورة التصميم قبل ما نبدأ.</p>
<h2>بعد الطلب</h2>
<p>كل طلب بيتسجّل بكود. تقدر تعرف وصل لفين من صفحة <a href="track.html">تتبّع طلبك</a> بالكود ورقم الموبايل.</p>
<div class="doc-next"><a class="btn btn-dark" href="./#shop">اختار هديتك</a><a class="btn btn-outline" href="faq/">أسئلة شائعة</a></div>`
        : `<p>Every Floréa piece is made when you order it. You start on this site and we confirm the order with you on WhatsApp.</p>
<h2>The steps</h2>
${steps}
<h2>The deposit</h2>
<p>Orders are confirmed with a 50% deposit so we can start, and the rest is paid on delivery. We tell you the available payment methods when we confirm.</p>
<h2>Shipping</h2>
<p>Shipping is usually EGP 70 to 120, depending on the governorate and the size of the piece, and we confirm the amount on WhatsApp before you pay the deposit.</p>
<h2>Making and delivery time</h2>
<p>We need 3 to 10 days to make a piece after the deposit, and each product page gives its own time. A gift of your own design takes about 7 days.</p>
<p>Delivery after that takes 3 to 10 days, depending on the governorate. If your date is close, tell us first.</p>
<h2>Cancelling and exchanges</h2>
<p>If you cancel before we start, you get the whole deposit back. Once we have started it is not refundable, because the piece is being made just for you.</p>
<p>Every piece is made in your colours, so it cannot be returned for a change of mind. If it arrives broken, faulty or different from what we agreed, send us a photo on WhatsApp as soon as you get it, and within 30 days at most. We repair it, make it again or refund you, and we pay the shipping.</p>
<h2>If you design the gift yourself</h2>
<p>In <a href="en/#custom">Design yours</a>, pick the kind of gift, up to 3 colours and the occasion, and write the card (up to 160 characters). We send the price on WhatsApp once we see the details, with a picture of the design before we start.</p>
<h2>After you order</h2>
<p>Every registered order has a code. The <a href="track.html">order tracking page</a> shows where it is, with the code and your mobile number.</p>
<div class="doc-next"><a class="btn btn-dark" href="en/#shop">Choose your gift</a><a class="btn btn-outline" href="en/faq/">Questions</a></div>`;
    }
  },
  "about/": {
    type: "AboutPage",
    ar: { h1: "عن فلوريا", title: "عن فلوريا: ورد شنيل وهدايا هاند ميد في مصر", desc: "فلوريا للورد والهدايا هاند ميد: متجر أونلاين في مصر لورد الشنيل وأباجورات الورد والبراويز والكروشيه، وكل قطعة بتتعمل بالإيد حسب الطلب." },
    en: { h1: "About Floréa", title: "About Floréa: handmade chenille flowers and gifts in Egypt", desc: "Floréa Handmade Flowers & Gifts is an online store in Egypt for chenille flowers, flower lamps, frames and crochet, every piece handmade to order." },
    body: (lang, home) => {
      const imgs = [...home.matchAll(/<img src="assets\/img\/scenes\/make-\d\.webp"[^>]*>/g)].map(m => m[0]).join("\n");
      const kinds = categories.filter(c => products.some(p => p.cat === c.id)).map(c => `<li><a href="${dir(lang)}?cat=${c.id}#shop">${esc(c[lang])}</a></li>`).join("\n");
      return lang === "ar" ? `<p>فلوريا بدأت بفكرة بسيطة: إن تفصيلة صغيرة تقدر تخلّي الهدية أقرب للقلب. بنبدأ بفكرتك، ونحوّلها بإيدينا لبوكيه أو أباجورة ورد أو برواز أو هدية شبه الشخص اللي اخترته.</p>
<p>كل قطعة بتتعمل مخصوص: بنسمعك الأول، نختار الألوان سوا، ونكون صريحين معاك في الخامات والمواعيد.</p>
<h2>إزاي الوردة بتتعمل</h2>
<p>الشنيل سلك ملفوف بوبر ناعم. بنختار اللون، بنتني البتلات واحدة واحدة بالإيد، بنجمّع القلب والساق والورق، وبعدها نلفّ البوكيه بالورق والشريط وكارت بكلامك. عشان كده مفيش وردتين زي بعض بالظبط.</p>
<div class="story-pics">${imgs}</div>
<h2>بنعمل إيه</h2>
<ul class="doc-list">
${kinds}
</ul>
<h2>كلّمنا</h2>
<p>واتساب وتليفون: <a href="https://wa.me/${settings.whatsapp}" dir="ltr">${PHONE}</a></p>
<h2>الاسم والعنوان</h2>
<p>الاسم الكامل: ${FULL_NAME.ar}.</p>
<p>بالإنجليزي: <span lang="en" dir="ltr">${esc(FULL_NAME.en)}</span>.</p>
<p>فلوريا متجر أونلاين في مصر لورد الشنيل والكروشيه، مش محل ورد طبيعي. موقعنا الرسمي: <bdi dir="ltr">${new URL(siteUrl).hostname}</bdi></p>
<p>وعندنا متجر شقيق للكتب: <a href="${RAFEEQ.ar}">مكتبة رفيق</a>.</p>
<div class="doc-next"><a class="btn btn-dark" href="./#shop">شوف الهدايا</a><a class="btn btn-outline" href="how-to-order/">إزاي تطلب</a></div>`
        : `<p>${EN.st_p1}</p>
<p>Every piece is made to order: we listen first, choose the colours together, and stay honest about materials and timing.</p>
<h2>How a flower is made</h2>
<p>Chenille is wire wrapped in a soft pile. We choose the colour, bend the petals by hand one at a time, build the heart, stem and leaves, then wrap the bouquet in paper and ribbon with a card in your words. That is why no two flowers are exactly alike.</p>
<div class="story-pics">${imgs}</div>
<h2>What we make</h2>
<ul class="doc-list">
${kinds}
</ul>
<h2>Talk to us</h2>
<p>WhatsApp and phone: <a href="https://wa.me/${settings.whatsapp}">${PHONE}</a></p>
<h2>Our name and address</h2>
<p>Full name: ${esc(FULL_NAME.en)}.</p>
<p>In Arabic: <span lang="ar" dir="rtl">${FULL_NAME.ar}</span>.</p>
<p>Floréa is an online store in Egypt for chenille and crochet flowers, not a fresh flower shop. Our official website: ${new URL(siteUrl).hostname}</p>
<p>We also have a sister bookshop: <a href="${RAFEEQ.en}">Rafeeq</a>.</p>
<div class="doc-next"><a class="btn btn-dark" href="en/#shop">See the gifts</a><a class="btn btn-outline" href="en/how-to-order/">How to order</a></div>`;
    }
  }
};

/** A content page: product.html's header, footer and bag around the page's own text. */
function docPage(shell, home, lang, path) {
  const p = PAGE[path], m = p[lang];
  if (lang === "ar") {
    shell = swap(shell, /<meta charset="utf-8">/, '<meta charset="utf-8">\n<base href="../">').replace('data-path="product.html"', `data-path="${path}"`)
      .replace('href="#main"', `href="${path}#main"`).replace('href="en/product.html" hreflang', `href="en/${path}" hreflang`);
    shell = setHead(shell, lang, path, m);
  } else shell = toEnglish(shell.replace('data-path="product.html"', `data-path="${path}"`), path, m);
  shell = fillTemplate(shell, lang);
  shell = swap(shell, /<meta name="robots" content="noindex">/, '<meta name="robots" content="index, follow, max-image-preview:large">');
  shell = swap(shell, /<meta property="og:type" content="product">/, '<meta property="og:type" content="website">');
  shell = swap(shell, /(<link rel="canonical"[^>]*>)/, (_, c) => `${c}\n${alternates(path)}`);
  const data = [ld({ "@context": "https://schema.org", "@type": p.type || "WebPage", name: m.h1, description: m.desc, url: pageUrl(lang, path), inLanguage: lang, isPartOf: { "@type": "WebSite", name: brand[lang], url: `${siteUrl}/` }, about: STORE }),
    ld(crumbsLd(lang, path, m.h1)), ...(p.data ? p.data(lang) : [])];
  shell = swap(shell, /<!-- store-data:end -->/, `<!-- store-data:end -->\n${data.join("\n")}`);
  shell = swap(shell, /assets\/js\/product\.js/, "assets/js/page.js").replace('<body class="pdp-page">', "<body>");
  return swap(shell, /<main id="main">[\s\S]*<\/main>/, `<main id="main">\n<div class="wrap doc">\n${crumbs(lang, m.h1)}\n<h1>${m.h1}</h1>\n${p.body(lang, home)}\n</div>\n</main>`);
}

const EN_HEAD = {
  home: { title: "Floréa | Forever in Bloom - Handmade flowers & gifts", desc: "Floréa: chenille bouquets, flower lamps, keepsake frames and crochet, handmade to order in Egypt.", og: "Forever in Bloom. Handmade gifts, made to order in Egypt." },
  product: { title: "Floréa | Handmade flowers & gifts", desc: "Floréa: handmade flowers and gifts, made to order in Egypt.", og: "Handmade flowers and gifts, made to order in Egypt." }
};

/** Every written page: { "index.html": html, "en/index.html": html, … } with \n line ends. */
export function buildPages() {
  const src = f => read(f).replace(/\r\n/g, "\n");
  const home = src("index.html"), template = src("product.html");
  const enHome = toEnglish(home, "", EN_HEAD.home);
  const out = {
    "index.html": fillHome(home, "ar"),
    "product.html": fillTemplate(template, "ar"),
    "en/index.html": fillHome(enHome, "en").replace(/(<li><a href=")products\//g, "$1en/products/"),
    "en/product.html": fillTemplate(toEnglish(template, "product.html", EN_HEAD.product), "en")
  };
  for (const path of PATHS.slice(1)) {
    out[`${path}index.html`] = docPage(template, home, "ar", path);
    out[`en/${path}index.html`] = docPage(template, enHome, "en", path);
  }
  return out;
}

if (import.meta.url === pathToFileURL(process.argv[1]).href) {
  const eol = read("index.html").includes("\r\n") ? "\r\n" : "\n", pages = buildPages();
  for (const [f, html] of Object.entries(pages)) {
    mkdirSync(dirname(join(root, f)), { recursive: true });
    writeFileSync(join(root, f), html.replace(/\n/g, eol));
  }
  console.log(`${Object.keys(pages).length} pages written: ${Object.keys(pages).join(", ")}`);
}
