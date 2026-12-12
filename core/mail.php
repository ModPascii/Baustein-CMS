<?php
/**
 * Baustein CMS – E-Mail-Versand
 *
 * Ohne Einstellungen wird die PHP-Funktion mail() des Servers benutzt.
 * Zuverlässiger ist ein SMTP-Postausgangsserver (z. B. das Postfach beim eigenen Hoster),
 * einstellbar unter Einstellungen → E-Mail.
 */
defined('CMS') or exit;

/** Absenderadresse (Standard: noreply@deine-domain.de) */
function mail_from_address(): string
{
    $from = trim((string) setting('mail_from', ''));
    if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return $from;
    }
    $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $host = preg_replace('/^www\./', '', preg_replace('/[^a-z0-9.\-]/', '', $host));
    if ($host === '' || strpos($host, '.') === false) {
        $host = 'example.com';
    }
    return 'noreply@' . $host;
}

/** Empfänger für Formulare und Hinweise */
function site_contact_email(): string
{
    $to = trim((string) setting('contact_email', ''));
    if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return $to;
    }
    return (string) q_val("SELECT email FROM {users} WHERE role = 'admin' AND email <> '' ORDER BY id LIMIT 1");
}

function mail_header_clean(string $s): string
{
    return trim(str_replace(["\r", "\n", "\0"], '', $s));
}

function mail_encode_header(string $s): string
{
    $s = mail_header_clean($s);
    if (preg_match('/[^\x20-\x7e]/', $s)) {
        return '=?UTF-8?B?' . base64_encode($s) . '?=';
    }
    return $s;
}

function mail_address(string $email, string $name = ''): string
{
    $email = mail_header_clean($email);
    $name = mail_header_clean($name);
    if ($name === '') {
        return '<' . $email . '>';
    }
    if (!preg_match('/[^\x20-\x7e]/', $name)) {
        $name = '"' . str_replace(['\\', '"'], ['\\\\', '\"'], $name) . '"';
    } else {
        $name = mail_encode_header($name);
    }
    return $name . ' <' . $email . '>';
}

/**
 * E-Mail senden. Der Text ist reiner Text. Ist unter Einstellungen → E-Mail-Gestaltung
 * „Gestaltete E-Mails“ an, wird zusätzlich eine HTML-Fassung mit Logo, Farbe und Fußzeile
 * mitgeschickt. E-Mail-Programme ohne HTML zeigen weiter den reinen Text.
 *
 * @param array $opt reply_to, reply_name,
 *                   headers (z. B. List-Unsubscribe),
 *                   html (false = nur reiner Text),
 *                   design (Werte für mail_design(), z. B. für eine Testmail mit noch nicht gespeichertem Aussehen)
 * @return true|string  true oder eine Fehlermeldung
 */
function send_mail(string $to, string $subject, string $body, array $opt = [])
{
    $to = mail_header_clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return 'Ungültige Empfängeradresse.';
    }
    $from = mail_from_address();
    $fromName = trim((string) setting('mail_from_name', '')) ?: site_name();
    $domain = substr(strrchr($from, '@'), 1) ?: 'localhost';

    $headers = [
        'Date' => date('r'),
        'From' => mail_address($from, $fromName),
        'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
        'X-Mailer' => 'Baustein CMS',
    ];
    if (!empty($opt['reply_to']) && filter_var($opt['reply_to'], FILTER_VALIDATE_EMAIL)) {
        $headers['Reply-To'] = mail_address((string) $opt['reply_to'], (string) ($opt['reply_name'] ?? ''));
    }
    foreach ((array) ($opt['headers'] ?? []) as $k => $v) {
        if (in_array($k, ['List-Unsubscribe', 'List-Unsubscribe-Post', 'Auto-Submitted', 'Precedence'], true) && mail_header_clean((string) $v) !== '') {
            $headers[$k] = mail_header_clean((string) $v);
        }
    }
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $b64 = fn (string $s) => rtrim(chunk_split(base64_encode(str_replace("\n", "\r\n", $s)), 76, "\r\n"));
    $design = function_exists('mail_design') ? mail_design((array) ($opt['design'] ?? [])) : ['html' => false];
    if ($design['html'] && ($opt['html'] ?? true) !== false) {
        $boundary = 'bs-' . bin2hex(random_bytes(12));
        $headers['Content-Type'] = 'multipart/alternative; boundary="' . $boundary . '"';
        unset($headers['Content-Transfer-Encoding']);
        $html = str_replace("\r\n", "\n", mail_render_html($subject, $body, $design));
        $encoded = "This is a multi-part message in MIME format.\r\n\r\n"
            . '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($body) . "\r\n"
            . '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html) . "\r\n"
            . '--' . $boundary . '--';
    } else {
        $encoded = $b64($body);
    }
    $subjectEnc = mail_encode_header($subject);

    if (trim((string) setting('smtp_host', '')) !== '') {
        $res = smtp_send($from, $to, $subjectEnc, $headers, $encoded);
    } else {
        $lines = [];
        foreach ($headers as $k => $v) {
            $lines[] = $k . ': ' . $v;
        }
        $ok = @mail($to, $subjectEnc, $encoded, implode("\r\n", $lines), '-f' . $from);
        $res = $ok ? true : 'Der Server konnte die E-Mail nicht versenden (PHP-Funktion mail()). Trage unter Einstellungen → E-Mail einen SMTP-Server ein.';
    }
    if ($res !== true) {
        set_setting('mail_last_error', date('Y-m-d H:i:s') . ' – ' . $res);
    } elseif (setting('mail_last_error', '') !== '') {
        set_setting('mail_last_error', '');
    }
    return $res;
}

/** Nachricht über einen SMTP-Server versenden */
function smtp_send(string $from, string $to, string $subject, array $headers, string $body)
{
    $host = trim((string) setting('smtp_host', ''));
    $port = (int) setting('smtp_port', '587') ?: 587;
    $secure = (string) setting('smtp_secure', 'tls');
    $user = (string) setting('smtp_user', '');
    $pass = (string) setting('smtp_pass', '');

    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create(['ssl' => ['SNI_enabled' => true, 'peer_name' => $host]]);
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return 'Keine Verbindung zum SMTP-Server ' . $host . ':' . $port . ' (' . ($errstr ?: 'Fehler ' . $errno) . ').';
    }
    stream_set_timeout($fp, 20);

    $read = function () use ($fp): array {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return [(int) substr($data, 0, 3), $data];
    };
    $cmd = function (string $c, array $expect) use ($fp, $read) {
        fwrite($fp, $c . "\r\n");
        [$code, $text] = $read();
        if (!in_array($code, $expect, true)) {
            return trim($text) !== '' ? trim($text) : 'Keine Antwort';
        }
        return [$code, $text];
    };
    $fail = function (string $step, string $msg) use ($fp) {
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return 'SMTP-Fehler bei ' . $step . ': ' . $msg;
    };

    [$code, $greet] = $read();
    if ($code !== 220) {
        return $fail('Verbindungsaufbau', trim($greet) ?: 'Keine Begrüßung');
    }
    $ehloName = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
    $r = $cmd('EHLO ' . $ehloName, [250]);
    if (!is_array($r)) {
        return $fail('EHLO', $r);
    }
    if ($secure === 'tls') {
        $r = $cmd('STARTTLS', [220]);
        if (!is_array($r)) {
            return $fail('STARTTLS', $r);
        }
        $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
            $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        }
        if (!@stream_socket_enable_crypto($fp, true, $method)) {
            return $fail('STARTTLS', 'Die verschlüsselte Verbindung konnte nicht aufgebaut werden.');
        }
        $r = $cmd('EHLO ' . $ehloName, [250]);
        if (!is_array($r)) {
            return $fail('EHLO', $r);
        }
    }
    if ($user !== '') {
        $caps = strtoupper($r[1]);
        if (strpos($caps, 'PLAIN') !== false) {
            $a = $cmd('AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass), [235]);
        } else {
            $a = $cmd('AUTH LOGIN', [334]);
            if (is_array($a)) {
                $a = $cmd(base64_encode($user), [334]);
            }
            if (is_array($a)) {
                $a = $cmd(base64_encode($pass), [235]);
            }
        }
        if (!is_array($a)) {
            return $fail('Anmeldung', 'Benutzername oder Passwort wurde abgelehnt (' . $a . ').');
        }
    }
    $r = $cmd('MAIL FROM:<' . $from . '>', [250]);
    if (!is_array($r)) {
        return $fail('Absender', $r);
    }
    $r = $cmd('RCPT TO:<' . $to . '>', [250, 251]);
    if (!is_array($r)) {
        return $fail('Empfänger', $r);
    }
    $r = $cmd('DATA', [354]);
    if (!is_array($r)) {
        return $fail('DATA', $r);
    }
    $msg = '';
    foreach ($headers as $k => $v) {
        $msg .= $k . ': ' . $v . "\r\n";
    }
    $msg .= 'To: <' . $to . ">\r\nSubject: " . $subject . "\r\n\r\n" . $body;
    // Zeilen, die mit einem Punkt beginnen, verdoppeln (SMTP-Regel)
    $msg = preg_replace('/^\./m', '..', $msg);
    $r = $cmd($msg . "\r\n.", [250]);
    if (!is_array($r)) {
        return $fail('Versand', $r);
    }
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return true;
}
