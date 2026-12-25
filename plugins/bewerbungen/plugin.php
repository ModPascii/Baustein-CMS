<?php
/**
 * Plugin Name: Bewerbungen
 * Description: Nimm Bewerbungen direkt auf deiner Website an, z. B. für Clan, Server-Team, Verein oder Firma. Du legst Stellen mit eigenen Fragen an, siehst alle Bewerbungen mit Status (offen, angenommen, abgelehnt) und antwortest per E-Mail.
 * Version: 1.0
 * Author: Baustein CMS
 * Requires CMS: 1.2.6
 */
defined('CMS') or exit;

/* ---------------------------------------------------------------------------
 * Datenbank
 * ------------------------------------------------------------------------- */
function bs_bw_install(): void
{
    if (setting('bewerbungen_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT' : 'INTEGER';
    $s = fn (int $n): string => $my ? 'VARCHAR(' . $n . ')' : 'TEXT';
    $long = $my ? 'MEDIUMTEXT' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {bw_jobs} ($id, title {$s(150)} NOT NULL, description TEXT NULL, questions $long NULL, is_open $int NOT NULL DEFAULT 1, sort $int NOT NULL DEFAULT 0, created_at $dt NOT NULL$end"));
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {bw_applications} ($id, job_id $int NOT NULL, job_title {$s(150)} NOT NULL DEFAULT '', name {$s(100)} NOT NULL, email {$s(190)} NOT NULL, answers $long NULL, "
        . "status {$s(20)} NOT NULL DEFAULT 'open', note TEXT NULL, reply TEXT NULL, token {$s(40)} NOT NULL, created_at $dt NOT NULL, decided_at $dt NULL$end"));
    foreach (['status' => 'status, created_at', 'token' => 'token'] as $name => $cols) {
        try {
            db()->exec(sql($my ? "CREATE INDEX idx_bw_$name ON {bw_applications} ($cols)" : "CREATE INDEX IF NOT EXISTS {bw_applications}_$name ON {bw_applications} ($cols)"));
        } catch (Throwable $e) {
            // Index gibt es schon
        }
    }
    set_setting('bewerbungen_db', '1');
}

function bs_bw_opt(string $k): string
{
    $o = json_decode((string) setting('bewerbungen_opts', ''), true);
    return (string) ((is_array($o) ? $o : [])[$k] ?? ['email' => '', 'privacy_url' => '/datenschutz', 'days' => '0'][$k] ?? '');
}

function bs_bw_statuses(): array
{
    return ['open' => 'Offen', 'accepted' => 'Angenommen', 'rejected' => 'Abgelehnt'];
}

function bs_bw_question_types(): array
{
    return ['text' => 'Kurze Antwort', 'textarea' => 'Langer Text', 'number' => 'Zahl', 'yesno' => 'Ja oder Nein', 'select' => 'Auswahl'];
}

/** Fragen einer Stelle: [['label', 'type', 'required', 'options' => []], …] */
function bs_bw_questions(array $job): array
{
    $out = [];
    $raw = json_decode((string) $job['questions'], true);
    foreach (is_array($raw) ? $raw : [] as $q) {
        if (is_array($q) && trim((string) ($q['label'] ?? '')) !== '' && isset(bs_bw_question_types()[$q['type'] ?? ''])) {
            $out[] = ['label' => (string) $q['label'], 'type' => $q['type'], 'required' => !empty($q['required']), 'options' => array_values(array_filter((array) ($q['options'] ?? []), 'is_string'))];
        }
    }
    return $out;
}

function bs_bw_jobs(bool $openOnly = false): array
{
    bs_bw_install();
    return q_all('SELECT * FROM {bw_jobs}' . ($openOnly ? ' WHERE is_open = 1' : '') . ' ORDER BY sort, title, id');
}

/** Abgeschlossene Bewerbungen nach der eingestellten Zeit löschen (0 = nie) */
function bs_bw_cleanup(): void
{
    $days = (int) bs_bw_opt('days');
    if ($days > 0) {
        q("DELETE FROM {bw_applications} WHERE status <> 'open' AND decided_at IS NOT NULL AND decided_at < ?", [date('Y-m-d H:i:s', time() - $days * 86400)]);
    }
}

/* ---------------------------------------------------------------------------
 * E-Mails (Texte änderbar unter Einstellungen → E-Mail-Gestaltung)
 * ------------------------------------------------------------------------- */
add_filter('mail_templates', function (array $t) {
    $vars = ['name' => 'Name aus der Bewerbung', 'stelle' => 'Stelle', 'nachricht' => 'Deine persönliche Nachricht (falls geschrieben)', 'link' => 'Link zum Stand der Bewerbung'];
    $sample = ['name' => 'Alex Muster', 'stelle' => 'Moderator', 'nachricht' => 'Melde dich bitte kurz bei uns im Discord.', 'link' => 'https://example.com/bewerbung/…'];
    $texts = [
        'eingang' => ['Bewerbung erhalten', 'Deine Bewerbung als {stelle}', "danke für deine Bewerbung als {stelle}! Wir haben sie erhalten und melden uns bei dir.\n\nHier siehst du jederzeit den aktuellen Stand:\n{link}"],
        'angenommen' => ['Bewerbung angenommen', 'Deine Bewerbung als {stelle} wurde angenommen', "gute Nachricht: Wir haben deine Bewerbung als {stelle} angenommen. Willkommen im Team!\n\n{nachricht}"],
        'abgelehnt' => ['Bewerbung abgelehnt', 'Deine Bewerbung als {stelle}', "danke für dein Interesse. Leider können wir dir die Stelle als {stelle} dieses Mal nicht anbieten.\n\n{nachricht}"],
    ];
    foreach ($texts as $k => [$label, $subject, $body]) {
        $t['bewerbung_' . $k] = ['group' => 'Bewerbungen', 'label' => $label, 'to' => 'Bewerber', 'subject' => $subject, 'body' => "Hallo {name},\n\n" . $body . "\n\nViele Grüße\n{website}\n", 'vars' => $vars, 'sample' => $sample];
    }
    $t['bewerbung_neu'] = ['group' => 'Bewerbungen', 'label' => 'Neue Bewerbung (an dich)', 'to' => 'dich', 'subject' => 'Neue Bewerbung: {name} als {stelle}',
        'body' => "Neue Bewerbung über {website}\n\n{angaben}\n\nAnsehen und entscheiden:\n{link}\n",
        'vars' => ['name' => 'Name aus der Bewerbung', 'stelle' => 'Stelle', 'angaben' => 'Alle Antworten', 'link' => 'Link zur Bewerbung in der Verwaltung'],
        'sample' => ['name' => 'Alex Muster', 'stelle' => 'Moderator', 'angaben' => "Name: Alex Muster\nE-Mail: alex@example.com\nAlter: 21", 'link' => 'https://example.com/admin/…']];
    return $t;
});

function bs_bw_notify_to(): string
{
    $to = bs_bw_opt('email');
    return filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : site_contact_email();
}

/** @return true|string */
function bs_bw_mail(array $a, string $kind, string $msg = '')
{
    [$subject, $body] = mail_template('bewerbung_' . $kind, ['name' => (string) $a['name'], 'stelle' => (string) $a['job_title'], 'nachricht' => $msg, 'link' => trusted_absolute_url(url('bewerbung/' . $a['token']))]);
    $reply = bs_bw_notify_to();
    return send_mail((string) $a['email'], $subject, $body, $reply !== '' ? ['reply_to' => $reply] : []);
}

/* ---------------------------------------------------------------------------
 * Block „Bewerbung“
 * ------------------------------------------------------------------------- */
register_block('bewerbung', [
    'label' => 'Bewerbung',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="9" r="2.4"/><path d="M8 16.5c.4-2 2-3 4-3s3.6 1 4 3"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Offene Stellen mit Bewerbungsformular',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Werde Teil des Teams', 'summary' => true],
        ['name' => 'job', 'type' => 'select', 'label' => 'Welche Stelle?', 'default' => '',
            'options' => function () {
                $o = ['' => 'Alle offenen Stellen'];
                foreach (bs_bw_jobs() as $j) {
                    $o[$j['id']] = $j['title'];
                }
                return $o;
            }, 'help' => 'Stellen und Fragen legst du unter „Bewerbungen“ → „Stellen“ an.'],
        ['name' => 'empty', 'type' => 'text', 'label' => 'Text, wenn gerade nichts offen ist', 'default' => 'Zurzeit suchen wir niemanden. Schau bald wieder vorbei!'],
    ],
    'render' => 'bs_bw_render',
]);

function bs_bw_render(array $d, array $b): string
{
    static $css = false;
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? ''));
    $current = page_info('post');
    $postId = (int) ($GLOBALS['BS_RENDER_POST'] ?? ($current['id'] ?? 0));
    $preview = !empty($GLOBALS['BS_PREVIEW']) || $postId === 0;
    $want = (int) bd($d, 'job', 0);
    $jobs = array_values(array_filter(bs_bw_jobs(true), fn ($j) => $want === 0 || (int) $j['id'] === $want));
    $title = trim((string) bd($d, 'title'));
    $h = '';
    if (!$css) {
        $css = true;
        $h .= '<style>
.bs-bw-title{margin:0 0 1.1rem}
.bs-bw-job{border:1px solid var(--border);border-radius:var(--radius);background:var(--surface);color:var(--text);padding:1.3rem 1.5rem}
.bs-bw-job + .bs-bw-job{margin-top:1rem}
.bs-bw-job h3{margin:0 0 .4rem}
.bs-bw-job > p{margin:0 0 1rem;color:var(--muted)}
.bs-bw-job summary{display:inline-block;cursor:pointer;list-style:none}
.bs-bw-job summary::-webkit-details-marker{display:none}
.bs-bw-job details[open] summary{margin-bottom:1.3rem}
.bs-bw-job .cf-field select{font:inherit;width:100%;padding:.72em .95em;border:1px solid color-mix(in srgb,var(--text) 22%,transparent);border-radius:min(var(--btn-radius),10px);background:var(--surface);color:var(--text)}
.bs-bw-job .cf-field select:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 22%,transparent)}
.bs-bw-job .cf-field textarea{min-height:6.5rem}
.bs-bw-job fieldset{border:0;margin:0;padding:0}
.bs-bw-job legend{font-weight:600;font-size:.95rem;padding:0;margin-bottom:.35rem}
.bs-bw-yn{display:flex;gap:1.4rem}
.bs-bw-yn label{display:flex;gap:.5rem;align-items:center;font-weight:400}
.bs-bw-yn input{width:1.1rem;height:1.1rem;accent-color:var(--accent)}
.blk.bg-accent .bs-bw-job{background:rgba(0,0,0,.16);color:inherit}
</style>';
    }
    $h .= '<div class="bs-bw" id="bewerbung-' . e($bid) . '">' . ($title !== '' ? '<h2 class="bs-bw-title">' . e($title) . '</h2>' : '');
    if (($_GET['gesendet'] ?? '') === $bid) {
        return $h . '<div class="cf-success" role="status"><span aria-hidden="true">✓</span><p>Danke für deine Bewerbung! Wir haben dir eine E-Mail geschickt. Darin findest du einen Link, unter dem du den Stand jederzeit siehst.</p></div></div>';
    }
    if (!$jobs) {
        $empty = trim((string) bd($d, 'empty'));
        return $h . ($empty !== '' ? '<p class="muted">' . e($empty) . '</p>' : '')
            . (user_can('manage_settings') ? '<p class="cf-note">Nur für dich sichtbar: <a href="' . e(admin_url('plugin', ['slug' => 'bewerbungen', 'tab' => 'stellen'])) . '">Stellen anlegen oder öffnen</a></p>' : '') . '</div>';
    }
    foreach ($jobs as $j) {
        $state = $GLOBALS['BS_BW_STATE'][$bid][(int) $j['id']] ?? null;
        $form = bs_bw_form($j, $bid, $postId, $preview, $state ?? ['errors' => [], 'values' => []]);
        $h .= '<div class="bs-bw-job"><h3>' . e($j['title']) . '</h3>' . (trim((string) $j['description']) !== '' ? '<p>' . nl2br(e(trim((string) $j['description']))) . '</p>' : '')
            . (count($jobs) === 1 ? $form : '<details' . ($state ? ' open' : '') . '><summary class="btn btn-primary">Jetzt bewerben</summary>' . $form . '</details>') . '</div>';
    }
    return $h . '</div>';
}

function bs_bw_form(array $j, string $bid, int $postId, bool $preview, array $state): string
{
    $v = $state['values'];
    $pre = 'bw-' . $bid . '-' . (int) $j['id'] . '-';
    $h = '';
    if ($state['errors']) {
        $h .= '<div class="cf-errors" role="alert"><strong>Bitte prüfe deine Angaben:</strong><ul>' . implode('', array_map(fn ($x) => '<li>' . e($x) . '</li>', $state['errors'])) . '</ul></div>';
    }
    if ($preview) {
        $h .= '<p class="cf-note">Hinweis: In der Vorschau kann das Formular nicht abgeschickt werden.</p>';
    }
    $h .= '<form method="post" action="#bewerbung-' . e($bid) . '" class="cf"><input type="hidden" name="bs_form" value="bewerbung"><input type="hidden" name="bs_block" value="' . e($bid) . '">'
        . '<input type="hidden" name="bs_post" value="' . $postId . '"><input type="hidden" name="bw_job" value="' . (int) $j['id'] . '"><input type="hidden" name="bs_ts" value="' . e(form_token()) . '">'
        . '<div class="cf-hp" aria-hidden="true"><label for="' . $pre . 'web">Bitte leer lassen</label><input type="text" id="' . $pre . 'web" name="website" value="" tabindex="-1" autocomplete="off"></div>'
        . '<div class="cf-row"><div class="cf-field"><label for="' . $pre . 'name">Name *</label><input type="text" id="' . $pre . 'name" name="bw_name" value="' . e($v['name'] ?? '') . '" required maxlength="100"></div>'
        . '<div class="cf-field"><label for="' . $pre . 'email">E-Mail *</label><input type="email" id="' . $pre . 'email" name="bw_email" value="' . e($v['email'] ?? '') . '" required maxlength="190" autocomplete="email"></div></div>';
    foreach (bs_bw_questions($j) as $i => $q) {
        $id = $pre . 'q' . $i;
        $n = 'bw_q[' . $i . ']';
        $val = (string) ($v['q'][$i] ?? '');
        $req = $q['required'] ? ' required' : '';
        $label = e($q['label']) . ($q['required'] ? ' *' : '');
        if ($q['type'] === 'yesno') {
            $h .= '<fieldset class="cf-field"><legend>' . $label . '</legend><div class="bs-bw-yn">';
            foreach (['Ja', 'Nein'] as $o) {
                $h .= '<label><input type="radio" name="' . $n . '" value="' . $o . '"' . ($val === $o ? ' checked' : '') . $req . '> ' . $o . '</label>';
            }
            $h .= '</div></fieldset>';
            continue;
        }
        $h .= '<div class="cf-field"><label for="' . $id . '">' . $label . '</label>';
        if ($q['type'] === 'textarea') {
            $h .= '<textarea id="' . $id . '" name="' . $n . '" rows="4" maxlength="5000"' . $req . '>' . e($val) . '</textarea>';
        } elseif ($q['type'] === 'select') {
            $h .= '<select id="' . $id . '" name="' . $n . '"' . $req . '><option value="">Bitte wählen …</option>';
            foreach ($q['options'] as $o) {
                $h .= '<option' . ($val === $o ? ' selected' : '') . '>' . e($o) . '</option>';
            }
            $h .= '</select>';
        } else {
            $h .= '<input type="' . ($q['type'] === 'number' ? 'number' : 'text') . '" id="' . $id . '" name="' . $n . '" value="' . e($val) . '"' . ($q['type'] === 'number' ? ' step="any"' : ' maxlength="300"') . $req . '>';
        }
        $h .= '</div>';
    }
    $purl = resolve_link(bs_bw_opt('privacy_url'));
    $link = $purl !== '' ? '<a href="' . e($purl) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung';
    return $h . '<label class="cf-check"><input type="checkbox" name="bw_privacy" value="1" required' . (!empty($v['privacy']) ? ' checked' : '') . '><span>Ich habe die ' . $link . ' gelesen und bin einverstanden, dass meine Angaben für die Bewerbung gespeichert werden. *</span></label>'
        . '<div class="cf-actions"><button type="submit" class="btn btn-primary"' . ($preview ? ' disabled' : '') . '>Bewerbung abschicken</button><small>* Pflichtfeld</small></div></form>';
}

/* ---------------------------------------------------------------------------
 * Abgeschickte Bewerbung
 * ------------------------------------------------------------------------- */
add_action('before_route', function () {
    if (!is_post() || ($_POST['bs_form'] ?? '') !== 'bewerbung') {
        return;
    }
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($_POST['bs_block'] ?? ''));
    $post = get_post_by_id((int) ($_POST['bs_post'] ?? 0));
    bs_bw_install();
    $job = q_one('SELECT * FROM {bw_jobs} WHERE id = ? AND is_open = 1', [(int) ($_POST['bw_job'] ?? 0)]);
    if ($bid === '' || !$post || $post['status'] !== 'published' || !$job) {
        return;
    }
    $done = current_url_with(['gesendet' => $bid], ['gesendet']) . '#bewerbung-' . $bid;
    // Spam-Erkennung wie beim Kontaktformular: Bots bekommen scheinbar eine Erfolgsmeldung
    $age = form_token_age((string) ($_POST['bs_ts'] ?? ''));
    if (trim((string) ($_POST['website'] ?? '')) !== '' || ($age >= 0 && $age < 3)) {
        header('Location: ' . $done, true, 303);
        exit;
    }
    $clean = fn ($s, int $max): string => mb_safe_substr(trim(str_replace("\0", '', is_string($s) ? $s : '')), $max);
    $in = is_array($_POST['bw_q'] ?? null) ? $_POST['bw_q'] : [];
    $v = ['name' => $clean($_POST['bw_name'] ?? '', 100), 'email' => $clean($_POST['bw_email'] ?? '', 190), 'privacy' => !empty($_POST['bw_privacy']), 'q' => []];
    $errors = $age < 0 ? ['Das Formular war zu lange geöffnet. Bitte sende es noch einmal ab.'] : [];
    if ($v['name'] === '') {
        $errors[] = 'Bitte gib deinen Namen an.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an.';
    }
    $answers = [];
    foreach (bs_bw_questions($job) as $i => $q) {
        $a = $clean($in[$i] ?? '', $q['type'] === 'textarea' ? 5000 : 300);
        $v['q'][$i] = $a;
        if ($a === '') {
            if ($q['required']) {
                $errors[] = 'Bitte beantworte: „' . $q['label'] . '“';
            }
            continue;
        }
        if (($q['type'] === 'number' && !is_numeric(str_replace(',', '.', $a))) || ($q['type'] === 'yesno' && !in_array($a, ['Ja', 'Nein'], true)) || ($q['type'] === 'select' && !in_array($a, $q['options'], true))) {
            $errors[] = 'Bitte prüfe deine Antwort auf: „' . $q['label'] . '“';
        }
        $answers[] = [$q['label'], $a];
    }
    if (!$v['privacy']) {
        $errors[] = 'Bitte stimme der Datenschutzerklärung zu.';
    }
    if (!$errors && rate_limit_exceeded('bewerbung', 3, 30)) {
        $errors[] = 'Du hast gerade schon mehrere Bewerbungen geschickt. Bitte versuche es später noch einmal.';
    }
    if ($errors) {
        $GLOBALS['BS_BW_STATE'][$bid][(int) $job['id']] = ['errors' => $errors, 'values' => $v];
        return;
    }
    rate_limit_hit('bewerbung');
    $a = ['job_id' => (int) $job['id'], 'job_title' => $job['title'], 'name' => $v['name'], 'email' => $v['email'], 'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'status' => 'open', 'note' => '', 'reply' => '', 'token' => bin2hex(random_bytes(20)), 'created_at' => now()];
    $id = db_insert('bw_applications', $a);
    if (bs_bw_mail($a, 'eingang') !== true) { // ohne E-Mail den persönlichen Link direkt öffnen, sonst kennt ihn niemand
        $done = url('bewerbung/' . $a['token']);
    }
    $to = bs_bw_notify_to();
    if ($to !== '') {
        $lines = ['Name: ' . $v['name'], 'E-Mail: ' . $v['email']];
        foreach ($answers as [$l, $x]) {
            $lines[] = $l . ': ' . $x;
        }
        [$subject, $body] = mail_template('bewerbung_neu', ['name' => $v['name'], 'stelle' => $job['title'], 'angaben' => implode("\n", $lines), 'link' => trusted_absolute_url(admin_url('plugin', ['slug' => 'bewerbungen', 'id' => $id]))]);
        send_mail($to, $subject, $body, ['reply_to' => $v['email'], 'reply_name' => $v['name']]);
    }
    header('Location: ' . $done, true, 303);
    exit;
});

/* ---------------------------------------------------------------------------
 * Seite „Stand deiner Bewerbung“ (geheimer Link aus der E-Mail)
 * ------------------------------------------------------------------------- */
add_filter('custom_route', function ($handled, $route) {
    if ($handled || !preg_match('~^bewerbung/([a-f0-9]{40})$~', (string) $route, $m)) {
        return $handled;
    }
    bs_bw_install();
    $a = q_one('SELECT * FROM {bw_applications} WHERE token = ?', [$m[1]]);
    if (!$a) {
        return $handled;
    }
    $GLOBALS['BS_NO_CACHE'] = true;
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');
    if (is_post() && ($_POST['bw_withdraw'] ?? '') === '1' && $a['status'] === 'open') {
        q('DELETE FROM {bw_applications} WHERE id = ?', [$a['id']]);
        $html = '<p>Deine Bewerbung ist zurückgezogen, und alle Angaben sind gelöscht.</p>';
    } else {
        $text = ['open' => 'Wir haben deine Bewerbung erhalten und schauen sie uns an. Speichere dir diese Seite als Lesezeichen, dann siehst du den Stand jederzeit.', 'accepted' => 'Deine Bewerbung wurde angenommen. Willkommen im Team!', 'rejected' => 'Leider hat es dieses Mal nicht geklappt. Danke für dein Interesse.'][$a['status']] ?? '';
        $html = '<div class="bs-bw-state is-' . e($a['status']) . '">' . e(bs_bw_statuses()[$a['status']] ?? '') . '</div><p>' . e($text) . '</p>'
            . (trim((string) $a['reply']) !== '' && $a['status'] !== 'open' ? '<blockquote>' . nl2br(e((string) $a['reply'])) . '</blockquote>' : '')
            . '<p class="muted">Bewerbung als ' . e($a['job_title']) . ' vom ' . e(format_date($a['created_at'])) . '</p>'
            . ($a['status'] === 'open' ? '<form method="post" onsubmit="return confirm(\'Bewerbung wirklich zurückziehen? Deine Angaben werden gelöscht.\')"><button class="btn btn-outline" name="bw_withdraw" value="1">Bewerbung zurückziehen</button></form>' : '');
    }
    $css = '<style>.bs-bw-state{display:inline-block;font-weight:700;padding:.3em .9em;border-radius:99px;margin:0 0 1rem;background:#fdf3dc;color:#8a5300}.bs-bw-state.is-accepted{background:#e7f6ec;color:#17643a}.bs-bw-state.is-rejected{background:#f1f2f4;color:#4b5263}</style>';
    $fake = ['id' => 0, 'type' => 'page', 'title' => 'Deine Bewerbung', 'slug' => 'bewerbung', 'content' => '[]', 'excerpt' => '', 'meta_description' => '', 'featured_image' => '', 'template' => 'default',
        'status' => 'published', 'parent_id' => null, 'created_at' => now(), 'updated_at' => now(), 'published_at' => now()];
    set_page(['title' => $fake['title'], 'description' => '', 'post' => $fake, 'noindex' => true, 'body_class' => ['page']]);
    render_page('page', ['post' => $fake, 'blocks_html' => '<section class="blk"><div class="blk-inner w-narrow">' . $css . $html . '</div></section>', 'is_preview' => false, 'breadcrumbs' => []]);
    return true;
});

/* ---------------------------------------------------------------------------
 * Verwaltung (nur Administratoren, da Bewerbungen persönliche Daten enthalten)
 * ------------------------------------------------------------------------- */
add_admin_page('bewerbungen', 'Bewerbungen', function () {
    require_once __DIR__ . '/inc/admin.php';
    bs_bw_admin();
}, 'manage_settings');

add_filter('admin_nav', function (array $nav) {
    foreach ($nav as $i => $n) {
        if ($n['key'] === 'plugin:bewerbungen' && user_can('manage_settings')) {
            bs_bw_install();
            $nav[$i]['badge'] = (int) q_val("SELECT COUNT(*) FROM {bw_applications} WHERE status = 'open'");
            $nav[$i]['badge_title'] = 'Offene Bewerbungen';
        }
    }
    return $nav;
});
