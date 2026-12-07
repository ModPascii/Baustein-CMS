<?php
/**
 * Baustein CMS – Zwei-Faktor-Anmeldung (TOTP nach RFC 6238)
 *
 * Funktioniert mit allen gängigen Authenticator-Apps (Google Authenticator,
 * Microsoft Authenticator, Aegis, 2FAS, 1Password …). Die App erzeugt alle 30 Sekunden
 * einen neuen 6-stelligen Code, der zusätzlich zum Passwort abgefragt wird.
 */
defined('CMS') or exit;

function base32_encode(string $bin): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
    }
    return $out;
}

function base32_decode(string $s): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
    $bits = '';
    foreach (str_split($s) as $c) {
        $bits .= str_pad(decbin(strpos($alphabet, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));
}

/** Code für einen bestimmten Zeitschritt (30-Sekunden-Fenster) */
function totp_code(string $secret, int $step): string
{
    $key = base32_decode($secret);
    $msg = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
    $hash = hash_hmac('sha1', $msg, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $num = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
    return str_pad((string) ($num % 1000000), 6, '0', STR_PAD_LEFT);
}

/**
 * Code prüfen (erlaubt ±30 Sekunden Abweichung). Gibt den verwendeten Zeitschritt zurück oder 0.
 * $lastStep verhindert, dass derselbe Code zweimal benutzt wird.
 */
function totp_verify(string $secret, string $code, int $lastStep = 0): int
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6 || $secret === '') {
        return 0;
    }
    $now = (int) floor(time() / 30);
    for ($i = -1; $i <= 1; $i++) {
        $step = $now + $i;
        if ($step > $lastStep && hash_equals(totp_code($secret, $step), $code)) {
            return $step;
        }
    }
    return 0;
}

/** Adresse für den QR-Code der Authenticator-App */
function totp_uri(string $secret, string $account): string
{
    $issuer = str_replace(':', '', mb_safe_substr(site_name(), 40));
    return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode(mb_safe_substr($account, 40))
        . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
}

/** Acht Notfall-Codes erzeugen. Gibt [Klartext-Codes, gespeicherte Hashes] zurück. */
function totp_backup_codes(): array
{
    $plain = [];
    $hashes = [];
    for ($i = 0; $i < 8; $i++) {
        $c = strtolower(substr(base32_encode(random_bytes(5)), 0, 8));
        $c = substr($c, 0, 4) . '-' . substr($c, 4, 4);
        $plain[] = $c;
        $hashes[] = password_hash($c, PASSWORD_DEFAULT);
    }
    return [$plain, $hashes];
}

/** Notfall-Code prüfen und bei Erfolg verbrauchen */
function totp_use_backup_code(array $user, string $code): bool
{
    $code = strtolower(trim($code));
    if (preg_match('/^[a-z2-7]{8}$/', $code)) {
        $code = substr($code, 0, 4) . '-' . substr($code, 4);
    }
    $list = json_decode((string) ($user['totp_backup'] ?? '[]'), true) ?: [];
    foreach ($list as $i => $hash) {
        if (password_verify($code, $hash)) {
            unset($list[$i]);
            q('UPDATE {users} SET totp_backup = ? WHERE id = ?', [json_encode(array_values($list)), $user['id']]);
            return true;
        }
    }
    return false;
}

function user_has_2fa(?array $u): bool
{
    return $u && !empty($u['totp_secret']);
}
