<?php
/**
 * Gaming – Zwischenspeicher, Discord, Twitch und YouTube
 *
 * Alle Abfragen laufen über den eigenen Server. Der Browser der Besucher spricht nie direkt
 * mit Discord, Twitch, YouTube oder dem Spielserver.
 */
defined('CMS') or exit;

function bs_gm_dir(): string
{
    $dir = CMS_ROOT . '/data/gaming';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/** Zuletzt gespeicherten Stand lesen */
function bs_gm_read(string $key): ?array
{
    $d = json_decode((string) @file_get_contents(bs_gm_dir() . '/' . $key . '.json'), true);
    return is_array($d) ? $d : null;
}

/**
 * Stand aus dem Zwischenspeicher, bei Bedarf neu geholt. Es holt immer nur ein Aufruf neu,
 * alle anderen bekommen solange den alten Stand (oder null, wenn es noch keinen gibt).
 *
 * @param string   $sig  Prüfzeichen der Einstellungen: Ändern sie sich, gilt der alte Stand nicht mehr
 * @param callable $load fn(?array $alt): array
 */
function bs_gm_cached(string $key, string $sig, int $ttl, callable $load, bool $force = false): ?array
{
    $old = bs_gm_read($key);
    if ($old !== null && ($old['sig'] ?? '') !== $sig) {
        $old = null;
    }
    if (!$force && $old !== null && time() - (int) ($old['time'] ?? 0) < (int) ($old['ttl'] ?? $ttl)) {
        return $old;
    }
    $file = bs_gm_dir() . '/' . $key . '.json';
    $lock = @fopen($file . '.lock', 'c');
    if (!$lock) {
        return $old;
    }
    if (!flock($lock, $force ? LOCK_EX : LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return $old;
    }
    try {
        // Vielleicht war ein anderer Aufruf gerade fertig
        $now = $force ? null : bs_gm_read($key);
        if ($now !== null && ($now['sig'] ?? '') === $sig && time() - (int) ($now['time'] ?? 0) < (int) ($now['ttl'] ?? $ttl)) {
            return $now;
        }
        $new = $load($old) + ['sig' => $sig, 'time' => time(), 'ttl' => $ttl];
        $json = json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $json) !== false) {
            @rename($tmp, $file);
        }
        return $new;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/* ---------------------------------------------------------------------------
 * Server
 * ------------------------------------------------------------------------- */
function bs_gm_server_state(array $s, bool $force = false): ?array
{
    $mode = bs_gm_opt('mode');
    $steamKey = bs_gm_opt('steam_key');
    $sig = md5(json_encode([$s['game'], $s['host'], $s['port'], $s['qport'], $s['cfx'], $mode, $steamKey !== '']));
    return bs_gm_cached('server-' . $s['id'], $sig, 60, function (?array $old) use ($s, $mode, $steamKey, $force) {
        // Klappt der direkte Weg nicht, der Ausweichweg aber schon, sperrt der Webhoster wohl die Verbindung.
        // Dann eine Stunde lang gleich den Ausweichweg nehmen, das geht schneller.
        $skip = $mode === 'service' || (!$force && $mode === 'auto' && (int) ($old['blocked'] ?? 0) > time() - 3600);
        $r = bs_gm_query($s, ['fallback' => $mode !== 'direct', 'steam_key' => $steamKey, 'skip_direct' => $skip]);
        $blocked = 0;
        if ($r && !in_array($r['via'], ['direkt', 'Cfx.re'], true)) {
            $blocked = $skip ? (int) ($old['blocked'] ?? 0) : time();
        }
        return ['res' => $r, 'last_ok' => $r ? time() : (int) ($old['last_ok'] ?? 0), 'blocked' => $blocked];
    }, $force);
}

/** Was der Browser über einen Server erfährt */
function bs_gm_server_public(array $s, ?array $st): array
{
    if ($st === null) {
        return ['status' => 'pending'];
    }
    $r = $st['res'] ?? null;
    if (!is_array($r)) {
        // Noch nie erreicht: vermutlich falsche Adresse oder gesperrte Verbindung. Dann nicht „offline“ behaupten.
        return ['status' => (int) ($st['last_ok'] ?? 0) > 0 ? 'offline' : 'unknown', 'time' => (int) $st['time']];
    }
    return ['status' => 'online', 'players' => $r['players'], 'max' => $r['max'], 'version' => $r['version'], 'map' => $r['map'], 'motd' => $r['motd'],
        'icon' => $r['icon'], 'names' => $s['names'] ? $r['names'] : [], 'time' => (int) $st['time']];
}

/* ---------------------------------------------------------------------------
 * Discord
 * ------------------------------------------------------------------------- */

/** Einladungs-Code aus „discord.gg/abc“ oder „https://discord.com/invite/abc“ */
function bs_gm_discord_code(string $s): string
{
    return preg_match('~^(?:https?://)?(?:www\.)?(?:discord\.gg|discord(?:app)?\.com/invite)/([A-Za-z0-9\-]{2,64})/?$~i', trim($s), $m) ? $m[1] : '';
}

function bs_gm_discord_state(bool $force = false): ?array
{
    $id = bs_gm_opt('discord_id');
    $code = bs_gm_discord_code(bs_gm_opt('discord_invite'));
    if ($id === '' && $code === '') {
        return null;
    }
    return bs_gm_cached('discord', md5($id . '|' . $code), 120, function () use ($id, $code) {
        $out = ['name' => '', 'online' => null, 'total' => null, 'members' => [], 'channels' => [], 'invite' => '', 'widget' => 'aus'];
        if ($code !== '') {
            $d = bs_gm_json('https://discord.com/api/v10/invites/' . rawurlencode($code) . '?with_counts=true');
            if ($d) {
                $out['name'] = bs_gm_text($d['guild']['name'] ?? '', 100);
                $out['total'] = isset($d['approximate_member_count']) ? (int) $d['approximate_member_count'] : null;
                $out['online'] = isset($d['approximate_presence_count']) ? (int) $d['approximate_presence_count'] : null;
                $out['invite'] = 'ok';
            }
        }
        if ($id !== '') {
            [$status, $body] = bs_gm_http('https://discord.com/api/v10/guilds/' . rawurlencode($id) . '/widget.json');
            $d = $status === 200 ? json_decode($body, true) : null;
            $out['widget'] = is_array($d) ? 'ok' : ($status === 403 ? 'gesperrt' : ($status === 404 ? 'unbekannt' : 'fehler'));
            if (is_array($d)) {
                $out['name'] = bs_gm_text($d['name'] ?? '', 100) ?: $out['name'];
                $out['online'] = (int) ($d['presence_count'] ?? $out['online'] ?? 0);
                $rooms = [];
                foreach (is_array($d['channels'] ?? null) ? $d['channels'] : [] as $c) {
                    $rooms[(string) ($c['id'] ?? '')] = ['name' => bs_gm_text($c['name'] ?? '', 80), 'pos' => (int) ($c['position'] ?? 0), 'members' => []];
                }
                foreach (is_array($d['members'] ?? null) ? $d['members'] : [] as $m) {
                    $name = bs_gm_text($m['username'] ?? '', 60);
                    if ($name === '') {
                        continue;
                    }
                    $out['members'][] = ['name' => $name, 'status' => in_array($m['status'] ?? '', ['online', 'idle', 'dnd'], true) ? $m['status'] : 'online', 'game' => bs_gm_text($m['game']['name'] ?? '', 80)];
                    $room = (string) ($m['channel_id'] ?? '');
                    if ($room !== '' && isset($rooms[$room])) {
                        $rooms[$room]['members'][] = $name;
                    }
                }
                usort($rooms, fn ($a, $b) => $a['pos'] <=> $b['pos']);
                $out['channels'] = array_map(fn ($c) => ['name' => $c['name'], 'members' => $c['members']], array_slice($rooms, 0, 30));
            }
        }
        return $out;
    }, $force);
}

/* ---------------------------------------------------------------------------
 * Twitch und YouTube
 * ------------------------------------------------------------------------- */

/** Kanal aus Name oder Link: „twitch:name“, „youtube:@handle“ oder „youtube:UC…“. Leer, wenn nicht erkannt */
function bs_gm_channel(string $s, string $platform = ''): string
{
    $s = trim($s);
    if (preg_match('~^(?:https?://)?(?:www\.|m\.)?twitch\.tv/([A-Za-z0-9_]{3,25})(?:[/?#].*)?$~i', $s, $m)) {
        return 'twitch:' . strtolower($m[1]);
    }
    if (preg_match('~^(?:https?://)?(?:www\.|m\.)?youtube\.com/(?:channel/(UC[A-Za-z0-9_\-]{22})|(@[\p{L}\p{N}._\-·]{3,60}))(?:[/?#].*)?$~iu', rawurldecode($s), $m)) {
        return 'youtube:' . ($m[1] !== '' ? $m[1] : $m[2]);
    }
    if ($platform === 'twitch' && preg_match('/^@?([A-Za-z0-9_]{3,25})$/', $s, $m)) {
        return 'twitch:' . strtolower($m[1]);
    }
    if ($platform === 'youtube') {
        if (preg_match('/^UC[A-Za-z0-9_\-]{22}$/', $s)) {
            return 'youtube:' . $s;
        }
        if (preg_match('/^@?([\p{L}\p{N}._\-·]{3,60})$/u', $s, $m)) {
            return 'youtube:@' . $m[1];
        }
    }
    return '';
}

function bs_gm_channel_url(string $ch): string
{
    [$p, $name] = explode(':', $ch, 2);
    if ($p === 'twitch') {
        return 'https://www.twitch.tv/' . $name;
    }
    return 'https://www.youtube.com/' . ($name[0] === '@' ? '@' . rawurlencode(substr($name, 1)) : 'channel/' . $name);
}

/** Alle Kanäle: aus dem Team und aus „Weitere Kanäle“. Kanal => [Name, Foto] */
function bs_gm_channels(): array
{
    $out = [];
    foreach (bs_gm_members(true) as $m) {
        foreach (['twitch', 'youtube'] as $p) {
            if ($m[$p] !== '' && !isset($out[$m[$p]])) {
                $out[$m[$p]] = ['name' => $m['name'], 'photo' => $m['photo']];
            }
        }
    }
    foreach (preg_split('/\R/', bs_gm_opt('channels')) ?: [] as $line) {
        [$link, $name] = array_map('trim', explode('|', $line, 2)) + ['', ''];
        $ch = bs_gm_channel($link);
        if ($ch !== '' && !isset($out[$ch])) {
            $out[$ch] = ['name' => $name !== '' ? $name : ltrim(explode(':', $ch, 2)[1], '@'), 'photo' => ''];
        }
    }
    return $out;
}

function bs_gm_twitch_token(bool $renew = false): string
{
    $id = bs_gm_opt('twitch_id');
    $secret = bs_gm_opt('twitch_secret');
    $sig = md5($id . '|' . $secret);
    $t = json_decode((string) setting('gaming_twitch_token', ''), true);
    if (!$renew && is_array($t) && ($t['sig'] ?? '') === $sig && (int) $t['until'] > time() + 300) {
        return (string) $t['token'];
    }
    $d = bs_gm_json('https://id.twitch.tv/oauth2/token', [], http_build_query(['client_id' => $id, 'client_secret' => $secret, 'grant_type' => 'client_credentials']));
    if (empty($d['access_token'])) {
        return '';
    }
    set_setting('gaming_twitch_token', json_encode(['sig' => $sig, 'token' => (string) $d['access_token'], 'until' => time() + (int) ($d['expires_in'] ?? 3600)]));
    return (string) $d['access_token'];
}

/** @return array{live:array,error:string} */
function bs_gm_twitch_live(array $logins): array
{
    $token = bs_gm_twitch_token();
    if ($token === '') {
        return ['live' => [], 'error' => 'Twitch hat die Zugangsdaten abgelehnt oder ist nicht erreichbar.'];
    }
    $live = [];
    foreach (array_chunk($logins, 100) as $chunk) {
        $url = 'https://api.twitch.tv/helix/streams?first=100&' . implode('&', array_map(fn ($l) => 'user_login=' . rawurlencode($l), $chunk));
        for ($try = 0; $try < 2; $try++) {
            [$code, $body] = bs_gm_http($url, ['Authorization: Bearer ' . $token, 'Client-Id: ' . bs_gm_opt('twitch_id')]);
            if ($code !== 401 || $try) {
                break;
            }
            $token = bs_gm_twitch_token(true);
        }
        $d = $code === 200 ? json_decode($body, true) : null;
        if (!is_array($d)) {
            return ['live' => $live, 'error' => 'Twitch antwortet gerade nicht richtig (Code ' . $code . ').'];
        }
        foreach ($d['data'] ?? [] as $s) {
            if (($s['type'] ?? '') !== 'live') {
                continue;
            }
            $live['twitch:' . strtolower((string) $s['user_login'])] = ['title' => bs_gm_text($s['title'] ?? '', 160), 'game' => bs_gm_text($s['game_name'] ?? '', 80),
                'viewers' => (int) ($s['viewer_count'] ?? 0), 'since' => (int) strtotime((string) ($s['started_at'] ?? '')), 'embed' => strtolower((string) $s['user_login'])];
        }
    }
    return ['live' => $live, 'error' => ''];
}

/** @return array{live:array,error:string} */
function bs_gm_youtube_live(array $names): array
{
    $key = bs_gm_opt('yt_key');
    $api = 'https://www.googleapis.com/youtube/v3/';
    $error = '';
    $ids = json_decode((string) setting('gaming_yt_ids', ''), true);
    $ids = is_array($ids) ? $ids : [];
    $changed = false;
    $videos = [];
    foreach ($names as $n) {
        // @name einmalig in die feste Kanal-Nummer übersetzen
        $id = $n[0] === '@' ? (string) ($ids[$n] ?? '') : $n;
        if ($id === '') {
            [$code, $body] = bs_gm_http($api . 'channels?' . http_build_query(['part' => 'id', 'forHandle' => $n, 'key' => $key]));
            $d = json_decode($body, true);
            if ($code !== 200) {
                return ['live' => [], 'error' => $code === 0 ? 'YouTube ist nicht erreichbar.' : 'YouTube hat den Schlüssel abgelehnt oder das Tageslimit ist erreicht (Code ' . $code . ').'];
            }
            $id = (string) ($d['items'][0]['id'] ?? '');
            if (!preg_match('/^UC[A-Za-z0-9_\-]{22}$/', $id)) {
                $error = 'Den YouTube-Kanal „' . $n . '“ gibt es nicht.';
                continue;
            }
            $ids[$n] = $id;
            $changed = true;
        }
        // Die Liste „Uploads“ eines Kanals enthält auch laufende Livestreams
        [$code, $body] = bs_gm_http($api . 'playlistItems?' . http_build_query(['part' => 'contentDetails', 'playlistId' => 'UU' . substr($id, 2), 'maxResults' => 10, 'key' => $key]));
        if ($code === 404) {
            continue; // noch keine Videos
        }
        if ($code !== 200) {
            $error = $code === 0 ? 'YouTube ist nicht erreichbar.' : 'YouTube hat den Schlüssel abgelehnt oder das Tageslimit ist erreicht (Code ' . $code . ').';
            break;
        }
        foreach (json_decode($body, true)['items'] ?? [] as $it) {
            $v = (string) ($it['contentDetails']['videoId'] ?? '');
            if (preg_match('/^[A-Za-z0-9_\-]{11}$/', $v)) {
                $videos[$v] = 'youtube:' . $n;
            }
        }
    }
    if ($changed) {
        set_setting('gaming_yt_ids', json_encode($ids, JSON_UNESCAPED_UNICODE));
    }
    $live = [];
    foreach (array_chunk(array_keys($videos), 50) as $chunk) {
        $d = bs_gm_json($api . 'videos?' . http_build_query(['part' => 'snippet,liveStreamingDetails', 'id' => implode(',', $chunk), 'key' => $key]));
        foreach ($d['items'] ?? [] as $it) {
            if (($it['snippet']['liveBroadcastContent'] ?? '') !== 'live') {
                continue;
            }
            $live[$videos[$it['id']]] = ['title' => bs_gm_text($it['snippet']['title'] ?? '', 160), 'game' => '',
                'viewers' => isset($it['liveStreamingDetails']['concurrentViewers']) ? (int) $it['liveStreamingDetails']['concurrentViewers'] : null,
                'since' => (int) strtotime((string) ($it['liveStreamingDetails']['actualStartTime'] ?? '')), 'embed' => (string) $it['id']];
        }
    }
    return ['live' => $live, 'error' => $error];
}

/** Abstand der YouTube-Abfragen: so gewählt, dass das kostenlose Tageslimit (10.000 Einheiten) nie erreicht wird */
function bs_gm_youtube_interval(int $channels): int
{
    $units = $channels + (int) ceil($channels * 10 / 50);
    return max(300, (int) ceil($units * 86400 / 8000));
}

/** Wer ist gerade live? Kanal => Angaben */
function bs_gm_live(bool $force = false): array
{
    $tw = [];
    $yt = [];
    foreach (array_keys(bs_gm_channels()) as $ch) {
        [$p, $n] = explode(':', $ch, 2);
        $p === 'twitch' ? $tw[] = $n : $yt[] = $n;
    }
    $live = [];
    if ($tw && bs_gm_opt('twitch_id') !== '' && bs_gm_opt('twitch_secret') !== '') {
        $st = bs_gm_cached('twitch', md5(json_encode([$tw, bs_gm_opt('twitch_id'), bs_gm_opt('twitch_secret')])), 120, fn () => bs_gm_twitch_live($tw), $force);
        $live += $st['live'] ?? [];
    }
    if ($yt && bs_gm_opt('yt_key') !== '') {
        $st = bs_gm_cached('youtube', md5(json_encode([$yt, bs_gm_opt('yt_key')])), bs_gm_youtube_interval(count($yt)), fn () => bs_gm_youtube_live($yt), $force);
        $live += $st['live'] ?? [];
    }
    return $live;
}
