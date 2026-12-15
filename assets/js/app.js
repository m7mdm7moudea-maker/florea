/* Floréa storefront — vanilla JS, no build step */
(() => {
  const FL = window.FL;
  const {$, $$, IMG, small, srcset, esc, EN, AR, UI, COLORS, state, L, u, tx, pName, catOf, waLink, toast,
    imgsOf, altOf, home, cardHTML, bindCards, applyI18n, addToCart, renderCart, renderPromo, renderGov, initCommon} = FL;

  /* ---------- draw: titles and meta tags are in the page itself, one page per language ---------- */
  function applyLang() {
    applyI18n(); renderAll();
  }

  /* ---------- hero ---------- */
  const BASE = ["flower-box", "chenille-tulips", "gift-arrangement", "makers-studio", "seasonal-gifting"];
  /* an active season adds its occasion photo as slide 2 (theme.js sets FL.theme before the first render) */
  const seasonSlides = () => FL.theme && FL.theme.occ ? [BASE[0], "occ:" + FL.theme.occ, ...BASE.slice(1)] : BASE;
  /* bright photos carry dark text (style: .hero.is-light) */
  const LIGHT = ["flower-box"];
  const heroTone = () => $(".hero").classList.toggle("is-light", LIGHT.includes(SLIDES[slide]));
  let SLIDES = BASE, slide = 0, slideTimer, heroMore = false, hovering = false, paused = false;
  const reduceMotion = matchMedia("(prefers-reduced-motion: reduce)");
  /* the moving hero (hero-bloom.js): its slides are the bouquet's colours */
  let bloom = false;
  const isBloom = () => !!FL.bloom && window.flTheme(FL.catalog.settings.theme, 1).hero === "bloom";
  const heroPic = (i, d) => {
    const s = SLIDES[i];
    return s.startsWith("occ:") ? `<img src="assets/img/occ/${s.slice(4)}-social-portrait.webp" alt="" width="1080" height="1350">`
      : `<source media="(max-width:767px)" srcset="assets/img/hero/${s}-mobile.webp">
      <source media="(min-width:1400px)" srcset="assets/img/hero/${s}-${d}-1920.webp">
      <img src="assets/img/hero/${s}-${d}-1280.webp" alt="" width="1280" height="720">`;
  };
  const heroShell = (i, d, inner = "") => `<picture data-d="${d}" class="${SLIDES[i].startsWith("occ:") ? "season-pic" : ""}">${inner}</picture>`;
  /* slide 1 is in index.html (and preloaded). The others are fetched one by one, each a turn before it shows */
  function fetchSlide(i) {
    i %= SLIDES.length;
    const p = $("#hero-slides").children[i];
    if (p && !p.firstElementChild) p.innerHTML = heroPic(i, p.dataset.d);
  }
  function addMoreSlides() {
    const box = $("#hero-slides"), d = L() === "ar" ? "rtl" : "ltr";
    heroMore = true;
    if (bloom || box.children.length > 1) return;
    box.insertAdjacentHTML("beforeend", SLIDES.map((_, i) => i ? heroShell(i, d) : "").join(""));
    fetchSlide(slide); fetchSlide(slide + 1);
    showSlide();
  }
  /* the photo on screen stays until the next one has arrived: on a slow line a turn never shows an empty hero */
  function showSlide() {
    const pics = $$("#hero-slides picture"), p = pics[slide], img = p && $("img", p);
    if (!img) return;
    if (!pics.some(x => x.classList.contains("on"))) pics[0].classList.add("on");
    const turn = () => {
      if (bloom || !p.isConnected || $("#hero-slides").children[slide] !== p) return;
      heroTone();
      pics.forEach(x => x.classList.toggle("on", x === p));
    };
    if (img.complete) turn(); else img.onload = img.onerror = turn;
  }
  const pauseBtn = () => `<li><button type="button" class="hero-pause" aria-pressed="${paused}" aria-label="${paused ? u().playMotion : u().pauseMotion}"><svg class="i-pause" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg></button></li>`;
  function renderHero() {
    const d = L() === "ar" ? "rtl" : "ltr", box = $("#hero-slides"), f = box.firstElementChild;
    bloom = isBloom();
    if (bloom) $("#hero-dots").setAttribute("aria-label", L() === "ar" ? "لون البوكيه" : "Bouquet colour");
    if (bloom) { SLIDES = FL.bloom.colours; slide %= SLIDES.length; return renderBloomDots(); }
    SLIDES = seasonSlides();
    if (!(f && f.dataset.d === d)) box.innerHTML = heroShell(0, d, heroPic(0, d));
    while (box.children.length > 1) box.lastElementChild.remove();
    if (heroMore) addMoreSlides(); else { heroTone(); showSlide(); }
    $("#hero-dots").innerHTML = SLIDES.map((_, i) => `<li><button type="button" class="${i === slide ? "on" : ""}" aria-label="${u().slide(i + 1, SLIDES.length)}"${i === slide ? ' aria-current="true"' : ""}></button></li>`).join("")
      + pauseBtn();
    dotClicks();
  }
  function dotClicks() {
    $$("#hero-dots button:not(.hero-pause)").forEach((b, i) => b.onclick = () => goSlide(i));
    $(".hero-pause").onclick = toggleMotion;
  }
  function renderBloomDots() {
    const ar = L() === "ar";
    $("#hero-dots").innerHTML = `<li class="hb-cap" aria-hidden="true">${ar ? "غيّر لون البوكيه" : "Change the colour"}</li>`
      + SLIDES.map((c, i) => `<li><button type="button" class="hb-dot${i === slide ? " on" : ""}" style="--c:${c.dot}" aria-label="${ar ? c.ar : c.en}"${i === slide ? ' aria-current="true"' : ""}></button></li>`).join("") + pauseBtn();
    dotClicks();
  }
  /* the first photo stays longer: it holds the page's title, and the second one is fetched after the rest of the page is done */
  let turned = false;
  function startTimer() {
    clearInterval(slideTimer);
    $("#hero-dots").style.setProperty("--turn", turned ? "6s" : "9s"); /* the line that fills under the photo */
    if (!reduceMotion.matches && !paused && !hovering) slideTimer = setInterval(() => { if (!document.hidden && scrollY < innerHeight * .7 && (bloom || $("#hero-slides").children[slide]?.classList.contains("on"))) goSlide(slide + 1); }, bloom ? 11000 : turned ? 6000 : 9000);
  }
  function toggleMotion() {
    paused = !paused;
    document.documentElement.classList.toggle("motion-paused", paused);
    const b = $(".hero-pause"); b.setAttribute("aria-pressed", paused); b.setAttribute("aria-label", paused ? u().playMotion : u().pauseMotion);
    startTimer();
  }
  function goSlide(i) {
    slide = (i + SLIDES.length) % SLIDES.length;
    turned ||= !!slide;
    if (bloom) FL.bloom.go(slide);
    else {
      if (!heroMore && slide) addMoreSlides();
      fetchSlide(slide); if (heroMore) fetchSlide(slide + 1);
      showSlide();
    }
    $$("#hero-dots button:not(.hero-pause)").forEach((b, j) => {
      b.classList.remove("on"); b.removeAttribute("aria-current");
      if (j === slide) { void b.offsetWidth; b.classList.add("on"); b.setAttribute("aria-current", "true"); }
    });
    startTimer();
  }

  /* ---------- most loved rail ---------- */
  const P = () => FL.catalog.products;
  const txt = k => L() === "ar" ? AR[k] : EN[k];
  /* ---------- new in: products flagged "new" in the dashboard, two photos each ---------- */
  let newIO;
  function renderNew() {
    /* at most seven, one per category in turn, so the section stays varied; the shop grid has them all */
    const by = FL.catalog.categories.map(c => P().filter(p => p.new && p.cat === c.id)), list = [], rail = $("#new-rail");
    for (let i = 0; list.length < 7 && by.some(a => a[i]); i++) by.forEach(a => a[i] && list.length < 7 && list.push(a[i]));
    $("#new").hidden = !list.length;
    rail.classList.toggle("is-seven", list.length === 7);
    rail.innerHTML = list.map((p, i) => cardHTML(p, i, i ? "new" : "lead")).join("");
    bindCards(rail);
    /* the second photo is fetched only when its card comes near the screen */
    if (!("IntersectionObserver" in window)) return;
    newIO?.disconnect();
    newIO = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { newIO.unobserve(e.target); FL.addAlt(e.target); } }), { rootMargin: "200px" });
    $$(".card-img[data-alt]", rail).forEach(a => newIO.observe(a));
  }
  /* ---------- everyday crochet: the second photo (in use) of one piece opens its category ---------- */
  const DAILY = [["winter", "scarf-rose"], ["bags", "bag-bow"], ["books", "book-ribbon"]];
  function renderDaily() {
    const list = DAILY.map(([cat, id]) => { const own = P().filter(p => p.cat === cat), p = own.find(x => x.id === id) || own[0]; return p && [catOf(cat), own.length, p]; }).filter(Boolean);
    $("#daily").hidden = list.length < 2;
    $("#daily-rail").innerHTML = list.map(([c, n, p]) => { const src = imgsOf(p)[1] || imgsOf(p)[0]; return `<a class="daily-tile" href="${home(`?cat=${esc(c.id)}#shop`)}" data-go="${esc(c.id)}">
        <span class="daily-ph"><img src="${small(src)}" srcset="${small(src)} 400w, ${src} 800w" sizes="(min-width:1000px) 400px, 74vw" alt="${esc(pName(p))}" loading="lazy" width="800" height="1000" onerror="window.FL&&FL.imgFallback(this)"></span>
        <b>${esc(tx(c))}</b><small>${u().items(n)}</small></a>`; }).join("");
    $$("#daily-rail a").forEach(a => a.onclick = e => {
      if (e.metaKey || e.ctrlKey || e.shiftKey) return;
      e.preventDefault();
      FL.showCat(a.dataset.go);
    });
  }
  /* ---------- photo bouquets ---------- */
  const PHOTO_CAT = "photo-bouquets";
  function renderPhotos() {
    const list = P().filter(p => p.cat === PHOTO_CAT), rail = $("#photo-rail");
    $("#photos").hidden = !list.length;
    rail.innerHTML = list.slice(0, 8).map((p, i) => cardHTML(p, i, "new")).join("");
    $("#photo-all").parentElement.hidden = list.length <= 4;
    bindCards(rail);
  }
  function renderLoved() {
    const list = P().filter(p => p.best);
    $("#loved").hidden = !list.length;
    $("#loved-rail").innerHTML = list.map((p, i) => cardHTML(p, i, "big")).join("");
    bindCards($("#loved-rail"));
    /* the same list for search engines: written from data/catalog.json by build-pages.mjs, kept in step with the dashboard here */
    const ld = $("#ld-loved");
    if (ld && list.length) ld.textContent = JSON.stringify({ ...JSON.parse(ld.textContent), itemListElement: list.map((p, i) => ({ "@type": "ListItem", position: i + 1, name: pName(p), url: `${window.FLOREA.siteUrl}/${L() === "en" ? "en/" : ""}products/${encodeURIComponent(p.id)}.html` })) }).replace(/</g, "\\u003c");
  }

  /* ---------- categories: photo tiles that filter the grid below ---------- */
  function renderCats() {
    const ph = p => `<img src="${small(imgsOf(p)[0])}" alt="${esc(pName(p))}" loading="lazy" width="400" height="500" onerror="window.FL&&FL.imgFallback(this)">`;
    const tile = (id, label, n, img, cls = "") => `<button class="cat${cls}" type="button" data-cat="${id}" aria-pressed="${state.filter === id}">
        <span class="cat-ph">${img}</span><b>${label}</b><small>${u().items(n)}</small></button>`;
    $("#cat-rail").innerHTML = tile("all", u().all, P().length, `<img src="assets/img/brand/bouquet-chenille-sm.webp" alt="" width="175" height="217" loading="lazy">`, " cat-all")
      + FL.catalog.categories.map(c => { const own = freshFirst(P().filter(p => p.cat === c.id)); return own.length ? tile(c.id, esc(tx(c)), own.length, ph(own[0])) : ""; }).join("");
    const n = $$("#cat-rail .cat").length;
    $("#cat-rail").style.setProperty("--cols", n > 11 ? Math.ceil(n / 2) : n);
    $$("#cat-rail .cat").forEach(b => b.onclick = () => { openShelf(b.dataset.cat); $(".grid-head").scrollIntoView({ behavior: "smooth" }); });
  }

  /* ---------- shop grid ---------- */
  const openShelf = (id, sub = "") => { state.filter = id; state.sub = sub; extra = 0; renderShop(); };
  /* what the open shelf holds: one category, or several under one name */
  const shelf = (id = state.filter) => FL.FAMILIES[id] || [id];
  const inShelf = (id, sub) => P().filter(p => shelf(id).includes(p.cat) && (!sub || p.sub === sub));
  /* buttons above the grid: the groups inside a category, or the categories of a family. Empty ones are left out */
  function renderSubs() {
    const f = state.filter, box = $("#grid-subs"), family = Object.keys(FL.FAMILIES).find(k => k === f || FL.FAMILIES[k].includes(f));
    const list = family ? FL.FAMILIES[family].filter(c => inShelf(c).length).map(c => [c, "", tx(catOf(c))])
      : (FL.GROUPS[f] || []).filter(s => inShelf(f, s).length).map(s => [f, s, txt("g_" + s)]);
    box.hidden = list.length < 2;
    box.innerHTML = box.hidden ? "" : [[family || f, "", u().all], ...list].map(([c, s, l]) => `<button type="button" data-cat="${esc(c)}" data-sub="${esc(s)}" aria-pressed="${c === f && s === state.sub}">${esc(l)}</button>`).join("");
    $$("button", box).forEach((b, i) => b.onclick = () => { openShelf(b.dataset.cat, b.dataset.sub); $$("button", box)[i]?.focus({ preventScroll: true }); });
  }
  const mqT = matchMedia("(min-width:768px)"), mqD = matchMedia("(min-width:1100px)");
  const cols = () => mqD.matches ? 4 : mqT.matches ? 3 : 2;
  /* the grid grows by STEP pieces per tap, so a long catalog never lands on a phone in one go */
  const STEP = 12;
  let extra = 0, sort = "";
  const SORTS = { new: (a, b) => b.new - a.new, low: (a, b) => a.price - b.price, high: (a, b) => b.price - a.price };
  function renderSort() {
    const s = $("#grid-sort");
    s.innerHTML = [["", u().sortBest], ["new", u().sortNew], ["low", u().sortLow], ["high", u().sortHigh]].map(([v, l]) => `<option value="${v}">${l}</option>`).join("");
    s.value = sort;
    s.onchange = () => { sort = s.value; extra = 0; renderShop(); };
  }
  /* fresh pieces first, the dashboard order otherwise */
  const freshFirst = a => [...a].sort((x, y) => (y.new | 0) - (x.new | 0));
  /* "all": the most-loved pieces already have their own rail, so the grid leads with the others, one per category in turn */
  function allOrder() {
    const byCat = FL.catalog.categories.map(c => freshFirst(P().filter(p => p.cat === c.id && !p.best))), out = [];
    for (let i = 0; byCat.some(a => a[i]); i++) byCat.forEach(a => a[i] && out.push(a[i]));
    return [...out, ...P().filter(p => p.best)];
  }
  /* closing tile: invites a custom order and fills whatever is left of the last row */
  const customTile = span => `<a class="card-custom" style="grid-column:span ${span}" href="${home("#custom")}">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 11C7 3 3 4 3 8s5 5 9 3Zm0 0c5-8 9-7 9-3s-5 5-9 3ZM12 11l-5 9-2-3-3 1m10-7 5 9 2-3 3 1"/></svg>
      <b>${txt("cu_eyebrow")}</b><span>${txt("nav_custom")}</span></a>`;
  function renderShop(focusFrom) {
    const all = state.filter === "all", c = cols(), feat = all && c === 4 && !sort;
    const first = (feat || c === 3 ? 9 : c === 4 ? 12 : 8) + extra;
    const list = all ? allOrder() : freshFirst(inShelf(state.filter, state.sub));
    renderSubs();
    if (sort) list.sort(SORTS[sort]);
    const collapsed = list.length > first + 2, shown = collapsed ? list.slice(0, first) : list;
    $$("#cat-rail .cat").forEach(b => b.setAttribute("aria-pressed", b.dataset.cat === state.filter));
    $("#grid-title").textContent = all ? u().allGifts : state.sub ? txt("g_" + state.sub) : FL.FAMILIES[state.filter] ? txt("m_" + state.filter) : tx(catOf(state.filter));
    $("#grid-count").textContent = u().items(list.length);
    const grid = $("#grid"), rem = (shown.length + (feat ? 3 : 0)) % c;
    grid.innerHTML = shown.map((p, i) => cardHTML(p, focusFrom ? Math.max(0, i - focusFrom) : i, feat && !i ? "feat" : "")).join("") + (collapsed ? "" : customTile(rem ? c - rem : c));
    if (focusFrom) $$(".card", grid).slice(0, focusFrom).forEach(el => el.classList.remove("enter"));
    bindCards(grid);
    $(".card-custom", grid)?.addEventListener("click", () => { if (catOf(state.filter)) { state.build.type = state.filter; renderBuilder(); } });
    const btn = $("#grid-more"); btn.hidden = !collapsed;
    if (collapsed) btn.textContent = u().more(list.length - first);
    if (focusFrom) $$(".card h3 a", grid)[focusFrom]?.focus({ preventScroll: true });
  }

  /* used by the menu and other sections to open the shop on one shelf */
  FL.showCat = (id, sub = "") => {
    if (!inShelf(id, sub).length) return false;
    openShelf(id, sub); $(".grid-head").scrollIntoView({ behavior: "smooth" });
    return true;
  };

  /* ---------- occasions ---------- */
  function renderOcc() {
    /* the season's occasion leads the rail, framed and marked with the season's charm */
    const feat = FL.theme && FL.theme.occ, list = [...FL.catalog.occasions].sort((a, b) => (b.id === feat) - (a.id === feat));
    $("#occ-rail").classList.toggle("has-feat", list[0]?.id === feat);
    $("#occ-rail").innerHTML = list.map(o => `<button class="occ${o.id === feat ? " occ-feat" : ""}" type="button" data-occ="${o.id}">${o.id === feat ? '<i class="occ-charm" aria-hidden="true"></i>' : ""}
      <img src="assets/img/occ/${o.id}-480.webp" srcset="assets/img/occ/${o.id}-480.webp 480w, assets/img/occ/${o.id}-social-portrait.webp 1080w" sizes="(max-width:700px) 200px, 280px" alt="${esc((L() === "ar" ? "هدية لمناسبة: " : "A gift for: ") + tx(o))}" loading="lazy" width="1080" height="1350">
      <span>${esc(tx(o))}<svg viewBox="0 0 24 24"><path d="M19 12H5m6-6-6 6 6 6"/></svg></span></button>`).join("");
    $$("#occ-rail .occ").forEach(b => b.onclick = () => {
      state.build.occ = b.dataset.occ; renderBuilder(); $("#custom").scrollIntoView({ behavior: "smooth" });
    });
  }
  const scrollRail = dir => { const r = $("#occ-rail"); const rtl = L() === "ar"; r.scrollBy({ left: dir * (rtl ? -1 : 1) * r.clientWidth * .7, behavior: "smooth" }); };

  /* ---------- custom builder ---------- */
  function renderBuilder() {
    const b = state.build;
    $("#b-type").innerHTML = FL.catalog.categories.map(c => `<button type="button" data-v="${c.id}" aria-pressed="${b.type === c.id}">${esc(tx(c))}</button>`).join("");
    $("#b-colors").innerHTML = COLORS.map((c, i) => `<button type="button" data-v="${i}" style="--c:${c.c};${c.tick ? "--tick:" + c.tick : ""}" aria-pressed="${b.colors.includes(i)}" aria-label="${tx(c)}" title="${tx(c)}"></button>`).join("");
    $("#b-occ").innerHTML = FL.catalog.occasions.map(o => `<button type="button" data-v="${o.id}" aria-pressed="${b.occ === o.id}">${esc(tx(o))}</button>`).join("");
    $$("#b-type button").forEach(x => x.onclick = () => { b.type = x.dataset.v; renderBuilder(); });
    $$("#b-colors button").forEach(x => x.onclick = () => {
      const v = +x.dataset.v; const k = b.colors.indexOf(v);
      if (k > -1) b.colors.splice(k, 1); else { if (b.colors.length >= 3) b.colors.shift(); b.colors.push(v); }
      renderBuilder();
    });
    $$("#b-occ button").forEach(x => x.onclick = () => { b.occ = b.occ === x.dataset.v ? null : x.dataset.v; renderBuilder(); });
    // live summary card
    const img = $("#pv-img"); const first = b.type ? P().find(p => p.cat === b.type) : P()[0], src = small(IMG(first.id));
    img.alt = pName(first);
    if (!img.src.endsWith(src)) { img.classList.add("swap"); setTimeout(() => { img.src = src; img.onload = () => img.classList.remove("swap"); }, 250); }
    const kind = $("#pv-kind"); kind.textContent = b.type ? tx(catOf(b.type)) : u().pick; kind.classList.toggle("empty", !b.type);
    $("#pv-dots").innerHTML = b.colors.map(i => `<i style="--c:${COLORS[i].c}"></i>`).join("");
    $("#pv-names").textContent = b.colors.map(i => tx(COLORS[i])).join(L() === "ar" ? "، " : ", ");
    $(".pv-colors").hidden = !b.colors.length;
    $("#pv-occ").textContent = b.occ ? tx(FL.catalog.occasions.find(o => o.id === b.occ)) : ""; $("#pv-occ").hidden = !b.occ;
    updateMsg();
  }
  function updateMsg() {
    const v = $("#b-msg").value.trim(); const m = $("#pv-msg");
    const nf = n => L() === "ar" ? n.toLocaleString("ar-EG") : String(n);
    $("#b-count").textContent = nf($("#b-msg").value.length); $("#b-max").textContent = nf(160);
    m.textContent = v || (L() === "ar" ? AR.cu_pv_default : EN.cu_pv_default);
    m.classList.toggle("empty", !v);
  }
  function sendBuilder(e) {
    e.preventDefault();
    const b = state.build;
    if (!b.type) { toast(u().pick); $("#b-type").scrollIntoView({ behavior: "smooth", block: "center" }); return; }
    /* the dashboard reads Arabic names (colours, occasion); the bag shows them in the current language */
    FL.addCustom({
      type: b.type,
      colors: b.colors.map(i => COLORS[i].ar),
      occ: b.occ ? FL.catalog.occasions.find(o => o.id === b.occ).ar : "",
      card: $("#b-msg").value.trim()
    });
    FL.openCart();
  }

  /* ---------- misc renders ---------- */
  function renderFaq() {
    /* the first questions only; the rest are on /faq/ */
    $("#faq-list").innerHTML = u().faq.slice(0, 3).map(([q, a], i) => `<details ${i ? "" : "open"}><summary>${q}<i></i></summary><div class="faq-a">${a}</div></details>`).join("");
  }
  function renderGallery() {
    const ar = L() === "ar", imgs = [
      ["life-workspace", "ترابيزة الشغل: فازة ورد موف وبكر خيط وورق تغليف", "The worktable: a vase of purple flowers, thread and wrapping paper"],
      ["life-unbox", "علبة هدية مفتوحة فيها تلات توليبات بنفسجي وأبيض وكارت", "An open gift box with three purple and white tulips and a card"],
      ["life-crochet", "إيدين بتشتغل كروشيه بخيط ليلكي وكريمي", "Hands crocheting with lilac and cream yarn"],
      ["life-wrap", "إيدين بتلفّ علبة هدية بورق كريمي", "Hands wrapping a gift box in cream paper"],
      ["life-detail", "توليبة شنيل وردي من قريب", "A pink chenille tulip up close"],
      ["life-receive", "إيد بتسلّم علبة ورد وردي وبرقوقي بشريطة", "A box of pink and plum flowers with a ribbon, handed over"],
      ["life-desk", "فازة كريمي فيها ورد برقوقي ووردي على مكتب خشب", "A cream vase of plum and pink flowers on a wooden desk"],
      ["life-texture", "شريطة ساتان برقوقي وخيط ليلكي وورق كريمي", "Plum satin ribbon, lilac yarn and cream paper"],
      ["life-materials", "سلوك شنيل وردي وليلكي ومقص وشريطة", "Pink and lilac chenille stems, scissors and ribbon"],
      ["life-ribbon", "إيدين بتربط شريطة موف على بوكيه ورد شنيل", "Hands tying a mauve ribbon around a chenille bouquet"],
      ["craft", "إيدين بتتني بتلة شنيل وردي", "Hands bending a pink chenille petal"]
    ];
    const html = imgs.map(([n, a, e]) => `<img src="assets/img/life/${n}-480.webp" srcset="assets/img/life/${n}-480.webp 480w, assets/img/life/${n}-960.webp 960w" sizes="(max-width:1300px) 20vw, 260px" alt="${ar ? a : e}" loading="lazy" width="960" height="1200" onerror="window.FL&&FL.imgFallback(this)">`).join("");
    $("#gallery-track").innerHTML = html + html.replace(/ alt="[^"]*"/g, ' alt=""').replace(/<img /g, '<img aria-hidden="true" ');
  }
  function renderAll() {
    renderPromo(); renderHero(); renderNew(); renderDaily(); renderPhotos(); FL.renderLamps?.(); FL.renderMonths?.(); renderLoved(); renderCats(); renderSort(); renderShop(); renderOcc(); renderBuilder(); renderFaq(); renderGov(); renderCart();
    observeReveals();
  }

  /* ---------- reveal ---------- */
  let io;
  function observeReveals() {
    if (!("IntersectionObserver" in window)) { $$(".reveal").forEach(e => e.classList.add("in")); return; }
    io = io || new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } }), { rootMargin: "0px 0px -8% 0px" });
    $$(".reveal:not(.in)").forEach(e => io.observe(e));
  }

  /* ---------- «أجواء الموسم» (docs/SEASONS.md) ----------
     asked for only when the dashboard has it on (catalog settings.ambience) or a preview link asks, after the page has loaded and is quiet */
  const AMBIENCE = (document.currentScript || {}).src || "";
  function startAmbience() {
    const settings = FL.catalog.settings.ambience, d = document.documentElement;
    if (!AMBIENCE || (!settings && !/[?&]ambience=/.test(location.search))) return;
    const dark = () => d.dataset.scheme === "dark";
    const go = () => import(new URL(`../ambience/season.js${new URL(AMBIENCE).search}`, AMBIENCE).href).then(m => m.start({
      settings, dark, words: { stop: u().stopAmbience, play: u().playAmbience },
      onDark: run => { let was = dark(); const mo = new MutationObserver(() => { if (dark() !== was) { was = dark(); run(); } }); mo.observe(d, { attributes: true, attributeFilter: ["data-scheme"] }); return () => mo.disconnect(); },
    })).catch(() => { /* the page is whole without it */ });
    const quiet = () => setTimeout(() => "requestIdleCallback" in window ? requestIdleCallback(go, { timeout: 2000 }) : go(), 700);
    if (document.readyState === "complete") quiet(); else addEventListener("load", quiet, { once: true });
  }

  /* ---------- init ---------- */
  function start() {
    initCommon(applyLang);
    FL.initSearch(); FL.initAccount();
    ["#wa-float", "#wa-cta"].forEach(s => $(s).href = waLink(""));
    renderGallery();

    $("#grid-more").onclick = () => { const from = $$("#grid .card").length; extra += STEP; renderShop(from); };
    [mqT, mqD].forEach(m => m.addEventListener?.("change", () => renderShop()));
    $("#photo-all").onclick = () => FL.showCat(PHOTO_CAT);
    $("#occ-prev").onclick = () => scrollRail(-1);
    $("#occ-next").onclick = () => scrollRail(1);
    $("#b-msg").addEventListener("input", updateMsg);
    $("#builder").addEventListener("submit", sendBuilder);

    const q = new URLSearchParams(location.search), qc = q.get("cat"), qs = q.get("sub") || "";
    if (qc && inShelf(qc).length) { state.filter = qc; state.sub = (FL.GROUPS[qc] || []).includes(qs) && inShelf(qc, qs).length ? qs : ""; }
    applyLang();
    goSlide(0);
    const hero = $(".hero");
    FL.heroNext = () => goSlide(slide + 1);
    if (matchMedia("(hover:hover)").matches) {
      hero.addEventListener("mouseenter", () => { if (bloom) return; hovering = true; clearInterval(slideTimer); });
      hero.addEventListener("mouseleave", () => { hovering = false; startTimer(); });
    }
    hero.addEventListener("focusin", () => { hovering = true; clearInterval(slideTimer); });
    hero.addEventListener("focusout", e => { if (!hero.contains(e.relatedTarget)) { hovering = false; startTimer(); } });
    reduceMotion.addEventListener?.("change", startTimer);
    /* cross-page anchors (#custom, #shop, ?cat=..#shop): the browser scrolled before the async content rendered, so scroll again now */
    const hashEl = state.filter !== "all" && location.hash === "#shop" ? $(".grid-head") : location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1)));
    if (hashEl) requestAnimationFrame(() => requestAnimationFrame(() => hashEl.scrollIntoView({ block: "start", behavior: "instant" })));
    startAmbience();
    setTimeout(addMoreSlides, 6000); /* three seconds before the first turn; a tap on a dot brings them at once */
  }

  Promise.all([FL.loadCatalog(), FL.domReady()]).then(start, FL.showLoadError);
})();
