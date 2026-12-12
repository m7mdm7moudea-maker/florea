/* The moving hero ("bloom"): a chenille bouquet that is put together flower by flower in front of a quiet photographed wall,
   then again in another soft colour.
   Shown when settings.theme.hero is "bloom" (dashboard > شكل الموقع, or ?hero=bloom); app.js owns the timer and the buttons.
   Each flower is its own cut-out in assets/img/hero/bloom/: <colour>-1..6, <colour>-wrap (whole paper) and
   <colour>-front (the part before the stems); room-<colour> is the wall behind it. */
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
    { id: "blush", ar: "وردي", en: "Blush", dot: "#d79a98" },
    { id: "cream", ar: "كريمي", en: "Cream", dot: "#ecd8b8" },
    { id: "mauve", ar: "موف", en: "Mauve", dot: "#a56d8c" }
  ];
  const SETTLE = "cubic-bezier(.25,1.16,.4,1)"; /* a small, soft overshoot */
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
  const room = i => { const im = stage.querySelectorAll(".hb-rooms img")[i]; if (!im.getAttribute("src")) im.src = `${DIR}room-${COLOURS[i].id}.webp`; return im; };
  const moves = el => [...el.querySelectorAll(".hb-m")];

  function mount() {
    if (stage) return;
    stage = document.createElement("div");
    stage.className = "hb"; stage.setAttribute("aria-hidden", "true");
    stage.innerHTML = `<div class="hb-rooms">${COLOURS.map(c => `<img data-k="${c.id}" alt="" width="1600" height="900">`).join("")}</div><div class="hb-box"><i class="hb-shadow"></i></div>`;
    hero.prepend(stage);
    stage.querySelector(".hb-box").addEventListener("click", () => FL.heroNext?.());
    /* depth: the bouquet and the shape behind it answer the pointer by different amounts */
    if (matchMedia("(hover:hover)").matches) hero.addEventListener("pointermove", e => {
      if (late || calm.matches || d.classList.contains("motion-paused")) return;
      late = requestAnimationFrame(() => { late = 0; const r = hero.getBoundingClientRect(); stage.style.setProperty("--px", ((e.clientX - r.left) / r.width - .5).toFixed(3)); stage.style.setProperty("--py", ((e.clientY - r.top) / r.height - .5).toFixed(3)); });
    });
    const rest = () => setTimeout(() => COLOURS.forEach((_, i) => { set(i); room(i); }), 1200);
    if (document.readyState === "complete") rest(); else addEventListener("load", rest, { once: true });
  }

  function leave(el) {
    const list = moves(el);
    const all = list.map((m, i) => m.animate([{ transform: "none", opacity: 1 }, { transform: `translateY(-16%) rotate(${i % 2 ? 5 : -5}deg)`, opacity: 0 }], { duration: 620, delay: (list.length - 1 - i) * 35, easing: "ease-in", fill: "both" }));
    el.querySelectorAll(".hb-wrap,.hb-front").forEach(p => all.push(p.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 560, delay: 480, easing: "ease-in-out", fill: "both" })));
    return Promise.allSettled(all.map(a => a.finished)).then(() => { if (el !== sets[at]) el.hidden = true; all.forEach(a => a.cancel()); });
  }
  function enter(el, wait) {
    el.getAnimations({ subtree: true }).forEach(a => { if (!(a instanceof CSSAnimation)) a.cancel(); });
    el.hidden = false;
    el.querySelectorAll(".hb-wrap,.hb-front").forEach(p => p.animate([{ transform: "translateY(3%)", opacity: 0 }, { transform: "none", opacity: 1 }], { duration: 800, delay: wait, easing: "ease-out", fill: "backwards" }));
    const list = moves(el), last = list.length - 1;
    list.forEach((m, i) => {
      const side = i % 2 ? 1 : -1, end = i === last; /* the last one is the butterfly that lands on the flowers (a heart in the blush bouquet) */
      m.animate([{ transform: `translate(${end ? "140%" : "0"},-${end ? 120 : 34 + i * 13 % 18}%) rotate(${side * (8 + i * 7 % 9)}deg)`, opacity: 0 }, { opacity: 1, offset: .45 }, { transform: "none", opacity: 1 }],
        { duration: end ? 1900 : 1250, delay: wait + 420 + i * 130 + (end ? 350 : 0), easing: end ? "cubic-bezier(.3,.6,.3,1)" : SETTLE, fill: "backwards" });
    });
  }
  function paintRoom(i) {
    const im = room(i);
    (im.decode ? im.decode().catch(() => {}) : Promise.resolve()).then(() => { if (at === i) stage.querySelectorAll(".hb-rooms img").forEach(x => x.classList.toggle("on", x === im)); });
    hero.dataset.tone = COLOURS[i].id;
  }
  function go(i) {
    mount();
    if (i === at) return;
    const old = sets[at]; at = i;
    hero.classList.remove("is-light");
    paintRoom(i);
    const el = set(i);
    if (calm.matches) { if (old) old.hidden = true; el.hidden = false; return; }
    if (old) leave(old);
    /* decode before the flight, so the pieces do not pop in half way (but never hold the hero back) */
    Promise.race([Promise.allSettled([...el.querySelectorAll("img")].map(x => x.decode())), new Promise(r => setTimeout(r, 1500))]).then(() => { if (at === i) enter(el, old ? 900 : 100); });
  }
  FL.bloom = { go, colours: COLOURS };
  if (d.dataset.hero === "bloom") go(0);
})();
