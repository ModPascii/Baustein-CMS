<?php
/**
 * Baustein CMS – Besucherstatistik ohne Cookies
 *
 * Gezählt werden Seitenaufrufe, Herkunftsseiten und Besucher pro Tag.
 * Datenschutz:
 *  - keine Cookies, keine Daten an fremde Server
 *  - IP-Adressen werden nicht gespeichert. Für die Besucherzahl wird aus IP-Adresse und Browser
 *    ein Prüfwert mit einem täglich wechselnden Zufallsschlüssel gebildet. Am nächsten Tag
 *    wird nur noch die Anzahl behalten, die Prüfwerte werden gelöscht.
 *  - Angemeldete Benutzer und Suchmaschinen-Bots werden nicht mitgezählt.
 */
defined('CMS') or exit;

function stats_enabled(): bool
{
    return setting('stats_enabled', '1') === '1';
}

function stats_is_bot(): bool
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || strlen($ua) < 20) {
        return true;
    }
    return (bool) preg_match('/bot|crawl|spider|slurp|scan|fetch|preview|monitor|curl|wget|python|java\/|go-http|httpclient|headless|lighthouse|pingdom|uptime|facebookexternalhit|whatsapp|telegram|discord|semrush|ahrefs|bingpreview|mediapartners/i', $ua);
}

/** Zähler um 1 erhöhen (funktioniert mit SQLite und MySQL) */
function stats_inc(string $day, string $kind, string $item): void
{
    $item = mb_safe_substr($item, 191);
    $st = q('UPDATE {stats} SET hits = hits + 1 WHERE day = ? AND kind = ? AND item = ?', [$day, $kind, $item]);
    if ($st->rowCount() > 0) {
        return;
    }
    try {
        q('INSERT INTO {stats} (day, kind, item, hits) VALUES (?, ?, ?, 1)', [$day, $kind, $item]);
    } catch (Throwable $e) {
        q('UPDATE {stats} SET hits = hits + 1 WHERE day = ? AND kind = ? AND item = ?', [$day, $kind, $item]);
    }
}

/** Täglich wechselnder Schlüssel; beim Tageswechsel werden die Prüfwerte des Vortags zusammengefasst */
function stats_daily_salt(string $today): string
{
    if (setting('stats_salt_day', '') === $today && setting('stats_salt', '') !== '') {
        return (string) setting('stats_salt');
    }
    $salt = bin2hex(random_bytes(16));
    set_setting('stats_salt', $salt);
    set_setting('stats_salt_day', $today);
    stats_compact($today);
    return $salt;
}

/** Besucher-Prüfwerte vergangener Tage durch die reine Anzahl ersetzen und alte Daten löschen */
function stats_compact(string $today): void
{
    foreach (q_all("SELECT day, COUNT(*) AS n FROM {stats} WHERE kind = 'v' AND day < ? GROUP BY day", [$today]) as $r) {
        q("DELETE FROM {stats} WHERE day = ? AND kind = 'vc'", [$r['day']]);
        q("INSERT INTO {stats} (day, kind, item, hits) VALUES (?, 'vc', '', ?)", [$r['day'], (int) $r['n']]);
        q("DELETE FROM {stats} WHERE day = ? AND kind = 'v'", [$r['day']]);
    }
    q('DELETE FROM {stats} WHERE day < ?', [date('Y-m-d', strtotime('-400 days'))]);
}

/** Seitenaufruf zählen */
function stats_track(string $route): void
{
    if (!stats_enabled() || stats_is_bot() || !empty($GLOBALS['BS_PREVIEW'])) {
        return;
    }
    if (!empty($_COOKIE[session_cookie_name()]) && is_logged_in()) {
        return;
    }
    $purpose = strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? ($_SERVER['HTTP_PURPOSE'] ?? ($_SERVER['HTTP_X_MOZ'] ?? ''))));
    if (strpos($purpose, 'prefetch') !== false) {
        return;
    }
    try {
        $day = date('Y-m-d');
        $salt = stats_daily_salt($day);
        stats_inc($day, 'page', '/' . ltrim($route, '/'));

        $hash = substr(hash_hmac('sha256', client_ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? ''), $salt), 0, 16);
        try {
            q("INSERT INTO {stats} (day, kind, item, hits) VALUES (?, 'v', ?, 1)", [$day, $hash]);
        } catch (Throwable $e) {
            // Besucher heute schon gezählt
        }

        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $refHost = strtolower((string) parse_url($ref, PHP_URL_HOST));
        $ownHost = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($refHost !== '' && $refHost !== $ownHost) {
            stats_inc($day, 'ref', preg_replace('/^www\./', '', $refHost));
        }
    } catch (Throwable $e) {
        // Statistik darf die Website nie stören
    }
}

/** Auswertung für den Verwaltungsbereich */
function stats_summary(int $days): array
{
    $days = max(1, min(366, $days));
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $today = date('Y-m-d');
    $daily = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $daily[date('Y-m-d', strtotime('-' . $i . ' days'))] = ['views' => 0, 'visitors' => 0];
    }
    foreach (q_all("SELECT day, SUM(hits) AS n FROM {stats} WHERE kind = 'page' AND day >= ? GROUP BY day", [$from]) as $r) {
        if (isset($daily[$r['day']])) {
            $daily[$r['day']]['views'] = (int) $r['n'];
        }
    }
    foreach (q_all("SELECT day, SUM(hits) AS n FROM {stats} WHERE kind = 'vc' AND day >= ? GROUP BY day", [$from]) as $r) {
        if (isset($daily[$r['day']])) {
            $daily[$r['day']]['visitors'] = (int) $r['n'];
        }
    }
    foreach (q_all("SELECT day, COUNT(*) AS n FROM {stats} WHERE kind = 'v' AND day >= ? GROUP BY day", [$from]) as $r) {
        if (isset($daily[$r['day']])) {
            $daily[$r['day']]['visitors'] = (int) $r['n'];
        }
    }
    $pages = q_all("SELECT item, SUM(hits) AS n FROM {stats} WHERE kind = 'page' AND day >= ? GROUP BY item ORDER BY n DESC LIMIT 15", [$from]);
    $refs = q_all("SELECT item, SUM(hits) AS n FROM {stats} WHERE kind = 'ref' AND day >= ? GROUP BY item ORDER BY n DESC LIMIT 10", [$from]);
    return [
        'daily' => $daily,
        'views' => array_sum(array_column($daily, 'views')),
        'visitors' => array_sum(array_column($daily, 'visitors')),
        'today' => $daily[$today] ?? ['views' => 0, 'visitors' => 0],
        'pages' => $pages,
        'refs' => $refs,
    ];
}
