/* Gaming-Plugin für Baustein CMS: holt den Live-Stand von der eigenen Website */
(function () {
  'use strict';
  var EVERY = 60000;

  function f(root, name) { return root.querySelector('[data-f="' + name + '"]'); }
  function all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function text(el, value) {
    if (!el) return;
    el.textContent = value || '';
    el.hidden = !value;
  }
  function num(n) { return Number(n).toLocaleString('de-DE'); }
  function get(url) {
    return fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
      if (!r.ok) throw new Error(String(r.status));
      return r.json();
    });
  }

  /* Server ------------------------------------------------------------------ */
  function showServer(li, d) {
    var pill = f(li, 'status');
    var on = d.status === 'online';
    var label = { online: 'Online', offline: 'Offline', unknown: 'Status unbekannt', pending: 'Wird geprüft …' }[d.status] || 'Status unbekannt';
    if (pill.textContent !== label) pill.textContent = label;
    pill.classList.toggle('is-online', on);
    pill.classList.toggle('is-offline', d.status === 'offline');
    var box = f(li, 'players');
    box.hidden = !on || d.players === null;
    if (on && d.players !== null) {
      f(li, 'now').textContent = num(d.players);
      f(li, 'max').textContent = d.max ? 'von ' + num(d.max) + ' Spielern' : 'Spieler online';
      f(li, 'bar').style.width = d.max ? Math.min(100, d.players / d.max * 100) + '%' : '0';
    }
    text(f(li, 'motd'), on ? d.motd : '');
    text(f(li, 'version'), on && d.version ? 'Version ' + d.version : '');
    text(f(li, 'map'), on && d.map ? 'Karte ' + d.map : '');
    text(f(li, 'names'), on && d.names && d.names.length ? 'Gerade dabei: ' + d.names.join(', ') : '');
    if (on && /^data:image\/png;base64,[A-Za-z0-9+/=]+$/.test(d.icon || '')) {
      var icon = f(li, 'icon');
      if (!icon.querySelector('img')) {
        var img = document.createElement('img');
        img.alt = '';
        img.src = d.icon;
        icon.textContent = '';
        icon.appendChild(img);
      }
    }
  }
  function loadServer(li, tries) {
    get(li.getAttribute('data-gm-server')).then(function (d) {
      showServer(li, d);
      // Ein anderer Besucher löst die Abfrage gerade aus: gleich noch einmal nachsehen
      if (d.status === 'pending' && tries > 0) setTimeout(function () { loadServer(li, tries - 1); }, 2500);
    }).catch(function () { showServer(li, { status: 'unknown' }); });
  }

  /* Discord ------------------------------------------------------------------ */
  function loadDiscord(box, tries) {
    get(box.getAttribute('data-gm-discord')).then(function (d) {
      if (d.status === 'pending') {
        if (tries > 0) setTimeout(function () { loadDiscord(box, tries - 1); }, 2500);
        return;
      }
      if (d.name && f(box, 'name')) f(box, 'name').textContent = d.name;
      var parts = [];
      if (d.online !== null) parts.push(num(d.online) + ' online');
      if (d.total) parts.push(num(d.total) + ' Mitglieder');
      text(f(box, 'count'), parts.join(' · '));
      var ul = f(box, 'members');
      if (ul) {
        ul.textContent = '';
        (d.members || []).slice(0, 24).forEach(function (m) {
          var li = document.createElement('li');
          li.className = 'is-' + m.status;
          li.textContent = m.name + (m.game ? ' · ' + m.game : '');
          ul.appendChild(li);
        });
        if ((d.members || []).length > 24) {
          var more = document.createElement('li');
          more.className = 'is-more';
          more.textContent = '+ ' + (d.members.length - 24) + ' weitere';
          ul.appendChild(more);
        }
        ul.hidden = !ul.children.length;
      }
      var rooms = f(box, 'rooms');
      if (rooms) {
        rooms.textContent = '';
        (d.channels || []).forEach(function (c) {
          var li = document.createElement('li');
          var who = document.createElement('span');
          li.textContent = c.name + ' ';
          who.textContent = c.members.length ? c.members.join(', ') : 'leer';
          li.appendChild(who);
          rooms.appendChild(li);
        });
        rooms.hidden = !rooms.children.length;
      }
    }).catch(function () {});
  }

  /* Twitch und YouTube -------------------------------------------------------- */
  function player(li, ch, d) {
    var name = li.querySelector('strong').textContent;
    var fr = document.createElement('iframe');
    fr.src = ch.indexOf('twitch:') === 0
      ? 'https://player.twitch.tv/?channel=' + encodeURIComponent(d.embed) + '&parent=' + encodeURIComponent(location.hostname) + '&autoplay=true'
      : 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(d.embed) + '?autoplay=1';
    fr.allow = 'autoplay; fullscreen; picture-in-picture';
    fr.allowFullscreen = true;
    fr.title = 'Stream von ' + name;
    f(li, 'player').appendChild(fr);
    li.classList.add('is-playing');
    f(li, 'watch').hidden = true;
  }
  function showLive(box, live) {
    all('.gm-livebadge', box).forEach(function (a) { a.hidden = !live[a.getAttribute('data-gm-ch')]; });
    if (!box.classList.contains('gm-live')) return;
    var count = 0;
    all('.gm-stream', box).forEach(function (li) {
      var ch = li.getAttribute('data-gm-ch');
      var d = live[ch];
      var playing = li.classList.contains('is-playing');
      if (d) count++;
      li.classList.toggle('is-live', !!d);
      li.hidden = !d && !playing && box.getAttribute('data-offline') !== '1';
      f(li, 'badge').hidden = !d;
      text(f(li, 'title'), d ? d.title : '');
      text(f(li, 'game'), d ? d.game : '');
      f(li, 'viewers').textContent = d && d.viewers !== null ? num(d.viewers) + ' Zuschauer' : '';
      var b = f(li, 'watch');
      b.hidden = !d || playing || box.getAttribute('data-player') !== '1';
      b.onclick = d ? function () { player(li, ch, d); } : null;
    });
    f(box, 'empty').hidden = count > 0;
  }
  function loadLive(boxes) {
    get(boxes[0].getAttribute('data-gm-live')).then(function (d) {
      boxes.forEach(function (b) { showLive(b, d.live || {}); });
    }).catch(function () {});
  }

  /* Adresse kopieren ------------------------------------------------------------ */
  function copy(btn) {
    var value = btn.getAttribute('data-gm-copy');
    var label = btn.querySelector('span');
    function done(ok) {
      label.textContent = ok ? 'Kopiert' : 'Bitte von Hand kopieren';
      setTimeout(function () { label.textContent = 'Kopieren'; }, 2200);
    }
    function old() {
      var t = document.createElement('textarea');
      t.value = value;
      t.style.position = 'fixed';
      t.style.opacity = '0';
      document.body.appendChild(t);
      t.select();
      var ok = false;
      try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
      t.remove();
      btn.focus();
      done(ok);
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(value).then(function () { done(true); }, old);
    } else {
      old();
    }
  }

  function run() {
    all('[data-gm-server]').forEach(function (li) { loadServer(li, 4); });
    all('[data-gm-discord]').forEach(function (b) { loadDiscord(b, 4); });
    var live = all('[data-gm-live]');
    if (live.length) loadLive(live);
  }
  function start() {
    document.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-gm-copy]');
      if (b) copy(b);
    });
    run();
    // Nur nachladen, solange die Seite auch angesehen wird
    setInterval(function () { if (!document.hidden) run(); }, EVERY);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
