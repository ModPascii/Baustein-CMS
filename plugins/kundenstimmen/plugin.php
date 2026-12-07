<?php
/**
 * Plugin Name: Kundenstimmen
 * Description: Fügt den Block „Kundenstimmen“ hinzu: Bewertungen mit Sternen, Name, Foto oder Initialen – als Karten oder schlicht, auf Wunsch mit Durchschnittsbewertung.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/** Sterne als Grafik (für Bildschirmleser mit Text „4 von 5 Sternen“) */
function bs_stimmen_stars(float $value): string
{
    $star = 'M12 2.8l2.75 5.8 6.35.75-4.7 4.35 1.25 6.3L12 16.9 6.35 20l1.25-6.3-4.7-4.35 6.35-.75z';
    $label = str_replace('.', ',', (string) round($value, 1)) . ' von 5 Sternen';
    $h = '<span class="bs-stars" role="img" aria-label="' . e($label) . '">';
    for ($i = 1; $i <= 5; $i++) {
        $fill = max(0, min(1, $value - ($i - 1)));
        $cls = $fill >= .75 ? 'on' : ($fill >= .25 ? 'half' : 'off');
        $h .= '<svg class="bs-star ' . $cls . '" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="' . $star . '"/></svg>';
    }
    return $h . '</span>';
}

register_block('kundenstimmen', [
    'label' => 'Kundenstimmen',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-9l-4.5 3.5V16H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/><path d="m12 7.6.95 2 2.15.25-1.6 1.5.45 2.15L12 12.4l-1.95 1.1.45-2.15-1.6-1.5 2.15-.25z"/></svg>',
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Bewertungen mit Sternen, Name und Foto',
    'fields' => [
        ['name' => 'items', 'type' => 'repeater', 'label' => 'Stimmen', 'add_label' => 'Stimme hinzufügen', 'item_label' => 'name',
            'default' => [
                ['text' => 'Sehr freundliche Beratung und alles wurde schnell und zuverlässig erledigt. Gerne wieder!', 'name' => 'Anna M.', 'role' => 'Kundin aus Musterstadt', 'rating' => '5', 'image' => null],
                ['text' => 'Hat super geklappt. Man merkt, dass hier mit viel Herzblut gearbeitet wird.', 'name' => 'Thomas K.', 'role' => 'Stammkunde', 'rating' => '5', 'image' => null],
                ['text' => 'Gutes Preis-Leistungs-Verhältnis und ehrliche Tipps. Klare Empfehlung.', 'name' => 'Sabine R.', 'role' => '', 'rating' => '4', 'image' => null],
            ],
            'fields' => [
                ['name' => 'text', 'type' => 'textarea', 'label' => 'Was sagt die Person?', 'rows' => 3],
                ['name' => 'name', 'type' => 'text', 'label' => 'Name', 'half' => true, 'placeholder' => 'z. B. Anna M.'],
                ['name' => 'role', 'type' => 'text', 'label' => 'Ort, Firma oder Rolle (optional)', 'half' => true],
                ['name' => 'rating', 'type' => 'select', 'label' => 'Sterne', 'default' => '5', 'half' => true,
                    'options' => ['5' => '★★★★★  5 Sterne', '4' => '★★★★☆  4 Sterne', '3' => '★★★☆☆  3 Sterne', '2' => '★★☆☆☆  2 Sterne', '1' => '★☆☆☆☆  1 Stern', '0' => 'Keine Sterne anzeigen']],
                ['name' => 'image', 'type' => 'image', 'label' => 'Foto (optional – sonst erscheinen die Initialen)'],
            ]],
        ['name' => 'cols', 'type' => 'select', 'label' => 'Spalten', 'default' => '3', 'half' => true, 'options' => ['1' => '1', '2' => '2', '3' => '3']],
        ['name' => 'style', 'type' => 'select', 'label' => 'Stil', 'default' => 'cards', 'half' => true, 'options' => ['cards' => 'Karten', 'plain' => 'Schlicht']],
        ['name' => 'average', 'type' => 'checkbox', 'label' => 'Durchschnitt über den Stimmen anzeigen (z. B. „4,7 von 5“)', 'default' => false],
    ],
    'render' => function (array $d) {
        static $css = false;
        $items = array_values(array_filter(is_array($d['items'] ?? null) ? $d['items'] : [], function ($it) {
            return is_array($it) && trim((string) ($it['text'] ?? '')) !== '';
        }));
        if (!$items) {
            return '';
        }
        $h = '';
        if (!$css) {
            $css = true;
            $h .= '<style>
.bs-reviews{display:grid;gap:clamp(1rem,2.4vw,1.6rem)}
.bs-reviews.cols-2{grid-template-columns:repeat(2,minmax(0,1fr))}
.bs-reviews.cols-3{grid-template-columns:repeat(3,minmax(0,1fr))}
.bs-review{margin:0;display:flex;flex-direction:column;gap:1rem}
.bs-reviews.style-cards .bs-review{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:1.6rem}
.bs-review blockquote{margin:0;font-size:1.05rem;line-height:1.6;flex:1}
.bs-review blockquote p{margin:0}
.bs-reviews.style-cards .bs-review blockquote::before{content:"\201E";display:block;font-family:Georgia,serif;font-size:2.6rem;line-height:.5;height:.45em;color:var(--accent);opacity:.5}
.bs-stars{display:inline-flex;gap:2px;line-height:0}
.bs-star{fill:currentColor;color:color-mix(in srgb,currentColor 22%,transparent)}
.bs-star.on{color:#f5a524}
.bs-star.half{color:#f5a524;opacity:.55}
.bs-review figcaption{display:flex;align-items:center;gap:.8rem;margin:0;text-align:left;font-size:1rem;color:inherit}
.bs-avatar{flex:none;width:48px;height:48px;border-radius:50%;overflow:hidden;display:grid;place-items:center;font-weight:700;font-size:1rem;background:color-mix(in srgb,var(--accent) 15%,transparent);color:var(--accent)}
.bs-avatar img{width:100%;height:100%;object-fit:cover;display:block}
.bs-review-who{display:flex;flex-direction:column;line-height:1.3}
.bs-review-who small{color:var(--muted);font-size:.86rem}
.bs-reviews.cols-1{max-width:var(--narrow);margin-inline:auto}
.bs-reviews.cols-1 .bs-review{align-items:center;text-align:center}
.bs-reviews.cols-1 .bs-review blockquote{font-size:clamp(1.15rem,2.2vw,1.4rem)}
.bs-reviews-avg{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:.6rem;margin:0 0 1.6rem;font-weight:650}
.bs-reviews-avg small{color:var(--muted);font-weight:400}
.bg-accent .bs-reviews.style-cards .bs-review{background:rgba(255,255,255,.1);border-color:rgba(255,255,255,.3)}
.bg-accent .bs-avatar{background:rgba(255,255,255,.2);color:inherit}
.bg-accent .bs-reviews .bs-review blockquote::before{color:inherit;opacity:.35}
.bg-accent .bs-star.on,.bg-accent .bs-star.half{color:inherit}
.bg-accent .bs-star.off{color:inherit;opacity:.25}
@media (max-width:980px){.bs-reviews.cols-3{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:640px){.bs-reviews[class*="cols-"]{grid-template-columns:minmax(0,1fr)}}
</style>';
        }
        $cols = bd_choice($d, 'cols', ['1', '2', '3'], '3');
        $style = bd_choice($d, 'style', ['cards', 'plain'], 'cards');

        if (bd_bool($d, 'average', false)) {
            $ratings = array_filter(array_map(fn ($it) => (int) ($it['rating'] ?? 0), $items));
            if ($ratings) {
                $avg = array_sum($ratings) / count($ratings);
                $n = count($ratings);
                $h .= '<p class="bs-reviews-avg">' . bs_stimmen_stars($avg) . '<span>' . e(str_replace('.', ',', (string) round($avg, 1))) . ' von 5</span>'
                    . '<small>(' . $n . ' ' . ($n === 1 ? 'Bewertung' : 'Bewertungen') . ')</small></p>';
            }
        }

        $h .= '<div class="bs-reviews cols-' . $cols . ' style-' . $style . '">';
        foreach ($items as $it) {
            $name = trim((string) ($it['name'] ?? ''));
            $role = trim((string) ($it['role'] ?? ''));
            $rating = max(0, min(5, (int) ($it['rating'] ?? 0)));
            $h .= '<figure class="bs-review">';
            if ($rating > 0) {
                $h .= bs_stimmen_stars($rating);
            }
            $h .= '<blockquote><p>' . nl2br(e(trim((string) $it['text']))) . '</p></blockquote>';
            if ($name !== '' || $role !== '') {
                $img = img_value($it['image'] ?? null);
                if ($img['src'] !== '') {
                    $avatar = img_tag($img, '', '', true, '48px');
                } else {
                    $initials = '';
                    foreach (array_slice(preg_split('/\s+/u', $name !== '' ? $name : $role) ?: [], 0, 2) as $word) {
                        if (preg_match('/^\w/u', $word, $m)) {
                            $initials .= function_exists('mb_strtoupper') ? mb_strtoupper($m[0], 'UTF-8') : strtoupper($m[0]);
                        }
                    }
                    $avatar = e($initials);
                }
                $h .= '<figcaption><span class="bs-avatar" aria-hidden="true">' . $avatar . '</span><span class="bs-review-who">'
                    . ($name !== '' ? '<strong>' . e($name) . '</strong>' : '')
                    . ($role !== '' ? '<small>' . e($role) . '</small>' : '') . '</span></figcaption>';
            }
            $h .= '</figure>';
        }
        return $h . '</div>';
    },
]);
