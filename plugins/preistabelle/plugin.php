<?php
/**
 * Plugin Name: Preistabelle
 * Description: Fügt den Block „Preistabelle“ hinzu: Pakete oder Tarife nebeneinander mit Preis, Leistungsliste, Button und hervorgehobener Empfehlung.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

register_block('preistabelle', [
    'label' => 'Preistabelle',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="6" width="6" height="13" rx="1.5"/><rect x="9" y="3" width="6" height="16" rx="1.5"/><rect x="15.5" y="6" width="6" height="13" rx="1.5"/><path d="M11 7.5h2"/></svg>',
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Pakete oder Tarife nebeneinander vergleichen',
    'fields' => [
        ['name' => 'items', 'type' => 'repeater', 'label' => 'Pakete', 'add_label' => 'Paket hinzufügen', 'item_label' => 'name',
            'default' => [
                ['name' => 'Basis', 'badge' => '', 'price' => '19 €', 'period' => 'pro Monat', 'text' => 'Für den Einstieg',
                    'features' => "1 Projekt\nE-Mail-Support\n- Telefon-Support\n- Persönliche Beratung", 'button_text' => 'Auswählen', 'button_url' => '', 'highlight' => false],
                ['name' => 'Plus', 'badge' => 'Beliebt', 'price' => '39 €', 'period' => 'pro Monat', 'text' => 'Für die meisten genau richtig',
                    'features' => "5 Projekte\nE-Mail-Support\nTelefon-Support\n- Persönliche Beratung", 'button_text' => 'Auswählen', 'button_url' => '', 'highlight' => true],
                ['name' => 'Profi', 'badge' => '', 'price' => '79 €', 'period' => 'pro Monat', 'text' => 'Für hohe Ansprüche',
                    'features' => "Unbegrenzte Projekte\nE-Mail-Support\nTelefon-Support\nPersönliche Beratung", 'button_text' => 'Auswählen', 'button_url' => '', 'highlight' => false],
            ],
            'fields' => [
                ['name' => 'name', 'type' => 'text', 'label' => 'Name des Pakets', 'half' => true],
                ['name' => 'badge', 'type' => 'text', 'label' => 'Schild oben (optional)', 'half' => true, 'placeholder' => 'z. B. Beliebt'],
                ['name' => 'price', 'type' => 'text', 'label' => 'Preis', 'half' => true, 'placeholder' => 'z. B. 29 €'],
                ['name' => 'period', 'type' => 'text', 'label' => 'Zusatz zum Preis', 'half' => true, 'placeholder' => 'z. B. pro Monat'],
                ['name' => 'text', 'type' => 'textarea', 'label' => 'Kurze Beschreibung (optional)', 'rows' => 2],
                ['name' => 'features', 'type' => 'textarea', 'label' => 'Leistungen', 'rows' => 5,
                    'help' => 'Eine Leistung pro Zeile. Mit einem Minus davor (z. B. „- Telefon-Support“) erscheint sie durchgestrichen als „nicht enthalten“.'],
                ['name' => 'button_text', 'type' => 'text', 'label' => 'Button-Text', 'half' => true],
                ['name' => 'button_url', 'type' => 'url', 'label' => 'Button-Link', 'half' => true],
                ['name' => 'highlight', 'type' => 'checkbox', 'label' => 'Dieses Paket hervorheben (Empfehlung)'],
            ]],
        ['name' => 'note', 'type' => 'text', 'label' => 'Hinweis unter den Paketen (optional)', 'placeholder' => 'z. B. Alle Preise inkl. MwSt. Monatlich kündbar.'],
    ],
    'render' => function (array $d) {
        static $css = false;
        $items = array_values(array_filter(is_array($d['items'] ?? null) ? $d['items'] : [], function ($it) {
            return is_array($it) && (trim((string) ($it['name'] ?? '')) !== '' || trim((string) ($it['price'] ?? '')) !== '');
        }));
        if (!$items) {
            return '';
        }
        $check = '<svg class="bs-plan-ico" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
        $cross = '<svg class="bs-plan-ico" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg>';

        $h = '';
        if (!$css) {
            $css = true;
            $h .= '<style>
.bs-pricing{display:grid;gap:clamp(1rem,2.4vw,1.6rem);align-items:stretch;padding-top:.9rem}
.bs-pricing.n-1{grid-template-columns:minmax(0,1fr);max-width:420px;margin-inline:auto}
.bs-pricing.n-2{grid-template-columns:repeat(2,minmax(0,1fr));max-width:860px;margin-inline:auto}
.bs-pricing.n-3{grid-template-columns:repeat(3,minmax(0,1fr))}
.bs-pricing.n-4{grid-template-columns:repeat(4,minmax(0,1fr))}
.bs-plan{position:relative;display:flex;flex-direction:column;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:1.9rem 1.6rem 1.6rem}
.bs-plan.is-featured{border:2px solid var(--accent);box-shadow:0 22px 48px -26px color-mix(in srgb,var(--accent) 70%,transparent)}
.bs-plan-badge{position:absolute;top:0;left:50%;transform:translate(-50%,-50%);background:var(--accent);color:var(--accent-contrast);font-size:.78rem;font-weight:700;letter-spacing:.03em;text-transform:uppercase;padding:.35em .9em;border-radius:99px;white-space:nowrap}
.bs-plan-name{font-size:1.15rem;margin:0 0 .6rem}
.bs-plan-price{display:flex;flex-wrap:wrap;align-items:baseline;gap:.2rem .45rem;margin:0 0 .5rem}
.bs-plan-price strong{font-size:clamp(2rem,4vw,2.6rem);line-height:1.05;letter-spacing:-.02em;font-family:var(--font-heading,inherit)}
.bs-plan-price span{color:var(--muted);font-size:.92rem}
.bs-plan-text{color:var(--muted);margin:0 0 1rem}
.bs-plan-features{list-style:none;margin:.4rem 0 1.5rem;padding:1.1rem 0 0;border-top:1px solid var(--border);display:grid;gap:.55rem}
.bs-plan-features li{display:flex;gap:.55rem;align-items:flex-start;line-height:1.45}
.bs-plan-ico{flex:none;margin-top:.12em}
.bs-plan-features .is-yes .bs-plan-ico{color:var(--accent)}
.bs-plan-features .is-no{color:var(--muted)}
.bs-plan-features .is-no span{text-decoration:line-through;text-decoration-thickness:1px}
.bs-plan-features .is-no .bs-plan-ico{opacity:.6}
.bs-plan .btn{margin-top:auto;width:100%}
.bs-pricing-note{text-align:center;color:var(--muted);font-size:.9rem;margin:1.3rem 0 0}
.bs-sr{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.bg-accent .bs-plan{background:rgba(255,255,255,.1);border-color:rgba(255,255,255,.3)}
.bg-accent .bs-plan.is-featured{border-color:currentColor}
.bg-accent .bs-plan-badge{background:var(--accent-contrast);color:var(--accent)}
.bg-accent .bs-plan-features .is-yes .bs-plan-ico{color:inherit}
@media (max-width:980px){.bs-pricing.n-3,.bs-pricing.n-4{grid-template-columns:repeat(2,minmax(0,1fr))}.bs-pricing{row-gap:2rem}}
@media (max-width:640px){.bs-pricing[class*="n-"]{grid-template-columns:minmax(0,1fr)}}
</style>';
        }
        $n = min(4, count($items));
        $h .= '<div class="bs-pricing n-' . $n . '">';
        foreach ($items as $it) {
            $featured = !empty($it['highlight']);
            $h .= '<div class="bs-plan' . ($featured ? ' is-featured' : '') . '">';
            $badge = trim((string) ($it['badge'] ?? ''));
            if ($badge !== '') {
                $h .= '<span class="bs-plan-badge">' . e($badge) . '</span>';
            }
            $name = trim((string) ($it['name'] ?? ''));
            if ($name !== '') {
                $h .= '<h3 class="bs-plan-name">' . e($name) . '</h3>';
            }
            $price = trim((string) ($it['price'] ?? ''));
            $period = trim((string) ($it['period'] ?? ''));
            if ($price !== '' || $period !== '') {
                $h .= '<p class="bs-plan-price">' . ($price !== '' ? '<strong>' . e($price) . '</strong>' : '') . ($period !== '' ? '<span>' . e($period) . '</span>' : '') . '</p>';
            }
            $text = trim((string) ($it['text'] ?? ''));
            if ($text !== '') {
                $h .= '<p class="bs-plan-text">' . nl2br(e($text)) . '</p>';
            }
            $lines = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) ($it['features'] ?? '')) ?: []), 'strlen');
            if ($lines) {
                $h .= '<ul class="bs-plan-features">';
                foreach ($lines as $line) {
                    if (preg_match('/^[-–—✗✕×]\s*(.+)$/u', $line, $m)) {
                        $h .= '<li class="is-no">' . $cross . '<span><span class="bs-sr">Nicht enthalten: </span>' . e($m[1]) . '</span></li>';
                    } else {
                        $line = (string) preg_replace('/^[+✓✔]\s*/u', '', $line);
                        $h .= '<li class="is-yes">' . $check . '<span>' . e($line) . '</span></li>';
                    }
                }
                $h .= '</ul>';
            }
            $bt = trim((string) ($it['button_text'] ?? ''));
            if ($bt !== '') {
                $href = resolve_link((string) ($it['button_url'] ?? '')) ?: '#';
                $h .= '<a class="btn ' . ($featured ? 'btn-primary' : 'btn-outline') . '"' . link_attrs($href, is_external_link($href)) . '>' . e($bt) . '</a>';
            }
            $h .= '</div>';
        }
        $h .= '</div>';
        $note = trim((string) bd($d, 'note'));
        if ($note !== '') {
            $h .= '<p class="bs-pricing-note">' . e($note) . '</p>';
        }
        return $h;
    },
]);
