/* Baustein CMS – Verwaltungsbereich: allgemeine Funktionen und Mediathek */
(function () {
  'use strict';
  var BS = window.BS || {};

  /* Hilfsfunktionen ----------------------------------------------------- */
  function h(tag, attrs, children) {
    var el = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        var v = attrs[k];
        if (v === null || v === undefined || v === false) return;
        if (k === 'class') el.className = v;
        else if (k === 'text') el.textContent = v;
        else if (k === 'html') el.innerHTML = v;
        else if (k.slice(0, 2) === 'on' && typeof v === 'function') el.addEventListener(k.slice(2), v);
        else if (k === 'style' && typeof v === 'object') Object.assign(el.style, v);
        else el.setAttribute(k, v === true ? '' : v);
      });
    }
    (children || []).forEach(function (c) {
      if (c === null || c === undefined || c === false) return;
      el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    });
    return el;
  }

  function toast(msg, isError) {
    var t = h('div', { class: 'toast' + (isError ? ' is-error' : ''), role: 'status', text: msg });
    document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, isError ? 5000 : 2200);
  }

  function apiUrl(params) {
    var q = Object.keys(params).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
    return BS.mediaApi + (BS.mediaApi.indexOf('?') === -1 ? '?' : '&') + q;
  }

  function postApi(action, data) {
    var fd = new FormData();
    fd.append('_csrf', BS.csrf);
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(apiUrl({ api: action }), { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { error: 'Serverfehler (' + r.status + ')' }; }); });
  }

  function formatSize(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
    return Math.round(bytes / 1024) + ' KB';
  }

  window.BSUtil = { h: h, toast: toast, postApi: postApi };

  /* Sicherheitsabfragen & Dropdowns ------------------------------------- */
  document.addEventListener('submit', function (e) {
    var f = e.target, b = e.submitter;
    // Abfrage am Formular (data-confirm) oder am geklickten Knopf (data-confirm-click)
    var msg = (b && b.dataset && b.dataset.confirmClick) || (f.dataset && f.dataset.confirm);
    if (msg && !window.confirm(msg)) {
      e.preventDefault();
    }
  });
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.dropdown[open]').forEach(function (d) {
      if (!d.contains(e.target)) d.removeAttribute('open');
    });
  });
  /* Mehrfach-Auswahl in Listen (Seiten, Beiträge, Abschnitte) ------------- */
  document.querySelectorAll('form[data-bulk]').forEach(function (form) {
    var boxes = document.querySelectorAll('input[type=checkbox][form="' + form.id + '"]');
    var all = document.querySelector('[data-bulk-all]');
    var count = form.querySelector('.bulk-count');
    var select = form.querySelector('select');
    var button = form.querySelector('button');
    function update() {
      var n = 0;
      boxes.forEach(function (b) { if (b.checked) n++; b.closest('tr').classList.toggle('is-selected', b.checked); });
      count.textContent = n === 0 ? 'Nichts ausgewählt' : (n === 1 ? '1 ausgewählt' : n + ' ausgewählt');
      form.classList.toggle('has-selection', n > 0);
      button.disabled = n === 0 || select.value === '';
      if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
    }
    boxes.forEach(function (b) { b.addEventListener('change', update); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); update(); });
    select.addEventListener('change', update);
    form.addEventListener('submit', function (e) {
      var n = form.querySelector('.bulk-count').textContent;
      if (select.value === 'delete' && !window.confirm(n + ': endgültig löschen? Das kann nicht rückgängig gemacht werden.')) e.preventDefault();
    });
    update();
  });

  /* Hell / Dunkel -------------------------------------------------------- */
  // Die Wahl auch im Browser merken, damit schon die Anmeldeseite passend aussieht
  var htmlEl = document.documentElement;
  try { localStorage.setItem('bs-admin-theme', htmlEl.getAttribute('data-theme') || 'light'); } catch (err) { /* privates Fenster */ }
  document.querySelectorAll('form.theme-toggle').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var next = htmlEl.classList.contains('dark') ? 'light' : 'dark';
      htmlEl.setAttribute('data-theme', next);
      htmlEl.classList.toggle('dark', next === 'dark');
      try { localStorage.setItem('bs-admin-theme', next); } catch (err) { /* privates Fenster */ }
      var radio = document.querySelector('input[name="admin_theme"][value="' + next + '"]');
      if (radio) radio.checked = true;
      var fd = new FormData(form);
      fd.set('theme', next);
      fd.set('js', '1');
      fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error(String(r.status)); })
        .catch(function () { toast('Die Darstellung konnte nicht gespeichert werden. Bitte lade die Seite neu.', true); });
    });
  });

  setTimeout(function () {
    document.querySelectorAll('.content > .notice-success').forEach(function (n) {
      n.style.transition = 'opacity .4s'; n.style.opacity = '0';
      setTimeout(function () { n.remove(); }, 400);
    });
  }, 4000);

  /* Mediathek ------------------------------------------------------------ */
  function MediaLibrary(root, opts) {
    this.root = root;
    this.opts = Object.assign({ mode: 'select', multiple: false, accept: 'any', onChange: null, onPick: null }, opts || {});
    this.items = [];
    this.page = 1;
    this.more = false;
    this.q = '';
    this.selected = [];
    this.active = null;
    this.build();
    this.renderDetail(null);
    this.load(true);
  }

  MediaLibrary.prototype.build = function () {
    var self = this;
    var acceptAttr = this.opts.accept === 'image' ? 'image/*' : (this.opts.accept === 'video' ? 'video/*' : '');
    this.fileInput = h('input', { type: 'file', multiple: true, hidden: true, accept: acceptAttr || null, onchange: function () { self.upload(this.files); this.value = ''; } });
    var searchTimer;
    this.search = h('input', { type: 'search', class: 'ml-search', placeholder: 'Mediathek durchsuchen …', oninput: function () {
      clearTimeout(searchTimer);
      var v = this.value;
      searchTimer = setTimeout(function () { self.q = v; self.load(true); }, 300);
    } });
    this.drop = h('div', { class: 'ml-drop', onclick: function () { self.fileInput.click(); } }, [
      'Dateien hierher ziehen oder ', h('strong', { text: 'vom Computer auswählen' })
    ]);
    this.uploads = h('div', { class: 'ml-uploads' });
    this.grid = h('div', { class: 'ml-grid' });
    this.detail = h('div', { class: 'ml-detail', hidden: true });
    this.body = h('div', { class: 'ml-body' }, [this.grid, this.detail]);
    var top = h('div', { class: 'ml-top' }, [
      this.search,
      BS.canUpload ? h('button', { type: 'button', class: 'btn btn-primary btn-sm', onclick: function () { self.fileInput.click(); } }, ['Hochladen']) : null,
      this.fileInput
    ]);
    this.root.innerHTML = '';
    this.root.appendChild(h('div', { class: 'ml' }, [top, BS.canUpload ? this.drop : null, this.uploads, this.body]));

    ['dragenter', 'dragover'].forEach(function (ev) {
      self.root.addEventListener(ev, function (e) {
        if (!e.dataTransfer || Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') === -1) return;
        e.preventDefault(); self.drop.classList.add('is-over');
      });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      self.root.addEventListener(ev, function (e) {
        if (ev === 'dragleave' && self.root.contains(e.relatedTarget)) return;
        self.drop.classList.remove('is-over');
      });
    });
    this.root.addEventListener('drop', function (e) {
      if (!e.dataTransfer || !e.dataTransfer.files.length) return;
      e.preventDefault();
      self.upload(e.dataTransfer.files);
    });
  };

  MediaLibrary.prototype.load = function (reset) {
    var self = this;
    if (reset) { this.page = 1; this.items = []; }
    fetch(apiUrl({ api: 'list', accept: this.opts.accept, q: this.q, page: this.page }), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        self.items = self.items.concat(data.items || []);
        self.more = !!data.more;
        self.renderGrid();
      })
      .catch(function () { toast('Die Mediathek konnte nicht geladen werden.', true); });
  };

  MediaLibrary.prototype.isSelected = function (item) {
    return this.selected.some(function (s) { return s.id === item.id; });
  };

  MediaLibrary.prototype.renderGrid = function () {
    var self = this;
    this.grid.innerHTML = '';
    if (!this.items.length) {
      this.grid.appendChild(h('div', { class: 'ml-empty', text: this.q ? 'Keine Treffer.' : 'Noch keine Dateien. Lade jetzt die erste hoch!' }));
    }
    this.items.forEach(function (item) {
      var inner = item.image
        ? h('img', { src: item.url, alt: item.alt || '', loading: 'lazy' })
        : h('span', { class: 'ml-file' }, [h('span', {}, [h('b', { text: (item.name.split('.').pop() || '') }), item.name])]);
      var btn = h('button', {
        type: 'button',
        class: 'ml-item' + (self.isSelected(item) ? ' is-selected' : '') + (self.active && self.active.id === item.id && self.opts.mode === 'manage' ? ' is-selected' : ''),
        title: item.name,
        onclick: function () { self.choose(item); },
        ondblclick: function () { if (self.opts.mode === 'select' && self.opts.onPick) { self.selected = [item]; self.opts.onPick(self.selected); } }
      }, [inner]);
      self.grid.appendChild(btn);
    });
    if (this.more) {
      this.grid.appendChild(h('button', { type: 'button', class: 'btn btn-secondary btn-sm ml-more', onclick: function () { self.page++; self.load(false); } }, ['Mehr laden']));
    }
  };

  MediaLibrary.prototype.choose = function (item) {
    if (this.opts.mode === 'select') {
      if (this.opts.multiple) {
        if (this.isSelected(item)) this.selected = this.selected.filter(function (s) { return s.id !== item.id; });
        else this.selected.push(item);
      } else {
        this.selected = [item];
      }
      if (this.opts.onChange) this.opts.onChange(this.selected);
    }
    this.active = item;
    this.renderGrid();
    this.renderDetail(item);
  };

  MediaLibrary.prototype.renderDetail = function (item) {
    var self = this;
    this.detail.innerHTML = '';
    if (!item) {
      // Im Auswahl-Dialog bleibt die Detailspalte stehen, damit das Raster beim ersten Klick nicht springt
      if (this.opts.mode === 'select') {
        this.detail.hidden = false;
        this.body.classList.add('has-detail');
        this.detail.appendChild(h('div', { class: 'ml-detail-empty', text: 'Klicke auf eine Datei, um Details zu sehen und den Alternativtext zu bearbeiten.' }));
      } else {
        this.detail.hidden = true;
        this.body.classList.remove('has-detail');
      }
      return;
    }
    this.detail.hidden = false;
    this.body.classList.add('has-detail');
    var full = location.origin + item.url;
    var alt = h('input', { type: 'text', value: item.alt || '', placeholder: 'Was ist auf dem Bild zu sehen?' });
    alt.addEventListener('change', function () {
      postApi('update', { id: item.id, alt: alt.value }).then(function (res) {
        if (res.error) return toast(res.error, true);
        item.alt = res.item.alt;
        toast('Alternativtext gespeichert.');
      });
    });
    var urlInput = h('input', { type: 'text', value: full, readonly: true, onclick: function () { this.select(); } });
    this.detail.appendChild(h('div', { class: 'ml-detail-img' }, [item.image ? h('img', { src: item.url, alt: '' }) : h('span', { class: 'muted', text: item.mime })]));
    this.detail.appendChild(h('dl', {}, [
      h('dt', { text: 'Datei' }), h('dd', { text: item.name }),
      h('dt', { text: 'Größe' }), h('dd', { text: item.size + (item.w ? ' · ' + item.w + ' × ' + item.h + ' px' : '') }),
      h('dt', { text: 'Hochgeladen' }), h('dd', { text: item.date })
    ]));
    if (item.image) {
      this.detail.appendChild(h('div', { class: 'field' }, [h('label', { text: 'Alternativtext' }), alt]));
    }
    this.detail.appendChild(h('div', { class: 'field' }, [
      h('label', { text: 'Adresse (URL)' }),
      h('div', { class: 'with-btn', style: { display: 'flex', gap: '6px' } }, [urlInput, h('button', { type: 'button', class: 'btn btn-secondary btn-sm', onclick: function () {
        urlInput.select();
        (navigator.clipboard ? navigator.clipboard.writeText(full) : Promise.reject()).then(function () { toast('Adresse kopiert.'); }, function () { document.execCommand('copy'); toast('Adresse kopiert.'); });
      } }, ['Kopieren'])])
    ]));
    var editBtn = item.editable && window.BSImageEditor ? h('button', { type: 'button', class: 'btn btn-secondary btn-sm', onclick: function () {
      window.BSImageEditor.open(item, { onSaved: function (saved, asCopy) { self.edited(item, saved, asCopy); } });
    } }, ['Zuschneiden & drehen']) : null;
    var delBtn = h('button', { type: 'button', class: 'btn btn-ghost btn-sm danger', onclick: function () {
      if (!window.confirm('„' + item.name + '“ endgültig löschen?\nFalls die Datei auf einer Seite verwendet wird, fehlt sie dort danach.')) return;
      postApi('delete', { id: item.id }).then(function (res) {
        if (res.error) return toast(res.error, true);
        self.items = self.items.filter(function (i) { return i.id !== item.id; });
        self.selected = self.selected.filter(function (i) { return i.id !== item.id; });
        if (self.opts.onChange) self.opts.onChange(self.selected);
        self.active = null;
        self.renderDetail(null);
        self.renderGrid();
        toast('Datei gelöscht.');
      });
    } }, ['Endgültig löschen']);
    this.detail.appendChild(h('div', { class: 'ml-detail-actions' }, [editBtn, delBtn]));
  };

  // Nach dem Bearbeiten: Bild ersetzen oder die Kopie vorne einfügen und auswählen
  MediaLibrary.prototype.edited = function (item, saved, asCopy) {
    var self = this;
    if (asCopy) {
      this.items.unshift(saved);
    } else {
      this.items = this.items.map(function (i) { return i.id === saved.id ? saved : i; });
    }
    var wasSelected = this.selected.some(function (s) { return s.id === item.id; });
    if (this.opts.mode === 'select') {
      if (asCopy) {
        this.selected = this.opts.multiple ? this.selected.concat([saved]) : [saved];
      } else if (wasSelected) {
        this.selected = this.selected.map(function (s) { return s.id === saved.id ? saved : s; });
      }
      if (this.opts.onChange) this.opts.onChange(this.selected);
    }
    this.active = saved;
    this.renderGrid();
    this.renderDetail(saved);
    if (asCopy) {
      var first = self.grid.querySelector('.ml-item');
      if (first) first.scrollIntoView({ block: 'nearest' });
    }
  };

  MediaLibrary.prototype.upload = function (files) {
    var self = this;
    Array.prototype.forEach.call(files, function (file) {
      var bar = h('i');
      var row = h('div', { class: 'ml-upload-row' }, [h('span', { text: file.name }), h('div', { class: 'ml-bar' }, [bar])]);
      self.uploads.appendChild(row);
      if (BS.uploadMax && file.size > BS.uploadMax) {
        row.classList.add('is-error');
        row.lastChild.replaceWith(h('span', { text: 'Zu groß (' + formatSize(file.size) + ', max. ' + formatSize(BS.uploadMax) + ')' }));
        setTimeout(function () { row.remove(); }, 8000);
        return;
      }
      var fd = new FormData();
      fd.append('_csrf', BS.csrf);
      fd.append('file', file);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', apiUrl({ api: 'upload' }));
      xhr.upload.onprogress = function (e) { if (e.lengthComputable) bar.style.width = (e.loaded / e.total * 100) + '%'; };
      xhr.onload = function () {
        var res;
        try { res = JSON.parse(xhr.responseText); } catch (e) { res = { error: 'Serverfehler (' + xhr.status + ')' }; }
        if (res.error || !res.item) {
          row.classList.add('is-error');
          row.lastChild.replaceWith(h('span', { text: res.error || 'Fehler' }));
          setTimeout(function () { row.remove(); }, 8000);
          return;
        }
        row.remove();
        var item = res.item;
        var ok = self.opts.accept === 'any' || (self.opts.accept === 'image' && item.image) || (self.opts.accept === 'video' && item.mime.indexOf('video/') === 0);
        if (ok) {
          self.items.unshift(item);
          if (self.opts.mode === 'select') {
            if (self.opts.multiple) self.selected.push(item); else self.selected = [item];
            if (self.opts.onChange) self.opts.onChange(self.selected);
          }
          self.active = item;
          self.renderGrid();
          self.renderDetail(item);
        } else {
          toast('Hochgeladen – passt aber nicht zu diesem Feld.', true);
        }
      };
      xhr.onerror = function () { row.classList.add('is-error'); row.lastChild.replaceWith(h('span', { text: 'Verbindungsfehler' })); };
      xhr.send(fd);
    });
  };

  /* Mediathek als Dialog ------------------------------------------------------ */
  function openMedia(opts) {
    opts = Object.assign({ multiple: false, accept: 'image', title: '' }, opts || {});
    return new Promise(function (resolve) {
      var selection = [];
      var info = h('span', { class: 'sel-info' });
      var chooseBtn = h('button', { type: 'button', class: 'btn btn-primary', disabled: true }, [opts.multiple ? 'Auswählen' : 'Verwenden']);
      var body = h('div', { class: 'modal-body' });
      var backdrop;
      function close(result) {
        document.removeEventListener('keydown', onKey);
        backdrop.remove();
        resolve(result);
      }
      function onKey(e) { if (e.key === 'Escape') close(null); }
      chooseBtn.addEventListener('click', function () { close(selection.slice()); });
      var title = opts.title || (opts.accept === 'image' ? (opts.multiple ? 'Bilder auswählen' : 'Bild auswählen') : 'Datei auswählen');
      var modal = h('div', { class: 'modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': title }, [
        h('div', { class: 'modal-head' }, [h('h2', { text: title }), h('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Schließen', onclick: function () { close(null); } }, ['✕'])]),
        body,
        h('div', { class: 'modal-foot' }, [info, h('button', { type: 'button', class: 'btn btn-ghost', onclick: function () { close(null); } }, ['Abbrechen']), chooseBtn])
      ]);
      backdrop = h('div', { class: 'modal-backdrop', onmousedown: function (e) { if (e.target === backdrop) close(null); } }, [modal]);
      document.body.appendChild(backdrop);
      document.addEventListener('keydown', onKey);
      new MediaLibrary(body, {
        mode: 'select', multiple: opts.multiple, accept: opts.accept,
        onChange: function (sel) {
          selection = sel.slice();
          chooseBtn.disabled = !selection.length;
          info.textContent = selection.length ? (selection.length === 1 ? '1 Datei ausgewählt' : selection.length + ' Dateien ausgewählt') : '';
        },
        onPick: function (sel) { close(sel.slice()); }
      });
    });
  }
  window.BSMedia = { open: openMedia, Library: MediaLibrary };

  /* Bild-Auswahl in Formularen (Logo, Beitragsbild …) ------------------------- */
  document.querySelectorAll('.media-input').forEach(function (box) {
    var input = box.querySelector('input[type=hidden]');
    var preview = box.querySelector('.mi-preview');
    var accept = box.dataset.accept || 'image';
    function set(src, url) {
      input.value = src || '';
      box.classList.toggle('has-value', !!src);
      preview.innerHTML = '';
      if (src) preview.appendChild(accept === 'image' ? h('img', { src: url, alt: '' }) : h('span', { text: src.split('/').pop() }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    box.querySelector('.mi-choose').addEventListener('click', function () {
      openMedia({ accept: accept }).then(function (sel) { if (sel && sel[0]) set(sel[0].src, sel[0].url); });
    });
    box.querySelector('.mi-remove').addEventListener('click', function () { set('', ''); });
  });

  /* Medien-Seite ------------------------------------------------------------- */
  var lib = document.getElementById('media-library');
  if (lib) new MediaLibrary(lib, { mode: 'manage', accept: 'any' });
})();
