/* «اكتب التكلفة»: the margin beside each field as it is typed (Product::margin()), one value for the ticked rows, and a warning before
   typed numbers are lost. Saving is a plain form; admin/prices.js keeps the fields to digits, Arabic ones included. */
(function () {
  "use strict";
  var ar = function (s) { return String(s).replace(/\d/g, function (d) { return "٠١٢٣٤٥٦٧٨٩"[d]; }).replace(".", "٫"); };

  document.addEventListener("DOMContentLoaded", function () {
    var form = document.querySelector("[data-costs]");
    if (!form) return;
    var rows = Array.prototype.slice.call(form.querySelectorAll("[data-cost]"));
    var input = function (r) { return r.querySelector("[data-cost-input]"); };
    var pick = function (r) { return r.querySelector("[data-pick]"); };
    var typed = form.querySelector("[data-typed]"), hint = typed.textContent, saving = false;
    var all = form.querySelector("[data-pick-all]"), same = form.querySelector("[data-same]");
    form.querySelector("[data-bulk]").hidden = false;
    rows.forEach(function (r) { r.querySelector("[data-js]").hidden = false; });

    function show(r) {
      var v = input(r).value.trim(), price = +r.dataset.price, out = r.querySelector("[data-margin]");
      var over = v !== "" && +v > price;
      out.textContent = v === "" || price < 1 ? "" : over ? "أعلى من سعر البيع" : "هامش " + ar(Math.round((price - v) / price * 1000) / 10) + "٪";
      r.classList.toggle("is-over", over);
      r.classList.toggle("is-typed", v !== "");
    }
    function count() {
      var n = rows.filter(function (r) { return input(r).value.trim() !== ""; }).length;
      typed.textContent = n ? "اتكتب " + ar(n) + " من " + ar(rows.length) + "، ولسه ماتحفظش." : hint;
      return n;
    }
    function ticks() {
      var on = rows.filter(function (r) { return pick(r).checked; }).length;
      all.checked = on === rows.length;
      all.indeterminate = on > 0 && on < rows.length;
    }

    rows.forEach(function (r) {
      input(r).addEventListener("input", function () { show(r); count(); });
      pick(r).addEventListener("change", ticks);
      show(r);
    });
    all.addEventListener("change", function () { rows.forEach(function (r) { pick(r).checked = all.checked; }); ticks(); });

    function fill() {
      var on = rows.filter(function (r) { return pick(r).checked; });
      if (same.value.trim() === "") { FA.toast("اكتب التكلفة الأول.", "error"); same.focus(); return; }
      if (!on.length) { FA.toast("حدد منتج واحد على الأقل.", "error"); return; }
      on.forEach(function (r) { input(r).value = same.value.trim(); pick(r).checked = false; show(r); });
      ticks();
      count();
      FA.toast("اتحطت. دوس «احفظ» عشان تتسجّل.");
    }
    form.querySelector("[data-same-go]").addEventListener("click", fill);
    same.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); fill(); } });

    form.addEventListener("submit", function () { saving = true; });
    window.addEventListener("beforeunload", function (e) { if (!saving && count()) e.preventDefault(); });
    window.addEventListener("pageshow", function () { saving = false; rows.forEach(show); ticks(); count(); }); // what the browser put back after «back»
  });
})();
