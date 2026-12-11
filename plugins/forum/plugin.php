<?php
/**
 * Plugin Name: Forum
 * Description: Ein eigenes Forum für deine Website. Besucher registrieren sich mit E-Mail-Bestätigung, starten Themen und antworten. Mit Bereichen, E-Mail-Benachrichtigung bei Antworten, „Gefällt mir“, Suche, Profilen, Melde-Funktion und Moderation. Das Forum erreichst du unter /forum.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

const BS_FO_VERSION = '1.0';

/* ---------------------------------------------------------------------------
 * Datenbank
 * ------------------------------------------------------------------------- */
function bs_fo_install(): void
{
    if (setting('forum_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT' : 'INTEGER';
    $s = function (int $n) use ($my): string {
        return $my ? 'VARCHAR(' . $n . ')' : 'TEXT';
    };
    $long = $my ? 'MEDIUMTEXT' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    $tables = [
        "CREATE TABLE IF NOT EXISTS {fo_categories} ($id, name {$s(120)} NOT NULL, slug {$s(140)} NOT NULL, description TEXT NULL, sort $int NOT NULL DEFAULT 0, locked $int NOT NULL DEFAULT 0, topics $int NOT NULL DEFAULT 0, posts $int NOT NULL DEFAULT 0, last_post_id $int NOT NULL DEFAULT 0, created_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {fo_topics} ($id, category_id $int NOT NULL, member_id $int NOT NULL, title {$s(200)} NOT NULL, slug {$s(200)} NOT NULL DEFAULT '', status {$s(20)} NOT NULL DEFAULT 'ok', pinned $int NOT NULL DEFAULT 0, closed $int NOT NULL DEFAULT 0, replies $int NOT NULL DEFAULT 0, views $int NOT NULL DEFAULT 0, first_post_id $int NOT NULL DEFAULT 0, last_post_id $int NOT NULL DEFAULT 0, last_member_id $int NOT NULL DEFAULT 0, last_post_at $dt NOT NULL, created_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {fo_posts} ($id, topic_id $int NOT NULL, member_id $int NOT NULL, body $long NOT NULL, status {$s(20)} NOT NULL DEFAULT 'ok', likes $int NOT NULL DEFAULT 0, created_at $dt NOT NULL, edited_at $dt NULL, edited_by $int NOT NULL DEFAULT 0$end",
        "CREATE TABLE IF NOT EXISTS {fo_members} ($id, user_id $int NOT NULL DEFAULT 0, name {$s(60)} NOT NULL, email {$s(190)} NOT NULL DEFAULT '', new_email {$s(190)} NOT NULL DEFAULT '', pass {$s(255)} NOT NULL DEFAULT '', status {$s(20)} NOT NULL DEFAULT 'unconfirmed', role {$s(20)} NOT NULL DEFAULT 'member', about TEXT NULL, notify $int NOT NULL DEFAULT 1, posts $int NOT NULL DEFAULT 0, remember_hash {$s(64)} NOT NULL DEFAULT '', remember_until $dt NULL, read_before $dt NULL, last_seen $dt NULL, created_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {fo_reads} (member_id $int NOT NULL, topic_id $int NOT NULL, read_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {fo_subs} (member_id $int NOT NULL, topic_id $int NOT NULL, notified $int NOT NULL DEFAULT 0, created_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {fo_likes} (post_id $int NOT NULL, member_id $int NOT NULL, created_at $dt NOT NULL$end",
        "CREATE TABLE IF NOT EXISTS {fo_reports} ($id, post_id $int NOT NULL, member_id $int NOT NULL, reason TEXT NULL, status {$s(20)} NOT NULL DEFAULT 'open', created_at $dt NOT NULL$end",
    ];
    foreach ($tables as $t) {
        db()->exec(sql($t));
    }
    $idx = [
        ['fo_topics', 'cat', 'category_id, status, last_post_at'],
        ['fo_posts', 'topic', 'topic_id, status'],
        ['fo_posts', 'member', 'member_id'],
        ['fo_members', 'email', 'email'],
        ['fo_members', 'name', 'name'],
        ['fo_reads', 'mt', 'member_id, topic_id'],
        ['fo_subs', 'tm', 'topic_id, member_id'],
        ['fo_likes', 'pm', 'post_id, member_id'],
        ['fo_reports', 'status', 'status'],
    ];
    foreach ($idx as [$table, $name, $cols]) {
        try {
            db()->exec(sql($my ? "CREATE INDEX idx_{$table}_$name ON {" . $table . "} ($cols)" : "CREATE INDEX IF NOT EXISTS {" . $table . "}_$name ON {" . $table . "} ($cols)"));
        } catch (Throwable $e) {
            // gibt es schon
        }
    }
    if (!(int) q_val('SELECT COUNT(*) FROM {fo_categories}')) {
        db_insert('fo_categories', ['name' => 'Ankündigungen', 'slug' => 'ankuendigungen', 'description' => 'Neuigkeiten vom Team. Hier können nur Moderatoren neue Themen starten.', 'sort' => 1, 'locked' => 1, 'created_at' => now()]);
        db_insert('fo_categories', ['name' => 'Allgemeines', 'slug' => 'allgemeines', 'description' => 'Fragen, Ideen und alles, was sonst nirgends passt.', 'sort' => 2, 'locked' => 0, 'created_at' => now()]);
    }
    set_setting('forum_db', '1');
}

/* ---------------------------------------------------------------------------
 * Einstellungen
 * ------------------------------------------------------------------------- */
function bs_fo_opt(string $k): string
{
    $def = [
        'title' => 'Forum',
        'intro' => 'Willkommen in unserem Forum! Stell Fragen, tausch dich aus und hilf anderen weiter.',
        'slug' => 'forum',
        'register' => 'open',   // open · approval · closed
        'guests' => '1',        // Gäste dürfen lesen
        'premod' => '0',        // so viele erste Beiträge neuer Mitglieder vorher prüfen
        'notify' => 'reports',  // none · reports · all
        'edit' => '0',          // Minuten, in denen eigene Beiträge bearbeitet werden dürfen (0 = immer)
        'links' => '3',         // Links werden erst ab so vielen Beiträgen anklickbar
        'privacy' => '/datenschutz',
        'rules' => "Sei freundlich und respektvoll – auch wenn du anderer Meinung bist.\nKeine Werbung, kein Spam und keine Beleidigungen.\nTeile keine privaten Daten von anderen.\nBeiträge, die gegen diese Regeln verstoßen, können gelöscht werden.",
    ];
    return (string) setting('fo_' . $k, $def[$k] ?? '');
}

function bs_fo_base(): string
{
    $s = slugify(bs_fo_opt('slug'));
    return $s !== '' ? $s : 'forum';
}

function bs_fo_url(string $path = '', array $q = []): string
{
    return url(bs_fo_base() . ($path !== '' ? '/' . $path : ''), $q);
}

function bs_fo_abs(string $path = '', array $q = []): string
{
    return trusted_absolute_url(bs_fo_url($path, $q));
}

function bs_fo_topic_url(array $t, array $q = []): string
{
    return bs_fo_url('thema/' . (int) $t['id'] . ($t['slug'] !== '' ? '-' . $t['slug'] : ''), $q);
}

function bs_fo_cat_url(array $c, array $q = []): string
{
    return bs_fo_url('bereich/' . $c['slug'], $q);
}

function bs_fo_member_url(array $m): string
{
    $s = slugify((string) $m['name']);
    return bs_fo_url('mitglied/' . (int) $m['id'] . ($s !== '' ? '-' . $s : ''));
}

function bs_fo_post_url(int $id): string
{
    return bs_fo_url('beitrag/' . $id);
}

/** Signatur für Links in E-Mails (ohne gespeicherte Zufallswerte) */
function bs_fo_sig(string ...$parts): string
{
    return substr(hash_hmac('sha256', 'fo|' . implode('|', $parts), site_secret()), 0, 32);
}

function bs_fo_lower(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s) : strtolower($s);
}

function bs_fo_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

/* ---------------------------------------------------------------------------
 * Mitglieder und Anmeldung
 * ------------------------------------------------------------------------- */
function bs_fo_cookie_name(): string
{
    return 'bs_fo_' . substr(md5(CMS_ROOT), 0, 6);
}

function bs_fo_member(int $id): ?array
{
    return $id > 0 ? q_one('SELECT * FROM {fo_members} WHERE id = ?', [$id]) : null;
}

/** Das angemeldete Mitglied (oder null für Gäste) */
function bs_fo_me(bool $refresh = false): ?array
{
    if (!$refresh && array_key_exists('BS_FO_ME', $GLOBALS)) {
        return $GLOBALS['BS_FO_ME'];
    }
    bs_fo_install();
    $m = null;
    $u = current_user();
    if ($u) {
        // Wer in der Verwaltung angemeldet ist, schreibt im Forum automatisch als „Team“
        $m = bs_fo_member_for_user($u);
    } elseif (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['fo_mid'])) {
        $m = bs_fo_member((int) $_SESSION['fo_mid']);
        if (!$m || $m['status'] !== 'active' || ($_SESSION['fo_pw'] ?? '') !== bs_fo_pw_mark($m)) {
            unset($_SESSION['fo_mid'], $_SESSION['fo_pw']);
            $m = null;
        }
    }
    if (!$m && !$u) {
        $m = bs_fo_from_remember();
    }
    if ($m && $m['status'] !== 'active') {
        $m = null;
    }
    if ($m && strtotime((string) $m['last_seen']) < time() - 300) {
        q('UPDATE {fo_members} SET last_seen = ? WHERE id = ?', [now(), $m['id']]);
    }
    return $GLOBALS['BS_FO_ME'] = $m;
}

/** Kurzer Fingerabdruck des Passworts: Nach einer Passwortänderung sind alte Anmeldungen ungültig */
function bs_fo_pw_mark(array $m): string
{
    return substr(hash('sha256', 'fo|' . $m['pass']), 0, 16);
}

function bs_fo_member_for_user(array $u): ?array
{
    $m = q_one('SELECT * FROM {fo_members} WHERE user_id = ?', [(int) $u['id']]);
    if ($m) {
        return $m;
    }
    $email = strtolower(trim((string) $u['email']));
    if ($email !== '' && ($ex = q_one("SELECT * FROM {fo_members} WHERE email = ? AND user_id = 0 AND status <> 'deleted'", [$email]))) {
        db_update('fo_members', ['user_id' => (int) $u['id'], 'status' => 'active'], 'id = ?', [$ex['id']]);
        return bs_fo_member((int) $ex['id']);
    }
    $id = db_insert('fo_members', [
        'user_id' => (int) $u['id'], 'name' => bs_fo_unique_name(user_name($u)), 'email' => $email, 'status' => 'active', 'role' => 'member',
        'about' => '', 'notify' => 1, 'created_at' => now(), 'read_before' => now(), 'last_seen' => now(),
    ]);
    return bs_fo_member($id);
}

function bs_fo_unique_name(string $name): string
{
    $name = trim((string) preg_replace('/[^\p{L}\p{N} ._\-]+/u', '', $name)) ?: 'Team';
    $name = mb_safe_substr($name, 26);
    $try = $name;
    for ($i = 2; bs_fo_name_taken($try); $i++) {
        $try = $name . ' ' . $i;
    }
    return $try;
}

function bs_fo_name_taken(string $name, int $except = 0): bool
{
    return (bool) q_val("SELECT COUNT(*) FROM {fo_members} WHERE LOWER(name) = ? AND status <> 'deleted' AND id <> ?", [bs_fo_lower($name), $except]);
}

/** Problem mit einem gewünschten Namen? (null = in Ordnung) */
function bs_fo_name_problem(string $name, int $except = 0): ?string
{
    if (bs_fo_len($name) < 3 || bs_fo_len($name) > 30) {
        return 'Dein Name muss 3 bis 30 Zeichen lang sein.';
    }
    if (!preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N}._\-]| (?! ))*[\p{L}\p{N}]$/u', $name)) {
        return 'Im Namen sind nur Buchstaben, Ziffern, Leerzeichen sowie . _ - erlaubt.';
    }
    $l = bs_fo_lower($name);
    foreach (['admin', 'administrator', 'moderator', 'mod', 'team', 'system', 'gast', 'support', 'gelöschtes mitglied', 'webmaster'] as $r) {
        if ($l === $r) {
            return 'Diesen Namen kannst du leider nicht verwenden.';
        }
    }
    if (bs_fo_name_taken($name, $except)) {
        return 'Diesen Namen gibt es schon. Bitte wähle einen anderen.';
    }
    return null;
}

function bs_fo_login_session(array $m): void
{
    start_session(true);
    session_regenerate_id(true);
    $_SESSION['fo_mid'] = (int) $m['id'];
    $_SESSION['fo_pw'] = bs_fo_pw_mark($m);
    $GLOBALS['BS_FO_ME'] = $m;
}

function bs_fo_remember_set(array $m): void
{
    $token = bin2hex(random_bytes(20));
    db_update('fo_members', ['remember_hash' => hash('sha256', $token), 'remember_until' => date('Y-m-d H:i:s', time() + 60 * 86400)], 'id = ?', [$m['id']]);
    setcookie(bs_fo_cookie_name(), $m['id'] . '.' . $token, ['expires' => time() + 60 * 86400, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function bs_fo_remember_clear(?array $m = null): void
{
    if ($m) {
        db_update('fo_members', ['remember_hash' => '', 'remember_until' => null], 'id = ?', [$m['id']]);
    }
    if (isset($_COOKIE[bs_fo_cookie_name()])) {
        setcookie(bs_fo_cookie_name(), '', ['expires' => time() - 3600, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        unset($_COOKIE[bs_fo_cookie_name()]);
    }
}

/** „Angemeldet bleiben“: Anmeldung aus dem Cookie wiederherstellen */
function bs_fo_from_remember(): ?array
{
    $c = (string) ($_COOKIE[bs_fo_cookie_name()] ?? '');
    if ($c === '') {
        return null;
    }
    if (!preg_match('/^(\d{1,10})\.([a-f0-9]{40})$/', $c, $mm)) {
        bs_fo_remember_clear();
        return null;
    }
    $m = bs_fo_member((int) $mm[1]);
    if (!$m || $m['status'] !== 'active' || $m['remember_hash'] === '' || !$m['remember_until'] || $m['remember_until'] < now()
        || !hash_equals((string) $m['remember_hash'], hash('sha256', $mm[2]))) {
        bs_fo_remember_clear();
        return null;
    }
    bs_fo_login_session($m);
    return $m;
}

function bs_fo_logout(): void
{
    $m = bs_fo_me();
    if ($m && !(int) $m['user_id']) {
        bs_fo_remember_clear($m);
    }
    unset($_SESSION['fo_mid'], $_SESSION['fo_pw']);
    if (empty($_SESSION['uid'])) {
        logout();
    }
    $GLOBALS['BS_FO_ME'] = null;
}

/** Darf diese Person moderieren? (Moderatoren und Redakteure/Administratoren der Website) */
function bs_fo_is_mod(?array $m): bool
{
    if (!$m) {
        return false;
    }
    if ($m['role'] === 'mod') {
        return true;
    }
    $u = current_user();
    return $u && (int) $m['user_id'] === (int) $u['id'] && user_can('edit_content');
}

function bs_fo_is_team(array $m): bool
{
    return (int) $m['user_id'] > 0 || $m['role'] === 'mod';
}

function bs_fo_name(?array $m): string
{
    if (!$m || $m['status'] === 'deleted') {
        return 'Gelöschtes Mitglied';
    }
    return (string) $m['name'];
}

function bs_fo_badge(?array $m): string
{
    if (!$m || $m['status'] === 'deleted') {
        return '';
    }
    if ((int) $m['user_id'] > 0) {
        return '<span class="bsf-badge team">Team</span>';
    }
    if ($m['role'] === 'mod') {
        return '<span class="bsf-badge team">Moderator</span>';
    }
    return $m['status'] === 'banned' ? '<span class="bsf-badge">Gesperrt</span>' : '';
}

function bs_fo_avatar(?array $m, string $size = ''): string
{
    $gone = !$m || $m['status'] === 'deleted';
    $name = trim(bs_fo_name($m));
    $words = preg_split('/[\s._\-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $first = function (string $w): string {
        return function_exists('mb_substr') ? mb_substr($w, 0, 1) : substr($w, 0, 1);
    };
    $ini = $gone ? '?' : $first($words[0]) . (count($words) > 1 ? $first($words[count($words) - 1]) : '');
    $hue = $gone ? 0 : ((int) $m['id'] * 67) % 360;
    return '<span class="bsf-av' . ($size !== '' ? ' bsf-av-' . $size : '') . ($gone ? ' is-gone' : '') . '" style="--h:' . $hue . '" aria-hidden="true">' . e($ini) . '</span>';
}

function bs_fo_member_link(?array $m): string
{
    if (!$m || $m['status'] === 'deleted') {
        return '<span class="bsf-gone">Gelöschtes Mitglied</span>';
    }
    return '<a href="' . e(bs_fo_member_url($m)) . '">' . e($m['name']) . '</a>';
}

/** Mehrere Mitglieder auf einmal laden: [id => Mitglied] */
function bs_fo_members(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return [];
    }
    $out = [];
    foreach (q_all('SELECT * FROM {fo_members} WHERE id IN (' . implode(',', $ids) . ')') as $m) {
        $out[(int) $m['id']] = $m;
    }
    return $out;
}

function bs_fo_can_read(): bool
{
    return bs_fo_opt('guests') === '1' || bs_fo_me() !== null;
}

/* ---------------------------------------------------------------------------
 * Text: Formatierung, Zeiten, Auszüge
 * ------------------------------------------------------------------------- */

/**
 * Beitrag in HTML umwandeln. Erlaubt ist nur eine einfache Schreibweise:
 * **fett**, *kursiv*, ~~durchgestrichen~~, `Code`, ```Codeblock```, > Zitat, - Liste, 1. Liste, Links.
 * Alles andere wird als Text ausgegeben – HTML im Beitrag ist also nie wirksam.
 */
function bs_fo_format(string $text, bool $links = true): string
{
    $text = str_replace(["\r\n", "\r", "\x01", "\x02", "\x03"], ["\n", "\n", '', '', ''], $text);
    $store = [];
    $keep = function (string $html, string $mark = "\x01") use (&$store): string {
        $store[] = $html;
        return $mark . (count($store) - 1) . "\x02";
    };
    // Codeblöcke und Code zuerst herausnehmen, damit darin nichts umgewandelt wird
    $text = (string) preg_replace_callback('/```[^\n`]*\n?(.*?)```/s', function ($m) use ($keep) {
        return "\n" . $keep('<pre><code>' . e(trim($m[1], "\n")) . '</code></pre>', "\x03") . "\n";
    }, $text);
    $text = (string) preg_replace_callback('/`([^`\n]+)`/', function ($m) use ($keep) {
        return $keep('<code>' . e($m[1]) . '</code>');
    }, $text);
    $link = function (string $url, string $label) use ($links, $keep): string {
        $href = stripos($url, 'www.') === 0 ? 'https://' . $url : $url;
        if (!$links) {
            return $keep('<span class="bsf-nolink">' . e($label) . '</span>');
        }
        return $keep('<a href="' . e($href) . '" rel="nofollow ugc noopener" target="_blank">' . e($label) . '</a>');
    };
    // [Text](https://…)
    $text = (string) preg_replace_callback('~\[([^\]\n]{1,120})\]\((https?://[^\s()<>]+)\)~iu', function ($m) use ($link) {
        return $link($m[2], $m[1]);
    }, $text);
    // Nackte Adressen
    $text = (string) preg_replace_callback('~(?<![\w/@\x01])(?:https?://|www\.)[^\s<>"\'\x01\x02]+~iu', function ($m) use ($link) {
        $url = $m[0];
        $trail = '';
        while ($url !== '' && preg_match('/[.,;:!?)\]]$/', $url)) {
            if (substr($url, -1) === ')' && substr_count($url, '(') >= substr_count($url, ')')) {
                break;
            }
            $trail = substr($url, -1) . $trail;
            $url = substr($url, 0, -1);
        }
        $label = bs_fo_len($url) > 64 ? mb_safe_substr($url, 48) . '…' : $url;
        return $link($url, $label) . $trail;
    }, $text);

    $text = e($text);
    $inline = function (string $s): string {
        $s = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $s);
        $s = (string) preg_replace('/(?<![\w*])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![\w*])/u', '<em>$1</em>', $s);
        $s = (string) preg_replace('/(?<![\w])_(?=\S)(.+?)(?<=\S)_(?![\w])/u', '<em>$1</em>', $s);
        return (string) preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/u', '<del>$1</del>', $s);
    };
    $html = bs_fo_blocks(explode("\n", $text), $inline, 0);
    // Platzhalter zurück
    for ($i = count($store) - 1; $i >= 0; $i--) {
        $html = str_replace(["\x01" . $i . "\x02", "\x03" . $i . "\x02"], $store[$i], $html);
    }
    return $html;
}

/** Zeilen in Absätze, Zitate und Listen gliedern */
function bs_fo_blocks(array $lines, callable $inline, int $depth): string
{
    $out = '';
    $para = [];
    $flush = function () use (&$para, &$out, $inline) {
        if ($para) {
            $out .= '<p>' . implode('<br>', array_map($inline, $para)) . '</p>';
            $para = [];
        }
    };
    $n = count($lines);
    for ($i = 0; $i < $n; $i++) {
        $line = rtrim($lines[$i]);
        if (trim($line) === '') {
            $flush();
            continue;
        }
        // Codeblock-Platzhalter steht allein in seiner Zeile
        if (preg_match('/^\s*\x03\d+\x02\s*$/', $line)) {
            $flush();
            $out .= trim($line);
            continue;
        }
        if (preg_match('/^\s*&gt; ?/', $line) && $depth < 4) {
            $flush();
            $q = [];
            while ($i < $n && preg_match('/^\s*&gt; ?(.*)$/', rtrim($lines[$i]), $m)) {
                $q[] = $m[1];
                $i++;
            }
            $i--;
            $out .= '<blockquote>' . bs_fo_blocks($q, $inline, $depth + 1) . '</blockquote>';
            continue;
        }
        if (preg_match('/^\s*[-*•] +\S/u', $line) || preg_match('/^\s*\d{1,3}[.)] +\S/', $line)) {
            $flush();
            $ordered = (bool) preg_match('/^\s*\d/', $line);
            $items = [];
            $re = $ordered ? '/^\s*\d{1,3}[.)] +(.*)$/' : '/^\s*[-*•] +(.*)$/u';
            while ($i < $n && preg_match($re, rtrim($lines[$i]), $m)) {
                $items[] = '<li>' . $inline($m[1]) . '</li>';
                $i++;
            }
            $i--;
            $out .= $ordered ? '<ol>' . implode('', $items) . '</ol>' : '<ul>' . implode('', $items) . '</ul>';
            continue;
        }
        $para[] = $line;
    }
    $flush();
    return $out;
}

/** Beitrag als einfacher Text (für Auszüge, Suche, E-Mails) */
function bs_fo_plain(string $body, bool $withQuotes = false): string
{
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $body = (string) preg_replace('/```[^\n`]*\n?(.*?)```/s', '$1', $body);
    $body = (string) ($withQuotes ? preg_replace('/^[ \t]*(?:>[ \t]?)+/m', '', $body) : preg_replace('/^\s*>.*$/m', '', $body));
    $body = (string) preg_replace('~\[([^\]\n]{1,120})\]\((https?://[^\s()<>]+)\)~iu', '$1 ($2)', $body);
    $body = str_replace(['**', '~~', '`'], '', $body);
    $body = (string) preg_replace('/(?<![\p{L}\p{N}*_])[*_](?=\S)(.+?)(?<=\S)[*_](?![\p{L}\p{N}*_])/u', '$1', $body);
    return trim((string) preg_replace('/[ \t]+/', ' ', preg_replace('/\n{3,}/', "\n\n", $body)));
}

/** „vor 5 Minuten“, „gestern, 14:30“, „3. Dez.“ … */
function bs_fo_ago(?string $dt): string
{
    $t = strtotime((string) $dt);
    if (!$t) {
        return '';
    }
    $d = time() - $t;
    if ($d < 60) {
        $txt = 'gerade eben';
    } elseif ($d < 3600) {
        $n = (int) floor($d / 60);
        $txt = 'vor ' . $n . ($n === 1 ? ' Minute' : ' Minuten');
    } elseif (date('Y-m-d', $t) === date('Y-m-d')) {
        $txt = 'heute, ' . date('H:i', $t);
    } elseif (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) {
        $txt = 'gestern, ' . date('H:i', $t);
    } else {
        $mon = ['Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sept.', 'Okt.', 'Nov.', 'Dez.'];
        $txt = date('j', $t) . '. ' . $mon[(int) date('n', $t) - 1] . (date('Y', $t) !== date('Y') ? ' ' . date('Y', $t) : '');
    }
    return '<time datetime="' . e(date('c', $t)) . '" title="' . e(format_date($dt, true)) . '">' . e($txt) . '</time>';
}

function bs_fo_num(int $n, string $one, string $many): string
{
    return number_format($n, 0, ',', '.') . ' ' . ($n === 1 ? $one : $many);
}

/* ---------------------------------------------------------------------------
 * Zähler aktuell halten
 * ------------------------------------------------------------------------- */
function bs_fo_sync_topic(int $tid): void
{
    $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$tid]);
    if (!$t) {
        return;
    }
    $alive = (int) q_val("SELECT COUNT(*) FROM {fo_posts} WHERE topic_id = ? AND status IN ('ok', 'pending')", [$tid]);
    if (!$alive) {
        bs_fo_delete_topic($t);
        return;
    }
    $first = q_one('SELECT id, status FROM {fo_posts} WHERE topic_id = ? ORDER BY id LIMIT 1', [$tid]);
    $last = q_one("SELECT id, member_id, created_at FROM {fo_posts} WHERE topic_id = ? AND status = 'ok' ORDER BY id DESC LIMIT 1", [$tid]);
    $replies = (int) q_val("SELECT COUNT(*) FROM {fo_posts} WHERE topic_id = ? AND status = 'ok' AND id <> ?", [$tid, $first['id']]);
    db_update('fo_topics', [
        'first_post_id' => (int) $first['id'],
        'last_post_id' => $last ? (int) $last['id'] : (int) $first['id'],
        'last_post_at' => $last ? $last['created_at'] : $t['created_at'],
        'last_member_id' => $last ? (int) $last['member_id'] : (int) $t['member_id'],
        'replies' => $replies,
        'status' => $first['status'] === 'pending' ? 'pending' : 'ok',
    ], 'id = ?', [$tid]);
    bs_fo_sync_cat((int) $t['category_id']);
}

function bs_fo_sync_cat(int $cid): void
{
    $topics = (int) q_val("SELECT COUNT(*) FROM {fo_topics} WHERE category_id = ? AND status = 'ok'", [$cid]);
    $posts = (int) q_val("SELECT COUNT(*) FROM {fo_posts} p JOIN {fo_topics} t ON t.id = p.topic_id WHERE t.category_id = ? AND t.status = 'ok' AND p.status = 'ok'", [$cid]);
    $last = (int) q_val("SELECT last_post_id FROM {fo_topics} WHERE category_id = ? AND status = 'ok' ORDER BY last_post_at DESC LIMIT 1", [$cid]);
    db_update('fo_categories', ['topics' => $topics, 'posts' => $posts, 'last_post_id' => $last], 'id = ?', [$cid]);
}

function bs_fo_sync_member(int $mid): void
{
    if ($mid > 0) {
        db_update('fo_members', ['posts' => (int) q_val("SELECT COUNT(*) FROM {fo_posts} WHERE member_id = ? AND status = 'ok'", [$mid])], 'id = ?', [$mid]);
    }
}

/* ---------------------------------------------------------------------------
 * Beiträge und Themen anlegen, löschen, freigeben
 * ------------------------------------------------------------------------- */

/** Müssen Beiträge dieses Mitglieds erst freigegeben werden? */
function bs_fo_needs_approval(array $m): bool
{
    $n = (int) bs_fo_opt('premod');
    return $n > 0 && !bs_fo_is_team($m) && (int) $m['posts'] < $n;
}

/** Dürfen Links dieses Mitglieds anklickbar sein? (gegen Werbe-Spam) */
function bs_fo_links_ok(?array $m): bool
{
    return $m && (bs_fo_is_team($m) || (int) $m['posts'] >= (int) bs_fo_opt('links'));
}

function bs_fo_new_post(array $topic, array $me, string $body): array
{
    $pending = bs_fo_needs_approval($me);
    $id = db_insert('fo_posts', ['topic_id' => (int) $topic['id'], 'member_id' => (int) $me['id'], 'body' => $body, 'status' => $pending ? 'pending' : 'ok', 'likes' => 0, 'created_at' => now(), 'edited_by' => 0]);
    bs_fo_sync_topic((int) $topic['id']);
    bs_fo_sync_member((int) $me['id']);
    return q_one('SELECT * FROM {fo_posts} WHERE id = ?', [$id]);
}

function bs_fo_delete_topic(array $t): void
{
    $ids = array_map('intval', array_column(q_all('SELECT id FROM {fo_posts} WHERE topic_id = ?', [$t['id']]), 'id'));
    $members = array_column(q_all('SELECT DISTINCT member_id FROM {fo_posts} WHERE topic_id = ?', [$t['id']]), 'member_id');
    if ($ids) {
        $in = implode(',', $ids);
        q('DELETE FROM {fo_likes} WHERE post_id IN (' . $in . ')');
        q('DELETE FROM {fo_reports} WHERE post_id IN (' . $in . ')');
    }
    q('DELETE FROM {fo_posts} WHERE topic_id = ?', [$t['id']]);
    q('DELETE FROM {fo_subs} WHERE topic_id = ?', [$t['id']]);
    q('DELETE FROM {fo_reads} WHERE topic_id = ?', [$t['id']]);
    q('DELETE FROM {fo_topics} WHERE id = ?', [$t['id']]);
    bs_fo_sync_cat((int) $t['category_id']);
    foreach ($members as $mid) {
        bs_fo_sync_member((int) $mid);
    }
}

/**
 * Beitrag löschen. Der erste Beitrag eines Themas mit Antworten bleibt als „gelöscht“ stehen,
 * damit das Gespräch verständlich bleibt. Ohne Antworten verschwindet das ganze Thema.
 */
function bs_fo_delete_post(array $p): void
{
    $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$p['topic_id']]);
    if (!$t) {
        q('DELETE FROM {fo_posts} WHERE id = ?', [$p['id']]);
        return;
    }
    $first = (int) q_val('SELECT MIN(id) FROM {fo_posts} WHERE topic_id = ?', [$t['id']]);
    $others = (int) q_val("SELECT COUNT(*) FROM {fo_posts} WHERE topic_id = ? AND id <> ? AND status IN ('ok', 'pending')", [$t['id'], $p['id']]);
    if ((int) $p['id'] === $first && !$others) {
        bs_fo_delete_topic($t);
        return;
    }
    if ((int) $p['id'] === $first) {
        db_update('fo_posts', ['status' => 'deleted', 'body' => ''], 'id = ?', [$p['id']]);
    } else {
        q('DELETE FROM {fo_posts} WHERE id = ?', [$p['id']]);
    }
    q('DELETE FROM {fo_likes} WHERE post_id = ?', [$p['id']]);
    q('DELETE FROM {fo_reports} WHERE post_id = ?', [$p['id']]);
    bs_fo_sync_topic((int) $t['id']);
    bs_fo_sync_member((int) $p['member_id']);
}

function bs_fo_approve_post(array $p): void
{
    if ($p['status'] !== 'pending') {
        return;
    }
    db_update('fo_posts', ['status' => 'ok', 'created_at' => now()], 'id = ?', [$p['id']]);
    bs_fo_sync_topic((int) $p['topic_id']);
    bs_fo_sync_member((int) $p['member_id']);
    $p = q_one('SELECT * FROM {fo_posts} WHERE id = ?', [$p['id']]);
    $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$p['topic_id']]);
    $author = bs_fo_member((int) $p['member_id']);
    if ($t && $author) {
        bs_fo_notify_subscribers($t, $p, $author);
    }
}

function bs_fo_subscribe(int $mid, int $tid, bool $on): void
{
    q('DELETE FROM {fo_subs} WHERE member_id = ? AND topic_id = ?', [$mid, $tid]);
    if ($on) {
        q('INSERT INTO {fo_subs} (member_id, topic_id, notified, created_at) VALUES (?, ?, 0, ?)', [$mid, $tid, now()]);
    }
}

function bs_fo_is_subscribed(int $mid, int $tid): bool
{
    return (bool) q_val('SELECT COUNT(*) FROM {fo_subs} WHERE member_id = ? AND topic_id = ?', [$mid, $tid]);
}

/** Mitglied anonymisieren (Konto löschen). Auf Wunsch auch alle Beiträge löschen. */
function bs_fo_delete_member(array $m, bool $withPosts): void
{
    if ($withPosts) {
        foreach (q_all('SELECT * FROM {fo_posts} WHERE member_id = ? ORDER BY id DESC', [$m['id']]) as $p) {
            $p = q_one('SELECT * FROM {fo_posts} WHERE id = ?', [$p['id']]);
            if ($p) {
                bs_fo_delete_post($p);
            }
        }
    }
    q('DELETE FROM {fo_subs} WHERE member_id = ?', [$m['id']]);
    q('DELETE FROM {fo_reads} WHERE member_id = ?', [$m['id']]);
    q('DELETE FROM {fo_reports} WHERE member_id = ?', [$m['id']]);
    if (!(int) q_val('SELECT COUNT(*) FROM {fo_posts} WHERE member_id = ?', [$m['id']]) && !(int) q_val('SELECT COUNT(*) FROM {fo_topics} WHERE member_id = ?', [$m['id']])) {
        $liked = array_column(q_all('SELECT post_id FROM {fo_likes} WHERE member_id = ?', [$m['id']]), 'post_id');
        q('DELETE FROM {fo_likes} WHERE member_id = ?', [$m['id']]);
        foreach ($liked as $pid) {
            q('UPDATE {fo_posts} SET likes = (SELECT COUNT(*) FROM {fo_likes} WHERE post_id = ?) WHERE id = ?', [$pid, $pid]);
        }
        q('DELETE FROM {fo_members} WHERE id = ?', [$m['id']]);
        return;
    }
    db_update('fo_members', ['name' => 'Gelöschtes Mitglied', 'email' => '', 'new_email' => '', 'pass' => '', 'status' => 'deleted', 'role' => 'member', 'about' => '', 'user_id' => 0,
        'remember_hash' => '', 'remember_until' => null, 'notify' => 0], 'id = ?', [$m['id']]);
}

/* ---------------------------------------------------------------------------
 * E-Mails
 * ------------------------------------------------------------------------- */
function bs_fo_admin_mail(): string
{
    return site_contact_email();
}

/** Hinweis an den Betreiber. $level: report (Meldungen/Freigaben) oder all (jeder neue Beitrag) */
function bs_fo_notify_admin(string $level, string $subject, string $body): void
{
    $set = bs_fo_opt('notify');
    if ($set === 'none' || ($level === 'all' && $set !== 'all')) {
        return;
    }
    $to = bs_fo_admin_mail();
    if ($to !== '') {
        send_mail($to, '[' . bs_fo_opt('title') . '] ' . $subject, $body . "\n\n-- \nDiese Hinweise stellst du in der Verwaltung unter „Forum“ → „Einstellungen“ ein.\n");
    }
}

function bs_fo_mail_footer(): string
{
    return "\nViele Grüße\n" . site_name() . "\n";
}

function bs_fo_approve_member(array $m): void
{
    db_update('fo_members', ['status' => 'active'], 'id = ?', [$m['id']]);
    if ($m['email'] !== '') {
        send_mail((string) $m['email'], 'Dein Konto im ' . bs_fo_opt('title') . ' ist freigeschaltet', 'Hallo ' . $m['name'] . ",\n\ngute Nachricht: Das Team hat dein Konto freigeschaltet. Ab sofort kannst du mitschreiben.\n\nHier meldest du dich an:\n"
            . bs_fo_abs('anmelden') . "\n" . bs_fo_mail_footer());
    }
}

function bs_fo_send_confirm(array $m): void
{
    $link = bs_fo_abs('bestaetigen', ['id' => (int) $m['id'], 't' => bs_fo_sig('confirm', (string) $m['id'], strtolower((string) $m['email']), (string) $m['created_at'])]);
    send_mail((string) $m['email'], 'Bitte bestätige deine Anmeldung im ' . bs_fo_opt('title'),
        'Hallo ' . $m['name'] . ",\n\nschön, dass du im " . bs_fo_opt('title') . ' von ' . site_name() . " mitmachen möchtest!\n\n"
        . "Bitte bestätige deine E-Mail-Adresse mit einem Klick auf diesen Link (gültig für 7 Tage):\n" . $link . "\n\n"
        . "Wenn du dich nicht angemeldet hast, ignoriere diese E-Mail einfach – dann passiert nichts.\n" . bs_fo_mail_footer());
}

function bs_fo_notify_subscribers(array $topic, array $post, array $author): void
{
    if ($post['status'] !== 'ok' || $topic['status'] !== 'ok') {
        return;
    }
    $rows = q_all("SELECT m.* FROM {fo_subs} s JOIN {fo_members} m ON m.id = s.member_id WHERE s.topic_id = ? AND s.notified = 0 AND s.member_id <> ? AND m.status = 'active' AND m.email <> '' LIMIT 60",
        [$topic['id'], $author['id']]);
    $excerpt = str_limit(bs_fo_plain((string) $post['body']), 400);
    foreach ($rows as $m) {
        q('UPDATE {fo_subs} SET notified = 1 WHERE member_id = ? AND topic_id = ?', [$m['id'], $topic['id']]);
        $unsub = bs_fo_abs('abo', ['m' => (int) $m['id'], 't' => (int) $topic['id'], 's' => bs_fo_sig('unsub', (string) $m['id'], (string) $topic['id'], strtolower((string) $m['email']))]);
        $body = 'Hallo ' . $m['name'] . ",\n\n" . bs_fo_name($author) . ' hat im Thema „' . $topic['title'] . "“ geantwortet:\n\n"
            . $excerpt . "\n\nZur Antwort:\n" . trusted_absolute_url(bs_fo_post_url((int) $post['id'])) . "\n\n"
            . "Weitere E-Mails zu diesem Thema bekommst du erst wieder, wenn du es dir angesehen hast.\n" . bs_fo_mail_footer()
            . "\n-- \nKeine E-Mails mehr zu diesem Thema: " . $unsub . "\n";
        send_mail((string) $m['email'], 'Neue Antwort: ' . $topic['title'], $body, ['headers' => ['List-Unsubscribe' => '<' . $unsub . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click', 'Auto-Submitted' => 'auto-generated']]);
    }
}

/* ---------------------------------------------------------------------------
 * Hausmeister: abgelaufene Anmeldungen und alte Einträge aufräumen (höchstens stündlich)
 * ------------------------------------------------------------------------- */
function bs_fo_cron(): void
{
    if ((int) setting('fo_cron', '0') > time() - 3600) {
        return;
    }
    set_setting('fo_cron', (string) time());
    q("DELETE FROM {fo_members} WHERE status = 'unconfirmed' AND user_id = 0 AND posts = 0 AND created_at < ?", [date('Y-m-d H:i:s', time() - 8 * 86400)]);
    q("DELETE FROM {fo_reports} WHERE status = 'done' AND created_at < ?", [date('Y-m-d H:i:s', time() - 180 * 86400)]);
    q('DELETE FROM {fo_reads} WHERE read_at < ?', [date('Y-m-d H:i:s', time() - 365 * 86400)]);
}

/** Offene Aufgaben für die Moderation */
function bs_fo_mod_counts(): array
{
    if (setting('forum_db', '') !== '1') {
        return ['posts' => 0, 'reports' => 0, 'members' => 0, 'total' => 0];
    }
    try {
        $c = [
            'posts' => (int) q_val("SELECT COUNT(*) FROM {fo_posts} WHERE status = 'pending'"),
            'reports' => (int) q_val("SELECT COUNT(*) FROM {fo_reports} WHERE status = 'open'"),
            'members' => (int) q_val("SELECT COUNT(*) FROM {fo_members} WHERE status = 'pending'"),
        ];
    } catch (Throwable $e) {
        return ['posts' => 0, 'reports' => 0, 'members' => 0, 'total' => 0];
    }
    $c['total'] = $c['posts'] + $c['reports'] + $c['members'];
    return $c;
}

/* ---------------------------------------------------------------------------
 * Einbindung: Adressen, Stylesheet, Block, Verwaltung
 * ------------------------------------------------------------------------- */
add_filter('custom_route', function ($handled, $route) {
    if ($handled) {
        return $handled;
    }
    $route = (string) $route;
    $base = bs_fo_base();
    if ($route !== $base && strpos($route, $base . '/') !== 0) {
        return $handled;
    }
    require_once __DIR__ . '/inc/views.php';
    bs_fo_install();
    $GLOBALS['BS_NO_CACHE'] = true;
    $GLOBALS['BS_FO_ASSETS'] = true;
    header('Cache-Control: private, no-cache');
    bs_fo_cron();
    bs_fo_dispatch($route === $base ? '' : substr($route, strlen($base) + 1));
    return true;
});

add_action('head', function () {
    if (!empty($GLOBALS['BS_FO_ASSETS'])) {
        $dir = base_path() . '/plugins/' . basename(__DIR__);
        echo '<link rel="stylesheet" href="' . e($dir . '/forum.css?v=' . @filemtime(__DIR__ . '/forum.css')) . '">' . "\n";
    }
});

add_action('footer', function () {
    if (!empty($GLOBALS['BS_FO_ASSETS'])) {
        $dir = base_path() . '/plugins/' . basename(__DIR__);
        echo '<script src="' . e($dir . '/forum.js?v=' . @filemtime(__DIR__ . '/forum.js')) . '" defer></script>' . "\n";
    }
});

register_block('forum_latest', [
    'label' => 'Forum: Neueste Themen',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h11a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H9l-4 3v-3H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/><path d="M19 9h1a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-1v3l-4-3h-3"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Zeigt die Themen aus dem Forum, in denen zuletzt geschrieben wurde',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Neu im Forum', 'summary' => true],
        ['name' => 'count', 'type' => 'select', 'label' => 'Anzahl', 'default' => '5', 'half' => true, 'options' => ['3' => '3 Themen', '5' => '5 Themen', '8' => '8 Themen', '10' => '10 Themen']],
        ['name' => 'button', 'type' => 'checkbox', 'label' => 'Knopf „Zum Forum“ anzeigen', 'default' => true, 'half' => true],
    ],
    'render' => function (array $d) {
        bs_fo_install();
        $GLOBALS['BS_NO_CACHE'] = true; // sonst wären neue Themen erst nach Stunden zu sehen
        $GLOBALS['BS_FO_ASSETS'] = true;
        $title = trim((string) bd($d, 'title'));
        $h = $title !== '' ? '<h2 class="bsf-block-title">' . e($title) . '</h2>' : '';
        $btn = bd_bool($d, 'button', true) ? '<p class="btn-row" style="margin-top:1.2rem"><a class="btn btn-outline" href="' . e(bs_fo_url()) . '">Zum ' . e(bs_fo_opt('title')) . '</a></p>' : '';
        if (bs_fo_opt('guests') !== '1' && !bs_fo_me()) {
            return '<div class="bsf bsf-block">' . $h . '<p class="bsf-muted">Das ' . e(bs_fo_opt('title')) . ' ist nur für Mitglieder sichtbar.</p>' . $btn . '</div>';
        }
        $n = max(1, min(20, (int) bd($d, 'count', '5')));
        $rows = q_all("SELECT * FROM {fo_topics} WHERE status = 'ok' ORDER BY last_post_at DESC LIMIT " . $n);
        $mem = bs_fo_members(array_column($rows, 'last_member_id'));
        $h = '<div class="bsf bsf-block">' . $h;
        if (!$rows) {
            return $h . '<p class="bsf-muted">Noch keine Themen – schreib doch das erste!</p>' . $btn . '</div>';
        }
        $h .= '<ul class="bsf-latest">';
        foreach ($rows as $t) {
            $lm = $mem[(int) $t['last_member_id']] ?? null;
            $h .= '<li>' . bs_fo_avatar($lm, 's') . '<div><a class="bsf-latest-title" href="' . e(bs_fo_post_url((int) $t['last_post_id'])) . '">' . e($t['title']) . '</a>'
                . '<span class="bsf-muted">' . e(bs_fo_name($lm)) . ' · ' . bs_fo_ago((string) $t['last_post_at']) . ((int) $t['replies'] ? ' · ' . e(bs_fo_num((int) $t['replies'], 'Antwort', 'Antworten')) : '') . '</span></div></li>';
        }
        return $h . '</ul>' . $btn . '</div>';
    },
]);

add_admin_page('forum', 'Forum', function () {
    require_once __DIR__ . '/inc/admin.php';
    bs_fo_admin_page();
}, 'manage_settings');

add_filter('admin_nav', function (array $nav) {
    foreach ($nav as $i => $item) {
        if (($item['key'] ?? '') === 'plugin:forum') {
            $c = bs_fo_mod_counts();
            $nav[$i]['badge'] = $c['total'];
            if ($c['total']) {
                $nav[$i]['badge_title'] = $c['total'] === 1 ? '1 Aufgabe für die Moderation' : $c['total'] . ' Aufgaben für die Moderation';
            }
        }
    }
    return $nav;
});
