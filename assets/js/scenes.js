/* Homepage scenes: the flower that opens on scroll and the lamp switch. Decorative: the page works without this file. */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const calm = matchMedia("(prefers-reduced-motion: reduce)");
  const still = () => calm.matches || document.documentElement.classList.contains("motion-paused");
  const near = (el, fn, rootMargin = "600px 0px") => {
    if (!("IntersectionObserver" in window)) return fn();
    const io = new IntersectionObserver(es => { if (es.some(e => e.isIntersecting)) { io.disconnect(); fn(); } }, { rootMargin });
    io.observe(el);
  };

  /* ---------- flower: five photos, cross-faded by scroll position (or by a tap) ---------- */
  const bloom = $("#bloom");
  if (bloom) near(bloom, () => {
    const N = 5, size = devicePixelRatio > 1.4 || innerWidth > 1400 ? 900 : 600;
    const frames = Array.from({ length: N }, (_, i) => {
      const im = new Image(); im.alt = ""; im.width = im.height = size; im.decoding = "async";
      im.src = `assets/img/scenes/bloom-${i + 1}-${size}.webp`; bloom.append(im); return im;
    });
    Promise.all(frames.map(f => f.decode ? f.decode() : 0)).then(() => run(frames), () => { frames.forEach((f, i) => { f.style.opacity = i ? 0 : 1; }); });
  });
  function run(frames) {
    let at = -1, target = 0, raf = 0, replay = 0;
    const last = frames.length - 1;
    /* frame k sits above k-1: everything up to the current one is opaque, the next one fades in over it */
    const paint = p => frames.forEach((f, i) => { f.style.opacity = i ? Math.max(0, Math.min(1, p * last - i + 1)) : 1; });
    const progress = () => {
      const r = bloom.getBoundingClientRect(), vh = innerHeight;
      return Math.max(0, Math.min(1, (vh * .82 - (r.top + r.height * .35)) / (vh * .5)));
    };
    const tick = t => {
      raf = 0;
      if (replay) {
        const k = Math.min(1, (t - replay) / 2600);
        at = k < 1 ? k * k * (3 - 2 * k) : 1;
        if (k === 1) { replay = 0; target = progress(); }
      } else {
        target = still() ? 1 : progress();
        at = at < 0 || still() ? target : at + (target - at) * .14;
        if (Math.abs(target - at) < .002) at = target;
      }
      paint(at);
      if (replay || at !== target) ask();
    };
    const ask = () => { if (!raf) raf = requestAnimationFrame(tick); };
    addEventListener("scroll", ask, { passive: true });
    addEventListener("resize", ask);
    bloom.onclick = () => { if (!still()) { replay = performance.now(); ask(); } };
    ask();
  }

  /* ---------- lamp: turns on by itself the first time it is seen, then the visitor owns the switch ---------- */
  const box = $("#lampbox"), sw = $("#lamp-switch"), link = $("#lamp-link");
  if (box && sw) {
    let touched = false;
    const set = on => { box.classList.toggle("on", on); sw.setAttribute("aria-checked", on); };
    sw.onclick = () => { touched = true; set(sw.getAttribute("aria-checked") !== "true"); };
    near(sw, () => setTimeout(() => { if (!touched) set(true); }, calm.matches ? 0 : 900), "0px 0px -12% 0px");
    if (link) link.onclick = e => { if (FL.showCat && FL.showCat("lamps")) e.preventDefault(); };
    /* lamps photographed twice from the same spot: "<id>-800" lit and "<id>-off-800" unlit */
    let chosen = 0;
    const NIGHT = { "lamp-bud": "assets/img/scenes/lamp-on-800.webp" }; // a real night shot of this lamp, made for this section
    const onOf = p => NIGHT[p.id] || p.images[0];
    const offOf = p => NIGHT[p.id] ? NIGHT[p.id].replace("-on-", "-off-") : (p.images || []).find(s => /-off-800\.webp$/.test(s));
    const show = (el, src) => { el.srcset = `${src.replace("-800.webp", "-400.webp")} 400w, ${src} 800w`; el.src = src; };
    FL.renderLamps = () => {
      const list = FL.catalog.products.filter(p => p.cat === "lamps" && offOf(p)).sort((a, b) => (b.id in NIGHT) - (a.id in NIGHT)).slice(0, 5), ar = document.documentElement.lang === "ar";
      $("#nightlamp").hidden = !list.length;
      if (!list.length) return;
      const pick = i => {
        const p = list[chosen = i], name = ar ? p.ar : p.en;
        if (!$("#lamp-off").getAttribute("src").endsWith(offOf(p))) { show($("#lamp-off"), offOf(p)); show($("#lamp-on"), onOf(p)); $("#lamp-off").alt = ar ? `${name} من غير نور` : `${name}, switched off`; $("#lamp-on").alt = ar ? `${name} بالنور` : `${name}, switched on`; }
        $("#lamp-name").innerHTML = `<a href="${FL.productUrl(p.id)}">${FL.esc(name)}</a>`;
        [...$("#lamp-pick").children].forEach((b, j) => b.setAttribute("aria-pressed", j === i));
      };
      $("#lamp-pick").innerHTML = list.length < 2 ? "" : list.map(p => `<button type="button" aria-label="${FL.esc(ar ? p.ar : p.en)}"><img src="${FL.esc(onOf(p).replace("-800.webp", "-400.webp"))}" alt="" loading="lazy" width="64" height="64"></button>`).join("");
      [...$("#lamp-pick").children].forEach((b, i) => b.onclick = () => pick(i));
      pick(Math.min(chosen, list.length - 1));
    };
  }

  /* ---------- birth month flowers: opens on the current month ---------- */
  const stage = $("#month-stage"), PID = "bouquet-month";
  if (stage) {
    let month = new Date().getMonth(), shown = -1;
    const pic = m => `assets/img/scenes/birth-${String(m + 1).padStart(2, "0")}-600.webp`;
    let seen = false;
    const paint = () => {
      if (!seen || shown === month) return;
      const im = new Image(); im.width = im.height = 600; im.alt = FL.MONTHS[month][document.documentElement.lang === "ar" ? 2 : 3]; im.src = pic(shown = month);
      const old = [...stage.children];
      stage.append(im);
      (im.decode ? im.decode().catch(() => {}) : Promise.resolve()).then(() => { im.classList.add("on"); setTimeout(() => old.forEach(o => o.remove()), 700); });
    };
    near(stage, () => { seen = true; paint(); });
    FL.renderMonths = () => {
      const ar = document.documentElement.lang === "ar", o = ar ? 0 : 1, p = FL.catalog.products.find(x => x.id === PID);
      $("#months").hidden = !p;
      if (!p) return;
      const btns = $("#month-pick");
      btns.innerHTML = FL.MONTHS.map(m => `<button type="button">${m[o]}</button>`).join("");
      const pick = i => {
        const m = FL.MONTHS[month = i];
        [...btns.children].forEach((b, j) => b.setAttribute("aria-pressed", j === i));
        $("#month-name").textContent = m[2 + o]; $("#month-mean").textContent = m[4 + o];
        $("#month-link").href = FL.productUrl(PID, `month=${i + 1}`);
        paint();
      };
      [...btns.children].forEach((b, i) => b.onclick = () => pick(i));
      pick(month);
    };
  }
  /* ---------- photo bouquets: the line of pictures drifts slowly on its own, there and back; any touch hands it over ---------- */
  const rail = $("#photo-rail");
  if (rail && "IntersectionObserver" in window) {
    let seen = false, held = 0, dir = 1, acc = 0, last = 0, raf = 0, wake = 0;
    const SPEED = 26; /* px per second */
    const step = t => {
      raf = 0;
      const dt = Math.min(64, t - (last || t)); last = t;
      const max = rail.scrollWidth - rail.clientWidth;
      if (!seen || held || still() || document.hidden || max < 8) { rail.classList.remove("drift"); last = 0; return; }
      rail.classList.add("drift");
      acc += SPEED * dt / 1000;
      if (acc >= 1) {
        const px = Math.floor(acc), at = Math.abs(rail.scrollLeft); acc -= px;
        if (dir > 0 && at >= max - 1) dir = -1; else if (dir < 0 && at <= 1) dir = 1;
        /* in a right-to-left page "forward" is towards the left: scrollLeft runs from 0 down to -max */
        rail.scrollLeft += px * dir * (getComputedStyle(rail).direction === "rtl" ? -1 : 1);
      }
      raf = requestAnimationFrame(step);
    };
    const go = () => { if (!raf) raf = requestAnimationFrame(step); };
    const hold = () => { held = 1; clearTimeout(wake); };
    const free = () => { clearTimeout(wake); wake = setTimeout(() => { held = 0; go(); }, 2600); };
    rail.addEventListener("pointerenter", hold); rail.addEventListener("pointerleave", free);
    rail.addEventListener("touchstart", hold, { passive: true }); rail.addEventListener("touchend", free);
    rail.addEventListener("wheel", () => { hold(); free(); }, { passive: true });
    rail.addEventListener("focusin", hold); rail.addEventListener("focusout", free);
    new IntersectionObserver(es => { seen = es[0].isIntersecting; if (seen) go(); }, { threshold: .35 }).observe(rail);
    document.addEventListener("visibilitychange", go);
    calm.addEventListener?.("change", go);
    new MutationObserver(go).observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });
  }
})();
