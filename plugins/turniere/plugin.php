<?php
/**
 * Plugin Name: Turniere
 * Description: Veranstalte Turniere mit Online-Anmeldung, Warteliste, Turnierbaum (K.-o.) oder Tabelle (jeder gegen jeden) und zeige die Matches deines Clans mit Ergebnissen. Für Gaming, Sport und Spieleabende.
 * Version: 1.0
 * Author: Baustein CMS
 * Requires CMS: 1.2.6
 */
defined('CMS') or exit;

require_once __DIR__ . '/inc/bracket.php';

/* ---------------------------------------------------------------------------
 * Datenbank
 * ------------------------------------------------------------------------- */
function bs_tu_install(): void
{
    if (setting('turniere_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT' : 'INTEGER';
    $s = fn (int $n): string => $my ? 'VARCHAR(' . $n . ')' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    $tables = [
        "CREATE TABLE IF NOT EXISTS {tu_tournaments} ($id, title {$s(150)} NOT NULL, slug {$s(170)} NOT NULL, game {$s(100)} NOT NULL DEFAULT '', description TEXT NULL, format {$s(10)} NOT NULL DEFAULT 'ko', "
            . "start_at $dt NULL, max_teams $int NOT NULL DEFAULT 16, team_size $int NOT NULL DEFAULT 1, auto_accept $int NOT NULL DEFAULT 1, third $int NOT NULL DEFAULT 0, status {$s(20)} NOT NULL DEFAULT 'draft', created_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {tu_teams} ($id, tournament_id $int NOT NULL, name {$s(80)} NOT NULL, contact {$s(100)} NOT NULL DEFAULT '', email {$s(190)} NOT NULL DEFAULT '', members TEXT NULL, "
            . "status {$s(20)} NOT NULL DEFAULT 'ok', seed $int NOT NULL DEFAULT 0, token {$s(40)} NOT NULL DEFAULT '', created_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {tu_matches} ($id, tournament_id $int NOT NULL, kind {$s(10)} NOT NULL DEFAULT 'main', round $int NOT NULL, pos $int NOT NULL, t1 $int NOT NULL DEFAULT 0, t2 $int NOT NULL DEFAULT 0, "
            . "s1 $int NULL, s2 $int NULL, winner $int NOT NULL DEFAULT 0, start_at $dt NULL$end",
        "CREATE TABLE IF NOT EXISTS {tu_games} ($id, team {$s(80)} NOT NULL DEFAULT '', opponent {$s(80)} NOT NULL, game {$s(100)} NOT NULL DEFAULT '', event {$s(120)} NOT NULL DEFAULT '', start_at $dt NOT NULL, s1 $int NULL, s2 $int NULL, url {$s(500)} NOT NULL DEFAULT '', created_at $dt NOT NULL$end",
    ];
    foreach ($tables as $t) {
        db()->exec(sql($t));
    }
    foreach ([['tu_teams', 'tournament_id, status'], ['tu_matches', 'tournament_id'], ['tu_games', 'start_at']] as [$t, $cols]) {
        try {
            db()->exec(sql($my ? "CREATE INDEX idx_$t ON {" . $t . "} ($cols)" : "CREATE INDEX IF NOT EXISTS {" . $t . "}_idx ON {" . $t . "} ($cols)"));
        } catch (Throwable $e) {
            // Index gibt es schon
        }
    }
    set_setting('turniere_db', '1');
}

function bs_tu_opt(string $k): string
{
    $o = json_decode((string) setting('turniere_opts', ''), true);
    return (string) ((is_array($o) ? $o : [])[$k] ?? ['email' => '', 'privacy_url' => '/datenschutz', 'clan' => ''][$k] ?? '');
}

function bs_tu_statuses(): array
{
    return ['draft' => 'Entwurf', 'signup' => 'Anmeldung offen', 'closed' => 'Anmeldung geschlossen', 'running' => 'Läuft', 'done' => 'Beendet'];
}

function bs_tu_get(int $id): ?array
{
    bs_tu_install();
    return q_one('SELECT * FROM {tu_tournaments} WHERE id = ?', [$id]);
}

/** Teilnehmer nach Kennung, in der Reihenfolge der Setzliste. $status leer = alle */
function bs_tu_teams(int $tid, string $status = 'ok'): array
{
    $rows = q_all('SELECT * FROM {tu_teams} WHERE tournament_id = ?' . ($status !== '' ? ' AND status = ?' : '') . ' ORDER BY seed, id', $status !== '' ? [$tid, $status] : [$tid]);
    return array_column($rows, null, 'id');
}

function bs_tu_matches(int $tid): array
{
    $out = [];
    foreach (q_all('SELECT * FROM {tu_matches} WHERE tournament_id = ? ORDER BY round, pos', [$tid]) as $m) {
        foreach (['round', 'pos', 't1', 't2', 'winner'] as $k) {
            $m[$k] = (int) $m[$k];
        }
        foreach (['s1', 's2'] as $k) {
            $m[$k] = $m[$k] === null ? null : (int) $m[$k];
        }
        $out[bs_tu_key($m)] = $m;
    }
    return $out;
}

function bs_tu_url(array $t): string
{
    return url('turniere/' . $t['slug']);
}

function bs_tu_signup_open(array $t): bool
{
    return $t['status'] === 'signup' && ((string) $t['start_at'] === '' || $t['start_at'] > now());
}

/** Erster Platz, sobald das Turnier entschieden ist */
function bs_tu_champion(array $t, array $teams, array $ms): string
{
    $ko = $t['format'] === 'ko';
    if (!$ms || ($ko ? !($ms['main-' . bs_tu_rounds($ms) . '-0']['winner'] ?? 0) : !bs_tu_finished($ms, false))) {
        return '';
    }
    $id = $ko ? $ms['main-' . bs_tu_rounds($ms) . '-0']['winner'] : bs_tu_table(array_keys($teams), $ms)[0]['id'];
    return (string) ($teams[$id]['name'] ?? '');
}

/* ---------------------------------------------------------------------------
 * E-Mails
 * ------------------------------------------------------------------------- */
add_filter('mail_templates', function (array $t) {
    $vars = ['name' => 'Name der Ansprechperson', 'team' => 'Team oder Spieler', 'turnier' => 'Name des Turniers', 'beginn' => 'Datum und Uhrzeit', 'stand' => 'Zugesagt, Warteliste oder wird geprüft', 'link' => 'Link zum Turnier', 'abmelden' => 'Link zum Abmelden'];
    $sample = ['name' => 'Alex', 'team' => 'Nordwind', 'turnier' => 'Winter-Cup', 'beginn' => '16. Januar 2027, 19:00 Uhr', 'stand' => 'Ihr seid dabei!', 'link' => 'https://example.com/turniere/winter-cup', 'abmelden' => 'https://example.com/turniere/abmelden/…'];
    $foot = "\n\nBeginn: {beginn}\nAlle Infos zum Turnier: {link}\n\nDoch keine Zeit? Hier meldest du dich ab:\n{abmelden}\n\nViele Grüße\n{website}\n";
    $t['turnier_anmeldung'] = ['group' => 'Turniere', 'label' => 'Anmeldung erhalten', 'to' => 'Teilnehmer', 'subject' => 'Anmeldung für {turnier}', 'body' => "Hallo {name},\n\ndanke für die Anmeldung von „{team}“ für {turnier}.\n\n{stand}" . $foot, 'vars' => $vars, 'sample' => $sample];
    $t['turnier_zusage'] = ['group' => 'Turniere', 'label' => 'Platz bestätigt', 'to' => 'Teilnehmer', 'subject' => 'Ihr seid dabei: {turnier}', 'body' => "Hallo {name},\n\ngute Nachricht: „{team}“ hat einen Platz bei {turnier}." . $foot, 'vars' => $vars, 'sample' => $sample];
    $t['turnier_neu'] = ['group' => 'Turniere', 'label' => 'Neue Anmeldung (an dich)', 'to' => 'dich', 'subject' => 'Neue Anmeldung: {team} für {turnier}', 'body' => "„{team}“ hat sich für {turnier} angemeldet.\n\nAnsprechperson: {name}\n{stand}\n\nTeilnehmer verwalten:\n{link}\n",
        'vars' => array_diff_key($vars, ['abmelden' => 1, 'beginn' => 1]), 'sample' => $sample];
    return $t;
});

function bs_tu_notify_to(): string
{
    $to = bs_tu_opt('email');
    return filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : site_contact_email();
}

function bs_tu_status_text(string $status): string
{
    return ['ok' => 'Der Platz ist sicher.', 'pending' => 'Wir prüfen die Anmeldung und melden uns.', 'wait' => 'Alle Plätze sind belegt. Die Anmeldung steht auf der Warteliste.'][$status] ?? '';
}

/** @return true|string */
function bs_tu_mail(array $t, array $team, string $kind)
{
    if (!filter_var((string) $team['email'], FILTER_VALIDATE_EMAIL)) {
        return 'Keine E-Mail-Adresse';
    }
    [$subject, $body] = mail_template('turnier_' . $kind, ['name' => (string) $team['contact'], 'team' => (string) $team['name'], 'turnier' => (string) $t['title'],
        'beginn' => $t['start_at'] ? format_date($t['start_at'], true) : 'wird noch bekannt gegeben', 'stand' => bs_tu_status_text((string) $team['status']),
        'link' => trusted_absolute_url(bs_tu_url($t)), 'abmelden' => trusted_absolute_url(url('turniere/abmelden/' . $team['token']))]);
    $reply = bs_tu_notify_to();
    return send_mail((string) $team['email'], $subject, $body, $reply !== '' ? ['reply_to' => $reply] : []);
}

/* ---------------------------------------------------------------------------
 * Anmeldung
 * ------------------------------------------------------------------------- */
add_action('before_route', function () {
    if (!is_post() || ($_POST['bs_form'] ?? '') !== 'turnier') {
        return;
    }
    $t = bs_tu_get((int) ($_POST['tu_id'] ?? 0));
    if (!$t || $t['status'] === 'draft') {
        return;
    }
    $tid = (int) $t['id'];
    $done = fn (string $s): string => current_url_with(['angemeldet' => $tid . '-' . $s], ['angemeldet']) . '#turnier-' . $tid;
    // Spam-Erkennung wie beim Kontaktformular: Bots bekommen scheinbar eine Erfolgsmeldung
    $age = form_token_age((string) ($_POST['bs_ts'] ?? ''));
    if (trim((string) ($_POST['website'] ?? '')) !== '' || ($age >= 0 && $age < 3)) {
        header('Location: ' . $done('ok'), true, 303);
        exit;
    }
    $in = fn (string $k, int $max): string => mb_safe_substr(trim(str_replace("\0", '', is_string($_POST[$k] ?? null) ? $_POST[$k] : '')), $max);
    $team = (int) $t['team_size'] > 1;
    $v = ['name' => $in('tu_name', 80), 'contact' => $in('tu_contact', 100), 'email' => $in('tu_email', 190), 'members' => $in('tu_members', 2000), 'privacy' => !empty($_POST['tu_privacy'])];
    $errors = [];
    if (!bs_tu_signup_open($t)) {
        $errors[] = 'Die Anmeldung ist leider schon geschlossen.';
    }
    if ($age < 0) {
        $errors[] = 'Das Formular war zu lange geöffnet. Bitte sende es noch einmal ab.';
    }
    if ($v['name'] === '') {
        $errors[] = $team ? 'Bitte gib den Namen deines Teams an.' : 'Bitte gib deinen Spielernamen an.';
    }
    if ($team && $v['contact'] === '') {
        $errors[] = 'Bitte gib an, wer für das Team antwortet.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an.';
    }
    if (!$v['privacy']) {
        $errors[] = 'Bitte stimme der Datenschutzerklärung zu.';
    }
    $lower = fn (string $s): string => function_exists('mb_strtolower') ? mb_strtolower($s) : strtolower($s);
    if (!$errors && in_array($lower($v['name']), array_map(fn ($x) => $lower((string) $x['name']), bs_tu_teams($tid, '')), true)) {
        $errors[] = '„' . $v['name'] . '“ ist schon angemeldet. Bitte wähle einen anderen Namen.';
    }
    if (!$errors && rate_limit_exceeded('turnier', 8, 30)) {
        $errors[] = 'Du hast gerade schon mehrere Anmeldungen geschickt. Bitte versuche es später noch einmal.';
    }
    if ($errors) {
        $GLOBALS['BS_TU_STATE'][$tid] = ['errors' => $errors, 'values' => $v];
        return;
    }
    rate_limit_hit('turnier');
    $full = (int) $t['max_teams'] > 0 && count(bs_tu_teams($tid)) >= (int) $t['max_teams'];
    $row = ['tournament_id' => $tid, 'name' => $v['name'], 'contact' => $v['contact'] !== '' ? $v['contact'] : $v['name'], 'email' => $v['email'], 'members' => $team ? $v['members'] : '',
        'status' => $full ? 'wait' : ($t['auto_accept'] ? 'ok' : 'pending'), 'seed' => 0, 'token' => bin2hex(random_bytes(20)), 'created_at' => now()];
    $row['seed'] = 1 + (int) q_val('SELECT MAX(seed) FROM {tu_teams} WHERE tournament_id = ?', [$tid]);
    db_insert('tu_teams', $row);
    page_cache_clear(); // die Teilnehmerliste steht auch auf zwischengespeicherten Seiten
    $mailed = bs_tu_mail($t, $row, 'anmeldung') === true;
    $to = bs_tu_notify_to();
    if ($to !== '') {
        [$subject, $body] = mail_template('turnier_neu', ['name' => $row['contact'] . ' (' . $row['email'] . ')', 'team' => $row['name'], 'turnier' => $t['title'], 'stand' => bs_tu_status_text($row['status']),
            'link' => trusted_absolute_url(admin_url('plugin', ['slug' => 'turniere', 'id' => $tid]))]);
        send_mail($to, $subject, $body, ['reply_to' => $row['email'], 'reply_name' => $row['contact']]);
    }
    header('Location: ' . $done($row['status'] . ($mailed ? '' : '-x')), true, 303);
    exit;
});

/* ---------------------------------------------------------------------------
 * Seiten /turniere, /turniere/<name> und /turniere/abmelden/<geheim>
 * ------------------------------------------------------------------------- */
function bs_tu_page(string $title, string $html, string $width = 'wide', bool $noindex = false, string $desc = ''): void
{
    $fake = ['id' => 0, 'type' => 'page', 'title' => $title, 'slug' => 'turniere', 'content' => '[]', 'excerpt' => '', 'meta_description' => '', 'featured_image' => '', 'template' => 'full',
        'status' => 'published', 'parent_id' => null, 'created_at' => now(), 'updated_at' => now(), 'published_at' => now()];
    set_page(['title' => $title, 'description' => $desc, 'post' => $fake, 'noindex' => $noindex, 'body_class' => ['page', 'turniere']]);
    render_page('page', ['post' => $fake, 'blocks_html' => '<header class="page-header"><div class="blk-inner w-' . $width . '"><h1>' . e($title) . '</h1></div></header><section class="blk"><div class="blk-inner w-' . $width . '">' . $html . '</div></section>', 'is_preview' => false, 'breadcrumbs' => []]);
}

add_filter('custom_route', function ($handled, $route) {
    $route = (string) $route;
    if ($handled || ($route !== 'turniere' && strpos($route, 'turniere/') !== 0)) {
        return $handled;
    }
    bs_tu_install();
    if ($route === 'turniere') {
        // Gibt es eine eigene Seite mit dieser Adresse, hat sie Vorrang
        $own = get_post_by_slug('page', 'turniere');
        if ($own && post_is_public($own)) {
            return $handled;
        }
        bs_tu_page('Turniere', bs_tu_render_list(['title' => '', 'empty' => 'Zurzeit ist kein Turnier geplant. Schau bald wieder vorbei!']));
        return true;
    }
    if (preg_match('~^turniere/abmelden/([a-f0-9]{40})$~', $route, $m)) {
        $team = q_one('SELECT * FROM {tu_teams} WHERE token = ?', [$m[1]]);
        $t = $team ? bs_tu_get((int) $team['tournament_id']) : null;
        if (!$t) {
            return $handled;
        }
        $GLOBALS['BS_NO_CACHE'] = true;
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        if (in_array($t['status'], ['running', 'done'], true)) {
            $html = '<p>Das Turnier hat schon begonnen. Bitte gib uns direkt Bescheid, wenn ihr nicht weiterspielen könnt.</p>';
        } elseif (is_post() && ($_POST['tu_leave'] ?? '') === '1') {
            q('DELETE FROM {tu_teams} WHERE id = ?', [$team['id']]);
            page_cache_clear();
            $html = '<p>„' . e($team['name']) . '“ ist abgemeldet, und alle Angaben sind gelöscht. Vielleicht beim nächsten Mal!</p>';
        } else {
            $html = '<p>„' . e($team['name']) . '“ von ' . e($t['title']) . ' abmelden? Alle Angaben werden gelöscht.</p><form method="post"><button class="btn btn-primary" name="tu_leave" value="1">Jetzt abmelden</button></form>';
        }
        bs_tu_page('Abmelden', $html . '<p style="margin-top:1.5rem"><a href="' . e(bs_tu_url($t)) . '">Zum Turnier</a></p>', 'narrow', true);
        return true;
    }
    $t = q_one("SELECT * FROM {tu_tournaments} WHERE slug = ?", [substr($route, 9)]);
    if (!$t || ($t['status'] === 'draft' && !user_can('manage_settings'))) {
        return $handled;
    }
    bs_tu_page($t['title'], bs_tu_render_one($t, false), 'wide', $t['status'] === 'draft', str_limit((string) $t['description'], 200));
    return true;
});

/* ---------------------------------------------------------------------------
 * Anzeige
 * ------------------------------------------------------------------------- */
function bs_tu_assets(): string
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;
    return '<link rel="stylesheet" href="' . e(base_path() . '/plugins/turniere/turniere.css?v=' . @filemtime(__DIR__ . '/turniere.css')) . '">';
}

function bs_tu_meta(array $t): string
{
    $size = (int) $t['team_size'];
    $x = array_filter([$t['game'], $t['start_at'] ? format_date($t['start_at'], true) : '', $size > 1 ? 'Teams zu ' . $size : 'Einzelspieler', $t['format'] === 'ko' ? 'K.-o.-System' : 'Jeder gegen jeden'], 'strlen');
    return '<p class="tu-meta">' . implode('', array_map(fn ($s) => '<span>' . e($s) . '</span>', $x)) . '</p>';
}

function bs_tu_pill(array $t): string
{
    $status = $t['status'] === 'signup' && !bs_tu_signup_open($t) ? 'closed' : $t['status'];
    return '<span class="tu-pill is-' . e($status) . '">' . e(bs_tu_statuses()[$status] ?? '') . '</span>';
}

function bs_tu_render_list(array $d): string
{
    bs_tu_install();
    $rows = q_all("SELECT * FROM {tu_tournaments} WHERE status <> 'draft' ORDER BY CASE status WHEN 'running' THEN 0 WHEN 'done' THEN 2 ELSE 1 END, start_at, id");
    if (!bd_bool($d, 'done', true)) {
        $rows = array_filter($rows, fn ($t) => $t['status'] !== 'done');
    }
    $title = trim((string) bd($d, 'title'));
    $h = bs_tu_assets() . '<div class="tu">' . ($title !== '' ? '<h2 class="tu-title">' . e($title) . '</h2>' : '');
    if (!$rows) {
        return $h . '<p class="muted">' . e(trim((string) bd($d, 'empty')) ?: 'Zurzeit ist kein Turnier geplant.') . '</p>'
            . (user_can('manage_settings') ? '<p class="cf-note">Nur für dich sichtbar: <a href="' . e(admin_url('plugin', ['slug' => 'turniere'])) . '">Turnier anlegen</a></p>' : '') . '</div>';
    }
    $h .= '<ul class="tu-list">';
    foreach ($rows as $t) {
        $teams = bs_tu_teams((int) $t['id']);
        $champ = $t['status'] === 'done' ? bs_tu_champion($t, $teams, bs_tu_matches((int) $t['id'])) : '';
        $n = count($teams);
        $h .= '<li class="tu-card">' . bs_tu_pill($t) . '<h3><a href="' . e(bs_tu_url($t)) . '">' . e($t['title']) . '</a></h3>' . bs_tu_meta($t)
            . '<p class="tu-count">' . ($champ !== '' ? 'Gewonnen von <strong>' . e($champ) . '</strong>' : $n . ((int) $t['max_teams'] > 0 ? ' von ' . (int) $t['max_teams'] . ' Plätzen belegt' : ($n === 1 ? ' Anmeldung' : ' Anmeldungen'))) . '</p></li>';
    }
    return $h . '</ul></div>';
}

function bs_tu_render_one(array $t, bool $heading = true): string
{
    $tid = (int) $t['id'];
    $teams = bs_tu_teams($tid);
    $ms = bs_tu_matches($tid);
    $h = bs_tu_assets() . '<div class="tu" id="turnier-' . $tid . '">' . ($heading ? '<h2 class="tu-title">' . e($t['title']) . '</h2>' : '') . '<div class="tu-top">' . bs_tu_pill($t) . bs_tu_meta($t) . '</div>';
    if (trim((string) $t['description']) !== '') {
        $h .= '<div class="tu-desc"><p>' . preg_replace('/(<br \/>\s*){2,}/', '</p><p>', nl2br(e(trim((string) $t['description'])))) . '</p></div>';
    }
    $champ = bs_tu_champion($t, $teams, $ms);
    if ($champ !== '') {
        $h .= '<p class="tu-champ"><span>Gewonnen hat</span><strong>' . e($champ) . '</strong></p>';
    }
    if (preg_match('/^' . $tid . '-(ok|pending|wait)(-x)?$/', (string) ($_GET['angemeldet'] ?? ''), $m)) {
        $h .= '<div class="cf-success" role="status"><span aria-hidden="true">✓</span><p>Danke für die Anmeldung! ' . e(bs_tu_status_text($m[1])) . (isset($m[2]) ? '' : ' Alles Weitere steht in der E-Mail an dich.') . '</p></div>';
    } elseif (bs_tu_signup_open($t) && !$ms) {
        $h .= bs_tu_form($t, count($teams));
    }
    if ($ms) {
        $h .= $t['format'] === 'ko' ? bs_tu_bracket($teams, $ms) : bs_tu_league($teams, $ms);
    }
    if ($teams && !($ms && $t['format'] === 'liga')) {
        $h .= '<h3>Teilnehmer <span class="tu-n">' . count($teams) . ((int) $t['max_teams'] > 0 ? ' von ' . (int) $t['max_teams'] : '') . '</span></h3><ul class="tu-teams">'
            . implode('', array_map(fn ($x) => '<li>' . e($x['name']) . '</li>', $teams)) . '</ul>';
    }
    return $h . '</div>';
}

function bs_tu_form(array $t, int $count): string
{
    $tid = (int) $t['id'];
    $team = (int) $t['team_size'] > 1;
    $preview = !empty($GLOBALS['BS_PREVIEW']);
    $s = $GLOBALS['BS_TU_STATE'][$tid] ?? ['errors' => [], 'values' => []];
    $v = fn (string $k): string => e((string) ($s['values'][$k] ?? ''));
    $p = 'tu-' . $tid . '-';
    $full = (int) $t['max_teams'] > 0 && $count >= (int) $t['max_teams'];
    $h = '<div class="tu-signup"><h3>' . ($full ? 'Auf die Warteliste' : 'Jetzt anmelden') . '</h3>' . ($full ? '<p>Alle Plätze sind belegt. Wird einer frei, melden wir uns.</p>' : '');
    if ($s['errors']) {
        $h .= '<div class="cf-errors" role="alert"><strong>Bitte prüfe deine Angaben:</strong><ul>' . implode('', array_map(fn ($x) => '<li>' . e($x) . '</li>', $s['errors'])) . '</ul></div>';
    }
    $purl = resolve_link(bs_tu_opt('privacy_url'));
    $h .= '<form method="post" action="#turnier-' . $tid . '" class="cf"><input type="hidden" name="bs_form" value="turnier"><input type="hidden" name="tu_id" value="' . $tid . '"><input type="hidden" name="bs_ts" value="' . e(form_token()) . '">'
        . '<div class="cf-hp" aria-hidden="true"><label for="' . $p . 'web">Bitte leer lassen</label><input type="text" id="' . $p . 'web" name="website" value="" tabindex="-1" autocomplete="off"></div>'
        . '<div class="cf-row"><div class="cf-field"><label for="' . $p . 'name">' . ($team ? 'Name des Teams' : 'Spielername') . ' *</label><input type="text" id="' . $p . 'name" name="tu_name" value="' . $v('name') . '" required maxlength="80"></div>'
        . ($team ? '<div class="cf-field"><label for="' . $p . 'contact">Ansprechperson *</label><input type="text" id="' . $p . 'contact" name="tu_contact" value="' . $v('contact') . '" required maxlength="100"></div></div><div class="cf-row">' : '')
        . '<div class="cf-field"><label for="' . $p . 'email">E-Mail *</label><input type="email" id="' . $p . 'email" name="tu_email" value="' . $v('email') . '" required maxlength="190" autocomplete="email"></div></div>'
        . ($team ? '<div class="cf-field"><label for="' . $p . 'members">Mitglieder (ein Name pro Zeile)</label><textarea id="' . $p . 'members" name="tu_members" rows="' . min(8, max(3, (int) $t['team_size'])) . '" maxlength="2000">' . $v('members') . '</textarea></div>' : '')
        . '<label class="cf-check"><input type="checkbox" name="tu_privacy" value="1" required' . (!empty($s['values']['privacy']) ? ' checked' : '') . '><span>Ich habe die ' . ($purl !== '' ? '<a href="' . e($purl) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung')
        . ' gelesen und bin einverstanden, dass meine Angaben für das Turnier gespeichert werden. Der ' . ($team ? 'Teamname' : 'Spielername') . ' erscheint auf der Website. *</span></label>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary"' . ($preview ? ' disabled' : '') . '>Anmelden</button><small>* Pflichtfeld</small></div></form></div>';
    return $h;
}

function bs_tu_match_html(array $m, array $teams, string $empty = 'Noch offen'): string
{
    $h = '<div class="tu-match">' . (!empty($m['start_at']) ? '<time datetime="' . e(str_replace(' ', 'T', (string) $m['start_at'])) . '">' . e(date('d.m., H:i', strtotime((string) $m['start_at']))) . ' Uhr</time>' : '');
    foreach ([1, 2] as $i) {
        $id = $m['t' . $i];
        $h .= '<div class="tu-side' . ($id && $m['winner'] === $id ? ' is-winner' : '') . ($id ? '' : ' is-empty') . '"><span>' . e($id ? ($teams[$id]['name'] ?? '?') : $empty) . '</span><b>' . ($m['s' . $i] !== null ? (int) $m['s' . $i] : '') . '</b></div>';
    }
    return $h . '</div>';
}

function bs_tu_bracket(array $teams, array $ms): string
{
    $rounds = bs_tu_rounds($ms);
    $h = '<h3>Turnierbaum</h3><div class="tu-scroll" tabindex="0" role="region" aria-label="Turnierbaum"><div class="tu-bracket">';
    for ($r = 1; $r <= $rounds; $r++) {
        $h .= '<div class="tu-round"><h4>' . e(bs_tu_round_name($r, $rounds)) . '</h4><div class="tu-col">';
        for ($p = 0; isset($ms["main-$r-$p"]); $p++) {
            $h .= '<div class="tu-slot">' . bs_tu_match_html($ms["main-$r-$p"], $teams, $r === 1 ? 'Freilos' : 'Noch offen') . '</div>';
        }
        $h .= '</div></div>';
    }
    $h .= '</div></div>';
    return isset($ms["third-$rounds-0"]) ? $h . '<div class="tu-third"><h4>Spiel um Platz 3</h4>' . bs_tu_match_html($ms["third-$rounds-0"], $teams) . '</div>' : $h;
}

function bs_tu_league(array $teams, array $ms): string
{
    $h = '<h3>Tabelle</h3><div class="tu-scroll" tabindex="0" role="region" aria-label="Tabelle"><table class="tu-table"><thead><tr><th scope="col">Platz</th><th scope="col">Name</th><th scope="col">Spiele</th><th scope="col">Siege</th><th scope="col">Unentschieden</th><th scope="col">Niederlagen</th><th scope="col">Differenz</th><th scope="col">Punkte</th></tr></thead><tbody>';
    foreach (bs_tu_table(array_keys($teams), $ms) as $i => $r) {
        $diff = $r['plus'] - $r['minus'];
        $h .= '<tr><td>' . ($i + 1) . '</td><th scope="row">' . e($teams[$r['id']]['name']) . '</th><td>' . $r['games'] . '</td><td>' . $r['won'] . '</td><td>' . $r['draw'] . '</td><td>' . $r['lost'] . '</td><td>' . ($diff > 0 ? '+' : '') . $diff . '</td><td><strong>' . $r['points'] . '</strong></td></tr>';
    }
    $h .= '</tbody></table></div><h3>Spielplan</h3><div class="tu-days">';
    for ($r = 1; $r <= bs_tu_rounds($ms); $r++) {
        $h .= '<div><h4>' . $r . '. Spieltag</h4>' . implode('', array_map(fn ($m) => bs_tu_match_html($m, $teams), array_filter($ms, fn ($m) => $m['round'] === $r))) . '</div>';
    }
    return $h . '</div>';
}

/* ---------------------------------------------------------------------------
 * Blöcke
 * ------------------------------------------------------------------------- */
$icon = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 5H4v1.5A3.5 3.5 0 0 0 7.5 10M17 5h3v1.5a3.5 3.5 0 0 1-3.5 3.5M12 14v3M8.5 20h7M9.5 20c0-1.7 1-3 2.5-3s2.5 1.3 2.5 3"/></svg>';

register_block('turniere', [
    'label' => 'Turniere',
    'icon' => $icon,
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Übersicht aller Turniere',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Unsere Turniere', 'summary' => true],
        ['name' => 'done', 'type' => 'checkbox', 'label' => 'Auch beendete Turniere zeigen', 'default' => true],
        ['name' => 'empty', 'type' => 'text', 'label' => 'Text, wenn kein Turnier geplant ist', 'default' => 'Zurzeit ist kein Turnier geplant. Schau bald wieder vorbei!'],
    ],
    'render' => 'bs_tu_render_list',
]);

register_block('turnier', [
    'label' => 'Einzelnes Turnier',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h5v5H3M3 14h5v5H3M8 7.5h4v9H8M12 12h4"/><rect x="16" y="9.5" width="5" height="5" rx="1"/></svg>',
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Ein Turnier mit Anmeldung, Turnierbaum und Ergebnissen',
    'fields' => [
        ['name' => 'turnier', 'type' => 'select', 'label' => 'Turnier', 'default' => '',
            'options' => function () {
                bs_tu_install();
                $o = ['' => 'Bitte wählen …'];
                foreach (q_all('SELECT id, title FROM {tu_tournaments} ORDER BY id DESC') as $t) {
                    $o[$t['id']] = $t['title'];
                }
                return $o;
            }, 'help' => 'Turniere legst du unter „Turniere“ an. Jedes hat auch eine eigene Seite.'],
        ['name' => 'title', 'type' => 'checkbox', 'label' => 'Name des Turniers als Überschrift zeigen', 'default' => true],
    ],
    'render' => function (array $d) {
        $t = bs_tu_get((int) bd($d, 'turnier', 0));
        if (!$t || $t['status'] === 'draft') {
            return is_logged_in() ? '<p class="cf-note">Nur für dich sichtbar: ' . ($t ? 'Dieses Turnier ist noch ein Entwurf.' : 'Bitte wähle im Editor ein Turnier aus.') . '</p>' : '';
        }
        return bs_tu_render_one($t, bd_bool($d, 'title', true));
    },
]);

register_block('matches', [
    'label' => 'Matches',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M12 6v12M7.5 10v4M16.5 10v4"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Nächste Matches und letzte Ergebnisse deines Clans',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Matches', 'summary' => true],
        ['name' => 'show', 'type' => 'select', 'label' => 'Was zeigen?', 'default' => 'both', 'half' => true, 'options' => ['both' => 'Nächste und letzte', 'next' => 'Nur nächste', 'last' => 'Nur Ergebnisse']],
        ['name' => 'count', 'type' => 'number', 'label' => 'Wie viele jeweils?', 'default' => 5, 'min' => 1, 'max' => 50, 'half' => true],
        ['name' => 'game', 'type' => 'text', 'label' => 'Nur dieses Spiel (optional)'],
    ],
    'render' => 'bs_tu_render_games',
]);

/** Ein Match gilt als gespielt, sobald ein Ergebnis eingetragen ist. So stimmt die Anzeige auch auf zwischengespeicherten Seiten. */
function bs_tu_render_games(array $d): string
{
    bs_tu_install();
    $n = max(1, min(50, (int) bd($d, 'count', 5)));
    $show = bd_choice($d, 'show', ['both', 'next', 'last'], 'both');
    $game = trim((string) bd($d, 'game'));
    $sql = fn (string $cond, string $dir): array => q_all('SELECT * FROM {tu_games} WHERE s1 IS ' . $cond . ($game !== '' ? ' AND game = ?' : '') . ' ORDER BY start_at ' . $dir . ' LIMIT ' . $n, $game !== '' ? [$game] : []);
    $sets = ['Nächste Matches' => $show !== 'last' ? $sql('NULL', 'ASC') : [], 'Letzte Ergebnisse' => $show !== 'next' ? $sql('NOT NULL', 'DESC') : []];
    $title = trim((string) bd($d, 'title'));
    $h = bs_tu_assets() . '<div class="tu">' . ($title !== '' ? '<h2 class="tu-title">' . e($title) . '</h2>' : '');
    if (!array_filter($sets)) {
        return $h . '<p class="muted">Zurzeit sind keine Matches eingetragen.</p>' . (user_can('manage_settings') ? '<p class="cf-note">Nur für dich sichtbar: <a href="' . e(admin_url('plugin', ['slug' => 'turniere', 'tab' => 'matches'])) . '">Matches eintragen</a></p>' : '') . '</div>';
    }
    foreach ($sets as $label => $rows) {
        if (!$rows) {
            continue;
        }
        $h .= ($show === 'both' ? '<h3 class="tu-games-h">' . $label . '</h3>' : '') . '<ul class="tu-games">';
        foreach ($rows as $g) {
            $played = $g['s1'] !== null;
            $res = $played ? ((int) $g['s1'] <=> (int) $g['s2']) : 0;
            $us = $g['team'] !== '' ? $g['team'] : (bs_tu_opt('clan') ?: site_name());
            $h .= '<li><div class="tu-g-when"><time datetime="' . e(str_replace(' ', 'T', (string) $g['start_at'])) . '">' . e(date('d.m.Y', strtotime((string) $g['start_at']))) . '</time><span>' . e(date('H:i', strtotime((string) $g['start_at']))) . ' Uhr</span></div>'
                . '<div class="tu-g-who"><strong>' . e($us) . ' gegen ' . e($g['opponent']) . '</strong><span>' . e(implode(' · ', array_filter([$g['game'], $g['event']], 'strlen'))) . '</span></div>'
                . '<div class="tu-g-res">' . ($played ? '<b>' . (int) $g['s1'] . ' : ' . (int) $g['s2'] . '</b><span class="tu-pill is-' . ($res > 0 ? 'win' : ($res < 0 ? 'loss' : 'draw')) . '">' . ($res > 0 ? 'Sieg' : ($res < 0 ? 'Niederlage' : 'Unentschieden')) . '</span>' : '')
                . ($g['url'] !== '' ? '<a' . link_attrs(resolve_link((string) $g['url']), true) . '>' . ($played ? 'Video' : 'Zuschauen') . '</a>' : '') . '</div></li>';
        }
        $h .= '</ul>';
    }
    return $h . '</div>';
}

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */
add_admin_page('turniere', 'Turniere', function () {
    require_once __DIR__ . '/inc/admin.php';
    bs_tu_admin();
}, 'manage_settings');
