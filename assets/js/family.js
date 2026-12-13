/* «عائلة المتاجر» (docs/FAMILY.md): what this store shows of its sister shops, and their codes in the bag.
   Loaded by common.js only when the dashboard has something to show, after the page itself. Everything comes from this store's own
   API (GET /family, already filtered by switch, date and age); the browser never talks to another shop. Photos of a sister's
   products and its logo are on its own site. */
(() => {
  const FL = window.FL, { $, $$, esc, L, money, moneyText, lsGet, lsSet, toast } = FL;
  const ME = "florea", KEY = "fl-family", STRIP = "fl-family-strip", MONTH = 30 * 864e5;
  const T = {
    ar: {
      sister: n => `من متجرنا الشقيق ${n} · طلب وشحن منفصل`, mark: "من عائلة متاجرنا", see: n => `شوفه في ${n}`, ask: "السعر عند الطلب", newTab: "بيفتح في صفحة جديدة",
      visit: n => `زور ${n}`, close: "إخفاء", all: "شوف المجموعة كلها", eye: "عائلة متاجرنا", part: t => `القطعة دي جزء من «${t}»`,
      codeQ: "معاك كود من عائلة متاجرنا؟", codeL: "كود عائلة المتاجر", apply: "طبّق", off: "شيل الكود", line: "عائلة المتاجر", items: "قيمة المنتجات", gift: g => `هدية مع طلبك: ${g}`, giftLine: "هدية العائلة",
      bad: "الكود غير صالح أو العرض غير متاح حاليًا", badEnd: "الكود غير صالح أو العرض غير متاح حاليًا. شلناه من الشنطة، والإجمالي دلوقتي من غيره. راجعه وابعت الطلب تاني.",
      changed: "السعر اتغيّر وإنت بتطلب. راجع الإجمالي الجديد وابعت الطلب تاني.", net: "مش قادرين نراجع الكود دلوقتي. جرّب كمان شوية، أو كمّل من غيره.",
      netEnd: "ماقدرناش نسجّل الطلب بالكود دلوقتي، وماتبعتش حاجة. دوس «ابعت» تاني، أو شيل الكود واطلب بالسعر العادي.", wait: "ثانية واحدة، بنحسب الكود", kept: "كود هديتك اتحفظ، وهيتحسب في الشنطة 🤍", again: "راجع الكود",
      add: "ضيف للشنطة", look: "تسوّق المشهد", lookNote: "صورة تخيّلية للتنسيق. شكل كل قطعة الحقيقي في صفحتها.", here: "اللي بتتفرجي عليه", ours: "من فلوريا", details: "شوف التفاصيل", gone: "إقفال",
      got: "هدية ليك من عائلتنا", until: d => `ساري لحد ${d}`, copy: "انسخ الكود", copied: "الكود اتنسخ", use: n => `استخدمه في ${n}`, once: "الكود بيتستخدم مرة واحدة."
    },
    en: {
      sister: n => `From our sister shop ${n} · separate order and delivery`, mark: "Our family of shops", see: n => `See it at ${n}`, ask: "Price on request", newTab: "opens in a new page",
      visit: n => `Visit ${n}`, close: "Hide", all: "See the whole collection", eye: "Our family of shops", part: t => `This piece is part of “${t}”`,
      codeQ: "Have a code from our family of shops?", codeL: "Family of shops code", apply: "Apply", off: "Remove the code", line: "Family of shops", items: "Products", gift: g => `A gift with your order: ${g}`, giftLine: "Family gift",
      bad: "This code isn't valid, or the offer isn't available right now", badEnd: "This code isn't valid, or the offer isn't available right now. We took it off, and the total is now without it. Please check it and send the order again.",
      changed: "The price changed while you were ordering. Please check the new total and send the order again.", net: "We can't check the code right now. Try again in a little while, or continue without it.",
      netEnd: "We couldn't register the order with the code, and nothing was sent. Press send again, or remove the code and order at the usual price.", wait: "One moment, we're working out the code", kept: "Your gift code is saved and will be applied in the bag 🤍", again: "Check the code",
      add: "Add to bag", look: "Shop the scene", lookNote: "An imagined picture, to show the pieces together. Each piece is shown as it really is on its own page.", here: "You're looking at it", ours: "From Floréa", details: "See details", gone: "Close",
      got: "A gift for you from our family", until: d => `Valid until ${d}`, copy: "Copy the code", copied: "Code copied", use: n => `Use it at ${n}`, once: "The code can be used once."
    }
  };
  const t = () => T[L()], tr = o => (o && (o[L()] || o.ar)) || "";
  let data = null;

  /* ---------- a sister's link, name, price and card. Same marks as resources/views/store/family-card.blade.php ---------- */
  const shopOf = id => (data && data.shops.find(s => s.id === id)) || null;
  const nameOf = id => tr((shopOf(id) || {}).name);
  const out = (url, where) => `${url}${url.includes("?") ? "&" : "?"}utm_source=family&utm_medium=${where}&utm_campaign=${ME}`;
  const priceHTML = p => p.price === null ? `<span class="price pending">${esc(t().ask)}</span>` : `<span class="price">${money(p.price)}${p.old_price ? `<s>${money(p.old_price)}</s>` : ""}</span>`;
  const goHTML = (shop, p, where, cls = "btn btn-outline") => `<a class="${cls} fam-go" href="${esc(out(tr(p.url), where))}" target="_blank" rel="noopener" aria-label="${esc(`${t().see(nameOf(shop))}: ${tr(p.title)} (${t().newTab})`)}">${esc(t().see(nameOf(shop)))}</a>`;
  const imgHTML = (p, sizes = 'width="800" height="1000"') => `<img src="${esc(p.image)}" alt="${esc(tr(p.title))}" loading="lazy" ${sizes} referrerpolicy="no-referrer" onerror="window.FL&&FL.imgFallback(this)">`;
  const cardHTML = ({ shop, product: p }, where) => `<article class="card fam-card"><div class="card-media"><div class="card-img">${imgHTML(p)}</div><span class="badge fam-badge">${esc(t().mark)}</span></div>
    <div class="card-body"><span class="card-cat">${esc(t().sister(nameOf(shop)))}</span><h3>${esc(tr(p.title))}</h3><div class="card-buy">${priceHTML(p)}</div>${goHTML(shop, p, where)}</div></article>`;

  /* puts a section in (before `at`, or after it) without pushing what she is reading: at once when its place is off the screen, otherwise when it has scrolled off */
  function place(el, at, after = false) {
    const go = () => {
      const top = at.getBoundingClientRect()[after ? "bottom" : "top"];
      if (top > 0 && top < innerHeight) return false;
      at[after ? "after" : "before"](el);
      if (top <= 0 && !(window.CSS && CSS.supports("overflow-anchor", "auto"))) scrollBy({ top: el.offsetHeight, behavior: "instant" });
      return true;
    };
    if (go()) return;
    const on = () => { if (go()) removeEventListener("scroll", on); };
    addEventListener("scroll", on, { passive: true });
  }
  const make = (tag, cls, html) => { const e = document.createElement(tag); e.className = cls; e.innerHTML = html; return e; };
  const page = path => `${L() === "en" ? "en/" : ""}${path}`;

  /* ---------- «تسوّق المشهد»: one picture with pieces from the three shops, each of them answering. The pictures and where each piece
     is (look.json) are this store's own files. lookHTML: same marks as resources/views/store/family-look.blade.php ---------- */
  const PHONE = "(max-width:699px)", SVG = "http://www.w3.org/2000/svg";
  const lookSrc = (l, name, n) => `family-looks/${encodeURIComponent(l.slug)}/${name}-${n}.webp?v=${encodeURIComponent(l.v)}`;
  const lookSet = (l, name) => `${lookSrc(l, name, 800)} 800w, ${lookSrc(l, name, 1120)} 1120w`;
  const LOOK_SIZES = "(min-width:900px) 560px, 92vw";
  /* a piece as it is shown: this store's own from its catalog, a sister's from the snapshot */
  const pieceOf = x => {
    if (x.shop !== ME) return Object.assign({ key: x.key, shop: x.shop }, x.product);
    const p = FL.prodOf(x.id);
    return p ? { key: x.key, shop: ME, id: p.id, title: { ar: p.ar, en: p.en }, image: FL.imgsOf(p)[0].replace(/-800\.webp$/, "-400.webp"), price: p.price, old_price: p.old } : null;
  };
  const piecesOf = l => l.layers.map(pieceOf).filter(Boolean);
  /* the look for a product's page: one it is in, or else one with a piece of its category from this store. Same rule as FamilyLooks::forProduct() */
  function lookFor(looks, id, cat) {
    const has = (k, v) => looks.find(l => l.layers.some(x => x.shop === ME && x[k] === v));
    return has("id", id) || has("cat", cat) || null;
  }
  const actsHTML = (p, now) => p.shop === ME
    ? `<button class="btn btn-dark" type="button" data-part="${esc(p.id)}" data-qty="1">${esc(t().add)}</button>${p.id === now ? "" : `<a class="btn btn-outline" href="${esc(FL.productUrl(p.id))}">${esc(t().details)}</a>`}`
    : goHTML(p.shop, p, "look");
  const whoHTML = p => esc(p.shop === ME ? t().ours : t().sister(nameOf(p.shop)));
  /* a piece in the list has its product's own photo: its cut-out from the scene has holes where other pieces cover it, and only stands in when the photo does not come */
  const thumbHTML = (l, p) => `<span class="fam-cut"><img src="${esc(p.image)}" data-cut="${esc(lookSrc(l, p.key, 800))}" alt="" loading="lazy" width="64" height="80" referrerpolicy="no-referrer" onerror="this.onerror=null;this.parentNode.classList.add('cut');this.src=this.dataset.cut"></span>`;
  const lookHTML = (l, now, h) => `<div class="fam-look-head"><p class="eyebrow dark">${esc(t().look)}</p><${h}>${esc(tr(l.title))}</${h}></div>
    <div class="fam-scene" style="aspect-ratio:${+l.width}/${+l.height}"><img class="fam-base" src="${esc(lookSrc(l, "base", 800))}" srcset="${esc(lookSet(l, "base"))}" sizes="${LOOK_SIZES}" alt="${esc(tr(l.alt))}" width="${+l.width}" height="${+l.height}" loading="lazy"></div>
    <small class="fam-look-note muted">${esc(t().lookNote)}</small>
    <ul class="fam-pieces" tabindex="-1">${piecesOf(l).map(p => `<li data-key="${esc(p.key)}">${thumbHTML(l, p)}<div class="fam-piece"><b>${esc(tr(p.title))}</b><small>${whoHTML(p)}</small>${priceHTML(p)}${p.id === now && p.shop === ME ? `<em class="fam-here">${esc(t().here)}</em>` : ""}</div>
      <div class="fam-acts">${actsHTML(p, now)}</div></li>`).join("")}</ul>`;
  const geometry = async l => { try { const r = await fetch(`family-looks/${encodeURIComponent(l.slug)}/look.json?v=${encodeURIComponent(l.v)}`), j = r.ok ? await r.json() : null; return j && Array.isArray(j.layers) ? j.layers : null; } catch { return null; } };
  const buttons = root => $$("[data-part]", root).forEach(b => b.onclick = () => FL.addToCart(b.dataset.part, 1));

  /* makes a look's picture answer: the cut-out pieces, the places to press, the dots, and the card one opens */
  function wire(box, l, geo, now) {
    const gone = () => (box.closest(".fam-look-sec") || box).remove();
    const scene = $(".fam-scene", box), pieces = piecesOf(l), pc = v => (v * 100).toFixed(2) + "%";
    const list = geo.map(g => ({ g, p: pieces.find(p => p.key === g.key) })).filter(x => x.p).sort((a, b) => a.g.z - b.g.z);
    if (list.length < 2) { gone(); return; }
    /* a picture of the scene that does not come: the whole section goes, not half of it */
    box.addEventListener("error", e => { if (e.target.matches(".fam-scene > img")) gone(); }, true);
    if ($$(".fam-scene > img", box).some(i => i.complete && i.currentSrc && !i.naturalWidth)) { gone(); return; }
    const svg = document.createElementNS(SVG, "svg");
    svg.setAttribute("viewBox", "0 0 1 1"); svg.setAttribute("preserveAspectRatio", "none"); svg.setAttribute("aria-hidden", "true"); svg.setAttribute("class", "fam-hits");
    const pop = make("dialog", "fam-pop", ""), by = {};
    let shown = null;
    const hot = key => { scene.classList.toggle("is-hot", !!key); list.forEach(({ g }) => by[g.key].layer.classList.toggle("hot", g.key === key)); };
    const away = e => { if (!pop.contains(e.target) && !e.target.closest(".fam-hits polygon, .fam-dot")) pop.close(); };
    const esckey = e => { if (e.key === "Escape") { e.preventDefault(); pop.close(); } };
    function open({ g, p }) {
      pop.setAttribute("aria-label", tr(p.title));
      pop.innerHTML = `<button class="icon-btn fam-pop-x" type="button" aria-label="${esc(t().gone)}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button><div class="fam-pop-in">${imgHTML(p)}<div><b>${esc(tr(p.title))}</b><small>${whoHTML(p)}</small>${priceHTML(p)}${p.id === now && p.shop === ME ? `<em class="fam-here">${esc(t().here)}</em>` : ""}</div></div><div class="fam-acts">${actsHTML(p, now)}</div>`;
      buttons(pop);
      $(".fam-pop-x", pop).onclick = () => pop.close();
      shown = g.key; hot(g.key);
      if (matchMedia(PHONE).matches) { pop.style.left = pop.style.top = ""; pop.showModal(); return; }
      if (pop.open) $(".fam-pop-x", pop).focus({ preventScroll: true }); else pop.show(); /* straight from one piece to another */
      /* beside the piece, on the side that has more room, and always inside the picture's height */
      const W = scene.clientWidth, H = scene.clientHeight, w = pop.offsetWidth, hh = pop.offsetHeight, [x, y, bw] = g.box, right = W * (x + bw) + 12, left = W * x - w - 12;
      pop.style.left = Math.round(1 - x - bw > x ? Math.min(right, W - w - 8) : Math.max(left, 8)) + "px";
      pop.style.top = Math.round(Math.min(Math.max(H * g.spot[1] - hh / 2, 8), Math.max(H - hh - 8, 8))) + "px";
      document.addEventListener("pointerdown", away, true); document.addEventListener("keydown", esckey);
    }
    pop.addEventListener("close", () => {
      document.removeEventListener("pointerdown", away, true); document.removeEventListener("keydown", esckey);
      const d = by[shown].dot; shown = null; hot(null); d.focus({ preventScroll: true });
    });
    pop.addEventListener("click", e => { if (e.target === pop) pop.close(); }); /* the dimmed page behind the sheet */
    const layers = [], dots = [];
    list.forEach(item => {
      const { g, p } = item, [x, y, w, h] = g.box;
      const layer = document.createElement("img");
      layer.className = "fam-layer"; layer.alt = ""; layer.loading = "lazy"; layer.sizes = LOOK_SIZES; layer.srcset = lookSet(l, g.key); layer.src = lookSrc(l, g.key, 800);
      Object.assign(layer.style, { left: pc(x), top: pc(y), width: pc(w), height: pc(h) });
      const area = document.createElementNS(SVG, "polygon"), here = p.shop === ME && p.id === now;
      area.setAttribute("points", g.hit.map(q => q.join(",")).join(" "));
      const dot = make("button", "fam-dot" + (here ? " here" : ""), here ? `<span>${esc(t().here)}</span>` : "");
      dot.type = "button"; dot.setAttribute("aria-haspopup", "dialog");
      dot.setAttribute("aria-label", [tr(p.title), p.price === null ? t().ask : moneyText(p.price), p.shop === ME ? t().ours : nameOf(p.shop), here ? t().here : ""].filter(Boolean).join("، ".replace("،", L() === "ar" ? "،" : ",")));
      Object.assign(dot.style, { left: pc(g.spot[0]), top: pc(g.spot[1]) });
      [area, dot].forEach(e => {
        e.addEventListener("pointerenter", v => { if (v.pointerType === "mouse" && !pop.open) hot(g.key); });
        e.addEventListener("pointerleave", () => { if (!pop.open) hot(null); });
        e.addEventListener("click", () => open(item));
      });
      dot.addEventListener("focus", () => { if (!pop.open && dot.matches(":focus-visible")) hot(g.key); });
      dot.addEventListener("blur", () => { if (!pop.open) hot(null); });
      by[g.key] = { layer, dot }; layers.push(layer); svg.append(area); dots.push(dot);
    });
    scene.append(...layers, svg, ...dots, pop);
    buttons(box);
  }
  /* on /family/ the server wrote the looks: the pictures there only have to answer */
  function familyPage() {
    $$("[data-look]").forEach(async box => {
      const l = data.looks.find(x => x.slug === box.dataset.look), geo = l && await geometry(l);
      if (!l) box.remove(); else if (geo) wire(box, l, geo);
    });
  }
  async function makeLook(l, now, h = "h2") {
    const geo = l && await geometry(l);
    if (!geo || piecesOf(l).length < 2) return null;
    const box = make("div", "fam-look", lookHTML(l, now, h));
    wire(box, l, geo, now);
    return box;
  }

  /* ---------- home ---------- */
  function campaign(look) {
    const c = data.campaign, at = $("#shop");
    if (!c || !at) return;
    const own = c.own.map(FL.prodOf).filter(Boolean);
    const s = make("section", "section fam-campaign", `<div class="wrap"><div class="sec-head row"><div><p class="eyebrow dark">${esc(t().eye)}</p><h2>${esc(tr(c.title))}</h2></div>${c.blurb ? `<p class="muted">${esc(tr(c.blurb))}</p>` : ""}</div>
      <div class="grid">${own.map((p, i) => FL.cardHTML(p, i)).join("")}${c.picks.map(x => cardHTML(x, "campaign")).join("")}</div>
      <div class="grid-foot"><a class="btn btn-outline" href="${page("family/")}">${esc(t().all)}</a></div></div>`);
    s.id = "family";
    if (look) $(".grid", s).before(look);
    FL.bindCards(s);
    place(s, at);
  }
  function strip() {
    const at = $(".footer");
    if (!data.strip || !$("#shop") || !at || Date.now() - (+lsGet(STRIP) || 0) < MONTH) return;
    const s = make("aside", "fam-strip", `<div class="wrap"><h2>${esc(tr(data.strip.title))}</h2><ul>${data.shops.map(x => `<li><a href="${esc(out(x.url, "strip"))}" target="_blank" rel="noopener" aria-label="${esc(`${t().visit(tr(x.name))} (${t().newTab})`)}">
        ${x.logo ? `<span class="fam-logo"><img src="${esc(x.logo)}" alt="" loading="lazy" width="56" height="56" referrerpolicy="no-referrer" onerror="this.parentNode.remove()"></span>` : ""}<span><b>${esc(tr(x.name))}</b>${x.tagline ? `<small>${esc(tr(x.tagline))}</small>` : ""}</span><em>${esc(t().visit(tr(x.name)))}</em></a></li>`).join("")}</ul>
      <button class="icon-btn fam-x" type="button" aria-label="${esc(`${t().close}: ${tr(data.strip.title)}`)}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>`);
    $(".fam-x", s).onclick = () => { lsSet(STRIP, String(Date.now())); s.remove(); };
    place(s, at);
  }

  /* ---------- product page: a look after the related pieces, or one card «يكمّل اختيارك», and the set this piece belongs to. The page written by the server keeps room for them (#fam-slot) ---------- */
  const here = () => { const id = document.body.dataset.product || new URLSearchParams(location.search).get("id"); return (id && $("#related") && FL.prodOf(id)) || null; };
  function product(p, look) {
    const id = p && p.id;
    let slot = $("#fam-slot");
    if (!p) { if (slot) slot.remove(); return; }
    if (look) { const s = make("section", "section fam-look-sec", `<div class="wrap"></div>`); $(".wrap", s).append(look); place(s, $("#related"), true); }
    const m = look ? null : data.matches.product[id] || data.matches.category[p.cat] || data.matches.any;
    const set = data.bundles.find(b => b.parts.some(x => x.shop === ME && x.ok && x.product.id === id));
    const html = (m ? `<article class="fam-match"><div class="fam-ph">${imgHTML(m.product)}</div><div><p class="eyebrow dark">${esc(tr(m.label))}</p><h2>${esc(tr(m.product.title))}</h2>${m.note ? `<p class="fam-note">${esc(tr(m.note))}</p>` : ""}${priceHTML(m.product)}<small class="muted">${esc(t().sister(nameOf(m.shop)))}</small></div>${goHTML(m.shop, m.product, "match")}</article>` : "")
      + (set ? `<a class="fam-set" href="${page(`family/bundles/${encodeURIComponent(set.slug)}/`)}">${esc(t().part(tr(set.title)))}<svg class="arr" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6"/></svg></a>` : "");
    if (!html) { if (slot) slot.remove(); return; }
    if (slot) { slot.innerHTML = `<div class="wrap">${html}</div>`; return; }
    slot = make("section", "fam-slot", `<div class="wrap">${html}</div>`); slot.id = "fam-slot";
    place(slot, $("#related"));
  }

  /* ---------- a sister shop's code in the bag. The server works everything out (POST /family/quote); looking uses nothing up ---------- */
  let token = lsGet(KEY) || "", quote = null, note = "", busy = false, asked = "", seq = 0, timer = 0, open = false;
  const expired = x => { try { return JSON.parse(atob(x.split(".")[1].replace(/-/g, "+").replace(/_/g, "/"))).exp * 1000 < Date.now(); } catch { return true; } };
  if (token && (!FL.FAMILY_CODE.test(token) || expired(token))) { token = ""; lsSet(KEY, ""); }
  const keep = v => { token = v; asked = ""; quote = null; lsSet(KEY, v); };
  const lines = () => FL.state.cart.filter(l => !FL.isCustom(l)).map(l => ({ product_id: l.id, qty: l.qty }));

  function ask() {
    const items = lines(), sig = JSON.stringify([token, items]);
    if (sig === asked) return;
    asked = sig; quote = null; note = ""; clearTimeout(timer);
    const me = ++seq;
    busy = !!token && items.length > 0;
    if (!busy) return;
    timer = setTimeout(async () => {
      let r = null;
      try { r = await FL.api("/family/quote", { token, items }, 6000); } catch { r = null; }
      if (me !== seq) return; /* the bag has changed since */
      busy = false;
      if (r && r.status === 200 && r.json && Number.isInteger(r.json.discount)) quote = r.json;
      else { note = r && r.status === 422 ? "bad" : "net"; open = true; }
      FL.renderCart();
    }, 250);
  }

  function cart() {
    const form = $("#cart-form"), totals = $(".totals", form);
    $$(".fam-row", form).forEach(e => e.remove());
    let box = $("#fam-code");
    if (!data || !data.redeem || form.hidden) { if (box) box.hidden = true; return; }
    ask();
    if (!box) {
      box = make("div", "fam-code", ""); box.id = "fam-code";
      totals.after(box);
    }
    box.hidden = false;
    const typing = $("input", box), was = typing ? typing.value : "", focused = typing && document.activeElement === typing;
    if (quote) {
      box.innerHTML = `<p class="fam-on"><span><b>${esc(tr(quote.title))}</b>${quote.gift ? `<small>${esc(t().gift(tr(quote.gift)))}</small>` : ""}</span><button type="button" class="rm">${esc(t().off)}</button></p>${note ? `<small class="fam-msg" role="alert">${esc(t()[note])}</small>` : ""}`;
      $("button", box).onclick = () => { keep(""); note = ""; FL.renderCart(); };
      const row = (a, b, cls = "") => make("div", "fam-row " + cls, `<span>${esc(a)}</span><b>${b}</b>`), custom = FL.state.cart.some(FL.isCustom);
      totals.prepend(row(t().items, money(quote.items_total)), ...(quote.discount ? [row(t().line, `<bdi>− ${moneyText(quote.discount)}</bdi>`, "fam-off")] : []));
      $("#c-total").innerHTML = money(quote.total) + (custom ? ` <small>+ ${FL.u().pricePending}</small>` : "");
      $("#c-dep").innerHTML = money(quote.deposit_due);
      return;
    }
    box.innerHTML = `<details${open || token ? " open" : ""}><summary>${esc(t().codeQ)}</summary><div class="fam-in"><input type="text" dir="ltr" autocomplete="off" spellcheck="false" maxlength="400" aria-label="${esc(t().codeL)}"><button class="btn btn-outline" type="button"${busy ? " disabled" : ""}>${esc(busy ? "…" : t().apply)}</button></div>
      <small class="fam-msg" role="status">${esc(busy ? t().wait : note ? t()[note] : "")}</small>${token && !busy ? `<button type="button" class="rm">${esc(t().off)}</button>` : ""}</details>`;
    const input = $("input", box);
    input.value = was || token;
    if (focused) input.focus({ preventScroll: true });
    $("details", box).ontoggle = e => { open = e.target.open; };
    const apply = () => {
      const v = input.value.trim().replace(/^.*#family=/, "");
      open = true;
      if (!v) return input.focus();
      if (v.length > 400 || !FL.FAMILY_CODE.test(v)) { keep(""); asked = JSON.stringify(["", lines()]); note = "bad"; FL.renderCart(); return; }
      keep(v); FL.renderCart();
    };
    $(".fam-in button", box).onclick = apply;
    input.onkeydown = e => { if (e.key === "Enter") { e.preventDefault(); apply(); } };
    const rm = $(".rm", box);
    if (rm) rm.onclick = () => { keep(""); note = ""; open = false; input.value = ""; FL.renderCart(); };
  }

  /* ---------- what order.js asks ---------- */
  const benefit = () => token && quote ? Object.assign({ token }, quote) : null;
  const ready = () => { if (busy) toast(t().wait); return !busy; };
  const say = n => { note = n; open = true; FL.renderCart(); const b = $("#fam-code"); if (b) b.scrollIntoView({ block: "center" }); toast(t()[n]); };
  /* the order was not saved: say why. r: the server's answer, or null when there was none */
  function refused(r) {
    const e = (r && r.status === 422 && r.json && r.json.errors) || {};
    if (e.family_code) { keep(""); ask(); say("badEnd"); }
    else if (e.family_total) { asked = ""; ask(); say("changed"); }
    else say("netEnd");
  }
  /* the saved order's own numbers, for the WhatsApp message */
  function told(o, b) {
    if (!o || o.family_discount === undefined) return undefined;
    const title = b ? tr(b.title) : "", gift = (b && tr(b.gift)) || o.family_gift || "";
    return { total: o.total, deposit: o.deposit_due, lines: [...(o.family_discount ? [`${t().items}: ${moneyText(o.total + o.family_discount)}`, `${t().line}${title ? ` (${title})` : ""}: − ${moneyText(o.family_discount)}`] : []), ...(gift ? [`${t().giftLine}: ${gift}`] : [])] };
  }
  const used = () => { if (quote) keep(""); };

  /* ---------- the codes an order earned: on the thank-you panel and on the tracking page ---------- */
  function codes(box, list) {
    if (!box || !Array.isArray(list)) return;
    $$(".fam-gift", box).forEach(e => e.remove());
    list.forEach(c => {
      const d = new Date(c.expires_at), day = isNaN(d) ? "" : d.toLocaleDateString(L() === "ar" ? "ar-EG" : "en-GB", { day: "numeric", month: "long", timeZone: "Africa/Cairo" });
      const g = make("section", "fam-gift", `<p class="eyebrow dark">${esc(t().got)}</p><h3>${esc(tr(c.title))}</h3><p>${esc(tr(c.terms))}</p>
        <code dir="ltr" tabindex="0">${esc(c.token)}</code><small class="muted">${day ? esc(t().until(day)) + " · " : ""}${esc(t().once)}</small>
        <div><a class="btn btn-dark" href="${esc(c.url)}" target="_blank" rel="noopener">${esc(t().use(tr(c.shop_name)))}</a><button class="btn btn-outline" type="button">${esc(t().copy)}</button></div>`);
      $("button", g).onclick = async () => {
        try { await navigator.clipboard.writeText(c.token); toast(t().copied); }
        catch { const s = getSelection(), r = document.createRange(); r.selectNodeContents($("code", g)); s.removeAllRanges(); s.addRange(r); }
      };
      box.append(g);
    });
  }

  async function start() {
    const r = await FL.api("/family", undefined, 6000);
    if (!r || r.status !== 200 || !r.json || !r.json.on) { const s = $("#fam-slot"); if (s) s.remove(); return; }
    data = r.json;
    const p = here(), looks = data.looks || [], l = p ? lookFor(looks, p.id, p.cat) : data.campaign && $("#shop") ? looks[0] : null;
    const look = l ? await makeLook(l, p && p.id, p ? "h2" : "h3") : null;
    campaign(look); strip(); product(p, look); familyPage();
    if (data.redeem) {
      if (FL.familyArrived && token) { toast(t().kept); FL.familyArrived = false; }
      FL.renderCart();
    }
  }

  FL.family = { start, cart, benefit, ready, refused, told, used, codes, lookFor, thumbHTML };
})();
