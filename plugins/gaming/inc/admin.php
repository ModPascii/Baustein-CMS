<?php
/**
 * Gaming – Verwaltung mit den Reitern Team, Server, Discord und Streams.
 * Redakteure pflegen das Team. Server und Zugangsdaten ändern nur Administratoren.
 */
defined('CMS') or exit;

function bs_gm_admin(): void
{
    bs_gm_install();
    $admin = user_can('manage_settings');
    $tabs = ($admin ? ['server' => 'Server'] : []) + ['team' => 'Team'] + ($admin ? ['discord' => 'Discord', 'streams' => 'Twitch & YouTube'] : []);
    $tab = (string) ($_GET['tab'] ?? '');
    $tab = isset($tabs[$tab]) ? $tab : (string) array_key_first($tabs);
    $url = fn (array $q = []) => admin_url('plugin', ['slug' => 'gaming', 'tab' => $tab] + $q);

    echo '<style>.card.gm-a-form>input[type=hidden]+.card-title{margin-top:0}.gm-a-form .form-row.is-3{grid-template-columns:repeat(3,minmax(0,1fr))}.gm-a-form{max-width:820px}@media (max-width:760px){.gm-a-form .form-row,.gm-a-form .form-row.is-3{grid-template-columns:1fr}}.gm-a-steps{padding-left:20px;margin:0 0 16px}.gm-a-steps li{margin:4px 0}.gm-a-test{margin:0}</style>';
    echo '<div class="toolbar"><nav class="tabs">';
    foreach ($tabs as $k => $label) {
        echo '<a href="' . e(admin_url('plugin', ['slug' => 'gaming', 'tab' => $k])) . '" class="' . ($k === $tab ? 'is-active' : '') . '">' . e($label) . '</a>';
    }
    echo '</nav>';
    if ($tab === 'server' && !isset($_GET['neu']) && !isset($_GET['edit'])) {
        echo '<a class="btn btn-primary" href="' . e($url(['neu' => 1])) . '">+ Neuer Server</a>';
    } elseif ($tab === 'team' && !isset($_GET['neu']) && !isset($_GET['edit'])) {
        echo '<a class="btn btn-primary" href="' . e($url(['neu' => 1])) . '">+ Neues Mitglied</a>';
    }
    echo '</div>';
    ('bs_gm_admin_' . $tab)($url);
}

function bs_gm_admin_errors(array $errors): void
{
    if ($errors) {
        echo '<div class="notice notice-error">' . implode('<br>', array_map('e', $errors)) . '</div>';
    }
}

function bs_gm_in(string $k, int $max): string
{
    return mb_safe_substr(trim(str_replace("\0", '', is_string($_POST[$k] ?? null) ? $_POST[$k] : '')), $max);
}

/* ---------------------------------------------------------------------------
 * Server
 * ------------------------------------------------------------------------- */
function bs_gm_admin_server(callable $url): void
{
    $servers = bs_gm_servers();
    $errors = [];
    $games = bs_gm_games();
    $id = (string) ($_GET['edit'] ?? '');
    $form = $servers[$id] ?? ['id' => '', 'name' => '', 'game' => 'minecraft', 'host' => '', 'port' => 0, 'qport' => 0, 'cfx' => '', 'text' => '', 'names' => false, 'show_address' => true, 'active' => true];
    $form['address'] = $form['id'] !== '' ? bs_gm_address($form) : '';

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        $pid = (string) ($_POST['id'] ?? '');
        if ($action === 'delete' && isset($servers[$pid])) {
            unset($servers[$pid]);
            bs_gm_save_servers($servers);
            @unlink(bs_gm_dir() . '/server-' . $pid . '.json');
            @unlink(bs_gm_dir() . '/server-' . $pid . '.json.lock');
            flash('success', 'Der Server wurde entfernt.');
            redirect($url());
        }
        if ($action === 'up' && isset($servers[$pid])) {
            $keys = array_keys($servers);
            $i = (int) array_search($pid, $keys, true);
            if ($i > 0) {
                [$keys[$i - 1], $keys[$i]] = [$keys[$i], $keys[$i - 1]];
                bs_gm_save_servers(array_map(fn ($k) => $servers[$k], $keys));
            }
            redirect($url());
        }
        if ($action === 'test' && isset($servers[$pid])) {
            bs_gm_test_flash($servers[$pid]);
            redirect($url());
        }
        if ($action === 'mode') {
            $mode = (string) ($_POST['mode'] ?? '');
            bs_gm_save_opts(['mode' => in_array($mode, ['auto', 'direct', 'service'], true) ? $mode : 'auto', 'steam_key' => bs_gm_in('steam_key', 80)]);
            flash('success', 'Gespeichert.');
            redirect($url());
        }
        if ($action === 'save') {
            $game = (string) ($_POST['game'] ?? '');
            $addr = bs_gm_in('address', 255);
            $qport = (int) ($_POST['qport'] ?? 0);
            $form = ['id' => isset($servers[$pid]) ? $pid : '', 'name' => bs_gm_in('name', 80), 'game' => isset($games[$game]) ? $game : 'minecraft', 'address' => $addr, 'qport' => $qport, 'text' => bs_gm_in('text', 500),
                'names' => !empty($_POST['names']), 'show_address' => !empty($_POST['show_address']), 'active' => !empty($_POST['active'])];
            $a = bs_gm_parse_address($addr, $form['game']);
            if ($form['name'] === '') {
                $errors[] = 'Bitte gib einen Namen ein.';
            }
            if (!$a) {
                $errors[] = 'Die Adresse stimmt nicht. Beispiele: play.example.de oder 123.45.67.89:25565' . ($games[$form['game']][1] === 'cfx' ? ' oder cfx.re/join/abc123' : '') . '.';
            }
            if ($qport < 0 || $qport > 65535) {
                $errors[] = 'Der Abfrage-Port muss zwischen 1 und 65535 liegen.';
            }
            if (!$errors) {
                if ($form['id'] === '') {
                    $form['id'] = 's' . (max(array_merge([0], array_map(fn ($k) => (int) substr($k, 1), array_keys($servers)))) + 1);
                }
                unset($form['address']);
                $servers[$form['id']] = $form + $a;
                bs_gm_save_servers($servers);
                bs_gm_test_flash($servers[$form['id']]);
                redirect($url());
            }
        }
    }

    if (isset($_GET['neu']) || $form['id'] !== '' || $errors) {
        bs_gm_admin_errors($errors);
        ?>
        <form method="post" class="card gm-a-form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($form['id']) ?>">
          <h2 class="card-title"><?= $form['id'] !== '' ? 'Server bearbeiten' : 'Neuer Server' ?></h2>
          <div class="form-row">
            <div class="field"><label for="gs-name">Name</label><input type="text" id="gs-name" name="name" value="<?= e($form['name']) ?>" maxlength="80" required placeholder="z. B. Survival-Server"></div>
            <div class="field"><label for="gs-game">Spiel</label><select id="gs-game" name="game"><?php foreach ($games as $k => $g): ?><option value="<?= e($k) ?>"<?= $k === $form['game'] ? ' selected' : '' ?>><?= e($g[0]) ?></option><?php endforeach; ?></select></div>
          </div>
          <div class="form-row">
            <div class="field"><label for="gs-addr">Adresse</label><input type="text" id="gs-addr" name="address" value="<?= e($form['address']) ?>" maxlength="255" required placeholder="z. B. play.example.de oder 123.45.67.89:25565">
              <small>So, wie Spieler sie eingeben. Bei FiveM und RedM klappt der Link „cfx.re/join/…“ am zuverlässigsten.</small></div>
            <div class="field"><label for="gs-qport">Abfrage-Port (nur Steam-Spiele, meist leer lassen)</label><input type="number" id="gs-qport" name="qport" value="<?= $form['qport'] ? (int) $form['qport'] : '' ?>" min="1" max="65535">
              <small>Manche Spiele beantworten Abfragen auf einem anderen Port, oft „Query Port“ genannt. Er steht in der Verwaltung deines Spielservers.</small></div>
          </div>
          <div class="field"><label for="gs-text">Kurzer Text (optional)</label><textarea id="gs-text" name="text" rows="2" maxlength="500" placeholder="z. B. Survival mit Claims, neue Welt seit März"><?= e($form['text']) ?></textarea></div>
          <label class="check"><input type="checkbox" name="show_address" value="1"<?= $form['show_address'] ? ' checked' : '' ?>><span>Adresse und Verbinden-Knopf auf der Website zeigen</span></label>
          <label class="check"><input type="checkbox" name="names" value="1"<?= $form['names'] ? ' checked' : '' ?>><span>Namen der Spieler zeigen, die online sind (nur Minecraft Java)</span></label>
          <label class="check"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>><span>Auf der Website anzeigen</span></label>
          <div class="form-actions"><button class="btn btn-primary">Speichern und testen</button><a class="btn btn-ghost" href="<?= e($url()) ?>">Abbrechen</a></div>
        </form>
        <?php
        return;
    }

    if (!$servers) {
        ?>
        <div class="card empty"><div class="empty-icon"><?= admin_icon('puzzle') ?></div><h2>Noch kein Server eingetragen</h2>
          <p class="muted">Trage deinen Server ein. Mit dem Block <strong>„Server-Status“</strong> zeigst du dann auf jeder Seite, ob er online ist und wie viele spielen.</p>
          <p><a class="btn btn-primary" href="<?= e($url(['neu' => 1])) ?>">+ Neuer Server</a></p></div>
        <?php
    } else {
        ?>
        <div class="card table-card"><table class="table"><thead><tr><th>Server</th><th>Adresse</th><th>Letzter Stand</th><th class="col-actions"></th></tr></thead><tbody>
        <?php $first = true; foreach ($servers as $s): $st = bs_gm_read('server-' . $s['id']); $r = $st['res'] ?? null; ?>
          <tr>
            <td><a class="row-title" href="<?= e($url(['edit' => $s['id']])) ?>"><?= e($s['name']) ?></a><?= $s['active'] ? '' : ' <span class="badge badge-draft">Ausgeblendet</span>' ?><div class="row-sub"><?= e($games[$s['game']][0]) ?></div></td>
            <td><?= e(bs_gm_address($s)) ?></td>
            <td><?php if (!$st): ?><span class="muted">Noch nicht geprüft</span><?php elseif ($r): ?><span class="badge badge-published">Online</span> <?= $r['players'] !== null ? (int) $r['players'] . ' von ' . (int) $r['max'] : '' ?><?php else: ?><span class="badge badge-trash">Keine Antwort</span><?php endif; ?>
              <?php if ($st): ?><div class="row-sub"><?= e(date('d.m.Y, H:i', (int) $st['time'])) ?> Uhr<?= $r && $r['via'] !== 'direkt' ? ', über ' . e($r['via']) : '' ?></div><?php endif; ?></td>
            <td class="col-actions"><div class="row-actions">
              <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($s['id']) ?>"><button class="btn btn-sm btn-secondary" name="action" value="test">Testen</button></form>
              <?php if (!$first): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($s['id']) ?>"><button class="btn btn-sm btn-ghost" name="action" value="up" title="Nach oben" aria-label="<?= e($s['name']) ?> nach oben">↑</button></form><?php endif; $first = false; ?>
              <a class="btn btn-sm btn-ghost" href="<?= e($url(['edit' => $s['id']])) ?>">Bearbeiten</a>
              <form method="post" data-confirm="Server „<?= e($s['name']) ?>“ entfernen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($s['id']) ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php
    }
    $mode = bs_gm_opt('mode');
    ?>
    <form method="post" class="card gm-a-form"><?= csrf_field() ?><input type="hidden" name="action" value="mode">
      <h2 class="card-title">Wenn dein Webhoster die Abfrage sperrt</h2>
      <p class="muted">Deine Website fragt den Spielserver direkt. Manche Webhoster erlauben das nicht. Dann hilft ein Umweg: für Minecraft der kostenlose Dienst mcstatus.io, für Steam-Spiele die Server-Liste von Steam. Dabei wird nur die Adresse deines Spielservers übertragen, nichts über deine Besucher.</p>
      <div class="field"><label for="gs-mode">Abfrage</label><select id="gs-mode" name="mode">
        <option value="auto"<?= $mode === 'auto' ? ' selected' : '' ?>>Automatisch: direkt, sonst über den Umweg (empfohlen)</option>
        <option value="direct"<?= $mode === 'direct' ? ' selected' : '' ?>>Nur direkt</option>
        <option value="service"<?= $mode === 'service' ? ' selected' : '' ?>>Immer über den Umweg</option></select></div>
      <div class="field"><label for="gs-steam">Steam-Schlüssel (optional)</label><input type="text" id="gs-steam" name="steam_key" value="<?= e(bs_gm_opt('steam_key')) ?>" maxlength="80" autocomplete="off" spellcheck="false">
        <small>Nur nötig, wenn die direkte Abfrage bei Steam-Spielen nicht klappt. Kostenlos unter <a href="https://steamcommunity.com/dev/apikey" target="_blank" rel="noopener noreferrer">steamcommunity.com/dev/apikey</a>.</small></div>
      <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
    </form>
    <?php
}

/** Server sofort abfragen und das Ergebnis verständlich melden */
function bs_gm_test_flash(array $s): void
{
    $st = bs_gm_server_state($s, true);
    $r = $st['res'] ?? null;
    if ($r) {
        flash('success', '„' . $s['name'] . '“ ist online' . ($r['players'] !== null ? ' (' . $r['players'] . ' von ' . $r['max'] . ' Spielern)' : '') . '.'
            . ($r['via'] === 'mcstatus.io' || $r['via'] === 'Steam' ? ' Die direkte Abfrage klappt nicht, darum läuft sie über ' . $r['via'] . '.' : ''));
        return;
    }
    $kind = bs_gm_games()[$s['game']][1];
    $tip = $kind === 'steam' ? ' Prüfe auch den Abfrage-Port. Klappt es trotzdem nicht, trage unten einen Steam-Schlüssel ein.'
        : ($kind === 'cfx' && $s['cfx'] === '' ? ' Nimm am besten den Link „cfx.re/join/…“ deines Servers, der klappt fast immer.' : '');
    flash('error', '„' . $s['name'] . '“ ist eingetragen, antwortet aber nicht. Entweder ist der Server aus, die Adresse stimmt nicht, oder dein Webhoster sperrt die Verbindung.' . $tip);
}

/* ---------------------------------------------------------------------------
 * Team
 * ------------------------------------------------------------------------- */
function bs_gm_admin_team(callable $url): void
{
    $errors = [];
    $row = isset($_GET['edit']) ? q_one('SELECT * FROM {gm_members} WHERE id = ?', [(int) $_GET['edit']]) : null;
    $empty = ['id' => 0, 'name' => '', 'clan_rank' => '', 'game' => '', 'role' => '', 'about' => '', 'photo' => '', 'twitch' => '', 'youtube' => '', 'discord' => '', 'steam' => '', 'website' => '', 'sort' => 0, 'active' => 1];
    $form = $row ?? $empty;
    foreach (['twitch', 'youtube'] as $p) {
        if ($form[$p] !== '') {
            $form[$p] = bs_gm_channel_url($form[$p]);
        }
    }

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        $pid = (int) ($_POST['id'] ?? 0);
        if ($action === 'delete') {
            q('DELETE FROM {gm_members} WHERE id = ?', [$pid]);
            flash('success', 'Das Mitglied wurde entfernt.');
            redirect($url());
        }
        if ($action === 'save') {
            $form = ['id' => $pid, 'name' => bs_gm_in('name', 80), 'clan_rank' => bs_gm_in('clan_rank', 60), 'game' => bs_gm_in('game', 80), 'role' => bs_gm_in('role', 80), 'about' => bs_gm_in('about', 500),
                'photo' => bs_gm_in('photo', 500), 'twitch' => bs_gm_in('twitch', 200), 'youtube' => bs_gm_in('youtube', 200), 'discord' => bs_gm_in('discord', 60), 'steam' => bs_gm_in('steam', 300), 'website' => bs_gm_in('website', 300),
                'sort' => max(0, min(9999, (int) ($_POST['sort'] ?? 0))), 'active' => empty($_POST['active']) ? 0 : 1];
            $data = $form;
            unset($data['id']);
            if ($form['name'] === '') {
                $errors[] = 'Bitte gib einen Namen ein.';
            }
            foreach (['twitch' => 'Twitch', 'youtube' => 'YouTube'] as $p => $label) {
                if ($form[$p] !== '') {
                    $data[$p] = bs_gm_channel($form[$p], $p);
                    if ($data[$p] === '' || strpos($data[$p], $p . ':') !== 0) {
                        $errors[] = 'Den ' . $label . '-Kanal erkenne ich nicht. Am besten kopierst du den Link aus der Adresszeile.';
                    }
                }
            }
            foreach (['steam' => 'Steam-Profil', 'website' => 'Website'] as $k => $label) {
                if ($form[$k] !== '' && !preg_match('~^https?://[^\s<>"]+$~i', $form[$k])) {
                    $errors[] = $label . ': Bitte gib den ganzen Link ein, er beginnt mit https://.';
                }
            }
            if (!$errors) {
                if ($pid > 0 && q_one('SELECT id FROM {gm_members} WHERE id = ?', [$pid])) {
                    db_update('gm_members', $data, 'id = ?', [$pid]);
                } else {
                    db_insert('gm_members', $data + ['created_at' => now()]);
                }
                flash('success', '„' . $form['name'] . '“ ist gespeichert.');
                redirect($url());
            }
        }
    }

    if (isset($_GET['neu']) || $row || $errors) {
        bs_gm_admin_errors($errors);
        $text = function (string $k, string $label, int $max, string $ph = '', string $help = '', string $list = '') use ($form): string {
            return '<div class="field"><label for="gt-' . $k . '">' . e($label) . '</label><input type="text" id="gt-' . $k . '" name="' . $k . '" value="' . e($form[$k]) . '" maxlength="' . $max . '"'
                . ($ph !== '' ? ' placeholder="' . e($ph) . '"' : '') . ($list !== '' ? ' list="' . $list . '"' : '') . '>' . ($help !== '' ? '<small>' . e($help) . '</small>' : '') . '</div>';
        };
        $known = function (string $col): string {
            $h = '<datalist id="gt-list-' . $col . '">';
            foreach (q_all('SELECT DISTINCT ' . $col . ' AS v FROM {gm_members} WHERE ' . $col . " <> '' ORDER BY v") as $r) {
                $h .= '<option value="' . e($r['v']) . '">';
            }
            return $h . '</datalist>';
        };
        ?>
        <form method="post" class="card gm-a-form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
          <h2 class="card-title"><?= $form['id'] ? 'Mitglied bearbeiten' : 'Neues Mitglied' ?></h2>
          <div class="form-row"><?= $text('name', 'Name oder Spielername', 80) ?><?= $text('clan_rank', 'Rang', 60, 'z. B. Leader, Moderator, Mitglied', '', 'gt-list-clan_rank') ?></div>
          <div class="form-row"><?= $text('game', 'Spiel', 80, 'z. B. Counter-Strike 2', '', 'gt-list-game') ?><?= $text('role', 'Rolle', 80, 'z. B. Sniper, Builder, Coach') ?></div>
          <div class="field"><label for="gt-about">Kurztext (optional)</label><textarea id="gt-about" name="about" rows="2" maxlength="500"><?= e($form['about']) ?></textarea></div>
          <div class="field"><span class="label">Bild (optional, sonst erscheinen die Initialen)</span><?= media_input('photo', (string) $form['photo']) ?></div>
          <div class="form-row"><?= $text('twitch', 'Twitch', 200, 'Name oder Link') ?><?= $text('youtube', 'YouTube', 200, '@name oder Link') ?></div>
          <div class="form-row"><?= $text('steam', 'Steam-Profil', 300, 'https://steamcommunity.com/id/…') ?><?= $text('website', 'Website oder anderer Link', 300, 'https://…') ?></div>
          <div class="form-row"><?= $text('discord', 'Discord-Name', 60) ?>
            <div class="field"><label for="gt-sort">Reihenfolge</label><input type="number" id="gt-sort" name="sort" value="<?= (int) $form['sort'] ?>" min="0" max="9999"><small>Kleine Zahlen stehen vorne. Bei gleicher Zahl wird nach Namen sortiert.</small></div></div>
          <?= $known('clan_rank') . $known('game') ?>
          <label class="check"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>><span>Auf der Website anzeigen</span></label>
          <div class="form-actions"><button class="btn btn-primary">Speichern</button><a class="btn btn-ghost" href="<?= e($url()) ?>">Abbrechen</a></div>
        </form>
        <?php
        return;
    }
    $members = bs_gm_members();
    if (!$members) {
        ?>
        <div class="card empty"><div class="empty-icon"><?= admin_icon('users') ?></div><h2>Noch keine Mitglieder</h2>
          <p class="muted">Trage deinen Clan oder dein Server-Team ein. Auf der Website zeigst du es mit dem Block <strong>„Clan / Team“</strong>.</p>
          <p><a class="btn btn-primary" href="<?= e($url(['neu' => 1])) ?>">+ Neues Mitglied</a></p></div>
        <?php
        return;
    }
    ?>
    <div class="card table-card"><table class="table"><thead><tr><th>Name</th><th>Rang</th><th>Spiel und Rolle</th><th class="col-actions"></th></tr></thead><tbody>
    <?php foreach ($members as $m): ?>
      <tr><td><a class="row-title" href="<?= e($url(['edit' => $m['id']])) ?>"><?= e($m['name']) ?></a><?= $m['active'] ? '' : ' <span class="badge badge-draft">Ausgeblendet</span>' ?></td>
        <td><?= e($m['clan_rank']) ?></td><td><?= e(implode(' · ', array_filter([$m['game'], $m['role']], 'strlen'))) ?></td>
        <td class="col-actions"><div class="row-actions"><a class="btn btn-sm btn-secondary" href="<?= e($url(['edit' => $m['id']])) ?>">Bearbeiten</a>
          <form method="post" data-confirm="„<?= e($m['name']) ?>“ aus dem Team entfernen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form></div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php
}

/* ---------------------------------------------------------------------------
 * Discord
 * ------------------------------------------------------------------------- */
function bs_gm_admin_discord(callable $url): void
{
    $errors = [];
    $id = bs_gm_opt('discord_id');
    $invite = bs_gm_opt('discord_invite');
    if (is_post()) {
        $id = bs_gm_in('discord_id', 30);
        $invite = bs_gm_in('discord_invite', 200);
        if ($id !== '' && !preg_match('/^\d{15,22}$/', $id)) {
            $errors[] = 'Die Server-ID besteht nur aus Zahlen (etwa 18 Stellen).';
        }
        if ($invite !== '' && bs_gm_discord_code($invite) === '') {
            $errors[] = 'Den Einladungslink erkenne ich nicht. Er sieht so aus: https://discord.gg/abc123';
        }
        if (!$errors) {
            bs_gm_save_opts(['discord_id' => $id, 'discord_invite' => $invite]);
            $d = bs_gm_discord_state(true);
            if ($d === null) {
                flash('success', 'Gespeichert.');
            } else {
                $bad = [];
                if ($invite !== '' && $d['invite'] !== 'ok') {
                    $bad[] = 'Der Einladungslink ist abgelaufen oder Discord ist nicht erreichbar.';
                }
                if ($id !== '' && $d['widget'] !== 'ok') {
                    $bad[] = $d['widget'] === 'gesperrt' ? 'Das Server-Widget ist in Discord noch ausgeschaltet (Schritt 3).' : ($d['widget'] === 'unbekannt' ? 'Diesen Discord-Server gibt es nicht. Bitte prüfe die Server-ID.' : 'Das Server-Widget antwortet nicht.');
                }
                $bad ? flash('error', 'Gespeichert, aber: ' . implode(' ', $bad)) : flash('success', 'Verbunden mit „' . $d['name'] . '“' . ($d['online'] !== null ? ', gerade ' . $d['online'] . ' online' : '') . '.');
            }
            redirect($url());
        }
    }
    bs_gm_admin_errors($errors);
    ?>
    <form method="post" class="card gm-a-form"><?= csrf_field() ?>
      <h2 class="card-title">Dein Discord-Server</h2>
      <div class="field"><label for="gd-invite">Einladungslink</label><input type="text" id="gd-invite" name="discord_invite" value="<?= e($invite) ?>" maxlength="200" placeholder="https://discord.gg/…">
        <small>Stelle in Discord ein, dass der Link nie abläuft. Er reicht schon für den Beitreten-Knopf und die Zahl der Mitglieder.</small></div>
      <div class="field"><label for="gd-id">Server-ID (optional)</label><input type="text" id="gd-id" name="discord_id" value="<?= e($id) ?>" maxlength="30" inputmode="numeric">
        <small>Nur nötig, wenn du auch Namen oder Sprachkanäle zeigen willst.</small></div>
      <p style="margin-bottom:6px"><strong>So findest du die Server-ID:</strong></p>
      <ol class="gm-a-steps"><li>Öffne in Discord deinen Server und dann <em>Servereinstellungen</em>.</li><li>Klicke auf <em>Widget</em>. Dort steht die Server-ID zum Kopieren.</li><li>Schalte auf derselben Seite <em>Server-Widget aktivieren</em> ein.</li></ol>
      <div class="form-actions"><button class="btn btn-primary">Speichern und testen</button></div>
    </form>
    <p class="muted">Auf der Website zeigst du alles mit dem Block <strong>„Discord“</strong>. Deine Website holt die Zahlen selbst, der Browser deiner Besucher verbindet sich nicht mit Discord.</p>
    <?php
}

/* ---------------------------------------------------------------------------
 * Twitch und YouTube
 * ------------------------------------------------------------------------- */
function bs_gm_admin_streams(callable $url): void
{
    if (is_post()) {
        // Leere Felder bei gespeicherten Schlüsseln heißen „nicht ändern“, zum Löschen gibt es ein Häkchen
        $new = ['twitch_id' => bs_gm_in('twitch_id', 80), 'channels' => bs_gm_in('channels', 5000)];
        foreach (['twitch_secret', 'yt_key'] as $k) {
            if (!empty($_POST[$k . '_del'])) {
                $new[$k] = '';
            } elseif (bs_gm_in($k, 120) !== '') {
                $new[$k] = bs_gm_in($k, 120);
            }
        }
        bs_gm_save_opts($new);
        $bad = [];
        foreach (preg_split('/\R/', $new['channels']) ?: [] as $line) {
            $link = trim(explode('|', $line)[0]);
            if ($link !== '' && bs_gm_channel($link) === '') {
                $bad[] = 'Diesen Kanal erkenne ich nicht: ' . $link;
            }
        }
        $live = bs_gm_live(true);
        foreach (['twitch' => bs_gm_opt('twitch_id') !== '' && bs_gm_opt('twitch_secret') !== '', 'youtube' => bs_gm_opt('yt_key') !== ''] as $p => $on) {
            $err = $on && array_filter(array_keys(bs_gm_channels()), fn ($c) => strpos($c, $p . ':') === 0) ? (string) (bs_gm_read($p)['error'] ?? '') : '';
            if ($err !== '') {
                $bad[] = $err;
            }
        }
        $bad ? flash('error', 'Gespeichert, aber: ' . implode(' ', $bad)) : flash('success', 'Gespeichert.' . (bs_gm_streams_ready() && bs_gm_channels() ? ' Gerade live: ' . count($live) . '.' : ''));
        redirect($url());
    }
    $secret = function (string $k, string $label): string {
        $has = bs_gm_opt($k) !== '';
        return '<div class="field"><label for="gl-' . $k . '">' . e($label) . '</label><input type="password" id="gl-' . $k . '" name="' . $k . '" value="" maxlength="120" autocomplete="off" placeholder="' . ($has ? 'Gespeichert. Leer lassen, um nichts zu ändern' : '') . '">'
            . ($has ? '<label class="check" style="margin-top:8px"><input type="checkbox" name="' . $k . '_del" value="1"><span>Löschen</span></label>' : '') . '</div>';
    };
    $n = count(bs_gm_channels());
    ?>
    <form method="post" class="card gm-a-form"><?= csrf_field() ?>
      <h2 class="card-title">Kanäle</h2>
      <p class="muted"><?= $n === 0 ? 'Noch keine Kanäle.' : ($n === 1 ? '1 Kanal eingetragen.' : $n . ' Kanäle eingetragen.') ?> Kanäle von Mitgliedern trägst du unter „Team“ ein, sie erscheinen automatisch auch hier.</p>
      <div class="field"><label for="gl-ch">Weitere Kanäle (optional)</label><textarea id="gl-ch" name="channels" rows="3" placeholder="https://www.twitch.tv/meinclan | Mein Clan"><?= e(bs_gm_opt('channels')) ?></textarea>
        <small>Ein Link pro Zeile. Nach einem senkrechten Strich kannst du einen Namen angeben.</small></div>

      <h2 class="card-title">Twitch</h2>
      <ol class="gm-a-steps"><li>Öffne <a href="https://dev.twitch.tv/console/apps" target="_blank" rel="noopener noreferrer">dev.twitch.tv/console/apps</a>, melde dich an und klicke auf <em>Anwendung registrieren</em>.</li>
        <li>Name: frei wählbar. OAuth-Redirect-URL: <code><?= e(preg_replace('~^http://~', 'https://', trusted_absolute_url(url('')))) ?></code>. Kategorie: <em>Website Integration</em>. Client-Typ: <em>Vertraulich</em>.</li>
        <li>Kopiere die Client-ID, klicke auf <em>Neues Geheimnis</em> und kopiere es ebenfalls.</li></ol>
      <div class="form-row"><div class="field"><label for="gl-id">Client-ID</label><input type="text" id="gl-id" name="twitch_id" value="<?= e(bs_gm_opt('twitch_id')) ?>" maxlength="80" autocomplete="off" spellcheck="false"></div><?= $secret('twitch_secret', 'Client-Geheimnis') ?></div>

      <h2 class="card-title">YouTube</h2>
      <ol class="gm-a-steps"><li>Öffne <a href="https://console.cloud.google.com/apis/library/youtube.googleapis.com" target="_blank" rel="noopener noreferrer">die Google-Konsole</a>, lege ein Projekt an und schalte die <em>YouTube Data API v3</em> ein.</li>
        <li>Lege unter <em>Anmeldedaten</em> einen <em>API-Schlüssel</em> an und beschränke ihn auf die YouTube Data API v3.</li></ol>
      <div class="form-row"><?= $secret('yt_key', 'API-Schlüssel') ?></div>
      <div class="form-actions"><button class="btn btn-primary">Speichern und testen</button></div>
    </form>
    <p class="muted">Beides ist kostenlos, und du brauchst nur das, was dein Team benutzt. Auf der Website zeigst du alles mit dem Block <strong>„Twitch &amp; YouTube live“</strong>. Im Block „Clan / Team“ erscheint bei Mitgliedern, die gerade streamen, ein „Live“-Knopf.</p>
    <?php
}
