/* Floréa data layer: FL.loadCatalog() -> Promise<Catalog>.
   Reads the dashboard API first (FLOREA.apiUrl/catalog, limited to apiTimeoutMs). When the API is down or slow it reads the
   server's copy, products/catalog.json, which the dashboard rewrites after every change (backend StorePages), and last
   data/catalog.json from the repo, so the store keeps working with the latest prices it can find.
   FL.catalogSource tells which one answered: "api", "copy" or "static". */
(() => {
  const FL = window.FL = window.FL || {};
  const TIMEOUT_MS = 8000;
  const COPY = "products/catalog.json"; // not in git: written on the server only, so a 404 here locally is expected
  let pending = null;

  const valid = c => c && typeof c === "object" && c.settings && typeof c.settings.whatsapp === "string" && Array.isArray(c.settings.governorates) && c.settings.governorates.length &&
    Array.isArray(c.categories) && c.categories.length && Array.isArray(c.products) && c.products.length && Array.isArray(c.occasions);

  /* fetch + parse JSON, aborting after ms; any failure rejects */
  const getJson = (url, ms) => {
    const ctl = new AbortController();
    const timer = setTimeout(() => ctl.abort(), ms);
    return fetch(url, { signal: ctl.signal, cache: "no-cache" })
      .then(r => { if (!r.ok) throw new Error("http"); return r.json(); })
      .then(c => { if (!valid(c)) throw new Error("shape"); return c; })
      .finally(() => clearTimeout(timer));
  };

  /* ?mood=&season=&scheme=&hero= preview a theme on this page only (the head script paints it, this keeps the catalog in step) */
  const previewTheme = c => {
    const q = new URLSearchParams(location.search), t = Object.assign({}, c.settings.theme);
    ["mood", "season", "scheme", "hero"].forEach(k => { const v = q.get(k); if (v && /^[a-z0-9-]+$/.test(v)) { t[k] = v; FL.themePreview = true; } });
    c.settings.theme = t;
  };

  FL.loadCatalog = () => {
    if (FL.catalog) return Promise.resolve(FL.catalog);
    if (pending) return pending;
    const api = window.FLOREA.apiUrl
      ? getJson(window.FLOREA.apiUrl + "/catalog", window.FLOREA.apiTimeoutMs || 3000).then(c => { FL.catalogSource = "api"; return c; })
      : Promise.reject(new Error("no api"));
    pending = api
      .catch(() => getJson(COPY, TIMEOUT_MS).then(c => { FL.catalogSource = "copy"; return c; }))
      .catch(() => getJson(window.FLOREA.catalogUrl, TIMEOUT_MS).then(c => { FL.catalogSource = "static"; return c; }))
      .then(c => { previewTheme(c); FL.catalog = c; return c; })
      .catch(() => { pending = null; throw new Error("catalog"); });
    return pending;
  };

  /* FL.api(path, body?, timeoutMs?, {method?, token?}) -> Promise<{status, json}>. POST JSON when there is a body, GET otherwise;
     token: a store account's sign-in (account.js), sent as a bearer header, never in the address.
     Rejects on a network error or timeout (HTTP errors such as 404/422 resolve with their status). */
  FL.api = (path, body, timeoutMs, extra = {}) => {
    const ctl = new AbortController();
    const timer = setTimeout(() => ctl.abort(), timeoutMs || window.FLOREA.apiTimeoutMs || 3000);
    const opts = { signal: ctl.signal, headers: { Accept: "application/json" } };
    if (body !== undefined) { opts.method = "POST"; opts.headers["Content-Type"] = "application/json"; opts.body = JSON.stringify(body); }
    if (extra.method) opts.method = extra.method;
    if (extra.token) opts.headers.Authorization = "Bearer " + extra.token;
    return fetch(window.FLOREA.apiUrl + path, opts)
      .then(r => r.json().catch(() => null).then(json => ({ status: r.status, json })))
      .finally(() => clearTimeout(timer));
  };

  /* resolves when the DOM is parsed (pages start only after both the catalog and the DOM are ready) */
  FL.domReady = () => document.readyState === "loading"
    ? new Promise(r => document.addEventListener("DOMContentLoaded", r, { once: true }))
    : Promise.resolve();
})();
