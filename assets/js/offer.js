/* The first popup: one set with its price, shown once a week. The set is an ordinary product, so its price, its old price and
   whether it shows at all come from the dashboard: hide the product and the popup goes with it. Not loaded on the tracking page. */
(() => {
  const FL = window.FL, ID = "set-rose-letter", KEY = "fl-offer", WEEK = 7 * 864e5, WAIT = 9000;
  const T = {
    ar: { title: "بوكيه ومعاه حرفها", text: (p, o) => `بوكيه وسط وميدالية بأول حرف من اسمها بـ${p} جنيه بدل ${o}.`, cta: "شوف الباكدج" },
    en: { title: "A bouquet with her letter", text: (p, o) => `A medium bouquet and a keyring with the first letter of her name, EGP ${p} instead of EGP ${o}.`, cta: "See the set" }
  };
  /* private mode or blocked storage: no memory of the last time, so stay quiet instead of showing it on every page */
  const seen = () => { try { return Date.now() - (+window.localStorage.getItem(KEY) || 0) < WEEK; } catch { return true; } };
  const busy = () => document.hidden || document.querySelector("dialog[open]") || document.body.classList.contains("cart-open")
    || document.querySelector("#drawer-nav.open") || /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || "");

  function show() {
    if (seen()) return;
    if (busy()) { setTimeout(show, 4000); return; }
    const p = FL.catalog?.products.find(x => x.id === ID);
    if (!p || !p.old) return;
    const t = T[FL.L()], d = document.createElement("dialog"), img = FL.imgsOf(p)[0];
    d.className = "offer"; d.setAttribute("aria-labelledby", "offer-title");
    d.innerHTML = `<div class="offer-ph"><img src="${img}" alt="${FL.esc(FL.altOf(p))}" width="800" height="1000" onerror="window.FL&&FL.imgFallback(this)"></div>
      <div class="offer-body"><h2 id="offer-title">${t.title}</h2><p>${t.text(FL.num(p.price), FL.num(p.old))}</p><a class="btn btn-dark" href="${FL.productUrl(p.id)}">${t.cta}</a></div>
      <button class="icon-btn offer-close" type="button" aria-label="${FL.u().close}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>`;
    d.querySelector(".offer-close").onclick = () => d.close();
    d.addEventListener("click", e => { if (e.target === d) d.close(); });
    d.addEventListener("close", () => d.remove());
    document.body.append(d);
    d.showModal();
    try { window.localStorage.setItem(KEY, Date.now()); } catch { /* seen() already said no */ }
  }
  const here = document.body.dataset.product || new URLSearchParams(location.search).get("id");
  if (here !== ID && "HTMLDialogElement" in window) setTimeout(show, WAIT);
})();
