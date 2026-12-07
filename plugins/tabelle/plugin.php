<?php
/**
 * Plugin Name: Tabelle
 * Description: Fügt den Block „Tabelle“ hinzu. Inhalte einfach eintippen oder aus Excel bzw. Google Tabellen kopieren – mit Kopfzeile, Zebrastreifen und automatisch rechtsbündigen Zahlen. Funktioniert auch für Redakteure (ohne HTML).
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/**
 * Eingabe in Zeilen und Zellen zerlegen.
 * Erlaubt sind Tabulatoren (beim Kopieren aus Excel/Google Tabellen) oder senkrechte Striche: A | B | C
 */
function bs_tabelle_parse(string $raw): array
{
    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
    $tabs = strpos($raw, "\t") !== false;
    $rows = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        if ($tabs) {
            $cells = explode("\t", rtrim($line, "\r\n"));
        } else {
            $l = trim($line);
            // Trennlinien wie |---|---| (aus Markdown) überspringen
            if (preg_match('/^\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)*\|?$/', $l)) {
                continue;
            }
            if ($l !== '' && $l[0] === '|') {
                $l = substr($l, 1);
            }
            if (substr($l, -1) === '|') {
                $l = substr($l, 0, -1);
            }
            $cells = explode('|', $l);
        }
        $rows[] = array_slice(array_map('trim', $cells), 0, 30);
        if (count($rows) >= 500) {
            break;
        }
    }
    return $rows;
}

/** Zelleninhalt sicher ausgeben. **fett** und [Linktext](/adresse) werden umgewandelt. */
function bs_tabelle_cell(string $s): string
{
    $h = e($s);
    $h = (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $h);
    return (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', function ($m) {
        $href = resolve_link(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'));
        if ($href === '' || $href === '#') {
            return $m[1];
        }
        return '<a' . link_attrs($href, is_external_link($href)) . '>' . $m[1] . '</a>';
    }, $h);
}

/** Sieht die Zelle wie eine Zahl, ein Preis oder ein Prozentwert aus? */
function bs_tabelle_is_number(string $s): bool
{
    $s = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim($s));
    if ($s === '' || !preg_match('/\d/', $s)) {
        return false;
    }
    return (bool) preg_match('/^(ca\.|~)?[+\-−–]?[€$£]?[\d.,\'’]+(%|€|\$|£|EUR|CHF|kg|g|cm|mm|m|km|l|ml|h|Std\.?|Min\.?|Stk\.?|°C)?\*?$/u', $s);
}

register_block('tabelle', [
    'label' => 'Tabelle',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9.5h18M3 15h18M9.5 9.5V20M15 9.5V20"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Tabelle eintippen oder aus Excel einfügen',
    'fields' => [
        ['name' => 'content', 'type' => 'textarea', 'label' => 'Inhalt der Tabelle', 'rows' => 8, 'summary' => true,
            'default' => "Leistung | Dauer | Preis\nBeratung | 30 Min. | 0 €\nStandard-Paket | 2 Std. | 89 €\nKomplett-Paket | 4 Std. | 159 €",
            'help' => 'Eine Zeile pro Tabellenzeile, Spalten mit | trennen. Oder Zellen in Excel bzw. Google Tabellen markieren, kopieren und hier einfügen. Möglich sind auch **fett** und [Linktext](/seite).'],
        ['name' => 'header', 'type' => 'checkbox', 'label' => 'Erste Zeile ist die Kopfzeile', 'default' => true, 'half' => true],
        ['name' => 'first_col', 'type' => 'checkbox', 'label' => 'Erste Spalte hervorheben', 'default' => false, 'half' => true],
        ['name' => 'style', 'type' => 'select', 'label' => 'Aussehen', 'default' => 'striped', 'half' => true,
            'options' => ['striped' => 'Zebrastreifen', 'lines' => 'Nur Linien', 'boxed' => 'Mit Rahmen']],
        ['name' => 'compact', 'type' => 'checkbox', 'label' => 'Kompakt (weniger Abstand)', 'default' => false, 'half' => true],
        ['name' => 'caption', 'type' => 'text', 'label' => 'Beschriftung unter der Tabelle (optional)'],
    ],
    'render' => function (array $d) {
        static $css = false;
        $rows = bs_tabelle_parse((string) bd($d, 'content'));
        if (!$rows) {
            return '';
        }
        $cols = max(array_map('count', $rows));
        foreach ($rows as $i => $r) {
            $rows[$i] = array_pad($r, $cols, '');
        }
        $head = null;
        if (bd_bool($d, 'header', true) && count($rows) > 1) {
            $head = array_shift($rows);
        }
        // Spalten, in denen nur Zahlen stehen, rechtsbündig ausrichten
        $num = [];
        for ($c = 0; $c < $cols; $c++) {
            $vals = array_filter(array_column($rows, $c), fn ($v) => trim((string) $v) !== '');
            $num[$c] = $vals && count(array_filter($vals, 'bs_tabelle_is_number')) === count($vals);
        }
        $firstCol = bd_bool($d, 'first_col', false);
        $style = bd_choice($d, 'style', ['striped', 'lines', 'boxed'], 'striped');
        $cap = trim((string) bd($d, 'caption'));

        $h = '';
        if (!$css) {
            $css = true;
            $h .= '<style>
.bs-table-wrap{margin:0}
.bs-table-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;border-radius:calc(var(--radius) * .6)}
.bs-table-scroll:focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.bs-table{width:100%;border-collapse:collapse;font-size:.97em;line-height:1.5}
.bs-table th,.bs-table td{padding:.75em .95em;text-align:left;vertical-align:top;border-bottom:1px solid var(--border)}
.bs-table thead th{font-weight:700;border-bottom:2px solid var(--accent);white-space:nowrap;vertical-align:bottom}
.bs-table tbody th{font-weight:650}
.bs-table .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.bs-table a{color:var(--accent);text-underline-offset:3px}
.bs-table.style-striped tbody tr:nth-child(odd){background:var(--surface-alt)}
.bs-table.style-striped tbody td,.bs-table.style-striped tbody th{border-bottom:0}
.bs-table.style-boxed{border:1px solid var(--border)}
.bs-table.style-boxed th,.bs-table.style-boxed td{border:1px solid var(--border)}
.bs-table.style-boxed thead th{background:var(--surface-alt);border-bottom:2px solid var(--accent)}
.bs-table tbody tr:hover{background:color-mix(in srgb,var(--accent) 7%,transparent)}
.bs-table.is-compact th,.bs-table.is-compact td{padding:.42em .65em;font-size:.95em}
.bg-accent .bs-table thead th{border-bottom-color:currentColor}
.bg-accent .bs-table.style-striped tbody tr:nth-child(odd),.bg-accent .bs-table.style-boxed thead th{background:rgba(255,255,255,.12)}
.bg-accent .bs-table a{color:inherit}
.bs-table-wrap figcaption{text-align:left}
</style>';
        }
        $label = $cap !== '' ? $cap : 'Tabelle';
        $h .= '<figure class="bs-table-wrap"><div class="bs-table-scroll" tabindex="0" role="region" aria-label="' . e($label) . '">';
        $h .= '<table class="bs-table style-' . $style . (bd_bool($d, 'compact') ? ' is-compact' : '') . '">';
        if ($head !== null) {
            $h .= '<thead><tr>';
            foreach ($head as $c => $v) {
                $h .= '<th scope="col"' . ($num[$c] ? ' class="num"' : '') . '>' . bs_tabelle_cell((string) $v) . '</th>';
            }
            $h .= '</tr></thead>';
        }
        $h .= '<tbody>';
        foreach ($rows as $r) {
            $h .= '<tr>';
            foreach ($r as $c => $v) {
                $cls = $num[$c] ? ' class="num"' : '';
                if ($firstCol && $c === 0) {
                    $h .= '<th scope="row"' . $cls . '>' . bs_tabelle_cell((string) $v) . '</th>';
                } else {
                    $h .= '<td' . $cls . '>' . bs_tabelle_cell((string) $v) . '</td>';
                }
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table></div>';
        if ($cap !== '') {
            $h .= '<figcaption>' . e($cap) . '</figcaption>';
        }
        return $h . '</figure>';
    },
]);
