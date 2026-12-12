<?php
/**
 * Baustein CMS – Kontaktformular
 *
 * Spam-Schutz ohne Captcha und ohne Cookies:
 *  - ein unsichtbares Feld, das nur Bots ausfüllen („Honigtopf“)
 *  - ein signierter Zeitstempel: Wer schneller als 3 Sekunden absendet, ist ein Bot
 *  - höchstens 5 Nachrichten pro Absender in 10 Minuten
 * Jede Nachricht wird gespeichert (Verwaltung → Nachrichten) und per E-Mail weitergeleitet.
 */
defined('CMS') or exit;

$GLOBALS['BS_FORM'] = [];

/** Geheimer Schlüssel für Signaturen */
function site_secret(): string
{
    if (defined('SECRET_KEY') && SECRET_KEY !== '') {
        return SECRET_KEY;
    }
    $s = (string) setting('site_secret', '');
    if ($s === '') {
        $s = bin2hex(random_bytes(32));
        set_setting('site_secret', $s);
    }
    return $s;
}

function form_token(): string
{
    $t = time();
    return $t . '.' . substr(hash_hmac('sha256', 'form|' . $t, site_secret()), 0, 24);
}

/** Gibt das Alter des Formulars in Sekunden zurück oder -1, wenn der Zeitstempel ungültig ist */
function form_token_age(string $token): int
{
    if (!preg_match('/^(\d{9,11})\.([a-f0-9]{24})$/', $token, $m)) {
        return -1;
    }
    $expected = substr(hash_hmac('sha256', 'form|' . $m[1], site_secret()), 0, 24);
    if (!hash_equals($expected, $m[2])) {
        return -1;
    }
    $age = time() - (int) $m[1];
    // Etwas länger gültig als die maximale Cache-Dauer (7 Tage), damit zwischengespeicherte Formulare funktionieren
    return ($age < 0 || $age > 8 * 86400) ? -1 : $age;
}

register_block('contact', [
    'label' => 'Kontaktformular',
    'icon' => bs_icon('mail'),
    'category' => 'dynamic',
    'description' => 'Formular mit Spam-Schutz. Nachrichten kommen per E-Mail und unter „Nachrichten“ an.',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'summary' => true],
        ['name' => 'button_text', 'type' => 'text', 'label' => 'Text auf dem Button', 'default' => 'Nachricht senden', 'half' => true],
        ['name' => 'subject', 'type' => 'text', 'label' => 'Betreff der E-Mail an dich', 'default' => 'Neue Nachricht über die Website', 'half' => true],
        ['name' => 'show_phone', 'type' => 'checkbox', 'label' => 'Feld „Telefon“ anzeigen', 'default' => false, 'half' => true],
        ['name' => 'show_subject', 'type' => 'checkbox', 'label' => 'Feld „Betreff“ anzeigen', 'default' => false, 'half' => true],
        ['name' => 'privacy', 'type' => 'checkbox', 'label' => 'Zustimmung zum Datenschutz abfragen', 'default' => true, 'half' => true],
        ['name' => 'privacy_url', 'type' => 'url', 'label' => 'Link zur Datenschutzerklärung', 'default' => '/datenschutz', 'half' => true],
        ['name' => 'success', 'type' => 'textarea', 'label' => 'Text nach dem Absenden', 'default' => 'Vielen Dank! Deine Nachricht ist angekommen. Wir melden uns so schnell wie möglich.'],
        ['name' => 'recipient', 'type' => 'text', 'label' => 'Empfänger-Adresse (leer = Adresse aus Einstellungen → E-Mail)',
            'help' => 'Alle Nachrichten findest du außerdem im Verwaltungsbereich unter „Nachrichten“ – auch wenn der E-Mail-Versand einmal nicht klappt.'],
    ],
    'render' => 'render_contact_block',
]);

function render_contact_block(array $d, array $b): string
{
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? ''));
    $current = page_info('post');
    $postId = (int) ($GLOBALS['BS_RENDER_POST'] ?? ($current['id'] ?? 0));
    $anchor = 'kontakt-' . $bid;
    $title = trim((string) bd($d, 'title'));

    $h = '<div class="contact-form" id="' . e($anchor) . '">';
    if ($title !== '') {
        $h .= '<h2 class="cf-title">' . e($title) . '</h2>';
    }
    if (($_GET['gesendet'] ?? '') === $bid) {
        $msg = trim((string) bd($d, 'success')) ?: 'Vielen Dank! Deine Nachricht ist angekommen.';
        return $h . '<div class="cf-success" role="status"><span aria-hidden="true">✓</span><p>' . nl2br(e($msg)) . '</p></div></div>';
    }
    $state = $GLOBALS['BS_FORM'][$bid] ?? ['errors' => [], 'values' => []];
    $v = $state['values'];
    $val = function (string $k) use ($v): string {
        return e((string) ($v[$k] ?? ''));
    };
    $preview = !empty($GLOBALS['BS_PREVIEW']) || $postId === 0;

    if ($state['errors']) {
        $h .= '<div class="cf-errors" role="alert"><strong>Bitte prüfe deine Angaben:</strong><ul>';
        foreach ($state['errors'] as $err) {
            $h .= '<li>' . e($err) . '</li>';
        }
        $h .= '</ul></div>';
    }
    if ($preview) {
        $h .= '<p class="cf-note">Hinweis: In der Vorschau kann das Formular nicht abgeschickt werden.</p>';
    }
    $id = function (string $f) use ($bid): string {
        return 'cf-' . $bid . '-' . $f;
    };
    $h .= '<form method="post" action="#' . e($anchor) . '" class="cf">'
        . '<input type="hidden" name="bs_form" value="contact">'
        . '<input type="hidden" name="bs_block" value="' . e($bid) . '">'
        . '<input type="hidden" name="bs_post" value="' . $postId . '">'
        . '<input type="hidden" name="bs_ts" value="' . e(form_token()) . '">'
        . '<div class="cf-hp" aria-hidden="true"><label for="' . $id('web') . '">Bitte leer lassen</label>'
        . '<input type="text" id="' . $id('web') . '" name="website" value="" tabindex="-1" autocomplete="off"></div>'
        . '<div class="cf-row">'
        . '<div class="cf-field"><label for="' . $id('name') . '">Name *</label><input type="text" id="' . $id('name') . '" name="cf_name" value="' . $val('name') . '" required maxlength="100" autocomplete="name"></div>'
        . '<div class="cf-field"><label for="' . $id('email') . '">E-Mail *</label><input type="email" id="' . $id('email') . '" name="cf_email" value="' . $val('email') . '" required maxlength="190" autocomplete="email"></div>'
        . '</div>';
    if (bd_bool($d, 'show_phone') || bd_bool($d, 'show_subject')) {
        $h .= '<div class="cf-row">';
        if (bd_bool($d, 'show_phone')) {
            $h .= '<div class="cf-field"><label for="' . $id('phone') . '">Telefon</label><input type="tel" id="' . $id('phone') . '" name="cf_phone" value="' . $val('phone') . '" maxlength="40" autocomplete="tel"></div>';
        }
        if (bd_bool($d, 'show_subject')) {
            $h .= '<div class="cf-field"><label for="' . $id('subject') . '">Betreff</label><input type="text" id="' . $id('subject') . '" name="cf_subject" value="' . $val('subject') . '" maxlength="150"></div>';
        }
        $h .= '</div>';
    }
    $h .= '<div class="cf-field"><label for="' . $id('message') . '">Nachricht *</label><textarea id="' . $id('message') . '" name="cf_message" rows="6" required maxlength="5000">' . $val('message') . '</textarea></div>';
    if (bd_bool($d, 'privacy', true)) {
        $purl = resolve_link((string) bd($d, 'privacy_url', '/datenschutz'));
        $link = $purl !== '' ? '<a href="' . e($purl) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung';
        $h .= '<label class="cf-check"><input type="checkbox" name="cf_privacy" value="1" required' . (!empty($v['privacy']) ? ' checked' : '') . '>'
            . '<span>Ich habe die ' . $link . ' gelesen und bin einverstanden, dass meine Angaben zur Beantwortung meiner Anfrage gespeichert werden. *</span></label>';
    }
    $h .= '<div class="cf-actions"><button type="submit" class="btn btn-primary"' . ($preview ? ' disabled' : '') . '>' . e(bd($d, 'button_text', 'Nachricht senden') ?: 'Nachricht senden') . '</button>'
        . '<small>* Pflichtfeld</small></div></form></div>';
    return $h;
}

/** Adresse der aktuellen Seite, mit geänderten Parametern */
function current_url_with(array $set, array $remove = []): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = (string) parse_url($uri, PHP_URL_PATH);
    $query = [];
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
    foreach ($remove as $k) {
        unset($query[$k]);
    }
    $query = array_merge($query, $set);
    return $path . ($query ? '?' . http_build_query($query) : '');
}

/** Abgeschicktes Kontaktformular verarbeiten (wird vor dem Anzeigen der Seite aufgerufen) */
function handle_form_post(): void
{
    if (!is_post() || ($_POST['bs_form'] ?? '') !== 'contact') {
        return;
    }
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($_POST['bs_block'] ?? ''));
    $post = get_post_by_id((int) ($_POST['bs_post'] ?? 0));
    if ($bid === '' || !$post || $post['status'] !== 'published') {
        return;
    }
    $block = null;
    walk_blocks(post_blocks($post), function ($b) use ($bid, &$block) {
        if (($b['id'] ?? '') === $bid && ($b['type'] ?? '') === 'contact') {
            $block = $b;
        }
    });
    if (!$block) {
        return;
    }
    $d = is_array($block['data'] ?? null) ? $block['data'] : [];
    $field = function (string $name, int $max): string {
        $s = trim(str_replace("\0", '', (string) ($_POST[$name] ?? '')));
        return mb_safe_substr($s, $max);
    };
    $v = [
        'name' => $field('cf_name', 100),
        'email' => $field('cf_email', 190),
        'phone' => bd_bool($d, 'show_phone') ? $field('cf_phone', 40) : '',
        'subject' => bd_bool($d, 'show_subject') ? $field('cf_subject', 150) : '',
        'message' => $field('cf_message', 5000),
        'privacy' => !empty($_POST['cf_privacy']),
    ];
    $successUrl = current_url_with(['gesendet' => $bid], ['gesendet']) . '#kontakt-' . $bid;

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
    if ($v['name'] === '') {
        $errors[] = 'Bitte gib deinen Namen an.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an.';
    }
    if ($v['message'] === '') {
        $errors[] = 'Bitte schreibe eine Nachricht.';
    }
    if (bd_bool($d, 'privacy', true) && !$v['privacy']) {
        $errors[] = 'Bitte stimme der Datenschutzerklärung zu.';
    }
    if (!$errors && rate_limit_exceeded('form', 5, 10)) {
        $errors[] = 'Es wurden gerade sehr viele Nachrichten gesendet. Bitte versuche es in ein paar Minuten noch einmal.';
    }
    if ($errors) {
        $GLOBALS['BS_FORM'][$bid] = ['errors' => $errors, 'values' => $v];
        return;
    }
    rate_limit_hit('form');

    $pageUrl = trusted_absolute_url(current_url_with([], ['gesendet']));
    $pageTitle = $post['type'] === 'section' ? '' : (string) $post['title'];
    $formTitle = trim((string) bd($d, 'title')) ?: ($pageTitle !== '' ? $pageTitle : 'Kontaktformular');
    $data = ['Name' => $v['name'], 'E-Mail' => $v['email']];
    if ($v['phone'] !== '') {
        $data['Telefon'] = $v['phone'];
    }
    if ($v['subject'] !== '') {
        $data['Betreff'] = $v['subject'];
    }
    $data['Nachricht'] = $v['message'];
    $data['Seite'] = $pageUrl;
    $msgId = db_insert('messages', [
        'post_id' => (int) $post['id'],
        'form' => mb_safe_substr($formTitle, 190),
        'name' => $v['name'],
        'email' => $v['email'],
        'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'is_read' => 0,
        'created_at' => now(),
    ]);

    $recipient = trim((string) bd($d, 'recipient'));
    $to = filter_var($recipient, FILTER_VALIDATE_EMAIL) ? $recipient : site_contact_email();
    if ($to !== '') {
        $fields = '';
        foreach ($data as $label => $value) {
            if ($label === 'Nachricht') {
                $fields .= "\nNachricht:\n" . $value . "\n\n";
            } else {
                $fields .= $label . ': ' . $value . "\n";
            }
        }
        [$subject, $body] = mail_template('kontakt', [
            'betreff' => (trim((string) bd($d, 'subject')) ?: 'Neue Nachricht über die Website') . ($v['subject'] !== '' ? ': ' . $v['subject'] : ''),
            'name' => $v['name'],
            'email' => $v['email'],
            'felder' => trim($fields),
            'datum' => format_date(now(), true),
            'link' => trusted_absolute_url(admin_url('messages')),
        ]);
        send_mail($to, $subject, $body, ['reply_to' => $v['email'], 'reply_name' => $v['name']]);
    }
    do_action('contact_form_sent', $msgId, $data);

    header('Location: ' . $successUrl, true, 303);
    exit;
}

function unread_messages(): int
{
    try {
        return (int) q_val('SELECT COUNT(*) FROM {messages} WHERE is_read = 0');
    } catch (Throwable $e) {
        return 0;
    }
}
