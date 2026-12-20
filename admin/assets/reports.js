/* ==========================================================================
   PRIME DIPLOMATS — REPORTS INTERACTIONS
   Loaded ONLY on /admin/reports/* pages.
   Three behaviors, all degradation-safe:
     1. Count-up animation for stat numbers
     2. Reveal-on-scroll for sections
     3. Smooth card hover (class-based, no 3D tilt)
   ========================================================================== */

(function () {
    'use strict';

    var reducedMotion = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ------------------------------------------------------------------
       1. COUNT-UP
       Elements with [data-rp-count] animate from 0 to target once
       they enter the viewport. Falls back to static value.
       ------------------------------------------------------------------ */
    function initCountUp() {
        var values = document.querySelectorAll('.reports-page [data-rp-count]');
        if (!values.length) return;

        if (reducedMotion || !('IntersectionObserver' in window)) {
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                observer.unobserve(entry.target);
                animate(entry.target);
            });
        }, { threshold: 0.35 });

        values.forEach(function (el) { observer.observe(el); });

        function animate(el) {
            var target = parseFloat(el.getAttribute('data-rp-count'));
            if (isNaN(target)) return;

            var duration = 700;
            var start = performance.now();

            function tick(now) {
                var t = Math.min(1, (now - start) / duration);
                var eased = 1 - Math.pow(1 - t, 3);
                el.textContent = formatNumber(target * eased);
                if (t < 1) requestAnimationFrame(tick);
                else el.textContent = formatNumber(target);
            }

            requestAnimationFrame(tick);
        }

        function formatNumber(n) {
            return Math.round(n).toLocaleString('en-US');
        }
    }

    /* ------------------------------------------------------------------
       2. REVEAL-ON-SCROLL
       Elements with [data-rp-reveal] get .is-visible when in view.
       ------------------------------------------------------------------ */
    function initReveal() {
        if (reducedMotion || !('IntersectionObserver' in window)) {
            document.querySelectorAll('.reports-page [data-rp-reveal]')
                .forEach(function (el) { el.classList.add('is-visible'); });
            return;
        }

        var targets = document.querySelectorAll('.reports-page [data-rp-reveal]');
        if (!targets.length) return;

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

        targets.forEach(function (el) { observer.observe(el); });
    }

    /* ------------------------------------------------------------------
       Init
       ------------------------------------------------------------------ */
    function init() {
        if (!document.querySelector('.reports-page')) return;
        initCountUp();
        initReveal();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();