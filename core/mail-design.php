<?php
/**
 * Baustein CMS – Aussehen und Texte der E-Mails
 *
 * Aussehen (Logo, Farbe, Schrift, Fußzeile) gilt für alle E-Mails der Website.
 * Texte: Jede E-Mail, die das CMS oder ein Plugin verschickt, kann hier als Vorlage
 * angemeldet werden. Betreiber ändern Betreff und Text unter Einstellungen → E-Mail-Gestaltung.
 *
 * Plugins melden ihre Vorlagen so an:
 *   add_filter('mail_templates', function (array $t) {
 *       $t['mein_plugin_danke'] = [
 *           'group' => 'Mein Plugin', 'label' => 'Danke-Mail', 'to' => 'Besucher',
 *           'subject' => 'Danke, {name}!', 'body' => "Hallo {name},\n\n…",
 *           'vars' => ['name' => 'Name des Besuchers'], 'sample' => ['name' => 'Anna'],
 *       ];
 *       return $t;
 *   });
 * und verschicken mit:  [$subject, $body] = mail_template('mein_plugin_danke', ['name' => $n]);
 */
defined('CMS') or exit;

/** Schriften, die in (fast) allen E-Mail-Programmen vorhanden sind */
function mail_fonts(): array
{
    return [
        'modern' => ['label' => 'Modern (Arial, Helvetica)', 'css' => 'Arial, Helvetica, sans-serif'],
        'system' => ['label' => 'Systemschrift', 'css' => '-apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif'],
        'freundlich' => ['label' => 'Freundlich (Verdana)', 'css' => 'Verdana, Geneva, sans-serif'],
        'klar' => ['label' => 'Klar (Trebuchet)', 'css' => '"Trebuchet MS", Tahoma, sans-serif'],
        'klassisch' => ['label' => 'Klassisch (Georgia)', 'css' => 'Georgia, "Times New Roman", serif'],
    ];
}

/**
 * Gespeichertes Aussehen der E-Mails. $override: noch nicht gespeicherte Werte (Vorschau, Testmail).
 * @return array{html:bool,logo:string,color:string,font:string,footer:string}
 */
function mail_design(array $override = []): array
{
    $get = fn (string $k, string $d) => array_key_exists($k, $override) ? (string) $override[$k] : (string) setting('mail_' . $k, $d);
    $font = $get('font', 'modern');
    $logo = trim($get('logo', ''));
    if ($logo !== '' && (strpos($logo, '..') !== false || !preg_match('~^(uploads/|https?://)~', $logo))) {
        $logo = '';
    }
    return [
        'html' => $get('html', '1') === '1',
        'logo' => $logo,
        'logo_mode' => in_array($get('logo_mode', 'site'), ['site', 'own', 'name', 'none'], true) ? $get('logo_mode', 'site') : 'site',
        'color' => valid_color($get('color', (string) setting('accent_color', '')), '#2563eb'),
        'font' => isset(mail_fonts()[$font]) ? $font : 'modern',
        'footer' => $get('footer', mail_default_footer()),
    ];
}

function mail_default_footer(): string
{
    return "{website} · {adresse}";
}

/** Bild-Adresse des Logos für E-Mails (absolut). Leer = Name der Website als Text zeigen. */
function mail_logo_url(array $design): string
{
    if ($design['logo_mode'] === 'name' || $design['logo_mode'] === 'none') {
        return '';
    }
    $logo = $design['logo_mode'] === 'own' ? $design['logo'] : (string) setting('logo', '');
    // SVG zeigen viele E-Mail-Programme (z. B. Gmail, Outlook) nicht an
    if ($logo === '' || preg_match('/\.svgz?$/i', $logo)) {
        return '';
    }
    $u = media_url($logo);
    return preg_match('~^https?://~i', $u) ? $u : (function_exists('trusted_absolute_url') ? trusted_absolute_url($u) : absolute_url($u));
}

/** Platzhalter in der Fußzeile ersetzen */
function mail_footer_text(array $design): string
{
    $home = function_exists('trusted_absolute_url') ? trusted_absolute_url(url('')) : absolute_url(url(''));
    return strtr($design['footer'], [
        '{website}' => site_name(),
        '{adresse}' => preg_replace('~^https?://~', '', rtrim($home, '/')),
        '{link}' => $home,
        '{jahr}' => date('Y'),
    ]);
}

/** Text mit Adressen: Adressen werden zu Links */
function mail_linkify(string $escaped, string $color): string
{
    return (string) preg_replace_callback('~https?://[^\s<>"\']+[^\s<>"\'.,;:!?)\]]~i', function ($m) use ($color) {
        $href = html_entity_decode($m[0], ENT_QUOTES, 'UTF-8');
        return '<a href="' . e($href) . '" style="color:' . $color . ';word-break:break-all">' . $m[0] . '</a>';
    }, $escaped);
}

/**
 * Reinen Text in HTML umwandeln.
 * - Leerzeilen trennen Absätze.
 * - Eine Zeile, die nur aus einer Adresse besteht, wird zum Knopf.
 * - Alles nach „-- “ (Signatur-Trenner) erscheint klein und grau.
 */
function mail_text_to_html(string $text, string $color): string
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
    $small = '';
    $pos = strpos($text, "\n-- \n");
    if ($pos !== false) {
        $small = trim(substr($text, $pos + 5));
        $text = rtrim(substr($text, 0, $pos));
    }
    $html = '';
    foreach (preg_split('/\n{2,}/', $text) as $para) {
        $lines = [];
        foreach (explode("\n", $para) as $line) {
            $t = trim($line);
            if (preg_match('~^https?://\S+$~i', $t)) {
                if ($lines) {
                    $html .= '<p style="margin:0 0 12px">' . implode('<br>', $lines) . '</p>';
                    $lines = [];
                }
                $html .= '<p style="margin:4px 0 18px"><a href="' . e($t) . '" style="display:inline-block;background:' . $color . ';color:' . mail_contrast_color($color) . ';text-decoration:none;font-weight:bold;padding:11px 22px;border-radius:6px">Link öffnen</a>'
                    . '<br><span style="font-size:12px;color:#6b7280;word-break:break-all">' . e($t) . '</span></p>';
                continue;
            }
            $lines[] = mail_linkify(e($line), $color);
        }
        if ($lines) {
            $html .= '<p style="margin:0 0 16px">' . implode('<br>', $lines) . '</p>';
        }
    }
    if ($small !== '') {
        $html .= '<p style="margin:24px 0 0;padding-top:14px;border-top:1px solid #e5e7eb;font-size:13px;color:#6b7280">'
            . implode('<br>', array_map(fn ($l) => mail_linkify(e($l), $color), explode("\n", $small))) . '</p>';
    }
    return $html;
}

/** Schwarz oder Weiß, je nachdem was auf der Farbe besser lesbar ist */
function mail_contrast_color(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6) {
        return '#ffffff';
    }
    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 165 ? '#111111' : '#ffffff';
}

/** Ganze E-Mail als HTML */
function mail_render_html(string $subject, string $text, array $design): string
{
    $font = mail_fonts()[$design['font']]['css'] ?? 'Arial, sans-serif';
    $color = $design['color'];
    $name = site_name();
    $logo = mail_logo_url($design);
    if ($design['logo_mode'] === 'none') {
        $head = '';
    } elseif ($logo !== '') {
        $head = '<img src="' . e($logo) . '" alt="' . e($name) . '" style="max-height:56px;max-width:240px;height:auto;border:0;display:block">';
    } else {
        $head = '<span style="font-size:20px;font-weight:bold;color:#111111">' . e($name) . '</span>';
    }
    $footer = trim(mail_footer_text($design));
    $footerHtml = $footer === '' ? '' : implode('<br>', array_map(fn ($l) => mail_linkify(e($l), '#6b7280'), explode("\n", $footer)));
    return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><title>' . e($subject) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f3f4f6">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;border-top:4px solid ' . $color . '">'
        . ($head !== '' ? '<tr><td style="padding:24px 32px 0;font-family:' . e($font) . '">' . $head . '</td></tr>' : '')
        . '<tr><td style="padding:24px 32px 28px;font-family:' . e($font) . ';font-size:15px;line-height:1.6;color:#1f2937">'
        . mail_text_to_html($text, $color)
        . '</td></tr></table>'
        . ($footerHtml !== '' ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px"><tr><td align="center" style="padding:16px 32px;font-family:' . e($font) . ';font-size:12px;line-height:1.5;color:#6b7280">' . $footerHtml . '</td></tr></table>' : '')
        . '</td></tr></table></body></html>';
}

/* ---------------------------------------------------------------------------
 * Vorlagen für Betreff und Text
 * ------------------------------------------------------------------------- */

/** Alle E-Mails, deren Text man ändern kann (CMS und aktive Plugins) */
function mail_templates(): array
{
    $t = [
        'passwort' => [
            'group' => 'Verwaltung',
            'label' => 'Passwort vergessen',
            'to' => 'Benutzer der Verwaltung',
            'subject' => 'Neues Passwort für {website}',
            'body' => "Hallo {name},\n\nfür dein Konto „{benutzername}“ auf {website} wurde ein neues Passwort angefordert.\n\n"
                . "Über diesen Link legst du ein neues Passwort fest (gültig für 1 Stunde):\n{link}\n\n"
                . "Wenn du das nicht warst, ignoriere diese E-Mail einfach. Dein Passwort bleibt dann unverändert.\n",
            'vars' => ['name' => 'Name des Benutzers', 'benutzername' => 'Benutzername', 'link' => 'Link zum neuen Passwort (Pflicht)'],
            'sample' => ['name' => 'Anna Muster', 'benutzername' => 'anna', 'link' => 'https://example.com/admin/?p=reset&t=…'],
            'required' => ['link'],
        ],
        'kontakt' => [
            'group' => 'Kontaktformular',
            'label' => 'Neue Nachricht (an dich)',
            'to' => 'dich (Empfänger aus den Einstellungen)',
            'subject' => '{betreff}',
            'body' => "Neue Nachricht über {website}\n\n{felder}\n\n-- \nGesendet am {datum}. Du kannst direkt auf diese E-Mail antworten.\nAlle Nachrichten: {link}\n",
            'vars' => ['betreff' => 'Betreff aus dem Block „Kontaktformular“', 'name' => 'Name des Besuchers', 'email' => 'E-Mail des Besuchers', 'felder' => 'Alle Angaben aus dem Formular', 'datum' => 'Datum und Uhrzeit', 'link' => 'Link zu den Nachrichten'],
            'sample' => ['betreff' => 'Neue Nachricht über die Website', 'name' => 'Max Beispiel', 'email' => 'max@example.com', 'felder' => "Name: Max Beispiel\nE-Mail: max@example.com\n\nNachricht:\nHallo, habt ihr am Samstag geöffnet?", 'datum' => '12.12.2026, 10:30 Uhr', 'link' => 'https://example.com/admin/?p=messages'],
        ],
    ];
    $t = apply_filters('mail_templates', $t);
    foreach ($t as $k => $tpl) {
        $t[$k] += ['group' => 'Weitere', 'label' => $k, 'to' => '', 'subject' => '', 'body' => '', 'vars' => [], 'sample' => [], 'required' => []];
    }
    return $t;
}

/** Eigener Text des Betreibers (leer = Standard) */
function mail_template_custom(string $key): array
{
    $raw = json_decode((string) setting('mail_tpl_' . $key, ''), true);
    return [
        'subject' => is_array($raw) ? trim((string) ($raw['subject'] ?? '')) : '',
        'body' => is_array($raw) ? trim(str_replace(["\r\n", "\r"], "\n", (string) ($raw['body'] ?? ''))) : '',
    ];
}

/**
 * Platzhalter wie {name} ersetzen.
 * - Ist ein Wert leer, fällt auch das Leerzeichen davor weg („Hallo {name},“ → „Hallo,“).
 * - Steht ein leerer Platzhalter allein in einer Zeile, fällt die Zeile weg (und eine Leerzeile danach).
 * - Unbekannte Platzhalter bleiben stehen.
 */
function mail_fill(string $text, array $vars): string
{
    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    $out = [];
    $skipBlank = false;
    foreach ($lines as $line) {
        if ($skipBlank && trim($line) === '') {
            $skipBlank = false;
            continue;
        }
        $skipBlank = false;
        if (preg_match('/^\s*\{([a-z_]+)\}\s*$/', $line, $m) && array_key_exists($m[1], $vars) && trim((string) $vars[$m[1]]) === '') {
            $skipBlank = true;
            continue;
        }
        $out[] = $line;
    }
    return (string) preg_replace_callback('/( ?)\{([a-z_]+)\}/', function ($m) use ($vars) {
        if (!array_key_exists($m[2], $vars)) {
            return $m[0];
        }
        $v = (string) $vars[$m[2]];
        return $v === '' ? '' : $m[1] . $v;
    }, implode("\n", $out));
}

/**
 * Betreff und Text einer E-Mail mit eingesetzten Werten.
 * @param array|null $custom  ['subject' => …, 'body' => …] statt des gespeicherten Textes (Vorschau)
 * @return array{0:string,1:string}
 */
function mail_template(string $key, array $vars, ?array $custom = null): array
{
    $all = mail_templates();
    $tpl = $all[$key] ?? ['subject' => '', 'body' => '', 'required' => []];
    $custom = $custom ?? mail_template_custom($key);
    $subject = trim((string) ($custom['subject'] ?? '')) !== '' ? (string) $custom['subject'] : (string) $tpl['subject'];
    $body = trim((string) ($custom['body'] ?? '')) !== '' ? (string) $custom['body'] : (string) $tpl['body'];
    // Fehlt im eigenen Text ein Pflicht-Platzhalter (z. B. der Link), den Standard nehmen
    foreach ((array) ($tpl['required'] ?? []) as $req) {
        if (strpos($body, '{' . $req . '}') === false) {
            $body = (string) $tpl['body'];
            break;
        }
    }
    $vars += ['website' => site_name()];
    $subject = trim(str_replace(["\r", "\n"], ' ', mail_fill($subject, $vars)));
    return [$subject !== '' ? $subject : site_name(), rtrim(mail_fill($body, $vars)) . "\n"];
}

/** Vorlage mit Beispielwerten (für Vorschau und Testmail) */
function mail_template_sample(string $key, ?array $custom = null): array
{
    $tpl = mail_templates()[$key] ?? null;
    return mail_template($key, $tpl ? (array) $tpl['sample'] : [], $custom);
}
