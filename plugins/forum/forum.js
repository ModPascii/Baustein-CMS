/* Forum – kleine Helfer im Browser. Alles funktioniert auch ohne JavaScript. */
(function () {
  'use strict';

  /* Formatier-Knöpfe über dem Eingabefeld ------------------------------------ */
  function replaceSel(ta, before, after, placeholder) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
    var sel = v.slice(s, e) || placeholder || '';
    ta.focus();
    ta.setRangeText(before + sel + after, s, e, 'end');
    if (!v.slice(s, e) && placeholder) {
      ta.setSelectionRange(s + before.length, s + before.length + sel.length);
    }
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function prefixLines(ta, prefix) {
    var v = ta.value, s = ta.selectionStart, e = ta.selectionEnd;
    var start = v.lastIndexOf('\n', s - 1) + 1;
    var block = v.slice(start, e) || '';
    var lines = block.split('\n').map(function (l, i) {
      return (typeof prefix === 'function' ? prefix(i) : prefix) + l;
    });
    ta.focus();
    ta.setRangeText(lines.join('\n'), start, e, 'end');
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  }

  var formats = {
    bold: function (ta) { replaceSel(ta, '**', '**', 'fetter Text'); },
    italic: function (ta) { replaceSel(ta, '*', '*', 'kursiver Text'); },
    quote: function (ta) { prefixLines(ta, '> '); },
    list: function (ta) { prefixLines(ta, '- '); },
    code: function (ta) {
      var sel = ta.value.slice(ta.selectionStart, ta.selectionEnd);
      if (sel.indexOf('\n') > -1) { replaceSel(ta, '```\n', '\n```'); } else { replaceSel(ta, '`', '`', 'Code'); }
    },
    link: function (ta) {
      var s = ta.selectionStart, sel = ta.value.slice(s, ta.selectionEnd);
      if (/^https?:\/\/\S+$/.test(sel)) { replaceSel(ta, '[Linktext](', ')'); ta.setSelectionRange(s + 1, s + 9); return; }
      replaceSel(ta, '[', '](https://)', 'Linktext');
      var end = s + 1 + (sel || 'Linktext').length + 2;
      ta.setSelectionRange(end, end + 8);
    }
  };

  document.querySelectorAll('.bsf-tools').forEach(function (bar) {
    var ta = document.getElementById(bar.getAttribute('aria-controls'));
    if (!ta || typeof ta.setRangeText !== 'function') { return; }
    bar.hidden = false;
    bar.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-fmt]');
      if (b && formats[b.dataset.fmt]) { formats[b.dataset.fmt](ta); }
    });
  });

  /* Strg/Cmd + Enter schickt ab --------------------------------------------- */
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey) && ev.target.matches('.bsf-editor textarea')) {
      var f = ev.target.form;
      if (f) { ev.preventDefault(); if (f.requestSubmit) { f.requestSubmit(); } else { f.submit(); } }
    }
    if (ev.key === 'Escape') { closePops(); }
  });

  /* Sicherheitsabfragen und doppeltes Absenden ------------------------------- */
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f.closest || !f.closest('.bsf, .bsf-header')) { return; }
    var msg = f.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); return; }
    if (f.classList.contains('bsf-like')) { return; }
    var btn = f.querySelector('button[type="submit"], button:not([type])');
    if (btn && f.method.toLowerCase() === 'post') {
      setTimeout(function () { btn.disabled = true; }, 0);
    }
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('.bsf button[disabled]').forEach(function (b) { b.disabled = false; });
  });

  /* Gefällt mir – ohne die Seite neu zu laden ------------------------------- */
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f.classList || !f.classList.contains('bsf-like') || !window.fetch || ev.defaultPrevented) { return; }
    ev.preventDefault();
    var btn = f.querySelector('.bsf-act');
    btn.disabled = true;
    fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
      .then(function (d) {
        btn.disabled = false;
        if (typeof d.liked !== 'boolean') { return; }
        btn.setAttribute('aria-pressed', d.liked ? 'true' : 'false');
        var n = btn.querySelector('.bsf-like-n');
        if (n) { n.textContent = d.count > 0 ? String(d.count) : ''; }
        if (d.liked) { f.classList.remove('is-bump'); void f.offsetWidth; f.classList.add('is-bump'); }
      })
      .catch(function () { btn.disabled = false; HTMLFormElement.prototype.submit.call(f); });
  });

  /* Zitieren ------------------------------------------------------------------ */
  function inlineText(el) {
    var c = el.cloneNode(true);
    c.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
    return c.textContent.trim();
  }

  function postText(body) {
    var out = [];
    Array.prototype.forEach.call(body.children, function (el) {
      var t = el.tagName;
      if (t === 'BLOCKQUOTE') { return; }
      if (t === 'UL' || t === 'OL') {
        out.push(Array.prototype.map.call(el.children, function (li, i) {
          return (t === 'OL' ? (i + 1) + '. ' : '- ') + inlineText(li);
        }).join('\n'));
      } else if (t === 'PRE') {
        out.push('```\n' + el.textContent.replace(/\n$/, '') + '\n```');
      } else {
        out.push(inlineText(el));
      }
    });
    return out.join('\n\n').trim();
  }

  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('.bsf-quote');
    if (!a) { return; }
    var ta = document.getElementById('bsf-body');
    var post = a.closest('.bsf-post');
    var body = post && post.querySelector('.bsf-body');
    if (!ta || !body) { return; } // ohne Antwortfeld: normaler Link
    ev.preventDefault();
    var text = '';
    var sel = window.getSelection ? window.getSelection() : null;
    if (sel && !sel.isCollapsed && body.contains(sel.anchorNode) && body.contains(sel.focusNode)) {
      text = sel.toString().trim();
    }
    if (!text) { text = postText(body); }
    if (text.length > 1500) { text = text.slice(0, 1500).replace(/\s+\S*$/, '') + ' …'; }
    var q = '> **' + (a.getAttribute('data-author') || '') + '** schrieb:\n> ' + text.replace(/\n/g, '\n> ') + '\n\n';
    var cur = ta.value.replace(/\s+$/, '');
    ta.value = (cur ? cur + '\n\n' : '') + q;
    ta.dispatchEvent(new Event('input', { bubbles: true }));
    var reply = document.getElementById('antworten');
    if (reply) { reply.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' }); }
    ta.focus({ preventScroll: true });
    ta.setSelectionRange(ta.value.length, ta.value.length);
  });

  /* Aufklapp-Menüs schließen, wenn man daneben klickt ------------------------ */
  function closePops(except) {
    document.querySelectorAll('details.bsf-pop[open]').forEach(function (d) {
      if (d !== except) { d.removeAttribute('open'); }
    });
  }
  document.addEventListener('click', function (ev) {
    closePops(ev.target.closest('details.bsf-pop'));
  });
  document.querySelectorAll('details.bsf-pop').forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (!d.open) { return; }
      var f = d.querySelector('textarea, select');
      if (f && f.tagName === 'TEXTAREA') { f.focus(); }
    });
  });

  /* Passwort anzeigen --------------------------------------------------------- */
  document.querySelectorAll('.bsf-pwtoggle').forEach(function (b) {
    var input = document.getElementById(b.getAttribute('aria-controls'));
    if (!input) { return; }
    b.hidden = false;
    b.setAttribute('aria-pressed', 'false');
    b.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      b.textContent = show ? 'Verbergen' : 'Anzeigen';
      b.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  });
})();
