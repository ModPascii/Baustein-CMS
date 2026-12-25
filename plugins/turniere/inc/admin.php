<?php
/**
 * Turniere – Verwaltung mit den Reitern Turniere, Matches und Einstellungen
 */
defined('CMS') or exit;

function bs_tu_admin(): void
{
    bs_tu_install();
    $tabs = ['turniere' => 'Turniere', 'matches' => 'Matches', 'einstellungen' => 'Einstellungen'];
    $tab = isset($tabs[$_GET['tab'] ?? '']) ? (string) $_GET['tab'] : 'turniere';
    $url = fn (array $q = []) => admin_url('plugin', ['slug' => 'turniere', 'tab' => $tab] + $q);
    $new = !array_intersect_key($_GET, ['neu' => 1, 'edit' => 1, 'id' => 1]) ? ['turniere' => '+ Neues Turnier', 'matches' => '+ Neues Match'][$tab] ?? '' : '';
    echo '<style>.card>input[type=hidden]+.card-title{margin-top:0!important}.tu-a{max-width:820px}.tu-a .is-3{grid-template-columns:repeat(3,minmax(0,1fr))}.tu-r{display:grid;grid-template-columns:minmax(0,1fr) 72px 20px 72px minmax(0,1fr) 210px;gap:8px 10px;align-items:center;padding:9px 0;border-bottom:1px solid var(--line)}'
        . '.tu-r>:first-child{text-align:right}.tu-r input[type=number]{text-align:center}.tu-r .is-w{font-weight:700}.tu-r>i{text-align:center;font-style:normal;color:var(--muted)}.tu-seed{width:74px!important}'
        . '@media (max-width:760px){.tu-a .form-row,.tu-a .is-3{grid-template-columns:1fr}.tu-r{grid-template-columns:minmax(0,1fr) 60px 12px 60px minmax(0,1fr)}.tu-r input[type=datetime-local]{grid-column:1/-1}}</style>';
    echo '<div class="toolbar"><nav class="tabs">';
    foreach ($tabs as $k => $label) {
        echo '<a href="' . e(admin_url('plugin', ['slug' => 'turniere', 'tab' => $k])) . '" class="' . ($k === $tab ? 'is-active' : '') . '">' . e($label) . '</a>';
    }
    echo '</nav>' . ($new !== '' ? '<a class="btn btn-primary" href="' . e($url(['neu' => 1])) . '">' . e($new) . '</a>' : '') . '</div>';
    if ($tab === 'matches') {
        bs_tu_admin_games($url);
    } elseif ($tab === 'einstellungen') {
        bs_tu_admin_opts($url);
    } elseif (isset($_GET['id']) && ($t = bs_tu_get((int) $_GET['id']))) {
        bs_tu_admin_one($t, $url);
    } else {
        bs_tu_admin_list($url);
    }
}

function bs_tu_in(string $k, int $max): string
{
    return mb_safe_substr(trim(str_replace("\0", '', is_string($_POST[$k] ?? null) ? $_POST[$k] : '')), $max);
}

/** Wert aus einem Datum-und-Uhrzeit-Feld, null wenn leer oder ungültig */
function bs_tu_dt($s): ?string
{
    $s = is_string($s) ? $s : '';
    $ts = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $s) ? strtotime($s) : false;
    return $ts ? date('Y-m-d H:i:00', $ts) : null;
}

function bs_tu_dt_field(?string $dt): string
{
    return $dt ? date('Y-m-d\TH:i', strtotime($dt)) : '';
}

function bs_tu_errors(array $errors): void
{
    if ($errors) {
        echo '<div class="notice notice-error">' . implode('<br>', array_map('e', $errors)) . '</div>';
    }
}

function bs_tu_badge(string $status): string
{
    $cls = ['signup' => 'badge-published', 'running' => 'badge-home', 'closed' => 'badge-scheduled'][$status] ?? 'badge-draft';
    return '<span class="badge ' . $cls . '" style="margin-left:0">' . e(bs_tu_statuses()[$status] ?? $status) . '</span>';
}

/* Liste und Formular -------------------------------------------------------- */
function bs_tu_admin_list(callable $url): void
{
    $errors = [];
    $row = isset($_GET['edit']) ? bs_tu_get((int) $_GET['edit']) : null;
    $form = $row ?? ['id' => 0, 'title' => '', 'game' => '', 'description' => '', 'format' => 'ko', 'start_at' => null, 'max_teams' => 16, 'team_size' => 1, 'auto_accept' => 1, 'third' => 1, 'status' => 'signup'];
    $hasPlan = $row && bs_tu_matches((int) $row['id']);
    if (is_post()) {
        $form = ['id' => $row ? (int) $row['id'] : 0, 'title' => bs_tu_in('title', 150), 'game' => bs_tu_in('game', 100), 'description' => bs_tu_in('description', 10000), 'format' => ($_POST['format'] ?? '') === 'liga' ? 'liga' : 'ko',
            'start_at' => bs_tu_dt($_POST['start_at'] ?? ''), 'max_teams' => max(0, min(128, (int) ($_POST['max_teams'] ?? 0))), 'team_size' => max(1, min(100, (int) ($_POST['team_size'] ?? 1))),
            'auto_accept' => empty($_POST['auto_accept']) ? 0 : 1, 'third' => empty($_POST['third']) ? 0 : 1, 'status' => in_array($_POST['status'] ?? '', ['draft', 'signup', 'closed'], true) ? $_POST['status'] : 'draft'];
        if ($hasPlan) { // Der Spielplan steht schon: Art und Stand nicht mehr ändern
            foreach (['format', 'third', 'status'] as $k) {
                $form[$k] = $row[$k];
            }
        }
        if ($form['title'] === '') {
            $errors[] = 'Bitte gib dem Turnier einen Namen.';
        }
        if (!$errors) {
            $data = $form;
            unset($data['id']);
            if ($form['id']) {
                db_update('tu_tournaments', $data, 'id = ?', [$form['id']]);
                $id = $form['id'];
            } else {
                $base = slugify($form['title']) ?: 'turnier';
                $slug = $base;
                for ($i = 2; q_one('SELECT id FROM {tu_tournaments} WHERE slug = ?', [$slug]); $i++) {
                    $slug = $base . '-' . $i;
                }
                $id = db_insert('tu_tournaments', $data + ['slug' => $slug, 'created_at' => now()]);
            }
            flash('success', '„' . $form['title'] . '“ ist gespeichert.');
            redirect($url(['id' => $id]));
        }
    }
    if (isset($_GET['neu']) || $row) {
        bs_tu_errors($errors);
        $sel = fn (bool $x): string => $x ? ' selected' : '';
        ?>
        <form method="post" class="card tu-a"><?= csrf_field() ?>
          <h2 class="card-title"><?= $form['id'] ? 'Turnier bearbeiten' : 'Neues Turnier' ?></h2>
          <div class="form-row"><div class="field"><label for="tt-title">Name</label><input type="text" id="tt-title" name="title" value="<?= e($form['title']) ?>" maxlength="150" required placeholder="z. B. Winter-Cup"></div>
          <div class="field"><label for="tt-game">Spiel</label><input type="text" id="tt-game" name="game" value="<?= e($form['game']) ?>" maxlength="100" placeholder="z. B. Rocket League"></div></div>
          <div class="field"><label for="tt-desc">Beschreibung und Regeln</label><textarea id="tt-desc" name="description" rows="6" maxlength="10000"><?= e($form['description']) ?></textarea></div>
          <div class="form-row is-3"><div class="field"><label for="tt-start">Beginn</label><input type="datetime-local" id="tt-start" name="start_at" value="<?= e(bs_tu_dt_field($form['start_at'])) ?>"><small>Danach kann sich niemand mehr anmelden.</small></div>
          <div class="field"><label for="tt-max">Plätze</label><input type="number" id="tt-max" name="max_teams" value="<?= (int) $form['max_teams'] ?>" min="0" max="128"><small>0 = unbegrenzt. Danach gibt es eine Warteliste.</small></div>
          <div class="field"><label for="tt-size">Spieler pro Team</label><input type="number" id="tt-size" name="team_size" value="<?= (int) $form['team_size'] ?>" min="1" max="100"><small>1 = jeder spielt für sich.</small></div></div>
          <?php if ($hasPlan): ?><p class="muted">Der Spielplan steht schon. Spielart und Stand lassen sich erst wieder ändern, wenn du ihn zurücksetzt.</p><?php else: ?>
          <div class="form-row"><div class="field"><label for="tt-format">Spielart</label><select id="tt-format" name="format"><option value="ko"<?= $sel($form['format'] === 'ko') ?>>K.-o.-System (Turnierbaum)</option><option value="liga"<?= $sel($form['format'] === 'liga') ?>>Jeder gegen jeden (Tabelle)</option></select></div>
          <div class="field"><label for="tt-status">Stand</label><select id="tt-status" name="status"><?php foreach (['draft', 'signup', 'closed'] as $s): ?><option value="<?= $s ?>"<?= $sel($form['status'] === $s) ?>><?= e(bs_tu_statuses()[$s]) ?></option><?php endforeach; ?></select><small>Ein Entwurf ist auf der Website nicht zu sehen.</small></div></div>
          <label class="check"><input type="checkbox" name="third" value="1"<?= $form['third'] ? ' checked' : '' ?>><span>Spiel um Platz 3 (nur im K.-o.-System)</span></label>
          <?php endif; ?>
          <label class="check"><input type="checkbox" name="auto_accept" value="1"<?= $form['auto_accept'] ? ' checked' : '' ?>><span>Anmeldungen sofort annehmen (sonst bestätigst du jede selbst)</span></label>
          <div class="form-actions"><button class="btn btn-primary">Speichern</button><a class="btn btn-ghost" href="<?= e($form['id'] ? $url(['id' => $form['id']]) : $url()) ?>">Abbrechen</a></div>
        </form>
        <?php
        return;
    }
    $rows = q_all('SELECT t.*, (SELECT COUNT(*) FROM {tu_teams} x WHERE x.tournament_id = t.id AND x.status = \'ok\') AS n, (SELECT COUNT(*) FROM {tu_teams} x WHERE x.tournament_id = t.id AND x.status = \'pending\') AS p FROM {tu_tournaments} t ORDER BY t.start_at DESC, t.id DESC');
    if (!$rows) {
        echo '<div class="card empty"><div class="empty-icon">' . admin_icon('puzzle') . '</div><h2>Noch kein Turnier</h2><p class="muted">Lege ein Turnier an. Teilnehmer melden sich auf deiner Website an, danach erstellst du mit einem Klick den Turnierbaum.</p><p><a class="btn btn-primary" href="' . e($url(['neu' => 1])) . '">+ Neues Turnier</a></p></div>';
        return;
    }
    echo '<div class="card table-card"><table class="table"><thead><tr><th>Turnier</th><th>Beginn</th><th>Teilnehmer</th><th>Stand</th></tr></thead><tbody>';
    foreach ($rows as $t) {
        echo '<tr><td><a class="row-title" href="' . e($url(['id' => $t['id']])) . '">' . e($t['title']) . '</a><div class="row-sub">' . e($t['game']) . '</div></td><td class="nowrap">' . e($t['start_at'] ? format_date($t['start_at'], true) : 'Noch offen') . '</td><td>'
            . (int) $t['n'] . ((int) $t['max_teams'] ? ' von ' . (int) $t['max_teams'] : '') . ((int) $t['p'] ? ' <span class="badge badge-scheduled">' . (int) $t['p'] . ' zu prüfen</span>' : '') . '</td><td>' . bs_tu_badge($t['status']) . '</td></tr>';
    }
    echo '</tbody></table></div><p class="muted">Alle Turniere stehen auf deiner Website unter <a href="' . e(url('turniere')) . '" target="_blank" rel="noopener">' . e(url('turniere')) . '</a>. Mit den Blöcken <strong>„Turniere“</strong> und <strong>„Einzelnes Turnier“</strong> zeigst du sie auch auf jeder anderen Seite.</p>';
}

/* Ein Turnier ---------------------------------------------------------------- */

/** Spielplan speichern und den Stand des Turniers anpassen */
function bs_tu_save_matches(array $t, array $ms): void
{
    $tid = (int) $t['id'];
    db()->beginTransaction();
    try {
        q('DELETE FROM {tu_matches} WHERE tournament_id = ?', [$tid]);
        foreach ($ms as $m) {
            db_insert('tu_matches', ['tournament_id' => $tid, 'kind' => $m['kind'], 'round' => $m['round'], 'pos' => $m['pos'], 't1' => $m['t1'], 't2' => $m['t2'], 's1' => $m['s1'], 's2' => $m['s2'], 'winner' => $m['winner'], 'start_at' => $m['start_at'] ?? null]);
        }
        db_update('tu_tournaments', ['status' => $ms ? (bs_tu_finished($ms, $t['format'] === 'ko') ? 'done' : 'running') : 'closed'], 'id = ?', [$tid]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function bs_tu_admin_one(array $t, callable $url): void
{
    $tid = (int) $t['id'];
    $here = $url(['id' => $tid]);
    $ms = bs_tu_matches($tid);
    $ko = $t['format'] === 'ko';
    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        $team = q_one('SELECT * FROM {tu_teams} WHERE id = ? AND tournament_id = ?', [(int) ($_POST['team'] ?? 0), $tid]);
        if ($action === 'delete') {
            foreach (['tu_teams', 'tu_matches'] as $tab) {
                q('DELETE FROM {' . $tab . '} WHERE tournament_id = ?', [$tid]);
            }
            q('DELETE FROM {tu_tournaments} WHERE id = ?', [$tid]);
            flash('success', '„' . $t['title'] . '“ ist gelöscht.');
            redirect($url());
        }
        if ($action === 'add' && !$ms) {
            $names = array_filter(array_map(fn ($n) => mb_safe_substr(trim($n), 80), preg_split('/\R/', bs_tu_in('names', 5000)) ?: []), 'strlen');
            $seed = (int) q_val('SELECT MAX(seed) FROM {tu_teams} WHERE tournament_id = ?', [$tid]);
            $have = array_column(bs_tu_teams($tid, ''), 'name');
            $n = 0;
            foreach ($names as $name) {
                if (!in_array($name, $have, true)) {
                    db_insert('tu_teams', ['tournament_id' => $tid, 'name' => $name, 'contact' => '', 'email' => '', 'members' => '', 'status' => 'ok', 'seed' => ++$seed, 'token' => bin2hex(random_bytes(20)), 'created_at' => now()]);
                    $have[] = $name;
                    $n++;
                }
            }
            flash($n ? 'success' : 'error', $n ? ($n === 1 ? '1 Teilnehmer hinzugefügt.' : $n . ' Teilnehmer hinzugefügt.') : 'Kein neuer Name dabei.');
        } elseif ($action === 'accept' && $team && !$ms) {
            db_update('tu_teams', ['status' => 'ok'], 'id = ?', [$team['id']]);
            $team['status'] = 'ok';
            $r = $team['email'] !== '' ? bs_tu_mail($t, $team, 'zusage') : true;
            $r === true ? flash('success', '„' . $team['name'] . '“ ist dabei' . ($team['email'] !== '' ? ' und hat eine E-Mail bekommen.' : '.')) : flash('error', '„' . $team['name'] . '“ ist dabei. Die E-Mail konnte aber nicht verschickt werden: ' . $r);
        } elseif ($action === 'remove' && $team && !$ms) {
            q('DELETE FROM {tu_teams} WHERE id = ?', [$team['id']]);
            flash('success', '„' . $team['name'] . '“ ist entfernt.');
        } elseif ($action === 'plan' && !$ms) {
            $teams = bs_tu_teams($tid);
            $ids = array_keys($teams);
            if (($_POST['order'] ?? '') === 'random') {
                shuffle($ids);
            } else {
                $seeds = is_array($_POST['seed'] ?? null) ? $_POST['seed'] : [];
                $pos = array_flip($ids);
                usort($ids, fn ($a, $b) => [(int) ($seeds[$a] ?? 999), $pos[$a]] <=> [(int) ($seeds[$b] ?? 999), $pos[$b]]);
            }
            $max = $ko ? 128 : 20;
            if (count($ids) < 2) {
                flash('error', 'Es braucht mindestens zwei Teilnehmer.');
            } elseif (count($ids) > $max) {
                flash('error', 'Bei dieser Spielart sind höchstens ' . $max . ' Teilnehmer möglich.');
            } else {
                foreach ($ids as $i => $x) {
                    db_update('tu_teams', ['seed' => $i + 1], 'id = ?', [$x]);
                }
                bs_tu_save_matches($t, $ko ? bs_tu_build_ko($ids, (bool) $t['third']) : bs_tu_build_league($ids));
                flash('success', $ko ? 'Der Turnierbaum steht. Jetzt kannst du Ergebnisse eintragen.' : 'Der Spielplan steht. Jetzt kannst du Ergebnisse eintragen.');
            }
        } elseif ($action === 'reset' && $ms) {
            bs_tu_save_matches($t, []);
            flash('success', 'Der Spielplan ist gelöscht. Die Teilnehmer sind noch da.');
        } elseif ($action === 'results' && $ms) {
            $errors = [];
            $post = is_array($_POST['m'] ?? null) ? $_POST['m'] : [];
            foreach (array_keys($ms) as $key) {
                $p = $post[$key] ?? null;
                if (!is_array($p)) {
                    continue;
                }
                $ms[$key]['start_at'] = bs_tu_dt($p['at'] ?? '');
                // Hat ein geändertes Ergebnis davor andere Teilnehmer gebracht, gilt die alte Eingabe nicht mehr
                if (!$ms[$key]['t1'] || !$ms[$key]['t2'] || (int) ($p['t1'] ?? 0) !== $ms[$key]['t1'] || (int) ($p['t2'] ?? 0) !== $ms[$key]['t2']) {
                    continue;
                }
                $num = fn ($x): ?int => is_string($x) && preg_match('/^\d{1,6}$/', trim($x)) ? (int) $x : null;
                [$a, $b] = [$num($p['s1'] ?? ''), $num($p['s2'] ?? '')];
                if ($a === $ms[$key]['s1'] && $b === $ms[$key]['s2']) {
                    continue;
                }
                try {
                    $ms = bs_tu_result($ms, $key, $a, $b, $ko);
                } catch (InvalidArgumentException $e) {
                    $errors[$e->getMessage()] = $e->getMessage();
                }
            }
            bs_tu_save_matches($t, $ms);
            $errors ? flash('error', implode(' ', $errors) . ' Alles andere ist gespeichert.') : flash('success', 'Die Ergebnisse sind gespeichert.');
        }
        redirect($here);
    }

    $all = bs_tu_teams($tid, '');
    $by = ['ok' => [], 'pending' => [], 'wait' => []];
    foreach ($all as $x) {
        $by[$x['status']][$x['id']] = $x;
    }
    $champ = bs_tu_champion($t, $by['ok'], $ms);
    ?>
    <p><a href="<?= e($url()) ?>">← Alle Turniere</a></p>
    <div class="card"><div class="toolbar" style="margin:0"><div><h2 class="card-title" style="margin-bottom:4px"><?= e($t['title']) ?> <?= bs_tu_badge($t['status']) ?></h2>
      <span class="muted"><?= e(implode(' · ', array_filter([$t['game'], $t['start_at'] ? format_date($t['start_at'], true) : '', $ko ? 'K.-o.-System' : 'Jeder gegen jeden'], 'strlen'))) ?></span>
      <?php if ($champ !== ''): ?><br><strong>Gewonnen hat: <?= e($champ) ?></strong><?php endif; ?></div>
      <div class="row-actions"><a class="btn btn-secondary btn-sm" href="<?= e(bs_tu_url($t)) ?>" target="_blank" rel="noopener">Ansehen</a><a class="btn btn-secondary btn-sm" href="<?= e($url(['edit' => $tid])) ?>">Bearbeiten</a>
      <form method="post" data-confirm="Turnier „<?= e($t['title']) ?>“ mit allen Teilnehmern und Ergebnissen löschen?"><?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form></div></div></div>
    <?php
    if ($ms) {
        bs_tu_admin_results($ms, $by['ok'], $ko);
        ?>
        <form method="post" data-confirm="Spielplan mit allen Ergebnissen löschen? Die Teilnehmer bleiben erhalten." style="margin:-6px 0 22px"><?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="reset">Spielplan zurücksetzen</button></form>
        <?php
    }
    $line = function (array $x, string $buttons, string $first = '') use ($ms): string {
        return '<tr>' . ($first !== '' ? '<td>' . $first . '</td>' : '') . '<td><span class="row-title">' . e($x['name']) . '</span>' . (trim((string) $x['members']) !== '' ? '<div class="row-sub">' . e(implode(', ', preg_split('/\s*\R\s*/', trim((string) $x['members'])) ?: [])) . '</div>' : '') . '</td>'
            . '<td>' . ($x['email'] !== '' ? e($x['contact']) . '<div class="row-sub"><a href="mailto:' . e($x['email']) . '">' . e($x['email']) . '</a></div>' : '<span class="muted">Von Hand eingetragen</span>') . '</td>'
            . ($ms ? '' : '<td class="col-actions"><div class="row-actions">' . $buttons . '</div></td>') . '</tr>';
    };
    $btn = fn (array $x, string $a, string $label, string $cls, string $confirm = ''): string => '<button type="submit" form="tu-f-' . (int) $x['id'] . '" class="btn btn-sm ' . $cls . '" name="action" value="' . $a . '"' . ($confirm !== '' ? ' data-confirm-click="' . e($confirm) . '"' : '') . '>' . $label . '</button>';
    if (!$ms) {
        foreach ($all as $x) { // eigene Formulare, damit die Knöpfe auch in der Tabelle mit den Startplätzen funktionieren
            echo '<form method="post" id="tu-f-' . (int) $x['id'] . '" hidden>' . csrf_field() . '<input type="hidden" name="team" value="' . (int) $x['id'] . '"></form>';
        }
    }
    foreach (['pending' => 'Neue Anmeldungen', 'wait' => 'Warteliste'] as $st => $label) {
        if ($by[$st]) {
            echo '<h2 class="card-title">' . $label . '</h2><div class="card table-card"><table class="table"><tbody>';
            foreach ($by[$st] as $x) {
                echo $line($x, $btn($x, 'accept', 'Annehmen', 'btn-secondary') . $btn($x, 'remove', 'Entfernen', 'btn-ghost danger', '„' . $x['name'] . '“ entfernen?'));
            }
            echo '</tbody></table></div>';
        }
    }
    echo '<h2 class="card-title">Teilnehmer (' . count($by['ok']) . ((int) $t['max_teams'] ? ' von ' . (int) $t['max_teams'] : '') . ')</h2>';
    if ($by['ok']) {
        echo '<form method="post">' . ($ms ? '' : csrf_field()) . '<div class="card table-card"><table class="table"><thead><tr>' . ($ms ? '' : '<th>Setzplatz</th>') . '<th>Name</th><th>Kontakt</th>' . ($ms ? '' : '<th class="col-actions"></th>') . '</tr></thead><tbody>';
        $i = 0;
        foreach ($by['ok'] as $x) {
            $i++;
            echo $line($x, $btn($x, 'remove', 'Entfernen', 'btn-ghost danger', '„' . $x['name'] . '“ entfernen?'), $ms ? '' : '<input type="number" class="tu-seed" name="seed[' . (int) $x['id'] . ']" value="' . $i . '" min="1" max="999" aria-label="Setzplatz von ' . e($x['name']) . '">');
        }
        echo '</tbody></table></div>';
        if (!$ms) {
            ?>
            <div class="card tu-a"><h2 class="card-title"><?= $ko ? 'Turnierbaum erstellen' : 'Spielplan erstellen' ?></h2>
              <p class="muted">Danach ist die Anmeldung geschlossen und das Turnier läuft. Die Reihenfolge kannst du auslosen oder über die Setzplätze oben bestimmen<?= $ko ? ': Platz 1 und 2 treffen dann frühestens im Finale aufeinander' : '' ?>.</p>
              <input type="hidden" name="action" value="plan">
              <div class="form-actions"><button class="btn btn-primary" name="order" value="random">Auslosen und starten</button><button class="btn btn-secondary" name="order" value="seed">Nach Setzplätzen starten</button></div></div>
            <?php
        }
        echo '</form>';
    } else {
        echo '<div class="card"><p class="muted" style="margin:0">Noch niemand angemeldet.</p></div>';
    }
    if (!$ms) {
        ?>
        <form method="post" class="card tu-a"><?= csrf_field() ?><div class="field"><label for="tu-names">Teilnehmer von Hand eintragen (ein Name pro Zeile)</label><textarea id="tu-names" name="names" rows="3"></textarea></div><button class="btn btn-secondary" name="action" value="add">Hinzufügen</button></form>
        <?php
    }
}

function bs_tu_admin_results(array $ms, array $teams, bool $ko): void
{
    $rounds = bs_tu_rounds($ms);
    echo '<form method="post" class="card">' . csrf_field() . '<h2 class="card-title">Ergebnisse</h2><p class="muted">' . ($ko ? 'Wer gewinnt, kommt automatisch in die nächste Runde.' : 'Die Tabelle rechnet sich von selbst: 3 Punkte für einen Sieg, 1 für ein Unentschieden.') . ' Leere Felder heißen: noch nicht gespielt.</p>';
    $name = fn (int $id): string => $id ? (string) ($teams[$id]['name'] ?? '?') : 'Noch offen';
    for ($r = 1; $r <= $rounds; $r++) {
        foreach (['main', 'third'] as $kind) {
            $list = array_filter($ms, fn ($m) => $m['round'] === $r && $m['kind'] === $kind && ($r > 1 || ($m['t1'] && $m['t2'])));
            if (!$list) {
                continue;
            }
            echo '<h3 style="margin:18px 0 4px;font-size:14px">' . e($kind === 'third' ? 'Spiel um Platz 3' : ($ko ? bs_tu_round_name($r, $rounds) : $r . '. Spieltag')) . '</h3>';
            foreach ($list as $key => $m) {
                $f = 'm[' . $key . ']';
                $off = $m['t1'] && $m['t2'] ? '' : ' disabled';
                $w = fn (int $id): string => $id && $m['winner'] === $id ? ' class="is-w"' : '';
                echo '<div class="tu-r"><span' . $w($m['t1']) . '>' . e($name($m['t1'])) . '</span>'
                    . '<input type="number" name="' . $f . '[s1]" value="' . e($m['s1']) . '" min="0" max="999999" aria-label="Punkte ' . e($name($m['t1'])) . '"' . $off . '><i>:</i><input type="number" name="' . $f . '[s2]" value="' . e($m['s2']) . '" min="0" max="999999" aria-label="Punkte ' . e($name($m['t2'])) . '"' . $off . '>'
                    . '<span' . $w($m['t2']) . '>' . e($name($m['t2'])) . '</span><input type="datetime-local" name="' . $f . '[at]" value="' . e(bs_tu_dt_field($m['start_at'] ?? null)) . '" aria-label="Zeitpunkt (optional)">'
                    . '<input type="hidden" name="' . $f . '[t1]" value="' . $m['t1'] . '"><input type="hidden" name="' . $f . '[t2]" value="' . $m['t2'] . '"></div>';
            }
        }
    }
    echo '<div class="form-actions" style="margin-top:18px"><button class="btn btn-primary" name="action" value="results">Ergebnisse speichern</button></div></form>';
}

/* Matches des Clans ----------------------------------------------------------- */
function bs_tu_admin_games(callable $url): void
{
    $errors = [];
    $row = isset($_GET['edit']) ? q_one('SELECT * FROM {tu_games} WHERE id = ?', [(int) $_GET['edit']]) : null;
    $form = $row ?? ['id' => 0, 'team' => '', 'opponent' => '', 'game' => '', 'event' => '', 'start_at' => null, 's1' => null, 's2' => null, 'url' => ''];
    if (is_post()) {
        if (($_POST['action'] ?? '') === 'delete') {
            q('DELETE FROM {tu_games} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Das Match ist gelöscht.');
            redirect($url());
        }
        $num = fn (string $k): ?int => preg_match('/^\d{1,6}$/', bs_tu_in($k, 6)) ? (int) bs_tu_in($k, 6) : null;
        $form = ['id' => $row ? (int) $row['id'] : 0, 'team' => bs_tu_in('team', 80), 'opponent' => bs_tu_in('opponent', 80), 'game' => bs_tu_in('game', 100), 'event' => bs_tu_in('event', 120), 'start_at' => bs_tu_dt($_POST['start_at'] ?? ''), 's1' => $num('s1'), 's2' => $num('s2'), 'url' => bs_tu_in('url', 500)];
        if ($form['opponent'] === '') {
            $errors[] = 'Bitte gib den Gegner an.';
        }
        if (!$form['start_at']) {
            $errors[] = 'Bitte gib Datum und Uhrzeit an.';
        }
        if (($form['s1'] === null) !== ($form['s2'] === null)) {
            $errors[] = 'Bitte trage für beide Seiten Punkte ein.';
        }
        if ($form['url'] !== '' && !preg_match('~^(https?://|/)[^\s<>"]*$~i', $form['url'])) {
            $errors[] = 'Der Link muss mit https:// beginnen.';
        }
        if (!$errors) {
            $data = $form;
            unset($data['id']);
            $form['id'] ? db_update('tu_games', $data, 'id = ?', [$form['id']]) : db_insert('tu_games', $data + ['created_at' => now()]);
            flash('success', 'Das Match gegen „' . $form['opponent'] . '“ ist gespeichert.');
            redirect($url());
        }
    }
    if (isset($_GET['neu']) || $row) {
        bs_tu_errors($errors);
        ?>
        <form method="post" class="card tu-a"><?= csrf_field() ?>
          <h2 class="card-title"><?= $form['id'] ? 'Match bearbeiten' : 'Neues Match' ?></h2>
          <div class="form-row"><div class="field"><label for="tg-team">Euer Team</label><input type="text" id="tg-team" name="team" value="<?= e($form['team']) ?>" maxlength="80" placeholder="<?= e(bs_tu_opt('clan') ?: site_name()) ?>"><small>Leer = Name aus den Einstellungen.</small></div>
          <div class="field"><label for="tg-opp">Gegner</label><input type="text" id="tg-opp" name="opponent" value="<?= e($form['opponent']) ?>" maxlength="80" required></div></div>
          <div class="form-row"><div class="field"><label for="tg-game">Spiel</label><input type="text" id="tg-game" name="game" value="<?= e($form['game']) ?>" maxlength="100"></div>
          <div class="field"><label for="tg-event">Anlass (optional)</label><input type="text" id="tg-event" name="event" value="<?= e($form['event']) ?>" maxlength="120" placeholder="z. B. Liga, 3. Spieltag"></div></div>
          <div class="form-row is-3"><div class="field"><label for="tg-at">Datum und Uhrzeit</label><input type="datetime-local" id="tg-at" name="start_at" value="<?= e(bs_tu_dt_field($form['start_at'])) ?>" required></div>
          <div class="field"><label for="tg-s1">Eure Punkte</label><input type="number" id="tg-s1" name="s1" value="<?= e($form['s1']) ?>" min="0" max="999999"></div>
          <div class="field"><label for="tg-s2">Punkte des Gegners</label><input type="number" id="tg-s2" name="s2" value="<?= e($form['s2']) ?>" min="0" max="999999"></div></div>
          <p class="muted">Lass die Punkte leer, solange das Match noch nicht gespielt ist.</p>
          <div class="field"><label for="tg-url">Link zum Stream oder Video (optional)</label><input type="text" id="tg-url" name="url" value="<?= e($form['url']) ?>" maxlength="500" placeholder="https://…"></div>
          <div class="form-actions"><button class="btn btn-primary">Speichern</button><a class="btn btn-ghost" href="<?= e($url()) ?>">Abbrechen</a></div>
        </form>
        <?php
        return;
    }
    $rows = q_all('SELECT * FROM {tu_games} ORDER BY start_at DESC, id DESC LIMIT 500');
    if (!$rows) {
        echo '<div class="card empty"><div class="empty-icon">' . admin_icon('puzzle') . '</div><h2>Noch keine Matches</h2><p class="muted">Trage hier Spiele deines Clans gegen andere ein. Mit dem Block <strong>„Matches“</strong> zeigst du die nächsten Termine und letzten Ergebnisse.</p><p><a class="btn btn-primary" href="' . e($url(['neu' => 1])) . '">+ Neues Match</a></p></div>';
        return;
    }
    echo '<div class="card table-card"><table class="table"><thead><tr><th>Gegner</th><th>Wann</th><th>Ergebnis</th><th class="col-actions"></th></tr></thead><tbody>';
    foreach ($rows as $g) {
        echo '<tr><td><a class="row-title" href="' . e($url(['edit' => $g['id']])) . '">' . e($g['opponent']) . '</a><div class="row-sub">' . e(implode(' · ', array_filter([$g['game'], $g['event']], 'strlen'))) . '</div></td><td class="nowrap">' . e(format_date($g['start_at'], true)) . '</td><td>'
            . ($g['s1'] !== null ? (int) $g['s1'] . ' : ' . (int) $g['s2'] : '<span class="muted">Noch offen</span>') . '</td><td class="col-actions"><div class="row-actions"><a class="btn btn-sm btn-secondary" href="' . e($url(['edit' => $g['id']])) . '">' . ($g['s1'] !== null ? 'Bearbeiten' : 'Ergebnis eintragen') . '</a>'
            . '<form method="post" data-confirm="Match gegen „' . e($g['opponent']) . '“ löschen?">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $g['id'] . '"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form></div></td></tr>';
    }
    echo '</tbody></table></div>';
}

/* Einstellungen --------------------------------------------------------------- */
function bs_tu_admin_opts(callable $url): void
{
    $email = bs_tu_opt('email');
    if (is_post()) {
        $email = bs_tu_in('email', 190);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            bs_tu_errors(['Die E-Mail-Adresse ist ungültig.']);
        } else {
            set_setting('turniere_opts', json_encode(['email' => $email, 'privacy_url' => bs_tu_in('privacy_url', 300), 'clan' => bs_tu_in('clan', 80)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            flash('success', 'Gespeichert.');
            redirect($url());
        }
    }
    ?>
    <form method="post" class="card tu-a"><?= csrf_field() ?>
      <div class="field"><label for="to-clan">Name eures Clans</label><input type="text" id="to-clan" name="clan" value="<?= e(bs_tu_opt('clan')) ?>" maxlength="80" placeholder="<?= e(site_name()) ?>"><small>Erscheint bei den Matches. Leer = Name der Website.</small></div>
      <div class="field"><label for="to-mail">Neue Anmeldungen melden an</label><input type="email" id="to-mail" name="email" value="<?= e($email) ?>" placeholder="<?= e(site_contact_email()) ?>"><small>Leer = Adresse aus Einstellungen → E-Mail.</small></div>
      <div class="field"><label for="to-priv">Link zur Datenschutzerklärung</label><input type="text" id="to-priv" name="privacy_url" value="<?= e(bs_tu_opt('privacy_url')) ?>"></div>
      <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
    </form>
    <p class="muted">Die Texte der E-Mails änderst du unter <a href="<?= e(admin_url('settings')) ?>">Einstellungen → E-Mail-Gestaltung</a>.</p>
    <?php
}
