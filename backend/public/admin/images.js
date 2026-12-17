/* Floréa admin: client-side WebP resizing + product gallery (upload, reorder with buttons, delete). */
(function () {
  "use strict";
  var FA = (window.FA = window.FA || {});
  var SIZES = [1200, 800, 400];
  var OFFLINE = "ماقدرناش نحفظ، النت ممكن يكون فصل";

  function load(file) {
    if (window.createImageBitmap) {
      return createImageBitmap(file, { imageOrientation: "from-image" }).catch(function () { return viaImg(file); });
    }
    return viaImg(file);
  }
  function viaImg(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error("decode")); };
      img.src = url;
    });
  }
  /* WebP when the browser can encode it; iOS Safari silently returns PNG, so fall back to JPEG (the server converts). */
  function toBlob(canvas) {
    return new Promise(function (resolve, reject) {
      canvas.toBlob(function (b) {
        if (b && b.type === "image/webp") return resolve(b);
        canvas.toBlob(function (j) {
          if (j && j.type === "image/jpeg") resolve(j); else reject(new Error("webp"));
        }, "image/jpeg", 0.85);
      }, "image/webp", 0.85);
    });
  }

  /* A File, or a photo already read (a bitmap or a canvas) -> { w1200, w800, w400 } WebP blobs, width = min(original width, size). */
  FA.resizeToWebp = function (file) {
    return (file instanceof Blob ? load(file) : Promise.resolve(file)).then(function (src) {
      var sw = src.width || src.naturalWidth, sh = src.height || src.naturalHeight;
      return Promise.all(SIZES.map(function (size) {
        var w = Math.min(sw, size), h = Math.round(sh * (w / sw));
        var c = document.createElement("canvas");
        c.width = w; c.height = h;
        var ctx = c.getContext("2d");
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(src, 0, 0, w, h);
        return toBlob(c);
      })).then(function (b) {
        if (src.close) src.close();
        return { w1200: b[0], w800: b[1], w400: b[2] };
      });
    });
  };

  var root = document.getElementById("images");
  if (!root) return;
  var list = root.querySelector("[data-gallery]"), input = document.getElementById("img-input");
  var status = root.querySelector("[data-status]"), prog = root.querySelector("[data-progress]");
  var noImg = root.querySelector("[data-no-image]"), review = root.querySelector("[data-review]"), share = root.querySelector("[data-share]");
  var base = root.dataset.url, images = JSON.parse(root.dataset.images || "[]");

  function loginRedirect() { location.href = "/admin/login?next=" + encodeURIComponent(location.pathname + location.search); }
  function say(t) { status.textContent = t || ""; }
  function problem(r) {
    if (r.status === 401 || r.status === 419) { loginRedirect(); return; }
    var msg = r.data && r.data.errors ? [].concat(Object.values(r.data.errors)[0])[0] : (r.data && r.data.message) || OFFLINE;
    FA.toast(msg, "error");
  }

  function render() {
    list.textContent = "";
    noImg.hidden = images.length > 0;
    share.hidden = images.length === 0;
    if (images.length && share.dataset.of !== images[0]) { share.dataset.of = images[0]; share.querySelector("img").src = share.dataset.src + "?v=" + encodeURIComponent(images[0].slice(-60)); }
    images.forEach(function (url, i) {
      var li = document.createElement("li"), img = document.createElement("img");
      img.src = url; img.alt = "صورة " + (i + 1); img.loading = "lazy"; img.width = 160; img.height = 200;
      li.appendChild(img);
      if (i === 0) { var f = document.createElement("p"); f.className = "first"; f.textContent = "الصورة الأساسية"; li.appendChild(f); }
      var bar = document.createElement("div"); bar.className = "bar";
      // RTL: "before" means toward the start (right side), "after" toward the end.
      bar.appendChild(btn("قبل", i === 0, function () { move(i, i - 1); }, "حرّك الصورة " + (i + 1) + " قبل"));
      bar.appendChild(btn("بعد", i === images.length - 1, function () { move(i, i + 1); }, "حرّك الصورة " + (i + 1) + " بعد"));
      var d = btn("امسح", false, function () { remove(i); }, "امسح الصورة " + (i + 1));
      d.classList.add("btn--danger");
      bar.appendChild(d);
      li.appendChild(bar);
      list.appendChild(li);
    });
  }
  function btn(text, disabled, fn, label) {
    var b = document.createElement("button");
    b.type = "button"; b.className = "btn btn--sm"; b.textContent = text; b.disabled = disabled;
    b.setAttribute("aria-label", label); b.addEventListener("click", fn);
    return b;
  }

  function move(from, to) {
    if (to < 0 || to >= images.length) return;
    var order = images.map(function (_, i) { return i; });
    order.splice(to, 0, order.splice(from, 1)[0]);
    FA.request(base, { method: "PUT", body: { order: order } }).then(function (r) {
      if (!r.ok) return problem(r);
      images = r.data.images; render(); FA.toast("اتغيّر الترتيب");
    }).catch(function () { FA.toast(OFFLINE, "error"); });
  }
  function remove(i) {
    if (!window.confirm("تمسح الصورة دي؟")) return;
    FA.request(base + "/" + i, { method: "DELETE" }).then(function (r) {
      if (!r.ok) return problem(r);
      images = r.data.images; render(); FA.toast("اتمسحت الصورة");
    }).catch(function () { FA.toast(OFFLINE, "error"); });
  }

  /* photos that fit go up at once; the others wait for a look (photo-fit.js) */
  function take(files) {
    var good = [], look = [];
    input.disabled = true; say("بنراجع الصور…");
    Array.prototype.slice.call(files).reduce(function (before, file) {
      return before.then(function () { return load(file); }).then(function (src) {
        var check = FA.photoNotes(src);
        if (check.notes.length) look.push({ src: src, check: check }); else good.push(src);
      });
    }, Promise.resolve()).then(function () {
      say("");
      if (!look.length) return good;
      return FA.reviewPhotos(review, look).then(function (list) {
        return good.concat(list.map(function (p) { return FA.fitPhoto(p.src, p.mode); }));
      });
    }).then(function (list) {
      if (list.length) upload(list); else { input.disabled = false; input.value = ""; }
    }).catch(function () {
      FA.toast("الصورة دي مش مدعومة. جرّب صورة JPG أو PNG.", "error"); say(""); input.disabled = false; input.value = "";
    });
  }

  function upload(files) {
    var todo = files.slice(), n = todo.length, done = 0;
    input.disabled = true; prog.hidden = false;
    function bar() { prog.firstElementChild.style.width = Math.round((done / n) * 100) + "%"; }
    bar();
    function next() {
      var file = todo.shift();
      if (!file) return Promise.resolve();
      say("بنجهّز الصورة " + (done + 1) + " من " + n + "…");
      return FA.resizeToWebp(file).then(function (s) {
        var fd = new FormData();
        ["w1200", "w800", "w400"].forEach(function (k) {
          fd.append(k, s[k], "i-" + k.slice(1) + (s[k].type === "image/jpeg" ? ".jpg" : ".webp"));
        });
        say("بنرفع الصورة " + (done + 1) + " من " + n + "…");
        return FA.request(base, { body: fd });
      }).then(function (r) {
        if (!r.ok) { problem(r); throw new Error("stop"); }
        images = r.data.images; done++; bar(); render();
        return next();
      });
    }
    next().then(function () { FA.toast(n > 1 ? "اترفعوا " + n + " صور" : "اترفعت الصورة"); say(""); })
      .catch(function (e) { if (e.message !== "stop") { FA.toast(e.message === "decode" || e.message === "webp" ? "الصورة دي مش مدعومة. جرّب صورة JPG أو PNG." : OFFLINE, "error"); } say(""); })
      .then(function () { input.disabled = false; input.value = ""; prog.hidden = true; });
  }

  input.addEventListener("change", function () { if (input.files && input.files.length) take(input.files); });
  render();
})();
