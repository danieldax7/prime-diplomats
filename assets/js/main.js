/* ==========================================================================
   PRIME DIPLOMATS - main.js
   Vanilla JS. The page is fully readable and usable without this file:
   nothing is hidden by default and there is no page loader.
   ========================================================================== */
(function () {
  "use strict";

  var WHATSAPP_NUMBER = "255723277699";

  /* Upcoming trainings: edit this list to add trainings. Falls back to the
     static card already in index.html if this list is empty. */
  var TRAININGS = [
    {
      title: "Professional Protocol, Etiquette and Event Excellence in the Digital Age",
      dates: "09-11 Dec 2026",
      venue: "JKCC Dodoma",
      fee: "TZS 500,000",
      description: "Executive protocol, etiquette and leadership mastery. Includes sessions, meals, materials and certificate."
    }
  ];

  function $(selector, scope) { return (scope || document).querySelector(selector); }
  function $all(selector, scope) { return Array.prototype.slice.call((scope || document).querySelectorAll(selector)); }

  /* ---------- Sticky header shadow ---------- */
  var header = $("#siteHeader");
  function onScroll() {
    if (header) { header.classList.toggle("is-scrolled", window.scrollY > 8); }
  }
  window.addEventListener("scroll", onScroll, { passive: true });
  onScroll();

  /* ---------- Mobile navigation ---------- */
  var navToggle = $("#navToggle");
  var mainNav = $("#mainNav");

  function setNav(open) {
    if (!navToggle || !mainNav) { return; }
    mainNav.classList.toggle("is-open", open);
    navToggle.classList.toggle("is-open", open);
    navToggle.setAttribute("aria-expanded", open ? "true" : "false");
    navToggle.setAttribute("aria-label", open ? "Close menu" : "Open menu");
  }

  if (navToggle && mainNav) {
    navToggle.addEventListener("click", function () {
      setNav(!mainNav.classList.contains("is-open"));
    });
    $all("a", mainNav).forEach(function (link) {
      link.addEventListener("click", function () { setNav(false); });
    });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { setNav(false); }
    });
    window.addEventListener("resize", function () {
      if (window.innerWidth > 1024) { setNav(false); }
    });
  }

  /* ---------- Active navigation indicator ---------- */
  var navLinks = $all(".nav-link");
  var sectionMap = [];
  navLinks.forEach(function (link) {
    var id = (link.getAttribute("href") || "").replace("#", "");
    var section = id ? document.getElementById(id) : null;
    if (section) { sectionMap.push({ link: link, section: section }); }
  });

  function updateActiveLink() {
    if (!sectionMap.length) { return; }
    var offset = (header ? header.offsetHeight : 80) + 60;
    var current = sectionMap[0];
    sectionMap.forEach(function (item) {
      if (item.section.getBoundingClientRect().top - offset <= 0) { current = item; }
    });
    sectionMap.forEach(function (item) {
      item.link.classList.toggle("is-active", item === current);
    });
  }
  window.addEventListener("scroll", updateActiveLink, { passive: true });
  updateActiveLink();

  
  /* ---------- Smooth, sequential Hero slideshow ---------- */
  var slides = $all(".hero__slide");

  if (slides.length > 1) {
    var slideIndex = 0;
    var slideTimer = null;
    var reduceMotion = window.matchMedia &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    function showNextSlide() {
      var nextIndex = (slideIndex + 1) % slides.length;
      var nextSlide = slides[nextIndex];
      var imagePath = nextSlide.getAttribute("data-src");

      function activateSlide() {
        nextSlide.classList.add("is-active");
        slides[slideIndex].classList.remove("is-active");
        slideIndex = nextIndex;

        nextSlide.removeAttribute("data-src");

        if (!reduceMotion) {
          slideTimer = window.setTimeout(showNextSlide, 6000);
        }
      }

      if (!imagePath) {
        activateSlide();
        return;
      }

      var imageLoader = new Image();

      imageLoader.onload = function () {
        var ready = imageLoader.decode
          ? imageLoader.decode().catch(function () {})
          : Promise.resolve();

        ready.then(function () {
          nextSlide.src = imagePath;
          activateSlide();
        });
      };

      imageLoader.onerror = function () {
        nextSlide.removeAttribute("data-src");
        nextSlide.src = slides[slideIndex].src;

        if (!reduceMotion) {
          slideTimer = window.setTimeout(showNextSlide, 6000);
        }
      };

      imageLoader.src = imagePath;
    }

    if (!reduceMotion) {
      slideTimer = window.setTimeout(showNextSlide, 6000);
    }
  }


  /* ---------- Image fallback (e.g. a photo file not yet copied) ---------- */
  $all(".gallery__image, .about__image, .featured__image").forEach(function (img) {
    img.addEventListener("error", function () {
      if (img.getAttribute("data-fallback-used")) { return; }
      img.setAttribute("data-fallback-used", "1");
      img.src = "assets/images/photo1.jpg";
    });
  });

  /* ---------- Upcoming trainings ---------- */
  var upcomingList = $("#upcomingList");
  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) { node.className = className; }
    if (text) { node.textContent = text; }
    return node;
  }

  if (upcomingList && TRAININGS.length) {
    upcomingList.textContent = "";
    TRAININGS.forEach(function (t) {
      var item = el("article", "upcoming__item");
      item.appendChild(el("h3", "upcoming__title", t.title));
      item.appendChild(el("p", "upcoming__meta", t.dates + " | " + t.venue + " | " + t.fee));
      item.appendChild(el("p", "upcoming__text", t.description));
      var btn = el("a", "btn btn--pill", "Register Now");
      btn.href = "#registerModal";
      btn.setAttribute("data-open-register", "");
      item.appendChild(btn);
      upcomingList.appendChild(item);
    });
  }

  /* ---------- Registration modal ---------- */
  var modal = $("#registerModal");
  var form = $("#registerForm");
  var success = $("#registerSuccess");
  var lastFocus = null;

  function openModal() {
    if (!modal) { return; }
    lastFocus = document.activeElement;
    modal.classList.add("is-open");
    document.body.classList.add("no-scroll");
    var first = $("#fullName");
    if (first) { window.setTimeout(function () { first.focus(); }, 50); }
  }

  function closeModal() {
    if (!modal) { return; }
    modal.classList.remove("is-open");
    document.body.classList.remove("no-scroll");
    if (window.location.hash === "#registerModal" && window.history && window.history.replaceState) {
      window.history.replaceState(null, "", window.location.pathname + window.location.search);
    }
    if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
  }

  document.addEventListener("click", function (e) {
    var opener = e.target.closest ? e.target.closest("[data-open-register]") : null;
    if (opener) {
      e.preventDefault();
      setNav(false);
      openModal();
      return;
    }
    var closer = e.target.closest ? e.target.closest("[data-close-register]") : null;
    if (closer) {
      e.preventDefault();
      closeModal();
    }
  });

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && modal && modal.classList.contains("is-open")) { closeModal(); }
  });

  /* If the page is opened with #registerModal in the URL, open the modal. */
  if (window.location.hash === "#registerModal") { openModal(); }

  /* ---------- Registration form ---------- */
  var letterType = $("#letterType");
  var recipientFields = $("#recipientFields");
  var recipientError = $("#recipientError");
  var recipientInputs = recipientFields ? $all("input, select", recipientFields) : [];

  function needsRecipient() {
    if (!letterType) { return false; }
    return letterType.value.indexOf("OPTION 2") === 0 || letterType.value.indexOf("OPTION 3") === 0;
  }

  function syncRecipient() {
    if (!recipientFields) { return; }
    var show = needsRecipient();
    recipientFields.hidden = !show;
    recipientInputs.forEach(function (input) { input.required = show; });
    if (recipientError) { recipientError.hidden = true; }
  }

  if (letterType) {
    letterType.addEventListener("change", syncRecipient);
    syncRecipient();
  }

  function fieldValue(id) {
    var node = document.getElementById(id);
    return node ? node.value.trim() : "";
  }

  if (form) {
    form.addEventListener("submit", function (e) {
      e.preventDefault();

      if (!form.checkValidity()) {
        if (needsRecipient() && recipientError) {
          var missing = recipientInputs.some(function (input) { return !input.value.trim(); });
          recipientError.hidden = !missing;
        }
        form.reportValidity();
        return;
      }

      var lines = [
        "Hello Prime Diplomats, I would like to register for the training (9-11 December 2026, JKCC Dodoma).",
        "",
        "Full name: " + fieldValue("fullName"),
        "Phone / WhatsApp: " + fieldValue("phone"),
        "Email: " + fieldValue("email"),
        "Region: " + fieldValue("region"),
        "Organization: " + fieldValue("organization"),
        "Job title: " + fieldValue("jobTitle"),
        "Letter type: " + fieldValue("letterType")
      ];

      if (needsRecipient()) {
        lines.push(
          "Recipient: " + fieldValue("recipientName"),
          "Ministry / Institution: " + fieldValue("recipientInstitution"),
          "P.O. Box: " + fieldValue("recipientPoBox"),
          "Recipient region: " + fieldValue("recipientRegion")
        );
      }
      lines.push("Heard about us via: " + fieldValue("heardFrom"));

      var link = $("#whatsappSend");
      if (link) {
        link.href = "https://wa.me/" + WHATSAPP_NUMBER + "?text=" + encodeURIComponent(lines.join("\n"));
      }
      form.hidden = true;
      if (success) { success.hidden = false; }
    });
  }

  var another = $("#registerAnother");
  if (another && form) {
    another.addEventListener("click", function () {
      form.reset();
      syncRecipient();
      form.hidden = false;
      if (success) { success.hidden = true; }
      var first = $("#fullName");
      if (first) { first.focus(); }
    });
  }

    if (another && form) {
    another.addEventListener("click", function () {
      form.reset();
      syncRecipient();
      form.hidden = false;
      if (success) { success.hidden = true; }
      var first = $("#fullName");
      if (first) { first.focus(); }
    });
  }


  /* ---------- Global scroll reveal animations ---------- */
  var revealSections = $all(
    "section:not(.hero):not(#hero) .container > *"
  );

  var reduceRevealMotion = window.matchMedia &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  revealSections.forEach(function (element, index) {
    element.classList.add("scroll-reveal");

    var customDelay = element.getAttribute("data-reveal-delay");
    var delay = customDelay !== null
      ? parseInt(customDelay, 10)
      : (index * 120);

    element.style.setProperty(
      "--reveal-delay",
      (Number.isFinite(delay) ? delay : 0) + "ms"
    );
  });

  if ("IntersectionObserver" in window && !reduceRevealMotion) {
    var revealObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          revealObserver.unobserve(entry.target);
        }
      });
    }, {
      threshold: 0.12,
      rootMargin: "0px 0px -45px 0px"
    });

    revealSections.forEach(function (element) {
      revealObserver.observe(element);
    });

    document.documentElement.classList.add("reveal-ready");
  } else {
    revealSections.forEach(function (element) {
      element.classList.add("is-visible");
    });
  }

  /* Premium Back To Top */
var backToTop = document.getElementById("backToTop");

if (backToTop) {
    window.addEventListener("scroll", function () {
        backToTop.classList.toggle("is-visible", window.scrollY > 400);
    }, { passive: true });

    backToTop.addEventListener("click", function () {
        window.scrollTo({
            top: 0,
            behavior: "smooth"
        });
    });
}

})();

