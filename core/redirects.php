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
