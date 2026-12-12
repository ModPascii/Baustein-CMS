<?php
/**
 * Baustein CMS – Layout des Verwaltungsbereichs
 */
defined('CMS') or exit;

require_once CMS_ROOT . '/core/updates.php';
require_once CMS_ROOT . '/core/system.php';
require_once CMS_ROOT . '/core/plugin-updates.php';

$GLOBALS['ADMIN_SCRIPTS'] = [];

function admin_icon(string $name): string
{
    $p = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'page' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>',
        'post' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'media' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'design' => '<circle cx="13.5" cy="6.5" r="1.5"/><circle cx="17.5" cy="10.5" r="1.5"/><circle cx="8.5" cy="7.5" r="1.5"/><circle cx="6.5" cy="12.5" r="1.5"/><path d="M12 2a10 10 0 0 0 0 20c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2h2.4A5.6 5.6 0 0 0 22 10c0-4.4-4.5-8-10-8z"/>',
        'plugin' => '<path d="M9 2v6M15 2v6M6 8h12v4a6 6 0 0 1-12 0zM12 18v4"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'external' => '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'store' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M17.5 14v7M14 17.5h7"/>',
        'puzzle' => '<path d="M19.4 11H18V7a2 2 0 0 0-2-2h-4V3.6a2.6 2.6 0 0 0-5.2 0V5H3v5h1.4a2.6 2.6 0 0 1 0 5.2H3V21h5.2v-1.4a2.6 2.6 0 0 1 5.2 0V21H18v-4h1.4a2.6 2.6 0 0 0 0-5.2z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'section' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'stats' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'system' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M5 21h14"/>',
        'tag' => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 3"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/>',
        'heart' => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21.2l8.8-8.8a5.5 5.5 0 0 0 0-7.8z"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    ][$name] ?? '<circle cx="12" cy="12" r="8"/>';
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Darstellung der Verwaltung: hell, dunkel oder wie das Gerät (Handy/Computer) eingestellt ist */
function admin_theme_names(): array
{
    return ['light' => 'Hell', 'dark' => 'Dunkel', 'auto' => 'Wie mein Gerät'];
}

/** Gewählte Darstellung eines Benutzers (Standard: hell) */
function admin_theme(?array $u = null): string
{
    $u = $u ?? current_user();
    $t = (string) ($u['admin_theme'] ?? '');
    return isset(admin_theme_names()[$t]) ? $t : 'light';
}

/** Darstellung für den angemeldeten Benutzer speichern */
function set_admin_theme(string $theme): bool
{
    $u = current_user();
    if (!$u || !isset(admin_theme_names()[$theme])) {
        return false;
    }
    q('UPDATE {users} SET admin_theme = ? WHERE id = ?', [$theme, $u['id']]);
    return true;
}

/** Attribute für <html>: Die dunkle Darstellung steht so schon fest, bevor die Seite gezeichnet wird */
function admin_theme_attr(string $theme): string
{
    return ' data-theme="' . e($theme) . '"' . ($theme === 'dark' ? ' class="dark"' : '');
}

/**
 * Kleines Skript für den <head>. Bei „Wie mein Gerät“ schaltet es mit dem Gerät um.
 * $remembered: Auf der Anmeldeseite ist noch niemand angemeldet. Dort gilt die zuletzt
 * in diesem Browser gewählte Darstellung.
 */
function admin_theme_script(bool $remembered = false): string
{
    return '<script>(function(d){'
        . ($remembered ? 'try{var s=localStorage.getItem("bs-admin-theme");if(s==="dark"||s==="auto")d.setAttribute("data-theme",s)}catch(e){}' : '')
        . 'var m=window.matchMedia?matchMedia("(prefers-color-scheme: dark)"):null;'
        . 'function a(){var t=d.getAttribute("data-theme");d.classList.toggle("dark",t==="dark"||(t==="auto"&&!!m&&m.matches))}'
        . 'a();if(m&&m.addEventListener)m.addEventListener("change",a);window.bsApplyTheme=a'
        . '})(document.documentElement)</script>';
}

/** Vorschaubild eines Plugins (data:-Adresse) oder das Puzzle-Symbol */
function admin_plugin_icon(string $icon): string
{
    return $icon !== ''
        ? '<div class="plugin-icon has-image"><img src="' . e($icon) . '" alt="" width="28" height="28"></div>'
        : '<div class="plugin-icon">' . admin_icon('puzzle') . '</div>';
}

function admin_nav(): array
{
    $unread = user_can('read_messages') ? unread_messages() : 0;
    $upd = user_can('manage_system') ? update_available() : null;
    $plugUpd = user_can('manage_plugins') ? count(plugin_updates_available()) : 0;
    $nav = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'url' => admin_url(), 'icon' => 'dashboard', 'cap' => ''],
        ['key' => 'stats', 'label' => 'Statistik', 'url' => admin_url('stats'), 'icon' => 'stats', 'cap' => 'view_stats'],
        ['key' => 'pages', 'label' => 'Seiten', 'url' => admin_url('content', ['type' => 'page']), 'icon' => 'page', 'cap' => 'edit_content', 'group' => 'Inhalte'],
        ['key' => 'posts', 'label' => 'Beiträge', 'url' => admin_url('content', ['type' => 'post']), 'icon' => 'post', 'cap' => 'edit_content', 'group' => 'Inhalte'],
        ['key' => 'sections', 'label' => 'Abschnitte', 'url' => admin_url('content', ['type' => 'section']), 'icon' => 'section', 'cap' => 'edit_content', 'group' => 'Inhalte'],
        ['key' => 'media', 'label' => 'Medien', 'url' => admin_url('media'), 'icon' => 'media', 'cap' => 'upload_media', 'group' => 'Inhalte'],
        ['key' => 'messages', 'label' => 'Nachrichten', 'url' => admin_url('messages'), 'icon' => 'mail', 'cap' => 'read_messages', 'group' => 'Inhalte', 'badge' => $unread],
        ['key' => 'menus', 'label' => 'Menüs', 'url' => admin_url('menus'), 'icon' => 'menu', 'cap' => 'manage_menus', 'group' => 'Auftritt'],
        ['key' => 'design', 'label' => 'Design', 'url' => admin_url('design'), 'icon' => 'design', 'cap' => 'manage_design', 'group' => 'Auftritt'],
        ['key' => 'plugins', 'label' => 'Plugins', 'url' => admin_url('plugins'), 'icon' => 'plugin', 'cap' => 'manage_plugins', 'group' => 'Auftritt',
            'badge' => $plugUpd, 'badge_title' => $plugUpd ? ($plugUpd === 1 ? '1 Plugin-Update verfügbar' : $plugUpd . ' Plugin-Updates verfügbar') : ''],
        ['key' => 'katalog', 'label' => 'Plugin-Katalog', 'url' => admin_url('katalog'), 'icon' => 'store', 'cap' => 'manage_plugins', 'group' => 'Auftritt'],
        ['key' => 'users', 'label' => 'Benutzer', 'url' => admin_url('users'), 'icon' => 'users', 'cap' => 'manage_users', 'group' => 'Verwaltung'],
        ['key' => 'settings', 'label' => 'Einstellungen', 'url' => admin_url('settings'), 'icon' => 'settings', 'cap' => 'manage_settings', 'group' => 'Verwaltung'],
        ['key' => 'system', 'label' => 'Backup & Update', 'url' => admin_url('system'), 'icon' => 'system', 'cap' => 'manage_system', 'group' => 'Verwaltung',
            'badge' => $upd ? 1 : 0, 'badge_title' => $upd ? 'Version ' . $upd['version'] . ' ist verfügbar' : ''],
    ];
    foreach (plugin_admin_pages() as $slug => $pg) {
        $nav[] = ['key' => 'plugin:' . $slug, 'label' => $pg['title'], 'url' => admin_url('plugin', ['slug' => $slug]), 'icon' => 'puzzle', 'cap' => $pg['cap'], 'group' => 'Erweiterungen'];
    }
    return apply_filters('admin_nav', $nav);
}

function admin_header(string $title, string $active = '', array $opts = []): void
{
    $u = current_user();
    $bodyClass = $opts['body_class'] ?? '';
    $theme = admin_theme($u);
    ?><!doctype html>
<html lang="de"<?= admin_theme_attr($theme) ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= cms_brand_favicon() ?>
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> ‹ <?= e(site_name()) ?> – Baustein CMS</title>
<?= admin_theme_script() ?>
<link rel="stylesheet" href="<?= e(base_path()) ?>/admin/assets/admin.css?v=<?= e(CMS_VERSION . '-' . @filemtime(__DIR__ . '/../assets/admin.css')) ?>">
<?php do_action('admin_head'); ?>
</head>
<body class="admin <?= e($bodyClass) ?>">
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(admin_url()) ?>"><span class="brand-logo"><?= cms_brand_mark() ?></span><span class="brand-text"><strong><?= e(site_name()) ?></strong><small>Baustein CMS</small></span></a>
    <nav class="nav">
      <?php
      $group = '';
      foreach (admin_nav() as $item):
          if ($item['cap'] !== '' && !user_can($item['cap'])) {
              continue;
          }
          $g = $item['group'] ?? '';
          if ($g !== '' && $g !== $group) {
              echo '<div class="nav-group">' . e($g) . '</div>';
              $group = $g;
          }
          ?>
        <a href="<?= e($item['url']) ?>" class="<?= $item['key'] === $active ? 'is-active' : '' ?>"><?= admin_icon($item['icon']) ?><span><?= e($item['label']) ?></span><?php if (!empty($item['badge'])): ?><b class="nav-badge" title="<?= e(($item['badge_title'] ?? '') !== '' ? $item['badge_title'] : (int) $item['badge'] . ' ungelesen') ?>"><?= (int) $item['badge'] ?></b><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <a href="<?= e(url('')) ?>" target="_blank" rel="noopener"><?= admin_icon('external') ?><span>Website ansehen</span></a>
    </div>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="nav-toggle" type="button" aria-label="Menü" onclick="document.body.classList.toggle('nav-open')"><?= admin_icon('menu') ?></button>
      <h1 class="page-title"><?= e($title) ?></h1>
      <div class="topbar-right">
        <?php if (!empty($opts['actions'])) {
            echo $opts['actions'];
        } ?>
        <form method="post" action="<?= e(admin_url('theme')) ?>" class="theme-toggle">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '')) ?>">
          <button class="icon-btn" name="theme" value="<?= $theme === 'dark' ? 'light' : 'dark' ?>" title="Hell / Dunkel umschalten" aria-label="Hell / Dunkel umschalten"><span class="tt-moon"><?= admin_icon('moon') ?></span><span class="tt-sun"><?= admin_icon('sun') ?></span></button>
        </form>
        <div class="usermenu">
          <a href="<?= e(admin_url('profile')) ?>" class="user-link" title="Mein Profil"><span class="avatar"><?= e(strtoupper(function_exists('mb_substr') ? mb_substr(user_name($u), 0, 1) : substr(user_name($u), 0, 1))) ?></span><span class="uname"><?= e(user_name($u)) ?></span></a>
          <a href="<?= e(admin_url('logout', ['_csrf' => csrf_token()])) ?>" class="icon-btn" title="Abmelden"><?= admin_icon('logout') ?></a>
        </div>
      </div>
    </header>
    <main class="content">
      <?php foreach (take_flashes() as $f): ?>
        <div class="notice notice-<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div>
      <?php endforeach; ?>
<?php
}

function admin_footer(): void
{
    $cfg = [
        'csrf' => csrf_token(),
        'base' => base_path(),
        'admin' => admin_url(),
        'mediaApi' => admin_url('media'),
        'uploadMax' => upload_limit_bytes(),
        'canUpload' => user_can('upload_media'),
    ];
    if (function_exists('media_versions') && media_versions()) {
        $cfg['mediaVersions'] = media_versions(); // bearbeitete Bilder (für die Vorschau im Editor)
    }
    ?>
    </main>
    <div class="admin-credit"><?= admin_credit() ?></div>
  </div>
</div>
<div class="nav-backdrop" onclick="document.body.classList.remove('nav-open')"></div>
<script>window.BS = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= e(base_path()) ?>/admin/assets/admin.js?v=<?= e(CMS_VERSION . '-' . @filemtime(__DIR__ . '/../assets/admin.js')) ?>"></script>
<script src="<?= e(base_path()) ?>/admin/assets/image-editor.js?v=<?= e(CMS_VERSION . '-' . @filemtime(__DIR__ . '/../assets/image-editor.js')) ?>"></script>
<?php foreach ($GLOBALS['ADMIN_SCRIPTS'] as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
<?php if (backup_auto_due()): ?>
<script>fetch(<?= json_encode(admin_url('backup-auto'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>, {method: 'POST', headers: {'X-CSRF-Token': BS.csrf}, credentials: 'same-origin', keepalive: true}).catch(function () {});</script>
<?php endif; ?>
<?php do_action('admin_footer'); ?>
</body>
</html>
<?php
}

/**
 * Hinweis „Erstellt mit Baustein CMS · © Pascii“ unten in der Verwaltung und auf der Anmeldeseite.
 * function_exists: Bei einem Update wird der Ordner admin/ kurz vor core/ ersetzt.
 */
function admin_credit(): string
{
    return function_exists('cms_credit_html') ? cms_credit_html() : '';
}

/** Bild-/Datei-Auswahl für Formulare (Logo, Beitragsbild …) */
function media_input(string $name, string $value, string $accept = 'image', string $label = 'Bild wählen'): string
{
    $preview = '';
    if ($value !== '') {
        $preview = $accept === 'image'
            ? '<img src="' . e(media_url($value)) . '" alt="">'
            : '<span>' . e(basename($value)) . '</span>';
    }
    return '<div class="media-input' . ($value !== '' ? ' has-value' : '') . '" data-accept="' . e($accept) . '">'
        . '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">'
        . '<div class="mi-preview">' . $preview . '</div>'
        . '<div class="mi-actions"><button type="button" class="btn btn-secondary btn-sm mi-choose">' . e($label) . '</button>'
        . '<button type="button" class="btn btn-link btn-sm mi-remove">Entfernen</button></div></div>';
}

function status_badge(array $p): string
{
    if ($p['status'] === 'trash') {
        return '<span class="badge badge-trash">Papierkorb</span>';
    }
    if ($p['status'] !== 'published') {
        return '<span class="badge badge-draft">Entwurf</span>';
    }
    if ($p['published_at'] && $p['published_at'] > now()) {
        return '<span class="badge badge-scheduled" title="' . e(format_date($p['published_at'], true)) . '">Geplant</span>';
    }
    return '<span class="badge badge-published">Veröffentlicht</span>';
}

/** Ziel nach dem Login prüfen, damit niemand auf fremde Seiten umgeleitet wird */
function safe_admin_redirect(string $to): string
{
    $adminBase = base_path() . '/admin/';
    if ($to !== '' && strpos($to, $adminBase) === 0 && strpos($to, '//') === false && strpos($to, 'p=logout') === false) {
        return $to;
    }
    return admin_url();
}
