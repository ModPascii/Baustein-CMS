<?php
/**
 * Baustein CMS – Weiterleitungen
 *
 * Ändert sich die Adresse einer veröffentlichten Seite, wird automatisch eine Weiterleitung
 * von der alten zur neuen Adresse angelegt. So funktionieren alte Links und Google-Treffer weiter.
 * Unter Einstellungen → Weiterleitungen lassen sich zusätzlich eigene Weiterleitungen eintragen.
 */
defined('CMS') or exit;

/** Adresse (Route ohne Schrägstriche) eines Eintrags auf der Website, null bei nicht öffentlichen Typen */
function public_route_of(array $p): ?string
{
    if ($p['type'] === 'page') {
        return (int) setting('home_page', '0') === (int) $p['id'] ? '' : page_path($p);
    }
    if ($p['type'] === 'post') {
        return 'blog/' . $p['slug'];
    }
    return null;
}

/** Pfad vereinheitlichen: ohne Domain, ohne Schrägstriche am Anfang und Ende */
function normalize_redirect_source(string $s): string
{
    $s = trim($s);
    if (preg_match('~^https?://[^/]+(.*)$~i', $s, $m)) {
        $s = $m[1];
    }
    $s = (string) parse_url($s, PHP_URL_PATH);
    $base = base_path();
    if ($base !== '' && strpos($s, $base . '/') === 0) {
        $s = substr($s, strlen($base));
    }
    $s = preg_replace('~^/?index\.php~', '', $s);
    return mb_safe_substr(trim(rawurldecode($s), '/'), 191);
}

/**
 * Weiterleitung anlegen. $target ist ein interner Pfad ("/neu") oder eine vollständige Adresse.
 */
function add_redirect(string $source, string $target, bool $auto = false, int $code = 301): bool
{
    $source = normalize_redirect_source($source);
    $target = trim($target);
    if ($source === '' && $auto) {
        return false;
    }
    if (!preg_match('~^(/|https?://)~i', $target)) {
        $target = '/' . ltrim($target, '/');
    }
    $targetRoute = preg_match('~^/~', $target) ? normalize_redirect_source($target) : null;
    if ($targetRoute !== null && $targetRoute === $source) {
        return false;
    }
    // Unter der Zieladresse gibt es jetzt Inhalt: alte Weiterleitung von dort entfernen (sonst Schleife)
    if ($targetRoute !== null) {
        q('DELETE FROM {redirects} WHERE source = ?', [$targetRoute]);
        // Ketten vermeiden: Weiterleitungen, die auf die alte Adresse zeigen, direkt aufs neue Ziel lenken
        q('UPDATE {redirects} SET target = ? WHERE target = ? OR target = ?', [$target, '/' . $source, $source]);
    }
    $code = in_array($code, [301, 302], true) ? $code : 301;
    // Die Adresse führt ab jetzt wieder irgendwohin: aus der Liste „Seite nicht gefunden“ nehmen
    q('DELETE FROM {not_found} WHERE path = ?', [$source]);
    if (q_val('SELECT id FROM {redirects} WHERE source = ?', [$source])) {
        q('UPDATE {redirects} SET target = ?, code = ?, auto = ? WHERE source = ?', [$target, $code, $auto ? 1 : 0, $source]);
    } else {
        db_insert('redirects', ['source' => $source, 'target' => $target, 'code' => $code, 'hits' => 0, 'auto' => $auto ? 1 : 0, 'created_at' => now()]);
    }
    return true;
}

/** Passende Weiterleitung für eine Adresse suchen. Gibt [Ziel-URL, Code] zurück oder null. */
function find_redirect(string $route): ?array
{
    try {
        $r = q_one('SELECT * FROM {redirects} WHERE source = ?', [normalize_redirect_source('/' . $route)]);
    } catch (Throwable $e) {
        return null;
    }
    if (!$r) {
        return null;
    }
    q('UPDATE {redirects} SET hits = hits + 1 WHERE id = ?', [$r['id']]);
    $target = (string) $r['target'];
    $url = preg_match('~^https?://~i', $target) ? $target : resolve_link($target);
    return [$url, (int) $r['code'] === 302 ? 302 : 301];
}

/* ---------------------------------------------------------------------------
 * Seite nicht gefunden (404)
 *
 * Adressen, die Besucher vergeblich aufrufen, werden gezählt, z. B. alte Links von anderen
 * Websites oder Tippfehler. Unter Einstellungen → Weiterleitungen lässt sich dafür mit einem
 * Klick eine Weiterleitung anlegen. Gespeichert werden nur die Adresse, die Anzahl, die Zeit und
 * woher der Link kam (bei fremden Websites nur der Name der Website), keine Daten über Besucher.
 * ------------------------------------------------------------------------- */

/** Höchstzahl gespeicherter Adressen. Darüber fliegen die am längsten nicht mehr aufgerufenen raus. */
const NOT_FOUND_MAX = 300;

/** Aufrufe, die nicht gezählt werden: Suche nach Sicherheitslücken, Dateien von anderen Systemen */
function not_found_ignored(string $path): bool
{
    return $path === '' || (bool) preg_match('~(^|/)(wp-|xmlrpc|\.well-known|\.git|\.env|cgi-bin|vendor/|phpmyadmin)|\.(php\d?|aspx?|jsp|cgi|env|sql|bak|old|ini|log|ya?ml|zip|gz|tar|rar|7z|map)$~i', $path);
}

/** Herkunft des Aufrufs: eigene Seite als Pfad („/kontakt“), fremde Website nur mit Namen („google.de“) */
function not_found_referrer(string $ref, string $ownHost): string
{
    $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
    if ($host === '') {
        return '';
    }
    $ownHost = strtolower(preg_replace('/:\d+$/', '', $ownHost));
    if ($host === $ownHost) {
        return mb_safe_substr('/' . normalize_redirect_source($ref), 191);
    }
    return mb_safe_substr(preg_replace('/^www\./', '', $host), 191);
}

/** Einen vergeblichen Aufruf zählen */
function log_not_found(string $route): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !empty($GLOBALS['BS_PREVIEW'])) {
        return;
    }
    $path = normalize_redirect_source('/' . $route);
    // Programme zählen nicht mit. Ausnahme: Suchmaschinen, denn ihre alten Treffer sollen weiterführen.
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (not_found_ignored($path) || (stats_is_bot() && !preg_match('/googlebot|bingbot|duckduckbot|applebot|yandexbot|ecosia/i', $ua))) {
        return;
    }
    $ref = not_found_referrer((string) ($_SERVER['HTTP_REFERER'] ?? ''), (string) ($_SERVER['HTTP_HOST'] ?? ''));
    try {
        $st = q('UPDATE {not_found} SET hits = hits + 1, last_seen = ?' . ($ref !== '' ? ', referrer = ?' : '') . ' WHERE path = ?',
            $ref !== '' ? [now(), $ref, $path] : [now(), $path]);
        if ($st->rowCount() === 0) {
            db_insert('not_found', ['path' => $path, 'hits' => 1, 'referrer' => $ref, 'first_seen' => now(), 'last_seen' => now()]);
            if (random_int(1, 20) === 1) {
                not_found_prune();
            }
        }
    } catch (Throwable $e) {
        // gleichzeitig angelegt oder Tabelle fehlt: nicht schlimm
    }
}

/** Liste klein halten: höchstens NOT_FOUND_MAX Adressen, nichts älter als 90 Tage */
function not_found_prune(): void
{
    q('DELETE FROM {not_found} WHERE last_seen < ?', [date('Y-m-d H:i:s', time() - 90 * 86400)]);
    $n = (int) q_val('SELECT COUNT(*) FROM {not_found}');
    if ($n > NOT_FOUND_MAX) {
        $cut = q_val('SELECT last_seen FROM {not_found} ORDER BY last_seen DESC LIMIT 1 OFFSET ' . NOT_FOUND_MAX);
        if ($cut) {
            q('DELETE FROM {not_found} WHERE last_seen <= ?', [$cut]);
        }
    }
}

/**
 * Vorschlag für das Ziel einer Weiterleitung: die öffentliche Adresse, deren Name am ähnlichsten ist.
 * $routes: Liste öffentlicher Adressen ohne Schrägstrich am Anfang (z. B. „ueber-uns“, „blog/hallo-welt“)
 */
function suggest_redirect_target(string $path, array $routes): string
{
    $last = strtolower((string) preg_replace('~\.[a-z0-9]{2,5}$~i', '', basename($path)));
    if ($last === '') {
        return '';
    }
    $best = '';
    $bestScore = 0.0;
    foreach ($routes as $r) {
        $slug = strtolower(basename((string) $r));
        if ($slug === '') {
            continue;
        }
        similar_text($last, $slug, $pct);
        if (strpos($slug, $last) !== false || strpos($last, $slug) !== false) {
            $pct = max($pct, 75.0);
        }
        if ($pct > $bestScore) {
            $bestScore = $pct;
            $best = '/' . $r;
        }
    }
    return $bestScore >= 60 ? $best : '';
}
