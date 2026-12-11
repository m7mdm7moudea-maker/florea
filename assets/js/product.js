/* Florida product page: product.html?id=<id> */
(() => {
  const FL = window.FL;
  const { $, $$, toast, small, esc, state, L, u, tx, pName, catOf, money, moneyText, brandName, waLink, imgsOf, cardHTML, bindCards,
    applyI18n, addToCart, renderCart, renderPromo, renderGov, initCommon } = FL;

  const T = {
    ar: { home: "المتجر", related: "قد يعجبك كمان", relEye: "كمّل التسوق", colors: "الألوان اللي تحبها (اختياري)", colorsPh: "مثلاً: بينك وأبيض",
      card: "كلام الكارت (اختياري)", add: "أضف للشنطة", wa: "اطلبها دلوقتي على واتساب", share: "شارك المنتج", copied: "اتنسخ اللينك", prev: "الصورة السابقة", next: "الصورة التالية",
      gallery: "معرض صور المنتج", thumbs: "اختيار الصورة", of: (a, b) => `صورة ${a} من ${b}`, qty: "الكمية",
      notes: dep => ["معمولة بالإيد مخصوص ليك", `عربون ${Number(dep).toLocaleString("ar-EG")}٪ لتأكيد الطلب والباقي عند الاستلام`, "الشحن حسب المحافظة وبنأكده على واتساب"],
      nfTitle: "المنتج ده مش موجود", nfText: "يمكن اللينك اتغيّر أو المنتج اتشال. تعالى نشوف باقي هدايانا.", nfCta: "ارجع للمتجر", pageTitle: n => `${n} | ${window.FLORIDA.brand.ar}` },
    en: { home: "Shop", related: "You may also like", relEye: "Keep browsing", colors: "Colours you'd like (optional)", colorsPh: "e.g. pink and white",
      card: "Card message (optional)", add: "Add to bag", wa: "Order it now on WhatsApp", share: "Share", copied: "Link copied", prev: "Previous image", next: "Next image",
      gallery: "Product photos", thumbs: "Choose image", of: (a, b) => `Image ${a} of ${b}`, qty: "Quantity",
      notes: dep => ["Handmade to order, just for you", `${dep}% deposit confirms your order, the rest on delivery`, "Shipping by governorate, confirmed on WhatsApp"],
      nfTitle: "We couldn't find that gift", nfText: "The link may have changed or the piece is no longer listed. Have a look at the rest of our work.", nfCta: "Back to the shop", pageTitle: n => `${n} | ${window.FLORIDA.brand.en}` }
  };
  const t = () => T[L()];
  const id = new URLSearchParams(location.search).get("id");
  let product;
  let idx = 0, qty = 1;
  const chev = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';

  function related() {
    const same = FL.catalog.products.filter(p => p.cat === product.cat && p.id !== product.id);
    const rest = FL.catalog.products.filter(p => p.cat !== product.cat).sort((a, b) => (b.best | 0) - (a.best | 0));
    return [...same, ...rest].slice(0, 4);
  }

  /* ---------- SEO: title, description, canonical, OG/Twitter, JSON-LD Product ---------- */
  const absUrl = path => new URL(path, window.FLORIDA.siteUrl + "/").href;
  const setMeta = (sel, v) => document.querySelector(sel)?.setAttribute("content", v);

  const shareUrl = p => absUrl(`p/${encodeURIComponent(p.id)}.html`);

  function setSeo(p, name, desc, imgs) {
    const ar = L() === "ar", title = t().pageTitle(name);
    const url = absUrl(`product.html?id=${encodeURIComponent(p.id)}`);
    const image = absUrl(`assets/img/og/${p.id}.jpg`); /* 1200x630 share image, matches the static og:image:width/height */
    document.title = title;
    setMeta('meta[name="description"]', desc);
    document.querySelector('link[rel="canonical"]')?.setAttribute("href", url);
    setMeta('meta[property="og:site_name"]', window.FLORIDA.brand[L()]);
    setMeta('meta[property="og:title"]', title);
    setMeta('meta[property="og:description"]', desc);
    setMeta('meta[property="og:url"]', url);
    setMeta('meta[property="og:image"]', image);
    setMeta('meta[property="og:locale"]', ar ? "ar_EG" : "en_US");
    setMeta('meta[property="og:locale:alternate"]', ar ? "en_US" : "ar_EG");
    setMeta('meta[name="twitter:title"]', title);
    setMeta('meta[name="twitter:description"]', desc);
    setMeta('meta[name="twitter:image"]', image);
    const ld = {
      "@context": "https://schema.org", "@type": "Product",
      name, description: desc, url, image: imgs.map(absUrl), productID: p.id,
      brand: { "@type": "Brand", name: window.FLORIDA.brand[L()] }
    };
    if (typeof p.price === "number" && p.price > 0)
      ld.offers = { "@type": "Offer", url, price: p.price, priceCurrency: "EGP", availability: "https://schema.org/MadeToOrder", itemCondition: "https://schema.org/NewCondition" };
    let s = document.getElementById("ld-product");
    if (!s) { s = document.createElement("script"); s.type = "application/ld+json"; s.id = "ld-product"; document.head.appendChild(s); }
    s.textContent = JSON.stringify(ld).replace(/</g, "\\u003c");
  }

  function renderNotFound() {
    document.title = t().nfTitle + " | " + brandName();
    if (!document.querySelector('meta[name="robots"]')) {
      const m = document.createElement("meta"); m.name = "robots"; m.content = "noindex"; document.head.appendChild(m);
    }
    document.getElementById("ld-product")?.remove();
    $("#pdp").innerHTML = `<div class="pdp-nf"><img src="assets/img/deco/gift-box.svg" alt="" width="90" height="90">
      <h1>${t().nfTitle}</h1><p class="muted">${t().nfText}</p><a class="btn btn-dark" href="index.html#shop">${t().nfCta}</a></div>`;
    $("#related").hidden = true;
  }

  function renderProduct() {
    const p = product, imgs = imgsOf(p), tt = t(), many = imgs.length > 1, name = pName(p);
    idx = Math.min(idx, imgs.length - 1);
    const desc = L() === "ar" ? p.dAr : p.dEn;
    setSeo(p, name, desc, imgs);
    $("#pdp").innerHTML = `
      <nav class="crumbs" aria-label="${L() === "ar" ? "مسار الصفحة" : "Breadcrumb"}"><ol>
        <li><a href="index.html#shop">${tt.home}</a></li>
        <li><a href="index.html?cat=${esc(p.cat)}#shop">${esc(tx(catOf(p.cat)))}</a></li>
        <li aria-current="page">${esc(name)}</li></ol></nav>
      <div class="pdp">
        <div class="pdp-gallery" role="group" aria-roledescription="carousel" aria-label="${tt.gallery}" tabindex="0" id="g">
          <div class="g-main">
            <div class="g-track" id="g-track">${imgs.map((src, i) => `<div class="g-slide" role="group" aria-roledescription="slide" aria-label="${tt.of(i + 1, imgs.length)}" data-i="${i}">
              <img src="${src}" alt="${esc(name)}${i ? " · " + (i + 1) : ""}" ${i ? 'loading="lazy"' : 'fetchpriority="high"'} width="800" height="1000" draggable="false" onerror="window.FL&&FL.imgFallback(this)"></div>`).join("")}</div>
            ${many ? `<button class="g-btn g-prev" type="button" aria-label="${tt.prev}">${chev}</button><button class="g-btn g-next" type="button" aria-label="${tt.next}">${chev}</button>
            <span class="g-count" aria-hidden="true" id="g-count"></span>` : ""}
            ${p.best ? `<span class="badge">${u().best}</span>` : ""}
          </div>
          ${many ? `<ul class="g-thumbs" aria-label="${tt.thumbs}">${imgs.map((src, i) => `<li><button type="button" data-t="${i}" aria-label="${tt.of(i + 1, imgs.length)}" aria-current="${i === idx}"><img src="${small(src)}" alt="" loading="lazy" width="120" height="150" onerror="window.FL&&FL.imgFallback(this)"></button></li>`).join("")}</ul>` : ""}
        </div>
        <div class="pdp-info">
          <p class="eyebrow dark">${esc(tx(catOf(p.cat)))}</p>
          <div class="pdp-title"><h1>${esc(name)}</h1>${FL.heartHTML(p.id, name)}</div>
          <p class="price pdp-price">${money(p.price)}${p.old ? `<s>${money(p.old)}</s>` : ""}</p>
          <p class="muted pdp-desc">${esc(desc)}</p>
          <label class="field"><span>${tt.colors}</span><input id="p-colors" type="text" placeholder="${tt.colorsPh}"></label>
          <label class="field"><span>${tt.card}</span><input id="p-card" type="text" maxlength="160"></label>
          <div class="qty-row">
            <div class="qty" role="group" aria-label="${tt.qty}"><button type="button" id="p-minus" aria-label="${u().dec}">−</button><output id="p-qty" aria-live="polite">${FL.num(qty)}</output><button type="button" id="p-plus" aria-label="${u().inc}">+</button></div>
            <button class="btn btn-dark grow" type="button" id="p-add">${tt.add}</button>
          </div>
          <button class="btn btn-outline wide" type="button" id="p-wa">${tt.wa}</button>
          <button class="btn btn-outline wide" type="button" id="p-share">${tt.share}</button>
          <ul class="pdp-notes">${tt.notes(FL.catalog.settings.depositPercent).map(n => `<li>${n}</li>`).join("")}</ul>
        </div>
      </div>`;
    bindGallery(imgs.length);
    FL.$$("#pdp [data-fav]").forEach(b => b.onclick = () => FL.toggleFav(b.dataset.fav));
    $("#p-plus").onclick = () => $("#p-qty").textContent = FL.num(++qty);
    $("#p-minus").onclick = () => $("#p-qty").textContent = FL.num(qty = Math.max(1, qty - 1));
    $("#p-add").onclick = () => addToCart(p.id, qty, $("#p-colors").value.trim(), $("#p-card").value.trim());
    $("#p-wa").onclick = () => {
      const ar = L() === "ar", c = $("#p-colors").value.trim(), k = $("#p-card").value.trim();
      const msg = [ar ? `أهلاً ${brandName()} 🤍 عايز/ة أطلب:` : `Hi ${brandName()} 🤍 I'd like to order:`, `• ${pName(p)} × ${qty} — ${moneyText(p.price * qty)}`,
        c ? `${u().colors}: ${c}` : "", k ? `${u().card}: «${k}»` : "", shareUrl(p)].filter(Boolean).join("\n");
      window.open(waLink(msg), "_blank", "noopener");
    };
    $("#p-share").onclick = async () => {
      const url = shareUrl(p), title = `${pName(p)} | ${brandName()}`;
      try {
        if (navigator.share) await navigator.share({ title, url });
        else { await navigator.clipboard.writeText(url); toast(t().copied); }
      } catch (e) { if (e?.name !== "AbortError") { try { await navigator.clipboard.writeText(url); toast(t().copied); } catch {} } }
    };
    renderRelated();
  }

  /* ---------- gallery: native scroll-snap track (swipe), thumbs, arrows, keys ---------- */
  function bindGallery(n) {
    if (n < 2) return;
    const g = $("#g"), track = $("#g-track"), slides = $$(".g-slide", track);
    const setActive = i => {
      idx = i;
      $$(".g-thumbs button", g).forEach((b, j) => b.setAttribute("aria-current", j === i));
      $("#g-count").textContent = `${i + 1} / ${n}`;
      $(".g-prev", g).disabled = i === 0; $(".g-next", g).disabled = i === n - 1;
      slides.forEach((s, j) => s.toggleAttribute("aria-hidden", j !== i));
    };
    const go = (i, smooth = true) => {
      i = Math.max(0, Math.min(n - 1, i));
      track.scrollTo({ left: (L() === "ar" ? -1 : 1) * i * track.clientWidth, behavior: smooth && !matchMedia("(prefers-reduced-motion: reduce)").matches ? "smooth" : "instant" });
      setActive(i);
    };
    let tm;
    track.addEventListener("scroll", () => { clearTimeout(tm); tm = setTimeout(() => {
      const i = Math.round(Math.abs(track.scrollLeft) / track.clientWidth);
      if (i !== idx && i < n) setActive(i);
    }, 60); }, { passive: true });
    $(".g-prev", g).onclick = () => go(idx - 1);
    $(".g-next", g).onclick = () => go(idx + 1);
    $$(".g-thumbs button", g).forEach(b => b.onclick = () => go(+b.dataset.t));
    // logical direction: "next" is toward the inline end (left in RTL)
    g.addEventListener("keydown", e => {
      const rtl = L() === "ar", k = e.key;
      if (k === "ArrowRight") go(idx + (rtl ? -1 : 1)); else if (k === "ArrowLeft") go(idx + (rtl ? 1 : -1));
      else if (k === "Home") go(0); else if (k === "End") go(n - 1); else return;
      e.preventDefault();
    });
    go(idx, false);
  }

  function renderRelated() {
    const list = related();
    $("#related").hidden = !list.length;
    $("#rel-eyebrow").textContent = t().relEye;
    $("#rel-title").textContent = t().related;
    $("#rel-grid").innerHTML = list.map((p, i) => cardHTML(p, i)).join("");
    bindCards($("#rel-grid"));
  }

  function render() {
    applyI18n(); renderPromo(); renderGov(); renderCart();
    product ? renderProduct() : renderNotFound();
  }

  function start() {
    product = FL.prodOf(id);
    initCommon(render);
    FL.initSearch();
    render();
  }

  Promise.all([FL.loadCatalog(), FL.domReady()]).then(start, FL.showLoadError);
})();
