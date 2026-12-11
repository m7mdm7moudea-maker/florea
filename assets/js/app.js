/* Florida storefront — vanilla JS, no build step */
(() => {
  const FL = window.FL;
  const {$, $$, IMG, small, srcset, esc, EN, AR, UI, COLORS, state, L, u, tx, pName, catOf, money, brandName, SLOGAN, waLink, igLink, save, toast,
    imgsOf, cardHTML, bindCards, applyI18n, addToCart, renderCart, renderPromo, renderGov, initCommon} = FL;

  /* ---------- language ---------- */
  function applyLang() {
    applyI18n();
    const lang = L();
    document.title = lang === "ar" ? `${brandName()} | ورد وهدايا هاند ميد` : `${brandName()} | Handmade flowers & gifts`;
    const seo = lang === "ar"
      ? { desc: `${brandName()}: بوكيهات ورد شنيل، أباجورات ورد، براويز وكروشيه معمولة بالإيد حسب الطلب في مصر.`, ogd: `${SLOGAN.ar}. هدايا هاند ميد بتتعمل بالطلب في مصر.`, loc: "ar_EG", alt: "en_US" }
      : { desc: `${brandName()}: chenille bouquets, flower lamps, keepsake frames and crochet, handmade to order in Egypt.`, ogd: `${SLOGAN.en}. Handmade gifts, made to order in Egypt.`, loc: "en_US", alt: "ar_EG" };
    const setMeta = (sel, v) => document.querySelector(sel)?.setAttribute("content", v);
    setMeta('meta[name="description"]', seo.desc);
    setMeta('meta[property="og:description"]', seo.ogd);
    setMeta('meta[name="twitter:description"]', seo.ogd);
    setMeta('meta[property="og:title"]', document.title);
    setMeta('meta[name="twitter:title"]', document.title);
    setMeta('meta[property="og:site_name"]', brandName());
    const ld = document.getElementById("ld-store");
    if (ld) { try { const j = JSON.parse(ld.textContent); j.name = brandName(); j.description = lang === "ar" ? `${SLOGAN.ar}. ورد شنيل وأباجورات ورد وبراويز وكروشيه هاند ميد بتتعمل بالطلب في مصر.` : `${SLOGAN.en}. Handmade chenille flowers, flower lamps, keepsake frames and crochet, made to order in Egypt.`; ld.textContent = JSON.stringify(j, null, 2); } catch {} }
    setMeta('meta[property="og:locale"]', seo.loc);
    setMeta('meta[property="og:locale:alternate"]', seo.alt);
    splitTitle(); renderAll();
  }

  /* ---------- hero ---------- */
  const SLIDES = ["chenille-tulips", "gift-arrangement", "makers-studio", "seasonal-gifting"];
  let slide = 0, slideTimer, heroMore = false, hovering = false, paused = false;
  const reduceMotion = matchMedia("(prefers-reduced-motion: reduce)");
  const heroPic = (i, d) => {
    const s = SLIDES[i];
    return `<picture data-d="${d}" class="${i === slide ? "on" : ""}">
      <source media="(max-width:767px)" srcset="assets/img/hero/${s}-mobile.webp">
      <source media="(min-width:1400px)" srcset="assets/img/hero/${s}-${d}-1920.webp">
      <img src="assets/img/hero/${s}-${d}-1280.webp" alt="" ${i ? "" : 'fetchpriority="high"'} width="1280" height="720"></picture>`;
  };
  /* slide 1 is rendered inline in index.html (and preloaded); the rest load after the page's load event */
  function addMoreSlides() {
    const box = $("#hero-slides"), d = L() === "ar" ? "rtl" : "ltr";
    heroMore = true;
    if (box.children.length > 1) return;
    box.insertAdjacentHTML("beforeend", SLIDES.map((_, i) => i ? heroPic(i, d) : "").join(""));
    $$("picture", box).forEach((p, j) => p.classList.toggle("on", j === slide));
  }
  function renderHero() {
    const d = L() === "ar" ? "rtl" : "ltr", box = $("#hero-slides"), f = box.firstElementChild;
    if (!(f && f.dataset.d === d)) box.innerHTML = heroPic(0, d);
    while (box.children.length > 1) box.lastElementChild.remove();
    if (heroMore) addMoreSlides();
    $$("picture", box).forEach((p, j) => p.classList.toggle("on", j === slide));
    $("#hero-dots").innerHTML = SLIDES.map((_, i) => `<li><button type="button" class="${i === slide ? "on" : ""}" aria-label="${u().slide(i + 1, SLIDES.length)}"${i === slide ? ' aria-current="true"' : ""}></button></li>`).join("")
      + `<li><button type="button" class="hero-pause" aria-pressed="${paused}" aria-label="${paused ? u().playMotion : u().pauseMotion}"><svg class="i-pause" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg></button></li>`;
    $$("#hero-dots button:not(.hero-pause)").forEach((b, i) => b.onclick = () => goSlide(i));
    $(".hero-pause").onclick = toggleMotion;
  }
  function startTimer() {
    clearInterval(slideTimer);
    if (!reduceMotion.matches && !paused && !hovering) slideTimer = setInterval(() => goSlide(slide + 1), 6000);
  }
  function toggleMotion() {
    paused = !paused;
    document.documentElement.classList.toggle("motion-paused", paused);
    const b = $(".hero-pause"); b.setAttribute("aria-pressed", paused); b.setAttribute("aria-label", paused ? u().playMotion : u().pauseMotion);
    startTimer();
  }
  function goSlide(i) {
    slide = (i + SLIDES.length) % SLIDES.length;
    if (!heroMore && slide) addMoreSlides();
    $$("#hero-slides picture").forEach((p, j) => p.classList.toggle("on", j === slide));
    $$("#hero-dots button:not(.hero-pause)").forEach((b, j) => {
      b.classList.remove("on"); b.removeAttribute("aria-current");
      if (j === slide) { void b.offsetWidth; b.classList.add("on"); b.setAttribute("aria-current", "true"); }
    });
    startTimer();
  }
  function splitTitle() {
    const h = $("#hero-title"); let i = 0;
    const walk = node => [...node.childNodes].forEach(n => {
      if (n.nodeType === 3) {
        const frag = document.createDocumentFragment();
        n.textContent.split(/(\s+)/).forEach(w => {
          if (!w) return;
          if (/^\s+$/.test(w)) frag.append(w);
          else { const s = document.createElement("span"); s.className = "w"; s.style.setProperty("--i", i++); s.textContent = w; frag.append(s); }
        });
        n.replaceWith(frag);
      } else if (n.nodeType === 1 && n.tagName !== "BR") walk(n);
    });
    walk(h);
    const hero = $(".hero"); hero.classList.remove("ready"); requestAnimationFrame(() => requestAnimationFrame(() => hero.classList.add("ready")));
  }

  /* ---------- categories ---------- */
  function renderCats() {
    $("#cat-rail").innerHTML = FL.catalog.categories.map((c, i) => {
      const first = FL.catalog.products.find(p => p.cat === c.id);
      const n = FL.catalog.products.filter(p => p.cat === c.id).length;
      return `<a class="cat reveal" style="--d:${i * 60}ms" href="#shop" data-cat="${c.id}">
        <img class="ph" src="${small(imgsOf(first)[0])}" srcset="${srcset(imgsOf(first)[0])}" sizes="(max-width:1100px) 200px, 14vw" alt="" loading="lazy" width="800" height="1000" onerror="window.FL&&FL.imgFallback(this)">
        <div class="cat-body"><img src="assets/img/deco/${c.icon}.svg" alt=""><b>${esc(tx(c))}</b><small>${u().items(n)}</small></div></a>`;
    }).join("");
    $$("#cat-rail .cat").forEach(a => a.onclick = () => { state.filter = a.dataset.cat; renderShop(); });
  }

  /* ---------- shop ---------- */
  function renderShop() {
    const tabs = [{ id: "all", label: u().all }, ...FL.catalog.categories.map(c => ({ id: c.id, label: esc(tx(c)) }))];
    $("#filters").innerHTML = tabs.map(t => `<button type="button" data-f="${t.id}" aria-pressed="${state.filter === t.id}">${t.label}</button>`).join("");
    $$("#filters button").forEach(b => b.onclick = () => { state.filter = b.dataset.f; renderShop(); });
    $("#shop h2").textContent = state.filter === "all" ? (L() === "ar" ? AR.shop_title : EN.shop_title) : tx(catOf(state.filter));
    let list = state.filter === "all" ? [...FL.catalog.products].sort((a, b) => (b.best | 0) - (a.best | 0)) : FL.catalog.products.filter(p => p.cat === state.filter);
    $("#grid").innerHTML = list.map((p, i) =>
      cardHTML(p, i)).join("");
    bindCards($("#grid"));
  }

  /* ---------- occasions ---------- */
  function renderOcc() {
    $("#occ-rail").innerHTML = FL.catalog.occasions.map(o => `<button class="occ" type="button" data-occ="${o.id}">
      <img src="assets/img/occ/${o.id}-480.webp" srcset="assets/img/occ/${o.id}-480.webp 480w, assets/img/occ/${o.id}-social-portrait.webp 1080w" sizes="(max-width:700px) 230px, 300px" alt="" loading="lazy" width="1080" height="1350">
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
    // preview
    const img = $("#pv-img"); const first = b.type ? FL.catalog.products.find(p => p.cat === b.type) : FL.catalog.products[0];
    if (!img.src.endsWith(IMG(first.id))) { img.classList.add("swap"); setTimeout(() => { img.src = IMG(first.id); img.onload = () => img.classList.remove("swap"); }, 250); }
    $("#pv-dots").innerHTML = b.colors.map(i => `<i style="--c:${COLORS[i].c}"></i>`).join("");
    $("#pv-occ").textContent = b.occ ? tx(FL.catalog.occasions.find(o => o.id === b.occ)) : "";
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
    const ar = L() === "ar";
    const lines = [
      ar ? `أهلاً ${brandName()} 🤍 عايز/ة أصمم هدية مخصوص:` : `Hi ${brandName()} 🤍 I'd like a custom gift:`,
      `• ${ar ? "النوع" : "Kind"}: ${tx(catOf(b.type))}`,
      b.colors.length ? `• ${ar ? "الألوان" : "Colours"}: ${b.colors.map(i => tx(COLORS[i])).join("، ")}` : "",
      b.occ ? `• ${ar ? "المناسبة" : "Occasion"}: ${tx(FL.catalog.occasions.find(o => o.id === b.occ))}` : "",
      $("#b-msg").value.trim() ? `• ${ar ? "كلام الكارت" : "Card"}: «${$("#b-msg").value.trim()}»` : ""
    ].filter(Boolean);
    window.open(waLink(lines.join("\n")), "_blank", "noopener");
  }

  /* ---------- misc renders ---------- */
  function renderFaq() {
    $("#faq-list").innerHTML = u().faq.map(([q, a], i) => `<details ${i ? "" : "open"}><summary>${q}<i></i></summary><div class="faq-a">${a}</div></details>`).join("");
  }
  function renderGallery() {
    const imgs = ["life-workspace", "life-unbox", "life-crochet", "life-bedside", "life-wrap", "life-detail", "life-receive", "life-desk", "life-texture", "life-materials", "life-ribbon", "craft"];
    const html = imgs.map(n => `<img src="assets/img/life/${n}-480.webp" srcset="assets/img/life/${n}-480.webp 480w, assets/img/life/${n}-960.webp 960w" sizes="(max-width:1300px) 20vw, 260px" alt="" loading="lazy" width="960" height="1200" onerror="window.FL&&FL.imgFallback(this)">`).join("");
    $("#gallery-track").innerHTML = html + html.replace(/<img /g, '<img aria-hidden="true" ');
  }
  function renderAll() {
    renderPromo(); renderHero(); renderCats(); renderShop(); renderOcc(); renderBuilder(); renderFaq(); renderGov(); renderCart();
    observeReveals();
  }

  /* ---------- reveal ---------- */
  let io;
  function observeReveals() {
    if (!("IntersectionObserver" in window)) { $$(".reveal").forEach(e => e.classList.add("in")); return; }
    io = io || new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } }), { rootMargin: "0px 0px -8% 0px" });
    $$(".reveal:not(.in)").forEach(e => io.observe(e));
  }

  /* ---------- init ---------- */
  function start() {
    initCommon(applyLang);
    FL.initSearch();
    ["#wa-float", "#wa-cta"].forEach(s => $(s).href = waLink(""));
    ["#ig-cta", "#ig-link-1"].forEach(s => $(s).href = igLink());
    renderGallery();

    $("#occ-prev").onclick = () => scrollRail(-1);
    $("#occ-next").onclick = () => scrollRail(1);
    $("#b-msg").addEventListener("input", updateMsg);
    $("#builder").addEventListener("submit", sendBuilder);

    const qc = new URLSearchParams(location.search).get("cat");
    if (qc && catOf(qc)) state.filter = qc;
    applyLang();
    goSlide(0);
    const hero = $(".hero");
    if (matchMedia("(hover:hover)").matches) {
      hero.addEventListener("mouseenter", () => { hovering = true; clearInterval(slideTimer); });
      hero.addEventListener("mouseleave", () => { hovering = false; startTimer(); });
    }
    hero.addEventListener("focusin", () => { hovering = true; clearInterval(slideTimer); });
    hero.addEventListener("focusout", e => { if (!hero.contains(e.relatedTarget)) { hovering = false; startTimer(); } });
    reduceMotion.addEventListener?.("change", startTimer);
    if (document.readyState === "complete") addMoreSlides(); else addEventListener("load", () => setTimeout(addMoreSlides, 300), { once: true });
  }

  Promise.all([FL.loadCatalog(), FL.domReady()]).then(start, FL.showLoadError);
})();
