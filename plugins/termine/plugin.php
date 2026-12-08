<?php
/**
 * Plugin Name: Termine
 * Description: Verwalte Veranstaltungen, Kurse oder Öffnungstage unter „Termine“ und zeige die nächsten mit dem Block „Termine“ an. Vergangene Termine verschwinden automatisch. Besucher können Termine in ihren Kalender übernehmen oder alle abonnieren.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/* ---------------------------------------------------------------------------
 * Datenbank
 * ------------------------------------------------------------------------- */
function bs_ev_install(): void
{
    if (setting('termine_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $v = function (int $n) use ($my) {
        return $my ? 'VARCHAR(' . $n . ')' : 'TEXT';
    };
    $text = $my ? 'TEXT' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {events} ($id, title {$v(200)} NOT NULL, start_date {$v(10)} NOT NULL, start_time {$v(5)} NOT NULL DEFAULT '', "
        . "end_date {$v(10)} NOT NULL DEFAULT '', end_time {$v(5)} NOT NULL DEFAULT '', location {$v(250)} NOT NULL DEFAULT '', "
        . "description $text NULL, url {$v(500)} NOT NULL DEFAULT '', created_at $dt NOT NULL, updated_at $dt NOT NULL$end"));
    try {
        db()->exec(sql($my ? 'CREATE INDEX idx_start ON {events} (start_date, start_time)' : 'CREATE INDEX IF NOT EXISTS {events}_start ON {events} (start_date, start_time)'));
    } catch (Throwable $e) {
        // Index gibt es schon
    }
    set_setting('termine_db', '1');
}

/** Kommende (und laufende) Termine. $from: Datum Y-m-d */
function bs_ev_upcoming(int $limit = 50, string $from = '', string $filter = ''): array
{
    bs_ev_install();
    $from = $from !== '' ? $from : date('Y-m-d');
    $sql = "SELECT * FROM {events} WHERE (CASE WHEN end_date <> '' THEN end_date ELSE start_date END) >= ?";
    $params = [$from];
    if ($filter !== '') {
        $sql .= ' AND (title LIKE ? OR location LIKE ?)';
        $params[] = '%' . $filter . '%';
        $params[] = '%' . $filter . '%';
    }
    return q_all($sql . ' ORDER BY start_date, start_time, id LIMIT ' . max(1, $limit), $params);
}

function bs_ev_valid_date(string $s): bool
{
    return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function bs_ev_valid_time(string $s): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s);
}

/* ---------------------------------------------------------------------------
 * Datum schön auf Deutsch
 * ------------------------------------------------------------------------- */
function bs_ev_months(bool $short = false): array
{
    return $short
        ? [1 => 'Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sept.', 'Okt.', 'Nov.', 'Dez.']
        : [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
}

function bs_ev_weekday(string $date): string
{
    return ['So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.'][(int) date('w', strtotime($date))];
}

/** z. B. „Fr., 8. Dezember 2026, 18:00–20:00 Uhr“ oder „Fr., 8. – So., 10. Mai 2026“ */
function bs_ev_when(array $ev): string
{
    $m = bs_ev_months();
    $s = strtotime($ev['start_date']);
    $multi = $ev['end_date'] !== '' && $ev['end_date'] !== $ev['start_date'];
    $long = function (int $ts, bool $month = true, bool $year = true) use ($m) {
        return bs_ev_weekday(date('Y-m-d', $ts)) . ', ' . date('j', $ts) . '.' . ($month ? ' ' . $m[(int) date('n', $ts)] : '') . ($year ? ' ' . date('Y', $ts) : '');
    };
    $st = $ev['start_time'];
    $et = $ev['end_time'];
    if (!$multi) {
        $out = $long($s);
        if ($st !== '') {
            $out .= ', ' . $st . ($et !== '' && $et !== $st ? '–' . $et : '') . ' Uhr';
        }
        return $out;
    }
    $e = strtotime($ev['end_date']);
    $sameYear = date('Y', $s) === date('Y', $e);
    $sameMonth = $sameYear && date('n', $s) === date('n', $e);
    if ($st === '' && $et === '') {
        return $long($s, !$sameMonth, !$sameYear) . ' – ' . $long($e);
    }
    return $long($s) . ($st !== '' ? ', ' . $st . ' Uhr' : '') . ' – ' . $long($e) . ($et !== '' ? ', ' . $et . ' Uhr' : '');
}

/** Kurzes Datum für die Liste in der Verwaltung */
function bs_ev_short(array $ev): string
{
    $out = date('d.m.Y', strtotime($ev['start_date']));
    if ($ev['end_date'] !== '' && $ev['end_date'] !== $ev['start_date']) {
        $out .= ' – ' . date('d.m.Y', strtotime($ev['end_date']));
    }
    if ($ev['start_time'] !== '') {
        $out .= ', ' . $ev['start_time'] . ($ev['end_time'] !== '' ? '–' . $ev['end_time'] : '') . ' Uhr';
    }
    return $out;
}

/* ---------------------------------------------------------------------------
 * Kalender-Dateien (.ics)
 * ------------------------------------------------------------------------- */
function bs_ev_ics_text(string $s): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $s);
}

/** Zeilen nach 75 Bytes umbrechen, ohne Umlaute zu zerteilen */
function bs_ev_ics_fold(string $line): string
{
    if (strlen($line) <= 75) {
        return $line;
    }
    $out = '';
    $cur = '';
    foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
        if (strlen($cur) + strlen($ch) > ($out === '' ? 75 : 74)) {
            $out .= ($out === '' ? '' : "\r\n ") . $cur;
            $cur = '';
        }
        $cur .= $ch;
    }
    return $out . ($cur !== '' ? "\r\n " . $cur : '');
}

function bs_ev_utc(string $date, string $time): string
{
    $d = new DateTime($date . ' ' . $time . ':00', new DateTimeZone(date_default_timezone_get()));
    $d->setTimezone(new DateTimeZone('UTC'));
    return $d->format('Ymd\THis\Z');
}

function bs_ev_vevent(array $ev): array
{
    $host = (string) parse_url(trusted_absolute_url(url('')), PHP_URL_HOST);
    $lines = ['BEGIN:VEVENT', 'UID:termin-' . (int) $ev['id'] . '@' . ($host !== '' ? $host : 'baustein'),
        'DTSTAMP:' . gmdate('Ymd\THis\Z', strtotime((string) $ev['updated_at']) ?: time())];
    $endDate = $ev['end_date'] !== '' ? $ev['end_date'] : $ev['start_date'];
    if ($ev['start_time'] === '') {
        $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', $ev['start_date']);
        $lines[] = 'DTEND;VALUE=DATE:' . date('Ymd', strtotime($endDate . ' +1 day'));
    } else {
        $lines[] = 'DTSTART:' . bs_ev_utc($ev['start_date'], $ev['start_time']);
        if ($ev['end_time'] !== '') {
            $lines[] = 'DTEND:' . bs_ev_utc($endDate, $ev['end_time']);
        } elseif ($ev['end_date'] !== '' && $ev['end_date'] !== $ev['start_date']) {
            $lines[] = 'DTEND:' . bs_ev_utc(date('Y-m-d', strtotime($endDate . ' +1 day')), '00:00');
        } else {
            $lines[] = 'DURATION:PT1H';
        }
    }
    $lines[] = 'SUMMARY:' . bs_ev_ics_text((string) $ev['title']);
    if ($ev['location'] !== '') {
        $lines[] = 'LOCATION:' . bs_ev_ics_text((string) $ev['location']);
    }
    $link = $ev['url'] !== '' ? resolve_link((string) $ev['url']) : '';
    if ($link !== '' && !preg_match('~^https?://~i', $link)) {
        $link = trusted_absolute_url($link);
    }
    $desc = trim((string) $ev['description']);
    if ($desc !== '' || $link !== '') {
        $lines[] = 'DESCRIPTION:' . bs_ev_ics_text(trim($desc . ($link !== '' ? "\n\n" . $link : '')));
    }
    if ($link !== '' && preg_match('~^https?://~i', $link)) {
        $lines[] = 'URL:' . $link;
    }
    $lines[] = 'END:VEVENT';
    return $lines;
}

function bs_ev_send_ics(array $events, string $name, bool $download): void
{
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Baustein CMS//Termine//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'X-WR-CALNAME:' . bs_ev_ics_text(site_name() . ' – Termine'), 'REFRESH-INTERVAL;VALUE=DURATION:PT12H', 'X-PUBLISHED-TTL:PT12H'];
    foreach ($events as $ev) {
        $lines = array_merge($lines, bs_ev_vevent($ev));
    }
    $lines[] = 'END:VCALENDAR';
    header('Content-Type: text/calendar; charset=utf-8');
    if ($download) {
        header('Content-Disposition: attachment; filename="' . $name . '"');
    }
    echo implode("\r\n", array_map('bs_ev_ics_fold', $lines)) . "\r\n";
}

add_filter('custom_route', function ($handled, $route) {
    if ($handled) {
        return $handled;
    }
    if ($route === 'termine.ics') {
        try {
            bs_ev_send_ics(bs_ev_upcoming(500, date('Y-m-d', strtotime('-60 days'))), 'termine.ics', false);
        } catch (Throwable $e) {
            return false;
        }
        return true;
    }
    if (preg_match('~^termine/(\d+)\.ics$~', $route, $m)) {
        try {
            bs_ev_install();
            $ev = q_one('SELECT * FROM {events} WHERE id = ?', [(int) $m[1]]);
        } catch (Throwable $e) {
            $ev = null;
        }
        if (!$ev) {
            return false;
        }
        $GLOBALS['BS_NO_CACHE'] = true;
        bs_ev_send_ics([$ev], (slugify((string) $ev['title']) ?: 'termin') . '.ics', true);
        return true;
    }
    return $handled;
});

/* ---------------------------------------------------------------------------
 * Block „Termine“
 * ------------------------------------------------------------------------- */
register_block('termine', [
    'label' => 'Termine',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="M8 14h2M14 14h2M8 17.5h2"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Die nächsten Termine aus „Termine“ anzeigen',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Nächste Termine', 'summary' => true],
        ['name' => 'count', 'type' => 'number', 'label' => 'Wie viele Termine anzeigen?', 'default' => 5, 'min' => 1, 'max' => 50, 'half' => true],
        ['name' => 'layout', 'type' => 'select', 'label' => 'Darstellung', 'default' => 'list', 'half' => true,
            'options' => ['list' => 'Liste', 'cards' => 'Karten nebeneinander', 'compact' => 'Kompakt (nur Datum und Titel)']],
        ['name' => 'filter', 'type' => 'text', 'label' => 'Nur Termine mit diesem Wort im Titel oder Ort (optional)',
            'help' => 'Praktisch, wenn du z. B. auf einer Seite nur die Kurse zeigen willst: Schreibe „Kurs“.'],
        ['name' => 'show_desc', 'type' => 'checkbox', 'label' => 'Beschreibung anzeigen', 'default' => true, 'half' => true],
        ['name' => 'ics', 'type' => 'checkbox', 'label' => '„In meinen Kalender“ anbieten', 'default' => true, 'half' => true],
        ['name' => 'empty', 'type' => 'text', 'label' => 'Text, wenn keine Termine anstehen', 'default' => 'Zurzeit sind keine Termine geplant. Schau bald wieder vorbei!'],
    ],
    'render' => 'bs_ev_render',
]);

function bs_ev_render(array $d): string
{
    static $assets = false;
    $count = max(1, min(50, (int) bd($d, 'count', 5)));
    $layout = bd_choice($d, 'layout', ['list', 'cards', 'compact'], 'list');
    $filter = trim((string) bd($d, 'filter'));
    try {
        // Ein paar Termine mehr laden: Die Seite kann einige Tage zwischengespeichert sein,
        // vergangene Termine blendet der Browser dann selbst aus.
        $events = bs_ev_upcoming($count + 10, '', $filter);
    } catch (Throwable $e) {
        $events = [];
    }
    $showDesc = bd_bool($d, 'show_desc', true) && $layout !== 'compact';
    $ics = bd_bool($d, 'ics', true);
    $title = trim((string) bd($d, 'title'));
    $emptyText = trim((string) bd($d, 'empty')) ?: 'Zurzeit sind keine Termine geplant.';
    $m = bs_ev_months(true);

    $h = '';
    if (!$assets) {
        $assets = true;
        $h .= '<style>
.bs-events h2.bs-ev-heading{margin-top:0}
.bs-ev-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:1.1rem}
.bs-ev{display:flex;gap:1.1rem;align-items:flex-start;margin:0}
.bs-ev.is-more{display:none}
.bs-ev-date{flex:none;width:4.1rem;text-align:center;border-radius:var(--radius);background:color-mix(in srgb,var(--accent) 12%,transparent);padding:.55rem .3rem .5rem;line-height:1.1}
.bs-ev-date .d{display:block;font-size:1.55rem;font-weight:750;color:var(--accent)}
.bs-ev-date .m{display:block;font-size:.8rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em}
.bs-ev-body{min-width:0;flex:1}
.bs-ev-title{margin:.1rem 0 .3rem;font-size:1.15rem;line-height:1.3}
.bs-ev-meta{margin:0;color:var(--muted);font-size:.95rem;display:flex;flex-wrap:wrap;gap:.15rem 1rem}
.bs-ev-meta span{display:inline-flex;gap:.35rem;align-items:baseline}
.bs-ev-desc{margin:.55rem 0 0}
.bs-ev-desc p{margin:0 0 .5rem}
.bs-ev-links{margin:.6rem 0 0;display:flex;flex-wrap:wrap;gap:.3rem 1.2rem;font-size:.95rem}
.bs-ev-links a{font-weight:600}
.bs-events.layout-list .bs-ev + .bs-ev{border-top:1px solid var(--border);padding-top:1.1rem}
.bs-events.layout-cards .bs-ev-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr))}
.bs-events.layout-cards .bs-ev{flex-direction:column;gap:.8rem;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:1.3rem}
.bs-events.layout-cards .bs-ev.is-more{display:none}
.bs-events.layout-compact .bs-ev-list{gap:0}
.bs-events.layout-compact .bs-ev{gap:1rem;padding:.65rem 0;border-bottom:1px solid var(--border);align-items:baseline}
.bs-events.layout-compact .bs-ev-cdate{flex:none;min-width:7.5rem;font-weight:650;color:var(--accent)}
.bs-events.layout-compact .bs-ev-title{font-size:1rem;margin:0;font-weight:600}
.bs-events.layout-compact .bs-ev-meta{font-size:.9rem}
.bs-ev-empty{margin:0;color:var(--muted)}
.bs-ev-sub{margin:1.4rem 0 0;font-size:.9rem}
.bs-ev-sub a{color:var(--muted)}
.blk.bg-dark .bs-ev-meta,.blk.bg-accent .bs-ev-meta,.blk.bg-dark .bs-ev-empty,.blk.bg-accent .bs-ev-empty{color:inherit;opacity:.8}
.blk.bg-accent .bs-ev-date{background:rgba(255,255,255,.18)}
.blk.bg-accent .bs-ev-date .d,.blk.bg-accent .bs-events.layout-compact .bs-ev-cdate{color:inherit}
.blk.bg-dark .bs-events.layout-cards .bs-ev,.blk.bg-accent .bs-events.layout-cards .bs-ev{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.22)}
@media (max-width:520px){.bs-events.layout-compact .bs-ev{flex-direction:column;gap:.1rem}}
</style>
<script>(function(){function pad(n){return(n<10?"0":"")+n}function run(){var d=new Date(),today=d.getFullYear()+"-"+pad(d.getMonth()+1)+"-"+pad(d.getDate());[].forEach.call(document.querySelectorAll("[data-bs-events]"),function(box){var max=parseInt(box.getAttribute("data-count"),10)||5,shown=0;[].forEach.call(box.querySelectorAll(".bs-ev"),function(li){if((li.getAttribute("data-end")||"")<today){li.parentNode.removeChild(li);return}if(shown<max){li.classList.remove("is-more");shown++}else{li.classList.add("is-more")}});if(!shown){var em=box.querySelector(".bs-ev-empty"),l=box.querySelector(".bs-ev-list");if(em)em.hidden=false;if(l)l.hidden=true}})}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",run);else run()})();</script>';
    }

    $h .= '<div class="bs-events layout-' . $layout . '" data-bs-events data-count="' . $count . '">';
    if ($title !== '') {
        $h .= '<h2 class="bs-ev-heading">' . e($title) . '</h2>';
    }
    $ld = [];
    if ($events) {
        $h .= '<ol class="bs-ev-list">';
        foreach ($events as $i => $ev) {
            $end = $ev['end_date'] !== '' ? $ev['end_date'] : $ev['start_date'];
            $ts = strtotime($ev['start_date']);
            $link = $ev['url'] !== '' ? resolve_link((string) $ev['url']) : '';
            $meta = '<span><time datetime="' . e($ev['start_date'] . ($ev['start_time'] !== '' ? 'T' . $ev['start_time'] : '')) . '">' . e(bs_ev_when($ev)) . '</time></span>'
                . ($ev['location'] !== '' ? '<span><span aria-hidden="true">📍</span>' . e($ev['location']) . '</span>' : '');
            $h .= '<li class="bs-ev' . ($i >= $count ? ' is-more' : '') . '" data-end="' . e($end) . '">';
            if ($layout === 'compact') {
                $h .= '<span class="bs-ev-cdate">' . e(bs_ev_weekday($ev['start_date']) . ' ' . date('d.m.', $ts)) . ($ev['start_time'] !== '' ? ' · ' . e($ev['start_time']) : '') . '</span>'
                    . '<div class="bs-ev-body"><h3 class="bs-ev-title">' . ($link !== '' ? '<a' . link_attrs($link, is_external_link($link)) . '>' . e($ev['title']) . '</a>' : e($ev['title'])) . '</h3>'
                    . ($ev['location'] !== '' ? '<p class="bs-ev-meta"><span>' . e($ev['location']) . '</span></p>' : '') . '</div>';
            } else {
                $h .= '<div class="bs-ev-date" aria-hidden="true"><span class="d">' . date('j', $ts) . '</span><span class="m">' . e($m[(int) date('n', $ts)]) . '</span></div>'
                    . '<div class="bs-ev-body"><h3 class="bs-ev-title">' . e($ev['title']) . '</h3><p class="bs-ev-meta">' . $meta . '</p>';
                $desc = trim((string) $ev['description']);
                if ($showDesc && $desc !== '') {
                    $paras = preg_split('/\n\s*\n/', str_replace(["\r\n", "\r"], "\n", $desc)) ?: [];
                    $h .= '<div class="bs-ev-desc">' . implode('', array_map(fn ($p) => '<p>' . nl2br(e(trim($p))) . '</p>', $paras)) . '</div>';
                }
                if ($link !== '' || $ics) {
                    $h .= '<p class="bs-ev-links">'
                        . ($link !== '' ? '<a' . link_attrs($link, is_external_link($link)) . '>Mehr erfahren →</a>' : '')
                        . ($ics ? '<a href="' . e(url('termine/' . (int) $ev['id'] . '.ics')) . '" rel="nofollow" download>In meinen Kalender</a>' : '')
                        . '</p>';
                }
                $h .= '</div>';
            }
            $h .= '</li>';
            if ($ev['location'] !== '' && $i < $count) {
                $item = ['@type' => 'Event', 'name' => $ev['title'],
                    'startDate' => $ev['start_date'] . ($ev['start_time'] !== '' ? 'T' . $ev['start_time'] : ''),
                    'location' => ['@type' => 'Place', 'name' => $ev['location'], 'address' => $ev['location']]];
                if ($ev['end_date'] !== '' || $ev['end_time'] !== '') {
                    $item['endDate'] = $end . ($ev['end_time'] !== '' ? 'T' . $ev['end_time'] : '');
                }
                if (trim((string) $ev['description']) !== '') {
                    $item['description'] = str_limit(trim((string) $ev['description']), 300);
                }
                if ($link !== '' && preg_match('~^https?://~i', $link)) {
                    $item['url'] = $link;
                }
                $ld[] = $item;
            }
        }
        $h .= '</ol>';
    }
    $h .= '<p class="bs-ev-empty"' . ($events ? ' hidden' : '') . '>' . e($emptyText) . '</p>';
    if ($ics) {
        $feed = preg_replace('~^https?://~i', 'webcal://', trusted_absolute_url(url('termine.ics')));
        $h .= '<p class="bs-ev-sub"><a href="' . e($feed) . '" rel="nofollow">Alle Termine im eigenen Kalender abonnieren</a></p>';
    }
    if ($ld) {
        $h .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $ld], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    }
    if (!$events && is_logged_in()) {
        $h .= '<p class="bs-ev-sub"><a href="' . e(admin_url('plugin', ['slug' => 'termine'])) . '">Termine eintragen</a> (nur für dich sichtbar)</p>';
    }
    return $h . '</div>';
}

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */
add_action('admin_head', function () {
    if (($_GET['p'] ?? '') === 'plugin' && ($_GET['slug'] ?? '') === 'termine') {
        echo '<style>.ev-form input[type=date],.ev-form input[type=time]{width:100%;padding:8px 11px;border:1px solid var(--border-strong);border-radius:8px;font:14px/1.4 var(--font);color:var(--text);background:var(--field,#fff)}'
            . '.ev-form .form-row{grid-template-columns:repeat(4,minmax(0,1fr))}@media (max-width:760px){.ev-form .form-row{grid-template-columns:1fr 1fr}}'
            . '.ev-past td{opacity:.65}.ev-copy{display:flex;gap:8px;align-items:center}.ev-copy input{flex:1;min-width:0}</style>';
    }
});

add_admin_page('termine', 'Termine', function () {
    bs_ev_install();
    $base = admin_url('plugin', ['slug' => 'termine']);

    if (is_post()) {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete') {
            q('DELETE FROM {events} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            flash('success', 'Termin gelöscht.');
            redirect($base . (($_POST['zeit'] ?? '') === 'vergangen' ? '&zeit=vergangen' : ''));
        }
        if ($action === 'delete_past') {
            $n = (int) q_val("SELECT COUNT(*) FROM {events} WHERE (CASE WHEN end_date <> '' THEN end_date ELSE start_date END) < ?", [date('Y-m-d')]);
            q("DELETE FROM {events} WHERE (CASE WHEN end_date <> '' THEN end_date ELSE start_date END) < ?", [date('Y-m-d')]);
            flash('success', $n . ' vergangene Termine gelöscht.');
            redirect($base);
        }
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $in = function (string $k, int $max): string {
                return mb_safe_substr(trim(str_replace("\0", '', (string) ($_POST[$k] ?? ''))), $max);
            };
            $ev = [
                'title' => $in('title', 200),
                'start_date' => $in('start_date', 10),
                'start_time' => $in('start_time', 5),
                'end_date' => $in('end_date', 10),
                'end_time' => $in('end_time', 5),
                'location' => $in('location', 250),
                'description' => $in('description', 5000),
                'url' => $in('url', 500),
            ];
            $errors = [];
            if ($ev['title'] === '') {
                $errors[] = 'Bitte gib einen Titel ein.';
            }
            if (!bs_ev_valid_date($ev['start_date'])) {
                $errors[] = 'Bitte wähle ein gültiges Datum.';
            }
            if ($ev['end_date'] !== '' && (!bs_ev_valid_date($ev['end_date']) || $ev['end_date'] < $ev['start_date'])) {
                $errors[] = 'Das Enddatum muss nach dem Beginn liegen.';
            }
            if ($ev['end_date'] === $ev['start_date']) {
                $ev['end_date'] = '';
            }
            foreach (['start_time', 'end_time'] as $k) {
                if ($ev[$k] !== '' && !bs_ev_valid_time($ev[$k])) {
                    $errors[] = 'Bitte gib Uhrzeiten im Format 18:30 ein.';
                    break;
                }
            }
            if ($ev['start_time'] === '' && $ev['end_time'] !== '') {
                $errors[] = 'Bitte gib auch eine Anfangszeit an – oder lass beide Uhrzeiten leer (ganztägig).';
            }
            if ($ev['end_date'] === '' && $ev['start_time'] !== '' && $ev['end_time'] !== '' && $ev['end_time'] < $ev['start_time']) {
                $errors[] = 'Die Endzeit liegt vor der Anfangszeit. Geht der Termin über Mitternacht, trage bitte ein Enddatum ein.';
            }
            if ($ev['url'] !== '' && resolve_link($ev['url']) === '') {
                $errors[] = 'Der Link ist ungültig. Beispiele: /anmeldung oder https://example.com';
            }
            if ($errors) {
                $GLOBALS['BS_EV_ERRORS'] = $errors;
                $GLOBALS['BS_EV_VALUES'] = $ev + ['id' => $id];
            } else {
                $ev['updated_at'] = now();
                if ($id > 0 && q_one('SELECT id FROM {events} WHERE id = ?', [$id])) {
                    db_update('events', $ev, 'id = ?', [$id]);
                    flash('success', 'Termin gespeichert.');
                } else {
                    $ev['created_at'] = now();
                    db_insert('events', $ev);
                    flash('success', 'Termin angelegt.');
                }
                redirect($base);
            }
        }
    }

    $editId = (int) ($_GET['edit'] ?? 0);
    $copyId = (int) ($_GET['kopie'] ?? 0);
    $form = $GLOBALS['BS_EV_VALUES'] ?? null;
    if (!$form && ($editId || $copyId)) {
        $row = q_one('SELECT * FROM {events} WHERE id = ?', [$editId ?: $copyId]);
        if ($row) {
            $form = $row;
            if ($copyId) {
                $form['id'] = 0;
            }
        }
    }
    if (!$form && isset($_GET['neu'])) {
        $form = ['id' => 0, 'title' => '', 'start_date' => date('Y-m-d', strtotime('+7 days')), 'start_time' => '', 'end_date' => '', 'end_time' => '', 'location' => '', 'description' => '', 'url' => ''];
    }

    if ($form) {
        $isEdit = (int) $form['id'] > 0;
        ?>
        <div class="toolbar"><a class="btn btn-ghost btn-sm" href="<?= e($base) ?>">← Alle Termine</a></div>
        <?php if (!empty($GLOBALS['BS_EV_ERRORS'])): ?>
          <div class="notice notice-error"><?php foreach ($GLOBALS['BS_EV_ERRORS'] as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
        <?php endif; ?>
        <?php if ($copyId && !$isEdit): ?><div class="notice notice-info">Das ist eine Kopie. Ändere das Datum und klicke auf „Termin anlegen“.</div><?php endif; ?>
        <form method="post" class="card narrow-card ev-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
          <h2 class="card-title"><?= $isEdit ? 'Termin bearbeiten' : 'Neuer Termin' ?></h2>
          <div class="field"><label for="ev-title">Titel *</label><input type="text" id="ev-title" name="title" value="<?= e($form['title']) ?>" required maxlength="200" placeholder="z. B. Tag der offenen Tür"></div>
          <div class="form-row">
            <div class="field"><label for="ev-sd">Datum *</label><input type="date" id="ev-sd" name="start_date" value="<?= e($form['start_date']) ?>" required></div>
            <div class="field"><label for="ev-st">Beginn (Uhrzeit)</label><input type="time" id="ev-st" name="start_time" value="<?= e($form['start_time']) ?>"></div>
            <div class="field"><label for="ev-et">Ende (Uhrzeit)</label><input type="time" id="ev-et" name="end_time" value="<?= e($form['end_time']) ?>"></div>
            <div class="field"><label for="ev-ed">Bis Datum</label><input type="date" id="ev-ed" name="end_date" value="<?= e($form['end_date']) ?>"></div>
          </div>
          <p class="muted small" style="margin:-6px 0 16px">Ohne Uhrzeit gilt der Termin als ganztägig. „Bis Datum“ brauchst du nur bei Terminen über mehrere Tage.</p>
          <div class="field"><label for="ev-loc">Ort</label><input type="text" id="ev-loc" name="location" value="<?= e($form['location']) ?>" maxlength="250" placeholder="z. B. Gemeindehaus, Hauptstraße 5, 12345 Musterstadt"></div>
          <div class="field"><label for="ev-desc">Beschreibung</label><textarea id="ev-desc" name="description" rows="5" maxlength="5000"><?= e((string) $form['description']) ?></textarea><small>Leerzeile = neuer Absatz.</small></div>
          <div class="field"><label for="ev-url">Link „Mehr erfahren“ (optional)</label><input type="text" id="ev-url" name="url" value="<?= e($form['url']) ?>" maxlength="500" placeholder="/anmeldung oder https://…"><small>Zum Beispiel zu einer Seite mit Anmeldeformular.</small></div>
          <div class="form-actions"><button class="btn btn-primary"><?= $isEdit ? 'Speichern' : 'Termin anlegen' ?></button><a class="btn btn-ghost" href="<?= e($base) ?>">Abbrechen</a></div>
        </form>
        <?php
        return;
    }

    $past = ($_GET['zeit'] ?? '') === 'vergangen';
    $today = date('Y-m-d');
    $cond = "(CASE WHEN end_date <> '' THEN end_date ELSE start_date END) " . ($past ? '<' : '>=') . ' ?';
    $rows = q_all('SELECT * FROM {events} WHERE ' . $cond . ' ORDER BY start_date ' . ($past ? 'DESC' : 'ASC') . ', start_time, id LIMIT 500', [$today]);
    $nUp = (int) q_val("SELECT COUNT(*) FROM {events} WHERE (CASE WHEN end_date <> '' THEN end_date ELSE start_date END) >= ?", [$today]);
    $nPast = (int) q_val("SELECT COUNT(*) FROM {events} WHERE (CASE WHEN end_date <> '' THEN end_date ELSE start_date END) < ?", [$today]);
    $feed = trusted_absolute_url(url('termine.ics'));
    ?>
    <div class="toolbar">
      <nav class="tabs">
        <a href="<?= e($base) ?>" class="<?= $past ? '' : 'is-active' ?>">Kommende <span><?= $nUp ?></span></a>
        <a href="<?= e($base . '&zeit=vergangen') ?>" class="<?= $past ? 'is-active' : '' ?>">Vergangene <span><?= $nPast ?></span></a>
      </nav>
      <a class="btn btn-primary" href="<?= e(admin_url('plugin', ['slug' => 'termine', 'neu' => 1])) ?>">+ Neuer Termin</a>
    </div>
    <?php if (!$rows): ?>
      <div class="card empty">
        <div class="empty-icon"><?= admin_icon('page') ?></div>
        <h2><?= $past ? 'Keine vergangenen Termine' : 'Noch keine Termine geplant' ?></h2>
        <?php if (!$past): ?><p class="muted">Lege deinen ersten Termin an. Auf der Website zeigst du die Termine mit dem Block <strong>„Termine“</strong> an.</p>
        <p><a class="btn btn-primary" href="<?= e(admin_url('plugin', ['slug' => 'termine', 'neu' => 1])) ?>">+ Neuer Termin</a></p><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="card table-card">
        <table class="table">
          <thead><tr><th>Wann</th><th>Termin</th><th class="col-actions"></th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr class="<?= $past ? 'ev-past' : '' ?>">
              <td class="nowrap"><?= e(bs_ev_weekday($r['start_date'])) ?> <?= e(bs_ev_short($r)) ?></td>
              <td><a class="row-title" href="<?= e(admin_url('plugin', ['slug' => 'termine', 'edit' => $r['id']])) ?>"><?= e($r['title']) ?></a>
                <?php if ($r['location'] !== ''): ?><div class="row-sub"><?= e($r['location']) ?></div><?php endif; ?></td>
              <td class="col-actions"><div class="row-actions">
                <a class="btn btn-sm btn-secondary" href="<?= e(admin_url('plugin', ['slug' => 'termine', 'edit' => $r['id']])) ?>">Bearbeiten</a>
                <a class="btn btn-sm btn-ghost" href="<?= e(admin_url('plugin', ['slug' => 'termine', 'kopie' => $r['id']])) ?>" title="Für einen ähnlichen Termin an einem anderen Tag">Kopieren</a>
                <form method="post" data-confirm="Termin „<?= e($r['title']) ?>“ löschen?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="zeit" value="<?= $past ? 'vergangen' : '' ?>"><button class="btn btn-sm btn-ghost danger" name="action" value="delete">Löschen</button></form>
              </div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($past): ?>
        <form method="post" data-confirm="Alle <?= $nPast ?> vergangenen Termine endgültig löschen?"><?= csrf_field() ?><button class="btn btn-sm btn-ghost danger" name="action" value="delete_past">Alle vergangenen Termine löschen</button></form>
      <?php endif; ?>
    <?php endif; ?>
    <div class="card">
      <h2 class="card-title">Termine auf der Website zeigen</h2>
      <p>Öffne eine Seite im Editor, klicke auf „+ Block hinzufügen“ und wähle unter „Erweiterungen“ den Block <strong>„Termine“</strong>. Vergangene Termine verschwinden dort automatisch.</p>
      <p style="margin-bottom:6px"><strong>Kalender-Abo:</strong> Mit dieser Adresse können Besucher (und du selbst) alle Termine in Google Kalender, Outlook oder dem iPhone-Kalender abonnieren:</p>
      <div class="ev-copy"><input type="text" readonly value="<?= e($feed) ?>" onclick="this.select()" aria-label="Adresse für das Kalender-Abo"></div>
    </div>
    <?php
}, 'edit_content');
