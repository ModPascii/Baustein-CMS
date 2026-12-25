<?php
/**
 * Gaming – Spielserver abfragen (Minecraft, Steam-Spiele, FiveM/RedM)
 *
 * Jede Abfrage gibt ein Array zurück: online, players, max, version, map, motd, icon, names, via.
 * Kommt keine Antwort, ist das Ergebnis null. Ob der Server dann aus ist oder nur die Verbindung
 * vom Webhoster gesperrt wird, lässt sich von hier aus nicht unterscheiden.
 */
defined('CMS') or exit;

/** Unterstützte Spiele: Schlüssel => [Name, Art der Abfrage, Standard-Port, Abstand/fester Abfrage-Port, Verbinden-Link] */
function bs_gm_games(): array
{
    return [
        'minecraft' => ['Minecraft (Java)', 'java', 25565, 0],
        'bedrock' => ['Minecraft (Bedrock)', 'bedrock', 19132, 0],
        'fivem' => ['FiveM (GTA V)', 'cfx', 30120, 0],
        'redm' => ['RedM (Red Dead Redemption 2)', 'cfx', 30120, 0],
        'cs2' => ['Counter-Strike 2', 'steam', 27015, 0],
        'rust' => ['Rust', 'steam', 28015, 28017],
        'ark' => ['ARK: Survival Evolved', 'steam', 7777, 27015],
        'gmod' => ['Garry’s Mod', 'steam', 27015, 0],
        'tf2' => ['Team Fortress 2', 'steam', 27015, 0],
        'valheim' => ['Valheim', 'steam', 2456, 2457],
        'dayz' => ['DayZ', 'steam', 2302, 27016],
        '7dtd' => ['7 Days to Die', 'steam', 26900, 0],
        'zomboid' => ['Project Zomboid', 'steam', 16261, 0],
        'steam' => ['Anderes Steam-Spiel', 'steam', 27015, 0],
    ];
}

/** Text aus fremder Quelle: gültiges UTF-8, ohne Steuerzeichen und Farbcodes, gekürzt */
function bs_gm_text($s, int $max = 200): string
{
    if (!is_scalar($s)) {
        return '';
    }
    $s = (string) $s;
    if (!preg_match('//u', $s)) {
        $s = function_exists('mb_convert_encoding') ? (string) mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1') : (string) preg_replace('/[^\x20-\x7e]/', '', $s);
    }
    $s = (string) preg_replace('/§[0-9a-fk-orx]/iu', '', $s);
    $s = (string) preg_replace('/\^[0-9]/', '', $s);
    $s = (string) preg_replace('/[\x00-\x09\x0b-\x1f\x7f]/u', '', $s);
    return mb_safe_substr(trim($s), $max);
}

/**
 * Adresse zerlegen. Erlaubt sind z. B. „play.example.de“, „1.2.3.4:25565“, „[2001:db8::1]:25565“
 * und bei FiveM/RedM auch „cfx.re/join/abc123“.
 *
 * @return array{host:string,port:int,cfx:string}|null
 */
function bs_gm_parse_address(string $s, string $game): ?array
{
    $def = bs_gm_games()[$game] ?? null;
    $s = trim($s);
    if (!$def || $s === '') {
        return null;
    }
    if ($def[1] === 'cfx' && preg_match('~^(?:https?://)?(?:www\.)?cfx\.re/join/([a-z0-9]{4,12})/?$~i', $s, $m)) {
        return ['host' => '', 'port' => 0, 'cfx' => strtolower($m[1])];
    }
    $s = (string) preg_replace('~^[a-z][a-z0-9+.\-]*://~i', '', $s);
    $s = rtrim($s, '/');
    $port = 0;
    if (preg_match('/^\[([0-9a-f:.]+)\](?::(\d{1,5}))?$/i', $s, $m)) {
        $host = $m[1];
        $port = (int) ($m[2] ?? 0);
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return null;
        }
    } elseif (preg_match('/^([a-z0-9](?:[a-z0-9.\-_]{0,251}[a-z0-9])?)(?::(\d{1,5}))?$/i', $s, $m)) {
        $host = strtolower($m[1]);
        $port = (int) ($m[2] ?? 0);
        if (strpos($host, '..') !== false || (strpos($host, '.') === false && $host !== 'localhost')) {
            return null;
        }
    } else {
        return null;
    }
    if ($port > 65535) {
        return null;
    }
    return ['host' => $host, 'port' => $port, 'cfx' => ''];
}

/** Host für Verbindungen und Links (IPv6 in eckigen Klammern) */
function bs_gm_host(string $host): string
{
    return strpos($host, ':') !== false ? '[' . $host . ']' : $host;
}

/** Leeres Ergebnis für einen erreichbaren Server */
function bs_gm_result(array $r): array
{
    return $r + ['online' => true, 'players' => null, 'max' => null, 'version' => '', 'map' => '', 'motd' => '', 'icon' => '', 'names' => [], 'via' => 'direkt'];
}

/** HTTPS/HTTP-Adresse laden. Folgt keinen Weiterleitungen. @return array{0:int,1:string} Status und Inhalt (0 = keine Verbindung) */
function bs_gm_http(string $url, array $headers = [], ?string $post = null, int $timeout = 6): array
{
    $ua = 'BausteinCMS/' . (defined('CMS_VERSION') ? CMS_VERSION : '1') . ' (Gaming-Plugin)';
    $headers[] = 'Accept: application/json';
    $max = 2 * 1048576;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $body = '';
        curl_setopt_array($ch, [CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(4, $timeout), CURLOPT_USERAGENT => $ua,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$body, $max) {
                $body .= $chunk;
                return strlen($body) > $max ? 0 : strlen($chunk);
            }]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return $ok === false ? [0, ''] : [$code, $body];
    }
    if (!ini_get('allow_url_fopen')) {
        return [0, ''];
    }
    $http = ['timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0, 'user_agent' => $ua, 'header' => $headers];
    if ($post !== null) {
        $http['method'] = 'POST';
        $http['content'] = $post;
        $http['header'][] = 'Content-Type: application/x-www-form-urlencoded';
    }
    $body = @file_get_contents($url, false, stream_context_create(['http' => $http]), 0, $max);
    // $http_response_header füllt PHP beim Aufruf von file_get_contents()
    $code = preg_match('~^HTTP/\S+\s+(\d{3})~', (string) ($http_response_header[0] ?? ''), $m) ? (int) $m[1] : 0;
    return is_string($body) ? [$code, $body] : [0, ''];
}

function bs_gm_json(string $url, array $headers = [], ?string $post = null, int $timeout = 6): ?array
{
    [$code, $body] = bs_gm_http($url, $headers, $post, $timeout);
    $d = $code === 200 ? json_decode($body, true) : null;
    return is_array($d) ? $d : null;
}

/* ---------------------------------------------------------------------------
 * Minecraft (Java): Server List Ping über TCP
 * ------------------------------------------------------------------------- */
function bs_gm_varint(int $v): string
{
    $v &= 0xffffffff;
    $out = '';
    do {
        $b = $v & 0x7f;
        $v >>= 7;
        $out .= chr($v ? $b | 0x80 : $b);
    } while ($v);
    return $out;
}

/** VarInt aus $buf ab $pos lesen (verschiebt $pos). null = unvollständig oder ungültig */
function bs_gm_read_varint(string $buf, int &$pos): ?int
{
    $v = 0;
    for ($i = 0; $i < 5; $i++) {
        if (!isset($buf[$pos])) {
            return null;
        }
        $b = ord($buf[$pos++]);
        $v |= ($b & 0x7f) << (7 * $i);
        if (!($b & 0x80)) {
            return $v;
        }
    }
    return null;
}

/** Beschreibung (MOTD) kann ein Text oder ein verschachtelter Chat-Text sein */
function bs_gm_chat_text($c, int $depth = 0): string
{
    if (is_scalar($c)) {
        return (string) $c;
    }
    if (!is_array($c) || $depth > 12) {
        return '';
    }
    $out = isset($c['text']) && is_scalar($c['text']) ? (string) $c['text'] : (isset($c['translate']) && is_scalar($c['translate']) ? (string) $c['translate'] : '');
    foreach (isset($c['extra']) && is_array($c['extra']) ? $c['extra'] : (isset($c[0]) ? $c : []) as $x) {
        $out .= bs_gm_chat_text($x, $depth + 1);
    }
    return $out;
}

/** Nur kleine PNG-Symbole direkt vom Server übernehmen */
function bs_gm_icon($s): string
{
    return is_string($s) && strlen($s) < 60000 && preg_match('~^data:image/png;base64,[A-Za-z0-9+/=\s]+$~', $s) ? (string) preg_replace('/\s+/', '', $s) : '';
}

function bs_gm_java_parse(string $json): ?array
{
    $d = json_decode($json, true);
    if (!is_array($d) || (!isset($d['version']) && !isset($d['players']))) {
        return null;
    }
    $names = [];
    foreach (is_array($d['players']['sample'] ?? null) ? $d['players']['sample'] : [] as $p) {
        $n = bs_gm_text($p['name'] ?? '', 40);
        // Manche Server missbrauchen die Liste für Werbetexte: nur echte Spielernamen übernehmen
        if (preg_match('/^[A-Za-z0-9_.*]{2,17}$/', $n) && count($names) < 50) {
            $names[] = $n;
        }
    }
    return bs_gm_result([
        'players' => max(0, (int) ($d['players']['online'] ?? 0)),
        'max' => max(0, (int) ($d['players']['max'] ?? 0)),
        'version' => bs_gm_text($d['version']['name'] ?? '', 60),
        'motd' => bs_gm_text(bs_gm_chat_text($d['description'] ?? ''), 200),
        'icon' => bs_gm_icon($d['favicon'] ?? ''),
        'names' => $names,
    ]);
}

function bs_gm_query_java(string $host, int $port, float $timeout = 3.0): ?array
{
    $connect = $host;
    $cport = $port ?: 25565;
    // Ohne Port darf die Domain per SRV-Eintrag auf einen anderen Server zeigen (wie im Spiel)
    if (!$port && !filter_var($host, FILTER_VALIDATE_IP) && function_exists('dns_get_record')) {
        $srv = @dns_get_record('_minecraft._tcp.' . $host, DNS_SRV);
        if (is_array($srv) && !empty($srv[0]['target'])) {
            $connect = (string) $srv[0]['target'];
            $cport = (int) $srv[0]['port'];
        }
    }
    $end = microtime(true) + $timeout + 1;
    $fp = @stream_socket_client('tcp://' . bs_gm_host($connect) . ':' . $cport, $no, $err, $timeout);
    if (!$fp) {
        return null;
    }
    stream_set_timeout($fp, (int) ceil($timeout));
    $hs = "\x00" . bs_gm_varint(-1) . bs_gm_varint(strlen($host)) . $host . pack('n', $cport) . "\x01";
    fwrite($fp, bs_gm_varint(strlen($hs)) . $hs . "\x01\x00");
    $buf = '';
    $need = null;
    $start = 0;
    while (microtime(true) < $end && strlen($buf) < 1048576) {
        $chunk = fread($fp, 8192);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $buf .= $chunk;
        if ($need === null) {
            $pos = 0;
            $len = bs_gm_read_varint($buf, $pos);
            if ($len === null) {
                continue;
            }
            $need = $pos + $len;
            $start = $pos;
        }
        if (strlen($buf) >= $need) {
            break;
        }
    }
    fclose($fp);
    if ($need === null || strlen($buf) < $need) {
        return null;
    }
    $pos = $start;
    if (bs_gm_read_varint($buf, $pos) !== 0) {
        return null;
    }
    $n = bs_gm_read_varint($buf, $pos);
    return $n === null ? null : bs_gm_java_parse(substr($buf, $pos, $n));
}

/* ---------------------------------------------------------------------------
 * Minecraft (Bedrock): RakNet „Unconnected Ping“ über UDP
 * ------------------------------------------------------------------------- */
const BS_GM_RAKNET = "\x00\xff\xff\x00\xfe\xfe\xfe\xfe\xfd\xfd\xfd\xfd\x12\x34\x56\x78";

function bs_gm_bedrock_parse(string $p): ?array
{
    if (strlen($p) < 35 || $p[0] !== "\x1c" || substr($p, 17, 16) !== BS_GM_RAKNET) {
        return null;
    }
    $f = explode(';', substr($p, 35, unpack('n', substr($p, 33, 2))[1]));
    if (count($f) < 6) {
        return null;
    }
    return bs_gm_result([
        'players' => max(0, (int) $f[4]),
        'max' => max(0, (int) $f[5]),
        'version' => bs_gm_text($f[3], 60),
        'map' => bs_gm_text($f[7] ?? '', 80),
        'motd' => bs_gm_text($f[1], 200),
    ]);
}

/** UDP-Paket senden und eine Antwort lesen (zwei Versuche, da UDP-Pakete verloren gehen können) */
function bs_gm_udp($fp, string $packet, float $timeout): string
{
    for ($i = 0; $i < 2; $i++) {
        @fwrite($fp, $packet);
        stream_set_timeout($fp, (int) $timeout, (int) (($timeout - (int) $timeout) * 1000000));
        $r = @fread($fp, 8192);
        if (is_string($r) && $r !== '') {
            return $r;
        }
    }
    return '';
}

function bs_gm_query_bedrock(string $host, int $port, float $timeout = 1.5): ?array
{
    $fp = @stream_socket_client('udp://' . bs_gm_host($host) . ':' . ($port ?: 19132), $no, $err, $timeout);
    if (!$fp) {
        return null;
    }
    $r = bs_gm_udp($fp, "\x01" . pack('J', (int) (microtime(true) * 1000)) . BS_GM_RAKNET . random_bytes(8), $timeout);
    fclose($fp);
    return bs_gm_bedrock_parse($r);
}

/* ---------------------------------------------------------------------------
 * Steam-Spiele: A2S_INFO über UDP
 * ------------------------------------------------------------------------- */
function bs_gm_a2s_parse(string $p): ?array
{
    if (substr($p, 0, 5) !== "\xff\xff\xff\xffI") {
        return null;
    }
    $pos = 6; // nach Kopf und Protokollnummer
    $str = function () use ($p, &$pos): ?string {
        $e = strpos($p, "\0", $pos);
        if ($e === false) {
            return null;
        }
        $s = substr($p, $pos, $e - $pos);
        $pos = $e + 1;
        return $s;
    };
    $name = $str();
    $map = $str();
    $folder = $str();
    $game = $str();
    if ($game === null || strlen($p) < $pos + 9) {
        return null;
    }
    $app = unpack('v', substr($p, $pos, 2))[1];
    $players = ord($p[$pos + 2]);
    $max = ord($p[$pos + 3]);
    $bots = ord($p[$pos + 4]);
    $pos += 9;
    if ($app === 2400) { // „The Ship“ schickt hier drei zusätzliche Bytes
        $pos += 3;
    }
    $version = $pos < strlen($p) ? (string) $str() : '';
    return bs_gm_result([
        'players' => max(0, $players - $bots),
        'max' => $max,
        'version' => bs_gm_text($version, 60),
        'map' => bs_gm_text($map, 80),
        'motd' => bs_gm_text($name, 200),
    ]);
}

function bs_gm_query_steam(string $host, int $port, float $timeout = 1.5): ?array
{
    $fp = @stream_socket_client('udp://' . bs_gm_host($host) . ':' . $port, $no, $err, $timeout);
    if (!$fp) {
        return null;
    }
    $req = "\xff\xff\xff\xffTSource Engine Query\0";
    $r = bs_gm_udp($fp, $req, $timeout);
    // Der Server verlangt meist erst eine Bestätigung („Challenge“), die man mitschickt
    for ($i = 0; $i < 2 && substr($r, 0, 5) === "\xff\xff\xff\xffA" && strlen($r) >= 9; $i++) {
        $r = bs_gm_udp($fp, $req . substr($r, 5, 4), $timeout);
    }
    fclose($fp);
    return bs_gm_a2s_parse($r);
}

/** Ausweichweg über die Server-Liste von Steam (braucht einen Steam-Web-API-Schlüssel) */
function bs_gm_steam_api(string $host, int $port, string $key): ?array
{
    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return null;
    }
    $d = bs_gm_json('https://api.steampowered.com/IGameServersService/GetServerList/v1/?' . http_build_query(['key' => $key, 'limit' => 50, 'filter' => '\\gameaddr\\' . $ip]));
    foreach (is_array($d['response']['servers'] ?? null) ? $d['response']['servers'] : [] as $s) {
        $q = (int) substr((string) strrchr((string) ($s['addr'] ?? ''), ':'), 1);
        if ($q === $port) {
            return bs_gm_result([
                'players' => max(0, (int) ($s['players'] ?? 0) - (int) ($s['bots'] ?? 0)),
                'max' => (int) ($s['max_players'] ?? 0),
                'version' => bs_gm_text($s['version'] ?? '', 60),
                'map' => bs_gm_text($s['map'] ?? '', 80),
                'motd' => bs_gm_text($s['name'] ?? '', 200),
                'via' => 'Steam',
            ]);
        }
    }
    return null;
}

/* ---------------------------------------------------------------------------
 * FiveM und RedM
 * ------------------------------------------------------------------------- */
function bs_gm_cfx_parse(array $d): ?array
{
    if (!isset($d['clients']) && !isset($d['hostname'])) {
        return null;
    }
    $map = bs_gm_text($d['mapname'] ?? '', 80);
    return bs_gm_result([
        'players' => max(0, (int) ($d['clients'] ?? 0)),
        'max' => max(0, (int) ($d['sv_maxclients'] ?? $d['svMaxclients'] ?? 0)),
        'map' => stripos($map, 'fivem') === 0 || stripos($map, 'redm') === 0 ? '' : $map,
        'motd' => bs_gm_text($d['hostname'] ?? '', 200),
    ]);
}

function bs_gm_query_cfx(array $s): ?array
{
    if (($s['cfx'] ?? '') !== '') {
        $d = bs_gm_json('https://servers-frontend.fivem.net/api/servers/single/' . rawurlencode($s['cfx']));
        $r = is_array($d['Data'] ?? null) ? bs_gm_cfx_parse($d['Data']) : null;
        return $r ? ['via' => 'Cfx.re'] + $r : null;
    }
    $d = bs_gm_json('http://' . bs_gm_host($s['host']) . ':' . ($s['port'] ?: 30120) . '/dynamic.json', [], null, 4);
    return $d ? bs_gm_cfx_parse($d) : null;
}

/* ---------------------------------------------------------------------------
 * Ausweichdienst mcstatus.io für Minecraft
 * ------------------------------------------------------------------------- */
function bs_gm_mcstatus_parse(array $d): ?array
{
    if (empty($d['online'])) {
        return null;
    }
    $names = [];
    foreach (is_array($d['players']['list'] ?? null) ? $d['players']['list'] : [] as $p) {
        $n = bs_gm_text($p['name_clean'] ?? '', 40);
        if (preg_match('/^[A-Za-z0-9_.*]{2,17}$/', $n) && count($names) < 50) {
            $names[] = $n;
        }
    }
    return bs_gm_result([
        'players' => max(0, (int) ($d['players']['online'] ?? 0)),
        'max' => max(0, (int) ($d['players']['max'] ?? 0)),
        'version' => bs_gm_text($d['version']['name_clean'] ?? $d['version']['name'] ?? '', 60),
        'motd' => bs_gm_text($d['motd']['clean'] ?? '', 200),
        'icon' => bs_gm_icon($d['icon'] ?? ''),
        'names' => $names,
        'via' => 'mcstatus.io',
    ]);
}

function bs_gm_mcstatus(string $kind, string $host, int $port): ?array
{
    $d = bs_gm_json('https://api.mcstatus.io/v2/status/' . $kind . '/' . rawurlencode(bs_gm_host($host) . ($port ? ':' . $port : '')) . '?timeout=4' . ($kind === 'java' ? '&query=false' : ''), [], null, 8);
    return $d ? bs_gm_mcstatus_parse($d) : null;
}

/**
 * Server abfragen, zuerst direkt und wenn das nicht klappt über den Ausweichweg.
 *
 * @param array $s     Server (game, host, port, qport, cfx)
 * @param array $opt   fallback (bool), steam_key, skip_direct (bool)
 */
function bs_gm_query(array $s, array $opt): ?array
{
    $def = bs_gm_games()[$s['game'] ?? ''] ?? null;
    if (!$def) {
        return null;
    }
    $direct = empty($opt['skip_direct']);
    $fallback = !empty($opt['fallback']);
    $host = (string) $s['host'];
    $port = (int) $s['port'];
    switch ($def[1]) {
        case 'java':
        case 'bedrock':
            $r = $direct ? ($def[1] === 'java' ? bs_gm_query_java($host, $port) : bs_gm_query_bedrock($host, $port)) : null;
            return $r ?? ($fallback ? bs_gm_mcstatus($def[1], $host, $port) : null);
        case 'cfx':
            return bs_gm_query_cfx($s);
        default:
            $qp = bs_gm_query_port($s);
            $r = $direct ? bs_gm_query_steam($host, $qp) : null;
            $key = (string) ($opt['steam_key'] ?? '');
            return $r ?? ($fallback && $key !== '' ? bs_gm_steam_api($host, $qp, $key) : null);
    }
}

/** Port für die Abfrage. Bei manchen Steam-Spielen ist er anders als der Port zum Spielen. */
function bs_gm_query_port(array $s): int
{
    $def = bs_gm_games()[$s['game']];
    if ((int) ($s['qport'] ?? 0) > 0) {
        return (int) $s['qport'];
    }
    $port = (int) $s['port'] ?: $def[2];
    if (!$def[3]) {
        return $port;
    }
    // Rust und Valheim: der Abfrage-Port liegt fest über dem Spiel-Port. ARK und DayZ: eigener Standard-Port.
    return in_array($s['game'], ['rust', 'valheim'], true) ? $port + ($def[3] - $def[2]) : $def[3];
}

/** Adresse „Jetzt verbinden“ für das jeweilige Spiel, leer wenn es keine gibt */
function bs_gm_join_url(array $s): string
{
    $def = bs_gm_games()[$s['game']] ?? null;
    if (!$def) {
        return '';
    }
    if ($def[1] === 'cfx') {
        return $s['cfx'] !== '' ? 'https://cfx.re/join/' . $s['cfx'] : ($s['game'] === 'fivem' ? 'fivem://connect/' . bs_gm_host($s['host']) . ':' . ($s['port'] ?: 30120) : '');
    }
    if ($def[1] === 'bedrock') {
        return 'minecraft://?addExternalServer=' . rawurlencode(str_replace('|', ' ', $s['name'])) . '|' . bs_gm_host($s['host']) . ':' . ($s['port'] ?: 19132);
    }
    return $def[1] === 'steam' ? 'steam://connect/' . bs_gm_host($s['host']) . ':' . ($s['port'] ?: $def[2]) : '';
}

/** Adresse zum Anzeigen und Kopieren */
function bs_gm_address(array $s): string
{
    if ($s['cfx'] !== '') {
        return 'cfx.re/join/' . $s['cfx'];
    }
    return bs_gm_host($s['host']) . ($s['port'] ? ':' . $s['port'] : '');
}
