<?php
/**
 * Forum – alle Seiten, die Besucher und Mitglieder sehen
 */
defined('CMS') or exit;

const BS_FO_PER_PAGE = 15;   // Beiträge pro Seite
const BS_FO_TOPICS = 25;     // Themen pro Seite

function bs_fo_dispatch(string $p): void
{
    $parts = array_values(array_filter(explode('/', $p), 'strlen'));
    $a = $parts[0] ?? '';
    $b = $parts[1] ?? '';
    if (count($parts) > 2) {
        bs_fo_not_found();
        return;
    }
    $pages = [
        '' => 'bs_fo_page_index', 'neueste' => 'bs_fo_page_latest', 'neues-thema' => 'bs_fo_page_new_topic', 'bearbeiten' => 'bs_fo_page_edit',
        'aktion' => 'bs_fo_page_action', 'anmelden' => 'bs_fo_page_login', 'abmelden' => 'bs_fo_page_logout', 'registrieren' => 'bs_fo_page_register',
        'bestaetigen' => 'bs_fo_page_confirm', 'passwort' => 'bs_fo_page_forgot', 'passwort-neu' => 'bs_fo_page_reset', 'email-bestaetigen' => 'bs_fo_page_email_confirm',
        'mitglieder' => 'bs_fo_page_members', 'konto' => 'bs_fo_page_account', 'suche' => 'bs_fo_page_search', 'moderation' => 'bs_fo_page_mod', 'abo' => 'bs_fo_page_unsub',
    ];
    if ($b === '' && isset($pages[$a])) {
        $pages[$a]();
        return;
    }
    if ($b !== '' && $a === 'bereich') {
        bs_fo_page_category($b);
    } elseif ($b !== '' && $a === 'thema') {
        bs_fo_page_topic($b);
    } elseif ($b !== '' && $a === 'beitrag') {
        bs_fo_goto_post((int) $b);
    } elseif ($b !== '' && $a === 'mitglied') {
        bs_fo_page_member((int) $b);
    } else {
        bs_fo_not_found();
    }
}

/* ---------------------------------------------------------------------------
 * Bausteine für alle Seiten
 * ------------------------------------------------------------------------- */
function bs_fo_render(string $title, string $body, array $crumbs = [], array $opt = []): void
{
    $fake = ['id' => 0, 'type' => 'page', 'title' => $title, 'slug' => bs_fo_base(), 'content' => '[]', 'excerpt' => '', 'meta_description' => '', 'featured_image' => '',
        'template' => 'full', 'status' => 'published', 'parent_id' => null, 'author_id' => 0, 'created_at' => now(), 'updated_at' => now(), 'published_at' => now()];
    $forum = bs_fo_opt('title');
    set_page([
        'title' => $title === $forum ? $forum : $title . ' – ' . $forum,
        'description' => (string) ($opt['description'] ?? ''),
        'post' => $fake,
        'noindex' => !empty($opt['noindex']) || bs_fo_opt('guests') !== '1',
        'body_class' => ['page', 'template-full', 'forum-page'],
    ]);
    $h = '<header class="page-header bsf-header"><div class="blk-inner w-wide">' . bs_fo_topbar((string) ($opt['nav'] ?? '-'));
    if ($crumbs) {
        $h .= '<nav class="breadcrumbs" aria-label="Brotkrumen"><a href="' . e(bs_fo_url()) . '">' . e($forum) . '</a>';
        foreach ($crumbs as [$label, $href]) {
            $h .= '<span aria-hidden="true">›</span>' . ($href !== '' ? '<a href="' . e($href) . '">' . e($label) . '</a>' : '<span>' . e($label) . '</span>');
        }
        $h .= '</nav>';
    }
    $h .= '<div class="bsf-titlebar"><div class="bsf-titletext"><h1>' . e($title) . '</h1>' . ($opt['sub'] ?? '') . '</div>'
        . (!empty($opt['actions']) ? '<div class="bsf-titleactions">' . $opt['actions'] . '</div>' : '') . '</div></div></header>';
    $h .= '<section class="blk bsf-section"><div class="blk-inner w-wide"><div class="bsf">' . bs_fo_flashes() . $body . '</div></div></section>';
    render_page('page', ['post' => $fake, 'blocks_html' => $h, 'is_preview' => false, 'breadcrumbs' => []], (int) ($opt['status'] ?? 200));
}

function bs_fo_topbar(string $active): string
{
    $me = bs_fo_me();
    $links = ['' => 'Übersicht', 'neueste' => 'Neueste Beiträge'];
    if ($me) {
        $links['mitglieder'] = 'Mitglieder';
    }
    $h = '<div class="bsf-top"><nav class="bsf-nav" aria-label="' . e(bs_fo_opt('title')) . '">';
    foreach ($links as $k => $l) {
        $h .= '<a href="' . e(bs_fo_url($k)) . '"' . ($active === $k ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
    }
    if (bs_fo_is_mod($me)) {
        $c = bs_fo_mod_counts();
        $h .= '<a href="' . e(bs_fo_url('moderation')) . '"' . ($active === 'moderation' ? ' aria-current="page"' : '') . '>Moderation'
            . ($c['total'] ? ' <span class="bsf-pill" title="Offene Aufgaben">' . $c['total'] . '</span>' : '') . '</a>';
    }
    [$action, $hidden] = bs_fo_get_form('suche');
    $h .= '</nav><div class="bsf-user"><form class="bsf-search" method="get" action="' . e($action) . '" role="search">' . $hidden
        . '<label class="bsf-sr" for="bsf-q">Im Forum suchen</label><input type="search" id="bsf-q" name="q" placeholder="Suchen …" value="' . e($active === 'suche' ? (string) ($_GET['q'] ?? '') : '') . '" maxlength="100">'
        . '<button type="submit" aria-label="Suchen">' . bs_fo_icon('search') . '</button></form>';
    if ($me) {
        $h .= '<a class="bsf-me" href="' . e(bs_fo_member_url($me)) . '" title="Mein Profil">' . bs_fo_avatar($me, 's') . '<span>' . e($me['name']) . '</span></a>'
            . '<a href="' . e(bs_fo_url('konto')) . '"' . ($active === 'konto' ? ' aria-current="page"' : '') . '>Konto</a>';
        if (!(int) $me['user_id']) {
            $h .= '<form method="post" action="' . e(bs_fo_url('abmelden')) . '">' . csrf_field() . '<button type="submit" class="bsf-linkbtn">Abmelden</button></form>';
        }
    } else {
        $here = is_post() ? '' : (string) ($_SERVER['REQUEST_URI'] ?? '');
        $h .= '<a href="' . e(bs_fo_login_url(in_array($active, ['anmelden', 'registrieren'], true) ? '' : $here)) . '"' . ($active === 'anmelden' ? ' aria-current="page"' : '') . '>Anmelden</a>';
        if (bs_fo_opt('register') !== 'closed') {
            $h .= '<a class="btn btn-primary bsf-btn-sm" href="' . e(bs_fo_url('registrieren')) . '">Registrieren</a>';
        }
    }
    return $h . '</div></div>';
}

/** Ziel für GET-Formulare (funktioniert auch ohne „schöne Adressen“) */
function bs_fo_get_form(string $path): array
{
    if (setting('pretty_urls', '1') === '1') {
        return [bs_fo_url($path), ''];
    }
    return [base_path() . '/index.php', '<input type="hidden" name="r" value="' . e(bs_fo_base() . '/' . $path) . '">'];
}

function bs_fo_icon(string $n): string
{
    $p = [
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'pin' => '<path d="M12 17v5"/><path d="M9 4h6l-1 6 3 3v2H7v-2l3-3z"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'like' => '<path d="M7 10v11H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1z"/><path d="M7 10l4-7a2.5 2.5 0 0 1 2.9 3L13 10h6a2 2 0 0 1 2 2.3l-1.2 7A2 2 0 0 1 17.8 21H7"/>',
        'quote' => '<path d="M10 7H5v6h4c0 2.2-1.3 3.5-3 4"/><path d="M20 7h-5v6h4c0 2.2-1.3 3.5-3 4"/>',
        'flag' => '<path d="M5 21V4"/><path d="M5 4h11l-2 4 2 4H5"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
        'trash' => '<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>',
        'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21h4"/>',
        'check' => '<path d="m5 12 5 5 9-10"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
    ];
    return '<svg class="bsf-i" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}

function bs_fo_flash(string $msg, string $type = 'ok'): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['fo_flash'][] = [$type, $msg];
    }
}

function bs_fo_flashes(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['fo_flash'])) {
        return '';
    }
    $out = '';
    foreach ((array) $_SESSION['fo_flash'] as $f) {
        $out .= bs_fo_msg((string) $f[1], (string) $f[0]);
    }
    unset($_SESSION['fo_flash']);
    return $out;
}

function bs_fo_msg(string $text, string $type = 'info', bool $html = false): string
{
    return '<div class="bsf-msg ' . e($type) . '" role="' . ($type === 'err' ? 'alert' : 'status') . '">' . ($html ? $text : e($text)) . '</div>';
}

function bs_fo_errors(array $errors): string
{
    if (!$errors) {
        return '';
    }
    if (count($errors) === 1) {
        return bs_fo_msg((string) $errors[0], 'err', true);
    }
    return bs_fo_msg('<ul>' . implode('', array_map(function ($x) {
        return '<li>' . $x . '</li>';
    }, $errors)) . '</ul>', 'err', true);
}

function bs_fo_not_found(string $msg = 'Diese Seite gibt es im Forum nicht (mehr).'): void
{
    bs_fo_render('Nicht gefunden', bs_fo_msg($msg) . '<p class="btn-row"><a class="btn btn-outline" href="' . e(bs_fo_url()) . '">Zur Übersicht</a></p>', [['Nicht gefunden', '']], ['noindex' => true, 'status' => 404]);
}

function bs_fo_guard_read(): bool
{
    if (bs_fo_can_read()) {
        return true;
    }
    $here = (string) ($_SERVER['REQUEST_URI'] ?? '');
    bs_fo_render(bs_fo_opt('title'), '<div class="bsf-box bsf-pad bsf-center"><p>Dieses Forum ist nur für Mitglieder sichtbar.</p><p class="btn-row bsf-center-row"><a class="btn btn-primary" href="' . e(bs_fo_login_url($here)) . '">Anmelden</a>'
        . (bs_fo_opt('register') !== 'closed' ? '<a class="btn btn-outline" href="' . e(bs_fo_url('registrieren')) . '">Registrieren</a>' : '') . '</p></div>', [], ['noindex' => true, 'nav' => '']);
    return false;
}

function bs_fo_login_url(string $back = ''): string
{
    $back = bs_fo_safe_back($back);
    return bs_fo_url('anmelden', $back !== '' ? ['zurueck' => $back] : []);
}

/** Nur Adressen auf dieser Website als Rücksprung zulassen */
function bs_fo_safe_back(string $b): string
{
    $b = trim($b);
    if ($b === '' || !preg_match('~^/(?![/\\\\])~', $b) || preg_match('~[\r\n\0\\\\]~', $b)) {
        return '';
    }
    return $b;
}

function bs_fo_require_me(): array
{
    $me = bs_fo_me();
    if (!$me) {
        redirect(bs_fo_login_url(is_post() ? '' : (string) ($_SERVER['REQUEST_URI'] ?? '')));
    }
    return $me;
}

function bs_fo_text_input(string $k, int $max): string
{
    $s = str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], (string) ($_POST[$k] ?? ''));
    return mb_safe_substr(rtrim($s), $max);
}

function bs_fo_line_input(string $k, int $max): string
{
    return mb_safe_substr(trim((string) preg_replace('/\s+/u', ' ', str_replace("\0", '', (string) ($_POST[$k] ?? '')))), $max);
}

/** Honeypot und Mindest-Ausfüllzeit für Formulare von Gästen. true = sieht nach Mensch aus */
function bs_fo_human(): bool
{
    $age = form_token_age((string) ($_POST['bs_ts'] ?? ''));
    return trim((string) ($_POST['website'] ?? '')) === '' && $age >= 2;
}

function bs_fo_guest_fields(): string
{
    return '<input type="hidden" name="bs_ts" value="' . e(form_token()) . '"><div class="cf-hp" aria-hidden="true"><label for="bsf-web">Bitte leer lassen</label><input type="text" id="bsf-web" name="website" value="" tabindex="-1" autocomplete="off"></div>';
}

function bs_fo_pager(int $page, int $pages, callable $u): string
{
    if ($pages <= 1) {
        return '';
    }
    $h = '<nav class="bsf-pager" aria-label="Seiten">';
    if ($page > 1) {
        $h .= '<a href="' . e($u($page - 1)) . '" rel="prev" aria-label="Vorherige Seite">‹</a>';
    }
    $show = array_unique(array_filter([1, 2, $page - 1, $page, $page + 1, $pages - 1, $pages], function ($n) use ($pages) {
        return $n >= 1 && $n <= $pages;
    }));
    sort($show);
    $prev = 0;
    foreach ($show as $n) {
        if ($n - $prev > 1) {
            $h .= '<span class="gap">…</span>';
        }
        $h .= $n === $page ? '<span aria-current="page">' . $n . '</span>' : '<a href="' . e($u($n)) . '" aria-label="Seite ' . $n . '">' . $n . '</a>';
        $prev = $n;
    }
    if ($page < $pages) {
        $h .= '<a href="' . e($u($page + 1)) . '" rel="next" aria-label="Nächste Seite">›</a>';
    }
    return $h . '</nav>';
}

function bs_fo_page_no(int $pages): int
{
    return max(1, min($pages, (int) ($_GET['seite'] ?? 1)));
}

/** Eingabefeld mit kleiner Werkzeugleiste für die Formatierung */
function bs_fo_editor(string $name, string $value, string $label, int $rows = 8): string
{
    $id = 'bsf-' . $name;
    $tools = [['bold', 'Fett', '<b>B</b>'], ['italic', 'Kursiv', '<i>I</i>'], ['quote', 'Zitat', bs_fo_icon('quote')], ['list', 'Liste', '<span aria-hidden="true">•≡</span>'],
        ['link', 'Link', '<span aria-hidden="true">🔗</span>'], ['code', 'Code', '<span aria-hidden="true">&lt;/&gt;</span>']];
    $h = '<div class="bsf-field"><label for="' . $id . '">' . e($label) . '</label><div class="bsf-editor"><div class="bsf-tools" role="toolbar" aria-label="Formatierung" aria-controls="' . $id . '" hidden>';
    foreach ($tools as [$k, $l, $ic]) {
        $h .= '<button type="button" data-fmt="' . $k . '" title="' . e($l) . '" aria-label="' . e($l) . '">' . $ic . '</button>';
    }
    return $h . '</div><textarea id="' . $id . '" name="' . e($name) . '" rows="' . $rows . '" maxlength="20000" required>' . e($value) . '</textarea></div>'
        . '<p class="bsf-hint">**fett**, *kursiv*, &gt; Zitat, - Liste, `Code` · Links werden automatisch erkannt.</p></div>';
}

/* Sichtbarkeit ------------------------------------------------------------------- */
function bs_fo_topic_vis(?array $me, string $a = 't'): array
{
    if (bs_fo_is_mod($me)) {
        return ["$a.status IN ('ok', 'pending')", []];
    }
    if ($me) {
        return ["($a.status = 'ok' OR ($a.status = 'pending' AND $a.member_id = ?))", [(int) $me['id']]];
    }
    return ["$a.status = 'ok'", []];
}

function bs_fo_post_vis(?array $me, string $a = 'p'): array
{
    if (bs_fo_is_mod($me)) {
        return ["$a.status IN ('ok', 'pending', 'deleted')", []];
    }
    if ($me) {
        return ["($a.status IN ('ok', 'deleted') OR ($a.status = 'pending' AND $a.member_id = ?))", [(int) $me['id']]];
    }
    return ["$a.status IN ('ok', 'deleted')", []];
}

function bs_fo_topic_visible(array $t, ?array $me): bool
{
    return $t['status'] === 'ok' || ($t['status'] === 'pending' && (bs_fo_is_mod($me) || ($me && (int) $me['id'] === (int) $t['member_id'])));
}

function bs_fo_can_edit(array $p, ?array $me, array $t): bool
{
    if (!$me || $p['status'] === 'deleted') {
        return false;
    }
    if (bs_fo_is_mod($me)) {
        return true;
    }
    if ((int) $me['id'] !== (int) $p['member_id'] || (int) $t['closed']) {
        return false;
    }
    $min = (int) bs_fo_opt('edit');
    return $min <= 0 || strtotime((string) $p['created_at']) > time() - $min * 60;
}

/* Gelesen / ungelesen -------------------------------------------------------- */
function bs_fo_seen_from(array $me): string
{
    return (string) ($me['read_before'] ?: $me['created_at']);
}

function bs_fo_unread_map(?array $me, array $topics): array
{
    if (!$me || !$topics) {
        return [];
    }
    $ids = implode(',', array_map('intval', array_column($topics, 'id')));
    $reads = [];
    foreach (q_all('SELECT topic_id, read_at FROM {fo_reads} WHERE member_id = ? AND topic_id IN (' . $ids . ')', [$me['id']]) as $r) {
        $reads[(int) $r['topic_id']] = (string) $r['read_at'];
    }
    $out = [];
    foreach ($topics as $t) {
        $seen = max(bs_fo_seen_from($me), $reads[(int) $t['id']] ?? '');
        if ((string) $t['last_post_at'] > $seen && (int) $t['last_member_id'] !== (int) $me['id']) {
            $out[(int) $t['id']] = true;
        }
    }
    return $out;
}

function bs_fo_cat_unread(?array $me): array
{
    if (!$me) {
        return [];
    }
    $out = [];
    foreach (q_all("SELECT t.category_id, COUNT(*) AS n FROM {fo_topics} t LEFT JOIN {fo_reads} r ON r.topic_id = t.id AND r.member_id = ?
        WHERE t.status = 'ok' AND t.last_post_at > ? AND t.last_member_id <> ? AND (r.read_at IS NULL OR r.read_at < t.last_post_at) GROUP BY t.category_id",
        [$me['id'], bs_fo_seen_from($me), $me['id']]) as $r) {
        $out[(int) $r['category_id']] = (int) $r['n'];
    }
    return $out;
}

function bs_fo_mark_read(array $me, int $tid, string $at): void
{
    $cur = q_val('SELECT read_at FROM {fo_reads} WHERE member_id = ? AND topic_id = ?', [$me['id'], $tid]);
    if ($cur && (string) $cur >= $at) {
        return;
    }
    q('DELETE FROM {fo_reads} WHERE member_id = ? AND topic_id = ?', [$me['id'], $tid]);
    q('INSERT INTO {fo_reads} (member_id, topic_id, read_at) VALUES (?, ?, ?)', [$me['id'], $tid, $at]);
}

/* ---------------------------------------------------------------------------
 * Übersicht
 * ------------------------------------------------------------------------- */
function bs_fo_page_index(): void
{
    if (!bs_fo_guard_read()) {
        return;
    }
    $me = bs_fo_me();
    $cats = q_all('SELECT * FROM {fo_categories} ORDER BY sort, id');
    $lastIds = array_filter(array_map('intval', array_column($cats, 'last_post_id')));
    $last = [];
    if ($lastIds) {
        foreach (q_all('SELECT p.id, p.member_id, p.created_at, t.title FROM {fo_posts} p JOIN {fo_topics} t ON t.id = p.topic_id WHERE p.id IN (' . implode(',', $lastIds) . ')') as $p) {
            $last[(int) $p['id']] = $p;
        }
    }
    $mem = bs_fo_members(array_column($last, 'member_id'));
    $unread = bs_fo_cat_unread($me);

    $h = '';
    if (!$cats) {
        $h .= '<div class="bsf-box bsf-empty"><p>Hier gibt es noch keine Bereiche.</p></div>';
    } else {
        $h .= '<div class="bsf-box bsf-list">';
        foreach ($cats as $c) {
            $lp = $last[(int) $c['last_post_id']] ?? null;
            $u = !empty($unread[(int) $c['id']]);
            $h .= '<div class="bsf-row bsf-cat' . ($u ? ' is-unread' : '') . '">'
                . '<span class="bsf-mark">' . ($u ? '<span class="bsf-sr">Neue Beiträge</span>' : '') . '</span>'
                . '<div class="bsf-main"><h2 class="bsf-name"><a href="' . e(bs_fo_cat_url($c)) . '">' . e($c['name']) . '</a>'
                . ((int) $c['locked'] ? ' <span class="bsf-flag" title="Hier starten nur Moderatoren neue Themen">' . bs_fo_icon('lock') . '</span>' : '') . '</h2>'
                . (trim((string) $c['description']) !== '' ? '<p class="bsf-desc">' . e($c['description']) . '</p>' : '') . '</div>'
                . '<div class="bsf-count"><span><strong>' . number_format((int) $c['topics'], 0, ',', '.') . '</strong> ' . ((int) $c['topics'] === 1 ? 'Thema' : 'Themen') . '</span>'
                . '<span><strong>' . number_format((int) $c['posts'], 0, ',', '.') . '</strong> ' . ((int) $c['posts'] === 1 ? 'Beitrag' : 'Beiträge') . '</span></div>'
                . '<div class="bsf-last">';
            if ($lp) {
                $lm = $mem[(int) $lp['member_id']] ?? null;
                $h .= bs_fo_avatar($lm, 's') . '<div class="bsf-last-text"><a href="' . e(bs_fo_post_url((int) $lp['id'])) . '">' . e($lp['title']) . '</a><span>' . e(bs_fo_name($lm)) . ' · ' . bs_fo_ago((string) $lp['created_at']) . '</span></div>';
            } else {
                $h .= '<span class="bsf-muted">Noch keine Beiträge</span>';
            }
            $h .= '</div></div>';
        }
        $h .= '</div>';
    }

    $s = q_one("SELECT (SELECT COUNT(*) FROM {fo_members} WHERE status = 'active') AS members, (SELECT COUNT(*) FROM {fo_topics} WHERE status = 'ok') AS topics, (SELECT COUNT(*) FROM {fo_posts} WHERE status = 'ok') AS posts");
    $newest = q_one("SELECT * FROM {fo_members} WHERE status = 'active' AND user_id = 0 ORDER BY id DESC LIMIT 1");
    $h .= '<div class="bsf-foot"><p class="bsf-stats"><span>' . e(bs_fo_num((int) $s['members'], 'Mitglied', 'Mitglieder')) . '</span><span>' . e(bs_fo_num((int) $s['topics'], 'Thema', 'Themen')) . '</span><span>' . e(bs_fo_num((int) $s['posts'], 'Beitrag', 'Beiträge')) . '</span>'
        . ($newest ? '<span>Neu dabei: ' . bs_fo_member_link($newest) . '</span>' : '') . '</p>';
    if ($me && $unread) {
        $h .= bs_fo_action_form('readall', [], 'Alles als gelesen markieren', 'bsf-linkbtn', bs_fo_url());
    }
    $h .= '</div>';

    $intro = trim(bs_fo_opt('intro'));
    $actions = $me ? '<a class="btn btn-primary" href="' . e(bs_fo_url('neues-thema')) . '">' . bs_fo_icon('plus') . ' Neues Thema</a>' : '';
    bs_fo_render(bs_fo_opt('title'), $h, [], ['nav' => '', 'sub' => $intro !== '' ? '<p class="bsf-sub">' . nl2br(e($intro)) . '</p>' : '', 'actions' => $actions, 'description' => $intro]);
}

/** Kleines Formular für eine Aktion (Knopf) */
function bs_fo_action_form(string $action, array $fields, string $label, string $class, string $back, string $confirm = ''): string
{
    $h = '<form method="post" action="' . e(bs_fo_url('aktion')) . '" class="bsf-inline"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="fo_action" value="' . e($action) . '"><input type="hidden" name="back" value="' . e($back) . '">';
    foreach ($fields as $k => $v) {
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    }
    return $h . '<button type="submit" class="' . e($class) . '">' . $label . '</button></form>';
}

/* ---------------------------------------------------------------------------
 * Themenlisten
 * ------------------------------------------------------------------------- */
function bs_fo_topic_rows(array $rows, ?array $me, bool $showCat = false): string
{
    $mem = bs_fo_members(array_merge(array_column($rows, 'member_id'), array_column($rows, 'last_member_id')));
    $unread = bs_fo_unread_map($me, $rows);
    $cats = [];
    if ($showCat) {
        foreach (q_all('SELECT * FROM {fo_categories}') as $c) {
            $cats[(int) $c['id']] = $c;
        }
    }
    $h = '<div class="bsf-box bsf-list">';
    foreach ($rows as $t) {
        $starter = $mem[(int) $t['member_id']] ?? null;
        $last = $mem[(int) $t['last_member_id']] ?? null;
        $u = !empty($unread[(int) $t['id']]);
        $pages = (int) ceil(((int) $t['replies'] + 1) / BS_FO_PER_PAGE);
        $badges = ((int) $t['pinned'] ? '<span class="bsf-badge">' . bs_fo_icon('pin') . 'Angeheftet</span>' : '')
            . ((int) $t['closed'] ? '<span class="bsf-badge">' . bs_fo_icon('lock') . 'Geschlossen</span>' : '')
            . ($t['status'] === 'pending' ? '<span class="bsf-badge warn">Wartet auf Freigabe</span>' : '');
        $pl = '';
        if ($pages > 1) {
            $nums = $pages <= 4 ? range(1, $pages) : [1, 2, $pages - 1, $pages];
            $prev = 0;
            foreach ($nums as $n) {
                $pl .= ($n - $prev > 1 ? ' … ' : ' ') . '<a href="' . e(bs_fo_topic_url($t, $n > 1 ? ['seite' => $n] : [])) . '" aria-label="Seite ' . $n . '">' . $n . '</a>';
                $prev = $n;
            }
            $pl = ' · Seite' . $pl;
        }
        $c = $cats[(int) $t['category_id']] ?? null;
        $h .= '<div class="bsf-row bsf-topic' . ($u ? ' is-unread' : '') . '">'
            . '<span class="bsf-mark">' . ($u ? '<span class="bsf-sr">Neu:</span>' : '') . '</span>'
            . '<div class="bsf-main"><h3 class="bsf-name"><a href="' . e(bs_fo_topic_url($t)) . '">' . e($t['title']) . '</a>' . $badges . '</h3>'
            . '<p class="bsf-meta">' . ($showCat && $c ? '<a href="' . e(bs_fo_cat_url($c)) . '">' . e($c['name']) . '</a> · ' : '') . 'von ' . e(bs_fo_name($starter)) . ' · ' . bs_fo_ago((string) $t['created_at']) . $pl . '</p></div>'
            . '<div class="bsf-count"><span><strong>' . number_format((int) $t['replies'], 0, ',', '.') . '</strong> ' . ((int) $t['replies'] === 1 ? 'Antwort' : 'Antworten') . '</span>'
            . '<span><strong>' . number_format((int) $t['views'], 0, ',', '.') . '</strong> ' . ((int) $t['views'] === 1 ? 'Aufruf' : 'Aufrufe') . '</span></div>'
            . '<div class="bsf-last">' . bs_fo_avatar($last, 's') . '<div class="bsf-last-text"><a href="' . e(bs_fo_post_url((int) $t['last_post_id'])) . '" title="Zum neuesten Beitrag">' . e(bs_fo_name($last)) . '</a><span>' . bs_fo_ago((string) $t['last_post_at']) . '</span></div></div>'
            . '</div>';
    }
    return $h . '</div>';
}

function bs_fo_page_category(string $slug): void
{
    if (!bs_fo_guard_read()) {
        return;
    }
    $c = q_one('SELECT * FROM {fo_categories} WHERE slug = ?', [$slug]);
    if (!$c) {
        bs_fo_not_found('Diesen Bereich gibt es nicht (mehr).');
        return;
    }
    $me = bs_fo_me();
    $mod = bs_fo_is_mod($me);
    [$vis, $vp] = bs_fo_topic_vis($me);
    $total = (int) q_val("SELECT COUNT(*) FROM {fo_topics} t WHERE t.category_id = ? AND $vis", array_merge([$c['id']], $vp));
    $pages = max(1, (int) ceil($total / BS_FO_TOPICS));
    $page = bs_fo_page_no($pages);
    $rows = q_all("SELECT t.* FROM {fo_topics} t WHERE t.category_id = ? AND $vis ORDER BY t.pinned DESC, t.last_post_at DESC LIMIT " . BS_FO_TOPICS . ' OFFSET ' . (($page - 1) * BS_FO_TOPICS), array_merge([$c['id']], $vp));
    $canStart = $me && (!(int) $c['locked'] || $mod);
    $newUrl = bs_fo_url('neues-thema', ['bereich' => (int) $c['id']]);
    if ($canStart) {
        $actions = '<a class="btn btn-primary" href="' . e($newUrl) . '">' . bs_fo_icon('plus') . ' Neues Thema</a>';
    } elseif (!$me && !(int) $c['locked']) {
        $actions = '<a class="btn btn-outline" href="' . e(bs_fo_login_url($newUrl)) . '">Anmelden und mitschreiben</a>';
    } else {
        $actions = '';
    }
    if (!$rows) {
        $h = '<div class="bsf-box bsf-empty"><p>In diesem Bereich gibt es noch keine Themen.</p>' . ($canStart ? '<p><a class="btn btn-primary" href="' . e($newUrl) . '">Das erste Thema starten</a></p>' : '') . '</div>';
    } else {
        $u = function (int $n) use ($c) {
            return bs_fo_cat_url($c, $n > 1 ? ['seite' => $n] : []);
        };
        $h = bs_fo_topic_rows($rows, $me) . bs_fo_pager($page, $pages, $u);
    }
    $desc = trim((string) $c['description']);
    bs_fo_render((string) $c['name'], $h, [[(string) $c['name'], '']], ['sub' => $desc !== '' ? '<p class="bsf-sub">' . e($desc) . '</p>' : '', 'actions' => $actions, 'description' => $desc, 'noindex' => $page > 1]);
}

function bs_fo_page_latest(): void
{
    if (!bs_fo_guard_read()) {
        return;
    }
    $me = bs_fo_me();
    [$vis, $vp] = bs_fo_topic_vis($me);
    $rows = q_all("SELECT t.* FROM {fo_topics} t WHERE $vis ORDER BY t.last_post_at DESC LIMIT 50", $vp);
    $h = $rows ? bs_fo_topic_rows($rows, $me, true) : '<div class="bsf-box bsf-empty"><p>Noch keine Themen.</p></div>';
    $actions = $me && bs_fo_unread_map($me, $rows) ? bs_fo_action_form('readall', [], bs_fo_icon('check') . ' Alles als gelesen markieren', 'btn btn-outline bsf-btn-sm', bs_fo_url('neueste')) : '';
    bs_fo_render('Neueste Beiträge', $h, [['Neueste Beiträge', '']], ['nav' => 'neueste', 'actions' => $actions, 'noindex' => true,
        'sub' => '<p class="bsf-sub">Die Themen, in denen zuletzt geschrieben wurde.' . ($me ? ' Themen mit neuen Beiträgen seit deinem letzten Besuch sind markiert.' : '') . '</p>']);
}

/* ---------------------------------------------------------------------------
 * Thema mit Beiträgen
 * ------------------------------------------------------------------------- */
function bs_fo_page_topic(string $seg): void
{
    if (!bs_fo_guard_read()) {
        return;
    }
    if (!preg_match('/^(\d{1,10})(?:-(.*))?$/', $seg, $m)) {
        bs_fo_not_found();
        return;
    }
    $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [(int) $m[1]]);
    $me = bs_fo_me();
    $mod = bs_fo_is_mod($me);
    if (!$t || !bs_fo_topic_visible($t, $me)) {
        bs_fo_not_found('Dieses Thema gibt es nicht (mehr).');
        return;
    }
    if (!is_post() && ($m[2] ?? '') !== (string) $t['slug']) {
        $q = array_intersect_key($_GET, ['seite' => 1, 'zitat' => 1]);
        header('Location: ' . bs_fo_topic_url($t, $q), true, 301);
        exit;
    }
    $c = q_one('SELECT * FROM {fo_categories} WHERE id = ?', [$t['category_id']]) ?: ['id' => 0, 'name' => 'Bereich', 'slug' => ''];
    $errors = [];
    $draft = '';
    if (is_post() && ($_POST['fo_action'] ?? '') === 'reply') {
        [$errors, $draft] = bs_fo_handle_reply($t, $me);
    }

    [$pv, $pp] = bs_fo_post_vis($me);
    $total = (int) q_val("SELECT COUNT(*) FROM {fo_posts} p WHERE p.topic_id = ? AND $pv", array_merge([$t['id']], $pp));
    $pages = max(1, (int) ceil($total / BS_FO_PER_PAGE));
    $page = ($_GET['seite'] ?? '') === 'letzte' || $errors ? $pages : bs_fo_page_no($pages);
    $offset = ($page - 1) * BS_FO_PER_PAGE;
    $posts = q_all("SELECT p.* FROM {fo_posts} p WHERE p.topic_id = ? AND $pv ORDER BY p.id LIMIT " . BS_FO_PER_PAGE . ' OFFSET ' . $offset, array_merge([$t['id']], $pp));
    $mem = bs_fo_members(array_merge(array_column($posts, 'member_id'), array_column($posts, 'edited_by'), [$t['member_id']]));
    $liked = [];
    $reported = [];
    if ($me && $posts) {
        $in = implode(',', array_map('intval', array_column($posts, 'id')));
        $liked = array_flip(array_map('intval', array_column(q_all('SELECT post_id FROM {fo_likes} WHERE member_id = ? AND post_id IN (' . $in . ')', [$me['id']]), 'post_id')));
        $reported = array_flip(array_map('intval', array_column(q_all("SELECT post_id FROM {fo_reports} WHERE member_id = ? AND status = 'open' AND post_id IN (" . $in . ')', [$me['id']]), 'post_id')));
    }
    if (!is_post()) {
        q('UPDATE {fo_topics} SET views = views + 1 WHERE id = ?', [$t['id']]);
        $t['views'] = (int) $t['views'] + 1;
        if ($me && $posts) {
            bs_fo_mark_read($me, (int) $t['id'], (string) max(array_column($posts, 'created_at')));
            q('UPDATE {fo_subs} SET notified = 0 WHERE member_id = ? AND topic_id = ?', [$me['id'], $t['id']]);
        }
    }
    // Zitat aus einem Link „Zitieren“ (ohne JavaScript)
    if ($draft === '' && $me && isset($_GET['zitat'])) {
        $qp = q_one("SELECT * FROM {fo_posts} WHERE id = ? AND topic_id = ? AND status = 'ok'", [(int) $_GET['zitat'], $t['id']]);
        if ($qp) {
            $draft = bs_fo_quote_text($qp, bs_fo_member((int) $qp['member_id']));
        }
    }
    $here = function (int $n) use ($t) {
        return bs_fo_topic_url($t, $n > 1 ? ['seite' => $n] : []);
    };
    $h = bs_fo_pager($page, $pages, $here) . '<div class="bsf-posts">';
    foreach ($posts as $i => $p) {
        $h .= bs_fo_render_post($p, $mem, $offset + $i + 1, $t, $me, $mod, isset($liked[(int) $p['id']]), isset($reported[(int) $p['id']]), $here($page));
    }
    $h .= '</div>' . bs_fo_pager($page, $pages, $here);
    $h .= bs_fo_reply_area($t, $me, $mod, $errors, $draft);

    $starter = $mem[(int) $t['member_id']] ?? null;
    $sub = '<p class="bsf-sub">In <a href="' . e(bs_fo_cat_url($c)) . '">' . e($c['name']) . '</a> · gestartet von ' . bs_fo_member_link($starter) . ' · ' . bs_fo_ago((string) $t['created_at'])
        . ' · ' . e(bs_fo_num((int) $t['replies'], 'Antwort', 'Antworten')) . '</p>';
    $flags = ((int) $t['pinned'] ? '<span class="bsf-badge">' . bs_fo_icon('pin') . 'Angeheftet</span>' : '') . ((int) $t['closed'] ? '<span class="bsf-badge">' . bs_fo_icon('lock') . 'Geschlossen</span>' : '')
        . ($t['status'] === 'pending' ? '<span class="bsf-badge warn">Wartet auf Freigabe</span>' : '');
    if ($flags !== '') {
        $sub .= '<p class="bsf-flags">' . $flags . '</p>';
    }
    $actions = '';
    if ($me) {
        $subbed = bs_fo_is_subscribed((int) $me['id'], (int) $t['id']);
        $actions .= bs_fo_action_form($subbed ? 'unsubscribe' : 'subscribe', ['topic' => (int) $t['id']], bs_fo_icon('bell') . ($subbed ? ' E-Mails abbestellen' : ' Bei Antworten benachrichtigen'), 'btn btn-outline bsf-btn-sm', $here($page));
    }
    if ($mod) {
        $actions .= bs_fo_mod_tools($t, $here($page));
    }
    $first = $posts && (int) $posts[0]['id'] === (int) $t['first_post_id'] ? $posts[0] : q_one('SELECT body FROM {fo_posts} WHERE id = ?', [$t['first_post_id']]);
    bs_fo_render((string) $t['title'], $h, [[(string) $c['name'], bs_fo_cat_url($c)], [(string) $t['title'], '']], [
        'sub' => $sub, 'actions' => $actions, 'description' => $first ? str_limit(bs_fo_plain((string) $first['body']), 160) : '', 'noindex' => $page > 1 || $t['status'] !== 'ok',
    ]);
}

function bs_fo_quote_text(array $p, ?array $author): string
{
    $plain = trim((string) preg_replace('/^\s*>.*$/m', '', str_replace(["\r\n", "\r"], "\n", (string) $p['body'])));
    $plain = trim((string) preg_replace('/\n{3,}/', "\n\n", $plain));
    if (bs_fo_len($plain) > 1500) {
        $plain = mb_safe_substr($plain, 1500) . ' …';
    }
    return '> **' . bs_fo_name($author) . "** schrieb:\n> " . str_replace("\n", "\n> ", $plain) . "\n\n";
}

function bs_fo_render_post(array $p, array $mem, int $n, array $t, ?array $me, bool $mod, bool $liked, bool $reported, string $pageUrl): string
{
    $a = $mem[(int) $p['member_id']] ?? null;
    $id = (int) $p['id'];
    $own = $me && (int) $me['id'] === (int) $p['member_id'];
    $back = $pageUrl . '#b' . $id;
    $cls = 'bsf-post' . ($p['status'] === 'pending' ? ' is-pending' : '') . ($p['status'] === 'deleted' ? ' is-deleted' : '');
    $h = '<article class="' . $cls . '" id="b' . $id . '" aria-label="Beitrag ' . $n . ' von ' . e(bs_fo_name($a)) . '">'
        . '<aside class="bsf-author">' . bs_fo_avatar($a, 'l') . '<div class="bsf-author-text"><span class="bsf-author-name">' . bs_fo_member_link($a) . '</span>' . bs_fo_badge($a)
        . ($a && $a['status'] !== 'deleted' ? '<span class="bsf-author-meta">' . e(bs_fo_num((int) $a['posts'], 'Beitrag', 'Beiträge')) . '</span>' : '') . '</div></aside>'
        . '<div class="bsf-content"><header class="bsf-post-head"><a class="bsf-permalink" href="' . e(bs_fo_post_url($id)) . '">' . bs_fo_ago((string) $p['created_at']) . '</a>'
        . ($p['status'] === 'pending' ? '<span class="bsf-badge warn">Wartet auf Freigabe</span>' : '') . '<span class="bsf-num">#' . $n . '</span></header>';
    if ($p['status'] === 'deleted') {
        return $h . '<div class="bsf-body bsf-muted"><p><em>Dieser Beitrag wurde gelöscht.</em></p></div></div></article>';
    }
    $h .= '<div class="bsf-body">' . bs_fo_format((string) $p['body'], bs_fo_links_ok($a)) . '</div>';
    if ($p['edited_at']) {
        $ed = $mem[(int) $p['edited_by']] ?? null;
        $h .= '<p class="bsf-edited">Bearbeitet ' . bs_fo_ago((string) $p['edited_at']) . ($ed && (int) $ed['id'] !== (int) $p['member_id'] ? ' von ' . e(bs_fo_name($ed)) : '') . '</p>';
    }
    $f = '';
    $likes = (int) $p['likes'];
    if ($me && !$own && $p['status'] === 'ok') {
        $f .= '<form method="post" action="' . e(bs_fo_url('aktion')) . '" class="bsf-inline bsf-like">' . csrf_field() . '<input type="hidden" name="fo_action" value="like"><input type="hidden" name="post" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '">'
            . '<button type="submit" class="bsf-act" aria-pressed="' . ($liked ? 'true' : 'false') . '" title="Gefällt mir">' . bs_fo_icon('like') . '<span class="bsf-like-n">' . ($likes ?: '') . '</span><span class="bsf-sr">Gefällt mir</span></button></form>';
    } elseif ($likes) {
        $f .= '<span class="bsf-act is-static" title="' . e(bs_fo_num($likes, 'Person gefällt das', 'Personen gefällt das')) . '">' . bs_fo_icon('like') . '<span>' . $likes . '</span></span>';
    }
    $canReply = $me && $t['status'] === 'ok' && (!(int) $t['closed'] || $mod);
    if ($canReply && $p['status'] === 'ok') {
        $f .= '<a class="bsf-act bsf-quote" href="' . e(bs_fo_topic_url($t, ['seite' => 'letzte', 'zitat' => $id])) . '#antworten" data-author="' . e(bs_fo_name($a)) . '">' . bs_fo_icon('quote') . 'Zitieren</a>';
    }
    $right = '';
    if ($mod && $p['status'] === 'pending') {
        $right .= bs_fo_action_form('approve_post', ['post' => $id], bs_fo_icon('check') . 'Freigeben', 'bsf-act is-good', $back);
    }
    if (bs_fo_can_edit($p, $me, $t)) {
        $right .= '<a class="bsf-act" href="' . e(bs_fo_url('bearbeiten', ['beitrag' => $id])) . '">' . bs_fo_icon('edit') . 'Bearbeiten</a>';
        $isFirst = $id === (int) $t['first_post_id'];
        $right .= bs_fo_action_form('delete_post', ['post' => $id], bs_fo_icon('trash') . 'Löschen', 'bsf-act', $pageUrl,
            $isFirst && (int) $t['replies'] === 0 ? 'Diesen Beitrag und damit das ganze Thema löschen?' : 'Diesen Beitrag wirklich löschen?');
    }
    if ($me && !$own && $p['status'] === 'ok') {
        if ($reported) {
            $right .= '<span class="bsf-act is-static">' . bs_fo_icon('flag') . 'Gemeldet</span>';
        } else {
            $right .= '<details class="bsf-pop"><summary class="bsf-act">' . bs_fo_icon('flag') . 'Melden</summary><div class="bsf-pop-panel">'
                . '<form method="post" action="' . e(bs_fo_url('aktion')) . '" class="bsf-form-tight">' . csrf_field() . '<input type="hidden" name="fo_action" value="report"><input type="hidden" name="post" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '">'
                . '<label for="bsf-r' . $id . '">Was stimmt mit diesem Beitrag nicht?</label><textarea id="bsf-r' . $id . '" name="reason" rows="3" maxlength="500" required placeholder="z. B. Werbung, Beleidigung …"></textarea>'
                . '<button type="submit" class="btn btn-primary bsf-btn-sm">An das Team melden</button></form></div></details>';
        }
    }
    if ($right !== '') {
        $f .= '<span class="bsf-foot-right">' . $right . '</span>';
    }
    return $h . ($f !== '' ? '<footer class="bsf-post-foot">' . $f . '</footer>' : '') . '</div></article>';
}

function bs_fo_mod_tools(array $t, string $back): string
{
    $id = (int) $t['id'];
    $h = '<details class="bsf-pop bsf-modtools"><summary class="btn btn-outline bsf-btn-sm">Moderation</summary><div class="bsf-pop-panel">';
    $h .= bs_fo_action_form((int) $t['pinned'] ? 'unpin' : 'pin', ['topic' => $id], bs_fo_icon('pin') . ((int) $t['pinned'] ? 'Nicht mehr anheften' : 'Oben anheften'), 'bsf-menu-item', $back);
    $h .= bs_fo_action_form((int) $t['closed'] ? 'open' : 'close', ['topic' => $id], bs_fo_icon('lock') . ((int) $t['closed'] ? 'Wieder öffnen' : 'Schließen (keine Antworten mehr)'), 'bsf-menu-item', $back);
    $cats = q_all('SELECT id, name FROM {fo_categories} WHERE id <> ? ORDER BY sort, id', [$t['category_id']]);
    if ($cats) {
        $h .= '<form method="post" action="' . e(bs_fo_url('aktion')) . '" class="bsf-move">' . csrf_field() . '<input type="hidden" name="fo_action" value="move"><input type="hidden" name="topic" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '">'
            . '<label for="bsf-move">Verschieben nach</label><div class="bsf-move-row"><select id="bsf-move" name="category">';
        foreach ($cats as $c) {
            $h .= '<option value="' . (int) $c['id'] . '">' . e($c['name']) . '</option>';
        }
        $h .= '</select><button type="submit" class="btn btn-outline bsf-btn-sm">Verschieben</button></div></form>';
    }
    $h .= bs_fo_action_form('delete_topic', ['topic' => $id], bs_fo_icon('trash') . 'Ganzes Thema löschen', 'bsf-menu-item is-danger', $back, 'Das ganze Thema mit allen Antworten endgültig löschen?');
    return $h . '</div></details>';
}

function bs_fo_reply_area(array $t, ?array $me, bool $mod, array $errors, string $draft): string
{
    $h = '<section class="bsf-reply" id="antworten" aria-labelledby="bsf-reply-h"><h2 id="bsf-reply-h">Antworten</h2>';
    if (!$me) {
        return $h . '<div class="bsf-box bsf-pad bsf-cta"><p>Melde dich an, um mitzuschreiben.</p><p class="btn-row"><a class="btn btn-primary" href="' . e(bs_fo_login_url(bs_fo_topic_url($t, ['seite' => 'letzte']) . '#antworten')) . '">Anmelden</a>'
            . (bs_fo_opt('register') !== 'closed' ? '<a class="btn btn-outline" href="' . e(bs_fo_url('registrieren')) . '">Kostenlos registrieren</a>' : '') . '</p></div></section>';
    }
    if ((int) $t['closed'] && !$mod) {
        return $h . bs_fo_msg('Dieses Thema ist geschlossen. Neue Antworten sind nicht mehr möglich.') . '</section>';
    }
    if ($t['status'] !== 'ok' && !$mod) {
        return $h . bs_fo_msg('Sobald das Thema freigegeben ist, kann hier geantwortet werden.') . '</section>';
    }
    $sub = $errors ? !empty($_POST['subscribe']) : (bs_fo_is_subscribed((int) $me['id'], (int) $t['id']) || (int) $me['notify'] === 1);
    $h .= bs_fo_errors($errors);
    if ((int) $t['closed']) {
        $h .= bs_fo_msg('Das Thema ist geschlossen. Als Moderator kannst du trotzdem antworten.');
    }
    return $h . '<form method="post" action="' . e(bs_fo_topic_url($t)) . '#antworten" class="bsf-box bsf-pad bsf-form bsf-replyform">' . csrf_field() . '<input type="hidden" name="fo_action" value="reply">'
        . bs_fo_editor('body', $draft, 'Deine Antwort', 6)
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Antworten</button>'
        . '<label class="cf-check"><input type="checkbox" name="subscribe" value="1"' . ($sub ? ' checked' : '') . '><span>Bei neuen Antworten per E-Mail benachrichtigen</span></label></div></form></section>';
}

/** Zu viele Beiträge in kurzer Zeit? Gibt eine Meldung zurück oder null */
function bs_fo_flood(array $me, bool $topic = false): ?string
{
    if (bs_fo_is_mod($me)) {
        return null;
    }
    $n = (int) q_val('SELECT COUNT(*) FROM {fo_posts} WHERE member_id = ? AND created_at > ?', [$me['id'], date('Y-m-d H:i:s', time() - 600)]);
    if ($n >= ((int) $me['posts'] < 3 ? 3 : 10)) {
        return 'Du schreibst gerade sehr schnell hintereinander. Bitte warte ein paar Minuten und versuch es dann noch einmal.';
    }
    if ($topic && (int) $me['posts'] < 10 && (int) q_val('SELECT COUNT(*) FROM {fo_topics} WHERE member_id = ? AND created_at > ?', [$me['id'], date('Y-m-d H:i:s', time() - 3600)]) >= 3) {
        return 'Du hast in der letzten Stunde schon mehrere Themen gestartet. Bitte warte etwas, bevor du ein neues beginnst.';
    }
    return null;
}

function bs_fo_handle_reply(array $t, ?array $me): array
{
    if (!$me) {
        redirect(bs_fo_login_url(bs_fo_topic_url($t, ['seite' => 'letzte']) . '#antworten'));
    }
    $body = bs_fo_text_input('body', 20000);
    $mod = bs_fo_is_mod($me);
    $errors = [];
    if (!csrf_valid()) {
        $errors[] = 'Aus Sicherheitsgründen hat das Absenden nicht geklappt. Dein Text ist noch da – klicke bitte einfach noch einmal auf „Antworten“.';
    }
    if ((int) $t['closed'] && !$mod) {
        $errors[] = 'Dieses Thema ist geschlossen. Antworten sind nicht mehr möglich.';
    } elseif ($t['status'] !== 'ok' && !$mod) {
        $errors[] = 'Auf dieses Thema kann erst geantwortet werden, wenn es freigegeben ist.';
    }
    if (bs_fo_len(trim($body)) < 2) {
        $errors[] = 'Bitte schreib zuerst deine Antwort.';
    }
    if (!$errors && ($f = bs_fo_flood($me))) {
        $errors[] = $f;
    }
    if ($errors) {
        return [$errors, $body];
    }
    $dupe = q_val('SELECT id FROM {fo_posts} WHERE topic_id = ? AND member_id = ? AND body = ? AND created_at > ?', [$t['id'], $me['id'], $body, date('Y-m-d H:i:s', time() - 600)]);
    if ($dupe) {
        redirect(bs_fo_post_url((int) $dupe));
    }
    $p = bs_fo_new_post($t, $me, $body);
    bs_fo_subscribe((int) $me['id'], (int) $t['id'], !empty($_POST['subscribe']));
    $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$t['id']]);
    $link = trusted_absolute_url(bs_fo_post_url((int) $p['id']));
    if ($p['status'] === 'ok') {
        bs_fo_notify_subscribers($t, $p, $me);
        bs_fo_notify_admin('all', 'Neue Antwort: ' . $t['title'], $me['name'] . " hat geantwortet:\n\n" . str_limit(bs_fo_plain($body), 600) . "\n\n" . $link);
    } else {
        bs_fo_flash('Danke! Deine Antwort wird kurz vom Team geprüft und dann freigeschaltet.', 'info');
        bs_fo_notify_admin('report', 'Beitrag wartet auf Freigabe', $me['name'] . ' hat im Thema „' . $t['title'] . "“ geschrieben. Der Beitrag wartet auf deine Freigabe:\n\n"
            . str_limit(bs_fo_plain($body), 600) . "\n\nZur Moderation: " . bs_fo_abs('moderation'));
    }
    redirect(bs_fo_post_url((int) $p['id']));
    return [[], ''];
}

/** Zu einem Beitrag springen (richtige Seite des Themas) */
function bs_fo_goto_post(int $id): void
{
    if (!bs_fo_guard_read()) {
        return;
    }
    $me = bs_fo_me();
    $p = q_one('SELECT * FROM {fo_posts} WHERE id = ?', [$id]);
    $t = $p ? q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$p['topic_id']]) : null;
    if (!$p || !$t || !bs_fo_topic_visible($t, $me) || ($p['status'] === 'pending' && !bs_fo_is_mod($me) && (!$me || (int) $me['id'] !== (int) $p['member_id']))) {
        bs_fo_not_found('Diesen Beitrag gibt es nicht (mehr).');
        return;
    }
    [$pv, $pp] = bs_fo_post_vis($me);
    $pos = (int) q_val("SELECT COUNT(*) FROM {fo_posts} p WHERE p.topic_id = ? AND p.id <= ? AND $pv", array_merge([$t['id'], $id], $pp));
    $page = max(1, (int) ceil($pos / BS_FO_PER_PAGE));
    redirect(bs_fo_topic_url($t, $page > 1 ? ['seite' => $page] : []) . '#b' . $id);
}

/* ---------------------------------------------------------------------------
 * Neues Thema, Beitrag bearbeiten
 * ------------------------------------------------------------------------- */
function bs_fo_page_new_topic(): void
{
    $me = bs_fo_require_me();
    $mod = bs_fo_is_mod($me);
    $cats = array_values(array_filter(q_all('SELECT * FROM {fo_categories} ORDER BY sort, id'), function ($c) use ($mod) {
        return !(int) $c['locked'] || $mod;
    }));
    if (!$cats) {
        bs_fo_render('Neues Thema', bs_fo_msg('Gerade kannst du keine neuen Themen starten.'), [['Neues Thema', '']], ['noindex' => true]);
        return;
    }
    $cid = (int) ($_POST['category'] ?? $_GET['bereich'] ?? 0);
    $title = '';
    $body = '';
    $sub = (int) $me['notify'] === 1;
    $errors = [];
    if (is_post()) {
        $title = bs_fo_line_input('title', 120);
        $body = bs_fo_text_input('body', 20000);
        $sub = !empty($_POST['subscribe']);
        $cat = null;
        foreach ($cats as $c) {
            if ((int) $c['id'] === $cid) {
                $cat = $c;
            }
        }
        if (!csrf_valid()) {
            $errors[] = 'Aus Sicherheitsgründen hat das Absenden nicht geklappt. Dein Text ist noch da – klicke bitte einfach noch einmal auf „Thema erstellen“.';
        }
        if (!$cat) {
            $errors[] = 'Bitte wähle einen Bereich.';
        }
        if (bs_fo_len($title) < 3) {
            $errors[] = 'Bitte gib eine Überschrift mit mindestens 3 Zeichen ein.';
        }
        if (bs_fo_len(trim($body)) < 2) {
            $errors[] = 'Bitte schreib, worum es geht.';
        }
        if (!$errors && ($f = bs_fo_flood($me, true))) {
            $errors[] = $f;
        }
        if (!$errors) {
            $slug = slugify($title);
            if (strlen($slug) > 80) {
                $slug = rtrim(substr($slug, 0, 80), '-');
            }
            $tid = db_insert('fo_topics', ['category_id' => (int) $cat['id'], 'member_id' => (int) $me['id'], 'title' => $title, 'slug' => $slug, 'status' => 'ok', 'pinned' => 0, 'closed' => 0,
                'replies' => 0, 'views' => 0, 'last_member_id' => (int) $me['id'], 'last_post_at' => now(), 'created_at' => now()]);
            $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$tid]);
            $p = bs_fo_new_post($t, $me, $body);
            bs_fo_subscribe((int) $me['id'], $tid, $sub);
            $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$tid]);
            if ($p['status'] === 'ok') {
                bs_fo_notify_admin('all', 'Neues Thema: ' . $title, $me['name'] . ' hat in „' . $cat['name'] . "“ ein neues Thema gestartet:\n\n" . str_limit(bs_fo_plain($body), 600) . "\n\n" . trusted_absolute_url(bs_fo_topic_url($t)));
            } else {
                bs_fo_flash('Danke! Dein Thema wird kurz vom Team geprüft und dann für alle sichtbar.', 'info');
                bs_fo_notify_admin('report', 'Thema wartet auf Freigabe', $me['name'] . ' hat das Thema „' . $title . "“ gestartet. Es wartet auf deine Freigabe:\n\n" . str_limit(bs_fo_plain($body), 600) . "\n\nZur Moderation: " . bs_fo_abs('moderation'));
            }
            redirect(bs_fo_topic_url($t));
        }
    }
    $h = bs_fo_errors($errors) . '<form method="post" action="' . e(bs_fo_url('neues-thema')) . '" class="bsf-box bsf-pad bsf-form bsf-write">' . csrf_field()
        . '<div class="cf-field"><label for="bsf-cat">Bereich</label><select id="bsf-cat" name="category" required>' . (count($cats) > 1 && !$cid ? '<option value="">Bitte wählen …</option>' : '');
    foreach ($cats as $c) {
        $h .= '<option value="' . (int) $c['id'] . '"' . ((int) $c['id'] === $cid ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    $h .= '</select></div><div class="cf-field"><label for="bsf-title">Überschrift</label><input type="text" id="bsf-title" name="title" value="' . e($title) . '" maxlength="120" required placeholder="Worum geht es in einem Satz?"></div>'
        . bs_fo_editor('body', $body, 'Dein Beitrag', 10)
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Thema erstellen</button><a class="bsf-linkbtn" href="' . e(bs_fo_url()) . '">Abbrechen</a>'
        . '<label class="cf-check"><input type="checkbox" name="subscribe" value="1"' . ($sub ? ' checked' : '') . '><span>Bei Antworten per E-Mail benachrichtigen</span></label></div></form>';
    bs_fo_render('Neues Thema', $h, [['Neues Thema', '']], ['noindex' => true]);
}

function bs_fo_page_edit(): void
{
    $me = bs_fo_require_me();
    $p = q_one('SELECT * FROM {fo_posts} WHERE id = ?', [(int) ($_GET['beitrag'] ?? 0)]);
    $t = $p ? q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$p['topic_id']]) : null;
    if (!$p || !$t || !bs_fo_topic_visible($t, $me) || !bs_fo_can_edit($p, $me, $t)) {
        bs_fo_not_found('Diesen Beitrag kannst du nicht (mehr) bearbeiten.');
        return;
    }
    $isFirst = (int) $p['id'] === (int) $t['first_post_id'];
    $title = (string) $t['title'];
    $body = (string) $p['body'];
    $errors = [];
    if (is_post()) {
        $body = bs_fo_text_input('body', 20000);
        if ($isFirst) {
            $title = bs_fo_line_input('title', 120);
        }
        if (!csrf_valid()) {
            $errors[] = 'Aus Sicherheitsgründen hat das Speichern nicht geklappt. Dein Text ist noch da – klicke bitte einfach noch einmal auf „Speichern“.';
        }
        if ($isFirst && bs_fo_len($title) < 3) {
            $errors[] = 'Bitte gib eine Überschrift mit mindestens 3 Zeichen ein.';
        }
        if (bs_fo_len(trim($body)) < 2) {
            $errors[] = 'Der Beitrag darf nicht leer sein.';
        }
        if (!$errors) {
            if ($body !== (string) $p['body']) {
                db_update('fo_posts', ['body' => $body, 'edited_at' => now(), 'edited_by' => (int) $me['id']], 'id = ?', [$p['id']]);
            }
            if ($isFirst && $title !== (string) $t['title']) {
                $slug = slugify($title);
                db_update('fo_topics', ['title' => $title, 'slug' => strlen($slug) > 80 ? rtrim(substr($slug, 0, 80), '-') : $slug], 'id = ?', [$t['id']]);
            }
            bs_fo_flash('Gespeichert.');
            redirect(bs_fo_post_url((int) $p['id']));
        }
    }
    $h = bs_fo_errors($errors) . '<form method="post" action="' . e(bs_fo_url('bearbeiten', ['beitrag' => (int) $p['id']])) . '" class="bsf-box bsf-pad bsf-form bsf-write">' . csrf_field();
    if ($isFirst) {
        $h .= '<div class="cf-field"><label for="bsf-title">Überschrift</label><input type="text" id="bsf-title" name="title" value="' . e($title) . '" maxlength="120" required></div>';
    }
    $h .= bs_fo_editor('body', $body, 'Beitrag', 10)
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Speichern</button><a class="bsf-linkbtn" href="' . e(bs_fo_post_url((int) $p['id'])) . '">Abbrechen</a></div></form>';
    bs_fo_render('Beitrag bearbeiten', $h, [[(string) $t['title'], bs_fo_topic_url($t)], ['Bearbeiten', '']], ['noindex' => true]);
}

/* ---------------------------------------------------------------------------
 * Aktionen (Gefällt mir, Melden, Moderation …)
 * ------------------------------------------------------------------------- */
function bs_fo_page_action(): void
{
    if (!is_post()) {
        redirect(bs_fo_url());
    }
    $me = bs_fo_me();
    $act = (string) ($_POST['fo_action'] ?? '');
    $back = bs_fo_safe_back((string) ($_POST['back'] ?? '')) ?: bs_fo_url();
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    if (!$me) {
        if ($ajax) {
            json_response(['error' => 'login'], 401);
        }
        redirect(bs_fo_login_url($back));
    }
    if (!csrf_valid()) {
        if ($ajax) {
            json_response(['error' => 'csrf'], 400);
        }
        bs_fo_flash('Aus Sicherheitsgründen hat das nicht geklappt. Bitte versuch es noch einmal.', 'err');
        redirect($back);
    }
    $mod = bs_fo_is_mod($me);
    $post = !empty($_POST['post']) ? q_one('SELECT * FROM {fo_posts} WHERE id = ?', [(int) $_POST['post']]) : null;
    $topic = !empty($_POST['topic']) ? q_one('SELECT * FROM {fo_topics} WHERE id = ?', [(int) $_POST['topic']]) : ($post ? q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$post['topic_id']]) : null);
    if ($topic && !bs_fo_topic_visible($topic, $me)) {
        $topic = null;
        $post = null;
    }
    $member = !empty($_POST['member']) ? bs_fo_member((int) $_POST['member']) : null;

    switch ($act) {
        case 'like':
            if ($post && $post['status'] === 'ok' && (int) $post['member_id'] !== (int) $me['id']) {
                $has = (int) q_val('SELECT COUNT(*) FROM {fo_likes} WHERE post_id = ? AND member_id = ?', [$post['id'], $me['id']]);
                if ($has) {
                    q('DELETE FROM {fo_likes} WHERE post_id = ? AND member_id = ?', [$post['id'], $me['id']]);
                } else {
                    q('INSERT INTO {fo_likes} (post_id, member_id, created_at) VALUES (?, ?, ?)', [$post['id'], $me['id'], now()]);
                }
                $n = (int) q_val('SELECT COUNT(*) FROM {fo_likes} WHERE post_id = ?', [$post['id']]);
                db_update('fo_posts', ['likes' => $n], 'id = ?', [$post['id']]);
                if ($ajax) {
                    json_response(['liked' => !$has, 'count' => $n]);
                }
            }
            break;

        case 'report':
            $reason = mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST['reason'] ?? ''))), 500);
            if ($post && $post['status'] === 'ok' && (int) $post['member_id'] !== (int) $me['id']) {
                if (bs_fo_len($reason) < 3) {
                    bs_fo_flash('Bitte schreib kurz, was mit dem Beitrag nicht stimmt.', 'err');
                } elseif (rate_limit_exceeded('fo_report', 10, 60)) {
                    bs_fo_flash('Du hast gerade sehr viele Beiträge gemeldet. Bitte versuch es später noch einmal.', 'err');
                } else {
                    if (!(int) q_val("SELECT COUNT(*) FROM {fo_reports} WHERE post_id = ? AND member_id = ? AND status = 'open'", [$post['id'], $me['id']])) {
                        rate_limit_hit('fo_report');
                        db_insert('fo_reports', ['post_id' => (int) $post['id'], 'member_id' => (int) $me['id'], 'reason' => $reason, 'status' => 'open', 'created_at' => now()]);
                        $author = bs_fo_member((int) $post['member_id']);
                        bs_fo_notify_admin('report', 'Beitrag gemeldet', $me['name'] . ' hat einen Beitrag von ' . bs_fo_name($author) . ' im Thema „' . $topic['title'] . "“ gemeldet.\n\nGrund: " . $reason
                            . "\n\nBeitrag:\n" . str_limit(bs_fo_plain((string) $post['body']), 500) . "\n\nZum Beitrag: " . trusted_absolute_url(bs_fo_post_url((int) $post['id'])) . "\nZur Moderation: " . bs_fo_abs('moderation'));
                    }
                    bs_fo_flash('Danke! Das Team schaut sich den Beitrag an.');
                }
            }
            break;

        case 'delete_post':
            if ($post && $topic && ($mod || bs_fo_can_edit($post, $me, $topic))) {
                bs_fo_delete_post($post);
                bs_fo_flash('Der Beitrag wurde gelöscht.');
                if (!q_one('SELECT id FROM {fo_topics} WHERE id = ?', [$topic['id']])) {
                    $c = q_one('SELECT * FROM {fo_categories} WHERE id = ?', [$topic['category_id']]);
                    redirect($c ? bs_fo_cat_url($c) : bs_fo_url());
                }
            }
            break;

        case 'approve_post':
            if ($mod && $post) {
                bs_fo_approve_post($post);
                bs_fo_flash('Der Beitrag ist freigegeben.');
            }
            break;

        case 'subscribe':
        case 'unsubscribe':
            if ($topic) {
                bs_fo_subscribe((int) $me['id'], (int) $topic['id'], $act === 'subscribe');
                if ($me['email'] === '' && $act === 'subscribe') {
                    bs_fo_flash('Für Benachrichtigungen fehlt in deinem Konto eine E-Mail-Adresse.', 'err');
                } else {
                    bs_fo_flash($act === 'subscribe' ? 'Du bekommst eine E-Mail, wenn jemand in diesem Thema antwortet.' : 'Du bekommst keine E-Mails mehr zu diesem Thema.');
                }
            }
            break;

        case 'pin':
        case 'unpin':
        case 'close':
        case 'open':
            if ($mod && $topic) {
                $set = ['pin' => ['pinned', 1, 'Das Thema ist jetzt oben angeheftet.'], 'unpin' => ['pinned', 0, 'Das Thema ist nicht mehr angeheftet.'],
                    'close' => ['closed', 1, 'Das Thema ist geschlossen.'], 'open' => ['closed', 0, 'Das Thema ist wieder offen.']][$act];
                db_update('fo_topics', [$set[0] => $set[1]], 'id = ?', [$topic['id']]);
                bs_fo_flash($set[2]);
            }
            break;

        case 'move':
            $to = q_one('SELECT * FROM {fo_categories} WHERE id = ?', [(int) ($_POST['category'] ?? 0)]);
            if ($mod && $topic && $to) {
                db_update('fo_topics', ['category_id' => (int) $to['id']], 'id = ?', [$topic['id']]);
                bs_fo_sync_cat((int) $topic['category_id']);
                bs_fo_sync_cat((int) $to['id']);
                bs_fo_flash('Das Thema ist jetzt im Bereich „' . $to['name'] . '“.');
            }
            break;

        case 'delete_topic':
            if ($mod && $topic) {
                bs_fo_delete_topic($topic);
                bs_fo_flash('Das Thema wurde gelöscht.');
                $c = q_one('SELECT * FROM {fo_categories} WHERE id = ?', [$topic['category_id']]);
                redirect($c ? bs_fo_cat_url($c) : bs_fo_url());
            }
            break;

        case 'ban':
        case 'unban':
            if ($mod && $member && !bs_fo_is_team($member) && (int) $member['id'] !== (int) $me['id'] && in_array($member['status'], ['active', 'banned'], true)) {
                db_update('fo_members', ['status' => $act === 'ban' ? 'banned' : 'active', 'remember_hash' => '', 'remember_until' => null], 'id = ?', [$member['id']]);
                bs_fo_flash($act === 'ban' ? $member['name'] . ' ist gesperrt und kann nichts mehr schreiben.' : $member['name'] . ' ist wieder freigeschaltet.');
            }
            break;

        case 'approve_member':
        case 'reject_member':
            if ($mod && $member && $member['status'] === 'pending') {
                if ($act === 'approve_member') {
                    bs_fo_approve_member($member);
                    bs_fo_flash($member['name'] . ' ist freigeschaltet und wurde per E-Mail informiert.');
                } else {
                    q('DELETE FROM {fo_members} WHERE id = ?', [$member['id']]);
                    bs_fo_flash('Die Anmeldung von ' . $member['name'] . ' wurde abgelehnt.');
                }
            }
            break;

        case 'report_done':
            if ($mod && $post) {
                q("UPDATE {fo_reports} SET status = 'done' WHERE post_id = ? AND status = 'open'", [$post['id']]);
                bs_fo_flash('Die Meldung ist erledigt.');
            }
            break;

        case 'readall':
            db_update('fo_members', ['read_before' => now()], 'id = ?', [$me['id']]);
            q('DELETE FROM {fo_reads} WHERE member_id = ?', [$me['id']]);
            bs_fo_flash('Alles ist als gelesen markiert.');
            break;
    }
    if ($ajax) {
        json_response(['ok' => true]);
    }
    redirect($back);
}

/* ---------------------------------------------------------------------------
 * Anmelden, Registrieren, Passwort
 * ------------------------------------------------------------------------- */
function bs_fo_page_login(): void
{
    $back = bs_fo_safe_back((string) ($_POST['zurueck'] ?? $_GET['zurueck'] ?? '')) ?: bs_fo_url();
    if (bs_fo_me()) {
        redirect($back);
    }
    $errors = [];
    $info = '';
    $login = '';
    $resend = false;
    if (is_post()) {
        $login = mb_safe_substr(trim((string) ($_POST['login'] ?? '')), 190);
        if (!bs_fo_human()) {
            $errors[] = 'Das hat leider nicht geklappt. Bitte versuch es noch einmal.';
        } elseif (($_POST['fo_action'] ?? '') === 'resend') {
            if (!rate_limit_exceeded('fo_resend', 3, 60)) {
                rate_limit_hit('fo_resend');
                $m = q_one("SELECT * FROM {fo_members} WHERE (email = ? OR LOWER(name) = ?) AND status = 'unconfirmed' LIMIT 1", [strtolower($login), bs_fo_lower($login)]);
                if ($m) {
                    bs_fo_send_confirm($m);
                }
            }
            $info = 'Falls es ein unbestätigtes Konto mit diesen Angaben gibt, haben wir die Bestätigungs-E-Mail noch einmal geschickt. Schau bitte auch im Spam-Ordner nach.';
        } elseif (rate_limit_exceeded('fo_login', 8, 15)) {
            $errors[] = 'Zu viele Fehlversuche. Bitte warte 15 Minuten und versuch es dann noch einmal.';
        } else {
            $m = q_one("SELECT * FROM {fo_members} WHERE (email = ? OR LOWER(name) = ?) AND status <> 'deleted' AND user_id = 0 AND pass <> '' ORDER BY id LIMIT 1", [strtolower($login), bs_fo_lower($login)]);
            $pw = (string) ($_POST['password'] ?? '');
            // Auch ohne Konto ein Passwort prüfen, damit die Antwortzeit nichts verrät
            $ok = password_verify($pw, $m ? (string) $m['pass'] : password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)) && $m;
            if (!$ok) {
                rate_limit_hit('fo_login');
                $errors[] = 'Name, E-Mail-Adresse oder Passwort stimmen nicht.';
            } elseif ($m['status'] === 'unconfirmed') {
                $errors[] = 'Bitte bestätige zuerst deine E-Mail-Adresse. Klicke dazu auf den Link in der E-Mail, die wir dir nach der Registrierung geschickt haben.';
                $resend = true;
            } elseif ($m['status'] === 'pending') {
                $errors[] = 'Dein Konto wartet noch auf die Freischaltung durch das Team. Du bekommst eine E-Mail, sobald es so weit ist.';
            } elseif ($m['status'] === 'banned') {
                $errors[] = 'Dein Konto ist gesperrt.';
            } else {
                if (password_needs_rehash((string) $m['pass'], PASSWORD_DEFAULT)) {
                    db_update('fo_members', ['pass' => password_hash($pw, PASSWORD_DEFAULT)], 'id = ?', [$m['id']]);
                    $m = bs_fo_member((int) $m['id']);
                }
                bs_fo_login_session($m);
                if (!empty($_POST['remember'])) {
                    bs_fo_remember_set($m);
                }
                bs_fo_flash('Schön, dass du da bist, ' . $m['name'] . '!');
                redirect($back);
            }
        }
    }
    $h = '<div class="bsf-narrow bsf-auth">' . bs_fo_errors(array_map('e', $errors)) . ($info !== '' ? bs_fo_msg($info, 'ok') : '');
    $form = function (string $inner, string $action = '') use ($back): string {
        return '<form method="post" action="' . e(bs_fo_url('anmelden')) . '" class="bsf-form' . ($action !== '' ? '' : ' bsf-box bsf-pad') . '">' . bs_fo_guest_fields()
            . '<input type="hidden" name="zurueck" value="' . e($back) . '">' . ($action !== '' ? '<input type="hidden" name="fo_action" value="' . e($action) . '">' : '') . $inner . '</form>';
    };
    if ($resend) {
        $h .= $form('<input type="hidden" name="login" value="' . e($login) . '"><p class="bsf-resend">Keine E-Mail bekommen? <button type="submit" class="bsf-linkbtn">Bestätigungs-E-Mail noch einmal schicken</button></p>', 'resend');
    }
    $h .= $form('<div class="cf-field"><label for="bsf-login">Name oder E-Mail-Adresse</label><input type="text" id="bsf-login" name="login" value="' . e($login) . '" required maxlength="190" autocomplete="username" autocapitalize="none"></div>'
        . '<div class="cf-field"><label for="bsf-pw">Passwort</label><input type="password" id="bsf-pw" name="password" required maxlength="200" autocomplete="current-password"></div>'
        . '<label class="cf-check"><input type="checkbox" name="remember" value="1" checked><span>Angemeldet bleiben (nicht auf fremden Geräten)</span></label>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Anmelden</button><a href="' . e(bs_fo_url('passwort')) . '">Passwort vergessen?</a></div>');
    if (bs_fo_opt('register') !== 'closed') {
        $h .= '<p class="bsf-alt">Noch kein Konto? <a href="' . e(bs_fo_url('registrieren')) . '">Jetzt kostenlos registrieren</a></p>';
    }
    bs_fo_render('Anmelden', $h . '</div>', [['Anmelden', '']], ['nav' => 'anmelden', 'noindex' => true]);
}

function bs_fo_page_logout(): void
{
    if (is_post() && csrf_valid()) {
        bs_fo_logout();
    }
    redirect(bs_fo_url());
}

function bs_fo_page_register(): void
{
    if (bs_fo_me()) {
        redirect(bs_fo_url());
    }
    $mode = bs_fo_opt('register');
    if ($mode === 'closed') {
        bs_fo_render('Registrieren', bs_fo_msg('Neue Anmeldungen sind gerade nicht möglich.'), [['Registrieren', '']], ['nav' => 'registrieren', 'noindex' => true]);
        return;
    }
    $v = ['name' => '', 'email' => ''];
    $errors = [];
    if (is_post()) {
        $v['name'] = bs_fo_line_input('name', 40);
        $v['email'] = strtolower(bs_fo_line_input('email', 190));
        $pw = (string) ($_POST['password'] ?? '');
        $done = function (string $email) {
            bs_fo_render('Fast geschafft!', '<div class="bsf-narrow"><div class="bsf-box bsf-pad bsf-done"><p class="bsf-big">Bitte schau in dein E-Mail-Postfach.</p><p>Wir haben dir eine E-Mail an <strong>' . e($email) . '</strong> geschickt. '
                . 'Klicke auf den Link darin, um dein Konto zu bestätigen.</p><p class="bsf-muted">Keine E-Mail bekommen? Schau im Spam-Ordner nach. Auf der <a href="' . e(bs_fo_url('anmelden')) . '">Anmeldeseite</a> kannst du sie neu anfordern.</p></div></div>',
                [['Registrieren', '']], ['nav' => 'registrieren', 'noindex' => true]);
        };
        if (!bs_fo_human()) {
            $done($v['email']); // Bots bekommen scheinbar Erfolg, es passiert aber nichts
            return;
        }
        if (($p = bs_fo_name_problem($v['name'])) !== null) {
            $errors[] = e($p);
        }
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an.';
        } elseif ((int) q_val("SELECT COUNT(*) FROM {fo_members} WHERE email = ? AND status <> 'deleted'", [$v['email']])) {
            $errors[] = 'Mit dieser E-Mail-Adresse gibt es schon ein Konto. <a href="' . e(bs_fo_url('anmelden')) . '">Anmelden</a> oder <a href="' . e(bs_fo_url('passwort')) . '">Passwort vergessen?</a>';
        }
        if (($p = password_problem($pw)) !== null) {
            $errors[] = e($p);
        } elseif (strlen($pw) > 200) {
            $errors[] = 'Das Passwort ist zu lang.';
        }
        if (empty($_POST['rules'])) {
            $errors[] = 'Bitte bestätige, dass du die Forenregeln und die Datenschutzerklärung akzeptierst.';
        }
        if (!$errors && rate_limit_exceeded('fo_reg', 3, 60)) {
            $errors[] = 'Von deinem Anschluss kamen gerade mehrere Anmeldungen. Bitte versuch es später noch einmal.';
        }
        if (!$errors) {
            rate_limit_hit('fo_reg');
            $id = db_insert('fo_members', ['user_id' => 0, 'name' => $v['name'], 'email' => $v['email'], 'pass' => password_hash($pw, PASSWORD_DEFAULT), 'status' => 'unconfirmed', 'role' => 'member',
                'about' => '', 'notify' => 1, 'posts' => 0, 'created_at' => now(), 'read_before' => now()]);
            bs_fo_send_confirm(bs_fo_member($id));
            $done($v['email']);
            return;
        }
    }
    $rules = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', bs_fo_opt('rules')) ?: []), 'strlen');
    $privacy = resolve_link(bs_fo_opt('privacy'));
    $h = '<div class="bsf-narrow bsf-auth">' . bs_fo_errors($errors)
        . ($mode === 'approval' ? bs_fo_msg('Neue Konten werden vom Team freigeschaltet. Das kann etwas dauern – du bekommst dann eine E-Mail.') : '')
        . '<form method="post" action="' . e(bs_fo_url('registrieren')) . '" class="bsf-box bsf-pad bsf-form">' . bs_fo_guest_fields()
        . '<div class="cf-field"><label for="bsf-name">Name</label><input type="text" id="bsf-name" name="name" value="' . e($v['name']) . '" required minlength="3" maxlength="30" autocomplete="nickname"><small class="bsf-hint">So sehen dich die anderen. 3 bis 30 Zeichen, später nicht mehr änderbar.</small></div>'
        . '<div class="cf-field"><label for="bsf-email">E-Mail-Adresse</label><input type="email" id="bsf-email" name="email" value="' . e($v['email']) . '" required maxlength="190" autocomplete="email"><small class="bsf-hint">Wird nicht angezeigt. Wir schicken dir einen Link zur Bestätigung.</small></div>'
        . '<div class="cf-field"><label for="bsf-pw">Passwort</label><div class="bsf-pwrow"><input type="password" id="bsf-pw" name="password" required minlength="8" maxlength="200" autocomplete="new-password"><button type="button" class="bsf-linkbtn bsf-pwtoggle" hidden aria-controls="bsf-pw">Anzeigen</button></div><small class="bsf-hint">Mindestens 8 Zeichen.</small></div>';
    if ($rules) {
        $h .= '<div class="bsf-rules"><strong>Forenregeln</strong><ul>';
        foreach ($rules as $r) {
            $h .= '<li>' . e($r) . '</li>';
        }
        $h .= '</ul></div>';
    }
    $h .= '<label class="cf-check"><input type="checkbox" name="rules" value="1" required' . (!empty($_POST['rules']) ? ' checked' : '') . '><span>Ich akzeptiere die Forenregeln und habe die '
        . ($privacy !== '' ? '<a href="' . e($privacy) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung') . ' gelesen.</span></label>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Konto erstellen</button></div></form>'
        . '<p class="bsf-alt">Schon registriert? <a href="' . e(bs_fo_url('anmelden')) . '">Anmelden</a></p></div>';
    bs_fo_render('Registrieren', $h, [['Registrieren', '']], ['nav' => 'registrieren', 'noindex' => true,
        'sub' => '<p class="bsf-sub">Mit einem kostenlosen Konto kannst du Themen starten, antworten und dich benachrichtigen lassen.</p>']);
}

function bs_fo_page_confirm(): void
{
    $m = bs_fo_member((int) ($_GET['id'] ?? 0));
    $t = (string) ($_GET['t'] ?? '');
    $crumbs = [['Konto bestätigen', '']];
    if (!$m || $m['status'] === 'deleted' || !hash_equals(bs_fo_sig('confirm', (string) $m['id'], strtolower((string) $m['email']), (string) $m['created_at']), $t)) {
        bs_fo_render('Link ungültig', bs_fo_msg('Dieser Link funktioniert leider nicht. Bitte kopiere ihn vollständig aus der E-Mail. Falls er schon älter ist, registriere dich einfach noch einmal.')
            . '<p class="btn-row"><a class="btn btn-outline" href="' . e(bs_fo_url('registrieren')) . '">Registrieren</a></p>', $crumbs, ['noindex' => true]);
        return;
    }
    if ($m['status'] === 'unconfirmed') {
        if (strtotime((string) $m['created_at']) < time() - 7 * 86400) {
            bs_fo_render('Link abgelaufen', bs_fo_msg('Dieser Link ist abgelaufen. Bitte registriere dich noch einmal.') . '<p class="btn-row"><a class="btn btn-primary" href="' . e(bs_fo_url('registrieren')) . '">Registrieren</a></p>', $crumbs, ['noindex' => true]);
            return;
        }
        $new = bs_fo_opt('register') === 'approval' ? 'pending' : 'active';
        db_update('fo_members', ['status' => $new], 'id = ?', [$m['id']]);
        $m['status'] = $new;
        if ($new === 'pending') {
            bs_fo_notify_admin('report', 'Neues Mitglied wartet auf Freischaltung', $m['name'] . ' (' . $m['email'] . ") hat sich im Forum registriert und wartet auf deine Freischaltung.\n\nZur Moderation: " . bs_fo_abs('moderation'));
        } else {
            bs_fo_notify_admin('all', 'Neues Mitglied: ' . $m['name'], $m['name'] . " hat sich im Forum registriert.\n\n" . trusted_absolute_url(bs_fo_member_url($m)));
        }
    }
    if ($m['status'] === 'pending') {
        bs_fo_render('Danke!', '<div class="bsf-narrow"><div class="bsf-box bsf-pad bsf-done"><p class="bsf-big">Deine E-Mail-Adresse ist bestätigt.</p><p>Das Team schaltet dein Konto bald frei. Du bekommst dann eine E-Mail.</p></div></div>', $crumbs, ['noindex' => true]);
        return;
    }
    if ($m['status'] === 'banned') {
        bs_fo_render('Konto gesperrt', bs_fo_msg('Dieses Konto ist gesperrt.'), $crumbs, ['noindex' => true]);
        return;
    }
    bs_fo_render('Willkommen!', '<div class="bsf-narrow"><div class="bsf-box bsf-pad bsf-done"><p class="bsf-big">Dein Konto ist bestätigt.</p><p>Du kannst dich jetzt anmelden und mitschreiben.</p>'
        . '<p class="btn-row"><a class="btn btn-primary" href="' . e(bs_fo_url('anmelden')) . '">Jetzt anmelden</a></p></div></div>', $crumbs, ['noindex' => true]);
}

function bs_fo_page_forgot(): void
{
    $done = false;
    if (is_post()) {
        $email = strtolower(mb_safe_substr(trim((string) ($_POST['email'] ?? '')), 190));
        if (bs_fo_human() && filter_var($email, FILTER_VALIDATE_EMAIL) && !rate_limit_exceeded('fo_reset', 5, 60)) {
            rate_limit_hit('fo_reset');
            $m = q_one("SELECT * FROM {fo_members} WHERE email = ? AND status IN ('active', 'pending', 'unconfirmed') AND user_id = 0 AND pass <> '' LIMIT 1", [$email]);
            if ($m) {
                $exp = (string) (time() + 3600);
                $link = bs_fo_abs('passwort-neu', ['id' => (int) $m['id'], 'e' => $exp, 't' => bs_fo_sig('reset', (string) $m['id'], $exp, (string) $m['pass'])]);
                send_mail($email, 'Neues Passwort für das ' . bs_fo_opt('title'), 'Hallo ' . $m['name'] . ",\n\nfür dein Konto im " . bs_fo_opt('title') . ' von ' . site_name() . " wurde ein neues Passwort angefordert.\n\n"
                    . "Über diesen Link legst du ein neues Passwort fest (gültig für 1 Stunde):\n" . $link . "\n\nWenn du das nicht warst, ignoriere diese E-Mail einfach – dein Passwort bleibt dann unverändert.\n" . bs_fo_mail_footer());
            }
        }
        $done = true;
    }
    $h = '<div class="bsf-narrow bsf-auth">';
    if ($done) {
        $h .= bs_fo_msg('Wenn es ein Konto mit dieser E-Mail-Adresse gibt, haben wir dir gerade einen Link geschickt. Er ist eine Stunde gültig. Schau bitte auch im Spam-Ordner nach.', 'ok');
    }
    $h .= '<form method="post" action="' . e(bs_fo_url('passwort')) . '" class="bsf-box bsf-pad bsf-form">' . bs_fo_guest_fields()
        . '<p>Gib die E-Mail-Adresse deines Kontos ein. Wir schicken dir einen Link, mit dem du ein neues Passwort festlegst.</p>'
        . '<div class="cf-field"><label for="bsf-email">E-Mail-Adresse</label><input type="email" id="bsf-email" name="email" required maxlength="190" autocomplete="email"></div>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Link schicken</button><a href="' . e(bs_fo_url('anmelden')) . '">Zurück zur Anmeldung</a></div></form></div>';
    bs_fo_render('Passwort vergessen', $h, [['Passwort vergessen', '']], ['nav' => 'anmelden', 'noindex' => true]);
}

function bs_fo_page_reset(): void
{
    $id = (int) ($_GET['id'] ?? 0);
    $exp = (string) ($_GET['e'] ?? '');
    $m = bs_fo_member($id);
    $crumbs = [['Neues Passwort', '']];
    $valid = $m && ctype_digit($exp) && (int) $exp > time() && $m['pass'] !== '' && in_array($m['status'], ['active', 'pending', 'unconfirmed'], true)
        && hash_equals(bs_fo_sig('reset', (string) $m['id'], $exp, (string) $m['pass']), (string) ($_GET['t'] ?? ''));
    if (!$valid) {
        bs_fo_render('Link abgelaufen', bs_fo_msg('Dieser Link ist abgelaufen oder wurde schon benutzt. Fordere einfach einen neuen an.')
            . '<p class="btn-row"><a class="btn btn-primary" href="' . e(bs_fo_url('passwort')) . '">Neuen Link anfordern</a></p>', $crumbs, ['noindex' => true]);
        return;
    }
    $errors = [];
    if (is_post()) {
        $pw = (string) ($_POST['password'] ?? '');
        if (($p = password_problem($pw)) !== null) {
            $errors[] = e($p);
        } elseif (strlen($pw) > 200) {
            $errors[] = 'Das Passwort ist zu lang.';
        }
        if (!$errors) {
            $set = ['pass' => password_hash($pw, PASSWORD_DEFAULT), 'remember_hash' => '', 'remember_until' => null];
            if ($m['status'] === 'unconfirmed') {
                // Der Link kam per E-Mail – die Adresse ist damit bestätigt
                $set['status'] = bs_fo_opt('register') === 'approval' ? 'pending' : 'active';
            }
            db_update('fo_members', $set, 'id = ?', [$m['id']]);
            $m = bs_fo_member($id);
            if ($m['status'] === 'active') {
                bs_fo_login_session($m);
                bs_fo_flash('Dein neues Passwort ist gespeichert. Du bist jetzt angemeldet.');
                redirect(bs_fo_url());
            }
            bs_fo_render('Passwort gespeichert', bs_fo_msg('Dein neues Passwort ist gespeichert. Sobald das Team dein Konto freigeschaltet hat, kannst du dich anmelden.', 'ok'), $crumbs, ['noindex' => true]);
            return;
        }
    }
    $h = '<div class="bsf-narrow bsf-auth">' . bs_fo_errors($errors) . '<form method="post" action="' . e(bs_fo_url('passwort-neu', ['id' => $id, 'e' => $exp, 't' => (string) $_GET['t']])) . '" class="bsf-box bsf-pad bsf-form">'
        . '<p>Hallo ' . e($m['name']) . ', leg hier dein neues Passwort fest.</p>'
        . '<div class="cf-field"><label for="bsf-pw">Neues Passwort</label><div class="bsf-pwrow"><input type="password" id="bsf-pw" name="password" required minlength="8" maxlength="200" autocomplete="new-password"><button type="button" class="bsf-linkbtn bsf-pwtoggle" hidden aria-controls="bsf-pw">Anzeigen</button></div><small class="bsf-hint">Mindestens 8 Zeichen.</small></div>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Passwort speichern</button></div></form></div>';
    bs_fo_render('Neues Passwort', $h, $crumbs, ['noindex' => true]);
}

function bs_fo_page_email_confirm(): void
{
    $m = bs_fo_member((int) ($_GET['id'] ?? 0));
    $exp = (string) ($_GET['e'] ?? '');
    $crumbs = [['E-Mail-Adresse bestätigen', '']];
    $ok = $m && $m['new_email'] !== '' && ctype_digit($exp) && (int) $exp > time()
        && hash_equals(bs_fo_sig('mail', (string) $m['id'], (string) $m['new_email'], $exp, (string) $m['pass']), (string) ($_GET['t'] ?? ''));
    if (!$ok) {
        bs_fo_render('Link ungültig', bs_fo_msg('Dieser Link ist abgelaufen oder wurde schon benutzt.'), $crumbs, ['noindex' => true]);
        return;
    }
    if ((int) q_val("SELECT COUNT(*) FROM {fo_members} WHERE email = ? AND id <> ? AND status <> 'deleted'", [$m['new_email'], $m['id']])) {
        db_update('fo_members', ['new_email' => ''], 'id = ?', [$m['id']]);
        bs_fo_render('Adresse schon vergeben', bs_fo_msg('Diese E-Mail-Adresse gehört inzwischen zu einem anderen Konto.', 'err'), $crumbs, ['noindex' => true]);
        return;
    }
    db_update('fo_members', ['email' => $m['new_email'], 'new_email' => ''], 'id = ?', [$m['id']]);
    bs_fo_render('E-Mail-Adresse geändert', bs_fo_msg('Deine neue E-Mail-Adresse ' . $m['new_email'] . ' ist bestätigt und gespeichert.', 'ok')
        . '<p class="btn-row"><a class="btn btn-outline" href="' . e(bs_fo_url()) . '">Zum ' . e(bs_fo_opt('title')) . '</a></p>', $crumbs, ['noindex' => true]);
}

/* ---------------------------------------------------------------------------
 * Mitglieder, Profil, Konto
 * ------------------------------------------------------------------------- */
function bs_fo_page_member(int $id): void
{
    if (!bs_fo_guard_read()) {
        return;
    }
    $me = bs_fo_me();
    $mod = bs_fo_is_mod($me);
    $m = bs_fo_member($id);
    if (!$m || !in_array($m['status'], $mod ? ['active', 'banned', 'pending', 'unconfirmed'] : ['active', 'banned'], true)) {
        bs_fo_not_found('Dieses Mitglied gibt es nicht (mehr).');
        return;
    }
    $self = $me && (int) $me['id'] === (int) $m['id'];
    $topics = (int) q_val("SELECT COUNT(*) FROM {fo_topics} WHERE member_id = ? AND status = 'ok'", [$m['id']]);
    $likes = (int) q_val("SELECT COALESCE(SUM(likes), 0) FROM {fo_posts} WHERE member_id = ? AND status = 'ok'", [$m['id']]);
    $h = '<div class="bsf-profile bsf-box bsf-pad">' . bs_fo_avatar($m, 'xl') . '<div><dl class="bsf-facts">'
        . '<div><dt>Mitglied seit</dt><dd>' . e(format_date((string) $m['created_at'])) . '</dd></div>'
        . '<div><dt>Beiträge</dt><dd>' . number_format((int) $m['posts'], 0, ',', '.') . '</dd></div>'
        . '<div><dt>Themen</dt><dd>' . number_format($topics, 0, ',', '.') . '</dd></div>'
        . '<div><dt>„Gefällt mir“ erhalten</dt><dd>' . number_format($likes, 0, ',', '.') . '</dd></div>'
        . ($me && $m['last_seen'] ? '<div><dt>Zuletzt da</dt><dd>' . bs_fo_ago((string) $m['last_seen']) . '</dd></div>' : '')
        . '</dl>' . (trim((string) $m['about']) !== '' ? '<div class="bsf-about">' . nl2br(e((string) $m['about'])) . '</div>' : '') . '</div></div>';

    [$vis, $vp] = bs_fo_topic_vis($me);
    $posts = q_all("SELECT p.id, p.body, p.created_at, t.title FROM {fo_posts} p JOIN {fo_topics} t ON t.id = p.topic_id WHERE p.member_id = ? AND p.status = 'ok' AND $vis ORDER BY p.id DESC LIMIT 10", array_merge([$m['id']], $vp));
    $h .= '<h2 class="bsf-h2">Neueste Beiträge</h2>';
    if (!$posts) {
        $h .= '<div class="bsf-box bsf-empty"><p>Noch keine Beiträge.</p></div>';
    } else {
        $h .= '<div class="bsf-box bsf-list">';
        foreach ($posts as $p) {
            $h .= '<div class="bsf-row bsf-hit"><div class="bsf-main"><h3 class="bsf-name"><a href="' . e(bs_fo_post_url((int) $p['id'])) . '">' . e($p['title']) . '</a></h3>'
                . '<p class="bsf-snippet">' . e(str_limit(bs_fo_plain((string) $p['body']), 220)) . '</p><p class="bsf-meta">' . bs_fo_ago((string) $p['created_at']) . '</p></div></div>';
        }
        $h .= '</div>';
    }
    $actions = '';
    if ($self) {
        $actions = '<a class="btn btn-outline bsf-btn-sm" href="' . e(bs_fo_url('konto')) . '">Profil bearbeiten</a>';
    } elseif ($mod && !bs_fo_is_team($m) && in_array($m['status'], ['active', 'banned'], true)) {
        $actions = bs_fo_action_form($m['status'] === 'banned' ? 'unban' : 'ban', ['member' => (int) $m['id']], $m['status'] === 'banned' ? 'Sperre aufheben' : 'Mitglied sperren', 'btn btn-outline bsf-btn-sm', bs_fo_member_url($m),
            $m['status'] === 'banned' ? '' : $m['name'] . ' sperren? Das Mitglied kann sich dann nicht mehr anmelden und nichts mehr schreiben.');
    }
    $badge = bs_fo_badge($m);
    bs_fo_render((string) $m['name'], $h, [['Mitglieder', $me ? bs_fo_url('mitglieder') : ''], [(string) $m['name'], '']], ['actions' => $actions, 'noindex' => true,
        'sub' => $badge !== '' ? '<p class="bsf-flags">' . $badge . '</p>' : '']);
}

function bs_fo_page_members(): void
{
    $me = bs_fo_require_me();
    $q = mb_safe_substr(trim((string) ($_GET['q'] ?? '')), 60);
    $where = "status = 'active'";
    $params = [];
    if ($q !== '') {
        $where .= " AND LOWER(name) LIKE ? ESCAPE '!'";
        $params[] = '%' . bs_fo_like(bs_fo_lower($q)) . '%';
    }
    $total = (int) q_val("SELECT COUNT(*) FROM {fo_members} WHERE $where", $params);
    $pages = max(1, (int) ceil($total / 50));
    $page = bs_fo_page_no($pages);
    $rows = q_all("SELECT * FROM {fo_members} WHERE $where ORDER BY posts DESC, name LIMIT 50 OFFSET " . (($page - 1) * 50), $params);
    [$action, $hidden] = bs_fo_get_form('mitglieder');
    $h = '<form method="get" action="' . e($action) . '" class="bsf-filter" role="search">' . $hidden . '<label class="bsf-sr" for="bsf-mq">Mitglied suchen</label><input type="search" id="bsf-mq" name="q" value="' . e($q) . '" placeholder="Name suchen …"><button type="submit" class="btn btn-outline bsf-btn-sm">Suchen</button></form>';
    if (!$rows) {
        $h .= '<div class="bsf-box bsf-empty"><p>Niemanden gefunden.</p></div>';
    } else {
        $h .= '<div class="bsf-box bsf-members">';
        foreach ($rows as $m) {
            $h .= '<div class="bsf-member">' . bs_fo_avatar($m) . '<div><span class="bsf-author-name">' . bs_fo_member_link($m) . '</span>' . bs_fo_badge($m)
                . '<span class="bsf-meta">' . e(bs_fo_num((int) $m['posts'], 'Beitrag', 'Beiträge')) . ' · dabei seit ' . e(format_date((string) $m['created_at'])) . '</span></div></div>';
        }
        $h .= '</div>' . bs_fo_pager($page, $pages, function (int $n) use ($q) {
            return bs_fo_url('mitglieder', array_filter(['q' => $q, 'seite' => $n > 1 ? $n : null]));
        });
    }
    bs_fo_render('Mitglieder', $h, [['Mitglieder', '']], ['nav' => 'mitglieder', 'noindex' => true, 'sub' => '<p class="bsf-sub">' . e(bs_fo_num($total, 'Mitglied', 'Mitglieder')) . '</p>']);
}

function bs_fo_like(string $s): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
}

function bs_fo_page_account(): void
{
    $me = bs_fo_require_me();
    $linked = (int) $me['user_id'] > 0;
    $err = ['email' => [], 'password' => [], 'delete' => []];
    if (is_post()) {
        $act = (string) ($_POST['fo_action'] ?? '');
        if (!csrf_valid()) {
            bs_fo_flash('Aus Sicherheitsgründen hat das nicht geklappt. Bitte versuch es noch einmal.', 'err');
            redirect(bs_fo_url('konto'));
        }
        $pwOk = function () use ($me): bool {
            return $me['pass'] !== '' && password_verify((string) ($_POST['current'] ?? ''), (string) $me['pass']);
        };
        if ($act === 'profile') {
            db_update('fo_members', ['about' => mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST['about'] ?? ''))), 500), 'notify' => !empty($_POST['notify']) ? 1 : 0], 'id = ?', [$me['id']]);
            bs_fo_flash('Dein Profil ist gespeichert.');
            redirect(bs_fo_url('konto'));
        }
        if ($act === 'email' && !$linked) {
            $new = strtolower(mb_safe_substr(trim((string) ($_POST['email'] ?? '')), 190));
            if (!$pwOk()) {
                $err['email'][] = 'Dein aktuelles Passwort stimmt nicht.';
            } elseif (!filter_var($new, FILTER_VALIDATE_EMAIL)) {
                $err['email'][] = 'Bitte gib eine gültige E-Mail-Adresse an.';
            } elseif ($new === $me['email']) {
                $err['email'][] = 'Das ist schon deine E-Mail-Adresse.';
            } elseif ((int) q_val("SELECT COUNT(*) FROM {fo_members} WHERE email = ? AND status <> 'deleted'", [$new])) {
                $err['email'][] = 'Diese E-Mail-Adresse gehört schon zu einem anderen Konto.';
            } elseif (rate_limit_exceeded('fo_mail', 5, 60)) {
                $err['email'][] = 'Bitte warte etwas, bevor du es noch einmal versuchst.';
            } else {
                rate_limit_hit('fo_mail');
                db_update('fo_members', ['new_email' => $new], 'id = ?', [$me['id']]);
                $exp = (string) (time() + 86400);
                $link = bs_fo_abs('email-bestaetigen', ['id' => (int) $me['id'], 'e' => $exp, 't' => bs_fo_sig('mail', (string) $me['id'], $new, $exp, (string) $me['pass'])]);
                send_mail($new, 'Bitte bestätige deine neue E-Mail-Adresse', 'Hallo ' . $me['name'] . ",\n\nbitte bestätige deine neue E-Mail-Adresse für das " . bs_fo_opt('title') . " mit einem Klick auf diesen Link (gültig für 24 Stunden):\n" . $link
                    . "\n\nWenn du das nicht warst, ignoriere diese E-Mail einfach.\n" . bs_fo_mail_footer());
                bs_fo_flash('Wir haben dir eine E-Mail an ' . $new . ' geschickt. Klicke auf den Link darin, damit die neue Adresse gilt.', 'info');
                redirect(bs_fo_url('konto'));
            }
        }
        if ($act === 'password' && !$linked) {
            $new = (string) ($_POST['password'] ?? '');
            if (!$pwOk()) {
                $err['password'][] = 'Dein aktuelles Passwort stimmt nicht.';
            } elseif (($p = password_problem($new)) !== null) {
                $err['password'][] = $p;
            } elseif (strlen($new) > 200) {
                $err['password'][] = 'Das Passwort ist zu lang.';
            } else {
                db_update('fo_members', ['pass' => password_hash($new, PASSWORD_DEFAULT), 'new_email' => ''], 'id = ?', [$me['id']]);
                $fresh = bs_fo_member((int) $me['id']);
                $remember = isset($_COOKIE[bs_fo_cookie_name()]);
                bs_fo_login_session($fresh);
                if ($remember) {
                    bs_fo_remember_set($fresh);
                } else {
                    bs_fo_remember_clear($fresh);
                }
                bs_fo_flash('Dein neues Passwort ist gespeichert. Auf anderen Geräten musst du dich neu anmelden.');
                redirect(bs_fo_url('konto'));
            }
        }
        if ($act === 'delete' && !$linked) {
            if (!$pwOk()) {
                $err['delete'][] = 'Dein Passwort stimmt nicht.';
            } else {
                bs_fo_delete_member($me, !empty($_POST['posts']));
                bs_fo_logout();
                bs_fo_render('Konto gelöscht', bs_fo_msg('Dein Konto ist gelöscht. Schade, dass du gehst – alles Gute!', 'ok') . '<p class="btn-row"><a class="btn btn-outline" href="' . e(url('')) . '">Zur Startseite</a></p>', [['Konto gelöscht', '']], ['noindex' => true]);
                return;
            }
        }
    }
    $me = bs_fo_me(true);
    $h = '<div class="bsf-account">';
    $h .= '<section class="bsf-box bsf-pad"><h2 class="bsf-h2">Profil</h2><form method="post" action="' . e(bs_fo_url('konto')) . '" class="bsf-form">' . csrf_field() . '<input type="hidden" name="fo_action" value="profile">'
        . '<div class="cf-field"><label for="bsf-about">Über mich <span class="bsf-muted">(optional, für alle sichtbar)</span></label><textarea id="bsf-about" name="about" rows="4" maxlength="500">' . e((string) $me['about']) . '</textarea></div>'
        . '<label class="cf-check"><input type="checkbox" name="notify" value="1"' . ((int) $me['notify'] ? ' checked' : '') . '><span>Themen, in denen ich schreibe, automatisch abonnieren (E-Mail bei neuen Antworten)</span></label>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Speichern</button><a href="' . e(bs_fo_member_url($me)) . '">Mein Profil ansehen</a></div></form></section>';

    $subs = q_all("SELECT t.* FROM {fo_subs} s JOIN {fo_topics} t ON t.id = s.topic_id WHERE s.member_id = ? AND t.status = 'ok' ORDER BY t.last_post_at DESC LIMIT 100", [$me['id']]);
    $h .= '<section class="bsf-box bsf-pad"><h2 class="bsf-h2">Benachrichtigungen</h2>';
    if (!$subs) {
        $h .= '<p class="bsf-muted">Du bekommst gerade zu keinem Thema E-Mails.</p>';
    } else {
        $h .= '<p class="bsf-muted">Bei neuen Antworten in diesen Themen bekommst du eine E-Mail:</p><ul class="bsf-subs">';
        foreach ($subs as $t) {
            $h .= '<li><a href="' . e(bs_fo_topic_url($t)) . '">' . e($t['title']) . '</a>' . bs_fo_action_form('unsubscribe', ['topic' => (int) $t['id']], 'Abbestellen', 'bsf-linkbtn', bs_fo_url('konto')) . '</li>';
        }
        $h .= '</ul>';
    }
    $h .= '</section>';

    if ($linked) {
        $h .= '<section class="bsf-box bsf-pad"><h2 class="bsf-h2">Anmeldung</h2><p class="bsf-muted">Du bist über die Verwaltung der Website angemeldet. E-Mail-Adresse und Passwort änderst du dort in deinem Profil.</p></section>';
    } else {
        $h .= '<section class="bsf-box bsf-pad"><h2 class="bsf-h2">E-Mail-Adresse</h2>' . bs_fo_errors(array_map('e', $err['email']))
            . '<p>Aktuell: <strong>' . e((string) $me['email']) . '</strong>' . ($me['new_email'] !== '' ? '<br><span class="bsf-muted">Wartet auf Bestätigung: ' . e((string) $me['new_email']) . '</span>' : '') . '</p>'
            . '<form method="post" action="' . e(bs_fo_url('konto')) . '" class="bsf-form">' . csrf_field() . '<input type="hidden" name="fo_action" value="email"><div class="cf-row">'
            . '<div class="cf-field"><label for="bsf-ne">Neue E-Mail-Adresse</label><input type="email" id="bsf-ne" name="email" required maxlength="190" autocomplete="email"></div>'
            . '<div class="cf-field"><label for="bsf-c1">Aktuelles Passwort</label><input type="password" id="bsf-c1" name="current" required autocomplete="current-password"></div></div>'
            . '<div class="cf-actions"><button type="submit" class="btn btn-outline">E-Mail-Adresse ändern</button></div></form></section>';
        $h .= '<section class="bsf-box bsf-pad"><h2 class="bsf-h2">Passwort</h2>' . bs_fo_errors(array_map('e', $err['password']))
            . '<form method="post" action="' . e(bs_fo_url('konto')) . '" class="bsf-form">' . csrf_field() . '<input type="hidden" name="fo_action" value="password"><div class="cf-row">'
            . '<div class="cf-field"><label for="bsf-c2">Aktuelles Passwort</label><input type="password" id="bsf-c2" name="current" required autocomplete="current-password"></div>'
            . '<div class="cf-field"><label for="bsf-np">Neues Passwort</label><input type="password" id="bsf-np" name="password" required minlength="8" maxlength="200" autocomplete="new-password"></div></div>'
            . '<div class="cf-actions"><button type="submit" class="btn btn-outline">Passwort ändern</button></div></form></section>';
        $h .= '<section class="bsf-box bsf-pad bsf-danger"><h2 class="bsf-h2">Konto löschen</h2>' . bs_fo_errors(array_map('e', $err['delete']))
            . '<p>Dein Name und deine E-Mail-Adresse werden gelöscht. Deine Beiträge bleiben als „Gelöschtes Mitglied“ stehen – außer du wählst unten, dass sie auch gelöscht werden sollen.</p>'
            . '<form method="post" action="' . e(bs_fo_url('konto')) . '" class="bsf-form" data-confirm="Dein Konto wirklich endgültig löschen? Das kann nicht rückgängig gemacht werden.">' . csrf_field() . '<input type="hidden" name="fo_action" value="delete">'
            . '<label class="cf-check"><input type="checkbox" name="posts" value="1"><span>Auch alle meine Beiträge löschen</span></label>'
            . '<div class="cf-field bsf-short"><label for="bsf-c3">Passwort zur Bestätigung</label><input type="password" id="bsf-c3" name="current" required autocomplete="current-password"></div>'
            . '<div class="cf-actions"><button type="submit" class="btn btn-outline bsf-danger-btn">Konto endgültig löschen</button></div></form></section>';
    }
    bs_fo_render('Mein Konto', $h . '</div>', [['Mein Konto', '']], ['nav' => 'konto', 'noindex' => true]);
}

/* ---------------------------------------------------------------------------
 * Suche
 * ------------------------------------------------------------------------- */
function bs_fo_page_search(): void
{
    if (!bs_fo_guard_read()) {
        return;
    }
    $me = bs_fo_me();
    $q = trim((string) preg_replace('/\s+/u', ' ', mb_safe_substr((string) ($_GET['q'] ?? ''), 100)));
    $h = '';
    $count = 0;
    if ($q !== '' && bs_fo_len($q) < 3) {
        $h .= bs_fo_msg('Bitte gib mindestens 3 Zeichen ein.');
    } elseif ($q !== '') {
        [$vis, $vp] = bs_fo_topic_vis($me);
        $like = '%' . bs_fo_like($q) . '%';
        $rows = q_all("SELECT p.id, p.body, p.member_id, p.created_at, t.title FROM {fo_posts} p JOIN {fo_topics} t ON t.id = p.topic_id
            WHERE p.status = 'ok' AND $vis AND (p.body LIKE ? ESCAPE '!' OR (t.title LIKE ? ESCAPE '!' AND p.id = t.first_post_id)) ORDER BY p.id DESC LIMIT 50", array_merge($vp, [$like, $like]));
        $count = count($rows);
        if (!$rows) {
            $h .= '<div class="bsf-box bsf-empty"><p>Zu „' . e($q) . '“ haben wir nichts gefunden. Versuch es mit einem anderen Wort.</p></div>';
        } else {
            $mem = bs_fo_members(array_column($rows, 'member_id'));
            $h .= '<div class="bsf-box bsf-list">';
            foreach ($rows as $r) {
                $plain = bs_fo_plain((string) $r['body'], true);
                $pos = function_exists('mb_stripos') ? mb_stripos($plain, $q) : stripos($plain, $q);
                $start = $pos === false ? 0 : max(0, $pos - 80);
                $snip = ($start > 0 ? '… ' : '') . str_limit(function_exists('mb_substr') ? mb_substr($plain, $start) : substr($plain, $start), 240);
                $snip = (string) preg_replace('/(' . preg_quote(e($q), '/') . ')/iu', '<mark>$1</mark>', e($snip));
                $h .= '<div class="bsf-row bsf-hit"><div class="bsf-main"><h3 class="bsf-name"><a href="' . e(bs_fo_post_url((int) $r['id'])) . '">' . e($r['title']) . '</a></h3>'
                    . '<p class="bsf-snippet">' . $snip . '</p><p class="bsf-meta">' . e(bs_fo_name($mem[(int) $r['member_id']] ?? null)) . ' · ' . bs_fo_ago((string) $r['created_at']) . '</p></div></div>';
            }
            $h .= '</div>';
        }
    } else {
        $h .= '<p class="bsf-muted">Gib oben ein Suchwort ein.</p>';
    }
    bs_fo_render($q !== '' ? 'Suche: „' . $q . '“' : 'Suche', $h, [['Suche', '']], ['nav' => 'suche', 'noindex' => true,
        'sub' => $q !== '' && $count ? '<p class="bsf-sub">' . ($count >= 50 ? 'Die 50 neuesten Treffer' : e(bs_fo_num($count, 'Treffer', 'Treffer'))) . '</p>' : '']);
}

/* ---------------------------------------------------------------------------
 * Moderation
 * ------------------------------------------------------------------------- */
function bs_fo_page_mod(): void
{
    $me = bs_fo_require_me();
    if (!bs_fo_is_mod($me)) {
        bs_fo_not_found();
        return;
    }
    $back = bs_fo_url('moderation');
    $h = '';
    // Beiträge zur Freigabe
    $pending = q_all("SELECT p.*, t.title FROM {fo_posts} p JOIN {fo_topics} t ON t.id = p.topic_id WHERE p.status = 'pending' ORDER BY p.id LIMIT 100");
    $reports = q_all("SELECT r.*, p.body, p.member_id AS author_id, p.status AS post_status, t.title FROM {fo_reports} r JOIN {fo_posts} p ON p.id = r.post_id JOIN {fo_topics} t ON t.id = p.topic_id WHERE r.status = 'open' ORDER BY r.id LIMIT 100");
    $newMembers = q_all("SELECT * FROM {fo_members} WHERE status = 'pending' ORDER BY id LIMIT 100");
    $mem = bs_fo_members(array_merge(array_column($pending, 'member_id'), array_column($reports, 'member_id'), array_column($reports, 'author_id')));

    $h .= '<h2 class="bsf-h2">Beiträge zur Freigabe' . ($pending ? ' <span class="bsf-pill">' . count($pending) . '</span>' : '') . '</h2>';
    if (!$pending) {
        $h .= '<p class="bsf-muted">Keine Beiträge warten auf Freigabe.</p>';
    } else {
        $h .= '<div class="bsf-box bsf-list">';
        foreach ($pending as $p) {
            $h .= '<div class="bsf-row bsf-modrow"><div class="bsf-main"><h3 class="bsf-name"><a href="' . e(bs_fo_post_url((int) $p['id'])) . '">' . e($p['title']) . '</a></h3>'
                . '<p class="bsf-snippet">' . e(str_limit(bs_fo_plain((string) $p['body'], true), 400)) . '</p><p class="bsf-meta">' . e(bs_fo_name($mem[(int) $p['member_id']] ?? null)) . ' · ' . bs_fo_ago((string) $p['created_at']) . '</p></div>'
                . '<div class="bsf-modbtns">' . bs_fo_action_form('approve_post', ['post' => (int) $p['id']], bs_fo_icon('check') . ' Freigeben', 'btn btn-primary bsf-btn-sm', $back)
                . bs_fo_action_form('delete_post', ['post' => (int) $p['id']], 'Löschen', 'btn btn-outline bsf-btn-sm', $back, 'Diesen Beitrag löschen?') . '</div></div>';
        }
        $h .= '</div>';
    }

    $h .= '<h2 class="bsf-h2">Gemeldete Beiträge' . ($reports ? ' <span class="bsf-pill">' . count($reports) . '</span>' : '') . '</h2>';
    if (!$reports) {
        $h .= '<p class="bsf-muted">Keine offenen Meldungen.</p>';
    } else {
        $h .= '<div class="bsf-box bsf-list">';
        foreach ($reports as $r) {
            $h .= '<div class="bsf-row bsf-modrow"><div class="bsf-main"><h3 class="bsf-name"><a href="' . e(bs_fo_post_url((int) $r['post_id'])) . '">' . e($r['title']) . '</a></h3>'
                . '<p class="bsf-reason"><strong>Grund:</strong> ' . e((string) $r['reason']) . ' <span class="bsf-muted">– gemeldet von ' . e(bs_fo_name($mem[(int) $r['member_id']] ?? null)) . ', ' . bs_fo_ago((string) $r['created_at']) . '</span></p>'
                . '<p class="bsf-snippet">' . e(str_limit(bs_fo_plain((string) $r['body'], true), 400)) . '</p><p class="bsf-meta">Beitrag von ' . e(bs_fo_name($mem[(int) $r['author_id']] ?? null)) . '</p></div>'
                . '<div class="bsf-modbtns">' . bs_fo_action_form('report_done', ['post' => (int) $r['post_id']], 'Ist in Ordnung', 'btn btn-outline bsf-btn-sm', $back)
                . bs_fo_action_form('delete_post', ['post' => (int) $r['post_id']], 'Beitrag löschen', 'btn btn-primary bsf-btn-sm', $back, 'Den gemeldeten Beitrag löschen?') . '</div></div>';
        }
        $h .= '</div>';
    }

    if ($newMembers || bs_fo_opt('register') === 'approval') {
        $h .= '<h2 class="bsf-h2">Neue Mitglieder zur Freischaltung' . ($newMembers ? ' <span class="bsf-pill">' . count($newMembers) . '</span>' : '') . '</h2>';
        if (!$newMembers) {
            $h .= '<p class="bsf-muted">Niemand wartet auf Freischaltung.</p>';
        } else {
            $h .= '<div class="bsf-box bsf-list">';
            foreach ($newMembers as $m) {
                $h .= '<div class="bsf-row bsf-modrow"><div class="bsf-main bsf-member">' . bs_fo_avatar($m) . '<div><span class="bsf-author-name">' . e($m['name']) . '</span><span class="bsf-meta">' . e((string) $m['email']) . ' · registriert ' . bs_fo_ago((string) $m['created_at']) . '</span></div></div>'
                    . '<div class="bsf-modbtns">' . bs_fo_action_form('approve_member', ['member' => (int) $m['id']], bs_fo_icon('check') . ' Freischalten', 'btn btn-primary bsf-btn-sm', $back)
                    . bs_fo_action_form('reject_member', ['member' => (int) $m['id']], 'Ablehnen', 'btn btn-outline bsf-btn-sm', $back, 'Die Anmeldung von ' . $m['name'] . ' ablehnen und löschen?') . '</div></div>';
            }
            $h .= '</div>';
        }
    }
    bs_fo_render('Moderation', $h, [['Moderation', '']], ['nav' => 'moderation', 'noindex' => true,
        'sub' => '<p class="bsf-sub">Hier landet alles, worum sich das Team kümmern sollte.</p>']);
}

/* ---------------------------------------------------------------------------
 * Benachrichtigungen abbestellen (Link aus der E-Mail)
 * ------------------------------------------------------------------------- */
function bs_fo_page_unsub(): void
{
    $mid = (int) ($_GET['m'] ?? 0);
    $tid = (int) ($_GET['t'] ?? 0);
    $m = bs_fo_member($mid);
    $valid = $m && $m['email'] !== '' && hash_equals(bs_fo_sig('unsub', (string) $mid, (string) $tid, strtolower((string) $m['email'])), (string) ($_GET['s'] ?? ''));
    // Ein-Klick-Abmeldung direkt aus dem E-Mail-Programm
    if (is_post() && ($_POST['List-Unsubscribe'] ?? '') === 'One-Click') {
        if ($valid) {
            bs_fo_subscribe($mid, $tid, false);
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo $valid ? 'Abgemeldet.' : 'Link ungültig.';
        return;
    }
    $crumbs = [['Benachrichtigungen', '']];
    if (!$valid) {
        bs_fo_render('Link ungültig', bs_fo_msg('Dieser Link funktioniert leider nicht. In deinem Konto kannst du Benachrichtigungen jederzeit abbestellen.'), $crumbs, ['noindex' => true]);
        return;
    }
    $t = q_one('SELECT * FROM {fo_topics} WHERE id = ?', [$tid]);
    if (is_post()) {
        bs_fo_subscribe($mid, $tid, false);
        bs_fo_render('Abbestellt', bs_fo_msg('Erledigt. Du bekommst keine E-Mails mehr zu ' . ($t ? 'dem Thema „' . $t['title'] . '“' : 'diesem Thema') . '.', 'ok')
            . '<p class="btn-row"><a class="btn btn-outline" href="' . e(bs_fo_url()) . '">Zum ' . e(bs_fo_opt('title')) . '</a></p>', $crumbs, ['noindex' => true]);
        return;
    }
    $h = '<div class="bsf-narrow"><form method="post" class="bsf-box bsf-pad bsf-form"><p>Möchtest du keine E-Mails mehr zu ' . ($t ? '<strong>„' . e($t['title']) . '“</strong>' : 'diesem Thema') . ' bekommen?</p>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Ja, abbestellen</button></div></form></div>';
    bs_fo_render('Benachrichtigungen abbestellen', $h, $crumbs, ['noindex' => true]);
}
