/* Floréa data layer: FL.loadCatalog() -> Promise<Catalog>.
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
    pending = fetch(window.FLOREA.catalogUrl, { signal: ctl.signal, cache: "no-cache" })
      .then(r => { if (!r.ok) throw new Error("http"); return r.json(); })
      .then(c => { if (!valid(c)) throw new Error("shape"); FL.catalog = c; return c; })
      .catch(() => { pending = null; throw new Error("catalog"); })
      .finally(() => clearTimeout(timer));
    return pending;
  };

  /* FL.api(path, body?, timeoutMs?) -> Promise<{status, json}>. POST JSON when there is a body, GET otherwise.
     Rejects on a network error or timeout (HTTP errors such as 404/422 resolve with their status). */
  FL.api = (path, body, timeoutMs) => {
    const ctl = new AbortController();
    const timer = setTimeout(() => ctl.abort(), timeoutMs || window.FLOREA.apiTimeoutMs || 3000);
    const opts = { signal: ctl.signal, headers: { Accept: "application/json" } };
    if (body !== undefined) { opts.method = "POST"; opts.headers["Content-Type"] = "application/json"; opts.body = JSON.stringify(body); }
    return fetch(window.FLOREA.apiUrl + path, opts)
      .then(r => r.json().catch(() => null).then(json => ({ status: r.status, json })))
      .finally(() => clearTimeout(timer));
  };

  /* resolves when the DOM is parsed (pages start only after both the catalog and the DOM are ready) */
  FL.domReady = () => document.readyState === "loading"
    ? new Promise(r => document.addEventListener("DOMContentLoaded", r, { once: true }))
    : Promise.resolve();
})();
