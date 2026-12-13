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
      hint: "دوس على أي قطعة في الصورة", moments: "لحظات المشهد", play: "شغّل حركة المشهد", pause: "وقّف حركة المشهد", add: "ضيف للشنطة", look: "تسوّق المشهد", lookNote: "صورة تخيّلية للتنسيق. شكل كل قطعة الحقيقي في صفحتها.", here: "اللي بتتفرجي عليه", ours: "من فلوريا", details: "شوف التفاصيل", gone: "إقفال",
      got: "هدية ليك من عائلتنا", until: d => `ساري لحد ${d}`, copy: "انسخ الكود", copied: "الكود اتنسخ", use: n => `استخدمه في ${n}`, once: "الكود بيتستخدم مرة واحدة."
    },
    en: {
      sister: n => `From our sister shop ${n} · separate order and delivery`, mark: "Our family of shops", see: n => `See it at ${n}`, ask: "Price on request", newTab: "opens in a new page",
      visit: n => `Visit ${n}`, close: "Hide", all: "See the whole collection", eye: "Our family of shops", part: t => `This piece is part of “${t}”`,
      codeQ: "Have a code from our family of shops?", codeL: "Family of shops code", apply: "Apply", off: "Remove the code", line: "Family of shops", items: "Products", gift: g => `A gift with your order: ${g}`, giftLine: "Family gift",
      bad: "This code isn't valid, or the offer isn't available right now", badEnd: "This code isn't valid, or the offer isn't available right now. We took it off, and the total is now without it. Please check it and send the order again.",
      changed: "The price changed while you were ordering. Please check the new total and send the order again.", net: "We can't check the code right now. Try again in a little while, or continue without it.",
      netEnd: "We couldn't register the order with the code, and nothing was sent. Press send again, or remove the code and order at the usual price.", wait: "One moment, we're working out the code", kept: "Your gift code is saved and will be applied in the bag 🤍", again: "Check the code",
      hint: "Tap any piece in the picture", moments: "Moments of the scene", play: "Play the scene", pause: "Pause the scene", add: "Add to bag", look: "Shop the scene", lookNote: "An imagined picture, to show the pieces together. Each piece is shown as it really is on its own page.", here: "You're looking at it", ours: "From Floréa", details: "See details", gone: "Close",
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
  /* a look of more than one moment: a button for each, and one that stops the change and starts it. Their room is kept from the start (.wait) until they can be pressed */
  const ICON = { pause: "M9 6v12M15 6v12", play: "M8 5.5v13l10.5-6.5Z" };
  const momentsHTML = names => `${names.map((n, i) => `<button class="fam-moment-btn" type="button" aria-pressed="${!i}">${esc(tr(n))}</button>`).join("")}<button class="icon-btn fam-play" type="button"></button>`;
  const namesOf = l => [l.label, ...l.frames.map(f => f.label)];
  const lookHTML = (l, now, h) => `<div class="fam-look-head"><p class="eyebrow dark">${esc(t().look)}</p><${h}>${esc(tr(l.title))}</${h}></div>
    <div class="fam-stage"><p class="fam-hint">${esc(t().hint)}</p><div class="fam-scene" style="aspect-ratio:${+l.width}/${+l.height}"><img class="fam-base" src="${esc(lookSrc(l, "base", 800))}" srcset="${esc(lookSet(l, "base"))}" sizes="${LOOK_SIZES}" alt="${esc(tr(l.alt))}" width="${+l.width}" height="${+l.height}" loading="lazy"></div>${l.frames ? `<div class="fam-moments wait" role="group" aria-label="${esc(t().moments)}">${momentsHTML(namesOf(l))}</div>` : ""}</div>
    <small class="fam-look-note muted">${esc(t().lookNote)}</small>
    <ul class="fam-pieces" tabindex="-1">${piecesOf(l).map(p => `<li data-key="${esc(p.key)}">${thumbHTML(l, p)}<div class="fam-piece"><b>${esc(tr(p.title))}</b><small>${whoHTML(p)}</small>${priceHTML(p)}${p.id === now && p.shop === ME ? `<em class="fam-here">${esc(t().here)}</em>` : ""}</div>
      <div class="fam-acts">${actsHTML(p, now)}</div></li>`).join("")}</ul>`;
  const geometry = async l => { try { const r = await fetch(`family-looks/${encodeURIComponent(l.slug)}/look.json?v=${encodeURIComponent(l.v)}`), j = r.ok ? await r.json() : null; return j && Array.isArray(j.layers) ? j : null; } catch { return null; } };
  const buttons = root => $$("[data-part]", root).forEach(b => b.onclick = () => FL.addToCart(b.dataset.part, 1));

  /* ---------- what moves in a look: its pieces light up one after another, and then comes its next moment. Nothing here knows about the page.
     size: how many moments. count(n): how many pieces moment n has. seen(): enough of the picture is on the screen. free(): nobody is busy
     with it. calm(): less motion is wanted. load(n): its pictures are ready (a promise; false: it is out). swap(n): shows it, and says how
     long that takes. light(i): lights one piece, or none (null). hold(): its tag is under the mouse, so it stays. draw(): the buttons. quiet: a visitor who has opened a card already ---------- */
  const LIT = 1000, DARK = 300, REST = 1500, FADE = 900, SOON = 600;
  function player({ size, count, seen, free, calm, load, swap, light, draw, hold = () => false, quiet = false }) {
    const out = new Set();
    /* playing: the moments change by themselves. lap: this moment's pieces still have their turns to take */
    let at = 0, want = 0, playing = !quiet && size > 1, lap = !quiet, piece = 0, lit = false, timer = 0, turn = 0, until = 0;
    const next = (by = 1) => { let n = at; do n = (n + by + size) % size; while (out.has(n) && n !== at); return n; };
    const dark = () => { if (lit) { lit = false; light(null); } };
    /* from the start, or after an interruption: the piece that was cut off has its turn again */
    const arm = () => {
      clearTimeout(timer);
      if (lit) piece--;
      dark();
      if ((lap || playing) && !calm() && seen()) timer = setTimeout(step, Math.max(lap ? SOON : REST, until - Date.now()));
    };
    function step() {
      if (calm() || !seen()) return;
      if (!free()) { timer = setTimeout(step, SOON); return; }
      if (lap && piece < count(at)) {
        lit = true; light(piece++);
        const end = () => { if (hold()) timer = setTimeout(end, DARK); else { dark(); timer = setTimeout(step, DARK); } };
        timer = setTimeout(end, LIT);
        return;
      }
      const more = playing && next() !== at;
      if (lap) { lap = false; if (more) timer = setTimeout(step, REST); else { playing = false; draw(); } return; }
      if (more) to(next(), true);
    }
    /* auto: the change is its own, so it gives way to a visitor who came while the pictures were on their way */
    async function to(n, auto) {
      const me = ++turn;
      clearTimeout(timer);
      if (lit) piece--;
      dark();
      if (!auto) { want = n; draw(); }
      const ok = await load(n);
      if (!ok) out.add(n);
      if (me !== turn) return false;
      /* one change at a time: a press in the middle of a fade waits for its end */
      const left = until - Date.now();
      if (ok && left > 0) { await new Promise(done => setTimeout(done, left)); if (me !== turn) return false; }
      const go = ok && (!auto || (playing && seen() && free()));
      if (go && n !== at) { at = n; piece = 0; lap = !quiet; until = Date.now() + swap(n); }
      want = at; draw();
      arm();
      if (go) ahead();
      return go;
    }
    /* the one after this is brought early, and only to a visitor who has the picture on the screen */
    const ahead = async () => { const n = next(); if (n !== at && !(await load(n))) { out.add(n); draw(); } };
    /* a card was opened, or the pause was pressed: nothing starts again by itself */
    const stop = () => { quiet = true; playing = lap = false; clearTimeout(timer); dark(); draw(); };
    return {
      arm, ahead, stop, next, out, draw,
      /* the picture has come back on the screen: one more round, if nobody has stopped it */
      again: () => { if (!quiet && !playing && !lap) { lap = true; piece = 0; draw(); } arm(); },
      /* a moment the visitor chose: they stay in it, and its pieces take their turns once */
      go: n => { playing = false; draw(); return n === at && want === at ? Promise.resolve(true) : to(n); },
      toggle: () => { if (playing || lap) return stop(); quiet = false; playing = size > 1; lap = true; piece = 0; draw(); arm(); },
      get at() { return at; }, get want() { return want; }, get moving() { return playing || lap; }
    };
  }

  /* where a piece's tag goes, in pixels: inside the picture (W x H), off the piece itself (poly), as near its dot (at) as it can, and better not over another dot.
     size: the tag's. When the piece leaves no room at all, the place that covers the least of it */
  function tagAt({ W, H, w, h, poly, at, dots = [] }) {
    const PAD = 6, GAP = 8, inside = (x, y) => { let r = false; for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) { const [a, b] = poly[i], [c, d] = poly[j]; if (b > y !== d > y && x < (c - a) * (y - b) / (d - b) + a) r = !r; } return r; };
    const range = (from, to) => { const r = []; for (let v = from; v < to; v += 8) r.push(v); r.push(Math.max(from, to)); return r; };
    let best = null;
    for (const y of range(PAD, H - h - PAD)) for (const x of range(PAD, W - w - PAD)) {
      let over = poly.filter(([a, b]) => a > x - GAP && a < x + w + GAP && b > y - GAP && b < y + h + GAP).length;
      for (let i = 0; i <= 6; i++) for (let j = 0; j <= 4; j++) if (inside(x - GAP + (w + 2 * GAP) * i / 6, y - GAP + (h + 2 * GAP) * j / 4)) over++;
      const near = Math.hypot(Math.max(x - at[0], 0, at[0] - x - w), Math.max(y - at[1], 0, at[1] - y - h));
      const hides = dots.filter(([a, b]) => a > x - 16 && a < x + w + 16 && b > y - 16 && b < y + h + 16).length;
      const cost = over * 1000 + hides * 60 + near;
      if (!best || cost < best.cost) best = { x, y, over, cost };
    }
    return best;
  }

  /* makes a look's picture answer: the cut-out pieces, the places to press, the dots, and the card one opens */
  const OPENED = "fl-family-look";
  const opened = v => { try { return v ? sessionStorage.setItem(OPENED, "1") : sessionStorage.getItem(OPENED); } catch { return null; } };
  function wire(box, l, geo, now) {
    const gone = () => (box.closest(".fam-look-sec") || box).remove();
    const scene = $(".fam-scene", box), nav = $(".fam-moments", box), pieces = piecesOf(l), pc = v => (v * 100).toFixed(2) + "%";
    const itemsOf = layers => layers.map(g => ({ g, p: pieces.find(p => p.key === g.key) })).filter(x => x.p).sort((a, b) => a.g.z - b.g.z);
    /* the moments. The first is the look itself; each has a sheet of its own (host) over the others, and only the one shown can be pressed, reached or read */
    const first = { dir: "", label: l.label, items: itemsOf(geo.layers) }, moments = [first];
    if (first.items.length < 2) { gone(); return; }
    if (nav && l.frames) l.frames.forEach(f => { const g = (geo.frames || []).find(x => x.key === f.key); if (g) moments.push({ dir: f.key + "/", label: f.label, alt: f.alt, items: itemsOf(g.layers) }); });
    /* the order the pieces light up in: as one reads, from the top, and along a line from the side the language starts at */
    const line = x => Math.round(x.g.spot[1] / .08), side = L() === "ar" ? -1 : 1;
    moments.forEach(m => { m.turns = m.items.slice().sort((a, b) => line(a) - line(b) || side * (a.g.spot[0] - b.g.spot[0])); });
    const base = $(".fam-base", scene);
    /* a picture of the scene that does not come: the whole section goes, not half of it */
    box.addEventListener("error", e => { if (first.host.contains(e.target) && e.target.matches(".fam-base, .fam-layer")) gone(); }, true);
    if (base.complete && base.currentSrc && !base.naturalWidth) { gone(); return; }

    const pop = make("dialog", "fam-pop", ""), shine = make("i", "fam-shine", ""), tag = make("div", "fam-tag", "");
    [shine, tag].forEach(e => e.setAttribute("aria-hidden", "true"));
    let back = null, lit = null;
    const hot = item => { scene.classList.toggle("is-hot", !!item); $$(".fam-layer.hot", scene).forEach(i => i.classList.remove("hot")); if (item) item.layer.classList.add("hot"); };
    const away = e => { if (!pop.contains(e.target) && !e.target.closest(".fam-hits polygon, .fam-dot")) pop.close(); };
    const esckey = e => { if (e.key === "Escape") { e.preventDefault(); pop.close(); } };
    /* from: what was pressed, for the focus to go back to */
    function open(item, from = item.dot) {
      const { g, p } = item;
      turns.stop(); opened(true);
      pop.setAttribute("aria-label", tr(p.title));
      pop.innerHTML = `<button class="icon-btn fam-pop-x" type="button" aria-label="${esc(t().gone)}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button><div class="fam-pop-in">${imgHTML(p)}<div><b>${esc(tr(p.title))}</b><small>${whoHTML(p)}</small>${priceHTML(p)}${p.id === now && p.shop === ME ? `<em class="fam-here">${esc(t().here)}</em>` : ""}</div></div><div class="fam-acts">${actsHTML(p, now)}</div>`;
      buttons(pop);
      $(".fam-pop-x", pop).onclick = () => pop.close();
      back = from; hot(item);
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
      const b = back; back = null; hot(null); if (b) b.focus({ preventScroll: true });
    });
    pop.addEventListener("click", e => { if (e.target === pop) pop.close(); }); /* the dimmed page behind the sheet */

    /* a moment's pieces over its picture: each one's image, the area that answers, and its dot */
    function fill({ items, dir, host }) {
      const layers = [], dots = [], svg = document.createElementNS(SVG, "svg");
      svg.setAttribute("viewBox", "0 0 1 1"); svg.setAttribute("preserveAspectRatio", "none"); svg.setAttribute("aria-hidden", "true"); svg.setAttribute("class", "fam-hits");
      items.forEach(item => {
        const { g, p } = item, [x, y, w, h] = g.box;
        const layer = document.createElement("img");
        layer.className = "fam-layer"; layer.alt = ""; if (!dir) layer.loading = "lazy"; layer.sizes = LOOK_SIZES; layer.srcset = lookSet(l, dir + g.key); layer.src = lookSrc(l, dir + g.key, 800);
        Object.assign(layer.style, { left: pc(x), top: pc(y), width: pc(w), height: pc(h) });
        const area = document.createElementNS(SVG, "polygon"), here = p.shop === ME && p.id === now;
        area.setAttribute("points", g.hit.map(q => q.join(",")).join(" "));
        const dot = make("button", "fam-dot" + (here ? " here" : ""), here ? `<span>${esc(t().here)}</span>` : "");
        dot.type = "button"; dot.setAttribute("aria-haspopup", "dialog");
        dot.setAttribute("aria-label", [tr(p.title), p.price === null ? t().ask : moneyText(p.price), p.shop === ME ? t().ours : nameOf(p.shop), here ? t().here : ""].filter(Boolean).join(L() === "ar" ? "، " : ", "));
        Object.assign(dot.style, { left: pc(g.spot[0]), top: pc(g.spot[1]) });
        [area, dot].forEach(e => {
          e.addEventListener("pointerenter", v => { if (v.pointerType === "mouse" && !pop.open) { turns.arm(); hot(item); } });
          e.addEventListener("pointerleave", () => { if (!pop.open) hot(null); });
          e.addEventListener("click", () => open(item));
        });
        dot.addEventListener("focus", () => { if (!pop.open && dot.matches(":focus-visible")) hot(item); });
        dot.addEventListener("blur", () => { if (!pop.open) hot(null); });
        item.layer = layer; item.dot = dot; layers.push(layer); svg.append(area); dots.push(dot);
      });
      host.append(...layers, svg, ...dots);
      return layers;
    }
    first.host = make("div", "fam-moment on", ""); first.host.append(base); scene.prepend(first.host); fill(first);
    first.ready = Promise.resolve(true);
    const load = n => moments[n].ready || (moments[n].ready = (async () => {
      const m = moments[n], img = new Image();
      m.host = make("div", "fam-moment", ""); m.host.inert = true;
      img.className = "fam-base"; img.alt = tr(m.alt); img.width = +l.width; img.height = +l.height; img.sizes = LOOK_SIZES; img.srcset = lookSet(l, m.dir + "base"); img.src = lookSrc(l, m.dir + "base", 800);
      m.host.append(img);
      try { await Promise.all([img, ...fill(m)].map(i => i.decode())); } catch { return false; }
      tag.before(m.host);
      void m.host.offsetWidth; /* so that its first change is a fade too */
      return true;
    })());

    /* a piece's turn: brighter, with a light that passes over it once, a bigger dot, and a tag with its name and price */
    function light(i) {
      if (lit) { lit.layer.classList.remove("lit"); lit.dot.classList.remove("lit"); lit = null; tag.classList.remove("on"); shine.remove(); }
      if (i === null) return;
      const item = moments[turns.at].turns[i], { g, p } = item, W = scene.clientWidth, H = scene.clientHeight, px = ([x, y]) => [x * W, y * H];
      lit = item;
      item.layer.classList.add("lit"); item.dot.classList.add("lit");
      shine.style.cssText = item.layer.style.cssText;
      shine.style.webkitMaskImage = shine.style.maskImage = `url("${item.layer.currentSrc || item.layer.src}")`;
      item.layer.after(shine);
      tag.innerHTML = `<b>${esc(tr(p.title))}</b><span>${p.price === null ? esc(t().ask) : money(p.price)}</span>`;
      tag.style.left = tag.style.top = "0";
      const at = tagAt({ W, H, w: tag.offsetWidth, h: tag.offsetHeight, poly: g.hit.map(px), at: px(g.spot), dots: moments[turns.at].items.flatMap(x => { const [a, b] = px(x.g.spot); return x.dot.matches(".here") ? [[a, b], [a - 34, b + 27], [a, b + 27], [a + 34, b + 27]] : [[a, b]]; }) });
      tag.style.left = at.x + "px"; tag.style.top = at.y + "px"; tag.classList.add("on");
    }
    tag.onclick = () => { if (lit) open(lit); };

    const still = matchMedia("(prefers-reduced-motion:reduce)"), calm = () => still.matches, tabs = () => nav ? $$(".fam-moment-btn", nav) : [];
    const busy = () => document.hidden || document.querySelector("dialog[open]") || document.body.classList.contains("cart-open") || document.querySelector("#drawer-nav.open");
    let ratio = 0, over = false;
    const turns = player({
      size: moments.length, count: n => moments[n].turns.length, quiet: !!opened(), calm, load, light, hold: () => tag.matches(":hover"),
      seen: () => ratio >= .6 && !document.hidden, free: () => !over && !busy() && !scene.querySelector(":focus-visible"),
      swap(n) {
        const had = scene.contains(document.activeElement) && !pop.contains(document.activeElement);
        hot(null);
        moments.forEach((m, i) => { if (m.host) { m.host.classList.toggle("on", i === n); m.host.inert = i !== n; } });
        if (had && tabs()[n]) tabs()[n].focus({ preventScroll: true }); /* what had the focus has just gone */
        return calm() ? 0 : FADE;
      },
      draw() {
        if (!nav) return;
        tabs().forEach((b, i) => { b.hidden = turns.out.has(i); b.setAttribute("aria-pressed", String(i === turns.want)); });
        const b = $(".fam-play", nav), name = turns.moving ? t().pause : t().play;
        b.hidden = calm(); b.setAttribute("aria-label", name); b.title = name;
        b.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${turns.moving ? ICON.pause : ICON.play}"/></svg>`;
        /* only the first is left: nothing to choose, and its room stays so the page does not move */
        nav.classList.toggle("wait", turns.out.size >= moments.length - 1);
      }
    });
    scene.append(tag, pop);
    buttons(box);
    still.addEventListener("change", () => { if (nav) turns.draw(); turns.arm(); });
    new IntersectionObserver(es => {
      const was = ratio; ratio = es[es.length - 1].intersectionRatio;
      if (ratio > 0 && !was) turns.ahead();
      if (ratio >= .6 && was < .6) turns.again(); else if (ratio < .6 && was >= .6) turns.arm();
    }, { threshold: [0, .01, .6] }).observe(scene);
    document.addEventListener("visibilitychange", () => turns.arm());
    scene.addEventListener("pointerenter", e => { if (e.pointerType === "mouse") over = true; }); /* the piece that is lit ends its turn, so that its tag can be pressed */
    scene.addEventListener("pointerleave", e => { if (e.pointerType === "mouse") { over = false; turns.arm(); } });
    scene.addEventListener("focusin", () => turns.arm());
    scene.addEventListener("focusout", () => turns.arm());
    if (!nav) return;
    if (moments.length < 2) { nav.classList.add("wait"); return; }

    nav.innerHTML = momentsHTML(moments.map(m => m.label));
    tabs().forEach((b, i) => b.onclick = () => turns.go(i));
    $(".fam-play", nav).onclick = () => turns.toggle();
    turns.draw();
    /* a finger that goes across changes the moment; one that goes down scrolls the page (touch-action in family.css); one that stays presses */
    let from = null, slid = false;
    scene.classList.add("has-moments");
    scene.addEventListener("pointerdown", e => { slid = false; from = e.pointerType !== "mouse" && e.isPrimary && !pop.contains(e.target) ? [e.clientX, e.clientY] : null; });
    scene.addEventListener("pointercancel", () => { from = null; });
    scene.addEventListener("pointerup", e => {
      if (!from || !e.isPrimary) return;
      const dx = e.clientX - from[0], dy = e.clientY - from[1]; from = null;
      if (Math.abs(dx) < 40 || Math.abs(dx) < Math.abs(dy) * 1.5) return;
      slid = true; turns.go(turns.next((dx > 0) === (L() === "ar") ? 1 : -1));
    });
    scene.addEventListener("click", e => { if (slid) { slid = false; e.stopPropagation(); e.preventDefault(); } }, true);
    /* the list has every piece always: its name opens the piece's card, in this moment or in the first that has it */
    $$(".fam-pieces li", box).forEach(li => {
      const b = $(".fam-piece b", li), has = m => m.items.find(x => x.g.key === li.dataset.key);
      if (!has(first)) return;
      const pick = make("button", "fam-pick", esc(b.textContent)); pick.type = "button"; pick.setAttribute("aria-haspopup", "dialog");
      b.replaceChildren(pick);
      pick.onclick = async () => {
        turns.stop();
        if (!has(moments[turns.at]) && !(await turns.go(moments.findIndex((m, i) => has(m) && !turns.out.has(i))))) return;
        open(has(moments[turns.at]), pick);
      };
    });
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

  FL.family = { start, cart, benefit, ready, refused, told, used, codes, lookFor, thumbHTML, player, tagAt };
})();
