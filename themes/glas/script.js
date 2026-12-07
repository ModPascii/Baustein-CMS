/* Theme „Glas“ – der Lichtreflex auf dem Glas folgt dem Mauszeiger (nur mit Maus, nicht bei „Bewegung reduzieren“) */
(function () {
  if (!window.matchMedia || !matchMedia('(hover: hover) and (pointer: fine)').matches) return;
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var sel = '.header-inner, .btn, .post-card, .features.style-cards .feature, .faq, .bs-plan, .bs-reviews.style-cards .bs-review, .bs-events.layout-cards .bs-ev, .bs-sl-btn';
  var cur = null, last = null, queued = false;
  function reset(el) { el.style.removeProperty('--mx'); el.style.removeProperty('--my'); }
  function paint() {
    queued = false;
    if (!cur || !last) return;
    var r = cur.getBoundingClientRect();
    if (!r.width || !r.height) return;
    cur.style.setProperty('--mx', ((last.clientX - r.left) / r.width * 100).toFixed(1) + '%');
    cur.style.setProperty('--my', ((last.clientY - r.top) / r.height * 100).toFixed(1) + '%');
  }
  document.addEventListener('pointermove', function (e) {
    var el = e.target && e.target.closest ? e.target.closest(sel) : null;
    if (el !== cur) { if (cur) reset(cur); cur = el; }
    if (!cur) return;
    last = e;
    if (!queued) { queued = true; requestAnimationFrame(paint); }
  }, { passive: true });
  document.documentElement.addEventListener('pointerleave', function () { if (cur) reset(cur); cur = null; });
})();
