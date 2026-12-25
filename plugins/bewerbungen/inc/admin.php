<?php
/**
 * Bewerbungen – Verwaltung mit den Reitern Bewerbungen, Stellen und Einstellungen
 */
defined('CMS') or exit;

function bs_bw_admin(): void
{
    bs_bw_install();
    bs_bw_cleanup();
    $tabs = ['liste' => 'Bewerbungen', 'stellen' => 'Stellen', 'einstellungen' => 'Einstellungen'];
    $tab = isset($tabs[$_GET['tab'] ?? '']) ? (string) $_GET['tab'] : 'liste';
    $url = fn (array $q = []) => admin_url('plugin', ['slug' => 'bewerbungen', 'tab' => $tab] + $q);
    echo '<style>.card.bw-a>input[type=hidden]+.card-title{margin-top:0}.bw-a{max-width:820px}.bw-a dl{margin:0;display:grid;gap:14px}.bw-a dt{font-weight:600;font-size:13px;color:var(--muted)}.bw-a dd{margin:2px 0 0;white-space:pre-line;overflow-wrap:anywhere}'
        . '.bw-q{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr) auto auto;gap:8px 12px;align-items:center;padding:12px 0;border-bottom:1px solid var(--line)}.bw-q .bw-opts{grid-column:1/-1}.bw-q .check{margin:0}'
        . '@media (max-width:760px){.bw-q{grid-template-columns:1fr}}</style>';
    echo '<div class="toolbar"><nav class="tabs">';
    foreach ($tabs as $k => $label) {
        echo '<a href="' . e(admin_url('plugin', ['slug' => 'bewerbungen', 'tab' => $k])) . '" class="' . ($k === $tab ? 'is-active' : '') . '">' . e($label) . '</a>';
    }
    echo '</nav>' . ($tab === 'stellen' && !isset($_GET['neu']) && !isset($_GET['edit']) ? '<a class="btn btn-primary" href="' . e($url(['neu' => 1])) . '">+ Neue Stelle</a>' : '') . '</div>';
    ['liste' => 'bs_bw_admin_list', 'stellen' => 'bs_bw_admin_jobs', 'einstellungen' => 'bs_bw_admin_opts'][$tab]($url);
}

function bs_bw_badge(string $status): string
{
    $cls = ['open' => 'badge-scheduled', 'accepted' => 'badge-published', 'rejected' => 'badge-draft'][$status] ?? 'badge-draft';
    return '<span class="badge ' . $cls . '">' . e(bs_bw_statuses()[$status] ?? $status) . '</span>';
}

/* Bewerbungen ------------------------------------------------------------- */
function bs_bw_admin_list(callable $url): void
{
    $a = isset($_GET['id']) ? q_one('SELECT * FROM {bw_applications} WHERE id = ?', [(int) $_GET['id']]) : null;
    if (is_post() && $a) {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete') {
            q('DELETE FROM {bw_applications} WHERE id = ?', [$a['id']]);
            flash('success', 'Die Bewerbung von ' . $a['name'] . ' wurde gelöscht.');
            redirect($url());
        }
        if ($action === 'note') {
            db_update('bw_applications', ['note' => mb_safe_substr(trim((string) ($_POST['note'] ?? '')), 5000)], 'id = ?', [$a['id']]);
            flash('success', 'Die Notiz ist gespeichert.');
            redirect($url(['id' => $a['id']]));
        }
        if ($action === 'reopen') {
            db_update('bw_applications', ['status' => 'open', 'decided_at' => null], 'id = ?', [$a['id']]);
            flash('success', 'Die Bewerbung ist wieder offen.');
            redirect($url(['id' => $a['id']]));
        }
        if (in_array($action, ['accepted', 'rejected'], true) && $a['status'] === 'open') {
            $reply = mb_safe_substr(trim((string) ($_POST['reply'] ?? '')), 5000);
            db_update('bw_applications', ['status' => $action, 'reply' => $reply, 'decided_at' => now()], 'id = ?', [$a['id']]);
            $msg = 'Die Bewerbung von ' . $a['name'] . ' ist ' . ($action === 'accepted' ? 'angenommen' : 'abgelehnt') . '.';
            if (!empty($_POST['mail'])) {
                $r = bs_bw_mail($a, $action === 'accepted' ? 'angenommen' : 'abgelehnt', $reply);
                $r === true ? flash('success', $msg . ' Die E-Mail ist verschickt.') : flash('error', $msg . ' Die E-Mail konnte aber nicht verschickt werden: ' . $r);
            } else {
                flash('success', $msg);
            }
            redirect($url());
        }
    }

    if ($a) {
        $others = (int) q_val('SELECT COUNT(*) FROM {bw_applications} WHERE email = ? AND id <> ?', [$a['email'], $a['id']]);
        ?>
        <p><a href="<?= e($url()) ?>">← Alle Bewerbungen</a></p>
        <div class="card bw-a">
          <h2 class="card-title"><?= e($a['name']) ?> als <?= e($a['job_title']) ?> <?= bs_bw_badge($a['status']) ?></h2>
          <p class="muted">Eingegangen am <?= e(format_date($a['created_at'], true)) ?><?= $others ? '. Diese Person hat sich noch ' . $others . ' weitere' . ($others === 1 ? 's' : '') . ' Mal beworben.' : '' ?></p>
          <dl><div><dt>E-Mail</dt><dd><a href="mailto:<?= e($a['email']) ?>"><?= e($a['email']) ?></a></dd></div>
          <?php foreach (json_decode((string) $a['answers'], true) ?: [] as $x): ?><div><dt><?= e($x[0] ?? '') ?></dt><dd><?= e($x[1] ?? '') ?></dd></div><?php endforeach; ?></dl>
        </div>
        <?php if ($a['status'] === 'open'): ?>
        <form method="post" class="card bw-a"><?= csrf_field() ?>
          <h2 class="card-title">Entscheiden</h2>
          <div class="field"><label for="bw-reply">Persönliche Nachricht (optional)</label><textarea id="bw-reply" name="reply" rows="3" maxlength="5000" placeholder="z. B. Melde dich bitte kurz bei uns im Discord."></textarea><small>Sie steht in der E-Mail und auf der Seite mit dem Stand der Bewerbung.</small></div>
          <label class="check"><input type="checkbox" name="mail" value="1" checked><span>E-Mail an <?= e($a['email']) ?> schicken</span></label>
          <div class="form-actions"><button class="btn btn-primary" name="action" value="accepted">Annehmen</button><button class="btn btn-secondary" name="action" value="rejected">Ablehnen</button></div>
        </form>
        <?php else: ?>
        <form method="post" class="card bw-a"><?= csrf_field() ?><h2 class="card-title">Entscheidung vom <?= e(format_date($a['decided_at'])) ?></h2>
          <?php if (trim((string) $a['reply']) !== ''): ?><p><?= nl2br(e($a['reply'])) ?></p><?php endif; ?>
          <button class="btn btn-secondary" name="action" value="reopen">Wieder öffnen</button></form>
        <?php endif; ?>
        <form method="post" class="card bw-a"><?= csrf_field() ?>
          <h2 class="card-title">Notiz (sieht nur die Verwaltung)</h2>
          <div class="field"><textarea name="note" rows="3" maxlength="5000" aria-label="Notiz"><?= e($a['note']) ?></textarea></div>
          <div class="form-actions"><button class="btn btn-secondary" name="action" value="note">Notiz speichern</button></div>
        </form>
        <form method="post" data-confirm="Bewerbung von <?= e($a['name']) ?> endgültig löschen?"><?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Bewerbung löschen</button></form>
        <?php
        return;
    }

    $status = (string) ($_GET['status'] ?? 'open');
    $status = isset(bs_bw_statuses()[$status]) ? $status : 'open';
    $count = array_column(q_all('SELECT status, COUNT(*) AS n FROM {bw_applications} GROUP BY status'), 'n', 'status');
    $rows = q_all('SELECT * FROM {bw_applications} WHERE status = ? ORDER BY created_at DESC, id DESC LIMIT 500', [$status]);
    echo '<nav class="tabs" style="margin-bottom:16px">';
    foreach (bs_bw_statuses() as $k => $label) {
        echo '<a href="' . e($url(['status' => $k])) . '" class="' . ($k === $status ? 'is-active' : '') . '">' . e($label) . ' <span>' . (int) ($count[$k] ?? 0) . '</span></a>';
    }
    echo '</nav>';
    if (!$rows) {
        $noJobs = !(int) q_val('SELECT COUNT(*) FROM {bw_jobs}');
        echo '<div class="card empty"><div class="empty-icon">' . admin_icon('mail') . '</div><h2>' . ($status === 'open' ? 'Keine offenen Bewerbungen' : 'Hier ist noch nichts') . '</h2>'
            . ($noJobs ? '<p class="muted">Lege zuerst eine Stelle mit deinen Fragen an und füge dann auf einer Seite den Block <strong>„Bewerbung“</strong> ein.</p><p><a class="btn btn-primary" href="' . e(admin_url('plugin', ['slug' => 'bewerbungen', 'tab' => 'stellen', 'neu' => 1])) . '">+ Neue Stelle</a></p>' : '') . '</div>';
        return;
    }
    echo '<div class="card table-card"><table class="table"><thead><tr><th>Name</th><th>Stelle</th><th>Eingegangen</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td><a class="row-title" href="' . e($url(['id' => $r['id']])) . '">' . e($r['name']) . '</a><div class="row-sub">' . e($r['email']) . '</div></td><td>' . e($r['job_title']) . '</td><td class="nowrap">' . e(format_date($r['created_at'], true)) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}

/* Stellen ------------------------------------------------------------------- */
function bs_bw_admin_jobs(callable $url): void
{
    $errors = [];
    $row = isset($_GET['edit']) ? q_one('SELECT * FROM {bw_jobs} WHERE id = ?', [(int) $_GET['edit']]) : null;
    $form = $row ?? ['id' => 0, 'title' => '', 'description' => '', 'is_open' => 1, 'sort' => 0, 'questions' => json_encode([
        ['label' => 'Wie alt bist du?', 'type' => 'number', 'required' => true, 'options' => []],
        ['label' => 'Wie heißt du auf Discord?', 'type' => 'text', 'required' => false, 'options' => []],
        ['label' => 'Warum möchtest du zu uns?', 'type' => 'textarea', 'required' => true, 'options' => []],
    ])];
    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        $pid = (int) ($_POST['id'] ?? 0);
        if ($action === 'delete') {
            q('DELETE FROM {bw_jobs} WHERE id = ?', [$pid]);
            flash('success', 'Die Stelle ist gelöscht. Vorhandene Bewerbungen bleiben erhalten.');
            redirect($url());
        }
        if ($action === 'toggle') {
            q('UPDATE {bw_jobs} SET is_open = 1 - is_open WHERE id = ?', [$pid]);
            redirect($url());
        }
        if ($action === 'save') {
            $qs = [];
            foreach (is_array($_POST['q'] ?? null) ? array_slice($_POST['q'], 0, 40) : [] as $q) {
                $label = mb_safe_substr(trim((string) ($q['label'] ?? '')), 300);
                if ($label === '') {
                    continue;
                }
                $type = isset(bs_bw_question_types()[$q['type'] ?? '']) ? $q['type'] : 'text';
                $opts = $type === 'select' ? array_values(array_unique(array_filter(array_map(fn ($o) => mb_safe_substr(trim($o), 150), explode(',', (string) ($q['options'] ?? ''))), 'strlen'))) : [];
                if ($type === 'select' && count($opts) < 2) {
                    $errors[] = 'Die Frage „' . $label . '“ braucht mindestens zwei Antworten zur Auswahl.';
                }
                $qs[] = ['label' => $label, 'type' => $type, 'required' => !empty($q['required']), 'options' => $opts];
            }
            $form = ['id' => $pid, 'title' => mb_safe_substr(trim((string) ($_POST['title'] ?? '')), 150), 'description' => mb_safe_substr(trim((string) ($_POST['description'] ?? '')), 3000),
                'questions' => json_encode($qs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'is_open' => empty($_POST['is_open']) ? 0 : 1, 'sort' => max(0, min(9999, (int) ($_POST['sort'] ?? 0)))];
            if ($form['title'] === '') {
                $errors[] = 'Bitte gib der Stelle einen Namen.';
            }
            if (!$errors) {
                $data = $form;
                unset($data['id']);
                if ($pid && q_one('SELECT id FROM {bw_jobs} WHERE id = ?', [$pid])) {
                    db_update('bw_jobs', $data, 'id = ?', [$pid]);
                } else {
                    db_insert('bw_jobs', $data + ['created_at' => now()]);
                }
                flash('success', '„' . $form['title'] . '“ ist gespeichert.');
                redirect($url());
            }
        }
    }
    if (isset($_GET['neu']) || $row || $errors) {
        if ($errors) {
            echo '<div class="notice notice-error">' . implode('<br>', array_map('e', $errors)) . '</div>';
        }
        $line = function ($i, array $q): string {
            $h = '<div class="bw-q"><input type="text" name="q[' . $i . '][label]" value="' . e($q['label']) . '" maxlength="300" placeholder="Frage" aria-label="Frage"><select name="q[' . $i . '][type]" aria-label="Art der Antwort">';
            foreach (bs_bw_question_types() as $k => $l) {
                $h .= '<option value="' . $k . '"' . ($k === $q['type'] ? ' selected' : '') . '>' . e($l) . '</option>';
            }
            return $h . '</select><label class="check"><input type="checkbox" name="q[' . $i . '][required]" value="1"' . ($q['required'] ? ' checked' : '') . '><span>Pflicht</span></label><button type="button" class="btn btn-sm btn-ghost danger" data-bw-del>Entfernen</button>'
                . '<input class="bw-opts" type="text" name="q[' . $i . '][options]" value="' . e(implode(', ', $q['options'])) . '" placeholder="Antworten, mit Komma getrennt: Anfänger, Fortgeschritten, Profi" aria-label="Antworten zur Auswahl"' . ($q['type'] === 'select' ? '' : ' hidden') . '></div>';
        };
        $qs = bs_bw_questions($form);
        ?>
        <form method="post" class="card bw-a"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
          <h2 class="card-title"><?= $form['id'] ? 'Stelle bearbeiten' : 'Neue Stelle' ?></h2>
          <div class="form-row"><div class="field"><label for="bw-title">Name der Stelle</label><input type="text" id="bw-title" name="title" value="<?= e($form['title']) ?>" maxlength="150" required placeholder="z. B. Moderator"></div>
          <div class="field"><label for="bw-sort">Reihenfolge</label><input type="number" id="bw-sort" name="sort" value="<?= (int) $form['sort'] ?>" min="0" max="9999"></div></div>
          <div class="field"><label for="bw-desc">Beschreibung</label><textarea id="bw-desc" name="description" rows="4" maxlength="3000" placeholder="Was macht man in dieser Rolle, und was erwartest du?"><?= e($form['description']) ?></textarea></div>
          <h2 class="card-title">Fragen</h2>
          <p class="muted">Nach Name und E-Mail wird immer gefragt.</p>
          <div id="bw-qs"><?php foreach ($qs as $i => $q) { echo $line($i, $q); } ?></div>
          <p style="margin-top:14px"><button type="button" class="btn btn-secondary btn-sm" id="bw-add">+ Frage hinzufügen</button></p>
          <template id="bw-tpl"><?= $line('__i__', ['label' => '', 'type' => 'text', 'required' => false, 'options' => []]) ?></template>
          <label class="check"><input type="checkbox" name="is_open" value="1"<?= $form['is_open'] ? ' checked' : '' ?>><span>Offen für Bewerbungen</span></label>
          <div class="form-actions"><button class="btn btn-primary">Speichern</button><a class="btn btn-ghost" href="<?= e($url()) ?>">Abbrechen</a></div>
        </form>
        <script>
        (function () {
          var box = document.getElementById('bw-qs'), n = <?= count($qs) ?>;
          document.getElementById('bw-add').addEventListener('click', function () {
            box.insertAdjacentHTML('beforeend', document.getElementById('bw-tpl').innerHTML.replace(/__i__/g, n++));
            box.lastElementChild.querySelector('input').focus();
          });
          box.addEventListener('click', function (e) { if (e.target.hasAttribute('data-bw-del')) e.target.closest('.bw-q').remove(); });
          box.addEventListener('change', function (e) { if (e.target.tagName === 'SELECT') e.target.closest('.bw-q').querySelector('.bw-opts').hidden = e.target.value !== 'select'; });
        })();
        </script>
        <?php
        return;
    }
    $jobs = bs_bw_jobs();
    if (!$jobs) {
        echo '<div class="card empty"><div class="empty-icon">' . admin_icon('users') . '</div><h2>Noch keine Stellen</h2><p class="muted">Lege an, wen du suchst, zum Beispiel „Moderator“ oder „Neues Clan-Mitglied“, und welche Fragen du stellst.</p><p><a class="btn btn-primary" href="' . e($url(['neu' => 1])) . '">+ Neue Stelle</a></p></div>';
        return;
    }
    $counts = array_column(q_all('SELECT job_id, COUNT(*) AS n FROM {bw_applications} GROUP BY job_id'), 'n', 'job_id');
    echo '<div class="card table-card"><table class="table"><thead><tr><th>Stelle</th><th>Stand</th><th>Bewerbungen</th><th class="col-actions"></th></tr></thead><tbody>';
    foreach ($jobs as $j) {
        $hid = csrf_field() . '<input type="hidden" name="id" value="' . (int) $j['id'] . '">';
        echo '<tr><td><a class="row-title" href="' . e($url(['edit' => $j['id']])) . '">' . e($j['title']) . '</a></td><td>' . ($j['is_open'] ? '<span class="badge badge-published">Offen</span>' : '<span class="badge badge-draft">Geschlossen</span>') . '</td><td>' . (int) ($counts[$j['id']] ?? 0) . '</td>'
            . '<td class="col-actions"><div class="row-actions"><form method="post">' . $hid . '<button class="btn btn-sm btn-secondary" name="action" value="toggle">' . ($j['is_open'] ? 'Schließen' : 'Öffnen') . '</button></form>'
            . '<a class="btn btn-sm btn-ghost" href="' . e($url(['edit' => $j['id']])) . '">Bearbeiten</a><form method="post" data-confirm="Stelle „' . e($j['title']) . '“ löschen?">' . $hid . '<button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form></div></td></tr>';
    }
    echo '</tbody></table></div><p class="muted">Auf der Website zeigst du die Stellen mit dem Block <strong>„Bewerbung“</strong>.</p>';
}

/* Einstellungen --------------------------------------------------------------- */
function bs_bw_admin_opts(callable $url): void
{
    $email = bs_bw_opt('email');
    if (is_post()) {
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo '<div class="notice notice-error">Die E-Mail-Adresse ist ungültig.</div>';
        } else {
            set_setting('bewerbungen_opts', json_encode(['email' => $email, 'privacy_url' => mb_safe_substr(trim((string) ($_POST['privacy_url'] ?? '')), 300), 'days' => (string) max(0, min(3650, (int) ($_POST['days'] ?? 0)))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            flash('success', 'Gespeichert.');
            redirect($url());
        }
    }
    ?>
    <form method="post" class="card bw-a"><?= csrf_field() ?>
      <div class="field"><label for="bw-mail">Neue Bewerbungen melden an</label><input type="email" id="bw-mail" name="email" value="<?= e($email) ?>" placeholder="<?= e(site_contact_email()) ?>"><small>Leer = Adresse aus Einstellungen → E-Mail. Antworten der Bewerber gehen auch an diese Adresse.</small></div>
      <div class="field"><label for="bw-priv">Link zur Datenschutzerklärung</label><input type="text" id="bw-priv" name="privacy_url" value="<?= e(bs_bw_opt('privacy_url')) ?>"></div>
      <div class="field"><label for="bw-days">Entschiedene Bewerbungen automatisch löschen nach … Tagen</label><input type="number" id="bw-days" name="days" value="<?= (int) bs_bw_opt('days') ?>" min="0" max="3650"><small>0 = nie. Bewerbungen enthalten persönliche Daten. Bewahre sie nur so lange auf, wie du sie brauchst.</small></div>
      <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
    </form>
    <p class="muted">Die Texte der E-Mails änderst du unter <a href="<?= e(admin_url('settings')) ?>">Einstellungen → E-Mail-Gestaltung</a>.</p>
    <?php
}
