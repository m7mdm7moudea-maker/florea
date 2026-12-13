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
      got: "هدية ليك من عائلتنا", until: d => `ساري لحد ${d}`, copy: "انسخ الكود", copied: "الكود اتنسخ", use: n => `استخدمه في ${n}`, once: "الكود بيتستخدم مرة واحدة."
    },
    en: {
      sister: n => `From our sister shop ${n} · separate order and delivery`, mark: "Our family of shops", see: n => `See it at ${n}`, ask: "Price on request", newTab: "opens in a new page",
      visit: n => `Visit ${n}`, close: "Hide", all: "See the whole collection", eye: "Our family of shops", part: t => `This piece is part of “${t}”`,
      codeQ: "Have a code from our family of shops?", codeL: "Family of shops code", apply: "Apply", off: "Remove the code", line: "Family of shops", items: "Products", gift: g => `A gift with your order: ${g}`, giftLine: "Family gift",
      bad: "This code isn't valid, or the offer isn't available right now", badEnd: "This code isn't valid, or the offer isn't available right now. We took it off, and the total is now without it. Please check it and send the order again.",
      changed: "The price changed while you were ordering. Please check the new total and send the order again.", net: "We can't check the code right now. Try again in a little while, or continue without it.",
      netEnd: "We couldn't register the order with the code, and nothing was sent. Press send again, or remove the code and order at the usual price.", wait: "One moment, we're working out the code", kept: "Your gift code is saved and will be applied in the bag 🤍", again: "Check the code",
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

  /* puts a section in without pushing what she is reading: at once when its place is off the screen, otherwise when it has scrolled off */
  function place(el, before) {
    const go = () => {
      const top = before.getBoundingClientRect().top;
      if (top > 0 && top < innerHeight) return false;
      before.before(el);
      if (top <= 0 && !(window.CSS && CSS.supports("overflow-anchor", "auto"))) scrollBy({ top: el.offsetHeight, behavior: "instant" });
      return true;
    };
    if (go()) return;
    const on = () => { if (go()) removeEventListener("scroll", on); };
    addEventListener("scroll", on, { passive: true });
  }
  const make = (tag, cls, html) => { const e = document.createElement(tag); e.className = cls; e.innerHTML = html; return e; };
  const page = path => `${L() === "en" ? "en/" : ""}${path}`;

  /* ---------- home ---------- */
  function campaign() {
    const c = data.campaign, at = $("#shop");
    if (!c || !at) return;
    const own = c.own.map(FL.prodOf).filter(Boolean);
    const s = make("section", "section fam-campaign", `<div class="wrap"><div class="sec-head row"><div><p class="eyebrow dark">${esc(t().eye)}</p><h2>${esc(tr(c.title))}</h2></div>${c.blurb ? `<p class="muted">${esc(tr(c.blurb))}</p>` : ""}</div>
      <div class="grid">${own.map((p, i) => FL.cardHTML(p, i)).join("")}${c.picks.map(x => cardHTML(x, "campaign")).join("")}</div>
      <div class="grid-foot"><a class="btn btn-outline" href="${page("family/")}">${esc(t().all)}</a></div></div>`);
    s.id = "family";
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

  /* ---------- product page: one card «يكمّل اختيارك», and the set this piece belongs to. The page written by the server keeps room for them (#fam-slot) ---------- */
  function product() {
    const id = document.body.dataset.product || new URLSearchParams(location.search).get("id"), p = id && $("#related") && FL.prodOf(id);
    let slot = $("#fam-slot");
    if (!p) { if (slot) slot.remove(); return; }
    const m = data.matches.product[id] || data.matches.category[p.cat] || data.matches.any;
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
    campaign(); strip(); product();
    if (data.redeem) {
      if (FL.familyArrived && token) { toast(t().kept); FL.familyArrived = false; }
      FL.renderCart();
    }
  }

  FL.family = { start, cart, benefit, ready, refused, told, used, codes };
})();
