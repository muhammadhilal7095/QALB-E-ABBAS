/* Team page: filter team members by department (buttons with data-filter, cards with data-group). */
(function () {
  "use strict";
  var grid = document.querySelector("[data-team-grid]");
  if (!grid) return;
  var buttons = document.querySelectorAll(".tm-filter__btn");
  var empty = document.querySelector("[data-team-empty]");
  // Show how many people are in each department on its filter button.
  buttons.forEach(function (b) {
    var f = b.getAttribute("data-filter");
    var n = f === "all" ? grid.querySelectorAll(".tm3").length : grid.querySelectorAll('.tm3[data-group="' + f + '"]').length;
    var c = document.createElement("span"); c.className = "tm-filter__n"; c.textContent = n; c.setAttribute("aria-hidden", "true");
    b.appendChild(c);
  });
  buttons.forEach(function (b) {
    b.addEventListener("click", function () {
      var f = b.getAttribute("data-filter"), shown = 0;
      buttons.forEach(function (x) { x.setAttribute("aria-pressed", String(x === b)); });
      grid.querySelectorAll(".tm3").forEach(function (c) {
        var on = f === "all" || c.getAttribute("data-group") === f;
        c.hidden = !on; if (on) shown++;
      });
      if (empty) empty.hidden = shown > 0;
    });
  });
})();
