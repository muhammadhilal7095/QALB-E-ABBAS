/* Free tools page (/free-tools): show all / prompts / tools, search, and copy a prompt with one click.
   The cards themselves come from the server (api/page.php + api/_freetools.php). */
(function () {
  var bar = document.querySelector("[data-ft-bar]");
  if (!bar) return;
  var kind = "all", q = "";
  var cards = Array.prototype.slice.call(document.querySelectorAll(".ft-card"));
  var groups = Array.prototype.slice.call(document.querySelectorAll("[data-ft-group]"));
  var none = document.querySelector("[data-ft-none]");

  function apply() {
    var shown = 0;
    cards.forEach(function (c) {
      var ok = (kind === "all" || c.getAttribute("data-kind") === kind) && (!q || (c.getAttribute("data-q") || "").indexOf(q) >= 0);
      c.hidden = !ok; if (ok) shown++;
    });
    Array.prototype.forEach.call(document.querySelectorAll(".ft-cat"), function (c) { c.hidden = !c.querySelector(".ft-card:not([hidden])"); });
    groups.forEach(function (g) {
      var k = g.getAttribute("data-ft-group");
      var any = g.querySelector(".ft-card:not([hidden])");
      g.hidden = (kind !== "all" && kind !== k) || (!!q && !any);
    });
    if (none) none.hidden = shown > 0 || !q;
  }

  bar.addEventListener("click", function (e) {
    var b = e.target.closest("[data-ft-kind]"); if (!b) return;
    kind = b.getAttribute("data-ft-kind");
    Array.prototype.forEach.call(bar.querySelectorAll("[data-ft-kind]"), function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
    apply();
  });
  // Prompts by category (as the page is built) or by name, A–Z.
  var byCat = document.querySelector("[data-ft-bycat]"), byName = document.querySelector("[data-ft-byname]"), cats = document.querySelector("[data-ft-cats]");
  var promptCards = cards.filter(function (c) { return c.getAttribute("data-kind") === "prompt"; });
  var home = promptCards.map(function (c) { return [c, c.parentNode]; });
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-ft-sort]"); if (!b || !byCat || !byName) return;
    var mode = b.getAttribute("data-ft-sort");
    Array.prototype.forEach.call(document.querySelectorAll("[data-ft-sort]"), function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
    if (mode === "name") {
      promptCards.slice().sort(function (x, y) { return (x.getAttribute("data-name") || "").localeCompare(y.getAttribute("data-name") || ""); })
        .forEach(function (c) { byName.appendChild(c); });
    } else {
      home.forEach(function (h) { h[1].appendChild(h[0]); });
    }
    byName.hidden = mode !== "name"; byCat.hidden = mode === "name"; if (cats) cats.hidden = mode === "name";
  });
  var input = bar.querySelector("[data-ft-search]");
  if (input) input.addEventListener("input", function () { q = input.value.trim().toLowerCase(); apply(); });
  // open a section straight from a link: /free-tools#prompts or #tools
  if (location.hash === "#prompts" || location.hash === "#tools") {
    var want = bar.querySelector('[data-ft-kind="' + (location.hash === "#prompts" ? "prompt" : "tool") + '"]');
    if (want) want.click();
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (res, rej) {
      var t = document.createElement("textarea"); t.value = text; t.setAttribute("readonly", ""); t.style.position = "fixed"; t.style.opacity = "0";
      document.body.appendChild(t); t.select();
      try { document.execCommand("copy") ? res() : rej(); } catch (x) { rej(x); }
      t.remove();
    });
  }
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-ft-copy]"); if (!b) return;
    var pre = b.closest(".ft-card").querySelector("[data-ft-text]");
    copyText(pre ? pre.textContent : "").then(function () {
      b.textContent = "Copied ✓"; b.classList.add("is-done");
    }, function () {
      b.textContent = "Select the text and copy it";   // very old browsers
      var r = document.createRange(); r.selectNodeContents(pre); var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
    });
    clearTimeout(b._t); b._t = setTimeout(function () { b.textContent = "Copy prompt"; b.classList.remove("is-done"); }, 2200);
  });
})();
