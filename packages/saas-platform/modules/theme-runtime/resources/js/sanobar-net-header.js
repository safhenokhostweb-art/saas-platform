(function () {
  "use strict";
  document.addEventListener("click", function (ev) {
    var trigger = ev.target.closest ? ev.target.closest(".sn-mega-trigger") : null;
    var item = trigger ? trigger.closest(".sn-nav-item") : null;
    if (trigger && item) {
      ev.preventDefault();
      var open = !item.classList.contains("is-open");
      document.querySelectorAll(".sn-nav-item.is-open").forEach(function (el) { el.classList.remove("is-open"); });
      item.classList.toggle("is-open", open);
      trigger.setAttribute("aria-expanded", String(open));
      return;
    }
    if (!ev.target.closest || !ev.target.closest(".sn-nav-item")) {
      document.querySelectorAll(".sn-nav-item.is-open").forEach(function (el) { el.classList.remove("is-open"); });
    }
  });
  window.addEventListener("scroll", function () {
    document.querySelectorAll(".sn-site-header").forEach(function (h) {
      h.classList.toggle("is-scrolled", window.scrollY > 8);
    });
  }, { passive: true });
})();