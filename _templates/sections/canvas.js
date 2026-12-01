/* section: canvas — bring up at most ONE Vanta background per page.
 *
 * Design notes worth keeping:
 *  · The cap is enforced here, not requested in a comment. assets/vanta/
 *    three.min.js is ~615 KB; a page is allowed one of those and no more.
 *  · window.THREE is reused if something already loaded it (the site-map
 *    plugin ships its own copy of Three.js and also claims window.THREE).
 *    Loading a second copy is what makes two 3D features on one page fight.
 *  · Colours are read from the live CSS custom properties, so the theme panel
 *    recolours the effect without this file knowing any colour at all.
 *  · Every failure path is silent and harmless: the band's CSS gradient is
 *    the real background, the canvas only ever sits on top of it.
 */
(function () {
  if (window.__psCanvas) { return; }
  window.__psCanvas = true;

  var VANTA_GLOBALS = {
    birds: 'BIRDS', cells: 'CELLS', clouds: 'CLOUDS', clouds2: 'CLOUDS2',
    dots: 'DOTS', fog: 'FOG', globe: 'GLOBE', halo: 'HALO', net: 'NET',
    rings: 'RINGS', waves: 'WAVES'
  };

  function load(src) {
    return new Promise(function (resolve, reject) {
      var existing = document.querySelector('script[data-ps-src="' + src + '"]');
      if (existing) { existing.addEventListener('load', resolve); existing.addEventListener('error', reject); return; }
      var el = document.createElement('script');
      el.src = src;
      el.setAttribute('data-ps-src', src);
      el.onload = resolve;
      el.onerror = reject;
      document.head.appendChild(el);
    });
  }

  /* a theme colour as the 0xRRGGBB integer Vanta wants */
  function colorOf(el, prop, fallback) {
    var raw = getComputedStyle(el).getPropertyValue(prop).trim();
    if (!raw) { return fallback; }
    var probe = document.createElement('span');
    probe.style.cssText = 'position:absolute;left:-9999px;color:' + raw;
    document.body.appendChild(probe);
    var rgb = getComputedStyle(probe).color.match(/\d+(\.\d+)?/g);
    probe.remove();
    if (!rgb || rgb.length < 3) { return fallback; }
    return (Math.round(rgb[0]) << 16) + (Math.round(rgb[1]) << 8) + Math.round(rgb[2]);
  }

  function start() {
    var el = document.querySelector('.ps-cv-fx[data-ps-fx]');
    if (!el) { return; }
    /* one instance per page: mark the rest so they keep the CSS gradient */
    Array.prototype.slice.call(document.querySelectorAll('.ps-cv-fx[data-ps-fx]'), 1)
      .forEach(function (other) { other.removeAttribute('data-ps-fx'); });

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    if (!window.WebGLRenderingContext) { return; }

    var fx = el.getAttribute('data-ps-fx');
    var base = el.getAttribute('data-ps-base') || '';
    var global = VANTA_GLOBALS[fx];
    if (!global || !/^[a-z0-9/._-]*$/i.test(base) || base.indexOf('..') !== -1) { return; }

    var three = window.THREE ? Promise.resolve() : load(base + 'three.min.js');
    three.then(function () { return load(base + 'vanta.' + fx + '.min.js'); })
      .then(function () {
        if (!window.VANTA || !window.VANTA[global]) { return; }
        var opts = {
          el: el,
          mouseControls: true, touchControls: false, gyroControls: false,
          minHeight: 200, minWidth: 200, scale: 1, scaleMobile: 1,
          color: colorOf(el, '--ps-on-accent', 0x2bb8d6),
          backgroundColor: colorOf(el, '--ps-ink', 0x0a0e14)
        };
        /* the two cloud effects want a texture, and it is local */
        if (fx === 'clouds' || fx === 'clouds2') { opts.texturePath = base + 'noise.png'; }
        /* a few effects name their second colour differently */
        if (fx === 'waves' || fx === 'fog' || fx === 'birds') {
          opts.color2 = colorOf(el, '--ps-accent2', 0xe0672a);
        }
        var inst = window.VANTA[global](opts);
        /* free the context if the page is being replaced, so a soft navigation
           does not leave an orphaned WebGL context behind */
        if (inst && typeof inst.destroy === 'function') {
          window.addEventListener('pagehide', function () { try { inst.destroy(); } catch (e) {} }, { once: true });
        }
      })
      .catch(function () { /* the gradient underneath is the fallback */ });
  }

  if (document.readyState === 'loading') { window.addEventListener('DOMContentLoaded', start); } else { start(); }
}());
