<?php
/**
 * Plugin Name: Gaming
 * Description: Alles für Clans, Communities und Spielserver: Live-Status für Minecraft, FiveM und Steam-Spiele wie CS2 oder Rust, Discord-Anzeige mit Beitreten-Knopf, Team-Seite mit Rang und Rolle, und wer gerade auf Twitch oder YouTube live ist.
 * Version: 1.0
 * Author: Baustein CMS
 * Requires CMS: 1.2.6
 */
defined('CMS') or exit;

require_once __DIR__ . '/inc/query.php';
require_once __DIR__ . '/inc/live.php';

/* ---------------------------------------------------------------------------
 * Datenbank und Einstellungen
 * ------------------------------------------------------------------------- */
function bs_gm_install(): void
{
    if (setting('gaming_db', '') === '1') {
        return;
    }
    $my = db_driver() === 'mysql';
    $id = $my ? 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $my ? 'INT' : 'INTEGER';
    $s = fn (int $n): string => $my ? 'VARCHAR(' . $n . ')' : 'TEXT';
    $dt = $my ? 'DATETIME' : 'TEXT';
    $end = $my ? ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ')';
    db()->exec(sql("CREATE TABLE IF NOT EXISTS {gm_members} ($id, name {$s(80)} NOT NULL, clan_rank {$s(60)} NOT NULL DEFAULT '', game {$s(80)} NOT NULL DEFAULT '', "
        . "role {$s(80)} NOT NULL DEFAULT '', about TEXT NULL, photo {$s(500)} NOT NULL DEFAULT '', twitch {$s(80)} NOT NULL DEFAULT '', youtube {$s(120)} NOT NULL DEFAULT '', "
        . "discord {$s(60)} NOT NULL DEFAULT '', steam {$s(300)} NOT NULL DEFAULT '', website {$s(300)} NOT NULL DEFAULT '', sort $int NOT NULL DEFAULT 0, active $int NOT NULL DEFAULT 1, created_at $dt NOT NULL$end"));
    set_setting('gaming_db', '1');
}

function bs_gm_opt(string $k): string
{
    $def = ['mode' => 'auto', 'steam_key' => '', 'discord_id' => '', 'discord_invite' => '', 'twitch_id' => '', 'twitch_secret' => '', 'yt_key' => '', 'channels' => ''];
    $o = json_decode((string) setting('gaming_opts', ''), true);
    return (string) ((is_array($o) ? $o : [])[$k] ?? $def[$k] ?? '');
}

function bs_gm_save_opts(array $new): void
{
    $o = json_decode((string) setting('gaming_opts', ''), true);
    set_setting('gaming_opts', json_encode($new + (is_array($o) ? $o : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/** Eingetragene Server, nach Kennung */
function bs_gm_servers(bool $activeOnly = false): array
{
    $list = json_decode((string) setting('gaming_servers', ''), true);
    $out = [];
    foreach (is_array($list) ? $list : [] as $s) {
        if (!is_array($s) || !preg_match('/^s\d+$/', (string) ($s['id'] ?? '')) || !isset(bs_gm_games()[$s['game'] ?? ''])) {
            continue;
        }
        $s += ['name' => '', 'host' => '', 'port' => 0, 'qport' => 0, 'cfx' => '', 'text' => '', 'names' => false, 'show_address' => true, 'active' => true];
        if (!$activeOnly || $s['active']) {
            $out[$s['id']] = $s;
        }
    }
    return $out;
}

function bs_gm_save_servers(array $list): void
{
    set_setting('gaming_servers', json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function bs_gm_members(bool $activeOnly = false): array
{
    bs_gm_install();
    return q_all('SELECT * FROM {gm_members}' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, name, id');
}

/* ---------------------------------------------------------------------------
 * Adressen für den Browser: /gaming/server/s1, /gaming/discord, /gaming/live (Antwort als JSON)
 * ------------------------------------------------------------------------- */
add_filter('custom_route', function ($handled, $route) {
    if ($handled || !preg_match('~^gaming/(server/(s\d+)|discord|live)$~', (string) $route, $m)) {
        return $handled;
    }
    $GLOBALS['BS_NO_CACHE'] = true;
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    // Während der Abfrage sollen andere Seiten desselben Besuchers nicht warten müssen
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (isset($m[2]) && $m[2] !== '') {
        $s = bs_gm_servers(true)[$m[2]] ?? null;
        if (!$s) {
            json_response(['error' => 'Unbekannter Server'], 404);
        }
        json_response(bs_gm_server_public($s, bs_gm_server_state($s)));
    }
    if ($m[1] === 'discord') {
        $d = bs_gm_discord_state();
        json_response($d === null ? ['status' => 'pending'] : ['status' => $d['online'] === null ? 'unknown' : 'ok', 'name' => $d['name'], 'online' => $d['online'], 'total' => $d['total'],
            'members' => $d['members'], 'channels' => $d['channels']]);
    }
    json_response(['live' => (object) bs_gm_live()]);
});

/* ---------------------------------------------------------------------------
 * Blöcke
 * ------------------------------------------------------------------------- */
function bs_gm_assets(): string
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;
    $dir = base_path() . '/plugins/gaming';
    return '<link rel="stylesheet" href="' . e($dir . '/gaming.css?v=' . @filemtime(__DIR__ . '/gaming.css')) . '">'
        . '<script src="' . e($dir . '/gaming.js?v=' . @filemtime(__DIR__ . '/gaming.js')) . '" defer></script>';
}

function bs_gm_svg(string $paths): string
{
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
}

/** Hinweis im Editor und für angemeldete Benutzer, wenn noch etwas fehlt */
function bs_gm_hint(string $text, string $tab): string
{
    if (!is_logged_in()) {
        return '';
    }
    return '<p class="gm-hint">' . e($text) . ' <a href="' . e(admin_url('plugin', ['slug' => 'gaming', 'tab' => $tab])) . '">Jetzt einrichten</a> (nur für dich sichtbar)</p>';
}

function bs_gm_initials(string $name): string
{
    $w = preg_split('/[\s_\-.]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $i = mb_safe_substr($w[0] ?? '?', 1) . (isset($w[1]) ? mb_safe_substr($w[1], 1) : '');
    return function_exists('mb_strtoupper') ? mb_strtoupper($i) : strtoupper($i);
}

register_block('gaming_server', [
    'label' => 'Server-Status',
    'icon' => bs_gm_svg('<rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01M11 7.5h6M11 16.5h6"/>'),
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Zeigt live, ob dein Spielserver online ist und wie viele spielen',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Unsere Server', 'summary' => true],
        ['name' => 'server', 'type' => 'select', 'label' => 'Welcher Server?', 'default' => '', 'half' => true,
            'options' => function () {
                return ['' => 'Alle Server'] + array_map(fn ($s) => $s['name'], bs_gm_servers());
            }, 'help' => 'Server trägst du unter „Gaming“ → „Server“ ein.'],
        ['name' => 'layout', 'type' => 'select', 'label' => 'Darstellung', 'default' => 'cards', 'half' => true, 'options' => ['cards' => 'Karten', 'list' => 'Liste (kompakt)']],
        ['name' => 'motd', 'type' => 'checkbox', 'label' => 'Begrüßungstext des Servers anzeigen', 'default' => true, 'half' => true],
        ['name' => 'details', 'type' => 'checkbox', 'label' => 'Version und Karte anzeigen', 'default' => true, 'half' => true],
    ],
    'render' => 'bs_gm_render_server',
]);

function bs_gm_render_server(array $d): string
{
    $servers = bs_gm_servers(true);
    $one = (string) bd($d, 'server');
    if ($one !== '') {
        $servers = isset($servers[$one]) ? [$servers[$one]] : [];
    }
    $title = trim((string) bd($d, 'title'));
    $h = bs_gm_assets() . '<div class="gm">' . ($title !== '' ? '<h2 class="gm-title">' . e($title) . '</h2>' : '');
    if (!$servers) {
        $hint = bs_gm_hint('Hier erscheint der Status deiner Server.', 'server');
        return $hint === '' ? '' : $h . $hint . '</div>';
    }
    $layout = bd_choice($d, 'layout', ['cards', 'list'], 'cards');
    $h .= '<ul class="gm-servers is-' . $layout . '">';
    foreach ($servers as $s) {
        $game = bs_gm_games()[$s['game']][0];
        $addr = bs_gm_address($s);
        $join = $s['show_address'] ? bs_gm_join_url($s) : '';
        $h .= '<li class="gm-server" data-gm-server="' . e(url('gaming/server/' . $s['id'])) . '">'
            . '<div class="gm-s-head"><span class="gm-s-icon" data-f="icon" aria-hidden="true">' . e(bs_gm_initials($s['name'])) . '</span>'
            . '<div class="gm-s-name"><h3>' . e($s['name']) . '</h3><p>' . e($s['game'] === 'steam' ? 'Spielserver' : $game) . '</p></div>'
            . '<span class="gm-pill" data-f="status" role="status">Wird geprüft …</span></div>';
        if ($s['text'] !== '' && $layout === 'cards') {
            $h .= '<p class="gm-s-text">' . nl2br(e($s['text'])) . '</p>';
        }
        if (bd_bool($d, 'motd', true) && $layout === 'cards') {
            $h .= '<p class="gm-s-motd" data-f="motd" hidden></p>';
        }
        $h .= '<div class="gm-s-players" data-f="players" hidden><span class="gm-s-count"><strong data-f="now"></strong> <span data-f="max"></span></span><span class="gm-bar" aria-hidden="true"><span data-f="bar"></span></span></div>';
        if (bd_bool($d, 'details', true)) {
            $h .= '<p class="gm-s-meta"><span data-f="version" hidden></span><span data-f="map" hidden></span></p>';
        }
        if ($s['names'] && $layout === 'cards') {
            $h .= '<p class="gm-s-names" data-f="names" hidden></p>';
        }
        if ($s['show_address']) {
            $h .= '<div class="gm-s-actions"><button type="button" class="gm-copy" data-gm-copy="' . e($addr) . '"><code>' . e($addr) . '</code><span>Kopieren</span></button>'
                . ($join !== '' ? '<a class="btn btn-primary gm-join" href="' . e($join) . '"' . (strpos($join, 'https://') === 0 ? ' target="_blank" rel="noopener noreferrer"' : ' rel="nofollow"') . '>Verbinden</a>' : '') . '</div>';
        }
        $h .= '</li>';
    }
    return $h . '</ul></div>';
}

register_block('gaming_discord', [
    'label' => 'Discord',
    'icon' => bs_gm_svg('<path d="M7.5 6.5C10.4 5.3 13.6 5.3 16.5 6.5c2 2.9 3 6.2 2.7 9.7-1.3 1-2.7 1.6-4.2 2l-.9-1.7M9.9 16.5 9 18.2c-1.5-.4-2.9-1-4.2-2C4.5 12.7 5.5 9.4 7.5 6.5zM7.8 15.8c2.7 1.2 5.7 1.2 8.4 0"/><circle cx="9.5" cy="12" r=".9"/><circle cx="14.5" cy="12" r=".9"/>'),
    'category' => 'plugins',
    'width' => 'narrow',
    'description' => 'Wer ist gerade auf deinem Discord online? Mit Beitreten-Knopf',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (leer = Name deines Discord-Servers)', 'summary' => true],
        ['name' => 'text', 'type' => 'textarea', 'label' => 'Text (optional)', 'default' => 'Komm auf unseren Discord, lern die anderen kennen und finde Mitspieler.', 'rows' => 2],
        ['name' => 'button', 'type' => 'text', 'label' => 'Text auf dem Knopf', 'default' => 'Discord beitreten', 'half' => true],
        ['name' => 'members', 'type' => 'checkbox', 'label' => 'Namen der Mitglieder zeigen, die online sind', 'default' => false],
        ['name' => 'channels', 'type' => 'checkbox', 'label' => 'Sprachkanäle zeigen', 'default' => false,
            'help' => 'Namen und Sprachkanäle brauchen die Server-ID und das eingeschaltete Server-Widget in Discord (siehe „Gaming“ → „Discord“).'],
    ],
    'render' => function (array $d) {
        $code = bs_gm_discord_code(bs_gm_opt('discord_invite'));
        if ($code === '' && bs_gm_opt('discord_id') === '') {
            return ($hint = bs_gm_hint('Hier erscheint dein Discord.', 'discord')) === '' ? '' : bs_gm_assets() . '<div class="gm">' . $hint . '</div>';
        }
        $title = trim((string) bd($d, 'title'));
        $text = trim((string) bd($d, 'text'));
        $h = bs_gm_assets() . '<div class="gm gm-discord" data-gm-discord="' . e(url('gaming/discord')) . '">'
            . '<div class="gm-d-head"><span class="gm-d-logo" aria-hidden="true">' . bs_gm_svg('<path d="M7.5 6.5C10.4 5.3 13.6 5.3 16.5 6.5c2 2.9 3 6.2 2.7 9.7-1.3 1-2.7 1.6-4.2 2l-.9-1.7M9.9 16.5 9 18.2c-1.5-.4-2.9-1-4.2-2C4.5 12.7 5.5 9.4 7.5 6.5zM7.8 15.8c2.7 1.2 5.7 1.2 8.4 0"/><circle cx="9.5" cy="12" r=".9"/><circle cx="14.5" cy="12" r=".9"/>') . '</span>'
            . '<div><h2 class="gm-title"' . ($title === '' ? ' data-f="name"' : '') . '>' . e($title !== '' ? $title : 'Discord') . '</h2><p class="gm-d-count" data-f="count" role="status" hidden></p></div></div>';
        if ($text !== '') {
            $h .= '<p class="gm-d-text">' . nl2br(e($text)) . '</p>';
        }
        if (bd_bool($d, 'channels')) {
            $h .= '<ul class="gm-d-rooms" data-f="rooms" hidden></ul>';
        }
        if (bd_bool($d, 'members')) {
            $h .= '<ul class="gm-d-members" data-f="members" hidden></ul>';
        }
        if ($code !== '') {
            $h .= '<p class="gm-d-join"><a class="btn btn-primary"' . link_attrs('https://discord.gg/' . $code, true) . '>' . e(trim((string) bd($d, 'button')) ?: 'Discord beitreten') . '</a></p>';
        }
        return $h . '</div>';
    },
]);

register_block('gaming_team', [
    'label' => 'Clan / Team',
    'icon' => bs_gm_svg('<circle cx="9" cy="8" r="3.2"/><path d="M3 19c.4-3.3 2.8-5 6-5s5.6 1.7 6 5"/><path d="M15.5 5.2a3 3 0 0 1 0 5.6M17.5 14.3c2 .6 3.2 2.2 3.5 4.7"/>'),
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Mitglieder mit Rang, Spiel, Rolle und Links',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Unser Team', 'summary' => true],
        ['name' => 'group', 'type' => 'select', 'label' => 'Gruppieren nach', 'default' => 'none', 'half' => true, 'options' => ['none' => 'Nicht gruppieren', 'clan_rank' => 'Rang', 'game' => 'Spiel']],
        ['name' => 'game', 'type' => 'select', 'label' => 'Nur dieses Spiel', 'default' => '', 'half' => true,
            'options' => function () {
                $o = ['' => 'Alle Spiele'];
                foreach (bs_gm_members(true) as $m) {
                    if ($m['game'] !== '') {
                        $o[$m['game']] = $m['game'];
                    }
                }
                return $o;
            }],
        ['name' => 'cols', 'type' => 'select', 'label' => 'Spalten', 'default' => '4', 'half' => true, 'options' => ['2' => '2', '3' => '3', '4' => '4']],
        ['name' => 'about', 'type' => 'checkbox', 'label' => 'Kurztext anzeigen', 'default' => true, 'half' => true],
    ],
    'render' => 'bs_gm_render_team',
]);

function bs_gm_render_team(array $d): string
{
    $game = (string) bd($d, 'game');
    $members = array_filter(bs_gm_members(true), fn ($m) => $game === '' || $m['game'] === $game);
    $title = trim((string) bd($d, 'title'));
    $h = bs_gm_assets() . '<div class="gm"' . (bs_gm_streams_ready() ? ' data-gm-live="' . e(url('gaming/live')) . '"' : '') . '>' . ($title !== '' ? '<h2 class="gm-title">' . e($title) . '</h2>' : '');
    if (!$members) {
        $hint = bs_gm_hint('Hier erscheinen deine Mitglieder.', 'team');
        return $hint === '' ? '' : $h . $hint . '</div>';
    }
    $by = bd_choice($d, 'group', ['none', 'clan_rank', 'game'], 'none');
    $groups = [];
    foreach ($members as $m) {
        $groups[$by === 'none' ? '' : ($m[$by] !== '' ? $m[$by] : 'Weitere')][] = $m;
    }
    $cols = bd_choice($d, 'cols', ['2', '3', '4'], '4');
    foreach ($groups as $label => $list) {
        if ((string) $label !== '') {
            $h .= '<h3 class="gm-group">' . e($label) . '</h3>';
        }
        $h .= '<ul class="gm-team cols-' . $cols . '">';
        foreach ($list as $m) {
            $photo = $m['photo'] !== '' ? img_tag(['src' => $m['photo'], 'alt' => '', 'w' => 0, 'h' => 0], '', '', true, '96px') : e(bs_gm_initials($m['name']));
            $sub = array_filter([$by === 'game' || $game !== '' ? '' : $m['game'], $m['role']], 'strlen');
            $h .= '<li class="gm-member"><span class="gm-avatar">' . $photo . '</span>'
                . '<strong class="gm-m-name">' . e($m['name']) . '</strong>'
                . ($m['clan_rank'] !== '' && $by !== 'clan_rank' ? '<span class="gm-rank">' . e($m['clan_rank']) . '</span>' : '')
                . ($sub ? '<span class="gm-m-sub">' . e(implode(' · ', $sub)) . '</span>' : '');
            foreach (['twitch', 'youtube'] as $p) {
                if ($m[$p] !== '') {
                    $h .= '<a class="gm-livebadge" data-gm-ch="' . e($m[$p]) . '"' . link_attrs(bs_gm_channel_url($m[$p]), true) . ' hidden>Live auf ' . ($p === 'twitch' ? 'Twitch' : 'YouTube') . '</a>';
                }
            }
            if (bd_bool($d, 'about', true) && trim((string) $m['about']) !== '') {
                $h .= '<p class="gm-m-about">' . nl2br(e(trim((string) $m['about']))) . '</p>';
            }
            $links = '';
            foreach (['twitch' => 'Twitch', 'youtube' => 'YouTube', 'steam' => 'Steam', 'website' => 'Website'] as $k => $label2) {
                if ($m[$k] === '') {
                    continue;
                }
                $href = in_array($k, ['twitch', 'youtube'], true) ? bs_gm_channel_url($m[$k]) : resolve_link($m[$k]);
                $links .= '<a' . link_attrs($href, true) . ' aria-label="' . e($label2 . ' von ' . $m['name']) . '">' . $label2 . '</a>';
            }
            if ($m['discord'] !== '') {
                $links .= '<span title="Discord-Name">' . e($m['discord']) . '</span>';
            }
            $h .= ($links !== '' ? '<p class="gm-m-links">' . $links . '</p>' : '') . '</li>';
        }
        $h .= '</ul>';
    }
    return $h . '</div>';
}

/** Ist mindestens eine der beiden Live-Abfragen eingerichtet? */
function bs_gm_streams_ready(): bool
{
    return (bs_gm_opt('twitch_id') !== '' && bs_gm_opt('twitch_secret') !== '') || bs_gm_opt('yt_key') !== '';
}

register_block('gaming_live', [
    'label' => 'Twitch & YouTube live',
    'icon' => bs_gm_svg('<rect x="3" y="6" width="18" height="12" rx="2"/><path d="m10.5 9.5 4 2.5-4 2.5z"/><path d="M8 21h8M8 3l4 3 4-3"/>'),
    'category' => 'plugins',
    'width' => 'wide',
    'description' => 'Wer aus deinem Team streamt gerade?',
    'fields' => [
        ['name' => 'title', 'type' => 'text', 'label' => 'Überschrift (optional)', 'default' => 'Jetzt live', 'summary' => true],
        ['name' => 'offline', 'type' => 'checkbox', 'label' => 'Auch Kanäle zeigen, die gerade nicht live sind', 'default' => true, 'half' => true],
        ['name' => 'player', 'type' => 'checkbox', 'label' => 'Stream direkt auf der Website ansehen (lädt erst nach Klick)', 'default' => true, 'half' => true],
        ['name' => 'empty', 'type' => 'text', 'label' => 'Text, wenn niemand live ist', 'default' => 'Gerade ist niemand live. Schau später wieder vorbei!'],
    ],
    'render' => function (array $d) {
        $channels = bs_gm_channels();
        $title = trim((string) bd($d, 'title'));
        $h = bs_gm_assets() . '<div class="gm gm-live"' . (bs_gm_streams_ready() ? ' data-gm-live="' . e(url('gaming/live')) . '"' : '') . ' data-offline="' . (bd_bool($d, 'offline', true) ? '1' : '0') . '" data-player="' . (bd_bool($d, 'player', true) ? '1' : '0') . '">'
            . ($title !== '' ? '<h2 class="gm-title">' . e($title) . '</h2>' : '');
        if (!$channels || !bs_gm_streams_ready()) {
            $hint = bs_gm_hint($channels ? 'Damit hier steht, wer live ist, fehlt noch der Zugang zu Twitch oder YouTube.' : 'Hier erscheinen die Kanäle deines Teams.', 'streams');
            if (!$channels) {
                return $hint === '' ? '' : $h . $hint . '</div>';
            }
            $h .= $hint;
        }
        $h .= '<p class="gm-empty" data-f="empty" role="status" hidden>' . e(trim((string) bd($d, 'empty')) ?: 'Gerade ist niemand live.') . '</p><ul class="gm-streams">';
        foreach ($channels as $ch => $c) {
            $tw = strpos($ch, 'twitch:') === 0;
            $photo = $c['photo'] !== '' ? img_tag(['src' => $c['photo'], 'alt' => '', 'w' => 0, 'h' => 0], '', '', true, '96px') : e(bs_gm_initials($c['name']));
            $h .= '<li class="gm-stream" data-gm-ch="' . e($ch) . '"><div class="gm-st-head"><span class="gm-avatar">' . $photo . '</span><div><strong>' . e($c['name']) . '</strong>'
                . '<span class="gm-st-meta"><span>' . ($tw ? 'Twitch' : 'YouTube') . '</span><span data-f="viewers"></span></span></div><span class="gm-pill is-live" data-f="badge" hidden>Live</span></div>'
                . '<p class="gm-st-title" data-f="title" hidden></p><p class="gm-st-game" data-f="game" hidden></p><div class="gm-st-player" data-f="player"></div>'
                . '<p class="gm-st-links"><button type="button" class="btn btn-primary" data-f="watch" hidden>Hier ansehen</button><a' . link_attrs(bs_gm_channel_url($ch), true) . '>Zum Kanal<span class="gm-sr"> von ' . e($c['name']) . '</span></a></p></li>';
        }
        return $h . '</ul></div>';
    },
]);

/* ---------------------------------------------------------------------------
 * Verwaltung
 * ------------------------------------------------------------------------- */
add_admin_page('gaming', 'Gaming', function () {
    require_once __DIR__ . '/inc/admin.php';
    bs_gm_admin();
}, 'edit_content');
