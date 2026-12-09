/* Baustein CMS – Bilder in der Mediathek zuschneiden, drehen und spiegeln */
(function () {
  'use strict';
  var U = window.BSUtil;
  if (!U) return;
  var h = U.h;

  var RATIOS = [
    { label: 'Frei', value: 0 },
    { label: 'Original', value: -1 },
    { label: '1:1', value: 1 },
    { label: '4:3', value: 4 / 3 },
    { label: '3:2', value: 3 / 2 },
    { label: '16:9', value: 16 / 9 },
    { label: '3:4', value: 3 / 4 }
  ];
  var HANDLES = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
  var MIN = 24; // kleinster Ausschnitt in Bildschirm-Pixeln

  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

  function open(item, opts) {
    opts = opts || {};
    var img = new Image();
    var rot = 0;          // Drehung im Uhrzeigersinn: 0, 90, 180, 270
    var flip = false;     // nach der Drehung waagerecht gespiegelt
    var crop = { x: 0, y: 0, w: 1, h: 1 }; // Ausschnitt als Anteil (0–1) am gedrehten Bild
    var ratio = 0;        // 0 = frei, sonst Breite / Höhe
    var ratioKey = 0;
    var disp = { w: 0, h: 0 };
    var busy = false;

    var canvas = h('canvas', { class: 'ie-canvas' });
    var handles = HANDLES.map(function (d) { return h('span', { class: 'ie-h ie-h-' + d, 'data-h': d }); });
    var box = h('div', { class: 'ie-crop', tabindex: '0', role: 'group', 'aria-label': 'Ausschnitt. Mit den Pfeiltasten verschieben.' },
      [h('i', { class: 'ie-grid' })].concat(handles));
    var hole = h('i', { class: 'ie-hole' });
    var wrap = h('div', { class: 'ie-wrap' }, [canvas, h('div', { class: 'ie-shade' }, [hole]), box]);
    var stage = h('div', { class: 'ie-stage' }, [h('div', { class: 'ie-loading', text: 'Bild wird geladen …' })]);
    var sizeInfo = h('span', { class: 'ie-size' });
    var ratioBtns = RATIOS.map(function (r) {
      return h('button', { type: 'button', class: 'ie-chip' + (r.value === 0 ? ' is-active' : ''), onclick: function () { setRatio(r.value); } }, [r.label]);
    });
    var saveBtn = h('button', { type: 'button', class: 'btn btn-primary', disabled: true, onclick: function () { save(false); } }, ['Speichern']);
    var copyBtn = h('button', { type: 'button', class: 'btn btn-secondary', disabled: true, onclick: function () { save(true); } }, ['Als Kopie speichern']);
    var resetBtn = h('button', { type: 'button', class: 'btn btn-ghost btn-sm', disabled: true, onclick: reset }, ['Zurücksetzen']);

    var dialog = h('div', { class: 'ie', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Bild bearbeiten' }, [
      h('div', { class: 'modal-head' }, [
        h('h2', { text: 'Bild bearbeiten' }),
        h('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Schließen', onclick: function () { close(); } }, ['✕'])
      ]),
      h('div', { class: 'ie-tools' }, [
        h('div', { class: 'ie-group' }, [
          h('button', { type: 'button', class: 'btn btn-secondary btn-sm', title: 'Nach links drehen', onclick: function () { rotate(-1); } }, ['↺ Links drehen']),
          h('button', { type: 'button', class: 'btn btn-secondary btn-sm', title: 'Nach rechts drehen', onclick: function () { rotate(1); } }, ['↻ Rechts drehen']),
          h('button', { type: 'button', class: 'btn btn-secondary btn-sm', title: 'Spiegeln (links und rechts tauschen)', onclick: mirror }, ['⇋ Spiegeln'])
        ]),
        h('div', { class: 'ie-group', role: 'group', 'aria-label': 'Seitenverhältnis' }, [h('span', { class: 'ie-label', text: 'Format:' })].concat(ratioBtns)),
        resetBtn
      ]),
      stage,
      h('div', { class: 'modal-foot ie-foot' }, [
        h('div', { class: 'ie-note' }, [sizeInfo, h('span', { class: 'muted', text: '„Speichern“ ändert das Bild überall, wo es verwendet wird. „Als Kopie speichern“ lässt das Original unverändert.' })]),
        h('button', { type: 'button', class: 'btn btn-ghost', onclick: function () { close(); } }, ['Abbrechen']),
        copyBtn,
        saveBtn
      ])
    ]);
    var overlay = h('div', { class: 'modal-backdrop ie-backdrop' }, [dialog]);

    function onKey(e) {
      if (e.key === 'Escape') {
        e.stopPropagation(); // nicht auch den Auswahl-Dialog der Mediathek schließen
        e.preventDefault();
        close();
      }
    }
    function close() {
      if (busy) return;
      document.removeEventListener('keydown', onKey, true);
      window.removeEventListener('resize', layout);
      overlay.remove();
      if (opts.onClose) opts.onClose();
    }

    document.body.appendChild(overlay);
    document.addEventListener('keydown', onKey, true);
    window.addEventListener('resize', layout);

    img.onload = function () {
      stage.innerHTML = '';
      stage.appendChild(wrap);
      layout();
      box.focus({ preventScroll: true });
    };
    img.onerror = function () {
      stage.innerHTML = '';
      stage.appendChild(h('div', { class: 'ie-loading', text: 'Das Bild konnte nicht geladen werden.' }));
    };
    img.src = item.url;

    /* Maße des gedrehten Bildes in echten Pixeln */
    function outSize() {
      var w = img.naturalWidth, hh = img.naturalHeight;
      return rot % 180 ? { w: hh, h: w } : { w: w, h: hh };
    }
    function changed() {
      return rot !== 0 || flip || crop.x > 0.001 || crop.y > 0.001 || crop.w < 0.999 || crop.h < 0.999;
    }

    /* Vorschau zeichnen ------------------------------------------------- */
    function layout() {
      if (!img.naturalWidth || !wrap.isConnected) return;
      var o = outSize();
      var aw = stage.clientWidth - 32, ah = stage.clientHeight - 32;
      var s = Math.min(aw / o.w, ah / o.h);
      disp.w = Math.max(1, Math.round(o.w * s));
      disp.h = Math.max(1, Math.round(o.h * s));
      var dpr = window.devicePixelRatio || 1;
      canvas.width = Math.round(disp.w * dpr);
      canvas.height = Math.round(disp.h * dpr);
      canvas.style.width = disp.w + 'px';
      canvas.style.height = disp.h + 'px';
      wrap.style.width = disp.w + 'px';
      wrap.style.height = disp.h + 'px';
      var ctx = canvas.getContext('2d');
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      ctx.imageSmoothingQuality = 'high';
      // Reihenfolge wie auf dem Server: erst drehen, dann spiegeln
      var iw = img.naturalWidth * s * dpr, ih = img.naturalHeight * s * dpr;
      ctx.translate(canvas.width / 2, canvas.height / 2);
      if (flip) ctx.scale(-1, 1);
      ctx.rotate(rot * Math.PI / 180);
      ctx.drawImage(img, -iw / 2, -ih / 2, iw, ih);
      drawBox();
    }

    function drawBox() {
      [box, hole].forEach(function (el) {
        el.style.left = (crop.x * disp.w) + 'px';
        el.style.top = (crop.y * disp.h) + 'px';
        el.style.width = (crop.w * disp.w) + 'px';
        el.style.height = (crop.h * disp.h) + 'px';
      });
      var o = outSize();
      sizeInfo.textContent = 'Ausschnitt: ' + Math.max(1, Math.round(crop.w * o.w)) + ' × ' + Math.max(1, Math.round(crop.h * o.h)) + ' px';
      var c = changed();
      saveBtn.disabled = copyBtn.disabled = resetBtn.disabled = !c || busy;
    }

    /* Werkzeuge --------------------------------------------------------- */
    function rotate(dir) {
      // Gespiegelt dreht eine Drehung des Originals sichtbar in die andere Richtung
      rot = (rot + (flip ? -dir : dir) * 90 + 360) % 360;
      var c = crop;
      crop = dir > 0
        ? { x: 1 - c.y - c.h, y: c.x, w: c.h, h: c.w }
        : { x: c.y, y: 1 - c.x - c.w, w: c.h, h: c.w };
      if (ratio > 0 && ratioKey > 0) ratio = 1 / ratio; // Format dreht mit (z. B. 16:9 wird 9:16)
      if (ratioKey === -1) ratio = outSizeRatio();
      layout();
    }
    function mirror() {
      flip = !flip;
      crop = { x: 1 - crop.x - crop.w, y: crop.y, w: crop.w, h: crop.h };
      layout();
    }
    function outSizeRatio() {
      var o = outSize();
      return o.w / o.h;
    }
    function reset() {
      rot = 0; flip = false; crop = { x: 0, y: 0, w: 1, h: 1 };
      setRatio(0);
      layout();
    }
    function setRatio(value) {
      ratioKey = value;
      ratio = value === -1 ? outSizeRatio() : value;
      ratioBtns.forEach(function (b, i) { b.classList.toggle('is-active', RATIOS[i].value === value); });
      if (ratio > 0 && img.naturalWidth) {
        // Größtmöglicher Ausschnitt in diesem Format, um die Mitte des bisherigen
        var o = outSize();
        var cx = (crop.x + crop.w / 2) * o.w, cy = (crop.y + crop.h / 2) * o.h;
        var w = o.w, hh = w / ratio;
        if (hh > o.h) { hh = o.h; w = hh * ratio; }
        var x = clamp(cx - w / 2, 0, o.w - w), y = clamp(cy - hh / 2, 0, o.h - hh);
        crop = { x: x / o.w, y: y / o.h, w: w / o.w, h: hh / o.h };
      }
      drawBox();
    }

    /* Ausschnitt mit Maus, Finger oder Tastatur verändern --------------- */
    var drag = null;
    box.addEventListener('pointerdown', function (e) {
      if (e.button !== 0 || busy) return;
      e.preventDefault();
      box.focus({ preventScroll: true });
      box.setPointerCapture(e.pointerId);
      drag = {
        id: e.pointerId, mode: e.target.getAttribute('data-h') || 'move', sx: e.clientX, sy: e.clientY,
        r: { x: crop.x * disp.w, y: crop.y * disp.h, w: crop.w * disp.w, h: crop.h * disp.h }
      };
      box.classList.add('is-dragging');
    });
    box.addEventListener('pointermove', function (e) {
      if (!drag || e.pointerId !== drag.id) return;
      var dx = e.clientX - drag.sx, dy = e.clientY - drag.sy;
      var r = drag.mode === 'move' ? moved(drag.r, dx, dy) : resized(drag.r, drag.mode, dx, dy);
      crop = { x: r.x / disp.w, y: r.y / disp.h, w: r.w / disp.w, h: r.h / disp.h };
      drawBox();
    });
    function endDrag(e) {
      if (!drag || e.pointerId !== drag.id) return;
      drag = null;
      box.classList.remove('is-dragging');
    }
    box.addEventListener('pointerup', endDrag);
    box.addEventListener('pointercancel', endDrag);
    box.addEventListener('keydown', function (e) {
      var step = e.shiftKey ? 10 : 1;
      var d = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
      if (!d) return;
      e.preventDefault();
      var r = moved({ x: crop.x * disp.w, y: crop.y * disp.h, w: crop.w * disp.w, h: crop.h * disp.h }, d[0], d[1]);
      crop = { x: r.x / disp.w, y: r.y / disp.h, w: r.w / disp.w, h: r.h / disp.h };
      drawBox();
    });

    function moved(s, dx, dy) {
      return { x: clamp(s.x + dx, 0, disp.w - s.w), y: clamp(s.y + dy, 0, disp.h - s.h), w: s.w, h: s.h };
    }

    function resized(s, mode, dx, dy) {
      var min = Math.min(MIN, disp.w, disp.h);
      var L = s.x, T = s.y, R = s.x + s.w, B = s.y + s.h;
      var hasW = mode.indexOf('w') !== -1, hasE = mode.indexOf('e') !== -1;
      var hasN = mode.indexOf('n') !== -1, hasS = mode.indexOf('s') !== -1;
      if (hasW) L = clamp(L + dx, 0, R - min);
      if (hasE) R = clamp(R + dx, L + min, disp.w);
      if (hasN) T = clamp(T + dy, 0, B - min);
      if (hasS) B = clamp(B + dy, T + min, disp.h);
      if (!(ratio > 0)) return { x: L, y: T, w: R - L, h: B - T };

      var w = R - L, hh = B - T, cx, cy, max;
      if ((hasW || hasE) && (hasN || hasS)) {
        // Ecke: Format beibehalten, die gegenüberliegende Ecke bleibt stehen
        if (w / hh > ratio) w = hh * ratio; else hh = w / ratio;
        if (hasW) L = R - w; else R = L + w;
        if (hasN) T = B - hh; else B = T + hh;
      } else if (hasW || hasE) {
        // Seite links/rechts: Höhe wächst mit, mittig
        hh = w / ratio;
        cy = s.y + s.h / 2;
        max = 2 * Math.min(cy, disp.h - cy);
        if (hh > max) { hh = max; w = hh * ratio; if (hasW) L = R - w; else R = L + w; }
        T = cy - hh / 2; B = cy + hh / 2;
      } else {
        // Seite oben/unten: Breite wächst mit, mittig
        w = hh * ratio;
        cx = s.x + s.w / 2;
        max = 2 * Math.min(cx, disp.w - cx);
        if (w > max) { w = max; hh = w / ratio; if (hasN) T = B - hh; else B = T + hh; }
        L = cx - w / 2; R = cx + w / 2;
      }
      return { x: L, y: T, w: R - L, h: B - T };
    }

    /* Speichern --------------------------------------------------------- */
    function save(asCopy) {
      if (busy || !changed()) return;
      busy = true;
      overlay.classList.add('is-busy');
      var label = asCopy ? copyBtn : saveBtn;
      var old = label.textContent;
      label.textContent = 'Wird gespeichert …';
      drawBox();
      U.postApi('edit', {
        id: item.id, rotate: rot, flip: flip ? '1' : '0', copy: asCopy ? '1' : '0',
        x: crop.x.toFixed(6), y: crop.y.toFixed(6), w: crop.w.toFixed(6), h: crop.h.toFixed(6)
      }).then(function (res) {
        busy = false;
        overlay.classList.remove('is-busy');
        label.textContent = old;
        if (res.error || !res.item) {
          drawBox();
          return U.toast(res.error || 'Das Bild konnte nicht gespeichert werden.', true);
        }
        var ver = /[?&]v=(\d+)/.exec(res.item.url || '');
        if (!asCopy && ver && window.BS) {
          window.BS.mediaVersions = window.BS.mediaVersions || {};
          window.BS.mediaVersions[res.item.src] = ver[1]; // auch die Vorschau im Editor zeigt das neue Bild
        }
        U.toast(asCopy ? 'Kopie gespeichert.' : 'Bild gespeichert.');
        close();
        if (opts.onSaved) opts.onSaved(res.item, asCopy);
      }, function () {
        busy = false;
        overlay.classList.remove('is-busy');
        label.textContent = old;
        drawBox();
        U.toast('Verbindungsfehler. Bitte versuche es noch einmal.', true);
      });
    }
  }

  window.BSImageEditor = { open: open };
})();
