<?php
/**
 * Baustein CMS – allgemeine Hilfsfunktionen
 */
defined('CMS') or exit;

require_once __DIR__ . '/credit.php';

/** HTML-sicher ausgeben */
function e($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Bildzeichen von Baustein CMS: ein „B“ aus drei Bausteinen.
 * Zeichnet nur die Steine in currentColor, die farbige Fläche kommt vom umgebenden Element.
 */
function cms_brand_mark(): string
{
    return '<svg viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 7h4.6v18H8zM14.2 7H18a3.6 3.6 0 0 1 3.6 3.6v1a3.6 3.6 0 0 1-3.6 3.6h-3.8zM14.2 16.8h5.2a4 4 0 0 1 4 4v.2a4 4 0 0 1-4 4h-5.2z"/></svg>';
}

/** Browser-Symbol (Favicon) von Baustein CMS als <link>, für Verwaltung und Anmeldung */
function cms_brand_favicon(): string
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#2453d6"/><path fill="#fff" d="M8 7h4.6v18H8zM14.2 7H18a3.6 3.6 0 0 1 3.6 3.6v1a3.6 3.6 0 0 1-3.6 3.6h-3.8zM14.2 16.8h5.2a4 4 0 0 1 4 4v.2a4 4 0 0 1-4 4h-5.2z"/></svg>';
    return '<link rel="icon" href="data:image/svg+xml;base64,' . base64_encode($svg) . '">';
}

/** Ist die aktuelle Verbindung HTTPS? */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

/**
 * Pfad, unter dem das CMS installiert ist (z. B. "" oder "/meine-seite").
 * Wird automatisch ermittelt, damit die Seite auch nach einem Umzug funktioniert.
 */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $file = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '';
    $root = realpath(CMS_ROOT) ?: CMS_ROOT;
    $depth = 0;
    if ($file !== '' && strpos($file, $root) === 0) {
        $rel = trim(str_replace('\\', '/', substr($file, strlen($root))), '/');
        $depth = substr_count($rel, '/');
    }
    $dir = str_replace('\\', '/', dirname($script));
    for ($i = 0; $i < $depth; $i++) {
        $dir = str_replace('\\', '/', dirname($dir));
    }
    $dir = rtrim($dir, '/');
    if ($dir === '.') {
        $dir = '';
    }
    return $base = $dir;
}

/** Absolute URL inkl. Domain (für Sitemap, Feed, Social-Media-Vorschau) */
function absolute_url(string $path = ''): string
{
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if ($path !== '' && $path[0] !== '/') {
        $path = '/' . $path;
    }
    return (is_https() ? 'https' : 'http') . '://' . $host . $path;
}

/** URL zu einer Frontend-Route, z. B. url('kontakt') oder url('blog', ['seite' => 2]) */
function url(string $route = '', array $query = []): string
{
    $route = trim($route, '/');
    $base = base_path();
    if ($route === '') {
        $u = $base . '/';
    } elseif (setting('pretty_urls', '1') === '1') {
        $u = $base . '/' . implode('/', array_map('rawurlencode', explode('/', $route)));
    } else {
        $query = ['r' => $route] + $query;
        $u = $base . '/index.php';
    }
    if ($query) {
        $u .= '?' . http_build_query($query);
    }
    return $u;
}

/** URL im Verwaltungsbereich */
function admin_url(string $page = '', array $query = []): string
{
    if ($page !== '') {
        $query = ['p' => $page] + $query;
    }
    return base_path() . '/admin/' . ($query ? '?' . http_build_query($query) : '');
}

/** URL zu einer hochgeladenen Datei oder einem externen Bild */
function media_url(?string $rel): string
{
    $rel = trim((string) $rel);
    if ($rel === '') {
        return '';
    }
    if (preg_match('~^(https?:)?//~i', $rel)) {
        return $rel;
    }
    $rel = ltrim($rel, '/');
    // Nach dem Bearbeiten eines Bildes: neue Adresse, damit Browser nicht das alte Bild zeigen
    $v = function_exists('media_version') ? media_version($rel) : '';
    return base_path() . '/' . $rel . ($v !== '' ? '?v=' . $v : '');
}

/**
 * Link aus dem Editor in eine echte URL umwandeln.
 * "/kontakt" wird zur internen Seite, externe Links bleiben, gefährliche Schemata werden entfernt.
 */
function resolve_link(?string $href): string
{
    $href = trim((string) $href);
    if ($href === '') {
        return '';
    }
    if ($href[0] === '#') {
        return $href;
    }
    if ($href[0] === '/' && (strlen($href) < 2 || $href[1] !== '/')) {
        $parts = parse_url($href);
        $path = trim((string) ($parts['path'] ?? ''), '/');
        $frag = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        if (preg_match('~^(uploads|themes|assets)/~', $path)) {
            return base_path() . '/' . $path . (!empty($parts['query']) ? '?' . $parts['query'] : '') . $frag;
        }
        return url($path, $query) . $frag;
    }
    if (preg_match('~^([a-z][a-z0-9+.\-]*):~i', $href, $m)) {
        $scheme = strtolower($m[1]);
        if (!in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
            return '#';
        }
    }
    return $href;
}

/** Externer Link? (für target="_blank" o. Ä.) */
function is_external_link(string $href): bool
{
    return (bool) preg_match('~^(https?:)?//~i', $href);
}

/* ---------------------------------------------------------------------------
 * Einstellungen
 * ------------------------------------------------------------------------- */

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        try {
            foreach (q_all('SELECT name, val FROM {settings}') as $row) {
                $cache[$row['name']] = $row['val'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return $cache;
}

function setting(string $name, $default = '')
{
    if (empty($GLOBALS['DB_CFG'])) {
        return $default;
    }
    $all = settings_all();
    return array_key_exists($name, $all) ? $all[$name] : $default;
}

function set_setting(string $name, $value): void
{
    q('DELETE FROM {settings} WHERE name = ?', [$name]);
    q('INSERT INTO {settings} (name, val) VALUES (?, ?)', [$name, (string) $value]);
    settings_all(true);
}

/* ---------------------------------------------------------------------------
 * Session, Sicherheit
 * ------------------------------------------------------------------------- */

function session_cookie_name(): string
{
    return 'bs_' . substr(md5(CMS_ROOT), 0, 8);
}

/**
 * Session starten. Mit $force = false nur, wenn bereits ein Session-Cookie existiert –
 * so bekommen normale Besucher keine Cookies (gut für den Datenschutz).
 */
function start_session(bool $force = true): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $name = session_cookie_name();
    if (!$force && empty($_COOKIE[$name])) {
        return;
    }
    session_name($name);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path() . '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && $t !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

function csrf_check(): void
{
    if (!csrf_valid()) {
        http_response_code(400);
        exit('Ungültiges Sicherheits-Token. Bitte lade die Seite neu und versuche es noch einmal.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function json_response($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------------------------------------------------------------------------
 * Text
 * ------------------------------------------------------------------------- */

function slugify(string $s): string
{
    $map = [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ó' => 'o', 'ò' => 'o',
        'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ç' => 'c',
        'ñ' => 'n', '&' => '-und-',
    ];
    $s = strtr($s, $map);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false) {
            $s = $t;
        }
    }
    $s = strtolower($s);
    $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    // Länge begrenzen: MySQL erlaubt für Adressen höchstens 191 Zeichen, dazu Platz für Zusätze wie „-2“
    if (strlen($s) > 150) {
        $s = substr($s, 0, 150);
        $cut = strrpos($s, '-');
        if ($cut !== false && $cut > 100) {
            $s = substr($s, 0, $cut);
        }
        $s = rtrim($s, '-');
    }
    return $s;
}

function str_limit(string $s, int $len): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    if (function_exists('mb_strlen')) {
        if (mb_strlen($s) <= $len) {
            return $s;
        }
        $cut = mb_substr($s, 0, $len);
    } else {
        if (strlen($s) <= $len) {
            return $s;
        }
        $cut = substr($s, 0, $len);
    }
    $sp = strrpos($cut, ' ');
    if ($sp !== false && $sp > $len * 0.6) {
        $cut = substr($cut, 0, $sp);
    }
    return rtrim($cut, " ,.;:-") . ' …';
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function format_date(?string $dt, bool $withTime = false): string
{
    if (!$dt) {
        return '';
    }
    $ts = strtotime($dt);
    if (!$ts) {
        return '';
    }
    $months = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $out = date('j', $ts) . '. ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    if ($withTime) {
        $out .= ', ' . date('H:i', $ts) . ' Uhr';
    }
    return $out;
}

function human_filesize(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    }
    return $bytes . ' B';
}

/**
 * HTML aus dem Rich-Text-Editor bereinigen: nur harmlose Tags und Attribute bleiben erhalten.
 */
function sanitize_html(?string $html): string
{
    $html = trim((string) $html);
    if ($html === '') {
        return '';
    }
    if (!class_exists('DOMDocument')) {
        return nl2br(e(strip_tags($html)));
    }
    $allowed = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'a' => ['href', 'target', 'title'], 'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [],
        'h2' => [], 'h3' => [], 'h4' => [], 'sub' => [], 'sup' => [], 'code' => [], 'mark' => [], 'small' => [],
        'div' => [], 'span' => [],
    ];
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="bs-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $xp = new DOMXPath($doc);
    $root = $xp->query('//div[@id="bs-root"]')->item(0);
    if (!$root) {
        return nl2br(e(strip_tags($html)));
    }
    _sanitize_node($root, $allowed);
    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return $out;
}

function _sanitize_node(DOMNode $node, array $allowed): void
{
    static $drop = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'select', 'button',
        'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base', 'frame', 'frameset', 'applet', 'video', 'audio', 'img'];
    $children = [];
    foreach ($node->childNodes as $c) {
        $children[] = $c;
    }
    foreach ($children as $child) {
        if ($child instanceof DOMText) {
            continue;
        }
        if (!($child instanceof DOMElement)) {
            $node->removeChild($child);
            continue;
        }
        $tag = strtolower($child->nodeName);
        if (in_array($tag, $drop, true)) {
            $node->removeChild($child);
            continue;
        }
        _sanitize_node($child, $allowed);
        if (!isset($allowed[$tag])) {
            while ($child->firstChild) {
                $node->insertBefore($child->firstChild, $child);
            }
            $node->removeChild($child);
            continue;
        }
        $names = [];
        foreach ($child->attributes as $a) {
            $names[] = $a->name;
        }
        foreach ($names as $an) {
            if (!in_array(strtolower($an), $allowed[$tag], true)) {
                $child->removeAttribute($an);
            }
        }
        if ($tag === 'a') {
            if ($child->hasAttribute('href')) {
                $child->setAttribute('href', resolve_link($child->getAttribute('href')));
            }
            if ($child->hasAttribute('target')) {
                if ($child->getAttribute('target') === '_blank') {
                    $child->setAttribute('rel', 'noopener noreferrer');
                } else {
                    $child->removeAttribute('target');
                }
            }
        }
    }
}

/** Kontrastfarbe (schwarz/weiß) für eine Hintergrundfarbe */
function contrast_color(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
        return '#ffffff';
    }
    $r = hexdec(substr($hex, 0, 2)) / 255;
    $g = hexdec(substr($hex, 2, 2)) / 255;
    $b = hexdec(substr($hex, 4, 2)) / 255;
    $lin = function ($c) {
        return $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
    };
    $l = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    // Die Farbe mit dem höheren Kontrastverhältnis wählen (WCAG)
    return ($l + 0.05) / 0.05 > 1.05 / ($l + 0.05) ? '#111111' : '#ffffff';
}

function valid_color(?string $c, string $fallback): string
{
    $c = trim((string) $c);
    return preg_match('/^#[0-9a-f]{6}$/i', $c) ? $c : $fallback;
}
