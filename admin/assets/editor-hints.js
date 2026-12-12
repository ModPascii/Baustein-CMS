/* Baustein CMS – Hinweise im Editor und „Wer bearbeitet gerade?“ */
(function () {
  'use strict';
  var CFG = window.BS_EDITOR;
  var BS = window.BS || {};
  if (!CFG || !window.BSUtil) return;
  var h = BSUtil.h;

  /* Hinweise ---------------------------------------------------------------------- */
  var TITLE_MAX = 60;
  var META_MAX = 160;
  var box = document.getElementById('editor-hints');
  var countEl = document.getElementById('editor-hints-count');
  var titleInput = document.getElementById('title-input');
  var meta = document.getElementById('meta_description');
  var form = document.getElementById('edit-form');

  function strip(s) {
    return String(s || '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
  }
  function len(s) { return Array.from(String(s || '')).length; }
  function imgSrc(v) { return v && typeof v === 'object' ? (v.src || '') : (v || ''); }
  function imgAlt(v) { return v && typeof v === 'object' ? String(v.alt || '').trim() : ''; }
  function label(type) {
    var t = window.BSEditor && window.BSEditor.types[type];
    return t ? t.label : type;
  }

  /** Alle Blöcke durchgehen, auch die in Spalten */
  function walk(list, fn) {
    (list || []).forEach(function (b) {
      if (!b || typeof b !== 'object') return;
      fn(b);
      var d = b.data || {};
      if (Array.isArray(d.columns)) d.columns.forEach(function (c) { walk(c && c.blocks, fn); });
    });
  }

  function collect() {
    var out = [];
    function add(level, text, action) { out.push({ level: level, text: text, action: action }); }
    function focus(id, field) { return function () { window.BSEditor.focusBlock(id, field); }; }

    var title = titleInput ? titleInput.value.trim() : '';
    if (CFG.type !== 'section') {
      if (title === '') {
        add('warn', 'Der Titel fehlt. Er erscheint oben im Browser und bei Google.', function () { titleInput.focus(); });
      } else if (len(title) > TITLE_MAX) {
        add('info', 'Der Titel ist mit ' + len(title) + ' Zeichen recht lang. Google zeigt nur etwa ' + TITLE_MAX + ' Zeichen an, der Rest wird abgeschnitten.', function () { titleInput.focus(); });
      }
    }

    var noAlt = 0;
    walk(window.BSEditor.doc(), function (b) {
      var d = b.data || {};
      switch (b.type) {
        case 'image':
          if (imgSrc(d.image) && !String(d.alt || '').trim() && !imgAlt(d.image)) {
            noAlt++;
            add('warn', 'Ein Bild hat keine Beschreibung. Beschreibe kurz, was darauf zu sehen ist. Das hilft blinden Menschen und bei Google.', focus(b.id, 'alt'));
          }
          break;
        case 'mediatext':
          if (imgSrc(d.image) && !imgAlt(d.image)) {
            noAlt++;
            add('warn', 'Das Bild im Block „' + label(b.type) + '“ hat keine Beschreibung. Wähle das Bild neu und trage in der Mediathek rechts einen Alternativtext ein.', focus(b.id, 'image'));
          }
          break;
        case 'gallery':
          var missing = (Array.isArray(d.images) ? d.images : []).filter(function (im) { return imgSrc(im) && !imgAlt(im); }).length;
          if (missing) {
            noAlt += missing;
            add('warn', (missing === 1 ? '1 Bild' : missing + ' Bilder') + ' in der Galerie ' + (missing === 1 ? 'hat' : 'haben') + ' keine Beschreibung. Trage sie in der Mediathek als Alternativtext ein und füge die Bilder neu hinzu.', focus(b.id, 'images'));
          }
          break;
        case 'heading':
          if (!strip(d.text)) add('info', 'Eine Überschrift ist leer. Fülle sie aus oder lösche den Block.', focus(b.id, 'text'));
          break;
        case 'text':
          if (!strip(d.content)) add('info', 'Ein Textblock ist leer. Fülle ihn aus oder lösche den Block.', focus(b.id, 'content'));
          break;
        case 'button':
          if (strip(d.text) && !String(d.url || '').trim()) add('warn', 'Der Button „' + strip(d.text) + '“ führt nirgendwo hin. Trage einen Link ein.', focus(b.id, 'url'));
          break;
      }
      if (b.type === 'hero' || b.type === 'mediatext') {
        [['button_text', 'button_url'], ['button2_text', 'button2_url']].forEach(function (p) {
          if (strip(d[p[0]]) && !String(d[p[1]] || '').trim()) add('warn', 'Der Button „' + strip(d[p[0]]) + '“ führt nirgendwo hin. Trage einen Link ein.', focus(b.id, p[1]));
        });
      }
    });

    if (CFG.type !== 'section' && meta) {
      var m = meta.value.trim();
      if (m === '') {
        add('info', 'Es fehlt eine Beschreibung für Suchmaschinen. Zwei kurze Sätze reichen. Sie erscheint bei Google unter dem Titel.', function () { meta.focus(); });
      } else if (len(m) > META_MAX) {
        add('info', 'Die Beschreibung für Suchmaschinen ist mit ' + len(m) + ' Zeichen recht lang. Google zeigt nur etwa ' + META_MAX + ' Zeichen an.', function () { meta.focus(); });
      }
    }
    if (CFG.type === 'post' && form.elements.featured_image && !form.elements.featured_image.value) {
      add('info', 'Der Beitrag hat noch kein Beitragsbild. Mit Bild fällt er in der Blog-Übersicht und beim Teilen mehr auf.', null);
    }
    return out;
  }

  function render() {
    if (!box || !window.BSEditor) return;
    var list = collect();
    box.innerHTML = '';
    if (countEl) {
      countEl.textContent = list.length ? String(list.length) : '';
      countEl.hidden = !list.length;
    }
    if (!list.length) {
      box.appendChild(h('p', { class: 'hint-ok small', text: '✓ Alles in Ordnung.' }));
      return;
    }
    var ul = h('ul', { class: 'hint-list' });
    list.forEach(function (it) {
      var li = h('li', { class: 'hint-item is-' + it.level }, [
        h('span', { class: 'hint-icon', 'aria-hidden': 'true', text: it.level === 'warn' ? '!' : 'i' }),
        h('span', { class: 'hint-text', text: it.text })
      ]);
      if (it.action) {
        li.appendChild(h('button', { type: 'button', class: 'btn btn-link btn-sm hint-go', text: 'Zeigen', onclick: it.action }));
      }
      ul.appendChild(li);
    });
    box.appendChild(ul);
  }

  if (box) {
    document.addEventListener('bs-editor-change', render);
    if (titleInput) titleInput.addEventListener('input', render);
    if (meta) meta.addEventListener('input', render);
    form.addEventListener('change', function () { setTimeout(render, 0); });
    render();
  }

  /* Wer bearbeitet gerade? ------------------------------------------------------- */
  var P = CFG.presence;
  var note = document.getElementById('presence-note');
  var changedNote = document.getElementById('presence-changed');
  if (!P || !P.url || !CFG.postId || !note) return;

  function show(el, text) {
    if (!el) return;
    var t = el.querySelector('.presence-text');
    if (t) t.textContent = text || '';
    el.hidden = !text;
  }
  function send(leave) {
    var fd = new FormData();
    fd.append('_csrf', BS.csrf);
    fd.append('id', CFG.postId);
    fd.append('token', P.token);
    fd.append('loaded', P.loaded || '');
    if (leave) {
      fd.append('leave', '1');
      if (navigator.sendBeacon) navigator.sendBeacon(P.url, fd);
      return;
    }
    fetch(P.url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (res) {
        if (!res) return;
        show(note, res.message);
        show(changedNote, res.changed);
      })
      .catch(function () { /* nächster Versuch beim nächsten Mal */ });
  }

  var timer = null;
  function start() {
    clearInterval(timer);
    timer = setInterval(function () { if (!document.hidden) send(false); }, (P.interval || 30) * 1000);
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) send(false); });
  window.addEventListener('pagehide', function () { send(true); });
  // Beim Speichern meldet sich das Fenster ab. Die neu geladene Seite meldet sich gleich wieder an.
  form.addEventListener('submit', function () { clearInterval(timer); });
  start();
})();
