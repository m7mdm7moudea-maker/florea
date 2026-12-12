/* The moving hero ("bloom"): a chenille bouquet that puts itself together, then changes colour.
   Shown when settings.theme.hero is "bloom" (dashboard > شكل الموقع, or ?hero=bloom); app.js owns the timer and the buttons.
   Each flower is its own cut-out in assets/img/hero/bloom/: <colour>-1..6, <colour>-wrap (whole paper) and <colour>-front (the part before the stems). */
(() => {
  const FL = window.FL = window.FL || {}, d = document.documentElement, DIR = "assets/img/hero/bloom/";
  const hero = document.querySelector(".hero"), calm = matchMedia("(prefers-reduced-motion: reduce)");
  /* piece, angle, reach (neck to top), height, flip: percent of the stage, back to front */
  const POSE = [
    [5, -33, 63, 48, 0], [5, 33, 63, 48, 1], [2, -19, 66, 42, 0], [3, 18, 66, 44, 0], [2, 1, 69, 42, 1],
    [4, -42, 54, 38, 1], [2, 43, 55, 40, 1], [3, -25, 51, 42, 1], [4, 27, 50, 38, 0],
    [1, 1, 47, 46, 0]
  ];
  const COLOURS = [
    { id: "rose", ar: "وردي", en: "Rose" },
    { id: "sun", ar: "شمس", en: "Sun" },
    { id: "sky", ar: "سما", en: "Sky" }
  ];
  const SPRING = "cubic-bezier(.3,1.42,.5,1)";
  let stage, at = -1, sets = [], late = 0;

  const img = (name, cls = "", more = "") => `<img class="${cls}" src="${DIR}${name}.webp" alt="" draggable="false"${more}>`;
  function bouquet(c) {
    const el = document.createElement("div");
    el.className = "hb-b"; el.dataset.k = c.id; el.hidden = true;
    el.innerHTML = img(`${c.id}-wrap`, "hb-wrap")
      + POSE.map(([n, a, r, h, f], i) => `<span class="hb-f" style="--a:${a}deg;--r:${r}%;--i:${i}"><span class="hb-m"><span class="hb-s">${img(`${c.id}-${n}`, f ? "flip" : "", ` style="height:${(h / r * 100).toFixed(1)}%"`)}</span></span></span>`).join("")
      + img(`${c.id}-front`, "hb-front")
      + `<span class="hb-f hb-last"><span class="hb-m"><span class="hb-s">${img(`${c.id}-6`)}</span></span></span>`;
    stage.querySelector(".hb-box").append(el);
    return el;
  }
  const set = i => sets[i] || (sets[i] = bouquet(COLOURS[i]));
  const moves = el => [...el.querySelectorAll(".hb-m")];

  function mount() {
    if (stage) return;
    stage = document.createElement("div");
    stage.className = "hb"; stage.setAttribute("aria-hidden", "true");
    stage.innerHTML = '<div class="hb-bg"></div><div class="hb-box"><svg class="hb-disc" viewBox="-100 -100 200 200"><g>'
      + Array.from({ length: 12 }, (_, i) => `<ellipse rx="27" ry="50" cy="-48" transform="rotate(${i * 30})"/>`).join("") + '<circle r="60"/></g></svg></div>';
    hero.prepend(stage);
    stage.querySelector(".hb-box").addEventListener("click", () => FL.heroNext?.());
    /* depth: the bouquet and the shape behind it answer the pointer by different amounts */
    if (matchMedia("(hover:hover)").matches) hero.addEventListener("pointermove", e => {
      if (late || calm.matches || d.classList.contains("motion-paused")) return;
      late = requestAnimationFrame(() => { late = 0; const r = hero.getBoundingClientRect(); stage.style.setProperty("--px", ((e.clientX - r.left) / r.width - .5).toFixed(3)); stage.style.setProperty("--py", ((e.clientY - r.top) / r.height - .5).toFixed(3)); });
    });
    const rest = () => setTimeout(() => COLOURS.forEach((_, i) => set(i)), 1200);
    if (document.readyState === "complete") rest(); else addEventListener("load", rest, { once: true });
  }

  function leave(el) {
    const list = moves(el);
    const all = list.map((m, i) => m.animate([{ transform: "none", opacity: 1 }, { transform: `translateY(-${90 + i % 3 * 25}%) rotate(${i % 2 ? 70 : -70}deg) scale(.5)`, opacity: 0 }], { duration: 460, delay: (i * 5 % list.length) * 18, easing: "cubic-bezier(.5,-.3,.9,.5)", fill: "both" }));
    el.querySelectorAll(".hb-wrap,.hb-front").forEach(p => all.push(p.animate([{ transform: "none", opacity: 1 }, { transform: "translateY(8%) scale(.86)", opacity: 0 }], { duration: 300, delay: 330, easing: "ease-in", fill: "both" })));
    return Promise.allSettled(all.map(a => a.finished)).then(() => { if (el !== sets[at]) el.hidden = true; all.forEach(a => a.cancel()); });
  }
  function enter(el, wait) {
    el.getAnimations({ subtree: true }).forEach(a => { if (!(a instanceof CSSAnimation)) a.cancel(); });
    el.hidden = false;
    el.querySelectorAll(".hb-wrap,.hb-front").forEach(p => p.animate([{ transform: "translateY(14%) scale(.7)", opacity: 0 }, { opacity: 1, offset: .4 }, { transform: "none", opacity: 1 }], { duration: 620, delay: wait, easing: SPRING, fill: "backwards" }));
    const list = moves(el), last = list.length - 1;
    list.forEach((m, i) => {
      /* the last one is the butterfly that lands on the flowers (a heart in the rose bouquet) */
      const side = i % 2 ? 1 : -1, t = wait + 260 + (i === last ? 1150 : i * 85);
      m.animate([{ transform: `translate(${side * (60 + i * 37 % 90)}%,-${120 + i * 53 % 80}%) rotate(${side * (90 + i * 41 % 120)}deg) scale(.45)`, opacity: 0 }, { opacity: 1, offset: .3 }, { transform: "none", opacity: 1 }],
        { duration: i === last ? 1100 : 820, delay: t, easing: SPRING, fill: "backwards" });
    });
    /* the bow tightens once the last flower is in */
    el.querySelector(".hb-front").animate([{ transform: "none" }, { transform: "scale(1.035,.965)" }, { transform: "scale(.985,1.02)" }, { transform: "none" }], { duration: 520, delay: wait + 1650, easing: "ease-out" });
  }
  function paintBg(i, first) {
    const bg = stage.querySelector(".hb-bg"), id = COLOURS[i].id;
    const done = () => { hero.dataset.tone = id; };
    if (first || calm.matches) return done();
    const w = document.createElement("div"); w.className = "hb-bg"; w.dataset.tone = id;
    bg.after(w);
    const s = stage.querySelector(".hb-box").getBoundingClientRect(), h = hero.getBoundingClientRect(), x = s.left - h.left + s.width / 2, y = s.top - h.top + s.height * .5, r = Math.hypot(Math.max(x, h.width - x), Math.max(y, h.height - y));
    w.animate({ clipPath: [`circle(0 at ${x}px ${y}px)`, `circle(${r}px at ${x}px ${y}px)`] }, { duration: 900, easing: "cubic-bezier(.6,0,.2,1)", fill: "both" }).finished.then(() => w.remove(), () => w.remove());
    setTimeout(done, 260); /* the text changes tone while the colour passes under it */
    stage.querySelector(".hb-disc").animate([{ scale: "1" }, { scale: ".55", offset: .35 }, { scale: "1" }], { duration: 1150, easing: SPRING });
  }
  function go(i) {
    mount();
    if (i === at) return;
    const old = sets[at], first = at < 0; at = i;
    hero.classList.remove("is-light");
    paintBg(i, first);
    const el = set(i);
    if (calm.matches) { if (old) old.hidden = true; el.hidden = false; return; }
    if (old) leave(old);
    /* decode before the flight, so the pieces do not pop in half way (but never hold the hero back) */
    Promise.race([Promise.allSettled([...el.querySelectorAll("img")].map(x => x.decode())), new Promise(r => setTimeout(r, 1500))]).then(() => { if (at === i) enter(el, old ? 320 : 0); });
  }
  FL.bloom = { go, colours: COLOURS };
  if (d.dataset.hero === "bloom") go(0);
})();
