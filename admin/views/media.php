<?php
/**
 * Mediathek – Seite und JSON-Schnittstelle für den Editor
 */
defined('CMS') or exit;
require_cap('upload_media');

$api = (string) ($_GET['api'] ?? '');

if ($api !== '') {
    if ($api === 'list') {
        $accept = (string) ($_GET['accept'] ?? 'any');
        $search = trim((string) ($_GET['q'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 60;
        $where = '1 = 1';
        $params = [];
        if ($accept === 'image') {
            $where .= " AND mime LIKE 'image/%'";
        } elseif ($accept === 'video') {
            $where .= " AND mime LIKE 'video/%'";
        }
        if ($search !== '') {
            $where .= " AND (original_name LIKE ? ESCAPE '!' OR alt LIKE ? ESCAPE '!')";
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $rows = q_all("SELECT * FROM {media} WHERE $where ORDER BY id DESC LIMIT " . ($per + 1) . ' OFFSET ' . (($page - 1) * $per), $params);
        $more = count($rows) > $per;
        json_response(['items' => array_map('media_for_js', array_slice($rows, 0, $per)), 'more' => $more]);
    }

    if (!is_post() || !csrf_valid()) {
        json_response(['error' => 'Ungültige Anfrage. Bitte lade die Seite neu.'], 400);
    }

    // Kleinere Bildfassungen für ältere Bilder nachträglich erzeugen (in kleinen Portionen)
    if ($api === 'regen') {
        if (!user_can('manage_settings')) {
            json_response(['error' => 'Keine Berechtigung.'], 403);
        }
        @set_time_limit(120);
        $where = "(mime = 'image/jpeg' OR mime = 'image/png' OR mime = 'image/webp')";
        $total = (int) q_val("SELECT COUNT(*) FROM {media} WHERE $where");
        $offset = max(0, (int) ($_POST['offset'] ?? 0));
        $batch = q_all("SELECT path FROM {media} WHERE $where ORDER BY id LIMIT 8 OFFSET $offset");
        $made = 0;
        foreach ($batch as $m) {
            $made += media_make_sizes((string) $m['path']);
        }
        $next = $offset + count($batch);
        if ($next >= $total) {
            page_cache_clear();
        }
        json_response(['total' => $total, 'next' => $next, 'made' => $made, 'done' => $next >= $total]);
    }

    if ($api === 'upload') {
        if (empty($_FILES['file'])) {
            json_response(['error' => 'Keine Datei empfangen (evtl. zu groß, max. ' . human_filesize(upload_limit_bytes()) . ').'], 400);
        }
        $res = media_handle_upload($_FILES['file']);
        if (is_string($res)) {
            json_response(['error' => $res], 400);
        }
        json_response(['item' => media_for_js($res)]);
    }

    if ($api === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $alt = mb_safe_substr(trim((string) ($_POST['alt'] ?? '')), 500);
        $old = q_one('SELECT path, alt FROM {media} WHERE id = ?', [$id]);
        q('UPDATE {media} SET alt = ? WHERE id = ?', [$alt, $id]);
        if ($old && (string) $old['alt'] !== $alt) {
            media_update_alt((string) $old['path'], (string) $old['alt'], $alt);
        }
        $m = q_one('SELECT * FROM {media} WHERE id = ?', [$id]);
        json_response($m ? ['item' => media_for_js($m)] : ['error' => 'Nicht gefunden.'], $m ? 200 : 404);
    }

    // Bild drehen, spiegeln, zuschneiden
    if ($api === 'edit') {
        $res = media_edit_image(
            (int) ($_POST['id'] ?? 0),
            (int) ($_POST['rotate'] ?? 0),
            ($_POST['flip'] ?? '') === '1',
            ['x' => $_POST['x'] ?? 0, 'y' => $_POST['y'] ?? 0, 'w' => $_POST['w'] ?? 1, 'h' => $_POST['h'] ?? 1],
            ($_POST['copy'] ?? '') === '1'
        );
        if (is_string($res)) {
            json_response(['error' => $res], 400);
        }
        json_response(['item' => media_for_js($res)]);
    }

    if ($api === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        json_response(media_delete($id) ? ['ok' => true] : ['error' => 'Nicht gefunden.'], 200);
    }

    json_response(['error' => 'Unbekannte Aktion.'], 400);
}

admin_header('Medien', 'media');
?>
<div class="card media-page">
  <div id="media-library" data-mode="manage"></div>
</div>
<p class="muted small">Erlaubte Dateitypen: <?= e(implode(', ', array_keys(media_allowed_types()))) ?> · Maximale Dateigröße: <?= e(human_filesize(upload_limit_bytes())) ?>. Große Fotos werden automatisch verkleinert<?= function_exists('imagecreatetruecolor') ? ', und es werden kleinere Fassungen für Handys und Tablets erzeugt' : ' (benötigt die GD-Erweiterung, die auf diesem Server fehlt)' ?>.</p>
<?php if (user_can('manage_settings') && function_exists('imagecreatetruecolor')): ?>
  <div class="regen-box">
    <button type="button" class="btn btn-secondary btn-sm" id="regen-btn">Bildgrößen für alle Bilder neu erzeugen</button>
    <span class="muted small" id="regen-status">Nützlich für Bilder, die vor dem Update hochgeladen wurden, oder nach dem Umschalten von WebP.</span>
  </div>
  <script>
  (function () {
    var btn = document.getElementById('regen-btn'), st = document.getElementById('regen-status'), made = 0;
    function step(offset) {
      var fd = new FormData();
      fd.append('_csrf', window.BS.csrf);
      fd.append('offset', offset);
      fetch(window.BS.mediaApi + '&api=regen', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.error) { st.textContent = res.error; btn.disabled = false; return; }
          made += res.made;
          st.textContent = res.done
            ? 'Fertig: ' + res.total + ' Bilder geprüft, ' + made + ' Fassungen erzeugt.'
            : 'Bitte warten … ' + res.next + ' von ' + res.total + ' Bildern';
          if (!res.done) step(res.next); else btn.disabled = false;
        })
        .catch(function () { st.textContent = 'Abgebrochen – der Server hat nicht geantwortet. Versuche es noch einmal.'; btn.disabled = false; });
    }
    btn.addEventListener('click', function () { btn.disabled = true; made = 0; st.textContent = 'Bitte warten …'; step(0); });
  })();
  </script>
<?php endif; ?>
<?php
admin_footer();
