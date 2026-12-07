<?php
/**
 * Plugin Name: Öffnungszeiten
 * Description: Fügt den Block „Öffnungszeiten“ hinzu: Wochentabelle mit automatischem Hinweis „Jetzt geöffnet“ oder „Jetzt geschlossen“, markiertem heutigen Tag und abweichenden Zeiten für Feiertage oder Urlaub.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

function bs_oz_days(): array
{
    return [1 => ['mo', 'Montag', 'Mo'], 2 => ['di', 'Dienstag', 'Di'], 3 => ['mi', 'Mittwoch', 'Mi'], 4 => ['do', 'Donnerstag', 'Do'],
        5 => ['fr', 'Freitag', 'Fr'], 6 => ['sa', 'Samstag', 'Sa'], 7 => ['so', 'Sonntag', 'So']];
}

/**
 * Zeiten wie „09:00–18:00“, „8-12, 14-18 Uhr“ oder „geschlossen“ erkennen.
 * Ergebnis: Liste von [Beginn, Ende] in Minuten ab Mitternacht, [] = geschlossen, null = nicht erkannt (z. B. „nach Vereinbarung“)
 */
function bs_oz_parse(string $s): ?array
{
    $s = trim($s);
    if ($s === '' || preg_match('/^(geschlossen|zu|ruhetag|closed|[-–—])$/iu', $s)) {
        return [];
    }
    if (preg_match('/^(24\s*(h|std\.?|stunden)|rund um die uhr|durchgehend( geöffnet)?)$/iu', $s)) {
        return [[0, 1440]];
    }
    if (!preg_match_all('/(\d{1,2})(?:[:.](\d{2}))?\s*(?:uhr)?\s*(?:–|-|—|bis)\s*(\d{1,2})(?:[:.](\d{2}))?/iu', $s, $mm, PREG_SET_ORDER)) {
        return null;
    }
    $ranges = [];
    foreach ($mm as $m) {
        $a = (int) $m[1] * 60 + (int) ($m[2] ?? 0);
        $b = (int) $m[3] * 60 + (int) ($m[4] ?? 0);
        if ($a > 1440 || $b > 1440 || (int) ($m[2] ?? 0) > 59 || (int) ($m[4] ?? 0) > 59) {
            return null;
        }
        if ($b <= $a) {
            $b += 1440; // über Mitternacht, z. B. 18:00–02:00
        }
        $ranges[] = [$a, $b];
    }
    return $ranges;
}

function bs_oz_time(int $m): string
{
    if ($m > 1440) {
        $m -= 1440;
    }
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

/** Anzeigetext (bereits sicher für HTML) und CSS-Klasse für eine Zeitangabe */
function bs_oz_display(string $raw): array
{
    $r = bs_oz_parse($raw);
    if ($r === null) {
        return [e(trim($raw)), ''];
    }
    if (!$r) {
        return ['geschlossen', 'is-closed'];
    }
    if (count($r) === 1 && $r[0] === [0, 1440]) {
        return ['rund um die Uhr', ''];
    }
    // Jeder Zeitraum bleibt zusammen und bricht auf dem Handy nicht mitten im Zeitraum um
    $parts = array_map(fn ($x) => bs_oz_time($x[0]) . "\u{2009}–\u{2009}" . bs_oz_time($x[1]), $r);
    $parts[count($parts) - 1] .= "\u{00A0}Uhr";
    return [implode(', ', array_map(fn ($p) => '<span class="bs-hours-range">' . $p . '</span>', $parts)), ''];
}

/** Abweichende Tage: „24.12. Heiligabend: 09:00–12:00“ oder „31.12.2026: geschlossen“ */
function bs_oz_specials(string $raw): array
{
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
        $line = trim($line);
        if (!preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})?(.*)$/u', $line, $m)) {
            continue;
        }
        $day = (int) $m[1];
        $mon = (int) $m[2];
        $year = $m[3] !== '' ? (int) $m[3] : 0;
        if ($year > 0 && $year < 100) {
            $year += 2000;
        }
        if (!checkdate($mon, $day, $year ?: 2024)) {
            continue;
        }
        $rest = trim($m[4]);
        $label = '';
        $times = $rest;
        // „Name: Zeiten“ – trennender Doppelpunkt ist der erste, der nicht zu einer Uhrzeit wie 09:00 gehört
        if (preg_match('/^(.*?):(?!\d)\s*(.*)$/u', $rest, $mm) || preg_match('/^([^\d:][^:]*):(.*)$/u', $rest, $mm)) {
            $label = trim($mm[1]);
            $times = trim($mm[2]);
        }
        $out[] = ['y' => $year, 'm' => $mon, 'd' => $day, 'label' => $label, 'raw' => $times, 'r' => bs_oz_parse($times)];
        if (count($out) >= 60) {
            break;
        }
    }
    return $out;
}

$bs_oz_fields = [];
foreach (bs_oz_days() as $n => [$key, $long]) {
    $bs_oz_fields[] = ['name' => $key, 'type' => 'text', 'label' => $long, 'half' => true,
        'default' => $n <= 5 ? '09:00–18:00' : ($n === 6 ? '10:00–14:00' : ''),
        'placeholder' => 'leer = geschlossen'] + ($n === 1 ? ['help' => 'Beispiele: 09:00–18:00 · 8-12, 14-18 Uhr · 24 Stunden · leer = geschlossen'] : []);
}
$bs_oz_fields[] = ['name' => 'show_status', 'type' => 'checkbox', 'label' => '„Jetzt geöffnet“ / „Jetzt geschlossen“ anzeigen', 'default' => true, 'half' => true];
$bs_oz_fields[] = ['name' => 'group', 'type' => 'checkbox', 'label' => 'Gleiche Tage zusammenfassen (z. B. Mo – Fr)', 'default' => false, 'half' => true];
$bs_oz_fields[] = ['name' => 'special', 'type' => 'textarea', 'label' => 'Abweichende Tage (optional)', 'rows' => 3,
    'placeholder' => "24.12. Heiligabend: 09:00–12:00\n31.12.2026: geschlossen",
    'help' => 'Ein Tag pro Zeile: Datum, optional ein Name, Doppelpunkt, Zeiten. Ohne Jahreszahl gilt der Tag jedes Jahr. Angezeigt werden automatisch nur die nächsten 60 Tage.'];
$bs_oz_fields[] = ['name' => 'note', 'type' => 'text', 'label' => 'Hinweis darunter (optional)', 'placeholder' => 'z. B. Termine auch nach Vereinbarung'];

register_block('oeffnungszeiten', [
    'label' => 'Öffnungszeiten',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.2 2"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Wochenzeiten mit „Jetzt geöffnet“',
    'fields' => $bs_oz_fields,
    'render' => function (array $d) {
        static $assets = false;
        $days = bs_oz_days();
        $hours = [];
        $json = [];
        foreach ($days as $n => [$key]) {
            $raw = (string) bd($d, $key, '');
            $hours[$n] = $raw;
            $json[$n] = bs_oz_parse($raw);
        }
        $specials = bs_oz_specials((string) bd($d, 'special', ''));
        $cfg = [
            'tz' => date_default_timezone_get(),
            'h' => $json,
            's' => array_map(fn ($s) => ['y' => $s['y'], 'm' => $s['m'], 'd' => $s['d'], 'r' => $s['r']], $specials),
        ];

        $h = '';
        if (!$assets) {
            $assets = true;
            $h .= '<style>
.bs-hours-status{display:inline-flex;align-items:center;flex-wrap:wrap;gap:.25rem .5rem;margin:0 0 1rem;padding:.45em 1em;border-radius:99px;font-size:.95rem;background:color-mix(in srgb,currentColor 7%,transparent)}
.bs-hours-status[hidden]{display:none}
.bs-hours-status .dot{width:.62em;height:.62em;border-radius:50%;background:#9ca3af;flex:none}
.bs-hours-status.is-open .dot{background:#16a34a;box-shadow:0 0 0 3px color-mix(in srgb,#16a34a 25%,transparent)}
.bs-hours-status.is-closed .dot{background:#dc2626}
.bs-hours-status .more{color:var(--muted)}
.bs-hours-table{width:100%;border-collapse:collapse}
.bs-hours-table th,.bs-hours-table td{padding:.62em .8em;border-bottom:1px solid var(--border);text-align:left;font-weight:400;vertical-align:top}
.bs-hours-table th{font-weight:600;white-space:nowrap}
.bs-hours-table td{text-align:right;font-variant-numeric:tabular-nums}
.bs-hours-range{white-space:nowrap}
.bs-hours-table tr.is-closed td{color:var(--muted)}
.bs-hours-table tr.is-today{background:color-mix(in srgb,var(--accent) 9%,transparent)}
.bs-hours-table tr[data-days].is-today th::after{content:"heute";margin-left:.55em;font-size:.7em;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--accent);vertical-align:.12em}
.bs-hours-table small{color:var(--muted);font-weight:400;margin-left:.35em}
.bs-hours-sub{font-weight:700;margin:1.5rem 0 .3rem}
.bs-hours-special[hidden]{display:none}
.bs-hours-special .bs-hours-table th{white-space:normal}
.bs-hours-date{white-space:nowrap}
@media (max-width:640px){.bs-hours-special .bs-hours-table small{display:block;margin-left:0}}
.bs-hours-note{color:var(--muted);font-size:.92rem;margin:.9rem 0 0}
.bg-accent .bs-hours-table tr.is-today{background:rgba(255,255,255,.15)}
.bg-accent .bs-hours-table tr[data-days].is-today th::after{color:inherit}
</style>';
            $h .= '<script>(function(){
var WD=["","Montag","Dienstag","Mittwoch","Donnerstag","Freitag","Samstag","Sonntag"],WS=["","Mo","Di","Mi","Do","Fr","Sa","So"];
function p2(n){return ("0"+n).slice(-2)}
function now(tz){try{var o={};new Intl.DateTimeFormat("en-US",{timeZone:tz,hourCycle:"h23",year:"numeric",month:"numeric",day:"numeric",hour:"numeric",minute:"numeric",weekday:"short"}).formatToParts(new Date()).forEach(function(x){o[x.type]=x.value});return{y:+o.year,m:+o.month,d:+o.day,wd:{Mon:1,Tue:2,Wed:3,Thu:4,Fri:5,Sat:6,Sun:7}[o.weekday],min:(+o.hour%24)*60+(+o.minute)}}catch(e){var n=new Date();return{y:n.getFullYear(),m:n.getMonth()+1,d:n.getDate(),wd:n.getDay()||7,min:n.getHours()*60+n.getMinutes()}}}
function add(t,k){var x=new Date(Date.UTC(t.y,t.m-1,t.d+k));return{y:x.getUTCFullYear(),m:x.getUTCMonth()+1,d:x.getUTCDate(),wd:x.getUTCDay()||7}}
function ranges(c,t){var s=c.s||[];for(var i=0;i<s.length;i++){var x=s[i];if(x.m===t.m&&x.d===t.d&&(!x.y||x.y===t.y))return x.r}var r=c.h[t.wd];return r===undefined?null:r}
function hm(m){m=m>1440?m-1440:m;return p2(Math.floor(m/60))+":"+p2(m%60)}
function init(box){var c;try{c=JSON.parse(box.getAttribute("data-oz"))}catch(e){return}
var n=now(c.tz),t={y:n.y,m:n.m,d:n.d,wd:n.wd},t0=Date.UTC(t.y,t.m-1,t.d),shown=0;
box.querySelectorAll("tr[data-days]").forEach(function(tr){if((","+tr.getAttribute("data-days")+",").indexOf(","+t.wd+",")>-1)tr.classList.add("is-today")});
box.querySelectorAll("tr[data-m]").forEach(function(tr){var y=+tr.getAttribute("data-y"),m=+tr.getAttribute("data-m"),d=+tr.getAttribute("data-d"),yy=y||t.y,ts=Date.UTC(yy,m-1,d);if(!y&&ts<t0){yy++;ts=Date.UTC(yy,m-1,d)}var diff=Math.round((ts-t0)/864e5);if(diff<0||diff>60){tr.hidden=true;return}shown++;var l=tr.querySelector(".bs-hours-date");if(l)l.textContent=(diff===0?"Heute":diff===1?"Morgen":WS[new Date(ts).getUTCDay()||7])+", "+p2(d)+"."+p2(m)+"."+yy;if(diff===0)tr.classList.add("is-today")});
var sp=box.querySelector(".bs-hours-special");if(sp&&!shown)sp.hidden=true;
var st=box.querySelector(".bs-hours-status");if(!st)return;var r=ranges(c,t);if(r===null)return;
var open=null,all=false;(ranges(c,add(t,-1))||[]).forEach(function(x){if(x[1]>1440&&n.min<x[1]-1440)open=x[1]});
r.forEach(function(x){if(n.min>=x[0]&&n.min<x[1]){open=x[1];all=x[0]===0&&x[1]===1440}});
var main,more="";if(open!==null){main="Jetzt geöffnet";more=all?"rund um die Uhr":(open%1440===0?"bis Mitternacht":"bis "+hm(open)+" Uhr");st.classList.add("is-open")}
else{main="Jetzt geschlossen";st.classList.add("is-closed");var nx=null;r.forEach(function(x){if(x[0]>n.min&&(!nx||x[0]<nx.a))nx={a:x[0],k:0}});
for(var k=1;!nx&&k<=21;k++){var dd=add(t,k),rr=ranges(c,dd);if(rr&&rr.length)nx={a:Math.min.apply(null,rr.map(function(x){return x[0]})),k:k,t:dd}}
if(nx)more="öffnet "+(nx.k===0?"heute":nx.k===1?"morgen":nx.k<7?"am "+WD[nx.t.wd]:"am "+p2(nx.t.d)+"."+p2(nx.t.m)+".")+" um "+hm(nx.a)+" Uhr"}
st.querySelector("strong").textContent=main;st.querySelector(".more").textContent=more;st.hidden=false}
function run(){document.querySelectorAll(".bs-hours[data-oz]").forEach(init)}
if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",run);else run()})();</script>';
        }

        $h .= '<div class="bs-hours" data-oz="' . e((string) json_encode($cfg)) . '">';
        if (bd_bool($d, 'show_status', true)) {
            $h .= '<p class="bs-hours-status" role="status" hidden><span class="dot" aria-hidden="true"></span><strong></strong><span class="more"></span></p>';
        }
        // Wochentage (auf Wunsch gleiche Tage zusammenfassen)
        $groups = [];
        $group = bd_bool($d, 'group', false);
        foreach ($hours as $n => $raw) {
            [$txt, $cls] = bs_oz_display($raw);
            $last = $groups ? count($groups) - 1 : -1;
            if ($group && $last >= 0 && $groups[$last]['txt'] === $txt && $groups[$last]['cls'] === $cls) {
                $groups[$last]['days'][] = $n;
            } else {
                $groups[] = ['txt' => $txt, 'cls' => $cls, 'days' => [$n]];
            }
        }
        $h .= '<table class="bs-hours-table"><tbody>';
        foreach ($groups as $g) {
            $first = $g['days'][0];
            $lastDay = $g['days'][count($g['days']) - 1];
            $label = count($g['days']) === 1 ? $days[$first][1] : $days[$first][2] . ' – ' . $days[$lastDay][2];
            $h .= '<tr data-days="' . implode(',', $g['days']) . '"' . ($g['cls'] !== '' ? ' class="' . $g['cls'] . '"' : '') . '>'
                . '<th scope="row">' . e($label) . '</th><td>' . $g['txt'] . '</td></tr>';
        }
        $h .= '</tbody></table>';

        if ($specials) {
            $h .= '<div class="bs-hours-special"><p class="bs-hours-sub">Abweichende Öffnungszeiten</p><table class="bs-hours-table"><tbody>';
            foreach ($specials as $s) {
                [$txt, $cls] = bs_oz_display($s['raw']);
                $date = sprintf('%02d.%02d.', $s['d'], $s['m']) . ($s['y'] ? (string) $s['y'] : '');
                $h .= '<tr data-y="' . $s['y'] . '" data-m="' . $s['m'] . '" data-d="' . $s['d'] . '"' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>'
                    . '<th scope="row"><span class="bs-hours-date">' . e($date) . '</span>' . ($s['label'] !== '' ? '<small>' . e($s['label']) . '</small>' : '') . '</th>'
                    . '<td>' . $txt . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        $note = trim((string) bd($d, 'note'));
        if ($note !== '') {
            $h .= '<p class="bs-hours-note">' . e($note) . '</p>';
        }
        return $h . '</div>';
    },
]);
unset($bs_oz_fields);
