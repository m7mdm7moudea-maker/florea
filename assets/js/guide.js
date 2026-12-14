/* Floréa guides ([en/]guides/<slug>/, written by backend StorePages), besides collection.js: «عايز تقول إيه؟» shows one answer at a
   time, and the card messages take a name and can be copied. Without this file every answer and message is on the page. */
(() => {
  const FL = window.FL, { $, $$ } = FL;

  /* the choices are links to their answers (#say-…): one answer is shown, and the address keeps it */
  const say = $(".gd-say");
  if (say) {
    const links = $$(".col-jump a", say), panels = $$(".gd-panel", say);
    const pick = id => {
      if (!panels.some(p => p.id === id)) return false;
      panels.forEach(p => { p.hidden = p.id !== id; });
      links.forEach(a => { if (a.hash.slice(1) === id) a.setAttribute("aria-current", "true"); else a.removeAttribute("aria-current"); });
      return true;
    };
    links.forEach(a => a.addEventListener("click", e => { e.preventDefault(); pick(a.hash.slice(1)); history.replaceState(null, "", a.hash ? a.href : ""); }));
    window.addEventListener("hashchange", () => pick(location.hash.slice(1)));
    if (pick(location.hash.slice(1))) $(location.hash).scrollIntoView(); else pick(panels[0].id);
  }

  const who = $(".gd-who");
  if (who) {
    const slots = $$(".gd-name"), empty = slots[0]?.textContent;
    who.hidden = false;
    $("input", who).addEventListener("input", e => slots.forEach(s => { s.textContent = e.target.value.trim() || empty; }));
  }
  $$(".gd-copy").forEach(b => {
    const text = $("p", b.parentNode), words = b.closest(".gd").dataset;
    b.hidden = false;
    b.addEventListener("click", async () => {
      try { await navigator.clipboard.writeText(text.textContent); FL.toast(words.copied); }
      catch { getSelection().selectAllChildren(text); FL.toast(words.failed); }
    });
  });
})();
