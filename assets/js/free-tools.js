/* Free tools page (/free-tools): three valleys.
   - First the doors: AI Prompts Valley, Tools Valley and Wholesale Suppliers. A door opens its valley (#prompts, #tools, #suppliers).
   - Wholesale Suppliers: a tab per country (UK, USA, Australia); #suppliers-usa opens a country straight away.
   - Prompts Valley: pick an AI tool, open a topic inside a category, search, or list every prompt by name (A–Z).
   - Copy a prompt with one click.
   The cards themselves come from the server (api/page.php + api/_freetools.php); without JavaScript everything shows. */
(function () {
  var choose = document.querySelector("[data-ft-choose]");
  if (!choose) return;
  var root = choose.parentNode;
  var each = function (list, fn) { Array.prototype.forEach.call(list, fn); };
  var valleys = { prompts: document.querySelector('[data-ft-valley="prompts"]'), tools: document.querySelector('[data-ft-valley="tools"]'), suppliers: document.querySelector('[data-ft-valley="suppliers"]') };
  root.classList.add("ft-js");

  // ---------- doors ----------
  function show(which, scroll) {
    choose.hidden = !!which;
    for (var k in valleys) if (valleys[k]) valleys[k].hidden = k !== which;
    if (scroll) { var t = which ? valleys[which] : choose; if (t) t.scrollIntoView({ behavior: "smooth", block: "start" }); }
  }
  function fromHash(scroll) {
    var h = location.hash.slice(1);
    if (h === "prompts" || h === "tools" || h === "suppliers") return show(h, scroll);
    if (h.indexOf("suppliers-") === 0 && valleys.suppliers) { if (supPick) supPick(h.slice(10)); return show("suppliers", scroll); }
    if (h.indexOf("ft-cat-") === 0 && valleys.prompts) return show("prompts", false);
    show("", false);
  }
  document.addEventListener("click", function (e) {
    var d = e.target.closest("[data-ft-open]");
    if (d) { e.preventDefault(); history.pushState(null, "", "#" + d.getAttribute("data-ft-open")); show(d.getAttribute("data-ft-open"), true); return; }
    var b = e.target.closest("[data-ft-back]");
    if (b) { e.preventDefault(); history.pushState(null, "", location.pathname + location.search); show("", true); }
  });
  window.addEventListener("popstate", function () { fromHash(false); });
  window.addEventListener("hashchange", function () { fromHash(false); });

  // ---------- Prompts Valley: sidebar of categories › topics, the chosen topic on the right ----------
  var pv = valleys.prompts;
  if (pv && pv.querySelector("[data-pv]")) {
    var ai = "", q = "", mode = "cat", cur = "all";
    var side = pv.querySelector("[data-pv-side]"), toggle = pv.querySelector("[data-pv-toggle]"), curLabel = pv.querySelector("[data-pv-current]");
    var panels = Array.prototype.slice.call(pv.querySelectorAll("[data-pv-panel]"));
    var cards = Array.prototype.slice.call(pv.querySelectorAll(".ft-card"));
    var home = cards.map(function (c) { return [c, c.parentNode]; });
    var byName = pv.querySelector("[data-ft-byname]"), none = pv.querySelector('[data-ft-none="prompts"]');
    pv.querySelector("[data-pv]").classList.add("is-js");
    var pin = pv.querySelector('[data-ft-search="prompts"]');

    function match(c) {
      var a = c.getAttribute("data-ai") || "";
      return (!ai || ("|" + a + "|").indexOf("|" + ai + "|") >= 0)   // a chosen AI tool shows only the prompts marked for it
         && (!q || (c.getAttribute("data-q") || "").indexOf(q) >= 0);
    }
    function apply() {
      var filtering = !!(ai || q), total = 0;
      home.forEach(function (h) { h[1].appendChild(h[0]); });   // every card back in its topic first; the A–Z list is built again below (only the chosen topic)
      cards.forEach(function (c) { var ok = match(c); c.hidden = !ok; if (ok) total++; });
      // counts in the sidebar follow the AI tool and the search
      panels.forEach(function (p) {
        var id = p.getAttribute("data-pv-panel"), n = p.querySelectorAll(".ft-card:not([hidden])").length, em = pv.querySelector('[data-pv-n="' + id + '"]');
        if (em) { em.textContent = n || (p.querySelector(".ft-card") ? "0" : "Soon"); em.classList.toggle("is-soon", !n); }
        p.hidden = mode === "name" || (cur === "all" ? !n : id !== cur);
      });
      var all = pv.querySelector('[data-pv-n="all"]'); if (all) all.textContent = total;
      // results bar: where you are, how many prompts show, and a way to clear the AI tool / search
      var btn = pv.querySelector('[data-pv-go="' + cur + '"]'), crumb = pv.querySelector("[data-pv-crumb]");
      var grp = btn && btn.closest(".pv-group");
      if (crumb) crumb.textContent = (cur === "all" || !btn ? "All prompts" : (grp ? grp.querySelector(".pv-group__title").textContent + " › " : "") + btn.querySelector("span").textContent) + (ai ? " · " + ai : "") + (q ? " · “" + q + "”" : "");
      var cnt = pv.querySelector("[data-pv-count]");
      if (cnt) { var n = home.filter(function (h) { return !h[0].hidden && (cur === "all" || h[1].closest("[data-pv-panel]").getAttribute("data-pv-panel") === cur); }).length; cnt.textContent = n + (n === 1 ? " prompt" : " prompts"); }
      var clr = pv.querySelector("[data-pv-clear]"); if (clr) clr.hidden = !filtering;
      if (mode === "name") {
        home.filter(function (h) { return !h[0].hidden && (cur === "all" || h[1].closest("[data-pv-panel]").getAttribute("data-pv-panel") === cur); }).map(function (h) { return h[0]; })
          .sort(function (x, y) { return (x.getAttribute("data-name") || "").localeCompare(y.getAttribute("data-name") || ""); })
          .forEach(function (c) { byName.appendChild(c); });
      }
      byName.hidden = mode !== "name";
      requestAnimationFrame(function () {
        cards.forEach(function (c) {
          var pre = c.querySelector("[data-ft-text]"), more = c.querySelector("[data-pv-more]");
          if (!pre || !more || c.hidden || c.classList.contains("is-full")) return;
          more.hidden = pre.scrollHeight <= pre.clientHeight + 4;
        });
      });
      var shownNow = mode === "name" ? byName.children.length : panels.filter(function (p) { return !p.hidden; }).length;
      if (none) none.hidden = shownNow > 0 || !(filtering || mode === "name");
      if (cur === "all" && !filtering && mode !== "name" && !total && none) { none.hidden = false; none.textContent = "New prompts are coming soon."; }
      else if (none) none.textContent = "No prompts match. Try another AI tool or search word.";
    }
    function go(id, scroll) {
      cur = id;
      each(pv.querySelectorAll("[data-pv-go]"), function (b) { var on = b.getAttribute("data-pv-go") === id; b.classList.toggle("is-on", on); if (on) b.setAttribute("aria-current", "true"); else b.removeAttribute("aria-current"); });
      var btn = pv.querySelector('[data-pv-go="' + id + '"]');
      if (curLabel && btn) curLabel.textContent = id === "all" ? "All prompts" : btn.querySelector("span").textContent;
      side.classList.remove("is-open"); if (toggle) toggle.setAttribute("aria-expanded", "false");
      apply();
      if (scroll) { var m = pv.querySelector(".pv-main"); var top = m.getBoundingClientRect().top; if (top < 70 || top > window.innerHeight * 0.6) m.scrollIntoView({ behavior: "smooth", block: "start" }); }
    }
    pv.addEventListener("click", function (e) {
      var b = e.target.closest("[data-ft-ai]");
      if (b) {
        ai = b.getAttribute("data-ft-ai");
        each(pv.querySelectorAll("[data-ft-ai]"), function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
        return go("all");   // a new AI tool shows every matching prompt; a topic in the list narrows it down
      }
      var mo = e.target.closest("[data-pv-more]");
      if (mo) { var cd = mo.closest(".pv-card"), full = !cd.classList.contains("is-full"); cd.classList.toggle("is-full", full); mo.textContent = full ? "Show less" : "Show full prompt"; return; }
      if (e.target.closest("[data-pv-clear]")) {
        ai = ""; q = ""; if (pin) pin.value = "";
        each(pv.querySelectorAll("[data-ft-ai]"), function (x) { x.setAttribute("aria-pressed", x.getAttribute("data-ft-ai") === "" ? "true" : "false"); });
        return apply();
      }
      var t = e.target.closest("[data-pv-go]");
      if (t) return go(t.getAttribute("data-pv-go"), true);
      if (e.target.closest("[data-pv-toggle]")) {
        var open = !side.classList.contains("is-open");
        side.classList.toggle("is-open", open); toggle.setAttribute("aria-expanded", open ? "true" : "false");
        return;
      }
      var m = e.target.closest("[data-ft-sort]");
      if (m) {
        mode = m.getAttribute("data-ft-sort");
        each(pv.querySelectorAll("[data-ft-sort]"), function (x) { x.setAttribute("aria-pressed", x === m ? "true" : "false"); });
        apply();
      }
    });
    if (pin) pin.addEventListener("input", function () { q = pin.value.trim().toLowerCase(); if (q && cur !== "all") go("all"); else apply(); });
    // old links to a category (#ft-cat-…) open its first topic
    var hc = location.hash.indexOf("#ft-cat-") === 0 && document.getElementById(location.hash.slice(1));
    var first = hc && hc.querySelector("[data-pv-go]");
    if (first) go(first.getAttribute("data-pv-go")); else apply();
  }

  // ---------- Tools Valley ----------
  var tv = valleys.tools;
  if (tv) {
    var tin = tv.querySelector('[data-ft-search="tools"]'), tnone = tv.querySelector('[data-ft-none="tools"]');
    if (tin) tin.addEventListener("input", function () {
      var tq = tin.value.trim().toLowerCase(), n = 0;
      each(tv.querySelectorAll(".ft-card"), function (c) { var ok = !tq || (c.getAttribute("data-q") || "").indexOf(tq) >= 0; c.hidden = !ok; if (ok) n++; });
      if (tnone) tnone.hidden = n > 0 || !tq;
    });
  }

  // ---------- Wholesale Suppliers: one country at a time ----------
  var sv = valleys.suppliers, supPick = null;
  if (sv) {
    var sc = "", sq = "", sin = sv.querySelector('[data-ft-search="suppliers"]'), snone = sv.querySelector('[data-ft-none="suppliers"]');
    var tabs = sv.querySelectorAll("[data-sup-c]");
    sv.classList.add("is-js");
    var sapply = function () {
      var shown = 0;
      each(sv.querySelectorAll("[data-sup-panel]"), function (p) {
        var on = p.getAttribute("data-sup-panel") === sc; p.hidden = !on;
        if (on) each(p.querySelectorAll(".ft-card"), function (c) { var ok = !sq || (c.getAttribute("data-q") || "").indexOf(sq) >= 0; c.hidden = !ok; if (ok) shown++; });
      });
      if (snone) snone.hidden = !sq || shown > 0;
    };
    supPick = function (k) {
      if (!sv.querySelector('[data-sup-panel="' + k + '"]')) return;
      sc = k;
      each(tabs, function (t) { var on = t.getAttribute("data-sup-c") === k; t.setAttribute("aria-selected", on ? "true" : "false"); t.tabIndex = on ? 0 : -1; });
      sapply();
    };
    sv.addEventListener("click", function (e) {
      var t = e.target.closest("[data-sup-c]"); if (!t) return;
      supPick(t.getAttribute("data-sup-c"));
      history.replaceState(null, "", "#suppliers-" + sc);
    });
    sv.addEventListener("keydown", function (e) {   // arrow keys move between the country tabs
      var t = e.target.closest("[data-sup-c]"); if (!t || (e.key !== "ArrowRight" && e.key !== "ArrowLeft")) return;
      var list = Array.prototype.slice.call(tabs), i = list.indexOf(t) + (e.key === "ArrowRight" ? 1 : -1);
      var n = list[(i + list.length) % list.length]; n.focus(); n.click(); e.preventDefault();
    });
    if (sin) sin.addEventListener("input", function () { sq = sin.value.trim().toLowerCase(); sapply(); });
    supPick(tabs.length ? tabs[0].getAttribute("data-sup-c") : "");
  }

  fromHash(false);

  // ---------- copy a prompt ----------
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (res, rej) {
      var t = document.createElement("textarea"); t.value = text; t.setAttribute("readonly", ""); t.style.position = "fixed"; t.style.opacity = "0";
      document.body.appendChild(t); t.select();
      try { document.execCommand("copy") ? res() : rej(); } catch (x) { rej(x); }
      t.remove();
    });
  }
  // copy a supplier's website link
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-sup-copy]"); if (!b) return;
    var label = b.querySelector("span") || b, url = b.getAttribute("data-sup-copy");
    copyText(url).then(function () { label.textContent = "Copied ✓"; b.classList.add("is-done"); }, function () { window.prompt("Copy this link:", url); });
    clearTimeout(b._t); b._t = setTimeout(function () { label.textContent = "Copy link"; b.classList.remove("is-done"); }, 2000);
  });
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-ft-copy]"); if (!b) return;
    var pre = b.closest(".ft-card").querySelector("[data-ft-text]"), label = b.querySelector("span") || b;
    copyText(pre ? pre.textContent : "").then(function () {
      label.textContent = "Copied ✓"; b.classList.add("is-done");
    }, function () {
      label.textContent = "Select the text and copy it";   // very old browsers
      var r = document.createRange(); r.selectNodeContents(pre); var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
    });
    clearTimeout(b._t); b._t = setTimeout(function () { label.textContent = "Copy prompt"; b.classList.remove("is-done"); }, 2200);
  });
})();
