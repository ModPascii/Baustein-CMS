/* Baustein CMS – kleine Helfer für Blöcke: Video erst nach Klick laden, Galerie-Großansicht */
(function () {
  'use strict';

  // Videos (YouTube/Vimeo) erst nach Zustimmung laden
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('.video-consent');
    if (!btn) return;
    var box = btn.closest('.video-embed');
    var src = box.getAttribute('data-src');
    if (!src) return;
    var iframe = document.createElement('iframe');
    iframe.src = src + (src.indexOf('?') === -1 ? '?' : '&') + 'autoplay=1';
    iframe.title = 'Video';
    iframe.allow = 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; fullscreen';
    iframe.allowFullscreen = true;
    box.innerHTML = '';
    box.classList.remove('is-consent');
    box.appendChild(iframe);
  });

  // Galerie: Bilder groß anzeigen
  document.addEventListener('click', function (e) {
    var link = e.target.closest && e.target.closest('[data-lightbox] a.lb-link');
    if (!link) return;
    e.preventDefault();
    var links = Array.prototype.slice.call(link.closest('[data-lightbox]').querySelectorAll('a.lb-link'));
    var index = links.indexOf(link);
    var box = document.createElement('div');
    box.className = 'bs-lightbox';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    var img = document.createElement('img');
    function show(i) {
      index = (i + links.length) % links.length;
      img.src = links[index].href;
      var inner = links[index].querySelector('img');
      img.alt = inner ? inner.alt : '';
    }
    function btn(cls, label, text, fn) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = cls; b.setAttribute('aria-label', label); b.textContent = text;
      b.addEventListener('click', function (ev) { ev.stopPropagation(); fn(); });
      return b;
    }
    function close() { box.remove(); document.removeEventListener('keydown', onKey); }
    function onKey(ev) {
      if (ev.key === 'Escape') close();
      if (ev.key === 'ArrowRight') show(index + 1);
      if (ev.key === 'ArrowLeft') show(index - 1);
    }
    box.appendChild(img);
    box.appendChild(btn('lb-close', 'Schließen', '✕', close));
    if (links.length > 1) {
      box.appendChild(btn('lb-prev', 'Vorheriges Bild', '‹', function () { show(index - 1); }));
      box.appendChild(btn('lb-next', 'Nächstes Bild', '›', function () { show(index + 1); }));
    }
    box.addEventListener('click', function (ev) { if (ev.target === box) close(); });
    document.addEventListener('keydown', onKey);
    show(index);
    document.body.appendChild(box);
    box.querySelector('.lb-close').focus();
  });
})();
