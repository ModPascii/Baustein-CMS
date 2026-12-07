<?php
/**
 * Baustein CMS – Seiten-Cache
 *
 * Fertige Seiten werden für Besucher als Datei zwischengespeichert und beim nächsten Aufruf
 * direkt ausgeliefert. Das macht die Website deutlich schneller.
 * Der Cache wird automatisch geleert, sobald im Verwaltungsbereich etwas gespeichert wird
 * und wenn ein geplanter Beitrag erscheint.
 */
defined('CMS') or exit;

function page_cache_dir(): string
{
    return CMS_ROOT . '/data/cache';
}

function page_cache_enabled(): bool
{
    return setting('page_cache', '1') === '1' && !(defined('DEBUG') && DEBUG);
}

/** Darf diese Anfrage aus dem Cache bedient bzw. gespeichert werden? */
function page_cache_applicable(): bool
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!page_cache_enabled() || ($method !== 'GET' && $method !== 'HEAD')) {
        return false;
    }
    // Mit Parametern (Suche, Seitenzahl, Vorschau …) oder angemeldet: nie aus dem Cache
    if (($_SERVER['QUERY_STRING'] ?? '') !== '' || !empty($_COOKIE[session_cookie_name()])) {
        return false;
    }
    return true;
}

function page_cache_file(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    return page_cache_dir() . '/' . md5((is_https() ? 'https' : 'http') . '://' . $host . $path) . '.html';
}

/** Gespeicherte Seite ausliefern, falls vorhanden. Gibt true zurück, wenn ausgeliefert wurde. */
function page_cache_serve(): bool
{
    if (!page_cache_applicable()) {
        return false;
    }
    $expires = page_cache_dir() . '/_expires';
    if (is_file($expires) && time() >= (int) file_get_contents($expires)) {
        page_cache_clear();
        return false;
    }
    $file = page_cache_file();
    $ttl = max(1, (int) setting('cache_ttl', '12')) * 3600;
    if (!is_file($file) || filemtime($file) < time() - $ttl) {
        return false;
    }
    $raw = (string) @file_get_contents($file);
    $pos = strpos($raw, "\n");
    if ($pos === false) {
        return false;
    }
    $meta = json_decode(substr($raw, 0, $pos), true) ?: [];
    $type = (string) ($meta['type'] ?? 'text/html; charset=utf-8');
    header('Content-Type: ' . $type);
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Cache: HIT');
    if (strpos($type, 'text/html') === 0 && isset($meta['route'])) {
        stats_track((string) $meta['route']);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        echo substr($raw, $pos + 1);
    }
    return true;
}

/** Ausgabe mitschneiden, damit sie danach gespeichert werden kann */
function page_cache_start(string $route): void
{
    if (!page_cache_applicable()) {
        return;
    }
    $GLOBALS['BS_CACHE_ROUTE'] = $route;
    ob_start();
    register_shutdown_function('page_cache_store');
}

function page_cache_store(): void
{
    if (!isset($GLOBALS['BS_CACHE_ROUTE'])) {
        return;
    }
    $html = (string) ob_get_contents();
    ob_end_flush();
    if ($html === '' || http_response_code() !== 200 || !empty($GLOBALS['BS_NO_CACHE'])) {
        return;
    }
    $type = 'text/html; charset=utf-8';
    foreach (headers_list() as $hd) {
        $l = strtolower($hd);
        if (strpos($l, 'set-cookie:') === 0 || strpos($l, 'location:') === 0) {
            return;
        }
        if (strpos($l, 'content-type:') === 0) {
            $type = trim(substr($hd, 13));
        }
    }
    $dir = page_cache_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return;
    }
    $file = page_cache_file();
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $meta = json_encode(['type' => $type, 'route' => (string) $GLOBALS['BS_CACHE_ROUTE'], 'time' => time()]);
    if (@file_put_contents($tmp, $meta . "\n" . $html, LOCK_EX) !== false) {
        @rename($tmp, $file);
    }
}

/** Den gesamten Cache leeren */
function page_cache_clear(): void
{
    $dir = page_cache_dir();
    if (is_dir($dir)) {
        foreach (glob($dir . '/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }
    // Zeitpunkt merken, an dem der nächste geplante Beitrag erscheint
    try {
        $next = q_val("SELECT MIN(published_at) FROM {posts} WHERE status = 'published' AND published_at > ?", [now()]);
        if ($next) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($dir . '/_expires', (string) strtotime((string) $next));
        }
    } catch (Throwable $e) {
        // egal
    }
    do_action('cache_cleared');
}

function page_cache_count(): int
{
    return count(glob(page_cache_dir() . '/*.html') ?: []);
}
