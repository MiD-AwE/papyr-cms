/* section: media — click-to-load embeds.
   Until a visitor clicks, the page has made zero requests to YouTube or
   SoundCloud: the facade is local markup. On click the button is replaced by
   the iframe whose URL the Twig macro built from an allowlisted provider, so
   this file never constructs or trusts a URL of its own. */
(function () {
  if (window.__psEmbed) { return; }
  window.__psEmbed = true;
  document.addEventListener('click', function (ev) {
    var btn = ev.target && ev.target.closest ? ev.target.closest('.ps-embed-go') : null;
    if (!btn) { return; }
    var src = btn.getAttribute('data-ps-embed');
    /* only the two players the macro can emit; anything else is ignored */
    if (!src || !/^https:\/\/(www\.youtube-nocookie\.com|w\.soundcloud\.com)\//.test(src)) { return; }
    var frame = document.createElement('iframe');
    frame.setAttribute('src', src);
    frame.setAttribute('title', btn.getAttribute('data-ps-title') || 'Embedded media');
    frame.setAttribute('loading', 'lazy');
    frame.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
    frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    frame.setAttribute('allowfullscreen', '');
    frame.className = 'ps-embed-frame';
    btn.parentNode.replaceChild(frame, btn);
  });
}());
