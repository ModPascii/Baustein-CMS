<?php
/**
 * Forum – Verwaltung (Mitglieder, Bereiche, Einstellungen)
 */
defined('CMS') or exit;

function bs_fo_admin_page(): void
{
    bs_fo_install();
    bs_fo_cron();
    $base = admin_url('plugin', ['slug' => 'forum']);
    $tab = (string) ($_GET['tab'] ?? 'mitglieder');
    if (!in_array($tab, ['mitglieder', 'bereiche', 'einstellungen'], true)) {
        $tab = 'mitglieder';
    }
    if (is_post()) {
        bs_fo_admin_post($base);
    }

    $counts = bs_fo_mod_counts();
    $forumUrl = trusted_absolute_url(bs_fo_url());
    ?>
    <style>
      .fo-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 20px; }
      .fo-head p { margin: 0; }
      .fo-tasks { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 12px 0 0; padding: 0; list-style: none; }
      .fo-tasks strong { font-variant-numeric: tabular-nums; }
      .fo-who { display: flex; align-items: center; gap: 11px; }
      .fo-av { width: 34px; height: 34px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; flex: none; font-size: 12.5px; font-weight: 700; color: #fff; background: hsl(var(--h) 32% 44%); text-transform: uppercase; }
      .fo-who .row-sub { overflow-wrap: anywhere; }
      .fo-av.is-gone { background: #8a919e; }
      .fo-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
      .fo-actions details { position: relative; }
      .fo-actions details > summary { list-style: none; cursor: pointer; }
      .fo-actions details > summary::-webkit-details-marker { display: none; }
      .fo-actions .fo-pop { position: absolute; right: 0; top: calc(100% + 6px); z-index: 20; width: 300px; background: var(--raised, #fff); border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow-lg, 0 12px 32px rgba(15, 23, 42, .14)); padding: 14px; text-align: left; white-space: normal; }
      .fo-actions .fo-pop .field:last-of-type { margin-bottom: 10px; }
      .fo-desc { color: var(--muted); font-size: 13px; max-width: 420px; }
      .fo-copy { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
      .fo-copy input { flex: 1; min-width: 220px; font-family: ui-monospace, Consolas, monospace; font-size: 12.5px; }
      @media (max-width: 700px) { .fo-actions .fo-pop { width: min(300px, 80vw); } }
    </style>

    <div class="card">
      <div class="fo-head">
        <div>
          <p>Dein Forum: <a href="<?= e(bs_fo_url()) ?>" target="_blank" rel="noopener"><strong><?= e($forumUrl) ?></strong></a></p>
          <p class="muted small" style="margin-top:4px">Tipp: Unter <a href="<?= e(admin_url('menus')) ?>">Menüs</a> kannst du das Forum mit der Adresse <code>/<?= e(bs_fo_base()) ?></code> ins Menü aufnehmen.</p>
        </div>
        <a class="btn btn-secondary" href="<?= e(bs_fo_url()) ?>" target="_blank" rel="noopener">Forum öffnen</a>
      </div>
      <?php if ($counts['total']): ?>
        <ul class="fo-tasks">
          <?php if ($counts['posts']): ?><li><strong><?= $counts['posts'] ?></strong> <?= $counts['posts'] === 1 ? 'Beitrag wartet' : 'Beiträge warten' ?> auf Freigabe</li><?php endif; ?>
          <?php if ($counts['reports']): ?><li><strong><?= $counts['reports'] ?></strong> <?= $counts['reports'] === 1 ? 'Meldung ist' : 'Meldungen sind' ?> offen</li><?php endif; ?>
          <?php if ($counts['members']): ?><li><strong><?= $counts['members'] ?></strong> <?= $counts['members'] === 1 ? 'neues Mitglied wartet' : 'neue Mitglieder warten' ?> auf Freischaltung</li><?php endif; ?>
          <li><a href="<?= e(bs_fo_url('moderation')) ?>" target="_blank" rel="noopener">Zur Moderation im Forum</a></li>
        </ul>
      <?php endif; ?>
    </div>

    <div class="toolbar">
      <nav class="tabs">
        <a href="<?= e($base) ?>" class="<?= $tab === 'mitglieder' ? 'is-active' : '' ?>">Mitglieder</a>
        <a href="<?= e($base . '&tab=bereiche') ?>" class="<?= $tab === 'bereiche' ? 'is-active' : '' ?>">Bereiche</a>
        <a href="<?= e($base . '&tab=einstellungen') ?>" class="<?= $tab === 'einstellungen' ? 'is-active' : '' ?>">Einstellungen</a>
      </nav>
      <?php if ($tab === 'bereiche'): ?><a class="btn btn-primary" href="<?= e($base . '&tab=bereiche&neu=1') ?>">+ Neuer Bereich</a><?php endif; ?>
    </div>
    <?php
    if ($tab === 'mitglieder') {
        bs_fo_admin_members($base);
    } elseif ($tab === 'bereiche') {
        bs_fo_admin_categories($base);
    } else {
        bs_fo_admin_settings();
    }
}

function bs_fo_admin_av(array $m): string
{
    return str_replace(['bsf-av', 'bsf-av-s'], ['fo-av', ''], bs_fo_avatar($m));
}

/* ---------------------------------------------------------------------------
 * Speichern
 * ------------------------------------------------------------------------- */
function bs_fo_admin_post(string $base): void
{
    $action = (string) ($_POST['action'] ?? '');
    $back = (string) ($_POST['back'] ?? '');
    $backUrl = $base . (preg_match('/^[a-z&=0-9]+$/', $back) ? '&' . $back : '');

    /* Mitglieder ------------------------------------------------------------- */
    if (strpos($action, 'm_') === 0) {
        $m = bs_fo_member((int) ($_POST['id'] ?? 0));
        if (!$m || $m['status'] === 'deleted') {
            redirect($backUrl);
        }
        $name = (string) $m['name'];
        switch ($action) {
            case 'm_approve':
                if ($m['status'] === 'pending') {
                    bs_fo_approve_member($m);
                    flash('success', $name . ' ist freigeschaltet und wurde per E-Mail informiert.');
                }
                break;
            case 'm_confirm':
                if ($m['status'] === 'unconfirmed') {
                    db_update('fo_members', ['status' => 'active'], 'id = ?', [$m['id']]);
                    flash('success', $name . ' ist jetzt freigeschaltet und kann sich anmelden.');
                }
                break;
            case 'm_reject':
                if (in_array($m['status'], ['pending', 'unconfirmed'], true) && !(int) $m['posts']) {
                    q('DELETE FROM {fo_members} WHERE id = ?', [$m['id']]);
                    flash('success', 'Die Anmeldung von ' . $name . ' wurde gelöscht.');
                }
                break;
            case 'm_ban':
            case 'm_unban':
                if (!(int) $m['user_id'] && in_array($m['status'], ['active', 'banned'], true)) {
                    db_update('fo_members', ['status' => $action === 'm_ban' ? 'banned' : 'active', 'remember_hash' => '', 'remember_until' => null], 'id = ?', [$m['id']]);
                    flash('success', $action === 'm_ban' ? $name . ' ist gesperrt.' : 'Die Sperre für ' . $name . ' ist aufgehoben.');
                }
                break;
            case 'm_mod':
            case 'm_unmod':
                if (!(int) $m['user_id'] && $m['status'] === 'active') {
                    db_update('fo_members', ['role' => $action === 'm_mod' ? 'mod' : 'member'], 'id = ?', [$m['id']]);
                    flash('success', $action === 'm_mod' ? $name . ' ist jetzt Moderator und kann Beiträge freigeben, verschieben und löschen.' : $name . ' ist kein Moderator mehr.');
                }
                break;
            case 'm_rename':
                $new = mb_safe_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['name'] ?? ''))), 40);
                if ($new === $name) {
                    break;
                }
                if (($p = bs_fo_name_problem($new, (int) $m['id'])) !== null) {
                    flash('error', str_replace(['Dein Name', 'Diesen Namen kannst du', 'Bitte wähle'], ['Der Name', 'Diesen Namen kann man', 'Bitte wähle'], $p));
                } else {
                    db_update('fo_members', ['name' => $new], 'id = ?', [$m['id']]);
                    flash('success', $name . ' heißt jetzt ' . $new . '.');
                }
                break;
            case 'm_delete':
                if (!(int) $m['user_id']) {
                    bs_fo_delete_member($m, !empty($_POST['posts']));
                    flash('success', 'Das Konto von ' . $name . ' wurde gelöscht' . (!empty($_POST['posts']) ? ', zusammen mit allen Beiträgen.' : '. Die Beiträge stehen jetzt unter „Gelöschtes Mitglied“.'));
                }
                break;
        }
        redirect($backUrl);
    }

    /* Bereiche --------------------------------------------------------------- */
    if ($action === 'cat_save') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = mb_safe_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['name'] ?? ''))), 120);
        if ($name === '') {
            flash('error', 'Bitte gib einen Namen für den Bereich ein.');
            redirect($base . '&tab=bereiche&' . ($id ? 'edit=' . $id : 'neu=1'));
        }
        $slug = slugify(trim((string) ($_POST['slug'] ?? '')) ?: $name) ?: 'bereich';
        $slug = substr($slug, 0, 100);
        $try = $slug;
        for ($i = 2; (int) q_val('SELECT COUNT(*) FROM {fo_categories} WHERE slug = ? AND id <> ?', [$try, $id]); $i++) {
            $try = $slug . '-' . $i;
        }
        $row = ['name' => $name, 'slug' => $try, 'description' => mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST['description'] ?? ''))), 500),
            'sort' => max(0, min(9999, (int) ($_POST['sort'] ?? 0))), 'locked' => !empty($_POST['locked']) ? 1 : 0];
        if ($id && q_one('SELECT id FROM {fo_categories} WHERE id = ?', [$id])) {
            db_update('fo_categories', $row, 'id = ?', [$id]);
        } else {
            db_insert('fo_categories', $row + ['created_at' => now()]);
        }
        flash('success', 'Bereich „' . $name . '“ gespeichert.');
        redirect($base . '&tab=bereiche');
    }

    if ($action === 'cat_delete') {
        $c = q_one('SELECT * FROM {fo_categories} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
        if ($c) {
            $n = (int) q_val('SELECT COUNT(*) FROM {fo_topics} WHERE category_id = ?', [$c['id']]);
            $to = (string) ($_POST['move'] ?? '');
            if ($n && $to === 'delete') {
                foreach (q_all('SELECT * FROM {fo_topics} WHERE category_id = ?', [$c['id']]) as $t) {
                    bs_fo_delete_topic($t);
                }
            } elseif ($n) {
                $target = q_one('SELECT * FROM {fo_categories} WHERE id = ? AND id <> ?', [(int) $to, $c['id']]);
                if (!$target) {
                    flash('error', 'Bitte wähle, wohin die Themen aus „' . $c['name'] . '“ verschoben werden sollen.');
                    redirect($base . '&tab=bereiche');
                }
                db_update('fo_topics', ['category_id' => (int) $target['id']], 'category_id = ?', [$c['id']]);
                bs_fo_sync_cat((int) $target['id']);
            }
            q('DELETE FROM {fo_categories} WHERE id = ?', [$c['id']]);
            flash('success', 'Bereich „' . $c['name'] . '“ gelöscht.' . ($n && $to !== 'delete' ? ' Die Themen wurden verschoben.' : ''));
        }
        redirect($base . '&tab=bereiche');
    }

    /* Einstellungen ---------------------------------------------------------- */
    if ($action === 'settings') {
        $line = function (string $k, int $max): string {
            return mb_safe_substr(trim((string) preg_replace('/\s+/u', ' ', str_replace("\0", '', (string) ($_POST[$k] ?? '')))), $max);
        };
        $text = function (string $k, int $max): string {
            return mb_safe_substr(trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], (string) ($_POST[$k] ?? ''))), $max);
        };
        $warn = [];
        $slug = slugify($line('slug', 60));
        $reserved = ['', 'admin', 'plugins', 'themes', 'uploads', 'data', 'core', 'tools', 'blog', 'suche', 'feed', 'sitemap-xml', 'robots-txt', 'newsletter', 'terminbuchung', 'index-php', 'install-php'];
        if (in_array($slug, $reserved, true)) {
            $warn[] = 'Die Adresse „' . ($slug === '' ? '(leer)' : $slug) . '“ ist nicht möglich. Das Forum bleibt unter /' . bs_fo_base() . '.';
            $slug = bs_fo_base();
        }
        $title = $line('title', 60);
        $opts = [
            'title' => $title !== '' ? $title : 'Forum',
            'intro' => $text('intro', 600),
            'slug' => $slug,
            'register' => in_array($_POST['register'] ?? '', ['open', 'approval', 'closed'], true) ? (string) $_POST['register'] : 'open',
            'guests' => !empty($_POST['guests']) ? '1' : '0',
            'premod' => (string) max(0, min(20, (int) ($_POST['premod'] ?? 0))),
            'notify' => in_array($_POST['notify'] ?? '', ['none', 'reports', 'all'], true) ? (string) $_POST['notify'] : 'reports',
            'edit' => (string) max(0, min(10080, (int) ($_POST['edit'] ?? 0))),
            'links' => (string) max(0, min(100, (int) ($_POST['links'] ?? 0))),
            'privacy' => $line('privacy', 300),
            'rules' => $text('rules', 3000),
        ];
        foreach ($opts as $k => $v) {
            set_setting('fo_' . $k, $v);
        }
        if ((int) q_val("SELECT COUNT(*) FROM {posts} WHERE slug = ? AND type = 'page' AND (parent_id IS NULL OR parent_id = 0)", [$slug])) {
            $warn[] = 'Es gibt schon eine Seite mit der Adresse /' . $slug . '. Unter dieser Adresse erscheint jetzt das Forum statt der Seite.';
        }
        flash($warn ? 'warning' : 'success', $warn ? 'Einstellungen gespeichert. ' . implode(' ', $warn) : 'Einstellungen gespeichert.');
        redirect($base . '&tab=einstellungen');
    }
    redirect($backUrl);
}

/* ---------------------------------------------------------------------------
 * Mitglieder
 * ------------------------------------------------------------------------- */
function bs_fo_admin_members(string $base): void
{
    $views = ['' => 'Aktiv', 'warten' => 'Warten auf Freischaltung', 'unbestaetigt' => 'Nicht bestätigt', 'gesperrt' => 'Gesperrt', 'team' => 'Team & Moderatoren'];
    $view = (string) ($_GET['ansicht'] ?? '');
    if (!isset($views[$view])) {
        $view = '';
    }
    $where = [
        '' => "status = 'active'",
        'warten' => "status = 'pending'",
        'unbestaetigt' => "status = 'unconfirmed'",
        'gesperrt' => "status = 'banned'",
        'team' => "status = 'active' AND (role = 'mod' OR user_id > 0)",
    ];
    $n = [];
    foreach ($where as $k => $w) {
        $n[$k] = (int) q_val('SELECT COUNT(*) FROM {fo_members} WHERE ' . $w);
    }
    $q = mb_safe_substr(trim((string) ($_GET['q'] ?? '')), 60);
    $sql = $where[$view];
    $params = [];
    if ($q !== '') {
        $sql .= " AND (LOWER(name) LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], bs_fo_lower($q)) . '%';
        $params = [$like, $like];
    }
    $rows = q_all('SELECT * FROM {fo_members} WHERE ' . $sql . ' ORDER BY ' . ($view === '' || $view === 'team' ? 'last_seen DESC, id DESC' : 'id DESC') . ' LIMIT 200', $params);
    $backBase = 'ansicht=' . $view;
    $register = bs_fo_opt('register');
    ?>
    <div class="toolbar">
      <nav class="tabs">
        <?php foreach ($views as $k => $l):
            if (($k === 'warten' && !$n[$k] && $register !== 'approval') || ($k !== '' && $k !== 'team' && $k !== 'warten' && !$n[$k] && $view !== $k)) {
                continue;
            } ?>
          <a href="<?= e($base . ($k !== '' ? '&ansicht=' . $k : '')) ?>" class="<?= $view === $k ? 'is-active' : '' ?>"><?= e($l) ?> <span><?= $n[$k] ?></span></a>
        <?php endforeach; ?>
      </nav>
      <form method="get" class="search" action="<?= e(admin_url()) ?>">
        <input type="hidden" name="p" value="plugin"><input type="hidden" name="slug" value="forum"><?php if ($view !== ''): ?><input type="hidden" name="ansicht" value="<?= e($view) ?>"><?php endif; ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name oder E-Mail suchen …" aria-label="Mitglieder durchsuchen">
      </form>
    </div>
    <?php if ($view === 'unbestaetigt'): ?>
      <div class="notice notice-info">Diese Personen haben sich registriert, aber noch nicht auf den Link in der Bestätigungs-E-Mail geklickt. Nach 8 Tagen werden sie automatisch gelöscht.</div>
    <?php endif; ?>
    <?php if (!$rows): ?>
      <div class="card empty">
        <h2><?= $q !== '' ? 'Niemanden gefunden' : ($view === '' ? 'Noch keine Mitglieder' : 'Hier ist gerade niemand') ?></h2>
        <?php if ($view === '' && $q === ''): ?><p class="muted">Sobald sich jemand im Forum registriert und die E-Mail-Adresse bestätigt hat, erscheint er hier.</p><?php endif; ?>
      </div>
    <?php return;
    endif; ?>
    <div class="card table-card">
      <table class="table">
        <thead><tr><th>Mitglied</th><th>Beiträge</th><th>Zuletzt da</th><th class="col-actions"></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $m):
            $linked = (int) $m['user_id'] > 0;
            $id = (int) $m['id']; ?>
          <tr>
            <td><div class="fo-who"><?= bs_fo_admin_av($m) ?><div>
              <span class="row-title"><?= e($m['name']) ?></span>
              <?php if ($linked): ?> <span class="badge badge-home">Team</span><?php elseif ($m['role'] === 'mod'): ?> <span class="badge badge-home">Moderator</span><?php endif; ?>
              <?php if ($m['status'] === 'banned'): ?> <span class="badge badge-trash">Gesperrt</span><?php endif; ?>
              <div class="row-sub"><?= $m['email'] !== '' ? '<a href="mailto:' . e($m['email']) . '">' . e($m['email']) . '</a>' : '<span class="muted">keine E-Mail</span>' ?> · dabei seit <?= e(format_date((string) $m['created_at'])) ?></div>
            </div></div></td>
            <td class="fo-num"><?= number_format((int) $m['posts'], 0, ',', '.') ?></td>
            <td class="fo-num"><?= $m['last_seen'] ? bs_fo_ago((string) $m['last_seen']) : '<span class="muted">noch nie</span>' ?></td>
            <td class="col-actions"><div class="row-actions fo-actions">
              <?php if ($m['status'] === 'pending'): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>"><button class="btn btn-sm btn-primary" name="action" value="m_approve">Freischalten</button></form>
              <?php elseif ($m['status'] === 'unconfirmed'): ?>
                <form method="post" data-confirm="<?= e($m['name']) ?> freischalten, ohne dass die E-Mail-Adresse bestätigt wurde?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>"><button class="btn btn-sm btn-secondary" name="action" value="m_confirm">Trotzdem freischalten</button></form>
              <?php endif; ?>
              <?php if (in_array($m['status'], ['pending', 'unconfirmed'], true) && !(int) $m['posts']): ?>
                <form method="post" data-confirm="Die Anmeldung von <?= e($m['name']) ?> löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="m_reject">Löschen</button></form>
              <?php endif; ?>
              <?php if (!$linked && in_array($m['status'], ['active', 'banned'], true)): ?>
                <a class="btn btn-sm btn-ghost" href="<?= e(bs_fo_member_url($m)) ?>" target="_blank" rel="noopener">Profil</a>
                <details><summary class="btn btn-sm btn-secondary">Mehr</summary><div class="fo-pop">
                  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>">
                    <div class="field"><label for="fo-rn<?= $id ?>">Name</label><input type="text" id="fo-rn<?= $id ?>" name="name" value="<?= e($m['name']) ?>" maxlength="30" required></div>
                    <button class="btn btn-sm btn-secondary" name="action" value="m_rename">Umbenennen</button>
                  </form>
                  <hr style="border:0;border-top:1px solid var(--border);margin:14px 0">
                  <?php if ($m['status'] === 'active'): ?>
                    <form method="post" style="margin-bottom:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>">
                      <button class="btn btn-sm btn-ghost" name="action" value="<?= $m['role'] === 'mod' ? 'm_unmod' : 'm_mod' ?>"><?= $m['role'] === 'mod' ? 'Kein Moderator mehr' : 'Zum Moderator machen' ?></button></form>
                    <form method="post" style="margin-bottom:8px" data-confirm="<?= e($m['name']) ?> sperren? Das Mitglied kann sich dann nicht mehr anmelden."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>">
                      <button class="btn btn-sm btn-ghost" name="action" value="m_ban">Sperren</button></form>
                  <?php else: ?>
                    <form method="post" style="margin-bottom:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>">
                      <button class="btn btn-sm btn-ghost" name="action" value="m_unban">Sperre aufheben</button></form>
                  <?php endif; ?>
                  <form method="post" data-confirm="Das Konto von <?= e($m['name']) ?> endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($backBase) ?>">
                    <label class="check" style="margin-bottom:8px"><input type="checkbox" name="posts" value="1"> <span>Auch alle Beiträge löschen</span></label>
                    <button class="btn btn-sm btn-ghost danger" name="action" value="m_delete">Konto löschen</button></form>
                </div></details>
              <?php elseif ($linked): ?>
                <span class="muted small" title="Dieses Konto gehört zur Verwaltung der Website und wird unter „Benutzer“ verwaltet.">Konto der Verwaltung</span>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if (count($rows) >= 200): ?><p class="muted small">Es werden die ersten 200 angezeigt. Nutze die Suche, um jemanden zu finden.</p><?php endif; ?>
    <?php
}

/* ---------------------------------------------------------------------------
 * Bereiche
 * ------------------------------------------------------------------------- */
function bs_fo_admin_categories(string $base): void
{
    $edit = null;
    if (($eid = (int) ($_GET['edit'] ?? 0))) {
        $edit = q_one('SELECT * FROM {fo_categories} WHERE id = ?', [$eid]);
    } elseif (isset($_GET['neu'])) {
        $edit = ['id' => 0, 'name' => '', 'slug' => '', 'description' => '', 'locked' => 0, 'sort' => (int) q_val('SELECT COALESCE(MAX(sort), 0) + 1 FROM {fo_categories}')];
    }
    if ($edit) {
        ?>
        <form method="post" class="card narrow-card">
          <h2 class="card-title"><?= $edit['id'] ? 'Bereich bearbeiten' : 'Neuer Bereich' ?></h2>
          <?= csrf_field() ?><input type="hidden" name="action" value="cat_save"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
          <div class="field"><label for="fo-cn">Name</label><input type="text" id="fo-cn" name="name" value="<?= e($edit['name']) ?>" maxlength="120" required placeholder="z. B. Fragen &amp; Hilfe"></div>
          <div class="field"><label for="fo-cd">Beschreibung (optional)</label><textarea id="fo-cd" name="description" rows="2" maxlength="500" placeholder="Ein Satz, worum es hier geht"><?= e((string) $edit['description']) ?></textarea></div>
          <div class="form-row">
            <div class="field"><label for="fo-cs">Adresse</label><input type="text" id="fo-cs" name="slug" value="<?= e($edit['slug']) ?>" maxlength="100" placeholder="wird aus dem Namen erstellt"><small>/<?= e(bs_fo_base()) ?>/bereich/…</small></div>
            <div class="field"><label for="fo-co">Reihenfolge</label><input type="number" id="fo-co" name="sort" min="0" max="9999" value="<?= (int) $edit['sort'] ?>"><small>Kleinere Zahlen stehen weiter oben.</small></div>
          </div>
          <label class="check"><input type="checkbox" name="locked" value="1"<?= (int) $edit['locked'] ? ' checked' : '' ?>> <span>Nur das Team darf hier neue Themen starten<br><span class="muted">Gut für Ankündigungen. Mitglieder können trotzdem antworten.</span></span></label>
          <div class="form-actions"><button class="btn btn-primary">Speichern</button><a class="btn btn-ghost" href="<?= e($base . '&tab=bereiche') ?>">Abbrechen</a></div>
        </form>
        <?php
        return;
    }
    $cats = q_all('SELECT * FROM {fo_categories} ORDER BY sort, id');
    if (!$cats) {
        ?>
        <div class="card empty"><h2>Noch keine Bereiche</h2><p class="muted">Lege mindestens einen Bereich an, damit Mitglieder Themen starten können.</p>
          <p><a class="btn btn-primary" href="<?= e($base . '&tab=bereiche&neu=1') ?>">+ Neuer Bereich</a></p></div>
        <?php
        return;
    }
    ?>
    <div class="card table-card">
      <table class="table">
        <thead><tr><th>Bereich</th><th>Themen</th><th>Beiträge</th><th class="col-actions"></th></tr></thead>
        <tbody>
        <?php foreach ($cats as $c):
            $topics = (int) q_val('SELECT COUNT(*) FROM {fo_topics} WHERE category_id = ?', [$c['id']]);
            $others = array_filter($cats, function ($o) use ($c) {
                return (int) $o['id'] !== (int) $c['id'];
            }); ?>
          <tr>
            <td><a class="row-title" href="<?= e($base . '&tab=bereiche&edit=' . (int) $c['id']) ?>"><?= e($c['name']) ?></a>
              <?php if ((int) $c['locked']): ?> <span class="badge">Nur Team</span><?php endif; ?>
              <?php if (trim((string) $c['description']) !== ''): ?><div class="fo-desc"><?= e($c['description']) ?></div><?php endif; ?></td>
            <td class="fo-num"><?= number_format((int) $c['topics'], 0, ',', '.') ?></td>
            <td class="fo-num"><?= number_format((int) $c['posts'], 0, ',', '.') ?></td>
            <td class="col-actions"><div class="row-actions fo-actions">
              <a class="btn btn-sm btn-ghost" href="<?= e(bs_fo_cat_url($c)) ?>" target="_blank" rel="noopener">Ansehen</a>
              <a class="btn btn-sm btn-secondary" href="<?= e($base . '&tab=bereiche&edit=' . (int) $c['id']) ?>">Bearbeiten</a>
              <?php if (!$topics): ?>
                <form method="post" data-confirm="Bereich „<?= e($c['name']) ?>“ löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="cat_delete">Löschen</button></form>
              <?php else: ?>
                <details><summary class="btn btn-sm btn-ghost danger">Löschen</summary><div class="fo-pop">
                  <form method="post" data-confirm="Bereich „<?= e($c['name']) ?>“ jetzt löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <div class="field"><label for="fo-mv<?= (int) $c['id'] ?>">Was passiert mit den <?= $topics === 1 ? 'einem Thema' : $topics . ' Themen' ?>?</label>
                      <select id="fo-mv<?= (int) $c['id'] ?>" name="move">
                        <?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>">Verschieben nach „<?= e($o['name']) ?>“</option><?php endforeach; ?>
                        <option value="delete">Alle Themen mit löschen</option>
                      </select></div>
                    <button class="btn btn-sm btn-primary" name="action" value="cat_delete">Bereich löschen</button></form>
                </div></details>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
}

/* ---------------------------------------------------------------------------
 * Einstellungen
 * ------------------------------------------------------------------------- */
function bs_fo_admin_settings(): void
{
    $reg = bs_fo_opt('register');
    $premod = (int) bs_fo_opt('premod');
    ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="settings">
      <div class="card narrow-card">
        <h2 class="card-title">Allgemein</h2>
        <div class="form-row">
          <div class="field"><label for="fo-t">Name des Forums</label><input type="text" id="fo-t" name="title" value="<?= e(bs_fo_opt('title')) ?>" maxlength="60"></div>
          <div class="field"><label for="fo-s">Adresse</label><input type="text" id="fo-s" name="slug" value="<?= e(bs_fo_base()) ?>" maxlength="60"><small><?= e(trusted_absolute_url(url(''))) ?><?= e(bs_fo_base()) ?></small></div>
        </div>
        <div class="field"><label for="fo-i">Begrüßung auf der Startseite des Forums</label><textarea id="fo-i" name="intro" rows="2" maxlength="600"><?= e(bs_fo_opt('intro')) ?></textarea></div>
        <label class="check"><input type="checkbox" name="guests" value="1"<?= bs_fo_opt('guests') === '1' ? ' checked' : '' ?>> <span>Besucher ohne Konto dürfen mitlesen<br><span class="muted">Ohne Haken sehen nur angemeldete Mitglieder die Beiträge.</span></span></label>
      </div>

      <div class="card narrow-card">
        <h2 class="card-title">Registrierung</h2>
        <label class="check"><input type="radio" name="register" value="open"<?= $reg === 'open' ? ' checked' : '' ?>> <span><strong>Offen</strong> – jeder kann sich registrieren<br><span class="muted">Nach dem Klick auf den Link in der Bestätigungs-E-Mail kann man sofort mitschreiben.</span></span></label>
        <label class="check"><input type="radio" name="register" value="approval"<?= $reg === 'approval' ? ' checked' : '' ?>> <span><strong>Mit Freischaltung</strong> – du schaltest neue Mitglieder selbst frei</span></label>
        <label class="check"><input type="radio" name="register" value="closed"<?= $reg === 'closed' ? ' checked' : '' ?>> <span><strong>Geschlossen</strong> – keine neuen Registrierungen</span></label>
        <div class="field" style="margin-top:14px"><label for="fo-r">Forenregeln</label><textarea id="fo-r" name="rules" rows="5" maxlength="3000"><?= e(bs_fo_opt('rules')) ?></textarea><small>Eine Regel pro Zeile. Neue Mitglieder müssen sie bei der Registrierung bestätigen.</small></div>
        <div class="field"><label for="fo-p">Link zur Datenschutzerklärung</label><input type="text" id="fo-p" name="privacy" value="<?= e(bs_fo_opt('privacy')) ?>" maxlength="300"><small>Ergänze dort, dass im Forum Name, E-Mail-Adresse und Beiträge gespeichert werden.</small></div>
      </div>

      <div class="card narrow-card">
        <h2 class="card-title">Schutz vor Spam</h2>
        <div class="form-row">
          <div class="field"><label for="fo-pm">Neue Mitglieder vorher prüfen</label>
            <select id="fo-pm" name="premod">
              <?php foreach ([0 => 'Nein, sofort sichtbar', 1 => 'Den ersten Beitrag prüfen', 3 => 'Die ersten 3 Beiträge prüfen', 5 => 'Die ersten 5 Beiträge prüfen'] as $k => $l): ?><option value="<?= $k ?>"<?= $premod === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
              <?php if (!in_array($premod, [0, 1, 3, 5], true)): ?><option value="<?= $premod ?>" selected>Die ersten <?= $premod ?> Beiträge prüfen</option><?php endif; ?>
            </select><small>Du gibst diese Beiträge in der Moderation frei.</small></div>
          <div class="field"><label for="fo-l">Links anklickbar ab … Beiträgen</label><input type="number" id="fo-l" name="links" min="0" max="100" value="<?= e(bs_fo_opt('links')) ?>"><small>Vorher erscheinen Links nur als Text. Das macht das Forum für Werbe-Spam uninteressant.</small></div>
        </div>
        <div class="field"><label for="fo-e">Eigene Beiträge bearbeiten bis (Minuten danach)</label><input type="number" id="fo-e" name="edit" min="0" max="10080" value="<?= e(bs_fo_opt('edit')) ?>" style="max-width:140px"><small>0 = immer. Das Team kann alle Beiträge jederzeit bearbeiten.</small></div>
      </div>

      <div class="card narrow-card">
        <h2 class="card-title">E-Mails an dich</h2>
        <div class="field"><label for="fo-n">Wann möchtest du eine E-Mail bekommen?</label>
          <select id="fo-n" name="notify">
            <?php foreach (['reports' => 'Bei Meldungen und wenn etwas auf Freigabe wartet', 'all' => 'Zusätzlich bei jedem neuen Beitrag und Mitglied', 'none' => 'Nie'] as $k => $l): ?><option value="<?= $k ?>"<?= bs_fo_opt('notify') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select><small>Die E-Mails gehen an <?= e(bs_fo_admin_mail() ?: 'die Kontaktadresse aus den Einstellungen') ?>.</small></div>
      </div>
      <div class="form-actions"><button class="btn btn-primary">Einstellungen speichern</button></div>
    </form>
    <?php
}
