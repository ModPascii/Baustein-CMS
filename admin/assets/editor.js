/* Baustein CMS – Block-Editor */
(function () {
  'use strict';
  var CFG = window.BS_EDITOR;
  var BS = window.BS || {};
  if (!CFG || !window.BSUtil) return;
  var h = BSUtil.h;
  var toast = BSUtil.toast;

  var TYPES = {};
  CFG.blockTypes.forEach(function (t) { TYPES[t.type] = t; });

  var doc = Array.isArray(CFG.content) ? CFG.content : [];
  var root = document.getElementById('bs-editor');
  var form = document.getElementById('edit-form');
  var contentInput = document.getElementById('content-input');
  var titleInput = document.getElementById('title-input');
  var saveBtn = document.getElementById('save-btn');
  var collapsed = new Set();
  var dirty = false;
  var drag = null;
  var dragEl = null;
  var dropTarget = null;

  var GRIP = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>';
  var IMG_ICON = '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg>';

  var ADV_FIELDS = [
    { name: '_width', type: 'select', label: 'Breite', half: true, topOnly: true,
      options: [['', 'Standard'], ['narrow', 'Schmal (wie Text)'], ['wide', 'Breit'], ['full', 'Volle Bildschirmbreite']] },
    { name: '_bg', type: 'select', label: 'Hintergrund', half: true,
      options: [['', 'Keiner'], ['light', 'Hell'], ['accent', 'Akzentfarbe'], ['dark', 'Dunkel']] },
    { name: '_pad', type: 'select', label: 'Abstand oben/unten', half: true,
      options: [['', 'Standard'], ['none', 'Keiner'], ['s', 'Klein'], ['m', 'Mittel'], ['l', 'Groß']] },
    { name: '_anchor', type: 'text', label: 'Anker (für Links wie #kontakt)', half: true },
    { name: '_class', type: 'text', label: 'Eigene CSS-Klasse', half: true }
  ];

  /* Hilfsfunktionen ----------------------------------------------------------- */
  function uid() { return 'b' + Math.random().toString(36).slice(2, 10); }
  function clone(v) { return JSON.parse(JSON.stringify(v)); }
  function mediaUrl(src) {
    if (!src) return '';
    if (/^(https?:)?\/\//i.test(src)) return src;
    src = String(src).replace(/^\/+/, '');
    // Bearbeitete Bilder bekommen eine neue Adresse, damit nicht das alte Bild aus dem Browser-Speicher erscheint
    var v = BS.mediaVersions && BS.mediaVersions[src];
    return (BS.base || '') + '/' + src + (v ? '?v=' + v : '');
  }
  function stripTags(s) {
    var d = document.createElement('div');
    d.innerHTML = String(s || '');
    return (d.textContent || '').replace(/\s+/g, ' ').trim();
  }
  function iconBtn(label, title, disabled, onClick, cls) {
    return h('button', { type: 'button', class: 'icon-btn' + (cls ? ' ' + cls : ''), title: title, 'aria-label': title, disabled: !!disabled, onclick: function (e) { e.stopPropagation(); onClick(e); } }, [label]);
  }

  function defaultsFor(fields) {
    var d = {};
    (fields || []).forEach(function (f) {
      if (f.default !== undefined) d[f.name] = clone(f.default);
      else if (f.type === 'repeater' || f.type === 'images') d[f.name] = [];
    });
    return d;
  }
  function hasColumns(t) { return t && (t.fields || []).some(function (f) { return f.type === 'columns'; }); }
  function ensureColumns(d) {
    var n = parseInt(d.count || 2, 10) || 2;
    if (!Array.isArray(d.columns)) d.columns = [];
    d.columns.forEach(function (c) { if (!Array.isArray(c.blocks)) c.blocks = []; });
    while (d.columns.length < n) d.columns.push({ blocks: [] });
    if (d.columns.length > n) {
      var extra = d.columns.splice(n);
      extra.forEach(function (c) { d.columns[n - 1].blocks = d.columns[n - 1].blocks.concat(c.blocks || []); });
    }
  }
  function newBlock(type) {
    var t = TYPES[type];
    var b = { id: uid(), type: type, data: defaultsFor(t.fields) };
    if (hasColumns(t)) ensureColumns(b.data);
    return b;
  }
  function reId(b) {
    b.id = uid();
    if (b.data && Array.isArray(b.data.columns)) b.data.columns.forEach(function (c) { (c.blocks || []).forEach(reId); });
  }

  function markDirty() {
    if (!dirty) {
      dirty = true;
      if (saveBtn) saveBtn.classList.add('is-dirty');
    }
    schedulePreview();
    notifyChange();
  }

  /* Andere Teile der Verwaltung (z. B. die Hinweise) erfahren so von Änderungen */
  var changeTimer = null;
  function notifyChange() {
    clearTimeout(changeTimer);
    changeTimer = setTimeout(function () { document.dispatchEvent(new CustomEvent('bs-editor-change')); }, 300);
  }

  /* Rendern -------------------------------------------------------------------- */
  function renderAll(focusId) {
    root.innerHTML = '';
    if (!doc.length) {
      var quick = h('div', { class: 'bs-empty-hint' }, [
        h('strong', { text: 'Hier ist noch nichts.' }),
        h('span', { text: 'Füge deinen ersten Block hinzu – zum Beispiel:' })
      ]);
      var row = h('div', { style: { display: 'flex', gap: '8px', justifyContent: 'center', flexWrap: 'wrap', marginTop: '14px' } });
      ['hero', 'heading', 'text', 'image', 'columns'].forEach(function (type) {
        if (!TYPES[type] || TYPES[type].locked) return;
        row.appendChild(h('button', { type: 'button', class: 'btn btn-secondary btn-sm', onclick: function () { insert(doc, doc.length, type); } }, [TYPES[type].label]));
      });
      quick.appendChild(row);
      root.appendChild(quick);
    }
    root.appendChild(renderList(doc, false));
    if (focusId) focusBlock(focusId);
  }

  function renderList(list, nested) {
    var wrap = h('div', { class: 'bs-list' });
    list.forEach(function (blk, i) {
      wrap.appendChild(inserter(list, i, nested));
      wrap.appendChild(blockCard(list, i, nested));
    });
    var addBtn = h('button', { type: 'button', onclick: function (e) { openPicker(e.currentTarget, list, list.length, nested); } }, [nested ? '+ Block' : '+ Block hinzufügen']);
    var end = h('div', { class: 'bs-add-end' }, [addBtn]);
    end.addEventListener('dragover', function (e) {
      if (!canDropInto(nested)) return;
      e.preventDefault(); e.stopPropagation();
      clearDropMarks();
      addBtn.style.borderColor = 'var(--primary)';
      dropTarget = { list: list, index: list.length };
    });
    end.addEventListener('dragleave', function () { addBtn.style.borderColor = ''; });
    end.addEventListener('drop', function (e) { if (!drag || !dropTarget) return; e.preventDefault(); e.stopPropagation(); performDrop(); });
    wrap.appendChild(end);
    return wrap;
  }

  function inserter(list, index, nested) {
    return h('div', { class: 'bs-inserter' }, [
      h('button', { type: 'button', title: 'Block hier einfügen', 'aria-label': 'Block hier einfügen', onclick: function (e) { openPicker(e.currentTarget, list, index, nested); } }, ['+'])
    ]);
  }

  function summaryText(blk, t) {
    if (!t) return '';
    var f = (t.fields || []).filter(function (x) { return x.summary; })[0];
    var s = '';
    if (f) {
      var v = blk.data[f.name];
      if (typeof v === 'string') s = stripTags(v);
    }
    if (!s) {
      var img = blk.data.image;
      if (img && img.src) s = String(img.src).split('/').pop();
      else if (Array.isArray(blk.data.items)) s = blk.data.items.length + ' Einträge';
      else if (Array.isArray(blk.data.images)) s = blk.data.images.length + ' Bilder';
    }
    return s ? '– ' + s : '';
  }

  function blockCard(list, i, nested) {
    var blk = list[i];
    if (!blk.data || typeof blk.data !== 'object' || Array.isArray(blk.data)) blk.data = {};
    var t = TYPES[blk.type];
    var locked = t && t.locked;
    var isCollapsed = collapsed.has(blk.id);
    var card = h('div', { class: 'bs-block' + (isCollapsed ? ' is-collapsed' : '') + (locked ? ' is-locked' : ''), 'data-id': blk.id });
    var summary = h('span', { class: 'bs-block-summary', text: summaryText(blk, t) });
    var handle = h('span', { class: 'bs-drag', title: 'Ziehen zum Verschieben', html: GRIP });
    function toggle() {
      if (collapsed.has(blk.id)) collapsed.delete(blk.id); else collapsed.add(blk.id);
      card.classList.toggle('is-collapsed');
    }
    var head = h('div', { class: 'bs-block-head' }, [
      handle,
      h('span', { class: 'bs-block-icon', html: t ? t.icon : '?' }),
      h('span', { class: 'bs-block-label', text: t ? t.label : blk.type }),
      summary,
      h('div', { class: 'bs-block-actions' }, [
        iconBtn('↑', 'Nach oben', i === 0, function () { move(list, i, -1); }),
        iconBtn('↓', 'Nach unten', i === list.length - 1, function () { move(list, i, 1); }),
        iconBtn('⧉', 'Duplizieren', locked || !t, function () { duplicate(list, i); }),
        (CFG.sectionApi && TYPES.section && CFG.type !== 'section' && t && !locked && blk.type !== 'section')
          ? iconBtn('☆', 'Als wiederverwendbaren Abschnitt speichern', false, function () { saveAsSection(list, i); })
          : null,
        iconBtn('▾', 'Ein-/Ausklappen', false, toggle),
        iconBtn('✕', 'Löschen', locked, function () { removeBlock(list, i); }, 'danger')
      ])
    ]);
    head.addEventListener('dblclick', function (e) { if (!e.target.closest('button')) toggle(); });

    var body = h('div', { class: 'bs-block-body' });
    if (!t) {
      body.appendChild(h('div', { class: 'bs-unknown', text: 'Unbekannter Block „' + blk.type + '“ – vermutlich gehört er zu einem deaktivierten Plugin. Er wird auf der Website nicht angezeigt.' }));
    } else {
      if (locked) body.appendChild(h('div', { class: 'bs-locked-note', text: 'Diesen Block können nur Administratoren bearbeiten.' }));
      if (hasColumns(t)) ensureColumns(blk.data);
      body.appendChild(fieldsUI(t.fields, blk.data, function (f) {
        if (f && f.summary) summary.textContent = summaryText(blk, t);
        if (f && f.refresh) {
          if (hasColumns(t)) ensureColumns(blk.data);
          markDirty();
          renderAll();
          return;
        }
        markDirty();
      }));
      if (blk.type === 'section' && CFG.sectionApi) {
        body.appendChild(h('div', { class: 'bs-section-actions' }, [
          h('a', { href: blk.data.section ? CFG.sectionApi.replace('p=sections', 'p=edit&id=' + encodeURIComponent(blk.data.section)) : '#', class: 'btn btn-secondary btn-sm', target: '_blank', rel: 'noopener', onclick: function (e) {
            if (!blk.data.section) { e.preventDefault(); toast('Bitte zuerst einen Abschnitt wählen.', true); return; }
            this.href = CFG.sectionApi.replace('p=sections', 'p=edit&id=' + encodeURIComponent(blk.data.section));
          } }, ['Abschnitt bearbeiten ↗']),
          h('button', { type: 'button', class: 'btn btn-ghost btn-sm', title: 'Die Blöcke des Abschnitts in diese Seite kopieren, um sie hier einzeln zu ändern', onclick: function () { detachSection(list, i); } }, ['Hier lösen und einzeln bearbeiten'])
        ]));
      }
      if (!locked && !t.raw) body.appendChild(advancedUI(blk, nested));
    }
    card.appendChild(head);
    card.appendChild(body);

    /* Ziehen & Ablegen */
    handle.addEventListener('mousedown', function () { card.draggable = true; });
    handle.addEventListener('mouseup', function () { card.draggable = false; });
    card.addEventListener('dragstart', function (e) {
      if (!card.draggable) return;
      e.stopPropagation();
      drag = { block: blk, list: list };
      dragEl = card;
      card.classList.add('is-dragging');
      e.dataTransfer.effectAllowed = 'move';
      try { e.dataTransfer.setData('text/plain', blk.id); } catch (err) { /* IE */ }
    });
    card.addEventListener('dragend', function (e) {
      e.stopPropagation();
      card.draggable = false;
      card.classList.remove('is-dragging');
      clearDropMarks();
      drag = null; dragEl = null; dropTarget = null;
    });
    card.addEventListener('dragover', function (e) {
      if (!drag || drag.block === blk || (dragEl && dragEl.contains(card))) return;
      if (!canDropInto(nested)) return;
      e.preventDefault();
      e.stopPropagation();
      var r = card.getBoundingClientRect();
      var after = e.clientY > r.top + r.height / 2;
      clearDropMarks();
      card.classList.add(after ? 'drop-after' : 'drop-before');
      dropTarget = { list: list, index: after ? i + 1 : i };
    });
    card.addEventListener('drop', function (e) {
      if (!drag || !dropTarget) return;
      e.preventDefault();
      e.stopPropagation();
      performDrop();
    });
    return card;
  }

  function canDropInto(nested) {
    if (!drag) return false;
    var t = TYPES[drag.block.type];
    return !(nested && t && !t.nestable);
  }
  function clearDropMarks() {
    root.querySelectorAll('.drop-before, .drop-after').forEach(function (el) { el.classList.remove('drop-before', 'drop-after'); });
    root.querySelectorAll('.bs-add-end button').forEach(function (b) { b.style.borderColor = ''; });
  }
  function performDrop() {
    var from = drag.list.indexOf(drag.block);
    if (from === -1) return;
    var to = dropTarget.index;
    drag.list.splice(from, 1);
    if (drag.list === dropTarget.list && from < to) to--;
    dropTarget.list.splice(to, 0, drag.block);
    var id = drag.block.id;
    drag = null; dropTarget = null;
    markDirty();
    renderAll();
    var el = root.querySelector('[data-id="' + id + '"]');
    if (el) { el.style.transition = 'none'; el.style.boxShadow = '0 0 0 3px rgba(37,99,235,.35)'; setTimeout(function () { el.style.transition = ''; el.style.boxShadow = ''; }, 600); }
  }

  function advancedUI(blk, nested) {
    var fields = ADV_FIELDS.filter(function (f) { return !(nested && f.topOnly); });
    var det = h('details', { class: 'bs-adv' }, [
      h('summary', { text: nested ? 'Gestaltung' : 'Gestaltung: Breite, Hintergrund, Abstand' }),
      fieldsUI(fields, blk.data, function () { markDirty(); })
    ]);
    if (fields.some(function (f) { return blk.data[f.name]; })) det.open = true;
    return det;
  }

  /* Felder ---------------------------------------------------------------------- */
  function fieldsUI(fields, data, onChange) {
    var wrap = h('div', { class: 'bs-fields' });
    (fields || []).forEach(function (f) { wrap.appendChild(fieldUI(f, data, onChange)); });
    return wrap;
  }

  function fieldUI(f, data, onChange) {
    var box = h('div', { class: 'bs-field bs-field-' + f.type + (f.half ? ' is-half' : ''), 'data-field': f.name });
    if (f.label && f.type !== 'checkbox' && f.type !== 'columns') box.appendChild(h('label', { text: f.label }));
    var val = data[f.name];
    function set(v) { data[f.name] = v; onChange(f); }
    var ctrl = null;

    switch (f.type) {
      case 'text':
      case 'url':
        ctrl = h('input', { type: 'text', class: f.big ? 'big' : null, placeholder: f.placeholder || (f.type === 'url' ? '/seite oder https://…' : ''), list: f.type === 'url' ? 'bs-links' : null });
        ctrl.value = val == null ? '' : val;
        ctrl.addEventListener('input', function () { set(ctrl.value); });
        break;
      case 'textarea':
      case 'code':
        ctrl = h('textarea', { rows: f.rows || 3, class: f.type === 'code' ? 'code' : null, placeholder: f.placeholder || '', spellcheck: f.type === 'code' ? 'false' : null });
        ctrl.value = val == null ? '' : val;
        ctrl.addEventListener('input', function () { set(ctrl.value); });
        break;
      case 'number':
        ctrl = h('input', { type: 'number', min: f.min, max: f.max, step: f.step || 1 });
        ctrl.value = val == null ? '' : val;
        ctrl.addEventListener('input', function () { set(ctrl.value === '' ? '' : Number(ctrl.value)); });
        break;
      case 'range': {
        var out = h('output');
        var rng = h('input', { type: 'range', min: f.min || 0, max: f.max || 100, step: f.step || 1 });
        rng.value = val == null ? (f.default || 0) : val;
        out.textContent = rng.value + (f.unit || '');
        rng.addEventListener('input', function () { out.textContent = rng.value + (f.unit || ''); set(Number(rng.value)); });
        ctrl = h('div', { class: 'range-row' }, [rng, out]);
        break;
      }
      case 'select':
        ctrl = h('select');
        (f.options || []).forEach(function (o) { ctrl.appendChild(h('option', { value: o[0], text: o[1] })); });
        ctrl.value = val == null ? (f.default != null ? String(f.default) : (f.options[0] ? f.options[0][0] : '')) : String(val);
        ctrl.addEventListener('change', function () { set(ctrl.value); });
        break;
      case 'checkbox': {
        var cb = h('input', { type: 'checkbox' });
        cb.checked = val === undefined ? !!f.default : !!val;
        cb.addEventListener('change', function () { set(cb.checked); });
        ctrl = h('label', { class: 'check' }, [cb, h('span', { text: f.label || '' })]);
        break;
      }
      case 'color':
        ctrl = h('input', { type: 'color' });
        ctrl.value = val || f.default || '#000000';
        ctrl.addEventListener('input', function () { set(ctrl.value); });
        break;
      case 'richtext':
        ctrl = richtextUI(val, set, f);
        break;
      case 'image':
        ctrl = imageUI(val, set);
        break;
      case 'images':
        ctrl = galleryUI(data, f, onChange);
        break;
      case 'file':
        ctrl = fileUI(val, set, f);
        break;
      case 'repeater':
        ctrl = repeaterUI(data, f, onChange);
        break;
      case 'columns':
        ctrl = columnsUI(data);
        break;
      default:
        ctrl = h('div', { class: 'muted small', text: 'Unbekannter Feldtyp: ' + f.type });
    }
    box.appendChild(ctrl);
    if (f.help) box.appendChild(h('small', { text: f.help }));
    return box;
  }

  /* Rich-Text */
  try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* alt */ }
  function richtextUI(val, set, f) {
    var area = h('div', { class: 'rt-area', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'data-placeholder': f.placeholder || 'Text eingeben …' });
    area.innerHTML = val || '';
    function sync() {
      var html = area.innerHTML;
      if (/^(<p>)?(<br>)?(<\/p>)?$/i.test(html.trim())) html = '';
      set(html);
    }
    function exec(cmd) {
      area.focus();
      if (cmd === 'link') {
        var url = window.prompt('Link-Adresse eingeben (z. B. /kontakt, https://… oder mailto:…):', '');
        if (url) document.execCommand('createLink', false, url.trim());
      } else if (['h2', 'h3', 'p', 'blockquote'].indexOf(cmd) !== -1) {
        document.execCommand('formatBlock', false, cmd);
      } else {
        document.execCommand(cmd, false, null);
      }
      sync();
      updateState();
    }
    var buttons = [
      ['bold', '<b>B</b>', 'Fett (Strg+B)'], ['italic', '<i>I</i>', 'Kursiv (Strg+I)'], ['underline', '<u>U</u>', 'Unterstrichen (Strg+U)'], ['strikeThrough', '<s>S</s>', 'Durchgestrichen'],
      '|', ['h2', 'H2', 'Zwischenüberschrift'], ['h3', 'H3', 'Kleine Überschrift'], ['p', '¶', 'Normaler Absatz'],
      '|', ['insertUnorderedList', '• Liste', 'Aufzählung'], ['insertOrderedList', '1. Liste', 'Nummerierte Liste'], ['blockquote', '❝', 'Zitat'],
      '|', ['link', 'Link', 'Link einfügen (Strg+K)'], ['unlink', 'Link ✕', 'Link entfernen'], ['removeFormat', 'Format ✕', 'Formatierung entfernen']
    ];
    var stateBtns = {};
    var tb = h('div', { class: 'rt-toolbar' });
    buttons.forEach(function (b) {
      if (b === '|') { tb.appendChild(h('span', { class: 'sep' })); return; }
      var btn = h('button', { type: 'button', title: b[2], html: b[1], onmousedown: function (e) { e.preventDefault(); }, onclick: function () { exec(b[0]); } });
      if (['bold', 'italic', 'underline', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList'].indexOf(b[0]) !== -1) stateBtns[b[0]] = btn;
      tb.appendChild(btn);
    });
    function updateState() {
      Object.keys(stateBtns).forEach(function (cmd) {
        var on = false;
        try { on = document.queryCommandState(cmd); } catch (e) { /* egal */ }
        stateBtns[cmd].classList.toggle('is-on', on);
      });
    }
    area.addEventListener('input', sync);
    area.addEventListener('keyup', updateState);
    area.addEventListener('mouseup', updateState);
    area.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); exec('link'); }
    });
    area.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text/plain');
      e.preventDefault();
      var paras = text.replace(/\r/g, '').split(/\n{2,}/);
      if (paras.length > 1) {
        var html = paras.map(function (p) {
          var d = document.createElement('div'); d.textContent = p; return '<p>' + d.innerHTML.replace(/\n/g, '<br>') + '</p>';
        }).join('');
        document.execCommand('insertHTML', false, html);
      } else {
        document.execCommand('insertText', false, text);
      }
      sync();
    });
    return h('div', { class: 'rt-wrap' }, [tb, area]);
  }

  /* Bild */
  function imageUI(val, set) {
    var v = val && typeof val === 'object' ? val : (val ? { src: val } : null);
    var thumb = h('button', { type: 'button', class: 'bs-img-thumb', title: 'Bild wählen' });
    var chooseBtn = h('button', { type: 'button', class: 'btn btn-secondary btn-sm' });
    var removeBtn = h('button', { type: 'button', class: 'btn btn-link btn-sm', text: 'Entfernen' });
    function paint() {
      var has = v && v.src;
      thumb.style.backgroundImage = has ? 'url("' + mediaUrl(v.src).replace(/"/g, '%22') + '")' : '';
      thumb.innerHTML = has ? '' : IMG_ICON;
      chooseBtn.textContent = has ? 'Anderes Bild' : 'Bild wählen';
      removeBtn.hidden = !has;
    }
    function choose() {
      BSMedia.open({ accept: 'image' }).then(function (sel) {
        if (sel && sel[0]) {
          v = { src: sel[0].src, alt: sel[0].alt || '', w: sel[0].w, h: sel[0].h };
          set(v); paint();
        }
      });
    }
    thumb.addEventListener('click', choose);
    chooseBtn.addEventListener('click', choose);
    removeBtn.addEventListener('click', function () { v = null; set(null); paint(); });
    paint();
    return h('div', { class: 'bs-img' }, [thumb, h('div', { class: 'bs-img-btns' }, [chooseBtn, removeBtn])]);
  }

  /* Galerie */
  function galleryUI(data, f, onChange) {
    if (!Array.isArray(data[f.name])) data[f.name] = [];
    var list = data[f.name];
    var grid = h('div', { class: 'bs-gallery' });
    function render() {
      grid.innerHTML = '';
      list.forEach(function (img, i) {
        grid.appendChild(h('div', { class: 'bs-gallery-item', title: (img.src || '').split('/').pop(), style: { backgroundImage: 'url("' + mediaUrl(img.src).replace(/"/g, '%22') + '")' } }, [
          h('div', { class: 'g-actions' }, [
            h('button', { type: 'button', title: 'Nach vorne', text: '←', onclick: function () { if (i > 0) { list.splice(i - 1, 0, list.splice(i, 1)[0]); render(); onChange(f); } } }),
            h('button', { type: 'button', title: 'Entfernen', text: '✕', onclick: function () { list.splice(i, 1); render(); onChange(f); } }),
            h('button', { type: 'button', title: 'Nach hinten', text: '→', onclick: function () { if (i < list.length - 1) { list.splice(i + 1, 0, list.splice(i, 1)[0]); render(); onChange(f); } } })
          ])
        ]));
      });
    }
    render();
    var add = h('button', { type: 'button', class: 'btn btn-secondary btn-sm', text: '+ Bilder hinzufügen', onclick: function () {
      BSMedia.open({ accept: 'image', multiple: true }).then(function (sel) {
        if (!sel || !sel.length) return;
        sel.forEach(function (s) { list.push({ src: s.src, alt: s.alt || '', w: s.w, h: s.h }); });
        render(); onChange(f);
      });
    } });
    return h('div', {}, [grid, add]);
  }

  /* Datei / Link */
  function fileUI(val, set, f) {
    var input = h('input', { type: 'text', placeholder: f.placeholder || '' });
    input.value = val || '';
    input.addEventListener('input', function () { set(input.value); });
    var btn = h('button', { type: 'button', class: 'btn btn-secondary btn-sm', text: 'Datei wählen', onclick: function () {
      BSMedia.open({ accept: f.accept || 'any', title: 'Datei auswählen' }).then(function (sel) {
        if (sel && sel[0]) { input.value = sel[0].src; set(sel[0].src); }
      });
    } });
    return h('div', { class: 'with-btn' }, [input, btn]);
  }

  /* Wiederholbare Einträge (Kacheln, FAQ …) */
  function repeaterUI(data, f, onChange) {
    if (!Array.isArray(data[f.name])) data[f.name] = [];
    var items = data[f.name];
    var open = new Set();
    var list = h('div', { class: 'bs-repeater' });
    function label(item, i) {
      var l = f.item_label && item[f.item_label] ? stripTags(item[f.item_label]) : '';
      return (i + 1) + '. ' + (l || 'Eintrag');
    }
    function render() {
      list.innerHTML = '';
      items.forEach(function (item, i) {
        var title = h('strong', { text: label(item, i) });
        var box = h('div', { class: 'bs-rep-item' + (open.has(item) ? '' : ' is-collapsed') });
        var headEl = h('div', { class: 'bs-rep-head', onclick: function (e) {
          if (e.target.closest('button')) return;
          if (open.has(item)) open.delete(item); else open.add(item);
          box.classList.toggle('is-collapsed');
        } }, [
          title,
          iconBtn('↑', 'Nach oben', i === 0, function () { items.splice(i - 1, 0, items.splice(i, 1)[0]); render(); onChange(f); }),
          iconBtn('↓', 'Nach unten', i === items.length - 1, function () { items.splice(i + 1, 0, items.splice(i, 1)[0]); render(); onChange(f); }),
          iconBtn('⧉', 'Duplizieren', false, function () { var c = clone(item); items.splice(i + 1, 0, c); open.add(c); render(); onChange(f); }),
          iconBtn('✕', 'Entfernen', false, function () { items.splice(i, 1); render(); onChange(f); }, 'danger')
        ]);
        var bodyEl = h('div', { class: 'bs-rep-body' }, [fieldsUI(f.fields, item, function (sub) {
          if (sub && sub.name === f.item_label) title.textContent = label(item, i);
          onChange(f);
        })]);
        box.appendChild(headEl);
        box.appendChild(bodyEl);
        list.appendChild(box);
      });
    }
    render();
    var add = h('button', { type: 'button', class: 'btn btn-secondary btn-sm', text: '+ ' + (f.add_label || 'Eintrag hinzufügen'), onclick: function () {
      var item = defaultsFor(f.fields);
      items.push(item); open.add(item); render(); onChange(f);
      var last = list.lastElementChild;
      if (last) { var inp = last.querySelector('input, textarea'); if (inp) inp.focus(); }
    } });
    return h('div', {}, [list, add]);
  }

  /* Spalten */
  function columnsUI(data) {
    ensureColumns(data);
    var grid = h('div', { class: 'bs-columns', style: { gridTemplateColumns: 'repeat(auto-fit, minmax(230px, 1fr))' } });
    data.columns.forEach(function (col, ci) {
      grid.appendChild(h('div', { class: 'bs-column' }, [
        h('div', { class: 'bs-column-label', text: 'Spalte ' + (ci + 1) }),
        renderList(col.blocks, true)
      ]));
    });
    return grid;
  }

  /* Aktionen ---------------------------------------------------------------------- */
  function insert(list, index, type) {
    var b = newBlock(type);
    list.splice(index, 0, b);
    markDirty();
    renderAll(b.id);
  }
  function move(list, i, dir) {
    var j = i + dir;
    if (j < 0 || j >= list.length) return;
    var tmp = list[i]; list[i] = list[j]; list[j] = tmp;
    markDirty();
    renderAll();
  }
  function duplicate(list, i) {
    var c = clone(list[i]);
    reId(c);
    list.splice(i + 1, 0, c);
    markDirty();
    renderAll(c.id);
  }
  function removeBlock(list, i) {
    var b = list.splice(i, 1)[0];
    markDirty();
    renderAll();
    var t = TYPES[b.type];
    var note = h('div', { class: 'toast', role: 'status' }, [
      '„' + (t ? t.label : b.type) + '“ gelöscht. ',
      h('button', { type: 'button', class: 'btn btn-sm btn-secondary', style: { marginLeft: '8px' }, text: 'Rückgängig', onclick: function () {
        list.splice(Math.min(i, list.length), 0, b);
        note.remove();
        markDirty();
        renderAll(b.id);
      } })
    ]);
    document.querySelectorAll('.toast').forEach(function (x) { x.remove(); });
    document.body.appendChild(note);
    setTimeout(function () { note.remove(); }, 6000);
  }
  /* Wiederverwendbare Abschnitte -------------------------------------------------- */
  function sectionRequest(params, data) {
    var url = CFG.sectionApi + '&' + Object.keys(params).map(function (k) { return k + '=' + encodeURIComponent(params[k]); }).join('&');
    var opts = { credentials: 'same-origin' };
    if (data) {
      var fd = new FormData();
      fd.append('_csrf', BS.csrf);
      Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
      opts.method = 'POST';
      opts.body = fd;
    }
    return fetch(url, opts).then(function (r) {
      return r.json().catch(function () { return { error: 'Serverfehler (' + r.status + ')' }; });
    }, function () { return { error: 'Keine Verbindung zum Server.' }; });
  }
  function setSectionOptions(pairs) {
    var t = TYPES.section;
    if (!t || !Array.isArray(pairs)) return;
    (t.fields || []).forEach(function (f) { if (f.name === 'section') f.options = pairs; });
  }
  function saveAsSection(list, i) {
    var blk = list[i];
    var name = window.prompt('Diesen Block als Abschnitt speichern, um ihn auf mehreren Seiten zu verwenden.\n\nName des Abschnitts (nur für dich sichtbar), z. B. „Öffnungszeiten“:', '');
    if (name === null) return;
    sectionRequest({ api: 'create' }, { name: name, blocks: JSON.stringify([blk]) }).then(function (res) {
      if (res.error) { toast(res.error, true); return; }
      setSectionOptions(res.options);
      var nb = { id: uid(), type: 'section', data: { section: String(res.id) } };
      list[i] = nb;
      markDirty();
      renderAll(nb.id);
      toast('Abschnitt „' + res.title + '“ gespeichert und hier eingebunden. Speichere jetzt die Seite.');
    });
  }
  function detachSection(list, i) {
    var blk = list[i];
    var sid = blk.data && blk.data.section;
    if (!sid) { toast('Bitte zuerst einen Abschnitt wählen.', true); return; }
    if (!window.confirm('Abschnitt hier lösen?\n\nSeine Blöcke werden in diese Seite kopiert und lassen sich dann einzeln bearbeiten. Spätere Änderungen am Abschnitt wirken sich hier nicht mehr aus.')) return;
    sectionRequest({ api: 'get', id: sid }).then(function (res) {
      if (res.error) { toast(res.error, true); return; }
      var blocks = (res.blocks || []).map(function (b) { var c = clone(b); reId(c); return c; });
      list.splice.apply(list, [i, 1].concat(blocks));
      markDirty();
      renderAll(blocks.length ? blocks[0].id : null);
      toast(blocks.length ? 'Abschnitt gelöst – die Blöcke stehen jetzt direkt in dieser Seite.' : 'Der Abschnitt war leer.');
    });
  }

  function focusBlock(id, fieldName) {
    var card = root.querySelector('[data-id="' + id + '"]');
    if (!card) return;
    collapsed.delete(id);
    card.classList.remove('is-collapsed');
    var p = card.parentElement ? card.parentElement.closest('.bs-block.is-collapsed') : null;
    while (p) {
      collapsed.delete(p.getAttribute('data-id'));
      p.classList.remove('is-collapsed');
      p = p.parentElement ? p.parentElement.closest('.bs-block.is-collapsed') : null;
    }
    var r = card.getBoundingClientRect();
    if (r.top < 70 || r.bottom > window.innerHeight) card.scrollIntoView({ block: 'center', behavior: 'smooth' });
    var sel = 'input:not([type=hidden]):not([type=checkbox]), textarea, [contenteditable], button';
    var body = card.querySelector('.bs-block-body');
    var field = fieldName && body ? body.querySelector('[data-field="' + fieldName + '"]') : null;
    field = field ? field.querySelector(sel) : null;
    if (field) {
      card.classList.add('is-flash');
      setTimeout(function () { card.classList.remove('is-flash'); }, 1200);
    }
    if (!field) field = card.querySelector('.bs-block-body input:not([type=hidden]):not([type=checkbox]), .bs-block-body textarea, .bs-block-body [contenteditable]');
    if (field) setTimeout(function () { field.focus({ preventScroll: true }); }, 50);
  }

  /* Block-Auswahl ----------------------------------------------------------------- */
  var picker = null;
  function closePicker() {
    if (picker) { picker.remove(); picker = null; }
    document.removeEventListener('mousedown', outsidePicker);
  }
  function outsidePicker(e) { if (picker && !picker.contains(e.target)) closePicker(); }
  function openPicker(anchor, list, index, nested) {
    closePicker();
    var types = CFG.blockTypes.filter(function (t) { return !t.locked && (!nested || t.nestable); });
    var search = h('input', { type: 'search', placeholder: 'Block suchen …', 'aria-label': 'Block suchen' });
    var content = h('div');
    function renderTypes(q) {
      content.innerHTML = '';
      var cats = CFG.categories || {};
      var keys = Object.keys(cats).concat(['__other']);
      var found = 0;
      keys.forEach(function (cat) {
        var inCat = types.filter(function (t) {
          var match = cat === '__other' ? !cats[t.category] : t.category === cat;
          return match && (!q || (t.label + ' ' + (t.description || '') + ' ' + t.type).toLowerCase().indexOf(q) !== -1);
        });
        if (!inCat.length) return;
        found += inCat.length;
        content.appendChild(h('h4', { text: cat === '__other' ? 'Weitere' : cats[cat] }));
        var grid = h('div', { class: 'bs-picker-grid' });
        inCat.forEach(function (t) {
          grid.appendChild(h('button', { type: 'button', title: t.description || t.label, onclick: function () { closePicker(); insert(list, index, t.type); } }, [
            h('span', { class: 'pi', html: t.icon }), t.label
          ]));
        });
        content.appendChild(grid);
      });
      if (!found) content.appendChild(h('div', { class: 'bs-picker-none', text: 'Kein passender Block gefunden.' }));
      var first = content.querySelector('.bs-picker-grid button');
      if (first && q) first.classList.add('is-focus');
    }
    search.addEventListener('input', function () { renderTypes(search.value.trim().toLowerCase()); });
    search.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); var b = content.querySelector('.bs-picker-grid button'); if (b) b.click(); }
      if (e.key === 'Escape') closePicker();
    });
    picker = h('div', { class: 'bs-picker', role: 'dialog', 'aria-label': 'Block hinzufügen' }, [search, content]);
    document.body.appendChild(picker);
    renderTypes('');
    var r = anchor.getBoundingClientRect();
    var ph = picker.offsetHeight;
    var pw = picker.offsetWidth;
    var top = r.bottom + 6;
    if (top + ph > window.innerHeight - 10) top = Math.max(10, r.top - ph - 6);
    var left = Math.min(Math.max(10, r.left + r.width / 2 - pw / 2), window.innerWidth - pw - 10);
    picker.style.top = top + 'px';
    picker.style.left = left + 'px';
    search.focus();
    setTimeout(function () { document.addEventListener('mousedown', outsidePicker); }, 0);
  }
  window.addEventListener('resize', closePicker);
  window.addEventListener('scroll', function () { if (picker && !picker.contains(document.activeElement)) closePicker(); }, true);

  /* Vorschau ---------------------------------------------------------------------- */
  var pane = document.getElementById('preview-pane');
  var frame = document.getElementById('preview-frame');
  var statusEl = document.getElementById('preview-status');
  var toggleBtn = document.getElementById('preview-toggle');
  var previewOpen = false;
  var previewTimer = null;
  var previewReq = 0;

  function schedulePreview() {
    if (!previewOpen) return;
    clearTimeout(previewTimer);
    statusEl.textContent = 'Änderungen …';
    previewTimer = setTimeout(refreshPreview, 650);
  }
  function refreshPreview() {
    var fd = new FormData();
    fd.append('_csrf', BS.csrf);
    fd.append('id', CFG.postId);
    fd.append('type', CFG.type);
    fd.append('title', titleInput.value);
    fd.append('content', JSON.stringify(doc));
    fd.append('template', form.elements.template ? form.elements.template.value : 'default');
    fd.append('excerpt', form.elements.excerpt ? form.elements.excerpt.value : '');
    fd.append('featured_image', form.elements.featured_image ? form.elements.featured_image.value : '');
    statusEl.textContent = 'Aktualisiere …';
    var req = ++previewReq;
    fetch(CFG.previewUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        if (req !== previewReq) return;
        var y = 0;
        try { y = frame.contentWindow.scrollY || 0; } catch (e) { /* egal */ }
        frame.onload = function () {
          try { frame.contentWindow.scrollTo(0, y); } catch (e) { /* egal */ }
          statusEl.textContent = 'Vorschau ist aktuell';
        };
        frame.srcdoc = html;
      })
      .catch(function () { statusEl.textContent = 'Vorschau konnte nicht geladen werden.'; });
  }
  function setPreview(open) {
    previewOpen = open;
    document.body.classList.toggle('preview-open', open);
    pane.hidden = !open;
    toggleBtn.setAttribute('aria-pressed', open ? 'true' : 'false');
    toggleBtn.classList.toggle('btn-primary', open);
    toggleBtn.classList.toggle('btn-secondary', !open);
    if (open) refreshPreview();
    try { localStorage.setItem('bs-preview', open ? '1' : '0'); } catch (e) { /* egal */ }
  }
  toggleBtn.addEventListener('click', function () { setPreview(!previewOpen); });
  document.getElementById('preview-close').addEventListener('click', function () { setPreview(false); });
  pane.querySelectorAll('[data-device]').forEach(function (b) {
    b.addEventListener('click', function () {
      pane.querySelectorAll('[data-device]').forEach(function (x) { x.classList.toggle('is-active', x === b); });
      var stage = pane.querySelector('.preview-stage');
      stage.classList.remove('dev-tablet', 'dev-mobile');
      if (b.dataset.device !== 'desktop') stage.classList.add('dev-' + b.dataset.device);
    });
  });

  /* Speichern --------------------------------------------------------------------- */
  function prepare() {
    contentInput.value = JSON.stringify(doc);
    dirty = false;
  }
  form.addEventListener('submit', prepare);
  form.addEventListener('input', function (e) { if (!root.contains(e.target)) markDirty(); });
  form.addEventListener('change', function (e) { if (!root.contains(e.target)) markDirty(); });
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      if (form.requestSubmit) form.requestSubmit(); else { prepare(); form.submit(); }
    }
  });
  window.addEventListener('beforeunload', function (e) {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });
  titleInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      if (!doc.length) insert(doc, 0, TYPES.text ? 'text' : CFG.blockTypes[0].type);
    }
  });

  var meta = document.getElementById('meta_description');
  var metaCount = document.getElementById('meta-count');
  if (meta && metaCount) meta.addEventListener('input', function () { metaCount.textContent = meta.value.length; });

  /* Link-Vorschläge für URL-Felder */
  var dl = h('datalist', { id: 'bs-links' });
  (CFG.links || []).forEach(function (l) { dl.appendChild(h('option', { value: l[0], label: l[1] }, [l[1]])); });
  document.body.appendChild(dl);

  /* Für die Hinweise neben dem Editor */
  window.BSEditor = {
    doc: function () { return doc; },
    types: TYPES,
    focusBlock: focusBlock
  };

  renderAll();
  if (!CFG.postId) titleInput.focus();
  try { if (localStorage.getItem('bs-preview') === '1' && window.innerWidth > 1100) setPreview(true); } catch (e) { /* egal */ }
})();
