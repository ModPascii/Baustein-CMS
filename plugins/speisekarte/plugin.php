<?php
/**
 * Plugin Name: Speisekarte
 * Description: Fügt den Block „Speisekarte“ hinzu: Gerichte oder Produkte in Kategorien mit Preis, Beschreibung, Allergenen, Kennzeichnung (vegetarisch, vegan, scharf) und Sprungleiste.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/** Übliche Kennzeichnung nach Lebensmittel-Informationsverordnung (Buchstaben) und Zusatzstoffe (Zahlen) */
function bs_sk_codes(): array
{
    return [
        'A' => 'Glutenhaltiges Getreide',
        'B' => 'Krebstiere',
        'C' => 'Eier',
        'D' => 'Fisch',
        'E' => 'Erdnüsse',
        'F' => 'Soja',
        'G' => 'Milch und Laktose',
        'H' => 'Schalenfrüchte (Nüsse)',
        'L' => 'Sellerie',
        'M' => 'Senf',
        'N' => 'Sesam',
        'O' => 'Sulfite',
        'P' => 'Lupinen',
        'R' => 'Weichtiere',
        '1' => 'mit Farbstoff',
        '2' => 'mit Konservierungsstoff',
        '3' => 'mit Antioxidationsmittel',
        '4' => 'mit Geschmacksverstärker',
        '5' => 'geschwefelt',
        '6' => 'geschwärzt',
        '7' => 'gewachst',
        '8' => 'mit Phosphat',
        '9' => 'mit Süßungsmittel',
        '10' => 'enthält eine Phenylalaninquelle',
        '11' => 'koffeinhaltig',
        '12' => 'chininhaltig',
    ];
}

/** „A, C, G“ oder „a c g 3“ → ['A', 'C', 'G', '3'] */
function bs_sk_parse_codes(string $s): array
{
    $out = [];
    foreach (preg_split('/[\s,;\/]+/u', strtoupper(trim($s))) ?: [] as $c) {
        if (preg_match('/^[A-Z]$|^\d{1,2}$/', $c) && !in_array($c, $out, true)) {
            $out[] = $c;
        }
    }
    return $out;
}

/** „12,5“ → „12,50 €“. Andere Angaben (z. B. „ab 9 €“ oder „Tagespreis“) bleiben, wie sie sind. */
function bs_sk_price(string $p): string
{
    $p = trim($p);
    if (preg_match('/^\d{1,6}([.,]\d{1,2})?$/', $p)) {
        return number_format((float) str_replace(',', '.', $p), 2, ',', '.') . ' €';
    }
    return $p;
}

function bs_sk_icon(string $name): string
{
    $paths = [
        'veg' => '<path d="M5 19c0-8 5-13 14-14-1 9-6 14-14 14Z"/><path d="M5 19c3-4 6-7 9-9"/>',
        'vegan' => '<path d="m4 5 8 15 8-15"/><path d="M14.5 9.5c1-2.2 2.8-3.3 5-3.5"/>',
        'spicy' => '<path d="M14 6c4 0 6 3 6 6 0 4-5 8-11 8-2 0-4-1-5-2 6 0 8-5 8-9 0-2 1-3 2-3Z"/><path d="M14 6c0-2 1-3 3-3"/>',
    ];
    return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

register_block('speisekarte', [
    'label' => 'Speisekarte',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3v8M4.5 3v5a2.5 2.5 0 0 0 5 0V3M7 11v10"/><path d="M17 21V3c-2.2 1-3.5 3.6-3.5 7.5 0 2 1 3 3.5 3"/></svg>',
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Gerichte oder Produkte mit Preisen, nach Kategorien sortiert',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'summary' => true, 'placeholder' => 'z. B. Unsere Speisekarte'],
        ['name' => 'intro', 'type' => 'textarea', 'label' => 'Einleitung (optional)', 'rows' => 2],
        ['name' => 'categories', 'type' => 'repeater', 'label' => 'Kategorien', 'add_label' => 'Kategorie hinzufügen', 'item_label' => 'title',
            'default' => [
                ['title' => 'Vorspeisen', 'text' => '', 'items' => [
                    ['title' => 'Bruschetta', 'text' => 'Geröstetes Brot mit Tomaten, Basilikum und Knoblauch', 'size' => '', 'price' => '6,50', 'allergens' => 'A', 'badge' => '', 'veg' => true, 'vegan' => true, 'spicy' => false, 'soldout' => false, 'image' => null],
                    ['title' => 'Tomatensuppe', 'text' => 'Hausgemacht, mit einem Klecks Sahne', 'size' => '', 'price' => '5,90', 'allergens' => 'G, L', 'badge' => '', 'veg' => true, 'vegan' => false, 'spicy' => false, 'soldout' => false, 'image' => null],
                ]],
                ['title' => 'Hauptgerichte', 'text' => 'Zu allen Hauptgerichten servieren wir einen kleinen Salat.', 'items' => [
                    ['title' => 'Wiener Schnitzel', 'text' => 'Vom Kalb, mit Bratkartoffeln und Preiselbeeren', 'size' => '', 'price' => '18,90', 'allergens' => 'A, C, G', 'badge' => 'Empfehlung', 'veg' => false, 'vegan' => false, 'spicy' => false, 'soldout' => false, 'image' => null],
                    ['title' => 'Gemüse-Curry', 'text' => 'Mit Kokosmilch, Koriander und Basmatireis', 'size' => '', 'price' => '14,50', 'allergens' => 'F', 'badge' => '', 'veg' => true, 'vegan' => true, 'spicy' => true, 'soldout' => false, 'image' => null],
                ]],
                ['title' => 'Getränke', 'text' => '', 'items' => [
                    ['title' => 'Hausgemachte Limonade', 'text' => 'Zitrone und Minze', 'size' => '0,4 l', 'price' => '4,20', 'allergens' => '', 'badge' => '', 'veg' => false, 'vegan' => false, 'spicy' => false, 'soldout' => false, 'image' => null],
                ]],
            ],
            'fields' => [
                ['name' => 'title', 'type' => 'text', 'label' => 'Name der Kategorie', 'placeholder' => 'z. B. Vorspeisen'],
                ['name' => 'text', 'type' => 'textarea', 'label' => 'Hinweis zur Kategorie (optional)', 'rows' => 2],
                ['name' => 'items', 'type' => 'repeater', 'label' => 'Einträge', 'add_label' => 'Eintrag hinzufügen', 'item_label' => 'title',
                    'fields' => [
                        ['name' => 'title', 'type' => 'text', 'label' => 'Name', 'half' => true],
                        ['name' => 'price', 'type' => 'text', 'label' => 'Preis', 'half' => true, 'placeholder' => 'z. B. 12,50',
                            'help' => 'Eine reine Zahl wird automatisch als Euro-Betrag geschrieben. Du kannst auch Text eintragen, z. B. „ab 9 €“.'],
                        ['name' => 'text', 'type' => 'textarea', 'label' => 'Beschreibung (optional)', 'rows' => 2],
                        ['name' => 'size', 'type' => 'text', 'label' => 'Menge oder Größe (optional)', 'half' => true, 'placeholder' => 'z. B. 0,3 l oder 250 g'],
                        ['name' => 'badge', 'type' => 'text', 'label' => 'Schild (optional)', 'half' => true, 'placeholder' => 'z. B. Neu oder Empfehlung'],
                        ['name' => 'allergens', 'type' => 'text', 'label' => 'Allergene und Zusatzstoffe (optional)', 'placeholder' => 'z. B. A, C, G, 3',
                            'help' => 'Buchstaben für Allergene, Zahlen für Zusatzstoffe, mit Komma getrennt. Die Erklärung erscheint automatisch unter der Karte.'],
                        ['name' => 'veg', 'type' => 'checkbox', 'label' => 'Vegetarisch', 'half' => true],
                        ['name' => 'vegan', 'type' => 'checkbox', 'label' => 'Vegan', 'half' => true],
                        ['name' => 'spicy', 'type' => 'checkbox', 'label' => 'Scharf', 'half' => true],
                        ['name' => 'soldout', 'type' => 'checkbox', 'label' => 'Gerade nicht erhältlich', 'half' => true],
                        ['name' => 'image', 'type' => 'image', 'label' => 'Bild (optional)'],
                    ]],
            ]],
        ['name' => 'layout', 'type' => 'select', 'label' => 'Darstellung', 'half' => true, 'default' => 'list',
            'options' => ['list' => 'Eine Spalte', 'two' => 'Zwei Spalten (auf großen Bildschirmen)']],
        ['name' => 'nav', 'type' => 'checkbox', 'label' => 'Sprungleiste zu den Kategorien anzeigen', 'half' => true, 'default' => true],
        ['name' => 'dots', 'type' => 'checkbox', 'label' => 'Punktlinie zwischen Name und Preis', 'half' => true, 'default' => true],
        ['name' => 'legend', 'type' => 'checkbox', 'label' => 'Erklärung der Allergene anzeigen', 'half' => true, 'default' => true],
        ['name' => 'legend_extra', 'type' => 'textarea', 'label' => 'Eigene Kennzeichnungen (optional)', 'rows' => 3, 'placeholder' => "K = mit Koffein\n13 = mit Alkohol",
            'help' => 'Eine pro Zeile im Format „Code = Bedeutung“. Damit kannst du auch die vorgegebenen Erklärungen ändern.'],
        ['name' => 'note', 'type' => 'text', 'label' => 'Hinweis unter der Karte (optional)', 'placeholder' => 'z. B. Alle Preise in Euro inkl. MwSt.'],
    ],
    'render' => 'bs_sk_render',
]);

function bs_sk_render(array $d, array $b): string
{
    static $css = false;
    $cats = [];
    foreach (is_array($d['categories'] ?? null) ? $d['categories'] : [] as $c) {
        if (!is_array($c)) {
            continue;
        }
        $items = array_values(array_filter(is_array($c['items'] ?? null) ? $c['items'] : [], function ($it) {
            return is_array($it) && trim((string) ($it['title'] ?? '')) !== '';
        }));
        if ($items || trim((string) ($c['title'] ?? '')) !== '') {
            $c['items'] = $items;
            $cats[] = $c;
        }
    }
    if (!$cats) {
        return '';
    }
    $two = bd_choice($d, 'layout', ['list', 'two'], 'list') === 'two';
    $dots = bd_bool($d, 'dots', true);

    // Erklärungen: Vorgaben plus eigene Zeilen „Code = Bedeutung“
    $codes = bs_sk_codes();
    foreach (preg_split('/\r\n|\r|\n/', (string) bd($d, 'legend_extra')) ?: [] as $line) {
        if (preg_match('/^\s*([A-Za-z]|\d{1,2})\s*[=:–-]\s*(.+)$/u', $line, $m)) {
            $codes[strtoupper($m[1])] = trim($m[2]);
        }
    }

    $h = '';
    if (!$css) {
        $css = true;
        $h .= '<style>
.bs-menu{--sk-gap:clamp(1.6rem,4vw,2.6rem)}
.bs-menu-head{margin-bottom:1.4rem}
.bs-menu-head h2{margin:0 0 .4rem}
.bs-menu-intro{color:var(--muted);margin:0}
.bs-menu-nav{display:flex;flex-wrap:wrap;gap:.45rem;margin:0 0 var(--sk-gap);padding:0;list-style:none}
.bs-menu-nav a{display:inline-block;padding:.38em .95em;border:1px solid var(--border);border-radius:99px;color:inherit;text-decoration:none;font-size:.92rem;background:var(--surface)}
.bs-menu-nav a:hover{border-color:var(--accent);color:var(--accent)}
.bs-menu-nav a:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.bs-menu-cats{display:grid;gap:var(--sk-gap)}
.bs-menu.is-two .bs-menu-cats{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:clamp(2rem,5vw,4rem);align-items:start}
.bs-menu-cat{scroll-margin-top:calc(var(--header-h,70px) + 1.25rem)}
.has-adminbar .bs-menu-cat{scroll-margin-top:calc(var(--header-h,70px) + 36px + 1.25rem)}
.bs-menu-cat > h3{font-family:var(--font-heading,inherit);font-size:clamp(1.3rem,2.6vw,1.6rem);margin:0 0 .3rem;padding-bottom:.45rem;border-bottom:2px solid var(--accent)}
.bs-menu-catnote{color:var(--muted);font-size:.93rem;margin:.6rem 0 0}
.bs-menu-list{list-style:none;margin:0;padding:0}
.bs-menu-item{display:flex;gap:1rem;align-items:flex-start;padding:.95rem 0;border-bottom:1px solid var(--border)}
.bs-menu-item:last-child{border-bottom:0}
.bs-menu-img{flex:none;width:72px;height:72px;border-radius:min(var(--radius),12px);overflow:hidden;background:var(--surface-alt,var(--border))}
.bs-menu-img img{width:100%;height:100%;object-fit:cover;display:block}
.bs-menu-main{flex:1;min-width:0}
.bs-menu-row{display:flex;align-items:baseline;gap:.5rem}
.bs-menu-name{font-weight:650;line-height:1.35;margin:0;font-size:1.04rem}
.bs-menu-size{color:var(--muted);font-weight:400;font-size:.9rem;white-space:nowrap}
.bs-menu-fill{flex:1;min-width:1.5rem}
.bs-menu.has-dots .bs-menu-fill{border-bottom:2px dotted color-mix(in srgb,var(--muted) 45%,transparent);transform:translateY(-.3em)}
.bs-menu-price{font-weight:650;white-space:nowrap;font-variant-numeric:tabular-nums}
.bs-menu-desc{color:var(--muted);margin:.25rem 0 0;font-size:.95rem;line-height:1.5}
.bs-menu-meta{display:flex;flex-wrap:wrap;align-items:center;gap:.35rem .5rem;margin-top:.45rem}
.bs-menu-badge{background:var(--accent);color:var(--accent-contrast);font-size:.74rem;font-weight:700;padding:.18em .65em;border-radius:99px;line-height:1.5}
.bs-menu-tag{display:inline-flex;align-items:center;gap:.25rem;font-size:.8rem;color:var(--muted);border:1px solid var(--border);border-radius:99px;padding:.12em .55em .12em .4em;line-height:1.5}
.bs-menu-tag.t-veg,.bs-menu-tag.t-vegan{color:#2f7a3a;border-color:color-mix(in srgb,#2f7a3a 35%,transparent)}
.bs-menu-tag.t-spicy{color:#b4361f;border-color:color-mix(in srgb,#b4361f 35%,transparent)}
.bs-menu-codes{font-size:.8rem;color:var(--muted);letter-spacing:.02em}
.bs-menu-codes abbr{text-decoration:none;cursor:help}
.bs-menu-item.is-out .bs-menu-name,.bs-menu-item.is-out .bs-menu-price{text-decoration:line-through;text-decoration-thickness:1px;color:var(--muted)}
.bs-menu-out{font-size:.8rem;font-weight:600;color:var(--muted)}
.bs-menu-foot{margin-top:var(--sk-gap);padding-top:1.1rem;border-top:1px solid var(--border);color:var(--muted);font-size:.86rem;line-height:1.6}
.bs-menu-foot p{margin:0 0 .5rem}
.bs-menu-legend{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:.2rem 1.2rem;margin:0;padding:0;list-style:none}
.bs-menu-legend b{display:inline-block;min-width:1.6em;color:var(--text)}
.bg-dark .bs-menu-tag.t-veg,.bg-dark .bs-menu-tag.t-vegan,.bg-accent .bs-menu-tag{color:inherit;border-color:currentColor}
.bg-accent .bs-menu-cat > h3{border-color:currentColor}
.bg-accent .bs-menu-badge{background:var(--accent-contrast);color:var(--accent)}
.bs-sr{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
@media (max-width:860px){.bs-menu.is-two .bs-menu-cats{grid-template-columns:minmax(0,1fr)}}
@media (max-width:520px){.bs-menu-img{width:58px;height:58px}.bs-menu-fill{min-width:.75rem}}
</style>';
    }

    $classes = 'bs-menu' . ($two ? ' is-two' : '') . ($dots ? ' has-dots' : '');
    $h .= '<div class="' . $classes . '">';
    $title = trim((string) bd($d, 'title'));
    $intro = trim((string) bd($d, 'intro'));
    if ($title !== '' || $intro !== '') {
        $h .= '<div class="bs-menu-head">' . ($title !== '' ? '<h2>' . e($title) . '</h2>' : '') . ($intro !== '' ? '<p class="bs-menu-intro">' . nl2br(e($intro)) . '</p>' : '') . '</div>';
    }

    // Anker für die Sprungleiste
    $anchors = [];
    foreach ($cats as $i => $c) {
        $slug = slugify((string) ($c['title'] ?? '')) ?: 'kategorie-' . ($i + 1);
        $a = 'karte-' . $slug;
        $n = 2;
        while (in_array($a, $anchors, true)) {
            $a = 'karte-' . $slug . '-' . $n++;
        }
        $anchors[$i] = $a;
    }
    $named = array_filter($cats, function ($c) {
        return trim((string) ($c['title'] ?? '')) !== '';
    });
    if (bd_bool($d, 'nav', true) && count($named) > 1) {
        $h .= '<nav aria-label="Kategorien"><ul class="bs-menu-nav">';
        foreach ($cats as $i => $c) {
            $t = trim((string) ($c['title'] ?? ''));
            if ($t !== '') {
                $h .= '<li><a href="#' . e($anchors[$i]) . '">' . e($t) . '</a></li>';
            }
        }
        $h .= '</ul></nav>';
    }

    $used = [];
    $h .= '<div class="bs-menu-cats">';
    foreach ($cats as $i => $c) {
        $t = trim((string) ($c['title'] ?? ''));
        $h .= '<section class="bs-menu-cat" id="' . e($anchors[$i]) . '"' . ($t !== '' ? ' aria-label="' . e($t) . '"' : '') . '>';
        if ($t !== '') {
            $h .= '<h3>' . e($t) . '</h3>';
        }
        $note = trim((string) ($c['text'] ?? ''));
        if ($note !== '') {
            $h .= '<p class="bs-menu-catnote">' . nl2br(e($note)) . '</p>';
        }
        if ($c['items']) {
            $h .= '<ul class="bs-menu-list">';
            foreach ($c['items'] as $it) {
                $out = !empty($it['soldout']);
                $h .= '<li class="bs-menu-item' . ($out ? ' is-out' : '') . '">';
                $img = img_value($it['image'] ?? null);
                if ($img['src'] !== '') {
                    $h .= '<div class="bs-menu-img">' . img_tag($img, '', '', true, '72px') . '</div>';
                }
                $h .= '<div class="bs-menu-main"><div class="bs-menu-row">';
                $size = trim((string) ($it['size'] ?? ''));
                $h .= '<p class="bs-menu-name">' . e(trim((string) $it['title'])) . ($size !== '' ? ' <span class="bs-menu-size">' . e($size) . '</span>' : '') . '</p>';
                $price = bs_sk_price((string) ($it['price'] ?? ''));
                $h .= '<span class="bs-menu-fill" aria-hidden="true"></span>';
                if ($price !== '') {
                    $h .= '<span class="bs-menu-price">' . ($out ? '<span class="bs-sr">Nicht erhältlich, Preis: </span>' : '') . e($price) . '</span>';
                }
                $h .= '</div>';
                $desc = trim((string) ($it['text'] ?? ''));
                if ($desc !== '') {
                    $h .= '<p class="bs-menu-desc">' . nl2br(e($desc)) . '</p>';
                }
                $meta = '';
                if ($out) {
                    $meta .= '<span class="bs-menu-out">Gerade nicht erhältlich</span>';
                }
                $badge = trim((string) ($it['badge'] ?? ''));
                if ($badge !== '') {
                    $meta .= '<span class="bs-menu-badge">' . e($badge) . '</span>';
                }
                if (!empty($it['vegan'])) {
                    $meta .= '<span class="bs-menu-tag t-vegan">' . bs_sk_icon('vegan') . 'vegan</span>';
                } elseif (!empty($it['veg'])) {
                    $meta .= '<span class="bs-menu-tag t-veg">' . bs_sk_icon('veg') . 'vegetarisch</span>';
                }
                if (!empty($it['spicy'])) {
                    $meta .= '<span class="bs-menu-tag t-spicy">' . bs_sk_icon('spicy') . 'scharf</span>';
                }
                $list = bs_sk_parse_codes((string) ($it['allergens'] ?? ''));
                if ($list) {
                    $parts = [];
                    foreach ($list as $code) {
                        $used[$code] = true;
                        $parts[] = isset($codes[$code]) ? '<abbr title="' . e($codes[$code]) . '">' . e($code) . '</abbr>' : e($code);
                    }
                    $meta .= '<span class="bs-menu-codes"><span class="bs-sr">Allergene und Zusatzstoffe: </span>' . implode(', ', $parts) . '</span>';
                }
                if ($meta !== '') {
                    $h .= '<div class="bs-menu-meta">' . $meta . '</div>';
                }
                $h .= '</div></li>';
            }
            $h .= '</ul>';
        }
        $h .= '</section>';
    }
    $h .= '</div>';

    $foot = '';
    if (bd_bool($d, 'legend', true) && $used) {
        // Erst Buchstaben, dann Zahlen in der richtigen Reihenfolge
        $keys = array_keys($used);
        usort($keys, function ($x, $y) {
            $nx = ctype_digit((string) $x);
            $ny = ctype_digit((string) $y);
            if ($nx !== $ny) {
                return $nx ? 1 : -1;
            }
            return $nx ? (int) $x <=> (int) $y : strcmp((string) $x, (string) $y);
        });
        $li = '';
        foreach ($keys as $k) {
            if (isset($codes[$k])) {
                $li .= '<li><b>' . e((string) $k) . '</b> ' . e($codes[$k]) . '</li>';
            }
        }
        if ($li !== '') {
            $foot .= '<p><strong>Allergene und Zusatzstoffe</strong></p><ul class="bs-menu-legend">' . $li . '</ul>';
        }
    }
    $note = trim((string) bd($d, 'note'));
    if ($note !== '') {
        $foot .= '<p' . ($foot !== '' ? ' style="margin-top:.8rem"' : '') . '>' . e($note) . '</p>';
    }
    if ($foot !== '') {
        $h .= '<div class="bs-menu-foot">' . $foot . '</div>';
    }
    return $h . '</div>';
}
