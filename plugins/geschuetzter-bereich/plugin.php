<?php
/**
 * Plugin Name: Geschützter Bereich
 * Description: Schütze einzelne Seiten (auf Wunsch samt Unterseiten) mit einem gemeinsamen Passwort oder gib sie nur für Mitglieder mit eigenem Zugang frei – z. B. für Vereinsmitglieder, Kunden oder Mitarbeiter.
 * Version: 1.1
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/* ---------------------------------------------------------------------------
 * Regeln und Mitglieder
 * ------------------------------------------------------------------------- */
function bs_gs_rules(bool $reload = false): array
{
    static $rules = null;
    if ($rules === null || $reload) {
        $rules = json_decode((string) setting('schutz_rules', ''), true);
        $rules = is_array($rules) ? $rules : [];
    }
    return $rules;
}

function bs_gs_save_rules(array $rules): void
{
    set_setting('schutz_rules', json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    bs_gs_rules(true);
}

function bs_gs_install(): void
{
    if (setting('schutz_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $s190 = $my ? 'VARCHAR(190)' : 'TEXT';
    $s255 = $my ? 'VARCHAR(255)' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {members} ($id, name $s190 NOT NULL, email $s190 NOT NULL, password_hash $s255 NOT NULL, created_at $dt NOT NULL, last_login $dt NULL$end"));
    try {
        db()->exec(sql($my ? 'CREATE UNIQUE INDEX idx_email ON {members} (email)' : 'CREATE UNIQUE INDEX IF NOT EXISTS {members}_email ON {members} (email)'));
    } catch (Throwable $e) {
        // Index gibt es schon
    }
    set_setting('schutz_db', '1');
}

/** Kurzer Fingerabdruck eines Passwort-Hashes: Ändert sich das Passwort, verfällt die Freischaltung */
function bs_gs_fp(string $hash): string
{
    return substr(hash_hmac('sha256', 'schutz|' . $hash, site_secret()), 0, 24);
}

/** Welche Regel gilt für diese Seite? (eigene Regel oder die einer übergeordneten Seite mit „Unterseiten auch“) */
function bs_gs_rule_for(array $page): ?array
{
    $rules = bs_gs_rules();
    if (!$rules || ($page['type'] ?? '') !== 'page') {
        return null;
    }
    if (isset($rules[(string) $page['id']])) {
        return $rules[(string) $page['id']] + ['page_id' => (int) $page['id']];
    }
    foreach (array_reverse(page_ancestors($page)) as $anc) {
        $r = $rules[(string) $anc['id']] ?? null;
        if ($r && !empty($r['children'])) {
            return $r + ['page_id' => (int) $anc['id']];
        }
    }
    return null;
}

function bs_gs_current_member(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['bs_schutz']['member'])) {
        return null;
    }
    static $cache = [];
    $id = (int) $_SESSION['bs_schutz']['member'];
    if (!array_key_exists($id, $cache)) {
        try {
            bs_gs_install();
            $m = q_one('SELECT * FROM {members} WHERE id = ?', [$id]);
        } catch (Throwable $e) {
            $m = null;
        }
        $cache[$id] = ($m && hash_equals(bs_gs_fp((string) $m['password_hash']), (string) ($_SESSION['bs_schutz']['member_fp'] ?? ''))) ? $m : null;
    }
    return $cache[$id];
}

function bs_gs_unlocked(array $rule): bool
{
    if (is_logged_in()) {
        return true; // Angemeldete Benutzer der Verwaltung sehen alles
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    if (($rule['mode'] ?? '') === 'members') {
        return bs_gs_current_member() !== null;
    }
    $saved = (string) ($_SESSION['bs_schutz']['pages'][(string) $rule['page_id']] ?? '');
    return $saved !== '' && hash_equals(bs_gs_fp((string) ($rule['hash'] ?? '')), $saved);
}

/** Ist diese Seite für den aktuellen Besucher gesperrt? */
function bs_gs_locked(array $page): bool
{
    $rule = bs_gs_rule_for($page);
    return $rule !== null && !bs_gs_unlocked($rule);
}

/** Zur Adresse passende Seite (wie in index.php) */
function bs_gs_page_for_route(string $route): ?array
{
    if ($route === '') {
        $id = (int) setting('home_page', '0');
        $p = $id ? get_post_by_id($id) : null;
        return $p && $p['type'] === 'page' ? $p : null;
    }
    if (in_array($route, ['blog', 'suche', 'feed', 'sitemap.xml', 'robots.txt'], true) || strpos($route, 'blog/') === 0) {
        return null;
    }
    $parts = explode('/', $route);
    $page = get_post_by_slug('page', (string) end($parts));
    // Nur die richtige Adresse der Seite zählt. Sonst würde z. B. /forum/mitglieder gesperrt,
    // nur weil eine geschützte Seite „mitglieder“ heißt. Falsche Adressen leitet index.php ohnehin um.
    return $page && page_path($page) === $route ? $page : null;
}

/* ---------------------------------------------------------------------------
 * Prüfung bei jedem Seitenaufruf (vor allen anderen Plugins)
 * ------------------------------------------------------------------------- */
add_action('before_route', function ($route) {
    if (!bs_gs_rules()) {
        return;
    }
    // Abmelden / wieder sperren
    if (isset($_GET['schutz_abmelden'])) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['bs_schutz']);
            session_regenerate_id(true);
        }
        $GLOBALS['BS_NO_CACHE'] = true;
        header('Location: ' . url(''), true, 303);
        exit;
    }
    if ($route === 'suche' && !is_logged_in()) {
        bs_gs_search();
        exit;
    }
    if ($route === 'sitemap.xml') {
        bs_gs_sitemap();
        exit;
    }
    $page = bs_gs_page_for_route((string) $route);
    if (!$page || !post_is_public($page)) {
        return;
    }
    $rule = bs_gs_rule_for($page);
    if (!$rule) {
        return;
    }
    $GLOBALS['BS_NO_CACHE'] = true;
    header('Cache-Control: private, no-store');
    if (bs_gs_unlocked($rule)) {
        $GLOBALS['BS_GS_ACTIVE'] = $rule;
        return;
    }
    $errors = [];
    if (is_post() && (string) ($_POST['bs_schutz'] ?? '') === (string) $rule['page_id']) {
        $errors = bs_gs_handle_login($rule);
    }
    bs_gs_show_login($page, $rule, $errors);
    exit;
}, 1);

/** Anmeldung prüfen. Leitet bei Erfolg weiter, sonst gibt es Fehlermeldungen zurück. */
function bs_gs_handle_login(array $rule): array
{
    if (rate_limit_exceeded('schutz', 10, 15)) {
        return ['Zu viele Versuche. Bitte warte 15 Minuten und versuche es dann noch einmal.'];
    }
    $ok = false;
    $member = null;
    $pw = (string) ($_POST['schutz_pw'] ?? '');
    $honeypot = trim((string) ($_POST['website'] ?? '')) !== '';
    if (($rule['mode'] ?? '') === 'members') {
        bs_gs_install();
        $email = strtolower(trim((string) ($_POST['schutz_email'] ?? '')));
        $member = $email !== '' ? q_one('SELECT * FROM {members} WHERE email = ?', [$email]) : null;
        // Auch ohne Treffer prüfen, damit die Antwortzeit nichts verrät
        $ok = password_verify($pw, $member ? (string) $member['password_hash'] : password_hash(random_bytes(8), PASSWORD_DEFAULT)) && $member && !$honeypot;
    } else {
        $ok = $pw !== '' && password_verify($pw, (string) ($rule['hash'] ?? '')) && !$honeypot;
    }
    if (!$ok) {
        rate_limit_hit('schutz');
        return [($rule['mode'] ?? '') === 'members' ? 'E-Mail-Adresse oder Passwort stimmen nicht.' : 'Das Passwort stimmt leider nicht.'];
    }
    start_session(true);
    session_regenerate_id(true);
    if (!isset($_SESSION['bs_schutz']) || !is_array($_SESSION['bs_schutz'])) {
        $_SESSION['bs_schutz'] = ['pages' => []];
    }
    if ($member) {
        $_SESSION['bs_schutz']['member'] = (int) $member['id'];
        $_SESSION['bs_schutz']['member_fp'] = bs_gs_fp((string) $member['password_hash']);
        q('UPDATE {members} SET last_login = ? WHERE id = ?', [now(), $member['id']]);
    } else {
        $_SESSION['bs_schutz']['pages'][(string) $rule['page_id']] = bs_gs_fp((string) $rule['hash']);
    }
    header('Location: ' . current_url_with([], ['schutz_abmelden']), true, 303);
    exit;
}

function bs_gs_show_login(array $page, array $rule, array $errors): void
{
    $members = ($rule['mode'] ?? '') === 'members';
    $hint = trim((string) ($rule['hint'] ?? ''));
    $h = '<style>
.bs-lock{max-width:440px;margin:0 auto;text-align:center}
.bs-lock-icon{width:64px;height:64px;margin:0 auto 1rem;border-radius:50%;display:grid;place-items:center;background:color-mix(in srgb,var(--accent) 12%,transparent);color:var(--accent)}
.bs-lock-icon svg{width:30px;height:30px}
.bs-lock h2{margin:0 0 .5rem}
.bs-lock > p{color:var(--muted);margin:0 0 1.5rem}
.bs-lock form{text-align:left}
.bs-lock .cf-actions button{width:100%}
.bs-lock .bs-lock-note{font-size:.88rem;color:var(--muted);text-align:center;margin-top:1.2rem}
</style>';
    $h .= '<section class="blk blk-schutz"><div class="blk-inner w-narrow"><div class="bs-lock">'
        . '<div class="bs-lock-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10.5" width="16" height="10.5" rx="2"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/><path d="M12 15v2.2"/></svg></div>'
        . '<h2>' . ($members ? 'Nur für Mitglieder' : 'Geschützter Bereich') . '</h2>'
        . '<p>' . ($hint !== '' ? nl2br(e($hint)) : ($members ? 'Bitte melde dich mit deiner E-Mail-Adresse und deinem Passwort an.' : 'Diese Seite ist passwortgeschützt. Bitte gib das Passwort ein.')) . '</p>';
    if ($errors) {
        $h .= '<div class="cf-errors" role="alert"><ul>';
        foreach ($errors as $err) {
            $h .= '<li>' . e($err) . '</li>';
        }
        $h .= '</ul></div>';
    }
    $h .= '<form method="post" class="cf" action="' . e(current_url_with([], ['schutz_abmelden'])) . '">'
        . '<input type="hidden" name="bs_schutz" value="' . (int) $rule['page_id'] . '">'
        . '<div class="cf-hp" aria-hidden="true"><label for="gs-web">Bitte leer lassen</label><input type="text" id="gs-web" name="website" value="" tabindex="-1" autocomplete="off"></div>';
    if ($members) {
        $h .= '<div class="cf-field"><label for="gs-email">E-Mail-Adresse</label><input type="email" id="gs-email" name="schutz_email" value="' . e((string) ($_POST['schutz_email'] ?? '')) . '" required autocomplete="username"' . ($errors ? '' : ' autofocus') . '></div>';
    }
    $h .= '<div class="cf-field"><label for="gs-pw">Passwort</label><input type="password" id="gs-pw" name="schutz_pw" required autocomplete="' . ($members ? 'current-password' : 'off') . '"' . (!$members || $errors ? ' autofocus' : '') . '></div>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">' . ($members ? 'Anmelden' : 'Entsperren') . '</button></div></form>'
        . ($members ? '<p class="bs-lock-note">Passwort vergessen oder noch keinen Zugang? Bitte wende dich an uns.</p>' : '<p class="bs-lock-note">Für die Freischaltung wird ein Cookie gesetzt, das beim Schließen des Browsers verfällt.</p>')
        . '</div></div></section>';

    $fake = array_merge($page, ['content' => '[]', 'excerpt' => '', 'meta_description' => '', 'featured_image' => '', 'template' => 'default']);
    set_page([
        'title' => $page['title'],
        'description' => '',
        'post' => $fake,
        'noindex' => true,
        'body_class' => ['page', 'page-' . $page['slug'], 'schutz-gesperrt'],
    ]);
    render_page('page', ['post' => $fake, 'blocks_html' => $h, 'is_preview' => false, 'breadcrumbs' => page_ancestors($page)]);
}

/** Suche ohne Inhalte gesperrter Seiten (sonst stünden Auszüge in den Ergebnissen) */
function bs_gs_search(): void
{
    $term = trim((string) ($_GET['q'] ?? ''));
    $term = function_exists('mb_substr') ? mb_substr($term, 0, 100) : substr($term, 0, 100);
    $results = [];
    if ($term !== '') {
        $pages = array_values(array_filter(query_posts('page', 60, 0, $term), function ($p) {
            return !bs_gs_locked($p);
        }));
        $results = array_merge(array_slice($pages, 0, 20), query_posts('post', 30, 0, $term));
    }
    set_page(['title' => $term !== '' ? 'Suche nach „' . $term . '“' : 'Suche', 'noindex' => true, 'body_class' => ['search']]);
    render_page('search', ['term' => $term, 'results' => $results]);
}

/** Sitemap für Suchmaschinen – ohne geschützte Seiten (wie in index.php, nur gefiltert) */
function bs_gs_sitemap(): void
{
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach (['page', 'post'] as $type) {
        foreach (query_posts($type, 5000) as $p) {
            if ($type === 'page' && bs_gs_rule_for($p) !== null) {
                continue;
            }
            echo '<url><loc>' . e(absolute_url(post_url($p))) . '</loc><lastmod>' . e(date('Y-m-d', strtotime((string) $p['updated_at']))) . '</lastmod></url>';
        }
    }
    if ((int) setting('home_page', '0') !== 0) {
        echo '<url><loc>' . e(absolute_url(url('blog'))) . '</loc></url>';
    }
    foreach (get_terms('category') as $t) {
        if (count_posts_by_term((int) $t['id']) > 0) {
            echo '<url><loc>' . e(absolute_url(term_url($t))) . '</loc></url>';
        }
    }
    echo '</urlset>';
}

/* Unterseiten-Block: Für gesperrte Unterseiten keine Kurzbeschreibung zeigen */
if (isset($GLOBALS['BS_BLOCKS']['subpages'])) {
    $GLOBALS['BS_BLOCKS']['subpages']['render'] = function (array $d) {
        $cur = page_info('post');
        if (!$cur || ($cur['type'] ?? '') !== 'page' || empty($cur['id'])) {
            return is_logged_in() ? '<p class="muted">Hier erscheinen die Unterseiten dieser Seite.</p>' : '';
        }
        $children = q_all(
            "SELECT * FROM {posts} WHERE type = 'page' AND parent_id = ? AND status = 'published' AND (published_at IS NULL OR published_at <= ?) ORDER BY title",
            [(int) $cur['id'], now()]
        );
        if (!$children) {
            return is_logged_in() ? '<p class="muted">Diese Seite hat noch keine veröffentlichten Unterseiten.</p>' : '';
        }
        foreach ($children as $i => $c) {
            if (bs_gs_locked($c)) {
                $children[$i] = array_merge($c, ['content' => '[]', 'excerpt' => '🔒 Geschützter Bereich', 'meta_description' => '']);
            }
        }
        return post_cards_html($children, [
            'columns' => (int) bd_choice($d, 'cols', ['1', '2', '3'], '3'),
            'image' => bd_bool($d, 'show_image', true),
            'excerpt' => bd_bool($d, 'show_excerpt', true),
            'date' => false,
        ]);
    };
}

/* Hinweisleiste auf freigeschalteten Seiten: angemeldet als … / Abmelden */
add_action('body_open', function () {
    $rule = $GLOBALS['BS_GS_ACTIVE'] ?? null;
    if (!$rule || is_logged_in()) {
        return;
    }
    $m = ($rule['mode'] ?? '') === 'members' ? bs_gs_current_member() : null;
    echo '<style>.bs-gs-bar{display:flex;justify-content:center;flex-wrap:wrap;gap:.3rem 1rem;padding:.45rem 1rem;font-size:.88rem;background:color-mix(in srgb,var(--accent) 10%,var(--surface,#fff));border-bottom:1px solid var(--border)}.bs-gs-bar a{font-weight:600}</style>'
        . '<div class="bs-gs-bar"><span>🔓 ' . ($m ? 'Angemeldet als ' . e((string) $m['name']) : 'Geschützter Bereich freigeschaltet') . '</span>'
        . '<a href="' . e(current_url_with(['schutz_abmelden' => '1'])) . '">' . ($m ? 'Abmelden' : 'Wieder sperren') . '</a></div>';
});

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */
function bs_gs_page_options(): array
{
    $rows = q_all("SELECT id, title, parent_id FROM {posts} WHERE type = 'page' AND status <> 'trash' ORDER BY title");
    $by = [];
    foreach ($rows as $r) {
        $by[(int) $r['parent_id']][] = $r;
    }
    $out = [];
    $walk = function (int $parent, int $depth) use (&$walk, &$by, &$out) {
        foreach ($by[$parent] ?? [] as $r) {
            $out[(int) $r['id']] = str_repeat('— ', $depth) . $r['title'];
            if ($depth < 8) {
                $walk((int) $r['id'], $depth + 1);
            }
        }
    };
    $walk(0, 0);
    foreach ($rows as $r) {
        if (!isset($out[(int) $r['id']])) {
            $out[(int) $r['id']] = $r['title'];
        }
    }
    return $out;
}

add_admin_page('geschuetzt', 'Geschützter Bereich', function () {
    bs_gs_install();
    $base = admin_url('plugin', ['slug' => 'geschuetzt']);
    $tab = ($_GET['tab'] ?? '') === 'mitglieder' ? 'mitglieder' : 'seiten';
    $errors = [];

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        $rules = bs_gs_rules();
        if ($action === 'save_rule') {
            $pid = (int) ($_POST['page_id'] ?? 0);
            $page = $pid ? get_post_by_id($pid) : null;
            $mode = ($_POST['mode'] ?? '') === 'members' ? 'members' : 'password';
            $pw = (string) ($_POST['password'] ?? '');
            $old = $rules[(string) $pid] ?? null;
            if (!$page || $page['type'] !== 'page') {
                $errors[] = 'Bitte wähle eine Seite aus.';
            }
            if ($mode === 'password') {
                if ($pw === '' && (!$old || empty($old['hash']))) {
                    $errors[] = 'Bitte lege ein Passwort fest.';
                } elseif ($pw !== '' && strlen($pw) < 6) {
                    $errors[] = 'Das Passwort muss mindestens 6 Zeichen lang sein.';
                }
            }
            if (!$errors) {
                $rules[(string) $pid] = [
                    'mode' => $mode,
                    'hash' => $mode === 'password' ? ($pw !== '' ? password_hash($pw, PASSWORD_DEFAULT) : (string) $old['hash']) : '',
                    'children' => !empty($_POST['children']),
                    'hint' => mb_safe_substr(trim((string) ($_POST['hint'] ?? '')), 500),
                ];
                bs_gs_save_rules($rules);
                flash('success', '„' . $page['title'] . '“ ist jetzt geschützt.');
                redirect($base);
            }
        } elseif ($action === 'remove_rule') {
            unset($rules[(string) (int) ($_POST['page_id'] ?? 0)]);
            bs_gs_save_rules($rules);
            flash('success', 'Der Schutz wurde entfernt. Die Seite ist wieder für alle sichtbar.');
            redirect($base);
        } elseif ($action === 'save_member') {
            $mid = (int) ($_POST['id'] ?? 0);
            $name = mb_safe_substr(trim((string) ($_POST['name'] ?? '')), 190);
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $pw = (string) ($_POST['password'] ?? '');
            if ($name === '') {
                $errors[] = 'Bitte gib einen Namen ein.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Bitte gib eine gültige E-Mail-Adresse ein.';
            } elseif (q_val('SELECT id FROM {members} WHERE email = ? AND id <> ?', [$email, $mid])) {
                $errors[] = 'Es gibt schon ein Mitglied mit dieser E-Mail-Adresse.';
            }
            if (($mid === 0 || $pw !== '') && strlen($pw) < 8) {
                $errors[] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
            }
            if (!$errors) {
                $data = ['name' => $name, 'email' => $email];
                if ($pw !== '') {
                    $data['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
                }
                if ($mid > 0) {
                    db_update('members', $data, 'id = ?', [$mid]);
                    flash('success', 'Mitglied gespeichert.' . ($pw !== '' ? ' Das neue Passwort gilt ab sofort.' : ''));
                } else {
                    db_insert('members', $data + ['created_at' => now()]);
                    flash('success', $name . ' wurde als Mitglied angelegt. Teile ihm oder ihr die E-Mail-Adresse und das Passwort mit.');
                }
                redirect(admin_url('plugin', ['slug' => 'geschuetzt', 'tab' => 'mitglieder']));
            }
            $tab = 'mitglieder';
        } elseif ($action === 'delete_member') {
            q('DELETE FROM {members} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Mitglied gelöscht.');
            redirect(admin_url('plugin', ['slug' => 'geschuetzt', 'tab' => 'mitglieder']));
        }
    }

    $rules = bs_gs_rules();
    $nMembers = (int) q_val('SELECT COUNT(*) FROM {members}');
    $suggest = '';
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($i = 0; $i < 12; $i++) {
        $suggest .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    ?>
    <div class="toolbar">
      <nav class="tabs">
        <a href="<?= e($base) ?>" class="<?= $tab === 'seiten' ? 'is-active' : '' ?>">Geschützte Seiten <span><?= count($rules) ?></span></a>
        <a href="<?= e(admin_url('plugin', ['slug' => 'geschuetzt', 'tab' => 'mitglieder'])) ?>" class="<?= $tab === 'mitglieder' ? 'is-active' : '' ?>">Mitglieder <span><?= $nMembers ?></span></a>
      </nav>
    </div>
    <?php if ($errors): ?>
      <div class="notice notice-error"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <?php

    if ($tab === 'seiten') {
        $options = bs_gs_page_options();
        $editId = (int) ($_GET['edit'] ?? ($_POST['page_id'] ?? 0));
        $cur = $rules[(string) $editId] ?? null;
        $mode = (string) ($_POST['mode'] ?? ($cur['mode'] ?? 'password'));
        ?>
        <p class="muted intro-text">Geschützte Seiten sind nur nach Eingabe eines Passworts oder nach Anmeldung als Mitglied zu sehen. Du selbst siehst als angemeldeter Benutzer der Verwaltung immer alles. Im Menü bleiben die Seiten sichtbar, damit Berechtigte sie finden.</p>
        <?php if ($rules): ?>
          <div class="card table-card">
            <table class="table">
              <thead><tr><th>Seite</th><th>Zugang</th><th class="hide-sm">Unterseiten</th><th class="col-actions"></th></tr></thead>
              <tbody>
              <?php foreach ($rules as $pid => $r):
                  $p = get_post_by_id((int) $pid); ?>
                <tr>
                  <td><?php if ($p): ?><a class="row-title" href="<?= e(url(page_path($p))) ?>" target="_blank" rel="noopener"><?= e($p['title']) ?></a><div class="row-sub">/<?= e(page_path($p)) ?></div><?php else: ?><span class="muted">(gelöschte Seite)</span><?php endif; ?></td>
                  <td><?= $r['mode'] === 'members' ? '<span class="badge badge-scheduled">Nur Mitglieder</span>' : '<span class="badge badge-draft">Passwort</span>' ?></td>
                  <td class="hide-sm"><?= !empty($r['children']) ? 'auch geschützt' : 'nicht geschützt' ?></td>
                  <td class="col-actions"><div class="row-actions">
                    <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('plugin', ['slug' => 'geschuetzt', 'edit' => $pid])) ?>">Ändern</a>
                    <form method="post" data-confirm="Schutz für diese Seite entfernen? Danach kann jeder sie sehen."><?= csrf_field() ?><input type="hidden" name="page_id" value="<?= (int) $pid ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="remove_rule">Schutz entfernen</button></form>
                  </div></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <form method="post" class="card narrow-card" id="gs-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_rule">
          <h2 class="card-title"><?= $cur ? 'Schutz ändern' : 'Seite schützen' ?></h2>
          <div class="field"><label for="gs-page">Seite</label>
            <select id="gs-page" name="page_id" required>
              <option value="">Bitte wählen …</option>
              <?php foreach ($options as $id => $label): ?><option value="<?= $id ?>"<?= $id === $editId ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
          <div class="field"><span class="label">Wer darf die Seite sehen?</span>
            <label class="check"><input type="radio" name="mode" value="password"<?= $mode !== 'members' ? ' checked' : '' ?>><span><strong>Alle, die das Passwort kennen</strong><br><span class="muted">Ein gemeinsames Passwort für alle – am einfachsten.</span></span></label>
            <label class="check"><input type="radio" name="mode" value="members"<?= $mode === 'members' ? ' checked' : '' ?>><span><strong>Nur Mitglieder</strong><br><span class="muted">Jede Person meldet sich mit eigener E-Mail-Adresse und eigenem Passwort an. Mitglieder legst du unter „Mitglieder“ an.</span></span></label>
          </div>
          <div class="field" id="gs-pw-field"><label for="gs-pw">Passwort für die Seite</label>
            <input type="text" id="gs-pw" name="password" value="" autocomplete="new-password" minlength="6" placeholder="<?= $cur && $cur['mode'] === 'password' ? 'Leer lassen, um das bisherige zu behalten' : 'z. B. ' . e($suggest) ?>">
            <small>Mindestens 6 Zeichen. Gib es an alle weiter, die die Seite sehen sollen. Änderst du es später, müssen alle das neue Passwort eingeben.</small></div>
          <label class="check"><input type="checkbox" name="children" value="1"<?= !$cur || !empty($cur['children']) ? ' checked' : '' ?>><span>Unterseiten dieser Seite ebenfalls schützen</span></label>
          <div class="field"><label for="gs-hint">Text über dem Anmeldefeld (optional)</label>
            <textarea id="gs-hint" name="hint" rows="2" maxlength="500" placeholder="z. B. Dieser Bereich ist nur für Vereinsmitglieder. Das Passwort findest du im Mitgliederbrief."><?= e((string) ($cur['hint'] ?? '')) ?></textarea></div>
          <div class="form-actions"><button class="btn btn-primary"><?= $cur ? 'Speichern' : 'Seite schützen' ?></button><?php if ($cur): ?><a class="btn btn-ghost" href="<?= e($base) ?>">Abbrechen</a><?php endif; ?></div>
        </form>
        <script>(function(){var f=document.getElementById("gs-form"),p=document.getElementById("gs-pw-field");function u(){var m=f.querySelector("input[name=mode]:checked");p.style.display=m&&m.value==="members"?"none":""}f.addEventListener("change",u);u()})();</script>
        <?php
        return;
    }

    // Mitglieder
    $editM = isset($_GET['mitglied']) ? q_one('SELECT * FROM {members} WHERE id = ?', [(int) $_GET['mitglied']]) : null;
    $mv = is_post() && ($_POST['action'] ?? '') === 'save_member'
        ? ['id' => (int) ($_POST['id'] ?? 0), 'name' => (string) ($_POST['name'] ?? ''), 'email' => (string) ($_POST['email'] ?? '')]
        : ($editM ?: ['id' => 0, 'name' => '', 'email' => '']);
    $members = q_all('SELECT * FROM {members} ORDER BY name');
    $hasMemberRule = (bool) array_filter($rules, fn ($r) => ($r['mode'] ?? '') === 'members');
    ?>
    <p class="muted intro-text">Mitglieder können sich auf allen Seiten anmelden, die auf „Nur Mitglieder“ stehen. Sie haben keinen Zugang zur Verwaltung.</p>
    <?php if ($members && !$hasMemberRule): ?>
      <div class="notice notice-info">Noch keine Seite steht auf „Nur Mitglieder“. Das stellst du unter <a href="<?= e($base) ?>">Geschützte Seiten</a> ein.</div>
    <?php endif; ?>
    <?php if ($members): ?>
      <div class="card table-card">
        <table class="table">
          <thead><tr><th>Name</th><th class="hide-sm">Zuletzt angemeldet</th><th class="col-actions"></th></tr></thead>
          <tbody>
          <?php foreach ($members as $m): ?>
            <tr>
              <td><a class="row-title" href="<?= e(admin_url('plugin', ['slug' => 'geschuetzt', 'tab' => 'mitglieder', 'mitglied' => $m['id']])) ?>"><?= e($m['name']) ?></a><div class="row-sub"><?= e($m['email']) ?></div></td>
              <td class="hide-sm nowrap"><?= $m['last_login'] ? e(format_date((string) $m['last_login'], true)) : '<span class="muted">noch nie</span>' ?></td>
              <td class="col-actions"><div class="row-actions">
                <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('plugin', ['slug' => 'geschuetzt', 'tab' => 'mitglieder', 'mitglied' => $m['id']])) ?>">Bearbeiten</a>
                <form method="post" data-confirm="<?= e($m['name']) ?> als Mitglied löschen? Die Person kann sich danach nicht mehr anmelden."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete_member">Löschen</button></form>
              </div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <form method="post" class="card narrow-card">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_member">
      <input type="hidden" name="id" value="<?= (int) $mv['id'] ?>">
      <h2 class="card-title"><?= $mv['id'] ? 'Mitglied bearbeiten' : 'Mitglied hinzufügen' ?></h2>
      <div class="form-row">
        <div class="field"><label for="gm-name">Name</label><input type="text" id="gm-name" name="name" value="<?= e($mv['name']) ?>" required maxlength="190"></div>
        <div class="field"><label for="gm-email">E-Mail-Adresse</label><input type="email" id="gm-email" name="email" value="<?= e($mv['email']) ?>" required maxlength="190" autocomplete="off"></div>
      </div>
      <div class="field"><label for="gm-pw"><?= $mv['id'] ? 'Neues Passwort (leer lassen = unverändert)' : 'Passwort' ?></label>
        <input type="text" id="gm-pw" name="password" value="" minlength="8" autocomplete="new-password"<?= $mv['id'] ? '' : ' required' ?> placeholder="z. B. <?= e($suggest) ?>">
        <small>Mindestens 8 Zeichen. Teile das Passwort dem Mitglied auf sicherem Weg mit. <a href="#" onclick="document.getElementById('gm-pw').value='<?= e($suggest) ?>';return false">Vorschlag übernehmen</a></small></div>
      <div class="form-actions"><button class="btn btn-primary"><?= $mv['id'] ? 'Speichern' : 'Mitglied anlegen' ?></button><?php if ($mv['id']): ?><a class="btn btn-ghost" href="<?= e(admin_url('plugin', ['slug' => 'geschuetzt', 'tab' => 'mitglieder'])) ?>">Abbrechen</a><?php endif; ?></div>
    </form>
    <?php
});
