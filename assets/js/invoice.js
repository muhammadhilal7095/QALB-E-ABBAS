/* Invoice and quotation generators (/invoice-generator, /quotation-generator): live preview, totals, logo,
   PDF (the browser's "Save as PDF"). The quotation page sets data-inv-kind="quote" on the app.
   Everything stays in this browser (localStorage); nothing is sent to the server.
   Text from the form is only ever placed with textContent, never as HTML. */
(function () {
  var app = document.querySelector("[data-inv]");
  if (!app) return;
  var form = app.querySelector("[data-inv-form]"), paper = app.querySelector("[data-inv-paper]");
  var itemsBox = app.querySelector("[data-inv-items]"), saved = app.querySelector("[data-inv-saved]");
  var QUOTE = app.getAttribute("data-inv-kind") === "quote";
  var KEY = QUOTE ? "qa-quote" : "qa-invoice", NEXT = QUOTE ? "qa-quote-next" : "qa-invoice-next";
  var PREFIX = QUOTE ? "QUO-" : "INV-", DAYS = QUOTE ? 30 : 14;
  var FIELDS = ["fromName", "fromEmail", "fromPhone", "fromTax", "fromAddr", "toName", "toCompany", "toEmail", "toPhone", "toAddr",
    "number", "issued", "due", "currency", "ref", "discount", "discountType", "shipping", "paid", "payment", "notes"];
  var state = null;

  function today(add) { var d = new Date(); d.setDate(d.getDate() + (add || 0)); return d.toISOString().slice(0, 10); }
  function nextNumber(key, prefix) { var n = 1; try { n = parseInt(localStorage.getItem(key || NEXT), 10) || 1; } catch (e) { /* private mode */ } return (prefix || PREFIX) + String(n).padStart(4, "0"); }
  function blank() {
    return { number: nextNumber(), issued: today(0), due: today(DAYS), currency: "GBP", discountType: "pct", colour: "#1F55E0", logo: "",
      items: [{ d: "", q: 1, p: "", t: "" }] };
  }
  function load() {
    try { var s = JSON.parse(localStorage.getItem(KEY) || "null"); if (s && Array.isArray(s.items)) return s; } catch (e) { /* bad data */ }
    return blank();
  }
  var tSave = 0;
  function save() {
    clearTimeout(tSave);
    tSave = setTimeout(function () {
      try { localStorage.setItem(KEY, JSON.stringify(state)); saved.textContent = "Saved in this browser only. Nothing is sent to us."; }
      catch (e) { saved.textContent = "Couldn't save in this browser (the logo may be too big)."; }
    }, 300);
  }

  // ---------- numbers ----------
  function num(v) { var n = parseFloat(String(v == null ? "" : v).replace(",", ".")); return isFinite(n) ? n : 0; }
  function money(n) {
    try { return new Intl.NumberFormat(undefined, { style: "currency", currency: state.currency || "GBP", currencyDisplay: "narrowSymbol" }).format(n); }
    catch (e) { return (state.currency || "") + " " + n.toFixed(2); }
  }
  function fmtDate(v) {
    if (!v) return "";
    var d = new Date(v + "T00:00:00"); if (isNaN(d)) return v;
    return d.toLocaleDateString(undefined, { day: "numeric", month: "long", year: "numeric" });
  }
  function totals() {
    var sub = 0, lines = state.items.map(function (it) { var a = num(it.q) * num(it.p); sub += a; return a; });
    var disc = state.discountType === "amt" ? Math.min(num(state.discount), sub) : sub * Math.min(num(state.discount), 100) / 100;
    var ratio = sub > 0 ? (sub - disc) / sub : 1, tax = 0;
    state.items.forEach(function (it, i) { tax += lines[i] * ratio * num(it.t) / 100; });
    var ship = num(state.shipping), total = sub - disc + tax + ship, paid = num(state.paid);
    return { lines: lines, sub: sub, disc: disc, tax: tax, ship: ship, total: total, paid: paid, balance: total - paid };
  }

  // ---------- items editor ----------
  function itemRow(it, i) {
    var row = document.createElement("div"); row.className = "inv-item"; row.setAttribute("data-i", i);
    row.innerHTML =
      '<label class="inv-item__d"><span>Description</span><input data-k="d" placeholder="Service or product"></label>' +
      '<label class="inv-item__q"><span>Qty</span><input data-k="q" type="number" min="0" step="any" inputmode="decimal"></label>' +
      '<label class="inv-item__p"><span>Unit price</span><input data-k="p" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0.00"></label>' +
      '<label class="inv-item__t"><span>Tax %</span><input data-k="t" type="number" min="0" max="100" step="0.01" inputmode="decimal" placeholder="0"></label>' +
      '<p class="inv-item__amt"><span>Amount</span><b data-amt></b></p>' +
      '<button type="button" class="inv-item__del" data-del aria-label="Remove this item" title="Remove item">' +
      '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg></button>';
    ["d", "q", "p", "t"].forEach(function (k) { row.querySelector('[data-k="' + k + '"]').value = it[k] == null ? "" : it[k]; });
    return row;
  }
  function drawItems() {
    itemsBox.textContent = "";
    state.items.forEach(function (it, i) { itemsBox.appendChild(itemRow(it, i)); });
    itemsBox.classList.toggle("is-single", state.items.length < 2);
  }
  itemsBox.addEventListener("input", function (e) {
    var inp = e.target.closest("[data-k]"); if (!inp) return;
    var i = +inp.closest("[data-i]").getAttribute("data-i");
    state.items[i][inp.getAttribute("data-k")] = inp.value;
    render(); save();
  });
  itemsBox.addEventListener("click", function (e) {
    var b = e.target.closest("[data-del]"); if (!b) return;
    var i = +b.closest("[data-i]").getAttribute("data-i");
    state.items.splice(i, 1); if (!state.items.length) state.items.push({ d: "", q: 1, p: "", t: "" });
    drawItems(); render(); save();
  });
  app.querySelector("[data-inv-add]").addEventListener("click", function () {
    var last = state.items[state.items.length - 1] || {};
    state.items.push({ d: "", q: 1, p: "", t: last.t || "" });
    drawItems(); render(); save();
    var rows = itemsBox.querySelectorAll(".inv-item"); rows[rows.length - 1].querySelector("input").focus();
  });

  // ---------- form fields ----------
  function fill() {
    FIELDS.forEach(function (k) { var el = form.elements[k]; if (el) el.value = state[k] == null ? "" : state[k]; });
    drawItems(); drawLogo(); drawColour();
  }
  form.addEventListener("input", function (e) {
    var k = e.target.name; if (!k || FIELDS.indexOf(k) < 0) return;
    state[k] = e.target.value; render(); save();
  });
  form.addEventListener("change", function (e) { var k = e.target.name; if (k && FIELDS.indexOf(k) >= 0) { state[k] = e.target.value; render(); save(); } });

  // colour
  var colours = app.querySelector("[data-inv-colours]");
  function drawColour() {
    paper.style.setProperty("--ic", state.colour || "#1F55E0");
    Array.prototype.forEach.call(colours.querySelectorAll("[data-c]"), function (b) { b.setAttribute("aria-checked", b.getAttribute("data-c") === state.colour ? "true" : "false"); });
  }
  colours.addEventListener("click", function (e) { var b = e.target.closest("[data-c]"); if (!b) return; state.colour = b.getAttribute("data-c"); drawColour(); save(); });

  // logo
  var logoIn = app.querySelector("[data-inv-logo]"), logoBox = app.querySelector("[data-inv-logo-box]"), logoDel = app.querySelector("[data-inv-logo-remove]");
  function drawLogo() {
    var img = paper.querySelector('[data-p="logo"]');
    logoBox.textContent = "";
    if (state.logo) {
      var i = document.createElement("img"); i.src = state.logo; i.alt = ""; logoBox.appendChild(i);
      img.src = state.logo; img.hidden = false; logoDel.hidden = false;
    } else {
      var s = document.createElement("span"); s.innerHTML = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>'; s.appendChild(document.createTextNode("Logo")); logoBox.appendChild(s);
      img.removeAttribute("src"); img.hidden = true; logoDel.hidden = true;
    }
  }
  logoIn.addEventListener("change", function () {
    var f = logoIn.files && logoIn.files[0]; logoIn.value = "";
    if (!f) return;
    if (!/^image\/(png|jpeg|webp|svg\+xml)$/.test(f.type)) { saved.textContent = "Please choose a PNG, JPG, WebP or SVG image."; return; }
    if (f.size > 500 * 1024) { saved.textContent = "That logo is over 500 KB. Please use a smaller file."; return; }
    var r = new FileReader();
    r.onload = function () { if (/^data:image\/(png|jpeg|webp|svg\+xml);base64,/.test(r.result)) { state.logo = r.result; drawLogo(); save(); } };
    r.readAsDataURL(f);
  });
  app.querySelector("[data-inv-logo-pick]").addEventListener("click", function () { logoIn.click(); });
  logoDel.addEventListener("click", function () { state.logo = ""; drawLogo(); save(); });

  // ---------- preview ----------
  function put(k, text) { var el = paper.querySelector('[data-p="' + k + '"]'); if (el) el.textContent = text || ""; }
  function wrap(k, on) { var el = paper.querySelector('[data-p-wrap="' + k + '"]'); if (el) el.hidden = !on; }
  function join(parts) { return parts.filter(function (x) { return x && String(x).trim(); }).join("  ·  "); }
  function render() {
    var t = totals();
    put("fromName", state.fromName || "Your business name");
    put("fromAddr", state.fromAddr); put("fromContact", join([state.fromEmail, state.fromPhone]));
    put("fromTax", state.fromTax ? "VAT / Tax no. " + state.fromTax : "");
    put("number", state.number);
    put("toName", state.toName || "Client name"); put("toCompany", state.toCompany); put("toAddr", state.toAddr);
    put("toContact", join([state.toEmail, state.toPhone]));
    put("issued", fmtDate(state.issued)); put("due", fmtDate(state.due));
    put("ref", state.ref); wrap("ref", !!(state.ref || "").trim());
    var body = paper.querySelector('[data-p="rows"]'); body.textContent = "";
    state.items.forEach(function (it, i) {
      var tr = document.createElement("tr");
      [it.d || "—", String(num(it.q)), money(num(it.p)), num(it.t) ? num(it.t) + "%" : "—", money(t.lines[i])].forEach(function (v, c) {
        var td = document.createElement("td"); td.textContent = v; if (c) td.className = "num"; tr.appendChild(td);
      });
      body.appendChild(tr);
      var amt = itemsBox.querySelector('[data-i="' + i + '"] [data-amt]'); if (amt) amt.textContent = money(t.lines[i]);
    });
    put("subtotal", money(t.sub));
    put("discountLabel", state.discountType === "pct" && num(state.discount) ? "Discount (" + num(state.discount) + "%)" : "Discount");
    put("discount", "−" + money(t.disc)); wrap("discount", t.disc > 0);
    put("tax", money(t.tax)); wrap("tax", t.tax > 0);
    put("shipping", money(t.ship)); wrap("shipping", t.ship > 0);
    put("total", money(t.total));
    put("paid", "−" + money(t.paid)); wrap("paid", t.paid > 0); wrap("paid2", t.paid > 0);
    put("balance", money(t.balance)); put("balance2", money(t.balance));
    put("payment", state.payment); wrap("payment", !!(state.payment || "").trim());
    put("notes", state.notes); wrap("notes", !!(state.notes || "").trim());
    // summary in the form and in the action bar
    sput("sub", money(t.sub)); sput("disc", "−" + money(t.disc)); swrap("disc", t.disc > 0);
    sput("tax", money(t.tax)); swrap("tax", t.tax > 0); sput("ship", money(t.ship)); swrap("ship", t.ship > 0);
    sput("total", money(t.total)); sput("paid", "−" + money(t.paid)); swrap("paid", t.paid > 0); sput("bal", money(t.balance));
    sumNo.textContent = state.number || (QUOTE ? "Quotation" : "Invoice"); sumBal.textContent = money(t.balance);
    fit();
  }
  var sumNo = app.querySelector("[data-inv-sum-no]"), sumBal = app.querySelector("[data-inv-sum-bal]");
  function sput(k, text) { var el = app.querySelector('[data-s="' + k + '"]'); if (el) el.textContent = text; }
  function swrap(k, on) { var el = app.querySelector('[data-s-wrap="' + k + '"]'); if (el) el.hidden = !on; }

  // ---------- A4 preview: the paper is laid out at true A4 size (794 px) and scaled to fit ----------
  var stage = app.querySelector("[data-inv-stage]"), A4 = 794;
  function fit() {
    if (!stage.clientWidth) return;
    var k = Math.min(1, stage.clientWidth / A4);
    paper.style.transform = "scale(" + k + ")";
    stage.style.height = Math.ceil(paper.offsetHeight * k) + "px";
  }
  if (window.ResizeObserver) { var ro = new ResizeObserver(fit); ro.observe(stage); ro.observe(paper); }
  window.addEventListener("resize", fit);

  // ---------- Edit / Preview tabs (phones and tablets) ----------
  Array.prototype.forEach.call(app.querySelectorAll("[data-inv-view]"), function (b) {
    b.addEventListener("click", function () {
      var v = b.getAttribute("data-inv-view");
      app.setAttribute("data-view", v);
      Array.prototype.forEach.call(app.querySelectorAll("[data-inv-view]"), function (x) { x.setAttribute("aria-selected", x === b ? "true" : "false"); });
      fit();
      var top = app.getBoundingClientRect().top;
      if (top < 0) window.scrollBy({ top: top - 90, behavior: "smooth" });
    });
  });

  // ---------- actions ----------
  function pdf() {
    // The browser's print window: choose "Save as PDF". The file name comes from the page title.
    var old = document.title;
    document.title = (state.number || (QUOTE ? "Quotation" : "Invoice")) + (state.toName ? " - " + state.toName : "");
    document.body.classList.add("inv-printing"); paper.style.transform = "";
    window.print();
    setTimeout(function () { document.title = old; document.body.classList.remove("inv-printing"); fit(); }, 1000);
  }
  app.querySelector("[data-inv-pdf]").addEventListener("click", pdf);
  app.querySelector("[data-inv-print]").addEventListener("click", pdf);
  app.querySelector("[data-inv-new]").addEventListener("click", function () {
    if (!window.confirm("Start a new " + (QUOTE ? "quotation" : "invoice") + "? Your business details, logo, colour and currency are kept; the client, items and notes are cleared.")) return;
    var m = /(\d+)\s*$/.exec(state.number || ""), n = m ? parseInt(m[1], 10) + 1 : 2;
    try { localStorage.setItem(NEXT, String(n)); } catch (e) { /* private mode */ }
    var keep = { fromName: state.fromName, fromEmail: state.fromEmail, fromPhone: state.fromPhone, fromTax: state.fromTax, fromAddr: state.fromAddr,
      currency: state.currency, colour: state.colour, logo: state.logo, payment: state.payment };
    state = blank(); for (var k in keep) state[k] = keep[k];
    fill(); render(); save();
  });

  // Quotation → invoice: copies this quotation into the invoice generator (as a new invoice) and opens it.
  var conv = app.querySelector("[data-inv-convert]");
  if (conv) conv.addEventListener("click", function () {
    if (!window.confirm("Turn this quotation into an invoice? It opens in the Invoice Generator and replaces the invoice you were working on there.")) return;
    var inv = JSON.parse(JSON.stringify(state));
    inv.number = nextNumber("qa-invoice-next", "INV-"); inv.issued = today(0); inv.due = today(14); inv.paid = "";
    inv.ref = (state.ref || "").trim() ? state.ref : "Quotation " + (state.number || "");
    inv.notes = "";
    try { localStorage.setItem("qa-invoice", JSON.stringify(inv)); }
    catch (e) { saved.textContent = "Couldn't copy it (the browser storage is full)."; return; }
    window.location.href = "/invoice-generator";
  });

  // Ctrl/Cmd+P from the browser menu prints only the invoice too
  window.addEventListener("beforeprint", function () { document.body.classList.add("inv-printing"); paper.style.transform = ""; });
  window.addEventListener("afterprint", function () { document.body.classList.remove("inv-printing"); fit(); });

  state = load();
  fill(); render();
})();
