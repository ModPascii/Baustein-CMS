<?php
/**
 * Plugin Name: Newsletter
 * Description: Besucher melden sich mit dem Block „Newsletter-Anmeldung“ an und bestätigen per E-Mail (Double-Opt-in). Du schreibst Rundschreiben in der Verwaltung und verschickst sie an alle Abonnenten – mit Abmelde-Link in jeder E-Mail.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

$GLOBALS['BS_NL_FORM'] = [];

/* ---------------------------------------------------------------------------
 * Datenbank und Einstellungen
 * ------------------------------------------------------------------------- */
function bs_nl_install(): void
{
    if (setting('newsletter_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT UNSIGNED' : 'INTEGER';
    $s20 = $my ? 'VARCHAR(20)' : 'TEXT';
    $s190 = $my ? 'VARCHAR(190)' : 'TEXT';
    $s255 = $my ? 'VARCHAR(255)' : 'TEXT';
    $text = $my ? 'MEDIUMTEXT' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {nl_subscribers} ($id, email $s190 NOT NULL, name $s190 NOT NULL DEFAULT '', status $s20 NOT NULL DEFAULT 'pending', source $s255 NOT NULL DEFAULT '', created_at $dt NOT NULL, confirmed_at $dt NULL, unsubscribed_at $dt NULL, mailed_at $dt NULL$end"));
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {nl_issues} ($id, subject $s255 NOT NULL, body $text NOT NULL, status $s20 NOT NULL DEFAULT 'draft', recipients $int NOT NULL DEFAULT 0, sent $int NOT NULL DEFAULT 0, failed $int NOT NULL DEFAULT 0, created_at $dt NOT NULL, updated_at $dt NOT NULL, sent_at $dt NULL$end"));
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {nl_queue} ($id, issue_id $int NOT NULL, subscriber_id $int NOT NULL, status $s20 NOT NULL DEFAULT 'wait', error $s255 NOT NULL DEFAULT '', sent_at $dt NULL$end"));
    foreach ([
        $my ? 'CREATE UNIQUE INDEX idx_nl_email ON {nl_subscribers} (email)' : 'CREATE UNIQUE INDEX IF NOT EXISTS {nl_subscribers}_email ON {nl_subscribers} (email)',
        $my ? 'CREATE INDEX idx_nl_queue ON {nl_queue} (issue_id, status)' : 'CREATE INDEX IF NOT EXISTS {nl_queue}_issue ON {nl_queue} (issue_id, status)',
        $my ? 'CREATE INDEX idx_nl_sent ON {nl_queue} (sent_at)' : 'CREATE INDEX IF NOT EXISTS {nl_queue}_sent ON {nl_queue} (sent_at)',
    ] as $ix) {
        try {
            db()->exec(sql($ix));
        } catch (Throwable $e) {
            // Index gibt es schon
        }
    }
    set_setting('newsletter_db', '1');
}

function bs_nl_opt(string $k): string
{
    $def = [
        'notify' => '0',
        'per_hour' => '0',
        'welcome' => 'Danke! Deine Anmeldung ist bestätigt. Ab jetzt bekommst du unseren Newsletter.',
        'footer' => '',
    ];
    return (string) setting('nl_' . $k, $def[$k] ?? '');
}

/* ---------------------------------------------------------------------------
 * Links zum Bestätigen und Abmelden (signiert, ohne gespeichertes Passwort)
 * ------------------------------------------------------------------------- */
function bs_nl_sig(string $purpose, array $s): string
{
    return substr(hash_hmac('sha256', 'nl|' . $purpose . '|' . (int) $s['id'] . '|' . strtolower((string) $s['email']), site_secret()), 0, 32);
}

function bs_nl_link(string $purpose, array $s): string
{
    return trusted_absolute_url(url($purpose === 'confirm' ? 'newsletter/bestaetigen' : 'newsletter/abmelden', ['id' => (int) $s['id'], 't' => bs_nl_sig($purpose, $s)]));
}

function bs_nl_from_link(string $purpose): ?array
{
    $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
    $t = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
    if ($id <= 0 || !preg_match('/^[a-f0-9]{32}$/', $t)) {
        return null;
    }
    $s = q_one('SELECT * FROM {nl_subscribers} WHERE id = ?', [$id]);
    return $s && hash_equals(bs_nl_sig($purpose, $s), $t) ? $s : null;
}

/* ---------------------------------------------------------------------------
 * An- und Abmelden
 * ------------------------------------------------------------------------- */

/** Neue Anmeldung: Eintrag als „unbestätigt“ anlegen und die Bestätigungs-E-Mail schicken */
function bs_nl_subscribe(string $email, string $name, string $source): void
{
    $s = q_one('SELECT * FROM {nl_subscribers} WHERE email = ?', [$email]);
    if ($s && $s['status'] === 'active') {
        return; // Schon angemeldet. Verraten wir aber nicht – die Meldung ist für alle gleich.
    }
    if (!$s) {
        try {
            $id = db_insert('nl_subscribers', ['email' => $email, 'name' => $name, 'status' => 'pending', 'source' => mb_safe_substr($source, 250), 'created_at' => now()]);
        } catch (Throwable $e) {
            return; // gleichzeitig doppelt abgeschickt
        }
        $s = q_one('SELECT * FROM {nl_subscribers} WHERE id = ?', [$id]);
    } else {
        // Nicht öfter als alle 10 Minuten eine Bestätigung an dieselbe Adresse
        if ($s['mailed_at'] && strtotime((string) $s['mailed_at']) > time() - 600) {
            return;
        }
        db_update('nl_subscribers', ['status' => 'pending', 'name' => $name !== '' ? $name : $s['name'], 'source' => mb_safe_substr($source, 250)], 'id = ?', [$s['id']]);
        $s = q_one('SELECT * FROM {nl_subscribers} WHERE id = ?', [$s['id']]);
    }
    if ($s) {
        bs_nl_send_confirm($s);
    }
}

add_filter('mail_templates', function (array $t) {
    $t['newsletter_bestaetigen'] = [
        'group' => 'Newsletter',
        'label' => 'Anmeldung bestätigen',
        'to' => 'neue Abonnenten',
        'subject' => 'Bitte bestätige deine Newsletter-Anmeldung bei {website}',
        'body' => "Hallo {name},\n\nbitte bestätige deine Anmeldung zum Newsletter von {website}:\n\n{link}\n\n"
            . "Erst nach der Bestätigung bekommst du E-Mails von uns.\nWenn du dich nicht angemeldet hast, ignoriere diese E-Mail einfach. Dann passiert nichts.\n",
        'vars' => ['name' => 'Name (falls angegeben)', 'email' => 'E-Mail-Adresse', 'link' => 'Link zum Bestätigen (Pflicht)'],
        'sample' => ['name' => 'Anna', 'email' => 'anna@example.com', 'link' => 'https://example.com/newsletter/bestaetigen?…'],
        'required' => ['link'],
    ];
    return $t;
});

/** @return true|string */
function bs_nl_send_confirm(array $s)
{
    q('UPDATE {nl_subscribers} SET mailed_at = ? WHERE id = ?', [now(), $s['id']]);
    $name = trim((string) $s['name']);
    $link = bs_nl_link('confirm', $s);
    if (function_exists('mail_template')) {
        [$subject, $body] = mail_template('newsletter_bestaetigen', ['name' => $name, 'email' => (string) $s['email'], 'link' => $link]);
        return send_mail((string) $s['email'], $subject, $body);
    }
    $body = 'Hallo' . ($name !== '' ? ' ' . $name : '') . ",\n\n"
        . 'bitte bestätige deine Anmeldung zum Newsletter von ' . site_name() . ":\n\n"
        . $link . "\n\n"
        . "Erst nach der Bestätigung bekommst du E-Mails von uns.\n"
        . "Wenn du dich nicht angemeldet hast, ignoriere diese E-Mail einfach. Dann passiert nichts.\n";
    return send_mail((string) $s['email'], 'Bitte bestätige deine Newsletter-Anmeldung bei ' . site_name(), $body);
}

function bs_nl_confirm(array $s): void
{
    db_update('nl_subscribers', ['status' => 'active', 'confirmed_at' => now(), 'unsubscribed_at' => null], 'id = ?', [$s['id']]);
    if (bs_nl_opt('notify') === '1' && ($to = site_contact_email()) !== '') {
        $total = (int) q_val("SELECT COUNT(*) FROM {nl_subscribers} WHERE status = 'active'");
        $body = "Neue Anmeldung zum Newsletter:\n\n"
            . 'E-Mail: ' . $s['email'] . "\n"
            . ($s['name'] !== '' ? 'Name: ' . $s['name'] . "\n" : '')
            . ($s['source'] !== '' ? 'Angemeldet über: ' . $s['source'] . "\n" : '')
            . "\nDein Newsletter hat jetzt " . $total . ' Abonnent' . ($total === 1 ? '' : 'en') . ".\n"
            . 'Alle Abonnenten: ' . trusted_absolute_url(admin_url('plugin', ['slug' => 'newsletter'])) . "\n";
        send_mail($to, 'Neue Newsletter-Anmeldung: ' . $s['email'], $body);
    }
}

function bs_nl_unsubscribe(array $s): void
{
    db_update('nl_subscribers', ['status' => 'unsubscribed', 'unsubscribed_at' => now()], 'id = ?', [$s['id']]);
    // Noch nicht verschickte E-Mails an diese Adresse streichen
    q("UPDATE {nl_queue} SET status = 'skipped' WHERE subscriber_id = ? AND status = 'wait'", [$s['id']]);
}

/* ---------------------------------------------------------------------------
 * Rundschreiben zusammenbauen und senden
 * ------------------------------------------------------------------------- */
function bs_nl_personalize(string $text, array $s): string
{
    $name = trim((string) ($s['name'] ?? ''));
    if ($name === '') {
        // „Hallo {name},“ wird zu „Hallo,“
        $text = (string) preg_replace('/[ \t]*\{name\}/u', '', $text);
    }
    return str_replace(['{name}', '{email}'], [$name, (string) ($s['email'] ?? '')], $text);
}

/** @return true|string */
function bs_nl_mail_issue(array $issue, array $s, bool $test = false)
{
    $unsub = $test ? trusted_absolute_url(url('newsletter/abmelden')) : bs_nl_link('unsub', $s);
    $body = rtrim(bs_nl_personalize(str_replace(["\r\n", "\r"], "\n", (string) $issue['body']), $s)) . "\n\n-- \n";
    $footer = trim(bs_nl_opt('footer'));
    if ($footer !== '') {
        $body .= $footer . "\n\n";
    }
    $body .= 'Du bekommst diese E-Mail, weil du dich auf ' . site_name() . " für den Newsletter angemeldet hast.\n"
        . 'Abmelden: ' . $unsub . ($test ? ' (in der Testmail ohne Funktion)' : '') . "\n";
    $subject = bs_nl_personalize((string) $issue['subject'], $s);
    $headers = $test ? [] : ['List-Unsubscribe' => '<' . $unsub . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'];
    return send_mail((string) $s['email'], ($test ? '[Test] ' : '') . $subject, $body, ['headers' => $headers]);
}

function bs_nl_issue_counts(int $issueId): array
{
    $c = ['sent' => 0, 'failed' => 0, 'left' => 0, 'skipped' => 0];
    foreach (q_all('SELECT status, COUNT(*) AS n FROM {nl_queue} WHERE issue_id = ? GROUP BY status', [$issueId]) as $r) {
        if ($r['status'] === 'wait' || $r['status'] === 'busy') {
            $c['left'] += (int) $r['n'];
        } elseif (isset($c[$r['status']])) {
            $c[$r['status']] = (int) $r['n'];
        }
    }
    return $c;
}

/** Einen Schwung E-Mails verschicken (wird von der Verwaltung wiederholt aufgerufen) */
function bs_nl_send_step(int $issueId): array
{
    $issue = q_one('SELECT * FROM {nl_issues} WHERE id = ?', [$issueId]);
    if (!$issue) {
        return ['done' => true, 'error' => 'Dieses Rundschreiben gibt es nicht mehr.'];
    }
    $out = function (array $extra = []) use ($issueId, $issue): array {
        $c = bs_nl_issue_counts($issueId);
        db_update('nl_issues', ['sent' => $c['sent'], 'failed' => $c['failed']], 'id = ?', [$issueId]);
        $done = $c['left'] === 0;
        if ($done && $issue['status'] === 'sending') {
            db_update('nl_issues', ['status' => 'sent', 'sent_at' => now()], 'id = ?', [$issueId]);
        }
        return $c + ['total' => (int) $issue['recipients'], 'done' => $done] + $extra;
    };
    if ($issue['status'] !== 'sending') {
        return $out();
    }
    @set_time_limit(120);
    // Hängengebliebene Einträge (abgebrochener Aufruf) nach 10 Minuten wieder freigeben
    q("UPDATE {nl_queue} SET status = 'wait' WHERE issue_id = ? AND status = 'busy' AND sent_at < ?", [$issueId, date('Y-m-d H:i:s', time() - 600)]);

    $batch = 8;
    $limit = (int) bs_nl_opt('per_hour');
    if ($limit > 0) {
        $since = date('Y-m-d H:i:s', time() - 3600);
        $room = $limit - (int) q_val("SELECT COUNT(*) FROM {nl_queue} WHERE sent_at > ? AND status IN ('sent', 'failed', 'busy')", [$since]);
        if ($room <= 0) {
            $oldest = (string) q_val("SELECT MIN(sent_at) FROM {nl_queue} WHERE sent_at > ? AND status IN ('sent', 'failed', 'busy')", [$since]);
            $wait = max(30, (strtotime($oldest) ?: time()) + 3600 - time() + 5);
            return $out(['wait' => $wait]);
        }
        $batch = min($batch, $room);
    }

    $rows = q_all("SELECT id, subscriber_id FROM {nl_queue} WHERE issue_id = ? AND status = 'wait' ORDER BY id LIMIT " . (int) $batch, [$issueId]);
    $tried = 0;
    $failed = 0;
    $lastError = '';
    foreach ($rows as $r) {
        // Eintrag für diesen Aufruf reservieren (verhindert doppelten Versand aus zwei Fenstern)
        if (q("UPDATE {nl_queue} SET status = 'busy', sent_at = ? WHERE id = ? AND status = 'wait'", [now(), $r['id']])->rowCount() !== 1) {
            continue;
        }
        $s = q_one('SELECT * FROM {nl_subscribers} WHERE id = ?', [$r['subscriber_id']]);
        if (!$s || $s['status'] !== 'active') {
            q("UPDATE {nl_queue} SET status = 'skipped' WHERE id = ?", [$r['id']]);
            continue;
        }
        $tried++;
        $res = bs_nl_mail_issue($issue, $s);
        if ($res === true) {
            q("UPDATE {nl_queue} SET status = 'sent', sent_at = ? WHERE id = ?", [now(), $r['id']]);
        } else {
            $failed++;
            $lastError = (string) $res;
            q("UPDATE {nl_queue} SET status = 'failed', error = ?, sent_at = ? WHERE id = ?", [mb_safe_substr($lastError, 250), now(), $r['id']]);
        }
    }
    // Klappt gar nichts (z. B. falsches SMTP-Passwort), lieber anhalten statt alle Adressen durchzuprobieren
    if ($tried >= 3 && $failed === $tried) {
        return $out(['error' => $lastError]);
    }
    return $out();
}

/* ---------------------------------------------------------------------------
 * Block „Newsletter-Anmeldung“
 * ------------------------------------------------------------------------- */
register_block('newsletter', [
    'label' => 'Newsletter-Anmeldung',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/><path d="M16 17.5h4M18 15.5v4" stroke-width="1.6"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Anmeldeformular mit Bestätigung per E-Mail',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift', 'default' => 'Newsletter abonnieren', 'summary' => true],
        ['name' => 'text', 'type' => 'textarea', 'label' => 'Text (optional)', 'rows' => 2, 'default' => 'Neuigkeiten, Angebote und Termine – etwa einmal im Monat. Abmelden kannst du dich jederzeit.'],
        ['name' => 'button_text', 'type' => 'text', 'label' => 'Text auf dem Button', 'default' => 'Anmelden', 'half' => true],
        ['name' => 'style', 'type' => 'select', 'label' => 'Aussehen', 'default' => 'box', 'half' => true, 'options' => ['box' => 'Als farbiger Kasten', 'plain' => 'Schlicht']],
        ['name' => 'show_name', 'type' => 'checkbox', 'label' => 'Feld „Vorname“ anzeigen', 'default' => false, 'half' => true,
            'help' => 'Dann kannst du im Newsletter mit {name} persönlich grüßen.'],
        ['name' => 'privacy', 'type' => 'checkbox', 'label' => 'Zustimmung zum Datenschutz abfragen', 'default' => true, 'half' => true],
        ['name' => 'privacy_url', 'type' => 'url', 'label' => 'Link zur Datenschutzerklärung', 'default' => '/datenschutz'],
        ['name' => 'success', 'type' => 'textarea', 'label' => 'Text nach dem Absenden', 'rows' => 2,
            'default' => 'Fast geschafft! Wir haben dir eine E-Mail geschickt. Bitte klicke auf den Link darin, um deine Anmeldung zu bestätigen.'],
    ],
    'render' => 'bs_nl_render_block',
]);

function bs_nl_render_block(array $d, array $b): string
{
    static $css = false;
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? ''));
    $current = page_info('post');
    $postId = (int) ($GLOBALS['BS_RENDER_POST'] ?? ($current['id'] ?? 0));
    $anchor = 'nl-' . $bid;
    $box = bd_choice($d, 'style', ['box', 'plain'], 'box') === 'box';

    $h = '';
    if (!$css) {
        $css = true;
        $h .= '<style>
.bs-nl{scroll-margin-top:calc(var(--header-h,70px) + 1.5rem)}
.bs-nl.is-box{background:color-mix(in srgb,var(--accent) 7%,var(--surface,#fff));border:1px solid color-mix(in srgb,var(--accent) 22%,var(--border));border-radius:var(--radius);padding:clamp(1.3rem,3.5vw,2.1rem)}
.bs-nl-title{margin:0 0 .35rem}
.bs-nl-text{color:var(--muted);margin:0 0 1.1rem}
.bs-nl .cf{gap:.85rem}
.bs-nl-row{display:flex;flex-wrap:wrap;gap:.6rem;align-items:flex-end}
.bs-nl-row .cf-field{flex:1 1 220px;margin:0}
.bs-nl-row .cf-field.is-name{flex:1 1 150px}
.bs-nl-row .cf-field input{height:3.1rem;padding-block:0}
.bs-nl-row .btn{flex:0 0 auto;height:3.1rem;padding-block:0}
.bs-nl .cf-check{font-size:.86rem}
.bs-nl .cf-success{margin:0}
.bg-accent .bs-nl.is-box,.bg-dark .bs-nl.is-box{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.28)}
.bg-accent .bs-nl-text,.bg-dark .bs-nl-text,.bg-accent .bs-nl .cf-check,.bg-dark .bs-nl .cf-check{color:inherit;opacity:.85}
@media (max-width:520px){.bs-nl-row .btn{width:100%}}
</style>';
    }
    $h .= '<div class="bs-nl' . ($box ? ' is-box' : '') . '" id="' . e($anchor) . '">';
    $title = trim((string) bd($d, 'title'));
    $text = trim((string) bd($d, 'text'));
    if ($title !== '') {
        $h .= '<h2 class="bs-nl-title">' . e($title) . '</h2>';
    }
    if (($_GET['newsletter'] ?? '') === $bid) {
        $msg = trim((string) bd($d, 'success')) ?: 'Fast geschafft! Bitte bestätige deine Anmeldung über den Link in der E-Mail, die wir dir gerade geschickt haben.';
        return $h . '<div class="cf-success" role="status"><span aria-hidden="true">✓</span><p>' . nl2br(e($msg)) . '</p></div></div>';
    }
    if ($text !== '') {
        $h .= '<p class="bs-nl-text">' . nl2br(e($text)) . '</p>';
    }
    $state = $GLOBALS['BS_NL_FORM'][$bid] ?? ['errors' => [], 'values' => []];
    $v = $state['values'];
    if ($state['errors']) {
        $h .= '<div class="cf-errors" role="alert"><ul style="margin:0">';
        foreach ($state['errors'] as $err) {
            $h .= '<li>' . e($err) . '</li>';
        }
        $h .= '</ul></div>';
    }
    $preview = !empty($GLOBALS['BS_PREVIEW']) || $postId === 0;
    if ($preview) {
        $h .= '<p class="cf-note">Hinweis: In der Vorschau kann das Formular nicht abgeschickt werden.</p>';
    }
    $id = function (string $f) use ($bid): string {
        return 'nl-' . $bid . '-' . $f;
    };
    $h .= '<form method="post" action="#' . e($anchor) . '" class="cf">'
        . '<input type="hidden" name="bs_form" value="newsletter">'
        . '<input type="hidden" name="bs_block" value="' . e($bid) . '">'
        . '<input type="hidden" name="bs_post" value="' . $postId . '">'
        . '<input type="hidden" name="bs_ts" value="' . e(form_token()) . '">'
        . '<div class="cf-hp" aria-hidden="true"><label for="' . $id('web') . '">Bitte leer lassen</label>'
        . '<input type="text" id="' . $id('web') . '" name="website" value="" tabindex="-1" autocomplete="off"></div>'
        . '<div class="bs-nl-row">';
    if (bd_bool($d, 'show_name')) {
        $h .= '<div class="cf-field is-name"><label for="' . $id('name') . '">Vorname (optional)</label><input type="text" id="' . $id('name') . '" name="nl_name" value="' . e((string) ($v['name'] ?? '')) . '" maxlength="100" autocomplete="given-name"></div>';
    }
    $h .= '<div class="cf-field"><label for="' . $id('email') . '">E-Mail-Adresse</label><input type="email" id="' . $id('email') . '" name="nl_email" value="' . e((string) ($v['email'] ?? '')) . '" required maxlength="190" autocomplete="email" placeholder="name@beispiel.de"></div>'
        . '<button type="submit" class="btn btn-primary"' . ($preview ? ' disabled' : '') . '>' . e(trim((string) bd($d, 'button_text', 'Anmelden')) ?: 'Anmelden') . '</button>'
        . '</div>';
    if (bd_bool($d, 'privacy', true)) {
        $purl = resolve_link((string) bd($d, 'privacy_url', '/datenschutz'));
        $link = $purl !== '' ? '<a href="' . e($purl) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung';
        $h .= '<label class="cf-check"><input type="checkbox" name="nl_privacy" value="1" required' . (!empty($v['privacy']) ? ' checked' : '') . '>'
            . '<span>Ich möchte den Newsletter erhalten und habe die ' . $link . ' gelesen. Die Einwilligung kann ich jederzeit über den Link in jeder E-Mail widerrufen.</span></label>';
    }
    return $h . '</form></div>';
}

/* Formular abgeschickt ------------------------------------------------------- */
add_action('before_route', function () {
    if (!is_post() || ($_POST['bs_form'] ?? '') !== 'newsletter') {
        return;
    }
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($_POST['bs_block'] ?? ''));
    $post = get_post_by_id((int) ($_POST['bs_post'] ?? 0));
    if ($bid === '' || !$post || $post['status'] !== 'published') {
        return;
    }
    $block = null;
    walk_blocks(post_blocks($post), function ($b) use ($bid, &$block) {
        if (($b['id'] ?? '') === $bid && ($b['type'] ?? '') === 'newsletter') {
            $block = $b;
        }
    });
    if (!$block) {
        return;
    }
    bs_nl_install();
    $d = is_array($block['data'] ?? null) ? $block['data'] : [];
    $email = strtolower(mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST['nl_email'] ?? ''))), 190));
    $name = bd_bool($d, 'show_name') ? mb_safe_substr(trim(str_replace(["\0", "\r", "\n"], '', (string) ($_POST['nl_name'] ?? ''))), 100) : '';
    $privacy = !empty($_POST['nl_privacy']);
    $successUrl = current_url_with(['newsletter' => $bid], ['newsletter']) . '#nl-' . $bid;

    // Spam-Erkennung: Bots bekommen scheinbar eine Erfolgsmeldung
    $age = form_token_age((string) ($_POST['bs_ts'] ?? ''));
    if (trim((string) ($_POST['website'] ?? '')) !== '' || ($age >= 0 && $age < 3)) {
        header('Location: ' . $successUrl, true, 303);
        exit;
    }
    $errors = [];
    if ($age < 0) {
        $errors[] = 'Das Formular war zu lange geöffnet. Bitte sende es noch einmal ab.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an.';
    }
    if (bd_bool($d, 'privacy', true) && !$privacy) {
        $errors[] = 'Bitte bestätige, dass du den Newsletter erhalten möchtest.';
    }
    if (!$errors && rate_limit_exceeded('newsletter', 5, 10)) {
        $errors[] = 'Gerade kamen sehr viele Anmeldungen von deinem Anschluss. Bitte versuche es in ein paar Minuten noch einmal.';
    }
    if ($errors) {
        $GLOBALS['BS_NL_FORM'][$bid] = ['errors' => $errors, 'values' => ['email' => $email, 'name' => $name, 'privacy' => $privacy]];
        return;
    }
    rate_limit_hit('newsletter');
    $source = $post['type'] === 'section' ? '' : (string) $post['title'];
    bs_nl_subscribe($email, $name, $source !== '' ? 'Seite „' . $source . '“' : 'Website');
    header('Location: ' . $successUrl, true, 303);
    exit;
});

/* ---------------------------------------------------------------------------
 * Seiten „Anmeldung bestätigen“ und „Abmelden“
 * ------------------------------------------------------------------------- */
function bs_nl_page(string $title, string $html): void
{
    $GLOBALS['BS_NO_CACHE'] = true;
    header('Cache-Control: private, no-store');
    $fake = ['id' => 0, 'type' => 'page', 'title' => $title, 'slug' => 'newsletter', 'content' => '[]', 'excerpt' => '', 'meta_description' => '',
        'featured_image' => '', 'template' => 'default', 'status' => 'published', 'parent_id' => null, 'created_at' => now(), 'updated_at' => now(), 'published_at' => now()];
    set_page(['title' => $title, 'description' => '', 'post' => $fake, 'noindex' => true, 'body_class' => ['page', 'newsletter-page']]);
    $style = '<style>.bs-nl-page{max-width:560px}.bs-nl-page p{margin:0 0 1rem}.bs-nl-page .btn-row{margin-top:1.4rem}</style>';
    render_page('page', ['post' => $fake, 'blocks_html' => '<section class="blk"><div class="blk-inner w-narrow">' . $style . '<div class="bs-nl-page">' . $html . '</div></div></section>', 'is_preview' => false, 'breadcrumbs' => []]);
}

add_filter('custom_route', function ($handled, $route) {
    if ($handled || ($route !== 'newsletter/bestaetigen' && $route !== 'newsletter/abmelden')) {
        return $handled;
    }
    bs_nl_install();
    $confirm = $route === 'newsletter/bestaetigen';
    $s = bs_nl_from_link($confirm ? 'confirm' : 'unsub');
    $home = '<p class="btn-row"><a class="btn btn-outline" href="' . e(url('')) . '">Zur Startseite</a></p>';

    // „Abmelden“-Knopf im E-Mail-Programm (RFC 8058): kommt als POST ohne Formular
    if (!$confirm && is_post() && ($_POST['List-Unsubscribe'] ?? '') === 'One-Click') {
        $GLOBALS['BS_NO_CACHE'] = true;
        if ($s && $s['status'] !== 'unsubscribed') {
            bs_nl_unsubscribe($s);
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo $s ? 'Abgemeldet.' : 'Link ungültig.';
        return true;
    }
    if (!$s) {
        bs_nl_page($confirm ? 'Newsletter-Anmeldung' : 'Newsletter abbestellen',
            '<p>Dieser Link funktioniert leider nicht. Bitte kopiere ihn vollständig aus der E-Mail in die Adresszeile deines Browsers.</p>'
            . ($confirm ? '<p>Oder melde dich einfach noch einmal an. Du bekommst dann eine neue E-Mail.</p>' : '') . $home);
        return true;
    }
    $form = function (string $text, string $button) use ($s, $confirm): string {
        return '<p>' . $text . '</p><form method="post" class="btn-row">'
            . '<input type="hidden" name="id" value="' . (int) $s['id'] . '"><input type="hidden" name="t" value="' . e(bs_nl_sig($confirm ? 'confirm' : 'unsub', $s)) . '">'
            . '<button type="submit" class="btn btn-primary">' . e($button) . '</button></form>';
    };
    $email = '<strong>' . e((string) $s['email']) . '</strong>';
    if ($confirm) {
        if ($s['status'] === 'active') {
            bs_nl_page('Anmeldung bestätigt', '<p>Deine Anmeldung für ' . $email . ' ist schon bestätigt. Danke!</p>' . $home);
        } elseif (is_post()) {
            bs_nl_confirm($s);
            bs_nl_page('Anmeldung bestätigt', '<p>' . nl2br(e(bs_nl_opt('welcome'))) . '</p>' . $home);
        } else {
            bs_nl_page('Anmeldung bestätigen', $form('Fast geschafft! Bitte bestätige mit einem Klick, dass ' . $email . ' den Newsletter von ' . e(site_name()) . ' erhalten möchte.', 'Anmeldung bestätigen'));
        }
    } else {
        if ($s['status'] === 'unsubscribed') {
            bs_nl_page('Newsletter abbestellt', '<p>Die Adresse ' . $email . ' ist bereits abgemeldet. Du bekommst keinen Newsletter mehr.</p>' . $home);
        } elseif (is_post()) {
            bs_nl_unsubscribe($s);
            bs_nl_page('Newsletter abbestellt', '<p>Du bist abgemeldet. An ' . $email . ' schicken wir keinen Newsletter mehr.</p><p>Schade, dass du gehst. Du kannst dich jederzeit wieder anmelden.</p>' . $home);
        } else {
            bs_nl_page('Newsletter abbestellen', $form('Möchtest du den Newsletter für ' . $email . ' abbestellen?', 'Ja, abmelden'));
        }
    }
    return true;
});

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */

/** „max@example.com“, „max@example.com, Max“ oder „Max <max@example.com>“ */
function bs_nl_parse_line(string $line): ?array
{
    $line = trim($line);
    if ($line === '') {
        return null;
    }
    if (preg_match('/^(.*?)<([^>]+)>\s*$/u', $line, $m)) {
        $email = trim($m[2]);
        $name = trim($m[1], " \t\"'");
    } else {
        $parts = preg_split('/\s*[,;\t]\s*/u', $line, 2);
        $email = trim((string) $parts[0]);
        $name = trim((string) ($parts[1] ?? ''), " \t\"'");
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) && isset($parts[1]) && filter_var(trim($parts[1]), FILTER_VALIDATE_EMAIL)) {
            [$email, $name] = [trim($parts[1]), trim((string) $parts[0], " \t\"'")];
        }
    }
    $email = strtolower($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        return null;
    }
    return ['email' => $email, 'name' => mb_safe_substr($name, 100)];
}

function bs_nl_badge(string $status): string
{
    $map = [
        'active' => ['badge-published', 'Aktiv'],
        'pending' => ['badge-scheduled', 'Unbestätigt'],
        'unsubscribed' => ['badge-draft', 'Abgemeldet'],
        'draft' => ['badge-draft', 'Entwurf'],
        'sending' => ['badge-scheduled', 'Wird verschickt'],
        'sent' => ['badge-published', 'Verschickt'],
    ];
    [$cls, $label] = $map[$status] ?? ['', $status];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

add_admin_page('newsletter', 'Newsletter', function () {
    bs_nl_install();
    $base = admin_url('plugin', ['slug' => 'newsletter']);
    $tab = (string) ($_GET['tab'] ?? '');
    if (!in_array($tab, ['abonnenten', 'schreiben', 'ausgaben', 'einstellungen'], true)) {
        $tab = 'abonnenten';
    }
    $me = current_user();

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');

        // Versand in kleinen Schritten (wird von der Fortschrittsanzeige aufgerufen)
        if ($action === 'send_step') {
            json_response(bs_nl_send_step((int) ($_POST['id'] ?? 0)));
        }

        if ($action === 'export') {
            $rows = q_all('SELECT * FROM {nl_subscribers} ' . (($_POST['which'] ?? '') === 'all' ? '' : "WHERE status = 'active' ") . 'ORDER BY email');
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="newsletter-abonnenten-' . date('Y-m-d') . '.csv"');
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['E-Mail', 'Name', 'Status', 'Angemeldet am', 'Bestätigt am', 'Abgemeldet am', 'Herkunft'], ';', '"', '');
            $labels = ['active' => 'aktiv', 'pending' => 'unbestätigt', 'unsubscribed' => 'abgemeldet'];
            // Eingaben von Besuchern dürfen in Excel nicht als Formel starten
            $cell = function ($v): string {
                $v = (string) $v;
                return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
            };
            foreach ($rows as $r) {
                fputcsv($f, array_map($cell, [$r['email'], $r['name'], $labels[$r['status']] ?? $r['status'], $r['created_at'], (string) $r['confirmed_at'], (string) $r['unsubscribed_at'], $r['source']]), ';', '"', '');
            }
            fclose($f);
            exit;
        }

        if ($action === 'delete_sub') {
            $id = (int) ($_POST['id'] ?? 0);
            q('DELETE FROM {nl_queue} WHERE subscriber_id = ? AND status = ?', [$id, 'wait']);
            q('DELETE FROM {nl_subscribers} WHERE id = ?', [$id]);
            flash('success', 'Abonnent gelöscht.');
            redirect($base . '&status=' . rawurlencode((string) ($_POST['status'] ?? '')));
        }

        if ($action === 'resend') {
            $s = q_one('SELECT * FROM {nl_subscribers} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            if ($s && $s['status'] === 'pending') {
                $res = bs_nl_send_confirm($s);
                $res === true ? flash('success', 'Bestätigungs-E-Mail an ' . $s['email'] . ' verschickt.') : flash('error', 'Die E-Mail konnte nicht verschickt werden: ' . $res);
            }
            redirect($base . '&status=pending');
        }

        if ($action === 'cleanup') {
            $n = (int) q_val("SELECT COUNT(*) FROM {nl_subscribers} WHERE status = 'unsubscribed' OR (status = 'pending' AND created_at < ?)", [date('Y-m-d H:i:s', time() - 30 * 86400)]);
            q("DELETE FROM {nl_subscribers} WHERE status = 'unsubscribed' OR (status = 'pending' AND created_at < ?)", [date('Y-m-d H:i:s', time() - 30 * 86400)]);
            flash('success', $n === 1 ? '1 Eintrag gelöscht.' : $n . ' Einträge gelöscht.');
            redirect($base);
        }

        if ($action === 'add') {
            $mode = ($_POST['mode'] ?? '') === 'direct' ? 'direct' : 'confirm';
            if ($mode === 'direct' && empty($_POST['consent'])) {
                flash('error', 'Bitte bestätige, dass die Personen zugestimmt haben – oder wähle „Bestätigungs-E-Mail schicken“.');
                redirect($base . '&neu=1');
            }
            $lines = preg_split('/\r\n|\r|\n/', (string) ($_POST['emails'] ?? '')) ?: [];
            $added = 0;
            $skipped = 0;
            $invalid = 0;
            $mailed = 0;
            foreach (array_slice($lines, 0, 5000) as $line) {
                if (trim($line) === '') {
                    continue;
                }
                $p = bs_nl_parse_line($line);
                if (!$p) {
                    $invalid++;
                    continue;
                }
                $s = q_one('SELECT * FROM {nl_subscribers} WHERE email = ?', [$p['email']]);
                if ($mode === 'direct') {
                    if ($s && $s['status'] === 'active') {
                        $skipped++;
                        continue;
                    }
                    if ($s) {
                        db_update('nl_subscribers', ['status' => 'active', 'confirmed_at' => now(), 'unsubscribed_at' => null, 'name' => $p['name'] !== '' ? $p['name'] : $s['name'], 'source' => 'Von Hand eingetragen'], 'id = ?', [$s['id']]);
                    } else {
                        db_insert('nl_subscribers', ['email' => $p['email'], 'name' => $p['name'], 'status' => 'active', 'source' => 'Von Hand eingetragen', 'created_at' => now(), 'confirmed_at' => now()]);
                    }
                    $added++;
                } else {
                    if ($s && $s['status'] === 'active') {
                        $skipped++;
                        continue;
                    }
                    if ($mailed >= 20) {
                        $skipped++;
                        continue;
                    }
                    if (!$s) {
                        $id = db_insert('nl_subscribers', ['email' => $p['email'], 'name' => $p['name'], 'status' => 'pending', 'source' => 'Von Hand eingeladen', 'created_at' => now()]);
                        $s = q_one('SELECT * FROM {nl_subscribers} WHERE id = ?', [$id]);
                    } else {
                        db_update('nl_subscribers', ['status' => 'pending', 'name' => $p['name'] !== '' ? $p['name'] : $s['name']], 'id = ?', [$s['id']]);
                        $s = q_one('SELECT * FROM {nl_subscribers} WHERE id = ?', [$s['id']]);
                    }
                    bs_nl_send_confirm($s);
                    $mailed++;
                    $added++;
                }
            }
            $msg = $mode === 'direct' ? $added . ' Adresse' . ($added === 1 ? '' : 'n') . ' eingetragen.' : 'Bestätigungs-E-Mail an ' . $added . ' Adresse' . ($added === 1 ? '' : 'n') . ' verschickt.';
            if ($skipped) {
                $msg .= ' ' . $skipped . ' übersprungen' . ($mode === 'confirm' && $mailed >= 20 ? ' (schon angemeldet oder mehr als 20 auf einmal)' : ' (schon angemeldet)') . '.';
            }
            if ($invalid) {
                $msg .= ' ' . $invalid . ' Zeile' . ($invalid === 1 ? '' : 'n') . ' ohne gültige E-Mail-Adresse.';
            }
            flash($added ? 'success' : 'error', $msg);
            redirect($base . ($mode === 'direct' ? '' : '&status=pending'));
        }

        if (in_array($action, ['save_issue', 'test_issue', 'send_issue'], true)) {
            $id = (int) ($_POST['id'] ?? 0);
            $subject = mb_safe_substr(trim(str_replace(["\0", "\r", "\n"], '', (string) ($_POST['subject'] ?? ''))), 200);
            $body = mb_safe_substr(rtrim(str_replace("\0", '', (string) ($_POST['body'] ?? ''))), 100000);
            $existing = $id ? q_one('SELECT * FROM {nl_issues} WHERE id = ?', [$id]) : null;
            if ($existing && $existing['status'] !== 'draft') {
                flash('error', 'Dieses Rundschreiben wurde schon verschickt und kann nicht mehr geändert werden.');
                redirect($base . '&tab=ausgaben');
            }
            if ($subject === '' || trim($body) === '') {
                $GLOBALS['BS_NL_DRAFT'] = ['id' => $id, 'subject' => $subject, 'body' => $body];
                $GLOBALS['BS_NL_ERR'] = 'Bitte fülle Betreff und Text aus.';
            } else {
                if ($existing) {
                    db_update('nl_issues', ['subject' => $subject, 'body' => $body, 'updated_at' => now()], 'id = ?', [$id]);
                } else {
                    $id = db_insert('nl_issues', ['subject' => $subject, 'body' => $body, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
                }
                if ($action === 'save_issue') {
                    flash('success', 'Entwurf gespeichert.');
                    redirect($base . '&tab=schreiben&id=' . $id);
                }
                if ($action === 'test_issue') {
                    $to = trim((string) ($_POST['test_to'] ?? ''));
                    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                        flash('error', 'Bitte gib eine gültige Adresse für die Testmail an. Der Entwurf ist gespeichert.');
                    } else {
                        $res = bs_nl_mail_issue(['subject' => $subject, 'body' => $body], ['id' => 0, 'email' => $to, 'name' => user_name($me)], true);
                        $res === true ? flash('success', 'Testmail an ' . $to . ' verschickt. Der Entwurf ist gespeichert.') : flash('error', 'Die Testmail konnte nicht verschickt werden: ' . $res);
                    }
                    redirect($base . '&tab=schreiben&id=' . $id);
                }
                // Versand starten: Warteschlange für alle aktiven Abonnenten anlegen
                $n = (int) q_val("SELECT COUNT(*) FROM {nl_subscribers} WHERE status = 'active'");
                if ($n === 0) {
                    flash('error', 'Es gibt noch keine bestätigten Abonnenten. Der Entwurf ist gespeichert.');
                    redirect($base . '&tab=schreiben&id=' . $id);
                }
                if (q("UPDATE {nl_issues} SET status = 'sending', recipients = ?, sent = 0, failed = 0 WHERE id = ? AND status = 'draft'", [$n, $id])->rowCount() === 1) {
                    q("INSERT INTO {nl_queue} (issue_id, subscriber_id, status, error) SELECT ?, id, 'wait', '' FROM {nl_subscribers} WHERE status = 'active'", [$id]);
                }
                redirect($base . '&tab=ausgaben&id=' . $id);
            }
        }

        if ($action === 'retry_failed') {
            $id = (int) ($_POST['id'] ?? 0);
            $n = q("UPDATE {nl_queue} SET status = 'wait', error = '' WHERE issue_id = ? AND status = 'failed'", [$id])->rowCount();
            if ($n > 0) {
                q("UPDATE {nl_issues} SET status = 'sending' WHERE id = ?", [$id]);
            }
            redirect($base . '&tab=ausgaben&id=' . $id);
        }

        if ($action === 'stop_issue') {
            $id = (int) ($_POST['id'] ?? 0);
            $n = q("UPDATE {nl_queue} SET status = 'skipped' WHERE issue_id = ? AND status = 'wait'", [$id])->rowCount();
            q("UPDATE {nl_issues} SET status = 'sent', sent_at = ? WHERE id = ? AND status = 'sending'", [now(), $id]);
            flash('success', 'Versand beendet. ' . $n . ' E-Mail' . ($n === 1 ? '' : 's') . ' wurde' . ($n === 1 ? '' : 'n') . ' nicht mehr verschickt.');
            redirect($base . '&tab=ausgaben&id=' . $id);
        }

        if ($action === 'delete_issue') {
            $id = (int) ($_POST['id'] ?? 0);
            q('DELETE FROM {nl_queue} WHERE issue_id = ?', [$id]);
            q('DELETE FROM {nl_issues} WHERE id = ?', [$id]);
            flash('success', 'Rundschreiben gelöscht.');
            redirect($base . '&tab=ausgaben');
        }

        if ($action === 'settings') {
            set_setting('nl_notify', !empty($_POST['notify']) ? '1' : '0');
            set_setting('nl_per_hour', (string) max(0, min(100000, (int) ($_POST['per_hour'] ?? 0))));
            set_setting('nl_welcome', mb_safe_substr(trim((string) ($_POST['welcome'] ?? '')), 2000) ?: 'Danke! Deine Anmeldung ist bestätigt.');
            set_setting('nl_footer', mb_safe_substr(trim((string) ($_POST['footer'] ?? '')), 2000));
            flash('success', 'Einstellungen gespeichert.');
            redirect($base . '&tab=einstellungen');
        }
    }

    $counts = ['active' => 0, 'pending' => 0, 'unsubscribed' => 0];
    foreach (q_all('SELECT status, COUNT(*) AS n FROM {nl_subscribers} GROUP BY status') as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    $nIssues = (int) q_val('SELECT COUNT(*) FROM {nl_issues}');
    $tabUrl = function (string $t, array $extra = []) use ($base): string {
        return $base . ($t !== 'abonnenten' ? '&tab=' . $t : '') . ($extra ? '&' . http_build_query($extra) : '');
    };
    ?>
    <style>
      .nl-progress { height: 10px; border-radius: 99px; background: var(--chip, #eceef3); overflow: hidden; margin: 6px 0 10px; }
      .nl-progress span { display: block; height: 100%; background: var(--primary); border-radius: 99px; transition: width .4s; }
      .nl-mail { white-space: pre-wrap; font: 14px/1.6 var(--font); background: var(--surface-2, #fafbfc); border: 1px solid var(--border); border-radius: 10px; padding: 16px 18px; margin: 0; max-height: 520px; overflow: auto; }
      .nl-body { font: 14px/1.6 ui-monospace, Consolas, monospace; min-height: 340px; }
      .nl-help code { background: var(--chip, #eef0f4); padding: 1px 5px; border-radius: 4px; }
      .nl-add textarea { font: 13px/1.5 ui-monospace, Consolas, monospace; }
      .nl-actions-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
      .nl-actions-row .field { margin: 0; flex: 1 1 220px; }
    </style>
    <div class="toolbar">
      <nav class="tabs">
        <a href="<?= e($tabUrl('abonnenten')) ?>" class="<?= $tab === 'abonnenten' ? 'is-active' : '' ?>">Abonnenten <span><?= $counts['active'] ?></span></a>
        <a href="<?= e($tabUrl('schreiben')) ?>" class="<?= $tab === 'schreiben' ? 'is-active' : '' ?>">Neues Rundschreiben</a>
        <a href="<?= e($tabUrl('ausgaben')) ?>" class="<?= $tab === 'ausgaben' ? 'is-active' : '' ?>">Verschickt &amp; Entwürfe <span><?= $nIssues ?></span></a>
        <a href="<?= e($tabUrl('einstellungen')) ?>" class="<?= $tab === 'einstellungen' ? 'is-active' : '' ?>">Einstellungen</a>
      </nav>
    </div>
    <?php

    /* Abonnenten ------------------------------------------------------------ */
    if ($tab === 'abonnenten') {
        $status = (string) ($_GET['status'] ?? 'active');
        if (!isset($counts[$status])) {
            $status = 'active';
        }
        $search = mb_safe_substr(trim((string) ($_GET['q'] ?? '')), 100);
        $where = 'status = ?';
        $params = [$status];
        if ($search !== '') {
            $where .= ' AND (email LIKE ? OR name LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        $per = 100;
        $total = (int) q_val('SELECT COUNT(*) FROM {nl_subscribers} WHERE ' . $where, $params);
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($pages, (int) ($_GET['seite'] ?? 1)));
        $rows = q_all('SELECT * FROM {nl_subscribers} WHERE ' . $where . ' ORDER BY ' . ($status === 'active' ? 'confirmed_at' : 'created_at') . ' DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
        $labels = ['active' => 'Aktiv', 'pending' => 'Unbestätigt', 'unsubscribed' => 'Abgemeldet'];
        ?>
        <div class="toolbar">
          <nav class="tabs">
            <?php foreach ($labels as $k => $l): ?>
              <a href="<?= e($base . '&status=' . $k) ?>" class="<?= $status === $k ? 'is-active' : '' ?>"><?= e($l) ?> <span><?= $counts[$k] ?></span></a>
            <?php endforeach; ?>
          </nav>
          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <form method="get" class="search">
              <input type="hidden" name="p" value="plugin"><input type="hidden" name="slug" value="newsletter"><input type="hidden" name="status" value="<?= e($status) ?>">
              <input type="search" name="q" value="<?= e($search) ?>" placeholder="E-Mail oder Name suchen …">
            </form>
            <a class="btn btn-primary" href="<?= e($base . '&neu=1#nl-add') ?>">+ Abonnenten hinzufügen</a>
          </div>
        </div>
        <?php if ($status === 'pending' && $counts['pending']): ?>
          <p class="intro-text muted">Diese Personen haben sich angemeldet, aber noch nicht auf den Link in der Bestätigungs-E-Mail geklickt. Sie bekommen keinen Newsletter, bis sie bestätigen.</p>
        <?php endif; ?>
        <?php if (!$rows): ?>
          <div class="card empty">
            <div class="empty-icon"><?= admin_icon('mail') ?></div>
            <?php if ($search !== ''): ?>
              <h2>Nichts gefunden</h2><p class="muted">Keine Einträge zu „<?= e($search) ?>“.</p>
            <?php elseif ($status === 'active'): ?>
              <h2>Noch keine Abonnenten</h2>
              <p class="muted">Füge auf einer Seite den Block <strong>„Newsletter-Anmeldung“</strong> ein (unter „Erweiterungen“). Wer sich dort anmeldet und den Link in der E-Mail bestätigt, erscheint hier.</p>
            <?php else: ?>
              <h2>Keine Einträge</h2>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="card table-card">
            <table class="table">
              <thead><tr><th>E-Mail</th><th><?= $status === 'unsubscribed' ? 'Abgemeldet am' : ($status === 'active' ? 'Bestätigt am' : 'Angemeldet am') ?></th><th>Herkunft</th><th class="col-actions"></th></tr></thead>
              <tbody>
              <?php foreach ($rows as $r):
                  $date = $status === 'unsubscribed' ? $r['unsubscribed_at'] : ($status === 'active' ? ($r['confirmed_at'] ?: $r['created_at']) : $r['created_at']); ?>
                <tr>
                  <td><span class="row-title"><?= e($r['email']) ?></span><?php if ($r['name'] !== ''): ?><div class="row-sub"><?= e($r['name']) ?></div><?php endif; ?></td>
                  <td class="nowrap"><?= e(format_date((string) $date, true)) ?></td>
                  <td class="muted"><?= e($r['source']) ?></td>
                  <td class="col-actions"><div class="row-actions">
                    <?php if ($r['status'] === 'pending'): ?>
                      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-secondary" name="action" value="resend">Erneut einladen</button></form>
                    <?php endif; ?>
                    <form method="post" data-confirm="<?= e($r['email']) ?> endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="<?= e($status) ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete_sub">Löschen</button></form>
                  </div></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($pages > 1): ?>
            <p class="muted">Seite <?= $page ?> von <?= $pages ?> ·
              <?php if ($page > 1): ?><a href="<?= e($base . '&' . http_build_query(['status' => $status, 'q' => $search, 'seite' => $page - 1])) ?>">← Zurück</a><?php endif; ?>
              <?php if ($page < $pages): ?><a href="<?= e($base . '&' . http_build_query(['status' => $status, 'q' => $search, 'seite' => $page + 1])) ?>">Weiter →</a><?php endif; ?></p>
          <?php endif; ?>
        <?php endif; ?>

        <details class="card nl-add" id="nl-add"<?= isset($_GET['neu']) ? ' open' : '' ?>>
          <summary class="card-title" style="cursor:pointer;margin:0">Abonnenten hinzufügen</summary>
          <form method="post" style="margin-top:14px">
            <?= csrf_field() ?><input type="hidden" name="action" value="add">
            <div class="field"><label for="nl-emails">E-Mail-Adressen, eine pro Zeile</label>
              <textarea id="nl-emails" name="emails" rows="6" placeholder="anna@beispiel.de&#10;max@beispiel.de, Max&#10;Erika Muster &lt;erika@beispiel.de&gt;"></textarea>
              <small>Optional mit Name, z. B. „max@beispiel.de, Max“. Du kannst auch eine Spalte aus Excel hineinkopieren.</small></div>
            <label class="check"><input type="radio" name="mode" value="confirm" checked> <span><strong>Bestätigungs-E-Mail schicken</strong> (empfohlen)<br><span class="muted">Die Personen werden erst Abonnenten, wenn sie auf den Link klicken. Höchstens 20 Adressen auf einmal.</span></span></label>
            <label class="check"><input type="radio" name="mode" value="direct"> <span><strong>Direkt eintragen</strong><br><span class="muted">Nur, wenn die Personen dir nachweislich erlaubt haben, ihnen den Newsletter zu schicken.</span></span></label>
            <label class="check" style="margin-left:25px"><input type="checkbox" name="consent" value="1"> <span>Die Personen haben zugestimmt, den Newsletter zu bekommen.</span></label>
            <div class="form-actions"><button class="btn btn-primary">Hinzufügen</button></div>
          </form>
        </details>

        <div class="card">
          <h2 class="card-title">Liste herunterladen und aufräumen</h2>
          <div class="nl-actions-row">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="export"><button class="btn btn-secondary">Aktive Abonnenten herunterladen (Excel/CSV)</button></form>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="export"><input type="hidden" name="which" value="all"><button class="btn btn-ghost">Alle Einträge herunterladen</button></form>
            <form method="post" data-confirm="Alle abgemeldeten Adressen und alle seit über 30 Tagen unbestätigten Anmeldungen endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="action" value="cleanup"><button class="btn btn-ghost danger">Abgemeldete und alte unbestätigte löschen</button></form>
          </div>
        </div>
        <?php
        return;
    }

    /* Rundschreiben schreiben ------------------------------------------------- */
    if ($tab === 'schreiben') {
        $draft = $GLOBALS['BS_NL_DRAFT'] ?? null;
        if (!$draft && ($id = (int) ($_GET['id'] ?? 0))) {
            $draft = q_one('SELECT * FROM {nl_issues} WHERE id = ?', [$id]);
            if ($draft && $draft['status'] !== 'draft') {
                redirect($base . '&tab=ausgaben&id=' . $id);
            }
        }
        if (!$draft && ($copy = (int) ($_GET['kopie'] ?? 0))) {
            $src = q_one('SELECT * FROM {nl_issues} WHERE id = ?', [$copy]);
            if ($src) {
                $draft = ['id' => 0, 'subject' => $src['subject'], 'body' => $src['body']];
            }
        }
        $draft = $draft ?: ['id' => 0, 'subject' => '', 'body' => "Hallo {name},\n\n\n\nViele Grüße\n" . site_name()];
        $testTo = (string) ($me['email'] ?? '') ?: site_contact_email();
        ?>
        <?php if (!empty($GLOBALS['BS_NL_ERR'])): ?><div class="notice notice-error"><?= e($GLOBALS['BS_NL_ERR']) ?></div><?php endif; ?>
        <?php if (!$counts['active']): ?>
          <div class="notice notice-info">Du hast noch keine bestätigten Abonnenten. Du kannst trotzdem schon schreiben und dir eine Testmail schicken.</div>
        <?php endif; ?>
        <form method="post" class="card narrow-card">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $draft['id'] ?>">
          <h2 class="card-title"><?= (int) $draft['id'] ? 'Entwurf bearbeiten' : 'Neues Rundschreiben' ?></h2>
          <div class="field"><label for="nl-subject">Betreff</label><input type="text" id="nl-subject" name="subject" value="<?= e($draft['subject']) ?>" maxlength="200" placeholder="z. B. Unsere Angebote im Mai"></div>
          <div class="field"><label for="nl-body">Text</label>
            <textarea id="nl-body" class="nl-body" name="body" rows="16"><?= e($draft['body']) ?></textarea>
            <small class="nl-help">Einfacher Text ohne Formatierung – kommt so in jedem E-Mail-Programm gut an. Links schreibst du einfach aus (https://…). <code>{name}</code> wird durch den Vornamen ersetzt, falls bekannt. Der Abmelde-Link kommt automatisch unter jede E-Mail.</small></div>
          <div class="nl-actions-row" style="margin-bottom:18px">
            <div class="field"><label for="nl-test">Testmail an</label><input type="email" id="nl-test" name="test_to" value="<?= e($testTo) ?>"></div>
            <button class="btn btn-secondary" name="action" value="test_issue">Testmail senden</button>
          </div>
          <div class="form-actions">
            <button class="btn btn-primary" name="action" value="send_issue" data-confirm-click="Rundschreiben jetzt an <?= $counts['active'] ?> Abonnent<?= $counts['active'] === 1 ? '' : 'en' ?> verschicken?"<?= $counts['active'] ? '' : ' disabled' ?>>An <?= $counts['active'] ?> Abonnent<?= $counts['active'] === 1 ? '' : 'en' ?> senden</button>
            <button class="btn btn-ghost" name="action" value="save_issue">Als Entwurf speichern</button>
          </div>
        </form>
        <?php
        return;
    }

    /* Verschickt und Entwürfe ------------------------------------------------ */
    if ($tab === 'ausgaben') {
        $id = (int) ($_GET['id'] ?? 0);
        $issue = $id ? q_one('SELECT * FROM {nl_issues} WHERE id = ?', [$id]) : null;
        if ($issue) {
            $c = bs_nl_issue_counts($id);
            $total = max(1, (int) $issue['recipients']);
            $doneN = $c['sent'] + $c['failed'] + $c['skipped'];
            ?>
            <div class="toolbar"><a class="btn btn-ghost btn-sm" href="<?= e($base . '&tab=ausgaben') ?>">← Alle Rundschreiben</a></div>
            <?php if ($issue['status'] === 'sending'): ?>
              <div class="card narrow-card" id="nl-send" data-id="<?= $id ?>">
                <h2 class="card-title">Wird verschickt …</h2>
                <div class="nl-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?= (int) $issue['recipients'] ?>" aria-valuenow="<?= $doneN ?>"><span style="width:<?= round($doneN / $total * 100) ?>%"></span></div>
                <p id="nl-status" aria-live="polite"><?= $c['sent'] ?> von <?= (int) $issue['recipients'] ?> verschickt</p>
                <p class="muted small">Lass diese Seite geöffnet, bis alle E-Mails verschickt sind. Schließt du sie, geht es weiter, sobald du sie wieder öffnest.</p>
                <form method="post" data-confirm="Versand beenden? Wer bisher noch keine E-Mail bekommen hat, bekommt dann auch keine mehr."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="stop_issue">Versand beenden</button></form>
              </div>
              <script>
              (function () {
                var box = document.getElementById('nl-send');
                var bar = box.querySelector('.nl-progress span');
                var prog = box.querySelector('.nl-progress');
                var status = document.getElementById('nl-status');
                var token = <?= json_encode(csrf_token()) ?>;
                function show(d) {
                  var done = d.sent + d.failed + d.skipped;
                  bar.style.width = Math.round(done / Math.max(1, d.total) * 100) + '%';
                  prog.setAttribute('aria-valuenow', done);
                  status.textContent = d.sent + ' von ' + d.total + ' verschickt' + (d.failed ? ', ' + d.failed + ' fehlgeschlagen' : '');
                }
                function step() {
                  var body = new URLSearchParams({ action: 'send_step', id: box.dataset.id, _csrf: token });
                  fetch(location.href, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                    .then(function (d) {
                      show(d);
                      if (d.done) { status.textContent += ' – fertig!'; setTimeout(function () { location.reload(); }, 1200); return; }
                      if (d.error) {
                        var counts = status.textContent;
                        status.textContent = '';
                        status.append(counts + '. Der Versand ist angehalten, weil das Senden nicht klappt: ' + d.error + ' ');
                        var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm btn-secondary'; b.textContent = 'Weiter versuchen';
                        b.onclick = function () { status.textContent = 'Geht weiter …'; step(); };
                        status.append(b);
                        return;
                      }
                      if (d.wait) {
                        var at = new Date(Date.now() + d.wait * 1000);
                        status.textContent += ' – Pause wegen deiner Höchstzahl pro Stunde. Geht um ' + at.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) + ' Uhr automatisch weiter.';
                        setTimeout(step, d.wait * 1000);
                        return;
                      }
                      setTimeout(step, 300);
                    })
                    .catch(function () {
                      status.textContent = 'Verbindung unterbrochen – neuer Versuch in 10 Sekunden …';
                      setTimeout(step, 10000);
                    });
                }
                step();
              })();
              </script>
            <?php else: ?>
              <div class="card narrow-card">
                <h2 class="card-title"><?= bs_nl_badge($issue['status']) ?> <?= e($issue['subject']) ?></h2>
                <?php if ($issue['status'] === 'sent'): ?>
                  <p>Verschickt am <?= e(format_date((string) $issue['sent_at'], true)) ?> an <strong><?= $c['sent'] ?></strong> Abonnent<?= $c['sent'] === 1 ? '' : 'en' ?>.
                    <?php if ($c['skipped']): ?><span class="muted"><?= $c['skipped'] ?> übersprungen (inzwischen abgemeldet oder Versand beendet).</span><?php endif; ?></p>
                  <?php if ($c['failed']): ?>
                    <div class="notice notice-warning"><?= $c['failed'] ?> E-Mail<?= $c['failed'] === 1 ? '' : 's' ?> konnte<?= $c['failed'] === 1 ? '' : 'n' ?> nicht verschickt werden.
                      <?php $err = (string) q_val("SELECT error FROM {nl_queue} WHERE issue_id = ? AND status = 'failed' AND error <> '' ORDER BY id DESC LIMIT 1", [$id]); if ($err !== ''): ?><br><small>Letzter Fehler: <?= e($err) ?></small><?php endif; ?>
                      <form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-sm btn-secondary" name="action" value="retry_failed">Noch einmal versuchen</button></form>
                    </div>
                  <?php endif; ?>
                <?php endif; ?>
                <pre class="nl-mail"><?= e($issue['body']) ?></pre>
                <div class="form-actions" style="margin-top:16px">
                  <?php if ($issue['status'] === 'draft'): ?><a class="btn btn-primary" href="<?= e($base . '&tab=schreiben&id=' . $id) ?>">Bearbeiten</a><?php endif; ?>
                  <a class="btn btn-secondary" href="<?= e($base . '&tab=schreiben&kopie=' . $id) ?>">Als Vorlage für ein neues verwenden</a>
                  <form method="post" data-confirm="Rundschreiben „<?= e($issue['subject']) ?>“ löschen?" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-ghost danger" name="action" value="delete_issue">Löschen</button></form>
                </div>
              </div>
            <?php endif; ?>
            <?php
            return;
        }
        $rows = q_all('SELECT * FROM {nl_issues} ORDER BY CASE WHEN status = \'sent\' THEN 1 ELSE 0 END, COALESCE(sent_at, updated_at) DESC, id DESC LIMIT 300');
        if (!$rows): ?>
          <div class="card empty">
            <div class="empty-icon"><?= admin_icon('mail') ?></div>
            <h2>Noch keine Rundschreiben</h2>
            <p class="muted">Schreibe dein erstes Rundschreiben. Du kannst es dir vorher als Testmail schicken.</p>
            <p><a class="btn btn-primary" href="<?= e($base . '&tab=schreiben') ?>">Neues Rundschreiben</a></p>
          </div>
        <?php else: ?>
          <div class="card table-card">
            <table class="table">
              <thead><tr><th>Betreff</th><th>Status</th><th>Datum</th><th>Empfänger</th></tr></thead>
              <tbody>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td><a class="row-title" href="<?= e($base . '&tab=' . ($r['status'] === 'draft' ? 'schreiben' : 'ausgaben') . '&id=' . $r['id']) ?>"><?= e($r['subject']) ?></a></td>
                  <td><?= bs_nl_badge($r['status']) ?></td>
                  <td class="nowrap"><?= e(format_date((string) ($r['sent_at'] ?: $r['updated_at']), true)) ?></td>
                  <td><?= $r['status'] === 'draft' ? '–' : (int) $r['sent'] . ((int) $r['failed'] ? ' <span class="muted">(' . (int) $r['failed'] . ' fehlgeschlagen)</span>' : '') ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif;
        return;
    }

    /* Einstellungen ---------------------------------------------------------- */
    $from = trim((string) setting('mail_from_name', '')) ?: site_name();
    ?>
    <form method="post" class="card narrow-card">
      <?= csrf_field() ?><input type="hidden" name="action" value="settings">
      <h2 class="card-title">Einstellungen</h2>
      <p class="muted">Absender ist <strong><?= e($from) ?> &lt;<?= e(mail_from_address()) ?>&gt;</strong>. Das änderst du unter <a href="<?= e(admin_url('settings', ['tab' => 'mail'])) ?>">Einstellungen → E-Mail</a>. Für zuverlässigen Versand trage dort einen SMTP-Server ein.</p>
      <div class="field"><label for="nl-ph">Höchstens so viele E-Mails pro Stunde</label>
        <input type="number" id="nl-ph" name="per_hour" min="0" max="100000" value="<?= e(bs_nl_opt('per_hour')) ?>" style="max-width:160px">
        <small>0 = ohne Grenze. Viele E-Mail-Anbieter begrenzen den Versand, Gmail z. B. auf etwa 500 E-Mails pro Tag. Frag im Zweifel bei deinem Anbieter nach. Ist die Grenze erreicht, macht der Versand eine Pause und geht danach von selbst weiter.</small></div>
      <div class="field"><label for="nl-footer">Absenderangaben unter jeder E-Mail</label>
        <textarea id="nl-footer" name="footer" rows="4" placeholder="Bäckerei Sonnenschein · Inhaberin Erika Muster&#10;Hauptstraße 1 · 12345 Musterstadt"><?= e(bs_nl_opt('footer')) ?></textarea>
        <small>Für Unternehmen in Deutschland Pflicht (wie im Impressum): Name, Anschrift und Kontakt.</small></div>
      <div class="field"><label for="nl-welcome">Text nach der Bestätigung</label>
        <textarea id="nl-welcome" name="welcome" rows="3"><?= e(bs_nl_opt('welcome')) ?></textarea></div>
      <label class="check"><input type="checkbox" name="notify" value="1"<?= bs_nl_opt('notify') === '1' ? ' checked' : '' ?>> <span>Mir eine E-Mail schicken, wenn jemand eine Anmeldung bestätigt</span></label>
      <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
    </form>
    <div class="card narrow-card">
      <h2 class="card-title">So funktioniert die Anmeldung</h2>
      <ol style="margin:0;padding-left:20px;line-height:1.7">
        <li>Füge auf einer Seite den Block <strong>„Newsletter-Anmeldung“</strong> ein (unter „Erweiterungen“).</li>
        <li>Wer sich einträgt, bekommt eine E-Mail mit einem Bestätigungs-Link (Double-Opt-in). Erst danach ist die Person Abonnent.</li>
        <li>Unter jedem Rundschreiben steht automatisch ein Abmelde-Link. Wer sich abmeldet, bekommt nichts mehr.</li>
      </ol>
    </div>
    <?php
});
