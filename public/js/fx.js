/* Motion helpers. No dependencies. Everything here is skipped for people who ask for reduced motion. */
(function () {
  var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.documentElement.classList.toggle('fx', !calm);

  document.addEventListener('alpine:init', function () {
    // x-reveal: fades an element in the first time it scrolls into view. x-reveal="2" staggers it by 2 steps.
    window.Alpine.directive('reveal', function (el, d, u) {
      if (calm || !('IntersectionObserver' in window)) return;
      var step = 0;
      try { step = d.expression ? parseInt(u.evaluate(d.expression), 10) || 0 : 0; } catch (e) {}
      el.classList.add('reveal');
      if (step > 0) el.style.transitionDelay = Math.min(step, 8) * 70 + 'ms';
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
          if (e.isIntersecting) { el.classList.add('reveal--in'); io.disconnect(); }
        });
      }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
      io.observe(el);
    });
  });

  // Hero plates drift a little with the pointer.
  if (calm || !window.matchMedia('(pointer: fine)').matches) return;
  var raf = 0, tx = 0, ty = 0;
  document.addEventListener('pointermove', function (ev) {
    var hero = document.querySelector('.hero2');
    if (!hero) return;
    var r = hero.getBoundingClientRect();
    if (r.bottom < 0 || r.top > innerHeight) return;
    tx = ((ev.clientX - r.left) / r.width - 0.5) * 2;
    ty = ((ev.clientY - r.top) / r.height - 0.5) * 2;
    if (!raf) raf = requestAnimationFrame(function () {
      raf = 0;
      hero.style.setProperty('--mx', tx.toFixed(3));
      hero.style.setProperty('--my', ty.toFixed(3));
    });
  }, { passive: true });
})();
