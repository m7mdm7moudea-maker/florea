/* Florida data layer: FL.loadCatalog() -> Promise<Catalog>.
   Phase 1 reads data/catalog.json; a later phase can swap the source here without touching the pages. */
(() => {
  const FL = window.FL = window.FL || {};
  const TIMEOUT_MS = 8000;
  let pending = null;

  const valid = c => c && typeof c === "object" && c.settings && Array.isArray(c.categories) && Array.isArray(c.products) && Array.isArray(c.occasions);

  FL.loadCatalog = () => {
    if (FL.catalog) return Promise.resolve(FL.catalog);
    if (pending) return pending;
    const ctl = new AbortController();
    const timer = setTimeout(() => ctl.abort(), TIMEOUT_MS);
    pending = fetch(window.FLORIDA.catalogUrl, { signal: ctl.signal, cache: "no-cache" })
      .then(r => { if (!r.ok) throw new Error("http"); return r.json(); })
      .then(c => { if (!valid(c)) throw new Error("shape"); FL.catalog = c; return c; })
      .catch(() => { pending = null; throw new Error("catalog"); })
      .finally(() => clearTimeout(timer));
    return pending;
  };

  /* resolves when the DOM is parsed (pages start only after both the catalog and the DOM are ready) */
  FL.domReady = () => document.readyState === "loading"
    ? new Promise(r => document.addEventListener("DOMContentLoaded", r, { once: true }))
    : Promise.resolve();
})();
