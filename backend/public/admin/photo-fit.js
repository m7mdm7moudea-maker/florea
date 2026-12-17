/* Floréa admin: what a chosen photo needs before it goes up. The store shows product photos 4:5 (portrait), so a photo of
   another shape is completed to 4:5 with its own colours, or cut, or left as it is: the shop chooses and sees it first. */
(function () {
  "use strict";
  var FA = (window.FA = window.FA || {});
  var RATIO = 4 / 5, MAX = 1500, SMALL = 700;

  function size(src) { return { w: src.naturalWidth || src.width, h: src.naturalHeight || src.height }; }
  function canvas(w, h) {
    var c = document.createElement("canvas"); c.width = Math.max(1, Math.round(w)); c.height = Math.max(1, Math.round(h));
    var x = c.getContext("2d"); x.imageSmoothingEnabled = true; x.imageSmoothingQuality = "high";
    return c;
  }

  /* what to tell the shop about a photo; nothing = it is right as it is */
  FA.photoNotes = function (src) {
    var s = size(src), r = s.w / s.h, notes = [];
    if (r > RATIO * 1.1) notes.push(r > 1.1 ? "الصورة بالعرض، وصور المتجر بالطول." : "الصورة أعرض من مقاس المتجر.");
    else if (r < RATIO / 1.1) notes.push("الصورة أطول من مقاس المتجر.");
    var shape = notes.length > 0;
    if (Math.min(s.w, s.h) < SMALL) notes.push("الصورة صغيرة (" + s.w + "×" + s.h + ") وممكن ماتبانش واضحة. الأفضل 1200×1500 أو أكبر.");
    return { shape: shape, notes: notes };
  };

  /* one side of the new ground: the colours of the photo's two corners on that side, easing into each other. Only the
     corners, so a product that touches the edge does not smear across it */
  function ground(src, s, wide, end) {
    var deep = Math.max(1, Math.round((wide ? s.h : s.w) / 20)), far = Math.max(1, Math.round((wide ? s.w : s.h) / 10));
    var tiny = wide ? canvas(2, 1) : canvas(1, 2), soft = wide ? canvas(64, 4) : canvas(4, 64), x = tiny.getContext("2d");
    [0, 1].forEach(function (i) {
      if (wide) x.drawImage(src, i ? s.w - far : 0, end ? s.h - deep : 0, far, deep, i, 0, 1, 1);
      else x.drawImage(src, end ? s.w - deep : 0, i ? s.h - far : 0, deep, far, 0, i, 1, 1);
    });
    soft.getContext("2d").drawImage(tiny, 0, 0, soft.width, soft.height);
    return soft;
  }

  /* the photo at 4:5: "whole" keeps all of it and carries its colours on, "cut" fills the frame from its middle */
  FA.fitPhoto = function (src, mode) {
    if (mode === "asis") return src;
    var s = size(src), wide = s.w / s.h > RATIO, k, c, x;
    if (mode === "cut") {
      var cw = wide ? s.h * RATIO : s.w, ch = wide ? s.h : s.w / RATIO;
      k = Math.min(1, MAX / ch); c = canvas(cw * k, ch * k);
      c.getContext("2d").drawImage(src, (s.w - cw) / 2, (s.h - ch) / 2, cw, ch, 0, 0, c.width, c.height);
      return c;
    }
    var W = wide ? s.w : s.h * RATIO, H = wide ? s.w / RATIO : s.h;
    k = Math.min(1, MAX / H); c = canvas(W * k, H * k); x = c.getContext("2d");
    x.imageSmoothingEnabled = true; x.imageSmoothingQuality = "high";
    var pw = Math.round(s.w * k), ph = Math.round(s.h * k), gap = wide ? (c.height - ph) / 2 : (c.width - pw) / 2;
    var fade = Math.round((wide ? ph : pw) * 0.08), reach = gap + fade;
    [false, true].forEach(function (end) {
      var g = ground(src, s, wide, end);
      if (wide) x.drawImage(g, 0, end ? c.height - reach : 0, c.width, reach);
      else x.drawImage(g, end ? c.width - reach : 0, 0, reach, c.height);
    });
    // the photo melts into its ground: no line where it ends
    var p = canvas(pw, ph), y = p.getContext("2d");
    y.drawImage(src, 0, 0, pw, ph);
    y.globalCompositeOperation = "destination-in";
    var m = wide ? y.createLinearGradient(0, 0, 0, ph) : y.createLinearGradient(0, 0, pw, 0), f = fade / (wide ? ph : pw);
    m.addColorStop(0, "transparent"); m.addColorStop(f, "#000"); m.addColorStop(1 - f, "#000"); m.addColorStop(1, "transparent");
    y.fillStyle = m; y.fillRect(0, 0, pw, ph);
    x.drawImage(p, wide ? 0 : gap, wide ? gap : 0);
    return c;
  };

  var MODES = [["whole", "كاملة، والخلفية بتكمل لوحدها"], ["cut", "مقصوصة من النص"], ["asis", "زي ما هي"]];

  /* Shows the photos that need a look and resolves with [{ src, mode }] for those to upload. items: [{ src, name, check }] */
  FA.reviewPhotos = function (box, items) {
    return new Promise(function (resolve) {
      box.textContent = ""; box.hidden = false;
      var head = document.createElement("h3"); head.textContent = items.length > 1 ? "بص على الصور دي قبل الرفع" : "بص على الصورة دي قبل الرفع";
      head.tabIndex = -1; box.appendChild(head);
      var picks = items.map(function (it, n) {
        var mode = it.check.shape ? "whole" : "asis", row = document.createElement("div"), frame = document.createElement("div"), side = document.createElement("div");
        row.className = "fit"; frame.className = "fit__frame"; side.className = "fit__side";
        it.check.notes.forEach(function (t) { var p = document.createElement("p"); p.textContent = t; side.appendChild(p); });
        function draw() {
          var out = FA.fitPhoto(it.src, mode), s = size(out), k = Math.min(1, 400 / s.w), v = canvas(s.w * k, s.h * k);
          v.getContext("2d").drawImage(out, 0, 0, v.width, v.height);
          v.setAttribute("role", "img"); v.setAttribute("aria-label", "شكل الصورة في المتجر");
          frame.textContent = ""; frame.appendChild(v);
        }
        if (it.check.shape) MODES.forEach(function (m) {
          var l = document.createElement("label"), i = document.createElement("input");
          l.className = "check"; i.type = "radio"; i.name = "fit-" + n; i.value = m[0]; i.checked = m[0] === mode;
          i.addEventListener("change", function () { mode = m[0]; draw(); });
          l.appendChild(i); l.appendChild(document.createTextNode(" " + m[1])); side.appendChild(l);
        });
        row.appendChild(frame); row.appendChild(side); box.appendChild(row); draw();
        return function () { return { src: it.src, mode: mode }; };
      });
      var bar = document.createElement("div"); bar.className = "fit__bar";
      function end(list) { box.hidden = true; box.textContent = ""; resolve(list); }
      [["ارفع كده", "btn btn--primary btn--sm", function () { end(picks.map(function (p) { return p(); })); }], ["سيبها", "btn btn--sm", function () { end([]); }]].forEach(function (b) {
        var e = document.createElement("button"); e.type = "button"; e.textContent = b[0]; e.className = b[1]; e.addEventListener("click", b[2]); bar.appendChild(e);
      });
      box.appendChild(bar); head.focus();
    });
  };
})();
