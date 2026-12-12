<?php
/**
 * Plugin Name: Formular-Baukasten
 * Description: Fügt den Block „Formular“ hinzu: eigene Formulare mit frei wählbaren Feldern, z. B. für Anmeldungen, Bestellungen oder Anfragen – auf Wunsch mit Datei-Upload und Höchstzahl an Plätzen. Einträge erscheinen unter „Nachrichten“ und lassen sich unter „Formulare“ als Excel-Liste herunterladen.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

add_filter('mail_templates', function (array $t) {
    $t['formular_eintrag'] = [
        'group' => 'Formulare',
        'label' => 'Neuer Eintrag (an dich)',
        'to' => 'dich (Empfänger aus dem Block „Formular“)',
        'subject' => '{betreff}',
        'body' => "Neuer Eintrag im Formular „{formular}“ auf {website}\n\n{felder}\n\n-- \nGesendet am {datum}.\nAlle Einträge als Liste: {link}\n",
        'vars' => ['betreff' => 'Betreff aus dem Block „Formular“', 'formular' => 'Name des Formulars', 'name' => 'Name des Absenders (falls abgefragt)', 'email' => 'E-Mail des Absenders (falls abgefragt)', 'felder' => 'Alle Angaben aus dem Formular', 'datum' => 'Datum und Uhrzeit', 'link' => 'Link zur Liste aller Einträge'],
        'sample' => ['betreff' => 'Neuer Formular-Eintrag: Anmeldung Backkurs', 'formular' => 'Anmeldung Backkurs', 'name' => 'Max Beispiel', 'email' => 'max@example.com', 'felder' => "Name: Max Beispiel\nE-Mail: max@example.com\nPersonen: 2\n\nSeite: https://example.com/backkurse", 'datum' => '12.12.2026, 10:30 Uhr', 'link' => 'https://example.com/admin/?p=plugin&slug=formulare'],
    ];
    return $t;
});

$GLOBALS['BS_FF_STATE'] = [];

/* ---------------------------------------------------------------------------
 * Datenbank: Zuordnung Eintrag → Formular (die Inhalte selbst stehen unter „Nachrichten“)
 * ------------------------------------------------------------------------- */
function bs_ff_install(): void
{
    if (setting('formulare_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT UNSIGNED' : 'INTEGER';
    $s40 = $my ? 'VARCHAR(40)' : 'TEXT';
    $text = $my ? 'LONGTEXT' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {form_entries} ($id, message_id $int NOT NULL, post_id $int NOT NULL, block_id $s40 NOT NULL, files $text NULL, created_at $dt NOT NULL$end"));
    try {
        db()->exec(sql($my ? 'CREATE INDEX idx_form ON {form_entries} (post_id, block_id)' : 'CREATE INDEX IF NOT EXISTS {form_entries}_form ON {form_entries} (post_id, block_id)'));
    } catch (Throwable $e) {
        // Index gibt es schon
    }
    set_setting('formulare_db', '1');
}

function bs_ff_types(): array
{
    return [
        'text' => 'Kurzer Text',
        'textarea' => 'Langer Text',
        'email' => 'E-Mail-Adresse',
        'tel' => 'Telefonnummer',
        'number' => 'Zahl',
        'date' => 'Datum',
        'select' => 'Auswahlliste (Dropdown)',
        'radio' => 'Auswahl: genau eine Option',
        'checkboxes' => 'Ankreuzen: mehrere Optionen',
        'checkbox' => 'Einzelnes Häkchen (z. B. „Ja, ich möchte …“)',
        'file' => 'Datei hochladen',
        'heading' => 'Zwischenüberschrift',
        'info' => 'Hinweistext (ohne Eingabe)',
    ];
}

/** Erlaubte Dateien beim Upload: Endung => passende MIME-Typen */
function bs_ff_file_types(): array
{
    return [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'gif' => ['image/gif'],
        'webp' => ['image/webp'], 'heic' => ['image/heic', 'image/heif'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/CDF-V2', 'application/x-ole-storage'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDF-V2', 'application/x-ole-storage'],
        'txt' => ['text/plain'],
    ];
}

function bs_ff_max_upload(): int
{
    return min(10 * 1024 * 1024, upload_limit_bytes());
}

function bs_ff_files_dir(): string
{
    $dir = CMS_ROOT . '/data/formulare';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

/** Felder eines Formular-Blocks vereinheitlichen */
function bs_ff_fields(array $d): array
{
    $types = bs_ff_types();
    $out = [];
    $used = [];
    foreach (is_array($d['fields'] ?? null) ? $d['fields'] : [] as $f) {
        if (!is_array($f)) {
            continue;
        }
        $type = (string) ($f['type'] ?? 'text');
        if (!isset($types[$type])) {
            $type = 'text';
        }
        $label = trim((string) ($f['label'] ?? ''));
        if ($label === '') {
            continue;
        }
        $key = 'f' . substr(md5($type . '|' . $label), 0, 10);
        while (isset($used[$key])) {
            $key .= 'x';
        }
        $used[$key] = true;
        $options = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($f['options'] ?? '')) ?: []), 'strlen'));
        $out[] = [
            'key' => $key,
            'type' => $type,
            'label' => $label,
            'required' => !empty($f['required']) && !in_array($type, ['heading', 'info'], true),
            'half' => !empty($f['half']) && !in_array($type, ['heading', 'info', 'checkboxes', 'radio'], true),
            'options' => array_slice($options, 0, 100),
            'placeholder' => trim((string) ($f['placeholder'] ?? '')),
        ];
    }
    return $out;
}

function bs_ff_count(int $postId, string $bid): int
{
    try {
        bs_ff_install();
        return (int) q_val('SELECT COUNT(*) FROM {form_entries} e JOIN {messages} m ON m.id = e.message_id WHERE e.post_id = ? AND e.block_id = ?', [$postId, $bid]);
    } catch (Throwable $e) {
        return 0;
    }
}

/* ---------------------------------------------------------------------------
 * Block „Formular“
 * ------------------------------------------------------------------------- */
register_block('formular', [
    'label' => 'Formular',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7.5h8M8 11.5h8"/><rect x="8" y="15" width="5" height="2.5" rx="1"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Eigenes Formular mit frei wählbaren Feldern',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Name des Formulars', 'default' => 'Anmeldung', 'summary' => true,
            'help' => 'Erscheint als Überschrift und hilft dir, die Einträge unter „Nachrichten“ und „Formulare“ zuzuordnen.'],
        ['name' => 'show_title', 'type' => 'checkbox', 'label' => 'Name als Überschrift anzeigen', 'default' => true],
        ['name' => 'fields', 'type' => 'repeater', 'label' => 'Felder', 'add_label' => 'Feld hinzufügen', 'item_label' => 'label',
            'default' => [
                ['label' => 'Name', 'type' => 'text', 'required' => true, 'half' => true, 'options' => '', 'placeholder' => ''],
                ['label' => 'E-Mail', 'type' => 'email', 'required' => true, 'half' => true, 'options' => '', 'placeholder' => ''],
                ['label' => 'Anzahl Personen', 'type' => 'number', 'required' => true, 'half' => true, 'options' => '', 'placeholder' => ''],
                ['label' => 'Essenswunsch', 'type' => 'select', 'required' => false, 'half' => true, 'options' => "Mit Fleisch\nVegetarisch\nVegan", 'placeholder' => ''],
                ['label' => 'Anmerkungen', 'type' => 'textarea', 'required' => false, 'half' => false, 'options' => '', 'placeholder' => ''],
            ],
            'fields' => [
                ['name' => 'label', 'type' => 'text', 'label' => 'Beschriftung', 'half' => true, 'placeholder' => 'z. B. Vorname'],
                ['name' => 'type', 'type' => 'select', 'label' => 'Art des Felds', 'default' => 'text', 'half' => true, 'options' => bs_ff_types()],
                ['name' => 'required', 'type' => 'checkbox', 'label' => 'Pflichtfeld', 'half' => true],
                ['name' => 'half', 'type' => 'checkbox', 'label' => 'Halbe Breite (zwei Felder nebeneinander)', 'half' => true],
                ['name' => 'options', 'type' => 'textarea', 'label' => 'Auswahlmöglichkeiten (eine pro Zeile)', 'rows' => 3,
                    'help' => 'Nur für Auswahlliste und Ankreuzen.'],
                ['name' => 'placeholder', 'type' => 'text', 'label' => 'Platzhalter oder kleiner Hilfetext (optional)'],
            ]],
        ['name' => 'button_text', 'type' => 'text', 'label' => 'Text auf dem Button', 'default' => 'Absenden', 'half' => true],
        ['name' => 'subject', 'type' => 'text', 'label' => 'Betreff der E-Mail an dich', 'default' => 'Neuer Formular-Eintrag', 'half' => true],
        ['name' => 'success', 'type' => 'textarea', 'label' => 'Text nach dem Absenden', 'rows' => 2, 'default' => 'Vielen Dank! Deine Angaben sind bei uns angekommen.'],
        ['name' => 'limit', 'type' => 'number', 'label' => 'Höchstzahl an Einträgen (0 = unbegrenzt)', 'default' => 0, 'min' => 0, 'max' => 100000, 'half' => true,
            'help' => 'Praktisch für Anmeldungen mit begrenzten Plätzen.'],
        ['name' => 'full_text', 'type' => 'text', 'label' => 'Text, wenn alle Plätze vergeben sind', 'default' => 'Leider sind alle Plätze vergeben. Die Anmeldung ist geschlossen.', 'half' => true],
        ['name' => 'privacy', 'type' => 'checkbox', 'label' => 'Zustimmung zum Datenschutz abfragen', 'default' => true, 'half' => true],
        ['name' => 'privacy_url', 'type' => 'url', 'label' => 'Link zur Datenschutzerklärung', 'default' => '/datenschutz', 'half' => true],
        ['name' => 'recipient', 'type' => 'text', 'label' => 'E-Mail an (leer = Adresse aus Einstellungen → E-Mail)',
            'help' => 'Alle Einträge stehen außerdem unter „Nachrichten“ und „Formulare“ – auch wenn der E-Mail-Versand einmal nicht klappt.'],
    ],
    'render' => 'bs_ff_render',
]);

function bs_ff_render(array $d, array $b): string
{
    static $assets = false;
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? ''));
    $current = page_info('post');
    $postId = (int) ($GLOBALS['BS_RENDER_POST'] ?? ($current['id'] ?? 0));
    $fields = bs_ff_fields($d);
    $anchor = 'formular-' . $bid;
    $title = trim((string) bd($d, 'title'));
    $preview = !empty($GLOBALS['BS_PREVIEW']) || $postId === 0;

    $h = '';
    if (!$assets) {
        $assets = true;
        $h .= '<style>
.bs-form .cf-field select{font:inherit;width:100%;padding:.72em .95em;border:1px solid color-mix(in srgb,var(--text) 22%,transparent);border-radius:min(var(--btn-radius),10px);background:var(--surface);color:var(--text)}
.bs-form .cf-field select:focus,.bs-form .cf-field input[type=file]:focus-visible{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 22%,transparent)}
.bs-form .cf-field input[type=file]{padding:.55em;border-style:dashed;background:transparent}
.bs-form fieldset{border:0;margin:0;padding:0;min-width:0}
.bs-form legend{font-weight:600;font-size:.95rem;padding:0;margin-bottom:.45rem}
.bs-form .ff-options{display:flex;flex-direction:column;gap:.45rem}
.bs-form .ff-options.is-inline{flex-direction:row;flex-wrap:wrap;gap:.45rem 1.4rem}
.bs-form .ff-options label{display:flex;gap:.55rem;align-items:flex-start;font-weight:400;cursor:pointer}
.bs-form .ff-options input{flex:none;width:1.1rem;height:1.1rem;margin-top:.2rem;accent-color:var(--accent)}
.bs-form .ff-help{color:var(--muted);font-size:.85rem}
.bs-form .ff-heading{font-size:1.15rem;margin:.8rem 0 0}
.bs-form .ff-info{margin:0;color:var(--muted)}
.bs-form .ff-req{color:var(--accent)}
.bs-form .cf-check span{color:var(--text)}
.bs-form .ff-full{display:flex;gap:.8rem;align-items:flex-start;border:1px solid var(--border);border-radius:var(--radius);padding:1.1rem 1.3rem;background:var(--surface-alt)}
.blk.bg-dark .bs-form .cf-field select{border-color:rgba(255,255,255,.22)}
.blk.bg-accent .bs-form .cf-field select{background:#fff;color:#1a1d24;border-color:transparent}
</style>';
    }
    $h .= '<div class="contact-form bs-form" id="' . e($anchor) . '">';
    if ($title !== '' && bd_bool($d, 'show_title', true)) {
        $h .= '<h2 class="cf-title">' . e($title) . '</h2>';
    }
    if (($_GET['gesendet'] ?? '') === $bid) {
        $msg = trim((string) bd($d, 'success')) ?: 'Vielen Dank! Deine Angaben sind bei uns angekommen.';
        return $h . '<div class="cf-success" role="status"><span aria-hidden="true">✓</span><p>' . nl2br(e($msg)) . '</p></div></div>';
    }
    if (!$fields) {
        return $h . (is_logged_in() ? '<p class="cf-note">Dieses Formular hat noch keine Felder.</p>' : '') . '</div>';
    }
    $limit = max(0, (int) bd($d, 'limit', 0));
    if ($limit > 0 && !$preview && bs_ff_count($postId, $bid) >= $limit) {
        $full = trim((string) bd($d, 'full_text')) ?: 'Leider sind alle Plätze vergeben.';
        return $h . '<div class="ff-full" role="status"><p style="margin:0">' . nl2br(e($full)) . '</p></div></div>';
    }

    $state = $GLOBALS['BS_FF_STATE'][$bid] ?? ['errors' => [], 'values' => []];
    $v = $state['values'];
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
    $hasFile = false;
    foreach ($fields as $f) {
        if ($f['type'] === 'file') {
            $hasFile = true;
        }
    }
    $h .= '<form method="post" action="#' . e($anchor) . '" class="cf"' . ($hasFile ? ' enctype="multipart/form-data"' : '') . '>'
        . '<input type="hidden" name="bs_form" value="formular">'
        . '<input type="hidden" name="bs_block" value="' . e($bid) . '">'
        . '<input type="hidden" name="bs_post" value="' . $postId . '">'
        . '<input type="hidden" name="bs_ts" value="' . e(form_token()) . '">'
        . '<div class="cf-hp" aria-hidden="true"><label for="ff-' . e($bid) . '-web">Bitte leer lassen</label>'
        . '<input type="text" id="ff-' . e($bid) . '-web" name="website" value="" tabindex="-1" autocomplete="off"></div>';

    // Felder ausgeben; zwei aufeinanderfolgende halbe Felder kommen in eine Zeile
    $chunks = [];
    foreach ($fields as $f) {
        $chunks[] = ['half' => $f['half'], 'html' => bs_ff_field_html($f, $bid, $v)];
    }
    for ($i = 0, $n = count($chunks); $i < $n; $i++) {
        if ($chunks[$i]['half'] && $i + 1 < $n && $chunks[$i + 1]['half']) {
            $h .= '<div class="cf-row">' . $chunks[$i]['html'] . $chunks[$i + 1]['html'] . '</div>';
            $i++;
        } else {
            $h .= $chunks[$i]['html'];
        }
    }

    if (bd_bool($d, 'privacy', true)) {
        $purl = resolve_link((string) bd($d, 'privacy_url', '/datenschutz'));
        $link = $purl !== '' ? '<a href="' . e($purl) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung';
        $h .= '<label class="cf-check"><input type="checkbox" name="ff_privacy" value="1" required' . (!empty($v['_privacy']) ? ' checked' : '') . '>'
            . '<span>Ich habe die ' . $link . ' gelesen und bin einverstanden, dass meine Angaben zur Bearbeitung gespeichert werden. <span class="ff-req">*</span></span></label>';
    }
    $btn = trim((string) bd($d, 'button_text')) ?: 'Absenden';
    $h .= '<div class="cf-actions"><button type="submit" class="btn btn-primary"' . ($preview ? ' disabled' : '') . '>' . e($btn) . '</button>'
        . '<small>* Pflichtfeld</small></div></form></div>';
    return $h;
}

function bs_ff_field_html(array $f, string $bid, array $values): string
{
    $id = 'ff-' . $bid . '-' . $f['key'];
    $name = 'ff[' . $f['key'] . ']';
    $val = $values[$f['key']] ?? '';
    $req = $f['required'] ? ' required' : '';
    $star = $f['required'] ? ' <span class="ff-req">*</span>' : '';
    $help = $f['placeholder'];
    switch ($f['type']) {
        case 'heading':
            return '<h3 class="ff-heading">' . e($f['label']) . '</h3>' . ($help !== '' ? '<p class="ff-info">' . e($help) . '</p>' : '');
        case 'info':
            return '<p class="ff-info">' . nl2br(e($f['label'])) . ($help !== '' ? '<br>' . e($help) : '') . '</p>';
        case 'textarea':
            return '<div class="cf-field"><label for="' . e($id) . '">' . e($f['label']) . $star . '</label>'
                . '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="5" maxlength="5000"' . $req . ($help !== '' ? ' placeholder="' . e($help) . '"' : '') . '>' . e((string) $val) . '</textarea></div>';
        case 'select':
            $o = '<option value="">Bitte wählen …</option>';
            foreach ($f['options'] as $opt) {
                $o .= '<option' . ((string) $val === $opt ? ' selected' : '') . '>' . e($opt) . '</option>';
            }
            return '<div class="cf-field"><label for="' . e($id) . '">' . e($f['label']) . $star . '</label>'
                . '<select id="' . e($id) . '" name="' . e($name) . '"' . $req . '>' . $o . '</select>'
                . ($help !== '' ? '<small class="ff-help">' . e($help) . '</small>' : '') . '</div>';
        case 'radio':
        case 'checkboxes':
            $multi = $f['type'] === 'checkboxes';
            $sel = $multi ? (is_array($val) ? $val : []) : (string) $val;
            $inline = count($f['options']) <= 4 && max(array_map('strlen', $f['options'] ?: [''])) <= 18;
            $o = '';
            foreach ($f['options'] as $i => $opt) {
                $checked = $multi ? in_array($opt, $sel, true) : $sel === $opt;
                $o .= '<label><input type="' . ($multi ? 'checkbox' : 'radio') . '" name="' . e($name) . ($multi ? '[]' : '') . '" value="' . e($opt) . '"'
                    . ($checked ? ' checked' : '') . (!$multi && $f['required'] && $i === 0 ? ' required' : '') . '><span>' . e($opt) . '</span></label>';
            }
            return '<fieldset class="cf-field"><legend>' . e($f['label']) . $star . '</legend><div class="ff-options' . ($inline ? ' is-inline' : '') . '">' . $o . '</div>'
                . ($help !== '' ? '<small class="ff-help">' . e($help) . '</small>' : '') . '</fieldset>';
        case 'checkbox':
            return '<label class="cf-check"><input type="checkbox" name="' . e($name) . '" value="1"' . ($val ? ' checked' : '') . $req . '><span>' . e($f['label']) . $star
                . ($help !== '' ? '<br><small class="ff-help">' . e($help) . '</small>' : '') . '</span></label>';
        case 'file':
            $accept = '.' . implode(',.', array_keys(bs_ff_file_types()));
            return '<div class="cf-field"><label for="' . e($id) . '">' . e($f['label']) . $star . '</label>'
                . '<input type="file" id="' . e($id) . '" name="ff_' . e($f['key']) . '" accept="' . e($accept) . '"' . $req . '>'
                . '<small class="ff-help">' . ($help !== '' ? e($help) . ' · ' : '') . 'Max. ' . e(human_filesize(bs_ff_max_upload())) . ' · PDF, Bilder, Word, Excel oder Text</small></div>';
        default:
            $type = in_array($f['type'], ['email', 'tel', 'number', 'date'], true) ? $f['type'] : 'text';
            $ac = $type === 'email' ? 'email' : ($type === 'tel' ? 'tel' : (preg_match('/\bname\b/i', $f['label']) ? 'name' : ''));
            $extra = $type === 'number' ? ' inputmode="decimal" step="any"' : ($type === 'text' ? ' maxlength="300"' : '');
            return '<div class="cf-field"><label for="' . e($id) . '">' . e($f['label']) . $star . '</label>'
                . '<input type="' . $type . '" id="' . e($id) . '" name="' . e($name) . '" value="' . e((string) $val) . '"' . $req . $extra
                . ($ac !== '' ? ' autocomplete="' . $ac . '"' : '') . ($help !== '' && $type !== 'date' ? ' placeholder="' . e($help) . '"' : '') . '></div>';
    }
}

/* ---------------------------------------------------------------------------
 * Abgeschicktes Formular verarbeiten
 * ------------------------------------------------------------------------- */
add_action('before_route', function () {
    if (!is_post() || ($_POST['bs_form'] ?? '') !== 'formular') {
        return;
    }
    bs_ff_handle_post();
});

function bs_ff_handle_post(): void
{
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($_POST['bs_block'] ?? ''));
    $post = get_post_by_id((int) ($_POST['bs_post'] ?? 0));
    if ($bid === '' || !$post || $post['status'] !== 'published') {
        return;
    }
    $block = null;
    walk_blocks(post_blocks($post), function ($b) use ($bid, &$block) {
        if (($b['id'] ?? '') === $bid && ($b['type'] ?? '') === 'formular') {
            $block = $b;
        }
    });
    if (!$block) {
        return;
    }
    $d = is_array($block['data'] ?? null) ? $block['data'] : [];
    $fields = bs_ff_fields($d);
    $successUrl = current_url_with(['gesendet' => $bid], ['gesendet']) . '#formular-' . $bid;

    // Spam-Erkennung wie beim Kontaktformular: Bots bekommen scheinbar eine Erfolgsmeldung
    $age = form_token_age((string) ($_POST['bs_ts'] ?? ''));
    if (trim((string) ($_POST['website'] ?? '')) !== '' || ($age >= 0 && $age < 3)) {
        header('Location: ' . $successUrl, true, 303);
        exit;
    }

    $in = is_array($_POST['ff'] ?? null) ? $_POST['ff'] : [];
    $clean = function ($s, int $max): string {
        $s = trim(str_replace("\0", '', (string) $s));
        return mb_safe_substr($s, $max);
    };
    $errors = [];
    $values = ['_privacy' => !empty($_POST['ff_privacy'])];
    $data = [];
    $uploads = [];
    if ($age < 0) {
        $errors[] = 'Das Formular war zu lange geöffnet. Bitte sende es noch einmal ab.';
    }
    foreach ($fields as $f) {
        $k = $f['key'];
        $label = $f['label'];
        $raw = $in[$k] ?? '';
        $value = '';
        switch ($f['type']) {
            case 'heading':
            case 'info':
                continue 2;
            case 'textarea':
                $value = $clean(is_string($raw) ? $raw : '', 5000);
                break;
            case 'email':
                $value = $clean(is_string($raw) ? $raw : '', 190);
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = '„' . $label . '“: Bitte gib eine gültige E-Mail-Adresse an.';
                }
                break;
            case 'tel':
                $value = $clean(is_string($raw) ? $raw : '', 40);
                if ($value !== '' && !preg_match('~^[0-9 +()/.\-]{3,40}$~', $value)) {
                    $errors[] = '„' . $label . '“: Bitte gib eine gültige Telefonnummer an.';
                }
                break;
            case 'number':
                $value = str_replace(',', '.', $clean(is_string($raw) ? $raw : '', 30));
                if ($value !== '' && !is_numeric($value)) {
                    $errors[] = '„' . $label . '“: Bitte gib eine Zahl ein.';
                }
                $value = str_replace('.', ',', $value);
                break;
            case 'date':
                $value = $clean(is_string($raw) ? $raw : '', 10);
                if ($value !== '') {
                    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                        $value = $m[3] . '.' . $m[2] . '.' . $m[1];
                    } else {
                        $errors[] = '„' . $label . '“: Bitte gib ein gültiges Datum an.';
                    }
                }
                break;
            case 'select':
            case 'radio':
                $value = $clean(is_string($raw) ? $raw : '', 300);
                if ($value !== '' && !in_array($value, $f['options'], true)) {
                    $value = '';
                }
                break;
            case 'checkboxes':
                $sel = is_array($raw) ? array_values(array_intersect($f['options'], array_map('strval', $raw))) : [];
                $values[$k] = $sel;
                $value = implode(', ', $sel);
                break;
            case 'checkbox':
                $value = !empty($raw) ? 'Ja' : '';
                break;
            case 'file':
                $file = $_FILES['ff_' . $k] ?? null;
                if (is_array($file) && !is_array($file['error'] ?? null) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $check = bs_ff_check_upload($file);
                    if (is_string($check)) {
                        $errors[] = '„' . $label . '“: ' . $check;
                    } else {
                        $uploads[$label] = $check;
                        $value = $check['name'] . ' (' . human_filesize($check['size']) . ')';
                    }
                }
                break;
            default:
                $value = $clean(is_string($raw) ? $raw : '', 300);
        }
        if ($f['type'] !== 'checkboxes') {
            $values[$k] = $f['type'] === 'checkbox' ? ($value !== '') : ($f['type'] === 'date' ? (string) ($in[$k] ?? '') : $value);
        }
        if ($f['required'] && $value === '') {
            $errors[] = $f['type'] === 'file' ? '„' . $label . '“: Bitte wähle eine Datei aus.'
                : ($f['type'] === 'checkbox' ? 'Bitte bestätige: „' . $label . '“.' : 'Bitte fülle das Feld „' . $label . '“ aus.');
        }
        $key = $label;
        $i = 2;
        while (array_key_exists($key, $data)) {
            $key = $label . ' (' . $i++ . ')';
        }
        $data[$key] = $value;
    }
    if (bd_bool($d, 'privacy', true) && !$values['_privacy']) {
        $errors[] = 'Bitte stimme der Datenschutzerklärung zu.';
    }
    $limit = max(0, (int) bd($d, 'limit', 0));
    if (!$errors && $limit > 0 && bs_ff_count((int) $post['id'], $bid) >= $limit) {
        $errors[] = trim((string) bd($d, 'full_text')) ?: 'Leider sind alle Plätze vergeben.';
    }
    if (!$errors && rate_limit_exceeded('form', 5, 10)) {
        $errors[] = 'Es wurden gerade sehr viele Formulare gesendet. Bitte versuche es in ein paar Minuten noch einmal.';
    }
    if ($errors) {
        if ($uploads) {
            $errors[] = 'Bitte wähle die Datei noch einmal aus.';
        }
        $GLOBALS['BS_FF_STATE'][$bid] = ['errors' => $errors, 'values' => $values];
        return;
    }
    rate_limit_hit('form');
    bs_ff_install();

    // Hochgeladene Dateien sicher ablegen (nicht öffentlich erreichbar)
    $files = [];
    $dir = bs_ff_files_dir();
    foreach ($uploads as $label => $u) {
        $stored = bin2hex(random_bytes(16)) . '.' . $u['ext'];
        if (@move_uploaded_file($u['tmp'], $dir . '/' . $stored)) {
            @chmod($dir . '/' . $stored, 0640);
            $files[] = ['label' => $label, 'token' => bin2hex(random_bytes(12)), 'name' => $u['name'], 'stored' => $stored, 'size' => $u['size'], 'mime' => $u['mime']];
        }
    }

    $pageTitle = $post['type'] === 'section' ? '' : (string) $post['title'];
    $formTitle = trim((string) bd($d, 'title')) ?: ($pageTitle !== '' ? $pageTitle : 'Formular');
    $name = '';
    $email = '';
    foreach ($fields as $f) {
        $val = (string) ($data[$f['label']] ?? '');
        if ($email === '' && $f['type'] === 'email' && filter_var($val, FILTER_VALIDATE_EMAIL)) {
            $email = $val;
        }
        if ($name === '' && $f['type'] === 'text' && preg_match('/name/i', $f['label'])) {
            $name = $val;
        }
    }
    if ($name === '') {
        foreach ($fields as $f) {
            if ($f['type'] === 'text' && ($data[$f['label']] ?? '') !== '') {
                $name = (string) $data[$f['label']];
                break;
            }
        }
    }
    $msgData = $data;
    if (!array_key_exists('Betreff', $msgData) && !array_key_exists('Nachricht', $msgData)) {
        $msgData = ['Betreff' => $formTitle] + $msgData;
    }
    $msgData['Seite'] = trusted_absolute_url(current_url_with([], ['gesendet']));
    $msgId = db_insert('messages', [
        'post_id' => (int) $post['id'],
        'form' => mb_safe_substr($formTitle, 190),
        'name' => mb_safe_substr($name !== '' ? $name : $formTitle, 190),
        'email' => $email,
        'data' => json_encode($msgData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'is_read' => 0,
        'created_at' => now(),
    ]);
    db_insert('form_entries', [
        'message_id' => $msgId,
        'post_id' => (int) $post['id'],
        'block_id' => $bid,
        'files' => json_encode($files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'created_at' => now(),
    ]);

    $recipient = trim((string) bd($d, 'recipient'));
    $to = filter_var($recipient, FILTER_VALIDATE_EMAIL) ? $recipient : site_contact_email();
    if ($to !== '') {
        $fields = '';
        foreach ($data as $label => $value) {
            $fields .= strpos((string) $value, "\n") !== false ? "\n" . $label . ":\n" . $value . "\n\n" : $label . ': ' . ($value !== '' ? $value : '–') . "\n";
        }
        foreach ($files as $f) {
            $fields .= "\nDatei „" . $f['name'] . '“ herunterladen (Anmeldung nötig): ' . trusted_absolute_url(admin_url('plugin', ['slug' => 'formulare', 'datei' => $f['token']])) . "\n";
        }
        $fields .= "\nSeite: " . $msgData['Seite'];
        $subject = (trim((string) bd($d, 'subject')) ?: 'Neuer Formular-Eintrag') . ': ' . $formTitle;
        $listUrl = trusted_absolute_url(admin_url('plugin', ['slug' => 'formulare']));
        if (function_exists('mail_template')) {
            [$subject, $body] = mail_template('formular_eintrag', ['betreff' => $subject, 'formular' => $formTitle, 'name' => $name, 'email' => $email, 'felder' => trim($fields), 'datum' => format_date(now(), true), 'link' => $listUrl]);
        } else {
            $body = 'Neuer Eintrag im Formular „' . $formTitle . '“ auf ' . site_name() . "\n\n" . trim($fields) . "\n-- \nGesendet am " . format_date(now(), true) . ".\n"
                . 'Alle Einträge als Liste: ' . $listUrl . "\n";
        }
        send_mail($to, $subject, $body, $email !== '' ? ['reply_to' => $email, 'reply_name' => $name] : []);
    }
    do_action('contact_form_sent', $msgId, $data);

    // Jetzt voll? Dann den Seiten-Cache leeren, damit niemand mehr das offene Formular sieht
    if ($limit > 0 && bs_ff_count((int) $post['id'], $bid) >= $limit) {
        page_cache_clear();
    }
    header('Location: ' . $successUrl, true, 303);
    exit;
}

/** Upload prüfen. Gibt Infos zur Datei zurück oder eine Fehlermeldung. */
function bs_ff_check_upload(array $file)
{
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return (int) $file['error'] === UPLOAD_ERR_INI_SIZE || (int) $file['error'] === UPLOAD_ERR_FORM_SIZE
            ? 'Die Datei ist zu groß (max. ' . human_filesize(bs_ff_max_upload()) . ').' : 'Die Datei konnte nicht hochgeladen werden.';
    }
    if (!is_uploaded_file((string) $file['tmp_name'])) {
        return 'Die Datei konnte nicht hochgeladen werden.';
    }
    $size = (int) filesize((string) $file['tmp_name']);
    if ($size > bs_ff_max_upload()) {
        return 'Die Datei ist zu groß (max. ' . human_filesize(bs_ff_max_upload()) . ').';
    }
    $original = basename(str_replace('\\', '/', (string) $file['name']));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $types = bs_ff_file_types();
    if (!isset($types[$ext])) {
        return 'Dieser Dateityp ist nicht erlaubt. Erlaubt sind PDF, Bilder, Word, Excel und Text.';
    }
    $mime = $types[$ext][0];
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_file($fi, (string) $file['tmp_name']);
        finfo_close($fi);
        if (!in_array($mime, $types[$ext], true) && !($ext === 'txt' && strpos($mime, 'text/') === 0)) {
            return 'Der Inhalt der Datei passt nicht zur Endung „.' . $ext . '“.';
        }
    }
    $name = preg_replace('/[^\w.\- äöüÄÖÜß()]+/u', '_', $original) ?: ('datei.' . $ext);
    return ['tmp' => (string) $file['tmp_name'], 'name' => mb_safe_substr($name, 120), 'ext' => $ext, 'size' => $size, 'mime' => $mime];
}

/* ---------------------------------------------------------------------------
 * Verwaltung: Formulare, Einträge, Excel-Liste, Datei-Download
 * ------------------------------------------------------------------------- */

/** Alle Formular-Blöcke auf der Website (auch in Entwürfen) */
function bs_ff_all_forms(): array
{
    $out = [];
    foreach (q_all("SELECT id, type, title, slug, content, status, parent_id FROM {posts} WHERE status <> 'trash' AND content LIKE ?", ['%"formular"%']) as $p) {
        walk_blocks(post_blocks($p), function ($b) use ($p, &$out) {
            if (($b['type'] ?? '') === 'formular' && !empty($b['id'])) {
                $d = is_array($b['data'] ?? null) ? $b['data'] : [];
                $out[(int) $p['id'] . '-' . $b['id']] = ['post' => $p, 'block_id' => (string) $b['id'], 'data' => $d,
                    'title' => trim((string) ($d['title'] ?? '')) ?: (string) $p['title']];
            }
        });
    }
    return $out;
}

function bs_ff_entries(int $postId, string $bid, int $limit = 0, int $offset = 0): array
{
    $sql = 'SELECT e.id AS entry_id, e.files, m.* FROM {form_entries} e JOIN {messages} m ON m.id = e.message_id WHERE e.post_id = ? AND e.block_id = ? ORDER BY m.id DESC';
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit . ' OFFSET ' . max(0, $offset);
    }
    return q_all($sql, [$postId, $bid]);
}

/** Spalten einer Liste: aktuelle Felder des Formulars, dann weitere Felder aus älteren Einträgen */
function bs_ff_columns(array $form, array $entries): array
{
    $cols = [];
    foreach (bs_ff_fields($form['data'] ?? []) as $f) {
        if (!in_array($f['type'], ['heading', 'info'], true)) {
            $cols[$f['label']] = true;
        }
    }
    foreach ($entries as $en) {
        foreach (array_keys(json_decode((string) $en['data'], true) ?: []) as $k) {
            if (!in_array($k, ['Seite', 'Betreff'], true) || isset($cols[$k])) {
                $cols[$k] = true;
            }
        }
    }
    return array_keys($cols);
}

function bs_ff_cleanup(): void
{
    // Einträge, deren Nachricht unter „Nachrichten“ gelöscht wurde, samt Dateien entfernen
    foreach (q_all('SELECT e.id, e.files FROM {form_entries} e LEFT JOIN {messages} m ON m.id = e.message_id WHERE m.id IS NULL') as $r) {
        foreach (json_decode((string) $r['files'], true) ?: [] as $f) {
            $path = bs_ff_files_dir() . '/' . basename((string) ($f['stored'] ?? ''));
            if (is_file($path)) {
                @unlink($path);
            }
        }
        q('DELETE FROM {form_entries} WHERE id = ?', [$r['id']]);
    }
}

function bs_ff_csv_cell(string $s): string
{
    // Formeln in Excel verhindern
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        $s = "'" . $s;
    }
    return '"' . str_replace('"', '""', $s) . '"';
}

add_admin_page('formulare', 'Formulare', function () {
    bs_ff_install();
    bs_ff_cleanup();
    $forms = bs_ff_all_forms();

    // Datei herunterladen
    if (isset($_GET['datei'])) {
        $token = preg_replace('/[^a-f0-9]/', '', (string) $_GET['datei']);
        $row = $token !== '' ? q_one('SELECT * FROM {form_entries} WHERE files LIKE ?', ['%"token":"' . $token . '"%']) : null;
        foreach ($row ? (json_decode((string) $row['files'], true) ?: []) : [] as $f) {
            $path = bs_ff_files_dir() . '/' . basename((string) $f['stored']);
            if (($f['token'] ?? '') === $token && is_file($path)) {
                while (ob_get_level()) {
                    ob_end_clean();
                }
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', (string) $f['name']) . '"; filename*=UTF-8\'\'' . rawurlencode((string) $f['name']));
                header('Content-Length: ' . filesize($path));
                header('X-Content-Type-Options: nosniff');
                readfile($path);
                exit;
            }
        }
        flash('error', 'Diese Datei gibt es nicht mehr.');
        redirect(admin_url('plugin', ['slug' => 'formulare']));
    }

    $key = (string) ($_GET['form'] ?? '');
    $form = $forms[$key] ?? null;
    if ($key !== '' && !$form && preg_match('/^(\d+)-([a-z0-9]+)$/i', $key, $m)) {
        // Formular wurde inzwischen gelöscht – Einträge trotzdem zeigen
        $form = ['post' => get_post_by_id((int) $m[1]) ?: ['id' => (int) $m[1], 'title' => '(gelöscht)', 'type' => 'page', 'status' => 'trash'],
            'block_id' => $m[2], 'data' => [], 'title' => 'Gelöschtes Formular'];
    }

    if ($form) {
        $postId = (int) $form['post']['id'];
        $bid = $form['block_id'];
        if (is_post() && ($_POST['action'] ?? '') === 'delete_all') {
            $n = 0;
            foreach (bs_ff_entries($postId, $bid) as $en) {
                q('DELETE FROM {messages} WHERE id = ?', [$en['id']]);
                $n++;
            }
            bs_ff_cleanup();
            flash('success', $n . ' Einträge gelöscht.');
            redirect(admin_url('plugin', ['slug' => 'formulare', 'form' => $key]));
        }
        if (($_GET['export'] ?? '') === 'csv') {
            $entries = bs_ff_entries($postId, $bid);
            $cols = bs_ff_columns($form, $entries);
            while (ob_get_level()) {
                ob_end_clean();
            }
            $fname = (slugify($form['title']) ?: 'formular') . '-' . date('Y-m-d') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $fname . '"');
            header('X-Content-Type-Options: nosniff');
            echo "\xEF\xBB\xBF"; // Damit Excel Umlaute richtig anzeigt
            echo implode(';', array_map('bs_ff_csv_cell', array_merge(['Eingegangen'], $cols))) . "\r\n";
            foreach (array_reverse($entries) as $en) {
                $data = json_decode((string) $en['data'], true) ?: [];
                $row = [date('d.m.Y H:i', strtotime((string) $en['created_at']))];
                foreach ($cols as $c) {
                    $row[] = str_replace(["\r\n", "\r"], "\n", (string) ($data[$c] ?? ''));
                }
                echo implode(';', array_map('bs_ff_csv_cell', $row)) . "\r\n";
            }
            exit;
        }

        $per = 50;
        $total = bs_ff_count($postId, $bid);
        $pages = max(1, (int) ceil($total / $per));
        $pg = max(1, min($pages, (int) ($_GET['pg'] ?? 1)));
        $entries = bs_ff_entries($postId, $bid, $per, ($pg - 1) * $per);
        $cols = bs_ff_columns($form, $entries);
        // Die ersten Felder zeigen – Datei-Felder immer, damit man an die Uploads kommt
        $fileCols = [];
        foreach ($entries as $en) {
            foreach (json_decode((string) $en['files'], true) ?: [] as $f) {
                $fileCols[(string) ($f['label'] ?? '')] = true;
            }
        }
        $fileCols = array_values(array_intersect($cols, array_keys($fileCols)));
        $shown = array_slice(array_values(array_diff($cols, $fileCols)), 0, max(2, 6 - count($fileCols)));
        $shown = array_values(array_intersect($cols, array_merge($shown, $fileCols)));
        $limit = (int) ($form['data']['limit'] ?? 0);
        ?>
        <div class="toolbar">
          <a class="btn btn-ghost btn-sm" href="<?= e(admin_url('plugin', ['slug' => 'formulare'])) ?>">← Alle Formulare</a>
          <div class="row-actions">
            <?php if ($total): ?>
              <a class="btn btn-primary btn-sm" href="<?= e(admin_url('plugin', ['slug' => 'formulare', 'form' => $key, 'export' => 'csv'])) ?>">Als Excel-Liste herunterladen (CSV)</a>
              <form method="post" data-confirm="Alle <?= $total ?> Einträge dieses Formulars endgültig löschen? Das kann nicht rückgängig gemacht werden."><?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="delete_all">Alle löschen</button></form>
            <?php endif; ?>
          </div>
        </div>
        <div class="card">
          <h2 class="card-title"><?= e($form['title']) ?></h2>
          <p class="muted small" style="margin:0">Auf der Seite „<?= e($form['post']['title']) ?>“ · <?= $total ?> <?= $total === 1 ? 'Eintrag' : 'Einträge' ?><?= $limit > 0 ? ' von ' . $limit . ' Plätzen' : '' ?></p>
        </div>
        <?php if (!$entries): ?>
          <div class="card empty"><div class="empty-icon"><?= admin_icon('mail') ?></div><h2>Noch keine Einträge</h2><p class="muted">Sobald jemand das Formular abschickt, erscheint der Eintrag hier und unter „Nachrichten“.</p></div>
        <?php else: ?>
          <div class="card table-card" style="overflow-x:auto">
            <table class="table">
              <thead><tr><th>Eingegangen</th><?php foreach ($shown as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><th class="col-actions"></th></tr></thead>
              <tbody>
              <?php foreach ($entries as $en):
                  $data = json_decode((string) $en['data'], true) ?: [];
                  $files = [];
                  foreach (json_decode((string) $en['files'], true) ?: [] as $f) {
                      $files[(string) $f['label']] = $f;
                  } ?>
                <tr>
                  <td class="nowrap"><?= (int) $en['is_read'] ? '' : '<span class="badge badge-scheduled">neu</span> ' ?><?= e(date('d.m.Y H:i', strtotime((string) $en['created_at']))) ?></td>
                  <?php foreach ($shown as $c): ?>
                    <td><?php if (isset($files[$c])): ?><a href="<?= e(admin_url('plugin', ['slug' => 'formulare', 'datei' => $files[$c]['token']])) ?>">⬇ <?= e($files[$c]['name']) ?></a><?php else: ?><?= e(str_limit((string) ($data[$c] ?? ''), 80)) ?><?php endif; ?></td>
                  <?php endforeach; ?>
                  <td class="col-actions"><a class="btn btn-sm btn-secondary" href="<?= e(admin_url('messages', ['id' => $en['id']])) ?>">Öffnen</a></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if (count($cols) > count($shown)): ?><p class="muted small">Die Liste zeigt die ersten <?= count($shown) ?> Felder. Alle Felder findest du in der Excel-Liste oder mit „Öffnen“.</p><?php endif; ?>
          <?php if ($pages > 1): ?>
            <nav class="pager"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e(admin_url('plugin', ['slug' => 'formulare', 'form' => $key, 'pg' => $i])) ?>" class="<?= $i === $pg ? 'is-active' : '' ?>"><?= $i ?></a><?php endfor; ?></nav>
          <?php endif; ?>
        <?php endif;
        return;
    }

    // Übersicht
    $counts = [];
    foreach (q_all('SELECT e.post_id, e.block_id, COUNT(*) AS n, MAX(m.created_at) AS last FROM {form_entries} e JOIN {messages} m ON m.id = e.message_id GROUP BY e.post_id, e.block_id') as $r) {
        $counts[(int) $r['post_id'] . '-' . $r['block_id']] = $r;
        if (!isset($forms[(int) $r['post_id'] . '-' . $r['block_id']])) {
            $p = get_post_by_id((int) $r['post_id']);
            $forms[(int) $r['post_id'] . '-' . $r['block_id']] = ['post' => $p ?: ['id' => (int) $r['post_id'], 'title' => '(gelöscht)', 'type' => 'page', 'status' => 'trash'],
                'block_id' => (string) $r['block_id'], 'data' => [], 'title' => 'Gelöschtes Formular'];
        }
    }
    ?>
    <p class="muted intro-text">Hier siehst du alle Formulare deiner Website und die Einträge dazu. Ein Formular fügst du im Editor mit dem Block <strong>„Formular“</strong> ein. Jeder Eintrag erscheint außerdem unter <a href="<?= e(admin_url('messages')) ?>">Nachrichten</a>.</p>
    <?php if (!$forms): ?>
      <div class="card empty"><div class="empty-icon"><?= admin_icon('page') ?></div><h2>Noch keine Formulare</h2><p class="muted">Öffne eine Seite im Editor, klicke auf „+ Block hinzufügen“ und wähle unter „Erweiterungen“ den Block „Formular“.</p></div>
    <?php else: ?>
      <div class="card table-card">
        <table class="table">
          <thead><tr><th>Formular</th><th class="num">Einträge</th><th class="hide-sm">Letzter Eintrag</th><th class="col-actions"></th></tr></thead>
          <tbody>
          <?php foreach ($forms as $k => $f):
              $c = $counts[$k] ?? null;
              $n = $c ? (int) $c['n'] : 0;
              $lim = (int) ($f['data']['limit'] ?? 0); ?>
            <tr>
              <td><a class="row-title" href="<?= e(admin_url('plugin', ['slug' => 'formulare', 'form' => $k])) ?>"><?= e($f['title']) ?></a>
                <div class="row-sub"><?= e($f['post']['type'] === 'section' ? 'Abschnitt' : 'Seite') ?> „<?= e($f['post']['title']) ?>“<?= ($f['post']['status'] ?? '') !== 'published' ? ' · nicht veröffentlicht' : '' ?></div></td>
              <td class="num"><?= $n ?><?= $lim > 0 ? ' / ' . $lim : '' ?></td>
              <td class="hide-sm nowrap"><?= $c ? e(format_date((string) $c['last'], true)) : '–' ?></td>
              <td class="col-actions"><div class="row-actions">
                <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('plugin', ['slug' => 'formulare', 'form' => $k])) ?>">Einträge ansehen</a>
                <?php if ($n): ?><a class="btn btn-sm btn-ghost" href="<?= e(admin_url('plugin', ['slug' => 'formulare', 'form' => $k, 'export' => 'csv'])) ?>">Excel-Liste</a><?php endif; ?>
              </div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="muted small">Die Excel-Liste ist eine CSV-Datei. Du öffnest sie mit Excel, LibreOffice oder Google Tabellen.</p>
    <?php endif;
}, 'read_messages');
