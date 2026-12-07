<?php
/**
 * Plugin Name: Karte
 * Description: Fügt den Block „Karte“ hinzu: zeigt einen Ort auf einer OpenStreetMap-Karte – datenschutzfreundlich erst nach einem Klick – mit Link „Route planen“. Ohne API-Schlüssel und ohne Anmeldung.
 * Version: 1.0
 * Author: Baustein CMS
 */
defined('CMS') or exit;

/**
 * Koordinaten aus einem Link (Google Maps, OpenStreetMap) oder aus „48.137, 11.575“ lesen.
 */
function bs_karte_coords_from_text(string $s): ?array
{
    $s = trim($s);
    $patterns = [
        '/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/',                   // Google: genauer Ort
        '/[?&](?:q|query|ll|destination|center)=(-?\d{1,2}\.\d+)(?:,|%2C)\s*(-?\d{1,3}\.\d+)/i',
        '/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/',                       // Google: Kartenmitte
        '/mlat=(-?\d{1,2}\.\d+).*?mlon=(-?\d{1,3}\.\d+)/',            // OpenStreetMap: Markierung
        '/#map=\d{1,2}\/(-?\d{1,2}\.\d+)\/(-?\d{1,3}\.\d+)/',         // OpenStreetMap: Kartenmitte
        '/^(-?\d{1,2}\.\d+)\s*[,;]\s*(-?\d{1,3}\.\d+)$/',             // reine Koordinaten
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $s, $m)) {
            $lat = (float) $m[1];
            $lon = (float) $m[2];
            if (abs($lat) <= 90 && abs($lon) <= 180) {
                return [$lat, $lon];
            }
        }
    }
    return null;
}

/**
 * Adresse über OpenStreetMap (Nominatim) suchen. Das passiert nur einmal pro Adresse auf dem Server –
 * das Ergebnis wird gespeichert. Besucherdaten werden dabei nicht übertragen.
 */
function bs_karte_geocode(string $address): ?array
{
    $key = 'karte_geo_' . md5(bs_karte_lower($address));
    $cached = json_decode((string) setting($key, ''), true);
    if (is_array($cached)) {
        if (isset($cached['lat'], $cached['lon'])) {
            return [(float) $cached['lat'], (float) $cached['lon']];
        }
        // Nicht gefunden: frühestens nach einem Tag erneut versuchen
        if (time() - (int) ($cached['fail'] ?? 0) < 86400) {
            return null;
        }
    }
    $result = null;
    try {
        $body = bs_karte_fetch('https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&accept-language=de&q=' . rawurlencode($address));
        $data = json_decode((string) $body, true);
        if (is_array($data) && isset($data[0]['lat'], $data[0]['lon'])) {
            $result = [(float) $data[0]['lat'], (float) $data[0]['lon']];
        }
    } catch (Throwable $e) {
        $result = null;
    }
    set_setting($key, json_encode($result ? ['lat' => $result[0], 'lon' => $result[1]] : ['fail' => time()]));
    return $result;
}

/** Antwort einer HTTPS-Adresse laden (max. 6 Sekunden). */
function bs_karte_fetch(string $url): ?string
{
    $ua = 'BausteinCMS/' . (defined('CMS_VERSION') ? CMS_VERSION : '1') . ' (Karte-Plugin)';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT => $ua, CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return is_string($body) && $code === 200 ? $body : null;
    }
    if (!ini_get('allow_url_fopen')) {
        return null;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 6, 'header' => "User-Agent: $ua\r\nAccept: application/json\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    return is_string($body) ? $body : null;
}

function bs_karte_lower(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

register_block('karte', [
    'label' => 'Karte',
    'icon' => '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.4"/></svg>',
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Standort auf einer OpenStreetMap-Karte',
    'fields' => [
        ['name' => 'place', 'type' => 'text', 'label' => 'Adresse oder Link aus Google Maps / OpenStreetMap', 'summary' => true,
            'placeholder' => 'z. B. Marienplatz 1, 80331 München',
            'help' => 'Die Adresse wird einmalig über OpenStreetMap gesucht. Liegt der Punkt falsch, kopiere einfach die Adresse aus der Adresszeile von Google Maps oder OpenStreetMap hier hinein.'],
        ['name' => 'name', 'type' => 'text', 'label' => 'Name des Ortes (optional)', 'half' => true, 'placeholder' => 'z. B. Bäckerei Muster'],
        ['name' => 'zoom', 'type' => 'range', 'label' => 'Zoom', 'default' => 16, 'min' => 5, 'max' => 19, 'step' => 1, 'half' => true],
        ['name' => 'height', 'type' => 'select', 'label' => 'Höhe', 'default' => 'm', 'half' => true,
            'options' => ['s' => 'Klein', 'm' => 'Mittel', 'l' => 'Groß']],
        ['name' => 'route', 'type' => 'select', 'label' => 'Link „Route planen“', 'default' => 'google', 'half' => true,
            'options' => ['google' => 'mit Google Maps', 'osm' => 'mit OpenStreetMap', 'none' => 'nicht anzeigen']],
        ['name' => 'consent', 'type' => 'checkbox', 'label' => 'Karte erst nach Klick laden (Datenschutz, empfohlen)', 'default' => true],
    ],
    'render' => function (array $d) {
        static $assets = false;
        $place = trim((string) bd($d, 'place'));
        if ($place === '') {
            return '';
        }
        $coords = bs_karte_coords_from_text($place);
        $isLink = (bool) preg_match('~^https?://~i', $place);
        if (!$coords && !$isLink) {
            $coords = bs_karte_geocode($place);
        }
        if (!$coords) {
            // Nur Redakteure sehen den Hinweis – Besucher sehen nichts
            return user_can('edit_content')
                ? '<p style="padding:1rem 1.2rem;border:1px dashed var(--border);border-radius:var(--radius);color:var(--muted)">Karte: Der Ort „' . e($place) . '“ wurde nicht gefunden. Tipp: Adresse genauer angeben oder den Link aus der Adresszeile von Google Maps bzw. OpenStreetMap einfügen.</p>'
                : '';
        }
        [$lat, $lon] = $coords;
        $zoom = max(5, min(19, (int) bd($d, 'zoom', 16)));
        $height = bd_choice($d, 'height', ['s', 'm', 'l'], 'm');
        $px = ['s' => 300, 'm' => 420, 'l' => 560][$height];
        // Kartenausschnitt so berechnen, dass der Zoom ungefähr passt
        $dLon = 360 / pow(2, $zoom) * (1100 / 256) / 2;
        $dLat = $dLon * cos(deg2rad($lat)) * ($px / 1100);
        $f = fn ($v) => sprintf('%.6F', $v);
        $embed = 'https://www.openstreetmap.org/export/embed.html?bbox=' . rawurlencode($f($lon - $dLon) . ',' . $f($lat - $dLat) . ',' . $f($lon + $dLon) . ',' . $f($lat + $dLat))
            . '&layer=mapnik&marker=' . rawurlencode($f($lat) . ',' . $f($lon));
        $big = 'https://www.openstreetmap.org/?mlat=' . $f($lat) . '&mlon=' . $f($lon) . '#map=' . $zoom . '/' . $f($lat) . '/' . $f($lon);
        $route = bd_choice($d, 'route', ['google', 'osm', 'none'], 'google');
        $routeUrl = $route === 'google'
            ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($f($lat) . ',' . $f($lon))
            : ($route === 'osm' ? 'https://www.openstreetmap.org/directions?route=' . rawurlencode(';' . $f($lat) . ',' . $f($lon)) : '');
        $name = trim((string) bd($d, 'name'));
        $title = 'Karte: ' . ($name !== '' ? $name : ($isLink ? 'Standort' : $place));

        $h = '';
        if (!$assets) {
            $assets = true;
            $h .= '<style>
.bs-map{margin:0}
.bs-map-frame{position:relative;border-radius:var(--radius);overflow:hidden;border:1px solid var(--border);background:#e9eef2}
.bs-map-frame iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.bs-map.h-s .bs-map-frame{height:300px}.bs-map.h-m .bs-map-frame{height:420px}.bs-map.h-l .bs-map-frame{height:560px}
.bs-map-consent{position:absolute;inset:0;width:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.45rem;padding:1.5rem;border:0;cursor:pointer;font:inherit;text-align:center;color:#1f2937;
background:radial-gradient(circle at 50% 45%,rgba(255,255,255,.85),rgba(255,255,255,.35) 45%,transparent 70%),
linear-gradient(28deg,transparent 46%,#fff 46.5%,#fff 49%,transparent 49.5%),
linear-gradient(-62deg,transparent 30%,#fff 30.5%,#fff 32%,transparent 32.5%),
linear-gradient(90deg,transparent 64%,#f6e7b8 64.3%,#f6e7b8 66.5%,transparent 66.8%),
linear-gradient(0deg,transparent 38%,#fff 38.3%,#fff 40%,transparent 40.3%),
repeating-linear-gradient(0deg,transparent 0 46px,rgba(255,255,255,.55) 46px 48px),
repeating-linear-gradient(90deg,transparent 0 58px,rgba(255,255,255,.55) 58px 60px),
radial-gradient(circle at 18% 78%,#cfe3c4 0 9%,transparent 9.5%),radial-gradient(circle at 82% 22%,#cfe3c4 0 7%,transparent 7.5%),
radial-gradient(ellipse at 88% 88%,#b9d7ea 0 14%,transparent 14.5%),#e9eef2}
.bs-map-pin{display:grid;place-items:center;width:58px;height:58px;border-radius:50%;background:var(--accent);color:var(--accent-contrast);box-shadow:0 10px 24px -8px rgba(0,0,0,.45);transition:transform .2s;margin-bottom:.25rem}
.bs-map-consent:hover .bs-map-pin{transform:translateY(-3px) scale(1.05)}
.bs-map-consent strong{font-size:1.05rem}
.bs-map-consent small{max-width:42ch;opacity:.8;font-size:.82rem}
.bs-map-info{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.5rem 1.2rem;margin-top:.75rem;text-align:left;font-size:.95rem;color:inherit}
.bs-map-info .addr{color:var(--muted)}
.bs-map-info .addr strong{color:var(--text);margin-right:.4em}
.bs-map-links{display:flex;flex-wrap:wrap;gap:.4rem 1.1rem}
.bs-map-links a{color:var(--accent);font-weight:650;text-decoration:none}
.bs-map-links a:hover{text-decoration:underline;text-underline-offset:3px}
.bg-accent .bs-map-links a,.bg-dark .bs-map-info .addr strong,.bg-accent .bs-map-info .addr strong{color:inherit}
@media (max-width:640px){.bs-map.h-l .bs-map-frame{height:420px}}
</style>';
            $h .= '<script>document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".bs-map-consent");if(!b)return;var f=b.closest(".bs-map-frame"),i=document.createElement("iframe");i.src=f.getAttribute("data-src");i.title=f.getAttribute("data-title")||"Karte";i.loading="lazy";i.referrerPolicy="strict-origin-when-cross-origin";f.innerHTML="";f.appendChild(i);i.focus()});</script>';
        }
        $pin = '<svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor" aria-hidden="true"><path d="M12 2.5a7 7 0 0 0-7 7c0 5.3 7 12 7 12s7-6.7 7-12a7 7 0 0 0-7-7zm0 9.6a2.6 2.6 0 1 1 0-5.2 2.6 2.6 0 0 1 0 5.2z"/></svg>';
        $h .= '<figure class="bs-map h-' . $height . '">';
        if (bd_bool($d, 'consent', true)) {
            $h .= '<div class="bs-map-frame" data-src="' . e($embed) . '" data-title="' . e($title) . '">'
                . '<button type="button" class="bs-map-consent"><span class="bs-map-pin">' . $pin . '</span>'
                . '<strong>Karte anzeigen</strong><small>Beim Anzeigen werden Daten an OpenStreetMap übertragen.</small></button></div>';
        } else {
            $h .= '<div class="bs-map-frame"><iframe src="' . e($embed) . '" title="' . e($title) . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
        }
        $addr = $isLink ? '' : $place;
        $h .= '<figcaption class="bs-map-info"><span class="addr">' . ($name !== '' ? '<strong>' . e($name) . '</strong>' : '') . e($addr) . '</span>'
            . '<span class="bs-map-links">';
        if ($routeUrl !== '') {
            $h .= '<a href="' . e($routeUrl) . '" target="_blank" rel="noopener noreferrer">Route planen →</a>';
        }
        $h .= '<a href="' . e($big) . '" target="_blank" rel="noopener noreferrer">Größere Karte</a></span></figcaption>';
        return $h . '</figure>';
    },
]);
