/* Floréa themes. window.flTheme (inline in <head>) sets data-mood/season/scheme before first paint; this file
   applies the catalog default (settings.theme) when it loads, runs the sun/moon toggle and tells the pages the season. */
(() => {
  const FL = window.FL, d = document.documentElement, $ = s => document.querySelector(s);
  const reduce = matchMedia("(prefers-reduced-motion: reduce)");
  /* each season promotes one occasion (catalog id) and has its own announcement line: no offers, prices or dates */
  const SEASONS = {
    ramadan: { occ: "ramadan-eid", ar: "هدايا رمضان والعيد معمولة بالإيد · اختار ألوانك وكلام الكارت", en: "Handmade Ramadan & Eid gifts · Choose your colours and card" },
    valentine: { occ: "valentine", ar: "هدايا الفالنتاين معمولة بالإيد · ورد يزهر للأبد", en: "Handmade Valentine's gifts · Forever in Bloom" },
    "mothers-day": { occ: "mothers-day", ar: "هدايا عيد الأم معمولة بالإيد · بألوانها وبكلامك", en: "Handmade Mother's Day gifts · In her colours, with your words" },
    graduation: { occ: "graduation", ar: "هدايا التخرج معمولة بالإيد · مبروك للخريجين", en: "Handmade graduation gifts · Congratulations, graduates" },
    winter: { occ: "congratulations", ar: "هدايا الشتا ورأس السنة معمولة بالإيد · دفا في كل تفصيلة", en: "Handmade winter & New Year gifts · Warmth in every detail" }
  };
  let admin = null, chose = false;
  try { admin = JSON.parse(localStorage.getItem("fl-theme")); } catch { admin = null; }

  const T = FL.theme = {};
  const setSeason = s => { T.season = SEASONS[s] ? s : "none"; T.occ = SEASONS[s] ? SEASONS[s].occ : null; };
  FL.seasonPromo = () => SEASONS[T.season] ? SEASONS[T.season][FL.L()] : "";

  /* what follows the attributes outside CSS: toggle state, browser bar colour, header logo (CSS swaps it too) */
  function sync() {
    const dark = d.dataset.scheme === "dark", m = $('meta[name="theme-color"]');
    $("#scheme-btn")?.setAttribute("aria-pressed", dark);
    if (m) m.content = getComputedStyle(d).getPropertyValue(dark ? "--deep" : "--plum").trim() || m.content;
    document.querySelectorAll(".header .logo img").forEach(i => { const a = i.getAttribute("src"), b = a.replace(/(ar|en)(-white)?\.svg$/, dark ? "$1-white.svg" : "$1.svg"); if (a !== b) i.src = b; });
  }
  /* late switch: cross-fade, or from the toggle a circle growing out of the button; instant under reduced motion */
  function swap(fn, x, y) {
    const done = () => { fn(); sync(); };
    if (!document.startViewTransition || reduce.matches || document.hidden) return done();
    if (x == null) return document.startViewTransition(done);
    d.classList.add("vt-reveal");
    const vt = document.startViewTransition(done), r = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
    vt.ready.then(() => d.animate({ clipPath: [`circle(0 at ${x}px ${y}px)`, `circle(${r}px at ${x}px ${y}px)`] }, { duration: 560, easing: "cubic-bezier(.22,.61,.36,1)", pseudoElement: "::view-transition-new(root)" })).catch(() => {});
    vt.finished.finally(() => d.classList.remove("vt-reveal"));
  }
  const apply = n => { if (n.mood !== d.dataset.mood || n.season !== d.dataset.season || n.scheme !== d.dataset.scheme || n.hero !== d.dataset.hero) swap(() => Object.assign(d.dataset, n)); };

  setSeason(d.dataset.season);
  sync();
  $("#scheme-btn")?.addEventListener("click", e => {
    const next = d.dataset.scheme === "dark" ? "light" : "dark", r = e.currentTarget.getBoundingClientRect();
    chose = true;
    try { localStorage.setItem("fl-scheme", next); } catch { /* this page only */ }
    swap(() => { d.dataset.scheme = next; }, r.left + r.width / 2, r.top + r.height / 2);
  });
  /* scheme "auto" follows the system until the visitor chooses */
  matchMedia("(prefers-color-scheme: dark)").addEventListener?.("change", () => { if (!chose) apply(window.flTheme(admin, 1)); });

  FL.loadCatalog().then(c => {
    admin = c.settings.theme || null;
    if (!FL.themePreview) try { localStorage.setItem("fl-theme", JSON.stringify(admin)); } catch { /* next visit repaints late, as now */ }
    const n = window.flTheme(admin, 1);
    if (chose) n.scheme = d.dataset.scheme;
    setSeason(n.season); /* before the page renders: promo, hero slides and occasion order read it */
    apply(n);
  }, () => {});
})();
