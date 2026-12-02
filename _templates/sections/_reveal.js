/* section modifier: reveal — fade/rise each .ps-reveal band as it scrolls in.
   Arms itself only once GSAP and ScrollTrigger are both present, so a missing
   or blocked script leaves every band visible instead of blank. Honours
   prefers-reduced-motion by doing nothing at all. */
(function () {
  if (window.__psReveal) { return; }
  window.__psReveal = true;
  var start = function () {
    var bands = document.querySelectorAll('.ps-reveal');
    if (!bands.length) { return; }
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    if (!window.gsap || !window.ScrollTrigger) { return; }
    window.gsap.registerPlugin(window.ScrollTrigger);
    Array.prototype.forEach.call(bands, function (band) {
      var inner = band.querySelector('.ps-in');
      if (!inner) { return; }
      band.setAttribute('data-ps-reveal', 'armed');
      window.gsap.to(inner, {
        opacity: 1, y: 0, duration: 0.7, ease: 'power2.out',
        scrollTrigger: { trigger: band, start: 'top 85%', once: true }
      });
    });
  };
  /* the GSAP tags are deferred, so wait for them rather than racing them */
  if (document.readyState === 'loading') { window.addEventListener('DOMContentLoaded', start); } else { start(); }
}());
