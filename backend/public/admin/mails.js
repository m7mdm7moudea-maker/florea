/* «الميلات» (views/admin/mails): a switch saves itself, the preview opens in a sandboxed frame, the test goes to the admin's own address. */
(function () {
  "use strict";
  var OFFLINE = "ماقدرناش نحفظ، النت ممكن يكون فصل";

  function login() { location.href = "/admin/login?next=" + encodeURIComponent(location.pathname); }

  function call(url, opts, done) {
    return window.FA.request(url, opts).then(function (r) {
      if (r.status === 401 || r.status === 419) { login(); return; }
      var msg = r.data && r.data.message;
      window.FA.toast(r.status < 500 && msg ? msg : r.ok ? "اتحفظ" : OFFLINE, r.ok ? "" : "error");
      done(r.ok);
    }).catch(function () { window.FA.toast(OFFLINE, "error"); done(false); });
  }

  document.addEventListener("change", function (e) {
    var box = e.target.closest("[data-mail-switch]");
    if (!box) return;
    box.disabled = true;
    call(box.dataset.url, { method: "PUT", body: { on: box.checked } }, function (ok) {
      box.disabled = false;
      if (!ok) box.checked = !box.checked; // the switch always says what is saved
    });
  });

  document.addEventListener("click", function (e) {
    var test = e.target.closest("[data-mail-test]");
    if (test) {
      var label = test.textContent;
      test.disabled = true;
      test.textContent = "بيتبعت…";
      call(test.dataset.mailTest, {}, function () { test.disabled = false; test.textContent = label; });
      return;
    }
    var dlg = document.getElementById("mail-preview"), show = e.target.closest("[data-mail-preview]");
    if (show) {
      dlg.querySelector("#mp-title").textContent = show.dataset.title;
      dlg.querySelector("[data-frame]").src = show.dataset.mailPreview;
      dlg.showModal();
    } else if (e.target === dlg || e.target.closest("#mail-preview [data-close]")) dlg.close();
  });
})();
