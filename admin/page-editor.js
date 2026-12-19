/* Qalb-E-Abbas admin — page content editor (Admin → SEO → page → Edit text / Add content). */
(function () {
  "use strict";

  // ---------- Edit text ----------
  var form = document.getElementById("pc-form");
  if (form) {
    var eds = [].slice.call(form.querySelectorAll(".pc-ed"));
    var count = form.querySelector("[data-pc-count]");
    var last = null, sent = false;
    function changed(el) { return el.innerHTML.trim() !== el.dataset.orig.trim(); }
    function update() {
      var n = 0;
      eds.forEach(function (el) { var c = changed(el); el.parentNode.classList.toggle("is-dirty", c); if (c) n++; });
      count.textContent = n ? n + " block" + (n > 1 ? "s" : "") + " changed" : "No changes yet";
      form.classList.toggle("has-changes", n > 0);
      return n;
    }
    eds.forEach(function (el) {
      el.addEventListener("focus", function () { last = el; });
      el.addEventListener("input", update);
      el.addEventListener("keydown", function (e) {
        if (e.key === "Enter") { e.preventDefault(); if (e.shiftKey) document.execCommand("insertLineBreak"); }
        if ((e.ctrlKey || e.metaKey) && e.key === "s") { e.preventDefault(); form.requestSubmit(); }
      });
      // Paste as plain text so no fonts or colours come along.
      el.addEventListener("paste", function (e) {
        e.preventDefault();
        var t = (e.clipboardData || window.clipboardData).getData("text/plain").replace(/\s*\n\s*/g, " ");
        document.execCommand("insertText", false, t);
      });
    });
    document.querySelectorAll("[data-fmt]").forEach(function (b) {
      b.addEventListener("mousedown", function (e) { e.preventDefault(); });   // keep the selection
      b.addEventListener("click", function () {
        if (!last) return;
        last.focus();
        var c = b.dataset.fmt;
        if (c === "link") {
          var u = window.prompt("Link address (for example /contact or https://…):", "/");
          if (u) document.execCommand("createLink", false, u.trim());
        } else document.execCommand(c);
        update();
      });
    });
    var find = document.querySelector("[data-pc-find]"), only = document.querySelector("[data-pc-edited]");
    function filter() {
      var q = (find.value || "").toLowerCase();
      form.querySelectorAll(".pc-group").forEach(function (g) {
        var any = false;
        g.querySelectorAll(".pc-row").forEach(function (r) {
          var show = (!q || r.textContent.toLowerCase().indexOf(q) >= 0) && (!only.checked || r.classList.contains("is-edited") || r.classList.contains("is-dirty"));
          r.hidden = !show; if (show) any = true;
        });
        g.hidden = !any;
      });
    }
    if (find) find.addEventListener("input", filter);
    if (only) only.addEventListener("change", filter);
    form.addEventListener("submit", function (e) {
      if (!update()) { e.preventDefault(); count.textContent = "Nothing to save yet: click a text and change it."; return; }
      eds.forEach(function (el) {
        if (!changed(el)) return;
        var t = document.createElement("textarea");
        t.name = "b[" + el.dataset.key + "]"; t.hidden = true; t.value = el.innerHTML;
        form.appendChild(t);
      });
      sent = true;
    });
    window.addEventListener("beforeunload", function (e) { if (!sent && update()) { e.preventDefault(); e.returnValue = ""; } });
  }

  // ---------- Add content (section editor) ----------
  var sf = document.getElementById("sec-form");
  if (sf) {
    var ed = document.getElementById("sec-ed"), src = document.getElementById("sec-src");
    var hidden = sf.querySelector('textarea[name="html"]');
    var srcMode = false, start = ed.innerHTML, done = false;
    function exec(c, v) { ed.focus(); document.execCommand(c, false, v || null); }
    document.getElementById("sec-bar").addEventListener("click", function (e) {
      var b = e.target.closest("button[data-cmd]");
      if (!b) return;
      e.preventDefault();
      var c = b.dataset.cmd;
      if (srcMode && c !== "source") return;
      if (c === "h3" || c === "p" || c === "blockquote") exec("formatBlock", c === "p" ? "P" : c.toUpperCase());
      else if (c === "link") { var u = window.prompt("Link address (for example /contact or https://…):", "/"); if (u) exec("createLink", u.trim()); }
      else if (c === "table") exec("insertHTML", "<table><thead><tr><th>Column 1</th><th>Column 2</th></tr></thead><tbody><tr><td>…</td><td>…</td></tr><tr><td>…</td><td>…</td></tr></tbody></table><p><br></p>");
      else if (c === "source") {
        srcMode = !srcMode;
        if (srcMode) src.value = ed.innerHTML; else ed.innerHTML = src.value;
        ed.hidden = srcMode; src.hidden = !srcMode; b.classList.toggle("is-on", srcMode);
      } else exec(c);
    });
    var img = sf.querySelector("[data-cmd-img]");
    if (img) img.addEventListener("change", function () {
      if (!img.value) return;
      var alt = (img.options[img.selectedIndex].dataset.alt || "").replace(/"/g, "&quot;");
      exec("insertHTML", '<figure><img src="' + img.value + '" alt="' + alt + '"></figure><p><br></p>');
      img.value = "";
    });
    ed.addEventListener("paste", function (e) {
      var html = e.clipboardData && e.clipboardData.getData("text/html");
      if (!html) return;
      e.preventDefault();
      var box = document.createElement("div");
      box.innerHTML = html;
      box.querySelectorAll("style,script,meta,link,title").forEach(function (n) { n.remove(); });
      box.querySelectorAll("*").forEach(function (n) {
        ["style", "class", "id", "face", "color", "size", "dir", "lang"].forEach(function (a) { n.removeAttribute(a); });
        if (/^H[12]$/.test(n.tagName)) { var h = document.createElement("h3"); h.innerHTML = n.innerHTML; n.replaceWith(h); }
      });
      document.execCommand("insertHTML", false, box.innerHTML);
    });
    sf.addEventListener("submit", function () { hidden.value = srcMode ? src.value : ed.innerHTML; done = true; });
    window.addEventListener("beforeunload", function (e) { if (!done && (srcMode ? src.value : ed.innerHTML) !== start) { e.preventDefault(); e.returnValue = ""; } });
  }

})();
