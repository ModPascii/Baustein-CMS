<?php
/**
 * Plugin Name: Kommentare
 * Description: Besucher können unter Blog-Beiträgen Kommentare schreiben. Mit Spam-Schutz ohne Captcha, Freigabe vor der Veröffentlichung und E-Mail bei neuen Kommentaren. Du kannst direkt antworten.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

$GLOBALS['BS_CM_STATE'] = ['errors' => [], 'values' => []];

function bs_cm_install(): void
{
    if (setting('kommentare_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT UNSIGNED' : 'INTEGER';
    $s190 = $my ? 'VARCHAR(190)' : 'TEXT';
    $s20 = $my ? 'VARCHAR(20)' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {comments} ($id, post_id $int NOT NULL, name $s190 NOT NULL, email $s190 NOT NULL DEFAULT '', "
        . "text TEXT NOT NULL, status $s20 NOT NULL DEFAULT 'pending', is_owner $int NOT NULL DEFAULT 0, created_at $dt NOT NULL$end"));
    try {
        db()->exec(sql($my ? 'CREATE INDEX idx_post ON {comments} (post_id, status)' : 'CREATE INDEX IF NOT EXISTS {comments}_post ON {comments} (post_id, status)'));
    } catch (Throwable $e) {
        // Index gibt es schon
    }
    set_setting('kommentare_db', '1');
}

function bs_cm_opt(string $key)
{
    $defaults = ['enabled' => '1', 'moderation' => '1', 'notify' => '1', 'close_days' => '0', 'privacy_url' => '/datenschutz'];
    return setting('kommentare_' . $key, $defaults[$key] ?? '');
}

function bs_cm_open(array $post): bool
{
    $days = (int) bs_cm_opt('close_days');
    if ($days <= 0) {
        return true;
    }
    $date = strtotime((string) ($post['published_at'] ?: $post['created_at']));
    return $date >= time() - $days * 86400;
}

function bs_cm_pending(): int
{
    try {
        bs_cm_install();
        return (int) q_val("SELECT COUNT(*) FROM {comments} WHERE status = 'pending'");
    } catch (Throwable $e) {
        return 0;
    }
}

/* ---------------------------------------------------------------------------
 * Blog-Beitrag: Kommentare anzeigen und neue annehmen
 * ------------------------------------------------------------------------- */
add_action('before_route', function ($route) {
    if (bs_cm_opt('enabled') !== '1' || !preg_match('~^blog/([^/]+)$~', (string) $route, $m)) {
        return;
    }
    $post = get_post_by_slug('post', $m[1]);
    if (!$post || !post_is_public($post)) {
        return;
    }
    bs_cm_install();
    if (is_post() && ($_POST['bs_form'] ?? '') === 'kommentar') {
        bs_cm_handle_post($post);
    }
    // Die fertige Seite mitschneiden und die Kommentare unter dem Beitrag einfügen
    $GLOBALS['BS_CM_HTML'] = bs_cm_section($post);
    ob_start(function ($out) {
        return isset($GLOBALS['BS_CM_HTML']) ? bs_cm_insert($out, $GLOBALS['BS_CM_HTML']) : $out;
    });
    $GLOBALS['BS_CM_LEVEL'] = ob_get_level();
});

// Läuft am Ende vor dem Seiten-Cache (wird früher angemeldet): Kommentare einfügen, bevor die Seite
// zwischengespeichert wird – sonst landete sie ohne Kommentare im Cache.
register_shutdown_function(function () {
    if (!isset($GLOBALS['BS_CM_HTML'], $GLOBALS['BS_CM_LEVEL'])) {
        return;
    }
    if (ob_get_level() !== $GLOBALS['BS_CM_LEVEL']) {
        $GLOBALS['BS_NO_CACHE'] = true; // unklarer Zustand: lieber nicht zwischenspeichern
        return;
    }
    $html = $GLOBALS['BS_CM_HTML'];
    unset($GLOBALS['BS_CM_HTML']);
    $out = (string) ob_get_clean();
    echo bs_cm_insert($out, $html);
});

/** Kommentarbereich unter dem Beitrag einfügen */
function bs_cm_insert(string $out, string $html): string
{
    foreach (['<footer class="post-footer', '</article>', '</main>'] as $marker) {
        $pos = strpos($out, $marker);
        if ($pos !== false) {
            return substr($out, 0, $pos) . $html . substr($out, $pos);
        }
    }
    return $out;
}

function bs_cm_handle_post(array $post): void
{
    $back = current_url_with([], ['kommentar']);
    $age = form_token_age((string) ($_POST['bs_ts'] ?? ''));
    // Bots bekommen scheinbar eine Erfolgsmeldung
    if (trim((string) ($_POST['website'] ?? '')) !== '' || ($age >= 0 && $age < 4)) {
        header('Location: ' . current_url_with(['kommentar' => 'danke'], ['kommentar']) . '#kommentare', true, 303);
        exit;
    }
    $clean = function (string $k, int $max): string {
        return mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST[$k] ?? ''))), $max);
    };
    $v = ['name' => $clean('cm_name', 80), 'email' => $clean('cm_email', 190), 'text' => $clean('cm_text', 3000), 'privacy' => !empty($_POST['cm_privacy'])];
    $v['text'] = preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", $v['text']));
    $errors = [];
    if (!bs_cm_open($post)) {
        $errors[] = 'Die Kommentare zu diesem Beitrag sind geschlossen.';
    }
    if ($age < 0) {
        $errors[] = 'Die Seite war zu lange geöffnet. Bitte sende deinen Kommentar noch einmal ab.';
    }
    if ($v['name'] === '') {
        $errors[] = 'Bitte gib deinen Namen an.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an (sie wird nicht veröffentlicht).';
    }
    if (strlen($v['text']) < 3) {
        $errors[] = 'Bitte schreibe einen Kommentar.';
    }
    if (!$v['privacy']) {
        $errors[] = 'Bitte stimme der Speicherung deiner Angaben zu.';
    }
    if (!$errors && rate_limit_exceeded('comment', 3, 10)) {
        $errors[] = 'Du hast gerade schon mehrere Kommentare geschrieben. Bitte warte ein paar Minuten.';
    }
    if ($errors) {
        $GLOBALS['BS_CM_STATE'] = ['errors' => $errors, 'values' => $v];
        return;
    }
    rate_limit_hit('comment');

    // Viele Links oder typische Spam-Wörter: gleich als Spam einsortieren
    $links = preg_match_all('~(https?://|www\.)~i', $v['text'] . ' ' . $v['name']);
    $spam = $links > 2 || preg_match('~https?://|www\.~i', $v['name']) || preg_match('~\b(viagra|casino|crypto ?invest|loan|porn)\b~i', $v['text']);
    $status = $spam ? 'spam' : (bs_cm_opt('moderation') === '1' || $links > 0 ? 'pending' : 'approved');
    $id = db_insert('comments', [
        'post_id' => (int) $post['id'],
        'name' => $v['name'],
        'email' => strtolower($v['email']),
        'text' => $v['text'],
        'status' => $status,
        'is_owner' => 0,
        'created_at' => now(),
    ]);
    if ($status === 'approved') {
        page_cache_clear();
    }
    if (!$spam && bs_cm_opt('notify') === '1' && ($to = site_contact_email()) !== '') {
        $body = ($status === 'pending' ? 'Ein neuer Kommentar wartet auf deine Freigabe.' : 'Es gibt einen neuen Kommentar.') . "\n\n"
            . 'Beitrag: ' . $post['title'] . "\n" . 'Von: ' . $v['name'] . ' <' . $v['email'] . ">\n\n" . $v['text'] . "\n\n-- \n"
            . ($status === 'pending' ? 'Freigeben oder löschen: ' : 'Alle Kommentare: ') . trusted_absolute_url(admin_url('plugin', ['slug' => 'kommentare'])) . "\n"
            . 'Zum Beitrag: ' . trusted_absolute_url(post_url($post)) . "\n";
        send_mail($to, ($status === 'pending' ? 'Kommentar wartet auf Freigabe: ' : 'Neuer Kommentar: ') . $post['title'], $body, ['reply_to' => $v['email'], 'reply_name' => $v['name']]);
    }
    $target = $status === 'approved' ? $back . '#kommentar-' . $id : current_url_with(['kommentar' => 'danke'], ['kommentar']) . '#kommentare';
    header('Location: ' . $target, true, 303);
    exit;
}

function bs_cm_initials(string $name): string
{
    $out = '';
    foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2) as $w) {
        if (preg_match('/^\w/u', $w, $m)) {
            $out .= function_exists('mb_strtoupper') ? mb_strtoupper($m[0], 'UTF-8') : strtoupper($m[0]);
        }
    }
    return $out !== '' ? $out : '?';
}

function bs_cm_text_html(string $text): string
{
    $paras = preg_split('/\n\s*\n/', trim($text)) ?: [];
    return implode('', array_map(fn ($p) => '<p>' . nl2br(e(trim($p))) . '</p>', $paras));
}

function bs_cm_section(array $post): string
{
    $comments = q_all("SELECT * FROM {comments} WHERE post_id = ? AND status = 'approved' ORDER BY created_at, id", [(int) $post['id']]);
    $n = count($comments);
    $open = bs_cm_open($post);
    $state = $GLOBALS['BS_CM_STATE'];
    $v = $state['values'];

    $h = '<style>
.bs-comments{margin-top:clamp(2.5rem,6vw,4rem);padding-top:clamp(2rem,4vw,2.6rem);border-top:1px solid var(--border)}
.bs-comments h2{font-size:clamp(1.35rem,2.6vw,1.7rem);margin:0 0 1.4rem}
.bs-c-list{list-style:none;margin:0 0 2.4rem;padding:0;display:flex;flex-direction:column;gap:1.5rem}
.bs-c{display:flex;gap:.9rem;align-items:flex-start;scroll-margin-top:6rem}
.bs-c-avatar{flex:none;width:42px;height:42px;border-radius:50%;display:grid;place-items:center;font-weight:700;font-size:.9rem;background:color-mix(in srgb,var(--text) 8%,transparent)}
.bs-c.is-owner .bs-c-avatar{background:var(--accent);color:var(--accent-contrast)}
.bs-c-body{min-width:0;flex:1}
.bs-c-meta{margin:0 0 .3rem;display:flex;flex-wrap:wrap;gap:.2rem .7rem;align-items:baseline}
.bs-c-meta time{color:var(--muted);font-size:.88rem}
.bs-c-badge{font-size:.75rem;font-weight:650;padding:.1rem .5rem;border-radius:999px;background:color-mix(in srgb,var(--accent) 14%,transparent);color:var(--accent)}
.bs-c-text p{margin:0 0 .6rem;overflow-wrap:anywhere}
.bs-c-text p:last-child{margin-bottom:0}
.bs-c.is-owner{margin-left:clamp(1rem,4vw,3.2rem)}
.bs-comments .cf-title{font-size:1.2rem}
.bs-c-closed{color:var(--muted)}
</style>';
    $h .= '<section class="bs-comments blk-inner w-narrow" id="kommentare" aria-labelledby="kommentare-titel">'
        . '<h2 id="kommentare-titel">' . ($n === 0 ? 'Kommentare' : ($n === 1 ? '1 Kommentar' : $n . ' Kommentare')) . '</h2>';
    if ($comments) {
        $h .= '<ol class="bs-c-list">';
        foreach ($comments as $c) {
            $owner = (int) $c['is_owner'] === 1;
            $h .= '<li class="bs-c' . ($owner ? ' is-owner' : '') . '" id="kommentar-' . (int) $c['id'] . '">'
                . '<span class="bs-c-avatar" aria-hidden="true">' . e(bs_cm_initials((string) $c['name'])) . '</span>'
                . '<div class="bs-c-body"><p class="bs-c-meta"><strong>' . e($c['name']) . '</strong>'
                . ($owner ? '<span class="bs-c-badge">Antwort von ' . e(site_name()) . '</span>' : '')
                . '<time datetime="' . e(date('c', strtotime((string) $c['created_at']))) . '">' . e(format_date((string) $c['created_at'], true)) . '</time></p>'
                . '<div class="bs-c-text">' . bs_cm_text_html((string) $c['text']) . '</div></div></li>';
        }
        $h .= '</ol>';
    } elseif ($open) {
        $h .= '<p class="muted">Noch keine Kommentare. Schreib gerne den ersten!</p>';
    }

    if (!$open) {
        return $h . '<p class="bs-c-closed">Die Kommentare zu diesem Beitrag sind geschlossen.</p></section>';
    }
    $h .= '<div class="contact-form bs-comment-form" id="kommentar-schreiben"><h3 class="cf-title">Kommentar schreiben</h3>';
    if (($_GET['kommentar'] ?? '') === 'danke') {
        $h .= '<div class="cf-success" role="status"><span aria-hidden="true">✓</span><p>Danke für deinen Kommentar! Er erscheint, sobald wir ihn freigegeben haben.</p></div>';
    }
    if ($state['errors']) {
        $h .= '<div class="cf-errors" role="alert"><strong>Bitte prüfe deine Angaben:</strong><ul>';
        foreach ($state['errors'] as $err) {
            $h .= '<li>' . e($err) . '</li>';
        }
        $h .= '</ul></div>';
    }
    $purl = resolve_link((string) bs_cm_opt('privacy_url'));
    $plink = $purl !== '' ? '<a href="' . e($purl) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung';
    $h .= '<form method="post" action="' . e(current_url_with([], ['kommentar'])) . '#kommentar-schreiben" class="cf">'
        . '<input type="hidden" name="bs_form" value="kommentar">'
        . '<input type="hidden" name="bs_ts" value="' . e(form_token()) . '">'
        . '<div class="cf-hp" aria-hidden="true"><label for="cm-web">Bitte leer lassen</label><input type="text" id="cm-web" name="website" value="" tabindex="-1" autocomplete="off"></div>'
        . '<div class="cf-field"><label for="cm-text">Dein Kommentar *</label><textarea id="cm-text" name="cm_text" rows="5" required maxlength="3000">' . e((string) ($v['text'] ?? '')) . '</textarea></div>'
        . '<div class="cf-row">'
        . '<div class="cf-field"><label for="cm-name">Name *</label><input type="text" id="cm-name" name="cm_name" value="' . e((string) ($v['name'] ?? '')) . '" required maxlength="80" autocomplete="name"></div>'
        . '<div class="cf-field"><label for="cm-email">E-Mail * <small class="muted">(wird nicht veröffentlicht)</small></label><input type="email" id="cm-email" name="cm_email" value="' . e((string) ($v['email'] ?? '')) . '" required maxlength="190" autocomplete="email"></div>'
        . '</div>'
        . '<label class="cf-check"><input type="checkbox" name="cm_privacy" value="1" required' . (!empty($v['privacy']) ? ' checked' : '') . '>'
        . '<span>Ich bin einverstanden, dass mein Name und mein Kommentar veröffentlicht und meine E-Mail-Adresse gespeichert wird (nicht öffentlich). Mehr in der ' . $plink . '. *</span></label>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary">Kommentar absenden</button><small>* Pflichtfeld</small></div>'
        . '</form>'
        . (bs_cm_opt('moderation') === '1' ? '<p class="cf-note">Kommentare erscheinen erst, nachdem wir sie freigegeben haben.</p>' : '')
        . '</div></section>';
    return $h;
}

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */
add_filter('admin_nav', function (array $nav) {
    foreach ($nav as $i => $item) {
        if (($item['key'] ?? '') === 'plugin:kommentare') {
            $nav[$i]['badge'] = bs_cm_pending();
        }
    }
    return $nav;
});

add_admin_page('kommentare', 'Kommentare', function () {
    bs_cm_install();
    $tabs = ['pending' => 'Warten auf Freigabe', 'approved' => 'Freigegeben', 'spam' => 'Spam'];
    $status = (string) ($_GET['status'] ?? '');
    if (!isset($tabs[$status])) {
        $status = bs_cm_pending() > 0 ? 'pending' : 'approved';
    }
    $here = admin_url('plugin', ['slug' => 'kommentare', 'status' => $status]);

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        if (in_array($action, ['approve', 'spam', 'pending'], true)) {
            q('UPDATE {comments} SET status = ? WHERE id = ?', [$action === 'approve' ? 'approved' : $action, $id]);
            flash('success', $action === 'approve' ? 'Kommentar freigegeben. Er ist jetzt auf der Website zu sehen.' : ($action === 'spam' ? 'Als Spam markiert.' : 'Kommentar ausgeblendet.'));
            redirect($here);
        }
        if ($action === 'delete') {
            q('DELETE FROM {comments} WHERE id = ?', [$id]);
            flash('success', 'Kommentar gelöscht.');
            redirect($here);
        }
        if ($action === 'empty_spam') {
            q("DELETE FROM {comments} WHERE status = 'spam'");
            flash('success', 'Spam geleert.');
            redirect($here);
        }
        if ($action === 'reply') {
            $c = q_one('SELECT * FROM {comments} WHERE id = ?', [$id]);
            $text = mb_safe_substr(trim((string) ($_POST['text'] ?? '')), 3000);
            if ($c && $text !== '') {
                if ($c['status'] !== 'approved') {
                    q("UPDATE {comments} SET status = 'approved' WHERE id = ?", [$id]);
                }
                $u = current_user();
                db_insert('comments', ['post_id' => (int) $c['post_id'], 'name' => $u ? user_name($u) : site_name(), 'email' => (string) ($u['email'] ?? ''),
                    'text' => str_replace(["\r\n", "\r"], "\n", $text), 'status' => 'approved', 'is_owner' => 1, 'created_at' => now()]);
                flash('success', 'Antwort veröffentlicht' . ($c['status'] !== 'approved' ? ' und Kommentar freigegeben' : '') . '.');
            }
            redirect($here);
        }
        if ($action === 'settings' && user_can('manage_settings')) {
            set_setting('kommentare_enabled', !empty($_POST['enabled']) ? '1' : '0');
            set_setting('kommentare_moderation', !empty($_POST['moderation']) ? '1' : '0');
            set_setting('kommentare_notify', !empty($_POST['notify']) ? '1' : '0');
            set_setting('kommentare_close_days', (string) max(0, min(3650, (int) ($_POST['close_days'] ?? 0))));
            set_setting('kommentare_privacy_url', mb_safe_substr(trim((string) ($_POST['privacy_url'] ?? '')), 300));
            flash('success', 'Einstellungen gespeichert.');
            redirect($here);
        }
    }

    $counts = [];
    foreach (q_all('SELECT status, COUNT(*) AS n FROM {comments} GROUP BY status') as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    $per = 30;
    $total = $counts[$status] ?? 0;
    $pages = max(1, (int) ceil($total / $per));
    $pg = max(1, min($pages, (int) ($_GET['pg'] ?? 1)));
    $rows = q_all('SELECT c.*, p.title AS post_title, p.slug AS post_slug, p.type AS post_type FROM {comments} c LEFT JOIN {posts} p ON p.id = c.post_id WHERE c.status = ? ORDER BY c.created_at DESC, c.id DESC LIMIT ' . $per . ' OFFSET ' . (($pg - 1) * $per), [$status]);
    ?>
    <style>.cm-item{padding:16px 20px;border-bottom:1px solid var(--border)}.cm-item:last-child{border-bottom:0}.cm-head{display:flex;flex-wrap:wrap;gap:4px 12px;align-items:baseline;margin-bottom:6px}.cm-text{white-space:pre-wrap;overflow-wrap:anywhere;margin:0 0 10px}.cm-item.is-owner{background:var(--surface-2)}.cm-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center}.cm-actions form{margin:0}.cm-reply{margin-top:10px}.cm-reply summary{cursor:pointer;display:inline-block}.cm-reply textarea{margin:8px 0}</style>
    <div class="toolbar">
      <nav class="tabs">
        <?php foreach ($tabs as $k => $label): ?>
          <a href="<?= e(admin_url('plugin', ['slug' => 'kommentare', 'status' => $k])) ?>" class="<?= $k === $status ? 'is-active' : '' ?>"><?= e($label) ?> <span><?= (int) ($counts[$k] ?? 0) ?></span></a>
        <?php endforeach; ?>
      </nav>
      <?php if ($status === 'spam' && $total): ?>
        <form method="post" data-confirm="Alle <?= $total ?> Spam-Kommentare endgültig löschen?"><?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="empty_spam">Spam leeren</button></form>
      <?php endif; ?>
    </div>
    <?php if (bs_cm_opt('enabled') !== '1'): ?>
      <div class="notice notice-warning">Kommentare sind ausgeschaltet. Du kannst sie unten in den Einstellungen einschalten.</div>
    <?php endif; ?>
    <?php if (!$rows): ?>
      <div class="card empty"><div class="empty-icon"><?= admin_icon('mail') ?></div>
        <h2><?= $status === 'pending' ? 'Nichts zu tun' : ($status === 'spam' ? 'Kein Spam' : 'Noch keine Kommentare') ?></h2>
        <p class="muted"><?= $status === 'pending' ? 'Es warten keine Kommentare auf deine Freigabe.' : 'Kommentare erscheinen unter jedem Blog-Beitrag.' ?></p></div>
    <?php else: ?>
      <div class="card" style="padding:0">
        <?php foreach ($rows as $c):
            $postUrl = $c['post_type'] === 'post' ? url('blog/' . $c['post_slug']) : ''; ?>
          <div class="cm-item<?= (int) $c['is_owner'] ? ' is-owner' : '' ?>">
            <div class="cm-head">
              <strong><?= e($c['name']) ?></strong>
              <?php if ((int) $c['is_owner']): ?><span class="badge badge-published">Deine Antwort</span><?php elseif ($c['email'] !== ''): ?><a class="small" href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a><?php endif; ?>
              <span class="muted small"><?= e(format_date((string) $c['created_at'], true)) ?></span>
              <span class="muted small">zu <?php if ($postUrl !== ''): ?><a href="<?= e($postUrl) ?>#kommentar-<?= (int) $c['id'] ?>" target="_blank" rel="noopener">„<?= e((string) $c['post_title']) ?>“</a><?php else: ?>(gelöschter Beitrag)<?php endif; ?></span>
            </div>
            <p class="cm-text"><?= e((string) $c['text']) ?></p>
            <div class="cm-actions">
              <?php if ($c['status'] !== 'approved'): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm btn-primary" name="action" value="approve">Freigeben</button></form>
              <?php else: ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm btn-secondary" name="action" value="pending">Ausblenden</button></form>
              <?php endif; ?>
              <?php if ($c['status'] !== 'spam' && !(int) $c['is_owner']): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm btn-ghost" name="action" value="spam">Spam</button></form>
              <?php endif; ?>
              <form method="post" data-confirm="Kommentar endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form>
            </div>
            <?php if (!(int) $c['is_owner'] && $c['status'] !== 'spam' && $postUrl !== ''): ?>
              <details class="cm-reply"><summary class="btn btn-sm btn-link">Antworten</summary>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <textarea name="text" rows="3" required maxlength="3000" placeholder="Deine Antwort erscheint direkt unter den Kommentaren."></textarea>
                  <button class="btn btn-sm btn-primary" name="action" value="reply"><?= $c['status'] === 'pending' ? 'Freigeben und antworten' : 'Antwort veröffentlichen' ?></button>
                </form></details>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($pages > 1): ?>
        <nav class="pager"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e(admin_url('plugin', ['slug' => 'kommentare', 'status' => $status, 'pg' => $i])) ?>" class="<?= $i === $pg ? 'is-active' : '' ?>"><?= $i ?></a><?php endfor; ?></nav>
      <?php endif; ?>
    <?php endif; ?>

    <?php if (user_can('manage_settings')): ?>
      <form method="post" class="card narrow-card">
        <?= csrf_field() ?>
        <h2 class="card-title">Einstellungen</h2>
        <label class="check"><input type="checkbox" name="enabled" value="1"<?= bs_cm_opt('enabled') === '1' ? ' checked' : '' ?>><span>Kommentare unter Blog-Beiträgen erlauben</span></label>
        <label class="check"><input type="checkbox" name="moderation" value="1"<?= bs_cm_opt('moderation') === '1' ? ' checked' : '' ?>><span>Jeden Kommentar erst nach meiner Freigabe zeigen <span class="muted">(empfohlen)</span></span></label>
        <label class="check"><input type="checkbox" name="notify" value="1"<?= bs_cm_opt('notify') === '1' ? ' checked' : '' ?>><span>Mir bei neuen Kommentaren eine E-Mail schicken</span></label>
        <div class="form-row">
          <div class="field"><label for="cm-close">Kommentare schließen nach … Tagen</label><input type="number" id="cm-close" name="close_days" min="0" max="3650" value="<?= (int) bs_cm_opt('close_days') ?>"><small>0 = nie schließen</small></div>
          <div class="field"><label for="cm-priv">Link zur Datenschutzerklärung</label><input type="text" id="cm-priv" name="privacy_url" value="<?= e((string) bs_cm_opt('privacy_url')) ?>"></div>
        </div>
        <p class="muted small">Kommentare mit Links warten immer auf deine Freigabe. Offensichtlicher Spam landet automatisch unter „Spam“.</p>
        <div class="form-actions"><button class="btn btn-primary" name="action" value="settings">Speichern</button></div>
      </form>
    <?php endif;
}, 'edit_content');
