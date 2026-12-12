<?php
/**
 * Plugin Name: Online-Terminbuchung
 * Description: Kunden buchen Termine direkt auf deiner Website: Leistung wählen, freien Tag und freie Uhrzeit aussuchen, fertig. Mit deinen Öffnungszeiten, Bestätigung per E-Mail, Erinnerung am Vortag, Absage-Link und Kalender-Abo für dein Handy.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

$GLOBALS['BS_TB_FORM'] = [];

/* ---------------------------------------------------------------------------
 * Datenbank und Einstellungen
 * ------------------------------------------------------------------------- */
function bs_tb_install(): void
{
    if (setting('terminbuchung_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT' : 'INTEGER';
    $s20 = $my ? 'VARCHAR(20)' : 'TEXT';
    $s50 = $my ? 'VARCHAR(50)' : 'TEXT';
    $s190 = $my ? 'VARCHAR(190)' : 'TEXT';
    $s255 = $my ? 'VARCHAR(255)' : 'TEXT';
    $text = $my ? 'TEXT' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {tb_services} ($id, name $s190 NOT NULL, duration $int NOT NULL DEFAULT 30, price $s50 NOT NULL DEFAULT '', description $text NULL, active $int NOT NULL DEFAULT 1, sort $int NOT NULL DEFAULT 0$end"));
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {tb_bookings} ($id, service_id $int NOT NULL DEFAULT 0, service_name $s190 NOT NULL DEFAULT '', start_at $dt NOT NULL, end_at $dt NOT NULL, name $s190 NOT NULL, email $s190 NOT NULL DEFAULT '', phone $s50 NOT NULL DEFAULT '', note $text NULL, status $s20 NOT NULL DEFAULT 'pending', source_url $s255 NOT NULL DEFAULT '', created_at $dt NOT NULL, updated_at $dt NOT NULL, reminded_at $dt NULL$end"));
    foreach ([
        $my ? 'CREATE INDEX idx_tb_start ON {tb_bookings} (start_at, status)' : 'CREATE INDEX IF NOT EXISTS {tb_bookings}_start ON {tb_bookings} (start_at, status)',
        $my ? 'CREATE INDEX idx_tb_email ON {tb_bookings} (email)' : 'CREATE INDEX IF NOT EXISTS {tb_bookings}_email ON {tb_bookings} (email)',
    ] as $ix) {
        try {
            db()->exec(sql($ix));
        } catch (Throwable $e) {
            // Index gibt es schon
        }
    }
    if (!(int) q_val('SELECT COUNT(*) FROM {tb_services}')) {
        db_insert('tb_services', ['name' => 'Beratungsgespräch', 'duration' => 30, 'price' => 'kostenlos', 'description' => 'Wir nehmen uns Zeit für deine Fragen.', 'active' => 1, 'sort' => 1]);
    }
    set_setting('terminbuchung_db', '1');
}

function bs_tb_opt(string $k): string
{
    $def = [
        'mode' => 'confirm',   // confirm = Anfrage, die du bestätigst · auto = sofort gebucht
        'lead' => '2',         // Stunden Vorlauf
        'days' => '60',        // so viele Tage im Voraus buchbar
        'step' => '30',        // Minuten zwischen möglichen Startzeiten
        'buffer' => '0',       // Minuten Pause zwischen zwei Terminen
        'parallel' => '1',     // so viele Termine gleichzeitig
        'cancel' => '24',      // Online absagen bis so viele Stunden vorher (0 = nicht online)
        'notify' => '',        // Hinweise an (leer = Kontaktadresse)
        'remind' => '1',       // Erinnerung am Vortag
        'keep' => '365',       // vergangene Termine nach so vielen Tagen löschen (0 = nie)
        'phone' => 'optional', // optional · required · hidden
        'closed' => '',
    ];
    return (string) setting('tb_' . $k, $def[$k] ?? '');
}

function bs_tb_weekdays(): array
{
    return [1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag'];
}

/** Buchbare Zeiten pro Wochentag (1 = Montag): [[„09:00“, „12:00“], …] */
function bs_tb_hours(): array
{
    $raw = json_decode((string) setting('tb_hours', ''), true);
    if (!is_array($raw)) {
        $raw = [];
        for ($d = 1; $d <= 5; $d++) {
            $raw[$d] = [['09:00', '17:00']];
        }
    }
    $out = [];
    for ($d = 1; $d <= 7; $d++) {
        $out[$d] = [];
        foreach ((array) ($raw[$d] ?? $raw[(string) $d] ?? []) as $r) {
            if (is_array($r) && count($r) === 2 && bs_tb_valid_time((string) $r[0]) && bs_tb_valid_time((string) $r[1]) && $r[0] < $r[1]) {
                $out[$d][] = [(string) $r[0], (string) $r[1]];
            }
        }
    }
    return $out;
}

function bs_tb_valid_time(string $t): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

function bs_tb_valid_date(string $d): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** „24.12.2026“, „24.12.2026 - 02.01.2027“ oder jährlich „24.12.“ – ein Eintrag pro Zeile, Text dahinter ist erlaubt */
function bs_tb_closed_list(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    foreach (preg_split('/\r\n|\r|\n/', bs_tb_opt('closed')) ?: [] as $line) {
        if (($r = bs_tb_closed_line($line)) !== null) {
            $cache[] = $r;
        }
    }
    return $cache;
}

/** Eine Zeile der geschlossenen Tage lesen, null = nicht verstanden */
function bs_tb_closed_line(string $line): ?array
{
    $d = '(\d{1,2})\.(\d{1,2})\.(\d{4})?';
    if (!preg_match('/^\s*' . $d . '(?:\s*(?:-|–|bis)\s*' . $d . ')?/u', $line, $m)) {
        return null;
    }
    $from = [(int) $m[1], (int) $m[2], $m[3] ?? ''];
    $to = isset($m[5]) && $m[5] !== '' ? [(int) $m[4], (int) $m[5], $m[6] ?? ''] : $from;
    if ($from[0] < 1 || $from[0] > 31 || $from[1] < 1 || $from[1] > 12 || $to[0] < 1 || $to[0] > 31 || $to[1] < 1 || $to[1] > 12) {
        return null;
    }
    if ($from[2] === '' && $to[2] === '') {
        return ['md', sprintf('%02d-%02d', $from[1], $from[0]), sprintf('%02d-%02d', $to[1], $to[0])];
    }
    $y1 = $from[2] !== '' ? $from[2] : $to[2];
    $y2 = $to[2] !== '' ? $to[2] : $y1;
    return ['ymd', sprintf('%04d-%02d-%02d', $y1, $from[1], $from[0]), sprintf('%04d-%02d-%02d', $y2, $to[1], $to[0])];
}

function bs_tb_is_closed(string $date): bool
{
    foreach (bs_tb_closed_list() as [$kind, $a, $b]) {
        $v = $kind === 'md' ? substr($date, 5) : $date;
        if ($a <= $b ? ($v >= $a && $v <= $b) : ($v >= $a || $v <= $b)) {
            return true;
        }
    }
    return false;
}

function bs_tb_services(bool $activeOnly = true): array
{
    return q_all('SELECT * FROM {tb_services}' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, name, id');
}

function bs_tb_service(int $id, bool $activeOnly = true): ?array
{
    return q_one('SELECT * FROM {tb_services} WHERE id = ?' . ($activeOnly ? ' AND active = 1' : ''), [$id]);
}

/** Belegte Zeiten zwischen zwei Tagen (Zeitstempel) */
function bs_tb_busy(string $fromDate, string $toDate, int $excludeId = 0): array
{
    $buf = (int) bs_tb_opt('buffer') * 60;
    $from = date('Y-m-d H:i:s', strtotime($fromDate . ' 00:00:00') - $buf);
    $to = date('Y-m-d H:i:s', strtotime($toDate . ' 23:59:59') + $buf);
    $out = [];
    foreach (q_all("SELECT id, start_at, end_at FROM {tb_bookings} WHERE status IN ('pending', 'confirmed') AND start_at < ? AND end_at > ? AND id <> ?", [$to, $from, $excludeId]) as $r) {
        $out[] = [strtotime((string) $r['start_at']), strtotime((string) $r['end_at'])];
    }
    return $out;
}

/** Freie Startzeiten („09:30“) für eine Leistung an einem Tag */
function bs_tb_slots(array $service, string $date, ?array $busy = null, int $excludeId = 0): array
{
    if (!bs_tb_valid_date($date) || $date < date('Y-m-d') || $date > date('Y-m-d', strtotime('+' . max(1, (int) bs_tb_opt('days')) . ' days')) || bs_tb_is_closed($date)) {
        return [];
    }
    $ranges = bs_tb_hours()[(int) date('N', strtotime($date . ' 12:00:00'))] ?? [];
    if (!$ranges) {
        return [];
    }
    $busy = $busy ?? bs_tb_busy($date, $date, $excludeId);
    $dur = max(5, (int) $service['duration']) * 60;
    $step = max(5, (int) bs_tb_opt('step')) * 60;
    $buf = max(0, (int) bs_tb_opt('buffer')) * 60;
    $cap = max(1, (int) bs_tb_opt('parallel'));
    $minStart = time() + (int) round((float) bs_tb_opt('lead') * 3600);
    $out = [];
    foreach ($ranges as [$a, $b]) {
        $end = strtotime($date . ' ' . $b . ':00');
        for ($t = strtotime($date . ' ' . $a . ':00'); $t + $dur <= $end; $t += $step) {
            if ($t < $minStart) {
                continue;
            }
            $n = 0;
            foreach ($busy as [$bs, $be]) {
                if ($bs < $t + $dur + $buf && $be + $buf > $t) {
                    $n++;
                }
            }
            if ($n < $cap) {
                $out[] = date('H:i', $t);
            }
        }
    }
    return array_values(array_unique($out));
}

/** Monatsübersicht für den Kalender: welche Tage haben freie Zeiten? */
function bs_tb_month(array $service, string $month): array
{
    $first = $month . '-01';
    $last = date('Y-m-t', strtotime($first));
    $busy = bs_tb_busy($first, $last);
    $days = [];
    for ($t = strtotime($first . ' 12:00:00'); date('Y-m-d', $t) <= $last; $t = strtotime('+1 day', $t)) {
        $d = date('Y-m-d', $t);
        if (bs_tb_slots($service, $d, $busy)) {
            $days[$d] = true;
        }
    }
    $months = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $maxMonth = date('Y-m', strtotime('+' . max(1, (int) bs_tb_opt('days')) . ' days'));
    return [
        'month' => $month,
        'label' => $months[(int) substr($month, 5, 2) - 1] . ' ' . substr($month, 0, 4),
        'prev' => $month > date('Y-m'),
        'next' => $month < $maxMonth,
        'days' => (object) $days,
    ];
}

/* ---------------------------------------------------------------------------
 * Hilfen für Texte, Links und E-Mails
 * ------------------------------------------------------------------------- */
function bs_tb_when(array $b, bool $long = true): string
{
    $s = strtotime((string) $b['start_at']);
    $e = strtotime((string) $b['end_at']);
    $day = format_date((string) $b['start_at']);
    if ($long) {
        $day = bs_tb_weekdays()[(int) date('N', $s)] . ', ' . $day;
    }
    return $day . ', ' . date('H:i', $s) . '–' . date('H:i', $e) . ' Uhr';
}

function bs_tb_sig(array $b): string
{
    return substr(hash_hmac('sha256', 'tb|' . (int) $b['id'] . '|' . strtolower((string) $b['email']) . '|' . $b['created_at'], site_secret()), 0, 32);
}

function bs_tb_link(array $b, string $route = 'terminbuchung/buchung', array $extra = []): string
{
    return trusted_absolute_url(url($route, ['id' => (int) $b['id'], 't' => bs_tb_sig($b)] + $extra));
}

function bs_tb_from_link(): ?array
{
    $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
    $t = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
    if ($id <= 0 || !preg_match('/^[a-f0-9]{32}$/', $t)) {
        return null;
    }
    $b = q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$id]);
    return $b && hash_equals(bs_tb_sig($b), $t) ? $b : null;
}

/** Darf der Kunde noch selbst absagen? */
function bs_tb_can_cancel(array $b): bool
{
    $h = (int) bs_tb_opt('cancel');
    return in_array($b['status'], ['pending', 'confirmed'], true) && $h > 0 && strtotime((string) $b['start_at']) - time() >= $h * 3600;
}

function bs_tb_notify_to(): string
{
    $to = trim(bs_tb_opt('notify'));
    return filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : site_contact_email();
}

function bs_tb_details(array $b): string
{
    $s = bs_tb_service((int) $b['service_id'], false);
    $t = 'Leistung: ' . $b['service_name'] . "\n" . 'Termin: ' . bs_tb_when($b) . "\n";
    if ($s && trim((string) $s['price']) !== '') {
        $t .= 'Preis: ' . $s['price'] . "\n";
    }
    return $t;
}

/** Texte der E-Mails an Kunden. Änderbar unter Einstellungen → E-Mail-Gestaltung (ab Baustein CMS mit E-Mail-Gestaltung). */
function bs_tb_mail_texts(): array
{
    $hello = "Hallo {name},\n\n";
    $end = "\n\n{nachricht}\n\n{details}\n\nViele Grüße\n{website}\n";
    return [
        'request' => ['Anfrage erhalten', 'Deine Terminanfrage bei {website}', $hello . 'danke für deine Anfrage! Wir haben sie erhalten und melden uns, sobald wir den Termin bestätigt haben.' . $end],
        'booked' => ['Termin gebucht', 'Dein Termin am {termin}', $hello . 'dein Termin ist gebucht. Wir freuen uns auf dich!' . $end],
        'confirmed' => ['Termin bestätigt', 'Dein Termin ist bestätigt: {termin}', $hello . 'gute Nachricht: Wir haben deinen Termin bestätigt. Wir freuen uns auf dich!' . $end],
        'declined' => ['Anfrage abgelehnt', 'Deine Terminanfrage für den {termin}', $hello . 'leider können wir dir diesen Termin nicht anbieten.' . $end],
        'cancelled' => ['Termin abgesagt (von dir)', 'Dein Termin am {termin} wurde abgesagt', $hello . 'leider müssen wir deinen Termin absagen.' . $end],
        'cancelled_self' => ['Termin abgesagt (vom Kunden)', 'Du hast deinen Termin am {termin} abgesagt', $hello . 'du hast deinen Termin abgesagt. Schade, vielleicht klappt es ein anderes Mal.' . $end],
        'moved' => ['Termin geändert', 'Dein Termin wurde geändert: {termin}', $hello . 'wir haben deinen Termin geändert. Hier sind die neuen Angaben.' . $end],
        'reminder' => ['Erinnerung am Vortag', 'Erinnerung: Dein Termin {wann}', $hello . 'wir möchten dich an deinen Termin erinnern.' . $end],
    ];
}

add_filter('mail_templates', function (array $t) {
    $sampleDetails = "Leistung: Haarschnitt\nTermin: Freitag, 18.12.2026, 10:00 – 10:30 Uhr\n\nTermin ansehen, in den Kalender eintragen oder absagen:\nhttps://example.com/termin/…";
    foreach (bs_tb_mail_texts() as $kind => [$label, $subject, $body]) {
        $t['termin_' . $kind] = [
            'group' => 'Online-Terminbuchung',
            'label' => $label,
            'to' => 'Kunden',
            'subject' => $subject,
            'body' => $body,
            'vars' => ['name' => 'Name des Kunden', 'termin' => 'Datum und Uhrzeit, kurz', 'wann' => '„morgen um 10:00 Uhr“ oder „am …“', 'leistung' => 'Gebuchte Leistung', 'nachricht' => 'Deine persönliche Nachricht (falls geschrieben)', 'details' => 'Termin-Angaben mit Link zum Ansehen oder Absagen', 'link' => 'Link zum Termin'],
            'sample' => ['name' => 'Anna Muster', 'termin' => '18.12.2026 um 10:00 Uhr', 'wann' => 'morgen um 10:00 Uhr', 'leistung' => 'Haarschnitt', 'nachricht' => '', 'details' => $sampleDetails, 'link' => 'https://example.com/termin/…'],
        ];
    }
    return $t;
});

/** E-Mail an den Kunden. $kind: request, booked, confirmed, declined, cancelled, cancelled_self, moved, reminder */
function bs_tb_mail_customer(array $b, string $kind, string $msg = '')
{
    if (!filter_var((string) $b['email'], FILTER_VALIDATE_EMAIL)) {
        return 'Keine E-Mail-Adresse';
    }
    $texts = bs_tb_mail_texts();
    if (!isset($texts[$kind])) {
        return 'Unbekannt';
    }
    $time = date('H:i', strtotime((string) $b['start_at']));
    $short = format_date((string) $b['start_at']) . ' um ' . $time . ' Uhr';
    $details = rtrim(bs_tb_details($b)) . "\n\n";
    if (in_array($kind, ['request', 'booked', 'confirmed', 'moved', 'reminder'], true)) {
        $canCancel = bs_tb_can_cancel($b);
        $details .= ($canCancel ? 'Termin ansehen, in den Kalender eintragen oder absagen:' : 'Termin ansehen und in den Kalender eintragen:') . "\n" . bs_tb_link($b) . "\n\n";
        if (in_array($kind, ['booked', 'confirmed', 'moved', 'reminder'], true)) {
            $details .= $canCancel
                ? 'Falls du nicht kommen kannst, sag bitte bis ' . (int) bs_tb_opt('cancel') . " Stunden vorher über den Link ab.\n\n"
                : "Falls du nicht kommen kannst, gib uns bitte kurz Bescheid. Antworte einfach auf diese E-Mail.\n\n";
        }
    }
    if (in_array($kind, ['declined', 'cancelled'], true) && $b['source_url'] !== '') {
        $details .= "Gerne kannst du einen anderen Termin auswählen:\n" . $b['source_url'] . "\n\n";
    }
    $vars = [
        'name' => (string) $b['name'],
        'termin' => $short,
        'wann' => (date('Y-m-d', strtotime((string) $b['start_at'])) === date('Y-m-d', strtotime('+1 day')) ? 'morgen' : 'am ' . format_date((string) $b['start_at'])) . ' um ' . $time . ' Uhr',
        'leistung' => (string) $b['service_name'],
        'nachricht' => trim($msg),
        'details' => rtrim($details),
        'link' => bs_tb_link($b),
        'website' => site_name(),
    ];
    if (function_exists('mail_template')) {
        [$subject, $body] = mail_template('termin_' . $kind, $vars);
    } else {
        // Ältere CMS-Version ohne E-Mail-Gestaltung
        $fill = fn (string $s) => strtr($s, array_combine(array_map(fn ($k) => '{' . $k . '}', array_keys($vars)), array_values($vars)));
        $subject = $fill($texts[$kind][1]);
        $body = preg_replace("/\n{3,}/", "\n\n", $fill($texts[$kind][2]));
    }
    $replyTo = bs_tb_notify_to();
    return send_mail((string) $b['email'], $subject, $body, $replyTo !== '' ? ['reply_to' => $replyTo] : []);
}

/** Hinweis an dich. $kind: new, cancelled */
function bs_tb_mail_admin(array $b, string $kind): void
{
    $to = bs_tb_notify_to();
    if ($to === '') {
        return;
    }
    $short = date('d.m.', strtotime((string) $b['start_at'])) . ' um ' . date('H:i', strtotime((string) $b['start_at'])) . ' Uhr';
    if ($kind === 'new') {
        $subject = ($b['status'] === 'pending' ? 'Neue Terminanfrage: ' : 'Neue Buchung: ') . $b['service_name'] . ' am ' . $short;
        $body = ($b['status'] === 'pending' ? "Es gibt eine neue Terminanfrage. Bitte bestätige oder lehne sie in der Verwaltung ab.\n\n" : "Es gibt eine neue Buchung.\n\n");
    } else {
        $subject = 'Termin abgesagt: ' . $b['name'] . ' am ' . $short;
        $body = "Dieser Termin wurde vom Kunden abgesagt. Die Zeit ist wieder frei.\n\n";
    }
    $body .= bs_tb_details($b)
        . 'Name: ' . $b['name'] . "\n"
        . ($b['email'] !== '' ? 'E-Mail: ' . $b['email'] . "\n" : '')
        . ($b['phone'] !== '' ? 'Telefon: ' . $b['phone'] . "\n" : '')
        . (trim((string) $b['note']) !== '' ? "\nNachricht:\n" . $b['note'] . "\n" : '')
        . "\nAlle Termine: " . trusted_absolute_url(admin_url('plugin', ['slug' => 'terminbuchung'])) . "\n";
    send_mail($to, $subject, $body, filter_var((string) $b['email'], FILTER_VALIDATE_EMAIL) ? ['reply_to' => $b['email'], 'reply_name' => $b['name']] : []);
}

/** Kalenderdatei (.ics) */
function bs_tb_ics(array $bookings, bool $owner): string
{
    $esc = function (string $s): string {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $s);
    };
    $host = preg_replace('/[^a-z0-9.\-]/i', '', (string) parse_url(trusted_absolute_url('/'), PHP_URL_HOST)) ?: 'localhost';
    $out = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Baustein CMS//Terminbuchung//DE\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n";
    if ($owner) {
        $out .= 'X-WR-CALNAME:' . $esc('Termine ' . site_name()) . "\r\n";
    }
    foreach ($bookings as $b) {
        $summary = $owner ? ($b['status'] === 'pending' ? '(Anfrage) ' : '') . $b['service_name'] . ': ' . $b['name'] : $b['service_name'] . ' – ' . site_name();
        $desc = $owner
            ? trim(($b['phone'] !== '' ? 'Telefon: ' . $b['phone'] . "\n" : '') . ($b['email'] !== '' ? 'E-Mail: ' . $b['email'] . "\n" : '') . (string) $b['note'])
            : 'Termin ansehen oder absagen: ' . bs_tb_link($b);
        $lines = [
            'BEGIN:VEVENT',
            'UID:termin-' . (int) $b['id'] . '@' . $host,
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . gmdate('Ymd\THis\Z', strtotime((string) $b['start_at'])),
            'DTEND:' . gmdate('Ymd\THis\Z', strtotime((string) $b['end_at'])),
            'SUMMARY:' . $esc($summary),
            'STATUS:' . ($b['status'] === 'pending' ? 'TENTATIVE' : 'CONFIRMED'),
        ];
        if ($desc !== '') {
            $lines[] = 'DESCRIPTION:' . $esc($desc);
        }
        $lines[] = 'END:VEVENT';
        foreach ($lines as $l) {
            // Lange Zeilen nach 75 Zeichen umbrechen (Kalender-Regel)
            $chunks = [];
            while (strlen($l) > 74) {
                $cut = 74;
                while ($cut > 1 && (ord($l[$cut]) & 0xC0) === 0x80) {
                    $cut--;
                }
                $chunks[] = substr($l, 0, $cut);
                $l = ' ' . substr($l, $cut);
            }
            $chunks[] = $l;
            $out .= implode("\r\n", $chunks) . "\r\n";
        }
    }
    return $out . "END:VCALENDAR\r\n";
}

/** Erinnerungen am Vortag verschicken und alte Termine löschen – höchstens alle 15 Minuten */
function bs_tb_cron(): void
{
    if ((int) setting('tb_cron', '0') > time() - 900) {
        return;
    }
    set_setting('tb_cron', (string) time());
    if (bs_tb_opt('remind') === '1') {
        $rows = q_all("SELECT * FROM {tb_bookings} WHERE status = 'confirmed' AND reminded_at IS NULL AND email <> '' AND start_at > ? AND start_at <= ? AND created_at < ? ORDER BY start_at LIMIT 10",
            [now(), date('Y-m-d H:i:s', time() + 26 * 3600), date('Y-m-d H:i:s', time() - 12 * 3600)]);
        foreach ($rows as $b) {
            q('UPDATE {tb_bookings} SET reminded_at = ? WHERE id = ?', [now(), $b['id']]);
            bs_tb_mail_customer($b, 'reminder');
        }
    }
    $keep = (int) bs_tb_opt('keep');
    if ($keep > 0) {
        q('DELETE FROM {tb_bookings} WHERE end_at < ?', [date('Y-m-d H:i:s', time() - $keep * 86400)]);
    }
}

/* ---------------------------------------------------------------------------
 * Block „Terminbuchung“
 * ------------------------------------------------------------------------- */
register_block('terminbuchung', [
    'label' => 'Terminbuchung',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/><path d="m9 15 2 2 4-4"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Kunden wählen Leistung, Tag und Uhrzeit und buchen online',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Termin buchen', 'summary' => true],
        ['name' => 'text', 'type' => 'textarea', 'label' => 'Text (optional)', 'rows' => 2, 'default' => 'Such dir einfach einen freien Termin aus.'],
        ['name' => 'services', 'type' => 'text', 'label' => 'Nur diese Leistungen anbieten (optional)', 'placeholder' => 'z. B. Haarschnitt, Färben',
            'help' => 'Leer lassen = alle aktiven Leistungen. Die Leistungen, Zeiten und Einstellungen verwaltest du unter „Terminbuchung“ im Menü links.'],
        ['name' => 'show_note', 'type' => 'checkbox', 'label' => 'Feld „Nachricht“ anzeigen', 'default' => true, 'half' => true],
        ['name' => 'privacy', 'type' => 'checkbox', 'label' => 'Zustimmung zum Datenschutz abfragen', 'default' => true, 'half' => true],
        ['name' => 'privacy_url', 'type' => 'url', 'label' => 'Link zur Datenschutzerklärung', 'default' => '/datenschutz'],
    ],
    'render' => 'bs_tb_render_block',
]);

/** Leistungen für einen Block (ggf. auf die eingetragenen Namen beschränkt) */
function bs_tb_block_services(array $d): array
{
    $all = bs_tb_services();
    $want = array_filter(array_map(function ($s) {
        return function_exists('mb_strtolower') ? mb_strtolower(trim($s)) : strtolower(trim($s));
    }, explode(',', (string) bd($d, 'services'))), 'strlen');
    if (!$want) {
        return $all;
    }
    return array_values(array_filter($all, function ($s) use ($want) {
        return in_array(function_exists('mb_strtolower') ? mb_strtolower($s['name']) : strtolower($s['name']), $want, true);
    }));
}

function bs_tb_duration_label(int $min): string
{
    if ($min < 60 || $min % 30 !== 0) {
        return $min . ' Min.';
    }
    $h = $min / 60;
    return str_replace('.', ',', (string) $h) . ' Std.';
}

function bs_tb_render_block(array $d, array $b): string
{
    static $assets = false;
    bs_tb_install();
    $GLOBALS['BS_NO_CACHE'] = true; // freie Zeiten ändern sich ständig
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($b['id'] ?? ''));
    $current = page_info('post');
    $postId = (int) ($GLOBALS['BS_RENDER_POST'] ?? ($current['id'] ?? 0));
    $preview = !empty($GLOBALS['BS_PREVIEW']) || $postId === 0;
    $services = bs_tb_block_services($d);
    $mode = bs_tb_opt('mode');

    $h = '';
    if (!$assets) {
        $assets = true;
        $h .= bs_tb_assets();
    }
    $title = trim((string) bd($d, 'title'));
    $text = trim((string) bd($d, 'text'));
    $h .= '<div class="bs-tb" id="tb-' . e($bid) . '"';
    $state = $GLOBALS['BS_TB_FORM'][$bid] ?? ['errors' => [], 'values' => []];
    $v = $state['values'];
    $init = ['service' => (int) ($v['service'] ?? 0), 'date' => (string) ($v['date'] ?? ''), 'time' => (string) ($v['time'] ?? '')];
    $h .= ' data-days="' . e(url('terminbuchung/tage')) . '" data-times="' . e(url('terminbuchung/zeiten')) . '" data-init="' . e(json_encode($init)) . '">';
    if ($title !== '') {
        $h .= '<h2 class="bs-tb-title">' . e($title) . '</h2>';
    }
    if ($text !== '') {
        $h .= '<p class="bs-tb-intro">' . nl2br(e($text)) . '</p>';
    }
    if (!$services) {
        return $h . '<p class="cf-note">Gerade können keine Termine online gebucht werden.' . (user_can('manage_settings') ? ' (Hinweis für dich: Lege unter „Terminbuchung“ → „Leistungen“ mindestens eine aktive Leistung an.)' : '') . '</p></div>';
    }
    if ($state['errors']) {
        $h .= '<div class="cf-errors" role="alert"><ul style="margin:0">';
        foreach ($state['errors'] as $err) {
            $h .= '<li>' . e($err) . '</li>';
        }
        $h .= '</ul></div>';
    }
    if ($preview) {
        $h .= '<p class="cf-note">Hinweis: In der Vorschau kann nicht gebucht werden.</p>';
    }
    $h .= '<noscript><p class="cf-note">Für die Terminbuchung muss JavaScript in deinem Browser eingeschaltet sein.</p></noscript>';
    $id = function (string $f) use ($bid): string {
        return 'tb-' . $bid . '-' . $f;
    };
    $h .= '<form method="post" action="#tb-' . e($bid) . '" class="cf bs-tb-form" novalidate>'
        . '<input type="hidden" name="bs_form" value="terminbuchung">'
        . '<input type="hidden" name="bs_block" value="' . e($bid) . '">'
        . '<input type="hidden" name="bs_post" value="' . $postId . '">'
        . '<input type="hidden" name="bs_ts" value="' . e(form_token()) . '">'
        . '<input type="hidden" name="tb_date" value="">'
        . '<input type="hidden" name="tb_time" value="">'
        . '<div class="cf-hp" aria-hidden="true"><label for="' . $id('web') . '">Bitte leer lassen</label><input type="text" id="' . $id('web') . '" name="website" value="" tabindex="-1" autocomplete="off"></div>';

    $n = 1;
    if (count($services) === 1) {
        $s = $services[0];
        $meta = bs_tb_duration_label((int) $s['duration']) . (trim((string) $s['price']) !== '' ? ' · ' . $s['price'] : '');
        $h .= '<input type="hidden" name="tb_service" value="' . (int) $s['id'] . '" data-name="' . e($s['name']) . '" data-single="1">'
            . '<p class="bs-tb-single"><strong>' . e($s['name']) . '</strong> <span>' . e($meta) . '</span></p>';
    } else {
        $h .= '<fieldset class="bs-tb-step"><legend><span class="bs-tb-num" aria-hidden="true">' . $n++ . '</span> Was möchtest du buchen?</legend><div class="bs-tb-services">';
        foreach ($services as $s) {
            $meta = bs_tb_duration_label((int) $s['duration']) . (trim((string) $s['price']) !== '' ? ' · ' . $s['price'] : '');
            $h .= '<label class="bs-tb-service"><input type="radio" name="tb_service" value="' . (int) $s['id'] . '" data-name="' . e($s['name']) . '"' . ($init['service'] === (int) $s['id'] ? ' checked' : '') . '>'
                . '<span class="bs-tb-sbody"><span class="bs-tb-sname">' . e($s['name']) . '</span><span class="bs-tb-smeta">' . e($meta) . '</span>'
                . (trim((string) $s['description']) !== '' ? '<span class="bs-tb-sdesc">' . e(trim((string) $s['description'])) . '</span>' : '')
                . '</span></label>';
        }
        $h .= '</div></fieldset>';
    }

    $h .= '<fieldset class="bs-tb-step" data-step="date" hidden><legend><span class="bs-tb-num" aria-hidden="true">' . $n++ . '</span> An welchem Tag?</legend>'
        . '<div class="bs-tb-cal"><div class="bs-tb-calhead">'
        . '<button type="button" class="bs-tb-nav" data-dir="-1" aria-label="Vorheriger Monat">‹</button>'
        . '<strong class="bs-tb-month" aria-live="polite"></strong>'
        . '<button type="button" class="bs-tb-nav" data-dir="1" aria-label="Nächster Monat">›</button></div>'
        . '<div class="bs-tb-grid"></div><p class="bs-tb-calnote" aria-live="polite"></p></div></fieldset>';

    $h .= '<fieldset class="bs-tb-step" data-step="time" hidden><legend><span class="bs-tb-num" aria-hidden="true">' . $n++ . '</span> Um wie viel Uhr?</legend>'
        . '<p class="bs-tb-daylabel"></p><div class="bs-tb-times" aria-live="polite"></div></fieldset>';

    $phone = bs_tb_opt('phone');
    $h .= '<fieldset class="bs-tb-step" data-step="details" hidden><legend><span class="bs-tb-num" aria-hidden="true">' . $n++ . '</span> Deine Angaben</legend>'
        . '<p class="bs-tb-summary" aria-live="polite"></p>'
        . '<div class="cf-row">'
        . '<div class="cf-field"><label for="' . $id('name') . '">Name *</label><input type="text" id="' . $id('name') . '" name="tb_name" value="' . e((string) ($v['name'] ?? '')) . '" required maxlength="100" autocomplete="name"></div>'
        . '<div class="cf-field"><label for="' . $id('email') . '">E-Mail *</label><input type="email" id="' . $id('email') . '" name="tb_email" value="' . e((string) ($v['email'] ?? '')) . '" required maxlength="190" autocomplete="email"></div>'
        . '</div>';
    if ($phone !== 'hidden') {
        $h .= '<div class="cf-field"><label for="' . $id('phone') . '">Telefon' . ($phone === 'required' ? ' *' : ' (optional)') . '</label><input type="tel" id="' . $id('phone') . '" name="tb_phone" value="' . e((string) ($v['phone'] ?? '')) . '" maxlength="40" autocomplete="tel"' . ($phone === 'required' ? ' required' : '') . '></div>';
    }
    if (bd_bool($d, 'show_note', true)) {
        $h .= '<div class="cf-field"><label for="' . $id('note') . '">Nachricht (optional)</label><textarea id="' . $id('note') . '" name="tb_note" rows="3" maxlength="1000">' . e((string) ($v['note'] ?? '')) . '</textarea></div>';
    }
    if (bd_bool($d, 'privacy', true)) {
        $purl = resolve_link((string) bd($d, 'privacy_url', '/datenschutz'));
        $link = $purl !== '' ? '<a href="' . e($purl) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : 'Datenschutzerklärung';
        $h .= '<label class="cf-check"><input type="checkbox" name="tb_privacy" value="1" required' . (!empty($v['privacy']) ? ' checked' : '') . '>'
            . '<span>Ich habe die ' . $link . ' gelesen und bin einverstanden, dass meine Angaben für die Terminvereinbarung gespeichert werden. *</span></label>';
    }
    $h .= '<div class="cf-actions"><button type="submit" class="btn btn-primary"' . ($preview ? ' disabled' : '') . '>' . ($mode === 'auto' ? 'Termin verbindlich buchen' : 'Termin anfragen') . '</button>'
        . '<small>' . ($mode === 'auto' ? 'Du bekommst sofort eine Bestätigung per E-Mail.' : 'Wir bestätigen deinen Termin per E-Mail.') . '</small></div>'
        . '</fieldset></form></div>';
    return $h;
}

function bs_tb_assets(): string
{
    return <<<'HTML'
<style>
.bs-tb{scroll-margin-top:calc(var(--header-h,70px) + 1.5rem)}
.bs-tb-title{margin:0 0 .35rem}
.bs-tb-intro{color:var(--muted);margin:0 0 1.4rem}
.bs-tb-form{gap:0}
.bs-tb-step{border:0;margin:0;padding:1.3rem 0 1.5rem;border-top:1px solid var(--border);min-width:0;scroll-margin-top:calc(var(--header-h,70px) + .5rem)}
.bs-tb-step:first-of-type{border-top:0;padding-top:.2rem}
.bs-tb-step legend{display:flex;align-items:center;gap:.6rem;font-weight:700;font-size:1.08rem;padding:0;margin:0 0 .9rem;float:left;width:100%}
.bs-tb-step legend + *{clear:left}
.bs-tb-num{display:inline-grid;place-items:center;width:1.75rem;height:1.75rem;border-radius:50%;background:var(--accent);color:var(--accent-contrast);font-size:.88rem;flex:none}
.bs-tb-single{margin:0 0 1.2rem;padding:.8rem 1rem;border:1px solid var(--border);border-radius:min(var(--radius),12px);background:var(--surface)}
.bs-tb-single span{color:var(--muted)}
.bs-tb-services{display:grid;gap:.6rem}
.bs-tb-service{display:flex;gap:.75rem;align-items:flex-start;padding:.85rem 1rem;border:1.5px solid var(--border);border-radius:min(var(--radius),12px);background:var(--surface);cursor:pointer;transition:border-color .15s}
.bs-tb-service:hover{border-color:color-mix(in srgb,var(--accent) 55%,var(--border))}
.bs-tb-service:has(input:checked){border-color:var(--accent);box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 16%,transparent)}
.bs-tb-service input{margin-top:.25rem;accent-color:var(--accent);width:1.1rem;height:1.1rem;flex:none}
.bs-tb-sbody{display:grid;gap:.15rem;line-height:1.45}
.bs-tb-sname{font-weight:650}
.bs-tb-smeta{color:var(--muted);font-size:.9rem}
.bs-tb-sdesc{color:var(--muted);font-size:.9rem;margin-top:.2rem}
.bs-tb-cal{max-width:400px}
.bs-tb-calhead{display:flex;align-items:center;justify-content:space-between;margin-bottom:.6rem}
.bs-tb-month{font-size:1.02rem}
.bs-tb-nav{width:2.4rem;height:2.4rem;border-radius:50%;border:1px solid var(--border);background:var(--surface);color:inherit;font-size:1.3rem;line-height:1;cursor:pointer}
.bs-tb-nav:hover:not(:disabled){border-color:var(--accent);color:var(--accent)}
.bs-tb-nav:disabled{opacity:.35;cursor:default}
.bs-tb-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px}
.bs-tb-grid[aria-busy=true]{opacity:.5}
.bs-tb-wd{text-align:center;font-size:.76rem;font-weight:650;color:var(--muted);padding:.2rem 0}
.bs-tb-day{aspect-ratio:1;min-height:2.4rem;border:0;border-radius:min(var(--radius),10px);background:transparent;color:var(--muted);font:inherit;font-size:.95rem;cursor:default;opacity:.45;position:relative}
.bs-tb-day.is-free{opacity:1;color:var(--text);font-weight:650;background:color-mix(in srgb,var(--accent) 11%,transparent);cursor:pointer}
.bs-tb-day.is-free:hover{background:color-mix(in srgb,var(--accent) 22%,transparent)}
.bs-tb-day.is-today::after{content:"";position:absolute;left:50%;bottom:16%;width:4px;height:4px;margin-left:-2px;border-radius:50%;background:currentColor}
.bs-tb-day[aria-pressed=true]{background:var(--accent);color:var(--accent-contrast)}
.bs-tb-day:focus-visible,.bs-tb-time:focus-visible,.bs-tb-nav:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.bs-tb-calnote{color:var(--muted);font-size:.9rem;margin:.6rem 0 0;min-height:1.2em}
.bs-tb-daylabel{margin:0 0 .7rem;color:var(--muted)}
.bs-tb-times{display:grid;grid-template-columns:repeat(auto-fill,minmax(5.2rem,1fr));gap:.45rem}
.bs-tb-time{padding:.6rem .4rem;border:1.5px solid var(--border);border-radius:min(var(--btn-radius,10px),10px);background:var(--surface);color:inherit;font:inherit;font-weight:600;font-variant-numeric:tabular-nums;cursor:pointer}
.bs-tb-time:hover{border-color:var(--accent)}
.bs-tb-time[aria-pressed=true]{background:var(--accent);border-color:var(--accent);color:var(--accent-contrast)}
.bs-tb-empty{grid-column:1/-1;color:var(--muted);margin:0}
.bs-tb-summary{margin:0 0 1.1rem;padding:.8rem 1rem;border-left:3px solid var(--accent);background:color-mix(in srgb,var(--accent) 7%,transparent);border-radius:0 min(var(--radius),10px) min(var(--radius),10px) 0}
.bs-tb [data-step=details]{display:flex;flex-direction:column;gap:1rem}
.bs-tb [data-step=details][hidden]{display:none}
.bs-tb [data-step=details] legend{margin-bottom:0}
.bg-dark .bs-tb-service,.bg-accent .bs-tb-service,.bg-dark .bs-tb-time,.bg-accent .bs-tb-time,.bg-dark .bs-tb-nav,.bg-accent .bs-tb-nav{background:transparent;border-color:rgba(255,255,255,.35)}
.bg-dark .bs-tb-day.is-free,.bg-accent .bs-tb-day.is-free{color:inherit;background:rgba(255,255,255,.14)}
.bg-accent .bs-tb-num,.bg-accent .bs-tb-day[aria-pressed=true],.bg-accent .bs-tb-time[aria-pressed=true]{background:var(--accent-contrast);color:var(--accent)}
@media (max-width:520px){.bs-tb-cal{max-width:none}}
@media (prefers-reduced-motion:no-preference){.bs-tb-step[data-step]:not([hidden]){animation:bs-tb-in .25s ease-out}@keyframes bs-tb-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}}
</style>
<script>
(function () {
  var WD = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
  function fmt(iso) {
    return new Date(iso + 'T12:00:00').toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  function init(root) {
    var form = root.querySelector('form');
    if (!form) return;
    var stepDate = root.querySelector('[data-step=date]');
    var stepTime = root.querySelector('[data-step=time]');
    var stepDetails = root.querySelector('[data-step=details]');
    var grid = root.querySelector('.bs-tb-grid');
    var monthLabel = root.querySelector('.bs-tb-month');
    var calNote = root.querySelector('.bs-tb-calnote');
    var navs = root.querySelectorAll('.bs-tb-nav');
    var timesBox = root.querySelector('.bs-tb-times');
    var dayLabel = root.querySelector('.bs-tb-daylabel');
    var summary = root.querySelector('.bs-tb-summary');
    var dateInput = form.elements.tb_date, timeInput = form.elements.tb_time;
    var st = { service: 0, name: '', month: '', date: '', time: '' };
    var initial = {};
    try { initial = JSON.parse(root.dataset.init || '{}'); } catch (e) {}
    var today = new Date();
    var todayIso = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
    var req = 0;

    function api(base, params) {
      var u = new URL(base, location.href);
      Object.keys(params).forEach(function (k) { u.searchParams.set(k, params[k]); });
      return fetch(u, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
        if (!r.ok) throw new Error(r.status);
        return r.json();
      });
    }
    function reveal(el, focus) {
      el.hidden = false;
      if (focus && window.matchMedia('(max-width: 760px)').matches) {
        el.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
      }
    }
    function selectService(id, name, keep) {
      st.service = id; st.name = name;
      if (!keep) { st.date = ''; st.time = ''; dateInput.value = ''; timeInput.value = ''; }
      stepTime.hidden = true; stepDetails.hidden = true;
      reveal(stepDate, !keep);
      loadMonth(keep && st.date ? st.date.slice(0, 7) : '');
    }
    function loadMonth(month) {
      var my = ++req;
      grid.setAttribute('aria-busy', 'true');
      calNote.textContent = 'Freie Tage werden geladen …';
      api(root.dataset.days, { leistung: st.service, monat: month }).then(function (d) {
        if (my !== req) return;
        st.month = d.month;
        renderMonth(d);
        if (st.date && d.days[st.date]) pickDate(st.date, true);
      }).catch(function () {
        calNote.textContent = 'Die freien Termine konnten nicht geladen werden. Bitte lade die Seite neu.';
        grid.removeAttribute('aria-busy');
      });
    }
    function renderMonth(d) {
      monthLabel.textContent = d.label;
      navs[0].disabled = !d.prev; navs[1].disabled = !d.next;
      grid.innerHTML = '';
      WD.forEach(function (w) { var s = document.createElement('span'); s.className = 'bs-tb-wd'; s.textContent = w; s.setAttribute('aria-hidden', 'true'); grid.appendChild(s); });
      var first = new Date(d.month + '-01T12:00:00');
      var offset = (first.getDay() + 6) % 7;
      for (var i = 0; i < offset; i++) grid.appendChild(document.createElement('span'));
      var nDays = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
      var free = 0;
      for (var day = 1; day <= nDays; day++) {
        var iso = d.month + '-' + String(day).padStart(2, '0');
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'bs-tb-day'; b.textContent = day; b.dataset.date = iso;
        if (iso === todayIso) b.className += ' is-today';
        if (d.days[iso]) {
          free++;
          b.className += ' is-free';
          b.setAttribute('aria-pressed', iso === st.date ? 'true' : 'false');
          b.setAttribute('aria-label', fmt(iso) + ', freie Termine');
          b.addEventListener('click', function () { pickDate(this.dataset.date, false); });
        } else {
          b.disabled = true;
          b.setAttribute('aria-label', fmt(iso) + ', nichts frei');
        }
        grid.appendChild(b);
      }
      grid.removeAttribute('aria-busy');
      calNote.textContent = free ? '' : (d.next ? 'In diesem Monat ist nichts mehr frei. Schau im nächsten Monat nach.' : 'Gerade sind keine Termine frei.');
    }
    function pickDate(iso, keepTime) {
      st.date = iso; dateInput.value = iso;
      grid.querySelectorAll('.bs-tb-day.is-free').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.date === iso ? 'true' : 'false'); });
      if (!keepTime) { st.time = ''; timeInput.value = ''; }
      stepDetails.hidden = true;
      dayLabel.textContent = fmt(iso);
      timesBox.innerHTML = '';
      reveal(stepTime, !keepTime);
      var my = ++req;
      api(root.dataset.times, { leistung: st.service, datum: iso }).then(function (d) {
        if (my !== req) return;
        timesBox.innerHTML = '';
        if (!d.times.length) {
          var p = document.createElement('p'); p.className = 'bs-tb-empty'; p.textContent = 'An diesem Tag ist leider nichts mehr frei.'; timesBox.appendChild(p);
          return;
        }
        d.times.forEach(function (t) {
          var b = document.createElement('button');
          b.type = 'button'; b.className = 'bs-tb-time'; b.textContent = t; b.dataset.time = t;
          b.setAttribute('aria-pressed', 'false');
          b.setAttribute('aria-label', t + ' Uhr');
          b.addEventListener('click', function () { pickTime(this.dataset.time, false); });
          timesBox.appendChild(b);
        });
        if (keepTime && st.time && d.times.indexOf(st.time) >= 0) pickTime(st.time, true);
      }).catch(function () {
        timesBox.innerHTML = '<p class="bs-tb-empty">Die Uhrzeiten konnten nicht geladen werden. Bitte versuche es noch einmal.</p>';
      });
    }
    function pickTime(t, keep) {
      st.time = t; timeInput.value = t;
      timesBox.querySelectorAll('.bs-tb-time').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.time === t ? 'true' : 'false'); });
      summary.textContent = st.name + ' · ' + fmt(st.date) + ' um ' + t + ' Uhr';
      reveal(stepDetails, !keep);
      if (!keep) { var f = stepDetails.querySelector('input:not([type=hidden])'); if (f && !window.matchMedia('(max-width: 760px)').matches) f.focus({ preventScroll: true }); }
    }
    navs.forEach(function (n) {
      n.addEventListener('click', function () {
        var p = st.month.split('-'), dt = new Date(+p[0], +p[1] - 1 + (+this.dataset.dir), 1);
        loadMonth(dt.getFullYear() + '-' + String(dt.getMonth() + 1).padStart(2, '0'));
      });
    });
    form.addEventListener('change', function (e) {
      if (e.target.name === 'tb_service') selectService(+e.target.value, e.target.dataset.name, false);
    });
    form.addEventListener('submit', function (e) {
      if (!dateInput.value || !timeInput.value) { e.preventDefault(); calNote.textContent = 'Bitte wähle zuerst einen Tag und eine Uhrzeit.'; return; }
      if (!form.reportValidity()) { e.preventDefault(); return; }
      var btn = form.querySelector('[type=submit]'); setTimeout(function () { btn.disabled = true; }, 0);
    });
    var single = form.querySelector('input[name=tb_service][data-single]');
    var chosen = single || form.querySelector('input[name=tb_service]:checked');
    if (initial.date) { st.date = initial.date; st.time = initial.time || ''; }
    if (chosen) selectService(+chosen.value, chosen.dataset.name, !!initial.date);
  }
  function start() { document.querySelectorAll('.bs-tb').forEach(init); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
</script>
HTML;
}

/* Buchung abgeschickt ---------------------------------------------------------- */
add_action('before_route', function () {
    if (!is_post() || ($_POST['bs_form'] ?? '') !== 'terminbuchung') {
        return;
    }
    $bid = preg_replace('/[^a-z0-9]/i', '', (string) ($_POST['bs_block'] ?? ''));
    $post = get_post_by_id((int) ($_POST['bs_post'] ?? 0));
    if ($bid === '' || !$post || $post['status'] !== 'published') {
        return;
    }
    $block = null;
    walk_blocks(post_blocks($post), function ($b) use ($bid, &$block) {
        if (($b['id'] ?? '') === $bid && ($b['type'] ?? '') === 'terminbuchung') {
            $block = $b;
        }
    });
    if (!$block) {
        return;
    }
    bs_tb_install();
    $GLOBALS['BS_NO_CACHE'] = true;
    $d = is_array($block['data'] ?? null) ? $block['data'] : [];
    $in = function (string $k, int $max): string {
        return mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST[$k] ?? ''))), $max);
    };
    $v = [
        'service' => (int) ($_POST['tb_service'] ?? 0),
        'date' => $in('tb_date', 10),
        'time' => $in('tb_time', 5),
        'name' => str_replace(["\r", "\n"], ' ', $in('tb_name', 100)),
        'email' => strtolower($in('tb_email', 190)),
        'phone' => bs_tb_opt('phone') !== 'hidden' ? $in('tb_phone', 40) : '',
        'note' => bd_bool($d, 'show_note', true) ? $in('tb_note', 1000) : '',
        'privacy' => !empty($_POST['tb_privacy']),
    ];
    $age = form_token_age((string) ($_POST['bs_ts'] ?? ''));
    if (trim((string) ($_POST['website'] ?? '')) !== '' || ($age >= 0 && $age < 3)) {
        header('Location: ' . current_url_with([]), true, 303);
        exit;
    }
    $errors = [];
    $service = null;
    foreach (bs_tb_block_services($d) as $s) {
        if ((int) $s['id'] === $v['service']) {
            $service = $s;
        }
    }
    if ($age < 0) {
        $errors[] = 'Das Formular war zu lange geöffnet. Bitte wähle den Termin noch einmal aus.';
    }
    if (!$service) {
        $errors[] = 'Bitte wähle aus, was du buchen möchtest.';
    }
    if (!bs_tb_valid_date($v['date']) || !bs_tb_valid_time($v['time'])) {
        $errors[] = 'Bitte wähle einen Tag und eine Uhrzeit.';
    }
    if ($v['name'] === '') {
        $errors[] = 'Bitte gib deinen Namen an.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Bitte gib eine gültige E-Mail-Adresse an.';
    }
    if (bs_tb_opt('phone') === 'required' && $v['phone'] === '') {
        $errors[] = 'Bitte gib deine Telefonnummer an.';
    }
    if (bd_bool($d, 'privacy', true) && !$v['privacy']) {
        $errors[] = 'Bitte stimme der Datenschutzerklärung zu.';
    }
    if (!$errors && rate_limit_exceeded('termin', 6, 60)) {
        $errors[] = 'Von deinem Anschluss kamen gerade sehr viele Buchungen. Bitte versuche es später noch einmal oder ruf uns an.';
    }
    if (!$errors && (int) q_val("SELECT COUNT(*) FROM {tb_bookings} WHERE email = ? AND status = 'pending' AND start_at > ?", [$v['email'], now()]) >= 3) {
        $errors[] = 'Du hast schon mehrere offene Anfragen. Bitte warte, bis wir sie bestätigt haben, oder ruf uns an.';
    }
    $booking = null;
    if (!$errors) {
        // Gleichzeitige Buchungen nacheinander prüfen, damit keine Zeit doppelt vergeben wird
        $lock = @fopen(CMS_ROOT . '/data/terminbuchung.lock', 'c');
        if ($lock) {
            flock($lock, LOCK_EX);
        }
        if (!in_array($v['time'], bs_tb_slots($service, $v['date']), true)) {
            $errors[] = 'Diese Uhrzeit ist leider gerade vergeben worden. Bitte wähle eine andere.';
            $v['time'] = '';
        } else {
            $start = strtotime($v['date'] . ' ' . $v['time'] . ':00');
            $id = db_insert('tb_bookings', [
                'service_id' => (int) $service['id'],
                'service_name' => (string) $service['name'],
                'start_at' => date('Y-m-d H:i:s', $start),
                'end_at' => date('Y-m-d H:i:s', $start + max(5, (int) $service['duration']) * 60),
                'name' => $v['name'],
                'email' => $v['email'],
                'phone' => $v['phone'],
                'note' => $v['note'],
                'status' => bs_tb_opt('mode') === 'auto' ? 'confirmed' : 'pending',
                'source_url' => mb_safe_substr(trusted_absolute_url(current_url_with([])), 250),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $booking = q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$id]);
        }
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
    if ($errors || !$booking) {
        $GLOBALS['BS_TB_FORM'][$bid] = ['errors' => $errors ?: ['Das hat leider nicht geklappt. Bitte versuche es noch einmal.'], 'values' => $v];
        return;
    }
    rate_limit_hit('termin');
    bs_tb_mail_customer($booking, $booking['status'] === 'confirmed' ? 'booked' : 'request');
    bs_tb_mail_admin($booking, 'new');
    do_action('terminbuchung_new', $booking);
    header('Location: ' . bs_tb_link($booking, 'terminbuchung/buchung', ['neu' => 1]), true, 303);
    exit;
});

/* Kleine Hausmeister-Aufgaben bei Seitenaufrufen ------------------------------ */
add_action('before_route', function () {
    if (setting('terminbuchung_db', '') === '1' && !is_post()) {
        bs_tb_cron();
    }
}, 50);

/* ---------------------------------------------------------------------------
 * Adressen: freie Tage/Zeiten (für den Kalender), Buchung ansehen/absagen, Kalenderdateien
 * ------------------------------------------------------------------------- */
function bs_tb_page(string $title, string $html): void
{
    $GLOBALS['BS_NO_CACHE'] = true;
    header('Cache-Control: private, no-store');
    $fake = ['id' => 0, 'type' => 'page', 'title' => $title, 'slug' => 'termin', 'content' => '[]', 'excerpt' => '', 'meta_description' => '',
        'featured_image' => '', 'template' => 'default', 'status' => 'published', 'parent_id' => null, 'created_at' => now(), 'updated_at' => now(), 'published_at' => now()];
    set_page(['title' => $title, 'description' => '', 'post' => $fake, 'noindex' => true, 'body_class' => ['page', 'terminbuchung-page']]);
    $style = '<style>.bs-tb-page{max-width:600px}.bs-tb-page p{margin:0 0 1rem}.bs-tb-card{border:1px solid var(--border);border-radius:var(--radius);padding:1.2rem 1.4rem;margin:0 0 1.4rem;background:var(--surface)}'
        . '.bs-tb-card dl{display:grid;grid-template-columns:max-content 1fr;gap:.45rem 1.2rem;margin:0}.bs-tb-card dt{color:var(--muted)}.bs-tb-card dd{margin:0;font-weight:600}'
        . '.bs-tb-state{display:inline-block;font-size:.82rem;font-weight:700;padding:.2em .7em;border-radius:99px;margin-bottom:.9rem}'
        . '.bs-tb-state.s-confirmed{background:#e7f6ec;color:#17643a}.bs-tb-state.s-pending{background:#fdf3dc;color:#8a5300}.bs-tb-state.s-cancelled,.bs-tb-state.s-declined{background:#f1f2f4;color:#5b6270}'
        . '.bs-tb-page .btn-row{display:flex;flex-wrap:wrap;gap:.7rem;margin-top:1.2rem}</style>';
    render_page('page', ['post' => $fake, 'blocks_html' => '<section class="blk"><div class="blk-inner w-narrow">' . $style . '<div class="bs-tb-page">' . $html . '</div></div></section>', 'is_preview' => false, 'breadcrumbs' => []]);
}

add_filter('custom_route', function ($handled, $route) {
    if ($handled || strpos((string) $route, 'terminbuchung/') !== 0) {
        return $handled;
    }
    $sub = substr((string) $route, 14);
    if (!in_array($sub, ['tage', 'zeiten', 'buchung', 'kalender.ics', 'feed.ics'], true)) {
        return $handled;
    }
    bs_tb_install();
    $GLOBALS['BS_NO_CACHE'] = true;
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');

    if ($sub === 'tage' || $sub === 'zeiten') {
        $service = bs_tb_service((int) ($_GET['leistung'] ?? 0));
        if (!$service) {
            json_response(['error' => 'Unbekannte Leistung'], 404);
        }
        if ($sub === 'zeiten') {
            $date = (string) ($_GET['datum'] ?? '');
            json_response(['times' => bs_tb_valid_date($date) ? bs_tb_slots($service, $date) : []]);
        }
        $month = (string) ($_GET['monat'] ?? '');
        $maxMonth = date('Y-m', strtotime('+' . max(1, (int) bs_tb_opt('days')) . ' days'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            // Ohne Angabe: der erste Monat mit freien Tagen
            $month = date('Y-m');
            for ($i = 0; $i < 13; $i++) {
                $m = bs_tb_month($service, $month);
                if ((array) $m['days'] || $month >= $maxMonth) {
                    json_response($m);
                }
                $month = date('Y-m', strtotime($month . '-01 +1 month'));
            }
            $month = date('Y-m');
        }
        $month = max(date('Y-m'), min($maxMonth, $month));
        json_response(bs_tb_month($service, $month));
    }

    if ($sub === 'feed.ics') {
        $key = (string) setting('tb_feed_key', '');
        if ($key === '' || !hash_equals($key, (string) ($_GET['k'] ?? ''))) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Nicht gefunden.';
            return true;
        }
        $rows = q_all("SELECT * FROM {tb_bookings} WHERE status IN ('pending', 'confirmed') AND start_at > ? ORDER BY start_at LIMIT 2000", [date('Y-m-d H:i:s', time() - 30 * 86400)]);
        header('Content-Type: text/calendar; charset=utf-8');
        echo bs_tb_ics($rows, true);
        return true;
    }

    $b = bs_tb_from_link();
    if ($sub === 'kalender.ics') {
        if (!$b) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Nicht gefunden.';
            return true;
        }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="termin.ics"');
        echo bs_tb_ics([$b], false);
        return true;
    }

    // Buchung ansehen und absagen
    $home = '<a class="btn btn-outline" href="' . e(url('')) . '">Zur Startseite</a>';
    if (!$b) {
        bs_tb_page('Termin', '<p>Dieser Link funktioniert leider nicht. Bitte kopiere ihn vollständig aus der E-Mail in die Adresszeile deines Browsers.</p><p class="btn-row">' . $home . '</p>');
        return true;
    }
    $notice = '';
    if (is_post() && ($_POST['action'] ?? '') === 'cancel') {
        if (bs_tb_can_cancel($b)) {
            db_update('tb_bookings', ['status' => 'cancelled', 'updated_at' => now()], 'id = ?', [$b['id']]);
            $b = q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$b['id']]);
            bs_tb_mail_customer($b, 'cancelled_self');
            bs_tb_mail_admin($b, 'cancelled');
        }
        if ($b['status'] === 'cancelled') {
            header('Location: ' . bs_tb_link($b, 'terminbuchung/buchung', ['abgesagt' => 1]), true, 303);
            exit;
        }
        $notice = '<div class="cf-errors" role="alert" style="margin-bottom:1.2rem">Dieser Termin kann nicht mehr online abgesagt werden. Bitte melde dich direkt bei uns.</div>';
    }
    if (isset($_GET['abgesagt']) && $b['status'] === 'cancelled') {
        $notice = '<div class="cf-success" role="status" style="margin-bottom:1.2rem"><span aria-hidden="true">✓</span><p>Dein Termin ist abgesagt. Danke, dass du Bescheid gegeben hast!</p></div>';
    }
    $states = ['pending' => 'Angefragt – wartet auf Bestätigung', 'confirmed' => 'Bestätigt', 'cancelled' => 'Abgesagt', 'declined' => 'Nicht möglich'];
    $title = 'Dein Termin';
    if (isset($_GET['neu']) && !is_post()) {
        $title = $b['status'] === 'confirmed' ? 'Dein Termin ist gebucht' : 'Danke für deine Anfrage';
        $notice = '<p>' . ($b['status'] === 'confirmed'
            ? 'Wir freuen uns auf dich! Eine Bestätigung ist unterwegs an <strong>' . e((string) $b['email']) . '</strong>.'
            : 'Wir haben deine Anfrage erhalten und melden uns per E-Mail an <strong>' . e((string) $b['email']) . '</strong>, sobald wir den Termin bestätigt haben.') . '</p>';
    }
    $s = bs_tb_service((int) $b['service_id'], false);
    $h = $notice . '<div class="bs-tb-card"><span class="bs-tb-state s-' . e((string) $b['status']) . '">' . e($states[$b['status']] ?? $b['status']) . '</span><dl>'
        . '<dt>Was</dt><dd>' . e((string) $b['service_name']) . '</dd>'
        . '<dt>Wann</dt><dd>' . e(bs_tb_when($b)) . '</dd>'
        . ($s && trim((string) $s['price']) !== '' ? '<dt>Preis</dt><dd>' . e((string) $s['price']) . '</dd>' : '')
        . '<dt>Name</dt><dd>' . e((string) $b['name']) . '</dd></dl></div>';
    $active = in_array($b['status'], ['pending', 'confirmed'], true) && strtotime((string) $b['end_at']) > time();
    $h .= '<div class="btn-row">';
    if ($active) {
        $h .= '<a class="btn btn-primary" href="' . e(bs_tb_link($b, 'terminbuchung/kalender.ics')) . '">In meinen Kalender eintragen</a>';
    } elseif (in_array($b['status'], ['cancelled', 'declined'], true) && preg_match('~^https?://~', (string) $b['source_url'])) {
        $h .= '<a class="btn btn-primary" href="' . e((string) $b['source_url']) . '">Neuen Termin aussuchen</a>';
    }
    $h .= $home . '</div>';
    if ($active) {
        if (bs_tb_can_cancel($b)) {
            $h .= '<form method="post" style="margin-top:2rem" onsubmit="return confirm(\'Termin wirklich absagen?\')"><input type="hidden" name="id" value="' . (int) $b['id'] . '"><input type="hidden" name="t" value="' . e(bs_tb_sig($b)) . '"><input type="hidden" name="action" value="cancel">'
                . '<p style="color:var(--muted)">Du kannst nicht kommen? Dann sag den Termin bitte ab, damit jemand anderes ihn bekommen kann.</p>'
                . '<button type="submit" class="btn btn-outline">Termin absagen</button></form>';
        } else {
            $h .= '<p style="margin-top:2rem;color:var(--muted)">Du kannst nicht kommen? Bitte melde dich direkt bei uns.</p>';
        }
    }
    bs_tb_page($title, $h);
    return true;
});

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */
function bs_tb_pending(): int
{
    if (setting('terminbuchung_db', '') !== '1') {
        return 0;
    }
    try {
        return (int) q_val("SELECT COUNT(*) FROM {tb_bookings} WHERE status = 'pending' AND end_at > ?", [now()]);
    } catch (Throwable $e) {
        return 0;
    }
}

add_filter('admin_nav', function (array $nav) {
    foreach ($nav as $i => $item) {
        if (($item['key'] ?? '') === 'plugin:terminbuchung') {
            $n = bs_tb_pending();
            $nav[$i]['badge'] = $n;
            if ($n) {
                $nav[$i]['badge_title'] = $n === 1 ? '1 offene Anfrage' : $n . ' offene Anfragen';
            }
        }
    }
    return $nav;
});

function bs_tb_badge(string $status): string
{
    $map = ['pending' => ['badge-scheduled', 'Anfrage'], 'confirmed' => ['badge-published', 'Bestätigt'], 'cancelled' => ['badge-draft', 'Abgesagt'], 'declined' => ['badge-draft', 'Abgelehnt']];
    [$c, $l] = $map[$status] ?? ['', $status];
    return '<span class="badge ' . $c . '">' . e($l) . '</span>';
}

add_admin_page('terminbuchung', 'Terminbuchung', function () {
    bs_tb_install();
    bs_tb_cron();
    $base = admin_url('plugin', ['slug' => 'terminbuchung']);
    $tab = (string) ($_GET['tab'] ?? 'termine');
    if (!in_array($tab, ['termine', 'leistungen', 'zeiten', 'einstellungen'], true)) {
        $tab = 'termine';
    }

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        $back = (string) ($_POST['back'] ?? '');
        $backUrl = $base . (preg_match('/^[a-z]+$/', $back) ? '&ansicht=' . $back : '');

        if (in_array($action, ['confirm', 'decline', 'cancel'], true)) {
            $b = q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$id]);
            $new = ['confirm' => 'confirmed', 'decline' => 'declined', 'cancel' => 'cancelled'][$action];
            $allowed = ['confirm' => ['pending'], 'decline' => ['pending'], 'cancel' => ['pending', 'confirmed']][$action];
            if ($b && in_array($b['status'], $allowed, true)) {
                db_update('tb_bookings', ['status' => $new, 'updated_at' => now()], 'id = ?', [$id]);
                $b = q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$id]);
                $msg = mb_safe_substr(trim((string) ($_POST['message'] ?? '')), 2000);
                $mailed = '';
                if (!empty($_POST['notify']) && $b['email'] !== '') {
                    $res = bs_tb_mail_customer($b, ['confirm' => 'confirmed', 'decline' => 'declined', 'cancel' => 'cancelled'][$action], $msg);
                    $mailed = $res === true ? ' ' . $b['name'] . ' wurde per E-Mail informiert.' : ' Die E-Mail an den Kunden konnte nicht verschickt werden: ' . $res;
                }
                flash('success', ['confirm' => 'Termin bestätigt.', 'decline' => 'Anfrage abgelehnt.', 'cancel' => 'Termin abgesagt.'][$action] . $mailed);
            }
            redirect($backUrl);
        }

        if ($action === 'delete') {
            q('DELETE FROM {tb_bookings} WHERE id = ?', [$id]);
            flash('success', 'Termin gelöscht.');
            redirect($backUrl);
        }

        if ($action === 'save_booking') {
            $in = function (string $k, int $max): string {
                return mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST[$k] ?? ''))), $max);
            };
            $service = bs_tb_service((int) ($_POST['service_id'] ?? 0), false);
            $f = [
                'id' => $id, 'service_id' => (int) ($_POST['service_id'] ?? 0), 'date' => $in('date', 10), 'time' => $in('time', 5),
                'duration' => max(5, min(1440, (int) ($_POST['duration'] ?? 0))),
                'name' => str_replace(["\r", "\n"], ' ', $in('name', 100)), 'email' => strtolower($in('email', 190)), 'phone' => $in('phone', 40), 'note' => $in('note', 1000),
            ];
            $errors = [];
            if (!$service) {
                $errors[] = 'Bitte wähle eine Leistung.';
            }
            if (!bs_tb_valid_date($f['date']) || !bs_tb_valid_time($f['time'])) {
                $errors[] = 'Bitte gib Datum und Uhrzeit an.';
            }
            if ($f['name'] === '') {
                $errors[] = 'Bitte gib einen Namen an.';
            }
            if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Die E-Mail-Adresse ist ungültig.';
            }
            if ($errors) {
                $GLOBALS['BS_TB_ERR'] = $errors;
                $GLOBALS['BS_TB_EDIT'] = $f;
            } else {
                $start = strtotime($f['date'] . ' ' . $f['time'] . ':00');
                $row = [
                    'service_id' => (int) $service['id'], 'service_name' => (string) $service['name'],
                    'start_at' => date('Y-m-d H:i:s', $start), 'end_at' => date('Y-m-d H:i:s', $start + $f['duration'] * 60),
                    'name' => $f['name'], 'email' => $f['email'], 'phone' => $f['phone'], 'note' => $f['note'], 'updated_at' => now(),
                ];
                // Überschneidung? Trotzdem speichern, aber Bescheid geben
                $overlap = (int) q_val("SELECT COUNT(*) FROM {tb_bookings} WHERE status IN ('pending', 'confirmed') AND id <> ? AND start_at < ? AND end_at > ?", [$id, $row['end_at'], $row['start_at']]);
                $old = $id ? q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$id]) : null;
                if ($old) {
                    db_update('tb_bookings', $row + ($old['start_at'] !== $row['start_at'] ? ['reminded_at' => null] : []), 'id = ?', [$id]);
                } else {
                    $id = db_insert('tb_bookings', $row + ['status' => 'confirmed', 'source_url' => '', 'created_at' => now()]);
                }
                $b = q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$id]);
                $msg = $old ? 'Termin gespeichert.' : 'Termin eingetragen.';
                if (!empty($_POST['notify']) && $b['email'] !== '') {
                    $res = bs_tb_mail_customer($b, $old ? 'moved' : 'booked');
                    $msg .= $res === true ? ' ' . $b['name'] . ' bekommt eine E-Mail.' : ' Die E-Mail konnte nicht verschickt werden: ' . $res;
                }
                if ($overlap) {
                    $msg .= ' Achtung: Zu dieser Zeit gibt es schon ' . ($overlap === 1 ? 'einen anderen Termin' : $overlap . ' andere Termine') . '.';
                }
                flash($overlap ? 'warning' : 'success', $msg);
                redirect($base);
            }
        }

        if ($action === 'save_service') {
            $row = [
                'name' => mb_safe_substr(trim((string) ($_POST['name'] ?? '')), 150),
                'duration' => max(5, min(1440, (int) ($_POST['duration'] ?? 30))),
                'price' => mb_safe_substr(trim((string) ($_POST['price'] ?? '')), 50),
                'description' => mb_safe_substr(trim((string) ($_POST['description'] ?? '')), 1000),
                'active' => !empty($_POST['active']) ? 1 : 0,
                'sort' => (int) ($_POST['sort'] ?? 0),
            ];
            if ($row['name'] === '') {
                flash('error', 'Bitte gib einen Namen für die Leistung ein.');
                redirect($base . '&tab=leistungen' . ($id ? '&edit=' . $id : '&neu=1'));
            }
            if ($id && q_one('SELECT id FROM {tb_services} WHERE id = ?', [$id])) {
                db_update('tb_services', $row, 'id = ?', [$id]);
            } else {
                db_insert('tb_services', $row);
            }
            flash('success', 'Leistung gespeichert.');
            redirect($base . '&tab=leistungen');
        }

        if ($action === 'delete_service') {
            $used = (int) q_val("SELECT COUNT(*) FROM {tb_bookings} WHERE service_id = ? AND status IN ('pending', 'confirmed') AND end_at > ?", [$id, now()]);
            if ($used) {
                db_update('tb_services', ['active' => 0], 'id = ?', [$id]);
                flash('warning', 'Für diese Leistung gibt es noch ' . $used . ' anstehende Termine. Sie wurde deshalb nur abgeschaltet statt gelöscht.');
            } else {
                q('DELETE FROM {tb_services} WHERE id = ?', [$id]);
                flash('success', 'Leistung gelöscht.');
            }
            redirect($base . '&tab=leistungen');
        }

        if ($action === 'save_hours') {
            $hours = [];
            $bad = false;
            for ($d = 1; $d <= 7; $d++) {
                $hours[$d] = [];
                if (empty($_POST['open'][$d])) {
                    continue;
                }
                foreach ((array) ($_POST['hours'][$d] ?? []) as $r) {
                    $a = trim((string) ($r['from'] ?? ''));
                    $b = trim((string) ($r['to'] ?? ''));
                    if ($a === '' && $b === '') {
                        continue;
                    }
                    if (!bs_tb_valid_time($a) || !bs_tb_valid_time($b) || $a >= $b) {
                        $bad = true;
                        continue;
                    }
                    $hours[$d][] = [$a, $b];
                }
                usort($hours[$d], function ($x, $y) {
                    return strcmp($x[0], $y[0]);
                });
            }
            set_setting('tb_hours', json_encode($hours));
            $closed = mb_safe_substr(trim((string) ($_POST['closed'] ?? '')), 5000);
            set_setting('tb_closed', $closed);
            $unknown = [];
            foreach (preg_split('/\r\n|\r|\n/', $closed) ?: [] as $line) {
                if (trim($line) !== '' && bs_tb_closed_line($line) === null) {
                    $unknown[] = '„' . str_limit(trim($line), 40) . '“';
                }
            }
            $msg = $bad ? 'Gespeichert. Einige Zeiten waren unvollständig oder das Ende lag vor dem Beginn – diese wurden weggelassen.' : 'Zeiten gespeichert.';
            if ($unknown) {
                $msg .= ' Diese Zeilen bei „Geschlossen“ wurden nicht verstanden: ' . implode(', ', array_slice($unknown, 0, 5)) . '. Schreib das Datum bitte so: 24.12. oder 24.12.2026 - 02.01.2027';
            }
            flash($bad || $unknown ? 'warning' : 'success', $msg);
            redirect($base . '&tab=zeiten');
        }

        if ($action === 'save_settings') {
            $num = function (string $k, int $min, int $max): string {
                return (string) max($min, min($max, (int) ($_POST[$k] ?? 0)));
            };
            set_setting('tb_mode', ($_POST['mode'] ?? '') === 'auto' ? 'auto' : 'confirm');
            set_setting('tb_lead', $num('lead', 0, 720));
            set_setting('tb_days', $num('days', 1, 730));
            set_setting('tb_step', $num('step', 5, 240));
            set_setting('tb_buffer', $num('buffer', 0, 240));
            set_setting('tb_parallel', $num('parallel', 1, 50));
            set_setting('tb_cancel', $num('cancel', 0, 720));
            set_setting('tb_keep', $num('keep', 0, 3650));
            set_setting('tb_phone', in_array($_POST['phone'] ?? '', ['optional', 'required', 'hidden'], true) ? $_POST['phone'] : 'optional');
            set_setting('tb_remind', !empty($_POST['remind']) ? '1' : '0');
            $notify = trim((string) ($_POST['notify'] ?? ''));
            set_setting('tb_notify', filter_var($notify, FILTER_VALIDATE_EMAIL) ? $notify : '');
            flash('success', 'Einstellungen gespeichert.');
            redirect($base . '&tab=einstellungen');
        }

        if ($action === 'feed_key') {
            set_setting('tb_feed_key', bin2hex(random_bytes(16)));
            flash('success', 'Neue Kalender-Adresse erstellt. Die alte Adresse funktioniert nicht mehr.');
            redirect($base . '&tab=einstellungen#kalender');
        }
    }

    $pending = bs_tb_pending();
    ?>
    <style>
      .content input[type=date], .content input[type=time], .content input[type=tel] { width: 100%; padding: 8px 11px; border: 1px solid var(--border-strong); border-radius: 8px; font: 14px/1.4 var(--font); color: var(--text); background: var(--field, #fff); }
      .tb-day-row th { background: var(--surface-2, #f6f7f9); font-size: 13px; text-transform: none; letter-spacing: 0; color: var(--text); padding-top: 10px; padding-bottom: 10px; }
      .tb-time { font-variant-numeric: tabular-nums; font-weight: 600; white-space: nowrap; }
      .tb-actions details { position: relative; }
      .tb-actions details > summary { list-style: none; cursor: pointer; }
      .tb-actions details > summary::-webkit-details-marker { display: none; }
      .tb-actions .tb-pop { position: absolute; right: 0; top: calc(100% + 6px); z-index: 20; width: 320px; background: var(--raised, #fff); border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow-lg, 0 12px 32px rgba(15, 23, 42, .14)); padding: 14px; text-align: left; white-space: normal; }
      .tb-actions .tb-pop textarea { width: 100%; }
      .tb-hours-row { display: grid; grid-template-columns: 130px 1fr; gap: 12px; align-items: start; padding: 10px 0; border-top: 1px solid var(--border); }
      .tb-hours-row:first-of-type { border-top: 0; }
      .tb-ranges { display: flex; flex-wrap: wrap; gap: 8px 14px; }
      .tb-range { display: flex; align-items: center; gap: 6px; }
      .tb-range input { width: 112px; }
      .tb-hours-row.is-closed .tb-ranges { opacity: .4; }
      .tb-note-cell { max-width: 280px; color: var(--muted); font-size: 13px; }
      .tb-copy { display: flex; gap: 8px; }
      .tb-copy input { flex: 1; font-family: ui-monospace, Consolas, monospace; font-size: 12.5px; }
      @media (max-width: 700px) { .tb-hours-row { grid-template-columns: 1fr; } .tb-actions .tb-pop { width: min(320px, 80vw); } }
    </style>
    <div class="toolbar">
      <nav class="tabs">
        <a href="<?= e($base) ?>" class="<?= $tab === 'termine' ? 'is-active' : '' ?>">Termine<?php if ($pending): ?> <span><?= $pending ?></span><?php endif; ?></a>
        <a href="<?= e($base . '&tab=leistungen') ?>" class="<?= $tab === 'leistungen' ? 'is-active' : '' ?>">Leistungen</a>
        <a href="<?= e($base . '&tab=zeiten') ?>" class="<?= $tab === 'zeiten' ? 'is-active' : '' ?>">Buchbare Zeiten</a>
        <a href="<?= e($base . '&tab=einstellungen') ?>" class="<?= $tab === 'einstellungen' ? 'is-active' : '' ?>">Einstellungen</a>
      </nav>
      <?php if ($tab === 'termine'): ?><a class="btn btn-primary" href="<?= e($base . '&neu=1') ?>">+ Termin eintragen</a><?php endif; ?>
    </div>
    <?php

    /* Termine ---------------------------------------------------------------- */
    if ($tab === 'termine') {
        $edit = $GLOBALS['BS_TB_EDIT'] ?? null;
        if (!$edit && ($eid = (int) ($_GET['edit'] ?? 0)) && ($row = q_one('SELECT * FROM {tb_bookings} WHERE id = ?', [$eid]))) {
            $edit = ['id' => (int) $row['id'], 'service_id' => (int) $row['service_id'], 'date' => substr((string) $row['start_at'], 0, 10), 'time' => substr((string) $row['start_at'], 11, 5),
                'duration' => (int) round((strtotime((string) $row['end_at']) - strtotime((string) $row['start_at'])) / 60), 'name' => $row['name'], 'email' => $row['email'], 'phone' => $row['phone'], 'note' => (string) $row['note']];
        }
        if (!$edit && isset($_GET['neu'])) {
            $first = bs_tb_services()[0] ?? null;
            $edit = ['id' => 0, 'service_id' => $first ? (int) $first['id'] : 0, 'date' => date('Y-m-d', strtotime('+1 day')), 'time' => '10:00', 'duration' => $first ? (int) $first['duration'] : 30, 'name' => '', 'email' => '', 'phone' => '', 'note' => ''];
        }
        if ($edit) {
            $all = bs_tb_services(false);
            ?>
            <?php if (!empty($GLOBALS['BS_TB_ERR'])): ?><div class="notice notice-error"><?php foreach ($GLOBALS['BS_TB_ERR'] as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
            <form method="post" class="card narrow-card">
              <h2 class="card-title"><?= $edit['id'] ? 'Termin bearbeiten' : 'Termin eintragen' ?></h2>
              <?= csrf_field() ?><input type="hidden" name="action" value="save_booking"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
              <?php if (!$edit['id']): ?><p class="muted" style="margin-top:-6px">Zum Beispiel für Buchungen per Telefon. Die Zeit ist danach auf der Website nicht mehr frei.</p><?php endif; ?>
              <div class="field"><label for="tb-s">Leistung</label>
                <select id="tb-s" name="service_id" onchange="var o=this.selectedOptions[0];if(o&&o.dataset.d)document.getElementById('tb-dur').value=o.dataset.d">
                  <?php foreach ($all as $s): ?><option value="<?= (int) $s['id'] ?>" data-d="<?= (int) $s['duration'] ?>"<?= (int) $s['id'] === (int) $edit['service_id'] ? ' selected' : '' ?>><?= e($s['name']) ?><?= $s['active'] ? '' : ' (abgeschaltet)' ?></option><?php endforeach; ?>
                </select></div>
              <div class="form-row">
                <div class="field"><label for="tb-d">Datum</label><input type="date" id="tb-d" name="date" value="<?= e($edit['date']) ?>" required></div>
                <div class="field"><label for="tb-t">Uhrzeit</label><input type="time" id="tb-t" name="time" value="<?= e($edit['time']) ?>" step="300" required></div>
              </div>
              <div class="field"><label for="tb-dur">Dauer in Minuten</label><input type="number" id="tb-dur" name="duration" min="5" max="1440" step="5" value="<?= (int) $edit['duration'] ?>" style="max-width:140px"></div>
              <div class="form-row">
                <div class="field"><label for="tb-n">Name</label><input type="text" id="tb-n" name="name" value="<?= e($edit['name']) ?>" maxlength="100" required></div>
                <div class="field"><label for="tb-p">Telefon</label><input type="tel" id="tb-p" name="phone" value="<?= e($edit['phone']) ?>" maxlength="40"></div>
              </div>
              <div class="field"><label for="tb-e">E-Mail (optional)</label><input type="email" id="tb-e" name="email" value="<?= e($edit['email']) ?>" maxlength="190"></div>
              <div class="field"><label for="tb-no">Notiz</label><textarea id="tb-no" name="note" rows="3" maxlength="1000"><?= e($edit['note']) ?></textarea></div>
              <label class="check"><input type="checkbox" name="notify" value="1" checked> <span><?= $edit['id'] ? 'Kunden per E-Mail über die Änderung informieren' : 'Bestätigung per E-Mail schicken' ?> (nur wenn eine E-Mail-Adresse eingetragen ist)</span></label>
              <div class="form-actions"><button class="btn btn-primary">Speichern</button><a class="btn btn-ghost" href="<?= e($base) ?>">Abbrechen</a></div>
            </form>
            <?php
            return;
        }

        $view = (string) ($_GET['ansicht'] ?? '');
        $views = ['' => 'Anstehend', 'anfragen' => 'Offene Anfragen', 'vergangen' => 'Vergangen', 'abgesagt' => 'Abgesagt'];
        if (!isset($views[$view])) {
            $view = '';
        }
        $now = now();
        $sqls = [
            '' => ["status IN ('pending', 'confirmed') AND end_at >= ?", 'start_at ASC'],
            'anfragen' => ["status = 'pending' AND end_at >= ?", 'start_at ASC'],
            'vergangen' => ["status IN ('pending', 'confirmed') AND end_at < ?", 'start_at DESC'],
            'abgesagt' => ["status IN ('cancelled', 'declined') AND start_at > ?", 'start_at DESC'],
        ];
        [$where, $order] = $sqls[$view];
        $param = $view === 'abgesagt' ? date('Y-m-d H:i:s', time() - 90 * 86400) : $now;
        $rows = q_all('SELECT * FROM {tb_bookings} WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT 300', [$param]);
        ?>
        <div class="toolbar">
          <nav class="tabs">
            <?php foreach ($views as $k => $l): ?>
              <a href="<?= e($base . ($k !== '' ? '&ansicht=' . $k : '')) ?>" class="<?= $view === $k ? 'is-active' : '' ?>"><?= e($l) ?><?= $k === 'anfragen' && $pending ? ' <span>' . $pending . '</span>' : '' ?></a>
            <?php endforeach; ?>
          </nav>
        </div>
        <?php if (!$rows): ?>
          <div class="card empty">
            <div class="empty-icon"><?= admin_icon('page') ?></div>
            <h2><?= $view === '' ? 'Keine anstehenden Termine' : ($view === 'anfragen' ? 'Keine offenen Anfragen' : 'Nichts da') ?></h2>
            <?php if ($view === ''): ?><p class="muted">Füge auf einer Seite den Block <strong>„Terminbuchung“</strong> ein (unter „Erweiterungen“). Gebuchte Termine erscheinen dann hier.</p><?php endif; ?>
          </div>
        <?php else: ?>
          <div class="card table-card">
            <table class="table">
              <thead><tr><th>Uhrzeit</th><th>Kunde</th><th>Leistung</th><th>Status</th><th class="col-actions"></th></tr></thead>
              <tbody>
              <?php $lastDay = '';
              foreach ($rows as $r):
                  $day = substr((string) $r['start_at'], 0, 10);
                  if ($day !== $lastDay): $lastDay = $day; ?>
                    <tr class="tb-day-row"><th colspan="5"><?= e(bs_tb_weekdays()[(int) date('N', strtotime($day))] . ', ' . format_date($day)) ?><?= $day === date('Y-m-d') ? ' · heute' : ($day === date('Y-m-d', strtotime('+1 day')) ? ' · morgen' : '') ?></th></tr>
                  <?php endif; ?>
                <tr>
                  <td class="tb-time"><?= e(date('H:i', strtotime((string) $r['start_at'])) . '–' . date('H:i', strtotime((string) $r['end_at']))) ?></td>
                  <td><span class="row-title"><?= e($r['name']) ?></span>
                    <div class="row-sub"><?php if ($r['phone'] !== ''): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $r['phone'])) ?>"><?= e($r['phone']) ?></a><?php endif; ?><?= $r['phone'] !== '' && $r['email'] !== '' ? ' · ' : '' ?><?php if ($r['email'] !== ''): ?><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a><?php endif; ?></div>
                    <?php if (trim((string) $r['note']) !== ''): ?><div class="tb-note-cell">„<?= e(str_limit((string) $r['note'], 160)) ?>“</div><?php endif; ?></td>
                  <td><?= e($r['service_name']) ?></td>
                  <td><?= bs_tb_badge((string) $r['status']) ?></td>
                  <td class="col-actions"><div class="row-actions tb-actions">
                    <?php if ($r['status'] === 'pending'): ?>
                      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($view) ?>"><input type="hidden" name="notify" value="1"><button class="btn btn-sm btn-primary" name="action" value="confirm">Bestätigen</button></form>
                      <details><summary class="btn btn-sm btn-secondary">Ablehnen</summary><div class="tb-pop">
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($view) ?>">
                          <div class="field"><label>Nachricht an <?= e($r['name']) ?> (optional)</label><textarea name="message" rows="3" placeholder="z. B. Um diese Zeit sind wir leider schon ausgebucht."></textarea></div>
                          <label class="check"><input type="checkbox" name="notify" value="1" checked<?= $r['email'] === '' ? ' disabled' : '' ?>> <span>Per E-Mail Bescheid geben</span></label>
                          <button class="btn btn-sm btn-primary" name="action" value="decline">Anfrage ablehnen</button></form></div></details>
                    <?php elseif ($r['status'] === 'confirmed' && strtotime((string) $r['end_at']) > time()): ?>
                      <details><summary class="btn btn-sm btn-secondary">Absagen</summary><div class="tb-pop">
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($view) ?>">
                          <div class="field"><label>Nachricht an <?= e($r['name']) ?> (optional)</label><textarea name="message" rows="3" placeholder="z. B. Wir sind leider krank. Bitte such dir einen neuen Termin aus."></textarea></div>
                          <label class="check"><input type="checkbox" name="notify" value="1" checked<?= $r['email'] === '' ? ' disabled' : '' ?>> <span>Per E-Mail Bescheid geben</span></label>
                          <button class="btn btn-sm btn-primary" name="action" value="cancel">Termin absagen</button></form></div></details>
                    <?php endif; ?>
                    <?php if (in_array($r['status'], ['pending', 'confirmed'], true)): ?><a class="btn btn-sm btn-ghost" href="<?= e($base . '&edit=' . (int) $r['id']) ?>">Ändern</a><?php endif; ?>
                    <?php if ($view === 'vergangen' || $view === 'abgesagt'): ?>
                      <form method="post" data-confirm="Termin von <?= e($r['name']) ?> endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($view) ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form>
                    <?php endif; ?>
                  </div></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
        <?php
        return;
    }

    /* Leistungen -------------------------------------------------------------- */
    if ($tab === 'leistungen') {
        $edit = null;
        if (($eid = (int) ($_GET['edit'] ?? 0))) {
            $edit = q_one('SELECT * FROM {tb_services} WHERE id = ?', [$eid]);
        } elseif (isset($_GET['neu'])) {
            $edit = ['id' => 0, 'name' => '', 'duration' => 30, 'price' => '', 'description' => '', 'active' => 1, 'sort' => (int) q_val('SELECT COALESCE(MAX(sort), 0) + 1 FROM {tb_services}')];
        }
        if ($edit) {
            ?>
            <form method="post" class="card narrow-card">
              <h2 class="card-title"><?= $edit['id'] ? 'Leistung bearbeiten' : 'Neue Leistung' ?></h2>
              <?= csrf_field() ?><input type="hidden" name="action" value="save_service"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
              <div class="field"><label for="tb-sn">Name</label><input type="text" id="tb-sn" name="name" value="<?= e($edit['name']) ?>" maxlength="150" required placeholder="z. B. Haarschnitt Damen"></div>
              <div class="form-row">
                <div class="field"><label for="tb-sd">Dauer in Minuten</label><input type="number" id="tb-sd" name="duration" min="5" max="1440" step="5" value="<?= (int) $edit['duration'] ?>"></div>
                <div class="field"><label for="tb-sp">Preis (optional)</label><input type="text" id="tb-sp" name="price" value="<?= e($edit['price']) ?>" maxlength="50" placeholder="z. B. 39 € oder ab 25 €"></div>
              </div>
              <div class="field"><label for="tb-sx">Kurze Beschreibung (optional)</label><textarea id="tb-sx" name="description" rows="2" maxlength="1000"><?= e((string) $edit['description']) ?></textarea></div>
              <div class="field"><label for="tb-so">Reihenfolge</label><input type="number" id="tb-so" name="sort" value="<?= (int) $edit['sort'] ?>" style="max-width:120px"><small>Kleinere Zahlen stehen weiter oben.</small></div>
              <label class="check"><input type="checkbox" name="active" value="1"<?= $edit['active'] ? ' checked' : '' ?>> <span>Online buchbar</span></label>
              <div class="form-actions"><button class="btn btn-primary">Speichern</button><a class="btn btn-ghost" href="<?= e($base . '&tab=leistungen') ?>">Abbrechen</a></div>
            </form>
            <?php
            return;
        }
        $all = bs_tb_services(false);
        ?>
        <div class="toolbar"><p class="muted" style="margin:0">Was kann man bei dir buchen? Die Dauer bestimmt, wie lange die Zeit belegt ist.</p><a class="btn btn-primary" href="<?= e($base . '&tab=leistungen&neu=1') ?>">+ Neue Leistung</a></div>
        <div class="card table-card">
          <table class="table">
            <thead><tr><th>Leistung</th><th>Dauer</th><th>Preis</th><th>Status</th><th class="col-actions"></th></tr></thead>
            <tbody>
            <?php foreach ($all as $s): ?>
              <tr>
                <td><a class="row-title" href="<?= e($base . '&tab=leistungen&edit=' . (int) $s['id']) ?>"><?= e($s['name']) ?></a><?php if (trim((string) $s['description']) !== ''): ?><div class="row-sub"><?= e(str_limit((string) $s['description'], 100)) ?></div><?php endif; ?></td>
                <td class="nowrap"><?= e(bs_tb_duration_label((int) $s['duration'])) ?></td>
                <td><?= e($s['price']) ?></td>
                <td><?= $s['active'] ? '<span class="badge badge-published">Buchbar</span>' : '<span class="badge badge-draft">Abgeschaltet</span>' ?></td>
                <td class="col-actions"><div class="row-actions">
                  <a class="btn btn-sm btn-secondary" href="<?= e($base . '&tab=leistungen&edit=' . (int) $s['id']) ?>">Bearbeiten</a>
                  <form method="post" data-confirm="Leistung „<?= e($s['name']) ?>“ löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete_service">Löschen</button></form>
                </div></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php
        return;
    }

    /* Buchbare Zeiten ---------------------------------------------------------- */
    if ($tab === 'zeiten') {
        $hours = bs_tb_hours();
        ?>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_hours">
          <div class="card narrow-card">
            <h2 class="card-title">Wann können Kunden Termine buchen?</h2>
            <p class="muted" style="margin-top:-6px">Zum Beispiel deine Öffnungszeiten. Für eine Mittagspause trägst du zwei Zeiträume ein.</p>
            <?php foreach (bs_tb_weekdays() as $d => $label):
                $ranges = $hours[$d];
                $open = (bool) $ranges;
                $ranges = array_pad($ranges, 2, ['', '']); ?>
              <div class="tb-hours-row<?= $open ? '' : ' is-closed' ?>">
                <label class="check" style="margin:6px 0 0"><input type="checkbox" name="open[<?= $d ?>]" value="1"<?= $open ? ' checked' : '' ?> onchange="this.closest('.tb-hours-row').classList.toggle('is-closed',!this.checked)"> <span><strong><?= e($label) ?></strong></span></label>
                <div class="tb-ranges">
                  <?php foreach ($ranges as $i => $r): ?>
                    <span class="tb-range"><?php if ($i): ?><span class="muted">und</span> <?php endif; ?><input type="time" name="hours[<?= $d ?>][<?= $i ?>][from]" value="<?= e($r[0]) ?>" aria-label="<?= e($label) ?>, Zeitraum <?= $i + 1 ?>, von"> – <input type="time" name="hours[<?= $d ?>][<?= $i ?>][to]" value="<?= e($r[1]) ?>" aria-label="<?= e($label) ?>, Zeitraum <?= $i + 1 ?>, bis"></span>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="card narrow-card">
            <h2 class="card-title">Geschlossen (Urlaub, Feiertage)</h2>
            <div class="field"><textarea name="closed" rows="6" placeholder="24.12. Heiligabend&#10;31.12.&#10;27.07.2026 - 14.08.2026 Sommerurlaub"><?= e(bs_tb_opt('closed')) ?></textarea>
              <small>Ein Tag oder Zeitraum pro Zeile. Ohne Jahreszahl (z. B. „24.12.“) gilt der Tag jedes Jahr. Text dahinter ist erlaubt und nur für dich.</small></div>
          </div>
          <div class="form-actions"><button class="btn btn-primary">Zeiten speichern</button></div>
        </form>
        <?php
        return;
    }

    /* Einstellungen ----------------------------------------------------------- */
    $key = (string) setting('tb_feed_key', '');
    $feed = $key !== '' ? trusted_absolute_url(url('terminbuchung/feed.ics', ['k' => $key])) : '';
    $mode = bs_tb_opt('mode');
    ?>
    <form method="post" class="card narrow-card">
      <h2 class="card-title">So wird gebucht</h2>
      <?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
      <label class="check"><input type="radio" name="mode" value="confirm"<?= $mode !== 'auto' ? ' checked' : '' ?>> <span><strong>Anfrage</strong> – du bestätigst jeden Termin selbst<br><span class="muted">Die Zeit ist sofort reserviert. Der Kunde bekommt eine E-Mail, sobald du bestätigst oder ablehnst.</span></span></label>
      <label class="check"><input type="radio" name="mode" value="auto"<?= $mode === 'auto' ? ' checked' : '' ?>> <span><strong>Sofort gebucht</strong><br><span class="muted">Der Kunde bekommt direkt eine Bestätigung. Du kannst Termine trotzdem absagen.</span></span></label>
      <div class="form-row" style="margin-top:16px">
        <div class="field"><label for="tb-lead">Frühestens buchbar (Stunden vorher)</label><input type="number" id="tb-lead" name="lead" min="0" max="720" value="<?= e(bs_tb_opt('lead')) ?>"></div>
        <div class="field"><label for="tb-days">Höchstens so viele Tage im Voraus</label><input type="number" id="tb-days" name="days" min="1" max="730" value="<?= e(bs_tb_opt('days')) ?>"></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="tb-step">Startzeiten im Abstand von (Minuten)</label><input type="number" id="tb-step" name="step" min="5" max="240" step="5" value="<?= e(bs_tb_opt('step')) ?>"><small>z. B. 30 = 9:00, 9:30, 10:00 …</small></div>
        <div class="field"><label for="tb-buf">Pause zwischen zwei Terminen (Minuten)</label><input type="number" id="tb-buf" name="buffer" min="0" max="240" step="5" value="<?= e(bs_tb_opt('buffer')) ?>"></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="tb-par">Termine gleichzeitig</label><input type="number" id="tb-par" name="parallel" min="1" max="50" value="<?= e(bs_tb_opt('parallel')) ?>"><small>Mehr als 1, wenn mehrere Mitarbeiter oder Plätze gleichzeitig frei sind.</small></div>
        <div class="field"><label for="tb-can">Online absagen bis (Stunden vorher)</label><input type="number" id="tb-can" name="cancel" min="0" max="720" value="<?= e(bs_tb_opt('cancel')) ?>"><small>0 = Kunden können nicht online absagen.</small></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="tb-ph">Telefonnummer</label>
          <select id="tb-ph" name="phone">
            <?php foreach (['optional' => 'Freiwillig abfragen', 'required' => 'Pflichtfeld', 'hidden' => 'Nicht abfragen'] as $k => $l): ?><option value="<?= $k ?>"<?= bs_tb_opt('phone') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field"><label for="tb-no">Hinweise an diese E-Mail-Adresse</label><input type="email" id="tb-no" name="notify" value="<?= e(bs_tb_opt('notify')) ?>" placeholder="<?= e(site_contact_email()) ?>"><small>Leer = Kontaktadresse aus den Einstellungen.</small></div>
      </div>
      <div class="field"><label for="tb-keep">Vergangene Termine löschen nach (Tagen)</label><input type="number" id="tb-keep" name="keep" min="0" max="3650" value="<?= e(bs_tb_opt('keep')) ?>" style="max-width:140px"><small>Gut für den Datenschutz. 0 = nie automatisch löschen.</small></div>
      <label class="check"><input type="checkbox" name="remind" value="1"<?= bs_tb_opt('remind') === '1' ? ' checked' : '' ?>> <span>Kunden am Tag vorher per E-Mail erinnern</span></label>
      <div class="form-actions"><button class="btn btn-primary">Speichern</button></div>
    </form>
    <div class="card narrow-card" id="kalender">
      <h2 class="card-title">Termine im eigenen Kalender sehen</h2>
      <?php if ($feed === ''): ?>
        <p>Abonniere deine Termine in Google Kalender, Outlook oder auf dem iPhone. Neue Buchungen erscheinen dann automatisch dort.</p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="feed_key"><button class="btn btn-secondary">Kalender-Adresse erstellen</button></form>
      <?php else: ?>
        <p>Füge diese Adresse in deiner Kalender-App als <strong>Kalender-Abo</strong> hinzu (Google Kalender: „Weitere Kalender“ → „Per URL“). Sie enthält Namen und Telefonnummern – gib sie nicht weiter.</p>
        <div class="tb-copy"><input type="text" readonly value="<?= e($feed) ?>" onclick="this.select()" aria-label="Adresse für das Kalender-Abo"></div>
        <form method="post" data-confirm="Neue Adresse erstellen? Die alte funktioniert dann nicht mehr." style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="feed_key"><button class="btn btn-sm btn-ghost">Neue Adresse erstellen</button></form>
      <?php endif; ?>
    </div>
    <?php
}, 'edit_content');
