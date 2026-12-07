<?php
/**
 * Baustein CMS – Anmeldung, Benutzer und Rechte
 */
defined('CMS') or exit;

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_MINUTES = 15;
const SESSION_MAX_IDLE = 60 * 60 * 8; // 8 Stunden

function role_names(): array
{
    return [
        'admin' => 'Administrator',
        'editor' => 'Redakteur',
    ];
}

/** Rechte der Redakteure. Administratoren dürfen alles. */
function editor_caps(): array
{
    return apply_filters('editor_caps', ['edit_content', 'upload_media', 'manage_menus']);
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false && ($user === null || (int) $user['id'] === (int) ($_SESSION['uid'] ?? 0))) {
        return $user;
    }
    $user = null;
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['uid'])) {
        return null;
    }
    if (!empty($_SESSION['last_seen']) && time() - (int) $_SESSION['last_seen'] > SESSION_MAX_IDLE) {
        logout();
        return null;
    }
    $_SESSION['last_seen'] = time();
    $user = q_one('SELECT * FROM {users} WHERE id = ?', [(int) $_SESSION['uid']]);
    if (!$user) {
        unset($_SESSION['uid']);
    }
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function user_can(string $cap): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    if ($u['role'] === 'admin') {
        return true;
    }
    return in_array($cap, editor_caps(), true);
}

function login_locked(): bool
{
    $since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_MINUTES * 60);
    $n = (int) q_val('SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND created_at > ?', [client_ip(), $since]);
    return $n >= LOGIN_MAX_ATTEMPTS;
}

/** Allgemeine Begrenzung pro IP-Adresse (z. B. für Formulare): höchstens $max Vorgänge in $minutes Minuten */
function rate_limit_exceeded(string $action, int $max, int $minutes): bool
{
    $since = date('Y-m-d H:i:s', time() - $minutes * 60);
    $key = substr($action . ':' . client_ip(), 0, 64);
    return (int) q_val('SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND created_at > ?', [$key, $since]) >= $max;
}

function rate_limit_hit(string $action): void
{
    q('INSERT INTO {login_attempts} (ip, created_at) VALUES (?, ?)', [substr($action . ':' . client_ip(), 0, 64), now()]);
}

/**
 * Anmelden. Gibt true zurück oder eine Fehlermeldung.
 */
function attempt_login(string $login, string $password)
{
    if (login_locked()) {
        return 'Zu viele Fehlversuche. Bitte warte ' . LOGIN_LOCK_MINUTES . ' Minuten.';
    }
    $user = q_one('SELECT * FROM {users} WHERE username = ? OR (email <> \'\' AND email = ?)', [$login, $login]);
    // Auch ohne Benutzer ein Passwort prüfen, damit die Antwortzeit nichts verrät
    $hash = $user['password'] ?? password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
    $ok = password_verify($password, $hash) && $user;
    if (!$ok) {
        q('INSERT INTO {login_attempts} (ip, created_at) VALUES (?, ?)', [client_ip(), now()]);
        return 'Benutzername oder Passwort ist falsch.';
    }
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        q('UPDATE {users} SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    // Zwei-Faktor-Anmeldung: erst nach dem Code aus der App wirklich anmelden
    if (user_has_2fa($user)) {
        session_regenerate_id(true);
        $_SESSION['2fa_uid'] = (int) $user['id'];
        $_SESSION['2fa_time'] = time();
        return '2fa';
    }
    complete_login($user);
    return true;
}

/** Zweiten Schritt der Anmeldung prüfen. Gibt true oder eine Fehlermeldung zurück. */
function attempt_2fa(string $code)
{
    $uid = (int) ($_SESSION['2fa_uid'] ?? 0);
    if (!$uid || time() - (int) ($_SESSION['2fa_time'] ?? 0) > 300) {
        unset($_SESSION['2fa_uid'], $_SESSION['2fa_time']);
        return 'expired';
    }
    if (login_locked()) {
        return 'Zu viele Fehlversuche. Bitte warte ' . LOGIN_LOCK_MINUTES . ' Minuten.';
    }
    $user = q_one('SELECT * FROM {users} WHERE id = ?', [$uid]);
    if (!$user || !user_has_2fa($user)) {
        unset($_SESSION['2fa_uid'], $_SESSION['2fa_time']);
        return 'expired';
    }
    $code = trim($code);
    $step = totp_verify((string) $user['totp_secret'], $code, (int) $user['totp_last']);
    if ($step > 0) {
        q('UPDATE {users} SET totp_last = ? WHERE id = ?', [$step, $user['id']]);
    } elseif (!totp_use_backup_code($user, $code)) {
        q('INSERT INTO {login_attempts} (ip, created_at) VALUES (?, ?)', [client_ip(), now()]);
        return 'Der Code ist falsch oder abgelaufen.';
    }
    unset($_SESSION['2fa_uid'], $_SESSION['2fa_time']);
    complete_login($user);
    return true;
}

function complete_login(array $user): void
{
    q('DELETE FROM {login_attempts} WHERE ip = ?', [client_ip()]);
    // Alte Einträge aufräumen
    q('DELETE FROM {login_attempts} WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['last_seen'] = time();
    unset($_SESSION['csrf']);
    do_action('login', $user);
}

/* ---------------------------------------------------------------------------
 * Passwort vergessen
 * ------------------------------------------------------------------------- */

/** Aktuelle Adresse (Schema + Host), z. B. https://www.example.com */
function current_origin(): string
{
    return (is_https() ? 'https' : 'http') . '://' . preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
}

/**
 * Die Adresse merken, unter der ein Administrator die Verwaltung benutzt. Links in E-Mails
 * (z. B. „Passwort vergessen“) werden damit gebaut – so kann ein gefälschter Host-Header
 * keinen Link auf eine fremde Domain in die E-Mail schmuggeln.
 */
function remember_site_origin(): void
{
    if (!user_can('manage_settings') || is_post()) {
        return;
    }
    $origin = current_origin();
    if (setting('site_origin', '') !== $origin) {
        set_setting('site_origin', $origin);
    }
}

/** Absolute Adresse für Links in E-Mails */
function trusted_absolute_url(string $path): string
{
    $origin = (string) setting('site_origin', '');
    if (!preg_match('~^https?://[A-Za-z0-9.\-:\[\]]+$~', $origin)) {
        return absolute_url($path);
    }
    return $origin . ($path !== '' && $path[0] !== '/' ? '/' : '') . $path;
}

/** Link zum Zurücksetzen per E-Mail schicken. Verrät nicht, ob es den Benutzer gibt. */
function send_password_reset(string $login): void
{
    if (rate_limit_exceeded('reset', 5, 60)) {
        return;
    }
    rate_limit_hit('reset');
    $user = q_one('SELECT * FROM {users} WHERE username = ? OR (email <> \'\' AND email = ?)', [$login, $login]);
    if (!$user || $user['email'] === '') {
        return;
    }
    $token = bin2hex(random_bytes(24));
    q('UPDATE {users} SET reset_hash = ?, reset_expires = ? WHERE id = ?', [hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), $user['id']]);
    $link = trusted_absolute_url(admin_url('reset', ['u' => $user['id'], 't' => $token]));
    $body = 'Hallo ' . user_name($user) . ",\n\n"
        . 'für dein Konto „' . $user['username'] . '“ auf ' . site_name() . " wurde ein neues Passwort angefordert.\n\n"
        . "Über diesen Link legst du ein neues Passwort fest (gültig für 1 Stunde):\n" . $link . "\n\n"
        . "Wenn du das nicht warst, ignoriere diese E-Mail einfach – dein Passwort bleibt dann unverändert.\n";
    send_mail($user['email'], 'Neues Passwort für ' . site_name(), $body);
}

/** Link aus der E-Mail prüfen. Gibt den Benutzer zurück oder null. */
function check_password_reset(int $uid, string $token): ?array
{
    if ($uid <= 0 || !preg_match('/^[a-f0-9]{48}$/', $token)) {
        return null;
    }
    $user = q_one('SELECT * FROM {users} WHERE id = ?', [$uid]);
    if (!$user || $user['reset_hash'] === '' || !$user['reset_expires'] || $user['reset_expires'] < now()) {
        return null;
    }
    return hash_equals((string) $user['reset_hash'], hash('sha256', $token)) ? $user : null;
}

function logout(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $p['path'],
        'secure' => $p['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy();
}

function require_login(): void
{
    if (!is_logged_in()) {
        $back = $_SERVER['REQUEST_URI'] ?? '';
        redirect(admin_url('login', $back ? ['back' => $back] : []));
    }
}

function require_cap(string $cap): void
{
    if (!user_can($cap)) {
        http_response_code(403);
        if (function_exists('admin_header')) {
            admin_header('Kein Zugriff');
            echo '<div class="card"><h2>Kein Zugriff</h2><p>Dir fehlen die Rechte für diesen Bereich. Bitte wende dich an einen Administrator.</p></div>';
            admin_footer();
        } else {
            echo 'Kein Zugriff.';
        }
        exit;
    }
}

function password_problem(string $pw): ?string
{
    if (strlen($pw) < 8) {
        return 'Das Passwort muss mindestens 8 Zeichen lang sein.';
    }
    return null;
}

function user_name(?array $u): string
{
    if (!$u) {
        return '';
    }
    return $u['display_name'] !== '' ? $u['display_name'] : $u['username'];
}
